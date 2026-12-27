<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mailer.php';

if (isLoggedIn()) redirectToDashboard();

$brand   = siteBrand($conn);
$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $user = dbOne($conn, "SELECT id, name, email FROM users WHERE email = ? AND is_active = 1 LIMIT 1", 's', [$email]);

        // Always show the same success message whether or not the email exists,
        // so attackers cannot probe which addresses are registered.
        $success = 'If an account with that email exists, a password reset link has been sent to it.';

        if ($user) {
            $rawToken  = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);
            $expiresAt = date('Y-m-d H:i:s', time() + PASSWORD_RESET_EXPIRY);

            dbRun($conn, "DELETE FROM password_resets WHERE user_id = ?", 'i', [(int)$user['id']]);
            dbRun($conn, "INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?,?,?)", 'iss', [(int)$user['id'], $tokenHash, $expiresAt]);

            $resetLink = BASE_URL . '/reset_password.php?token=' . $rawToken;
            $subject = $brand['name'] . ' — Reset your password';
            $safeName = htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8');
            $safeApp  = htmlspecialchars($brand['name'], ENT_QUOTES, 'UTF-8');
            $safeLink = htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8');
            $mins = (int)(PASSWORD_RESET_EXPIRY / 60);
            $body = '
                <div style="font-family: Arial, sans-serif; max-width: 480px; margin: auto;">
                    <h2>Reset your password</h2>
                    <p>Hi ' . $safeName . ',</p>
                    <p>We received a request to reset your ' . $safeApp . ' password. Click the button below to choose a new one. This link expires in ' . $mins . ' minutes.</p>
                    <p style="margin: 24px 0;">
                        <a href="' . $safeLink . '" style="background:#1A3C6E;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;">Reset Password</a>
                    </p>
                    <p>If the button doesn\'t work, copy and paste this link into your browser:<br>' . $safeLink . '</p>
                    <p>If you didn\'t request this, you can safely ignore this email.</p>
                </div>';
            sendMail($user['email'], $user['name'], $subject, $body);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Forgot Password — <?= e($brand['name']) ?></title>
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
        <h1>Forgot password?</h1>
        <p>Enter your email and we'll send you a reset link.</p>
      </div>

      <?php if ($error): ?>
        <div class="auth-alert danger"><i class="bi bi-exclamation-circle"></i><span><?= e($error) ?></span></div>
      <?php endif; ?>
      <?php if ($success): ?>
        <div class="auth-alert warning"><i class="bi bi-info-circle"></i><span><?= e($success) ?></span></div>
      <?php endif; ?>

      <?php if (!$success): ?>
      <form method="POST" action="" novalidate>
        <?php csrfField(); ?>
        <div class="form-group">
          <label for="email">Email</label>
          <div class="input-wrap">
            <input type="email" name="email" id="email" class="form-control2"
                   placeholder="Enter your registered email" required maxlength="150"
                   value="<?= e((string)($_POST['email'] ?? '')) ?>">
          </div>
        </div>
        <button type="submit" class="btn-auth">Send reset link</button>
      </form>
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
