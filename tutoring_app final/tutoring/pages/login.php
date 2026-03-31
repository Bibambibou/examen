<?php
require_once __DIR__ . '/../config.php';
$page_title = 'Log In';

if (is_logged_in()) {
    header('Location: ' . BASE_URL . '/pages/dashboard.php');
    exit;
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email    = post('email');
    $password = post('password');

    if (empty($email) || empty($password)) {
        $errors[] = 'Email and password are required.';
    } else {
        $stmt = db()->prepare('SELECT * FROM users WHERE email = ? AND is_active = 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password'])) {
            $errors[] = 'Invalid email or password.';
        } else {
            $_SESSION['user'] = [
                'id'    => $user['id'],
                'name'  => $user['name'],
                'email' => $user['email'],
                'role'  => $user['role'],
            ];
            set_flash('success', 'Welcome back, ' . $user['name'] . '!');
            $redirect = $user['role'] === 'provider' ? '/pages/provider_dashboard.php'
                      : ($user['role'] === 'admin'   ? '/pages/admin.php' : '/pages/dashboard.php');
            header('Location: ' . BASE_URL . $redirect);
            exit;
        }
    }
}

include __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrap">
  <div class="auth-card">
    <h1>Welcome back</h1>
    <p>Log in to your TutorMatch account.</p>

    <?php foreach ($errors as $e): ?>
      <div class="alert alert-error"><?= h($e) ?> <button class="alert-close" onclick="this.parentElement.remove()">×</button></div>
    <?php endforeach; ?>

    <form method="post">
      <?= csrf_field() ?>
      <div class="form-group">
        <label class="form-label">Email <span class="required">*</span></label>
        <input type="email" name="email" class="form-control" value="<?= h(post('email')) ?>" required autofocus>
      </div>
      <div class="form-group">
        <label class="form-label">Password <span class="required">*</span></label>
        <input type="password" name="password" class="form-control" required>
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%">Log In</button>
    </form>

    <p style="margin-top:1.25rem;text-align:center;font-size:.875rem">
      Don't have an account? <a href="<?= BASE_URL ?>/pages/register.php">Sign up</a>
    </p>

    <div style="margin-top:1.5rem;padding-top:1rem;border-top:1px solid var(--parchment);font-size:.78rem;color:var(--ink-muted)">
      <strong>Demo accounts (password: <code>password</code>):</strong><br>
      admin@tutoring.com · marie@tutoring.com · ahmed@tutoring.com · lucas@tutoring.com
    </div>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
