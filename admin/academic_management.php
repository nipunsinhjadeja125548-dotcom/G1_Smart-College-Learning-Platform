<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'academic_management');
$u = currentUser();
$facultyUsers = dbAll($conn, "SELECT u.id, u.name, f.employee_id FROM faculty f JOIN users u ON u.id=f.user_id ORDER BY u.name");
foreach ($facultyUsers as &$fu) { $fu['_label'] = $fu['name'] . ' (' . $fu['employee_id'] . ')'; } unset($fu);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'save_department') {
        $id = (int)post('id'); $name = post('name'); $code = strtoupper(post('code')); $hod = (int)post('hod_id') ?: null;
        if (mb_strlen($name) < 2) flashRedirect('error', 'Department name is required.', 'academic_management.php?tab=departments');
        if (!preg_match('/^[A-Z0-9]{2,10}$/', $code)) flashRedirect('error', 'Department code must be 2–10 letters/digits (e.g. CS).', 'academic_management.php?tab=departments');
        if ($hod !== null && !dbOne($conn, "SELECT id FROM users WHERE id=? AND role='faculty'", 'i', [$hod])) $hod = null;
        if ($id > 0) {
            if (dbOne($conn, "SELECT id FROM departments WHERE code=? AND id<>?", 'si', [$code, $id])) flashRedirect('error', 'Department code already in use.', 'academic_management.php?tab=departments&edit=' . $id);
            dbRun($conn, "UPDATE departments SET name=?, code=?, hod_id=? WHERE id=?", 'ssii', [$name, $code, $hod, $id]);
            logActivity($conn, 'Updated Department', 'Academics', $name . ' (' . $code . ')');
            flashRedirect('success', 'Department updated.', 'academic_management.php?tab=departments');
        }
        if (dbOne($conn, "SELECT id FROM departments WHERE code=?", 's', [$code])) flashRedirect('error', 'Department code already exists.', 'academic_management.php?tab=departments');
        dbInsert($conn, "INSERT INTO departments (name, code, hod_id) VALUES (?,?,?)", 'ssi', [$name, $code, $hod]);
        logActivity($conn, 'Added Department', 'Academics', $name . ' (' . $code . ')');
        flashRedirect('success', 'Department added.', 'academic_management.php?tab=departments');
    }

    if ($action === 'delete_department') {
        $id = (int)post('id');
        $d = dbOne($conn, "SELECT * FROM departments WHERE id=?", 'i', [$id]);
        if (!$d) flashRedirect('error', 'Department not found.', 'academic_management.php?tab=departments');
        $hasStudents = (int)(dbOne($conn, "SELECT COUNT(*) c FROM students WHERE department_id=?", 'i', [$id])['c'] ?? 0);
        $hasFaculty = (int)(dbOne($conn, "SELECT COUNT(*) c FROM faculty WHERE department_id=?", 'i', [$id])['c'] ?? 0);
        $hasCourses = (int)(dbOne($conn, "SELECT COUNT(*) c FROM courses WHERE department_id=?", 'i', [$id])['c'] ?? 0);
        if ($hasStudents + $hasFaculty + $hasCourses > 0) flashRedirect('error', 'Cannot delete: department has ' . $hasStudents . ' student(s), ' . $hasFaculty . ' faculty and ' . $hasCourses . ' course(s). Move them first.', 'academic_management.php?tab=departments');
        dbRun($conn, "DELETE FROM departments WHERE id=?", 'i', [$id]);
        logActivity($conn, 'Deleted Department', 'Academics', $d['name']);
        flashRedirect('success', 'Department deleted.', 'academic_management.php?tab=departments');
    }

    if ($action === 'save_course') {
        $id = (int)post('id'); $name = post('name'); $code = strtoupper(post('code'));
        $deptId = (int)post('department_id'); $semester = max(1, min(8, (int)post('semester')));
        $credits = max(1, min(10, (int)post('credits'))); $type = post('type', 'Theory'); $syllabus = post('syllabus');
        if (mb_strlen($name) < 3) flashRedirect('error', 'Course name is required.', 'academic_management.php?tab=courses');
        if (!preg_match('/^[A-Z0-9-]{3,20}$/', $code)) flashRedirect('error', 'Course code must be 3–20 letters/digits (e.g. CS301).', 'academic_management.php?tab=courses');
        if (!dbOne($conn, "SELECT id FROM departments WHERE id=?", 'i', [$deptId])) flashRedirect('error', 'Select a valid department.', 'academic_management.php?tab=courses');
        if (!in_array($type, ['Theory', 'Practical', 'Elective'], true)) $type = 'Theory';
        if ($id > 0) {
            if (dbOne($conn, "SELECT id FROM courses WHERE code=? AND id<>?", 'si', [$code, $id])) flashRedirect('error', 'Course code already in use.', 'academic_management.php?tab=courses&edit=' . $id);
            dbRun($conn, "UPDATE courses SET name=?, code=?, department_id=?, semester=?, credits=?, type=?, syllabus=? WHERE id=?", 'ssiiissi', [$name, $code, $deptId, $semester, $credits, $type, $syllabus, $id]);
            logActivity($conn, 'Updated Course', 'Academics', $code . ' — ' . $name);
            flashRedirect('success', 'Course updated.', 'academic_management.php?tab=courses');
        }
        if (dbOne($conn, "SELECT id FROM courses WHERE code=?", 's', [$code])) flashRedirect('error', 'Course code already exists.', 'academic_management.php?tab=courses');
        dbInsert($conn, "INSERT INTO courses (name, code, department_id, semester, credits, type, syllabus) VALUES (?,?,?,?,?,?,?)", 'ssiiiss', [$name, $code, $deptId, $semester, $credits, $type, $syllabus]);
        logActivity($conn, 'Added Course', 'Academics', $code . ' — ' . $name);
        flashRedirect('success', 'Course added.', 'academic_management.php?tab=courses');
    }

    if ($action === 'delete_course') {
        $id = (int)post('id');
        $c = dbOne($conn, "SELECT * FROM courses WHERE id=?", 'i', [$id]);
        if ($c) {
            dbRun($conn, "DELETE FROM courses WHERE id=?", 'i', [$id]);
            logActivity($conn, 'Deleted Course', 'Academics', $c['code'] . ' — ' . $c['name']);
            flashRedirect('success', 'Course and its related records deleted.', 'academic_management.php?tab=courses');
        }
        flashRedirect('error', 'Course not found.', 'academic_management.php?tab=courses');
    }
}

$tab = get('tab') === 'courses' ? 'courses' : 'departments';
$departments = dbAll($conn, "SELECT d.*, h.name hod_name, h.email hod_email,
    (SELECT COUNT(*) FROM students s WHERE s.department_id=d.id) students,
    (SELECT COUNT(*) FROM faculty f WHERE f.department_id=d.id) faculty,
    (SELECT COUNT(*) FROM courses c WHERE c.department_id=d.id) courses
    FROM departments d LEFT JOIN users h ON h.id=d.hod_id ORDER BY d.name");
$courses = dbAll($conn, "SELECT c.*, d.name dept_name, d.code dept_code,
    (SELECT COUNT(*) FROM enrollments e WHERE e.course_id=c.id) enrolled,
    (SELECT COUNT(*) FROM class_assignments ca WHERE ca.course_id=c.id) faculty_assigned
    FROM courses c JOIN departments d ON d.id=c.department_id ORDER BY d.name, c.semester, c.code");

$editDept = isset($_GET['edit']) && $tab === 'departments' ? dbOne($conn, "SELECT * FROM departments WHERE id=?", 'i', [(int)$_GET['edit']]) : null;
$d = $editDept ?: ['id' => 0, 'name' => '', 'code' => '', 'hod_id' => ''];
$editCourse = isset($_GET['edit']) && $tab === 'courses' ? dbOne($conn, "SELECT * FROM courses WHERE id=?", 'i', [(int)$_GET['edit']]) : null;
$c = $editCourse ?: ['id' => 0, 'name' => '', 'code' => '', 'department_id' => '', 'semester' => 1, 'credits' => 4, 'type' => 'Theory', 'syllabus' => ''];
$totalEnroll = array_sum(array_map(fn($x) => (int)$x['enrolled'], $courses));

panelOpen('Departments & Courses', 'sidebar_admin.php', 'Maintain academic departments, HODs and the course catalogue',
    '<a href="?tab=departments" class="btn btn-sm ' . ($tab === 'departments' ? 'btn-primary' : 'btn-outline-secondary') . '"><i class="bi bi-building me-1"></i>Departments</a><a href="?tab=courses" class="btn btn-sm ' . ($tab === 'courses' ? 'btn-primary' : 'btn-outline-secondary') . '"><i class="bi bi-journal-bookmark me-1"></i>Courses</a>');
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Departments</div><div class="v text-primary"><?= count($departments) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Courses</div><div class="v text-success"><?= count($courses) ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Total Enrollments</div><div class="v"><?= $totalEnroll ?></div></div></div>
  <div class="col-6 col-md-3"><div class="mini-stat"><div class="l">Faculty</div><div class="v"><?= array_sum(array_map(fn($x) => (int)$x['faculty'], $departments)) ?></div></div></div>
</div>

<?php if ($tab === 'departments'): ?>
<div class="row g-3">
  <div class="col-xl-4"><div class="card">
    <div class="card-header d-flex align-items-center"><i class="bi bi-building-add text-warning me-2"></i><?= $editDept ? 'Edit Department' : 'Add Department' ?><?php if ($editDept): ?><a href="?tab=departments" class="btn btn-sm btn-outline-secondary ms-auto">Cancel</a><?php endif; ?></div>
    <div class="card-body"><form method="POST">
      <?php csrfField(); ?><input type="hidden" name="action" value="save_department"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
      <div class="mb-2"><label class="form-label">Department Name <span class="text-danger">*</span></label><input type="text" name="name" class="form-control" required minlength="2" maxlength="100" value="<?= e($d['name']) ?>" placeholder="e.g. Civil Engineering"></div>
      <div class="mb-2"><label class="form-label">Code <span class="text-danger">*</span></label><input type="text" name="code" class="form-control" required pattern="[A-Za-z0-9]{2,10}" value="<?= e($d['code']) ?>" placeholder="e.g. CE"></div>
      <div class="mb-3"><label class="form-label">Head of Department (HOD)</label><select name="hod_id" class="form-select"><?= options($facultyUsers, 'id', '_label', $d['hod_id'], '— Not assigned —') ?></select></div>
      <button class="btn btn-warning w-100 fw-semibold"><i class="bi bi-save me-1"></i><?= $editDept ? 'Update Department' : 'Add Department' ?></button>
    </form></div>
  </div></div>
  <div class="col-xl-8"><div class="card"><div class="card-header"><i class="bi bi-list-ul text-warning me-2"></i>All Departments</div>
    <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
      <thead><tr><th>Department</th><th>HOD</th><th>Students</th><th>Faculty</th><th>Courses</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($departments as $dep): ?>
        <tr>
          <td><div class="fw-semibold tiny"><?= e($dep['name']) ?></div><div class="text-muted" style="font-size:.72rem;"><span class="badge bg-primary"><?= e($dep['code']) ?></span></div></td>
          <td class="tiny"><?= e($dep['hod_name'] ?? '—') ?><?= $dep['hod_email'] ? '<div class="text-muted" style="font-size:.7rem;">' . e($dep['hod_email']) . '</div>' : '' ?></td>
          <td><span class="badge bg-info text-dark"><?= (int)$dep['students'] ?></span></td>
          <td><span class="badge bg-success"><?= (int)$dep['faculty'] ?></span></td>
          <td><span class="badge bg-secondary"><?= (int)$dep['courses'] ?></span></td>
          <td class="text-nowrap">
            <a href="?tab=departments&edit=<?= (int)$dep['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
            <form method="POST" class="d-inline" onsubmit="return confirm('Delete department <?= e($dep['name']) ?>?')"><?php csrfField(); ?><input type="hidden" name="action" value="delete_department"><input type="hidden" name="id" value="<?= (int)$dep['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$departments): ?><tr><td colspan="6" class="text-center text-muted py-4">No departments configured.</td></tr><?php endif; ?>
      </tbody>
    </table></div></div>
  </div></div>
</div>

<?php else: ?>
<div class="row g-3">
  <div class="col-xl-4"><div class="card">
    <div class="card-header d-flex align-items-center"><i class="bi bi-journal-plus text-warning me-2"></i><?= $editCourse ? 'Edit Course' : 'Add Course' ?><?php if ($editCourse): ?><a href="?tab=courses" class="btn btn-sm btn-outline-secondary ms-auto">Cancel</a><?php endif; ?></div>
    <div class="card-body"><form method="POST">
      <?php csrfField(); ?><input type="hidden" name="action" value="save_course"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
      <div class="mb-2"><label class="form-label">Course Name <span class="text-danger">*</span></label><input type="text" name="name" class="form-control" required minlength="3" maxlength="150" value="<?= e($c['name']) ?>"></div>
      <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label">Course Code <span class="text-danger">*</span></label><input type="text" name="code" class="form-control" required pattern="[A-Za-z0-9-]{3,20}" value="<?= e($c['code']) ?>" placeholder="CS301"></div>
        <div class="col-6"><label class="form-label">Department <span class="text-danger">*</span></label><select name="department_id" class="form-select" required><?= options($departments, 'id', 'name', $c['department_id'], 'Select') ?></select></div>
      </div>
      <div class="row g-2 mb-2">
        <div class="col-4"><label class="form-label">Semester</label><select name="semester" class="form-select"><?php for ($i = 1; $i <= 8; $i++): ?><option value="<?= $i ?>" <?= (int)$c['semester'] === $i ? 'selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></div>
        <div class="col-4"><label class="form-label">Credits</label><input type="number" name="credits" class="form-control" min="1" max="10" value="<?= (int)$c['credits'] ?>"></div>
        <div class="col-4"><label class="form-label">Type</label><select name="type" class="form-select"><?php foreach (['Theory', 'Practical', 'Elective'] as $t): ?><option <?= $c['type'] === $t ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
      </div>
      <div class="mb-3"><label class="form-label">Syllabus / Description</label><textarea name="syllabus" class="form-control" rows="4"><?= e($c['syllabus']) ?></textarea></div>
      <button class="btn btn-warning w-100 fw-semibold"><i class="bi bi-save me-1"></i><?= $editCourse ? 'Update Course' : 'Add Course' ?></button>
    </form></div>
  </div></div>
  <div class="col-xl-8"><div class="card"><div class="card-header"><i class="bi bi-journal-bookmark text-warning me-2"></i>Course Catalogue</div>
    <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
      <thead><tr><th>Course</th><th>Department</th><th>Sem / Credits</th><th>Enrolled</th><th>Faculty</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($courses as $co): ?>
        <tr>
          <td><div class="fw-semibold tiny"><?= e($co['name']) ?></div><div style="font-size:.72rem;"><span class="badge bg-success"><?= e($co['code']) ?></span> <span class="badge bg-secondary"><?= e($co['type']) ?></span></div></td>
          <td class="tiny"><?= e($co['dept_name']) ?></td>
          <td class="tiny">Sem <?= (int)$co['semester'] ?> &middot; <?= (int)$co['credits'] ?> credits</td>
          <td><span class="badge bg-info text-dark"><?= (int)$co['enrolled'] ?></span></td>
          <td><span class="badge bg-<?= (int)$co['faculty_assigned'] > 0 ? 'success' : 'warning text-dark' ?>"><?= (int)$co['faculty_assigned'] ?></span></td>
          <td class="text-nowrap">
            <a href="?tab=courses&edit=<?= (int)$co['id'] ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
            <form method="POST" class="d-inline" onsubmit="return confirm('Delete course <?= e($co['code']) ?>? Enrollments, timetable slots, assignments and exams for it will be removed.')"><?php csrfField(); ?><input type="hidden" name="action" value="delete_course"><input type="hidden" name="id" value="<?= (int)$co['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$courses): ?><tr><td colspan="6" class="text-center text-muted py-4">No courses added yet.</td></tr><?php endif; ?>
      </tbody>
    </table></div></div>
  </div></div>
</div>
<?php endif; ?>
<?php panelClose(); ?>
