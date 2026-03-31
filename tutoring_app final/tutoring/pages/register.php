<?php
require_once __DIR__ . '/../config.php';
$page_title = 'Create Account';

if (is_logged_in()) {
    header('Location: ' . BASE_URL . '/pages/dashboard.php');
    exit;
}

$errors  = [];
$success = false;

// Pre-select role from query string (e.g. ?role=provider)
$preselect_role = in_array(get_param('role'), ['client','provider']) ? get_param('role') : 'client';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $name      = post('name');
    $email     = post('email');
    $password  = post('password');
    $confirm   = post('password_confirm');
    $role      = in_array(post('role'), ['client','provider']) ? post('role') : 'client';
    $location  = post('location');

    if (empty($name))     $errors[] = 'Full name is required.';
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'A valid email is required.';
    if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($password !== $confirm)  $errors[] = 'Passwords do not match.';

    if (empty($errors)) {
        $stmt = db()->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors[] = 'This email is already registered.';
        }
    }

    if (empty($errors)) {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = db()->prepare(
            'INSERT INTO users (name, email, password, role, location) VALUES (?,?,?,?,?)'
        );
        $stmt->execute([$name, $email, $hash, $role, $location]);
        $user_id = (int) db()->lastInsertId();

        // Create provider profile stub if registering as provider
        if ($role === 'provider') {
            $stmt = db()->prepare('INSERT INTO provider_profiles (user_id) VALUES (?)');
            $stmt->execute([$user_id]);
        }

        // Auto-login
        $_SESSION['user'] = ['id' => $user_id, 'name' => $name, 'email' => $email, 'role' => $role];
        set_flash('success', 'Account created! Welcome to TutorMatch.');
        $redirect = $role === 'provider' ? '/pages/provider_dashboard.php' : '/pages/dashboard.php';
        header('Location: ' . BASE_URL . $redirect);
        exit;
    }
}

include __DIR__ . '/../includes/header.php';
?>
<div class="auth-wrap">
  <div class="auth-card" style="max-width:500px">
    <h1>Create Account</h1>
    <p>Join TutorMatch as a student or tutor.</p>

    <?php foreach ($errors as $e): ?>
      <div class="alert alert-error"><?= h($e) ?><button class="alert-close" onclick="this.parentElement.remove()">×</button></div>
    <?php endforeach; ?>

    <form method="post">
      <?= csrf_field() ?>

      <!-- Role selector -->
      <div class="form-group">
        <label class="form-label">I want to</label>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem">
          <?php foreach (['client' => '📚 Find a Tutor', 'provider' => '🎓 Teach Students'] as $r => $label): ?>
            <label style="cursor:pointer">
              <input type="radio" name="role" value="<?= $r ?>" style="position:absolute;opacity:0"
                <?= (post('role', $preselect_role) === $r) ? 'checked' : '' ?>>
              <div class="role-btn" data-role="<?= $r ?>" style="border:2px solid var(--parchment);border-radius:var(--radius-sm);padding:.85rem;text-align:center;font-weight:600;font-size:.875rem;transition:all .2s">
                <?= $label ?>
              </div>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Full Name <span class="required">*</span></label>
          <input type="text" name="name" class="form-control" value="<?= h(post('name')) ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label">Location</label>
          <input type="text" name="location" class="form-control" placeholder="City" value="<?= h(post('location')) ?>">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Email <span class="required">*</span></label>
        <input type="email" name="email" class="form-control" value="<?= h(post('email')) ?>" required>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Password <span class="required">*</span></label>
          <input type="password" name="password" class="form-control" required minlength="8">
          <span class="form-hint">Min. 8 characters</span>
        </div>
        <div class="form-group">
          <label class="form-label">Confirm Password <span class="required">*</span></label>
          <input type="password" name="password_confirm" class="form-control" required>
        </div>
      </div>

      <button type="submit" class="btn btn-primary" style="width:100%">Create Account</button>
    </form>

    <p style="margin-top:1.25rem;text-align:center;font-size:.875rem">
      Already have an account? <a href="<?= BASE_URL ?>/pages/login.php">Log in</a>
    </p>
  </div>
</div>

<script>
// Highlight selected role button
document.querySelectorAll('input[name="role"]').forEach(function(radio) {
  function update() {
    document.querySelectorAll('.role-btn').forEach(function(btn) {
      btn.style.borderColor = 'var(--parchment)';
      btn.style.background  = 'var(--white)';
      btn.style.color       = 'var(--ink)';
    });
    var selected = document.querySelector('.role-btn[data-role="' + radio.value + '"]');
    if (selected && radio.checked) {
      selected.style.borderColor = 'var(--terracotta)';
      selected.style.background  = 'rgba(196,92,58,.07)';
      selected.style.color       = 'var(--terracotta)';
    }
  }
  radio.addEventListener('change', update);
  if (radio.checked) update();
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
