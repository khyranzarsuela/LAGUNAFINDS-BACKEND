<?php
// ===== Public Municipalities API =====
// GET /src/api/municipalities.php             -> all 29 Laguna municipalities with product & seller counts
// GET /src/api/municipalities.php?id=18       -> single municipality + its shops + active products
// GET /src/api/municipalities.php?name=Paete  -> lookup by municipality name
require_once __DIR__ . '/../config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_err('Method not allowed', 405);
}

$pdo = db();

// ---------- SINGLE MUNICIPALITY ----------
$id   = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$name = trim((string)($_GET['name'] ?? ''));

if ($id > 0 || $name !== '') {
    if ($id > 0) {
        $stmt = $pdo->prepare('SELECT id, name, signature_product, products, image_url FROM municipalities WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
    } else {
        $norm = preg_replace('/^sta\.?\s+/i', 'Santa ', $name);
        $stmt = $pdo->prepare('SELECT id, name, signature_product, products, image_url FROM municipalities WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $stmt->execute([$norm]);
    }
    $muni = $stmt->fetch();
    if (!$muni) {
        json_err('Municipality not found', 404);
    }

    $muniId = (int)$muni['id'];

    // Active sellers in this municipality
    $shopStmt = $pdo->prepare(
        'SELECT u.id, TRIM(CONCAT(u.first_name, " ", u.last_name)) AS seller_name,
                u.shop_name, u.pickup_address, u.maker_story,
                COUNT(p.id) AS product_count
         FROM users u
         LEFT JOIN products p ON p.seller_id = u.id AND p.is_active = 1 AND p.deleted_at IS NULL
         WHERE u.role_id = ? AND u.is_active = 1 AND u.municipality_id = ?
         GROUP BY u.id
         ORDER BY product_count DESC, u.shop_name ASC'
    );
    $shopStmt->execute([ROLE_SELLER, $muniId]);
    $shops = array_map(fn($s) => [
        'id'             => (int)$s['id'],
        'shop_name'      => $s['shop_name'] ?: $s['seller_name'],
        'seller_name'    => $s['seller_name'],
        'pickup_address' => $s['pickup_address'],
        'maker_story'    => $s['maker_story'],
        'product_count'  => (int)$s['product_count'],
    ], $shopStmt->fetchAll());

    // Active products tagged with this municipality
    $prodStmt = $pdo->prepare(
        'SELECT p.id, p.seller_id, p.name, p.description, p.price, p.stock, c.name AS category,
                p.badge, p.bg_gradient,
                (SELECT pi.image_url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS image_url,
                u.shop_name, TRIM(CONCAT(u.first_name, " ", u.last_name)) AS seller_name
         FROM products p
         INNER JOIN users u ON u.id = p.seller_id
         LEFT JOIN categories c ON c.id = p.category_id
         WHERE p.is_active = 1 AND p.deleted_at IS NULL AND p.municipality_id = ?
         ORDER BY p.created_at DESC'
    );
    $prodStmt->execute([$muniId]);
    $products = array_map(fn($p) => [
        'id'          => (int)$p['id'],
        'seller_id'   => (int)$p['seller_id'],
        'name'        => $p['name'],
        'description' => $p['description'],
        'price'       => (float)$p['price'],
        'stock'       => (int)$p['stock'],
        'category'    => $p['category'],
        'badge'       => $p['badge'],
        'image_url'   => $p['image_url'],
        'bg_gradient' => $p['bg_gradient'] ?: 'linear-gradient(135deg,#c8a87a,#e8d5b0)',
        'shop_name'   => $p['shop_name'] ?: $p['seller_name'],
    ], $prodStmt->fetchAll());

    json_out([
        'ok' => true,
        'municipality' => [
            'id'                => $muniId,
            'name'              => $muni['name'],
            'signature_product' => $muni['signature_product'],
            'featured_products' => $muni['products'],
            'image_url'         => $muni['image_url'] ?? null,
        ],
        'shops'    => $shops,
        'products' => $products,
    ]);
}

// ---------- LIST ALL MUNICIPALITIES ----------
$stmt = $pdo->prepare(
    'SELECT m.id, m.name, m.signature_product, m.products, m.image_url,
            (SELECT COUNT(*) FROM products p WHERE p.municipality_id = m.id AND p.is_active = 1 AND p.deleted_at IS NULL) AS product_count,
            (SELECT COUNT(*) FROM users u WHERE u.municipality_id = m.id AND u.role_id = ? AND u.is_active = 1) AS seller_count
     FROM municipalities m
     ORDER BY m.name ASC'
);
$stmt->execute([ROLE_SELLER]);
$rows = array_map(fn($r) => [
    'id'                => (int)$r['id'],
    'name'              => $r['name'],
    'signature_product' => $r['signature_product'],
    'featured_products' => $r['products'],
    'image_url'         => $r['image_url'] ?? null,
    'product_count'     => (int)$r['product_count'],
    'seller_count'      => (int)$r['seller_count'],
], $stmt->fetchAll());

json_out(['ok' => true, 'municipalities' => $rows]);
