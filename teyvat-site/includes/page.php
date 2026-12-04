<?php
// Bootstrap for the public site's account pages: security headers, session, form helpers and the shared page layout.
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

/** HTML-escapes output (XSS prevention); same rule as the departure pages. */
function e(mixed $value): string
{
    return departureEsc($value);
}

function displayDate(?string $date): string
{
    return $date ? date('M j, Y', strtotime(substr($date, 0, 10))) : '—';
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

/** Stops any change that is not a POST carrying this session's CSRF token. */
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

/** The mobile number js/phone-field.js posts (phoneCode and phone) as one value, "+639171234567", or '' when blank. */
function postedPhone(): string
{
    $number = postText('phone');
    return $number === '' ? '' : '+' . preg_replace('/\D/', '', (postText('phoneCode') ?: '+63') . $number);
}

/** Sign-up and Account Settings rules for a traveler's name and new password. */
function fullNameError(string $name): ?string
{
    return $name === '' || mb_strlen($name) > 120 || preg_match('/[\p{N}\p{Cc}<>]/u', $name)
        ? 'Enter your full name (letters only, up to 120 characters).' : null;
}

/** Errors for the posted "password" and "confirm_password" fields, keyed by field; empty when both are fine. */
function newPasswordErrors(): array
{
    $password = postPassword('password');
    if (mb_strlen($password) < 8 || !bcryptSafe($password) || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return ['password' => 'Use 8-72 characters with at least one letter and one number.'];
    }
    return $password === postPassword('confirm_password') ? [] : ['confirm_password' => 'The passwords do not match.'];
}

/** Capitalizes the first letter of each word ("john carl" → "John Carl") and leaves the other letters as typed. */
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

/** Remembers a valid ?next= page so signing in returns the traveler to it (for example an open booking dialog). */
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

/** A labelled input in the booking dialog's field style; $wide spans both form columns. */
function input(string $label, string $name, mixed $value, array $errors = [], string $attrs = '', bool $wide = false): string
{
    return '<label' . ($wide ? ' class="wide"' : '') . '>' . e($label) . '<input name="' . e($name) . '" value="' . e($value) . '" '
        . $attrs . invalid($errors, $name) . '>' . fieldError($errors, $name) . '</label>';
}

/** A password input with the Guild Portal's show/hide button; the button sits outside the label so the field's name stays the label. */
function passwordInput(string $label, string $name, array $errors, string $attrs): string
{
    return '<div class="inquiry-field wide"><label for="' . e($name) . '">' . e($label) . '</label><span class="password-field">'
        . '<input type="password" id="' . e($name) . '" name="' . e($name) . '" ' . $attrs . invalid($errors, $name) . '>'
        . passwordVisibilityButton($name) . '</span>' . fieldError($errors, $name) . '</div>';
}

function select(string $label, string $name, array $options, string $selected, array $errors = []): string
{
    $html = '<label>' . e($label) . '<select name="' . e($name) . '"' . invalid($errors, $name) . '>';
    foreach ($options as $value => $text) {
        $html .= '<option value="' . e($value) . '"' . ((string) $value === $selected ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    return $html . '</select>' . fieldError($errors, $name) . '</label>';
}

/** Countdown markup; js/account.js keeps it live every second. Payment deadlines end at 23:59 Philippine time. */
function countdown(string $date, bool $endOfDay): string
{
    $target = new DateTimeImmutable($date . ($endOfDay ? ' 23:59:59' : ' 00:00:00'), new DateTimeZone(BOOKING_TIME_ZONE));
    $left = (new DateTimeImmutable('now', $target->getTimezone()))->diff($target);
    $text = $left->invert ? 'Passed' : "{$left->days}d {$left->h}h {$left->i}m";
    return '<span class="account-countdown' . ($left->invert ? ' overdue' : '') . '" data-countdown="'
        . e($target->format(DATE_ATOM)) . '">' . e($text) . '</span>';
}

/** Opens a traveler page (My Bookings, booking details, Tour departures, Account Settings): the logo at the top left, the account
 *  icon at the top right and a page heading, without the site navigation or footer. Sign-in pages pass $chrome = false: only the
 *  logo and their card, centred like the Guild Portal sign-in. Traveler pages get the Guild Portal background and its dark/light
 *  theme (js/theme.js). $styles are extra stylesheet paths; $scripts are extra js/ files
 *  by name, loaded before js/account.js; $intro is a line under the heading. */
function pageStart(string $title, string $eyebrow = '', bool $chrome = true, array $styles = [], array $scripts = [], string $intro = ''): void
{
    $customer = currentCustomer();
    // Signed in: js/account.js turns this link into the profile icon menu (name, pages, sign out).
    $accountLink = '<a class="account-link" href="' . ($customer ? 'bookings.php' : 'login.php') . '"' . ($customer
        ? ' data-name="' . e($customer['full_name']) . '" data-csrf="' . e($_SESSION['csrf']) . '">My Bookings' : '>Sign in') . '</a>';
    $flash = $_SESSION['flash'] ?? '';
    unset($_SESSION['flash']);
    $version = static fn(string $file): int => filemtime(dirname(__DIR__) . "/$file");
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> | Teyvat Travel Services</title>
    <link rel="icon" href="image/site-icon.png" type="image/png">
    <link rel="stylesheet" href="css/company.css?v=7">
    <link rel="stylesheet" href="css/company-media.css">
    <link rel="stylesheet" href="css/inquiry.css?v=13">
<?php foreach ($styles as $style): ?>
    <link rel="stylesheet" href="<?= e($style) ?>?v=<?= $version($style) ?>">
<?php endforeach; ?>
    <link rel="stylesheet" href="css/account.css?v=<?= $version('css/account.css') ?>">
<?php if ($chrome): ?>
    <script src="js/theme.js?v=<?= $version('js/theme.js') ?>"></script>
<?php endif; ?>
<?php foreach (['email-field', 'phone-field', ...$scripts, 'account'] as $script): ?>
    <script src="js/<?= $script ?>.js?v=<?= $version("js/$script.js") ?>" defer></script>
<?php endforeach; ?>
</head>
<body class="landing-page account-page<?= $chrome ? ' traveler-page' : '' ?>">
<a class="auth-home" href="company.html" aria-label="Back to Teyvat Travel Services"><img src="../shared/image/home-imgLogo12.png" alt="" width="76" height="51"></a>
<?php if ($chrome): ?><header class="account-bar"><?= $accountLink ?></header><?php endif; ?>
<main id="main" class="account-world<?= $chrome ? '' : ' account-auth' ?>">
    <?php if (is_string($flash) && $flash !== ''): ?><p class="inquiry-status account-flash" role="status"><?= e($flash) ?></p><?php endif; ?>
    <?php if ($chrome): ?>
    <header class="section-head">
        <span class="eyebrow"><?= e($eyebrow) ?></span><h1><?= e($title) ?></h1>
        <?php if ($intro !== ''): ?><p class="account-intro"><?= e($intro) ?></p><?php endif; ?>
    </header>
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
