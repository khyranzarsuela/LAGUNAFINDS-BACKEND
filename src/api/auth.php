<?php
// ===== Auth endpoints: login / register / logout / me / switch_role / apply_seller / update_profile / change_password =====
// Uses PHP $_SESSION, `roles`, and `user_roles` (multi-role RBAC + seamless account switching):
//   role_id = 1 (Admin), 2 (Seller), 3 (User/Buyer), 4 (Rider)
require __DIR__ . '/../config/config.php';

start_session();
$action = $_GET['action'] ?? '';

// ---------- REGISTER ----------
if ($action === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body();
    $first    = trim($b['first_name'] ?? '');
    $last     = trim($b['last_name'] ?? '');
    $username = strtolower(trim($b['username'] ?? ''));
    $email    = strtolower(trim($b['email'] ?? ''));
    $phone    = trim($b['phone'] ?? '');
    $pass     = (string)($b['password'] ?? '');

    // Resolve role_id (never allow self-registration as Admin = 1)
    $roleMap = [
        'seller' => ROLE_SELLER,
        'buyer'  => ROLE_USER,
        'user'   => ROLE_USER,
        'rider'  => ROLE_RIDER,
    ];
    if (isset($b['role_id']) && in_array((int)$b['role_id'], [ROLE_SELLER, ROLE_USER, ROLE_RIDER], true)) {
        $roleId = (int)$b['role_id'];
    } else {
        $roleKey = strtolower(trim((string)($b['role'] ?? 'buyer')));
        $roleId = $roleMap[$roleKey] ?? ROLE_USER;
    }

    $muni = !empty($b['municipality_id']) ? (int)$b['municipality_id'] : null;

    // Form sends municipality NAME — resolve to id
    if ($muni === null && !empty($b['municipality'])) {
        $mname = trim($b['municipality']);
        $stmt = db()->prepare('SELECT id FROM municipalities WHERE name = ? OR LOWER(name) = LOWER(?)');
        $stmt->execute([$mname, $mname]);
        $m = $stmt->fetch();
        $muni = $m ? (int)$m['id'] : null;
    }

    // Server-side validation
    $errors = [];
    if ($first === '' || $last === '') $errors[] = 'First and last name are required.';
    if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
        $errors[] = 'Username must be 3–50 characters (letters, numbers, ., _, -).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email format.';
    if (strlen($pass) < 8) $errors[] = 'Password must be at least 8 characters.';
    if (!preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass)) $errors[] = 'Password must contain letters and numbers.';
    if ($errors) json_err(implode(' ', $errors));

    $stmt = db()->prepare('SELECT id, email, username FROM users WHERE LOWER(email) = ? OR LOWER(username) = ? LIMIT 1');
    $stmt->execute([$email, $username]);
    if ($existing = $stmt->fetch()) {
        if (strtolower($existing['username']) === $username) {
            json_err('Username is already taken.', 409);
        }
        json_err('Email already registered.', 409);
    }

    $hash = password_hash($pass, PASSWORD_DEFAULT);
    $needsApproval = ($roleId === ROLE_SELLER || $roleId === ROLE_RIDER);
    $isActive = $needsApproval ? 0 : 1;
    $approvalStatus = $needsApproval ? 'pending' : 'approved';
    $shopName = trim((string)($b['shop_name'] ?? ''));

    $pdo = db();
    $hasApprovalCol = false;
    try {
        $hasApprovalCol = (bool)$pdo->query("SHOW COLUMNS FROM users LIKE 'approval_status'")->fetch();
    } catch (Throwable $e) {
        $hasApprovalCol = false;
    }
    $hasSellerCol = has_seller_status_col($pdo);
    $sellerStatus = ($roleId === ROLE_SELLER) ? 'pending' : 'none';

    if ($hasApprovalCol && $hasSellerCol) {
        $stmt = $pdo->prepare(
            'INSERT INTO users (first_name, last_name, username, email, phone, password_hash, role_id, municipality_id, shop_name, is_active, approval_status, seller_status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$first, $last, $username, $email, $phone ?: null, $hash, $roleId, $muni, $shopName !== '' ? $shopName : null, $isActive, $approvalStatus, $sellerStatus]);
    } elseif ($hasApprovalCol) {
        $stmt = $pdo->prepare(
            'INSERT INTO users (first_name, last_name, username, email, phone, password_hash, role_id, municipality_id, shop_name, is_active, approval_status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$first, $last, $username, $email, $phone ?: null, $hash, $roleId, $muni, $shopName !== '' ? $shopName : null, $isActive, $approvalStatus]);
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO users (first_name, last_name, username, email, phone, password_hash, role_id, municipality_id, shop_name, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$first, $last, $username, $email, $phone ?: null, $hash, $roleId, $muni, $shopName !== '' ? $shopName : null, $isActive]);
    }
    $uid = (int)$pdo->lastInsertId();

    // Grant default 'buyer' role in user_roles for active Buyer accounts
    if (!$needsApproval && has_user_roles_table($pdo)) {
        $pdo->prepare('INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (?, ?)')->execute([$uid, ROLE_USER]);
    }

    // Seller & Rider accounts require Admin review & approval before signing in
    if ($needsApproval) {
        $roleLabel = $roleId === ROLE_SELLER ? 'Seller' : 'Rider';
        db()->prepare(
            "INSERT INTO notifications (user_id, role_id, title, body, link)
             SELECT u.id, ?, ?, ?, 'pages/admin/adminUsersSellers.html?tab=pending'
             FROM users u
             WHERE u.role_id = ? AND u.is_active = 1"
        )->execute([
            ROLE_ADMIN,
            'New ' . $roleLabel . ' Application',
            $first . ' ' . $last . ' (@' . $username . ') registered as a ' . $roleLabel . ' and is waiting for your approval.',
            ROLE_ADMIN,
        ]);

        json_out([
            'ok'               => true,
            'pending_approval' => true,
            'role'             => strtolower($roleLabel),
            'message'          => 'Your ' . $roleLabel . ' account has been submitted for Admin review. You can sign in once approved.',
        ], 201);
    }

    $pub = public_user($uid);
    session_regenerate_id(true);
    set_user_session($pub);
    json_out(['ok' => true, 'user' => $pub]);
}

// ---------- LOGIN (accepts username or email + password) ----------
if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = body();
    $identifier = strtolower(trim((string)($b['identifier'] ?? $b['username'] ?? $b['email'] ?? '')));
    $pass       = (string)($b['password'] ?? '');

    if ($identifier === '' || $pass === '') {
        json_err('Username or email and password are required.', 400);
    }

    $stmt = db()->prepare(
        'SELECT u.*, r.slug AS role_slug, r.name AS role_name
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         WHERE LOWER(u.email) = ? OR LOWER(u.username) = ?
         LIMIT 1'
    );
    $stmt->execute([$identifier, $identifier]);
    $u = $stmt->fetch();

    // Generic message — do not reveal whether username/email or password was wrong
    if (!$u || !password_verify($pass, $u['password_hash'])) {
        json_err('Invalid username/email or password.', 401);
    }
    $appStatus = $u['approval_status'] ?? 'approved';
    if ($appStatus === 'pending') {
        json_err('Your account is still pending Admin approval. You will be able to sign in once approved.', 403);
    }
    if ($appStatus === 'rejected') {
        json_err('Your Seller/Rider application was not approved. Please contact LagunaFinds support.', 403);
    }
    if (!$u['is_active']) {
        json_err('This account has been deactivated.', 403);
    }

    // Start on the account's primary role (Admin -> admin, Seller -> seller, Rider -> rider, Buyer -> buyer)
    $initialRole = role_id_to_slug((int)$u['role_id']);
    unset($_SESSION['active_role']);
    $pub = public_user((int)$u['id'], $initialRole);
    session_regenerate_id(true);
    set_user_session($pub);

    json_out(['ok' => true, 'user' => $pub]);
}

// ---------- SWITCH ACCOUNT ROLE (Buyer <-> Seller or Buyer <-> Rider; Admin blocked) ----------
if ($action === 'switch_role' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = require_user();
    if ((int)$u['primary_role_id'] === ROLE_ADMIN || in_array('admin', $u['roles'], true)) {
        json_err('Admin accounts cannot switch roles.', 403);
    }

    $b = body();
    $requested = strtolower(trim((string)($b['role'] ?? $b['active_role'] ?? '')));
    if ($requested === 'user') $requested = 'buyer';

    if (!in_array($requested, ['buyer', 'seller', 'rider'], true)) {
        json_err('Invalid target role.', 400);
    }
    if (!in_array($requested, $u['roles'], true)) {
        json_err('Your account is not verified for the "' . $requested . '" role.', 403);
    }

    $_SESSION['active_role'] = $requested;
    current_user(true);
    $pub = public_user((int)$u['id'], $requested);
    set_user_session($pub);

    json_out([
        'ok'          => true,
        'active_role' => $pub['active_role'],
        'user'        => $pub,
    ]);
}

// ---------- APPLY TO REGISTER A SHOP (Buyer only; strictly blocked for Riders, Admins, and verified Sellers) ----------
if ($action === 'apply_seller' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = require_role(ROLE_USER);
    $pdo = db();

    if ((int)$u['primary_role_id'] === ROLE_ADMIN || in_array('admin', $u['roles'], true)) {
        json_err('Admin accounts cannot register a shop.', 403);
    }
    if ((int)$u['primary_role_id'] === ROLE_RIDER || in_array('rider', $u['roles'], true)) {
        json_err('Rider accounts are not eligible to register a shop.', 403);
    }
    if (in_array('seller', $u['roles'], true) || ($u['seller_status'] ?? 'none') === 'verified') {
        json_err('Your shop is already verified! Use Switch Account to open Seller Mode.', 409);
    }
    if (($u['seller_status'] ?? 'none') === 'pending') {
        json_err('You already have a shop application pending Admin review.', 409);
    }

    $b = body();
    $shopName      = trim((string)($b['shop_name'] ?? ''));
    $muniId        = (int)($b['municipality_id'] ?? 0);
    $pickupAddress = trim((string)($b['pickup_address'] ?? ''));
    $phone         = trim((string)($b['phone'] ?? ''));
    $makerStory    = trim((string)($b['maker_story'] ?? ''));

    if (mb_strlen($shopName) < 2 || mb_strlen($shopName) > 120) {
        json_err('Shop name is required (2–120 characters).', 400);
    }
    if ($muniId <= 0) {
        json_err('Please select your Laguna town or city.', 400);
    }
    $mChk = $pdo->prepare('SELECT id, name FROM municipalities WHERE id = ? LIMIT 1');
    $mChk->execute([$muniId]);
    $muniRow = $mChk->fetch();
    if (!$muniRow) {
        json_err('Selected municipality is invalid.', 400);
    }
    if (mb_strlen($pickupAddress) < 5 || mb_strlen($pickupAddress) > 255) {
        json_err('Pickup / shop address is required (at least 5 characters).', 400);
    }
    if (!has_seller_status_col($pdo)) {
        json_err('Database migration 011_rbac_multi_role.sql is required before submitting shop applications.', 500);
    }

    $fields = [
        'shop_name = ?',
        'municipality_id = ?',
        'pickup_address = ?',
        'maker_story = ?',
        "seller_status = 'pending'",
    ];
    $params = [
        $shopName,
        $muniId,
        $pickupAddress,
        $makerStory !== '' ? mb_substr($makerStory, 0, 1200) : null,
    ];
    if ($phone !== '') {
        $fields[] = 'phone = ?';
        $params[] = mb_substr($phone, 0, 20);
    }
    $params[] = (int)$u['id'];

    $pdo->prepare('UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?')->execute($params);

    // Notify all active Admins so they can review & verify the new shop
    $applicantName = trim($u['first_name'] . ' ' . $u['last_name']);
    $pdo->prepare(
        "INSERT INTO notifications (user_id, role_id, title, body, link)
         SELECT a.id, ?, ?, ?, 'pages/admin/adminUsersSellers.html?tab=pending'
         FROM users a
         WHERE a.role_id = ? AND a.is_active = 1"
    )->execute([
        ROLE_ADMIN,
        'New Shop Application: ' . $shopName,
        $applicantName . ' (@' . $u['username'] . ') from ' . $muniRow['name'] . ' applied to open "' . $shopName . '".',
        ROLE_ADMIN,
    ]);

    current_user(true);
    $pub = public_user((int)$u['id'], 'buyer');
    set_user_session($pub);

    json_out([
        'ok'      => true,
        'user'    => $pub,
        'message' => 'Your shop application for "' . $shopName . '" has been submitted for Admin verification!',
    ], 201);
}

// ---------- LOGOUT ----------
if ($action === 'logout') {
    clear_user_session();
    json_out(['ok' => true]);
}

// ---------- ME (current $_SESSION user) ----------
if ($action === 'me') {
    $u = current_user();
    if (!$u || !$u['is_active']) {
        if (!empty($_SESSION)) {
            clear_user_session();
        }
        json_out(['ok' => true, 'logged_in' => false, 'user' => null]);
    }
    $pub = public_user((int)$u['id']);
    set_user_session($pub);
    json_out(['ok' => true, 'logged_in' => true, 'user' => $pub]);
}

// ---------- UPDATE PROFILE ----------
if ($action === 'update_profile' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = require_user();
    $b = body();

    $first        = array_key_exists('first_name', $b) ? trim((string)$b['first_name']) : null;
    $last         = array_key_exists('last_name', $b) ? trim((string)$b['last_name']) : null;
    $email        = array_key_exists('email', $b) ? strtolower(trim((string)$b['email'])) : null;
    $phone        = array_key_exists('phone', $b) ? trim((string)$b['phone']) : null;
    $address      = array_key_exists('address', $b) ? trim((string)$b['address']) : null;
    $muni         = !empty($b['municipality_id']) ? (int)$b['municipality_id'] : null;
    $vehicle_type = array_key_exists('vehicle_type', $b) ? trim((string)$b['vehicle_type']) : null;
    $vehicle_id   = array_key_exists('vehicle_id', $b) ? trim((string)$b['vehicle_id']) : null;

    if ($email !== null && $email !== '') {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_err('Invalid email format.', 400);
        }
        $chk = db()->prepare('SELECT id FROM users WHERE LOWER(email) = ? AND id <> ? LIMIT 1');
        $chk->execute([$email, $u['id']]);
        if ($chk->fetch()) {
            json_err('That email address is already in use by another account.', 409);
        }
    }

    $fields = [];
    $params = [];
    if ($first !== null && $first !== '') { $fields[] = 'first_name = ?'; $params[] = $first; }
    if ($last !== null && $last !== '')   { $fields[] = 'last_name = ?';  $params[] = $last; }
    if ($email !== null && $email !== '') { $fields[] = 'email = ?';      $params[] = $email; }
    if ($phone !== null)                  { $fields[] = 'phone = ?';      $params[] = $phone !== '' ? $phone : null; }
    if ($address !== null)                { $fields[] = 'address = ?';    $params[] = $address !== '' ? $address : null; }
    if ($muni !== null)                   { $fields[] = 'municipality_id = ?'; $params[] = $muni; }
    if ($vehicle_type !== null && $vehicle_type !== '') { $fields[] = 'vehicle_type = ?'; $params[] = $vehicle_type; }
    if ($vehicle_id !== null && $vehicle_id !== '')     { $fields[] = 'vehicle_id = ?';   $params[] = $vehicle_id; }

    if (empty($fields)) {
        json_out(['ok' => true, 'user' => public_user((int)$u['id'])]);
    }

    $params[] = $u['id'];
    $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    $pub = public_user((int)$u['id']);
    set_user_session($pub);
    json_out(['ok' => true, 'user' => $pub]);
}

// ---------- CHANGE PASSWORD ----------
if ($action === 'change_password' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $u = require_user();
    $b = body();
    $current = (string)($b['current_password'] ?? '');
    $newPass = (string)($b['new_password'] ?? '');

    if ($current === '' || $newPass === '') {
        json_err('Current and new passwords are required.', 400);
    }
    if (strlen($newPass) < 8 || !preg_match('/[A-Za-z]/', $newPass) || !preg_match('/\d/', $newPass)) {
        json_err('New password must be at least 8 characters and include both letters and numbers.', 400);
    }

    $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$u['id']]);
    $row = $stmt->fetch();
    if (!$row || !password_verify($current, $row['password_hash'])) {
        json_err('Current password is incorrect.', 400);
    }

    $hash = password_hash($newPass, PASSWORD_DEFAULT);
    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $u['id']]);
    json_out(['ok' => true]);
}

json_err('Unknown auth action', 404);

function public_user(int $id, ?string $forceActiveRole = null): array {
    $pdo = db();
    $sellerCol = has_seller_status_col($pdo) ? 'u.seller_status,' : "'none' AS seller_status,";
    $stmt = $pdo->prepare(
        "SELECT u.id, u.first_name, u.last_name, u.username, u.email, u.phone, u.role_id,
                r.slug AS primary_role, r.name AS primary_role_name,
                u.municipality_id, u.is_active, {$sellerCol}
                u.address, u.vehicle_type, u.vehicle_id,
                u.shop_name, u.pickup_address, u.maker_story,
                m.name AS municipality
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         LEFT JOIN municipalities m ON m.id = u.municipality_id
         WHERE u.id = ?"
    );
    $stmt->execute([$id]);
    $u = $stmt->fetch();
    if (!$u) return [];

    $primaryRoleId = (int)$u['role_id'];
    $isActive      = (int)$u['is_active'];
    $sellerStatus  = (string)($u['seller_status'] ?? 'none');
    if ($primaryRoleId === ROLE_SELLER && $isActive && $sellerStatus === 'none') {
        $sellerStatus = 'verified';
    }

    $eligibleRoles = user_eligible_roles($pdo, (int)$u['id'], $primaryRoleId, $isActive, $sellerStatus);
    $activeRole    = resolve_active_role($eligibleRoles, $primaryRoleId, $forceActiveRole);
    $activeRoleId  = role_slug_to_id($activeRole);

    return [
        'id'              => (int)$u['id'],
        'name'            => trim($u['first_name'] . ' ' . $u['last_name']),
        'first_name'      => $u['first_name'],
        'last_name'       => $u['last_name'],
        'username'        => $u['username'],
        'email'           => $u['email'],
        'phone'           => $u['phone'],
        'primary_role_id' => $primaryRoleId,
        'roles'           => $eligibleRoles,
        'active_role'     => $activeRole,
        'active_role_id'  => $activeRoleId,
        'role_id'         => $activeRoleId,
        'role'            => $activeRole,
        'role_name'       => role_id_to_name($activeRoleId),
        'seller_status'   => $sellerStatus,
        'municipality'    => $u['municipality'],
        'municipality_id' => $u['municipality_id'] !== null ? (int)$u['municipality_id'] : null,
        'is_active'       => (bool)$u['is_active'],
        'address'         => $u['address'],
        'vehicle_type'    => $u['vehicle_type'],
        'vehicle_id'      => $u['vehicle_id'],
        'shop_name'       => $u['shop_name'],
        'pickup_address'  => $u['pickup_address'],
        'maker_story'     => $u['maker_story'],
    ];
}
