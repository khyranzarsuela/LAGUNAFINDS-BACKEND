<?php
// ===== Auth endpoints: login / register / logout / me / update_profile =====
// Uses PHP $_SESSION and `roles` table:
//   role_id = 1 (Admin), 2 (Seller), 3 (User), 4 (Rider)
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
    $stmt = db()->prepare(
        'INSERT INTO users (first_name, last_name, username, email, phone, password_hash, role_id, municipality_id)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$first, $last, $username, $email, $phone ?: null, $hash, $roleId, $muni]);
    $uid = (int)db()->lastInsertId();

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
    if (!$u['is_active']) {
        json_err('This account has been deactivated.', 403);
    }

    $pub = public_user((int)$u['id']);
    session_regenerate_id(true);
    set_user_session($pub);

    json_out(['ok' => true, 'user' => $pub]);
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

function public_user(int $id): array {
    $stmt = db()->prepare(
        'SELECT u.id, u.first_name, u.last_name, u.username, u.email, u.phone, u.role_id,
                r.slug AS role, r.name AS role_name,
                u.municipality_id, u.is_active, u.address, u.vehicle_type, u.vehicle_id,
                m.name AS municipality
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         LEFT JOIN municipalities m ON m.id = u.municipality_id
         WHERE u.id = ?'
    );
    $stmt->execute([$id]);
    $u = $stmt->fetch();
    if (!$u) return [];
    return [
        'id'              => (int)$u['id'],
        'name'            => trim($u['first_name'] . ' ' . $u['last_name']),
        'first_name'      => $u['first_name'],
        'last_name'       => $u['last_name'],
        'username'        => $u['username'],
        'email'           => $u['email'],
        'phone'           => $u['phone'],
        'role_id'         => (int)$u['role_id'],
        'role'            => $u['role'],
        'role_name'       => $u['role_name'],
        'municipality'    => $u['municipality'],
        'municipality_id' => $u['municipality_id'] !== null ? (int)$u['municipality_id'] : null,
        'is_active'       => (bool)$u['is_active'],
        'address'         => $u['address'],
        'vehicle_type'    => $u['vehicle_type'],
        'vehicle_id'      => $u['vehicle_id'],
    ];
}
