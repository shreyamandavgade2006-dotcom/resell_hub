<?php
/**
 * ReSell Hub — Admin: manage categories (add / edit / delete).
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$user = require_role($pdo, ['admin']);

/* ---------- POST actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['add', 'update', 'delete'], true)) {
    $action = $_POST['action'];

    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $icon = trim($_POST['icon'] ?? '📦') ?: '📦';
        if (str_len($name) < 2) {
            flash('error', 'Category name must be at least 2 characters.');
        } else {
            try {
                $pdo->prepare('INSERT INTO categories (name, icon) VALUES (?, ?)')->execute([$name, $icon]);
                flash('success', 'Category “' . $name . '” added.');
            } catch (PDOException $e) {
                flash('error', 'A category with this name already exists.');
            }
        }
    } elseif ($action === 'update') {
        $cid = (int) ($_POST['category_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $icon = trim($_POST['icon'] ?? '📦') ?: '📦';
        if (str_len($name) < 2) {
            flash('error', 'Category name must be at least 2 characters.');
        } else {
            try {
                $pdo->prepare('UPDATE categories SET name = ?, icon = ? WHERE id = ?')->execute([$name, $icon, $cid]);
                flash('success', 'Category updated.');
            } catch (PDOException $e) {
                flash('error', 'A category with this name already exists.');
            }
        }
    } else { /* delete — only if empty */
        $cid = (int) ($_POST['category_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE category_id = ?');
        $stmt->execute([$cid]);
        if ((int) $stmt->fetchColumn() > 0) {
            flash('error', 'This category still has listings — move or delete them first.');
        } else {
            $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$cid]);
            flash('success', 'Category deleted.');
        }
    }
    redirect(url('admin/categories.php'));
}

$categories = $pdo->query(
    'SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count
     FROM categories c ORDER BY c.name'
)->fetchAll();

$page_title = 'Categories';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
  <h1>🏷️ Categories</h1>
  <p class="muted">Categories power the city filter, category filter and the Fair Price Guide averages.</p>
</div>

<div class="two-col">
  <div class="card form-card">
    <h3>➕ Add a category</h3>
    <form method="post">
      <input type="hidden" name="action" value="add">
      <div class="form-row">
        <label>Name
          <input type="text" name="name" required minlength="2" placeholder="e.g. Musical Instruments">
        </label>
        <label>Icon (emoji)
          <input type="text" name="icon" maxlength="4" placeholder="🎸" value="📦">
        </label>
      </div>
      <button class="btn btn-primary" type="submit">Add category</button>
    </form>
  </div>

  <div class="card form-card">
    <h3>✏️ Existing categories</h3>
    <?php foreach ($categories as $c): ?>
      <form method="post" class="cat-row">
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="category_id" value="<?= (int) $c['id'] ?>">
        <input type="text" name="icon" value="<?= e($c['icon']) ?>" maxlength="4" class="cat-icon" aria-label="Icon">
        <input type="text" name="name" value="<?= e($c['name']) ?>" required class="cat-name">
        <span class="muted small"><?= (int) $c['product_count'] ?> items</span>
        <button class="btn btn-outline btn-sm" type="submit">Save</button>
        <button class="btn btn-ghost btn-sm" type="submit" name="action" value="delete"
                formnovalidate data-confirm="Delete category “<?= e($c['name']) ?>”?">🗑</button>
      </form>
    <?php endforeach; ?>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
