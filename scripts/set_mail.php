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
$choice = $ask('Which one, 1, 2 or 3');
if (!in_array($choice, ['1', '2', '3'], true)) exit("Nothing was changed.\n");
$host = ['1' => 'smtp-relay.brevo.com', '2' => 'smtp.gmail.com'][$choice] ?? $ask('Server name');
$port = $choice === '3' ? $ask('Port, usually 587') : '587';
$user = $ask($choice === '2' ? 'The Gmail address' : ($choice === '1' ? 'Login shown on the SMTP page in Brevo' : 'Login'));
$pass = $ask($choice === '2' ? 'App password' : ($choice === '1' ? 'SMTP key (not the API key)' : 'Password'), true);
if ($choice === '2') $pass = str_replace(' ', '', $pass);
if ($host === '' || $user === '' || $pass === '' || preg_match('/["\'\\\\]/', $host . $user . $pass)) exit("Something was empty or had a quote in it. Nothing was changed.\n");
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
} catch (Throwable $error) { exit('It did not work: ' . $error->getMessage() . "\nNothing was changed.\n"); }
$lines = array_filter(is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [], static fn($l) => !preg_match('/^(' . implode('|', array_keys($new)) . ')=/', $l));
foreach ($new as $name => $value) $lines[] = $name . '="' . $value . '"';
$old = umask(0077);
file_put_contents($file, implode("\n", $lines) . "\n", LOCK_EX);
umask($old);
echo "Saved. A test is on its way to $to.\n";
