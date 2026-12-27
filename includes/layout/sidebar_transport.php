<?php
$role = 'transport';
$base = BASE_URL . '/transport';
$navGroups = [
    'Overview' => [
        ['key' => 'dashboard', 'icon' => 'bi-speedometer2', 'label' => 'Dashboard', 'href' => 'dashboard.php'],
    ],
    'Passes & Riders' => [
        ['key' => 'pass_requests', 'icon' => 'bi-inbox',           'label' => 'Bus Pass Requests', 'href' => 'pass_requests.php'],
        ['key' => 'passes',        'icon' => 'bi-card-heading',    'label' => 'Bus Pass Issue',    'href' => 'passes.php'],
        ['key' => 'riders',        'icon' => 'bi-people',          'label' => 'Riders List',       'href' => 'riders.php'],
    ],
    'Fleet & Routes' => [
        ['key' => 'routes',      'icon' => 'bi-signpost-split', 'label' => 'Routes Management',           'href' => 'routes.php'],
        ['key' => 'stops',       'icon' => 'bi-geo-alt',        'label' => 'Stops Management',             'href' => 'stops.php'],
        ['key' => 'buses',       'icon' => 'bi-bus-front',      'label' => 'Bus Management',               'href' => 'buses.php'],
        ['key' => 'drivers',     'icon' => 'bi-person-badge',   'label' => 'Driver & Conductor Management','href' => 'drivers.php'],
        ['key' => 'schedules',   'icon' => 'bi-calendar3',      'label' => 'Schedule & Timetable',         'href' => 'schedules.php'],
        ['key' => 'maintenance', 'icon' => 'bi-tools',          'label' => 'Maintenance & Fuel',           'href' => 'maintenance.php'],
    ],
    'Finance & Support' => [
        ['key' => 'fees',       'icon' => 'bi-cash-coin',       'label' => 'Transport Fees',        'href' => 'fees.php'],
        ['key' => 'complaints', 'icon' => 'bi-chat-square-text','label' => 'Complaints & Feedback', 'href' => 'complaints.php'],
        ['key' => 'reports',    'icon' => 'bi-bar-chart-line',  'label' => 'Reports',               'href' => 'reports.php'],
        ['key' => 'notices',    'icon' => 'bi-megaphone',       'label' => 'Notices',               'href' => 'notices.php'],
    ],
    'Account' => [
        ['key' => 'profile', 'icon' => 'bi-person-circle', 'label' => 'My Profile', 'href' => 'profile.php'],
    ],
];
require __DIR__ . '/sidebar_render.php';
