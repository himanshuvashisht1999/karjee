<?php
/* Grafting Process > Bonus Report: per labour per day, master day target / trays given / finished / bonus trays (trays only, no money). */
include('../header.php');
include_once('functions/graft_functions.php');
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfBonusPage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t">
            <h4><i class="fa fa-trophy"></i> Bonus Report</h4>
            <span class="sub">Trays each labour finished each day against the day target from Set Grafting Target. Bonus trays = day finished above the day target. Days without a target get no bonus.</span>
        </div>
        <a class="btn btn-gf-o btn-sm" href="day_completion.php?k=<?php echo urlencode($key); ?>"><i class="fa fa-check-square-o"></i> Tray Receive</a>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fFrom">From</label>
                <input type="date" class="form-control" id="fFrom" data-wf="today,last30" value="<?php echo date('Y-m-01'); ?>">
            </div>
            <div class="gf-field">
                <label for="fTo">To</label>
                <input type="date" class="form-control" id="fTo" value="<?php echo date('Y-m-t'); ?>">
            </div>
            <div class="gf-field grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Labour name or ID">
            </div>
            <div class="gf-field">
                <label for="fShow">Show</label>
                <select class="form-control" id="fShow">
                    <option value="">All labours</option>
                    <option value="bonus">With bonus trays</option>
                    <option value="short">With short trays</option>
                </select>
            </div>
            <button type="button" class="btn btn-gf-o" id="btnDownload"><i class="fa fa-download"></i> Download</button>
        </div>
        <div class="gf-count" id="gfCount"></div>
        <div class="gf-table-wrap">
            <table class="gf-table gp-table gx-list">
                <thead>
                    <tr>
                        <th>Sr.</th><th>Labour</th><th>Labour ID</th><th>Grafting unit</th>
                        <th class="num">Days worked</th><th class="num" title="Sum of the day targets from Set Grafting Target">Target trays</th>
                        <th class="num" title="Trays given on Labour Allocation">Trays given</th><th class="num">Finished trays</th>
                        <th class="num" title="Day finished above the day target, added up">Bonus trays</th><th class="num" title="Days with bonus trays">Bonus days</th>
                        <th class="num" title="Target trays not finished">Short trays</th><th class="num">Plants grafted</th><th class="num" title="Days with no target in Set Grafting Target: no bonus counted">Days without target</th>
                    </tr>
                </thead>
                <tbody id="gfBody"><tr><td colspan="13" class="gf-empty">Loading…</td></tr></tbody>
                <tfoot id="gfFoot"></tfoot>
            </table>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script src="<?php echo gf_asset('js/bonus_report.js'); ?>"></script>
