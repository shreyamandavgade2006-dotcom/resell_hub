<?php
/**
 * ReSell Hub — Notification bell page (all roles).
 * Opening the page marks every notification as read.
 */
require_once __DIR__ . '/includes/auth.php';
$pdo = db();
$user = require_login($pdo);

$stmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100');
$stmt->execute([(int) $user['id']]);
$notifications = $stmt->fetchAll();

$pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')->execute([(int) $user['id']]);

$page_title = 'Notifications';
require __DIR__ . '/includes/header.php';
?>

<div class="page-head">
  <h1>🔔 Notifications</h1>
  <p class="muted">Offer results, approvals, price drops and more — stored in the database, delivered to your bell.</p>
</div>

<?php if (!$notifications): ?>
  <div class="empty-state">
    <div class="big">🕊️</div>
    <h2>All caught up!</h2>
    <p class="muted">You have no notifications yet.</p>
  </div>
<?php else: ?>
  <div class="notif-list">
    <?php foreach ($notifications as $n): ?>
      <div class="notif-item<?= $n['is_read'] ? '' : ' unread' ?>">
        <span class="notif-icon"><?= $n['is_read'] ? '📭' : '📬' ?></span>
        <div class="notif-body">
          <p><?= e($n['message']) ?></p>
          <small class="muted"><?= e(time_ago($n['created_at'])) ?></small>
        </div>
        <?php if ($n['link']): ?>
          <a class="btn btn-outline btn-sm" href="<?= url($n['link']) ?>">Open</a>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
