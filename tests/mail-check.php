<?php
// Sends one test email to the account in C:/xampp/teyvat-travel/mail.php, to check the Gmail App Password:
//   C:\xampp\php\php.exe tests\mail-check.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/shared/mailer.php';

$to = (require getenv('TEYVAT_MAIL_CONFIG') ?: 'C:/xampp/teyvat-travel/mail.php')['username'];
try {
    $result = sendMail($to, 'Teyvat Travel mail check', "Sign-up verification emails can be sent from this account.\n\nTeyvat Travel Services");
    echo $result === 'sent' ? "Sent a test email to $to. Check its inbox.\n" : "No App Password in mail.php yet, so the message went to mail-log.txt.\n";
} catch (RuntimeException $error) {
    fwrite(STDERR, 'Mail check failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
