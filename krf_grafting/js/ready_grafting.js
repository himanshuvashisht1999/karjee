/* Polyhouse > Mark Ready for Grafting (ready_grafting.php, sql 36). */
(function ($) {
    'use strict';

    var rows = [], scanned = null;

    /* ---------- list of marks ---------- */
    function load() {
        $('#gfBody').html('<tr><td colspan="13" class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>');
        GF.post({ action: 'ready_list', from: $('#fFrom').val(), to: $('#fTo').val() }).done(function (r) {
            rows = r.data.marks;
            if (!$('#fFrom').val()) { $('#fFrom').val(r.data.from); }
            if (!$('#fTo').val()) { $('#fTo').val(r.data.to); }
            render();
            GF.fitTable();
        }).fail(function (m) {
            $('#gfBody').html('<tr><td colspan="13" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>');
        });
    }

    function render() {
        var q = $('#fSearch').val().trim().toLowerCase(), st = $('#fState').val(), html = [], t = { trays: 0, plants: 0, ready: 0 };
        var shown = rows.filter(function (m) {
            if (st && m.status !== st) { return false; }
            if (q && [m.stockorder_no, m.product_name, m.client_name, m.location, m.polyhouse_name, m.bed_no, m.scanned_barcode, m.roottype].join(' ').toLowerCase().indexOf(q) < 0) { return false; }
            return true;
        });
        shown.forEach(function (m, i) {
            var undone = m.status !== 'Active';
            html.push('<tr' + (undone ? ' class="out"' : '') + '><td class="num">' + (i + 1) + '</td>' +
                '<td>' + GF.d(m.marked_at) + ' ' + String(m.marked_at).substr(11, 5) + '</td>' +
                '<td class="gp-oc"><b class="mono">' + GF.esc(m.stockorder_no) + '</b> <span class="gp-ocl">· ' + GF.esc(m.client_name || m.clientid || '') + '</span></td>' +
                '<td class="prod gp-pname" title="' + GF.esc(m.product_name || '') + '">' + GF.pname(m) + '</td>' +
                '<td class="' + (m.roottype === 'Root' ? 'gf-side-root' : 'gf-side-scion') + '"><b>' + GF.esc(m.roottype) + '</b></td>' +
                '<td>' + GF.esc(m.location) + ' / ' + GF.esc(m.polyhouse_name || '') + '</td>' +
                '<td><b>' + GF.esc(m.bed_no || 'No bed') + '</b><div class="muted small">' + m.tray_size + ' per tray · scanned ' + GF.esc(m.scanned_barcode || '') + '</div></td>' +
                '<td class="num">' + GF.n(m.trays) + '</td><td class="num">' + GF.n(m.plants) + '</td>' +
                '<td class="num"><b>' + GF.n(undone ? 0 : m.still_ready) + '</b></td>' +
                '<td>' + GF.esc(m.marked_by || '') + '</td>' +
                '<td>' + (undone ? '<span class="gf-badge none" title="' + GF.esc((m.undone_by || '') + ' ' + (m.undone_at || '') + ' · ' + (m.remark || '')) + '">Undone</span><div class="muted small">' +
                    GF.esc(m.undone_by || '') + ', ' + GF.n(m.undone_trays) + ' trays back</div>' : '<span class="gf-badge full">Ready</span>') + '</td>' +
                '<td>' + (!undone ? '<button type="button" class="btn btn-light border btn-sm py-0 rgUndo" data-id="' + m.id + '" title="Put the trays of this mark back to Polyhouse"><i class="fa fa-undo"></i> Undo</button>' : '') + '</td></tr>');
            if (!undone) { t.trays += m.trays; t.plants += m.plants; t.ready += m.still_ready; }
        });
        if (!shown.length) {
            html.push('<tr><td colspan="13" class="gf-empty">' + (rows.length ? 'No mark matches the filters.' : 'No bed marked Ready for Grafting in these days.') + '</td></tr>');
        } else {
            html.push('<tr class="gx-total"><td colspan="7"><b>Total (not undone)</b></td><td class="num"><b>' + GF.n(t.trays) + '</b></td><td class="num"><b>' + GF.n(t.plants) +
                '</b></td><td class="num"><b>' + GF.n(t.ready) + '</b></td><td colspan="3"></td></tr>');
        }
        $('#gfBody').html(html.join(''));
        $('#gfCount').text('Showing ' + shown.length + ' of ' + rows.length + ' beds marked');
    }

    /* ---------- camera (same as Grafting Demand Loading) ---------- */
    var cam = null, camWait = false;
    function camOn() {
        if (typeof Html5Qrcode === 'undefined') { $('#rgMsg').text('Camera scanner could not load. Please check the internet and refresh.'); return; }
        $('#rgCode').trigger('blur');
        $('#rgCamBox').show();
        $('#rgCam').html('<i class="fa fa-stop"></i> Stop camera');
        camWait = false;
        cam = new Html5Qrcode('rgReader');
        cam.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 260, height: 160 } }, function (text) {
            if (camWait) { return; }
            camWait = true;
            try { cam.pause(true); } catch (e) {}
            if (navigator.vibrate) { navigator.vibrate(80); }
            $('#rgCamTxt').text(text + ' read. Check the bed below and confirm.');
            $('#rgCode').val(text);
            scan();
        }).catch(function (e) {
            $('#rgMsg').text('Camera not started: ' + (e && e.message ? e.message : e) + ' (the browser must allow the camera).');
            camOff();
        });
    }
    function camNext(txt) {
        if (!cam || !camWait) { return; }
        camWait = false;
        $('#rgCamTxt').text(txt || 'Point the camera at a tray barcode of the next bed.');
        try { cam.resume(); } catch (e) {}
    }
    function camOff() {
        var c = cam;
        cam = null; camWait = false;
        $('#rgCamBox').hide();
        $('#rgCam').html('<i class="fa fa-camera"></i> Camera');
        if (c) { c.stop().then(function () { c.clear(); }, function () { try { c.clear(); } catch (e) {} }); }
    }
    function focusCode() { if (!cam) { $('#rgCode').trigger('focus'); } }

    /* ---------- scan -> bed -> confirm ---------- */
    function scan() {
        var code = $('#rgCode').val().trim();
        if (!code) { $('#rgMsg').text(cam ? 'Point the camera at a tray barcode.' : 'Please scan a tray, type its barcode or click Camera.'); return; }
        scanned = null;
        $('#rgMsg').text('');
        $('#rgResult').html('<div class="muted"><i class="fa fa-spinner fa-spin"></i> Finding tray…</div>');
        GF.post({ action: 'ready_scan', barcode: code }).done(function (r) {
            var t = scanned = r.data, b = t.bed_info, can = b.poly_trays > 0;
            $('#rgResult').html('<div class="ld-card">' +
                '<div class="mb-1"><b class="mono">' + GF.esc(t.stockorder_no) + '</b> · ' + GF.pname(t) + ' <span class="muted">(' + GF.esc(t.client_name || t.clientid || '') + ')</span></div>' +
                '<div class="ld-grid">' +
                    '<div><div class="k">Tray</div><div class="v mono">' + GF.esc(t.barcode) + '</div></div>' +
                    '<div><div class="k">Location</div><div class="v">' + GF.esc(t.location) + '</div></div>' +
                    '<div><div class="k">Polyhouse</div><div class="v">' + GF.esc(t.polyhouse) + '</div></div>' +
                    '<div><div class="k">Bed</div><div class="v">' + GF.esc(t.bed || 'No bed') + '</div></div>' +
                    '<div><div class="k">Type</div><div class="v ' + (t.roottype === 'Root' ? 'gf-side-root' : 'gf-side-scion') + '">' + GF.esc(t.roottype) + ' · ' + t.tray_size + ' per tray</div></div>' +
                '</div>' +
                '<div class="ld-move">In this bed: <b>' + GF.n(b.poly_trays) + ' trays</b> (' + GF.n(b.poly_plants) + ' plants) in Polyhouse' +
                    (b.ready_trays ? ', <b>' + GF.n(b.ready_trays) + ' trays</b> (' + GF.n(b.ready_plants) + ' plants) already Ready for Grafting' : '') + '.' +
                    (can ? '' : '<div class="ok-txt mt-1"><i class="fa fa-check-circle"></i> All trays of this bed are already Ready for Grafting.</div>') + '</div>' +
                (can ? '<div class="d-flex align-items-center flex-wrap" style="gap:8px">' +
                    '<input type="text" class="form-control" id="rgRemark" maxlength="400" placeholder="Note (optional)" style="max-width:320px">' +
                    '<button type="button" class="btn btn-gf" id="rgConfirm"><i class="fa fa-check"></i> Mark ' + GF.n(b.poly_trays) + ' trays Ready for Grafting</button>' +
                    '<button type="button" class="btn btn-light border" id="rgReset">Scan another</button></div>'
                    : '<button type="button" class="btn btn-light border" id="rgReset">Scan another</button>') +
                '</div>');
            if (!can) { camNext('Already ready. Point the camera at a tray of the next bed.'); }
            else if (!cam) { setTimeout(function () { $('#rgConfirm').trigger('focus'); }, 50); }
        }).fail(function (m) {
            $('#rgResult').empty();
            $('#rgMsg').text(m);
            if (cam) { camNext('Not taken: see the message. Point the camera at another tray.'); } else { $('#rgCode').trigger('focus').select(); }
        });
    }

    function confirmMark() {
        if (!scanned) { return; }
        $('#rgConfirm').prop('disabled', true);
        GF.post({ action: 'ready_mark', barcode: scanned.barcode, remark: $('#rgRemark').val() || '' }).done(function (r) {
            GF.toast(r.message || 'Marked Ready for Grafting.');
            scanned = null;
            $('#rgResult').html('<div class="ok-txt mb-1"><i class="fa fa-check-circle"></i> ' + GF.esc(r.message) + '</div>');
            $('#rgCode').val('');
            focusCode();
            camNext();
            load();
        }).fail(function (m) {
            $('#rgMsg').text(m);
            GF.toast(m, false);
            $('#rgConfirm').prop('disabled', false);
        });
    }

    function undo(id) {
        var m = rows.filter(function (x) { return x.id === id; })[0];
        if (!m) { return; }
        var reason = prompt('Undo Ready for Grafting of ' + m.stockorder_no + ' ' + m.roottype + ', ' + (m.polyhouse_name || '') + ' / ' + (m.bed_no || 'no bed') +
            '?\nIts trays still Ready for Grafting go back to Polyhouse.\n\nWhy?', '');
        if (reason === null) { return; }
        if (!reason.trim()) { GF.toast('Please write why it is undone.', false); return; }
        GF.post({ action: 'ready_undo', id: id, reason: reason.trim() }).done(function (r) {
            GF.toast(r.message || 'Undone.');
            load();
        }).fail(function (msg) { GF.toast(msg, false); });
    }

    $(function () {
        load();
        $('#btnReload').on('click', load);
        $('#fFrom, #fTo').on('change', load);
        $('#fSearch').on('input', render);
        $('#fState').on('change', render);
        $('#btnClear').on('click', function () {
            $('#fFrom, #fTo, #fSearch').val(''); $('#fState').val('Active');
            load();
        });
        $('#rgScan').on('click', scan);
        $('#rgCam').on('click', function () { if (cam) { camOff(); } else { camOn(); } });
        $('#rgCode').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); scan(); } });
        $('#rgResult').on('click', '#rgConfirm', confirmMark);
        $('#rgResult').on('keydown', '#rgRemark', function (e) { if (e.key === 'Enter') { e.preventDefault(); confirmMark(); } });
        $('#rgResult').on('click', '#rgReset', function () {
            scanned = null; $('#rgResult').empty(); $('#rgMsg').text(''); $('#rgCode').val(''); focusCode(); camNext();
        });
        $('#gfBody').on('click', '.rgUndo', function () { undo(+$(this).data('id')); });
        setTimeout(focusCode, 300);
    });
})(jQuery);
