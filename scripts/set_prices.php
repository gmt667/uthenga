<?php
/** Sets the price of making a poster and the dollar rate, as the owner asked: php scripts/set_prices.php poster=40000 usd=2000 */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../php_app/config.php'; require __DIR__ . '/../php_app/db.php'; require_once __DIR__ . '/../php_app/includes/auth_check.php'; require __DIR__ . '/../php_app/includes/poster_orders.php';
parse_str(implode('&', array_slice($argv, 1)), $want);
foreach (['poster' => ['poster_price_mwk', 0, 1000000], 'usd' => ['usd_mwk_rate', 500, 100000]] as $k => [$setting, $least, $most]) {
    if (!isset($want[$k])) continue;
    if (!is_numeric($want[$k]) || $want[$k] < $least || $want[$k] > $most) exit("$k must be a number from $least to $most\n");
    $was = (string) getSetting($setting, '');
    setSetting($setting, (string) (float) $want[$k]);
    logAction('Prices changed', "$setting from " . ($was === '' ? 'nothing' : $was) . ' to ' . (float) $want[$k] . ', on the server');
}
echo 'Making a poster: ', formatMWK(uthenga_poster_price()), "\nOne dollar: ", formatMWK(uthenga_usd_rate()), "\nSo: ", ut_with_usd(formatMWK(uthenga_poster_price())), ', a boost ', ut_with_usd(formatMWK(uthenga_boost_price())), "\n";
