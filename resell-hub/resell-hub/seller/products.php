<?php
/**
 * ReSell Hub — Seller: my listings (add / edit / delete / mark as sold).
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$user = require_role($pdo, ['seller']);

/* ---------- POST actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $pid = (int) ($_POST['product_id'] ?? 0);

    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? AND seller_id = ?');
    $stmt->execute([$pid, (int) $user['id']]);
    $product = $stmt->fetch();

    if (!$product) {
        flash('error', 'Listing not found.');
        redirect(url('seller/products.php'));
    }

    /* Mark as sold (offline sale) — hides item from search, keeps it in history */
    if ($action === 'mark_sold') {
        if ($product['status'] !== 'approved') {
            flash('error', 'Only live listings can be marked as sold.');
        } else {
            $pdo->prepare("UPDATE products SET status = 'sold', sold_at = NOW() WHERE id = ?")->execute([$pid]);

            /* notify buyers with pending offers / order requests on this item */
            foreach (["SELECT customer_id FROM offers WHERE product_id = ? AND status = 'pending'",
                      "SELECT customer_id FROM orders WHERE product_id = ? AND status = 'placed'"] as $sql) {
                $q = $pdo->prepare($sql);
                $q->execute([$pid]);
                foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $cid) {
                    add_notification($pdo, (int) $cid,
                        '“' . $product['title'] . '” is no longer available — the seller marked it as sold.', 'index.php');
                }
            }
            $pdo->prepare("UPDATE offers SET status = 'rejected', responded_at = NOW() WHERE product_id = ? AND status = 'pending'")->execute([$pid]);
            $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE product_id = ? AND status = 'placed'")->execute([$pid]);

            flash('success', '“' . $product['title'] . '” marked as sold. It is now hidden from search but stays in your history.');
        }
        redirect(url('seller/products.php'));
    }

    /* Delete listing */
    if ($action === 'delete') {
        if (!empty($product['image']) && is_file(UPLOAD_PATH . '/' . $product['image'])) {
            unlink(UPLOAD_PATH . '/' . $product['image']);
        }
        $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$pid]);
        flash('success', 'Listing deleted.');
        redirect(url('seller/products.php'));
    }
}

/* ---------- Listings ---------- */
$filter = in_array($_GET['status'] ?? '', ['pending', 'approved', 'rejected', 'sold'], true) ? $_GET['status'] : '';
$sql = "SELECT p.*, c.name AS category_name, c.icon,
        (SELECT COUNT(*) FROM offers o WHERE o.product_id = p.id AND o.status = 'pending') AS pending_offers
        FROM products p JOIN categories c ON c.id = p.category_id
        WHERE p.seller_id = ?";
$params = [(int) $user['id']];
if ($filter) { $sql .= " AND p.status = ?"; $params[] = $filter; }
$sql .= ' ORDER BY p.created_at DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

$page_title = 'My Listings';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
  <h1>🗂️ My Listings</h1>
  <a class="btn btn-primary" href="<?= url('seller/product-form.php') ?>">➕ Add new listing</a>
</div>

<div class="tabs">
  <?php foreach (['' => 'All', 'pending' => 'Pending review', 'approved' => 'Live', 'rejected' => 'Rejected', 'sold' => 'Sold'] as $k => $label): ?>
    <a class="tab<?= $filter === $k ? ' active' : '' ?>" href="?status=<?= $k ?>"><?= $label ?></a>
  <?php endforeach; ?>
</div>

<?php if (!$products): ?>
  <div class="empty-state">
    <div class="big">📦</div>
    <h2>No listings here yet</h2>
    <p class="muted">Add your first used item — the admin reviews it before it goes live.</p>
    <a class="btn btn-primary" href="<?= url('seller/product-form.php') ?>">➕ Add new listing</a>
  </div>
<?php else: ?>
  <div class="table-wrap card">
    <table class="table">
      <tr><th>Item</th><th>Category</th><th>Price</th><th>Condition</th><th>Status</th><th>Offers</th><th>Added</th><th></th></tr>
      <?php foreach ($products as $p): ?>
        <tr>
          <td>
            <a class="item-cell" href="<?= url('product.php?id=' . (int) $p['id']) ?>">
              <?= product_image_tag($p, 'thumb') ?>
              <span><?= e($p['title']) ?></span>
            </a>
            <?php if ($p['status'] === 'rejected' && $p['admin_note']): ?>
              <div class="muted small">❗ <?= e($p['admin_note']) ?></div>
            <?php endif; ?>
          </td>
          <td><?= e($p['icon'] . ' ' . $p['category_name']) ?></td>
          <td><b><?= money($p['price']) ?></b></td>
          <td><?= e(condition_label($p['item_condition'])) ?></td>
          <td><?= status_chip($p['status']) ?></td>
          <td><?= (int) $p['pending_offers'] ?: '—' ?></td>
          <td class="muted"><?= e(time_ago($p['created_at'])) ?></td>
          <td class="actions">
            <a class="btn btn-outline btn-sm" href="<?= url('seller/product-form.php?id=' . (int) $p['id']) ?>">Edit</a>
            <?php if ($p['status'] === 'approved'): ?>
              <form method="post" data-confirm="Mark “<?= e($p['title']) ?>” as sold? Pending offers and order requests will be cancelled.">
                <input type="hidden" name="action" value="mark_sold">
                <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
                <button class="btn btn-success btn-sm" type="submit">Mark sold</button>
              </form>
            <?php endif; ?>
            <form method="post" data-confirm="Delete “<?= e($p['title']) ?>” permanently? This cannot be undone.">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
              <button class="btn btn-danger btn-sm" type="submit">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
