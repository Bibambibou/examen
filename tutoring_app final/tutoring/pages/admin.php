<?php
require_once __DIR__ . '/../config.php';
require_role('admin');

$user = current_user();
$page_title = 'Admin Panel';
$tab = get_param('tab', 'overview');
$errors = [];

// ── Handle POST ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = post('action');

    // ── Users ──
    if ($action === 'update_user') {
        $uid    = intpost('user_id');
        $role   = post('role');
        $active = intpost('is_active');
        if (in_array($role,['admin','provider','client'])) {
            db()->prepare('UPDATE users SET role=?,is_active=?,updated_at=NOW() WHERE id=?')->execute([$role,$active,$uid]);
            if ($role==='provider') {
                $s=db()->prepare('SELECT id FROM provider_profiles WHERE user_id=?');
                $s->execute([$uid]);
                if (!$s->fetch()) db()->prepare('INSERT INTO provider_profiles (user_id) VALUES (?)')->execute([$uid]);
            }
            set_flash('success','Utilisateur mis à jour.');
        }
    } elseif ($action === 'approve_provider') {
        $uid = intpost('user_id');
        db()->prepare('UPDATE provider_profiles SET is_approved=1 WHERE user_id=?')->execute([$uid]);
        notify($uid,'account_approved','Compte approuvé !','Vous pouvez maintenant recevoir des demandes de cours.', BASE_URL.'/pages/provider_dashboard.php');
        set_flash('success','Prestataire approuvé.');
    } elseif ($action === 'delete_user') {
        $uid = intpost('user_id');
        if ($uid==$user['id']) set_flash('error','Vous ne pouvez pas supprimer votre propre compte.');
        else { db()->prepare('DELETE FROM users WHERE id=?')->execute([$uid]); set_flash('success','Utilisateur supprimé.'); }
    }
    // ── Categories ──
    elseif ($action === 'create_cat') {
        $name = post('cat_name');
        $desc = post('cat_desc');
        $icon = post('cat_icon');
        $slug = strtolower(preg_replace('/[^a-z0-9]+/','-',trim(strtolower($name))));
        if (empty($name)) { $errors[]='Nom requis.'; }
        else {
            try { db()->prepare('INSERT INTO categories (name,slug,description,icon) VALUES (?,?,?,?)')->execute([$name,$slug,$desc,$icon]); set_flash('success','Catégorie créée.'); }
            catch (Exception $e) { $errors[]='Ce nom existe déjà.'; }
        }
    } elseif ($action === 'delete_cat') {
        db()->prepare('DELETE FROM categories WHERE id=?')->execute([intpost('cat_id')]);
        set_flash('success','Catégorie supprimée.');
    }
    // ── Reviews ──
    elseif ($action === 'toggle_review') {
        $rid = intpost('review_id');
        $s = db()->prepare('SELECT is_visible FROM reviews WHERE id=?'); $s->execute([$rid]);
        $r = $s->fetch();
        if ($r) {
            db()->prepare('UPDATE reviews SET is_visible=? WHERE id=?')->execute([$r['is_visible']?0:1,$rid]);
            // Recalculate provider rating
            $s2 = db()->prepare('SELECT provider_id FROM reviews WHERE id=?'); $s2->execute([$rid]);
            $prow = $s2->fetch();
            if ($prow) {
                $s3 = db()->prepare('SELECT AVG(rating) AS a, COUNT(*) AS c FROM reviews WHERE provider_id=? AND is_visible=1');
                $s3->execute([$prow['provider_id']]);
                $rr = $s3->fetch();
                db()->prepare('UPDATE provider_profiles SET rating_avg=?,rating_count=? WHERE user_id=?')->execute([$rr['a']??0,$rr['c']??0,$prow['provider_id']]);
            }
            set_flash('success','Visibilité de l\'avis modifiée.');
        }
    } elseif ($action === 'delete_review') {
        $rid = intpost('review_id');
        $s2 = db()->prepare('SELECT provider_id FROM reviews WHERE id=?'); $s2->execute([$rid]);
        $prow = $s2->fetch();
        db()->prepare('DELETE FROM reviews WHERE id=?')->execute([$rid]);
        if ($prow) {
            $s3 = db()->prepare('SELECT AVG(rating) AS a,COUNT(*) AS c FROM reviews WHERE provider_id=? AND is_visible=1');
            $s3->execute([$prow['provider_id']]);
            $rr = $s3->fetch();
            db()->prepare('UPDATE provider_profiles SET rating_avg=?,rating_count=? WHERE user_id=?')->execute([$rr['a']??0,$rr['c']??0,$prow['provider_id']]);
        }
        set_flash('success','Avis supprimé.');
    }
    // ── Booking override ──
    elseif ($action === 'override_booking') {
        $aid    = intpost('apt_id');
        $status = post('new_status');
        $reason = post('override_reason');
        $valid  = ['requested','confirmed','cancelled','completed','no_show'];
        if (!in_array($status,$valid)) { $errors[]='Statut invalide.'; }
        elseif (empty($reason)) { $errors[]='Raison requise.'; }
        else {
            $s=db()->prepare('SELECT status FROM appointments WHERE id=?'); $s->execute([$aid]);
            $old=$s->fetchColumn();
            db()->prepare('UPDATE appointments SET status=?,override_by=?,override_reason=?,updated_at=NOW() WHERE id=?')->execute([$status,$user['id'],$reason,$aid]);
            log_status_change($aid,$old,$status,$user['id'],'Override admin : '.$reason);
            set_flash('success','Réservation modifiée.');
        }
    }
    // ── Slot config ──
    elseif ($action === 'save_config') {
        $slot_length = max(15, min(120, intpost('slot_length')));
        $buffer_time = max(0,  min(60,  intpost('buffer_time')));
        $time_format = post('time_format') === 'ampm' ? 'g:i A' : 'H:i';
        foreach (['slot_length'=>$slot_length,'buffer_time'=>$buffer_time,'time_format'=>$time_format] as $k=>$v) {
            $s=db()->prepare('SELECT id FROM admin_config WHERE cfg_key=?'); $s->execute([$k]);
            if ($s->fetch()) db()->prepare('UPDATE admin_config SET cfg_value=? WHERE cfg_key=?')->execute([$v,$k]);
            else db()->prepare('INSERT INTO admin_config (cfg_key,cfg_value) VALUES (?,?)')->execute([$k,$v]);
        }
        $_SESSION['time_format'] = $time_format;
        set_flash('success','Configuration sauvegardée.');
    }

    if (empty($errors)) { header('Location:'.BASE_URL.'/pages/admin.php?tab='.$tab); exit; }
}

// ── Data ─────────────────────────────────────────────────────
$stats = [
    'users'        => db()->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'providers'    => db()->query('SELECT COUNT(*) FROM provider_profiles WHERE is_approved=1')->fetchColumn(),
    'pending_prov' => db()->query('SELECT COUNT(*) FROM provider_profiles WHERE is_approved=0')->fetchColumn(),
    'appointments' => db()->query('SELECT COUNT(*) FROM appointments')->fetchColumn(),
    'completed'    => db()->query('SELECT COUNT(*) FROM appointments WHERE status="completed"')->fetchColumn(),
    'revenue'      => db()->query('SELECT COALESCE(SUM(price),0) FROM appointments WHERE status="completed"')->fetchColumn(),
];

$users       = db()->query('SELECT u.*,pp.is_approved FROM users u LEFT JOIN provider_profiles pp ON pp.user_id=u.id ORDER BY u.created_at DESC')->fetchAll();
$categories  = db()->query('SELECT * FROM categories ORDER BY name')->fetchAll();
$reviews     = db()->query('SELECT r.*,uc.name AS client_name,up.name AS provider_name FROM reviews r JOIN users uc ON uc.id=r.client_id JOIN users up ON up.id=r.provider_id ORDER BY r.created_at DESC LIMIT 100')->fetchAll();
$appointments= db()->query('SELECT a.*,s.title AS service_title,c.name AS client_name,p.name AS provider_name FROM appointments a JOIN services s ON s.id=a.service_id JOIN users c ON c.id=a.client_id JOIN users p ON p.id=a.provider_id ORDER BY a.created_at DESC LIMIT 80')->fetchAll();

// Slot config
$cfg_slot   = 30;
$cfg_buffer = 0;
$cfg_timefmt = 'H:i';
try {
    $cst = db()->query('SELECT cfg_key,cfg_value FROM admin_config');
    if ($cst) foreach ($cst->fetchAll() as $row) {
        if ($row['cfg_key']==='slot_length')  $cfg_slot    = (int)$row['cfg_value'];
        if ($row['cfg_key']==='buffer_time')  $cfg_buffer  = (int)$row['cfg_value'];
        if ($row['cfg_key']==='time_format')  $cfg_timefmt = $row['cfg_value'];
    }
    // Apply time format to session for all users (global setting)
    $_SESSION['time_format'] = $cfg_timefmt;
} catch (Exception $e) {}

include __DIR__ . '/../includes/header.php';
$sc = ['requested'=>'badge-warning','confirmed'=>'badge-success','cancelled'=>'badge-error','completed'=>'badge-muted','no_show'=>'badge-muted'];
?>

<h1 style="margin-bottom:1.5rem">Admin Panel</h1>

<div class="admin-tabs">
  <?php
    $tabs = ['overview'=>'📊 Aperçu','users'=>'👥 Utilisateurs','providers'=>'🎓 Tuteurs',
             'categories'=>'🏷 Catégories','bookings'=>'📅 Réservations','reviews'=>'★ Avis','config'=>'⚙ Configuration'];
    foreach ($tabs as $t=>$l):
  ?>
    <a href="?tab=<?= $t ?>" class="admin-tab <?= $tab===$t?'active':'' ?>"><?= $l ?></a>
  <?php endforeach; ?>
</div>

<?php foreach ($errors as $e): ?><div class="alert alert-error"><?= h($e) ?><button class="alert-close" onclick="this.parentElement.remove()">×</button></div><?php endforeach; ?>

<!-- ── OVERVIEW ─────────────────────────────────────────────── -->
<?php if ($tab==='overview'): ?>
  <div class="stat-grid" style="grid-template-columns:repeat(auto-fill,minmax(160px,1fr))">
    <div class="stat-card"><div class="stat-num"><?= $stats['users'] ?></div><div class="stat-label">Utilisateurs</div></div>
    <div class="stat-card"><div class="stat-num"><?= $stats['providers'] ?></div><div class="stat-label">Tuteurs actifs</div></div>
    <div class="stat-card"><div class="stat-num" style="color:var(--warning)"><?= $stats['pending_prov'] ?></div><div class="stat-label">En attente</div></div>
    <div class="stat-card"><div class="stat-num"><?= $stats['appointments'] ?></div><div class="stat-label">Réservations</div></div>
    <div class="stat-card"><div class="stat-num"><?= $stats['completed'] ?></div><div class="stat-label">Terminées</div></div>
    <div class="stat-card"><div class="stat-num">€<?= number_format($stats['revenue'],0) ?></div><div class="stat-label">Revenus</div></div>
  </div>
  <?php if ($stats['pending_prov']>0): ?>
    <div class="alert alert-warning">⚠ <?= $stats['pending_prov'] ?> tuteur(s) en attente d'approbation. <a href="?tab=providers">Vérifier →</a></div>
  <?php endif; ?>

<!-- ── USERS ─────────────────────────────────────────────────── -->
<?php elseif ($tab==='users'): ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Nom</th><th>Email</th><th>Rôle</th><th>Ville</th><th>Actif</th><th>Inscrit le</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td><?= $u['id'] ?></td>
            <td><strong><?= h($u['name']) ?></strong></td>
            <td><?= h($u['email']) ?></td>
            <td><span class="card-badge badge-primary"><?= $u['role'] ?></span></td>
            <td><?= h($u['location']??'—') ?></td>
            <td><?= $u['is_active']?'✓':'✗' ?></td>
            <td><?= date('d M Y',strtotime($u['created_at'])) ?></td>
            <td>
              <button class="btn btn-ghost btn-sm" onclick="document.getElementById('eu-<?= $u['id'] ?>').style.display='flex'">Modifier</button>
              <?php if ($u['id']!=$user['id']): ?>
                <form method="post" style="display:inline" onsubmit="return confirm('Supprimer cet utilisateur ?')">
                  <?= csrf_field() ?><input type="hidden" name="action" value="delete_user"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><input type="hidden" name="tab" value="users">
                  <button class="btn btn-danger btn-sm">Suppr.</button>
                </form>
              <?php endif; ?>
              <div id="eu-<?= $u['id'] ?>" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1050;align-items:center;justify-content:center">
                <div style="background:var(--white);border-radius:var(--radius-md);padding:2rem;max-width:380px;width:90%">
                  <h3 style="margin-bottom:1rem">Modifier : <?= h($u['name']) ?></h3>
                  <form method="post">
                    <?= csrf_field() ?><input type="hidden" name="action" value="update_user"><input type="hidden" name="user_id" value="<?= $u['id'] ?>"><input type="hidden" name="tab" value="users">
                    <div class="form-group">
                      <label class="form-label">Rôle</label>
                      <select name="role" class="form-control">
                        <?php foreach (['client','provider','admin'] as $r): ?><option value="<?= $r ?>" <?= $u['role']===$r?'selected':'' ?>><?= ucfirst($r) ?></option><?php endforeach; ?>
                      </select>
                    </div>
                    <div class="form-group">
                      <label class="form-label">Statut</label>
                      <select name="is_active" class="form-control">
                        <option value="1" <?= $u['is_active']?'selected':'' ?>>Actif</option>
                        <option value="0" <?= !$u['is_active']?'selected':'' ?>>Suspendu</option>
                      </select>
                    </div>
                    <div style="display:flex;gap:.5rem;justify-content:flex-end">
                      <button type="button" class="btn btn-ghost" onclick="document.getElementById('eu-<?= $u['id'] ?>').style.display='none'">Annuler</button>
                      <button type="submit" class="btn btn-primary">Sauvegarder</button>
                    </div>
                  </form>
                </div>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

<!-- ── PROVIDERS ──────────────────────────────────────────────── -->
<?php elseif ($tab==='providers'): ?>
  <?php $all_prov=db()->query('SELECT u.*,pp.is_approved,pp.headline,pp.rating_avg,pp.rating_count,pp.hourly_rate FROM users u JOIN provider_profiles pp ON pp.user_id=u.id WHERE u.role="provider" ORDER BY pp.is_approved ASC,u.created_at DESC')->fetchAll(); ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Nom</th><th>Email</th><th>Ville</th><th>Tarif</th><th>Note</th><th>Statut</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($all_prov as $p): ?>
          <tr style="<?= !$p['is_approved']?'background:var(--warning-bg)':'' ?>">
            <td><strong><a href="<?= BASE_URL ?>/pages/provider.php?id=<?= $p['id'] ?>"><?= h($p['name']) ?></a></strong><div style="font-size:.75rem;color:var(--ink-muted)"><?= h($p['headline']??'') ?></div></td>
            <td><?= h($p['email']) ?></td>
            <td><?= h($p['location']??'—') ?></td>
            <td><?= $p['hourly_rate']?'€'.number_format($p['hourly_rate'],0).'/h':'—' ?></td>
            <td><?= $p['rating_count']>0?number_format($p['rating_avg'],1).' ('.$p['rating_count'].')':'—' ?></td>
            <td><span class="card-badge <?= $p['is_approved']?'badge-success':'badge-warning' ?>"><?= $p['is_approved']?'Approuvé':'En attente' ?></span></td>
            <td>
              <?php if (!$p['is_approved']): ?>
                <form method="post" style="display:inline">
                  <?= csrf_field() ?><input type="hidden" name="action" value="approve_provider"><input type="hidden" name="user_id" value="<?= $p['id'] ?>"><input type="hidden" name="tab" value="providers">
                  <button class="btn btn-success btn-sm">✓ Approuver</button>
                </form>
              <?php endif; ?>
              <a href="<?= BASE_URL ?>/pages/provider.php?id=<?= $p['id'] ?>" class="btn btn-ghost btn-sm">Voir</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

<!-- ── CATEGORIES ─────────────────────────────────────────────── -->
<?php elseif ($tab==='categories'): ?>
  <div class="card" style="margin-bottom:1.5rem;max-width:500px">
    <h3 style="margin-bottom:1rem">Ajouter une catégorie</h3>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="create_cat"><input type="hidden" name="tab" value="categories">
      <div class="form-row">
        <div class="form-group"><label class="form-label">Nom <span class="required">*</span></label><input type="text" name="cat_name" class="form-control" required></div>
        <div class="form-group"><label class="form-label">Icône (emoji)</label><input type="text" name="cat_icon" class="form-control" maxlength="4" placeholder="📚"></div>
      </div>
      <div class="form-group"><label class="form-label">Description</label><input type="text" name="cat_desc" class="form-control"></div>
      <button type="submit" class="btn btn-primary">Ajouter</button>
    </form>
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Icône</th><th>Nom</th><th>Slug</th><th>Description</th><th>Actions</th></tr></thead>
      <tbody>
        <?php foreach ($categories as $c): ?>
          <tr>
            <td style="font-size:1.3rem"><?= $c['icon'] ?></td>
            <td><strong><?= h($c['name']) ?></strong></td>
            <td><code><?= h($c['slug']) ?></code></td>
            <td><?= h($c['description']??'—') ?></td>
            <td>
              <form method="post" style="display:inline" onsubmit="return confirm('Supprimer cette catégorie ?')">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete_cat"><input type="hidden" name="cat_id" value="<?= $c['id'] ?>"><input type="hidden" name="tab" value="categories">
                <button class="btn btn-danger btn-sm">Supprimer</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

<!-- ── BOOKINGS ───────────────────────────────────────────────── -->
<?php elseif ($tab==='bookings'): ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th>ID</th><th>Service</th><th>Étudiant</th><th>Tuteur</th><th>Date</th><th>Statut</th><th>Prix</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($appointments as $apt): ?>
          <tr>
            <td><?= $apt['id'] ?></td>
            <td><?= h($apt['service_title']) ?></td>
            <td><?= h($apt['client_name']) ?></td>
            <td><?= h($apt['provider_name']) ?></td>
            <td><?= date('d M Y', strtotime($apt['scheduled_at'])) . ' · ' . fmt_time($apt['scheduled_at']) ?></td>
            <td>
              <span class="card-badge <?= $sc[$apt['status']]??'badge-muted' ?>"><?= $apt['status'] ?></span>
              <?php if ($apt['override_reason']): ?><br><small style="color:var(--ink-muted)" title="<?= h($apt['override_reason']) ?>">⚡ override</small><?php endif; ?>
            </td>
            <td>€<?= number_format($apt['price'],2) ?></td>
            <td>
              <button class="btn btn-ghost btn-sm" onclick="document.getElementById('ov-<?= $apt['id'] ?>').style.display='flex'">Override</button>
              <div id="ov-<?= $apt['id'] ?>" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1050;align-items:center;justify-content:center">
                <div style="background:var(--white);border-radius:var(--radius-md);padding:2rem;max-width:420px;width:90%">
                  <h3 style="margin-bottom:1rem">Override #<?= $apt['id'] ?></h3>
                  <form method="post">
                    <?= csrf_field() ?><input type="hidden" name="action" value="override_booking"><input type="hidden" name="apt_id" value="<?= $apt['id'] ?>"><input type="hidden" name="tab" value="bookings">
                    <div class="form-group"><label class="form-label">Nouveau statut</label>
                      <select name="new_status" class="form-control">
                        <?php foreach (['requested','confirmed','cancelled','completed','no_show'] as $st): ?><option value="<?= $st ?>" <?= $apt['status']===$st?'selected':'' ?>><?= ucfirst($st) ?></option><?php endforeach; ?>
                      </select>
                    </div>
                    <div class="form-group"><label class="form-label">Raison <span class="required">*</span></label><textarea name="override_reason" class="form-control" required></textarea></div>
                    <div style="display:flex;gap:.5rem;justify-content:flex-end">
                      <button type="button" class="btn btn-ghost" onclick="document.getElementById('ov-<?= $apt['id'] ?>').style.display='none'">Annuler</button>
                      <button type="submit" class="btn btn-primary">Appliquer</button>
                    </div>
                  </form>
                </div>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

<!-- ── REVIEWS ────────────────────────────────────────────────── -->
<?php elseif ($tab==='reviews'): ?>
  <?php if (empty($reviews)): ?>
    <div class="empty-state"><div class="empty-icon">★</div><h3>Aucun avis</h3></div>
  <?php else: ?>
    <div style="display:flex;flex-direction:column;gap:.75rem">
      <?php foreach ($reviews as $rev): ?>
        <div class="card" style="<?= !$rev['is_visible']?'opacity:.5;border-left:3px solid var(--error)':'border-left:3px solid var(--gold)' ?>">
          <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:.75rem">
            <div style="flex:1">
              <div style="display:flex;align-items:center;gap:.75rem;margin-bottom:.35rem">
                <span class="stars" style="font-size:.9rem"><?= str_repeat('★',$rev['rating']) ?><?= str_repeat('☆',5-$rev['rating']) ?></span>
                <strong><?= h($rev['client_name']) ?></strong>
                <span style="color:var(--ink-muted);font-size:.8rem">→ <?= h($rev['provider_name']) ?></span>
                <?php if (!$rev['is_visible']): ?><span class="card-badge badge-error" style="font-size:.7rem">Masqué</span><?php endif; ?>
              </div>
              <?php if ($rev['comment']): ?>
                <p style="font-size:.875rem;color:var(--ink-light);font-style:italic">"<?= h($rev['comment']) ?>"</p>
              <?php else: ?>
                <p style="font-size:.8rem;color:var(--ink-muted)">Aucun commentaire</p>
              <?php endif; ?>
              <p style="font-size:.75rem;color:var(--ink-muted);margin-top:.3rem"><?= date('d M Y',strtotime($rev['created_at'])) ?></p>
            </div>
            <div style="display:flex;flex-direction:column;gap:.35rem;min-width:100px">
              <form method="post">
                <?= csrf_field() ?><input type="hidden" name="action" value="toggle_review"><input type="hidden" name="review_id" value="<?= $rev['id'] ?>"><input type="hidden" name="tab" value="reviews">
                <button class="btn btn-ghost btn-sm" style="width:100%"><?= $rev['is_visible']?'🙈 Masquer':'👁 Afficher' ?></button>
              </form>
              <form method="post" onsubmit="return confirm('Supprimer cet avis définitivement ?')">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete_review"><input type="hidden" name="review_id" value="<?= $rev['id'] ?>"><input type="hidden" name="tab" value="reviews">
                <button class="btn btn-danger btn-sm" style="width:100%">🗑 Supprimer</button>
              </form>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

<!-- ── CONFIG ─────────────────────────────────────────────────── -->
<?php elseif ($tab==='config'): ?>
  <div style="max-width:560px">
    <div class="card">
      <h3 style="margin-bottom:.5rem">⚙ Configuration des créneaux</h3>
      <p style="font-size:.875rem;color:var(--ink-muted);margin-bottom:1.25rem">
        Ces paramètres s'appliquent globalement à toutes les réservations.
      </p>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_config">
        <input type="hidden" name="tab" value="config">

        <div class="form-group">
          <label class="form-label">Format d'affichage des heures</label>
          <div style="display:flex;gap:1rem;margin-top:.3rem">
            <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;font-size:.9rem;padding:.6rem 1.1rem;border:1.5px solid var(--parchment);border-radius:100px;transition:all .15s" id="fmt-24-label">
              <input type="radio" name="time_format" value="24h" style="accent-color:var(--terracotta)"
                <?= $cfg_timefmt==='H:i'?'checked':'' ?>>
              🕐 Format 24h &nbsp;<span style="color:var(--ink-muted);font-size:.8rem">ex. 14:30</span>
            </label>
            <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;font-size:.9rem;padding:.6rem 1.1rem;border:1.5px solid var(--parchment);border-radius:100px;transition:all .15s" id="fmt-ampm-label">
              <input type="radio" name="time_format" value="ampm" style="accent-color:var(--terracotta)"
                <?= $cfg_timefmt==='g:i A'?'checked':'' ?>>
              🕐 Format AM/PM &nbsp;<span style="color:var(--ink-muted);font-size:.8rem">ex. 2:30 PM</span>
            </label>
          </div>
          <span class="form-hint">S'applique à l'affichage des heures sur tout le site.</span>
        </div>

        <div class="form-group">
          <label class="form-label">Durée des créneaux (minutes)</label>
          <select name="slot_length" class="form-control">
            <?php foreach ([15,20,30,45,60] as $sl): ?>
              <option value="<?= $sl ?>" <?= $cfg_slot===$sl?'selected':'' ?>><?= $sl ?> min</option>
            <?php endforeach; ?>
          </select>
          <span class="form-hint">Intervalle entre chaque créneau proposé lors d'une réservation.</span>
        </div>

        <div class="form-group">
          <label class="form-label">Temps tampon entre sessions (minutes)</label>
          <select name="buffer_time" class="form-control">
            <?php foreach ([0,5,10,15,20,30] as $bt): ?>
              <option value="<?= $bt ?>" <?= $cfg_buffer===$bt?'selected':'' ?>><?= $bt === 0 ? 'Aucun' : $bt.' min' ?></option>
            <?php endforeach; ?>
          </select>
          <span class="form-hint">Temps de pause automatique entre deux sessions consécutives d'un même tuteur.</span>
        </div>

        <div style="background:var(--cream);border-radius:var(--radius-sm);padding:.9rem 1rem;margin-bottom:1.25rem;font-size:.85rem">
          <strong>Configuration actuelle :</strong><br>
          Heures en <strong><?= $cfg_timefmt==='g:i A'?'AM/PM (ex. 2:30 PM)':'24h (ex. 14:30)' ?></strong>
          · Créneaux toutes les <strong><?= $cfg_slot ?> min</strong>
          · Tampon de <strong><?= $cfg_buffer ?> min</strong>
        </div>

        <button type="submit" class="btn btn-primary">💾 Enregistrer</button>
      </form>
    </div>


  </div>

<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
<script>
(function(){
  function updateFmtLabels(){
    document.querySelectorAll('input[name="time_format"]').forEach(function(r){
      var lbl=r.closest('label');
      if(!lbl)return;
      lbl.style.borderColor = r.checked?'var(--terracotta)':'var(--parchment)';
      lbl.style.background  = r.checked?'rgba(196,92,58,.07)':'';
      lbl.style.color       = r.checked?'var(--terracotta)':'';
    });
  }
  document.querySelectorAll('input[name="time_format"]').forEach(function(r){
    r.addEventListener('change',updateFmtLabels);
  });
  updateFmtLabels();
})();
</script>
