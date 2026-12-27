<?php
$role = 'student';
$base = BASE_URL . '/student';
$navGroups = [
    'Overview' => [
        ['key' => 'dashboard',  'icon' => 'bi-speedometer2',     'label' => 'Dashboard',                'href' => 'dashboard.php'],
        ['key' => 'timetable',  'icon' => 'bi-calendar3',        'label' => 'Timetable',                'href' => 'timetable.php'],
        ['key' => 'notices',    'icon' => 'bi-megaphone',        'label' => 'Notices & Announcements',  'href' => 'notices.php'],
    ],
    'Academics' => [
        ['key' => 'courses',     'icon' => 'bi-journal-bookmark', 'label' => 'My Courses & Subjects',   'href' => 'courses.php'],
        ['key' => 'attendance',  'icon' => 'bi-person-check',     'label' => 'Attendance',              'href' => 'attendance.php'],
        ['key' => 'assignments', 'icon' => 'bi-file-earmark-text','label' => 'Assignments',             'href' => 'assignments.php'],
        ['key' => 'exams',       'icon' => 'bi-journal-check',    'label' => 'Exams & Results',         'href' => 'exams_results.php'],
        ['key' => 'materials',   'icon' => 'bi-folder2-open',     'label' => 'Study Material',          'href' => 'learning_center.php'],
    ],
    'Campus Services' => [
        ['key' => 'fees',      'icon' => 'bi-cash-coin', 'label' => 'Fees',          'href' => 'fees.php'],
        ['key' => 'library',   'icon' => 'bi-book',      'label' => 'Library',       'href' => 'library.php'],
        ['key' => 'transport', 'icon' => 'bi-bus-front', 'label' => 'Transportation','href' => 'transport.php'],
    ],
    'Support' => [
        ['key' => 'feedback', 'icon' => 'bi-chat-square-text', 'label' => 'Feedback & Complaints', 'href' => 'feedback.php'],
        ['key' => 'profile',  'icon' => 'bi-person-circle',    'label' => 'My Profile',            'href' => 'settings.php'],
    ],
];
require __DIR__ . '/sidebar_render.php';
