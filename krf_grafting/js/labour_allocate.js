/* Grafting Process > Labour Allocation > Allocate (labour_allocate.php): simple mobile page.
 * Root / scion left to give for the order, grafting unit, labour (name or ID), trays, Save.
 * Each Save is its own row with one sticker per tray (print them on the Stickers page). */
(function ($) {
    'use strict';

    var $pg = $('#gfAllocPage'), order = String($pg.data('order')), date = String($pg.data('date'));
    var cur = null, picked = null, hi = -1, cam = null, histFor = '';   // histFor = labour whose history is shown

    function left() {
        var g = cur.stock.allocated;
        return { root: cur.stock.root_received - g, scion: cur.stock.scion_received - g, usable: cur.stock.usable - g };
    }

    function load(unit) {
        GF.post({ action: 'labour_detail', order: order, date: date, unit: unit || '' }).done(function (r) {
            cur = r.data;
            var s = left();
            $('#laRoot').text(GF.n(s.root)).toggleClass('bad', s.root <= 0);
            $('#laScion').text(GF.n(s.scion)).toggleClass('bad', s.scion <= 0);
            // day target per labour of the unit's location (Set Grafting Target); allocation day may be a later day
            $('#laTgtLbl').text(date === GF.today() ? 'Today\'s target' : 'Target ' + GF.d(date));
            $('#laTgt').html(cur.target !== null && cur.target !== undefined ? GF.n(cur.target) + ' <small>trays</small>' : '<small class="muted" title="No target in Set Grafting Target for this location and day">No target</small>');
            $('#laUnit').html(cur.units.map(function (u) { return '<option value="' + u.id + '">' + GF.esc(u.name) + '</option>'; }).join('')).val(cur.unit);
            if (picked && !cur.labours.some(function (l) { return l.labourid === picked.labourid; })) { picked = null; $('#laLabour').val(''); }
        }).fail(function (m) {
            $('#laMsg').text(m);
            $('#laSave').prop('disabled', true);
        });
    }

    function matches(q) {
        q = q.trim().toLowerCase();
        if (!q) { return []; }
        return cur.labours.filter(function (l) { return (l.labourid + ' ' + l.name).toLowerCase().indexOf(q) >= 0; }).sort(function (a, b) {
            var ea = a.labourid.toLowerCase() === q, eb = b.labourid.toLowerCase() === q;
            return ea !== eb ? (ea ? -1 : 1) : a.name.localeCompare(b.name);
        }).slice(0, 30);
    }

    function drop() {
        if (!cur) { return; }
        if (!$('#laLabour').val().trim()) { $('#laDrop').hide(); return; }
        var m = matches($('#laLabour').val());
        hi = m.length ? 0 : -1;
        $('#laDrop').html(m.map(function (l, i) {
            return '<div class="it' + (i === 0 ? ' on' : '') + '" data-id="' + GF.esc(l.labourid) + '"><span>' + GF.esc(l.name) +
                (l.trays ? ' <span class="muted">(' + l.trays + ' trays today)</span>' : '') + '</span><span class="id">' + GF.esc(l.labourid) + '</span></div>';
        }).join('') || '<div class="it muted">No labour found</div>').show();
    }

    function pick(id) {
        picked = cur.labours.filter(function (l) { return l.labourid === id; })[0] || null;
        $('#laDrop').hide();
        if (picked) {
            $('#laLabour').val(picked.name + ' (' + picked.labourid + ')');
            $('#laMsg').text('');
            $('#laQty').trigger('focus');
            history(picked);
        } else {
            histFor = ''; $('#laHist').hide().empty(); $('#laToday').hide().empty();
        }
    }

    /** Under Trays: what the picked labour already has on the allocation day (all orders) against the day target. */
    function todayLine(l, d) {
        if (!d) { $('#laToday').hide(); return; }
        var t = cur && cur.target !== null && cur.target !== undefined ? +cur.target : null, g = +d.given || 0;
        var txt = '<b>' + GF.esc(l.name) + '</b> ' + (d.date === GF.today() ? 'today' : 'on ' + GF.d(d.date)) + ': <b>' + GF.n(g) + '</b> trays given';
        if (t !== null) {
            txt += ' · target <b>' + GF.n(t) + '</b> · ' + (g < t ? '<span class="la-need">' + GF.n(t - g) + ' more to reach target</span>'
                : g === t ? '<span class="la-ok">target reached</span>' : '<span class="la-ok">' + GF.n(g - t) + ' above target (bonus)</span>');
        }
        $('#laToday').html(txt).show();
    }

    /* ---------- ID card: QR = EmployeeID (labourpayment ID card print) ---------- */
    /** Labour of this unit's location for a scanned ID card text; exact ID first, else an ID found inside the text. */
    function byCard(text) {
        var t = String(text || '').trim().toLowerCase();
        if (!t || !cur) { return null; }
        var hit = cur.labours.filter(function (l) { return String(l.labourid).toLowerCase() === t; })[0];
        if (!hit) {   // card text with more than the ID: take the longest labour ID found inside it as a whole word
            cur.labours.forEach(function (l) {
                var id = String(l.labourid).toLowerCase();
                if (id && new RegExp('(^|[^a-z0-9])' + id.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '([^a-z0-9]|$)').test(t) && (!hit || id.length > String(hit.labourid).length)) { hit = l; }
            });
        }
        return hit || null;
    }
    function cardRead(text) {
        var l = byCard(text);
        if (l) { pick(l.labourid); GF.toast(l.name + ' (' + l.labourid + ')'); return true; }
        picked = null;
        histFor = ''; $('#laHist').hide().empty(); $('#laToday').hide().empty();
        $('#laMsg').text('ID card ' + String(text).trim() + ' is not an active labour of this grafting unit\'s location.');
        return false;
    }
    function camOn() {
        if (typeof Html5Qrcode === 'undefined') { $('#laMsg').text('Camera scanner could not load. Please check the internet and refresh.'); return; }
        $('#laCamBox').show();
        $('#laCam').html('<i class="fa fa-stop"></i> Stop camera');
        $('#laCamTxt').removeClass('ok').text('Point the camera at the QR code on the ID card.');
        cam = new Html5Qrcode('laReader');
        cam.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 240, height: 240 } }, function (text) {
            if (cardRead(text)) { camOff(); }
            else { $('#laCamTxt').text(String(text).trim() + ': not a labour here. Try another card.'); }
        }).catch(function (e) {
            $('#laMsg').text('Camera not started: ' + (e && e.message ? e.message : e) + ' (the browser must allow the camera).');
            camOff();
        });
    }
    function camOff() {
        var c = cam;
        cam = null;
        $('#laCamBox').hide();
        $('#laCam').html('<i class="fa fa-id-card-o"></i> Scan ID card');
        if (c) { c.stop().then(function () { c.clear(); }, function () { try { c.clear(); } catch (e) {} }); }
    }

    /* ---------- last 5 days of the labour ---------- */
    function history(l) {
        var id = l.labourid;
        histFor = id;
        $('#laHist').show().html('<div class="muted"><i class="fa fa-spinner fa-spin"></i> Loading last 5 days of ' + GF.esc(l.name) + '…</div>');
        GF.post({ action: 'labour_history', labourid: id, date: date, unit: $('#laUnit').val() || '' }).done(function (r) {
            if (histFor !== id) { return; }
            todayLine(l, r.data.days[0]);
            var t = { g: 0, f: 0, tg: 0, b: 0 }, today = GF.today();
            var dash = '<span class="muted">—</span>';
            var body = r.data.days.map(function (d) {
                t.g += d.given; t.f += d.finished; t.tg += d.target || 0; t.b += d.bonus || 0;
                var wd = new Date(d.date + 'T00:00:00').toLocaleDateString('en-IN', { weekday: 'short' });
                return '<tr' + (d.date === today ? ' class="la-today"' : '') + ' title="' + GF.esc(d.orders ? 'Orders: ' + d.orders : 'No trays given') + '">' +
                    '<td class="text-nowrap">' + GF.d(d.date) + ' <span class="muted">' + wd + (d.date === today ? ' · today' : '') + '</span></td>' +
                    '<td class="num">' + (d.given ? '<b>' + GF.n(d.given) + '</b>' : dash) + '</td>' +
                    '<td class="num">' + (d.finished ? '<b>' + GF.n(d.finished) + '</b>' : dash) + '</td>' +
                    '<td class="num">' + (d.target !== null ? GF.n(d.target) : '<span class="muted" title="No target in Set Grafting Target">no target</span>') + '</td>' +
                    '<td class="num">' + (d.bonus === null ? dash : d.bonus > 0 ? '<span class="gf-badge full">+' + GF.n(d.bonus) + '</span>' :
                        (d.short > 0 ? '<span class="bad" title="Short of target">−' + GF.n(d.short) + '</span>' : '0')) + '</td></tr>';
            }).join('');
            $('#laHist').html('<h6><i class="fa fa-history"></i> Last 5 days · ' + GF.esc(l.name) + ' <span class="muted">(' + GF.esc(id) + ')</span></h6>' +
                '<div class="gf-table-wrap"><table class="gf-table gp-table gx-list la-htable"><thead><tr><th>Date</th><th class="num">Trays given</th><th class="num">Trays done</th>' +
                '<th class="num">Day target</th><th class="num">Bonus</th></tr></thead><tbody>' + body + '</tbody>' +
                '<tfoot><tr><td>Total</td><td class="num">' + GF.n(t.g) + '</td><td class="num">' + GF.n(t.f) + '</td><td class="num">' + GF.n(t.tg) + '</td><td class="num">' + GF.n(t.b) + '</td></tr></tfoot>' +
                '</table></div><div class="muted small">Done = trays finished and scanned on Tray Receive. Bonus = done − day target (Set Grafting Target); red = short of target.</div>');
        }).fail(function (m) { if (histFor === id) { $('#laHist').html('<span class="gf-warn">' + GF.esc(m) + '</span>'); } });
    }

    function save() {
        $('#laMsg').text('');
        if (!cur) { return; }
        var v = $('#laQty').val().trim(), c = cur.tray ? +cur.tray.cavity_count : 0, s = left();
        if (!$('#laUnit').val()) { $('#laMsg').text('Please pick the grafting unit.'); return; }
        if (!picked) { $('#laMsg').text('Please pick a labour from the list.'); $('#laLabour').trigger('focus'); return; }
        if (!/^\d+$/.test(v) || +v < 1) { $('#laMsg').text('Please enter the trays.'); $('#laQty').trigger('focus'); return; }
        if (c && +v * c > s.usable) {
            $('#laMsg').text('Only ' + GF.n(Math.max(0, Math.floor(s.usable / c))) + ' trays (' + GF.n(Math.max(0, s.usable)) + ' plants) are left to give.');
            return;
        }
        $('#laSave').prop('disabled', true);
        GF.post({ action: 'labour_add', order: order, unit: $('#laUnit').val(), date: date, labourid: picked.labourid, trays: v }).done(function (r) {
            GF.toast(r.message || 'Saved.');
            var was = picked;
            picked = null;
            $('#laLabour').val(''); $('#laQty').val('');
            if (was) { history(was); }   // history stays, with today's trays added
            load($('#laUnit').val());
            $('#laLabour').trigger('focus');
        }).fail(function (m) {
            $('#laMsg').text(m);
        }).always(function () { $('#laSave').prop('disabled', false); });
    }

    $(function () {
        if (!order) { $('#laMsg').text('No order picked. Please open this page from Labour Allocation.'); $('#laSave').prop('disabled', true); return; }
        load();
        $('#laUnit').on('change', function () { load($(this).val()); });
        $('#laLabour').on('input', function () { picked = null; histFor = ''; $('#laHist').hide().empty(); $('#laToday').hide().empty(); drop(); });
        $('#laCam').on('click', function () { if (cam) { camOff(); } else { camOn(); } });
        $('#laLabour').on('keydown', function (e) {
            var $it = $('#laDrop .it[data-id]');
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (!$it.length) { return; }
                hi = Math.max(0, Math.min($it.length - 1, hi + (e.key === 'ArrowDown' ? 1 : -1)));
                $it.removeClass('on').eq(hi).addClass('on')[0].scrollIntoView({ block: 'nearest' });
            } else if (e.key === 'Enter') {
                e.preventDefault();
                var card = byCard($(this).val());
                if (card && String(card.labourid).toLowerCase() === $(this).val().trim().toLowerCase()) { pick(card.labourid); return; }   // scanned / typed ID
                if ($it.length && hi >= 0) { pick(String($it.eq(hi).data('id'))); }
                else if ($(this).val().trim()) { cardRead($(this).val()); }
            }
        });
        $('#laDrop').on('mousedown touchstart', '.it[data-id]', function (e) { e.preventDefault(); pick(String($(this).data('id'))); });
        $('#laLabour').on('blur', function () { setTimeout(function () { $('#laDrop').hide(); }, 200); });
        $('#laQty').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); save(); } });
        $('#laSave').on('click', save);
    });
})(jQuery);
