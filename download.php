<?php
/**
 * Sends the file attached to a submission, after checking who is asking:
 *   the student who uploaded it, a faculty member who teaches that course, or an admin.
 * Files live in uploads/submissions, which the web server refuses to serve directly.
 */
require_once __DIR__ . '/includes/auth.php';
require_role('admin', 'faculty', 'student');

$sub = one('SELECT b.file_path, b.file_name, b.student_id, g.course_id FROM submissions b
            JOIN assignments g ON g.assignment_id = b.assignment_id WHERE b.submission_id = ?', [(int) ($_GET['s'] ?? 0)]);
$allowed = false;
if ($sub && $sub['file_path']) {
    if (current_role() === 'admin') {
        $allowed = true;
    } elseif (current_role() === 'student') {
        $allowed = (int) (current_student()['student_id'] ?? 0) === (int) $sub['student_id'];
    } else {
        $allowed = (bool) one('SELECT 1 FROM faculty_courses WHERE faculty_id = ? AND course_id = ?',
                              [(int) (current_faculty()['faculty_id'] ?? 0), (int) $sub['course_id']]);
    }
}
$path = $allowed ? realpath(__DIR__ . '/' . $sub['file_path']) : false;
$base = realpath(__DIR__ . '/uploads/submissions');
if (!$allowed || !$path || !$base || strpos($path, $base) !== 0 || !is_file($path)) {
    if ($sub && !$allowed) {
        log_activity('Blocked: tried to download an attachment that belongs to someone else');
    }
    stop_page(404, 'File not found', 'This file does not exist or you are not allowed to open it.');
}

header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $sub['file_name'] ?: basename($path)) . '"');
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
readfile($path);
