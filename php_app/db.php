<?php
/**
 * Uthenga — Database Connection
 * Uses DB_* constants defined in config.php.
 * If included before config.php defines them, falls back to env vars.
 */

if (!isset($pdo)) {
    $dbHost    = defined('DB_HOST')    ? DB_HOST    : (getenv('DB_HOST')    ?: 'localhost');
    $dbPort    = defined('DB_PORT')    ? DB_PORT    : (getenv('DB_PORT')    ?: '3306');
    $dbName    = defined('DB_NAME')    ? DB_NAME    : (getenv('DB_NAME')    ?: 'uthenga_db');
    $dbUser    = defined('DB_USER')    ? DB_USER    : (getenv('DB_USER')    ?: 'uthenga_user');
    $dbPass    = defined('DB_PASS')    ? DB_PASS    : (getenv('DB_PASS')    ?: '');
    $dbSocket  = defined('DB_SOCKET')  ? DB_SOCKET  : (getenv('DB_SOCKET')  ?: '');
    $dbCharset = defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4';

    // Build DSN — prefer Unix socket if provided
    if ($dbSocket !== '') {
        $dsn = "mysql:unix_socket={$dbSocket};dbname={$dbName};charset={$dbCharset}";
    } else {
        $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset={$dbCharset}";
    }

    $dbOptions = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    try {
        // The host restarts its database now and then, and it is back within seconds. People wait a little instead of seeing an error.
        foreach ([400, 700, 1100, 1800, 2500, 0] as $wait) {
            try {
                $pdo = new PDO($dsn, $dbUser, $dbPass, $dbOptions);
                break;
            } catch (PDOException $first) {
                $away = in_array((int) ($first->errorInfo[1] ?? $first->getCode()), [2002, 2003, 2006, 2013, 1053, 1040], true);
                if ($wait === 0 || !$away) throw $first; // a wrong password does not get better by waiting
                usleep($wait * 1000);
            }
        }
        $pdo->exec("SET time_zone = '+00:00'");
        // Text built in a query must compare like the tables do, or MySQL refuses the join.
        $pdo->exec('SET collation_connection = @@collation_database');
    } catch (PDOException $e) {
        $pdo = null;
        $GLOBALS['uthenga_db_available'] = false;
        error_log('[Uthenga database] ' . $e->getMessage());
        // Without the database every page would look empty and every form would seem to work. Say so and stop.
        if (PHP_SAPI !== 'cli' && function_exists('sendFriendlyError')) {
            if (!headers_sent()) { header('Retry-After: 60'); header('Cache-Control: no-store'); }
            sendFriendlyError('Uthenga is not available for a few minutes. Your bookings and tickets are safe. Please try again shortly.', 503);
        }
    }
} else {
    $GLOBALS['uthenga_db_available'] = $pdo instanceof PDO;
}

if (!function_exists('uthenga_db_is_available')) {
    function uthenga_db_is_available(): bool {
        global $pdo;
        return $pdo instanceof PDO;
    }
}

if (!class_exists('Uthenga_NullDbStatement')) {
    class Uthenga_NullDbStatement {
        public function execute($params = []): bool { return true; }
        public function fetch($mode = null) { return false; }
        public function fetchAll($mode = null) { return []; }
        public function fetchColumn($column_number = 0) { return false; }
        public function rowCount(): int { return 0; }
        public function bindValue($param, $value, $type = null): bool { return true; }
        public function bindParam($param, &$var, $type = null, $length = null, $driver_options = null): bool { return true; }
    }
}

if (!class_exists('Uthenga_NullDb')) {
    class Uthenga_NullDb {
        public function prepare(string $sql) { return new Uthenga_NullDbStatement(); }
        public function beginTransaction(): bool { return true; }
        public function commit(): bool { return true; }
        public function rollBack(): bool { return true; }
        public function inTransaction(): bool { return false; }
        public function lastInsertId($name = null) { return '0'; }
    }
}

if (!isset($pdo)) {
    $pdo = new Uthenga_NullDb();
}

// ── Convenience query helpers ──────────────────────────────────────────────────

if (!function_exists('dbQuery')) {
    function dbQuery(string $sql, array $params = []): array {
        global $pdo;
        if (!($pdo instanceof PDO)) {
            return [];
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}

if (!function_exists('dbQueryOne')) {
    function dbQueryOne(string $sql, array $params = []) {
        global $pdo;
        if (!($pdo instanceof PDO)) {
            return false;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch();
    }
}

if (!function_exists('dbExecute')) {
    function dbExecute(string $sql, array $params = []): bool {
        global $pdo;
        if (!($pdo instanceof PDO)) {
            return true;
        }
        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    }
}

if (!function_exists('dbExecuteAffected')) {
    function dbExecuteAffected(string $sql, array $params = []): int {
        global $pdo;
        if (!($pdo instanceof PDO)) {
            return 0;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }
}

if (!function_exists('dbCount')) {
    function dbCount(string $sql, array $params = []): int {
        global $pdo;
        if (!($pdo instanceof PDO)) {
            return 0;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }
}

if (!function_exists('dbLastId')) {
    function dbLastId(): string {
        global $pdo;
        if (!($pdo instanceof PDO)) {
            return '0';
        }
        return $pdo->lastInsertId();
    }
}
