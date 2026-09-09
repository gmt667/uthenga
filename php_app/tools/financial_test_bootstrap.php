<?php
/** CLI-only bootstrap. It never creates, drops, or selects a non-test database. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../tests/support/FinancialTestDatabase.php';
require_once __DIR__ . '/../tests/support/SqlMigrationParser.php';
$pdo = UthengaFinancialTestDatabase::connect(getenv());
$root = dirname(__DIR__);
// Minimal, synthetic, production-compatible prerequisites. These are test
// harness tables, not a replacement for the application's normal migrations.
// production_schema.sql defines users.id as BIGINT UNSIGNED; migration 075's
// authoritative actor relationship must use that same type on a clean schema.
$pdo->exec('CREATE TABLE IF NOT EXISTS users (id BIGINT UNSIGNED NOT NULL PRIMARY KEY, name VARCHAR(150) NOT NULL DEFAULT \'synthetic\') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
$pdo->exec('CREATE TABLE IF NOT EXISTS tie_transport_payments (id VARCHAR(64) NOT NULL PRIMARY KEY, verification LONGTEXT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci');
$pdo->exec('CREATE TABLE IF NOT EXISTS tie_accommodation_refund_requests (id VARCHAR(64) NOT NULL PRIMARY KEY, reservation_id VARCHAR(64) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci');
$migrations = ['073_uthenga_payment_ledgers.sql','075_uthenga_fee_rules.sql','076_uthenga_refund_ledger.sql','081_financial_control_hardening.sql','082_provider_callback_receipts.sql','083_provider_callback_receipt_processing.sql','084_fee_rule_actor_compatibility.sql'];
$pdo->exec('CREATE TABLE IF NOT EXISTS uthenga_test_migrations (filename VARCHAR(191) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
$operationName = static function (string $statement): string {
    $withoutComments = preg_replace('/^\s*(?:(?:--[^\r\n]*)(?:\r?\n|$)|\/\*.*?\*\/\s*)+/s', '', $statement) ?? '';
    if (preg_match('/^\s*(CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?|ALTER\s+TABLE|INSERT\s+(?:IGNORE\s+)?INTO)\s+`?([a-zA-Z0-9_]+)`?/i', $withoutComments, $match)) {
        $verb = strtoupper(preg_replace('/\s+/', ' ', trim($match[1])));
        return $verb . ' ' . $match[2];
    }
    if (preg_match('/^\s*([A-Z]+(?:\s+[A-Z0-9_]+){0,2})/i', $withoutComments, $match)) return strtoupper($match[1]);
    return 'UNKNOWN_OPERATION';
};
$safeDatabaseSummary = static function (PDOException $error): string {
    $summary = preg_replace('/[\r\n\t]+/', ' ', $error->getMessage()) ?? 'database error';
    $summary = preg_replace('/((?:password|pwd)\s*(?:=|:)?\s*)\S+/i', '$1[redacted]', $summary) ?? 'database error';
    return substr(trim($summary), 0, 240);
};
$validate075 = static function (PDO $connection): void {
    $columns = $connection->query("SELECT column_name, column_type, is_nullable FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='uthenga_fee_rules'")->fetchAll(PDO::FETCH_ASSOC);
    $actual = [];
    foreach ($columns as $column) $actual[$column['column_name']] = [$column['column_type'], $column['is_nullable']];
    if (($actual['created_by'][0] ?? '') !== 'varchar(255)' || ($actual['created_by_user_id'][0] ?? '') !== 'bigint(20) unsigned' || ($actual['created_by_user_id'][1] ?? '') !== 'YES') throw new RuntimeException('075 clean-schema validation: authoritative actor columns are incompatible.');
    $indexes = $connection->query("SELECT index_name, non_unique, seq_in_index, column_name FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='uthenga_fee_rules' ORDER BY index_name, seq_in_index")->fetchAll(PDO::FETCH_ASSOC);
    $actorIndex = false;
    foreach ($indexes as $index) if ($index['index_name'] === 'idx_fee_rules_created_by_user' && (int)$index['non_unique'] === 1 && (int)$index['seq_in_index'] === 1 && $index['column_name'] === 'created_by_user_id') $actorIndex = true;
    if (!$actorIndex) throw new RuntimeException('075 clean-schema validation: actor index is missing.');
    $foreignKey = $connection->query("SELECT k.referenced_table_name, k.referenced_column_name, r.delete_rule FROM information_schema.key_column_usage AS k JOIN information_schema.referential_constraints AS r ON r.constraint_schema = k.constraint_schema AND r.constraint_name = k.constraint_name AND r.table_name = k.table_name WHERE k.constraint_schema = DATABASE() AND k.table_name = 'uthenga_fee_rules' AND k.constraint_name = 'fk_fee_rules_created_by_user' AND k.column_name = 'created_by_user_id'")->fetch(PDO::FETCH_ASSOC);
    if (!$foreignKey || $foreignKey['referenced_table_name'] !== 'users' || $foreignKey['referenced_column_name'] !== 'id' || $foreignKey['delete_rule'] !== 'SET NULL') throw new RuntimeException('075 clean-schema validation: actor foreign key is incompatible.');
    $baseline = (int)$connection->query("SELECT COUNT(DISTINCT service_category) FROM uthenga_fee_rules WHERE service_category IN ('accommodation','event','tour','transport','shop')")->fetchColumn();
    if ($baseline !== 5) throw new RuntimeException('075 clean-schema validation: baseline fee rules are incomplete.');
};
foreach ($migrations as $filename) {
    $seen=$pdo->prepare('SELECT 1 FROM uthenga_test_migrations WHERE filename=?');$seen->execute([$filename]); if($seen->fetchColumn()) continue;
    $sql=file_get_contents($root . '/database/migrations/' . $filename); if($sql===false) throw new RuntimeException('Missing migration: '.$filename);
    $statementNumber = 0;
    $operation = 'UNKNOWN_OPERATION';
    try {
        foreach (UthengaSqlMigrationParser::split($sql) as $statement) {
            $statementNumber++;
            $operation = $operationName($statement);
            $pdo->exec($statement);
        }
        if ($filename === '075_uthenga_fee_rules.sql') {
            $operation = 'VALIDATE_075_SCHEMA';
            $statement = 'POST_MIGRATION_VALIDATION 075';
            $validate075($pdo);
        }
        $pdo->prepare('INSERT INTO uthenga_test_migrations (filename) VALUES (?)')->execute([$filename]);
    } catch (PDOException $error) {
        $sqlState = (string)($error->errorInfo[0] ?? $error->getCode());
        $driverCode = (string)($error->errorInfo[1] ?? 'n/a');
        $lineCount = $statementNumber > 0 ? substr_count($statement, "\n") + 1 : 0;
        $digest = $statementNumber > 0 ? hash('sha256', $statement) : 'n/a';
        fwrite(STDERR, 'Bootstrap failed: migration=' . $filename . '; statement=' . $statementNumber . '; operation=' . $operation . '; lines=' . $lineCount . '; sha256=' . $digest . '; SQLSTATE=' . $sqlState . '; driver_code=' . $driverCode . '; summary=' . $safeDatabaseSummary($error) . PHP_EOL);
        exit(1);
    } catch (RuntimeException $error) {
        fwrite(STDERR, 'Bootstrap failed: migration=' . $filename . '; statement=' . $statementNumber . '; operation=' . $operation . '; validation=' . $safeDatabaseSummary(new PDOException($error->getMessage())) . PHP_EOL);
        exit(1);
    }
}
echo "Financial test schema bootstrap completed.\n";
