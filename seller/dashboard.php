<?php
/**
 * ReSell Hub — Seller dashboard: stats, badge, recent offers and orders.
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$user = require_role($pdo, ['seller']);

$stats = seller_stats($pdo, (int) $user['id']);
$badge = seller_badge($stats);

$count = function (string $sql) use ($pdo, $user) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute([(int) $user['id']]);
    return (int) $stmt->fetchColumn();
};

$live    = $count("SELECT COUNT(*) FROM products WHERE seller_id = ? AND status = 'approved'");
$pending = $count("SELECT COUNT(*) FROM products WHERE seller_id = ? AND status = 'pending'");
$sold    = $count("SELECT COUNT(*) FROM products WHERE seller_id = ? AND status = 'sold'");
$offers  = $count("SELECT COUNT(*) FROM offers o JOIN products p ON p.id = o.product_id
                   WHERE p.seller_id = ? AND o.status = 'pending' AND p.status = 'approved'");
$orders  = $count("SELECT COUNT(*) FROM orders WHERE seller_id = ? AND status = 'placed'");

$stmt = $pdo->prepare(
    "SELECT o.*, p.title, p.image, c.icon, u.name AS customer_name
     FROM offers o
     JOIN products p ON p.id = o.product_id
     JOIN categories c ON c.id = p.category_id
     JOIN users u ON u.id = o.customer_id
     WHERE p.seller_id = ? AND o.status = 'pending' AND p.status = 'approved'
     ORDER BY o.created_at DESC LIMIT 5"
);
$stmt->execute([(int) $user['id']]);
$recentOffers = $stmt->fetchAll();

$page_title = 'Seller Dashboard';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
  <h1>Hi <?= e($user['name']) ?> 👋</h1>
  <p class="muted">Here is how your shop is doing.</p>
</div>

<div class="stat-grid">
  <div class="card stat-card"><span class="stat-num"><?= $live ?></span>Live listings</div>
  <div class="card stat-card"><span class="stat-num"><?= $pending ?></span>Awaiting approval</div>
  <div class="card stat-card"><span class="stat-num"><?= $offers ?></span>New offers</div>
  <div class="card stat-card"><span class="stat-num"><?= $orders ?></span>Order requests</div>
  <div class="card stat-card"><span class="stat-num"><?= $sold ?></span>Items sold</div>
</div>

<div class="two-col">
  <div class="card side-card">
    <h3>🏅 Your trust badge</h3>
    <div class="badge-big"><?= badge_html($badge) ?></div>
    <?= stars_html($stats['avg']) ?>
    <span><b><?= $stats['reviews'] ? number_format($stats['avg'], 1) : '—' ?> / 5</b> from <?= (int) $stats['reviews'] ?> reviews</span>
    <p class="muted small"><?= (int) $stats['deals'] ?> completed deals. Gold = 4★+ &amp; 10 deals · Silver = 3★+ &amp; 3 deals · Bronze = below that.</p>
    <a class="btn btn-outline btn-sm" href="<?= url('seller/reviews.php') ?>">See all reviews</a>
  </div>

  <div class="card side-card">
    <h3>⚡ Quick actions</h3>
    <a class="btn btn-primary btn-block" href="<?= url('seller/product-form.php') ?>">➕ Add a new listing</a>
    <a class="btn btn-outline btn-block" href="<?= url('seller/offers.php') ?>">💬 Answer offers (<?= $offers ?>)</a>
    <a class="btn btn-outline btn-block" href="<?= url('seller/orders.php') ?>">📦 Handle orders (<?= $orders ?>)</a>
  </div>
</div>

<?php if ($recentOffers): ?>
<div class="card">
  <h3>💬 Latest offers waiting for you</h3>
  <div class="table-wrap">
    <table class="table">
      <tr><th>Item</th><th>Buyer</th><th>Offered</th><th>Received</th><th></th></tr>
      <?php foreach ($recentOffers as $o): ?>
        <tr>
          <td><a href="<?= url('product.php?id=' . (int) $o['product_id']) ?>"><?= e($o['icon'] . ' ' . $o['title']) ?></a></td>
          <td><?= e($o['customer_name']) ?></td>
          <td><b><?= money($o['offered_price']) ?></b> <span class="muted">(listed <?= money($o['price']) ?>)</span></td>
          <td class="muted"><?= e(time_ago($o['created_at'])) ?></td>
          <td><a class="btn btn-primary btn-sm" href="<?= url('seller/offers.php') ?>">Review</a></td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
