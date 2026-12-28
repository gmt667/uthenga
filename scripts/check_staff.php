<?php
/**
 * Why can a member of staff not sign in? Looks only, changes nothing, and never shows a password.
 *   php scripts/check_staff.php
 */
if (PHP_SAPI !== 'cli') exit(1);
chdir(__DIR__ . '/../php_app');
require 'config.php';
require 'db.php';
require 'includes/predefined_staff.php';
$hide = static fn(string $m): string => preg_replace('/(?<=^..)[^@]+/', '***', $m);
$set = UthengaPredefinedStaff::all();
foreach (['SUPER_ADMIN' => 'Super admin', 'ADMIN' => 'Admin'] as $key => $name) {
    $email = strtolower(trim((string) uthenga_env("UTHENGA_{$key}_EMAIL", '')));
    $length = strlen((string) uthenga_env("UTHENGA_{$key}_PASSWORD", ''));
    echo "\n$name on the server: ";
    if ($email === '' && $length === 0) { echo "not set\n"; continue; }
    echo $hide($email), ', password of ', $length, ' characters', isset($set[$email]) ? '' : ', NOT USED (needs its own real email and ' . UthengaPredefinedStaff::MIN_LENGTH . ' characters or more)', "\n";
}
echo "\nStaff accounts:\n";
foreach (dbQuery('SELECT u.id, u.email, u.role, u.is_approved, u.must_change_pw, u.password_hash, u.two_factor_enabled, p.permissions FROM users u LEFT JOIN admin_permissions p ON p.user_id = u.id WHERE u.role IN (?, ?) ORDER BY u.role DESC', [ROLE_ADMIN, ROLE_SUPER_ADMIN]) as $u) {
    $rights = count(json_decode((string) $u['permissions'], true) ?: []);
    echo '  ', $hide((string) $u['email']), ', ', $u['role'], $u['is_approved'] ? '' : ', PAUSED', isset($set[strtolower($u['email'])]) ? ', password set on the server' : (UthengaPredefinedStaff::isStarterHash((string) $u['password_hash']) ? ', STARTER PASSWORD, which is switched off' : ', own password'),
        $u['must_change_pw'] ? ', must choose a password' : '', $u['two_factor_enabled'] ? ', needs a code' : '', $u['role'] === ROLE_ADMIN ? ', ' . $rights . ' rights' : '', "\n";
}
foreach ($set as $email => $s) if (($r = dbQueryOne('SELECT role FROM users WHERE email = ?', [$email])['role'] ?? null) !== $s['role']) echo '  ', $hide($email), $r === null ? ' has no account yet; it is made at the first sign-in' : ' ALREADY BELONGS TO: ' . $r, "\n";
echo "\nLast staff sign-ins:\n";
foreach (dbQuery("SELECT user_name, action, details, created_at FROM audit_logs WHERE action IN ('Admin Login', 'Failed Admin Login', 'Admin Login Failed', 'Admin Login Denied') ORDER BY id DESC LIMIT 8") as $l) echo '  ', $l['created_at'], ' ', $l['user_name'], ', ', $l['action'], ', ', preg_replace('/ip=\S+/', '', (string) $l['details']), "\n";
