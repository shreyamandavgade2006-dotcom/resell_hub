<?php
/**
 * ReSell Hub — Admin: all orders in the marketplace.
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$user = require_role($pdo, ['admin']);

$filter = in_array($_GET['status'] ?? '', ['placed', 'completed', 'cancelled'], true) ? $_GET['status'] : '';

$sql = "SELECT o.*, p.title, p.image, c.icon,
        buyer.name AS customer_name, seller.name AS seller_name, of.offered_price,
        (SELECT rating FROM reviews r WHERE r.order_id = o.id) AS rating
        FROM orders o
        JOIN products p ON p.id = o.product_id
        JOIN categories c ON c.id = p.category_id
        JOIN users buyer ON buyer.id = o.customer_id
        JOIN users seller ON seller.id = o.seller_id
        LEFT JOIN offers of ON of.id = o.offer_id";
$params = [];
if ($filter) { $sql .= " WHERE o.status = ?"; $params[] = $filter; }
$sql .= " ORDER BY o.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$page_title = 'All Orders';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
  <h1>📦 All orders</h1>
  <p class="muted">Every order request and completed deal on ReSell Hub.</p>
</div>

<div class="tabs">
  <?php foreach (['' => 'All', 'placed' => 'Requests pending', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $k => $label): ?>
    <a class="tab<?= $filter === $k ? ' active' : '' ?>" href="?status=<?= $k ?>"><?= $label ?></a>
  <?php endforeach; ?>
</div>

<?php if (!$orders): ?>
  <div class="empty-state"><div class="big">📭</div><h2>No orders</h2></div>
<?php else: ?>
  <div class="table-wrap card">
    <table class="table">
      <tr><th>#</th><th>Item</th><th>Buyer</th><th>Seller</th><th>Final price</th><th>Source</th><th>Status</th><th>Rating</th><th>Date</th></tr>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td class="muted">#<?= (int) $o['id'] ?></td>
          <td>
            <a class="item-cell" href="<?= url('product.php?id=' . (int) $o['product_id']) ?>">
              <?= product_image_tag($o, 'thumb') ?>
              <span><?= e($o['title']) ?></span>
            </a>
          </td>
          <td><?= e($o['customer_name']) ?></td>
          <td><?= e($o['seller_name']) ?></td>
          <td><b><?= money($o['final_price']) ?></b></td>
          <td class="muted"><?= $o['offer_id'] ? 'Offer (' . money($o['offered_price']) . ')' : 'Listed price' ?></td>
          <td><?= status_chip($o['status']) ?></td>
          <td><?= $o['rating'] ? stars_html($o['rating']) : '<span class="muted">—</span>' ?></td>
          <td class="muted"><?= e(date('d M Y', strtotime($o['created_at']))) ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
