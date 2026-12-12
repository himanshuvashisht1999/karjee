/* Dispatch Management > Open Sale Demand (demand_list.php): list, Add demand popup (bed-wise plants + vehicle), view / cancel. */
(function ($) {
    'use strict';

    var rows = [], shown = [], stock = null, beds = [], cur = null;
    var veh = { key: '', data: null, err: '', pick: 0, manual: false, timer: null, one: false };

    /* ================= list ================= */
    function load(keepId) {
        $('#gfBody').html('<tr><td colspan="18" class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</td></tr>');
        GF.post({ action: 'demands', from: $('#fFrom').val(), to: $('#fTo').val() }).done(function (r) {
            rows = r.data.demands;
            render();
            GF.fitTable();
            var d = keepId ? rows.filter(function (x) { return x.id === keepId; })[0] : null;
            if (d && $('#viewModal').hasClass('show')) { openView(d); }
        }).fail(function (m) {
            $('#gfBody').html('<tr><td colspan="18" class="gf-empty gf-warn">' + GF.esc(m) + '</td></tr>');
        });
    }

    function render() {
        var q = $('#fSearch').val().trim().toLowerCase(), st = $('#fState').val(), html = [], t = { p: 0, t: 0, lp: 0, lt: 0, rp: 0, rt: 0 };
        shown = rows.filter(function (d) {
            if (st === 'open' && ['To load', 'Part loaded', 'To receive'].indexOf(d.stage) < 0) { return false; }
            if (st && st !== 'open' && d.stage !== st) { return false; }
            if (q && [d.demand_no, d.location_name, d.polyhouse_name, d.crop_name, d.product_name, d.centre_name, d.trip_no, d.vehicle_name, d.created_by]
                .join(' ').toLowerCase().indexOf(q) < 0) { return false; }
            return true;
        });
        shown.forEach(function (d, i) {
            var l = OSD.loaded(d), c = d.status === 'Cancelled';
            html.push('<tr class="main' + (c ? ' out' : '') + '" title="' + (d.stage === 'To receive' ? 'Click to receive the trays' : 'Click to see the beds') + '" data-id="' + d.id + '">' +
                '<td class="num">' + (i + 1) + '</td>' +
                '<td class="mono"><b>' + GF.esc(d.demand_no) + '</b></td>' +
                '<td>' + GF.d(d.demand_date) + '</td>' +
                '<td>' + GF.esc(d.location_name || '') + '</td>' +
                '<td>' + GF.esc(d.polyhouse_name || '') + '</td>' +
                '<td>' + GF.esc(d.crop_name || '') + '</td>' +
                '<td class="prod" title="' + GF.esc(d.product_name) + '">' + GF.esc(d.product_name) + '</td>' +
                '<td>' + GF.esc(d.centre_name || '') + '</td>' +
                '<td class="num">' + (c ? d.beds.length : l.done + ' of ' + l.beds) + '</td>' +
                '<td class="num bl"><b>' + GF.n(d.total_plants) + '</b></td><td class="num">' + GF.n(d.total_trays) + '</td>' +
                '<td class="num bl"><b>' + GF.n(l.plants) + '</b></td><td class="num">' + GF.n(l.trays) + '</td>' +
                '<td class="num bl"><b>' + GF.n(l.rp) + '</b></td><td class="num">' + GF.n(l.rt) + (l.lt ? '<div class="bad small">' + GF.n(l.lt) + ' lost</div>' : '') + '</td>' +
                '<td class="small">' + (d.trip_no ? GF.esc(d.vehicle_name || '') + '<div class="muted">' + GF.esc(d.trip_no) + ' · Rs ' + OSD.money(d.freight_amount) + '</div>' : '<span class="muted">No</span>') + '</td>' +
                '<td>' + OSD.stageBadge(d.stage) + (l.st ? '<div class="small">' + GF.n(l.st) + ' trays to receive</div>' : '') + '</td>' +
                '<td>' + GF.esc(d.created_by || '') + '</td></tr>');
            if (!c) { t.p += +d.total_plants; t.t += +d.total_trays; t.lp += l.plants; t.lt += l.trays; t.rp += l.rp; t.rt += l.rt; }
        });
        if (!shown.length) {
            html.push('<tr><td colspan="18" class="gf-empty">' + (rows.length ? 'No demand matches the filters.' : 'No open sale demand yet. Click Add demand.') + '</td></tr>');
            $('#gfFoot').empty();
        } else {
            $('#gfFoot').html('<tr><td></td><td colspan="8">Total (cancelled left out)</td><td class="num bl">' + GF.n(t.p) + '</td><td class="num">' + GF.n(t.t) +
                '</td><td class="num bl">' + GF.n(t.lp) + '</td><td class="num">' + GF.n(t.lt) + '</td><td class="num bl">' + GF.n(t.rp) + '</td><td class="num">' + GF.n(t.rt) +
                '</td><td colspan="3"></td></tr>');
        }
        $('#gfBody').html(html.join(''));
        $('#gfCount').text('Showing ' + shown.length + ' of ' + rows.length + ' demands · click a demand to see its beds, receive its trays or cancel it');
    }

    function download() {
        var out = [['Sr.', 'Demand no.', 'Demand date', 'Location', 'Polyhouse', 'Product', 'Variety', 'Open sale centre', 'Beds', 'Demand plants', 'Demand trays',
            'Loaded plants', 'Loaded trays', 'Received plants', 'Received trays', 'Lost trays', 'Trays to receive', 'Vehicle', 'Trip', 'Freight', 'Stage', 'Made by', 'Remark']];
        shown.forEach(function (d, i) {
            var l = OSD.loaded(d);
            out.push([i + 1, d.demand_no, GF.d(d.demand_date), d.location_name, d.polyhouse_name, d.crop_name, d.product_name, d.centre_name, d.beds.length,
                d.total_plants, d.total_trays, l.plants, l.trays, l.rp, l.rt, l.lt, l.st, d.vehicle_name || '', d.trip_no || '', d.freight_amount || '', d.stage, d.created_by, d.remark || '']);
        });
        GF.csv('open_sale_demands.csv', out);
    }

    /* ================= view / cancel ================= */
    function openView(d) {
        cur = d;
        $('#vwNo').html(GF.esc(d.demand_no) + ' ' + OSD.stageBadge(d.stage));
        $('#vwInfo').html(OSD.info(d));
        $('#vwBeds').html(OSD.bedsTable(d));
        $('#vwReceipts').html(OSD.receiptsTable(d));
        $('#vwMsg').text('');
        recvForm(d);
        $('#cnReason').val('');
        var l = OSD.loaded(d), can = d.status === 'Open' && l.done < l.beds;
        $('#vwCancel').toggle(can);
        $('#cnTxt').text(l.done ? 'Cancel beds not loaded' : 'Cancel demand');
        $('#cnHelp').text(l.done ? 'Trays already loaded still go to the open sale centre (receive them here); the other beds are cancelled and their plants are free again. The demand becomes Closed.'
            : 'The plants of this demand become free again. A planned vehicle trip is cancelled.');
        $('#viewModal').modal('show');
    }

    /* ---------- receive (open sale centre): trays received per bed, the rest are lost ---------- */
    function recvForm(d) {
        var list = d.beds.filter(function (b) { return b.sent_trays > 0; });
        $('#vwRecv').toggle(list.length > 0);
        $('#rcRemark').val('');
        if (!list.length) { return; }
        $('#rcCentre').text(d.centre_name || '');
        $('#rcBody').html(list.map(function (b) {
            return '<tr><td class="al-bed">' + GF.esc(b.bed || 'No bed') + '<div class="muted small">' + b.tray_size + ' per tray</div></td>' +
                '<td class="num">' + GF.n(b.sent_trays) + '</td><td class="num">' + GF.n(b.sent_plants) + '</td>' +
                '<td><input type="number" class="form-control form-control-sm num rcQty" min="0" max="' + b.sent_trays + '" step="1" value="' + b.sent_trays + '" data-bed="' + b.id +
                    '" data-max="' + b.sent_trays + '" style="width:110px"></td>' +
                '<td class="num rcLost" data-bed="' + b.id + '">0</td></tr>';
        }).join(''));
        recvSums();
    }
    function recvSums() {
        var sent = 0, got = 0, bad = '';
        $('.rcQty').each(function () {
            var max = +$(this).data('max'), v = $(this).val(), q = +v;
            var ok = v !== '' && Math.floor(q) === q && q >= 0 && q <= max;
            $(this).toggleClass('is-bad', !ok);
            if (!ok) { bad = 'Trays received must be 0 to ' + max + '.'; }
            sent += max; got += ok ? q : 0;
            $('.rcLost[data-bed="' + $(this).data('bed') + '"]').html(ok && max - q > 0 ? '<span class="bad">' + (max - q) + '</span>' : (ok ? '0' : ''));
        });
        var lost = sent - got;
        $('#rcFoot').html('<tr><td><b>Total</b></td><td class="num"><b>' + GF.n(sent) + '</b></td><td></td><td class="num"><b>' + GF.n(got) + '</b></td><td class="num' +
            (lost ? ' bad' : '') + '"><b>' + GF.n(lost) + '</b></td></tr>');
        $('#rcRemarkBox').toggle(lost > 0 && !bad);
        $('#rcTxt').text(bad ? 'Receive trays' : 'Receive ' + GF.n(got) + ' trays' + (lost ? ', ' + GF.n(lost) + ' lost' : ''));
        $('#rcSave').prop('disabled', !!bad).attr('title', bad);
        return { bad: bad, lost: lost, got: got };
    }
    function receive() {
        var s = recvSums(), remark = $('#rcRemark').val().trim();
        if (s.bad) { $('#vwMsg').text(s.bad); return; }
        if (s.lost && !remark) { $('#vwMsg').text('Please write why ' + s.lost + ' tray' + (s.lost > 1 ? 's are' : ' is') + ' missing. They will be marked lost (Tray Dead).'); $('#rcRemark').trigger('focus'); return; }
        if (s.lost && !confirm(s.lost + ' tray' + (s.lost > 1 ? 's' : '') + ' will be marked lost (Tray Dead). Continue?')) { return; }
        var items = $('.rcQty').map(function () { return { bed_id: +$(this).data('bed'), received: +$(this).val() }; }).get();
        $('#rcSave').prop('disabled', true);
        $('#vwMsg').text('');
        GF.post({ action: 'receive', id: cur.id, remark: remark, items: JSON.stringify(items) }).done(function (r) {
            GF.toast(r.message || 'Received.');
            load(cur.id);
        }).fail(function (m) { $('#vwMsg').text(m); GF.toast(m, false); $('#rcSave').prop('disabled', false); });
    }

    function cancelDemand() {
        var reason = $('#cnReason').val().trim();
        if (!reason) { $('#vwMsg').text('Please write why the demand is cancelled.'); $('#cnReason').trigger('focus'); return; }
        $('#cnSave').prop('disabled', true);
        GF.post({ action: 'cancel_demand', id: cur.id, reason: reason }).done(function (r) {
            $('#viewModal').modal('hide');
            GF.toast(r.message || 'Cancelled.');
            load();
        }).fail(function (m) { $('#vwMsg').text(m); }).always(function () { $('#cnSave').prop('disabled', false); });
    }

    /* ================= Add demand ================= */
    function opt(v, txt, sel) { return '<option value="' + GF.esc(v) + '"' + (sel ? ' selected' : '') + '>' + GF.esc(txt) + '</option>'; }
    function freeTxt(x) { return GF.n(x.free) + ' plants free' + (x.free !== x.plants ? ' of ' + GF.n(x.plants) : ''); }

    function openAdd() {
        stock = null; beds = [];
        veh = { key: '', data: null, err: '', pick: 0, manual: false, timer: null, one: false };
        $('#adDate').val(GF.today());
        $('#adLoc').html('<option value="">Loading…</option>');
        $('#adPh, #adCrop, #adProd').html('').prop('disabled', true);
        $('#adCentre').html('');
        $('#adBeds').empty(); $('#adMsg').text(''); $('#adRemark').val(''); $('#adFtot').empty();
        $('#adVeh').prop('checked', false); $('#adVehBody').hide();
        $('#adSave').prop('disabled', true);
        $('#addModal').modal('show');
        GF.post({ action: 'stock' }).done(function (r) {
            stock = r.data;
            var lastLoc = localStorage.getItem('osdLoc') || '', lastCentre = localStorage.getItem('osdCentre') || '';
            $('#adLoc').html(opt('', stock.locations.length ? 'Select location' : 'No Ready to sale plants') +
                stock.locations.map(function (l) { return opt(l.id, l.name + ' (' + freeTxt(l) + ')', l.id === lastLoc); }).join(''));
            // Location names missing: say why (server message), or that the server still runs the old grafting helper file
            var noName = stock.locations.filter(function (l) { return l.name === l.id; }).length;
            $('#adLocErr').toggle(!!noName).text(!noName ? '' : (stock.loc_error === null || stock.loc_error === undefined)
                ? 'Location names not found: the server still has the old krf_grafting/functions/graft_functions.php or krf_opensale_demand/ajax/osd_ajax.php. Please upload the new files.'
                : (stock.loc_error !== ''
                    ? 'Location names could not be read: ' + stock.loc_error
                    : 'These location ids are not in the location master (hrm_AttendanceLocationMaster).'));
            $('#adCentre').html(opt('', stock.centres.length ? 'Select centre' : 'No open sale centre in the polyhouse master') +
                stock.centres.map(function (c) { return opt(c.id, c.name, String(c.id) === lastCentre); }).join(''));
            if ($('#adLoc').val()) { pickLoc(); }
            sums();
        }).fail(function (m) { $('#adLoc').html(opt('', 'Error')); $('#adMsg').text(m); });
    }

    // Order of choice (user, 2026-12-12): Location → Product → Variety → Polyhouse, then the beds of that polyhouse.
    function locPhs() {
        var loc = $('#adLoc').val(), ids = {};
        stock.polyhouses.forEach(function (p) { if (p.locationid === loc && loc !== '') { ids[p.id] = true; } });
        return ids;
    }
    // Add up items by a key (only polyhouses of the chosen location, plus an optional filter)
    function sumBy(key, name, keep) {
        var phs = locPhs(), map = {}, order = [];
        stock.items.forEach(function (x) {
            if (!phs[x.polyhouseid] || (keep && !keep(x))) { return; }
            var k = x[key];
            if (!map[k]) { map[k] = { id: k, name: x[name], plants: 0, free: 0 }; order.push(k); }
            map[k].plants += x.plants; map[k].free += x.free;
        });
        return order.map(function (k) { return map[k]; });
    }
    function fill($sel, first, list, on) {
        $sel.html(opt('', first) + list.map(function (x) { return opt(x.id, x.name + ' (' + freeTxt(x) + ')'); }).join('')).prop('disabled', !on);
        if (list.length === 1) { $sel.val(list[0].id); }
    }

    function pickLoc() {
        var loc = $('#adLoc').val();
        if (loc) { localStorage.setItem('osdLoc', loc); }
        fill($('#adCrop'), 'Select product', loc ? sumBy('crop_id', 'crop_name') : [], !!loc);
        pickCrop();
    }

    function pickCrop() {
        var crop = $('#adCrop').val();
        var list = crop ? sumBy('productid', 'product_name', function (x) { return x.crop_id === crop; }) : [];
        fill($('#adProd'), 'Select variety', list, list.length);
        pickProd();
    }

    function pickProd() {
        var prod = $('#adProd').val(), names = {};
        stock.polyhouses.forEach(function (p) { names[p.id] = p.name; });
        var list = prod ? sumBy('polyhouseid', 'polyhouseid', function (x) { return x.productid === prod; }) : [];
        list.forEach(function (x) { x.name = names[x.id] || ('PH ' + x.id); });
        fill($('#adPh'), 'Select polyhouse', list, list.length);
        pickPh();
    }

    function pickPh() {
        var ph = +$('#adPh').val() || 0, prod = $('#adProd').val();
        beds = [];
        veh.key = '';
        if (!ph || !prod) { $('#adBeds').empty(); sums(); return; }
        $('#adBeds').html('<div class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading beds…</div>');
        GF.post({ action: 'beds', polyhouseid: ph, productid: prod }).done(function (r) {
            if (+$('#adPh').val() !== ph || $('#adProd').val() !== prod) { return; }
            beds = r.data.beds;
            bedTable();
            sums();
            setTimeout(function () { $('#adBeds .adQty:enabled').first().trigger('focus'); }, 100);
        }).fail(function (m) { $('#adBeds').html('<div class="gf-empty gf-warn">' + GF.esc(m) + '</div>'); });
    }

    function bedTable() {
        var free = 0, plants = 0;
        var body = beds.map(function (b, i) {
            free += b.free; plants += b.plants;
            var title = GF.n(b.plants) + ' plants in ' + GF.n(b.trays) + ' trays' + (b.other ? '; ' + GF.n(b.other) + ' plants (' + GF.n(b.other_trays) + ' trays) given to other open demands' : '') +
                (b.orders > 1 ? '; ' + b.orders + ' production orders' : '');
            return '<tr title="' + GF.esc(title) + '"><td class="al-bed">' + GF.esc(b.bed || 'No bed') + '</td>' +
                '<td class="num">' + b.tray_size + '</td>' +
                '<td>' + GF.d(b.sown_from) + (b.sown_to !== b.sown_from ? ' – ' + GF.d(b.sown_to) : '') + '</td>' +
                '<td class="num">' + GF.n(b.plants) + '<div class="muted small">' + GF.n(b.trays) + ' trays</div></td>' +
                '<td class="num"><b>' + GF.n(b.free) + '</b><div class="muted small">' + GF.n(b.free_trays) + ' trays</div></td>' +
                '<td class="gf-alloc-cell"><div class="d-flex"><input type="number" min="0" step="' + (b.tray_size || 1) + '" class="form-control form-control-sm num adQty" data-i="' + i + '"' +
                    (b.free <= 0 ? ' disabled' : '') + ' placeholder="0">' +
                    (b.free > 0 ? '<button type="button" class="btn btn-sm btn-gf-o ml-1 py-0 adAll" data-i="' + i + '" title="Take all free plants of this bed">All</button>' : '') +
                '</div><div class="gf-tray-hint adHint" data-i="' + i + '"></div></td></tr>';
        });
        if (!beds.length) {
            $('#adBeds').html('<div class="gf-empty">No Ready to sale trays of this variety in this polyhouse.</div>');
            return;
        }
        $('#adBeds').html('<div class="os-beds-head"><b>Beds</b> · ' + GF.n(plants) + ' Ready to sale plants, <b>' + GF.n(free) + ' free</b>' +
            ' <a href="#" id="adAllBeds">Take all free</a> · <a href="#" id="adNone">Clear</a></div>' +
            '<div class="os-beds-wrap"><table class="gf-mini al-table"><thead><tr><th>Bed</th><th class="num">Plants per tray</th><th>Sown</th><th class="num">Ready plants</th><th class="num">Free plants</th><th>Take plants</th></tr></thead>' +
            '<tbody>' + body.join('') + '</tbody><tfoot><tr><td colspan="5"><b>Total to take</b></td><td class="num"><b id="adTot">0</b> <span class="muted" id="adTotT"></span></td></tr></tfoot></table></div>');
    }

    // Plants typed per bed must be full trays, or all free plants of the bed (same rule as the grafting allocation)
    function isFull(b, q) { return !b.tray_size || q % b.tray_size === 0 || q === b.free; }
    function traysOf(b, q) { return q === b.free ? b.free_trays : Math.floor(q / (b.tray_size || 1)); }
    function bedHint(b, $in, $hint) {
        var v = $in.val(), q = +v || 0, html = '', ok = true;
        if (v === '' || q === 0) { $hint.html(''); $in.removeClass('is-bad'); return true; }
        if (q < 0 || Math.floor(q) !== q) { ok = false; html = '<span class="bad">Whole plants only.</span>'; }
        else if (q > b.free) { ok = false; html = '<span class="bad">More than free (' + GF.n(b.free) + ').</span> '; }
        else if (!isFull(b, q)) { ok = false; html = '<span class="bad">Not full trays of ' + b.tray_size + '.</span> '; }
        if (ok) {
            var t = traysOf(b, q);
            html = '<span class="ok"><i class="fa fa-check"></i> ' + t + ' tray' + (t > 1 ? 's' : '') + (q === b.free ? ' (all free)' : '') + '</span>';
        } else if (q > 0 && Math.floor(q) === q) {
            var low = Math.floor(Math.min(q, b.free) / b.tray_size) * b.tray_size, high = low + b.tray_size, sug = [];
            if (low > 0 && low !== b.free) { sug.push([low, (low / b.tray_size) + ' trays']); }
            if (q <= b.free && high < b.free) { sug.push([high, (high / b.tray_size) + ' trays']); }
            sug.push([b.free, 'all free']);
            html += sug.map(function (x) { return '<span class="gf-sug" data-i="' + beds.indexOf(b) + '" data-v="' + x[0] + '">' + GF.n(x[0]) + ' · ' + x[1] + '</span>'; }).join('');
        }
        $hint.html(html);
        $in.toggleClass('is-bad', !ok);
        return ok;
    }

    /** Totals, checks, vehicle; returns the first problem ('' = can save). */
    function sums() {
        var tot = 0, trays = 0, bad = [], n = 0;
        $('.adQty').each(function () {
            var i = +$(this).data('i'), b = beds[i], q = +$(this).val() || 0;
            if (!bedHint(b, $(this), $('.adHint[data-i="' + i + '"]'))) { bad.push((b.bed || 'No bed') + ': plants must be full trays of ' + b.tray_size + ', up to ' + GF.n(b.free) + '.'); return; }
            if (q > 0) { tot += q; trays += traysOf(b, q); n++; }
        });
        $('#adTot').text(GF.n(tot));
        $('#adTotT').text(trays ? '(' + GF.n(trays) + ' trays from ' + n + ' bed' + (n > 1 ? 's' : '') + ')' : '');
        var err = '';
        if (!stock) { err = 'Loading…'; }
        else if (!$('#adPh').val() || !$('#adProd').val()) { err = 'Select the location, product, variety and polyhouse.'; }
        else if (bad.length) { err = bad.join('\n'); }
        else if (!tot) { err = 'Enter the plants to take from at least one bed.'; }
        else if (!$('#adCentre').val()) { err = 'Select the open sale centre.'; }
        vehLater(bad.length ? 0 : tot);
        var v = $('#adVeh').is(':checked') && veh.data ? pickedVeh() : null;
        $('#adFtot').html((tot ? '<b>' + GF.n(tot) + '</b> plants · <b>' + GF.n(trays) + '</b> trays' : '') +
            (v ? ' · <i class="fa fa-truck"></i> ' + GF.esc(v.name) + ' · <b>Freight Rs ' + OSD.money(v.total) + '</b>' : ''));
        $('#adSave').prop('disabled', !!err).attr('title', err);
        return err;
    }

    /* ---------- vehicle (same as Grafting Demand Allocation) ---------- */
    function pickedVeh() { return veh.data ? veh.data.vehicles.filter(function (v) { return v.id === veh.pick; })[0] : null; }
    function vehLater(plants) { clearTimeout(veh.timer); veh.timer = setTimeout(function () { vehLoad(plants); }, 250); }
    function vehLoad(plants) {
        var on = $('#adVeh').is(':checked'), ph = +$('#adPh').val() || 0, centre = +$('#adCentre').val() || 0;
        $('#adVehBody').toggle(on);
        if (!on) { return; }
        if (!ph) { veh.data = null; veh.key = ''; veh.err = 'Select the polyhouse first.'; vehRender(); return; }
        if (!centre) { veh.data = null; veh.key = ''; veh.err = 'Select the open sale centre to see the km and freight.'; vehRender(); return; }
        if (!plants) { veh.data = null; veh.key = ''; veh.err = 'Enter the plants to take from the beds to see the vehicles and freight.'; vehRender(); return; }
        var key = ph + '|' + centre + '|' + plants + '|' + (veh.one ? 1 : 0);
        if (key === veh.key && (veh.data || veh.err)) { vehRender(); return; }
        veh.key = key; veh.data = null; veh.err = '';
        vehRender();
        GF.post({ action: 'vehicles', polyhouseid: ph, centre: centre, plants: plants, one_trip: veh.one ? 1 : 0 }).done(function (r) {
            if (veh.key !== key) { return; }
            veh.data = r.data;
            if (!veh.manual || !pickedVeh()) { veh.pick = r.data.best || 0; veh.manual = false; }
            vehRender();
            sums();
        }).fail(function (m) { if (veh.key === key) { veh.data = null; veh.err = m; vehRender(); } });
    }
    function oneTripBox(d) {
        var need = d.vehicles.some(function (v) { return v.trips > 1 || v.over > 0; });
        if (!need && !veh.one) { return ''; }
        return '<label class="sv-one"><input type="checkbox" class="adOne"' + (veh.one ? ' checked' : '') + '> All in one trip <span class="muted">(vehicle takes more than its capacity)</span></label>';
    }
    function vehRender() {
        var d = veh.data;
        if (!d) { $('#adVehInfo').html(veh.err ? '<span class="bad">' + GF.esc(veh.err) + '</span>' : '<i class="fa fa-spinner fa-spin"></i> Loading vehicles…'); $('#adVehList').html(''); return; }
        $('#adVehInfo').html(GF.esc(d.from.name) + ' → ' + GF.esc(d.to.name) + ' (open sale centre) · <b>' + GF.n(d.km) + ' km</b>' + (d.slab ? ' · slab ' + GF.esc(d.slab) : '') +
            ' · ' + GF.n(d.plants) + ' plants' + oneTripBox(d));
        $('#adVehList').html(d.vehicles.map(function (v) {
            var on = v.id === veh.pick;
            return '<label class="sv-opt' + (on ? ' on' : '') + '"><input type="radio" name="adVehPick" value="' + v.id + '"' + (on ? ' checked' : '') + '>' +
                '<span class="sv-n"><b>' + GF.esc(v.name) + '</b>' + (v.no ? ' <span class="mono">' + GF.esc(v.no) + '</span>' : '') +
                '<small>Takes ' + (v.capacity ? GF.n(v.capacity) + ' plants' : '— plants') + (v.trips > 1 ? ' · <span class="bad">' + v.trips + ' trips</span>' : '') +
                    (v.over > 0 ? ' · <span class="bad">' + GF.n(v.over) + ' over, 1 trip</span>' : '') + '</small></span>' +
                '<span class="sv-c">' + (v.total > 0 ? 'Rs ' + OSD.money(v.total) + (v.trips > 1 ? '<small>' + OSD.money(v.charge) + ' × ' + v.trips + '</small>' : '')
                    : '<small class="bad">No freight in master</small>') + '</span></label>';
        }).join('') || '<div class="gf-empty">No active vehicle in the vehicle master.</div>');
    }

    function save() {
        var err = sums();
        if (err) { $('#adMsg').text(err); return; }
        var useVeh = $('#adVeh').is(':checked'), v = useVeh ? pickedVeh() : null;
        if (useVeh && !veh.data) { $('#adMsg').text(veh.err || 'Please wait, the vehicles are loading.'); return; }
        if (useVeh && !v) { $('#adMsg').text('Please pick the vehicle.'); return; }
        if (v && !(v.total > 0) && !confirm(v.name + ' has no freight in the freight master for ' + veh.data.km + ' km. Save with freight Rs 0?')) { return; }
        var items = [];
        $('.adQty').each(function () {
            var q = +$(this).val() || 0;
            if (q > 0) { items.push({ key: beds[+$(this).data('i')].key, qty: q }); }
        });
        $('#adSave').prop('disabled', true);
        $('#adMsg').text('');
        GF.post({
            action: 'create_demand', demand_date: $('#adDate').val(), polyhouseid: $('#adPh').val(), productid: $('#adProd').val(),
            centre: $('#adCentre').val(), vehicle: v ? v.id : 0, one_trip: veh.one ? 1 : 0, remark: $('#adRemark').val(), items: JSON.stringify(items)
        }).done(function (r) {
            $('#addModal').modal('hide');
            GF.toast(r.message || 'Demand saved.');
            load();
        }).fail(function (m) {
            $('#adMsg').text(m);
            GF.toast(m, false);
            $('#adSave').prop('disabled', false);
        });
    }

    $(function () {
        load();
        $('#btnReload').on('click', load);
        $('#fFrom, #fTo').on('change', load);
        $('#fSearch').on('input', render);
        $('#fState').on('change', render);
        $('#btnClear').on('click', function () { $('#fFrom, #fTo, #fSearch').val(''); $('#fState').val('open'); load(); });
        $('#btnDownload').on('click', download);
        $('#gfBody').on('click', 'tr.main', function () {
            var id = +$(this).data('id'), d = rows.filter(function (x) { return x.id === id; })[0];
            if (d) { openView(d); }
        });
        $('#cnSave').on('click', cancelDemand);
        $('#rcBody').on('input', '.rcQty', function () { $('#vwMsg').text(''); recvSums(); });
        $('#rcSave').on('click', receive);
        $('#cnReason').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); cancelDemand(); } });

        $('#btnAdd').on('click', openAdd);
        $('#adLoc').on('change', pickLoc);
        $('#adPh').on('change', pickPh);
        $('#adCrop').on('change', pickCrop);
        $('#adProd').on('change', pickProd);
        $('#adCentre').on('change', function () { if ($(this).val()) { localStorage.setItem('osdCentre', $(this).val()); } veh.key = ''; sums(); });
        $('#adBeds').on('input', '.adQty', sums);
        $('#adBeds').on('click', '.adAll', function () { var i = $(this).data('i'); $('.adQty[data-i="' + i + '"]').val(beds[i].free); sums(); });
        $('#adBeds').on('click', '#adAllBeds', function (e) { e.preventDefault(); $('.adQty:enabled').each(function () { $(this).val(beds[+$(this).data('i')].free); }); sums(); });
        $('#adBeds').on('click', '#adNone', function (e) { e.preventDefault(); $('.adQty').val(''); sums(); });
        $('#adBeds').on('click', '.gf-sug', function () { $('.adQty[data-i="' + $(this).data('i') + '"]').val($(this).data('v')); sums(); });
        $('#adSave').on('click', save);
        $('#adVeh').on('change', function () { $('#adMsg').text(''); veh.key = ''; sums(); });
        $('#adVehInfo').on('change', '.adOne', function () { veh.one = $(this).is(':checked'); sums(); });
        $('#adVehList').on('change', 'input[name="adVehPick"]', function () { veh.pick = +$(this).val(); veh.manual = true; vehRender(); sums(); });
        $('#addModal').on('keydown', 'input', function (e) { if (e.key === 'Enter') { e.preventDefault(); save(); } });
    });
})(jQuery);
