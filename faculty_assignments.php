<?php
// Faculty: create assignments for own courses, view submissions and grade them.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('faculty');
require_permission('assignments.manage');

$me = current_faculty();
$fid = (int) $me['faculty_id'];

/** Loads an assignment only if it belongs to one of this faculty member's courses. */
function my_assignment(int $fid, int $id): array
{
    $a = one('SELECT g.*, c.course_name FROM assignments g JOIN courses c ON c.course_id = g.course_id
              JOIN faculty_courses fc ON fc.course_id = g.course_id AND fc.faculty_id = ?
              WHERE g.assignment_id = ?', [$fid, $id]);
    if (!$a) {
        http_response_code(403);
        exit('This assignment does not belong to one of your courses.');
    }
    return $a;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');

    if ($do === 'create') {
        $course = faculty_course($fid, (int) post('course_id'));
        $title = post('title', 255);
        $due = post('due_date');
        $max = (int) post('max_marks');
        if ($title === '' || !strtotime($due) || $due < date('Y-m-d') || $max < 1 || $max > 100) {
            flash('Enter a title, a due date that is today or later, and maximum marks between 1 and 100.', 'error');
        } else {
            q('INSERT INTO assignments (course_id, title, description, due_date, max_marks, created_by) VALUES (?, ?, ?, ?, ?, ?)',
              [(int) $course['course_id'], $title, post('description', 2000), $due, $max, $fid]);
            log_activity("Created assignment \"$title\" for {$course['course_name']}");
            flash('Assignment created.');
        }
        redirect('faculty_assignments.php');
    }

    if ($do === 'delete') {
        $a = my_assignment($fid, (int) post('assignment_id'));
        q('DELETE FROM assignments WHERE assignment_id = ?', [(int) $a['assignment_id']]);
        log_activity("Deleted assignment \"{$a['title']}\"");
        flash('Assignment deleted.');
        redirect('faculty_assignments.php');
    }

    if ($do === 'grade') {
        require_permission('submissions.grade');
        $a = my_assignment($fid, (int) post('assignment_id'));
        $marks = post('marks');
        if (!ctype_digit($marks) || (int) $marks > (int) $a['max_marks']) {
            flash('Marks must be a whole number from 0 to ' . (int) $a['max_marks'] . '.', 'error');
        } else {
            q('UPDATE submissions SET marks = ?, remarks = ?, graded_by = ?, graded_at = NOW()
               WHERE submission_id = ? AND assignment_id = ?',
              [(int) $marks, post('remarks', 500), $fid, (int) post('submission_id'), (int) $a['assignment_id']]);
            log_activity("Graded a submission for \"{$a['title']}\"");
            flash('Marks saved.');
        }
        redirect('faculty_assignments.php?id=' . (int) $a['assignment_id']);
    }
}

// ---------------------------------------------------------------- one assignment: submissions and grading
if (isset($_GET['id'])) {
    $a = my_assignment($fid, (int) $_GET['id']);
    $subs = rows(
        'SELECT s.student_id, s.full_name, s.enrollment_no, b.submission_id, b.answer_text, b.submission_date, b.marks, b.remarks
         FROM student_courses sc JOIN student s ON s.student_id = sc.student_id
         LEFT JOIN submissions b ON b.student_id = s.student_id AND b.assignment_id = ?
         WHERE sc.course_id = ? ORDER BY (b.submission_id IS NULL), s.full_name', [(int) $a['assignment_id'], (int) $a['course_id']]);
    $submitted = count(array_filter(array_column($subs, 'submission_id')));
    $gradedMarks = array_filter(array_column($subs, 'marks'), fn($m) => $m !== null);

    portal_header('Grade submissions', 'bi-journal-text');
    ?>
    <a href="faculty_assignments.php" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> All assignments</a>
    <div class="card my-3"><div class="card-body">
      <h2 class="h6 fw-bold mb-1"><?= e($a['title']) ?></h2>
      <div class="small text-muted mb-2"><?= e($a['course_name']) ?> · due <?= nice_date($a['due_date']) ?> · maximum <?= (int) $a['max_marks'] ?> marks</div>
      <p class="small mb-2"><?= nl2br(e($a['description'])) ?></p>
      <span class="badge text-bg-light border"><?= $submitted ?> of <?= count($subs) ?> submitted</span>
      <span class="badge text-bg-light border"><?= count($gradedMarks) ?> graded</span>
      <?php if ($gradedMarks): ?><span class="badge text-bg-light border">Class average <?= round(array_sum($gradedMarks) / count($gradedMarks), 1) ?> / <?= (int) $a['max_marks'] ?></span><?php endif; ?>
    </div></div>

    <div class="card"><div class="table-responsive">
      <table class="table mb-0">
        <thead><tr><th>Student</th><th>Submitted</th><th>Answer</th><th style="min-width:300px">Marks and remarks</th></tr></thead>
        <tbody>
        <?php foreach ($subs as $s): ?>
          <tr>
            <td><span class="fw-semibold"><?= e($s['full_name']) ?></span><div class="small text-muted"><?= e($s['enrollment_no']) ?></div></td>
            <?php if (!$s['submission_id']): ?>
              <td colspan="3" class="text-muted">Not submitted<?= $a['due_date'] < date('Y-m-d') ? ' <span class="badge text-bg-danger">Missed</span>' : '' ?></td>
            <?php else: ?>
              <td><?= nice_date($s['submission_date'], 'd M, H:i') ?>
                <?= substr($s['submission_date'], 0, 10) > $a['due_date'] ? '<span class="badge text-bg-warning">Late</span>' : '' ?></td>
              <td class="small" style="max-width:320px"><?= nl2br(e($s['answer_text'])) ?></td>
              <td>
                <form method="POST" action="faculty_assignments.php" class="d-flex gap-2 align-items-start">
                  <input type="hidden" name="do" value="grade">
                  <input type="hidden" name="assignment_id" value="<?= (int) $a['assignment_id'] ?>">
                  <input type="hidden" name="submission_id" value="<?= (int) $s['submission_id'] ?>">
                  <input type="number" class="form-control form-control-sm" style="width:72px" name="marks" min="0" max="<?= (int) $a['max_marks'] ?>"
                         value="<?= e($s['marks']) ?>" aria-label="Marks for <?= e($s['full_name']) ?>" required>
                  <input type="text" class="form-control form-control-sm" name="remarks" maxlength="500" value="<?= e($s['remarks']) ?>" placeholder="Remarks" aria-label="Remarks">
                  <button class="btn btn-primary btn-sm"><?= $s['marks'] === null ? 'Save' : 'Update' ?></button>
                </form>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div></div>
    <?php
    portal_footer();
    exit;
}

// ---------------------------------------------------------------- list + create
$myCourses = rows('SELECT c.course_id, c.course_name FROM courses c JOIN faculty_courses fc ON fc.course_id = c.course_id
                   WHERE fc.faculty_id = ? ORDER BY c.course_name', [$fid]);
$list = rows(
    'SELECT g.*, c.course_name,
            (SELECT COUNT(*) FROM student_courses sc WHERE sc.course_id = g.course_id) AS students,
            (SELECT COUNT(*) FROM submissions s WHERE s.assignment_id = g.assignment_id) AS submitted,
            (SELECT COUNT(*) FROM submissions s WHERE s.assignment_id = g.assignment_id AND s.marks IS NOT NULL) AS graded
     FROM assignments g JOIN courses c ON c.course_id = g.course_id
     JOIN faculty_courses fc ON fc.course_id = g.course_id AND fc.faculty_id = ?
     ORDER BY g.due_date DESC', [$fid]);

portal_header('Assignments', 'bi-journal-text');
?>
<div class="row g-3">
  <div class="col-lg-8">
    <div class="card"><div class="card-header">Assignments in my courses</div>
      <div class="table-responsive">
        <table class="table mb-0">
          <thead><tr><th>Title</th><th>Course</th><th>Due</th><th>Submitted</th><th>Graded</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($list as $g): $open = $g['due_date'] >= date('Y-m-d'); ?>
            <tr>
              <td><a class="fw-semibold text-decoration-none" href="?id=<?= (int) $g['assignment_id'] ?>"><?= e($g['title']) ?></a>
                  <div class="small text-muted"><?= (int) $g['max_marks'] ?> marks</div></td>
              <td><?= e($g['course_name']) ?></td>
              <td><?= nice_date($g['due_date'], 'd M Y') ?> <span class="badge <?= $open ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= $open ? 'Open' : 'Closed' ?></span></td>
              <td><?= (int) $g['submitted'] ?> / <?= (int) $g['students'] ?></td>
              <td><?= (int) $g['graded'] ?> / <?= (int) $g['submitted'] ?></td>
              <td class="text-end text-nowrap">
                <a class="btn btn-outline-primary btn-sm" href="?id=<?= (int) $g['assignment_id'] ?>">Grade</a>
                <form method="POST" action="faculty_assignments.php" class="d-inline" onsubmit="return confirm('Delete this assignment and its submissions?')">
                  <input type="hidden" name="do" value="delete"><input type="hidden" name="assignment_id" value="<?= (int) $g['assignment_id'] ?>">
                  <button class="btn btn-outline-danger btn-sm" aria-label="Delete <?= e($g['title']) ?>"><i class="bi bi-trash"></i></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$list): ?><tr><td colspan="6" class="text-muted">No assignments yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card"><div class="card-header">New assignment</div>
      <div class="card-body">
        <form method="POST" action="faculty_assignments.php">
          <input type="hidden" name="do" value="create">
          <div class="mb-2"><label class="form-label small" for="course_id">Course</label>
            <select class="form-select form-select-sm" id="course_id" name="course_id" required>
              <?php foreach ($myCourses as $c): ?><option value="<?= (int) $c['course_id'] ?>"><?= e($c['course_name']) ?></option><?php endforeach; ?>
            </select></div>
          <div class="mb-2"><label class="form-label small" for="title">Title</label>
            <input class="form-control form-control-sm" id="title" name="title" maxlength="255" required></div>
          <div class="mb-2"><label class="form-label small" for="description">Instructions</label>
            <textarea class="form-control form-control-sm" id="description" name="description" rows="3" maxlength="2000"></textarea></div>
          <div class="row g-2 mb-3">
            <div class="col-7"><label class="form-label small" for="due_date">Due date</label>
              <input type="date" class="form-control form-control-sm" id="due_date" name="due_date" min="<?= date('Y-m-d') ?>" required></div>
            <div class="col-5"><label class="form-label small" for="max_marks">Max marks</label>
              <input type="number" class="form-control form-control-sm" id="max_marks" name="max_marks" min="1" max="100" value="10" required></div>
          </div>
          <button class="btn btn-primary btn-sm" <?= $myCourses ? '' : 'disabled' ?>>Create assignment</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php portal_footer();
