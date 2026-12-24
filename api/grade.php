<?php
/**
 * Saves marks for one submission without reloading the page.
 * Faculty only, CSRF token required (checked by require_role for every POST),
 * and the assignment must belong to one of the faculty member's own courses.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/data.php';
require_role('faculty');
require_permission('submissions.grade');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'Use POST.'], 405);
}
$fid = (int) (current_faculty()['faculty_id'] ?? 0);
$a = faculty_assignment($fid, (int) post('assignment_id'));
if (!$a) {
    log_activity('Blocked: tried to grade an assignment outside their courses');
    json_out(['ok' => false, 'error' => 'This assignment does not belong to one of your courses.'], 403);
}
$result = grade_submission($fid, $a, (int) post('submission_id'), post('marks'), post('remarks', 500));
if (is_string($result)) {
    json_out(['ok' => false, 'error' => $result], 422);
}
json_out(['ok' => true] + $result + ['max' => (int) $a['max_marks'], 'level' => level($result['percent'], 50)]);
