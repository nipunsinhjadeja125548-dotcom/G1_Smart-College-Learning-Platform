<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'feedback');
$u = currentUser();
$inbox = dbAll($conn, "SELECT id, name, role, user_code FROM users WHERE is_active=1 AND role NOT IN ('admin') ORDER BY role, name");
foreach ($inbox as &$m) { $m['_label'] = $m['name'] . ' (' . roleLabel($m['role']) . ', ' . $m['user_code'] . ')'; } unset($m);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'reply') {
        $id = (int)post('id'); $reply = post('reply'); $status = post('status', 'In Progress');
        if (!in_array($status, ['Open', 'In Progress', 'Resolved'], true)) $status = 'In Progress';
        $c = dbOne($conn, "SELECT fc.*, u.name member_name, u.id member_id, u.role member_role FROM feedback_complaints fc JOIN users u ON u.id=fc.user_id WHERE fc.id=?", 'i', [$id]);
        if (!$c) flashRedirect('error', 'Complaint not found.', 'feedback.php');
        if (mb_strlen($reply) < 3) flashRedirect('error', 'Please write a reply (at least 3 characters).', 'feedback.php');
        dbRun($conn, "UPDATE feedback_complaints SET reply=?, replied_by=?, status=? WHERE id=?", 'siis', [$reply, (int)$u['id'], $status, $id]);
        notifyUser($conn, (int)$c['member_id'], 'Response to your complaint', 'Your complaint "' . $c['subject'] . '" is now ' . $status . '. Reply: ' . $reply, $status === 'Resolved' ? 'success' : 'info');
        logActivity($conn, 'Replied to Complaint', 'Feedback', $c['member_name'] . ' — ' . mb_strimwidth($c['subject'], 0, 60, '...'));
        flashRedirect('success', 'Reply sent and status set to ' . $status . '.', 'feedback.php');
    }

    if ($action === 'status') {
        $id = (int)post('id'); $status = post('status');
        if (!in_array($status, ['Open', 'In Progress', 'Resolved'], true)) flashRedirect('error', 'Invalid status.', 'feedback.php');
        $c = dbOne($conn, "SELECT fc.*, u.id member_id FROM feedback_complaints fc JOIN users u ON u.id=fc.user_id WHERE fc.id=?", 'i', [$id]);
        if (!$c) flashRedirect('error', 'Complaint not found.', 'feedback.php');
        $extra = $status === 'Resolved' ? ", replied_by=" . (int)$u['id'] : '';
        dbRun($conn, "UPDATE feedback_complaints SET status=? $extra WHERE id=?", 'si', [$status, $id]);
        notifyUser($conn, (int)$c['member_id'], 'Complaint status updated', 'Your complaint "' . $c['subject'] . '" is now marked as ' . $status . '.', $status === 'Resolved' ? 'success' : 'info');
        logActivity($conn, 'Updated Complaint Status', 'Feedback', $c['subject'] . ' → ' . $status);
        flashRedirect('success', 'Complaint status changed to ' . $status . '.', 'feedback.php');
    }

    if ($action === 'delete_complaint') {
        $id = (int)post('id');
        $c = dbOne($conn, "SELECT * FROM feedback_complaints WHERE id=?", 'i', [$id]);
        if ($c) {
            dbRun($conn, "DELETE FROM feedback_complaints WHERE id=?", 'i', [$id]);
            logActivity($conn, 'Deleted Complaint', 'Feedback', $c['subject']);
            flashRedirect('success', 'Complaint deleted.', 'feedback.php');
        }
        flashRedirect('error', 'Complaint not found.', 'feedback.php');
    }

    if ($action === 'delete_feedback') {
        $id = (int)post('id');
        $f = dbOne($conn, "SELECT * FROM feedback WHERE id=?", 'i', [$id]);
        if ($f) {
            dbRun($conn, "DELETE FROM feedback WHERE id=?", 'i', [$id]);
            logActivity($conn, 'Deleted Teacher Feedback', 'Feedback', '#' . $id);
            flashRedirect('success', 'Teacher feedback entry removed.', 'feedback.php?tab=ratings');
        }
        flashRedirect('error', 'Feedback not found.', 'feedback.php?tab=ratings');
    }
}

$tab = get('tab') === 'ratings' ? 'ratings' : 'complaints';
$counts = ['Open' => 0, 'In Progress' => 0, 'Resolved' => 0];
foreach (dbAll($conn, "SELECT status, COUNT(*) c FROM feedback_complaints GROUP BY status") as $r) $counts[$r['status']] = (int)$r['c'];
$totalComplaints = array_sum($counts);
$avgRating = (float)(dbOne($conn, "SELECT COALESCE(AVG(rating),0) a FROM feedback")['a'] ?? 0);
$fbCount = (int)(dbOne($conn, "SELECT COUNT(*) c FROM feedback")['c'] ?? 0);
$dist = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
foreach (dbAll($conn, "SELECT rating, COUNT(*) c FROM feedback GROUP BY rating") as $r) $dist[(int)$r['rating']] = (int)$r['c'];

$statusFilter = get('status');
$catFilter = get('category');
$where = "WHERE 1=1"; $types = ''; $params = [];
if (in_array($statusFilter, ['Open', 'In Progress', 'Resolved'], true)) { $where .= " AND fc.status=?"; $types .= 's'; $params[] = $statusFilter; }
if ($catFilter !== '') { $where .= " AND fc.category=?"; $types .= 's'; $params[] = $catFilter; }
$complaints = dbAll($conn, "SELECT fc.*, u.name member_name, u.email, u.role member_role, u.user_code, r.name replier FROM feedback_complaints fc JOIN users u ON u.id=fc.user_id LEFT JOIN users r ON r.id=fc.replied_by $where ORDER BY FIELD(fc.status,'Open','In Progress','Resolved'), fc.created_at DESC", $types, $params);
$categories = dbAll($conn, "SELECT DISTINCT category FROM feedback_complaints ORDER BY category");

$facultyRatings = dbAll($conn, "SELECT f.id, u.name faculty_name, f.employee_id, f.designation, d.name dept_name, COUNT(fb.id) responses, ROUND(AVG(fb.rating),2) avg_rating,
    SUM(fb.rating=5) r5, SUM(fb.rating=4) r4, SUM(fb.rating=3) r3, SUM(fb.rating=1) r1
    FROM faculty f JOIN users u ON u.id=f.user_id JOIN departments d ON d.id=f.department_id LEFT JOIN feedback fb ON fb.faculty_id=f.id
    GROUP BY f.id, u.name, f.employee_id, f.designation, d.name ORDER BY avg_rating DESC, responses DESC");
$recentFeedback = dbAll($conn, "SELECT fb.*, c.name course_name, c.code, sfn.name student_name, s.enrollment_no, fu.name faculty_name
    FROM feedback fb JOIN courses c ON c.id=fb.course_id JOIN students s ON s.id=fb.student_id JOIN users sfn ON sfn.id=s.user_id JOIN faculty f ON f.id=fb.faculty_id JOIN users fu ON fu.id=f.user_id
    ORDER BY fb.submitted_at DESC LIMIT 100");

panelOpen('Feedback & Complaints', 'sidebar_admin.php', 'Review teacher ratings, respond to complaints and monitor satisfaction across the campus');
?>
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><?= statCard('blue', 'bi-chat-square-text', (string)$totalComplaints, 'Total Complaints', $counts['Open'] . ' open &middot; ' . $counts['In Progress'] . ' in progress') ?></div>
  <div class="col-6 col-md-3"><?= statCard('green', 'bi-check2-circle', (string)$counts['Resolved'], 'Resolved', $totalComplaints > 0 ? round(100 * $counts['Resolved'] / $totalComplaints) . '% resolution rate' : 'No complaints yet') ?></div>
  <div class="col-6 col-md-3"><?= statCard('orange', 'bi-star', $fbCount ? number_format($avgRating, 2) . ' / 5' : '—', 'Avg Teacher Rating', $fbCount . ' student response(s)') ?></div>
  <div class="col-6 col-md-3"><?= statCard('purple', 'bi-people', (string)count(array_filter($facultyRatings, fn($f) => (int)$f['responses'] > 0)), 'Faculty Rated', count($facultyRatings) . ' faculty on roll') ?></div>
</div>

<ul class="nav nav-tabs mb-3">
  <li class="nav-item"><a class="nav-link <?= $tab === 'complaints' ? 'active' : '' ?>" href="feedback.php"><i class="bi bi-chat-left-dots me-1"></i>Complaints &amp; Suggestions <span class="badge bg-warning text-dark ms-1"><?= $counts['Open'] ?> open</span></a></li>
  <li class="nav-item"><a class="nav-link <?= $tab === 'ratings' ? 'active' : '' ?>" href="?tab=ratings"><i class="bi bi-star me-1"></i>Teacher Feedback <span class="badge bg-secondary ms-1"><?= $fbCount ?></span></a></li>
</ul>

<?php if ($tab === 'complaints'): ?>
<div class="card mb-3"><div class="card-body py-3">
  <form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
    <select name="status" class="form-select form-select-sm" style="max-width:150px;"><option value="">All Statuses</option><?php foreach (['Open', 'In Progress', 'Resolved'] as $st): ?><option <?= $statusFilter === $st ? 'selected' : '' ?>><?= $st ?></option><?php endforeach; ?></select>
    <select name="category" class="form-select form-select-sm" style="max-width:170px;"><option value="">All Categories</option><?php foreach ($categories as $c): ?><option <?= $catFilter === $c['category'] ? 'selected' : '' ?>><?= e($c['category']) ?></option><?php endforeach; ?></select>
    <button class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>Filter</button>
    <?php if ($statusFilter !== '' || $catFilter !== ''): ?><a href="feedback.php" class="btn btn-sm btn-outline-secondary">Reset</a><?php endif; ?>
    <span class="badge bg-secondary ms-auto"><?= count($complaints) ?> complaint(s)</span>
  </form>
</div></div>

<?php foreach ($complaints as $c): ?>
  <div class="card mb-3">
    <div class="card-body">
      <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
        <div class="flex-grow-1">
          <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
            <span class="badge bg-info text-dark"><?= e($c['category']) ?></span>
            <?= statusBadge($c['status']) ?>
            <span class="badge bg-secondary"><?= e(roleLabel($c['member_role'] ?? 'student')) ?></span>
          </div>
          <h6 class="fw-bold mb-1"><?= e($c['subject']) ?></h6>
          <div class="tiny text-muted">From <strong><?= e($c['member_name']) ?></strong> (<?= e($c['user_code'] ?: '—') ?>) &middot; <?= e($c['email']) ?> &middot; <?= fmtDateTime($c['created_at']) ?></div>
        </div>
        <form method="POST" class="d-flex gap-1 no-print" onsubmit="return confirm('Delete this complaint permanently?')">
          <?php csrfField(); ?><input type="hidden" name="action" value="delete_complaint"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
          <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
        </form>
      </div>
      <p class="mb-2 tiny" style="white-space:pre-line;"><?= e($c['message']) ?></p>
      <?php if ($c['reply']): ?>
        <div class="p-2 px-3 rounded mb-2" style="background:var(--secondary);font-size:.84rem;">
          <strong><i class="bi bi-reply-fill me-1"></i><?= e($c['replier'] ?: 'Administration') ?> replied</strong> <span class="text-muted tiny">&middot; <?= fmtDateTime($c['updated_at']) ?></span>
          <div class="mt-1"><?= nl2br(e($c['reply'])) ?></div>
        </div>
      <?php endif; ?>
      <div class="row g-2 align-items-end no-print">
        <div class="col-lg-8">
          <form method="POST" class="d-flex flex-wrap gap-2 align-items-end">
            <?php csrfField(); ?><input type="hidden" name="action" value="reply"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <div class="flex-grow-1" style="min-width:220px;"><label class="form-label"><?= $c['reply'] ? 'Update reply' : 'Write a reply' ?></label><input type="text" name="reply" class="form-control form-control-sm" required minlength="3" maxlength="2000" value="<?= e($c['reply'] ?? '') ?>" placeholder="Type your response to <?= e($c['member_name']) ?>..."></div>
            <div><label class="form-label">Status</label><select name="status" class="form-select form-select-sm"><?php foreach (['Open', 'In Progress', 'Resolved'] as $st): ?><option <?= $c['status'] === $st ? 'selected' : '' ?>><?= $st ?></option><?php endforeach; ?></select></div>
            <button class="btn btn-sm btn-warning fw-semibold"><i class="bi bi-send me-1"></i><?= $c['reply'] ? 'Update' : 'Send Reply' ?></button>
          </form>
        </div>
        <div class="col-lg-4">
          <form method="POST" class="d-flex gap-1 align-items-center justify-content-lg-end">
            <?php csrfField(); ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <select name="status" class="form-select form-select-sm" style="max-width:150px;">
              <?php foreach (['Open', 'In Progress', 'Resolved'] as $st): ?><option <?= $c['status'] === $st ? 'selected' : '' ?>><?= $st ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-outline-secondary">Set Status</button>
          </form>
        </div>
      </div>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$complaints): ?><div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-chat-square-text"></i>No complaints match these filters.</div></div></div><?php endif; ?>

<?php else: ?>
<div class="row g-3 mb-4">
  <div class="col-lg-4">
    <div class="card h-100"><div class="card-header"><i class="bi bi-bar-chart text-warning me-2"></i>Rating Distribution</div>
      <div class="card-body">
        <?php foreach ([5, 4, 3, 2, 1] as $star): $pct = $fbCount > 0 ? 100 * $dist[$star] / $fbCount : 0; ?>
          <div class="d-flex align-items-center gap-2 mb-2">
            <span class="tiny fw-semibold" style="width:48px;"><?= $star ?> ★</span>
            <div class="progress flex-grow-1" style="height:9px;"><div class="progress-bar bg-<?= $star >= 4 ? 'success' : ($star === 3 ? 'warning' : 'danger') ?>" style="width:<?= $pct ?>%"></div></div>
            <span class="tiny text-muted" style="width:40px;text-align:right;"><?= $dist[$star] ?></span>
          </div>
        <?php endforeach; ?>
        <hr>
        <div class="d-flex justify-content-between align-items-center"><span class="text-muted tiny">Overall average</span><strong class="fs-5 text-warning"><?= $fbCount ? number_format($avgRating, 2) : '—' ?> / 5</strong></div>
      </div>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="card h-100"><div class="card-header"><i class="bi bi-person-workspace text-warning me-2"></i>Faculty Rating Summary</div>
      <div class="card-body p-0"><div class="table-responsive" style="max-height:320px;overflow-y:auto;"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Faculty</th><th>Department</th><th>Responses</th><th>Average</th><th>5★ / 4★</th></tr></thead>
        <tbody>
        <?php foreach ($facultyRatings as $f): ?>
          <tr>
            <td class="tiny"><div class="fw-semibold"><?= e($f['faculty_name']) ?></div><div class="text-muted"><code><?= e($f['employee_id']) ?></code> &middot; <?= e($f['designation']) ?></div></td>
            <td class="tiny"><?= e($f['dept_name']) ?></td>
            <td><?= (int)$f['responses'] ?></td>
            <td><?= $f['avg_rating'] !== null ? '<span class="badge bg-' . ((float)$f['avg_rating'] >= 4 ? 'success' : ((float)$f['avg_rating'] >= 3 ? 'warning text-dark' : 'danger')) . '">' . number_format((float)$f['avg_rating'], 2) . ' ★</span>' : '<span class="tiny text-muted">No ratings</span>' ?></td>
            <td class="tiny"><?= (int)$f['r5'] ?> / <?= (int)$f['r4'] ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$facultyRatings): ?><tr><td colspan="5" class="text-center text-muted py-4">No faculty records.</td></tr><?php endif; ?>
        </tbody>
      </table></div></div>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header"><i class="bi bi-chat-left-quote text-warning me-2"></i>Student Feedback Comments <span class="badge bg-secondary ms-2"><?= count($recentFeedback) ?> latest</span></div>
  <div class="card-body p-0"><div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Student</th><th>Faculty</th><th>Course</th><th>Rating</th><th>Comment</th><th>Submitted</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($recentFeedback as $f): ?>
        <tr>
          <td class="tiny"><div class="fw-semibold"><?= e($f['student_name']) ?></div><div class="text-muted"><code><?= e($f['enrollment_no']) ?></code></div></td>
          <td class="tiny"><?= e($f['faculty_name']) ?></td>
          <td class="tiny"><span class="badge bg-success"><?= e($f['code']) ?></span> <?= e($f['course_name']) ?></td>
          <td><span class="badge bg-<?= (int)$f['rating'] >= 4 ? 'success' : ((int)$f['rating'] === 3 ? 'warning text-dark' : 'danger') ?>"><?= (int)$f['rating'] ?>/5 ★</span></td>
          <td class="tiny" style="max-width:280px;"><?= $f['comment'] ? e($f['comment']) : '<span class="text-muted">—</span>' ?></td>
          <td class="tiny"><?= fmtDate($f['submitted_at']) ?></td>
          <td><form method="POST" onsubmit="return confirm('Remove this feedback entry?')"><?php csrfField(); ?><input type="hidden" name="action" value="delete_feedback"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$recentFeedback): ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-star"></i>No teacher feedback submitted yet.</div></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div></div>
</div>
<?php endif; ?>
<?php panelClose(); ?>
