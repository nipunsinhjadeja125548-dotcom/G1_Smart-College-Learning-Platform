<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('faculty', 'assignments');
$u = currentUser();
$facId = currentFacultyId($conn, $u);

$myCourses = dbAll($conn, "SELECT c.id, c.name, c.code, c.semester FROM class_assignments ca JOIN courses c ON c.id=ca.course_id WHERE ca.faculty_id=? ORDER BY c.semester, c.name", 'i', [$facId]);
$courseIds = array_map(fn($c) => (int)$c['id'], $myCourses);
$courseNames = [];
foreach ($myCourses as $c) $courseNames[(int)$c['id']] = $c['code'] . ' — ' . $c['name'];
$inCourses = $courseIds ? implode(',', $courseIds) : '0';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'save') {
        $id = (int)post('id'); $courseId = (int)post('course_id');
        $title = post('title'); $desc = post('description'); $max = max(1, (float)post('max_marks'));
        $dueRaw = post('due_date');
        $due = $dueRaw !== '' ? date('Y-m-d H:i:s', strtotime(str_replace('T', ' ', $dueRaw))) : '';
        if (!in_array($courseId, $courseIds, true)) flashRedirect('error', 'Select one of your assigned courses.', 'assignments.php');
        if (mb_strlen($title) < 3) flashRedirect('error', 'Assignment title is required.', 'assignments.php');
        if (!$due) flashRedirect('error', 'Please set a valid due date and time.', 'assignments.php');
        if ($max > 1000) flashRedirect('error', 'Maximum marks look too high.', 'assignments.php');
        $file = null;
        if (!empty($_FILES['file']['name'])) {
            $file = uploadFile($_FILES['file'], 'assignments');
            if (!$file) flashRedirect('error', 'File upload failed. Allowed: PDF, DOC, DOCX, PPT, XLS, ZIP, JPG, PNG up to 5 MB.', 'assignments.php');
        }
        if ($id > 0) {
            $old = dbOne($conn, "SELECT * FROM assignments WHERE id=? AND faculty_id=?", 'ii', [$id, $facId]);
            if (!$old) flashRedirect('error', 'Assignment not found.', 'assignments.php');
            if ($file !== null) {
                if ($old['file_path']) deleteUpload('assignments/' . $old['file_path']);
                dbRun($conn, "UPDATE assignments SET course_id=?, title=?, description=?, file_path=?, max_marks=?, due_date=? WHERE id=?", 'isssdsi', [$courseId, $title, $desc, $file, $max, $due, $id]);
            } else {
                dbRun($conn, "UPDATE assignments SET course_id=?, title=?, description=?, max_marks=?, due_date=? WHERE id=?", 'issdsi', [$courseId, $title, $desc, $max, $due, $id]);
            }
            logActivity($conn, 'Updated Assignment', 'Assignments', $title);
            flashRedirect('success', 'Assignment updated.', 'assignments.php');
        }
        dbInsert($conn, "INSERT INTO assignments (course_id, faculty_id, title, description, file_path, max_marks, due_date) VALUES (?,?,?,?,?,?,?)", 'iisssds', [$courseId, $facId, $title, $desc, $file, $max, $due]);
        logActivity($conn, 'Created Assignment', 'Assignments', $title . ' (' . ($courseNames[$courseId] ?? '') . ')');
        flashRedirect('success', 'Assignment published to enrolled students.', 'assignments.php');
    }

    if ($action === 'delete') {
        $id = (int)post('id');
        $row = dbOne($conn, "SELECT * FROM assignments WHERE id=? AND faculty_id=?", 'ii', [$id, $facId]);
        if ($row) {
            if ($row['file_path']) deleteUpload('assignments/' . $row['file_path']);
            dbRun($conn, "DELETE FROM assignments WHERE id=?", 'i', [$id]);
            logActivity($conn, 'Deleted Assignment', 'Assignments', $row['title']);
            flashRedirect('success', 'Assignment and its submissions deleted.', 'assignments.php');
        }
        flashRedirect('error', 'Assignment not found.', 'assignments.php');
    }

    if ($action === 'grade') {
        $sid = (int)post('submission_id');
        $sub = dbOne($conn, "SELECT s.*, a.max_marks, a.title, a.faculty_id, st.user_id student_user FROM assignment_submissions s JOIN assignments a ON a.id=s.assignment_id JOIN students st ON st.id=s.student_id WHERE s.id=?", 'i', [$sid]);
        if (!$sub || (int)$sub['faculty_id'] !== $facId) flashRedirect('error', 'Submission not found.', 'assignments.php');
        $marksRaw = post('marks_obtained');
        if ($marksRaw === '' || !is_numeric($marksRaw) || $marksRaw < 0 || $marksRaw > (float)$sub['max_marks']) {
            flashRedirect('error', 'Enter valid marks between 0 and ' . rtrim(rtrim(number_format((float)$sub['max_marks'], 2), '0'), '.') . '.', 'assignments.php');
        }
        $feedback = post('feedback');
        dbRun($conn, "UPDATE assignment_submissions SET marks_obtained=?, feedback=?, status='Graded' WHERE id=?", 'dsi', [(float)$marksRaw, $feedback, $sid]);
        notifyUser($conn, (int)$sub['student_user'], 'Assignment graded', '"' . $sub['title'] . '": ' . rtrim(rtrim(number_format((float)$marksRaw, 2), '0'), '.') . '/' . rtrim(rtrim(number_format((float)$sub['max_marks'], 2), '0'), '.') . ($feedback !== '' ? ' — ' . mb_strimwidth($feedback, 0, 100, '...') : ''));
        logActivity($conn, 'Graded Assignment', 'Assignments', $sub['title'] . ' — ' . $marksRaw . '/' . $sub['max_marks']);
        flashRedirect('success', 'Marks saved for ' . $sub['title'] . '.', 'assignments.php' . (get('course') ? '?course=' . (int)get('course') : ''));
    }
}

$filterCourse = (int)get('course');
$where = "WHERE a.faculty_id=?";
$types = 'i'; $params = [$facId];
if ($filterCourse > 0) { $where .= " AND a.course_id=?"; $types .= 'i'; $params[] = $filterCourse; }
$assignments = dbAll($conn, "SELECT a.*, c.name course_name, c.code, c.semester,
    (SELECT COUNT(*) FROM enrollments e WHERE e.course_id=a.course_id) enrolled,
    (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id=a.id) submissions,
    (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id=a.id AND s.marks_obtained IS NOT NULL) graded
    FROM assignments a JOIN courses c ON c.id=a.course_id $where ORDER BY a.due_date DESC", $types, $params);

$edit = isset($_GET['edit']) ? dbOne($conn, "SELECT * FROM assignments WHERE id=? AND faculty_id=?", 'ii', [(int)$_GET['edit'], $facId]) : null;
$a = $edit ?: ['id' => 0, 'course_id' => $filterCourse ?: ($courseIds[0] ?? ''), 'title' => '', 'description' => '', 'max_marks' => 100, 'due_date' => ''];

panelOpen('Assignments', 'sidebar_faculty.php', 'Create assignments, track submissions and grade student work');
?>
<div class="row g-3">
  <div class="col-lg-4">
    <div class="card mb-3">
      <div class="card-header d-flex align-items-center"><i class="bi bi-file-earmark-plus text-warning me-2"></i><?= $edit ? 'Edit Assignment' : 'New Assignment' ?><?php if ($edit): ?><a href="assignments.php" class="btn btn-sm btn-outline-secondary ms-auto">Cancel</a><?php endif; ?></div>
      <div class="card-body"><form method="POST" enctype="multipart/form-data">
        <?php csrfField(); ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
        <div class="mb-2"><label class="form-label">Course <span class="text-danger">*</span></label><select name="course_id" class="form-select" required><?php foreach ($myCourses as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$a['course_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['code']) ?> — <?= e($c['name']) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><label class="form-label">Title <span class="text-danger">*</span></label><input type="text" name="title" class="form-control" required maxlength="200" value="<?= e($a['title']) ?>"></div>
        <div class="mb-2"><label class="form-label">Instructions / Description</label><textarea name="description" class="form-control" rows="3"><?= e($a['description']) ?></textarea></div>
        <div class="row g-2 mb-2">
          <div class="col-5"><label class="form-label">Max Marks</label><input type="number" name="max_marks" class="form-control" min="1" max="1000" step="0.5" value="<?= e($a['max_marks']) ?>"></div>
          <div class="col-7"><label class="form-label">Due Date &amp; Time</label><input type="datetime-local" name="due_date" class="form-control" required value="<?= $a['due_date'] ? date('Y-m-d\TH:i', strtotime($a['due_date'])) : date('Y-m-d\TH:i', strtotime('+7 days 23:59')) ?>"></div>
        </div>
        <div class="mb-3"><label class="form-label">Question Paper / Attachment</label><input type="file" name="file" class="form-control" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip,.jpg,.jpeg,.png"><?php if (!empty($a['file_path'])): ?><div class="tiny text-muted mt-1">Current: <a href="<?= e(uploadUrl('assignments/' . $a['file_path'])) ?>" target="_blank">View file</a> (upload a new file to replace)</div><?php endif; ?></div>
        <button class="btn btn-warning w-100 fw-semibold"><i class="bi bi-send me-1"></i><?= $edit ? 'Update Assignment' : 'Publish Assignment' ?></button>
      </form></div>
    </div>
    <div class="card"><div class="card-body tiny text-muted"><i class="bi bi-info-circle me-1"></i>Published assignments are immediately visible to students enrolled in the selected course.</div></div>
  </div>

  <div class="col-lg-8">
    <div class="d-flex flex-wrap gap-2 mb-3">
      <a href="assignments.php" class="btn btn-sm <?= $filterCourse === 0 ? 'btn-primary' : 'btn-outline-secondary' ?>">All My Courses</a>
      <?php foreach ($myCourses as $c): ?><a href="?course=<?= (int)$c['id'] ?>" class="btn btn-sm <?= $filterCourse === (int)$c['id'] ? 'btn-primary' : 'btn-outline-secondary' ?>"><?= e($c['code']) ?></a><?php endforeach; ?>
    </div>
    <?php foreach ($assignments as $as):
      $subs = dbAll($conn, "SELECT s.*, st.enrollment_no, u.name student_name FROM assignment_submissions s JOIN students st ON st.id=s.student_id JOIN users u ON u.id=st.user_id WHERE s.assignment_id=? ORDER BY s.submitted_at DESC", 'i', [(int)$as['id']]);
      $overdue = strtotime($as['due_date']) < time();
    ?>
      <div class="card mb-3">
        <div class="card-body">
          <div class="d-flex flex-wrap align-items-start gap-2">
            <div class="flex-grow-1">
              <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <span class="badge bg-success"><?= e($as['code']) ?></span>
                <span class="badge bg-secondary"><?= number_format((float)$as['max_marks'], 0) ?> marks</span>
                <?php if ($overdue): ?><span class="badge bg-dark">Due passed</span><?php else: ?><span class="badge bg-info text-dark">Open</span><?php endif; ?>
              </div>
              <h6 class="fw-bold mb-1"><?= e($as['title']) ?></h6>
              <div class="tiny text-muted"><i class="bi bi-calendar-event me-1"></i>Due <?= fmtDateTime($as['due_date']) ?> &middot; <?= e($as['course_name']) ?> (Sem <?= (int)$as['semester'] ?>)</div>
              <?php if ($as['description']): ?><p class="tiny mb-0 mt-2" style="white-space:pre-line;"><?= e($as['description']) ?></p><?php endif; ?>
              <?php if ($as['file_path']): ?><a href="<?= e(uploadUrl('assignments/' . $as['file_path'])) ?>" target="_blank" class="btn btn-sm btn-outline-primary mt-2"><i class="bi bi-paperclip me-1"></i>Attachment</a><?php endif; ?>
            </div>
            <div class="d-flex gap-1">
              <a href="?edit=<?= (int)$as['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="bi bi-pencil"></i></a>
              <form method="POST" onsubmit="return confirm('Delete this assignment and all its submissions?')"><?php csrfField(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$as['id'] ?>"><button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button></form>
            </div>
          </div>
          <div class="d-flex flex-wrap gap-3 mt-3 tiny">
            <span><i class="bi bi-people me-1 text-muted"></i><?= (int)$as['enrolled'] ?> enrolled</span>
            <span><i class="bi bi-upload me-1 text-muted"></i><?= (int)$as['submissions'] ?> submitted</span>
            <span class="<?= (int)$as['graded'] < (int)$as['submissions'] ? 'text-warning fw-semibold' : 'text-success' ?>"><i class="bi bi-check2-square me-1"></i><?= (int)$as['graded'] ?> graded</span>
            <span class="ms-auto"><div class="progress" style="width:120px;"><div class="progress-bar bg-success" style="width:<?= (int)$as['submissions'] > 0 ? round(100 * (int)$as['graded'] / (int)$as['submissions']) : 0 ?>%"></div></div></span>
          </div>
        </div>
        <div class="card-footer p-0">
          <div class="table-responsive"><table class="table table-hover align-middle mb-0">
            <thead><tr><th>Student</th><th>Submitted</th><th>File</th><th>Marks / <?= rtrim(rtrim(number_format((float)$as['max_marks'], 2), '0'), '.') ?></th><th>Feedback</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($subs as $s): ?>
              <tr>
                <td class="tiny"><div class="fw-semibold"><?= e($s['student_name']) ?></div><div class="text-muted"><?= e($s['enrollment_no']) ?></div></td>
                <td class="tiny"><?= fmtDateTime($s['submitted_at']) ?><?= strtotime($s['submitted_at']) > strtotime($as['due_date']) ? ' <span class="badge bg-warning text-dark">Late</span>' : '' ?></td>
                <td class="tiny"><?= $s['file_path'] ? '<a href="' . e(uploadUrl('submissions/' . $s['file_path'])) . '" target="_blank"><i class="bi bi-download me-1"></i>Download</a>' : ($s['status'] === 'Late' ? 'Late' : '—') ?></td>
                <td colspan="3" class="p-0">
                  <form method="POST" class="d-flex flex-wrap gap-1 align-items-center p-2">
                    <?php csrfField(); ?><input type="hidden" name="action" value="grade"><input type="hidden" name="submission_id" value="<?= (int)$s['id'] ?>">
                    <input type="number" name="marks_obtained" class="form-control form-control-sm" style="width:82px;" min="0" max="<?= e($as['max_marks']) ?>" step="0.5" value="<?= $s['marks_obtained'] !== null ? e($s['marks_obtained']) : '' ?>" required placeholder="Marks">
                    <input type="text" name="feedback" class="form-control form-control-sm" style="flex:1;min-width:140px;" maxlength="255" value="<?= e($s['feedback'] ?? '') ?>" placeholder="Feedback (optional)">
                    <button class="btn btn-sm btn-success"><i class="bi bi-check2"></i> Save</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$subs): ?><tr><td colspan="6" class="text-center text-muted py-3 tiny">No submissions yet.</td></tr><?php endif; ?>
            </tbody>
          </table></div>
        </div>
      </div>
    <?php endforeach; ?>
    <?php if (!$assignments): ?><div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-file-earmark-text"></i>No assignments yet. Create your first assignment on the left.</div></div></div><?php endif; ?>
  </div>
</div>
<?php panelClose(); ?>
