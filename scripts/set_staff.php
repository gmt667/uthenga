<?php
/**
 * Run in the cPanel Terminal to choose the super admin and admin sign-ins. What you type for a password is not shown.
 *   php scripts/set_staff.php          both
 *   php scripts/set_staff.php admin    only the admin's password (or: super)
 */
if (PHP_SAPI !== 'cli') exit;
$app = dirname(__DIR__) . '/php_app';
$file = $app . '/.env';
ob_start(); // the site sets cookies when it loads; nothing may be printed before that
require $app . '/config.php';
require_once $app . '/includes/predefined_staff.php';
ob_end_clean();
if (!uthenga_db_is_available()) exit("The database is not answering. Try again in a few minutes. Nothing was changed.\n");

$ask = static function (string $label, bool $hidden = false): string {
    echo $label . ': ';
    if ($hidden) shell_exec('stty -echo');
    $line = fgets(STDIN);
    if ($hidden) { shell_exec('stty echo'); echo "\n"; }
    if ($line === false) exit("\nStopped. Nothing was changed.\n");
    return trim(preg_replace('/\x1b\[\d*~/', '', $line));
};
$people = ['SUPER_ADMIN' => ['Super admin', ROLE_SUPER_ADMIN, 'admin/super-login.php'], 'ADMIN' => ['Admin', ROLE_ADMIN, 'admin/login.php']];
$only = ['admin' => 'ADMIN', 'super' => 'SUPER_ADMIN'][strtolower($argv[1] ?? '')] ?? '';
$keep = $only !== '' ? strtolower(trim((string) uthenga_env("UTHENGA_{$only}_EMAIL", ''))) : '';
if (isset($argv[1]) && ($only === '' || $keep === '')) exit("Use: php scripts/set_staff.php admin (or super), once both have been chosen.\n");
if ($only !== '') $people = [$only => $people[$only]];
$other = $only !== '' ? (string) uthenga_env($only === 'ADMIN' ? 'UTHENGA_SUPER_ADMIN_PASSWORD' : 'UTHENGA_ADMIN_PASSWORD', '') : '';
$new = $emails = [];
echo $only !== '' ? "A new password for {$people[$only][0]}, $keep.\nIt stays hidden while you type.\n\n" : "Choose two sign-ins: one for the super admin (everything), one for the admin (daily work).\nPasswords stay hidden while you type.\n\n";
foreach ($people as $key => [$who, $role]) {
    while (true) {
        if ($only !== '') { $email = $keep; break; }
        $email = strtolower($ask("$who email"));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { echo "That is not a full email address.\n"; continue; }
        if (in_array($email, $emails, true)) { echo "Use a different email from the super admin.\n"; continue; }
        $owner = dbQueryOne('SELECT role FROM users WHERE email = ?', [$email]);
        if ($owner && $owner['role'] !== $role) { echo "That email already belongs to a {$owner['role']} account. Use another one.\n"; continue; }
        break;
    }
    while (true) {
        $password = $ask("$who password, 12 characters or more", true);
        if (strlen($password) < 12) { echo 'That was ' . strlen($password) . " characters. Use 12 or more.\n"; continue; }
        if (preg_match('/["\'\\\\]/', $password)) { echo "Leave out quotes and backslashes.\n"; continue; }
        if (in_array($password, $new, true) || $password === $other) { echo "Use a different password from the super admin.\n"; continue; }
        if ($password === $ask('Type it again', true)) { echo "Good.\n\n"; break; }
        echo "Those did not match. Start this password again.\n";
    }
    $emails[$key] = $email;
    $new["UTHENGA_{$key}_EMAIL"] = $email;
    $new["UTHENGA_{$key}_PASSWORD"] = $password;
}
$lines = array_filter(is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [], static fn($l) => !preg_match('/^\s*(' . implode('|', array_keys($new)) . ')\s*=/', $l));
foreach ($new as $name => $value) $lines[] = $name . '="' . $value . '"';
$old = umask(0077);
file_put_contents($file, implode("\n", $lines) . "\n", LOCK_EX);
umask($old);

// Try both, the same way the sign-in page does.
foreach ($new as $name => $value) putenv("$name=$value");
foreach ($people as $key => [$who, , $page]) {
    $works = UthengaPredefinedStaff::signIn($emails[$key], $new["UTHENGA_{$key}_PASSWORD"]);
    echo str_pad($who, 12), $works ? 'ready. Sign in at ' . PUBLIC_BASE_URL . $page . ' with ' . $emails[$key] : 'did NOT work. Run this again.', "\n";
}
// The sign-in page reads the file, so check the file says what was typed.
foreach ([dirname($app) . '/.env', $file] as $place) foreach (is_file($place) ? file($place, FILE_IGNORE_NEW_LINES) : [] as $l) foreach ($new as $name => $value)
    if (preg_match('/^\s*' . $name . '\s*=/', $l) && trim(substr($l, strpos($l, '=') + 1), " \t\"") !== $value) echo "WARNING: $place holds an older $name. Remove that line.\n";
echo "The starter passwords no longer work.\n";
