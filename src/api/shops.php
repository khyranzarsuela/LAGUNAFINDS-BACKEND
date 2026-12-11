<?php
// ===== Public Shops Directory & Storefront API =====
// GET /src/api/shops.php                     -> list active seller shops (optional ?q=&municipality=)
// GET /src/api/shops.php?id=2                -> single seller shop + categories + active products
// GET /src/api/shops.php?municipality=Paete  -> shops & products in a municipality
require_once __DIR__ . '/../config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_err('Method not allowed', 405);
}

$pdo = db();

// ---------- SINGLE SHOP BY SELLER ID ----------
if (isset($_GET['id']) && (int)$_GET['id'] > 0) {
    $sellerId = (int)$_GET['id'];

    $verifiedSellerSql = verified_seller_where_sql($pdo, 'u');
    $stmt = $pdo->prepare(
        "SELECT u.id, TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS seller_name,
                u.shop_name, u.pickup_address, u.maker_story, u.municipality_id, u.created_at,
                m.name AS municipality_name, m.signature_product
         FROM users u
         LEFT JOIN municipalities m ON m.id = u.municipality_id
         WHERE u.id = ? AND {$verifiedSellerSql} AND u.is_active = 1
         LIMIT 1"
    );
    $stmt->execute([$sellerId]);
    $shop = $stmt->fetch();
    if (!$shop) {
        json_err('Shop not found', 404);
    }

    $prodStmt = $pdo->prepare(
        'SELECT p.id, p.name, p.description, p.price, p.stock, c.name AS category, p.badge,
                (SELECT pi.image_url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS image_url,
                p.bg_gradient, p.municipality_id, m.name AS municipality_name,
                COALESCE(ROUND(AVG(r.rating), 1), 0) AS avg_rating,
                COUNT(r.id) AS review_count
         FROM products p
         INNER JOIN municipalities m ON m.id = p.municipality_id
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN reviews r ON r.product_id = p.id
         WHERE p.seller_id = ? AND p.is_active = 1 AND p.deleted_at IS NULL
         GROUP BY p.id
         ORDER BY p.created_at DESC'
    );
    $prodStmt->execute([$sellerId]);
    $rawProds = $prodStmt->fetchAll();

    $categories = ['All'];
    $totalRating = 0.0;
    $totalReviews = 0;
    $products = [];
    foreach ($rawProds as $p) {
        if ($p['category'] && !in_array($p['category'], $categories, true)) {
            $categories[] = $p['category'];
        }
        $rc = (int)$p['review_count'];
        $totalReviews += $rc;
        $totalRating  += ((float)$p['avg_rating']) * $rc;
        $products[] = [
            'id'                => (int)$p['id'],
            'name'              => $p['name'],
            'description'       => $p['description'],
            'price'             => (float)$p['price'],
            'stock'             => (int)$p['stock'],
            'category'          => $p['category'],
            'badge'             => $p['badge'],
            'image_url'         => $p['image_url'],
            'bg_gradient'       => $p['bg_gradient'] ?: 'linear-gradient(135deg,#c8a87a,#e8d5b0)',
            'municipality_id'   => (int)$p['municipality_id'],
            'municipality_name' => $p['municipality_name'],
            'avg_rating'        => (float)$p['avg_rating'],
            'review_count'      => $rc,
        ];
    }

    json_out([
        'ok' => true,
        'shop' => [
            'id'                => (int)$shop['id'],
            'shop_name'         => $shop['shop_name'] ?: $shop['seller_name'],
            'seller_name'       => $shop['seller_name'],
            'municipality_id'   => $shop['municipality_id'] !== null ? (int)$shop['municipality_id'] : null,
            'municipality_name' => $shop['municipality_name'],
            'signature_product' => $shop['signature_product'],
            'pickup_address'    => $shop['pickup_address'],
            'maker_story'       => $shop['maker_story'],
            'joined'            => date('Y', strtotime($shop['created_at'])),
            'product_count'     => count($products),
            'avg_rating'        => $totalReviews > 0 ? round($totalRating / $totalReviews, 1) : 0.0,
            'review_count'      => $totalReviews,
            'categories'        => $categories,
        ],
        'products' => $products,
    ]);
}

// ---------- LIST ACTIVE SHOPS ----------
$q    = trim((string)($_GET['q'] ?? ''));
$muni = trim((string)($_GET['municipality'] ?? ''));

$verifiedSellerSql = verified_seller_where_sql($pdo, 'u');
$where  = [$verifiedSellerSql, 'u.is_active = 1'];
$params = [];

if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(u.shop_name LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR u.maker_story LIKE ? OR m.name LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}

if ($muni !== '') {
    if (ctype_digit($muni)) {
        $where[] = 'u.municipality_id = ?';
        $params[] = (int)$muni;
    } else {
        $norm = preg_replace('/^sta\.?\s+/i', 'Santa ', $muni);
        $where[] = 'LOWER(m.name) = LOWER(?)';
        $params[] = $norm;
    }
}

$sql = 'SELECT u.id, TRIM(CONCAT(u.first_name, " ", u.last_name)) AS seller_name,
               u.shop_name, u.pickup_address, u.maker_story, u.municipality_id, u.created_at,
               m.name AS municipality_name, m.image_url AS municipality_image,
               (
                 SELECT pi.image_url
                 FROM products p2
                 INNER JOIN product_images pi ON pi.product_id = p2.id
                 WHERE p2.seller_id = u.id AND p2.is_active = 1 AND p2.deleted_at IS NULL
                 ORDER BY pi.is_primary DESC, p2.created_at DESC, pi.id ASC
                 LIMIT 1
               ) AS cover_image,
               GROUP_CONCAT(DISTINCT c.name ORDER BY c.name SEPARATOR ",") AS categories,
               COUNT(DISTINCT p.id) AS product_count,
               COALESCE(ROUND(AVG(r.rating), 1), 0) AS avg_rating,
               COUNT(DISTINCT r.id) AS review_count
        FROM users u
        LEFT JOIN municipalities m ON m.id = u.municipality_id
        LEFT JOIN products p ON p.seller_id = u.id AND p.is_active = 1 AND p.deleted_at IS NULL
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN reviews r ON r.product_id = p.id
        WHERE ' . implode(' AND ', $where) . '
        GROUP BY u.id
        ORDER BY product_count DESC, u.shop_name ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$shops = array_map(fn($s) => [
    'id'                => (int)$s['id'],
    'shop_name'         => $s['shop_name'] ?: $s['seller_name'],
    'seller_name'       => $s['seller_name'],
    'municipality_id'   => $s['municipality_id'] !== null ? (int)$s['municipality_id'] : null,
    'municipality_name' => $s['municipality_name'],
    'pickup_address'    => $s['pickup_address'],
    'maker_story'       => $s['maker_story'],
    'cover_image'       => $s['cover_image'] ?: $s['municipality_image'],
    'categories'        => $s['categories'] ? explode(',', $s['categories']) : [],
    'joined'            => date('Y', strtotime($s['created_at'])),
    'product_count'     => (int)$s['product_count'],
    'avg_rating'        => (float)$s['avg_rating'],
    'review_count'      => (int)$s['review_count'],
], $stmt->fetchAll());

json_out(['ok' => true, 'shops' => $shops]);
