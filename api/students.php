<?php
/**
 * Student list for the admin table: search, filters, sorting and paging are done in SQL.
 * Admin only. Read-only, so GET is enough; require_role() still checks the session.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/data.php';
require_role('admin');
require_permission('students.manage');

$size = (int) ($_GET['size'] ?? pref('rows', ROWS_PER_PAGE));
$size = in_array($size, [10, 25, 50], true) ? $size : ROWS_PER_PAGE;
$page = max(1, (int) ($_GET['page'] ?? 1));
[$list, $total] = students_query(['q' => $_GET['q'] ?? '', 'institute' => $_GET['institute'] ?? 0, 'course' => $_GET['course'] ?? 0,
    'status' => $_GET['status'] ?? '', 'sort' => $_GET['sort'] ?? 'name', 'dir' => $_GET['dir'] ?? 'asc', 'page' => $page, 'size' => $size]);

$items = [];
foreach ($list as $s) {
    $items[] = [
        'id' => (int) $s['student_id'], 'name' => $s['full_name'], 'email' => $s['email'], 'phone' => $s['phone'], 'enrollment' => $s['enrollment_no'],
        'institute_id' => (int) $s['institute_id'], 'institute' => $s['institute'], 'programme' => $s['course'], 'courses' => (int) $s['courses'],
        'attendance' => $s['attendance'] === null ? null : (int) $s['attendance'], 'score' => $s['score'] === null ? null : (int) $s['score'],
        'joined' => nice_date($s['created_at']),
    ];
}
json_out(['ok' => true, 'items' => $items, 'total' => $total, 'page' => $page, 'size' => $size, 'pages' => (int) ceil($total / $size), 'required' => LOW_ATTENDANCE_PERCENT]);
