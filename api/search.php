<?php
/**
 * Command palette search. Each role only gets results it is allowed to open:
 * admin searches everything, faculty their own courses, students their own courses.
 */
require_once __DIR__ . '/../includes/auth.php';
require_role('admin', 'faculty', 'student');

$q = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) {
    json_out(['ok' => true, 'results' => []]);
}
$like = '%' . addcslashes(mb_substr($q, 0, 60), '%_\\') . '%';
$out = [];
$add = function (string $group, string $label, string $sub, string $href, string $icon) use (&$out) {
    $out[] = compact('group', 'label', 'sub', 'href', 'icon');
};

if (current_role() === 'admin') {
    foreach (rows('SELECT full_name, email, enrollment_no FROM student WHERE full_name LIKE ? OR email LIKE ? OR enrollment_no LIKE ? ORDER BY full_name LIMIT 6', [$like, $like, $like]) as $r) {
        $add('Students', $r['full_name'], $r['enrollment_no'] . ' · ' . $r['email'], 'admin_mstudents.php?q=' . urlencode($r['enrollment_no'] ?: $r['email']), 'bi-person');
    }
    foreach (rows('SELECT f.name, f.department, u.email FROM faculty f JOIN users u ON u.user_id = f.user_id WHERE f.name LIKE ? OR u.email LIKE ? OR f.department LIKE ? ORDER BY f.name LIMIT 5', [$like, $like, $like]) as $r) {
        $add('Faculty', $r['name'], trim($r['department'] . ' · ' . $r['email'], ' ·'), 'admin_mfaculty.php?q=' . urlencode($r['email']), 'bi-person-video3');
    }
    foreach (rows('SELECT c.course_name, c.code, i.name FROM courses c LEFT JOIN institutes i ON i.institute_id = c.institute_id WHERE c.course_name LIKE ? OR c.code LIKE ? ORDER BY c.course_name LIMIT 5', [$like, $like]) as $r) {
        $add('Courses', $r['course_name'], trim($r['code'] . ' · ' . $r['name'], ' ·'), 'admin_mcourses.php?q=' . urlencode($r['course_name']), 'bi-book');
    }
    foreach (rows('SELECT name, address FROM institutes WHERE name LIKE ? OR address LIKE ? ORDER BY name LIMIT 4', [$like, $like]) as $r) {
        $add('Institutes', $r['name'], (string) $r['address'], 'admin_minstitutes.php?q=' . urlencode($r['name']), 'bi-bank');
    }
} elseif (current_role() === 'faculty') {
    $fid = (int) (current_faculty()['faculty_id'] ?? 0);
    foreach (rows('SELECT DISTINCT s.full_name, s.enrollment_no FROM student s JOIN student_courses sc ON sc.student_id = s.student_id
                   JOIN faculty_courses fc ON fc.course_id = sc.course_id AND fc.faculty_id = ?
                   WHERE s.full_name LIKE ? OR s.enrollment_no LIKE ? ORDER BY s.full_name LIMIT 6', [$fid, $like, $like]) as $r) {
        $add('My students', $r['full_name'], (string) $r['enrollment_no'], 'faculty_students.php?q=' . urlencode((string) $r['enrollment_no']), 'bi-person');
    }
    foreach (rows('SELECT g.assignment_id, g.title, c.course_name, g.due_date FROM assignments g JOIN courses c ON c.course_id = g.course_id
                   JOIN faculty_courses fc ON fc.course_id = g.course_id AND fc.faculty_id = ? WHERE g.title LIKE ? ORDER BY g.due_date DESC LIMIT 6', [$fid, $like]) as $r) {
        $add('Assignments', $r['title'], $r['course_name'] . ' · due ' . date('d M', strtotime($r['due_date'])), 'faculty_assignments.php?id=' . (int) $r['assignment_id'], 'bi-journal-text');
    }
    foreach (rows('SELECT c.course_id, c.course_name, c.code FROM courses c JOIN faculty_courses fc ON fc.course_id = c.course_id AND fc.faculty_id = ?
                   WHERE c.course_name LIKE ? OR c.code LIKE ? LIMIT 5', [$fid, $like, $like]) as $r) {
        $add('My courses', $r['course_name'], 'Open the attendance sheet', 'faculty_attendance.php?course=' . (int) $r['course_id'], 'bi-calendar-check');
    }
} else {
    $sid = (int) (current_student()['student_id'] ?? 0);
    foreach (rows('SELECT g.assignment_id, g.title, c.course_name, g.due_date FROM assignments g JOIN courses c ON c.course_id = g.course_id
                   JOIN student_courses sc ON sc.course_id = g.course_id AND sc.student_id = ? WHERE g.title LIKE ? ORDER BY g.due_date DESC LIMIT 6', [$sid, $like]) as $r) {
        $add('Assignments', $r['title'], $r['course_name'] . ' · due ' . date('d M', strtotime($r['due_date'])), 'student_assignments.php?id=' . (int) $r['assignment_id'], 'bi-journal-text');
    }
    foreach (rows('SELECT c.course_id, c.course_name, c.code FROM courses c JOIN student_courses sc ON sc.course_id = c.course_id AND sc.student_id = ?
                   WHERE c.course_name LIKE ? OR c.code LIKE ? LIMIT 5', [$sid, $like, $like]) as $r) {
        $add('My courses', $r['course_name'], 'See my attendance', 'student_attendance.php?course=' . (int) $r['course_id'], 'bi-calendar-check');
    }
}

json_out(['ok' => true, 'results' => $out]);
