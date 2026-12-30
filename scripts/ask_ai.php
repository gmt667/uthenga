<?php
/**
 * Asks Uthenga AI from the command line, the way a visitor would.
 *   php scripts/ask_ai.php "How far is Zomba from Blantyre?"     one question; join a talk with >>
 *   php scripts/ask_ai.php --file questions.txt                   one on each line
 *   php scripts/ask_ai.php --places                               guide places that land in the wrong district
 */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../php_app/config.php'; require __DIR__ . '/../php_app/db.php'; require __DIR__ . '/../php_app/includes/amai.php';
if (($argv[1] ?? '') === '--places') {
    foreach ([...AMAI_TOWNS, ...array_keys(UTHENGA_GUIDE), 'Phalombe', 'Chiradzulu', 'Neno', 'Likoma', 'Liwonde', 'Mponela', 'Limbe', 'Luchenza'] as $n) {
        $p = uthenga_map_find($n); $d = uthenga_map_find(UTHENGA_GUIDE[$n][0] ?? '' ?: $n);
        if (!$p) echo "none   $n\n"; elseif ($d && ($km = uthenga_map_metres($p['lat'], $p['lng'], $d['lat'], $d['lng']) / 1000) > 70 || !$p['exact']) printf("look   %s is %s (%s), %.0f km from %s, near %s\n", $n, $p['name'], $p['kind'], $km ?? 0, $d['name'] ?? '?', $p['town']);
    }
    exit;
}
define('UTHENGA_AI_TRYING', true);
foreach (($argv[1] ?? '') === '--file' ? file($argv[2]) : array_slice($argv, 1) as $line) {
    $memory = [];
    foreach (array_filter(array_map('trim', explode('>>', $line))) as $q) {
        $t = microtime(true); $a = UthengaAmai::answer($q, $memory);
        printf("Q %s\nA %s (%.2fs)\n", $q, $a['reply'], microtime(true) - $t);
        foreach (array_slice($a['items'], 0, 4) as $i) echo '  - ' . implode(' | ', array_filter([$i['title'], $i['about'], $i['price'], $i['left']])) . "\n";
    }
}
