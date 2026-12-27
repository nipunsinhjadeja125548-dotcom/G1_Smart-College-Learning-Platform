<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (isLoggedIn()) redirectToDashboard();

$brand      = siteBrand($conn);
$error      = '';
$tokenValid = false;
$rawToken   = trim((string)($_GET['token'] ?? ($_POST['token'] ?? '')));
$reset      = null;

if ($rawToken === '' || !preg_match('/^[a-f0-9]{64}$/i', $rawToken)) {
    $error = 'Invalid or missing reset link.';
} else {
    $tokenHash = hash('sha256', $rawToken);
    $reset = dbOne($conn, "SELECT pr.id, pr.user_id, pr.expires_at, pr.used, u.name, u.email
        FROM password_resets pr JOIN users u ON u.id = pr.user_id
        WHERE pr.token_hash = ? ORDER BY pr.id DESC LIMIT 1", 's', [$tokenHash]);
    if (!$reset) {
        $error = 'This reset link is invalid.';
    } elseif ((int)$reset['used'] === 1) {
        $error = 'This reset link has already been used. Please request a new one.';
    } elseif (strtotime($reset['expires_at']) < time()) {
        $error = 'This reset link has expired. Please request a new one.';
    } else {
        $tokenValid = true;
    }
}

if ($tokenValid && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['confirm_password'] ?? '');
    if (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $conn->begin_transaction();
        try {
            dbRun($conn, "UPDATE users SET password = ? WHERE id = ?", 'si', [password_hash($password, PASSWORD_BCRYPT), (int)$reset['user_id']]);
            dbRun($conn, "UPDATE password_resets SET used = 1 WHERE user_id = ?", 'i', [(int)$reset['user_id']]);
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            $error = 'We could not reset your password right now. Please try again.';
        }
        if ($error === '') {
            logActivity($conn, 'Password Reset', 'Auth', 'Password reset via email link');
            header('Location: ' . BASE_URL . '/index.php?msg=' . urlencode('Password reset successfully. Please sign in.'));
            exit();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reset Password — <?= e($brand['name']) ?></title>
  <script>
    (function () {
      var saved = localStorage.getItem('theme');
      var theme = saved || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
      document.documentElement.setAttribute('data-theme', theme);
    })();
  </script>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/vendor/bootstrap/css/bootstrap.min.css">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/vendor/bootstrap-icons/bootstrap-icons.css">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/auth.css">
</head>
<body>
<div class="auth-shell">
<div class="auth-page">

  <div class="auth-form-panel">
    <div class="auth-logo">
      <?php if ($brand['logo'] !== ''): ?>
        <img src="<?= e($brand['logo']) ?>" alt="<?= e($brand['name']) ?>" class="brand-img" onerror="this.style.display='none'">
      <?php else: ?>
        <div class="brand-mark"><i class="bi bi-mortarboard-fill"></i></div>
      <?php endif; ?>
      <div>
        <span class="word"><?= e($brand['name']) ?></span>
        <?php if ($brand['tagline'] !== ''): ?><span class="brand-tagline"><?= e($brand['tagline']) ?></span><?php endif; ?>
      </div>
    </div>

    <div class="auth-form-inner">
      <div class="auth-form-header">
        <h1>Reset password</h1>
        <p>Choose a new password for your account.</p>
      </div>

      <?php if ($error): ?>
        <div class="auth-alert danger"><i class="bi bi-exclamation-circle"></i><span><?= e($error) ?></span></div>
      <?php endif; ?>

      <?php if ($tokenValid): ?>
      <form method="POST" action="" novalidate>
        <?php csrfField(); ?>
        <input type="hidden" name="token" value="<?= e($rawToken) ?>">
        <div class="form-group">
          <label for="password">New password</label>
          <div class="input-wrap">
            <input type="password" name="password" id="password" class="form-control2"
                   placeholder="At least 6 characters" required minlength="6" maxlength="72" autocomplete="new-password">
          </div>
        </div>
        <div class="form-group">
          <label for="confirm_password">Confirm new password</label>
          <div class="input-wrap">
            <input type="password" name="confirm_password" id="confirm_password" class="form-control2"
                   placeholder="Re-enter new password" required minlength="6" maxlength="72" autocomplete="new-password">
          </div>
        </div>
        <button type="submit" class="btn-auth">Reset password</button>
      </form>
      <?php else: ?>
        <div class="auth-switch" style="margin-top:0;">
          <a href="<?= BASE_URL ?>/forgot_password.php">Request a new reset link</a>
        </div>
      <?php endif; ?>

      <div class="auth-switch">
        <a href="<?= BASE_URL ?>/index.php"><i class="bi bi-arrow-left"></i> Back to sign in</a>
      </div>
    </div>
  </div>

  <div class="auth-illustration-panel">
    <?php require __DIR__ . '/includes/partials/auth_illustration.php'; ?>
    <div class="auth-illustration-caption">
      <strong>One portal, every side of campus</strong>
      Attendance, results, timetables, library and transport — all in one place.
    </div>
  </div>

</div>
</div>
</body>
</html>
