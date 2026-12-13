<?php
include('../header.php');
include_once('functions/graft_functions.php');
$gfFrom = date('Y-m-d', strtotime('monday this week'));
$gfTo = date('Y-m-d', strtotime('sunday this week'));
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfPlanPage" data-projectid="<?php echo (int) $projectid; ?>" data-key="<?php echo gf_h($key); ?>">

    <div class="gf-head">
        <div class="t">
            <h4><i class="fa fa-scissors"></i> Grafting Plan</h4>
            <span class="sub">Grafted orders whose root and scion trays go for grafting in the days picked. A demand uses only that order's trays due in those days.</span>
        </div>
        <a class="btn btn-gf-o btn-sm" href="demand_list.php?k=<?php echo urlencode($key); ?>"><i class="fa fa-list"></i> All demands</a>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fFrom">Grafting date from</label>
                <input type="date" class="form-control" id="fFrom" data-wf="all,today" value="<?php echo $gfFrom; ?>">
            </div>
            <div class="gf-field">
                <label for="fTo">To</label>
                <input type="date" class="form-control" id="fTo" value="<?php echo $gfTo; ?>">
            </div>
            <div class="gf-field">
                <label for="fMatch" title="Which trays' date must be in the days picked">Match date by</label>
                <select class="form-control" id="fMatch">
                    <option value="root" selected>Root date (scion any date)</option>
                    <option value="scion">Scion date (root any date)</option>
                    <option value="both">Both root and scion date</option>
                </select>
            </div>
            <div class="gf-field grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Order number, product or client">
            </div>
            <div class="gf-field">
                <label for="fCrop">Crop</label>
                <select class="form-control" id="fCrop"><option value="">All crops</option></select>
            </div>
            <div class="gf-field">
                <label for="fDemand">Demand</label>
                <select class="form-control" id="fDemand">
                    <option value="">All orders</option>
                    <option value="none">No demand yet</option>
                    <option value="part">Partly demanded</option>
                    <option value="full">Fully demanded</option>
                </select>
            </div>
            <div class="gf-field">
                <label>View</label>
                <div class="btn-group gp-view" role="group">
                    <button type="button" class="btn btn-light border" data-view="table"><i class="fa fa-table"></i> Table</button>
                    <button type="button" class="btn btn-light border" data-view="cards"><i class="fa fa-th-large"></i> Cards</button>
                </div>
            </div>
            <button type="button" class="btn btn-light border" id="btnClear"><i class="fa fa-eraser"></i> Clear filters</button>
            <button type="button" class="btn btn-gf-o" id="btnDownload"><i class="fa fa-download"></i> Download</button>
            <button type="button" class="btn btn-gf" id="btnReload"><i class="fa fa-refresh"></i> Refresh</button>
        </div>
        <div class="gf-count" id="gfCount"></div>
        <!-- one striped card per order (user, 2026-12-06): fits phone, tablet and desktop -->
        <div class="gp-list" id="gfBody"><div class="gf-empty">Loading…</div></div>
        <div class="gp-total" id="gfFoot"></div>
    </div>
</div>

<!-- Make a demand -->
<div class="modal fade gf-modal" id="demandModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Make grafting demand</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="mb-2"><b id="dmOrder"></b> &middot; <span id="dmProduct"></span> <span class="muted" id="dmClient"></span></div>
                <div class="gf-sum">
                    <div class="gf-side-root"><b>Root</b> Total <span id="dmRootTotal">0</span> &middot; Pending <span id="dmRootFree">0</span> <span class="muted" id="dmRootTray"></span></div>
                    <div class="gf-side-scion"><b>Scion</b> Total <span id="dmScionTotal">0</span> &middot; Pending <span id="dmScionFree">0</span> <span class="muted" id="dmScionTray"></span></div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label for="dmUnit">Grafting unit *</label>
                        <select class="form-control" id="dmUnit"></select>
                    </div>
                    <div class="form-group col-md-6">
                        <label for="dmDate">Demand For *</label>
                        <input type="date" class="form-control" id="dmDate" title="The day the demand is for: today or a later day">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label for="dmRoot">Root plants *</label>
                        <input type="number" min="1" step="1" class="form-control num" id="dmRoot">
                        <div class="gf-tray-hint" id="dmRootHint"></div>
                    </div>
                    <div class="form-group col-md-6">
                        <label for="dmScion">Scion plants *</label>
                        <input type="number" min="1" step="1" class="form-control num" id="dmScion">
                        <div class="gf-tray-hint" id="dmScionHint"></div>
                    </div>
                </div>
                <div class="form-group mb-1">
                    <label for="dmRemark">Note</label>
                    <input type="text" maxlength="500" class="form-control" id="dmRemark" placeholder="Optional">
                </div>
                <div class="muted">Plants to graft: <b id="dmTotal">0</b> (one root + one scion per plant). Root and scion must be full trays, or all that is pending.</div>
                <div class="gf-msg gf-warn mt-2" id="dmMsg"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-gf" id="dmSave"><i class="fa fa-save"></i> Save demand</button>
            </div>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script src="<?php echo gf_asset('js/grafting_plan.js'); ?>"></script>
