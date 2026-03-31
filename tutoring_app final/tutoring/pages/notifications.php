<?php
require_once __DIR__ . '/../config.php';
require_login();

$user = current_user();
$page_title = 'Notifications';

// Mark all as read
db()->prepare('UPDATE notifications SET is_read=1 WHERE user_id=?')->execute([$user['id']]);

$stmt = db()->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 50');
$stmt->execute([$user['id']]);
$notifs = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div style="max-width:680px;margin-inline:auto">
  <div class="section-heading">
    <h1>Notifications</h1>
    <?php if ($notifs): ?>
      <form method="post" action="<?= BASE_URL ?>/pages/notifications.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="clear">
        <button class="btn btn-ghost btn-sm" onclick="return confirm('Clear all notifications?')">Clear All</button>
      </form>
    <?php endif; ?>
  </div>

  <?php if (empty($notifs)): ?>
    <div class="empty-state">
      <div class="empty-icon">🔔</div>
      <h3>No notifications</h3>
      <p>You're all caught up! Notifications about your bookings will appear here.</p>
    </div>
  <?php else: ?>
    <div class="notif-list">
      <?php foreach ($notifs as $n): ?>
        <div class="notif-item">
          <div class="notif-dot" style="background:var(--parchment)"></div>
          <div class="notif-body">
            <div class="notif-title"><?= h($n['title']) ?></div>
            <?php if ($n['body']): ?><div class="notif-text"><?= h($n['body']) ?></div><?php endif; ?>
            <?php if ($n['link']): ?><a href="<?= h($n['link']) ?>" style="font-size:.8rem;margin-top:.25rem;display:inline-block">View →</a><?php endif; ?>
          </div>
          <div class="notif-time" style="white-space:nowrap"><?= date('M j, H:i', strtotime($n['created_at'])) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php
// Handle clear action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'clear') {
    verify_csrf();
    db()->prepare('DELETE FROM notifications WHERE user_id=?')->execute([$user['id']]);
    set_flash('success','All notifications cleared.');
    header('Location: '.BASE_URL.'/pages/notifications.php'); exit;
}
include __DIR__ . '/../includes/footer.php'; ?>
