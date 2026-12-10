-- ============================================================
-- Migration 007: Views, Triggers, Stored Procedures & Exception Handling
-- Compatible with MariaDB 10.4+ (XAMPP) and MySQL 8.0+
-- Safe to re-run (idempotent: drops and recreates each object)
-- ============================================================

USE lagunafinds;

-- ============================================================
-- 1. VIEWS (4 Reusable Virtual Tables)
-- ============================================================

DROP VIEW IF EXISTS vw_product_catalog;
CREATE VIEW vw_product_catalog AS
SELECT
  p.id,
  p.seller_id,
  p.municipality_id,
  p.category_id,
  p.name,
  p.description,
  p.price,
  p.stock,
  c.name AS category,
  c.slug AS category_slug,
  p.badge,
  p.bg_gradient,
  p.is_active,
  p.created_at,
  (
    SELECT pi.image_url
    FROM product_images pi
    WHERE pi.product_id = p.id
    ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.id ASC
    LIMIT 1
  ) AS image_url,
  m.name AS municipality_name,
  u.shop_name,
  TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS seller_name,
  COALESCE((SELECT ROUND(AVG(r.rating), 1) FROM reviews r WHERE r.product_id = p.id), 0) AS avg_rating,
  (SELECT COUNT(*) FROM reviews r WHERE r.product_id = p.id) AS review_count
FROM products p
INNER JOIN municipalities m ON m.id = p.municipality_id
INNER JOIN users u ON u.id = p.seller_id
LEFT JOIN categories c ON c.id = p.category_id
WHERE p.is_active = 1
  AND p.deleted_at IS NULL;


DROP VIEW IF EXISTS vw_low_stock_products;
CREATE VIEW vw_low_stock_products AS
SELECT
  p.id,
  p.seller_id,
  p.name,
  p.stock,
  m.name AS municipality_name,
  COALESCE(NULLIF(u.shop_name, ''), TRIM(CONCAT(u.first_name, ' ', u.last_name))) AS seller_name,
  CASE
    WHEN p.stock = 0 THEN 'Out of Stock'
    ELSE 'Low Stock'
  END AS stock_status
FROM products p
INNER JOIN municipalities m ON m.id = p.municipality_id
INNER JOIN users u ON u.id = p.seller_id
WHERE p.is_active = 1
  AND p.deleted_at IS NULL
  AND p.stock <= 5;


DROP VIEW IF EXISTS vw_municipality_sales;
CREATE VIEW vw_municipality_sales AS
SELECT
  m.id AS municipality_id,
  m.name,
  COUNT(DISTINCT CASE WHEN p.is_active = 1 AND p.deleted_at IS NULL THEN p.id END) AS product_count,
  COUNT(DISTINCT o.id) AS order_count,
  COALESCE(SUM(CASE WHEN o.id IS NOT NULL THEN oi.quantity ELSE 0 END), 0) AS units_sold,
  COALESCE(SUM(CASE WHEN o.id IS NOT NULL THEN oi.quantity * oi.unit_price ELSE 0 END), 0) AS sales
FROM municipalities m
LEFT JOIN products p ON p.municipality_id = m.id
LEFT JOIN order_items oi ON oi.product_id = p.id
LEFT JOIN orders o ON o.id = oi.order_id AND o.status <> 'cancelled'
GROUP BY m.id, m.name;


DROP VIEW IF EXISTS vw_rider_delivery_summary;
CREATE VIEW vw_rider_delivery_summary AS
SELECT
  d.id AS delivery_id,
  d.order_id,
  d.rider_id,
  d.status AS delivery_status,
  d.assigned_at,
  d.delivered_at,
  d.proof_photo,
  d.proof_pin,
  d.notes,
  o.order_number,
  o.status AS order_status,
  o.fulfillment,
  o.payment_method,
  o.delivery_address,
  o.contact_name,
  o.contact_phone,
  o.delivery_notes,
  o.delivery_fee,
  o.total,
  o.placed_at,
  TRIM(CONCAT(b.first_name, ' ', b.last_name)) AS buyer_name,
  b.phone AS buyer_phone,
  TRIM(CONCAT(r.first_name, ' ', r.last_name)) AS rider_name
FROM deliveries d
INNER JOIN orders o ON o.id = d.order_id
INNER JOIN users b ON b.id = o.buyer_id
LEFT JOIN users r ON r.id = d.rider_id;


-- ============================================================
-- 2. TRIGGERS (Automatic Business Rules & Data Integrity)
-- ============================================================

DELIMITER $$

-- 2A. Validate product price & name before INSERT
DROP TRIGGER IF EXISTS trg_product_before_insert_validate$$
CREATE TRIGGER trg_product_before_insert_validate
BEFORE INSERT ON products
FOR EACH ROW
BEGIN
  IF TRIM(COALESCE(NEW.name, '')) = '' THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Product name cannot be empty.';
  END IF;
  IF NEW.price <= 0 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Product price must be greater than zero.';
  END IF;
END$$

-- 2B. Validate product price & name before UPDATE
DROP TRIGGER IF EXISTS trg_product_before_update_validate$$
CREATE TRIGGER trg_product_before_update_validate
BEFORE UPDATE ON products
FOR EACH ROW
BEGIN
  IF TRIM(COALESCE(NEW.name, '')) = '' THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Product name cannot be empty.';
  END IF;
  IF NEW.price <= 0 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Product price must be greater than zero.';
  END IF;
END$$

-- 2C. Automatically increment voucher used_count when an order uses a voucher
DROP TRIGGER IF EXISTS trg_order_voucher_after_insert$$
CREATE TRIGGER trg_order_voucher_after_insert
AFTER INSERT ON orders
FOR EACH ROW
BEGIN
  IF NEW.voucher_id IS NOT NULL THEN
    UPDATE vouchers
    SET used_count = used_count + 1
    WHERE id = NEW.voucher_id;
  END IF;
END$$

-- 2D. Automatically validate/deduct stock & alert Seller on low/zero stock when an order item is inserted
DROP TRIGGER IF EXISTS trg_order_item_after_insert$$
CREATE TRIGGER trg_order_item_after_insert
AFTER INSERT ON order_items
FOR EACH ROW
BEGIN
  DECLARE v_stock INT UNSIGNED DEFAULT 0;
  DECLARE v_new_stock INT UNSIGNED DEFAULT 0;
  DECLARE v_seller_id INT UNSIGNED DEFAULT 0;
  DECLARE v_prod_name VARCHAR(160) DEFAULT '';
  DECLARE v_order_number VARCHAR(20) DEFAULT '';
  DECLARE v_err VARCHAR(255) DEFAULT '';

  SELECT stock, seller_id, name
    INTO v_stock, v_seller_id, v_prod_name
  FROM products
  WHERE id = NEW.product_id
  FOR UPDATE;

  IF v_stock < NEW.quantity THEN
    SET v_err = CONCAT('Insufficient stock for "', v_prod_name, '" (only ', v_stock, ' left).');
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_err;
  END IF;

  SET v_new_stock = v_stock - NEW.quantity;

  UPDATE products
  SET stock = v_new_stock
  WHERE id = NEW.product_id;

  SELECT order_number INTO v_order_number
  FROM orders
  WHERE id = NEW.order_id;

  IF v_new_stock = 0 THEN
    INSERT INTO notifications (user_id, role_id, title, body, link)
    VALUES (
      v_seller_id,
      2,
      'Out of Stock — Restock Needed',
      CONCAT('"', v_prod_name, '" sold out after order ', v_order_number, '. Please restock soon.'),
      'pages/sellers/sellerDashboard.html#products'
    );
  ELSEIF v_new_stock <= 5 THEN
    INSERT INTO notifications (user_id, role_id, title, body, link)
    VALUES (
      v_seller_id,
      2,
      CONCAT('Low Stock Alert (', v_new_stock, ' left)'),
      CONCAT('"', v_prod_name, '" now has only ', v_new_stock, ' item(s) remaining after order ', v_order_number, '.'),
      'pages/sellers/sellerDashboard.html#products'
    );
  END IF;
END$$

-- 2E. Automatically restore product stock when an order transitions to 'cancelled'
DROP TRIGGER IF EXISTS trg_order_cancelled_restock$$
CREATE TRIGGER trg_order_cancelled_restock
AFTER UPDATE ON orders
FOR EACH ROW
BEGIN
  IF OLD.status <> 'cancelled' AND NEW.status = 'cancelled' THEN
    UPDATE products p
    INNER JOIN order_items oi ON oi.product_id = p.id
    SET p.stock = p.stock + oi.quantity
    WHERE oi.order_id = NEW.id;
  END IF;
END$$


-- ============================================================
-- 3. STORED PROCEDURES (Atomic Transactions + Exception Handling)
-- ============================================================

-- 3A. Place Order atomically from buyer's cart_items
DROP PROCEDURE IF EXISTS sp_place_order$$
CREATE PROCEDURE sp_place_order(
  IN p_buyer_id         INT UNSIGNED,
  IN p_fulfillment      VARCHAR(20),
  IN p_payment_method   VARCHAR(20),
  IN p_payment_receipt  VARCHAR(255),
  IN p_delivery_address VARCHAR(255),
  IN p_contact_name     VARCHAR(120),
  IN p_contact_phone    VARCHAR(25),
  IN p_delivery_notes   TEXT,
  IN p_voucher_code     VARCHAR(40),
  IN p_delivery_fee     DECIMAL(10,2),
  IN p_order_number     VARCHAR(20)
)
BEGIN
  DECLARE v_done            INT DEFAULT 0;
  DECLARE v_cart_count      INT DEFAULT 0;
  DECLARE v_pid             INT UNSIGNED DEFAULT 0;
  DECLARE v_qty             INT UNSIGNED DEFAULT 0;
  DECLARE v_price           DECIMAL(10,2) DEFAULT 0.00;
  DECLARE v_stock           INT UNSIGNED DEFAULT 0;
  DECLARE v_active          TINYINT(1) DEFAULT 0;
  DECLARE v_deleted_at      DATETIME DEFAULT NULL;
  DECLARE v_prod_name       VARCHAR(160) DEFAULT '';
  DECLARE v_subtotal        DECIMAL(10,2) DEFAULT 0.00;
  DECLARE v_discount        DECIMAL(10,2) DEFAULT 0.00;
  DECLARE v_total           DECIMAL(10,2) DEFAULT 0.00;
  DECLARE v_voucher_id      INT UNSIGNED DEFAULT NULL;
  DECLARE v_applied_code    VARCHAR(40) DEFAULT NULL;
  DECLARE v_v_type          VARCHAR(20) DEFAULT NULL;
  DECLARE v_v_val           DECIMAL(10,2) DEFAULT 0.00;
  DECLARE v_v_min           DECIMAL(10,2) DEFAULT 0.00;
  DECLARE v_v_max           DECIMAL(10,2) DEFAULT NULL;
  DECLARE v_v_limit         INT UNSIGNED DEFAULT NULL;
  DECLARE v_v_used          INT UNSIGNED DEFAULT 0;
  DECLARE v_v_expires       DATETIME DEFAULT NULL;
  DECLARE v_v_active        TINYINT(1) DEFAULT 0;
  DECLARE v_order_id        INT UNSIGNED DEFAULT 0;
  DECLARE v_err             VARCHAR(255) DEFAULT '';

  DECLARE cur_cart CURSOR FOR
    SELECT ci.product_id, ci.quantity
    FROM cart_items ci
    WHERE ci.user_id = p_buyer_id
    ORDER BY ci.id ASC;

  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_done = 1;

  -- Exception handler: rollback transaction and propagate clean error to caller
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;

  -- 1. Check cart is not empty
  SELECT COUNT(*) INTO v_cart_count
  FROM cart_items
  WHERE user_id = p_buyer_id;

  IF v_cart_count = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Your cart is empty.';
  END IF;

  -- 2. Lock every product row, validate stock & compute authoritative subtotal
  SET v_done = 0;
  OPEN cur_cart;
  read_cart: LOOP
    FETCH cur_cart INTO v_pid, v_qty;
    IF v_done = 1 THEN
      LEAVE read_cart;
    END IF;

    SET v_active = 0;
    SET v_deleted_at = NULL;
    SET v_stock = 0;
    SET v_price = 0.00;
    SET v_prod_name = '';

    SELECT name, price, stock, is_active, deleted_at
      INTO v_prod_name, v_price, v_stock, v_active, v_deleted_at
    FROM products
    WHERE id = v_pid
    FOR UPDATE;

    IF v_prod_name = '' OR v_active = 0 OR v_deleted_at IS NOT NULL THEN
      CLOSE cur_cart;
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'One of the products in your cart is no longer available.';
    END IF;

    IF v_stock < v_qty THEN
      CLOSE cur_cart;
      SET v_err = CONCAT('Insufficient stock for "', v_prod_name, '" (only ', v_stock, ' left).');
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_err;
    END IF;

    SET v_subtotal = v_subtotal + ROUND(v_price * v_qty, 2);
  END LOOP;
  CLOSE cur_cart;

  SET v_subtotal = ROUND(v_subtotal, 2);

  -- 3. Validate optional voucher code
  IF TRIM(COALESCE(p_voucher_code, '')) <> '' THEN
    SET v_voucher_id = NULL;
    SELECT id, code, discount_type, discount_value, min_spend, max_discount,
           usage_limit, used_count, expires_at, is_active
      INTO v_voucher_id, v_applied_code, v_v_type, v_v_val, v_v_min, v_v_max,
           v_v_limit, v_v_used, v_v_expires, v_v_active
    FROM vouchers
    WHERE UPPER(code) = UPPER(TRIM(p_voucher_code))
    LIMIT 1
    FOR UPDATE;

    IF v_voucher_id IS NULL OR v_v_active = 0 THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid or inactive promo code.';
    END IF;

    IF v_v_expires IS NOT NULL AND v_v_expires < NOW() THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Promo code has expired.';
    END IF;

    IF v_v_limit IS NOT NULL AND v_v_used >= v_v_limit THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Promo code redemption limit reached.';
    END IF;

    IF v_subtotal < v_v_min THEN
      SET v_err = CONCAT('Minimum spend of PHP ', FORMAT(v_v_min, 2), ' required for ', v_applied_code, '.');
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_err;
    END IF;

    IF v_v_type = 'percent' THEN
      SET v_discount = v_subtotal * (v_v_val / 100.0);
      IF v_v_max IS NOT NULL AND v_discount > v_v_max THEN
        SET v_discount = v_v_max;
      END IF;
    ELSE
      SET v_discount = v_v_val;
    END IF;

    IF v_discount > v_subtotal THEN
      SET v_discount = v_subtotal;
    END IF;
    IF v_discount < 0 THEN
      SET v_discount = 0.00;
    END IF;
    SET v_discount = ROUND(v_discount, 2);
  END IF;

  SET v_total = ROUND(GREATEST(0.00, v_subtotal + COALESCE(p_delivery_fee, 0.00) - v_discount), 2);

  -- 4. Insert order (fires trg_order_voucher_after_insert if voucher_id IS NOT NULL)
  INSERT INTO orders (
    order_number, buyer_id, status, fulfillment, payment_method, payment_receipt,
    delivery_address, contact_name, contact_phone, delivery_notes,
    subtotal, delivery_fee, discount, voucher_id, voucher_code, total
  ) VALUES (
    p_order_number, p_buyer_id, 'pending', p_fulfillment, p_payment_method,
    NULLIF(TRIM(COALESCE(p_payment_receipt, '')), ''),
    NULLIF(TRIM(COALESCE(p_delivery_address, '')), ''),
    p_contact_name,
    NULLIF(TRIM(COALESCE(p_contact_phone, '')), ''),
    NULLIF(TRIM(COALESCE(p_delivery_notes, '')), ''),
    v_subtotal, COALESCE(p_delivery_fee, 0.00), v_discount, v_voucher_id, v_applied_code, v_total
  );
  SET v_order_id = LAST_INSERT_ID();

  -- 5. Insert order_items one by one using VALUES(...) so trg_order_item_after_insert
  --    can safely UPDATE products without hitting MySQL Error 1442
  SET v_done = 0;
  OPEN cur_cart;
  insert_items: LOOP
    FETCH cur_cart INTO v_pid, v_qty;
    IF v_done = 1 THEN
      LEAVE insert_items;
    END IF;

    SELECT price INTO v_price
    FROM products
    WHERE id = v_pid;

    INSERT INTO order_items (order_id, product_id, quantity, unit_price)
    VALUES (v_order_id, v_pid, v_qty, v_price);
  END LOOP;
  CLOSE cur_cart;

  -- 6. Create unassigned delivery record if fulfillment is rider
  IF p_fulfillment = 'rider' THEN
    INSERT INTO deliveries (order_id, rider_id, status)
    VALUES (v_order_id, NULL, 'assigned');
  END IF;

  -- 7. Clear buyer's cart & purge any sold-out products from carts
  DELETE FROM cart_items WHERE user_id = p_buyer_id;
  DELETE ci FROM cart_items ci
  INNER JOIN products p ON p.id = ci.product_id
  WHERE p.stock = 0;

  -- 8. Create buyer confirmation & seller new-order notifications
  INSERT INTO notifications (user_id, role_id, title, body, link)
  VALUES (
    p_buyer_id,
    3,
    CONCAT('Order Placed (', p_order_number, ')'),
    CONCAT('Your order totaling PHP ', FORMAT(v_total, 2), ' has been received and is pending seller confirmation.'),
    'pages/users/userTransactions.html'
  );

  INSERT INTO notifications (user_id, role_id, title, body, link)
  SELECT DISTINCT
    p.seller_id,
    2,
    CONCAT('New Order (', p_order_number, ')'),
    CONCAT(p_contact_name, ' placed a new order containing your product(s).'),
    'pages/sellers/sellerDashboard.html#orders'
  FROM order_items oi
  INNER JOIN products p ON p.id = oi.product_id
  WHERE oi.order_id = v_order_id;

  COMMIT;

  SELECT
    v_order_id     AS order_id,
    p_order_number AS order_number,
    v_subtotal     AS subtotal,
    v_discount     AS discount,
    v_total        AS total,
    v_applied_code AS voucher_code;
END$$


-- 3B. Cancel Order (Buyer-only) — validates ownership & status, then fires trg_order_cancelled_restock
DROP PROCEDURE IF EXISTS sp_cancel_order$$
CREATE PROCEDURE sp_cancel_order(
  IN p_order_id INT UNSIGNED,
  IN p_buyer_id INT UNSIGNED
)
BEGIN
  DECLARE v_owner_id     INT UNSIGNED DEFAULT NULL;
  DECLARE v_status       VARCHAR(30) DEFAULT NULL;
  DECLARE v_order_number VARCHAR(20) DEFAULT '';
  DECLARE v_not_found    TINYINT(1) DEFAULT 0;
  DECLARE v_err          VARCHAR(255) DEFAULT '';

  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_not_found = 1;

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;

  SELECT buyer_id, status, order_number
    INTO v_owner_id, v_status, v_order_number
  FROM orders
  WHERE id = p_order_id
  FOR UPDATE;

  IF v_owner_id IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Order not found.';
  END IF;

  IF v_owner_id <> p_buyer_id THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'You are not allowed to cancel another buyer''s order.';
  END IF;

  IF v_status = 'cancelled' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This order is already cancelled.';
  END IF;

  IF v_status NOT IN ('pending', 'confirmed') THEN
    SET v_err = CONCAT('Cannot cancel order ', v_order_number, ' because it is already ', REPLACE(v_status, '_', ' '), '.');
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = v_err;
  END IF;

  -- Updating status to 'cancelled' automatically triggers trg_order_cancelled_restock
  UPDATE orders
  SET status = 'cancelled'
  WHERE id = p_order_id;

  -- Remove unassigned delivery queue entry if it was never picked up
  DELETE FROM deliveries
  WHERE order_id = p_order_id
    AND status = 'assigned';

  -- Notify buyer and affected sellers
  INSERT INTO notifications (user_id, role_id, title, body, link)
  VALUES (
    p_buyer_id,
    3,
    CONCAT('Order Cancelled (', v_order_number, ')'),
    'Your order was cancelled and product stock has been automatically restored.',
    'pages/users/userTransactions.html'
  );

  INSERT INTO notifications (user_id, role_id, title, body, link)
  SELECT DISTINCT
    p.seller_id,
    2,
    CONCAT('Order Cancelled (', v_order_number, ')'),
    CONCAT('The buyer cancelled order ', v_order_number, '. Product stock has been returned automatically.'),
    'pages/sellers/sellerDashboard.html#orders'
  FROM order_items oi
  INNER JOIN products p ON p.id = oi.product_id
  WHERE oi.order_id = p_order_id;

  COMMIT;

  SELECT p_order_id AS order_id, v_order_number AS order_number, 'cancelled' AS status;
END$$


-- 3C. Claim Delivery (Rider) — prevents race-condition double claims
DROP PROCEDURE IF EXISTS sp_claim_delivery$$
CREATE PROCEDURE sp_claim_delivery(
  IN p_order_id INT UNSIGNED,
  IN p_rider_id INT UNSIGNED
)
BEGIN
  DECLARE v_rider_active    TINYINT(1) DEFAULT 0;
  DECLARE v_rider_available TINYINT(1) DEFAULT 0;
  DECLARE v_rider_name      VARCHAR(125) DEFAULT '';
  DECLARE v_del_id          INT UNSIGNED DEFAULT NULL;
  DECLARE v_existing_rider  INT UNSIGNED DEFAULT NULL;
  DECLARE v_buyer_id        INT UNSIGNED DEFAULT NULL;
  DECLARE v_order_number    VARCHAR(20) DEFAULT '';
  DECLARE v_order_status    VARCHAR(30) DEFAULT '';
  DECLARE v_not_found       TINYINT(1) DEFAULT 0;

  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_not_found = 1;

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;

  SELECT is_active, is_available, TRIM(CONCAT(first_name, ' ', last_name))
    INTO v_rider_active, v_rider_available, v_rider_name
  FROM users
  WHERE id = p_rider_id AND role_id = 4
  FOR UPDATE;

  IF v_rider_active = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Your rider account is not active.';
  END IF;

  IF v_rider_available = 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Switch your availability to ONLINE before claiming deliveries.';
  END IF;

  SELECT d.id, d.rider_id, o.buyer_id, o.order_number, o.status
    INTO v_del_id, v_existing_rider, v_buyer_id, v_order_number, v_order_status
  FROM deliveries d
  INNER JOIN orders o ON o.id = d.order_id
  WHERE d.order_id = p_order_id
  FOR UPDATE;

  IF v_del_id IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Delivery record does not exist.';
  END IF;

  IF v_order_status = 'cancelled' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cannot claim a cancelled order.';
  END IF;

  IF v_existing_rider IS NOT NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This delivery has already been claimed by another rider.';
  END IF;

  UPDATE deliveries
  SET rider_id = p_rider_id,
      status = 'assigned',
      assigned_at = NOW()
  WHERE id = v_del_id;

  INSERT INTO notifications (user_id, role_id, title, body, link)
  VALUES (
    v_buyer_id,
    3,
    CONCAT('Rider Assigned (', v_order_number, ')'),
    CONCAT(v_rider_name, ' has been assigned to deliver your order.'),
    'pages/users/userTransactions.html'
  );

  COMMIT;

  SELECT p_order_id AS order_id, v_order_number AS order_number, p_rider_id AS rider_id;
END$$


-- 3D. Restock Product (Seller) — safely adds stock with ownership validation
DROP PROCEDURE IF EXISTS sp_restock_product$$
CREATE PROCEDURE sp_restock_product(
  IN p_product_id INT UNSIGNED,
  IN p_seller_id  INT UNSIGNED,
  IN p_add_qty    INT
)
BEGIN
  DECLARE v_owner_id  INT UNSIGNED DEFAULT NULL;
  DECLARE v_prod_name VARCHAR(160) DEFAULT '';
  DECLARE v_new_stock INT UNSIGNED DEFAULT 0;
  DECLARE v_not_found TINYINT(1) DEFAULT 0;

  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_not_found = 1;

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  IF p_add_qty IS NULL OR p_add_qty <= 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Restock quantity must be greater than zero.';
  END IF;

  START TRANSACTION;

  SELECT seller_id, name, stock + p_add_qty
    INTO v_owner_id, v_prod_name, v_new_stock
  FROM products
  WHERE id = p_product_id
    AND deleted_at IS NULL
  FOR UPDATE;

  IF v_owner_id IS NULL THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Product not found.';
  END IF;

  IF v_owner_id <> p_seller_id THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'You can only restock your own products.';
  END IF;

  UPDATE products
  SET stock = v_new_stock,
      is_active = 1
  WHERE id = p_product_id;

  COMMIT;

  SELECT p_product_id AS product_id, v_prod_name AS name, v_new_stock AS stock;
END$$

DELIMITER ;
