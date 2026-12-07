/* Open Sale Demand: shared helpers (window.OSD). Uses the grafting helpers (window.GF) with this module's ajax file. */
(function ($) {
    'use strict';

    GF.ajaxUrl = 'ajax/osd_ajax.php';

    var OSD = {
        money: function (n) { return (+n || 0).toLocaleString('en-IN', { minimumFractionDigits: 0, maximumFractionDigits: 2 }); },

        stageBadge: function (s) {
            var cls = { 'To load': 'none', 'Part loaded': 'part', 'To receive': 'pend', 'Received': 'full', 'Closed': 'part', 'Cancelled': 'cancel' }[s] || 'none';
            return '<span class="gf-badge ' + cls + '">' + GF.esc(s) + '</span>';
        },

        /** Loaded / received / lost / waiting plants and trays and beds of a demand (cancelled beds left out of beds). */
        loaded: function (d) {
            var t = { plants: 0, trays: 0, beds: 0, done: 0, rp: 0, rt: 0, lt: 0, st: 0, sp: 0 };
            d.beds.forEach(function (b) {
                t.rp += b.received_plants || 0; t.rt += b.received_trays || 0; t.lt += b.lost_trays || 0;
                t.st += b.sent_trays || 0; t.sp += b.sent_plants || 0;
                if (b.loaded_at) { t.plants += +b.loaded_plants || 0; t.trays += +b.loaded_trays || 0; }
                if (b.status !== 'Active') { return; }
                t.beds++;
                if (b.loaded_at) { t.done++; }
            });
            return t;
        },

        tripText: function (d) {
            if (!d.trip_no) { return ''; }
            return '<i class="fa fa-truck"></i> ' + GF.esc(d.vehicle_name || '') + ' · ' + GF.esc(d.trip_no) + ' · ' + GF.n(d.freight_km) + ' km · Rs ' + OSD.money(d.freight_amount);
        },

        /** Head of a demand popup: where from, what, where to. */
        info: function (d) {
            var cell = function (k, v) { return '<div><div class="k">' + k + '</div><div class="v">' + v + '</div></div>'; };
            return '<div class="os-info">' +
                cell('Demand date', GF.d(d.demand_date)) +
                cell('From', GF.esc(d.location_name || '') + ' / ' + GF.esc(d.polyhouse_name || '')) +
                cell('Product', GF.esc(d.crop_name || '')) +
                cell('Variety', GF.esc(d.product_name || '')) +
                cell('To open sale centre', '<b>' + GF.esc(d.centre_name || '') + '</b>') +
                cell('Demand', GF.n(d.total_plants) + ' plants · ' + GF.n(d.total_trays) + ' trays') +
                '</div>' +
                (d.trip_no ? '<div class="os-trip">' + OSD.tripText(d) + '</div>' : '') +
                (d.remark ? '<div class="muted mt-1">Remark: ' + GF.esc(d.remark) + '</div>' : '') +
                (d.cancel_reason ? '<div class="mt-1 bad">' + (d.status === 'Closed' ? 'Closed' : 'Cancelled') + ' by ' + GF.esc(d.cancelled_by) + ' on ' +
                    GF.d(d.cancelled_at) + ': ' + GF.esc(d.cancel_reason) + '</div>' : '');
        },

        /** Beds of a demand with loading state. opts: hit (bed id to mark). */
        bedsTable: function (d, opts) {
            opts = opts || {};
            var body = d.beds.map(function (b) {
                var st;
                if (b.loaded_at) {
                    st = '<span class="ok-txt"><i class="fa fa-truck"></i> ' + GF.n(b.loaded_trays) + ' trays (' + GF.n(b.loaded_plants) + ' plants) sent</span>' +
                        '<div class="muted small">' + GF.esc(b.loaded_by) + ', ' + GF.d(b.loaded_at) + ' ' + String(b.loaded_at).substr(11, 5) + ' · scanned ' + GF.esc(b.scanned_barcode) + '</div>' +
                        '<div class="small">' + (b.sent_trays ? '<span class="gf-badge pend">' + GF.n(b.sent_trays) + ' to receive</span> ' : '') +
                        (b.received_trays ? '<span class="gf-badge full">' + GF.n(b.received_trays) + ' received</span> ' : '') +
                        (b.lost_trays ? '<span class="gf-badge cancel">' + GF.n(b.lost_trays) + ' lost</span>' : '') + '</div>';
                } else if (b.status !== 'Active') {
                    st = '<span class="gf-badge cancel">Cancelled</span>';
                } else {
                    st = '<span class="gf-badge none">Scan one tray</span>';
                }
                return '<tr class="' + (opts.hit === b.id ? 'ld-hit' : '') + (b.status !== 'Active' ? ' out' : '') + '">' +
                    '<td class="al-bed">' + GF.esc(b.bed || 'No bed') + '</td>' +
                    '<td class="num">' + b.tray_size + '</td>' +
                    '<td class="num"><b>' + GF.n(b.alloc_qty) + '</b><div class="muted small">' + GF.n(b.alloc_trays) + ' trays</div></td>' +
                    '<td class="ld-st">' + st + '</td></tr>';
            });
            return '<table class="gf-mini al-table os-beds"><thead><tr><th>Bed</th><th class="num">Plants per tray</th><th class="num">Plants to take</th><th>Loading</th></tr></thead>' +
                '<tbody>' + (body.join('') || '<tr><td colspan="4" class="muted">No bed.</td></tr>') + '</tbody></table>';
        },

        /** Earlier receivings of a demand. */
        receiptsTable: function (d) {
            if (!d.receipts || !d.receipts.length) { return ''; }
            return '<h6 class="mt-3 mb-1">Received</h6><table class="gf-mini al-table"><thead><tr><th>When</th><th>By</th><th class="num">Trays sent</th>' +
                '<th class="num">Received</th><th class="num">Plants received</th><th class="num">Lost</th><th>Reason</th></tr></thead><tbody>' +
                d.receipts.map(function (r) {
                    return '<tr><td>' + GF.d(r.received_at) + ' ' + String(r.received_at).substr(11, 5) + '</td><td>' + GF.esc(r.received_by) + '</td>' +
                        '<td class="num">' + GF.n(r.trays_sent) + '</td><td class="num"><b>' + GF.n(r.trays_received) + '</b></td><td class="num">' + GF.n(r.plants_received) + '</td>' +
                        '<td class="num' + (+r.trays_lost ? ' bad' : '') + '">' + GF.n(r.trays_lost) + '</td><td>' + GF.esc(r.remark || '') + '</td></tr>';
                }).join('') + '</tbody></table>';
        }
    };

    window.OSD = OSD;
})(jQuery);
