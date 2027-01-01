<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('faculty', 'notices');
$noticeRole = 'faculty';
$noticeSidebar = 'sidebar_faculty.php';
$noticeCanPost = false;
require __DIR__ . '/../includes/partials/notices_page.php';
