<?php
/** Test/bootstrap SQL splitter for simple DDL migrations; stored programs are deliberately unsupported. */
final class UthengaSqlMigrationParser
{
    public static function split(string $sql): array
    {
        $sql = preg_replace('/^\xEF\xBB\xBF/', '', $sql) ?? $sql;
        if (preg_match('/^\s*DELIMITER\b/im', $sql) || preg_match('/\bCREATE\s+(?:PROCEDURE|FUNCTION|TRIGGER|EVENT)\b/i', $sql)) {
            throw new RuntimeException('Unsupported DELIMITER or stored-program construct in guarded SQL migration.');
        }

        $statements = []; $buffer = ''; $state = 'normal'; $length = strlen($sql);
        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i]; $next = $i + 1 < $length ? $sql[$i + 1] : '';
            if ($state === 'line') {
                $buffer .= $char;
                if ($char === "\n") $state = 'normal';
                continue;
            }
            if ($state === 'block') {
                $buffer .= $char;
                if ($char === '*' && $next === '/') { $buffer .= $next; $i++; $state = 'normal'; }
                continue;
            }
            if ($state !== 'normal') {
                $buffer .= $char;
                if ($char === '\\' && $next !== '') { $buffer .= $next; $i++; continue; }
                if ($char === $state) {
                    if ($next === $state) { $buffer .= $next; $i++; continue; }
                    $state = 'normal';
                }
                continue;
            }
            if ($char === '-' && $next === '-' && ($i + 2 >= $length || ctype_space($sql[$i + 2]))) { $buffer .= $char . $next; $i++; $state = 'line'; continue; }
            if ($char === '#') { $buffer .= $char; $state = 'line'; continue; }
            if ($char === '/' && $next === '*') { $buffer .= $char . $next; $i++; $state = 'block'; continue; }
            if ($char === "'" || $char === '"' || $char === '`') { $buffer .= $char; $state = $char; continue; }
            if ($char === ';') {
                if (self::hasExecutableSql($buffer)) $statements[] = trim($buffer);
                $buffer = '';
                continue;
            }
            $buffer .= $char;
        }
        if ($state === 'line') $state = 'normal';
        if ($state !== 'normal') throw new RuntimeException('Unterminated quote or block comment in guarded SQL migration.');
        if (self::hasExecutableSql($buffer)) $statements[] = trim($buffer);
        return $statements;
    }

    private static function hasExecutableSql(string $statement): bool
    {
        $withoutBlock = preg_replace('~/\*.*?\*/~s', '', $statement) ?? '';
        $withoutLine = preg_replace('/(?:--[^\r\n]*|#[^\r\n]*)/', '', $withoutBlock) ?? '';
        return trim($withoutLine) !== '';
    }
}
