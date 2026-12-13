<?php
/*
 * Customer Ledger & customer advance (krf_customer_ledger/index.php).
 * List of customers with their balance; open one to see its ledger (opening + bills Dr - money received Cr),
 * receive an advance for the customer (not for one order), use it on any order, or send an order's unused
 * advance back. Rules: functions/customer_advance_functions.php.
 */
include('../header.php');
$clv = function (string $rel): string {
    $full = dirname(__DIR__) . '/' . $rel;
    return '../' . $rel . '?v=' . (is_file($full) ? filemtime($full) : time());
};
$qs = htmlspecialchars($_SERVER['QUERY_STRING'] ?? '');
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($clv('css/karjee_pages.css')); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars($clv('krf_customer_ledger/css/customer_ledger.css')); ?>">

<div class="proc-page" id="clPage" data-role="<?php echo (int)$loginroleid; ?>">

    <div class="proc-head">
        <div>
            <h4>Customer Ledger</h4>
            <div class="sub">Each customer's bills (Dr), money received (Cr) and balance. Receive an advance once and use it on any order.</div>
        </div>
        <div class="head-actions">
            <a class="btn btn-light btn-sm" href="client_missing.php?<?php echo $qs; ?>" title="Payments saved without a customer id"><i class="fa fa-user-times"></i> Payments with no customer</a>
        </div>
    </div>

    <!-- ===================== All customers ===================== -->
    <div id="clList">
        <div class="proc-tiles cl-tiles">
            <div class="proc-tile cl-t1"><span class="tile-ic"><i class="fa fa-users"></i></span><div class="lbl">Customers</div><div class="val" id="tCust">0</div></div>
            <div class="proc-tile cl-t2"><span class="tile-ic"><i class="fa fa-arrow-up"></i></span><div class="lbl">Customers owe us<div class="cl-tsub">Dr balance</div></div><div class="val" id="tDr">0</div></div>
            <div class="proc-tile cl-t3"><span class="tile-ic"><i class="fa fa-arrow-down"></i></span><div class="lbl">We hold for customers<div class="cl-tsub">Cr balance</div></div><div class="val" id="tCr">0</div></div>
            <div class="proc-tile cl-t4"><span class="tile-ic"><i class="fa fa-inr"></i></span><div class="lbl">Customer advance not used<div class="cl-tsub">not on any order yet</div></div><div class="val" id="tAdv">0</div></div>
        </div>
        <div class="proc-card">
            <div class="pf-bar">
                <div class="pf-field pf-grow">
                    <label for="lSearch">Search</label>
                    <input type="search" class="form-control" id="lSearch" placeholder="Customer name, phone, id or district">
                </div>
                <div class="pf-field">
                    <label for="lShow">Show</label>
                    <select class="form-control" id="lShow">
                        <option value="">All customers</option>
                        <option value="dr">Customer owes us (Dr)</option>
                        <option value="cr">We hold money (Cr)</option>
                        <option value="adv">Has unused advance</option>
                        <option value="pend">Waiting verification</option>
                    </select>
                </div>
                <div class="pf-actions">
                    <button type="button" class="btn btn-proc btn-sm" id="btnNewReceive"><i class="fa fa-plus"></i> Receive Advance</button>
                    <button type="button" class="btn btn-light btn-sm" id="lExport" title="Download as Excel (CSV)"><i class="fa fa-file-excel-o"></i> Excel</button>
                    <button type="button" class="btn btn-light btn-sm" id="lReload" title="Refresh"><i class="fa fa-refresh"></i></button>
                </div>
            </div>
            <div class="pf-summary"><span id="lCount">Loading&hellip;</span></div>
            <div class="proc-table-wrap">
                <table class="table proc-table cl-table">
                    <thead><tr>
                        <th class="cl-sr">#</th><th>Customer</th><th>Phone</th><th>District</th>
                        <th class="num">Opening</th><th class="num">Bills (Dr)</th><th class="num">Received (Cr)</th>
                        <th class="num">Balance</th><th class="num">Advance not used</th><th class="num">Waiting verification</th><th>Last entry</th>
                    </tr></thead>
                    <tbody id="lBody"><tr><td colspan="11" class="proc-empty">Loading&hellip;</td></tr></tbody>
                </table>
            </div>
            <div class="cl-note">
                <b>Dr</b> = customer owes us. <b>Cr</b> = we hold the customer's money (advance).
                Only verified money is counted; "Waiting verification" is money entered but not verified yet.
                Click a customer to open the ledger.
            </div>
        </div>
    </div>

    <!-- ===================== One customer ===================== -->
    <div id="clCust" style="display:none;">
        <div class="proc-card cl-custbar">
            <div class="pf-bar">
                <div class="pf-actions" style="margin-left:0;">
                    <button type="button" class="btn btn-light btn-sm" id="cBack"><i class="fa fa-arrow-left"></i> All customers</button>
                </div>
                <div class="pf-field cl-cust-field">
                    <label for="cClient">Customer</label>
                    <select class="form-control" id="cClient"></select>
                </div>
                <div class="pf-actions">
                    <button type="button" class="btn btn-proc btn-sm" id="cReceive"><i class="fa fa-plus"></i> Receive Advance</button>
                    <button type="button" class="btn btn-light btn-sm" id="cOpening" style="display:none;"><i class="fa fa-pencil"></i> Opening Balance</button>
                </div>
            </div>
            <div class="cl-cinfo" id="cInfo"></div>
        </div>

        <div class="proc-tiles cl-tiles">
            <div class="proc-tile cl-t2"><span class="tile-ic"><i class="fa fa-balance-scale"></i></span><div class="lbl">Balance today<div class="cl-tsub" id="cBalSub">&nbsp;</div></div><div class="val" id="cBal">0</div></div>
            <div class="proc-tile cl-t4"><span class="tile-ic"><i class="fa fa-inr"></i></span><div class="lbl">Customer advance not used<div class="cl-tsub">can be used on any order</div></div><div class="val" id="cAdv">0</div></div>
            <div class="proc-tile cl-t5"><span class="tile-ic"><i class="fa fa-clock-o"></i></span><div class="lbl">Waiting verification<div class="cl-tsub">not counted yet</div></div><div class="val" id="cPend">0</div></div>
            <div class="proc-tile cl-t1"><span class="tile-ic"><i class="fa fa-file-text-o"></i></span><div class="lbl">Open orders</div><div class="val" id="cOrd">0</div></div>
        </div>

        <div class="proc-card">
            <div class="proc-card-title cl-sec">Orders <span class="cl-sec-sub">Use the customer advance on an order, or send an order's unused advance back to the customer advance.</span></div>
            <div class="proc-table-wrap">
                <table class="table proc-table cl-table">
                    <thead><tr>
                        <th>Order</th><th>Date</th><th>Status</th><th class="num">Paid on order</th><th class="num">Billed</th>
                        <th class="num">Still to bill</th><th class="num">Free on order</th><th class="num">Still needed</th><th></th>
                    </tr></thead>
                    <tbody id="cOrders"></tbody>
                </table>
            </div>
            <div class="cl-note"><b>Free on order</b> = verified money on the order not used by its bills. <b>Still needed</b> = saved bills + still to bill - all money on the order.</div>
        </div>

        <div class="proc-card">
            <div class="proc-card-title cl-sec">Customer advance entries <span class="cl-sec-sub">Money received for the customer and its use on orders.</span></div>
            <div class="proc-table-wrap">
                <table class="table proc-table cl-table">
                    <thead><tr><th>Date</th><th>Entry</th><th>Mode / Ref</th><th class="num">In</th><th class="num">Out</th><th>Status</th><th>Remarks</th><th></th></tr></thead>
                    <tbody id="cWallet"></tbody>
                </table>
            </div>
        </div>

        <div class="proc-card">
            <div class="pf-bar">
                <div class="proc-card-title cl-sec" style="flex:1 1 auto;">Ledger</div>
                <div class="pf-field pf-date"><label for="cFrom">From</label><input type="date" class="form-control" id="cFrom"></div>
                <div class="pf-field pf-date"><label for="cTo">To</label><input type="date" class="form-control" id="cTo"></div>
                <div class="pf-actions">
                    <button type="button" class="btn btn-light btn-sm" id="cShow"><i class="fa fa-search"></i> Show</button>
                    <button type="button" class="btn btn-light btn-sm" id="cPrint"><i class="fa fa-print"></i> Print</button>
                    <button type="button" class="btn btn-light btn-sm" id="cExport"><i class="fa fa-file-excel-o"></i> Excel</button>
                </div>
            </div>
            <div id="cLedgerPrint">
                <div class="cl-print-head" id="cPrintHead"></div>
                <div class="proc-table-wrap">
                    <table class="table proc-table cl-table cl-ledger">
                        <thead><tr><th>Date</th><th>Entry</th><th>Bill / Ref no.</th><th>Order</th><th>Details</th><th class="num">Debit (Dr)</th><th class="num">Credit (Cr)</th><th class="num">Balance</th></tr></thead>
                        <tbody id="cLedger"></tbody>
                        <tfoot id="cLedgerFoot"></tfoot>
                    </table>
                </div>
            </div>
            <div class="cl-note">Debit = bills and money paid back. Credit = verified money received and discounts. Money moved between orders or to/from the customer advance is not shown here: it stays the customer's money.</div>
        </div>
    </div>
</div>

<!-- Receive advance: same layout and rules as Payment Receive Receipt (krf-orderandsales/paymentadvicemanual.php) -->
<div class="modal fade" id="mReceive" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog modal-xl" role="document"><div class="modal-content clr-modal">
    <div class="clr-head">
      <h4><i class="fa fa-receipt mr-2 text-warning"></i>Receive Customer Advance</h4>
      <p>Money for the customer (not for one order). It can be used on any of the customer's orders.</p>
      <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">&times;</button>
    </div>
    <form id="fReceive" autocomplete="off" enctype="multipart/form-data">
    <div class="modal-body clr-body">
      <div class="row">
        <!-- Left: client, purpose, source -->
        <div class="col-lg-6 col-md-12">
          <div class="form-section">
            <div class="section-header"><div class="section-icon"><i class="fa fa-user"></i></div><div class="section-title">Client Information</div></div>
            <label class="form-label" for="rClient">Client (name, mobile number or id) <span class="text-danger">*</span></label>
            <select class="form-control" id="rClient" name="clientid"></select>
            <div class="clr-cinfo" id="rClientInfo"></div>
          </div>

          <div class="form-section">
            <div class="section-header"><div class="section-icon"><i class="fa fa-bullseye"></i></div><div class="section-title">Payment Purpose</div></div>
            <div class="custom-radio-group clr-purpose">
              <input type="radio" id="rPurpose" class="radio-check" checked disabled>
              <label for="rPurpose" class="radio-label"><i class="fa fa-wallet"></i><span>Customer Advance (any order)</span></label>
            </div>
          </div>

          <div class="form-section">
            <div class="section-header"><div class="section-icon"><i class="fa fa-wallet"></i></div><div class="section-title">Source of Payment</div></div>
            <div class="custom-radio-group mb-2">
              <input type="radio" id="rSrcCash" name="mode" class="radio-check" value="cash" checked>
              <label for="rSrcCash" class="radio-label"><i class="fa fa-money"></i><span>Cash</span></label>
              <input type="radio" id="rSrcCheque" name="mode" class="radio-check" value="cheque">
              <label for="rSrcCheque" class="radio-label"><i class="fa fa-credit-card"></i><span>Cheque</span></label>
              <input type="radio" id="rSrcUpi" name="mode" class="radio-check" value="upi">
              <label for="rSrcUpi" class="radio-label"><i class="fa fa-mobile"></i><span>UPI / Bank</span></label>
            </div>
            <div class="row clr-cash">
              <div class="col-md-6 mb-1">
                <label class="form-label" for="rRecBy">Received By <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="rRecBy" name="receivedby" placeholder="Person Name" maxlength="200">
              </div>
              <div class="col-md-6 mb-1">
                <label class="form-label" for="rLoc">Location <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="rLoc" name="location" placeholder="Place of receipt" maxlength="200">
              </div>
            </div>
          </div>
        </div>

        <!-- Right: amount, date, UTR, bank, remarks, proof -->
        <div class="col-lg-6 col-md-12">
          <div class="form-section">
            <div class="section-header"><div class="section-icon"><i class="fa fa-inr"></i></div><div class="section-title">Payment &amp; Attachment Details</div></div>
            <div class="row">
              <div class="col-6 mb-2">
                <label class="form-label" for="rAmount">Advance Amount <span class="text-danger">*</span></label>
                <div class="input-group"><div class="input-group-prepend"><span class="input-group-text">₹</span></div>
                  <input type="number" class="form-control clr-amt" id="rAmount" name="amount" min="1" step="0.01" placeholder="0.00"></div>
              </div>
              <div class="col-6 mb-2">
                <label class="form-label" for="rDate">Payment Date <span class="text-danger">*</span></label>
                <input type="date" class="form-control" id="rDate" name="date">
              </div>
              <div class="col-6 mb-2 clr-bank d-none">
                <label class="form-label" for="rUtr"><span id="rUtrLbl">UTR / Transaction No</span> <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="rUtr" name="utr" maxlength="45" placeholder="UTR / Ref Number">
              </div>
              <div class="col-6 mb-2 clr-bank d-none" id="rBankWrap">
                <label class="form-label" for="rBank">Deposited To Bank Account <span class="text-danger">*</span></label>
                <select class="form-control" id="rBank" name="bankid"><option value="">Select Bank</option></select>
              </div>
              <div class="col-12 mb-2">
                <label class="form-label" for="rRemarks">Remarks</label>
                <textarea class="form-control" id="rRemarks" name="remarks" rows="2" maxlength="300" placeholder="e.g. advance for 5 varieties"></textarea>
              </div>
              <div class="col-12">
                <div class="attachment-upload-box">
                  <div class="d-flex align-items-center justify-content-between mb-1">
                    <label class="form-label mb-0" for="rFile"><i class="fa fa-paperclip mr-1"></i> Proof of Payment <span class="text-danger">*</span></label>
                    <span class="clr-filetypes">JPG, PNG, PDF</span>
                  </div>
                  <input type="file" class="form-control-file" id="rFile" name="receipt" accept="image/*,.pdf">
                  <div class="clr-scanhint"><i class="fa fa-magic mr-1"></i>UPI / Bank: the slip is scanned and UTR, amount and date are filled in.</div>
                  <div class="clr-preview mt-2 d-none" id="rPreview"></div>
                </div>
              </div>
            </div>
          </div>
          <div class="clr-hint"><i class="fa fa-info-circle mr-1"></i>It can be used on the customer's orders after Accounts verify it (Order Payment Verification).</div>
        </div>
      </div>
    </div>
    <div class="modal-footer clr-foot">
      <button type="button" class="btn btn-secondary" data-dismiss="modal"><i class="fa fa-times mr-1"></i> Close</button>
      <button type="submit" class="btn btn-primary px-4" id="rSave"><i class="fa fa-check-circle mr-1"></i> Save Payment Info</button>
    </div>
    </form>
  </div></div>
</div>

<!-- Use advance on an order / send back -->
<div class="modal fade proc-modal" id="mMove" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog" role="document"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title" id="mvTitle"></h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
    <div class="modal-body">
      <div class="cl-mv-info" id="mvInfo"></div>
      <div class="form-group"><label for="mvAmount">Amount (₹)</label><input type="number" class="form-control" id="mvAmount" min="0.01" step="0.01"></div>
      <div class="form-group"><label for="mvRemark">Remark (optional)</label><input type="text" class="form-control" id="mvRemark" maxlength="200"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-dismiss="modal">Close</button><button type="button" class="btn btn-proc" id="mvSave">Save</button></div>
  </div></div>
</div>

<!-- Opening balance -->
<div class="modal fade proc-modal" id="mOpening" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog" role="document"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Opening Balance</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
    <div class="modal-body">
      <div class="row">
        <div class="form-group col-6"><label for="oAmount">Amount (₹)</label><input type="number" class="form-control" id="oAmount" min="0" step="0.01"></div>
        <div class="form-group col-6"><label for="oType">Type</label>
          <select class="form-control" id="oType"><option value="Dr">Dr - customer owed us</option><option value="Cr">Cr - we held customer's money</option></select></div>
      </div>
      <div class="form-group"><label for="oDate">As on date</label><input type="date" class="form-control" id="oDate"></div>
      <div class="form-group"><label for="oRemarks">Remarks</label><input type="text" class="form-control" id="oRemarks" maxlength="300"></div>
      <div class="hint">Shown only in the ledger (old balance from before the software). It is not money that can be used on a bill. Amount 0 removes it.</div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-dismiss="modal">Close</button><button type="button" class="btn btn-proc" id="oSave">Save</button></div>
  </div></div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo htmlspecialchars($clv('krf-orderandsales/js/receipt_scanner.js')); ?>"></script>
<script src="<?php echo htmlspecialchars($clv('krf_customer_ledger/js/customer_ledger.js')); ?>"></script>
