<?php
require_once __DIR__ . '/../config.php';
require_role('provider');

$user = current_user();
$page_title = 'Manage Availability';
$days = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post('action');

    if ($action === 'add') {
        $dow   = intpost('day_of_week');
        $start = post('start_time');
        $end   = post('end_time');

        if ($dow < 0 || $dow > 6) $errors[] = 'Invalid day.';
        if (!preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end)) $errors[] = 'Invalid time format.';
        if (empty($errors) && $start >= $end) $errors[] = 'End time must be after start time.';

        if (empty($errors)) {
            // Check overlap for same provider / same day
            $ov = db()->prepare('SELECT COUNT(*) FROM availability WHERE provider_id=? AND day_of_week=? AND is_active=1 AND start_time < ? AND end_time > ?');
            $ov->execute([$user['id'], $dow, $end, $start]);
            if ($ov->fetchColumn() > 0) {
                $errors[] = 'This slot overlaps with an existing availability slot.';
            }
        }

        if (empty($errors)) {
            db()->prepare('INSERT INTO availability (provider_id,day_of_week,start_time,end_time) VALUES (?,?,?,?)')->execute([$user['id'],$dow,$start,$end]);
            set_flash('success', 'Availability slot added.');
        }

    } elseif ($action === 'delete') {
        $slot_id = intpost('slot_id');
        $stmt = db()->prepare('SELECT id FROM availability WHERE id=? AND provider_id=?');
        $stmt->execute([$slot_id, $user['id']]);
        if ($stmt->fetch()) {
            db()->prepare('DELETE FROM availability WHERE id=?')->execute([$slot_id]);
            set_flash('success', 'Slot removed.');
        }
    }

    if (empty($errors)) {
        header('Location: ' . BASE_URL . '/pages/availability.php'); exit;
    }
}

$stmt = db()->prepare('SELECT * FROM availability WHERE provider_id=? AND is_active=1 ORDER BY day_of_week, start_time');
$stmt->execute([$user['id']]);
$slots = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div style="max-width:700px;margin-inline:auto">
  <div class="section-heading">
    <h1>Manage Availability</h1>
    <a href="<?= BASE_URL ?>/pages/provider_dashboard.php" class="btn btn-ghost">← Dashboard</a>
  </div>
  <p style="margin-bottom:1.5rem;color:var(--ink-muted)">Define the weekly time slots when you are available for tutoring sessions.</p>

  <?php foreach ($errors as $e): ?>
    <div class="alert alert-error"><?= h($e) ?><button class="alert-close" onclick="this.parentElement.remove()">×</button></div>
  <?php endforeach; ?>

  <!-- Add slot form -->
  <div class="card" style="margin-bottom:2rem">
    <h3 style="margin-bottom:1rem">Add a New Slot</h3>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Day <span class="required">*</span></label>
          <select name="day_of_week" class="form-control" required>
            <?php foreach ($days as $i => $d): ?>
              <option value="<?= $i ?>"><?= $d ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">From <span class="required">*</span></label>
          <input type="time" name="start_time" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label">To <span class="required">*</span></label>
          <input type="time" name="end_time" class="form-control" required>
        </div>
      </div>
      <button type="submit" class="btn btn-primary">Add Slot</button>
    </form>
  </div>

  <!-- Existing slots -->
  <h2 style="margin-bottom:1rem">Current Availability</h2>
  <?php if (empty($slots)): ?>
    <div class="empty-state" style="padding:2rem">
      <div class="empty-icon">🗓</div>
      <h3>No availability defined</h3>
      <p>Add slots above so students can book sessions with you.</p>
    </div>
  <?php else: ?>
    <?php
      $by_day = [];
      foreach ($slots as $s) $by_day[$s['day_of_week']][] = $s;
    ?>
    <?php for ($d = 0; $d < 7; $d++): ?>
      <?php if (!isset($by_day[$d])) continue; ?>
      <div style="margin-bottom:1rem">
        <h4 style="margin-bottom:.5rem"><?= $days[$d] ?></h4>
        <div class="slot-grid">
          <?php foreach ($by_day[$d] as $sl): ?>
            <div class="slot-card">
              <div>
                <div class="slot-time"><?= fmt_time('2000-01-01 ' . $sl['start_time']) ?> – <?= fmt_time('2000-01-01 ' . $sl['end_time']) ?></div>
              </div>
              <form method="post" style="display:inline" onsubmit="return confirm('Remove this slot?')">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="slot_id" value="<?= $sl['id'] ?>">
                <button class="btn btn-danger btn-sm" style="padding:.2rem .5rem;font-size:.7rem">✕</button>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endfor; ?>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
