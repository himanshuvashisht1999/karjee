/* Procurement > Goods receipt (GRN) form */
(function ($, P) {
    'use strict';

    var AJAX = 'ajax/grn_ajax.php';
    var $page = $('#grnFormPage');
    var k = encodeURIComponent(P.key());
    var po = null;
    var editId = Number($page.data('edit-id')) || 0;   // > 0: changing a saved receipt

    function r3(n) { return Math.round((Number(n) || 0) * 1000) / 1000; }

    function calcValue(line, acc, rate) {
        var gross = P.round2(acc * (rate === undefined ? line.rate : rate));
        return P.round2(gross - P.round2(gross * line.disc_pct / 100));   // value before GST; GST is added in the totals
    }

    /** Value of a line whose amount (before GST) was typed. */
    function valueFromAmount(line, amount) {
        return P.round2(amount);
    }

    /** Price per unit from a typed amount for the accepted quantity (the order line discount is kept). */
    function rateFromAmount(line, acc, amount) {
        var keep = 1 - (line.disc_pct || 0) / 100;
        return acc > 0 && keep > 0 ? P.round2(amount / (acc * keep)) : 0;
    }

    function loadOpenPos(selectId) {
        P.post(AJAX, { action: 'open_pos' }).then(function (res) {
            var list = res.data || [];
            $('#fPo').html('<option value=""></option>' + list.map(function (p) {
                return '<option value="' + p.po_id + '">' + P.esc(p.po_no + ' · ' + (p.order_type === 'SEED' ? 'Seeds' : 'Other items') + ' · ' + p.vendor_name + ' · ' + P.date(p.po_date) +
                    ' · ' + P.qty(p.pending_qty) + ' pending') + '</option>';
            }).join('')).select2({ placeholder: list.length ? 'Type to search orders' : 'No approved orders are waiting for goods', width: '100%' });
            if (selectId) {
                $('#fPo').val(String(selectId)).trigger('change.select2');
                loadPo(selectId);
            }
        }, function (msg) { P.error(msg, 'Something went wrong'); });
    }

    /** Show an order's lines in the form. */
    function applyPo(data) {
        po = data;
        $('#hPo').val(po.po_id);
        $('#poNoLabel').text(po.po_no);
        $('#poHint').html('Ordered ' + P.date(po.po_date) + (po.expected_date ? ' · due ' + P.date(po.expected_date) : '') +
            ' · <a href="po_view.php?k=' + k + '&id=' + po.po_id + '" target="_blank">open order</a>');
        $('#fDate').val(po.today).attr({ max: po.today, min: po.po_date });
        $('#fInvDate').attr('max', po.today);
        $('#fLoc').html('<option value="">Select</option>' + po.locations.map(function (l) {
            return '<option value="' + l.id + '">' + P.esc(l.name) + '</option>';
        }).join('')).val(String(po.location_id || ''));
        $('#poHint').append(' · <span id="gstNote">' + (!po.registered ? 'Vendor has no GSTIN: no GST' : (po.inter ? 'Other state: IGST' : 'Same state: CGST + SGST')) + '</span>');
        roundTyped = false;
        renderLines();
        $('#grnForm').show();
    }

    function loadPo(id) {
        if (!id) { $('#grnForm').hide(); return; }
        P.post(AJAX, { action: 'po', po_id: id }).then(function (res) { applyPo(res.data); },
            function (msg) { P.error(msg, 'Something went wrong'); $('#grnForm').hide(); });
    }

    /** Changing a saved receipt: the order is fixed, the form starts with the saved figures. */
    function loadForEdit(id) {
        P.post(AJAX, { action: 'get', grn_id: id }).then(function (res) {
            var d = res.data, g = d.grn;
            $('#fPo').html('<option value="' + d.po.po_id + '">' + P.esc(d.po.po_no + ' · ' + d.po.vendor_name) + '</option>')
                .prop('disabled', true).select2({ width: '100%' });
            applyPo(d.po);
            $('#pageTitle').text('Change receipt ' + g.grn_no);
            $('.proc-back').attr('href', 'grn_view.php?k=' + k + '&id=' + g.grn_id);
            $('#fDate').val(g.grn_date);
            $('#fLoc').val(String(g.location_id));
            $('#fInv').val(g.vendor_invoice_no);
            $('#fInvDate').val(g.vendor_invoice_date || '');
            $('#fVeh').val(g.vehicle_no);
            $('#fTrans').val(g.transporter);
            $('#fRemarks').val(g.remarks);
            $('#fDiscType').val(g.discount_type || 'PCT');
            $('#fDiscValue').val(g.discount_value > 0 ? g.discount_value : '');
            $('#fRound').val(Number(g.round_off || 0).toFixed(2));
            roundTyped = true;
            $('#grnBody tr').each(function () {
                var v = d.values[po.lines[$(this).data('i')].po_item_id];
                if (!v) { return; }
                $(this).find('.g-recv').val(v.received);
                $(this).find('.g-acc').val(v.accepted).data('touched', v.accepted !== v.received);
                $(this).find('.g-reason').val(v.reason);
                $(this).find('input[name="g_batch[]"]').val(v.batch);
                $(this).find('input[name="g_expiry[]"]').val(v.expiry || '');
                if (v.rate !== undefined && v.rate !== null) { $(this).find('.g-rate').val(v.rate); }
                $(this).find('.g-remark').val(v.remark || '');
                if (v.gst !== undefined) { $(this).find('.g-gst').html(gstOptions(po.registered ? v.gst : 0)); }
                // The amount was typed (it differs from accepted x price): keep it as typed
                var l = po.lines[$(this).data('i')], byRate = v.accepted > 0 ? P.round2(v.accepted * v.rate * (1 - (l.disc_pct || 0) / 100)) : 0;
                if (v.accepted > 0 && Math.abs(byRate - v.amount) > 0.004) {
                    $(this).find('.g-amt').val(v.amount).addClass('typed');
                    $(this).find('.g-mode').val('AMT');
                }
            });
            recalc();
            $('#btnSave').html('<i class="fa fa-save"></i> Save changes');
        }, function (msg) {
            Swal.fire({ icon: 'info', title: 'This receipt cannot be changed', text: msg }).then(function () {
                window.location.href = 'grn_view.php?k=' + k + '&id=' + id;
            });
        });
    }

    function renderLines() {
        $('#grnBody').html(po.lines.map(function (l, i) {
            var done = l.pending <= 0;
            var conv = l.conversion !== 1 ? '<div class="muted">1 ' + P.esc(l.unit) + ' = ' + P.qty(l.conversion) + ' ' + P.esc(l.base_uom) + '</div>' : '';
            return '<tr data-i="' + i + '" class="' + (done ? 'done' : '') + '">' +
                '<td class="name">' + P.esc(l.item_name) + conv + '<div class="hsn-line">' + (l.hsn ? 'HSN ' + P.esc(l.hsn) : 'No HSN') + '</div>' +
                '<input type="hidden" name="g_po_item[]" value="' + l.po_item_id + '"' + '></td>' +
                '<td>' + P.esc(l.unit) + '</td>' +
                '<td class="num">' + P.qty(l.ordered) + '</td>' +
                '<td class="num">' + (l.received ? P.qty(l.received) : P.dash) + '</td>' +
                '<td class="num font-weight-bold">' + (done ? '<span class="text-success">Fully received</span>' : P.qty(l.pending)) + '</td>' +
                '<td><input type="number" class="form-control text-right q g-recv" name="g_received[]" min="0" step="any"' + '></td>' +
                '<td><input type="number" class="form-control text-right q g-acc" name="g_accepted[]" min="0" step="any"' + '></td>' +
                '<td class="num g-rej">' + P.dash + '</td>' +
                '<td class="t"><input type="text" class="form-control g-reason" name="g_reason[]" maxlength="300" readonly' + '></td>' +
                '<td class="t"><input type="text" class="form-control" name="g_batch[]" maxlength="60"' + '></td>' +
                '<td><input type="date" class="form-control" name="g_expiry[]"' + '></td>' +
                '<td class="num"><input type="number" class="form-control text-right g-rate" name="g_rate[]" min="0" step="0.01" placeholder="Optional" value="' + startRate(l) + '" title="' + (l.rate > 0 ? 'Order price: ' + P.money(l.rate) : (l.last_rate > 0 ? 'Latest price: ' + P.money(l.last_rate) + ' (' + P.esc(l.last_from) + ')' : 'No price yet (optional)')) + '"></td>' +
                '<td class="num"><input type="hidden" class="g-mode" name="g_mode[]" value="RATE">' +
                    '<input type="number" class="form-control text-right g-amt" name="g_amount[]" min="0" step="0.01" placeholder="0.00" title="Amount for the accepted quantity. Type it from the bill and the price per unit is worked out."></td>' +
                '<td class="num"><select class="form-control text-right g-gst" name="g_gst[]"' + (po.registered ? '' : ' title="Vendor has no GSTIN: no GST"') + '>' + gstOptions(startGst(l)) + '</select></td>' +
                '<td class="t"><input type="text" class="form-control g-remark" name="g_remark[]" maxlength="300" placeholder="Note for this item"></td></tr>';
        }).join(''));
        recalc();
    }

    var RATES = [0, 0.1, 0.25, 1, 1.5, 3, 5, 6, 7.5, 12, 18, 28, 40];
    /** GST % a line starts with: the order's, else the item's HSN rate; none when the vendor has no GSTIN. */
    function startGst(l) {
        if (!po.registered) { return 0; }
        return l.gst_pct > 0 ? l.gst_pct : (l.item_gst || 0);
    }
    function gstOptions(sel) {
        var list = RATES.indexOf(Number(sel)) === -1 ? RATES.concat([Number(sel)]) : RATES;
        return list.map(function (r) { return '<option value="' + r + '"' + (r === Number(sel) ? ' selected' : '') + '>' + P.qty(r) + '</option>'; }).join('');
    }
    var roundTyped = false;   // round off changed by hand: keep it

    /** Price a line starts with: the order price, else the latest price of the item (old or new module), else blank. */
    function startRate(l) {
        if (l.rate > 0) { return l.rate; }
        return l.last_rate > 0 ? l.last_rate : '';
    }

    function recalc() {
        var total = 0, taxLines = [];
        $('#grnBody tr').each(function () {
            var $tr = $(this), l = po.lines[$tr.data('i')];
            var recv = Number($tr.find('.g-recv').val()) || 0;
            var acc = Number($tr.find('.g-acc').val()) || 0;
            var rej = r3(recv - acc);
            var bad = acc > recv + 0.0005;
            var extra = !bad && acc > l.pending + 0.0005 ? r3(acc - l.pending) : 0;
            $tr.find('.g-acc').toggleClass('is-invalid', bad).toggleClass('is-extra', extra > 0)
                .attr('title', bad ? 'Accepted cannot be more than received' : (extra ? P.qty(extra) + ' more than ordered' : ''));
            $tr.find('.extra-note').remove();
            if (extra) { $tr.find('.g-acc').after('<div class="extra-note">' + P.qty(extra) + ' extra</div>'); }
            $tr.find('.g-rej').html(rej > 0 ? '<span class="text-danger font-weight-bold">' + P.qty(rej) + '</span>' : P.dash);
            $tr.find('.g-reason').prop('readonly', !(rej > 0)).attr('placeholder', rej > 0 ? 'Please write why' : '');
            if (!(rej > 0)) { $tr.find('.g-reason').val(''); }
            // Price on the bill can differ from the order: it changes only this receipt
            var $rate = $tr.find('.g-rate');
            var rate = $rate.val() === '' ? l.rate : (Number($rate.val()) || 0);
            var changed = l.rate > 0 && Math.abs(rate - l.rate) > 0.004;   // order had no price: nothing to compare
            $rate.toggleClass('changed', changed);
            $tr.find('.price-note').remove();
            if (changed) { $rate.after('<div class="price-note">order: ' + P.money(l.rate) + '</div>'); }
            else if (!(l.rate > 0) && l.last_rate > 0 && Math.abs(rate - l.last_rate) < 0.005) {
                $rate.after('<div class="price-note" title="' + P.esc(l.last_from) + '">latest price</div>');
            }
            var $amt = $tr.find('.g-amt'), v;
            if ($tr.find('.g-mode').val() === 'AMT' && $amt.val() !== '') {
                // Amount typed from the bill: the price per unit follows it
                var amount = Number($amt.val()) || 0;
                if (acc > 0) { $rate.val(rateFromAmount(l, acc, amount)); }
                v = acc > 0 ? valueFromAmount(l, amount) : 0;
                $amt.attr('title', acc > 0 ? 'Price per unit: ' + P.money(rateFromAmount(l, acc, amount)) : 'Enter the accepted quantity first');
            } else {
                v = acc > 0 ? calcValue(l, acc, rate) : 0;
                if (document.activeElement !== $amt[0]) { $amt.val(acc > 0 && v ? v.toFixed(2) : ''); }
            }
            $tr.toggleClass('has-qty', recv > 0);
            total += v;
            taxLines.push({ v: v, rate: po.registered ? (Number($tr.find('.g-gst').val()) || 0) : 0 });
        });
        total = P.round2(total);
        var dType = $('#fDiscType').val(), dVal = Number($('#fDiscValue').val()) || 0;
        var disc = dType === 'PCT' ? P.round2(total * Math.min(dVal, 100) / 100) : P.round2(dVal);
        var tooMuch = disc > total + 0.004;
        $('#fDiscValue').toggleClass('is-invalid', tooMuch || (dType === 'PCT' && dVal > 100))
            .attr('title', tooMuch ? 'Discount is more than the subtotal' : (dType === 'PCT' && dVal > 100 ? 'Cannot be more than 100 %' : ''));
        $('#sSub').text(P.money(total));
        $('#sDisc').text(disc > 0 ? '- ' + P.money(Math.min(disc, total)) : '0.00');
        // GST on each line after its share of the discount (same as the server)
        var dAmt = Math.min(disc, total), given = 0, lastI = -1, cg = 0, sg = 0, ig = 0, inter = !!po.inter;
        taxLines.forEach(function (t, i) { if (t.v > 0) { lastI = i; } });
        taxLines.forEach(function (t, i) {
            if (!(t.v > 0)) { return; }
            var share = dAmt > 0 ? (i === lastI ? P.round2(dAmt - given) : P.round2(dAmt * t.v / total)) : 0;
            given = P.round2(given + share);
            var net = P.round2(t.v - share);
            if (inter) { ig = P.round2(ig + P.round2(net * t.rate / 100)); }
            else { var h = P.round2(net * t.rate / 200); cg = P.round2(cg + h); sg = P.round2(sg + h); }
        });
        var taxable = P.round2(total - dAmt), gst = P.round2(cg + sg + ig);
        if (!roundTyped) { $('#fRound').val((P.round2(Math.round(taxable + gst) - (taxable + gst))).toFixed(2)); }
        var ro = P.round2(Number($('#fRound').val()) || 0);
        $('#fRound').toggleClass('is-invalid', Math.abs(ro) > 5).attr('title', Math.abs(ro) > 5 ? 'At most Rs 5 up or down' : '');
        $('#sTaxable').text(P.money(taxable));
        $('#sCgst').text(P.money(cg));
        $('#sSgst').text(P.money(sg));
        $('#sIgst').text(P.money(ig));
        $('.r-intra').toggle(!inter);
        $('.r-inter').toggle(inter);
        $('.gst-req').toggle(gst > 0);
        $('#sTotal').text(P.money(P.round2(taxable + gst + ro)));
        // Offer "mark completed" when something will still be short after this delivery
        var short = shortLines();
        $('#completeBox').css('display', short.length ? 'flex' : 'none');
        if (!short.length) { $('#fComplete').prop('checked', false); }
    }

    /** Lines that will still be short after this delivery: [{name, left, unit}] */
    function shortLines() {
        var out = [];
        $('#grnBody tr').each(function () {
            var l = po.lines[$(this).data('i')];
            if (l.pending <= 0) { return; }
            var left = r3(l.pending - (Number($(this).find('.g-acc').val()) || 0));
            if (left > 0) { out.push({ name: l.item_name, left: left, unit: l.unit }); }
        });
        return out;
    }

    /** Lines where more than ordered came: [{name, extra, unit}] */
    function extraLines() {
        var out = [];
        $('#grnBody tr').each(function () {
            var l = po.lines[$(this).data('i')];
            var extra = r3((Number($(this).find('.g-acc').val()) || 0) - Math.max(l.pending, 0));
            if (extra > 0) { out.push({ name: l.item_name, extra: extra, unit: l.unit }); }
        });
        return out;
    }

    // Typing "received" fills "accepted" with the same number until the user changes accepted
    $('#grnBody').on('input', '.g-recv', function () {
        var $acc = $(this).closest('tr').find('.g-acc');
        if (!$acc.data('touched')) { $acc.val(this.value); }
        recalc();
    });
    $('#grnBody').on('input', '.g-rate', function () {
        var $tr = $(this).closest('tr');
        $tr.find('.g-mode').val('RATE');
        $tr.find('.g-amt').removeClass('typed');
        recalc();
    });
    $('#grnBody').on('input', '.g-amt', function () {
        var $tr = $(this).closest('tr');
        $tr.find('.g-mode').val(this.value === '' ? 'RATE' : 'AMT');
        $(this).toggleClass('typed', this.value !== '');
        recalc();
    });
    $('#grnBody').on('blur', '.g-amt', recalc);
    $('#fDiscType, #fDiscValue').on('input change', recalc);
    $('#grnBody').on('change', '.g-gst', recalc);
    $('#fRound').on('input', function () { roundTyped = this.value !== ''; recalc(); });
    $('#grnBody').on('input', '.g-acc', function () {
        $(this).data('touched', true);
        recalc();
    });

    $('#btnAll').on('click', function () {
        $('#grnBody tr').each(function () {
            var l = po.lines[$(this).data('i')];
            if (l.pending > 0) {
                $(this).find('.g-recv').val(l.pending);
                $(this).find('.g-acc').val(l.pending).data('touched', false);
            }
        });
        recalc();
    });
    $('#btnClear').on('click', function () {
        $('#grnBody .g-recv, #grnBody .g-acc, #grnBody .g-amt').val('').data('touched', false);
        $('#grnBody .g-mode').val('RATE');
        $('#grnBody .g-amt').removeClass('typed');
        recalc();
    });

    $('#fPo').on('change', function () {
        var id = $(this).val();
        if (history.replaceState) {
            history.replaceState(null, '', 'grn_form.php?k=' + k + (id ? '&po_id=' + id : ''));
        }
        loadPo(id);
    });

    $('#grnForm').on('submit', function (e) {
        e.preventDefault();
        if ($('#grnBody .is-invalid').length) {
            P.error('An accepted quantity is more than what was received. Check the boxes marked in red.');
            return;
        }
        if ($('#fRound').hasClass('is-invalid')) { P.error('Round off can be at most Rs 5 up or down.'); return; }
        if ($('.gst-req').first().is(':visible') && (!$('#fInv').val().trim() || !$('#fInvDate').val())) {
            P.error('GST is charged on this receipt, so please enter the vendor bill number and bill date.');
            return;
        }
        if ($('#fDiscValue').hasClass('is-invalid')) {
            P.error($('#fDiscValue').attr('title') || 'Check the discount.');
            return;
        }
        var lines = 0;
        $('#grnBody .g-recv').each(function () { if (Number(this.value) > 0) { lines++; } });
        if (!lines) {
            P.error('Enter the received quantity for at least one item.');
            return;
        }
        var data = $(this).serialize() + '&action=save&projectid=' + encodeURIComponent($page.data('projectid'));
        var extra = extraLines(), short = shortLines(), complete = $('#fComplete').is(':checked');
        var msg = lines + ' item(s), stored at ' + $('#fLoc option:selected').text() + '. Value Rs ' + $('#sTotal').text() +
            ($('#sDisc').text() !== '0.00' ? ' (after discount Rs ' + $('#sDisc').text().replace('- ', '') + ')' : '') +
            '. The accepted quantity will be added to stock.';
        if (extra.length) {
            msg += ' More than ordered: ' + extra.map(function (x) { return x.name + ' +' + P.qty(x.extra) + ' ' + x.unit; }).join(', ') + '.';
        }
        if (short.length) {
            msg += complete
                ? ' The order will be marked completed; the rest will not be waited for.'
                : ' Pending (to come later): ' + short.map(function (x) { return x.name + ' ' + P.qty(x.left) + ' ' + x.unit; }).join(', ') + '.';
        }
        P.confirm(editId ? 'Save the changes to this receipt?' : 'Save this delivery?', msg, 'Save').then(function () {
            var $b = $('#btnSave').prop('disabled', true);
            P.post(AJAX, data).then(function (res) {
                Swal.fire({ icon: 'success', title: res.message, text: 'The order is now: ' + (P.STATUS_TEXT[res.data.po_status] || res.data.po_status), timer: 1800, showConfirmButton: false })
                    .then(function () { window.location.href = 'grn_view.php?k=' + k + '&id=' + res.data.grn_id; });
            }, function (msg) {
                P.error(msg);
                $b.prop('disabled', false);
            });
        });
    });

    if (editId) { loadForEdit(editId); } else { loadOpenPos(Number($page.data('po-id')) || 0); }
})(jQuery, window.Proc);
