<?php
require_once __DIR__ . '/../config.php';
require_role('client');

$user   = current_user();
$apt_id = intparam('apt_id');
$errors = [];

// Fetch appointment — must belong to this client and be completed
$stmt = db()->prepare(
    'SELECT a.*, s.title AS service_title, u.name AS provider_name, u.id AS provider_id
     FROM appointments a
     JOIN services s ON s.id=a.service_id
     JOIN users u ON u.id=a.provider_id
     WHERE a.id=? AND a.client_id=? AND a.status="completed"'
);
$stmt->execute([$apt_id, $user['id']]);
$apt = $stmt->fetch();

if (!$apt) {
    set_flash('error', 'Appointment not found or not eligible for review.');
    header('Location: '.BASE_URL.'/pages/my_bookings.php'); exit;
}

// Already reviewed?
$stmt = db()->prepare('SELECT id FROM reviews WHERE appointment_id=?');
$stmt->execute([$apt_id]);
if ($stmt->fetch()) {
    set_flash('info', 'You have already reviewed this session.');
    header('Location: '.BASE_URL.'/pages/my_bookings.php'); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $rating  = intpost('rating');
    $comment = post('comment');

    if ($rating < 1 || $rating > 5) $errors[] = 'Please select a rating (1–5).';

    if (empty($errors)) {
        $pdo = db();
        $pdo->prepare(
            'INSERT INTO reviews (appointment_id,client_id,provider_id,rating,comment) VALUES (?,?,?,?,?)'
        )->execute([$apt_id, $user['id'], $apt['provider_id'], $rating, $comment]);

        // Update provider rating average
        $stmt = $pdo->prepare(
            'SELECT AVG(rating) AS avg_r, COUNT(*) AS cnt FROM reviews WHERE provider_id=? AND is_visible=1'
        );
        $stmt->execute([$apt['provider_id']]);
        $r = $stmt->fetch();
        $pdo->prepare('UPDATE provider_profiles SET rating_avg=?, rating_count=? WHERE user_id=?')
            ->execute([$r['avg_r'], $r['cnt'], $apt['provider_id']]);

        notify($apt['provider_id'], 'new_review', 'New Review!',
            $user['name'].' left a '.str_repeat('★',$rating).' review.',
            BASE_URL.'/pages/provider.php?id='.$apt['provider_id']);

        set_flash('success', 'Thank you for your review!');
        header('Location: '.BASE_URL.'/pages/my_bookings.php'); exit;
    }
}

$page_title = 'Leave a Review';
include __DIR__ . '/../includes/header.php';
?>

<div style="max-width:520px;margin-inline:auto">
  <h1 style="margin-bottom:.25rem">Leave a Review</h1>
  <p style="margin-bottom:1.5rem;color:var(--ink-muted)">Share your experience to help other students.</p>

  <div class="card" style="margin-bottom:1.25rem;background:var(--cream)">
    <strong><?= h($apt['service_title']) ?></strong>
    <p style="font-size:.85rem;color:var(--ink-muted)">with <?= h($apt['provider_name']) ?> · <?= date('M j, Y', strtotime($apt['scheduled_at'])) ?></p>
  </div>

  <?php foreach ($errors as $e): ?>
    <div class="alert alert-error"><?= h($e) ?><button class="alert-close" onclick="this.parentElement.remove()">×</button></div>
  <?php endforeach; ?>

  <div class="card">
    <form method="post">
      <?= csrf_field() ?>

      <div class="form-group">
        <label class="form-label">Rating <span class="required">*</span></label>
        <div style="display:flex;gap:.5rem;margin-top:.3rem">
          <?php for ($i=1;$i<=5;$i++): ?>
            <label style="cursor:pointer;font-size:1.8rem;color:var(--parchment);transition:color .15s" id="star-label-<?= $i ?>">
              <input type="radio" name="rating" value="<?= $i ?>" style="position:absolute;opacity:0" <?= intpost('rating')===$i?'checked':'' ?>>
              ★
            </label>
          <?php endfor; ?>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Comment</label>
        <textarea name="comment" class="form-control" rows="4" placeholder="What did you like about the session? Any improvements?"><?= h(post('comment')) ?></textarea>
      </div>

      <div style="display:flex;gap:.5rem;justify-content:flex-end">
        <a href="<?= BASE_URL ?>/pages/my_bookings.php" class="btn btn-ghost">Cancel</a>
        <button type="submit" class="btn btn-primary">Submit Review ★</button>
      </div>
    </form>
  </div>
</div>

<script>
// Star rating highlight
var stars = document.querySelectorAll('input[name="rating"]');
var labels = document.querySelectorAll('[id^="star-label-"]');

function highlight(val) {
    labels.forEach(function(lbl, i) {
        lbl.style.color = (i < val) ? 'var(--gold)' : 'var(--parchment)';
    });
}

stars.forEach(function(star) {
    star.addEventListener('change', function() { highlight(parseInt(this.value)); });
    if (star.checked) highlight(parseInt(star.value));
});

labels.forEach(function(lbl, i) {
    lbl.addEventListener('mouseenter', function() { highlight(i+1); });
    lbl.addEventListener('mouseleave', function() {
        var checked = document.querySelector('input[name="rating"]:checked');
        highlight(checked ? parseInt(checked.value) : 0);
    });
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
