/**
 * Adds the CSRF token to every request that changes data:
 *   - a hidden "csrf" field is added to every POST form
 *   - an X-CSRF-Token header is added to every same-site fetch() POST
 * The token itself comes from <meta name="csrf-token"> printed by PHP.
 */
(function () {
    var meta = document.querySelector('meta[name="csrf-token"]');
    var token = meta ? meta.content : '';
    if (!token) { return; }

    function addField(form) {
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') { return; }
        if (form.querySelector('input[name="csrf"]')) { return; }
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'csrf';
        input.value = token;
        form.appendChild(input);
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form').forEach(addField);
    });
    // Forms created later (for example inside a modal) are covered at submit time.
    document.addEventListener('submit', function (ev) { addField(ev.target); }, true);

    var originalFetch = window.fetch;
    window.fetch = function (input, init) {
        init = init || {};
        var method = (init.method || 'GET').toUpperCase();
        var url = typeof input === 'string' ? input : input.url;
        var sameSite = !/^https?:\/\//i.test(url) || url.indexOf(location.origin) === 0;
        if (method !== 'GET' && sameSite) {
            var headers = new Headers(init.headers || {});
            headers.set('X-CSRF-Token', token);
            init.headers = headers;
        }
        return originalFetch.call(this, input, init);
    };
})();
