<?php
// Sends email over SMTP (Gmail), or through a Google script where a host blocks SMTP. Settings: database/config/mail.php.
// Without a password there, emails go to mail-log.txt (for local tests).
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

// Replies go to an address that cannot exist (.invalid never resolves), so they bounce instead of reaching the inbox.
const MAIL_NO_REPLY = 'no-reply@teyvat-travel.invalid';

function mailConfigPath(): string
{
    return getenv('TEYVAT_MAIL_CONFIG') ?: dirname(__DIR__) . '/database/config/mail.php';
}

// Branded HTML layout for emails; $body is trusted HTML (style its parts with the mail-* classes below).
// Mail apps in dark mode recolor emails: each band rounds its own corners and the footer shares the card color,
// so nothing shows as a mismatched block. Apps that read the dark style block use the site's night colors instead.
function mailLayout(string $heading, string $body): string
{
    $heading = htmlspecialchars($heading, ENT_QUOTES, 'UTF-8');
    return <<<HTML
    <!DOCTYPE html>
    <html lang="en"><head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark"><meta name="supported-color-schemes" content="light dark">
    <style>
        @media (prefers-color-scheme: dark) {
            .mail-page { background: #0b1220 !important; }
            .mail-card { background: #152139 !important; color: #e6ebf2 !important; }
            .mail-heading { color: #ffe3a0 !important; }
            .mail-box { background: #1d2b45 !important; border-color: #33435f !important; color: #e6ebf2 !important; }
            .mail-label { color: #a9b4c4 !important; }
            .mail-footer { border-color: #2a3954 !important; color: #8d99aa !important; }
        }
    </style>
    </head><body class="mail-page" style="margin:0;padding:0;background:#eef1f5;">
    <table role="presentation" class="mail-page" width="100%" cellpadding="0" cellspacing="0" style="background:#eef1f5;">
    <tr><td align="center" style="padding:32px 12px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;font-family:Arial,Helvetica,sans-serif;">
            <tr><td style="background:#152139;border-radius:16px 16px 0 0;padding:24px 32px;text-align:center;">
                <img src="cid:teyvat-logo" width="180" height="121" alt="Teyvat Travel Services" style="display:block;margin:0 auto;border:0;">
            </td></tr>
            <tr><td class="mail-card" style="background:#ffffff;color:#1d2735;padding:32px 32px 24px;">
                <h1 class="mail-heading" style="margin:0 0 14px;font:700 22px/1.3 Georgia,'Times New Roman',serif;color:#16233a;">$heading</h1>
                $body
            </td></tr>
            <tr><td class="mail-card" style="background:#ffffff;border-radius:0 0 16px 16px;padding:0 32px 20px;">
                <p class="mail-footer" style="margin:0;padding-top:16px;border-top:1px solid #e3e8ef;font-size:12px;line-height:1.5;color:#7a8594;text-align:center;">
                    Teyvat Travel Services &middot; This is an automated message, please do not reply.
                </p>
            </td></tr>
        </table>
    </td></tr>
    </table>
    </body></html>
    HTML;
}

// Inline style of a highlighted box in an email body (add class="mail-box" for the dark colors).
const MAIL_BOX = 'border:1px solid #dfe4ec;border-left:4px solid #e6b93a;border-radius:12px;background:#f5f7fa;color:#16233a;';

// Site logo for the email header (transparent, so it sits on the header color in light or dark mode; sent inside the email as cid:teyvat-logo).
const MAIL_LOGO = __DIR__ . '/image/mail-logo.png';

// Content headers and CRLF body: plain text, or text and HTML as alternatives (mail apps pick the one they can show),
// sent together with the logo the HTML shows.
function mailBody(string $text, ?string $html): array
{
    $text = str_replace(["\r\n", "\n"], ["\n", "\r\n"], $text);
    if ($html === null) return [['Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: 8bit'], $text];
    [$related, $alternative] = ['teyvat-r-' . bin2hex(random_bytes(12)), 'teyvat-a-' . bin2hex(random_bytes(12))];
    return [["Content-Type: multipart/related; boundary=\"$related\""],
        "--$related\r\nContent-Type: multipart/alternative; boundary=\"$alternative\"\r\n\r\n"
        . "--$alternative\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n$text\r\n"
        . "--$alternative\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html)) . "--$alternative--\r\n"
        // No file name, so mail apps show the logo in the header only, not as a download.
        . "--$related\r\nContent-Type: image/png\r\nContent-Transfer-Encoding: base64\r\nContent-ID: <teyvat-logo>\r\n"
        . "Content-Disposition: inline\r\n\r\n"
        . chunk_split(base64_encode(file_get_contents(MAIL_LOGO))) . "--$related--"];
}

// Hands the email to the Google script of the mail account (database/config/mail-script.gs).
function sendMailByScript(array $config, string $to, string $subject, string $text, ?string $html): string
{
    // No PHP warning here: it would put the script's secret address in the log.
    $reply = @file_get_contents($config['script'], false, stream_context_create(['http' => [
        'method' => 'POST',
        'header' => 'Content-Type: application/json',
        'content' => json_encode([
            'to' => $to,
            'subject' => $subject,
            'text' => $text,
            'html' => $html,
            'name' => $config['from_name'] ?? 'Teyvat Travel Services',
            'replyTo' => MAIL_NO_REPLY,
            'logo' => base64_encode(file_get_contents(MAIL_LOGO)),
        ]),
        'timeout' => 30,
    ]]));
    if ($reply !== 'sent') throw new RuntimeException('The Google mail script did not send the email.');
    return 'sent';
}

// Returns 'sent', or 'logged' when no mail account is set. Throws on failure.
function sendMail(string $to, string $subject, string $text, ?string $html = null): string
{
    $configPath = mailConfigPath();
    $config = is_readable($configPath) ? require $configPath : [];
    if (!empty($config['script'])) return sendMailByScript($config, $to, $subject, $text, $html);
    $password = str_replace(' ', '', $config['password'] ?? ''); // App Passwords are shown with spaces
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
            if (($part[3] ?? ' ') === ' ') break; // last line of the reply
        }
        if (!str_starts_with($reply, $expected)) throw new RuntimeException('Mail server refused: ' . trim($reply));
    };
    $from = $config['username'];
    $headers = [
        'From: ' . mb_encode_mimeheader($config['from_name'] ?? 'Teyvat Travel Services') . " <$from>",
        "To: <$to>",
        'Reply-To: ' . mb_encode_mimeheader('Do not reply') . ' <' . MAIL_NO_REPLY . '>',
        'Auto-Submitted: auto-generated', // tells vacation responders not to answer
        'Subject: ' . mb_encode_mimeheader($subject),
        'Date: ' . date(DATE_RFC2822),
        'MIME-Version: 1.0',
    ];
    [$contentHeaders, $body] = mailBody($text, $html);
    $headers = [...$headers, ...$contentHeaders];
    // Double a leading dot so a line can't end the message.
    $body = preg_replace('/^\./m', '..', $body);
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