<?php
/** Run in the cPanel Terminal to send Uthenga's email through a proper mail service. The key you type is not shown. */
if (PHP_SAPI !== 'cli') exit;
$file = dirname(__DIR__) . '/php_app/.env';
$ask = static function (string $label, bool $hidden = false): string {
    echo $label . ': ';
    if ($hidden) shell_exec('stty -echo');
    $value = trim((string) fgets(STDIN));
    if ($hidden) { shell_exec('stty echo'); echo "\n"; }
    return $value;
};
echo "1  Brevo (free account at brevo.com, sends as info@uthenga.co)\n2  A Gmail account with an app password\n3  Another service\n";
$choice = $argv[1] ?? $ask('Which one, 1, 2 or 3');
if (!in_array($choice, ['1', '2', '3'], true)) exit("Nothing was changed.\n");
$host = ['1' => 'smtp-relay.brevo.com', '2' => 'smtp.gmail.com'][$choice] ?? $ask('Server name');
$port = $choice === '3' ? $ask('Port, usually 587') : '587';
$user = $argv[2] ?? $ask($choice === '2' ? 'The Gmail address' : ($choice === '1' ? 'Login shown on the SMTP page in Brevo' : 'Login'));
if ($choice === '1') echo "Login: $user\n";
if ($host === '' || $user === '' || preg_match('/["\'\\\\]/', $host . $user)) exit("Something was empty or had a quote in it. Nothing was changed.\n");
// A hidden paste is easy to get wrong, so say what arrived without ever showing it.
$pass = '';
for ($try = 1; $try <= 5; $try++) {
    $pass = $ask($choice === '2' ? 'App password' : ($choice === '1' ? 'Paste the SMTP key, then press Enter (it stays hidden)' : 'Password'), true);
    $pass = preg_replace('/\x1b\[\d*~|[^\x21-\x7e]/', '', $pass); // marks a terminal adds around a paste, spaces, line ends
    $n = strlen($pass);
    $wrong = match (true) {
        $n === 0 => 'Nothing arrived. Click in the black box first, then paste.',
        (bool) preg_match('/["\'\\\\]/', $pass) => 'That has a quote or backslash in it, so it is not the key.',
        $choice === '2' && $n !== 16 => "That was $n characters. An app password has 16.",
        $choice === '1' && str_starts_with($pass, 'xkeysib-') => 'That is an API key. Use an SMTP key, from the SMTP tab in Brevo.',
        $choice === '1' && str_contains($pass, '*') => 'That is the hidden version with stars. Only a new key can be copied, so create one in Brevo.',
        $choice === '1' && str_starts_with($pass, 'xsmtpsib-') && substr_count($pass, 'xsmtpsib-') > 1 => 'The key was pasted more than once. Paste it one time.',
        $choice === '1' && !str_starts_with($pass, 'xsmtpsib-') && $n < 64 => "That was $n characters and does not look like an SMTP key. It starts with xsmtpsib- and has about 90. Copy it with the copy button in Brevo.",
        $choice === '1' && $n < 64 => "Only $n characters arrived, so part of the key is missing. Copy it again with Brevo's copy button.",
        default => '',
    };
    if ($wrong === '') { echo "Received $n characters", $choice === '1' && !str_starts_with($pass, 'xsmtpsib-') ? ', though SMTP keys usually start with xsmtpsib-' : '', ".\n"; break; }
    echo $wrong, "\n";
    if ($try === 5) exit("Nothing was changed.\n");
}
$new = ['UTHENGA_SMTP_HOST' => $host, 'UTHENGA_SMTP_PORT' => $port, 'UTHENGA_SMTP_USER' => $user, 'UTHENGA_SMTP_PASS' => $pass,
    // Gmail only sends as the account itself.
    'UTHENGA_MAIL_FROM_EMAIL' => $choice === '2' ? $user : 'info@uthenga.co'];
foreach ($new as $name => $value) putenv("$name=$value");
require dirname(__DIR__) . '/php_app/config.php';
require_once dirname(__DIR__) . '/php_app/includes/mailer.php';
$to = $ask('Your own email address, for a test');
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) exit("That is not an email address. Nothing was changed.\n");
try {
    uthenga_smtp_send(MAIL_FROM_EMAIL, $to, ['To: ' . $to, 'From: Uthenga <' . MAIL_FROM_EMAIL . '>', 'Subject: Uthenga email is working', 'Date: ' . date(DATE_RFC2822), 'Message-ID: <' . bin2hex(random_bytes(12)) . '@uthenga.co>', 'MIME-Version: 1.0', 'Content-Type: text/plain; charset=UTF-8'], "Sign-up codes from Uthenga will now come this way.\r\n");
} catch (Throwable $error) {
    $said = $error->getMessage();
    echo 'It did not work: ', $said, "\n";
    if (str_contains($said, '535')) echo "The service does not know this login and key together. Create a new key and paste that one.\n";
    exit("Nothing was changed.\n");
}
$lines = array_filter(is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [], static fn($l) => !preg_match('/^(' . implode('|', array_keys($new)) . ')=/', $l));
foreach ($new as $name => $value) $lines[] = $name . '="' . $value . '"';
$old = umask(0077);
file_put_contents($file, implode("\n", $lines) . "\n", LOCK_EX);
umask($old);
echo "Saved. A test is on its way to $to.\n";
