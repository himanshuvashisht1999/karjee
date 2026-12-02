<?php
include('../header.php');
include_once('functions/proc_functions.php');
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">
<style>
    .view-switch { display: inline-flex; border: 1px solid var(--pc-border-2); border-radius: 8px; overflow: hidden; background: #fff; }
    .view-switch .btn { border: 0; border-radius: 0 !important; padding: 7px 14px; font-size: 13.5px; }
    .view-switch .btn + .btn { border-left: 1px solid var(--pc-border-2); }
    .view-switch .btn.active { background: linear-gradient(135deg, #388e3c, #1b5e20) !important; color: #fff !important; }
    .view-switch .btn:not(.active) { background: #fff !important; color: #111827 !important; }
    .sel-bar { display: none; align-items: center; gap: 8px; flex-wrap: wrap; }
    .sel-bar.show { display: flex; }
    .sel-bar #bHsn { width: 340px; max-width: 100%; }
    .hsn-chip { font-family: var(--bs-font-monospace, monospace); font-weight: 700; color: #111827; }
    .hsn-desc { color: #374151; font-size: 12.5px; margin-left: 6px; }
    .no-hsn { color: #b45309; font-weight: 600; }
    .old-code { color: #6b7280; font-size: 12px; margin-left: 6px; }
    .type-seed { color: #1b5e20; font-weight: 700; }
    .gst-pill { display: inline-block; min-width: 46px; text-align: center; padding: 1px 8px; border-radius: 999px; background: #e8f5e9; color: #1b5e20; font-weight: 700; }
    .company-line { font-size: 12.5px; color: #374151; }
    .company-line b { color: #111827; }
</style>

<div class="proc-page" id="hsnPage">

    <div class="proc-head">
        <div>
            <h4>HSN Master</h4>
            <div class="sub">HSN codes with their GST rate, like stock groups in Tally. Put many items and seeds in an HSN at once; change the rate once and all of them follow.</div>
        </div>
        <div class="head-actions">
            <span class="company-line mr-2" id="companyLine"></span>
            <button type="button" class="btn btn-light btn-sm" id="btnCompany"><i class="fa fa-building-o"></i> Our GST details</button>
            <button type="button" class="btn btn-proc btn-sm" id="btnAdd"><i class="fa fa-plus"></i> Add HSN</button>
        </div>
    </div>

    <div class="proc-tiles">
        <div class="proc-tile clickable" id="tileHsn" role="button" tabindex="0"><div class="lbl">HSN codes in use</div><div class="val" id="tHsn">0</div></div>
        <div class="proc-tile green clickable" id="tileWith" role="button" tabindex="0"><div class="lbl">Items &amp; seeds with HSN</div><div class="val" id="tWith">0</div></div>
        <div class="proc-tile red clickable" id="tileWithout" role="button" tabindex="0"><div class="lbl">Items without HSN</div><div class="val" id="tNoItem">0</div></div>
        <div class="proc-tile red clickable" id="tileSeedWithout" role="button" tabindex="0"><div class="lbl">Seeds without HSN</div><div class="val" id="tNoSeed">0</div></div>
    </div>

    <div class="mb-2">
        <div class="view-switch" role="group" aria-label="View">
            <button type="button" class="btn active" data-view="hsn"><i class="fa fa-list"></i> HSN codes</button>
            <button type="button" class="btn" data-view="items"><i class="fa fa-cubes"></i> Items &amp; seeds</button>
        </div>
    </div>

    <!-- HSN codes -->
    <div class="proc-card" id="viewHsn">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="hSearch">Search</label>
                <input type="search" class="form-control" id="hSearch" placeholder="HSN code or description">
            </div>
            <div class="pf-field">
                <label for="hRate">GST rate</label>
                <select class="form-control" id="hRate"><option value="">All rates</option></select>
            </div>
            <div class="pf-field">
                <label for="hStatus">Status</label>
                <select class="form-control" id="hStatus" data-default="Active">
                    <option value="">All</option>
                    <option value="Active" selected>In use</option>
                    <option value="Inactive">Not in use</option>
                </select>
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" data-clear-filters>Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExportHsn" title="Download this list as an Excel file"><i class="fa fa-file-excel-o"></i> Excel</button>
            </div>
        </div>
        <div class="pf-summary"><span id="hCount">Loading&hellip;</span></div>
        <div class="proc-table-wrap">
            <table class="table proc-table">
                <thead>
                    <tr>
                        <th>HSN code</th><th>Description</th><th class="num">GST %</th>
                        <th class="num">Items</th><th class="num">Seeds</th><th>Status</th><th class="row-actions">Action</th>
                    </tr>
                </thead>
                <tbody id="hsnBody"><tr><td colspan="7" class="proc-empty">Loading&hellip;</td></tr></tbody>
            </table>
        </div>
    </div>

    <!-- Items & seeds -->
    <div class="proc-card" id="viewItems" style="display:none">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="iSearch">Search</label>
                <input type="search" class="form-control" id="iSearch" placeholder="Item or seed name, code">
            </div>
            <div class="pf-field">
                <label for="iType">Type</label>
                <select class="form-control" id="iType">
                    <option value="">Items and seeds</option>
                    <option value="Item">Items only</option>
                    <option value="Seed">Seeds only</option>
                </select>
            </div>
            <div class="pf-field">
                <label for="iCat">Category</label>
                <select class="form-control" id="iCat"><option value="">All categories</option></select>
            </div>
            <div class="pf-field">
                <label for="iHsn">HSN</label>
                <select class="form-control" id="iHsn"><option value="">Any</option><option value="none">No HSN yet</option></select>
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" data-clear-filters>Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExportItems" title="Download this list as an Excel file"><i class="fa fa-file-excel-o"></i> Excel</button>
            </div>
        </div>
        <div class="pf-summary"><span id="iCount">Loading&hellip;</span> <span class="muted">· Tick items and seeds, then choose an HSN below and click "Set HSN".</span></div>
        <div class="proc-table-wrap">
            <table class="table proc-table sticky-first">
                <thead>
                    <tr>
                        <th style="width:40px"><input type="checkbox" id="chkAll" title="Tick all shown" aria-label="Tick all shown"></th>
                        <th>Item / seed</th><th>Type</th><th>Category</th>
                        <th>HSN</th><th class="num">GST %</th><th class="row-actions">Action</th>
                    </tr>
                </thead>
                <tbody id="itemBody"><tr><td colspan="7" class="proc-empty">Loading&hellip;</td></tr></tbody>
            </table>
        </div>
    </div>

    <div class="proc-savebar sel-bar mt-3" id="selBar">
        <span class="savebar-info" id="selText"></span>
        <select class="form-control form-control-sm" id="bHsn" aria-label="HSN to set"></select>
        <button type="button" class="btn btn-proc btn-sm" id="btnSet"><i class="fa fa-check"></i> Set HSN</button>
        <button type="button" class="btn btn-light btn-sm" id="btnRemove" title="Take the ticked items out of their HSN">Remove HSN</button>
        <button type="button" class="btn btn-light btn-sm" id="btnClearSel">Clear selection</button>
    </div>
</div>

<!-- Add / edit HSN -->
<div class="modal fade proc-modal" id="hsnModal" tabindex="-1" role="dialog" aria-labelledby="hsnModalTitle">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form id="hsnForm" autocomplete="off" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="hsnModalTitle">Add HSN</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="hsn_id" id="hId" value="0">
                    <div class="form-row">
                        <div class="form-group col-6">
                            <label for="hCode">HSN code <span class="req">*</span></label>
                            <input type="text" class="form-control" id="hCode" name="hsn_code" maxlength="8" inputmode="numeric" required placeholder="e.g. 12099190">
                            <div class="hint">4, 6 or 8 digits</div>
                        </div>
                        <div class="form-group col-6">
                            <label for="hGst">GST rate <span class="req">*</span></label>
                            <select class="form-control" id="hGst" name="gst_rate" required></select>
                        </div>
                        <div class="form-group col-12">
                            <label for="hDesc">Description <span class="req">*</span></label>
                            <input type="text" class="form-control" id="hDesc" name="description" maxlength="255" required placeholder="e.g. Seeds for sowing">
                        </div>
                    </div>
                    <div class="hint" id="hEditNote" style="display:none"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light btn-sm" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-proc btn-sm" id="btnSaveHsn"><i class="fa fa-save"></i> Save HSN</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Our GST details -->
<div class="modal fade proc-modal" id="companyModal" tabindex="-1" role="dialog" aria-labelledby="companyModalTitle">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form id="companyForm" autocomplete="off" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="companyModalTitle">Our GST details</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label for="cGstin">Our GSTIN</label>
                        <input type="text" class="form-control text-uppercase" id="cGstin" name="company_gstin" maxlength="15" placeholder="e.g. 22AAAAA0000A1Z5">
                        <div class="hint" id="cGstinHint">The state is taken from the first two digits.</div>
                    </div>
                    <div class="form-group">
                        <label for="cState">Our state <span class="req">*</span></label>
                        <select class="form-control" id="cState" name="company_state_code" required></select>
                        <div class="hint">A vendor in this state is charged CGST + SGST; a vendor in another state is charged IGST.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light btn-sm" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-proc btn-sm" id="btnSaveCompany"><i class="fa fa-save"></i> Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script src="<?php echo proc_asset('js/hsn_master.js'); ?>"></script>
