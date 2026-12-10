<?php
// ===== Public Categories API =====
// GET /src/api/categories.php -> all categories with active product counts
require_once __DIR__ . '/../config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_err('Method not allowed', 405);
}

$pdo = db();
$stmt = $pdo->query(
    'SELECT c.id, c.name, c.slug,
            COUNT(p.id) AS product_count
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.id
       AND p.is_active = 1 AND p.deleted_at IS NULL
     GROUP BY c.id, c.name, c.slug
     ORDER BY c.name ASC'
);

$categories = array_map(fn($r) => [
    'id'            => (int)$r['id'],
    'name'          => $r['name'],
    'slug'          => $r['slug'],
    'product_count' => (int)$r['product_count'],
], $stmt->fetchAll());

json_out(['ok' => true, 'categories' => $categories]);
