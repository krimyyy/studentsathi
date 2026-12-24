<?php
// Faculty dashboard: today's classes, what is waiting for marks, and students who need attention.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/data.php';
require_role('faculty');

$me = current_faculty();
$fid = (int) $me['faculty_id'];

$courses = rows(
    'SELECT c.course_id, c.course_name, c.code, c.days, c.start_time, c.end_time, c.room,
            (SELECT COUNT(*) FROM student_courses sc WHERE sc.course_id = c.course_id) AS students,
            (SELECT COUNT(*) FROM attendance a WHERE a.course_id = c.course_id) AS marks_total,
            (SELECT COUNT(*) FROM attendance a WHERE a.course_id = c.course_id AND a.status <> "Absent") AS marks_present,
            (SELECT MAX(date) FROM attendance a WHERE a.course_id = c.course_id) AS last_marked,
            (SELECT COUNT(*) FROM attendance a WHERE a.course_id = c.course_id AND a.date = CURDATE()) AS marked_today,
            (SELECT COUNT(*) FROM submissions s JOIN assignments g ON g.assignment_id = s.assignment_id
              WHERE g.course_id = c.course_id AND s.marks IS NULL) AS to_grade
     FROM courses c JOIN faculty_courses fc ON fc.course_id = c.course_id
     WHERE fc.faculty_id = ? ORDER BY c.start_time, c.course_name', [$fid]);

$studentCount = (int) scalar(
    'SELECT COUNT(DISTINCT sc.student_id) FROM student_courses sc
     JOIN faculty_courses fc ON fc.course_id = sc.course_id WHERE fc.faculty_id = ?', [$fid]);
$toGrade = array_sum(array_column($courses, 'to_grade'));
$overall = pct(array_sum(array_column($courses, 'marks_present')), array_sum(array_column($courses, 'marks_total')));
$today = array_values(array_filter($courses, fn($c) => meets_today($c['days'])));
$unmarked = count(array_filter($today, fn($c) => !$c['marked_today']));

$grading = rows(
    'SELECT g.assignment_id, g.title, g.due_date, c.course_name,
            (SELECT COUNT(*) FROM submissions s WHERE s.assignment_id = g.assignment_id AND s.marks IS NULL) AS waiting,
            (SELECT COUNT(*) FROM submissions s WHERE s.assignment_id = g.assignment_id) AS submitted
     FROM assignments g JOIN courses c ON c.course_id = g.course_id
     JOIN faculty_courses fc ON fc.course_id = g.course_id AND fc.faculty_id = ?
     HAVING waiting > 0 ORDER BY g.due_date LIMIT 6', [$fid]);

$upcoming = rows(
    'SELECT g.assignment_id, g.title, g.due_date, c.course_name,
            (SELECT COUNT(*) FROM submissions s WHERE s.assignment_id = g.assignment_id) AS submitted,
            (SELECT COUNT(*) FROM student_courses sc WHERE sc.course_id = g.course_id) AS students
     FROM assignments g JOIN courses c ON c.course_id = g.course_id
     JOIN faculty_courses fc ON fc.course_id = g.course_id AND fc.faculty_id = ?
     WHERE g.due_date >= CURDATE() ORDER BY g.due_date LIMIT 5', [$fid]);

$risk = risk_rows($fid);
$trend = attendance_trend(10, $fid);

$first = preg_replace('/^(Dr|Prof|Mr|Ms|Mrs)\.?\s+/i', '', $me['name']);
portal_header('Dashboard', '', date('l, d F Y'));
?>
<div class="hero-card mb-4">
  <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap">
    <div>
      <h2>Good <?= date('G') < 12 ? 'morning' : (date('G') < 17 ? 'afternoon' : 'evening') ?>, <?= e(explode(' ', $first)[0]) ?></h2>
      <p>
        <?php if ($today): ?>
          You have <?= count($today) ?> class<?= count($today) === 1 ? '' : 'es' ?> today<?= $unmarked ? ', ' . $unmarked . ' without attendance yet' : ', attendance is marked for all of them' ?>.
        <?php else: ?>No classes on your timetable today.<?php endif; ?>
        <?= $toGrade ? $toGrade . ' submission' . ($toGrade === 1 ? ' is' : 's are') . ' waiting for marks.' : 'Nothing is waiting for marks.' ?>
      </p>
      <div class="d-flex gap-2 flex-wrap mt-3"><span class="tag"><?= e($me['designation'] ?: 'Faculty') ?></span><?php if ($me['department']): ?><span class="tag"><?= e($me['department']) ?></span><?php endif; ?></div>
    </div>
    <div class="page-actions">
      <a class="btn btn-primary" href="faculty_attendance.php"><i class="bi bi-check2-square"></i>Mark attendance</a>
      <a class="btn btn-ghost" href="faculty_assignments.php?new=1"><i class="bi bi-plus-lg"></i>New assignment</a>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <?= kpi('My courses', count($courses), 'bi-book', $studentCount . ' students in total') ?>
  <?= kpi('Average attendance', $overall === null ? '–' : $overall . '<small>%</small>', 'bi-calendar-check', 'Present or late, all courses', level($overall), 'faculty_students.php') ?>
  <?= kpi('Waiting for marks', $toGrade, 'bi-pencil-square', $toGrade ? 'Submissions without marks' : 'All caught up', $toGrade ? 'warn' : 'ok', 'faculty_assignments.php') ?>
  <?= kpi('Need attention', count($risk), 'bi-exclamation-triangle', 'Students on the early-warning list', $risk ? 'bad' : 'ok', '#risk') ?>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="card mb-3">
      <div class="card-header"><span>Today's classes</span><span class="sub"><?= date('D, d M') ?></span></div>
      <div class="card-body">
        <?php foreach ($today as $c): ?>
          <div class="list-row">
            <div class="time-pill"><b><?= e(hm($c['start_time'])) ?></b><?= e(hm($c['end_time'])) ?></div>
            <div class="grow"><span class="title truncate"><?= e($c['course_name']) ?></span><div class="meta"><?= e($c['room'] ?: 'Room not set') ?> · <?= (int) $c['students'] ?> students</div></div>
            <?= $c['marked_today'] ? chip('Marked', 'ok') : chip('Not marked', 'warn') ?>
            <a class="btn btn-sm <?= $c['marked_today'] ? 'btn-ghost' : 'btn-primary' ?>" href="faculty_attendance.php?course=<?= (int) $c['course_id'] ?>"><?= $c['marked_today'] ? 'Edit' : 'Mark now' ?></a>
          </div>
        <?php endforeach; ?>
        <?php if (!$today) echo empty_state('bi-cup-hot', 'No classes today', 'Your timetable has nothing scheduled for ' . date('l') . '.'); ?>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-header"><span>Attendance trend <span class="sub ms-1">my courses, by week</span></span></div>
      <div class="card-body"><div class="chart" id="trend"></div></div>
    </div>

    <div class="card" id="risk">
      <div class="card-header"><span>Early warning</span><span class="sub"><?= count($risk) ?> flagged</span></div>
      <?= risk_table(array_slice($risk, 0, 8)) ?>
      <div class="card-footer">Flagged when attendance is below <?= LOW_ATTENDANCE_PERCENT ?>%, the average score is below 50%, or two or more assignments were missed. Two or more reasons means High.</div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card mb-3">
      <div class="card-header"><span>Waiting for marks</span><a class="more" href="faculty_assignments.php">All assignments <i class="bi bi-arrow-right"></i></a></div>
      <div class="card-body">
        <?php foreach ($grading as $g): ?>
          <div class="list-row">
            <div class="grow"><a class="title truncate" href="faculty_assignments.php?id=<?= (int) $g['assignment_id'] ?>"><?= e($g['title']) ?></a>
              <div class="meta"><?= e($g['course_name']) ?> · <?= $g['due_date'] < date('Y-m-d') ? 'closed ' : 'due ' ?><?= nice_date($g['due_date'], 'd M') ?></div></div>
            <span class="chip warn plain"><?= (int) $g['waiting'] ?> to grade</span>
            <a class="btn btn-ghost btn-sm" href="faculty_assignments.php?id=<?= (int) $g['assignment_id'] ?>">Grade</a>
          </div>
        <?php endforeach; ?>
        <?php if (!$grading) echo empty_state('bi-check2-circle', 'All caught up', 'Every submission in your courses has marks.'); ?>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-header"><span>My courses</span></div>
      <div class="card-body">
        <?php foreach ($courses as $c): $p = pct($c['marks_present'], $c['marks_total']); ?>
          <div class="mb-3">
            <div class="d-flex justify-content-between gap-2 mb-1"><a class="fw-500 truncate" style="color:var(--text)" href="faculty_students.php?course=<?= (int) $c['course_id'] ?>"><?= e($c['course_name']) ?></a>
              <span class="text-3 small text-nowrap"><?= e(day_names($c['days'])) ?> · <?= e(hm($c['start_time'])) ?></span></div>
            <?= meter($p) ?>
            <div class="small text-3 mt-1"><?= (int) $c['students'] ?> students · last marked <?= $c['last_marked'] ? nice_date($c['last_marked'], 'd M') : 'never' ?></div>
          </div>
        <?php endforeach; ?>
        <?php if (!$courses) echo empty_state('bi-book', 'No courses assigned', 'Ask the admin to allocate a course to you.'); ?>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-header"><span>Open assignments</span></div>
      <div class="card-body">
        <?php foreach ($upcoming as $u): ?>
          <div class="list-row">
            <div class="date-tile"><b><?= date('d', strtotime($u['due_date'])) ?></b><span><?= date('M', strtotime($u['due_date'])) ?></span></div>
            <div class="grow"><a class="title truncate" href="faculty_assignments.php?id=<?= (int) $u['assignment_id'] ?>"><?= e($u['title']) ?></a>
              <div class="meta"><?= e($u['course_name']) ?> · <?= (int) $u['submitted'] ?> of <?= (int) $u['students'] ?> submitted</div></div>
            <span class="countdown" data-countdown="<?= e($u['due_date']) ?>T23:59:59"></span>
          </div>
        <?php endforeach; ?>
        <?php if (!$upcoming) echo empty_state('bi-journal-text', 'No open assignments', 'Create one from the Assignments page.'); ?>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><span>Announcements</span><a class="more" href="inbox.php">Messages <i class="bi bi-arrow-right"></i></a></div>
      <div class="card-body"><?= announcement_list(announcements('faculty', $fid, 3)) ?></div>
    </div>
  </div>
</div>
<script>
window.addEventListener('DOMContentLoaded', function () {
  var t = <?= json_encode($trend) ?>;
  SSChart.line(document.getElementById('trend'), { labels: t.labels, series: [{ name: 'Attendance', data: t.percent }], max: 100, min: 40, suffix: '%', height: 230,
    threshold: <?= LOW_ATTENDANCE_PERCENT ?>, thresholdLabel: 'Required <?= LOW_ATTENDANCE_PERCENT ?>%', label: 'Weekly attendance in my courses', empty: 'Mark attendance to see the trend.' });
});
</script>
<?php portal_footer(['assets/js/charts.js']);
