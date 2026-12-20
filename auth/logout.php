<?php
require_once __DIR__ . '/../includes/init.php';

if (current_user()) {
    log_activity('Logout', role_label(current_user()['role']) . ' logged out');
}

// Clear session data and destroy the session
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'] ?: '/', $params['domain'] ?? '', (bool) ($params['secure'] ?? false), (bool) ($params['httponly'] ?? true));
}
session_destroy();

// Start a fresh session only to carry the logout message
session_start();
session_regenerate_id(true);
flash('success', 'You have been signed out successfully.');
redirect('auth/login.php');
