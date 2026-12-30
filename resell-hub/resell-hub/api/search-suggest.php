<?php
/**
 * ReSell Hub — Live search suggestions (JSON API).
 * Called by assets/js/main.js as the customer types in the search box.
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();

header('Content-Type: application/json; charset=utf-8');

$q = trim($_GET['q'] ?? '');
if (str_len($q) < 2) {
    echo json_encode([]);
    exit;
}

$like = '%' . $q . '%';
$stmt = $pdo->prepare(
    "SELECT p.id, p.title, p.price, p.city, p.item_condition, p.image, c.icon
     FROM products p
     JOIN categories c ON c.id = p.category_id
     JOIN users u ON u.id = p.seller_id AND u.status = 'active'
     WHERE p.status = 'approved' AND (p.title LIKE ? OR p.description LIKE ?)
     ORDER BY p.created_at DESC
     LIMIT 6"
);
$stmt->execute([$like, $like]);

$items = [];
foreach ($stmt->fetchAll() as $row) {
    $items[] = [
        'id'       => (int) $row['id'],
        'title'    => $row['title'],
        'price'    => money($row['price']),
        'city'     => $row['city'],
        'image'    => $row['image'] && is_file(UPLOAD_PATH . '/' . $row['image'])
                        ? url('uploads/' . rawurlencode($row['image'])) : null,
        'icon'     => $row['icon'],
        'url'      => url('product.php?id=' . (int) $row['id']),
    ];
}
echo json_encode($items);
