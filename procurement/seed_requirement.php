<?php
include('../header.php');
include_once('functions/proc_functions.php');
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">
<style>
    .view-switch { display: inline-flex; border: 1px solid var(--pc-border-2); border-radius: 8px; overflow: hidden; background: #fff; }
    .view-switch .btn { border: 0; border-radius: 0 !important; color: var(--pc-text); background: #fff; padding: 7px 14px; font-size: 13.5px; }
    .view-switch .btn + .btn { border-left: 1px solid var(--pc-border-2); }
    .view-switch .btn.active { background: linear-gradient(135deg, #388e3c, #1b5e20) !important; color: #fff !important; }
    .view-switch .btn:not(.active) { background: #fff !important; color: #111827 !important; }
    .view-switch .btn:not(.active):hover { background: #f2f8f2 !important; color: #14532d !important; }
    #demandPage .proc-table { min-width: 1250px; }
    #demandPage .proc-table td.prod { min-width: 0; }
    #demandPage .proc-table td.who { min-width: 0; }
    #demandPage .proc-table td.name { min-width: 0; }
    #demandPage .proc-table td.num, #demandPage .proc-table th.num { width: 1%; }
    tr.late td.due { color: var(--pc-red); font-weight: 700; }
    tr.covered td { background: #fcfcfd; }
    td.buy { font-weight: 700; color: var(--pc-amber); }
    td.buy.ok { color: var(--pc-green); font-weight: 600; }
    .type-pill { font-size: 11.5px; font-weight: 700; padding: 2px 8px; border-radius: 999px; border: 1px solid transparent; }
    .type-pill.FARMER { background: #eff6ff; color: #1e40af; border-color: #bfdbfe; }
    .type-pill.OPEN { background: #f5f3ff; color: #5b21b6; border-color: #ddd6fe; }
    .fix-pill { display: inline-block; font-size: 11.5px; font-weight: 600; background: #fffbeb; color: #92400e; border: 1px solid #f59e0b; border-radius: 6px; padding: 1px 8px; white-space: nowrap; cursor: pointer; line-height: 1.5; }
    .fix-pill:hover { background: #f59e0b; color: #fff; }
    #demandPage a.fix-pill { color: #92400e; text-decoration: none; }
    #demandPage a.fix-pill:hover { color: #fff; }
    .sel-bar { display: none; }
    .sel-bar.show { display: flex; }
    .pf-pick { min-width: 200px; flex: 1 1 200px; max-width: 280px; }
    .pf-pick .select2-container { width: 100% !important; }
</style>

<div class="proc-page" id="demandPage">

    <div class="proc-head">
        <div>
            <h4>Seed Requirement</h4>
            <div class="sub">Seeds needed for the coming sowing, and how many you still have to buy. Seeds in the store and seeds already ordered are used for the earliest sowing first.</div>
        </div>
        <div class="head-actions">
            <div class="view-switch" role="group" aria-label="View">
                <button type="button" class="btn active" data-view="lines">By sowing date</button>
                <button type="button" class="btn" data-view="seeds">By seed</button>
            </div>
        </div>
    </div>

    <div class="proc-tiles">
        <div class="proc-tile" data-set='{"fShow":""}' data-view="lines"><div class="lbl">Sowings planned</div><div class="val" id="tLines">0</div></div>
        <div class="proc-tile red" data-set='{"fShow":""}' data-quick="late" data-view="lines"><div class="lbl">Sowing date passed, not sown</div><div class="val" id="tOverdue">0</div></div>
        <div class="proc-tile" data-set='{"fShow":"pending"}' data-view="seeds"><div class="lbl">Seeds we must buy</div><div class="val" id="tShort">0</div></div>
        <div class="proc-tile" data-set='{"fShow":""}' data-quick="fix" data-view="seeds"><div class="lbl">Seeds that need fixing</div><div class="val" id="tFix">0</div></div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Batch, customer or order no.">
            </div>
            <div class="pf-field pf-pick">
                <label for="fSeed">Seed</label>
                <select class="form-control" id="fSeed"><option value="">All seeds</option></select>
            </div>
            <div class="pf-field pf-pick">
                <label for="fProduct">Product</label>
                <select class="form-control" id="fProduct"><option value="">All products</option></select>
            </div>
            <div class="pf-field pf-date">
                <label for="fFrom">Sowing date from</label>
                <input type="date" class="form-control" id="fFrom">
            </div>
            <div class="pf-field pf-date">
                <label for="fTo">Sowing date to</label>
                <input type="date" class="form-control" id="fTo">
            </div>
            <div class="pf-field">
                <label for="fType">Order type</label>
                <select class="form-control" id="fType">
                    <option value="">Farmer + own stock</option>
                    <option value="FARMER">Farmer orders only</option>
                    <option value="OPEN">Own stock only</option>
                </select>
            </div>
            <div class="pf-field">
                <label for="fShow">Show</label>
                <select class="form-control" id="fShow" data-default="pending">
                    <option value="pending" selected>Only what we must buy</option>
                    <option value="">Everything</option>
                </select>
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" data-clear-filters>Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport" title="Download this list as an Excel file"><i class="fa fa-file-excel-o"></i> Excel</button>
            </div>
        </div>
        <div class="pf-summary">
            <span id="fCount">Loading&hellip;</span>
            <span><span class="type-pill FARMER">FARMER</span> = for a customer order</span>
            <span><span class="type-pill OPEN">OWN</span> = our own stock for open sale</span>
        </div>

        <div class="proc-table-wrap" id="viewLines">
            <table class="table proc-table sticky-first">
                <thead>
                    <tr>
                        <th style="width:34px"><input type="checkbox" id="chkAllLines" title="Select all shown" aria-label="Select all shown"></th>
                        <th>Sowing date</th><th>Seed</th><th title="FARMER = a customer order, OWN = our own stock for open sale">Order for</th>
                        <th class="num">Seeds needed</th><th class="num" title="Seeds already issued to staff for this sowing (Issue Seeds for Sowing), and the packets">Issued</th>
                        <th class="num">Stock available</th><th class="num">Ordered</th><th class="num">To buy</th>
                        <th>Batch / customer</th><th>Product</th>
                    </tr>
                </thead>
                <tbody id="lineBody"><tr><td colspan="11" class="proc-empty">Loading&hellip;</td></tr></tbody>
                <tfoot id="lineFoot"></tfoot>
            </table>
        </div>

        <div class="proc-table-wrap" id="viewSeeds" style="display:none">
            <table class="table proc-table sticky-first">
                <thead>
                    <tr>
                        <th style="width:34px"><input type="checkbox" id="chkAllSeeds" title="Select all shown" aria-label="Select all shown"></th>
                        <th>Seed</th><th class="num">Seeds in 1 packet</th><th class="num">Seeds needed</th><th class="num">Packets needed</th>
                        <th class="num">Packets available</th><th class="num">Packets ordered</th><th class="num">Seeds to buy</th>
                        <th class="num">Packets to buy</th><th>Usual vendor</th><th class="row-actions"></th>
                    </tr>
                </thead>
                <tbody id="seedBody"></tbody>
            </table>
        </div>
    </div>

    <div class="proc-savebar sel-bar mt-3" id="selBar">
        <span class="savebar-info" id="selText"></span>
        <button type="button" class="btn btn-light btn-sm" id="btnClearSel">Clear selection</button>
        <button type="button" class="btn btn-proc btn-sm" id="btnMakePo"><i class="fa fa-file-text-o"></i> Make purchase order</button>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script src="<?php echo proc_asset('js/seed_requirement.js'); ?>"></script>
