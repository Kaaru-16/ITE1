<?php
// Account pages setup: headers, session, form helpers and page layout.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/customer.php';
require_once dirname(__DIR__, 2) . '/shared/departure-view.php';

const PRICE_NOTE = 'Prices in Philippine pesos · Countdowns in Philippine time.';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

if (!startCustomerSession()) {
    http_response_code(503);
    exit('Traveler accounts are temporarily unavailable.');
}

// Escapes HTML output.
function e(mixed $value): string
{
    return departureEsc($value);
}

// "Maria De La Cruz" to "MD", like the profile menu.
function initials(string $name): string
{
    $words = array_slice(preg_split('/\s+/u', trim($name)), 0, 2);
    return mb_strtoupper(implode('', array_map(static fn(string $word): string => mb_substr($word, 0, 1), $words)));
}

function displayDate(?string $date): string
{
    return $date ? date('M j, Y', strtotime(substr($date, 0, 10))) : '—';
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

// Only allows a POST with this session's CSRF token.
function requirePost(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        exit('Use the form to make this change.');
    }
    if (!validCsrf($_POST['csrf'] ?? null)) {
        http_response_code(403);
        exit('Your session expired. Go back, reload the page and try again.');
    }
}

function postText(string $key): string
{
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
}

function postPassword(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

// The posted phone as "+639171234567", or ''.
function postedPhone(): string
{
    $number = postText('phone');
    return $number === '' ? '' : '+' . preg_replace('/\D/', '', (postText('phoneCode') ?: '+63') . $number);
}

// Name and new password rules (sign-up and Account Settings).
function fullNameError(string $name): ?string
{
    return $name === '' || mb_strlen($name) > 120 || preg_match('/[\p{N}\p{Cc}<>]/u', $name)
        ? 'Enter your full name (letters only, up to 120 characters).' : null;
}

// Errors for password and confirm_password; empty when fine.
function newPasswordErrors(): array
{
    $password = postPassword('password');
    if (mb_strlen($password) < 8 || !bcryptSafe($password) || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return ['password' => 'Use 8-72 characters with at least one letter and one number.'];
    }
    return $password === postPassword('confirm_password') ? [] : ['confirm_password' => 'The passwords do not match.'];
}

// "john carl" to "John Carl".
function capitalizeWords(string $text): string
{
    return preg_replace_callback("/(^|[\\s'-])(\\p{Ll})/u", static fn(array $m): string => $m[1] . mb_strtoupper($m[2]), $text);
}

function redirect(string $path, ?string $flash = null): never
{
    if ($flash !== null) $_SESSION['flash'] = $flash;
    header('Location: ' . $path, true, 303);
    exit;
}

function requireCustomer(): array
{
    $customer = currentCustomer();
    if (!$customer) {
        $_SESSION['after_login'] = basename($_SERVER['REQUEST_URI'] ?? '');
        redirect('login.php', 'Sign in to continue.');
    }
    return $customer;
}

// Saves a valid ?next= page to return to after sign-in.
function rememberNext(): void
{
    if ($next = safeNext($_GET['next'] ?? null)) $_SESSION['after_login'] = $next;
}

function invalid(array $errors, string $name): string
{
    return isset($errors[$name]) ? ' aria-invalid="true" aria-describedby="' . e($name) . '-error"' : '';
}

function fieldError(array $errors, string $name): string
{
    return isset($errors[$name]) ? '<span class="inquiry-field-error" id="' . e($name) . '-error">' . e($errors[$name]) . '</span>' : '';
}

// Labelled input; $wide spans both columns.
function input(string $label, string $name, mixed $value, array $errors = [], string $attrs = '', bool $wide = false): string
{
    return '<label' . ($wide ? ' class="wide"' : '') . '>' . e($label) . '<input name="' . e($name) . '" value="' . e($value) . '" '
        . $attrs . invalid($errors, $name) . '>' . fieldError($errors, $name) . '</label>';
}

// Password input with a show/hide button.
function passwordInput(string $label, string $name, array $errors, string $attrs): string
{
    return '<div class="inquiry-field wide"><label for="' . e($name) . '">' . e($label) . '</label><span class="password-field">'
        . '<input type="password" id="' . e($name) . '" name="' . e($name) . '" ' . $attrs . invalid($errors, $name) . '>'
        . passwordVisibilityButton($name) . '</span>' . fieldError($errors, $name) . '</div>';
}

// The 6 code boxes; js/account.js checks the code as soon as all digits are in.
function codeBoxes(string $label): string
{
    $html = '<div class="inquiry-field wide" data-code-field hidden><label for="email_code">' . e($label) . '</label><span class="account-code">';
    for ($digit = 1; $digit <= 6; $digit++) {
        $html .= '<input' . ($digit === 1 ? ' id="email_code" autocomplete="one-time-code" aria-describedby="email_code-error"' : ' autocomplete="off"')
            . ' inputmode="numeric" pattern="[0-9]" aria-label="Digit ' . $digit . ' of 6">';
    }
    return $html . '</span><span class="inquiry-field-error" id="email_code-error"></span></div>';
}

function select(string $label, string $name, array $options, string $selected, array $errors = []): string
{
    $html = '<label>' . e($label) . '<select name="' . e($name) . '"' . invalid($errors, $name) . '>';
    foreach ($options as $value => $text) {
        $html .= '<option value="' . e($value) . '"' . ((string) $value === $selected ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    return $html . '</select>' . fieldError($errors, $name) . '</label>';
}

// Coloured pill (css/account.css) for a booking status (Pending, In review, Confirmed) or a payment status (Unpaid, Partially paid, Paid, Overdue).
function statusPill(string $status): string
{
    return '<span class="account-pill" data-status="' . e(strtolower(str_replace(' ', '-', $status))) . '">' . e($status) . '</span>';
}

// Payment pill: Overdue once the due date has passed with a balance left.
function paymentPill(array $payment): string
{
    return statusPill($payment['overdue'] ? 'Overdue' : $payment['status']);
}

// Key figure tile: small label, large value. $value is HTML (e() text, departureMoney(), displayDate()); $tone 'gold' or 'green'.
function factTile(string $label, string $value, string $tone = '', string $note = ''): string
{
    return '<div class="account-fact"' . ($tone ? ' data-tone="' . $tone . '"' : '') . '><span>' . e($label) . '</span><strong>' . $value . '</strong>'
        . ($note ? '<small>' . e($note) . '</small>' : '') . '</div>';
}

// Passengers recorded of travelers booked: gold until all are in, then green.
function passengerTile(array $booking): string
{
    $count = count(orderPassengers($booking['passengers']));
    $missing = $count < (int) $booking['pax_number'];
    return factTile('Passengers', "$count of " . (int) $booking['pax_number'], $missing ? 'gold' : 'green', $missing ? 'Details still needed' : 'All recorded');
}

// Live countdown (js/account.js). Payment deadlines end at 23:59 Philippine time.
function countdown(string $date, bool $endOfDay): string
{
    $target = new DateTimeImmutable($date . ($endOfDay ? ' 23:59:59' : ' 00:00:00'), new DateTimeZone(BOOKING_TIME_ZONE));
    $left = (new DateTimeImmutable('now', $target->getTimezone()))->diff($target);
    $text = $left->invert ? 'Passed' : "{$left->days}d {$left->h}h {$left->i}m";
    return '<span class="account-countdown' . ($left->invert ? ' overdue' : '') . '" data-countdown="'
        . e($target->format(DATE_ATOM)) . '">' . e($text) . '</span>';
}

// Page top: logo, account icon and heading, like the Guild Portal. Sign-in pages pass $chrome = false (logo and card only).
// A site file URL stamped with its change time, so browsers load an edited file instead of an old cached copy.
function assetUrl(string $path): string
{
    return e($path . '?v=' . filemtime(dirname(__DIR__) . '/' . $path));
}

// $subtitle: line under the heading, $styles: extra CSS files, $scripts: extra js/ files, $back: [href, label] link beside the heading.
function pageStart(string $title, string $subtitle = '', bool $chrome = true, array $styles = [], array $scripts = [], array $back = []): void
{
    $customer = currentCustomer();
    // js/account.js turns this into the profile menu.
    $accountLink = '<a class="account-link" href="' . ($customer ? 'bookings.php' : 'login.php') . '"' . ($customer
        ? ' data-name="' . e($customer['full_name']) . '" data-photo="' . e($customer['profile_photo']) . '" data-csrf="'
            . e($_SESSION['csrf']) . '">My Bookings' : '>Sign in') . '</a>';
    $flash = $_SESSION['flash'] ?? '';
    unset($_SESSION['flash']);
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> | Teyvat Travel Services</title>
    <link rel="icon" href="image/site-icon.png" type="image/png">
<?php foreach (['css/company.css', 'css/company-media.css', 'css/inquiry.css', ...$styles, '../shared/css/motion.css',
                'css/account.css', '../shared/css/profile.css', '../shared/css/card.css'] as $style): ?>
    <link rel="stylesheet" href="<?= assetUrl($style) ?>">
<?php endforeach; ?>
<?php if ($chrome): ?>
    <script src="js/theme.js"></script>
<?php endif; ?>
<?php foreach (['email-field', 'phone-field', ...$scripts, 'account'] as $script): // a name in js/, or a path ending in .js ?>
    <script src="<?= assetUrl(str_ends_with($script, '.js') ? $script : "js/$script.js") ?>" defer></script>
<?php endforeach; ?>
</head>
<body class="landing-page account-page<?= $chrome ? ' traveler-page' : '' ?>">
<a class="auth-home" href="company.html" aria-label="Back to Teyvat Travel Services"><img src="../shared/image/home-imgLogo12.png" alt="" width="76" height="51"></a>
<?php if ($chrome): ?><header class="account-bar"><?= $accountLink ?></header><?php endif; ?>
<main id="main" class="account-world<?= $chrome ? '' : ' account-auth' ?>">
    <?php if (is_string($flash) && $flash !== ''): ?><p class="inquiry-status account-flash" role="status"><?= e($flash) ?></p><?php endif; ?>
    <?php if ($chrome && ($customer['delete_after'] ?? null)): ?><p class="inquiry-status account-flash" role="status">Your account will be deleted on
        <?= e(deletionDateLabel($customer['delete_after'])) ?>. <a href="settings.php#delete-heading">Keep my account</a></p><?php endif; ?>
    <?php if ($chrome): ?>
    <header class="section-header"><div>
        <h1 class="page-title"><?= e($title) ?></h1>
        <?php if ($subtitle !== ''): ?><p class="page-subtitle"><?= e($subtitle) ?></p><?php endif; ?>
    </div><?php if ($back): ?><a class="inquiry-status" href="<?= e($back[0]) ?>">&larr; <?= e($back[1]) ?></a><?php endif; ?></header>
    <?php endif;
}

function pageEnd(): void
{
    ?>
</main>
</body>
</html>
    <?php
}