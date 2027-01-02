<?php
/**
 * Uthenga Marketplace - System Configuration
 * Shared bootstrap for environment loading, constants, sessions, and helpers.
 */

if (!function_exists('uthenga_env')) {
    function uthenga_env(string $key, $default = null) {
        $value = getenv($key);
        if ($value !== false && $value !== '') {
            return $value;
        }

        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return $_ENV[$key];
        }

        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return $_SERVER[$key];
        }

        return $default;
    }
}

if (!function_exists('uthenga_load_env_file')) {
    function uthenga_load_env_file(string $path): void {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }

            [$name, $value] = explode('=', $line, 2);
            $name = trim($name);
            $value = trim($value);

            if ($name === '') {
                continue;
            }

            // A # inside quotes is part of the value, as in a password.
            $hashPos = $value !== '' && ($value[0] === '"' || $value[0] === "'") && substr($value, -1) === $value[0] ? false : strpos($value, ' #');
            if ($hashPos !== false) {
                $value = trim(substr($value, 0, $hashPos));
            }

            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            // An explicitly supplied operating-system variable is authoritative.
            // Dotenv/config files provide defaults only and must not replace a
            // test or deployment boundary established by the process.
            $existing = getenv($name);
            if ($existing !== false && $existing !== '') {
                continue;
            }
            putenv($name . '=' . $value);
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}

if (!function_exists('uthenga_apply_config_array')) {
    function uthenga_apply_config_array(array $config): void {
        foreach ($config as $name => $value) {
            if (!is_string($name) || $name === '') {
                continue;
            }

            $value = is_scalar($value) || $value === null ? (string) $value : '';
            $existing = getenv($name);
            if ($existing !== false && $existing !== '') {
                continue;
            }
            putenv($name . '=' . $value);
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}

if (!function_exists('uthenga_load_php_config_file')) {
    function uthenga_load_php_config_file(string $path): void {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }

        $config = include $path;
        if (is_array($config)) {
            uthenga_apply_config_array($config);
        }
    }
}

if (!function_exists('uthenga_is_https')) {
    function uthenga_is_https(): bool {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }

        $forwarded = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        return $forwarded === 'https';
    }
}

if (!function_exists('uthenga_normalize_base_url')) {
    function uthenga_normalize_base_url(string $baseUrl): string {
        $baseUrl = trim($baseUrl);
        if ($baseUrl === '') {
            return '';
        }
        return rtrim($baseUrl, '/') . '/';
    }
}

if (!function_exists('uthenga_theme_preference')) {
    function uthenga_theme_preference(): string {
        $candidates = [
            $_COOKIE['uthenga-theme'] ?? null,
            $_SESSION['theme_preference'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            $candidate = is_string($candidate) ? strtolower(trim($candidate)) : '';
            if (in_array($candidate, ['light', 'dark'], true)) {
                return $candidate;
            }
        }

        return 'light';
    }
}

uthenga_load_env_file(dirname(__DIR__) . '/.env');
uthenga_load_env_file(__DIR__ . '/.env');
uthenga_load_php_config_file(dirname(__DIR__) . '/config.local.php');
uthenga_load_php_config_file(__DIR__ . '/config.local.php');
require_once __DIR__ . '/includes/public_icons.php';

$appEnv = uthenga_env('UTHENGA_ENV', uthenga_env('APP_ENV', ''));
if ($appEnv === '') {
    $appEnv = 'production';
}
define('APP_ENV', in_array($appEnv, ['development', 'production'], true) ? $appEnv : 'production');

// Application
define('APP_NAME', 'Uthenga');
define('APP_TAGLINE', 'Malawi\'s Premier Marketplace - Events, Stays, Tours & Transport');
define('APP_VERSION', '1.0.0');
define('APP_CURRENCY', 'MWK');
define('APP_CURRENCY_SYMBOL', 'MK');
define('APP_LOCALE', 'en-MW');

// URL
if (isset($_SERVER['HTTP_HOST'])) {
    $protocol = uthenga_is_https() ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'];
    $appRoot = str_replace('\\', '/', realpath(__DIR__) ?: __DIR__);
    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $basePath = '/';

    // Two supported deployment styles share this same config.php:
    // (a) the web server's DocumentRoot points directly at php_app/, or
    // (b) DocumentRoot is the repo root (one level up), with that root's
    //     own index.php + .htaccess transparently rewriting every request
    //     into php_app/ (see the repo root's own files). In style (b),
    //     URLs are meant to look rootless — BASE_URL must be computed
    //     from that root, not from php_app/ itself, even though
    //     config.php lives inside php_app/.
    $repoRoot = basename($appRoot) === 'php_app' ? dirname($appRoot) : null;
    $usesRootBootstrap = $repoRoot !== null
        && is_file($repoRoot . '/index.php')
        && is_file($repoRoot . '/.htaccess');
    $effectiveAppRoot = $usesRootBootstrap ? $repoRoot : $appRoot;

    // Set once we've confidently resolved basePath from the filesystem —
    // guards the SCRIPT_NAME-based fallback below from re-adding a
    // '/php_app' segment we've deliberately stripped in the root-bootstrap
    // case (that fallback can't otherwise tell "correctly root" apart from
    // "not yet determined", since both look like basePath === '/').
    $basePathResolved = false;

    if ($docRoot !== '') {
        $docRoot = rtrim($docRoot, '/');
        if (strpos($effectiveAppRoot, $docRoot) === 0) {
            $relative = substr($effectiveAppRoot, strlen($docRoot));
            $basePath = '/' . trim($relative, '/');
            $basePath = $basePath === '/' ? '/' : $basePath . '/';
            $basePathResolved = true;
        }
    }

    if ($basePath === '/' && !$basePathResolved) {
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $dir = dirname($scriptName);
        if (preg_match('~/((?:uthenga|php_app))(?:/|$)~', $dir, $matches, PREG_OFFSET_CAPTURE)) {
            $matchPos = $matches[0][1];
            $matchLen = strlen($matches[0][0]);
            $basePath = substr($dir, 0, $matchPos + $matchLen);
            if (substr($basePath, -1) !== '/') {
                $basePath .= '/';
            }
        } elseif ($dir !== '/' && $dir !== '\\') {
            $basePath = rtrim($dir, '/') . '/';
        }
    }

    // The administration site may have an address of its own, for example
    // https://admin.example.com/. Requests that arrive there build their links
    // from it; everything else belongs to the public website.
    $adminUrl = uthenga_normalize_base_url((string) uthenga_env('UTHENGA_ADMIN_URL', ''));
    $adminHost = strtolower((string) (parse_url($adminUrl, PHP_URL_HOST) ?: ''));
    $requestHost = strtolower(preg_replace('/:\d+$/', '', (string) $host));
    define('UTHENGA_ON_ADMIN_HOST', $adminHost !== '' && $requestHost === $adminHost);
    define('PUBLIC_BASE_URL', uthenga_normalize_base_url(uthenga_env('UTHENGA_BASE_URL', $protocol . $host . $basePath)));
    define('BASE_URL', UTHENGA_ON_ADMIN_HOST ? $adminUrl : PUBLIC_BASE_URL);
    define('UTHENGA_ADMIN_HOST', $adminHost);
} else {
    define('UTHENGA_ON_ADMIN_HOST', false);
    define('UTHENGA_ADMIN_HOST', '');
    define('PUBLIC_BASE_URL', uthenga_normalize_base_url(uthenga_env('UTHENGA_BASE_URL', 'http://localhost:8080/uthenga/')));
    define('BASE_URL', uthenga_normalize_base_url(uthenga_env('UTHENGA_BASE_URL', 'http://localhost:8080/uthenga/')));
}

// Database
define('DB_HOST',    uthenga_env('DB_HOST',   uthenga_env('UTHENGA_DB_HOST',   'localhost')));
define('DB_PORT',    uthenga_env('DB_PORT',   uthenga_env('UTHENGA_DB_PORT',   '3306')));
define('DB_NAME',    uthenga_env('DB_NAME',   uthenga_env('UTHENGA_DB_NAME',   'uthenga_db')));
define('DB_USER',    uthenga_env('DB_USER',   uthenga_env('UTHENGA_DB_USER',   'root')));
define('DB_PASS',    uthenga_env('DB_PASS',   uthenga_env('UTHENGA_DB_PASS',   '')));
define('DB_SOCKET',  uthenga_env('DB_SOCKET', uthenga_env('UTHENGA_DB_SOCKET', '')));
define('DB_CHARSET', 'utf8mb4');

// Mail and password reset
define('SUPPORT_EMAIL',     uthenga_env('UTHENGA_SUPPORT_EMAIL', 'info@uthenga.co'));
define('MAIL_FROM_EMAIL',   uthenga_env('UTHENGA_MAIL_FROM_EMAIL', SUPPORT_EMAIL));
define('MAIL_FROM_NAME',    uthenga_env('UTHENGA_MAIL_FROM_NAME', APP_NAME));
define('SUPPORT_PHONE',     uthenga_env('UTHENGA_SUPPORT_PHONE', '+265 885 362 150'));
define('SUPPORT_PHONE_ALT', uthenga_env('UTHENGA_SUPPORT_PHONE_ALT', '+265 992 476 653'));
define('PASSWORD_RESET_TTL_MINUTES', max(15, (int) uthenga_env('UTHENGA_PASSWORD_RESET_TTL_MINUTES', 60)));
define('FACEBOOK_PAGE_URL', uthenga_env('UTHENGA_FACEBOOK_URL', 'https://www.facebook.com/people/Uthenga-Platform/61592102205321/'));
define('SUPPORT_CONTACT', [
    'email' => SUPPORT_EMAIL,
    'email_alt' => uthenga_env('UTHENGA_SUPPORT_EMAIL_ALT', 'asher@uthenga.co'),
    'places' => ['Uthenga Building, Area 3, Lilongwe', 'Likuni, Lilongwe'],
    'phone' => SUPPORT_PHONE,
    'phone_alt' => SUPPORT_PHONE_ALT,
]);

// PayChangu integration defaults — used by api/payment/webhook/paychangu.php's
// signature verification. Legacy per-service PayChangu clients (Shop's own,
// the old provider-branded checkout) have been retired in favor of the one
// UthengaPaymentEngine, so only the secret key is still consumed here.
define('PAYCHANGU_SECRET_KEY', uthenga_env('PAYCHANGU_SECRET_KEY', ''));

// Google OAuth 2.0
define('GOOGLE_CLIENT_ID', uthenga_env('GOOGLE_CLIENT_ID', ''));
define('GOOGLE_CLIENT_SECRET', uthenga_env('GOOGLE_CLIENT_SECRET', ''));
define('GOOGLE_REDIRECT_URI', BASE_URL . 'auth/google_callback.php');

// Facebook OAuth 2.0
define('FACEBOOK_APP_ID', uthenga_env('FACEBOOK_APP_ID', ''));
define('FACEBOOK_APP_SECRET', uthenga_env('FACEBOOK_APP_SECRET', ''));
define('FACEBOOK_REDIRECT_URI', BASE_URL . 'auth/facebook_callback.php');

// Microsoft OAuth 2.0
define('MICROSOFT_CLIENT_ID', uthenga_env('MICROSOFT_CLIENT_ID', ''));
define('MICROSOFT_CLIENT_SECRET', uthenga_env('MICROSOFT_CLIENT_SECRET', ''));
define('MICROSOFT_REDIRECT_URI', BASE_URL . 'auth/microsoft_callback.php');

// Session
define('SESSION_NAME', 'uthenga_sess');
define('SESSION_LIFETIME', 7200);

// Business rules
define('COMMISSION_RATE', 10);
define('MIN_PASSWORD_LEN', 8);
define('ITEMS_PER_PAGE', 12);

// Security
define('BCRYPT_COST', 12);

// Roles
define('ROLE_SUPER_ADMIN', 'Super Administrator');
define('ROLE_ADMIN', 'Administrator');
define('ROLE_VENDOR', 'Vendor');
define('ROLE_EVENT_ORG', 'Event Organizer');
define('ROLE_HOTEL_MGR', 'Hotel/Lodge Manager');
define('ROLE_TOUR_OP', 'Tour Operator');
define('ROLE_TRANSPORT', 'Transport Provider');
define('ROLE_CUSTOMER', 'Customer');

define('ADMIN_ROLES', [ROLE_SUPER_ADMIN, ROLE_ADMIN]);
define('VENDOR_ROLES', [ROLE_VENDOR, ROLE_EVENT_ORG, ROLE_HOTEL_MGR, ROLE_TOUR_OP, ROLE_TRANSPORT]);
define('ALL_ROLES', array_merge(ADMIN_ROLES, VENDOR_ROLES, [ROLE_CUSTOMER]));

/**
 * Keep the two sites apart. With UTHENGA_ADMIN_URL set, administration does not
 * exist on the public address (404, so it is not advertised) and the public
 * website is not served from the admin address. The separate host also gives
 * each site its own session cookie.
 */
function uthenga_enforce_site_boundary(): void {
    if (PHP_SAPI === 'cli' || UTHENGA_ADMIN_HOST === '') return;
    $root = str_replace('\\', '/', __DIR__) . '/';
    $script = str_replace('\\', '/', (string) (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) ?: ''));
    $page = str_starts_with($script, $root) ? substr($script, strlen($root)) : basename($script);
    $isAdminPage = (bool) preg_match('~^(?:admin/|api/admin/|api/tie/admin/)~', $page);

    if (!UTHENGA_ON_ADMIN_HOST) {
        if (!$isAdminPage) return;
        http_response_code(404);
        exit('Not found.');
    }
    // Endpoints the admin screens themselves use.
    $shared = ['request_api.php', 'logout.php', 'change_password.php', 'reset_password.php', 'auth/2fa-verify.php', '404.php', 'api/gate_api.php', 'api/notifications.php', 'api/notices.php', 'app.php'];
    if ($isAdminPage || in_array($page, $shared, true)) return;
    header('Location: ' . BASE_URL . 'admin/login.php', true, 302);
    exit;
}
uthenga_enforce_site_boundary();

// Everything is stored and compared in UTC, whatever the server's own clock is set to.
date_default_timezone_set('UTC');

// Error reporting
error_reporting(E_ALL);
ini_set('log_errors', '1');
if (APP_ENV === 'development') {
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
} else {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    ini_set('html_errors', '0');
}

// Session initialization
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    $sessionDir = __DIR__ . '/cache/sessions';
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, 0755, true);
    }
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
    }

    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path' => '/',
        'secure' => uthenga_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    // A browser may load a page quietly before anyone opens it. That look must not use up a message meant for the person.
    if (str_contains(strtolower((string) ($_SERVER['HTTP_SEC_PURPOSE'] ?? '')), 'prefetch')) register_shutdown_function(static function (): void { if (session_status() === PHP_SESSION_ACTIVE) session_abort(); });
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function isApiRequest(): bool {
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    return (strpos($uri, '/api/') !== false)
        || (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'request_api.php')
        || (stripos($accept, 'application/json') !== false);
}

function sendFriendlyError(string $message = 'A system error occurred. Please try again later.', int $status = 500): void {
    if (!headers_sent()) {
        http_response_code($status);
    }

    if (isApiRequest()) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['success' => false, 'message' => $message]);
        exit;
    }

    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
    }

    // This page must work when nothing else does, so it stands alone: no database, no stylesheet.
    [$title, $home] = match (true) {
        $status === 503 => ['We will be right back', 'Try again'],
        $status === 403 => ['You cannot open this page', 'Go back'],
        $status < 500 => ['That did not work', 'Go back'],
        default => ['Something went wrong on our side', 'Go to the home page'],
    };
    $text = $status >= 500 && str_starts_with($message, 'A system error') ? 'We have a record of it. Nothing you booked or paid for is lost. Please try again in a few minutes.' : $message;
    $safe = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    // Only a page that was being read opens again by itself. Something that was being sent is for the person to send again.
    $again = $status === 503 && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true);
    if ($again) $text = 'Uthenga is not available for a moment. Your bookings and tickets are safe. This page opens again by itself in a few seconds.';
    $link = $status === 503 ? '' : ($status >= 500 ? (defined('BASE_URL') ? BASE_URL : '/') : 'javascript:history.back()');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">', $again ? '<meta http-equiv="refresh" content="6">' : '', '<title>', $safe($title), ' | Uthenga</title></head>',
        '<body data-error="', $status, '" style="margin:0;min-height:100vh;display:grid;place-items:center;background:#06283d;color:#fff;font:1.1rem/1.6 Figtree,system-ui,sans-serif"><main style="padding:2rem;max-width:34rem">',
        '<h1 style="margin:0 0 .75rem;font-size:2.2rem;line-height:1.1;letter-spacing:-.03em">', $safe($title), '</h1><p style="margin:0 0 1.5rem">', $safe($text), '</p>',
        '<a href="', $safe($link), '" style="display:inline-block;padding:.8rem 1.3rem;border-radius:8px;background:#d5101f;color:#fff;font-weight:650;text-decoration:none">', $home, '</a></main></body></html>';
    exit;
}

if (APP_ENV !== 'development') {
    set_exception_handler(function (Throwable $e): void {
        error_log('[Uthenga exception] ' . $e->getMessage() . "\n" . $e->getTraceAsString());
        sendFriendlyError();
    });
}

require_once __DIR__ . '/includes/mailer.php';

if (!function_exists('uthenga_send_mail')) {
    function uthenga_send_mail(string $to, string $subject, string $htmlBody, string $textBody = ''): bool {
        return uthenga_mail_deliver($to, $subject, $htmlBody, $textBody);
    }
}

function getSetting(string $key, $default = null) {
    try {
        if (function_exists('getDB')) {
            foreach ([
                "SELECT setting_value AS val FROM system_settings WHERE setting_key = ?",
                "SELECT `value` AS val FROM settings WHERE `key` = ?",
            ] as $sql) {
                try {
                    $stmt = getDB()->prepare($sql);
                    $stmt->execute([$key]);
                    $row = $stmt->fetch();
                    if ($row !== false && array_key_exists('val', $row)) {
                        return $row['val'];
                    }
                } catch (Exception $inner) {
                    continue;
                }
            }
        }
    } catch (Exception $e) {
        // Fallback
    }

    return $default;
}

function setSetting($key, $value, $updatedBy = null) {
    try {
        if (function_exists('getDB')) {
            $valueType = 'string';
            if (is_bool($value)) {
                $valueType = 'boolean';
                $value = $value ? '1' : '0';
            } elseif (is_int($value) || is_float($value)) {
                $valueType = 'number';
                $value = (string) $value;
            } elseif (is_array($value) || is_object($value)) {
                $valueType = 'json';
                $value = json_encode($value, JSON_THROW_ON_ERROR);
            } else {
                $value = (string) $value;
            }

            try {
                $stmt = getDB()->prepare("
                    INSERT INTO system_settings (setting_key, setting_value, value_type, updated_by)
                    VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)
                ");
                return $stmt->execute([$key, (string) $value, $valueType, $updatedBy]);
            } catch (Exception $inner) {
                $stmt = getDB()->prepare("
                    INSERT INTO settings (`key`, `value`)
                    VALUES (?, ?)
                    ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)
                ");
                return $stmt->execute([$key, (string) $value]);
            }
        }
    } catch (Exception $e) {
        // Fallback
    }

    return false;
}

function formatMWK(float $amount): string {
    return 'MK ' . number_format($amount, 0, '.', ',');
}

 function e($str): string {
    return htmlspecialchars((string)($str ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Sample vendors, reviews, cars and trips exist only to develop screens
 * against. They must never be stored or shown on a real deployment, where a
 * visitor would take them for genuine offers, so this needs both an explicit
 * opt-in and a development environment.
 */
function uthenga_demo_content_enabled(): bool {
    return APP_ENV === 'development'
        && in_array(strtolower((string) uthenga_env('UTHENGA_DEMO_CONTENT', 'false')), ['1', 'true', 'yes', 'on'], true);
}

/** Malawi's own clock and calendar, for anything a person typed as a local time: "today", when a taxi leaves, when sales open. */
function uthenga_malawi(string $format, string $when = 'now'): string {
    return (new DateTimeImmutable($when, new DateTimeZone('Africa/Blantyre')))->format($format);
}

/** Malawi's clock as a number that compares with strtotime() of a stored local time. */
function uthenga_malawi_now(): int { return (int) strtotime(uthenga_malawi('Y-m-d H:i:s')); }

/** Format a UTC timestamp in Malawi time, which is what travellers read on a ticket. */
function uthenga_local_time(string $utc, string $format): string {
    $time = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    return $time->setTimezone(new DateTimeZone('Africa/Blantyre'))->format($format);
}

/** Cache-busting token: assets are served with a one-year cache lifetime. */
function uthenga_asset_version(string $path): string {
    static $versions = [];
    if (!isset($versions[$path])) {
        $modified = @filemtime(__DIR__ . '/' . ltrim($path, '/'));
        $versions[$path] = $modified ? base_convert((string) $modified, 10, 36) : APP_VERSION;
    }
    return $versions[$path];
}

/** CSRF check for JSON endpoints: accepts the X-CSRF-Token header, a JSON field or a form field. */
function uthenga_request_csrf_ok(array $input = []): bool {
    $token = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $input['csrf_token'] ?? $_POST['csrf_token'] ?? '');
    return $token !== '' && !empty($_SESSION['csrf_token']) && hash_equals((string) $_SESSION['csrf_token'], $token);
}

function redirect($url) {
    header('Location: ' . $url);
    exit;
}

function isLoggedIn(): bool {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function hasRole($roles) {
    if (!isLoggedIn()) {
        return false;
    }
    $roles = (array) $roles;
    $role = $_SESSION['user_role'] ?? $_SESSION['role'] ?? '';
    // A business is also a customer: one account books and sells, so nobody needs two.
    if (in_array(ROLE_CUSTOMER, $roles, true) && in_array($role, VENDOR_ROLES, true)) return true;
    return in_array($role, $roles, true);
}

function currentRole(): string {
    return $_SESSION['user_role'] ?? '';
}

function validateCsrf(): bool {
    return isset($_POST['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}

function generateId(string $prefix = ''): string {
    return strtoupper($prefix) . '-' . strtoupper(bin2hex(random_bytes(4)));
}

function uthenga_safe_redirect_url(string $target, string $fallback = ''): string {
    $target = trim($target);
    if ($target === '') {
        return $fallback;
    }

    if (preg_match('~^https?://~i', $target)) {
        if (strpos($target, BASE_URL) === 0) {
            return $target;
        }
        return $fallback;
    }

    // Root-relative paths (leading '/') are how $_SERVER['REQUEST_URI']
    // values arrive, and REQUEST_URI already includes the app's base path
    // (e.g. '/uthenga/php_app/admin/dashboard.php'). Prepending BASE_URL
    // here would duplicate that base path, so we only add protocol+host.
    if ($target[0] === '/') {
        static $siteRoot = null;
        if ($siteRoot === null) {
            $parts = parse_url(BASE_URL);
            $siteRoot = ($parts['scheme'] ?? 'http') . '://' . ($parts['host'] ?? '')
                . (isset($parts['port']) ? ':' . $parts['port'] : '');
        }
        return $siteRoot . $target;
    }

    // Otherwise this is an app-relative path (e.g. 'admin/dashboard.php')
    // and should be resolved against BASE_URL as before.
    $target = ltrim($target, '/');
    if ($target === '') {
        return $fallback;
    }

    return BASE_URL . $target;
}

require_once __DIR__ . '/db.php';

if (!function_exists('uthenga_table_exists')) {
    function uthenga_table_exists(string $table): bool {
        static $cache = [];
        $table = trim($table);
        if ($table === '') {
            return false;
        }
        if (array_key_exists($table, $cache)) {
            return $cache[$table];
        }
        try {
            $row = dbQueryOne(
                "SELECT COUNT(*) AS cnt
                 FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_name = ?",
                [$table]
            );
            $cache[$table] = !empty($row) && (int)($row['cnt'] ?? 0) > 0;
        } catch (Throwable $e) {
            $cache[$table] = false;
        }
        return $cache[$table];
    }
}

if (!function_exists('uthenga_column_exists')) {
    function uthenga_column_exists(string $table, string $column): bool {
        static $cache = [];
        $table = trim($table);
        $column = trim($column);
        if ($table === '' || $column === '') {
            return false;
        }
        $key = $table . '.' . $column;
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }
        try {
            $row = dbQueryOne(
                "SELECT COUNT(*) AS cnt
                 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?",
                [$table, $column]
            );
            $cache[$key] = !empty($row) && (int)($row['cnt'] ?? 0) > 0;
        } catch (Throwable $e) {
            $cache[$key] = false;
        }
        return $cache[$key];
    }
}

if (!function_exists('uthenga_first_existing_table')) {
    function uthenga_first_existing_table(array $tables): string {
        foreach ($tables as $table) {
            if (uthenga_table_exists((string) $table)) {
                return (string) $table;
            }
        }
        return '';
    }
}

if (!function_exists('getDB')) {
    function getDB() {
        global $pdo;
        return $pdo;
    }
}
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/catalog.php';
require_once __DIR__ . '/includes/money.php';
require_once __DIR__ . '/includes/social.php';
require_once __DIR__ . '/includes/paper.php';
