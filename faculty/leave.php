<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('faculty', 'leave');
$u = currentUser();
$facId = currentFacultyId($conn, $u);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');
    if ($action === 'apply') {
        $type = post('leave_type', 'Casual'); $from = post('from_date'); $to = post('to_date'); $reason = post('reason');
        if (!in_array($type, ['Casual', 'Sick', 'Earned', 'Maternity', 'Other'], true)) $type = 'Casual';
        if (!$from || !$to) flashRedirect('error', 'Please select both start and end dates.', 'leave.php');
        if ($to < $from) flashRedirect('error', 'End date cannot be before start date.', 'leave.php');
        if ($from < date('Y-m-d')) flashRedirect('error', 'Leave can only be applied for today or future dates.', 'leave.php');
        if (mb_strlen($reason) < 5) flashRedirect('error', 'Please provide a brief reason (at least 5 characters).', 'leave.php');
        $days = (int)((strtotime($to) - strtotime($from)) / 86400) + 1;
        $overlap = dbOne($conn, "SELECT id FROM leave_requests WHERE faculty_id=? AND status IN ('Pending','Approved') AND NOT (to_date < ? OR from_date > ?)", 'iss', [$facId, $from, $to]);
        if ($overlap) flashRedirect('error', 'You already have a pending or approved leave overlapping these dates.', 'leave.php');
        dbInsert($conn, "INSERT INTO leave_requests (faculty_id, leave_type, from_date, to_date, reason, status) VALUES (?,?,?,?,?,'Pending')", 'issss', [$facId, $type, $from, $to, $reason]);
        logActivity($conn, 'Applied Leave', 'Leave', $type . ' leave ' . $from . ' to ' . $to . ' (' . $days . ' day(s))');
        flashRedirect('success', 'Leave application submitted for approval (' . $days . ' day(s)).', 'leave.php');
    }
    if ($action === 'cancel') {
        $id = (int)post('id');
        $row = dbOne($conn, "SELECT * FROM leave_requests WHERE id=? AND faculty_id=?", 'ii', [$id, $facId]);
        if ($row && $row['status'] === 'Pending') {
            dbRun($conn, "DELETE FROM leave_requests WHERE id=?", 'i', [$id]);
            logActivity($conn, 'Withdrew Leave', 'Leave', $id . ' — ' . $row['leave_type']);
            flashRedirect('success', 'Leave application withdrawn.', 'leave.php');
        }
        flashRedirect('error', 'Only pending applications can be withdrawn.', 'leave.php');
    }
}

$leaves = dbAll($conn, "SELECT l.*, a.name approver FROM leave_requests l LEFT JOIN users a ON a.id=l.approved_by WHERE l.faculty_id=? ORDER BY l.applied_at DESC", 'i', [$facId]);
$stats = ['Pending' => 0, 'Approved' => 0, 'Rejected' => 0];
$daysTaken = 0;
foreach ($leaves as $l) {
    $stats[$l['status']] = ($stats[$l['status']] ?? 0) + 1;
    if ($l['status'] === 'Approved') $daysTaken += (int)((strtotime($l['to_date']) - strtotime($l['from_date'])) / 86400) + 1;
}

panelOpen('Leave Application', 'sidebar_faculty.php', 'Apply for leave and track approval status');
?>
<div class="row g-3">
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header"><i class="bi bi-calendar-x text-warning me-2"></i>Apply for Leave</div>
      <div class="card-body"><form method="POST">
        <?php csrfField(); ?><input type="hidden" name="action" value="apply">
        <div class="mb-2"><label class="form-label">Leave Type</label><select name="leave_type" class="form-select"><?php foreach (['Casual', 'Sick', 'Earned', 'Maternity', 'Other'] as $t): ?><option><?= $t ?></option><?php endforeach; ?></select></div>
        <div class="row g-2 mb-2">
          <div class="col-6"><label class="form-label">From <span class="text-danger">*</span></label><input type="date" name="from_date" id="fromDate" class="form-control" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required></div>
          <div class="col-6"><label class="form-label">To <span class="text-danger">*</span></label><input type="date" name="to_date" id="toDate" class="form-control" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required></div>
        </div>
        <div class="mb-2"><label class="form-label">Reason <span class="text-danger">*</span></label><textarea name="reason" class="form-control" rows="3" required minlength="5" maxlength="1000" placeholder="Briefly explain the reason for leave"></textarea></div>
        <div class="tiny text-muted mb-3" id="dayCount"></div>
        <button class="btn btn-warning w-100 fw-semibold"><i class="bi bi-send me-1"></i>Submit Application</button>
      </form></div>
    </div>
    <div class="card mt-3"><div class="card-body tiny text-muted"><i class="bi bi-info-circle me-1"></i>Applications are reviewed and approved by the college administrator. Approved leave counts toward your leave record.</div></div>
  </div>
  <div class="col-lg-8">
    <div class="row g-2 mb-3">
      <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Total Applications</div><div class="v"><?= count($leaves) ?></div></div></div>
      <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Pending</div><div class="v text-warning"><?= $stats['Pending'] ?? 0 ?></div></div></div>
      <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Approved</div><div class="v text-success"><?= $stats['Approved'] ?? 0 ?></div></div></div>
      <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Approved Days</div><div class="v"><?= $daysTaken ?></div></div></div>
    </div>
    <div class="card"><div class="card-header"><i class="bi bi-list-check text-warning me-2"></i>My Leave Applications</div>
      <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Type</th><th>Dates</th><th>Days</th><th>Reason</th><th>Status</th><th>Remark</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($leaves as $l): $d = (int)((strtotime($l['to_date']) - strtotime($l['from_date'])) / 86400) + 1; ?>
          <tr>
            <td><span class="badge bg-secondary"><?= e($l['leave_type']) ?></span></td>
            <td class="tiny"><?= fmtDate($l['from_date']) ?><div class="text-muted">to <?= fmtDate($l['to_date']) ?></div></td>
            <td><?= $d ?></td>
            <td class="tiny" style="max-width:200px;"><?= e($l['reason']) ?></td>
            <td><?= statusBadge($l['status']) ?></td>
            <td class="tiny"><?= e($l['admin_remark'] ?: '—') ?><?= $l['approver'] && $l['status'] !== 'Pending' ? '<div class="text-muted" style="font-size:.7rem;">by ' . e($l['approver']) . '</div>' : '' ?></td>
            <td><?php if ($l['status'] === 'Pending'): ?><form method="POST" onsubmit="return confirm('Withdraw this leave application?')"><?php csrfField(); ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>"><button class="btn btn-sm btn-outline-danger">Withdraw</button></form><?php else: ?><span class="tiny text-muted">—</span><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$leaves): ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-calendar-x"></i>No leave applications yet.</div></td></tr><?php endif; ?>
        </tbody>
      </table></div></div>
    </div>
  </div>
</div>
<?php
$js = '<script>(function(){var f=document.getElementById("fromDate"),t=document.getElementById("toDate"),o=document.getElementById("dayCount");function u(){if(!f.value){o.textContent="";return;}t.min=f.value;var d=Math.round((new Date(t.value)-new Date(f.value))/86400000)+1;o.textContent=d>0?("Duration: "+d+" day(s)"):"End date must be on or after start date";}f.addEventListener("change",u);t.addEventListener("change",u);u();})();</script>';
panelClose($js);
?>
