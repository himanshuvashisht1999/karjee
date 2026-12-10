/* New Grafting module: Grafting Demands page (demand_list.php). */
(function ($) {
    'use strict';

    var rows = [], shown = [], cur = null, rc = null;

    /** Where a demand is: cancel / pending (sent, not received) / partly sent (received so far, beds still to send) / received / alloc / open. */
    function stage(x) {
        if (x.status === 'Cancelled') { return 'cancel'; }
        if (+x.pending_trays > 0) { return 'pending'; }
        if (+x.root_sent + +x.scion_sent > 0) { return +x.beds_left > 0 ? 'partly' : 'received'; }
        if (+x.root_alloc + +x.scion_alloc > 0) { return 'alloc'; }
        return 'open';
    }
    var STAGE = {
        cancel: ['cancel', 'Cancelled'], pending: ['pend', 'Pending for receiving'], partly: ['part', 'Partly sent'], received: ['full', 'Received'],
        alloc: ['part', 'Allocated'], open: ['none', 'Not allocated']
    };

    function load() {
        $('#gfBody').html('<tr><td colspan="16" class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>');
        GF.post({ action: 'demands', by: 'demand', from: $('#fFrom').val(), to: $('#fTo').val() }).done(function (r) {
            rows = r.data.demands;
            render();
            GF.fitTable();
        }).fail(function (m) {
            $('#gfBody').html('<tr><td colspan="16" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>');
        });
    }

    /** Product like the Grafting Plan: crop in bold, then "(Root: X · Scion: Y)" smaller. */
    function pname(x) {
        if (!x.crop) { return GF.esc(x.display_name || x.product_name || ''); }
        var bits = [];
        if (x.root_name) { bits.push('Root: ' + GF.esc(x.root_name)); }
        if (x.scion_name) { bits.push('Scion: ' + GF.esc(x.scion_name)); }
        return GF.esc(x.crop) + (bits.length ? ' <span class="gp-rs">(' + bits.join(' · ') + ')</span>' : '');
    }

    function render() {
        var q = $('#fSearch').val().trim().toLowerCase(), st = $('#fStatus').val(), html = [], t = { r: 0, s: 0, rs: 0, ss: 0, rr: 0, sr: 0 };
        shown = rows.filter(function (x) {
            if (st && stage(x) !== st) { return false; }
            if (q && [x.demand_no, x.stockorder_no, x.product_name, x.display_name, x.client_name, x.psono].join(' ').toLowerCase().indexOf(q) < 0) { return false; }
            return true;
        });
        shown.forEach(function (x, i) {
            var sg = stage(x), cancelled = sg === 'cancel', b = STAGE[sg];
            var tip = cancelled ? 'Cancelled: ' + (x.cancel_reason || '') + ' — ' + (x.cancelled_by || '') + ', ' + GF.d(x.cancelled_at) : (x.remark || '');
            var cli = x.client_name || x.clientid || '';
            html.push('<tr class="gd-row' + (sg === 'pending' ? ' main' : '') + (cancelled ? ' out' : '') + '" data-id="' + x.id + '"' + (sg === 'pending' ? ' title="Click to receive"' : '') + '>' +
                '<td class="num">' + (i + 1) + '</td>' +
                '<td class="mono" title="' + GF.esc(tip) + '"><b>' + GF.esc(x.demand_no) + '</b></td>' +
                '<td>' + GF.d(x.demand_date) + '</td>' +
                '<td><span class="gf-date">' + GF.d(x.grafting_date) + '</span></td>' +
                '<td class="gp-oc" title="' + GF.esc(x.stockorder_no + ' · ' + cli) + '"><b class="mono">' + GF.esc(x.stockorder_no) + '</b> <span class="gp-ocl">· ' + GF.esc(cli) + '</span></td>' +
                '<td class="prod gp-pname" title="' + GF.esc(x.display_name || x.product_name) + '">' + pname(x) + '</td>' +
                '<td>' + GF.esc(x.grafting_unit_name || '') + '</td>' +
                '<td class="num bl gp-tr">' + GF.n(x.root_qty) + '</td>' +
                '<td class="num gp-tr" title="' + GF.n(x.root_sent_trays) + ' trays">' + (+x.root_sent ? GF.n(x.root_sent) : '—') + '</td>' +
                '<td class="num gp-tr"><b>' + (+x.root_received ? GF.n(x.root_received) : '—') + '</b></td>' +
                '<td class="num bl gp-ts">' + GF.n(x.scion_qty) + '</td>' +
                '<td class="num gp-ts" title="' + GF.n(x.scion_sent_trays) + ' trays">' + (+x.scion_sent ? GF.n(x.scion_sent) : '—') + '</td>' +
                '<td class="num gp-ts"><b>' + (+x.scion_received ? GF.n(x.scion_received) : '—') + '</b></td>' +
                '<td><span class="gf-badge ' + b[0] + '">' + b[1] + '</span>' + (sg === 'pending' ? ' <span class="muted">' + GF.n(x.pending_trays) + ' trays</span>' : '') +
                    (sg === 'partly' ? ' <span class="muted" title="Received so far; these allocated beds are not sent from the polyhouse yet">' + GF.n(x.beds_left) + (+x.beds_left === 1 ? ' bed' : ' beds') + ', ' + GF.n(x.trays_left) + ' trays to come</span>' : '') + '</td>' +
                '<td>' + GF.esc(x.created_by) + '</td>' +
                '<td>' + (sg === 'pending' ? '<button type="button" class="btn btn-gf btn-sm py-0 btnRcv"><i class="fa fa-check"></i> Receive</button>' :
                    (sg === 'open' ? '<button type="button" class="btn btn-outline-danger btn-sm py-0 btnCancel"><i class="fa fa-ban"></i> Cancel</button>' : '')) + '</td></tr>');
            if (!cancelled) {
                t.r += +x.root_qty; t.s += +x.scion_qty; t.rs += +x.root_sent; t.ss += +x.scion_sent; t.rr += +x.root_received; t.sr += +x.scion_received;
            }
        });
        if (!shown.length) {
            html.push('<tr><td colspan="16" class="gf-empty">' + (rows.length ? 'No demand matches the filters.' : 'No demand yet. Make one from the Grafting Plan.') + '</td></tr>');
            $('#gfFoot').empty();
        } else {
            $('#gfFoot').html('<tr><td colspan="7">Total (not cancelled)</td>' +
                '<td class="num bl">' + GF.n(t.r) + '</td><td class="num">' + GF.n(t.rs) + '</td><td class="num">' + GF.n(t.rr) + '</td>' +
                '<td class="num bl">' + GF.n(t.s) + '</td><td class="num">' + GF.n(t.ss) + '</td><td class="num">' + GF.n(t.sr) + '</td><td colspan="3"></td></tr>');
        }
        $('#gfBody').html(html.join(''));
        $('#gfCount').text('Showing ' + shown.length + ' of ' + rows.length + ' demands');
    }

    function download() {
        var out = [['Sr.', 'Demand no.', 'Demand date', 'Grafting date', 'Grafting unit', 'Order no.', 'Product', 'Client', 'Order qty', 'Plants to graft',
            'Root demand', 'Root sent', 'Root received', 'Scion demand', 'Scion sent', 'Scion received',
            'Stage', 'Note', 'Made by', 'Made on', 'Cancelled by', 'Cancel reason']];
        shown.forEach(function (x, i) {
            out.push([i + 1, x.demand_no, GF.d(x.demand_date), GF.d(x.grafting_date), x.grafting_unit_name, x.stockorder_no, x.display_name || x.product_name, x.client_name || x.clientid, x.order_qty,
                x.total_qty, x.root_qty, x.root_sent, x.root_received, x.scion_qty, x.scion_sent, x.scion_received,
                STAGE[stage(x)][1], x.remark, x.created_by, x.created_at, x.cancelled_by, x.cancel_reason]);
        });
        GF.csv('grafting_demands.csv', out);
    }

    // ----- Receive popup -----
    function openReceive(id) {
        rc = null;
        $('#rcNo').text(''); $('#rcInfo').text(''); $('#rcCards').empty(); $('#rcPast').empty(); $('#rcMsg').text('');
        $('#rcBeds').html('<div class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</div>');
        $('#rcRoot, #rcScion, #rcRemark').val('');
        $('#rcSave').prop('disabled', true);
        $('#rcvModal').modal('show');
        GF.post({ action: 'receive_detail', id: id }).done(function (r) {
            var d = r.data.demand;
            rc = { id: d.id, sent: { Root: [0, 0], Scion: [0, 0] } };
            r.data.pending.forEach(function (p) { rc.sent[p.roottype][0] += +p.trays; rc.sent[p.roottype][1] += +p.plants; });
            $('#rcNo').text(d.demand_no);
            $('#rcInfo').html('<b>' + GF.esc(d.stockorder_no) + '</b> · ' + GF.esc(d.product_name) + ' <span class="muted">(' + GF.esc(d.client_name || d.clientid) + ')</span> · Demand date <b>' +
                GF.d(d.demand_date) + '</b> · Grafting date <b>' + GF.d(d.grafting_date) + '</b> · ' + GF.esc(d.grafting_unit_name || ''));
            $('#rcBeds').html(r.data.pending.length ? '<table class="gf-mini"><thead><tr><th>Type</th><th>Polyhouse</th><th>Bed</th><th class="num">Trays</th><th class="num">Plants</th><th>Tray barcodes</th><th>Sent by</th></tr></thead><tbody>' +
                r.data.pending.map(function (p) {
                    return '<tr><td class="' + (p.roottype === 'Root' ? 'gf-side-root' : 'gf-side-scion') + '">' + GF.esc(p.roottype) + '</td><td>' + GF.esc(p.polyhouse) + '</td><td>' + GF.esc(p.bed || '—') + '</td>' +
                        '<td class="num">' + GF.n(p.trays) + '</td><td class="num">' + GF.n(p.plants) + '</td><td class="mono">' + GF.esc(p.first_barcode) + (p.last_barcode !== p.first_barcode ? ' … ' + GF.esc(p.last_barcode) : '') + '</td>' +
                        '<td>' + GF.esc(p.sent_by || '') + ' <span class="muted">' + GF.d(p.sent_at) + ' ' + String(p.sent_at || '').substr(11, 5) + '</span></td></tr>';
                }).join('') + '</tbody></table>' : '<div class="muted">Nothing is waiting to be received.</div>');
            $('#rcRoot').val(rc.sent.Root[1]).prop('disabled', !rc.sent.Root[1]);
            $('#rcScion').val(rc.sent.Scion[1]).prop('disabled', !rc.sent.Scion[1]);
            $('#rcPast').html(r.data.receipts.length ? '<div class="muted small">Received before: ' + r.data.receipts.map(function (x) {
                return 'root ' + GF.n(x.received_root_plants) + ', scion ' + GF.n(x.received_scion_plants) + ' by ' + GF.esc(x.received_by) + ' on ' + GF.d(x.received_at);
            }).join(' · ') + '</div>' : '');
            checkReceive();
            setTimeout(function () { $('#rcRoot:enabled, #rcScion:enabled').first().trigger('focus').select(); }, 400);
        }).fail(function (m) { $('#rcBeds').html('<div class="gf-empty gf-warn">' + GF.esc(m) + '</div>'); });
    }

    function checkReceive() {
        if (!rc) { return 'Loading…'; }
        var got = { Root: $('#rcRoot').val(), Scion: $('#rcScion').val() }, m = [];
        var card = function (side) {
            var s = rc.sent[side], g = +got[side] || 0, d = g - s[1];
            return '<div class="al-card ' + side.toLowerCase() + '"><div class="al-card-t">' + side + '</div>' +
                '<div><div class="k">Sent</div><div class="v">' + GF.n(s[1]) + '</div><div class="muted small">' + GF.n(s[0]) + ' trays</div></div>' +
                '<div><div class="k">Received</div><div class="v">' + GF.n(g) + '</div></div>' +
                '<div><div class="k">Difference</div><div class="v">' + (d === 0 ? '<span class="ok-txt">Same</span>' : (d > 0 ? '+' : '−') + GF.n(Math.abs(d))) + '</div></div></div>';
        };
        $('#rcCards').html(card('Root') + card('Scion'));
        ['Root', 'Scion'].forEach(function (side) {
            var v = got[side], n = +v;
            if (!rc.sent[side][1]) { return; }
            if (v === '' || n < 0 || Math.floor(n) !== n) { m.push('Enter the ' + side.toLowerCase() + ' plants received (0 or more).'); }
            else if (n > rc.sent[side][1]) { m.push(side + ' received cannot be more than sent (' + GF.n(rc.sent[side][1]) + ').'); }
        });
        if (!rc.sent.Root[1] && !rc.sent.Scion[1]) { m.push('Nothing is waiting to be received.'); }
        var err = m.join('\n');
        $('#rcMsg').text(err);
        $('#rcSave').prop('disabled', !!err);
        return err;
    }

    function saveReceive() {
        var err = checkReceive();
        if (err) { return; }
        $('#rcSave').prop('disabled', true);
        GF.post({ action: 'receive_demand', id: rc.id, root_qty: $('#rcRoot').val() || 0, scion_qty: $('#rcScion').val() || 0, remark: $('#rcRemark').val() }).done(function (r) {
            $('#rcvModal').modal('hide');
            GF.toast(r.message || 'Received.');
            load();
        }).fail(function (m) { $('#rcMsg').text(m); GF.toast(m, false); $('#rcSave').prop('disabled', false); });
    }

    $(function () {
        load();
        $('#gfBody').on('click', 'tr.main', function (e) {
            if ($(e.target).closest('.btnCancel').length) { return; }
            openReceive($(this).data('id'));
        });
        $('#rcRoot, #rcScion').on('input', checkReceive);
        $('#rcSave').on('click', saveReceive);
        $('#rcvModal').on('keydown', 'input', function (e) { if (e.key === 'Enter') { e.preventDefault(); saveReceive(); } });
        $('#fFrom, #fTo').on('change', load);
        $('#fSearch').on('input', render);
        $('#fStatus').on('change', render);
        $('#btnClear').on('click', function () {
            var reload = $('#fFrom').val() || $('#fTo').val();
            $('#fFrom, #fTo, #fSearch').val(''); $('#fStatus').val('');
            if (reload) { load(); } else { render(); }
        });
        $('#btnDownload').on('click', download);
        $('#gfBody').on('click', '.btnCancel', function () {
            var id = String($(this).closest('tr').data('id'));
            cur = rows.filter(function (x) { return String(x.id) === id; })[0];
            if (!cur) { return; }
            $('#cnNo').text(cur.demand_no);
            $('#cnInfo').html('<b>' + GF.esc(cur.stockorder_no) + '</b> · ' + GF.esc(cur.product_name) + '<br>' + GF.n(cur.total_qty) +
                ' plants, grafting date ' + GF.d(cur.grafting_date) + ' (root ' + GF.n(cur.root_qty) + ', scion ' + GF.n(cur.scion_qty) + ')');
            $('#cnReason').val('');
            $('#cnSave').prop('disabled', false);
            $('#cancelModal').modal('show');
            setTimeout(function () { $('#cnReason').trigger('focus'); }, 400);
        });
        $('#cnSave').on('click', function () {
            var reason = $('#cnReason').val().trim();
            if (!reason) { GF.toast('Please write why the demand is cancelled.', false); return; }
            $('#cnSave').prop('disabled', true);
            GF.post({ action: 'cancel_demand', id: cur.id, reason: reason }).done(function (r) {
                $('#cancelModal').modal('hide');
                GF.toast(r.message || 'Demand cancelled.');
                load();
            }).fail(function (m) { GF.toast(m, false); $('#cnSave').prop('disabled', false); });
        });
    });
})(jQuery);
