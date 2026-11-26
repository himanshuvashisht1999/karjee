/*
 * Germination Check: the tray popup on the order list (index.php).
 *   Scan tray / Add by hand -> scan the tray QR -> its order and open check are found (a new check is started when the
 *   order has none) -> count the tray right here: camera (Scan tray) or the simple form (Add by hand)
 *   -> Save & next tray (back to the QR) or Save & close. When the check reaches 10% a Finish check button appears.
 */
(function ($, GC) {
    'use strict';

    var mode = 'hand';       // 'camera' or 'hand'
    var cur = null;          // tray_resolve data of the tray being counted
    var layouts = [];
    var photoBlob = null;
    var lastEdited = 'germ';
    var saving = false;

    function n(id) { var v = $('#' + id).val(); return v === '' ? null : parseInt(v, 10); }

    /* ---------- header: tray, order, check progress ---------- */
    function head() {
        if (!cur) { $('#tpHead').hide(); return; }
        var o = cur.order, s = cur.session, t = cur.tray, b = cur.bed, bi = cur.beds || {};
        var bedTxt = '', bw = 0;
        if (b) {
            bw = Math.min(100, b.scanned * 100 / Math.max(1, b.need));
            bedTxt = '<div class="tp-bed' + (b.done ? ' done' : '') + '"><div class="tp-bed-name"><i class="fa fa-th-large"></i> ' + GC.esc(b.label) + '</div>' +
                '<div class="tp-prog"><div class="gc-progress"><div class="bar' + (b.done ? ' done' : '') + '" style="width:' + bw + '%"></div></div>' +
                '<span><b>' + b.scanned + ' of ' + b.need + '</b> trays' + (b.done ? ' <i class="fa fa-check pct-good"></i>' : '') + '</span></div>' +
                (b.done ? '<div class="tp-bed-msg">This bed is complete. You can add more, or scan a tray from another bed.</div>' : '') + '</div>';
        }
        $('#tpHead').show().html(
            '<div class="tp-line1"><span class="mono"><i class="fa fa-qrcode"></i> ' + GC.esc(t.qr) + '</span>' +
            '<span class="tp-cav">' + t.traycavity + ' cavities</span></div>' +
            '<div class="tp-line2"><b class="mono">' + GC.esc(o.stockorder_no) + '</b>' + (o.part_label ? ' ' + GC.esc(o.part_label) : '') +
            ' &middot; ' + GC.esc(o.product_name || '') + '</div>' + bedTxt +
            '<div class="tp-beds-done">Check ' + s.check_no + ' &middot; beds done <b>' + (bi.beds_done || 0) + ' of ' + (bi.beds_total || 0) + '</b>' +
            ' &middot; ' + s.trays_checked + ' trays scanned</div>' +
            (bi.all_done ? '<button type="button" class="btn btn-gc btn-sm btn-block mt-2" id="tpFinish"><i class="fa fa-check"></i> Every bed done: Finish check ' + s.check_no + '</button>' : ''));
    }

    function show(part) {
        $('#qrStep, #camPanel, #tpForm, #tpFooter').hide();
        if (part === 'qr') { $('#qrStep').show(); }
        if (part === 'form') { $('#tpForm, #tpFooter').show(); }
        if (part === 'camera') { $('#camPanel').show(); }
    }

    /* ---------- step 1: tray QR ---------- */
    function startQr() {
        cur = null;
        window.GCCam.close();
        head();
        $('#tpTitle').text(mode === 'camera' ? 'Scan tray (camera count)' : 'Scan tray');
        show('qr');
        window.GCQr.open(onQr);
    }

    function onQr(d) {
        if (d.already_counted && d.session) {
            window.GCQr.rescan();      // (clears the result box, so the warning goes in after)
            $('#qrResult').html('<div class="gc-warn mt-2">Tray <b>' + GC.esc(d.tray.qr) + '</b> is already counted in check ' + d.session.check_no +
                ' of ' + GC.esc(d.order.stockorder_no) + '. Scan another tray.</div>');
            return;
        }
        window.GCQr.message('Opening the check…');
        // the order's open check, or a new one started now
        window.GCQr.resolve(d.tray.qr, true).then(function (r) {
            window.GCQr.message('');
            cur = r;
            layouts = r.layouts || layouts;
            head();
            if (r.created) { GC.toast('Check ' + r.session.check_no + ' started for ' + r.order.stockorder_no); }
            if (window.GCTray && window.GCTray.onResolved) { window.GCTray.onResolved(r); }
            if (mode === 'camera') { startCamera(); } else { openForm(); }
        }, function (m) { window.GCQr.message(m, 'err'); window.GCQr.rescan(); });
    }

    /* ---------- step 2a: count by hand ---------- */
    function openForm() {
        window.GCCam.close();
        $('#tpTotal').val(cur.tray.traycavity || '');
        $('#tpGerm, #tpFail, #tpRemark').val('');
        setPhoto(null);
        lastEdited = 'germ';
        live();
        show('form');
        setTimeout(function () { $('#tpGerm').trigger('focus'); }, 200);
    }

    function sync() {
        var total = n('tpTotal');
        if (total > 0) {
            if (lastEdited === 'germ' && n('tpGerm') !== null) { $('#tpFail').val(Math.max(0, total - n('tpGerm'))); }
            if (lastEdited === 'fail' && n('tpFail') !== null) { $('#tpGerm').val(Math.max(0, total - n('tpFail'))); }
        }
        live();
    }

    function live() {
        var t = n('tpTotal'), g = n('tpGerm'), f = n('tpFail');
        if (!t || g === null || f === null) { $('#tpLive').empty(); return; }
        if (g + f !== t) { $('#tpLive').html('<span class="pct-low">Germinated + Failed (' + (g + f) + ') is not ' + t + '</span>'); return; }
        $('#tpLive').html('<span class="pct-good">Germination ' + GC.pct(GC.pctOf(g, t)) + '</span><span class="pct-low">Failure ' + GC.pct(GC.pctOf(f, t)) + '</span>');
    }

    function setPhoto(b) {
        photoBlob = b || null;
        if (window.GCPhoto) { window.GCPhoto.stop(); }
        if (b) {
            $('#tpPhotoImg').attr('src', URL.createObjectURL(b));
            $('#tpPhotoPrev').show();
        } else {
            $('#tpPhotoImg').removeAttr('src');
            $('#tpPhotoPrev').hide();
        }
    }

    function shrink(file) {
        var d = $.Deferred(), img = new Image(), url = URL.createObjectURL(file);
        img.onload = function () {
            var k = Math.min(1, 1600 / Math.max(img.naturalWidth, img.naturalHeight)), c = document.createElement('canvas');
            c.width = Math.round(img.naturalWidth * k);
            c.height = Math.round(img.naturalHeight * k);
            c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
            URL.revokeObjectURL(url);
            c.toBlob(function (b) { if (b) { d.resolve(b); } else { d.reject(); } }, 'image/jpeg', 0.82);
        };
        img.onerror = function () { URL.revokeObjectURL(url); d.reject(); };
        img.src = url;
        return d.promise();
    }

    function saveForm(next) {
        var t = n('tpTotal'), g = n('tpGerm'), f = n('tpFail');
        if (!t || t < 1) { GC.error('Please enter the total cavities.'); return; }
        if (g === null || f === null) { GC.error('Please enter germinated or failed.'); return; }
        if (g < 0 || f < 0 || g + f !== t) { GC.error('Germinated + Failed must be equal to Total cavities.'); return; }
        save({ total_cavities: t, germinated: g, failed: f, remarks: $('#tpRemark').val() }, photoBlob ? { photo: photoBlob } : {}, next);
    }

    /* ---------- step 2b: count with the camera ---------- */
    function layoutFor(trayid, cav) {
        return layouts.filter(function (x) { return x.trayid === Number(trayid); })[0] ||
            layouts.filter(function (x) { return x.cavities === Number(cav); })[0] || null;
    }

    function startCamera() {
        var l = layoutFor(cur.tray.trayid, cur.tray.traycavity);
        if (!l) { GC.toast('Tray layout unknown: enter the counts by hand', 'info'); openForm(); return; }
        show('camera');
        window.GCQr.stop().then(function () {
            window.GCCam.open({
                rows: l.rows, cols: l.cols, label: l.name, guess: l.guess, rf: cur.rf || { enabled: false },
                onDone: function (r, next) {
                    var data = { total_cavities: r.total, germinated: r.germinated, failed: r.failed, remarks: '',
                        auto_total: r.total, auto_germinated: r.autoGerminated, cam_new: '1', cell_rows: r.rows, cell_cols: r.cols,
                        auto_cell_map: r.autoMap, cell_map: r.cellMap, count_method: r.method || 'GREEN', model_ref: r.modelRef || '',
                        unsure_cells: r.unsure || 0 };
                    var files = {};
                    if (r.photo) { files.photo = r.photo; }
                    if (r.warped) { files.warped = r.warped; }
                    save(data, files, next);
                },
                onCancel: openForm,
                onLayout: function () { toggleLayoutEdit(l.trayid); }
            });
        });
    }

    function toggleLayoutEdit(trayid) {
        var $b = $('#camLayoutEdit');
        if ($b.is(':visible')) { $b.hide(); return; }
        $('#lTray').html(layouts.map(function (x) {
            return '<option value="' + x.trayid + '"' + (x.trayid === trayid ? ' selected' : '') + '>' + GC.esc(x.name) + ' (' + x.cavities + ')</option>';
        }).join('')).off('change').on('change', fillLayout);
        fillLayout();
        $b.show();
    }
    function fillLayout() {
        var x = layoutFor($('#lTray').val());
        $('#lRows').val(x ? x.rows : '');
        $('#lCols').val(x ? x.cols : '');
    }

    /* ---------- save ---------- */
    function save(data, files, next) {
        if (saving || !cur) { return; }
        saving = true;
        var fd = new FormData();
        fd.append('action', 'tray_save');
        fd.append('session_id', cur.session.session_id);
        fd.append('entry_id', 0);
        fd.append('tray_qr', cur.tray.qr);
        $.each(data, function (k, v) { fd.append(k, v == null ? '' : v); });
        $.each(files, function (k, b) { fd.append(k, b, k + '.jpg'); });
        $('#tpSaveNext, #tpSaveClose').prop('disabled', true);
        GC.post(fd, { processData: false, contentType: false }).then(function (res) {
            var t = res.data.totals || {}, b = res.data.bed, bi = res.data.beds;
            cur.session.trays_checked = t.trays || cur.session.trays_checked + 1;
            if (bi) { cur.beds = bi; }
            if (b) { cur.bed = b; }
            if (bi && bi.all_done && b && b.scanned === b.need) {
                window.Swal && window.Swal.fire({ icon: 'success', title: 'Every bed is done',
                    text: 'All ' + bi.beds_total + ' beds have ' + 10 + '% of their trays. You can finish check ' + cur.session.check_no + ' now.', timer: 4000 });
            } else if (b && b.done && b.scanned === b.need) {
                window.Swal && window.Swal.fire({ icon: 'success', title: b.label + ' complete',
                    text: 'This bed has ' + b.scanned + ' of ' + b.need + ' trays. Now scan a tray from another bed (' +
                        (bi.beds_total - bi.beds_done) + ' bed' + (bi.beds_total - bi.beds_done === 1 ? '' : 's') + ' left).', timer: 3500 });
            } else {
                GC.toast('Tray saved' + (b ? ' · ' + b.label + ': ' + b.scanned + ' of ' + b.need : ''));
            }
            if (window.GCTray && window.GCTray.onSaved) { window.GCTray.onSaved(res, cur); }
            if (next) {
                var keep = cur;
                startQr();
                // keep showing the order's progress until the next tray is scanned
                cur = keep;
                head();
                cur = null;
            } else {
                $('#trayPop').modal('hide');
            }
        }, function (m) {
            GC.error(m);
            if (mode === 'camera') { openForm(); }    // camera count failed to save: let them see / fix it by hand
        }).always(function () {
            saving = false;
            $('#tpSaveNext, #tpSaveClose').prop('disabled', false);
        });
    }

    function finishCheck(sessionId, checkNo) {
        GC.confirm('Finish check ' + checkNo + '?', 'Every bed has 10% of its trays. The order report will show this result.', 'Finish')
            .then(function (ok) {
                if (!ok) { return; }
                GC.post({ action: 'session_finish', session_id: sessionId }).then(function (res) {
                    GC.toast(res.message);
                    if (window.GCTray && window.GCTray.onFinished) { window.GCTray.onFinished(sessionId); }
                    $('#trayPop').modal('hide');
                }, GC.error);
            });
    }

    $(function () {
        var lastShown = null;   // keeps the order shown in the header after Save & next, for the Finish button
        $('#btnScanTray').on('click', function () { mode = 'camera'; $('#trayPop').modal('show'); });
        $('#btnHandTray').on('click', function () { mode = 'hand'; $('#trayPop').modal('show'); });
        $('#trayPop').on('shown.bs.modal', startQr)
            .on('hide.bs.modal', function () { window.GCQr.stop(); window.GCCam.close(); window.GCPhoto.stop(); cur = null; })
            .on('click', '#tpFinish', function () {
                var s = (cur || lastShown || {}).session;
                if (s) { finishCheck(s.session_id, s.check_no); }
            });
        // remember the last order for the Finish button shown during the next QR scan
        var origHead = head;
        head = function () { if (cur) { lastShown = cur; } origHead(); };

        $('#tpGerm').on('input', function () { lastEdited = 'germ'; sync(); });
        $('#tpFail').on('input', function () { lastEdited = 'fail'; sync(); });
        $('#tpTotal').on('input', sync);
        $('[data-tp-step]').on('click', function () {
            var id = $(this).data('tp-step'), t = n('tpTotal') || 1000;
            $('#' + id).val(Math.max(0, Math.min(t, (n(id) || 0) + Number($(this).data('by')))));
            lastEdited = id === 'tpGerm' ? 'germ' : 'fail';
            sync();
        });
        // Tray photo: Take photo (live camera; falls back to the phone camera app) or Upload (any saved photo)
        $('#tpTake').on('click', function () {
            window.GCPhoto.take('#tpCamBox', setPhoto, function () { $('#tpCapture').trigger('click'); });
        });
        $('#tpUpload, #tpCapture').on('change', function () {
            var f = this.files && this.files[0];
            this.value = '';
            if (!f) { return; }
            // Save waits until the photo is ready (a big phone photo takes about a second to shrink)
            var $save = $('#tpSaveNext, #tpSaveClose').prop('disabled', true);
            $('#tpLive').append('<span class="muted tp-prep">Preparing photo…</span>');
            window.GCPhoto.shrink(f).then(setPhoto, function () { GC.error('This file could not be read as a photo.'); })
                .always(function () { $save.prop('disabled', false); $('.tp-prep').remove(); });
        });
        $('#tpPhotoDel').on('click', function () { setPhoto(null); });
        $('#tpSaveNext').on('click', function () { saveForm(true); });
        $('#tpSaveClose').on('click', function () { saveForm(false); });
        $('#tpUseCamera').on('click', startCamera);
        $('#lSave').on('click', function () {
            var trayid = Number($('#lTray').val());
            GC.post({ action: 'layout_save', trayid: trayid, rows: $('#lRows').val(), cols: $('#lCols').val() }).then(function (res) {
                layouts = res.data || layouts;
                var x = layoutFor(trayid);
                window.GCCam.setLayout(x.rows, x.cols, x.name, x.guess);
                $('#camLayoutEdit').hide();
                GC.toast(res.message);
            }, function (m) { $('#lHint').addClass('err').text(m); });
        });
    });
})(jQuery, window.GC);
