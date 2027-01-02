<?php
/**
 * Run in the cPanel Terminal to put a payment service's keys on the server. Nothing you type is shown.
 *   php scripts/set_payments.php               asks which service
 *   php scripts/set_payments.php paychangu
 *   php scripts/set_payments.php onekhusa
 *   php scripts/set_payments.php onekhusa off  takes its keys away
 * It only looks things up with the service to see that the keys work. It never moves money.
 */
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/php_app/config.php';
require_once dirname(__DIR__) . '/php_app/includes/payment_services.php';
$file = getenv('UTHENGA_ENV_FILE') ?: dirname(__DIR__) . '/php_app/.env';
$ask = static function (string $say, bool $hide = true, bool $need = true) use (&$ask): string {
    echo $say . ($need ? '' : ' (press Enter to leave it out)') . ': ';
    if ($hide && function_exists('shell_exec')) shell_exec('stty -echo 2>/dev/null');
    $line = fgets(STDIN); if ($hide && function_exists('shell_exec')) shell_exec('stty echo 2>/dev/null');
    if ($line === false) exit("\nNothing was changed.\n");
    if ($hide) echo "\n";
    $v = preg_replace('/\x1b\[\d*~|[^\x21-\x7e]/', '', $line);
    if (preg_match('/["\'\\\\$]/', $v)) { echo "That has a mark in it that keys do not have. Copy it again.\n"; return $ask($say, $hide, $need); }
    return $v === '' && $need ? $ask($say, $hide, $need) : $v;
};
$write = static function (array $set) use ($file): void {
    $lines = array_filter(is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [], static fn($l) => !array_filter(array_keys($set), static fn($k) => str_starts_with($l, $k . '=')));
    foreach ($set as $k => $v) if ($v !== null) $lines[] = $k . '="' . $v . '"';
    $old = umask(0077); file_put_contents($file, implode("\n", $lines) . "\n", LOCK_EX); umask($old);
};
$which = strtolower((string) ($argv[1] ?? '')) ?: strtolower($ask('Which service, paychangu or onekhusa?', false));
if ($which === 'giantpay') exit("GiantPay has not opened real payments yet or published how to connect. Ask them for their developer guide first.\n");
if (!in_array($which, ['paychangu', 'onekhusa'], true)) exit("Type paychangu or onekhusa.\n");
$keys = $which === 'paychangu' ? ['TIE_PAYCHANGU_SECRET_KEY', 'TIE_PAYCHANGU_WEBHOOK_SECRET'] : ['UTHENGA_ONEKHUSA_KEY', 'UTHENGA_ONEKHUSA_SECRET', 'UTHENGA_ONEKHUSA_ORG', 'UTHENGA_ONEKHUSA_ACCOUNT', 'UTHENGA_ONEKHUSA_LIVE', 'UTHENGA_ONEKHUSA_HOOK_PAID', 'UTHENGA_ONEKHUSA_HOOK_REVERSED', 'UTHENGA_ONEKHUSA_HOOK_SENT', 'UTHENGA_ONEKHUSA_HOOK_FAILED', 'UTHENGA_ONEKHUSA_HOOK_RETURNED'];
if (($argv[2] ?? '') === 'off') { $write(array_fill_keys($keys, null)); exit("Taken away. Nothing is sent or taken with it any more.\n"); }
if ($which === 'paychangu') {
    echo "In PayChangu, open Settings, then API keys.\n";
    $set = ['TIE_PAYCHANGU_SECRET_KEY' => $ask('Secret key')];
    if (($w = $ask('Webhook secret', true, false)) !== '') $set['TIE_PAYCHANGU_WEBHOOK_SECRET'] = $w;
} else {
    echo "In OneKhusa, open Developers, then API keys.\n";
    $set = ['UTHENGA_ONEKHUSA_KEY' => $ask('API key'), 'UTHENGA_ONEKHUSA_SECRET' => $ask('API secret'), 'UTHENGA_ONEKHUSA_ORG' => $ask('Organisation ID', false), 'UTHENGA_ONEKHUSA_ACCOUNT' => $ask('Merchant account number, 8 digits', false)];
    if (!preg_match('/^\d{8}$/', $set['UTHENGA_ONEKHUSA_ACCOUNT'])) exit("The merchant account number has eight digits. Nothing was changed.\n");
    $set['UTHENGA_ONEKHUSA_LIVE'] = strtolower($ask('Are these for real money? Type yes or no', false)) === 'yes' ? '1' : '0';
    echo "Under Developers, Webhooks, each message has its own secret. Add them now or run this again later.\n";
    foreach (['HOOK_PAID' => 'payrequest.success', 'HOOK_REVERSED' => 'payrequest.reversed', 'HOOK_SENT' => 'payout.success', 'HOOK_FAILED' => 'payout.failed', 'HOOK_RETURNED' => 'payout.reversed'] as $k => $say) if (($v = $ask('Secret for ' . $say, true, false)) !== '') $set['UTHENGA_ONEKHUSA_' . $k] = $v;
}
foreach ($set as $k => $v) { putenv("$k=$v"); $_ENV[$k] = $_SERVER[$k] = $v; }
try { [$code, $said] = $which === 'paychangu' ? paychangu_call('GET', '/direct-charge/payouts/supported-banks?currency=MWK') : onekhusa_call('GET', '/core/connectors/GetAll'); $list = $which === 'paychangu' ? ($said['data'] ?? []) : $said; }
catch (RuntimeException $no) { exit($no->getMessage() . "\nNothing was changed.\n"); }
if ($code !== 200 || !is_array($list) || !$list) exit('It did not accept those keys. ' . service_reason($said, $code) . "\nNothing was changed.\n");
$write($set);
echo "The keys work. It can reach " . count($list) . " banks and networks.\nSending money is still off. Turn it on in the office under Money, Accounts and services.\n";
