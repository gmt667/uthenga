<?php
// Shows whether the site's emails are leaving and arriving. Run in the cPanel Terminal:
//   php ~/public_html/scripts/mail_check.php              what happened to recent messages
//   php ~/public_html/scripts/mail_check.php you@mail.com send one test message
// Addresses are partly hidden and no password is ever printed.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$site = getenv('UTHENGA_SITE') ?: dirname(__DIR__) . '/php_app';
require $site . '/config.php';
require_once $site . '/includes/mailer.php';

$hide = static fn(string $text): string => preg_replace('/([\w.+-]{2})[\w.+-]*@/', '$1***@', $text);
$uapi = static function (string $call): array {
    $out = json_decode((string) shell_exec('uapi --output=json ' . $call . ' 2>/dev/null'), true);
    return $out['result'] ?? [];
};
$from = MAIL_FROM_EMAIL !== '' ? MAIL_FROM_EMAIL : SUPPORT_EMAIL;
$domain = substr(strrchr($from, '@'), 1);

if (!empty($argv[1])) {
    $sent = uthenga_send_mail($argv[1], 'Uthenga test message', '<p>This is a test from uthenga.co. Your email is working.</p>');
    echo $sent ? "handed over for delivery\n" : "REFUSED\n";
    sleep(12);
}

echo 'sender ', $from, '; mail account ', uthenga_env('UTHENGA_SMTP_HOST', '') === '' ? 'NOT SET' : 'set (' . uthenga_env('UTHENGA_SMTP_HOST', '') . ')', "\n";
echo 'mailboxes: ', implode(', ', array_column($uapi('Email list_pops')['data'] ?? [], 'email')) ?: 'none', "\n";
foreach (['MX' => [$domain, DNS_MX], 'SPF' => [$domain, DNS_TXT], 'DKIM' => ['default._domainkey.' . $domain, DNS_TXT], 'DMARC' => ['_dmarc.' . $domain, DNS_TXT], 'NS' => [$domain, DNS_NS]] as $label => [$name, $type]) {
    $found = [];
    foreach (@dns_get_record($name, $type) ?: [] as $r) {
        $value = $r['txt'] ?? $r['target'] ?? '';
        if ($label === 'SPF' && stripos($value, 'v=spf1') !== 0) continue;
        $found[] = substr($value, 0, 150);
    }
    echo str_pad($label, 6), $found ? implode(' | ', $found) : 'MISSING', "\n";
}
foreach (['validate_current_dkims', 'validate_current_spfs'] as $check) foreach ($uapi("EmailAuth {$check} domain={$domain}")['data'] ?? [] as $r) echo $check, ': ', $r['state'] ?? '?', "\n";

echo "\nlast messages\n";
$rows = $uapi('EmailTrack search success=1 defer=1 failure=1 inprogress=1 api.sort=1 api.sort_column=sendunixtime api.sort_reverse=1 api.paginate=1 api.paginate_size=14');
if (!empty($rows['errors'])) echo implode(' ', $rows['errors']), "\n";
foreach ($rows['data'] ?? [] as $r) {
    echo date('d M H:i', (int) ($r['sendunixtime'] ?? 0)), ' ', $r['type'] ?? '', ' ', $hide($r['sender'] ?? ''), ' > ', $hide($r['recipient'] ?? ''), ' | ', $hide(substr((string) ($r['message'] ?? ''), 0, 230)), "\n";
}
echo "\ncodes asked for, last 3 days\n";
foreach (dbQuery('SELECT c.created_at, c.channel, c.consumed_at IS NOT NULL AS done, c.attempts, u.email, u.email_verified_at FROM account_verification_codes c JOIN users u ON u.id = c.user_id WHERE c.created_at > DATE_SUB(NOW(), INTERVAL 3 DAY) ORDER BY c.id DESC LIMIT 10') as $r) {
    echo $r['created_at'], ' ', $r['channel'], ' ', $hide($r['email']), ' ', $r['email_verified_at'] ? 'confirmed' : 'not confirmed', "\n";
}
