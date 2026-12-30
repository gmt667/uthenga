<?php
/** Every kwacha price we send out carries its dollar price once, rounded the way a dollar card is charged. */
require __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/money.php';
$rate = uthenga_usd_rate();
$bad = 0;
if ($rate <= 0) { echo ut_with_usd('MK 5,000') === 'MK 5,000' ? "OK, no dollar rate set\n" : "WRONG without a rate\n"; exit; }
$d = static function (float $mwk): string { $u = uthenga_usd_from_mwk($mwk); return '($' . number_format($u, floor($u) === $u ? 0 : 2) . ')'; };
foreach ([
    'MK 40,000' => 'MK 40,000 ' . $d(40000), 'From MK 1,500, and free over MK 25,000.' => 'From MK 1,500 ' . $d(1500) . ', and free over MK 25,000 ' . $d(25000) . '.',
    '<b>MWK 7,350</b>' => '<b>MWK 7,350 ' . $d(7350) . '</b>', 'MK 0' => 'MK 0', 'MK 40,000 ($20)' => 'MK 40,000 ($20)', 'MK -5,000' => 'MK -5,000 (-' . substr($d(5000), 1), 'HMK 500' => 'HMK 500', 'No price' => 'No price', 'MK 1234.50' => 'MK 1234.50 ' . $d(1234.5), 'Mchinji, 3 km' => 'Mchinji, 3 km',
] as $in => $want) if (($got = ut_with_usd($in)) !== $want) { $bad++; echo "WRONG: $in gave $got, not $want\n"; }
if (ut_with_usd(ut_with_usd('MK 9,000')) !== ut_with_usd('MK 9,000')) { $bad++; echo "WRONG: written twice\n"; }
echo $bad ? "$bad WRONG\n" : "OK\n";
exit($bad ? 1 : 0);
