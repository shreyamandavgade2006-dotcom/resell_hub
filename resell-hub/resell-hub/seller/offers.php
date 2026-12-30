<?php
/**
 * ReSell Hub — Seller: view and answer offers (accept / reject).
 * Accepting an offer creates the order at the offered price.
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$user = require_role($pdo, ['seller']);

/* ---------- Accept / Reject ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['accept', 'reject'], true)) {
    $action = $_POST['action'];
    $oid = (int) ($_POST['offer_id'] ?? 0);

    $stmt = $pdo->prepare(
        "SELECT o.*, p.seller_id, p.status AS product_status, p.title, p.price
         FROM offers o JOIN products p ON p.id = o.product_id
         WHERE o.id = ?"
    );
    $stmt->execute([$oid]);
    $offer = $stmt->fetch();

    if (!$offer || (int) $offer['seller_id'] !== (int) $user['id']) {
        flash('error', 'Offer not found.');
    } elseif ($offer['status'] !== 'pending') {
        flash('error', 'This offer was already ' . $offer['status'] . '.');
    } elseif ($action === 'accept' && $offer['product_status'] !== 'approved') {
        flash('error', 'This item is no longer live, so the offer cannot be accepted.');
    } else {
        if ($action === 'accept') {
            /* accepted offer becomes the order price */
            $pdo->prepare('INSERT INTO orders (product_id, customer_id, seller_id, offer_id, final_price) VALUES (?, ?, ?, ?, ?)')
                ->execute([(int) $offer['product_id'], (int) $offer['customer_id'], (int) $user['id'], $oid, $offer['offered_price']]);
            $pdo->prepare("UPDATE offers SET status = 'accepted', responded_at = NOW() WHERE id = ?")->execute([$oid]);
            add_notification($pdo, (int) $offer['customer_id'],
                'Great news! Your offer of ' . money($offer['offered_price']) . ' for “' . $offer['title'] . '” was accepted 🎉',
                'customer/orders.php');
            flash('success', 'Offer accepted — an order request at ' . money($offer['offered_price']) . ' was created for the buyer.');
        } else {
            $pdo->prepare("UPDATE offers SET status = 'rejected', responded_at = NOW() WHERE id = ?")->execute([$oid]);
            add_notification($pdo, (int) $offer['customer_id'],
                'Your offer of ' . money($offer['offered_price']) . ' for “' . $offer['title'] . '” was rejected.',
                'product.php?id=' . (int) $offer['product_id']);
            flash('success', 'Offer rejected. The buyer has been notified.');
        }
    }
    redirect(url('seller/offers.php'));
}

/* ---------- List offers ---------- */
$filter = in_array($_GET['status'] ?? '', ['pending', 'accepted', 'rejected'], true) ? $_GET['status'] : 'pending';
$sql = "SELECT o.*, p.title, p.price, p.image, p.status AS product_status, c.icon, u.name AS customer_name, u.phone AS customer_phone
        FROM offers o
        JOIN products p ON p.id = o.product_id
        JOIN categories c ON c.id = p.category_id
        JOIN users u ON u.id = o.customer_id
        WHERE p.seller_id = ?";
$params = [(int) $user['id']];
if ($filter) { $sql .= " AND o.status = ?"; $params[] = $filter; }
$sql .= " ORDER BY o.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$offers = $stmt->fetchAll();

$page_title = 'Offers';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
  <h1>💬 Offers on my items</h1>
  <p class="muted">Accepting an offer creates an order at the offered price — the buyer is notified instantly.</p>
</div>

<div class="tabs">
  <?php foreach (['pending' => 'Pending', 'accepted' => 'Accepted', 'rejected' => 'Rejected'] as $k => $label): ?>
    <a class="tab<?= $filter === $k ? ' active' : '' ?>" href="?status=<?= $k ?>"><?= $label ?></a>
  <?php endforeach; ?>
</div>

<?php if (!$offers): ?>
  <div class="empty-state">
    <div class="big">🤝</div>
    <h2>No <?= e($filter) ?> offers</h2>
    <p class="muted">When a buyer makes an offer on one of your items, it appears here.</p>
  </div>
<?php else: ?>
  <div class="table-wrap card">
    <table class="table">
      <tr><th>Item</th><th>Buyer</th><th>Offered</th><th>Listed</th><th>Message</th><th>Status</th><th>Received</th><th></th></tr>
      <?php foreach ($offers as $o): ?>
        <tr>
          <td>
            <a class="item-cell" href="<?= url('product.php?id=' . (int) $o['product_id']) ?>">
              <?= product_image_tag($o, 'thumb') ?>
              <span><?= e($o['title']) ?></span>
            </a>
          </td>
          <td><?= e($o['customer_name']) ?><div class="muted small">📞 <?= e($o['customer_phone']) ?></div></td>
          <td><b><?= money($o['offered_price']) ?></b></td>
          <td class="muted"><?= money($o['price']) ?></td>
          <td class="muted small"><?= e($o['message'] ?: '—') ?></td>
          <td><?= status_chip($o['status']) ?></td>
          <td class="muted"><?= e(time_ago($o['created_at'])) ?></td>
          <td class="actions">
            <?php if ($o['status'] === 'pending' && $o['product_status'] === 'approved'): ?>
              <form method="post" data-confirm="Accept this offer of <?= e(money($o['offered_price'])) ?>? An order request will be created.">
                <input type="hidden" name="action" value="accept">
                <input type="hidden" name="offer_id" value="<?= (int) $o['id'] ?>">
                <button class="btn btn-success btn-sm" type="submit">Accept</button>
              </form>
              <form method="post" data-confirm="Reject this offer?">
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="offer_id" value="<?= (int) $o['id'] ?>">
                <button class="btn btn-danger btn-sm" type="submit">Reject</button>
              </form>
            <?php elseif ($o['status'] === 'pending'): ?>
              <span class="muted small">Item not live</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
