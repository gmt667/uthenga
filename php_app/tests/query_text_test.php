<?php
/**
 * A bound value compared with text written in the query fails on the live database ("Illegal mix of collations"),
 * and only there. Text next to a bound value has to be marked BINARY. This reads every query in the site.
 */
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
$bad = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
    $path = substr((string) $file, strlen($root) + 1);
    if (!str_ends_with($path, '.php') || preg_match('~^(tests|tools)/~', $path)) continue;
    foreach (token_get_all((string) file_get_contents((string) $file)) as $t) {
        if (!is_array($t) || !in_array($t[0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true) || !str_contains($t[1], '?') || !preg_match('/\b(SELECT|UPDATE|INSERT|DELETE|WHERE|SET)\b/', $t[1])) continue;
        $sql = $t[1][0] === "'" ? str_replace("\\'", "'", substr($t[1], 1, -1)) : trim(str_replace('\\"', "'", $t[1]), '"');
        $sql = str_replace('"', "'", $sql); // both kinds of quotes write text
        if (preg_match("/\?\s*(?:=|<>|!=|<=>|LIKE|REGEXP)\s*'|'\s*(?:=|<>|!=)\s*\?|\?\s*(?:NOT\s+)?IN\s*\(\s*'|(?:COALESCE|IFNULL|CONCAT|NULLIF)\((?=[^()]*\?)[^()]*(?<!BINARY )'[^']*'[^()]*\)|,\s*'[^']*'\s*,\s*\?\)(?=[^'(]*WHERE)/", $sql, $m)) $bad[] = $path . ':' . $t[2] . '  ' . $m[0];
    }
}
echo $bad ? "FAIL text beside a bound value:\n  " . implode("\n  ", $bad) . "\n" : "PASS no query compares a bound value with written text\n";
exit($bad ? 1 : 0);
