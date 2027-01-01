<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'transport_overview');
$u = currentUser();
$validityMonths = max(1, (int)getSetting($conn, 'pass_validity_months', '6'));
$conn->query("UPDATE bus_passes SET status='Expired' WHERE status='Active' AND valid_to < CURDATE()");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'decide_request') {
        $id = (int)post('id'); $decision = post('decision');
        if (!in_array($decision, ['Approved', 'Rejected'], true)) flashRedirect('error', 'Invalid decision.', 'transport_overview.php?focus=requests');
        $req = dbOne($conn, "SELECT pr.*, r.route_name, r.fee, u.name member_name FROM bus_pass_requests pr JOIN routes r ON r.id=pr.route_id JOIN users u ON u.id=pr.user_id WHERE pr.id=?", 'i', [$id]);
        if (!$req || $req['status'] !== 'Pending') flashRedirect('error', 'Request not found or already processed.', 'transport_overview.php?focus=requests');
        if ($decision === 'Approved') {
            $from = date('Y-m-d');
            $to = date('Y-m-d', strtotime($from . ' +' . $validityMonths . ' months -1 day'));
            $passNo = 'BP' . date('ym') . strtoupper(bin2hex(random_bytes(2)));
            $conn->begin_transaction();
            try {
                $passId = dbInsert($conn, "INSERT INTO bus_passes (user_id, pass_number, route_id, stop_id, valid_from, valid_to, status, issued_by) VALUES (?,?,?,?,?,?,'Active',?)", 'isiissi', [(int)$req['user_id'], $passNo, (int)$req['route_id'], $req['stop_id'] ?: null, $from, $to, (int)$u['id']]);
                dbInsert($conn, "INSERT INTO transport_fees (user_id, route_id, pass_id, amount, status, due_date) VALUES (?,?,?,?,'Pending',?)", 'iiids', [(int)$req['user_id'], (int)$req['route_id'], $passId, (float)$req['fee'], $to]);
                dbRun($conn, "UPDATE bus_pass_requests SET status='Approved', decided_by=?, decided_at=NOW() WHERE id=?", 'ii', [(int)$u['id'], $id]);
                $conn->commit();
            } catch (Throwable $e) { $conn->rollback(); flashRedirect('error', 'Could not approve the request.', 'transport_overview.php?focus=requests'); }
            notifyUser($conn, (int)$req['user_id'], 'Bus pass approved', 'Your bus pass ' . $passNo . ' for ' . $req['route_name'] . ' is valid until ' . fmtDate($to) . '. Fee due: ' . inr($req['fee']) . '.', 'success');
            logActivity($conn, 'Approved Bus Pass Request', 'Transport', $req['member_name'] . ' — ' . $req['route_name'] . ' (' . $passNo . ')');
            flashRedirect('success', 'Pass ' . $passNo . ' issued to ' . $req['member_name'] . '.', 'transport_overview.php?focus=requests');
        }
        dbRun($conn, "UPDATE bus_pass_requests SET status='Rejected', decided_by=?, decided_at=NOW() WHERE id=?", 'ii', [(int)$u['id'], $id]);
        notifyUser($conn, (int)$req['user_id'], 'Bus pass request rejected', 'Your bus pass request for ' . $req['route_name'] . ' was not approved. Please contact the transport office.', 'warning');
        logActivity($conn, 'Rejected Bus Pass Request', 'Transport', $req['member_name'] . ' — ' . $req['route_name']);
        flashRedirect('success', 'Request rejected.', 'transport_overview.php?focus=requests');
    }

    if ($action === 'collect_fee') {
        $id = (int)post('id');
        $fee = dbOne($conn, "SELECT tf.*, r.route_name, u.name member_name FROM transport_fees tf JOIN routes r ON r.id=tf.route_id JOIN users u ON u.id=tf.user_id WHERE tf.id=?", 'i', [$id]);
        if (!$fee || $fee['status'] === 'Paid') flashRedirect('error', 'Fee not found or already paid.', 'transport_overview.php?focus=fees');
        $receipt = 'TRF' . date('Ymd') . '-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);
        dbRun($conn, "UPDATE transport_fees SET status='Paid', paid_date=CURDATE(), receipt_no=? WHERE id=?", 'si', [$receipt, $id]);
        notifyUser($conn, (int)$fee['user_id'], 'Transport fee received', 'Payment of ' . inr($fee['amount']) . ' for ' . $fee['route_name'] . ' received. Receipt: ' . $receipt, 'success');
        logActivity($conn, 'Collected Transport Fee', 'Transport', $fee['member_name'] . ' — ' . inr($fee['amount']) . ' (' . $receipt . ')');
        flashRedirect('success', 'Fee marked paid. Receipt: ' . $receipt, 'transport_overview.php?focus=fees');
    }
}

$routesCount = (int)(dbOne($conn, "SELECT COUNT(*) c FROM routes")['c'] ?? 0);
$stopsCount = (int)(dbOne($conn, "SELECT COUNT(*) c FROM route_stops")['c'] ?? 0);
$busesTotal = (int)(dbOne($conn, "SELECT COUNT(*) c FROM buses")['c'] ?? 0);
$busesActive = (int)(dbOne($conn, "SELECT COUNT(*) c FROM buses WHERE status='Active'")['c'] ?? 0);
$busesMaint = (int)(dbOne($conn, "SELECT COUNT(*) c FROM buses WHERE status='Maintenance'")['c'] ?? 0);
$driversCount = (int)(dbOne($conn, "SELECT COUNT(*) c FROM drivers")['c'] ?? 0);
$activePasses = (int)(dbOne($conn, "SELECT COUNT(*) c FROM bus_passes WHERE status='Active'")['c'] ?? 0);
$pendingReq = (int)(dbOne($conn, "SELECT COUNT(*) c FROM bus_pass_requests WHERE status='Pending'")['c'] ?? 0);
$feePending = (float)(dbOne($conn, "SELECT COALESCE(SUM(amount),0) s FROM transport_fees WHERE status='Pending'")['s'] ?? 0);
$feePaid = (float)(dbOne($conn, "SELECT COALESCE(SUM(amount),0) s FROM transport_fees WHERE status='Paid'")['s'] ?? 0);
$maintCost = (float)(dbOne($conn, "SELECT COALESCE(SUM(cost),0) s FROM bus_maintenance")['s'] ?? 0);
$openComplaints = (int)(dbOne($conn, "SELECT COUNT(*) c FROM feedback_complaints WHERE category='Transport' AND status <> 'Resolved'")['c'] ?? 0);

$routeStats = dbAll($conn, "SELECT r.*, (SELECT COUNT(*) FROM route_stops s WHERE s.route_id=r.id) stops,
    (SELECT COUNT(*) FROM bus_passes bp WHERE bp.route_id=r.id AND bp.status='Active') active_passes,
    (SELECT COUNT(*) FROM buses b WHERE b.route_id=r.id) buses,
    (SELECT COUNT(*) FROM transport_schedules ts WHERE ts.route_id=r.id) trips
    FROM routes r ORDER BY r.route_name");
$fleet = dbAll($conn, "SELECT b.*, r.route_name, (SELECT COUNT(*) FROM bus_maintenance m WHERE m.bus_id=b.id) service_logs, (SELECT COALESCE(SUM(cost),0) FROM bus_maintenance m WHERE m.bus_id=b.id) total_cost FROM buses b LEFT JOIN routes r ON r.id=b.route_id ORDER BY b.bus_number");
$pendingRequests = dbAll($conn, "SELECT pr.*, u.name member_name, u.user_code, u.role, r.route_name, r.fee, s.stop_name FROM bus_pass_requests pr JOIN users u ON u.id=pr.user_id JOIN routes r ON r.id=pr.route_id LEFT JOIN route_stops s ON s.id=pr.stop_id WHERE pr.status='Pending' ORDER BY pr.created_at ASC");
$pendingFees = dbAll($conn, "SELECT tf.*, u.name member_name, u.user_code, r.route_name, bp.pass_number FROM transport_fees tf JOIN users u ON u.id=tf.user_id JOIN routes r ON r.id=tf.route_id LEFT JOIN bus_passes bp ON bp.id=tf.pass_id WHERE tf.status='Pending' ORDER BY tf.due_date ASC, tf.created_at ASC LIMIT 20");
$maintRecent = dbAll($conn, "SELECT m.*, b.bus_number FROM bus_maintenance m JOIN buses b ON b.id=m.bus_id ORDER BY m.service_date DESC LIMIT 10");
$expiring = dbAll($conn, "SELECT 'Bus ' AS kind, bus_number AS ref, insurance_expiry AS expiry, 'Insurance' AS note FROM buses WHERE insurance_expiry IS NOT NULL AND insurance_expiry <= DATE_ADD(CURDATE(), INTERVAL 45 DAY)
    UNION ALL SELECT 'Bus', bus_number, fitness_expiry, 'Fitness' FROM buses WHERE fitness_expiry IS NOT NULL AND fitness_expiry <= DATE_ADD(CURDATE(), INTERVAL 45 DAY)
    UNION ALL SELECT 'Driver', name, license_expiry, 'License' FROM drivers WHERE license_expiry IS NOT NULL AND license_expiry <= DATE_ADD(CURDATE(), INTERVAL 45 DAY)
    ORDER BY expiry ASC LIMIT 10");
$monthly = dbAll($conn, "SELECT DATE_FORMAT(paid_date,'%Y-%m') m, DATE_FORMAT(paid_date,'%b %Y') lbl, SUM(amount) s FROM transport_fees WHERE status='Paid' AND paid_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH) GROUP BY m, lbl ORDER BY m");
$passStatus = dbAll($conn, "SELECT status, COUNT(*) c FROM bus_passes GROUP BY status");

if (get('export') === 'csv') {
    $out = [];
    foreach ($routesCount ? $routeStats : [] as $r) $out[] = [$r['route_name'], $r['start_point'], $r['end_point'], $r['distance_km'], $r['fee'], $r['stops'], $r['buses'], $r['trips'], $r['active_passes']];
    downloadCsv('transport_routes_' . date('Ymd') . '.csv', ['Route', 'Start', 'End', 'Distance (km)', 'Fee', 'Stops', 'Buses', 'Trips', 'Active Passes'], $out);
}

$focus = get('focus', 'all');
panelOpen('Transport Overview', 'sidebar_admin.php', 'Fleet, routes, bus passes and transport revenue at a glance',
    '<a href="?export=csv" class="btn btn-sm btn-outline-success"><i class="bi bi-filetype-csv me-1"></i>Export Routes</a><button class="btn btn-sm btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>');
?>
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('blue', 'bi-signpost-split', (string)$routesCount, 'Routes', $stopsCount . ' stops mapped') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('green', 'bi-bus-front', (string)$busesActive, 'Active Buses', $busesTotal . ' total &middot; ' . $busesMaint . ' in service') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('purple', 'bi-person-badge', (string)$activePasses, 'Active Passes', $driversCount . ' drivers & conductors') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('orange', 'bi-hourglass-split', (string)$pendingReq, 'Pending Requests', 'Awaiting approval') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('teal', 'bi-cash-coin', inr($feePaid), 'Fees Collected', inr($feePending) . ' pending') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('red', 'bi-tools', inr($maintCost), 'Maintenance Spend', 'All buses &middot; ' . $openComplaints . ' transport complaint(s)') ?></div>
</div>

<ul class="nav nav-pills mb-3 no-print">
  <li class="nav-item"><a class="nav-link <?= $focus === 'all' ? 'active' : '' ?>" href="transport_overview.php">Overview</a></li>
  <li class="nav-item"><a class="nav-link <?= $focus === 'requests' ? 'active' : '' ?>" href="?focus=requests">Pending Requests <span class="badge bg-warning text-dark ms-1"><?= $pendingReq ?></span></a></li>
  <li class="nav-item"><a class="nav-link <?= $focus === 'fees' ? 'active' : '' ?>" href="?focus=fees">Pending Fees <span class="badge bg-secondary ms-1"><?= count($pendingFees) ?></span></a></li>
  <li class="nav-item"><a class="nav-link <?= $focus === 'fleet' ? 'active' : '' ?>" href="?focus=fleet">Fleet &amp; Maintenance</a></li>
</ul>

<?php if ($focus === 'all'): ?>
<div class="row g-3 mb-4">
  <div class="col-lg-8">
    <div class="card h-100"><div class="card-header"><i class="bi bi-graph-up text-warning me-2"></i>Transport Fee Collection — Last 6 Months</div>
      <div class="card-body"><div class="chart-box" style="height:250px;"><canvas id="tfChart"></canvas></div></div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card h-100"><div class="card-header"><i class="bi bi-pie-chart text-warning me-2"></i>Bus Passes by Status</div>
      <div class="card-body"><div class="chart-box" style="height:250px;"><canvas id="bpChart"></canvas></div></div>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-7">
    <div class="card h-100"><div class="card-header"><i class="bi bi-signpost-2 text-warning me-2"></i>Route-wise Summary</div>
      <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Route</th><th>Distance</th><th>Fee</th><th>Stops</th><th>Buses</th><th>Trips</th><th>Active Passes</th></tr></thead>
        <tbody>
        <?php foreach ($routeStats as $r): ?>
          <tr><td class="tiny"><div class="fw-semibold"><?= e($r['route_name']) ?></div><div class="text-muted"><?= e($r['start_point']) ?> → <?= e($r['end_point']) ?></div></td><td class="tiny"><?= (float)$r['distance_km'] ?> km</td><td class="tiny fw-semibold"><?= inr($r['fee']) ?></td><td><?= (int)$r['stops'] ?></td><td><?= (int)$r['buses'] ?></td><td><?= (int)$r['trips'] ?></td><td><span class="badge bg-success"><?= (int)$r['active_passes'] ?></span></td></tr>
        <?php endforeach; ?>
        <?php if (!$routeStats): ?><tr><td colspan="7" class="text-center text-muted py-4">No routes configured yet.</td></tr><?php endif; ?>
        </tbody>
      </table></div></div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card h-100"><div class="card-header"><i class="bi bi-exclamation-triangle text-warning me-2"></i>Expiring Documents (45 days)</div>
      <div class="card-body p-0"><ul class="list-clean">
        <?php foreach ($expiring as $x): $days = (int)floor((strtotime($x['expiry']) - strtotime(date('Y-m-d'))) / 86400); ?>
          <li><div class="d-flex justify-content-between align-items-center gap-2"><div><div class="fw-semibold tiny"><?= e($x['kind']) ?>: <?= e($x['ref']) ?></div><div class="text-muted tiny"><?= e($x['note']) ?> expiry — <?= fmtDate($x['expiry']) ?></div></div><span class="badge bg-<?= $days < 0 ? 'danger' : ($days <= 15 ? 'warning text-dark' : 'info text-dark') ?>"><?= $days < 0 ? 'Expired ' . abs($days) . 'd ago' : 'In ' . $days . ' day(s)' ?></span></div></li>
        <?php endforeach; ?>
        <?php if (!$expiring): ?><li class="text-center text-muted py-4 tiny">No documents expiring in the next 45 days.</li><?php endif; ?>
      </ul></div>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-7">
    <div class="card h-100"><div class="card-header"><i class="bi bi-bus-front text-warning me-2"></i>Fleet Status</div>
      <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Bus</th><th>Route</th><th>Capacity</th><th>Insurance</th><th>Fitness</th><th>Service Logs</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($fleet as $b): ?>
          <tr>
            <td class="tiny"><div class="fw-semibold"><?= e($b['bus_number']) ?></div><div class="text-muted"><?= e($b['model'] ?: '—') ?></div></td>
            <td class="tiny"><?= e($b['route_name'] ?? 'Unassigned') ?></td>
            <td class="tiny"><?= (int)$b['capacity'] ?> seats</td>
            <td class="tiny"><?= $b['insurance_expiry'] ? fmtDate($b['insurance_expiry']) : '—' ?></td>
            <td class="tiny"><?= $b['fitness_expiry'] ? fmtDate($b['fitness_expiry']) : '—' ?></td>
            <td class="tiny"><?= (int)$b['service_logs'] ?> <span class="text-muted">(<?= inr($b['total_cost']) ?>)</span></td>
            <td><?= statusBadge($b['status']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$fleet): ?><tr><td colspan="7" class="text-center text-muted py-4">No buses added yet.</td></tr><?php endif; ?>
        </tbody>
      </table></div></div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card h-100"><div class="card-header"><i class="bi bi-tools text-warning me-2"></i>Recent Maintenance &amp; Fuel</div>
      <div class="card-body p-0"><ul class="list-clean">
        <?php foreach ($maintRecent as $m): ?>
          <li><div class="d-flex justify-content-between align-items-start gap-2"><div><div class="fw-semibold tiny"><?= e($m['bus_number']) ?> <span class="badge bg-secondary"><?= e($m['type']) ?></span></div><div class="text-muted tiny"><?= e($m['description'] ?: '—') ?> &middot; <?= fmtDate($m['service_date']) ?></div></div><div class="fw-semibold tiny"><?= inr($m['cost']) ?></div></div></li>
        <?php endforeach; ?>
        <?php if (!$maintRecent): ?><li class="text-center text-muted py-4 tiny">No maintenance records yet.</li><?php endif; ?>
      </ul></div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($focus === 'all' || $focus === 'requests'): ?>
<div class="card mb-4" id="requests">
  <div class="card-header"><i class="bi bi-inbox text-warning me-2"></i>Pending Bus Pass Requests <span class="badge bg-warning text-dark ms-2"><?= count($pendingRequests) ?></span></div>
  <div class="card-body p-0">
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
      <thead><tr><th>Applicant</th><th>Route &amp; Stop</th><th>Reason</th><th>Requested</th><th>Decision</th></tr></thead>
      <tbody>
      <?php foreach ($pendingRequests as $r): ?>
        <tr>
          <td class="tiny"><div class="fw-semibold"><?= e($r['member_name']) ?></div><div class="text-muted"><code><?= e($r['user_code'] ?: '—') ?></code> &middot; <?= e(roleLabel($r['role'])) ?></div></td>
          <td class="tiny"><div class="fw-semibold"><?= e($r['route_name']) ?></div><div class="text-muted"><?= e($r['stop_name'] ?: 'Any stop') ?> &middot; Fee <?= inr($r['fee']) ?></div></td>
          <td class="tiny"><?= e($r['reason'] ?: '—') ?></td>
          <td class="tiny"><?= fmtDateTime($r['created_at']) ?></td>
          <td class="text-nowrap">
            <form method="POST" class="d-inline" onsubmit="return confirm('Approve and issue a bus pass to <?= e($r['member_name']) ?>?')"><?php csrfField(); ?><input type="hidden" name="action" value="decide_request"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button name="decision" value="Approved" class="btn btn-sm btn-success"><i class="bi bi-check2 me-1"></i>Approve &amp; Issue</button></form>
            <form method="POST" class="d-inline" onsubmit="return confirm('Reject this request?')"><?php csrfField(); ?><input type="hidden" name="action" value="decide_request"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button name="decision" value="Rejected" class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg"></i></button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$pendingRequests): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-check2-circle"></i>No pending bus pass requests.</div></td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
</div>
<?php endif; ?>

<?php if ($focus === 'all' || $focus === 'fees'): ?>
<div class="card mb-4" id="fees">
  <div class="card-header"><i class="bi bi-cash-coin text-warning me-2"></i>Pending Transport Fees <span class="badge bg-secondary ms-2">Total <?= inr($feePending) ?></span></div>
  <div class="card-body p-0">
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
      <thead><tr><th>Member</th><th>Route / Pass</th><th>Amount</th><th>Due Date</th><th>Action</th></tr></thead>
      <tbody>
      <?php foreach ($pendingFees as $f): $overdue = $f['due_date'] && $f['due_date'] < date('Y-m-d'); ?>
        <tr>
          <td class="tiny"><div class="fw-semibold"><?= e($f['member_name']) ?></div><div class="text-muted"><code><?= e($f['user_code'] ?: '—') ?></code></div></td>
          <td class="tiny"><?= e($f['route_name']) ?><?= $f['pass_number'] ? '<div class="text-muted"><code>' . e($f['pass_number']) . '</code></div>' : '' ?></td>
          <td class="fw-semibold tiny"><?= inr($f['amount']) ?></td>
          <td class="tiny <?= $overdue ? 'text-danger fw-semibold' : '' ?>"><?= $f['due_date'] ? fmtDate($f['due_date']) : '—' ?><?= $overdue ? '<div style="font-size:.7rem;">Overdue</div>' : '' ?></td>
          <td><form method="POST" onsubmit="return confirm('Mark this transport fee as paid?')"><?php csrfField(); ?><input type="hidden" name="action" value="collect_fee"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="btn btn-sm btn-success"><i class="bi bi-cash me-1"></i>Mark Paid</button></form></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$pendingFees): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-check2-circle"></i>No pending transport fees.</div></td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
</div>
<?php endif; ?>

<?php if ($focus === 'fleet'): ?>
<div class="row g-3 mb-4">
  <div class="col-lg-7">
    <div class="card h-100"><div class="card-header"><i class="bi bi-bus-front text-warning me-2"></i>Fleet Status</div>
      <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Bus</th><th>Route</th><th>Capacity</th><th>Insurance</th><th>Fitness</th><th>Service Logs</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($fleet as $b): ?>
          <tr>
            <td class="tiny"><div class="fw-semibold"><?= e($b['bus_number']) ?></div><div class="text-muted"><?= e($b['model'] ?: '—') ?></div></td>
            <td class="tiny"><?= e($b['route_name'] ?? 'Unassigned') ?></td>
            <td class="tiny"><?= (int)$b['capacity'] ?> seats</td>
            <td class="tiny"><?= $b['insurance_expiry'] ? fmtDate($b['insurance_expiry']) : '—' ?></td>
            <td class="tiny"><?= $b['fitness_expiry'] ? fmtDate($b['fitness_expiry']) : '—' ?></td>
            <td class="tiny"><?= (int)$b['service_logs'] ?> <span class="text-muted">(<?= inr($b['total_cost']) ?>)</span></td>
            <td><?= statusBadge($b['status']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$fleet): ?><tr><td colspan="7" class="text-center text-muted py-4">No buses added yet.</td></tr><?php endif; ?>
        </tbody>
      </table></div></div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card h-100"><div class="card-header"><i class="bi bi-tools text-warning me-2"></i>Recent Maintenance &amp; Fuel</div>
      <div class="card-body p-0"><ul class="list-clean">
        <?php foreach ($maintRecent as $m): ?>
          <li><div class="d-flex justify-content-between align-items-start gap-2"><div><div class="fw-semibold tiny"><?= e($m['bus_number']) ?> <span class="badge bg-secondary"><?= e($m['type']) ?></span></div><div class="text-muted tiny"><?= e($m['description'] ?: '—') ?> &middot; <?= fmtDate($m['service_date']) ?></div></div><div class="fw-semibold tiny"><?= inr($m['cost']) ?></div></div></li>
        <?php endforeach; ?>
        <?php if (!$maintRecent): ?><li class="text-center text-muted py-4 tiny">No maintenance records yet.</li><?php endif; ?>
      </ul></div>
    </div>
  </div>
</div>
<?php endif; ?>
<?php
$js = '<script>(function(){'
    . 'var d=document.documentElement.getAttribute("data-theme")==="dark";var t=d?"#96A2B8":"#64748B",g=d?"rgba(255,255,255,.08)":"rgba(15,35,70,.07)";'
    . 'var tf=document.getElementById("tfChart");if(tf){new Chart(tf,{type:"bar",data:{labels:' . json_encode(array_column($monthly, 'lbl')) . ',datasets:[{label:"Transport Fees Collected",data:' . json_encode(array_map(fn($x) => (float)$x['s'], $monthly)) . ',backgroundColor:"rgba(28,166,180,.85)",borderRadius:6,maxBarThickness:36}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{color:t,callback:function(v){return "₹"+v;}},grid:{color:g}},x:{ticks:{color:t},grid:{display:false}}}}});}'
    . 'var bp=document.getElementById("bpChart");if(bp){new Chart(bp,{type:"doughnut",data:{labels:' . json_encode(array_column($passStatus, 'status')) . ',datasets:[{data:' . json_encode(array_map('intval', array_column($passStatus, 'c'))) . ',backgroundColor:["#1E8E4E","#DC3545","#6C757D"],borderWidth:2,borderColor:d?"#172233":"#fff"}]},options:{responsive:true,maintainAspectRatio:false,cutout:"62%",plugins:{legend:{position:"bottom",labels:{color:t,boxWidth:10,font:{size:11}}}}}});}'
    . '})();</script>';
panelClose($js);
?>
