<?php
/**
 * ReSell Hub — Seller: my ratings, reviews and trust badge status.
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$user = require_role($pdo, ['seller']);

$stats = seller_stats($pdo, (int) $user['id']);
$badge = seller_badge($stats);

/* rating distribution */
$dist = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
$stmt = $pdo->prepare('SELECT rating, COUNT(*) AS cnt FROM reviews WHERE seller_id = ? GROUP BY rating');
$stmt->execute([(int) $user['id']]);
foreach ($stmt->fetchAll() as $r) $dist[(int) $r['rating']] = (int) $r['cnt'];

$stmt = $pdo->prepare(
    "SELECT r.*, p.title, c.icon, u.name AS customer_name
     FROM reviews r
     JOIN products p ON p.id = r.product_id
     JOIN categories c ON c.id = p.category_id
     JOIN users u ON u.id = r.customer_id
     WHERE r.seller_id = ?
     ORDER BY r.created_at DESC"
);
$stmt->execute([(int) $user['id']]);
$reviews = $stmt->fetchAll();

$page_title = 'My Reviews';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
  <h1>⭐ My Reviews</h1>
  <p class="muted">Customers can rate you after a completed deal — good ratings earn your trust badge.</p>
</div>

<div class="two-col">
  <div class="card side-card">
    <h3>🏅 Trust badge</h3>
    <div class="badge-big"><?= badge_html($badge) ?></div>
    <div class="seller-rating">
      <?= stars_html($stats['avg']) ?>
      <b><?= $stats['reviews'] ? number_format($stats['avg'], 1) : '—' ?> / 5</b>
    </div>
    <ul class="seller-meta">
      <li>🤝 <b><?= (int) $stats['deals'] ?></b> completed deals</li>
      <li>💬 <b><?= (int) $stats['reviews'] ?></b> reviews</li>
    </ul>
    <p class="muted small">🥇 Gold: above 4★ &amp; 10+ deals · 🥈 Silver: 3–4★ &amp; 3+ deals · 🥉 Bronze: below that.</p>
  </div>

  <div class="card side-card">
    <h3>Rating breakdown</h3>
    <?php foreach ([5, 4, 3, 2, 1] as $star): $pct = $stats['reviews'] ? round($dist[$star] * 100 / $stats['reviews']) : 0; ?>
      <div class="dist-row">
        <span class="dist-label"><?= $star ?>★</span>
        <div class="dist-bar"><div class="dist-fill" style="width: <?= $pct ?>%"></div></div>
        <span class="muted small"><?= (int) $dist[$star] ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<?php if (!$reviews): ?>
  <div class="empty-state">
    <div class="big">🌱</div>
    <h2>No reviews yet</h2>
    <p class="muted">Complete your first deal to start collecting ratings and climb from New Seller to Bronze, Silver and Gold.</p>
  </div>
<?php else: ?>
  <div class="notif-list">
    <?php foreach ($reviews as $r): ?>
      <div class="notif-item">
        <span class="notif-icon"><?= e($r['icon']) ?></span>
        <div class="notif-body">
          <p><b><?= e($r['title']) ?></b> — <?= e($r['customer_name']) ?></p>
          <?= stars_html($r['rating']) ?>
          <?php if ($r['comment']): ?><p class="review-text">“<?= e($r['comment']) ?>”</p><?php endif; ?>
          <small class="muted"><?= e(time_ago($r['created_at'])) ?></small>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
