<?php
/**
 * Figures for the admin analytics page. Every number is computed from the database for the chosen filters.
 *   GET institute, course, weeks (6, 10 or 16)
 * Admin only and read-only.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/data.php';
require_role('admin');
require_permission('analytics.view');

$instituteId = (int) ($_GET['institute'] ?? 0) ?: null;
$courseId = (int) ($_GET['course'] ?? 0) ?: null;
$weeks = in_array((int) ($_GET['weeks'] ?? 10), [6, 10, 16], true) ? (int) $_GET['weeks'] : 10;

// The same WHERE is reused by every query below (alias c = courses).
$where = ['1 = 1'];
$params = [];
if ($instituteId) { $where[] = 'c.institute_id = ?'; $params[] = $instituteId; }
if ($courseId)    { $where[] = 'c.course_id = ?';    $params[] = $courseId; }
$w = implode(' AND ', $where);
$since = 'CURDATE() - INTERVAL ' . $weeks . ' WEEK';

$att = one("SELECT COUNT(*) AS total, COALESCE(SUM(a.status = 'Present'), 0) AS present, COALESCE(SUM(a.status = 'Late'), 0) AS late, COALESCE(SUM(a.status = 'Absent'), 0) AS absent
            FROM attendance a JOIN courses c ON c.course_id = a.course_id WHERE $w AND a.date >= $since", $params);

$courses = rows("SELECT c.course_id, c.course_name, c.code,
        (SELECT COUNT(*) FROM student_courses sc WHERE sc.course_id = c.course_id) AS students,
        (SELECT ROUND(100 * SUM(a.status <> 'Absent') / COUNT(*)) FROM attendance a WHERE a.course_id = c.course_id AND a.date >= $since) AS attendance,
        (SELECT ROUND(100 * SUM(b.marks) / SUM(g.max_marks)) FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
          WHERE g.course_id = c.course_id AND b.marks IS NOT NULL) AS score
     FROM courses c WHERE $w ORDER BY c.course_name", $params);

// One average per student and course, then counted into grade bands.
$bands = ['A+' => 0, 'A' => 0, 'B' => 0, 'C' => 0, 'D' => 0];
foreach (rows("SELECT ROUND(100 * SUM(b.marks) / SUM(g.max_marks)) AS p FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
               JOIN courses c ON c.course_id = g.course_id WHERE $w AND b.marks IS NOT NULL GROUP BY b.student_id, g.course_id", $params) as $r) {
    $bands[grade_letter((int) $r['p'])]++;
}

$work = one("SELECT COUNT(DISTINCT g.assignment_id) AS assignments,
        (SELECT COUNT(*) FROM submissions b JOIN assignments g2 ON g2.assignment_id = b.assignment_id JOIN courses c ON c.course_id = g2.course_id WHERE $w) AS submitted,
        (SELECT COUNT(*) FROM submissions b JOIN assignments g2 ON g2.assignment_id = b.assignment_id JOIN courses c ON c.course_id = g2.course_id WHERE $w AND DATE(b.submission_date) <= g2.due_date) AS on_time,
        (SELECT COUNT(*) FROM submissions b JOIN assignments g2 ON g2.assignment_id = b.assignment_id JOIN courses c ON c.course_id = g2.course_id WHERE $w AND b.marks IS NULL) AS waiting,
        (SELECT COUNT(*) FROM assignments g2 JOIN courses c ON c.course_id = g2.course_id JOIN student_courses sc ON sc.course_id = g2.course_id WHERE $w AND g2.due_date < CURDATE()) AS expected_closed,
        (SELECT COUNT(*) FROM submissions b JOIN assignments g2 ON g2.assignment_id = b.assignment_id JOIN courses c ON c.course_id = g2.course_id WHERE $w AND g2.due_date < CURDATE()) AS submitted_closed
     FROM assignments g JOIN courses c ON c.course_id = g.course_id WHERE $w", array_merge($params, $params, $params, $params, $params, $params));

$weekday = rows("SELECT WEEKDAY(a.date) AS d, ROUND(100 * SUM(a.status <> 'Absent') / COUNT(*)) AS p FROM attendance a JOIN courses c ON c.course_id = a.course_id
                 WHERE $w AND a.date >= $since GROUP BY d ORDER BY d", $params);
$names = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

$risk = risk_rows(null, $instituteId, $courseId);
$students = (int) scalar("SELECT COUNT(DISTINCT sc.student_id) FROM student_courses sc JOIN courses c ON c.course_id = sc.course_id WHERE $w", $params);

json_out([
    'ok' => true, 'weeks' => $weeks, 'required' => LOW_ATTENDANCE_PERCENT,
    'kpi' => [
        'students' => $students,
        'attendance' => pct($att['present'] + $att['late'], $att['total']),
        'score' => (function () use ($courses) { $s = array_filter(array_column($courses, 'score'), fn($v) => $v !== null); return $s ? (int) round(array_sum($s) / count($s)) : null; })(),
        'submission_rate' => pct($work['submitted_closed'], $work['expected_closed']),
        'on_time' => pct($work['on_time'], $work['submitted']),
        'waiting' => (int) $work['waiting'], 'assignments' => (int) $work['assignments'], 'at_risk' => count($risk),
    ],
    'trend' => attendance_trend($weeks, null, $instituteId, $courseId),
    'status' => ['present' => (int) $att['present'], 'late' => (int) $att['late'], 'absent' => (int) $att['absent']],
    'courses' => array_map(fn($c) => ['name' => $c['course_name'], 'code' => $c['code'] ?: $c['course_name'], 'students' => (int) $c['students'],
        'attendance' => $c['attendance'] === null ? null : (int) $c['attendance'], 'score' => $c['score'] === null ? null : (int) $c['score']], $courses),
    'grades' => $bands,
    'weekday' => ['labels' => array_map(fn($r) => $names[(int) $r['d']], $weekday), 'data' => array_map(fn($r) => (int) $r['p'], $weekday)],
    'risk' => array_map(fn($r) => ['name' => $r['full_name'], 'enrollment' => $r['enrollment_no'], 'course' => $r['course_name'], 'level' => $r['level'], 'reasons' => $r['reasons']], array_slice($risk, 0, 50)),
]);
