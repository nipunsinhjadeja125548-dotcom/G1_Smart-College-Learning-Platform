<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'reports');
$u = currentUser();

$deptCount = (int)(dbOne($conn, "SELECT COUNT(*) c FROM departments")['c'] ?? 0);
$studentsTotal = (int)(dbOne($conn, "SELECT COUNT(*) c FROM students")['c'] ?? 0);
$facultyTotal = (int)(dbOne($conn, "SELECT COUNT(*) c FROM faculty")['c'] ?? 0);
$coursesTotal = (int)(dbOne($conn, "SELECT COUNT(*) c FROM courses")['c'] ?? 0);
$att = dbOne($conn, "SELECT COUNT(*) total, COALESCE(SUM(status IN ('Present','Late')),0) attended FROM attendance");
$attPct = (int)($att['total'] ?? 0) > 0 ? round(100 * (int)$att['attended'] / (int)$att['total'], 1) : 0;
$feesPaid = (float)(dbOne($conn, "SELECT COALESCE(SUM(amount),0) s FROM fees WHERE status='Paid'")['s'] ?? 0);
$feesDue = (float)(dbOne($conn, "SELECT COALESCE(SUM(amount),0) s FROM fees WHERE status<>'Paid'")['s'] ?? 0);
$tfPaid = (float)(dbOne($conn, "SELECT COALESCE(SUM(amount),0) s FROM transport_fees WHERE status='Paid'")['s'] ?? 0);
$tfDue = (float)(dbOne($conn, "SELECT COALESCE(SUM(amount),0) s FROM transport_fees WHERE status='Pending'")['s'] ?? 0);
$booksIssued = (int)(dbOne($conn, "SELECT COUNT(*) c FROM book_issues WHERE status IN ('Issued','Overdue')")['c'] ?? 0);
$booksReturned = (int)(dbOne($conn, "SELECT COUNT(*) c FROM book_issues WHERE status='Returned'")['c'] ?? 0);
$fineCollected = (float)(dbOne($conn, "SELECT COALESCE(SUM(amount),0) s FROM fines WHERE paid=1")['s'] ?? 0);
$activePasses = (int)(dbOne($conn, "SELECT COUNT(*) c FROM bus_passes WHERE status='Active'")['c'] ?? 0);

$deptStats = dbAll($conn, "SELECT d.id, d.name, d.code,
    (SELECT COUNT(*) FROM students s WHERE s.department_id=d.id) students,
    (SELECT COUNT(*) FROM faculty f WHERE f.department_id=d.id) faculty,
    (SELECT COUNT(*) FROM courses c WHERE c.department_id=d.id) courses
    FROM departments d ORDER BY students DESC, d.name");
$attDept = dbAll($conn, "SELECT d.name, d.code, COUNT(a.id) total, COALESCE(SUM(a.status IN ('Present','Late')),0) present
    FROM departments d LEFT JOIN students s ON s.department_id=d.id LEFT JOIN attendance a ON a.student_id=s.id
    GROUP BY d.id, d.name, d.code ORDER BY d.name");
$attLabels = []; $attValues = [];
foreach ($attDept as $a) { $attLabels[] = $a['code'] ?: $a['name']; $attValues[] = (int)$a['total'] > 0 ? round(100 * (int)$a['present'] / (int)$a['total'], 1) : 0; }

$mLbl = []; $mKeys = [];
for ($i = 5; $i >= 0; $i--) { $ts = strtotime("-$i months"); $mKeys[] = date('Y-m', $ts); $mLbl[] = date('M Y', $ts); }
$collegeM = array_fill_keys($mKeys, 0.0); $transportM = array_fill_keys($mKeys, 0.0);
foreach (dbAll($conn, "SELECT DATE_FORMAT(paid_date,'%Y-%m') m, SUM(amount) s FROM fees WHERE status='Paid' AND paid_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH) GROUP BY m") as $r) if (isset($collegeM[$r['m']])) $collegeM[$r['m']] = (float)$r['s'];
foreach (dbAll($conn, "SELECT DATE_FORMAT(paid_date,'%Y-%m') m, SUM(amount) s FROM transport_fees WHERE status='Paid' AND paid_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH) GROUP BY m") as $r) if (isset($transportM[$r['m']])) $transportM[$r['m']] = (float)$r['s'];

$coursePerf = dbAll($conn, "SELECT c.name, c.code, COUNT(DISTINCT e.id) exams, COUNT(g.id) marks, ROUND(AVG(100*g.marks_obtained/e.max_marks),1) avg_pct,
    ROUND(100*SUM(g.marks_obtained >= e.max_marks*0.4)/NULLIF(COUNT(g.id),0),1) pass_pct
    FROM courses c JOIN exams e ON e.course_id=c.id JOIN grades g ON g.exam_id=e.id AND g.marks_obtained IS NOT NULL
    GROUP BY c.id, c.name, c.code ORDER BY avg_pct DESC LIMIT 10");

$libCats = dbAll($conn, "SELECT c.name, COUNT(bi.id) issues FROM book_categories c LEFT JOIN books b ON b.category_id=c.id LEFT JOIN book_issues bi ON bi.book_id=b.id GROUP BY c.id, c.name ORDER BY issues DESC");
$routeRiders = dbAll($conn, "SELECT r.route_name, COUNT(bp.id) riders, r.fee FROM routes r LEFT JOIN bus_passes bp ON bp.route_id=r.id AND bp.status='Active' GROUP BY r.id, r.route_name, r.fee ORDER BY riders DESC");

$deptEnrollRows = dbAll($conn, "SELECT d.name dept, d.code, COUNT(DISTINCT s.id) students, COUNT(DISTINCT e.course_id) enrolled_courses, COUNT(DISTINCT t.id) timetable_slots
    FROM departments d LEFT JOIN students s ON s.department_id=d.id LEFT JOIN enrollments e ON e.student_id=s.id LEFT JOIN courses c ON c.department_id=d.id LEFT JOIN timetable t ON t.course_id=c.id
    GROUP BY d.id, d.name, d.code ORDER BY d.name");

$export = get('export');
if ($export === 'students') {
    $rows = dbAll($conn, "SELECT s.enrollment_no, u.name, u.email, d.name dept, s.semester, s.batch_year, s.gender, u.is_active, (SELECT COUNT(*) FROM enrollments e WHERE e.student_id=s.id) courses, (SELECT ROUND(100*SUM(a.status IN ('Present','Late'))/NULLIF(COUNT(*),0),1) FROM attendance a WHERE a.student_id=s.id) att FROM students s JOIN users u ON u.id=s.user_id JOIN departments d ON d.id=s.department_id ORDER BY d.name, u.name");
    $out = []; foreach ($rows as $r) $out[] = [$r['enrollment_no'], $r['name'], $r['email'], $r['dept'], 'Sem ' . $r['semester'], $r['batch_year'], $r['gender'], (int)$r['is_active'] ? 'Active' : 'Blocked', $r['courses'], $r['att'] !== null ? $r['att'] . '%' : ''];
    downloadCsv('students_report_' . date('Ymd') . '.csv', ['Enrollment No', 'Name', 'Email', 'Department', 'Semester', 'Batch', 'Gender', 'Status', 'Courses', 'Attendance %'], $out);
}
if ($export === 'fees') {
    $rows = dbAll($conn, "SELECT u.name, s.enrollment_no, d.name dept, f.fee_type, f.academic_year, f.amount, f.due_date, f.status, f.paid_date, f.receipt_no FROM fees f JOIN students s ON s.id=f.student_id JOIN users u ON u.id=s.user_id JOIN departments d ON d.id=s.department_id ORDER BY d.name, u.name, f.due_date");
    $out = []; foreach ($rows as $r) $out[] = [$r['name'], $r['enrollment_no'], $r['dept'], $r['fee_type'], $r['academic_year'], $r['amount'], $r['due_date'], $r['status'], $r['paid_date'] ?? '', $r['receipt_no'] ?? ''];
    downloadCsv('fees_report_' . date('Ymd') . '.csv', ['Student', 'Enrollment No', 'Department', 'Fee Type', 'Academic Year', 'Amount', 'Due Date', 'Status', 'Paid Date', 'Receipt No'], $out);
}
if ($export === 'attendance') {
    $rows = dbAll($conn, "SELECT u.name, s.enrollment_no, d.name dept, s.semester, COUNT(a.id) total, SUM(a.status IN ('Present','Late')) present, SUM(a.status='Absent') absent, ROUND(100*SUM(a.status IN ('Present','Late'))/NULLIF(COUNT(a.id),0),1) pct
        FROM students s JOIN users u ON u.id=s.user_id JOIN departments d ON d.id=s.department_id LEFT JOIN attendance a ON a.student_id=s.id
        GROUP BY s.id, u.name, s.enrollment_no, d.name, s.semester ORDER BY d.name, pct ASC");
    $out = []; foreach ($rows as $r) $out[] = [$r['name'], $r['enrollment_no'], $r['dept'], 'Sem ' . $r['semester'], $r['total'], $r['present'] ?? 0, $r['absent'] ?? 0, $r['pct'] !== null ? $r['pct'] . '%' : ''];
    downloadCsv('attendance_report_' . date('Ymd') . '.csv', ['Student', 'Enrollment No', 'Department', 'Semester', 'Total Classes', 'Present', 'Absent', 'Attendance %'], $out);
}
if ($export === 'performance') {
    $out = []; foreach ($coursePerf as $c) $out[] = [$c['code'], $c['name'], $c['exams'], $c['marks'], $c['avg_pct'], $c['pass_pct']];
    downloadCsv('exam_performance_' . date('Ymd') . '.csv', ['Course Code', 'Course', 'Exams', 'Marks Entered', 'Average %', 'Pass %'], $out);
}

$yearLabel = ACADEMIC_YEAR;
panelOpen('Reports & Analytics', 'sidebar_admin.php', 'Institution-wide performance dashboards and downloadable CSV reports for ' . $yearLabel,
    '<div class="dropdown"><button class="btn btn-sm btn-outline-success dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-filetype-csv me-1"></i>Download CSV</button><ul class="dropdown-menu dropdown-menu-end"><li><a class="dropdown-item" href="?export=students"><i class="bi bi-people me-2"></i>Student Master Report</a></li><li><a class="dropdown-item" href="?export=attendance"><i class="bi bi-person-check me-2"></i>Attendance Report</a></li><li><a class="dropdown-item" href="?export=fees"><i class="bi bi-cash-coin me-2"></i>Fee Collection Report</a></li><li><a class="dropdown-item" href="?export=performance"><i class="bi bi-journal-check me-2"></i>Exam Performance Report</a></li></ul></div><button class="btn btn-sm btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>');
?>
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('blue', 'bi-people', (string)$studentsTotal, 'Students', $deptCount . ' departments') ?></div>
  <div class="col-6 col-md-3 col-xl-1"><?= statCard('green', 'bi-person-badge', (string)$facultyTotal, 'Faculty', $coursesTotal . ' courses') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard($attPct >= 75 ? 'teal' : 'orange', 'bi-person-check', $attPct . '%', 'Attendance', (int)($att['total'] ?? 0) . ' records') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('orange', 'bi-cash-coin', inr($feesPaid), 'Fees Collected', inr($feesDue) . ' outstanding') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('purple', 'bi-book', $booksIssued . ' / ' . $booksReturned, 'Library On Loan / Returned', inr($fineCollected) . ' fines collected') ?></div>
  <div class="col-6 col-md-3 col-xl-1"><?= statCard('red', 'bi-bus-front', (string)$activePasses, 'Active Passes', inr($tfPaid) . ' collected') ?></div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-7">
    <div class="card h-100"><div class="card-header"><i class="bi bi-graph-up-arrow text-warning me-2"></i>Fee Collection Trend — Last 6 Months</div>
      <div class="card-body"><div class="chart-box" style="height:280px;"><canvas id="repRev"></canvas></div></div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card h-100"><div class="card-header"><i class="bi bi-pie-chart text-warning me-2"></i>Student Strength by Department</div>
      <div class="card-body"><div class="chart-box" style="height:280px;"><canvas id="repDept"></canvas></div></div>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-header"><i class="bi bi-person-check text-warning me-2"></i>Attendance Rate by Department</div>
      <div class="card-body"><div class="chart-box" style="height:280px;"><canvas id="repAtt"></canvas></div></div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="card h-100"><div class="card-header"><i class="bi bi-journal-check text-warning me-2"></i>Exam Performance by Course</div>
      <div class="card-body p-0"><div class="table-responsive" style="max-height:320px;overflow-y:auto;"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Course</th><th>Exams</th><th>Marks Entered</th><th>Avg Score</th><th>Pass Rate</th></tr></thead>
        <tbody>
        <?php foreach ($coursePerf as $c): ?>
          <tr><td class="tiny"><div class="fw-semibold"><?= e($c['name']) ?></div><span class="badge bg-success"><?= e($c['code']) ?></span></td><td class="tiny"><?= (int)$c['exams'] ?></td><td class="tiny"><?= (int)$c['marks'] ?></td><td class="tiny fw-semibold"><?= $c['avg_pct'] !== null ? (float)$c['avg_pct'] . '%' : '—' ?></td><td><?= $c['pass_pct'] !== null ? '<span class="badge bg-' . ((float)$c['pass_pct'] >= 80 ? 'success' : ((float)$c['pass_pct'] >= 50 ? 'warning text-dark' : 'danger')) . '">' . (float)$c['pass_pct'] . '%</span>' : '<span class="tiny text-muted">—</span>' ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$coursePerf): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-journal-check"></i>No exam marks entered yet.</div></td></tr><?php endif; ?>
        </tbody>
      </table></div></div>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-5">
    <div class="card h-100"><div class="card-header"><i class="bi bi-book text-warning me-2"></i>Library Circulation by Category</div>
      <div class="card-body"><div class="chart-box" style="height:260px;"><canvas id="repLib"></canvas></div></div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="card h-100"><div class="card-header"><i class="bi bi-bus-front text-warning me-2"></i>Active Bus Passes by Route</div>
      <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Route</th><th>Route Fee</th><th>Active Passes (Riders)</th><th>Share</th></tr></thead>
        <tbody>
        <?php $maxRiders = max(1, ...array_map(fn($r) => (int)$r['riders'], $routeRiders ?: [['riders' => 1]])); foreach ($routeRiders as $r): ?>
          <tr><td class="tiny fw-semibold"><?= e($r['route_name']) ?></td><td class="tiny"><?= inr($r['fee']) ?></td><td><span class="badge bg-info text-dark"><?= (int)$r['riders'] ?></span></td><td style="min-width:140px;"><div class="progress" style="height:8px;"><div class="progress-bar bg-info" style="width:<?= round(100 * (int)$r['riders'] / $maxRiders) ?>%"></div></div></td></tr>
        <?php endforeach; ?>
        <?php if (!$routeRiders): ?><tr><td colspan="4"><div class="empty-state"><i class="bi bi-bus-front"></i>No routes configured.</div></td></tr><?php endif; ?>
        </tbody>
      </table></div></div>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header"><i class="bi bi-buildings text-warning me-2"></i>Department Scorecard</div>
  <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Department</th><th>Code</th><th>Students</th><th>Faculty</th><th>Courses</th><th>Student–Faculty Ratio</th><th>Enrolled Courses</th><th>Timetable Slots</th></tr></thead>
    <tbody>
    <?php foreach ($deptEnrollRows as $d): ?>
      <tr>
        <td class="tiny fw-semibold"><?= e($d['dept']) ?></td>
        <td><span class="badge bg-primary"><?= e($d['code']) ?></span></td>
        <td><?= (int)$d['students'] ?></td>
        <td><?= (int)array_sum(array_map(fn($x) => $x['code'] === $d['code'] ? (int)$x['faculty'] : 0, $deptStats)) ?></td>
        <td><?= (int)array_sum(array_map(fn($x) => $x['code'] === $d['code'] ? (int)$x['courses'] : 0, $deptStats)) ?></td>
        <td class="tiny"><?php $fac = (int)array_sum(array_map(fn($x) => $x['code'] === $d['code'] ? (int)$x['faculty'] : 0, $deptStats)); echo $fac > 0 ? round((int)$d['students'] / $fac, 1) . ' : 1' : '—'; ?></td>
        <td><?= (int)$d['enrolled_courses'] ?></td>
        <td><?= (int)$d['timetable_slots'] ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$deptEnrollRows): ?><tr><td colspan="8"><div class="empty-state"><i class="bi bi-buildings"></i>No departments configured.</div></td></tr><?php endif; ?>
    </tbody>
  </table></div></div>
</div>
<?php
$js = '<script>(function(){'
    . 'var d=document.documentElement.getAttribute("data-theme")==="dark";var t=d?"#96A2B8":"#64748B",g=d?"rgba(255,255,255,.08)":"rgba(15,35,70,.07)";'
    . 'var rv=document.getElementById("repRev");if(rv){new Chart(rv,{type:"line",data:{labels:' . json_encode($mLbl) . ',datasets:[{label:"College Fees",data:' . json_encode(array_values($collegeM)) . ',borderColor:"#1A3C6E",backgroundColor:"rgba(26,60,110,.12)",fill:true,tension:.35,pointRadius:3,borderWidth:2},{label:"Transport Fees",data:' . json_encode(array_values($transportM)) . ',borderColor:"#E8903A",backgroundColor:"rgba(232,144,58,.12)",fill:true,tension:.35,pointRadius:3,borderWidth:2}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:"bottom",labels:{color:t,boxWidth:12,font:{size:11}}}},scales:{y:{beginAtZero:true,ticks:{color:t,callback:function(v){return "₹"+v;}},grid:{color:g}},x:{ticks:{color:t},grid:{display:false}}}}});}'
    . 'var dp=document.getElementById("repDept");if(dp){new Chart(dp,{type:"doughnut",data:{labels:' . json_encode(array_column($deptStats, 'name')) . ',datasets:[{data:' . json_encode(array_map('intval', array_column($deptStats, 'students'))) . ',backgroundColor:["#1A3C6E","#1E8E4E","#E8903A","#7C5CE0","#1CA6B4","#DC3545","#6C757D","#0D6EFD"],borderWidth:2,borderColor:d?"#172233":"#fff"}]},options:{responsive:true,maintainAspectRatio:false,cutout:"60%",plugins:{legend:{position:"bottom",labels:{color:t,boxWidth:10,font:{size:10}}}}}});}'
    . 'var at=document.getElementById("repAtt");if(at){new Chart(at,{type:"bar",data:{labels:' . json_encode($attLabels) . ',datasets:[{label:"Attendance %",data:' . json_encode($attValues) . ',backgroundColor:["#1E8E4E","#1CA6B4","#1A3C6E","#E8903A","#7C5CE0","#DC3545"],borderRadius:5,maxBarThickness:38}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,max:100,ticks:{color:t,callback:function(v){return v+"%";}},grid:{color:g}},x:{ticks:{color:t},grid:{display:false}}}}});}'
    . 'var lb=document.getElementById("repLib");if(lb){new Chart(lb,{type:"bar",data:{labels:' . json_encode(array_column($libCats, 'name')) . ',datasets:[{label:"Times Issued",data:' . json_encode(array_map('intval', array_column($libCats, 'issues'))) . ',backgroundColor:"rgba(124,92,224,.8)",borderRadius:5,maxBarThickness:26}]},options:{responsive:true,maintainAspectRatio:false,indexAxis:"y",plugins:{legend:{display:false}},scales:{x:{beginAtZero:true,ticks:{color:t,precision:0},grid:{color:g}},y:{ticks:{color:t,font:{size:10}},grid:{display:false}}}}});}'
    . '})();</script>';
panelClose($js);
?>
