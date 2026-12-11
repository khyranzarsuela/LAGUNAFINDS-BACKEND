<?php
// ===== Shopping Cart API (DB-backed `cart_items`) =====
// GET    /src/api/cart.php                  -> current user's cart items + subtotal
// POST   /src/api/cart.php                  -> add item {product_id, quantity} OR merge {items:[{product_id, quantity}]}
// PUT    /src/api/cart.php                  -> set quantity {product_id, quantity} (<=0 removes)
// DELETE /src/api/cart.php?product_id=1     -> remove one item (or ?all=1 / no id to clear cart)
require_once __DIR__ . '/../config/config.php';

start_session();
$user   = require_role(ROLE_USER);
$userId = (int)$user['id'];
$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];

function build_cart_response(PDO $pdo, int $userId): array {
    $stmt = $pdo->prepare(
        'SELECT ci.id AS cart_item_id, ci.product_id, ci.quantity,
                p.name, p.price, p.stock, p.is_active, p.bg_gradient,
                (SELECT pi.image_url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS image_url,
                m.name AS municipality_name,
                u.shop_name, TRIM(CONCAT(u.first_name, \' \', u.last_name)) AS seller_name
         FROM cart_items ci
         INNER JOIN products p ON p.id = ci.product_id
         INNER JOIN municipalities m ON m.id = p.municipality_id
         INNER JOIN users u ON u.id = p.seller_id
         WHERE ci.user_id = ? AND p.is_active = 1 AND p.deleted_at IS NULL AND p.stock > 0
         ORDER BY ci.created_at DESC'
    );
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll();

    $items = [];
    $subtotal = 0.0;
    $itemCount = 0;

    foreach ($rows as $r) {
        $price = (float)$r['price'];
        $qty   = (int)$r['quantity'];
        $stock = (int)$r['stock'];
        $lineTotal = round($price * $qty, 2);
        $subtotal += $lineTotal;
        $itemCount += $qty;

        $bg = $r['image_url']
            ? "url('" . $r['image_url'] . "') center/cover no-repeat"
            : ($r['bg_gradient'] ?: 'linear-gradient(135deg,#c8a87a,#e8d5b0)');

        $items[] = [
            'id'           => (int)$r['product_id'],
            'cart_item_id' => (int)$r['cart_item_id'],
            'product_id'   => (int)$r['product_id'],
            'name'         => $r['name'],
            'town'         => $r['municipality_name'],
            'shop_name'    => $r['shop_name'] ?: $r['seller_name'],
            'price'        => $price,
            'stock'        => $stock,
            'qty'          => $qty,
            'line_total'   => $lineTotal,
            'image_url'    => $r['image_url'],
            'bg_gradient'  => $r['bg_gradient'],
            'img'          => $bg,
        ];
    }

    return [
        'ok'         => true,
        'items'      => $items,
        'item_count' => $itemCount,
        'subtotal'   => round($subtotal, 2),
    ];
}

// ---------- GET ----------
if ($method === 'GET') {
    json_out(build_cart_response($pdo, $userId));
}

// ---------- POST (add single or merge array) ----------
if ($method === 'POST') {
    $b = body();
    $incoming = [];

    if (isset($b['items']) && is_array($b['items'])) {
        $incoming = $b['items'];
    } elseif (isset($b['product_id'])) {
        $incoming = [['product_id' => $b['product_id'], 'quantity' => $b['quantity'] ?? $b['qty'] ?? 1]];
    }

    if (empty($incoming)) {
        json_err('product_id (or items array) is required.', 400);
    }

    $prodStmt = $pdo->prepare('SELECT id, stock, is_active FROM products WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $curStmt  = $pdo->prepare('SELECT quantity FROM cart_items WHERE user_id = ? AND product_id = ? LIMIT 1');
    $upsert   = $pdo->prepare(
        'INSERT INTO cart_items (user_id, product_id, quantity)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE quantity = VALUES(quantity), updated_at = CURRENT_TIMESTAMP'
    );

    foreach ($incoming as $entry) {
        $pid = (int)($entry['product_id'] ?? $entry['id'] ?? 0);
        $addQty = max(1, (int)($entry['quantity'] ?? $entry['qty'] ?? 1));
        if ($pid <= 0) continue;

        $prodStmt->execute([$pid]);
        $prod = $prodStmt->fetch();
        if (!$prod || !$prod['is_active']) {
            if (count($incoming) === 1) json_err('Product not found or unavailable.', 404);
            continue;
        }
        $stock = (int)$prod['stock'];
        if ($stock <= 0) {
            if (count($incoming) === 1) json_err('This product is out of stock.', 400);
            continue;
        }

        $curStmt->execute([$userId, $pid]);
        $existing = $curStmt->fetch();
        $newQty = min($stock, ($existing ? (int)$existing['quantity'] : 0) + $addQty);

        $upsert->execute([$userId, $pid, $newQty]);
    }

    json_out(build_cart_response($pdo, $userId));
}

// ---------- PUT (set exact quantity) ----------
if ($method === 'PUT') {
    $b   = body();
    $pid = (int)($b['product_id'] ?? $b['id'] ?? 0);
    $qty = (int)($b['quantity'] ?? $b['qty'] ?? 0);

    if ($pid <= 0) {
        json_err('product_id is required.', 400);
    }

    if ($qty <= 0) {
        $del = $pdo->prepare('DELETE FROM cart_items WHERE user_id = ? AND product_id = ?');
        $del->execute([$userId, $pid]);
        json_out(build_cart_response($pdo, $userId));
    }

    $prodStmt = $pdo->prepare('SELECT stock, is_active FROM products WHERE id = ? AND deleted_at IS NULL LIMIT 1');
    $prodStmt->execute([$pid]);
    $prod = $prodStmt->fetch();
    if (!$prod || !$prod['is_active']) {
        json_err('Product not found.', 404);
    }
    if ($qty > (int)$prod['stock']) {
        json_err('Only ' . (int)$prod['stock'] . ' item(s) available in stock.', 400);
    }

    $upsert = $pdo->prepare(
        'INSERT INTO cart_items (user_id, product_id, quantity)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE quantity = VALUES(quantity), updated_at = CURRENT_TIMESTAMP'
    );
    $upsert->execute([$userId, $pid, $qty]);

    json_out(build_cart_response($pdo, $userId));
}

// ---------- DELETE (remove one or clear all) ----------
if ($method === 'DELETE') {
    $b   = body();
    $pid = (int)($_GET['product_id'] ?? $b['product_id'] ?? 0);
    $all = !empty($_GET['all']) || $pid === 0;

    if ($all) {
        $stmt = $pdo->prepare('DELETE FROM cart_items WHERE user_id = ?');
        $stmt->execute([$userId]);
    } else {
        $stmt = $pdo->prepare('DELETE FROM cart_items WHERE user_id = ? AND product_id = ?');
        $stmt->execute([$userId, $pid]);
    }

    json_out(build_cart_response($pdo, $userId));
}

json_err('Method not allowed', 405);
