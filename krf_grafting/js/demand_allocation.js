/* Dispatch Management > Grafting Demand Allocation (demand_allocation.php).
 * Vehicle needed (sql 26): vehicles with plants capacity and freight for the km from the beds' location to the grafting unit's
 * location (Dispatch Management freight master); Save allocation makes one krf_vehicletrip row (Planned). */
(function ($) {
    'use strict';

    var rows = [], shown = [], cur = null, beds = [];
    var veh = { key: '', data: null, err: '', pick: 0, manual: false, timer: null, one: false };   // vehicle list for from|plants

    function allocated(x) { return (+x.root_alloc || 0) + (+x.scion_alloc || 0) > 0; }

    function load() {
        $('#gfBody').html('<tr><td colspan="15" class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>');
        GF.post({ action: 'demands', from: $('#fFrom').val(), to: $('#fTo').val() }).done(function (r) {
            rows = r.data.demands;
            render();
            GF.fitTable();
        }).fail(function (m) {
            $('#gfBody').html('<tr><td colspan="15" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>');
        });
    }

    function diffText(alloc, demand) {
        if (!alloc) { return ''; }
        var d = alloc - demand;
        return d === 0 ? '' : ' <span class="muted">(' + (d > 0 ? '+' : '') + GF.n(d) + ')</span>';
    }

    function render() {
        var q = $('#fSearch').val().trim().toLowerCase(), st = $('#fState').val(), html = [], t = { rd: 0, ra: 0, sd: 0, sa: 0 };
        shown = rows.filter(function (x) {
            var c = x.status === 'Cancelled';
            if (st === 'open' && c) { return false; }
            if (st === 'none' && (c || allocated(x))) { return false; }
            if (st === 'done' && (c || !allocated(x))) { return false; }
            if (st === 'Cancelled' && !c) { return false; }
            if (q && [x.demand_no, x.stockorder_no, x.product_name, x.client_name, x.psono, x.trip_no, x.vehicle_name].join(' ').toLowerCase().indexOf(q) < 0) { return false; }
            return true;
        }).sort(function (a, b) { return a.grafting_date < b.grafting_date ? -1 : a.grafting_date > b.grafting_date ? 1 : a.id - b.id; });
        var today = GF.today();
        shown.forEach(function (x, i) {
            var c = x.status === 'Cancelled', done = allocated(x);
            var badge = c ? '<span class="gf-badge cancel">Cancelled</span>' : done ? '<span class="gf-badge full">Allocated</span>' : '<span class="gf-badge none">Not allocated</span>';
            if (x.trip_no) { badge += '<div class="small"><i class="fa fa-truck"></i> ' + GF.esc(x.vehicle_name || '') + ' · ' + GF.esc(x.trip_no) + ' · Rs ' + money(x.freight_amount) + '</div>'; }
            html.push('<tr class="' + (c ? 'out' : 'main') + '"' + (c ? '' : ' title="Click to allocate"') + ' data-id="' + GF.esc(x.id) + '">' +
                '<td class="num">' + (i + 1) + '</td>' +
                '<td class="mono"><b>' + GF.esc(x.demand_no) + '</b></td>' +
                '<td>' + GF.d(x.demand_date) + '</td>' +
                '<td><span class="gf-date' + (!c && !done && x.grafting_date < today ? ' late' : '') + '">' + GF.d(x.grafting_date) + '</span></td>' +
                '<td>' + GF.esc(x.grafting_unit_name || '') + '</td>' +
                '<td class="mono">' + GF.esc(x.stockorder_no) + '</td>' +
                '<td class="prod" title="' + GF.esc(x.product_name) + '">' + GF.esc(x.product_name) + '</td>' +
                '<td class="cli" title="' + GF.esc(x.client_name) + '">' + GF.esc(x.client_name || x.clientid) + '</td>' +
                '<td class="num bl gf-side-root">' + GF.n(x.root_qty) + '</td>' +
                '<td class="num gf-side-root"><b>' + GF.n(x.root_alloc) + '</b>' + diffText(+x.root_alloc, +x.root_qty) + '</td>' +
                '<td class="num bl gf-side-scion">' + GF.n(x.scion_qty) + '</td>' +
                '<td class="num gf-side-scion"><b>' + GF.n(x.scion_alloc) + '</b>' + diffText(+x.scion_alloc, +x.scion_qty) + '</td>' +
                '<td>' + badge + '</td>' +
                '<td>' + GF.esc(x.created_by) + '</td>' +
                '<td>' + (c ? '' : '<button type="button" class="btn btn-gf btn-sm py-0 btnView"><i class="fa fa-eye"></i> View</button>') + '</td></tr>');
            if (!c) { t.rd += +x.root_qty; t.ra += +x.root_alloc; t.sd += +x.scion_qty; t.sa += +x.scion_alloc; }
        });
        if (!shown.length) {
            html.push('<tr><td colspan="15" class="gf-empty">' + (rows.length ? 'No demand matches the filters.' : 'No grafting demand in these days.') + '</td></tr>');
            $('#gfFoot').empty();
        } else {
            $('#gfFoot').html('<tr><td></td><td colspan="7">Total of open demands shown</td><td class="num bl">' + GF.n(t.rd) + '</td><td class="num">' + GF.n(t.ra) +
                '</td><td class="num bl">' + GF.n(t.sd) + '</td><td class="num">' + GF.n(t.sa) + '</td><td colspan="3"></td></tr>');
        }
        $('#gfBody').html(html.join(''));
        $('#gfCount').text('Showing ' + shown.length + ' of ' + rows.length + ' demands');
    }

    // ----- Allocation popup -----
    // Plants are typed, but must be full trays (user, 2026-12-03, same as the demand popup):
    // a multiple of plants per tray, or exactly all free plants of the bed (the last tray can be short).
    function isFull(b, q) { return !b.tray_size || q % b.tray_size === 0 || q === b.free; }
    function traysOf(b, q) { return (!b.other && q === b.free) ? b.trays : Math.ceil(q / (b.tray_size || 1)); }
    /** Largest full-tray qty not more than max (or all free when max is all free). */
    function fullFloor(b, max) { return max >= b.free ? b.free : (b.tray_size ? Math.floor(max / b.tray_size) * b.tray_size : max); }

    /** Hint under one bed box: green tray count, or red with clickable full-tray quantities. */
    function bedHint(b, $in, $hint) {
        var v = $in.val(), q = +v || 0, html = '', ok = true;
        if (v === '' || q === 0) { $hint.html(''); $in.removeClass('is-bad'); return true; }
        if (q < 0 || Math.floor(q) !== q) { ok = false; html = '<span class="bad">Whole plants only.</span>'; }
        else if (q > b.free) { ok = false; html = '<span class="bad">More than free (' + GF.n(b.free) + ').</span> '; }
        else if (!isFull(b, q)) { ok = false; html = '<span class="bad">Not full trays of ' + b.tray_size + '.</span> '; }
        if (ok) {
            var t = traysOf(b, q);
            html = '<span class="ok"><i class="fa fa-check"></i> ' + t + ' tray' + (t > 1 ? 's' : '') + ' of ' + b.tray_size + (q === b.free && q % b.tray_size ? ' (all free)' : '') + '</span>';
        } else if (q > 0 && Math.floor(q) === q) {
            var low = fullFloor(b, Math.min(q, b.free)), high = low + b.tray_size, sug = [];
            if (low > 0 && low !== b.free) { sug.push([low, (low / b.tray_size) + ' trays']); }
            if (q <= b.free && high < b.free) { sug.push([high, (high / b.tray_size) + ' trays']); }
            sug.push([b.free, 'all free']);
            html += sug.map(function (x) {
                return '<span class="gf-sug" data-i="' + beds.indexOf(b) + '" data-v="' + x[0] + '">' + GF.n(x[0]) + ' · ' + x[1] + '</span>';
            }).join('');
        }
        $hint.html(html);
        $in.toggleClass('is-bad', !ok);
        return ok;
    }
    function openAlloc(id) {
        cur = null; beds = [];
        $('#alNo').text(''); $('#alInfo').text(''); $('#alSum').empty(); $('#alMsg').text('');
        $('#alBeds').html('<div class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</div>');
        $('#alSave').prop('disabled', true);
        veh = { key: '', data: null, err: '', pick: 0, manual: false, timer: null, one: false };
        $('#alVeh').prop('checked', false); $('#alVehBody').hide(); $('#alTrip').empty(); $('#alFtot').empty();
        $('#allocModal').modal('show');
        GF.post({ action: 'alloc_detail', id: id }).done(function (r) {
            cur = r.data.demand; beds = r.data.beds;
            if (cur.vehicle_trip_id) {   // vehicle of the saved allocation stays picked
                $('#alVeh').prop('checked', true);
                veh.pick = +cur.vehicle_id || 0; veh.manual = true;
                $('#alTrip').html('<i class="fa fa-truck"></i> Saved: ' + GF.esc(cur.vehicle_name || '') + ' · trip ' + GF.esc(cur.trip_no) + ' · ' + GF.n(cur.freight_km) + ' km · Rs ' + money(cur.freight_amount) +
                    '. Saving again makes a new trip and cancels this one.');
            }
            $('#alNo').text(cur.demand_no);
            $('#alInfo').html('<b>' + GF.esc(cur.stockorder_no) + '</b> · ' + GF.esc(cur.product_name) + ' <span class="muted">(' + GF.esc(cur.client_name || cur.clientid) + ')</span>' +
                ' · Demand date <b>' + GF.d(cur.demand_date) + '</b> · Grafting date <b>' + GF.d(cur.grafting_date) + '</b> · ' + GF.esc(cur.grafting_unit_name || ''));
            $('#alBeds').html('<div class="al-sides">' + bedTable('Root') + bedTable('Scion') + '</div>');
            $('#alSave').prop('disabled', false);
            sums();
            setTimeout(function () { $('#alBeds input').first().trigger('focus'); }, 300);
        }).fail(function (m) {
            $('#alBeds').html('<div class="gf-empty gf-warn">' + GF.esc(m) + '</div>');
        });
    }

    /** One side (Root / Scion): beds grouped by location, then polyhouse. Columns: bed, due, free plants, allocate plants. */
    function bedTable(side) {
        var list = beds.filter(function (b) { return b.roottype === side; }), cls = side === 'Root' ? 'gf-side-root' : 'gf-side-scion';
        var body = [], lastLoc = null, lastPh = null;
        list.forEach(function (b) {
            var i = beds.indexOf(b);
            if (b.location !== lastLoc) {
                body.push('<tr class="al-loc"><td colspan="4"><i class="fa fa-map-marker"></i> ' + GF.esc(b.location) + '</td></tr>');
                lastLoc = b.location; lastPh = null;
            }
            if (b.polyhouse !== lastPh) {
                body.push('<tr class="al-ph"><td colspan="4"><i class="fa fa-home"></i> ' + GF.esc(b.polyhouse) + '</td></tr>');
                lastPh = b.polyhouse;
            }
            var freeTitle = 'Plants ' + GF.n(b.plants) + ' in ' + GF.n(b.trays) + ' trays of ' + b.tray_size + (b.other ? '; ' + GF.n(b.other) + ' given to other demands' : '');
            body.push('<tr><td class="al-bed">' + GF.esc(b.bed || 'No bed') + '</td>' +
                '<td>' + GF.d(b.due_from).substr(0, 5) + (b.due_to !== b.due_from ? ' – ' + GF.d(b.due_to).substr(0, 5) : '') + '</td>' +
                '<td class="num" title="' + GF.esc(freeTitle) + '"><b>' + GF.n(b.free) + '</b><div class="muted small">' + GF.n(b.other ? Math.floor(b.free / (b.tray_size || 1)) : b.trays) + ' trays of ' + b.tray_size + '</div></td>' +
                '<td class="gf-alloc-cell"><input type="number" min="0" step="1" class="form-control form-control-sm num alQty" data-i="' + i + '" value="' + (b.mine || '') + '"' +
                    (b.free <= 0 && !b.mine ? ' disabled' : '') + ' placeholder="0"><div class="gf-tray-hint alHint" data-i="' + i + '"></div></td></tr>');
        });
        if (!list.length) { body.push('<tr><td colspan="4" class="muted">No ' + side.toLowerCase() + ' trays of this order in the polyhouse.</td></tr>'); }
        return '<div class="gf-alloc-side"><h6 class="' + cls + '">' + side +
            (list.length ? ' <a href="#" class="alFill" data-side="' + side + '">Fill up to demand</a>' : '') + '</h6>' +
            '<table class="gf-mini al-table"><thead><tr><th>Bed</th><th>Due</th><th class="num">Free plants</th><th>Allocate plants</th></tr></thead>' +
            '<tbody>' + body.join('') + '</tbody><tfoot><tr><td colspan="3"><b>Total ' + side.toLowerCase() + '</b></td><td class="num"><b class="alTot" data-side="' + side + '">0</b> <span class="muted alTotT" data-side="' + side + '"></span></td></tr></tfoot></table></div>';
    }
    /** Totals per side against the demand; marks beds where too many plants are entered. */
    function sums() {
        if (!cur) { return ''; }
        var tot = { Root: 0, Scion: 0 }, trays = { Root: 0, Scion: 0 }, bad = [];
        $('.alQty').each(function () {
            var i = +$(this).data('i'), b = beds[i], q = +$(this).val() || 0;
            if (!bedHint(b, $(this), $('.alHint[data-i="' + i + '"]'))) {
                bad.push(b.roottype + ' ' + b.polyhouse + ' / ' + (b.bed || 'no bed') + ': plants must be full trays of ' + b.tray_size + ', up to ' + GF.n(b.free) + '.');
                return;
            }
            tot[b.roottype] += q;
            trays[b.roottype] += q ? traysOf(b, q) : 0;
        });
        $('.alTotT[data-side="Root"]').text('(' + GF.n(trays.Root) + ' trays)');
        $('.alTotT[data-side="Scion"]').text('(' + GF.n(trays.Scion) + ' trays)');        var card = function (side, demand) {
            var a = tot[side], d = a - demand;
            var diff = d === 0 ? '<span class="ok-txt">Same</span>' : (d > 0 ? '+' : '−') + GF.n(Math.abs(d));
            return '<div class="al-card ' + side.toLowerCase() + '"><div class="al-card-t">' + side + '</div>' +
                '<div><div class="k">Demanded</div><div class="v">' + GF.n(demand) + '</div></div>' +
                '<div><div class="k">Allocated</div><div class="v">' + GF.n(a) + '</div></div>' +
                '<div><div class="k">Difference</div><div class="v">' + diff + '</div></div></div>';
        };
        $('#alSum').html(card('Root', +cur.root_qty) + card('Scion', +cur.scion_qty));
        $('.alTot[data-side="Root"]').text(GF.n(tot.Root));
        $('.alTot[data-side="Scion"]').text(GF.n(tot.Scion));
        var err = bad.join('\n');
        if (!err && !tot.Root && !tot.Scion) { err = 'Enter the plants to take from at least one bed.'; }
        vehLater(bad.length ? 0 : tot.Root + tot.Scion);
        var v = $('#alVeh').is(':checked') && veh.data ? pickedVeh() : null;
        $('#alFtot').html(v ? '<i class="fa fa-truck"></i> ' + GF.esc(v.name) + ' · <b>Freight Rs ' + money(v.total) + '</b>' : '');
        $('#alMsg').text('');
        $('#alSave').prop('disabled', !!err).attr('title', err);
        return err;
    }

    /** Fill beds of one side in list order (earliest due first) until the demand is reached. */
    function fill(side) {
        var need = side === 'Root' ? +cur.root_qty : +cur.scion_qty;
        $('.alQty').each(function () {
            var b = beds[+$(this).data('i')];
            if (b.roottype !== side) { return; }
            var q = need <= 0 ? 0 : (b.tray_size ? Math.min(Math.ceil(need / b.tray_size) * b.tray_size, b.free) : Math.min(need, b.free));
            if (q > 0 && !isFull(b, q)) { q = fullFloor(b, q); }
            $(this).val(q > 0 ? q : '');
            need -= q;
        });
        sums();
    }

    /* ---------- vehicle ---------- */
    function money(n) { return (+n || 0).toLocaleString('en-IN', { minimumFractionDigits: 0, maximumFractionDigits: 2 }); }
    function pickedVeh() { return veh.data ? veh.data.vehicles.filter(function (v) { return v.id === veh.pick; })[0] : null; }
    /** Locations of the beds with plants typed. */
    function fromLoc() {
        var f = {};
        $('.alQty').each(function () { if ((+$(this).val() || 0) > 0) { f[beds[+$(this).data('i')].locationid] = true; } });
        return Object.keys(f);
    }
    function vehLater(plants) {
        clearTimeout(veh.timer);
        veh.timer = setTimeout(function () { vehLoad(plants); }, 250);
    }
    function vehLoad(plants) {
        var on = $('#alVeh').is(':checked'), from = fromLoc();
        $('#alVehBody').toggle(on);
        if (!on || !cur) { return; }
        if (!from.length || !plants) { veh.data = null; veh.key = ''; veh.err = 'Enter the plants to take from the beds to see the vehicles and freight.'; vehRender(); return; }
        if (from.length > 1) { veh.data = null; veh.key = ''; veh.err = 'One vehicle trip takes plants from one location only. The beds picked are in ' + from.length + ' locations.'; vehRender(); return; }
        var key = cur.id + '|' + from[0] + '|' + plants + '|' + (veh.one ? 1 : 0);
        if (key === veh.key && (veh.data || veh.err)) { vehRender(); return; }
        veh.key = key; veh.data = null; veh.err = '';
        vehRender();
        GF.post({ action: 'alloc_vehicles', id: cur.id, from: from[0], plants: plants, one_trip: veh.one ? 1 : 0 }).done(function (r) {
            if (veh.key !== key) { return; }
            veh.data = r.data;
            if (!veh.manual || !pickedVeh()) { veh.pick = r.data.best || 0; veh.manual = false; }   // smallest vehicle that takes all plants, until one is picked
            vehRender();
            sums();
        }).fail(function (m) { if (veh.key === key) { veh.data = null; veh.err = m; vehRender(); } });
    }
    /** "All in one trip": shown when some vehicle needs more than one trip; ticked = 1 trip, freight = one charge (user, 2026-12-06). */
    function oneTripBox(d) {
        var need = d.vehicles.some(function (v) { return v.trips > 1 || v.over > 0; });
        if (!need && !veh.one) { return ''; }
        return '<label class="sv-one"><input type="checkbox" class="alOne"' + (veh.one ? ' checked' : '') + '> All in one trip <span class="muted">(vehicle takes more than its capacity)</span></label>';
    }
    function vehRender() {
        var d = veh.data;
        if (!d) { $('#alVehInfo').html(veh.err ? '<span class="bad">' + GF.esc(veh.err) + '</span>' : '<i class="fa fa-spinner fa-spin"></i> Loading vehicles…'); $('#alVehList').html(''); return; }
        $('#alVehInfo').html(GF.esc(d.from.name) + ' → ' + GF.esc(d.to.name) + ' (grafting unit) · <b>' + GF.n(d.km) + ' km</b>' + (d.slab ? ' · slab ' + GF.esc(d.slab) : '') +
            ' · ' + GF.n(d.plants) + ' plants (root + scion)' + oneTripBox(d));
        $('#alVehList').html(d.vehicles.map(function (v) {
            var on = v.id === veh.pick;
            return '<label class="sv-opt' + (on ? ' on' : '') + '"><input type="radio" name="alVehPick" value="' + v.id + '"' + (on ? ' checked' : '') + '>' +
                '<span class="sv-n"><b>' + GF.esc(v.name) + '</b>' + (v.no ? ' <span class="mono">' + GF.esc(v.no) + '</span>' : '') +
                '<small>Takes ' + (v.capacity ? GF.n(v.capacity) + ' plants' : '— plants') + (v.trips > 1 ? ' · <span class="bad">' + v.trips + ' trips</span>' : '') +
                    (v.over > 0 ? ' · <span class="bad">' + GF.n(v.over) + ' over, 1 trip</span>' : '') + '</small></span>' +
                '<span class="sv-c">' + (v.total > 0 ? 'Rs ' + money(v.total) + (v.trips > 1 ? '<small>' + money(v.charge) + ' × ' + v.trips + '</small>' : '')
                    : '<small class="bad">No freight in master</small>') + '</span></label>';
        }).join('') || '<div class="gf-empty">No active vehicle in the vehicle master.</div>');
    }

    function save() {
        var err = sums();
        if (err) { $('#alMsg').text(err); return; }
        var useVeh = $('#alVeh').is(':checked'), v = useVeh ? pickedVeh() : null;
        if (useVeh && !veh.data) { $('#alMsg').text(veh.err || 'Please wait, the vehicles are loading.'); return; }
        if (useVeh && !v) { $('#alMsg').text('Please pick the vehicle.'); return; }
        if (v && !(v.total > 0) && !confirm(v.name + ' has no freight in the freight master for ' + veh.data.km + ' km. Save with freight Rs 0?')) { return; }
        var items = [];
        $('.alQty').each(function () {
            var q = +$(this).val() || 0;
            if (q > 0) { items.push({ key: beds[+$(this).data('i')].key, qty: q }); }
        });
        $('#alSave').prop('disabled', true);
        GF.post({ action: 'save_allocation', one_trip: veh.one ? 1 : 0, id: cur.id, vehicle: v ? v.id : 0, items: JSON.stringify(items) }).done(function (r) {
            $('#allocModal').modal('hide');
            GF.toast(r.message || 'Allocation saved.');
            load();
        }).fail(function (m) {
            $('#alMsg').text(m);
            GF.toast(m, false);
            $('#alSave').prop('disabled', false);
        });
    }

    function download() {
        var out = [['Sr.', 'Demand no.', 'Demand date', 'Grafting date', 'Grafting unit', 'Order no.', 'Product', 'Client', 'Root demand', 'Root allocated',
            'Scion demand', 'Scion allocated', 'Allocation', 'Made by']];
        shown.forEach(function (x, i) {
            out.push([i + 1, x.demand_no, GF.d(x.demand_date), GF.d(x.grafting_date), x.grafting_unit_name, x.stockorder_no, x.product_name, x.client_name || x.clientid,
                x.root_qty, x.root_alloc, x.scion_qty, x.scion_alloc, x.status === 'Cancelled' ? 'Cancelled' : (allocated(x) ? 'Allocated' : 'Not allocated'), x.created_by]);
        });
        GF.csv('grafting_demand_allocation.csv', out);
    }

    $(function () {
        load();
        $('#btnReload').on('click', load);
        $('#fFrom, #fTo').on('change', load);
        $('#fSearch').on('input', render);
        $('#fState').on('change', render);
        $('#btnClear').on('click', function () {
            $('#fFrom').val(GF.today()); $('#fTo').val(''); $('#fSearch').val(''); $('#fState').val('open');
            load();
        });
        $('#btnDownload').on('click', download);
        // Click anywhere on an open demand's row (or its View button) to open the allocation popup
        $('#gfBody').on('click', 'tr.main', function () { openAlloc($(this).data('id')); });
        $('#alBeds').on('input', '.alQty', sums);
        $('#alBeds').on('click', '.alFill', function (e) { e.preventDefault(); fill($(this).data('side')); });
        $('#alBeds').on('click', '.gf-sug', function () {
            $('.alQty[data-i="' + $(this).data('i') + '"]').val($(this).data('v'));
            sums();
        });
        $('#alSave').on('click', save);
        $('#alVeh').on('change', function () { $('#alMsg').text(''); veh.key = ''; sums(); });
        $('#alVehInfo').on('change', '.alOne', function () { veh.one = $(this).is(':checked'); sums(); });
        $('#alVehList').on('change', 'input[name="alVehPick"]', function () {
            veh.pick = +$(this).val();
            veh.manual = true;
            vehRender();
            sums();
        });
        $('#allocModal').on('keydown', 'input', function (e) { if (e.key === 'Enter') { e.preventDefault(); save(); } });
    });
})(jQuery);
