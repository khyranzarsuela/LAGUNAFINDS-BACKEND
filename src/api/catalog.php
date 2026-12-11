<?php
// ===== Public Storefront Catalog API =====
// GET /src/api/catalog.php              -> filterable/searchable/paginated active products + facets
// GET /src/api/catalog.php?id=1         -> single product detail + images + seller + rating breakdown + reviews + related
require_once __DIR__ . '/../config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_err('Method not allowed', 405);
}

$pdo = db();

$primaryImgSql = '(SELECT pi.image_url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1)';

// ---------- SINGLE PRODUCT DETAIL ----------
if (isset($_GET['id']) && (int)$_GET['id'] > 0) {
    $id = (int)$_GET['id'];

    $stmt = $pdo->prepare(
        'SELECT p.id, p.seller_id, p.municipality_id, p.category_id, p.name, p.description, p.price, p.stock,
                c.name AS category, p.badge, p.bg_gradient, p.is_active, p.created_at,
                m.name AS municipality_name, m.signature_product, m.local_history AS municipality_history,
                u.first_name, u.last_name, u.shop_name, u.pickup_address, u.maker_story, u.phone AS seller_phone,
                sm.name AS seller_municipality
         FROM products p
         INNER JOIN municipalities m ON m.id = p.municipality_id
         INNER JOIN users u ON u.id = p.seller_id
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN municipalities sm ON sm.id = u.municipality_id
         WHERE p.id = ? AND p.is_active = 1 AND p.deleted_at IS NULL
         LIMIT 1'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        json_err('Product not found', 404);
    }

    // All product images (primary cover photo first, then gallery)
    $imgStmt = $pdo->prepare(
        'SELECT id, image_url, is_primary, sort_order
         FROM product_images
         WHERE product_id = ?
         ORDER BY is_primary DESC, sort_order ASC, id ASC'
    );
    $imgStmt->execute([$id]);
    $images = $imgStmt->fetchAll();
    $primaryImageUrl = $images[0]['image_url'] ?? null;

    // Reviews + rating breakdown
    $revStmt = $pdo->prepare(
        'SELECT r.id, r.rating, r.comment, r.photo_url, r.is_verified, r.created_at,
                u.first_name, u.last_name
         FROM reviews r
         INNER JOIN users u ON u.id = r.user_id
         WHERE r.product_id = ?
         ORDER BY r.created_at DESC
         LIMIT 50'
    );
    $revStmt->execute([$id]);
    $rawReviews = $revStmt->fetchAll();

    $dist = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
    $sum = 0;
    $reviews = [];
    foreach ($rawReviews as $r) {
        $rating = max(1, min(5, (int)$r['rating']));
        $dist[$rating]++;
        $sum += $rating;
        $lastInitial = $r['last_name'] ? strtoupper(mb_substr($r['last_name'], 0, 1)) . '.' : '';
        $reviews[] = [
            'id'          => (int)$r['id'],
            'reviewer'    => trim($r['first_name'] . ' ' . $lastInitial),
            'rating'      => $rating,
            'comment'     => $r['comment'],
            'photo_url'   => $r['photo_url'],
            'is_verified' => (bool)$r['is_verified'],
            'date'        => date('M j, Y', strtotime($r['created_at'])),
            'created_at'  => $r['created_at'],
        ];
    }
    $count = count($reviews);
    $avg = $count > 0 ? round($sum / $count, 1) : 0.0;

    // Related products (same municipality or category)
    $relStmt = $pdo->prepare(
        "SELECT p.id, p.name, p.price, p.stock, c.name AS category, p.badge, p.bg_gradient,
                $primaryImgSql AS image_url,
                m.name AS municipality_name
         FROM products p
         INNER JOIN municipalities m ON m.id = p.municipality_id
         LEFT JOIN categories c ON c.id = p.category_id
         WHERE p.is_active = 1 AND p.deleted_at IS NULL AND p.id <> ?
           AND (p.municipality_id = ? OR (p.category_id IS NOT NULL AND p.category_id = ?))
         ORDER BY (p.municipality_id = ?) DESC, p.created_at DESC
         LIMIT 4"
    );
    $relStmt->execute([$id, $row['municipality_id'], $row['category_id'] ?? 0, $row['municipality_id']]);
    $related = array_map(fn($r) => [
        'id'                => (int)$r['id'],
        'name'              => $r['name'],
        'price'             => (float)$r['price'],
        'stock'             => (int)$r['stock'],
        'category'          => $r['category'],
        'badge'             => $r['badge'],
        'image_url'         => $r['image_url'],
        'bg_gradient'       => $r['bg_gradient'],
        'municipality_name' => $r['municipality_name'],
    ], $relStmt->fetchAll());

    $sellerName = trim($row['first_name'] . ' ' . $row['last_name']);
    json_out([
        'ok' => true,
        'product' => [
            'id'                => (int)$row['id'],
            'seller_id'         => (int)$row['seller_id'],
            'municipality_id'      => (int)$row['municipality_id'],
            'municipality_name'    => $row['municipality_name'],
            'municipality_history' => $row['municipality_history'] ?? null,
            'category_id'       => $row['category_id'] !== null ? (int)$row['category_id'] : null,
            'name'              => $row['name'],
            'description'       => $row['description'],
            'price'             => (float)$row['price'],
            'stock'             => (int)$row['stock'],
            'category'          => $row['category'],
            'badge'             => $row['badge'],
            'image_url'         => $primaryImageUrl,
            'bg_gradient'       => $row['bg_gradient'] ?: 'linear-gradient(135deg,#c8a87a,#e8d5b0)',
            'created_at'        => $row['created_at'],
            'images'            => $images,
            'seller'            => [
                'id'                => (int)$row['seller_id'],
                'name'              => $sellerName,
                'shop_name'         => $row['shop_name'] ?: $sellerName,
                'municipality_name' => $row['seller_municipality'] ?: $row['municipality_name'],
                'pickup_address'    => $row['pickup_address'],
                'maker_story'       => $row['maker_story'],
            ],
            'rating_summary'    => [
                'avg'          => $avg,
                'count'        => $count,
                'distribution' => $dist,
            ],
        ],
        'reviews' => $reviews,
        'related' => $related,
    ]);
}

// ---------- LIST / SEARCH / FILTER / SORT / PAGINATE ----------
$q           = trim((string)($_GET['q'] ?? ''));
$muniParam   = trim((string)($_GET['municipality'] ?? $_GET['muni'] ?? ''));
$catParam    = trim((string)($_GET['category'] ?? ''));
$sellerId    = isset($_GET['seller_id']) ? (int)$_GET['seller_id'] : 0;
$minPrice    = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? (float)$_GET['min_price'] : null;
$maxPrice    = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? (float)$_GET['max_price'] : null;
$sort        = trim((string)($_GET['sort'] ?? 'default'));
$page        = max(1, (int)($_GET['page'] ?? 1));
$limit       = max(1, min(50, (int)($_GET['limit'] ?? 12)));
$offset      = ($page - 1) * $limit;

$where  = ['1 = 1'];
$params = [];

if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(v.name LIKE ? OR v.description LIKE ? OR v.category LIKE ? OR v.municipality_name LIKE ? OR v.shop_name LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}

if ($muniParam !== '') {
    $tokens = array_values(array_filter(array_map('trim', explode(',', $muniParam))));
    if ($tokens) {
        $mConds = [];
        foreach ($tokens as $tok) {
            if (ctype_digit($tok)) {
                $mConds[] = 'v.municipality_id = ?';
                $params[] = (int)$tok;
            } else {
                $norm = preg_replace('/^sta\.?\s+/i', 'Santa ', $tok);
                $mConds[] = 'LOWER(v.municipality_name) = LOWER(?)';
                $params[] = $norm;
            }
        }
        $where[] = '(' . implode(' OR ', $mConds) . ')';
    }
}

if ($catParam !== '') {
    $cats = array_values(array_filter(array_map('trim', explode(',', $catParam))));
    if ($cats) {
        $cConds = [];
        foreach ($cats as $cat) {
            if (ctype_digit($cat)) {
                $cConds[] = 'v.category_id = ?';
                $params[] = (int)$cat;
            } else {
                $cConds[] = '(LOWER(v.category) = LOWER(?) OR LOWER(v.category_slug) = LOWER(?))';
                $params[] = $cat;
                $params[] = $cat;
            }
        }
        $where[] = '(' . implode(' OR ', $cConds) . ')';
    }
}

if ($sellerId > 0) {
    $where[] = 'v.seller_id = ?';
    $params[] = $sellerId;
}

if ($minPrice !== null && $minPrice >= 0) {
    $where[] = 'v.price >= ?';
    $params[] = $minPrice;
}

if ($maxPrice !== null && $maxPrice >= 0) {
    $where[] = 'v.price <= ?';
    $params[] = $maxPrice;
}

$whereSql = implode(' AND ', $where);

// Total count (via vw_product_catalog)
$countSql = "SELECT COUNT(*) FROM vw_product_catalog v WHERE $whereSql";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

// Order by
$orderSql = match ($sort) {
    'price-asc'  => 'v.price ASC, v.id DESC',
    'price-desc' => 'v.price DESC, v.id DESC',
    'newest'     => 'v.created_at DESC, v.id DESC',
    'popular'    => 'v.review_count DESC, v.avg_rating DESC, v.id DESC',
    default      => 'v.id ASC',
};

// Product listing (via vw_product_catalog)
$listSql = "SELECT v.id, v.seller_id, v.municipality_id, v.category_id, v.name, v.description,
                   v.price, v.stock, v.category, v.badge, v.bg_gradient, v.created_at,
                   v.image_url, v.municipality_name, v.shop_name, v.seller_name,
                   v.avg_rating, v.review_count
            FROM vw_product_catalog v
            WHERE $whereSql
            ORDER BY $orderSql
            LIMIT ? OFFSET ?";
$listStmt = $pdo->prepare($listSql);
$execParams = array_merge($params, [$limit, $offset]);
foreach ($execParams as $i => $val) {
    $type = is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR;
    $listStmt->bindValue($i + 1, $val, $type);
}
$listStmt->execute();
$products = array_map(fn($r) => [
    'id'                => (int)$r['id'],
    'seller_id'         => (int)$r['seller_id'],
    'municipality_id'   => (int)$r['municipality_id'],
    'municipality_name' => $r['municipality_name'],
    'category_id'       => $r['category_id'] !== null ? (int)$r['category_id'] : null,
    'name'              => $r['name'],
    'description'       => $r['description'],
    'price'             => (float)$r['price'],
    'stock'             => (int)$r['stock'],
    'category'          => $r['category'],
    'badge'             => $r['badge'],
    'image_url'         => $r['image_url'],
    'bg_gradient'       => $r['bg_gradient'] ?: 'linear-gradient(135deg,#c8a87a,#e8d5b0)',
    'shop_name'         => $r['shop_name'] ?: $r['seller_name'],
    'seller_name'       => $r['seller_name'],
    'avg_rating'        => (float)$r['avg_rating'],
    'review_count'      => (int)$r['review_count'],
    'created_at'        => $r['created_at'],
], $listStmt->fetchAll());

// Facets (active products per municipality & category for sidebar filters)
$muniFacetStmt = $pdo->query(
    'SELECT m.id, m.name, COUNT(p.id) AS product_count
     FROM municipalities m
     INNER JOIN products p ON p.municipality_id = m.id AND p.is_active = 1 AND p.deleted_at IS NULL
     GROUP BY m.id, m.name
     ORDER BY product_count DESC, m.name ASC'
);
$muniFacets = array_map(fn($r) => [
    'id'            => (int)$r['id'],
    'name'          => $r['name'],
    'product_count' => (int)$r['product_count'],
], $muniFacetStmt->fetchAll());

$catFacetStmt = $pdo->query(
    'SELECT c.id, c.name, c.slug, COUNT(p.id) AS product_count
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.id AND p.is_active = 1 AND p.deleted_at IS NULL
     GROUP BY c.id, c.name, c.slug
     ORDER BY c.name ASC'
);
$catFacets = array_map(fn($r) => [
    'id'            => (int)$r['id'],
    'name'          => $r['name'],
    'slug'          => $r['slug'],
    'product_count' => (int)$r['product_count'],
], $catFacetStmt->fetchAll());

json_out([
    'ok' => true,
    'products' => $products,
    'pagination' => [
        'page'        => $page,
        'limit'       => $limit,
        'total'       => $total,
        'total_pages' => max(1, (int)ceil($total / $limit)),
    ],
    'facets' => [
        'municipalities' => $muniFacets,
        'categories'     => $catFacets,
    ],
]);
