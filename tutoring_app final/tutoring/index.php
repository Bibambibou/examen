<?php
require_once __DIR__ . '/config.php';
$page_title = 'Expert Peer Tutoring';

// Fetch featured approved providers
$providers = db()->query(
    'SELECT u.id, u.name, u.location, pp.headline, pp.hourly_rate, pp.rating_avg, pp.rating_count,
            pp.is_approved
     FROM users u
     JOIN provider_profiles pp ON pp.user_id = u.id
     WHERE u.role = "provider" AND u.is_active = 1 AND pp.is_approved = 1
     ORDER BY pp.rating_avg DESC LIMIT 6'
)->fetchAll();

$categories = db()->query('SELECT * FROM categories ORDER BY name')->fetchAll();
$total_providers = db()->query('SELECT COUNT(*) FROM provider_profiles WHERE is_approved=1')->fetchColumn();
$total_sessions  = db()->query('SELECT COUNT(*) FROM appointments WHERE status="completed"')->fetchColumn();

include __DIR__ . '/includes/header.php';
?>

<div style="margin-top: -2rem; margin-bottom: 0;"><!-- cancel container padding -->

<!-- Hero -->
<section class="home-hero">
  <div class="container">
    <p class="section-label">Peer Tutoring Platform</p>
    <h1>Learn from <em>passionate</em><br>student tutors</h1>
    <p>Connect with expert tutors in maths, sciences, languages, and coding. Book sessions that fit your schedule.</p>
    <div class="hero-actions">
      <a href="<?= BASE_URL ?>/pages/services.php" class="btn btn-primary btn-lg">Browse Tutors</a>
      <a href="<?= BASE_URL ?>/pages/register.php?role=provider" class="btn btn-ghost btn-lg" style="color:#fff;border-color:rgba(255,255,255,.4)">Become a Tutor</a>
    </div>
    <div style="display:flex;gap:3rem;justify-content:center;margin-top:3rem;color:rgba(255,255,255,.8);">
      <div style="text-align:center">
        <div style="font-family:var(--font-serif);font-size:2.2rem;color:var(--terra-light)"><?= $total_providers ?>+</div>
        <div style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em">Expert Tutors</div>
      </div>
      <div style="text-align:center">
        <div style="font-family:var(--font-serif);font-size:2.2rem;color:var(--terra-light)"><?= $total_sessions ?>+</div>
        <div style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em">Sessions Completed</div>
      </div>
      <div style="text-align:center">
        <div style="font-family:var(--font-serif);font-size:2.2rem;color:var(--terra-light)"><?= count($categories) ?>+</div>
        <div style="font-size:.8rem;text-transform:uppercase;letter-spacing:.08em">Subject Areas</div>
      </div>
    </div>
  </div>
</section>

</div><!-- /cancel container -->

<div class="container">

<!-- Categories -->
<section class="section">
  <p class="section-label">Subjects</p>
  <h2 class="section-title">Browse by Category</h2>
  <div class="cat-grid">
    <?php foreach ($categories as $cat): ?>
      <a href="<?= BASE_URL ?>/pages/services.php?category_id=<?= $cat['id'] ?>" class="cat-pill">
        <?= $cat['icon'] ?> <?= h($cat['name']) ?>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<!-- How it works -->
<section class="section" style="background:var(--cream-dark);border-radius:var(--radius-xl);padding:2.5rem;">
  <p class="section-label" style="text-align:center">How It Works</p>
  <h2 class="section-title" style="text-align:center">Three steps to your first session</h2>
  <div class="step-grid">
    <div class="step-item">
      <div class="step-num">1</div>
      <h3>Browse &amp; Choose</h3>
      <p>Search tutors by subject, price, and availability. Read reviews and profiles.</p>
    </div>
    <div class="step-item">
      <div class="step-num">2</div>
      <h3>Book a Session</h3>
      <p>Pick an available slot that suits you. Add session notes and confirm your booking.</p>
    </div>
    <div class="step-item">
      <div class="step-num">3</div>
      <h3>Learn &amp; Review</h3>
      <p>Attend your session online or in-person. Leave a review to help other students.</p>
    </div>
  </div>
</section>

<!-- Featured tutors -->
<section class="section">
  <div class="section-heading">
    <div>
      <p class="section-label">Top Rated</p>
      <h2 class="section-title">Featured Tutors</h2>
    </div>
    <a href="<?= BASE_URL ?>/pages/services.php" class="btn btn-ghost">View All →</a>
  </div>

  <div class="grid-3">
    <?php foreach ($providers as $p): ?>
      <a href="<?= BASE_URL ?>/pages/provider.php?id=<?= $p['id'] ?>" class="card card-link provider-card" style="text-decoration:none;color:inherit">
        <div class="provider-avatar"><?= strtoupper(substr($p['name'], 0, 1)) ?></div>
        <h3 class="card-title" style="font-size:1.1rem"><?= h($p['name']) ?></h3>
        <?php if ($p['headline']): ?>
          <p style="font-size:.85rem;color:var(--ink-muted);margin-bottom:.75rem"><?= h($p['headline']) ?></p>
        <?php endif; ?>
        <div class="card-meta" style="margin-bottom:.75rem">
          <?php if ($p['location']): ?><span>📍 <?= h($p['location']) ?></span><?php endif; ?>
          <?php if ($p['rating_count'] > 0): ?>
            <span class="stars"><?= str_repeat('★', (int)round($p['rating_avg'])) ?><?= str_repeat('☆', 5-(int)round($p['rating_avg'])) ?></span>
            <span><?= number_format($p['rating_avg'],1) ?> (<?= $p['rating_count'] ?>)</span>
          <?php endif; ?>
        </div>
        <?php if ($p['hourly_rate']): ?>
          <div class="service-price">€<?= number_format($p['hourly_rate'],0) ?><span style="font-size:.8rem;font-weight:400;color:var(--ink-muted)">/hr</span></div>
        <?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<!-- CTA -->
<section class="section" style="text-align:center;padding-block:4rem;">
  <p class="section-label">Join Today</p>
  <h2 class="section-title">Ready to start learning?</h2>
  <p class="section-sub" style="margin-inline:auto;margin-bottom:1.5rem">Create a free account and book your first session in minutes.</p>
  <a href="<?= BASE_URL ?>/pages/register.php" class="btn btn-primary btn-lg">Create Free Account</a>
</section>

</div><!-- /.container -->

<?php include __DIR__ . '/includes/footer.php'; ?>
