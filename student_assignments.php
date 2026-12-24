<?php
// Student: assignments for enrolled courses as a list or a deadline calendar, submit answers with an optional file, see marks.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/data.php';
require_role('student');
require_permission('assignments.submit');

$me = current_student();
$sid = (int) $me['student_id'];

/** Loads an assignment only if the student is enrolled in its course. */
function my_assignment(int $sid, int $id): array
{
    $a = one('SELECT g.*, c.course_name, c.code, b.submission_id, b.answer_text, b.submission_date, b.marks, b.remarks, b.file_path, b.file_name, b.graded_at
              FROM assignments g JOIN courses c ON c.course_id = g.course_id
              JOIN student_courses sc ON sc.course_id = g.course_id AND sc.student_id = ?
              LEFT JOIN submissions b ON b.assignment_id = g.assignment_id AND b.student_id = sc.student_id
              WHERE g.assignment_id = ?', [$sid, $id]);
    if (!$a) {
        log_activity('Blocked: tried to open assignment #' . $id . ' outside their courses');
        stop_page(403, 'Not your assignment', 'This assignment is not part of your courses.', 'student_assignments.php', 'Back to my assignments');
    }
    return $a;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = my_assignment($sid, (int) post('assignment_id'));
    $answer = post('answer_text', 5000);
    $hasFile = isset($_FILES['attachment']) && $_FILES['attachment']['error'] !== UPLOAD_ERR_NO_FILE;

    if ($a['marks'] !== null) {
        flash('This assignment has already been graded and cannot be changed.', 'error');
    } elseif ($a['due_date'] < date('Y-m-d')) {
        flash('The due date has passed, so submissions are closed.', 'error');
    } elseif (mb_strlen($answer) < 10) {
        flash('Write your answer (at least 10 characters) before submitting.', 'error');
    } else {
        $stored = $hasFile ? store_attachment($_FILES['attachment'], 's' . $sid . 'a' . (int) $a['assignment_id']) : null;
        if (is_string($stored)) {
            flash($stored, 'error');
        } else {
            $path = $stored[0] ?? $a['file_path'];
            $name = $stored[1] ?? $a['file_name'];
            if (post('remove_file') === '1' && !$stored) {
                $path = $name = null;
            }
            if ($a['file_path'] && $path !== $a['file_path']) {
                delete_attachment($a['file_path']);          // replaced or removed
            }
            q('INSERT INTO submissions (assignment_id, student_id, answer_text, file_path, file_name) VALUES (?, ?, ?, ?, ?)
               ON DUPLICATE KEY UPDATE answer_text = VALUES(answer_text), file_path = VALUES(file_path), file_name = VALUES(file_name), submission_date = NOW()',
              [(int) $a['assignment_id'], $sid, $answer, $path, $name]);
            log_activity("Submitted \"{$a['title']}\"");
            if (!$a['submission_id']) {
                foreach (rows('SELECT f.user_id FROM faculty_courses fc JOIN faculty f ON f.faculty_id = fc.faculty_id WHERE fc.course_id = ?', [(int) $a['course_id']]) as $f) {
                    notify((int) $f['user_id'], 'submission', 'New submission: ' . $a['title'], $me['full_name'] . ' submitted their work for ' . $a['course_name'] . '.',
                        'faculty_assignments.php?id=' . (int) $a['assignment_id']);
                }
            }
            flash($a['submission_id'] ? 'Your submission was updated.' : 'Assignment submitted.');
        }
    }
    redirect('student_assignments.php?id=' . (int) $a['assignment_id']);
}

function status_of(array $a): array
{
    if ($a['marks'] !== null)                 return ['Graded', 'ok', 'done'];
    if ($a['submission_id'])                  return ['Submitted', 'info', 'wait'];
    if ($a['due_date'] < date('Y-m-d'))       return ['Missed', 'bad', 'late'];
    return ['To do', 'warn', ''];
}

// ---------------------------------------------------------------- one assignment
if (isset($_GET['id'])) {
    $a = my_assignment($sid, (int) $_GET['id']);
    $open = $a['due_date'] >= date('Y-m-d') && $a['marks'] === null;
    [$label, $kind] = status_of($a);
    $class = one('SELECT ROUND(AVG(marks), 1) AS avg_marks, MAX(marks) AS top, COUNT(*) AS n FROM submissions WHERE assignment_id = ? AND marks IS NOT NULL', [(int) $a['assignment_id']]);
    portal_header('Assignment', '', $a['course_name']);
    ?>
    <a href="student_assignments.php" class="back-link"><i class="bi bi-arrow-left"></i> All assignments</a>
    <div class="row g-3">
      <div class="col-lg-8">
        <div class="card mb-3"><div class="card-body">
          <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
            <div class="min-w-0">
              <div class="d-flex gap-2 align-items-center mb-2 flex-wrap"><?= chip($label, $kind) ?><span class="tag"><?= e($a['code']) ?></span></div>
              <h2 class="h4 mb-1"><?= e($a['title']) ?></h2>
              <div class="text-2 small"><?= e($a['course_name']) ?> · due <?= nice_date($a['due_date'], 'l, d M Y') ?> · <?= (int) $a['max_marks'] ?> marks</div>
            </div>
            <?php if ($open): ?><span class="countdown" data-countdown="<?= e($a['due_date']) ?>T23:59:59">due <?= nice_date($a['due_date'], 'd M') ?></span><?php endif; ?>
          </div>
          <p class="mt-3 mb-0 text-2"><?= nl2br(e($a['description'])) ?></p>
        </div></div>

        <div class="card"><div class="card-header"><span><?= $a['submission_id'] ? 'Your submission' : 'Submit your answer' ?></span>
            <?php if ($a['submission_id']): ?><span class="sub">Submitted <?= nice_date($a['submission_date'], 'd M Y, H:i') ?></span><?php endif; ?></div>
          <div class="card-body">
          <?php if ($open): ?>
            <form method="POST" action="student_assignments.php" enctype="multipart/form-data">
              <input type="hidden" name="assignment_id" value="<?= (int) $a['assignment_id'] ?>">
              <label class="form-label" for="answer_text">Answer</label>
              <textarea class="form-control mb-3" id="answer_text" name="answer_text" rows="8" maxlength="5000" minlength="10" required><?= e($a['answer_text']) ?></textarea>

              <label class="form-label" for="attachment">Attachment (optional)</label>
              <?php if ($a['file_path']): ?>
                <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                  <a class="btn btn-ghost btn-sm" href="download.php?s=<?= (int) $a['submission_id'] ?>"><i class="bi bi-paperclip"></i><?= e($a['file_name']) ?></a>
                  <div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="remove_file" value="1" id="remove_file"><label class="form-check-label small text-2" for="remove_file">Remove this file</label></div>
                </div>
              <?php endif; ?>
              <label class="dropzone mb-3" id="drop">
                <input type="file" id="attachment" name="attachment" accept=".<?= implode(',.', array_keys(ATTACHMENT_TYPES)) ?>">
                <i class="bi bi-cloud-arrow-up"></i>
                <span id="dropText">Choose a file or drop it here</span>
                <div class="small text-3"><?= strtoupper(implode(', ', array_keys(ATTACHMENT_TYPES))) ?> up to <?= MAX_UPLOAD_BYTES / 1048576 ?> MB</div>
              </label>
              <div class="d-flex align-items-center gap-3 flex-wrap">
                <button class="btn btn-primary"><i class="bi bi-send"></i><?= $a['submission_id'] ? 'Update submission' : 'Submit assignment' ?></button>
                <span class="small text-3">You can update your answer until the due date or until it is graded.</span>
              </div>
            </form>
          <?php elseif ($a['submission_id']): ?>
            <div class="p-3 rounded-3 text-2" style="background:var(--surface-3);border:1px solid var(--line);white-space:pre-wrap"><?= e($a['answer_text']) ?></div>
            <?php if ($a['file_path']): ?><a class="btn btn-ghost btn-sm mt-3" href="download.php?s=<?= (int) $a['submission_id'] ?>"><i class="bi bi-paperclip"></i><?= e($a['file_name']) ?></a><?php endif; ?>
          <?php else: echo empty_state('bi-calendar-x', 'Nothing was submitted', 'The due date has passed, so this assignment is closed.'); endif; ?>
          </div>
        </div>
      </div>

      <div class="col-lg-4">
        <div class="card mb-3"><div class="card-header"><span>Result</span></div><div class="card-body">
          <?php if ($a['marks'] !== null): $p = pct($a['marks'], $a['max_marks']); ?>
            <div class="d-flex align-items-center gap-3">
              <div class="ring" style="--p:<?= $p ?>;--c:var(--<?= level($p, 50) ?: 'accent' ?>)" role="img" aria-label="Score <?= $p ?> percent"><div><b><?= $p ?>%</b><span>grade <?= grade_letter($p) ?></span></div></div>
              <div><div class="kpi-value mt-0"><?= (int) $a['marks'] ?> <small>/ <?= (int) $a['max_marks'] ?></small></div>
                <div class="small text-3">Graded <?= nice_date($a['graded_at']) ?></div></div>
            </div>
            <p class="mt-3 mb-0 text-2"><span class="text-3 small d-block">Remarks</span><?= e($a['remarks'] ?: 'No remarks.') ?></p>
          <?php else: echo empty_state('bi-award', 'Not graded yet', $a['submission_id'] ? 'Your faculty has not marked this submission yet.' : 'Marks appear here after you submit and your faculty grades it.'); endif; ?>
        </div></div>
        <?php if ($class['n']): ?>
        <div class="card"><div class="card-header"><span>Class result</span><span class="sub"><?= (int) $class['n'] ?> graded</span></div><div class="card-body">
          <div class="d-flex justify-content-between mb-2"><span class="text-2">Class average</span><b class="num"><?= e($class['avg_marks']) ?> / <?= (int) $a['max_marks'] ?></b></div>
          <div class="d-flex justify-content-between"><span class="text-2">Highest</span><b class="num"><?= (int) $class['top'] ?> / <?= (int) $a['max_marks'] ?></b></div>
        </div></div>
        <?php endif; ?>
      </div>
    </div>
    <script>
    (function () {
      var drop = document.getElementById('drop');
      if (!drop) { return; }
      var input = drop.querySelector('input'), text = document.getElementById('dropText');
      input.addEventListener('change', function () { text.textContent = input.files[0] ? input.files[0].name : 'Choose a file or drop it here'; });
      ['dragover', 'dragenter'].forEach(function (n) { drop.addEventListener(n, function (ev) { ev.preventDefault(); drop.classList.add('drag'); }); });
      ['dragleave', 'drop'].forEach(function (n) { drop.addEventListener(n, function (ev) { ev.preventDefault(); drop.classList.remove('drag'); }); });
      drop.addEventListener('drop', function (ev) { if (ev.dataTransfer.files.length) { input.files = ev.dataTransfer.files; input.dispatchEvent(new Event('change')); } });
    })();
    </script>
    <?php
    portal_footer();
    exit;
}

// ---------------------------------------------------------------- list and calendar
$list = rows(
    'SELECT g.assignment_id, g.title, g.due_date, g.max_marks, c.course_name, c.code, b.submission_id, b.marks, b.remarks, b.file_path
     FROM assignments g JOIN courses c ON c.course_id = g.course_id
     JOIN student_courses sc ON sc.course_id = g.course_id AND sc.student_id = ?
     LEFT JOIN submissions b ON b.assignment_id = g.assignment_id AND b.student_id = sc.student_id
     ORDER BY g.due_date DESC', [$sid]);

// Marks per course = the student's grade sheet
$grades = rows(
    'SELECT c.course_name, COUNT(*) AS graded, SUM(b.marks) AS got, SUM(g.max_marks) AS outof
     FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id JOIN courses c ON c.course_id = g.course_id
     WHERE b.student_id = ? AND b.marks IS NOT NULL GROUP BY c.course_id, c.course_name ORDER BY c.course_name', [$sid]);

$view = ($_GET['view'] ?? '') === 'calendar' ? 'calendar' : 'list';
$counts = ['To do' => 0, 'Submitted' => 0, 'Graded' => 0, 'Missed' => 0];
foreach ($list as $a) { $counts[status_of($a)[0]]++; }

portal_header('Assignments & Grades', '', count($list) . ' assignments in your courses');
?>
<div class="page-head">
  <div class="d-flex gap-2 flex-wrap">
    <?= chip($counts['To do'] . ' to do', 'warn') ?><?= chip($counts['Submitted'] . ' waiting for marks', 'info') ?><?= chip($counts['Graded'] . ' graded', 'ok') ?><?= $counts['Missed'] ? chip($counts['Missed'] . ' missed', 'bad') : '' ?>
  </div>
  <div class="seg" role="group" aria-label="Choose a view">
    <a href="student_assignments.php" class="<?= $view === 'list' ? 'active' : '' ?>"><i class="bi bi-list-ul me-1"></i>List</a>
    <a href="?view=calendar" class="<?= $view === 'calendar' ? 'active' : '' ?>"><i class="bi bi-calendar3 me-1"></i>Calendar</a>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-8">
  <?php if ($view === 'list'): ?>
    <div class="card" data-table>
      <div class="toolbar">
        <div class="input-icon"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" placeholder="Search assignments" aria-label="Search assignments" data-table-search></div>
        <select class="form-select form-select-sm" data-table-filter="3" aria-label="Filter by status"><option value="">Any status</option><option>To do</option><option>Submitted</option><option>Graded</option><option>Missed</option></select>
      </div>
      <div class="table-responsive">
        <table class="table table-stack">
          <thead><tr><th data-sort="text">Assignment</th><th data-sort="text">Due</th><th data-sort="num">Marks</th><th data-sort="text">Status</th><th><span class="visually-hidden">Open</span></th></tr></thead>
          <tbody>
          <?php foreach ($list as $a): [$label, $kind] = status_of($a); $canSubmit = $a['marks'] === null && $a['due_date'] >= date('Y-m-d'); ?>
            <tr>
              <td data-v="<?= e($a['title']) ?>"><a class="cell-main" href="?id=<?= (int) $a['assignment_id'] ?>"><?= e($a['title']) ?><?= $a['file_path'] ? ' <i class="bi bi-paperclip text-3" title="Has an attachment"></i>' : '' ?></a><span class="cell-sub"><?= e($a['course_name']) ?></span></td>
              <td data-v="<?= e($a['due_date']) ?>" class="text-nowrap"><?= nice_date($a['due_date']) ?><?php if ($canSubmit && !$a['submission_id']): ?><br><span class="countdown mt-1 d-inline-block" data-countdown="<?= e($a['due_date']) ?>T23:59:59"></span><?php endif; ?></td>
              <td data-v="<?= $a['marks'] === null ? -1 : pct($a['marks'], $a['max_marks']) ?>" class="num"><?= $a['marks'] === null ? '<span class="text-3">– / ' . (int) $a['max_marks'] . '</span>' : '<b>' . (int) $a['marks'] . '</b> / ' . (int) $a['max_marks'] ?></td>
              <td data-v="<?= $label ?>"><?= chip($label, $kind) ?></td>
              <td class="actions"><a class="btn btn-sm <?= $canSubmit && !$a['submission_id'] ? 'btn-primary' : 'btn-ghost' ?>" href="?id=<?= (int) $a['assignment_id'] ?>"><?= $canSubmit ? ($a['submission_id'] ? 'Edit' : 'Submit') : 'View' ?></a></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$list) echo empty_row(5, 'bi-journal-text', 'No assignments yet', 'Assignments from your faculty will show here.'); ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php else:
      // Month calendar with every deadline, plus a timeline of what is coming up.
      $month = preg_match('/^\d{4}-\d{2}$/', $_GET['m'] ?? '') ? $_GET['m'] : date('Y-m');
      $first = strtotime($month . '-01');
      $gridStart = strtotime('monday this week', $first);
      $byDate = [];
      foreach ($list as $a) { $byDate[$a['due_date']][] = $a; }
  ?>
    <div class="card mb-3">
      <div class="card-header">
        <span><?= date('F Y', $first) ?></span>
        <div class="d-flex gap-1">
          <a class="btn btn-ghost btn-sm btn-icon" href="?view=calendar&m=<?= date('Y-m', strtotime('-1 month', $first)) ?>" aria-label="Previous month"><i class="bi bi-chevron-left"></i></a>
          <a class="btn btn-ghost btn-sm" href="?view=calendar">Today</a>
          <a class="btn btn-ghost btn-sm btn-icon" href="?view=calendar&m=<?= date('Y-m', strtotime('+1 month', $first)) ?>" aria-label="Next month"><i class="bi bi-chevron-right"></i></a>
        </div>
      </div>
      <div class="card-body">
        <div class="cal">
          <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d) echo '<div class="dow">' . $d . '</div>'; ?>
          <?php for ($i = 0; $i < 42; $i++):
              $ts = strtotime("+$i days", $gridStart); $date = date('Y-m-d', $ts);
              if ($i % 7 === 0 && $i >= 28 && date('Y-m', $ts) !== $month) { break; } ?>
            <div class="day<?= date('Y-m', $ts) !== $month ? ' out' : '' ?><?= $date === date('Y-m-d') ? ' today' : '' ?>">
              <b><?= date('j', $ts) ?></b>
              <?php foreach ($byDate[$date] ?? [] as $a): [$label, , $cls] = status_of($a); ?>
                <a class="ev <?= $cls ?>" href="?id=<?= (int) $a['assignment_id'] ?>" title="<?= e($a['title'] . ' (' . $label . ')') ?>"><?= e($a['title']) ?></a>
              <?php endforeach; ?>
            </div>
          <?php endfor; ?>
        </div>
        <div class="legend mt-3"><span><i style="background:var(--accent)"></i>To do</span><span><i style="background:var(--info)"></i>Submitted</span><span><i style="background:var(--ok)"></i>Graded</span><span><i style="background:var(--bad)"></i>Missed</span></div>
      </div>
    </div>
    <div class="card"><div class="card-header"><span>Coming up</span></div><div class="card-body">
      <?php $upcoming = array_reverse(array_filter($list, fn($a) => $a['due_date'] >= date('Y-m-d'))); ?>
      <?php if ($upcoming): ?><div class="timeline">
        <?php foreach ($upcoming as $a): [$label, $kind] = status_of($a); ?>
          <div class="tl-item k-change"><span class="when"><?= date('d M', strtotime($a['due_date'])) ?></span>
            <span class="what"><a class="fw-500" style="color:var(--text)" href="?id=<?= (int) $a['assignment_id'] ?>"><?= e($a['title']) ?></a> <span class="who d-block"><?= e($a['course_name']) ?> · <?= (int) $a['max_marks'] ?> marks</span></span>
            <?= chip($label, $kind) ?> <span class="countdown" data-countdown="<?= e($a['due_date']) ?>T23:59:59"></span></div>
        <?php endforeach; ?></div>
      <?php else: echo empty_state('bi-calendar-check', 'No deadlines ahead', 'There is nothing due in your courses right now.'); endif; ?>
    </div></div>
  <?php endif; ?>
  </div>

  <div class="col-lg-4">
    <div class="card"><div class="card-header"><span>Grade sheet</span><a class="more" href="student_report.php">Report card <i class="bi bi-arrow-right"></i></a></div>
      <div class="card-body">
        <?php foreach ($grades as $g): $p = pct($g['got'], $g['outof']); ?>
          <div class="mb-3">
            <div class="d-flex justify-content-between gap-2 mb-1"><span class="fw-500 truncate"><?= e($g['course_name']) ?></span><span class="tag">Grade <?= grade_letter($p) ?></span></div>
            <?= meter($p, 50) ?>
            <div class="small text-3 mt-1"><?= (int) $g['got'] ?> of <?= (int) $g['outof'] ?> marks in <?= (int) $g['graded'] ?> graded assignments</div>
          </div>
        <?php endforeach; ?>
        <?php if (!$grades) echo empty_state('bi-award', 'No marks yet', 'Marks appear here once your faculty grades your work.'); ?>
      </div>
    </div>
  </div>
</div>
<?php portal_footer();
