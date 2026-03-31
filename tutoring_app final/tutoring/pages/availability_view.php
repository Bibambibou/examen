<?php
require_once __DIR__ . '/../config.php';
$page_title = 'Tutor Availability';

$provider_id = intparam('provider_id');
if (!$provider_id) {
    header('Location: ' . BASE_URL . '/pages/services.php'); exit;
}

$stmt = db()->prepare(
    'SELECT u.name, u.location, pp.is_approved, pp.headline
     FROM users u JOIN provider_profiles pp ON pp.user_id=u.id
     WHERE u.id=? AND u.role="provider" AND u.is_active=1'
);
$stmt->execute([$provider_id]);
$provider = $stmt->fetch();

if (!$provider || !$provider['is_approved']) {
    set_flash('error','Provider not found.'); header('Location:'.BASE_URL.'/pages/services.php'); exit;
}

$stmt = db()->prepare('SELECT * FROM availability WHERE provider_id=? AND is_active=1 ORDER BY day_of_week,start_time');
$stmt->execute([$provider_id]);
$slots = $stmt->fetchAll();

$days = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
$day_abbr = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];

// Build weekly grid
$week = [];
for ($d=0;$d<7;$d++) $week[$d] = [];
foreach ($slots as $s) $week[$s['day_of_week']][] = $s;

include __DIR__ . '/../includes/header.php';
?>

<div style="max-width:700px;margin-inline:auto">
  <div style="margin-bottom:1.25rem">
    <a href="<?= BASE_URL ?>/pages/provider.php?id=<?= $provider_id ?>" style="font-size:.875rem;color:var(--ink-muted)">← Back to profile</a>
  </div>

  <h1 style="margin-bottom:.25rem"><?= h($provider['name']) ?>'s Availability</h1>
  <p style="color:var(--ink-muted);margin-bottom:2rem"><?= h($provider['headline'] ?? '') ?></p>

  <?php if (empty($slots)): ?>
    <div class="empty-state">
      <div class="empty-icon">🗓</div>
      <h3>No availability set</h3>
      <p>This tutor hasn't defined their available slots yet.</p>
    </div>
  <?php else: ?>

    <!-- Weekly grid -->
    <div style="display:grid;grid-template-columns:repeat(7,1fr);gap:.4rem;margin-bottom:2rem">
      <?php for ($d=0;$d<7;$d++): ?>
        <div style="text-align:center">
          <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;color:var(--ink-muted);margin-bottom:.35rem"><?= $day_abbr[$d] ?></div>
          <?php if ($week[$d]): ?>
            <div style="background:var(--sage-light);border:1px solid var(--sage);border-radius:var(--radius-sm);padding:.4rem .2rem">
              <?php foreach ($week[$d] as $sl): ?>
                <div style="font-size:.7rem;color:var(--sage);font-weight:600"><?= substr($sl['start_time'],0,5) ?></div>
                <div style="font-size:.65rem;color:var(--ink-muted)">–<?= substr($sl['end_time'],0,5) ?></div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div style="background:var(--cream-dark);border-radius:var(--radius-sm);padding:.7rem .2rem">
              <div style="font-size:.7rem;color:var(--parchment)">—</div>
            </div>
          <?php endif; ?>
        </div>
      <?php endfor; ?>
    </div>

    <!-- Detailed list -->
    <h2 style="font-size:1.2rem;margin-bottom:1rem">Detailed Schedule</h2>
    <div class="slot-grid">
      <?php foreach ($slots as $sl): ?>
        <div class="slot-card">
          <div>
            <div class="slot-day"><?= $days[$sl['day_of_week']] ?></div>
            <div class="slot-time"><?= fmt_time('2000-01-01 ' . $sl['start_time']) ?> – <?= fmt_time('2000-01-01 ' . $sl['end_time']) ?></div>
          </div>
          <span class="card-badge badge-success">Available</span>
        </div>
      <?php endforeach; ?>
    </div>

    <?php if (is_logged_in() && current_user()['role'] === 'client'): ?>
      <div style="margin-top:2rem;text-align:center">
        <a href="<?= BASE_URL ?>/pages/services.php?provider_id=<?= $provider_id ?>" class="btn btn-primary btn-lg">Book a Session</a>
      </div>
    <?php elseif (!is_logged_in()): ?>
      <div style="margin-top:2rem;text-align:center">
        <a href="<?= BASE_URL ?>/pages/login.php" class="btn btn-primary">Log In to Book</a>
      </div>
    <?php endif; ?>

  <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
