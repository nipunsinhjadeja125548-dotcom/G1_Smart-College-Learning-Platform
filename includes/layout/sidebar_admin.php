<?php
$role = 'admin';
$base = BASE_URL . '/admin';
$navGroups = [
    'Overview' => [
        ['key' => 'dashboard',            'icon' => 'bi-speedometer2',    'label' => 'Dashboard',                 'href' => 'dashboard.php'],
        ['key' => 'reports',              'icon' => 'bi-bar-chart-line',  'label' => 'Reports & Analytics',       'href' => 'reports.php'],
        ['key' => 'activity_logs',        'icon' => 'bi-clock-history',   'label' => 'Activity Logs',             'href' => 'activity_logs.php'],
    ],
    'Academics' => [
        ['key' => 'student_management',   'icon' => 'bi-people',          'label' => 'Student Management',        'href' => 'student_management.php'],
        ['key' => 'faculty_management',   'icon' => 'bi-person-badge',    'label' => 'Faculty Management',        'href' => 'faculty_management.php'],
        ['key' => 'academic_management',  'icon' => 'bi-journal-bookmark','label' => 'Departments & Courses',     'href' => 'academic_management.php'],
        ['key' => 'timetable_management', 'icon' => 'bi-calendar3-week',  'label' => 'Timetable Management',      'href' => 'timetable_management.php'],
        ['key' => 'attendance_overview',  'icon' => 'bi-person-check',    'label' => 'Attendance Overview',       'href' => 'attendance_overview.php'],
        ['key' => 'exam_management',      'icon' => 'bi-journal-check',   'label' => 'Exam & Result Management',  'href' => 'exam_management.php'],
    ],
    'Campus Services' => [
        ['key' => 'library_staff',        'icon' => 'bi-person-vcard',    'label' => 'Library Staff',             'href' => 'library_staff.php'],
        ['key' => 'transport_staff',      'icon' => 'bi-person-vcard',    'label' => 'Transport Staff',           'href' => 'transport_staff.php'],
        ['key' => 'library_overview',     'icon' => 'bi-book',            'label' => 'Library Overview',          'href' => 'library_overview.php'],
        ['key' => 'transport_overview',   'icon' => 'bi-bus-front',       'label' => 'Transport Overview',        'href' => 'transport_overview.php'],
        ['key' => 'fees_management',      'icon' => 'bi-cash-coin',       'label' => 'Fees Management',           'href' => 'financial_management.php'],
    ],
    'Engagement' => [
        ['key' => 'notices',              'icon' => 'bi-megaphone',       'label' => 'Notices & Announcements',   'href' => 'notices.php'],
        ['key' => 'feedback',             'icon' => 'bi-chat-square-text','label' => 'Feedback & Complaints',     'href' => 'feedback.php'],
    ],
    'Administration' => [
        ['key' => 'role_access',          'icon' => 'bi-shield-lock',     'label' => 'Role & Access Control',     'href' => 'role_access.php'],
        ['key' => 'system_settings',      'icon' => 'bi-gear',            'label' => 'System Settings',           'href' => 'system_settings.php'],
        ['key' => 'profile',              'icon' => 'bi-person-circle',   'label' => 'My Profile',                'href' => 'profile.php'],
    ],
];
require __DIR__ . '/sidebar_render.php';
