<?php
require_once __DIR__ . '/../includes/bootstrap.php';
$profileRole = 'faculty';
$profileSidebar = 'sidebar_faculty.php';
$profileTitle = 'My Profile';
$u = currentUser();
$fac = null;
if (!empty($u['ref_id'])) {
    $fac = dbOne($conn, "SELECT f.*, d.name dept_name FROM faculty f JOIN departments d ON d.id=f.department_id WHERE f.id = ?", 'i', [(int)$u['ref_id']]);
}
if ($fac) {
    $profileExtraHtml = '<div class="card mb-3"><div class="card-header"><i class="bi bi-person-badge text-warning me-2"></i>Faculty Details</div><div class="card-body">'
        . '<div class="d-flex justify-content-between py-1"><span class="text-muted tiny">Employee ID</span><strong class="tiny">' . e($fac['employee_id']) . '</strong></div>'
        . '<div class="d-flex justify-content-between py-1"><span class="text-muted tiny">Department</span><strong class="tiny">' . e($fac['dept_name']) . '</strong></div>'
        . '<div class="d-flex justify-content-between py-1"><span class="text-muted tiny">Designation</span><strong class="tiny">' . e($fac['designation']) . '</strong></div>'
        . '<div class="d-flex justify-content-between py-1"><span class="text-muted tiny">Qualification</span><strong class="tiny">' . e($fac['qualification'] ?: '—') . '</strong></div>'
        . '<div class="d-flex justify-content-between py-1"><span class="text-muted tiny">Joined</span><strong class="tiny">' . fmtDate($fac['joining_date']) . '</strong></div>'
        . '</div></div>';
}
require __DIR__ . '/../includes/partials/user_profile.php';
