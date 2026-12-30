<?php
// Gmail account that sends traveler sign-up verification codes (read by ITE1/shared/mailer.php).
return [
    'host' => 'smtp.gmail.com',
    'port' => 465,
    'username' => 'teyvattravelservices@gmail.com',
    'password' => 'tzsr oxsw ttgx tcym',
    'from_name' => 'Teyvat Travel Services',
    // Address of the Google script that sends the emails on Render, which blocks SMTP (mail-script.gs). Empty on XAMPP.
    'script' => getenv('TEYVAT_MAIL_SCRIPT') ?: '',
];