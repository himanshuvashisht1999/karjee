<?php
include('../header.php');
include_once('functions/proc_functions.php');
$poId = (int) ($_GET['id'] ?? 0);
// Seed order or item order (an edited order takes its own type in the JS)
$orderType = (($_GET['type'] ?? '') === 'seed' || ($_GET['prefill'] ?? '') === 'demand') ? 'SEED' : 'ITEM';
$typeWord = $orderType === 'SEED' ? 'seed' : 'item';
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">
<style>
    #lineTable td { padding: 6px 6px !important; }
    #lineTable .form-control { height: 34px; padding: 4px 8px !important; }
    #lineTable .c-item { min-width: 280px; }
    #lineTable .c-unit { width: 110px; }
    #lineTable .c-num { width: 100px; }
    #lineTable .c-pct { width: 80px; }
    #lineTable .it-gst { min-width: 78px; padding-left: 4px !important; padding-right: 4px !important; }
    #vendorHint.gst-note { color: #1b5e20; font-weight: 600; }
    #lineTable .c-amt { width: 115px; text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    #lineTable .item-meta { font-size: 12px; color: #4b5563; margin-top: 2px; }
    .po-totals { width: 100%; }
    .po-totals td { padding: 6px 4px !important; border: 0 !important; font-size: 14px !important; color: #111827; }
    .po-totals .grand td { font-size: 17px !important; font-weight: 700; border-top: 2px solid #111827 !important; padding-top: 10px !important; }
</style>

<div class="proc-page" id="poFormPage" data-po-id="<?php echo $poId; ?>" data-projectid="<?php echo proc_h($projectid); ?>">

    <div class="proc-head">
        <div>
            <a class="proc-back" href="po_list.php?k=<?php echo urlencode($key); ?>" title="Back to Purchase Orders"><i class="fa fa-arrow-left"></i> Back</a>
            <h4 id="pageTitle"><?php echo $poId ? 'Edit order' : 'New ' . $typeWord . ' order'; ?></h4>
            <div class="sub" id="pageSub">Choose the vendor and add the items. Save as draft to finish later, or save and approve to send it.</div>
        </div>
    </div>

    <form id="poForm" autocomplete="off" novalidate>
        <input type="hidden" name="po_id" value="<?php echo $poId; ?>">
        <input type="hidden" name="order_type" id="fOrderType" value="<?php echo $orderType; ?>">

        <div class="proc-card mb-3 proc-modal">
            <div class="proc-card-title">1. Vendor and delivery</div>
            <div class="proc-card-body">
                <div class="form-row">
                    <div class="form-group col-md-5">
                        <label for="fVendor">Vendor <span class="req">*</span></label>
                        <select class="form-control" id="fVendor" name="vendor_paytoid" required></select>
                        <div class="hint" id="vendorHint"></div>
                    </div>
                    <div class="form-group col-md-2">
                        <label for="fDate">Order date <span class="req">*</span></label>
                        <input type="date" class="form-control" id="fDate" name="po_date" required>
                    </div>
                    <div class="form-group col-md-2">
                        <label for="fExpected">Deliver by</label>
                        <input type="date" class="form-control" id="fExpected" name="expected_date">
                    </div>
                    <div class="form-group col-md-3">
                        <label for="fLocation">Deliver to store <span class="req">*</span></label>
                        <select class="form-control" id="fLocation" name="location_id" required></select>
                    </div>
                    <input type="hidden" id="fTaxType" name="tax_type" value="INTRA">
                    <div class="form-group col-md-12">
                        <label for="fPayTerms">Payment terms</label>
                        <input type="text" class="form-control" id="fPayTerms" name="payment_terms" maxlength="200" placeholder="For example: 30 days credit">
                    </div>
                </div>
            </div>
        </div>

        <div class="proc-card mb-3">
            <div class="proc-card-title">
                <span>2. Items</span>
                <button type="button" class="btn btn-light btn-sm" id="btnAddLine"><i class="fa fa-plus"></i> Add item</button>
            </div>
            <div class="table-responsive">
                <table class="table proc-table mb-0" id="lineTable">
                    <thead>
                        <tr>
                            <th style="width:36px">#</th><th class="c-item">Item</th><th class="c-unit">Unit</th>
                            <th class="c-num num">Quantity</th><th class="c-num num">Price (&#8377;)</th><th class="c-pct num">Discount %</th>
                            <th class="c-pct num" title="GST rate. Comes from the item's HSN; can be changed for this order.">GST %</th>
                            <th class="c-amt" title="Amount before GST">Amount (&#8377;)</th><th></th>
                        </tr>
                    </thead>
                    <tbody id="lineBody"></tbody>
                </table>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-7 mb-3">
                <div class="proc-card proc-modal h-100">
                    <div class="proc-card-title">3. Notes</div>
                    <div class="proc-card-body">
                        <div class="form-group">
                            <label for="fTerms">Terms for the vendor (printed on the order)</label>
                            <textarea class="form-control" id="fTerms" name="terms" rows="4"></textarea>
                        </div>
                        <div class="form-group mb-0">
                            <label for="fRemarks">Note for our team (not printed)</label>
                            <textarea class="form-control" id="fRemarks" name="remarks" rows="2"></textarea>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-5 mb-3">
                <div class="proc-card h-100">
                    <div class="proc-card-title">Total</div>
                    <div class="proc-card-body">
                        <table class="po-totals">
                            <tr><td>Items total</td><td class="text-right" id="sGross">0.00</td></tr>
                            <tr><td>Discount</td><td class="text-right" id="sDisc">0.00</td></tr>
                            <tr><td>Taxable value</td><td class="text-right" id="sTaxable">0.00</td></tr>
                            <tr class="r-intra"><td>CGST</td><td class="text-right" id="sCgst">0.00</td></tr>
                            <tr class="r-intra"><td>SGST</td><td class="text-right" id="sSgst">0.00</td></tr>
                            <tr class="r-inter" style="display:none"><td>IGST</td><td class="text-right" id="sIgst">0.00</td></tr>
                            <tr><td>Other charges <span class="muted">(transport, loading)</span></td>
                                <td class="text-right"><input type="number" class="form-control form-control-sm text-right ml-auto" style="max-width:130px" id="fOther" name="other_charges" min="0" step="0.01" value="0"></td></tr>
                            <tr><td>Rounding</td><td class="text-right" id="sRound">0.00</td></tr>
                            <tr class="grand"><td>Total to pay (&#8377;)</td><td class="text-right" id="sTotal">0.00</td></tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="proc-savebar">
            <a class="btn btn-light btn-sm" href="po_list.php?k=<?php echo urlencode($key); ?>">Cancel</a>
            <button type="submit" class="btn btn-proc btn-sm" data-approve="0" title="Saves the order as a draft and opens it. Approve it there."><i class="fa fa-save"></i> Save as draft</button>
        </div>
    </form>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script src="<?php echo proc_asset('js/po_form.js'); ?>"></script>
