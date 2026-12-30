<?php
/**
 * ReSell Hub — Admin: manage users (block / unblock / delete).
 * Blocked users are logged out automatically and cannot log in.
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$user = require_role($pdo, ['admin']);

/* ---------- POST actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['block', 'unblock', 'delete'], true)) {
    $action = $_POST['action'];
    $uid = (int) ($_POST['user_id'] ?? 0);

    if ($uid === (int) $user['id']) {
        flash('error', 'You cannot moderate your own admin account.');
        redirect(url('admin/users.php'));
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$uid]);
    $target = $stmt->fetch();

    if (!$target) {
        flash('error', 'User not found.');
    } elseif ($action === 'block') {
        $pdo->prepare("UPDATE users SET status = 'blocked' WHERE id = ?")->execute([$uid]);
        flash('success', $target['name'] . ' has been blocked. Their live listings are hidden from the marketplace.');
    } elseif ($action === 'unblock') {
        $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$uid]);
        flash('success', $target['name'] . ' has been unblocked.');
    } else { /* delete */
        /* remove their product photos first */
        $q = $pdo->prepare('SELECT image FROM products WHERE seller_id = ? AND image IS NOT NULL');
        $q->execute([$uid]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $img) {
            if (is_file(UPLOAD_PATH . '/' . $img)) unlink(UPLOAD_PATH . '/' . $img);
        }
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
        flash('success', $target['name'] . ' and all their data has been deleted.');
    }
    redirect(url('admin/users.php'));
}

/* ---------- List ---------- */
$roleFilter = in_array($_GET['role'] ?? '', ['admin', 'seller', 'customer'], true) ? $_GET['role'] : '';

$sql = "SELECT u.*,
        (SELECT COUNT(*) FROM products p WHERE p.seller_id = u.id) AS listing_count,
        (SELECT COUNT(*) FROM orders o WHERE o.seller_id = u.id AND o.status = 'completed') AS deals
        FROM users u";
$params = [];
if ($roleFilter) { $sql .= " WHERE u.role = ?"; $params[] = $roleFilter; }
$sql .= " ORDER BY u.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$page_title = 'Users';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
  <h1>👥 Users</h1>
  <p class="muted">Block suspicious users — blocked users cannot log in and their listings disappear from search.</p>
</div>

<div class="tabs">
  <?php foreach (['' => 'All', 'seller' => 'Sellers', 'customer' => 'Customers', 'admin' => 'Admins'] as $k => $label): ?>
    <a class="tab<?= $roleFilter === $k ? ' active' : '' ?>" href="?role=<?= $k ?>"><?= $label ?></a>
  <?php endforeach; ?>
</div>

<div class="table-wrap card">
  <table class="table">
    <tr><th>User</th><th>Role</th><th>City</th><th>Phone</th><th>Listings</th><th>Deals</th><th>Status</th><th>Joined</th><th></th></tr>
    <?php foreach ($users as $u): ?>
      <tr>
        <td>
          <span class="item-cell">
            <span class="avatar"><?= e(initials($u['name'])) ?></span>
            <span><?= e($u['name']) ?><div class="muted small"><?= e($u['email']) ?></div></span>
          </span>
        </td>
        <td><?= e(ucfirst($u['role'])) ?></td>
        <td><?= e($u['city']) ?></td>
        <td class="muted"><?= e($u['phone']) ?></td>
        <td><?= $u['role'] === 'seller' ? (int) $u['listing_count'] : '—' ?></td>
        <td><?= $u['role'] === 'seller' ? (int) $u['deals'] : '—' ?></td>
        <td><?= status_chip($u['status']) ?></td>
        <td class="muted"><?= e(date('d M Y', strtotime($u['created_at']))) ?></td>
        <td class="actions">
          <?php if ($u['id'] != $user['id']): ?>
            <?php if ($u['status'] === 'active'): ?>
              <form method="post" data-confirm="Block <?= e($u['name']) ?>? They will be logged out immediately.">
                <input type="hidden" name="action" value="block">
                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                <button class="btn btn-danger btn-sm" type="submit">Block</button>
              </form>
            <?php else: ?>
              <form method="post">
                <input type="hidden" name="action" value="unblock">
                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                <button class="btn btn-success btn-sm" type="submit">Unblock</button>
              </form>
            <?php endif; ?>
            <form method="post" data-confirm="Permanently delete <?= e($u['name']) ?> and ALL their listings, orders and reviews?">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
              <button class="btn btn-ghost btn-sm" type="submit">🗑</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
