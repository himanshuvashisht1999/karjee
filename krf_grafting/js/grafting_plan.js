/* New Grafting module: Grafting Plan page (index.php). */
(function ($) {
    'use strict';

    var data = { orders: [], days: [], from: '', to: '' };
    var day = '';      // not used for dates any more (grafting date comes from the trays)
    var openNo = '';   // order whose detail row is open
    var cur = null;    // order in the demand popup
    var shown = [];
    // Table (default) or Cards view, remembered on this computer (user, 2026-12-07: "I want in the table")
    var view = localStorage.getItem('gfPlanView') === 'cards' ? 'cards' : 'table';

    function demandState(o) {
        if (!o.demanded_here.count) { return 'none'; }
        return (o.root_free <= 0 || o.scion_free <= 0) ? 'full' : 'part';
    }

    // "Match date by" (root = default): the grafting dates are those of the matched side in the days picked
    function matchMode() { return data.match || $('#fMatch').val() || 'root'; }
    function anyDate(side) { var m = matchMode(); return m !== 'both' && side !== m; }   // this side is taken whatever its date
    function allDates(o) {
        var s = {}, m = matchMode();
        if (m !== 'scion') { Object.keys(o.root.dates).forEach(function (k) { if (k >= data.from && k <= data.to) { s[k] = 1; } }); }
        if (m !== 'root') { Object.keys(o.scion.dates).forEach(function (k) { if (k >= data.from && k <= data.to) { s[k] = 1; } }); }
        return Object.keys(s).sort();
    }

    // "All months" (user, 2026-12-13): no dates picked -> a wide range, so demands and details use every date
    var ALL_FROM = '2000-01-01', ALL_TO = '2099-12-31';
    function isAll() { return !!data.all || (data.from === ALL_FROM && data.to === ALL_TO); }
    function daysText() { return isAll() ? 'all dates' : GF.d(data.from) + ' to ' + GF.d(data.to); }

    /** Crop of an order for the Crop filter (crop name, else product name). */
    function cropOf(o) { return String(o.crop || o.product_name || '').trim().toUpperCase(); }
    function fillCrops() {
        var $c = $('#fCrop'), keep = $c.val(), seen = {};
        data.orders.forEach(function (o) { var c = cropOf(o); if (c) { seen[c] = (seen[c] || 0) + 1; } });
        var list = Object.keys(seen).sort();
        if (keep && !seen[keep]) { list.unshift(keep); seen[keep] = 0; }   // keep the choice even if this range has none
        $c.html('<option value="">All crops</option>' + list.map(function (c) {
            return '<option value="' + GF.esc(c) + '">' + GF.esc(c) + ' (' + seen[c] + ')</option>';
        }).join('')).val(keep || '');
    }

    function load() {
        var from = $('#fFrom').val(), to = $('#fTo').val(), all = !from && !to;
        $('#gfBody').html('<div class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</div>');
        $('#gfFoot').empty();
        GF.post({ action: 'plan', from: all ? ALL_FROM : from, to: all ? ALL_TO : to, all: all ? 1 : 0, match: $('#fMatch').val() }).done(function (r) {
            data = r.data;
            fillCrops();
            render();
        }).fail(function (m) {
            $('#gfBody').html('<div class="gf-empty gf-warn">' + GF.esc(m) + '</div>');
            GF.toast(m, false);
        });
    }

    function filtered() {
        var q = $('#fSearch').val().trim().toLowerCase(), ds = $('#fDemand').val(), crop = $('#fCrop').val();
        return data.orders.filter(function (o) {
            if (crop && cropOf(o) !== crop) { return false; }
            if (q &&(o.stockorder_no + ' ' + (o.product_name || '') + ' ' + (o.display_name || '') + ' ' + (o.client_name || '') + ' ' + (o.psono || '')).toLowerCase().indexOf(q) < 0) { return false; }
            if (ds && demandState(o) !== ds) { return false; }
            return true;
        });
    }

    function sideTitle(side) {
        if (!side.plants) { return ''; }
        return 'Sown ' + GF.n(side.sown) + ' − germination failure ' + GF.n(side.failed) + ' = ' + GF.n(side.plants) + ' plants\n' +
            'Ready for Grafting: ' + GF.n(side.ready || 0) + ' plants (' + GF.n(side.ready_trays || 0) + ' trays) · still Polyhouse (not marked): ' + GF.n(side.plants - (side.ready || 0)) + ' plants\n' +
            Object.keys(side.dates).map(function (k) { return GF.d(k) + ': ' + GF.n(side.dates[k]) + ' plants'; }).join('\n');
    }

    /** One figure box of a card: label, value, optional class (root / scion colour) and hover title. */
    function stat(label, value, cls, title) {
        return '<div class="gp-stat' + (cls ? ' ' + cls : '') + '"' + (title ? ' title="' + GF.esc(title) + '"' : '') + '><span>' + label + '</span><b>' + value + '</b></div>';
    }
    function num(n) { return n ? GF.n(n) : '<span class="muted">—</span>'; }
    /** Total of a side with its Ready for Grafting plants under it (sql 36: only ready plants can be allocated). */
    function totReady(side) {
        if (!side.plants) { return num(0); }
        var r = side.ready || 0;
        return GF.n(side.plants) + '<span class="gp-ready' + (r ? '' : ' none') + '">Ready ' + GF.n(r) + '</span>';
    }

    function setView(v) {
        view = v;
        localStorage.setItem('gfPlanView', v);
        $('.gp-view .btn').each(function () { $(this).toggleClass('btn-gf', $(this).data('view') === v).toggleClass('btn-light', $(this).data('view') !== v); });
        if (data.from) { render(); }   // before the first load there is nothing to draw
    }

    function badgeOf(o) {
        var st = demandState(o);
        return st === 'none' ? '<span class="gf-badge none">No demand yet</span>' : st === 'part' ? '<span class="gf-badge part">Partly demanded</span>' : '<span class="gf-badge full">Fully demanded</span>';
    }
    function demandBtn(o) {
        var canDemand = o.root_free > 0 && o.scion_free > 0;
        return '<button type="button" class="btn btn-gf btn-sm btnDemand"' + (canDemand ? '' : ' disabled title="' +
            (!o.root.plants || !o.scion.plants ? 'Root and scion of this order are not both due in these days' : 'All root or scion plants are already demanded') + '"') +
            '><i class="fa fa-plus"></i> Demand</button>';
    }

    /** Table view: one row per order, root / scion figures under grouped headings, total at the bottom; click a row for its trays and demands. */
    function renderTable() {
        var today = GF.today(), rows = [], t = { oq: 0, rp: 0, sp: 0, dr: 0, ds: 0, lr: 0, ls: 0 };
        shown.forEach(function (o, i) {
            var dates = allDates(o), first = dates[0] || '', open = openNo === o.stockorder_no;
            rows.push('<tr class="main gp-row' + (open ? ' open' : '') + '" data-no="' + GF.esc(o.stockorder_no) + '" title="Click to see trays and demands">' +
                '<td class="num">' + (i + 1) + '</td>' +
                '<td title="' + GF.esc(dates.map(GF.d).join(', ')) + '"><span class="gf-date' + (first && first < today ? ' late' : '') + '">' + GF.d(first) + '</span>' +
                    (dates.length > 1 ? ' <span class="muted">+' + (dates.length - 1) + '</span>' : '') + '</td>' +
                '<td' + (o.dispatch_date ? ' title="Dispatch date of the order (confirmed delivery date, else expected)"' : '') + '>' + (o.dispatch_date ? GF.d(o.dispatch_date) : '<span class="muted">—</span>') + '</td>' +
                '<td class="gp-oc" title="' + GF.esc(o.stockorder_no + ' · ' + (o.client_name || '')) + '"><b class="mono">' + GF.esc(o.stockorder_no) + '</b> <span class="gp-ocl">· ' + GF.esc(o.client_name || '') + '</span></td>' +
                '<td class="prod gp-pname" title="' + GF.esc(o.display_name || o.product_name) + '">' + pname(o) + '</td>' +
                '<td class="num">' + GF.n(o.order_qty) + '</td>' +
                '<td class="num bl gp-tr" title="' + GF.esc(sideTitle(o.root)) + '">' + totReady(o.root) + '</td><td class="num gp-tr">' + GF.n(o.demanded_here.root) + '</td><td class="num gp-tr"><b>' + GF.n(o.root_free) + '</b></td>' +
                '<td class="num bl gp-ts" title="' + GF.esc(sideTitle(o.scion)) + '">' + totReady(o.scion) + '</td><td class="num gp-ts">' + GF.n(o.demanded_here.scion) + '</td><td class="num gp-ts"><b>' + GF.n(o.scion_free) + '</b></td>' +
                '<td>' + badgeOf(o) + '</td>' +
                '<td class="text-nowrap">' + demandBtn(o) + ' <i class="fa fa-chevron-' + (open ? 'up' : 'down') + ' muted"></i></td></tr>');
            if (open) {
                rows.push('<tr class="detail"><td colspan="14"><div class="gp-detail" data-for="' + GF.esc(o.stockorder_no) + '"><div class="gf-detail-box"><i class="fa fa-spinner fa-spin"></i> Loading…</div></div></td></tr>');
            }
            t.oq += o.order_qty; t.rp += o.root.plants; t.sp += o.scion.plants;
            t.dr += o.demanded_here.root; t.ds += o.demanded_here.scion; t.lr += o.root_free; t.ls += o.scion_free;
        });
        if (!shown.length) {
            rows.push('<tr><td colspan="14" class="gf-empty">' + (data.orders.length ? 'No order matches the filters.' :
                'No grafted order has root or scion trays due for grafting (' + daysText() + ').') + '</td></tr>');
        }
        var any = function (s) { return anyDate(s) ? ' <small>(any date)</small>' : ''; };
        $('#gfFoot').empty();
        $('#gfBody').html('<div class="gf-table-wrap gp-twrap"><table class="gf-table gp-table"><thead>' +
            '<tr><th rowspan="2" class="num">Sr.</th><th rowspan="2">Grafting date</th><th rowspan="2">Dispatch date</th><th rowspan="2">Order no. · Client</th><th rowspan="2">Product</th>' +
            '<th rowspan="2" class="num">Order qty</th><th colspan="3" class="grp gp-hr">Root' + any('root') + '</th><th colspan="3" class="grp gp-hs">Scion' + any('scion') + '</th>' +
            '<th rowspan="2">Demand</th><th rowspan="2"></th></tr>' +
            '<tr><th class="num">Total</th><th class="num">Demanded</th><th class="num">Left</th><th class="num">Total</th><th class="num">Demanded</th><th class="num">Left</th></tr>' +
            '</thead><tbody>' + rows.join('') + '</tbody>' +
            (shown.length ? '<tfoot><tr><td colspan="5">Total (' + shown.length + ' orders)</td><td class="num">' + GF.n(t.oq) + '</td>' +
                '<td class="num bl">' + GF.n(t.rp) + '</td><td class="num">' + GF.n(t.dr) + '</td><td class="num">' + GF.n(t.lr) + '</td>' +
                '<td class="num bl">' + GF.n(t.sp) + '</td><td class="num">' + GF.n(t.ds) + '</td><td class="num">' + GF.n(t.ls) + '</td><td colspan="2"></td></tr></tfoot>' : '') +
            '</table></div>');
        GF.fitTable();
    }

    function render() {
        shown = filtered();
        if (view === 'table') {
            renderTable();
            $('#gfCount').text('Showing ' + shown.length + ' of ' + data.orders.length + ' grafted orders · grafting dates ' + daysText() +
                ' · click an order to see its trays and demands');
            if (openNo) { loadDetail(openNo); }
            return;
        }
        var today = GF.today(), html = [], t = { oq: 0, rp: 0, sp: 0, dr: 0, ds: 0, lr: 0, ls: 0 };
        shown.forEach(function (o, i) {
            var dates = allDates(o);
            var first = dates[0] || '';
            var canDemand = o.root_free > 0 && o.scion_free > 0;
            var st = demandState(o);
            var badge = st === 'none' ? '<span class="gf-badge none">No demand yet</span>' : st === 'part' ? '<span class="gf-badge part">Partly demanded</span>' : '<span class="gf-badge full">Fully demanded</span>';
            // striped card: [Sr + date | order, product, client | Demand button] then the figures (root brown, scion green)
            html.push('<div class="gp-card' + (openNo === o.stockorder_no ? ' open' : '') + (first && first < today ? ' late' : '') + '" data-no="' + GF.esc(o.stockorder_no) + '" title="Click to see trays and demands">' +
                '<div class="gp-top">' +
                    '<div class="gp-when"><span class="gp-sr">' + (i + 1) + '</span>' +
                        '<div title="' + GF.esc(dates.map(GF.d).join(', ')) + '"><small>Grafting date</small><span class="gf-date' + (first < today ? ' late' : '') + '">' + GF.d(first) + '</span>' +
                        (dates.length > 1 ? ' <span class="muted">+' + (dates.length - 1) + ' day' + (dates.length > 2 ? 's' : '') + '</span>' : '') + '</div>' +
                        (o.dispatch_date ? '<div class="gp-disp"><small>Dispatch date</small><span>' + GF.d(o.dispatch_date) + '</span></div>' : '') + '</div>' +
                    '<div class="gp-what"><div class="gp-l1"><b class="mono">' + GF.esc(o.stockorder_no) + '</b> ' + badge + '</div>' +
                        '<div class="gp-prod" title="' + GF.esc(o.display_name || o.product_name) + '">' + pname(o) + '</div>' +
                        '<div class="gp-cli"><i class="fa fa-user-o"></i> ' + GF.esc(o.client_name || '') + '</div></div>' +
                    '<div class="gp-act"><button type="button" class="btn btn-gf btn-sm btnDemand"' + (canDemand ? '' : ' disabled title="' +
                        (!o.root.plants || !o.scion.plants ? 'Root and scion of this order are not both due in these days' : 'All root or scion plants are already demanded') + '"') +
                        '><i class="fa fa-plus"></i> Demand</button>' +
                        '<span class="gp-more"><i class="fa fa-chevron-' + (openNo === o.stockorder_no ? 'up' : 'down') + '"></i></span></div>' +
                '</div>' +
                '<div class="gp-stats">' +
                    stat('Order qty', GF.n(o.order_qty), 'gp-q', 'Quantity of the production order') +
                    '<div class="gp-grp gp-root"><div class="gp-gt">Root</div>' +
                        stat(anyDate('root') ? 'Total · any date' : 'Total', totReady(o.root), '', sideTitle(o.root)) + stat('Demanded', GF.n(o.demanded_here.root)) + stat('Left', '<b>' + GF.n(o.root_free) + '</b>', 'gp-left') + '</div>' +
                    '<div class="gp-grp gp-scion"><div class="gp-gt">Scion</div>' +
                        stat(anyDate('scion') ? 'Total · any date' : 'Total', totReady(o.scion), '', sideTitle(o.scion)) + stat('Demanded', GF.n(o.demanded_here.scion)) + stat('Left', '<b>' + GF.n(o.scion_free) + '</b>', 'gp-left') + '</div>' +
                '</div>' +
                (openNo === o.stockorder_no ? '<div class="gp-detail" data-for="' + GF.esc(o.stockorder_no) + '"><div class="gf-detail-box"><i class="fa fa-spinner fa-spin"></i> Loading…</div></div>' : '') +
                '</div>');
            t.oq += o.order_qty; t.rp += o.root.plants; t.sp += o.scion.plants;
            t.dr += o.demanded_here.root; t.ds += o.demanded_here.scion; t.lr += o.root_free; t.ls += o.scion_free;
        });
        if (!shown.length) {
            html.push('<div class="gf-empty">' + (data.orders.length ? 'No order matches the filters.' :
                'No grafted order has root or scion trays due for grafting (' + daysText() + ').') + '</div>');
            $('#gfFoot').empty();
        } else {
            $('#gfFoot').html('<div class="gp-card gp-sum"><div class="gp-top"><div class="gp-what"><b>Total (' + shown.length + ' orders)</b></div></div>' +
                '<div class="gp-stats">' + stat('Order qty', GF.n(t.oq), 'gp-q') +
                '<div class="gp-grp gp-root"><div class="gp-gt">Root</div>' + stat('Total', GF.n(t.rp)) + stat('Demanded', GF.n(t.dr)) + stat('Left', GF.n(t.lr), 'gp-left') + '</div>' +
                '<div class="gp-grp gp-scion"><div class="gp-gt">Scion</div>' + stat('Total', GF.n(t.sp)) + stat('Demanded', GF.n(t.ds)) + stat('Left', GF.n(t.ls), 'gp-left') + '</div>' +
                '</div></div>');
        }
        $('#gfBody').html(html.join(''));
        $('#gfCount').text('Showing ' + shown.length + ' of ' + data.orders.length + ' grafted orders · grafting dates ' + daysText() +
            ' · click an order to see its trays and demands');
        if (openNo) { loadDetail(openNo); }
    }

    /** Crop in bold, then "(Root: X · Scion: Y)" smaller: "WATERMELON (Root: SAHARA · Scion: Candy)". */
    function pname(o) {
        if (!o.crop) { return GF.esc(o.display_name || o.product_name || ''); }
        var bits = [];
        if (o.root_name) { bits.push('Root: ' + GF.esc(o.root_name)); }
        if (o.scion_name) { bits.push('Scion: ' + GF.esc(o.scion_name)); }
        return GF.esc(o.crop) + (bits.length ? ' <span class="gp-rs">(' + bits.join(' · ') + ')</span>' : '');
    }

    function loadDetail(no) {
        var $box = $('.gp-detail[data-for="' + no + '"] .gf-detail-box');
        GF.post({ action: 'order_detail', stockorder_no: no, from: data.from, to: data.to, match: matchMode() }).done(function (r) {
            var tr = r.data.trays, dm = r.data.demands;
            var t1 = tr.length ? tr.map(function (x) {
                return '<tr>' +
                    '<td>' + GF.d(x.dt) + '</td><td class="' + (x.roottype === 'Root' ? 'gf-side-root' : 'gf-side-scion') + '">' + GF.esc(x.roottype) + '</td>' +
                    '<td>' + (x.seed_name ? '<b>' + GF.esc(x.seed_name) + '</b>' + (x.seed_brand ? ' <span class="muted">(' + GF.esc(x.seed_brand) + ')</span>' : '') : '<span class="muted">-</span>') + '</td>' +
                    '<td class="num">' + GF.esc(x.qtypertray) + '</td>' +
                    '<td class="num">' + GF.n(x.trays) + '</td><td class="num">' + GF.n(x.plants) + '</td><td class="num"><b>' + GF.n(x.ready_trays) + '</b></td></tr>';
            }).join('') : '<tr><td colspan="7" class="muted">No trays due in these days.</td></tr>';
            var t2 = dm.length ? dm.map(function (x) {
                return '<tr' + (x.status === 'Cancelled' ? ' class="out"' : '') + '><td class="mono">' + GF.esc(x.demand_no) + '</td><td>' + GF.d(x.demand_date) + '</td><td>' + GF.d(x.grafting_date) + '</td>' +
                    '<td class="num">' + GF.n(x.total_qty) + '</td><td class="num">' + GF.n(x.root_qty) + '</td><td class="num">' + GF.n(x.scion_qty) + '</td>' +
                    '<td><span class="gf-badge ' + (x.status === 'Cancelled' ? 'cancel' : 'open') + '">' + GF.esc(x.status) + '</span></td>' +
                    '<td>' + GF.esc(x.created_by) + '</td></tr>';
            }).join('') : '<tr><td colspan="7" class="muted">No demand yet.</td></tr>';
            $box.html('<div class="gf-detail"><div><h6>Trays of this order due ' + daysText() +
                (matchMode() !== 'both' ? ' <span class="muted">(' + (matchMode() === 'root' ? 'scion' : 'root') + ': any date)</span>' : '') + '</h6>' +
                '<div class="gp-scroll"><table class="gf-mini"><thead><tr><th>Grafting date</th><th>Side</th><th>Root / scion name</th><th class="num">Plants per tray</th><th class="num">Trays</th><th class="num">Plants</th><th class="num" title="Trays marked Ready for Grafting by the polyhouse">Ready trays</th></tr></thead><tbody>' + t1 + '</tbody></table></div></div>' +
                '<div><h6>Demands for this order</h6><div class="gp-scroll"><table class="gf-mini"><thead><tr><th>Demand no.</th><th>Demand date</th><th>Grafting date</th><th class="num">Plants</th><th class="num">Root</th><th class="num">Scion</th><th>Status</th><th>Made by</th></tr></thead><tbody>' + t2 + '</tbody></table></div></div></div>');
        }).fail(function (m) { $box.html('<span class="gf-warn">' + GF.esc(m) + '</span>'); });
    }

    // ----- Demand popup -----
    /** Largest full-tray qty that is not more than max. */
    function fullFloor(max, size) { return size > 0 ? Math.floor(max / size) * size : max; }

    /** Full trays, or exactly all pending (last tray can be short because of germination failure). */
    function isFull(qty, size, pending) { return !size || qty % size === 0 || qty === pending; }

    /** Hint under a root / scion box: tray count, or nearest full-tray quantities to click. */
    function trayHint(side, $in, $hint, size, pending) {
        var q = +$in.val() || 0, html = '';
        if (!size) {
            $hint.html('<span class="muted">Tray size not known for this order.</span>');
            $in.removeClass('is-bad');
            return true;
        }
        var ok = q > 0 && q <= pending && isFull(q, size, pending);
        if (q > 0 && ok) {
            var trays = Math.ceil(q / size);
            html = '<span class="ok"><i class="fa fa-check"></i> ' + trays + ' tray' + (trays > 1 ? 's' : '') + ' of ' + size +
                (q % size ? ' (all pending)' : '') + '</span>';
        } else {
            var low = fullFloor(Math.min(q || pending, pending), size), high = low + size, sug = [];
            if (q > pending) { html = '<span class="bad">More than pending (' + GF.n(pending) + ').</span> '; }
            else if (q > 0) { html = '<span class="bad">Not full trays of ' + size + '.</span> '; }
            if (low > 0) { sug.push([low, (low / size) + ' trays']); }
            if (q > 0 && high <= pending && high !== low) { sug.push([high, (high / size) + ' trays']); }
            if (pending % size) { sug.push([pending, 'all pending']); }
            html += sug.map(function (x) {
                return '<span class="gf-sug" data-side="' + side + '" data-v="' + x[0] + '">' + GF.n(x[0]) + ' · ' + x[1] + '</span>';
            }).join('');
        }
        $hint.html(html);
        $in.toggleClass('is-bad', q > 0 && !ok);
        return ok;
    }

    function openDemand(o) {
        cur = o;
        var today = GF.today();
        var dates = allDates(o);
        $('#dmOrder').text(o.stockorder_no);
        $('#dmProduct').text(o.display_name || o.product_name || '');
        $('#dmClient').text(o.client_name ? '(' + o.client_name + ')' : '');
        $('#dmRootTotal').text(GF.n(o.root.plants));
        $('#dmScionTotal').text(GF.n(o.scion.plants));
        $('#dmRootFree').text(GF.n(o.root_free));
        $('#dmScionFree').text(GF.n(o.scion_free));
        $('#dmRootTray').text(o.root_tray ? '(' + o.root_tray + ' per tray)' : '');
        $('#dmScionTray').text(o.scion_tray ? '(' + o.scion_tray + ' per tray)' : '');
        var units = data.units || [];
        $('#dmUnit').html((units.length === 1 ? '' : '<option value="">Select grafting unit</option>') + units.map(function (u) {
            return '<option value="' + GF.esc(u.polyhouseid) + '">' + GF.esc(u.polyhousename) + '</option>';
        }).join(''));
        // Demand For: today by default, can be changed to a later day (no past date). The grafting date is set by the server from the plan.
        $('#dmDate').attr('min', today).val(today);
        // Start with the most full trays that fit in pending
        var r = fullFloor(o.root_free, o.root_tray), s = fullFloor(o.scion_free, o.scion_tray);
        $('#dmRoot').val(r > 0 ? r : '');
        $('#dmScion').val(s > 0 ? s : '');
        $('#dmRemark').val('');
        $('#dmMsg').text(units.length ? '' : 'No grafting unit found. Add a polyhouse with structure type GraftingUnit in the polyhouse master.');
        checkDemand();
        $('#demandModal').modal('show');
        setTimeout(function () { $(units.length === 1 ? '#dmRoot' : '#dmUnit').trigger('focus'); }, 400);
    }

    /** Checks the popup; turns Save on only when everything is right. Returns the error text. */
    function checkDemand() {
        if (!cur) { return ''; }
        var r = +$('#dmRoot').val() || 0, s = +$('#dmScion').val() || 0, m = [];
        var rOk = trayHint('root', $('#dmRoot'), $('#dmRootHint'), cur.root_tray, cur.root_free);
        var sOk = trayHint('scion', $('#dmScion'), $('#dmScionHint'), cur.scion_tray, cur.scion_free);
        $('#dmTotal').text(GF.n(Math.min(r, s)));
        if (!$('#dmUnit').val()) { m.push('Please select the grafting unit.'); }
        if (!$('#dmDate').val()) { m.push('Please enter the Demand For date.'); }
        else if ($('#dmDate').val() < GF.today()) { m.push('Demand For cannot be a past date. Pick today or a later day.'); }
        if (!allDates(cur).length) { m.push('This order has no trays due for grafting in these days.'); }
        if (r <= 0 || !rOk) { m.push('Root plants must be full trays' + (cur.root_tray ? ' of ' + cur.root_tray : '') + ', up to ' + GF.n(cur.root_free) + '.'); }
        if (s <= 0 || !sOk) { m.push('Scion plants must be full trays' + (cur.scion_tray ? ' of ' + cur.scion_tray : '') + ', up to ' + GF.n(cur.scion_free) + '.'); }
        var err = m.join('\n');
        $('#dmSave').prop('disabled', !!err).attr('title', err);
        return err;
    }

    function saveDemand() {
        var err = checkDemand();
        if (err) { $('#dmMsg').text(err); return; }
        var payload = {
            action: 'create_demand', stockorder_no: cur.stockorder_no, grafting_unit_id: $('#dmUnit').val(), demand_date: $('#dmDate').val(),
            from: data.from, to: data.to, match: matchMode(), root_qty: $('#dmRoot').val(), scion_qty: $('#dmScion').val(), remark: $('#dmRemark').val()
        };
        $('#dmSave').prop('disabled', true);
        $('#dmMsg').text('');
        GF.post(payload).done(function (r) {
            $('#demandModal').modal('hide');
            GF.toast(r.message || 'Demand saved.');
            openNo = cur.stockorder_no;
            load();
        }).fail(function (m) {
            $('#dmMsg').text(m);
            GF.toast(m, false);
            $('#dmSave').prop('disabled', false);
        });
    }
    function download() {
        var rows = [['Sr.', 'Grafting dates', 'Dispatch date', 'Order no.', 'Product', 'Client', 'Production order qty',
            'Total root', 'Ready root', 'Total scion', 'Ready scion', 'Demanded root', 'Demanded scion', 'Left root', 'Left scion']];
        shown.forEach(function (o, i) {
            rows.push([i + 1, allDates(o).map(GF.d).join(' '), o.dispatch_date ? GF.d(o.dispatch_date) : '', o.stockorder_no, o.display_name || o.product_name, o.client_name, o.order_qty,
                o.root.plants, o.root.ready || 0, o.scion.plants, o.scion.ready || 0, o.demanded_here.root, o.demanded_here.scion, o.root_free, o.scion_free]);
        });
        GF.csv('grafting_plan_' + (isAll() ? 'all_dates' : data.from + '_to_' + data.to) + '.csv', rows);
    }

    $(function () {
        load();
        $('#btnReload').on('click', load);
        $('#fFrom, #fTo').on('change', function () {
            var f = $('#fFrom').val(), t = $('#fTo').val();
            if ((f && t) || (!f && !t)) { openNo = ''; load(); }   // both empty = All months
        });
        $('#fSearch').on('input', render);
        $('#fDemand, #fCrop').on('change', render);
        $('#fMatch').on('change', function () { openNo = ''; load(); });
        $('#btnClear').on('click', function () {
            var mChanged = $('#fMatch').val() !== 'root';
            $('#fSearch').val(''); $('#fDemand').val(''); $('#fCrop').val(''); $('#fMatch').val('root');
            var d = new Date(), w = d.getDay();   // back to this week (Monday to Sunday)
            d.setDate(d.getDate() - (w === 0 ? 6 : w - 1));
            var t = d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
            d.setDate(d.getDate() + 6);
            var to = d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
            var changed = $('#fFrom').val() !== t || $('#fTo').val() !== to;
            $('#fFrom').val(t);
            $('#fTo').val(to);
            if (changed || mChanged) { load(); } else { render(); }
        });
        $('#btnDownload').on('click', download);
        $('.gp-view').on('click', '.btn', function () { setView($(this).data('view')); });
        setView(view);
        $('#gfBody').on('click', '.gp-card, tr.gp-row', function (e) {
            if ($(e.target).closest('.btnDemand, .gp-detail').length) { return; }
            var no = String($(this).data('no'));
            openNo = openNo === no ? '' : no;
            render();
        });
        $('#gfBody').on('click', '.btnDemand', function (e) {
            e.stopPropagation();
            var no = String($(this).closest('[data-no]').data('no'));
            var o = data.orders.filter(function (x) { return x.stockorder_no === no; })[0];
            if (o) { openDemand(o); }
        });
        $('#dmRoot, #dmScion').on('input', checkDemand);
        $('#dmUnit, #dmDate').on('change input', checkDemand);
        $('#demandModal').on('click', '.gf-sug', function () {
            $($(this).data('side') === 'root' ? '#dmRoot' : '#dmScion').val($(this).data('v'));
            checkDemand();
        });
        $('#dmSave').on('click', saveDemand);
        $('#demandModal').on('keydown', 'input', function (e) { if (e.key === 'Enter') { e.preventDefault(); saveDemand(); } });
    });
})(jQuery);
