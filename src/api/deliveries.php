<?php
// ===== Rider Deliveries & Queue API =====
// GET  /src/api/deliveries.php          -> rider availability, stats, claimable queue, active deliveries, history
// POST /src/api/deliveries.php          -> {action:'availability', is_available:bool} | {action:'claim', order_id}
// PUT  /src/api/deliveries.php          -> {order_id, status:'picked_up'|'in_transit'|'delivered'|'attempted', proof_photo?, proof_pin?, notes?}
require_once __DIR__ . '/../config/config.php';

start_session();
$user    = require_role(ROLE_RIDER);
$riderId = (int)$user['id'];
$pdo     = db();
$method  = $_SERVER['REQUEST_METHOD'];

function hydrate_delivery_rows(PDO $pdo, array $rows): array {
    if (!$rows) return [];
    $itemStmt = $pdo->prepare(
        'SELECT oi.quantity, p.name, u.shop_name, TRIM(CONCAT(u.first_name, \' \', u.last_name)) AS seller_name,
                m.name AS pickup_municipality
         FROM order_items oi
         INNER JOIN products p ON p.id = oi.product_id
         INNER JOIN users u ON u.id = p.seller_id
         LEFT JOIN municipalities m ON m.id = p.municipality_id
         WHERE oi.order_id = ?'
    );

    $out = [];
    foreach ($rows as $r) {
        $itemStmt->execute([$r['order_id']]);
        $items = $itemStmt->fetchAll();

        $itemLabels = array_map(fn($it) => $it['name'] . ' × ' . (int)$it['quantity'], $items);
        $first = $items[0] ?? null;
        $pickupShop = $first ? (($first['shop_name'] ?: $first['seller_name']) . ($first['pickup_municipality'] ? ', ' . $first['pickup_municipality'] : '')) : 'Laguna Maker';
        $area = $first['pickup_municipality'] ?? 'Laguna';

        $out[] = [
            'delivery_id'     => (int)$r['delivery_id'],
            'order_id'        => (int)$r['order_id'],
            'order_number'    => $r['order_number'],
            'order_status'    => $r['order_status'],
            'delivery_status' => $r['delivery_status'],
            'rider_id'        => $r['rider_id'] !== null ? (int)$r['rider_id'] : null,
            'buyer_name'      => $r['contact_name'] ?: $r['buyer_name'],
            'buyer_phone'     => $r['contact_phone'] ?: $r['buyer_phone'],
            'delivery_address'=> $r['delivery_address'],
            'delivery_notes'  => $r['delivery_notes'],
            'pickup_from'     => $pickupShop,
            'area'            => $area,
            'items_summary'   => $itemLabels ? implode(', ', $itemLabels) : 'Order items',
            'payment_method'  => $r['payment_method'] ?? 'cod',
            'total'           => (float)$r['total'],
            'delivery_fee'    => (float)$r['delivery_fee'],
            'assigned_at'     => $r['assigned_at'],
            'delivered_at'    => $r['delivered_at'],
            'proof_photo'     => $r['proof_photo'] ?? null,
            'notes'           => $r['notes'] ?? null,
        ];
    }
    return $out;
}

function fetch_rider_delivery_rows(PDO $pdo, string $whereView, string $whereBase, string $orderView, string $orderBase, array $params = [], ?int $limit = null): array {
    $limitSql = $limit !== null ? (' LIMIT ' . (int)$limit) : '';
    try {
        $stmt = $pdo->prepare("SELECT * FROM vw_rider_delivery_summary WHERE {$whereView} ORDER BY {$orderView}{$limitSql}");
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('[LagunaFinds deliveries.php view fallback] ' . $e->getMessage());
        $fallbackSql =
            "SELECT d.id AS delivery_id,
                    d.order_id,
                    o.order_number,
                    o.status AS order_status,
                    d.status AS delivery_status,
                    d.rider_id,
                    o.fulfillment,
                    o.payment_method,
                    o.total,
                    o.delivery_fee,
                    o.contact_name,
                    o.contact_phone,
                    o.delivery_address,
                    o.delivery_notes,
                    o.placed_at,
                    d.assigned_at,
                    d.delivered_at,
                    d.proof_photo,
                    d.notes,
                    TRIM(CONCAT(b.first_name, ' ', b.last_name)) AS buyer_name,
                    b.phone AS buyer_phone
             FROM deliveries d
             INNER JOIN orders o ON o.id = d.order_id
             INNER JOIN users b ON b.id = o.buyer_id
             WHERE {$whereBase}
             ORDER BY {$orderBase}{$limitSql}";
        $fbStmt = $pdo->prepare($fallbackSql);
        $fbStmt->execute($params);
        return $fbStmt->fetchAll();
    }
}

// ---------- GET: RIDER DASHBOARD DATA ----------
if ($method === 'GET') {
    $avStmt = $pdo->prepare('SELECT is_available FROM users WHERE id = ?');
    $avStmt->execute([$riderId]);
    $isAvailable = (bool)$avStmt->fetchColumn();

    // Assigned active deliveries for this rider (via vw_rider_delivery_summary with safe direct-JOIN fallback)
    $active = hydrate_delivery_rows($pdo, fetch_rider_delivery_rows(
        $pdo,
        "rider_id = ? AND delivery_status <> 'delivered' AND order_status <> 'cancelled'",
        "d.rider_id = ? AND d.status <> 'delivered' AND o.status <> 'cancelled'",
        'assigned_at DESC',
        'd.assigned_at DESC',
        [$riderId]
    ));

    // Unassigned rider-fulfillment deliveries open to claim (ONLY after seller clicked Accept & Pack -> status = 'packed')
    $availableQueue = hydrate_delivery_rows($pdo, fetch_rider_delivery_rows(
        $pdo,
        "rider_id IS NULL AND fulfillment = 'rider' AND order_status = 'packed'",
        "d.rider_id IS NULL AND o.fulfillment = 'rider' AND o.status = 'packed'",
        'placed_at ASC',
        'o.placed_at ASC',
        [],
        25
    ));

    // Completed deliveries history (via vw_rider_delivery_summary with safe direct-JOIN fallback)
    $history = hydrate_delivery_rows($pdo, fetch_rider_delivery_rows(
        $pdo,
        "rider_id = ? AND delivery_status = 'delivered'",
        "d.rider_id = ? AND d.status = 'delivered'",
        'delivered_at DESC',
        'd.delivered_at DESC',
        [$riderId],
        25
    ));

    // Stats (100% ANSI single-quoted literals for Aiven MySQL 8)
    $statsStmt = $pdo->prepare(
        "SELECT
           SUM(CASE WHEN d.status <> 'delivered' AND DATE(d.assigned_at) = CURDATE() THEN 1 ELSE 0 END) AS assigned_today,
           SUM(CASE WHEN d.status = 'delivered' AND DATE(d.delivered_at) = CURDATE() THEN 1 ELSE 0 END) AS completed_today,
           SUM(CASE WHEN d.status = 'delivered' AND YEAR(d.delivered_at) = YEAR(CURDATE()) AND MONTH(d.delivered_at) = MONTH(CURDATE()) THEN 1 ELSE 0 END) AS completed_month,
           COALESCE(SUM(CASE WHEN d.status = 'delivered' THEN o.delivery_fee ELSE 0 END), 0) AS earnings
         FROM deliveries d
         INNER JOIN orders o ON o.id = d.order_id
         WHERE d.rider_id = ?"
    );
    $statsStmt->execute([$riderId]);
    $st = $statsStmt->fetch() ?: [];

    json_out([
        'ok'              => true,
        'is_available'    => $isAvailable,
        'stats'           => [
            'assigned_today'  => (int)($st['assigned_today'] ?? 0) + count($active),
            'active_count'    => count($active),
            'completed_today' => (int)($st['completed_today'] ?? 0),
            'completed_month' => (int)($st['completed_month'] ?? 0),
            'earnings'        => (float)($st['earnings'] ?? 0),
        ],
        'active'          => $active,
        'available_queue' => $availableQueue,
        'history'         => $history,
    ]);
}

// ---------- POST: AVAILABILITY TOGGLE OR CLAIM DELIVERY ----------
if ($method === 'POST') {
    $b      = body();
    $action = trim((string)($b['action'] ?? ''));

    if ($action === 'availability') {
        $avail = !empty($b['is_available']) ? 1 : 0;
        $stmt = $pdo->prepare('UPDATE users SET is_available = ? WHERE id = ?');
        $stmt->execute([$avail, $riderId]);
        json_out(['ok' => true, 'is_available' => (bool)$avail]);
    }

    if ($action === 'claim') {
        $orderId = (int)($b['order_id'] ?? 0);
        if ($orderId <= 0) json_err('order_id is required.', 400);

        // Atomic rider claim via Stored Procedure sp_claim_delivery
        // (validates rider availability, prevents double-claim race conditions, notifies buyer)
        $sp = $pdo->prepare('CALL sp_claim_delivery(?, ?)');
        $sp->execute([$orderId, $riderId]);
        $res = $sp->fetch(PDO::FETCH_ASSOC);
        $sp->closeCursor();

        // Also notify seller(s) that a rider claimed the order for pickup
        $ordNum = $res['order_number'] ?? ('#' . $orderId);
        $riderName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: 'A rider';
        $pdo->prepare(
            "INSERT INTO notifications (user_id, role_id, title, body, link)
             SELECT DISTINCT p.seller_id, ?, ?, ?, 'pages/sellers/sellerOrders.html?tab=to_pickup'
             FROM order_items oi
             INNER JOIN products p ON p.id = oi.product_id
             WHERE oi.order_id = ?"
        )->execute([ROLE_SELLER, 'Rider Claimed Order (' . $ordNum . ')', $riderName . ' accepted the delivery and is heading to pick up the package.', $orderId]);

        json_out(['ok' => true, 'order_id' => $orderId, 'order_number' => $res['order_number'] ?? null]);
    }

    json_err('Unknown action', 400);
}

// ---------- PUT: UPDATE DELIVERY STATUS ----------
if ($method === 'PUT') {
    $b          = body();
    $orderId    = (int)($b['order_id'] ?? 0);
    $status     = strtolower(trim((string)($b['status'] ?? '')));
    $proofPhoto = trim((string)($b['proof_photo'] ?? ''));
    $proofPin   = trim((string)($b['proof_pin'] ?? ''));
    $notes      = trim((string)($b['notes'] ?? ''));

    if ($orderId <= 0) json_err('order_id is required.', 400);

    // Verify ownership (unless Admin)
    $chk = $pdo->prepare('SELECT d.id, d.rider_id, d.status, o.buyer_id, o.order_number FROM deliveries d INNER JOIN orders o ON o.id = d.order_id WHERE d.order_id = ? LIMIT 1');
    $chk->execute([$orderId]);
    $del = $chk->fetch();
    if (!$del) json_err('Delivery not found.', 404);
    if ($user['role_id'] !== ROLE_ADMIN && (int)$del['rider_id'] !== $riderId) {
        json_err('This delivery is not assigned to you.', 403);
    }

    if ($status === 'picked_up' || $status === 'in_transit') {
        $pdo->prepare("UPDATE deliveries SET status = 'in_transit' WHERE order_id = ?")->execute([$orderId]);
        $pdo->prepare("UPDATE orders SET status = 'out_for_delivery' WHERE id = ?")->execute([$orderId]);

        $riderName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: 'Your rider';
        $pdo->prepare("INSERT INTO notifications (user_id, role_id, title, body, link) VALUES (?, ?, ?, ?, 'pages/users/userTransactions.html?tab=to_receive')")
            ->execute([$del['buyer_id'], ROLE_USER, 'Out for Delivery (' . $del['order_number'] . ')', $riderName . ' has picked up your order and is on the way!']);

        $pdo->prepare(
            "INSERT INTO notifications (user_id, role_id, title, body, link)
             SELECT DISTINCT p.seller_id, ?, ?, ?, 'pages/sellers/sellerOrders.html?tab=to_pickup'
             FROM order_items oi
             INNER JOIN products p ON p.id = oi.product_id
             WHERE oi.order_id = ?"
        )->execute([ROLE_SELLER, 'Order Picked Up (' . $del['order_number'] . ')', $riderName . ' picked up order ' . $del['order_number'] . ' and is now delivering to the buyer.', $orderId]);

        json_out(['ok' => true, 'delivery_status' => 'in_transit', 'order_status' => 'out_for_delivery']);
    }

    if ($status === 'delivered') {
        $pdo->prepare(
            "UPDATE deliveries
             SET status = 'delivered', delivered_at = NOW(),
                 proof_photo = COALESCE(NULLIF(?, ''), proof_photo),
                 proof_pin   = COALESCE(NULLIF(?, ''), proof_pin),
                 notes       = COALESCE(NULLIF(?, ''), notes)
             WHERE order_id = ?"
        )->execute([$proofPhoto, $proofPin, $notes, $orderId]);
        $pdo->prepare("UPDATE orders SET status = 'delivered' WHERE id = ?")->execute([$orderId]);

        $pdo->prepare("INSERT INTO notifications (user_id, role_id, title, body, link) VALUES (?, ?, ?, ?, 'pages/users/userTransactions.html')")
            ->execute([$del['buyer_id'], ROLE_USER, 'Order Delivered (' . $del['order_number'] . ')', 'Your order has been delivered! You can now leave a verified review.']);

        $pdo->prepare(
            "INSERT INTO notifications (user_id, role_id, title, body, link)
             SELECT DISTINCT p.seller_id, ?, ?, ?, 'pages/sellers/sellerOrders.html?tab=delivered'
             FROM order_items oi
             INNER JOIN products p ON p.id = oi.product_id
             WHERE oi.order_id = ?"
        )->execute([ROLE_SELLER, 'Order Delivered (' . $del['order_number'] . ')', 'The rider delivered order ' . $del['order_number'] . ' to the buyer.', $orderId]);

        json_out(['ok' => true, 'delivery_status' => 'delivered', 'order_status' => 'delivered']);
    }

    if ($status === 'attempted') {
        $noteText = $notes !== '' ? $notes : 'Delivery attempted — buyer unreachable.';
        $pdo->prepare('UPDATE deliveries SET notes = ? WHERE order_id = ?')->execute([$noteText, $orderId]);
        $pdo->prepare("INSERT INTO notifications (user_id, role_id, title, body, link) VALUES (?, ?, ?, ?, 'pages/users/userTransactions.html')")
            ->execute([$del['buyer_id'], ROLE_USER, 'Delivery Attempted (' . $del['order_number'] . ')', $noteText]);
        $pdo->prepare(
            "INSERT INTO notifications (user_id, role_id, title, body, link)
             SELECT DISTINCT p.seller_id, ?, ?, ?, 'pages/sellers/sellerOrders.html?tab=to_pickup'
             FROM order_items oi
             INNER JOIN products p ON p.id = oi.product_id
             WHERE oi.order_id = ?"
        )->execute([ROLE_SELLER, 'Delivery Attempted (' . $del['order_number'] . ')', $noteText, $orderId]);
        json_out(['ok' => true, 'notes' => $noteText]);
    }

    json_err('Invalid status. Use picked_up, in_transit, delivered, or attempted.', 400);
}

json_err('Method not allowed', 405);
