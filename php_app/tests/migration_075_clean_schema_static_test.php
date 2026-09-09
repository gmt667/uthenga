<?php
require_once __DIR__ . '/support/SqlMigrationParser.php';
$sql = file_get_contents(dirname(__DIR__) . '/database/migrations/075_uthenga_fee_rules.sql');
if ($sql === false) throw new RuntimeException('Migration 075 is missing.');
$statements = UthengaSqlMigrationParser::split($sql);
if (count($statements) !== 4) throw new RuntimeException('Migration 075 statement count is unexpected or truncated.');
$create = $statements[0];
foreach (['CREATE TABLE IF NOT EXISTS uthenga_fee_rules', 'created_by        VARCHAR(255)', 'created_by_user_id BIGINT UNSIGNED NULL', 'INDEX idx_fee_rules_created_by_user', 'FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE SET NULL', ') ENGINE=InnoDB'] as $required) if (!str_contains($create, $required)) throw new RuntimeException('Migration 075 CREATE TABLE is incomplete: ' . $required);
if (substr_count($create, '(') !== substr_count($create, ')')) throw new RuntimeException('Migration 075 CREATE TABLE has unbalanced parentheses.');
if (!str_contains($create, 'Historical snapshot; never a relational key.')) throw new RuntimeException('Migration 075 comment semicolon was not preserved by the parser.');
echo "Migration 075 clean-schema static tests passed.\n";
