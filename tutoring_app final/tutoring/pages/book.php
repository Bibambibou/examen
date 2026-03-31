<?php
require_once __DIR__ . '/../config.php';
require_login();

if (!has_role('client')) {
    set_flash('error', 'Seuls les étudiants peuvent réserver une session.');
    header('Location: ' . BASE_URL . '/pages/services.php'); exit;
}

$service_id = intparam('service_id');
$stmt = db()->prepare(
    'SELECT s.*, u.name AS provider_name, u.id AS provider_id, u.location,
            pp.is_approved, c.name AS category_name
     FROM services s
     JOIN users u ON u.id = s.provider_id
     JOIN provider_profiles pp ON pp.user_id = s.provider_id
     JOIN categories c ON c.id = s.category_id
     WHERE s.id = ? AND s.is_active = 1 AND u.is_active = 1 AND pp.is_approved = 1'
);
$stmt->execute([$service_id]);
$service = $stmt->fetch();

if (!$service) {
    set_flash('error', 'Service introuvable ou non disponible.');
    header('Location: ' . BASE_URL . '/pages/services.php'); exit;
}

// ── Admin slot config ─────────────────────────────────────────
// Read from DB if table exists, fallback to defaults
$slot_length = 30; // minutes between slots
$buffer_time = 0;  // buffer between sessions (minutes)
try {
    $cfg_stmt = db()->query('SELECT cfg_key, cfg_value FROM admin_config WHERE cfg_key IN ("slot_length","buffer_time")');
    if ($cfg_stmt) {
        foreach ($cfg_stmt->fetchAll() as $row) {
            if ($row['cfg_key'] === 'slot_length') $slot_length = (int)$row['cfg_value'];
            if ($row['cfg_key'] === 'buffer_time') $buffer_time = (int)$row['cfg_value'];
        }
    }
} catch (Exception $e) { /* table may not exist yet */ }

// ── Generate available time slots for next 14 days ────────────
$avail_stmt = db()->prepare('SELECT * FROM availability WHERE provider_id = ? AND is_active = 1 ORDER BY day_of_week, start_time');
$avail_stmt->execute([$service['provider_id']]);
$avail_slots = $avail_stmt->fetchAll();

// Existing bookings for this provider (to exclude overlaps)
$booked_stmt = db()->prepare(
    'SELECT scheduled_at, duration_min FROM appointments
     WHERE provider_id = ? AND status IN ("requested","confirmed")
       AND scheduled_at >= NOW()'
);
$booked_stmt->execute([$service['provider_id']]);
$booked = $booked_stmt->fetchAll();

// Build booked intervals
$booked_intervals = [];
foreach ($booked as $b) {
    $start = new DateTime($b['scheduled_at']);
    $end   = (clone $start)->modify('+' . ($b['duration_min'] + $buffer_time) . ' minutes');
    $booked_intervals[] = [$start, $end];
}

// Build clickable slots for next 14 days
$available_datetimes = [];
$today = new DateTime();
$today->setTime((int)$today->format('H'), (int)$today->format('i') >= 30 ? 30 : 0, 0);
$today->modify('+1 hour'); // minimum 1h ahead

for ($day_offset = 0; $day_offset < 14; $day_offset++) {
    $check_day = (clone $today)->modify("+$day_offset days");
    $dow = (int)$check_day->format('w'); // 0=Sun

    foreach ($avail_slots as $slot) {
        if ((int)$slot['day_of_week'] !== $dow) continue;

        [$sh, $sm] = explode(':', $slot['start_time']);
        [$eh, $em] = explode(':', $slot['end_time']);

        $slot_start = (clone $check_day)->setTime((int)$sh, (int)$sm, 0);
        $slot_end   = (clone $check_day)->setTime((int)$eh, (int)$em, 0);

        // Snap to next 30-min boundary if needed
        $cur = clone $slot_start;
        $mins_past = (int)$cur->format('i') % $slot_length;
        if ($mins_past > 0) $cur->modify('+' . ($slot_length - $mins_past) . ' minutes');

        // Walk through slot in steps of slot_length
        while (true) {
            $session_end = (clone $cur)->modify('+' . $service['duration_min'] . ' minutes');
            if ($session_end > $slot_end) break;
            if ($cur < $today) { $cur->modify("+{$slot_length} minutes"); continue; }

            // Check not overlapping existing booking
            $conflict = false;
            foreach ($booked_intervals as [$bs, $be]) {
                if ($cur < $be && $session_end > $bs) { $conflict = true; break; }
            }

            if (!$conflict) {
                $date_key = $cur->format('Y-m-d');
                $available_datetimes[$date_key][] = fmt_time($cur->format('Y-m-d H:i:s'));
            }
            $cur->modify("+{$slot_length} minutes");
        }
    }
}
ksort($available_datetimes);

$days_fr = ['Dim','Lun','Mar','Mer','Jeu','Ven','Sam'];
$months_fr = ['jan','fév','mar','avr','mai','jun','jul','aoû','sep','oct','nov','déc'];

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $scheduled_at = post('scheduled_at'); // format: "Y-m-d H:i"
    $mode         = post('mode');
    $notes        = post('notes');

    if (empty($scheduled_at)) $errors[] = 'Veuillez sélectionner un créneau.';
    if (!in_array($mode, ['online','in-person'])) $errors[] = 'Mode de session invalide.';

    if (empty($errors)) {
        $dt = DateTime::createFromFormat('Y-m-d H:i', $scheduled_at);
        if (!$dt || $dt <= new DateTime()) $errors[] = 'Créneau invalide ou passé.';
    }

    if (empty($errors)) {
        $end_dt = (clone $dt)->modify('+' . $service['duration_min'] . ' minutes');
        $overlap = db()->prepare(
            'SELECT COUNT(*) FROM appointments
             WHERE provider_id=? AND status IN ("requested","confirmed")
               AND scheduled_at < ? AND DATE_ADD(scheduled_at, INTERVAL duration_min MINUTE) > ?'
        );
        $overlap->execute([$service['provider_id'], $end_dt->format('Y-m-d H:i:s'), $dt->format('Y-m-d H:i:s')]);
        if ($overlap->fetchColumn() > 0) $errors[] = 'Ce créneau est déjà réservé. Choisissez-en un autre.';
    }

    if (empty($errors)) {
        $user = current_user();
        $stmt = db()->prepare(
            'INSERT INTO appointments (service_id,client_id,provider_id,scheduled_at,duration_min,mode,status,notes,price)
             VALUES (?,?,?,?,?,?,?,?,?)'
        );
        $stmt->execute([
            $service['id'], $user['id'], $service['provider_id'],
            $dt->format('Y-m-d H:i:s'), $service['duration_min'],
            $mode, 'requested', $notes, $service['price']
        ]);
        $apt_id = (int) db()->lastInsertId();
        log_status_change($apt_id, null, 'requested', $user['id'], 'Réservation initiale');
        notify($service['provider_id'], 'new_booking', 'Nouvelle demande de cours',
            $user['name'] . ' a demandé une session pour "' . $service['title'] . '"',
            BASE_URL . '/pages/provider_dashboard.php');
        set_flash('success', 'Demande envoyée ! Le tuteur va confirmer sous peu.');
        header('Location: ' . BASE_URL . '/pages/my_bookings.php'); exit;
    }
}

$page_title = 'Réserver : ' . $service['title'];
include __DIR__ . '/../includes/header.php';
?>

<style>
.slot-picker { display:flex;flex-direction:column;gap:1rem; }
.slot-date-group {}
.slot-date-label {
  font-weight:700;font-size:.8rem;text-transform:uppercase;letter-spacing:.05em;
  color:var(--ink-muted);margin-bottom:.4rem;
}
.slot-times { display:flex;flex-wrap:wrap;gap:.5rem; }
.slot-btn {
  padding:.5rem .9rem;border-radius:var(--radius-sm);border:1.5px solid var(--parchment);
  background:var(--white);font-size:.82rem;font-weight:600;cursor:pointer;
  color:var(--ink);transition:all .15s;text-align:center;min-width:80px;line-height:1.3;
}
.slot-btn:hover { border-color:var(--terracotta);color:var(--terracotta);background:rgba(196,92,58,.05); }
.slot-btn.selected { background:var(--terracotta);color:#fff;border-color:var(--terracotta); }
.slot-btn.selected span { opacity:.85; }
</style>

<div style="max-width:720px;margin-inline:auto">
  <div style="margin-bottom:1.25rem">
    <a href="<?= BASE_URL ?>/pages/provider.php?id=<?= $service['provider_id'] ?>" style="font-size:.875rem;color:var(--ink-muted)">← Retour au profil</a>
  </div>

  <h1 style="font-size:1.8rem;margin-bottom:.25rem">Réserver une session</h1>
  <p style="margin-bottom:1.5rem;color:var(--ink-muted)">Choisissez un créneau disponible ci-dessous.</p>

  <!-- Service summary -->
  <div class="card" style="margin-bottom:1.5rem;background:var(--cream)">
    <div style="display:flex;justify-content:space-between;align-items:flex-start">
      <div>
        <h3 style="font-size:1.05rem"><?= h($service['title']) ?></h3>
        <p style="font-size:.85rem;color:var(--ink-muted)">avec <?= h($service['provider_name']) ?> · <?= h($service['category_name']) ?></p>
      </div>
      <div style="text-align:right">
        <div style="font-size:1.3rem;font-weight:700;color:var(--terracotta)">€<?= number_format($service['price'],2) ?></div>
        <div style="font-size:.8rem;color:var(--ink-muted)"><?= $service['duration_min'] ?> min · <?= ucfirst($service['mode']) ?></div>
      </div>
    </div>
  </div>

  <?php foreach ($errors as $e): ?>
    <div class="alert alert-error"><?= h($e) ?><button class="alert-close" onclick="this.parentElement.remove()">×</button></div>
  <?php endforeach; ?>

  <div class="card">
    <form method="post" id="book-form">
      <?= csrf_field() ?>
      <!-- Hidden field filled by JS when slot selected -->
      <input type="hidden" name="scheduled_at" id="scheduled_at_input" value="">

      <!-- Slot picker -->
      <div class="form-group">
        <label class="form-label">Choisissez un créneau <span class="required">*</span></label>
        <div id="selected-display" style="margin-bottom:.75rem;min-height:28px">
          <span id="selected-label" style="font-size:.9rem;color:var(--ink-muted)">Aucun créneau sélectionné</span>
        </div>

        <?php if (empty($available_datetimes)): ?>
          <div class="alert alert-warning">
            Ce tuteur n'a pas de créneaux disponibles dans les 14 prochains jours.
            <a href="<?= BASE_URL ?>/pages/provider.php?id=<?= $service['provider_id'] ?>">Retour au profil</a>
          </div>
        <?php else: ?>
          <div class="slot-picker">
            <?php foreach ($available_datetimes as $date => $times): ?>
              <?php
                $dt_obj  = new DateTime($date);
                $dow     = $days_fr[(int)$dt_obj->format('w')];
                $day_num = $dt_obj->format('d');
                $month   = $months_fr[(int)$dt_obj->format('m') - 1];
              ?>
              <div class="slot-date-group">
                <div class="slot-date-label"><?= $dow ?> <?= $day_num ?> <?= $month ?></div>
                <div class="slot-times">
                  <?php foreach ($times as $time): ?>
                    <?php
                      // Display in user's preferred format, store in 24h internally
                      $display_time = fmt_time($date . ' ' . $time . ':00');
                      $end_time_obj = (new DateTime($date . ' ' . $time))->modify('+' . $service['duration_min'] . ' minutes');
                      $display_end  = fmt_time($end_time_obj->format('Y-m-d H:i:s'));
                    ?>
                    <button type="button" class="slot-btn"
                      data-value="<?= $date . ' ' . $time ?>"
                      data-label="<?= $dow . ' ' . $day_num . ' ' . $month . ' à ' . $display_time ?>">
                      <?= $display_time ?>
                      <span style="font-size:.7rem;opacity:.7;display:block;line-height:1">→ <?= $display_end ?></span>
                    </button>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- Mode -->
      <div class="form-group">
        <label class="form-label">Mode de session <span class="required">*</span></label>
        <div style="display:flex;gap:.75rem">
          <?php if (in_array($service['mode'],['online','both'])): ?>
            <label style="display:flex;align-items:center;gap:.4rem;cursor:pointer;font-size:.9rem">
              <input type="radio" name="mode" value="online" <?= post('mode','online')==='online'?'checked':'' ?>> 💻 En ligne
            </label>
          <?php endif; ?>
          <?php if (in_array($service['mode'],['in-person','both'])): ?>
            <label style="display:flex;align-items:center;gap:.4rem;cursor:pointer;font-size:.9rem">
              <input type="radio" name="mode" value="in-person" <?= post('mode')==='in-person'?'checked':'' ?>> 📍 En personne
            </label>
          <?php endif; ?>
        </div>
      </div>

      <!-- Notes -->
      <div class="form-group">
        <label class="form-label">Notes pour le tuteur</label>
        <textarea name="notes" class="form-control" placeholder="Quels sujets voulez-vous aborder ? Des questions spécifiques ?"><?= h(post('notes')) ?></textarea>
      </div>

      <div style="display:flex;gap:.75rem;justify-content:flex-end">
        <a href="<?= BASE_URL ?>/pages/provider.php?id=<?= $service['provider_id'] ?>" class="btn btn-ghost">Annuler</a>
        <button type="submit" class="btn btn-primary" id="submit-btn" disabled style="opacity:.5">
          Envoyer la demande →
        </button>
      </div>
    </form>
  </div>

  <p style="font-size:.8rem;color:var(--ink-muted);margin-top:.75rem;text-align:center">
    Créneaux de <?= $slot_length ?> min · Durée de la session : <?= $service['duration_min'] ?> min
    <?php if ($buffer_time > 0): ?> · Tampon entre sessions : <?= $buffer_time ?> min<?php endif; ?>
  </p>
</div>

<script>
document.querySelectorAll('.slot-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        // Deselect all
        document.querySelectorAll('.slot-btn').forEach(function(b) { b.classList.remove('selected'); });
        // Select this
        btn.classList.add('selected');
        document.getElementById('scheduled_at_input').value = btn.dataset.value;
        document.getElementById('selected-label').textContent = '✓ ' + btn.dataset.label;
        document.getElementById('selected-label').style.color = 'var(--sage)';
        document.getElementById('selected-label').style.fontWeight = '600';
        var sub = document.getElementById('submit-btn');
        sub.disabled = false;
        sub.style.opacity = '1';
    });
});

document.getElementById('book-form').addEventListener('submit', function(e) {
    if (!document.getElementById('scheduled_at_input').value) {
        e.preventDefault();
        alert('Veuillez sélectionner un créneau avant de confirmer.');
    }
});
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
