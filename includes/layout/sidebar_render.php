<?php
/** Shared sidebar renderer. Expects $role, $base and $navGroups. */
$sidebarBrand = (isset($conn) && $conn instanceof mysqli) ? siteBrand($conn) : ['name' => APP_NAME, 'logo' => ''];
?>
<div class="sidebar" id="appSidebar">
  <div class="sidebar-logo">
    <?php if (!empty($sidebarBrand['logo'])): ?>
      <img src="<?= e($sidebarBrand['logo']) ?>" alt="" class="brand-img" onerror="this.style.display='none'">
    <?php else: ?>
      <i class="bi bi-mortarboard-fill fs-4"></i>
    <?php endif; ?>
    <div>
      <span><?= e($sidebarBrand['name']) ?></span>
      <small><?= e(roleLabel($role)) ?> Panel</small>
    </div>
  </div>
  <nav>
    <?php foreach ($navGroups as $group => $items):
        $visible = array_values(array_filter($items, fn($it) => moduleEnabled($conn, $role, $it['key'])));
        if (!$visible) continue;
    ?>
      <div class="nav-section"><?= e($group) ?></div>
      <?php foreach ($visible as $item): ?>
        <a class="nav-link" data-nav-key="<?= e($item['key']) ?>" href="<?= $base ?>/<?= e($item['href']) ?>">
          <i class="bi <?= e($item['icon']) ?>"></i> <span><?= e($item['label']) ?></span>
        </a>
      <?php endforeach; ?>
    <?php endforeach; ?>
    <div class="nav-section">Session</div>
    <a class="nav-link nav-logout" href="<?= BASE_URL ?>/logout.php">
      <i class="bi bi-box-arrow-right"></i> <span>Logout</span>
    </a>
  </nav>
</div>
