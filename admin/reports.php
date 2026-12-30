<?php
/**
 * ReSell Hub — Admin: review reported listings.
 * Dismiss the report, remove the listing, or remove + block the seller.
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$user = require_role($pdo, ['admin']);

/* ---------- POST actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['dismiss', 'remove_listing', 'block_seller'], true)) {
    $action = $_POST['action'];
    $rid = (int) ($_POST['report_id'] ?? 0);

    $stmt = $pdo->prepare(
        "SELECT r.*, p.title, p.seller_id, s.name AS seller_name, s.status AS seller_status
         FROM reports r
         JOIN products p ON p.id = r.product_id
         JOIN users s ON s.id = p.seller_id
         WHERE r.id = ?"
    );
    $stmt->execute([$rid]);
    $report = $stmt->fetch();

    if (!$report || $report['status'] !== 'open') {
        flash('error', 'Report not found or already resolved.');
        redirect(url('admin/reports.php'));
    }

    if ($action === 'dismiss') {
        $pdo->prepare("UPDATE reports SET status = 'resolved', admin_action = 'Dismissed — listing verified' WHERE id = ?")->execute([$rid]);
        flash('success', 'Report dismissed. The listing stays live.');
    } else {
        /* remove the listing (kept in DB as 'removed', hidden everywhere) */
        $pdo->prepare("UPDATE products SET status = 'removed', admin_note = 'Removed after a user report' WHERE id = ?")
            ->execute([(int) $report['product_id']]);
        $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE product_id = ? AND status = 'placed'")
            ->execute([(int) $report['product_id']]);
        $pdo->prepare("UPDATE offers SET status = 'rejected', responded_at = NOW() WHERE product_id = ? AND status = 'pending'")
            ->execute([(int) $report['product_id']]);
        add_notification($pdo, (int) $report['seller_id'],
            'Your listing “' . $report['title'] . '” was removed after review of a user report.', 'seller/products.php');

        if ($action === 'block_seller') {
            $pdo->prepare("UPDATE users SET status = 'blocked' WHERE id = ?")->execute([(int) $report['seller_id']]);
            add_notification($pdo, (int) $report['seller_id'], 'Your account has been blocked by the admin.', 'auth/login.php');
            $pdo->prepare("UPDATE reports SET status = 'resolved', admin_action = ? WHERE id = ?")
                ->execute(['Listing removed — seller blocked (' . $report['seller_name'] . ')', $rid]);
            flash('success', 'Listing removed and seller ' . $report['seller_name'] . ' blocked.');
        } else {
            $pdo->prepare("UPDATE reports SET status = 'resolved', admin_action = 'Listing removed' WHERE id = ?")->execute([$rid]);
            flash('success', 'Listing removed. The seller has been notified.');
        }
    }
    redirect(url('admin/reports.php'));
}

/* ---------- List ---------- */
$rawStatus = $_GET['status'] ?? 'open';
$filter = in_array($rawStatus, ['open', 'resolved'], true) ? $rawStatus : 'open';

$stmt = $pdo->prepare(
    "SELECT r.*, p.title, p.price, p.image, p.status AS product_status, c.icon,
            s.name AS seller_name, s.status AS seller_status,
            rep.name AS reporter_name
     FROM reports r
     JOIN products p ON p.id = r.product_id
     JOIN categories c ON c.id = p.category_id
     JOIN users s ON s.id = p.seller_id
     JOIN users rep ON rep.id = r.customer_id
     WHERE r.status = ?
     ORDER BY r.created_at DESC"
);
$stmt->execute([$filter]);
$reports = $stmt->fetchAll();

$page_title = 'Reports';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
  <h1>🚩 Reported listings</h1>
  <p class="muted">Customers report suspicious listings — you decide what happens.</p>
</div>

<div class="tabs">
  <a class="tab<?= $filter === 'open' ? ' active' : '' ?>" href="?status=open">Open</a>
  <a class="tab<?= $filter === 'resolved' ? ' active' : '' ?>" href="?status=resolved">Resolved</a>
</div>

<?php if (!$reports): ?>
  <div class="empty-state">
    <div class="big">🧘</div>
    <h2>No <?= e($filter) ?> reports</h2>
    <p class="muted">All calm for now.</p>
  </div>
<?php else: ?>
  <?php foreach ($reports as $r): ?>
    <div class="card report-card">
      <div class="report-head">
        <?= product_image_tag($r, 'thumb') ?>
        <div>
          <h3><a href="<?= url('product.php?id=' . (int) $r['product_id']) ?>"><?= e($r['icon'] . ' ' . $r['title']) ?></a>
            <?= money($r['price']) ?> <?= status_chip($r['product_status']) ?></h3>
          <p class="muted small">Reported by <?= e($r['reporter_name']) ?> · <?= e(time_ago($r['created_at'])) ?></p>
        </div>
      </div>
      <p class="report-reason"><b>Reason:</b> <?= e($r['reason']) ?></p>
      <?php if ($r['details']): ?><p class="muted">“<?= e($r['details']) ?>”</p><?php endif; ?>
      <p class="muted small">Seller: <b><?= e($r['seller_name']) ?></b> <?= $r['seller_status'] === 'blocked' ? status_chip('blocked') : '' ?></p>

      <?php if ($r['status'] === 'open'): ?>
        <div class="report-actions">
          <form method="post" data-confirm="Dismiss this report? The listing stays live.">
            <input type="hidden" name="action" value="dismiss">
            <input type="hidden" name="report_id" value="<?= (int) $r['id'] ?>">
            <button class="btn btn-outline btn-sm" type="submit">✔ Dismiss</button>
          </form>
          <form method="post" data-confirm="Remove this listing? The seller will be notified.">
            <input type="hidden" name="action" value="remove_listing">
            <input type="hidden" name="report_id" value="<?= (int) $r['id'] ?>">
            <button class="btn btn-danger btn-sm" type="submit">⛔ Remove listing</button>
          </form>
          <form method="post" data-confirm="Remove the listing AND block the seller <?= e($r['seller_name']) ?>?">
            <input type="hidden" name="action" value="block_seller">
            <input type="hidden" name="report_id" value="<?= (int) $r['id'] ?>">
            <button class="btn btn-danger btn-sm" type="submit">⛔ Remove + block seller</button>
          </form>
        </div>
      <?php else: ?>
        <p class="chip chip-approved">✔ <?= e($r['admin_action'] ?? 'Resolved') ?></p>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
