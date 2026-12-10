/* Polyhouse > Grafting Demand Loading (demand_loading.php). */
(function ($) {
    'use strict';

    var rows = [], shown = [], cur = null, scanned = null;

    function sideTot(d, side) {
        var t = { a: 0, l: 0 };
        d.beds.forEach(function (b) { if (b.roottype === side) { t.a += b.alloc_trays; t.l += b.loaded_trays || 0; } });
        return t;
    }
    function bedsDone(d) { return d.beds.filter(function (b) { return !!b.loaded_at; }).length; }

    function load(keepId) {
        $('#gfBody').html('<tr><td colspan="13" class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>');
        GF.post({ action: 'loading_list', from: $('#fFrom').val(), to: $('#fTo').val() }).done(function (r) {
            rows = r.data.demands;
            render();
            GF.fitTable();
            if (keepId) {
                var d = rows.filter(function (x) { return x.id === keepId; })[0];
                if (d) {
                    cur = d;
                    renderBeds();
                    if (cam && bedsDone(d) === d.beds.length) { camOff(); $("#ldMsg").text(""); GF.toast("All beds of " + d.demand_no + " are loaded."); }
                }
            }
        }).fail(function (m) {
            $('#gfBody').html('<tr><td colspan="13" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>');
        });
    }

    function render() {
        var q = $('#fSearch').val().trim().toLowerCase(), st = $('#fState').val(), html = [], today = GF.today();
        shown = rows.filter(function (d) {
            var done = bedsDone(d) === d.beds.length;
            if (st === 'todo' && done) { return false; }
            if (st === 'done' && !done) { return false; }
            if (q && [d.demand_no, d.stockorder_no, d.product_name, d.client_name].join(' ').toLowerCase().indexOf(q) < 0) { return false; }
            return true;
        });
        shown.forEach(function (d, i) {
            var r = sideTot(d, 'Root'), s = sideTot(d, 'Scion'), n = bedsDone(d), all = d.beds.length;
            var badge = n === all ? '<span class="gf-badge full">Loaded</span>' : n ? '<span class="gf-badge part">Part loaded</span>' : '<span class="gf-badge none">To load</span>';
            html.push('<tr class="main" title="Click to scan trays" data-id="' + d.id + '">' +
                '<td class="num">' + (i + 1) + '</td>' +
                '<td class="mono"><b>' + GF.esc(d.demand_no) + '</b></td>' +
                '<td>' + GF.d(d.demand_date) + '</td>' +
                '<td><span class="gf-date' + (n < all && d.grafting_date < today ? ' late' : '') + '">' + GF.d(d.grafting_date) + '</span></td>' +
                '<td class="gp-oc" title="' + GF.esc(d.stockorder_no + ' · ' + (d.client_name || '')) + '"><b class="mono">' + GF.esc(d.stockorder_no) + '</b> <span class="gp-ocl">· ' + GF.esc(d.client_name || '') + '</span></td>' +
                '<td class="prod gp-pname" title="' + GF.esc(GF.ptext(d)) + '">' + GF.pname(d) + '</td>' +
                '<td>' + GF.esc(d.grafting_unit_name || '') + '</td>' +
                '<td class="num bl gp-tr">' + GF.n(r.a) + '</td><td class="num gp-tr"><b>' + GF.n(r.l) + '</b></td>' +
                '<td class="num bl gp-ts">' + GF.n(s.a) + '</td><td class="num gp-ts"><b>' + GF.n(s.l) + '</b></td>' +
                '<td>' + n + ' of ' + all + '</td><td>' + badge + '</td></tr>');
        });
        if (!shown.length) {
            html.push('<tr><td colspan="13" class="gf-empty">' + (rows.length ? 'No demand matches the filters.' : 'No allocated grafting demand yet. Demands are allocated in Dispatch Management > Grafting Demand Allocation.') + '</td></tr>');
        }
        $('#gfBody').html(html.join(''));
        $('#gfCount').text('Showing ' + shown.length + ' of ' + rows.length + ' allocated demands · click a demand to scan its trays');
    }

    // ----- Loading popup -----
    function openLoad(d) {
        cur = d; scanned = null;
        $('#ldNo').text(d.demand_no);
        $('#ldInfo').html('<b>' + GF.esc(d.stockorder_no) + '</b> · ' + GF.esc(d.product_name) + ' <span class="muted">(' + GF.esc(d.client_name) + ')</span> · Demand date <b>' +
            GF.d(d.demand_date) + '</b> · Grafting date <b>' + GF.d(d.grafting_date) + '</b> · ' + GF.esc(d.grafting_unit_name || ''));
        $('#ldCode').val('');
        $('#ldResult').empty();
        $('#ldMsg').text('');
        renderBeds();
        $('#loadModal').modal('show');
        setTimeout(focusCode, 400);
    }

    /** Beds of the demand grouped by side, location and polyhouse, with loaded / pending. */
    function renderBeds() {
        var html = [];
        ['Root', 'Scion'].forEach(function (side) {
            var list = cur.beds.filter(function (b) { return b.roottype === side; });
            if (!list.length) { return; }
            var body = [], lastLoc = null, lastPh = null;
            list.forEach(function (b) {
                if (b.location !== lastLoc) { body.push('<tr class="al-loc"><td colspan="4"><i class="fa fa-map-marker"></i> ' + GF.esc(b.location) + '</td></tr>'); lastLoc = b.location; lastPh = null; }
                if (b.polyhouse !== lastPh) { body.push('<tr class="al-ph"><td colspan="4"><i class="fa fa-home"></i> ' + GF.esc(b.polyhouse) + '</td></tr>'); lastPh = b.polyhouse; }
                var st = b.loaded_at
                    ? '<span class="ok-txt"><i class="fa fa-check-circle"></i> ' + GF.n(b.loaded_trays) + ' trays (' + GF.n(b.loaded_plants) + ' plants) moved</span><div class="muted small">' +
                        GF.esc(b.loaded_by) + ', ' + GF.d(b.loaded_at) + ' ' + String(b.loaded_at).substr(11, 5) + ' · scanned ' + GF.esc(b.scanned_barcode) + '</div>'
                    : '<span class="gf-badge none">Scan one tray</span>' +
                        // TESTING ONLY (localhost): click a tray code of this bed instead of scanning
                        (b.test_barcode ? ' <span class="ld-test" data-code="' + GF.esc(b.test_barcode) + '" title="Testing only (shown on localhost): click to scan this tray"><i class="fa fa-qrcode"></i> Test: ' + GF.esc(b.test_barcode) + '</span>' : '');
                body.push('<tr class="' + (scanned && scanned.allocation_id === b.allocation_id ? 'ld-hit' : '') + '"><td class="al-bed">' + GF.esc(b.bed || 'No bed') + '</td>' +
                    '<td class="num">' + GF.n(b.alloc_qty) + '<div class="muted small">' + GF.n(b.alloc_trays) + ' trays of ' + b.tray_size + '</div></td>' +
                    '<td class="ld-st">' + st + '</td></tr>');
            });
            html.push('<div class="gf-alloc-side"><h6 class="' + (side === 'Root' ? 'gf-side-root' : 'gf-side-scion') + '">' + side + '</h6>' +
                '<table class="gf-mini al-table"><thead><tr><th>Bed</th><th class="num">Allocated plants</th><th>Loading</th></tr></thead><tbody>' +
                body.join('').replace(/colspan="4"/g, 'colspan="3"') + '</tbody></table></div>');
        });
        $('#ldBeds').html('<div class="al-sides">' + html.join('') + '</div>');
    }

    /* ---------- camera: reads a tray barcode / QR, waits while the tray is checked and confirmed, then reads the next ---------- */
    var cam = null, camWait = false;
    function camOn() {
        if (typeof Html5Qrcode === 'undefined') { $('#ldMsg').text('Camera scanner could not load. Please check the internet and refresh.'); return; }
        $('#ldCode').trigger('blur');
        $('#ldCamBox').show();
        $('#ldCam').html('<i class="fa fa-stop"></i> Stop camera');
        camWait = false;
        cam = new Html5Qrcode('ldReader');
        cam.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 260, height: 160 } }, function (text) {
            if (camWait) { return; }
            camWait = true;                       // one tray at a time: wait until it is confirmed or refused
            try { cam.pause(true); } catch (e) {}
            if (navigator.vibrate) { navigator.vibrate(80); }
            $('#ldCamTxt').text(text + ' read. Check the trays below and confirm.');
            $('#ldCode').val(text);
            scan();
        }).catch(function (e) {
            $('#ldMsg').text('Camera not started: ' + (e && e.message ? e.message : e) + ' (the browser must allow the camera).');
            camOff();
        });
    }
    function camNext(txt) {                       // ready for the next tray
        if (!cam || !camWait) { return; }
        camWait = false;
        $('#ldCamTxt').text(txt || 'Point the camera at a tray barcode of the next bed.');
        try { cam.resume(); } catch (e) {}
    }
    function camOff() {
        var c = cam;
        cam = null;
        camWait = false;
        $('#ldCamBox').hide();
        $('#ldCam').html('<i class="fa fa-camera"></i> Camera');
        if (c) { c.stop().then(function () { c.clear(); }, function () { try { c.clear(); } catch (e) {} }); }
    }
    function focusCode() { if (!cam) { $('#ldCode').trigger('focus'); } }

    function scan() {
        var code = $('#ldCode').val().trim();
        if (!code) { $('#ldMsg').text(cam ? 'Point the camera at a tray barcode.' : 'Please scan a tray, type its barcode or click Camera.'); return; }
        scanned = null;
        $('#ldMsg').text('');
        $('#ldResult').html('<div class="muted"><i class="fa fa-spinner fa-spin"></i> Finding tray…</div>');
        GF.post({ action: 'scan_tray', demand_id: cur.id, barcode: code }).done(function (r) {
            scanned = r.data;
            var t = r.data.tray;
            $('#ldResult').html('<div class="ld-card">' +
                '<div class="ld-grid">' +
                    '<div><div class="k">Tray</div><div class="v mono">' + GF.esc(t.barcode) + '</div></div>' +
                    '<div><div class="k">Location</div><div class="v">' + GF.esc(t.location) + '</div></div>' +
                    '<div><div class="k">Polyhouse</div><div class="v">' + GF.esc(t.polyhouse) + '</div></div>' +
                    '<div><div class="k">Bed</div><div class="v">' + GF.esc(t.bed || 'No bed') + '</div></div>' +
                    '<div><div class="k">Type</div><div class="v ' + (t.roottype === 'Root' ? 'gf-side-root' : 'gf-side-scion') + '">' + GF.esc(t.roottype) + '</div></div>' +
                '</div>' +
                '<div class="ld-move">Allocated from this bed: <b>' + GF.n(r.data.alloc_qty) + '</b> plants. ' +
                    'Will move <b>' + GF.n(r.data.trays) + ' trays</b> (' + GF.n(r.data.plants) + ' plants) of this bed for grafting.' +
                    '<div class="muted small ld-codes" title="' + GF.esc(r.data.barcodes.join(', ')) + '">Trays: ' + GF.esc(r.data.barcodes.slice(0, 12).join(', ')) + (r.data.barcodes.length > 12 ? ' … +' + (r.data.barcodes.length - 12) + ' more' : '') + '</div></div>' +
                '<button type="button" class="btn btn-gf" id="ldConfirm"><i class="fa fa-check"></i> Move ' + GF.n(r.data.trays) + ' trays for grafting</button>' +
                ' <button type="button" class="btn btn-light border" id="ldReset">Scan another</button></div>');
            renderBeds();
            if (!cam) { setTimeout(function () { $('#ldConfirm').trigger('focus'); }, 50); }
        }).fail(function (m) {
            $('#ldResult').empty();
            $('#ldMsg').text(m);
            if (cam) { camNext('Not taken: see the message. Point the camera at another tray.'); } else { $('#ldCode').trigger('focus').select(); }
        });
    }

    function confirmLoad() {
        if (!scanned) { return; }
        $('#ldConfirm').prop('disabled', true);
        GF.post({ action: 'confirm_load', demand_id: cur.id, barcode: scanned.tray.barcode }).done(function (r) {
            GF.toast(r.message || 'Trays moved for grafting.');
            scanned = null;
            $('#ldResult').html('<div class="ok-txt mb-1"><i class="fa fa-check-circle"></i> ' + GF.esc(r.message) + '</div>');
            $('#ldCode').val('');
            focusCode();
            camNext();
            load(cur.id);
        }).fail(function (m) {
            $('#ldMsg').text(m);
            GF.toast(m, false);
            $('#ldConfirm').prop('disabled', false);
        });
    }

    $(function () {
        load();
        $('#btnReload').on('click', function () { load(); });
        $('#fFrom, #fTo').on('change', function () { load(); });
        $('#fSearch').on('input', render);
        $('#fState').on('change', render);
        $('#btnClear').on('click', function () {
            $('#fFrom, #fTo, #fSearch').val(''); $('#fState').val('todo');
            load();
        });
        $('#gfBody').on('click', 'tr.main', function () {
            var id = +$(this).data('id');
            var d = rows.filter(function (x) { return x.id === id; })[0];
            if (d) { openLoad(d); }
        });
        $('#ldScan').on('click', scan);
        $('#ldBeds').on('click', '.ld-test', function () { $('#ldCode').val(String($(this).data('code'))); scan(); });   // TESTING ONLY (localhost)
        $('#ldCam').on('click', function () { if (cam) { camOff(); } else { camOn(); } });
        $('#loadModal').on('hide.bs.modal', camOff);
        $('#ldCode').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); scan(); } });
        $('#ldResult').on('click', '#ldConfirm', confirmLoad);
        $('#ldResult').on('click', '#ldReset', function () {
            scanned = null; $('#ldResult').empty(); $('#ldMsg').text(''); renderBeds(); $('#ldCode').val(''); focusCode(); camNext();
        });
    });
})(jQuery);
