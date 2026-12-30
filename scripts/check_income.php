<?php
/** Reads every income query once on this server and says whether the totals agree. Shows no names. Writes nothing new. */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../php_app/config.php'; require __DIR__ . '/../php_app/db.php'; require __DIR__ . '/../php_app/includes/income.php'; require __DIR__ . '/../php_app/includes/poster_orders.php';
$bad = 0; $try = static function (string $what, callable $do) use (&$bad): void { try { echo str_pad($what, 24), $do(), "\n"; } catch (Throwable $e) { $bad++; echo str_pad($what, 24), 'PROBLEM ', $e->getMessage(), "\n"; } };
foreach (uthenga_income_sources() as $k => $sql) $try($k, static fn(): string => (int) dbQueryOne("SELECT COUNT(*) AS n FROM ($sql) x")['n'] . ' lines');
$try('totals', static function (): string { $i = uthenga_income(); $l = array_sum(array_column(uthenga_income_lines(), 'earned')); $s = $i['groups']['fee']['earned'] + $i['groups']['own']['earned']; return abs($l - $s) < .01 ? 'agree' : throw new RuntimeException('do not agree'); });
$try('businesses owing', static fn(): string => uthenga_income_unpaid() > 0 ? 'some' : 'none');
$try('poster charges', static fn(): string => count(dbQuery('SELECT o.id, u.name FROM uthenga_poster_orders o LEFT JOIN users u ON u.id = o.vendor_id LIMIT 5')) . ' lines, price ' . (uthenga_poster_price() > 0 ? 'set' : 'not set, so posters are free'));
$try('covered posters', static fn(): string => count(uthenga_posters_covered('nobody')) . ' for nobody, balance ' . uthenga_vendor_balance('nobody'));
$try('charges by business', static fn(): string => count(dbQuery("SELECT c.vendor_id, (SELECT COALESCE(SUM(amount),0) FROM uthenga_poster_orders o WHERE BINARY o.vendor_id = BINARY c.vendor_id AND o.status = 'charged') AS p FROM uthenga_ticket_charges c LIMIT 5")) . ' lines');
echo $bad ? "$bad PROBLEMS\n" : "ALL FINE\n"; exit($bad ? 1 : 0);
