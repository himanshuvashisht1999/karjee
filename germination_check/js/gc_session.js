/* Germination Check: one check (session) of an order: count at least 10% of its trays with the camera (or by hand). */
(function ($, GC) {
    'use strict';

    var sid = Number($('#gcSession').data('id')) || 0;
    var S = null;            // the check
    var trays = [];
    var lastEdited = 'germ'; // which count the user typed last: 'germ' or 'fail'
    var photoBlob = null;    // new photo to upload (already shrunk)
    var removePhoto = false;
    var saveAndNext = false;
    var layouts = [];        // rows x columns of every tray type
    var camData = null;      // cavity maps of a camera count not saved yet
    var camTrayId = 0;       // tray type used for the camera grid
    var rfInfo = { enabled: false };   // Roboflow model on / off (from the server, never the key)
    var trayQr = '';         // QR of the tray being counted ('' = tray without QR label)
    var trayMode = 'hand';   // how the new tray is counted after its QR: 'camera' or 'hand'

    function load() {
        return GC.post({ action: 'session_get', session_id: sid }).then(function (res) {
            S = res.data.session;
            trays = res.data.trays || [];
            layouts = res.data.layouts || [];
            rfInfo = res.data.rf || { enabled: false };
            GC.lowPct = Number(res.data.low_pct) || GC.lowPct;
            renderHead();
            renderTrays();
            renderTrend(res.data.checks || []);
        }, function (msg) {
            $('#infoStrip').html('<span class="pct-low">' + GC.esc(msg) + '</span>');
            $('#trayBody').html('<tr><td colspan="11" class="gc-empty">' + GC.esc(msg) + '</td></tr>');
            $('#actionBar').hide();
        });
    }

    function isOpen() { return S && S.status === 'Open'; }

    function renderHead() {
        $('#hTitle').text('Check ' + S.check_no + ' (' + S.session_no + ')');
        $('#hStatus').html(GC.statusBadge(S.status));
        $('#hSub').text(S.stockorder_no + (S.part_label ? ' (' + S.part_label + ')' : '') + ' · ' + (S.product_name || ''));
        document.title = 'Germination check ' + S.session_no;
        $('.gc-back').attr('href', GC.orderUrl(S.stockorder_no, S.roottype)).html('<i class="fa fa-arrow-left"></i> ' + GC.esc(S.stockorder_no));

        var kv = function (k, v) { return '<span><span class="k">' + k + ':</span> <span class="v">' + v + '</span></span>'; };
        var days = S.days_after_sowing !== null ? ' (' + S.days_after_sowing + ' days after sowing)' : '';
        $('#infoStrip').html(
            kv('Order', GC.esc(S.stockorder_no)) +
            kv('Client order', GC.esc(S.psono || '-')) +
            (S.part_label ? kv('Part', GC.esc(S.part_label)) : '') +
            kv('Check no', S.check_no + ' of this order') +
            kv('Sown on', GC.date(S.sowing_date) || '-') +
            kv('Check date', GC.date(S.check_date) + days) +
            kv('Trays in order', GC.int(S.total_trays) + ' (' + GC.int(S.total_cavities_sown) + ' cavities)') +
            kv('Must check', GC.int(S.min_trays) + ' trays (' + Number(S.min_percent) + '%)') +
            (S.remarks ? kv('Remarks', GC.esc(S.remarks)) : '') +
            (S.completed_at ? kv('Finished by', GC.esc(S.completed_by) + ', ' + GC.dateTime(S.completed_at)) : '')
        );

        var open = isOpen();
        $('#btnAdd, #btnFinish, #btnCamera').toggle(open);
        $('#btnReopen').toggle(S.status === 'Completed');
        $('#btnCancel').toggle(S.status !== 'Cancelled');
    }

    function totals() {
        var t = { trays: trays.length, cav: 0, germ: 0, fail: 0 };
        trays.forEach(function (r) {
            t.cav += Number(r.total_cavities);
            t.germ += Number(r.germinated);
            t.fail += Number(r.failed);
        });
        t.gp = GC.pctOf(t.germ, t.cav);
        t.fp = GC.pctOf(t.fail, t.cav);
        return t;
    }

    function renderTrays() {
        var t = totals();
        var min = Number(S.min_trays) || 1;
        var done = t.trays >= min;
        $('#progBar').css('width', Math.min(100, t.trays * 100 / min) + '%').toggleClass('done', done);
        var p = GC.trayProgress(t.trays, min, S.total_trays, S.min_percent);
        $('#progTxt').html('<b>' + p.done + ' of ' + p.min + ' trays</b> checked (' + p.pctOfTrays + '% of ' + GC.int(p.total) + ' trays). ' +
            (done ? '<span class="pct-good"><i class="fa fa-check"></i> ' + Number(S.min_percent) + '% minimum reached, you can finish</span>'
                : '<span class="muted">Minimum ' + Number(S.min_percent) + '%: ' + (min - t.trays) + ' more tray' + (min - t.trays === 1 ? '' : 's') + ' needed</span>'));
        $('#btnFinish').toggleClass('btn-gc', done).toggleClass('btn-light', !done)
            .html('<i class="fa fa-check"></i> Finish check' + (done ? '' : ' <span class="muted">(' + (min - t.trays) + ' more)</span>'));

        $('#tTrays').text(GC.int(t.trays));
        $('#tCav').text(GC.int(t.cav));
        $('#tGerm').text(GC.int(t.germ));
        $('#tFail').text(GC.int(t.fail));
        $('#tPct').html(t.cav ? GC.pct(t.gp) + ' / ' + GC.pct(t.fp) : '-');
        $('#tEst').text(t.cav && Number(S.total_cavities_sown) ? GC.int(Math.round(Number(S.total_cavities_sown) * t.germ / t.cav)) : '-');
        $('#trayCount').text(t.trays + ' tray' + (t.trays === 1 ? '' : 's'));

        if (!trays.length) {
            $('#trayBody').html('<tr><td colspan="11" class="gc-empty">' +
                (isOpen() ? 'No trays yet. Click <b>Scan tray</b> to count the first tray.' : 'No trays in this check.') + '</td></tr>');
            $('#trayFoot').empty();
            $('#trayCards').html('<div class="gc-empty">' + (isOpen() ? 'No trays yet. Tap <b>Scan tray</b> to start.' : 'No trays in this check.') + '</div>');
            return;
        }
        var open = isOpen();
        $('#trayBody').html(trays.map(function (r, i) {
            var gp = GC.pctOf(r.germinated, r.total_cavities);
            var edited = r.edited_at ? ' title="Changed by ' + GC.esc(r.edited_by) + ' on ' + GC.dateTime(r.edited_at) + '"' : '';
            return '<tr data-id="' + r.entry_id + '">' +
                '<td class="num">' + (i + 1) + '</td>' +
                '<td class="mono">' + (r.tray_qr ? GC.esc(r.tray_qr) : '<span class="muted">No QR</span>') + '</td>' +
                '<td class="num">' + GC.int(r.total_cavities) + '</td>' +
                '<td class="num pct-good">' + GC.int(r.germinated) + '</td>' +
                '<td class="num pct-fail">' + GC.int(r.failed) + '</td>' +
                '<td class="num ' + GC.pctCls(gp) + '">' + GC.pct(gp) + '</td>' +
                '<td>' + GC.sourceBadge(r.source) +
                (r.source === 'AUTO_EDITED' && r.auto_germinated !== null ? ' <span class="muted">camera said ' + GC.int(r.auto_germinated) + '</span>' : '') +
                (r.count_method === 'MODEL' ? ' <span class="muted" title="' + GC.esc(r.model_ref || '') + '">model' + (Number(r.unsure_cells) ? ', ' + r.unsure_cells + ' checked' : '') + '</span>' : '') + '</td>' +
                '<td>' + (r.photo_path ? '<img class="gc-thumb" src="' + GC.esc(r.photo_path) + '" alt="Tray photo" data-photo="' + GC.esc(r.photo_path) + '" data-no="' + (i + 1) + '">' : GC.dash) + '</td>' +
                '<td>' + (r.remarks ? GC.esc(r.remarks) : '') + '</td>' +
                '<td' + edited + '>' + GC.esc(r.entered_by) + ' <span class="muted">' + GC.dateTime(r.entered_at) + (r.edited_at ? ' &middot; changed' : '') + '</span></td>' +
                '<td class="acts">' + (open
                    ? '<button type="button" class="btn btn-gc-outline btn-edit" title="Change counts"><i class="fa fa-edit"></i> Edit</button> ' +
                      '<button type="button" class="btn btn-gc-red btn-del" title="Remove this tray"><i class="fa fa-trash"></i></button>'
                    : '') + '</td>' +
                '</tr>';
        }).join(''));
        // Phone: one card per tray
        $('#trayCards').html(trays.map(function (r, i) {
            var gp = GC.pctOf(r.germinated, r.total_cavities);
            return '<div class="gc-mcard" data-id="' + r.entry_id + '">' +
                '<div class="top"><b>Tray ' + (i + 1) + '</b> <span class="mono">' + GC.esc(r.tray_qr || 'No QR') + '</span>' +
                '<span class="right">' + GC.sourceBadge(r.source) + '</span></div>' +
                '<div class="nums">' +
                '<div><span>Cavities</span><b>' + GC.int(r.total_cavities) + '</b></div>' +
                '<div><span>Germinated</span><b class="pct-good">' + GC.int(r.germinated) + '</b></div>' +
                '<div><span>Failed</span><b class="pct-fail">' + GC.int(r.failed) + '</b></div>' +
                '<div><span>Germ. %</span><b class="' + GC.pctCls(gp) + '">' + GC.pct(gp) + '</b></div>' +
                '</div>' +
                ((r.photo_path || open) ? '<div class="acts">' +
                    (r.photo_path ? '<img class="gc-thumb" src="' + GC.esc(r.photo_path) + '" alt="Tray photo" data-photo="' + GC.esc(r.photo_path) + '" data-no="' + (i + 1) + '">' : '') +
                    (open ? '<button type="button" class="btn btn-gc-outline btn-sm btn-edit"><i class="fa fa-edit"></i> Edit</button>' +
                        '<button type="button" class="btn btn-gc-red btn-sm btn-del"><i class="fa fa-trash"></i> Remove</button>' : '') +
                    '</div>' : '') +
                '</div>';
        }).join(''));
        $('#trayFoot').html('<tr><td>Total</td><td></td><td class="num">' + GC.int(t.cav) + '</td><td class="num pct-good">' + GC.int(t.germ) +
            '</td><td class="num pct-fail">' + GC.int(t.fail) + '</td><td class="num ' + GC.pctCls(t.gp) + '">' + GC.pct(t.gp) +
            '</td><td colspan="5">Failure ' + GC.pct(t.fp) + '</td></tr>');
    }

    function renderTrend(checks) {
        if (checks.length < 2) { $('#trendCard').hide(); return; }
        $('#trendCard').show();
        $('#trend').html(checks.map(function (c) {
            var inner = '<span>' + GC.esc(c.session_no) + ' &middot; check ' + c.check_no + '</span>' +
                '<b class="' + GC.pctCls(c.germination_pct) + '">' + GC.pct(c.germination_pct) + '</b>' +
                '<span class="muted">' + GC.date(c.check_date) + (c.days_after_sowing !== null ? ' &middot; day ' + c.days_after_sowing : '') +
                ' &middot; ' + c.trays_checked + ' trays' + (c.status === 'Open' ? ' &middot; open' : '') + '</span>';
            return Number(c.session_id) === sid ? '<span class="cur">' + inner + '</span>'
                : '<a href="' + GC.esc(GC.sessionUrl(c.session_id)) + '">' + inner + '</a>';
        }).join(''));
    }

    /* ---------- Tray popup ---------- */
    function n(id) { var v = $('#' + id).val(); return v === '' ? null : parseInt(v, 10); }

    function syncCounts() {
        var total = n('eTotal');
        if (total !== null && total > 0) {
            if (lastEdited === 'germ' && n('eGerm') !== null) {
                $('#eFail').val(Math.max(0, total - n('eGerm')));
            } else if (lastEdited === 'fail' && n('eFail') !== null) {
                $('#eGerm').val(Math.max(0, total - n('eFail')));
            }
        }
        live();
    }

    function live() {
        var total = n('eTotal'), g = n('eGerm'), f = n('eFail');
        if (!total || g === null || f === null) { $('#eLive').empty(); return; }
        if (g + f !== total) {
            $('#eLive').html('<span class="pct-low">Germinated + Failed (' + (g + f) + ') is not equal to ' + total + '</span>');
            return;
        }
        $('#eLive').html('<span class="pct-good">Germination ' + GC.pct(GC.pctOf(g, total)) + '</span><span class="pct-low">Failure ' + GC.pct(GC.pctOf(f, total)) + '</span>');
        var at = $('#eAutoTotal').val(), ag = $('#eAutoGerm').val();
        if (at !== '' && ag !== '') {
            var same = Number(at) === total && Number(ag) === g;
            $('#eAutoNote').show().html(same ? 'Camera count, not changed.' : 'Camera counted ' + ag + ' of ' + at + '. Your correction will be saved as <b>Camera, corrected</b>.');
        }
    }

    function resetPhoto(path) {
        photoBlob = null;
        removePhoto = false;
        $('#ePhoto').val('');
        if (path) {
            $('#ePhotoImg').attr('src', path);
            $('#ePhotoPrev').show();
        } else {
            $('#ePhotoImg').removeAttr('src');
            $('#ePhotoPrev').hide();
        }
    }

    /* ---------- Camera counting (gc_camera.js) ---------- */
    function layoutFor(trayid) {
        var l = layouts.filter(function (x) { return x.trayid === Number(trayid); })[0];
        if (!l) {
            var cav = Number($('#eTotal').val()) || Number(S.usual_cavity) || 0;
            l = layouts.filter(function (x) { return x.cavities === cav; })[0];
        }
        return l || null;
    }

    function showForm() {
        window.GCQr.stop();
        $('#qrStep, #camPanel, #camLayoutEdit').hide();
        $('#formPanel, #trayFooter').show();
        $('#eQrLine').html(trayQr ? '<i class="fa fa-qrcode"></i> Tray <b class="mono">' + GC.esc(trayQr) + '</b>' : '<span class="muted">Tray without QR label</span>');
    }

    /* ---------- Step 1 of a new tray: its QR ---------- */
    function showQrStep() {
        window.GCCam.close();
        $('#camPanel, #formPanel, #trayFooter').hide();
        window.GCQr.open(onQrFound);
    }

    /** QR read: same check -> count it; another order -> offer to go to that order's check (started if none is open). */
    function onQrFound(d) {
        if (d.session && d.session.session_id === sid) {
            if (d.already_counted) {
                $('#qrResult').html(window.GCQr.card(d) + '<button type="button" class="btn btn-gc btn-block mt-2" id="qrAgainBtn"><i class="fa fa-qrcode"></i> Scan another tray</button>');
                return;
            }
            useTray(d.tray);
            return;
        }
        $('#qrResult').html(window.GCQr.card(d) +
            '<div class="gc-warn mt-2">This tray is from another order, not from this check.</div>' +
            '<button type="button" class="btn btn-gc btn-block mt-2" id="qrOtherBtn">' + (d.session ? 'Go to check ' + d.session.check_no : 'Start a check') +
            ' of ' + GC.esc(d.order.stockorder_no) + ' and count this tray</button>' +
            '<button type="button" class="btn btn-light btn-block mt-1" id="qrAgainBtn">Scan another tray</button>');
        $('#qrOtherBtn').data('qr', d.tray.qr);
    }

    function useTray(t) {
        trayQr = t ? t.qr : '';
        if (t) {
            if (t.trayid) { camTrayId = t.trayid; }
            if (t.traycavity > 0) { $('#eTotal').val(t.traycavity); }
        }
        if (trayMode === 'camera') {
            showForm();
            startCamera();
        } else {
            showForm();
            setTimeout(function () { $('#eGerm').trigger('focus'); }, 150);
        }
    }

    function startCamera() {
        var l = layoutFor(camTrayId || S.usual_trayid);
        if (!l) { GC.error('The tray type of this order is not known. Type the counts by hand.'); return; }
        camTrayId = l.trayid;
        $('#formPanel, #trayFooter, #qrStep').hide();
        window.GCQr.stop().then(function () { window.GCCam.open({
            rows: l.rows, cols: l.cols, label: l.name, guess: l.guess, rf: rfInfo,
            onDone: function (r, next) {
                showForm();
                camData = { rows: r.rows, cols: r.cols, autoMap: r.autoMap, cellMap: r.cellMap, warped: r.warped,
                    method: r.method, modelRef: r.modelRef, unsure: r.unsure };
                $('#eTotal').val(r.total);
                $('#eGerm').val(r.germinated);
                $('#eFail').val(r.failed);
                $('#eAutoTotal').val(r.total);
                $('#eAutoGerm').val(r.autoGerminated);
                lastEdited = 'germ';
                if (r.photo) {
                    photoBlob = r.photo;
                    removePhoto = false;
                    $('#ePhoto').val('');
                    $('#ePhotoImg').attr('src', URL.createObjectURL(r.photo));
                    $('#ePhotoPrev').show();
                }
                live();
                saveTray(null, next);   // camera counts are saved at once; Edit changes them later
            },
            onCancel: showForm,
            onLayout: toggleLayoutEdit
        }); });
    }

    function toggleLayoutEdit() {
        var $box = $('#camLayoutEdit');
        if ($box.is(':visible')) { $box.hide(); return; }
        $('#lTray').html(layouts.map(function (l) {
            return '<option value="' + l.trayid + '"' + (l.trayid === camTrayId ? ' selected' : '') + '>' + GC.esc(l.name) + ' (' + l.cavities + ')</option>';
        }).join(''));
        fillLayoutInputs();
        $box.show();
    }

    function fillLayoutInputs() {
        var l = layoutFor($('#lTray').val());
        $('#lRows').val(l ? l.rows : '');
        $('#lCols').val(l ? l.cols : '');
        $('#lHint').removeClass('err').text('Count the cavities along the short side (rows) and the long side (columns) of the tray once. It is saved for everyone.');
    }

    function saveLayout() {
        var trayid = Number($('#lTray').val()), r = Number($('#lRows').val()), c = Number($('#lCols').val());
        GC.post({ action: 'layout_save', trayid: trayid, rows: r, cols: c }).then(function (res) {
            layouts = res.data || layouts;
            camTrayId = trayid;
            var l = layoutFor(trayid);
            window.GCCam.setLayout(l.rows, l.cols, l.name, l.guess);
            $('#camLayoutEdit').hide();
            GC.toast(res.message);
        }, function (msg) { $('#lHint').addClass('err').text(msg); });
    }

    /**
     * Open the tray popup. entry = tray to change (no QR step), or null for a new tray:
     * mode 'camera' / 'hand'; preset = tray_resolve data of a QR already read (skips the QR step).
     */
    function openTray(entry, mode, preset) {
        window.GCCam.close();
        camData = null;
        trayMode = mode || 'hand';
        trayQr = entry ? (entry.tray_qr || '') : '';
        camTrayId = entry && entry.trayid ? Number(entry.trayid) : 0;
        var e = entry || null;
        var no = e ? trays.indexOf(e) + 1 : trays.length + 1;
        $('#trayModalTitle').text((e ? 'Change tray ' : 'Tray ') + no + ' of at least ' + GC.int(S.min_trays));
        $('#eId').val(e ? e.entry_id : 0);
        $('#eTotal').val(e ? e.total_cavities : (Number(S.usual_cavity) || ''));
        $('#eGerm').val(e ? e.germinated : '');
        $('#eFail').val(e ? e.failed : '');
        $('#eAutoTotal').val(e && e.auto_total !== null ? e.auto_total : '');
        $('#eAutoGerm').val(e && e.auto_germinated !== null ? e.auto_germinated : '');
        $('#eAutoNote').hide().empty();
        $('#eRemarks').val(e ? (e.remarks || '') : '');
        lastEdited = 'germ';
        resetPhoto(e ? e.photo_path : null);
        live();
        $('#trayModal').modal('show');
        if (entry) { showForm(); return; }
        if (preset) { onQrFound(preset); return; }
        showQrStep();
    }

    /** Shrink a phone photo to max 1600 px JPEG before upload. */
    function shrinkPhoto(file) {
        var d = $.Deferred();
        var img = new Image();
        var url = URL.createObjectURL(file);
        img.onload = function () {
            var max = 1600, w = img.naturalWidth, h = img.naturalHeight;
            var k = Math.min(1, max / Math.max(w, h));
            var c = document.createElement('canvas');
            c.width = Math.round(w * k);
            c.height = Math.round(h * k);
            c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
            URL.revokeObjectURL(url);
            c.toBlob(function (b) { if (b) { d.resolve(b); } else { d.reject(); } }, 'image/jpeg', 0.82);
        };
        img.onerror = function () { URL.revokeObjectURL(url); d.reject(); };
        img.src = url;
        return d.promise();
    }

    function saveTray(e, next) {
        if (e) { e.preventDefault(); }
        saveAndNext = !!next;
        var total = n('eTotal'), g = n('eGerm'), f = n('eFail');
        if (!total || total < 1) { GC.error('Please enter the total cavities of the tray.'); return; }
        if (g === null || f === null) { GC.error('Please enter germinated or failed.'); return; }
        if (g < 0 || f < 0) { GC.error('Counts cannot be less than 0.'); return; }
        if (g + f !== total) { GC.error('Germinated + Failed must be equal to Total cavities.'); return; }

        var fd = new FormData();
        fd.append('action', 'tray_save');
        fd.append('session_id', sid);
        fd.append('entry_id', $('#eId').val());
        fd.append('tray_qr', trayQr);
        fd.append('total_cavities', total);
        fd.append('germinated', g);
        fd.append('failed', f);
        fd.append('auto_total', $('#eAutoTotal').val());
        fd.append('auto_germinated', $('#eAutoGerm').val());
        fd.append('remarks', $('#eRemarks').val());
        if (photoBlob) { fd.append('photo', photoBlob, 'tray.jpg'); }
        if (removePhoto) { fd.append('remove_photo', '1'); }
        if (camData) {
            fd.append('cam_new', '1');
            fd.append('cell_rows', camData.rows);
            fd.append('cell_cols', camData.cols);
            fd.append('auto_cell_map', camData.autoMap);
            fd.append('cell_map', camData.cellMap);
            fd.append('count_method', camData.method || 'GREEN');
            fd.append('model_ref', camData.modelRef || '');
            fd.append('unsure_cells', camData.unsure || 0);
            if (camData.warped) { fd.append('warped', camData.warped, 'tray_straight.jpg'); }
        }

        var usedCam = !!camData, usedMode = trayMode;
        var $btns = $('#btnSave, #btnSaveNext').prop('disabled', true);
        GC.post(fd, { processData: false, contentType: false }).then(function () {
            GC.toast('Tray saved');
            return load().then(function () {
                if (saveAndNext && isOpen()) {
                    openTray(null, usedCam ? 'camera' : usedMode);   // next tray: QR first again
                } else {
                    $('#trayModal').modal('hide');
                }
            });
        }, GC.error).always(function () { $btns.prop('disabled', false); saveAndNext = false; });
    }

    function deleteTray(entry) {
        GC.confirm('Remove this tray?', 'Tray ' + (trays.indexOf(entry) + 1) + ': ' + entry.germinated + ' germinated, ' + entry.failed + ' failed.', 'Remove', true)
            .then(function (ok) {
                if (!ok) { return; }
                GC.post({ action: 'tray_delete', session_id: sid, entry_id: entry.entry_id }).then(function () {
                    GC.toast('Tray removed');
                    load().then(function () {
            var q = new URLSearchParams(window.location.search), qr = q.get('qr');
            if (!qr || !isOpen()) { return; }
            var mode = q.get('mode') === 'camera' ? 'camera' : 'hand';
            q.delete('qr');
            q.delete('mode');
            window.history.replaceState(null, '', window.location.pathname + '?' + q.toString());
            window.GCQr.resolve(qr, false).then(function (d) { openTray(null, mode, d); }, GC.error);
        });
                }, GC.error);
            });
    }

    function finish() {
        var t = totals();
        var min = Number(S.min_trays);
        if (t.trays < min) {
            GC.error('Please check at least ' + min + ' trays (' + Number(S.min_percent) + '% of ' + S.total_trays + '). Checked so far: ' + t.trays + '.');
            return;
        }
        GC.confirm('Finish this check?', t.trays + ' trays: germination ' + GC.pct(t.gp).replace(/<[^>]+>/g, '') + ', failure ' +
            GC.pct(t.fp).replace(/<[^>]+>/g, '') + '. Trays cannot be changed after this unless the check is reopened.', 'Finish').then(function (ok) {
            if (!ok) { return; }
            GC.post({ action: 'session_finish', session_id: sid }).then(function (res) {
                GC.toast(res.message);
                setTimeout(function () { window.location.href = GC.orderUrl(S.stockorder_no, S.roottype); }, 900);   // back to the order's checks
            }, GC.error);
        });
    }

    function reopen() {
        GC.confirm('Reopen this check?', 'You can then add, change or remove trays.', 'Reopen').then(function (ok) {
            if (!ok) { return; }
            GC.post({ action: 'session_reopen', session_id: sid }).then(function (res) { GC.toast(res.message); load(); }, GC.error);
        });
    }

    function cancelCheck() {
        if (!window.Swal) { return; }
        window.Swal.fire({
            icon: 'warning', title: 'Cancel this check?', input: 'text', inputLabel: 'Why is it cancelled?',
            inputPlaceholder: 'e.g. Started for the wrong order', showCancelButton: true, confirmButtonText: 'Cancel check',
            cancelButtonText: 'Keep it', confirmButtonColor: '#c62828',
            inputValidator: function (v) { return $.trim(v) ? null : 'Please write a reason.'; }
        }).then(function (r) {
            if (!r.isConfirmed) { return; }
            GC.post({ action: 'session_cancel', session_id: sid, reason: r.value }).then(function (res) { GC.toast(res.message); load(); }, GC.error);
        });
    }

    var logNames = { START: 'Check started', TRAY_ADD: 'Tray added', TRAY_CHANGE: 'Tray changed', TRAY_REMOVE: 'Tray removed',
        FINISH: 'Check finished', REOPEN: 'Check reopened', CANCEL: 'Check cancelled' };

    function logText(action, raw) {
        var d;
        try { d = JSON.parse(raw); } catch (e) { return raw || ''; }
        if (!d) { return ''; }
        var tr = function (x) { return x.germinated + ' germinated, ' + x.failed + ' failed of ' + x.total; };
        if (action === 'TRAY_CHANGE') { return tr(d.before) + '  →  ' + tr(d.after); }
        if (action === 'TRAY_ADD' || action === 'TRAY_REMOVE') { return tr(d) + (d.source ? ' (' + (GC.sourceLabel[d.source] || d.source) + ')' : ''); }
        if (action === 'START') { return d.trays + ' trays in order, minimum ' + d.min_trays + ', check date ' + GC.date(d.date); }
        if (action === 'FINISH') { return d.trays + ' trays, ' + d.germinated + ' germinated, ' + d.failed + ' failed (' + d.pct + '%)'; }
        if (action === 'CANCEL') { return d.reason; }
        return raw;
    }

    function showLog() {
        $('#logBody').html('<tr><td colspan="4" class="gc-empty">Loading…</td></tr>');
        $('#logModal').modal('show');
        GC.post({ action: 'session_log', session_id: sid }).then(function (res) {
            $('#logBody').html(res.data.map(function (l) {
                return '<tr><td>' + GC.dateTime(l.done_at) + '</td><td>' + GC.esc(l.done_by) + '</td><td>' + GC.esc(logNames[l.action] || l.action) +
                    '</td><td style="white-space:normal">' + GC.esc(logText(l.action, l.details)) + '</td></tr>';
            }).join('') || '<tr><td colspan="4" class="gc-empty">No history.</td></tr>');
        }, function (msg) { $('#logBody').html('<tr><td colspan="4" class="gc-empty">' + GC.esc(msg) + '</td></tr>'); });
    }

    function exportTrays() {
        if (!S) { return; }
        GC.downloadCsv('germination_' + S.session_no + '.csv',
            ['Check no', 'Order no', 'Product', 'Part', 'Check date', 'Tray', 'Cavities', 'Germinated', 'Failed', 'Germination %',
                'How entered', 'Camera germinated', 'Remarks', 'Entered by', 'Entered at'],
            trays.map(function (r, i) {
                return [S.session_no, S.stockorder_no, S.product_name, S.part_label, GC.date(S.check_date), i + 1, r.total_cavities,
                    r.germinated, r.failed, (r.germinated * 100 / r.total_cavities).toFixed(1), GC.sourceLabel[r.source] || r.source,
                    r.auto_germinated, r.remarks, r.entered_by, GC.dateTime(r.entered_at)];
            }));
    }

    function find(id) {
        id = Number(id);
        return trays.filter(function (r) { return Number(r.entry_id) === id; })[0] || null;
    }

    $(function () {
        if (!sid) {
            $('#infoStrip').html('<span class="pct-low">No check selected.</span>');
            $('#actionBar').hide();
            return;
        }
        load();

        $('#btnAdd').on('click', function () { openTray(null, 'hand'); });
        $('#btnCamera').on('click', function () { openTray(null, 'camera'); });
        $('#trayModal').on('click', '#qrAgainBtn', function () { window.GCQr.rescan(); })
            .on('click', '#qrOtherBtn', function () {
                var qr = $(this).data('qr'), $b = $(this).prop('disabled', true);
                window.GCQr.resolve(qr, true).then(function (d) {
                    window.location.href = GC.link('session.php', { id: d.session.session_id, qr: d.tray.qr, mode: trayMode });
                }, function (m) { $b.prop('disabled', false); GC.error(m); });
            })
            .on('click', '#qrSkip', function () { useTray(null); });
        $('#btnCountPhoto').on('click', startCamera);
        $('#lTray').on('change', fillLayoutInputs);
        $('#lSave').on('click', saveLayout);
        $('#trayModal').on('shown.bs.modal', function () {
            if ($('#formPanel').is(':visible')) { $('#eGerm').trigger('focus').trigger('select'); }
        }).on('hide.bs.modal', function () { window.GCCam.close(); window.GCQr.stop(); window.GCPhoto.stop(); });
        $('#trayBody, #trayCards').on('click', '.btn-edit', function () { openTray(find($(this).closest('[data-id]').data('id'))); })
            .on('click', '.btn-del', function () { deleteTray(find($(this).closest('[data-id]').data('id'))); })
            .on('click', '.gc-thumb', function () {
                $('#photoBig').attr('src', $(this).data('photo'));
                $('#photoTitle').text('Tray ' + $(this).data('no'));
                $('#photoModal').modal('show');
            });

        $('#eGerm').on('input', function () { lastEdited = 'germ'; syncCounts(); });
        $('#eFail').on('input', function () { lastEdited = 'fail'; syncCounts(); });
        $('#eTotal').on('input', syncCounts);
        $('.gc-step .btn').on('click', function () {
            var id = $(this).data('step'), by = Number($(this).data('by'));
            var total = n('eTotal') || 0;
            var v = Math.max(0, Math.min(total || 1000, (n(id) || 0) + by));
            $('#' + id).val(v);
            lastEdited = id === 'eGerm' ? 'germ' : 'fail';
            syncCounts();
        });

        $('#eTake').on('click', function () {
            window.GCPhoto.take('#eCamBox', function (blob) {
                photoBlob = blob;
                removePhoto = false;
                $('#ePhotoImg').attr('src', URL.createObjectURL(blob));
                $('#ePhotoPrev').show();
            }, function () { $('#eCapture').trigger('click'); });
        });
        $('#eCapture').on('change', function () {
            var f = this.files && this.files[0];
            this.value = '';
            if (!f) { return; }
            window.GCPhoto.shrink(f).then(function (blob) {
                photoBlob = blob;
                removePhoto = false;
                $('#ePhotoImg').attr('src', URL.createObjectURL(blob));
                $('#ePhotoPrev').show();
            }, function () { GC.error('This file could not be read as a photo.'); });
        });
        $('#ePhoto').on('change', function () {
            var file = this.files && this.files[0];
            if (!file) { return; }
            shrinkPhoto(file).then(function (blob) {
                photoBlob = blob;
                removePhoto = false;
                $('#ePhotoImg').attr('src', URL.createObjectURL(blob));
                $('#ePhotoPrev').show();
            }, function () { GC.error('This file could not be read as a photo.'); $('#ePhoto').val(''); });
        });
        $('#btnRemovePhoto').on('click', function () {
            photoBlob = null;
            removePhoto = true;
            $('#ePhoto').val('');
            $('#ePhotoPrev').hide();
        });

        $('#trayForm').on('submit', function (ev) { saveTray(ev, false); });
        $('#btnSaveNext').on('click', function () { saveTray(null, true); });
        $('#btnFinish').on('click', finish);
        $('#btnReopen').on('click', reopen);
        $('#btnCancel').on('click', cancelCheck);
        $('#btnLog').on('click', showLog);
        $('#btnExport').on('click', exportTrays);
    });
})(jQuery, window.GC);
