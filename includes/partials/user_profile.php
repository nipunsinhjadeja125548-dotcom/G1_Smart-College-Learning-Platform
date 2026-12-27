<?php
/**
 * Shared profile & password page.
 * Set before requiring:
 *   $profileRole (admin|faculty|library|transport)
 *   $profileSidebar (sidebar_admin.php etc.)
 *   $profileTitle (defaults to My Profile)
 *   $profileExtraHtml (optional extra info card)
 */
require_once __DIR__ . '/../bootstrap.php';

$profileRole = $profileRole ?? ($_SESSION['role'] ?? '');
requireRole($profileRole, 'profile');
$u = currentUser();
$pageTitle = $profileTitle ?? 'My Profile';
$scriptFile = basename($_SERVER['SCRIPT_NAME'] ?? 'profile.php');
$selfUrl = '/' . $profileRole . '/' . $scriptFile;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
    verifyCsrf();
    $name  = post('name');
    $phone = post('phone');
    if (mb_strlen($name) < 3 || mb_strlen($name) > 100) {
        flashRedirect('error', 'Please enter a valid full name (3–100 characters).', $selfUrl);
    }
    if ($phone !== '' && !preg_match('/^[0-9]{10,15}$/', $phone)) {
        flashRedirect('error', 'Please enter a valid mobile number (10–15 digits).', $selfUrl);
    }
    $photoName = null;
    if (!empty($_FILES['photo']['name'])) {
        $photoName = uploadFile($_FILES['photo'], 'avatars');
        if (!$photoName) {
            flashRedirect('error', 'Photo upload failed. Use JPG/PNG under 5 MB.', $selfUrl);
        }
    }
    if ($photoName !== null) {
        dbRun($conn, "UPDATE users SET name = ?, phone = ?, profile_photo = ? WHERE id = ?", 'sssi', [$name, $phone, $photoName, (int)$u['id']]);
        $_SESSION['photo'] = $photoName;
    } else {
        dbRun($conn, "UPDATE users SET name = ?, phone = ? WHERE id = ?", 'ssi', [$name, $phone, (int)$u['id']]);
    }
    $_SESSION['name'] = $name;
    logActivity($conn, 'Updated Profile', 'Profile', 'Updated personal details');
    flashRedirect('success', 'Profile updated successfully.', $selfUrl);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    verifyCsrf();
    $old = (string)($_POST['old_password'] ?? '');
    $new = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    $row = dbOne($conn, "SELECT password FROM users WHERE id = ? LIMIT 1", 'i', [(int)$u['id']]);
    if (!$row || empty($row['password']) || !password_verify($old, $row['password'])) {
        flashRedirect('error', 'Current password is incorrect.', $selfUrl);
    }
    if (strlen($new) < 6) {
        flashRedirect('error', 'New password must be at least 6 characters long.', $selfUrl);
    }
    if ($new !== $confirm) {
        flashRedirect('error', 'New passwords do not match.', $selfUrl);
    }
    dbRun($conn, "UPDATE users SET password = ? WHERE id = ?", 'si', [password_hash($new, PASSWORD_BCRYPT), (int)$u['id']]);
    logActivity($conn, 'Changed Password', 'Profile', 'Password changed from profile page');
    flashRedirect('success', 'Password changed successfully.', $selfUrl);
}

$profile = dbOne($conn, "SELECT id, name, email, phone, profile_photo, user_code, role, created_at, last_login_at FROM users WHERE id = ? LIMIT 1", 'i', [(int)$u['id']]);
$avatar = ($profile['profile_photo'] === 'default.png' || !$profile['profile_photo'])
    ? BASE_URL . '/assets/img/default.png'
    : UPLOAD_URL . 'avatars/' . $profile['profile_photo'];

include __DIR__ . '/../layout/header.php';
include __DIR__ . '/../layout/' . $profileSidebar;
?>
<div class="d-flex"><div class="main-content w-100"><div class="content-wrapper">
<?php showFlash(); ?>
<div class="row g-3">
  <div class="col-lg-4">
    <div class="card text-center mb-3">
      <div class="card-body py-4">
        <img src="<?= e($avatar) ?>" class="rounded-circle mb-3" width="96" height="96" style="object-fit:cover;border:3px solid var(--accent);" onerror="this.src='<?= BASE_URL ?>/assets/img/default.png'">
        <h5 class="mb-1"><?= e($profile['name']) ?></h5>
        <div class="text-muted tiny"><?= e($profile['email']) ?></div>
        <div class="badge bg-primary mt-2 role-badge"><?= e(roleLabel($profile['role'])) ?></div>
        <?php if (!empty($profile['user_code'])): ?><div class="text-muted tiny mt-2"><code><?= e($profile['user_code']) ?></code></div><?php endif; ?>
        <div class="text-muted tiny mt-2">Member since <?= fmtDate($profile['created_at']) ?></div>
      </div>
    </div>
    <?php if (!empty($profileExtraHtml)) echo $profileExtraHtml; ?>
    <div class="card">
      <div class="card-header"><i class="bi bi-lock text-warning me-2"></i>Change Password</div>
      <div class="card-body">
        <form method="POST">
          <?php csrfField(); ?><input type="hidden" name="change_password" value="1">
          <div class="mb-2"><label class="form-label">Current Password</label><input type="password" name="old_password" class="form-control" required></div>
          <div class="mb-2"><label class="form-label">New Password</label><input type="password" name="new_password" class="form-control" required minlength="6"></div>
          <div class="mb-3"><label class="form-label">Confirm New Password</label><input type="password" name="confirm_password" class="form-control" required minlength="6"></div>
          <button class="btn btn-warning w-100 fw-semibold"><i class="bi bi-key me-1"></i>Change Password</button>
        </form>
      </div>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="card">
      <div class="card-header"><i class="bi bi-person-gear text-warning me-2"></i>Edit Profile</div>
      <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
          <?php csrfField(); ?><input type="hidden" name="update" value="1">
          <div class="row g-3">
            <div class="col-md-6"><label class="form-label">Full Name</label><input type="text" name="name" class="form-control" value="<?= e($profile['name']) ?>" required></div>
            <div class="col-md-6"><label class="form-label">Email</label><input type="email" class="form-control" value="<?= e($profile['email']) ?>" readonly></div>
            <div class="col-md-6"><label class="form-label">Phone / Mobile</label><input type="text" name="phone" class="form-control" value="<?= e($profile['phone'] ?? '') ?>" maxlength="15"></div>
            <div class="col-md-6"><label class="form-label">ID / Code</label><input type="text" class="form-control" value="<?= e($profile['user_code'] ?? '—') ?>" readonly></div>
            <div class="col-md-6"><label class="form-label">Last Login</label><input type="text" class="form-control" value="<?= e(fmtDateTime($profile['last_login_at'] ?? null)) ?>" readonly></div>
            <div class="col-md-6"><label class="form-label">Profile Photo <span class="text-muted fw-normal">(JPG/PNG, max 5 MB)</span></label><input type="file" name="photo" class="form-control" accept=".jpg,.jpeg,.png"></div>
            <div class="col-12"><button class="btn btn-warning fw-semibold"><i class="bi bi-save me-1"></i>Save Changes</button></div>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
</div></div></div>
<?php include __DIR__ . '/../layout/footer.php'; ?>
