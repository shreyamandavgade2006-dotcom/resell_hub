<?php
/**
 * ReSell Hub — Seller: order requests.
 * Confirm Sale (marks item sold + completes the order) or cancel.
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$user = require_role($pdo, ['seller']);

/* ---------- POST actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['confirm_sale', 'cancel_order'], true)) {
    $action = $_POST['action'];
    $oid = (int) ($_POST['order_id'] ?? 0);

    $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? AND seller_id = ? AND status = ?');
    $stmt->execute([$oid, (int) $user['id'], 'placed']);
    $order = $stmt->fetch();

    if (!$order) {
        flash('error', 'Order not found or already handled.');
        redirect(url('seller/orders.php'));
    }

    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
    $stmt->execute([(int) $order['product_id']]);
    $product = $stmt->fetch();

    if ($action === 'confirm_sale') {
        /* complete THIS order, mark product sold, close everything else */
        $pdo->prepare("UPDATE orders SET status = 'completed' WHERE id = ?")->execute([$oid]);
        $pdo->prepare("UPDATE products SET status = 'sold', sold_at = NOW() WHERE id = ?")->execute([(int) $product['id']]);

        $notify = function (string $sql, int $pid, string $msg) use ($pdo) {
            $q = $pdo->prepare($sql);
            $q->execute([$pid]);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $cid) add_notification($pdo, (int) $cid, $msg, 'index.php');
        };

        $q = $pdo->prepare("SELECT customer_id FROM orders WHERE product_id = ? AND status = 'placed'");
        $q->execute([(int) $product['id']]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $cid) {
            if ((int) $cid !== (int) $order['customer_id']) {
                add_notification($pdo, (int) $cid,
                    '“' . $product['title'] . '” was sold to another buyer. Your order request was cancelled.', 'index.php');
            }
        }
        $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE product_id = ? AND status = 'placed'")->execute([(int) $product['id']]);

        $q = $pdo->prepare("SELECT customer_id FROM offers WHERE product_id = ? AND status = 'pending'");
        $q->execute([(int) $product['id']]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $cid) {
            add_notification($pdo, (int) $cid,
                '“' . $product['title'] . '” is no longer available — it was sold.', 'index.php');
        }
        $pdo->prepare("UPDATE offers SET status = 'rejected', responded_at = NOW() WHERE product_id = ? AND status = 'pending'")
            ->execute([(int) $product['id']]);

        add_notification($pdo, (int) $order['customer_id'],
            'Deal completed! You bought “' . $product['title'] . '” for ' . money($order['final_price']) . ' — please rate the seller ⭐',
            'customer/orders.php');
        flash('success', 'Sale confirmed! “' . $product['title'] . '” is now marked as sold.');
    } else {
        $pdo->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?")->execute([$oid]);
        add_notification($pdo, (int) $order['customer_id'],
            'Your order request for “' . $product['title'] . '” was cancelled by the seller.', 'customer/orders.php');
        flash('success', 'Order request cancelled.');
    }
    redirect(url('seller/orders.php'));
}

/* ---------- List ---------- */
$filter = in_array($_GET['status'] ?? '', ['placed', 'completed', 'cancelled'], true) ? $_GET['status'] : '';
$sql = "SELECT o.*, p.title, p.image, c.icon, u.name AS customer_name, u.phone AS customer_phone,
        of.offered_price
        FROM orders o
        JOIN products p ON p.id = o.product_id
        JOIN categories c ON c.id = p.category_id
        JOIN users u ON u.id = o.customer_id
        LEFT JOIN offers of ON of.id = o.offer_id
        WHERE o.seller_id = ?";
$params = [(int) $user['id']];
if ($filter) { $sql .= " AND o.status = ?"; $params[] = $filter; }
$sql .= " ORDER BY o.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$page_title = 'Orders';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
  <h1>📦 Order requests</h1>
  <p class="muted">Meet the buyer, take cash, then confirm the sale — the item gets marked as sold automatically.</p>
</div>

<div class="tabs">
  <?php foreach (['' => 'All', 'placed' => 'Requests pending', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $k => $label): ?>
    <a class="tab<?= $filter === $k ? ' active' : '' ?>" href="?status=<?= $k ?>"><?= $label ?></a>
  <?php endforeach; ?>
</div>

<?php if (!$orders): ?>
  <div class="empty-state">
    <div class="big">📭</div>
    <h2>No orders here</h2>
    <p class="muted">When a buyer requests an item or accepts your price, it shows up here.</p>
  </div>
<?php else: ?>
  <div class="table-wrap card">
    <table class="table">
      <tr><th>#</th><th>Item</th><th>Buyer</th><th>Final price</th><th>Source</th><th>Meeting</th><th>Status</th><th>Placed</th><th></th></tr>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td class="muted">#<?= (int) $o['id'] ?></td>
          <td>
            <a class="item-cell" href="<?= url('product.php?id=' . (int) $o['product_id']) ?>">
              <?= product_image_tag($o, 'thumb') ?>
              <span><?= e($o['title']) ?></span>
            </a>
          </td>
          <td><?= e($o['customer_name']) ?><div class="muted small">📞 <?= e($o['customer_phone']) ?></div></td>
          <td><b><?= money($o['final_price']) ?></b></td>
          <td class="muted"><?= $o['offer_id'] ? 'Offer (' . money($o['offered_price']) . ')' : 'Listed price' ?></td>
          <td class="muted small"><?= e($o['meet_note'] ?: '—') ?></td>
          <td><?= status_chip($o['status']) ?></td>
          <td class="muted"><?= e(time_ago($o['created_at'])) ?></td>
          <td class="actions">
            <?php if ($o['status'] === 'placed'): ?>
              <form method="post" data-confirm="Confirm this sale? The item will be marked as sold and other requests cancelled.">
                <input type="hidden" name="action" value="confirm_sale">
                <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
                <button class="btn btn-success btn-sm" type="submit">✔ Confirm sale</button>
              </form>
              <form method="post" data-confirm="Cancel this order request?">
                <input type="hidden" name="action" value="cancel_order">
                <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
                <button class="btn btn-danger btn-sm" type="submit">Cancel</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
