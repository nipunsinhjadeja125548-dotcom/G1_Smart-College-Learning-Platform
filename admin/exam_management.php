<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'exam_management');
$u = currentUser();

$courses = dbAll($conn, "SELECT c.id, c.name, c.code, c.semester, d.name dept_name FROM courses c JOIN departments d ON d.id=c.department_id ORDER BY c.semester, c.code");
foreach ($courses as &$c) { $c['_label'] = $c['code'] . ' — ' . $c['name'] . ' (Sem ' . $c['semester'] . ', ' . $c['dept_name'] . ')'; } unset($c);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'save') {
        $id = (int)post('id'); $courseId = (int)post('course_id'); $title = post('title');
        $type = post('exam_type', 'Internal'); $date = post('exam_date'); $start = post('start_time') ?: null;
        $duration = max(10, min(300, (int)post('duration_min'))); $maxMarks = max(1, min(500, (float)post('max_marks')));
        $room = post('room');
        if (!dbOne($conn, "SELECT id FROM courses WHERE id=?", 'i', [$courseId])) flashRedirect('error', 'Select a valid course.', 'exam_management.php');
        if (mb_strlen($title) < 3) flashRedirect('error', 'Exam title must be at least 3 characters.', 'exam_management.php');
        if (!in_array($type, ['Internal', 'Mid-Term', 'End-Term', 'Practical'], true)) $type = 'Internal';
        if (!$date || strtotime($date) === false) flashRedirect('error', 'Select a valid exam date.', 'exam_management.php');
        if ($id > 0) {
            $cur = dbOne($conn, "SELECT * FROM exams WHERE id=?", 'i', [$id]);
            if (!$cur) flashRedirect('error', 'Exam not found.', 'exam_management.php');
            dbRun($conn, "UPDATE exams SET course_id=?, title=?, exam_type=?, exam_date=?, start_time=?, duration_min=?, max_marks=?, room=? WHERE id=?", 'issssidsi', [$courseId, $title, $type, $date, $start, $duration, $maxMarks, $room ?: null, $id]);
            logActivity($conn, 'Updated Exam', 'Exams', $title . ' — ' . $date);
            flashRedirect('success', 'Exam updated.', 'exam_management.php');
        }
        dbInsert($conn, "INSERT INTO exams (course_id, title, exam_type, exam_date, start_time, duration_min, max_marks, room) VALUES (?,?,?,?,?,?,?,?)", 'issssids', [$courseId, $title, $type, $date, $start, $duration, $maxMarks, $room ?: null]);
        logActivity($conn, 'Created Exam', 'Exams', $title . ' — ' . $date);
        flashRedirect('success', 'Exam scheduled successfully.', 'exam_management.php');
    }

    if ($action === 'delete') {
        $id = (int)post('id');
        $ex = dbOne($conn, "SELECT * FROM exams WHERE id=?", 'i', [$id]);
        if ($ex) {
            dbRun($conn, "DELETE FROM exams WHERE id=?", 'i', [$id]);
            logActivity($conn, 'Deleted Exam', 'Exams', $ex['title']);
            flashRedirect('success', 'Exam and its marks deleted.', 'exam_management.php');
        }
        flashRedirect('error', 'Exam not found.', 'exam_management.php');
    }

    if ($action === 'result_action') {
        $id = (int)post('id'); $decision = post('decision');
        $ex = dbOne($conn, "SELECT e.*, c.code, c.name course_name FROM exams e JOIN courses c ON c.id=e.course_id WHERE e.id=?", 'i', [$id]);
        if (!$ex) flashRedirect('error', 'Exam not found.', 'exam_management.php');
        $gradeCount = (int)(dbOne($conn, "SELECT COUNT(*) c FROM grades WHERE exam_id=? AND marks_obtained IS NOT NULL", 'i', [$id])['c'] ?? 0);
        if ($decision === 'approve') {
            if ($ex['result_status'] !== 'Submitted') flashRedirect('error', 'Only submitted results can be approved.', 'exam_management.php');
            dbRun($conn, "UPDATE exams SET result_status='Approved' WHERE id=?", 'i', [$id]);
            logActivity($conn, 'Approved Results', 'Exams', $ex['code'] . ' — ' . $ex['title']);
            flashRedirect('success', 'Results approved. You can now publish them to students.', 'exam_management.php');
        }
        if ($decision === 'publish') {
            if (!in_array($ex['result_status'], ['Approved'], true)) flashRedirect('error', 'Approve the results before publishing.', 'exam_management.php');
            if ($gradeCount < 1) flashRedirect('error', 'Cannot publish: no marks have been entered for this exam.', 'exam_management.php');
            dbRun($conn, "UPDATE exams SET result_status='Published' WHERE id=?", 'i', [$id]);
            logActivity($conn, 'Published Results', 'Exams', $ex['code'] . ' — ' . $ex['title']);
            flashRedirect('success', 'Results published. Students can now view their marks.', 'exam_management.php');
        }
        if ($decision === 'unpublish') {
            if ($ex['result_status'] !== 'Published') flashRedirect('error', 'Only published results can be reverted to draft.', 'exam_management.php');
            dbRun($conn, "UPDATE exams SET result_status='Draft' WHERE id=?", 'i', [$id]);
            logActivity($conn, 'Reverted Results to Draft', 'Exams', $ex['code'] . ' — ' . $ex['title']);
            flashRedirect('success', 'Results moved back to Draft.', 'exam_management.php');
        }
        flashRedirect('error', 'Invalid action.', 'exam_management.php');
    }
}

$statusFilter = get('status');
$courseFilter = (int)get('course');
$where = "WHERE 1=1"; $types = ''; $params = [];
if (in_array($statusFilter, ['Draft', 'Submitted', 'Approved', 'Published'], true)) { $where .= " AND e.result_status=?"; $types .= 's'; $params[] = $statusFilter; }
if ($courseFilter > 0) { $where .= " AND e.course_id=?"; $types .= 'i'; $params[] = $courseFilter; }

$exams = dbAll($conn, "SELECT e.*, c.name course_name, c.code, c.semester, d.name dept_name,
    (SELECT COUNT(*) FROM enrollments en WHERE en.course_id=e.course_id AND en.academic_year=?) enrolled,
    (SELECT COUNT(*) FROM grades g WHERE g.exam_id=e.id AND g.marks_obtained IS NOT NULL) marked,
    (SELECT ROUND(AVG(g.marks_obtained),1) FROM grades g WHERE g.exam_id=e.id AND g.marks_obtained IS NOT NULL) avg_marks,
    (SELECT MAX(g.marks_obtained) FROM grades g WHERE g.exam_id=e.id AND g.marks_obtained IS NOT NULL) max_obtained,
    (SELECT ROUND(100*SUM(g.marks_obtained >= e.max_marks*0.4)/COUNT(*),1) FROM grades g WHERE g.exam_id=e.id AND g.marks_obtained IS NOT NULL) pass_pct
    FROM exams e JOIN courses c ON c.id=e.course_id JOIN departments d ON d.id=c.department_id $where
    ORDER BY e.exam_date DESC, FIELD(e.result_status,'Submitted','Approved','Published','Draft')", 's' . $types, array_merge([ACADEMIC_YEAR], $params));

$counts = ['Draft' => 0, 'Submitted' => 0, 'Approved' => 0, 'Published' => 0];
foreach (dbAll($conn, "SELECT result_status, COUNT(*) c FROM exams GROUP BY result_status") as $r) $counts[$r['result_status']] = (int)$r['c'];
$totalExams = array_sum($counts);
$totalMarks = (int)(dbOne($conn, "SELECT COUNT(*) c FROM grades WHERE marks_obtained IS NOT NULL")['c'] ?? 0);
$pendingEntries = 0;
foreach ($exams as $ex) { if (in_array($ex['result_status'], ['Draft', 'Submitted'], true) && (int)$ex['marked'] < (int)$ex['enrolled']) $pendingEntries++; }

if (get('export') === 'csv') {
    $out = [];
    foreach ($exams as $ex) $out[] = [$ex['title'], $ex['exam_type'], $ex['code'] . ' — ' . $ex['course_name'], $ex['dept_name'], 'Sem ' . $ex['semester'], $ex['exam_date'], $ex['max_marks'], $ex['enrolled'], $ex['marked'], $ex['avg_marks'] ?? '', $ex['result_status']];
    downloadCsv('exams_' . date('Ymd') . '.csv', ['Exam', 'Type', 'Course', 'Department', 'Semester', 'Date', 'Max Marks', 'Enrolled', 'Marks Entered', 'Average', 'Result Status'], $out);
}

$edit = isset($_GET['edit']) ? dbOne($conn, "SELECT * FROM exams WHERE id=?", 'i', [(int)$_GET['edit']]) : null;
$e = $edit ?: ['id' => 0, 'course_id' => '', 'title' => '', 'exam_type' => 'Internal', 'exam_date' => date('Y-m-d'), 'start_time' => '10:00', 'duration_min' => 60, 'max_marks' => 100, 'room' => ''];

panelOpen('Exam & Result Management', 'sidebar_admin.php', 'Schedule exams, monitor marks entry and approve/publish results',
    '<a href="?export=csv" class="btn btn-sm btn-outline-success"><i class="bi bi-filetype-csv me-1"></i>Export CSV</a>');
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-md-3"><?= statCard('blue', 'bi-journal-check', (string)$totalExams, 'Total Exams', $counts['Published'] . ' published') ?></div>
  <div class="col-6 col-md-3"><?= statCard('orange', 'bi-hourglass-split', (string)$counts['Submitted'], 'Awaiting Approval', $counts['Approved'] . ' approved') ?></div>
  <div class="col-6 col-md-3"><?= statCard('teal', 'bi-pencil-square', (string)$totalMarks, 'Marks Entered', $pendingEntries . ' exam(s) incomplete') ?></div>
  <div class="col-6 col-md-3"><?= statCard('purple', 'bi-send-check', (string)$counts['Published'], 'Published Results', $counts['Draft'] . ' draft exam(s)') ?></div>
</div>

<div class="row g-3">
  <div class="col-xl-4">
    <div class="card">
      <div class="card-header d-flex align-items-center"><i class="bi bi-calendar-plus text-warning me-2"></i><?= $edit ? 'Edit Exam' : 'Schedule New Exam' ?><?php if ($edit): ?><a href="exam_management.php" class="btn btn-sm btn-outline-secondary ms-auto">Cancel</a><?php endif; ?></div>
      <div class="card-body"><form method="POST">
        <?php csrfField(); ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
        <div class="mb-2"><label class="form-label">Course <span class="text-danger">*</span></label><select name="course_id" class="form-select" required><?= options($courses, 'id', '_label', $e['course_id'], 'Select course') ?></select></div>
        <div class="mb-2"><label class="form-label">Exam Title <span class="text-danger">*</span></label><input type="text" name="title" class="form-control" required minlength="3" maxlength="200" value="<?= e($e['title']) ?>" placeholder="e.g. Mid-Term Exam"></div>
        <div class="row g-2 mb-2">
          <div class="col-6"><label class="form-label">Exam Type</label><select name="exam_type" class="form-select"><?php foreach (['Internal', 'Mid-Term', 'End-Term', 'Practical'] as $t): ?><option <?= $e['exam_type'] === $t ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
          <div class="col-6"><label class="form-label">Exam Date <span class="text-danger">*</span></label><input type="date" name="exam_date" class="form-control" required value="<?= e($e['exam_date']) ?>"></div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-6"><label class="form-label">Start Time</label><input type="time" name="start_time" class="form-control" value="<?= e(substr((string)$e['start_time'], 0, 5)) ?>"></div>
          <div class="col-6"><label class="form-label">Duration (min)</label><input type="number" name="duration_min" class="form-control" min="10" max="300" value="<?= (int)$e['duration_min'] ?>"></div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6"><label class="form-label">Max Marks</label><input type="number" name="max_marks" class="form-control" min="1" max="500" step="0.5" value="<?= e($e['max_marks']) ?>"></div>
          <div class="col-6"><label class="form-label">Room</label><input type="text" name="room" class="form-control" maxlength="50" value="<?= e($e['room']) ?>" placeholder="e.g. Hall A"></div>
        </div>
        <button class="btn btn-warning w-100 fw-semibold"><i class="bi bi-save me-1"></i><?= $edit ? 'Update Exam' : 'Schedule Exam' ?></button>
      </form></div>
    </div>
  </div>
  <div class="col-xl-8">
    <div class="card mb-3"><div class="card-body py-3">
      <form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
        <select name="status" class="form-select form-select-sm" style="max-width:170px;"><option value="">All Statuses</option><?php foreach (['Draft', 'Submitted', 'Approved', 'Published'] as $st): ?><option <?= $statusFilter === $st ? 'selected' : '' ?>><?= $st ?></option><?php endforeach; ?></select>
        <select name="course" class="form-select form-select-sm" style="max-width:300px;"><option value="">All Courses</option><?= options($courses, 'id', '_label', $courseFilter) ?></select>
        <button class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>Filter</button>
        <?php if ($statusFilter !== '' || $courseFilter): ?><a href="exam_management.php" class="btn btn-sm btn-outline-secondary">Reset</a><?php endif; ?>
        <span class="badge bg-secondary ms-auto"><?= count($exams) ?> exam(s)</span>
      </form>
    </div></div>

    <?php foreach ($exams as $ex): $pct = (int)$ex['enrolled'] > 0 ? round(100 * (int)$ex['marked'] / (int)$ex['enrolled']) : 0; ?>
      <div class="card mb-3">
        <div class="card-body">
          <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
            <div class="flex-grow-1">
              <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <span class="badge bg-secondary"><?= e($ex['exam_type']) ?></span>
                <span class="badge bg-success"><?= e($ex['code']) ?></span>
                <?= statusBadge($ex['result_status']) ?>
                <?php if ($ex['result_status'] === 'Draft' && (int)$ex['marked'] > 0): ?><span class="badge bg-info text-dark"><?= (int)$ex['marked'] ?> mark(s) entered</span><?php endif; ?>
              </div>
              <h6 class="fw-bold mb-1"><?= e($ex['title']) ?></h6>
              <div class="tiny text-muted"><?= e($ex['course_name']) ?> &middot; <?= e($ex['dept_name']) ?> &middot; Sem <?= (int)$ex['semester'] ?></div>
              <div class="tiny text-muted"><i class="bi bi-calendar-event me-1"></i><?= fmtDate($ex['exam_date']) ?><?= $ex['start_time'] ? ' at ' . fmtTime($ex['start_time']) : '' ?> &middot; <?= (int)$ex['duration_min'] ?> min &middot; Max <?= (float)$ex['max_marks'] ?> marks<?= $ex['room'] ? ' &middot; Room ' . e($ex['room']) : '' ?></div>
            </div>
            <div class="d-flex flex-wrap gap-1 no-print">
              <?php if ($ex['result_status'] === 'Submitted'): ?>
                <form method="POST" onsubmit="return confirm('Approve results for <?= e($ex['title']) ?>?')"><?php csrfField(); ?><input type="hidden" name="action" value="result_action"><input type="hidden" name="decision" value="approve"><input type="hidden" name="id" value="<?= (int)$ex['id'] ?>"><button class="btn btn-sm btn-info text-dark fw-semibold"><i class="bi bi-check2-circle me-1"></i>Approve</button></form>
              <?php elseif ($ex['result_status'] === 'Approved'): ?>
                <form method="POST" onsubmit="return confirm('Publish results to students?')"><?php csrfField(); ?><input type="hidden" name="action" value="result_action"><input type="hidden" name="decision" value="publish"><input type="hidden" name="id" value="<?= (int)$ex['id'] ?>"><button class="btn btn-sm btn-success fw-semibold"><i class="bi bi-send-check me-1"></i>Publish</button></form>
              <?php elseif ($ex['result_status'] === 'Published'): ?>
                <form method="POST" onsubmit="return confirm('Revert published results to draft? Students will no longer see them.')"><?php csrfField(); ?><input type="hidden" name="action" value="result_action"><input type="hidden" name="decision" value="unpublish"><input type="hidden" name="id" value="<?= (int)$ex['id'] ?>"><button class="btn btn-sm btn-outline-secondary" title="Revert to draft"><i class="bi bi-arrow-counterclockwise"></i></button></form>
              <?php endif; ?>
              <a href="?edit=<?= (int)$ex['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
              <form method="POST" onsubmit="return confirm('Delete exam <?= e($ex['title']) ?> and all its marks?')"><?php csrfField(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$ex['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
            </div>
          </div>
          <div class="row g-2 align-items-center">
            <div class="col-md-3"><div class="tiny text-muted">Marks Entry Progress</div><div class="fw-semibold tiny"><?= (int)$ex['marked'] ?> / <?= (int)$ex['enrolled'] ?> students (<?= $pct ?>%)</div><div class="progress mt-1" style="height:6px;"><div class="progress-bar bg-<?= $pct >= 100 ? 'success' : ($pct > 0 ? 'warning' : 'secondary') ?>" style="width:<?= $pct ?>%"></div></div></div>
            <div class="col-6 col-md-3"><div class="tiny text-muted">Class Average</div><div class="fw-semibold tiny"><?= $ex['avg_marks'] !== null ? (float)$ex['avg_marks'] . ' / ' . (float)$ex['max_marks'] . ' (' . round(100 * (float)$ex['avg_marks'] / max(1, (float)$ex['max_marks']), 1) . '%)' : '—' ?></div></div>
            <div class="col-6 col-md-3"><div class="tiny text-muted">Highest</div><div class="fw-semibold tiny"><?= $ex['max_obtained'] !== null ? (float)$ex['max_obtained'] : '—' ?></div></div>
            <div class="col-6 col-md-3"><div class="tiny text-muted">Pass Rate</div><div class="fw-semibold tiny"><?= $ex['pass_pct'] !== null ? '<span class="badge bg-' . ((float)$ex['pass_pct'] >= 80 ? 'success' : ((float)$ex['pass_pct'] >= 50 ? 'warning text-dark' : 'danger')) . '">' . (float)$ex['pass_pct'] . '%</span>' : '—' ?></div></div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
    <?php if (!$exams): ?><div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-journal-check"></i>No exams found for these filters.</div></div></div><?php endif; ?>
  </div>
</div>
<?php panelClose(); ?>
