<?php
// Faculty dashboard: live figures for the courses assigned to the signed-in faculty member.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('faculty');

$me = current_faculty();
$fid = (int) $me['faculty_id'];

$courses = rows(
    'SELECT c.course_id, c.course_name,
            (SELECT COUNT(*) FROM student_courses sc WHERE sc.course_id = c.course_id) AS students,
            (SELECT COUNT(*) FROM attendance a WHERE a.course_id = c.course_id) AS marks_total,
            (SELECT COUNT(*) FROM attendance a WHERE a.course_id = c.course_id AND a.status <> "Absent") AS marks_present,
            (SELECT MAX(date) FROM attendance a WHERE a.course_id = c.course_id) AS last_marked,
            (SELECT COUNT(*) FROM submissions s JOIN assignments g ON g.assignment_id = s.assignment_id
              WHERE g.course_id = c.course_id AND s.marks IS NULL) AS to_grade
     FROM courses c JOIN faculty_courses fc ON fc.course_id = c.course_id
     WHERE fc.faculty_id = ? ORDER BY c.course_name', [$fid]);

$studentCount = (int) scalar(
    'SELECT COUNT(DISTINCT sc.student_id) FROM student_courses sc
     JOIN faculty_courses fc ON fc.course_id = sc.course_id WHERE fc.faculty_id = ?', [$fid]);
$toGrade   = array_sum(array_column($courses, 'to_grade'));
$overall   = pct(array_sum(array_column($courses, 'marks_present')), array_sum(array_column($courses, 'marks_total')));

// Early-warning list: combines three signals per student and course so the faculty
// member can act before the end of term, not after.
//   1. attendance below the required percentage
//   2. average score below 50% in graded work
//   3. two or more assignments missed (past due, nothing submitted)
$records = rows(
    'SELECT s.full_name, s.enrollment_no, c.course_name,
        (SELECT COUNT(*) FROM attendance a WHERE a.student_id = s.student_id AND a.course_id = c.course_id) AS classes,
        (SELECT COUNT(*) FROM attendance a WHERE a.student_id = s.student_id AND a.course_id = c.course_id AND a.status <> "Absent") AS attended,
        (SELECT ROUND(100 * SUM(b.marks) / SUM(g.max_marks)) FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
          WHERE b.student_id = s.student_id AND g.course_id = c.course_id AND b.marks IS NOT NULL) AS score,
        (SELECT COUNT(*) FROM assignments g WHERE g.course_id = c.course_id AND g.due_date < CURDATE()
          AND NOT EXISTS (SELECT 1 FROM submissions b WHERE b.assignment_id = g.assignment_id AND b.student_id = s.student_id)) AS missed
     FROM student_courses sc
     JOIN student s ON s.student_id = sc.student_id
     JOIN courses c ON c.course_id = sc.course_id
     JOIN faculty_courses fc ON fc.course_id = c.course_id AND fc.faculty_id = ?', [$fid]);

$low = [];
foreach ($records as $r) {
    $att = pct($r['attended'], $r['classes']);
    $reasons = [];
    if ($att !== null && $att < LOW_ATTENDANCE_PERCENT)  $reasons[] = "Attendance $att%";
    if ($r['score'] !== null && $r['score'] < 50)        $reasons[] = "Average score {$r['score']}%";
    if ($r['missed'] >= 2)                               $reasons[] = "{$r['missed']} assignments missed";
    if ($reasons) {
        $low[] = $r + ['reasons' => $reasons, 'level' => count($reasons) >= 2 ? 'High' : 'Watch'];
    }
}
usort($low, fn($a, $b) => count($b['reasons']) <=> count($a['reasons']) ?: strcmp($a['full_name'], $b['full_name']));
$low = array_slice($low, 0, 10);

$upcoming = rows(
    'SELECT g.assignment_id, g.title, g.due_date, c.course_name,
            (SELECT COUNT(*) FROM submissions s WHERE s.assignment_id = g.assignment_id) AS submitted,
            (SELECT COUNT(*) FROM student_courses sc WHERE sc.course_id = g.course_id) AS students
     FROM assignments g JOIN courses c ON c.course_id = g.course_id
     JOIN faculty_courses fc ON fc.course_id = g.course_id AND fc.faculty_id = ?
     WHERE g.due_date >= CURDATE() ORDER BY g.due_date LIMIT 5', [$fid]);

portal_header('Faculty Dashboard');
?>
<p class="text-muted small mb-3"><?= e($me['designation'] ?: 'Faculty') ?><?= $me['department'] ? ', ' . e($me['department']) : '' ?></p>

<div class="row g-3 mb-3">
  <?= stat_card('My courses', count($courses), 'bi-book') ?>
  <?= stat_card('My students', $studentCount, 'bi-people-fill') ?>
  <?= stat_card('Average attendance', $overall === null ? '–' : $overall . '%', 'bi-calendar-check', 'Present or late, all courses') ?>
  <?= stat_card('Waiting for grading', $toGrade, 'bi-pencil-square', $toGrade ? 'Submissions without marks' : 'All caught up') ?>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="card mb-3"><div class="card-header">My courses</div>
      <div class="table-responsive">
        <table class="table mb-0">
          <thead><tr><th>Course</th><th>Students</th><th>Attendance</th><th>Last marked</th><th>To grade</th><th>Attendance sheet</th></tr></thead>
          <tbody>
          <?php foreach ($courses as $c): $p = pct($c['marks_present'], $c['marks_total']); ?>
            <tr>
              <td class="fw-semibold"><?= e($c['course_name']) ?></td>
              <td><?= (int) $c['students'] ?></td>
              <td><div class="d-flex align-items-center gap-2"><?= progress_bar($p) ?><span><?= $p === null ? '–' : $p . '%' ?></span></div></td>
              <td><?= $c['last_marked'] ? nice_date($c['last_marked'], 'd M') : '–' ?></td>
              <td><?= (int) $c['to_grade'] ?></td>
              <td class="text-end text-nowrap"><a class="btn btn-outline-primary btn-sm" href="faculty_attendance.php?course=<?= (int) $c['course_id'] ?>">Mark</a></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$courses): ?><tr><td colspan="6" class="text-muted">No courses are assigned to you yet. Ask the admin to allocate a course.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card"><div class="card-header">Early warning: students who need attention</div>
      <div class="table-responsive">
        <table class="table mb-0">
          <thead><tr><th>Student</th><th>Course</th><th>Risk</th><th>Why</th></tr></thead>
          <tbody>
          <?php foreach ($low as $r): ?>
            <tr><td><span class="fw-semibold"><?= e($r['full_name']) ?></span><div class="small text-muted"><?= e($r['enrollment_no']) ?></div></td>
                <td><?= e($r['course_name']) ?></td>
                <td><span class="badge <?= $r['level'] === 'High' ? 'text-bg-danger' : 'text-bg-warning' ?>"><?= $r['level'] ?></span></td>
                <td><?php foreach ($r['reasons'] as $why): ?><span class="badge text-bg-light border me-1"><?= e($why) ?></span><?php endforeach; ?></td></tr>
          <?php endforeach; ?>
          <?php if (!$low): ?><tr><td colspan="4" class="text-muted">No student is currently flagged.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
      <div class="card-body border-top small text-muted py-2">Flagged when attendance is below <?= LOW_ATTENDANCE_PERCENT ?>%, the average score is below 50%, or two or more assignments were missed. Two or more reasons = High.</div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card mb-3"><div class="card-header">Open assignments</div>
      <div class="card-body">
        <?php foreach ($upcoming as $u): ?>
          <div class="announcement">
            <a class="fw-semibold text-decoration-none" href="faculty_assignments.php?id=<?= (int) $u['assignment_id'] ?>"><?= e($u['title']) ?></a>
            <div class="small text-muted"><?= e($u['course_name']) ?> · due <?= nice_date($u['due_date'], 'd M') ?> · <?= (int) $u['submitted'] ?> of <?= (int) $u['students'] ?> submitted</div>
          </div>
        <?php endforeach; ?>
        <?php if (!$upcoming): ?><p class="text-muted small mb-0">No open assignments.</p><?php endif; ?>
      </div>
    </div>
    <div class="card"><div class="card-header">Announcements</div>
      <div class="card-body"><?= announcement_list(announcements('faculty', $fid)) ?></div>
    </div>
  </div>
</div>
<?php portal_footer();
