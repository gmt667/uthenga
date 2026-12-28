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
    $sent = uthenga_send_mail($argv[1], 'Your Uthenga email check', '<p>Hello,</p><p>You asked us to check that email from Uthenga reaches you. It does.</p><p>Uthenga, Malawi</p>');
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

// Who may read or redirect the mail. Times only, never the contents.
foreach (array_column($uapi('Email list_pops')['data'] ?? [], 'email') as $box) {
    [$name, $at] = array_pad(explode('@', $box, 2), 2, '');
    $folder = getenv('HOME') . "/mail/$at/$name";
    if ($at !== '' && is_dir($folder)) echo $box, ': set up ', trim((string) shell_exec('stat -c %w ' . escapeshellarg($folder) . ' | cut -c1-16')), ', ', count(glob($folder . '/{new,cur}/*', GLOB_BRACE) ?: []), " messages\n";
}
foreach ($uapi("Email list_forwarders domain={$domain}")['data'] ?? [] as $r) echo 'forwards: ', $r['dest'] ?? '', ' to ', $hide($r['forward'] ?? ''), "\n";
echo "\nlast messages\n";
$rows = json_decode((string) shell_exec('cpapi2 --output=json EmailTrack search success=1 defer=1 failure=1 inprogress=1 2>/dev/null'), true)['cpanelresult'] ?? [];
if (!empty($rows['error'])) echo substr((string) $rows['error'], 0, 200), "\n";
$rows['data'] ??= [];
usort($rows['data'], static fn($x, $y) => ($y['sendunixtime'] ?? 0) <=> ($x['sendunixtime'] ?? 0));
$rows['data'] = array_slice(array_filter($rows['data'], static fn($r) => !uthenga_mail_withheld((string) ($r['recipient'] ?? ''))), 0, 14);
foreach ($rows['data'] ?? [] as $r) {
    echo date('d M H:i', (int) ($r['sendunixtime'] ?? 0)), ' ', $r['type'] ?? '', ' ', $hide($r['sender'] ?? ''), ' > ', $hide($r['recipient'] ?? ''), ' | ', $hide(substr((string) ($r['message'] ?? ''), 0, 230)), "\n";
}
// A refused message comes back to the account's own mailbox with the reason in it.
echo "\nreturned messages\n";
$home = (string) getenv('HOME');
$files = array_merge(glob($home . '/mail/new/*') ?: [], glob($home . '/mail/cur/*') ?: []);
usort($files, static fn($x, $y) => filemtime($y) <=> filemtime($x));
$shown = 0;
foreach (array_slice($files, 0, 60) as $file) {
    $text = (string) file_get_contents($file, false, null, 0, 6000);
    if (!preg_match('/^(X-Failed-Recipients|Auto-Submitted: auto-replied)/mi', $text)) continue;
    preg_match('/^X-Failed-Recipients:\s*(.+)$/mi', $text, $who);
    preg_match('/((?:SMTP error|host \S+|all hosts|Unrouteable|retry timeout|Domain \S+ has exceeded)[\s\S]{0,420})/i', $text, $why);
    echo date('d M H:i', (int) filemtime($file)), ' ', $hide(trim($who[1] ?? '?')), ' | ', $hide(trim(preg_replace('/\s+/', ' ', $why[1] ?? 'no reason given'))), "\n";
    if (++$shown === 5) break;
}
echo $shown ? '' : count($files) . " messages in the mailbox, none returned\n";
echo "\ncodes asked for, last 3 days\n";
foreach (dbQuery('SELECT c.created_at, c.channel, c.consumed_at IS NOT NULL AS done, c.attempts, u.email, u.email_verified_at FROM account_verification_codes c JOIN users u ON u.id = c.user_id WHERE c.created_at > DATE_SUB(NOW(), INTERVAL 3 DAY) ORDER BY c.id DESC LIMIT 12') as $r) {
    if (uthenga_mail_withheld((string) $r['email'])) continue;
    echo $r['created_at'], ' ', $r['channel'], ' ', $hide($r['email']), ' ', $r['email_verified_at'] ? 'confirmed' : 'not confirmed', "\n";
}
