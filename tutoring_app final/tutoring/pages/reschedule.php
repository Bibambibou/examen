<?php
require_once __DIR__ . '/../config.php';
require_login();

$user   = current_user();
$apt_id = intparam('apt_id');
$errors = [];

// Load appointment — must belong to user
$stmt = db()->prepare('SELECT * FROM appointments WHERE id=?');
$stmt->execute([$apt_id]);
$apt = $stmt->fetch();

if (!$apt) { set_flash('error','Appointment not found.'); header('Location: '.BASE_URL.'/pages/my_bookings.php'); exit; }

$is_client   = $apt['client_id']   == $user['id'];
$is_provider = $apt['provider_id'] == $user['id'];
$is_admin    = $user['role'] === 'admin';

if (!$is_client && !$is_provider && !$is_admin) {
    set_flash('error','Access denied.'); header('Location: '.BASE_URL.'/pages/my_bookings.php'); exit;
}

if (!in_array($apt['status'], ['requested','confirmed'])) {
    set_flash('error','Only pending or confirmed sessions can be rescheduled.');
    header('Location: '.BASE_URL.'/pages/my_bookings.php'); exit;
}

// Check lead time: must be > 24 hours before session
$session_dt = new DateTime($apt['scheduled_at']);
$diff_hours = (new DateTime())->diff($session_dt)->h + (new DateTime())->diff($session_dt)->days * 24;
if ($diff_hours < 24) {
    set_flash('error','Rescheduling must be requested at least 24 hours before the session.');
    header('Location: '.BASE_URL.'/pages/my_bookings.php'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $new_dt = post('new_scheduled_at');
    $reason = post('reason');

    if (empty($new_dt)) $errors[] = 'New date/time is required.';
    if (empty($reason)) $errors[] = 'Please provide a reason for rescheduling.';

    if (empty($errors)) {
        $dt = DateTime::createFromFormat('Y-m-d\TH:i', $new_dt);
        if (!$dt || $dt <= new DateTime()) $errors[] = 'New time must be in the future.';
    }

    if (empty($errors)) {
        // Check for overlap
        $ov = db()->prepare(
            'SELECT COUNT(*) FROM appointments
             WHERE provider_id=? AND status IN ("requested","confirmed") AND id != ?
               AND scheduled_at < ? AND DATE_ADD(scheduled_at, INTERVAL duration_min MINUTE) > ?'
        );
        $end = (clone $dt)->modify('+'.$apt['duration_min'].' minutes');
        $ov->execute([$apt['provider_id'], $apt_id, $end->format('Y-m-d H:i:s'), $dt->format('Y-m-d H:i:s')]);
        if ($ov->fetchColumn() > 0) $errors[] = 'New time conflicts with another booking.';
    }

    if (empty($errors)) {
        db()->prepare('INSERT INTO reschedule_requests (appointment_id,requested_by,new_scheduled_at,reason) VALUES (?,?,?,?)')
           ->execute([$apt_id, $user['id'], $dt->format('Y-m-d H:i:s'), $reason]);

        // Notify other party
        $notify_id = $is_provider ? $apt['client_id'] : $apt['provider_id'];
        notify($notify_id, 'reschedule_requested', 'Reschedule Request',
            $user['name'].' wants to reschedule the session to '.$dt->format('M j, Y H:i').'.',
            BASE_URL.'/pages/reschedule_review.php?apt_id='.$apt_id);

        set_flash('success','Reschedule request sent. The other party will be notified.');
        header('Location: '.BASE_URL.'/pages/my_bookings.php'); exit;
    }
}

// Load service + partner info
$stmt = db()->prepare(
    'SELECT s.title AS service_title,
            c.name  AS client_name, p.name AS provider_name
     FROM appointments a
     JOIN services s ON s.id=a.service_id
     JOIN users c ON c.id=a.client_id
     JOIN users p ON p.id=a.provider_id
     WHERE a.id=?'
);
$stmt->execute([$apt_id]);
$info = $stmt->fetch();

$page_title = 'Reschedule Session';
include __DIR__ . '/../includes/header.php';
?>

<div style="max-width:540px;margin-inline:auto">
  <h1 style="margin-bottom:.25rem">Reschedule Session</h1>
  <p style="margin-bottom:1.5rem;color:var(--ink-muted)">Request a new time for this session.</p>

  <div class="card" style="margin-bottom:1.25rem;background:var(--cream)">
    <strong><?= h($info['service_title']) ?></strong>
    <p style="font-size:.85rem;color:var(--ink-muted)">
      <?= h($info['client_name']) ?> ↔ <?= h($info['provider_name']) ?><br>
      Current time: <?= date('D, M j', strtotime($apt['scheduled_at'])) . ' · ' . fmt_time($apt['scheduled_at']) ?>
    </p>
  </div>

  <?php foreach ($errors as $e): ?>
    <div class="alert alert-error"><?= h($e) ?><button class="alert-close" onclick="this.parentElement.remove()">×</button></div>
  <?php endforeach; ?>

  <div class="card">
    <form method="post">
      <?= csrf_field() ?>
      <div class="form-group">
        <label class="form-label">New Date & Time <span class="required">*</span></label>
        <input type="datetime-local" name="new_scheduled_at" class="form-control"
               value="<?= h(post('new_scheduled_at')) ?>"
               min="<?= date('Y-m-d\T', strtotime('+25 hours')) . ' · ' . fmt_time('+25 hours') ?>" required>
      </div>
      <div class="form-group">
        <label class="form-label">Reason <span class="required">*</span></label>
        <textarea name="reason" class="form-control" required placeholder="Why do you need to reschedule?"><?= h(post('reason')) ?></textarea>
      </div>
      <div style="display:flex;gap:.5rem;justify-content:flex-end">
        <a href="<?= BASE_URL ?>/pages/my_bookings.php" class="btn btn-ghost">Cancel</a>
        <button type="submit" class="btn btn-primary">Send Request</button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
