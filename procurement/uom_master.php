<?php
include('../header.php');
include_once('functions/proc_functions.php');
$uomTypes = ['QUANTITY' => 'Quantity (count)', 'WEIGHT' => 'Weight', 'VOLUME' => 'Volume', 'LENGTH' => 'Length',
    'AREA' => 'Area', 'TIME' => 'Time', 'OTHER' => 'Other'];
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">

<div class="proc-page" id="uomPage">

    <div class="proc-head">
        <div>
            <h4>Units</h4>
            <div class="sub">Units you count and buy in, like KG, PKT (packet) or BAG.</div>
        </div>
        <div class="head-actions">
            <button type="button" class="btn btn-proc btn-sm" id="btnAdd"><i class="fa fa-plus"></i> Add unit</button>
        </div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Unit code or name">
            </div>
            <div class="pf-field">
                <label for="fType">Type</label>
                <select class="form-control" id="fType">
                    <option value="">All types</option>
                    <?php foreach ($uomTypes as $k => $v): ?>
                        <option value="<?php echo proc_h($k); ?>"><?php echo proc_h($v); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="pf-field">
                <label for="fStatus">Status</label>
                <select class="form-control" id="fStatus" data-default="Active">
                    <option value="">All</option>
                    <option value="Active" selected>In use</option>
                    <option value="Inactive">Not in use</option>
                </select>
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" data-clear-filters>Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport" title="Download this list as an Excel file"><i class="fa fa-file-excel-o"></i> Excel</button>
            </div>
        </div>
        <div class="pf-summary"><span id="fCount">Loading&hellip;</span></div>
        <div class="proc-table-wrap">
            <table class="table proc-table">
                <thead>
                    <tr>
                        <th>Code</th><th>Name</th><th>Short form</th><th>Type</th>
                        <th class="num">Decimal places</th><th class="num">Items using it</th><th>Status</th><th class="row-actions"></th>
                    </tr>
                </thead>
                <tbody id="listBody"><tr><td colspan="8" class="proc-empty">Loading&hellip;</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade proc-modal" id="uomModal" tabindex="-1" role="dialog" aria-labelledby="uomModalTitle">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form id="uomForm" autocomplete="off" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="uomModalTitle">Add unit</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="uom_id" id="uId" value="0">
                    <div class="form-row">
                        <div class="form-group col-6">
                            <label for="uCode">Code <span class="req">*</span></label>
                            <input type="text" class="form-control text-uppercase" id="uCode" name="uom_code" maxlength="20" required>
                            <div class="hint" id="uCodeHint">Short code, e.g. KG</div>
                        </div>
                        <div class="form-group col-6">
                            <label for="uSymbol">Short form</label>
                            <input type="text" class="form-control" id="uSymbol" name="uom_symbol" maxlength="20" placeholder="e.g. kg">
                        </div>
                        <div class="form-group col-12">
                            <label for="uName">Name <span class="req">*</span></label>
                            <input type="text" class="form-control" id="uName" name="uom_name" maxlength="100" required placeholder="e.g. Kilogram">
                        </div>
                        <div class="form-group col-7">
                            <label for="uType">Type <span class="req">*</span></label>
                            <select class="form-control" id="uType" name="uom_type" required>
                                <option value="">Select</option>
                                <?php foreach ($uomTypes as $k => $v): ?>
                                    <option value="<?php echo proc_h($k); ?>"><?php echo proc_h($v); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group col-5">
                            <label for="uDec">Decimal places</label>
                            <input type="number" class="form-control" id="uDec" name="decimal_places" min="0" max="4" value="2">
                            <div class="hint">Use 0 for things you count whole (pieces, packets)</div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light btn-sm" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-proc btn-sm" id="btnSave"><i class="fa fa-save"></i> Save unit</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script src="<?php echo proc_asset('js/uom_master.js'); ?>"></script>
