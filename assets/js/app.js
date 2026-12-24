/**
 * StudentSathi front-end, plain JavaScript (no framework).
 *
 *   theme toggle (remembered)      toasts and confirm dialogs
 *   sidebar: collapse and drawer   command palette (Ctrl+K)
 *   tables: search, sort, filter,  notification centre
 *   pagination without reloads     password strength, countdowns
 */
(function () {
    'use strict';

    var doc = document, root = doc.documentElement, body = doc.body;
    var SS = window.SS = window.SS || {};
    var store = {
        get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
        set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) { /* private mode */ } }
    };

    SS.esc = function (s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    };
    SS.debounce = function (fn, ms) {
        var t;
        return function () { var a = arguments, me = this; clearTimeout(t); t = setTimeout(function () { fn.apply(me, a); }, ms); };
    };
    SS.initials = function (name) {
        var p = String(name || '?').replace(/^(Dr|Prof|Mr|Ms|Mrs)\.?\s+/i, '').trim().split(/\s+/);
        return ((p[0] || '?')[0] + (p.length > 1 ? p[p.length - 1][0] : '')).toUpperCase();
    };
    SS.hue = function (name) {
        var h = 0, s = String(name || '');
        for (var i = 0; i < s.length; i++) { h = (h * 31 + s.charCodeAt(i)) % 360; }
        return h;
    };
    SS.avatar = function (name, size) {
        return '<span class="avatar ' + (size || '') + '" style="--h:' + SS.hue(name) + '" aria-hidden="true">' + SS.esc(SS.initials(name)) + '</span>';
    };

    // ------------------------------------------------------------ toasts
    var stack;
    SS.toast = function (message, type, ms) {
        if (!stack) {
            stack = doc.createElement('div');
            stack.className = 'toast-stack';
            stack.setAttribute('aria-live', 'polite');
            body.appendChild(stack);
        }
        type = type === 'error' || type === 'info' ? type : 'success';
        var icon = { success: 'bi-check-circle-fill', error: 'bi-exclamation-octagon-fill', info: 'bi-info-circle-fill' }[type];
        var t = doc.createElement('div');
        t.className = 'toastx ' + type;
        t.setAttribute('role', type === 'error' ? 'alert' : 'status');
        t.innerHTML = '<i class="bi ' + icon + '"></i><div class="body"></div><button type="button" aria-label="Dismiss">&times;</button>';
        t.querySelector('.body').innerHTML = message;       // callers pass escaped text
        stack.appendChild(t);
        function close() { t.classList.add('out'); setTimeout(function () { t.remove(); }, 220); }
        t.querySelector('button').addEventListener('click', close);
        if (ms !== 0) { setTimeout(close, ms || (type === 'error' ? 7000 : 4500)); }
        return t;
    };

    // Server-side flash messages arrive as hidden banners and are shown as toasts.
    doc.querySelectorAll('.flash-inline').forEach(function (f) {
        SS.toast(f.querySelector('.msg').innerHTML, f.dataset.type, f.dataset.sticky ? 0 : undefined);
    });

    // ------------------------------------------------------------ fetch helper
    SS.json = function (url, options) {
        return fetch(url, Object.assign({ credentials: 'same-origin', headers: { 'Accept': 'application/json' } }, options || {}))
            .then(function (res) {
                return res.json().catch(function () { return { ok: false, error: 'The server sent an unexpected reply.' }; })
                    .then(function (data) {
                        if (res.status === 401) { location.href = 'login.php?expired=1'; }
                        if (!res.ok) { throw new Error(data.error || 'Request failed (' + res.status + ').'); }
                        return data;
                    });
            });
    };
    SS.post = function (url, data) {
        var fd = data instanceof FormData ? data : new FormData();
        if (!(data instanceof FormData)) { Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); }); }
        return SS.json(url, { method: 'POST', body: fd });
    };

    // ------------------------------------------------------------ theme
    function setTheme(t) {
        root.setAttribute('data-bs-theme', t);
        store.set('ss-theme', t);
        doc.querySelectorAll('.theme-toggle').forEach(function (b) {
            b.setAttribute('aria-label', t === 'dark' ? 'Switch to light theme' : 'Switch to dark theme');
            b.setAttribute('aria-pressed', t === 'light');
        });
    }
    SS.toggleTheme = function () { setTheme(root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark'); };
    setTheme(root.getAttribute('data-bs-theme') || 'dark');
    doc.addEventListener('click', function (ev) {
        if (ev.target.closest('.theme-toggle')) { SS.toggleTheme(); }
    });

    // ------------------------------------------------------------ sidebar
    var sidebar = doc.getElementById('sidebar');
    if (sidebar) {
        var backdrop = doc.createElement('div');
        backdrop.className = 'nav-backdrop';
        body.appendChild(backdrop);
        var toggle = doc.querySelector('.nav-toggle');
        var lastFocus = null;
        var setOpen = function (open) {
            body.classList.toggle('nav-open', open);
            if (toggle) { toggle.setAttribute('aria-expanded', open ? 'true' : 'false'); }
            if (open) { lastFocus = doc.activeElement; var first = sidebar.querySelector('a'); if (first) { first.focus(); } }
            else if (lastFocus) { lastFocus.focus(); lastFocus = null; }
        };
        if (toggle) { toggle.addEventListener('click', function () { setOpen(!body.classList.contains('nav-open')); }); }
        backdrop.addEventListener('click', function () { setOpen(false); });
        doc.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && body.classList.contains('nav-open')) { setOpen(false); } });
        window.addEventListener('resize', function () { if (window.innerWidth >= 992 && body.classList.contains('nav-open')) { setOpen(false); } });

        var collapse = doc.querySelector('.sb-collapse');
        var setMin = function (min) {
            body.classList.toggle('sb-min', min);
            store.set('ss-sidebar', min ? 'min' : 'full');
            if (collapse) { collapse.setAttribute('aria-pressed', min ? 'true' : 'false'); }
            sidebar.querySelectorAll('.sb-link').forEach(function (a) {
                if (min) { a.setAttribute('title', a.textContent.trim()); } else { a.removeAttribute('title'); }
            });
        };
        if (collapse) { collapse.addEventListener('click', function () { setMin(!body.classList.contains('sb-min')); }); }
        if (store.get('ss-sidebar') === 'min') { setMin(true); }
    }

    // ------------------------------------------------------------ confirm dialog (replaces window.confirm)
    SS.confirm = function (text, okLabel, danger) {
        return new Promise(function (resolve) {
            if (!window.bootstrap) { resolve(window.confirm(text)); return; }
            var el = doc.createElement('div');
            el.className = 'modal fade';
            el.tabIndex = -1;
            el.innerHTML = '<div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content"><div class="modal-body">'
                + '<h2 class="h6 mb-2">Please confirm</h2><p class="text-2 mb-3" style="font-size:.88rem"></p>'
                + '<div class="d-flex justify-content-end gap-2"><button type="button" class="btn btn-ghost btn-sm" data-bs-dismiss="modal">Cancel</button>'
                + '<button type="button" class="btn btn-sm ' + (danger === false ? 'btn-primary' : 'btn-danger') + '" data-ok></button></div></div></div></div>';
            el.querySelector('p').textContent = text;
            el.querySelector('[data-ok]').textContent = okLabel || 'Confirm';
            body.appendChild(el);
            var modal = new bootstrap.Modal(el), answer = false;
            el.querySelector('[data-ok]').addEventListener('click', function () { answer = true; modal.hide(); });
            el.addEventListener('shown.bs.modal', function () { el.querySelector('[data-ok]').focus(); });
            el.addEventListener('hidden.bs.modal', function () { modal.dispose(); el.remove(); resolve(answer); });
            modal.show();
        });
    };
    doc.addEventListener('submit', function (ev) {
        var form = ev.target;
        if (!form.dataset || !form.dataset.confirm || form.dataset.confirmed) { return; }
        ev.preventDefault();
        SS.confirm(form.dataset.confirm, form.dataset.confirmOk || 'Delete').then(function (yes) {
            if (yes) { form.dataset.confirmed = '1'; if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); } }
        });
    });

    // ------------------------------------------------------------ phone layout for marked tables
    function labelCells(table) {
        var heads = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
        table.querySelectorAll('tbody tr').forEach(function (tr) {
            Array.prototype.forEach.call(tr.children, function (td, i) {
                if (!td.hasAttribute('data-label') && heads[i]) { td.setAttribute('data-label', heads[i]); }
            });
        });
    }
    SS.labelCells = labelCells;
    doc.querySelectorAll('table.table-stack').forEach(labelCells);

    // ------------------------------------------------------------ client-side tables
    // <div data-table data-page-size="10"> with [data-table-search], [data-table-filter="colIndex"], th[data-sort="text|num"].
    function initTable(wrap) {
        var table = wrap.querySelector('table');
        if (!table || !table.tBodies[0]) { return; }
        var tbody = table.tBodies[0];
        var all = Array.prototype.filter.call(tbody.rows, function (r) { return !r.classList.contains('empty-row'); });
        var search = wrap.querySelector('[data-table-search]');
        var filters = wrap.querySelectorAll('[data-table-filter]');
        var size = parseInt(wrap.dataset.pageSize || body.dataset.rows || '10', 10);
        var page = 1, sortCol = -1, sortDir = 1, sortType = 'text';
        var colCount = table.tHead ? table.tHead.rows[0].cells.length : 1;

        var foot = doc.createElement('div');
        foot.className = 'table-foot';
        foot.innerHTML = '<span class="info" aria-live="polite"></span><div class="pager" role="navigation" aria-label="Table pages"></div>';
        (table.closest('.table-responsive') || table).after(foot);
        var none = doc.createElement('tr');
        none.className = 'empty-row';
        none.innerHTML = '<td colspan="' + colCount + '"><div class="empty"><i class="bi bi-search"></i><b>No matching rows</b><p>Try a different search or clear the filters.</p></div></td>';

        function val(row, i) {
            var c = row.cells[i];
            return c ? (c.dataset.v !== undefined ? c.dataset.v : c.textContent.trim()) : '';
        }
        function render() {
            var term = search ? search.value.trim().toLowerCase() : '';
            var rows = all.filter(function (r) {
                if (term && r.textContent.toLowerCase().indexOf(term) === -1) { return false; }
                for (var i = 0; i < filters.length; i++) {
                    var f = filters[i];
                    if (f.value !== '' && val(r, +f.dataset.tableFilter) !== f.value && r.cells[+f.dataset.tableFilter].textContent.trim() !== f.value) { return false; }
                }
                return true;
            });
            if (sortCol >= 0) {
                rows.sort(function (a, b) {
                    var x = val(a, sortCol), y = val(b, sortCol);
                    if (sortType === 'num') { return ((parseFloat(x) || 0) - (parseFloat(y) || 0)) * sortDir; }
                    return x.localeCompare(y, undefined, { numeric: true, sensitivity: 'base' }) * sortDir;
                });
            }
            var pages = Math.max(1, Math.ceil(rows.length / size));
            page = Math.min(page, pages);
            var start = (page - 1) * size, shown = rows.slice(start, start + size);
            all.forEach(function (r) { if (r.parentNode) { tbody.removeChild(r); } });
            if (none.parentNode) { tbody.removeChild(none); }
            shown.forEach(function (r) { tbody.appendChild(r); });
            if (!shown.length && all.length) { tbody.appendChild(none); }
            foot.style.display = all.length ? '' : 'none';
            foot.querySelector('.info').textContent = rows.length ? 'Showing ' + (start + 1) + ' to ' + (start + shown.length) + ' of ' + rows.length
                + (rows.length !== all.length ? ' (filtered from ' + all.length + ')' : '') : 'No rows match';
            foot.querySelector('.pager').innerHTML = SS.pagerHtml(page, pages);
        }
        foot.addEventListener('click', function (ev) {
            var b = ev.target.closest('button[data-page]');
            if (b && !b.disabled) { page = +b.dataset.page; render(); }
        });
        if (search) { search.addEventListener('input', SS.debounce(function () { page = 1; render(); }, 120)); }
        filters.forEach(function (f) { f.addEventListener('change', function () { page = 1; render(); }); });
        table.querySelectorAll('th[data-sort]').forEach(function (th) {
            th.tabIndex = 0;
            th.setAttribute('role', 'columnheader');
            function sort() {
                var i = th.cellIndex;
                sortDir = sortCol === i ? -sortDir : 1;
                sortCol = i;
                sortType = th.dataset.sort;
                table.querySelectorAll('th[data-sort]').forEach(function (o) { o.removeAttribute('aria-sort'); });
                th.setAttribute('aria-sort', sortDir === 1 ? 'ascending' : 'descending');
                render();
            }
            th.addEventListener('click', sort);
            th.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); sort(); } });
        });
        render();
    }
    SS.pagerHtml = function (page, pages) {
        if (pages <= 1) { return ''; }
        var html = '<button type="button" data-page="' + (page - 1) + '"' + (page === 1 ? ' disabled' : '') + ' aria-label="Previous page">&lsaquo;</button>';
        var from = Math.max(1, Math.min(page - 2, pages - 4)), to = Math.min(pages, from + 4);
        for (var p = from; p <= to; p++) {
            html += '<button type="button" data-page="' + p + '"' + (p === page ? ' class="active" aria-current="page"' : '') + '>' + p + '</button>';
        }
        return html + '<button type="button" data-page="' + (page + 1) + '"' + (page === pages ? ' disabled' : '') + ' aria-label="Next page">&rsaquo;</button>';
    };
    doc.querySelectorAll('[data-table]').forEach(initTable);

    // ------------------------------------------------------------ command palette
    var NAV = window.SS_NAV || [];
    if (NAV.length) {
        var back = doc.createElement('div');
        back.className = 'cmdk-back';
        back.innerHTML = '<div class="cmdk" role="dialog" aria-modal="true" aria-label="Command palette">'
            + '<div class="cmdk-input"><i class="bi bi-search"></i><input type="text" placeholder="Search pages, people, courses, assignments" aria-label="Search" autocomplete="off" spellcheck="false" role="combobox" aria-expanded="true" aria-controls="cmdk-list"><kbd>Esc</kbd></div>'
            + '<div class="cmdk-list" id="cmdk-list" role="listbox"></div>'
            + '<div class="cmdk-foot"><span><kbd>&uarr;</kbd> <kbd>&darr;</kbd> move</span><span><kbd>Enter</kbd> open</span><span><kbd>Ctrl</kbd> <kbd>K</kbd> toggle</span></div></div>';
        body.appendChild(back);
        var input = back.querySelector('input'), list = back.querySelector('.cmdk-list');
        var items = [], sel = 0, remote = [], lastQ = '', opener = null, seq = 0;

        var draw = function () {
            var q = input.value.trim().toLowerCase();
            var local = NAV.filter(function (n) { return !q || (n.label + ' ' + (n.keys || '')).toLowerCase().indexOf(q) !== -1; });
            items = local.concat(q.length >= 2 ? remote : []);
            if (!items.length) {
                list.innerHTML = '<div class="cmdk-empty">' + (q.length >= 2 && lastQ !== q ? 'Searching…' : 'Nothing found for “' + SS.esc(input.value) + '”.') + '</div>';
                return;
            }
            sel = Math.min(sel, items.length - 1);
            var html = '', group = '';
            items.forEach(function (it, i) {
                if (it.group !== group) { group = it.group; html += '<div class="cmdk-group">' + SS.esc(group) + '</div>'; }
                html += '<div class="cmdk-item' + (i === sel ? ' sel' : '') + '" role="option" id="cmdk-' + i + '" aria-selected="' + (i === sel) + '" data-i="' + i + '">'
                      + '<i class="bi ' + SS.esc(it.icon || 'bi-arrow-right') + '"></i><div class="grow"><span class="truncate d-block">' + SS.esc(it.label) + '</span>'
                      + (it.sub ? '<small class="truncate">' + SS.esc(it.sub) + '</small>' : '') + '</div>'
                      + (it.hint ? '<span class="hint">' + SS.esc(it.hint) + '</span>' : '') + '</div>';
            });
            if (q.length >= 2 && lastQ !== q) { html += '<div class="cmdk-group">Searching records…</div><div class="px-2 pb-2"><span class="skeleton" style="height:34px"></span></div>'; }
            list.innerHTML = html;
            input.setAttribute('aria-activedescendant', 'cmdk-' + sel);
            var cur = list.querySelector('.sel');
            if (cur) { cur.scrollIntoView({ block: 'nearest' }); }
        };
        var lookup = SS.debounce(function () {
            var q = input.value.trim().toLowerCase();
            if (q.length < 2) { remote = []; lastQ = q; draw(); return; }
            var mine = ++seq;
            SS.json('api/search.php?q=' + encodeURIComponent(q)).then(function (d) {
                if (mine !== seq) { return; }
                remote = d.results || [];
                lastQ = q;
                draw();
            }).catch(function () { lastQ = q; remote = []; draw(); });
        }, 180);
        var run = function (it) {
            if (!it) { return; }
            if (it.action === 'theme') { SS.toggleTheme(); close(); return; }
            location.href = it.href;
        };
        var open = function () {
            opener = doc.activeElement;
            back.classList.add('open');
            input.value = ''; remote = []; sel = 0; lastQ = '';
            draw();
            input.focus();
        };
        var close = function () {
            back.classList.remove('open');
            if (opener && opener.focus) { opener.focus(); }
        };
        SS.palette = { open: open, close: close };
        input.addEventListener('input', function () { sel = 0; draw(); lookup(); });
        input.addEventListener('keydown', function (ev) {
            if (ev.key === 'ArrowDown') { ev.preventDefault(); sel = (sel + 1) % Math.max(1, items.length); draw(); }
            else if (ev.key === 'ArrowUp') { ev.preventDefault(); sel = (sel - 1 + items.length) % Math.max(1, items.length); draw(); }
            else if (ev.key === 'Enter') { ev.preventDefault(); run(items[sel]); }
            else if (ev.key === 'Tab') { ev.preventDefault(); }
        });
        list.addEventListener('click', function (ev) { var it = ev.target.closest('.cmdk-item'); if (it) { run(items[+it.dataset.i]); } });
        list.addEventListener('mousemove', function (ev) {
            var it = ev.target.closest('.cmdk-item');
            if (it && +it.dataset.i !== sel) { sel = +it.dataset.i; list.querySelectorAll('.cmdk-item').forEach(function (n) { n.classList.toggle('sel', n === it); }); }
        });
        back.addEventListener('mousedown', function (ev) { if (ev.target === back) { close(); } });
        doc.addEventListener('keydown', function (ev) {
            if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') { ev.preventDefault(); back.classList.contains('open') ? close() : open(); }
            else if (ev.key === 'Escape' && back.classList.contains('open')) { close(); }
            else if (ev.key === '/' && !back.classList.contains('open') && !/^(INPUT|TEXTAREA|SELECT)$/.test(ev.target.tagName) && !ev.target.isContentEditable) { ev.preventDefault(); open(); }
        });
        doc.querySelectorAll('[data-open-palette]').forEach(function (b) { b.addEventListener('click', open); });
    }

    // ------------------------------------------------------------ notification centre (bell)
    var bell = doc.getElementById('notifBell');
    if (bell) {
        var menu = doc.getElementById('notifList'), dot = bell.querySelector('.dot');
        var icons = { assignment: 'bi-journal-plus', grade: 'bi-award', attendance: 'bi-calendar-x', message: 'bi-chat-dots', submission: 'bi-inbox', system: 'bi-shield-exclamation' };
        var setCount = function (n) {
            if (dot) { dot.textContent = n > 9 ? '9+' : n; dot.hidden = !n; }
            bell.setAttribute('aria-label', 'Notifications' + (n ? ', ' + n + ' unread' : ''));
            doc.querySelectorAll('[data-notif-count]').forEach(function (c) { c.textContent = n; c.hidden = !n; });
        };
        SS.notifHtml = function (n) {
            return '<a class="notif' + (n.is_read ? '' : ' unread') + '" href="notifications.php?open=' + n.id + '"><span class="ico ' + SS.esc(n.type) + '"><i class="bi ' + (icons[n.type] || 'bi-bell') + '"></i></span>'
                 + '<span class="min-w-0"><b>' + SS.esc(n.title) + '</b><p>' + SS.esc(n.body) + '</p><time>' + SS.esc(n.ago) + '</time></span></a>';
        };
        bell.addEventListener('show.bs.dropdown', function () {
            menu.innerHTML = '<div class="p-3"><span class="skeleton mb-2" style="height:38px"></span><span class="skeleton mb-2" style="height:38px"></span><span class="skeleton" style="height:38px"></span></div>';
            SS.json('api/notifications.php?limit=8').then(function (d) {
                setCount(d.unread);
                menu.innerHTML = d.items.length ? d.items.map(SS.notifHtml).join('')
                    : '<div class="empty"><i class="bi bi-bell"></i><b>You are all caught up</b><p>New assignments, marks and messages will show here.</p></div>';
            }).catch(function (e) { menu.innerHTML = '<div class="empty"><b>Could not load notifications</b><p>' + SS.esc(e.message) + '</p></div>'; });
        });
        var readAll = doc.getElementById('notifReadAll');
        if (readAll) {
            readAll.addEventListener('click', function (ev) {
                ev.stopPropagation();
                SS.post('api/notifications.php', { do: 'read_all' }).then(function () {
                    setCount(0);
                    doc.querySelectorAll('.notif.unread').forEach(function (n) { n.classList.remove('unread'); });
                    SS.toast('All notifications marked as read.');
                }).catch(function (e) { SS.toast(SS.esc(e.message), 'error'); });
            });
        }
    }

    // ------------------------------------------------------------ password fields
    doc.querySelectorAll('.peek').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = btn.parentNode.querySelector('input');
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.setAttribute('aria-pressed', show);
            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            btn.innerHTML = '<i class="bi ' + (show ? 'bi-eye-slash' : 'bi-eye') + '"></i>';
        });
    });
    doc.querySelectorAll('input[data-strength]').forEach(function (input) {
        var box = doc.querySelector(input.dataset.strength);
        if (!box) { return; }
        var bar = box.querySelector('.strength'), label = box.querySelector('.strength-label');
        var names = ['', 'Weak', 'Fair', 'Good', 'Strong'];
        function check() {
            var v = input.value;
            var rules = { len: v.length >= 8, letter: /[A-Za-z]/.test(v), digit: /[0-9]/.test(v), mix: /[A-Z]/.test(v) && /[a-z]/.test(v) && /[^A-Za-z0-9]/.test(v) || v.length >= 14 };
            var score = v ? Math.max(1, (rules.len ? 1 : 0) + (rules.letter && rules.digit ? 1 : 0) + (rules.mix ? 1 : 0) + (v.length >= 12 ? 1 : 0)) : 0;
            if (!rules.len || !rules.letter || !rules.digit) { score = Math.min(score, 1); }
            bar.dataset.score = score;
            if (label) { label.textContent = names[score]; }
            box.querySelectorAll('[data-rule]').forEach(function (li) { li.classList.toggle('ok', !!rules[li.dataset.rule]); });
        }
        input.addEventListener('input', check);
        check();
    });

    // ------------------------------------------------------------ countdowns to a deadline
    var counters = doc.querySelectorAll('[data-countdown]');
    function tick() {
        var now = Date.now();
        counters.forEach(function (el) {
            var ms = new Date(el.dataset.countdown).getTime() - now;
            el.classList.toggle('soon', ms > 0 && ms < 72 * 3600e3);
            el.classList.toggle('due', ms > 0 && ms < 24 * 3600e3);
            if (ms <= 0) { el.textContent = 'Closed'; return; }
            var d = Math.floor(ms / 864e5), h = Math.floor(ms % 864e5 / 36e5), m = Math.floor(ms % 36e5 / 6e4);
            el.textContent = d > 0 ? d + 'd ' + h + 'h left' : h > 0 ? h + 'h ' + m + 'm left' : m + 'm left';
        });
    }
    if (counters.length) { tick(); setInterval(tick, 30000); }

    // ------------------------------------------------------------ small conveniences
    // Open a modal straight from a link such as admin_mstudents.php?new=1
    doc.querySelectorAll('[data-auto-open]').forEach(function (auto) {
        var key = auto.dataset.autoOpen || 'new';
        if (window.bootstrap && new RegExp('[?&]' + key + '=1').test(location.search)) { new bootstrap.Modal(auto).show(); }
    });

    // Tooltips for heat-map cells and anything else carrying data-tip.
    var tipEl;
    doc.addEventListener('mouseover', function (ev) {
        var t = ev.target.closest && ev.target.closest('[data-tip]');
        if (!t) { if (tipEl) { tipEl.style.opacity = 0; } return; }
        if (!tipEl) { tipEl = doc.createElement('div'); tipEl.className = 'chart-tip'; tipEl.style.position = 'fixed'; tipEl.style.zIndex = 3000; body.appendChild(tipEl); }
        var r = t.getBoundingClientRect();
        tipEl.textContent = t.dataset.tip;
        tipEl.style.left = Math.max(70, Math.min(window.innerWidth - 70, r.left + r.width / 2)) + 'px';
        tipEl.style.top = r.top + 'px';
        tipEl.style.opacity = 1;
    });
})();
