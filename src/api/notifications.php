<?php
// ===== Notifications API =====
// GET  /src/api/notifications.php     -> list for current user (role-filtered)
// POST /src/api/notifications.php     -> {action:'read_all'} o {action:'read', ids:[...]}
require __DIR__ . '/../config/config.php';

$u = require_user(); // notifications need a real account

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Kun logged-in, kun sino ang role niya ang feed niya
    $stmt = db()->prepare(
        'SELECT id, title, body, link, is_read, created_at
         FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50'
    );
    $stmt->execute([$u['id']]);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['is_read'] = (bool)$r['is_read'];
        $r['time'] = date('M j, g:i A', strtotime($r['created_at']));
        unset($r['created_at']);
    }
    json_out(['ok' => true, 'items' => $rows]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body();
    $action = $b['action'] ?? '';
    if ($action === 'read_all') {
        $stmt = db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?');
        $stmt->execute([$u['id']]);
    } elseif ($action === 'read' && isset($b['ids']) && is_array($b['ids'])) {
        $ids = array_map('intval', $b['ids']);
        if ($ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $stmt = db()->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND id IN ($in)");
            $stmt->execute(array_merge([$u['id']], $ids));
        }
    }
    json_out(['ok' => true]);
}

json_err('Method not allowed', 405);
