<?php
// Email codes: "send" emails a 6-digit code, "confirm" checks it. POST JSON with X-CSRF-Token.
// Signed out it verifies a sign-up email, or with "purpose": "reset" the email of an account resetting its password;
// signed in (Account Settings) it confirms a mobile number change, sent to the account's email.
require_once dirname(__DIR__) . '/includes/customer.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function verifyReply(int $status, string $message, array $extra = []): never
{
    http_response_code($status);
    exit(json_encode(['success' => $status === 200, 'message' => $message] + $extra));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    verifyReply(405, 'Method not allowed.');
}
if (!startCustomerSession() || !validCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    verifyReply(403, 'Your session expired. Reload the page and try again.');
}
$input = json_decode(file_get_contents('php://input'), true);
$email = is_string($input['email'] ?? null) ? strtolower(trim($input['email'])) : '';
$customer = currentCustomer();
if ($customer) $email = $customer['email'];
$purpose = $customer ? 'phone' : (($input['purpose'] ?? '') === 'reset' ? 'reset' : 'signup');

try {
    if (($input['action'] ?? '') === 'send') {
        $check = ['signup' => 'signUpEmailError', 'reset' => 'resetEmailError'][$purpose] ?? null;
        if ($check && ($error = $check($email))) verifyReply(422, $error);
        $logged = sendEmailCode($email, $purpose) === 'logged';
        verifyReply(200, $logged
            ? 'Email sending is not set up yet, so the code was written to mail-log.txt (see database/config).'
            : "We sent a 6-digit code to $email. It expires in " . EMAIL_CODE_MINUTES . ' minutes.', ['logged' => $logged]);
    }
    if (($input['action'] ?? '') === 'confirm') {
        $code = is_string($input['code'] ?? null) ? preg_replace('/\s+/', '', $input['code']) : '';
        if (!preg_match('/\A[0-9]{6}\z/', $code)) verifyReply(422, 'Enter the 6-digit code from the email.');
        // newCode: this code is used up (no attempts left or expired), so the page asks for a new one.
        if ($error = confirmEmailCode($email, $code)) verifyReply(422, $error, ['newCode' => !isset($_SESSION['email_code'])]);
        verifyReply(200, 'Email verified.');
    }
    verifyReply(400, 'Unknown action.');
} catch (InvalidArgumentException $error) {
    verifyReply(429, $error->getMessage());
} catch (RuntimeException $error) {
    error_log('Sign-up email code: ' . $error->getMessage());
    verifyReply(503, 'We could not send the code right now. Try again in a few minutes.');
}
