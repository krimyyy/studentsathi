<?php
// Faculty: mark or correct attendance for one course on one date.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('faculty');
require_permission('attendance.mark');

$me = current_faculty();
$fid = (int) $me['faculty_id'];
$myCourses = rows('SELECT c.course_id, c.course_name FROM courses c JOIN faculty_courses fc ON fc.course_id = c.course_id
                   WHERE fc.faculty_id = ? ORDER BY c.course_name', [$fid]);

$courseId = (int) ($_REQUEST['course'] ?? ($myCourses[0]['course_id'] ?? 0));
$date = (string) ($_REQUEST['date'] ?? date('Y-m-d'));
$validDate = DateTime::createFromFormat('Y-m-d', $date);
if (!$validDate || $validDate->format('Y-m-d') !== $date || $date > date('Y-m-d')) {
    $date = date('Y-m-d');           // attendance cannot be marked for a future date
}

$course = $courseId ? faculty_course($fid, $courseId) : null;   // 403 if the course is not theirs

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $course) {
    $allowed = array_column(rows('SELECT student_id FROM student_courses WHERE course_id = ?', [$courseId]), 'student_id');
    $saved = 0;
    $conn->begin_transaction();
    foreach ((array) ($_POST['status'] ?? []) as $studentId => $status) {
        // Only enrolled students and only the three known values are accepted.
        if (!in_array((int) $studentId, array_map('intval', $allowed), true) || !in_array($status, ['Present', 'Late', 'Absent'], true)) {
            continue;
        }
        q('INSERT INTO attendance (student_id, course_id, date, status, marked_by) VALUES (?, ?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE status = VALUES(status), marked_by = VALUES(marked_by)',
          [(int) $studentId, $courseId, $date, $status, $fid]);
        $saved++;
    }
    $conn->commit();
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

portal_header('Attendance', 'bi-calendar-check');
?>
<div class="card mb-3"><div class="card-body">
  <form class="row g-2 align-items-end" method="GET" action="faculty_attendance.php">
    <div class="col-md-5"><label class="form-label small" for="course">Course</label>
      <select class="form-select form-select-sm" id="course" name="course">
        <?php foreach ($myCourses as $c): ?>
          <option value="<?= (int) $c['course_id'] ?>" <?= $c['course_id'] == $courseId ? 'selected' : '' ?>><?= e($c['course_name']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="col-md-3"><label class="form-label small" for="date">Date</label>
      <input type="date" class="form-control form-control-sm" id="date" name="date" value="<?= e($date) ?>" max="<?= date('Y-m-d') ?>"></div>
    <div class="col-md-2"><button class="btn btn-outline-primary btn-sm w-100">Show</button></div>
  </form>
</div></div>

<?php if (!$course): ?>
  <div class="alert alert-info">No courses are assigned to you yet.</div>
<?php else: ?>
<form method="POST" action="faculty_attendance.php">
  <input type="hidden" name="course" value="<?= $courseId ?>">
  <input type="hidden" name="date" value="<?= e($date) ?>">
  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
      <span><?= e($course['course_name']) ?> · <?= nice_date($date, 'l, d M Y') ?>
        <?= $alreadyMarked ? '<span class="badge text-bg-success ms-1">Already marked</span>' : '<span class="badge text-bg-secondary ms-1">Not marked yet</span>' ?></span>
      <span>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-all="Present">All present</button>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-all="Absent">All absent</button>
      </span>
    </div>
    <div class="table-responsive">
      <table class="table mb-0">
        <thead><tr><th>#</th><th>Student</th><th>Enrolment</th><th>Status for this date</th><th>Course attendance so far</th></tr></thead>
        <tbody>
        <?php foreach ($students as $n => $s): $status = $s['status'] ?: 'Present'; $sid = (int) $s['student_id']; ?>
          <tr>
            <td><?= $n + 1 ?></td>
            <td class="fw-semibold"><?= e($s['full_name']) ?></td>
            <td><?= e($s['enrollment_no']) ?></td>
            <td>
              <div class="btn-group att-options" role="group" aria-label="Attendance for <?= e($s['full_name']) ?>">
                <?php foreach (['Present' => 'success', 'Late' => 'warning', 'Absent' => 'danger'] as $opt => $colour): ?>
                  <input type="radio" class="btn-check" name="status[<?= $sid ?>]" id="s<?= $sid . $opt ?>" value="<?= $opt ?>" <?= $status === $opt ? 'checked' : '' ?>>
                  <label class="btn btn-outline-<?= $colour ?>" for="s<?= $sid . $opt ?>"><?= $opt ?></label>
                <?php endforeach; ?>
              </div>
            </td>
            <td><?= pct_badge(pct($s['attended'], $s['total'])) ?> <span class="text-muted small"><?= (int) $s['attended'] ?>/<?= (int) $s['total'] ?></span></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$students): ?><tr><td colspan="5" class="text-muted">No students are enrolled in this course.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?php if ($students): ?>
      <div class="card-body border-top"><button class="btn btn-primary btn-sm"><i class="bi bi-check2-circle me-1"></i>Save attendance</button></div>
    <?php endif; ?>
  </div>
</form>
<script>
document.querySelectorAll('[data-all]').forEach(function (button) {
  button.addEventListener('click', function () {
    document.querySelectorAll('input[type=radio][value="' + button.dataset.all + '"]').forEach(function (r) { r.checked = true; });
  });
});
</script>
<?php endif; ?>
<?php portal_footer();
