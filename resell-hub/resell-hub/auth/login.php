<?php
/**
 * ReSell Hub — Login (all roles use the same form).
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();

if (current_user($pdo)) {
    redirect(home_for(current_user($pdo)['role']));
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    if ($email === '' || $pass === '') {
        $error = 'Please enter both email and password.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($pass, $user['password'])) {
            $error = 'Wrong email or password.';
        } elseif ($user['status'] === 'blocked') {
            $error = 'This account has been blocked by the admin.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            flash('success', 'Welcome back, ' . $user['name'] . '!');
            redirect(home_for($user['role']));
        }
    }
}

$page_title = 'Login';
require __DIR__ . '/../includes/header.php';
?>

<div class="auth-wrap">
  <form class="card form-card" method="post" novalidate>
    <h1>Log in</h1>
    <p class="muted">Welcome back to ReSell Hub 👋</p>

    <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>

    <label>Email
      <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" required placeholder="you@example.com">
    </label>
    <label>Password
      <input type="password" name="password" required placeholder="••••••••">
    </label>
    <button class="btn btn-primary btn-block" type="submit">Login</button>

    <p class="muted center">New here? <a href="<?= url('auth/register.php') ?>">Create an account</a></p>

    <details class="demo-box">
      <summary>🔑 Demo accounts (for quick testing)</summary>
      <table class="table small-table">
        <tr><th>Role</th><th>Email</th><th>Password</th></tr>
        <tr><td>Admin</td><td>admin@resellhub.test</td><td>admin123</td></tr>
        <tr><td>Seller</td><td>rohan@resellhub.test</td><td>seller123</td></tr>
        <tr><td>Customer</td><td>neha@resellhub.test</td><td>customer123</td></tr>
      </table>
    </details>
  </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
