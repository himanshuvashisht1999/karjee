/* Grafting Process > Labour Allocation > Stickers (labour_stickers.php): allocation rows of one order, print tray stickers by QZ Tray. */
(function ($) {
    'use strict';

    var order = String($('#gfStickerPage').data('order')), rows = [];

    function load() {
        GF.post({ action: 'sticker_list', order: order }).done(function (r) {
            rows = r.data.rows;
            $('#stBody').html(rows.map(function (x, i) {
                var left = +x.given_trays - +x.printed;
                return '<tr data-id="' + x.id + '"><td class="num">' + (i + 1) + '</td><td>' + GF.d(x.alloc_date) + '</td><td class="mono">' + GF.esc(x.labourid) + '</td>' +
                    '<td><b>' + GF.esc(x.labourname || '') + '</b></td><td>' + GF.esc(x.grafting_unit_name || '') + '</td>' +
                    '<td class="num"><b>' + GF.n(x.given_trays) + '</b></td>' +
                    '<td class="num">' + (left > 0 ? '<span class="bad">' + GF.n(x.printed) + '</span>' : GF.n(x.printed)) + '</td>' +
                    '<td class="num">' + (+x.scanned ? GF.n(x.scanned) : '<span class="muted">—</span>') + '</td>' +
                    '<td class="text-nowrap"><button type="button" class="btn btn-sm btn-gf-o stView"><i class="fa fa-eye"></i> View</button> <button type="button" class="btn btn-sm btn-gf stPrint"><i class="fa fa-print"></i> Print</button>' +
                    (+x.scanned >= +x.given_trays ? '' : ' <button type="button" class="btn btn-sm btn-light border stDel" title="' + (+x.scanned ? 'Remove the trays not scanned' : 'Delete this allocation') + '"><i class="fa fa-trash"></i>' + (+x.scanned ? ' Not scanned' : '') + '</button>') + '</td></tr>';
            }).join('') || '<tr><td colspan="9" class="gf-empty">No trays allocated for this order yet.</td></tr>');
        }).fail(function (m) {
            $('#stBody').html('<tr><td colspan="9" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>');
        });
    }

    function print(ids, onlyNew) {
        GF.post({ action: 'sticker_print', ids: ids, only_new: onlyNew ? '1' : '' }).done(function (r) {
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

    /* ---------- View: the stickers of one row, drawn like the printed sticker ---------- */
    var viewId = 0;
    function view(id) {
        viewId = id;
        $('#svTitle').text('Stickers');
        $('#svInfo').empty();
        $('#svGrid').html('<div class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</div>');
        $('#svModal').modal('show');
        GF.post({ action: 'sticker_view', id: id }).done(function (r) {
            var a = r.data.row, st = r.data.stickers;
            $('#svTitle').text('Stickers · ' + a.labourname + ' (' + a.labourid + ')');
            $('#svInfo').html('Order <b>' + GF.esc(a.stockorder_no) + '</b> · ' + GF.esc(a.grafting_unit_name || '') + ' · ' + GF.d(a.alloc_date) + ' · <b>' + st.length + '</b> trays');
            $('#svGrid').html(st.map(function (t, i) {
                var state = t.scanned_at ? '<span class="sv-ok"><i class="fa fa-check"></i> Scanned · ' + GF.esc(t.bedrackname || '') + (t.shelf_level ? ' L' + GF.esc(t.shelf_level) : '') + (+t.is_bonus ? ' · Bonus' : '') + '</span>'
                    : (+t.print_count ? '<span class="muted">Printed ' + t.print_count + '×</span>' : '<span class="bad">Not printed</span>');
                return '<div class="sv-item"><div class="sv-label"><div class="sv-qr" id="svQr' + i + '"></div><div class="sv-txt">' +
                    '<div>' + GF.esc(a.stockorder_no) + ' <b>' + GF.esc(t.barcode) + '</b> T' + t.tray_no + '/' + a.given_trays + '</div><div>' + GF.esc(a.labourname || '') + '</div><div>' + GF.esc(a.grafting_unit_name || '') + '</div>' +
                    '<div title="G = grafting date, D = expected dispatch date">G:' + GF.d(a.alloc_date) + ' D:' + (a.dispatch_date ? GF.d(a.dispatch_date) : '—') + '</div></div></div>' +
                    '<div class="sv-code"><b>' + GF.esc(t.barcode) + '</b> · ' + state + '</div></div>';
            }).join('') || '<div class="gf-empty">No stickers.</div>');
            st.forEach(function (t, i) {
                if (typeof QRCode !== 'undefined') { new QRCode(document.getElementById('svQr' + i), { text: t.barcode, width: 64, height: 64, correctLevel: QRCode.CorrectLevel.M }); }
                else { $('#svQr' + i).text(t.barcode); }
            });
        }).fail(function (m) { $('#svGrid').html('<div class="gf-empty gf-warn">' + GF.esc(m) + '</div>'); });
    }

    $(function () {
        $('#stBody').on('click', '.stView', function () { view(String($(this).closest('tr').data('id'))); });
        $('#svPrint').on('click', function () { if (viewId) { print(String(viewId), false); } });
        $('#svModal').on('hidden.bs.modal', load);
        if (!order) { $('#stBody').html('<tr><td colspan="9" class="gf-empty gf-warn">No order picked.</td></tr>'); return; }
        load();
        $('#stBody').on('click', '.stPrint', function () { print(String($(this).closest('tr').data('id')), false); });
        $('#stBody').on('click', '.stDel', function () {
            var x = rows.filter(function (r) { return +r.id === +$(this).closest('tr').data('id'); }.bind(this))[0];
            var msg = +x.scanned
                ? 'Remove the ' + (x.given_trays - x.scanned) + ' trays not scanned of ' + x.labourname + ' (' + GF.d(x.alloc_date) + ')? Their stickers will not work any more and the plants can be given again. The ' + x.scanned + ' scanned trays stay.'
                : 'Delete ' + x.given_trays + ' trays of ' + x.labourname + ' (' + GF.d(x.alloc_date) + ')? Its stickers will not work any more.';
            if (!window.confirm(msg)) { return; }
            GF.post({ action: 'alloc_delete', id: x.id }).done(function (r) { GF.toast(r.message); load(); }).fail(function (m) { GF.toast(m, false); });
        });
        $('#stAll').on('click', function () {
            if (!rows.length) { return; }
            print(rows.map(function (r) { return r.id; }).join(','), true);
        });
    });
})(jQuery);
