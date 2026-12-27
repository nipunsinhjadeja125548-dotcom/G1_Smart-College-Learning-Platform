<?php
/**
 * Shared Notices & Announcements page.
 * Expects: $noticeRole, $noticeSidebar, $noticeCanPost (bool), $noticeTargets (array)
 */
$u = currentUser();
$noticeRole = $noticeRole ?? 'student';
$noticeSidebar = $noticeSidebar ?? 'sidebar_student.php';
$noticeCanPost = $noticeCanPost ?? false;
$noticeTargets = $noticeTargets ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');
    if ($action === 'post' && $noticeCanPost) {
        $title = post('title'); $body = post('body'); $target = post('target_role', 'all'); $priority = post('priority', 'Normal');
        $expires = post('expires_at');
        if (mb_strlen($title) < 3 || mb_strlen($body) < 5) flashRedirect('error', 'Please provide a title and message body.', 'notices.php');
        if (!in_array($target, $noticeTargets, true)) $target = 'all';
        if (!in_array($priority, ['Normal', 'High', 'Urgent'], true)) $priority = 'Normal';
        $attach = null;
        if (!empty($_FILES['attachment']['name'])) {
            $attach = uploadFile($_FILES['attachment'], 'notices');
            if (!$attach) flashRedirect('error', 'Attachment upload failed (PDF/DOC/JPG/PNG/ZIP up to 5 MB).', 'notices.php');
        }
        $nid = dbInsert($conn, "INSERT INTO announcements (posted_by, title, body, target_role, priority, attachment, expires_at, is_active) VALUES (?,?,?,?,?,?,?,1)", 'issssss', [(int)$u['id'], $title, $body, $target, $priority, $attach, $expires ?: null]);
        // Notify matching active users
        $targets = dbAll($conn, "SELECT id FROM users WHERE is_active=1 AND role <> 'admin'" . ($target === 'all' ? '' : " AND role = '" . $conn->real_escape_string($target) . "'"));
        foreach ($targets as $t) {
            dbRun($conn, "INSERT INTO notifications (user_id, title, message, type, link) VALUES (?,?,?,?,?)", 'issss', [(int)$t['id'], 'New notice: ' . $title, mb_strimwidth($body, 0, 140, '...'), $priority === 'Urgent' ? 'danger' : 'info', BASE_URL . '/' . ($target === 'all' ? ($noticeRole === 'admin' ? 'student' : $noticeRole) : $target) . '/notices.php']);
        }
        logActivity($conn, 'Posted Notice', 'Notices', $title);
        flashRedirect('success', 'Notice published successfully.', 'notices.php');
    }
    if ($action === 'toggle' && $noticeCanPost) {
        dbRun($conn, "UPDATE announcements SET is_active = 1 - is_active WHERE id=?", 'i', [(int)post('id')]);
        logActivity($conn, 'Toggled Notice', 'Notices', '#' . (int)post('id'));
        flashRedirect('success', 'Notice status updated.', 'notices.php');
    }
    if ($action === 'delete' && $noticeCanPost) {
        $id = (int)post('id');
        $row = dbOne($conn, "SELECT * FROM announcements WHERE id=?", 'i', [$id]);
        if ($row && ($noticeRole === 'admin' || (int)$row['posted_by'] === (int)$u['id'])) {
            if ($row['attachment']) deleteUpload('notices/' . $row['attachment']);
            dbRun($conn, "DELETE FROM announcements WHERE id=?", 'i', [$id]);
            logActivity($conn, 'Deleted Notice', 'Notices', $row['title']);
            flashRedirect('success', 'Notice deleted.', 'notices.php');
        }
        flashRedirect('error', 'You can only delete notices you posted.', 'notices.php');
    }
}

$view = get('view', 'active');
$where = "WHERE a.is_active=1 AND (a.expires_at IS NULL OR a.expires_at >= CURDATE())";
if ($noticeRole !== 'admin') {
    $where .= " AND a.target_role IN ('all','" . $conn->real_escape_string($noticeRole) . "')";
}
if ($noticeCanPost && $view === 'all') {
    $where = "WHERE 1=1";
}
$notices = dbAll($conn, "SELECT a.*, u.name posted_name, u.role posted_role FROM announcements a JOIN users u ON u.id=a.posted_by $where ORDER BY FIELD(a.priority,'Urgent','High','Normal'), a.posted_at DESC LIMIT 100");
$priorityCls = ['Urgent' => 'danger', 'High' => 'warning text-dark', 'Normal' => 'info text-dark'];

panelOpen('Notices & Announcements', $noticeSidebar, $noticeCanPost ? 'Publish announcements and view campus notices' : 'Stay updated with the latest campus announcements');

if ($noticeCanPost): ?>
<div class="row g-3">
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header"><i class="bi bi-pencil-square text-warning me-2"></i>Publish Notice</div>
      <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
          <?php csrfField(); ?><input type="hidden" name="action" value="post">
          <div class="mb-2"><label class="form-label">Title <span class="text-danger">*</span></label><input type="text" name="title" class="form-control" required maxlength="200"></div>
          <div class="mb-2"><label class="form-label">Message <span class="text-danger">*</span></label><textarea name="body" class="form-control" rows="4" required></textarea></div>
          <div class="row g-2 mb-2">
            <div class="col-6"><label class="form-label">Audience</label><select name="target_role" class="form-select"><?php foreach ($noticeTargets as $t): ?><option value="<?= e($t) ?>"><?= e($t === 'all' ? 'Everyone' : roleLabel($t)) ?></option><?php endforeach; ?></select></div>
            <div class="col-6"><label class="form-label">Priority</label><select name="priority" class="form-select"><option>Normal</option><option>High</option><option>Urgent</option></select></div>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6"><label class="form-label">Expires On</label><input type="date" name="expires_at" class="form-control" min="<?= date('Y-m-d') ?>"></div>
            <div class="col-6"><label class="form-label">Attachment</label><input type="file" name="attachment" class="form-control" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.zip"></div>
          </div>
          <button class="btn btn-warning w-100 fw-semibold"><i class="bi bi-megaphone me-1"></i>Publish Notice</button>
        </form>
      </div>
    </div>
  </div>
  <div class="col-lg-8">
<?php else: ?>
<div class="row g-3"><div class="col-12">
<?php endif; ?>

<?php if ($noticeCanPost): ?>
  <div class="d-flex gap-2 mb-2">
    <a href="?view=active" class="btn btn-sm <?= $view !== 'all' ? 'btn-primary' : 'btn-outline-secondary' ?>">Live Notices</a>
    <a href="?view=all" class="btn btn-sm <?= $view === 'all' ? 'btn-primary' : 'btn-outline-secondary' ?>">All (incl. inactive/expired)</a>
  </div>
<?php endif; ?>

<?php foreach ($notices as $n):
    $expired = $n['expires_at'] && $n['expires_at'] < date('Y-m-d');
?>
  <div class="card mb-3 <?= (int)$n['is_active'] ? '' : 'opacity-75' ?>">
    <div class="card-body">
      <div class="d-flex flex-wrap align-items-start gap-2">
        <div class="flex-grow-1">
          <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
            <span class="badge bg-<?= $priorityCls[$n['priority']] ?? 'secondary' ?>"><?= e($n['priority']) ?></span>
            <?php if ($n['target_role'] !== 'all'): ?><span class="badge bg-secondary">For <?= e(roleLabel($n['target_role'])) ?></span><?php endif; ?>
            <?php if (!(int)$n['is_active']): ?><span class="badge bg-dark">Inactive</span><?php endif; ?>
            <?php if ($expired): ?><span class="badge bg-secondary">Expired <?= fmtDate($n['expires_at']) ?></span><?php endif; ?>
          </div>
          <h6 class="mb-1 fw-bold"><?= e($n['title']) ?></h6>
          <div class="tiny text-muted mb-2"><i class="bi bi-person me-1"></i><?= e($n['posted_name']) ?> (<?= e(roleLabel($n['posted_role'])) ?>) &middot; <?= fmtDateTime($n['posted_at']) ?><?= $n['expires_at'] ? ' &middot; Valid till ' . fmtDate($n['expires_at']) : '' ?></div>
          <div style="white-space:pre-line;font-size:.88rem;"><?= e($n['body']) ?></div>
          <?php if ($n['attachment']): ?><a href="<?= e(uploadUrl('notices/' . $n['attachment'])) ?>" target="_blank" class="btn btn-sm btn-outline-primary mt-2"><i class="bi bi-paperclip me-1"></i>Attachment</a><?php endif; ?>
        </div>
        <?php if ($noticeCanPost && ($noticeRole === 'admin' || (int)$n['posted_by'] === (int)$u['id'])): ?>
        <div class="d-flex gap-1 no-print">
          <form method="POST"><?php csrfField(); ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><button class="btn btn-sm btn-outline-secondary" title="Toggle active"><i class="bi bi-toggle-<?= (int)$n['is_active'] ? 'on' : 'off' ?>"></i></button></form>
          <form method="POST" onsubmit="return confirm('Delete this notice?')"><?php csrfField(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php endforeach; ?>
<?php if (!$notices): ?><div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-megaphone"></i>No notices to show right now.</div></div></div><?php endif; ?>

</div></div>
<?php panelClose(); ?>
