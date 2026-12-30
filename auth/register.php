<?php
/**
 * ReSell Hub — Registration (customer or seller; admin accounts are seeded only).
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();

if (current_user($pdo)) {
    redirect(home_for(current_user($pdo)['role']));
}

$errors = [];
$old = ['name' => '', 'email' => '', 'phone' => '', 'city' => 'Nagpur', 'role' => 'customer'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['name']  = trim($_POST['name'] ?? '');
    $old['email'] = trim($_POST['email'] ?? '');
    $old['phone'] = trim($_POST['phone'] ?? '');
    $old['city']  = trim($_POST['city'] ?? '');
    $old['role']  = ($_POST['role'] ?? 'customer') === 'seller' ? 'seller' : 'customer';
    $pass   = $_POST['password'] ?? '';
    $pass2  = $_POST['password2'] ?? '';

    if (str_len($old['name']) < 2)                                  $errors[] = 'Please enter your full name.';
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL))            $errors[] = 'Please enter a valid email address.';
    if (!preg_match('/^[6-9][0-9]{9}$/', $old['phone']))              $errors[] = 'Phone must be a 10-digit Indian mobile number.';
    if ($old['city'] === '')                                          $errors[] = 'Please enter your city.';
    if (strlen($pass) < 6)                                            $errors[] = 'Password must be at least 6 characters.';
    if ($pass !== $pass2)                                             $errors[] = 'Passwords do not match.';

    if (!$errors) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$old['email']]);
        if ($stmt->fetch()) {
            $errors[] = 'An account with this email already exists.';
        }
    }

    if (!$errors) {
        $stmt = $pdo->prepare(
            'INSERT INTO users (name, email, password, phone, city, role) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $old['name'], $old['email'], password_hash($pass, PASSWORD_DEFAULT),
            $old['phone'], $old['city'], $old['role'],
        ]);
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $pdo->lastInsertId();
        flash('success', 'Welcome to ReSell Hub, ' . $old['name'] . '! 🎉');
        redirect(home_for($old['role']));
    }
}

$page_title = 'Register';
require __DIR__ . '/../includes/header.php';
?>

<div class="auth-wrap">
  <form class="card form-card" method="post" id="registerForm" novalidate>
    <h1>Create your account</h1>
    <p class="muted">Join your campus second-hand marketplace</p>

    <?php foreach ($errors as $err): ?><div class="flash flash-error"><?= e($err) ?></div><?php endforeach; ?>

    <div class="role-picker">
      <label class="role-option">
        <input type="radio" name="role" value="customer" <?= $old['role'] === 'customer' ? 'checked' : '' ?>>
        <span>🛍️ <b>I want to buy</b><small>Search items, make offers, wishlist</small></span>
      </label>
      <label class="role-option">
        <input type="radio" name="role" value="seller" <?= $old['role'] === 'seller' ? 'checked' : '' ?>>
        <span>💰 <b>I want to sell</b><small>List used items, manage offers</small></span>
      </label>
    </div>

    <label>Full name <span class="req">*</span>
      <input type="text" name="name" value="<?= e($old['name']) ?>" required placeholder="e.g. Neha Joshi">
    </label>
    <div class="form-row">
      <label>Email <span class="req">*</span>
        <input type="email" name="email" value="<?= e($old['email']) ?>" required placeholder="you@example.com">
      </label>
      <label>Phone (10 digits) <span class="req">*</span>
        <input type="tel" name="phone" value="<?= e($old['phone']) ?>" required pattern="[6-9][0-9]{9}" placeholder="98XXXXXXXX">
      </label>
    </div>
    <label>City <span class="req">*</span>
      <input type="text" name="city" list="cityList" value="<?= e($old['city']) ?>" required placeholder="e.g. Nagpur">
      <datalist id="cityList">
        <?php foreach (cities_list() as $c): ?><option value="<?= e($c) ?>"></option><?php endforeach; ?>
      </datalist>
    </label>
    <div class="form-row">
      <label>Password <span class="req">*</span>
        <input type="password" name="password" id="regPass" required minlength="6" placeholder="At least 6 characters">
      </label>
      <label>Confirm password <span class="req">*</span>
        <input type="password" name="password2" id="regPass2" required placeholder="Repeat password">
      </label>
    </div>

    <button class="btn btn-primary btn-block" type="submit">Create account</button>
    <p class="muted center">Already registered? <a href="<?= url('auth/login.php') ?>">Log in</a></p>
  </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
