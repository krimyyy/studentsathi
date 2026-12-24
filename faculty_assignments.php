<?php
// Faculty: create assignments for own courses, view submissions and grade them.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/data.php';
require_role('faculty');
require_permission('assignments.manage');

$me = current_faculty();
$fid = (int) $me['faculty_id'];

/** Loads an assignment only if it belongs to one of this faculty member's courses. */
function my_assignment(int $fid, int $id): array
{
    $a = faculty_assignment($fid, $id);
    if (!$a) {
        log_activity('Blocked: tried to open assignment #' . $id . ' outside their courses');
        stop_page(403, 'Not your assignment', 'This assignment does not belong to one of your courses.', 'faculty_assignments.php', 'Back to my assignments');
    }
    return $a;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');

    if ($do === 'create' || $do === 'update') {
        $title = post('title', 255);
        $due = post('due_date');
        $max = (int) post('max_marks');
        $existing = $do === 'update' ? my_assignment($fid, (int) post('assignment_id')) : null;
        $course = $existing ? ['course_id' => $existing['course_id'], 'course_name' => $existing['course_name']] : faculty_course($fid, (int) post('course_id'));
        $validDue = DateTime::createFromFormat('Y-m-d', $due);
        if ($title === '' || !$validDue || $validDue->format('Y-m-d') !== $due || (!$existing && $due < date('Y-m-d')) || $max < 1 || $max > 100) {
            flash('Enter a title, a due date that is today or later, and maximum marks between 1 and 100.', 'error');
        } elseif ($existing) {
            $highest = (int) scalar('SELECT MAX(marks) FROM submissions WHERE assignment_id = ?', [(int) $existing['assignment_id']]);
            if ($max < $highest) {
                flash("Maximum marks cannot be lower than marks already given ($highest).", 'error');
            } else {
                q('UPDATE assignments SET title = ?, description = ?, due_date = ?, max_marks = ? WHERE assignment_id = ?',
                  [$title, post('description', 2000), $due, $max, (int) $existing['assignment_id']]);
                log_activity("Edited assignment \"$title\"");
                flash('Assignment updated.');
            }
            redirect('faculty_assignments.php?id=' . (int) $existing['assignment_id']);
        } else {
            q('INSERT INTO assignments (course_id, title, description, due_date, max_marks, created_by) VALUES (?, ?, ?, ?, ?, ?)',
              [(int) $course['course_id'], $title, post('description', 2000), $due, $max, $fid]);
            $aid = $conn->insert_id;
            foreach (rows('SELECT s.user_id FROM student_courses sc JOIN student s ON s.student_id = sc.student_id WHERE sc.course_id = ? AND s.user_id IS NOT NULL', [(int) $course['course_id']]) as $s) {
                notify((int) $s['user_id'], 'assignment', 'New assignment: ' . $title, $course['course_name'] . ', due ' . date('d M', strtotime($due)) . '.', 'student_assignments.php?id=' . $aid);
            }
            log_activity("Created assignment \"$title\" for {$course['course_name']}");
            flash('Assignment created. Enrolled students were notified.');
        }
        redirect('faculty_assignments.php');
    }

    if ($do === 'delete') {
        $a = my_assignment($fid, (int) post('assignment_id'));
        foreach (rows('SELECT file_path FROM submissions WHERE assignment_id = ? AND file_path IS NOT NULL', [(int) $a['assignment_id']]) as $f) {
            delete_attachment($f['file_path']);
        }
        q('DELETE FROM assignments WHERE assignment_id = ?', [(int) $a['assignment_id']]);
        log_activity("Deleted assignment \"{$a['title']}\"");
        flash('Assignment deleted.');
        redirect('faculty_assignments.php');
    }

    if ($do === 'grade') {                 // used when JavaScript is off; the page normally posts to api/grade.php
        require_permission('submissions.grade');
        $a = my_assignment($fid, (int) post('assignment_id'));
        $result = grade_submission($fid, $a, (int) post('submission_id'), post('marks'), post('remarks', 500));
        is_string($result) ? flash($result, 'error') : flash('Marks saved.');
        redirect('faculty_assignments.php?id=' . (int) $a['assignment_id']);
    }
}

// ---------------------------------------------------------------- one assignment: submissions and grading
if (isset($_GET['id'])) {
    $a = my_assignment($fid, (int) $_GET['id']);
    $subs = rows(
        'SELECT s.student_id, s.full_name, s.enrollment_no, b.submission_id, b.answer_text, b.submission_date, b.marks, b.remarks, b.file_path, b.file_name
         FROM student_courses sc JOIN student s ON s.student_id = sc.student_id
         LEFT JOIN submissions b ON b.student_id = s.student_id AND b.assignment_id = ?
         WHERE sc.course_id = ? ORDER BY (b.submission_id IS NULL), (b.marks IS NOT NULL), s.full_name', [(int) $a['assignment_id'], (int) $a['course_id']]);
    $submitted = count(array_filter(array_column($subs, 'submission_id')));
    $gradedMarks = array_filter(array_column($subs, 'marks'), fn($m) => $m !== null);
    $closed = $a['due_date'] < date('Y-m-d');

    // Grade distribution for the small chart.
    $bands = ['A+' => 0, 'A' => 0, 'B' => 0, 'C' => 0, 'D' => 0];
    foreach ($gradedMarks as $m) { $bands[grade_letter(pct($m, $a['max_marks']))]++; }

    portal_header('Grade submissions', '', $a['course_name']);
    ?>
    <a href="faculty_assignments.php" class="back-link"><i class="bi bi-arrow-left"></i> All assignments</a>
    <div class="row g-3 mb-3">
      <div class="col-lg-8">
        <div class="card h-100"><div class="card-body">
          <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
            <div class="min-w-0">
              <div class="d-flex gap-2 mb-2 flex-wrap"><?= $closed ? chip('Closed') : chip('Open', 'ok') ?><span class="tag"><?= e($a['code']) ?></span></div>
              <h2 class="h4 mb-1"><?= e($a['title']) ?></h2>
              <div class="text-2 small"><?= e($a['course_name']) ?> · due <?= nice_date($a['due_date'], 'l, d M Y') ?> · maximum <?= (int) $a['max_marks'] ?> marks</div>
            </div>
            <div class="d-flex gap-2">
              <?php if (!$closed): ?><span class="countdown align-self-center" data-countdown="<?= e($a['due_date']) ?>T23:59:59"></span><?php endif; ?>
              <button type="button" class="btn btn-ghost btn-sm" data-bs-toggle="modal" data-bs-target="#editModal"><i class="bi bi-pencil"></i>Edit</button>
            </div>
          </div>
          <p class="mt-3 mb-0 text-2"><?= nl2br(e($a['description'])) ?></p>
        </div></div>
      </div>
      <div class="col-lg-4">
        <div class="card h-100"><div class="card-body">
          <div class="d-flex justify-content-between mb-2"><span class="text-2">Submitted</span><b class="num"><?= $submitted ?> of <?= count($subs) ?></b></div>
          <?= meter(pct($submitted, count($subs)), 50) ?>
          <div class="d-flex justify-content-between mt-3 mb-2"><span class="text-2">Graded</span><b class="num"><span id="gradedCount"><?= count($gradedMarks) ?></span> of <?= $submitted ?></b></div>
          <div class="d-flex justify-content-between"><span class="text-2">Class average</span><b class="num"><span id="classAvg"><?= $gradedMarks ? round(array_sum($gradedMarks) / count($gradedMarks), 1) : '–' ?></span> / <?= (int) $a['max_marks'] ?></b></div>
          <?php if ($gradedMarks): ?><div class="d-flex gap-1 mt-3 flex-wrap"><?php foreach ($bands as $letter => $n) echo '<span class="tag">' . $letter . ' · ' . $n . '</span>'; ?></div><?php endif; ?>
        </div></div>
      </div>
    </div>

    <div class="card" data-table data-page-size="50">
      <div class="toolbar">
        <div class="input-icon"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" placeholder="Find a student" aria-label="Find a student" data-table-search></div>
        <select class="form-select form-select-sm" data-table-filter="1" aria-label="Filter by state"><option value="">Everyone</option><option>To grade</option><option>Graded</option><option>Not submitted</option></select>
        <span class="spacer"></span><span class="small text-3 d-none d-lg-inline"><kbd>Enter</kbd> saves the row and moves to the next one</span>
      </div>
      <div class="table-responsive">
        <table class="table table-stack">
          <thead><tr><th data-sort="text">Student</th><th data-sort="text">State</th><th>Answer</th><th style="min-width:330px">Marks and remarks</th></tr></thead>
          <tbody>
          <?php foreach ($subs as $s): $state = !$s['submission_id'] ? 'Not submitted' : ($s['marks'] === null ? 'To grade' : 'Graded'); ?>
            <tr>
              <td data-v="<?= e($s['full_name']) ?>"><?= person($s['full_name'], $s['enrollment_no']) ?></td>
              <td data-v="<?= $state ?>">
                <span data-state><?= chip($state, $state === 'Graded' ? 'ok' : ($state === 'To grade' ? 'warn' : ($closed ? 'bad' : ''))) ?></span>
                <?php if ($s['submission_id']): ?><span class="cell-sub mt-1"><?= nice_date($s['submission_date'], 'd M, H:i') ?><?= substr($s['submission_date'], 0, 10) > $a['due_date'] ? ' · late' : '' ?></span><?php endif; ?>
              </td>
              <?php if (!$s['submission_id']): ?>
                <td colspan="2" class="text-3"><?= $closed ? 'Missed the deadline.' : 'Has not submitted yet.' ?></td>
              <?php else: ?>
                <td class="small text-2" style="max-width:340px;white-space:pre-wrap;overflow-wrap:anywhere"><?= e(mb_strimwidth($s['answer_text'], 0, 400, '…')) ?><?php if ($s['file_path']): ?>
<a class="btn btn-ghost btn-sm mt-2" href="download.php?s=<?= (int) $s['submission_id'] ?>"><i class="bi bi-paperclip"></i><?= e($s['file_name']) ?></a><?php endif; ?></td>
                <td class="full">
                  <form method="POST" action="faculty_assignments.php" class="d-flex gap-2 align-items-start" data-grade>
                    <input type="hidden" name="do" value="grade">
                    <input type="hidden" name="assignment_id" value="<?= (int) $a['assignment_id'] ?>">
                    <input type="hidden" name="submission_id" value="<?= (int) $s['submission_id'] ?>">
                    <input type="number" class="form-control form-control-sm" style="width:74px" name="marks" min="0" max="<?= (int) $a['max_marks'] ?>" inputmode="numeric"
                           value="<?= e($s['marks']) ?>" aria-label="Marks for <?= e($s['full_name']) ?> out of <?= (int) $a['max_marks'] ?>" required>
                    <input type="text" class="form-control form-control-sm" name="remarks" maxlength="500" value="<?= e($s['remarks']) ?>" placeholder="Remarks" aria-label="Remarks for <?= e($s['full_name']) ?>">
                    <button class="btn btn-primary btn-sm"><?= $s['marks'] === null ? 'Save' : 'Update' ?></button>
                  </form>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
          <?php if (!$subs) echo empty_row(4, 'bi-people', 'No students enrolled', 'Nobody is enrolled in this course yet.'); ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="faculty_assignments.php">
      <div class="modal-header"><h2 class="modal-title" id="editTitle">Edit assignment</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        <input type="hidden" name="do" value="update"><input type="hidden" name="assignment_id" value="<?= (int) $a['assignment_id'] ?>">
        <div class="mb-3"><label class="form-label" for="e_title">Title</label><input class="form-control" id="e_title" name="title" maxlength="255" value="<?= e($a['title']) ?>" required></div>
        <div class="mb-3"><label class="form-label" for="e_desc">Instructions</label><textarea class="form-control" id="e_desc" name="description" rows="4" maxlength="2000"><?= e($a['description']) ?></textarea></div>
        <div class="row g-3"><div class="col-7"><label class="form-label" for="e_due">Due date</label><input type="date" class="form-control" id="e_due" name="due_date" value="<?= e($a['due_date']) ?>" required></div>
          <div class="col-5"><label class="form-label" for="e_max">Max marks</label><input type="number" class="form-control" id="e_max" name="max_marks" min="1" max="100" value="<?= (int) $a['max_marks'] ?>" required></div></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save changes</button></div>
    </form></div></div>

    <script>
    // Marks are saved in the background, so grading a class does not reload the page after every student.
    document.addEventListener('submit', function (ev) {
      var form = ev.target;
      if (!form.matches('[data-grade]')) { return; }
      ev.preventDefault();
      var button = form.querySelector('button'), row = form.closest('tr');
      button.disabled = true;
      SS.post('api/grade.php', new FormData(form)).then(function (d) {
        button.textContent = 'Update';
        row.querySelector('[data-state]').innerHTML = '<span class="chip ok">Graded</span>';
        row.cells[1].dataset.v = 'Graded';
        document.getElementById('gradedCount').textContent = d.graded;
        document.getElementById('classAvg').textContent = d.average;
        SS.toast('Marks saved: ' + d.marks + ' / ' + d.max + ' (' + d.percent + '%). The student was notified.');
        var next = row.nextElementSibling;
        while (next && !next.querySelector('input[name=marks]')) { next = next.nextElementSibling; }
        if (next) { next.querySelector('input[name=marks]').focus(); }
      }).catch(function (e) { SS.toast(SS.esc(e.message), 'error'); })
        .then(function () { button.disabled = false; });
    });
    </script>
    <?php
    portal_footer();
    exit;
}

// ---------------------------------------------------------------- list + create
$myCourses = rows('SELECT c.course_id, c.course_name FROM courses c JOIN faculty_courses fc ON fc.course_id = c.course_id
                   WHERE fc.faculty_id = ? ORDER BY c.course_name', [$fid]);
$list = rows(
    'SELECT g.*, c.course_name, c.code,
            (SELECT COUNT(*) FROM student_courses sc WHERE sc.course_id = g.course_id) AS students,
            (SELECT COUNT(*) FROM submissions s WHERE s.assignment_id = g.assignment_id) AS submitted,
            (SELECT COUNT(*) FROM submissions s WHERE s.assignment_id = g.assignment_id AND s.marks IS NOT NULL) AS graded
     FROM assignments g JOIN courses c ON c.course_id = g.course_id
     JOIN faculty_courses fc ON fc.course_id = g.course_id AND fc.faculty_id = ?
     ORDER BY g.due_date DESC', [$fid]);
$waiting = array_sum(array_map(fn($g) => $g['submitted'] - $g['graded'], $list));

portal_header('Assignments', '', count($list) . ' in my courses, ' . $waiting . ' submissions waiting for marks');
?>
<div class="card" data-table>
  <div class="toolbar">
    <div class="input-icon"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" placeholder="Search assignments" aria-label="Search assignments" data-table-search></div>
    <select class="form-select form-select-sm" data-table-filter="1" aria-label="Filter by course"><option value="">All courses</option>
      <?php foreach ($myCourses as $c): ?><option><?= e($c['course_name']) ?></option><?php endforeach; ?></select>
    <select class="form-select form-select-sm" data-table-filter="2" aria-label="Filter by state"><option value="">Open and closed</option><option>Open</option><option>Closed</option></select>
    <span class="spacer"></span>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newModal" <?= $myCourses ? '' : 'disabled' ?>><i class="bi bi-plus-lg"></i>New assignment</button>
  </div>
  <div class="table-responsive">
    <table class="table table-stack">
      <thead><tr><th data-sort="text">Assignment</th><th data-sort="text">Course</th><th data-sort="text">Due</th><th data-sort="num" style="min-width:150px">Submitted</th><th data-sort="num">To grade</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
      <tbody>
      <?php foreach ($list as $g): $open = $g['due_date'] >= date('Y-m-d'); $todo = $g['submitted'] - $g['graded']; ?>
        <tr>
          <td data-v="<?= e($g['title']) ?>"><a class="cell-main" href="?id=<?= (int) $g['assignment_id'] ?>"><?= e($g['title']) ?></a><span class="cell-sub"><?= (int) $g['max_marks'] ?> marks</span></td>
          <td data-v="<?= e($g['course_name']) ?>"><?= e($g['course_name']) ?></td>
          <td data-v="<?= $open ? 'Open' : 'Closed' ?>" class="text-nowrap"><?= nice_date($g['due_date']) ?><br><?= $open ? '<span class="countdown mt-1 d-inline-block" data-countdown="' . e($g['due_date']) . 'T23:59:59"></span>' : '<span class="cell-sub">Closed</span>' ?></td>
          <td data-v="<?= (int) $g['submitted'] ?>"><?= meter(pct($g['submitted'], $g['students']), 50) ?><span class="cell-sub"><?= (int) $g['submitted'] ?> of <?= (int) $g['students'] ?></span></td>
          <td data-v="<?= $todo ?>"><?= $todo ? '<span class="chip warn plain">' . $todo . ' to grade</span>' : ($g['submitted'] ? chip('Done', 'ok') : '<span class="text-3">–</span>') ?></td>
          <td class="actions">
            <a class="btn btn-ghost btn-sm" href="?id=<?= (int) $g['assignment_id'] ?>">Open</a>
            <form method="POST" action="faculty_assignments.php" class="d-inline" data-confirm="Delete “<?= e($g['title']) ?>” and its <?= (int) $g['submitted'] ?> submissions? This cannot be undone.">
              <input type="hidden" name="do" value="delete"><input type="hidden" name="assignment_id" value="<?= (int) $g['assignment_id'] ?>">
              <button class="btn btn-outline-danger btn-sm btn-icon" aria-label="Delete <?= e($g['title']) ?>"><i class="bi bi-trash3"></i></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$list) echo empty_row(6, 'bi-journal-plus', 'No assignments yet', 'Create the first one with the New assignment button.'); ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="newModal" tabindex="-1" aria-labelledby="newTitle" aria-hidden="true" data-auto-open><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="faculty_assignments.php">
  <div class="modal-header"><h2 class="modal-title" id="newTitle">New assignment</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
    <input type="hidden" name="do" value="create">
    <div class="mb-3"><label class="form-label" for="course_id">Course</label>
      <select class="form-select" id="course_id" name="course_id" required>
        <?php foreach ($myCourses as $c): ?><option value="<?= (int) $c['course_id'] ?>"><?= e($c['course_name']) ?></option><?php endforeach; ?>
      </select></div>
    <div class="mb-3"><label class="form-label" for="title">Title</label><input class="form-control" id="title" name="title" maxlength="255" required></div>
    <div class="mb-3"><label class="form-label" for="description">Instructions</label><textarea class="form-control" id="description" name="description" rows="4" maxlength="2000"></textarea></div>
    <div class="row g-3">
      <div class="col-7"><label class="form-label" for="due_date">Due date</label><input type="date" class="form-control" id="due_date" name="due_date" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required></div>
      <div class="col-5"><label class="form-label" for="max_marks">Max marks</label><input type="number" class="form-control" id="max_marks" name="max_marks" min="1" max="100" value="10" required></div>
    </div>
    <p class="form-text mb-0 mt-3">Students enrolled in the course get a notification as soon as you create it.</p>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-ghost" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Create assignment</button></div>
</form></div></div>
<?php portal_footer();
