/* global argusBulkEditor */
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        var fields = document.querySelectorAll('.argus-bulk-field');
        var table = document.querySelector('.argus-bulk-table');
        var form = table ? table.closest('form') : null;
        var dirty = false;
        function update(field) {
            var counter = field.parentNode.querySelector('.argus-bulk-counter');
            if (!counter) { return; }
            var limit = parseInt(field.getAttribute('data-limit'), 10) || 0;
            var length = Array.from(field.value).length;
            counter.textContent = argusBulkEditor.counter.replace('%1$d', String(length)).replace('%2$d', String(limit));
            counter.classList.toggle('argus-bulk-over', limit > 0 && length > limit);
        }
        Array.prototype.forEach.call(fields, function (field) {
            update(field);
            field.addEventListener('input', function () { dirty = true; update(field); });
        });
        if (form) { form.addEventListener('submit', function () { dirty = false; }); }
        window.addEventListener('beforeunload', function (event) {
            if (dirty) { event.preventDefault(); event.returnValue = ''; }
        });
    });
}());
