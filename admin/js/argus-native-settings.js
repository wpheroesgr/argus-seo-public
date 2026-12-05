/* global wp, argusNativeMedia */
(function () {
    'use strict';
    function chooser(choose, clear, input, status, texts) {
        if (!choose || !clear || !input || !status) { return; }
        var frame;
        choose.addEventListener('click', function () {
            if (!frame) {
                frame = wp.media({ title: texts.title, button: { text: argusNativeMedia.use }, library: { type: 'image' }, multiple: false });
                frame.on('select', function () {
                    var selection = frame.state().get('selection').first();
                    if (!selection) { return; }
                    var item = selection.toJSON();
                    if (item.type !== 'image' || !Number.isInteger(Number(item.id)) || Number(item.id) < 1) { return; }
                    input.value = String(item.id);
                    status.textContent = argusNativeMedia.selected;
                    if (texts.onSelect) { texts.onSelect(item); }
                });
                frame.on('close', function () { choose.focus(); });
            }
            frame.open();
        });
        clear.addEventListener('click', function () {
            input.value = '0';
            status.textContent = texts.cleared;
            if (texts.onClear) { texts.onClear(); }
        });
    }
    function setImageCheck(tone, text) {
        var box = document.getElementById('argus-native-image-check');
        if (!box) { return; }
        var notice = document.createElement('div');
        var paragraph = document.createElement('p');
        notice.className = 'notice notice-' + tone + ' inline';
        paragraph.textContent = text;
        notice.appendChild(paragraph);
        box.replaceChildren(notice);
    }
    function showMissingImage() { setImageCheck('warning', argusNativeMedia.missing); }
    function showImageCheck(item) {
        var c = argusNativeMedia.check;
        var width = Number(item.width) || 0;
        var height = Number(item.height) || 0;
        var bytes = Number(item.filesizeInBytes) || 0;
        var warnings = [];
        if (width < 600 || height < 315) { warnings.push(c.small); }
        if (height > 0 && Math.abs(width / height - 1.91) > 0.2) { warnings.push(c.ratio); }
        if (bytes > 5 * 1024 * 1024) { warnings.push(c.heavy); }
        if (item.mime === 'image/webp' || item.mime === 'image/avif') { warnings.push(c.format); }
        var size = bytes ? (bytes / 1024 > 1024 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.round(bytes / 1024) + ' KB') : '';
        var text = c.current.replace('%1$d', String(width)).replace('%2$d', String(height)).replace('%3$s', size);
        setImageCheck(warnings.length ? 'warning' : 'success', (text + ' ' + warnings.join(' ')).trim());
    }
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof wp === 'undefined' || !wp.media) { return; }
        chooser(
            document.getElementById('argus-native-image-choose'),
            document.getElementById('argus-native-image-clear'),
            document.getElementById('argus-native-social-image'),
            document.getElementById('argus-native-image-status'),
            { title: argusNativeMedia.title, cleared: argusNativeMedia.cleared, onSelect: showImageCheck, onClear: showMissingImage }
        );
        Array.prototype.forEach.call(document.querySelectorAll('.argus-media-choose'), function (button) {
            var target = button.getAttribute('data-target');
            chooser(
                button,
                document.querySelector('.argus-media-clear[data-target="' + target + '"]'),
                document.getElementById(target),
                document.getElementById(button.getAttribute('data-status')),
                { title: argusNativeMedia.logoTitle, cleared: argusNativeMedia.logoCleared }
            );
        });
    });
}());
