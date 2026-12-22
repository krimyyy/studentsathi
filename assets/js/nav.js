// Slide-in sidebar for phones and tablets. Adds a menu button to the top bar;
// the menu closes with the backdrop, the Escape key, or after choosing a link.
document.addEventListener('DOMContentLoaded', function () {
    var sidebar = document.querySelector('.sidebar');
    if (!sidebar) { return; }
    if (!sidebar.id) { sidebar.id = 'sidebar'; }

    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'nav-toggle';
    button.setAttribute('aria-label', 'Open menu');
    button.setAttribute('aria-controls', sidebar.id);
    button.setAttribute('aria-expanded', 'false');
    button.innerHTML = '<i class="bi bi-list"></i>';

    var topbar = document.querySelector('.topbar');
    if (topbar) {
        topbar.insertBefore(button, topbar.firstChild);
    } else {
        button.style.cssText = 'position:fixed;top:8px;left:8px;z-index:1030;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.2)';
        document.body.appendChild(button);
    }

    var backdrop = document.createElement('div');
    backdrop.className = 'nav-backdrop';
    document.body.appendChild(backdrop);

    function setOpen(open) {
        document.body.classList.toggle('nav-open', open);
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    button.addEventListener('click', function () { setOpen(!document.body.classList.contains('nav-open')); });
    backdrop.addEventListener('click', function () { setOpen(false); });
    document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { setOpen(false); } });
    sidebar.addEventListener('click', function (ev) { if (ev.target.closest('a')) { setOpen(false); } });
    window.addEventListener('resize', function () { if (window.innerWidth >= 992) { setOpen(false); } });
});
