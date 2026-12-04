<?php
// Plain-text email over SMTP with TLS (Gmail: smtp.gmail.com:465 and an App Password), no library needed.
// The account lives in C:/xampp/teyvat-travel/mail.php, outside the web folder like db.php.
// Without a password there, messages go to mail-log.txt beside it, so sign-up can be tested locally.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

/** Sends the message; returns 'sent', or 'logged' when no mail account is set up. Throws when sending fails. */
function sendMail(string $to, string $subject, string $text): string
{
    $configPath = getenv('TEYVAT_MAIL_CONFIG') ?: 'C:/xampp/teyvat-travel/mail.php';
    $config = is_readable($configPath) ? require $configPath : [];
    $password = str_replace(' ', '', $config['password'] ?? ''); // Google shows App Passwords as "abcd efgh ijkl mnop"
    if ($password === '') {
        $log = dirname($configPath) . '/mail-log.txt';
        file_put_contents($log, date('Y-m-d H:i:s') . " To: $to | $subject\n$text\n\n", FILE_APPEND | LOCK_EX);
        return 'logged';
    }

    $socket = @stream_socket_client("ssl://{$config['host']}:{$config['port']}", $errorCode, $errorText, 15);
    if (!$socket) throw new RuntimeException("Could not reach the mail server: $errorText");
    stream_set_timeout($socket, 15);
    $command = static function (?string $line, string $expected) use ($socket): void {
        if ($line !== null) fwrite($socket, $line . "\r\n");
        $reply = '';
        while (($part = fgets($socket, 515)) !== false) {
            $reply .= $part;
            if (($part[3] ?? ' ') === ' ') break; // the last line of a reply has a space after the code
        }
        if (!str_starts_with($reply, $expected)) throw new RuntimeException('Mail server refused: ' . trim($reply));
    };
    $from = $config['username'];
    $headers = [
        'From: ' . mb_encode_mimeheader($config['from_name'] ?? 'Teyvat Travel Services') . " <$from>",
        "To: <$to>",
        'Subject: ' . mb_encode_mimeheader($subject),
        'Date: ' . date(DATE_RFC2822),
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    // Lines that start with a dot are doubled so they cannot end the message early.
    $body = preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], ["\n", "\r\n"], $text));
    try {
        $command(null, '220');
        $command('EHLO localhost', '250');
        $command('AUTH LOGIN', '334');
        $command(base64_encode($from), '334');
        $command(base64_encode($password), '235');
        $command("MAIL FROM:<$from>", '250');
        $command("RCPT TO:<$to>", '250');
        $command('DATA', '354');
        $command(implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n.", '250');
        $command('QUIT', '221');
    } finally {
        fclose($socket);
    }
    return 'sent';
}
