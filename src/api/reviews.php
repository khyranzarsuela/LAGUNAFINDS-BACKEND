<?php
// ===== Product Reviews API =====
// GET  /src/api/reviews.php?product_id=1 -> public reviews + rating summary + current user eligibility
// POST /src/api/reviews.php              -> logged-in buyer posts a review ({product_id, rating, comment, photo_url?})
require_once __DIR__ . '/../config/config.php';

start_session();
$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];

function fetch_product_reviews(PDO $pdo, int $productId): array {
    $stmt = $pdo->prepare(
        'SELECT r.id, r.user_id, r.rating, r.comment, r.photo_url, r.is_verified, r.created_at,
                u.first_name, u.last_name
         FROM reviews r
         INNER JOIN users u ON u.id = r.user_id
         WHERE r.product_id = ?
         ORDER BY r.created_at DESC
         LIMIT 50'
    );
    $stmt->execute([$productId]);
    $rows = $stmt->fetchAll();

    $dist = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
    $sum = 0;
    $items = [];
    foreach ($rows as $r) {
        $rating = max(1, min(5, (int)$r['rating']));
        $dist[$rating]++;
        $sum += $rating;
        $lastInitial = $r['last_name'] ? strtoupper(mb_substr($r['last_name'], 0, 1)) . '.' : '';
        $items[] = [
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

    $count = count($items);
    return [
        'reviews' => $items,
        'rating_summary' => [
            'avg'          => $count > 0 ? round($sum / $count, 1) : 0.0,
            'count'        => $count,
            'distribution' => $dist,
        ],
    ];
}

function find_delivered_order_id(PDO $pdo, int $userId, int $productId): ?int {
    $stmt = $pdo->prepare(
        'SELECT o.id
         FROM orders o
         INNER JOIN order_items oi ON oi.order_id = o.id
         WHERE o.buyer_id = ? AND oi.product_id = ? AND o.status = \'delivered\'
         ORDER BY o.placed_at DESC
         LIMIT 1'
    );
    $stmt->execute([$userId, $productId]);
    $row = $stmt->fetch();
    return $row ? (int)$row['id'] : null;
}

// ---------- GET REVIEWS ----------
if ($method === 'GET') {
    $productId = (int)($_GET['product_id'] ?? 0);
    if ($productId <= 0) {
        json_err('product_id is required', 400);
    }

    $data = fetch_product_reviews($pdo, $productId);
    $user = current_user();

    $hasReviewed = false;
    $hasDeliveredOrder = false;
    if ($user) {
        $chk = $pdo->prepare('SELECT id FROM reviews WHERE product_id = ? AND user_id = ? LIMIT 1');
        $chk->execute([$productId, $user['id']]);
        $hasReviewed = (bool)$chk->fetch();
        $hasDeliveredOrder = find_delivered_order_id($pdo, (int)$user['id'], $productId) !== null;
    }

    json_out([
        'ok'             => true,
        'reviews'        => $data['reviews'],
        'rating_summary' => $data['rating_summary'],
        'viewer'         => [
            'logged_in'           => (bool)$user,
            'has_reviewed'        => $hasReviewed,
            'has_delivered_order' => $hasDeliveredOrder,
            'can_review'          => (bool)$user && (($user['role'] ?? '') === 'buyer') && !$hasReviewed,
        ],
    ]);
}

// ---------- POST REVIEW (BUYER MODE ONLY) ----------
if ($method === 'POST') {
    $user = require_role(ROLE_USER);
    $b    = body();

    $productId = (int)($b['product_id'] ?? 0);
    $rating    = (int)($b['rating'] ?? 0);
    $comment   = trim((string)($b['comment'] ?? ''));
    $photoUrl  = isset($b['photo_url']) ? trim((string)$b['photo_url']) : null;
    if ($photoUrl === '') $photoUrl = null;

    if ($productId <= 0) {
        json_err('Valid product_id is required.', 400);
    }
    if ($rating < 1 || $rating > 5) {
        json_err('Rating must be between 1 and 5.', 400);
    }
    if (mb_strlen($comment) < 5 || mb_strlen($comment) > 1000) {
        json_err('Review comment must be between 5 and 1000 characters.', 400);
    }

    // Verify product exists & is active
    $pChk = $pdo->prepare('SELECT id FROM products WHERE id = ? AND is_active = 1 LIMIT 1');
    $pChk->execute([$productId]);
    if (!$pChk->fetch()) {
        json_err('Product not found.', 404);
    }

    // Prevent duplicate reviews by the same user on the same product
    $dupChk = $pdo->prepare('SELECT id FROM reviews WHERE product_id = ? AND user_id = ? LIMIT 1');
    $dupChk->execute([$productId, $user['id']]);
    if ($dupChk->fetch()) {
        json_err('You have already reviewed this product.', 409);
    }

    // Automatically mark as verified buyer if they have a delivered order for this product
    $orderId    = find_delivered_order_id($pdo, (int)$user['id'], $productId);
    $isVerified = $orderId !== null ? 1 : 0;

    $ins = $pdo->prepare(
        'INSERT INTO reviews (product_id, user_id, order_id, rating, comment, photo_url, is_verified)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([$productId, $user['id'], $orderId, $rating, $comment, $photoUrl, $isVerified]);
    $reviewId = (int)$pdo->lastInsertId();

    $refreshed = fetch_product_reviews($pdo, $productId);
    json_out([
        'ok'             => true,
        'review_id'      => $reviewId,
        'is_verified'    => (bool)$isVerified,
        'reviews'        => $refreshed['reviews'],
        'rating_summary' => $refreshed['rating_summary'],
    ], 201);
}

json_err('Method not allowed', 405);
