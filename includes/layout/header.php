<?php
// Variables expected: $pageTitle (string)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../config/constants.php';
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../csrf.php';

$u = [
    'id'    => $_SESSION['user_id'] ?? null,
    'name'  => $_SESSION['name'] ?? 'User',
    'role'  => $_SESSION['role'] ?? '',
    'photo' => $_SESSION['photo'] ?? 'default.png',
];

$brand = (isset($conn) && $conn instanceof mysqli)
    ? siteBrand($conn)
    : ['name' => APP_NAME, 'tagline' => '', 'logo' => ''];

$notifCount = 0;
$notifList  = [];
if (isset($conn) && $conn instanceof mysqli && !empty($u['id'])) {
    $notifCount = unreadCount($conn, (int)$u['id']);
    $notifList  = dbAll($conn, "SELECT id, title, message, type, link, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 6", 'i', [(int)$u['id']]);
}

$avatarSrc = ($u['photo'] === 'default.png' || !$u['photo'])
    ? BASE_URL . '/assets/img/default.png'
    : uploadUrl('avatars/' . $u['photo']);

$profilePageMap = ['student' => 'settings.php', 'faculty' => 'profile.php', 'admin' => 'profile.php', 'library' => 'profile.php', 'transport' => 'profile.php'];
$profileUrl = roleHome($u['role']);
if ($u['role'] !== '') {
    $profileUrl = BASE_URL . '/' . $u['role'] . '/' . ($profilePageMap[$u['role']] ?? 'profile.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ?? 'Dashboard') ?> — <?= e($brand['name']) ?></title>
  <!-- Apply saved theme before first paint -->
  <script>
    (function () {
      var saved = localStorage.getItem('theme');
      var theme = saved || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
      document.documentElement.setAttribute('data-theme', theme);
    })();
  </script>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/vendor/bootstrap/css/bootstrap.min.css">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/vendor/bootstrap-icons/bootstrap-icons.css">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
  <?php if (isset($extraCSS)) echo $extraCSS; ?>
</head>
<body>

<!-- Topbar -->
<div class="topbar">
  <div class="d-flex align-items-center gap-3">
    <button class="btn btn-sm btn-light d-md-none" id="menuToggle" type="button" aria-label="Menu"><i class="bi bi-list fs-5"></i></button>
    <span class="page-title"><?= e($pageTitle ?? 'Dashboard') ?></span>
  </div>
  <div class="user-area">
    <button class="theme-toggle" id="themeToggle" title="Toggle dark mode" type="button" aria-label="Toggle theme">
      <i class="bi bi-moon-stars-fill" id="themeIcon"></i>
    </button>

    <div class="dropdown">
      <button class="notif-bell btn btn-link p-1 position-relative" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Notifications">
        <i class="bi bi-bell fs-5 text-secondary"></i>
        <?php if ($notifCount > 0): ?>
          <span class="dot" id="notifCountBadge"><?= $notifCount > 9 ? '9+' : $notifCount ?></span>
        <?php endif; ?>
      </button>
      <ul class="dropdown-menu dropdown-menu-end shadow notif-menu">
        <li class="px-3 py-2 d-flex align-items-center justify-content-between border-bottom">
          <strong style="font-size:.86rem;">Notifications</strong>
          <?php if ($notifCount > 0): ?><button class="btn btn-link btn-sm p-0" id="markAllRead" type="button">Mark all read</button><?php endif; ?>
        </li>
        <?php if (empty($notifList)): ?>
          <li class="px-3 py-4 text-center text-muted" style="font-size:.82rem;">No notifications yet.</li>
        <?php else: foreach ($notifList as $n): ?>
          <li>
            <a class="dropdown-item notif-item <?= $n['is_read'] ? '' : 'unread' ?>" href="<?= $n['link'] ? e($n['link']) : '#' ?>" data-id="<?= (int)$n['id'] ?>">
              <div class="fw-semibold" style="font-size:.82rem;"><?= e($n['title']) ?></div>
              <div class="text-muted" style="font-size:.75rem;white-space:normal;"><?= e(mb_strimwidth($n['message'], 0, 90, '...')) ?></div>
              <div class="text-muted" style="font-size:.68rem;"><?= fmtDateTime($n['created_at']) ?></div>
            </a>
          </li>
        <?php endforeach; endif; ?>
      </ul>
    </div>

    <div class="dropdown">
      <button class="btn btn-link p-0 border-0 d-flex align-items-center gap-2 text-decoration-none" data-bs-toggle="dropdown" type="button">
        <img src="<?= e($avatarSrc) ?>" alt="avatar" class="avatar" onerror="this.src='<?= BASE_URL ?>/assets/img/default.png'">
        <span class="d-none d-sm-block text-start">
          <span class="d-block" style="font-size:.85rem;font-weight:600;color:var(--text);"><?= e($u['name']) ?></span>
          <span class="d-block" style="font-size:.7rem;color:var(--text-muted);"><?= e(roleLabel($u['role'])) ?></span>
        </span>
        <i class="bi bi-chevron-down text-muted" style="font-size:.75rem;"></i>
      </button>
      <ul class="dropdown-menu dropdown-menu-end shadow">
        <li><a class="dropdown-item" href="<?= e($profileUrl) ?>"><i class="bi bi-gear me-2"></i>Settings / Profile</a></li>
        <li><hr class="dropdown-divider"></li>
        <li><a class="dropdown-item text-danger" href="<?= BASE_URL ?>/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
      </ul>
    </div>
  </div>
</div>
<script>
  window.APP_BASE = <?= json_encode(BASE_URL) ?>;
  window.CSRF_TOKEN = <?= json_encode(csrfToken()) ?>;
</script>
