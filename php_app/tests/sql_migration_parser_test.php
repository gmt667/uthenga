<?php
require_once __DIR__ . '/support/SqlMigrationParser.php';
$fixture = "CREATE TABLE `a` (`note` VARCHAR(40) DEFAULT 'a;b'); -- semicolon; comment\nINSERT INTO `a` VALUES ('x; y'); /* block; comment */\nCREATE TABLE `b` (`id` INT);";
$parts = UthengaSqlMigrationParser::split($fixture);
if (count($parts) !== 3 || !str_contains($parts[0], "'a;b'") || !str_contains($parts[1], "'x; y'") || !str_contains($parts[2], 'CREATE TABLE `b`')) throw new RuntimeException('SQL parser split quoted/comment semicolons incorrectly.');
foreach (["DELIMITER //\nSELECT 1//", 'CREATE PROCEDURE p() SELECT 1', "SELECT 'unterminated"] as $unsupported) {
    try { UthengaSqlMigrationParser::split($unsupported); throw new RuntimeException('Unsupported SQL was accepted.'); } catch (RuntimeException $expected) {}
}
echo "SQL migration parser tests passed.\n";
