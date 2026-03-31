<?php
require_once __DIR__ . '/../config.php';
require_login();

$user   = current_user();
$errors = [];
$page_title = 'My Profile';

// Fetch full user record
$stmt = db()->prepare('SELECT * FROM users WHERE id=?');
$stmt->execute([$user['id']]);
$db_user = $stmt->fetch();

// Provider profile
$pp = null;
if ($user['role'] === 'provider') {
    $stmt = db()->prepare('SELECT * FROM provider_profiles WHERE user_id=?');
    $stmt->execute([$user['id']]);
    $pp = $stmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $name     = post('name');
    $location = post('location');
    $bio      = post('bio');
    $phone    = post('phone');

    if (empty($name)) $errors[] = 'Name is required.';

    // Password change
    $new_pw  = post('new_password');
    $conf_pw = post('confirm_password');
    $cur_pw  = post('current_password');
    if (!empty($new_pw)) {
        if (!password_verify($cur_pw, $db_user['password'])) $errors[] = 'Current password is incorrect.';
        if (strlen($new_pw) < 8) $errors[] = 'New password must be at least 8 characters.';
        if ($new_pw !== $conf_pw) $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        $sets  = 'name=?,location=?,bio=?,phone=?,updated_at=NOW()';
        $vals  = [$name,$location,$bio,$phone];
        if (!empty($new_pw)) {
            $sets .= ',password=?';
            $vals[] = password_hash($new_pw, PASSWORD_DEFAULT);
        }
        $vals[] = $user['id'];
        db()->prepare("UPDATE users SET $sets WHERE id=?")->execute($vals);
        $_SESSION['user']['name'] = $name;

        // Save time format preference in session
        $time_format = post('time_format');
        if (in_array($time_format, ['H:i', 'g:i A'])) {
            $_SESSION['time_format'] = $time_format;
        }

        // Update provider profile if applicable
        if ($user['role'] === 'provider' && $pp) {
            $headline     = post('headline');
            $education    = post('education');
            $exp_yrs      = intpost('experience_yrs');
            $hourly_rate  = (float) post('hourly_rate');
            $languages    = post('languages');
            db()->prepare(
                'UPDATE provider_profiles SET headline=?,education=?,experience_yrs=?,hourly_rate=?,languages=?,updated_at=NOW() WHERE user_id=?'
            )->execute([$headline,$education,$exp_yrs,$hourly_rate,$languages,$user['id']]);
        }

        set_flash('success','Profile updated successfully.');
        header('Location: '.BASE_URL.'/pages/profile.php'); exit;
    }
}

include __DIR__ . '/../includes/header.php';
?>

<div style="max-width:680px;margin-inline:auto">
  <div class="profile-header" style="padding-bottom:1.5rem;border-bottom:1px solid var(--parchment);margin-bottom:1.5rem">
    <div class="profile-avatar-lg"><?= strtoupper(substr($db_user['name'],0,1)) ?></div>
    <div class="profile-info">
      <h1><?= h($db_user['name']) ?></h1>
      <span class="role-badge"><?= ucfirst($db_user['role']) ?></span>
      <p style="font-size:.875rem;color:var(--ink-muted);margin-top:.4rem"><?= h($db_user['email']) ?></p>
      <?php if ($user['role'] === 'provider'): ?>
        <div style="margin-top:.5rem">
          <a href="<?= BASE_URL ?>/pages/provider.php?id=<?= $user['id'] ?>" class="btn btn-ghost btn-sm">👁 View Public Profile</a>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <?php foreach ($errors as $e): ?>
    <div class="alert alert-error"><?= h($e) ?><button class="alert-close" onclick="this.parentElement.remove()">×</button></div>
  <?php endforeach; ?>

  <form method="post">
    <?= csrf_field() ?>

    <div class="card" style="margin-bottom:1.25rem">
      <h3 style="margin-bottom:1rem">Basic Information</h3>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Full Name <span class="required">*</span></label>
          <input type="text" name="name" class="form-control" value="<?= h($db_user['name']) ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label">Phone</label>
          <input type="tel" name="phone" class="form-control" value="<?= h($db_user['phone'] ?? '') ?>">
        </div>
      </div>
      <div class="form-group">
        <label class="form-label">Location</label>
        <input type="text" name="location" class="form-control" value="<?= h($db_user['location'] ?? '') ?>" placeholder="City, Country">
      </div>
      <div class="form-group">
        <label class="form-label">Bio</label>
        <textarea name="bio" class="form-control" rows="4" placeholder="Tell students about yourself…"><?= h($db_user['bio'] ?? '') ?></textarea>
      </div>
    </div>

    <?php if ($user['role'] === 'provider' && $pp): ?>
      <div class="card" style="margin-bottom:1.25rem">
        <h3 style="margin-bottom:1rem">Tutor Profile</h3>
        <div class="form-group">
          <label class="form-label">Headline</label>
          <input type="text" name="headline" class="form-control" value="<?= h($pp['headline'] ?? '') ?>" placeholder="e.g. Expert Maths Tutor · 8 years experience">
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Education</label>
            <input type="text" name="education" class="form-control" value="<?= h($pp['education'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Years of Experience</label>
            <input type="number" name="experience_yrs" class="form-control" min="0" max="50" value="<?= h($pp['experience_yrs'] ?? 0) ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Hourly Rate (€)</label>
            <input type="number" name="hourly_rate" class="form-control" step="0.01" min="0" value="<?= h($pp['hourly_rate'] ?? '') ?>">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Languages Spoken</label>
          <input type="text" name="languages" class="form-control" value="<?= h($pp['languages'] ?? '') ?>" placeholder="e.g. French, English, Spanish">
        </div>
      </div>
    <?php endif; ?>

    <div class="card" style="margin-bottom:1.25rem">
      <h3 style="margin-bottom:.5rem">🕐 Format d'affichage des heures</h3>
      <p style="font-size:.875rem;color:var(--ink-muted);margin-bottom:1rem">Choisissez comment les horaires sont affichés sur tout le site.</p>
      <div style="display:flex;gap:1rem">
        <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;font-size:.9rem;padding:.6rem 1.1rem;border:1.5px solid var(--parchment);border-radius:100px;transition:all .15s" id="fmt-24-label">
          <input type="radio" name="time_format" value="H:i" <?= !is_ampm()?'checked':'' ?>>
          🕐 Format 24h <span style="color:var(--ink-muted);font-size:.8rem">(ex: 14:30)</span>
        </label>
        <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;font-size:.9rem;padding:.6rem 1.1rem;border:1.5px solid var(--parchment);border-radius:100px;transition:all .15s" id="fmt-ampm-label">
          <input type="radio" name="time_format" value="g:i A" <?= is_ampm()?'checked':'' ?>>
          🕑 Format AM/PM <span style="color:var(--ink-muted);font-size:.8rem">(ex: 2:30 PM)</span>
        </label>
      </div>
    </div>
      <p style="font-size:.875rem;color:var(--ink-muted);margin-bottom:1rem">Leave blank to keep current password.</p>
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Current Password</label>
          <input type="password" name="current_password" class="form-control">
        </div>
        <div class="form-group">
          <label class="form-label">New Password</label>
          <input type="password" name="new_password" class="form-control" minlength="8">
        </div>
        <div class="form-group">
          <label class="form-label">Confirm New Password</label>
          <input type="password" name="confirm_password" class="form-control">
        </div>
      </div>
    </div>

    <div style="display:flex;gap:.5rem;justify-content:flex-end">
      <a href="javascript:history.back()" class="btn btn-ghost">Cancel</a>
      <button type="submit" class="btn btn-primary">Save Changes</button>
    </div>
  </form>
</div>

<script>
// Highlight selected time format
function updateFmtLabels() {
  document.querySelectorAll('input[name="time_format"]').forEach(function(r) {
    var lbl = r.closest('label');
    if (r.checked) {
      lbl.style.borderColor = 'var(--terracotta)';
      lbl.style.background  = 'rgba(196,92,58,.07)';
      lbl.style.color       = 'var(--terracotta)';
    } else {
      lbl.style.borderColor = 'var(--parchment)';
      lbl.style.background  = '';
      lbl.style.color       = '';
    }
  });
}
document.querySelectorAll('input[name="time_format"]').forEach(function(r) {
  r.addEventListener('change', updateFmtLabels);
});
updateFmtLabels();
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
