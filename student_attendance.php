<?php
// Student: own attendance, per course and day by day. A student can only ever see their own rows.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('student');
require_permission('attendance.view_own');

$me = current_student();
$sid = (int) $me['student_id'];

$summary = rows(
    'SELECT c.course_id, c.course_name, COUNT(a.attendance_id) AS classes,
            COALESCE(SUM(a.status = "Present"), 0) AS present, COALESCE(SUM(a.status = "Late"), 0) AS late,
            COALESCE(SUM(a.status = "Absent"), 0) AS absent
     FROM student_courses sc JOIN courses c ON c.course_id = sc.course_id
     LEFT JOIN attendance a ON a.course_id = c.course_id AND a.student_id = sc.student_id
     WHERE sc.student_id = ? GROUP BY c.course_id, c.course_name ORDER BY c.course_name', [$sid]);

$courseId = (int) ($_GET['course'] ?? 0);
$sql = 'SELECT a.date, a.status, c.course_name FROM attendance a JOIN courses c ON c.course_id = a.course_id WHERE a.student_id = ?';
$params = [$sid];
if ($courseId) {
    $sql .= ' AND a.course_id = ?';
    $params[] = $courseId;
}
$records = rows($sql . ' ORDER BY a.date DESC, c.course_name LIMIT 60', $params);
$colours = ['Present' => 'text-bg-success', 'Late' => 'text-bg-warning', 'Absent' => 'text-bg-danger'];

portal_header('My Attendance', 'bi-calendar-check');
?>
<div class="card mb-3"><div class="card-header">Summary by course</div>
  <div class="table-responsive">
    <table class="table mb-0">
      <thead><tr><th>Course</th><th>Classes held</th><th>Present</th><th>Late</th><th>Absent</th><th>Attendance</th><th>Classes needed for <?= LOW_ATTENDANCE_PERCENT ?>%</th></tr></thead>
      <tbody>
      <?php foreach ($summary as $s):
          $attended = $s['present'] + $s['late'];
          $p = pct($attended, $s['classes']);
          // How many classes in a row must be attended to reach the required percentage.
          $need = 0;
          while ($s['classes'] > 0 && 100 * ($attended + $need) / ($s['classes'] + $need) < LOW_ATTENDANCE_PERCENT) { $need++; }
      ?>
        <tr>
          <td><a class="fw-semibold text-decoration-none" href="?course=<?= (int) $s['course_id'] ?>"><?= e($s['course_name']) ?></a></td>
          <td><?= (int) $s['classes'] ?></td><td><?= (int) $s['present'] ?></td><td><?= (int) $s['late'] ?></td><td><?= (int) $s['absent'] ?></td>
          <td><?= pct_badge($p) ?></td>
          <td><?= $need ? 'Attend the next ' . $need : '<span class="text-muted">On track</span>' ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$summary): ?><tr><td colspan="7" class="text-muted">You are not enrolled in a course yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card"><div class="card-header d-flex justify-content-between">
    <span>Day-by-day record <?= $courseId ? '(filtered)' : '' ?></span>
    <?php if ($courseId): ?><a href="student_attendance.php" class="small">Show all courses</a><?php endif; ?></div>
  <div class="table-responsive">
    <table class="table mb-0">
      <thead><tr><th>Date</th><th>Course</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($records as $r): ?>
        <tr><td><?= nice_date($r['date'], 'D, d M Y') ?></td><td><?= e($r['course_name']) ?></td>
            <td><span class="badge <?= $colours[$r['status']] ?>"><?= e($r['status']) ?></span></td></tr>
      <?php endforeach; ?>
      <?php if (!$records): ?><tr><td colspan="3" class="text-muted">No attendance has been marked yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php portal_footer();
