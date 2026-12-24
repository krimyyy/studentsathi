<?php
// Faculty: academic record of every student enrolled in the faculty member's courses.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('faculty');
require_permission('students.view_enrolled');

$me = current_faculty();
$fid = (int) $me['faculty_id'];
$myCourses = rows('SELECT c.course_id, c.course_name FROM courses c JOIN faculty_courses fc ON fc.course_id = c.course_id
                   WHERE fc.faculty_id = ? ORDER BY c.course_name', [$fid]);
$courseId = (int) ($_GET['course'] ?? 0);
$selected = '';
if ($courseId) {
    $selected = faculty_course($fid, $courseId)['course_name'];       // 403 if the course is not theirs
}

$students = rows(
    'SELECT s.full_name, s.enrollment_no, s.email, c.course_name,
          (SELECT COUNT(*) FROM attendance a WHERE a.student_id = s.student_id AND a.course_id = c.course_id) AS classes,
          (SELECT COUNT(*) FROM attendance a WHERE a.student_id = s.student_id AND a.course_id = c.course_id AND a.status <> "Absent") AS attended,
          (SELECT COUNT(*) FROM assignments g WHERE g.course_id = c.course_id AND g.due_date < CURDATE()) AS assignments,
          (SELECT COUNT(*) FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
            WHERE b.student_id = s.student_id AND g.course_id = c.course_id AND g.due_date < CURDATE()) AS submitted,
          (SELECT ROUND(100 * SUM(b.marks) / SUM(g.max_marks)) FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
            WHERE b.student_id = s.student_id AND g.course_id = c.course_id AND b.marks IS NOT NULL) AS score
        FROM student_courses sc
        JOIN student s ON s.student_id = sc.student_id
        JOIN courses c ON c.course_id = sc.course_id
        JOIN faculty_courses fc ON fc.course_id = c.course_id AND fc.faculty_id = ?
        ORDER BY s.full_name, c.course_name', [$fid]);

portal_header('My Students', '', count($students) . ' enrolments across ' . count($myCourses) . ' courses');
?>
<div class="card" data-table>
  <div class="toolbar">
    <div class="input-icon"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" placeholder="Search by name, email or enrolment no." aria-label="Search students" data-table-search value="<?= e($_GET['q'] ?? '') ?>"></div>
    <select class="form-select form-select-sm" data-table-filter="1" aria-label="Filter by course"><option value="">All my courses</option>
      <?php foreach ($myCourses as $c): ?><option <?= $c['course_name'] === $selected ? 'selected' : '' ?>><?= e($c['course_name']) ?></option><?php endforeach; ?></select>
    <select class="form-select form-select-sm" data-table-filter="5" aria-label="Filter by standing"><option value="">Any standing</option><option>Needs attention</option><option>On track</option></select>
  </div>
  <div class="table-responsive">
    <table class="table table-stack">
      <thead><tr><th data-sort="text">Student</th><th data-sort="text">Course</th><th data-sort="num" style="min-width:160px">Attendance</th><th data-sort="num">Submitted</th><th data-sort="num">Score</th><th data-sort="text">Standing</th></tr></thead>
      <tbody>
      <?php foreach ($students as $s):
          $att = pct($s['attended'], $s['classes']); $score = $s['score'] === null ? null : (int) $s['score'];
          $flag = ($att !== null && $att < LOW_ATTENDANCE_PERCENT) || ($score !== null && $score < 50) || ($s['assignments'] - $s['submitted'] >= 2); ?>
        <tr>
          <td data-v="<?= e($s['full_name']) ?>"><?= person($s['full_name'], $s['enrollment_no'] . ' · ' . $s['email']) ?></td>
          <td data-v="<?= e($s['course_name']) ?>"><?= e($s['course_name']) ?></td>
          <td data-v="<?= $att ?? -1 ?>"><?= meter($att) ?><span class="cell-sub"><?= (int) $s['attended'] ?> of <?= (int) $s['classes'] ?> classes</span></td>
          <td data-v="<?= (int) $s['submitted'] ?>" class="num"><?= (int) $s['submitted'] ?> / <?= (int) $s['assignments'] ?></td>
          <td data-v="<?= $score ?? -1 ?>"><?= pct_badge($score, 50) ?> <?= $score !== null ? '<span class="tag ms-1">' . grade_letter($score) . '</span>' : '' ?></td>
          <td data-v="<?= $flag ? 'Needs attention' : 'On track' ?>"><?= $flag ? chip('Needs attention', 'bad') : chip('On track', 'ok') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$students) echo empty_row(6, 'bi-people', 'No students yet', 'Students appear here once the admin enrols them in your courses.'); ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer">Attendance counts Present and Late. Score is marks earned out of marks available in graded work. Submitted counts closed assignments.</div>
</div>
<?php portal_footer();
