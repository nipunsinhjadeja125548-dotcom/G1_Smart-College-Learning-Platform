<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'attendance_overview');
$departments = dbAll($conn, "SELECT id, name, code FROM departments ORDER BY name");
$deptFilter = (int)get('dept');

$overall = dbOne($conn, "SELECT COUNT(*) total, COALESCE(SUM(status='Present'),0) present, COALESCE(SUM(status='Absent'),0) absent, COALESCE(SUM(status='Late'),0) late FROM attendance");
$total = (int)($overall['total'] ?? 0);
$present = (int)($overall['present'] ?? 0);
$late = (int)($overall['late'] ?? 0);
$absent = (int)($overall['absent'] ?? 0);
$attended = $present + $late;
$overallPct = $total > 0 ? 100 * $attended / $total : 0;

$deptWhere = $deptFilter > 0 ? "WHERE d.id=?" : "";
$deptTypes = $deptFilter > 0 ? 'i' : '';
$deptParams = $deptFilter > 0 ? [$deptFilter] : [];
$deptStats = dbAll($conn, "SELECT d.id, d.name, d.code,
    (SELECT COUNT(*) FROM students s WHERE s.department_id=d.id) students,
    COUNT(a.id) sessions, COALESCE(SUM(a.status IN ('Present','Late')),0) present, COALESCE(SUM(a.status='Absent'),0) absent, COALESCE(SUM(a.status='Late'),0) late
    FROM departments d LEFT JOIN students s ON s.department_id=d.id LEFT JOIN attendance a ON a.student_id=s.id
    $deptWhere GROUP BY d.id, d.name, d.code ORDER BY d.name", $deptTypes, $deptParams);

$courseStats = dbAll($conn, "SELECT c.id, c.name, c.code, c.semester, d.name dept_name, d.id dept_id,
    (SELECT u.name FROM class_assignments ca JOIN faculty f ON f.id=ca.faculty_id JOIN users u ON u.id=f.user_id WHERE ca.course_id=c.id AND ca.academic_year=? LIMIT 1) faculty_name,
    COUNT(a.id) sessions, COUNT(DISTINCT a.student_id) attended_students,
    COALESCE(SUM(a.status IN ('Present','Late')),0) present, COALESCE(SUM(a.status='Absent'),0) absent
    FROM courses c JOIN departments d ON d.id=c.department_id LEFT JOIN attendance a ON a.course_id=c.id
    " . ($deptFilter > 0 ? "WHERE d.id=?" : "") . " GROUP BY c.id, c.name, c.code, c.semester, d.name, d.id ORDER BY d.name, c.semester, c.code", 'i' . $deptTypes, array_merge([ACADEMIC_YEAR], $deptParams));

$defWhere = "WHERE 1=1"; $defTypes = ''; $defParams = [];
if ($deptFilter > 0) { $defWhere .= " AND s.department_id=?"; $defTypes .= 'i'; $defParams[] = $deptFilter; }
$defaulters = dbAll($conn, "SELECT s.id, s.enrollment_no, s.semester, u.name, u.email, d.name dept_name, d.code dept_code,
    COUNT(a.id) total, SUM(a.status IN ('Present','Late')) attended, SUM(a.status='Absent') absent, SUM(a.status='Late') late,
    ROUND(100*SUM(a.status IN ('Present','Late'))/NULLIF(COUNT(a.id),0),1) pct
    FROM students s JOIN users u ON u.id=s.user_id JOIN departments d ON d.id=s.department_id JOIN attendance a ON a.student_id=s.id
    $defWhere GROUP BY s.id, s.enrollment_no, s.semester, u.name, u.email, d.name, d.code
    HAVING COUNT(a.id) > 0 AND (100*SUM(a.status IN ('Present','Late'))/COUNT(a.id)) < 75
    ORDER BY pct ASC, u.name", $defTypes, $defParams);

$byDay = dbAll($conn, "SELECT DATE_FORMAT(date,'%d %b') lbl, date, COUNT(*) total, ROUND(100*SUM(status IN ('Present','Late'))/COUNT(*),1) pct FROM attendance GROUP BY date ORDER BY date DESC LIMIT 8");
$byDay = array_reverse($byDay);
$sessionCount = (int)(dbOne($conn, "SELECT COUNT(DISTINCT CONCAT(course_id,'|',date)) c FROM attendance")['c'] ?? 0);
$coursesWithAttendance = (int)(dbOne($conn, "SELECT COUNT(DISTINCT course_id) c FROM attendance")['c'] ?? 0);
$atRisk = count($defaulters);
$perfect = (int)(dbOne($conn, "SELECT COUNT(*) c FROM (SELECT student_id FROM attendance GROUP BY student_id HAVING COUNT(*)>0 AND SUM(status IN ('Present','Late'))=COUNT(*)) x")['c'] ?? 0);

if (get('export') === 'csv') {
    $out = [];
    foreach ($defaulters as $d) $out[] = [$d['enrollment_no'], $d['name'], $d['email'], $d['dept_name'], 'Sem ' . $d['semester'], $d['total'], $d['attended'], $d['absent'], $d['late'], $d['pct'] . '%'];
    downloadCsv('attendance_defaulters_' . date('Ymd') . '.csv', ['Enrollment No', 'Student', 'Email', 'Department', 'Semester', 'Total Classes', 'Attended', 'Absent', 'Late', 'Attendance %'], $out);
}

panelOpen('Attendance Overview', 'sidebar_admin.php', 'Institution-wide attendance analytics, course sessions and low-attendance students',
    '<a href="?export=csv&dept=' . $deptFilter . '" class="btn btn-sm btn-outline-success"><i class="bi bi-filetype-csv me-1"></i>Export Defaulters</a><button class="btn btn-sm btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>');
?>
<div class="card mb-3 no-print"><div class="card-body py-3">
  <form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
    <label class="form-label mb-0 tiny text-muted">Department</label>
    <select name="dept" class="form-select form-select-sm" style="max-width:230px;" onchange="this.form.submit()"><option value="">All Departments</option><?= options($departments, 'id', 'name', $deptFilter) ?></select>
    <button class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>Apply</button>
    <?php if ($deptFilter): ?><a href="attendance_overview.php" class="btn btn-sm btn-outline-secondary">Reset</a><?php endif; ?>
    <span class="badge bg-secondary ms-auto">Min. requirement: 75%</span>
  </form>
</div></div>

<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><?= statCard($overallPct >= 75 ? 'green' : 'orange', 'bi-person-check', number_format($overallPct, 1) . '%', 'Overall Attendance', $attended . ' of ' . $total . ' records') ?></div>
  <div class="col-6 col-md-3"><?= statCard('blue', 'bi-journal-check', (string)$sessionCount, 'Class Sessions', $coursesWithAttendance . ' course(s) with attendance') ?></div>
  <div class="col-6 col-md-3"><?= statCard('teal', 'bi-check2-circle', (string)$perfect, 'Students with 100%', 'Present in every class') ?></div>
  <div class="col-6 col-md-3"><?= statCard('red', 'bi-exclamation-triangle', (string)$atRisk, 'Students Below 75%', 'Need follow-up') ?></div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-5">
    <div class="card h-100"><div class="card-header"><i class="bi bi-pie-chart text-warning me-2"></i>Overall Breakdown</div>
      <div class="card-body">
        <div class="d-flex justify-content-between tiny mb-1"><span>Present</span><strong><?= $present ?> (<?= $total > 0 ? number_format(100 * $present / $total, 1) : 0 ?>%)</strong></div>
        <div class="progress mb-2" style="height:9px;"><div class="progress-bar bg-success" style="width:<?= $total > 0 ? 100 * $present / $total : 0 ?>%"></div></div>
        <div class="d-flex justify-content-between tiny mb-1"><span>Late (counted present)</span><strong><?= $late ?> (<?= $total > 0 ? number_format(100 * $late / $total, 1) : 0 ?>%)</strong></div>
        <div class="progress mb-2" style="height:9px;"><div class="progress-bar bg-warning" style="width:<?= $total > 0 ? 100 * $late / $total : 0 ?>%"></div></div>
        <div class="d-flex justify-content-between tiny mb-1"><span>Absent</span><strong><?= $absent ?> (<?= $total > 0 ? number_format(100 * $absent / $total, 1) : 0 ?>%)</strong></div>
        <div class="progress mb-3" style="height:9px;"><div class="progress-bar bg-danger" style="width:<?= $total > 0 ? 100 * $absent / $total : 0 ?>%"></div></div>
        <div class="chart-box" style="height:180px;"><canvas id="trendChart"></canvas></div>
      </div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="card h-100"><div class="card-header"><i class="bi bi-building text-warning me-2"></i>Department-wise Attendance</div>
      <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Department</th><th>Students</th><th>Records</th><th>Present</th><th>Absent</th><th style="min-width:170px;">Attendance</th></tr></thead>
        <tbody>
        <?php foreach ($deptStats as $d): $pct = (int)$d['sessions'] > 0 ? 100 * (int)$d['present'] / (int)$d['sessions'] : 0; ?>
          <tr>
            <td><div class="fw-semibold tiny"><?= e($d['name']) ?></div><div class="text-muted" style="font-size:.72rem;"><?= e($d['code']) ?></div></td>
            <td><?= (int)$d['students'] ?></td>
            <td class="tiny"><?= (int)$d['sessions'] ?></td>
            <td class="tiny text-success fw-semibold"><?= (int)$d['present'] ?></td>
            <td class="tiny text-danger"><?= (int)$d['absent'] ?></td>
            <td><?php if ((int)$d['sessions'] > 0): ?><div class="d-flex align-items-center gap-2"><?= attBadge($pct) ?><div class="att-bar flex-grow-1"><div class="att-bar-fill <?= $pct >= 75 ? '' : ($pct >= 60 ? 'warn' : 'danger') ?>" style="width:<?= min(100, $pct) ?>%"></div></div></div><?php else: ?><span class="tiny text-muted">No records</span><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div></div>
    </div>
  </div>
</div>

<div class="card mb-4">
  <div class="card-header"><i class="bi bi-journal-check text-warning me-2"></i>Course-wise Attendance <span class="badge bg-secondary ms-2"><?= count($courseStats) ?></span></div>
  <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Course</th><th>Department</th><th>Faculty</th><th>Sem</th><th>Students Marked</th><th>Records</th><th>Present</th><th>Absent</th><th style="min-width:160px;">Attendance</th></tr></thead>
    <tbody>
    <?php foreach ($courseStats as $c): $pct = (int)$c['sessions'] > 0 ? 100 * (int)$c['present'] / (int)$c['sessions'] : 0; ?>
      <tr>
        <td><div class="fw-semibold tiny"><?= e($c['name']) ?></div><span class="badge bg-success"><?= e($c['code']) ?></span></td>
        <td class="tiny"><?= e($c['dept_name']) ?></td>
        <td class="tiny"><?= e($c['faculty_name'] ?? 'Not assigned') ?></td>
        <td class="tiny"><?= (int)$c['semester'] ?></td>
        <td><?= (int)$c['attended_students'] ?></td>
        <td><?= (int)$c['sessions'] ?></td>
        <td class="text-success fw-semibold tiny"><?= (int)$c['present'] ?></td>
        <td class="text-danger tiny"><?= (int)$c['absent'] ?></td>
        <td><?php if ((int)$c['sessions'] > 0): ?><?= attBadge($pct) ?><?php else: ?><span class="tiny text-muted">No records</span><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$courseStats): ?><tr><td colspan="9" class="text-center text-muted py-4">No courses found.</td></tr><?php endif; ?>
    </tbody>
  </table></div></div>
</div>

<div class="card">
  <div class="card-header"><i class="bi bi-exclamation-triangle text-danger me-2"></i>Low Attendance Students (&lt; 75%) <span class="badge bg-danger ms-2"><?= $atRisk ?></span></div>
  <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Student</th><th>Enrollment No.</th><th>Department</th><th>Sem</th><th>Total</th><th>Attended</th><th>Absent</th><th>Late</th><th>Attendance</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($defaulters as $d): ?>
      <tr>
        <td><div class="fw-semibold tiny"><?= e($d['name']) ?></div><div class="text-muted" style="font-size:.72rem;"><?= e($d['email']) ?></div></td>
        <td><code><?= e($d['enrollment_no']) ?></code></td>
        <td class="tiny"><?= e($d['dept_name']) ?></td>
        <td><?= (int)$d['semester'] ?></td>
        <td><?= (int)$d['total'] ?></td>
        <td class="text-success fw-semibold"><?= (int)$d['attended'] ?></td>
        <td class="text-danger"><?= (int)$d['absent'] ?></td>
        <td class="text-warning"><?= (int)$d['late'] ?></td>
        <td><?= attBadge((float)$d['pct']) ?></td>
        <td><span class="badge bg-<?= (float)$d['pct'] >= 60 ? 'warning text-dark' : 'danger' ?>"><?= (float)$d['pct'] >= 60 ? 'Warning' : 'Critical' ?></span></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$defaulters): ?><tr><td colspan="10"><div class="empty-state"><i class="bi bi-check2-circle"></i>No students below the 75% attendance threshold. Great job!</div></td></tr><?php endif; ?>
    </tbody>
  </table></div></div>
</div>
<?php
$js = '<script>(function(){var d=document.documentElement.getAttribute("data-theme")==="dark";var t=d?"#96A2B8":"#64748B",g=d?"rgba(255,255,255,.08)":"rgba(15,35,70,.07)";var c=document.getElementById("trendChart");if(!c)return;new Chart(c,{type:"bar",data:{labels:' . json_encode(array_column($byDay, 'lbl')) . ',datasets:[{label:"Attendance %",data:' . json_encode(array_map(fn($x) => (float)$x['pct'], $byDay)) . ',backgroundColor:"rgba(26,60,110,.8)",borderRadius:6,maxBarThickness:28}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false},title:{display:true,text:"Recent Sessions Attendance %",color:t,font:{size:11,weight:"normal"}}},scales:{y:{beginAtZero:true,max:100,ticks:{color:t,callback:function(v){return v+"%";}},grid:{color:g}},x:{ticks:{color:t,font:{size:10}},grid:{display:false}}}}});})();</script>';
panelClose($js);
?>
