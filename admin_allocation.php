<?php
// Admin: decide which faculty member teaches which course and which student is enrolled where.
// These links are what the Faculty and Student portals use to decide what each person may see.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('admin');
require_permission('courses.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');
    $course = (int) post('course_id');
    if ($do === 'assign_faculty') {
        q('INSERT IGNORE INTO faculty_courses (faculty_id, course_id) VALUES (?, ?)', [(int) post('faculty_id'), $course]);
        log_activity('Assigned faculty #' . (int) post('faculty_id') . " to course #$course");
        flash('Faculty assigned to course.');
    } elseif ($do === 'unassign_faculty') {
        q('DELETE FROM faculty_courses WHERE faculty_course_id = ?', [(int) post('id')]);
        log_activity('Removed a faculty course allocation');
        flash('Allocation removed.');
    } elseif ($do === 'enrol') {
        q('INSERT IGNORE INTO student_courses (student_id, course_id) VALUES (?, ?)', [(int) post('student_id'), $course]);
        log_activity('Enrolled student #' . (int) post('student_id') . " in course #$course");
        flash('Student enrolled.');
    } elseif ($do === 'unenrol') {
        q('DELETE FROM student_courses WHERE student_course_id = ?', [(int) post('id')]);
        log_activity('Removed a student enrolment');
        flash('Enrolment removed.');
    }
    redirect('admin_allocation.php' . ($course ? '?course=' . $course : ''));
}

$courses  = rows('SELECT c.course_id, c.course_name, i.name AS institute,
                         (SELECT COUNT(*) FROM student_courses sc WHERE sc.course_id = c.course_id) AS students
                  FROM courses c LEFT JOIN institutes i ON i.institute_id = c.institute_id ORDER BY c.course_name');
$faculty  = rows('SELECT faculty_id, name FROM faculty ORDER BY name');
$students = rows('SELECT student_id, full_name, enrollment_no FROM student ORDER BY full_name');
$teaching = rows('SELECT fc.faculty_course_id, f.name, c.course_name FROM faculty_courses fc
                  JOIN faculty f ON f.faculty_id = fc.faculty_id JOIN courses c ON c.course_id = fc.course_id ORDER BY c.course_name, f.name');
$courseId = (int) ($_GET['course'] ?? ($courses[0]['course_id'] ?? 0));
$enrolled = rows('SELECT sc.student_course_id, s.full_name, s.enrollment_no FROM student_courses sc
                  JOIN student s ON s.student_id = sc.student_id WHERE sc.course_id = ? ORDER BY s.full_name', [$courseId]);

function course_options(array $courses, int $selected = 0): string
{
    $html = '';
    foreach ($courses as $c) {
        $html .= '<option value="' . (int) $c['course_id'] . '"' . ($c['course_id'] == $selected ? ' selected' : '') . '>' . e($c['course_name']) . '</option>';
    }
    return $html;
}

portal_header('Course Allocation', 'bi-diagram-3');
?>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="card"><div class="card-header">Faculty teaching each course</div>
      <div class="card-body border-bottom">
        <form method="POST" class="row g-2">
          <input type="hidden" name="do" value="assign_faculty">
          <div class="col-5"><select class="form-select form-select-sm" name="faculty_id" aria-label="Faculty" required>
            <?php foreach ($faculty as $f): ?><option value="<?= (int) $f['faculty_id'] ?>"><?= e($f['name']) ?></option><?php endforeach; ?></select></div>
          <div class="col-5"><select class="form-select form-select-sm" name="course_id" aria-label="Course" required><?= course_options($courses) ?></select></div>
          <div class="col-2"><button class="btn btn-primary btn-sm w-100">Assign</button></div>
        </form>
      </div>
      <div class="table-responsive">
        <table class="table mb-0">
          <thead><tr><th>Course</th><th>Faculty</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($teaching as $t): ?>
            <tr><td><?= e($t['course_name']) ?></td><td><?= e($t['name']) ?></td>
              <td class="text-end"><form method="POST" class="d-inline"><input type="hidden" name="do" value="unassign_faculty"><input type="hidden" name="id" value="<?= (int) $t['faculty_course_id'] ?>">
                <button class="btn btn-outline-danger btn-sm" aria-label="Remove allocation"><i class="bi bi-x-lg"></i></button></form></td></tr>
          <?php endforeach; ?>
          <?php if (!$teaching): ?><tr><td colspan="3" class="text-muted">No allocations yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card"><div class="card-header">Students enrolled in a course</div>
      <div class="card-body border-bottom">
        <form method="GET" class="mb-2">
          <select class="form-select form-select-sm" name="course" aria-label="Show course" onchange="this.form.submit()">
            <?php foreach ($courses as $c): ?>
              <option value="<?= (int) $c['course_id'] ?>" <?= $c['course_id'] == $courseId ? 'selected' : '' ?>><?= e($c['course_name']) ?> (<?= (int) $c['students'] ?> students)</option>
            <?php endforeach; ?>
          </select>
        </form>
        <form method="POST" class="row g-2">
          <input type="hidden" name="do" value="enrol"><input type="hidden" name="course_id" value="<?= $courseId ?>">
          <div class="col-9"><select class="form-select form-select-sm" name="student_id" aria-label="Student" required>
            <?php foreach ($students as $s): ?><option value="<?= (int) $s['student_id'] ?>"><?= e($s['full_name']) ?> (<?= e($s['enrollment_no']) ?>)</option><?php endforeach; ?></select></div>
          <div class="col-3"><button class="btn btn-primary btn-sm w-100">Enrol</button></div>
        </form>
      </div>
      <div class="table-responsive" style="max-height:420px;overflow-y:auto">
        <table class="table mb-0">
          <thead><tr><th>Student</th><th>Enrolment</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($enrolled as $s): ?>
            <tr><td><?= e($s['full_name']) ?></td><td><?= e($s['enrollment_no']) ?></td>
              <td class="text-end"><form method="POST" class="d-inline"><input type="hidden" name="do" value="unenrol"><input type="hidden" name="id" value="<?= (int) $s['student_course_id'] ?>"><input type="hidden" name="course_id" value="<?= $courseId ?>">
                <button class="btn btn-outline-danger btn-sm" aria-label="Remove enrolment"><i class="bi bi-x-lg"></i></button></form></td></tr>
          <?php endforeach; ?>
          <?php if (!$enrolled): ?><tr><td colspan="3" class="text-muted">No students enrolled.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php portal_footer();
