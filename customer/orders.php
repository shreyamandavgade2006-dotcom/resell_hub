<?php
/**
 * ReSell Hub — Customer: order history.
 * Cancel a pending request, or rate the seller after a completed deal.
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$user = require_role($pdo, ['customer']);

/* Cancel my pending order request */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel_order') {
    $oid = (int) ($_POST['order_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT o.*, p.title FROM orders o JOIN products p ON p.id = o.product_id
                           WHERE o.id = ? AND o.customer_id = ? AND o.status = 'placed'");
    $stmt->execute([$oid, (int) $user['id']]);
    if ($order = $stmt->fetch()) {
        $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?")->execute([$oid]);
        add_notification($pdo, (int) $order['seller_id'],
            $user['name'] . ' cancelled their order request for “' . $order['title'] . '”', 'seller/orders.php');
        flash('success', 'Order request cancelled.');
    } else {
        flash('error', 'Order not found or it can no longer be cancelled.');
    }
    redirect(url('customer/orders.php'));
}

$stmt = $pdo->prepare(
    "SELECT o.*, p.title, p.image, p.id AS product_id, c.icon,
            u.name AS seller_name, u.id AS seller_id,
            (SELECT COUNT(*) FROM reviews r WHERE r.order_id = o.id) AS reviewed,
            of.offered_price
     FROM orders o
     JOIN products p ON p.id = o.product_id
     JOIN categories c ON c.id = p.category_id
     JOIN users u ON u.id = o.seller_id
     LEFT JOIN offers of ON of.id = o.offer_id
     WHERE o.customer_id = ?
     ORDER BY o.created_at DESC"
);
$stmt->execute([(int) $user['id']]);
$orders = $stmt->fetchAll();

$page_title = 'My Orders';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
  <h1>📦 My Orders</h1>
  <p class="muted">Order requests, completed deals and your reviews. Payment happens in person (cash on meet).</p>
</div>

<?php if (!$orders): ?>
  <div class="empty-state">
    <div class="big">🛍️</div>
    <h2>No orders yet</h2>
    <p class="muted">When you request an item or your offer is accepted, it shows up here.</p>
    <a class="btn btn-primary" href="<?= url('index.php') ?>">Browse items</a>
  </div>
<?php else: ?>
  <div class="table-wrap card">
    <table class="table">
      <tr><th>Item</th><th>Seller</th><th>Final price</th><th>Source</th><th>Status</th><th>Placed</th><th></th></tr>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td>
            <a class="item-cell" href="<?= url('product.php?id=' . (int) $o['product_id']) ?>">
              <?= product_image_tag($o, 'thumb') ?>
              <span><?= e($o['title']) ?></span>
            </a>
            <?php if ($o['meet_note']): ?><div class="muted small">📍 <?= e($o['meet_note']) ?></div><?php endif; ?>
          </td>
          <td><?= e($o['seller_name']) ?></td>
          <td><b><?= money($o['final_price']) ?></b></td>
          <td class="muted"><?= $o['offer_id'] ? 'Offer accepted (' . money($o['offered_price']) . ')' : 'Listed price' ?></td>
          <td><?= status_chip($o['status']) ?></td>
          <td class="muted"><?= e(time_ago($o['created_at'])) ?></td>
          <td class="actions">
            <?php if ($o['status'] === 'placed'): ?>
              <form method="post" data-confirm="Cancel this order request?">
                <input type="hidden" name="action" value="cancel_order">
                <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
                <button class="btn btn-danger btn-sm" type="submit">Cancel</button>
              </form>
            <?php elseif ($o['status'] === 'completed' && !(int) $o['reviewed']): ?>
              <a class="btn btn-primary btn-sm" href="<?= url('customer/review.php?order_id=' . (int) $o['id']) ?>">⭐ Rate seller</a>
            <?php elseif ($o['status'] === 'completed'): ?>
              <span class="muted small">Reviewed ✔</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
