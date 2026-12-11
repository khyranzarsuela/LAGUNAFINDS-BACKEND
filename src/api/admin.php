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

// ---------- GET: FULL ADMIN OVERVIEW -----------
if ($method === 'GET') {
    $totalUsers    = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $totalProducts = (int)$pdo->query('SELECT COUNT(*) FROM products WHERE deleted_at IS NULL')->fetchColumn();
    $totalOrders   = (int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
    $pendingOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'pending'")->fetchColumn();
    $totalRevenue  = (float)$pdo->query("SELECT COALESCE(SUM(total), 0) FROM orders WHERE status <> 'cancelled'")->fetchColumn();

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

    // Check if migration 010 approval_status & migration 011 seller_status columns exist
    $hasApproval = false;
    try {
        $hasApproval = (bool)$pdo->query("SHOW COLUMNS FROM users LIKE 'approval_status'")->fetch();
    } catch (Throwable $e) {
        $hasApproval = false;
    }
    $hasSellerStatus = has_seller_status_col($pdo);
    $approvalCol     = $hasApproval ? 'u.approval_status,' : "'approved' AS approval_status,";
    $sellerStatusCol = $hasSellerStatus ? 'u.seller_status,' : "'none' AS seller_status,";

    // Users list
    $users = $pdo->query(
        "SELECT u.id, u.first_name, u.last_name, u.username, u.email, u.phone,
                u.role_id, r.slug AS role, r.name AS role_name,
                u.is_active, {$approvalCol} {$sellerStatusCol} u.is_available,
                u.shop_name, u.pickup_address, u.maker_story, u.created_at,
                m.name AS municipality_name
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         LEFT JOIN municipalities m ON m.id = u.municipality_id
         ORDER BY u.id DESC
         LIMIT 200"
    )->fetchAll();

    // Attach multi-role eligibility array to each user row
    foreach ($users as &$uRow) {
        $uSellerSt = (string)($uRow['seller_status'] ?? 'none');
        if ((int)$uRow['role_id'] === ROLE_SELLER && (int)$uRow['is_active'] === 1 && $uSellerSt === 'none') {
            $uSellerSt = 'verified';
            $uRow['seller_status'] = 'verified';
        }
        $uRow['roles'] = user_eligible_roles($pdo, (int)$uRow['id'], (int)$uRow['role_id'], (int)$uRow['is_active'], $uSellerSt);
    }
    unset($uRow);

    // Pending Seller, Rider, & Buyer Shop Verification applications for moderation
    $pendingApprovals = [];
    foreach ($users as $u) {
        $rid = (int)$u['role_id'];
        if (($rid === ROLE_SELLER || $rid === ROLE_RIDER) && ($hasApproval ? ($u['approval_status'] ?? 'approved') === 'pending' : (int)$u['is_active'] === 0)) {
            $u['application_type'] = $rid === ROLE_SELLER ? 'seller' : 'rider';
            $pendingApprovals[] = $u;
        } elseif ($rid === ROLE_USER && ($u['seller_status'] ?? 'none') === 'pending') {
            $u['application_type'] = 'shop';
            $pendingApprovals[] = $u;
        }
    }

    // Municipalities summary (including classification, town_tag, founded_year, tagline, local_history)
    $hasMuniDetails = false;
    try {
        $hasMuniDetails = (bool)$pdo->query("SHOW COLUMNS FROM municipalities LIKE 'founded_year'")->fetch();
    } catch (Throwable $e) {
        $hasMuniDetails = false;
    }
    $muniDetailSql = $hasMuniDetails ? 'm.founded_year, m.tagline, ' : '';
    $verifiedSellerSql = verified_seller_where_sql($pdo, 'u');
    $municipalities = $pdo->query(
        "SELECT m.id, m.name, m.classification, m.town_tag, {$muniDetailSql}m.signature_product, m.products, m.local_history, m.image_url,
                (SELECT COUNT(*) FROM users u WHERE u.municipality_id = m.id AND u.is_active = 1 AND {$verifiedSellerSql}) AS seller_count,
                (SELECT COUNT(*) FROM products p WHERE p.municipality_id = m.id AND p.deleted_at IS NULL) AS product_count
         FROM municipalities m
         ORDER BY m.name ASC"
    );
    $muniList = $municipalities->fetchAll();

    // Laguna History Events & Featured Heritage Landmarks (safe fallback if migration 008 not yet imported)
    $historyEvents = [];
    $heritageLandmarks = [];
    try {
        $historyEvents = $pdo->query(
            'SELECT e.id, e.era, e.year_label, e.title, e.description, e.municipality_id,
                    m.name AS municipality_name, e.sort_order, e.is_active, e.created_at
             FROM laguna_history_events e
             LEFT JOIN municipalities m ON m.id = e.municipality_id
             ORDER BY e.sort_order ASC, e.id ASC'
        )->fetchAll();
        $heritageLandmarks = $pdo->query(
            'SELECT l.id, l.municipality_id, m.name AS municipality_name, l.name, l.subtitle,
                    l.description, l.image_url, l.is_featured, l.sort_order, l.created_at
             FROM heritage_landmarks l
             INNER JOIN municipalities m ON m.id = l.municipality_id
             ORDER BY l.sort_order ASC, l.id ASC'
        )->fetchAll();
    } catch (PDOException $e) {
        // Migration 008 pending
    }

    // Riders directory (read-only moderation list — riders self-claim deliveries first-come, first-served)
    $ridersStmt = $pdo->prepare(
        "SELECT u.id, TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS name, u.email, u.phone,
                u.vehicle_type, u.vehicle_id, u.is_active, {$approvalCol} u.is_available,
                m.name AS area,
                (SELECT COUNT(*) FROM deliveries d WHERE d.rider_id = u.id AND d.status <> 'delivered') AS active_deliveries
         FROM users u
         LEFT JOIN municipalities m ON m.id = u.municipality_id
         WHERE u.role_id = ?
         ORDER BY u.is_active DESC, u.is_available DESC, active_deliveries ASC, name ASC"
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
            'total_users'       => $totalUsers,
            'total_sellers'     => count(array_filter($users, fn($u) => (int)$u['is_active'] === 1 && in_array('seller', $u['roles'] ?? [], true))),
            'total_riders'      => count(array_filter($users, fn($u) => (int)$u['is_active'] === 1 && in_array('rider', $u['roles'] ?? [], true))),
            'pending_approvals' => count($pendingApprovals),
            'total_products'    => $totalProducts,
            'total_orders'      => $totalOrders,
            'pending_orders'    => $pendingOrders,
            'total_revenue'     => round($totalRevenue, 2),
        ],
        'charts' => [
            'municipalities' => $topMuniRows,
            'categories'     => $topCatRows,
        ],
        'low_stock'          => $lowStock,
        'users'              => $users,
        'pending_approvals'  => $pendingApprovals,
        'categories'         => $topCatRows,
        'municipalities'     => $muniList,
        'riders'             => $riders,
        'vouchers'           => $vouchers,
        'history_events'     => $historyEvents,
        'heritage_landmarks' => $heritageLandmarks,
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
        $name    = trim((string)($b['name'] ?? ''));
        $class   = in_array($b['classification'] ?? '', ['city', 'municipality'], true) ? $b['classification'] : 'municipality';
        $tag     = in_array($b['town_tag'] ?? '', ['heritage', 'crafts', 'delicacies', 'general'], true) ? $b['town_tag'] : 'general';
        $founded = trim((string)($b['founded_year'] ?? ''));
        $tagline = trim((string)($b['tagline'] ?? ''));
        $sig     = trim((string)($b['signature_product'] ?? ''));
        $prod    = trim((string)($b['products'] ?? ''));
        $hist    = trim((string)($b['local_history'] ?? ''));
        $img     = trim((string)($b['image_url'] ?? ''));
        if ($name === '' || mb_strlen($name) > 60) {
            json_err('Municipality name is required (max 60 chars).', 400);
        }
        $chk = $pdo->prepare('SELECT id FROM municipalities WHERE LOWER(name) = LOWER(?) LIMIT 1');
        $chk->execute([$name]);
        if ($chk->fetch()) json_err('Municipality already exists.', 409);

        $hasMuniDetails = (bool)$pdo->query("SHOW COLUMNS FROM municipalities LIKE 'founded_year'")->fetch();
        if ($hasMuniDetails) {
            $ins = $pdo->prepare(
                'INSERT INTO municipalities (name, classification, town_tag, founded_year, tagline, signature_product, products, local_history, image_url)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $name, $class, $tag,
                $founded !== '' ? mb_substr($founded, 0, 20) : null,
                $tagline !== '' ? mb_substr($tagline, 0, 180) : null,
                $sig !== '' ? $sig : null,
                $prod !== '' ? $prod : null,
                $hist !== '' ? $hist : null,
                $img !== '' ? $img : null,
            ]);
        } else {
            $ins = $pdo->prepare(
                'INSERT INTO municipalities (name, classification, town_tag, signature_product, products, local_history, image_url)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $name, $class, $tag,
                $sig !== '' ? $sig : null,
                $prod !== '' ? $prod : null,
                $hist !== '' ? $hist : null,
                $img !== '' ? $img : null,
            ]);
        }
        json_out(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'name' => $name], 201);
    }

    if ($action === 'create_history_event') {
        $era    = in_array($b['era'] ?? '', ['spanish', 'rizal', 'revolution', 'crafts'], true) ? $b['era'] : 'spanish';
        $year   = trim((string)($b['year_label'] ?? ''));
        $title  = trim((string)($b['title'] ?? ''));
        $desc   = trim((string)($b['description'] ?? ''));
        $muniId = !empty($b['municipality_id']) ? (int)$b['municipality_id'] : null;
        $sort   = max(0, (int)($b['sort_order'] ?? 0));
        if ($year === '' || $title === '' || $desc === '') {
            json_err('Year label, title, and description are required.', 400);
        }
        $ins = $pdo->prepare(
            'INSERT INTO laguna_history_events (era, year_label, title, description, municipality_id, sort_order, is_active, created_by)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?)'
        );
        $ins->execute([$era, $year, $title, $desc, $muniId, $sort, $adminId]);
        json_out(['ok' => true, 'id' => (int)$pdo->lastInsertId()], 201);
    }

    if ($action === 'create_landmark') {
        $muniId = (int)($b['municipality_id'] ?? 0);
        $name   = trim((string)($b['name'] ?? ''));
        $sub    = trim((string)($b['subtitle'] ?? ''));
        $desc   = trim((string)($b['description'] ?? ''));
        $img    = trim((string)($b['image_url'] ?? ''));
        $sort   = max(0, (int)($b['sort_order'] ?? 0));
        if ($muniId <= 0 || $name === '') {
            json_err('Municipality and landmark name are required.', 400);
        }
        $ins = $pdo->prepare(
            'INSERT INTO heritage_landmarks (municipality_id, name, subtitle, description, image_url, is_featured, sort_order, created_by)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?)'
        );
        $ins->execute([
            $muniId, $name,
            $sub !== '' ? $sub : null,
            $desc !== '' ? $desc : null,
            $img !== '' ? $img : null,
            $sort, $adminId,
        ]);
        json_out(['ok' => true, 'id' => (int)$pdo->lastInsertId()], 201);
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

    if ($action === 'approve_user' || $action === 'reject_user') {
        $uid = (int)($b['user_id'] ?? 0);
        if ($uid <= 0) json_err('user_id is required.', 400);
        if ($uid === $adminId) json_err('You cannot moderate your own admin account.', 400);

        $hasApproval = false;
        try {
            $hasApproval = (bool)$pdo->query("SHOW COLUMNS FROM users LIKE 'approval_status'")->fetch();
        } catch (Throwable $e) {
            $hasApproval = false;
        }
        $hasSellerStatus = has_seller_status_col($pdo);
        $selCols = 'id, first_name, last_name, role_id, shop_name' . ($hasSellerStatus ? ', seller_status' : '');
        $chk = $pdo->prepare("SELECT {$selCols} FROM users WHERE id = ? LIMIT 1");
        $chk->execute([$uid]);
        $target = $chk->fetch();
        if (!$target) json_err('Account not found.', 404);

        $roleId            = (int)$target['role_id'];
        $isApprove         = ($action === 'approve_user');
        $isShopUpgrade     = ($roleId === ROLE_USER && ($target['seller_status'] ?? 'none') === 'pending');

        if ($isShopUpgrade) {
            // Existing Buyer applying to open a Verified Seller Shop:
            // Approving grants seller_status='verified' + appends ROLE_SELLER into user_roles (unlocks Switch to Seller Account).
            // Rejecting sets seller_status='rejected' while keeping their Buyer account active.
            $newSellerStatus = $isApprove ? 'verified' : 'rejected';
            $pdo->prepare('UPDATE users SET seller_status = ?, is_active = 1 WHERE id = ?')
                ->execute([$newSellerStatus, $uid]);

            if ($isApprove && has_user_roles_table($pdo)) {
                $urIns = $pdo->prepare('INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (?, ?)');
                $urIns->execute([$uid, ROLE_USER]);
                $urIns->execute([$uid, ROLE_SELLER]);
            }

            $shopLabel = trim((string)($target['shop_name'] ?? '')) ?: 'Your shop';
            $title = $isApprove ? 'Shop Verified! Switch to Seller Account' : 'Shop Application Declined';
            $bodyText = $isApprove
                ? 'Congratulations! "' . $shopLabel . '" has been verified by Admin. Open your profile menu and click "Switch to Seller Account" anytime.'
                : 'Your shop registration for "' . $shopLabel . '" was not approved at this time. You may update your details and re-apply.';
            $pdo->prepare('INSERT INTO notifications (user_id, role_id, title, body, link) VALUES (?, ?, ?, ?, ?)')
                ->execute([$uid, ROLE_USER, $title, $bodyText, 'pages/users/userDashboard.html']);

            json_out([
                'ok'              => true,
                'user_id'         => $uid,
                'application_type'=> 'shop',
                'seller_status'   => $newSellerStatus,
                'approval_status' => 'approved',
                'is_active'       => true,
            ]);
        }

        $newActive = $isApprove ? 1 : 0;
        $newStatus = $isApprove ? 'approved' : 'rejected';

        if ($hasApproval && $hasSellerStatus && $roleId === ROLE_SELLER) {
            $newSellerSt = $isApprove ? 'verified' : 'rejected';
            $pdo->prepare('UPDATE users SET is_active = ?, approval_status = ?, seller_status = ? WHERE id = ?')
                ->execute([$newActive, $newStatus, $newSellerSt, $uid]);
        } elseif ($hasApproval) {
            $pdo->prepare('UPDATE users SET is_active = ?, approval_status = ? WHERE id = ?')
                ->execute([$newActive, $newStatus, $uid]);
        } else {
            $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ?')->execute([$newActive, $uid]);
        }

        // Grant dual roles in user_roles upon approval (Seller -> [buyer, seller], Rider -> [buyer, rider])
        if ($isApprove && has_user_roles_table($pdo) && ($roleId === ROLE_SELLER || $roleId === ROLE_RIDER)) {
            $urIns = $pdo->prepare('INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (?, ?)');
            $urIns->execute([$uid, ROLE_USER]);
            $urIns->execute([$uid, $roleId]);
        }

        $link = $roleId === ROLE_SELLER ? 'pages/sellers/sellerDashboard.html' : ($roleId === ROLE_RIDER ? 'pages/riders/riderDashboard.html' : 'index.html');
        $title = $isApprove ? 'Account Approved!' : 'Account Application Declined';
        $bodyText = $isApprove
            ? 'Welcome to LagunaFinds! Your account has been approved by Admin and is now active.'
            : 'Your Seller/Rider application was not approved at this time. Please contact support for assistance.';
        $pdo->prepare('INSERT INTO notifications (user_id, role_id, title, body, link) VALUES (?, ?, ?, ?, ?)')
            ->execute([$uid, $roleId, $title, $bodyText, $link]);

        json_out(['ok' => true, 'user_id' => $uid, 'approval_status' => $newStatus, 'is_active' => (bool)$newActive]);
    }

    if ($action === 'toggle_product' || $action === 'assign_rider' || $action === 'update_order_status') {
        json_err('Admin is moderation-only. Sellers manage their own products and riders claim deliveries first-come, first-served.', 403);
    }

    if ($action === 'update_municipality') {
        $id      = (int)($b['id'] ?? 0);
        $class   = in_array($b['classification'] ?? '', ['city', 'municipality'], true) ? $b['classification'] : 'municipality';
        $tag     = in_array($b['town_tag'] ?? '', ['heritage', 'crafts', 'delicacies', 'general'], true) ? $b['town_tag'] : 'general';
        $founded = trim((string)($b['founded_year'] ?? ''));
        $tagline = trim((string)($b['tagline'] ?? ''));
        $sig     = trim((string)($b['signature_product'] ?? ''));
        $prod    = trim((string)($b['products'] ?? ''));
        $hist    = trim((string)($b['local_history'] ?? ''));
        $hasImg  = array_key_exists('image_url', $b);
        $img     = $hasImg ? trim((string)($b['image_url'] ?? '')) : null;
        if ($id <= 0) json_err('Municipality id is required.', 400);

        $hasMuniDetails = (bool)$pdo->query("SHOW COLUMNS FROM municipalities LIKE 'founded_year'")->fetch();
        if ($hasMuniDetails) {
            if ($hasImg) {
                $pdo->prepare(
                    'UPDATE municipalities
                     SET classification = ?, town_tag = ?, founded_year = ?, tagline = ?, signature_product = ?, products = ?, local_history = ?, image_url = ?
                     WHERE id = ?'
                )->execute([
                    $class, $tag,
                    $founded !== '' ? mb_substr($founded, 0, 20) : null,
                    $tagline !== '' ? mb_substr($tagline, 0, 180) : null,
                    $sig !== '' ? $sig : null,
                    $prod !== '' ? $prod : null,
                    $hist !== '' ? $hist : null,
                    $img !== '' ? $img : null,
                    $id
                ]);
            } else {
                $pdo->prepare(
                    'UPDATE municipalities
                     SET classification = ?, town_tag = ?, founded_year = ?, tagline = ?, signature_product = ?, products = ?, local_history = ?
                     WHERE id = ?'
                )->execute([
                    $class, $tag,
                    $founded !== '' ? mb_substr($founded, 0, 20) : null,
                    $tagline !== '' ? mb_substr($tagline, 0, 180) : null,
                    $sig !== '' ? $sig : null,
                    $prod !== '' ? $prod : null,
                    $hist !== '' ? $hist : null,
                    $id
                ]);
            }
        } else {
            if ($hasImg) {
                $pdo->prepare(
                    'UPDATE municipalities
                     SET classification = ?, town_tag = ?, signature_product = ?, products = ?, local_history = ?, image_url = ?
                     WHERE id = ?'
                )->execute([$class, $tag, $sig !== '' ? $sig : null, $prod !== '' ? $prod : null, $hist !== '' ? $hist : null, $img !== '' ? $img : null, $id]);
            } else {
                $pdo->prepare(
                    'UPDATE municipalities
                     SET classification = ?, town_tag = ?, signature_product = ?, products = ?, local_history = ?
                     WHERE id = ?'
                )->execute([$class, $tag, $sig !== '' ? $sig : null, $prod !== '' ? $prod : null, $hist !== '' ? $hist : null, $id]);
            }
        }
        json_out(['ok' => true]);
    }

    if ($action === 'update_history_event') {
        $id     = (int)($b['id'] ?? 0);
        $era    = in_array($b['era'] ?? '', ['spanish', 'rizal', 'revolution', 'crafts'], true) ? $b['era'] : 'spanish';
        $year   = trim((string)($b['year_label'] ?? ''));
        $title  = trim((string)($b['title'] ?? ''));
        $desc   = trim((string)($b['description'] ?? ''));
        $muniId = !empty($b['municipality_id']) ? (int)$b['municipality_id'] : null;
        $sort   = max(0, (int)($b['sort_order'] ?? 0));
        if ($id <= 0 || $year === '' || $title === '' || $desc === '') {
            json_err('ID, year label, title, and description are required.', 400);
        }
        $pdo->prepare(
            'UPDATE laguna_history_events
             SET era = ?, year_label = ?, title = ?, description = ?, municipality_id = ?, sort_order = ?
             WHERE id = ?'
        )->execute([$era, $year, $title, $desc, $muniId, $sort, $id]);
        json_out(['ok' => true]);
    }

    if ($action === 'toggle_history_event') {
        $id = (int)($b['id'] ?? 0);
        if ($id <= 0) json_err('History event id is required.', 400);
        $active = !empty($b['is_active']) ? 1 : 0;
        $pdo->prepare('UPDATE laguna_history_events SET is_active = ? WHERE id = ?')->execute([$active, $id]);
        json_out(['ok' => true, 'is_active' => (bool)$active]);
    }

    if ($action === 'update_landmark') {
        $id     = (int)($b['id'] ?? 0);
        $muniId = (int)($b['municipality_id'] ?? 0);
        $name   = trim((string)($b['name'] ?? ''));
        $sub    = trim((string)($b['subtitle'] ?? ''));
        $desc   = trim((string)($b['description'] ?? ''));
        $sort   = max(0, (int)($b['sort_order'] ?? 0));
        $hasImg = array_key_exists('image_url', $b);
        $img    = $hasImg ? trim((string)($b['image_url'] ?? '')) : null;
        if ($id <= 0 || $muniId <= 0 || $name === '') {
            json_err('ID, municipality, and landmark name are required.', 400);
        }
        if ($hasImg) {
            $pdo->prepare(
                'UPDATE heritage_landmarks
                 SET municipality_id = ?, name = ?, subtitle = ?, description = ?, image_url = ?, sort_order = ?
                 WHERE id = ?'
            )->execute([$muniId, $name, $sub !== '' ? $sub : null, $desc !== '' ? $desc : null, $img !== '' ? $img : null, $sort, $id]);
        } else {
            $pdo->prepare(
                'UPDATE heritage_landmarks
                 SET municipality_id = ?, name = ?, subtitle = ?, description = ?, sort_order = ?
                 WHERE id = ?'
            )->execute([$muniId, $name, $sub !== '' ? $sub : null, $desc !== '' ? $desc : null, $sort, $id]);
        }
        json_out(['ok' => true]);
    }

    if ($action === 'toggle_landmark') {
        $id = (int)($b['id'] ?? 0);
        if ($id <= 0) json_err('Landmark id is required.', 400);
        $feat = !empty($b['is_featured']) ? 1 : 0;
        $pdo->prepare('UPDATE heritage_landmarks SET is_featured = ? WHERE id = ?')->execute([$feat, $id]);
        json_out(['ok' => true, 'is_featured' => (bool)$feat]);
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
        json_err('Admin is moderation-only. Sellers manage and delete their own products.', 403);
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

    if ($action === 'delete_history_event') {
        $id = (int)($b['id'] ?? $_GET['id'] ?? 0);
        if ($id <= 0) json_err('History event id is required.', 400);
        $pdo->prepare('DELETE FROM laguna_history_events WHERE id = ?')->execute([$id]);
        json_out(['ok' => true]);
    }

    if ($action === 'delete_landmark') {
        $id = (int)($b['id'] ?? $_GET['id'] ?? 0);
        if ($id <= 0) json_err('Landmark id is required.', 400);
        $pdo->prepare('DELETE FROM heritage_landmarks WHERE id = ?')->execute([$id]);
        json_out(['ok' => true]);
    }

    json_err('Unknown admin DELETE action', 400);
}

json_err('Method not allowed', 405);
