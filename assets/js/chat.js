// Admin conversations: send without reloading the page, and fetch new replies every 15 seconds.
(function () {
    'use strict';
    function filter(input, list) {
        if (!input || !list) { return; }
        input.addEventListener('input', function () {
            var q = input.value.trim().toLowerCase();
            list.querySelectorAll('[data-name]').forEach(function (el) { el.hidden = q !== '' && el.dataset.name.indexOf(q) === -1; });
        });
    }
    filter(document.getElementById('threadFind'), document.getElementById('threadList'));
    filter(document.getElementById('peopleFind'), document.getElementById('peopleList'));

    var thread = document.getElementById('thread'), form = document.getElementById('chatForm');
    if (!thread || !form) { return; }
    var text = document.getElementById('chatText'), last = +thread.dataset.last || 0, busy = false;
    thread.scrollTop = thread.scrollHeight;

    function add(list) {
        var empty = document.getElementById('threadEmpty');
        list.forEach(function (m) {
            if (m.id <= last) { return; }
            last = m.id;
            if (empty) { empty.remove(); empty = null; }
            var b = document.createElement('div');
            b.className = 'bubble' + (m.mine ? ' me' : '');
            b.innerHTML = (m.subject ? '<b>' + SS.esc(m.subject) + '</b>' : '') + SS.esc(m.text).replace(/\n/g, '<br>') + '<time>' + SS.esc(m.time) + '</time>';
            thread.appendChild(b);
        });
        if (list.length) { thread.scrollTop = thread.scrollHeight; }
    }
    function poll() {
        if (busy || document.hidden) { return; }
        SS.json('api/messages.php?with=' + encodeURIComponent(thread.dataset.with) + '&after=' + last).then(function (d) { add(d.messages); }).catch(function () {});
    }
    form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var value = text.value.trim();
        if (!value || busy) { return; }
        busy = true;
        SS.post('api/messages.php', { with: thread.dataset.with, message: value, after: last }).then(function (d) {
            text.value = ''; text.style.height = '';
            add(d.messages);
        }).catch(function (e) { SS.toast(SS.esc(e.message), 'error'); }).then(function () { busy = false; text.focus(); });
    });
    text.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter' && !ev.shiftKey) { ev.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true })); }
    });
    text.addEventListener('input', function () { text.style.height = 'auto'; text.style.height = Math.min(140, text.scrollHeight) + 'px'; });
    setInterval(poll, 15000);
})();
