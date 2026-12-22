<?php
// Student dashboard: the signed-in student's own courses, attendance, deadlines and marks.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('student');

$me = current_student();
$sid = (int) $me['student_id'];

$courses = rows(
    'SELECT c.course_id, c.course_name,
            (SELECT GROUP_CONCAT(f.name SEPARATOR ", ") FROM faculty_courses fc JOIN faculty f ON f.faculty_id = fc.faculty_id
              WHERE fc.course_id = c.course_id) AS teachers,
            (SELECT COUNT(*) FROM attendance a WHERE a.course_id = c.course_id AND a.student_id = sc.student_id) AS classes,
            (SELECT COUNT(*) FROM attendance a WHERE a.course_id = c.course_id AND a.student_id = sc.student_id AND a.status <> "Absent") AS attended
     FROM student_courses sc JOIN courses c ON c.course_id = sc.course_id
     WHERE sc.student_id = ? ORDER BY c.course_name', [$sid]);
$attendance = pct(array_sum(array_column($courses, 'attended')), array_sum(array_column($courses, 'classes')));

$pending = rows(
    'SELECT g.assignment_id, g.title, g.due_date, g.max_marks, c.course_name, DATEDIFF(g.due_date, CURDATE()) AS days_left
     FROM assignments g JOIN courses c ON c.course_id = g.course_id
     JOIN student_courses sc ON sc.course_id = g.course_id AND sc.student_id = ?
     LEFT JOIN submissions b ON b.assignment_id = g.assignment_id AND b.student_id = sc.student_id
     WHERE b.submission_id IS NULL AND g.due_date >= CURDATE() ORDER BY g.due_date', [$sid]);

$score = one(
    'SELECT SUM(b.marks) AS got, SUM(g.max_marks) AS outof, COUNT(*) AS n
     FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
     WHERE b.student_id = ? AND b.marks IS NOT NULL', [$sid]);
$recent = rows(
    'SELECT g.title, g.max_marks, b.marks, b.remarks, c.course_name
     FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id JOIN courses c ON c.course_id = g.course_id
     WHERE b.student_id = ? AND b.marks IS NOT NULL ORDER BY b.graded_at DESC LIMIT 4', [$sid]);

portal_header('Student Dashboard');
?>
<p class="text-muted small mb-3">Enrolment no. <?= e($me['enrollment_no'] ?: 'not assigned') ?><?= $me['course'] ? ' · ' . e($me['course']) : '' ?></p>

<?php if ($attendance !== null && $attendance < LOW_ATTENDANCE_PERCENT): ?>
  <div class="alert alert-warning py-2 small"><i class="bi bi-exclamation-triangle me-1"></i>
    Your overall attendance is <?= $attendance ?>%, below the required <?= LOW_ATTENDANCE_PERCENT ?>%.</div>
<?php endif; ?>

<div class="row g-3 mb-3">
  <?= stat_card('My courses', count($courses), 'bi-book') ?>
  <?= stat_card('Attendance', $attendance === null ? '–' : $attendance . '%', 'bi-calendar-check', 'Required: ' . LOW_ATTENDANCE_PERCENT . '%') ?>
  <?= stat_card('Assignments due', count($pending), 'bi-hourglass-split', $pending ? 'Next: ' . nice_date($pending[0]['due_date'], 'd M') : 'Nothing pending') ?>
  <?= stat_card('Average score', $score['outof'] ? round(100 * $score['got'] / $score['outof']) . '%' : '–', 'bi-award', (int) $score['n'] . ' graded assignments') ?>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="card mb-3"><div class="card-header">My courses</div>
      <div class="table-responsive">
        <table class="table mb-0">
          <thead><tr><th>Course</th><th>Faculty</th><th>Attendance</th><th>Classes</th></tr></thead>
          <tbody>
          <?php foreach ($courses as $c): $p = pct($c['attended'], $c['classes']); ?>
            <tr><td class="fw-semibold"><?= e($c['course_name']) ?></td><td><?= e($c['teachers'] ?: 'Not assigned') ?></td>
                <td><div class="d-flex align-items-center gap-2"><?= progress_bar($p) ?><span><?= $p === null ? '–' : $p . '%' ?></span></div></td>
                <td><?= (int) $c['attended'] ?>/<?= (int) $c['classes'] ?></td></tr>
          <?php endforeach; ?>
          <?php if (!$courses): ?><tr><td colspan="4" class="text-muted">You are not enrolled in a course yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <div class="card"><div class="card-header">Latest marks</div>
      <div class="table-responsive">
        <table class="table mb-0">
          <thead><tr><th>Assignment</th><th>Course</th><th>Marks</th><th>Remarks</th></tr></thead>
          <tbody>
          <?php foreach ($recent as $r): ?>
            <tr><td><?= e($r['title']) ?></td><td><?= e($r['course_name']) ?></td>
                <td class="fw-semibold"><?= (int) $r['marks'] ?> / <?= (int) $r['max_marks'] ?></td><td class="small"><?= e($r['remarks']) ?></td></tr>
          <?php endforeach; ?>
          <?php if (!$recent): ?><tr><td colspan="4" class="text-muted">No graded work yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card mb-3"><div class="card-header">Upcoming deadlines</div>
      <div class="card-body">
        <?php foreach ($pending as $p): ?>
          <div class="announcement d-flex justify-content-between align-items-center gap-2">
            <div><span class="fw-semibold"><?= e($p['title']) ?></span>
              <div class="small text-muted"><?= e($p['course_name']) ?> · due <?= nice_date($p['due_date'], 'd M') ?>
                <span class="badge <?= $p['days_left'] <= 2 ? 'text-bg-danger' : 'text-bg-light border' ?>"><?= $p['days_left'] == 0 ? 'today' : (int) $p['days_left'] . ' days left' ?></span></div></div>
            <a class="btn btn-primary btn-sm" href="student_assignments.php?id=<?= (int) $p['assignment_id'] ?>">Submit</a>
          </div>
        <?php endforeach; ?>
        <?php if (!$pending): ?><p class="text-muted small mb-0">You have submitted everything that is due.</p><?php endif; ?>
      </div>
    </div>
    <div class="card"><div class="card-header">Announcements</div>
      <div class="card-body"><?= announcement_list(announcements('student', $sid)) ?></div>
    </div>
  </div>
</div>
<?php portal_footer();
