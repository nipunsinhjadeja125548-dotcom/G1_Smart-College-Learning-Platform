<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'student_management');
$u = currentUser();
$departments = dbAll($conn, "SELECT id, name, code FROM departments ORDER BY name");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'save') {
        $id = (int)post('id');
        $name = post('name'); $email = strtolower(post('email')); $phone = post('phone');
        $enrollment = strtoupper(post('enrollment_no'));
        $deptId = (int)post('department_id'); $semester = max(1, min(8, (int)post('semester')));
        $batch = (int)post('batch_year') ?: (int)date('Y'); $gender = post('gender', 'Male');
        $dob = post('dob') ?: null; $address = post('address'); $guardian = post('guardian_name'); $gphone = post('guardian_phone');
        $admission = post('admission_date') ?: date('Y-m-d'); $active = post('is_active') === '0' ? 0 : 1;

        if (mb_strlen($name) < 3) flashRedirect('error', 'Full name must be at least 3 characters.', 'student_management.php');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) flashRedirect('error', 'Enter a valid email address.', 'student_management.php');
        if (!preg_match('/^[A-Z0-9]{3,30}$/', $enrollment)) flashRedirect('error', 'Enrollment number must be 3–30 letters/digits.', 'student_management.php');
        if (!dbOne($conn, "SELECT id FROM departments WHERE id=?", 'i', [$deptId])) flashRedirect('error', 'Select a valid department.', 'student_management.php');
        if (!in_array($gender, ['Male', 'Female', 'Other'], true)) $gender = 'Male';
        if ($phone !== '' && !preg_match('/^[0-9]{10,15}$/', $phone)) flashRedirect('error', 'Phone must be 10–15 digits.', 'student_management.php');
        if ($gphone !== '' && !preg_match('/^[0-9]{10,15}$/', $gphone)) flashRedirect('error', 'Guardian phone must be 10–15 digits.', 'student_management.php');

        if ($id > 0) {
            $cur = dbOne($conn, "SELECT s.*, u.id uid FROM students s JOIN users u ON u.id=s.user_id WHERE s.id=?", 'i', [$id]);
            if (!$cur) flashRedirect('error', 'Student not found.', 'student_management.php');
            if (dbOne($conn, "SELECT id FROM users WHERE email=? AND id<>?", 'si', [$email, (int)$cur['uid']])) flashRedirect('error', 'Email is already used by another account.', 'student_management.php?edit=' . $id);
            if (dbOne($conn, "SELECT id FROM students WHERE enrollment_no=? AND id<>?", 'si', [$enrollment, $id])) flashRedirect('error', 'Enrollment number already exists.', 'student_management.php?edit=' . $id);
            if (dbOne($conn, "SELECT id FROM users WHERE user_code=? AND id<>?", 'si', [$enrollment, (int)$cur['uid']])) flashRedirect('error', 'Enrollment number conflicts with another user code.', 'student_management.php?edit=' . $id);
            $conn->begin_transaction();
            try {
                dbRun($conn, "UPDATE users SET name=?, email=?, phone=?, user_code=?, is_active=? WHERE id=?", 'ssssii', [$name, $email, $phone, $enrollment, $active, (int)$cur['uid']]);
                dbRun($conn, "UPDATE students SET enrollment_no=?, department_id=?, semester=?, batch_year=?, dob=?, gender=?, address=?, guardian_name=?, guardian_phone=?, admission_date=? WHERE id=?", 'siiissssssi', [$enrollment, $deptId, $semester, $batch, $dob, $gender, $address, $guardian, $gphone, $admission, $id]);
                $conn->commit();
            } catch (Throwable $e) { $conn->rollback(); flashRedirect('error', 'Could not update student. Please check the details.', 'student_management.php?edit=' . $id); }
            logActivity($conn, 'Updated Student', 'Students', $name . ' (' . $enrollment . ')');
            flashRedirect('success', 'Student record updated.', 'student_management.php');
        }

        if (dbOne($conn, "SELECT id FROM users WHERE email=?", 's', [$email])) flashRedirect('error', 'Email is already registered.', 'student_management.php');
        if (dbOne($conn, "SELECT id FROM students WHERE enrollment_no=?", 's', [$enrollment])) flashRedirect('error', 'Enrollment number already exists.', 'student_management.php');
        if (dbOne($conn, "SELECT id FROM users WHERE user_code=?", 's', [$enrollment])) flashRedirect('error', 'Enrollment number conflicts with another user code.', 'student_management.php');
        $passPlain = post('password') ?: 'root';
        if (strlen($passPlain) < 4) flashRedirect('error', 'Password must be at least 4 characters.', 'student_management.php');
        $hash = password_hash($passPlain, PASSWORD_BCRYPT);
        $conn->begin_transaction();
        try {
            $uid = dbInsert($conn, "INSERT INTO users (name, email, password, role, user_code, phone, is_active) VALUES (?,?,?,'student',?,?,?)", 'sssssi', [$name, $email, $hash, $enrollment, $phone, $active]);
            $sid = dbInsert($conn, "INSERT INTO students (user_id, enrollment_no, department_id, semester, batch_year, dob, gender, address, guardian_name, guardian_phone, admission_date) VALUES (?,?,?,?,?,?,?,?,?,?,?)", 'isiiissssss', [$uid, $enrollment, $deptId, $semester, $batch, $dob, $gender, $address, $guardian, $gphone, $admission]);
            $conn->commit();
        } catch (Throwable $e) { $conn->rollback(); flashRedirect('error', 'Could not create student account.', 'student_management.php'); }
        logActivity($conn, 'Added Student', 'Students', $name . ' (' . $enrollment . ')');
        flashRedirect('success', 'Student account created for ' . $name . '. Default password: ' . $passPlain, 'student_management.php');
    }

    if ($action === 'toggle') {
        $id = (int)post('id');
        $row = dbOne($conn, "SELECT s.id, u.id uid, u.name, u.is_active FROM students s JOIN users u ON u.id=s.user_id WHERE s.id=?", 'i', [$id]);
        if ($row) {
            $new = (int)$row['is_active'] ? 0 : 1;
            dbRun($conn, "UPDATE users SET is_active=? WHERE id=?", 'ii', [$new, (int)$row['uid']]);
            logActivity($conn, $new ? 'Activated Student' : 'Blocked Student', 'Students', $row['name']);
            flashRedirect('success', $row['name'] . ' has been ' . ($new ? 'activated' : 'blocked') . '.', 'student_management.php');
        }
        flashRedirect('error', 'Student not found.', 'student_management.php');
    }

    if ($action === 'reset_password') {
        $id = (int)post('id');
        $row = dbOne($conn, "SELECT s.id, u.id uid, u.name FROM students s JOIN users u ON u.id=s.user_id WHERE s.id=?", 'i', [$id]);
        if ($row) {
            dbRun($conn, "UPDATE users SET password=? WHERE id=?", 'si', [password_hash('root', PASSWORD_BCRYPT), (int)$row['uid']]);
            logActivity($conn, 'Reset Student Password', 'Students', $row['name']);
            flashRedirect('success', 'Password for ' . $row['name'] . ' has been reset to "root".', 'student_management.php');
        }
        flashRedirect('error', 'Student not found.', 'student_management.php');
    }

    if ($action === 'delete') {
        $id = (int)post('id');
        $row = dbOne($conn, "SELECT s.id, u.id uid, u.name FROM students s JOIN users u ON u.id=s.user_id WHERE s.id=?", 'i', [$id]);
        if ($row) {
            dbRun($conn, "DELETE FROM users WHERE id=?", 'i', [(int)$row['uid']]);
            logActivity($conn, 'Deleted Student', 'Students', $row['name']);
            flashRedirect('success', 'Student and all related records deleted.', 'student_management.php');
        }
        flashRedirect('error', 'Student not found.', 'student_management.php');
    }
}

$q = get('q'); $deptFilter = (int)get('dept'); $semFilter = (int)get('semester'); $statusFilter = get('status');
$where = "WHERE 1=1"; $types = ''; $params = [];
if ($q !== '') {
    $like = '%' . $q . '%';
    $where .= " AND (u.name LIKE ? OR u.email LIKE ? OR s.enrollment_no LIKE ? OR u.phone LIKE ?)";
    $types .= 'ssss'; array_push($params, $like, $like, $like, $like);
}
if ($deptFilter > 0) { $where .= " AND s.department_id=?"; $types .= 'i'; $params[] = $deptFilter; }
if ($semFilter > 0) { $where .= " AND s.semester=?"; $types .= 'i'; $params[] = $semFilter; }
if ($statusFilter === 'active') $where .= " AND u.is_active=1";
elseif ($statusFilter === 'blocked') $where .= " AND u.is_active=0";

$sql = "SELECT s.*, u.name, u.email, u.phone as user_phone, u.is_active, u.last_login_at, d.name dept_name, d.code dept_code,
    (SELECT COUNT(*) FROM enrollments e WHERE e.student_id=s.id) course_count,
    (SELECT ROUND(100*SUM(a.status IN ('Present','Late'))/NULLIF(COUNT(*),0),1) FROM attendance a WHERE a.student_id=s.id) att_pct,
    (SELECT COALESCE(SUM(f.amount),0) FROM fees f WHERE f.student_id=s.id AND f.status <> 'Paid') fee_due
    FROM students s JOIN users u ON u.id=s.user_id JOIN departments d ON d.id=s.department_id
    $where ORDER BY u.name";
$students = dbAll($conn, $sql, $types, $params);

if (get('export') === 'csv') {
    $out = [];
    foreach ($students as $s) {
        $out[] = [$s['enrollment_no'], $s['name'], $s['email'], $s['phone'], $s['dept_name'], 'Sem ' . $s['semester'], $s['batch_year'], $s['gender'], $s['guardian_name'], $s['guardian_phone'], (int)$s['is_active'] ? 'Active' : 'Blocked', $s['att_pct'] !== null ? $s['att_pct'] . '%' : '', $s['fee_due']];
    }
    downloadCsv('students_' . date('Ymd') . '.csv', ['Enrollment No', 'Name', 'Email', 'Phone', 'Department', 'Semester', 'Batch', 'Gender', 'Guardian', 'Guardian Phone', 'Status', 'Attendance %', 'Fee Due'], $out);
}

$editId = (int)get('edit');
$edit = $editId > 0 ? dbOne($conn, "SELECT s.*, u.name, u.email, u.phone as user_phone, u.is_active FROM students s JOIN users u ON u.id=s.user_id WHERE s.id=?", 'i', [$editId]) : null;
$e = $edit ?: ['id' => 0, 'name' => '', 'email' => '', 'user_phone' => '', 'enrollment_no' => '', 'department_id' => '', 'semester' => 1, 'batch_year' => date('Y'), 'dob' => '', 'gender' => 'Male', 'address' => '', 'guardian_name' => '', 'guardian_phone' => '', 'admission_date' => date('Y-m-d'), 'is_active' => 1];
$activeCount = (int)(dbOne($conn, "SELECT COUNT(*) c FROM students s JOIN users u ON u.id=s.user_id WHERE u.is_active=1")['c'] ?? 0);
$blockedCount = (int)(dbOne($conn, "SELECT COUNT(*) c FROM students s JOIN users u ON u.id=s.user_id WHERE u.is_active=0")['c'] ?? 0);

panelOpen('Student Management', 'sidebar_admin.php', 'Add, edit, block or remove student accounts and view academic summaries',
    '<a href="?export=csv&q=' . urlencode($q) . '&dept=' . $deptFilter . '&semester=' . $semFilter . '&status=' . urlencode($statusFilter) . '" class="btn btn-sm btn-outline-success"><i class="bi bi-filetype-csv me-1"></i>Export CSV</a>');
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Total Students</div><div class="v text-primary"><?= $activeCount + $blockedCount ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Active Accounts</div><div class="v text-success"><?= $activeCount ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Blocked Accounts</div><div class="v text-danger"><?= $blockedCount ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Departments</div><div class="v"><?= count($departments) ?></div></div></div>
</div>

<div class="row g-3">
  <div class="col-xl-4">
    <div class="card">
      <div class="card-header d-flex align-items-center"><i class="bi bi-person-plus text-warning me-2"></i><?= $edit ? 'Edit Student' : 'Add New Student' ?><?php if ($edit): ?><a href="student_management.php" class="btn btn-sm btn-outline-secondary ms-auto">Cancel</a><?php endif; ?></div>
      <div class="card-body">
        <form method="POST">
          <?php csrfField(); ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
          <div class="row g-2">
            <div class="col-12"><label class="form-label">Full Name <span class="text-danger">*</span></label><input type="text" name="name" class="form-control form-control-sm" required minlength="3" maxlength="100" value="<?= e($e['name']) ?>"></div>
            <div class="col-12"><label class="form-label">Email <span class="text-danger">*</span></label><input type="email" name="email" class="form-control form-control-sm" required value="<?= e($e['email']) ?>"></div>
            <div class="col-6"><label class="form-label">Enrollment No. <span class="text-danger">*</span></label><input type="text" name="enrollment_no" class="form-control form-control-sm" required pattern="[A-Za-z0-9]{3,30}" value="<?= e($e['enrollment_no']) ?>" placeholder="STU2026001"></div>
            <div class="col-6"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control form-control-sm" pattern="[0-9]{10,15}" value="<?= e($e['user_phone'] ?? '') ?>"></div>
            <div class="col-7"><label class="form-label">Department <span class="text-danger">*</span></label><select name="department_id" class="form-select form-select-sm" required><?= options($departments, 'id', 'name', $e['department_id'], 'Select department') ?></select></div>
            <div class="col-5"><label class="form-label">Semester <span class="text-danger">*</span></label><select name="semester" class="form-select form-select-sm"><?php for ($i = 1; $i <= 8; $i++): ?><option value="<?= $i ?>" <?= (int)$e['semester'] === $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
            <div class="col-6"><label class="form-label">Batch Year</label><input type="number" name="batch_year" class="form-control form-control-sm" min="2000" max="2100" value="<?= e($e['batch_year']) ?>"></div>
            <div class="col-6"><label class="form-label">Gender</label><select name="gender" class="form-select form-select-sm"><?php foreach (['Male', 'Female', 'Other'] as $g): ?><option <?= $e['gender'] === $g ? 'selected' : '' ?>><?= $g ?></option><?php endforeach; ?></select></div>
            <div class="col-6"><label class="form-label">Date of Birth</label><input type="date" name="dob" class="form-control form-control-sm" value="<?= e($e['dob']) ?>"></div>
            <div class="col-6"><label class="form-label">Admission Date</label><input type="date" name="admission_date" class="form-control form-control-sm" value="<?= e($e['admission_date']) ?>"></div>
            <div class="col-6"><label class="form-label">Guardian Name</label><input type="text" name="guardian_name" class="form-control form-control-sm" maxlength="100" value="<?= e($e['guardian_name']) ?>"></div>
            <div class="col-6"><label class="form-label">Guardian Phone</label><input type="text" name="guardian_phone" class="form-control form-control-sm" pattern="[0-9]{10,15}" value="<?= e($e['guardian_phone']) ?>"></div>
            <div class="col-12"><label class="form-label">Address</label><textarea name="address" class="form-control form-control-sm" rows="2"><?= e($e['address']) ?></textarea></div>
            <?php if (!$edit): ?><div class="col-6"><label class="form-label">Initial Password</label><input type="text" name="password" class="form-control form-control-sm" value="root" maxlength="50"></div><?php endif; ?>
            <div class="col-6"><label class="form-label">Account Status</label><select name="is_active" class="form-select form-select-sm"><option value="1" <?= (int)$e['is_active'] === 1 ? 'selected' : '' ?>>Active</option><option value="0" <?= (int)$e['is_active'] === 0 ? 'selected' : '' ?>>Blocked</option></select></div>
            <div class="col-12 mt-3"><button class="btn btn-warning w-100 fw-semibold"><i class="bi bi-save me-1"></i><?= $edit ? 'Update Student' : 'Create Student Account' ?></button></div>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-xl-8">
    <div class="card mb-3"><div class="card-body py-3">
      <form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
        <input type="text" name="q" class="form-control form-control-sm" style="max-width:200px;" placeholder="Name, email, enrollment, phone" value="<?= e($q) ?>">
        <select name="dept" class="form-select form-select-sm" style="max-width:170px;"><option value="">All Departments</option><?= options($departments, 'id', 'name', $deptFilter) ?></select>
        <select name="semester" class="form-select form-select-sm" style="max-width:120px;"><option value="">All Semesters</option><?php for ($i = 1; $i <= 8; $i++): ?><option value="<?= $i ?>" <?= $semFilter === $i ? 'selected' : '' ?>>Sem <?= $i ?></option><?php endfor; ?></select>
        <select name="status" class="form-select form-select-sm" style="max-width:130px;"><option value="">All Status</option><option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option><option value="blocked" <?= $statusFilter === 'blocked' ? 'selected' : '' ?>>Blocked</option></select>
        <button class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>Filter</button>
        <?php if ($q !== '' || $deptFilter || $semFilter || $statusFilter !== ''): ?><a href="student_management.php" class="btn btn-sm btn-outline-secondary">Reset</a><?php endif; ?>
        <span class="badge bg-secondary ms-auto"><?= count($students) ?> student(s)</span>
      </form>
    </div></div>

    <div class="card"><div class="card-body p-0"><div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Student</th><th>Department / Sem</th><th>Contact</th><th>Attendance</th><th>Fee Due</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($students as $s): ?>
          <tr>
            <td><div class="fw-semibold tiny"><?= e($s['name']) ?></div><div class="text-muted" style="font-size:.72rem;"><code><?= e($s['enrollment_no']) ?></code> &middot; <?= e($s['email']) ?></div></td>
            <td class="tiny"><?= e($s['dept_name']) ?><div class="text-muted">Sem <?= (int)$s['semester'] ?> &middot; Batch <?= e($s['batch_year']) ?></div></td>
            <td class="tiny"><?= e($s['user_phone'] ?: '—') ?><div class="text-muted">G: <?= e($s['guardian_name'] ?: '—') ?></div></td>
            <td><?= $s['att_pct'] !== null ? attBadge((float)$s['att_pct']) : '<span class="tiny text-muted">—</span>' ?></td>
            <td class="tiny <?= (float)$s['fee_due'] > 0 ? 'text-danger fw-semibold' : 'text-success' ?>"><?= inr($s['fee_due']) ?></td>
            <td><?= activeBadge($s['is_active']) ?></td>
            <td class="text-nowrap">
              <a href="?edit=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="bi bi-pencil"></i></a>
              <form method="POST" class="d-inline" onsubmit="return confirm('Change account status for <?= e($s['name']) ?>?')"><?php csrfField(); ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm btn-outline-<?= (int)$s['is_active'] ? 'warning' : 'success' ?>" title="<?= (int)$s['is_active'] ? 'Block' : 'Activate' ?>"><i class="bi bi-<?= (int)$s['is_active'] ? 'slash-circle' : 'check-circle' ?>"></i></button></form>
              <form method="POST" class="d-inline" onsubmit="return confirm('Reset password of <?= e($s['name']) ?> to default (root)?')"><?php csrfField(); ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm btn-outline-secondary" title="Reset password"><i class="bi bi-key"></i></button></form>
              <form method="POST" class="d-inline" onsubmit="return confirm('Delete <?= e($s['name']) ?> and ALL related records? This cannot be undone.')"><?php csrfField(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button></form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$students): ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-people"></i>No students match your filters.</div></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div></div></div>
  </div>
</div>
<?php panelClose(); ?>
