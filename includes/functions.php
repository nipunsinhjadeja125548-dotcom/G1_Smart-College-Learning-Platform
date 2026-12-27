<?php

/**
 * Shared helper functions.
 */

/** Escape a value for HTML output. */
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Legacy sanitiser (kept for older pages). Prefer prepared statements + e(). */
function clean(string $data): string
{
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
}

/* --------------------------------------------------------------------------
 * Small prepared-statement helpers
 * ------------------------------------------------------------------------ */

function dbAll(mysqli $conn, string $sql, string $types = '', array $params = []): array
{
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return [];
    }
    if ($types !== '' && $params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
}

function dbOne(mysqli $conn, string $sql, string $types = '', array $params = []): ?array
{
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }
    if ($types !== '' && $params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

/** Execute INSERT/UPDATE/DELETE and return affected rows. */
function dbRun(mysqli $conn, string $sql, string $types = '', array $params = []): int
{
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return 0;
    }
    if ($types !== '' && $params) {
        $stmt->bind_param($types, ...$params);
    }
    $ok = $stmt->execute();
    $affected = $ok ? $stmt->affected_rows : 0;
    $stmt->close();
    return (int)$affected;
}

/** Execute INSERT and return the new id (0 on failure). */
function dbInsert(mysqli $conn, string $sql, string $types = '', array $params = []): int
{
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return 0;
    }
    if ($types !== '' && $params) {
        $stmt->bind_param($types, ...$params);
    }
    $ok = $stmt->execute();
    $id = $ok ? (int)$conn->insert_id : 0;
    $stmt->close();
    return $id;
}

/* --------------------------------------------------------------------------
 * Flash messages & redirects
 * ------------------------------------------------------------------------ */

function setFlash(string $type, string $msg): void
{
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function getFlash(): ?array
{
    if (isset($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function showFlash(): void
{
    $f = getFlash();
    if (!$f) {
        return;
    }
    $class = match ($f['type']) {
        'success' => 'alert-success',
        'error'   => 'alert-danger',
        'warning' => 'alert-warning',
        default   => 'alert-info',
    };
    echo "<div class='alert {$class} alert-dismissible fade show' role='alert'>" . e($f['msg'])
        . "<button type='button' class='btn-close' data-bs-dismiss='alert'></button></div>";
}

function redirect(string $path): void
{
    if (!preg_match('~^https?://~', $path)) {
        if ($path !== '' && $path[0] === '/') {
            $path = BASE_URL . $path;
        } else {
            // Relative target (e.g. 'catalogue.php?tab=books'): resolve from the
            // current page's directory, minus the app base path.
            $basePath  = rtrim((string)parse_url(BASE_URL, PHP_URL_PATH), '/');
            $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
            if ($basePath !== '' && str_starts_with($scriptDir, $basePath)) {
                $scriptDir = substr($scriptDir, strlen($basePath));
            }
            if ($scriptDir === '.' || $scriptDir === '\\' || $scriptDir === '/') {
                $scriptDir = '';
            }
            $path = BASE_URL . $scriptDir . '/' . $path;
        }
    }
    header('Location: ' . $path);
    exit();
}

function flashRedirect(string $type, string $msg, string $path): void
{
    setFlash($type, $msg);
    redirect($path);
}

/* --------------------------------------------------------------------------
 * Formatting
 * ------------------------------------------------------------------------ */

function fmtDate(?string $date): string
{
    return $date ? date('d M Y', strtotime($date)) : '—';
}

function fmtDateTime(?string $dt): string
{
    return $dt ? date('d M Y, h:i A', strtotime($dt)) : '—';
}

function fmtTime(?string $time): string
{
    return $time ? date('h:i A', strtotime($time)) : '—';
}

function inr($amount): string
{
    return '₹' . number_format((float)$amount, 2);
}

function calcGrade(float $pct): string
{
    return match (true) {
        $pct >= 90 => 'O',
        $pct >= 80 => 'A+',
        $pct >= 70 => 'A',
        $pct >= 60 => 'B+',
        $pct >= 50 => 'B',
        $pct >= 40 => 'C',
        default    => 'F',
    };
}

/** Grade points on a 10-point scale. */
function gradePoints(string $grade): float
{
    return match ($grade) {
        'O'  => 10.0,
        'A+' => 9.0,
        'A'  => 8.0,
        'B+' => 7.0,
        'B'  => 6.0,
        'C'  => 5.0,
        default => 0.0,
    };
}

/**
 * Calculate SGPA from rows containing grade and credits.
 * @param array<int,array{grade:string,credits:float|int}> $rows
 */
function calcSGPA(array $rows): float
{
    $credits = 0.0;
    $points  = 0.0;
    foreach ($rows as $r) {
        $c = (float)($r['credits'] ?? 0);
        $credits += $c;
        $points  += gradePoints((string)($r['grade'] ?? 'F')) * $c;
    }
    return $credits > 0 ? round($points / $credits, 2) : 0.0;
}

function attBadge(float $pct): string
{
    $class = $pct >= 75 ? 'bg-success' : ($pct >= 60 ? 'bg-warning text-dark' : 'bg-danger');
    return "<span class='badge {$class}'>" . number_format($pct, 1) . "%</span>";
}

function statusBadge(string $status): string
{
    $map = [
        'Paid' => 'success', 'Active' => 'success', 'Approved' => 'success', 'Issued' => 'success',
        'Present' => 'success', 'Published' => 'success', 'Resolved' => 'success', 'Completed' => 'success',
        'Open' => 'primary', 'Pending' => 'warning text-dark', 'Submitted' => 'info text-dark',
        'In Progress' => 'info text-dark', 'Draft' => 'secondary', 'Submitted for Approval' => 'info text-dark',
        'Overdue' => 'danger', 'Rejected' => 'danger', 'Absent' => 'danger', 'Cancelled' => 'secondary',
        'Blocked' => 'danger', 'Inactive' => 'secondary', 'Maintenance' => 'warning text-dark',
        'Closed' => 'secondary', 'Returned' => 'secondary', 'Late' => 'warning text-dark',
    ];
    $cls = $map[$status] ?? 'secondary';
    return '<span class="badge bg-' . $cls . '">' . e($status) . '</span>';
}

function paginate(int $total, int $page, int $perPage = RECORDS_PER_PAGE): array
{
    $pages = (int)ceil($total / $perPage);
    return [
        'total'   => $total,
        'pages'   => $pages,
        'page'    => max(1, min($page, max(1, $pages))),
        'offset'  => (max(1, $page) - 1) * $perPage,
        'limit'   => $perPage,
    ];
}

/* --------------------------------------------------------------------------
 * Settings, notifications & activity log
 * ------------------------------------------------------------------------ */

function getSetting(mysqli $conn, string $key, string $default = ''): string
{
    $row = dbOne($conn, "SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1", 's', [$key]);
    return $row !== null && $row['setting_value'] !== null ? (string)$row['setting_value'] : $default;
}

function setSetting(mysqli $conn, string $key, string $value): void
{
    dbRun(
        $conn,
        "INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
        'ss',
        [$key, $value]
    );
}

function logActivity(mysqli $conn, string $action, string $module, string $details = ''): void
{
    $uid  = $_SESSION['user_id'] ?? null;
    $role = $_SESSION['role'] ?? null;
    $ip   = $_SERVER['REMOTE_ADDR'] ?? null;
    dbRun(
        $conn,
        "INSERT INTO activity_logs (user_id, role, action, module, details, ip_address) VALUES (?, ?, ?, ?, ?, ?)",
        'isssss',
        [$uid, $role, $action, $module, $details, $ip]
    );
}

function notifyUser(mysqli $conn, int $userId, string $title, string $message, string $type = 'info'): void
{
    dbRun(
        $conn,
        "INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, ?)",
        'isss',
        [$userId, $title, $message, $type]
    );
}

function unreadCount(mysqli $conn, int $userId): int
{
    $r = $conn->query("SELECT COUNT(*) c FROM notifications WHERE user_id=$userId AND is_read=0");
    return (int)($r->fetch_assoc()['c'] ?? 0);
}

/* --------------------------------------------------------------------------
 * File upload / download helpers
 * ------------------------------------------------------------------------ */

function uploadFile(array $file, string $subdir = ''): string|false
{
    if (empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return false;
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXTENSIONS, true)) {
        return false;
    }
    if (($file['size'] ?? 0) > MAX_FILE_SIZE) {
        return false;
    }
    $dir = rtrim(UPLOAD_PATH, '/\\') . '/' . ($subdir ? trim($subdir, '/\\') . '/' : '');
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return false;
    }
    $fname = bin2hex(random_bytes(8)) . '.' . $ext;
    return move_uploaded_file($file['tmp_name'], $dir . $fname) ? $fname : false;
}

/** Remove a stored upload (path relative to assets/uploads). */
function deleteUpload(?string $relativePath): void
{
    if (!$relativePath) {
        return;
    }
    $full = realpath(UPLOAD_PATH . $relativePath);
    $root = realpath(UPLOAD_PATH);
    if ($full && $root && str_starts_with($full, $root) && is_file($full)) {
        @unlink($full);
    }
}

/** Build a public URL for an uploaded file path relative to assets/uploads. */
function uploadUrl(?string $relativePath): string
{
    return $relativePath ? UPLOAD_URL . ltrim(str_replace('\\', '/', $relativePath), '/') : '';
}

/**
 * Resolve the public site brand (college name, tagline and logo URL) from settings.
 * Falls back to APP_NAME and the built-in graduation-cap mark when not configured.
 */
function siteBrand(mysqli $conn, bool $useCache = true): array
{
    static $cache = null;
    if ($useCache && $cache !== null) {
        return $cache;
    }
    $name = trim(getSetting($conn, 'college_name', ''));
    if ($name === '') {
        $name = APP_NAME;
    }
    $tagline = trim(getSetting($conn, 'college_tagline', ''));
    $logo = trim(getSetting($conn, 'college_logo', ''));
    if ($logo !== '' && !str_starts_with($logo, 'http')) {
        $logo = uploadUrl($logo);
    }
    return $cache = ['name' => $name, 'tagline' => $tagline, 'logo' => $logo];
}

/** Stream a CSV download. */
function downloadCsv(string $filename, array $headers, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename) . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, array_values($row));
    }
    fclose($out);
    exit();
}

/** Read a POST value as a trimmed string. */
function post(string $key, string $default = ''): string
{
    return trim((string)($_POST[$key] ?? $default));
}

function get(string $key, string $default = ''): string
{
    return trim((string)($_GET[$key] ?? $default));
}

/** Resolve the logged-in student's students.id. */
function currentStudentId(mysqli $conn, array $u): int
{
    $id = (int)($u['ref_id'] ?? 0);
    if ($id > 0 && $u['role'] === 'student') {
        return $id;
    }
    $row = dbOne($conn, "SELECT id FROM students WHERE user_id = ? LIMIT 1", 'i', [(int)($u['id'] ?? 0)]);
    return (int)($row['id'] ?? 0);
}

/** Resolve the logged-in faculty member's faculty.id. */
function currentFacultyId(mysqli $conn, array $u): int
{
    $id = (int)($u['ref_id'] ?? 0);
    if ($id > 0 && $u['role'] === 'faculty') {
        return $id;
    }
    $row = dbOne($conn, "SELECT id FROM faculty WHERE user_id = ? LIMIT 1", 'i', [(int)($u['id'] ?? 0)]);
    return (int)($row['id'] ?? 0);
}
