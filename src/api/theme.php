<?php
// ===== Global Theme Preference Cookie API (browser-only via $_COOKIE['lf_theme']) =====
// GET  /src/api/theme.php -> returns current $_COOKIE['lf_theme'] ('light' or 'dark')
// POST /src/api/theme.php -> { theme: 'dark' | 'light' } sets lf_theme browser cookie
require_once __DIR__ . '/../config/config.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $theme = (($_COOKIE['lf_theme'] ?? '') === 'dark') ? 'dark' : 'light';
    json_out(['ok' => true, 'theme' => $theme]);
}

if ($method === 'POST') {
    $b = body();
    $theme = (strtolower(trim((string)($b['theme'] ?? 'light'))) === 'dark') ? 'dark' : 'light';
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    setcookie('lf_theme', $theme, [
        'expires'  => time() + 60 * 60 * 24 * 365,
        'path'     => '/',
        'secure'   => $secure,
        'httponly' => false,
        'samesite' => $secure ? 'None' : 'Lax',
    ]);
    $_COOKIE['lf_theme'] = $theme;
    json_out(['ok' => true, 'theme' => $theme]);
}

json_err('Method not allowed', 405);
