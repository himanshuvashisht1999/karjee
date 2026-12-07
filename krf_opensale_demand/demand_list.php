<?php
/* Dispatch Management > Open Sale Demand: Ready to sale plants taken bed-wise from a polyhouse for an open sale centre. */
include('../header.php');
include_once('functions/osd_functions.php');
?>
<link rel="stylesheet" href="<?php echo osd_asset('../krf_grafting/css/grafting.css'); ?>">
<link rel="stylesheet" href="<?php echo osd_asset('css/osd.css'); ?>">

<div class="gf-page" id="osdListPage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t">
            <h4><i class="fa fa-shopping-basket"></i> Open Sale Demand</h4>
            <span class="sub">Ready to sale plants for an open sale centre. Click Add demand, pick the polyhouse and variety, then the plants to take from each bed. Click a demand "To receive" to receive its trays.</span>
        </div>
        <button type="button" class="btn btn-gf ml-auto" id="btnAdd"><i class="fa fa-plus"></i> Add demand</button>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fFrom">Demand date from</label>
                <input type="date" class="form-control" id="fFrom">
            </div>
            <div class="gf-field">
                <label for="fTo">To</label>
                <input type="date" class="form-control" id="fTo">
            </div>
            <div class="gf-field grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Demand no., polyhouse, product, variety, centre or trip">
            </div>
            <div class="gf-field">
                <label for="fState">Stage</label>
                <select class="form-control" id="fState">
                    <option value="open" selected>Not finished</option>
                    <option value="To load">To load</option>
                    <option value="Part loaded">Part loaded</option>
                    <option value="To receive">To receive</option>
                    <option value="Received">Received</option>
                    <option value="Closed">Closed</option>
                    <option value="Cancelled">Cancelled</option>
                    <option value="">All</option>
                </select>
            </div>
            <button type="button" class="btn btn-light border" id="btnClear"><i class="fa fa-eraser"></i> Clear filters</button>
            <button type="button" class="btn btn-gf-o" id="btnDownload"><i class="fa fa-download"></i> Download</button>
            <button type="button" class="btn btn-gf" id="btnReload"><i class="fa fa-refresh"></i> Refresh</button>
        </div>
        <div class="gf-count" id="gfCount"></div>
        <div class="gf-table-wrap">
            <table class="gf-table">
                <thead>
                    <tr>
                        <th rowspan="2">Sr.</th><th rowspan="2">Demand no.</th><th rowspan="2">Demand date</th><th rowspan="2">Location</th><th rowspan="2">Polyhouse</th>
                        <th rowspan="2">Product</th><th rowspan="2">Variety</th><th rowspan="2">Open sale centre</th><th rowspan="2" class="num">Beds loaded</th>
                        <th colspan="2" class="grp">Demand</th><th colspan="2" class="grp">Loaded</th><th colspan="2" class="grp">Received</th>
                        <th rowspan="2">Vehicle</th><th rowspan="2">Stage</th><th rowspan="2">Made by</th>
                    </tr>
                    <tr>
                        <th class="num grp">Plants</th><th class="num">Trays</th>
                        <th class="num grp">Plants</th><th class="num">Trays</th>
                        <th class="num grp">Plants</th><th class="num">Trays</th>
                    </tr>
                </thead>
                <tbody id="gfBody"><tr><td colspan="18" class="gf-empty">Loading…</td></tr></tbody>
                <tfoot id="gfFoot"></tfoot>
            </table>
        </div>
    </div>
</div>

<!-- Add demand -->
<div class="modal fade gf-modal os-modal" id="addModal" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-lg gf-alloc-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fa fa-plus-circle"></i> Add open sale demand</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="os-pick">
                    <div class="gf-field">
                        <label for="adDate">Demand date *</label>
                        <input type="date" class="form-control" id="adDate">
                    </div>
                    <div class="gf-field">
                        <label for="adLoc">Location *</label>
                        <select class="form-control" id="adLoc"></select>
                        <div class="bad small" id="adLocErr" style="display:none"></div>
                    </div>
                    <div class="gf-field">
                        <label for="adPh">Polyhouse *</label>
                        <select class="form-control" id="adPh" disabled></select>
                    </div>
                    <div class="gf-field">
                        <label for="adCrop">Product *</label>
                        <select class="form-control" id="adCrop" disabled></select>
                    </div>
                    <div class="gf-field os-wide">
                        <label for="adProd">Variety *</label>
                        <select class="form-control" id="adProd" disabled></select>
                    </div>
                    <div class="gf-field">
                        <label for="adCentre">Open sale centre *</label>
                        <select class="form-control" id="adCentre"></select>
                    </div>
                </div>
                <div class="muted os-note">Only trays with status <b>Ready to sale</b> are counted. Free = plants not given to another open demand yet.</div>
                <div id="adBeds" class="mt-2"></div>
                <div class="al-veh mt-2" id="adVehBox">
                    <label class="sv-chk" for="adVeh"><input type="checkbox" id="adVeh"> Vehicle needed</label>
                    <div class="sv-body" id="adVehBody" style="display:none">
                        <div class="gf-count sv-info" id="adVehInfo"></div>
                        <div class="sv-list" id="adVehList"></div>
                    </div>
                </div>
                <div class="gf-field mt-2">
                    <label for="adRemark">Remark</label>
                    <input type="text" class="form-control" id="adRemark" maxlength="500" placeholder="Optional">
                </div>
                <div class="gf-msg gf-warn mt-2" id="adMsg"></div>
            </div>
            <div class="modal-footer">
                <span class="al-ftot mr-auto" id="adFtot"></span>
                <button type="button" class="btn btn-light border" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-gf" id="adSave" disabled><i class="fa fa-save"></i> Save demand</button>
            </div>
        </div>
    </div>
</div>

<!-- View one demand -->
<div class="modal fade gf-modal os-modal" id="viewModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Demand <span id="vwNo"></span></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div id="vwInfo"></div>
                <div id="vwRecv" class="os-recv mt-2" style="display:none">
                    <h6><i class="fa fa-inbox"></i> Receive at <span id="rcCentre"></span></h6>
                    <div class="muted mb-1">Trays sent from the polyhouse and not received yet. Enter the trays that arrived from each bed. Trays not received are marked lost (Tray Dead).</div>
                    <table class="gf-mini al-table"><thead><tr><th>Bed</th><th class="num">Trays sent</th><th class="num">Plants sent</th><th>Trays received</th><th class="num">Lost</th></tr></thead>
                        <tbody id="rcBody"></tbody><tfoot id="rcFoot"></tfoot></table>
                    <div class="gf-field mt-2" id="rcRemarkBox" style="display:none">
                        <label for="rcRemark">Why are trays missing? *</label>
                        <input type="text" class="form-control" id="rcRemark" maxlength="500">
                    </div>
                    <div class="text-right mt-2"><button type="button" class="btn btn-gf" id="rcSave"><i class="fa fa-check"></i> <span id="rcTxt">Receive trays</span></button></div>
                </div>
                <h6 class="mt-3 mb-1">Beds</h6>
                <div id="vwBeds"></div>
                <div id="vwReceipts"></div>
                <div id="vwCancel" class="os-cancel mt-3" style="display:none">
                    <label for="cnReason">Cancel: why? *</label>
                    <div class="d-flex">
                        <input type="text" maxlength="500" class="form-control" id="cnReason" placeholder="Reason for cancelling">
                        <button type="button" class="btn btn-danger ml-2 text-nowrap" id="cnSave"><i class="fa fa-ban"></i> <span id="cnTxt">Cancel demand</span></button>
                    </div>
                    <div class="muted mt-1" id="cnHelp"></div>
                </div>
                <div class="gf-msg gf-warn mt-2" id="vwMsg"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="<?php echo osd_asset('../krf_grafting/js/grafting_common.js'); ?>"></script>
<script src="<?php echo osd_asset('js/osd_common.js'); ?>"></script>
<script src="<?php echo osd_asset('js/osd_demands.js'); ?>"></script>
