/*
 * Germination Check: read a tray QR (html5-qrcode with the back camera, or typed) and ask the server which
 * production order and which check it belongs to (action tray_resolve).
 *
 * window.GCQr.open(onFound)  shows #qrStep and starts the reader; onFound(data) gets the tray_resolve reply data.
 * window.GCQr.stop()         stops the camera (call before another camera is opened).
 * window.GCQr.resolve(qr, create) -> promise of tray_resolve data (create = true starts a check when none is open).
 */
(function ($, window, GC) {
    'use strict';

    var reader = null, busy = false, onFound = null;

    function msg(text, cls) { $('#qrMsg').removeClass('err ok').addClass(cls || '').text(text || ''); }

    function resolve(qr, create) {
        return GC.post({ action: 'tray_resolve', tray_qr: qr, create: create ? '1' : '0' }).then(function (res) { return res.data; });
    }

    function found(text) {
        var qr = $.trim(String(text || '')).toUpperCase();
        if (!qr || busy) { return; }
        busy = true;
        $('#qrInput').val(qr);
        msg('Finding tray ' + qr + '…');
        stop();
        resolve(qr, false).then(function (d) {
            msg('');
            if (onFound) { onFound(d); }
        }, function (m) {
            msg(m, 'err');
            if (/verification/i.test(String(m)) && window.Swal) {
                window.Swal.fire({ icon: 'warning', title: 'Bed physical verification pending', text: String(m) });
            }
            startCamera();       // let them scan again
        }).always(function () { busy = false; });
    }

    function startCamera() {
        if (reader) { return; }
        $('#qrCamMsg').hide();
        if (!window.Html5Qrcode) {
            $('#qrReader').hide();
            $('#qrCamMsg').show().text('The QR reader could not load. Type the QR below.');
            return;
        }
        if (!window.isSecureContext) {
            $('#qrReader').hide();
            $('#qrCamMsg').show().text('The camera works only on a secure (https) address. Type the QR below.');
            return;
        }
        $('#qrReader').show();
        reader = new window.Html5Qrcode('qrReader');
        var box = Math.min(260, Math.max(180, ($('#qrReader').width() || 300) * 0.7));
        reader.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: box, height: box } }, found, function () { /* no QR in this frame */ })
            .catch(function () {
                reader = null;
                $('#qrReader').hide();
                $('#qrCamMsg').show().text('The camera could not be opened (allow camera access), or type the QR below.');
            });
    }

    function stop() {
        var r = reader;
        reader = null;
        if (!r) { return $.Deferred().resolve().promise(); }
        var d = $.Deferred();
        r.stop().catch(function () {}).then(function () { try { r.clear(); } catch (e) { /* already cleared */ } d.resolve(); });
        return d.promise();
    }

    window.GCQr = {
        open: function (cb) {
            onFound = cb;
            busy = false;
            $('#qrInput').val('');
            $('#qrResult').empty();
            msg('');
            $('#qrStep').show();
            startCamera();
        },
        rescan: function () { $('#qrResult').empty(); msg(''); $('#qrInput').val(''); startCamera(); },
        stop: stop,
        resolve: resolve,
        /** What the scanned tray is: tray, its order, and which check it goes into. */
        card: function (d) {
            var o = d.order, s = d.session, t = d.tray;
            var check = s
                ? 'Goes into <b>check ' + s.check_no + '</b> (' + GC.esc(s.session_no) + '): ' + s.trays_checked + ' of ' + s.min_trays + ' trays done' +
                  (s.trays_checked >= s.min_trays ? ' <span class="pct-good">&middot; 10% reached</span>' : '')
                : '<b>No open check</b> for this order: a new check will start' + (d.last ? ' (last finished: check ' + d.last.check_no + ', ' +
                  GC.pct(d.last.germination_pct).replace(/<[^>]+>/g, '') + ')' : '') + '.';
            return '<div class="gc-traycard">' +
                '<div class="tc-qr"><i class="fa fa-qrcode"></i> Tray <b class="mono">' + GC.esc(t.qr) + '</b> <span class="muted">' + t.traycavity +
                ' cavities' + (t.bed_no ? ' &middot; bed ' + GC.esc(t.bed_no) : '') + '</span></div>' +
                '<div class="tc-order"><b class="mono">' + GC.esc(o.stockorder_no) + '</b>' + (o.part_label ? ' (' + GC.esc(o.part_label) + ')' : '') +
                ' &middot; ' + GC.esc(o.product_name || '') + '</div>' +
                '<div class="muted">' + (o.psono ? GC.esc(o.psono) + ' &middot; ' : '') + 'sown ' + GC.date(o.sowing_date) + ' &middot; ' + GC.int(o.trays) +
                ' trays, each check needs ' + o.min_trays + '</div>' +
                '<div class="tc-check">' + check + '</div>' +
                (d.already_counted ? '<div class="gc-warn mt-2"><b>This tray is already counted in this check.</b> Scan another tray.</div>' : '') +
                '</div>';
        },
        message: msg
    };

    $(function () {
        $('#qrFind').on('click', function () { found($('#qrInput').val()); });
        $('#qrInput').on('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); found(this.value); } });
    });
})(jQuery, window, window.GC);
