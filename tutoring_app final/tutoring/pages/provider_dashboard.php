<?php
require_once __DIR__ . '/../config.php';
require_role('provider', 'admin');

$user = current_user();
$page_title = 'Provider Dashboard';

// Fetch provider profile
$stmt = db()->prepare('SELECT * FROM provider_profiles WHERE user_id=?');
$stmt->execute([$user['id']]);
$profile = $stmt->fetch();

// Stats
$stmt = db()->prepare('SELECT status, COUNT(*) AS n FROM appointments WHERE provider_id=? GROUP BY status');
$stmt->execute([$user['id']]);
$stats = array_column($stmt->fetchAll(), 'n', 'status');

$stmt = db()->prepare('SELECT COALESCE(SUM(price),0) AS earnings FROM appointments WHERE provider_id=? AND status="completed"');
$stmt->execute([$user['id']]);
$earnings = $stmt->fetchColumn();

// Pending bookings
$stmt = db()->prepare(
    'SELECT a.*, s.title AS service_title, u.name AS client_name, u.email AS client_email
     FROM appointments a
     JOIN services s ON s.id=a.service_id
     JOIN users u ON u.id=a.client_id
     WHERE a.provider_id=? AND a.status="requested"
     ORDER BY a.scheduled_at ASC'
);
$stmt->execute([$user['id']]);
$pending = $stmt->fetchAll();

// Upcoming confirmed
$stmt = db()->prepare(
    'SELECT a.*, s.title AS service_title, u.name AS client_name
     FROM appointments a
     JOIN services s ON s.id=a.service_id
     JOIN users u ON u.id=a.client_id
     WHERE a.provider_id=? AND a.status="confirmed" AND a.scheduled_at>=NOW()
     ORDER BY a.scheduled_at ASC LIMIT 5'
);
$stmt->execute([$user['id']]);
$confirmed = $stmt->fetchAll();

// Recent notifications
$stmt = db()->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 5');
$stmt->execute([$user['id']]);
$notifs = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:1rem;margin-bottom:1.5rem">
  <div>
    <h1>Provider Dashboard</h1>
    <p>Welcome back, <?= h($user['name']) ?></p>
  </div>
  <?php if ($profile && !$profile['is_approved']): ?>
    <div class="alert alert-warning" style="margin:0">Your account is pending admin approval.</div>
  <?php endif; ?>
</div>

<!-- Stats -->
<div class="stat-grid">
  <div class="stat-card">
    <div class="stat-num"><?= $stats['requested'] ?? 0 ?></div>
    <div class="stat-label">Pending Requests</div>
  </div>
  <div class="stat-card">
    <div class="stat-num"><?= $stats['confirmed'] ?? 0 ?></div>
    <div class="stat-label">Confirmed</div>
  </div>
  <div class="stat-card">
    <div class="stat-num"><?= $stats['completed'] ?? 0 ?></div>
    <div class="stat-label">Completed</div>
  </div>
  <div class="stat-card">
    <div class="stat-num">€<?= number_format($earnings,0) ?></div>
    <div class="stat-label">Total Earned</div>
  </div>
  <div class="stat-card">
    <div class="stat-num"><?= $profile ? number_format($profile['rating_avg'],1) : '—' ?></div>
    <div class="stat-label">Avg Rating</div>
  </div>
</div>

<div class="grid-sidebar" style="gap:1.5rem">
  <div>
    <!-- Quick links -->
    <div class="card" style="margin-bottom:1rem;background:var(--cream)">
      <h4 style="margin-bottom:.75rem">Manage</h4>
      <div style="display:flex;flex-direction:column;gap:.5rem">
        <a href="<?= BASE_URL ?>/pages/my_services.php" class="btn btn-primary">📚 My Services</a>
        <a href="<?= BASE_URL ?>/pages/availability.php" class="btn btn-ghost">🗓 Availability</a>
        <a href="<?= BASE_URL ?>/pages/my_bookings.php" class="btn btn-ghost">📅 All Sessions</a>
        <a href="<?= BASE_URL ?>/pages/profile.php" class="btn btn-ghost">👤 Edit Profile</a>
        <a href="<?= BASE_URL ?>/pages/messages.php" class="btn btn-ghost">✉ Messages</a>
        <a href="<?= BASE_URL ?>/pages/provider.php?id=<?= $user['id'] ?>" class="btn btn-ghost">👁 View Public Profile</a>
      </div>
    </div>

    <!-- Recent notifications -->
    <div class="section-heading"><h2>Notifications</h2></div>
    <?php if (empty($notifs)): ?>
      <p style="color:var(--ink-muted);font-size:.875rem">No notifications.</p>
    <?php else: ?>
      <div class="notif-list">
        <?php foreach ($notifs as $n): ?>
          <div class="notif-item <?= $n['is_read'] ? '' : 'unread' ?>">
            <div class="notif-dot"></div>
            <div class="notif-body">
              <div class="notif-title"><?= h($n['title']) ?></div>
              <?php if ($n['body']): ?><div class="notif-text"><?= h($n['body']) ?></div><?php endif; ?>
            </div>
            <div class="notif-time"><?= date('M j', strtotime($n['created_at'])) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div>
    <!-- Pending requests -->
    <?php if ($pending): ?>
      <div class="section-heading">
        <h2>Pending Requests <span class="badge"><?= count($pending) ?></span></h2>
      </div>
      <?php foreach ($pending as $apt): ?>
        <div class="card" style="margin-bottom:.75rem;border-left:3px solid var(--terracotta)">
          <div style="display:flex;justify-content:space-between;align-items:flex-start">
            <div>
              <h4><?= h($apt['service_title']) ?></h4>
              <p style="font-size:.85rem;color:var(--ink-muted)">from <?= h($apt['client_name']) ?></p>
              <p style="font-size:.85rem;margin-top:.3rem">📅 <?= date('D d M Y', strtotime($apt['scheduled_at'])) . ' · ' . fmt_time($apt['scheduled_at']) ?></p>
              <p style="font-size:.85rem">💻 <?= ucfirst($apt['mode']) ?> · €<?= number_format($apt['price'],2) ?></p>
              <?php if ($apt['notes']): ?>
                <p style="font-size:.8rem;color:var(--ink-muted);margin-top:.3rem;font-style:italic">"<?= h(substr($apt['notes'],0,80)) ?><?= strlen($apt['notes'])>80?'…':'' ?>"</p>
              <?php endif; ?>
            </div>
          </div>
          <div style="display:flex;gap:.5rem;margin-top:.75rem">
            <form method="post" action="<?= BASE_URL ?>/pages/my_bookings.php" style="display:inline">
              <?= csrf_field() ?>
              <input type="hidden" name="apt_id" value="<?= $apt['id'] ?>">
              <input type="hidden" name="action" value="confirmed">
              <button class="btn btn-success btn-sm" onclick="return confirm('Confirm this session?')">✓ Confirm</button>
            </form>
            <button class="btn btn-danger btn-sm"
              onclick="openModal('pcancel-<?= $apt['id'] ?>')">✕ Decline</button>
          </div>
          <!-- Cancel modal inline -->
          <div id="pcancel-<?= $apt['id'] ?>" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1050;align-items:center;justify-content:center">
            <div style="background:var(--white);border-radius:var(--radius-md);padding:2rem;max-width:440px;width:90%">
              <h3 style="margin-bottom:.75rem">Decline Booking</h3>
              <form method="post" action="<?= BASE_URL ?>/pages/my_bookings.php">
                <?= csrf_field() ?>
                <input type="hidden" name="apt_id" value="<?= $apt['id'] ?>">
                <input type="hidden" name="action" value="cancelled">
                <div class="form-group">
                  <label class="form-label">Reason <span class="required">*</span></label>
                  <textarea name="cancel_reason" class="form-control" required placeholder="Why are you declining?"></textarea>
                </div>
                <div style="display:flex;gap:.5rem;justify-content:flex-end">
                  <button type="button" class="btn btn-ghost" onclick="closeModal('pcancel-<?= $apt['id'] ?>')">Back</button>
                  <button type="submit" class="btn btn-danger">Decline</button>
                </div>
              </form>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>

    <!-- Upcoming -->
    <div class="section-heading" style="margin-top:1rem">
      <h2>Upcoming Confirmed</h2>
      <a href="<?= BASE_URL ?>/pages/my_bookings.php" class="btn btn-ghost btn-sm">All</a>
    </div>
    <?php if (empty($confirmed)): ?>
      <div class="card" style="text-align:center;padding:1.5rem">
        <p style="color:var(--ink-muted);font-size:.875rem">No upcoming confirmed sessions.</p>
      </div>
    <?php else: ?>
      <?php foreach ($confirmed as $apt): ?>
        <div class="card" style="margin-bottom:.75rem">
          <h4><?= h($apt['service_title']) ?></h4>
          <p style="font-size:.85rem;color:var(--ink-muted)">with <?= h($apt['client_name']) ?></p>
          <p style="font-size:.85rem;margin-top:.3rem">📅 <?= date('D d M Y', strtotime($apt['scheduled_at'])) . ' · ' . fmt_time($apt['scheduled_at']) ?></p>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<!-- ── Reviews management ─────────────────────────────────── -->
<?php
$rev_stmt = db()->prepare(
    'SELECT r.*,u.name AS client_name,a.scheduled_at
     FROM reviews r
     JOIN users u ON u.id=r.client_id
     JOIN appointments a ON a.id=r.appointment_id
     WHERE r.provider_id=?
     ORDER BY r.created_at DESC LIMIT 20'
);
$rev_stmt->execute([$user['id']]);
$my_reviews = $rev_stmt->fetchAll();
?>

<?php if ($my_reviews): ?>
<div style="margin-top:2rem">
  <div class="section-heading"><h2>Mes Avis reçus</h2></div>
  <div style="display:flex;flex-direction:column;gap:.75rem">
    <?php foreach ($my_reviews as $rev): ?>
      <div class="card" style="border-left:3px solid <?= $rev['is_visible']?'var(--gold)':'var(--error)' ?>">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:.5rem">
          <div style="flex:1">
            <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:.3rem">
              <span class="stars" style="font-size:.9rem"><?= str_repeat('★',$rev['rating']) ?><?= str_repeat('☆',5-$rev['rating']) ?></span>
              <strong style="font-size:.9rem"><?= h($rev['client_name']) ?></strong>
              <span style="font-size:.75rem;color:var(--ink-muted)">· <?= date('d M Y',strtotime($rev['created_at'])) ?></span>
              <?php if (!$rev['is_visible']): ?>
                <span class="card-badge badge-error" style="font-size:.7rem">Masqué</span>
              <?php endif; ?>
            </div>
            <?php if ($rev['comment']): ?>
              <p style="font-size:.875rem;font-style:italic;color:var(--ink-light)">"<?= h($rev['comment']) ?>"</p>
            <?php else: ?>
              <p style="font-size:.8rem;color:var(--ink-muted)">Aucun commentaire.</p>
            <?php endif; ?>
          </div>
          <!-- Provider can flag a review for moderation -->
          <a href="<?= BASE_URL ?>/pages/messages.php?compose=1" class="btn btn-ghost btn-sm" style="font-size:.75rem">
            🚩 Signaler
          </a>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
