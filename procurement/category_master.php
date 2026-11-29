<?php
include('../header.php');
include_once('functions/proc_functions.php');
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">

<div class="proc-page" id="catPage" data-projectid="<?php echo proc_h($projectid); ?>">

    <div class="proc-head">
        <div>
            <h4>Categories</h4>
            <div class="sub">Groups for your items, like Seeds or Fertilizer. Click a category to see its sub-categories. Plants and seeds use these too, so nothing is deleted.</div>
        </div>
        <div class="head-actions">
            <button type="button" class="btn btn-proc btn-sm" id="btnAddCat"><i class="fa fa-plus"></i> Add category</button>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-7 mb-3">
            <div class="proc-card">
                <div class="pf-bar">
                    <div class="pf-field pf-grow">
                        <label for="fSearch">Search</label>
                        <input type="search" class="form-control" id="fSearch" placeholder="Category name or code">
                    </div>
                    <div class="pf-field">
                        <label for="fUsed">Show</label>
                        <select class="form-control" id="fUsed">
                            <option value="">All categories</option>
                            <option value="used">Only ones with items</option>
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
                        <thead><tr><th>Code</th><th>Category</th><th class="num">Sub-categories</th><th class="num">Items</th><th>Status</th><th class="row-actions"></th></tr></thead>
                        <tbody id="catBody"><tr><td colspan="6" class="proc-empty">Loading&hellip;</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-5 mb-3">
            <div class="proc-card">
                <div class="proc-card-title">
                    <span id="subTitle">Sub-categories</span>
                    <button type="button" class="btn btn-light btn-sm" id="btnAddSub" disabled><i class="fa fa-plus"></i> Add sub-category</button>
                </div>
                <div class="proc-table-wrap">
                    <table class="table proc-table">
                        <thead><tr><th>Sub-category</th><th class="num">Items</th><th>Status</th><th class="row-actions"></th></tr></thead>
                        <tbody id="subBody"><tr><td colspan="4" class="proc-empty">Click a category on the left to see its sub-categories.</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade proc-modal" id="catModal" tabindex="-1" role="dialog" aria-labelledby="catModalTitle">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form id="catForm" autocomplete="off" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="catModalTitle">Add category</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="kind" id="cKind" value="category">
                    <input type="hidden" name="id" id="cId" value="">
                    <input type="hidden" name="category_id" id="cParent" value="">
                    <div class="form-group" id="cParentGroup">
                        <label>Category</label>
                        <div class="form-control-plaintext font-weight-bold py-0" id="cParentName"></div>
                    </div>
                    <div class="form-group">
                        <label for="cName">Name <span class="req">*</span></label>
                        <input type="text" class="form-control" id="cName" name="name" maxlength="200" required>
                    </div>
                    <div class="form-group" id="cHsnGroup">
                        <label for="cHsn">HSN code</label>
                        <input type="text" class="form-control" id="cHsn" name="hsn" maxlength="8" inputmode="numeric">
                        <div class="hint">New items in this category get this HSN code (4 to 8 digits)</div>
                    </div>
                    <div class="form-group">
                        <label for="cDesc">Description</label>
                        <textarea class="form-control" id="cDesc" name="description" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light btn-sm" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-proc btn-sm" id="btnSave"><i class="fa fa-save"></i> Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script src="<?php echo proc_asset('js/category_master.js'); ?>"></script>
