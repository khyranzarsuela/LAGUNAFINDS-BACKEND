<?php
// ===== LagunaFinds API — shared config =====
// DB: MariaDB/MySQL (XAMPP default port 3306)

declare(strict_types=1);

// Centralized PDOException -> friendly HTTP JSON response (handles MySQL SIGNAL '45000' & integrity constraints)
function handle_db_exception(PDOException $e): never {
    $sqlState   = (string)($e->errorInfo[0] ?? $e->getCode() ?? '');
    $driverCode = (int)($e->errorInfo[1] ?? 0);
    $driverMsg  = trim((string)($e->errorInfo[2] ?? ''));

    // Custom business-rule exception raised by Stored Procedures & Triggers (SIGNAL SQLSTATE '45000')
    if ($sqlState === '45000' && $driverMsg !== '') {
        json_out([
            'ok'       => false,
            'error'    => $driverMsg,
            'sqlstate' => '45000',
        ], 400);
    }

    // Integrity constraint violation (duplicate key / foreign key)
    if ($sqlState === '23000') {
        $msg = ($driverCode === 1062)
            ? 'A record with this unique value already exists.'
            : 'Operation blocked because this record is referenced by existing data.';
        json_out([
            'ok'       => false,
            'error'    => $msg,
            'sqlstate' => '23000',
        ], 409);
    }

    // Missing view or stored procedure (if 007 migration has not been imported yet)
    if ($sqlState === '42S02' || $sqlState === '42000') {
        error_log('[LagunaFinds DB ' . $sqlState . '] ' . $e->getMessage());
        json_out([
            'ok'       => false,
            'error'    => 'Database object missing. Please import database/007_views_triggers_procedures.sql in phpMyAdmin.',
            'sqlstate' => $sqlState,
        ], 500);
    }

    error_log('[LagunaFinds DB Error] [' . $sqlState . '/' . $driverCode . '] ' . $e->getMessage());
    $safeDetail = DB_PASS !== '' ? str_replace(DB_PASS, '***', $e->getMessage()) : $e->getMessage();
    $hint = match ($driverCode) {
        1045 => 'Database authentication failed (' . $safeDetail . ') [user=' . DB_USER . ', host=' . DB_HOST . ':' . DB_PORT . ', ssl=' . (DB_SSL ? 'on' : 'off') . ', pass_len=' . strlen(DB_PASS) . '].',
        1049 => 'Unknown database "' . DB_NAME . '". Make sure DB_NAME matches the imported schema (lagunafinds).',
        2002 => 'Cannot reach database host ' . DB_HOST . ':' . DB_PORT . '. Check DB_HOST and DB_PORT.',
        3159 => 'Database requires SSL. Set DB_SSL=1 in environment variables.',
        1146 => 'Database table or view is missing. Import lagunafinds_normalized_schema.sql and 007_views_triggers_procedures.sql.',
        default => 'Database error (' . ($sqlState ?: 'DB') . '/' . $driverCode . '): ' . $safeDetail,
    };
    json_out([
        'ok'    => false,
        'error' => $hint,
    ], 500);
}

// Return clean JSON errors instead of raw HTML stack traces
set_exception_handler(function (Throwable $e): void {
    if ($e instanceof PDOException) {
        handle_db_exception($e);
    }
    error_log('[LagunaFinds Server Error] ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Internal server error.'], JSON_UNESCAPED_UNICODE);
    exit;
});

// Allow local dev origins + deployed frontend origins (via CORS_ORIGINS env var, comma-separated)
if (!empty($_SERVER['HTTP_ORIGIN'])) {
    $origin = rtrim((string)$_SERVER['HTTP_ORIGIN'], '/');
    $allowedEnv = array_filter(array_map(
        fn($o) => rtrim(trim($o), '/'),
        explode(',', (string)(getenv('CORS_ORIGINS') ?: ''))
    ));
    $isLocal   = (bool)preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#i', $origin);
    $isAllowed = $isLocal || in_array($origin, $allowedEnv, true) || in_array('*', $allowedEnv, true);

    if ($isAllowed) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Headers: Content-Type, X-Guest-Token');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Vary: Origin');
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Helper: read env var reliably across getenv(), $_SERVER, and $_ENV
function env_val(string ...$keys): ?string {
    foreach ($keys as $k) {
        $v = getenv($k);
        if ($v !== false && $v !== '') return (string)$v;
        if (isset($_SERVER[$k]) && $_SERVER[$k] !== '') return (string)$_SERVER[$k];
        if (isset($_ENV[$k]) && $_ENV[$k] !== '') return (string)$_ENV[$k];
    }
    return null;
}

// Reads Render/cloud environment variables (supports separate DB_* vars OR DATABASE_URL / MYSQL_URL)
// Falls back to local XAMPP defaults when unset.
$dbUrlRaw = env_val('DATABASE_URL', 'MYSQL_URL') ?? '';
$parsedUrl = $dbUrlRaw !== '' ? (parse_url($dbUrlRaw) ?: []) : [];

$resolvedHost = env_val('DB_HOST') ?? ($parsedUrl['host'] ?? '127.0.0.1');
$resolvedPort = (int)(env_val('DB_PORT') ?? ($parsedUrl['port'] ?? 3306));
$resolvedName = env_val('DB_NAME') ?? (isset($parsedUrl['path']) ? ltrim((string)$parsedUrl['path'], '/') : 'lagunafinds');
$resolvedUser = env_val('DB_USER', 'DB_USERNAME') ?? (isset($parsedUrl['user']) ? urldecode((string)$parsedUrl['user']) : 'root');
$envPass      = env_val('DB_PASS', 'DB_PASSWORD');
$resolvedPass = $envPass !== null
    ? trim($envPass)
    : (isset($parsedUrl['pass']) ? urldecode((string)$parsedUrl['pass']) : '');
$sslEnv       = strtolower(env_val('DB_SSL') ?? '');
$isAivenHost  = str_ends_with(strtolower(trim($resolvedHost)), '.aivencloud.com');
$resolvedSsl  = $isAivenHost || in_array($sslEnv, ['1', 'true', 'yes', 'required'], true);

define('DB_HOST', trim($resolvedHost));
define('DB_PORT', $resolvedPort);
define('DB_NAME', trim($resolvedName) ?: 'lagunafinds');
define('DB_USER', trim($resolvedUser));
define('DB_PASS', $resolvedPass);
define('DB_SSL',  $resolvedSsl);

// Role IDs matching `roles` table
const ROLE_ADMIN  = 1;
const ROLE_SELLER = 2;
const ROLE_USER   = 3;
const ROLE_RIDER  = 4;

function start_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        $fwdProto = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        $isHttps  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $fwdProto === 'https';
        $hasCrossOrigin = !empty($_SERVER['HTTP_ORIGIN'])
            && !preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#i', (string)$_SERVER['HTTP_ORIGIN']);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => ($isHttps && $hasCrossOrigin) ? 'None' : 'Lax',
        ]);
        session_start();
    }
}

function set_user_session(array $user): void {
    start_session();
    $_SESSION['logged_in'] = true;
    $_SESSION['uid']       = (int)$user['id'];
    $_SESSION['user_id']   = (int)$user['id'];
    $_SESSION['username']  = (string)($user['username'] ?? '');
    $_SESSION['email']     = (string)$user['email'];
    $_SESSION['name']      = (string)$user['name'];
    $_SESSION['role_id']   = (int)$user['role_id'];
    $_SESSION['role']      = (string)$user['role'];
    $_SESSION['role_name'] = (string)$user['role_name'];
}

function clear_user_session(): void {
    start_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $opts = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 10,
        ];
        if (DB_SSL) {
            $caPem  = trim(env_val('DB_SSL_CA_CERT') ?? '');
            $caPath = trim(env_val('DB_SSL_CA') ?? '');
            if ($caPem !== '') {
                $tmpCa = sys_get_temp_dir() . '/lagunafinds-db-ca.pem';
                if (!is_file($tmpCa)) {
                    @file_put_contents($tmpCa, str_replace('\n', "\n", $caPem));
                }
                $caPath = $tmpCa;
            }
            if ($caPath === '' && is_file('/etc/ssl/certs/ca-certificates.crt')) {
                $caPath = '/etc/ssl/certs/ca-certificates.crt';
            }
            if ($caPath !== '' && defined('PDO::MYSQL_ATTR_SSL_CA')) {
                $opts[PDO::MYSQL_ATTR_SSL_CA] = $caPath;
            }
            if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                $opts[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
            }
        }
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            $opts
        );
    }
    return $pdo;
}

// JSON response helper
function json_out($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_err(string $msg, int $code = 400): void {
    json_out(['ok' => false, 'error' => $msg], $code);
}

function body(): array {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : $_POST;
}

function guest_token(): ?string {
    $t = $_SERVER['HTTP_X_GUEST_TOKEN'] ?? null;
    return ($t && preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $t)) ? $t : null;
}

// Current session user (or null)
function current_user(): ?array {
    start_session();
    $uid = $_SESSION['user_id'] ?? $_SESSION['uid'] ?? null;
    if (empty($uid)) return null;

    static $cachedUid = null;
    static $user = null;
    if ($cachedUid !== (int)$uid) {
        $cachedUid = (int)$uid;
        $stmt = db()->prepare(
            'SELECT u.id, u.first_name, u.last_name, u.username, u.email, u.role_id,
                    r.slug AS role, r.name AS role_name,
                    u.municipality_id, u.is_active, u.address, u.vehicle_type, u.vehicle_id
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = ?'
        );
        $stmt->execute([$cachedUid]);
        $row = $stmt->fetch() ?: null;
        if ($row) {
            $row['id'] = (int)$row['id'];
            $row['role_id'] = (int)$row['role_id'];
            $row['is_active'] = (int)$row['is_active'];
        }
        $user = $row;
    }
    return $user;
}

function require_user(): array {
    $u = current_user();
    if (!$u) json_err('Not logged in', 401);
    if (!$u['is_active']) json_err('Account deactivated', 403);
    return $u;
}

/**
 * Accepts role IDs (1=Admin, 2=Seller, 3=User, 4=Rider) or role slugs ('admin', 'seller', 'buyer', 'rider').
 */
function require_role(int|string ...$roles): array {
    $u = require_user();
    foreach ($roles as $allowed) {
        if (is_int($allowed) && (int)$u['role_id'] === $allowed) {
            return $u;
        }
        if (is_string($allowed) && $u['role'] === $allowed) {
            return $u;
        }
    }
    json_err('Forbidden for role: ' . $u['role_name'], 403);
}
