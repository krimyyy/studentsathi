// Admin analytics: loads api/analytics.php for the chosen filters and draws every chart.
(function () {
    'use strict';
    var fI = document.getElementById('fInstitute'), fC = document.getElementById('fCourse'), fW = document.getElementById('fWeeks');
    if (!fI) { return; }
    var weeks = 10, request = 0, e = SS.esc;
    var $ = function (id) { return document.getElementById(id); };

    function syncCourses() {
        Array.prototype.forEach.call(fC.options, function (o) {
            var ok = !o.value || !fI.value || o.dataset.institute === fI.value;
            o.hidden = !ok; o.disabled = !ok;
            if (!ok && o.selected) { fC.value = ''; }
        });
    }
    function kpi(key, value, note, state) {
        var el = document.querySelector('[data-kpi="' + key + '"]');
        el.className = 'kpi' + (state ? ' is-' + state : '');
        el.querySelector('.kpi-value').innerHTML = value;
        el.querySelector('.kpi-note').textContent = note;
    }
    function pct(v) { return v === null ? '–' : v + '<small>%</small>'; }
    function state(v, warn) { return v === null ? '' : (v < warn ? 'bad' : (v < warn + 10 ? 'warn' : 'ok')); }

    function draw(d) {
        var k = d.kpi;
        kpi('students', k.students, k.at_risk + ' on the early-warning list', k.at_risk ? 'warn' : 'ok');
        kpi('attendance', pct(k.attendance), 'Last ' + d.weeks + ' weeks, required ' + d.required + '%', state(k.attendance, d.required));
        kpi('score', pct(k.score), 'Mean of course averages, graded work', state(k.score, 50));
        kpi('submission_rate', pct(k.submission_rate), 'Closed assignments that were handed in', state(k.submission_rate, 60));

        $('trendNote').textContent = 'last ' + d.weeks + ' weeks';
        SSChart.line($('cTrend'), { labels: d.trend.labels, max: 100, min: 40, suffix: '%', height: 260, threshold: d.required, thresholdLabel: 'Required ' + d.required + '%',
            label: 'Attendance by week', empty: 'No attendance was marked in this period.',
            series: [{ name: 'Attended', data: d.trend.percent }, { name: 'Late', data: d.trend.late, color: 'var(--warn)' }] });
        SSChart.donut($('cStatus'), { caption: 'marks', label: 'Attendance marks by status', empty: 'No attendance was marked in this period.', items: [
            { label: 'Present', value: d.status.present, color: 'var(--ok)' }, { label: 'Late', value: d.status.late, color: 'var(--warn)' }, { label: 'Absent', value: d.status.absent, color: 'var(--bad)' }] });
        var gradeColors = { 'A+': 'var(--ok)', 'A': 'var(--accent)', 'B': 'var(--info)', 'C': 'var(--warn)', 'D': 'var(--bad)' };
        SSChart.donut($('cGrades'), { caption: 'grades', label: 'Grade distribution', empty: 'Nothing has been graded yet.',
            items: Object.keys(d.grades).map(function (g) { return { label: g, value: d.grades[g], color: gradeColors[g] }; }) });
        SSChart.bars($('cCourses'), { labels: d.courses.map(function (c) { return c.code; }), max: 100, suffix: '%', height: 260, label: 'Attendance and score by course', empty: 'No courses in this selection.',
            series: [{ name: 'Attendance', data: d.courses.map(function (c) { return c.attendance || 0; }), color: 'var(--accent)' },
                     { name: 'Average score', data: d.courses.map(function (c) { return c.score || 0; }), color: 'var(--ok)' }] });
        SSChart.bars($('cWeekday'), { labels: d.weekday.labels, max: 100, suffix: '%', height: 190, label: 'Attendance by weekday', empty: 'No attendance was marked in this period.',
            series: [{ name: 'Attended', data: d.weekday.data, colors: d.weekday.data.map(function (v) { return v < d.required ? 'var(--bad)' : 'var(--accent)'; }) }] });
        var low = d.courses.filter(function (c) { return c.attendance !== null; }).sort(function (a, b) { return a.attendance - b.attendance; }).slice(0, 5);
        SSChart.hbars($('cLow'), { max: 100, suffix: '%', empty: 'No attendance was marked in this period.',
            items: low.map(function (c) { return { label: c.name, value: c.attendance, note: c.students + ' students', color: c.attendance < d.required ? 'var(--bad)' : '' }; }) });

        $('workBox').innerHTML = [['Assignments set', k.assignments], ['Handed in on time', k.on_time === null ? '–' : k.on_time + '%'],
            ['Closed assignments handed in', k.submission_rate === null ? '–' : k.submission_rate + '%'], ['Waiting for marks', k.waiting]]
            .map(function (r) { return '<div class="kv"><span>' + r[0] + '</span><span class="num">' + r[1] + '</span></div>'; }).join('');

        $('riskCount').textContent = k.at_risk + ' flagged' + (k.at_risk > d.risk.length ? ', first ' + d.risk.length + ' shown' : '');
        var body = document.querySelector('#riskTable tbody');
        body.innerHTML = d.risk.length ? d.risk.map(function (r) {
            return '<tr><td><div class="person">' + SS.avatar(r.name, 'sm') + '<div><span class="cell-main">' + e(r.name) + '</span><span class="cell-sub">' + e(r.enrollment || '') + '</span></div></div></td><td>' + e(r.course)
                 + '</td><td><span class="chip ' + (r.level === 'High' ? 'bad' : 'warn') + '">' + r.level + '</span></td><td>' + r.reasons.map(function (x) { return '<span class="tag me-1">' + e(x) + '</span>'; }).join('') + '</td></tr>';
        }).join('') : '<tr class="empty-row"><td colspan="4"><div class="empty"><i class="bi bi-emoji-smile"></i><b>No student is flagged</b><p>Everyone in this selection is above the thresholds.</p></div></td></tr>';
        SS.labelCells($('riskTable'));
    }

    function load() {
        var mine = ++request, p = new URLSearchParams({ weeks: weeks });
        if (fI.value) { p.set('institute', fI.value); }
        if (fC.value) { p.set('course', fC.value); }
        $('riskExport').href = 'admin_export.php?what=risk&' + p.toString();
        document.querySelectorAll('.chart').forEach(function (c) { c.style.opacity = .45; });
        SS.json('api/analytics.php?' + p.toString()).then(function (d) { if (mine === request) { draw(d); } })
            .catch(function (err) { SS.toast(e(err.message), 'error'); })
            .then(function () { document.querySelectorAll('.chart').forEach(function (c) { c.style.opacity = ''; }); });
    }
    fI.addEventListener('change', function () { syncCourses(); load(); });
    fC.addEventListener('change', load);
    fW.addEventListener('click', function (ev) {
        var b = ev.target.closest('button[data-weeks]');
        if (!b) { return; }
        fW.querySelectorAll('button').forEach(function (x) { x.classList.toggle('active', x === b); x.setAttribute('aria-pressed', x === b); });
        weeks = +b.dataset.weeks; load();
    });
    syncCourses();
    load();
})();
