<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'system_settings');
$u = currentUser();

$keys = ['college_name', 'college_tagline', 'college_logo', 'currency', 'library_loan_days', 'library_fine_per_day', 'library_max_books', 'pass_validity_months'];
$settings = [];
foreach ($keys as $k) $settings[$k] = getSetting($conn, $k, '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'general') {
        $name = post('college_name'); $tagline = post('college_tagline'); $currency = strtoupper(post('currency', 'INR'));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) flashRedirect('error', 'College name must be 2–120 characters.', 'system_settings.php');
        if (mb_strlen($tagline) > 180) flashRedirect('error', 'Tagline must not exceed 180 characters.', 'system_settings.php');
        if (!preg_match('/^[A-Z]{3}$/', $currency)) flashRedirect('error', 'Currency must be a 3-letter code (e.g. INR).', 'system_settings.php');

        setSetting($conn, 'college_name', $name);
        setSetting($conn, 'college_tagline', $tagline);
        setSetting($conn, 'currency', $currency);

        $logo = $settings['college_logo'];
        if (post('remove_logo') === '1') {
            if ($logo !== '' && str_starts_with($logo, 'settings/')) deleteUpload($logo);
            $logo = '';
        }
        if (!empty($_FILES['logo']['name'])) {
            $up = uploadFile($_FILES['logo'], 'settings');
            if (!$up) flashRedirect('error', 'Logo upload failed. Use JPG/PNG under 5 MB.', 'system_settings.php');
            if ($logo !== '' && str_starts_with($logo, 'settings/')) deleteUpload($logo);
            $logo = 'settings/' . $up;
        }
        setSetting($conn, 'college_logo', $logo);
        logActivity($conn, 'Updated General Settings', 'Settings', $name . ' (' . $currency . ')');
        flashRedirect('success', 'General settings saved.', 'system_settings.php');
    }

    if ($action === 'library') {
        $loan = (int)post('library_loan_days'); $fine = (float)post('library_fine_per_day'); $max = (int)post('library_max_books');
        if ($loan < 1 || $loan > 90) flashRedirect('error', 'Loan period must be between 1 and 90 days.', 'system_settings.php?tab=library');
        if ($fine < 0 || $fine > 1000) flashRedirect('error', 'Fine per day must be between 0 and 1000.', 'system_settings.php?tab=library');
        if ($max < 1 || $max > 20) flashRedirect('error', 'Maximum books per member must be between 1 and 20.', 'system_settings.php?tab=library');
        setSetting($conn, 'library_loan_days', (string)$loan);
        setSetting($conn, 'library_fine_per_day', (string)$fine);
        setSetting($conn, 'library_max_books', (string)$max);
        logActivity($conn, 'Updated Library Settings', 'Settings', $loan . ' days loan, ₹' . $fine . '/day fine, max ' . $max . ' books');
        flashRedirect('success', 'Library rules updated.', 'system_settings.php?tab=library');
    }

    if ($action === 'transport') {
        $months = (int)post('pass_validity_months');
        if ($months < 1 || $months > 36) flashRedirect('error', 'Pass validity must be between 1 and 36 months.', 'system_settings.php?tab=transport');
        setSetting($conn, 'pass_validity_months', (string)$months);
        logActivity($conn, 'Updated Transport Settings', 'Settings', 'Bus pass validity: ' . $months . ' month(s)');
        flashRedirect('success', 'Transport settings updated.', 'system_settings.php?tab=transport');
    }

    if ($action === 'maintenance') {
        $do = post('do');
        if ($do === 'prune_logs') {
            $days = max(7, min(365, (int)post('days')));
            $deleted = dbRun($conn, "DELETE FROM activity_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)", 'i', [$days]);
            logActivity($conn, 'Pruned Activity Logs', 'Settings', 'Removed ' . $deleted . ' entries older than ' . $days . ' days');
            flashRedirect('success', $deleted . ' old activity log entries removed.', 'system_settings.php?tab=maintenance');
        }
        if ($do === 'mark_overdue') {
            $c1 = dbRun($conn, "UPDATE fees SET status='Overdue' WHERE status='Pending' AND due_date < CURDATE()");
            $conn->query("UPDATE bus_passes SET status='Expired' WHERE status='Active' AND valid_to < CURDATE()");
            logActivity($conn, 'Ran Fee Overdue Sync', 'Settings', $c1 . ' college fee record(s) marked overdue');
            flashRedirect('success', 'Sync complete: ' . $c1 . ' college fee record(s) marked overdue and expired bus passes updated.', 'system_settings.php?tab=maintenance');
        }
        if ($do === 'clear_cache') {
            $conn->query("DELETE FROM password_resets WHERE expires_at < NOW()");
            logActivity($conn, 'Cleared Expired Reset Tokens', 'Settings', 'Expired password reset tokens removed');
            flashRedirect('success', 'Expired password reset tokens cleared.', 'system_settings.php?tab=maintenance');
        }
    }
}

$tab = in_array(get('tab'), ['general', 'library', 'transport', 'maintenance'], true) ? get('tab') : 'general';
$settings = [];
foreach ($keys as $k) $settings[$k] = getSetting($conn, $k, '');

$tableCounts = [];
foreach (['users', 'students', 'faculty', 'courses', 'exams', 'books', 'routes', 'fees', 'transport_fees', 'announcements', 'activity_logs'] as $t) {
    $tableCounts[$t] = (int)(dbOne($conn, "SELECT COUNT(*) c FROM `$t`")['c'] ?? 0);
}
$dbName = (string)(dbOne($conn, "SELECT DATABASE() d")['d'] ?? '');
$dbSize = (float)(dbOne($conn, "SELECT ROUND(SUM(data_length + index_length)/1024/1024, 2) s FROM information_schema.TABLES WHERE table_schema = DATABASE()")['s'] ?? 0);
$oldestLog = dbOne($conn, "SELECT MIN(created_at) m, COUNT(*) c FROM activity_logs");
$logCount = (int)($oldestLog['c'] ?? 0);
$logoUrl = $settings['college_logo'] !== '' ? (str_starts_with($settings['college_logo'], 'http') ? $settings['college_logo'] : uploadUrl($settings['college_logo'])) : '';

panelOpen('System Settings', 'sidebar_admin.php', 'College identity, module rules, maintenance tools and system information');
?>
<ul class="nav nav-tabs mb-3">
  <li class="nav-item"><a class="nav-link <?= $tab === 'general' ? 'active' : '' ?>" href="system_settings.php"><i class="bi bi-building-gear me-1"></i>General</a></li>
  <li class="nav-item"><a class="nav-link <?= $tab === 'library' ? 'active' : '' ?>" href="?tab=library"><i class="bi bi-book me-1"></i>Library Rules</a></li>
  <li class="nav-item"><a class="nav-link <?= $tab === 'transport' ? 'active' : '' ?>" href="?tab=transport"><i class="bi bi-bus-front me-1"></i>Transport Rules</a></li>
  <li class="nav-item"><a class="nav-link <?= $tab === 'maintenance' ? 'active' : '' ?>" href="?tab=maintenance"><i class="bi bi-tools me-1"></i>Maintenance &amp; Info</a></li>
</ul>

<?php if ($tab === 'general'): ?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="card">
      <div class="card-header"><i class="bi bi-building text-warning me-2"></i>College Identity</div>
      <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
          <?php csrfField(); ?><input type="hidden" name="action" value="general">
          <div class="row g-3">
            <div class="col-md-6"><label class="form-label">College Name <span class="text-danger">*</span></label><input type="text" name="college_name" class="form-control" required minlength="2" maxlength="120" value="<?= e($settings['college_name']) ?>"></div>
            <div class="col-md-6"><label class="form-label">Tagline / Motto</label><input type="text" name="college_tagline" class="form-control" maxlength="180" value="<?= e($settings['college_tagline']) ?>"></div>
            <div class="col-md-6"><label class="form-label">Currency Code <span class="text-danger">*</span></label><input type="text" name="currency" class="form-control" required pattern="[A-Za-z]{3}" maxlength="3" value="<?= e($settings['currency'] ?: 'INR') ?>"><div class="form-text tiny">3-letter ISO code. Amounts are formatted with the ₹ symbol.</div></div>
            <div class="col-12">
              <label class="form-label">College Logo <span class="text-muted fw-normal">(JPG/PNG, max 5 MB)</span></label>
              <div class="d-flex flex-wrap align-items-center gap-3">
                <div class="border rounded d-flex align-items-center justify-content-center" style="width:96px;height:96px;background:var(--secondary);overflow:hidden;">
                  <?php if ($logoUrl): ?><img src="<?= e($logoUrl) ?>" alt="Logo" style="max-width:100%;max-height:100%;object-fit:contain;"><?php else: ?><i class="bi bi-image fs-2 text-muted"></i><?php endif; ?>
                </div>
                <div class="flex-grow-1" style="min-width:220px;">
                  <input type="file" name="logo" class="form-control" accept=".jpg,.jpeg,.png">
                  <?php if ($settings['college_logo'] !== ''): ?><div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_logo" value="1" id="rmLogo"><label class="form-check-label tiny" for="rmLogo">Remove current logo</label></div><?php endif; ?>
                </div>
              </div>
            </div>
            <div class="col-12"><button class="btn btn-warning fw-semibold"><i class="bi bi-save me-1"></i>Save General Settings</button></div>
          </div>
        </form>
      </div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-shield-lock text-warning me-2"></i>Access &amp; Security Notes</div>
      <div class="card-body tiny text-muted">
        <p><i class="bi bi-check2-circle text-success me-1"></i>All passwords are stored using bcrypt hashing.</p>
        <p><i class="bi bi-check2-circle text-success me-1"></i>Every POST form is protected with a CSRF token.</p>
        <p><i class="bi bi-check2-circle text-success me-1"></i>Sessions expire after <?= (int)(SESSION_TIMEOUT / 60) ?> minutes of inactivity.</p>
        <p class="mb-0"><i class="bi bi-info-circle me-1"></i>New accounts are created by the administrator from the management pages — public self-registration is disabled.</p>
      </div>
    </div>
    <div class="card">
      <div class="card-header"><i class="bi bi-toggle-on text-warning me-2"></i>Quick Links</div>
      <div class="card-body d-grid gap-2">
        <a href="role_access.php" class="btn btn-outline-primary btn-sm text-start"><i class="bi bi-shield-lock me-2"></i>Role &amp; Access Control</a>
        <a href="activity_logs.php" class="btn btn-outline-secondary btn-sm text-start"><i class="bi bi-clock-history me-2"></i>Activity Logs</a>
        <a href="notices.php" class="btn btn-outline-secondary btn-sm text-start"><i class="bi bi-megaphone me-2"></i>Publish a Notice</a>
      </div>
    </div>
  </div>
</div>

<?php elseif ($tab === 'library'): ?>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="card">
      <div class="card-header"><i class="bi bi-book text-warning me-2"></i>Library Circulation Rules</div>
      <div class="card-body">
        <form method="POST">
          <?php csrfField(); ?><input type="hidden" name="action" value="library">
          <div class="mb-3"><label class="form-label">Loan Period (days) <span class="text-danger">*</span></label><input type="number" name="library_loan_days" class="form-control" required min="1" max="90" value="<?= e($settings['library_loan_days'] ?: '14') ?>"><div class="form-text tiny">Due date = issue date + this many days. Used when issuing books from requests and at the desk.</div></div>
          <div class="mb-3"><label class="form-label">Fine per Day (₹) <span class="text-danger">*</span></label><input type="number" name="library_fine_per_day" class="form-control" required min="0" max="1000" step="0.5" value="<?= e($settings['library_fine_per_day'] ?: '2') ?>"><div class="form-text tiny">Charged for each day a book is kept past its due date.</div></div>
          <div class="mb-3"><label class="form-label">Maximum Books per Member <span class="text-danger">*</span></label><input type="number" name="library_max_books" class="form-control" required min="1" max="20" value="<?= e($settings['library_max_books'] ?: '4') ?>"><div class="form-text tiny">Members cannot request or borrow more than this many books at the same time.</div></div>
          <button class="btn btn-warning fw-semibold"><i class="bi bi-save me-1"></i>Save Library Rules</button>
        </form>
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="card">
      <div class="card-header"><i class="bi bi-info-circle text-warning me-2"></i>Current Rule Summary</div>
      <div class="card-body">
        <ul class="list-clean">
          <li class="d-flex justify-content-between"><span class="text-muted tiny">Loan period</span><strong><?= (int)$settings['library_loan_days'] ?> day(s)</strong></li>
          <li class="d-flex justify-content-between"><span class="text-muted tiny">Fine per day late</span><strong><?= inr((float)$settings['library_fine_per_day']) ?></strong></li>
          <li class="d-flex justify-content-between"><span class="text-muted tiny">Borrowing limit</span><strong><?= (int)$settings['library_max_books'] ?> book(s)</strong></li>
          <li class="d-flex justify-content-between"><span class="text-muted tiny">Books on loan now</span><strong><?= (int)(dbOne($conn, "SELECT COUNT(*) c FROM book_issues WHERE status IN ('Issued','Overdue')")['c'] ?? 0) ?></strong></li>
          <li class="d-flex justify-content-between"><span class="text-muted tiny">Unpaid fines</span><strong class="text-danger"><?= inr((float)(dbOne($conn, "SELECT COALESCE(SUM(amount),0) s FROM fines WHERE paid=0")['s'] ?? 0)) ?></strong></li>
        </ul>
        <div class="tiny text-muted mt-2"><i class="bi bi-lightbulb me-1"></i>Changes apply to new issues only; existing due dates are not changed.</div>
      </div>
    </div>
  </div>
</div>

<?php elseif ($tab === 'transport'): ?>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="card">
      <div class="card-header"><i class="bi bi-bus-front text-warning me-2"></i>Bus Pass Rules</div>
      <div class="card-body">
        <form method="POST">
          <?php csrfField(); ?><input type="hidden" name="action" value="transport">
          <div class="mb-3"><label class="form-label">Bus Pass Validity (months) <span class="text-danger">*</span></label><input type="number" name="pass_validity_months" class="form-control" required min="1" max="36" value="<?= e($settings['pass_validity_months'] ?: '6') ?>"><div class="form-text tiny">New passes are valid from the issue date for this many months. Passes past their valid-to date are marked Expired automatically.</div></div>
          <button class="btn btn-warning fw-semibold"><i class="bi bi-save me-1"></i>Save Transport Rules</button>
        </form>
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="card">
      <div class="card-header"><i class="bi bi-info-circle text-warning me-2"></i>Current Transport Summary</div>
      <div class="card-body">
        <ul class="list-clean">
          <li class="d-flex justify-content-between"><span class="text-muted tiny">Pass validity</span><strong><?= (int)$settings['pass_validity_months'] ?> month(s)</strong></li>
          <li class="d-flex justify-content-between"><span class="text-muted tiny">Active bus passes</span><strong><?= (int)(dbOne($conn, "SELECT COUNT(*) c FROM bus_passes WHERE status='Active'")['c'] ?? 0) ?></strong></li>
          <li class="d-flex justify-content-between"><span class="text-muted tiny">Pending pass requests</span><strong class="text-warning"><?= (int)(dbOne($conn, "SELECT COUNT(*) c FROM bus_pass_requests WHERE status='Pending'")['c'] ?? 0) ?></strong></li>
          <li class="d-flex justify-content-between"><span class="text-muted tiny">Pending transport fees</span><strong class="text-danger"><?= inr((float)(dbOne($conn, "SELECT COALESCE(SUM(amount),0) s FROM transport_fees WHERE status='Pending'")['s'] ?? 0)) ?></strong></li>
        </ul>
      </div>
    </div>
  </div>
</div>

<?php else: ?>
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3"><?= statCard('blue', 'bi-database', e($dbName ?: '—'), 'Database', number_format($dbSize, 2) . ' MB used') ?></div>
  <div class="col-6 col-md-3"><?= statCard('green', 'bi-code-slash', PHP_VERSION, 'PHP Version', 'MySQLi driver') ?></div>
  <div class="col-6 col-md-3"><?= statCard('orange', 'bi-clock-history', number_format($logCount), 'Activity Log Entries', $oldestLog && $oldestLog['m'] ? 'Since ' . fmtDate($oldestLog['m']) : 'No logs yet') ?></div>
  <div class="col-6 col-md-3"><?= statCard('purple', 'bi-app-indicator', 'v' . APP_VERSION, 'App Version', APP_NAME) ?></div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-magic text-warning me-2"></i>Quick Maintenance</div>
      <div class="card-body d-grid gap-3">
        <form method="POST" onsubmit="return confirm('Mark all college fees past their due date as Overdue and expire old bus passes?')">
          <?php csrfField(); ?><input type="hidden" name="action" value="maintenance"><input type="hidden" name="do" value="mark_overdue">
          <button class="btn btn-outline-warning w-100 fw-semibold"><i class="bi bi-arrow-repeat me-1"></i>Sync Overdue Fees &amp; Expired Passes</button>
        </form>
        <form method="POST" class="border rounded p-3" onsubmit="return confirm('Delete activity log entries older than the selected number of days?')">
          <?php csrfField(); ?><input type="hidden" name="action" value="maintenance"><input type="hidden" name="do" value="prune_logs">
          <label class="form-label">Prune Activity Logs Older Than</label>
          <div class="input-group input-group-sm mb-2"><input type="number" name="days" class="form-control" min="7" max="365" value="90"><span class="input-group-text">days</span></div>
          <button class="btn btn-outline-danger btn-sm w-100"><i class="bi bi-trash me-1"></i>Prune Logs</button>
        </form>
        <form method="POST" onsubmit="return confirm('Clear expired password reset tokens?')">
          <?php csrfField(); ?><input type="hidden" name="action" value="maintenance"><input type="hidden" name="do" value="clear_cache">
          <button class="btn btn-outline-secondary w-100"><i class="bi bi-key me-1"></i>Clear Expired Password Reset Tokens</button>
        </form>
      </div>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-table text-warning me-2"></i>Database Overview</div>
      <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Table</th><th>Records</th><th>Purpose</th></tr></thead>
        <tbody>
        <?php
        $purpose = [
            'users' => 'All login accounts across the five roles',
            'students' => 'Student academic profiles',
            'faculty' => 'Faculty profiles and designations',
            'courses' => 'Course catalogue',
            'exams' => 'Scheduled exams and result status',
            'books' => 'Library book catalogue and stock',
            'routes' => 'Transport routes and fees',
            'fees' => 'Student fee bills and receipts',
            'transport_fees' => 'Bus pass fee bills',
            'announcements' => 'Notices & announcements',
            'activity_logs' => 'Audit trail of user actions',
        ];
        foreach ($tableCounts as $t => $c): ?>
          <tr><td class="tiny"><code><?= e($t) ?></code></td><td><span class="badge bg-primary"><?= number_format($c) ?></span></td><td class="tiny text-muted"><?= e($purpose[$t]) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div></div>
    </div>
  </div>
</div>
<?php endif; ?>
<?php panelClose(); ?>
