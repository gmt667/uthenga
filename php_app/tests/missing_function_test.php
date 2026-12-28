<?php
/** Every function our own pages call must be written somewhere, so a careless edit cannot take a page down. */
$root = dirname(__DIR__); $made = array_flip(get_defined_functions()['internal']); $calls = [];
$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), static fn($f) => !in_array($f->getFilename(), ['vendor_lib', 'node_modules', 'cache', 'uploads', '.git'], true)));
foreach ($files as $file) {
    if ($file->getExtension() !== 'php') continue;
    $t = array_values(array_filter(token_get_all((string) file_get_contents($file->getPathname())), static fn($x) => !is_array($x) || !in_array($x[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
    foreach ($t as $i => $x) {
        if (!is_array($x) || $x[0] !== T_STRING || ($t[$i + 1] ?? '') !== '(') continue;
        $before = $t[$i - 1] ?? ''; if ($before === '&' || (is_array($before) && $before[1] === '&')) $before = $t[$i - 2] ?? '';
        $kind = is_array($before) ? $before[0] : 0;
        if ($kind === T_FUNCTION) { $made[strtolower($x[1])] = 1; continue; }
        if (in_array($kind, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW], true) || $before === '#[' || $kind === T_ATTRIBUTE) continue;
        $calls[strtolower($x[1])] ??= substr($file->getPathname(), strlen($root) + 1) . ':' . $x[2] . ' ' . $x[1];
    }
}
$missing = array_diff_key($calls, $made);
foreach ($missing as $where) echo "MISSING $where\n";
echo $missing ? "FAIL\n" : 'PASS ' . count($calls) . " functions called, all of them written\n"; exit($missing ? 1 : 0);
