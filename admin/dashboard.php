<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'dashboard');
$u = currentUser();
$today = date('l, d M Y');

$totalStudents = (int)(dbOne($conn, "SELECT COUNT(*) c FROM students")['c'] ?? 0);
$totalFaculty  = (int)(dbOne($conn, "SELECT COUNT(*) c FROM faculty")['c'] ?? 0);
$totalCourses  = (int)(dbOne($conn, "SELECT COUNT(*) c FROM courses")['c'] ?? 0);
$totalDepts    = (int)(dbOne($conn, "SELECT COUNT(*) c FROM departments")['c'] ?? 0);
$totalLibraryStaff = (int)(dbOne($conn, "SELECT COUNT(*) c FROM users WHERE role='library'")['c'] ?? 0);
$totalTransportStaff = (int)(dbOne($conn, "SELECT COUNT(*) c FROM users WHERE role='transport'")['c'] ?? 0);

$feesPaid = (float)(dbOne($conn, "SELECT COALESCE(SUM(amount),0) s FROM fees WHERE status='Paid'")['s'] ?? 0);
$feesDue  = (float)(dbOne($conn, "SELECT COALESCE(SUM(amount),0) s FROM fees WHERE status <> 'Paid'")['s'] ?? 0);
$tfPaid = (float)(dbOne($conn, "SELECT COALESCE(SUM(amount),0) s FROM transport_fees WHERE status='Paid'")['s'] ?? 0);
$tfDue  = (float)(dbOne($conn, "SELECT COALESCE(SUM(amount),0) s FROM transport_fees WHERE status='Pending'")['s'] ?? 0);

$totalBooks = (int)(dbOne($conn, "SELECT COALESCE(SUM(total_copies),0) s FROM books")['s'] ?? 0);
$issuedBooks = (int)(dbOne($conn, "SELECT COUNT(*) c FROM book_issues WHERE status IN ('Issued','Overdue')")['c'] ?? 0);
$totalBuses = (int)(dbOne($conn, "SELECT COUNT(*) c FROM buses")['c'] ?? 0);
$activeBuses = (int)(dbOne($conn, "SELECT COUNT(*) c FROM buses WHERE status='Active'")['c'] ?? 0);
$activePasses = (int)(dbOne($conn, "SELECT COUNT(*) c FROM bus_passes WHERE status='Active'")['c'] ?? 0);
$routesCount = (int)(dbOne($conn, "SELECT COUNT(*) c FROM routes")['c'] ?? 0);

$pendingLeave = (int)(dbOne($conn, "SELECT COUNT(*) c FROM leave_requests WHERE status='Pending'")['c'] ?? 0);
$pendingPass  = (int)(dbOne($conn, "SELECT COUNT(*) c FROM bus_pass_requests WHERE status='Pending'")['c'] ?? 0);
$pendingBookReq = (int)(dbOne($conn, "SELECT COUNT(*) c FROM book_requests WHERE status='Pending'")['c'] ?? 0);
$pendingResults = (int)(dbOne($conn, "SELECT COUNT(*) c FROM exams WHERE result_status='Submitted'")['c'] ?? 0);
$openComplaints = (int)(dbOne($conn, "SELECT COUNT(*) c FROM feedback_complaints WHERE status <> 'Resolved'")['c'] ?? 0);
$pendingBooksOverdue = (int)(dbOne($conn, "SELECT COUNT(*) c FROM book_issues WHERE status IN ('Issued','Overdue') AND due_date < CURDATE()")['c'] ?? 0);
$unpaidFines = (float)(dbOne($conn, "SELECT COALESCE(SUM(amount),0) s FROM fines WHERE paid=0")['s'] ?? 0);
$noticesCount = (int)(dbOne($conn, "SELECT COUNT(*) c FROM announcements WHERE is_active=1 AND (expires_at IS NULL OR expires_at >= CURDATE())")['c'] ?? 0);

$deptStats = dbAll($conn, "SELECT d.id, d.name, d.code,
    (SELECT COUNT(*) FROM students s WHERE s.department_id=d.id) students,
    (SELECT COUNT(*) FROM faculty f WHERE f.department_id=d.id) faculty,
    (SELECT COUNT(*) FROM courses c WHERE c.department_id=d.id) courses
    FROM departments d ORDER BY d.name");
$attByDept = dbAll($conn, "SELECT d.name, d.code, COUNT(a.id) total, SUM(a.status IN ('Present','Late')) present
    FROM departments d LEFT JOIN students s ON s.department_id=d.id LEFT JOIN attendance a ON a.student_id=s.id
    GROUP BY d.id, d.name, d.code ORDER BY d.name");
$attLabels = []; $attData = [];
foreach ($attByDept as $a) {
    $attLabels[] = $a['code'];
    $attData[] = (int)$a['total'] > 0 ? round(100 * (int)$a['present'] / (int)$a['total'], 1) : 0;
}

$mLbl = []; $mKeys = [];
for ($i = 5; $i >= 0; $i--) {
    $ts = strtotime("-$i months");
    $mKeys[] = date('Y-m', $ts);
    $mLbl[] = date('M Y', $ts);
}
$collegeM = array_fill_keys($mKeys, 0.0);
$transportM = array_fill_keys($mKeys, 0.0);
foreach (dbAll($conn, "SELECT DATE_FORMAT(paid_date,'%Y-%m') m, SUM(amount) s FROM fees WHERE status='Paid' AND paid_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH) GROUP BY m") as $r) {
    if (isset($collegeM[$r['m']])) $collegeM[$r['m']] = (float)$r['s'];
}
foreach (dbAll($conn, "SELECT DATE_FORMAT(paid_date,'%Y-%m') m, SUM(amount) s FROM transport_fees WHERE status='Paid' AND paid_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH) GROUP BY m") as $r) {
    if (isset($transportM[$r['m']])) $transportM[$r['m']] = (float)$r['s'];
}

$recentLogs = dbAll($conn, "SELECT l.*, u.name user_name FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.created_at DESC LIMIT 8");
$latestComplaints = dbAll($conn, "SELECT fc.*, u.name member_name FROM feedback_complaints fc JOIN users u ON u.id=fc.user_id ORDER BY FIELD(fc.status,'Open','In Progress','Resolved'), fc.created_at DESC LIMIT 5");
$upcomingExams = dbAll($conn, "SELECT e.*, c.name course_name, c.code FROM exams e JOIN courses c ON c.id=e.course_id WHERE e.exam_date >= CURDATE() ORDER BY e.exam_date ASC LIMIT 5");

panelOpen('Admin Dashboard', 'sidebar_admin.php', 'College-wide overview for ' . $today,
    '<a href="reports.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-bar-chart-line me-1"></i>Reports</a><a href="student_management.php" class="btn btn-sm btn-warning fw-semibold"><i class="bi bi-person-plus me-1"></i>Manage Students</a>');
?>
<?php if ($pendingLeave + $pendingPass + $pendingBookReq + $pendingResults + $openComplaints > 0): ?>
<div class="row g-2 mb-3">
  <?php if ($pendingLeave): ?><div class="col-6 col-md-3 col-xl-2"><a href="faculty_management.php?tab=leave" class="text-decoration-none"><div class="mini-stat border-start border-4 border-warning"><div class="l">Leave Requests</div><div class="v text-warning"><?= $pendingLeave ?></div><div class="tiny text-muted">Pending approval</div></div></a></div><?php endif; ?>
  <?php if ($pendingPass): ?><div class="col-6 col-md-3 col-xl-2"><a href="transport_overview.php?focus=requests" class="text-decoration-none"><div class="mini-stat border-start border-4 border-warning"><div class="l">Bus Pass Requests</div><div class="v text-warning"><?= $pendingPass ?></div><div class="tiny text-muted">Awaiting transport office</div></div></a></div><?php endif; ?>
  <?php if ($pendingBookReq): ?><div class="col-6 col-md-3 col-xl-2"><a href="library_overview.php?focus=requests" class="text-decoration-none"><div class="mini-stat border-start border-4 border-warning"><div class="l">Book Requests</div><div class="v text-warning"><?= $pendingBookReq ?></div><div class="tiny text-muted">Awaiting library</div></div></a></div><?php endif; ?>
  <?php if ($pendingResults): ?><div class="col-6 col-md-3 col-xl-2"><a href="exam_management.php?status=Submitted" class="text-decoration-none"><div class="mini-stat border-start border-4 border-info"><div class="l">Results to Approve</div><div class="v text-info"><?= $pendingResults ?></div><div class="tiny text-muted">Submitted by faculty</div></div></a></div><?php endif; ?>
  <?php if ($openComplaints): ?><div class="col-6 col-md-3 col-xl-2"><a href="feedback.php" class="text-decoration-none"><div class="mini-stat border-start border-4 border-danger"><div class="l">Open Complaints</div><div class="v text-danger"><?= $openComplaints ?></div><div class="tiny text-muted">Need response</div></div></a></div><?php endif; ?>
  <?php if ($pendingBooksOverdue): ?><div class="col-6 col-md-3 col-xl-2"><a href="library_overview.php?focus=overdue" class="text-decoration-none"><div class="mini-stat border-start border-4 border-danger"><div class="l">Overdue Books</div><div class="v text-danger"><?= $pendingBooksOverdue ?></div><div class="tiny text-muted">Fines <?= inr($unpaidFines) ?> unpaid</div></div></a></div><?php endif; ?>
</div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('blue', 'bi-people', (string)$totalStudents, 'Students', $totalDepts . ' departments') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('green', 'bi-person-badge', (string)$totalFaculty, 'Faculty', $totalCourses . ' courses') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('orange', 'bi-cash-coin', inr($feesPaid), 'College Fees Collected', inr($feesDue) . ' pending') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('teal', 'bi-bus-front', inr($tfPaid), 'Transport Fees', inr($tfDue) . ' pending') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('purple', 'bi-book', $issuedBooks . ' / ' . $totalBooks, 'Books Issued / Copies', $pendingBookReq . ' request(s) pending') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('red', 'bi-ticket-perforated', (string)$activePasses, 'Active Bus Passes', $activeBuses . ' active of ' . $totalBuses . ' buses') ?></div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-8">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-bar-chart text-warning me-2"></i>Fee Collection — Last 6 Months</div>
      <div class="card-body"><div class="chart-box" style="height:280px;"><canvas id="revChart"></canvas></div></div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-pie-chart text-warning me-2"></i>Students by Department</div>
      <div class="card-body"><div class="chart-box" style="height:280px;"><canvas id="deptChart"></canvas></div></div>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-building text-warning me-2"></i>Departments <a href="academic_management.php" class="btn btn-sm btn-outline-secondary ms-auto">Manage</a></div>
      <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Department</th><th>Students</th><th>Faculty</th><th>Courses</th></tr></thead>
        <tbody>
        <?php foreach ($deptStats as $d): ?>
          <tr><td><div class="fw-semibold tiny"><?= e($d['name']) ?></div><div class="text-muted" style="font-size:.72rem;"><?= e($d['code']) ?></div></td><td><span class="badge bg-primary"><?= (int)$d['students'] ?></span></td><td><span class="badge bg-success"><?= (int)$d['faculty'] ?></span></td><td><span class="badge bg-secondary"><?= (int)$d['courses'] ?></span></td></tr>
        <?php endforeach; ?>
        <?php if (!$deptStats): ?><tr><td colspan="4" class="text-center text-muted py-3">No departments yet.</td></tr><?php endif; ?>
        </tbody>
      </table></div></div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-person-check text-warning me-2"></i>Attendance Rate by Department <a href="attendance_overview.php" class="btn btn-sm btn-outline-secondary ms-auto">Details</a></div>
      <div class="card-body"><div class="chart-box" style="height:250px;"><canvas id="attChart"></canvas></div></div>
    </div>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-clock-history text-warning me-2"></i>Recent Activity <a href="activity_logs.php" class="btn btn-sm btn-outline-secondary ms-auto">All Logs</a></div>
      <div class="card-body p-0"><ul class="list-clean">
        <?php foreach ($recentLogs as $l): ?>
          <li><div class="d-flex justify-content-between align-items-start gap-2"><div><div class="fw-semibold tiny"><?= e($l['action']) ?> <span class="badge bg-secondary"><?= e($l['module'] ?: '—') ?></span></div><div class="text-muted tiny"><?= e($l['details'] ?: '') ?></div></div><div class="text-end tiny text-muted text-nowrap"><?= e($l['user_name'] ?? 'System') ?><div style="font-size:.7rem;"><?= fmtDateTime($l['created_at']) ?></div></div></div></li>
        <?php endforeach; ?>
        <?php if (!$recentLogs): ?><li class="text-center text-muted py-3 tiny">No activity recorded yet.</li><?php endif; ?>
      </ul></div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-chat-square-text text-warning me-2"></i>Latest Complaints <a href="feedback.php" class="btn btn-sm btn-outline-secondary ms-auto">View</a></div>
      <div class="card-body p-0"><ul class="list-clean">
        <?php foreach ($latestComplaints as $c): ?>
          <li><div class="d-flex justify-content-between align-items-start gap-2"><div><div class="fw-semibold tiny"><?= e(mb_strimwidth($c['subject'], 0, 42, '...')) ?></div><div class="text-muted tiny"><?= e($c['member_name']) ?> &middot; <?= e($c['category']) ?></div></div><?= statusBadge($c['status']) ?></div></li>
        <?php endforeach; ?>
        <?php if (!$latestComplaints): ?><li class="text-center text-muted py-3 tiny">No complaints received.</li><?php endif; ?>
      </ul></div>
    </div>
  </div>
  <div class="col-lg-3">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-calendar-event text-warning me-2"></i>Upcoming Exams</div>
      <div class="card-body p-0"><ul class="list-clean">
        <?php foreach ($upcomingExams as $ex): ?>
          <li><div class="fw-semibold tiny"><?= e($ex['title']) ?></div><div class="text-muted tiny"><?= e($ex['code']) ?> &middot; <?= fmtDate($ex['exam_date']) ?> &middot; <?= e($ex['exam_type']) ?></div></li>
        <?php endforeach; ?>
        <?php if (!$upcomingExams): ?><li class="text-center text-muted py-3 tiny">No upcoming exams.</li><?php endif; ?>
      </ul></div>
      <div class="card-footer d-flex justify-content-between tiny"><span>Notices live: <strong><?= $noticesCount ?></strong></span><span>Staff: <strong><?= $totalLibraryStaff + $totalTransportStaff ?></strong></span></div>
    </div>
  </div>
</div>
<?php
$js = '<script>(function(){'
    . 'var d=document.documentElement.getAttribute("data-theme")==="dark";'
    . 'var t=d?"#96A2B8":"#64748B", g=d?"rgba(255,255,255,.08)":"rgba(15,35,70,.07)";'
    . 'var rev=document.getElementById("revChart"); if(rev){new Chart(rev,{type:"bar",data:{labels:' . json_encode($mLbl) . ',datasets:[{label:"College Fees",data:' . json_encode(array_values($collegeM)) . ',backgroundColor:"rgba(26,60,110,.85)",borderRadius:6,maxBarThickness:34},{label:"Transport Fees",data:' . json_encode(array_values($transportM)) . ',backgroundColor:"rgba(232,144,58,.85)",borderRadius:6,maxBarThickness:34}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:"bottom",labels:{color:t,boxWidth:12,font:{size:11}}}},scales:{y:{beginAtZero:true,ticks:{color:t,callback:function(v){return "₹"+v;}},grid:{color:g}},x:{ticks:{color:t},grid:{display:false}}}}});}'
    . 'var dc=document.getElementById("deptChart"); if(dc){new Chart(dc,{type:"doughnut",data:{labels:' . json_encode(array_column($deptStats, 'name')) . ',datasets:[{data:' . json_encode(array_map('intval', array_column($deptStats, 'students'))) . ',backgroundColor:["#1A3C6E","#1E8E4E","#E8903A","#7C5CE0","#1CA6B4","#DC3545"],borderWidth:2,borderColor:d?"#172233":"#fff"}]},options:{responsive:true,maintainAspectRatio:false,cutout:"62%",plugins:{legend:{position:"bottom",labels:{color:t,boxWidth:10,font:{size:11}}}}}});}'
    . 'var ac=document.getElementById("attChart"); if(ac){new Chart(ac,{type:"bar",data:{labels:' . json_encode($attLabels) . ',datasets:[{label:"Attendance %",data:' . json_encode($attData) . ',backgroundColor:"rgba(30,142,78,.8)",borderRadius:7,maxBarThickness:40}]},options:{responsive:true,maintainAspectRatio:false,indexAxis:"y",plugins:{legend:{display:false}},scales:{x:{beginAtZero:true,max:100,ticks:{color:t,callback:function(v){return v+"%";}},grid:{color:g}},y:{ticks:{color:t},grid:{display:false}}}}});}'
    . '})();</script>';
panelClose($js);
?>
