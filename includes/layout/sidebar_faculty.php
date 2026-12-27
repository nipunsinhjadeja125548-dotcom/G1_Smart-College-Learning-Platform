<?php
$role = 'faculty';
$base = BASE_URL . '/faculty';
$navGroups = [
    'Overview' => [
        ['key' => 'dashboard', 'icon' => 'bi-speedometer2', 'label' => 'Dashboard',               'href' => 'dashboard.php'],
        ['key' => 'timetable', 'icon' => 'bi-calendar3',    'label' => 'Timetable',               'href' => 'timetable.php'],
        ['key' => 'notices',   'icon' => 'bi-megaphone',    'label' => 'Notices & Announcements', 'href' => 'notices.php'],
    ],
    'Teaching' => [
        ['key' => 'classes',     'icon' => 'bi-journal-text',     'label' => 'My Classes & Subjects',        'href' => 'my_classes.php'],
        ['key' => 'attendance',  'icon' => 'bi-person-check',     'label' => 'Attendance',                   'href' => 'attendance.php'],
        ['key' => 'assignments', 'icon' => 'bi-file-earmark-text','label' => 'Assignments',                  'href' => 'assignments.php'],
        ['key' => 'marks',       'icon' => 'bi-pencil-square',    'label' => 'Marks Entry',                  'href' => 'exams.php'],
        ['key' => 'materials',   'icon' => 'bi-folder2-open',     'label' => 'Study Material',               'href' => 'resources.php'],
        ['key' => 'students',    'icon' => 'bi-people',           'label' => 'Student List & Performance',   'href' => 'students.php'],
    ],
    'Department & Support' => [
        ['key' => 'leave',    'icon' => 'bi-calendar-x',        'label' => 'Leave Application',  'href' => 'leave.php'],
        ['key' => 'feedback', 'icon' => 'bi-star',              'label' => 'Student Feedback',   'href' => 'student_feedback.php'],
        ['key' => 'library',  'icon' => 'bi-book',              'label' => 'Library',            'href' => 'library.php'],
    ],
    'Account' => [
        ['key' => 'profile', 'icon' => 'bi-person-circle', 'label' => 'My Profile', 'href' => 'profile.php'],
    ],
];
require __DIR__ . '/sidebar_render.php';
