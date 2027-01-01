<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'role_access');
$u = currentUser();
$registry = moduleRegistry();
$roles = ['student', 'faculty', 'library', 'transport', 'admin'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'toggle') {
        $role = post('role'); $module = post('module');
        if (!isset($registry[$role][$module])) flashRedirect('error', 'Unknown role or module.', 'role_access.php');
        if ($module === 'dashboard') flashRedirect('error', 'The dashboard module cannot be disabled.', 'role_access.php');
        $cur = dbOne($conn, "SELECT id, is_enabled FROM role_permissions WHERE role=? AND module_key=?", 'ss', [$role, $module]);
        $new = $cur ? ((int)$cur['is_enabled'] ? 0 : 1) : 0;
        if ($cur) dbRun($conn, "UPDATE role_permissions SET is_enabled=? WHERE id=?", 'ii', [$new, (int)$cur['id']]);
        else dbRun($conn, "INSERT INTO role_permissions (role, module_key, is_enabled) VALUES (?,?,?)", 'ssi', [$role, $module, $new]);
        logActivity($conn, ($new ? 'Enabled' : 'Disabled') . ' Module', 'Access Control', roleLabel($role) . ' → ' . $registry[$role][$module]);
        flashRedirect('success', $registry[$role][$module] . ' has been ' . ($new ? 'enabled' : 'disabled') . ' for ' . roleLabel($role) . '.', 'role_access.php#role-' . $role);
    }

    if ($action === 'bulk_role') {
        $role = post('role'); $enable = post('enable') === '1' ? 1 : 0;
        if (!isset($registry[$role])) flashRedirect('error', 'Unknown role.', 'role_access.php');
        foreach ($registry[$role] as $key => $label) {
            if ($key === 'dashboard') continue;
            $cur = dbOne($conn, "SELECT id FROM role_permissions WHERE role=? AND module_key=?", 'ss', [$role, $key]);
            if ($cur) dbRun($conn, "UPDATE role_permissions SET is_enabled=? WHERE id=?", 'ii', [$enable, (int)$cur['id']]);
            else dbRun($conn, "INSERT INTO role_permissions (role, module_key, is_enabled) VALUES (?,?,?)", 'ssi', [$role, $key, $enable]);
        }
        logActivity($conn, $enable ? 'Enabled All Modules' : 'Disabled All Modules', 'Access Control', roleLabel($role));
        flashRedirect('success', 'All modules ' . ($enable ? 'enabled' : 'disabled') . ' for ' . roleLabel($role) . ' (dashboard stays enabled).', 'role_access.php#role-' . $role);
    }

    if ($action === 'reset_defaults') {
        $conn->query("DELETE FROM role_permissions");
        foreach ($registry as $role => $mods) {
            foreach ($mods as $key => $label) {
                $default = $key === 'dashboard' ? 1 : 1;
                dbRun($conn, "INSERT INTO role_permissions (role, module_key, is_enabled) VALUES (?,?,?)", 'ssi', [$role, $key, $default]);
            }
        }
        logActivity($conn, 'Reset Module Permissions', 'Access Control', 'All roles restored to enabled defaults');
        flashRedirect('success', 'All module permissions restored to default (everything enabled).', 'role_access.php');
    }
}

$matrix = [];
foreach ($roles as $r) foreach ($registry[$r] as $key => $label) $matrix[$r][$key] = moduleEnabled($conn, $r, $key);
$stats = [];
foreach ($roles as $r) { $all = count($registry[$r]); $on = count(array_filter($matrix[$r])); $stats[$r] = ['total' => $all, 'on' => $on, 'off' => $all - $on]; }
$roleIcons = ['student' => 'bi-mortarboard', 'faculty' => 'bi-person-workspace', 'library' => 'bi-book', 'transport' => 'bi-bus-front', 'admin' => 'bi-shield-lock'];
$roleColors = ['student' => 'blue', 'faculty' => 'green', 'library' => 'purple', 'transport' => 'orange', 'admin' => 'teal'];

panelOpen('Role & Access Control', 'sidebar_admin.php', 'Enable or disable individual modules for each role. Sidebar links and page access update instantly.',
    '<form method="POST" class="d-inline" onsubmit="return confirm(\'Reset ALL module permissions to default (enabled) for every role?\')"><input type="hidden" name="csrf_token" value="' . e(csrfToken()) . '"><input type="hidden" name="action" value="reset_defaults"><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1"></i>Reset Defaults</button></form>');
?>
<div class="row g-3 mb-4">
  <?php foreach ($roles as $r): ?>
    <div class="col-6 col-md-4 col-xl-2"><?= statCard($roleColors[$r], $roleIcons[$r], $stats[$r]['on'] . ' / ' . $stats[$r]['total'], roleLabel($r), $stats[$r]['off'] . ' module(s) disabled') ?></div>
  <?php endforeach; ?>
  <div class="col-6 col-md-4 col-xl-2"><a href="activity_logs.php?module=Access%20Control" class="text-decoration-none"><?= statCard('red', 'bi-clock-history', (string)(int)(dbOne($conn, "SELECT COUNT(*) c FROM activity_logs WHERE module='Access Control'")['c'] ?? 0), 'Access Changes', 'View audit trail') ?></a></div>
</div>

<div class="alert alert-info tiny d-flex align-items-start gap-2"><i class="bi bi-info-circle mt-1"></i><div>Disabling a module hides it from that role's sidebar and returns an <strong>Access denied</strong> screen if the page is opened directly. The Dashboard, My Profile and System Settings pages for admins should generally stay enabled so users can still manage their accounts.</div></div>

<ul class="nav nav-pills mb-3">
  <?php foreach ($roles as $i => $r): ?>
    <li class="nav-item"><a class="nav-link <?= $i === 0 ? 'active' : '' ?>" data-bs-toggle="pill" href="#role-<?= $r ?>"><i class="bi <?= $roleIcons[$r] ?> me-1"></i><?= e(roleLabel($r)) ?> <span class="badge bg-<?= $stats[$r]['off'] > 0 ? 'warning text-dark' : 'secondary' ?> ms-1"><?= $stats[$r]['on'] ?>/<?= $stats[$r]['total'] ?></span></a></li>
  <?php endforeach; ?>
</ul>

<div class="tab-content">
  <?php foreach ($roles as $i => $r): ?>
    <div class="tab-pane fade <?= $i === 0 ? 'show active' : '' ?>" id="role-<?= $r ?>">
      <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center gap-2">
          <i class="bi <?= $roleIcons[$r] ?> text-warning me-1"></i><?= e(roleLabel($r)) ?> — Module Permissions
          <form method="POST" class="d-flex gap-1 ms-auto no-print">
            <?php csrfField(); ?><input type="hidden" name="action" value="bulk_role"><input type="hidden" name="role" value="<?= e($r) ?>">
            <button name="enable" value="1" class="btn btn-sm btn-outline-success" onclick="return confirm('Enable ALL modules for <?= e(roleLabel($r)) ?>?')"><i class="bi bi-check2-all me-1"></i>Enable All</button>
            <button name="enable" value="0" class="btn btn-sm btn-outline-danger" onclick="return confirm('Disable ALL modules (except Dashboard) for <?= e(roleLabel($r)) ?>?')"><i class="bi bi-slash-circle me-1"></i>Disable All</button>
          </form>
        </div>
        <div class="card-body">
          <div class="row g-2">
            <?php foreach ($registry[$r] as $key => $label): $enabled = $matrix[$r][$key]; ?>
              <div class="col-md-6 col-xl-4">
                <div class="d-flex align-items-center justify-content-between gap-2 border rounded p-2 px-3 h-100" style="background:var(--secondary);">
                  <div>
                    <div class="fw-semibold tiny"><?= e($label) ?></div>
                    <div class="text-muted" style="font-size:.7rem;"><code><?= e($key) ?></code></div>
                  </div>
                  <form method="POST" class="m-0">
                    <?php csrfField(); ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="role" value="<?= e($r) ?>"><input type="hidden" name="module" value="<?= e($key) ?>">
                    <div class="form-check form-switch m-0" title="<?= $enabled ? 'Enabled — click to disable' : 'Disabled — click to enable' ?>">
                      <input class="form-check-input" type="checkbox" role="switch" <?= $enabled ? 'checked' : '' ?> <?= $key === 'dashboard' ? 'disabled' : 'onchange="this.form.submit()"' ?> style="width:2.6em;height:1.3em;cursor:<?= $key === 'dashboard' ? 'not-allowed' : 'pointer' ?>;">
                    </div>
                  </form>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="tiny text-muted mt-3"><i class="bi bi-lightbulb me-1"></i>Tip: changes apply on the user's next page load. Dashboard cannot be disabled.</div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php panelClose(); ?>
