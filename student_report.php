<?php
// Student: progress report card built live from attendance and graded work.
// "Print / Save as PDF" uses the browser's print dialog; print styles hide the menu and buttons.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('student');
require_permission('grades.view_own');

$me = current_student();
$sid = (int) $me['student_id'];
$institute = scalar('SELECT name FROM institutes WHERE institute_id = ?', [(int) $me['institute_id']]);

$courses = rows(
    'SELECT c.course_name,
        (SELECT GROUP_CONCAT(f.name SEPARATOR ", ") FROM faculty_courses fc JOIN faculty f ON f.faculty_id = fc.faculty_id WHERE fc.course_id = c.course_id) AS teachers,
        (SELECT COUNT(*) FROM attendance a WHERE a.course_id = c.course_id AND a.student_id = sc.student_id) AS classes,
        (SELECT COUNT(*) FROM attendance a WHERE a.course_id = c.course_id AND a.student_id = sc.student_id AND a.status <> "Absent") AS attended,
        (SELECT COUNT(*) FROM assignments g WHERE g.course_id = c.course_id) AS assignments,
        (SELECT COUNT(*) FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
          WHERE g.course_id = c.course_id AND b.student_id = sc.student_id) AS submitted,
        (SELECT SUM(b.marks) FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
          WHERE g.course_id = c.course_id AND b.student_id = sc.student_id AND b.marks IS NOT NULL) AS got,
        (SELECT SUM(g.max_marks) FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
          WHERE g.course_id = c.course_id AND b.student_id = sc.student_id AND b.marks IS NOT NULL) AS outof
     FROM student_courses sc JOIN courses c ON c.course_id = sc.course_id
     WHERE sc.student_id = ? ORDER BY c.course_name', [$sid]);

function grade_letter(?int $percent): string
{
    if ($percent === null) return '–';
    foreach ([85 => 'A+', 75 => 'A', 65 => 'B', 50 => 'C'] as $min => $letter) {
        if ($percent >= $min) return $letter;
    }
    return 'D';
}

$totalGot = array_sum(array_column($courses, 'got'));
$totalOut = array_sum(array_column($courses, 'outof'));
$overallScore = pct($totalGot, $totalOut);
$overallAtt = pct(array_sum(array_column($courses, 'attended')), array_sum(array_column($courses, 'classes')));

// Plain-language remark generated from the figures.
$remark = [];
if ($overallAtt !== null)   $remark[] = $overallAtt >= LOW_ATTENDANCE_PERCENT ? 'Attendance meets the requirement.' : 'Attendance is below the required ' . LOW_ATTENDANCE_PERCENT . '%.';
if ($overallScore !== null) $remark[] = $overallScore >= 75 ? 'Strong performance in graded work.' : ($overallScore >= 50 ? 'Satisfactory performance; there is room to improve.' : 'Needs support in graded work.');

portal_header('Report Card', 'bi-file-earmark-text');
?>
<div class="d-flex justify-content-end mb-2 no-print">
  <button class="btn btn-primary btn-sm" onclick="window.print()"><i class="bi bi-printer me-1"></i>Print / Save as PDF</button>
</div>

<div class="card report-card"><div class="card-body">
  <div class="d-flex align-items-center gap-3 border-bottom pb-3 mb-3 flex-wrap">
    <img src="logo.png" alt="" width="44">
    <div>
      <h2 class="h5 fw-bold mb-0">Progress Report</h2>
      <div class="small text-muted"><?= e($institute ?: 'StudentSathi') ?> · generated <?= date('d M Y') ?></div>
    </div>
  </div>

  <dl class="row small mb-3">
    <dt class="col-5 col-md-2">Student</dt><dd class="col-7 col-md-4"><?= e($me['full_name']) ?></dd>
    <dt class="col-5 col-md-2">Enrolment no.</dt><dd class="col-7 col-md-4"><?= e($me['enrollment_no'] ?: '–') ?></dd>
    <dt class="col-5 col-md-2">Programme</dt><dd class="col-7 col-md-4"><?= e($me['course'] ?: '–') ?></dd>
    <dt class="col-5 col-md-2">Email</dt><dd class="col-7 col-md-4"><?= e($me['email']) ?></dd>
  </dl>

  <div class="table-responsive">
    <table class="table table-bordered mb-3">
      <thead><tr><th>Course</th><th>Faculty</th><th>Attendance</th><th>Assignments submitted</th><th>Marks</th><th>Score</th><th>Grade</th></tr></thead>
      <tbody>
      <?php foreach ($courses as $c): $score = pct($c['got'], $c['outof']); $att = pct($c['attended'], $c['classes']); ?>
        <tr>
          <td class="fw-semibold"><?= e($c['course_name']) ?></td>
          <td><?= e($c['teachers'] ?: '–') ?></td>
          <td><?= $att === null ? '–' : $att . '%' ?> <span class="text-muted small">(<?= (int) $c['attended'] ?>/<?= (int) $c['classes'] ?>)</span></td>
          <td><?= (int) $c['submitted'] ?> of <?= (int) $c['assignments'] ?></td>
          <td><?= $c['outof'] ? (int) $c['got'] . ' / ' . (int) $c['outof'] : '–' ?></td>
          <td><?= $score === null ? '–' : $score . '%' ?></td>
          <td class="fw-bold"><?= grade_letter($score) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$courses): ?><tr><td colspan="7" class="text-muted">No courses yet.</td></tr><?php endif; ?>
      </tbody>
      <tfoot><tr class="table-light fw-bold">
        <td colspan="2">Overall</td><td><?= $overallAtt === null ? '–' : $overallAtt . '%' ?></td><td></td>
        <td><?= $totalOut ? (int) $totalGot . ' / ' . (int) $totalOut : '–' ?></td>
        <td><?= $overallScore === null ? '–' : $overallScore . '%' ?></td><td><?= grade_letter($overallScore) ?></td>
      </tr></tfoot>
    </table>
  </div>

  <p class="small mb-1"><strong>Remarks:</strong> <?= e(implode(' ', $remark) ?: 'Not enough data yet.') ?></p>
  <p class="small text-muted mb-0">Grades: A+ 85% and above · A 75–84% · B 65–74% · C 50–64% · D below 50%. Attendance counts Present and Late.</p>
</div></div>
<?php portal_footer();
