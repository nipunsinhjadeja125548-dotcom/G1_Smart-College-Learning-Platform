<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('faculty', 'attendance');
$u = currentUser();
$facId = currentFacultyId($conn, $u);

$myCourses = dbAll($conn, "SELECT c.id, c.name, c.code, c.semester FROM class_assignments ca JOIN courses c ON c.id=ca.course_id WHERE ca.faculty_id=? ORDER BY c.semester, c.name", 'i', [$facId]);
if (!$myCourses) $myCourses = dbAll($conn, "SELECT c.id, c.name, c.code, c.semester FROM courses c JOIN enrollments e ON e.course_id=c.id WHERE 1=0");
$myIds = array_map(fn($c) => (int)$c['id'], $myCourses);
$courseId = (int)(post('course_id') ?: get('course'));
if (!in_array($courseId, $myIds, true)) $courseId = $myIds[0] ?? 0;
$attDate = dateOr(post('att_date') ?: get('date'), 'today');
$course = $courseId ? dbOne($conn, "SELECT c.*, d.name dept_name FROM courses c JOIN departments d ON d.id=c.department_id WHERE c.id=?", 'i', [$courseId]) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'save') {
    verifyCsrf();
    if (!$course || !in_array($courseId, $myIds, true)) flashRedirect('error', 'You can only mark attendance for your assigned courses.', 'attendance.php');
    if ($attDate > date('Y-m-d')) flashRedirect('error', 'Attendance cannot be marked for a future date.', 'attendance.php?course=' . $courseId . '&date=' . $attDate);
    $statuses = $_POST['status'] ?? [];
    $remarks = $_POST['remarks'] ?? [];
    if (!is_array($statuses) || !$statuses) flashRedirect('error', 'No students to save.', 'attendance.php?course=' . $courseId . '&date=' . $attDate);
    $saved = 0;
    foreach ($statuses as $sid => $st) {
        $sid = (int)$sid;
        if (!in_array($st, ['Present', 'Absent', 'Late'], true)) continue;
        $enrolled = dbOne($conn, "SELECT id FROM enrollments WHERE student_id=? AND course_id=?", 'ii', [$sid, $courseId]);
        if (!$enrolled) continue;
        $rem = trim((string)($remarks[$sid] ?? ''));
        dbRun($conn, "INSERT INTO attendance (student_id, course_id, faculty_id, date, status, remarks) VALUES (?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE status=VALUES(status), remarks=VALUES(remarks), faculty_id=VALUES(faculty_id)", 'iiisss', [$sid, $courseId, $facId, $attDate, $st, $rem]);
        $saved++;
    }
    logActivity($conn, 'Marked Attendance', 'Attendance', $course['code'] . ' — ' . $attDate . ' (' . $saved . ' students)');
    flashRedirect('success', 'Attendance saved for ' . $saved . ' student(s) on ' . fmtDate($attDate) . '.', 'attendance.php?course=' . $courseId . '&date=' . $attDate);
}

$students = [];
if ($course) {
    $students = dbAll($conn, "SELECT s.id, s.enrollment_no, u.name, u.email, a.status, a.remarks,
        (SELECT COUNT(*) FROM attendance x WHERE x.student_id=s.id AND x.course_id=?) total_classes,
        (SELECT COUNT(*) FROM attendance x WHERE x.student_id=s.id AND x.course_id=? AND x.status IN ('Present','Late')) attended
        FROM enrollments e JOIN students s ON s.id=e.student_id JOIN users u ON u.id=s.user_id
        LEFT JOIN attendance a ON a.student_id=s.id AND a.course_id=? AND a.date=?
        WHERE e.course_id=? ORDER BY u.name", 'iiiii', [$courseId, $courseId, $courseId, $attDate, $courseId]);
}
$recentDates = $courseId ? dbAll($conn, "SELECT date, COUNT(*) total, SUM(status='Present') present, SUM(status='Absent') absent, SUM(status='Late') late FROM attendance WHERE course_id=? GROUP BY date ORDER BY date DESC LIMIT 8", 'i', [$courseId]) : [];
$markedToday = count(array_filter($students, fn($s) => $s['status'] !== null));

panelOpen('Attendance', 'sidebar_faculty.php', 'Mark daily attendance and review class attendance records');
?>
<div class="card mb-3"><div class="card-body py-3">
  <form method="GET" class="d-flex flex-wrap gap-2 align-items-end">
    <div><label class="form-label">Course / Subject</label><select name="course" class="form-select form-select-sm" style="min-width:250px;" onchange="this.form.submit()"><?php foreach ($myCourses as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $courseId === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['code']) ?> — <?= e($c['name']) ?> (Sem <?= (int)$c['semester'] ?>)</option><?php endforeach; ?></select></div>
    <div><label class="form-label">Attendance Date</label><input type="date" name="date" class="form-control form-control-sm" value="<?= e($attDate) ?>" max="<?= date('Y-m-d') ?>" onchange="this.form.submit()"></div>
    <button class="btn btn-sm btn-primary"><i class="bi bi-arrow-repeat me-1"></i>Load</button>
    <?php if ($course): ?><span class="ms-auto badge <?= $markedToday > 0 ? 'bg-success' : 'bg-secondary' ?>"><?= $markedToday > 0 ? 'Attendance marked for ' . $markedToday . ' student(s)' : 'Not marked yet for this date' ?></span><?php endif; ?>
  </form>
</div></div>

<?php if (!$course): ?><div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-journal-text"></i>No assigned courses found.</div></div></div><?php panelClose(); exit; endif; ?>

<form method="POST" id="attForm">
  <?php csrfField(); ?><input type="hidden" name="action" value="save"><input type="hidden" name="course_id" value="<?= $courseId ?>"><input type="hidden" name="att_date" value="<?= e($attDate) ?>">
  <div class="card mb-3">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
      <div><i class="bi bi-person-check text-warning me-2"></i><?= e($course['code']) ?> — <?= e($course['name']) ?> <span class="text-muted fw-normal tiny ms-1"><?= fmtDate($attDate) ?> (<?= date('l', strtotime($attDate)) ?>)</span></div>
      <div class="ms-auto d-flex gap-1">
        <button type="button" class="btn btn-sm btn-outline-success" onclick="setAll('Present')">All Present</button>
        <button type="button" class="btn btn-sm btn-outline-danger" onclick="setAll('Absent')">All Absent</button>
      </div>
    </div>
    <div class="card-body p-0"><div class="table-responsive">
      <table class="table table-hover align-middle" id="attTable">
        <thead><tr><th>#</th><th>Student</th><th>Enrollment No.</th><th>Overall</th><th>Present</th><th>Absent</th><th>Late</th><th>Remarks</th></tr></thead>
        <tbody>
        <?php foreach ($students as $i => $s):
          $pct = (int)$s['total_classes'] > 0 ? 100 * (int)$s['attended'] / (int)$s['total_classes'] : 0;
          $st = $s['status'] ?: 'Present';
        ?>
          <tr data-sid="<?= (int)$s['id'] ?>">
            <td class="tiny"><?= $i + 1 ?></td>
            <td><div class="fw-semibold tiny"><?= e($s['name']) ?></div><div class="text-muted" style="font-size:.72rem;"><?= e($s['email']) ?></div></td>
            <td class="tiny"><code><?= e($s['enrollment_no']) ?></code></td>
            <td><span class="badge bg-<?= $pct >= 75 ? 'success' : ($pct >= 60 ? 'warning text-dark' : 'danger') ?>"><?= number_format($pct, 1) ?>%</span> <span class="tiny text-muted"><?= (int)$s['attended'] ?>/<?= (int)$s['total_classes'] ?></span></td>
            <td><input type="radio" class="form-check-input att-radio st-Present" name="status[<?= (int)$s['id'] ?>]" value="Present" <?= $st === 'Present' ? 'checked' : '' ?>></td>
            <td><input type="radio" class="form-check-input att-radio st-Absent" name="status[<?= (int)$s['id'] ?>]" value="Absent" <?= $st === 'Absent' ? 'checked' : '' ?>></td>
            <td><input type="radio" class="form-check-input att-radio st-Late" name="status[<?= (int)$s['id'] ?>]" value="Late" <?= $st === 'Late' ? 'checked' : '' ?>></td>
            <td><input type="text" name="remarks[<?= (int)$s['id'] ?>]" class="form-control form-control-sm" maxlength="255" value="<?= e($s['remarks'] ?? '') ?>" placeholder="Optional"></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$students): ?><tr><td colspan="8"><div class="empty-state"><i class="bi bi-people"></i>No students are enrolled in this course.</div></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div></div>
    <?php if ($students): ?><div class="card-footer d-flex justify-content-between align-items-center"><span class="tiny text-muted">Already saved? Saving again updates the same date.</span><button class="btn btn-warning fw-semibold px-4"><i class="bi bi-save me-1"></i>Save Attendance</button></div><?php endif; ?>
  </div>
</form>

<div class="card">
  <div class="card-header"><i class="bi bi-clock-history text-warning me-2"></i>Recent Attendance Sessions — <?= e($course['code']) ?></div>
  <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Date</th><th>Total</th><th>Present</th><th>Absent</th><th>Late</th><th>Attendance</th></tr></thead>
    <tbody>
    <?php foreach ($recentDates as $d): $pct = (int)$d['total'] > 0 ? 100 * (int)$d['present'] / (int)$d['total'] : 0; ?>
      <tr><td class="tiny"><?= fmtDate($d['date']) ?> <span class="text-muted">(<?= date('D', strtotime($d['date'])) ?>)</span></td><td><?= (int)$d['total'] ?></td><td class="text-success fw-semibold"><?= (int)$d['present'] ?></td><td class="text-danger"><?= (int)$d['absent'] ?></td><td class="text-warning"><?= (int)$d['late'] ?></td><td style="min-width:120px;"><?= attBadge($pct) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$recentDates): ?><tr><td colspan="6" class="text-center text-muted py-4">No attendance has been recorded for this course yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div></div>
</div>
<?php
$js = '<script>function setAll(v){document.querySelectorAll("#attTable tbody tr").forEach(function(tr){var r=tr.querySelector(".st-"+v);if(r)r.checked=true;});}'
    . 'document.querySelectorAll(".att-radio").forEach(function(r){r.addEventListener("change",function(){var tr=r.closest("tr");tr.querySelectorAll(".att-radio").forEach(function(x){x.closest("td").style.background="";});if(r.value==="Absent")r.closest("td").style.background="rgba(220,53,69,.12)";if(r.value==="Late")r.closest("td").style.background="rgba(217,138,18,.14)";});});</script>';
panelClose($js);
?>
