<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('faculty', 'feedback');
$u = currentUser();
$facId = currentFacultyId($conn, $u);

$myCourses = dbAll($conn, "SELECT DISTINCT c.id, c.name, c.code FROM class_assignments ca JOIN courses c ON c.id=ca.course_id WHERE ca.faculty_id=? ORDER BY c.name", 'i', [$facId]);
$courseFilter = (int)get('course');
$where = "WHERE f.faculty_id=?";
$types = 'i'; $params = [$facId];
if ($courseFilter > 0) { $where .= " AND f.course_id=?"; $types .= 'i'; $params[] = $courseFilter; }
$rows = dbAll($conn, "SELECT f.*, u.name student_name, s.enrollment_no, c.name course_name, c.code FROM feedback f JOIN students s ON s.id=f.student_id JOIN users u ON u.id=s.user_id JOIN courses c ON c.id=f.course_id $where ORDER BY f.submitted_at DESC", $types, $params);
$summary = dbOne($conn, "SELECT ROUND(AVG(rating),2) avg_r, COUNT(*) total FROM feedback WHERE faculty_id=?", 'i', [$facId]);
$dist = [];
for ($i = 1; $i <= 5; $i++) $dist[$i] = 0;
foreach (dbAll($conn, "SELECT rating, COUNT(*) c FROM feedback WHERE faculty_id=? GROUP BY rating", 'i', [$facId]) as $d) $dist[(int)$d['rating']] = (int)$d['c'];
$byCourse = dbAll($conn, "SELECT c.name, c.code, ROUND(AVG(f.rating),2) avg_r, COUNT(*) c FROM feedback f JOIN courses c ON c.id=f.course_id WHERE f.faculty_id=? GROUP BY c.id ORDER BY avg_r DESC", 'i', [$facId]);
$avg = (float)($summary['avg_r'] ?? 0); $total = (int)($summary['total'] ?? 0);

panelOpen('Student Feedback', 'sidebar_faculty.php', 'Anonymous-style course feedback ratings and comments from students');
?>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card h-100"><div class="card-body text-center py-4">
    <div class="display-5 fw-bold text-success"><?= $avg ? number_format($avg, 2) : '—' ?></div>
    <div class="mb-2" style="color:#E8903A;font-size:1.15rem;"><?php for ($i = 1; $i <= 5; $i++): ?><i class="bi bi-star<?= $i <= round($avg) ? '-fill' : '' ?>"></i><?php endfor; ?></div>
    <div class="tiny text-muted">Average rating from <?= $total ?> feedback response(s)</div>
  </div></div></div>
  <div class="col-md-4"><div class="card h-100"><div class="card-header"><i class="bi bi-bar-chart text-warning me-2"></i>Rating Distribution</div><div class="card-body">
    <?php for ($i = 5; $i >= 1; $i--): $pct = $total > 0 ? round(100 * $dist[$i] / $total) : 0; ?>
      <div class="d-flex align-items-center gap-2 mb-1"><span class="tiny" style="width:38px;"><?= $i ?> <i class="bi bi-star-fill" style="color:#E8903A;font-size:.65rem;"></i></span><div class="progress flex-grow-1"><div class="progress-bar" style="width:<?= $pct ?>%;background:#E8903A;"></div></div><span class="tiny text-muted" style="width:22px;"><?= $dist[$i] ?></span></div>
    <?php endfor; ?>
  </div></div></div>
  <div class="col-md-4"><div class="card h-100"><div class="card-header"><i class="bi bi-book text-warning me-2"></i>Rating by Course</div><div class="card-body p-0">
    <ul class="list-clean">
      <?php foreach ($byCourse as $bc): ?><li class="d-flex justify-content-between align-items-center"><div><div class="fw-semibold tiny"><?= e($bc['name']) ?></div><div class="text-muted tiny"><?= e($bc['code']) ?> &middot; <?= (int)$bc['c'] ?> rating(s)</div></div><span class="badge bg-success"><?= number_format((float)$bc['avg_r'], 2) ?> ★</span></li><?php endforeach; ?>
      <?php if (!$byCourse): ?><li class="text-center text-muted py-3 tiny">No feedback yet.</li><?php endif; ?>
    </ul>
  </div></div></div>
</div>

<div class="d-flex flex-wrap gap-2 mb-3">
  <a href="student_feedback.php" class="btn btn-sm <?= $courseFilter === 0 ? 'btn-primary' : 'btn-outline-secondary' ?>">All Courses</a>
  <?php foreach ($myCourses as $c): ?><a href="?course=<?= (int)$c['id'] ?>" class="btn btn-sm <?= $courseFilter === (int)$c['id'] ? 'btn-primary' : 'btn-outline-secondary' ?>"><?= e($c['code']) ?> — <?= e($c['name']) ?></a><?php endforeach; ?>
</div>

<div class="row g-3">
  <?php foreach ($rows as $r): ?>
    <div class="col-md-6">
      <div class="card h-100"><div class="card-body">
        <div class="d-flex justify-content-between align-items-start mb-2">
          <div><span class="badge bg-success"><?= e($r['code']) ?></span> <span class="tiny text-muted"><?= e($r['course_name']) ?></span></div>
          <div style="color:#E8903A;"><?php for ($i = 1; $i <= 5; $i++): ?><i class="bi bi-star<?= $i <= (int)$r['rating'] ? '-fill' : '' ?>"></i><?php endfor; ?></div>
        </div>
        <p class="mb-2" style="font-size:.9rem;"><?= $r['comment'] ? nl2br(e($r['comment'])) : '<span class="text-muted fst-italic">No written comment.</span>' ?></p>
        <div class="tiny text-muted"><i class="bi bi-person me-1"></i><?= e($r['student_name']) ?> (<?= e($r['enrollment_no']) ?>) &middot; <?= fmtDateTime($r['submitted_at']) ?></div>
      </div></div>
    </div>
  <?php endforeach; ?>
  <?php if (!$rows): ?><div class="col-12"><div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-star"></i>No student feedback received for this selection yet.</div></div></div></div><?php endif; ?>
</div>
<?php panelClose(); ?>
