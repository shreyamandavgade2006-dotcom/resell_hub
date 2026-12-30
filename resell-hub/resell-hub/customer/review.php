<?php
/**
 * ReSell Hub — Customer: rate a seller after a completed deal.
 * Reviews power the Seller Trust Badge (Bronze / Silver / Gold).
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$user = require_role($pdo, ['customer']);

$orderId = (int) ($_GET['order_id'] ?? 0);
$stmt = $pdo->prepare(
    "SELECT o.*, p.title, u.name AS seller_name
     FROM orders o
     JOIN products p ON p.id = o.product_id
     JOIN users u ON u.id = o.seller_id
     WHERE o.id = ? AND o.customer_id = ? AND o.status = 'completed'"
);
$stmt->execute([$orderId, (int) $user['id']]);
$order = $stmt->fetch();

if (!$order) {
    flash('error', 'Order not found or not completed yet.');
    redirect(url('customer/orders.php'));
}

$stmt = $pdo->prepare('SELECT id FROM reviews WHERE order_id = ?');
$stmt->execute([$orderId]);
if ($stmt->fetch()) {
    flash('error', 'You have already rated this deal.');
    redirect(url('customer/orders.php'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rating = (int) ($_POST['rating'] ?? 0);
    $comment = trim($_POST['comment'] ?? '');
    if ($rating < 1 || $rating > 5) {
        flash('error', 'Please choose a rating from 1 to 5 stars.');
    } else {
        $pdo->prepare('INSERT INTO reviews (order_id, product_id, customer_id, seller_id, rating, comment) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$orderId, (int) $order['product_id'], (int) $user['id'], (int) $order['seller_id'], $rating, $comment]);
        add_notification($pdo, (int) $order['seller_id'],
            'You received a ' . $rating . '★ review from ' . $user['name'] . ' for “' . $order['title'] . '”', 'seller/reviews.php');
        flash('success', 'Thanks for rating! Your review helps other buyers trust this seller.');
        redirect(url('customer/orders.php'));
    }
}

$page_title = 'Rate seller';
require __DIR__ . '/../includes/header.php';
?>

<div class="auth-wrap">
  <form class="card form-card" method="post">
    <h1>⭐ Rate your deal</h1>
    <p class="muted">“<?= e($order['title']) ?>” — bought from <b><?= e($order['seller_name']) ?></b> for <?= money($order['final_price']) ?></p>

    <div class="star-picker">
      <?php for ($i = 1; $i <= 5; $i++): ?>
        <label class="star-option">
          <input type="radio" name="rating" value="<?= $i ?>" <?= $i === 5 ? 'checked' : '' ?> required>
          <span><?= str_repeat('★', $i) ?><small><?= ['', 'Poor', 'Okay', 'Good', 'Very good', 'Excellent'][$i] ?></small></span>
        </label>
      <?php endfor; ?>
    </div>

    <label>Comment (optional)
      <textarea name="comment" rows="3" placeholder="How was the item and the meeting?"><?= e($_POST['comment'] ?? '') ?></textarea>
    </label>

    <button class="btn btn-primary btn-block" type="submit">Submit rating</button>
    <a class="btn btn-ghost btn-block" href="<?= url('customer/orders.php') ?>">Back to orders</a>
  </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
