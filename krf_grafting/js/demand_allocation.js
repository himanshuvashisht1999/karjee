/* Dispatch Management > Grafting Demand Allocation (demand_allocation.php).
 * Vehicle needed (sql 26): vehicles with plants capacity and freight for the km from the beds' location to the grafting unit's
 * location (Dispatch Management freight master). One vehicle per LOCATION of the beds picked (sql 29): root and scion in different
 * locations = 2 vehicle boxes; Save allocation makes one krf_vehicletrip row (Planned) per location. */
(function ($) {
    'use strict';

    var rows = [], shown = [], cur = null, beds = [];
    // vehicle box per location of the beds picked: vehs[locationid] = {key, data, err, pick, manual, one}; vehLocs = locations shown
    // split[locationid] = true: that location sends root and scion in separate vehicles; vehGroups = trip groups shown (byGroup)
    var vehs = {}, vehLocs = [], vehTimer = null, legacyPick = 0, split = {}, vehGroups = {};

    function allocated(x) { return (+x.root_alloc || 0) + (+x.scion_alloc || 0) > 0; }

    function load() {
        $('#gfBody').html('<tr><td colspan="14" class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>');
        GF.post({ action: 'demands', by: 'demand', from: $('#fFrom').val(), to: $('#fTo').val() }).done(function (r) {
            rows = r.data.demands;
            render();
            GF.fitTable();
        }).fail(function (m) {
            $('#gfBody').html('<tr><td colspan="14" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>');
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
        }).sort(function (a, b) { return a.demand_date < b.demand_date ? -1 : a.demand_date > b.demand_date ? 1 : a.id - b.id; });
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
                '<td class="gp-oc" title="' + GF.esc(x.stockorder_no + ' · ' + (x.client_name || x.clientid || '')) + '"><b class="mono">' + GF.esc(x.stockorder_no) + '</b> <span class="gp-ocl">· ' + GF.esc(x.client_name || x.clientid || '') + '</span></td>' +
                '<td class="prod gp-pname" title="' + GF.esc(GF.ptext(x)) + '">' + GF.pname(x) + '</td>' +
                '<td>' + GF.esc(x.grafting_unit_name || '') + '</td>' +
                '<td class="num bl gp-tr">' + GF.n(x.root_qty) + '</td>' +
                '<td class="num gp-tr"><b>' + GF.n(x.root_alloc) + '</b>' + diffText(+x.root_alloc, +x.root_qty) + '</td>' +
                '<td class="num bl gp-ts">' + GF.n(x.scion_qty) + '</td>' +
                '<td class="num gp-ts"><b>' + GF.n(x.scion_alloc) + '</b>' + diffText(+x.scion_alloc, +x.scion_qty) + '</td>' +
                '<td>' + badge + '</td>' +
                '<td>' + GF.esc(x.created_by) + '</td>' +
                '<td>' + (c ? '' : '<button type="button" class="btn btn-gf btn-sm py-0 btnView"><i class="fa fa-eye"></i> View</button>') + '</td></tr>');
            if (!c) { t.rd += +x.root_qty; t.ra += +x.root_alloc; t.sd += +x.scion_qty; t.sa += +x.scion_alloc; }
        });
        if (!shown.length) {
            html.push('<tr><td colspan="14" class="gf-empty">' + (rows.length ? 'No demand matches the filters.' : 'No grafting demand in these days.') + '</td></tr>');
            $('#gfFoot').empty();
        } else {
            $('#gfFoot').html('<tr><td colspan="7">Total of open demands shown</td><td class="num bl">' + GF.n(t.rd) + '</td><td class="num">' + GF.n(t.ra) +
                '</td><td class="num bl">' + GF.n(t.sd) + '</td><td class="num">' + GF.n(t.sa) + '</td><td colspan="3"></td></tr>');
        }
        $('#gfBody').html(html.join(''));
        $('#gfCount').text('Showing ' + shown.length + ' of ' + rows.length + ' demands');
    }

    // ----- Allocation popup -----
    // Plants are typed, but must be full trays (user, 2026-12-03, same as the demand popup):
    // a multiple of plants per tray, or exactly all free plants of the bed (the last tray can be short).
    function isFull(b, q) { return !b.tray_size || q % b.tray_size === 0 || q === b.free; }
    function traysOf(b, q) { return (!b.other && q === b.free) ? b.ready_trays : Math.ceil(q / (b.tray_size || 1)); }
    /** Largest full-tray qty not more than max (or all free when max is all free). */
    function fullFloor(b, max) { return max >= b.free ? b.free : (b.tray_size ? Math.floor(max / b.tray_size) * b.tray_size : max); }

    /** Hint under one bed box: green tray count, or red with clickable full-tray quantities. */
    function bedHint(b, $in, $hint) {
        var v = $in.val(), q = +v || 0, html = '', ok = true;
        if (v === '' || q === 0) { $hint.html(''); $in.removeClass('is-bad'); return true; }
        if (q < 0 || Math.floor(q) !== q) { ok = false; html = '<span class="bad">Whole plants only.</span>'; }
        else if (q > b.free) { ok = false; html = '<span class="bad">More than Ready for Grafting and free (' + GF.n(b.free) + ').' + (b.poly_trays ? ' Mark the other trays Ready for Grafting first.' : '') + '</span> '; }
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
        vehs = {}; vehLocs = []; legacyPick = 0; split = {}; vehGroups = {}; clearTimeout(vehTimer);
        $('#alVeh').prop('checked', false); $('#alVehBody').hide(); $('#alTrip').empty(); $('#alFtot').empty();
        $('#allocModal').modal('show');
        GF.post({ action: 'alloc_detail', id: id }).done(function (r) {
            cur = r.data.demand; beds = r.data.beds;
            var trips = r.data.trips || [];
            if (trips.length) {   // vehicles of the saved allocation stay picked, one per location
                $('#alVeh').prop('checked', true);
                trips.forEach(function (t) {
                    var side = t.roottype || '';
                    if (side) { split[t.from_locationid] = true; }
                    vehs[side ? t.from_locationid + '|' + side : t.from_locationid] = { key: '', data: null, err: '', pick: +t.vehicle_id || 0, manual: true, one: +t.one_trip === 1 };
                });
                $('#alTrip').html('<i class="fa fa-truck"></i> Saved: ' + trips.map(function (t) {
                    return GF.esc(t.from_location_name || t.from_locationid) + (t.roottype ? ' (' + t.roottype.toLowerCase() + ')' : '') + ' → ' + GF.esc(t.vehicle_name || '') + ' · trip ' + GF.esc(t.trip_no) + ' · ' + GF.n(t.freight_km) + ' km · Rs ' + money(t.freight_amount);
                }).join('; ') + '. Saving again makes new trips and cancels these.');
            } else if (cur.vehicle_trip_id) {   // allocation saved before trips per location: its one vehicle stays picked
                $('#alVeh').prop('checked', true);
                legacyPick = +cur.vehicle_id || 0;
                $('#alTrip').html('<i class="fa fa-truck"></i> Saved: ' + GF.esc(cur.vehicle_name || '') + ' · trip ' + GF.esc(cur.trip_no) + ' · ' + GF.n(cur.freight_km) + ' km · Rs ' + money(cur.freight_amount) +
                    '. Saving again makes a new trip and cancels this one.');
            }
            $('#alNo').text(cur.demand_no);
            $('#alInfo').html('<b>' + GF.esc(cur.stockorder_no) + '</b> · ' + GF.esc(cur.product_name) + ' <span class="muted">(' + GF.esc(cur.client_name || cur.clientid) + ')</span>' +
                ' · Demand For <b>' + GF.d(cur.demand_date) + '</b> · Grafting date <b>' + GF.d(cur.grafting_date) + '</b> · ' + GF.esc(cur.grafting_unit_name || ''));
            $('#alBeds').html('<div class="al-sides">' + bedTable('Root') + bedTable('Scion') + '</div>');
            $('#alSave').prop('disabled', false);
            sums();
            setTimeout(function () { $('#alBeds .alQty').first().trigger('focus'); }, 300);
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
            var freeTitle = 'Plants ' + GF.n(b.plants) + ' in ' + GF.n(b.trays) + ' trays of ' + b.tray_size + ': Ready for Grafting ' + GF.n(b.ready_plants) + ' (' + GF.n(b.ready_trays) + ' trays), not ready ' +
                GF.n(b.poly_plants) + ' (' + GF.n(b.poly_trays) + ' trays)' + (b.other ? '; ' + GF.n(b.other) + ' ready plants given to other demands' : '');
            // sql 36: only Ready for Grafting plants can be allocated; trays not marked are shown in red
            // short text (user 2026-12-13): max 2 lines, full instruction in the tooltip
            var notReady = b.poly_trays ? '<span class="al-notready" title="' + GF.esc(GF.n(b.poly_trays) + ' trays are not Ready for Grafting. ' +
                (b.free > 0 ? 'Mark them Ready for Grafting to allocate them too.' : 'You cannot allocate. First make their status Ready for Grafting.')) + '">' +
                '<i class="fa fa-exclamation-triangle"></i> ' + GF.n(b.poly_trays) + ' tray' + (b.poly_trays > 1 ? 's' : '') + ' not Ready for Grafting</span>' : '';
            body.push('<tr class="al-row" data-s="' + GF.esc([b.bed || 'No bed', b.polyhouse, b.location].join(' ').toLowerCase()) + '"><td class="al-bed">' + GF.esc(b.bed || 'No bed') + '</td>' +
                '<td>' + GF.d(b.due_from).substr(0, 5) + (b.due_to !== b.due_from ? ' – ' + GF.d(b.due_to).substr(0, 5) : '') + '</td>' +
                '<td class="num" title="' + GF.esc(freeTitle) + '"><b>' + GF.n(b.free) + '</b><div class="muted small">' + GF.n(b.other ? Math.floor(b.free / (b.tray_size || 1)) : b.ready_trays) + ' ready trays of ' + b.tray_size + '</div>' + notReady + '</td>' +
                '<td class="gf-alloc-cell"><div class="al-pick"><input type="checkbox" class="alPick" data-i="' + i + '" title="Tick: take from this bed what is still left of the demand"' +
                    (b.mine ? ' checked' : '') + (b.free <= 0 && !b.mine ? ' disabled' : '') + '>' +
                    '<input type="number" min="0" step="1" class="form-control form-control-sm num alQty" data-i="' + i + '" value="' + (b.mine || '') + '"' +
                    (b.free <= 0 && !b.mine ? ' disabled' : '') + ' placeholder="0"></div><div class="gf-tray-hint alHint" data-i="' + i + '"></div></td></tr>');
        });
        if (!list.length) { body.push('<tr><td colspan="4" class="muted">No ' + side.toLowerCase() + ' trays of this order in the polyhouse.</td></tr>'); }
        return '<div class="gf-alloc-side"><h6 class="' + cls + '">' + side +
            (list.length ? ' <a href="#" class="alFill" data-side="' + side + '">Fill up to demand</a>' : '') + '</h6>' +
            (list.length ? '<div class="al-search"><i class="fa fa-search"></i><input type="search" class="form-control form-control-sm alSearch" data-side="' + side + '"' +
                ' placeholder="Search ' + side.toLowerCase() + ' bed no., polyhouse or location"><span class="muted small alSearchN" data-side="' + side + '"></span></div>' : '') +
            '<div class="al-wrap" data-side="' + side + '">' +
            '<table class="gf-mini al-table"><thead><tr><th>Bed</th><th>Due</th><th class="num" title="Plants Ready for Grafting and not given to other demands">Ready plants</th><th>Allocate plants</th></tr></thead>' +
            '<tbody>' + body.join('') + '</tbody><tfoot><tr><td colspan="3"><b>Total ' + side.toLowerCase() + '</b></td><td class="num"><b class="alTot" data-side="' + side + '">0</b> <span class="muted alTotT" data-side="' + side + '"></span></td></tr></tfoot></table></div></div>';
    }
    /** Totals per side against the demand; marks beds where too many plants are entered. */
    function sums() {
        if (!cur) { return ''; }
        var tot = { Root: 0, Scion: 0 }, trays = { Root: 0, Scion: 0 }, bad = [];
        $('.alQty').each(function () {
            var i = +$(this).data('i'), b = beds[i], q = +$(this).val() || 0;
            $('.alPick[data-i="' + i + '"]').prop('checked', q > 0);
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
        vehLater(!bad.length && tot.Root + tot.Scion > 0);
        $('#alFtot').html(freightFoot());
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

    /**
     * Search in the popup: shows only beds whose bed no., polyhouse or location has every word typed
     * (location / polyhouse headings stay when one of their beds is shown). Hidden beds keep their plants and still count.
     */
    function searchBeds(side) {
        var words = ($('.alSearch[data-side="' + side + '"]').val() || '').toLowerCase().split(/\s+/).filter(Boolean), shown = 0, all = 0;
        $('.al-wrap[data-side="' + side + '"] .al-table tbody').each(function () {
            var $loc = null, $ph = null, locOn = false, phOn = false;
            $(this).children('tr').each(function () {
                var $r = $(this);
                if ($r.hasClass('al-loc')) { if ($loc) { $loc.toggle(locOn); } if ($ph) { $ph.toggle(phOn); } $loc = $r; $ph = null; locOn = false; return; }
                if ($r.hasClass('al-ph')) { if ($ph) { $ph.toggle(phOn); } $ph = $r; phOn = false; return; }
                if (!$r.hasClass('al-row')) { return; }
                var s = String($r.data('s') || ''), on = words.every(function (w) { return s.indexOf(w) !== -1; });
                $r.toggle(on);
                all++;
                if (on) { shown++; locOn = true; phOn = true; }
            });
            if ($loc) { $loc.toggle(locOn); }
            if ($ph) { $ph.toggle(phOn); }
        });
        $('.alSearchN[data-side="' + side + '"]').text(words.length ? 'Showing ' + shown + ' of ' + all + ' beds' : '');
    }

    /**
     * Bed checkbox ticked: this bed gets what is still left of the demand of its side
     * (demand minus the other beds of that side), up to the bed's free plants, in full trays (same rounding as Fill up to demand).
     * Unticked: the bed is cleared.
     */
    function pickBed(i, on) {
        var b = beds[i], $in = $('.alQty[data-i="' + i + '"]');
        if (!on) { $in.val(''); sums(); return; }
        var need = b.roottype === 'Root' ? +cur.root_qty : +cur.scion_qty;
        $('.alQty').each(function () {
            var j = +$(this).data('i');
            if (j !== i && beds[j].roottype === b.roottype) { need -= +$(this).val() || 0; }
        });
        if (need <= 0) {
            $in.val('');
            sums();
            $('#alMsg').text(b.roottype + ' demand is already allocated from the other beds. Nothing left to take from ' + (b.bed || 'this bed') + '.');
            return;
        }
        var q = b.tray_size ? Math.min(Math.ceil(need / b.tray_size) * b.tray_size, b.free) : Math.min(need, b.free);
        if (q > 0 && !isFull(b, q)) { q = fullFloor(b, q); }
        $in.val(q > 0 ? q : '');
        sums();
    }

    /* ---------- vehicle: one trip per location of the beds picked (root and scion can be in different locations) ----------
     * A location with both root and scion can be split (user, 2026-12-12): "Separate vehicles for root and scion" ->
     * two trips from that location, one for its root and one for its scion. Trip group key = locationid, or locationid|Root / locationid|Scion.
     */
    function money(n) { return (+n || 0).toLocaleString('en-IN', { minimumFractionDigits: 0, maximumFractionDigits: 2 }); }
    /** State of one trip group's vehicle box. */
    function vs(g) {
        if (!vehs[g]) { vehs[g] = { key: '', data: null, err: '', pick: legacyPick, manual: !!legacyPick, one: false }; }
        return vehs[g];
    }
    function pickedVeh(g) {
        var s = vehs[g];
        return s && s.data ? s.data.vehicles.filter(function (v) { return v.id === s.pick; })[0] : null;
    }
    /**
     * Plants typed per trip group, in bed list order:
     * {group: {loc, side ('' = root + scion together, or Root / Scion), name, root, scion, plants, both (location has root and scion)}}.
     */
    function byGroup() {
        var locs = {}, f = {};
        $('.alQty').each(function () {
            var q = +$(this).val() || 0, b = beds[+$(this).data('i')];
            if (q <= 0) { return; }
            var l = locs[b.locationid] = locs[b.locationid] || { root: 0, scion: 0 };
            l[b.roottype === 'Root' ? 'root' : 'scion'] += q;
        });
        $('.alQty').each(function () {
            var q = +$(this).val() || 0, b = beds[+$(this).data('i')];
            if (q <= 0) { return; }
            var loc = b.locationid, both = locs[loc].root > 0 && locs[loc].scion > 0, side = both && split[loc] ? b.roottype : '';
            var g = side ? loc + '|' + side : loc;
            var x = f[g] = f[g] || { loc: loc, side: side, name: b.location, root: 0, scion: 0, plants: 0, both: both };
            x[b.roottype === 'Root' ? 'root' : 'scion'] += q;
            x.plants += q;
        });
        return f;
    }
    function vehLater(ok) {
        clearTimeout(vehTimer);
        vehTimer = setTimeout(function () { vehLoad(ok); }, 250);
    }
    function vehLoad(ok) {
        var on = $('#alVeh').is(':checked'), groups = byGroup();
        $('#alVehBody').toggle(on);
        if (!on || !cur) { return; }
        vehGroups = groups;
        vehLocs = ok ? Object.keys(groups) : [];
        if (!vehLocs.length) {
            $('#alVehInfo').html('<span class="bad">Enter the plants to take from the beds to see the vehicles and freight.</span>');
            $('#alVehList').html('');
            return;
        }
        $('#alVehInfo').html(vehLocs.length > 1 ? '<b>' + vehLocs.length + ' trips</b>: pick one vehicle for each trip.' : '');
        vehLocs.forEach(function (g) {
            var s = vs(g), p = groups[g], key = cur.id + '|' + g + '|' + p.plants + '|' + (s.one ? 1 : 0);
            s.name = p.name; s.root = p.root; s.scion = p.scion;
            if (key === s.key && (s.data || s.err)) { return; }
            s.key = key; s.data = null; s.err = '';
            GF.post({ action: 'alloc_vehicles', id: cur.id, from: p.loc, plants: p.plants, one_trip: s.one ? 1 : 0 }).done(function (r) {
                if (s.key !== key) { return; }
                s.data = r.data;
                if (!s.manual || !pickedVeh(g)) { s.pick = r.data.best || 0; s.manual = false; }   // smallest vehicle that takes all plants, until one is picked
                vehRender();
                sums();
            }).fail(function (m) { if (s.key === key) { s.data = null; s.err = m; vehRender(); } });
        });
        vehRender();
    }
    /** "All in one trip": shown when some vehicle needs more than one trip; ticked = 1 trip, freight = one charge (user, 2026-12-06). */
    function oneTripBox(g, s) {
        var need = s.data.vehicles.some(function (v) { return v.trips > 1 || v.over > 0; });
        if (!need && !s.one) { return ''; }
        return '<label class="sv-one"><input type="checkbox" class="alOne" data-loc="' + GF.esc(g) + '"' + (s.one ? ' checked' : '') +
            '> All in one trip <span class="muted">(vehicle takes more than its capacity)</span></label>';
    }
    /** "Separate vehicles for root and scion": on the location's trip (or its root trip when split), only when the location has both. */
    function splitBox(p) {
        if (!p.both || p.side === 'Scion') { return ''; }
        return '<label class="sv-one al-split"><input type="checkbox" class="alSplit" data-loc="' + GF.esc(p.loc) + '"' + (split[p.loc] ? ' checked' : '') +
            '> Separate vehicles for root and scion</label>';
    }
    function groupName(g) {
        var p = vehGroups[g] || {}, s = vs(g);
        return (s.name || p.loc || g) + (p.side ? ' (' + p.side.toLowerCase() + ')' : '');
    }
    function vehRender() {
        $('#alVehList').html(vehLocs.map(function (g, n) {
            var s = vs(g), d = s.data, p = vehGroups[g] || {}, many = vehLocs.length > 1;
            var what = p.side === 'Root' ? 'root ' + GF.n(s.root) + ' plants' : p.side === 'Scion' ? 'scion ' + GF.n(s.scion) + ' plants'
                : 'root ' + GF.n(s.root) + ' + scion ' + GF.n(s.scion) + ' plants';
            var head = '<div class="al-vloc-h">' + (many ? '<span class="al-vloc-n">Trip ' + (n + 1) + '</span> ' : '') + '<i class="fa fa-map-marker"></i> <b>' + GF.esc(s.name || p.loc || g) + '</b>' +
                (p.side ? ' <span class="al-vside ' + p.side.toLowerCase() + '">' + p.side + '</span>' : '') +
                ' <span class="muted">· ' + what + '</span>' + splitBox(p) + '</div>';
            if (!d) {
                return '<div class="al-vloc">' + head + '<div class="gf-count sv-info">' +
                    (s.err ? '<span class="bad">' + GF.esc(s.err) + '</span>' : '<i class="fa fa-spinner fa-spin"></i> Loading vehicles…') + '</div></div>';
            }
            return '<div class="al-vloc">' + head +
                '<div class="gf-count sv-info">' + GF.esc(d.from.name) + ' → ' + GF.esc(d.to.name) + ' (grafting unit) · <b>' + GF.n(d.km) + ' km</b>' +
                    (d.slab ? ' · slab ' + GF.esc(d.slab) : '') + ' · ' + GF.n(d.plants) + ' plants' + oneTripBox(g, s) + '</div>' +
                '<div class="sv-list">' + (d.vehicles.map(function (v) {
                    var on = v.id === s.pick;
                    return '<label class="sv-opt' + (on ? ' on' : '') + '"><input type="radio" class="alVehPick" name="alVehPick' + n + '" data-loc="' + GF.esc(g) + '" value="' + v.id + '"' + (on ? ' checked' : '') + '>' +
                        '<span class="sv-n"><b>' + GF.esc(v.name) + '</b>' + (v.no ? ' <span class="mono">' + GF.esc(v.no) + '</span>' : '') +
                        '<small>Takes ' + (v.capacity ? GF.n(v.capacity) + ' plants' : '— plants') + (v.trips > 1 ? ' · <span class="bad">' + v.trips + ' trips</span>' : '') +
                            (v.over > 0 ? ' · <span class="bad">' + GF.n(v.over) + ' over, 1 trip</span>' : '') + '</small></span>' +
                        '<span class="sv-c">' + (v.total > 0 ? 'Rs ' + money(v.total) + (v.trips > 1 ? '<small>' + money(v.charge) + ' × ' + v.trips + '</small>' : '')
                            : '<small class="bad">No freight in master</small>') + '</span></label>';
                }).join('') || '<div class="gf-empty">No active vehicle in the vehicle master.</div>') + '</div></div>';
        }).join(''));
    }
    /** Footer: vehicle(s) picked and total freight of all trips. */
    function freightFoot() {
        if (!$('#alVeh').is(':checked') || !vehLocs.length) { return ''; }
        var names = [], total = 0, all = true;
        vehLocs.forEach(function (g) {
            var v = pickedVeh(g);
            if (!v) { all = false; return; }
            names.push(GF.esc(v.name)); total += +v.total || 0;
        });
        if (!names.length) { return ''; }
        return '<i class="fa fa-truck"></i> ' + names.join(' + ') + (all ? '' : ' <span class="bad">(pick for every trip)</span>') +
            ' · <b>Freight Rs ' + money(total) + '</b>' + (vehLocs.length > 1 ? ' <span class="muted">(' + vehLocs.length + ' trips)</span>' : '');
    }

    function save() {
        var err = sums();
        if (err) { $('#alMsg').text(err); return; }
        var useVeh = $('#alVeh').is(':checked'), vehicles = [], zero = [];
        if (useVeh) {
            for (var k = 0; k < vehLocs.length; k++) {
                var g = vehLocs[k], s = vs(g), v = pickedVeh(g), p = vehGroups[g] || {};
                if (!s.data) { $('#alMsg').text(groupName(g) + ': ' + (s.err || 'please wait, the vehicles are loading.')); return; }
                if (!v) { $('#alMsg').text('Please pick the vehicle for ' + groupName(g) + '.'); return; }
                if (!(v.total > 0)) { zero.push(v.name + ' (' + groupName(g) + ', ' + s.data.km + ' km)'); }
                vehicles.push({ from: p.loc, side: p.side || '', vehicle: v.id, one_trip: s.one ? 1 : 0 });
            }
            if (zero.length && !confirm('No freight in the freight master for: ' + zero.join(', ') + '. Save with freight Rs 0?')) { return; }
        }
        var items = [];
        $('.alQty').each(function () {
            var q = +$(this).val() || 0;
            if (q > 0) { items.push({ key: beds[+$(this).data('i')].key, qty: q }); }
        });
        $('#alSave').prop('disabled', true);
        GF.post({ action: 'save_allocation', id: cur.id, vehicles: JSON.stringify(vehicles), items: JSON.stringify(items) }).done(function (r) {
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
        var out = [['Sr.', 'Demand no.', 'Demand For', 'Grafting date', 'Grafting unit', 'Order no.', 'Product', 'Client', 'Root demand', 'Root allocated',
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
        $('#alBeds').on('input search', '.alSearch', function () { searchBeds($(this).data('side')); });
        $('#alBeds').on('change', '.alPick', function () { pickBed(+$(this).data('i'), $(this).is(':checked')); });
        $('#alBeds').on('click', '.alFill', function (e) { e.preventDefault(); fill($(this).data('side')); });
        $('#alBeds').on('click', '.gf-sug', function () {
            $('.alQty[data-i="' + $(this).data('i') + '"]').val($(this).data('v'));
            sums();
        });
        $('#alSave').on('click', save);
        $('#alVeh').on('change', function () { $('#alMsg').text(''); $.each(vehs, function (k, s) { s.key = ''; }); sums(); });
        $('#alVehList').on('change', '.alOne', function () { vs(String($(this).data('loc'))).one = $(this).is(':checked'); sums(); });
        $('#alVehList').on('change', '.alSplit', function () { split[String($(this).data('loc'))] = $(this).is(':checked'); sums(); });
        $('#alVehList').on('change', '.alVehPick', function () {
            var s = vs(String($(this).data('loc')));
            s.pick = +$(this).val();
            s.manual = true;
            vehRender();
            sums();
        });
        $('#allocModal').on('keydown', 'input', function (e) { if (e.key === 'Enter') { e.preventDefault(); save(); } });
    });
})(jQuery);
