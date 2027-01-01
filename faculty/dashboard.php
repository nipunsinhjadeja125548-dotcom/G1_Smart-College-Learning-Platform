<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('faculty', 'dashboard');
$u = currentUser();
$facId = currentFacultyId($conn, $u);
$today = date('l');

$courses = dbAll($conn, "SELECT c.*, ca.id assignment_id, d.name dept_name FROM class_assignments ca JOIN courses c ON c.id=ca.course_id JOIN departments d ON d.id=c.department_id WHERE ca.faculty_id=? AND ca.academic_year=? ORDER BY c.semester, c.name", 'is', [$facId, ACADEMIC_YEAR]);
if (!$courses) $courses = dbAll($conn, "SELECT c.*, ca.id assignment_id, d.name dept_name FROM class_assignments ca JOIN courses c ON c.id=ca.course_id JOIN departments d ON d.id=c.department_id WHERE ca.faculty_id=? ORDER BY c.semester, c.name", 'i', [$facId]);
$courseIds = array_map(fn($c) => (int)$c['id'], $courses);
$inCourses = $courseIds ? implode(',', $courseIds) : '0';

$studentCount = (int)(dbOne($conn, "SELECT COUNT(DISTINCT student_id) c FROM enrollments WHERE course_id IN ($inCourses)")['c'] ?? 0);
$materialCount = (int)(dbOne($conn, "SELECT COUNT(*) c FROM resources WHERE faculty_id=?", 'i', [$facId])['c'] ?? 0);
$pendingGrades = (int)(dbOne($conn, "SELECT COUNT(*) c FROM assignment_submissions s JOIN assignments a ON a.id=s.assignment_id WHERE a.faculty_id=? AND s.marks_obtained IS NULL", 'i', [$facId])['c'] ?? 0);
$avgRating = dbOne($conn, "SELECT ROUND(AVG(rating),1) a, COUNT(*) c FROM feedback WHERE faculty_id=?", 'i', [$facId]);
$todayClasses = dbAll($conn, "SELECT t.*, c.name course_name, c.code FROM timetable t JOIN courses c ON c.id=t.course_id WHERE t.faculty_id=? AND t.day_of_week=? ORDER BY t.start_time", 'is', [$facId, $today]);
$recentAssign = dbAll($conn, "SELECT a.*, c.name course_name, c.code, (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id=a.id) subs, (SELECT COUNT(*) FROM assignment_submissions s WHERE s.assignment_id=a.id AND s.marks_obtained IS NOT NULL) graded FROM assignments a JOIN courses c ON c.id=a.course_id WHERE a.faculty_id=? ORDER BY a.created_at DESC LIMIT 5", 'i', [$facId]);
$attStats = dbAll($conn, "SELECT c.name, c.code, COUNT(a.id) total, SUM(a.status='Present') present FROM attendance a JOIN courses c ON c.id=a.course_id WHERE a.faculty_id=? GROUP BY c.id ORDER BY c.name", 'i', [$facId]);
$exams = dbAll($conn, "SELECT e.*, c.name course_name, c.code FROM exams e JOIN courses c ON c.id=e.course_id WHERE e.course_id IN ($inCourses) ORDER BY e.exam_date DESC LIMIT 5");
$leave = dbAll($conn, "SELECT * FROM leave_requests WHERE faculty_id=? ORDER BY applied_at DESC LIMIT 3", 'i', [$facId]);

panelOpen('Faculty Dashboard', 'sidebar_faculty.php');
?>
<div class="card mb-4" style="background:linear-gradient(135deg,#12653C,#1E8E4E);color:#fff;border:none;">
  <div class="card-body py-3 px-4 d-flex flex-wrap align-items-center gap-3">
    <div><h5 class="mb-0 fw-bold">Welcome, <?= e($u['name']) ?>!</h5>
    <div style="opacity:.85;font-size:.84rem;"><?= date('l, d M Y') ?> &bull; <?= count($todayClasses) ?> class(es) scheduled today</div></div>
    <div class="ms-auto d-flex gap-2">
      <a href="attendance.php" class="btn btn-light btn-sm fw-semibold"><i class="bi bi-person-check me-1"></i>Mark Attendance</a>
      <a href="exams.php" class="btn btn-light btn-sm fw-semibold"><i class="bi bi-pencil-square me-1"></i>Marks Entry</a>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><?= statCard('green', 'bi-journal-text', (string)count($courses), 'My Courses', ACADEMIC_YEAR) ?></div>
  <div class="col-6 col-md-3"><?= statCard('blue', 'bi-people', (string)$studentCount, 'Students Taught', 'Across my courses') ?></div>
  <div class="col-6 col-md-3"><?= statCard('orange', 'bi-file-earmark-text', (string)$pendingGrades, 'Ungraded Submissions', $materialCount . ' study materials') ?></div>
  <div class="col-6 col-md-3"><?= statCard('purple', 'bi-star', (string)($avgRating['a'] ?? '—') . ' / 5', 'Student Rating', (int)($avgRating['c'] ?? 0) . ' feedback(s)') ?></div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-5"><div class="card h-100"><div class="card-header"><i class="bi bi-calendar3 text-warning me-2"></i>Today's Classes (<?= e($today) ?>)</div>
    <div class="card-body p-0"><ul class="list-clean">
      <?php foreach ($todayClasses as $t): ?><li class="d-flex align-items-center gap-3"><div class="text-center" style="min-width:66px;"><div class="fw-bold" style="font-size:.86rem;"><?= fmtTime($t['start_time']) ?></div><div class="text-muted tiny"><?= fmtTime($t['end_time']) ?></div></div><div><div class="fw-semibold tiny"><?= e($t['course_name']) ?></div><div class="text-muted tiny"><?= e($t['code']) ?> &middot; Room <?= e($t['room'] ?: '—') ?></div></div></li><?php endforeach; ?>
      <?php if (!$todayClasses): ?><li class="text-center text-muted py-4 tiny">No classes on your timetable for today.</li><?php endif; ?>
    </ul></div></div></div>
  <div class="col-lg-7"><div class="card h-100"><div class="card-header"><i class="bi bi-bar-chart text-warning me-2"></i>Attendance by Course</div>
    <div class="card-body"><div class="chart-box" style="height:240px;"><canvas id="attCourse"></canvas></div></div></div></div>
</div>

<div class="row g-3">
  <div class="col-lg-7"><div class="card h-100"><div class="card-header"><i class="bi bi-file-earmark-text text-warning me-2"></i>Recent Assignments <a href="assignments.php" class="btn btn-sm btn-outline-secondary ms-auto">Manage</a></div>
    <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th>Title</th><th>Course</th><th>Due</th><th>Submissions</th></tr></thead><tbody>
      <?php foreach ($recentAssign as $a): ?><tr><td class="tiny fw-semibold"><?= e($a['title']) ?></td><td class="tiny"><?= e($a['code']) ?></td><td class="tiny"><?= fmtDateTime($a['due_date']) ?></td><td class="tiny"><?= (int)$a['subs'] ?> submitted &middot; <span class="<?= (int)$a['graded'] < (int)$a['subs'] ? 'text-warning fw-semibold' : 'text-success' ?>"><?= (int)$a['graded'] ?> graded</span></td></tr><?php endforeach; ?>
      <?php if (!$recentAssign): ?><tr><td colspan="4" class="text-center text-muted py-4 tiny">No assignments created yet.</td></tr><?php endif; ?>
    </tbody></table></div></div></div></div>
  <div class="col-lg-5">
    <div class="card mb-3"><div class="card-header"><i class="bi bi-journal-check text-warning me-2"></i>Recent Exams</div>
      <div class="card-body p-0"><ul class="list-clean">
        <?php foreach ($exams as $ex): ?><li><div class="d-flex justify-content-between align-items-center"><div><div class="fw-semibold tiny"><?= e($ex['title']) ?></div><div class="text-muted tiny"><?= e($ex['code']) ?> &middot; <?= fmtDate($ex['exam_date']) ?> &middot; <?= e($ex['exam_type']) ?></div></div><?= statusBadge($ex['result_status']) ?></div></li><?php endforeach; ?>
        <?php if (!$exams): ?><li class="text-center text-muted py-3 tiny">No exams scheduled.</li><?php endif; ?>
      </ul></div></div>
    <div class="card"><div class="card-header"><i class="bi bi-calendar-x text-warning me-2"></i>My Leave Applications <a href="leave.php" class="btn btn-sm btn-outline-secondary ms-auto">Apply</a></div>
      <div class="card-body p-0"><ul class="list-clean">
        <?php foreach ($leave as $l): ?><li><div class="d-flex justify-content-between align-items-center"><div><div class="fw-semibold tiny"><?= e($l['leave_type']) ?> Leave</div><div class="text-muted tiny"><?= fmtDate($l['from_date']) ?> → <?= fmtDate($l['to_date']) ?></div></div><?= statusBadge($l['status']) ?></div></li><?php endforeach; ?>
        <?php if (!$leave): ?><li class="text-center text-muted py-3 tiny">No leave applications.</li><?php endif; ?>
      </ul></div></div>
  </div>
</div>
<?php
$labels = json_encode(array_column($attStats, 'code'));
$pcts = json_encode(array_map(fn($a) => (int)$a['total'] > 0 ? round(100 * (int)$a['present'] / (int)$a['total'], 1) : 0, $attStats));
$js = '<script>(function(){var d=document.documentElement.getAttribute("data-theme")==="dark";var t=d?"#96A2B8":"#64748B";var g=d?"rgba(255,255,255,.08)":"rgba(15,35,70,.07)";var c=document.getElementById("attCourse");if(!c)return;new Chart(c,{type:"bar",data:{labels:' . $labels . ',datasets:[{label:"Attendance %",data:' . $pcts . ',backgroundColor:"rgba(30,142,78,.8)",borderRadius:7,maxBarThickness:42}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,max:100,ticks:{color:t,callback:function(v){return v+"%";}},grid:{color:g}},x:{ticks:{color:t},grid:{display:false}}}}});})();</script>';
panelClose($js);
?>
