// Admin students table. Rows come from api/students.php, so search, filters, sorting and paging run in SQL
// and the page stays fast with thousands of students. Skeleton rows are shown while a request is on its way.
(function () {
    'use strict';
    var card = document.getElementById('studentsCard');
    if (!card) { return; }
    var tbody = card.querySelector('tbody'), info = document.getElementById('studentsInfo'), pager = document.getElementById('studentsPager');
    var fQ = document.getElementById('fQ'), fInstitute = document.getElementById('fInstitute'), fCourse = document.getElementById('fCourse'), fStatus = document.getElementById('fStatus');
    var state = { page: 1, sort: 'name', dir: 'asc', size: +card.dataset.size || 10 };
    var items = [], required = 75, request = 0;

    function params() {
        var p = new URLSearchParams();
        if (fQ.value.trim()) { p.set('q', fQ.value.trim()); }
        if (fInstitute.value) { p.set('institute', fInstitute.value); }
        if (fCourse.value) { p.set('course', fCourse.value); }
        if (fStatus.value) { p.set('status', fStatus.value); }
        p.set('sort', state.sort); p.set('dir', state.dir);
        return p;
    }
    function skeleton() {
        var html = '';
        for (var i = 0; i < Math.min(state.size, 8); i++) {
            html += '<tr class="sk-row"><td><span class="skeleton" style="width:' + (120 + (i * 37) % 90) + 'px"></span></td><td><span class="skeleton" style="width:150px"></span></td>'
                  + '<td><span class="skeleton" style="width:120px"></span></td><td><span class="skeleton" style="width:44px"></span></td><td><span class="skeleton" style="width:70px"></span></td><td></td></tr>';
        }
        tbody.innerHTML = html;
    }
    function meter(v) {
        if (v === null) { return '<span class="text-3">No classes yet</span>'; }
        var level = v < required ? 'bad' : (v < required + 10 ? 'warn' : 'ok');
        return '<div class="d-flex align-items-center gap-2"><div class="meter ' + level + ' flex-grow-1"><span style="width:' + v + '%"></span></div><b class="num" style="min-width:38px;text-align:right">' + v + '%</b></div>';
    }
    function score(v) {
        if (v === null) { return '<span class="text-3">–</span>'; }
        return '<span class="chip ' + (v < 50 ? 'bad' : (v < 65 ? 'warn' : 'ok')) + ' plain">' + v + '%</span>';
    }
    function row(s, i) {
        var e = SS.esc;
        return '<tr>'
            + '<td class="full"><div class="person">' + SS.avatar(s.name, 'sm') + '<div class="min-w-0"><span class="cell-main">' + e(s.name) + '</span><span class="cell-sub">' + e(s.enrollment || '') + ' · ' + e(s.email || '') + '</span></div></div></td>'
            + '<td><div>' + e(s.institute || 'No institute') + '<span class="cell-sub">' + e(s.programme || 'No course yet') + ' · ' + s.courses + (s.courses === 1 ? ' course' : ' courses') + '</span></div></td>'
            + '<td>' + meter(s.attendance) + '</td><td>' + score(s.score) + '</td><td class="text-nowrap">' + e(s.joined) + '</td>'
            + '<td class="actions"><div class="dropdown"><button type="button" class="btn btn-ghost btn-sm btn-icon" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Actions for ' + e(s.name) + '"><i class="bi bi-three-dots"></i></button>'
            + '<ul class="dropdown-menu dropdown-menu-end"><li><button type="button" class="dropdown-item" data-act="edit" data-i="' + i + '"><i class="bi bi-pencil"></i> Edit</button></li>'
            + '<li><button type="button" class="dropdown-item" data-act="reset" data-i="' + i + '"><i class="bi bi-key"></i> Reset password</button></li>'
            + '<li><hr class="dropdown-divider"></li><li><button type="button" class="dropdown-item text-bad" data-act="delete" data-i="' + i + '"><i class="bi bi-trash3"></i> Delete</button></li></ul></div></td></tr>';
    }
    function load() {
        var mine = ++request, p = params();
        document.getElementById('exportLink').href = 'admin_export.php?what=students&' + p.toString();
        p.set('page', state.page); p.set('size', state.size);
        skeleton();
        info.textContent = 'Loading students';
        SS.json('api/students.php?' + p.toString()).then(function (d) {
            if (mine !== request) { return; }                 // a newer request is already on its way
            items = d.items; required = d.required;
            if (!items.length) {
                tbody.innerHTML = '<tr class="empty-row"><td colspan="6"><div class="empty"><i class="bi bi-people"></i><b>No students match</b><p>Change the search or the filters, or add a student.</p></div></td></tr>';
            } else {
                tbody.innerHTML = items.map(row).join('');
                SS.labelCells(document.getElementById('studentsTable'));
            }
            var from = (d.page - 1) * d.size + 1;
            info.textContent = d.total ? 'Showing ' + from + ' to ' + Math.min(d.total, from + d.size - 1) + ' of ' + d.total : 'No students';
            pager.innerHTML = SS.pagerHtml(d.page, d.pages);
        }).catch(function (err) {
            if (mine !== request) { return; }
            tbody.innerHTML = '<tr class="empty-row"><td colspan="6"><div class="empty"><i class="bi bi-wifi-off"></i><b>Could not load students</b><p>' + SS.esc(err.message) + '</p></div></td></tr>';
            info.textContent = '';
        });
    }

    var reload = SS.debounce(function () { state.page = 1; load(); }, 220);
    fQ.addEventListener('input', reload);
    [fInstitute, fCourse, fStatus].forEach(function (f) { f.addEventListener('change', function () { state.page = 1; load(); }); });
    pager.addEventListener('click', function (ev) {
        var b = ev.target.closest('button[data-page]');
        if (b && !b.disabled) { state.page = +b.dataset.page; load(); }
    });
    card.querySelectorAll('th[data-key]').forEach(function (th) {
        th.classList.add('sortable');
        th.setAttribute('data-sort', '');
        function sort() {
            state.dir = state.sort === th.dataset.key && state.dir === 'asc' ? 'desc' : 'asc';
            state.sort = th.dataset.key; state.page = 1;
            card.querySelectorAll('th[data-key]').forEach(function (x) { x.removeAttribute('aria-sort'); });
            th.setAttribute('aria-sort', state.dir === 'asc' ? 'ascending' : 'descending');
            load();
        }
        th.addEventListener('click', sort);
        th.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); sort(); } });
    });

    // ------------------------------------------------------------ add / edit modal
    var modalEl = document.getElementById('studentModal'), form = document.getElementById('studentForm');
    var inst = document.getElementById('s_inst'), course = document.getElementById('s_course');
    function syncCourses() {
        Array.prototype.forEach.call(course.options, function (o) {
            var ok = !o.value || o.dataset.institute === inst.value;
            o.hidden = !ok; o.disabled = !ok;
            if (!ok && o.selected) { course.value = ''; }
        });
    }
    inst.addEventListener('change', syncCourses);
    function openForm(s) {
        form.reset();
        form.elements.do.value = s ? 'update' : 'create';
        form.elements.student_id.value = s ? s.id : '';
        document.getElementById('studentTitle').textContent = s ? 'Edit student' : 'Add student';
        document.getElementById('studentSave').textContent = s ? 'Save changes' : 'Add student';
        document.getElementById('studentHint').hidden = !!s;
        if (s) {
            form.elements.name.value = s.name; form.elements.email.value = s.email; form.elements.phone.value = s.phone || '';
            inst.value = s.institute_id || '';
        }
        syncCourses();
        if (s) {
            Array.prototype.forEach.call(course.options, function (o) { if (!o.disabled && o.textContent === s.programme) { course.value = o.value; } });
        }
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
    document.getElementById('addBtn').addEventListener('click', function () { openForm(null); });
    syncCourses();

    var action = document.getElementById('rowAction');
    tbody.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-act]');
        if (!b) { return; }
        var s = items[+b.dataset.i];
        if (b.dataset.act === 'edit') { openForm(s); return; }
        var reset = b.dataset.act === 'reset';
        SS.confirm(reset ? 'Create a new temporary password for ' + s.name + '? Their current password stops working.'
                         : 'Delete ' + s.name + '? Their login, attendance and submissions are removed. This cannot be undone.',
                   reset ? 'Reset password' : 'Delete', !reset).then(function (yes) {
            if (!yes) { return; }
            action.elements.do.value = reset ? 'reset_password' : 'delete';
            action.elements.student_id.value = s.id;
            action.submit();
        });
    });

    var csv = document.getElementById('csv');
    if (csv) { csv.addEventListener('change', function () { document.getElementById('csvName').textContent = csv.files[0] ? csv.files[0].name : 'Choose a CSV file'; }); }

    load();
})();
