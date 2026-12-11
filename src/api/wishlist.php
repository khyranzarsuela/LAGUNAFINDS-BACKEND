<?php
// ===== Wishlist API (Normalized 3NF — strictly linked via wishlists.product_id -> products.id) =====
// GET    /src/api/wishlist.php                 -> list wished products joined with live product/municipality/image data
// POST   /src/api/wishlist.php                 -> {product_id} toggle save/remove
// DELETE /src/api/wishlist.php?product_id=1    -> remove item
require __DIR__ . '/../config/config.php';

$u  = current_user();
$gt = guest_token();

if ($u && ($u['role'] ?? '') !== 'buyer') {
    json_err('Wishlist is only available in Buyer mode.', 403);
}
if (!$u && !$gt) json_err('Missing guest token', 400);

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];

// ---------- LIST ----------
if ($method === 'GET') {
    $sql =
        'SELECT w.product_id, p.name, p.price, p.stock, p.bg_gradient,
                m.name AS town,
                (SELECT pi.image_url FROM product_images pi
                 WHERE pi.product_id = p.id
                 ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC
                 LIMIT 1) AS image_url
         FROM wishlists w
         INNER JOIN products p ON p.id = w.product_id AND p.is_active = 1 AND p.deleted_at IS NULL
         INNER JOIN municipalities m ON m.id = p.municipality_id
         WHERE ' . ($u ? 'w.user_id = ?' : 'w.guest_token = ?') . '
         ORDER BY w.created_at DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$u ? $u['id'] : $gt]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $items = array_map(function ($r) {
        $pid = (int)$r['product_id'];
        $bg  = $r['image_url']
            ? "url('" . $r['image_url'] . "') center/cover no-repeat"
            : ($r['bg_gradient'] ?: 'linear-gradient(135deg,#c8a87a,#e8d5b0)');
        return [
            'product_id' => $pid,
            'key'        => (string)$pid,
            'name'       => $r['name'],
            'town'       => $r['town'],
            'price'      => (float)$r['price'],
            'stock'      => (int)$r['stock'],
            'image_url'  => $r['image_url'],
            'img'        => $bg,
        ];
    }, $rows);

    json_out(['ok' => true, 'items' => $items]);
}

// ---------- TOGGLE (add or remove) ----------
if ($method === 'POST') {
    $b = body();
    $productId = (int)($b['product_id'] ?? $b['id'] ?? (isset($b['key']) && ctype_digit((string)$b['key']) ? $b['key'] : 0));
    if ($productId <= 0) {
        json_err('Valid product_id is required.', 400);
    }

    // Verify product exists and is active
    $pChk = $pdo->prepare('SELECT id FROM products WHERE id = ? AND is_active = 1 AND deleted_at IS NULL LIMIT 1');
    $pChk->execute([$productId]);
    if (!$pChk->fetch()) {
        json_err('Product not found.', 404);
    }

    if ($u) {
        $stmt = $pdo->prepare('SELECT id FROM wishlists WHERE user_id = ? AND product_id = ?');
        $stmt->execute([$u['id'], $productId]);
    } else {
        $stmt = $pdo->prepare('SELECT id FROM wishlists WHERE guest_token = ? AND product_id = ?');
        $stmt->execute([$gt, $productId]);
    }
    $existing = $stmt->fetch();

    if ($existing) {
        $pdo->prepare('DELETE FROM wishlists WHERE id = ?')->execute([$existing['id']]);
        json_out(['ok' => true, 'wished' => false, 'product_id' => $productId]);
    }

    $ins = $pdo->prepare('INSERT INTO wishlists (user_id, guest_token, product_id) VALUES (?, ?, ?)');
    $ins->execute([$u['id'] ?? null, $u ? null : $gt, $productId]);
    json_out(['ok' => true, 'wished' => true, 'product_id' => $productId]);
}

// ---------- REMOVE ----------
if ($method === 'DELETE') {
    $productId = (int)($_GET['product_id'] ?? $_GET['key'] ?? 0);
    if ($productId <= 0) json_err('Missing product_id', 400);

    if ($u) {
        $stmt = $pdo->prepare('DELETE FROM wishlists WHERE user_id = ? AND product_id = ?');
        $stmt->execute([$u['id'], $productId]);
    } else {
        $stmt = $pdo->prepare('DELETE FROM wishlists WHERE guest_token = ? AND product_id = ?');
        $stmt->execute([$gt, $productId]);
    }
    json_out(['ok' => true]);
}

json_err('Method not allowed', 405);
