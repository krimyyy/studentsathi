/**
 * Small SVG chart helpers written for this project (no chart library).
 * Colours come from the CSS tokens, so charts follow the dark and light themes.
 *
 *   SSChart.line(el,  { labels, series: [{ name, data, color }], max, suffix })
 *   SSChart.bars(el,  { labels, series: [{ name, data, color }], max, suffix, stacked })
 *   SSChart.hbars(el, { items: [{ label, value, color, note }], max, suffix })
 *   SSChart.donut(el, { items: [{ label, value, color }], centre, caption })
 *   SSChart.spark(el, data, color)
 */
(function () {
    'use strict';

    var COLORS = ['var(--accent)', 'var(--ok)', 'var(--warn)', 'var(--bad)', 'var(--info)', 'var(--accent-2)'];
    var uid = 0;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function niceMax(v) {
        if (v <= 0) { return 1; }
        var pow = Math.pow(10, Math.floor(Math.log10(v)));
        var n = v / pow;
        return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * pow;
    }

    /** Draw now and again whenever the container changes width. */
    function mount(el, draw) {
        if (!el) { return; }
        if (el._ro) { el._ro.disconnect(); }
        var last = 0;
        function run() {
            var w = Math.max(260, Math.round(el.clientWidth || 600));
            if (w === last) { return; }
            last = w;
            draw(w);
        }
        run();
        if (window.ResizeObserver) {
            el._ro = new ResizeObserver(run);
            el._ro.observe(el);
        }
    }

    function tip(el) {
        var t = el.querySelector('.chart-tip');
        if (!t) {
            t = document.createElement('div');
            t.className = 'chart-tip';
            el.appendChild(t);
        }
        return {
            show: function (html, x, y) {
                t.innerHTML = html;
                t.style.left = Math.max(60, Math.min(el.clientWidth - 60, x)) + 'px';
                t.style.top = y + 'px';
                t.style.opacity = 1;
            },
            hide: function () { t.style.opacity = 0; }
        };
    }

    function empty(el, text) {
        el.innerHTML = '<div class="empty"><i class="bi bi-bar-chart"></i><b>No data yet</b><p>' + esc(text || 'Nothing to plot for this selection.') + '</p></div>';
    }

    function axis(w, h, pad, max, suffix, steps) {
        var out = '';
        for (var i = 0; i <= steps; i++) {
            var y = pad.t + (h - pad.t - pad.b) * (1 - i / steps);
            var v = max * i / steps;
            out += '<line class="grid" x1="' + pad.l + '" x2="' + (w - pad.r) + '" y1="' + y + '" y2="' + y + '"' + (i === 0 ? '' : ' stroke-dasharray="3 4"') + '/>';
            out += '<text x="' + (pad.l - 8) + '" y="' + (y + 4) + '" text-anchor="end">' + (Math.round(v * 10) / 10) + (suffix || '') + '</text>';
        }
        return out;
    }

    function line(el, o) {
        var labels = o.labels || [], series = o.series || [];
        var has = series.some(function (s) { return s.data.some(function (v) { return v != null; }); });
        if (!labels.length || !has) { return empty(el, o.empty); }
        var id = 'ssc' + (++uid);
        mount(el, function (w) {
            var h = o.height || 260, pad = { l: 40, r: 14, t: 14, b: 28 };
            var all = [];
            series.forEach(function (s) { s.data.forEach(function (v) { if (v != null) { all.push(v); } }); });
            var max = o.max || niceMax(Math.max.apply(null, all));
            var min = o.min || 0;
            var iw = w - pad.l - pad.r, ih = h - pad.t - pad.b;
            var x = function (i) { return pad.l + (labels.length === 1 ? iw / 2 : iw * i / (labels.length - 1)); };
            var y = function (v) { return pad.t + ih * (1 - (v - min) / (max - min)); };
            var svg = '<svg viewBox="0 0 ' + w + ' ' + h + '" role="img" aria-label="' + esc(o.label || 'Line chart') + '">';
            // axis with min offset
            for (var g = 0; g <= 4; g++) {
                var gy = pad.t + ih * (1 - g / 4), gv = min + (max - min) * g / 4;
                svg += '<line class="grid" x1="' + pad.l + '" x2="' + (w - pad.r) + '" y1="' + gy + '" y2="' + gy + '"' + (g === 0 ? '' : ' stroke-dasharray="3 4"') + '/>';
                svg += '<text x="' + (pad.l - 8) + '" y="' + (gy + 4) + '" text-anchor="end">' + Math.round(gv) + (o.suffix || '') + '</text>';
            }
            var every = Math.ceil(labels.length / Math.max(2, Math.floor(iw / 70)));
            labels.forEach(function (l, i) {
                if (i % every === 0 || i === labels.length - 1) {
                    svg += '<text x="' + x(i) + '" y="' + (h - 8) + '" text-anchor="' + (i === 0 ? 'start' : i === labels.length - 1 ? 'end' : 'middle') + '">' + esc(l) + '</text>';
                }
            });
            if (o.threshold != null) {
                svg += '<line x1="' + pad.l + '" x2="' + (w - pad.r) + '" y1="' + y(o.threshold) + '" y2="' + y(o.threshold) + '" stroke="var(--warn)" stroke-dasharray="5 5" stroke-width="1.2" opacity=".8"/>';
                svg += '<text x="' + (w - pad.r) + '" y="' + (y(o.threshold) - 6) + '" text-anchor="end" style="fill:var(--warn)">' + esc(o.thresholdLabel || '') + '</text>';
            }
            series.forEach(function (s, si) {
                var color = s.color || COLORS[si % COLORS.length], d = '', area = '', started = false, firstX = 0, lastX = 0;
                s.data.forEach(function (v, i) {
                    if (v == null) { started = false; return; }
                    d += (started ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(v).toFixed(1) + ' ';
                    if (!started) { firstX = x(i); }
                    lastX = x(i);
                    started = true;
                });
                if (si === 0 && o.area !== false) {
                    svg += '<defs><linearGradient id="' + id + 'g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" style="stop-color:' + color + ';stop-opacity:.28"/><stop offset="1" style="stop-color:' + color + ';stop-opacity:0"/></linearGradient></defs>';
                    area = d + 'L' + lastX.toFixed(1) + ' ' + (pad.t + ih) + ' L' + firstX.toFixed(1) + ' ' + (pad.t + ih) + ' Z';
                    svg += '<path d="' + area + '" fill="url(#' + id + 'g)" style="fill:url(#' + id + 'g)"/>';
                }
                svg += '<path d="' + d + '" fill="none" stroke="' + color + '" style="stroke:' + color + '" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>';
                s.data.forEach(function (v, i) {
                    if (v != null && labels.length <= 24) {
                        svg += '<circle cx="' + x(i) + '" cy="' + y(v) + '" r="3" style="fill:var(--bg);stroke:' + color + '" stroke-width="2"/>';
                    }
                });
            });
            svg += '<line class="cursor" y1="' + pad.t + '" y2="' + (pad.t + ih) + '" stroke="var(--line-2)" style="stroke:var(--line-2)" visibility="hidden"/>';
            svg += '<rect class="hit" x="' + pad.l + '" y="' + pad.t + '" width="' + iw + '" height="' + ih + '" fill="transparent"/></svg>';
            el.innerHTML = svg;
            var t = tip(el), cursor = el.querySelector('.cursor');
            var hit = el.querySelector('.hit');
            function move(ev) {
                var r = el.getBoundingClientRect();
                var px = (ev.touches ? ev.touches[0].clientX : ev.clientX) - r.left;
                var i = Math.round((px - pad.l) / (iw / Math.max(1, labels.length - 1)));
                i = Math.max(0, Math.min(labels.length - 1, i));
                var html = '<span>' + esc(labels[i]) + '</span>';
                var top = h;
                series.forEach(function (s) {
                    if (s.data[i] != null) {
                        html += '<b>' + esc(s.name) + ': ' + s.data[i] + (o.suffix || '') + '</b><br>';
                        top = Math.min(top, y(s.data[i]));
                    }
                });
                cursor.setAttribute('x1', x(i)); cursor.setAttribute('x2', x(i)); cursor.setAttribute('visibility', 'visible');
                t.show(html, x(i), top);
            }
            hit.addEventListener('mousemove', move);
            hit.addEventListener('touchstart', move, { passive: true });
            hit.addEventListener('mouseleave', function () { t.hide(); cursor.setAttribute('visibility', 'hidden'); });
        });
    }

    function bars(el, o) {
        var labels = o.labels || [], series = o.series || [];
        var total = 0;
        series.forEach(function (s) { s.data.forEach(function (v) { total += v || 0; }); });
        if (!labels.length || !total) { return empty(el, o.empty); }
        mount(el, function (w) {
            var h = o.height || 260, pad = { l: 36, r: 10, t: 14, b: 28 };
            var iw = w - pad.l - pad.r, ih = h - pad.t - pad.b;
            var sums = labels.map(function (_, i) {
                return o.stacked ? series.reduce(function (a, s) { return a + (s.data[i] || 0); }, 0)
                                 : Math.max.apply(null, series.map(function (s) { return s.data[i] || 0; }));
            });
            var max = o.max || niceMax(Math.max.apply(null, sums));
            var slot = iw / labels.length, groupW = Math.min(slot * .68, 54);
            var svg = '<svg viewBox="0 0 ' + w + ' ' + h + '" role="img" aria-label="' + esc(o.label || 'Bar chart') + '">' + axis(w, h, pad, max, o.suffix, 4);
            labels.forEach(function (l, i) {
                var cx = pad.l + slot * i + slot / 2, acc = 0;
                series.forEach(function (s, si) {
                    var v = s.data[i] || 0, bh = ih * v / max, color = (s.colors && s.colors[i]) || s.color || COLORS[si % COLORS.length];
                    var bw = o.stacked ? groupW : groupW / series.length;
                    var bx = o.stacked ? cx - groupW / 2 : cx - groupW / 2 + bw * si;
                    var by = pad.t + ih - bh - (o.stacked ? acc : 0);
                    if (o.stacked) { acc += bh; }
                    svg += '<rect class="bar" data-i="' + i + '" x="' + bx.toFixed(1) + '" y="' + by.toFixed(1) + '" width="' + Math.max(2, bw - (o.stacked ? 0 : 3)).toFixed(1) + '" height="' + Math.max(0, bh).toFixed(1) + '" rx="' + (o.stacked ? 2 : 4) + '" style="fill:' + color + '"/>';
                });
                var short = String(l).length > 12 && slot < 90 ? String(l).slice(0, 10) + '…' : l;
                svg += '<text x="' + cx + '" y="' + (h - 8) + '" text-anchor="middle">' + esc(short) + '</text>';
                svg += '<rect class="hit" data-i="' + i + '" x="' + (pad.l + slot * i) + '" y="' + pad.t + '" width="' + slot + '" height="' + ih + '" fill="transparent"/>';
            });
            el.innerHTML = svg + '</svg>';
            var t = tip(el);
            el.querySelectorAll('.hit').forEach(function (r) {
                r.addEventListener('mouseenter', function () {
                    var i = +r.dataset.i, html = '<span>' + esc(labels[i]) + '</span>';
                    series.forEach(function (s) { html += '<b>' + (series.length > 1 ? esc(s.name) + ': ' : '') + (s.data[i] || 0) + (o.suffix || '') + '</b><br>'; });
                    t.show(html, pad.l + slot * i + slot / 2, pad.t + ih * (1 - sums[i] / max));
                });
                r.addEventListener('mouseleave', t.hide);
            });
        });
    }

    function hbars(el, o) {
        var items = o.items || [];
        if (!items.length) { return empty(el, o.empty); }
        var max = o.max || niceMax(Math.max.apply(null, items.map(function (i) { return i.value; })));
        el.style.minHeight = '0';
        el.innerHTML = items.map(function (it) {
            var p = Math.max(0, Math.min(100, 100 * it.value / max));
            return '<div class="mb-3"><div class="d-flex justify-content-between gap-2 mb-1" style="font-size:.82rem"><span class="truncate">' + esc(it.label) + '</span>'
                 + '<b class="num">' + it.value + (o.suffix || '') + (it.note ? ' <span class="text-3 fw-normal">' + esc(it.note) + '</span>' : '') + '</b></div>'
                 + '<div class="meter"><span style="width:' + p + '%;' + (it.color ? 'background:' + it.color : '') + '"></span></div></div>';
        }).join('');
    }

    function donut(el, o) {
        var items = (o.items || []).filter(function (i) { return i.value > 0; });
        var total = items.reduce(function (a, i) { return a + i.value; }, 0);
        if (!total) { return empty(el, o.empty); }
        var r = 54, c = 2 * Math.PI * r, off = 0;
        var svg = '<svg viewBox="0 0 150 150" style="max-width:190px;margin:0 auto" role="img" aria-label="' + esc(o.label || 'Donut chart') + '">'
                + '<circle cx="75" cy="75" r="' + r + '" fill="none" style="stroke:var(--surface-3)" stroke-width="16"/>';
        items.forEach(function (it, i) {
            var len = c * it.value / total;
            svg += '<circle cx="75" cy="75" r="' + r + '" fill="none" style="stroke:' + (it.color || COLORS[i % COLORS.length]) + '" stroke-width="16" stroke-dasharray="' + Math.max(0, len - 2).toFixed(2) + ' ' + (c - len + 2).toFixed(2)
                 + '" stroke-dashoffset="' + (-off).toFixed(2) + '" transform="rotate(-90 75 75)"><title>' + esc(it.label) + ': ' + it.value + '</title></circle>';
            off += len;
        });
        svg += '<text x="75" y="74" text-anchor="middle" style="font-size:24px;font-weight:620;fill:var(--text);letter-spacing:-1px">' + esc(o.centre != null ? o.centre : total) + '</text>'
             + '<text x="75" y="92" text-anchor="middle" style="font-size:9px;letter-spacing:.8px;text-transform:uppercase">' + esc(o.caption || 'total') + '</text></svg>';
        var legend = '<div class="legend justify-content-center mt-3">' + items.map(function (it, i) {
            return '<span><i style="background:' + (it.color || COLORS[i % COLORS.length]) + '"></i>' + esc(it.label) + ' <b class="num" style="color:var(--text)">' + it.value + '</b></span>';
        }).join('') + '</div>';
        el.style.minHeight = '0';
        el.innerHTML = svg + legend;
    }

    function spark(el, data, color) {
        if (!el || !data || data.length < 2) { return; }
        var w = 200, h = 34, max = Math.max.apply(null, data), min = Math.min.apply(null, data), span = (max - min) || 1, id = 'sss' + (++uid);
        color = color || 'var(--accent)';
        var d = data.map(function (v, i) { return (i ? 'L' : 'M') + (w * i / (data.length - 1)).toFixed(1) + ' ' + (4 + (h - 8) * (1 - (v - min) / span)).toFixed(1); }).join(' ');
        el.innerHTML = '<svg viewBox="0 0 ' + w + ' ' + h + '" preserveAspectRatio="none" style="width:100%;height:100%" aria-hidden="true"><defs><linearGradient id="' + id + '" x1="0" y1="0" x2="0" y2="1">'
            + '<stop offset="0" style="stop-color:' + color + ';stop-opacity:.3"/><stop offset="1" style="stop-color:' + color + ';stop-opacity:0"/></linearGradient></defs>'
            + '<path d="' + d + ' L' + w + ' ' + h + ' L0 ' + h + ' Z" style="fill:url(#' + id + ')"/><path d="' + d + '" fill="none" style="stroke:' + color + '" stroke-width="1.6" vector-effect="non-scaling-stroke"/></svg>';
    }

    window.SSChart = { line: line, bars: bars, hbars: hbars, donut: donut, spark: spark, colors: COLORS };
})();
