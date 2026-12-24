<?php
// Admin: analytics. Charts are drawn by assets/js/charts.js (hand-written SVG) from api/analytics.php.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('admin');
require_permission('analytics.view');

$institutes = rows('SELECT institute_id, name FROM institutes ORDER BY name');
$courses = rows('SELECT course_id, course_name, institute_id FROM courses ORDER BY course_name');
$institute = (int) ($_GET['institute'] ?? 0);

portal_header('Analytics', '', 'Attendance, scores and submissions, computed live from the database');
?>
<div class="page-head">
  <div class="filter-bar">
    <select class="form-select form-select-sm" id="fInstitute" aria-label="Institute"><option value="">All institutes</option>
      <?php foreach ($institutes as $i): ?><option value="<?= (int) $i['institute_id'] ?>" <?= $institute === (int) $i['institute_id'] ? 'selected' : '' ?>><?= e($i['name']) ?></option><?php endforeach; ?></select>
    <select class="form-select form-select-sm" id="fCourse" aria-label="Course"><option value="">All courses</option>
      <?php foreach ($courses as $c): ?><option value="<?= (int) $c['course_id'] ?>" data-institute="<?= (int) $c['institute_id'] ?>"><?= e($c['course_name']) ?></option><?php endforeach; ?></select>
    <div class="seg" role="group" aria-label="Period" id="fWeeks"><button type="button" data-weeks="6">6 weeks</button><button type="button" data-weeks="10" class="active">10 weeks</button><button type="button" data-weeks="16">16 weeks</button></div>
  </div>
  <div class="page-actions"><a class="btn btn-ghost btn-sm" id="riskExport" href="admin_export.php?what=risk"><i class="bi bi-download"></i>Early-warning CSV</a>
    <button type="button" class="btn btn-ghost btn-sm" onclick="window.print()"><i class="bi bi-printer"></i>Print</button></div>
</div>

<div class="row g-3 mb-3" id="kpis">
  <?php foreach ([['students', 'Students in scope', 'bi-people'], ['attendance', 'Attendance', 'bi-calendar-check'], ['score', 'Average score', 'bi-award'], ['submission_rate', 'Submission rate', 'bi-inbox']] as [$key, $label, $icon]): ?>
    <div class="col-6 col-xl-3"><div class="kpi" data-kpi="<?= $key ?>"><div class="kpi-top"><span class="kpi-label"><?= $label ?></span><span class="kpi-icon"><i class="bi <?= $icon ?>"></i></span></div>
      <div class="kpi-value"><span class="skeleton" style="width:70px;height:28px"></span></div><div class="kpi-note"><span class="skeleton" style="width:120px"></span></div></div></div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-xl-8"><div class="card h-100"><div class="card-header"><span>Attendance by week</span><span class="sub" id="trendNote"></span></div><div class="card-body"><div class="chart" id="cTrend"><span class="skeleton" style="height:240px"></span></div></div></div></div>
  <div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-header"><span>Marks recorded</span><span class="sub">Present, late, absent</span></div><div class="card-body"><div class="chart" id="cStatus"><span class="skeleton" style="height:200px"></span></div></div></div></div>
  <div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-header"><span>Grades</span><span class="sub">one per student and course</span></div><div class="card-body"><div class="chart" id="cGrades"><span class="skeleton" style="height:200px"></span></div></div></div></div>
  <div class="col-xl-8"><div class="card h-100"><div class="card-header"><span>Courses compared</span>
    <div class="legend"><span><i style="background:var(--accent)"></i>Attendance %</span><span><i style="background:var(--ok)"></i>Average score %</span></div></div><div class="card-body"><div class="chart" id="cCourses"><span class="skeleton" style="height:240px"></span></div></div></div></div>
  <div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-header"><span>Attendance by weekday</span></div><div class="card-body"><div class="chart" id="cWeekday"><span class="skeleton" style="height:160px"></span></div></div></div></div>
  <div class="col-md-6 col-xl-4"><div class="card h-100"><div class="card-header"><span>Assignments</span></div><div class="card-body" id="workBox"><span class="skeleton" style="height:160px"></span></div></div></div>
  <div class="col-xl-4"><div class="card h-100"><div class="card-header"><span>Lowest attendance</span><span class="sub">by course</span></div><div class="card-body"><div class="chart" id="cLow"><span class="skeleton" style="height:160px"></span></div></div></div></div>
  <div class="col-12"><div class="card"><div class="card-header"><span>Early warning</span><span class="sub" id="riskCount"></span></div>
    <div class="table-responsive"><table class="table table-stack" id="riskTable"><thead><tr><th>Student</th><th>Course</th><th>Risk</th><th>Why</th></tr></thead><tbody></tbody></table></div>
    <div class="card-footer">Flagged when attendance is below <?= LOW_ATTENDANCE_PERCENT ?>%, the average score is below 50%, or two or more assignments were missed. Two or more reasons means High.</div></div></div>
</div>
<?php portal_footer(['assets/js/charts.js', 'assets/js/analytics.js']);
