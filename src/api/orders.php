<?php
// ===== Orders & Checkout API =====
// GET  /src/api/orders.php         -> list orders for current user (role-filtered)
// POST /src/api/orders.php         -> transactional checkout (creates order + order_items + delivery, deducts stock, clears cart)
// PUT  /src/api/orders.php         -> role-based order status update ({order_id, status})
require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');

start_session();

$user    = require_role(ROLE_USER, ROLE_SELLER, ROLE_RIDER);
$user_id = (int)$user['id'];
$role    = $user['role'];
$pdo     = db();

$method = $_SERVER['REQUEST_METHOD'];
$input  = body();

// ---------- GET: LIST ORDERS BASED ON ROLE ----------
if ($method === 'GET') {
  if ($role === 'admin') {
    $stmt = $pdo->prepare('
      SELECT o.*, o.total AS price, CONCAT(u.first_name, \' \', u.last_name) AS buyer_name,
             u.address AS buyer_address, o.delivery_address, d.rider_id, d.status AS delivery_status,
             CONCAT(r.first_name, \' \', r.last_name) AS rider_name
      FROM orders o
      LEFT JOIN users u ON o.buyer_id = u.id
      LEFT JOIN deliveries d ON o.id = d.order_id
      LEFT JOIN users r ON d.rider_id = r.id
      ORDER BY o.placed_at DESC
    ');
    $stmt->execute();
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
  } elseif ($role === 'seller') {
    $stmt = $pdo->prepare('
      SELECT o.*, CONCAT(u.first_name, \' \', u.last_name) AS buyer_name, u.address AS buyer_address,
             pm.name AS municipality_name, p.id AS product_id, p.name AS product_name, p.bg_gradient AS product_bg,
             (SELECT pi.image_url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS product_image,
             oi.quantity, oi.unit_price AS item_price, COALESCE(oi.unit_price * oi.quantity, o.total) AS price,
             d.rider_id, d.status AS delivery_status, d.assigned_at, d.delivered_at,
             TRIM(CONCAT(r.first_name, \' \', r.last_name)) AS rider_name, r.phone AS rider_phone
      FROM orders o
      LEFT JOIN users u ON o.buyer_id = u.id
      LEFT JOIN order_items oi ON o.id = oi.order_id
      LEFT JOIN products p ON oi.product_id = p.id
      LEFT JOIN municipalities pm ON p.municipality_id = pm.id
      LEFT JOIN deliveries d ON o.id = d.order_id
      LEFT JOIN users r ON d.rider_id = r.id
      WHERE p.seller_id = ?
      ORDER BY o.placed_at DESC
    ');
    $stmt->execute([$user_id]);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
  } elseif ($role === 'buyer') {
    $stmt = $pdo->prepare('
      SELECT o.*, o.total AS price, d.rider_id, d.status AS delivery_status,
             CONCAT(r.first_name, \' \', r.last_name) AS rider_name
      FROM orders o
      LEFT JOIN deliveries d ON o.id = d.order_id
      LEFT JOIN users r ON d.rider_id = r.id
      WHERE o.buyer_id = ?
      ORDER BY o.placed_at DESC
    ');
    $stmt->execute([$user_id]);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Attach line items to each buyer order
    if ($orders) {
      $itemStmt = $pdo->prepare('
        SELECT oi.product_id, oi.quantity, oi.unit_price, p.name, p.bg_gradient,
               (SELECT pi.image_url FROM product_images pi WHERE pi.product_id = p.id ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS image_url,
               m.name AS municipality_name,
               EXISTS(SELECT 1 FROM reviews r WHERE r.product_id = oi.product_id AND r.user_id = ?) AS has_reviewed
        FROM order_items oi
        INNER JOIN products p ON p.id = oi.product_id
        INNER JOIN municipalities m ON m.id = p.municipality_id
        WHERE oi.order_id = ?
      ');
      foreach ($orders as &$ord) {
        $itemStmt->execute([$user_id, $ord['id']]);
        $ord['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);
      }
      unset($ord);
    }
  } elseif ($role === 'rider') {
    $stmt = $pdo->prepare('
      SELECT o.*, o.total AS price, CONCAT(u.first_name, \' \', u.last_name) AS buyer_name,
             o.delivery_address AS buyer_address, COALESCE(o.contact_phone, u.phone) AS buyer_phone,
             d.status AS delivery_status
      FROM orders o
      LEFT JOIN users u ON o.buyer_id = u.id
      LEFT JOIN deliveries d ON o.id = d.order_id
      WHERE d.rider_id = ?
      ORDER BY o.placed_at DESC
    ');
    $stmt->execute([$user_id]);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
  } else {
    $orders = [];
  }

  json_out(['ok' => true, 'orders' => $orders]);
}

// ---------- POST: PLACE ORDER (TRANSACTIONAL CHECKOUT — BUYER MODE ONLY) ----------
if ($method === 'POST') {
  if ($role !== 'buyer') {
    json_err('Only Buyer accounts can place orders. Please switch to your Buyer Account first.', 403);
  }
  $fulfillment     = strtolower(trim((string)($input['fulfillment'] ?? 'rider')));
  $paymentMethod   = strtolower(trim((string)($input['payment_method'] ?? 'cod')));
  $paymentReceipt  = trim((string)($input['payment_receipt'] ?? ''));
  $deliveryAddress = trim((string)($input['delivery_address'] ?? ''));
  $contactName     = trim((string)($input['contact_name'] ?? trim($user['first_name'] . ' ' . $user['last_name'])));
  $contactPhone    = trim((string)($input['contact_phone'] ?? ''));
  $deliveryNotes   = trim((string)($input['delivery_notes'] ?? ''));
  $voucherCode     = strtoupper(trim((string)($input['voucher_code'] ?? '')));

  if (!in_array($fulfillment, ['pickup', 'rider', 'courier'], true)) {
    json_err('Invalid fulfillment method.', 400);
  }
  if (!in_array($paymentMethod, ['cod', 'gcash'], true)) {
    json_err('Invalid payment method.', 400);
  }
  if ($fulfillment !== 'pickup' && $deliveryAddress === '') {
    json_err('Delivery address is required for rider or courier delivery.', 400);
  }
  if ($contactName === '') {
    json_err('Contact name is required.', 400);
  }

  $deliveryFees = [
    'pickup'  => 0.00,
    'rider'   => 80.00,
    'courier' => 120.00,
  ];
  $deliveryFee = $deliveryFees[$fulfillment];

  try {
    // 1. Ensure DB cart_items has the buyer's requested items (fallback to payload if client sent localStorage items)
    $cartStmt = $pdo->prepare('SELECT COUNT(*) FROM cart_items WHERE user_id = ?');
    $cartStmt->execute([$user_id]);
    $cartCount = (int)$cartStmt->fetchColumn();

    if ($cartCount === 0 && !empty($input['items']) && is_array($input['items'])) {
      $syncStmt = $pdo->prepare(
        'INSERT INTO cart_items (user_id, product_id, quantity)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE quantity = VALUES(quantity)'
      );
      foreach ($input['items'] as $it) {
        $pid = (int)($it['product_id'] ?? $it['id'] ?? 0);
        $qty = max(1, (int)($it['quantity'] ?? $it['qty'] ?? 1));
        if ($pid > 0) {
          $syncStmt->execute([$user_id, $pid, $qty]);
        }
      }
    }

    // 2. Call atomic Stored Procedure sp_place_order
    //    - Starts its own MySQL transaction with EXIT HANDLER ROLLBACK + RESIGNAL
    //    - Locks products FOR UPDATE, validates stock & voucher (raises SQLSTATE '45000' on rule failure)
    //    - Inserts order (fires trg_order_voucher_after_insert)
    //    - Inserts order_items (fires trg_order_item_after_insert for stock deduction & low-stock alerts)
    //    - Creates rider delivery row, clears cart, and creates buyer/seller notifications
    $orderNumber = 'LF-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    $sp = $pdo->prepare('CALL sp_place_order(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $sp->execute([
      $user_id,
      $fulfillment,
      $paymentMethod,
      $paymentReceipt,
      $deliveryAddress,
      $contactName,
      $contactPhone,
      $deliveryNotes,
      $voucherCode,
      $deliveryFee,
      $orderNumber,
    ]);
    $spRow = $sp->fetch(PDO::FETCH_ASSOC);
    $sp->closeCursor();

    if (!$spRow || empty($spRow['order_id'])) {
      json_err('Could not complete checkout. Please try again.', 500);
    }

    $orderId = (int)$spRow['order_id'];
    $liStmt = $pdo->prepare(
      'SELECT oi.product_id, p.seller_id, p.name, oi.quantity, oi.unit_price
       FROM order_items oi
       INNER JOIN products p ON p.id = oi.product_id
       WHERE oi.order_id = ?'
    );
    $liStmt->execute([$orderId]);
    $lineItems = $liStmt->fetchAll(PDO::FETCH_ASSOC);

    json_out([
      'ok' => true,
      'order' => [
        'id'              => $orderId,
        'order_number'    => $spRow['order_number'],
        'status'          => 'pending',
        'fulfillment'     => $fulfillment,
        'payment_method'  => $paymentMethod,
        'subtotal'        => (float)$spRow['subtotal'],
        'delivery_fee'    => $deliveryFee,
        'discount'        => (float)$spRow['discount'],
        'voucher_code'    => $spRow['voucher_code'],
        'total'           => (float)$spRow['total'],
        'items'           => $lineItems,
      ],
    ], 201);
  } catch (PDOException $e) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    handle_db_exception($e);
  } catch (Throwable $e) {
    if ($pdo->inTransaction()) {
      $pdo->rollBack();
    }
    throw $e;
  }
}

// ---------- PUT: UPDATE ORDER STATUS OR PAYMENT PROOF ----------
if ($method === 'PUT') {
  $order_id = intval($input['order_id'] ?? 0);
  $action   = trim((string)($input['action'] ?? ''));

  // Buyer submits GCash payment reference / proof for a pending order ("To pay" -> "To ship")
  if ($role === 'buyer' && $action === 'submit_payment') {
    $receipt = trim((string)($input['payment_receipt'] ?? ''));
    if ($order_id <= 0 || $receipt === '') {
      json_err('Order ID and payment reference/proof are required.', 400);
    }
    $chk = $pdo->prepare('SELECT id, status, payment_method FROM orders WHERE id = ? AND buyer_id = ? LIMIT 1');
    $chk->execute([$order_id, $user_id]);
    $ord = $chk->fetch(PDO::FETCH_ASSOC);
    if (!$ord) {
      json_err('Order not found.', 404);
    }
    if ($ord['status'] !== 'pending') {
      json_err('Payment proof can only be submitted for pending orders.', 400);
    }
    $upd = $pdo->prepare('UPDATE orders SET payment_receipt = ? WHERE id = ? AND buyer_id = ?');
    $upd->execute([mb_substr($receipt, 0, 255), $order_id, $user_id]);
    json_out(['ok' => true, 'order_id' => $order_id, 'payment_receipt' => $receipt, 'message' => 'Payment proof submitted! Your order is now queued to ship.']);
  }

  $status = trim((string)($input['status'] ?? ''));

  if (!$order_id || !$status) {
    json_err('Order ID and status required', 400);
  }

  $valid_statuses = ['pending', 'confirmed', 'packed', 'out_for_delivery', 'delivered', 'cancelled'];
  if (!in_array($status, $valid_statuses, true)) {
    json_err('Invalid status', 400);
  }

  if ($role === 'buyer' && $status === 'cancelled') {
    // Buyer-only cancellation via Stored Procedure sp_cancel_order
    // (automatically fires trg_order_cancelled_restock to restore product stock)
    $sp = $pdo->prepare('CALL sp_cancel_order(?, ?)');
    $sp->execute([$order_id, $user_id]);
    $res = $sp->fetch(PDO::FETCH_ASSOC);
    $sp->closeCursor();
    json_out([
      'ok'           => true,
      'order_id'     => $order_id,
      'order_number' => $res['order_number'] ?? null,
      'status'       => 'cancelled',
      'message'      => 'Order cancelled and product stock has been automatically restored.',
    ]);
  }

  if ($role === 'seller') {
    $check = $pdo->prepare('SELECT o.status, o.order_number, d.rider_id FROM orders o LEFT JOIN order_items oi ON o.id = oi.order_id LEFT JOIN products p ON oi.product_id = p.id LEFT JOIN deliveries d ON o.id = d.order_id WHERE o.id = ? AND p.seller_id = ? LIMIT 1');
    $check->execute([$order_id, $user_id]);
    $order = $check->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
      json_err('Not your order', 403);
    }
    $current = $order['status'];
    $hasRider = !empty($order['rider_id']);
    if (!(
      ($current === 'pending' && ($status === 'confirmed' || $status === 'packed')) ||
      ($current === 'confirmed' && $status === 'packed') ||
      ($current === 'packed' && $status === 'out_for_delivery' && $hasRider)
    )) {
      json_err('Invalid status transition for seller', 400);
    }
  } elseif ($role === 'admin') {
    // Admin can update any status
  } elseif ($role === 'rider') {
    $check = $pdo->prepare('SELECT o.status FROM orders o LEFT JOIN deliveries d ON o.id = d.order_id WHERE o.id = ? AND d.rider_id = ?');
    $check->execute([$order_id, $user_id]);
    $order = $check->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
      json_err('Not your delivery', 403);
    }
    $current = $order['status'];
    if (!(
      ($current === 'packed' && $status === 'out_for_delivery') ||
      ($current === 'out_for_delivery' && $status === 'delivered')
    )) {
      json_err('Invalid status transition for rider', 400);
    }
  } else {
    json_err('Unauthorized', 403);
  }

  $stmt = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?');
  $stmt->execute([$status, $order_id]);

  // Keep deliveries table in sync when status becomes out_for_delivery or delivered
  if ($status === 'out_for_delivery') {
    $dStmt = $pdo->prepare("UPDATE deliveries SET status = 'in_transit' WHERE order_id = ?");
    $dStmt->execute([$order_id]);
    // If seller initiated handover, also notify the assigned rider
    if ($role === 'seller' && !empty($order['rider_id'])) {
      $ordRefR = $order['order_number'] ?: ('#' . $order_id);
      $pdo->prepare("INSERT INTO notifications (user_id, role_id, title, body, link) VALUES (?, ?, ?, ?, 'pages/riders/riderActiveDeliveries.html')")
        ->execute([(int)$order['rider_id'], ROLE_RIDER, 'Handover Confirmed (' . $ordRefR . ')', 'Seller marked order ' . $ordRefR . ' as handed over (In Transit).']);
    }
  } elseif ($status === 'delivered') {
    $dStmt = $pdo->prepare("UPDATE deliveries SET status = 'delivered', delivered_at = NOW() WHERE order_id = ?");
    $dStmt->execute([$order_id]);
  }

  // Notify buyer on EVERY order status change
  $getBuyer = $pdo->prepare('SELECT buyer_id, order_number FROM orders WHERE id = ?');
  $getBuyer->execute([$order_id]);
  $buyer = $getBuyer->fetch(PDO::FETCH_ASSOC);
  if ($buyer) {
    $ordRef = $buyer['order_number'] ?: ('#' . $order_id);
    $statusMsgs = [
      'confirmed'        => ['Order Confirmed (' . $ordRef . ')', 'The seller has confirmed your order and is getting it ready.'],
      'packed'           => ['Order Accepted & Packed (' . $ordRef . ')', 'Your order is packed and ready for rider pickup!'],
      'out_for_delivery' => ['Out for Delivery (' . $ordRef . ')', 'Your rider has picked up your order and is on the way!'],
      'delivered'        => ['Order Delivered (' . $ordRef . ')', 'Your order has been delivered! You can now leave a verified review.'],
      'cancelled'        => ['Order Cancelled (' . $ordRef . ')', 'Your order status has been updated to cancelled.'],
    ];
    if (isset($statusMsgs[$status])) {
      $notif = $pdo->prepare('INSERT INTO notifications (user_id, role_id, title, body, link) VALUES (?, ?, ?, ?, ?)');
      $notif->execute([
        $buyer['buyer_id'],
        ROLE_USER,
        $statusMsgs[$status][0],
        $statusMsgs[$status][1],
        'pages/users/userTransactions.html',
      ]);
    }

    // When Seller marks an order as packed (ready for rider pickup), notify ALL active online riders (first-come, first-served)
    if ($status === 'packed') {
      $oMeta = $pdo->prepare('SELECT fulfillment, delivery_address FROM orders WHERE id = ? LIMIT 1');
      $oMeta->execute([$order_id]);
      $meta = $oMeta->fetch(PDO::FETCH_ASSOC);
      if ($meta && ($meta['fulfillment'] ?? '') === 'rider') {
        $dest = trim((string)($meta['delivery_address'] ?? 'Laguna'));
        $pdo->prepare(
          "INSERT INTO notifications (user_id, role_id, title, body, link)
           SELECT u.id, ?, ?, ?, 'pages/riders/riderAvailableOrders.html'
           FROM users u
           WHERE u.role_id = ? AND u.is_active = 1 AND u.is_available = 1"
        )->execute([
          ROLE_RIDER,
          'New Delivery Available (' . $ordRef . ')',
          'A packed order to ' . $dest . ' is ready to claim (first-come, first-served).',
          ROLE_RIDER,
        ]);
      }
    }
  }

  json_out(['ok' => true]);
}

json_err('Method not allowed', 405);
