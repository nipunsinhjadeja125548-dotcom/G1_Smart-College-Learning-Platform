<?php
require_once __DIR__ . '/../includes/init.php';

$roles = ['admin', 'student', 'faculty', 'library', 'transport'];

if (current_user()) {
    redirect(panel_home(current_user()['role']));
}

$selectedRole = $_GET['role'] ?? ($_POST['role'] ?? 'student');
if (!in_array($selectedRole, $roles, true)) {
    $selectedRole = 'student';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf(is_ajax());

    $ajax     = is_ajax();
    $role     = post('role');
    $email    = strtolower(post('email'));
    $password = (string) ($_POST['password'] ?? '');
    $errors   = [];

    if (!in_array($role, $roles, true)) {
        $errors[] = 'Please select a valid panel.';
    }
    if ($email === '' || !valid_email($email)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($password === '') {
        $errors[] = 'Please enter your password.';
    }

    if ($errors) {
        if ($ajax) {
            json_response(['success' => false, 'message' => implode(' ', $errors)], 422);
        }
        flash('danger', implode(' ', $errors));
        redirect('auth/login.php?role=' . urlencode((string) $role));
    }

    $user = fetch_one('SELECT * FROM users WHERE email = ? LIMIT 1', [$email]);

    if (!$user) {
        $msg = 'No account found with this email address.';
    } elseif ($user['role'] !== $role) {
        $msg = 'This account is registered under the ' . role_label($user['role']) . ' panel. Please select the ' . role_label($user['role']) . ' panel and try again.';
    } elseif (!password_verify($password, $user['password'])) {
        $msg = 'Incorrect password. Please try again.';
    } elseif ($user['status'] !== 'active') {
        $msg = 'Your account has been blocked by the administrator. Please contact the admin office.';
    } else {
        // Successful login
        session_regenerate_id(true);
        $_SESSION['user_id']   = (int) $user['id'];
        $_SESSION['user_role'] = $user['role'];
        unset($_SESSION['csrf_token']);
        csrf_token();

        q('UPDATE users SET last_login = NOW() WHERE id = ?', [(int) $user['id']]);
        log_activity('Login', role_label($user['role']) . ' logged in successfully', (int) $user['id'], $user['role']);

        if ($ajax) {
            json_response([
                'success'  => true,
                'message'  => 'Welcome back, ' . $user['full_name'] . '! Redirecting to your dashboard...',
                'redirect' => url(panel_home($user['role'])),
            ]);
        }
        flash('success', 'Welcome back, ' . $user['full_name'] . '!');
        redirect(panel_home($user['role']));
    }

    if ($ajax) {
        json_response(['success' => false, 'message' => $msg], 401);
    }
    flash('danger', $msg);
    redirect('auth/login.php?role=' . urlencode((string) $role));
}

$roleMeta = [
    'admin'     => ['label' => 'Admin', 'icon' => 'bi-shield-lock'],
    'student'   => ['label' => 'Student', 'icon' => 'bi-mortarboard'],
    'faculty'   => ['label' => 'Faculty', 'icon' => 'bi-person-video3'],
    'library'   => ['label' => 'Library', 'icon' => 'bi-book'],
    'transport' => ['label' => 'Transport', 'icon' => 'bi-bus-front'],
];
$flashes     = get_flashes();
$collegeName = setting('college_name', APP_NAME);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login &middot; <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body class="auth-body">

<div class="auth-wrapper">
    <!-- Hero side -->
    <div class="auth-hero">
        <div>
            <a href="<?= e(url('index.php')) ?>" class="hero-brand text-white">
                <span class="brand-logo"><i class="bi bi-mortarboard-fill"></i></span>
                <span>Smart College <small class="d-block fw-normal" style="font-size:10px;color:#a5b4fc;letter-spacing:.1em">LEARNING PLATFORM</small></span>
            </a>
            <h2>One portal for the entire college.</h2>
            <p>Sign in to your panel to access attendance, timetable, study material, exams, results, fees, library and transportation — all in one place.</p>
            <ul class="auth-features">
                <li><i class="bi bi-shield-check"></i> Role-based secure access for 5 panels</li>
                <li><i class="bi bi-lightning-charge"></i> AJAX powered, no page reload login</li>
                <li><i class="bi bi-graph-up-arrow"></i> Live dashboards with Chart.js analytics</li>
            </ul>
            <div class="auth-panels-preview">
                <span><i class="bi bi-shield-lock me-1"></i>Admin</span>
                <span><i class="bi bi-mortarboard me-1"></i>Student</span>
                <span><i class="bi bi-person-video3 me-1"></i>Faculty</span>
                <span><i class="bi bi-book me-1"></i>Library</span>
                <span><i class="bi bi-bus-front me-1"></i>Transport</span>
            </div>
        </div>
        <div class="auth-hero-foot">&copy; <?= date('Y') ?> <?= e($collegeName) ?></div>
    </div>

    <!-- Form side -->
    <div class="auth-card">
        <h3>Welcome back 👋</h3>
        <p class="auth-sub">Select your panel and login with your registered email and password.</p>

        <div id="formAlert" class="alert alert-danger py-2 small d-none" role="alert"><span></span></div>
        <?php foreach ($flashes as $f): ?>
            <div class="alert alert-<?= e(in_array($f['type'], ['success', 'danger', 'warning', 'info'], true) ? $f['type'] : 'info') ?> py-2 small"><?= e($f['message']) ?></div>
        <?php endforeach; ?>

        <form id="loginForm" method="post" action="" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="role" id="roleInput" value="<?= e($selectedRole) ?>">

            <label class="form-label">Login as</label>
            <div class="auth-role-grid">
                <?php foreach ($roleMeta as $rKey => $rMeta): ?>
                    <button type="button" class="auth-role-btn<?= $selectedRole === $rKey ? ' active' : '' ?>" data-role="<?= e($rKey) ?>">
                        <i class="bi <?= e($rMeta['icon']) ?>"></i>
                        <span><?= e($rMeta['label']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="mb-3">
                <label for="email" class="form-label">Email Address</label>
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-envelope text-muted"></i></span>
                    <input type="email" class="form-control" id="email" name="email" placeholder="you@college.edu" autocomplete="email" required>
                </div>
            </div>

            <div class="mb-3">
                <label for="password" class="form-label">Password</label>
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-lock text-muted"></i></span>
                    <input type="password" class="form-control" id="password" name="password" placeholder="Enter your password" autocomplete="current-password" required>
                    <button type="button" class="btn btn-outline-secondary" data-toggle-password="#password" tabindex="-1" aria-label="Show password"><i class="bi bi-eye"></i></button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100" id="loginBtn">
                <i class="bi bi-box-arrow-in-right me-1"></i> Login to Dashboard
            </button>
        </form>

        <div class="auth-switch">
            New to the platform? <a href="<?= e(url('auth/register.php?role=' . $selectedRole)) ?>">Create an account</a>
        </div>

        <div class="auth-demo-box">
            <strong><i class="bi bi-key me-1"></i>Demo accounts</strong><br>
            Admin: <code>admin@college.edu</code> / <code>Admin@123</code><br>
            Student / Faculty / Library / Transport: use your college email with password <code>Password@123</code><br>
            <span class="text-muted">Tip: select the matching panel above before logging in.</span>
        </div>
    </div>
</div>

<script src="<?= e(asset('vendor/jquery/jquery.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<script>
$(function () {
    var $form = $('#loginForm');
    var $btn = $('#loginBtn');
    var $alert = $('#formAlert');
    var btnHtml = $btn.html();

    function showAlert(type, msg) {
        $alert.removeClass('d-none alert-danger alert-success alert-warning').addClass('alert-' + type);
        $alert.find('span').text(msg);
    }
    function resetBtn() {
        $btn.prop('disabled', false).html(btnHtml);
    }

    $('.auth-role-btn').on('click', function () {
        $('.auth-role-btn').removeClass('active');
        $(this).addClass('active');
        $('#roleInput').val($(this).data('role'));
        history.replaceState(null, '', '?role=' + $(this).data('role'));
        $alert.addClass('d-none');
    });

    $form.on('submit', function (e) {
        e.preventDefault();
        var email = $.trim($('#email').val());
        var password = $('#password').val();

        if (!email || !password) {
            showAlert('danger', 'Please enter your email and password.');
            return;
        }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            showAlert('danger', 'Please enter a valid email address.');
            return;
        }

        $alert.addClass('d-none');
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>Signing in...');

        $.ajax({
            url: 'login.php',
            type: 'POST',
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            data: $form.serialize() + '&action=login'
        }).done(function (res) {
            if (res.success) {
                showAlert('success', res.message);
                $btn.html('<i class="bi bi-check2-circle me-1"></i> Success! Redirecting...');
                window.location.href = res.redirect;
            } else {
                showAlert('danger', res.message || 'Login failed.');
                resetBtn();
            }
        }).fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Something went wrong. Please try again.';
            showAlert('danger', msg);
            resetBtn();
        });
    });
});
</script>
</body>
</html>
