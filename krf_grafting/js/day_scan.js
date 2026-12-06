/* Grafting Process > Day Completion > Scan trays (day_scan.php): scan tray stickers; each scan shows the tray's labour, order and grafting unit.
 * Trays of several grafting units can be in one list: pick one rack per unit, then Save. The list empties for the next batch. */
(function ($) {
    'use strict';

    var list = [], units = {}, busy = false;   // units: id -> { name, racks, pick }

    function draw() {
        $('#dcBody').html(list.map(function (t, i) {
            return '<tr data-code="' + GF.esc(t.barcode) + '"><td class="num">' + (i + 1) + '</td><td class="mono"><b>' + GF.esc(t.barcode) + '</b></td>' +
                '<td class="mono">' + GF.esc(t.labourid) + '</td><td><b>' + GF.esc(t.labourname || '') + '</b></td><td class="mono">' + GF.esc(t.stockorder_no) + '</td>' +
                '<td class="prod" title="' + GF.esc(t.product_name) + '">' + GF.esc(t.product_name || '') + '</td><td>' + GF.esc(t.grafting_unit_name || '') + '</td>' +
                '<td>' + GF.d(t.work_date) + '</td><td class="num">' + t.tray_no + ' / ' + t.given_trays + '</td>' +
                '<td><button type="button" class="btn btn-sm btn-light border dcDel" title="Remove from the list"><i class="fa fa-times"></i></button></td></tr>';
        }).reverse().join(''));
        // one rack box per grafting unit in the list
        var count = {};
        list.forEach(function (t) { count[t.grafting_unit_id] = (count[t.grafting_unit_id] || 0) + 1; });
        Object.keys(units).forEach(function (id) { if (!count[id]) { delete units[id]; } });
        $('#dcRacks').html(Object.keys(units).map(function (id) {
            var u = units[id];
            return '<div class="dc-rack"><div class="dc-unit"><b>' + GF.esc(u.name) + '</b><span>' + count[id] + (count[id] === 1 ? ' tray' : ' trays') + '</span></div>' +
                '<select class="form-control dcRack" data-unit="' + id + '"><option value="">Pick rack</option>' + u.racks.map(function (r, i) {
                    return '<option value="' + i + '"' + (String(u.pick) === String(i) ? ' selected' : '') + '>' + GF.esc(r.bed) + (r.level !== '' ? ' · level ' + GF.esc(r.level) : '') + '</option>';
                }).join('') + '</select></div>';
        }).join(''));
        var by = {};
        list.forEach(function (t) { by[t.labourname] = (by[t.labourname] || 0) + 1; });
        $('#dcSaveBox').toggle(list.length > 0);
        $('#dcCount').text(list.length ? list.length + ' trays scanned · ' + Object.keys(by).map(function (k) { return k + ' ' + by[k]; }).join(', ') : 'No trays scanned.');
    }

    function focusBox() { if (!cam) { $('#dcScan').trigger('focus'); } }

    function scan(fromCam) {
        var code = (typeof fromCam === 'string' ? fromCam : $('#dcScan').val()).trim().toUpperCase();
        $('#dcScan').val('');
        $('#dcMsg').text('');
        if (!code || busy) { return; }
        if (list.some(function (t) { return t.barcode === code; })) { if (typeof fromCam !== 'string') { $('#dcMsg').text(code + ' is already in the list.'); } return; }
        busy = true;
        GF.post({ action: 'scan_lookup', barcode: code }).done(function (r) {
            var t = r.data;
            if (t.scanned_at) {
                $('#dcLast').text(code + ' is already done.').removeClass('ok');
                $('#dcMsg').text(code + ' is already done: ' + t.labourname + ', order ' + t.stockorder_no + ', on ' + (t.bedrackname || '—') + (t.shelf_level ? ' level ' + t.shelf_level : '') + '.');
                return;
            }
            if (!units[t.grafting_unit_id]) { units[t.grafting_unit_id] = { name: t.grafting_unit_name, racks: t.racks || [], pick: '' }; }
            list.push(t);
            draw();
            GF.toast(code + ' added · ' + t.labourname);
            $('#dcLast').html('<i class="fa fa-check"></i> ' + GF.esc(code) + ' · ' + GF.esc(t.labourname || '') + ' · ' + list.length + ' trays').addClass('ok');
            if (fromCam && navigator.vibrate) { navigator.vibrate(80); }
        }).fail(function (m) {
            $('#dcMsg').text(m);
        }).always(function () { busy = false; focusBox(); });
    }

    function save() {
        if ($('#dcScan').val().trim()) { scan(); return; }   // a typed tray number not added yet: add it first
        $('#dcMsg, #dcSaveMsg').text('');
        $('.dcRack').removeClass('dc-miss');
        if (!list.length) { $('#dcMsg').text('Please scan the trays first.'); return; }
        var racks = {}, miss = [];
        Object.keys(units).forEach(function (id) {
            var r = units[id].racks[+units[id].pick];
            if (units[id].pick === '' || !r) { miss.push(units[id].name); } else { racks[id] = { bed: r.bed, level: r.level }; }
        });
        if (miss.length) {   // show it next to the rack box, not under the scan box
            $('#dcSaveMsg').text('Please pick the rack for ' + miss.join(', ') + '.');
            $('.dcRack').filter(function () { return !$(this).val(); }).addClass('dc-miss').first().trigger('focus');
            return;
        }
        $('#dcSave').prop('disabled', true);
        GF.post({ action: 'scan_save', barcodes: JSON.stringify(list.map(function (t) { return t.barcode; })), racks: JSON.stringify(racks) }).done(function (res) {
            GF.toast(res.message || 'Saved.');
            list = [];
            units = {};
            draw();
            focusBox();
        }).fail(function (m) {
            $('#dcSaveMsg').text(m);
        }).always(function () { $('#dcSave').prop('disabled', false); });
    }

    /* ---------- camera (phone / laptop): html5-qrcode reads the sticker QR ---------- */
    var cam = null, lastCode = '', lastAt = 0;
    function camOn() {
        if (typeof Html5Qrcode === 'undefined') { $('#dcMsg').text('Camera scanner could not load. Please check the internet and refresh.'); return; }
        $('#dcScan').trigger('blur');
        $('#dcCamBox').show();
        $('#dcCam').html('<i class="fa fa-stop"></i> Stop camera');
        cam = new Html5Qrcode('dcReader');
        cam.start({ facingMode: 'environment' }, { fps: 10, qrbox: 220 }, function (text) {
            var now = Date.now();
            if (busy || (text === lastCode && now - lastAt < 3000)) { return; }   // still checking the last one / same sticker still in front of the camera
            lastCode = text; lastAt = now;
            scan(text);
        }).catch(function (e) {
            $('#dcMsg').text('Camera not started: ' + (e && e.message ? e.message : e) + ' (the browser must allow the camera).');
            camOff();
        });
    }
    function camOff() {
        var c = cam;
        cam = null;
        $('#dcCamBox').hide();
        $('#dcCam').html('<i class="fa fa-camera"></i> Camera');
        lastCode = '';
        if (c) { c.stop().then(function () { c.clear(); }, function () {}); }
    }

    $(function () {
        draw();
        $('#dcAdd').on('click', function () { scan(); });
        $('#dcCam').on('click', function () { if (cam) { camOff(); } else { camOn(); } });
        $('#dcScan').trigger('focus');
        $('#dcScan').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); scan(); } });
        $('#dcRacks').on('change', '.dcRack', function () {
            units[$(this).data('unit')].pick = $(this).val();
            $(this).toggleClass('dc-miss', !$(this).val());
            if (!$('.dcRack.dc-miss').length) { $('#dcSaveMsg').text(''); }
        });
        $('#dcBody').on('click', '.dcDel', function () {
            var c = String($(this).closest('tr').data('code'));
            list = list.filter(function (t) { return t.barcode !== c; });
            draw();
        });
        $('#dcSave').on('click', save);
        $(window).on('beforeunload', function () { if (list.length) { return 'Scanned trays are not saved.'; } });
    });
})(jQuery);
