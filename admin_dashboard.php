<?php
// Admin dashboard: key numbers, what needs attention today, the early-warning list and recent activity.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/data.php';
require_role('admin');

$count = one('SELECT (SELECT COUNT(*) FROM student) AS students, (SELECT COUNT(*) FROM faculty) AS faculty, (SELECT COUNT(*) FROM courses) AS courses,
                     (SELECT COUNT(*) FROM institutes) AS institutes,
                     (SELECT COUNT(*) FROM student WHERE created_at >= CURDATE() - INTERVAL 30 DAY) AS new_students,
                     (SELECT COUNT(*) FROM submissions WHERE marks IS NULL) AS to_grade,
                     (SELECT COUNT(*) FROM assignments WHERE due_date >= CURDATE()) AS open_assignments,
                     (SELECT COUNT(*) FROM courses c WHERE NOT EXISTS (SELECT 1 FROM faculty_courses fc WHERE fc.course_id = c.course_id)) AS no_faculty,
                     (SELECT COUNT(*) FROM student s WHERE NOT EXISTS (SELECT 1 FROM student_courses sc WHERE sc.student_id = s.student_id)) AS no_course,
                     (SELECT COUNT(*) FROM activity_log WHERE activity LIKE "Blocked%" AND timestamp >= CURDATE() - INTERVAL 6 DAY) AS blocked');
$att30 = one('SELECT COUNT(*) AS total, SUM(status <> "Absent") AS attended FROM attendance WHERE date >= CURDATE() - INTERVAL 30 DAY');
$attendance = pct($att30['attended'], $att30['total']);
$trend = attendance_trend(10);
$risk = risk_rows();
$high = count(array_filter($risk, fn($r) => $r['level'] === 'High'));

// Classes on today's timetable and whether attendance is in.
$todayClasses = array_values(array_filter(rows(
    'SELECT c.course_id, c.course_name, c.days, c.start_time, c.end_time, c.room,
            (SELECT GROUP_CONCAT(f.name SEPARATOR ", ") FROM faculty_courses fc JOIN faculty f ON f.faculty_id = fc.faculty_id WHERE fc.course_id = c.course_id) AS teachers,
            (SELECT COUNT(*) FROM attendance a WHERE a.course_id = c.course_id AND a.date = CURDATE()) AS marked
     FROM courses c ORDER BY c.start_time, c.course_name'), fn($c) => meets_today($c['days'])));
$unmarked = count(array_filter($todayClasses, fn($c) => !$c['marked']));

$perInstitute = rows('SELECT i.name, (SELECT COUNT(*) FROM student s WHERE s.institute_id = i.institute_id) AS n FROM institutes i ORDER BY n DESC');
$recent = rows('SELECT l.activity, l.timestamp, l.user_type, u.full_name FROM activity_log l LEFT JOIN users u ON u.user_id = l.user_id ORDER BY l.log_id DESC LIMIT 8');
$unread = unread_messages();

$todo = [];
if ($count['no_faculty']) $todo[] = ['bi-person-x', $count['no_faculty'] . ' course' . ($count['no_faculty'] == 1 ? ' has' : 's have') . ' no faculty member', 'Nobody can mark attendance or set assignments for them.', 'admin_allocation.php', 'Allocate'];
if ($count['no_course'])  $todo[] = ['bi-person-dash', $count['no_course'] . ' student' . ($count['no_course'] == 1 ? ' is' : 's are') . ' not enrolled in any course', 'They see an empty portal until they are enrolled.', 'admin_allocation.php', 'Enrol'];
if ($high)                $todo[] = ['bi-exclamation-triangle', $high . ' student' . ($high == 1 ? ' is' : 's are') . ' at high risk', 'Two or more warning signs in the same course.', '#risk', 'Review'];
if ($count['blocked'])    $todo[] = ['bi-shield-exclamation', $count['blocked'] . ' blocked access attempt' . ($count['blocked'] == 1 ? '' : 's') . ' in 7 days', 'Someone opened a page their role is not allowed to see.', 'admin_activity.php?kind=blocked', 'Open log'];
if ($unread)              $todo[] = ['bi-chat-dots', $unread . ' unread message' . ($unread == 1 ? '' : 's'), 'From faculty or students.', 'admin_message.php', 'Read'];

portal_header('Dashboard', '', date('l, d F Y'));
?>
<div class="hero-card mb-4">
  <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap">
    <div>
      <h2>Good <?= date('G') < 12 ? 'morning' : (date('G') < 17 ? 'afternoon' : 'evening') ?>, <?= e(explode(' ', current_name())[0]) ?></h2>
      <p><?= count($todayClasses) ?> class<?= count($todayClasses) === 1 ? ' is' : 'es are' ?> on today's timetable<?= $todayClasses ? ($unmarked ? ', ' . $unmarked . ' without attendance so far' : ', all with attendance marked') : '' ?>.
         <?= count($risk) ?> student<?= count($risk) === 1 ? ' is' : 's are' ?> on the early-warning list.</p>
    </div>
    <div class="page-actions">
      <a class="btn btn-primary" href="admin_mstudents.php?new=1"><i class="bi bi-person-plus"></i>Add student</a>
      <a class="btn btn-ghost" href="admin_message.php?tab=announce"><i class="bi bi-megaphone"></i>Announce</a>
      <button type="button" class="btn btn-ghost" data-open-palette><i class="bi bi-search"></i>Search <kbd class="ms-1">Ctrl K</kbd></button>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <?= kpi('Students', (int) $count['students'], 'bi-people', $count['new_students'] . ' joined in the last 30 days', '', 'admin_mstudents.php') ?>
  <?= kpi('Faculty', (int) $count['faculty'], 'bi-person-badge', $count['courses'] . ' courses in ' . $count['institutes'] . ' institutes', '', 'admin_mfaculty.php') ?>
  <?= kpi('Attendance, 30 days', $attendance === null ? '–' : $attendance . '<small>%</small>', 'bi-calendar-check', 'Required: ' . LOW_ATTENDANCE_PERCENT . '%', level($attendance), 'admin_analytics.php') ?>
  <?= kpi('At risk', count($risk), 'bi-exclamation-triangle', $high . ' high, ' . (count($risk) - $high) . ' watch', $risk ? ($high ? 'bad' : 'warn') : 'ok', '#risk') ?>
</div>

<div class="row g-3">
  <div class="col-xl-8">
    <div class="card mb-3">
      <div class="card-header"><span>Attendance trend <span class="sub ms-1">all courses, by week</span></span><a class="more" href="admin_analytics.php">Analytics <i class="bi bi-arrow-right"></i></a></div>
      <div class="card-body"><div class="chart" id="trend"></div></div>
    </div>

    <div class="card mb-3" id="risk">
      <div class="card-header"><span>Early warning</span>
        <span class="d-flex gap-3 align-items-center"><span class="sub"><?= count($risk) ?> flagged</span><a class="more" href="admin_export.php?what=risk"><i class="bi bi-download"></i> CSV</a></span></div>
      <?php usort($risk, fn($a, $b) => [$b['level'] === 'High', count($b['reasons'])] <=> [$a['level'] === 'High', count($a['reasons'])]); ?>
      <?= risk_table(array_slice($risk, 0, 8)) ?>
      <div class="card-footer">Flagged when attendance is below <?= LOW_ATTENDANCE_PERCENT ?>%, the average score is below 50%, or two or more assignments were missed.<?= count($risk) > 8 ? ' Showing 8 of ' . count($risk) . '; the rest are in Analytics.' : '' ?></div>
    </div>

    <div class="card">
      <div class="card-header"><span>Today's classes</span><span class="sub"><?= date('D, d M') ?></span></div>
      <div class="card-body">
        <?php foreach ($todayClasses as $c): ?>
          <div class="list-row">
            <div class="time-pill"><b><?= e(hm($c['start_time'])) ?></b><?= e(hm($c['end_time'])) ?></div>
            <div class="grow"><span class="title truncate"><?= e($c['course_name']) ?></span><div class="meta truncate"><?= e($c['teachers'] ?: 'No faculty assigned') ?><?= $c['room'] ? ' · ' . e($c['room']) : '' ?></div></div>
            <?= $c['marked'] ? chip('Attendance in', 'ok') : chip('Not marked', $c['teachers'] ? 'warn' : 'bad') ?>
          </div>
        <?php endforeach; ?>
        <?php if (!$todayClasses) echo empty_state('bi-cup-hot', 'No classes today', 'Nothing is on the timetable for ' . date('l') . '.'); ?>
      </div>
    </div>
  </div>

  <div class="col-xl-4">
    <div class="card mb-3">
      <div class="card-header"><span>Needs attention</span><span class="sub"><?= count($todo) ?></span></div>
      <div class="card-body">
        <?php foreach ($todo as [$icon, $title, $text, $href, $label]): ?>
          <div class="list-row">
            <span class="kpi-icon flex-none"><i class="bi <?= $icon ?>"></i></span>
            <div class="grow"><span class="title"><?= e($title) ?></span><div class="meta" style="white-space:normal"><?= e($text) ?></div></div>
            <a class="btn btn-ghost btn-sm" href="<?= e($href) ?>"><?= e($label) ?></a>
          </div>
        <?php endforeach; ?>
        <?php if (!$todo) echo empty_state('bi-check2-circle', 'Nothing needs you right now', 'Courses are staffed, students are enrolled and the inbox is clear.'); ?>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-header"><span>Students by institute</span></div>
      <div class="card-body"><div class="chart" id="byInstitute"></div></div>
    </div>

    <div class="card mb-3">
      <div class="card-header"><span>Coursework</span></div>
      <div class="card-body">
        <div class="kv"><span>Open assignments</span><span class="num"><?= (int) $count['open_assignments'] ?></span></div>
        <div class="kv"><span>Submissions waiting for marks</span><span class="num"><?= (int) $count['to_grade'] ?></span></div>
        <div class="kv"><span>Classes today without attendance</span><span class="num"><?= $unmarked ?></span></div>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><span>Recent activity</span><a class="more" href="admin_activity.php">Full log <i class="bi bi-arrow-right"></i></a></div>
      <div class="card-body">
        <?php if ($recent): ?><div class="timeline">
          <?php foreach ($recent as $r): $a = (string) $r['activity']; ?>
            <div class="tl-item<?= strpos($a, 'Blocked') === 0 ? ' k-blocked' : (strpos($a, 'Signed') === 0 ? ' k-signin' : ' k-change') ?>">
              <span class="what" style="min-width:0"><?= e(mb_strimwidth($a, 0, 90, '…')) ?><br><span class="who"><?= e($r['full_name'] ?: 'Not signed in') ?> · <?= e(time_ago($r['timestamp'])) ?></span></span></div>
          <?php endforeach; ?></div>
        <?php else: echo empty_state('bi-clock-history', 'No activity yet'); endif; ?>
      </div>
    </div>
  </div>
</div>
<script>
window.addEventListener('DOMContentLoaded', function () {
  var t = <?= json_encode($trend) ?>, inst = <?= json_encode(array_map(fn($i) => ['label' => $i['name'], 'value' => (int) $i['n']], $perInstitute)) ?>;
  SSChart.line(document.getElementById('trend'), { labels: t.labels, series: [{ name: 'Attendance', data: t.percent }], max: 100, min: 40, suffix: '%', height: 250,
    threshold: <?= LOW_ATTENDANCE_PERCENT ?>, thresholdLabel: 'Required <?= LOW_ATTENDANCE_PERCENT ?>%', label: 'Weekly attendance across all courses', empty: 'Attendance has not been marked yet.' });
  SSChart.donut(document.getElementById('byInstitute'), { items: inst, caption: 'students', label: 'Students by institute', empty: 'Add institutes and students to see the split.' });
});
</script>
<?php portal_footer(['assets/js/charts.js']);
