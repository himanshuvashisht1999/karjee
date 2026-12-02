<?php
include('../header.php');
include_once('functions/proc_functions.php');
$poId = (int) ($_GET['po_id'] ?? 0);
$editId = (int) ($_GET['id'] ?? 0);   // change a saved receipt
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">
<style>
    #grnTable td { padding: 6px 6px !important; vertical-align: middle !important; }
    #grnTable .form-control { height: 34px; padding: 4px 8px !important; }
    #grnTable .q { width: 95px; }
    #grnTable .t { min-width: 130px; }
    #grnTable tr.has-qty td { background: #f0fdf4; }
    #grnTable tr.done td { color: #6b7280; }
    .po-pick .select2-container { width: 100% !important; }
    #grnBody .g-acc.is-extra { border-color: #d97706; background: #fffbeb; }
    #grnTable .g-rate { width: 90px; }
    #grnTable .g-rate.changed { border-color: #d97706; background: #fffbeb; }
    .price-note { color: #b45309; font-size: 11px; font-weight: 600; white-space: nowrap; }
    .extra-note { color: #b45309; font-size: 11.5px; font-weight: 600; white-space: nowrap; }
    #grnTable .g-amt { width: 105px; }
    #grnTable .g-amt.typed { border-color: #1b5e20; background: #f0fdf4; }
    #grnTable .g-remark { min-width: 150px; }
    #grnTable .g-gst { width: 78px; padding-left: 4px !important; padding-right: 4px !important; }
    #grnTable .hsn-line { font-size: 11.5px; color: #374151; }
    #gstNote { font-weight: 600; color: #1b5e20; }
    #grnTable tfoot td { font-weight: 600; }
    #grnTable tfoot .disc-box { display: inline-flex; align-items: center; gap: 6px; }
    #grnTable tfoot #fDiscType { width: 62px; }
    #grnTable tfoot #fDiscValue { width: 100px; }
    #grnTable tfoot tr.grand td { font-size: 15px; border-top: 2px solid #1b5e20; }
</style>

<div class="proc-page" id="grnFormPage" data-po-id="<?php echo $poId; ?>" data-edit-id="<?php echo $editId; ?>" data-projectid="<?php echo proc_h($projectid); ?>">

    <div class="proc-head">
        <div>
            <a class="proc-back" href="grn_list.php?k=<?php echo urlencode($key); ?>" title="Back to Goods Received"><i class="fa fa-arrow-left"></i> Back</a>
            <h4 id="pageTitle"><?php echo $editId ? 'Change receipt' : 'Receive goods'; ?></h4>
            <div class="sub" id="pageSub"><?php echo $editId ? 'Correct what was received. Stock is updated when you save.' : 'Only the accepted quantity goes into stock.'; ?></div>
        </div>
    </div>

    <div class="proc-card mb-3 proc-modal po-pick">
        <div class="proc-card-body">
            <label for="fPo">Purchase order <span class="req">*</span></label>
            <select class="form-control" id="fPo"></select>
            <div class="hint" id="poHint"></div>
        </div>
    </div>

    <form id="grnForm" autocomplete="off" novalidate style="display:none">
        <input type="hidden" name="po_id" id="hPo">
        <input type="hidden" name="grn_id" value="<?php echo $editId; ?>">
        <div class="proc-card mb-3 proc-modal">
            <div class="proc-card-title">Delivery details</div>
            <div class="proc-card-body">
                <div class="form-row">
                    <div class="form-group col-md-2">
                        <label for="fDate">Date received <span class="req">*</span></label>
                        <input type="date" class="form-control" id="fDate" name="grn_date" required>
                    </div>
                    <div class="form-group col-md-3">
                        <label for="fLoc">Received at store <span class="req">*</span></label>
                        <select class="form-control" id="fLoc" name="location_id" required></select>
                    </div>
                    <div class="form-group col-md-2">
                        <label for="fInv">Vendor bill / challan no. <span class="req gst-req" style="display:none">*</span></label>
                        <input type="text" class="form-control" id="fInv" name="vendor_invoice_no" maxlength="60">
                    </div>
                    <div class="form-group col-md-2">
                        <label for="fInvDate">Bill date <span class="req gst-req" style="display:none">*</span></label>
                        <input type="date" class="form-control" id="fInvDate" name="vendor_invoice_date">
                    </div>
                    <div class="form-group col-md-1">
                        <label for="fVeh">Vehicle no.</label>
                        <input type="text" class="form-control text-uppercase" id="fVeh" name="vehicle_no" maxlength="30">
                    </div>
                    <div class="form-group col-md-2">
                        <label for="fTrans">Transport company</label>
                        <input type="text" class="form-control" id="fTrans" name="transporter" maxlength="150">
                    </div>
                </div>
            </div>
        </div>

        <div class="proc-card mb-3">
            <div class="proc-card-title">
                <span>Items on order <span id="poNoLabel"></span></span>
                <span>
                    <button type="button" class="btn btn-light btn-sm" id="btnAll"><i class="fa fa-check"></i> Received in full</button>
                    <button type="button" class="btn btn-light btn-sm" id="btnClear">Clear</button>
                </span>
            </div>
            <div class="table-responsive">
                <table class="table proc-table mb-0" id="grnTable">
                    <thead>
                        <tr>
                            <th>Item</th><th>Unit</th><th class="num">Ordered</th><th class="num">Received before</th><th class="num">Pending</th>
                            <th class="num">Received now</th><th class="num">Accepted</th><th class="num">Rejected</th>
                            <th class="t">Why rejected</th><th class="t">Batch no.</th><th>Expiry date</th><th class="num" title="Price on the vendor bill for one unit. Starts with the order price; changing it changes only this receipt, not the order.">Price (&#8377;)</th><th class="num" title="Amount for the accepted quantity, before GST. Type the price, or type the amount from the bill and the price per unit is worked out.">Amount (&#8377;)</th><th class="num" title="GST rate on the bill. Starts with the order's rate (or the item's HSN rate).">GST %</th><th class="t">Remark</th>
                        </tr>
                    </thead>
                    <tbody id="grnBody"></tbody>
                    <tfoot>
                        <tr><td colspan="12" class="text-right">Subtotal (accepted goods, before GST)</td>
                            <td class="num" id="sSub">0.00</td><td colspan="2"></td></tr>
                        <tr><td colspan="12" class="text-right">
                                <span class="disc-box">
                                    <label for="fDiscValue" class="mb-0">Discount on whole receipt</label>
                                    <select class="form-control" id="fDiscType" name="disc_type" title="Percent of the subtotal, or an amount in rupees">
                                        <option value="PCT">%</option><option value="AMT">&#8377;</option>
                                    </select>
                                    <input type="number" class="form-control text-right" id="fDiscValue" name="disc_value" min="0" step="0.01" placeholder="0">
                                </span></td>
                            <td class="num text-danger" id="sDisc">0.00</td><td colspan="2"></td></tr>
                        <tr><td colspan="12" class="text-right">Taxable value</td><td class="num" id="sTaxable">0.00</td><td colspan="2"></td></tr>
                        <tr class="r-intra"><td colspan="12" class="text-right">CGST</td><td class="num" id="sCgst">0.00</td><td colspan="2"></td></tr>
                        <tr class="r-intra"><td colspan="12" class="text-right">SGST</td><td class="num" id="sSgst">0.00</td><td colspan="2"></td></tr>
                        <tr class="r-inter" style="display:none"><td colspan="12" class="text-right">IGST</td><td class="num" id="sIgst">0.00</td><td colspan="2"></td></tr>
                        <tr><td colspan="12" class="text-right"><label for="fRound" class="mb-0" title="Worked out to the nearest rupee. Change it to match the vendor bill.">Round off</label></td>
                            <td class="num"><input type="number" class="form-control text-right" id="fRound" name="round_off" step="0.01" min="-5" max="5" style="width:90px;margin-left:auto"></td><td colspan="2"></td></tr>
                        <tr class="grand"><td colspan="12" class="text-right font-weight-bold">Bill total</td>
                            <td class="num font-weight-bold" id="sTotal">0.00</td><td colspan="2"></td></tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <div class="proc-card mb-3 proc-modal">
            <div class="proc-card-body">
                <label for="fRemarks">Note</label>
                <textarea class="form-control" id="fRemarks" name="remarks" rows="2" placeholder="Condition of the goods, anything short or extra ..."></textarea>
            </div>
        </div>

        <div class="proc-savebar">
            <label class="mb-0 mr-auto align-items-center" id="completeBox" style="gap:6px;font-weight:600;cursor:pointer;display:none">
                <input type="checkbox" name="complete" value="1" id="fComplete">
                <span>Nothing more will come &mdash; mark this order as completed</span>
            </label>
            <a class="btn btn-light btn-sm" href="grn_list.php?k=<?php echo urlencode($key); ?>">Cancel</a>
            <button type="submit" class="btn btn-proc btn-sm" id="btnSave"><i class="fa fa-save"></i> Save and add to stock</button>
        </div>
    </form>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script src="<?php echo proc_asset('js/grn_form.js'); ?>"></script>
