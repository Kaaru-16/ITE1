<?php
// Sign-up email verification for register.php: {"action":"send","email":…} emails a 6-digit code,
// {"action":"confirm","email":…,"code":…} checks it. POST JSON with the session's CSRF token in X-CSRF-Token.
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

try {
    if (($input['action'] ?? '') === 'send') {
        if ($error = signUpEmailError($email)) verifyReply(422, $error);
        $logged = sendEmailCode($email) === 'logged';
        verifyReply(200, $logged
            ? 'Email sending is not set up yet, so the code was written to mail-log.txt (see C:/xampp/teyvat-travel).'
            : "We sent a 6-digit code to $email. It expires in " . EMAIL_CODE_MINUTES . ' minutes.', ['logged' => $logged]);
    }
    if (($input['action'] ?? '') === 'confirm') {
        $code = is_string($input['code'] ?? null) ? preg_replace('/\s+/', '', $input['code']) : '';
        if (!preg_match('/\A[0-9]{6}\z/', $code)) verifyReply(422, 'Enter the 6-digit code from the email.');
        if ($error = confirmEmailCode($email, $code)) verifyReply(422, $error);
        verifyReply(200, 'Email verified.');
    }
    verifyReply(400, 'Unknown action.');
} catch (InvalidArgumentException $error) {
    verifyReply(429, $error->getMessage());
} catch (RuntimeException $error) {
    error_log('Sign-up email code: ' . $error->getMessage());
    verifyReply(503, 'We could not send the code right now. Try again in a few minutes.');
}
