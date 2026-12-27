<?php
/**
 * Google Sign-In callback (GIS credential POST).
 * Expects POST field "credential" (JWT ID token) and returns JSON.
 */
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['credential'])) {
    jsonOut(['success' => false, 'message' => 'Missing Google credential.'], 400);
}

$credential = (string)$_POST['credential'];
if (GOOGLE_CLIENT_ID === '' || str_starts_with(GOOGLE_CLIENT_ID, 'PASTE_')) {
    jsonOut(['success' => false, 'message' => 'Google Sign-In is not configured for this installation.'], 503);
}

// Verify the ID token with Google
$verifyUrl = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($credential);
$ctx  = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 10]]);
$resp = @file_get_contents($verifyUrl, false, $ctx);
$payload = $resp ? json_decode($resp, true) : null;

if (!is_array($payload) || isset($payload['error'])) {
    jsonOut(['success' => false, 'message' => 'Could not verify Google sign-in. Please try again.'], 401);
}

// Token must be issued for our app and not expired
if (!hash_equals(GOOGLE_CLIENT_ID, (string)($payload['aud'] ?? '')) || (int)($payload['exp'] ?? 0) < time()) {
    jsonOut(['success' => false, 'message' => 'This Google sign-in was not issued for this app or has expired.'], 401);
}
if (empty($payload['email']) || (string)($payload['email_verified'] ?? '') !== 'true') {
    jsonOut(['success' => false, 'message' => 'Your Google email is not verified.'], 401);
}

$googleId = (string)$payload['sub'];
$email    = strtolower((string)$payload['email']);

$user = dbOne($conn, "SELECT id, name, email, role, user_code, profile_photo, is_active FROM users WHERE google_id = ? OR email = ? LIMIT 1", 'ss', [$googleId, $email]);
if (!$user) {
    jsonOut(['success' => false, 'message' => 'No account found for ' . $email . '. Contact the college administration.'], 404);
}
if (!(int)$user['is_active']) {
    jsonOut(['success' => false, 'message' => 'This account is inactive. Contact the administrator.'], 403);
}

// Link the Google account to this user if not already linked
dbRun($conn, "UPDATE users SET google_id = ? WHERE id = ? AND (google_id IS NULL OR google_id = '')", 'si', [$googleId, (int)$user['id']]);

// Establish session
session_regenerate_id(true);
$refId = null;
if ($user['role'] === 'student') {
    $ref = dbOne($conn, "SELECT id FROM students WHERE user_id = ? LIMIT 1", 'i', [(int)$user['id']]);
    $refId = $ref['id'] ?? null;
} elseif ($user['role'] === 'faculty') {
    $ref = dbOne($conn, "SELECT id FROM faculty WHERE user_id = ? LIMIT 1", 'i', [(int)$user['id']]);
    $refId = $ref['id'] ?? null;
}

$_SESSION['user_id']       = (int)$user['id'];
$_SESSION['name']          = $user['name'];
$_SESSION['email']         = $user['email'];
$_SESSION['role']          = $user['role'];
$_SESSION['photo']         = $user['profile_photo'] ?: 'default.png';
$_SESSION['ref_id']        = $refId;
$_SESSION['user_code']     = $user['user_code'] ?? '';
$_SESSION['last_activity'] = time();

dbRun($conn, "UPDATE users SET last_login_at = NOW() WHERE id = ?", 'i', [(int)$user['id']]);
logActivity($conn, 'Google Login', 'Auth', $user['email']);

jsonOut(['success' => true, 'redirect' => roleHome($user['role'])]);
