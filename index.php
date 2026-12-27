<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/functions.php';

if (isLoggedIn()) {
    redirectToDashboard();
}

$error = '';
$emailValue = '';
$msg = get('msg');
$brand = siteBrand($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isAjax = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') || isset($_POST['ajax']);

    if (!csrfValid()) {
        $error = 'Your session expired. Please refresh the page and try again.';
    } else {
        $email    = strtolower(post('email'));
        $password = (string)($_POST['password'] ?? '');
        $emailValue = post('email');

        if ($email === '' || $password === '') {
            $error = 'Please enter your email address and password.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            $user = dbOne(
                $conn,
                "SELECT id, name, email, password, role, user_code, profile_photo, is_active FROM users WHERE email = ? LIMIT 1",
                's',
                [$email]
            );

            if (!$user) {
                $error = 'Invalid email or password. Please try again.';
            } elseif (!(int)$user['is_active']) {
                $error = 'Your account has been blocked by the administrator. Please contact the college office.';
            } elseif (empty($user['password']) || !password_verify($password, $user['password'])) {
                $error = 'Invalid email or password. Please try again.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id']       = (int)$user['id'];
                $_SESSION['name']          = $user['name'];
                $_SESSION['email']         = $user['email'];
                $_SESSION['role']          = $user['role'];
                $_SESSION['user_code']     = $user['user_code'];
                $_SESSION['photo']         = $user['profile_photo'] ?: 'default.png';
                $_SESSION['last_activity'] = time();
                $_SESSION['ref_id']        = null;

                if ($user['role'] === 'student') {
                    $ref = dbOne($conn, "SELECT id FROM students WHERE user_id = ? LIMIT 1", 'i', [(int)$user['id']]);
                    $_SESSION['ref_id'] = $ref['id'] ?? null;
                } elseif ($user['role'] === 'faculty') {
                    $ref = dbOne($conn, "SELECT id FROM faculty WHERE user_id = ? LIMIT 1", 'i', [(int)$user['id']]);
                    $_SESSION['ref_id'] = $ref['id'] ?? null;
                }

                dbRun($conn, "UPDATE users SET last_login_at = NOW() WHERE id = ?", 'i', [(int)$user['id']]);
                logActivity($conn, 'Login', 'Auth', roleLabel($user['role']) . ' signed in');

                $redirect = roleHome($user['role']);
                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => true, 'redirect' => $redirect]);
                    exit();
                }
                header('Location: ' . $redirect);
                exit();
            }
        }
    }

    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $error]);
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login — <?= e($brand['name']) ?></title>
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
<button class="theme-toggle" id="themeToggle" title="Toggle dark mode" type="button" aria-label="Toggle theme">
  <i class="bi bi-moon-stars-fill" id="themeIcon"></i>
</button>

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

    <div class="auth-form-inner auth-form-wide">
      <div class="auth-form-header">
        <h1>Welcome back</h1>
        <p>Sign in with your college email and password</p>
      </div>

      <div class="auth-alert danger" id="loginAlert" style="<?= $error ? '' : 'display:none;' ?>">
        <i class="bi bi-exclamation-circle"></i><span id="loginAlertText"><?= e($error) ?></span>
      </div>
      <?php if ($msg && !$error): ?>
        <div class="auth-alert warning"><i class="bi bi-info-circle"></i><span><?= e($msg) ?></span></div>
      <?php endif; ?>

      <form method="POST" action="<?= BASE_URL ?>/index.php" id="loginForm" novalidate>
        <?php csrfField(); ?>

        <div class="form-group">
          <label for="email">Email address</label>
          <div class="input-wrap">
            <input type="email" name="email" id="email" class="form-control2" placeholder="you@college.test"
                   autocomplete="username" required value="<?= e($emailValue) ?>">
          </div>
        </div>

        <div class="form-group">
          <label for="password">Password</label>
          <div class="input-wrap">
            <input type="password" name="password" id="password" class="form-control2" placeholder="Enter your password"
                   autocomplete="current-password" required>
            <button class="pwd-toggle2" type="button" id="togglePwd" aria-label="Show password">
              <i class="bi bi-eye" id="eyeIcon"></i>
            </button>
          </div>
        </div>

        <div class="form-row-between">
          <span class="demo-hint"><i class="bi bi-info-circle me-1"></i>Demo password: <code>root</code></span>
          <a href="<?= BASE_URL ?>/forgot_password.php">Forgot password?</a>
        </div>

        <button type="submit" class="btn-auth" id="loginBtn">Sign in</button>
      </form>

      <div class="auth-switch">
        Accounts are created by the college administration.
      </div>
    </div>
  </div>

  <div class="auth-illustration-panel">
    <?php require __DIR__ . '/includes/partials/auth_illustration.php'; ?>
    <div class="auth-illustration-caption">
      <strong>One portal, every side of campus</strong>
      Academics, attendance, library, transport and more — all in one smart place.
    </div>
  </div>
</div>
</div>

<script src="<?= BASE_URL ?>/assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script>
(function () {
  var pwd = document.getElementById('password');
  var eye = document.getElementById('eyeIcon');
  document.getElementById('togglePwd').addEventListener('click', function () {
    if (pwd.type === 'password') { pwd.type = 'text'; eye.className = 'bi bi-eye-slash'; }
    else { pwd.type = 'password'; eye.className = 'bi bi-eye'; }
  });

  var themeToggle = document.getElementById('themeToggle');
  var themeIcon = document.getElementById('themeIcon');
  function applyThemeIcon(theme) { themeIcon.className = theme === 'dark' ? 'bi bi-sun-fill' : 'bi bi-moon-stars-fill'; }
  applyThemeIcon(document.documentElement.getAttribute('data-theme') || 'light');
  themeToggle.addEventListener('click', function () {
    var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', next);
    localStorage.setItem('theme', next);
    applyThemeIcon(next);
  });

  var alertBox = document.getElementById('loginAlert');
  var alertText = document.getElementById('loginAlertText');
  function showAlert(msg) { alertText.textContent = msg; alertBox.style.display = 'flex'; }
  function hideAlert() { alertBox.style.display = 'none'; }

  var form = document.getElementById('loginForm');
  var btn = document.getElementById('loginBtn');
  form.addEventListener('submit', async function (e) {
    e.preventDefault();
    hideAlert();
    var email = document.getElementById('email');
    if (!email.value.trim() || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) {
      showAlert('Please enter a valid email address.'); email.focus(); return;
    }
    if (!pwd.value) { showAlert('Please enter your password.'); pwd.focus(); return; }

    btn.disabled = true;
    var oldText = btn.innerHTML;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Signing in...';
    try {
      var fd = new FormData(form);
      fd.append('ajax', '1');
      var res = await fetch(form.action, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      var data = await res.json();
      if (data.success) {
        btn.innerHTML = '<i class="bi bi-check-circle me-2"></i>Redirecting...';
        window.location.href = data.redirect;
        return;
      }
      showAlert(data.message || 'Unable to sign in.');
    } catch (err) {
      showAlert('Something went wrong. Please check your connection and try again.');
    }
    btn.disabled = false;
    btn.innerHTML = oldText;
  });
})();
</script>
</body>
</html>
