<?php
require_once __DIR__ . '/../config.php';
$page_title = 'Browse Services';

// Filters
$cat_id   = intparam('category_id');
$location = get_param('location');
$mode     = get_param('mode');
$search   = get_param('q');

$where  = ['u.is_active = 1', 'u.role = "provider"', 'pp.is_approved = 1', 's.is_active = 1'];
$params = [];

if ($cat_id)  { $where[] = 's.category_id = ?'; $params[] = $cat_id; }
if ($location){ $where[] = 'u.location LIKE ?'; $params[] = '%' . $location . '%'; }
if ($mode && in_array($mode, ['online','in-person','both'])) { $where[] = 's.mode IN ("' . $mode . '","both")'; }
if ($search)  { $where[] = '(s.title LIKE ? OR s.description LIKE ? OR u.name LIKE ?)'; $params = array_merge($params, ["%$search%","%$search%","%$search%"]); }

$sql = 'SELECT s.*, u.name AS provider_name, u.location, pp.rating_avg, pp.rating_count, pp.is_approved,
               c.name AS category_name, c.icon AS category_icon
        FROM services s
        JOIN users u ON u.id = s.provider_id
        JOIN provider_profiles pp ON pp.user_id = s.provider_id
        JOIN categories c ON c.id = s.category_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY pp.rating_avg DESC, s.created_at DESC';

$stmt = db()->prepare($sql);
$stmt->execute($params);
$services = $stmt->fetchAll();

$categories = db()->query('SELECT * FROM categories ORDER BY name')->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="page-hero">
  <div class="container">
    <h1>Find Your Tutor</h1>
    <p>Browse <?= count($services) ?> tutoring service<?= count($services) !== 1 ? 's' : '' ?> from verified expert tutors.</p>
  </div>
</div>

<!-- Filters -->
<form method="get" class="filter-bar" style="margin-top:1.5rem">
  <div class="form-group">
    <label class="form-label">Search</label>
    <input type="text" name="q" class="form-control" placeholder="Subject, tutor name…" value="<?= h($search) ?>">
  </div>
  <div class="form-group">
    <label class="form-label">Category</label>
    <select name="category_id" class="form-control">
      <option value="">All Categories</option>
      <?php foreach ($categories as $c): ?>
        <option value="<?= $c['id'] ?>" <?= ($cat_id == $c['id']) ? 'selected' : '' ?>>
          <?= $c['icon'] ?> <?= h($c['name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="form-group">
    <label class="form-label">Location</label>
    <input type="text" name="location" class="form-control" placeholder="City…" value="<?= h($location) ?>">
  </div>
  <div class="form-group">
    <label class="form-label">Mode</label>
    <select name="mode" class="form-control">
      <option value="">Any Mode</option>
      <option value="online" <?= ($mode==='online') ? 'selected' : '' ?>>Online</option>
      <option value="in-person" <?= ($mode==='in-person') ? 'selected' : '' ?>>In-Person</option>
    </select>
  </div>
  <button type="submit" class="btn btn-primary">Filter</button>
  <a href="<?= BASE_URL ?>/pages/services.php" class="btn btn-ghost">Reset</a>
</form>

<!-- Category quick-links -->
<div class="cat-grid" style="margin-bottom:2rem">
  <a href="<?= BASE_URL ?>/pages/services.php" class="cat-pill <?= !$cat_id ? 'active' : '' ?>">All</a>
  <?php foreach ($categories as $c): ?>
    <a href="<?= BASE_URL ?>/pages/services.php?category_id=<?= $c['id'] ?>" class="cat-pill <?= ($cat_id == $c['id']) ? 'active' : '' ?>">
      <?= $c['icon'] ?> <?= h($c['name']) ?>
    </a>
  <?php endforeach; ?>
</div>

<?php if (empty($services)): ?>
  <div class="empty-state">
    <div class="empty-icon">🔍</div>
    <h3>No services found</h3>
    <p>Try adjusting your filters or <a href="<?= BASE_URL ?>/pages/services.php">clear all</a>.</p>
  </div>
<?php else: ?>
  <div class="grid-3">
    <?php foreach ($services as $svc): ?>
      <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:.75rem">
          <span class="card-badge badge-primary"><?= $svc['category_icon'] ?> <?= h($svc['category_name']) ?></span>
          <span class="card-badge <?= $svc['mode'] === 'online' ? 'badge-success' : 'badge-muted' ?>">
            <?= $svc['mode'] === 'in-person' ? '📍' : ($svc['mode'] === 'both' ? '🌐' : '💻') ?>
            <?= ucfirst($svc['mode']) ?>
          </span>
        </div>

        <h3 class="card-title"><?= h($svc['title']) ?></h3>

        <a href="<?= BASE_URL ?>/pages/provider.php?id=<?= $svc['provider_id'] ?>" style="display:flex;align-items:center;gap:.5rem;margin-bottom:.6rem;font-size:.85rem;color:var(--terracotta)">
          <span class="avatar-circle" style="width:24px;height:24px;font-size:.65rem"><?= strtoupper(substr($svc['provider_name'],0,1)) ?></span>
          <?= h($svc['provider_name']) ?>
          <?php if ($svc['location']): ?><span style="color:var(--ink-muted)">· <?= h($svc['location']) ?></span><?php endif; ?>
        </a>

        <?php if ($svc['description']): ?>
          <p style="font-size:.85rem;color:var(--ink-muted);margin-bottom:.9rem;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">
            <?= h($svc['description']) ?>
          </p>
        <?php endif; ?>

        <div class="card-meta" style="margin-bottom:1rem">
          <?php if ($svc['rating_count'] > 0): ?>
            <span class="stars" style="font-size:.8rem"><?= str_repeat('★',(int)round($svc['rating_avg'])) ?><?= str_repeat('☆',5-(int)round($svc['rating_avg'])) ?></span>
            <span><?= number_format($svc['rating_avg'],1) ?> (<?= $svc['rating_count'] ?> review<?= $svc['rating_count']!==1?'s':'' ?>)</span>
          <?php else: ?>
            <span style="color:var(--ink-muted)">No reviews yet</span>
          <?php endif; ?>
          <span>⏱ <?= $svc['duration_min'] ?> min</span>
        </div>

        <div style="display:flex;justify-content:space-between;align-items:center">
          <span class="service-price" style="font-size:1.3rem;font-weight:700;color:var(--terracotta)">
            €<?= number_format($svc['price'],0) ?>
          </span>
          <?php if (is_logged_in() && current_user()['role'] === 'client'): ?>
            <a href="<?= BASE_URL ?>/pages/book.php?service_id=<?= $svc['id'] ?>" class="btn btn-primary btn-sm">Book Now</a>
          <?php elseif (!is_logged_in()): ?>
            <a href="<?= BASE_URL ?>/pages/login.php" class="btn btn-outline btn-sm">Log In to Book</a>
          <?php else: ?>
            <a href="<?= BASE_URL ?>/pages/provider.php?id=<?= $svc['provider_id'] ?>" class="btn btn-ghost btn-sm">View Profile</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
