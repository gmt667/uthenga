<?php
// Adds the domain records Brevo needs to send as uthenga.co. Run in the cPanel Terminal. Safe to run twice.
//   php mail_dns.php          show what would change
//   php mail_dns.php apply    save a copy of the current records, then make the change
if (PHP_SAPI !== 'cli') exit;
const ZONE = 'uthenga.co';
$want = [
    ['uthenga.co.', 'TXT', 'brevo-code:018884f6291d07b11a97aef8d045b3ec', 'brevo-code:'],
    ['brevo1._domainkey.uthenga.co.', 'CNAME', 'b1.uthenga-co.dkim.brevo.com.', ''],
    ['brevo2._domainkey.uthenga.co.', 'CNAME', 'b2.uthenga-co.dkim.brevo.com.', ''],
    ['_dmarc.uthenga.co.', 'TXT', 'v=DMARC1; p=none; rua=mailto:rua@dmarc.brevo.com', 'v=DMARC1'],
];
$uapi = static function (string $call): array {
    $raw = (string) shell_exec('uapi --output=json ' . $call . ' 2>/dev/null');
    return [json_decode($raw, true)['result'] ?? [], $raw];
};
[$zone, $raw] = $uapi('DNS parse_zone zone=' . ZONE);
if (empty($zone['data'])) exit('Could not read the domain records. ' . implode(' ', $zone['errors'] ?? []) . "\n");
$serial = null;
$now = [];
foreach ($zone['data'] as $line) {
    if (($line['type'] ?? '') !== 'record') continue;
    $data = array_map('base64_decode', $line['data_b64'] ?? []);
    $name = strtolower(base64_decode($line['dname_b64'] ?? ''));
    if (!str_ends_with($name, '.')) $name = ($name === '@' || $name === '' ? '' : $name . '.') . ZONE . '.';
    if ($line['record_type'] === 'SOA') $serial = $data[2];
    $now[] = ['line' => $line['line_index'], 'name' => $name, 'type' => $line['record_type'], 'value' => $line['record_type'] === 'TXT' ? implode('', $data) : ($data[0] ?? '')];
}
if ($serial === null) exit("Could not find the serial number of the zone. Nothing was changed.\n");
$args = [];
foreach ($want as [$name, $type, $value, $start]) {
    $same = array_values(array_filter($now, static fn($r) => $r['name'] === $name && ($type === 'CNAME' || ($r['type'] === $type && stripos($r['value'], $start) === 0))));
    if (count($same) > 1 || ($same && $same[0]['type'] !== $type)) exit("$name already has other records. Nothing was changed.\n");
    if ($same && rtrim($same[0]['value'], '.') === rtrim($value, '.')) { echo "already there  $name\n"; continue; }
    $record = ['dname' => $name, 'ttl' => 3600, 'record_type' => $type, 'data' => [$value]];
    if ($same) { echo "change  $name\n   from  {$same[0]['value']}\n   to    $value\n"; $args[] = 'edit=' . escapeshellarg(json_encode(['line_index' => $same[0]['line']] + $record, JSON_UNESCAPED_SLASHES)); }
    else { echo "add     $type $name  $value\n"; $args[] = 'add=' . escapeshellarg(json_encode($record, JSON_UNESCAPED_SLASHES)); }
}
if (!$args) exit("Nothing to do.\n");
if (($argv[1] ?? '') !== 'apply') exit("Nothing was changed yet.\n");
$keep = getenv('HOME') . '/backups/dns-' . date('Ymd-His') . '.json';
if (!file_put_contents($keep, $raw)) exit("Could not save a copy first. Nothing was changed.\n");
chmod($keep, 0600);
[$done] = $uapi('DNS mass_edit_zone zone=' . ZONE . ' serial=' . escapeshellarg((string) $serial) . ' ' . implode(' ', $args));
echo !empty($done['status']) ? "Saved. The old records are in $keep\n" : 'Refused: ' . implode(' ', $done['errors'] ?? ['no answer']) . "\n";
