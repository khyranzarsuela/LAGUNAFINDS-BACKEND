<?php
// ===== Products API (CRUD for Seller / Admin) =====
// Normalized 3NF: uses category_id FK -> categories(id), stores primary & gallery photos
// in product_images (is_primary = 1 for cover, 0 for extra gallery), and soft-deletes (deleted_at) when orders exist.
require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');

start_session();

$user    = require_role('seller', 'admin');
$user_id = (int)$user['id'];
$role    = $user['role'];
$pdo     = db();

$method = $_SERVER['REQUEST_METHOD'];
$input  = body();

function resolve_category_id(PDO $pdo, int $catId, string $catName): ?int {
    if ($catId > 0) {
        $stmt = $pdo->prepare('SELECT id FROM categories WHERE id = ? LIMIT 1');
        $stmt->execute([$catId]);
        if ($row = $stmt->fetch()) return (int)$row['id'];
    }
    if ($catName !== '') {
        $stmt = $pdo->prepare('SELECT id FROM categories WHERE LOWER(name) = LOWER(?) OR LOWER(slug) = LOWER(?) LIMIT 1');
        $stmt->execute([$catName, $catName]);
        if ($row = $stmt->fetch()) return (int)$row['id'];
    }
    return null;
}

function sync_primary_image(PDO $pdo, int $productId, ?string $imageUrl): void {
    $pdo->prepare('DELETE FROM product_images WHERE product_id = ? AND is_primary = 1')->execute([$productId]);
    $clean = trim((string)($imageUrl ?? ''));
    if ($clean !== '') {
        $pdo->prepare('INSERT INTO product_images (product_id, image_url, is_primary, sort_order) VALUES (?, ?, 1, 0)')
            ->execute([$productId, $clean]);
    }
}

function sync_gallery_images(PDO $pdo, int $productId, array $galleryUrls): void {
    $pdo->prepare('DELETE FROM product_images WHERE product_id = ? AND is_primary = 0')->execute([$productId]);
    $ins = $pdo->prepare('INSERT INTO product_images (product_id, image_url, is_primary, sort_order) VALUES (?, ?, 0, ?)');
    $order = 1;
    foreach ($galleryUrls as $url) {
        $clean = trim((string)$url);
        if ($clean === '') continue;
        $ins->execute([$productId, $clean, $order++]);
    }
}

// ---------- GET: LIST PRODUCTS (excluding soft-deleted) ----------
if ($method === 'GET') {
    $baseSql =
        'SELECT p.*, m.name AS municipality_name,
                c.name AS category, c.name AS category_name,
                (SELECT pi.image_url FROM product_images pi
                 WHERE pi.product_id = p.id
                 ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC
                 LIMIT 1) AS image_url
         FROM products p
         LEFT JOIN municipalities m ON p.municipality_id = m.id
         LEFT JOIN categories c ON c.id = p.category_id';

    if ($role === 'admin') {
        $stmt = $pdo->prepare($baseSql . ' WHERE p.deleted_at IS NULL ORDER BY p.created_at DESC');
        $stmt->execute();
    } else {
        $stmt = $pdo->prepare($baseSql . ' WHERE p.seller_id = ? AND p.deleted_at IS NULL ORDER BY p.created_at DESC');
        $stmt->execute([$user_id]);
    }
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($products) {
        $imgStmt = $pdo->prepare(
            'SELECT image_url FROM product_images
             WHERE product_id = ? AND is_primary = 0
             ORDER BY sort_order ASC, id ASC'
        );
        foreach ($products as &$p) {
            $imgStmt->execute([$p['id']]);
            $p['gallery_images'] = array_column($imgStmt->fetchAll(PDO::FETCH_ASSOC), 'image_url');
        }
        unset($p);
    }

    json_out(['ok' => true, 'products' => $products]);
}

// ---------- POST: CREATE PRODUCT ----------
if ($method === 'POST') {
    $name            = trim((string)($input['name'] ?? ''));
    $price           = floatval($input['price'] ?? 0);
    $stock           = intval($input['stock'] ?? 0);
    $municipality_id = intval($input['municipality_id'] ?? 0);
    $description     = trim((string)($input['description'] ?? ''));
    $image_url       = trim((string)($input['image_url'] ?? ''));
    $gallery         = is_array($input['gallery_images'] ?? null) ? $input['gallery_images'] : [];

    $category_id = resolve_category_id(
        $pdo,
        intval($input['category_id'] ?? 0),
        trim((string)($input['category'] ?? ''))
    );

    if (!$name || $price <= 0 || $stock < 0 || !$category_id || !$municipality_id) {
        json_err('Missing required fields (name, price, stock, valid category, municipality).', 400);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO products (seller_id, municipality_id, category_id, name, price, stock, description, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, NOW())'
    );
    $stmt->execute([$user_id, $municipality_id, $category_id, $name, $price, $stock, $description]);
    $productId = (int)$pdo->lastInsertId();

    if ($image_url !== '') {
        sync_primary_image($pdo, $productId, $image_url);
    }
    if ($gallery) {
        sync_gallery_images($pdo, $productId, $gallery);
    }

    json_out(['ok' => true, 'product_id' => $productId], 201);
}

// ---------- PUT: UPDATE PRODUCT ----------
if ($method === 'PUT') {
    $product_id      = intval($input['product_id'] ?? 0);
    $name            = trim((string)($input['name'] ?? ''));
    $price           = floatval($input['price'] ?? 0);
    $has_stock       = array_key_exists('stock', $input);
    $stock           = $has_stock ? intval($input['stock']) : -1;
    $municipality_id = intval($input['municipality_id'] ?? 0);
    $description     = array_key_exists('description', $input) ? trim((string)$input['description']) : null;
    $has_image       = array_key_exists('image_url', $input);
    $image_url       = $has_image ? trim((string)$input['image_url']) : null;
    $is_active       = isset($input['is_active']) ? ($input['is_active'] ? 1 : 0) : null;
    $has_gallery     = array_key_exists('gallery_images', $input) && is_array($input['gallery_images']);

    if (!$product_id) {
        json_err('Product ID required', 400);
    }

    // Quick Restock action via Stored Procedure sp_restock_product
    if (($input['action'] ?? '') === 'restock') {
        $addQty = intval($input['add_qty'] ?? 0);
        $sp = $pdo->prepare('CALL sp_restock_product(?, ?, ?)');
        $sp->execute([$product_id, $user_id, $addQty]);
        $row = $sp->fetch(PDO::FETCH_ASSOC);
        $sp->closeCursor();
        json_out([
            'ok'         => true,
            'product_id' => (int)($row['product_id'] ?? $product_id),
            'name'       => $row['name'] ?? '',
            'stock'      => (int)($row['stock'] ?? 0),
        ]);
    }

    if ($role === 'seller') {
        $check = $pdo->prepare('SELECT seller_id FROM products WHERE id = ? AND deleted_at IS NULL');
        $check->execute([$product_id]);
        $prod = $check->fetch(PDO::FETCH_ASSOC);
        if (!$prod || (int)$prod['seller_id'] !== $user_id) {
            json_err('Not your product', 403);
        }
    }

    $fields = [];
    $params = [];
    if ($name !== '') { $fields[] = 'name = ?'; $params[] = $name; }
    if ($price > 0) { $fields[] = 'price = ?'; $params[] = $price; }
    if ($has_stock && $stock >= 0) { $fields[] = 'stock = ?'; $params[] = $stock; }
    if ($municipality_id > 0) { $fields[] = 'municipality_id = ?'; $params[] = $municipality_id; }
    if ($description !== null) { $fields[] = 'description = ?'; $params[] = $description; }
    if ($is_active !== null) { $fields[] = 'is_active = ?'; $params[] = $is_active; }

    if (array_key_exists('category_id', $input) || array_key_exists('category', $input)) {
        $category_id = resolve_category_id(
            $pdo,
            intval($input['category_id'] ?? 0),
            trim((string)($input['category'] ?? ''))
        );
        if ($category_id !== null) {
            $fields[] = 'category_id = ?';
            $params[] = $category_id;
        }
    }

    if (!empty($fields)) {
        $params[] = $product_id;
        $pdo->prepare('UPDATE products SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($params);
    }

    if ($has_image) {
        sync_primary_image($pdo, $product_id, $image_url);
    }
    if ($has_gallery) {
        sync_gallery_images($pdo, $product_id, $input['gallery_images']);
    }

    json_out(['ok' => true]);
}

// ---------- DELETE: HARD DELETE OR SOFT-DELETE (deleted_at) IF ORDERS EXIST ----------
if ($method === 'DELETE') {
    $product_id = intval($input['product_id'] ?? $_GET['product_id'] ?? 0);
    if (!$product_id) {
        json_err('Product ID required', 400);
    }

    if ($role === 'seller') {
        $check = $pdo->prepare('SELECT seller_id FROM products WHERE id = ?');
        $check->execute([$product_id]);
        $prod = $check->fetch(PDO::FETCH_ASSOC);
        if (!$prod || (int)$prod['seller_id'] !== $user_id) {
            json_err('Not your product', 403);
        }
    }

    $ordCheck = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE product_id = ?');
    $ordCheck->execute([$product_id]);
    if ((int)$ordCheck->fetchColumn() > 0) {
        $pdo->prepare('DELETE FROM cart_items WHERE product_id = ?')->execute([$product_id]);
        $pdo->prepare('DELETE FROM wishlists WHERE product_id = ?')->execute([$product_id]);
        $pdo->prepare('UPDATE products SET is_active = 0, stock = 0, deleted_at = NOW() WHERE id = ?')->execute([$product_id]);
        json_out([
            'ok'       => true,
            'archived' => true,
            'message'  => 'Product removed from your store (order history preserved).',
        ]);
    }

    $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$product_id]);
    json_out(['ok' => true, 'archived' => false]);
}

json_err('Method not allowed', 405);
