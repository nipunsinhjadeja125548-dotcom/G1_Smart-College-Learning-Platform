<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('faculty', 'timetable');
$u = currentUser();
$facId = currentFacultyId($conn, $u);

$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$slots = dbAll($conn, "SELECT t.*, c.name course_name, c.code, c.semester, c.credits, d.name dept_name FROM timetable t JOIN courses c ON c.id=t.course_id JOIN departments d ON d.id=c.department_id WHERE t.faculty_id=? ORDER BY FIELD(t.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'), t.start_time", 'i', [$facId]);
$byDay = array_fill_keys($days, []);
foreach ($slots as $s) $byDay[$s['day_of_week']][] = $s;
$today = date('l');
$totalWeekly = count($slots);
$rooms = array_values(array_unique(array_filter(array_column($slots, 'room'))));

panelOpen('My Timetable', 'sidebar_faculty.php', 'Weekly teaching schedule for ' . ACADEMIC_YEAR);
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Weekly Classes</div><div class="v text-success"><?= $totalWeekly ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Teaching Days</div><div class="v"><?= count(array_filter($byDay)) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Today (<?= e($today) ?>)</div><div class="v"><?= count($byDay[$today] ?? []) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Rooms Used</div><div class="v" style="font-size:1rem;"><?= $rooms ? e(implode(', ', $rooms)) : '—' ?></div></div></div>
</div>

<div class="card"><div class="card-body p-0"><div class="table-responsive">
<table class="table table-bordered align-middle mb-0" style="min-width:860px;">
  <thead><tr><th style="width:110px;">Day</th><th>Classes</th></tr></thead>
  <tbody>
  <?php foreach ($days as $day): ?>
    <tr class="<?= $day === $today ? 'table-success' : '' ?>">
      <td class="fw-bold tiny"><?= e($day) ?><?= $day === $today ? ' <span class="badge bg-success">Today</span>' : '' ?></td>
      <td>
        <?php if (!$byDay[$day]): ?><span class="text-muted tiny">No classes</span><?php endif; ?>
        <div class="d-flex flex-wrap gap-2">
          <?php foreach ($byDay[$day] as $s): ?>
            <div class="border rounded p-2 px-3" style="background:var(--secondary);min-width:190px;">
              <div class="fw-semibold tiny"><?= fmtTime($s['start_time']) ?> – <?= fmtTime($s['end_time']) ?></div>
              <div class="tiny"><?= e($s['course_name']) ?></div>
              <div class="text-muted" style="font-size:.72rem;"><?= e($s['code']) ?> &middot; Sem <?= (int)$s['semester'] ?> &middot; Room <?= e($s['room'] ?: '—') ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div></div></div>
<p class="tiny text-muted mt-2"><i class="bi bi-info-circle me-1"></i>Timetable is managed by the college administration. Contact the admin office for changes.</p>
<?php panelClose(); ?>
