<?php
// Faculty: mark or correct attendance for one course on one date. The sheet works from the keyboard.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('faculty');
require_permission('attendance.mark');

$me = current_faculty();
$fid = (int) $me['faculty_id'];
$myCourses = rows('SELECT c.course_id, c.course_name, c.code, c.days FROM courses c JOIN faculty_courses fc ON fc.course_id = c.course_id
                   WHERE fc.faculty_id = ? ORDER BY c.start_time, c.course_name', [$fid]);

// Default course: the first one that meets today, otherwise the first one.
$default = (int) ($myCourses[0]['course_id'] ?? 0);
foreach ($myCourses as $c) {
    if (meets_today($c['days'])) {
        $default = (int) $c['course_id'];
        break;
    }
}
$courseId = (int) ($_REQUEST['course'] ?? $default);
$date = (string) ($_REQUEST['date'] ?? date('Y-m-d'));
$validDate = DateTime::createFromFormat('Y-m-d', $date);
if (!$validDate || $validDate->format('Y-m-d') !== $date || $date > date('Y-m-d')) {
    $date = date('Y-m-d');           // attendance cannot be marked for a future date
}

$course = $courseId ? faculty_course($fid, $courseId) : null;   // 403 if the course is not theirs

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $course) {
    $allowed = array_map('intval', array_column(rows('SELECT student_id FROM student_courses WHERE course_id = ?', [$courseId]), 'student_id'));
    $saved = 0;
    $conn->begin_transaction();
    foreach ((array) ($_POST['status'] ?? []) as $studentId => $status) {
        // Only enrolled students and only the three known values are accepted.
        if (!in_array((int) $studentId, $allowed, true) || !in_array($status, ['Present', 'Late', 'Absent'], true)) {
            continue;
        }
        q('INSERT INTO attendance (student_id, course_id, date, status, marked_by) VALUES (?, ?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE status = VALUES(status), marked_by = VALUES(marked_by)',
          [(int) $studentId, $courseId, $date, $status, $fid]);
        $saved++;
    }
    $conn->commit();

    // Tell students whose attendance in this course is now below the requirement (at most one notice a week).
    $low = rows('SELECT s.user_id, ROUND(100 * SUM(a.status <> "Absent") / COUNT(*)) AS p FROM attendance a JOIN student s ON s.student_id = a.student_id
                 WHERE a.course_id = ? AND s.user_id IS NOT NULL GROUP BY s.student_id, s.user_id HAVING p < ' . LOW_ATTENDANCE_PERCENT, [$courseId]);
    foreach ($low as $l) {
        $title = 'Attendance below ' . LOW_ATTENDANCE_PERCENT . '% in ' . $course['course_name'];
        if (!scalar('SELECT 1 FROM notifications WHERE user_id = ? AND type = "attendance" AND title = ? AND created_at > NOW() - INTERVAL 7 DAY LIMIT 1', [(int) $l['user_id'], $title])) {
            notify((int) $l['user_id'], 'attendance', $title, "Your attendance in this course is {$l['p']}%.", 'student_attendance.php?course=' . $courseId);
        }
    }
    log_activity("Marked attendance for {$course['course_name']} on $date ($saved students)");
    flash("Attendance saved for $saved students on " . nice_date($date) . '.');
    redirect("faculty_attendance.php?course=$courseId&date=$date");
}

$students = $course ? rows(
    'SELECT s.student_id, s.full_name, s.enrollment_no, a.status,
            (SELECT COUNT(*) FROM attendance x WHERE x.student_id = s.student_id AND x.course_id = sc.course_id) AS total,
            (SELECT COUNT(*) FROM attendance x WHERE x.student_id = s.student_id AND x.course_id = sc.course_id AND x.status <> "Absent") AS attended
     FROM student_courses sc
     JOIN student s ON s.student_id = sc.student_id
     LEFT JOIN attendance a ON a.student_id = s.student_id AND a.course_id = sc.course_id AND a.date = ?
     WHERE sc.course_id = ? ORDER BY s.full_name', [$date, $courseId]) : [];
$alreadyMarked = (bool) array_filter(array_column($students, 'status'));
$sessions = $course ? rows('SELECT date, COUNT(*) AS total, SUM(status <> "Absent") AS attended FROM attendance WHERE course_id = ? GROUP BY date ORDER BY date DESC LIMIT 8', [$courseId]) : [];
$isClassDay = $course && in_array(date('N', strtotime($date)), explode(',', (string) $course['days']), true);

portal_header('Attendance', '', 'Mark a whole class in a few key presses');
?>
<div class="card mb-3"><div class="card-body">
  <form class="row g-3 align-items-end" method="GET" action="faculty_attendance.php">
    <div class="col-md-5"><label class="form-label" for="course">Course</label>
      <select class="form-select" id="course" name="course" onchange="this.form.submit()">
        <?php foreach ($myCourses as $c): ?>
          <option value="<?= (int) $c['course_id'] ?>" <?= $c['course_id'] == $courseId ? 'selected' : '' ?>><?= e($c['course_name']) ?> (<?= e(day_names($c['days'])) ?>)</option>
        <?php endforeach; ?>
      </select></div>
    <div class="col-8 col-md-3"><label class="form-label" for="date">Date</label>
      <input type="date" class="form-control" id="date" name="date" value="<?= e($date) ?>" max="<?= date('Y-m-d') ?>" onchange="this.form.submit()"></div>
    <div class="col-4 col-md-2"><button class="btn btn-ghost w-100">Show</button></div>
  </form>
  <?php if ($sessions): ?>
    <div class="d-flex gap-2 flex-wrap align-items-center mt-3"><span class="small text-3">Recent sessions</span>
      <?php foreach (array_reverse($sessions) as $s): $p = pct($s['attended'], $s['total']); ?>
        <a class="chip plain <?= $s['date'] === $date ? 'accent' : '' ?>" href="?course=<?= $courseId ?>&date=<?= e($s['date']) ?>" title="<?= $p ?>% attended"><?= nice_date($s['date'], 'd M') ?> · <?= $p ?>%</a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div></div>

<?php if (!$course): ?>
  <div class="card"><div class="card-body"><?= empty_state('bi-book', 'No courses assigned', 'Ask the admin to allocate a course to you. The attendance sheet appears here after that.') ?></div></div>
<?php else: ?>
<form method="POST" action="faculty_attendance.php" id="sheet">
  <input type="hidden" name="course" value="<?= $courseId ?>">
  <input type="hidden" name="date" value="<?= e($date) ?>">
  <div class="card">
    <div class="card-header">
      <span><?= e($course['course_name']) ?> <span class="sub ms-1"><?= nice_date($date, 'l, d M Y') ?></span>
        <?= $alreadyMarked ? '<span class="chip ok ms-2">Already marked</span>' : '<span class="chip ms-2">Not marked yet</span>' ?>
        <?= !$isClassDay ? '<span class="chip warn ms-1">Not a timetable day</span>' : '' ?></span>
      <span class="d-flex gap-2 flex-wrap" aria-live="polite">
        <span class="chip ok plain"><b id="nP">0</b>&nbsp;present</span><span class="chip warn plain"><b id="nL">0</b>&nbsp;late</span><span class="chip bad plain"><b id="nA">0</b>&nbsp;absent</span>
      </span>
    </div>
    <div class="toolbar">
      <div class="input-icon"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" id="find" placeholder="Find a student" aria-label="Find a student"></div>
      <button type="button" class="btn btn-ghost btn-sm" data-all="Present"><i class="bi bi-check2-all"></i>All present</button>
      <button type="button" class="btn btn-ghost btn-sm" data-all="Absent">All absent</button>
      <span class="spacer"></span>
      <span class="small text-3 d-none d-lg-inline"><kbd>&uarr;</kbd> <kbd>&darr;</kbd> move &nbsp; <kbd>P</kbd> present &nbsp; <kbd>L</kbd> late &nbsp; <kbd>A</kbd> absent &nbsp; <kbd>Ctrl</kbd> <kbd>S</kbd> save</span>
    </div>
    <div class="table-responsive">
      <table class="table table-stack" id="attTable">
        <thead><tr><th>#</th><th>Student</th><th>Status for this date</th><th style="min-width:170px">Course attendance so far</th></tr></thead>
        <tbody>
        <?php foreach ($students as $n => $s): $status = $s['status'] ?: 'Present'; $sid = (int) $s['student_id']; ?>
          <tr tabindex="<?= $n ? -1 : 0 ?>" data-name="<?= e(strtolower($s['full_name'] . ' ' . $s['enrollment_no'])) ?>" aria-label="<?= e($s['full_name']) ?>">
            <td class="num text-3"><?= $n + 1 ?></td>
            <td class="full"><?= person($s['full_name'], $s['enrollment_no']) ?></td>
            <td>
              <div class="seg att" role="radiogroup" aria-label="Attendance for <?= e($s['full_name']) ?>">
                <?php foreach (['Present', 'Late', 'Absent'] as $opt): ?>
                  <input type="radio" name="status[<?= $sid ?>]" id="s<?= $sid . $opt ?>" value="<?= $opt ?>" <?= $status === $opt ? 'checked' : '' ?>>
                  <label for="s<?= $sid . $opt ?>"><?= $opt ?></label>
                <?php endforeach; ?>
              </div>
            </td>
            <td><?= meter(pct($s['attended'], $s['total'])) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$students) echo empty_row(4, 'bi-people', 'No students enrolled', 'The admin enrols students from Course Allocation.'); ?>
        </tbody>
      </table>
    </div>
    <?php if ($students): ?>
      <div class="card-footer sticky-foot d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span><?= count($students) ?> students. Anyone you do not change stays Present.</span>
        <button class="btn btn-primary"><i class="bi bi-check2-circle"></i>Save attendance</button>
      </div>
    <?php endif; ?>
  </div>
</form>
<?php endif; ?>
<?php portal_footer(['assets/js/attendance.js']);
