<?php
require_once __DIR__ . '/../config.php';
require_login();

$user = current_user();
$page_title = 'Messagerie';

// ── AJAX endpoint: send message ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json');
    if (!hash_equals(csrf_token(), $_POST['csrf_token'] ?? '')) {
        echo json_encode(['ok'=>false,'error'=>'Token invalide']); exit;
    }
    $to_id  = (int)($_POST['receiver_id'] ?? 0);
    $body   = trim($_POST['body'] ?? '');
    $subject= trim($_POST['subject'] ?? '(no subject)');

    if (!$body || $to_id <= 0 || $to_id === $user['id']) {
        echo json_encode(['ok'=>false,'error'=>'Données invalides']); exit;
    }
    $chk = db()->prepare('SELECT id FROM users WHERE id=? AND is_active=1');
    $chk->execute([$to_id]);
    if (!$chk->fetch()) { echo json_encode(['ok'=>false,'error'=>'Destinataire introuvable']); exit; }

    db()->prepare('INSERT INTO messages (sender_id,receiver_id,subject,body) VALUES (?,?,?,?)')
       ->execute([$user['id'],$to_id,$subject,$body]);
    notify($to_id,'new_message','Nouveau message de '.$user['name'],mb_substr($body,0,80), BASE_URL.'/pages/messages.php?with='.$user['id']);

    echo json_encode(['ok'=>true,'msg'=>[
        'body'        => $body,
        'sender_id'   => $user['id'],
        'sender_name' => $user['name'],
        'created_at'  => date('d M H:i'),
        'subject'     => $subject,
    ]]); exit;
}

// ── AJAX endpoint: poll new messages ─────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['poll'])) {
    header('Content-Type: application/json');
    $with    = (int)($_GET['with'] ?? 0);
    $after   = (int)($_GET['after'] ?? 0); // last message id
    if (!$with) { echo json_encode([]); exit; }

    db()->prepare('UPDATE messages SET is_read=1 WHERE receiver_id=? AND sender_id=?')->execute([$user['id'],$with]);
    $stmt = db()->prepare(
        'SELECT m.id,m.body,m.sender_id,m.subject,m.created_at,u.name AS sender_name
         FROM messages m JOIN users u ON u.id=m.sender_id
         WHERE ((m.sender_id=? AND m.receiver_id=?) OR (m.sender_id=? AND m.receiver_id=?))
           AND m.id > ?
         ORDER BY m.created_at ASC'
    );
    $stmt->execute([$user['id'],$with,$with,$user['id'],$after]);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) $r['created_at'] = date('d M H:i', strtotime($r['created_at']));
    echo json_encode($rows); exit;
}

// ── Mark thread as read ───────────────────────────────────────
$thread_with = intparam('with');
if ($thread_with) {
    db()->prepare('UPDATE messages SET is_read=1 WHERE receiver_id=? AND sender_id=?')
       ->execute([$user['id'], $thread_with]);
}

// ── Conversation partners ─────────────────────────────────────
$stmt = db()->prepare(
    'SELECT DISTINCT
        IF(m.sender_id=?,m.receiver_id,m.sender_id) AS other_id,
        u.name AS other_name,
        MAX(m.created_at) AS last_msg,
        SUM(CASE WHEN m.receiver_id=? AND m.is_read=0 THEN 1 ELSE 0 END) AS unread_cnt
     FROM messages m
     JOIN users u ON u.id=IF(m.sender_id=?,m.receiver_id,m.sender_id)
     WHERE m.sender_id=? OR m.receiver_id=?
     GROUP BY other_id,u.name ORDER BY last_msg DESC'
);
$stmt->execute([$user['id'],$user['id'],$user['id'],$user['id'],$user['id']]);
$threads = $stmt->fetchAll();

// ── Conversation messages ─────────────────────────────────────
$conversation = [];
$other_user   = null;
$last_msg_id  = 0;
if ($thread_with) {
    $chk = db()->prepare('SELECT * FROM users WHERE id=? AND is_active=1');
    $chk->execute([$thread_with]);
    $other_user = $chk->fetch();
    if ($other_user) {
        $stmt = db()->prepare(
            'SELECT m.*,u.name AS sender_name FROM messages m
             JOIN users u ON u.id=m.sender_id
             WHERE (m.sender_id=? AND m.receiver_id=?) OR (m.sender_id=? AND m.receiver_id=?)
             ORDER BY m.created_at ASC'
        );
        $stmt->execute([$user['id'],$thread_with,$thread_with,$user['id']]);
        $conversation = $stmt->fetchAll();
        if ($conversation) $last_msg_id = end($conversation)['id'];
    }
}

// Compose pre-fill
$compose_to   = intparam('compose');
$compose_user = null;
if ($compose_to) {
    $s = db()->prepare('SELECT id,name FROM users WHERE id=? AND is_active=1');
    $s->execute([$compose_to]);
    $compose_user = $s->fetch();
}

include __DIR__ . '/../includes/header.php';
?>

<style>
.msg-bubble { max-width:78%;padding:.65rem 1rem;font-size:.875rem;line-height:1.5;border-radius:12px; }
.msg-bubble.mine { background:var(--terracotta);color:#fff;border-radius:12px 12px 4px 12px;align-self:flex-end; }
.msg-bubble.theirs { background:var(--cream-dark);color:var(--ink);border-radius:12px 12px 12px 4px;align-self:flex-start; }
.msg-meta { font-size:.7rem;color:var(--ink-muted);margin-top:.15rem; }
.msg-meta.mine { text-align:right;align-self:flex-end; }
.msg-meta.theirs { text-align:left;align-self:flex-start; }
#chat-box { display:flex;flex-direction:column;gap:.6rem;overflow-y:auto;max-height:420px;padding:.5rem .25rem; }
.thread-item { display:flex;gap:.75rem;align-items:center;padding:.65rem .85rem;border-radius:var(--radius-sm);cursor:pointer;transition:background .15s;text-decoration:none;color:inherit; }
.thread-item:hover { background:var(--cream); }
.thread-item.active { background:var(--cream-dark); }
.thread-item.unread { border-left:3px solid var(--terracotta); }
</style>

<div class="section-heading" style="margin-bottom:1rem">
  <h1>Messagerie</h1>
  <button class="btn btn-primary btn-sm" onclick="toggleCompose()">+ Nouveau message</button>
</div>

<!-- Compose panel -->
<div id="compose-panel" style="display:<?= ($compose_to)?'block':'none' ?>;margin-bottom:1.25rem">
  <div class="card">
    <h3 style="margin-bottom:.75rem">Nouveau message</h3>
    <div class="form-row">
      <div class="form-group">
        <label class="form-label">À (ID utilisateur)</label>
        <?php if ($compose_user): ?>
          <input class="form-control" value="<?= h($compose_user['name']) ?>" readonly>
          <input type="hidden" id="compose-to-id" value="<?= $compose_user['id'] ?>">
        <?php else: ?>
          <input type="number" id="compose-to-id" class="form-control" placeholder="ID du destinataire" min="1">
        <?php endif; ?>
      </div>
      <div class="form-group">
        <label class="form-label">Sujet</label>
        <input type="text" id="compose-subject" class="form-control" placeholder="(optionnel)">
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Message <span class="required">*</span></label>
      <textarea id="compose-body" class="form-control" rows="3" placeholder="Votre message…"></textarea>
    </div>
    <div style="display:flex;gap:.5rem;justify-content:flex-end">
      <button class="btn btn-ghost" onclick="toggleCompose()">Annuler</button>
      <button class="btn btn-primary" onclick="sendNewMessage()">Envoyer</button>
    </div>
    <div id="compose-error" style="color:var(--error);font-size:.85rem;margin-top:.5rem"></div>
  </div>
</div>

<div style="display:grid;grid-template-columns:260px 1fr;gap:1.5rem;align-items:start">

  <!-- Thread list -->
  <div>
    <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--ink-muted);margin-bottom:.5rem">Conversations</div>
    <?php if (empty($threads)): ?>
      <div style="padding:1.5rem;text-align:center;color:var(--ink-muted);font-size:.875rem;border:1px solid var(--parchment);border-radius:var(--radius-sm)">
        Aucun message pour l'instant.
      </div>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:.2rem">
        <?php foreach ($threads as $t): ?>
          <a href="<?= BASE_URL ?>/pages/messages.php?with=<?= $t['other_id'] ?>"
             class="thread-item <?= $t['unread_cnt']>0?'unread':'' ?> <?= $thread_with==$t['other_id']?'active':'' ?>">
            <div class="msg-avatar" style="width:38px;height:38px;border-radius:50%;background:var(--terracotta);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.85rem;flex-shrink:0">
              <?= strtoupper(mb_substr($t['other_name'],0,1)) ?>
            </div>
            <div style="flex:1;overflow:hidden">
              <div style="font-weight:<?= $t['unread_cnt']>0?'700':'500' ?>;font-size:.875rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                <?= h($t['other_name']) ?>
                <?php if ($t['unread_cnt']>0): ?><span class="badge" style="margin-left:.3rem"><?= $t['unread_cnt'] ?></span><?php endif; ?>
              </div>
              <div style="font-size:.75rem;color:var(--ink-muted)"><?= date('d M', strtotime($t['last_msg'])) ?></div>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- Chat window -->
  <div>
    <?php if ($other_user): ?>
      <!-- Header -->
      <div style="display:flex;align-items:center;gap:.75rem;margin-bottom:.75rem;padding-bottom:.75rem;border-bottom:1px solid var(--parchment)">
        <div class="msg-avatar" style="width:40px;height:40px;border-radius:50%;background:var(--terracotta);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700">
          <?= strtoupper(mb_substr($other_user['name'],0,1)) ?>
        </div>
        <div>
          <strong><?= h($other_user['name']) ?></strong>
          <div style="font-size:.75rem;color:var(--ink-muted)">ID <?= $other_user['id'] ?></div>
        </div>
      </div>

      <!-- Chat bubbles -->
      <div id="chat-box">
        <?php foreach ($conversation as $msg):
          $mine = $msg['sender_id'] === $user['id'];
        ?>
          <div class="msg-wrap" data-id="<?= $msg['id'] ?>" style="display:flex;flex-direction:column">
            <?php if ($msg['subject'] && $msg['subject'] !== '(no subject)' && $msg['subject'] !== 'Re: conversation'): ?>
              <div style="font-size:.7rem;font-weight:700;color:var(--ink-muted);<?= $mine?'text-align:right':'text-align:left' ?>;margin-bottom:.1rem"><?= h($msg['subject']) ?></div>
            <?php endif; ?>
            <div class="msg-bubble <?= $mine?'mine':'theirs' ?>">
              <?= nl2br(h($msg['body'])) ?>
            </div>
            <div class="msg-meta <?= $mine?'mine':'theirs' ?>">
              <?= $mine ? 'Vous' : h($msg['sender_name']) ?> · <?= date('d M H:i', strtotime($msg['created_at'])) ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <!-- Reply box -->
      <div style="margin-top:.75rem;border-top:1px solid var(--parchment);padding-top:.75rem">
        <div style="display:flex;gap:.5rem;align-items:flex-end">
          <textarea id="reply-body" class="form-control" rows="2"
            placeholder="Écrire un message…"
            style="flex:1;resize:none"
            onkeydown="if(event.key==='Enter'&&!event.shiftKey){event.preventDefault();sendReply();}"></textarea>
          <button class="btn btn-primary" onclick="sendReply()" style="flex-shrink:0;height:42px">Envoyer</button>
        </div>
        <div id="reply-error" style="color:var(--error);font-size:.8rem;margin-top:.3rem"></div>
        <div style="font-size:.72rem;color:var(--ink-muted);margin-top:.25rem">Entrée pour envoyer · Maj+Entrée pour nouvelle ligne</div>
      </div>

    <?php elseif ($thread_with): ?>
      <div class="card" style="text-align:center;padding:3rem"><p style="color:var(--ink-muted)">Utilisateur introuvable.</p></div>
    <?php else: ?>
      <div class="card" style="text-align:center;padding:4rem">
        <div style="font-size:2.5rem;margin-bottom:.75rem">✉</div>
        <p style="color:var(--ink-muted)">Sélectionnez une conversation ou commencez-en une nouvelle.</p>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
var CSRF   = <?= json_encode(csrf_token()) ?>;
var WITH   = <?= json_encode($thread_with ?: 0) ?>;
var ME     = <?= json_encode($user['id']) ?>;
var BASE   = <?= json_encode(BASE_URL) ?>;
var lastId = <?= json_encode($last_msg_id) ?>;

function toggleCompose() {
    var p = document.getElementById('compose-panel');
    p.style.display = p.style.display === 'none' ? 'block' : 'none';
}

function scrollBottom() {
    var box = document.getElementById('chat-box');
    if (box) box.scrollTop = box.scrollHeight;
}
scrollBottom();

function buildBubble(msg) {
    var mine = parseInt(msg.sender_id) === ME;
    var wrap = document.createElement('div');
    wrap.className = 'msg-wrap';
    wrap.dataset.id = msg.id || 0;
    wrap.style.cssText = 'display:flex;flex-direction:column';
    var bubble = document.createElement('div');
    bubble.className = 'msg-bubble ' + (mine ? 'mine' : 'theirs');
    bubble.textContent = msg.body;
    var meta = document.createElement('div');
    meta.className = 'msg-meta ' + (mine ? 'mine' : 'theirs');
    meta.textContent = (mine ? 'Vous' : msg.sender_name) + ' · ' + msg.created_at;
    wrap.appendChild(bubble);
    wrap.appendChild(meta);
    return wrap;
}

function sendReply() {
    var body = document.getElementById('reply-body').value.trim();
    var err  = document.getElementById('reply-error');
    if (!body) { err.textContent = 'Le message ne peut pas être vide.'; return; }
    err.textContent = '';

    fetch(BASE + '/pages/messages.php?with=' + WITH, {
        method: 'POST',
        headers: {'X-Requested-With':'XMLHttpRequest','Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({csrf_token:CSRF, receiver_id:WITH, body:body, subject:'Re: conversation'})
    })
    .then(function(r){ return r.json(); })
    .then(function(data) {
        if (data.ok) {
            document.getElementById('reply-body').value = '';
            var box = document.getElementById('chat-box');
            box.appendChild(buildBubble(data.msg));
            if (data.msg.id) lastId = data.msg.id;
            scrollBottom();
        } else {
            err.textContent = data.error || 'Erreur';
        }
    })
    .catch(function(){ err.textContent = 'Erreur réseau.'; });
}

function sendNewMessage() {
    var to_id   = document.getElementById('compose-to-id').value;
    var body    = document.getElementById('compose-body').value.trim();
    var subject = document.getElementById('compose-subject').value.trim() || '(no subject)';
    var err     = document.getElementById('compose-error');
    if (!body || !to_id) { err.textContent = 'Destinataire et message requis.'; return; }
    err.textContent = '';

    fetch(BASE + '/pages/messages.php', {
        method: 'POST',
        headers: {'X-Requested-With':'XMLHttpRequest','Content-Type':'application/x-www-form-urlencoded'},
        body: new URLSearchParams({csrf_token:CSRF, receiver_id:to_id, body:body, subject:subject})
    })
    .then(function(r){ return r.json(); })
    .then(function(data) {
        if (data.ok) {
            // Redirect to conversation
            window.location.href = BASE + '/pages/messages.php?with=' + to_id;
        } else {
            err.textContent = data.error || 'Erreur';
        }
    });
}

// Poll for new messages every 5 seconds
<?php if ($thread_with): ?>
function pollMessages() {
    fetch(BASE + '/pages/messages.php?poll=1&with=' + WITH + '&after=' + lastId)
    .then(function(r){ return r.json(); })
    .then(function(msgs) {
        if (!msgs.length) return;
        var box = document.getElementById('chat-box');
        msgs.forEach(function(msg) {
            box.appendChild(buildBubble(msg));
            if (msg.id && msg.id > lastId) lastId = msg.id;
        });
        scrollBottom();
    })
    .catch(function(){});
}
setInterval(pollMessages, 5000);
<?php endif; ?>
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
