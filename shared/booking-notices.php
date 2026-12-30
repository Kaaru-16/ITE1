<?php
// Emails the traveler when staff confirm a booking or record the payment that clears it (Guild Portal).
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/departure-view.php';
require_once dirname(__DIR__) . '/database/invoices.php';

// The booking and traveler details a notice needs, with payment totals.
function noticeBooking(PDO $db, string $orderId): array|false
{
    $row = departureQuery($db, 'SELECT o.order_id, o.invoice_no, o.travel_date, o.pax_number, o.payment_total, o.payment_due_date,
            COALESCE(o.departure_rate, p.package_price) AS rate, c.customer_name, c.customer_email, n.nation_name,
            d.tour_code, d.end_date, d.departure_city, d.destination_city,
            (SELECT COALESCE(SUM(pay.amount), 0) FROM order_payments pay WHERE pay.order_id = o.order_id) AS paid
        FROM order_details o
        JOIN customer_data c ON c.customer_id = o.customer_id
        JOIN packages p ON p.package_id = o.package_id
        JOIN nations n ON n.nation_id = p.nation_id
        LEFT JOIN departures d ON d.departure_id = o.departure_id
        WHERE o.order_id = ?', [$orderId])->fetch();
    return $row ? $row + ['payment' => paymentTotals($row['payment_total'], $row['rate'], (int) $row['pax_number'],
        paymentCents($row['paid']), $row['payment_due_date'], bookingToday()->format('Y-m-d'))] : false;
}

// Subject, plain text and HTML for a 'confirmed' or 'paid' notice.
function bookingNotice(array $booking, string $event, string $link): array
{
    $date = static fn(?string $day): string => $day ? (new DateTimeImmutable($day))->format('M j, Y') : '';
    $payment = $booking['payment'];
    $trip = $booking['nation_name'] . ' trip departing ' . $date($booking['travel_date'])
        . ($booking['end_date'] ? ' (back ' . $date($booking['end_date']) . ')' : '');
    $balance = $payment['balance'] === '0.00' ? 'Paid in full'
        : departureMoney($payment['balance']) . ' balance' . ($payment['due_date'] ? ' due ' . $date($payment['due_date']) : '');
    [$subject, $heading, $intro, $rows] = $event === 'confirmed'
        ? ["Your booking {$booking['invoice_no']} is confirmed", 'Your booking is confirmed',
            "Good news! Your $trip is confirmed.",
            array_filter(['Tour' => $booking['tour_code'] ? "{$booking['tour_code']} · {$booking['departure_city']} to {$booking['destination_city']}" : null,
                'Travelers' => (string) $booking['pax_number'], 'Payment' => $balance])]
        : ["Payment received: {$booking['invoice_no']} is paid in full", 'Paid in full',
            "We received your payment. Your $trip is now paid in full.",
            ['Total paid' => departureMoney($payment['paid']), 'Invoice total' => departureMoney($payment['total'])]];
    $rows = ['Invoice' => $booking['invoice_no']] + $rows;

    $text = "Hello {$booking['customer_name']},\n\n$intro\n\n"
        . implode("\n", array_map(static fn(string $label, string $value): string => "$label: $value", array_keys($rows), $rows))
        . "\n\nView your booking: $link\n\nTeyvat Travel Services";
    $h = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    $table = implode('', array_map(static fn(string $label, string $value): string =>
        '<tr><td class="mail-label" style="padding:6px 0;color:#5b6676;">' . $h($label) . '</td><td style="padding:6px 0;text-align:right;font-weight:700;">'
        . $h($value) . '</td></tr>', array_keys($rows), $rows));
    $box = MAIL_BOX;
    $html = mailLayout($heading, <<<HTML
        <p style="margin:0 0 14px;font-size:15px;line-height:1.6;">Hello {$h($booking['customer_name'])},</p>
        <p style="margin:0 0 20px;font-size:15px;line-height:1.6;">{$h($intro)}</p>
        <table role="presentation" class="mail-box" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;padding:10px 16px;$box
            font:14px/1.4 Arial,Helvetica,sans-serif;">$table</table>
        <p style="margin:0;text-align:center;"><a href="{$h($link)}" style="display:inline-block;padding:12px 26px;border-radius:999px;
            background:#ffd054;border:1px solid #e6b93a;color:#0a131d;font-weight:700;text-decoration:none;">View your booking</a></p>
        HTML);
    return [$subject, $text, $html];
}

// Sends the notice; a mail failure is logged and does not undo the staff change.
function sendBookingNotice(PDO $db, string $orderId, string $event): void
{
    try {
        $booking = noticeBooking($db, $orderId);
        if (!$booking) return;
        $https = ($_SERVER['HTTPS'] ?? 'off') !== 'off';
        // The public site sits beside the Guild Portal (…/guild-portal/api/portal-data.php → …/teyvat-site/).
        $link = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
            . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/ITelect/ITE1/guild-portal/api/x', 3), '/\\') . "/teyvat-site/booking.php?ref=$orderId";
        sendMail($booking['customer_email'], ...bookingNotice($booking, $event, $link));
    } catch (Throwable $error) {
        error_log("Booking notice ($event, $orderId): " . $error->getMessage());
    }
}