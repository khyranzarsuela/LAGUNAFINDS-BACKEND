<?php
// Shop Profile API (for sellers)
// Methods: GET (get own shop), PUT (update shop)
require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');

start_session();

$user = require_role('seller');
$user_id = $user['id'];

$method = $_SERVER['REQUEST_METHOD'];
$input = body();

// GET: Get seller's shop profile
if ($method === 'GET') {
  $stmt = db()->prepare("SELECT u.id, TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS name, u.first_name, u.last_name, u.email, u.municipality_id, m.name AS municipality_name, u.shop_name, u.pickup_address, u.maker_story, u.phone FROM users u LEFT JOIN municipalities m ON u.municipality_id = m.id WHERE u.id = ?");
  $stmt->execute([$user_id]);
  $shop = $stmt->fetch(PDO::FETCH_ASSOC);

  if (!$shop) {
    json_err('Shop not found', 404);
  }

  json_out(['ok' => true, 'shop' => $shop]);
}

// PUT: Update shop profile
if ($method === 'PUT') {
  $shop_name = trim($input['shop_name'] ?? '');
  $pickup_address = trim($input['pickup_address'] ?? '');
  $maker_story = trim($input['maker_story'] ?? '');
  $phone = trim($input['phone'] ?? '');
  $municipality_id = intval($input['municipality_id'] ?? 0);

  $fields = [];
  $params = [];
  if ($shop_name !== '') { $fields[] = 'shop_name = ?'; $params[] = $shop_name; }
  if ($pickup_address !== '') { $fields[] = 'pickup_address = ?'; $params[] = $pickup_address; }
  if ($maker_story !== '') { $fields[] = 'maker_story = ?'; $params[] = $maker_story; }
  if ($phone !== '') { $fields[] = 'phone = ?'; $params[] = $phone; }
  if ($municipality_id > 0) { $fields[] = 'municipality_id = ?'; $params[] = $municipality_id; }

  if (empty($fields)) {
    json_out(['ok' => true]);
  }

  $params[] = $user_id;
  $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = ?';
  $stmt = db()->prepare($sql);
  $stmt->execute($params);

  json_out(['ok' => true]);
}

json_err('Method not allowed', 405);
