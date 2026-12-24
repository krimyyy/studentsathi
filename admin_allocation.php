<?php
// Admin: decide which faculty member teaches which course and which students are enrolled.
// These links are what the Faculty and Student portals use to decide what each person may see.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('admin');
require_permission('courses.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');
    $courseId = (int) post('course_id');
    $course = one('SELECT course_id, course_name FROM courses WHERE course_id = ?', [$courseId]);
    if (!$course) {
        flash('Course not found.', 'error');
        redirect('admin_allocation.php');
    }
    if ($do === 'assign_faculty') {
        $f = one('SELECT faculty_id, name, user_id FROM faculty WHERE faculty_id = ?', [(int) post('faculty_id')]);
        if ($f) {
            q('INSERT IGNORE INTO faculty_courses (faculty_id, course_id) VALUES (?, ?)', [(int) $f['faculty_id'], $courseId]);
            notify((int) $f['user_id'], 'system', 'New course: ' . $course['course_name'], 'The admin office assigned this course to you.', 'faculty_attendance.php?course=' . $courseId);
            log_activity("Assigned {$f['name']} to {$course['course_name']}");
            flash("{$f['name']} now teaches {$course['course_name']}.");
        }
    } elseif ($do === 'unassign_faculty') {
        q('DELETE FROM faculty_courses WHERE faculty_course_id = ? AND course_id = ?', [(int) post('id'), $courseId]);
        log_activity("Removed a faculty allocation from {$course['course_name']}");
        flash('Faculty allocation removed.');
    } elseif ($do === 'enrol') {
        $added = 0;
        foreach (array_slice(array_unique(array_map('intval', (array) ($_POST['student_ids'] ?? []))), 0, 200) as $sid) {
            $s = one('SELECT user_id FROM student WHERE student_id = ?', [$sid]);
            if (!$s) continue;
            q('INSERT IGNORE INTO student_courses (student_id, course_id) VALUES (?, ?)', [$sid, $courseId]);
            if ($conn->affected_rows > 0) {
                $added++;
                if ($s['user_id']) notify((int) $s['user_id'], 'system', 'Enrolled in ' . $course['course_name'], 'The admin office added this course to your list.', 'student_dashboard.php');
            }
        }
        log_activity("Enrolled $added students in {$course['course_name']}");
        flash($added ? "$added students enrolled in {$course['course_name']}." : 'Choose at least one student.', $added ? 'success' : 'error');
    } elseif ($do === 'unenrol') {
        q('DELETE FROM student_courses WHERE student_course_id = ? AND course_id = ?', [(int) post('id'), $courseId]);
        log_activity("Removed a student from {$course['course_name']}");
        flash('Student removed from the course. Their attendance and marks stay on record.');
    }
    redirect('admin_allocation.php?course=' . $courseId);
}

$courses = rows('SELECT c.course_id, c.course_name, c.code, c.institute_id, i.name AS institute,
                        (SELECT COUNT(*) FROM student_courses sc WHERE sc.course_id = c.course_id) AS students,
                        (SELECT COUNT(*) FROM faculty_courses fc WHERE fc.course_id = c.course_id) AS teachers
                 FROM courses c LEFT JOIN institutes i ON i.institute_id = c.institute_id ORDER BY c.course_name');
$focusFaculty = (int) ($_GET['faculty'] ?? 0);
$courseId = (int) ($_GET['course'] ?? ($courses[0]['course_id'] ?? 0));
$course = null;
foreach ($courses as $c) { if ((int) $c['course_id'] === $courseId) { $course = $c; } }

$teaching = $course ? rows('SELECT fc.faculty_course_id, f.name, f.designation FROM faculty_courses fc JOIN faculty f ON f.faculty_id = fc.faculty_id WHERE fc.course_id = ? ORDER BY f.name', [$courseId]) : [];
$freeFaculty = $course ? rows('SELECT f.faculty_id, f.name, f.institute_id FROM faculty f
                               WHERE NOT EXISTS (SELECT 1 FROM faculty_courses fc WHERE fc.faculty_id = f.faculty_id AND fc.course_id = ?)
                               ORDER BY (f.institute_id = ?) DESC, f.name', [$courseId, (int) $course['institute_id']]) : [];
$enrolled = $course ? rows('SELECT sc.student_course_id, s.full_name, s.enrollment_no FROM student_courses sc JOIN student s ON s.student_id = sc.student_id
                            WHERE sc.course_id = ? ORDER BY s.full_name', [$courseId]) : [];
$candidates = $course ? rows('SELECT s.student_id, s.full_name, s.enrollment_no, s.institute_id FROM student s
                              WHERE NOT EXISTS (SELECT 1 FROM student_courses sc WHERE sc.student_id = s.student_id AND sc.course_id = ?)
                              ORDER BY (s.institute_id = ?) DESC, s.full_name', [$courseId, (int) $course['institute_id']]) : [];
$focus = $focusFaculty ? one('SELECT name FROM faculty WHERE faculty_id = ?', [$focusFaculty]) : null;

portal_header('Course Allocation', '', 'Who teaches and who studies each course');
?>
<?php if ($focus): ?>
  <div class="alert alert-info"><i class="bi bi-info-circle"></i><span>Pick a course on the left, then assign <b><?= e($focus['name']) ?></b> in the Faculty panel. They are preselected.</span></div>
<?php endif; ?>
<div class="row g-3">
  <div class="col-lg-4">
    <div class="card">
      <div class="toolbar"><div class="input-icon"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" id="courseFind" placeholder="Find a course" aria-label="Find a course"></div></div>
      <div class="pick-list" id="courseList" style="max-height:66vh">
        <?php foreach ($courses as $c): ?>
          <a class="pick<?= (int) $c['course_id'] === $courseId ? ' active' : '' ?>" href="?course=<?= (int) $c['course_id'] ?><?= $focusFaculty ? '&faculty=' . $focusFaculty : '' ?>" data-name="<?= e(strtolower($c['course_name'] . ' ' . $c['code'] . ' ' . $c['institute'])) ?>">
            <span class="min-w-0"><b class="truncate d-block"><?= e($c['course_name']) ?></b><span class="small text-3 truncate d-block"><?= e($c['code']) ?> · <?= e($c['institute']) ?></span></span>
            <span class="text-end text-nowrap small"><?= $c['teachers'] ? '<span class="text-3">' . (int) $c['students'] . ' students</span>' : chip('No faculty', 'warn') ?></span>
          </a>
        <?php endforeach; ?>
        <?php if (!$courses) echo empty_state('bi-book', 'No courses yet', 'Add a course first.', '<a class="btn btn-primary btn-sm" href="admin_mcourses.php?new=1">Add course</a>'); ?>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
  <?php if (!$course): ?>
    <div class="card"><div class="card-body"><?= empty_state('bi-diagram-3', 'Pick a course', 'Choose a course on the left to manage its faculty and students.') ?></div></div>
  <?php else: ?>
    <div class="card mb-3">
      <div class="card-header"><span><?= e($course['course_name']) ?> <span class="tag ms-1"><?= e($course['code']) ?></span></span><span class="sub"><?= e($course['institute']) ?></span></div>
      <div class="card-body">
        <div class="fw-600 mb-2">Faculty</div>
        <?php foreach ($teaching as $t): ?>
          <div class="list-row">
            <div class="grow"><?= person($t['name'], $t['designation'] ?: 'Faculty') ?></div>
            <form method="POST" data-confirm="Remove <?= e($t['name']) ?> from this course? They lose access to its attendance and assignments." data-confirm-ok="Remove">
              <input type="hidden" name="do" value="unassign_faculty"><input type="hidden" name="course_id" value="<?= $courseId ?>"><input type="hidden" name="id" value="<?= (int) $t['faculty_course_id'] ?>">
              <button class="btn btn-ghost btn-sm">Remove</button></form>
          </div>
        <?php endforeach; ?>
        <?php if (!$teaching): ?><p class="text-2 small mb-2">Nobody teaches this course yet, so no one can mark attendance or set assignments for it.</p><?php endif; ?>
        <form method="POST" class="d-flex gap-2 mt-3 flex-wrap">
          <input type="hidden" name="do" value="assign_faculty"><input type="hidden" name="course_id" value="<?= $courseId ?>">
          <label class="visually-hidden" for="faculty_id">Faculty member to assign</label>
          <select class="form-select form-select-sm" id="faculty_id" name="faculty_id" style="max-width:320px" required>
            <option value="">Choose a faculty member</option>
            <?php foreach ($freeFaculty as $f): ?>
              <option value="<?= (int) $f['faculty_id'] ?>" <?= (int) $f['faculty_id'] === $focusFaculty ? 'selected' : '' ?>><?= e($f['name']) ?><?= (int) $f['institute_id'] !== (int) $course['institute_id'] ? ' (other institute)' : '' ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i>Assign</button>
        </form>
      </div>
    </div>

    <div class="card" data-table data-page-size="10">
      <div class="card-header"><span>Enrolled students <span class="sub ms-1"><?= count($enrolled) ?></span></span>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#enrolModal" <?= $candidates ? '' : 'disabled' ?>><i class="bi bi-person-plus"></i>Enrol students</button></div>
      <div class="toolbar"><div class="input-icon"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" placeholder="Search enrolled students" aria-label="Search enrolled students" data-table-search></div></div>
      <div class="table-responsive"><table class="table">
        <thead><tr><th data-sort="text">Student</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
        <tbody>
        <?php foreach ($enrolled as $s): ?>
          <tr><td data-v="<?= e($s['full_name'] . ' ' . $s['enrollment_no']) ?>"><?= person($s['full_name'], $s['enrollment_no']) ?></td>
            <td class="actions"><form method="POST" data-confirm="Remove <?= e($s['full_name']) ?> from this course?" data-confirm-ok="Remove">
              <input type="hidden" name="do" value="unenrol"><input type="hidden" name="course_id" value="<?= $courseId ?>"><input type="hidden" name="id" value="<?= (int) $s['student_course_id'] ?>">
              <button class="btn btn-ghost btn-sm">Remove</button></form></td></tr>
        <?php endforeach; ?>
        <?php if (!$enrolled) echo empty_row(2, 'bi-people', 'No students enrolled', 'Use Enrol students to add them.'); ?>
        </tbody>
      </table></div>
    </div>

    <div class="modal fade" id="enrolModal" tabindex="-1" aria-labelledby="enrolTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><form class="modal-content" method="POST" action="admin_allocation.php">
      <div class="modal-header"><h2 class="modal-title" id="enrolTitle">Enrol students in <?= e($course['course_name']) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <input type="hidden" name="do" value="enrol"><input type="hidden" name="course_id" value="<?= $courseId ?>">
        <div class="input-icon mb-2"><i class="bi bi-search"></i><input type="search" class="form-control" id="enrolFind" placeholder="Search by name or enrolment no." aria-label="Search students"></div>
        <div class="pick-list checks" id="enrolList">
          <?php foreach ($candidates as $s): ?>
            <label class="pick" data-name="<?= e(strtolower($s['full_name'] . ' ' . $s['enrollment_no'])) ?>">
              <span class="d-flex align-items-center gap-2 min-w-0"><input type="checkbox" class="form-check-input mt-0" name="student_ids[]" value="<?= (int) $s['student_id'] ?>">
                <span class="min-w-0"><b class="truncate d-block"><?= e($s['full_name']) ?></b><span class="small text-3"><?= e($s['enrollment_no']) ?></span></span></span>
              <?= (int) $s['institute_id'] !== (int) $course['institute_id'] ? '<span class="chip plain">Other institute</span>' : '' ?>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="modal-footer"><span class="me-auto small text-2" id="enrolCount" aria-live="polite">None selected</span>
        <button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Enrol selected</button></div>
    </form></div></div>
  <?php endif; ?>
  </div>
</div>
<script>
(function () {
  function filter(input, list) {
    if (!input || !list) { return; }
    input.addEventListener('input', function () {
      var q = input.value.trim().toLowerCase();
      list.querySelectorAll('[data-name]').forEach(function (el) { el.hidden = q !== '' && el.dataset.name.indexOf(q) === -1; });
    });
  }
  filter(document.getElementById('courseFind'), document.getElementById('courseList'));
  filter(document.getElementById('enrolFind'), document.getElementById('enrolList'));
  var list = document.getElementById('enrolList'), count = document.getElementById('enrolCount');
  if (list) { list.addEventListener('change', function () { var n = list.querySelectorAll('input:checked').length; count.textContent = n ? n + ' selected' : 'None selected'; }); }
})();
</script>
<?php portal_footer();
