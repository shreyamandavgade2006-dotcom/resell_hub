<?php
/**
 * ReSell Hub — Product detail page.
 * Fair Price Guide, condition checklist, Make an Offer, wishlist,
 * order request and Report Fake Listing — all in one place.
 */
require_once __DIR__ . '/includes/auth.php';
$pdo = db();
$user = current_user($pdo);

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    "SELECT p.*, c.name AS category_name, c.icon,
            u.id AS seller_id, u.name AS seller_name, u.city AS seller_city,
            u.created_at AS seller_since, u.status AS seller_status, u.phone AS seller_phone
     FROM products p
     JOIN categories c ON c.id = p.category_id
     JOIN users u ON u.id = p.seller_id
     WHERE p.id = ?"
);
$stmt->execute([$id]);
$product = $stmt->fetch();

if (!$product) {
    $page_title = 'Item not found';
    require __DIR__ . '/includes/header.php';
    echo '<div class="empty-state"><div class="big">🕳️</div><h2>Item not found</h2><p class="muted">This listing does not exist.</p><a class="btn btn-primary" href="' . url('index.php') . '">Back to marketplace</a></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$isOwner  = $user && (int) $user['id'] === (int) $product['seller_id'];
$isAdmin  = $user && $user['role'] === 'admin';
$visible  = in_array($product['status'], ['approved', 'sold'], true) && $product['seller_status'] === 'active';

if (!$visible && !$isOwner && !$isAdmin) {
    $page_title = 'Not available';
    require __DIR__ . '/includes/header.php';
    echo '<div class="empty-state"><div class="big">🙈</div><h2>This item is not available</h2><p class="muted">The listing is not live right now.</p><a class="btn btn-primary" href="' . url('index.php') . '">Back to marketplace</a></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$back = 'product.php?id=' . $id;

/* ================= POST actions ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $isCustomer = $user && $user['role'] === 'customer';

    /* --- wishlist toggle --- */
    if ($action === 'toggle_wishlist') {
        if (!$isCustomer) { flash('error', 'Only customer accounts can use the wishlist.'); redirect(url($back)); }
        $stmt = $pdo->prepare('SELECT id FROM wishlist WHERE customer_id = ? AND product_id = ?');
        $stmt->execute([(int) $user['id'], $id]);
        if ($stmt->fetch()) {
            $pdo->prepare('DELETE FROM wishlist WHERE customer_id = ? AND product_id = ?')->execute([(int) $user['id'], $id]);
            flash('success', 'Removed from wishlist.');
        } else {
            $pdo->prepare('INSERT INTO wishlist (customer_id, product_id) VALUES (?, ?)')->execute([(int) $user['id'], $id]);
            flash('success', 'Added to wishlist — you will get an alert if the price drops.');
        }
        redirect(url($back));
    }

    /* --- make an offer --- */
    if ($action === 'make_offer') {
        $price = (float) ($_POST['offered_price'] ?? 0);
        $message = trim($_POST['message'] ?? '');
        if (!$isCustomer)                        flash('error', 'Only customer accounts can make offers.');
        elseif ($isOwner)                        flash('error', 'You cannot offer on your own item.');
        elseif ($product['status'] !== 'approved') flash('error', 'Offers are only possible on live items.');
        elseif ($price <= 0 || $price >= (float) $product['price']) flash('error', 'Offer must be more than ₹0 and less than the listed price of ' . money($product['price']) . '.');
        else {
            $stmt = $pdo->prepare("SELECT id FROM offers WHERE product_id = ? AND customer_id = ? AND status = 'pending'");
            $stmt->execute([$id, (int) $user['id']]);
            if ($existing = $stmt->fetch()) {
                $pdo->prepare('UPDATE offers SET offered_price = ?, message = ?, created_at = NOW() WHERE id = ?')
                    ->execute([$price, $message, (int) $existing['id']]);
            } else {
                $pdo->prepare('INSERT INTO offers (product_id, customer_id, offered_price, message) VALUES (?, ?, ?, ?)')
                    ->execute([$id, (int) $user['id'], $price, $message]);
            }
            add_notification($pdo, (int) $product['seller_id'],
                'New offer of ' . money($price) . ' received from ' . $user['name'] . ' for “' . $product['title'] . '”',
                'seller/offers.php');
            flash('success', 'Offer of ' . money($price) . ' sent! The seller will accept or reject it.');
        }
        redirect(url($back));
    }

    /* --- place order request (cash on meet) --- */
    if ($action === 'place_order') {
        if (!$isCustomer)                        flash('error', 'Only customer accounts can place order requests.');
        elseif ($isOwner)                        flash('error', 'You cannot order your own item.');
        elseif ($product['status'] !== 'approved') flash('error', 'This item is not available for order.');
        else {
            $stmt = $pdo->prepare("SELECT id FROM orders WHERE product_id = ? AND customer_id = ? AND status = 'placed'");
            $stmt->execute([$id, (int) $user['id']]);
            if ($stmt->fetch()) {
                flash('error', 'You already have a pending order request for this item.');
            } else {
                $meet = trim($_POST['meet_note'] ?? '');
                $pdo->prepare('INSERT INTO orders (product_id, customer_id, seller_id, final_price, meet_note) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$id, (int) $user['id'], (int) $product['seller_id'], $product['price'], $meet]);
                add_notification($pdo, (int) $product['seller_id'],
                    'New order request from ' . $user['name'] . ' for “' . $product['title'] . '” at ' . money($product['price']),
                    'seller/orders.php');
                flash('success', 'Order request sent! Contact the seller to meet and pay in cash.');
            }
        }
        redirect(url($back));
    }

    /* --- report fake listing --- */
    if ($action === 'report') {
        $reason  = trim($_POST['reason'] ?? '');
        $details = trim($_POST['details'] ?? '');
        if (!$isCustomer)  flash('error', 'Only customer accounts can report listings.');
        elseif ($reason === '') flash('error', 'Please choose a reason for the report.');
        else {
            $pdo->prepare('INSERT INTO reports (product_id, customer_id, reason, details) VALUES (?, ?, ?, ?)')
                ->execute([$id, (int) $user['id'], $reason, $details]);
            notify_admins($pdo, 'New report on “' . $product['title'] . '”: ' . $reason, 'admin/reports.php');
            flash('success', 'Thanks! Your report has been sent to the admin for review.');
        }
        redirect(url($back));
    }
}

/* ================= Data for the view ================= */
$stmt = $pdo->prepare('SELECT * FROM product_checklist WHERE product_id = ?');
$stmt->execute([$id]);
$checklist = $stmt->fetch() ?: array_fill_keys(array_keys(checklist_items()), 0);

$sellerStats = seller_stats($pdo, (int) $product['seller_id']);
$badge = seller_badge($sellerStats);
$fp = fair_price($pdo, $product);

$myOffer = null;
$myOrder = null;
$inWish = false;
if ($user && $user['role'] === 'customer') {
    $stmt = $pdo->prepare("SELECT * FROM offers WHERE product_id = ? AND customer_id = ? AND status = 'pending'");
    $stmt->execute([$id, (int) $user['id']]);
    $myOffer = $stmt->fetch();

    $stmt = $pdo->prepare("SELECT * FROM orders WHERE product_id = ? AND customer_id = ? ORDER BY created_at DESC LIMIT 1");
    $stmt->execute([$id, (int) $user['id']]);
    $myOrder = $stmt->fetch();

    $stmt = $pdo->prepare('SELECT id FROM wishlist WHERE customer_id = ? AND product_id = ?');
    $stmt->execute([(int) $user['id'], $id]);
    $inWish = (bool) $stmt->fetch();
}

$recentReviews = $pdo->prepare(
    "SELECT r.rating, r.comment, r.created_at, u.name AS customer_name
     FROM reviews r JOIN users u ON u.id = r.customer_id
     WHERE r.seller_id = ? ORDER BY r.created_at DESC LIMIT 3"
);
$recentReviews->execute([(int) $product['seller_id']]);
$recentReviews = $recentReviews->fetchAll();

$page_title = $product['title'];
require __DIR__ . '/includes/header.php';
?>

<?php if (!$visible && $isOwner): ?>
  <div class="flash flash-pending">👀 This listing is <b><?= e($product['status']) ?></b> — only you and the admin can see it.
    <?php if ($product['status'] === 'rejected' && $product['admin_note']): ?> Reason: <?= e($product['admin_note']) ?><?php endif; ?>
  </div>
<?php endif; ?>

<div class="product-layout">
  <div class="product-main card">
    <div class="product-media">
      <?= product_image_tag($product, 'product-img') ?>
      <?php if ($product['status'] === 'sold'): ?>
        <div class="sold-banner">✔ SOLD — congratulations to the buyer!</div>
      <?php endif; ?>
    </div>

    <div class="product-info">
      <div class="card-top">
        <span class="chip chip-cat"><?= e($product['icon'] . ' ' . $product['category_name']) ?></span>
        <span class="chip chip-neutral"><?= e(condition_label($product['item_condition'])) ?></span>
        <?= status_chip($product['status']) ?>
      </div>

      <h1 class="product-title"><?= e($product['title']) ?></h1>
      <div class="muted">📍 <?= e($product['city']) ?> · listed <?= e(time_ago($product['created_at'])) ?></div>

      <div class="price-row">
        <div class="big-price"><?= money($product['price']) ?></div>
        <span class="chip <?= $fp['class'] ?> chip-lg"><?= e($fp['label']) ?></span>
      </div>

      <!-- Fair Price Guide : one SQL AVG() over same category + condition -->
      <div class="fair-price-box">
        <h3>⚖️ Fair Price Guide</h3>
        <?php if ($fp['avg'] !== null): ?>
          <p>Average price for <b><?= e($product['category_name']) ?></b> in <b><?= e(condition_label($product['item_condition'])) ?></b>
             condition: <b class="avg"><?= money($fp['avg']) ?></b></p>
          <p class="muted small">Based on <?= (int) $fp['count'] ?> comparable <?= $fp['count'] === 1 ? 'listing' : 'listings' ?> on ReSell Hub (live + sold).</p>
        <?php else: ?>
          <p>Not enough comparable listings yet to suggest an average price for this category and condition.</p>
        <?php endif; ?>
      </div>

      <!-- Item condition checklist -->
      <div class="checklist-box">
        <h3>✅ Item condition checklist</h3>
        <ul class="checklist">
          <?php foreach (checklist_items() as $key => $label): $ok = (int) ($checklist[$key] ?? 0); ?>
            <li class="<?= $ok ? 'tick' : 'cross' ?>"><span class="mark"><?= $ok ? '✔' : '✘' ?></span> <?= e($label) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>

      <?php if ($product['description']): ?>
        <div class="desc-box"><h3>📝 Description</h3><p><?= nl2br(e($product['description'])) ?></p></div>
      <?php endif; ?>

      <?php if ($user && $user['role'] === 'customer' && !$isOwner): ?>
        <details class="report-box" <?= isset($_GET['report']) ? 'open' : '' ?>>
          <summary>🚩 Report this listing</summary>
          <form method="post" class="report-form">
            <input type="hidden" name="action" value="report">
            <label>Reason <span class="req">*</span>
              <select name="reason" required>
                <option value="">— choose —</option>
                <option>Fake or misleading listing</option>
                <option>Item not as described</option>
                <option>Price seems wrong</option>
                <option>Item already sold</option>
                <option>Prohibited item</option>
                <option>Other</option>
              </select>
            </label>
            <label>Details (optional)
              <textarea name="details" rows="2" placeholder="Tell the admin what is wrong…"></textarea>
            </label>
            <button class="btn btn-danger btn-sm" type="submit">Send report</button>
          </form>
        </details>
      <?php endif; ?>
    </div>
  </div>

  <aside class="product-side">
    <!-- Seller card with trust badge -->
    <div class="card side-card seller-card">
      <h3>Seller</h3>
      <div class="seller-name"><?= e($product['seller_name']) ?></div>
      <?= badge_html($badge) ?>
      <div class="seller-rating">
        <?= stars_html($sellerStats['avg']) ?>
        <span><?= $sellerStats['reviews'] ? number_format($sellerStats['avg'], 1) : '—' ?> / 5</span>
        <span class="muted">(<?= (int) $sellerStats['reviews'] ?> reviews)</span>
      </div>
      <ul class="seller-meta">
        <li>🤝 <b><?= (int) $sellerStats['deals'] ?></b> completed deals</li>
        <li>📍 <?= e($product['seller_city']) ?></li>
        <li>📅 Member since <?= e(date('M Y', strtotime($product['seller_since']))) ?></li>
        <?php if ($visible && $user && !$isOwner && $user['role'] === 'customer'): ?>
          <li>📞 <?= e($product['seller_phone'] ?? '') ?></li>
        <?php endif; ?>
      </ul>
      <?php if ($recentReviews): ?>
        <div class="mini-reviews">
          <?php foreach ($recentReviews as $r): ?>
            <div class="mini-review">
              <?= stars_html($r['rating']) ?>
              <span class="muted small"><?= e($r['customer_name']) ?> · <?= e(time_ago($r['created_at'])) ?></span>
              <?php if ($r['comment']): ?><p>“<?= e($r['comment']) ?>”</p><?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <?php if ($user && $user['role'] === 'customer' && !$isOwner && $product['status'] === 'approved'): ?>
      <div class="card side-card">
        <!-- Wishlist with price-drop alert -->
        <form method="post">
          <input type="hidden" name="action" value="toggle_wishlist">
          <button class="btn btn-outline btn-block" type="submit"><?= $inWish ? '❤ In your wishlist — remove' : '♡ Add to wishlist' ?></button>
        </form>
        <p class="muted small center">Get a bell alert 🔔 if the seller drops the price.</p>

        <hr>

        <!-- Make an Offer -->
        <details class="offer-box" <?= $myOffer ? 'open' : '' ?>>
          <summary class="btn btn-primary btn-block">💬 Make an Offer</summary>
          <form method="post" id="offerForm" data-list-price="<?= e($product['price']) ?>">
            <input type="hidden" name="action" value="make_offer">
            <label>Your price (₹) <span class="req">*</span>
              <input type="number" name="offered_price" min="1" step="1" required
                     value="<?= $myOffer ? e($myOffer['offered_price']) : '' ?>"
                     placeholder="Below <?= money($product['price']) ?>">
            </label>
            <label>Message to seller (optional)
              <textarea name="message" rows="2" placeholder="e.g. Can pick up today evening…"><?= $myOffer ? e($myOffer['message']) : '' ?></textarea>
            </label>
            <button class="btn btn-primary btn-block" type="submit"><?= $myOffer ? 'Update offer' : 'Send offer' ?></button>
            <p class="muted small">The seller accepts or rejects it — you get the result on your bell.</p>
          </form>
        </details>

        <hr>

        <!-- Order request (cash on meet) -->
        <details class="order-box">
          <summary class="btn btn-success btn-block">🛒 Place Order Request</summary>
          <form method="post">
            <input type="hidden" name="action" value="place_order">
            <p class="muted small">Order at listed price: <b><?= money($product['price']) ?></b> — payment in cash when you meet.</p>
            <label>Meeting suggestion (optional)
              <input type="text" name="meet_note" placeholder="e.g. Campus gate, 5 PM">
            </label>
            <button class="btn btn-success btn-block" type="submit">Send request</button>
          </form>
        </details>

        <?php if ($myOffer): ?>
          <div class="status-note">⏳ Your offer of <b><?= money($myOffer['offered_price']) ?></b> is pending with the seller.</div>
        <?php endif; ?>
        <?php if ($myOrder): ?>
          <div class="status-note">📦 You have an order request for this item (<?= e($myOrder['status']) ?>).</div>
        <?php endif; ?>
      </div>
    <?php elseif (!$user): ?>
      <div class="card side-card center">
        <p>🔐 <b>Log in</b> as a customer to make offers, order this item or add it to your wishlist.</p>
        <a class="btn btn-primary btn-block" href="<?= url('auth/login.php') ?>">Login / Register</a>
      </div>
    <?php elseif ($isOwner): ?>
      <div class="card side-card center">
        <p>This is your listing. Manage it from <a href="<?= url('seller/products.php') ?>">My Listings</a>.</p>
      </div>
    <?php endif; ?>
  </aside>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
