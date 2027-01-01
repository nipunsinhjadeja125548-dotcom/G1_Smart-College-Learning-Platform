<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('faculty', 'classes');
$u = currentUser();
$facId = currentFacultyId($conn, $u);

$courses = dbAll($conn, "SELECT c.*, d.name dept_name, ca.academic_year,
    (SELECT COUNT(*) FROM enrollments e WHERE e.course_id=c.id) enrolled,
    (SELECT COUNT(*) FROM resources r WHERE r.course_id=c.id) materials,
    (SELECT COUNT(*) FROM assignments a WHERE a.course_id=c.id) assignments,
    (SELECT COUNT(*) FROM exams ex WHERE ex.course_id=c.id) exams
    FROM class_assignments ca JOIN courses c ON c.id=ca.course_id JOIN departments d ON d.id=c.department_id
    WHERE ca.faculty_id=? ORDER BY ca.academic_year DESC, c.semester, c.name", 'i', [$facId]);
$totalStudents = (int)(dbOne($conn, "SELECT COUNT(DISTINCT e.student_id) c FROM enrollments e JOIN class_assignments ca ON ca.course_id=e.course_id WHERE ca.faculty_id=?", 'i', [$facId])['c'] ?? 0);

panelOpen('My Classes & Subjects', 'sidebar_faculty.php', 'Courses and subjects assigned to you this academic year');
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Assigned Courses</div><div class="v text-success"><?= count($courses) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Unique Students</div><div class="v"><?= $totalStudents ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Study Materials</div><div class="v"><?= array_sum(array_map(fn($c) => (int)$c['materials'], $courses)) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Assignments</div><div class="v"><?= array_sum(array_map(fn($c) => (int)$c['assignments'], $courses)) ?></div></div></div>
</div>

<?php if (!$courses): ?><div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-journal-text"></i>No courses are assigned to you yet. Please contact the administrator.</div></div></div><?php endif; ?>

<div class="row g-3">
  <?php foreach ($courses as $c): ?>
    <div class="col-lg-6">
      <div class="card h-100">
        <div class="card-body">
          <div class="d-flex align-items-start gap-2 mb-2">
            <div class="flex-grow-1">
              <div class="d-flex flex-wrap gap-1 mb-1"><span class="badge bg-success"><?= e($c['code']) ?></span><span class="badge bg-secondary">Semester <?= (int)$c['semester'] ?></span><span class="badge bg-info text-dark"><?= e($c['type']) ?></span></div>
              <h6 class="fw-bold mb-1"><?= e($c['name']) ?></h6>
              <div class="tiny text-muted"><?= e($c['dept_name']) ?> &middot; <?= (int)$c['credits'] ?> credits &middot; AY <?= e($c['academic_year']) ?></div>
            </div>
            <div class="text-end"><div class="fw-bold fs-5 text-success"><?= (int)$c['enrolled'] ?></div><div class="tiny text-muted">students</div></div>
          </div>
          <?php if ($c['syllabus']): ?><p class="tiny text-muted mb-2" style="white-space:pre-line;"><?= e(mb_strimwidth($c['syllabus'], 0, 180, '...')) ?></p><?php endif; ?>
          <div class="d-flex flex-wrap gap-3 tiny mb-3">
            <span><i class="bi bi-folder2-open me-1 text-warning"></i><?= (int)$c['materials'] ?> materials</span>
            <span><i class="bi bi-file-earmark-text me-1 text-warning"></i><?= (int)$c['assignments'] ?> assignments</span>
            <span><i class="bi bi-journal-check me-1 text-warning"></i><?= (int)$c['exams'] ?> exams</span>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <a href="attendance.php?course=<?= (int)$c['id'] ?>" class="btn btn-sm btn-outline-success"><i class="bi bi-person-check me-1"></i>Attendance</a>
            <a href="assignments.php?course=<?= (int)$c['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-file-earmark-text me-1"></i>Assignments</a>
            <a href="resources.php?course=<?= (int)$c['id'] ?>" class="btn btn-sm btn-outline-warning"><i class="bi bi-folder2-open me-1"></i>Materials</a>
            <a href="students.php?course=<?= (int)$c['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-people me-1"></i>Students</a>
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php panelClose(); ?>
