<?php
/*
 * Report > Excel Order Check (report/excel_order_check/index.php).
 * The client's Excel order list checked against the software: orders not in the software, and orders that differ.
 * Opens on bookings from 17-08-2026 (first order in the software) to today. Rules: functions/excel_order_check_functions.php
 */
include('../../header.php');
require_once __DIR__ . '/functions/excel_order_check_functions.php';
$eocRange = eoc_pick_range(null, null);
// Asset URL relative to this page, from a path under the app root, with a cache-busting version
$eocv = function (string $rel): string {
    $full = dirname(__DIR__, 2) . '/' . $rel;
    return '../../' . $rel . '?v=' . (is_file($full) ? filemtime($full) : time());
};
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($eocv('css/karjee_pages.css')); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars($eocv('report/excel_order_check/css/excel_order_check.css')); ?>">

<div class="proc-page" id="eocPage">

    <div class="proc-head">
        <div>
            <h4>Excel Order Check</h4>
            <div class="sub">Client's Excel order list checked against the software: orders not in the software, and orders that differ.</div>
        </div>
        <div class="head-actions">
            <button type="button" class="btn btn-success btn-sm" id="btnUpload"><i class="fa fa-upload"></i> Upload new Excel</button>
        </div>
    </div>

    <div class="eoc-import" id="eocImport">Loading&hellip;</div>

    <div class="proc-tiles eoc-tiles">
        <div class="proc-tile clickable eoc-t-all" data-show="all" tabindex="0" title="Show every Excel line">
            <span class="tile-ic"><i class="fa fa-file-excel-o"></i></span>
            <div class="lbl">Excel lines<div class="eoc-tsub" id="tAllSub">0 bills</div></div>
            <div class="val" id="tAll">0</div>
        </div>
        <div class="proc-tile clickable eoc-t-not" data-show="notin" tabindex="0" title="Click to see the Excel orders that are not in the software">
            <span class="tile-ic"><i class="fa fa-exclamation-triangle"></i></span>
            <div class="lbl">Not in software<div class="eoc-tsub" id="tNotSub">0 plants</div></div>
            <div class="val" id="tNot">0</div>
        </div>
        <div class="proc-tile clickable eoc-t-iss" data-show="issue" tabindex="0" title="Click to see orders found in the software with a difference (cancelled, plants, variety, phone)">
            <span class="tile-ic"><i class="fa fa-random"></i></span>
            <div class="lbl">Found, but different<div class="eoc-tsub" id="tIssSub">0 cancelled in software</div></div>
            <div class="val" id="tIss">0</div>
        </div>
        <div class="proc-tile clickable eoc-t-ok" data-show="ok" tabindex="0" title="Click to see orders found in the software with no difference">
            <span class="tile-ic"><i class="fa fa-check"></i></span>
            <div class="lbl">Found, OK<div class="eoc-tsub" id="tOkSub">0 plants</div></div>
            <div class="val" id="tOk">0</div>
        </div>
        <div class="proc-tile clickable eoc-t-can" data-show="xlcancel" tabindex="0" title="Click to see the lines cancelled in the Excel (not checked)">
            <span class="tile-ic"><i class="fa fa-ban"></i></span>
            <div class="lbl">Cancelled in Excel<div class="eoc-tsub">not checked</div></div>
            <div class="val" id="tCan">0</div>
        </div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Farmer, phone, bill no. or order no.">
            </div>
            <div class="pf-field eoc-show-field">
                <label for="fShow">Show</label>
                <select class="form-control" id="fShow">
                    <option value="problems">Not in software + different</option>
                    <option value="notin">Not in software (all)</option>
                    <option value="missing">&nbsp;&nbsp;Whole order not in software</option>
                    <option value="crop">&nbsp;&nbsp;Crop / variety not in order</option>
                    <option value="issue">Found, but different (all)</option>
                    <option value="iss:cancelled">&nbsp;&nbsp;Cancelled in software</option>
                    <option value="iss:qty">&nbsp;&nbsp;Plants different</option>
                    <option value="iss:variety">&nbsp;&nbsp;Variety different</option>
                    <option value="iss:type">&nbsp;&nbsp;Plant type different (grafted / normal)</option>
                    <option value="iss:phone">&nbsp;&nbsp;Phone different</option>
                    <option value="ok">Found, OK</option>
                    <option value="xlcancel">Cancelled in Excel</option>
                    <option value="all">All Excel lines</option>
                </select>
            </div>
            <div class="pf-field">
                <label for="fCrop">Crop (Excel)</label>
                <select class="form-control" id="fCrop"><option value="">All crops</option></select>
            </div>
            <div class="pf-field">
                <label for="fXs">Excel status</label>
                <select class="form-control" id="fXs" title="Status in the client's Excel (Delivery OK and Sowing OK columns)">
                    <option value="">All</option>
                    <option value="delivered">Delivered</option>
                    <option value="sown">Sowing OK</option>
                    <option value="ready">Sowing ready</option>
                    <option value="booked">Booked (nothing marked)</option>
                    <option value="cancelled">Cancelled</option>
                    <option value="other">Other (H, dates ...)</option>
                </select>
            </div>
            <div class="pf-field pf-date">
                <label for="fFrom">Booking date from</label>
                <input type="date" class="form-control" id="fFrom" value="<?php echo htmlspecialchars($eocRange['from']); ?>">
            </div>
            <div class="pf-field pf-date">
                <label for="fTo">Booking date to</label>
                <input type="date" class="form-control" id="fTo" value="<?php echo htmlspecialchars($eocRange['to']); ?>">
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" id="btnClear">Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport" title="Download this list as Excel (CSV)"><i class="fa fa-file-excel-o"></i> Excel</button>
                <button type="button" class="btn btn-light btn-sm" id="btnReload" title="Check again"><i class="fa fa-refresh"></i></button>
            </div>
        </div>
        <div class="pf-summary"><span id="fCount">Loading&hellip;</span></div>
        <div class="proc-table-wrap">
            <table class="table proc-table eoc-table">
                <thead id="eocHead"></thead>
                <tbody id="eocBody"><tr><td class="proc-empty">Loading&hellip;</td></tr></tbody>
                <tfoot id="eocFoot"></tfoot>
            </table>
        </div>
        <div class="eoc-note">
            Each line of the client's Excel is looked for in the software: the same farmer (same phone number; or a phone one digit
            different; or a similar name with the same plants), the same crop (Hindi names count: TARBUJ = Watermelon, MIRCH = Chilli)
            and a close variety name, booked near the same date.
            <b>Not in software</b> = no order of that farmer near that date, or the farmer's order does not have this crop / variety.
            <b>Found, but different</b> = cancelled in the software, or other plants, variety, grafted / normal or phone number.
            Lines with "cancel" in the Excel are not checked. The check is automatic: please look at the order before you change anything.
        </div>
    </div>
</div>

<!-- Upload a new client Excel -->
<div class="modal fade proc-modal" id="uploadModal" tabindex="-1" role="dialog" aria-labelledby="uploadTitle">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="uploadTitle">Upload new Excel</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <p class="eoc-up-text">
                    Choose the client's order list (.xlsx). Every sheet with <b>Farmer name</b>, <b>Crop</b>, <b>Booking date</b> and <b>Total order</b>
                    columns is read (grafted, normal and Syngenta order lists). The new file <b>replaces</b> the last uploaded Excel.
                </p>
                <input type="file" class="form-control" id="upFile" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
                <div class="eoc-up-msg" id="upMsg"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-success btn-sm" id="btnUpGo"><i class="fa fa-upload"></i> Upload and check</button>
            </div>
        </div>
    </div>
</div>

<?php include('../../footer.php'); ?>
<script src="<?php echo htmlspecialchars($eocv('report/excel_order_check/js/excel_order_check.js')); ?>"></script>
