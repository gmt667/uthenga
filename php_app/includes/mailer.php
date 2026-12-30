<?php
/**
 * Outgoing email. Uses authenticated SMTP when UTHENGA_SMTP_HOST is set and the
 * server's own mail() otherwise. Sign-up depends on these messages arriving, so
 * SMTP is the recommended setup for production.
 */

/** The starter and sample accounts use made-up or other companies' addresses, and a test copy of the site must not write to anyone. */
function uthenga_mail_withheld(string $to): bool
{
    static $samples = ['grace.banda@gmail.com', 'limbani@outlook.com', 'bookings@axacoach.mw', 'safari@wildmalawi.com', 'events@lakemalawi.com', 'stay@kayamawa.com', 'phiri@giantplus.com', 'admin@uthenga.com'];
    $to = strtolower(trim($to));
    return DB_NAME === 'uthenga_rehearsal' || uthenga_env('UTHENGA_MAIL', '') === 'off'
        || in_array($to, $samples, true) || preg_match('/@(?:[\w.-]+\.)?(?:test|invalid|example(?:\.(?:com|org|net))?)$/', $to) === 1;
}

/**
 * Whether a message sent since $since came back undelivered.
 * Mail servers answer within seconds, and the answer lands in the sender's own mailbox.
 * @return string '' when nothing came back, 'unknown' when the address does not exist, 'refused' for anything else
 */
function uthenga_mail_returned(string $to, int $since): string
{
    $from = MAIL_FROM_EMAIL !== '' ? MAIL_FROM_EMAIL : SUPPORT_EMAIL;
    [$box, $domain] = array_pad(explode('@', $from, 2), 2, '');
    $home = rtrim((string) uthenga_env('UTHENGA_MAIL_HOME', dirname(__DIR__, 3) . '/mail'), '/');
    foreach (["$home/$domain/$box/new", "$home/$domain/$box/cur", "$home/new", "$home/cur"] as $folder) {
        foreach (@scandir($folder, SCANDIR_SORT_DESCENDING) ?: [] as $name) {
            if ((int) $name < $since) { if ((int) $name > 0) break; continue; } // names start with the time of arrival
            $text = (string) @file_get_contents($folder . '/' . $name, false, null, 0, 12000);
            if (!preg_match('/^X-Failed-Recipients:\s*(.+)$/mi', $text, $who) || strcasecmp(trim($who[1]), $to) !== 0) continue;
            return preg_match('/\b5\.1\.[0-3]\b|does not exist|no such user|user unknown|unrouteable|domain may not exist/i', $text) ? 'unknown' : 'refused';
        }
    }
    return '';
}

function uthenga_mail_deliver(string $to, string $subject, string $html, string $text = '', array $moreHeaders = []): bool
{
    $from = MAIL_FROM_EMAIL !== '' ? MAIL_FROM_EMAIL : SUPPORT_EMAIL;
    if ($from === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        error_log('[Uthenga mail] Missing sender or invalid recipient.');
        return false;
    }
    if (uthenga_mail_withheld($to)) return true;
    require_once __DIR__ . '/money.php';
    [$html, $text] = [ut_with_usd($html), ut_with_usd($text)];
    $clean = static fn(string $value): string => trim(preg_replace('/[\r\n]+/', ' ', $value));
    // Plain words stay plain: needless encoding makes spam filters suspicious.
    $encode = static fn(string $value): string => preg_match('/^[\x20-\x7e]*$/', $clean($value)) ? $clean($value) : '=?UTF-8?B?' . base64_encode($clean($value)) . '?=';
    if ($text === '') {
        $text = trim(html_entity_decode(strip_tags(preg_replace('~<(?:br|/p|/tr|/h\d|/div)[^>]*>~i', "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    if (stripos($html, '<html') === false) $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>' . htmlspecialchars($clean($subject), ENT_QUOTES, 'UTF-8') . '</title></head><body>' . $html . '</body></html>';
    $boundary = 'uth-' . bin2hex(random_bytes(12));
    $headers = [
        'From: ' . $encode(MAIL_FROM_NAME) . ' <' . $from . '>',
        'Reply-To: ' . SUPPORT_EMAIL,
        'MIME-Version: 1.0',
        'Auto-Submitted: auto-generated',
        'Date: ' . date(DATE_RFC2822),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($from, '@'), 1) . '>',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ...array_map($clean, $moreHeaders),
    ];
    $body = '';
    foreach (['text/plain' => $text, 'text/html' => $html] as $type => $content) {
        $body .= "--{$boundary}\r\nContent-Type: {$type}; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . quoted_printable_encode(preg_replace('/\r\n|\r|\n/', "\r\n", $content)) . "\r\n";
    }
    $body .= "--{$boundary}--\r\n";

    try {
        // The return address must be on our own domain too, or receivers trust the message less.
        if (!preg_match('/^[\w.+-]+@[\w.-]+$/', $from)) throw new RuntimeException('The sender address is not valid.');
        if (uthenga_env('UTHENGA_SMTP_HOST', '') !== '') {
            try {
                uthenga_smtp_send($from, $to, array_merge(['To: ' . $to, 'Subject: ' . $encode($subject)], $headers), $body);
                return true;
            } catch (Throwable $error) { // Better in the spam folder than not sent at all.
                error_log('[Uthenga mail] The mail service failed, using the server instead. ' . $error->getMessage());
            }
        }
        $sent = @mail($to, $encode($subject), $body, implode("\r\n", $headers), '-f' . $from);
        if (!$sent) error_log('[Uthenga mail] The local mail transport refused a message.');
        return $sent;
    } catch (Throwable $error) {
        error_log('[Uthenga mail] ' . $error->getMessage());
        return false;
    }
}

function uthenga_smtp_send(string $from, string $to, array $headers, string $body): void
{
    $host = (string) uthenga_env('UTHENGA_SMTP_HOST', '');
    $port = (int) uthenga_env('UTHENGA_SMTP_PORT', 587);
    $implicitTls = $port === 465;
    $socket = @stream_socket_client(($implicitTls ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $error, 10);
    if (!$socket) throw new RuntimeException('SMTP connection failed: ' . $error);
    stream_set_timeout($socket, 15);

    $talk = static function (?string $command, array $expected) use ($socket): string {
        if ($command !== null) fwrite($socket, $command . "\r\n");
        $reply = '';
        while (($line = fgets($socket, 1024)) !== false) {
            $reply .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') break;
        }
        // Never log the command itself: it may carry credentials.
        if (!in_array((int) substr($reply, 0, 3), $expected, true)) throw new RuntimeException('SMTP server replied: ' . trim(substr($reply, 0, 160)));
        return $reply;
    };

    try {
        $name = parse_url(BASE_URL, PHP_URL_HOST) ?: 'localhost';
        $talk(null, [220]);
        $capabilities = $talk('EHLO ' . $name, [250]);
        $secure = $implicitTls;
        if (!$secure && stripos($capabilities, 'STARTTLS') !== false) {
            $talk('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('SMTP TLS negotiation failed.');
            $talk('EHLO ' . $name, [250]);
            $secure = true;
        }
        $user = (string) uthenga_env('UTHENGA_SMTP_USER', '');
        if ($user !== '') {
            if (!$secure) throw new RuntimeException('Refusing to send the SMTP password without TLS.');
            $talk('AUTH LOGIN', [334]);
            $talk(base64_encode($user), [334]);
            $talk(base64_encode((string) uthenga_env('UTHENGA_SMTP_PASS', '')), [235]);
        }
        $talk('MAIL FROM:<' . $from . '>', [250]);
        $talk('RCPT TO:<' . $to . '>', [250, 251]);
        $talk('DATA', [354]);
        $talk(preg_replace('/^\./m', '..', implode("\r\n", $headers) . "\r\n\r\n" . $body) . "\r\n.", [250]);
        fwrite($socket, "QUIT\r\n");
    } finally {
        fclose($socket);
    }
}
