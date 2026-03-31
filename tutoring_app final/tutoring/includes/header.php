<?php
// includes/header.php
// Usage: include with $page_title set beforehand
if (!isset($page_title)) $page_title = SITE_NAME;
$flash      = get_flash();
$notif_cnt  = unread_notifications();
$msg_cnt    = unread_messages();
$user       = current_user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($page_title) ?> — <?= SITE_NAME ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display:ital@0;1&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body>

<header class="site-header">
  <div class="container header-inner">
    <a href="<?= BASE_URL ?>/index.php" class="logo">
      <span class="logo-mark">T</span><span class="logo-text">utorMatch</span>
    </a>

    <nav class="main-nav">
      <a href="<?= BASE_URL ?>/pages/services.php">Browse</a>
      <?php if ($user): ?>
        <?php if ($user['role'] === 'provider'): ?>
          <a href="<?= BASE_URL ?>/pages/provider_dashboard.php">Dashboard</a>
        <?php else: ?>
          <a href="<?= BASE_URL ?>/pages/dashboard.php">Dashboard</a>
        <?php endif; ?>
        <?php if ($user['role'] === 'admin'): ?>
          <a href="<?= BASE_URL ?>/pages/admin.php">Admin</a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/pages/messages.php" class="nav-badge-wrap">
          Messages<?php if ($msg_cnt > 0): ?><span class="badge"><?= $msg_cnt ?></span><?php endif; ?>
        </a>
        <a href="<?= BASE_URL ?>/pages/notifications.php" class="nav-badge-wrap">
          Notifications<?php if ($notif_cnt > 0): ?><span class="badge"><?= $notif_cnt ?></span><?php endif; ?>
        </a>
      <?php endif; ?>
    </nav>

    <div class="header-actions">
      <?php if ($user): ?>
        <div class="user-menu">
          <button class="user-menu-toggle">
            <span class="avatar-circle"><?= strtoupper(substr($user['name'], 0, 1)) ?></span>
            <span class="user-name-short"><?= h(explode(' ', $user['name'])[0]) ?></span>
            <span class="chevron">▾</span>
          </button>
          <div class="user-dropdown">
            <div class="dropdown-header">
              <strong><?= h($user['name']) ?></strong>
              <small><?= h(ucfirst($user['role'])) ?></small>
            </div>
            <a href="<?= BASE_URL ?>/pages/profile.php">My Profile</a>
            <?php if ($user['role'] === 'client'): ?>
              <a href="<?= BASE_URL ?>/pages/my_bookings.php">My Bookings</a>
            <?php elseif ($user['role'] === 'provider'): ?>
              <a href="<?= BASE_URL ?>/pages/my_bookings.php">My Sessions</a>
              <a href="<?= BASE_URL ?>/pages/availability.php">Availability</a>
            <?php endif; ?>
            <div class="dropdown-divider"></div>
            <a href="<?= BASE_URL ?>/pages/logout.php" class="logout-link">Log Out</a>
          </div>
        </div>
      <?php else: ?>
        <a href="<?= BASE_URL ?>/pages/login.php" class="btn btn-ghost">Log In</a>
        <a href="<?= BASE_URL ?>/pages/register.php" class="btn btn-primary">Sign Up</a>
      <?php endif; ?>
    </div>
  </div>
</header>

<main class="main-content">
  <div class="container">
    <?php if ($flash): ?>
      <div class="alert alert-<?= h($flash['type']) ?>">
        <?= h($flash['msg']) ?>
        <button class="alert-close" onclick="this.parentElement.remove()">×</button>
      </div>
    <?php endif; ?>
