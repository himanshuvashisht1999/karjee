/* Grafting Process > Labour Allocation > Allocate (labour_allocate.php): simple mobile page.
 * Root / scion left to give for the order, grafting unit, labour (name or ID), trays, Save.
 * Each Save is its own row with one sticker per tray (print them on the Stickers page). */
(function ($) {
    'use strict';

    var $pg = $('#gfAllocPage'), order = String($pg.data('order')), date = String($pg.data('date'));
    var cur = null, picked = null, hi = -1;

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
        }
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
            picked = null;
            $('#laLabour').val(''); $('#laQty').val('');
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
        $('#laLabour').on('input', function () { picked = null; drop(); });
        $('#laLabour').on('keydown', function (e) {
            var $it = $('#laDrop .it[data-id]');
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (!$it.length) { return; }
                hi = Math.max(0, Math.min($it.length - 1, hi + (e.key === 'ArrowDown' ? 1 : -1)));
                $it.removeClass('on').eq(hi).addClass('on')[0].scrollIntoView({ block: 'nearest' });
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if ($it.length && hi >= 0) { pick(String($it.eq(hi).data('id'))); }
            }
        });
        $('#laDrop').on('mousedown touchstart', '.it[data-id]', function (e) { e.preventDefault(); pick(String($(this).data('id'))); });
        $('#laLabour').on('blur', function () { setTimeout(function () { $('#laDrop').hide(); }, 200); });
        $('#laQty').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); save(); } });
        $('#laSave').on('click', save);
    });
})(jQuery);
