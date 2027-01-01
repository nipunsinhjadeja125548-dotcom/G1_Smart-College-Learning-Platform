<?php
/**
 * Notifications AJAX endpoint.
 * POST action:
 *   read / mark_read   + id      -> mark one notification as read
 *   read_all / mark_all_read     -> mark all of the user's notifications as read
 *   count / list                 -> read-only helpers (GET or POST)
 */
require_once __DIR__ . '/../includes/bootstrap.php';

if (!isLoggedIn()) {
    jsonOut(['success' => false, 'message' => 'Unauthorized. Please login again.'], 401);
}

$u = currentUser();
$uid = (int)$u['id'];
$action = post('action', get('action', 'list'));

if ($action === 'read' || $action === 'mark_read') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') verifyCsrf();
    $id = (int)post('id', get('id', '0'));
    if ($id < 1) jsonOut(['success' => false, 'message' => 'Notification ID is required.'], 422);
    dbRun($conn, "UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?", 'ii', [$id, $uid]);
    jsonOut(['success' => true, 'count' => unreadCount($conn, $uid)]);
}

if ($action === 'read_all' || $action === 'mark_all_read') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') verifyCsrf();
    dbRun($conn, "UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0", 'i', [$uid]);
    jsonOut(['success' => true, 'count' => 0]);
}

if ($action === 'count') {
    jsonOut(['success' => true, 'count' => unreadCount($conn, $uid)]);
}

if ($action === 'list') {
    $rows = dbAll($conn, "SELECT id, title, message, type, link, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 20", 'i', [$uid]);
    jsonOut(['success' => true, 'notifications' => $rows, 'count' => unreadCount($conn, $uid)]);
}

jsonOut(['success' => false, 'message' => 'Unknown action.'], 400);
