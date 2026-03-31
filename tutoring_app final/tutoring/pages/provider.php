<?php
require_once __DIR__ . '/../config.php';
$page_title = 'Tutor Profile';

$provider_id = intparam('id');
if (!$provider_id) { header('Location: ' . BASE_URL . '/pages/services.php'); exit; }

$stmt = db()->prepare(
    'SELECT u.*, pp.headline, pp.education, pp.experience_yrs, pp.hourly_rate,
            pp.languages, pp.is_approved, pp.rating_avg, pp.rating_count
     FROM users u
     JOIN provider_profiles pp ON pp.user_id = u.id
     WHERE u.id = ? AND u.role = "provider" AND u.is_active = 1'
);
$stmt->execute([$provider_id]);
$provider = $stmt->fetch();
if (!$provider) { set_flash('error','Provider not found.'); header('Location: '.BASE_URL.'/pages/services.php'); exit; }

$page_title = h($provider['name']) . ' — Tutor Profile';

// Services
$stmt = db()->prepare(
    'SELECT s.*, c.name AS category_name, c.icon AS category_icon
     FROM services s JOIN categories c ON c.id = s.category_id
     WHERE s.provider_id = ? AND s.is_active = 1'
);
$stmt->execute([$provider_id]);
$services = $stmt->fetchAll();

// Reviews
$stmt = db()->prepare(
    'SELECT r.*, u.name AS client_name
     FROM reviews r JOIN users u ON u.id = r.client_id
     WHERE r.provider_id = ? AND r.is_visible = 1
     ORDER BY r.created_at DESC LIMIT 10'
);
$stmt->execute([$provider_id]);
$reviews = $stmt->fetchAll();

// Availability (grouped)
$stmt = db()->prepare('SELECT * FROM availability WHERE provider_id = ? AND is_active = 1 ORDER BY day_of_week, start_time');
$stmt->execute([$provider_id]);
$avail = $stmt->fetchAll();
$days = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];

include __DIR__ . '/../includes/header.php';
?>

<div style="max-width:900px;margin-inline:auto">

<!-- Profile header -->
<div class="profile-header">
  <div class="profile-avatar-lg"><?= strtoupper(substr($provider['name'],0,1)) ?></div>
  <div class="profile-info" style="flex:1">
    <h1><?= h($provider['name']) ?></h1>
    <span class="role-badge">Tutor</span>
    <?php if (!$provider['is_approved']): ?>
      <span class="card-badge badge-warning" style="margin-left:.5rem">Pending Approval</span>
    <?php endif; ?>

    <?php if ($provider['headline']): ?>
      <p style="margin-top:.5rem;color:var(--ink-light)"><?= h($provider['headline']) ?></p>
    <?php endif; ?>

    <div class="card-meta" style="margin-top:.75rem">
      <?php if ($provider['location']): ?><span>📍 <?= h($provider['location']) ?></span><?php endif; ?>
      <?php if ($provider['education']): ?><span>🎓 <?= h($provider['education']) ?></span><?php endif; ?>
      <?php if ($provider['experience_yrs']): ?><span>⭐ <?= $provider['experience_yrs'] ?> yrs experience</span><?php endif; ?>
      <?php if ($provider['languages']): ?><span>🗣 <?= h($provider['languages']) ?></span><?php endif; ?>
    </div>

    <?php if ($provider['rating_count'] > 0): ?>
      <div style="display:flex;align-items:center;gap:.75rem;margin-top:.75rem">
        <span class="stars" style="font-size:1.2rem"><?= str_repeat('★',(int)round($provider['rating_avg'])) ?><?= str_repeat('☆',5-(int)round($provider['rating_avg'])) ?></span>
        <span class="rating-num"><?= number_format($provider['rating_avg'],1) ?></span>
        <span class="rating-count">(<?= $provider['rating_count'] ?> reviews)</span>
      </div>
    <?php endif; ?>

    <?php if ($provider['hourly_rate']): ?>
      <div style="margin-top:.75rem;font-size:1.4rem;font-weight:700;color:var(--terracotta)">
        €<?= number_format($provider['hourly_rate'],0) ?>/hr
      </div>
    <?php endif; ?>
  </div>

  <?php if (is_logged_in() && current_user()['role'] === 'client'): ?>
    <div style="display:flex;flex-direction:column;gap:.5rem">
      <a href="<?= BASE_URL ?>/pages/messages.php?compose=<?= $provider_id ?>" class="btn btn-ghost">✉ Message</a>
    </div>
  <?php endif; ?>
</div>

<!-- Bio -->
<?php if ($provider['bio']): ?>
  <div class="card" style="margin-bottom:1.5rem">
    <h3 style="margin-bottom:.75rem">About</h3>
    <p style="line-height:1.7"><?= nl2br(h($provider['bio'])) ?></p>
  </div>
<?php endif; ?>

<!-- Services offered -->
<?php if ($services): ?>
  <div class="section-heading">
    <h2>Services Offered</h2>
  </div>
  <div class="grid-2" style="margin-bottom:2rem">
    <?php foreach ($services as $svc): ?>
      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:.5rem">
          <span class="card-badge badge-primary"><?= $svc['category_icon'] ?> <?= h($svc['category_name']) ?></span>
          <span style="font-weight:700;color:var(--terracotta)">€<?= number_format($svc['price'],0) ?></span>
        </div>
        <h4 style="margin-bottom:.4rem"><?= h($svc['title']) ?></h4>
        <?php if ($svc['description']): ?>
          <p style="font-size:.85rem;color:var(--ink-muted);margin-bottom:.75rem"><?= h($svc['description']) ?></p>
        <?php endif; ?>
        <div class="card-meta" style="margin-bottom:.75rem">
          <span>⏱ <?= $svc['duration_min'] ?> min</span>
          <span><?= ucfirst($svc['mode']) ?></span>
        </div>
        <?php if (is_logged_in() && current_user()['role'] === 'client'): ?>
          <a href="<?= BASE_URL ?>/pages/book.php?service_id=<?= $svc['id'] ?>" class="btn btn-primary btn-sm">Book This</a>
        <?php elseif (!is_logged_in()): ?>
          <a href="<?= BASE_URL ?>/pages/login.php" class="btn btn-outline btn-sm">Log In to Book</a>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<!-- Availability -->
<?php if ($avail): ?>
  <div class="section-heading"><h2>Availability</h2></div>
  <div class="slot-grid" style="margin-bottom:2rem">
    <?php foreach ($avail as $slot): ?>
      <div class="slot-card">
        <div>
          <div class="slot-day"><?= $days[$slot['day_of_week']] ?></div>
          <div class="slot-time"><?= fmt_time('2000-01-01 ' . $slot['start_time']) ?> – <?= fmt_time('2000-01-01 ' . $slot['end_time']) ?></div>
        </div>
        <span class="card-badge badge-success">Available</span>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<!-- Reviews -->
<?php if ($reviews): ?>
  <div class="section-heading"><h2>Reviews</h2></div>
  <div style="display:flex;flex-direction:column;gap:1rem;margin-bottom:2rem">
    <?php foreach ($reviews as $rev): ?>
      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:flex-start">
          <div>
            <strong><?= h($rev['client_name']) ?></strong>
            <div class="stars" style="font-size:.9rem"><?= str_repeat('★',$rev['rating']) ?><?= str_repeat('☆',5-$rev['rating']) ?></div>
          </div>
          <small style="color:var(--ink-muted)"><?= date('M j, Y', strtotime($rev['created_at'])) ?></small>
        </div>
        <?php if ($rev['comment']): ?>
          <p style="margin-top:.6rem;font-size:.9rem"><?= h($rev['comment']) ?></p>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

</div><!-- /container -->

<?php include __DIR__ . '/../includes/footer.php'; ?>
