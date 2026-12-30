<?php
/**
 * ReSell Hub — Admin: approve / reject / delete listings.
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$user = require_role($pdo, ['admin']);

/* ---------- POST actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['approve', 'reject', 'delete'], true)) {
    $action = $_POST['action'];
    $pid = (int) ($_POST['product_id'] ?? 0);

    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
    $stmt->execute([$pid]);
    $product = $stmt->fetch();

    if (!$product) {
        flash('error', 'Listing not found.');
        redirect(url('admin/listings.php'));
    }

    if ($action === 'approve') {
        if ($product['status'] === 'sold' || $product['status'] === 'removed') {
            flash('error', 'Sold / removed listings cannot be approved again.');
        } else {
            $pdo->prepare("UPDATE products SET status = 'approved', admin_note = NULL WHERE id = ?")->execute([$pid]);
            add_notification($pdo, (int) $product['seller_id'],
                'Your listing “' . $product['title'] . '” was approved and is now live 🎉', 'seller/products.php');
            flash('success', 'Listing approved — the seller has been notified.');
        }
    } elseif ($action === 'reject') {
        if ($product['status'] === 'sold') {
            flash('error', 'Sold listings cannot be rejected.');
        } else {
            $reason = trim($_POST['reason'] ?? '') ?: 'No reason given.';
            $pdo->prepare("UPDATE products SET status = 'rejected', admin_note = ? WHERE id = ?")->execute([$reason, $pid]);
            add_notification($pdo, (int) $product['seller_id'],
                'Your listing “' . $product['title'] . '” was rejected: ' . $reason, 'seller/product-form.php?id=' . $pid);
            flash('success', 'Listing rejected — the seller has been notified with your reason.');
        }
    } else { /* delete */
        if (!empty($product['image']) && is_file(UPLOAD_PATH . '/' . $product['image'])) {
            unlink(UPLOAD_PATH . '/' . $product['image']);
        }
        $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$pid]);
        add_notification($pdo, (int) $product['seller_id'],
            'Your listing “' . $product['title'] . '” was removed by the admin.', 'seller/products.php');
        flash('success', 'Listing permanently deleted.');
    }
    redirect(url('admin/listings.php') . (!empty($_POST['back_status']) ? '?status=' . urlencode($_POST['back_status']) : ''));
}

/* ---------- List ---------- */
$rawStatus = $_GET['status'] ?? 'pending';
$filter = in_array($rawStatus, ['pending', 'approved', 'rejected', 'sold', 'removed'], true) ? $rawStatus : 'pending';

$stmt = $pdo->prepare(
    "SELECT p.*, c.name AS category_name, c.icon, u.name AS seller_name, u.city AS seller_city, u.status AS seller_status
     FROM products p
     JOIN categories c ON c.id = p.category_id
     JOIN users u ON u.id = p.seller_id
     WHERE p.status = ?
     ORDER BY p.created_at DESC"
);
$stmt->execute([$filter]);
$products = $stmt->fetchAll();

$page_title = 'Listings';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
  <h1>🗂️ Listing moderation</h1>
  <p class="muted">Every listing waits for your approval before buyers can see it.</p>
</div>

<div class="tabs">
  <?php foreach (['pending' => '⏳ Pending', 'approved' => '🟢 Live', 'rejected' => '🔴 Rejected', 'sold' => '🟦 Sold', 'removed' => '⛔ Removed'] as $k => $label): ?>
    <a class="tab<?= $filter === $k ? ' active' : '' ?>" href="?status=<?= $k ?>"><?= $label ?></a>
  <?php endforeach; ?>
</div>

<?php if (!$products): ?>
  <div class="empty-state">
    <div class="big">✅</div>
    <h2>Nothing here</h2>
    <p class="muted">No listings with status “<?= e($filter) ?>”.</p>
  </div>
<?php else: ?>
  <div class="table-wrap card">
    <table class="table">
      <tr><th>Item</th><th>Seller</th><th>Category</th><th>Price</th><th>Condition</th><th>City</th><th>Submitted</th><th></th></tr>
      <?php foreach ($products as $p): ?>
        <tr>
          <td>
            <a class="item-cell" href="<?= url('product.php?id=' . (int) $p['id']) ?>">
              <?= product_image_tag($p, 'thumb') ?>
              <span><?= e($p['title']) ?></span>
            </a>
            <?php if ($p['admin_note']): ?><div class="muted small">❗ <?= e($p['admin_note']) ?></div><?php endif; ?>
          </td>
          <td><?= e($p['seller_name']) ?> <?= $p['seller_status'] === 'blocked' ? status_chip('blocked') : '' ?></td>
          <td><?= e($p['icon'] . ' ' . $p['category_name']) ?></td>
          <td><b><?= money($p['price']) ?></b></td>
          <td><?= e(condition_label($p['item_condition'])) ?></td>
          <td><?= e($p['city']) ?></td>
          <td class="muted"><?= e(time_ago($p['created_at'])) ?></td>
          <td class="actions">
            <?php if (!in_array($p['status'], ['sold', 'removed'], true)): ?>
              <?php if ($p['status'] !== 'approved'): ?>
                <form method="post">
                  <input type="hidden" name="action" value="approve">
                  <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                  <input type="hidden" name="back_status" value="<?= e($filter) ?>">
                  <button class="btn btn-success btn-sm" type="submit">✔ Approve</button>
                </form>
              <?php endif; ?>
              <?php if (in_array($p['status'], ['pending', 'approved'], true)): ?>
                <details class="reject-details">
                  <summary class="btn btn-danger btn-sm">✘ Reject</summary>
                  <form method="post" class="reject-form">
                    <input type="hidden" name="action" value="reject">
                    <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                    <input type="hidden" name="back_status" value="<?= e($filter) ?>">
                    <input type="text" name="reason" placeholder="Reason shown to seller…" required>
                    <button class="btn btn-danger btn-sm" type="submit">Send rejection</button>
                  </form>
                </details>
              <?php endif; ?>
            <?php endif; ?>
            <form method="post" data-confirm="Permanently delete “<?= e($p['title']) ?>”?">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
              <input type="hidden" name="back_status" value="<?= e($filter) ?>">
              <button class="btn btn-ghost btn-sm" type="submit">🗑</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
