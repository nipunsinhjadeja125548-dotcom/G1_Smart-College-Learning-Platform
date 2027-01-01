<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('faculty', 'library');
$u = currentUser();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');
    if ($action === 'request_book') {
        $bookId = (int)post('book_id');
        $note = post('note');
        $book = dbOne($conn, "SELECT * FROM books WHERE id=?", 'i', [$bookId]);
        if (!$book) flashRedirect('error', 'Book not found.', 'library.php');
        if ((int)$book['available_copies'] < 1) flashRedirect('error', 'No copies are currently available. Try again after a return.', 'library.php');
        $dupe = dbOne($conn, "SELECT id FROM book_requests WHERE user_id=? AND book_id=? AND status IN ('Pending','Approved')", 'ii', [(int)$u['id'], $bookId]);
        if ($dupe) flashRedirect('error', 'You already have a pending request for this book.', 'library.php');
        $issued = dbOne($conn, "SELECT id FROM book_issues WHERE user_id=? AND book_id=? AND status IN ('Issued','Overdue')", 'ii', [(int)$u['id'], $bookId]);
        if ($issued) flashRedirect('error', 'You already have a copy of this book issued.', 'library.php');
        dbInsert($conn, "INSERT INTO book_requests (user_id, book_id, status, note) VALUES (?,?,'Pending',?)", 'iis', [(int)$u['id'], $bookId, $note]);
        foreach (dbAll($conn, "SELECT id FROM users WHERE role='library' AND is_active=1") as $lib) {
            notifyUser($conn, (int)$lib['id'], 'New book request', $u['name'] . ' requested "' . $book['title'] . '".');
        }
        logActivity($conn, 'Requested Book', 'Library', $book['title']);
        flashRedirect('success', 'Request submitted. Collect the book from the library desk once approved.', 'library.php');
    }
    if ($action === 'suggest_book') {
        $title = post('title'); $author = post('author'); $reason = post('reason');
        if (mb_strlen($title) < 2) flashRedirect('error', 'Please enter the book title you want to suggest.', 'library.php');
        dbInsert($conn, "INSERT INTO book_suggestions (user_id, title, author, reason, status) VALUES (?,?,?,?,'Pending')", 'isss', [(int)$u['id'], $title, $author, $reason]);
        logActivity($conn, 'Suggested Book', 'Library', $title);
        flashRedirect('success', 'Thank you! Your suggestion has been sent to the library.', 'library.php');
    }
}

$q = get('q');
$where = "WHERE 1=1";
$types = ''; $params = [];
if ($q !== '') {
    $where .= " AND (b.title LIKE ? OR b.author LIKE ? OR b.isbn LIKE ?)";
    $like = '%' . $q . '%'; $types = 'sss'; $params = [$like, $like, $like];
}
$books = dbAll($conn, "SELECT b.*, c.name category_name FROM books b LEFT JOIN book_categories c ON c.id=b.category_id $where ORDER BY b.title", $types, $params);
$myIssues = dbAll($conn, "SELECT bi.*, b.title, b.author, (SELECT paid FROM fines f WHERE f.issue_id=bi.id) fine_paid, (SELECT amount FROM fines f WHERE f.issue_id=bi.id) fine_amount FROM book_issues bi JOIN books b ON b.id=bi.book_id WHERE bi.user_id=? ORDER BY FIELD(bi.status,'Overdue','Issued','Returned'), bi.issue_date DESC", 'i', [(int)$u['id']]);
$myRequests = dbAll($conn, "SELECT br.*, b.title, b.author FROM book_requests br JOIN books b ON b.id=br.book_id WHERE br.user_id=? ORDER BY br.created_at DESC", 'i', [(int)$u['id']]);
$myFines = dbAll($conn, "SELECT f.*, b.title FROM fines f JOIN book_issues bi ON bi.id=f.issue_id JOIN books b ON b.id=bi.book_id WHERE f.user_id=? ORDER BY f.paid ASC, f.created_at DESC", 'i', [(int)$u['id']]);
$mySuggestions = dbAll($conn, "SELECT * FROM book_suggestions WHERE user_id=? ORDER BY created_at DESC", 'i', [(int)$u['id']]);
$loanDays = (int)getSetting($conn, 'library_loan_days', '14');
$maxBooks = (int)getSetting($conn, 'library_max_books', '4');
$activeCount = count(array_filter($myIssues, fn($x) => in_array($x['status'], ['Issued', 'Overdue'], true)));

panelOpen('Library', 'sidebar_faculty.php', 'Search the catalogue, borrow books and track your loans');
?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="card mb-3">
      <div class="card-header d-flex flex-wrap align-items-center gap-2"><i class="bi bi-book text-warning me-2"></i>Catalogue
        <form method="GET" class="ms-auto d-flex gap-2"><input type="text" name="q" class="form-control form-control-sm" style="width:200px;" placeholder="Title, author, ISBN" value="<?= e($q) ?>"><button class="btn btn-sm btn-primary">Search</button></form>
      </div>
      <div class="card-body p-0"><div class="table-responsive" style="max-height:520px;overflow-y:auto;">
        <table class="table table-hover align-middle mb-0">
          <thead><tr><th>Book</th><th>Category / Rack</th><th>Available</th><th>Action</th></tr></thead>
          <tbody>
          <?php foreach ($books as $b): ?>
            <tr>
              <td><div class="fw-semibold tiny"><?= e($b['title']) ?></div><div class="text-muted" style="font-size:.72rem;"><?= e($b['author']) ?> &middot; <?= e($b['isbn']) ?></div></td>
              <td class="tiny"><?= e($b['category_name'] ?? '—') ?><div class="text-muted">Rack <?= e($b['rack_number'] ?: '—') ?></div></td>
              <td><?= (int)$b['available_copies'] > 0 ? '<span class="badge bg-success">' . (int)$b['available_copies'] . ' / ' . (int)$b['total_copies'] . '</span>' : '<span class="badge bg-danger">All issued</span>' ?></td>
              <td>
                <?php if ((int)$b['available_copies'] > 0): ?>
                  <form method="POST" class="d-flex gap-1">
                    <?php csrfField(); ?><input type="hidden" name="action" value="request_book"><input type="hidden" name="book_id" value="<?= (int)$b['id'] ?>">
                    <input type="text" name="note" class="form-control form-control-sm" style="width:90px;" placeholder="Note" maxlength="200">
                    <button class="btn btn-sm btn-warning" title="Request this book"><i class="bi bi-hand-index"></i></button>
                  </form>
                <?php else: ?><span class="tiny text-muted">Unavailable</span><?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$books): ?><tr><td colspan="4" class="text-center text-muted py-4">No books match your search.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div></div>
      <div class="card-footer tiny text-muted">Loan period: <?= $loanDays ?> days &middot; Limit: <?= $maxBooks ?> books &middot; You currently have <?= $activeCount ?> book(s) on loan.</div>
    </div>

    <div class="card">
      <div class="card-header"><i class="bi bi-lightbulb text-warning me-2"></i>Suggest a Book</div>
      <div class="card-body"><form method="POST" class="row g-2 align-items-end">
        <?php csrfField(); ?><input type="hidden" name="action" value="suggest_book">
        <div class="col-md-4"><label class="form-label">Title</label><input type="text" name="title" class="form-control form-control-sm" required maxlength="200"></div>
        <div class="col-md-3"><label class="form-label">Author</label><input type="text" name="author" class="form-control form-control-sm" maxlength="150"></div>
        <div class="col-md-3"><label class="form-label">Why this book?</label><input type="text" name="reason" class="form-control form-control-sm" maxlength="500"></div>
        <div class="col-md-2"><button class="btn btn-sm btn-warning w-100 fw-semibold">Suggest</button></div>
      </form></div>
      <?php if ($mySuggestions): ?><div class="card-body p-0 border-top"><ul class="list-clean">
        <?php foreach ($mySuggestions as $s): ?><li class="d-flex justify-content-between align-items-center"><div><div class="fw-semibold tiny"><?= e($s['title']) ?></div><div class="text-muted tiny"><?= e($s['author'] ?: '—') ?> &middot; <?= fmtDate($s['created_at']) ?></div></div><?= statusBadge($s['status']) ?></li><?php endforeach; ?>
      </ul></div><?php endif; ?>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-bookmark-check text-warning me-2"></i>My Borrowed Books</div>
      <div class="card-body p-0">
        <?php if (!$myIssues): ?><div class="empty-state py-4"><i class="bi bi-book"></i>No borrowing history yet.</div><?php endif; ?>
        <ul class="list-clean">
          <?php foreach ($myIssues as $i): $late = in_array($i['status'], ['Issued', 'Overdue'], true) && $i['due_date'] < date('Y-m-d'); ?>
            <li class="d-flex justify-content-between align-items-start gap-2">
              <div><div class="fw-semibold tiny"><?= e($i['title']) ?></div><div class="text-muted tiny">Issued <?= fmtDate($i['issue_date']) ?> &middot; Due <?= fmtDate($i['due_date']) ?><?= $i['return_date'] ? ' &middot; Returned ' . fmtDate($i['return_date']) : '' ?></div>
              <?php if ($i['fine_amount'] !== null && (float)$i['fine_amount'] > 0): ?><div class="tiny <?= (int)$i['fine_paid'] ? 'text-success' : 'text-danger' ?>">Fine: <?= inr($i['fine_amount']) ?> (<?= (int)$i['fine_paid'] ? 'paid' : 'unpaid — pay at library desk' ?>)</div><?php endif; ?></div>
              <div class="text-end"><?= statusBadge($i['status']) ?><?= $late ? '<div class="tiny text-danger mt-1">Overdue</div>' : '' ?></div>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-inbox text-warning me-2"></i>My Requests</div>
      <div class="card-body p-0"><ul class="list-clean">
        <?php foreach ($myRequests as $r): ?><li class="d-flex justify-content-between align-items-center gap-2"><div><div class="fw-semibold tiny"><?= e($r['title']) ?></div><div class="text-muted tiny">Requested <?= fmtDate($r['created_at']) ?><?= $r['rejection_reason'] ? ' &middot; ' . e($r['rejection_reason']) : '' ?></div></div><?= statusBadge($r['status']) ?></li><?php endforeach; ?>
        <?php if (!$myRequests): ?><li class="text-center text-muted py-3 tiny">No requests placed yet.</li><?php endif; ?>
      </ul></div>
    </div>
    <div class="card">
      <div class="card-header"><i class="bi bi-cash-coin text-warning me-2"></i>My Fines</div>
      <div class="card-body p-0"><ul class="list-clean">
        <?php foreach ($myFines as $f): ?><li class="d-flex justify-content-between align-items-center gap-2"><div><div class="fw-semibold tiny"><?= e($f['title']) ?></div><div class="text-muted tiny"><?= $f['paid_date'] ? 'Paid ' . fmtDate($f['paid_date']) . ' &middot; ' . e($f['receipt_no']) : 'Pay at the library desk' ?></div></div><div class="text-end"><div class="fw-semibold tiny"><?= inr($f['amount']) ?></div><?= (int)$f['paid'] ? '<span class="badge bg-success">Paid</span>' : '<span class="badge bg-danger">Unpaid</span>' ?></div></li><?php endforeach; ?>
        <?php if (!$myFines): ?><li class="text-center text-muted py-3 tiny">No fines on record.</li><?php endif; ?>
      </ul></div>
    </div>
  </div>
</div>
<?php panelClose(); ?>
