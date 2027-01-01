<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('faculty', 'materials');
$u = currentUser();
$facId = currentFacultyId($conn, $u);

$myCourses = dbAll($conn, "SELECT c.id, c.name, c.code, c.semester FROM class_assignments ca JOIN courses c ON c.id=ca.course_id WHERE ca.faculty_id=? ORDER BY c.semester, c.name", 'i', [$facId]);
$courseIds = array_map(fn($c) => (int)$c['id'], $myCourses);
$courseNames = [];
foreach ($myCourses as $c) $courseNames[(int)$c['id']] = $c['code'] . ' — ' . $c['name'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');
    if ($action === 'save') {
        $id = (int)post('id'); $courseId = (int)post('course_id');
        $title = post('title'); $type = post('type', 'Notes'); $url = post('url'); $desc = post('description');
        if (!in_array($courseId, $courseIds, true)) flashRedirect('error', 'Select one of your assigned courses.', 'resources.php');
        if (mb_strlen($title) < 3) flashRedirect('error', 'Material title is required.', 'resources.php');
        if (!in_array($type, ['Notes', 'E-Book', 'Video', 'Other'], true)) $type = 'Notes';
        if ($url !== '' && !filter_var($url, FILTER_VALIDATE_URL)) flashRedirect('error', 'Enter a valid URL (starting with http:// or https://).', 'resources.php');
        $file = null;
        if (!empty($_FILES['file']['name'])) {
            $file = uploadFile($_FILES['file'], 'resources');
            if (!$file) flashRedirect('error', 'File upload failed. Allowed: PDF, DOC, DOCX, PPT, XLS, ZIP, JPG, PNG up to 5 MB.', 'resources.php');
        }
        if ($url === '' && $file === null && $id === 0) flashRedirect('error', 'Provide a file upload or an external link.', 'resources.php');
        if ($id > 0) {
            $old = dbOne($conn, "SELECT * FROM resources WHERE id=? AND faculty_id=?", 'ii', [$id, $facId]);
            if (!$old) flashRedirect('error', 'Material not found.', 'resources.php');
            $newFile = $file ?? $old['file_path'];
            if ($file !== null && $old['file_path']) deleteUpload('resources/' . $old['file_path']);
            dbRun($conn, "UPDATE resources SET course_id=?, title=?, type=?, file_path=?, url=?, description=? WHERE id=?", 'isssssi', [$courseId, $title, $type, $newFile, $url ?: null, $desc, $id]);
            logActivity($conn, 'Updated Study Material', 'Study Material', $title);
            flashRedirect('success', 'Study material updated.', 'resources.php');
        }
        dbInsert($conn, "INSERT INTO resources (course_id, faculty_id, title, type, file_path, url, description) VALUES (?,?,?,?,?,?,?)", 'iisssss', [$courseId, $facId, $title, $type, $file, $url ?: null, $desc]);
        logActivity($conn, 'Uploaded Study Material', 'Study Material', $title . ' (' . ($courseNames[$courseId] ?? '') . ')');
        flashRedirect('success', 'Study material published for students.', 'resources.php');
    }
    if ($action === 'delete') {
        $id = (int)post('id');
        $old = dbOne($conn, "SELECT * FROM resources WHERE id=? AND faculty_id=?", 'ii', [$id, $facId]);
        if ($old) {
            if ($old['file_path']) deleteUpload('resources/' . $old['file_path']);
            dbRun($conn, "DELETE FROM resources WHERE id=?", 'i', [$id]);
            logActivity($conn, 'Deleted Study Material', 'Study Material', $old['title']);
            flashRedirect('success', 'Study material deleted.', 'resources.php');
        }
        flashRedirect('error', 'Material not found.', 'resources.php');
    }
}

$filterCourse = (int)get('course');
$where = "WHERE r.faculty_id=?";
$types = 'i'; $params = [$facId];
if ($filterCourse > 0) { $where .= " AND r.course_id=?"; $types .= 'i'; $params[] = $filterCourse; }
$materials = dbAll($conn, "SELECT r.*, c.name course_name, c.code FROM resources r JOIN courses c ON c.id=r.course_id $where ORDER BY r.uploaded_at DESC", $types, $params);
$edit = isset($_GET['edit']) ? dbOne($conn, "SELECT * FROM resources WHERE id=? AND faculty_id=?", 'ii', [(int)$_GET['edit'], $facId]) : null;
$r = $edit ?: ['id' => 0, 'course_id' => $filterCourse ?: ($courseIds[0] ?? ''), 'title' => '', 'type' => 'Notes', 'file_path' => '', 'url' => '', 'description' => ''];
$typeIcons = ['Notes' => 'bi-journal-text', 'E-Book' => 'bi-book', 'Video' => 'bi-play-circle', 'Other' => 'bi-paperclip'];

panelOpen('Study Material', 'sidebar_faculty.php', 'Share notes, e-books, videos and links with your students');
?>
<div class="row g-3">
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header d-flex align-items-center"><i class="bi bi-cloud-arrow-up text-warning me-2"></i><?= $edit ? 'Edit Material' : 'Upload Material' ?><?php if ($edit): ?><a href="resources.php" class="btn btn-sm btn-outline-secondary ms-auto">Cancel</a><?php endif; ?></div>
      <div class="card-body"><form method="POST" enctype="multipart/form-data">
        <?php csrfField(); ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <div class="mb-2"><label class="form-label">Course <span class="text-danger">*</span></label><select name="course_id" class="form-select" required><?php foreach ($myCourses as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$r['course_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['code']) ?> — <?= e($c['name']) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><label class="form-label">Title <span class="text-danger">*</span></label><input type="text" name="title" class="form-control" required maxlength="200" value="<?= e($r['title']) ?>"></div>
        <div class="mb-2"><label class="form-label">Type</label><select name="type" class="form-select"><?php foreach (['Notes', 'E-Book', 'Video', 'Other'] as $t): ?><option <?= $r['type'] === $t ? 'selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><label class="form-label">Upload File <span class="text-muted fw-normal tiny">(PDF, DOC, PPT, ZIP, images — max 5 MB)</span></label><input type="file" name="file" class="form-control" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip,.jpg,.jpeg,.png"></div>
        <div class="mb-2"><label class="form-label">External Link <span class="text-muted fw-normal tiny">(optional)</span></label><input type="url" name="url" class="form-control" value="<?= e($r['url']) ?>" placeholder="https://..."></div>
        <div class="mb-3"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2"><?= e($r['description']) ?></textarea></div>
        <button class="btn btn-warning w-100 fw-semibold"><i class="bi bi-send me-1"></i><?= $edit ? 'Update Material' : 'Publish Material' ?></button>
      </form></div>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="d-flex flex-wrap gap-2 mb-3">
      <a href="resources.php" class="btn btn-sm <?= $filterCourse === 0 ? 'btn-primary' : 'btn-outline-secondary' ?>">All My Courses</a>
      <?php foreach ($myCourses as $c): ?><a href="?course=<?= (int)$c['id'] ?>" class="btn btn-sm <?= $filterCourse === (int)$c['id'] ? 'btn-primary' : 'btn-outline-secondary' ?>"><?= e($c['code']) ?></a><?php endforeach; ?>
    </div>
    <div class="card"><div class="card-body p-0">
      <?php if (!$materials): ?><div class="empty-state"><i class="bi bi-folder2-open"></i>No study material uploaded yet.</div><?php endif; ?>
      <?php foreach ($materials as $m): ?>
        <div class="d-flex flex-wrap align-items-start gap-3 p-3 border-bottom">
          <div class="brand-mark" style="width:44px;height:44px;border-radius:10px;"><i class="bi <?= $typeIcons[$m['type']] ?? 'bi-paperclip' ?>"></i></div>
          <div class="flex-grow-1">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1"><span class="fw-semibold"><?= e($m['title']) ?></span><span class="badge bg-success"><?= e($m['code']) ?></span><span class="badge bg-secondary"><?= e($m['type']) ?></span></div>
            <div class="tiny text-muted"><?= e($m['course_name']) ?> &middot; uploaded <?= fmtDateTime($m['uploaded_at']) ?></div>
            <?php if ($m['description']): ?><div class="tiny mt-1"><?= e($m['description']) ?></div><?php endif; ?>
            <div class="d-flex flex-wrap gap-2 mt-2">
              <?php if ($m['file_path']): ?><a href="<?= e(uploadUrl('resources/' . $m['file_path'])) ?>" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-download me-1"></i>Download</a><?php endif; ?>
              <?php if ($m['url']): ?><a href="<?= e($m['url']) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-info"><i class="bi bi-box-arrow-up-right me-1"></i>Open Link</a><?php endif; ?>
            </div>
          </div>
          <div class="d-flex gap-1">
            <a href="?edit=<?= (int)$m['id'] ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i></a>
            <form method="POST" onsubmit="return confirm('Delete this study material?')"><?php csrfField(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
          </div>
        </div>
      <?php endforeach; ?>
    </div></div>
    <div class="tiny text-muted mt-2"><i class="bi bi-info-circle me-1"></i>Students enrolled in the selected course can view and download these materials instantly.</div>
  </div>
</div>
<?php panelClose(); ?>
