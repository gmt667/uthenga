<?php
/**
 * Regression test for migration 075 clean-schema metadata qualification.
 * Ensures all columns selected or filtered from joined information_schema tables
 * (key_column_usage and referential_constraints) are fully qualified to prevent
 * MariaDB 1052 "Column 'referenced_table_name' in field list is ambiguous" errors.
 */

$bootstrapPath = dirname(__DIR__) . '/tools/financial_test_bootstrap.php';
$bootstrap = file_get_contents($bootstrapPath);
if ($bootstrap === false) {
    throw new RuntimeException('Financial bootstrap is missing.');
}

// 1. Verify unambiguous query in bootstrap
$expectedQuery = "SELECT k.referenced_table_name, k.referenced_column_name, r.delete_rule FROM information_schema.key_column_usage AS k JOIN information_schema.referential_constraints AS r ON r.constraint_schema = k.constraint_schema AND r.constraint_name = k.constraint_name AND r.table_name = k.table_name WHERE k.constraint_schema = DATABASE() AND k.table_name = 'uthenga_fee_rules' AND k.constraint_name = 'fk_fee_rules_created_by_user' AND k.column_name = 'created_by_user_id'";
if (!str_contains($bootstrap, $expectedQuery)) {
    throw new RuntimeException('075 metadata validation query does not fully qualify joined fields.');
}

if (str_contains($bootstrap, 'SELECT referenced_table_name, referenced_column_name, delete_rule FROM information_schema.key_column_usage')) {
    throw new RuntimeException('Ambiguous 075 metadata select remains in bootstrap.');
}

// 2. Verify all participating columns are qualified
$requiredQualified = [
    'k.referenced_table_name',
    'k.referenced_column_name',
    'r.delete_rule',
    'r.constraint_schema = k.constraint_schema',
    'r.constraint_name = k.constraint_name',
    'r.table_name = k.table_name',
    'k.constraint_schema = DATABASE()',
    'k.table_name = \'uthenga_fee_rules\'',
    'k.constraint_name = \'fk_fee_rules_created_by_user\'',
    'k.column_name = \'created_by_user_id\'',
];
foreach ($requiredQualified as $columnClause) {
    if (!str_contains($bootstrap, $columnClause)) {
        throw new RuntimeException('Missing qualified column clause in 075 validation: ' . $columnClause);
    }
}

// 3. Fixture test representing multiple joined metadata tables containing referenced_table_name
// Simulates the schema of key_column_usage (k) and referential_constraints (r),
// where both tables share column names (constraint_name, table_name, referenced_table_name, constraint_schema).
$kcuRow = [
    'constraint_schema' => 'uthenga_financial_test',
    'constraint_name' => 'fk_fee_rules_created_by_user',
    'table_name' => 'uthenga_fee_rules',
    'column_name' => 'created_by_user_id',
    'referenced_table_schema' => 'uthenga_financial_test',
    'referenced_table_name' => 'users',
    'referenced_column_name' => 'id',
];
$rcRow = [
    'constraint_schema' => 'uthenga_financial_test',
    'constraint_name' => 'fk_fee_rules_created_by_user',
    'table_name' => 'uthenga_fee_rules',
    'referenced_table_name' => 'users',
    'delete_rule' => 'SET NULL',
];

// Verify ambiguity without qualification
$sharedFields = array_intersect(array_keys($kcuRow), array_keys($rcRow));
if (!in_array('referenced_table_name', $sharedFields, true) || !in_array('table_name', $sharedFields, true) || !in_array('constraint_name', $sharedFields, true) || !in_array('constraint_schema', $sharedFields, true)) {
    throw new RuntimeException('Fixture does not model shared metadata fields accurately.');
}

// Emulate query projection with explicit alias qualification
$project = static function (array $k, array $r): array {
    return [
        'referenced_table_name' => $k['referenced_table_name'],
        'referenced_column_name' => $k['referenced_column_name'],
        'delete_rule' => $r['delete_rule'],
    ];
};
$projected = $project($kcuRow, $rcRow);
if ($projected['referenced_table_name'] !== 'users' || $projected['referenced_column_name'] !== 'id' || $projected['delete_rule'] !== 'SET NULL') {
    throw new RuntimeException('Projected metadata fixture values are invalid.');
}

// 4. Verify operation naming improvement for statement 4 in migration 075
require_once dirname(__DIR__) . '/tests/support/SqlMigrationParser.php';
$migration075Sql = file_get_contents(dirname(__DIR__) . '/database/migrations/075_uthenga_fee_rules.sql');
$statements = UthengaSqlMigrationParser::split($migration075Sql);
if (count($statements) !== 4) {
    throw new RuntimeException('Migration 075 statements count unexpected.');
}

// Extract operation name using bootstrap's logic
$opNameMatcher = static function (string $statement): string {
    $withoutComments = preg_replace('/^\s*(?:(?:--[^\r\n]*)(?:\r?\n|$)|\/\*.*?\*\/\s*)+/s', '', $statement) ?? '';
    if (preg_match('/^\s*(CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?|ALTER\s+TABLE|INSERT\s+(?:IGNORE\s+)?INTO)\s+`?([a-zA-Z0-9_]+)`?/i', $withoutComments, $match)) {
        $verb = strtoupper(preg_replace('/\s+/', ' ', trim($match[1])));
        return $verb . ' ' . $match[2];
    }
    if (preg_match('/^\s*([A-Z]+(?:\s+[A-Z0-9_]+){0,2})/i', $withoutComments, $match)) {
        return strtoupper($match[1]);
    }
    return 'UNKNOWN_OPERATION';
};
$stmt4Op = $opNameMatcher($statements[3]);
if ($stmt4Op !== 'ALTER TABLE tie_transport_payments') {
    throw new RuntimeException('Statement 4 operation name is truncated or misleading: ' . $stmt4Op);
}

echo "Migration 075 metadata qualification tests passed.\n";
