<?php
// ── config.php ───────────────────────────────────────────────
// Database connection — edit credentials before deploying
// ─────────────────────────────────────────────────────────────

define('DB_HOST',   'localhost');
define('DB_USER',   'tai_maxence_berthet_v2');          // change in production
define('DB_PASS',   'DV5BOH7QSJ_v2');              // change in production
define('DB_NAME',   'tai_maxence_berthet_v2');
define('DB_CHARSET','utf8mb4');

// Auto-detect BASE_URL — works on WAMP/XAMPP/MAMP without manual config
// If auto-detection fails, uncomment the manual line below instead
if (!defined('BASE_URL')) {
    $__protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $__host     = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $__docroot  = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    $__selfdir  = rtrim(str_replace('\\', '/', dirname(__FILE__)), '/');
    $__sub      = str_replace($__docroot, '', $__selfdir);
    define('BASE_URL', rtrim($__protocol . '://' . $__host . $__sub, '/'));
}
// define('BASE_URL', 'http://localhost/tutoring');  // manual override

define('SITE_NAME', 'TutorMatch');

// ── Create PDO connection ────────────────────────────────────
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // In production, log this instead of displaying
            die('<div style="font-family:monospace;padding:2rem;color:red;">
                <strong>Database connection failed.</strong><br>
                Please check config.php and ensure MySQL is running.<br>
                Error: ' . htmlspecialchars($e->getMessage()) . '
            </div>');
        }
    }
    return $pdo;
}

// ── Session start ─────────────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => false,   // set true on HTTPS
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ── Flash message helpers ─────────────────────────────────────
function set_flash(string $type, string $msg): void {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}
function get_flash(): ?array {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

// ── Auth helpers ──────────────────────────────────────────────
function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}
function is_logged_in(): bool {
    return isset($_SESSION['user']);
}
function has_role(string ...$roles): bool {
    $u = current_user();
    return $u && in_array($u['role'], $roles, true);
}
function require_login(): void {
    if (!is_logged_in()) {
        set_flash('error', 'Please log in to access that page.');
        header('Location: ' . BASE_URL . '/pages/login.php');
        exit;
    }
}
function require_role(string ...$roles): void {
    require_login();
    if (!has_role(...$roles)) {
        set_flash('error', 'You do not have permission to access that page.');
        header('Location: ' . BASE_URL . '/pages/dashboard.php');
        exit;
    }
}

// ── Input helpers ─────────────────────────────────────────────
function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function post(string $key, mixed $default = ''): mixed {
    return isset($_POST[$key]) ? trim($_POST[$key]) : $default;
}
function get_param(string $key, mixed $default = ''): mixed {
    return isset($_GET[$key]) ? trim($_GET[$key]) : $default;
}
function intparam(string $key, int $default = 0): int {
    return filter_input(INPUT_GET, $key, FILTER_VALIDATE_INT) ?: $default;
}
function intpost(string $key, int $default = 0): int {
    return filter_input(INPUT_POST, $key, FILTER_VALIDATE_INT) ?: $default;
}

// ── Notification helper ───────────────────────────────────────
function notify(int $user_id, string $type, string $title, string $body = '', string $link = ''): void {
    $pdo = db();
    $stmt = $pdo->prepare('INSERT INTO notifications (user_id,type,title,body,link) VALUES (?,?,?,?,?)');
    $stmt->execute([$user_id, $type, $title, $body, $link]);
}

// ── Appointment status log ────────────────────────────────────
function log_status_change(int $apt_id, ?string $old, string $new, ?int $by = null, ?string $note = null): void {
    $pdo = db();
    $stmt = $pdo->prepare('INSERT INTO appointment_status_log (appointment_id,old_status,new_status,changed_by,note) VALUES (?,?,?,?,?)');
    $stmt->execute([$apt_id, $old, $new, $by, $note]);
}

// ── Unread notification count ─────────────────────────────────
function unread_notifications(): int {
    $u = current_user();
    if (!$u) return 0;
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0');
    $stmt->execute([$u['id']]);
    return (int)$stmt->fetchColumn();
}

// ── Unread messages count ─────────────────────────────────────
function unread_messages(): int {
    $u = current_user();
    if (!$u) return 0;
    $stmt = db()->prepare('SELECT COUNT(*) FROM messages WHERE receiver_id=? AND is_read=0');
    $stmt->execute([$u['id']]);
    return (int)$stmt->fetchColumn();
}

// ── Time format helper ────────────────────────────────────────
// Loads global time format from admin_config into session on every request.
// Admin changes propagate immediately to all users.
function load_time_format(): void {
    // Re-load every request (not cached in session) so admin changes apply instantly
    try {
        $s = db()->prepare('SELECT cfg_value FROM admin_config WHERE cfg_key="time_format"');
        $s->execute();
        $v = $s->fetchColumn();
        $_SESSION['time_format'] = $v ?: 'H:i';
    } catch (Exception $e) {
        $_SESSION['time_format'] = $_SESSION['time_format'] ?? 'H:i';
    }
}
load_time_format();

function fmt_time(string $time_str): string {
    $pref = $_SESSION['time_format'] ?? 'H:i';
    return date($pref, strtotime($time_str));
}
function fmt_datetime(string $datetime_str): string {
    $pref = $_SESSION['time_format'] ?? 'H:i';
    return date('D d M Y · ' . $pref, strtotime($datetime_str));
}
function is_ampm(): bool {
    return ($_SESSION['time_format'] ?? 'H:i') === 'g:i A';
}
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}
function verify_csrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals(csrf_token(), $token)) {
        set_flash('error', 'Invalid security token. Please try again.');
        header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? BASE_URL));
        exit;
    }
}
