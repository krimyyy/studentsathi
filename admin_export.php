<?php
/**
 * CSV downloads for the admin: student list (with the filters of the table), early-warning list,
 * activity log, the import template, and the one-time results of a CSV import.
 * Admin only. Cells that start with = + - @ get a leading apostrophe so a spreadsheet never runs them as formulas.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/data.php';
require_role('admin');

function csv_out(string $name, array $head, array $lines): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");                       // BOM so Excel reads UTF-8 names correctly
    fputcsv($out, $head);
    foreach ($lines as $line) {
        fputcsv($out, array_map(function ($cell) {
            $cell = (string) $cell;
            return preg_match('/^[=+\-@\t\r]/', $cell) ? "'" . $cell : $cell;
        }, $line));
    }
    exit;
}

$what = (string) ($_GET['what'] ?? '');
$stamp = date('Y-m-d');

if ($what === 'students') {
    require_permission('students.export');
    [$list, $total] = students_query(['q' => $_GET['q'] ?? '', 'institute' => $_GET['institute'] ?? 0, 'course' => $_GET['course'] ?? 0,
        'status' => $_GET['status'] ?? '', 'sort' => $_GET['sort'] ?? 'name', 'dir' => $_GET['dir'] ?? 'asc', 'size' => 0]);
    log_activity("Exported the student list ($total rows)");
    csv_out("students-$stamp.csv", ['Enrolment no.', 'Name', 'Email', 'Phone', 'Institute', 'Programme', 'Courses', 'Attendance %', 'Score %', 'Joined'],
        array_map(fn($s) => [$s['enrollment_no'], $s['full_name'], $s['email'], $s['phone'], $s['institute'], $s['course'], $s['courses'], $s['attendance'], $s['score'], substr($s['created_at'], 0, 10)], $list));
}

if ($what === 'risk') {
    require_permission('analytics.view');
    $risk = risk_rows(null, (int) ($_GET['institute'] ?? 0) ?: null, (int) ($_GET['course'] ?? 0) ?: null);
    log_activity('Exported the early-warning list (' . count($risk) . ' rows)');
    csv_out("early-warning-$stamp.csv", ['Enrolment no.', 'Student', 'Course', 'Risk', 'Attendance %', 'Score %', 'Missed assignments', 'Reasons'],
        array_map(fn($r) => [$r['enrollment_no'], $r['full_name'], $r['course_name'], $r['level'], $r['attendance'], $r['score'], $r['missed'], implode('; ', $r['reasons'])], $risk));
}

if ($what === 'activity') {
    require_permission('activity.view');
    $list = rows('SELECT l.timestamp, l.user_type, u.full_name, u.email, l.activity, l.ip FROM activity_log l LEFT JOIN users u ON u.user_id = l.user_id
                  ORDER BY l.log_id DESC LIMIT 5000');
    log_activity('Exported the activity log');
    csv_out("activity-log-$stamp.csv", ['Time', 'Role', 'Name', 'Email', 'Activity', 'IP address'],
        array_map(fn($l) => [$l['timestamp'], $l['user_type'], $l['full_name'], $l['email'], $l['activity'], $l['ip']], $list));
}

if ($what === 'import_template') {
    require_permission('students.import');
    $inst = one('SELECT institute_id, name FROM institutes ORDER BY institute_id LIMIT 1');
    $course = $inst ? one('SELECT course_name FROM courses WHERE institute_id = ? ORDER BY course_id LIMIT 1', [(int) $inst['institute_id']]) : null;
    csv_out('students-import-template.csv', ['name', 'email', 'phone', 'institute', 'course'], [
        ['Sample Student', 'sample.student@example.test', '9000000001', $inst['name'] ?? 'Institute name', $course['course_name'] ?? ''],
    ]);
}

// The two downloads below read what the import stored in the session. Passwords can be downloaded once.
if ($what === 'import_errors') {
    require_permission('students.import');
    $rowsBad = array_filter($_SESSION['import']['rows'] ?? [], fn($r) => $r['errors']);
    csv_out("import-errors-$stamp.csv", ['Line', 'name', 'email', 'phone', 'institute', 'course', 'Problem'],
        array_map(fn($r) => [$r['line'], $r['name'], $r['email'], $r['phone'], $r['institute'], $r['course'], implode(' ', $r['errors'])], $rowsBad));
}

if ($what === 'import_logins') {
    require_permission('students.import');
    $created = $_SESSION['import_created'] ?? [];
    if (!$created) {
        flash('That list was already downloaded. Temporary passwords are shown only once.', 'error');
        redirect('admin_mstudents.php');
    }
    unset($_SESSION['import_created']);
    log_activity('Downloaded temporary passwords of imported students');
    csv_out("imported-students-logins-$stamp.csv", ['Enrolment no.', 'Name', 'Email', 'Temporary password'], $created);
}

stop_page(404, 'Nothing to export', 'This export does not exist.', 'admin_dashboard.php', 'Back to the dashboard');
