<?php
/** Says what still needs setting before going live. Shows names and yes or no, never a value. */
if (PHP_SAPI !== 'cli') exit;
require $argv[1] . '/config.php';
require_once $argv[1] . '/db.php';
foreach (['UTHENGA_SMTP_HOST', 'UTHENGA_SMTP_USER', 'UTHENGA_SMTP_PASS', 'UTHENGA_TICKET_SIGNATURE_SECRET', 'UTHENGA_SUPER_ADMIN_EMAIL', 'UTHENGA_ADMIN_EMAIL', 'UTHENGA_ADMIN_URL', 'UTHENGA_BASE_URL', 'UTHENGA_DATA_KEY', 'PAYCHANGU_SECRET_KEY', 'TIE_PAYCHANGU_SECRET_KEY', 'GOOGLE_CLIENT_ID', 'GEMINI_API_KEY'] as $name) {
    echo str_pad($name, 34), uthenga_env($name, '') !== '' ? 'set' : '-', "\n";
}
echo "Staff accounts:\n";
foreach (dbQuery("SELECT email, role, created_at FROM users WHERE role LIKE '%dmin%' ORDER BY created_at") as $u) echo '  ', $u['role'], ' ', $u['email'], ' ', $u['created_at'], "\n";
echo 'Accounts made since 1 December: ', (int) dbQueryOne("SELECT COUNT(*) AS c FROM users WHERE created_at >= '2026-12-01'")['c'], "\n";
