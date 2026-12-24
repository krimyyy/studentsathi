<?php
// Admin: audit trail. Sign-ins, blocked access attempts, attendance, grading, changes and deletions.
// The timeline is loaded from api/activity.php so the filters work without reloading the page.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_role('admin');
require_permission('activity.view');

$today = (int) scalar('SELECT COUNT(*) FROM activity_log WHERE timestamp >= CURDATE()');
$signins = (int) scalar('SELECT COUNT(*) FROM activity_log WHERE activity LIKE "Signed in%" AND timestamp >= CURDATE() - INTERVAL 6 DAY');
$blocked = (int) scalar('SELECT COUNT(*) FROM activity_log WHERE activity LIKE "Blocked%" AND timestamp >= CURDATE() - INTERVAL 6 DAY');
$failed = (int) scalar('SELECT COUNT(*) FROM login_attempts WHERE attempted_at >= CURDATE() - INTERVAL 6 DAY');
$perDay = rows('SELECT DATE(timestamp) AS d, COUNT(*) AS n, SUM(activity LIKE "Blocked%") AS blocked FROM activity_log WHERE timestamp >= CURDATE() - INTERVAL 13 DAY GROUP BY d ORDER BY d');
$chart = ['labels' => [], 'events' => [], 'blocked' => []];
$byDay = array_column($perDay, null, 'd');
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $chart['labels'][] = date('d M', strtotime($d));
    $chart['blocked'][] = (int) ($byDay[$d]['blocked'] ?? 0);
    $chart['events'][] = (int) ($byDay[$d]['n'] ?? 0) - (int) ($byDay[$d]['blocked'] ?? 0);
}

portal_header('Activity Log', '', 'Who did what, and when');
?>
<div class="row g-3 mb-3">
  <?= kpi('Events today', $today, 'bi-activity', 'Everything recorded since midnight') ?>
  <?= kpi('Sign-ins, 7 days', $signins, 'bi-box-arrow-in-right', 'Successful sign-ins', 'ok') ?>
  <?= kpi('Blocked, 7 days', $blocked, 'bi-shield-exclamation', 'Pages opened without permission', $blocked ? 'bad' : 'ok') ?>
  <?= kpi('Failed sign-ins, 7 days', $failed, 'bi-lock', MAX_LOGIN_ATTEMPTS . ' in a row locks the account for ' . LOGIN_LOCK_MINUTES . ' min', $failed ? 'warn' : 'ok') ?>
</div>

<div class="card mb-3">
  <div class="card-header"><span>Events per day <span class="sub ms-1">last 14 days</span></span>
    <div class="legend"><span><i style="background:var(--accent)"></i>Normal</span><span><i style="background:var(--bad)"></i>Blocked</span></div></div>
  <div class="card-body"><div class="chart" id="perDay"></div></div>
</div>

<div class="card">
  <div class="toolbar" id="filters">
    <div class="input-icon"><i class="bi bi-search"></i><input type="search" class="form-control form-control-sm" id="aQ" placeholder="Search activity, name or IP" aria-label="Search the log"></div>
    <select class="form-select form-select-sm" id="aRole" aria-label="Filter by role"><option value="">All roles</option><option>Admin</option><option>Faculty</option><option>Student</option></select>
    <select class="form-select form-select-sm" id="aKind" aria-label="Filter by kind"><option value="">All kinds</option><option value="signin">Sign-in and account</option><option value="blocked">Blocked access</option>
      <option value="academic">Attendance and assignments</option><option value="admin">Admin changes</option></select>
    <input type="date" class="form-control form-control-sm" id="aFrom" aria-label="From date" style="max-width:150px" max="<?= date('Y-m-d') ?>">
    <input type="date" class="form-control form-control-sm" id="aTo" aria-label="To date" style="max-width:150px" max="<?= date('Y-m-d') ?>">
    <span class="spacer"></span>
    <button type="button" class="btn btn-ghost btn-sm" id="aClear">Clear</button>
    <a class="btn btn-ghost btn-sm" href="admin_export.php?what=activity"><i class="bi bi-download"></i>Export CSV</a>
  </div>
  <div class="card-body"><div class="timeline" id="timeline" aria-live="polite"></div></div>
  <div class="table-foot"><span id="aInfo">Loading</span><div class="pager" id="aPager"></div></div>
</div>
<script>
window.addEventListener('DOMContentLoaded', function () {
  var c = <?= json_encode($chart) ?>;
  SSChart.bars(document.getElementById('perDay'), { labels: c.labels, stacked: true, height: 200, label: 'Events per day',
    series: [{ name: 'Normal', data: c.events, color: 'var(--accent)' }, { name: 'Blocked', data: c.blocked, color: 'var(--bad)' }] });

  var box = document.getElementById('timeline'), info = document.getElementById('aInfo'), pager = document.getElementById('aPager');
  var f = { q: document.getElementById('aQ'), role: document.getElementById('aRole'), kind: document.getElementById('aKind'), from: document.getElementById('aFrom'), to: document.getElementById('aTo') };
  var page = 1, request = 0, e = SS.esc;
  var icons = { blocked: 'Blocked', signin: 'Account', academic: 'Academic', change: 'Change' };
  function load() {
    var mine = ++request, p = new URLSearchParams({ page: page });
    Object.keys(f).forEach(function (k) { if (f[k].value) { p.set(k, f[k].value.trim()); } });
    box.innerHTML = '<div class="tl-item"><span class="skeleton" style="width:60%"></span></div><div class="tl-item"><span class="skeleton" style="width:45%"></span></div><div class="tl-item"><span class="skeleton" style="width:52%"></span></div><div class="tl-item"><span class="skeleton" style="width:38%"></span></div>';
    SS.json('api/activity.php?' + p.toString()).then(function (d) {
      if (mine !== request) { return; }
      if (!d.items.length) {
        box.innerHTML = '<div class="empty" style="margin-left:-26px"><i class="bi bi-clock-history"></i><b>Nothing matches</b><p>Change or clear the filters.</p></div>';
      } else {
        var day = '', html = '';
        d.items.forEach(function (l) {
          if (l.day !== day) { day = l.day; html += '<div class="day-head">' + e(l.day_label) + '</div>'; }
          html += '<div class="tl-item k-' + l.kind + '"><span class="when">' + e(l.time) + '</span><span class="what">' + e(l.activity)
                + (l.kind === 'blocked' ? ' <span class="chip bad ms-1">Blocked</span>' : '') + '</span>'
                + '<span class="who">' + e(l.name) + (l.role ? ' · ' + e(l.role) : '') + ' · <span class="mono">' + e(l.ip || 'no IP') + '</span></span></div>';
        });
        box.innerHTML = html;
      }
      info.textContent = d.total + (d.total === 1 ? ' event' : ' events') + (d.pages > 1 ? ', page ' + d.page + ' of ' + d.pages : '');
      pager.innerHTML = SS.pagerHtml(d.page, d.pages);
    }).catch(function (err) { if (mine === request) { box.innerHTML = '<div class="empty" style="margin-left:-26px"><i class="bi bi-wifi-off"></i><b>Could not load the log</b><p>' + e(err.message) + '</p></div>'; info.textContent = ''; } });
  }
  var soon = SS.debounce(function () { page = 1; load(); }, 220);
  f.q.addEventListener('input', soon);
  [f.role, f.kind, f.from, f.to].forEach(function (x) { x.addEventListener('change', function () { page = 1; load(); }); });
  document.getElementById('aClear').addEventListener('click', function () { Object.keys(f).forEach(function (k) { f[k].value = ''; }); page = 1; load(); });
  pager.addEventListener('click', function (ev) { var b = ev.target.closest('button[data-page]'); if (b && !b.disabled) { page = +b.dataset.page; load(); window.scrollTo({ top: box.closest('.card').offsetTop - 70 }); } });
  if (/[?&]kind=blocked/.test(location.search)) { f.kind.value = 'blocked'; }
  load();
});
</script>
<?php portal_footer(['assets/js/charts.js']);
