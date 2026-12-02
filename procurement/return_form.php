<?php
include('../header.php');
include_once('functions/proc_functions.php');
$grnId = (int) ($_GET['grn_id'] ?? 0);
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">
<style>
    #retTable td { padding: 6px 6px !important; vertical-align: middle !important; }
    #retTable .form-control { height: 34px; padding: 4px 8px !important; }
    #retTable .q { width: 95px; }
    #retTable tr.has-qty td { background: #fffbeb; }
    #retTable tr.done td { color: #6b7280; }
    .grn-pick .select2-container { width: 100% !important; }
</style>

<div class="proc-page" id="retFormPage" data-grn-id="<?php echo $grnId; ?>" data-projectid="<?php echo proc_h($projectid); ?>">

    <div class="proc-head">
        <div>
            <a class="proc-back" href="return_list.php?k=<?php echo urlencode($key); ?>" title="Back to Returns"><i class="fa fa-arrow-left"></i> Back</a>
            <h4>Return goods to vendor</h4>
            <div class="sub">Pick the delivery the goods came in. What you return is taken out of stock where that delivery was stored.</div>
        </div>
    </div>

    <div class="proc-card mb-3 proc-modal grn-pick">
        <div class="proc-card-title">1. Which delivery are you returning from?</div>
        <div class="proc-card-body">
            <label for="fGrn">Goods received <span class="req">*</span></label>
            <select class="form-control" id="fGrn"></select>
            <div class="hint" id="grnHint">Only deliveries that still have goods you can return are shown.</div>
        </div>
    </div>

    <form id="retForm" autocomplete="off" novalidate style="display:none">
        <input type="hidden" name="grn_id" id="hGrn">
        <div class="proc-card mb-3 proc-modal">
            <div class="proc-card-title">2. Return details</div>
            <div class="proc-card-body">
                <div class="form-row">
                    <div class="form-group col-md-2">
                        <label for="fDate">Return date <span class="req">*</span></label>
                        <input type="date" class="form-control" id="fDate" name="return_date" required>
                    </div>
                    <div class="form-group col-md-2">
                        <label>Taken from</label>
                        <div class="form-control-plaintext font-weight-bold py-1" id="locLabel"></div>
                    </div>
                    <div class="form-group col-md-5">
                        <label for="fReason">Why are you returning? <span class="req">*</span></label>
                        <input type="text" class="form-control" id="fReason" name="reason" maxlength="500" required placeholder="For example: packets were damaged">
                    </div>
                    <div class="form-group col-md-3">
                        <label for="fDn">Debit note no. (if any)</label>
                        <input type="text" class="form-control" id="fDn" name="debit_note_no" maxlength="60">
                    </div>
                </div>
            </div>
        </div>

        <div class="proc-card mb-3">
            <div class="proc-card-title">3. Items in delivery <span id="grnNoLabel"></span></div>
            <div class="table-responsive">
                <table class="table proc-table mb-0" id="retTable">
                    <thead>
                        <tr>
                            <th>Item</th><th>Unit</th><th>Batch</th><th class="num">Received (good)</th><th class="num">Returned before</th>
                            <th class="num">Returnable qty</th><th class="num">Stock available</th><th class="num">Return now</th><th>Note</th><th class="num">Value (&#8377;)</th>
                        </tr>
                    </thead>
                    <tbody id="retBody"></tbody>
                    <tfoot><tr><td colspan="9" class="text-right">Value of goods returned</td><td class="num" id="sTotal">0.00</td></tr></tfoot>
                </table>
            </div>
        </div>

        <div class="proc-card mb-3 proc-modal">
            <div class="proc-card-body">
                <label for="fRemarks">Note</label>
                <textarea class="form-control" id="fRemarks" name="remarks" rows="2"></textarea>
            </div>
        </div>

        <div class="proc-savebar">
            <a class="btn btn-light btn-sm" href="return_list.php?k=<?php echo urlencode($key); ?>">Cancel</a>
            <button type="submit" class="btn btn-proc btn-sm" id="btnSave"><i class="fa fa-save"></i> Save return</button>
        </div>
    </form>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script>
(function ($, P) {
    'use strict';
    var AJAX = 'ajax/return_ajax.php', $page = $('#retFormPage'), k = encodeURIComponent(P.key()), grn = null;

    function value(l, q) {
        var gross = P.round2(q * l.rate), taxable = P.round2(gross - P.round2(gross * l.disc_pct / 100));
        if (l.disc_ratio > 0) { taxable = P.round2(taxable * (1 - l.disc_ratio)); }   // share of the receipt discount
        var gst = grn.tax_type === 'INTER' ? P.round2(taxable * l.gst_pct / 100) : 2 * P.round2(taxable * l.gst_pct / 200);
        return P.round2(taxable + gst);
    }

    function loadList(selectId) {
        P.post(AJAX, { action: 'open_grns' }).then(function (res) {
            var list = res.data || [];
            $('#fGrn').html('<option value=""></option>' + list.map(function (g) {
                return '<option value="' + g.grn_id + '">' + P.esc(g.grn_no + ' · ' + g.vendor_name + ' · ' + P.date(g.grn_date) + ' · order ' + g.po_no +
                    (g.vendor_invoice_no ? ' · bill ' + g.vendor_invoice_no : '')) + '</option>';
            }).join('')).select2({ placeholder: list.length ? 'Type to search deliveries' : 'No deliveries with goods you can return', width: '100%' });
            if (selectId) { $('#fGrn').val(String(selectId)).trigger('change.select2'); loadGrn(selectId); }
        }, function (msg) { P.error(msg, 'Something went wrong'); });
    }

    function loadGrn(id) {
        if (!id) { $('#retForm').hide(); return; }
        P.post(AJAX, { action: 'grn', grn_id: id }).then(function (res) {
            grn = res.data;
            $('#hGrn').val(grn.grn_id);
            $('#grnNoLabel').text(grn.grn_no);
            $('#locLabel').text(grn.location);
            $('#grnHint').html(P.esc(grn.vendor_name) + ' · order ' + P.esc(grn.po_no) + ' · received on ' + P.date(grn.grn_date) +
                ' · <a target="_blank" href="grn_view.php?k=' + k + '&id=' + grn.grn_id + '">see the delivery</a>');
            $('#fDate').val(grn.today).attr({ max: grn.today, min: grn.grn_date });
            $('#retBody').html(grn.lines.map(function (l, i) {
                var done = l.returnable <= 0;
                var stockInUnit = l.conversion > 0 ? l.stock_base / l.conversion : l.stock_base;
                var dis = done ? ' disabled' : '';
                return '<tr data-i="' + i + '" class="' + (done ? 'done' : '') + '">' +
                    '<td class="name">' + P.esc(l.item_name) + '<input type="hidden" name="r_grn_item[]" value="' + l.grn_item_id + '"' + dis + '></td>' +
                    '<td>' + P.esc(l.unit) + '</td><td>' + (P.esc(l.batch) || P.dash) + '</td>' +
                    '<td class="num">' + P.qty(l.accepted) + '</td>' +
                    '<td class="num">' + (l.returned ? P.qty(l.returned) : P.dash) + '</td>' +
                    '<td class="num font-weight-bold">' + (done ? 'All returned' : P.qty(l.returnable)) + '</td>' +
                    '<td class="num' + (stockInUnit < l.returnable ? ' text-danger' : '') + '">' + P.qty(stockInUnit) + '</td>' +
                    '<td><input type="number" class="form-control text-right q r-qty" name="r_qty[]" min="0" step="any"' + dis + '></td>' +
                    '<td><input type="text" class="form-control" name="r_reason[]" maxlength="300"' + dis + '></td>' +
                    '<td class="num r-val">' + P.dash + '</td></tr>';
            }).join(''));
            recalc();
            $('#retForm').show();
        }, function (msg) { P.error(msg, 'Something went wrong'); $('#retForm').hide(); });
    }

    function recalc() {
        var total = 0;
        $('#retBody tr').each(function () {
            var $tr = $(this), l = grn.lines[$tr.data('i')], q = Number($tr.find('.r-qty').val()) || 0;
            var bad = q > l.returnable + 0.0005;
            $tr.find('.r-qty').toggleClass('is-invalid', bad).attr('title', bad ? 'Only ' + P.qty(l.returnable) + ' can be returned' : '');
            var v = q > 0 ? value(l, q) : 0;
            $tr.find('.r-val').html(v ? P.money(v) : P.dash);
            $tr.toggleClass('has-qty', q > 0);
            total += v;
        });
        $('#sTotal').text(P.money(total));
    }

    $('#retBody').on('input', '.r-qty', recalc);
    $('#fGrn').on('change', function () {
        var id = $(this).val();
        if (history.replaceState) { history.replaceState(null, '', 'return_form.php?k=' + k + (id ? '&grn_id=' + id : '')); }
        loadGrn(id);
    });

    $('#retForm').on('submit', function (e) {
        e.preventDefault();
        if ($('#retBody .is-invalid').length) { P.error('You are returning more than you can. Check the boxes marked in red.'); return; }
        if (!$('#fReason').val().trim()) { P.error('Please write why you are returning the goods.'); return; }
        var n = $('#retBody .r-qty').filter(function () { return Number(this.value) > 0; }).length;
        if (!n) { P.error('Enter how much to return for at least one item.'); return; }
        var data = $(this).serialize() + '&action=save&projectid=' + encodeURIComponent($page.data('projectid'));
        P.confirm('Return goods to ' + grn.vendor_name + '?', n + ' item(s), value Rs ' + $('#sTotal').text() +
            '. It will be taken out of stock at ' + grn.location + '.', 'Save return', { icon: 'warning' }).then(function () {
            var $b = $('#btnSave').prop('disabled', true);
            P.post(AJAX, data).then(function (res) {
                Swal.fire({ icon: 'success', title: res.message, timer: 1500, showConfirmButton: false })
                    .then(function () { window.location.href = 'return_view.php?k=' + k + '&id=' + res.data.return_id; });
            }, function (msg) { P.error(msg); $b.prop('disabled', false); });
        });
    });

    loadList(Number($page.data('grn-id')) || 0);
})(jQuery, window.Proc);
</script>
