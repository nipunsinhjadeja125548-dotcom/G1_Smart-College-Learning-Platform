<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'faculty_management');
$u = currentUser();
$departments = dbAll($conn, "SELECT id, name, code FROM departments ORDER BY name");
$designations = ['Professor', 'Associate Professor', 'Assistant Professor', 'Visiting Faculty', 'Lab Instructor'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'save') {
        $id = (int)post('id');
        $name = post('name'); $email = strtolower(post('email')); $phone = post('phone');
        $empId = strtoupper(post('employee_id'));
        $deptId = (int)post('department_id'); $designation = post('designation', 'Assistant Professor');
        $qualification = post('qualification'); $joining = post('joining_date') ?: null; $specialization = post('specialization');
        $active = post('is_active') === '0' ? 0 : 1;

        if (mb_strlen($name) < 3) flashRedirect('error', 'Full name must be at least 3 characters.', 'faculty_management.php');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) flashRedirect('error', 'Enter a valid email address.', 'faculty_management.php');
        if (!preg_match('/^[A-Z0-9-]{3,30}$/', $empId)) flashRedirect('error', 'Employee ID must be 3–30 letters, digits or hyphens.', 'faculty_management.php');
        if (!dbOne($conn, "SELECT id FROM departments WHERE id=?", 'i', [$deptId])) flashRedirect('error', 'Select a valid department.', 'faculty_management.php');
        if (!in_array($designation, $designations, true)) $designation = 'Assistant Professor';
        if ($phone !== '' && !preg_match('/^[0-9]{10,15}$/', $phone)) flashRedirect('error', 'Phone must be 10–15 digits.', 'faculty_management.php');

        if ($id > 0) {
            $cur = dbOne($conn, "SELECT f.*, u.id uid FROM faculty f JOIN users u ON u.id=f.user_id WHERE f.id=?", 'i', [$id]);
            if (!$cur) flashRedirect('error', 'Faculty member not found.', 'faculty_management.php');
            if (dbOne($conn, "SELECT id FROM users WHERE email=? AND id<>?", 'si', [$email, (int)$cur['uid']])) flashRedirect('error', 'Email is already used by another account.', 'faculty_management.php?edit=' . $id);
            if (dbOne($conn, "SELECT id FROM faculty WHERE employee_id=? AND id<>?", 'si', [$empId, $id])) flashRedirect('error', 'Employee ID already exists.', 'faculty_management.php?edit=' . $id);
            if (dbOne($conn, "SELECT id FROM users WHERE user_code=? AND id<>?", 'si', [$empId, (int)$cur['uid']])) flashRedirect('error', 'Employee ID conflicts with another user code.', 'faculty_management.php?edit=' . $id);
            $conn->begin_transaction();
            try {
                dbRun($conn, "UPDATE users SET name=?, email=?, phone=?, user_code=?, is_active=? WHERE id=?", 'ssssii', [$name, $email, $phone, $empId, $active, (int)$cur['uid']]);
                dbRun($conn, "UPDATE faculty SET employee_id=?, department_id=?, designation=?, qualification=?, joining_date=?, specialization=? WHERE id=?", 'sissssi', [$empId, $deptId, $designation, $qualification, $joining, $specialization, $id]);
                $conn->commit();
            } catch (Throwable $e) { $conn->rollback(); flashRedirect('error', 'Could not update faculty member.', 'faculty_management.php?edit=' . $id); }
            logActivity($conn, 'Updated Faculty', 'Faculty', $name . ' (' . $empId . ')');
            flashRedirect('success', 'Faculty record updated.', 'faculty_management.php');
        }

        if (dbOne($conn, "SELECT id FROM users WHERE email=?", 's', [$email])) flashRedirect('error', 'Email is already registered.', 'faculty_management.php');
        if (dbOne($conn, "SELECT id FROM faculty WHERE employee_id=?", 's', [$empId])) flashRedirect('error', 'Employee ID already exists.', 'faculty_management.php');
        if (dbOne($conn, "SELECT id FROM users WHERE user_code=?", 's', [$empId])) flashRedirect('error', 'Employee ID conflicts with another user code.', 'faculty_management.php');
        $passPlain = post('password') ?: 'root';
        if (strlen($passPlain) < 4) flashRedirect('error', 'Password must be at least 4 characters.', 'faculty_management.php');
        $hash = password_hash($passPlain, PASSWORD_BCRYPT);
        $conn->begin_transaction();
        try {
            $uid = dbInsert($conn, "INSERT INTO users (name, email, password, role, user_code, phone, is_active) VALUES (?,?,?,'faculty',?,?,?)", 'sssssi', [$name, $email, $hash, $empId, $phone, $active]);
            dbInsert($conn, "INSERT INTO faculty (user_id, employee_id, department_id, designation, qualification, joining_date, specialization) VALUES (?,?,?,?,?,?,?)", 'isissss', [$uid, $empId, $deptId, $designation, $qualification, $joining, $specialization]);
            $conn->commit();
        } catch (Throwable $e) { $conn->rollback(); flashRedirect('error', 'Could not create faculty account.', 'faculty_management.php'); }
        logActivity($conn, 'Added Faculty', 'Faculty', $name . ' (' . $empId . ')');
        flashRedirect('success', 'Faculty account created for ' . $name . '. Initial password: ' . $passPlain, 'faculty_management.php');
    }

    if ($action === 'toggle') {
        $id = (int)post('id');
        $row = dbOne($conn, "SELECT f.id, u.id uid, u.name, u.is_active FROM faculty f JOIN users u ON u.id=f.user_id WHERE f.id=?", 'i', [$id]);
        if ($row) {
            $new = (int)$row['is_active'] ? 0 : 1;
            dbRun($conn, "UPDATE users SET is_active=? WHERE id=?", 'ii', [$new, (int)$row['uid']]);
            logActivity($conn, $new ? 'Activated Faculty' : 'Blocked Faculty', 'Faculty', $row['name']);
            flashRedirect('success', $row['name'] . ' has been ' . ($new ? 'activated' : 'blocked') . '.', 'faculty_management.php');
        }
        flashRedirect('error', 'Faculty member not found.', 'faculty_management.php');
    }

    if ($action === 'reset_password') {
        $id = (int)post('id');
        $row = dbOne($conn, "SELECT f.id, u.id uid, u.name FROM faculty f JOIN users u ON u.id=f.user_id WHERE f.id=?", 'i', [$id]);
        if ($row) {
            dbRun($conn, "UPDATE users SET password=? WHERE id=?", 'si', [password_hash('root', PASSWORD_BCRYPT), (int)$row['uid']]);
            logActivity($conn, 'Reset Faculty Password', 'Faculty', $row['name']);
            flashRedirect('success', 'Password for ' . $row['name'] . ' has been reset to "root".', 'faculty_management.php');
        }
        flashRedirect('error', 'Faculty member not found.', 'faculty_management.php');
    }

    if ($action === 'delete') {
        $id = (int)post('id');
        $row = dbOne($conn, "SELECT f.id, u.id uid, u.name FROM faculty f JOIN users u ON u.id=f.user_id WHERE f.id=?", 'i', [$id]);
        if ($row) {
            dbRun($conn, "DELETE FROM users WHERE id=?", 'i', [(int)$row['uid']]);
            logActivity($conn, 'Deleted Faculty', 'Faculty', $row['name']);
            flashRedirect('success', 'Faculty member and related records deleted.', 'faculty_management.php');
        }
        flashRedirect('error', 'Faculty member not found.', 'faculty_management.php');
    }

    if ($action === 'leave_decision') {
        $id = (int)post('id'); $decision = post('decision'); $remark = post('admin_remark');
        if (!in_array($decision, ['Approved', 'Rejected'], true)) flashRedirect('error', 'Invalid decision.', 'faculty_management.php?tab=leave');
        $row = dbOne($conn, "SELECT l.*, u.name faculty_name, f.user_id faculty_user FROM leave_requests l JOIN faculty f ON f.id=l.faculty_id JOIN users u ON u.id=f.user_id WHERE l.id=?", 'i', [$id]);
        if (!$row) flashRedirect('error', 'Leave request not found.', 'faculty_management.php?tab=leave');
        if ($row['status'] !== 'Pending') flashRedirect('error', 'This leave request has already been processed.', 'faculty_management.php?tab=leave');
        dbRun($conn, "UPDATE leave_requests SET status=?, approved_by=?, admin_remark=? WHERE id=?", 'sisi', [$decision, (int)$u['id'], $remark, $id]);
        notifyUser($conn, (int)$row['faculty_user'], 'Leave request ' . strtolower($decision), 'Your ' . $row['leave_type'] . ' leave from ' . fmtDate($row['from_date']) . ' to ' . fmtDate($row['to_date']) . ' was ' . strtolower($decision) . '.' . ($remark !== '' ? ' Remark: ' . $remark : ''), $decision === 'Approved' ? 'success' : 'warning');
        logActivity($conn, $decision . ' Leave Request', 'Leave', $row['faculty_name'] . ' — ' . $row['leave_type'] . ' (' . $row['from_date'] . ' to ' . $row['to_date'] . ')');
        flashRedirect('success', 'Leave request ' . strtolower($decision) . '.', 'faculty_management.php?tab=leave');
    }
}

$tab = get('tab') === 'leave' ? 'leave' : 'faculty';
$q = get('q'); $deptFilter = (int)get('dept');
$where = "WHERE 1=1"; $types = ''; $params = [];
if ($q !== '') { $like = '%' . $q . '%'; $where .= " AND (u.name LIKE ? OR u.email LIKE ? OR f.employee_id LIKE ? OR f.specialization LIKE ?)"; $types .= 'ssss'; array_push($params, $like, $like, $like, $like); }
if ($deptFilter > 0) { $where .= " AND f.department_id=?"; $types .= 'i'; $params[] = $deptFilter; }
$faculty = dbAll($conn, "SELECT f.*, u.name, u.email, u.phone, u.is_active, u.last_login_at, d.name dept_name, d.code dept_code,
    (SELECT COUNT(*) FROM class_assignments ca WHERE ca.faculty_id=f.id) assignments,
    (SELECT COUNT(*) FROM timetable t WHERE t.faculty_id=f.id) weekly_classes,
    (SELECT ROUND(AVG(fb.rating),2) FROM feedback fb WHERE fb.faculty_id=f.id) avg_rating,
    (SELECT COUNT(*) FROM leave_requests lr WHERE lr.faculty_id=f.id AND lr.status='Pending') pending_leaves
    FROM faculty f JOIN users u ON u.id=f.user_id JOIN departments d ON d.id=f.department_id $where ORDER BY u.name", $types, $params);

if (get('export') === 'csv') {
    $out = [];
    foreach ($faculty as $f) $out[] = [$f['employee_id'], $f['name'], $f['email'], $f['phone'], $f['dept_name'], $f['designation'], $f['qualification'], $f['specialization'], $f['joining_date'], (int)$f['is_active'] ? 'Active' : 'Blocked', $f['assignments'], $f['avg_rating'] ?? ''];
    downloadCsv('faculty_' . date('Ymd') . '.csv', ['Employee ID', 'Name', 'Email', 'Phone', 'Department', 'Designation', 'Qualification', 'Specialization', 'Joining Date', 'Status', 'Course Assignments', 'Avg Rating'], $out);
}

$editId = (int)get('edit');
$edit = $editId > 0 ? dbOne($conn, "SELECT f.*, u.name, u.email, u.phone, u.is_active FROM faculty f JOIN users u ON u.id=f.user_id WHERE f.id=?", 'i', [$editId]) : null;
$e = $edit ?: ['id' => 0, 'name' => '', 'email' => '', 'phone' => '', 'employee_id' => '', 'department_id' => '', 'designation' => 'Assistant Professor', 'qualification' => '', 'joining_date' => date('Y-m-d'), 'specialization' => '', 'is_active' => 1];

$leaves = dbAll($conn, "SELECT l.*, u.name faculty_name, f.employee_id, d.name dept_name, a.name approver
    FROM leave_requests l JOIN faculty f ON f.id=l.faculty_id JOIN users u ON u.id=f.user_id JOIN departments d ON d.id=f.department_id
    LEFT JOIN users a ON a.id=l.approved_by ORDER BY FIELD(l.status,'Pending','Approved','Rejected'), l.applied_at DESC");
$leaveStats = ['Pending' => 0, 'Approved' => 0, 'Rejected' => 0];
foreach ($leaves as $l) $leaveStats[$l['status']] = ($leaveStats[$l['status']] ?? 0) + 1;
$activeCount = count(array_filter($faculty, fn($f) => (int)$f['is_active'] === 1));

panelOpen('Faculty Management', 'sidebar_admin.php', 'Manage faculty accounts, course workload and leave approvals',
    '<a href="?export=csv&q=' . urlencode($q) . '&dept=' . $deptFilter . '" class="btn btn-sm btn-outline-success"><i class="bi bi-filetype-csv me-1"></i>Export CSV</a>');
?>
<ul class="nav nav-tabs mb-3">
  <li class="nav-item"><a class="nav-link <?= $tab === 'faculty' ? 'active' : '' ?>" href="faculty_management.php"><i class="bi bi-person-badge me-1"></i>Faculty Members <span class="badge bg-secondary ms-1"><?= count($faculty) ?></span></a></li>
  <li class="nav-item"><a class="nav-link <?= $tab === 'leave' ? 'active' : '' ?>" href="?tab=leave"><i class="bi bi-calendar-x me-1"></i>Leave Requests <span class="badge bg-warning text-dark ms-1"><?= $leaveStats['Pending'] ?> pending</span></a></li>
</ul>

<?php if ($tab === 'faculty'): ?>
<div class="row g-3 mb-3">
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Total Faculty</div><div class="v text-success"><?= count($faculty) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Active Accounts</div><div class="v"><?= $activeCount ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Pending Leaves</div><div class="v text-warning"><?= $leaveStats['Pending'] ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Departments</div><div class="v"><?= count($departments) ?></div></div></div>
</div>

<div class="row g-3">
  <div class="col-xl-4">
    <div class="card">
      <div class="card-header d-flex align-items-center"><i class="bi bi-person-plus text-warning me-2"></i><?= $edit ? 'Edit Faculty' : 'Add New Faculty' ?><?php if ($edit): ?><a href="faculty_management.php" class="btn btn-sm btn-outline-secondary ms-auto">Cancel</a><?php endif; ?></div>
      <div class="card-body"><form method="POST">
        <?php csrfField(); ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
        <div class="row g-2">
          <div class="col-12"><label class="form-label">Full Name <span class="text-danger">*</span></label><input type="text" name="name" class="form-control form-control-sm" required minlength="3" maxlength="100" value="<?= e($e['name']) ?>"></div>
          <div class="col-12"><label class="form-label">Email <span class="text-danger">*</span></label><input type="email" name="email" class="form-control form-control-sm" required value="<?= e($e['email']) ?>"></div>
          <div class="col-6"><label class="form-label">Employee ID <span class="text-danger">*</span></label><input type="text" name="employee_id" class="form-control form-control-sm" required pattern="[A-Za-z0-9-]{3,30}" value="<?= e($e['employee_id']) ?>" placeholder="FAC005"></div>
          <div class="col-6"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control form-control-sm" pattern="[0-9]{10,15}" value="<?= e($e['phone'] ?? '') ?>"></div>
          <div class="col-7"><label class="form-label">Department <span class="text-danger">*</span></label><select name="department_id" class="form-select form-select-sm" required><?= options($departments, 'id', 'name', $e['department_id'], 'Select department') ?></select></div>
          <div class="col-5"><label class="form-label">Designation</label><select name="designation" class="form-select form-select-sm"><?php foreach ($designations as $d): ?><option <?= $e['designation'] === $d ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?></select></div>
          <div class="col-12"><label class="form-label">Qualification</label><input type="text" name="qualification" class="form-control form-control-sm" maxlength="150" value="<?= e($e['qualification']) ?>" placeholder="e.g. PhD Computer Science"></div>
          <div class="col-12"><label class="form-label">Specialization</label><input type="text" name="specialization" class="form-control form-control-sm" maxlength="150" value="<?= e($e['specialization']) ?>" placeholder="e.g. AI, Databases"></div>
          <div class="col-6"><label class="form-label">Joining Date</label><input type="date" name="joining_date" class="form-control form-control-sm" value="<?= e($e['joining_date']) ?>"></div>
          <div class="col-6"><label class="form-label">Status</label><select name="is_active" class="form-select form-select-sm"><option value="1" <?= (int)$e['is_active'] === 1 ? 'selected' : '' ?>>Active</option><option value="0" <?= (int)$e['is_active'] === 0 ? 'selected' : '' ?>>Blocked</option></select></div>
          <?php if (!$edit): ?><div class="col-12"><label class="form-label">Initial Password</label><input type="text" name="password" class="form-control form-control-sm" value="root" maxlength="50"></div><?php endif; ?>
          <div class="col-12 mt-3"><button class="btn btn-warning w-100 fw-semibold"><i class="bi bi-save me-1"></i><?= $edit ? 'Update Faculty' : 'Create Faculty Account' ?></button></div>
        </div>
      </form></div>
    </div>
  </div>
  <div class="col-xl-8">
    <div class="card mb-3"><div class="card-body py-3">
      <form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
        <input type="text" name="q" class="form-control form-control-sm" style="max-width:220px;" placeholder="Name, email, employee ID..." value="<?= e($q) ?>">
        <select name="dept" class="form-select form-select-sm" style="max-width:190px;"><option value="">All Departments</option><?= options($departments, 'id', 'name', $deptFilter) ?></select>
        <button class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>Filter</button>
        <?php if ($q !== '' || $deptFilter): ?><a href="faculty_management.php" class="btn btn-sm btn-outline-secondary">Reset</a><?php endif; ?>
        <span class="badge bg-secondary ms-auto"><?= count($faculty) ?> faculty</span>
      </form>
    </div></div>
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Faculty</th><th>Department / Designation</th><th>Workload</th><th>Rating</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($faculty as $f): ?>
          <tr>
            <td><div class="fw-semibold tiny"><?= e($f['name']) ?></div><div class="text-muted" style="font-size:.72rem;"><code><?= e($f['employee_id']) ?></code> &middot; <?= e($f['email']) ?><?= $f['phone'] ? ' &middot; ' . e($f['phone']) : '' ?></div></td>
            <td class="tiny"><?= e($f['dept_name']) ?><div class="text-muted"><?= e($f['designation']) ?><?= $f['specialization'] ? ' &middot; ' . e(mb_strimwidth($f['specialization'], 0, 34, '...')) : '' ?></div></td>
            <td class="tiny"><?= (int)$f['assignments'] ?> course(s)<div class="text-muted"><?= (int)$f['weekly_classes'] ?> weekly class(es)</div></td>
            <td><?= $f['avg_rating'] !== null ? '<span class="badge bg-success">' . number_format((float)$f['avg_rating'], 2) . ' ★</span>' : '<span class="tiny text-muted">—</span>' ?></td>
            <td><?= activeBadge($f['is_active']) ?><?= (int)$f['pending_leaves'] > 0 ? '<div class="mt-1"><span class="badge bg-warning text-dark">' . (int)$f['pending_leaves'] . ' leave pending</span></div>' : '' ?></td>
            <td class="text-nowrap">
              <a href="?edit=<?= (int)$f['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="bi bi-pencil"></i></a>
              <form method="POST" class="d-inline" onsubmit="return confirm('Change account status for <?= e($f['name']) ?>?')"><?php csrfField(); ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="btn btn-sm btn-outline-<?= (int)$f['is_active'] ? 'warning' : 'success' ?>" title="<?= (int)$f['is_active'] ? 'Block' : 'Activate' ?>"><i class="bi bi-<?= (int)$f['is_active'] ? 'slash-circle' : 'check-circle' ?>"></i></button></form>
              <form method="POST" class="d-inline" onsubmit="return confirm('Reset password of <?= e($f['name']) ?> to root?')"><?php csrfField(); ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="btn btn-sm btn-outline-secondary" title="Reset password"><i class="bi bi-key"></i></button></form>
              <form method="POST" class="d-inline" onsubmit="return confirm('Delete <?= e($f['name']) ?> and all related data (courses, exams, materials)?')"><?php csrfField(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button></form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$faculty): ?><tr><td colspan="6"><div class="empty-state"><i class="bi bi-person-badge"></i>No faculty members match your filters.</div></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div></div></div>
  </div>
</div>

<?php else: ?>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="mini-stat"><div class="l">Pending</div><div class="v text-warning"><?= $leaveStats['Pending'] ?></div></div></div>
  <div class="col-md-4"><div class="mini-stat"><div class="l">Approved</div><div class="v text-success"><?= $leaveStats['Approved'] ?></div></div></div>
  <div class="col-md-4"><div class="mini-stat"><div class="l">Rejected</div><div class="v text-danger"><?= $leaveStats['Rejected'] ?></div></div></div>
</div>
<div class="card"><div class="card-body p-0"><div class="table-responsive">
  <table class="table table-hover align-middle mb-0">
    <thead><tr><th>Faculty</th><th>Type</th><th>Dates</th><th>Days</th><th>Reason</th><th>Status</th><th>Decision</th></tr></thead>
    <tbody>
    <?php foreach ($leaves as $l): $days = (int)((strtotime($l['to_date']) - strtotime($l['from_date'])) / 86400) + 1; ?>
      <tr>
        <td class="tiny"><div class="fw-semibold"><?= e($l['faculty_name']) ?></div><div class="text-muted"><code><?= e($l['employee_id']) ?></code> &middot; <?= e($l['dept_name']) ?></div></td>
        <td><span class="badge bg-secondary"><?= e($l['leave_type']) ?></span></td>
        <td class="tiny"><?= fmtDate($l['from_date']) ?> → <?= fmtDate($l['to_date']) ?><div class="text-muted">Applied <?= fmtDateTime($l['applied_at']) ?></div></td>
        <td class="fw-semibold"><?= $days ?></td>
        <td class="tiny" style="max-width:220px;"><?= e($l['reason']) ?></td>
        <td><?= statusBadge($l['status']) ?><?= $l['approver'] && $l['status'] !== 'Pending' ? '<div class="text-muted" style="font-size:.7rem;">by ' . e($l['approver']) . '</div>' : '' ?></td>
        <td style="min-width:260px;">
          <?php if ($l['status'] === 'Pending'): ?>
            <form method="POST" class="d-flex flex-wrap gap-1 align-items-center">
              <?php csrfField(); ?><input type="hidden" name="action" value="leave_decision"><input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
              <input type="text" name="admin_remark" class="form-control form-control-sm" style="flex:1;min-width:110px;" maxlength="255" placeholder="Remark (optional)">
              <button name="decision" value="Approved" class="btn btn-sm btn-success" onclick="return confirm('Approve this leave?')"><i class="bi bi-check2"></i></button>
              <button name="decision" value="Rejected" class="btn btn-sm btn-danger" onclick="return confirm('Reject this leave?')"><i class="bi bi-x-lg"></i></button>
            </form>
          <?php else: ?>
            <span class="tiny text-muted"><?= e($l['admin_remark'] ?: '—') ?></span>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$leaves): ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-calendar-x"></i>No leave requests submitted yet.</div></td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div></div>
<?php endif; ?>
<?php panelClose(); ?>
