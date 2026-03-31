<?php
require_once __DIR__ . '/../config.php';
require_role('client', 'admin');

$user = current_user();
$page_title = 'Dashboard';

// Redirect providers to their dashboard
if ($user['role'] === 'provider') {
    header('Location: ' . BASE_URL . '/pages/provider_dashboard.php'); exit;
}

// Stats
$stmt = db()->prepare('SELECT status, COUNT(*) AS n FROM appointments WHERE client_id=? GROUP BY status');
$stmt->execute([$user['id']]);
$stats = array_column($stmt->fetchAll(), 'n', 'status');

// Upcoming
$stmt = db()->prepare(
    'SELECT a.*, s.title AS service_title, u.name AS provider_name
     FROM appointments a
     JOIN services s ON s.id=a.service_id
     JOIN users u ON u.id=a.provider_id
     WHERE a.client_id=? AND a.status IN ("requested","confirmed") AND a.scheduled_at >= NOW()
     ORDER BY a.scheduled_at ASC LIMIT 5'
);
$stmt->execute([$user['id']]);
$upcoming = $stmt->fetchAll();

// Recent notifications
$stmt = db()->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 5');
$stmt->execute([$user['id']]);
$notifs = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<h1 style="margin-bottom:1.5rem">Welcome, <?= h(explode(' ',$user['name'])[0]) ?> 👋</h1>

<!-- Stats -->
<div class="stat-grid">
  <div class="stat-card">
    <div class="stat-num"><?= $stats['requested'] ?? 0 ?></div>
    <div class="stat-label">Pending</div>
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
    <div class="stat-num"><?= $stats['cancelled'] ?? 0 ?></div>
    <div class="stat-label">Cancelled</div>
  </div>
</div>

<div class="grid-sidebar" style="gap:1.5rem">
  <!-- Upcoming sessions -->
  <div>
    <div class="section-heading">
      <h2>Upcoming Sessions</h2>
      <a href="<?= BASE_URL ?>/pages/my_bookings.php" class="btn btn-ghost btn-sm">View All</a>
    </div>
    <?php if (empty($upcoming)): ?>
      <div class="card" style="text-align:center;padding:2rem">
        <p style="color:var(--ink-muted)">No upcoming sessions.</p>
        <a href="<?= BASE_URL ?>/pages/services.php" class="btn btn-primary btn-sm" style="margin-top:.75rem">Browse Tutors</a>
      </div>
    <?php else: ?>
      <?php foreach ($upcoming as $apt): ?>
        <div class="card" style="margin-bottom:.75rem">
          <div style="display:flex;justify-content:space-between;align-items:flex-start">
            <div>
              <h4><?= h($apt['service_title']) ?></h4>
              <p style="font-size:.85rem;color:var(--ink-muted)">with <?= h($apt['provider_name']) ?></p>
              <p style="font-size:.85rem;margin-top:.3rem">📅 <?= date('D d M Y', strtotime($apt['scheduled_at'])) . ' · ' . fmt_time($apt['scheduled_at']) ?></p>
            </div>
            <span class="card-badge status-<?= $apt['status'] ?>"><?= ucfirst($apt['status']) ?></span>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>

    <!-- Quick actions -->
    <div class="card" style="margin-top:1rem;background:var(--cream)">
      <h4 style="margin-bottom:.75rem">Quick Actions</h4>
      <div style="display:flex;flex-direction:column;gap:.5rem">
        <a href="<?= BASE_URL ?>/pages/services.php" class="btn btn-primary">🔍 Find a Tutor</a>
        <a href="<?= BASE_URL ?>/pages/my_bookings.php" class="btn btn-ghost">📅 All My Bookings</a>
        <a href="<?= BASE_URL ?>/pages/messages.php" class="btn btn-ghost">✉ Messages</a>
        <a href="<?= BASE_URL ?>/pages/profile.php" class="btn btn-ghost">👤 Edit Profile</a>
      </div>
    </div>
  </div>

  <!-- Recent notifications -->
  <div>
    <div class="section-heading">
      <h2>Notifications</h2>
      <a href="<?= BASE_URL ?>/pages/notifications.php" class="btn btn-ghost btn-sm">View All</a>
    </div>
    <?php if (empty($notifs)): ?>
      <div class="card" style="text-align:center;padding:2rem">
        <p style="color:var(--ink-muted)">No notifications yet.</p>
      </div>
    <?php else: ?>
      <div class="notif-list">
        <?php foreach ($notifs as $n): ?>
          <div class="notif-item <?= $n['is_read'] ? '' : 'unread' ?>">
            <div class="notif-dot"></div>
            <div class="notif-body">
              <div class="notif-title"><?= h($n['title']) ?></div>
              <?php if ($n['body']): ?><div class="notif-text"><?= h($n['body']) ?></div><?php endif; ?>
              <?php if ($n['link']): ?><a href="<?= h($n['link']) ?>" style="font-size:.8rem">View →</a><?php endif; ?>
            </div>
            <div class="notif-time"><?= date('M j', strtotime($n['created_at'])) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
