/* Missing Sticker Reprint: reprint printed-but-unscanned tray codes of one production order. */
(function ($) {
    'use strict';

    var AJAX = 'ajax/sticker_reprint_ajax.php';
    var STAGE = { germ: 'Not sent from sowing', bed: 'Bed not verified' };
    var data = null;            // last detail response
    var lotByKey = {};
    var picked = {};            // barcode => true
    var shown = [];
    var busy = false;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function fmt(n) { return (Number(n) || 0).toLocaleString('en-IN'); }
    function fmtDate(d) {
        if (!d) return '';
        var p = String(d).slice(0, 10).split('-');
        if (p.length !== 3) return d;
        return p[2] + ' ' + ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][parseInt(p[1], 10) - 1] + ' ' + p[0].slice(2);
    }
    function fmtDateTime(d) {
        if (!d) return '';
        return fmtDate(d) + ' ' + String(d).slice(11, 16);
    }
    function warn(msg) {
        if (window.Swal) Swal.fire({ icon: 'warning', title: 'Check', html: msg });
        else alert(msg.replace(/<[^>]+>/g, ''));
    }
    function post(params) {
        return $.ajax({ url: AJAX, type: 'POST', data: params, dataType: 'json' }).then(function (r) {
            if (!r || !r.ok) return $.Deferred().reject({ message: (r && r.message) || 'Request failed.' });
            return r;
        }, function (x) {
            var m = (x.responseJSON && x.responseJSON.message) || 'Network error. Please try again.';
            return $.Deferred().reject({ message: m });
        });
    }

    /* ---------- Orders list ---------- */
    function loadOrders() {
        post({ action: 'orders' }).then(function (r) {
            var opts = r.orders.map(function (o) {
                var t = [];
                if (o.germ) t.push(o.germ + ' not sent from sowing');
                if (o.bed) t.push(o.bed + ' bed not verified');
                return '<option value="' + esc(o.so) + '">' + esc(t.join(', ')) + '</option>';
            });
            $('#srOrderList').html(opts.join(''));
            $('#srOrdersInfo').html('<b>' + fmt(r.orders.length) + '</b> production orders have printed codes that are not scanned yet. Pick one from the list or scan a tray code.');
        }, function (e) { $('#srOrdersInfo').text(e.message); });
    }

    /* ---------- One order ---------- */
    function show(q) {
        q = $.trim(q == null ? $('#srQuery').val() : q);
        if (!q) { warn('Type a production order or scan a tray code.'); return; }
        $('#srShow').prop('disabled', true);
        post({ action: 'detail', q: q }).then(function (r) {
            data = r;
            lotByKey = {};
            r.lots.forEach(function (l) { lotByKey[l.key] = l; });
            picked = {};
            $('#srQuery').val(r.so);
            $('#srCodeFilter').val('');
            renderAll();
            $('#srResult').show();
            if (r.searched_code) {
                var hit = r.codes.filter(function (c) { return c.barcode === r.searched_code; })[0];
                var inf = r.searched_info || {};
                var at = inf.where ? ' It is in <b>' + esc(inf.where) + '</b>' +
                    (inf.verified_at ? ', verified on <b>' + esc(fmtDateTime(inf.verified_at)) + '</b>' + (inf.verified_by ? ' by ' + esc(inf.verified_by) : '') : '') + '.' : '';
                var msg = hit
                    ? 'Code <b>' + esc(r.searched_code) + '</b> of <b>' + esc(r.so) + '</b> is <b>not scanned yet</b> (' + STAGE[hit.stage] + ').'
                    : 'Code <b>' + esc(r.searched_code) + '</b> is <b>already scanned</b>.' + at +
                      '<br>A second tray with this sticker has a <b>double sticker</b>: keep it aside, remove the sticker and give it one of the codes below.';
                if (hit && $('#srStage').val() && $('#srStage').val() !== hit.stage) { $('#srStage').val(hit.stage); renderCodes(); }
                if (window.Swal) Swal.fire({ icon: 'info', title: r.so, html: msg });
            }
        }, function (e) { warn(esc(e.message)); }).always(function () { $('#srShow').prop('disabled', false); });
    }

    function renderAll() {
        if (!data.log_ready) {
            $('#srPrintNote').html('<span class="text-danger">Print log table is missing. Run sql/01_create_reprint_log.sql first.</span>');
        }
        renderCodes();
    }

    function renderCodes() {
        var find = $.trim($('#srCodeFilter').val()).toUpperCase();
        var stage = $('#srStage').val();
        var inStage = data.codes.filter(function (c) { return !stage || c.stage === stage; });
        shown = inStage.filter(function (c) {
            return !find || c.barcode.toUpperCase().indexOf(find) >= 0;
        });
        // a code hidden by the filter must not stay selected (it would print without being seen)
        var vis = {};
        shown.forEach(function (c) { vis[c.barcode] = true; });
        Object.keys(picked).forEach(function (bc) { if (!vis[bc]) delete picked[bc]; });

        var counts = { germ: 0, bed: 0 };
        data.codes.forEach(function (c) { counts[c.stage]++; });
        $('#srStage option[value="germ"]').text('Not sent from sowing (' + counts.germ + ')');
        $('#srStage option[value="bed"]').text('Bed not verified (' + counts.bed + ')');
        $('#srStage option[value=""]').text('Both (' + data.codes.length + ')');

        if (!inStage.length) {
            $('#srCodes').html('<tr><td colspan="7" class="proc-empty">' + (data.codes.length
                ? 'No codes of ' + esc(data.so) + ' are waiting at "' + STAGE[stage] + '". Change "Waiting at" to see the others.'
                : 'All printed codes of ' + esc(data.so) + ' are scanned. Nothing to reprint.') + '</td></tr>');
        } else if (!shown.length) {
            $('#srCodes').html('<tr><td colspan="7" class="proc-empty">No code matches "' + esc(find) + '".</td></tr>');
        } else {
            $('#srCodes').html(shown.map(function (c, i) {
                var l = lotByKey[c.lot] || {};
                var re = c.log
                    ? '<span class="sr-re">' + c.log.times + 'x, last ' + esc(fmtDateTime(c.log.last_at)) + (c.log.last_by ? ' by ' + esc(c.log.last_by) : '') + '</span>'
                    : '<span class="muted">-</span>';
                return '<tr class="' + (picked[c.barcode] ? 'sr-picked' : '') + '">' +
                    '<td class="sr-chk"><input type="checkbox" class="srPick" data-bc="' + esc(c.barcode) + '"' + (picked[c.barcode] ? ' checked' : '') + '></td>' +
                    '<td class="sr-no">' + (i + 1) + '</td>' +
                    '<td class="name font-monospace">' + esc(c.barcode) + '</td>' +
                    '<td>' + esc(l.batch || '') + '</td>' +
                    '<td><span class="proc-badge ' + (c.stage === 'germ' ? 'partial' : 'approved') + '">' + STAGE[c.stage] + '</span></td>' +
                    '<td>' + esc(c.where || '') + '</td>' +
                    '<td>' + re + '</td>' +
                    '</tr>';
            }).join(''));
        }
        $('#srCodesInfo').html('<b>' + esc(data.so) + '</b>: <b>' + fmt(inStage.length) + '</b> code' + (inStage.length === 1 ? '' : 's') +
            (stage ? ' ' + STAGE[stage].toLowerCase() : ' not scanned yet') +
            (shown.length !== inStage.length ? ' (showing ' + fmt(shown.length) + ')' : ''));
        updateSel();
    }

    function selected() {
        return data ? data.codes.filter(function (c) { return picked[c.barcode]; }) : [];
    }
    function updateSel() {
        var sel = selected();
        $('#srAll').prop('checked', shown.length > 0 && shown.every(function (c) { return picked[c.barcode]; }));
        $('#srPrint').prop('disabled', !sel.length || busy || !data.log_ready);
        if (!busy) $('#srPrint').html('<i class="fa fa-print"></i> Print selected' + (sel.length ? ' (' + sel.length + ')' : ''));
        if (data.log_ready) {
            $('#srPrintNote').html(sel.length
                ? '&middot; <b>' + sel.length + '</b> selected'
                : '&middot; tick the codes to reprint');
        }
    }

    /* ---------- Checks before printing ---------- */
    function confirmPrint(sel, aside) {
        var html = [];
        // 1. Codes left in the same lot + stage that are not selected: their trays may still be unscanned.
        var groups = {};
        sel.forEach(function (c) { var k = c.lot + '#' + c.stage; groups[k] = groups[k] || { lot: c.lot, stage: c.stage, n: 0 }; groups[k].n++; });
        var leftover = [];
        Object.keys(groups).forEach(function (k) {
            var g = groups[k];
            var all = data.codes.filter(function (c) { return c.lot === g.lot && c.stage === g.stage; }).length;
            if (all > g.n) leftover.push({ g: g, rest: all - g.n });
        });
        if (leftover.length) {
            html.push('<div class="sr-alert"><b>Wait: some trays may still be unscanned.</b><br>' + leftover.map(function (x) {
                var l = lotByKey[x.g.lot] || {};
                return 'Batch <b>' + esc(l.batch) + '</b> (' + STAGE[x.g.stage] + '): <b>' + x.rest + '</b> more code' + (x.rest > 1 ? 's are' : ' is') + ' not scanned and not selected.';
            }).join('<br>') + '<br>If any of those trays are still in the bed or in sowing, scan them first. Reprinting a code whose tray still has its sticker makes <b>another double sticker</b>.</div>');
        }
        // 2. Codes that were already reprinted.
        var again = sel.filter(function (c) { return c.log; });
        if (again.length) {
            html.push('<div class="sr-alert"><b>Already reprinted before:</b> ' + again.map(function (c) { return esc(c.barcode) + ' (' + c.log.times + 'x)'; }).join(', ') +
                '<br>Print again only if that sticker is lost or damaged.</div>');
        }
        html.push('<div class="sr-ok">Production order <b>' + esc(data.so) + '</b>: print <b>' + sel.length + '</b> sticker' + (sel.length > 1 ? 's' : '') +
            '.<br>You should have <b>' + aside + '</b> tray' + (aside > 1 ? 's' : '') + ' kept aside. After sticking, scan each tray.</div>');

        if (!window.Swal) return $.Deferred().resolve(window.confirm($('<div>').html(html.join('\n')).text())).promise();
        return Swal.fire({
            icon: (leftover.length || again.length) ? 'warning' : 'question',
            title: 'Print ' + sel.length + ' sticker' + (sel.length > 1 ? 's' : '') + '?',
            html: '<div class="sr-confirm">' + html.join('') + '</div>',
            showCancelButton: true,
            confirmButtonText: '<i class="fa fa-print"></i> Yes, print',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#2e7d32',
            width: 620
        }).then(function (r) { return r.isConfirmed; });
    }

    function doPrint() {
        if (busy || !data) return;
        var sel = selected();
        if (!sel.length) { warn('Select at least one code.'); return; }
        if (sel.length > 200) { warn('Print at most 200 stickers at a time.'); return; }
        var aside = sel.length;
        var barcodes = sel.map(function (c) { return c.barcode; });
        $.when(confirmPrint(sel, aside)).then(function (ok) {
            if (!ok) return;
            busy = true;
            $('#srPrint').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Printing...');
            post({ action: 'tspl', so: data.so, barcodes: JSON.stringify(barcodes) }).then(function (r) {
                return printRaw(r.tspl).then(function () {
                    return post({ action: 'log', so: data.so, barcodes: JSON.stringify(barcodes), trays_aside: aside, printed_by: $('#srPage').data('printedby') || '' });
                });
            }).then(function () {
                if (window.Swal) Swal.fire({ icon: 'success', title: 'Sent to printer', html: 'Stick the stickers on the trays kept aside and <b>scan each tray</b>.' });
                show(data.so);
            }, function (e) {
                if (e && e.message && !e.qzShown) warn(esc(e.message));
            }).always(function () {
                busy = false;
                updateSel();
            });
        });
    }

    /* ---------- QZ Tray (same printer setup as the sowing Print QR) ---------- */
    function ensureConnected() {
        if (typeof qz === 'undefined') return Promise.reject(new Error('The QZ Tray print library did not load. Refresh the page.'));
        if (!qz.security.certHandler) {
            qz.security.setCertificatePromise(function (resolve, reject) {
                $.ajax({ url: '../krf-orderandsales/qz_certificate.txt', cache: false, dataType: 'text' }).then(resolve, reject);
            });
            qz.security.setSignaturePromise(function (toSign) {
                return function (resolve, reject) {
                    $.post('../krf-orderandsales/qz_signer.php', { request: toSign }).then(resolve, reject);
                };
            });
        }
        if (qz.websocket.isActive()) return Promise.resolve();
        return qz.websocket.connect({ usingSecure: window.location.protocol === 'https:', port: { secure: [8181], insecure: [8182] } })
            .catch(function () { throw new Error('QZ_NOT_CONNECTED'); });
    }

    function findPrinter() {
        var terms = ['TSC', 'LP 46', 'LP46', 'LP', 'Neo', 'Thermal'];
        var i = 0;
        function next() {
            if (i >= terms.length) return qz.printers.getDefault();
            var t = terms[i++];
            return qz.printers.find(t).then(function (f) {
                if (Array.isArray(f) && f.length) return f[0];
                if (typeof f === 'string' && f) return f;
                return next();
            }, next);
        }
        return next();
    }

    function printRaw(tspl) {
        return ensureConnected().then(findPrinter).then(function (printer) {
            if (!printer) throw new Error('No printer found. Check the printer and QZ Tray.');
            var cfg = qz.configs.create(printer, { encoding: 'ISO-8859-1', forceRaw: true });
            return qz.print(cfg, [{ type: 'raw', format: 'command', data: tspl }]);
        }).catch(function (e) {
            var err = { message: (e && e.message) || 'Printing failed.' };
            if (err.message === 'QZ_NOT_CONNECTED') {
                err.qzShown = true;
                warn('<b>QZ Tray is not connected.</b><br>Start the QZ Tray app on this computer (printer icon near the clock) and try again.<br>Nothing was printed or saved.');
            } else {
                err.message = 'Printer did not accept the job: ' + err.message + '<br>Nothing was saved.';
            }
            throw err;
        });
    }

    /* ---------- Events ---------- */
    $('#srShow').on('click', function () { show(); });
    $('#srQuery').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); show(); } });
    $('#srRefresh').on('click', function () { loadOrders(); if (data) show(data.so); });
    $('#srCodeFilter').on('input', renderCodes);
    $('#srStage').on('change', function () { if (data) renderCodes(); });
    $(document).on('change', '.srPick', function () {
        var bc = String($(this).data('bc'));
        if (this.checked) picked[bc] = true; else delete picked[bc];
        $(this).closest('tr').toggleClass('sr-picked', this.checked);
        updateSel();
    });
    $('#srAll').on('change', function () {
        var on = this.checked;
        shown.forEach(function (c) { if (on) picked[c.barcode] = true; else delete picked[c.barcode]; });
        renderCodes();
    });
    $('#srPrint').on('click', doPrint);

    loadOrders();
    var q = new URLSearchParams(window.location.search).get('so');
    if (q) { $('#srQuery').val(q); show(q); }
})(jQuery);
