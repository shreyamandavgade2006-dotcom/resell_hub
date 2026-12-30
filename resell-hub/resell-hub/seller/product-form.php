<?php
/**
 * ReSell Hub — Seller: add / edit a listing.
 * Photos, condition checklist, price (with price-drop alerts to wishlists).
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$user = require_role($pdo, ['seller']);

$editing = null;
if (!empty($_GET['id'])) {
    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? AND seller_id = ?');
    $stmt->execute([(int) $_GET['id'], (int) $user['id']]);
    $editing = $stmt->fetch();
    if (!$editing) {
        flash('error', 'Listing not found.');
        redirect(url('seller/products.php'));
    }
    $stmt = $pdo->prepare('SELECT * FROM product_checklist WHERE product_id = ?');
    $stmt->execute([(int) $editing['id']]);
    $editingCheck = $stmt->fetch() ?: [];
}

$categories = $pdo->query('SELECT id, name, icon FROM categories ORDER BY name')->fetchAll();
$errors = [];
$old = [
    'title'       => $editing['title'] ?? '',
    'description' => $editing['description'] ?? '',
    'price'       => $editing['price'] ?? '',
    'category_id' => $editing['category_id'] ?? '',
    'item_condition' => $editing['item_condition'] ?? 'good',
    'city'        => $editing['city'] ?? $user['city'],
    'image'       => $editing['image'] ?? '',
];

/* ---------- Save ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['title'] = trim($_POST['title'] ?? '');
    $old['description'] = trim($_POST['description'] ?? '');
    $old['price'] = $_POST['price'] ?? '';
    $old['category_id'] = (int) ($_POST['category_id'] ?? 0);
    $old['item_condition'] = in_array($_POST['item_condition'] ?? '', ['excellent', 'good', 'fair'], true) ? $_POST['item_condition'] : 'good';
    $old['city'] = trim($_POST['city'] ?? '');

    if (str_len($old['title']) < 3)          $errors[] = 'Title must be at least 3 characters.';
    if (!is_numeric($old['price']) || (float) $old['price'] <= 0) $errors[] = 'Price must be a positive number.';
    if (!$old['category_id'])                  $errors[] = 'Please choose a category.';
    if ($old['city'] === '')                   $errors[] = 'Please enter the city where the item is.';
    if (str_len($old['description']) > 1000)   $errors[] = 'Description is too long (max 1000 characters).';

    /* optional image upload */
    $imageName = $old['image'];
    if (!empty($_FILES['image']['name'])) {
        $file = $_FILES['image'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        if ($file['error'] !== UPLOAD_ERR_OK)        $errors[] = 'Image upload failed — please try again.';
        elseif ($file['size'] > 3 * 1024 * 1024)     $errors[] = 'Image must be smaller than 3 MB.';
        elseif (!in_array($ext, $allowed, true))     $errors[] = 'Image must be JPG, PNG, WEBP or GIF.';
        else {
            $newName = 'prod_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (!move_uploaded_file($file['tmp_name'], UPLOAD_PATH . '/' . $newName)) {
                $errors[] = 'Could not save the uploaded image.';
            } else {
                if ($imageName && is_file(UPLOAD_PATH . '/' . $imageName)) unlink(UPLOAD_PATH . '/' . $imageName);
                $imageName = $newName;
            }
        }
    }

    if (!$errors) {
        if ($editing) {
            $oldPrice = (float) $editing['price'];
            $newPrice = (float) $old['price'];

            $pdo->prepare('UPDATE products SET title=?, description=?, price=?, category_id=?, item_condition=?, city=?, image=? WHERE id=?')
                ->execute([$old['title'], $old['description'], $newPrice, $old['category_id'], $old['item_condition'], $old['city'], $imageName, (int) $editing['id']]);

            $check = [];
            foreach (array_keys(checklist_items()) as $key) $check[$key] = isset($_POST['cl_' . $key]) ? 1 : 0;
            $pdo->prepare('UPDATE product_checklist SET is_working=?, no_scratches=?, bill_available=?, warranty_left=?, original_box=? WHERE product_id=?')
                ->execute([$check['is_working'], $check['no_scratches'], $check['bill_available'], $check['warranty_left'], $check['original_box'], (int) $editing['id']]);

            /* Wishlist price-drop alert */
            if ($newPrice < $oldPrice) {
                $q = $pdo->prepare('SELECT customer_id FROM wishlist WHERE product_id = ?');
                $q->execute([(int) $editing['id']]);
                foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $cid) {
                    add_notification($pdo, (int) $cid,
                        'Price drop! “' . $old['title'] . '” is now ' . money($newPrice) . ' (was ' . money($oldPrice) . ')',
                        'product.php?id=' . (int) $editing['id']);
                }
            }
            flash('success', 'Listing updated' . ($newPrice < $oldPrice ? ' — wishlisters were alerted about the price drop 🔔' : '') . '.');
        } else {
            $pdo->prepare("INSERT INTO products (seller_id, category_id, title, description, price, item_condition, city, image, status)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')")
                ->execute([(int) $user['id'], $old['category_id'], $old['title'], $old['description'],
                           (float) $old['price'], $old['item_condition'], $old['city'], $imageName]);
            $newId = (int) $pdo->lastInsertId();

            $check = [];
            foreach (array_keys(checklist_items()) as $key) $check[$key] = isset($_POST['cl_' . $key]) ? 1 : 0;
            $pdo->prepare('INSERT INTO product_checklist (product_id, is_working, no_scratches, bill_available, warranty_left, original_box)
                           VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$newId, $check['is_working'], $check['no_scratches'], $check['bill_available'], $check['warranty_left'], $check['original_box']]);

            notify_admins($pdo, 'New listing awaiting approval: “' . $old['title'] . '” by ' . $user['name'], 'admin/listings.php?status=pending');
            flash('success', 'Listing submitted! It will appear on the marketplace after the admin approves it.');
        }
        redirect(url('seller/products.php'));
    }

    /* keep the checklist state the seller ticked */
    $editingCheck = [];
    foreach (array_keys(checklist_items()) as $key) $editingCheck[$key] = isset($_POST['cl_' . $key]) ? 1 : 0;
}

$page_title = $editing ? 'Edit listing' : 'Add new listing';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
  <h1><?= $editing ? '✏️ Edit: ' . e($editing['title']) : '➕ Add a new listing' ?></h1>
  <?php if ($editing): ?><a class="btn btn-ghost" href="<?= url('seller/products.php') ?>">← Back</a><?php endif; ?>
</div>

<div class="form-wide">
  <form class="card form-card" method="post" enctype="multipart/form-data" novalidate>
    <?php foreach ($errors as $err): ?><div class="flash flash-error"><?= e($err) ?></div><?php endforeach; ?>

    <label>Item title <span class="req">*</span>
      <input type="text" name="title" value="<?= e($old['title']) ?>" required maxlength="150"
             placeholder="e.g. iPhone 11 64GB (Black)">
    </label>

    <div class="form-row">
      <label>Category <span class="req">*</span>
        <select name="category_id" required>
          <option value="">— choose —</option>
          <?php foreach ($categories as $c): ?>
            <option value="<?= (int) $c['id'] ?>" <?= (int) $old['category_id'] === (int) $c['id'] ? 'selected' : '' ?>>
              <?= e($c['icon'] . ' ' . $c['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Price (₹) <span class="req">*</span>
        <input type="number" name="price" value="<?= e($old['price']) ?>" required min="1" step="1" placeholder="e.g. 18500">
      </label>
    </div>

    <div class="form-row">
      <label>Condition <span class="req">*</span>
        <select name="item_condition" required>
          <option value="excellent" <?= $old['item_condition'] === 'excellent' ? 'selected' : '' ?>>Excellent (like new)</option>
          <option value="good" <?= $old['item_condition'] === 'good' ? 'selected' : '' ?>>Good</option>
          <option value="fair" <?= $old['item_condition'] === 'fair' ? 'selected' : '' ?>>Fair — shows use</option>
        </select>
      </label>
      <label>City <span class="req">*</span>
        <input type="text" name="city" list="cityList" value="<?= e($old['city']) ?>" required>
        <datalist id="cityList">
          <?php foreach (cities_list() as $c): ?><option value="<?= e($c) ?>"></option><?php endforeach; ?>
        </datalist>
      </label>
    </div>

    <label>Description
      <textarea name="description" rows="4" maxlength="1000"
                placeholder="Age of the item, why you are selling, any flaws…"><?= e($old['description']) ?></textarea>
    </label>

    <fieldset class="checklist-edit">
      <legend><b>Item condition checklist</b> — tick what is true, buyers see green ticks / red crosses</legend>
      <?php foreach (checklist_items() as $key => $label): ?>
        <label class="check-label">
          <input type="checkbox" name="cl_<?= e($key) ?>" value="1" <?= !empty($editingCheck[$key]) ? 'checked' : '' ?>>
          <?= e($label) ?>
        </label>
      <?php endforeach; ?>
    </fieldset>

    <label>Photo (JPG / PNG / WEBP, max 3 MB)
      <input type="file" name="image" id="imageInput" accept=".jpg,.jpeg,.png,.webp,.gif" onchange="document.getElementById('imageFileName').textContent = this.files[0] ? this.files[0].name : ''">
      <div class="image-edit-row">
        <?php if ($old['image'] && is_file(UPLOAD_PATH . '/' . $old['image'])): ?>
          <img id="imagePreview" class="img-edit" src="<?= url('uploads/' . rawurlencode($old['image'])) ?>" alt="Current photo">
        <?php else: ?>
          <img id="imagePreview" class="img-edit" src="" alt="" style="display:none">
        <?php endif; ?>
        <span id="imageFileName" class="muted small">No new file selected — current photo is kept.</span>
      </div>
    </label>

    <button class="btn btn-primary btn-block" type="submit"><?= $editing ? 'Save changes' : 'Submit for approval' ?></button>
    <?php if (!$editing): ?><p class="muted small center">Every listing is checked by the admin before it goes live.</p><?php endif; ?>
  </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
