<?php
require_once __DIR__ . '/../config.php';
require_login();

$user   = current_user();
$apt_id = intparam('apt_id');

// Load the most recent pending reschedule request for this appointment
$stmt = db()->prepare(
    'SELECT rr.*, u.name AS requester_name,
            a.client_id, a.provider_id, a.scheduled_at AS current_dt,
            s.title AS service_title
     FROM reschedule_requests rr
     JOIN appointments a ON a.id=rr.appointment_id
     JOIN users u ON u.id=rr.requested_by
     JOIN services s ON s.id=a.service_id
     WHERE rr.appointment_id=? AND rr.status="pending"
     ORDER BY rr.created_at DESC LIMIT 1'
);
$stmt->execute([$apt_id]);
$rr = $stmt->fetch();

if (!$rr) {
    set_flash('info', 'No pending reschedule request for this booking.');
    header('Location: '.BASE_URL.'/pages/my_bookings.php'); exit;
}

// Only the other party (not the requester) can accept/reject
$is_client   = $rr['client_id']   == $user['id'];
$is_provider = $rr['provider_id'] == $user['id'];
$is_admin    = $user['role'] === 'admin';

if (!$is_client && !$is_provider && !$is_admin) {
    set_flash('error','Access denied.'); header('Location: '.BASE_URL.'/pages/my_bookings.php'); exit;
}
if ($rr['requested_by'] == $user['id'] && !$is_admin) {
    set_flash('info','You submitted this request. Waiting for the other party to respond.');
    header('Location: '.BASE_URL.'/pages/my_bookings.php'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $decision = post('decision');

    if ($decision === 'accept') {
        $pdo = db();
        // Update reschedule request
        $pdo->prepare('UPDATE reschedule_requests SET status="accepted" WHERE id=?')->execute([$rr['id']]);
        // Move appointment to new time
        $pdo->prepare('UPDATE appointments SET scheduled_at=?,updated_at=NOW() WHERE id=?')->execute([$rr['new_scheduled_at'],$apt_id]);
        log_status_change($apt_id,$rr['current_dt'],$rr['new_scheduled_at'],$user['id'],'Reschedule accepted');
        // Notify requester
        notify($rr['requested_by'], 'reschedule_accepted', 'Reschedule Accepted',
            'Your reschedule request was accepted. New time: '.date('M j, Y', strtotime($rr['new_scheduled_at'])) . ' · ' . fmt_time($rr['new_scheduled_at']),
            BASE_URL.'/pages/my_bookings.php');
        set_flash('success','Reschedule accepted. Session time updated.');

    } elseif ($decision === 'reject') {
        db()->prepare('UPDATE reschedule_requests SET status="rejected" WHERE id=?')->execute([$rr['id']]);
        notify($rr['requested_by'], 'reschedule_rejected', 'Reschedule Rejected',
            'Your reschedule request was declined. The session remains at the original time.',
            BASE_URL.'/pages/my_bookings.php');
        set_flash('info','Reschedule request declined. Session time unchanged.');
    }

    header('Location: '.BASE_URL.'/pages/my_bookings.php'); exit;
}

$page_title = 'Review Reschedule Request';
include __DIR__ . '/../includes/header.php';
?>

<div style="max-width:520px;margin-inline:auto">
  <h1 style="margin-bottom:.25rem">Reschedule Request</h1>
  <p style="margin-bottom:1.5rem;color:var(--ink-muted)">Review and respond to the reschedule request below.</p>

  <div class="card" style="margin-bottom:1.5rem">
    <h4 style="margin-bottom:.75rem"><?= h($rr['service_title']) ?></h4>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.75rem;font-size:.9rem">
      <div>
        <div style="font-size:.75rem;color:var(--ink-muted);text-transform:uppercase;font-weight:600;letter-spacing:.04em">Requested By</div>
        <div><?= h($rr['requester_name']) ?></div>
      </div>
      <div>
        <div style="font-size:.75rem;color:var(--ink-muted);text-transform:uppercase;font-weight:600;letter-spacing:.04em">Submitted</div>
        <div><?= date('M j, Y', strtotime($rr['created_at'])) . ' · ' . fmt_time($rr['created_at']) ?></div>
      </div>
      <div>
        <div style="font-size:.75rem;color:var(--ink-muted);text-transform:uppercase;font-weight:600;letter-spacing:.04em">Current Time</div>
        <div><?= date('D, M j', strtotime($rr['current_dt'])) . ' · ' . fmt_time($rr['current_dt']) ?></div>
      </div>
      <div>
        <div style="font-size:.75rem;color:var(--ink-muted);text-transform:uppercase;font-weight:600;letter-spacing:.04em">Requested New Time</div>
        <div style="color:var(--terracotta);font-weight:600"><?= date('D, M j', strtotime($rr['new_scheduled_at'])) . ' · ' . fmt_time($rr['new_scheduled_at']) ?></div>
      </div>
    </div>
    <?php if ($rr['reason']): ?>
      <div style="margin-top:.9rem;padding:.75rem;background:var(--cream);border-radius:var(--radius-sm)">
        <div style="font-size:.75rem;color:var(--ink-muted);font-weight:600;margin-bottom:.25rem">REASON</div>
        <p style="font-size:.875rem"><?= h($rr['reason']) ?></p>
      </div>
    <?php endif; ?>
  </div>

  <div style="display:flex;gap:.75rem">
    <form method="post" style="flex:1">
      <?= csrf_field() ?>
      <input type="hidden" name="decision" value="accept">
      <button type="submit" class="btn btn-success" style="width:100%" onclick="return confirm('Accept reschedule to '+<?= json_encode(date('M j, Y', strtotime($rr['new_scheduled_at'])) . ' · ' . fmt_time($rr['new_scheduled_at'])) ?>+'?')">
        ✓ Accept Reschedule
      </button>
    </form>
    <form method="post" style="flex:1">
      <?= csrf_field() ?>
      <input type="hidden" name="decision" value="reject">
      <button type="submit" class="btn btn-danger" style="width:100%" onclick="return confirm('Decline this reschedule request?')">
        ✕ Decline Request
      </button>
    </form>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
