<?php
/** Run in the cPanel Terminal to choose the super admin and admin sign-ins. What you type for a password is not shown. */
if (PHP_SAPI !== 'cli') exit;
$file = dirname(__DIR__) . '/php_app/.env';
$ask = static function (string $label, bool $hidden = false): string {
    echo $label . ': ';
    if ($hidden) shell_exec('stty -echo');
    $value = trim((string) fgets(STDIN));
    if ($hidden) { shell_exec('stty echo'); echo "\n"; }
    return $value;
};
$new = [];
foreach (['SUPER_ADMIN' => 'Super admin', 'ADMIN' => 'Admin'] as $key => $who) {
    do { $email = $ask($who . ' email'); } while (!filter_var($email, FILTER_VALIDATE_EMAIL) && print("That is not an email address.\n"));
    while (true) {
        $password = $ask($who . ' password, 12 characters or more', true);
        if (strlen($password) < 12 || preg_match('/["\'\\\\]/', $password)) { echo "Use 12 or more characters, without quotes or backslashes.\n"; continue; }
        if ($password === $ask('Type it again', true)) break;
        echo "Those did not match.\n";
    }
    $new["UTHENGA_{$key}_EMAIL"] = $email;
    $new["UTHENGA_{$key}_PASSWORD"] = $password;
}
if ($new['UTHENGA_SUPER_ADMIN_EMAIL'] === $new['UTHENGA_ADMIN_EMAIL']) exit("The two emails must be different. Nothing was saved.\n");
$lines = array_filter(is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [], static fn($l) => !preg_match('/^UTHENGA_(SUPER_)?ADMIN_(EMAIL|PASSWORD)=/', $l));
foreach ($new as $name => $value) $lines[] = $name . '="' . $value . '"';
$old = umask(0077);
file_put_contents($file, implode("\n", $lines) . "\n", LOCK_EX);
umask($old);
echo "Saved. You can sign in with these now.\n";
