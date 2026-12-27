<?php
$role = 'library';
$base = BASE_URL . '/library';
$navGroups = [
    'Overview' => [
        ['key' => 'dashboard', 'icon' => 'bi-speedometer2', 'label' => 'Dashboard', 'href' => 'dashboard.php'],
    ],
    'Circulation' => [
        ['key' => 'requests', 'icon' => 'bi-inbox',           'label' => 'Issue Requests',   'href' => 'requests.php'],
        ['key' => 'issue',    'icon' => 'bi-box-arrow-up-right','label' => 'Issue Book',      'href' => 'issue.php'],
        ['key' => 'returns',  'icon' => 'bi-box-arrow-in-down','label' => 'Return Book',      'href' => 'returns.php'],
        ['key' => 'members',  'icon' => 'bi-people',          'label' => 'Members',          'href' => 'members.php'],
    ],
    'Catalogue' => [
        ['key' => 'catalogue',  'icon' => 'bi-book',          'label' => 'Book Catalogue',          'href' => 'catalogue.php'],
        ['key' => 'categories', 'icon' => 'bi-tags',          'label' => 'Categories & Racks',      'href' => 'categories.php'],
        ['key' => 'arrivals',   'icon' => 'bi-stars',         'label' => 'New Arrivals & Suggestions','href' => 'arrivals.php'],
    ],
    'Fines & Reports' => [
        ['key' => 'overdue', 'icon' => 'bi-alarm',            'label' => 'Overdue & Reminders', 'href' => 'overdue.php'],
        ['key' => 'fines',   'icon' => 'bi-cash-coin',        'label' => 'Fines',               'href' => 'fines.php'],
        ['key' => 'reports', 'icon' => 'bi-bar-chart-line',   'label' => 'Reports',             'href' => 'reports.php'],
        ['key' => 'notices', 'icon' => 'bi-megaphone',        'label' => 'Notices',             'href' => 'notices.php'],
    ],
    'Account' => [
        ['key' => 'profile', 'icon' => 'bi-person-circle', 'label' => 'My Profile', 'href' => 'profile.php'],
    ],
];
require __DIR__ . '/sidebar_render.php';
