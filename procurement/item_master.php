<?php
include('../header.php');
include_once('functions/proc_functions.php');
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">
<style>
    .it-photo { width: 40px; height: 40px; border-radius: 8px; object-fit: cover; border: 1px solid #d7e8d8; background: #f6fbf6; display: block; }
    .it-photo-ph { width: 40px; height: 40px; border-radius: 8px; border: 1px dashed #c8d9ca; background: #f6fbf6; display: flex; align-items: center; justify-content: center; color: #8aa58d; }
    .cat-tag { display: inline-block; margin-left: 6px; padding: 0 8px; border-radius: 999px; font-size: 11.5px; font-weight: 600; background: #e3f0fc; color: #0d3c78; vertical-align: 1px; }
    .u-chips { margin-top: 3px; display: flex; flex-wrap: wrap; gap: 4px; align-items: center; }
    .u-chip { font-size: 11px; font-weight: 700; padding: 0 7px; border-radius: 5px; border: 1px solid #d1d5db; background: #f3f4f6; color: #374151; }
    .u-chip.buy { background: #e3f0fc; border-color: #bcd7f5; color: #0d3c78; }
    .u-chip.sale { background: #e8f5e9; border-color: #a5d6a7; color: #1b5e20; }
    .u-chip.ctl { background: #fff4e0; border-color: #f6cf8f; color: #9a4b00; }
    .u-factor { font-size: 11.5px; color: #4b5563; }
    .pack-text { font-size: 12.5px; color: #1f2937; }
    .with-add { display: flex; gap: 6px; }
    .with-add .form-control { flex: 1 1 auto; min-width: 0; }
    .with-add .btn { flex: 0 0 auto; padding: 0 10px; }
    .ctl-box { display: flex; align-items: flex-start; gap: 8px; padding: 8px 10px; border: 1px solid #d7e8d8; border-radius: 8px; background: #f6fbf6; cursor: pointer; margin: 0; height: 100%; }
    .ctl-box input { margin-top: 3px; }
    .ctl-box b { display: block; color: #111827; }
    .ctl-box span { font-size: 12px; color: #374151; font-weight: 400; }
    .photo-box { display: flex; gap: 12px; align-items: center; }
    .photo-box img { width: 72px; height: 72px; border-radius: 10px; object-fit: cover; border: 1px solid #d7e8d8; }
    .photo-box .ph { width: 72px; height: 72px; border-radius: 10px; border: 1px dashed #c8d9ca; background: #f6fbf6; display: flex; align-items: center; justify-content: center; color: #8aa58d; font-size: 22px; }
    #itemPage .proc-table td.name { white-space: nowrap; min-width: 220px; max-width: 340px; line-height: 1.35; }
    #itemPage .it-name, #itemPage .it-cat { white-space: normal; }
    #itemPage .proc-table thead th { white-space: normal; }
    #itemPage .it-name { font-weight: 700; color: #111827; }
    #itemPage .it-cat { font-size: 12px; font-weight: 600; color: #1b5e20; margin-top: 1px; }
    #itemPage .it-cat .sku { color: #374151; font-weight: 400; margin-left: 8px; }
    #itemPage .u-chips { flex-wrap: nowrap; margin-top: 0; }
    #itemPage .unit-cell { white-space: nowrap; }
    #itemPage .unit-cell .pack-text { margin-top: 3px; }
</style>
<div class="proc-page" id="itemPage">

    <div class="proc-head">
        <div>
            <h4>Items</h4>
            <div class="sub">Fertilizer, panni, pipes, trays, tools and other things you buy. <b>Seeds are added in Seed Master</b> (Production Masters).</div>
        </div>
        <div class="head-actions">
            <a class="btn btn-light btn-sm" id="btnSeedLink" style="display:none" title="One-time setup: link the old seed items to Seed Master" href="seed_link.php?k=<?php echo urlencode($key); ?>">Match seeds to items</a>
            <button type="button" class="btn btn-proc btn-sm" id="btnAdd"><i class="fa fa-plus"></i> Add New Item</button>
        </div>
    </div>

    <div class="proc-tiles">
        <div class="proc-tile" data-set='{"fStatus":"Active"}'><div class="lbl">Items in use</div><div class="val" id="tActive">0</div></div>
        <div class="proc-tile green" data-set='{"fStatus":"Active","fStock":"in"}'><div class="lbl">In stock</div><div class="val" id="tInStock">0</div></div>
        <div class="proc-tile red" data-set='{"fStatus":"Active","fStock":"low"}'><div class="lbl">Running low</div><div class="val" id="tLow">0</div></div>
        <div class="proc-tile" data-set='{"fStatus":"Inactive"}'><div class="lbl">Not in use</div><div class="val" id="tNoHsn">0</div></div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Item name or code">
            </div>
            <div class="pf-field">
                <label for="fCat">Category</label>
                <select class="form-control" id="fCat"><option value="">All categories</option></select>
            </div>
            <div class="pf-field">
                <label for="fStock">Stock</label>
                <select class="form-control" id="fStock">
                    <option value="">All</option>
                    <option value="in">In stock</option>
                    <option value="none">No stock</option>
                    <option value="low">Running low</option>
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
                        <th class="no-sort" style="width:56px">Photo</th><th>Item Name &amp; Category</th><th>Unit &amp; Pack Size</th>
                        <th class="num">Purchase Price (&#8377;)</th><th class="num">Minimum Stock Level</th>
                        <th class="num">Stock available</th><th>Status</th><th class="row-actions"></th>
                    </tr>
                </thead>
                <tbody id="listBody"><tr><td colspan="8" class="proc-empty">Loading&hellip;</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade proc-modal" id="itemModal" tabindex="-1" role="dialog" aria-labelledby="itemModalTitle">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <form id="itemForm" autocomplete="off" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="itemModalTitle">Add New Purchase Item</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="item_id" id="iId" value="0">
                    <div class="form-row">
                        <div class="form-group col-md-8">
                            <label for="iName">Item / Product Name <span class="req">*</span></label>
                            <input type="text" class="form-control" id="iName" name="name" maxlength="255" required placeholder="e.g. Water Soluble Fertilizer 19:19:19 1KG">
                            <div class="hint" id="iSeedNote" style="display:none">This is a seed. Change its name and category in <b>Seed Master</b> (Production Masters).</div>
                        </div>
                        <div class="form-group col-md-4">
                            <label for="iSku">SKU / Item Code</label>
                            <input type="text" class="form-control text-uppercase" id="iSku" name="sku" maxlength="100" placeholder="Auto-generated if blank">
                        </div>
                        <div class="form-group col-md-3" style="display:none">
                            <label for="iHsn">HSN Code</label>
                            <input type="text" class="form-control" id="iHsn" name="hsn" maxlength="8" inputmode="numeric">
                        </div>
                        <div class="form-group col-md-6">
                            <label for="iCat">Category <span class="req">*</span></label>
                            <div class="with-add">
                                <select class="form-control" id="iCat" name="category_id" required></select>
                                <button type="button" class="btn btn-light btn-sm" id="btnAddCat" title="Add a new category"><i class="fa fa-plus"></i></button>
                            </div>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="iSub">Sub Category</label>
                            <div class="with-add">
                                <select class="form-control" id="iSub" name="subcategory_id"><option value="0">None</option></select>
                                <button type="button" class="btn btn-light btn-sm" id="btnAddSub" title="Add a new sub category to the chosen category"><i class="fa fa-plus"></i></button>
                            </div>
                        </div>
                        <div class="form-group col-md-4" style="display:none">
                            <label for="iGst">GST %</label>
                            <select class="form-control" id="iGst" name="gst"><option value="0">0</option></select>
                        </div>
                        <div class="form-group col-md-8">
                            <label for="iHsnId">HSN</label>
                            <select class="form-control" id="iHsnId" name="hsn_id"><option value="0">No HSN</option></select>
                            <div class="hint">From the <a href="#" id="lnkHsn">HSN Master</a>. The GST rate comes with the HSN.</div>
                        </div>
                        <div class="form-group col-md-4">
                            <label for="iGstShow">GST %</label>
                            <input type="text" class="form-control" id="iGstShow" readonly tabindex="-1" value="&mdash;">
                        </div>
                    </div>

                    <div class="section-title">UOM Master Settings</div>
                    <div class="form-row">
                        <div class="form-group col-md-3">
                            <label for="iBase">Base UOM <span class="req">*</span></label>
                            <select class="form-control" id="iBase" name="base_uom" required></select>
                            <div class="hint">Stock is counted in this unit</div>
                        </div>
                        <div class="form-group col-md-3">
                            <label for="iPurchase">Purchase UOM <span class="req">*</span></label>
                            <select class="form-control" id="iPurchase" name="purchase_uom"></select>
                            <div class="hint">Unit you buy from the vendor</div>
                        </div>
                        <div class="form-group col-md-3">
                            <label for="iSale">Sale UOM <span class="req">*</span></label>
                            <select class="form-control" id="iSale" name="sale_uom"></select>
                            <div class="hint">Unit you sell / issue in</div>
                        </div>
                        <div class="form-group col-md-3">
                            <label for="iConv">Conversion Factor</label>
                            <input type="number" class="form-control" id="iConv" name="conversion" min="0.0001" step="any" value="1">
                            <div class="hint" id="iConvHint">1 Purchase UOM = ? Base UOM</div>
                        </div>
                    </div>

                    <div class="section-title">Inventory Control &amp; Tracking Settings</div>
                    <div class="form-row">
                        <div class="form-group col-md-3">
                            <label for="iMin">Minimum Stock Level</label>
                            <input type="number" class="form-control" id="iMin" name="min_stock" min="0" step="any" value="0">
                            <div class="hint">Warning when stock goes below this</div>
                        </div>
                        <div class="form-group col-md-3">
                            <label>Batch Control</label>
                            <label class="ctl-box"><input type="checkbox" id="iBatch" name="batch_required" value="1"><div><b>Batch Required</b><span>Write the batch / lot no. when goods come</span></div></label>
                        </div>
                        <div class="form-group col-md-3">
                            <label>Expiry Control</label>
                            <label class="ctl-box"><input type="checkbox" id="iExpiry" name="expiry_required" value="1"><div><b>Expiry Required</b><span>Write the expiry date when goods come</span></div></label>
                        </div>
                        <div class="form-group col-md-3">
                            <label>Serial Control</label>
                            <label class="ctl-box"><input type="checkbox" id="iSerial" name="serial_required" value="1"><div><b>Serial No. Required</b><span>Each piece has its own serial no.</span></div></label>
                        </div>
                        <div class="form-group col-md-3">
                            <label for="iPrice">Purchase Price (&#8377;)</label>
                            <input type="number" class="form-control" id="iPrice" name="purchase_price" min="0" step="0.01" value="0">
                            <div class="hint">Usual price for one Purchase UOM</div>
                        </div>
                        <div class="form-group col-md-3">
                            <label for="iMrp">MRP (&#8377;)</label>
                            <input type="number" class="form-control" id="iMrp" name="mrp" min="0" step="0.01" value="0">
                        </div>
                        <div class="form-group col-md-6">
                            <label for="iPhoto">Item Photo (Optional)</label>
                            <div class="photo-box">
                                <div id="iPhotoPrev"><div class="ph"><i class="fa fa-picture-o"></i></div></div>
                                <div class="flex-grow-1">
                                    <input type="file" class="form-control" id="iPhoto" name="item_photo" accept="image/jpeg,image/png,image/webp,image/gif">
                                    <div class="hint">JPG, PNG, WEBP or GIF, up to 3 MB.
                                        <label class="mb-0 ml-2" id="iRemoveWrap" style="display:none;font-weight:600"><input type="checkbox" id="iRemovePhoto" name="remove_photo" value="1"> Remove photo</label></div>
                                </div>
                            </div>
                        </div>
                        <div class="form-group col-md-12">
                            <label for="iDesc">Brief Description</label>
                            <textarea class="form-control" id="iDesc" name="description" rows="2" placeholder="Item details, specifications..."></textarea>
                        </div>
                    </div>

                    <div class="section-title d-flex justify-content-between align-items-center">
                        <span>Packaging Variants &amp; Price List (Multiple Pack Sizes / Varieties)</span>
                        <button type="button" class="btn btn-outline-primary btn-icon" id="btnAddPack"><i class="fa fa-plus"></i> Add Variant</button>
                    </div>
                    <div class="hint mb-1">For example: a bag of 25 KG, or a packet of 500 g. A variant you remove is kept as "not in use", not deleted.</div>
                    <div class="table-responsive">
                        <table class="table table-sm proc-table mb-0">
                            <thead><tr><th>Packaging Unit</th><th>Pack Size / Weight (e.g. 500g)</th><th class="num">Qty / Pack</th><th class="num">Pur. Price (&#8377;)</th><th class="num">MRP (&#8377;)</th><th>Status</th><th></th></tr></thead>
                            <tbody id="packBody"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light btn-sm" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-proc btn-sm" id="btnSave"><i class="fa fa-save"></i> Save Item Master</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script src="<?php echo proc_asset('js/item_master.js'); ?>"></script>
