<?php
/**
 * Portability layer for the migration runner.
 *
 * Migration files were written over time against two collations
 * (utf8mb4_unicode_ci and utf8mb4_general_ci) and two users.id types. InnoDB
 * refuses a foreign key when either side differs, so on a clean install whole
 * modules were silently never created. Statements are adapted here, at run
 * time, to whatever the target database really uses; the files stay as-is.
 */
final class UthengaMigrationSupport
{
    /** Driver codes that only mean "this change is already in place". */
    private const ALREADY_APPLIED = [
        1050, // table exists
        1060, // duplicate column
        1061, // duplicate key name
        1062, // duplicate row (seed data)
        1068, // multiple primary key
        1091, // can't DROP; doesn't exist
        1826, // duplicate foreign key name (MySQL)
    ];

    private string $collation;
    private string $userIdType;
    private bool $isMariaDb;

    public function __construct(private PDO $pdo)
    {
        $this->isMariaDb = stripos((string)$pdo->query('SELECT VERSION()')->fetchColumn(), 'mariadb') !== false;
        $this->refresh();
    }

    /** Re-read the live schema; call after the base schema has been created. */
    public function refresh(): void
    {
        $row = $this->pdo->query(
            "SELECT column_type AS column_type_value, collation_name AS collation_value FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'id'"
        )->fetch(PDO::FETCH_ASSOC);
        $this->userIdType = strtoupper((string)($row['column_type_value'] ?? '')) ?: 'VARCHAR(30)';

        $collation = (string)($row['collation_value'] ?? '');
        if ($collation === '') {
            $collation = (string)$this->pdo->query('SELECT @@collation_database')->fetchColumn();
        }
        // Only a utf8mb4 collation can hold names, emoji and the JSON columns.
        $this->collation = str_starts_with($collation, 'utf8mb4_') ? $collation : 'utf8mb4_unicode_ci';
        $this->pdo->exec("SET NAMES utf8mb4 COLLATE {$this->collation}");
    }

    public function collation(): string { return $this->collation; }

    /** @return list<string> zero or more statements that are safe to execute here */
    public function adapt(string $sql): array
    {
        $sql = preg_replace('/\bCOLLATE(\s*=\s*|\s+)utf8mb4_(?:unicode|general)_ci\b/i', 'COLLATE$1' . $this->collation, $sql);
        $sql = preg_replace('/\bcreated_by_user_id\s+BIGINT\s+UNSIGNED\b/i', 'created_by_user_id ' . $this->userIdType, $sql);

        // SET NAMES without a collation resets the connection to the server default.
        if (preg_match('/^SET\s+NAMES\s+\'?utf8mb4\'?$/i', trim($sql))) {
            return ["SET NAMES utf8mb4 COLLATE {$this->collation}"];
        }
        // Tables that state no collation must not fall back to a different database default.
        if (preg_match('/^\s*CREATE\s+TABLE\b/i', $sql) && !preg_match('/\)\s*ENGINE\b[^)]*\bCOLLATE\b/is', $sql)
            && preg_match('/\)\s*ENGINE\s*=\s*\w+/i', $sql)) {
            $charset = preg_match('/\)\s*ENGINE\b[^)]*\bCHARSET\b/is', $sql) ? '' : ' DEFAULT CHARSET=utf8mb4';
            $sql = preg_replace('/(\)\s*ENGINE\s*=\s*\w+)(?![\s\S]*\)\s*ENGINE)/i', '$1' . $charset . ' COLLATE=' . $this->collation, $sql);
        }

        if ($this->isMariaDb || !preg_match('/^\s*ALTER\s+TABLE\b/i', $sql) || !preg_match('/\bIF\s+(?:NOT\s+)?EXISTS\b/i', $sql)) {
            return [$sql];
        }
        return $this->expandConditionalAlter($sql);
    }

    public static function isAlreadyApplied(PDOException $error): bool
    {
        $code = (int)($error->errorInfo[1] ?? 0);
        if (in_array($code, self::ALREADY_APPLIED, true)) return true;
        // MariaDB reports a duplicate constraint name as 1005 / errno 121.
        return $code === 1005 && str_contains($error->getMessage(), 'errno: 121');
    }

    /** MySQL has no ADD COLUMN IF NOT EXISTS, so evaluate each clause ourselves. */
    private function expandConditionalAlter(string $sql): array
    {
        if (!preg_match('/^\s*ALTER\s+TABLE\s+`?(\w+)`?\s+(.*)$/is', $sql, $match)) return [$sql];
        [, $table, $body] = $match;
        $statements = [];
        foreach (self::splitClauses($body) as $clause) {
            if (preg_match('/^(ADD|DROP|MODIFY|CHANGE)\s+(COLUMN|UNIQUE\s+KEY|UNIQUE\s+INDEX|INDEX|KEY|CONSTRAINT|FOREIGN\s+KEY)?\s*IF\s+(NOT\s+)?EXISTS\s+`?(\w+)`?/i', $clause, $part)) {
                $isIndex = (bool)preg_match('/INDEX|KEY$/i', $part[2]) && !preg_match('/FOREIGN/i', $part[2]);
                $exists = preg_match('/CONSTRAINT|FOREIGN/i', $part[2])
                    ? $this->exists('table_constraints', 'constraint_name', $table, $part[4])
                    : $this->exists($isIndex ? 'statistics' : 'columns', $isIndex ? 'index_name' : 'column_name', $table, $part[4]);
                if ($exists === (trim($part[3]) !== '')) continue;
                $clause = preg_replace('/\bIF\s+(?:NOT\s+)?EXISTS\s+/i', '', $clause, 1);
            }
            $statements[] = "ALTER TABLE `{$table}` {$clause}";
        }
        return $statements;
    }

    private function exists(string $view, string $column, string $table, string $name): bool
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM information_schema.{$view} WHERE table_schema = DATABASE() AND table_name = ? AND {$column} = ?");
        $stmt->execute([$table, $name]);
        return (int)$stmt->fetchColumn() > 0;
    }

    /** @return list<string> */
    private static function splitClauses(string $body): array
    {
        $clauses = []; $buffer = ''; $depth = 0; $quote = '';
        foreach (str_split($body) as $char) {
            if ($quote !== '') { if ($char === $quote) $quote = ''; }
            elseif ($char === "'" || $char === '"' || $char === '`') $quote = $char;
            elseif ($char === '(') $depth++;
            elseif ($char === ')') $depth--;
            elseif ($char === ',' && $depth === 0) { $clauses[] = trim($buffer); $buffer = ''; continue; }
            $buffer .= $char;
        }
        if (trim($buffer) !== '') $clauses[] = trim($buffer);
        return $clauses;
    }
}
