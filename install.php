<?php
/**
 * One-click installer.
 * Opens database/database.sql and imports the schema plus demo data.
 * Visit install.php?force=1 to reset an existing installation.
 */
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/includes/functions.php';

$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';
$dbName = getenv('DB_NAME') ?: 'university_portal';
$dbPort = (int)(getenv('DB_PORT') ?: 3306);

$error = '';
$installed = false;
$done = false;

mysqli_report(MYSQLI_REPORT_OFF);
$conn = @new mysqli($dbHost, $dbUser, $dbPass, null, $dbPort);

if ($conn->connect_error) {
    $error = 'Could not connect to MySQL: ' . $conn->connect_error;
} else {
    if ($conn->select_db($dbName)) {
        $check = $conn->query("SHOW TABLES LIKE 'users'");
        $installed = $check && $check->num_rows > 0;
    }

    if (($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['run'])) && (!$installed || isset($_GET['force']))) {
        $sqlFile = __DIR__ . '/database/database.sql';
        if (!is_file($sqlFile)) {
            $error = 'database/database.sql was not found in the project folder.';
        } else {
            $sql = file_get_contents($sqlFile);
            if ($conn->multi_query($sql)) {
                do {
                    if ($result = $conn->store_result()) {
                        $result->free();
                    }
                } while ($conn->more_results() && $conn->next_result());
                if ($conn->errno) {
                    $error = 'Database error: ' . $conn->error;
                } else {
                    $done = true;
                }
            } else {
                $error = 'Import failed: ' . $conn->error;
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Install — <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/vendor/bootstrap/css/bootstrap.min.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css">
</head>
<body class="d-flex align-items-center justify-content-center" style="min-height:100vh;background:linear-gradient(135deg,#1A3C6E,#2A5298 60%,#E8903A);">
<div class="card shadow-lg border-0" style="max-width:620px;width:94%;border-radius:18px;">
  <div class="card-body p-4 p-md-5">
    <div class="d-flex align-items-center gap-2 mb-3">
      <div class="brand-mark" style="width:40px;height:40px;border-radius:10px;background:#1A3C6E;color:#fff;display:flex;align-items:center;justify-content:center;"><i class="bi bi-mortarboard-fill"></i></div>
      <div>
        <h4 class="mb-0 fw-bold"><?= e(APP_NAME) ?></h4>
        <div class="text-muted" style="font-size:.8rem;">Database installer</div>
      </div>
    </div>

    <?php if ($error): ?>
      <div class="alert alert-danger"><strong>Installation problem:</strong> <?= e($error) ?></div>
      <p class="text-muted small">Make sure MySQL is running and the credentials in <code>config/db.php</code> (or environment variables) are correct, then reload this page.</p>
      <a href="install.php" class="btn btn-primary">Try again</a>
    <?php elseif ($done): ?>
      <div class="alert alert-success"><i class="bi bi-check-circle me-1"></i><strong>Installation complete!</strong> The database, tables and demo data are ready.</div>
      <div class="p-3 rounded mb-3" style="background:var(--bg);font-size:.86rem;">
        <div class="fw-semibold mb-1">Demo logins — password for all accounts is <code>root</code></div>
        <div>Admin: <code>admin@college.test</code></div>
        <div>Student: <code>rahul@student.test</code></div>
        <div>Faculty: <code>priya@college.test</code></div>
        <div>Library: <code>anita@college.test</code></div>
        <div>Transport: <code>suresh@college.test</code></div>
      </div>
      <a href="<?= BASE_URL ?>/index.php" class="btn btn-primary w-100">Go to Login</a>
    <?php elseif ($installed): ?>
      <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-1"></i>The database is already installed.</div>
      <p class="text-muted small">Re-running the installer will <strong>drop all existing tables</strong> and restore the demo data. Use this only for a fresh setup.</p>
      <div class="d-flex gap-2">
        <a href="<?= BASE_URL ?>/index.php" class="btn btn-primary flex-fill">Go to Login</a>
        <a href="install.php?run=1&amp;force=1" class="btn btn-outline-danger flex-fill" onclick="return confirm('Reset database and erase all current data?')">Reset &amp; reinstall</a>
      </div>
    <?php else: ?>
      <p class="text-muted">This will create the <code><?= e($dbName) ?></code> database, all tables and demo data. If the database already exists, its tables will be recreated.</p>
      <div class="p-3 rounded mb-3" style="background:var(--bg);font-size:.84rem;">
        <div><strong>MySQL host:</strong> <?= e($dbHost) ?>:<?= (int)$dbPort ?></div>
        <div><strong>Database:</strong> <?= e($dbName) ?></div>
        <div><strong>User:</strong> <?= e($dbUser) ?></div>
      </div>
      <form method="POST">
        <button class="btn btn-primary w-100"><i class="bi bi-database-add me-1"></i>Install Database</button>
      </form>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
