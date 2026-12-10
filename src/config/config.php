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

    error_log('[LagunaFinds DB Error] ' . $e->getMessage());
    json_out([
        'ok'    => false,
        'error' => 'Database error. Make sure MySQL is running and lagunafinds schema is imported.',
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

// Allow local dev origins (e.g. Live Server or separate port) with credentials
if (!empty($_SERVER['HTTP_ORIGIN'])) {
    $origin = $_SERVER['HTTP_ORIGIN'];
    if (preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#i', $origin)) {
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

const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'lagunafinds';
const DB_USER = 'root';
const DB_PASS = '';

// Role IDs matching `roles` table
const ROLE_ADMIN  = 1;
const ROLE_SELLER = 2;
const ROLE_USER   = 3;
const ROLE_RIDER  = 4;

function start_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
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
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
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
