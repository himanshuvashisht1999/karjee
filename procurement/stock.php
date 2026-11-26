<?php
include('../header.php');
include_once('functions/proc_functions.php');
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">
<style>
    .st-state { font-size: 12px; font-weight: 700; padding: 2px 9px; border-radius: 999px; border: 1px solid transparent; }
    .st-state.ok { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
    .st-state.low { background: #fffbeb; color: #92400e; border-color: #fde68a; }
    .st-state.out { background: #fef2f2; color: #991b1b; border-color: #fecaca; }
    td.qty-big { font-weight: 700; font-size: 14.5px !important; }
    #stockPage td.name { max-width: 280px; overflow: hidden; text-overflow: ellipsis; }
    .st-where span + span::before { content: " \00B7  "; color: #9ca3af; }
    .st-where b { font-weight: 600; }
    .sel-bar { display: none; }
    .sel-bar.show { display: flex; }
    #histModal .moves td { white-space: nowrap; }
    .mv-in { color: #047857; font-weight: 700; }
    .mv-out { color: #b91c1c; font-weight: 700; }
</style>

<div class="proc-page" id="stockPage">

    <div class="proc-head">
        <div>
            <h4>Stock</h4>
            <div class="sub">How much of each item is in each store. If it is available, click Issue. If not, click Order.</div>
        </div>
    </div>

    <div class="proc-tiles">
        <div class="proc-tile" data-all><div class="lbl">All items</div><div class="val" id="tShown">0</div></div>
        <div class="proc-tile green" data-set='{"fStock":"have"}'><div class="lbl">In stock</div><div class="val" id="tHave">0</div></div>
        <div class="proc-tile" data-set='{"fStock":"low"}'><div class="lbl">Running low</div><div class="val" id="tLow">0</div></div>
        <div class="proc-tile red" data-set='{"fStock":"out"}'><div class="lbl">Out of stock</div><div class="val" id="tOut">0</div></div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Item name or code, e.g. fertilizer, panni">
            </div>
            <div class="pf-field">
                <label for="fType">Show</label>
                <select class="form-control" id="fType" data-default="other">
                    <option value="other" selected>Other items (not seeds)</option>
                    <option value="seed">Seeds</option>
                    <option value="">All items</option>
                </select>
            </div>
            <div class="pf-field">
                <label for="fCat">Category</label>
                <select class="form-control" id="fCat"><option value="">All categories</option></select>
            </div>
            <div class="pf-field">
                <label for="fStore">Store</label>
                <select class="form-control" id="fStore"><option value="">All stores</option></select>
            </div>
            <div class="pf-field">
                <label for="fStock">Stock</label>
                <select class="form-control" id="fStock">
                    <option value="">All</option>
                    <option value="have">In stock</option>
                    <option value="low">Running low</option>
                    <option value="out">Out of stock</option>
                </select>
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" data-clear-filters>Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport" title="Download this list as an Excel file"><i class="fa fa-file-excel-o"></i> Excel</button>
            </div>
        </div>
        <div class="pf-summary"><span id="fCount">Loading&hellip;</span></div>
        <div class="proc-table-wrap">
            <table class="table proc-table sticky-first">
                <thead>
                    <tr>
                        <th style="width:44px"><input type="checkbox" id="chkAll" title="Select all shown" aria-label="Select all shown"></th>
                        <th>Item</th><th>Category</th><th class="num">Stock available</th><th>Unit</th><th>Where</th>
                        <th class="num" title="Pending on open purchase orders">Coming on PO</th><th class="num" title="Shows Running low below this">Alert below</th><th>Status</th><th class="row-actions"></th>
                    </tr>
                </thead>
                <tbody id="listBody"><tr><td colspan="10" class="proc-empty">Loading&hellip;</td></tr></tbody>
            </table>
        </div>
    </div>

    <div class="proc-savebar sel-bar mt-3" id="selBar">
        <span class="savebar-info" id="selText"></span>
        <button type="button" class="btn btn-light btn-sm" id="btnClearSel">Clear selection</button>
        <button type="button" class="btn btn-proc btn-sm" id="btnMakePo"><i class="fa fa-file-text-o"></i> Make purchase order</button>
    </div>
</div>

<!-- Movement history of one item -->
<div class="modal fade proc-modal" id="histModal" tabindex="-1" role="dialog" aria-labelledby="histTitle">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="histTitle">Stock history</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body p-0">
                <div style="max-height:60vh;overflow:auto">
                    <table class="table proc-table moves mb-0">
                        <thead><tr><th>Date</th><th>What happened</th><th>Store</th><th class="num">In / out</th><th>Document</th></tr></thead>
                        <tbody id="histBody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script src="<?php echo proc_asset('js/stock.js'); ?>"></script>
