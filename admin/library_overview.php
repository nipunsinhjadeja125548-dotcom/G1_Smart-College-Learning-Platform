<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'library_overview');
$u = currentUser();

// Quick actions: approve/reject a pending book request or mark a fine paid on behalf of the desk
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');
    if ($action === 'decide_request') {
        $id = (int)post('id'); $decision = post('decision'); $reason = post('reason');
        if (!in_array($decision, ['Approved', 'Rejected'], true)) flashRedirect('error', 'Invalid decision.', 'library_overview.php');
        $req = dbOne($conn, "SELECT br.*, b.title, b.available_copies, u.name member_name, u.id member_id FROM book_requests br JOIN books b ON b.id=br.book_id JOIN users u ON u.id=br.user_id WHERE br.id=?", 'i', [$id]);
        if (!$req || $req['status'] !== 'Pending') flashRedirect('error', 'Request not found or already processed.', 'library_overview.php');
        if ($decision === 'Approved' && (int)$req['available_copies'] < 1) flashRedirect('error', 'No copies available to approve this request.', 'library_overview.php');
        if ($decision === 'Approved') {
            $loanDays = max(1, (int)getSetting($conn, 'library_loan_days', '14'));
            $conn->begin_transaction();
            try {
                dbRun($conn, "UPDATE book_requests SET status='Approved', decided_by=?, decided_at=NOW() WHERE id=?", 'ii', [(int)$u['id'], $id]);
                $issueId = dbInsert($conn, "INSERT INTO book_issues (book_id, user_id, issue_date, due_date, status, issued_by) VALUES (?,?,CURDATE(),DATE_ADD(CURDATE(), INTERVAL ? DAY),'Issued',?)", 'iiii', [(int)$req['book_id'], (int)$req['user_id'], $loanDays, (int)$u['id']]);
                dbRun($conn, "UPDATE books SET available_copies=available_copies-1 WHERE id=?", 'i', [(int)$req['book_id']]);
                $conn->commit();
            } catch (Throwable $e) { $conn->rollback(); flashRedirect('error', 'Could not approve the request.', 'library_overview.php'); }
            notifyUser($conn, (int)$req['user_id'], 'Book request approved', '"' . $req['title'] . '" has been issued to you. Due in ' . $loanDays . ' days.', 'success');
            logActivity($conn, 'Approved Book Request', 'Library', $req['member_name'] . ' — ' . $req['title']);
            flashRedirect('success', 'Request approved and book issued to ' . $req['member_name'] . '.', 'library_overview.php?focus=requests');
        }
        dbRun($conn, "UPDATE book_requests SET status='Rejected', rejection_reason=?, decided_by=?, decided_at=NOW() WHERE id=?", 'sii', [$reason ?: null, (int)$u['id'], $id]);
        notifyUser($conn, (int)$req['user_id'], 'Book request rejected', '"' . $req['title'] . '" could not be issued.' . ($reason ? ' Reason: ' . $reason : ''), 'warning');
        logActivity($conn, 'Rejected Book Request', 'Library', $req['member_name'] . ' — ' . $req['title']);
        flashRedirect('success', 'Request rejected.', 'library_overview.php?focus=requests');
    }
    if ($action === 'collect_fine') {
        $id = (int)post('id');
        $fine = dbOne($conn, "SELECT f.*, b.title, u.name member_name FROM fines f JOIN book_issues bi ON bi.id=f.issue_id JOIN books b ON b.id=bi.book_id JOIN users u ON u.id=f.user_id WHERE f.id=?", 'i', [$id]);
        if (!$fine || (int)$fine['paid']) flashRedirect('error', 'Fine not found or already paid.', 'library_overview.php');
        $receipt = 'FIN' . date('Ymd') . '-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT);
        dbRun($conn, "UPDATE fines SET paid=1, paid_date=CURDATE(), collected_by=?, receipt_no=? WHERE id=?", 'isi', [(int)$u['id'], $receipt, $id]);
        notifyUser($conn, (int)$fine['user_id'], 'Library fine paid', 'Fine of ' . inr($fine['amount']) . ' for "' . $fine['title'] . '" was received. Receipt: ' . $receipt, 'success');
        logActivity($conn, 'Collected Library Fine', 'Library', $fine['member_name'] . ' — ' . inr($fine['amount']) . ' (' . $receipt . ')');
        flashRedirect('success', 'Fine marked paid. Receipt: ' . $receipt, 'library_overview.php?focus=fines');
    }
}

$totalTitles = (int)(dbOne($conn, "SELECT COUNT(*) c FROM books")['c'] ?? 0);
$totalCopies = (int)(dbOne($conn, "SELECT COALESCE(SUM(total_copies),0) s FROM books")['s'] ?? 0);
$available = (int)(dbOne($conn, "SELECT COALESCE(SUM(available_copies),0) s FROM books")['s'] ?? 0);
$issued = (int)(dbOne($conn, "SELECT COUNT(*) c FROM book_issues WHERE status IN ('Issued','Overdue')")['c'] ?? 0);
$overdue = (int)(dbOne($conn, "SELECT COUNT(*) c FROM book_issues WHERE status IN ('Issued','Overdue') AND due_date < CURDATE()")['c'] ?? 0);
$pendingReq = (int)(dbOne($conn, "SELECT COUNT(*) c FROM book_requests WHERE status='Pending'")['c'] ?? 0);
$unpaidFine = (float)(dbOne($conn, "SELECT COALESCE(SUM(amount),0) s FROM fines WHERE paid=0")['s'] ?? 0);
$collectedFine = (float)(dbOne($conn, "SELECT COALESCE(SUM(amount),0) s FROM fines WHERE paid=1")['s'] ?? 0);
$members = (int)(dbOne($conn, "SELECT COUNT(DISTINCT user_id) c FROM book_issues")['c'] ?? 0);
$suggestions = dbAll($conn, "SELECT bs.*, u.name member_name FROM book_suggestions bs JOIN users u ON u.id=bs.user_id ORDER BY FIELD(bs.status,'Pending','Approved','Rejected'), bs.created_at DESC LIMIT 8");
$pendingSuggestions = (int)(dbOne($conn, "SELECT COUNT(*) c FROM book_suggestions WHERE status='Pending'")['c'] ?? 0);

$categories = dbAll($conn, "SELECT c.id, c.name, COUNT(b.id) titles, COALESCE(SUM(b.total_copies),0) copies, COALESCE(SUM(b.available_copies),0) available
    FROM book_categories c LEFT JOIN books b ON b.category_id=c.id GROUP BY c.id, c.name ORDER BY titles DESC");
$topBooks = dbAll($conn, "SELECT b.title, b.author, b.total_copies, b.available_copies, COUNT(bi.id) times_issued
    FROM books b LEFT JOIN book_issues bi ON bi.book_id=b.id GROUP BY b.id, b.title, b.author, b.total_copies, b.available_copies ORDER BY times_issued DESC, b.title LIMIT 8");
$pendingRequests = dbAll($conn, "SELECT br.*, b.title, b.author, u.name member_name, u.role member_role, u.user_code FROM book_requests br JOIN books b ON b.id=br.book_id JOIN users u ON u.id=br.user_id WHERE br.status='Pending' ORDER BY br.created_at ASC");
$unpaidFines = dbAll($conn, "SELECT f.*, b.title, u.name member_name FROM fines f JOIN book_issues bi ON bi.id=f.issue_id JOIN books b ON b.id=bi.book_id JOIN users u ON u.id=f.user_id WHERE f.paid=0 ORDER BY f.created_at ASC LIMIT 12");
$overdueList = dbAll($conn, "SELECT bi.*, b.title, u.name member_name, u.user_code, DATEDIFF(CURDATE(), bi.due_date) days_late FROM book_issues bi JOIN books b ON b.id=bi.book_id JOIN users u ON u.id=bi.user_id WHERE bi.status IN ('Issued','Overdue') AND bi.due_date < CURDATE() ORDER BY bi.due_date ASC LIMIT 12");
$monthly = dbAll($conn, "SELECT DATE_FORMAT(issue_date,'%Y-%m') m, DATE_FORMAT(issue_date,'%b %Y') lbl, COUNT(*) c FROM book_issues WHERE issue_date >= DATE_SUB(CURDATE(), INTERVAL 5 MONTH) GROUP BY m, lbl ORDER BY m");
$recentIssues = dbAll($conn, "SELECT bi.*, b.title, u.name member_name FROM book_issues bi JOIN books b ON b.id=bi.book_id JOIN users u ON u.id=bi.user_id ORDER BY bi.created_at DESC LIMIT 10");

$query = $_GET; unset($query['export']);
if (get('export') === 'csv') {
    $out = [];
    foreach ($overdueList as $o) $out[] = [$o['title'], $o['member_name'], $o['user_code'], $o['issue_date'], $o['due_date'], $o['days_late'], $o['status'], $o['fine_amount']];
    downloadCsv('library_overdue_' . date('Ymd') . '.csv', ['Book', 'Member', 'Member Code', 'Issued', 'Due', 'Days Late', 'Status', 'Fine'], $out);
}

$focus = get('focus', 'all');
panelOpen('Library Overview', 'sidebar_admin.php', 'College-wide snapshot of the library: circulation, requests, overdue books and fines',
    '<a href="?export=csv" class="btn btn-sm btn-outline-success"><i class="bi bi-filetype-csv me-1"></i>Export Overdue</a><button class="btn btn-sm btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print</button>');
?>
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('purple', 'bi-book', (string)$totalTitles, 'Book Titles', $totalCopies . ' total copies') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('green', 'bi-check2-circle', (string)$available, 'Available Copies', $members . ' active borrowers') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('blue', 'bi-arrow-left-right', (string)$issued, 'Books On Loan', $totalCopies > 0 ? round(100 * $issued / $totalCopies) . '% of stock' : '—') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard($overdue > 0 ? 'red' : 'teal', 'bi-exclamation-triangle', (string)$overdue, 'Overdue Books', $overdue > 0 ? 'Follow up required' : 'All on time') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('orange', 'bi-inbox', (string)$pendingReq, 'Pending Requests', $pendingSuggestions . ' book suggestion(s)') ?></div>
  <div class="col-6 col-md-3 col-xl-2"><?= statCard('teal', 'bi-cash-coin', inr($unpaidFine), 'Unpaid Fines', inr($collectedFine) . ' collected') ?></div>
</div>

<ul class="nav nav-pills mb-3 no-print">
  <li class="nav-item"><a class="nav-link <?= $focus === 'all' ? 'active' : '' ?>" href="library_overview.php">Overview</a></li>
  <li class="nav-item"><a class="nav-link <?= $focus === 'requests' ? 'active' : '' ?>" href="?focus=requests">Pending Requests <span class="badge bg-warning text-dark ms-1"><?= $pendingReq ?></span></a></li>
  <li class="nav-item"><a class="nav-link <?= $focus === 'overdue' ? 'active' : '' ?>" href="?focus=overdue">Overdue <span class="badge bg-danger ms-1"><?= $overdue ?></span></a></li>
  <li class="nav-item"><a class="nav-link <?= $focus === 'fines' ? 'active' : '' ?>" href="?focus=fines">Unpaid Fines <span class="badge bg-secondary ms-1"><?= count($unpaidFines) ?></span></a></li>
</ul>

<?php if ($focus === 'all'): ?>
<div class="row g-3 mb-4">
  <div class="col-lg-8">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-graph-up text-warning me-2"></i>Books Issued — Last 6 Months</div>
      <div class="card-body"><div class="chart-box" style="height:250px;"><canvas id="libTrend"></canvas></div></div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-pie-chart text-warning me-2"></i>Collection by Category</div>
      <div class="card-body"><div class="chart-box" style="height:250px;"><canvas id="libCat"></canvas></div></div>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-trophy text-warning me-2"></i>Most Borrowed Titles</div>
      <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Book</th><th>Author</th><th>Copies</th><th>Available</th><th>Times Issued</th></tr></thead>
        <tbody>
        <?php foreach ($topBooks as $b): ?>
          <tr><td class="tiny fw-semibold"><?= e($b['title']) ?></td><td class="tiny"><?= e($b['author']) ?></td><td class="tiny"><?= (int)$b['total_copies'] ?></td><td class="tiny"><?= (int)$b['available_copies'] ?></td><td><span class="badge bg-primary"><?= (int)$b['times_issued'] ?></span></td></tr>
        <?php endforeach; ?>
        <?php if (!$topBooks): ?><tr><td colspan="5" class="text-center text-muted py-4">No books catalogued yet.</td></tr><?php endif; ?>
        </tbody>
      </table></div></div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-clock-history text-warning me-2"></i>Recent Issues</div>
      <div class="card-body p-0"><ul class="list-clean">
        <?php foreach ($recentIssues as $i): ?>
          <li><div class="d-flex justify-content-between align-items-start gap-2"><div><div class="fw-semibold tiny"><?= e($i['title']) ?></div><div class="text-muted tiny"><?= e($i['member_name']) ?> &middot; Issued <?= fmtDate($i['issue_date']) ?> &middot; Due <?= fmtDate($i['due_date']) ?></div></div><?= statusBadge($i['status']) ?></div></li>
        <?php endforeach; ?>
        <?php if (!$recentIssues): ?><li class="text-center text-muted py-4 tiny">No issues recorded yet.</li><?php endif; ?>
      </ul></div>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-lightbulb text-warning me-2"></i>Book Suggestions <span class="badge bg-warning text-dark ms-1"><?= $pendingSuggestions ?> pending</span></div>
      <div class="card-body p-0"><ul class="list-clean">
        <?php foreach ($suggestions as $s): ?>
          <li><div class="d-flex justify-content-between align-items-start gap-2"><div><div class="fw-semibold tiny"><?= e($s['title']) ?> <span class="text-muted fw-normal"><?= $s['author'] ? '&middot; ' . e($s['author']) : '' ?></span></div><div class="text-muted tiny">By <?= e($s['member_name']) ?> &middot; <?= fmtDate($s['created_at']) ?><?= $s['reason'] ? ' — ' . e(mb_strimwidth($s['reason'], 0, 70, '...')) : '' ?></div></div><?= statusBadge($s['status']) ?></div></li>
        <?php endforeach; ?>
        <?php if (!$suggestions): ?><li class="text-center text-muted py-4 tiny">No book suggestions received.</li><?php endif; ?>
      </ul></div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-bar-chart text-warning me-2"></i>Category-wise Stock</div>
      <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Category</th><th>Titles</th><th>Total Copies</th><th>Available</th><th>On Loan</th></tr></thead>
        <tbody>
        <?php foreach ($categories as $cat): $onLoan = (int)$cat['copies'] - (int)$cat['available']; ?>
          <tr><td class="tiny fw-semibold"><?= e($cat['name']) ?></td><td><?= (int)$cat['titles'] ?></td><td><?= (int)$cat['copies'] ?></td><td class="text-success fw-semibold"><?= (int)$cat['available'] ?></td><td class="text-primary fw-semibold"><?= $onLoan ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$categories): ?><tr><td colspan="5" class="text-center text-muted py-4">No categories yet.</td></tr><?php endif; ?>
        </tbody>
      </table></div></div>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($focus === 'all' || $focus === 'requests'): ?>
<div class="card mb-4" id="requests">
  <div class="card-header"><i class="bi bi-inbox text-warning me-2"></i>Pending Book Requests <span class="badge bg-warning text-dark ms-2"><?= count($pendingRequests) ?></span></div>
  <div class="card-body p-0">
    <?php if (!$pendingRequests): ?><div class="empty-state py-4"><i class="bi bi-check2-circle"></i>No pending book requests. All caught up!</div><?php endif; ?>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
      <thead><tr><th>Member</th><th>Book</th><th>Note</th><th>Requested</th><th>Decision</th></tr></thead>
      <tbody>
      <?php foreach ($pendingRequests as $r): ?>
        <tr>
          <td class="tiny"><div class="fw-semibold"><?= e($r['member_name']) ?></div><div class="text-muted"><code><?= e($r['user_code'] ?: '—') ?></code> &middot; <?= e(roleLabel($r['member_role'])) ?></div></td>
          <td class="tiny"><div class="fw-semibold"><?= e($r['title']) ?></div><div class="text-muted"><?= e($r['author']) ?></div></td>
          <td class="tiny"><?= e($r['note'] ?: '—') ?></td>
          <td class="tiny"><?= fmtDateTime($r['created_at']) ?></td>
          <td style="min-width:280px;">
            <form method="POST" class="d-flex flex-wrap gap-1 align-items-center mb-1">
              <?php csrfField(); ?><input type="hidden" name="action" value="decide_request"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button name="decision" value="Approved" class="btn btn-sm btn-success" onclick="return confirm('Approve and issue this book?')"><i class="bi bi-check2 me-1"></i>Approve &amp; Issue</button>
              <input type="text" name="reason" class="form-control form-control-sm" style="width:130px;" maxlength="255" placeholder="Reject reason">
              <button name="decision" value="Rejected" class="btn btn-sm btn-outline-danger" onclick="return confirm('Reject this request?')"><i class="bi bi-x-lg"></i></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
</div>
<?php endif; ?>

<?php if ($focus === 'all' || $focus === 'overdue'): ?>
<div class="card mb-4" id="overdue">
  <div class="card-header"><i class="bi bi-exclamation-triangle text-danger me-2"></i>Overdue Books <span class="badge bg-danger ms-2"><?= $overdue ?></span><a href="library_overview.php" class="btn btn-sm btn-outline-secondary ms-auto no-print"><i class="bi bi-arrow-clockwise me-1"></i>Refresh</a></div>
  <div class="card-body p-0">
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
      <thead><tr><th>Book</th><th>Borrower</th><th>Issued</th><th>Due</th><th>Days Late</th><th>Fine</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($overdueList as $o): ?>
        <tr>
          <td class="tiny fw-semibold"><?= e($o['title']) ?></td>
          <td class="tiny"><?= e($o['member_name']) ?><div class="text-muted"><code><?= e($o['user_code'] ?: '—') ?></code></div></td>
          <td class="tiny"><?= fmtDate($o['issue_date']) ?></td>
          <td class="tiny"><?= fmtDate($o['due_date']) ?></td>
          <td><span class="badge bg-danger"><?= (int)$o['days_late'] ?> day(s)</span></td>
          <td class="tiny fw-semibold"><?= inr($o['fine_amount']) ?></td>
          <td><?= statusBadge($o['status']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$overdueList): ?><tr><td colspan="7"><div class="empty-state"><i class="bi bi-check2-circle"></i>No overdue books right now.</div></td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
</div>
<?php endif; ?>

<?php if ($focus === 'all' || $focus === 'fines'): ?>
<div class="card mb-4" id="fines">
  <div class="card-header"><i class="bi bi-cash-coin text-warning me-2"></i>Unpaid Fines <span class="badge bg-secondary ms-2">Total <?= inr($unpaidFine) ?></span></div>
  <div class="card-body p-0">
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
      <thead><tr><th>Member</th><th>Book</th><th>Fine</th><th>Created</th><th>Action</th></tr></thead>
      <tbody>
      <?php foreach ($unpaidFines as $f): ?>
        <tr>
          <td class="tiny fw-semibold"><?= e($f['member_name']) ?></td>
          <td class="tiny"><?= e($f['title']) ?></td>
          <td class="fw-semibold text-danger"><?= inr($f['amount']) ?></td>
          <td class="tiny"><?= fmtDateTime($f['created_at']) ?></td>
          <td><form method="POST" onsubmit="return confirm('Mark this fine as paid at the library desk?')"><?php csrfField(); ?><input type="hidden" name="action" value="collect_fine"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="btn btn-sm btn-success"><i class="bi bi-cash me-1"></i>Mark Paid</button></form></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$unpaidFines): ?><tr><td colspan="5"><div class="empty-state"><i class="bi bi-check2-circle"></i>No unpaid fines.</div></td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
</div>
<?php endif; ?>
<?php
$js = '<script>(function(){'
    . 'var d=document.documentElement.getAttribute("data-theme")==="dark";var t=d?"#96A2B8":"#64748B",g=d?"rgba(255,255,255,.08)":"rgba(15,35,70,.07)";'
    . 'var lt=document.getElementById("libTrend");if(lt){new Chart(lt,{type:"line",data:{labels:' . json_encode(array_column($monthly, 'lbl')) . ',datasets:[{label:"Books Issued",data:' . json_encode(array_map('intval', array_column($monthly, 'c'))) . ',borderColor:"#7C5CE0",backgroundColor:"rgba(124,92,224,.15)",fill:true,tension:.35,pointRadius:4}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{color:t,precision:0},grid:{color:g}},x:{ticks:{color:t},grid:{display:false}}}}});}'
    . 'var lc=document.getElementById("libCat");if(lc){new Chart(lc,{type:"doughnut",data:{labels:' . json_encode(array_column($categories, 'name')) . ',datasets:[{data:' . json_encode(array_map('intval', array_column($categories, 'copies'))) . ',backgroundColor:["#1A3C6E","#1E8E4E","#E8903A","#7C5CE0","#1CA6B4","#DC3545","#6C757D"],borderWidth:2,borderColor:d?"#172233":"#fff"}]},options:{responsive:true,maintainAspectRatio:false,cutout:"60%",plugins:{legend:{position:"bottom",labels:{color:t,boxWidth:10,font:{size:11}}}}}});}'
    . '})();</script>';
panelClose($js);
?>
