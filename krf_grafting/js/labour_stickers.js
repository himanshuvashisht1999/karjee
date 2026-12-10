/* Grafting Process > Labour Allocation > Stickers (labour_stickers.php): allocation rows of one order, print tray stickers by QZ Tray.
 * Same script for Grafting Process > Allocated Trays (allocated_trays.php, data-mode="all"): rows of EVERY order for the dates picked,
 * with order + product columns, grafting unit / search filters and the same View / Print / delete. */
(function ($) {
    'use strict';

    var $pg = $('#gfStickerPage'), all = $pg.data('mode') === 'all', order = all ? '' : String($pg.data('order') || ''), rows = [], shown = [];
    var COLS = all ? 12 : 9;

    function load() {
        $('#stBody').html('<tr><td colspan="' + COLS + '" class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>');
        GF.post(all ? { action: 'sticker_list', from: $('#fFrom').val(), to: $('#fTo').val() } : { action: 'sticker_list', order: order }).done(function (r) {
            rows = r.data.rows;
            if (all) {   // grafting units in the rows, for the filter (choice kept)
                var u = {}, keep = $('#fUnit').val() || localStorage.getItem('gfAllocUnit') || '';
                (r.data.units || []).forEach(function (x) { u[x.id] = x.name; });     // all units of Polyhouse Master
                rows.forEach(function (x) { if (!u[x.grafting_unit_id]) { u[x.grafting_unit_id] = x.grafting_unit_name; } });   // + old units still in rows
                $('#fUnit').html('<option value="">All grafting units</option>' + Object.keys(u).map(function (k) { return '<option value="' + GF.esc(k) + '">' + GF.esc(u[k]) + '</option>'; }).join(''));
                if (u[keep]) { $('#fUnit').val(keep); }
            }
            render();
        }).fail(function (m) {
            $('#stBody').html('<tr><td colspan="' + COLS + '" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>');
        });
    }

    function render() {
        var q = all ? $('#fSearch').val().trim().toLowerCase() : '', unit = all ? $('#fUnit').val() : '', st = all ? $('#fPrint').val() : '';
        shown = rows.filter(function (x) {
            if (unit && String(x.grafting_unit_id) !== unit) { return false; }
            if (st === 'new' && +x.printed >= +x.given_trays) { return false; }
            if (st === 'printed' && +x.printed < +x.given_trays) { return false; }
            if (st === 'open' && +x.scanned >= +x.given_trays) { return false; }
            return !q || [x.labourid, x.labourname, x.stockorder_no, x.product_name, GF.ptext(x), x.grafting_unit_name].join(' ').toLowerCase().indexOf(q) >= 0;
        });
        var t = { g: 0, p: 0, s: 0 };
        $('#stBody').html(shown.map(function (x, i) {
                var left = +x.given_trays - +x.printed;
                t.g += +x.given_trays; t.p += +x.printed; t.s += +x.scanned;
                return '<tr data-id="' + x.id + '"><td class="num">' + (i + 1) + '</td><td>' + GF.d(x.alloc_date) + '</td><td class="mono">' + GF.esc(x.labourid) + '</td>' +
                    '<td><b>' + GF.esc(x.labourname || '') + '</b></td>' +
                    (all ? '<td class="mono"><b>' + GF.esc(x.stockorder_no) + '</b></td><td class="prod gp-pname" title="' + GF.esc(GF.ptext(x)) + '">' + GF.pname(x) + '</td>' : '') +
                    '<td>' + GF.esc(x.grafting_unit_name || '') + '</td>' +
                    '<td class="num"><b>' + GF.n(x.given_trays) + '</b></td>' +
                    '<td class="num">' + (left > 0 ? '<span class="bad">' + GF.n(x.printed) + '</span>' : GF.n(x.printed)) + '</td>' +
                    '<td class="num">' + (+x.scanned ? GF.n(x.scanned) : '<span class="muted">—</span>') + '</td>' +
                    (all ? '<td class="text-nowrap" title="' + GF.esc(x.created_at || '') + '">' + GF.esc(x.created_by || '') + '</td>' : '') +
                    '<td class="text-nowrap">' + (x.alloc_date >= GF.today() ? '<button type="button" class="btn btn-sm btn-gf stMore" title="Give more trays to ' + GF.esc(x.labourname || '') + ' on this row"><i class="fa fa-plus"></i> More</button> ' : '') +
                    '<button type="button" class="btn btn-sm btn-gf-o stView"><i class="fa fa-eye"></i> View</button> <button type="button" class="btn btn-sm btn-gf stPrint"><i class="fa fa-print"></i> Print</button>' +
                    (+x.scanned >= +x.given_trays ? '' : ' <button type="button" class="btn btn-sm btn-light border stDel" title="' + (+x.scanned ? 'Remove the trays not scanned' : 'Delete this allocation') + '"><i class="fa fa-trash"></i>' + (+x.scanned ? ' Not scanned' : '') + '</button>') + '</td></tr>';
            }).join('') || '<tr><td colspan="' + COLS + '" class="gf-empty">' + (all ? (rows.length ? 'Nothing matches the filters.' : 'No trays allocated in these days.') : 'No trays allocated for this order yet.') + '</td></tr>');
        if (all) {
            $('#stFoot').html(shown.length ? '<tr><td colspan="7">Total (' + shown.length + ' rows)</td><td class="num">' + GF.n(t.g) + '</td><td class="num">' + GF.n(t.p) + '</td><td class="num">' + GF.n(t.s) + '</td><td colspan="2"></td></tr>' : '');
            $('#gfCount').text('Showing ' + shown.length + ' of ' + rows.length + ' allocations · ' + GF.n(t.g) + ' trays · ' + GF.n(t.g - t.p) + ' stickers not printed · ' + GF.n(t.s) + ' scanned');
        }
    }

    function print(ids, onlyNew, trays) {   // trays: sticker ids ticked in the View popup (only those)
        GF.post({ action: 'sticker_print', ids: ids, only_new: onlyNew ? '1' : '', trays: trays || '' }).done(function (r) {
            qzPrint(r.data.tspl).then(function (printer) {
                GF.toast(r.data.count + ' stickers sent to ' + printer + '.');
                GF.post({ action: 'sticker_printed', ids: r.data.ids.join(',') }).always(load);
            }, function (e) {
                GF.toast('Stickers not printed: ' + (e && e.message ? e.message : e), false);
                load();
            });
        }).fail(function (m) { GF.toast(m, false); });
    }

    function qzConnect() {
        if (typeof qz === 'undefined') { return Promise.reject(new Error('QZ Tray library not loaded. Please refresh the page.')); }
        if (!qz.security.certHandler) {
            qz.security.setCertificatePromise(function (resolve, reject) {
                $.ajax({ url: '../krf-orderandsales/qz_certificate.txt', cache: false, dataType: 'text' }).then(resolve, reject);
            });
            qz.security.setSignaturePromise(function (toSign) {
                return function (resolve, reject) { $.post('../krf-orderandsales/qz_signer.php', { request: toSign }).then(resolve, reject); };
            });
        }
        if (qz.websocket.isActive()) { return Promise.resolve(); }
        return qz.websocket.connect({ usingSecure: window.location.protocol === 'https:', port: { secure: [8181], insecure: [8182] } })
            .catch(function () { throw new Error('QZ Tray is not running on this computer. Start QZ Tray and try again.'); });
    }

    function qzPrint(tspl) {
        return qzConnect().then(function () {
            var terms = ['TSC', 'LP 46', 'LP46', 'LP', 'Neo', 'Thermal'];
            var find = function (i) {
                if (i >= terms.length) { return qz.printers.getDefault(); }
                return qz.printers.find(terms[i]).then(function (f) {
                    return (Array.isArray(f) && f.length) ? f[0] : (typeof f === 'string' && f ? f : find(i + 1));
                }, function () { return find(i + 1); });
            };
            return find(0);
        }).then(function (printer) {
            if (!printer) { throw new Error('No label printer found.'); }
            var cfg = qz.configs.create(printer, { encoding: 'ISO-8859-1', forceRaw: true });
            return qz.print(cfg, [{ type: 'raw', format: 'command', data: tspl }]).then(function () { return printer; });
        });
    }

    /* ---------- + More: give more trays to the same row (same labour, order, unit, day); stickers only for the added trays ---------- */
    var mr = null;
    function moreModal() {
        if ($('#mrModal').length) { return; }
        $('body').append('<div class="modal fade gf-modal" id="mrModal" tabindex="-1" role="dialog" aria-hidden="true"><div class="modal-dialog" role="document"><div class="modal-content">' +
            '<div class="modal-header"><h5 class="modal-title">Give more trays</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>' +
            '<div class="modal-body"><div class="mb-2" id="mrInfo"></div>' +
            '<label for="mrQty"><b>More trays</b></label><input type="number" class="form-control form-control-lg" id="mrQty" min="1" step="1" inputmode="numeric" placeholder="0">' +
            '<div class="mt-1" id="mrHint"></div>' +
            '<label class="mt-2 mb-0"><input type="checkbox" id="mrPrint" checked> Print the new stickers now</label>' +
            '<div class="gf-msg gf-warn mt-2" id="mrMsg"></div></div>' +
            '<div class="modal-footer"><button type="button" class="btn btn-light border" data-dismiss="modal">Close</button>' +
            '<button type="button" class="btn btn-gf" id="mrSave"><i class="fa fa-plus"></i> Give more</button></div></div></div></div>');
        $('#mrModal').on('shown.bs.modal', function () { $('#mrQty').trigger('focus'); });
    }
    function more(id) {
        moreModal();
        mr = null;
        $('#mrInfo').html('<i class="fa fa-spinner fa-spin"></i> Loading…'); $('#mrQty').val(''); $('#mrHint').empty(); $('#mrMsg').text('');
        $('#mrSave').prop('disabled', true);
        $('#mrModal').modal('show');
        GF.post({ action: 'alloc_more', id: id, trays: 0 }).done(function (r) {
            mr = r.data;
            $('#mrInfo').html('<b>' + GF.esc(mr.labourname) + '</b> <span class="muted">(' + GF.esc(mr.labourid) + ')</span> · order <b>' + GF.esc(mr.stockorder_no) + '</b> · ' +
                GF.esc(mr.grafting_unit_name || '') + ' · ' + GF.d(mr.alloc_date) + '<br>Given now: <b>' + GF.n(mr.given_trays) + '</b> trays · Left to give in this order: <b>' +
                GF.n(mr.free_trays) + '</b> trays (' + GF.n(mr.free_plants) + ' plants)');
            $('#mrSave').prop('disabled', mr.free_trays <= 0);
            if (mr.free_trays <= 0) { $('#mrMsg').text('No plants are left to give in this order.'); }
        }).fail(function (m) { $('#mrInfo').empty(); $('#mrMsg').text(m); });
    }
    function moreHint() {
        if (!mr) { return; }
        var q = +$('#mrQty').val() || 0;
        $('#mrHint').html(!q ? '' : q > mr.free_trays ? '<span class="bad">Only ' + GF.n(mr.free_trays) + ' trays are left to give.</span>'
            : '<span class="ok-txt">' + GF.n(mr.given_trays) + ' + ' + GF.n(q) + ' = <b>' + GF.n(mr.given_trays + q) + '</b> trays · new stickers T' + (mr.given_trays + 1) + '–T' + (mr.given_trays + q) + '</span>');
    }
    function saveMore() {
        if (!mr) { return; }
        var v = $('#mrQty').val().trim();
        if (!/^\d+$/.test(v) || +v < 1) { $('#mrMsg').text('Please enter the trays.'); $('#mrQty').trigger('focus'); return; }
        if (+v > mr.free_trays) { $('#mrMsg').text('Only ' + GF.n(mr.free_trays) + ' trays are left to give.'); return; }
        var id = mr.id, doPrint = $('#mrPrint').is(':checked');
        $('#mrSave').prop('disabled', true);
        GF.post({ action: 'alloc_more', id: id, trays: v }).done(function (r) {
            $('#mrModal').modal('hide');
            GF.toast(r.message);
            if (doPrint) { print(String(id), true); } else { load(); }   // only the stickers not printed yet = the new ones
        }).fail(function (m) { $('#mrMsg').text(m); $('#mrSave').prop('disabled', false); });
    }

    /* ---------- View: the stickers of one row, drawn like the printed sticker ---------- */
    var viewId = 0, vRow = null, vSt = [];
    function d2(ymd) { var p = String(ymd || '').slice(0, 10).split('-'); return p.length === 3 ? p[2] + '-' + p[1] + '-' + p[0].slice(2) : '—'; }   // 10-12-26
    function who(name, id) { return (String(name || '').trim().split(/\s+/)[0] || '') + ' ' + (id || ''); }               // AARTI KRF-783
    function vState(t) { return t.scanned_at ? 'scanned' : (+t.print_count ? 'printed' : 'pending'); }
    function viewBar() {   // status filter + tick all, put above the grid once (both pages share the popup)
        if ($('#svBar').length) { return; }
        $('<div class="sv-bar" id="svBar">' +
            '<select class="form-control form-control-sm" id="svFilter" style="width:auto">' +
            '<option value="">All stickers</option><option value="pending">Pending (not printed)</option><option value="printed">Printed</option><option value="scanned">Scanned</option></select>' +
            '<label class="mb-0"><input type="checkbox" id="svAll"> Tick all shown</label>' +
            '<span class="muted" id="svSel"></span></div>').insertBefore('#svGrid');
        $('#svFilter').on('change', viewDraw);
        $('#svAll').on('change', function () { $('#svGrid .sv-chk').prop('checked', this.checked); viewSel(); });
        $('#svGrid').on('change', '.sv-chk', viewSel);
    }
    function viewSel() {
        var n = $('#svGrid .sv-chk:checked').length;
        $('#svSel').text(n + ' ticked');
        $('#svPrint').prop('disabled', !n).html('<i class="fa fa-print"></i> Print ticked (' + n + ')');
        var all = $('#svGrid .sv-chk');
        $('#svAll').prop('checked', all.length > 0 && n === all.length);
    }
    function viewDraw() {
        var a = vRow, f = $('#svFilter').val(), list = vSt.filter(function (t) { return !f || vState(t) === f; });
        $('#svGrid').html(list.map(function (t, i) {
            var st = vState(t);
            var state = st === 'scanned' ? '<span class="sv-ok"><i class="fa fa-check"></i> Scanned · ' + GF.esc(t.bedrackname || '') + (t.shelf_level ? ' L' + GF.esc(t.shelf_level) : '') + (+t.is_bonus ? ' · Bonus' : '') + '</span>'
                : (st === 'printed' ? '<span class="muted">Printed ' + t.print_count + '×</span>' : '<span class="bad">Pending</span>');
            return '<label class="sv-item"><div class="sv-label"><div class="sv-qr" id="svQr' + i + '"></div><div class="sv-txt">' +
                '<div>' + GF.esc(a.stockorder_no) + ' <b>' + GF.esc(t.barcode) + '</b></div><div>' + GF.esc(who(a.labourname, a.labourid)) + '</div><div>' + GF.esc(a.grafting_unit_name || '') + '</div>' +
                '<div title="G = grafting date, D = expected dispatch date">G:' + d2(a.alloc_date) + ' D:' + (a.dispatch_date ? d2(a.dispatch_date) : '—') + '</div></div></div>' +
                '<div class="sv-code"><input type="checkbox" class="sv-chk" value="' + t.id + '"' + (st === 'pending' ? ' checked' : '') + '> <b>' + GF.esc(t.barcode) + '</b> · ' + state + '</div></label>';
        }).join('') || '<div class="gf-empty">No stickers' + (f ? ' with this status' : '') + '.</div>');
        list.forEach(function (t, i) {
            if (typeof QRCode !== 'undefined') { new QRCode(document.getElementById('svQr' + i), { text: t.barcode, width: 64, height: 64, correctLevel: QRCode.CorrectLevel.M }); }
            else { $('#svQr' + i).text(t.barcode); }
        });
        viewSel();
    }
    function view(id) {
        viewId = id;
        viewBar();
        $('#svTitle').text('Stickers');
        $('#svInfo').empty();
        $('#svFilter').val('');
        $('#svGrid').html('<div class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</div>');
        $('#svModal').modal('show');
        GF.post({ action: 'sticker_view', id: id }).done(function (r) {
            vRow = r.data.row; vSt = r.data.stickers;
            var c = { pending: 0, printed: 0, scanned: 0 };
            vSt.forEach(function (t) { c[vState(t)]++; });
            $('#svTitle').text('Stickers · ' + who(vRow.labourname, vRow.labourid));
            $('#svInfo').html('Order <b>' + GF.esc(vRow.stockorder_no) + '</b> · ' + GF.esc(vRow.grafting_unit_name || '') + ' · ' + d2(vRow.alloc_date) + ' · <b>' + vSt.length + '</b> trays · ' +
                '<span class="bad">' + c.pending + ' pending</span> · ' + c.printed + ' printed · ' + c.scanned + ' scanned');
            viewDraw();
        }).fail(function (m) { $('#svGrid').html('<div class="gf-empty gf-warn">' + GF.esc(m) + '</div>'); });
    }

    $(function () {
        $('#stBody').on('click', '.stView', function () { view(String($(this).closest('tr').data('id'))); });
        $('#svPrint').on('click', function () {
            var t = $('#svGrid .sv-chk:checked').map(function () { return this.value; }).get();
            if (viewId && t.length) { print(String(viewId), false, t.join(',')); $('#svModal').modal('hide'); }
        });
        $('#svModal').on('hidden.bs.modal', load);
        if (!order && !all) { $('#stBody').html('<tr><td colspan="9" class="gf-empty gf-warn">No order picked.</td></tr>'); return; }
        load();
        if (all) {
            $('#fFrom, #fTo').on('change', load);
            $('#fSearch').on('input', render);
            $('#fPrint').on('change', render);
            $('#fUnit').on('change', function () { localStorage.setItem('gfAllocUnit', $(this).val() || ''); render(); });
            $('#btnClear').on('click', function () { $('#fSearch').val(''); $('#fPrint').val(''); $('#fUnit').val(''); localStorage.removeItem('gfAllocUnit'); render(); });
        }
        $('#stBody').on('click', '.stPrint', function () { print(String($(this).closest('tr').data('id')), false); });
        $('#stBody').on('click', '.stMore', function () { more(String($(this).closest('tr').data('id'))); });
        $(document).on('click', '#mrSave', saveMore);
        $(document).on('keydown', '#mrQty', function (e) { if (e.key === 'Enter') { e.preventDefault(); saveMore(); } });
        $(document).on('input', '#mrQty', moreHint);
        $('#stBody').on('click', '.stDel', function () {
            var x = rows.filter(function (r) { return +r.id === +$(this).closest('tr').data('id'); }.bind(this))[0];
            var msg = +x.scanned
                ? 'Remove the ' + (x.given_trays - x.scanned) + ' trays not scanned of ' + x.labourname + ' (' + GF.d(x.alloc_date) + ')? Their stickers will not work any more and the plants can be given again. The ' + x.scanned + ' scanned trays stay.'
                : 'Delete ' + x.given_trays + ' trays of ' + x.labourname + ' (' + GF.d(x.alloc_date) + ')? Its stickers will not work any more.';
            if (!window.confirm(msg)) { return; }
            GF.post({ action: 'alloc_delete', id: x.id }).done(function (r) { GF.toast(r.message); load(); }).fail(function (m) { GF.toast(m, false); });
        });
        $('#stAll').on('click', function () {
            var list = shown.filter(function (r) { return +r.printed < +r.given_trays; });
            if (!list.length) { GF.toast('Every sticker of the rows shown is printed.'); return; }
            print(list.map(function (r) { return r.id; }).join(','), true);
        });
    });
})(jQuery);
