<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('faculty', 'marks');
$u = currentUser();
$facId = currentFacultyId($conn, $u);

$myCourses = dbAll($conn, "SELECT DISTINCT c.id, c.name, c.code, c.semester FROM class_assignments ca JOIN courses c ON c.id=ca.course_id WHERE ca.faculty_id=? ORDER BY c.semester, c.name", 'i', [$facId]);
$courseIds = array_map(fn($c) => (int)$c['id'], $myCourses);
$inCourses = $courseIds ? implode(',', $courseIds) : '0';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'create_exam') {
        $courseId = (int)post('course_id'); $title = post('title'); $type = post('exam_type', 'Internal');
        $date = post('exam_date') ?: date('Y-m-d'); $start = post('start_time') ?: null;
        $dur = max(10, (int)post('duration_min') ?: 60); $max = max(1, (float)post('max_marks') ?: 100); $room = post('room');
        if (!in_array($courseId, $courseIds, true)) flashRedirect('error', 'Select one of your assigned courses.', 'exams.php');
        if (mb_strlen($title) < 3) flashRedirect('error', 'Exam title is required.', 'exams.php');
        if (!in_array($type, ['Internal', 'Mid-Term', 'End-Term', 'Practical'], true)) $type = 'Internal';
        $eid = dbInsert($conn, "INSERT INTO exams (course_id, title, exam_type, exam_date, start_time, duration_min, max_marks, room, result_status) VALUES (?,?,?,?,?,?,?,?,'Draft')", 'issssids', [$courseId, $title, $type, $date, $start, $dur, $max, $room]);
        logActivity($conn, 'Created Exam', 'Exams', $title);
        flashRedirect('success', 'Exam created. You can now enter marks.', 'exams.php?exam_id=' . $eid);
    }

    if ($action === 'save_marks') {
        $examId = (int)post('exam_id');
        $exam = dbOne($conn, "SELECT * FROM exams WHERE id=? AND course_id IN ($inCourses)", 'i', [$examId]);
        if (!$exam) flashRedirect('error', 'Exam not found or not in your courses.', 'exams.php');
        if (in_array($exam['result_status'], ['Approved', 'Published'], true)) flashRedirect('error', 'Results are ' . $exam['result_status'] . ' and can no longer be edited.', 'exams.php?exam_id=' . $examId);
        $marks = $_POST['marks'] ?? [];
        $remarks = $_POST['remarks'] ?? [];
        $saved = 0;
        foreach ($marks as $sid => $raw) {
            $sid = (int)$sid;
            if (!dbOne($conn, "SELECT id FROM enrollments WHERE student_id=? AND course_id=?", 'ii', [$sid, (int)$exam['course_id']])) continue;
            $raw = trim((string)$raw);
            $remark = trim((string)($remarks[$sid] ?? ''));
            if ($raw === '') {
                dbRun($conn, "DELETE FROM grades WHERE exam_id=? AND student_id=?", 'ii', [$examId, $sid]);
                continue;
            }
            if (!is_numeric($raw) || $raw < 0 || $raw > (float)$exam['max_marks']) {
                flashRedirect('error', 'Marks must be between 0 and ' . rtrim(rtrim(number_format((float)$exam['max_marks'], 2), '0'), '.') . ' for every student.', 'exams.php?exam_id=' . $examId);
            }
            $m = round((float)$raw, 2);
            $grade = calcGrade((float)$exam['max_marks'] > 0 ? $m / (float)$exam['max_marks'] * 100 : 0);
            dbRun($conn, "INSERT INTO grades (student_id, exam_id, marks_obtained, grade, remarks, entered_by, entered_at) VALUES (?,?,?,?,?,?,NOW())
                ON DUPLICATE KEY UPDATE marks_obtained=VALUES(marks_obtained), grade=VALUES(grade), remarks=VALUES(remarks), entered_by=VALUES(entered_by), entered_at=NOW()",
                'iidssi', [$sid, $examId, $m, $grade, $remark, (int)$u['id']]);
            $saved++;
        }
        logActivity($conn, 'Entered Marks', 'Exams', $exam['title'] . ' — ' . $saved . ' student(s)');
        flashRedirect('success', 'Marks saved for ' . $saved . ' student(s). Grades calculated automatically.', 'exams.php?exam_id=' . $examId);
    }

    if ($action === 'set_status') {
        $examId = (int)post('exam_id'); $to = post('status');
        $exam = dbOne($conn, "SELECT * FROM exams WHERE id=? AND course_id IN ($inCourses)", 'i', [$examId]);
        if (!$exam) flashRedirect('error', 'Exam not found.', 'exams.php');
        $allowed = ['Draft' => ['Submitted'], 'Submitted' => ['Draft']];
        if (!in_array($to, $allowed[$exam['result_status']] ?? [], true)) flashRedirect('error', 'That status change is not allowed. Approval and publishing are done by the administrator.', 'exams.php?exam_id=' . $examId);
        if ($to === 'Submitted') {
            $graded = (int)(dbOne($conn, "SELECT COUNT(*) c FROM grades WHERE exam_id=?", 'i', [$examId])['c'] ?? 0);
            if ($graded === 0) flashRedirect('error', 'Enter marks for at least one student before submitting.', 'exams.php?exam_id=' . $examId);
        }
        dbRun($conn, "UPDATE exams SET result_status=? WHERE id=?", 'si', [$to, $examId]);
        logActivity($conn, 'Exam Result ' . $to, 'Exams', $exam['title']);
        flashRedirect('success', $to === 'Submitted' ? 'Results submitted to the administrator for approval.' : 'Results moved back to Draft.', 'exams.php?exam_id=' . $examId);
    }

    if ($action === 'delete_exam') {
        $examId = (int)post('exam_id');
        $exam = dbOne($conn, "SELECT * FROM exams WHERE id=? AND course_id IN ($inCourses)", 'i', [$examId]);
        if ($exam && $exam['result_status'] === 'Draft') {
            dbRun($conn, "DELETE FROM exams WHERE id=?", 'i', [$examId]);
            logActivity($conn, 'Deleted Exam', 'Exams', $exam['title']);
            flashRedirect('success', 'Draft exam deleted.', 'exams.php');
        }
        flashRedirect('error', 'Only draft exams can be deleted.', 'exams.php');
    }
}

$exams = dbAll($conn, "SELECT e.*, c.name course_name, c.code, c.semester,
    (SELECT COUNT(*) FROM enrollments en WHERE en.course_id=e.course_id) enrolled,
    (SELECT COUNT(*) FROM grades g WHERE g.exam_id=e.id) graded
    FROM exams e JOIN courses c ON c.id=e.course_id WHERE e.course_id IN ($inCourses) ORDER BY e.exam_date DESC, e.id DESC");
$examId = (int)get('exam_id');
$selected = null;
foreach ($exams as $ex) if ((int)$ex['id'] === $examId) $selected = $ex;
if (!$selected && $exams) { $selected = $exams[0]; $examId = (int)$selected['id']; }
$students = [];
if ($selected) {
    $students = dbAll($conn, "SELECT s.id, s.enrollment_no, u.name, g.marks_obtained, g.grade, g.remarks
        FROM enrollments e JOIN students s ON s.id=e.student_id JOIN users u ON u.id=s.user_id
        LEFT JOIN grades g ON g.student_id=s.id AND g.exam_id=?
        WHERE e.course_id=? ORDER BY u.name", 'ii', [$examId, (int)$selected['course_id']]);
}
$locked = $selected && in_array($selected['result_status'], ['Approved', 'Published'], true);

panelOpen('Marks Entry & Exams', 'sidebar_faculty.php', 'Create exams, enter marks and submit results for approval');
?>
<div class="row g-3">
  <div class="col-lg-4">
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-journal-plus text-warning me-2"></i>Create Exam</div>
      <div class="card-body"><form method="POST">
        <?php csrfField(); ?><input type="hidden" name="action" value="create_exam">
        <div class="mb-2"><label class="form-label">Course <span class="text-danger">*</span></label><select name="course_id" class="form-select" required><?php foreach ($myCourses as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['code']) ?> — <?= e($c['name']) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><label class="form-label">Exam Title <span class="text-danger">*</span></label><input type="text" name="title" class="form-control" required maxlength="200" placeholder="e.g. Unit Test 2"></div>
        <div class="row g-2 mb-2">
          <div class="col-6"><label class="form-label">Type</label><select name="exam_type" class="form-select"><?php foreach (['Internal', 'Mid-Term', 'End-Term', 'Practical'] as $t): ?><option><?= $t ?></option><?php endforeach; ?></select></div>
          <div class="col-6"><label class="form-label">Max Marks</label><input type="number" name="max_marks" class="form-control" min="1" max="500" step="0.5" value="100"></div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-7"><label class="form-label">Exam Date</label><input type="date" name="exam_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
          <div class="col-5"><label class="form-label">Start Time</label><input type="time" name="start_time" class="form-control" value="10:00"></div>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6"><label class="form-label">Duration (min)</label><input type="number" name="duration_min" class="form-control" min="10" max="300" value="60"></div>
          <div class="col-6"><label class="form-label">Room</label><input type="text" name="room" class="form-control" maxlength="50" placeholder="e.g. A-201"></div>
        </div>
        <button class="btn btn-warning w-100 fw-semibold"><i class="bi bi-plus-lg me-1"></i>Create Exam</button>
      </form></div>
    </div>
    <div class="card">
      <div class="card-header"><i class="bi bi-journal-check text-warning me-2"></i>Exams <span class="badge bg-secondary ms-2"><?= count($exams) ?></span></div>
      <div class="card-body p-0"><ul class="list-clean">
        <?php foreach ($exams as $ex): ?>
          <li class="d-flex align-items-center gap-2 <?= (int)$ex['id'] === $examId ? 'bg-soft-primary' : '' ?>">
            <a href="?exam_id=<?= (int)$ex['id'] ?>" class="flex-grow-1 text-decoration-none">
              <div class="fw-semibold tiny" style="color:var(--text);"><?= e($ex['title']) ?></div>
              <div class="text-muted" style="font-size:.72rem;"><?= e($ex['code']) ?> &middot; <?= e($ex['exam_type']) ?> &middot; <?= fmtDate($ex['exam_date']) ?> &middot; <?= (int)$ex['graded'] ?>/<?= (int)$ex['enrolled'] ?> graded</div>
            </a>
            <?= statusBadge($ex['result_status']) ?>
          </li>
        <?php endforeach; ?>
        <?php if (!$exams): ?><li class="text-center text-muted py-4 tiny">No exams created yet.</li><?php endif; ?>
      </ul></div>
    </div>
  </div>

  <div class="col-lg-8">
    <?php if ($selected): ?>
      <div class="card mb-3">
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
          <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1"><span class="badge bg-success"><?= e($selected['code']) ?></span><span class="badge bg-secondary"><?= e($selected['exam_type']) ?></span><?= statusBadge($selected['result_status']) ?></div>
            <h5 class="fw-bold mb-1"><?= e($selected['title']) ?></h5>
            <div class="tiny text-muted"><?= e($selected['course_name']) ?> &middot; <?= fmtDate($selected['exam_date']) ?> <?= $selected['start_time'] ? fmtTime($selected['start_time']) : '' ?> &middot; <?= (int)$selected['duration_min'] ?> min &middot; Room <?= e($selected['room'] ?: '—') ?> &middot; Max <?= rtrim(rtrim(number_format((float)$selected['max_marks'], 2), '0'), '.') ?> marks</div>
          </div>
          <div class="ms-auto d-flex flex-wrap gap-2">
            <?php if ($selected['result_status'] === 'Draft'): ?>
              <form method="POST" onsubmit="return confirm('Submit these results to the administrator for approval? Marks will be locked while submitted (you can pull them back to Draft until approved).')"><?php csrfField(); ?><input type="hidden" name="action" value="set_status"><input type="hidden" name="exam_id" value="<?= $examId ?>"><input type="hidden" name="status" value="Submitted"><button class="btn btn-sm btn-primary"><i class="bi bi-send me-1"></i>Submit for Approval</button></form>
              <form method="POST" onsubmit="return confirm('Delete this draft exam and its entered marks?')"><?php csrfField(); ?><input type="hidden" name="action" value="delete_exam"><input type="hidden" name="exam_id" value="<?= $examId ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
            <?php elseif ($selected['result_status'] === 'Submitted'): ?>
              <form method="POST" onsubmit="return confirm('Pull results back to Draft for editing?')"><?php csrfField(); ?><input type="hidden" name="action" value="set_status"><input type="hidden" name="exam_id" value="<?= $examId ?>"><input type="hidden" name="status" value="Draft"><button class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1"></i>Reopen as Draft</button></form>
            <?php else: ?>
              <span class="tiny text-muted"><i class="bi bi-lock me-1"></i>Locked — <?= e($selected['result_status']) ?> by administration</span>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <?php if (in_array($selected['result_status'], ['Submitted', 'Approved', 'Published'], true)): ?>
        <div class="alert alert-info tiny"><i class="bi bi-info-circle me-1"></i>Result status is <strong><?= e($selected['result_status']) ?></strong>. <?= $selected['result_status'] === 'Submitted' ? 'You can still pull it back to Draft to correct marks.' : 'Marks are locked. Contact the administrator if a correction is needed.' ?></div>
      <?php endif; ?>
      <form method="POST">
        <?php csrfField(); ?><input type="hidden" name="action" value="save_marks"><input type="hidden" name="exam_id" value="<?= $examId ?>">
        <div class="card">
          <div class="card-header d-flex align-items-center"><i class="bi bi-pencil-square text-warning me-2"></i>Marks Entry <span class="badge bg-secondary ms-auto"><?= count($students) ?> students enrolled</span></div>
          <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead><tr><th>#</th><th>Student</th><th>Enrollment No.</th><th>Marks Obtained (0–<?= rtrim(rtrim(number_format((float)$selected['max_marks'], 2), '0'), '.') ?>)</th><th>Grade</th><th>Remarks</th></tr></thead>
              <tbody>
              <?php foreach ($students as $i => $s): ?>
                <tr>
                  <td class="tiny"><?= $i + 1 ?></td>
                  <td class="tiny fw-semibold"><?= e($s['name']) ?></td>
                  <td><code><?= e($s['enrollment_no']) ?></code></td>
                  <td><input type="number" name="marks[<?= (int)$s['id'] ?>]" class="form-control form-control-sm" style="width:110px;" min="0" max="<?= e($selected['max_marks']) ?>" step="0.5" value="<?= $s['marks_obtained'] !== null ? e($s['marks_obtained']) : '' ?>" <?= $locked ? 'disabled' : '' ?> placeholder="—"></td>
                  <td><?= $s['grade'] ? '<span class="badge bg-' . (in_array($s['grade'], ['O', 'A+', 'A', 'B+', 'B'], true) ? 'success' : ($s['grade'] === 'C' ? 'warning text-dark' : 'danger')) . '">' . e($s['grade']) . '</span>' : '<span class="text-muted tiny">—</span>' ?></td>
                  <td><input type="text" name="remarks[<?= (int)$s['id'] ?>]" class="form-control form-control-sm" maxlength="255" value="<?= e($s['remarks'] ?? '') ?>" <?= $locked ? 'disabled' : '' ?> placeholder="Optional"></td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$students): ?><tr><td colspan="6"><div class="empty-state"><i class="bi bi-people"></i>No students are enrolled in this course.</div></td></tr><?php endif; ?>
              </tbody>
            </table>
          </div></div>
          <?php if (!$locked && $students): ?><div class="card-footer d-flex justify-content-between align-items-center"><span class="tiny text-muted">Leave a student blank to exclude them. Grades are auto-calculated from the percentage.</span><button class="btn btn-warning fw-semibold px-4"><i class="bi bi-save me-1"></i>Save Marks</button></div><?php endif; ?>
        </div>
      </form>
    <?php else: ?>
      <div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-journal-check"></i>Create an exam on the left to start entering marks.</div></div></div>
    <?php endif; ?>
  </div>
</div>
<?php panelClose(); ?>
