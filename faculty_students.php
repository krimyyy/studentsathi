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
if ($courseId) {
    faculty_course($fid, $courseId);
}

$sql = 'SELECT s.full_name, s.enrollment_no, s.email, c.course_name,
          (SELECT COUNT(*) FROM attendance a WHERE a.student_id = s.student_id AND a.course_id = c.course_id) AS classes,
          (SELECT COUNT(*) FROM attendance a WHERE a.student_id = s.student_id AND a.course_id = c.course_id AND a.status <> "Absent") AS attended,
          (SELECT COUNT(*) FROM assignments g WHERE g.course_id = c.course_id) AS assignments,
          (SELECT COUNT(*) FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
            WHERE b.student_id = s.student_id AND g.course_id = c.course_id) AS submitted,
          (SELECT ROUND(100 * SUM(b.marks) / SUM(g.max_marks)) FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
            WHERE b.student_id = s.student_id AND g.course_id = c.course_id AND b.marks IS NOT NULL) AS score
        FROM student_courses sc
        JOIN student s ON s.student_id = sc.student_id
        JOIN courses c ON c.course_id = sc.course_id
        JOIN faculty_courses fc ON fc.course_id = c.course_id AND fc.faculty_id = ?';
$params = [$fid];
if ($courseId) {
    $sql .= ' WHERE c.course_id = ?';
    $params[] = $courseId;
}
$students = rows($sql . ' ORDER BY c.course_name, s.full_name', $params);

portal_header('My Students', 'bi-people-fill');
?>
<div class="card mb-3"><div class="card-body">
  <form class="row g-2 align-items-end" method="GET">
    <div class="col-md-5"><label class="form-label small" for="course">Course</label>
      <select class="form-select form-select-sm" id="course" name="course" onchange="this.form.submit()">
        <option value="0">All my courses</option>
        <?php foreach ($myCourses as $c): ?>
          <option value="<?= (int) $c['course_id'] ?>" <?= $c['course_id'] == $courseId ? 'selected' : '' ?>><?= e($c['course_name']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="col-md-7 small text-muted"><?= count($students) ?> enrolments shown. Attendance counts Present and Late; score is marks earned out of marks available in graded work.</div>
  </form>
</div></div>

<div class="card"><div class="table-responsive">
  <table class="table mb-0">
    <thead><tr><th>Student</th><th>Enrolment</th><th>Course</th><th>Attendance</th><th>Assignments submitted</th><th>Score</th></tr></thead>
    <tbody>
    <?php foreach ($students as $s): ?>
      <tr>
        <td><span class="fw-semibold"><?= e($s['full_name']) ?></span><div class="small text-muted"><?= e($s['email']) ?></div></td>
        <td><?= e($s['enrollment_no']) ?></td>
        <td><?= e($s['course_name']) ?></td>
        <td><?= pct_badge(pct($s['attended'], $s['classes'])) ?> <span class="small text-muted"><?= (int) $s['attended'] ?>/<?= (int) $s['classes'] ?></span></td>
        <td><?= (int) $s['submitted'] ?> / <?= (int) $s['assignments'] ?></td>
        <td><?= pct_badge($s['score'] === null ? null : (int) $s['score'], 50) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$students): ?><tr><td colspan="6" class="text-muted">No students found.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>
<?php portal_footer();
