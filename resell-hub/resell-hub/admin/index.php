<?php
/**
 * ReSell Hub — Admin dashboard with Chart.js charts:
 * 1) listings per category  2) new users per week  3) sold items per month
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$user = require_role($pdo, ['admin']);

/* ---------- stat cards ---------- */
$counts = [];
foreach ([
    'users'       => "SELECT COUNT(*) FROM users",
    'customers'   => "SELECT COUNT(*) FROM users WHERE role = 'customer'",
    'sellers'     => "SELECT COUNT(*) FROM users WHERE role = 'seller'",
    'pending'     => "SELECT COUNT(*) FROM products WHERE status = 'pending'",
    'live'        => "SELECT COUNT(*) FROM products WHERE status = 'approved'",
    'sold'        => "SELECT COUNT(*) FROM products WHERE status = 'sold'",
    'orders'      => "SELECT COUNT(*) FROM orders",
    'openReports' => "SELECT COUNT(*) FROM reports WHERE status = 'open'",
] as $k => $sql) {
    $counts[$k] = (int) $pdo->query($sql)->fetchColumn();
}

/* ---------- chart 1: listings per category ---------- */
$catData = [];
foreach ($pdo->query(
    'SELECT c.icon, c.name, COUNT(p.id) AS cnt
     FROM categories c LEFT JOIN products p ON p.category_id = c.id
     GROUP BY c.id, c.name, c.icon ORDER BY cnt DESC, c.name'
)->fetchAll() as $row) {
    $catData[] = ['label' => $row['icon'] . ' ' . $row['name'], 'count' => (int) $row['cnt']];
}

/* ---------- chart 2: new users per week (last 8 weeks) ---------- */
$weekData = [];
for ($i = 7; $i >= 0; $i--) {
    $monday = strtotime('monday this week') - $i * 7 * 86400;
    $weekData[(string) (int) date('oW', $monday)] = ['label' => date('d M', $monday), 'count' => 0];
}
$stmt = $pdo->query("SELECT YEARWEEK(created_at, 1) AS yw, COUNT(*) AS cnt
                     FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 56 DAY)
                     GROUP BY yw");
foreach ($stmt->fetchAll() as $row) {
    $k = (string) (int) $row['yw'];
    if (isset($weekData[$k])) $weekData[$k]['count'] = (int) $row['cnt'];
}
$weekData = array_values($weekData);

/* ---------- chart 3: sold items per month (last 6 months) ---------- */
$monthData = [];
$first = new DateTime('first day of this month');
for ($i = 5; $i >= 0; $i--) {
    $d = (clone $first)->modify("-$i months");
    $monthData[$d->format('Y-m')] = ['label' => $d->format('M Y'), 'count' => 0];
}
$stmt = $pdo->query("SELECT DATE_FORMAT(sold_at, '%Y-%m') AS ym, COUNT(*) AS cnt
                     FROM products WHERE status = 'sold' AND sold_at IS NOT NULL
                     GROUP BY ym");
foreach ($stmt->fetchAll() as $row) {
    if (isset($monthData[$row['ym']])) $monthData[$row['ym']]['count'] = (int) $row['cnt'];
}
$monthData = array_values($monthData);

$page_title = 'Admin Dashboard';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
  <h1>📊 Admin Dashboard</h1>
  <p class="muted">Marketplace health at a glance — all charts come from simple SQL queries.</p>
</div>

<div class="stat-grid">
  <div class="card stat-card"><span class="stat-num"><?= $counts['pending'] ?></span> Listings awaiting approval
    <?php if ($counts['pending']): ?><a class="stat-link" href="<?= url('admin/listings.php?status=pending') ?>">Review now →</a><?php endif; ?>
  </div>
  <div class="card stat-card"><span class="stat-num"><?= $counts['openReports'] ?></span> Open reports
    <?php if ($counts['openReports']): ?><a class="stat-link" href="<?= url('admin/reports.php') ?>">Investigate →</a><?php endif; ?>
  </div>
  <div class="card stat-card"><span class="stat-num"><?= $counts['live'] ?></span> Live listings</div>
  <div class="card stat-card"><span class="stat-num"><?= $counts['sold'] ?></span> Sold items</div>
  <div class="card stat-card"><span class="stat-num"><?= $counts['users'] ?></span> Users
    <span class="muted small">(<?= $counts['sellers'] ?> sellers · <?= $counts['customers'] ?> customers)</span>
  </div>
</div>

<div class="chart-grid">
  <div class="card chart-card">
    <h3>🗂️ Listings per category</h3>
    <div class="chart-wrap"><canvas id="catChart"></canvas></div>
  </div>
  <div class="card chart-card">
    <h3>👥 New users per week</h3>
    <div class="chart-wrap"><canvas id="userChart"></canvas></div>
  </div>
  <div class="card chart-card chart-wide">
    <h3>💰 Sold items per month</h3>
    <div class="chart-wrap"><canvas id="soldChart"></canvas></div>
  </div>
</div>

<script src="<?= url('assets/js/chart.umd.min.js') ?>"></script>
<script>
  window.CHART_DATA = <?= json_encode(['categories' => $catData, 'weeks' => $weekData, 'months' => $monthData]) ?>;
</script>
<script src="<?= url('assets/js/admin-charts.js') ?>"></script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
