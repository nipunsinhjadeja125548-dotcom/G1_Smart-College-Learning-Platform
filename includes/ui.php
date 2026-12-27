<?php
/**
 * Small view helpers shared by panel pages.
 */

/** Emit the document head, topbar, sidebar and open the content wrapper. */
function panelOpen(string $title, string $sidebarFile, string $subtitle = '', string $actions = ''): void
{
    global $conn, $extraCSS, $extraJS;
    $pageTitle = $title;
    include __DIR__ . '/layout/header.php';
    include __DIR__ . '/layout/' . $sidebarFile;
    echo '<div class="d-flex"><div class="main-content w-100"><div class="content-wrapper">';
    showFlash();
    if ($subtitle !== '' || $actions !== '') {
        echo '<div class="page-head"><div><h1>' . e($title) . '</h1>' . ($subtitle !== '' ? '<div class="sub">' . e($subtitle) . '</div>' : '') . '</div>'
            . ($actions !== '' ? '<div class="ms-auto d-flex flex-wrap gap-2 no-print">' . $actions . '</div>' : '') . '</div>';
    }
}

/** Close the layout and emit footer scripts. */
function panelClose(string $js = ''): void
{
    global $extraJS;
    echo '</div></div></div>';
    $extraJS = $js;
    include __DIR__ . '/layout/footer.php';
}

/** Render <option> tags. */
function options(array $rows, string $valueKey, string $labelKey, $selected = '', string $placeholder = ''): string
{
    $html = $placeholder !== '' ? '<option value="">' . e($placeholder) . '</option>' : '';
    foreach ($rows as $r) {
        $val = (string)($r[$valueKey] ?? '');
        $sel = ((string)$selected === $val) ? ' selected' : '';
        $label = $r[$labelKey] ?? $val;
        if (isset($r['_label'])) {
            $label = $r['_label'];
        }
        $html .= '<option value="' . e($val) . '"' . $sel . '>' . e($label) . '</option>';
    }
    return $html;
}

/** Stat card. */
function statCard(string $color, string $icon, string $value, string $label, string $sub = ''): string
{
    return '<div class="stat-card stat-' . e($color) . '"><i class="bi ' . e($icon) . ' icon"></i>'
        . '<div class="val">' . $value . '</div><div class="lbl">' . e($label) . '</div>'
        . ($sub !== '' ? '<div class="sub">' . e($sub) . '</div>' : '') . '</div>';
}

/** Enable/disable status pill. */
function activeBadge($active): string
{
    return (int)$active
        ? '<span class="badge bg-success">Active</span>'
        : '<span class="badge bg-danger">Blocked</span>';
}

/** Normalise a date field from GET/POST to Y-m-d or today. */
function dateOr(string $value, string $fallback = 'today'): string
{
    $ts = $value !== '' ? strtotime($value) : false;
    if ($ts === false) {
        $ts = $fallback === 'today' ? time() : strtotime($fallback);
    }
    return date('Y-m-d', $ts);
}

/** Send an AJAX JSON response and exit. */
function jsonOut(array $payload, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($payload);
    exit();
}
