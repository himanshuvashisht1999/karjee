<?php
include('../header.php');
include_once('functions/proc_functions.php');
$wantLoc = (int) ($_GET['loc'] ?? 0);   // from the Stock page "Give" button
$wantItem = (int) ($_GET['item'] ?? 0);
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">
<style>
    .add-row { display: grid; grid-template-columns: 220px minmax(260px, 1fr) 170px minmax(160px, 260px) auto; gap: 10px; align-items: end; }
    .add-row label { font-size: 13px; margin-bottom: 4px; }
    .add-row .unit-wrap { display: flex; align-items: center; gap: 6px; }
    .add-row .unit-wrap .form-control { text-align: right; }
    .add-row .unit { font-weight: 600; color: #374151; min-width: 34px; }
    .add-row .btn-add { height: 38px; padding: 0 18px; }
    .add-hint { margin-top: 6px; font-size: 13px; color: #374151; min-height: 18px; }
    .add-hint .bad { color: #b71c1c; font-weight: 600; }
    .add-row .select2-container { width: 100% !important; }
    .select2-container--default .select2-selection--single { height: 38px; }
    .select2-container--default .select2-selection--single .select2-selection__rendered { line-height: 36px; }
    .select2-container--default .select2-selection--single .select2-selection__arrow { height: 36px; }
    #giveTable td { vertical-align: middle !important; }
    #giveTable td.sr { width: 48px; text-align: center; color: #4b5563; font-weight: 600; }
    #giveTable .q { width: 110px; height: 32px; }
    #giveTable tr.flash td { animation: flashRow 1.2s ease; }
    @keyframes flashRow { from { background: #e8f5e9; } to { background: transparent; } }
    @media (max-width: 1100px) { .add-row { grid-template-columns: 1fr 1fr; } }
</style>

<div class="proc-page" id="issFormPage" data-loc="<?php echo $wantLoc; ?>" data-item="<?php echo $wantItem; ?>" data-projectid="<?php echo proc_h($projectid); ?>">

    <div class="proc-head">
        <div>
            <a class="proc-back" href="issue_list.php?k=<?php echo urlencode($key); ?>" title="Back to Stock Issued to Staff"><i class="fa fa-arrow-left"></i> Back</a>
            <h4>Issue stock to staff</h4>
            <div class="sub">For fertilizer, panni, trays and other items. Seeds are issued from <b>Issue Seeds for Sowing</b>.</div>
        </div>
    </div>

    <form id="issForm" autocomplete="off" novalidate>
        <div class="proc-card mb-3 proc-modal">
            <div class="p-3">
                <div class="form-row">
                    <div class="form-group col-md-2">
                        <label for="fDate">Date <span class="req">*</span></label>
                        <input type="date" class="form-control" id="fDate" name="issue_date" required>
                    </div>
                    <div class="form-group col-md-3">
                        <label for="fEmp">Issue to (staff) <span class="req">*</span></label>
                        <select class="form-control" id="fEmp" name="employee_id" required></select>
                    </div>
                    <div class="form-group col-md-2">
                        <label for="fTo" title="Where the items are taken to and used">Used at (location) <span class="req">*</span></label>
                        <select class="form-control" id="fTo" name="to_location_id" required></select>
                    </div>
                    <div class="form-group col-md-2">
                        <label for="fPurpose">Used for <span class="req">*</span></label>
                        <select class="form-control" id="fPurpose" name="purpose" required></select>
                    </div>
                    <div class="form-group col-md-2">
                        <label for="fBatch">Batch (if for one)</label>
                        <input type="text" class="form-control text-uppercase" id="fBatch" name="stockorder_no" maxlength="50" placeholder="e.g. KFP3738">
                    </div>
                    <div class="form-group col-md-1">
                        <label for="fRemarks">Note</label>
                        <input type="text" class="form-control" id="fRemarks" name="remarks">
                    </div>
                </div>
            </div>
        </div>

        <div class="proc-card mb-3 proc-modal">
            <div class="proc-card-title">Add an item</div>
            <div class="p-3">
                <div class="add-row">
                    <div>
                        <label for="aLoc">From store</label>
                        <select class="form-control" id="aLoc"></select>
                    </div>
                    <div>
                        <label for="aItem">Item</label>
                        <select class="form-control" id="aItem"></select>
                    </div>
                    <div>
                        <label for="aQty">Issue qty</label>
                        <div class="unit-wrap"><input type="number" class="form-control" id="aQty" min="0" step="any"><span class="unit" id="aUnit"></span></div>
                    </div>
                    <div>
                        <label for="aNote">Note</label>
                        <input type="text" class="form-control" id="aNote" maxlength="300">
                    </div>
                    <div>
                        <button type="button" class="btn btn-proc btn-add" id="btnAdd"><i class="fa fa-plus"></i> Add</button>
                    </div>
                </div>
                <div class="add-hint" id="addHint">Choose the store first.</div>
            </div>
        </div>

        <div class="proc-card mb-3">
            <div class="proc-toolbar">
                <strong>Items to issue</strong>
                <span class="muted" id="listHint">Nothing added yet.</span>
            </div>
            <div class="table-responsive">
                <table class="table proc-table mb-0" id="giveTable">
                    <thead><tr><th class="text-center">Sr.</th><th>From store</th><th>Item</th><th class="num">Stock available</th><th class="num">Issue qty</th><th>Unit</th><th>Note</th><th class="row-actions">Action</th></tr></thead>
                    <tbody id="giveBody"><tr class="empty"><td colspan="8" class="proc-empty">Add items above. They show here.</td></tr></tbody>
                </table>
            </div>
        </div>

        <div class="proc-savebar">
            <span class="savebar-info" id="saveInfo"></span>
            <a class="btn btn-light btn-sm" href="issue_list.php?k=<?php echo urlencode($key); ?>">Cancel</a>
            <button type="submit" class="btn btn-proc btn-sm" id="btnSave"><i class="fa fa-save"></i> Save and take out of stock</button>
        </div>
    </form>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script src="<?php echo proc_asset('js/issue_form.js'); ?>"></script>
