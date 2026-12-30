<?php
/**
 * ReSell Hub — Customer: Wishlist with price-drop alerts.
 * (Alerts arrive on the notification bell when a seller lowers the price.)
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$user = require_role($pdo, ['customer']);

/* Remove from wishlist */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_wishlist') {
    $pid = (int) ($_POST['product_id'] ?? 0);
    $pdo->prepare('DELETE FROM wishlist WHERE customer_id = ? AND product_id = ?')
        ->execute([(int) $user['id'], $pid]);
    flash('success', 'Removed from wishlist.');
    redirect(url('customer/wishlist.php'));
}

$stmt = $pdo->prepare(
    "SELECT p.*, c.name AS category_name, c.icon, u.name AS seller_name
     FROM wishlist w
     JOIN products p ON p.id = w.product_id
     JOIN categories c ON c.id = p.category_id
     JOIN users u ON u.id = p.seller_id
     WHERE w.customer_id = ?
     ORDER BY w.created_at DESC"
);
$stmt->execute([(int) $user['id']]);
$items = $stmt->fetchAll();

$page_title = 'My Wishlist';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
  <h1>❤️ My Wishlist</h1>
  <p class="muted">If a seller drops the price of any item here, you get a bell alert 🔔 automatically.</p>
</div>

<?php if (!$items): ?>
  <div class="empty-state">
    <div class="big">💭</div>
    <h2>Your wishlist is empty</h2>
    <p class="muted">Browse the marketplace and tap the ♡ on items you like.</p>
    <a class="btn btn-primary" href="<?= url('index.php') ?>">Browse items</a>
  </div>
<?php else: ?>
  <div class="product-grid">
    <?php foreach ($items as $p): $fp = fair_price($pdo, $p); ?>
      <article class="product-card">
        <div class="card-media">
          <a href="<?= url('product.php?id=' . (int) $p['id']) ?>"><?= product_image_tag($p, 'card-img') ?></a>
          <?php if ($p['status'] !== 'approved'): ?><div class="sold-mini"><?= e(strtoupper($p['status'])) ?></div><?php endif; ?>
          <form method="post" class="heart-form">
            <input type="hidden" name="action" value="toggle_wishlist">
            <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
            <button type="submit" class="heart-btn active" title="Remove from wishlist">❤</button>
          </form>
        </div>
        <div class="card-body">
          <div class="card-top">
            <span class="chip chip-cat"><?= e($p['icon'] . ' ' . $p['category_name']) ?></span>
            <?php if ($fp['key']): ?><span class="chip <?= $fp['class'] ?>"><?= e($fp['label']) ?></span><?php endif; ?>
          </div>
          <h3><a href="<?= url('product.php?id=' . (int) $p['id']) ?>"><?= e($p['title']) ?></a></h3>
          <div class="card-price"><?= money($p['price']) ?></div>
          <div class="card-meta">📍 <?= e($p['city']) ?> · by <?= e($p['seller_name']) ?></div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
