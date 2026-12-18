<?php
// Traveler accounts: session, CSRF, sign-in and bookings.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__, 2) . '/shared/session.php';
require_once dirname(__DIR__, 2) . '/shared/passwords.php';
require_once dirname(__DIR__, 2) . '/shared/mailer.php';
require_once dirname(__DIR__, 2) . '/database/invoices.php';
require_once dirname(__DIR__, 2) . '/database/passengers.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) require dirname(__DIR__, 2) . '/database/connection.php';
    return $pdo;
}

function startCustomerSession(): bool
{
    if (!startTeyvatSession(TEYVAT_CUSTOMER_SESSION)) return false;
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    return true;
}

const SCHOOL_EMAIL_ERROR = 'Use a personal email address. School email addresses are not accepted.';

// No school emails; js/email-field.js has the same pattern.
function schoolEmail(string $email): bool
{
    $domain = substr(strrchr($email, '@') ?: '', 1);
    return (bool) preg_match('/(?:^|\.)(?:edu(?:\.[a-z]{2})?|(?:ac|sch)\.[a-z]{2}|k12\.[a-z]{2}\.us|school|deped\.gov\.ph)$/iD', $domain);
}

// Calling-code rules from data/phone-lengths.json, by code without "+".
function callingCodes(): array
{
    static $codes = null;
    return $codes ??= json_decode((string) @file_get_contents(dirname(__DIR__) . '/data/phone-lengths.json'), true)['callingCodes'] ?? [];
}

// "+639171234567" to ['+63', '9171234567'].
function phoneParts(?string $phone): array
{
    $digits = ltrim((string) $phone, '+');
    for ($length = 1; $length <= 3 && $digits !== ''; $length++) {
        if (isset(callingCodes()[substr($digits, 0, $length)])) return ['+' . substr($digits, 0, $length), substr($digits, $length)];
    }
    return ['+63', $digits];
}

// Why a mobile number is invalid, or null (same rules as js/phone-field.js).
function mobileNumberError(string $phone): ?string
{
    if ($phone === '') return null;
    $codes = callingCodes();
    if (!$codes) return 'Phone number validation is temporarily unavailable. Leave it blank or try again later.';

    $invalid = 'Enter a valid mobile number for this calling code.';
    if (!preg_match('/\A\+([1-9][0-9]+)\z/', $phone, $matches)) return $invalid;
    $digits = $matches[1];
    for ($prefixLength = 1; $prefixLength <= 3; $prefixLength++) {
        $rule = $codes[substr($digits, 0, $prefixLength)] ?? null;
        if (!$rule) continue;
        $national = substr($digits, $prefixLength);
        $lengths = $rule['lengths'];
        $maximum = max($lengths);
        if (strlen($national) > $maximum) return "Enter up to $maximum digits.";
        if (!in_array(strlen($national), $lengths, true)) {
            return count($lengths) === 1 ? "Enter exactly $maximum digits." : 'Allowed digit counts are ' . implode(', ', $lengths) . '.';
        }
        return preg_match('/\A(?:' . $rule['pattern'] . ')\z/', $national) === 1 ? null : $invalid;
    }
    return $invalid;
}

// Why an email can't sign up, or null.
function signUpEmailError(string $email): ?string
{
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) return 'Enter a valid email address.';
    if (schoolEmail($email)) return SCHOOL_EMAIL_ERROR;
    $taken = departureQuery(db(), 'SELECT 1 FROM customer_data WHERE customer_email = ? AND password_hash IS NOT NULL', [$email])->fetchColumn();
    return $taken ? 'An account already uses that email. Sign in instead.' : null;
}

// Why a password reset can't use an email, or null.
function resetEmailError(string $email): ?string
{
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) return 'Enter a valid email address.';
    $account = departureQuery(db(), 'SELECT 1 FROM customer_data WHERE customer_email = ? AND password_hash IS NOT NULL', [$email])->fetchColumn();
    return $account ? null : 'No traveler account uses that email.';
}

const EMAIL_CODE_MINUTES = 10;
const EMAIL_CODE_TRIES = 5; // wrong codes allowed before a new one is needed

// Email codes are kept (hashed) in the session, not in a table.
// shortcut: the resend wait is per session.
// Emails a 6-digit code for 'signup', 'phone' (a mobile number change) or 'reset' (a forgotten password);
// returns 'sent' or 'logged'.
function sendEmailCode(string $email, string $purpose = 'signup'): string
{
    $previous = $_SESSION['email_code'] ?? null;
    if ($previous && $previous['email'] === $email && time() - $previous['sent'] < 60) {
        throw new InvalidArgumentException('A code was just sent. Wait a minute before asking for another.');
    }
    $code = (string) random_int(100000, 999999);
    $minutes = EMAIL_CODE_MINUTES;
    [$heading, $use, $where] = [
        'signup' => ['Verify your email', 'Use this code to finish creating your traveler account.', 'the sign-up page'],
        'phone' => ['Confirm your new mobile number', 'Use this code to confirm the mobile number change on your traveler account.', 'Account Settings'],
        'reset' => ['Reset your password', 'Use this code to set a new password for your traveler account.', 'the password reset page'],
    ][$purpose];
    $result = sendMail($email, 'Your Teyvat Travel verification code', "Your verification code is $code.\n\n"
        . "Enter it in $where within $minutes minutes. If you did not ask for it, you can ignore this email.\n\nTeyvat Travel Services",
        mailLayout($heading, <<<HTML
            <p style="margin:0 0 20px;font-size:15px;line-height:1.6;">$use</p>
            <div style="margin:0 0 20px;padding:18px;border:1px solid #e6c873;border-radius:12px;background:#fbf5e3;text-align:center;
                font:700 34px/1 'Courier New',Courier,monospace;letter-spacing:10px;color:#16233a;">$code</div>
            <p style="margin:0 0 10px;font-size:14px;line-height:1.6;">Enter it in $where within <strong>$minutes minutes</strong>.</p>
            <p style="margin:0;font-size:13px;line-height:1.6;color:#7a8594;">If you did not ask for this code, you can ignore this email.</p>
            HTML));
    $_SESSION['email_code'] = ['email' => $email, 'hash' => hash('sha256', $code), 'sent' => time(), 'tries' => 0];
    unset($_SESSION['verified_email']);
    return $result;
}

// Checks the code; returns the error, or null when verified.
function confirmEmailCode(string $email, string $code): ?string
{
    $pending = $_SESSION['email_code'] ?? null;
    if (!$pending || $pending['email'] !== $email) return 'Send a code to this email first.';
    if (time() - $pending['sent'] > EMAIL_CODE_MINUTES * 60) {
        unset($_SESSION['email_code']);
        return 'This code has expired. Send a new one.';
    }
    if (!hash_equals($pending['hash'], hash('sha256', $code))) {
        $left = EMAIL_CODE_TRIES - ++$_SESSION['email_code']['tries'];
        if ($left > 0) return "That code is not correct. $left " . ($left === 1 ? 'attempt' : 'attempts') . ' left.';
        unset($_SESSION['email_code']);
        return 'That code is not correct and you have no attempts left. Send a new code.';
    }
    unset($_SESSION['email_code']);
    $_SESSION['verified_email'] = $email;
    return null;
}

function emailVerified(string $email): bool
{
    return ($_SESSION['verified_email'] ?? null) === $email;
}

function validCsrf(mixed $token): bool
{
    return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

const ACCOUNT_DELETION_DAYS = 3;

// Removes accounts whose deletion date has passed; the database also deletes their bookings and payments.
// shortcut: runs on traveler requests instead of a scheduled job.
function purgeDueAccounts(PDO $db): void
{
    $db->exec("DELETE FROM customer_data WHERE delete_after <= NOW() AND NOT EXISTS
        (SELECT 1 FROM order_details o WHERE o.customer_id = customer_data.customer_id AND o.order_status <> 'Confirmed')");
}

// Why the account cannot be deleted yet: a booking still under review, or a trip that has not ended.
function accountDeletionBlocker(array $bookings): ?string
{
    $today = bookingToday()->format('Y-m-d');
    foreach ($bookings as $booking) {
        if ($booking['order_status'] !== 'Confirmed') {
            return "Your booking is still {$booking['order_status']}. You can delete your account once it is confirmed and the trip has ended.";
        }
        $end = $booking['end_date'] ?? bookingReturnDate($booking['travel_date'], $booking['nation_name']) ?? $booking['travel_date'];
        if ($end >= $today) {
            return "Your booked trip ends on " . (new DateTimeImmutable($end))->format('F j, Y') . '. You can delete your account after it ends.';
        }
    }
    return null;
}

// "December 17, 2026, 5:38 PM" for a scheduled deletion (Philippine time, like NOW() on the connection).
function deletionDateLabel(string $dateTime): string
{
    return (new DateTimeImmutable($dateTime))->format('F j, Y, g:i A');
}

// Tells the traveler when the account goes; a mail failure does not stop the request.
function sendDeletionNotice(array $customer, string $when): void
{
    $days = ACCOUNT_DELETION_DAYS;
    $name = e($customer['full_name']);
    try {
        sendMail($customer['email'], 'Your Teyvat Travel account will be deleted', "Hello {$customer['full_name']},\n\n"
            . "Your account, bookings and payment records will be deleted on $when.\n\n"
            . "Changed your mind? Sign in and choose Keep my account in Account Settings before then.\n\nTeyvat Travel Services",
            mailLayout('Account deletion scheduled', <<<HTML
                <p style="margin:0 0 14px;font-size:15px;line-height:1.6;">Hello $name,</p>
                <p style="margin:0 0 20px;font-size:15px;line-height:1.6;">You asked us to delete your traveler account. Your account,
                    bookings and payment records will be deleted in $days days, on:</p>
                <div style="margin:0 0 20px;padding:16px;border:1px solid #e6c873;border-radius:12px;background:#fbf5e3;text-align:center;
                    font:700 18px/1.4 Arial,Helvetica,sans-serif;color:#16233a;">$when</div>
                <p style="margin:0;font-size:14px;line-height:1.6;">Changed your mind? Sign in and choose <strong>Keep my account</strong>
                    in Account Settings before then.</p>
                HTML));
    } catch (RuntimeException $error) {
        error_log('Deletion notice: ' . $error->getMessage());
    }
}

// The signed-in traveler, checked against the database each request.
function currentCustomer(): ?array
{
    static $customer = false;
    if ($customer !== false) return $customer;
    $customer = null;
    purgeDueAccounts(db());
    purgeOverdueBookings(db());
    if (isset($_SESSION['customer_id'], $_SESSION['customer_credential'])) {
        $row = departureQuery(db(), 'SELECT customer_id, customer_name AS full_name, customer_email AS email, customer_cell AS phone,
                profile_photo, delete_after, password_hash FROM customer_data WHERE customer_id = ? AND password_hash IS NOT NULL',
                [$_SESSION['customer_id']])->fetch();
        if ($row && hash_equals($_SESSION['customer_credential'], hash('sha256', $row['password_hash']))) {
            unset($row['password_hash']);
            $customer = $row;
        } else {
            unset($_SESSION['customer_id'], $_SESSION['customer_credential']);
        }
    }
    return $customer;
}

// A page on this site to go to after sign-in, or null.
function safeNext(mixed $next): ?string
{
    return is_string($next) && preg_match('/\A[a-z]+\.(?:php|html)(?:\?[\w=&%.+-]*)?\z/', $next) ? $next : null;
}

// The saved page (used once), or My Bookings.
function takeNext(): string
{
    $next = safeNext($_SESSION['after_login'] ?? null);
    unset($_SESSION['after_login']);
    return $next ?? 'bookings.php';
}

// Signs in and returns the next page.
function signInCustomer(array $account): string
{
    session_regenerate_id(true);
    $_SESSION['customer_id'] = $account['customer_id'];
    $_SESSION['customer_credential'] = hash('sha256', $account['password_hash']);
    return takeNext();
}

const CUSTOMER_BOOKING_SQL = 'SELECT o.order_id, o.invoice_no, o.created_at, o.travel_date, o.pax_number, o.order_status,
        o.order_req, o.payment_total, o.payment_due_date, o.departure_downpayment, COALESCE(o.departure_rate, p.package_price) AS rate,
        o.addons, o.passengers, d.tour_code, d.end_date, d.departure_city, d.destination_city, d.carrier, p.package_name, n.nation_name,
        (SELECT COALESCE(SUM(pay.amount), 0) FROM order_payments pay WHERE pay.order_id = o.order_id) AS paid
    FROM order_details o
    JOIN packages p ON p.package_id = o.package_id
    JOIN nations n ON n.nation_id = p.nation_id
    LEFT JOIN departures d ON d.departure_id = o.departure_id
    WHERE o.customer_id = ?';

// Adds total, paid, balance, status and overdue to a booking.
function withPayment(array $booking): array
{
    $booking['order_status'] = trim($booking['order_status']);
    return $booking + ['payment' => paymentTotals($booking['payment_total'], $booking['rate'], (int) $booking['pax_number'],
        paymentCents($booking['paid']), $booking['payment_due_date'], bookingToday()->format('Y-m-d'))];
}

function customerBookings(PDO $db, string $customerId): array
{
    return array_map('withPayment', departureQuery($db, CUSTOMER_BOOKING_SQL . ' ORDER BY o.travel_date DESC, o.order_id DESC',
        [$customerId])->fetchAll());
}

function customerBooking(PDO $db, string $customerId, ?string $orderId, bool $lock = false): ?array
{
    $row = $orderId === null ? false
        : departureQuery($db, CUSTOMER_BOOKING_SQL . ' AND o.order_id = ?' . ($lock ? ' FOR UPDATE' : ''), [$customerId, $orderId])->fetch();
    return $row ? withPayment($row) : null;
}

// Passengers can be edited until the day before departure.
function passengersEditable(array $booking): bool
{
    return $booking['travel_date'] > bookingToday()->format('Y-m-d');
}
