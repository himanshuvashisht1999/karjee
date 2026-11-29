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
        var taxable = P.round2(gross - P.round2(gross * line.disc_pct / 100));
        var gst = po.tax_type === 'INTER' ? P.round2(taxable * line.gst_pct / 100) : 2 * P.round2(taxable * line.gst_pct / 200);
        return P.round2(taxable + gst);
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
            $('#grnBody tr').each(function () {
                var v = d.values[po.lines[$(this).data('i')].po_item_id];
                if (!v) { return; }
                $(this).find('.g-recv').val(v.received);
                $(this).find('.g-acc').val(v.accepted).data('touched', v.accepted !== v.received);
                $(this).find('.g-reason').val(v.reason);
                $(this).find('input[name="g_batch[]"]').val(v.batch);
                $(this).find('input[name="g_expiry[]"]').val(v.expiry || '');
                if (v.rate !== undefined && v.rate !== null) { $(this).find('.g-rate').val(v.rate); }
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
                '<td class="name">' + P.esc(l.item_name) + conv + '<input type="hidden" name="g_po_item[]" value="' + l.po_item_id + '"' + '></td>' +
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
                '<td class="num"><input type="number" class="form-control text-right g-rate" name="g_rate[]" min="0" step="0.01" value="' + l.rate + '" title="Order price: ' + P.money(l.rate) + '"></td>' +
                '<td class="num g-val">' + P.dash + '</td></tr>';
        }).join(''));
        recalc();
    }

    function recalc() {
        var total = 0;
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
            var changed = Math.abs(rate - l.rate) > 0.004;
            $rate.toggleClass('changed', changed);
            $tr.find('.price-note').remove();
            if (changed) { $rate.after('<div class="price-note">order: ' + P.money(l.rate) + '</div>'); }
            var v = acc > 0 ? calcValue(l, acc, rate) : 0;
            $tr.find('.g-val').html(v ? P.money(v) : P.dash);
            $tr.toggleClass('has-qty', recv > 0);
            total += v;
        });
        $('#sTotal').text(P.money(total));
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
    $('#grnBody').on('input', '.g-rate', recalc);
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
        $('#grnBody .g-recv, #grnBody .g-acc').val('').data('touched', false);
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
        var lines = 0;
        $('#grnBody .g-recv').each(function () { if (Number(this.value) > 0) { lines++; } });
        if (!lines) {
            P.error('Enter the received quantity for at least one item.');
            return;
        }
        var data = $(this).serialize() + '&action=save&projectid=' + encodeURIComponent($page.data('projectid'));
        var extra = extraLines(), short = shortLines(), complete = $('#fComplete').is(':checked');
        var msg = lines + ' item(s), stored at ' + $('#fLoc option:selected').text() + '. Value Rs ' + $('#sTotal').text() +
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
