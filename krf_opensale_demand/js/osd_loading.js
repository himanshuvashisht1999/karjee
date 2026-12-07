/* Polyhouse > Open Sale Demand Loading (demand_loading.php): same flow as Grafting Demand Loading. */
(function ($) {
    'use strict';

    var rows = [], shown = [], cur = null, scanned = null;

    /** Beds of an open demand still to load (a demand can be waiting to be received and still have beds to load). */
    function toLoad(d) { return d.status !== 'Open' ? 0 : d.beds.filter(function (b) { return b.status === 'Active' && !b.loaded_at; }).length; }

    function sums(d) {
        var t = { at: 0, ap: 0 };
        d.beds.forEach(function (b) { if (b.status === 'Active') { t.at += b.alloc_trays; t.ap += b.alloc_qty; } });
        return t;
    }

    function load(keepId) {
        $('#gfBody').html('<tr><td colspan="14" class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>');
        GF.post({ action: 'demands', from: $('#fFrom').val(), to: $('#fTo').val() }).done(function (r) {
            // Cancelled demands are not for loading
            rows = r.data.demands.filter(function (d) { return d.status !== 'Cancelled'; });
            phFilter();
            render();
            GF.fitTable();
            if (keepId) {
                var d = rows.filter(function (x) { return x.id === keepId; })[0];
                if (d) {
                    cur = d;
                    renderBeds();
                    if (!toLoad(d)) {
                        camOff();
                        $('#ldMsg').text('');
                        $('#ldResult').append('<div class="ok-txt"><i class="fa fa-check-circle"></i> All beds of ' + GF.esc(d.demand_no) + ' are loaded.</div>');
                    }
                }
            }
        }).fail(function (m) {
            $('#gfBody').html('<tr><td colspan="14" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>');
        });
    }

    /** Polyhouse filter from the demands (remembered on this device). */
    function phFilter() {
        var seen = {}, list = [], keep = $('#fPh').val() || localStorage.getItem('osdLoadPh') || '';
        rows.forEach(function (d) { if (!seen[d.polyhouseid]) { seen[d.polyhouseid] = 1; list.push({ id: String(d.polyhouseid), name: d.polyhouse_name }); } });
        list.sort(function (a, b) { return a.name.localeCompare(b.name, undefined, { numeric: true }); });
        $('#fPh').html('<option value="">All polyhouses</option>' + list.map(function (p) {
            return '<option value="' + GF.esc(p.id) + '"' + (p.id === keep ? ' selected' : '') + '>' + GF.esc(p.name) + '</option>';
        }).join(''));
    }

    function render() {
        var q = $('#fSearch').val().trim().toLowerCase(), st = $('#fState').val(), ph = $('#fPh').val(), html = [], today = GF.today();
        shown = rows.filter(function (d) {
            var done = !toLoad(d);
            if (st === 'todo' && done) { return false; }
            if (st === 'done' && !done) { return false; }
            if (ph && String(d.polyhouseid) !== ph) { return false; }
            if (q && [d.demand_no, d.product_name, d.crop_name, d.centre_name, d.polyhouse_name, d.beds.map(function (b) { return b.bed; }).join(' ')]
                .join(' ').toLowerCase().indexOf(q) < 0) { return false; }
            return true;
        });
        shown.forEach(function (d, i) {
            var a = sums(d), l = OSD.loaded(d);
            html.push('<tr class="main" title="Click to scan trays" data-id="' + d.id + '">' +
                '<td class="num">' + (i + 1) + '</td>' +
                '<td class="mono"><b>' + GF.esc(d.demand_no) + '</b></td>' +
                '<td><span class="gf-date' + (d.stage === 'To load' && d.demand_date < today ? ' late' : '') + '">' + GF.d(d.demand_date) + '</span></td>' +
                '<td>' + GF.esc(d.location_name || '') + '</td>' +
                '<td>' + GF.esc(d.polyhouse_name || '') + '</td>' +
                '<td class="prod" title="' + GF.esc(d.product_name) + '">' + GF.esc(d.product_name) + '</td>' +
                '<td>' + GF.esc(d.centre_name || '') + '</td>' +
                '<td class="num bl">' + GF.n(a.at) + '</td><td class="num"><b>' + GF.n(l.trays) + '</b></td>' +
                '<td class="num bl">' + GF.n(a.ap) + '</td><td class="num"><b>' + GF.n(l.plants) + '</b></td>' +
                '<td>' + l.done + ' of ' + l.beds + '</td>' +
                '<td class="small">' + (d.trip_no ? GF.esc(d.vehicle_name || '') + '<div class="muted">' + GF.esc(d.trip_no) + '</div>' : '<span class="muted">No</span>') + '</td>' +
                '<td>' + (toLoad(d) ? (l.done ? '<span class="gf-badge part">Part loaded</span>' : '<span class="gf-badge none">To load</span>')
                    : '<span class="gf-badge full">Loaded</span>') + (l.st ? '<div class="small">' + GF.n(l.st) + ' trays on the way</div>' : '') + '</td></tr>');
        });
        if (!shown.length) {
            html.push('<tr><td colspan="14" class="gf-empty">' + (rows.length ? 'No demand matches the filters.' : 'No open sale demand yet. Demands are made in Dispatch Management > Open Sale Demand.') + '</td></tr>');
        }
        $('#gfBody').html(html.join(''));
        $('#gfCount').text('Showing ' + shown.length + ' of ' + rows.length + ' demands · click a demand to scan its trays');
    }

    // ----- Loading popup -----
    function openLoad(d) {
        cur = d; scanned = null;
        $('#ldNo').text(d.demand_no);
        $('#ldInfo').html(OSD.info(d));
        $('#ldCode').val('');
        $('#ldResult').empty();
        $('#ldMsg').text('');
        renderBeds();
        $('#loadModal').modal('show');
        setTimeout(focusCode, 400);
    }

    function renderBeds() {
        $('#ldNo').text(cur.demand_no);
        $('#ldBeds').html(OSD.bedsTable(cur, { hit: scanned ? scanned.bed_id : 0 }));
    }

    /* ---------- camera (same as Grafting Demand Loading) ---------- */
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
            camWait = true;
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
    function camNext(txt) {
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
            var t = r.data.tray, short = r.data.trays < r.data.alloc_trays;
            $('#ldResult').html('<div class="ld-card">' +
                '<div class="ld-grid">' +
                    '<div><div class="k">Tray</div><div class="v mono">' + GF.esc(t.barcode) + '</div></div>' +
                    '<div><div class="k">Location</div><div class="v">' + GF.esc(t.location) + '</div></div>' +
                    '<div><div class="k">Polyhouse</div><div class="v">' + GF.esc(t.polyhouse) + '</div></div>' +
                    '<div><div class="k">Bed</div><div class="v">' + GF.esc(t.bed || 'No bed') + '</div></div>' +
                '</div>' +
                '<div class="ld-move">To take from this bed: <b>' + GF.n(r.data.alloc_qty) + '</b> plants in ' + GF.n(r.data.alloc_trays) + ' trays. ' +
                    'Will send <b>' + GF.n(r.data.trays) + ' trays</b> (' + GF.n(r.data.plants) + ' plants) to <b>' + GF.esc(r.data.centre_name) + '</b> (sold there after the centre receives them).' +
                    (short ? '<div class="bad">Only ' + GF.n(r.data.trays) + ' Ready to sale trays are left in this bed.</div>' : '') +
                    '<div class="muted small ld-codes" title="' + GF.esc(r.data.barcodes.join(', ')) + '">Trays: ' + GF.esc(r.data.barcodes.slice(0, 12).join(', ')) +
                    (r.data.barcodes.length > 12 ? ' … +' + (r.data.barcodes.length - 12) + ' more' : '') + '</div></div>' +
                '<button type="button" class="btn btn-gf" id="ldConfirm"><i class="fa fa-check"></i> Move ' + GF.n(r.data.trays) + ' trays for open sale</button>' +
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
            GF.toast(r.message || 'Trays moved for open sale.');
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
        $('#fPh').on('change', function () { localStorage.setItem('osdLoadPh', $(this).val()); render(); });
        $('#btnClear').on('click', function () {
            $('#fFrom, #fTo, #fSearch').val(''); $('#fState').val('todo'); $('#fPh').val(''); localStorage.removeItem('osdLoadPh');
            load();
        });
        $('#gfBody').on('click', 'tr.main', function () {
            var id = +$(this).data('id'), d = rows.filter(function (x) { return x.id === id; })[0];
            if (d) { openLoad(d); }
        });
        $('#ldScan').on('click', scan);
        $('#ldCam').on('click', function () { if (cam) { camOff(); } else { camOn(); } });
        $('#loadModal').on('hide.bs.modal', camOff);
        $('#ldCode').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); scan(); } });
        $('#ldResult').on('click', '#ldConfirm', confirmLoad);
        $('#ldResult').on('click', '#ldReset', function () {
            scanned = null; $('#ldResult').empty(); $('#ldMsg').text(''); renderBeds(); $('#ldCode').val(''); focusCode(); camNext();
        });
    });
})(jQuery);
