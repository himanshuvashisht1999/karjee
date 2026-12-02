/* Missing Sticker Reprint: reprint the codes of sowing trays that never reached the polyhouse (one production order). */
(function ($) {
    'use strict';

    var AJAX = 'ajax/sticker_reprint_ajax.php';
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
    var orders = [];

    function loadOrders() {
        $('#srOrdersInfo').text('Loading...');
        post({ action: 'orders' }).then(function (r) {
            orders = r.orders;
            var opts = orders.map(function (o) {
                return '<option value="' + esc(o.so) + '">' + esc(fmt(o.missing) + ' of ' + fmt(o.sowing) + ' trays not in polyhouse') + '</option>';
            });
            $('#srOrderList').html(opts.join(''));
            renderOrders();
        }, function (e) {
            $('#srOrdersInfo').text(e.message);
            $('#srOrders').html('<tr><td colspan="8" class="proc-empty">' + esc(e.message) + '</td></tr>');
        });
    }

    function sowDate(o) {
        if (!o.sow_from) return '';
        return o.sow_from === o.sow_to ? fmtDate(o.sow_from) : fmtDate(o.sow_from) + ' - ' + fmtDate(o.sow_to);
    }

    function renderOrders() {
        var find = $.trim($('#srFind').val()).toUpperCase();
        var from = $('#srFFrom').val();
        var to = $('#srFTo').val();
        var list = orders.filter(function (o) {
            if (find && (o.so + ' ' + (o.seed || '')).toUpperCase().indexOf(find) < 0) return false;
            if (from && (!o.sow_to || o.sow_to.slice(0, 10) < from)) return false;
            if (to && (!o.sow_from || o.sow_from.slice(0, 10) > to)) return false;
            return true;
        });
        var miss = 0;
        list.forEach(function (o) { miss += o.missing; });
        $('#srOrdersInfo').html('<b>' + fmt(list.length) + '</b> of ' + fmt(orders.length) +
            ' production orders &middot; <b>' + fmt(miss) + '</b> tray' + (miss === 1 ? '' : 's') + ' not in polyhouse' +
            '. Click an order to see its trays.');
        if (!list.length) {
            $('#srOrders').html('<tr><td colspan="8" class="proc-empty">' + (orders.length ? 'No order matches the filter.' : 'Every sown tray is in the polyhouse. Nothing to reprint.') + '</td></tr>');
            return;
        }
        $('#srOrders').html(list.map(function (o, i) {
            return '<tr>' +
                '<td class="sr-no">' + (i + 1) + '</td>' +
                '<td><span class="sr-order-link srOpen" data-so="' + esc(o.so) + '">' + esc(o.so) + '</span></td>' +
                '<td>' + esc(o.seed || '') + '</td>' +
                '<td>' + esc(sowDate(o)) + '</td>' +
                '<td class="text-end">' + fmt(o.sowing) + '</td>' +
                '<td class="text-end">' + fmt(o.in_poly) + '</td>' +
                '<td class="text-end sr-miss-n">' + fmt(o.missing) + '</td>' +
                '<td><button type="button" class="btn btn-success btn-sm srOpen" data-so="' + esc(o.so) + '">Open</button></td>' +
                '</tr>';
        }).join(''));
    }

    function backToList() {
        data = null;
        picked = {};
        $('#srResult').hide();
        $('#srQuery').val('');
        $('#srOrdersBox').show();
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
            $('#srOrdersBox').hide();
            $('#srResult').show();
            if (r.searched_code) {
                var hit = r.codes.filter(function (c) { return c.barcode === r.searched_code; })[0];
                var inf = r.searched_info;
                var msg;
                if (hit) {
                    msg = 'Code <b>' + esc(r.searched_code) + '</b> of <b>' + esc(r.so) + '</b> is <b>not in the polyhouse</b> (sowing status: ' + esc(hit.status) + ').';
                } else if (inf) {
                    msg = 'Code <b>' + esc(r.searched_code) + '</b> is <b>already in the polyhouse</b>' + (inf.where ? ' at <b>' + esc(inf.where) + '</b>' : '') + ' (' + esc(inf.status) + ').' +
                        (r.codes.length ? '<br>A second tray with this sticker has a <b>double sticker</b>: keep it aside, remove the sticker and give it one of the codes below.' : '');
                } else {
                    msg = 'Code <b>' + esc(r.searched_code) + '</b> of <b>' + esc(r.so) + '</b> is not in the polyhouse yet, but this order has no tray in the polyhouse at all.';
                }
                if (window.Swal) Swal.fire({ icon: 'info', title: r.so, html: msg });
            }
        }, function (e) { warn(esc(e.message)); }).always(function () { $('#srShow').prop('disabled', false); });
    }

    function renderAll() {
        $('#srCounts').html(
            '<span>Sown trays: <b>' + fmt(data.sowing_trays) + '</b></span>' +
            '<span>In polyhouse: <b>' + fmt(data.in_poly) + '</b></span>' +
            '<span class="sr-miss">Not in polyhouse: <b>' + fmt(data.codes.length) + '</b></span>');
        if (!data.log_ready) {
            $('#srPrintNote').html('<span class="text-danger">Print log table is missing. Run sql/01_create_reprint_log.sql first.</span>');
        }
        renderCodes();
    }

    function renderCodes() {
        var find = $.trim($('#srCodeFilter').val()).toUpperCase();
        var all = data.codes;
        shown = all.filter(function (c) {
            return !find || c.barcode.toUpperCase().indexOf(find) >= 0;
        });
        // a code hidden by the filter must not stay selected (it would print without being seen)
        var vis = {};
        shown.forEach(function (c) { vis[c.barcode] = true; });
        Object.keys(picked).forEach(function (bc) { if (!vis[bc]) delete picked[bc]; });

        if (!all.length) {
            $('#srCodes').html('<tr><td colspan="7" class="proc-empty">' + (data.has_poly
                ? 'Every sown tray of ' + esc(data.so) + ' is in the polyhouse. Nothing to reprint.'
                : 'No tray of ' + esc(data.so) + ' is in the polyhouse yet, so nothing can be missing there.') + '</td></tr>');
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
                    '<td>' + esc(l.lotno || '') + '</td>' +
                    '<td><span class="proc-badge partial">' + esc(c.status) + '</span></td>' +
                    '<td>' + re + '</td>' +
                    '</tr>';
            }).join(''));
        }
        $('#srCodesInfo').html('<b>' + esc(data.so) + '</b>: <b>' + fmt(all.length) + '</b> code' + (all.length === 1 ? '' : 's') + ' not in polyhouse' +
            (shown.length !== all.length ? ' (showing ' + fmt(shown.length) + ')' : ''));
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
        // 1. Codes left in the same lot that are not selected: their trays may still be waiting to be scanned in.
        var groups = {};
        sel.forEach(function (c) { groups[c.lot] = groups[c.lot] || { lot: c.lot, n: 0 }; groups[c.lot].n++; });
        var leftover = [];
        Object.keys(groups).forEach(function (k) {
            var g = groups[k];
            var all = data.codes.filter(function (c) { return c.lot === g.lot; }).length;
            if (all > g.n) leftover.push({ g: g, rest: all - g.n });
        });
        if (leftover.length) {
            html.push('<div class="sr-alert"><b>Wait: some trays may still be on the way.</b><br>' + leftover.map(function (x) {
                var l = lotByKey[x.g.lot] || {};
                return 'Batch <b>' + esc(l.batch) + '</b>: <b>' + x.rest + '</b> more code' + (x.rest > 1 ? 's are' : ' is') + ' not in the polyhouse and not selected.';
            }).join('<br>') + '<br>If any of those trays still have their sticker (in sowing or germination), scan them first. Reprinting a code whose tray still has its sticker makes <b>a double sticker</b>.</div>');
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
                loadOrders();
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
    $('#srFind').on('input', renderOrders);
    $('#srFFrom, #srFTo').on('change', renderOrders);
    $('#srFClear').on('click', function () { $('#srFind, #srFFrom, #srFTo').val(''); renderOrders(); });
    $('#srOrdersRefresh').on('click', loadOrders);
    $('#srBack').on('click', backToList);
    $(document).on('click', '.srOpen', function () { var so = String($(this).data('so')); $('#srQuery').val(so); show(so); });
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
