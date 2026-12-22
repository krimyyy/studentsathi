<?php
// Student: assignments for enrolled courses, submit answers, see marks and remarks.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('student');
require_permission('assignments.submit');

$me = current_student();
$sid = (int) $me['student_id'];

/** Loads an assignment only if the student is enrolled in its course. */
function my_assignment(int $sid, int $id): array
{
    $a = one('SELECT g.*, c.course_name, b.submission_id, b.answer_text, b.submission_date, b.marks, b.remarks
              FROM assignments g JOIN courses c ON c.course_id = g.course_id
              JOIN student_courses sc ON sc.course_id = g.course_id AND sc.student_id = ?
              LEFT JOIN submissions b ON b.assignment_id = g.assignment_id AND b.student_id = sc.student_id
              WHERE g.assignment_id = ?', [$sid, $id]);
    if (!$a) {
        http_response_code(403);
        exit('This assignment is not part of your courses.');
    }
    return $a;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = my_assignment($sid, (int) post('assignment_id'));
    $answer = post('answer_text', 5000);

    if ($a['marks'] !== null) {
        flash('This assignment has already been graded and cannot be changed.', 'error');
    } elseif ($a['due_date'] < date('Y-m-d')) {
        flash('The due date has passed, so submissions are closed.', 'error');
    } elseif (mb_strlen($answer) < 10) {
        flash('Write your answer (at least 10 characters) before submitting.', 'error');
    } else {
        q('INSERT INTO submissions (assignment_id, student_id, answer_text) VALUES (?, ?, ?)
           ON DUPLICATE KEY UPDATE answer_text = VALUES(answer_text), submission_date = NOW()',
          [(int) $a['assignment_id'], $sid, $answer]);
        log_activity("Submitted \"{$a['title']}\"");
        flash($a['submission_id'] ? 'Your submission was updated.' : 'Assignment submitted.');
    }
    redirect('student_assignments.php?id=' . (int) $a['assignment_id']);
}

function status_badge(array $a): string
{
    if ($a['marks'] !== null)                 return '<span class="badge text-bg-success">Graded</span>';
    if ($a['submission_id'])                  return '<span class="badge text-bg-primary">Submitted</span>';
    if ($a['due_date'] < date('Y-m-d'))       return '<span class="badge text-bg-danger">Missed</span>';
    return '<span class="badge text-bg-warning">Pending</span>';
}

// ---------------------------------------------------------------- one assignment
if (isset($_GET['id'])) {
    $a = my_assignment($sid, (int) $_GET['id']);
    $open = $a['due_date'] >= date('Y-m-d') && $a['marks'] === null;
    portal_header('Assignment', 'bi-journal-text');
    ?>
    <a href="student_assignments.php" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> All assignments</a>
    <div class="card my-3"><div class="card-body">
      <h2 class="h6 fw-bold mb-1"><?= e($a['title']) ?> <?= status_badge($a) ?></h2>
      <div class="small text-muted mb-2"><?= e($a['course_name']) ?> · due <?= nice_date($a['due_date']) ?> · <?= (int) $a['max_marks'] ?> marks</div>
      <p class="small mb-0"><?= nl2br(e($a['description'])) ?></p>
    </div></div>

    <?php if ($a['marks'] !== null): ?>
      <div class="card mb-3"><div class="card-header">Result</div><div class="card-body">
        <div class="stat-value"><?= (int) $a['marks'] ?> <span class="fs-6 text-muted">/ <?= (int) $a['max_marks'] ?></span></div>
        <p class="small mb-0"><?= $a['remarks'] ? 'Remarks: ' . e($a['remarks']) : 'No remarks.' ?></p>
      </div></div>
    <?php endif; ?>

    <div class="card"><div class="card-header"><?= $a['submission_id'] ? 'Your submission' : 'Submit your answer' ?></div><div class="card-body">
      <?php if ($a['submission_id']): ?><p class="small text-muted">Submitted on <?= nice_date($a['submission_date'], 'd M Y, H:i') ?></p><?php endif; ?>
      <?php if ($open): ?>
        <form method="POST" action="student_assignments.php">
          <input type="hidden" name="assignment_id" value="<?= (int) $a['assignment_id'] ?>">
          <label class="form-label small" for="answer_text">Answer</label>
          <textarea class="form-control mb-3" id="answer_text" name="answer_text" rows="8" maxlength="5000" required><?= e($a['answer_text']) ?></textarea>
          <button class="btn btn-primary btn-sm"><?= $a['submission_id'] ? 'Update submission' : 'Submit assignment' ?></button>
          <span class="small text-muted ms-2">You can update your answer until the due date or until it is graded.</span>
        </form>
      <?php elseif ($a['submission_id']): ?>
        <div class="border rounded p-2 small bg-light"><?= nl2br(e($a['answer_text'])) ?></div>
      <?php else: ?>
        <p class="text-muted small mb-0">The due date has passed and nothing was submitted.</p>
      <?php endif; ?>
    </div></div>
    <?php
    portal_footer();
    exit;
}

// ---------------------------------------------------------------- list
$list = rows(
    'SELECT g.assignment_id, g.title, g.due_date, g.max_marks, c.course_name, b.submission_id, b.marks, b.remarks
     FROM assignments g JOIN courses c ON c.course_id = g.course_id
     JOIN student_courses sc ON sc.course_id = g.course_id AND sc.student_id = ?
     LEFT JOIN submissions b ON b.assignment_id = g.assignment_id AND b.student_id = sc.student_id
     ORDER BY g.due_date DESC', [$sid]);

// Marks per course = the student's grade sheet
$grades = rows(
    'SELECT c.course_name, COUNT(*) AS graded, SUM(b.marks) AS got, SUM(g.max_marks) AS outof
     FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id JOIN courses c ON c.course_id = g.course_id
     WHERE b.student_id = ? AND b.marks IS NOT NULL GROUP BY c.course_id, c.course_name ORDER BY c.course_name', [$sid]);

portal_header('Assignments & Grades', 'bi-journal-text');
?>
<div class="row g-3">
  <div class="col-lg-8">
    <div class="card"><div class="card-header">My assignments</div>
      <div class="table-responsive">
        <table class="table mb-0">
          <thead><tr><th>Title</th><th>Course</th><th>Due</th><th>Status</th><th>Marks</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($list as $a): $canSubmit = $a['marks'] === null && $a['due_date'] >= date('Y-m-d'); ?>
            <tr>
              <td class="fw-semibold"><?= e($a['title']) ?></td><td><?= e($a['course_name']) ?></td>
              <td><?= nice_date($a['due_date'], 'd M Y') ?></td><td><?= status_badge($a) ?></td>
              <td><?= $a['marks'] === null ? '–' : (int) $a['marks'] . ' / ' . (int) $a['max_marks'] ?></td>
              <td class="text-end"><a class="btn btn-sm <?= $canSubmit && !$a['submission_id'] ? 'btn-primary' : 'btn-outline-primary' ?>" href="?id=<?= (int) $a['assignment_id'] ?>">
                <?= $canSubmit ? ($a['submission_id'] ? 'Edit' : 'Submit') : 'View' ?></a></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$list): ?><tr><td colspan="6" class="text-muted">No assignments yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card"><div class="card-header">Grade sheet</div>
      <div class="card-body">
        <?php foreach ($grades as $g): $p = pct($g['got'], $g['outof']); ?>
          <div class="mb-3">
            <div class="d-flex justify-content-between small"><span class="fw-semibold"><?= e($g['course_name']) ?></span><span><?= (int) $g['got'] ?> / <?= (int) $g['outof'] ?> (<?= $p ?>%)</span></div>
            <div class="progress" role="progressbar" aria-valuenow="<?= $p ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width:<?= $p ?>%"></div></div>
            <div class="small text-muted"><?= (int) $g['graded'] ?> graded assignments</div>
          </div>
        <?php endforeach; ?>
        <?php if (!$grades): ?><p class="text-muted small mb-0">Marks appear here once your faculty grades your work.</p><?php endif; ?>
      </div>
    </div>
  </div>
</div>
<?php portal_footer();
