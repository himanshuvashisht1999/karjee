<?php
/* Dispatch Management > Grafting Demand Allocation: take root / scion plants for a demand from polyhouse beds. */
include('../header.php');
include_once('functions/graft_functions.php');
$gfFrom = date('Y-m-d');
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfAllocPage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t">
            <h4><i class="fa fa-random"></i> Grafting Demand Allocation</h4>
            <span class="sub">Grafting demands. Click View to pick how many root and scion plants are taken from which polyhouse bed.</span>
        </div>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fFrom">Demand For from</label>
                <input type="date" class="form-control" id="fFrom" data-wf="all,today,onward" value="<?php echo $gfFrom; ?>">
            </div>
            <div class="gf-field">
                <label for="fTo">To</label>
                <input type="date" class="form-control" id="fTo">
            </div>
            <div class="gf-field grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Demand no., order no., product or client">
            </div>
            <div class="gf-field">
                <label for="fState">Allocation</label>
                <select class="form-control" id="fState">
                    <option value="open" selected>All open demands</option>
                    <option value="none">Not allocated</option>
                    <option value="done">Allocated</option>
                    <option value="Cancelled">Cancelled demands</option>
                    <option value="">All</option>
                </select>
            </div>
            <button type="button" class="btn btn-light border" id="btnClear"><i class="fa fa-eraser"></i> Clear filters</button>
            <button type="button" class="btn btn-gf-o" id="btnDownload"><i class="fa fa-download"></i> Download</button>
            <button type="button" class="btn btn-gf" id="btnReload"><i class="fa fa-refresh"></i> Refresh</button>
        </div>
        <div class="gf-count" id="gfCount"></div>
        <div class="gf-table-wrap">
            <table class="gf-table gp-table gx-list">
                <thead>
                    <tr>
                        <th rowspan="2">Sr.</th><th rowspan="2">Demand no.</th><th rowspan="2" title="The day the demand is for">Demand For</th><th rowspan="2" title="Expected grafting date, from the Grafting Plan">Grafting date</th>
                        <th rowspan="2">Order no. · Client</th><th rowspan="2">Product</th><th rowspan="2">Grafting unit</th>
                        <th colspan="2" class="grp gp-hr">Root</th><th colspan="2" class="grp gp-hs">Scion</th>
                        <th rowspan="2">Allocation</th><th rowspan="2">Made by</th><th rowspan="2"></th>
                    </tr>
                    <tr>
                        <th class="num">Demand</th><th class="num">Allocated</th>
                        <th class="num">Demand</th><th class="num">Allocated</th>
                    </tr>
                </thead>
                <tbody id="gfBody"><tr><td colspan="14" class="gf-empty">Loading…</td></tr></tbody>
                <tfoot id="gfFoot"></tfoot>
            </table>
        </div>
    </div>
</div>

<!-- Allocate one demand -->
<div class="modal fade gf-modal" id="allocModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg gf-alloc-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Allocate demand <span id="alNo"></span></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="mb-2" id="alInfo"></div>
                <div class="al-cards" id="alSum"></div>
                <div id="alBeds"><div class="gf-empty"><i class="fa fa-spinner fa-spin"></i> Loading…</div></div>
                <div class="muted mt-1">Type the plants to take from each bed. Only trays Ready for Grafting can be allocated (Polyhouse Type the plants to take from each bed. They must be full trays (or all free plants of the bed). The total can be more or less than the demand.gt; Mark Ready for Grafting). They must be full trays (or all ready plants of the bed). The total can be more or less than the demand.</div>
                <div class="al-veh mt-2" id="alVehBox">
                    <label class="sv-chk" for="alVeh"><input type="checkbox" id="alVeh"> Vehicle needed</label>
                    <div class="sv-body" id="alVehBody" style="display:none">
                        <div class="gf-count sv-info" id="alVehInfo"></div>
                        <div id="alVehList"></div>
                    </div>
                    <div class="al-trip muted" id="alTrip"></div>
                </div>
                <div class="gf-msg gf-warn mt-2" id="alMsg"></div>
            </div>
            <div class="modal-footer">
                <span class="al-ftot mr-auto" id="alFtot"></span>
                <button type="button" class="btn btn-light border" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-gf" id="alSave"><i class="fa fa-save"></i> Save allocation</button>
            </div>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script src="<?php echo gf_asset('js/demand_allocation.js'); ?>"></script>
