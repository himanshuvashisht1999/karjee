/* Grafting Process > Send to Polyhouse > Scan trays (send_scan.php, ajax/poly_ajax.php).
 * Scan one grafted tray per order + rack + level -> a line with the trays there; trays to send can be less.
 * One location for all lines (the polyhouse is picked on receive) -> Send all (one send no. per line, all in one save).
 * Vehicle needed: vehicles with plants capacity and freight for the km from the grafting unit's location (Dispatch Management
 * freight master); the save makes one krf_vehicletrip row for the batch. */
(function ($) {
    'use strict';

    var init = { locations: [] }, lines = [], busy = false;
    var veh = { key: '', data: null, err: '', pick: 0, manual: false, timer: null, one: false };   // vehicle list for from|to|plants

    function pl(n, w) { return GF.n(n) + ' ' + w + (+n === 1 ? '' : 's'); }
    function keyOf(c) { return c.grafting_unit_id + '|' + c.rack + '|' + c.level + '|' + c.stockorder_no; }
    function place(c) { return (c.rack || 'no rack') + (c.level !== '' && c.level != null ? ' level ' + c.level : ''); }
    // plants of the first n trays (scanned tray first, same order the server takes them)
    function plantsOf(c, n) { return (c.tray_plants || []).slice(0, n).reduce(function (a, b) { return a + b; }, 0); }

    // location only: the polyhouse person picks the polyhouse(s) of that location when receiving
    function fillLoc(loc) {
        $('#ssLoc').html('<option value="">Pick location</option>' + init.locations.map(function (l) {
            return '<option value="' + GF.esc(l.id) + '">' + GF.esc(l.name) + '</option>';
        }).join('')).val(loc || '');
        if ($('#ssLoc').val() === null) { $('#ssLoc').val(''); }
    }

    /* ---------- scan -> add a line ---------- */
    function add(fromCam) {
        var code = (typeof fromCam === 'string' ? fromCam : $('#ssScan').val()).trim().toUpperCase();
        $('#ssScan').val('');
        $('#ssMsg').text('');
        if (!code || busy) { return; }
        busy = true;
        GF.post({ action: 'send_lookup', barcode: code }).done(function (r) {
            var c = r.data, k = keyOf(c), had = lines.filter(function (x) { return x.key === k; })[0];
            if (had) {
                say(code + ': ' + c.stockorder_no + ' on ' + place(c) + ' is already in the list (line ' + (lines.indexOf(had) + 1) + ').', false);
                flash(had.key);
                return;
            }
            c.key = k;
            c.send = c.trays;
            lines.push(c);
            if (lines.length === 1 && !$('#ssLoc').val() && c.last) { fillLoc(c.last.to_locationid); }  // same location as last time
            render();
            flash(k);
            say(code + ' · ' + c.stockorder_no + ' · ' + place(c) + ' · ' + pl(c.trays, 'tray') + ' added.', true);
            if (fromCam && navigator.vibrate) { navigator.vibrate(80); }
        }).fail(function (m) { say(m, false); }).always(function () { busy = false; if (!cam) { $('#ssScan').trigger('focus'); } });
    }

    function say(m, ok) {
        $('#ssMsg').toggleClass('gf-warn', !ok).toggleClass('ok-txt', !!ok).text(m);
        $('#ssLast').text(m).toggleClass('ok', !!ok);
    }
    function flash(k) {
        var $r = $('#ssBody .ss-card').filter(function () { return $(this).data('key') === k; });
        $r.addClass('dc-changed');
        setTimeout(function () { $r.removeClass('dc-changed'); }, 1500);
    }

    function render() {
        $('#ssBody').html(lines.map(function (c, i) {
            // compact full-row card: [order + product] [rack, level, trays there, plants] [trays to send] [remove]; stacks on a phone
            return '<div class="ss-card ss-line" data-key="' + GF.esc(c.key) + '">' +
                '<div class="rs-a"><span class="ss-no">' + (i + 1) + '</span>' +
                    '<div class="ss-title"><b class="mono">' + GF.esc(c.stockorder_no) + '</b><span title="' + GF.esc(c.product_name) + '">' + GF.esc(c.product_name) + '</span>' +
                    '<small>Scanned ' + GF.esc(c.barcode) + '</small></div>' +
                    '<button type="button" class="btn btn-sm btn-light border ssDel rs-del-m" data-i="' + i + '" title="Remove"><i class="fa fa-trash"></i></button></div>' +
                '<div class="ss-facts sl-facts">' +
                    '<div><span>Rack / bed</span><b>' + GF.esc(c.rack || 'No rack') + '</b></div>' +
                    '<div><span>Level</span><b>' + GF.esc(c.level || '—') + '</b></div>' +
                    '<div><span>Trays there</span><b>' + GF.n(c.trays) + '</b></div>' +
                    '<div><span>Plants</span><b class="ssP">' + GF.n(plantsOf(c, c.send)) + '</b></div></div>' +
                '<div class="rs-b"><label>Trays to send</label>' +
                    '<div class="ss-step"><button type="button" class="btn btn-light border ssMinus" data-i="' + i + '" aria-label="One less">−</button>' +
                    '<input type="number" inputmode="numeric" class="form-control ssN" data-i="' + i + '" min="1" max="' + c.trays + '" step="1" value="' + c.send + '">' +
                    '<button type="button" class="btn btn-light border ssPlus" data-i="' + i + '" aria-label="One more">+</button></div></div>' +
                '<button type="button" class="btn btn-sm btn-light border ssDel rs-del-d" data-i="' + i + '" title="Remove"><i class="fa fa-trash"></i></button>' +
                '</div>';
        }).join('') || '<div class="gf-empty">Scan a tray to add its order.</div>');
        $('#ssSendBox').toggle(lines.length > 0);
        totals();
    }

    function totals() {
        var t = 0, p = 0, bad = '';
        lines.forEach(function (c) {
            var n = c.send;
            if (!(n >= 1) || n > c.trays) { if (!bad) { bad = c.stockorder_no + ' on ' + place(c) + ': trays to send must be 1 to ' + c.trays + '.'; } return; }
            t += n; p += plantsOf(c, n);
        });
        $('#ssCount').text(lines.length ? pl(lines.length, 'line') : 'No trays scanned.');
        var v = $('#ssVeh').is(':checked') && veh.data ? pickedVeh() : null;
        $('#ssTot').html(lines.length ? 'To send: <b>' + pl(t, 'tray') + '</b> · ' + GF.n(p) + ' plants' +
            (v ? ' · Freight <b>Rs ' + money(v.total) + '</b>' : '') : '');
        vehLater(bad ? 0 : p);
        return bad;
    }

    /* ---------- vehicle ---------- */
    function money(n) { return (+n).toLocaleString('en-IN', { minimumFractionDigits: 0, maximumFractionDigits: 2 }); }
    function pickedVeh() { return veh.data ? veh.data.vehicles.filter(function (v) { return v.id === veh.pick; })[0] : null; }
    function fromLoc() {
        var f = {};
        lines.forEach(function (c) { f[c.from_locationid] = true; });
        return Object.keys(f);
    }
    // reload the list when location, plants or the lines change (short wait while typing)
    function vehLater(plants) {
        clearTimeout(veh.timer);
        veh.timer = setTimeout(function () { vehLoad(plants); }, 250);
    }
    function vehLoad(plants) {
        var on = $('#ssVeh').is(':checked'), loc = $('#ssLoc').val(), from = fromLoc();
        $('#ssVehBody').toggle(on && lines.length > 0);
        if (!on || !lines.length) { return; }
        if (!loc) { veh.data = null; veh.err = 'Pick the location to see the vehicles and freight.'; vehRender(); return; }
        if (from.length > 1) { veh.data = null; veh.err = 'One vehicle trip takes trays from one location only. Please send the grafting units of each location separately.'; vehRender(); return; }
        var key = from[0] + '|' + loc + '|' + plants + '|' + (veh.one ? 1 : 0);
        if (key === veh.key && (veh.data || veh.err)) { vehRender(); return; }
        veh.key = key;
        GF.post({ action: 'send_vehicles', from: from[0], location: loc, plants: plants, one_trip: veh.one ? 1 : 0 }).done(function (r) {
            if (veh.key !== key) { return; }
            veh.data = r.data;
            veh.err = '';
            if (!veh.manual || !pickedVeh()) { veh.pick = r.data.best || 0; veh.manual = false; }   // smallest vehicle that takes all plants, like Dispatch Management, until one is picked
            vehRender();
            totals();
        }).fail(function (m) { if (veh.key === key) { veh.data = null; veh.err = m; vehRender(); } });
    }
    /** "All in one trip": shown when some vehicle needs more than one trip; ticked = 1 trip, freight = one charge (user, 2026-12-06). */
    function oneTripBox(d) {
        var need = d.vehicles.some(function (v) { return v.trips > 1 || v.over > 0; });
        if (!need && !veh.one) { return ''; }
        return '<label class="sv-one"><input type="checkbox" class="ssOne"' + (veh.one ? ' checked' : '') + '> All in one trip <span class="muted">(vehicle takes more than its capacity)</span></label>';
    }
    function vehRender() {
        var d = veh.data;
        if (!d) { $('#ssVehInfo').html('<span class="bad">' + GF.esc(veh.err || 'Loading vehicles…') + '</span>'); $('#ssVehList').html(''); return; }
        $('#ssVehInfo').html(GF.esc(d.from.name) + ' → ' + GF.esc(d.to.name) + ' · <b>' + GF.n(d.km) + ' km</b>' + (d.slab ? ' · slab ' + GF.esc(d.slab) : '') +
            ' · ' + GF.n(d.plants) + ' plants' + oneTripBox(d));
        $('#ssVehList').html(d.vehicles.map(function (v) {
            var on = v.id === veh.pick;
            return '<label class="sv-opt' + (on ? ' on' : '') + '"><input type="radio" name="ssVehPick" value="' + v.id + '"' + (on ? ' checked' : '') + '>' +
                '<span class="sv-n"><b>' + GF.esc(v.name) + '</b>' + (v.no ? ' <span class="mono">' + GF.esc(v.no) + '</span>' : '') +
                '<small>Takes ' + (v.capacity ? GF.n(v.capacity) + ' plants' : '— plants') + (v.trips > 1 ? ' · <span class="bad">' + v.trips + ' trips</span>' : '') +
                    (v.over > 0 ? ' · <span class="bad">' + GF.n(v.over) + ' over, 1 trip</span>' : '') + '</small></span>' +
                '<span class="sv-c">' + (v.total > 0 ? 'Rs ' + money(v.total) + (v.trips > 1 ? '<small>' + money(v.charge) + ' × ' + v.trips + '</small>' : '')
                    : '<small class="bad">No freight in master</small>') + '</span></label>';
        }).join('') || '<div class="gf-empty">No active vehicle in the vehicle master.</div>');
    }

    function save() {
        var bad = totals(), loc = $('#ssLoc').val();
        $('#ssSaveMsg').text('');
        if (!lines.length) { return; }
        if (bad) { $('#ssSaveMsg').text(bad); return; }
        if (!loc) { $('#ssSaveMsg').text('Please pick the location.'); $('#ssLoc').trigger('focus'); return; }
        var useVeh = $('#ssVeh').is(':checked'), v = useVeh ? pickedVeh() : null;
        if (useVeh && !veh.data) { $('#ssSaveMsg').text(veh.err || 'Please wait, the vehicles are loading.'); return; }
        if (useVeh && !v) { $('#ssSaveMsg').text('Please pick the vehicle.'); return; }
        if (v && !(v.total > 0) && !confirm(v.name + ' has no freight in the freight master for ' + veh.data.km + ' km. Send with freight Rs 0?')) { return; }
        $('#ssSave').prop('disabled', true);
        GF.post({ action: 'send_save', one_trip: veh.one ? 1 : 0, location: loc, vehicle: v ? v.id : 0, items: JSON.stringify(lines.map(function (c) { return { barcode: c.barcode, trays: c.send }; })) }).done(function (r) {
            localStorage.setItem('gfSendLoc', $('#ssLoc').val());
            GF.toast(r.message || 'Sent.');
            say(r.message || 'Sent.', true);
            lines = [];
            veh.manual = false;
            veh.key = "";
            render();
        }).fail(function (m) { $('#ssSaveMsg').text(m); }).always(function () { $('#ssSave').prop('disabled', false); });
    }

    /* ---------- camera (stays on) ---------- */
    var cam = null, lastCode = '', lastAt = 0;
    function camOn() {
        if (typeof Html5Qrcode === 'undefined') { say('Camera scanner could not load. Please check the internet and refresh.', false); return; }
        $('#ssScan').trigger('blur');
        $('#ssCamBox').show();
        $('#ssCam').html('<i class="fa fa-stop"></i> Stop camera');
        cam = new Html5Qrcode('ssReader');
        cam.start({ facingMode: 'environment' }, { fps: 10, qrbox: 220 }, function (text) {
            var now = Date.now();
            if (busy || (text === lastCode && now - lastAt < 3000)) { return; }
            lastCode = text; lastAt = now;
            add(text);
        }).catch(function (e) {
            say('Camera not started: ' + (e && e.message ? e.message : e) + ' (the browser must allow the camera).', false);
            camOff();
        });
    }
    function camOff() {
        var c = cam;
        cam = null;
        $('#ssCamBox').hide();
        $('#ssCam').html('<i class="fa fa-camera"></i> Camera');
        lastCode = '';
        if (c) { c.stop().then(function () { c.clear(); }, function () {}); }
    }

    $(function () {
        render();
        GF.post({ action: 'send_init' }).done(function (r) {
            init = r.data;
            fillLoc(localStorage.getItem('gfSendLoc') || '');
        }).fail(function (m) { say(m, false); });
        $('#ssScan').trigger('focus').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); add(); } });
        $('#ssAdd').on('click', function () { add(); });
        $('#ssCam').on('click', function () { if (cam) { camOff(); } else { camOn(); } });
        $('#ssLoc').on('change', function () { $('#ssSaveMsg').text(''); totals(); });
        $('#ssVeh').on('change', function () { $('#ssSaveMsg').text(''); veh.key = ''; totals(); });
        $('#ssVehInfo').on('change', '.ssOne', function () { veh.one = $(this).is(':checked'); totals(); });
        $('#ssVehList').on('change', 'input[name=ssVehPick]', function () {
            veh.pick = +$(this).val();
            veh.manual = true;
            $('#ssSaveMsg').text('');
            vehRender();
            totals();
        });
        $('#ssSave').on('click', save);
        $('#ssBody').on('input', '.ssN', function () {
            var c = lines[+$(this).data('i')], n = parseInt($(this).val(), 10);
            c.send = isNaN(n) ? 0 : n;
            $('#ssSaveMsg').text('');
            $(this).toggleClass('dc-miss', !(n >= 1) || n > c.trays);
            $(this).closest('.ss-card').find('.ssP').text(GF.n(plantsOf(c, Math.max(0, Math.min(c.send, c.trays)))));
            totals();
        }).on('click', '.ssMinus, .ssPlus', function () {
            var c = lines[+$(this).data('i')], n = Math.max(1, Math.min(c.trays, (c.send || 0) + ($(this).hasClass('ssPlus') ? 1 : -1)));
            $(this).siblings('.ssN').val(n).trigger('input');
        }).on('click', '.ssDel', function () {
            lines.splice(+$(this).data('i'), 1);
            render();
        });
        $(window).on('beforeunload', function () { if (lines.length) { return 'Trays scanned but not sent.'; } });
    });
})(jQuery);
