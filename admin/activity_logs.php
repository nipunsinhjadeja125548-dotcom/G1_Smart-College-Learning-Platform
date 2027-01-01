<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'activity_logs');
$u = currentUser();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (post('action') === 'clear') {
        $days = max(7, min(3650, (int)post('days')));
        $deleted = dbRun($conn, "DELETE FROM activity_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)", 'i', [$days]);
        logActivity($conn, 'Cleared Activity Logs', 'Activity Logs', 'Removed ' . $deleted . ' entries older than ' . $days . ' days');
        flashRedirect('success', $deleted . ' log entries older than ' . $days . ' days were deleted.', 'activity_logs.php');
    }
}

$roleFilter = get('role'); $moduleFilter = get('module'); $q = get('q'); $from = get('from'); $to = get('to');
$where = "WHERE 1=1"; $types = ''; $params = [];
if (in_array($roleFilter, ['student', 'faculty', 'admin', 'library', 'transport'], true)) { $where .= " AND l.role=?"; $types .= 's'; $params[] = $roleFilter; }
if ($moduleFilter !== '') { $where .= " AND l.module=?"; $types .= 's'; $params[] = $moduleFilter; }
if ($q !== '') { $like = '%' . $q . '%'; $where .= " AND (l.action LIKE ? OR l.details LIKE ? OR u.name LIKE ? OR l.ip_address LIKE ?)"; $types .= 'ssss'; array_push($params, $like, $like, $like, $like); }
if ($from !== '' && strtotime($from) !== false) { $where .= " AND l.created_at >= ?"; $types .= 's'; $params[] = date('Y-m-d 00:00:00', strtotime($from)); }
if ($to !== '' && strtotime($to) !== false) { $where .= " AND l.created_at <= ?"; $types .= 's'; $params[] = date('Y-m-d 23:59:59', strtotime($to)); }

$total = (int)(dbOne($conn, "SELECT COUNT(*) c FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id $where", $types, $params)['c'] ?? 0);
$perPage = max(10, min(100, (int)get('per', '25')));
$page = max(1, (int)get('page', '1'));
$pg = paginate($total, $page, $perPage);
$logs = dbAll($conn, "SELECT l.*, u.name user_name, u.role user_role, u.user_code FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id $where ORDER BY l.created_at DESC, l.id DESC LIMIT ? OFFSET ?", $types . 'ii', array_merge($params, [$pg['limit'], $pg['offset']]));

if (get('export') === 'csv') {
    $all = dbAll($conn, "SELECT l.*, u.name user_name, u.email FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id $where ORDER BY l.created_at DESC, l.id DESC LIMIT 5000", $types, $params);
    $out = [];
    foreach ($all as $l) $out[] = [$l['created_at'], $l['user_name'] ?? 'System', $l['role'] ?? '', $l['action'], $l['module'] ?? '', $l['details'] ?? '', $l['ip_address'] ?? ''];
    downloadCsv('activity_logs_' . date('Ymd_His') . '.csv', ['Timestamp', 'User', 'Role', 'Action', 'Module', 'Details', 'IP Address'], $out);
}

$modules = dbAll($conn, "SELECT DISTINCT module FROM activity_logs WHERE module IS NOT NULL AND module <> '' ORDER BY module");
$todayCount = (int)(dbOne($conn, "SELECT COUNT(*) c FROM activity_logs WHERE DATE(created_at)=CURDATE()")['c'] ?? 0);
$weekCount = (int)(dbOne($conn, "SELECT COUNT(*) c FROM activity_logs WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)")['c'] ?? 0);
$userCount = (int)(dbOne($conn, "SELECT COUNT(DISTINCT user_id) c FROM activity_logs WHERE user_id IS NOT NULL")['c'] ?? 0);
$allTotal = (int)(dbOne($conn, "SELECT COUNT(*) c FROM activity_logs")['c'] ?? 0);
$topActions = dbAll($conn, "SELECT action, COUNT(*) c FROM activity_logs GROUP BY action ORDER BY c DESC LIMIT 6");
$dayStats = dbAll($conn, "SELECT DATE_FORMAT(created_at,'%Y-%m-%d') d, DATE_FORMAT(created_at,'%d %b') lbl, COUNT(*) c FROM activity_logs WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY d, lbl ORDER BY d");

$baseQuery = ['role' => $roleFilter, 'module' => $moduleFilter, 'q' => $q, 'from' => $from, 'to' => $to, 'per' => $perPage];
$exportUrl = '?' . http_build_query(array_merge($baseQuery, ['export' => 'csv']));
$pageUrl = function (int $p) use ($baseQuery): string { return '?' . http_build_query(array_merge($baseQuery, ['page' => $p])); };
$roleColors = ['student' => 'primary', 'faculty' => 'success', 'admin' => 'danger', 'library' => 'info text-dark', 'transport' => 'warning text-dark'];

panelOpen('Activity Logs', 'sidebar_admin.php', 'Audit trail of every significant action performed across all five panels',
    '<a href="' . e($exportUrl) . '" class="btn btn-sm btn-outline-success"><i class="bi bi-filetype-csv me-1"></i>Export CSV</a><button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#pruneModal"><i class="bi bi-trash me-1"></i>Clear Old Logs</button>');
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-md-3"><?= statCard('blue', 'bi-journal-text', number_format($allTotal), 'Total Log Entries', $total . ' matching current filter') ?></div>
  <div class="col-6 col-md-3"><?= statCard('green', 'bi-calendar-day', number_format($todayCount), 'Actions Today', number_format($weekCount) . ' in last 7 days') ?></div>
  <div class="col-6 col-md-3"><?= statCard('orange', 'bi-people', number_format($userCount), 'Active Users Logged', count($modules) . ' modules tracked') ?></div>
  <div class="col-6 col-md-3"><?= statCard('purple', 'bi-lightning-charge', e($topActions[0]['action'] ?? '—'), 'Most Frequent Action', $topActions ? (int)$topActions[0]['c'] . ' occurrence(s)' : 'No activity yet') ?></div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-8">
    <div class="card"><div class="card-body py-3">
      <form method="GET" class="row g-2 align-items-end">
        <div class="col-6 col-md-2"><label class="form-label">Role</label><select name="role" class="form-select form-select-sm"><option value="">All Roles</option><?php foreach (['student', 'faculty', 'admin', 'library', 'transport'] as $r): ?><option value="<?= $r ?>" <?= $roleFilter === $r ? 'selected' : '' ?>><?= e(roleLabel($r)) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-2"><label class="form-label">Module</label><select name="module" class="form-select form-select-sm"><option value="">All Modules</option><?php foreach ($modules as $m): ?><option <?= $moduleFilter === $m['module'] ? 'selected' : '' ?>><?= e($m['module']) ?></option><?php endforeach; ?></select></div>
        <div class="col-6 col-md-2"><label class="form-label">From</label><input type="date" name="from" class="form-control form-control-sm" value="<?= e($from) ?>"></div>
        <div class="col-6 col-md-2"><label class="form-label">To</label><input type="date" name="to" class="form-control form-control-sm" value="<?= e($to) ?>"></div>
        <div class="col-12 col-md-2"><label class="form-label">Search</label><input type="text" name="q" class="form-control form-control-sm" placeholder="Action, user, IP" value="<?= e($q) ?>"></div>
        <div class="col-12 col-md-2 d-flex gap-1">
          <button class="btn btn-sm btn-primary flex-grow-1"><i class="bi bi-funnel me-1"></i>Filter</button>
          <?php if ($roleFilter !== '' || $moduleFilter !== '' || $q !== '' || $from !== '' || $to !== ''): ?><a href="activity_logs.php" class="btn btn-sm btn-outline-secondary" title="Reset"><i class="bi bi-x-lg"></i></a><?php endif; ?>
        </div>
        <input type="hidden" name="per" value="<?= $perPage ?>">
      </form>
    </div></div>
  </div>
  <div class="col-lg-4">
    <div class="card"><div class="card-body py-3">
      <div class="tiny text-muted mb-1">Actions per day (last 7 days)</div>
      <div style="height:78px;"><canvas id="logChart"></canvas></div>
    </div></div>
  </div>
</div>

<div class="card">
  <div class="card-header d-flex flex-wrap align-items-center gap-2">
    <i class="bi bi-clock-history text-warning me-1"></i>Log Entries
    <span class="badge bg-secondary"><?= number_format($total) ?> total</span>
    <div class="ms-auto d-flex align-items-center gap-2 no-print">
      <span class="tiny text-muted">Per page</span>
      <select class="form-select form-select-sm" style="width:auto;" onchange="location.href='?<?= e(http_build_query(array_merge($baseQuery, ['page' => 1]))) ?>&per=' + this.value">
        <?php foreach ([10, 25, 50, 100] as $pp): ?><option value="<?= $pp ?>" <?= $perPage === $pp ? 'selected' : '' ?>><?= $pp ?></option><?php endforeach; ?>
      </select>
    </div>
  </div>
  <div class="card-body p-0"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>#</th><th>When</th><th>User</th><th>Action</th><th>Module</th><th>Details</th><th>IP</th></tr></thead>
      <tbody>
      <?php foreach ($logs as $i => $l): ?>
        <tr>
          <td class="tiny text-muted"><?= $pg['offset'] + $i + 1 ?></td>
          <td class="tiny text-nowrap"><?= fmtDateTime($l['created_at']) ?></td>
          <td class="tiny"><?php if ($l['user_name']): ?><div class="fw-semibold"><?= e($l['user_name']) ?></div><div><span class="badge bg-<?= $roleColors[$l['role']] ?? 'secondary' ?>"><?= e(roleLabel($l['role'] ?? '')) ?></span> <?= $l['user_code'] ? '<span class="text-muted">' . e($l['user_code']) . '</span>' : '' ?></div><?php else: ?><span class="badge bg-dark">System</span><?php endif; ?></td>
          <td class="tiny fw-semibold"><?= e($l['action']) ?></td>
          <td class="tiny"><?= $l['module'] ? '<span class="badge bg-secondary">' . e($l['module']) . '</span>' : '<span class="text-muted">—</span>' ?></td>
          <td class="tiny" style="max-width:340px;"><?= e($l['details'] ?: '—') ?></td>
          <td class="tiny text-muted"><code><?= e($l['ip_address'] ?: '—') ?></code></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$logs): ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-clock-history"></i>No activity log entries match your filters.</div></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div></div>
  <?php if ($pg['pages'] > 1): ?>
    <div class="card-footer d-flex flex-wrap align-items-center gap-2">
      <span class="tiny text-muted">Showing <?= $pg['offset'] + 1 ?>–<?= min($total, $pg['offset'] + $perPage) ?> of <?= number_format($total) ?></span>
      <nav class="ms-auto"><ul class="pagination pagination-sm mb-0">
        <li class="page-item <?= $pg['page'] <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= e($pageUrl(max(1, $pg['page'] - 1))) ?>">&laquo;</a></li>
        <?php for ($p = max(1, $pg['page'] - 2); $p <= min($pg['pages'], $pg['page'] + 2); $p++): ?>
          <li class="page-item <?= $p === $pg['page'] ? 'active' : '' ?>"><a class="page-link" href="<?= e($pageUrl($p)) ?>"><?= $p ?></a></li>
        <?php endfor; ?>
        <li class="page-item <?= $pg['page'] >= $pg['pages'] ? 'disabled' : '' ?>"><a class="page-link" href="<?= e($pageUrl(min($pg['pages'], $pg['page'] + 1))) ?>">&raquo;</a></li>
      </ul></nav>
    </div>
  <?php endif; ?>
</div>

<div class="modal fade" id="pruneModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <form method="POST">
    <?php csrfField(); ?><input type="hidden" name="action" value="clear">
    <div class="modal-header"><h5 class="modal-title">Clear Old Activity Logs</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <label class="form-label">Delete entries older than</label>
      <div class="input-group"><input type="number" name="days" class="form-control" min="7" max="3650" value="90" required><span class="input-group-text">days</span></div>
      <div class="tiny text-muted mt-2">This permanently removes audit entries older than the selected age. The clean-up itself is logged.</div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger"><i class="bi bi-trash me-1"></i>Delete Old Logs</button></div>
  </form>
</div></div></div>
<?php
$js = '<script>(function(){var d=document.documentElement.getAttribute("data-theme")==="dark";var t=d?"#96A2B8":"#64748B",g=d?"rgba(255,255,255,.08)":"rgba(15,35,70,.07)";var c=document.getElementById("logChart");if(!c)return;new Chart(c,{type:"line",data:{labels:' . json_encode(array_column($dayStats, 'lbl')) . ',datasets:[{label:"Actions",data:' . json_encode(array_map('intval', array_column($dayStats, 'c'))) . ',borderColor:"#1A3C6E",backgroundColor:"rgba(26,60,110,.15)",fill:true,tension:.35,pointRadius:3,borderWidth:2}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{color:t,precision:0,font:{size:10}},grid:{color:g}},x:{ticks:{color:t,font:{size:10}},grid:{display:false}}}}});})();</script>';
panelClose($js);
?>
