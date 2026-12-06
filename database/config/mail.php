<?php
// Gmail account that sends traveler sign-up verification codes (read by ITE1/shared/mailer.php).
// Put a Gmail App Password between the quotes: Google Account > Security > 2-Step Verification > App passwords
// (https://myaccount.google.com/apppasswords). Never your normal Gmail password.
// While it is empty, codes are written to mail-log.txt in this folder instead of being emailed.
return [
    'host' => 'smtp.gmail.com',
    'port' => 465,
    'username' => 'jonhcarl43@gmail.com',
    'password' => 'hvrn crtt kltw fllo',
    'from_name' => 'Teyvat Travel Services',
];