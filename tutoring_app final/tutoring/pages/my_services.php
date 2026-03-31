<?php
require_once __DIR__ . '/../config.php';
require_role('provider');

$user = current_user();
$page_title = 'My Services';
$errors = [];

$categories = db()->query('SELECT * FROM categories ORDER BY name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post('action');

    if ($action === 'create' || $action === 'update') {
        $svc_id      = intpost('svc_id');
        $cat_id      = intpost('category_id');
        $title       = post('title');
        $description = post('description');
        $price       = (float) post('price');
        $dur         = intpost('duration_min');
        $mode        = post('mode');
        $is_active   = intpost('is_active', 1);

        if (empty($title))    $errors[] = 'Title is required.';
        if ($price < 0)       $errors[] = 'Price must be a positive number.';
        if ($dur < 15)        $errors[] = 'Duration must be at least 15 minutes.';
        if (!in_array($mode,['online','in-person','both'])) $errors[] = 'Invalid mode.';

        if (empty($errors)) {
            if ($action === 'create') {
                db()->prepare(
                    'INSERT INTO services (provider_id,category_id,title,description,price,duration_min,mode,is_active) VALUES (?,?,?,?,?,?,?,?)'
                )->execute([$user['id'],$cat_id,$title,$description,$price,$dur,$mode,$is_active]);
                set_flash('success','Service created.');
            } else {
                $stmt = db()->prepare('SELECT id FROM services WHERE id=? AND provider_id=?');
                $stmt->execute([$svc_id,$user['id']]);
                if (!$stmt->fetch()) { set_flash('error','Service not found.'); }
                else {
                    db()->prepare(
                        'UPDATE services SET category_id=?,title=?,description=?,price=?,duration_min=?,mode=?,is_active=?,updated_at=NOW() WHERE id=?'
                    )->execute([$cat_id,$title,$description,$price,$dur,$mode,$is_active,$svc_id]);
                    set_flash('success','Service updated.');
                }
            }
        }
    } elseif ($action === 'toggle') {
        $svc_id = intpost('svc_id');
        $stmt = db()->prepare('SELECT is_active FROM services WHERE id=? AND provider_id=?');
        $stmt->execute([$svc_id,$user['id']]);
        $s = $stmt->fetch();
        if ($s) {
            db()->prepare('UPDATE services SET is_active=? WHERE id=?')->execute([$s['is_active']?0:1, $svc_id]);
            set_flash('success','Service toggled.');
        }
    }

    if (empty($errors)) { header('Location: '.BASE_URL.'/pages/my_services.php'); exit; }
}

$stmt = db()->prepare(
    'SELECT s.*, c.name AS category_name FROM services s
     JOIN categories c ON c.id=s.category_id
     WHERE s.provider_id=? ORDER BY s.created_at DESC'
);
$stmt->execute([$user['id']]);
$services = $stmt->fetchAll();

// Edit mode
$edit = null;
$edit_id = intparam('edit');
if ($edit_id) {
    foreach ($services as $s) { if ($s['id'] == $edit_id) { $edit = $s; break; } }
}

include __DIR__ . '/../includes/header.php';
?>

<div class="section-heading">
  <h1>My Services</h1>
  <a href="<?= BASE_URL ?>/pages/provider_dashboard.php" class="btn btn-ghost">← Dashboard</a>
</div>

<?php foreach ($errors as $e): ?>
  <div class="alert alert-error"><?= h($e) ?><button class="alert-close" onclick="this.parentElement.remove()">×</button></div>
<?php endforeach; ?>

<!-- Create / Edit form -->
<div class="card" style="margin-bottom:2rem">
  <h3 style="margin-bottom:1rem"><?= $edit ? 'Edit Service' : 'Create New Service' ?></h3>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= $edit ? 'update' : 'create' ?>">
    <?php if ($edit): ?>
      <input type="hidden" name="svc_id" value="<?= $edit['id'] ?>">
    <?php endif; ?>

    <div class="form-row">
      <div class="form-group" style="grid-column:1/-1">
        <label class="form-label">Service Title <span class="required">*</span></label>
        <input type="text" name="title" class="form-control" value="<?= h($edit['title'] ?? '') ?>" required>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label class="form-label">Category <span class="required">*</span></label>
        <select name="category_id" class="form-control" required>
          <?php foreach ($categories as $c): ?>
            <option value="<?= $c['id'] ?>" <?= ($edit && $edit['category_id']==$c['id'])?'selected':'' ?>>
              <?= $c['icon'] ?> <?= h($c['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Price (€) <span class="required">*</span></label>
        <input type="number" name="price" class="form-control" step="0.01" min="0" value="<?= h($edit['price'] ?? '0') ?>" required>
      </div>
      <div class="form-group">
        <label class="form-label">Duration (min) <span class="required">*</span></label>
        <select name="duration_min" class="form-control">
          <?php foreach ([30,45,60,90,120] as $d): ?>
            <option value="<?= $d ?>" <?= ($edit && $edit['duration_min']==$d)?'selected':'' ?>><?= $d ?> min</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Mode <span class="required">*</span></label>
        <select name="mode" class="form-control">
          <?php foreach (['online'=>'Online','in-person'=>'In-Person','both'=>'Both'] as $val=>$lbl): ?>
            <option value="<?= $val ?>" <?= ($edit && $edit['mode']===$val)?'selected':'' ?>><?= $lbl ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="form-group">
      <label class="form-label">Description</label>
      <textarea name="description" class="form-control" rows="3"><?= h($edit['description'] ?? '') ?></textarea>
    </div>

    <?php if ($edit): ?>
      <div class="form-group">
        <label class="form-label">Status</label>
        <select name="is_active" class="form-control">
          <option value="1" <?= $edit['is_active'] ? 'selected' : '' ?>>Active</option>
          <option value="0" <?= !$edit['is_active'] ? 'selected' : '' ?>>Inactive</option>
        </select>
      </div>
    <?php endif; ?>

    <div style="display:flex;gap:.5rem">
      <button type="submit" class="btn btn-primary"><?= $edit ? 'Update Service' : 'Create Service' ?></button>
      <?php if ($edit): ?>
        <a href="<?= BASE_URL ?>/pages/my_services.php" class="btn btn-ghost">Cancel</a>
      <?php endif; ?>
    </div>
  </form>
</div>

<!-- Services list -->
<?php if (empty($services)): ?>
  <div class="empty-state"><div class="empty-icon">📚</div><h3>No services yet</h3><p>Create your first service above.</p></div>
<?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Title</th><th>Category</th><th>Price</th><th>Duration</th><th>Mode</th><th>Status</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($services as $svc): ?>
          <tr>
            <td><strong><?= h($svc['title']) ?></strong></td>
            <td><?= h($svc['category_name']) ?></td>
            <td>€<?= number_format($svc['price'],2) ?></td>
            <td><?= $svc['duration_min'] ?> min</td>
            <td><?= ucfirst($svc['mode']) ?></td>
            <td><span class="card-badge <?= $svc['is_active'] ? 'badge-success' : 'badge-muted' ?>"><?= $svc['is_active'] ? 'Active' : 'Inactive' ?></span></td>
            <td>
              <a href="<?= BASE_URL ?>/pages/my_services.php?edit=<?= $svc['id'] ?>" class="btn btn-ghost btn-sm">Edit</a>
              <form method="post" style="display:inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="svc_id" value="<?= $svc['id'] ?>">
                <button class="btn btn-sm btn-outline"><?= $svc['is_active'] ? 'Deactivate' : 'Activate' ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
