<?php
// Student dashboard: what the signed-in student needs first. Attendance, deadlines and recent marks.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('student');

$me = current_student();
$sid = (int) $me['student_id'];

$courses = rows(
    'SELECT c.course_id, c.course_name, c.code, c.days, c.start_time, c.end_time, c.room,
            (SELECT GROUP_CONCAT(f.name SEPARATOR ", ") FROM faculty_courses fc JOIN faculty f ON f.faculty_id = fc.faculty_id
              WHERE fc.course_id = c.course_id) AS teachers,
            (SELECT COUNT(*) FROM attendance a WHERE a.course_id = c.course_id AND a.student_id = sc.student_id) AS classes,
            (SELECT COUNT(*) FROM attendance a WHERE a.course_id = c.course_id AND a.student_id = sc.student_id AND a.status <> "Absent") AS attended
     FROM student_courses sc JOIN courses c ON c.course_id = sc.course_id
     WHERE sc.student_id = ? ORDER BY c.start_time, c.course_name', [$sid]);
$attendance = pct(array_sum(array_column($courses, 'attended')), array_sum(array_column($courses, 'classes')));
$today = array_values(array_filter($courses, fn($c) => meets_today($c['days'])));

$pending = rows(
    'SELECT g.assignment_id, g.title, g.due_date, g.max_marks, c.course_name, c.code
     FROM assignments g JOIN courses c ON c.course_id = g.course_id
     JOIN student_courses sc ON sc.course_id = g.course_id AND sc.student_id = ?
     LEFT JOIN submissions b ON b.assignment_id = g.assignment_id AND b.student_id = sc.student_id
     WHERE b.submission_id IS NULL AND g.due_date >= CURDATE() ORDER BY g.due_date', [$sid]);

$score = one(
    'SELECT SUM(b.marks) AS got, SUM(g.max_marks) AS outof, COUNT(*) AS n
     FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
     WHERE b.student_id = ? AND b.marks IS NOT NULL', [$sid]);
$avg = $score['outof'] ? (int) round(100 * $score['got'] / $score['outof']) : null;
$recent = rows(
    'SELECT g.assignment_id, g.title, g.max_marks, b.marks, b.remarks, b.graded_at, c.course_name
     FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id JOIN courses c ON c.course_id = g.course_id
     WHERE b.student_id = ? AND b.marks IS NOT NULL ORDER BY b.graded_at DESC LIMIT 5', [$sid]);
$waiting = (int) scalar('SELECT COUNT(*) FROM submissions WHERE student_id = ? AND marks IS NULL', [$sid]);

// Score history, oldest first, for the small trend line.
$history = array_map('intval', array_column(rows(
    'SELECT ROUND(100 * b.marks / g.max_marks) AS p FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
     WHERE b.student_id = ? AND b.marks IS NOT NULL ORDER BY g.due_date', [$sid]), 'p'));

$first = explode(' ', $me['full_name'])[0];
portal_header('Dashboard', '', date('l, d F Y'));
?>
<div class="hero-card mb-4">
  <div class="d-flex align-items-center gap-4 flex-wrap">
    <div class="ring" style="--p:<?= (int) $attendance ?>;--c:var(--<?= $attendance !== null && $attendance < LOW_ATTENDANCE_PERCENT ? 'bad' : 'ok' ?>)" role="img" aria-label="Overall attendance <?= (int) $attendance ?> percent">
      <div><b><?= $attendance === null ? '–' : $attendance . '%' ?></b><span>attendance</span></div>
    </div>
    <div class="flex-grow-1" style="min-width:220px">
      <h2>Hello, <?= e($first) ?></h2>
      <p>
        <?php if ($attendance !== null && $attendance < LOW_ATTENDANCE_PERCENT): ?>
          Your attendance is below the required <?= LOW_ATTENDANCE_PERCENT ?>%. <a href="student_attendance.php">See how many classes you need</a>.
        <?php elseif ($pending): ?>
          You have <?= count($pending) ?> assignment<?= count($pending) === 1 ? '' : 's' ?> to submit. The next one is due <?= nice_date($pending[0]['due_date'], 'l, d M') ?>.
        <?php else: ?>
          Nothing is due right now. Your attendance meets the <?= LOW_ATTENDANCE_PERCENT ?>% requirement.
        <?php endif; ?>
      </p>
      <div class="d-flex gap-2 flex-wrap mt-3">
        <span class="tag"><?= e($me['enrollment_no'] ?: 'No enrolment number') ?></span>
        <?php if ($me['course']): ?><span class="tag"><?= e($me['course']) ?></span><?php endif; ?>
      </div>
    </div>
    <div class="page-actions">
      <a class="btn btn-primary" href="student_assignments.php"><i class="bi bi-journal-text"></i>Assignments</a>
      <a class="btn btn-ghost" href="student_report.php"><i class="bi bi-file-earmark-text"></i>Report card</a>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <?= kpi('Attendance', $attendance === null ? '–' : $attendance . '<small>%</small>', 'bi-calendar-check', 'Required: ' . LOW_ATTENDANCE_PERCENT . '%', $attendance !== null && $attendance < LOW_ATTENDANCE_PERCENT ? 'bad' : 'ok', 'student_attendance.php') ?>
  <?= kpi('To submit', count($pending), 'bi-hourglass-split', $pending ? 'Next due ' . nice_date($pending[0]['due_date'], 'd M') : 'Nothing pending', $pending ? 'warn' : '', 'student_assignments.php') ?>
  <?= kpi('Average score', $avg === null ? '–' : $avg . '<small>%</small>', 'bi-award', (int) $score['n'] . ' graded, grade ' . grade_letter($avg), '', 'student_report.php') ?>
  <?= kpi('Waiting for marks', $waiting, 'bi-inbox', $waiting ? 'Submitted, not graded yet' : 'Everything is graded') ?>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="card mb-3">
      <div class="card-header"><span>Upcoming deadlines</span><a class="more" href="student_assignments.php?view=calendar">Calendar view <i class="bi bi-arrow-right"></i></a></div>
      <div class="card-body">
        <?php foreach ($pending as $p): ?>
          <div class="list-row">
            <div class="date-tile"><b><?= date('d', strtotime($p['due_date'])) ?></b><span><?= date('M', strtotime($p['due_date'])) ?></span></div>
            <div class="grow">
              <a class="title truncate" href="student_assignments.php?id=<?= (int) $p['assignment_id'] ?>"><?= e($p['title']) ?></a>
              <div class="meta"><?= e($p['course_name']) ?> · <?= (int) $p['max_marks'] ?> marks</div>
            </div>
            <span class="countdown" data-countdown="<?= e($p['due_date']) ?>T23:59:59">due <?= nice_date($p['due_date'], 'd M') ?></span>
            <a class="btn btn-primary btn-sm" href="student_assignments.php?id=<?= (int) $p['assignment_id'] ?>">Submit</a>
          </div>
        <?php endforeach; ?>
        <?php if (!$pending) echo empty_state('bi-check2-circle', 'You are all caught up', 'You have submitted everything that is due.'); ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><span>Recent marks</span><a class="more" href="student_assignments.php">All assignments <i class="bi bi-arrow-right"></i></a></div>
      <?php if ($recent): ?>
      <div class="table-responsive">
        <table class="table table-stack">
          <thead><tr><th>Assignment</th><th>Marks</th><th>Score</th><th>Remarks</th></tr></thead>
          <tbody>
          <?php foreach ($recent as $r): $p = pct($r['marks'], $r['max_marks']); ?>
            <tr>
              <td><a class="cell-main" href="student_assignments.php?id=<?= (int) $r['assignment_id'] ?>"><?= e($r['title']) ?></a><span class="cell-sub"><?= e($r['course_name']) ?> · <?= e(time_ago($r['graded_at'])) ?></span></td>
              <td class="num fw-600"><?= (int) $r['marks'] ?> <span class="text-3 fw-normal">/ <?= (int) $r['max_marks'] ?></span></td>
              <td><?= pct_badge($p, 50) ?></td>
              <td class="text-2 small"><?= e($r['remarks'] ?: '–') ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php else: echo '<div class="card-body">' . empty_state('bi-award', 'No graded work yet', 'Marks appear here once your faculty grades a submission.') . '</div>'; endif; ?>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card mb-3">
      <div class="card-header"><span>Today's classes</span><span class="sub"><?= date('D, d M') ?></span></div>
      <div class="card-body">
        <?php foreach ($today as $c): ?>
          <div class="list-row">
            <div class="time-pill"><b><?= e(hm($c['start_time'])) ?></b><?= e(hm($c['end_time'])) ?></div>
            <div class="grow"><span class="title truncate"><?= e($c['course_name']) ?></span><div class="meta"><?= e($c['room'] ?: 'Room not set') ?> · <?= e($c['teachers'] ?: 'Faculty not assigned') ?></div></div>
            <span class="tag"><?= e($c['code']) ?></span>
          </div>
        <?php endforeach; ?>
        <?php if (!$today) echo empty_state('bi-cup-hot', 'No classes today', 'Your timetable has nothing scheduled for ' . date('l') . '.'); ?>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-header"><span>My courses</span><a class="more" href="student_attendance.php">Attendance <i class="bi bi-arrow-right"></i></a></div>
      <div class="card-body">
        <?php foreach ($courses as $c): $p = pct($c['attended'], $c['classes']); ?>
          <div class="mb-3">
            <div class="d-flex justify-content-between gap-2 mb-1"><span class="fw-500 truncate"><?= e($c['course_name']) ?></span><span class="text-3 small num"><?= (int) $c['attended'] ?>/<?= (int) $c['classes'] ?> classes</span></div>
            <?= meter($p) ?>
          </div>
        <?php endforeach; ?>
        <?php if (!$courses) echo empty_state('bi-book', 'No courses yet', 'Ask the admin office to enrol you in a course.'); ?>
        <?php if (count($history) > 1): ?>
          <div class="pt-3 mt-1" style="border-top:1px solid var(--line)">
            <div class="d-flex justify-content-between small text-3 mb-1"><span>Score trend across graded work</span><span class="num"><?= end($history) ?>% latest</span></div>
            <div id="scoreSpark" style="height:44px"></div>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><span>Announcements</span><a class="more" href="inbox.php">Messages <i class="bi bi-arrow-right"></i></a></div>
      <div class="card-body"><?= announcement_list(announcements('student', $sid, 3)) ?></div>
    </div>
  </div>
</div>
<script>window.addEventListener('DOMContentLoaded', function () { SSChart.spark(document.getElementById('scoreSpark'), <?= json_encode($history) ?>); });</script>
<?php portal_footer(['assets/js/charts.js']);
