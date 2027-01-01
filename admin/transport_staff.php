<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'transport_staff');
$u = currentUser();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = post('action');

    if ($action === 'save') {
        $id = (int)post('id'); $name = post('name'); $email = strtolower(post('email')); $phone = post('phone');
        $code = strtoupper(post('user_code')); $active = post('is_active') === '0' ? 0 : 1;
        if (mb_strlen($name) < 3) flashRedirect('error', 'Full name must be at least 3 characters.', 'transport_staff.php');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) flashRedirect('error', 'Enter a valid email address.', 'transport_staff.php');
        if ($code === '' || !preg_match('/^[A-Z0-9-]{3,30}$/', $code)) flashRedirect('error', 'Staff code must be 3–30 letters, digits or hyphens.', 'transport_staff.php');
        if ($phone !== '' && !preg_match('/^[0-9]{10,15}$/', $phone)) flashRedirect('error', 'Phone must be 10–15 digits.', 'transport_staff.php');

        if ($id > 0) {
            $cur = dbOne($conn, "SELECT * FROM users WHERE id=? AND role='transport'", 'i', [$id]);
            if (!$cur) flashRedirect('error', 'Transport staff member not found.', 'transport_staff.php');
            if (dbOne($conn, "SELECT id FROM users WHERE email=? AND id<>?", 'si', [$email, $id])) flashRedirect('error', 'Email is already used by another account.', 'transport_staff.php?edit=' . $id);
            if (dbOne($conn, "SELECT id FROM users WHERE user_code=? AND id<>?", 'si', [$code, $id])) flashRedirect('error', 'Staff code already in use.', 'transport_staff.php?edit=' . $id);
            dbRun($conn, "UPDATE users SET name=?, email=?, phone=?, user_code=?, is_active=? WHERE id=?", 'ssssii', [$name, $email, $phone, $code, $active, $id]);
            logActivity($conn, 'Updated Transport Staff', 'Transport Staff', $name . ' (' . $code . ')');
            flashRedirect('success', 'Transport staff account updated.', 'transport_staff.php');
        }
        if (dbOne($conn, "SELECT id FROM users WHERE email=?", 's', [$email])) flashRedirect('error', 'Email is already registered.', 'transport_staff.php');
        if (dbOne($conn, "SELECT id FROM users WHERE user_code=?", 's', [$code])) flashRedirect('error', 'Staff code already in use.', 'transport_staff.php');
        $passPlain = post('password') ?: 'root';
        if (strlen($passPlain) < 4) flashRedirect('error', 'Password must be at least 4 characters.', 'transport_staff.php');
        dbInsert($conn, "INSERT INTO users (name, email, password, role, user_code, phone, is_active) VALUES (?,?,?,'transport',?,?,?)", 'sssssi', [$name, $email, password_hash($passPlain, PASSWORD_BCRYPT), $code, $phone, $active]);
        logActivity($conn, 'Added Transport Staff', 'Transport Staff', $name . ' (' . $code . ')');
        flashRedirect('success', 'Transport staff account created. Initial password: ' . $passPlain, 'transport_staff.php');
    }

    if ($action === 'toggle') {
        $id = (int)post('id');
        $row = dbOne($conn, "SELECT * FROM users WHERE id=? AND role='transport'", 'i', [$id]);
        if ($row) {
            $new = (int)$row['is_active'] ? 0 : 1;
            dbRun($conn, "UPDATE users SET is_active=? WHERE id=?", 'ii', [$new, $id]);
            logActivity($conn, $new ? 'Activated Transport Staff' : 'Blocked Transport Staff', 'Transport Staff', $row['name']);
            flashRedirect('success', $row['name'] . ' has been ' . ($new ? 'activated' : 'blocked') . '.', 'transport_staff.php');
        }
        flashRedirect('error', 'Staff member not found.', 'transport_staff.php');
    }

    if ($action === 'reset_password') {
        $id = (int)post('id');
        $row = dbOne($conn, "SELECT * FROM users WHERE id=? AND role='transport'", 'i', [$id]);
        if ($row) {
            dbRun($conn, "UPDATE users SET password=? WHERE id=?", 'si', [password_hash('root', PASSWORD_BCRYPT), $id]);
            logActivity($conn, 'Reset Transport Staff Password', 'Transport Staff', $row['name']);
            flashRedirect('success', 'Password for ' . $row['name'] . ' has been reset to "root".', 'transport_staff.php');
        }
        flashRedirect('error', 'Staff member not found.', 'transport_staff.php');
    }

    if ($action === 'delete') {
        $id = (int)post('id');
        $row = dbOne($conn, "SELECT * FROM users WHERE id=? AND role='transport'", 'i', [$id]);
        if ($row) {
            dbRun($conn, "DELETE FROM users WHERE id=?", 'i', [$id]);
            logActivity($conn, 'Deleted Transport Staff', 'Transport Staff', $row['name']);
            flashRedirect('success', 'Transport staff account deleted.', 'transport_staff.php');
        }
        flashRedirect('error', 'Staff member not found.', 'transport_staff.php');
    }
}

$q = get('q');
$where = "WHERE role='transport'"; $types = ''; $params = [];
if ($q !== '') { $like = '%' . $q . '%'; $where .= " AND (name LIKE ? OR email LIKE ? OR user_code LIKE ? OR phone LIKE ?)"; $types = 'ssss'; $params = [$like, $like, $like, $like]; }
$staff = dbAll($conn, "SELECT u.*, (SELECT COUNT(*) FROM bus_passes bp WHERE bp.issued_by=u.id) passes_issued, (SELECT COUNT(*) FROM bus_pass_requests r WHERE r.decided_by=u.id) requests_decided, (SELECT COUNT(*) FROM bus_maintenance m WHERE m.recorded_by=u.id) maint_logged FROM users u $where ORDER BY u.name", $types, $params);
$activeCount = count(array_filter($staff, fn($s) => (int)$s['is_active'] === 1));

if (get('export') === 'csv') {
    $out = [];
    foreach ($staff as $s) $out[] = [$s['user_code'], $s['name'], $s['email'], $s['phone'], (int)$s['is_active'] ? 'Active' : 'Blocked', $s['passes_issued'], $s['requests_decided'], $s['maint_logged'], $s['last_login_at']];
    downloadCsv('transport_staff_' . date('Ymd') . '.csv', ['Staff Code', 'Name', 'Email', 'Phone', 'Status', 'Passes Issued', 'Requests Decided', 'Maintenance Logged', 'Last Login'], $out);
}

$edit = isset($_GET['edit']) ? dbOne($conn, "SELECT * FROM users WHERE id=? AND role='transport'", 'i', [(int)$_GET['edit']]) : null;
$e = $edit ?: ['id' => 0, 'name' => '', 'email' => '', 'phone' => '', 'user_code' => '', 'is_active' => 1];

panelOpen('Transport Staff Management', 'sidebar_admin.php', 'Create and manage transport office staff accounts and monitor their activity',
    '<a href="?export=csv" class="btn btn-sm btn-outline-success"><i class="bi bi-filetype-csv me-1"></i>Export CSV</a>');
?>
<div class="row g-3 mb-3">
  <div class="col-6 col-md-3"><?= statCard('teal', 'bi-person-vcard', (string)count($staff), 'Transport Staff', $activeCount . ' active') ?></div>
  <div class="col-6 col-md-3"><?= statCard('blue', 'bi-card-heading', (string)array_sum(array_map(fn($s) => (int)$s['passes_issued'], $staff)), 'Passes Issued', 'All time') ?></div>
  <div class="col-6 col-md-3"><?= statCard('green', 'bi-check2-square', (string)array_sum(array_map(fn($s) => (int)$s['requests_decided'], $staff)), 'Requests Decided', 'Approved / rejected') ?></div>
  <div class="col-6 col-md-3"><?= statCard('orange', 'bi-tools', (string)array_sum(array_map(fn($s) => (int)$s['maint_logged'], $staff)), 'Maintenance Logged', 'Service, repair, fuel') ?></div>
</div>

<div class="row g-3">
  <div class="col-xl-4">
    <div class="card">
      <div class="card-header d-flex align-items-center"><i class="bi bi-person-plus text-warning me-2"></i><?= $edit ? 'Edit Transport Staff' : 'Add Transport Staff' ?><?php if ($edit): ?><a href="transport_staff.php" class="btn btn-sm btn-outline-secondary ms-auto">Cancel</a><?php endif; ?></div>
      <div class="card-body"><form method="POST">
        <?php csrfField(); ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
        <div class="mb-2"><label class="form-label">Full Name <span class="text-danger">*</span></label><input type="text" name="name" class="form-control" required minlength="3" maxlength="100" value="<?= e($e['name']) ?>"></div>
        <div class="mb-2"><label class="form-label">Email <span class="text-danger">*</span></label><input type="email" name="email" class="form-control" required value="<?= e($e['email']) ?>"></div>
        <div class="row g-2 mb-2">
          <div class="col-6"><label class="form-label">Staff Code <span class="text-danger">*</span></label><input type="text" name="user_code" class="form-control" required pattern="[A-Za-z0-9-]{3,30}" value="<?= e($e['user_code']) ?>" placeholder="TRN002"></div>
          <div class="col-6"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control" pattern="[0-9]{10,15}" value="<?= e($e['phone'] ?? '') ?>"></div>
        </div>
        <?php if (!$edit): ?><div class="mb-2"><label class="form-label">Initial Password</label><input type="text" name="password" class="form-control" value="root" maxlength="50"></div><?php endif; ?>
        <div class="mb-3"><label class="form-label">Account Status</label><select name="is_active" class="form-select"><option value="1" <?= (int)$e['is_active'] === 1 ? 'selected' : '' ?>>Active</option><option value="0" <?= (int)$e['is_active'] === 0 ? 'selected' : '' ?>>Blocked</option></select></div>
        <button class="btn btn-warning w-100 fw-semibold"><i class="bi bi-save me-1"></i><?= $edit ? 'Update Staff' : 'Create Transport Staff' ?></button>
      </form></div>
    </div>
  </div>
  <div class="col-xl-8">
    <div class="card mb-3"><div class="card-body py-3">
      <form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
        <input type="text" name="q" class="form-control form-control-sm" style="max-width:240px;" placeholder="Name, email, code or phone" value="<?= e($q) ?>">
        <button class="btn btn-sm btn-primary"><i class="bi bi-search me-1"></i>Search</button>
        <?php if ($q !== ''): ?><a href="transport_staff.php" class="btn btn-sm btn-outline-secondary">Reset</a><?php endif; ?>
        <span class="badge bg-secondary ms-auto"><?= count($staff) ?> staff</span>
      </form>
    </div></div>
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Staff Member</th><th>Contact</th><th>Activity</th><th>Last Login</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($staff as $s): ?>
          <tr>
            <td><div class="fw-semibold tiny"><?= e($s['name']) ?></div><div class="text-muted" style="font-size:.72rem;"><code><?= e($s['user_code']) ?></code> &middot; <?= e($s['email']) ?></div></td>
            <td class="tiny"><?= e($s['phone'] ?: '—') ?></td>
            <td class="tiny"><?= (int)$s['passes_issued'] ?> pass(es) issued<div class="text-muted"><?= (int)$s['requests_decided'] ?> request(s) decided &middot; <?= (int)$s['maint_logged'] ?> maintenance</div></td>
            <td class="tiny"><?= $s['last_login_at'] ? fmtDateTime($s['last_login_at']) : '<span class="text-muted">Never</span>' ?></td>
            <td><?= activeBadge($s['is_active']) ?></td>
            <td class="text-nowrap">
              <a href="?edit=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="bi bi-pencil"></i></a>
              <form method="POST" class="d-inline" onsubmit="return confirm('Change account status for <?= e($s['name']) ?>?')"><?php csrfField(); ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm btn-outline-<?= (int)$s['is_active'] ? 'warning' : 'success' ?>" title="<?= (int)$s['is_active'] ? 'Block' : 'Activate' ?>"><i class="bi bi-<?= (int)$s['is_active'] ? 'slash-circle' : 'check-circle' ?>"></i></button></form>
              <form method="POST" class="d-inline" onsubmit="return confirm('Reset password of <?= e($s['name']) ?> to root?')"><?php csrfField(); ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm btn-outline-secondary" title="Reset password"><i class="bi bi-key"></i></button></form>
              <form method="POST" class="d-inline" onsubmit="return confirm('Delete transport staff account <?= e($s['name']) ?>?')"><?php csrfField(); ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm btn-outline-danger" title="Delete"><i class="bi bi-trash"></i></button></form>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$staff): ?><tr><td colspan="6"><div class="empty-state"><i class="bi bi-person-vcard"></i>No transport staff accounts found.</div></td></tr><?php endif; ?>
        </tbody>
      </table>
    </div></div></div>
  </div>
</div>
<?php panelClose(); ?>
