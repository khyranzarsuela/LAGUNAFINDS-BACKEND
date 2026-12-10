<?php
// ===== Vouchers / Promo Codes API =====
// GET  /src/api/vouchers.php         -> list active, non-expired vouchers
// POST /src/api/vouchers.php         -> validate a code against subtotal: {code, subtotal}
require_once __DIR__ . '/../config/config.php';

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];

function calculate_voucher_discount(array $v, float $subtotal): float {
    if ($v['discount_type'] === 'percent') {
        $disc = $subtotal * ((float)$v['discount_value'] / 100.0);
        if ($v['max_discount'] !== null) {
            $disc = min($disc, (float)$v['max_discount']);
        }
    } else {
        $disc = (float)$v['discount_value'];
    }
    return round(min($subtotal, max(0.0, $disc)), 2);
}

// ---------- GET: LIST ACTIVE VOUCHERS ----------
if ($method === 'GET') {
    $stmt = $pdo->query(
        'SELECT id, code, description, discount_type, discount_value, min_spend, max_discount,
                usage_limit, used_count, expires_at
         FROM vouchers
         WHERE is_active = 1
           AND (expires_at IS NULL OR expires_at > NOW())
           AND (usage_limit IS NULL OR used_count < usage_limit)
         ORDER BY min_spend ASC, id ASC'
    );
    $vouchers = array_map(fn($v) => [
        'id'             => (int)$v['id'],
        'code'           => $v['code'],
        'description'    => $v['description'],
        'discount_type'  => $v['discount_type'],
        'discount_value' => (float)$v['discount_value'],
        'min_spend'      => (float)$v['min_spend'],
        'max_discount'   => $v['max_discount'] !== null ? (float)$v['max_discount'] : null,
        'expires_at'     => $v['expires_at'],
    ], $stmt->fetchAll());

    json_out(['ok' => true, 'vouchers' => $vouchers]);
}

// ---------- POST: VALIDATE VOUCHER CODE ----------
if ($method === 'POST') {
    $b        = body();
    $code     = strtoupper(trim((string)($b['code'] ?? '')));
    $subtotal = max(0.0, (float)($b['subtotal'] ?? 0));

    if ($code === '') {
        json_err('Please enter a promo code.', 400);
    }

    $stmt = $pdo->prepare('SELECT * FROM vouchers WHERE UPPER(code) = ? LIMIT 1');
    $stmt->execute([$code]);
    $v = $stmt->fetch();

    if (!$v || !$v['is_active']) {
        json_err('Invalid or inactive promo code.', 404);
    }
    if ($v['expires_at'] !== null && strtotime($v['expires_at']) < time()) {
        json_err('This promo code has expired.', 400);
    }
    if ($v['usage_limit'] !== null && (int)$v['used_count'] >= (int)$v['usage_limit']) {
        json_err('This promo code has reached its redemption limit.', 400);
    }
    if ($subtotal < (float)$v['min_spend']) {
        json_err('Minimum spend of ₱' . number_format((float)$v['min_spend'], 2) . ' required for ' . $v['code'] . '.', 400);
    }

    $discount = calculate_voucher_discount($v, $subtotal);

    json_out([
        'ok'       => true,
        'discount' => $discount,
        'voucher'  => [
            'id'             => (int)$v['id'],
            'code'           => $v['code'],
            'description'    => $v['description'],
            'discount_type'  => $v['discount_type'],
            'discount_value' => (float)$v['discount_value'],
            'min_spend'      => (float)$v['min_spend'],
            'max_discount'   => $v['max_discount'] !== null ? (float)$v['max_discount'] : null,
        ],
    ]);
}

json_err('Method not allowed', 405);
