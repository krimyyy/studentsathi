// Attendance sheet: live counters, "mark all" buttons, quick find and keyboard control.
//   Up / Down (or J / K) moves between students, P / L / A sets the status and moves on, Ctrl+S saves.
(function () {
    'use strict';
    var form = document.getElementById('sheet');
    var table = document.getElementById('attTable');
    if (!form || !table) { return; }
    var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr[data-name]'));
    var dirty = false;

    function count() {
        var n = { Present: 0, Late: 0, Absent: 0 };
        form.querySelectorAll('input[type=radio]:checked').forEach(function (r) { n[r.value]++; });
        document.getElementById('nP').textContent = n.Present;
        document.getElementById('nL').textContent = n.Late;
        document.getElementById('nA').textContent = n.Absent;
    }
    function visible() { return rows.filter(function (r) { return !r.hidden; }); }
    function focusRow(row) {
        if (!row) { return; }
        rows.forEach(function (r) { r.tabIndex = -1; });
        row.tabIndex = 0;
        row.focus();
        row.scrollIntoView({ block: 'nearest' });
    }
    function step(row, by) {
        var list = visible(), i = list.indexOf(row);
        focusRow(list[Math.max(0, Math.min(list.length - 1, i + by))]);
    }
    function set(row, value) {
        var radio = row.querySelector('input[value="' + value + '"]');
        if (radio) { radio.checked = true; dirty = true; count(); }
    }

    form.addEventListener('change', function (ev) { if (ev.target.type === 'radio') { dirty = true; count(); } });
    document.querySelectorAll('[data-all]').forEach(function (button) {
        button.addEventListener('click', function () {
            visible().forEach(function (r) { set(r, button.dataset.all); });
            SS.toast('Everyone in the list is set to ' + button.dataset.all.toLowerCase() + '. Save to keep it.', 'info');
        });
    });

    table.addEventListener('keydown', function (ev) {
        var row = ev.target.closest('tr[data-name]');
        if (!row || ev.ctrlKey || ev.metaKey || ev.altKey) { return; }
        var key = ev.key.toLowerCase();
        if (key === 'arrowdown' || key === 'j') { ev.preventDefault(); step(row, 1); }
        else if (key === 'arrowup' || key === 'k') { ev.preventDefault(); step(row, -1); }
        else if (key === 'p' || key === 'l' || key === 'a') {
            ev.preventDefault();
            set(row, { p: 'Present', l: 'Late', a: 'Absent' }[key]);
            step(row, 1);
        }
    });
    table.addEventListener('click', function (ev) {
        var row = ev.target.closest('tr[data-name]');
        if (row && !ev.target.closest('label, input')) { focusRow(row); }
    });

    var find = document.getElementById('find');
    if (find) {
        find.addEventListener('input', function () {
            var q = find.value.trim().toLowerCase();
            rows.forEach(function (r) { r.hidden = q !== '' && r.dataset.name.indexOf(q) === -1; });
        });
        find.addEventListener('keydown', function (ev) { if (ev.key === 'ArrowDown' || ev.key === 'Enter') { ev.preventDefault(); focusRow(visible()[0]); } });
    }

    document.addEventListener('keydown', function (ev) {
        if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 's') { ev.preventDefault(); dirty = false; form.requestSubmit ? form.requestSubmit() : form.submit(); }
    });
    form.addEventListener('submit', function () { dirty = false; });
    window.addEventListener('beforeunload', function (ev) { if (dirty) { ev.preventDefault(); ev.returnValue = ''; } });
    count();
})();
