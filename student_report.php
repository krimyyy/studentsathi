<?php
// Student: progress report card built live from attendance and graded work.
// "Print / Save as PDF" uses the browser's print dialog; print styles hide the menu and switch to a light page.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('student');
require_permission('grades.view_own');

$me = current_student();
$sid = (int) $me['student_id'];
$institute = scalar('SELECT name FROM institutes WHERE institute_id = ?', [(int) $me['institute_id']]);

$courses = rows(
    'SELECT c.course_name, c.code,
        (SELECT GROUP_CONCAT(f.name SEPARATOR ", ") FROM faculty_courses fc JOIN faculty f ON f.faculty_id = fc.faculty_id WHERE fc.course_id = c.course_id) AS teachers,
        (SELECT COUNT(*) FROM attendance a WHERE a.course_id = c.course_id AND a.student_id = sc.student_id) AS classes,
        (SELECT COUNT(*) FROM attendance a WHERE a.course_id = c.course_id AND a.student_id = sc.student_id AND a.status <> "Absent") AS attended,
        (SELECT COUNT(*) FROM assignments g WHERE g.course_id = c.course_id AND g.due_date < CURDATE()) AS assignments,
        (SELECT COUNT(*) FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
          WHERE g.course_id = c.course_id AND b.student_id = sc.student_id AND g.due_date < CURDATE()) AS submitted,
        (SELECT SUM(b.marks) FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
          WHERE g.course_id = c.course_id AND b.student_id = sc.student_id AND b.marks IS NOT NULL) AS got,
        (SELECT SUM(g.max_marks) FROM submissions b JOIN assignments g ON g.assignment_id = b.assignment_id
          WHERE g.course_id = c.course_id AND b.student_id = sc.student_id AND b.marks IS NOT NULL) AS outof
     FROM student_courses sc JOIN courses c ON c.course_id = sc.course_id
     WHERE sc.student_id = ? ORDER BY c.course_name', [$sid]);

$totalGot = array_sum(array_column($courses, 'got'));
$totalOut = array_sum(array_column($courses, 'outof'));
$overallScore = pct($totalGot, $totalOut);
$overallAtt = pct(array_sum(array_column($courses, 'attended')), array_sum(array_column($courses, 'classes')));

// Plain-language remark generated from the figures.
$remark = [];
if ($overallAtt !== null)   $remark[] = $overallAtt >= LOW_ATTENDANCE_PERCENT ? 'Attendance meets the requirement.' : 'Attendance is below the required ' . LOW_ATTENDANCE_PERCENT . '%.';
if ($overallScore !== null) $remark[] = $overallScore >= 75 ? 'Strong performance in graded work.' : ($overallScore >= 50 ? 'Satisfactory performance; there is room to improve.' : 'Needs support in graded work.');

$chart = ['labels' => [], 'score' => [], 'att' => []];
foreach ($courses as $c) {
    $chart['labels'][] = $c['code'] ?: $c['course_name'];
    $chart['score'][] = pct($c['got'], $c['outof']) ?? 0;
    $chart['att'][] = pct($c['attended'], $c['classes']) ?? 0;
}

portal_header('Report Card', '', 'Built live from your attendance and graded work');
?>
<div class="page-head no-print">
  <div><h2>Progress report</h2><p>Use Print to save it as a PDF. The printed page uses a light layout without the menu.</p></div>
  <button type="button" class="btn btn-primary" onclick="window.print()"><i class="bi bi-printer"></i>Print or save as PDF</button>
</div>

<div class="card report-card"><div class="card-body p-4">
  <div class="d-flex align-items-center gap-3 pb-3 mb-4 flex-wrap" style="border-bottom:1px solid var(--line)">
    <?= brand_mark() ?>
    <div class="flex-grow-1">
      <h2 class="h4 mb-0">Progress Report</h2>
      <div class="small text-2"><?= e($institute ?: 'StudentSathi') ?> · generated <?= date('d M Y') ?></div>
    </div>
    <div class="d-flex gap-4">
      <div class="text-center"><div class="kpi-value mt-0"><?= $overallAtt === null ? '–' : $overallAtt . '<small>%</small>' ?></div><div class="small text-3">Attendance</div></div>
      <div class="text-center"><div class="kpi-value mt-0"><?= $overallScore === null ? '–' : $overallScore . '<small>%</small>' ?></div><div class="small text-3">Score</div></div>
      <div class="text-center"><div class="kpi-value mt-0 text-accent"><?= grade_letter($overallScore) ?></div><div class="small text-3">Grade</div></div>
    </div>
  </div>

  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="small text-3">Student</div><div class="fw-600"><?= e($me['full_name']) ?></div></div>
    <div class="col-6 col-md-3"><div class="small text-3">Enrolment no.</div><div class="fw-600 mono"><?= e($me['enrollment_no'] ?: '–') ?></div></div>
    <div class="col-6 col-md-3"><div class="small text-3">Programme</div><div class="fw-600"><?= e($me['course'] ?: '–') ?></div></div>
    <div class="col-6 col-md-3"><div class="small text-3">Email</div><div class="fw-600 truncate"><?= e($me['email']) ?></div></div>
  </div>

  <div class="table-responsive mb-4" style="border:1px solid var(--line);border-radius:var(--r)">
    <table class="table table-stack">
      <thead><tr><th>Course</th><th>Faculty</th><th>Attendance</th><th>Submitted</th><th>Marks</th><th>Score</th><th>Grade</th></tr></thead>
      <tbody>
      <?php foreach ($courses as $c): $score = pct($c['got'], $c['outof']); $att = pct($c['attended'], $c['classes']); ?>
        <tr>
          <td><span class="cell-main"><?= e($c['course_name']) ?></span><span class="cell-sub"><?= e($c['code']) ?></span></td>
          <td><?= e($c['teachers'] ?: '–') ?></td>
          <td class="num"><?= $att === null ? '–' : '<span class="' . ($att < LOW_ATTENDANCE_PERCENT ? 'text-bad' : '') . '">' . $att . '%</span>' ?> <span class="text-3 small">(<?= (int) $c['attended'] ?>/<?= (int) $c['classes'] ?>)</span></td>
          <td class="num"><?= (int) $c['submitted'] ?> of <?= (int) $c['assignments'] ?></td>
          <td class="num"><?= $c['outof'] ? (int) $c['got'] . ' / ' . (int) $c['outof'] : '–' ?></td>
          <td class="num"><?= $score === null ? '–' : $score . '%' ?></td>
          <td><b><?= grade_letter($score) ?></b></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$courses) echo empty_row(7, 'bi-book', 'No courses yet'); ?>
      <?php if ($courses): ?>
        <tr style="background:var(--surface-3)">
          <td><b>Overall</b></td><td></td><td class="num"><b><?= $overallAtt === null ? '–' : $overallAtt . '%' ?></b></td><td></td>
          <td class="num"><b><?= $totalOut ? (int) $totalGot . ' / ' . (int) $totalOut : '–' ?></b></td>
          <td class="num"><b><?= $overallScore === null ? '–' : $overallScore . '%' ?></b></td><td><b><?= grade_letter($overallScore) ?></b></td>
        </tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($courses): ?>
  <div class="mb-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2"><b>Score and attendance by course</b>
      <div class="legend"><span><i style="background:var(--accent)"></i>Score %</span><span><i style="background:var(--ok)"></i>Attendance %</span></div></div>
    <div class="chart" id="reportChart"></div>
  </div>
  <?php endif; ?>

  <p class="mb-1"><b>Remarks:</b> <?= e(implode(' ', $remark) ?: 'Not enough data yet.') ?></p>
  <p class="small text-3 mb-0">Grades: A+ 85% and above · A 75 to 84% · B 65 to 74% · C 50 to 64% · D below 50%. Attendance counts Present and Late. Submitted counts closed assignments only.</p>
</div></div>
<script>
window.addEventListener('DOMContentLoaded', function () {
  var d = <?= json_encode($chart) ?>;
  if (!d.labels.length) { return; }
  SSChart.bars(document.getElementById('reportChart'), { labels: d.labels, max: 100, suffix: '%', height: 230, label: 'Score and attendance by course',
    series: [{ name: 'Score', data: d.score, color: 'var(--accent)' }, { name: 'Attendance', data: d.att, color: 'var(--ok)' }] });
});
</script>
<?php portal_footer(['assets/js/charts.js']);
