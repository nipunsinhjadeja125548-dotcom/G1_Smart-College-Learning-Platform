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

function identifier_label(string $role): string
{
    return match ($role) {
        'student' => 'Enrollment Number',
        'admin'   => 'Admin ID',
        default   => 'Employee ID',
    };
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf(is_ajax());

    $ajax      = is_ajax();
    $role      = post('role');
    $fullName  = post('full_name');
    $email     = strtolower(post('email'));
    $mobileRaw = post('mobile');
    $identifier = strtoupper(post('identifier'));
    $password  = (string) ($_POST['password'] ?? '');
    $confirm   = (string) ($_POST['confirm_password'] ?? '');
    $setupCode = post('setup_code');
    $deptId    = int_post('department_id', 0);
    $semester  = int_post('semester', 0);

    $errors = [];

    if (!in_array($role, $roles, true)) {
        $errors[] = 'Please select a valid panel.';
    }
    if (mb_strlen($fullName) < 3) {
        $errors[] = 'Please enter your full name (at least 3 characters).';
    }
    if (!valid_email($email)) {
        $errors[] = 'Please enter a valid email address.';
    }

    $mobile = normalize_mobile($mobileRaw);
    if (strlen($mobile) === 12 && str_starts_with($mobile, '91')) {
        $mobile = substr($mobile, 2);
    }
    if (!preg_match('/^[6-9]\d{9}$/', $mobile)) {
        $errors[] = 'Please enter a valid 10-digit mobile number.';
    }
    if (!preg_match('/^[A-Z0-9\-\/]{3,30}$/', $identifier)) {
        $errors[] = identifier_label($role) . ' must be 3–30 characters (letters, numbers, - or / only).';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters long.';
    }
    if ($password !== $confirm) {
        $errors[] = 'Password and confirm password do not match.';
    }

    if (in_array($role, ['student', 'faculty'], true)) {
        if ($deptId <= 0 || !fetch_value('SELECT id FROM departments WHERE id = ?', [$deptId])) {
            $errors[] = 'Please select a valid department.';
        }
    } else {
        $deptId = 0;
    }

    if ($role === 'student') {
        if ($semester < 1 || $semester > 8) {
            $errors[] = 'Please select a valid semester (1–8).';
        }
    } else {
        $semester = 0;
    }

    if ($role === 'admin') {
        $expectedCode = (string) setting('admin_setup_code', 'ADMIN2026');
        if ($setupCode === '' || !hash_equals($expectedCode, $setupCode)) {
            $errors[] = 'Invalid admin setup code. Please contact the college administrator.';
        }
    }

    if (!$errors) {
        if (fetch_value('SELECT id FROM users WHERE email = ?', [$email])) {
            $errors[] = 'This email address is already registered. Please login instead.';
        }
        if (fetch_value('SELECT id FROM users WHERE mobile = ?', [$mobile])) {
            $errors[] = 'This mobile number is already registered.';
        }
        if (fetch_value('SELECT id FROM users WHERE identifier = ?', [$identifier])) {
            $errors[] = 'This ' . strtolower(identifier_label($role)) . ' is already registered.';
        }
    }

    if ($errors) {
        if ($ajax) {
            json_response(['success' => false, 'message' => implode(' ', $errors), 'errors' => $errors], 422);
        }
        flash('danger', implode(' ', $errors));
        redirect('auth/register.php?role=' . urlencode((string) $role));
    }

    try {
        q(
            'INSERT INTO users (role, full_name, email, mobile, identifier, password, department_id, semester, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $role,
                $fullName,
                $email,
                $mobile,
                $identifier,
                password_hash($password, PASSWORD_DEFAULT),
                $deptId > 0 ? $deptId : null,
                $semester > 0 ? $semester : null,
                'active',
            ]
        );
        $newId = (int) db()->lastInsertId();
        log_activity('Registration', role_label($role) . ' account registered: ' . $fullName . ' (' . $identifier . ')', $newId, $role);

        $loginUrl = url('auth/login.php?role=' . $role);
        if ($ajax) {
            json_response([
                'success'  => true,
                'message'  => 'Registration successful! Redirecting you to the login page...',
                'redirect' => $loginUrl,
            ]);
        }
        flash('success', 'Registration successful! Please login with your email and password.');
        redirect('auth/login.php?role=' . $role);
    } catch (Throwable $ex) {
        $msg = 'Registration failed. Please try again. (' . $ex->getMessage() . ')';
        if ($ajax) {
            json_response(['success' => false, 'message' => $msg], 500);
        }
        flash('danger', $msg);
        redirect('auth/register.php?role=' . urlencode((string) $role));
    }
}

$roleMeta = [
    'admin'     => ['label' => 'Admin', 'icon' => 'bi-shield-lock'],
    'student'   => ['label' => 'Student', 'icon' => 'bi-mortarboard'],
    'faculty'   => ['label' => 'Faculty', 'icon' => 'bi-person-video3'],
    'library'   => ['label' => 'Library', 'icon' => 'bi-book'],
    'transport' => ['label' => 'Transport', 'icon' => 'bi-bus-front'],
];
$depts       = departments();
$flashes     = get_flashes();
$collegeName = setting('college_name', APP_NAME);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Register &middot; <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body class="auth-body">

<div class="auth-wrapper auth-register">
    <!-- Hero side -->
    <div class="auth-hero">
        <div>
            <a href="<?= e(url('index.php')) ?>" class="hero-brand text-white">
                <span class="brand-logo"><i class="bi bi-mortarboard-fill"></i></span>
                <span>Smart College <small class="d-block fw-normal" style="font-size:10px;color:#a5b4fc;letter-spacing:.1em">LEARNING PLATFORM</small></span>
            </a>
            <h2>Create your account in a minute.</h2>
            <p>Choose your panel, fill in your details and you're ready to go. The form adapts to the panel you choose.</p>
            <ul class="auth-features">
                <li><i class="bi bi-person-badge"></i> Students need department &amp; semester</li>
                <li><i class="bi bi-people"></i> Faculty need department</li>
                <li><i class="bi bi-key"></i> Admins need the college setup code</li>
                <li><i class="bi bi-shield-lock"></i> Passwords are hashed before storing</li>
            </ul>
        </div>
        <div class="auth-hero-foot">&copy; <?= date('Y') ?> <?= e($collegeName) ?></div>
    </div>

    <!-- Form side -->
    <div class="auth-card">
        <h3>Create an account</h3>
        <p class="auth-sub">Select a panel below — the form fields will update automatically.</p>

        <div id="formAlert" class="alert alert-danger py-2 small d-none" role="alert"><span></span></div>
        <?php foreach ($flashes as $f): ?>
            <div class="alert alert-<?= e(in_array($f['type'], ['success', 'danger', 'warning', 'info'], true) ? $f['type'] : 'info') ?> py-2 small"><?= e($f['message']) ?></div>
        <?php endforeach; ?>

        <form id="registerForm" method="post" action="" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="role" id="roleInput" value="<?= e($selectedRole) ?>">

            <label class="form-label">Register as</label>
            <div class="auth-role-grid">
                <?php foreach ($roleMeta as $rKey => $rMeta): ?>
                    <button type="button" class="auth-role-btn<?= $selectedRole === $rKey ? ' active' : '' ?>" data-role="<?= e($rKey) ?>">
                        <i class="bi <?= e($rMeta['icon']) ?>"></i>
                        <span><?= e($rMeta['label']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="row g-3">
                <div class="col-12">
                    <label for="full_name" class="form-label">Full Name <span class="required-star">*</span></label>
                    <input type="text" class="form-control" id="full_name" name="full_name" placeholder="e.g. Aarav Patel" required>
                </div>

                <div class="col-md-6">
                    <label for="email" class="form-label">Email Address <span class="required-star">*</span></label>
                    <input type="email" class="form-control" id="email" name="email" placeholder="you@college.edu" required>
                </div>

                <div class="col-md-6">
                    <label for="mobile" class="form-label">Mobile Number <span class="required-star">*</span></label>
                    <input type="tel" class="form-control" id="mobile" name="mobile" placeholder="10-digit mobile number" maxlength="13" inputmode="numeric" required>
                </div>

                <div class="col-md-6">
                    <label for="identifier" class="form-label"><span id="identifierLabel"><?= e(identifier_label($selectedRole)) ?></span> <span class="required-star">*</span></label>
                    <input type="text" class="form-control text-uppercase" id="identifier" name="identifier" placeholder="e.g. <?= $selectedRole === 'student' ? '22CE045' : 'EMP001' ?>" required>
                </div>

                <!-- Department: student & faculty -->
                <div class="col-md-6 role-field" data-roles="student,faculty" id="deptField">
                    <label for="department_id" class="form-label">Department <span class="required-star">*</span></label>
                    <select class="form-select" id="department_id" name="department_id">
                        <option value="">Select department</option>
                        <?php foreach ($depts as $d): ?>
                            <option value="<?= (int) $d['id'] ?>"><?= e($d['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Semester: student only -->
                <div class="col-md-6 role-field" data-roles="student" id="semField">
                    <label for="semester" class="form-label">Semester <span class="required-star">*</span></label>
                    <select class="form-select" id="semester" name="semester">
                        <option value="">Select semester</option>
                        <?php for ($i = 1; $i <= 8; $i++): ?>
                            <option value="<?= $i ?>">Semester <?= $i ?></option>
                        <?php endfor; ?>
                    </select>
                </div>

                <!-- Setup code: admin only -->
                <div class="col-12 role-field" data-roles="admin" id="codeField">
                    <label for="setup_code" class="form-label">Admin Setup Code <span class="required-star">*</span></label>
                    <input type="text" class="form-control" id="setup_code" name="setup_code" placeholder="Enter the college setup code" autocomplete="off">
                    <div class="form-text">The setup code is shared by the college administrator.</div>
                </div>

                <div class="col-md-6">
                    <label for="password" class="form-label">Password <span class="required-star">*</span></label>
                    <input type="password" class="form-control" id="password" name="password" placeholder="Minimum 6 characters" autocomplete="new-password" required>
                </div>

                <div class="col-md-6">
                    <label for="confirm_password" class="form-label">Confirm Password <span class="required-star">*</span></label>
                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" placeholder="Re-enter password" autocomplete="new-password" required>
                </div>
            </div>

            <button type="submit" class="btn btn-primary w-100 mt-4" id="registerBtn">
                <i class="bi bi-person-plus me-1"></i> Create Account
            </button>
        </form>

        <div class="auth-switch">
            Already have an account? <a href="<?= e(url('auth/login.php?role=' . $selectedRole)) ?>">Login here</a>
        </div>
    </div>
</div>

<script src="<?= e(asset('vendor/jquery/jquery.min.js')) ?>"></script>
<script src="<?= e(asset('vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<script>
$(function () {
    var $form = $('#registerForm');
    var $btn = $('#registerBtn');
    var $alert = $('#formAlert');
    var btnHtml = $btn.html();
    var labels = {
        admin: 'Admin ID',
        student: 'Enrollment Number',
        faculty: 'Employee ID',
        library: 'Employee ID',
        transport: 'Employee ID'
    };

    function showAlert(type, msg) {
        $alert.removeClass('d-none alert-danger alert-success alert-warning').addClass('alert-' + type);
        $alert.find('span').text(msg);
        $('html, body').animate({ scrollTop: 0 }, 150);
    }
    function resetBtn() {
        $btn.prop('disabled', false).html(btnHtml);
    }
    function applyRole(role) {
        $('#roleInput').val(role);
        $('#identifierLabel').text(labels[role] || 'ID');
        $('#identifier').attr('placeholder', role === 'student' ? 'e.g. 22CE045' : 'e.g. EMP001');
        $('.role-field').each(function () {
            var roles = String($(this).data('roles')).split(',');
            $(this).toggleClass('d-none', roles.indexOf(role) === -1);
        });
    }

    applyRole($('#roleInput').val());

    $('.auth-role-btn').on('click', function () {
        $('.auth-role-btn').removeClass('active');
        $(this).addClass('active');
        var role = $(this).data('role');
        applyRole(role);
        history.replaceState(null, '', '?role=' + role);
        $alert.addClass('d-none');
    });

    $form.on('submit', function (e) {
        e.preventDefault();
        var role = $('#roleInput').val();
        var name = $.trim($('#full_name').val());
        var email = $.trim($('#email').val());
        var mobile = $.trim($('#mobile').val()).replace(/\D/g, '');
        var identifier = $.trim($('#identifier').val()).toUpperCase();
        var pwd = $('#password').val();
        var confirm = $('#confirm_password').val();

        if (name.length < 3) { showAlert('danger', 'Please enter your full name.'); return; }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { showAlert('danger', 'Please enter a valid email address.'); return; }
        if (!/^[6-9]\d{9}$/.test(mobile.replace(/^91(?=\d{10}$)/, ''))) { showAlert('danger', 'Please enter a valid 10-digit mobile number starting with 6-9.'); return; }
        if (!/^[A-Z0-9\-\/]{3,30}$/.test(identifier)) { showAlert('danger', labels[role] + ' is not valid. Use 3–30 letters/numbers.'); return; }
        if ((role === 'student' || role === 'faculty') && !$('#department_id').val()) { showAlert('danger', 'Please select your department.'); return; }
        if (role === 'student' && !$('#semester').val()) { showAlert('danger', 'Please select your semester.'); return; }
        if (role === 'admin' && !$.trim($('#setup_code').val())) { showAlert('danger', 'Please enter the admin setup code.'); return; }
        if (pwd.length < 6) { showAlert('danger', 'Password must be at least 6 characters long.'); return; }
        if (pwd !== confirm) { showAlert('danger', 'Password and confirm password do not match.'); return; }

        $alert.addClass('d-none');
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>Creating account...');

        $.ajax({
            url: 'register.php',
            type: 'POST',
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            data: $form.serialize()
        }).done(function (res) {
            if (res.success) {
                showAlert('success', res.message);
                $btn.html('<i class="bi bi-check2-circle me-1"></i> Registered! Redirecting...');
                window.location.href = res.redirect;
            } else {
                showAlert('danger', res.message || 'Registration failed.');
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
