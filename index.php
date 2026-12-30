<?php
/**
 * ReSell Hub — Marketplace: search, filter, sort (public page).
 * Sold items and listings of blocked sellers are hidden automatically.
 */
require_once __DIR__ . '/includes/auth.php';
$pdo = db();
$user = current_user($pdo);

/* ---------- Wishlist heart on product cards ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_wishlist') {
    if (!$user || $user['role'] !== 'customer') {
        flash('error', 'Only customer accounts can use the wishlist.');
    } else {
        $pid = (int) ($_POST['product_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT id FROM wishlist WHERE customer_id = ? AND product_id = ?');
        $stmt->execute([(int) $user['id'], $pid]);
        if ($stmt->fetch()) {
            $pdo->prepare('DELETE FROM wishlist WHERE customer_id = ? AND product_id = ?')
                ->execute([(int) $user['id'], $pid]);
            flash('success', 'Removed from wishlist.');
        } else {
            $pdo->prepare('INSERT INTO wishlist (customer_id, product_id) VALUES (?, ?)')
                ->execute([(int) $user['id'], $pid]);
            flash('success', 'Added to wishlist ❤');
        }
    }
    $back = $_POST['back'] ?? '';
    redirect('index.php' . ($back !== '' && $back[0] === '?' ? $back : ''));
}

/* ---------- Filters from the query string ---------- */
$q        = trim($_GET['q'] ?? '');
$category = (int) ($_GET['category'] ?? 0);
$city     = trim($_GET['city'] ?? '');
$cond     = in_array($_GET['condition'] ?? '', ['excellent', 'good', 'fair'], true) ? $_GET['condition'] : '';
$min      = (isset($_GET['min_price']) && is_numeric($_GET['min_price'])) ? (float) $_GET['min_price'] : null;
$max      = (isset($_GET['max_price']) && is_numeric($_GET['max_price'])) ? (float) $_GET['max_price'] : null;
$sort     = in_array($_GET['sort'] ?? '', ['newest', 'price_asc', 'price_desc'], true) ? $_GET['sort'] : 'newest';

$where  = ["p.status = 'approved'", "u.status = 'active'"];
$params = [];
if ($q !== '')        { $where[] = '(p.title LIKE ? OR p.description LIKE ?)'; $params[] = "%$q%"; $params[] = "%$q%"; }
if ($category)        { $where[] = 'p.category_id = ?';                         $params[] = $category; }
if ($city !== '')     { $where[] = 'p.city = ?';                                $params[] = $city; }
if ($cond !== '')     { $where[] = 'p.item_condition = ?';                      $params[] = $cond; }
if ($min !== null)    { $where[] = 'p.price >= ?';                              $params[] = $min; }
if ($max !== null)    { $where[] = 'p.price <= ?';                              $params[] = $max; }

$orderBy = [
    'newest'     => 'p.created_at DESC',
    'price_asc'  => 'p.price ASC',
    'price_desc' => 'p.price DESC',
][$sort];

$stmt = $pdo->prepare(
    "SELECT p.*, c.name AS category_name, c.icon, u.name AS seller_name
     FROM products p
     JOIN categories c ON c.id = p.category_id
     JOIN users u ON u.id = p.seller_id AND u.status = 'active'
     WHERE " . implode(' AND ', $where) . "
     ORDER BY $orderBy
     LIMIT 60"
);
$stmt->execute($params);
$products = $stmt->fetchAll();

$categories = $pdo->query('SELECT id, name, icon FROM categories ORDER BY name')->fetchAll();
$cities = $pdo->query("SELECT DISTINCT city FROM products WHERE status = 'approved' ORDER BY city")
                ->fetchAll(PDO::FETCH_COLUMN);

$liveCount   = (int) $pdo->query("SELECT COUNT(*) FROM products p JOIN users u ON u.id = p.seller_id WHERE p.status = 'approved' AND u.status = 'active'")->fetchColumn();
$sellerCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'seller' AND status = 'active'")->fetchColumn();
$soldCount   = (int) $pdo->query("SELECT COUNT(*) FROM products WHERE status = 'sold'")->fetchColumn();

/* Wishlist state for the logged-in customer (to paint hearts red). */
$wishIds = [];
if ($user && $user['role'] === 'customer') {
    $stmt = $pdo->prepare('SELECT product_id FROM wishlist WHERE customer_id = ?');
    $stmt->execute([(int) $user['id']]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $wid) $wishIds[$wid] = true;
}

$page_title = 'Browse items';
require __DIR__ . '/includes/header.php';
?>

<section class="hero">
  <div class="hero-inner">
    <h1>Buy smart. Sell fast. <span>Zero shipping.</span></h1>
    <p>The second-hand marketplace for your college &amp; city — every listing admin-approved, every price checked against the Fair Price Guide.</p>
    <div class="hero-stats">
      <span><b><?= $liveCount ?></b> live listings</span>
      <span><b><?= $sellerCount ?></b> sellers</span>
      <span><b><?= $soldCount ?></b> items re-homed 🎉</span>
    </div>
  </div>
</section>

<form class="card filters" method="get" action="index.php">
  <div class="filters-grid">
    <div class="search-wrap">
      <input type="text" id="searchInput" name="q" value="<?= e($q) ?>" placeholder="Search books, mobiles, furniture…"
             autocomplete="off" data-api="<?= url('api/search-suggest.php') ?>">
      <div class="suggest-box" id="searchSuggest"></div>
    </div>
    <select name="category">
      <option value="">All categories</option>
      <?php foreach ($categories as $c): ?>
        <option value="<?= (int) $c['id'] ?>" <?= $category === (int) $c['id'] ? 'selected' : '' ?>>
          <?= e($c['icon'] . ' ' . $c['name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <select name="city">
      <option value="">All cities</option>
      <?php foreach ($cities as $ci): ?>
        <option value="<?= e($ci) ?>" <?= $city === $ci ? 'selected' : '' ?>><?= e($ci) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="condition">
      <option value="">Any condition</option>
      <option value="excellent" <?= $cond === 'excellent' ? 'selected' : '' ?>>Excellent</option>
      <option value="good" <?= $cond === 'good' ? 'selected' : '' ?>>Good</option>
      <option value="fair" <?= $cond === 'fair' ? 'selected' : '' ?>>Fair</option>
    </select>
    <input type="number" name="min_price" value="<?= e($_GET['min_price'] ?? '') ?>" placeholder="Min ₹" min="0">
    <input type="number" name="max_price" value="<?= e($_GET['max_price'] ?? '') ?>" placeholder="Max ₹" min="0">
    <select name="sort">
      <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Sort: Newest first</option>
      <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: Low → High</option>
      <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High → Low</option>
    </select>
    <div class="filter-buttons">
      <button class="btn btn-primary" type="submit">Apply</button>
      <a class="btn btn-ghost" href="index.php">Clear</a>
    </div>
  </div>
</form>

<?php if (!$products): ?>
  <div class="empty-state">
    <div class="big">🔍</div>
    <h2>No items found</h2>
    <p class="muted">Try clearing a filter or searching for something else — new items are listed every day.</p>
  </div>
<?php else: ?>
  <div class="product-grid">
    <?php foreach ($products as $p):
        $fp = fair_price($pdo, $p);
        $inWish = isset($wishIds[$p['id']]);
    ?>
      <article class="product-card">
        <div class="card-media">
          <a href="product.php?id=<?= (int) $p['id'] ?>"><?= product_image_tag($p, 'card-img') ?></a>
          <span class="chip chip-cond cond-<?= e($p['item_condition']) ?>"><?= e(ucfirst($p['item_condition'])) ?></span>
          <?php if ($user && $user['role'] === 'customer'): ?>
            <form method="post" class="heart-form">
              <input type="hidden" name="action" value="toggle_wishlist">
              <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
              <input type="hidden" name="back" value="<?= e('?' . ($_SERVER['QUERY_STRING'] ?? '')) ?>">
              <button type="submit" class="heart-btn<?= $inWish ? ' active' : '' ?>" title="<?= $inWish ? 'Remove from wishlist' : 'Add to wishlist' ?>"><?= $inWish ? '❤' : '♡' ?></button>
            </form>
          <?php endif; ?>
        </div>
        <div class="card-body">
          <div class="card-top">
            <span class="chip chip-cat"><?= e($p['icon'] . ' ' . $p['category_name']) ?></span>
            <?php if ($fp['key']): ?><span class="chip <?= $fp['class'] ?>"><?= e($fp['label']) ?></span><?php endif; ?>
          </div>
          <h3><a href="product.php?id=<?= (int) $p['id'] ?>"><?= e($p['title']) ?></a></h3>
          <div class="card-price"><?= money($p['price']) ?></div>
          <div class="card-meta">📍 <?= e($p['city']) ?> · by <?= e($p['seller_name']) ?></div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
