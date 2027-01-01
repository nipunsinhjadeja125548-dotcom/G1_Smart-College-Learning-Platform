<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'timetable_management');
$u = currentUser();
$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

$courses = dbAll($conn, "SELECT c.id, c.name, c.code, c.semester, d.name dept_name FROM courses c JOIN departments d ON d.id=c.department_id ORDER BY c.semester, c.code");
foreach ($courses as &$c) { $c['_label'] = $c['code'] . ' — ' . $c['name'] . ' (Sem ' . $c['semester'] . ', ' . $c['dept_name'] . ')'; } unset($c);
$faculty = dbAll($conn, "SELECT f.id, u.name, f.employee_id, f.designation FROM faculty f JOIN users u ON u.id=f.user_id ORDER BY u.name");
foreach ($faculty as &$f) { $f['_label'] = $f['name'] . ' (' . $f['employee_id'] . ', ' . $f['designation'] . ')'; } unset($f);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'save') {
        $id = (int)post('id'); $courseId = (int)post('course_id'); $facId = (int)post('faculty_id');
        $day = post('day_of_week'); $start = post('start_time'); $end = post('end_time'); $room = post('room');
        $year = post('academic_year') ?: ACADEMIC_YEAR;
        if (!dbOne($conn, "SELECT id FROM courses WHERE id=?", 'i', [$courseId])) flashRedirect('error', 'Select a valid course.', 'timetable_management.php');
        if (!dbOne($conn, "SELECT id FROM faculty WHERE id=?", 'i', [$facId])) flashRedirect('error', 'Select a valid faculty member.', 'timetable_management.php');
        if (!in_array($day, $days, true)) flashRedirect('error', 'Select a valid day of the week.', 'timetable_management.php');
        if ($start === '' || $end === '') flashRedirect('error', 'Start and end times are required.', 'timetable_management.php');
        if ($end <= $start) flashRedirect('error', 'End time must be after the start time.', 'timetable_management.php');
        if (!preg_match('/^[A-Za-z0-9 -]{1,30}$/', $room) && $room !== '') flashRedirect('error', 'Room name contains invalid characters.', 'timetable_management.php');

        // Conflict checks: faculty and room
        $facConflict = dbOne($conn, "SELECT t.id, c.code, t.start_time, t.end_time FROM timetable t JOIN courses c ON c.id=t.course_id
            WHERE t.faculty_id=? AND t.day_of_week=? AND t.academic_year=? AND t.id<>? AND NOT (t.end_time <= ? OR t.start_time >= ?) LIMIT 1",
            'ississ', [$facId, $day, $year, $id, $start, $end]);
        if ($facConflict) flashRedirect('error', 'Faculty clash: already teaching ' . $facConflict['code'] . ' at ' . fmtTime($facConflict['start_time']) . '–' . fmtTime($facConflict['end_time']) . ' on ' . $day . '.', 'timetable_management.php' . ($id ? '?edit=' . $id : ''));
        if ($room !== '') {
            $roomConflict = dbOne($conn, "SELECT t.id, c.code, t.start_time, t.end_time FROM timetable t JOIN courses c ON c.id=t.course_id
                WHERE t.room=? AND t.day_of_week=? AND t.academic_year=? AND t.id<>? AND NOT (t.end_time <= ? OR t.start_time >= ?) LIMIT 1",
                'sssiss', [$room, $day, $year, $id, $start, $end]);
            if ($roomConflict) flashRedirect('error', 'Room clash: ' . $room . ' is occupied by ' . $roomConflict['code'] . ' at ' . fmtTime($roomConflict['start_time']) . '–' . fmtTime($roomConflict['end_time']) . ' on ' . $day . '.', 'timetable_management.php' . ($id ? '?edit=' . $id : ''));
        }

        if ($id > 0) {
            dbRun($conn, "UPDATE timetable SET course_id=?, faculty_id=?, day_of_week=?, start_time=?, end_time=?, room=?, academic_year=? WHERE id=?", 'iisssssi', [$courseId, $facId, $day, $start, $end, $room ?: null, $year, $id]);
            logActivity($conn, 'Updated Timetable Slot', 'Timetable', $day . ' ' . $start . '–' . $end);
            flashRedirect('success', 'Timetable slot updated.', 'timetable_management.php');
        }
        dbInsert($conn, "INSERT INTO timetable (course_id, faculty_id, day_of_week, start_time, end_time, room, academic_year) VALUES (?,?,?,?,?,?,?)", 'iisssss', [$courseId, $facId, $day, $start, $end, $room ?: null, $year]);
        logActivity($conn, 'Added Timetable Slot', 'Timetable', $day . ' ' . $start . '–' . $end);
        flashRedirect('success', 'Timetable slot added.', 'timetable_management.php');
    }

    if ($action === 'delete') {
        $id = (int)post('id');
        dbRun($conn, "DELETE FROM timetable WHERE id=?", 'i', [$id]);
        logActivity($conn, 'Deleted Timetable Slot', 'Timetable', '#' . $id);
        flashRedirect('success', 'Timetable slot removed.', 'timetable_management.php');
    }
}

$filterDay = get('day'); $filterFac = (int)get('faculty');
$yearFilter = get('year', ACADEMIC_YEAR);
$where = "WHERE t.academic_year=?"; $types = 's'; $params = [$yearFilter];
if (in_array($filterDay, $days, true)) { $where .= " AND t.day_of_week=?"; $types .= 's'; $params[] = $filterDay; }
if ($filterFac > 0) { $where .= " AND t.faculty_id=?"; $types .= 'i'; $params[] = $filterFac; }
$slots = dbAll($conn, "SELECT t.*, c.name course_name, c.code, c.semester, d.name dept_name, u.name faculty_name, f.employee_id
    FROM timetable t JOIN courses c ON c.id=t.course_id JOIN departments d ON d.id=c.department_id JOIN faculty f ON f.id=t.faculty_id JOIN users u ON u.id=f.user_id
    $where ORDER BY FIELD(t.day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'), t.start_time", $types, $params);
$years = dbAll($conn, "SELECT DISTINCT academic_year FROM timetable ORDER BY academic_year DESC");
$edit = isset($_GET['edit']) ? dbOne($conn, "SELECT * FROM timetable WHERE id=?", 'i', [(int)$_GET['edit']]) : null;
$t = $edit ?: ['id' => 0, 'course_id' => '', 'faculty_id' => '', 'day_of_week' => 'Monday', 'start_time' => '09:00', 'end_time' => '10:00', 'room' => '', 'academic_year' => ACADEMIC_YEAR];
$totalSlots = (int)(dbOne($conn, "SELECT COUNT(*) c FROM timetable WHERE academic_year=?", 's', [ACADEMIC_YEAR])['c'] ?? 0);
$roomsUsed = (int)(dbOne($conn, "SELECT COUNT(DISTINCT room) c FROM timetable WHERE academic_year=? AND room IS NOT NULL AND room<>''", 's', [ACADEMIC_YEAR])['c'] ?? 0);
$busyDays = (int)(dbOne($conn, "SELECT COUNT(DISTINCT day_of_week) c FROM timetable WHERE academic_year=?", 's', [ACADEMIC_YEAR])['c'] ?? 0);

panelOpen('Timetable Management', 'sidebar_admin.php', 'Build and manage the weekly class timetable with clash detection',
    '<button class="btn btn-sm btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>');
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Weekly Slots (<?= e($yearFilter) ?>)</div><div class="v text-primary"><?= $totalSlots ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Active Days</div><div class="v"><?= $busyDays ?> / 6</div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Rooms in Use</div><div class="v"><?= $roomsUsed ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Courses Catalogued</div><div class="v"><?= count($courses) ?></div></div></div>
</div>

<div class="row g-3">
  <div class="col-xl-4">
    <div class="card">
      <div class="card-header d-flex align-items-center"><i class="bi bi-calendar-plus text-warning me-2"></i><?= $edit ? 'Edit Slot' : 'Add Timetable Slot' ?><?php if ($edit): ?><a href="timetable_management.php" class="btn btn-sm btn-outline-secondary ms-auto">Cancel</a><?php endif; ?></div>
      <div class="card-body"><form method="POST">
        <?php csrfField(); ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
        <div class="mb-2"><label class="form-label">Course <span class="text-danger">*</span></label><select name="course_id" class="form-select" required><?= options($courses, 'id', '_label', $t['course_id'], 'Select course') ?></select></div>
        <div class="mb-2"><label class="form-label">Faculty <span class="text-danger">*</span></label><select name="faculty_id" class="form-select" required><?= options($faculty, 'id', '_label', $t['faculty_id'], 'Select faculty') ?></select></div>
        <div class="row g-2 mb-2">
          <div class="col-6"><label class="form-label">Day <span class="text-danger">*</span></label><select name="day_of_week" class="form-select"><?php foreach ($days as $d): ?><option <?= $t['day_of_week'] === $d ? 'selected' : '' ?>><?= $d ?></option><?php endforeach; ?></select></div>
          <div class="col-6"><label class="form-label">Room</label><input type="text" name="room" class="form-control" maxlength="30" value="<?= e($t['room']) ?>" placeholder="e.g. A-101"></div>
        </div>
        <div class="row g-2 mb-2">
          <div class="col-6"><label class="form-label">Start Time <span class="text-danger">*</span></label><input type="time" name="start_time" class="form-control" required value="<?= e(substr((string)$t['start_time'], 0, 5)) ?>"></div>
          <div class="col-6"><label class="form-label">End Time <span class="text-danger">*</span></label><input type="time" name="end_time" class="form-control" required value="<?= e(substr((string)$t['end_time'], 0, 5)) ?>"></div>
        </div>
        <div class="mb-3"><label class="form-label">Academic Year</label><input type="text" name="academic_year" class="form-control" value="<?= e($t['academic_year']) ?>" pattern="[0-9]{4}-[0-9]{4}" placeholder="2026-2027"></div>
        <button class="btn btn-warning w-100 fw-semibold"><i class="bi bi-save me-1"></i><?= $edit ? 'Update Slot' : 'Add to Timetable' ?></button>
        <div class="tiny text-muted mt-2"><i class="bi bi-shield-check me-1"></i>The system blocks faculty double-booking and room clashes automatically.</div>
      </form></div>
    </div>
  </div>
  <div class="col-xl-8">
    <div class="card mb-3"><div class="card-body py-3">
      <form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
        <select name="day" class="form-select form-select-sm" style="max-width:150px;"><option value="">All Days</option><?php foreach ($days as $d): ?><option <?= $filterDay === $d ? 'selected' : '' ?>><?= $d ?></option><?php endforeach; ?></select>
        <select name="faculty" class="form-select form-select-sm" style="max-width:240px;"><option value="">All Faculty</option><?= options($faculty, 'id', '_label', $filterFac) ?></select>
        <select name="year" class="form-select form-select-sm" style="max-width:140px;"><?php foreach ($years as $y): ?><option <?= $yearFilter === $y['academic_year'] ? 'selected' : '' ?>><?= e($y['academic_year']) ?></option><?php endforeach; ?><?php if (!in_array($yearFilter, array_column($years, 'academic_year'), true)): ?><option selected><?= e($yearFilter) ?></option><?php endif; ?></select>
        <button class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>Filter</button>
        <?php if ($filterDay || $filterFac): ?><a href="timetable_management.php" class="btn btn-sm btn-outline-secondary">Reset</a><?php endif; ?>
        <span class="badge bg-secondary ms-auto"><?= count($slots) ?> slot(s)</span>
      </form>
    </div></div>
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Day</th><th>Time</th><th>Course</th><th>Faculty</th><th>Room</th><th>Dept / Sem</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($slots as $s): ?>
          <tr>
            <td class="tiny fw-semibold"><?= e($s['day_of_week']) ?></td>
            <td class="tiny"><?= fmtTime($s['start_time']) ?> – <?= fmtTime($s['end_time']) ?></td>
            <td class="tiny"><div class="fw-semibold"><?= e($s['course_name']) ?></div><span class="badge bg-success"><?= e($s['code']) ?></span></td>
            <td class="tiny"><?= e($s['faculty_name']) ?><div class="text-muted" style="font-size:.7rem;"><?= e($s['employee_id']) ?></div></td>
            <td class="tiny"><?= e($s['room'] ?: '—') ?></td>
            <td class="tiny"><?= e($s['dept_name']) ?> &middot; Sem <?= (int)$s['semester'] ?></td>
            <td class="text-nowrap">
              <a href="?edit=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
              <form method="POST" class="d-inline" onsubmit="return confirm('Remove this timetable slot?')"><?php csrfField(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$slots): ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-calendar3"></i>No timetable slots for this selection.</div></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div></div></div>
  </div>
</div>
<?php panelClose(); ?>
