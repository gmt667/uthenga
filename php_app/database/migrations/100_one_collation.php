<?php
/**
 * One collation for the whole database.
 *
 * Installations that grew over time hold some tables in utf8mb4_general_ci and others in
 * utf8mb4_unicode_ci. A join between the two fails ("Illegal mix of collations"), which took down the
 * dashboards and seat counts. Everything follows users.id, the column most others point at.
 */
return static function (PDO $db): void {
    $target = (string) $db->query("SELECT collation_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'id'")->fetchColumn();
    if (!preg_match('/^utf8mb4_(general|unicode)_ci$/', $target)) $target = 'utf8mb4_unicode_ci';
    $different = static function () use ($db, $target): array {
        // JSON columns are utf8mb4_bin by design and are never joined on.
        $q = $db->prepare("SELECT t.table_name FROM information_schema.tables t WHERE t.table_schema = DATABASE() AND t.table_type = 'BASE TABLE' AND (t.table_collation <> ?
            OR EXISTS (SELECT 1 FROM information_schema.columns c WHERE c.table_schema = t.table_schema AND c.table_name = t.table_name AND c.collation_name IS NOT NULL AND c.collation_name NOT IN (?, 'utf8mb4_bin')))");
        $q->execute([$target, $target]);
        return $q->fetchAll(PDO::FETCH_COLUMN);
    };
    $quote = static fn(string $name): string => '`' . str_replace('`', '``', $name) . '`';
    $db->exec('SET FOREIGN_KEY_CHECKS = 0');
    $problems = [];
    if ($tables = $different()) {
        // A column in a foreign key cannot be converted, so the keys that touch these tables are lifted and put back word for word.
        $keys = [];
        foreach ($db->query("SELECT table_name, constraint_name, referenced_table_name FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE()")->fetchAll(PDO::FETCH_NUM) as [$table, $key, $parent]) {
            if (!in_array($table, $tables, true) && !in_array($parent, $tables, true)) continue;
            $create = (string) $db->query('SHOW CREATE TABLE ' . $quote($table))->fetch(PDO::FETCH_NUM)[1];
            if (!preg_match('/^\s*(CONSTRAINT ' . preg_quote($quote($key), '/') . ' FOREIGN KEY .*?),?$/m', $create, $line)) throw new RuntimeException("Could not read the key {$key} on {$table}.");
            $keys[] = [$table, $key, $line[1]];
        }
        foreach ($keys as [$table, $key]) $db->exec('ALTER TABLE ' . $quote($table) . ' DROP FOREIGN KEY ' . $quote($key));
        foreach ($tables as $table) {
            try { $db->exec('ALTER TABLE ' . $quote($table) . " CONVERT TO CHARACTER SET utf8mb4 COLLATE {$target}"); }
            catch (PDOException $e) { $problems[] = $table . ': ' . $e->getMessage(); }
        }
        foreach ($keys as [$table, $key, $line]) {
            try { $db->exec('ALTER TABLE ' . $quote($table) . ' ADD ' . $line); }
            catch (PDOException $e) { $problems[] = $key . ': ' . $e->getMessage(); }
        }
    }
    if ($problems) throw new RuntimeException(count($problems) . ' problems. ' . implode(' ', array_slice($problems, 0, 3)));
    // New tables and the site's connection both follow the database default.
    $name = (string) $db->query('SELECT DATABASE()')->fetchColumn();
    $db->exec('ALTER DATABASE ' . $quote($name) . " CHARACTER SET utf8mb4 COLLATE {$target}");
    if ($left = $different()) throw new RuntimeException(count($left) . ' tables still differ: ' . implode(', ', array_slice($left, 0, 5)));
};
