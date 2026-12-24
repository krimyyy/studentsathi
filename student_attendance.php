<?php
// Student: own attendance as a heat-map calendar, per course and day by day. A student only ever sees their own rows.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('student');
require_permission('attendance.view_own');

$me = current_student();
$sid = (int) $me['student_id'];

$summary = rows(
    'SELECT c.course_id, c.course_name, c.code, COUNT(a.attendance_id) AS classes,
            COALESCE(SUM(a.status = "Present"), 0) AS present, COALESCE(SUM(a.status = "Late"), 0) AS late,
            COALESCE(SUM(a.status = "Absent"), 0) AS absent
     FROM student_courses sc JOIN courses c ON c.course_id = sc.course_id
     LEFT JOIN attendance a ON a.course_id = c.course_id AND a.student_id = sc.student_id
     WHERE sc.student_id = ? GROUP BY c.course_id, c.course_name, c.code ORDER BY c.course_name', [$sid]);

$courseId = (int) ($_GET['course'] ?? 0);
if ($courseId && !in_array($courseId, array_map('intval', array_column($summary, 'course_id')), true)) {
    $courseId = 0;                    // not one of this student's courses
}
$records = rows('SELECT a.date, a.status, a.course_id, c.course_name FROM attendance a JOIN courses c ON c.course_id = a.course_id
                 WHERE a.student_id = ? ORDER BY a.date DESC, c.course_name', [$sid]);

// Heat map: one cell per day for the last 16 weeks, coloured by that day's marks.
$byDay = [];
foreach ($records as $r) {
    if (!$courseId || (int) $r['course_id'] === $courseId) {
        $byDay[$r['date']][] = $r;
    }
}
$start = strtotime('monday this week -15 weeks');
$cells = [];
$months = [];
for ($i = 0; $i < 16 * 7; $i++) {
    $ts = strtotime("+$i days", $start);
    $date = date('Y-m-d', $ts);
    if ($i % 7 === 0) {
        $months[] = ($i === 0 || (int) date('j', $ts) <= 7) ? date('M', $ts) : '';
    }
    if ($ts > time()) {
        $cells[] = '<i class="d0"></i>';
        continue;
    }
    $marks = $byDay[$date] ?? [];
    $class = '';
    if ($marks) {
        $statuses = array_column($marks, 'status');
        $absent = count(array_filter($statuses, fn($s) => $s === 'Absent'));
        $class = $absent === count($statuses) ? 'a' : ($absent ? 'm' : (in_array('Late', $statuses, true) ? 'l' : 'p'));
    }
    $tip = date('D, d M', $ts) . ': ' . ($marks ? implode(', ', array_map(fn($m) => $m['course_name'] . ' ' . strtolower($m['status']), $marks)) : 'no class marked');
    $cells[] = '<i class="' . $class . ($date === date('Y-m-d') ? ' today' : '') . '" data-tip="' . e($tip) . '"></i>';
}

$totalClasses = array_sum(array_column($summary, 'classes'));
$totalAttended = array_sum(array_column($summary, 'present')) + array_sum(array_column($summary, 'late'));
$overall = pct($totalAttended, $totalClasses);
$chip = ['Present' => 'ok', 'Late' => 'warn', 'Absent' => 'bad'];

portal_header('My Attendance', '', 'Present and Late both count as attended');
?>
<div class="row g-3 mb-4">
  <?= kpi('Overall attendance', $overall === null ? '–' : $overall . '<small>%</small>', 'bi-calendar-check', 'Required: ' . LOW_ATTENDANCE_PERCENT . '%', level($overall)) ?>
  <?= kpi('Classes attended', $totalAttended . ' <small>/ ' . $totalClasses . '</small>', 'bi-check2-all', 'Across ' . count($summary) . ' courses') ?>
  <?= kpi('Late arrivals', (int) array_sum(array_column($summary, 'late')), 'bi-clock', 'Counted as attended') ?>
  <?= kpi('Absences', (int) array_sum(array_column($summary, 'absent')), 'bi-calendar-x', 'Classes missed', array_sum(array_column($summary, 'absent')) ? 'warn' : '') ?>
</div>

<div class="card mb-3">
  <div class="card-header">
    <span>Last 16 weeks <span class="sub ms-1"><?= $courseId ? 'one course' : 'all courses' ?></span></span>
    <div class="seg" role="group" aria-label="Filter the calendar by course">
      <a href="student_attendance.php" class="<?= $courseId ? '' : 'active' ?>">All</a>
      <?php foreach ($summary as $s): ?>
        <a href="?course=<?= (int) $s['course_id'] ?>" class="<?= $courseId === (int) $s['course_id'] ? 'active' : '' ?>" title="<?= e($s['course_name']) ?>"><?= e($s['code'] ?: $s['course_name']) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="card-body">
    <div style="overflow-x:auto">
      <div class="heat-wrap" style="width:max-content">
        <div class="heat-days" aria-hidden="true" style="margin-top:19px"><span>Mon</span><span></span><span>Wed</span><span></span><span>Fri</span><span></span><span>Sun</span></div>
        <div>
          <div class="heat-months" aria-hidden="true"><?php foreach ($months as $m) echo '<span>' . $m . '</span>'; ?></div>
          <div class="heat" role="img" aria-label="Attendance heat map for the last 16 weeks. Overall attendance <?= (int) $overall ?> percent."><?= implode('', $cells) ?></div>
        </div>
      </div>
    </div>
    <div class="legend mt-3">
      <span><i style="background:var(--ok)"></i>Present</span><span><i style="background:var(--warn)"></i>Late</span>
      <span><i style="background:linear-gradient(135deg,var(--ok) 50%,var(--bad) 50%)"></i>Attended some, missed some</span>
      <span><i style="background:var(--bad)"></i>Absent</span><span><i style="background:var(--heat-0)"></i>No class</span>
    </div>
  </div>
</div>

<div class="card mb-3">
  <div class="card-header"><span>By course</span></div>
  <div class="table-responsive">
    <table class="table table-stack">
      <thead><tr><th>Course</th><th>Held</th><th>Present</th><th>Late</th><th>Absent</th><th style="min-width:170px">Attendance</th><th>To stay at <?= LOW_ATTENDANCE_PERCENT ?>%</th></tr></thead>
      <tbody>
      <?php foreach ($summary as $s):
          $attended = $s['present'] + $s['late'];
          $p = pct($attended, $s['classes']);
          // Classes in a row that must be attended to reach the requirement, or that can be missed while staying above it.
          $need = 0;
          while ($s['classes'] > 0 && 100 * ($attended + $need) / ($s['classes'] + $need) < LOW_ATTENDANCE_PERCENT) { $need++; }
          $spare = 0;
          while ($s['classes'] > 0 && !$need && 100 * $attended / ($s['classes'] + $spare + 1) >= LOW_ATTENDANCE_PERCENT) { $spare++; }
      ?>
        <tr>
          <td><a class="cell-main" href="?course=<?= (int) $s['course_id'] ?>"><?= e($s['course_name']) ?></a><span class="cell-sub"><?= e($s['code']) ?></span></td>
          <td class="num"><?= (int) $s['classes'] ?></td><td class="num"><?= (int) $s['present'] ?></td><td class="num"><?= (int) $s['late'] ?></td><td class="num"><?= (int) $s['absent'] ?></td>
          <td><?= meter($p) ?></td>
          <td><?= $need ? '<span class="chip bad">Attend the next ' . $need . '</span>' : ($s['classes'] ? '<span class="text-2">Can miss ' . $spare . ' more</span>' : '<span class="text-3">–</span>') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$summary) echo empty_row(7, 'bi-book', 'No courses yet', 'You are not enrolled in a course yet.'); ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card" data-table>
  <div class="card-header"><span>Day by day</span></div>
  <div class="toolbar">
    <div class="input-icon"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" placeholder="Search a date or course" aria-label="Search the record" data-table-search></div>
    <select class="form-select form-select-sm" data-table-filter="1" aria-label="Filter by course">
      <option value="">All courses</option>
      <?php foreach ($summary as $s): ?><option <?= $courseId === (int) $s['course_id'] ? 'selected' : '' ?>><?= e($s['course_name']) ?></option><?php endforeach; ?>
    </select>
    <select class="form-select form-select-sm" data-table-filter="2" aria-label="Filter by status">
      <option value="">Any status</option><option>Present</option><option>Late</option><option>Absent</option>
    </select>
  </div>
  <div class="table-responsive">
    <table class="table">
      <thead><tr><th data-sort="text">Date</th><th data-sort="text">Course</th><th data-sort="text">Status</th></tr></thead>
      <tbody>
      <?php foreach ($records as $r): ?>
        <tr><td data-v="<?= e($r['date']) ?>"><?= nice_date($r['date'], 'D, d M Y') ?></td><td><?= e($r['course_name']) ?></td>
            <td data-v="<?= e($r['status']) ?>"><?= chip($r['status'], $chip[$r['status']]) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$records) echo empty_row(3, 'bi-calendar', 'Nothing marked yet', 'Your attendance will show here after your first class.'); ?>
      </tbody>
    </table>
  </div>
</div>
<?php portal_footer();
