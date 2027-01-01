<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'fees_management');
$u = currentUser();
$conn->query("UPDATE fees SET status='Overdue' WHERE status='Pending' AND due_date < CURDATE()");

$departments = dbAll($conn, "SELECT id, name, code FROM departments ORDER BY name");
$feeTypes = ['Tuition Fee', 'Admission Fee', 'Exam Fee', 'Library Fee', 'Transport Fee', 'Hostel Fee', 'Development Fee', 'Lab Fee'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'add_fee') {
        $studentId = (int)post('student_id'); $feeType = post('fee_type', 'Tuition Fee'); $amount = (float)post('amount');
        $due = post('due_date'); $year = post('academic_year') ?: ACADEMIC_YEAR;
        $st = dbOne($conn, "SELECT s.id, s.enrollment_no, u.name, d.name dept_name FROM students s JOIN users u ON u.id=s.user_id JOIN departments d ON d.id=s.department_id WHERE s.id=?", 'i', [$studentId]);
        if (!$st) flashRedirect('error', 'Select a valid student.', 'financial_management.php');
        if ($feeType === '') $feeType = 'Tuition Fee';
        if ($amount <= 0) flashRedirect('error', 'Amount must be greater than zero.', 'financial_management.php');
        if (!$due || strtotime($due) === false) flashRedirect('error', 'Select a valid due date.', 'financial_management.php');
        dbInsert($conn, "INSERT INTO fees (student_id, amount, fee_type, academic_year, due_date, status) VALUES (?,?,?,?,?,'Pending')", 'idsss', [$studentId, $amount, $feeType, $year, $due]);
        notifyUser($conn, (int)(dbOne($conn, "SELECT user_id FROM students WHERE id=?", 'i', [$studentId])['user_id'] ?? 0), 'New fee added', $feeType . ' of ' . inr($amount) . ' is due by ' . fmtDate($due) . '.', 'warning');
        logActivity($conn, 'Added Student Fee', 'Fees', $st['name'] . ' — ' . $feeType . ' ' . inr($amount));
        flashRedirect('success', 'Fee of ' . inr($amount) . ' added for ' . $st['name'] . '.', 'financial_management.php');
    }

    if ($action === 'bulk_generate') {
        $deptId = (int)post('department_id'); $semester = (int)post('semester'); $year = post('academic_year') ?: ACADEMIC_YEAR; $due = post('due_date');
        if (!dbOne($conn, "SELECT id FROM departments WHERE id=?", 'i', [$deptId])) flashRedirect('error', 'Select a valid department.', 'financial_management.php?tab=structures');
        if ($semester < 1 || $semester > 8) flashRedirect('error', 'Select a valid semester.', 'financial_management.php?tab=structures');
        $structs = dbAll($conn, "SELECT * FROM fee_structures WHERE department_id=? AND semester=? AND academic_year=?", 'iis', [$deptId, $semester, $year]);
        if (!$structs) flashRedirect('error', 'No fee structure defined for that department, semester and academic year.', 'financial_management.php?tab=structures');
        if (!$due || strtotime($due) === false) $due = date('Y-m-d', strtotime('+30 days'));
        $students = dbAll($conn, "SELECT s.id, s.user_id FROM students s JOIN users u ON u.id=s.user_id WHERE s.department_id=? AND s.semester=? AND u.is_active=1", 'ii', [$deptId, $semester]);
        $added = 0; $skipped = 0;
        foreach ($students as $st) {
            foreach ($structs as $fs) {
                $exists = dbOne($conn, "SELECT id FROM fees WHERE student_id=? AND fee_type=? AND academic_year=?", 'iss', [(int)$st['id'], $fs['fee_type'], $year]);
                if ($exists) { $skipped++; continue; }
                dbInsert($conn, "INSERT INTO fees (student_id, amount, fee_type, academic_year, due_date, status) VALUES (?,?,?,?,?,'Pending')", 'idsss', [(int)$st['id'], (float)$fs['amount'], $fs['fee_type'], $year, $due]);
                $added++;
            }
        }
        logActivity($conn, 'Bulk Generated Fees', 'Fees', $added . ' fee record(s) for ' . count($students) . ' student(s), ' . $year);
        flashRedirect('success', 'Generated ' . $added . ' fee record(s) for ' . count($students) . ' student(s).' . ($skipped ? ' ' . $skipped . ' already existed.' : ''), 'financial_management.php');
    }

    if ($action === 'record_payment') {
        $id = (int)post('id'); $txn = post('transaction_id');
        $fee = dbOne($conn, "SELECT f.*, s.user_id, u.name student_name FROM fees f JOIN students s ON s.id=f.student_id JOIN users u ON u.id=s.user_id WHERE f.id=?", 'i', [$id]);
        if (!$fee) flashRedirect('error', 'Fee record not found.', 'financial_management.php');
        if ($fee['status'] === 'Paid') flashRedirect('error', 'This fee is already paid.', 'financial_management.php');
        if ($txn === '') $txn = 'CASH' . date('YmdHis') . random_int(10, 99);
        if (!preg_match('/^[A-Za-z0-9_-]{4,30}$/', $txn)) flashRedirect('error', 'Transaction ID must be 4–30 letters, digits, dashes or underscores.', 'financial_management.php');
        $receipt = 'RCPT-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3)));
        dbRun($conn, "UPDATE fees SET status='Paid', paid_date=CURDATE(), transaction_id=?, receipt_no=? WHERE id=?", 'ssi', [$txn, $receipt, $id]);
        notifyUser($conn, (int)$fee['user_id'], 'Fee payment recorded', 'Payment of ' . inr($fee['amount']) . ' towards ' . $fee['fee_type'] . ' received. Receipt: ' . $receipt . '.', 'success');
        logActivity($conn, 'Recorded Fee Payment', 'Fees', $fee['student_name'] . ' — ' . $fee['fee_type'] . ' ' . inr($fee['amount']) . ' (' . $receipt . ')');
        flashRedirect('success', 'Payment recorded. Receipt No: ' . $receipt, 'financial_management.php');
    }

    if ($action === 'delete_fee') {
        $id = (int)post('id');
        $fee = dbOne($conn, "SELECT * FROM fees WHERE id=?", 'i', [$id]);
        if ($fee) {
            dbRun($conn, "DELETE FROM fees WHERE id=?", 'i', [$id]);
            logActivity($conn, 'Deleted Fee Record', 'Fees', $fee['fee_type'] . ' — ' . inr($fee['amount']));
            flashRedirect('success', 'Fee record deleted.', 'financial_management.php');
        }
        flashRedirect('error', 'Fee record not found.', 'financial_management.php');
    }

    if ($action === 'save_structure') {
        $id = (int)post('id'); $deptId = (int)post('department_id'); $semester = (int)post('semester');
        $feeType = post('fee_type'); $amount = (float)post('amount'); $year = post('academic_year') ?: ACADEMIC_YEAR;
        if (!dbOne($conn, "SELECT id FROM departments WHERE id=?", 'i', [$deptId])) flashRedirect('error', 'Select a valid department.', 'financial_management.php?tab=structures');
        if ($semester < 1 || $semester > 8) flashRedirect('error', 'Select a valid semester.', 'financial_management.php?tab=structures');
        if ($feeType === '') flashRedirect('error', 'Fee type is required.', 'financial_management.php?tab=structures');
        if ($amount <= 0) flashRedirect('error', 'Amount must be greater than zero.', 'financial_management.php?tab=structures');
        if ($id > 0) {
            if (dbOne($conn, "SELECT id FROM fee_structures WHERE department_id=? AND semester=? AND fee_type=? AND academic_year=? AND id<>?", 'iissi', [$deptId, $semester, $feeType, $year, $id])) flashRedirect('error', 'A structure with this fee type already exists for that department, semester and year.', 'financial_management.php?tab=structures');
            dbRun($conn, "UPDATE fee_structures SET department_id=?, semester=?, fee_type=?, amount=?, academic_year=? WHERE id=?", 'iisdsi', [$deptId, $semester, $feeType, $amount, $year, $id]);
            logActivity($conn, 'Updated Fee Structure', 'Fees', $feeType . ' — ' . inr($amount) . ' (Sem ' . $semester . ', ' . $year . ')');
            flashRedirect('success', 'Fee structure updated.', 'financial_management.php?tab=structures');
        }
        if (dbOne($conn, "SELECT id FROM fee_structures WHERE department_id=? AND semester=? AND fee_type=? AND academic_year=?", 'iiss', [$deptId, $semester, $feeType, $year])) flashRedirect('error', 'This fee type is already defined for that department, semester and year.', 'financial_management.php?tab=structures');
        dbInsert($conn, "INSERT INTO fee_structures (department_id, semester, fee_type, amount, academic_year) VALUES (?,?,?,?,?)", 'iisds', [$deptId, $semester, $feeType, $amount, $year]);
        logActivity($conn, 'Added Fee Structure', 'Fees', $feeType . ' — ' . inr($amount) . ' (Sem ' . $semester . ', ' . $year . ')');
        flashRedirect('success', 'Fee structure added.', 'financial_management.php?tab=structures');
    }

    if ($action === 'delete_structure') {
        $id = (int)post('id');
        $fs = dbOne($conn, "SELECT * FROM fee_structures WHERE id=?", 'i', [$id]);
        if ($fs) {
            dbRun($conn, "DELETE FROM fee_structures WHERE id=?", 'i', [$id]);
            logActivity($conn, 'Deleted Fee Structure', 'Fees', $fs['fee_type'] . ' — ' . inr($fs['amount']));
            flashRedirect('success', 'Fee structure deleted.', 'financial_management.php?tab=structures');
        }
        flashRedirect('error', 'Fee structure not found.', 'financial_management.php?tab=structures');
    }
}

$tab = get('tab') === 'structures' ? 'structures' : 'fees';
$fStatus = get('status'); $fDept = (int)get('dept'); $fType = get('type'); $q = get('q');
$where = "WHERE 1=1"; $types = ''; $params = [];
if (in_array($fStatus, ['Pending', 'Paid', 'Overdue'], true)) { $where .= " AND f.status=?"; $types .= 's'; $params[] = $fStatus; }
if ($fDept > 0) { $where .= " AND s.department_id=?"; $types .= 'i'; $params[] = $fDept; }
if ($fType !== '') { $where .= " AND f.fee_type=?"; $types .= 's'; $params[] = $fType; }
if ($q !== '') { $like = '%' . $q . '%'; $where .= " AND (u.name LIKE ? OR u.email LIKE ? OR s.enrollment_no LIKE ? OR f.receipt_no LIKE ?)"; $types .= 'ssss'; array_push($params, $like, $like, $like, $like); }

$fees = dbAll($conn, "SELECT f.*, s.enrollment_no, s.semester, u.name student_name, u.email, d.name dept_name, d.code dept_code
    FROM fees f JOIN students s ON s.id=f.student_id JOIN users u ON u.id=s.user_id JOIN departments d ON d.id=s.department_id
    $where ORDER BY FIELD(f.status,'Overdue','Pending','Paid'), f.due_date ASC, u.name LIMIT 400", $types, $params);
$structures = dbAll($conn, "SELECT fs.*, d.name dept_name, d.code dept_code, (SELECT COUNT(*) FROM fees f JOIN students s ON s.id=f.student_id WHERE s.department_id=fs.department_id AND s.semester=fs.semester AND f.fee_type=fs.fee_type AND f.academic_year=fs.academic_year) billed
    FROM fee_structures fs JOIN departments d ON d.id=fs.department_id ORDER BY d.name, fs.semester, fs.fee_type");

$sumAll = dbOne($conn, "SELECT COALESCE(SUM(amount),0) total, COALESCE(SUM(status='Paid'),0) paid_n, COALESCE(SUM(CASE WHEN status='Paid' THEN amount ELSE 0 END),0) paid, COALESCE(SUM(CASE WHEN status<>'Paid' THEN amount ELSE 0 END),0) due, COALESCE(SUM(CASE WHEN status='Overdue' THEN amount ELSE 0 END),0) overdue FROM fees");
$totalFees = (float)($sumAll['total'] ?? 0); $paidAmt = (float)($sumAll['paid'] ?? 0); $dueAmt = (float)($sumAll['due'] ?? 0); $overdueAmt = (float)($sumAll['overdue'] ?? 0);
$paidCount = (int)($sumAll['paid_n'] ?? 0); $collectPct = $totalFees > 0 ? 100 * $paidAmt / $totalFees : 0;
$feeTypesInUse = dbAll($conn, "SELECT DISTINCT fee_type FROM fees ORDER BY fee_type");
$monthly = dbAll($conn, "SELECT DATE_FORMAT(paid_date,'%Y-%m') m, DATE_FORMAT(paid_date,'%b %Y') lbl, SUM(amount) s FROM fees WHERE status='Paid' AND paid_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH) GROUP BY m, lbl ORDER BY m");
$byType = dbAll($conn, "SELECT fee_type, SUM(amount) total, SUM(CASE WHEN status='Paid' THEN amount ELSE 0 END) paid, COUNT(*) c FROM fees GROUP BY fee_type ORDER BY total DESC LIMIT 8");

if (get('export') === 'csv') {
    $out = [];
    foreach ($fees as $f) $out[] = [$f['student_name'], $f['enrollment_no'], $f['dept_name'], 'Sem ' . $f['semester'], $f['fee_type'], $f['academic_year'], $f['amount'], $f['due_date'], $f['status'], $f['paid_date'] ?? '', $f['receipt_no'] ?? '', $f['transaction_id'] ?? ''];
    downloadCsv('fees_' . date('Ymd') . '.csv', ['Student', 'Enrollment No', 'Department', 'Semester', 'Fee Type', 'Academic Year', 'Amount', 'Due Date', 'Status', 'Paid Date', 'Receipt No', 'Transaction ID'], $out);
}

$students = dbAll($conn, "SELECT s.id, s.enrollment_no, s.semester, u.name, d.code AS dept_code FROM students s JOIN users u ON u.id=s.user_id JOIN departments d ON d.id=s.department_id ORDER BY u.name");
foreach ($students as &$st) { $st['_label'] = $st['name'] . ' (' . $st['enrollment_no'] . ', ' . $st['dept_code'] . ' Sem ' . $st['semester'] . ')'; } unset($st);
$editStruct = isset($_GET['edit']) && $tab === 'structures' ? dbOne($conn, "SELECT * FROM fee_structures WHERE id=?", 'i', [(int)$_GET['edit']]) : null;
$fs = $editStruct ?: ['id' => 0, 'department_id' => '', 'semester' => 1, 'fee_type' => 'Tuition Fee', 'amount' => '', 'academic_year' => ACADEMIC_YEAR];

panelOpen('Fees Management', 'sidebar_admin.php', 'Fee structures, student billing, payment collection and revenue analytics',
    '<a href="?export=csv&status=' . urlencode($fStatus) . '&dept=' . $fDept . '&type=' . urlencode($fType) . '&q=' . urlencode($q) . '" class="btn btn-sm btn-outline-success"><i class="bi bi-filetype-csv me-1"></i>Export CSV</a>');
?>
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><?= statCard('blue', 'bi-receipt', inr($totalFees), 'Total Billed', 'All fee records') ?></div>
  <div class="col-6 col-md-3"><?= statCard('green', 'bi-check-circle', inr($paidAmt), 'Collected', number_format($collectPct, 1) . '% of billed') ?></div>
  <div class="col-6 col-md-3"><?= statCard('orange', 'bi-hourglass-split', inr($dueAmt), 'Outstanding', $paidCount . ' receipt(s) issued') ?></div>
  <div class="col-6 col-md-3"><?= statCard($overdueAmt > 0 ? 'red' : 'teal', 'bi-exclamation-triangle', inr($overdueAmt), 'Overdue Amount', 'Past due date') ?></div>
</div>

<ul class="nav nav-tabs mb-3">
  <li class="nav-item"><a class="nav-link <?= $tab === 'fees' ? 'active' : '' ?>" href="financial_management.php"><i class="bi bi-cash-stack me-1"></i>Student Fees <span class="badge bg-secondary ms-1"><?= count($fees) ?></span></a></li>
  <li class="nav-item"><a class="nav-link <?= $tab === 'structures' ? 'active' : '' ?>" href="?tab=structures"><i class="bi bi-diagram-3 me-1"></i>Fee Structures <span class="badge bg-secondary ms-1"><?= count($structures) ?></span></a></li>
</ul>

<?php if ($tab === 'fees'): ?>
<div class="row g-3 mb-3">
  <div class="col-lg-4">
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-plus-circle text-warning me-2"></i>Add Fee for a Student</div>
      <div class="card-body"><form method="POST">
        <?php csrfField(); ?><input type="hidden" name="action" value="add_fee">
        <div class="mb-2"><label class="form-label">Student <span class="text-danger">*</span></label><select name="student_id" class="form-select" required><?= options($students, 'id', '_label', '', 'Select student') ?></select></div>
        <div class="row g-2 mb-2">
          <div class="col-7"><label class="form-label">Fee Type <span class="text-danger">*</span></label><select name="fee_type" class="form-select"><?php foreach ($feeTypes as $t): ?><option><?= e($t) ?></option><?php endforeach; ?></select></div>
          <div class="col-5"><label class="form-label">Amount (₹) <span class="text-danger">*</span></label><input type="number" name="amount" class="form-control" required min="1" step="0.01"></div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6"><label class="form-label">Due Date <span class="text-danger">*</span></label><input type="date" name="due_date" class="form-control" required value="<?= date('Y-m-d', strtotime('+30 days')) ?>"></div>
          <div class="col-6"><label class="form-label">Academic Year</label><input type="text" name="academic_year" class="form-control" value="<?= e(ACADEMIC_YEAR) ?>"></div>
        </div>
        <button class="btn btn-warning w-100 fw-semibold"><i class="bi bi-save me-1"></i>Add Fee</button>
      </form></div>
    </div>
    <div class="card">
      <div class="card-header"><i class="bi bi-diagram-3 text-warning me-2"></i>Bulk Generate from Fee Structure</div>
      <div class="card-body">
        <form method="POST" onsubmit="return confirm('Generate fee records for all active students of the selected department and semester?')">
          <?php csrfField(); ?><input type="hidden" name="action" value="bulk_generate">
          <div class="row g-2 mb-2">
            <div class="col-7"><label class="form-label">Department</label><select name="department_id" class="form-select" required><?= options($departments, 'id', 'name', '', 'Select department') ?></select></div>
            <div class="col-5"><label class="form-label">Semester</label><select name="semester" class="form-select"><?php for ($i = 1; $i <= 8; $i++): ?><option value="<?= $i ?>">Sem <?= $i ?></option><?php endfor; ?></select></div>
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6"><label class="form-label">Academic Year</label><input type="text" name="academic_year" class="form-control" value="<?= e(ACADEMIC_YEAR) ?>"></div>
            <div class="col-6"><label class="form-label">Due Date</label><input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+30 days')) ?>"></div>
          </div>
          <button class="btn btn-outline-warning w-100 fw-semibold"><i class="bi bi-lightning-charge me-1"></i>Generate Fees</button>
          <div class="tiny text-muted mt-2">Creates one fee record per fee type in the structure for every active student matching the department &amp; semester. Existing bills are skipped.</div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <div class="card mb-3"><div class="card-body py-3">
      <form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
        <input type="text" name="q" class="form-control form-control-sm" style="max-width:170px;" placeholder="Student, enrollment, receipt" value="<?= e($q) ?>">
        <select name="status" class="form-select form-select-sm" style="max-width:120px;"><option value="">All Status</option><?php foreach (['Pending', 'Paid', 'Overdue'] as $s): ?><option <?= $fStatus === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
        <select name="dept" class="form-select form-select-sm" style="max-width:160px;"><option value="">All Depts</option><?= options($departments, 'id', 'name', $fDept) ?></select>
        <select name="type" class="form-select form-select-sm" style="max-width:140px;"><option value="">All Types</option><?php foreach ($feeTypesInUse as $t): ?><option <?= $fType === $t['fee_type'] ? 'selected' : '' ?>><?= e($t['fee_type']) ?></option><?php endforeach; ?></select>
        <button class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>Filter</button>
        <?php if ($q !== '' || $fStatus !== '' || $fDept || $fType !== ''): ?><a href="financial_management.php" class="btn btn-sm btn-outline-secondary">Reset</a><?php endif; ?>
        <span class="badge bg-secondary ms-auto"><?= count($fees) ?> record(s)</span>
      </form>
    </div></div>

    <div class="card"><div class="card-body p-0"><div class="table-responsive" style="max-height:640px;overflow-y:auto;">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Student</th><th>Fee</th><th>Amount</th><th>Due</th><th>Status</th><th>Receipt / Txn</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($fees as $f): ?>
          <tr>
            <td class="tiny"><div class="fw-semibold"><?= e($f['student_name']) ?></div><div class="text-muted"><code><?= e($f['enrollment_no']) ?></code> &middot; <?= e($f['dept_code']) ?> Sem <?= (int)$f['semester'] ?></div></td>
            <td class="tiny"><?= e($f['fee_type']) ?><div class="text-muted"><?= e($f['academic_year']) ?></div></td>
            <td class="fw-semibold tiny"><?= inr($f['amount']) ?></td>
            <td class="tiny"><?= fmtDate($f['due_date']) ?></td>
            <td><?= statusBadge($f['status']) ?></td>
            <td class="tiny"><?= $f['receipt_no'] ? '<code>' . e($f['receipt_no']) . '</code>' : '<span class="text-muted">—</span>' ?><?= $f['paid_date'] ? '<div class="text-muted">Paid ' . fmtDate($f['paid_date']) . '</div>' : '' ?><?= $f['transaction_id'] ? '<div class="text-muted">Txn: ' . e($f['transaction_id']) . '</div>' : '' ?></td>
            <td class="text-nowrap">
              <?php if ($f['status'] !== 'Paid'): ?>
                <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#pay<?= (int)$f['id'] ?>"><i class="bi bi-cash me-1"></i>Record Payment</button>
              <?php else: ?><span class="tiny text-success"><i class="bi bi-check2-circle"></i> Settled</span><?php endif; ?>
              <form method="POST" class="d-inline" onsubmit="return confirm('Delete this fee record?')"><?php csrfField(); ?><input type="hidden" name="action" value="delete_fee"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$fees): ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-receipt"></i>No fee records match your filters.</div></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div></div></div>
  </div>
</div>

<?php foreach ($fees as $f): if ($f['status'] === 'Paid') continue; ?>
  <div class="modal fade" id="pay<?= (int)$f['id'] ?>" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <form method="POST">
      <?php csrfField(); ?><input type="hidden" name="action" value="record_payment"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
      <div class="modal-header"><h5 class="modal-title">Record Payment</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <p class="mb-1 fw-semibold"><?= e($f['student_name']) ?> <span class="text-muted fw-normal">(<?= e($f['enrollment_no']) ?>)</span></p>
        <p class="tiny text-muted mb-3"><?= e($f['fee_type']) ?> &middot; <?= e($f['academic_year']) ?> &middot; Due <?= fmtDate($f['due_date']) ?></p>
        <div class="d-flex justify-content-between border-bottom pb-2 mb-3"><span class="text-muted">Amount Receivable</span><strong class="fs-5 text-success"><?= inr($f['amount']) ?></strong></div>
        <label class="form-label">Transaction / Reference ID</label>
        <input type="text" name="transaction_id" class="form-control" maxlength="30" pattern="[A-Za-z0-9_-]{4,30}" placeholder="Leave empty for cash payment">
        <div class="tiny text-muted mt-1">Cash payments get an automatic reference. UPI/Card/Cheque: enter the bank reference.</div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-warning fw-semibold"><i class="bi bi-check2-circle me-1"></i>Confirm Payment</button></div>
    </form>
  </div></div></div>
<?php endforeach; ?>

<?php else: ?>
<div class="row g-3 mb-4">
  <div class="col-lg-8"><div class="card h-100"><div class="card-header"><i class="bi bi-graph-up text-warning me-2"></i>Fee Collection — Last 6 Months</div><div class="card-body"><div class="chart-box" style="height:230px;"><canvas id="feeChart"></canvas></div></div></div></div>
  <div class="col-lg-4"><div class="card h-100"><div class="card-header"><i class="bi bi-pie-chart text-warning me-2"></i>Billed by Fee Type</div><div class="card-body"><div class="chart-box" style="height:230px;"><canvas id="typeChart"></canvas></div></div></div></div>
</div>
<div class="row g-3">
  <div class="col-xl-4">
    <div class="card"><div class="card-header d-flex align-items-center"><i class="bi bi-diagram-3 text-warning me-2"></i><?= $editStruct ? 'Edit Fee Structure' : 'Add Fee Structure' ?><?php if ($editStruct): ?><a href="?tab=structures" class="btn btn-sm btn-outline-secondary ms-auto">Cancel</a><?php endif; ?></div>
      <div class="card-body"><form method="POST">
        <?php csrfField(); ?><input type="hidden" name="action" value="save_structure"><input type="hidden" name="id" value="<?= (int)$fs['id'] ?>">
        <div class="mb-2"><label class="form-label">Department <span class="text-danger">*</span></label><select name="department_id" class="form-select" required><?= options($departments, 'id', 'name', $fs['department_id'], 'Select department') ?></select></div>
        <div class="row g-2 mb-2">
          <div class="col-6"><label class="form-label">Semester</label><select name="semester" class="form-select"><?php for ($i = 1; $i <= 8; $i++): ?><option value="<?= $i ?>" <?= (int)$fs['semester'] === $i ? 'selected' : '' ?>>Semester <?= $i ?></option><?php endfor; ?></select></div>
          <div class="col-6"><label class="form-label">Academic Year</label><input type="text" name="academic_year" class="form-control" value="<?= e($fs['academic_year']) ?>"></div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-7"><label class="form-label">Fee Type <span class="text-danger">*</span></label><select name="fee_type" class="form-select"><?php foreach ($feeTypes as $t): ?><option <?= $fs['fee_type'] === $t ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?><?php if ($fs['fee_type'] && !in_array($fs['fee_type'], $feeTypes, true)): ?><option selected><?= e($fs['fee_type']) ?></option><?php endif; ?></select></div>
          <div class="col-5"><label class="form-label">Amount (₹) <span class="text-danger">*</span></label><input type="number" name="amount" class="form-control" required min="1" step="0.01" value="<?= e($fs['amount']) ?>"></div>
        </div>
        <button class="btn btn-warning w-100 fw-semibold"><i class="bi bi-save me-1"></i><?= $editStruct ? 'Update Structure' : 'Add Structure' ?></button>
      </form></div>
    </div>
  </div>
  <div class="col-xl-8">
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Department</th><th>Semester</th><th>Fee Type</th><th>Amount</th><th>Academic Year</th><th>Billed</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($structures as $s): ?>
          <tr>
            <td class="tiny fw-semibold"><?= e($s['dept_name']) ?> <span class="badge bg-primary"><?= e($s['dept_code']) ?></span></td>
            <td class="tiny">Semester <?= (int)$s['semester'] ?></td>
            <td class="tiny"><?= e($s['fee_type']) ?></td>
            <td class="fw-semibold tiny"><?= inr($s['amount']) ?></td>
            <td class="tiny"><?= e($s['academic_year']) ?></td>
            <td class="tiny"><?= (int)$s['billed'] ?> record(s)</td>
            <td class="text-nowrap">
              <a href="?tab=structures&edit=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
              <form method="POST" class="d-inline" onsubmit="return confirm('Delete this fee structure entry?')"><?php csrfField(); ?><input type="hidden" name="action" value="delete_structure"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$structures): ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-diagram-3"></i>No fee structures defined yet. Add one to enable bulk fee generation.</div></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div></div></div>
  </div>
</div>
<?php endif; ?>
<?php
$js = '<script>(function(){'
    . 'var d=document.documentElement.getAttribute("data-theme")==="dark";var t=d?"#96A2B8":"#64748B",g=d?"rgba(255,255,255,.08)":"rgba(15,35,70,.07)";'
    . 'var fc=document.getElementById("feeChart");if(fc){new Chart(fc,{type:"bar",data:{labels:' . json_encode(array_column($monthly, 'lbl')) . ',datasets:[{label:"Fees Collected",data:' . json_encode(array_map(fn($x) => (float)$x['s'], $monthly)) . ',backgroundColor:"rgba(30,142,78,.8)",borderRadius:6,maxBarThickness:36}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{color:t,callback:function(v){return "₹"+v;}},grid:{color:g}},x:{ticks:{color:t},grid:{display:false}}}}});}'
    . 'var tc=document.getElementById("typeChart");if(tc){new Chart(tc,{type:"doughnut",data:{labels:' . json_encode(array_column($byType, 'fee_type')) . ',datasets:[{data:' . json_encode(array_map(fn($x) => (float)$x['total'], $byType)) . ',backgroundColor:["#1A3C6E","#1E8E4E","#E8903A","#7C5CE0","#1CA6B4","#DC3545","#6C757D","#0D6EFD"],borderWidth:2,borderColor:d?"#172233":"#fff"}]},options:{responsive:true,maintainAspectRatio:false,cutout:"60%",plugins:{legend:{position:"bottom",labels:{color:t,boxWidth:10,font:{size:10}}}}}});}'
    . '})();</script>';
panelClose($js);
?>
