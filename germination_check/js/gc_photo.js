/*
 * Germination Check: tray photo by camera (live camera in the page, works on phone and laptop) or by upload.
 *
 * GCPhoto.take(box, onBlob, fallback): opens a small live camera in `box` with Capture / Cancel. onBlob(blob) gets the
 *   photo (JPEG, max 1600 px). When the camera cannot open (no https, no permission, no camera) `fallback()` is called,
 *   e.g. to open the phone's own camera app through <input capture>.
 * GCPhoto.shrink(file) -> promise of a JPEG blob (max 1600 px), for uploaded files.
 * GCPhoto.stop(): close the live camera (call when the popup closes).
 */
(function ($, window) {
    'use strict';

    var stream = null, $box = null;

    function toBlob(src, w, h) {
        var d = $.Deferred(), k = Math.min(1, 1600 / Math.max(w, h)), c = document.createElement('canvas');
        c.width = Math.round(w * k);
        c.height = Math.round(h * k);
        c.getContext('2d').drawImage(src, 0, 0, c.width, c.height);
        c.toBlob(function (b) { if (b) { d.resolve(b); } else { d.reject(); } }, 'image/jpeg', 0.85);
        return d.promise();
    }

    function stop() {
        if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); }
        stream = null;
        if ($box) { $box.empty().hide(); }
        $box = null;
    }

    window.GCPhoto = {
        stop: stop,

        shrink: function (file) {
            var d = $.Deferred(), img = new Image(), url = URL.createObjectURL(file);
            img.onload = function () {
                URL.revokeObjectURL(url);
                toBlob(img, img.naturalWidth, img.naturalHeight).then(d.resolve, d.reject);
            };
            img.onerror = function () { URL.revokeObjectURL(url); d.reject(); };
            img.src = url;
            return d.promise();
        },

        take: function (box, onBlob, fallback) {
            stop();
            if (!window.isSecureContext || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                if (fallback) { fallback(); }
                return;
            }
            $box = $(box).show().html(
                '<div class="gc-snap"><video playsinline muted autoplay></video>' +
                '<div class="gc-snap-hint">Opening camera…</div>' +
                '<div class="gc-snap-btns"><button type="button" class="btn btn-light snap-cancel">Cancel</button>' +
                '<button type="button" class="btn btn-gc snap-shot" disabled><i class="fa fa-camera"></i> Capture</button></div></div>');
            var $v = $box.find('video'), v = $v[0];
            navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } } })
                .then(function (s) {
                    if (!$box) { s.getTracks().forEach(function (t) { t.stop(); }); return; }
                    stream = s;
                    v.srcObject = s;
                    v.onloadedmetadata = function () {
                        v.play().catch(function () {});
                        $box.find('.gc-snap-hint').text('Hold the phone straight above the tray');
                        $box.find('.snap-shot').prop('disabled', false);
                    };
                })
                .catch(function () {
                    stop();
                    if (fallback) { fallback(); }
                });
            $box.on('click', '.snap-cancel', stop).on('click', '.snap-shot', function () {
                if (!v.videoWidth) { return; }
                toBlob(v, v.videoWidth, v.videoHeight).then(function (b) {
                    stop();
                    onBlob(b);
                });
            });
        }
    };
})(jQuery, window);
