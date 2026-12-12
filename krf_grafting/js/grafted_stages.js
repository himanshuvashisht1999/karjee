/* Polyhouse > Grafted Tray Stages (grafted_stages.php, sql 38). */
(function ($) {
    'use strict';

    var rows = [], beds = [], scanned = null, today = '';
    var NAMES = { 'Hardening': 'Hardening', 'Clip Stick Removal': 'Clip Stick Removal', 'Readytosale': 'Ready to Sale' };
    var STEPS = { clip: 'Clip Stick Removal', ready: 'Ready to Sale', empty: 'Empty After Shifting' };

    function days(since) {
        if (!since) { return ''; }
        var d = Math.round((new Date((today || GF.today()) + 'T00:00:00') - new Date(String(since).substr(0, 10) + 'T00:00:00')) / 86400000);
        return d <= 0 ? 'today' : d + (d === 1 ? ' day' : ' days');
    }
    function stageCell(s) {
        if (!s || !s.trays) { return '<td class="num muted">–</td>'; }
        return '<td class="num"><b>' + GF.n(s.trays) + '</b> <span class="muted small">(' + GF.n(s.plants) + ')</span><div class="muted small">' + days(s.since) + '</div></td>';
    }

    /* ---------- beds now ---------- */
    function loadBeds() {
        $('#bBody').html('<tr><td colspan="10" class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>');
        GF.post({ action: 'stage_beds' }).done(function (r) {
            beds = r.data.beds;
            today = r.data.today;
            renderBeds();
            GF.fitTable();
        }).fail(function (m) {
            $('#bBody').html('<tr><td colspan="10" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>');
        });
    }

    function renderBeds() {
        var q = $('#bSearch').val().trim().toLowerCase(), st = $('#bStage').val(), html = [], t = { H: 0, C: 0, R: 0 };
        var shown = beds.filter(function (b) {
            if (st && !b.stages[st].trays) { return false; }
            if (q && [b.stockorder_no, b.product_name, b.client_name, b.location, b.polyhouse, b.bed].join(' ').toLowerCase().indexOf(q) < 0) { return false; }
            return true;
        });
        shown.forEach(function (b, i) {
            var s = b.stages, tot = s['Hardening'].trays + s['Clip Stick Removal'].trays + s['Readytosale'].trays;
            html.push('<tr><td class="num">' + (i + 1) + '</td>' +
                '<td>' + GF.esc(b.location) + ' / ' + GF.esc(b.polyhouse) + '</td>' +
                '<td><b>' + GF.esc(b.bed || 'No bed') + '</b></td>' +
                '<td class="gp-oc"><b class="mono">' + GF.esc(b.stockorder_no) + '</b> <span class="gp-ocl">· ' + GF.esc(b.client_name || b.clientid || '') + '</span></td>' +
                '<td class="prod gp-pname" title="' + GF.esc(b.product_name || '') + '">' + GF.pname(b) + '</td>' +
                stageCell(s['Hardening']) + stageCell(s['Clip Stick Removal']) + stageCell(s['Readytosale']) +
                '<td class="num"><b>' + GF.n(tot) + '</b></td>' +
                '<td><button type="button" class="btn btn-light border btn-sm py-0 gsOpen" data-code="' + GF.esc(b.barcode) + '" title="Open this bed in the scan box above">' +
                    '<i class="fa fa-arrow-up"></i> Open</button></td></tr>');
            t.H += s['Hardening'].trays; t.C += s['Clip Stick Removal'].trays; t.R += s['Readytosale'].trays;
        });
        if (!shown.length) {
            html.push('<tr><td colspan="10" class="gf-empty">' + (beds.length ? 'No bed matches the filters.' : 'No grafted trays in Hardening, Clip Stick Removal or Ready to Sale.') + '</td></tr>');
        } else {
            html.push('<tr class="gx-total"><td colspan="5"><b>Total trays</b></td><td class="num"><b>' + GF.n(t.H) + '</b></td><td class="num"><b>' + GF.n(t.C) +
                '</b></td><td class="num"><b>' + GF.n(t.R) + '</b></td><td class="num"><b>' + GF.n(t.H + t.C + t.R) + '</b></td><td></td></tr>');
        }
        $('#bBody').html(html.join(''));
        $('#bCount').text('Showing ' + shown.length + ' of ' + beds.length + ' beds with grafted trays');
    }

    /* ---------- history ---------- */
    function load() {
        $('#gfBody').html('<tr><td colspan="12" class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>');
        GF.post({ action: 'stage_list', from: $('#fFrom').val(), to: $('#fTo').val() }).done(function (r) {
            rows = r.data.moves;
            if (!$('#fFrom').val()) { $('#fFrom').val(r.data.from); }
            if (!$('#fTo').val()) { $('#fTo').val(r.data.to); }
            render();
            GF.fitTable();
        }).fail(function (m) {
            $('#gfBody').html('<tr><td colspan="12" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>');
        });
    }

    function render() {
        var q = $('#fSearch').val().trim().toLowerCase(), st = $('#fState').val(), html = [];
        var shown = rows.filter(function (m) {
            if (st && m.status !== st) { return false; }
            if (q && [m.stockorder_no, m.product_name, m.client_name, m.location, m.polyhouse_name, m.bed_no, m.scanned_barcode, m.to_status].join(' ').toLowerCase().indexOf(q) < 0) { return false; }
            return true;
        });
        shown.forEach(function (m, i) {
            var undone = m.status !== 'Active';
            html.push('<tr' + (undone ? ' class="out"' : '') + '><td class="num">' + (i + 1) + '</td>' +
                '<td>' + GF.d(m.moved_at) + ' ' + String(m.moved_at).substr(11, 5) + '</td>' +
                '<td class="gp-oc"><b class="mono">' + GF.esc(m.stockorder_no) + '</b> <span class="gp-ocl">· ' + GF.esc(m.client_name || m.clientid || '') + '</span></td>' +
                '<td class="prod gp-pname" title="' + GF.esc(m.product_name || '') + '">' + GF.pname(m) + '</td>' +
                '<td>' + GF.esc(m.location) + ' / ' + GF.esc(m.polyhouse_name || '') + '</td>' +
                '<td><b>' + GF.esc(m.bed_no || 'No bed') + '</b><div class="muted small">scanned ' + GF.esc(m.scanned_barcode || '') + '</div></td>' +
                '<td>' + GF.esc(NAMES[m.from_status] || m.from_status) + ' → <b>' + GF.esc(NAMES[m.to_status] || m.to_status) + '</b>' +
                    (m.remark ? '<div class="muted small">' + GF.esc(m.remark) + '</div>' : '') + '</td>' +
                '<td class="num">' + GF.n(m.trays) + '</td>' +
                '<td class="num">' + GF.n(m.plants) + (m.plants_lost ? '<div class="muted small" title="Plants that found no empty place in the other trays">' + GF.n(m.plants_lost) + ' lost</div>' : '') + '</td>' +
                '<td>' + GF.esc(m.moved_by || '') + '</td>' +
                '<td>' + (undone ? '<span class="gf-badge none">Undone</span><div class="muted small">' + GF.esc(m.undone_by || '') + ', ' + GF.n(m.undone_trays) + ' trays back</div>'
                    : '<span class="gf-badge full">Done</span>') + '</td>' +
                '<td>' + (!undone ? '<button type="button" class="btn btn-light border btn-sm py-0 gsUndo" data-id="' + m.id + '" title="Put the trays of this step back"><i class="fa fa-undo"></i> Undo</button>' : '') + '</td></tr>');
        });
        if (!shown.length) {
            html.push('<tr><td colspan="12" class="gf-empty">' + (rows.length ? 'No step matches the filters.' : 'No step done in these days.') + '</td></tr>');
        }
        $('#gfBody').html(html.join(''));
        $('#gfCount').text('Showing ' + shown.length + ' of ' + rows.length + ' steps');
    }

    /* ---------- camera (same as Mark Ready for Grafting) ---------- */
    var cam = null, camWait = false;
    function camOn() {
        if (typeof Html5Qrcode === 'undefined') { $('#gsMsg').text('Camera scanner could not load. Please check the internet and refresh.'); return; }
        $('#gsCode').trigger('blur');
        $('#gsCamBox').show();
        $('#gsCam').html('<i class="fa fa-stop"></i> Stop camera');
        camWait = false;
        cam = new Html5Qrcode('gsReader');
        cam.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 260, height: 160 } }, function (text) {
            if (camWait) { return; }
            camWait = true;
            try { cam.pause(true); } catch (e) {}
            if (navigator.vibrate) { navigator.vibrate(80); }
            $('#gsCamTxt').text(text + ' read. Pick the step below.');
            $('#gsCode').val(text);
            scan();
        }).catch(function (e) {
            $('#gsMsg').text('Camera not started: ' + (e && e.message ? e.message : e) + ' (the browser must allow the camera).');
            camOff();
        });
    }
    function camNext(txt) {
        if (!cam || !camWait) { return; }
        camWait = false;
        $('#gsCamTxt').text(txt || 'Point the camera at a tray barcode of the next bed.');
        try { cam.resume(); } catch (e) {}
    }
    function camOff() {
        var c = cam;
        cam = null; camWait = false;
        $('#gsCamBox').hide();
        $('#gsCam').html('<i class="fa fa-camera"></i> Camera');
        if (c) { c.stop().then(function () { c.clear(); }, function () { try { c.clear(); } catch (e) {} }); }
    }
    function focusCode() { if (!cam) { $('#gsCode').trigger('focus'); } }

    /* ---------- scan -> bed -> step ---------- */
    function stepRow(step, from, max, hint) {
        var off = max <= 0;
        return '<div class="gs-step' + (off ? ' off' : '') + '">' +
            '<div class="gs-what"><b>' + GF.esc(step === 'empty' ? 'Empty After Shifting' : from + ' → ' + STEPS[step]) + '</b><div class="muted small">' + hint + '</div></div>' +
            (step === 'empty' ? '<select class="form-control form-control-sm gs-from" title="Stage of the trays that became empty">' +
                '<option value="Hardening">from Hardening</option><option value="Clip Stick Removal">from Clip Stick Removal</option></select>' : '') +
            '<input type="number" class="form-control form-control-sm gs-n" min="1" ' + (step === 'empty' ? 'placeholder="Trays"' : 'value="' + max + '" max="' + max + '"') + (off ? ' disabled' : '') + '>' +
            '<button type="button" class="btn btn-sm ' + (step === 'empty' ? 'btn-light border' : 'btn-gf') + ' gsGo" data-step="' + step + '"' + (off ? ' disabled' : '') + '>' +
                '<i class="fa fa-' + (step === 'empty' ? 'minus-square-o' : 'check') + '"></i> ' + (step === 'empty' ? 'Mark empty' : 'Move') + '</button></div>';
    }

    function scan() {
        var code = $('#gsCode').val().trim();
        if (!code) { $('#gsMsg').text(cam ? 'Point the camera at a tray barcode.' : 'Please scan a tray, type its barcode or click Camera.'); return; }
        scanned = null;
        $('#gsMsg').text('');
        $('#gsResult').html('<div class="muted"><i class="fa fa-spinner fa-spin"></i> Finding tray…</div>');
        GF.post({ action: 'stage_scan', barcode: code }).done(function (r) {
            var t = scanned = r.data, s = t.stages, h = s['Hardening'], c = s['Clip Stick Removal'], rd = s['Readytosale'];
            var box = function (k, v) {
                return '<div class="gs-box' + (t.status === k ? ' me' : '') + '"><div class="k">' + NAMES[k] + '</div><div class="v">' + GF.n(v.trays) + ' trays</div>' +
                    '<div class="muted small">' + GF.n(v.plants) + ' plants' + (v.trays ? ' · ' + days(v.since) : '') + '</div></div>';
            };
            $('#gsResult').html('<div class="ld-card">' +
                '<div class="mb-1"><b class="mono">' + GF.esc(t.stockorder_no) + '</b> · ' + GF.pname(t) + ' <span class="muted">(' + GF.esc(t.client_name || t.clientid || '') + ')</span></div>' +
                '<div class="ld-grid">' +
                    '<div><div class="k">Tray</div><div class="v mono">' + GF.esc(t.barcode) + '</div></div>' +
                    '<div><div class="k">Now</div><div class="v">' + GF.esc(NAMES[t.status] || t.status) + '</div></div>' +
                    '<div><div class="k">Location</div><div class="v">' + GF.esc(t.location) + '</div></div>' +
                    '<div><div class="k">Polyhouse</div><div class="v">' + GF.esc(t.polyhouse) + '</div></div>' +
                    '<div><div class="k">Bed</div><div class="v">' + GF.esc(t.bed || 'No bed') + '</div></div>' +
                '</div>' +
                '<div class="gs-boxes">' + box('Hardening', h) + '<i class="fa fa-long-arrow-right"></i>' + box('Clip Stick Removal', c) + '<i class="fa fa-long-arrow-right"></i>' + box('Readytosale', rd) + '</div>' +
                stepRow('clip', 'Hardening', h.trays, h.trays ? 'Trays of this order in this bed now in Hardening (scanned tray first, then oldest).' : 'No tray in Hardening.') +
                stepRow('ready', 'Clip Stick Removal', c.trays, c.trays ? 'Only Ready to Sale trays can be loaded and dispatched.' : 'No tray in Clip Stick Removal.') +
                stepRow('empty', '', h.trays + c.trays > 1 ? 1 : 0, 'Trays emptied when plants were put together. The trays with the fewest plants are taken; their plants fill the empty places of the other trays.') +
                '<div class="d-flex align-items-center flex-wrap mt-2" style="gap:8px">' +
                    '<input type="text" class="form-control" id="gsRemark" maxlength="400" placeholder="Note (optional)" style="max-width:320px">' +
                    '<button type="button" class="btn btn-light border" id="gsReset">Scan another</button></div>' +
                '</div>');
            if (c.trays && !h.trays) { $('#gsResult .gs-from').val('Clip Stick Removal'); }
        }).fail(function (m) {
            $('#gsResult').empty();
            $('#gsMsg').text(m);
            if (cam) { camNext('Not taken: see the message. Point the camera at another tray.'); } else { $('#gsCode').trigger('focus').select(); }
        });
    }

    function go($btn) {
        if (!scanned) { return; }
        var step = $btn.data('step'), $row = $btn.closest('.gs-step'), n = parseInt($row.find('.gs-n').val(), 10) || 0;
        var from = step === 'empty' ? $row.find('.gs-from').val() : (step === 'clip' ? 'Hardening' : 'Clip Stick Removal');
        var have = scanned.stages[from].trays;
        if (n <= 0) { $('#gsMsg').text('Please enter the number of trays.'); $row.find('.gs-n').trigger('focus'); return; }
        if (n > have) { $('#gsMsg').text('Only ' + have + ' trays of this bed are in ' + from + '.'); return; }
        var msg = step === 'empty'
            ? n + ' trays of ' + scanned.stockorder_no + ' in ' + scanned.polyhouse + ' / ' + (scanned.bed || 'no bed') + ' (' + from + ') became empty?\nTheir plants go into the empty places of the other trays.'
            : 'Move ' + n + ' of ' + have + ' trays of ' + scanned.stockorder_no + ' in ' + scanned.polyhouse + ' / ' + (scanned.bed || 'no bed') + '\nfrom ' + from + ' to ' + STEPS[step] + '?';
        if (!confirm(msg)) { return; }
        $('#gsMsg').text('');
        $('#gsResult .gsGo').prop('disabled', true);
        GF.post({ action: 'stage_move', barcode: scanned.barcode, step: step, trays: n, from: from, remark: $('#gsRemark').val() || '' }).done(function (r) {
            GF.toast(r.message || 'Saved.');
            $('#gsCode').val(scanned.barcode);
            scan();
            loadBeds();
            load();
        }).fail(function (m) {
            $('#gsMsg').text(m);
            GF.toast(m, false);
            $('#gsResult .gsGo').prop('disabled', false);
        });
    }

    function undo(id) {
        var m = rows.filter(function (x) { return x.id === id; })[0];
        if (!m) { return; }
        var reason = prompt('Undo ' + (NAMES[m.from_status] || m.from_status) + ' → ' + (NAMES[m.to_status] || m.to_status) + ' of ' + m.stockorder_no + ', ' +
            (m.polyhouse_name || '') + ' / ' + (m.bed_no || 'no bed') + ' (' + m.trays + ' trays)?\nThe trays go back to ' + (NAMES[m.from_status] || m.from_status) + '.\n\nWhy?', '');
        if (reason === null) { return; }
        if (!reason.trim()) { GF.toast('Please write why it is undone.', false); return; }
        GF.post({ action: 'stage_undo', id: id, reason: reason.trim() }).done(function (r) {
            GF.toast(r.message || 'Undone.');
            load();
            loadBeds();
            if (scanned) { $('#gsCode').val(scanned.barcode); scan(); }
        }).fail(function (msg) { GF.toast(msg, false); });
    }

    $(function () {
        loadBeds();
        load();
        $('#bReload').on('click', loadBeds);
        $('#bSearch').on('input', renderBeds);
        $('#bStage').on('change', renderBeds);
        $('#btnReload').on('click', load);
        $('#fFrom, #fTo').on('change', load);
        $('#fSearch').on('input', render);
        $('#fState').on('change', render);
        $('#btnClear').on('click', function () {
            $('#fFrom, #fTo, #fSearch').val(''); $('#fState').val('Active');
            load();
        });
        $('#gsScan').on('click', scan);
        $('#gsCam').on('click', function () { if (cam) { camOff(); } else { camOn(); } });
        $('#gsCode').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); scan(); } });
        $('#gsResult').on('click', '.gsGo', function () { go($(this)); });
        $('#gsResult').on('click', '#gsReset', function () {
            scanned = null; $('#gsResult').empty(); $('#gsMsg').text(''); $('#gsCode').val(''); focusCode(); camNext();
        });
        $('#bBody').on('click', '.gsOpen', function () {
            $('#gsCode').val($(this).data('code'));
            scan();
            $('html, body').animate({ scrollTop: $('#gfStagePage').offset().top - 60 }, 200);
        });
        $('#gfBody').on('click', '.gsUndo', function () { undo(+$(this).data('id')); });
        setTimeout(focusCode, 300);
    });
})(jQuery);
