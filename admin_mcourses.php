<?php
// Admin: courses with their code and weekly timetable (days, time, room).
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/data.php';
require_role('admin');
require_permission('courses.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');
    $cid = (int) post('course_id');
    if ($do === 'create' || $do === 'update') {
        $name = post('course_name', 150);
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', post('code', 12)));
        $instituteId = (int) post('institute_id');
        $days = array_values(array_intersect(['1', '2', '3', '4', '5', '6', '7'], array_map('strval', (array) ($_POST['days'] ?? []))));
        $start = post('start_time', 5);
        $end = post('end_time', 5);
        $time = '/^([01]\d|2[0-3]):[0-5]\d$/';
        $bad = [];
        if (mb_strlen($name) < 2)                                                       $bad[] = 'Enter a course name.';
        if (!scalar('SELECT 1 FROM institutes WHERE institute_id = ?', [$instituteId])) $bad[] = 'Choose an institute.';
        if (($start !== '' && !preg_match($time, $start)) || ($end !== '' && !preg_match($time, $end))) $bad[] = 'Times must look like 09:30.';
        elseif ($start !== '' && $end !== '' && $end <= $start)                         $bad[] = 'The class must end after it starts.';
        if ($code !== '' && scalar('SELECT 1 FROM courses WHERE code = ? AND course_id <> ?', [$code, $do === 'update' ? $cid : 0])) $bad[] = 'Another course already uses this code.';
        if ($bad) {
            flash(implode(' ', $bad), 'error');
        } else {
            $values = [$name, $code ?: null, $instituteId, post('description', 1000), $days ? implode(',', $days) : null, $start ?: null, $end ?: null, post('room', 30) ?: null];
            if ($do === 'create') {
                q('INSERT INTO courses (course_name, code, institute_id, description, days, start_time, end_time, room) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', $values);
                log_activity('Added course ' . $name);
                flash('Course added. Allocate a faculty member and students next.');
            } else {
                q('UPDATE courses SET course_name = ?, code = ?, institute_id = ?, description = ?, days = ?, start_time = ?, end_time = ?, room = ? WHERE course_id = ?', array_merge($values, [$cid]));
                log_activity('Edited course ' . $name);
                flash('Course updated.');
            }
        }
    } elseif ($do === 'delete') {
        $c = one('SELECT course_name FROM courses WHERE course_id = ?', [$cid]);
        if ($c) {
            // Attached files of this course's submissions are removed from disk first; the rows go with the course.
            foreach (rows('SELECT b.file_path FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id WHERE g.course_id = ? AND b.file_path IS NOT NULL', [$cid]) as $f) {
                delete_attachment($f['file_path']);
            }
            q('DELETE FROM courses WHERE course_id = ?', [$cid]);
            log_activity('Deleted course ' . $c['course_name']);
            flash('Course deleted, with its attendance, assignments and allocations.');
        }
    }
    redirect('admin_mcourses.php');
}

$institutes = rows('SELECT institute_id, name FROM institutes ORDER BY name');
$courses = rows(
    'SELECT c.*, i.name AS institute,
            (SELECT GROUP_CONCAT(f.name SEPARATOR ", ") FROM faculty_courses fc JOIN faculty f ON f.faculty_id = fc.faculty_id WHERE fc.course_id = c.course_id) AS teachers,
            (SELECT COUNT(*) FROM student_courses sc WHERE sc.course_id = c.course_id) AS students,
            (SELECT COUNT(*) FROM assignments g WHERE g.course_id = c.course_id) AS assignments,
            (SELECT ROUND(100 * SUM(a.status <> "Absent") / COUNT(*)) FROM attendance a WHERE a.course_id = c.course_id) AS attendance
     FROM courses c LEFT JOIN institutes i ON i.institute_id = c.institute_id ORDER BY c.course_name');
$dayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

portal_header('Courses', '', count($courses) . ' courses across ' . count($institutes) . ' institutes');
?>
<div class="card" data-table>
  <div class="toolbar">
    <div class="input-icon"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" placeholder="Search course, code or faculty" aria-label="Search courses" data-table-search value="<?= e($_GET['q'] ?? '') ?>"></div>
    <select class="form-select form-select-sm" data-table-filter="1" aria-label="Filter by institute"><option value="">All institutes</option>
      <?php foreach ($institutes as $i): ?><option><?= e($i['name']) ?></option><?php endforeach; ?></select>
    <span class="spacer"></span>
    <button type="button" class="btn btn-primary btn-sm" data-new data-target="#courseModal"><i class="bi bi-plus-lg"></i>Add course</button>
  </div>
  <div class="table-responsive"><table class="table table-stack">
    <thead><tr><th data-sort="text">Course</th><th data-sort="text">Institute</th><th data-sort="text">Timetable</th><th data-sort="text">Faculty</th><th data-sort="num">Students</th><th data-sort="num" style="min-width:140px">Attendance</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
    <tbody>
    <?php foreach ($courses as $c):
        $edit = ['course_id' => (int) $c['course_id'], 'course_name' => $c['course_name'], 'code' => $c['code'], 'institute_id' => (int) $c['institute_id'], 'description' => $c['description'],
                 'days' => $c['days'] ? explode(',', $c['days']) : [], 'start_time' => hm($c['start_time']), 'end_time' => hm($c['end_time']), 'room' => $c['room']]; ?>
      <tr>
        <td data-v="<?= e($c['course_name'] . ' ' . $c['code'] . ' ' . $c['teachers']) ?>" class="full"><span class="cell-main"><?= e($c['course_name']) ?></span><span class="cell-sub"><span class="mono"><?= e($c['code'] ?: 'No code') ?></span> · <?= (int) $c['assignments'] ?> assignments</span></td>
        <td data-v="<?= e($c['institute']) ?>"><?= e($c['institute']) ?></td>
        <td data-v="<?= e($c['days'] . $c['start_time']) ?>"><?= $c['days'] ? e(day_names($c['days'])) . '<span class="cell-sub">' . e(trim(hm($c['start_time']) . ' to ' . hm($c['end_time']), ' to') . ($c['room'] ? ' · ' . $c['room'] : '')) . '</span>' : '<span class="text-3">Not set</span>' ?></td>
        <td data-v="<?= e($c['teachers']) ?>"><?= $c['teachers'] ? e($c['teachers']) : chip('Unassigned', 'warn') ?></td>
        <td data-v="<?= (int) $c['students'] ?>" class="num"><?= (int) $c['students'] ?></td>
        <td data-v="<?= $c['attendance'] ?? -1 ?>"><?= meter($c['attendance'] === null ? null : (int) $c['attendance']) ?></td>
        <td class="actions">
          <button type="button" class="btn btn-ghost btn-sm" data-edit="<?= e(json_encode($edit)) ?>" data-target="#courseModal">Edit</button>
          <a class="btn btn-ghost btn-sm btn-icon" href="admin_allocation.php?course=<?= (int) $c['course_id'] ?>" aria-label="Allocate people to <?= e($c['course_name']) ?>" title="Allocation"><i class="bi bi-diagram-3"></i></a>
          <form method="POST" class="d-inline" data-confirm="Delete <?= e($c['course_name']) ?>? Its attendance, assignments, submissions and allocations are removed. This cannot be undone.">
            <input type="hidden" name="do" value="delete"><input type="hidden" name="course_id" value="<?= (int) $c['course_id'] ?>">
            <button class="btn btn-outline-danger btn-sm btn-icon" aria-label="Delete <?= e($c['course_name']) ?>"><i class="bi bi-trash3"></i></button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$courses) echo empty_row(7, 'bi-book', 'No courses yet', $institutes ? 'Add the first course with the button above.' : 'Add an institute first, then come back to add courses.'); ?>
    </tbody>
  </table></div>
</div>

<div class="modal fade" id="courseModal" tabindex="-1" aria-hidden="true" aria-label="Course form" data-noun="course" data-open-new><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="admin_mcourses.php">
  <div class="modal-header"><h2 class="modal-title">Add course</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
    <input type="hidden" name="do" value="create"><input type="hidden" name="course_id" value="">
    <div class="row g-3 mb-3">
      <div class="col-sm-8"><label class="form-label" for="c_name">Course name</label><input class="form-control" id="c_name" name="course_name" maxlength="150" required></div>
      <div class="col-sm-4"><label class="form-label" for="c_code">Code</label><input class="form-control mono" id="c_code" name="code" maxlength="12" placeholder="WP301"></div>
    </div>
    <div class="mb-3"><label class="form-label" for="c_inst">Institute</label><select class="form-select" id="c_inst" name="institute_id" required><option value="">Choose an institute</option>
      <?php foreach ($institutes as $i): ?><option value="<?= (int) $i['institute_id'] ?>"><?= e($i['name']) ?></option><?php endforeach; ?></select></div>
    <fieldset class="mb-3"><legend class="form-label">Class days</legend>
      <div class="day-picks"><?php foreach ($dayNames as $n => $d): ?><input type="checkbox" class="btn-check" id="d<?= $n ?>" name="days[]" value="<?= $n ?>"><label class="btn btn-ghost btn-sm" for="d<?= $n ?>"><?= $d ?></label><?php endforeach; ?></div></fieldset>
    <div class="row g-3 mb-3">
      <div class="col-4"><label class="form-label" for="c_start">Starts</label><input type="time" class="form-control" id="c_start" name="start_time"></div>
      <div class="col-4"><label class="form-label" for="c_end">Ends</label><input type="time" class="form-control" id="c_end" name="end_time"></div>
      <div class="col-4"><label class="form-label" for="c_room">Room</label><input class="form-control" id="c_room" name="room" maxlength="30"></div>
    </div>
    <div><label class="form-label" for="c_desc">Description</label><textarea class="form-control" id="c_desc" name="description" rows="2" maxlength="1000"></textarea></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" data-save>Add course</button></div>
</form></div></div>
<?php portal_footer(['assets/js/crud.js']);
