<?php
// ===== Admin Management API (Strictly role_id = 1 Admin) =====
// GET    /src/api/admin.php         -> KPI stats, charts, low stock, users, products, orders, categories, municipalities, riders
// POST   /src/api/admin.php         -> {action:'create_category', name} | {action:'create_municipality', name, signature_product?, products?}
// PUT    /src/api/admin.php         -> {action:'toggle_user'|'toggle_product'|'assign_rider'|'update_order_status'|'update_municipality', ...}
// DELETE /src/api/admin.php         -> {action:'delete_user'|'delete_product'|'delete_category', ...}
require_once __DIR__ . '/../config/config.php';

start_session();
$admin   = require_role(ROLE_ADMIN);
$adminId = (int)$admin['id'];
$pdo     = db();
$method  = $_SERVER['REQUEST_METHOD'];

// ---------- GET: FULL ADMIN OVERVIEW ----------
if ($method === 'GET') {
    $totalUsers    = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $totalProducts = (int)$pdo->query('SELECT COUNT(*) FROM products WHERE deleted_at IS NULL')->fetchColumn();
    $totalOrders   = (int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
    $pendingOrders = (int)$pdo->query('SELECT COUNT(*) FROM orders WHERE status = "pending"')->fetchColumn();
    $totalRevenue  = (float)$pdo->query('SELECT COALESCE(SUM(total), 0) FROM orders WHERE status <> "cancelled"')->fetchColumn();

    // Top municipalities by sales (via vw_municipality_sales)
    $topMuniRows = $pdo->query(
        'SELECT name, sales, product_count, order_count, units_sold
         FROM vw_municipality_sales
         WHERE sales > 0 OR product_count > 0
         ORDER BY sales DESC, product_count DESC, name ASC
         LIMIT 8'
    )->fetchAll();

    // Top categories by products / order volume
    $topCatRows = $pdo->query(
        'SELECT c.id, c.name, c.slug, COUNT(p.id) AS product_count
         FROM categories c
         LEFT JOIN products p ON p.category_id = c.id AND p.deleted_at IS NULL
         GROUP BY c.id, c.name, c.slug
         ORDER BY product_count DESC, c.name ASC'
    )->fetchAll();

    // Low stock products <= 5 left (via vw_low_stock_products)
    $lowStock = $pdo->query(
        'SELECT id, name, stock, municipality_name, seller_name, stock_status
         FROM vw_low_stock_products
         ORDER BY stock ASC, name ASC
         LIMIT 10'
    )->fetchAll();

    // Users list
    $users = $pdo->query(
        'SELECT u.id, u.first_name, u.last_name, u.username, u.email, u.phone,
                u.role_id, r.slug AS role, r.name AS role_name,
                u.is_active, u.is_available, u.shop_name, u.created_at,
                m.name AS municipality_name
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         LEFT JOIN municipalities m ON m.id = u.municipality_id
         ORDER BY u.id DESC
         LIMIT 200'
    )->fetchAll();

    // Products list
    $products = $pdo->query(
        'SELECT p.id, p.name, p.price, p.stock, c.name AS category, p.is_active,
                (SELECT pi.image_url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS image_url,
                m.name AS municipality_name,
                COALESCE(NULLIF(u.shop_name, ""), CONCAT(u.first_name, " ", u.last_name)) AS seller_name
         FROM products p
         INNER JOIN municipalities m ON m.id = p.municipality_id
         INNER JOIN users u ON u.id = p.seller_id
         LEFT JOIN categories c ON c.id = p.category_id
         WHERE p.deleted_at IS NULL
         ORDER BY p.id DESC
         LIMIT 200'
    )->fetchAll();

    // Orders list
    $orders = $pdo->query(
        'SELECT o.id, o.order_number, o.status, o.fulfillment, o.payment_method,
                o.delivery_address, o.contact_name, o.contact_phone, o.total, o.placed_at,
                CONCAT(b.first_name, " ", b.last_name) AS buyer_name,
                d.rider_id, d.status AS delivery_status,
                CONCAT(r.first_name, " ", r.last_name) AS rider_name,
                GROUP_CONCAT(DISTINCT COALESCE(NULLIF(s.shop_name, ""), CONCAT(s.first_name, " ", s.last_name)) SEPARATOR ", ") AS seller_names,
                GROUP_CONCAT(DISTINCT pm.name SEPARATOR ", ") AS origin_towns,
                GROUP_CONCAT(CONCAT(p.name, " × ", oi.quantity) SEPARATOR ", ") AS items_summary
         FROM orders o
         INNER JOIN users b ON b.id = o.buyer_id
         LEFT JOIN deliveries d ON d.order_id = o.id
         LEFT JOIN users r ON r.id = d.rider_id
         LEFT JOIN order_items oi ON oi.order_id = o.id
         LEFT JOIN products p ON p.id = oi.product_id
         LEFT JOIN users s ON s.id = p.seller_id
         LEFT JOIN municipalities pm ON pm.id = p.municipality_id
         GROUP BY o.id
         ORDER BY o.placed_at DESC
         LIMIT 100'
    )->fetchAll();

    // Municipalities summary
    $municipalities = $pdo->prepare(
        'SELECT m.id, m.name, m.signature_product, m.products, m.image_url,
                (SELECT COUNT(*) FROM users u WHERE u.municipality_id = m.id AND u.role_id = ?) AS seller_count,
                (SELECT COUNT(*) FROM products p WHERE p.municipality_id = m.id AND p.deleted_at IS NULL) AS product_count
         FROM municipalities m
         ORDER BY m.name ASC'
    );
    $municipalities->execute([ROLE_SELLER]);
    $muniList = $municipalities->fetchAll();

    // Riders dispatch list
    $ridersStmt = $pdo->prepare(
        'SELECT u.id, TRIM(CONCAT(u.first_name, " ", u.last_name)) AS name, u.phone,
                u.vehicle_type, u.vehicle_id, u.is_active, u.is_available,
                m.name AS area,
                (SELECT COUNT(*) FROM deliveries d WHERE d.rider_id = u.id AND d.status <> "delivered") AS active_deliveries
         FROM users u
         LEFT JOIN municipalities m ON m.id = u.municipality_id
         WHERE u.role_id = ?
         ORDER BY u.is_available DESC, active_deliveries ASC, name ASC'
    );
    $ridersStmt->execute([ROLE_RIDER]);
    $riders = $ridersStmt->fetchAll();

    // Vouchers list
    $vouchers = $pdo->query(
        'SELECT id, code, description, discount_type, discount_value, min_spend, max_discount,
                usage_limit, used_count, expires_at, is_active, created_at
         FROM vouchers
         ORDER BY id DESC'
    )->fetchAll();

    json_out([
        'ok' => true,
        'stats' => [
            'total_users'    => $totalUsers,
            'total_products' => $totalProducts,
            'total_orders'   => $totalOrders,
            'pending_orders' => $pendingOrders,
            'total_revenue'  => round($totalRevenue, 2),
        ],
        'charts' => [
            'municipalities' => $topMuniRows,
            'categories'     => $topCatRows,
        ],
        'low_stock'      => $lowStock,
        'users'          => $users,
        'products'       => $products,
        'orders'         => $orders,
        'categories'     => $topCatRows,
        'municipalities' => $muniList,
        'riders'         => $riders,
        'vouchers'       => $vouchers,
    ]);
}

// ---------- POST: CREATE CATEGORY OR MUNICIPALITY ----------
if ($method === 'POST') {
    $b      = body();
    $action = trim((string)($b['action'] ?? ''));

    if ($action === 'create_category') {
        $name = trim((string)($b['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 60) {
            json_err('Category name is required (max 60 chars).', 400);
        }
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
        $chk = $pdo->prepare('SELECT id FROM categories WHERE LOWER(name) = LOWER(?) OR slug = ? LIMIT 1');
        $chk->execute([$name, $slug]);
        if ($chk->fetch()) json_err('Category already exists.', 409);

        $ins = $pdo->prepare('INSERT INTO categories (name, slug) VALUES (?, ?)');
        $ins->execute([$name, $slug ?: 'cat-' . time()]);
        json_out(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'name' => $name], 201);
    }

    if ($action === 'create_municipality') {
        $name = trim((string)($b['name'] ?? ''));
        $sig  = trim((string)($b['signature_product'] ?? ''));
        $prod = trim((string)($b['products'] ?? ''));
        $img  = trim((string)($b['image_url'] ?? ''));
        if ($name === '' || mb_strlen($name) > 60) {
            json_err('Municipality name is required (max 60 chars).', 400);
        }
        $chk = $pdo->prepare('SELECT id FROM municipalities WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $chk->execute([$name]);
        if ($chk->fetch()) json_err('Municipality already exists.', 409);

        $ins = $pdo->prepare('INSERT INTO municipalities (name, signature_product, products, image_url) VALUES (?, ?, ?, ?)');
        $ins->execute([$name, $sig !== '' ? $sig : null, $prod !== '' ? $prod : null, $img !== '' ? $img : null]);
        json_out(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'name' => $name], 201);
    }

    if ($action === 'create_voucher') {
        $code  = strtoupper(trim((string)($b['code'] ?? '')));
        $desc  = trim((string)($b['description'] ?? ''));
        $type  = in_array($b['discount_type'] ?? '', ['percent', 'fixed'], true) ? $b['discount_type'] : 'fixed';
        $val   = (float)($b['discount_value'] ?? 0);
        $min   = max(0.0, (float)($b['min_spend'] ?? 0));
        $max   = isset($b['max_discount']) && $b['max_discount'] !== '' ? (float)$b['max_discount'] : null;
        $limit = isset($b['usage_limit']) && $b['usage_limit'] !== '' ? max(1, (int)$b['usage_limit']) : null;
        $exp   = trim((string)($b['expires_at'] ?? ''));
        if ($code === '' || !preg_match('/^[A-Z0-9_-]{3,40}$/', $code)) {
            json_err('Voucher code must be 3–40 uppercase letters/numbers.', 400);
        }
        if ($desc === '' || $val <= 0) {
            json_err('Description and positive discount value are required.', 400);
        }
        if ($type === 'percent' && $val > 100) {
            json_err('Percentage discount cannot exceed 100%.', 400);
        }
        $chk = $pdo->prepare('SELECT id FROM vouchers WHERE UPPER(code) = ? LIMIT 1');
        $chk->execute([$code]);
        if ($chk->fetch()) json_err('Voucher code already exists.', 409);

        $expSql = $exp !== '' ? date('Y-m-d 23:59:59', strtotime($exp)) : null;
        $ins = $pdo->prepare(
            'INSERT INTO vouchers (code, description, discount_type, discount_value, min_spend, max_discount, usage_limit, expires_at, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $ins->execute([$code, $desc, $type, $val, $min, $max, $limit, $expSql]);
        json_out(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'code' => $code], 201);
    }

    json_err('Unknown admin POST action', 400);
}

// ---------- PUT: UPDATE USERS / PRODUCTS / ORDERS / RIDERS / MUNICIPALITIES ----------
if ($method === 'PUT') {
    $b      = body();
    $action = trim((string)($b['action'] ?? ''));

    if ($action === 'toggle_user') {
        $uid = (int)($b['user_id'] ?? 0);
        if ($uid <= 0) json_err('user_id is required.', 400);
        if ($uid === $adminId) json_err('You cannot deactivate your own admin account.', 400);
        $active = !empty($b['is_active']) ? 1 : 0;
        $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$active, $uid]);
        json_out(['ok' => true, 'is_active' => (bool)$active]);
    }

    if ($action === 'toggle_product') {
        $pid = (int)($b['product_id'] ?? 0);
        if ($pid <= 0) json_err('product_id is required.', 400);
        $active = !empty($b['is_active']) ? 1 : 0;
        $pdo->prepare('UPDATE products SET is_active = ? WHERE id = ?')->execute([$active, $pid]);
        json_out(['ok' => true, 'is_active' => (bool)$active]);
    }

    if ($action === 'assign_rider') {
        $orderId = (int)($b['order_id'] ?? 0);
        $riderId = (int)($b['rider_id'] ?? 0);
        if ($orderId <= 0 || $riderId <= 0) json_err('order_id and rider_id are required.', 400);

        $rChk = $pdo->prepare('SELECT id, first_name, last_name FROM users WHERE id = ? AND role_id = ? AND is_active = 1 LIMIT 1');
        $rChk->execute([$riderId, ROLE_RIDER]);
        $rider = $rChk->fetch();
        if (!$rider) json_err('Selected rider is not valid or active.', 400);

        $oChk = $pdo->prepare('SELECT id, buyer_id, order_number FROM orders WHERE id = ? LIMIT 1');
        $oChk->execute([$orderId]);
        $ord = $oChk->fetch();
        if (!$ord) json_err('Order not found.', 404);

        $upsert = $pdo->prepare(
            'INSERT INTO deliveries (order_id, rider_id, status, assigned_at)
             VALUES (?, ?, "assigned", NOW())
             ON DUPLICATE KEY UPDATE rider_id = VALUES(rider_id), assigned_at = NOW()'
        );
        $upsert->execute([$orderId, $riderId]);

        $riderName = trim($rider['first_name'] . ' ' . $rider['last_name']);
        $nStmt = $pdo->prepare('INSERT INTO notifications (user_id, role_id, title, body, link) VALUES (?, ?, ?, ?, ?)');
        $nStmt->execute([$riderId, ROLE_RIDER, 'New Delivery Assigned (' . $ord['order_number'] . ')', 'Admin assigned order ' . $ord['order_number'] . ' to you.', 'pages/riders/riderDashboard.html']);
        $nStmt->execute([$ord['buyer_id'], ROLE_USER, 'Rider Assigned (' . $ord['order_number'] . ')', $riderName . ' has been assigned to deliver your order.', 'pages/users/userTransactions.html']);

        json_out(['ok' => true, 'rider_name' => $riderName]);
    }

    if ($action === 'update_order_status') {
        $orderId = (int)($b['order_id'] ?? 0);
        $status  = trim((string)($b['status'] ?? ''));
        $valid   = ['pending', 'confirmed', 'packed', 'out_for_delivery', 'delivered', 'cancelled'];
        if ($orderId <= 0 || !in_array($status, $valid, true)) {
            json_err('Valid order_id and status are required.', 400);
        }

        $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$status, $orderId]);
        if ($status === 'out_for_delivery') {
            $pdo->prepare('UPDATE deliveries SET status = "in_transit" WHERE order_id = ?')->execute([$orderId]);
        } elseif ($status === 'delivered') {
            $pdo->prepare('UPDATE deliveries SET status = "delivered", delivered_at = NOW() WHERE order_id = ?')->execute([$orderId]);
            $oRow = $pdo->prepare('SELECT buyer_id, order_number FROM orders WHERE id = ?');
            $oRow->execute([$orderId]);
            if ($ord = $oRow->fetch()) {
                $pdo->prepare('INSERT INTO notifications (user_id, role_id, title, body, link) VALUES (?, ?, ?, ?, "pages/users/userTransactions.html")')
                    ->execute([$ord['buyer_id'], ROLE_USER, 'Order Delivered (' . $ord['order_number'] . ')', 'Your order has been marked as delivered!']);
            }
        }
        json_out(['ok' => true]);
    }

    if ($action === 'update_municipality') {
        $id   = (int)($b['id'] ?? 0);
        $sig  = trim((string)($b['signature_product'] ?? ''));
        $prod = trim((string)($b['products'] ?? ''));
        $hasImg = array_key_exists('image_url', $b);
        $img  = $hasImg ? trim((string)($b['image_url'] ?? '')) : null;
        if ($id <= 0) json_err('Municipality id is required.', 400);

        if ($hasImg) {
            $pdo->prepare('UPDATE municipalities SET signature_product = ?, products = ?, image_url = ? WHERE id = ?')
                ->execute([$sig !== '' ? $sig : null, $prod !== '' ? $prod : null, $img !== '' ? $img : null, $id]);
        } else {
            $pdo->prepare('UPDATE municipalities SET signature_product = ?, products = ? WHERE id = ?')
                ->execute([$sig !== '' ? $sig : null, $prod !== '' ? $prod : null, $id]);
        }
        json_out(['ok' => true]);
    }

    if ($action === 'toggle_voucher') {
        $vid = (int)($b['voucher_id'] ?? 0);
        if ($vid <= 0) json_err('voucher_id is required.', 400);
        $active = !empty($b['is_active']) ? 1 : 0;
        $pdo->prepare('UPDATE vouchers SET is_active = ? WHERE id = ?')->execute([$active, $vid]);
        json_out(['ok' => true, 'is_active' => (bool)$active]);
    }

    json_err('Unknown admin PUT action', 400);
}

// ---------- DELETE: REMOVE USER / PRODUCT / CATEGORY ----------
if ($method === 'DELETE') {
    $b      = body();
    $action = trim((string)($b['action'] ?? $_GET['action'] ?? ''));

    if ($action === 'delete_user') {
        $uid = (int)($b['user_id'] ?? $_GET['user_id'] ?? 0);
        if ($uid <= 0) json_err('user_id is required.', 400);
        if ($uid === $adminId) json_err('You cannot delete your own admin account.', 400);
        try {
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
        } catch (PDOException $e) {
            json_err('Cannot delete user with existing orders. Deactivate the account instead.', 409);
        }
        json_out(['ok' => true]);
    }

    if ($action === 'delete_product') {
        $pid = (int)($b['product_id'] ?? $_GET['product_id'] ?? 0);
        if ($pid <= 0) json_err('product_id is required.', 400);

        $ordCheck = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE product_id = ?');
        $ordCheck->execute([$pid]);
        if ((int)$ordCheck->fetchColumn() > 0) {
            $pdo->prepare('DELETE FROM cart_items WHERE product_id = ?')->execute([$pid]);
            $pdo->prepare('DELETE FROM wishlists WHERE product_id = ?')->execute([$pid]);
            $pdo->prepare('UPDATE products SET is_active = 0, stock = 0, deleted_at = NOW() WHERE id = ?')->execute([$pid]);
            json_out(['ok' => true, 'archived' => true, 'message' => 'Product had existing orders, so it was soft-deleted (order history preserved).']);
        }

        $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$pid]);
        json_out(['ok' => true, 'archived' => false]);
    }

    if ($action === 'delete_voucher') {
        $vid = (int)($b['voucher_id'] ?? $_GET['voucher_id'] ?? 0);
        if ($vid <= 0) json_err('voucher_id is required.', 400);
        $pdo->prepare('DELETE FROM vouchers WHERE id = ?')->execute([$vid]);
        json_out(['ok' => true]);
    }

    if ($action === 'delete_category') {
        $cid = (int)($b['category_id'] ?? $_GET['category_id'] ?? 0);
        if ($cid <= 0) json_err('category_id is required.', 400);
        $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$cid]);
        json_out(['ok' => true]);
    }

    json_err('Unknown admin DELETE action', 400);
}

json_err('Method not allowed', 405);
