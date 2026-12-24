// Small helper for the admin "manage" pages: one modal is used for both adding and editing.
//   <button data-edit='{"name":"..."}' data-target="#modalId">  fills the form fields named in the JSON and switches the form to "update".
//   <button data-new data-target="#modalId">                    clears the form and switches it to "create".
(function () {
    'use strict';
    function open(modal, values) {
        var form = modal.querySelector('form');
        form.reset();
        form.elements.do.value = values ? 'update' : 'create';
        if (values) {
            Object.keys(values).forEach(function (key) {
                var boxes = form.querySelectorAll('[name="' + key + '[]"]');
                if (boxes.length) {                               // checkbox group, value is a list
                    boxes.forEach(function (b) { b.checked = (values[key] || []).map(String).indexOf(b.value) !== -1; });
                } else if (form.elements[key]) {
                    form.elements[key].value = values[key] === null ? '' : values[key];
                }
            });
        }
        modal.querySelectorAll('[data-when]').forEach(function (el) { el.hidden = el.dataset.when !== (values ? 'edit' : 'new'); });
        var title = modal.querySelector('.modal-title');
        if (title) { title.textContent = (values ? 'Edit ' : 'Add ') + (modal.dataset.noun || ''); }
        var save = modal.querySelector('[data-save]');
        if (save) { save.textContent = values ? 'Save changes' : 'Add ' + (modal.dataset.noun || ''); }
        form.dispatchEvent(new Event('ss:filled'));
        bootstrap.Modal.getOrCreateInstance(modal).show();
    }
    document.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-edit], [data-new]');
        if (!b) { return; }
        var modal = document.querySelector(b.dataset.target);
        if (modal) { open(modal, b.hasAttribute('data-edit') ? JSON.parse(b.dataset.edit) : null); }
    });
    // ?new=1 in the address opens the form in "add" mode (used by the command palette).
    var auto = document.querySelector('.modal[data-noun][data-open-new]');
    if (auto && /[?&]new=1/.test(location.search)) { open(auto, null); }
})();
