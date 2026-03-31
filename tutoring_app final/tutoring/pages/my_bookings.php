<?php
require_once __DIR__ . '/../config.php';
require_login();

$user        = current_user();
$is_provider = has_role('provider');
$is_admin    = has_role('admin');

// ── Handle POST actions ───────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $apt_id = intpost('apt_id');
    $action = post('action');

    $stmt = db()->prepare('SELECT * FROM appointments WHERE id = ?');
    $stmt->execute([$apt_id]);
    $apt = $stmt->fetch();

    $owns = $apt && (
        ($is_provider && $apt['provider_id'] == $user['id']) ||
        (!$is_provider && !$is_admin && $apt['client_id'] == $user['id']) ||
        $is_admin
    );

    if (!$owns) {
        set_flash('error', 'Appointment not found.');
    } else {
        // Enforce "only after session ended" for complete/no_show
        if (in_array($action, ['completed','no_show'])) {
            $session_dt = new DateTime($apt['scheduled_at']);
            $end_dt     = (clone $session_dt)->modify('+' . $apt['duration_min'] . ' minutes');
            if (new DateTime() < $end_dt) {
                set_flash('error', 'Vous ne pouvez marquer une session comme terminée/no-show qu\'après sa fin (fin prévue : ' . $end_dt->format('d M H:i') . ').');
                header('Location: ' . BASE_URL . '/pages/my_bookings.php'); exit;
            }
        }

        $valid_transitions = [
            'provider' => [
                'requested' => ['confirmed','cancelled'],
                'confirmed' => ['completed','no_show','cancelled'],
            ],
            'client' => [
                'requested' => ['cancelled'],
                'confirmed' => ['cancelled'],
            ],
        ];
        $role_key = $is_provider ? 'provider' : 'client';
        $allowed  = $valid_transitions[$role_key][$apt['status']] ?? [];
        if ($is_admin) $allowed = ['confirmed','cancelled','completed','no_show','requested'];

        if (!in_array($action, $allowed)) {
            set_flash('error', 'Action non autorisée pour le statut actuel.');
        } elseif ($action === 'cancelled') {
            $reason     = post('cancel_reason');
            $custom_msg = post('apology_message');
            if (empty($reason)) {
                set_flash('error', 'Veuillez indiquer une raison d\'annulation.');
                header('Location: ' . BASE_URL . '/pages/my_bookings.php'); exit;
            }
            $prev_status = $apt['status'];
            $pdo = db();
            $pdo->prepare('UPDATE appointments SET status="cancelled", updated_at=NOW() WHERE id=?')->execute([$apt_id]);
            try { $pdo->prepare('INSERT INTO cancellations (appointment_id,cancelled_by,reason) VALUES (?,?,?)')->execute([$apt_id,$user['id'],$reason]); } catch (Exception $e) {}
            log_status_change($apt_id, $apt['status'], 'cancelled', $user['id'], $reason);
            $notify_id = $is_provider ? $apt['client_id'] : $apt['provider_id'];
            // Send apology message if cancelling a confirmed session and message provided
            if ($prev_status === 'confirmed' && !empty($custom_msg)) {
                $pdo->prepare('INSERT INTO messages (sender_id,receiver_id,subject,body) VALUES (?,?,?,?)')
                   ->execute([$user['id'], $notify_id, 'Annulation — ' . $apt['service_title'], $custom_msg]);
            }
            notify($notify_id, 'booking_cancelled', 'Session Annulée',
                $user['name'] . ' a annulé la session "' . $apt['service_title'] . '".',
                BASE_URL . '/pages/my_bookings.php');
            $flash_msg = 'Session annulée.';
            if ($prev_status === 'confirmed' && !empty($custom_msg)) $flash_msg .= ' Message d\'excuse envoyé à l\'étudiant.';
            set_flash('success', $flash_msg);
        } else {
            db()->prepare('UPDATE appointments SET status=?, updated_at=NOW() WHERE id=?')->execute([$action, $apt_id]);
            log_status_change($apt_id, $apt['status'], $action, $user['id']);
            $notify_id = $is_provider ? $apt['client_id'] : $apt['provider_id'];
            $msgs = [
                'confirmed' => ['booking_confirmed','Session Confirmée !','Votre session a été confirmée.'],
                'completed' => ['session_completed','Session Terminée','Votre session a été marquée comme terminée.'],
                'no_show'   => ['no_show','Absence notée','Une session a été marquée no-show.'],
            ];
            if (isset($msgs[$action])) {
                [$t,$ti,$b] = $msgs[$action];
                notify($notify_id, $t, $ti, $b, BASE_URL.'/pages/my_bookings.php');
            }
            if ($action === 'completed') {
                notify($apt['client_id'],'review_prompt','Laissez un avis','Comment s\'est passée votre session ?', BASE_URL.'/pages/review.php?apt_id='.$apt_id);
            }
            set_flash('success', 'Statut mis à jour : '.$action.'.');
        }
    }
    header('Location: ' . BASE_URL . '/pages/my_bookings.php'); exit;
}

// ── Load appointments ─────────────────────────────────────────
if ($is_provider) {
    $stmt = db()->prepare(
        'SELECT a.*, s.title AS service_title, u.name AS client_name, u.email AS client_email
         FROM appointments a JOIN services s ON s.id=a.service_id JOIN users u ON u.id=a.client_id
         WHERE a.provider_id=? ORDER BY a.scheduled_at DESC'
    );
    $stmt->execute([$user['id']]);
} else {
    $stmt = db()->prepare(
        'SELECT a.*, s.title AS service_title, u.name AS provider_name, u.email AS provider_email
         FROM appointments a JOIN services s ON s.id=a.service_id JOIN users u ON u.id=a.provider_id
         WHERE a.client_id=? ORDER BY a.scheduled_at DESC'
    );
    $stmt->execute([$user['id']]);
}
$appointments = $stmt->fetchAll();

$page_title = $is_provider ? 'Mes Sessions' : 'Mes Réservations';
include __DIR__ . '/../includes/header.php';

$status_badges = [
    'requested' => ['Demandée',  'status-requested'],
    'confirmed' => ['Confirmée', 'status-confirmed'],
    'cancelled' => ['Annulée',   'status-cancelled'],
    'completed' => ['Terminée',  'status-completed'],
    'no_show'   => ['No-Show',   'status-no_show'],
];
$border_colors = [
    'requested' => 'var(--terracotta)',
    'confirmed' => 'var(--sage)',
    'cancelled' => 'var(--error)',
    'completed' => 'var(--parchment)',
    'no_show'   => '#9c27b0',
];
$now = new DateTime();
?>

<div class="section-heading">
  <h1><?= $is_provider ? 'Mes Sessions' : 'Mes Réservations' ?></h1>
</div>

<?php if (empty($appointments)): ?>
  <div class="empty-state">
    <div class="empty-icon">📅</div>
    <h3>Aucune réservation</h3>
    <p><?= $is_provider ? 'Les demandes de cours apparaîtront ici.' : 'Parcourez les services pour réserver votre première session.' ?></p>
    <?php if (!$is_provider): ?>
      <a href="<?= BASE_URL ?>/pages/services.php" class="btn btn-primary" style="margin-top:1rem">Parcourir les tuteurs</a>
    <?php endif; ?>
  </div>
<?php else: ?>

<div style="display:flex;flex-direction:column;gap:1rem;">
  <?php foreach ($appointments as $apt):
    [$label,$cls] = $status_badges[$apt['status']] ?? ['?','badge-muted'];
    $border       = $border_colors[$apt['status']] ?? 'var(--parchment)';
    $session_dt   = new DateTime($apt['scheduled_at']);
    $session_end  = (clone $session_dt)->modify('+'.$apt['duration_min'].' minutes');
    $is_past      = $now > $session_end;
    $is_future    = $now < $session_dt;
    $other_name   = $is_provider ? $apt['client_name']  : $apt['provider_name'];
    $other_email  = $is_provider ? ($apt['client_email']??'') : ($apt['provider_email']??'');
    $msg_target   = $is_provider ? $apt['client_id'] : $apt['provider_id'];
  ?>
  <div class="card" style="border-left:4px solid <?= $border ?>">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:1rem">

      <!-- Info -->
      <div style="flex:1;min-width:220px">
        <div style="display:flex;align-items:center;gap:.4rem;flex-wrap:wrap;margin-bottom:.5rem">
          <span class="card-badge <?= $cls ?>"><?= $label ?></span>
          <?php if ($is_future && $apt['status']==='confirmed'): ?>
            <span class="card-badge badge-muted" style="font-size:.7rem">📅 À venir</span>
          <?php elseif ($is_past && $apt['status']==='confirmed'): ?>
            <span class="card-badge badge-warning" style="font-size:.7rem">⏰ Session passée — action requise</span>
          <?php endif; ?>
        </div>
        <h3 style="font-size:1rem;margin-bottom:.25rem"><?= h($apt['service_title']) ?></h3>
        <p style="font-size:.85rem;color:var(--ink-muted)">
          <?= $is_provider ? '👤 Étudiant' : '🎓 Tuteur' ?> : <strong><?= h($other_name) ?></strong>
          <?php if ($other_email): ?> · <a href="mailto:<?= h($other_email) ?>" style="font-size:.8rem"><?= h($other_email) ?></a><?php endif; ?>
        </p>
        <p style="font-size:.875rem;margin-top:.3rem">
          📅 <strong><?= $session_dt->format('D d M Y') ?></strong>
          &nbsp;<?= fmt_time($apt['scheduled_at']) ?> → <?= fmt_time($session_end->format('Y-m-d H:i:s')) ?>
          &nbsp;(<?= $apt['duration_min'] ?> min)
        </p>
        <p style="font-size:.875rem">
          <?= $apt['mode']==='online' ? '💻 En ligne' : '📍 En personne' ?>
          &nbsp;·&nbsp;<strong style="color:var(--terracotta)">€<?= number_format($apt['price'],2) ?></strong>
        </p>
        <?php if ($apt['notes']): ?>
          <p style="font-size:.8rem;color:var(--ink-muted);margin-top:.4rem;background:var(--cream);padding:.4rem .7rem;border-radius:4px;font-style:italic">
            📝 <?= h(mb_substr($apt['notes'],0,150)) ?><?= mb_strlen($apt['notes'])>150?'…':'' ?>
          </p>
        <?php endif; ?>
        <?php if ($apt['override_reason']): ?>
          <p style="font-size:.75rem;color:var(--warning);margin-top:.3rem">⚡ Override admin : <?= h($apt['override_reason']) ?></p>
        <?php endif; ?>
      </div>

      <!-- Actions -->
      <div style="display:flex;flex-direction:column;gap:.4rem;min-width:150px">

        <?php if ($is_provider): ?>

          <!-- Confirm (requested only) -->
          <?php if ($apt['status']==='requested'): ?>
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="apt_id" value="<?= $apt['id'] ?>">
              <input type="hidden" name="action" value="confirmed">
              <button class="btn btn-success btn-sm" style="width:100%" onclick="return confirm('Confirmer cette session ?')">✓ Confirmer</button>
            </form>
          <?php endif; ?>

          <!-- Complete / No-show (confirmed + past only) -->
          <?php if ($apt['status']==='confirmed'): ?>
            <?php if ($is_past): ?>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="apt_id" value="<?= $apt['id'] ?>">
                <input type="hidden" name="action" value="completed">
                <button class="btn btn-success btn-sm" style="width:100%" onclick="return confirm('Marquer comme terminée ?')">✅ Terminée</button>
              </form>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="apt_id" value="<?= $apt['id'] ?>">
                <input type="hidden" name="action" value="no_show">
                <button class="btn btn-sm" style="width:100%;background:#7b1fa2;color:#fff;border:2px solid #7b1fa2;border-radius:100px;cursor:pointer;font-weight:600;font-size:.8rem;padding:.35rem .85rem" onclick="return confirm('Marquer comme no-show ?')">🚫 No-Show</button>
              </form>
            <?php else: ?>
              <div style="font-size:.75rem;color:var(--ink-muted);text-align:center;background:var(--cream);padding:.5rem;border-radius:4px;line-height:1.4">
                ⏳ Actions disponibles après<br><strong><?= $session_end->format('d M') . ' · ' . fmt_time($session_end->format('Y-m-d H:i:s')) ?></strong>
              </div>
            <?php endif; ?>
          <?php endif; ?>

        <?php endif; /* is_provider */ ?>

        <!-- Cancel (both roles) -->
        <?php if (in_array($apt['status'],['requested','confirmed'])): ?>
          <button class="btn btn-danger btn-sm" style="width:100%"
            onclick="openModal('cancel-<?= $apt['id'] ?>')">
            ✕ Annuler
          </button>
        <?php endif; ?>

        <!-- Reschedule -->
        <?php if (in_array($apt['status'],['requested','confirmed']) && $is_future): ?>
          <a href="<?= BASE_URL ?>/pages/reschedule.php?apt_id=<?= $apt['id'] ?>" class="btn btn-ghost btn-sm" style="width:100%;text-align:center">🔄 Reprogrammer</a>
        <?php endif; ?>

        <!-- Review (client, completed) -->
        <?php if (!$is_provider && $apt['status']==='completed'): ?>
          <?php $chk=db()->prepare('SELECT id FROM reviews WHERE appointment_id=?'); $chk->execute([$apt['id']]); ?>
          <?php if (!$chk->fetch()): ?>
            <a href="<?= BASE_URL ?>/pages/review.php?apt_id=<?= $apt['id'] ?>" class="btn btn-outline btn-sm" style="width:100%;text-align:center">★ Laisser un avis</a>
          <?php else: ?>
            <span style="font-size:.75rem;color:var(--sage);text-align:center">✓ Avis déposé</span>
          <?php endif; ?>
        <?php endif; ?>

        <!-- Message -->
        <a href="<?= BASE_URL ?>/pages/messages.php?with=<?= $msg_target ?>" class="btn btn-ghost btn-sm" style="width:100%;text-align:center">✉ Message</a>

      </div>
    </div>

    <!-- Cancel modal -->
    <div id="cancel-<?= $apt['id'] ?>" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:1050;align-items:center;justify-content:center">
      <div style="background:var(--white);border-radius:var(--radius-md);padding:2rem;max-width:520px;width:90%;box-shadow:var(--shadow-lg);max-height:90vh;overflow-y:auto">
        <h3 style="margin-bottom:.25rem">Annuler la session</h3>
        <p style="font-size:.875rem;color:var(--ink-muted);margin-bottom:1.25rem">Cette action est irréversible.</p>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="apt_id" value="<?= $apt['id'] ?>">
          <input type="hidden" name="action" value="cancelled">
          <div class="form-group">
            <label class="form-label">Raison interne <span class="required">*</span></label>
            <textarea name="cancel_reason" class="form-control" required placeholder="Pourquoi annulez-vous cette session ? (usage interne)"></textarea>
          </div>
          <?php if ($apt['status'] === 'confirmed'): ?>
          <div style="background:var(--warning-bg);border:1px solid #fce5b0;border-radius:var(--radius-sm);padding:.85rem 1rem;margin-bottom:1rem;font-size:.85rem">
            <strong>⚠ Session déjà confirmée</strong> — Un message d'excuse sera envoyé automatiquement à <?= $is_provider ? h($apt['client_name']) : h($apt['provider_name']) ?>.
          </div>
          <div class="form-group">
            <label class="form-label">Message d'excuse <span style="color:var(--ink-muted);font-weight:400">(personnalisable)</span></label>
            <textarea name="apology_message" class="form-control" rows="6" style="font-size:.875rem"><?= h(
              'Bonjour ' . ($is_provider ? $apt['client_name'] : $apt['provider_name']) . ',

Je vous contacte au sujet de notre session "' . $apt['service_title'] . '" prévue le ' . $session_dt->format('d M Y') . ' à ' . fmt_time($apt['scheduled_at']) . '.

Je suis dans l\'obligation d\'annuler cette session et vous prie de bien vouloir m\'en excuser.

N\'hésitez pas à me recontacter pour reprogrammer une nouvelle session à votre convenance.

Cordialement,
' . $user['name']
            ) ?></textarea>
            <span class="form-hint">Ce message sera envoyé dans la messagerie. Vous pouvez le modifier librement.</span>
          </div>
          <?php endif; ?>
          <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:.5rem">
            <button type="button" class="btn btn-ghost" onclick="closeModal('cancel-<?= $apt['id'] ?>')">Retour</button>
            <button type="submit" class="btn btn-danger">Confirmer l'annulation</button>
          </div>
        </form>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
