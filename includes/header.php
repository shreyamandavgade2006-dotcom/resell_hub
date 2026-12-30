<?php
/**
 * ReSell Hub — Common page header (navbar + notification bell).
 * Expects: auth.php already included, optional $page_title.
 */
if (!defined('APP_BASE')) { http_response_code(404); exit; }

$__user = current_user(db());
$__unread = $__user ? unread_notifications(db(), (int) $__user['id']) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($page_title ?? 'Browse') ?> · ReSell Hub</title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>♻️</text></svg>">
<link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
</head>
<body>
<header class="topbar">
  <div class="container topbar-inner">
    <a class="brand" href="<?= url('') ?>">♻️ ReSell<b>Hub</b></a>

    <input type="checkbox" id="navToggle" class="nav-toggle" hidden>
    <label for="navToggle" class="nav-toggle-label" aria-label="Menu">☰</label>

    <nav class="nav">
      <a href="<?= url('index.php') ?>">Browse</a>
      <?php if (!$__user): ?>
        <a href="<?= url('auth/login.php') ?>">Login</a>
        <a href="<?= url('auth/register.php') ?>">Register</a>
      <?php elseif ($__user['role'] === 'customer'): ?>
        <a href="<?= url('customer/wishlist.php') ?>">❤️ Wishlist</a>
        <a href="<?= url('customer/orders.php') ?>">📦 My Orders</a>
      <?php elseif ($__user['role'] === 'seller'): ?>
        <a href="<?= url('seller/dashboard.php') ?>">Dashboard</a>
        <a href="<?= url('seller/products.php') ?>">My Listings</a>
        <a href="<?= url('seller/offers.php') ?>">Offers</a>
        <a href="<?= url('seller/orders.php') ?>">Orders</a>
        <a href="<?= url('seller/reviews.php') ?>">Reviews</a>
      <?php else: ?>
        <a href="<?= url('admin/index.php') ?>">Dashboard</a>
        <a href="<?= url('admin/listings.php?status=pending') ?>">Listings</a>
        <a href="<?= url('admin/users.php') ?>">Users</a>
        <a href="<?= url('admin/categories.php') ?>">Categories</a>
        <a href="<?= url('admin/reports.php') ?>">Reports</a>
        <a href="<?= url('admin/orders.php') ?>">Orders</a>
      <?php endif; ?>
    </nav>

    <div class="user-area">
      <?php if ($__user): ?>
        <a class="bell" href="<?= url('notifications.php') ?>" title="Notifications">
          🔔<span class="bell-count" id="bellCount" data-api="<?= url('api/notification-count.php') ?>"<?= $__unread ? '' : ' style="display:none"' ?>><?= $__unread ?></span>
        </a>
        <span class="user-chip">
          <span class="avatar"><?= e(initials($__user['name'])) ?></span>
          <span class="user-chip-info"><?= e($__user['name']) ?><small><?= e(ucfirst($__user['role'])) ?> · <?= e($__user['city']) ?></small></span>
        </span>
        <a class="btn btn-ghost btn-sm" href="<?= url('auth/logout.php') ?>">Logout</a>
      <?php endif; ?>
    </div>
  </div>
</header>

<?php $flashes = flashes(); ?>
<?php if ($flashes): ?>
<div class="container flash-wrap">
  <?php foreach ($flashes as $f): ?>
    <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<main class="container main">
