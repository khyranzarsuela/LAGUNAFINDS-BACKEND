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
    $isDebug = in_array(strtolower((string)(env_val('APP_DEBUG') ?? '')), ['1', 'true', 'yes'], true);
    $safeDetail = DB_PASS !== '' ? str_replace(DB_PASS, '***', $e->getMessage()) : $e->getMessage();
    $hint = match ($driverCode) {
        1045 => 'Database authentication failed. Please contact the system administrator.',
        1049 => 'Database schema is unavailable. Please contact the system administrator.',
        2002 => 'Database service is temporarily unreachable. Please try again shortly.',
        3159 => 'Secure database connection required. Please contact the system administrator.',
        1146 => 'Required database table or view is missing. Please import the latest LagunaFinds SQL migrations.',
        default => 'A database error occurred while processing your request. Please try again.',
    };
    $payload = ['ok' => false, 'error' => $hint];
    if ($isDebug) {
        $payload['debug'] = '[' . ($sqlState ?: 'DB') . '/' . $driverCode . '] ' . $safeDetail;
    }
    json_out($payload, 500);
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

function role_slug_to_id(string $slug): int {
    return match (strtolower(trim($slug))) {
        'admin'          => ROLE_ADMIN,
        'seller'         => ROLE_SELLER,
        'buyer', 'user'  => ROLE_USER,
        'rider'          => ROLE_RIDER,
        default          => 0,
    };
}

function role_id_to_slug(int $id): string {
    return match ($id) {
        ROLE_ADMIN  => 'admin',
        ROLE_SELLER => 'seller',
        ROLE_RIDER  => 'rider',
        default     => 'buyer',
    };
}

function role_id_to_name(int $id): string {
    return match ($id) {
        ROLE_ADMIN  => 'Admin',
        ROLE_SELLER => 'Seller',
        ROLE_RIDER  => 'Rider',
        default     => 'User',
    };
}

function has_user_roles_table(PDO $pdo): bool {
    static $exists = null;
    if ($exists === null) {
        try {
            $exists = (bool)$pdo->query("SHOW TABLES LIKE 'user_roles'")->fetch();
        } catch (Throwable $e) {
            $exists = false;
        }
    }
    return $exists;
}

function has_seller_status_col(PDO $pdo): bool {
    static $exists = null;
    if ($exists === null) {
        try {
            $exists = (bool)$pdo->query("SHOW COLUMNS FROM users LIKE 'seller_status'")->fetch();
        } catch (Throwable $e) {
            $exists = false;
        }
    }
    return $exists;
}

/**
 * SQL predicate matching any verified seller (either registered as Seller OR Buyer upgraded via Shop Verification).
 */
function verified_seller_where_sql(PDO $pdo, string $alias = 'u'): string {
    if (has_user_roles_table($pdo) && has_seller_status_col($pdo)) {
        return "({$alias}.role_id = " . ROLE_SELLER . " OR {$alias}.seller_status = 'verified' OR EXISTS (SELECT 1 FROM user_roles _ur WHERE _ur.user_id = {$alias}.id AND _ur.role_id = " . ROLE_SELLER . "))";
    }
    if (has_seller_status_col($pdo)) {
        return "({$alias}.role_id = " . ROLE_SELLER . " OR {$alias}.seller_status = 'verified')";
    }
    return "({$alias}.role_id = " . ROLE_SELLER . ")";
}

/**
 * Returns the ordered array of eligible role slugs for a user.
 * - Admins strictly get ['admin'] (never eligible for account switching).
 * - Non-admins always include 'buyer' plus any verified secondary role ('seller' or 'rider').
 */
function user_eligible_roles(PDO $pdo, int $uid, int $primaryRoleId, int $isActive = 1, string $sellerStatus = 'none'): array {
    if ($primaryRoleId === ROLE_ADMIN) {
        return ['admin'];
    }

    $slugs = [];
    if (has_user_roles_table($pdo)) {
        try {
            $stmt = $pdo->prepare(
                'SELECT r.slug
                 FROM user_roles ur
                 INNER JOIN roles r ON r.id = ur.role_id
                 WHERE ur.user_id = ?
                 ORDER BY ur.role_id ASC'
            );
            $stmt->execute([$uid]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $s) {
                $norm = strtolower((string)$s);
                if ($norm !== '' && $norm !== 'admin' && !in_array($norm, $slugs, true)) {
                    $slugs[] = $norm;
                }
            }
        } catch (Throwable $e) {
            $slugs = [];
        }
    }

    if (empty($slugs)) {
        $slugs[] = 'buyer';
        if ($primaryRoleId === ROLE_SELLER && $isActive) {
            $slugs[] = 'seller';
        } elseif ($primaryRoleId === ROLE_RIDER && $isActive) {
            $slugs[] = 'rider';
        }
    } else {
        if (!in_array('buyer', $slugs, true)) {
            array_unshift($slugs, 'buyer');
        }
        if ($primaryRoleId === ROLE_SELLER && $isActive && !in_array('seller', $slugs, true)) {
            $slugs[] = 'seller';
        }
        if ($primaryRoleId === ROLE_RIDER && $isActive && !in_array('rider', $slugs, true)) {
            $slugs[] = 'rider';
        }
    }

    if ($sellerStatus === 'verified' && !in_array('seller', $slugs, true) && !in_array('rider', $slugs, true)) {
        $slugs[] = 'seller';
    }

    // Keep clean canonical order: buyer first, then seller/rider
    $order = ['buyer' => 1, 'seller' => 2, 'rider' => 3];
    usort($slugs, fn($a, $b) => ($order[$a] ?? 9) <=> ($order[$b] ?? 9));
    return array_values(array_unique($slugs));
}

/**
 * Resolves the user's currently active role from explicit override, $_SESSION['active_role'], or primary role default.
 */
function resolve_active_role(array $eligibleRoles, int $primaryRoleId, ?string $preferred = null): string {
    if ($primaryRoleId === ROLE_ADMIN) {
        return 'admin';
    }
    if ($preferred !== null) {
        $prefNorm = strtolower(trim($preferred));
        if ($prefNorm === 'user') $prefNorm = 'buyer';
        if (in_array($prefNorm, $eligibleRoles, true)) {
            return $prefNorm;
        }
    }
    $sessRole = isset($_SESSION['active_role']) ? strtolower(trim((string)$_SESSION['active_role'])) : '';
    if ($sessRole === 'user') $sessRole = 'buyer';
    if ($sessRole !== '' && in_array($sessRole, $eligibleRoles, true)) {
        return $sessRole;
    }
    $primarySlug = role_id_to_slug($primaryRoleId);
    if (in_array($primarySlug, $eligibleRoles, true)) {
        return $primarySlug;
    }
    return 'buyer';
}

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
    $activeRole   = (string)($user['active_role'] ?? $user['role'] ?? 'buyer');
    $activeRoleId = (int)($user['active_role_id'] ?? $user['role_id'] ?? ROLE_USER);
    $_SESSION['logged_in']     = true;
    $_SESSION['uid']           = (int)$user['id'];
    $_SESSION['user_id']       = (int)$user['id'];
    $_SESSION['username']      = (string)($user['username'] ?? '');
    $_SESSION['email']         = (string)$user['email'];
    $_SESSION['name']          = (string)$user['name'];
    $_SESSION['role_id']       = $activeRoleId;
    $_SESSION['role']          = $activeRole;
    $_SESSION['active_role']   = $activeRole;
    $_SESSION['roles']         = is_array($user['roles'] ?? null) ? $user['roles'] : [$activeRole];
    $_SESSION['seller_status'] = (string)($user['seller_status'] ?? 'none');
    $_SESSION['role_name']     = (string)($user['role_name'] ?? role_id_to_name($activeRoleId));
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
        // Disable ANSI_QUOTES per session (enabled by default on Aiven MySQL 8) for compatibility
        $pdo->exec("SET SESSION sql_mode = REPLACE(@@sql_mode, 'ANSI_QUOTES', '')");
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

// Current session user (or null) — exposes active_role as role/role_id so require_role() enforces strict active-role RBAC
function current_user(bool $refresh = false): ?array {
    start_session();
    $uid = $_SESSION['user_id'] ?? $_SESSION['uid'] ?? null;
    if (empty($uid)) return null;

    static $cachedUid = null;
    static $user = null;
    if ($refresh || $cachedUid !== (int)$uid) {
        $cachedUid = (int)$uid;
        $pdo = db();
        $sellerCol = has_seller_status_col($pdo) ? 'u.seller_status,' : "'none' AS seller_status,";
        $stmt = $pdo->prepare(
            "SELECT u.id, u.first_name, u.last_name, u.username, u.email, u.role_id,
                    r.slug AS primary_role, r.name AS primary_role_name,
                    u.municipality_id, u.is_active, {$sellerCol}
                    u.address, u.vehicle_type, u.vehicle_id, u.shop_name
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = ?"
        );
        $stmt->execute([$cachedUid]);
        $row = $stmt->fetch() ?: null;
        if ($row) {
            $primaryRoleId = (int)$row['role_id'];
            $isActive      = (int)$row['is_active'];
            $sellerStatus  = (string)($row['seller_status'] ?? 'none');
            if ($primaryRoleId === ROLE_SELLER && $isActive && $sellerStatus === 'none') {
                $sellerStatus = 'verified';
            }
            $eligibleRoles = user_eligible_roles($pdo, (int)$row['id'], $primaryRoleId, $isActive, $sellerStatus);
            $activeRole    = resolve_active_role($eligibleRoles, $primaryRoleId);
            $activeRoleId  = role_slug_to_id($activeRole);

            $row['id']              = (int)$row['id'];
            $row['primary_role_id'] = $primaryRoleId;
            $row['roles']           = $eligibleRoles;
            $row['active_role']     = $activeRole;
            $row['active_role_id']  = $activeRoleId;
            $row['role']            = $activeRole;
            $row['role_id']         = $activeRoleId;
            $row['role_name']       = role_id_to_name($activeRoleId);
            $row['seller_status']   = $sellerStatus;
            $row['is_active']       = $isActive;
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
