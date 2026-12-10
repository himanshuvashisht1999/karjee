<?php
include('../header.php');
include_once('functions/graft_functions.php');
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfDemandPage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t">
            <h4><i class="fa fa-list"></i> Grafting Demands</h4>
            <span class="sub">Every demand made from the Grafting Plan: plants to graft, with the root and scion plants they need.</span>
        </div>
        <a class="btn btn-gf btn-sm" href="index.php?k=<?php echo urlencode($key); ?>"><i class="fa fa-scissors"></i> Grafting Plan</a>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fFrom">Demand date from</label>
                <input type="date" class="form-control" id="fFrom" data-wf="all,today">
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
                <label for="fStatus">Stage</label>
                <select class="form-control" id="fStatus">
                    <option value="">All</option>
                    <option value="open">Not allocated</option>
                    <option value="alloc">Allocated</option>
                    <option value="pending">Pending for receiving</option>
                    <option value="partly">Partly sent</option>
                    <option value="received">Received</option>
                    <option value="cancel">Cancelled</option>
                </select>
            </div>
            <button type="button" class="btn btn-light border" id="btnClear"><i class="fa fa-eraser"></i> Clear filters</button>
            <button type="button" class="btn btn-gf-o" id="btnDownload"><i class="fa fa-download"></i> Download</button>
        </div>
        <div class="gf-count" id="gfCount"></div>
        <div class="gf-table-wrap">
            <!-- same table style as the Grafting Plan: Root (brown) / Scion (green) grouped columns, order no. + client in one cell -->
            <table class="gf-table gp-table gd-table">
                <thead>
                    <tr>
                        <th rowspan="2" class="num">Sr.</th><th rowspan="2">Demand no.</th><th rowspan="2" title="The day the demand was made">Demand date</th><th rowspan="2" title="Expected grafting date, from the Grafting Plan">Grafting date</th>
                        <th rowspan="2">Order no. · Client</th><th rowspan="2">Product</th><th rowspan="2">Grafting unit</th>
                        <th colspan="3" class="grp gp-hr">Root</th><th colspan="3" class="grp gp-hs">Scion</th>
                        <th rowspan="2">Stage</th><th rowspan="2">Made by</th><th rowspan="2"></th>
                    </tr>
                    <tr>
                        <th class="num">Demand</th><th class="num">Sent</th><th class="num">Received</th>
                        <th class="num">Demand</th><th class="num">Sent</th><th class="num">Received</th>
                    </tr>
                </thead>
                <tbody id="gfBody"><tr><td colspan="16" class="gf-empty">Loading…</td></tr></tbody>
                <tfoot id="gfFoot"></tfoot>
            </table>
        </div>
    </div>
</div>

<!-- Receive trays sent for a demand -->
<div class="modal fade gf-modal" id="rcvModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg gf-alloc-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Receive demand <span id="rcNo"></span></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="mb-2" id="rcInfo"></div>
                <div class="al-cards" id="rcCards"></div>
                <h6 class="mb-1">Trays sent from the polyhouse, waiting to be received</h6>
                <div id="rcBeds" class="mb-2"></div>
                <div class="form-row">
                    <div class="form-group col-md-3">
                        <label for="rcRoot">Root plants received *</label>
                        <input type="number" min="0" step="1" class="form-control num" id="rcRoot">
                    </div>
                    <div class="form-group col-md-3">
                        <label for="rcScion">Scion plants received *</label>
                        <input type="number" min="0" step="1" class="form-control num" id="rcScion">
                    </div>
                    <div class="form-group col-md-6">
                        <label for="rcRemark">Note</label>
                        <input type="text" maxlength="500" class="form-control" id="rcRemark" placeholder="Optional, e.g. why less was received">
                    </div>
                </div>
                <div id="rcPast"></div>
                <div class="gf-msg gf-warn mt-2" id="rcMsg"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-gf" id="rcSave"><i class="fa fa-check"></i> Confirm received</button>
            </div>
        </div>
    </div>
</div>

<!-- Cancel a demand -->
<div class="modal fade gf-modal" id="cancelModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Cancel demand <span id="cnNo"></span></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="mb-2" id="cnInfo"></div>
                <label for="cnReason">Why is it cancelled? *</label>
                <input type="text" maxlength="500" class="form-control" id="cnReason">
                <div class="muted mt-2">The plants of this demand become free again for a new demand.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-danger" id="cnSave"><i class="fa fa-ban"></i> Cancel demand</button>
            </div>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script src="<?php echo gf_asset('js/grafting_demands.js'); ?>"></script>
