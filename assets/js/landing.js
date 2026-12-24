// Landing page: animated background, sticky navigation, role preview tabs and reveal on scroll.
// Everything degrades safely: with no JavaScript or reduced motion the page is fully visible and static.
(function () {
    'use strict';
    var doc = document, root = doc.documentElement;
    var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // ------------------------------------------------------------ theme (same key as the portal)
    var themeBtn = doc.getElementById('lpTheme');
    function paintTheme() {
        var dark = root.getAttribute('data-bs-theme') !== 'light';
        themeBtn.innerHTML = '<i class="bi ' + (dark ? 'bi-sun' : 'bi-moon-stars') + '"></i>';
        themeBtn.setAttribute('aria-label', dark ? 'Switch to light theme' : 'Switch to dark theme');
    }
    themeBtn.addEventListener('click', function () {
        var next = root.getAttribute('data-bs-theme') === 'light' ? 'dark' : 'light';
        root.setAttribute('data-bs-theme', next);
        try { localStorage.setItem('ss-theme', next); } catch (e) { /* private mode */ }
        paintTheme();
    });
    paintTheme();

    // ------------------------------------------------------------ navigation background after scrolling
    var nav = doc.getElementById('lpNav');
    function onScroll() { nav.classList.toggle('stuck', window.scrollY > 12); }
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();

    // ------------------------------------------------------------ reveal on scroll
    var items = doc.querySelectorAll('.reveal');
    function showAll() { items.forEach(function (el) { el.classList.add('in'); }); }
    if (calm || !('IntersectionObserver' in window)) {
        showAll();
    } else {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); } });
        }, { rootMargin: '0px 0px -6% 0px' });
        items.forEach(function (el) { io.observe(el); });
        // Safety net: nothing may stay hidden if the observer never fires (background tab, print).
        setTimeout(function () { items.forEach(function (el) { if (el.getBoundingClientRect().top < window.innerHeight * 1.2) { el.classList.add('in'); } }); }, 1200);
        setTimeout(showAll, 4000);
        window.addEventListener('beforeprint', showAll);
    }

    // ------------------------------------------------------------ role preview tabs
    var urls = { admin: 'studentsathi / admin_dashboard.php', faculty: 'studentsathi / faculty_attendance.php', student: 'studentsathi / student_dashboard.php' };
    var tabs = doc.querySelectorAll('.role-tabs [data-pane]'), auto = null, touched = false;
    function show(name) {
        tabs.forEach(function (t) {
            var on = t.dataset.pane === name;
            t.classList.toggle('active', on);
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            var pane = doc.getElementById('pane-' + t.dataset.pane);
            pane.classList.toggle('active', on);
            pane.hidden = !on;
        });
        doc.getElementById('winUrl').textContent = urls[name];
    }
    tabs.forEach(function (t, i) {
        t.addEventListener('click', function () { touched = true; clearInterval(auto); show(t.dataset.pane); });
        t.addEventListener('keydown', function (ev) {
            if (ev.key !== 'ArrowRight' && ev.key !== 'ArrowLeft') { return; }
            var next = tabs[(i + (ev.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length];
            next.focus(); next.click();
        });
    });
    if (!calm) {
        // Rotates through the three portals until the visitor picks one or touches the preview.
        var order = ['admin', 'faculty', 'student'], at = 0;
        auto = setInterval(function () { if (!touched && !doc.hidden) { at = (at + 1) % 3; show(order[at]); } }, 5200);
        doc.getElementById('lpWindow').addEventListener('pointerdown', function () { touched = true; clearInterval(auto); });
    }

    // Faculty mock: the attendance buttons work and the counters follow.
    var sheet = doc.getElementById('mockSheet');
    function count() {
        var n = { Present: 0, Late: 0, Absent: 0 };
        sheet.querySelectorAll('input:checked').forEach(function (r) { n[r.value]++; });
        doc.getElementById('mP').textContent = n.Present; doc.getElementById('mL').textContent = n.Late; doc.getElementById('mA').textContent = n.Absent;
    }
    sheet.addEventListener('change', count);
    count();

    // Student mock: a fixed sample pattern for the heat map (not random, so it looks the same on every visit).
    var heat = doc.getElementById('mockHeat'), pattern = 'ppppp pplpp ppppp pappp ppppp plppp ppppa ppppp ppppp lpppp ppapp ppppp ppppp pplpp ppppp ppppl apppp ppppp ppppp plppp ppppp pappp'.replace(/ /g, '');
    heat.innerHTML = pattern.split('').map(function (c) { return '<i class="' + c + '"></i>'; }).join('');

    // ------------------------------------------------------------ feature tiles: glow follows the pointer
    doc.querySelectorAll('.tile').forEach(function (tile) {
        tile.addEventListener('pointermove', function (ev) {
            var r = tile.getBoundingClientRect();
            tile.style.setProperty('--mx', (ev.clientX - r.left) + 'px');
            tile.style.setProperty('--my', (ev.clientY - r.top) + 'px');
        });
    });

    // Command palette tile: types a sample query.
    var typed = doc.getElementById('typeDemo'), words = ['web programming', 'add student', 'attendance', 'report card'];
    if (calm) {
        typed.textContent = words[0];
    } else {
        var w = 0, n = 0, dir = 1;
        (function type() {
            typed.textContent = words[w].slice(0, n);
            if (dir === 1 && n === words[w].length) { dir = -1; return setTimeout(type, 1500); }
            if (dir === -1 && n === 0) { dir = 1; w = (w + 1) % words.length; return setTimeout(type, 350); }
            n += dir;
            setTimeout(type, dir === 1 ? 85 : 35);
        })();
    }

    // ------------------------------------------------------------ preview window: slight tilt that settles while scrolling
    var win = doc.getElementById('lpWindow');
    if (!calm && window.innerWidth > 900) {
        var tilt = function () {
            var r = win.getBoundingClientRect();
            var t = Math.max(0, Math.min(1, (r.top - window.innerHeight * .25) / (window.innerHeight * .6)));
            win.style.transform = 'rotateX(' + (t * 9).toFixed(2) + 'deg) scale(' + (1 - t * .03).toFixed(3) + ')';
        };
        window.addEventListener('scroll', tilt, { passive: true });
        tilt();
    }

    // ------------------------------------------------------------ background: slow drifting points joined by faint lines
    var canvas = doc.getElementById('lpCanvas');
    if (!canvas || calm || !canvas.getContext) { return; }
    var ctx = canvas.getContext('2d'), W = 0, H = 0, dots = [], ratio = Math.min(2, window.devicePixelRatio || 1), running = true, pointer = null;
    function size() {
        var r = canvas.getBoundingClientRect();
        W = r.width; H = r.height;
        canvas.width = W * ratio; canvas.height = H * ratio;
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
        var want = Math.round(Math.min(70, W * H / 21000));
        dots = [];
        for (var i = 0; i < want; i++) {
            dots.push({ x: Math.random() * W, y: Math.random() * H, vx: (Math.random() - .5) * .22, vy: (Math.random() - .5) * .22, r: Math.random() * 1.3 + .5 });
        }
    }
    function frame() {
        if (!running) { return; }
        ctx.clearRect(0, 0, W, H);
        var light = root.getAttribute('data-bs-theme') === 'light';
        var rgb = light ? '70, 76, 200' : '160, 166, 255';
        for (var i = 0; i < dots.length; i++) {
            var d = dots[i];
            d.x += d.vx; d.y += d.vy;
            if (d.x < 0 || d.x > W) { d.vx = -d.vx; }
            if (d.y < 0 || d.y > H) { d.vy = -d.vy; }
            var fade = 1 - d.y / H;                                  // fades out towards the bottom
            ctx.fillStyle = 'rgba(' + rgb + ',' + (.5 * fade).toFixed(3) + ')';
            ctx.beginPath(); ctx.arc(d.x, d.y, d.r, 0, 6.283); ctx.fill();
            for (var j = i + 1; j < dots.length; j++) {
                var e = dots[j], dx = d.x - e.x, dy = d.y - e.y, dist = dx * dx + dy * dy;
                if (dist < 15000) {
                    ctx.strokeStyle = 'rgba(' + rgb + ',' + ((1 - dist / 15000) * .16 * fade).toFixed(3) + ')';
                    ctx.lineWidth = 1;
                    ctx.beginPath(); ctx.moveTo(d.x, d.y); ctx.lineTo(e.x, e.y); ctx.stroke();
                }
            }
            if (pointer) {
                var px = d.x - pointer.x, py = d.y - pointer.y, pd = px * px + py * py;
                if (pd < 26000) {
                    ctx.strokeStyle = 'rgba(' + rgb + ',' + ((1 - pd / 26000) * .3).toFixed(3) + ')';
                    ctx.beginPath(); ctx.moveTo(d.x, d.y); ctx.lineTo(pointer.x, pointer.y); ctx.stroke();
                }
            }
        }
        requestAnimationFrame(frame);
    }
    size();
    window.addEventListener('resize', size);
    doc.querySelector('.lp-hero').addEventListener('pointermove', function (ev) { var r = canvas.getBoundingClientRect(); pointer = { x: ev.clientX - r.left, y: ev.clientY - r.top }; });
    doc.querySelector('.lp-hero').addEventListener('pointerleave', function () { pointer = null; });
    // The animation stops while the hero is off screen or the tab is hidden.
    if ('IntersectionObserver' in window) {
        new IntersectionObserver(function (en) { var on = en[0].isIntersecting; if (on && !running) { running = true; frame(); } else if (!on) { running = false; } }).observe(canvas);
    }
    doc.addEventListener('visibilitychange', function () { if (doc.hidden) { running = false; } else if (!running) { running = true; frame(); } });
    frame();
})();
