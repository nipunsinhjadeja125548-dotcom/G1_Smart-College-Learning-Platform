<?php
require_once __DIR__ . '/../includes/bootstrap.php';
requireRole('admin', 'notices');
$noticeRole = 'admin';
$noticeSidebar = 'sidebar_admin.php';
$noticeCanPost = true;
$noticeTargets = ['all', 'student', 'faculty', 'library', 'transport'];
require __DIR__ . '/../includes/partials/notices_page.php';
