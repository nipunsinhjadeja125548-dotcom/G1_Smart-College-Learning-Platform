<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('faculty', 'students');
$u = currentUser();
$facId = currentFacultyId($conn, $u);

$myCourses = dbAll($conn, "SELECT DISTINCT c.id, c.name, c.code, c.semester FROM class_assignments ca JOIN courses c ON c.id=ca.course_id WHERE ca.faculty_id=? ORDER BY c.semester, c.name", 'i', [$facId]);
$courseIds = array_map(fn($c) => (int)$c['id'], $myCourses);
$inCourses = $courseIds ? implode(',', $courseIds) : '0';

$courseFilter = (int)get('course');
$scopeIds = $courseFilter > 0 && in_array($courseFilter, $courseIds, true) ? (string)$courseFilter : $inCourses;
$q = get('q');

$where = "WHERE e.course_id IN ($scopeIds)";
$types = ''; $params = [];
if ($q !== '') {
    $where .= " AND (u.name LIKE ? OR u.email LIKE ? OR s.enrollment_no LIKE ?)";
    $like = '%' . $q . '%'; $types = 'sss'; $params = [$like, $like, $like];
}
$rows = dbAll($conn, "SELECT s.id student_id, s.enrollment_no, s.semester, s.batch_year, u.name, u.email, d.name dept_name,
    (SELECT COUNT(*) FROM attendance a WHERE a.student_id=s.id AND a.course_id IN ($scopeIds)) att_total,
    (SELECT COUNT(*) FROM attendance a WHERE a.student_id=s.id AND a.course_id IN ($scopeIds) AND a.status IN ('Present','Late')) att_ok,
    (SELECT ROUND(AVG(g.marks_obtained / NULLIF(ex.max_marks,0) * 100), 1) FROM grades g JOIN exams ex ON ex.id=g.exam_id WHERE g.student_id=s.id AND ex.course_id IN ($scopeIds)) avg_pct,
    (SELECT COUNT(*) FROM grades g JOIN exams ex ON ex.id=g.exam_id WHERE g.student_id=s.id AND ex.course_id IN ($scopeIds)) exams_taken,
    (SELECT COUNT(*) FROM assignment_submissions sub JOIN assignments a ON a.id=sub.assignment_id WHERE sub.student_id=s.id AND a.course_id IN ($scopeIds)) subs,
    (SELECT COUNT(*) FROM assignments a WHERE a.course_id IN ($scopeIds)) total_assignments
    FROM enrollments e JOIN students s ON s.id=e.student_id JOIN users u ON u.id=s.user_id JOIN departments d ON d.id=s.department_id
    $where GROUP BY s.id, s.enrollment_no, s.semester, s.batch_year, u.name, u.email, d.name ORDER BY u.name", $types, $params);

if (get('export') === 'csv') {
    $out = [];
    foreach ($rows as $r) {
        $out[] = [$r['enrollment_no'], $r['name'], $r['email'], $r['dept_name'], $r['semester'], (int)$r['att_total'] > 0 ? number_format(100 * (int)$r['att_ok'] / (int)$r['att_total'], 1) . '%' : '—', $r['avg_pct'] !== null ? $r['avg_pct'] . '%' : '—', $r['subs'] . '/' . $r['total_assignments']];
    }
    downloadCsv('my_students_' . date('Ymd') . '.csv', ['Enrollment No', 'Name', 'Email', 'Department', 'Semester', 'Attendance', 'Avg Score', 'Assignments'], $out);
}

$courseOptions = $myCourses;

panelOpen('Student List & Performance', 'sidebar_faculty.php', 'Monitor enrolled students, attendance and academic performance',
    '<a href="?export=csv&course=' . $courseFilter . '&q=' . urlencode($q) . '" class="btn btn-sm btn-outline-success"><i class="bi bi-filetype-csv me-1"></i>Export CSV</a>');
?>
<div class="card mb-3 no-print"><div class="card-body py-3">
  <form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
    <select name="course" class="form-select form-select-sm" style="max-width:280px;"><option value="">All my courses</option><?php foreach ($courseOptions as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $courseFilter === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['code']) ?> — <?= e($c['name']) ?></option><?php endforeach; ?></select>
    <input type="text" name="q" class="form-control form-control-sm" style="max-width:220px;" placeholder="Search student..." value="<?= e($q) ?>">
    <button class="btn btn-sm btn-primary">Apply</button>
    <?php if ($q !== '' || $courseFilter): ?><a href="students.php" class="btn btn-sm btn-outline-secondary">Reset</a><?php endif; ?>
    <span class="badge bg-secondary ms-auto"><?= count($rows) ?> student(s)</span>
  </form>
</div></div>

<div class="card"><div class="card-body p-0"><div class="table-responsive">
<table class="table table-hover align-middle">
  <thead><tr><th>Student</th><th>Enrollment No.</th><th>Department</th><th>Sem</th><th>Attendance</th><th>Avg Score</th><th>Assignments</th><th>Performance</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r):
    $attPct = (int)$r['att_total'] > 0 ? 100 * (int)$r['att_ok'] / (int)$r['att_total'] : null;
    $avg = $r['avg_pct'] !== null ? (float)$r['avg_pct'] : null;
    $level = $avg === null ? 'secondary' : ($avg >= 75 ? 'success' : ($avg >= 50 ? 'warning text-dark' : 'danger'));
  ?>
    <tr>
      <td><div class="fw-semibold tiny"><?= e($r['name']) ?></div><div class="text-muted" style="font-size:.72rem;"><?= e($r['email']) ?></div></td>
      <td><code><?= e($r['enrollment_no']) ?></code></td>
      <td class="tiny"><?= e($r['dept_name']) ?></td>
      <td class="tiny"><?= (int)$r['semester'] ?></td>
      <td><?= $attPct !== null ? attBadge($attPct) . '<div class="tiny text-muted">' . (int)$r['att_ok'] . '/' . (int)$r['att_total'] . ' classes</div>' : '<span class="text-muted tiny">No data</span>' ?></td>
      <td><?= $avg !== null ? '<span class="fw-semibold">' . number_format($avg, 1) . '%</span><div class="tiny text-muted">' . ($avg >= 40 ? 'Grade ' . calcGrade($avg) : 'Fail') . '</div>' : '<span class="text-muted tiny">No exams</span>' ?></td>
      <td class="tiny"><?= (int)$r['subs'] ?> / <?= (int)$r['total_assignments'] ?></td>
      <td><span class="badge bg-<?= $level ?>"><?= $avg === null ? 'N/A' : ($avg >= 75 ? 'Excellent' : ($avg >= 50 ? 'Average' : 'Needs Attention')) ?></span></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="8"><div class="empty-state"><i class="bi bi-people"></i>No students found for this selection.</div></td></tr><?php endif; ?>
  </tbody>
</table>
</div></div></div>
<?php panelClose(); ?>
