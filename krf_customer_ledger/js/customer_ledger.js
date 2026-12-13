/* Customer Ledger & customer advance (krf_customer_ledger/index.php). */
(function ($) {
    'use strict';

    var AJAX = 'ajax/customer_ledger_ajax.php';
    var list = [];
    var cust = null;          // last 'customer' answer
    var move = null;          // { kind: 'apply'|'return', psono, max }

    function scope() {
        return { companyid: $('#hidden_companyid').val(), subcompanyid: $('#hidden_subcompanyid').val(), projectid: $('#hidden_projectid').val() };
    }
    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function money(n) { return '₹' + (Number(n) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function drcr(n) {
        n = Math.round((Number(n) || 0) * 100) / 100;
        if (Math.abs(n) < 0.005) return '<span class="cl-muted">₹0.00</span>';
        return n > 0 ? '<span class="cl-dr">' + money(n) + ' Dr</span>' : '<span class="cl-cr">' + money(-n) + ' Cr</span>';
    }
    function drcrText(n) {
        n = Math.round((Number(n) || 0) * 100) / 100;
        if (Math.abs(n) < 0.005) return '0.00';
        return (Math.abs(n)).toFixed(2) + (n > 0 ? ' Dr' : ' Cr');
    }
    function dmy(d) { return d ? d.slice(8, 10) + '-' + d.slice(5, 7) + '-' + d.slice(0, 4) : ''; }
    function modeLabel(m) { var k = String(m || '').toLowerCase(); return { cash: 'Cash', cheque: 'Cheque', upi: 'UPI / Bank' }[k] || m; }
    function today() { var d = new Date(); return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
    function post(data, ok, done) {
        $.ajax({ url: AJAX, type: 'POST', dataType: 'json', data: $.extend({}, scope(), data) })
            .done(function (r) {
                if (r && r.ok) ok(r);
                else Swal.fire('Not done', (r && r.message) || 'Something went wrong.', 'error');
            })
            .fail(function (x) { Swal.fire('Server error', (x.responseJSON && x.responseJSON.message) || 'Could not reach the server.', 'error'); })
            .always(function () { if (done) done(); });
    }
    function csv(name, head, rows) {
        var lines = [head].concat(rows).map(function (r) {
            return r.map(function (v) { v = String(v == null ? '' : v); return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }).join(',');
        });
        var blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = name;
        document.body.appendChild(a);
        a.click();
        a.remove();
    }
    function clientSelect(sel, parent) {
        $(sel).select2({
            width: '100%', placeholder: 'Type customer name, phone or id', minimumInputLength: 2,
            dropdownParent: parent ? $(parent) : $(document.body),
            ajax: {
                url: AJAX, type: 'POST', dataType: 'json', delay: 250,
                data: function (p) { return { action: 'clients', q: p.term }; },
                processResults: function (r) { return { results: (r && r.results) || [] }; }
            }
        });
    }
    function setClientOption(sel, id, text) {
        $(sel).empty().append(new Option(text, id, true, true)).trigger('change.select2');
    }

    /* ---------------- All customers ---------------- */
    function loadList() {
        $('#lBody').html('<tr><td colspan="11" class="proc-empty">Loading&hellip;</td></tr>');
        post({ action: 'list' }, function (r) { list = r.rows || []; drawList(); });
    }
    function listFiltered() {
        var q = $.trim($('#lSearch').val()).toLowerCase(), show = $('#lShow').val();
        return list.filter(function (r) {
            if (q && (r.name + ' ' + r.phone + ' ' + r.clientid + ' ' + r.district).toLowerCase().indexOf(q) < 0) return false;
            if (show === 'dr' && !(r.balance > 0.009)) return false;
            if (show === 'cr' && !(r.balance < -0.009)) return false;
            if (show === 'adv' && !(r.advance > 0.009)) return false;
            if (show === 'pend' && !(r.pending > 0.009)) return false;
            return true;
        });
    }
    function drawList() {
        var dr = 0, cr = 0, adv = 0;
        list.forEach(function (r) { if (r.balance > 0) dr += r.balance; else cr -= r.balance; adv += r.advance; });
        $('#tCust').text(list.length.toLocaleString('en-IN'));
        $('#tDr').text(money(dr));
        $('#tCr').text(money(cr));
        $('#tAdv').text(money(adv));
        var rows = listFiltered(), html = '';
        rows.forEach(function (r, i) {
            html += '<tr class="cl-click" data-id="' + esc(r.clientid) + '" data-name="' + esc(r.name) + '">' +
                '<td class="cl-sr">' + (i + 1) + '</td>' +
                '<td><span class="cl-name">' + esc(r.name || '-') + '</span> <span class="cl-muted">' + esc(r.clientid) + '</span></td>' +
                '<td>' + esc(r.phone) + '</td><td>' + esc(r.district) + '</td>' +
                '<td class="num">' + (r.opening ? drcr(r.opening) : '') + '</td>' +
                '<td class="num">' + money(r.dr) + '</td><td class="num">' + money(r.cr) + '</td>' +
                '<td class="num">' + drcr(r.balance) + '</td>' +
                '<td class="num">' + (r.advance > 0.009 ? '<b>' + money(r.advance) + '</b>' : '') + '</td>' +
                '<td class="num">' + (r.pending > 0.009 ? money(r.pending) : '') + '</td>' +
                '<td>' + dmy(r.last) + '</td></tr>';
        });
        $('#lBody').html(html || '<tr><td colspan="11" class="proc-empty">No customer found.</td></tr>');
        $('#lCount').html('<b>' + rows.length.toLocaleString('en-IN') + '</b> of ' + list.length.toLocaleString('en-IN') + ' customers');
    }

    /* ---------------- One customer ---------------- */
    function openCustomer(id, name) {
        $('#clList').hide();
        $('#clCust').show();
        setClientOption('#cClient', id, name || id);
        loadCustomer();
    }
    function curId() { return $('#cClient').val() || ''; }
    function loadCustomer() {
        var id = curId();
        if (!id) return;
        $('#cOrders, #cWallet, #cLedger').html('<tr><td colspan="9" class="proc-empty">Loading&hellip;</td></tr>');
        $('#cLedgerFoot').empty();
        post({ action: 'customer', clientid: id, from: $('#cFrom').val(), to: $('#cTo').val() }, function (r) {
            cust = r;
            $('#cFrom').val(r.from);
            $('#cTo').val(r.to);
            drawCustomer();
        });
    }
    function drawCustomer() {
        var r = cust, c = r.client;
        $('#cInfo').html('<b>' + esc(c.name) + '</b> (' + esc(c.clientid) + ')' + (c.phone ? ' &middot; ' + esc(c.phone) : '') +
            (c.district ? ' &middot; ' + esc(c.district) : '') +
            (r.opening ? ' &middot; Opening ' + drcr((r.opening.balance_type === 'Cr' ? -1 : 1) * r.opening.amount) + ' on ' + dmy(r.opening.asof_date) : ''));
        $('#cOpening').toggle(!!r.can_opening);
        $('#cAdv').text(money(r.advance.free));
        $('#cPend').text(money(r.pending));
        $('#cOrd').text((r.orders || []).length);

        // Orders
        var html = '';
        (r.orders || []).forEach(function (o) {
            var acts = '';
            if (r.advance.free > 0.009) acts += '<button type="button" class="btn btn-proc btn-xs cl-apply" data-psono="' + esc(o.psono) + '" data-need="' + o.need + '"><i class="fa fa-arrow-right"></i> Use advance</button> ';
            if (o.free > 0.009) acts += '<button type="button" class="btn btn-light btn-xs cl-return" data-psono="' + esc(o.psono) + '" data-free="' + o.free + '"><i class="fa fa-undo"></i> Send back</button>';
            html += '<tr><td><b>' + esc(o.psono) + '</b></td><td>' + esc(o.order_date) + '</td><td>' + esc(o.status) + '</td>' +
                '<td class="num">' + money(o.paid) + '</td><td class="num">' + money(o.billed) + (o.invoice_count ? ' <span class="cl-muted">(' + o.invoice_count + ')</span>' : '') + '</td>' +
                '<td class="num">' + money(o.unbilled) + '</td><td class="num">' + (o.free > 0.009 ? '<b class="cl-cr">' + money(o.free) + '</b>' : money(0)) + '</td>' +
                '<td class="num">' + (o.need > 0.009 ? '<b class="cl-dr">' + money(o.need) + '</b>' : '') + '</td><td>' + acts + '</td></tr>';
        });
        $('#cOrders').html(html || '<tr><td colspan="9" class="proc-empty">No open order.</td></tr>');

        // Customer advance entries
        html = '';
        (r.advance.rows || []).forEach(function (w) {
            var isRec = w.purpose === 'customeradvance', amt = Number(w.amount) || 0, entry, status, act = '';
            if (isRec) {
                entry = 'Money received';
                var v = String(w.verification || '').toLowerCase();
                status = v === 'verified' ? '<span class="cl-badge ok">Verified</span>' : (v === 'rejected' ? '<span class="cl-badge no">Rejected</span>' : '<span class="cl-badge wait">Waiting verification</span>');
                act = '<button type="button" class="btn btn-light btn-xs cl-cancel-rec" data-sno="' + w.sno + '" data-amt="' + amt + '"><i class="fa fa-times"></i> Cancel</button>';
            } else {
                entry = amt < 0 ? 'Used on order' : 'Sent back from order';
                status = '<span class="cl-badge ok">Done</span>';
                act = '<button type="button" class="btn btn-light btn-xs cl-cancel-move" data-sno="' + w.sno + '" data-amt="' + Math.abs(amt) + '"><i class="fa fa-times"></i> Cancel</button>';
            }
            var ref = isRec ? (esc(modeLabel(w.mode)) + (w.utr ? ' &middot; ' + esc(w.utr) : '')) : esc(w.ref);
            if (isRec && w.receipt) ref += ' &middot; <a href="../' + esc(w.receipt) + '" target="_blank">receipt</a>';
            html += '<tr><td>' + dmy(w.date) + '</td><td>' + entry + '</td><td>' + ref + '</td>' +
                '<td class="num">' + (amt > 0 ? money(amt) : '') + '</td><td class="num">' + (amt < 0 ? money(-amt) : '') + '</td>' +
                '<td>' + status + '</td><td class="cl-muted">' + esc(w.remarks) + '</td><td>' + act + '</td></tr>';
        });
        $('#cWallet').html(html || '<tr><td colspan="8" class="proc-empty">No customer advance yet. Use "Receive Advance" to add one.</td></tr>');

        // Ledger
        var L = r.ledger;
        $('#cBal').html(drcr(L.closing).replace(/class="cl-(dr|cr|muted)"/, ''));
        $('#cBalSub').text(L.closing > 0.009 ? 'customer owes us' : (L.closing < -0.009 ? 'we hold customer money' : 'nothing due'));
        html = '<tr class="cl-bf"><td>' + dmy(r.from) + '</td><td colspan="6">Balance brought forward</td><td class="num">' + drcr(L.bf) + '</td></tr>';
        (L.rows || []).forEach(function (e) {
            html += '<tr><td>' + dmy(e.date) + '</td><td>' + esc(e.kind) + '</td><td>' + esc(e.ref) + '</td><td>' + esc(e.order) + '</td><td>' + esc(e.detail) + '</td>' +
                '<td class="num">' + (e.dr ? money(e.dr) : '') + '</td><td class="num">' + (e.cr ? money(e.cr) : '') + '</td><td class="num">' + drcr(e.balance) + '</td></tr>';
        });
        $('#cLedger').html(html);
        $('#cLedgerFoot').html('<tr><td colspan="5">Total for ' + dmy(r.from) + ' to ' + dmy(r.to) + '</td><td class="num">' + money(L.dr) + '</td><td class="num">' + money(L.cr) +
            '</td><td class="num">' + drcr(L.closing) + '</td></tr>');
        $('#cPrintHead').html('<h3>Customer Ledger: ' + esc(c.name) + ' (' + esc(c.clientid) + ')</h3>' + esc(c.phone) + (c.district ? ', ' + esc(c.district) : '') +
            '<br>Period: ' + dmy(r.from) + ' to ' + dmy(r.to) + ' &middot; Closing balance: ' + drcrText(L.closing));
    }

    /* ---------------- Actions ---------------- */
    /* Receive popup: same rules as Payment Receive Receipt (paymentadvicemanual.php) */
    var banksLoaded = false;
    function loadBanks() {
        if (banksLoaded) return;
        var fd = new FormData();
        $.each(scope(), function (k, v) { fd.append(k, v); });
        $.ajax({ url: '../krf-orderandsales/modal/paymentadvice_modal.php?action=GetAccountdetailsFrommaster_option', type: 'POST',
                 data: fd, contentType: false, processData: false, dataType: 'json' })
            .done(function (res) {
                var $d = $('#rBank').empty();
                if (Array.isArray(res) && res.length) {
                    banksLoaded = true;
                    $d.append('<option value="">Select Bank Account Name</option>');
                    res.forEach(function (b) { $d.append('<option value="' + esc(b.accountid) + '">' + esc(b.bankname) + ' [' + esc(b.accountno) + ']</option>'); });
                    if (res.length === 1) { $d.val(res[0].accountid); $('#rBankWrap').addClass('clr-onebank'); }
                } else $d.append('<option value="">No bank account in master</option>');
            });
    }
    function receiveMode() {
        var m = $('input[name=mode]:checked', '#fReceive').val();
        $('#fReceive .clr-cash').toggleClass('d-none', m !== 'cash');
        $('#fReceive .clr-bank').toggleClass('d-none', m === 'cash');
        if ($('#rBankWrap').hasClass('clr-onebank')) $('#rBankWrap').addClass('d-none');   // only one bank: chosen already
        $('#rUtrLbl').text(m === 'cheque' ? 'Cheque / Transaction No' : 'UTR / Transaction No');
        $('#rUtr').attr('placeholder', m === 'cheque' ? 'Cheque / Ref Number' : 'UTR / Ref Number');
    }
    function openReceive() {
        $('#fReceive')[0].reset();
        $('#rDate').val(today()).attr('max', today());
        $('#rRecBy').val($('#hidden_loginname').val() || '');
        $('#rPreview').addClass('d-none').empty();
        $('#rClientInfo').text('');
        clientSelect('#rClient', '#mReceive');
        if (cust && $('#clCust').is(':visible')) {
            setClientOption('#rClient', cust.client.clientid, cust.client.name + ' (' + cust.client.clientid + ')');
            $('#rClientInfo').html('Customer advance not used now: <b>' + money(cust.advance.free) + '</b>');
        } else $('#rClient').empty().trigger('change.select2');
        loadBanks();
        receiveMode();
        $('#mReceive').modal('show');
    }
    $(document).on('change', '#fReceive input[name=mode]', receiveMode);
    $(document).on('change', '#rFile', function () {
        var f = this.files && this.files[0], $p = $('#rPreview').empty();
        if (!f) { $p.addClass('d-none'); return; }
        if (/^image\//.test(f.type)) {
            var url = URL.createObjectURL(f);
            $p.html('<a href="' + url + '" target="_blank"><img src="' + url + '" alt="Receipt"></a>');
        } else $p.html('<i class="fa fa-file-pdf-o text-danger"></i> ' + esc(f.name));
        $p.removeClass('d-none');
        if ($('input[name=mode]:checked', '#fReceive').val() === 'upi') scanReceipt(f);
    });

    /* ---- UTR / amount / date auto-fill from the payment slip: same as Payment Receive Receipt
       (paymentadvicemanual.php), using krf-orderandsales/js/receipt_scanner.js + Tesseract (loaded on demand) ---- */
    function loadTesseract() {
        if (typeof Tesseract !== 'undefined') return Promise.resolve();
        return new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = 'https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js';
            s.onload = resolve;
            s.onerror = function () { reject(new Error('Failed to load OCR library.')); };
            document.head.appendChild(s);
        });
    }
    function slipDate(text, fileName) {
        var mon = { jan: '01', january: '01', feb: '02', february: '02', mar: '03', march: '03', apr: '04', april: '04', may: '05',
                    jun: '06', june: '06', jul: '07', july: '07', aug: '08', august: '08', sep: '09', sept: '09', september: '09',
                    oct: '10', october: '10', nov: '11', november: '11', dec: '12', december: '12' };
        function ymd(y, m, d) {
            y = parseInt(y, 10); if (y < 100) y += 2000; m = parseInt(m, 10); d = parseInt(d, 10);
            if (m < 1 || m > 12 || d < 1 || d > 31 || y < 2000 || y > 2099) return null;
            return y + '-' + ('0' + m).slice(-2) + '-' + ('0' + d).slice(-2);
        }
        var M = 'Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Sept|Oct|Nov|Dec|January|February|March|April|May|June|July|August|September|October|November|December';
        var srcs = [text || '', fileName || ''];
        for (var i = 0; i < srcs.length; i++) {
            var s = srcs[i], m, r;
            if (!s) continue;
            if ((m = s.match(/\b(20\d{2})[\/\.\-](0?[1-9]|1[0-2])[\/\.\-](0?[1-9]|[12]\d|3[01])\b/)) && (r = ymd(m[1], m[2], m[3]))) return r;
            if ((m = s.match(/\b(0?[1-9]|[12]\d|3[01])[\/\.\-](0?[1-9]|1[0-2])[\/\.\-](20\d{2})\b/)) && (r = ymd(m[3], m[2], m[1]))) return r;
            if ((m = s.match(new RegExp('\\b(0?[1-9]|[12]\\d|3[01])[\\s\\.\\-,]+(' + M + ')[\\s\\.\\-,]+(20\\d{2})\\b', 'i'))) && (r = ymd(m[3], mon[m[2].toLowerCase()], m[1]))) return r;
            if ((m = s.match(new RegExp('\\b(' + M + ')[\\s\\.\\-,]+(0?[1-9]|[12]\\d|3[01])[\\s\\.\\-,]+(20\\d{2})\\b', 'i'))) && (r = ymd(m[3], mon[m[1].toLowerCase()], m[2]))) return r;
            if ((m = s.match(/\b(20\d{2})(0[1-9]|1[0-2])(0[1-9]|[12]\d|3[01])\b/)) && (r = ymd(m[1], m[2], m[3]))) return r;
            if ((m = s.match(/\b(0?[1-9]|[12]\d|3[01])[\/\.\-](0?[1-9]|1[0-2])[\/\.\-](\d{2})\b/)) && (r = ymd(m[3], m[2], m[1]))) return r;
        }
        return null;
    }
    async function scanReceipt(file) {
        if (!/^image\//.test(file.type)) {
            Swal.fire('Warning', 'OCR extraction works best with Images (JPG, PNG). PDF extraction is not supported in this mode.', 'warning');
            return;
        }
        if (typeof ReceiptScanner === 'undefined') return;
        Swal.fire({ title: 'Scanning Payment Receipt', html: 'Extracting details via OCR... <b>0%</b>', allowOutsideClick: false,
                    didOpen: function () { Swal.showLoading(); } });
        try {
            await loadTesseract();
            var inputAmount = parseFloat($('#rAmount').val()) || 0;
            var scan = await ReceiptScanner.scanFile(file, {
                inputAmount: inputAmount,
                onProgress: function (pct, passNo) {
                    var b = Swal.getHtmlContainer() && Swal.getHtmlContainer().querySelector('b');
                    if (b) b.textContent = passNo > 1 ? (pct + '% (checking again)') : (pct + '%');
                }
            });
            var text = scan.text || '';
            var utr = scan.ref ? scan.ref.value : null, utrLabel = scan.ref ? scan.ref.label : '';
            var amt = scan.amount ? scan.amount.value : null;
            var date = slipDate(text, file.name);
            if (date && date <= today()) $('#rDate').val(date);
            if (utr) $('#rUtr').val(utr);

            if (amt && inputAmount > 0 && Math.abs(amt - inputAmount) > 0.01) {
                var role = parseInt($('#clPage').data('role'), 10) || 99, who = $('#hidden_loginname').val() || 'User';
                if (role <= 3) {
                    var diff = inputAmount - amt;
                    var r = await Swal.fire({
                        title: 'Amount Mismatch Detected', icon: 'warning', showCancelButton: true, allowOutsideClick: false,
                        html: '<div style="text-align:left;font-size:14px;">Scanned receipt: <b>' + money(amt) + '</b><br>Entered amount: <b>' + money(inputAmount) + '</b>' +
                              '<br>Difference: <b>' + (diff > 0 ? '+' : '-') + money(Math.abs(diff)) + '</b><br>UTR / Ref: <b>' + esc(utr || 'not detected') + '</b>' +
                              '<div style="margin-top:8px;padding:8px;background:#fffbeb;border-left:4px solid #f59e0b;">I, <b>' + esc(who) + '</b>, have reviewed the payment screenshot and confirm the entered amount of <b>' +
                              money(inputAmount) + '</b>. I take full responsibility for this amount mismatch.</div></div>',
                        confirmButtonColor: '#2563eb', cancelButtonColor: '#dc2626',
                        confirmButtonText: 'Confirm & Authorize (' + money(inputAmount) + ')', cancelButtonText: 'Cancel & Re-attach'
                    });
                    if (!r.isConfirmed) { $('#rFile').val(''); $('#rPreview').addClass('d-none').empty(); return; }
                    var note = 'Payment of Rs.' + inputAmount.toFixed(2) + ' confirmed against screenshot of Rs.' + amt.toFixed(2) + ' (UTR: ' + (utr || 'Not Detected') +
                               '). Confirmed by ' + who + ' on ' + new Date().toLocaleString('en-IN') + ', who takes full responsibility for this amount difference.';
                    var cur = $.trim($('#rRemarks').val());
                    if (cur.indexOf('takes full responsibility for this amount difference') < 0) $('#rRemarks').val(cur ? cur + '\n' + note : note);
                    Swal.fire({ title: 'Mismatch Authorized', icon: utr ? 'success' : 'info',
                                html: 'Entered amount <b>' + money(inputAmount) + '</b> authorized under your accountability.<br>' +
                                      (utr ? 'UTR / Ref: <b>' + esc(utr) + '</b>' : 'UTR / Transaction ID was not detected; please enter it manually.') +
                                      (date ? '<br>Payment Date: <b>' + dmy(date) + '</b>' : '') });
                } else {
                    Swal.fire({ title: 'Amount Mismatch!', icon: 'error', confirmButtonColor: '#d33',
                                text: 'The receipt shows ' + money(amt) + ', but you entered ' + money(inputAmount) + '. Please check your entry or re-attach the document.' });
                }
                return;
            }
            if (amt && inputAmount <= 0) $('#rAmount').val(amt);
            if (utr) {
                Swal.fire({ title: 'Verification Successful', icon: 'success',
                            html: 'UTR / Ref: <b>' + esc(utr) + '</b> <span style="color:#64748b;">(read from "' + esc(utrLabel) + '")</span><br>Amount: <b>' +
                                  (amt ? money(amt) : 'not read - please type it') + '</b>' + (date ? '<br>Payment Date: <b>' + dmy(date) + '</b>' : '') +
                                  '<br>Please check both numbers against the slip.' });
            } else {
                Swal.fire({ title: amt ? 'UTR Not Found' : 'Amount Not Detected', icon: amt ? 'info' : 'warning',
                            text: (amt ? 'Amount read (' + money(amt) + '), but ' : 'Could not read the amount. ') + 'UTR / Transaction ID / Ref No was not found on the slip. Please enter it manually.' });
            }
        } catch (err) {
            console.error(err);
            Swal.fire('Error', 'Failed to process image. Please try again or enter manually.', 'error');
        }
    }
    $(document).on('submit', '#fReceive', function (e) {
        e.preventDefault();
        var fd = new FormData(this);
        $.each(scope(), function (k, v) { fd.append(k, v); });
        fd.append('action', 'receive');
        var m = fd.get('mode'), amt = Number(fd.get('amount')) || 0;
        var stop = function (t, msg, el) { Swal.fire(t, msg, 'warning'); if (el) $(el).focus(); };
        if (!fd.get('clientid')) return stop('Missing Client', 'Choose the client.');
        if (amt <= 0) return stop('Missing Amount', 'Enter the advance amount.', '#rAmount');
        if (m === 'cash') {
            if (!$.trim($('#rRecBy').val()) || !$.trim($('#rLoc').val())) return stop('Missing Cash Details', 'Cash received by and received location are required.', '#rLoc');
        } else {
            if (!$.trim($('#rUtr').val())) return stop(m === 'cheque' ? 'Missing Cheque Number' : 'Missing Transaction No',
                m === 'cheque' ? 'Cheque / Transaction No is compulsory for Cheque payment.' : 'Transaction No / UTR Number is compulsory for UPI / Bank payment.', '#rUtr');
            if (!$('#rBank').val()) return stop('Missing Bank Account', 'Please select deposited bank account.', '#rBank');
        }
        if (!fd.get('date')) return stop('Missing Date', 'Enter the payment date.', '#rDate');
        if (!$('#rFile')[0].files.length) return stop('Missing Proof', 'Proof of payment (photo or PDF) is compulsory.', '#rFile');
        $('#rSave').prop('disabled', true);
        $.ajax({ url: AJAX, type: 'POST', dataType: 'json', data: fd, processData: false, contentType: false })
            .done(function (r) {
                if (r && r.ok) {
                    $('#mReceive').modal('hide');
                    Swal.fire('Saved', r.message, 'success');
                    var id = fd.get('clientid');
                    if ($('#clCust').is(':visible') && id === curId()) loadCustomer(); else loadList();
                } else Swal.fire('Not saved', (r && r.message) || 'Could not save.', 'error');
            })
            .fail(function () { Swal.fire('Server error', 'Could not reach the server.', 'error'); })
            .always(function () { $('#rSave').prop('disabled', false); });
    });

    function openMove(kind, psono, max, def) {
        move = { kind: kind, psono: psono, max: max };
        $('#mvTitle').text(kind === 'apply' ? 'Use Customer Advance on Order' : 'Send Back to Customer Advance');
        $('#mvInfo').html(kind === 'apply'
            ? 'Customer advance free to use: <b>' + money(max) + '</b><br>It will be added to order <b>' + esc(psono) + '</b> and used by its bills.'
            : 'Order <b>' + esc(psono) + '</b> has <b>' + money(max) + '</b> free (verified, not used by its bills).<br>It goes back to the customer advance and can be used on any other order.');
        $('#mvAmount').val(def > 0 ? def.toFixed(2) : '').attr('max', max.toFixed(2));
        $('#mvRemark').val('');
        $('#mMove').modal('show');
    }
    $(document).on('click', '.cl-apply', function () {
        var need = Number($(this).data('need')) || 0, free = cust.advance.free;
        openMove('apply', String($(this).data('psono')), free, need > 0 ? Math.min(need, free) : free);
    });
    $(document).on('click', '.cl-return', function () {
        var free = Number($(this).data('free')) || 0;
        openMove('return', String($(this).data('psono')), free, free);
    });
    $('#mvSave').on('click', function () {
        var amt = Math.round((Number($('#mvAmount').val()) || 0) * 100) / 100;
        if (amt <= 0) { Swal.fire('Notice', 'Enter the amount.', 'info'); return; }
        if (amt > move.max + 0.009) { Swal.fire('Notice', 'Only ' + money(move.max) + ' is free.', 'info'); return; }
        var $b = $(this).prop('disabled', true);
        post({ action: move.kind, psono: move.psono, amount: amt.toFixed(2), remark: $('#mvRemark').val() }, function (r) {
            $('#mMove').modal('hide');
            Swal.fire('Done', r.message, 'success');
            loadCustomer();
        }, function () { $b.prop('disabled', false); });
    });

    function askCancel(title, text, action, sno) {
        Swal.fire({ title: title, html: text, icon: 'warning', input: 'text', inputPlaceholder: 'Reason (optional)',
                    showCancelButton: true, confirmButtonText: 'Yes, cancel it', cancelButtonText: 'No', confirmButtonColor: '#b71c1c' })
            .then(function (x) {
                if (!x.isConfirmed) return;
                post({ action: action, sno: sno, remark: x.value || '' }, function (r) { Swal.fire('Cancelled', r.message, 'success'); loadCustomer(); });
            });
    }
    $(document).on('click', '.cl-cancel-rec', function () {
        askCancel('Cancel this receipt?', 'Money received ' + money($(this).data('amt')) + ' will be removed from the customer advance.', 'cancel_receipt', $(this).data('sno'));
    });
    $(document).on('click', '.cl-cancel-move', function () {
        askCancel('Cancel this entry?', 'Both sides (order and customer advance) of ' + money($(this).data('amt')) + ' will be cancelled.', 'cancel_move', $(this).data('sno'));
    });

    $('#cOpening').on('click', function () {
        var o = cust && cust.opening;
        $('#oAmount').val(o ? o.amount : '');
        $('#oType').val(o ? o.balance_type : 'Dr');
        $('#oDate').val(o ? o.asof_date : '2026-04-01');
        $('#oRemarks').val(o ? o.remarks : '');
        $('#mOpening').modal('show');
    });
    $('#oSave').on('click', function () {
        var $b = $(this).prop('disabled', true);
        post({ action: 'save_opening', clientid: curId(), amount: $('#oAmount').val() || 0, type: $('#oType').val(), date: $('#oDate').val(), remarks: $('#oRemarks').val() },
            function (r) { $('#mOpening').modal('hide'); Swal.fire('Saved', r.message, 'success'); loadCustomer(); },
            function () { $b.prop('disabled', false); });
    });

    /* ---------------- Wiring ---------------- */
    $(function () {
        clientSelect('#cClient');
        $('#cClient').on('select2:select', loadCustomer);
        $('#lSearch').on('input', drawList);
        $('#lShow').on('change', drawList);
        $('#lReload').on('click', loadList);
        $(document).on('click', '#lBody tr.cl-click', function () { openCustomer(String($(this).data('id')), $(this).data('name') + ' (' + $(this).data('id') + ')'); });
        $('#cBack').on('click', function () { $('#clCust').hide(); $('#clList').show(); loadList(); });
        $('#btnNewReceive, #cReceive').on('click', openReceive);
        $('#cShow').on('click', loadCustomer);
        $('#cPrint').on('click', function () { window.print(); });
        $('#lExport').on('click', function () {
            csv('customer_balances_' + today() + '.csv', ['Customer id', 'Customer', 'Phone', 'District', 'Opening', 'Bills (Dr)', 'Received (Cr)', 'Balance', 'Advance not used', 'Waiting verification', 'Last entry'],
                listFiltered().map(function (r) { return [r.clientid, r.name, r.phone, r.district, drcrText(r.opening), r.dr.toFixed(2), r.cr.toFixed(2), drcrText(r.balance), r.advance.toFixed(2), r.pending.toFixed(2), dmy(r.last)]; }));
        });
        $('#cExport').on('click', function () {
            if (!cust) return;
            var L = cust.ledger, rows = [[dmy(cust.from), 'Brought forward', '', '', '', '', '', drcrText(L.bf)]];
            L.rows.forEach(function (e) { rows.push([dmy(e.date), e.kind, e.ref, e.order, e.detail, e.dr ? e.dr.toFixed(2) : '', e.cr ? e.cr.toFixed(2) : '', drcrText(e.balance)]); });
            rows.push(['', 'Total', '', '', '', L.dr.toFixed(2), L.cr.toFixed(2), drcrText(L.closing)]);
            csv('ledger_' + cust.client.clientid + '_' + cust.from + '_' + cust.to + '.csv', ['Date', 'Entry', 'Bill / Ref no.', 'Order', 'Details', 'Debit (Dr)', 'Credit (Cr)', 'Balance'], rows);
        });
        // Opened with ?client=C01234 (e.g. from the bill screen)
        var m = /[?&]client=([^&]+)/.exec(location.search);
        if (m) openCustomer(decodeURIComponent(m[1]), decodeURIComponent(m[1])); else loadList();
    });
})(jQuery);
