<?php
include('../header.php');
include_once('functions/gc_functions.php');
?>
<link rel="stylesheet" href="<?php echo gc_asset('css/germination.css'); ?>">

<div class="gc-page" id="gcReport">

    <div class="gc-head">
        <div class="title">
            <h4>Germination by Order</h4>
            <span class="sub">Scan any tray's QR: its order and check are found by themselves. Each check needs at least <?php echo GC_MIN_PERCENT; ?>% of the trays.</span>
        </div>
        <div class="actions">
            <a class="btn btn-light btn-sm" href="<?php echo gc_h(gc_link('checks.php')); ?>"><i class="fa fa-list"></i> All checks</a>
        </div>
    </div>

    <div class="gc-scanbar">
        <a class="btn btn-gc" href="<?php echo gc_h(gc_link('scan.php')); ?>"><i class="fa fa-camera"></i> Scan tray</a>
        <span class="hint">Opens the scan page: scan each tray QR, type germinated and failed, and see every bed of the order until each bed has 10%.</span>
    </div>

    <div class="gc-tiles">
        <div class="gc-tile t-slate" data-quick=""><div class="ic"><i class="fa fa-seedling"></i></div>
            <div><div class="lbl">Orders</div><div class="val" id="tAll">0</div></div></div>
        <div class="gc-tile t-red" data-quick="not_checked"><div class="ic"><i class="fa fa-exclamation-circle"></i></div>
            <div><div class="lbl">Not checked</div><div class="val" id="tNot">0</div></div></div>
        <div class="gc-tile t-amber" data-quick="progress"><div class="ic"><i class="fa fa-hourglass-half"></i></div>
            <div><div class="lbl">In progress</div><div class="val" id="tProg">0</div></div></div>
        <div class="gc-tile t-green" data-quick="checked"><div class="ic"><i class="fa fa-check"></i></div>
            <div><div class="lbl">Checked</div><div class="val" id="tDone">0</div></div></div>
        <div class="gc-tile t-red" data-quick="low"><div class="ic"><i class="fa fa-arrow-down"></i></div>
            <div><div class="lbl">Low (below <?php echo GC_LOW_PCT; ?>%)</div><div class="val" id="tLow">0</div></div></div>
        <div class="gc-tile t-teal"><div class="ic"><i class="fa fa-percentage"></i></div>
            <div><div class="lbl">Average germination</div><div class="val" id="tAvg">-</div></div></div>
    </div>

    <div class="gc-card">
        <div class="gc-filters">
            <div class="f gc-pick">
                <label for="fOrder">Order no</label>
                <select class="form-control" id="fOrder"><option value=""></option></select>
            </div>
            <div class="f gc-pick">
                <label for="fClient">Client</label>
                <select class="form-control" id="fClient"><option value=""></option></select>
            </div>
            <div class="f gc-pick gc-pick-wide">
                <label for="fProduct">Product</label>
                <select class="form-control" id="fProduct"><option value=""></option></select>
            </div>
            <button type="button" class="btn btn-light btn-sm gc-phone-btn" id="btnMoreF"><i class="fa fa-filter"></i> Filters</button>
            <div class="f gc-more">
                <label for="fState">Status</label>
                <select class="form-control" id="fState">
                    <option value="">All</option>
                    <option value="not_checked">Not checked</option>
                    <option value="progress">In progress</option>
                    <option value="checked">Checked</option>
                    <option value="low">Low germination</option>
                </select>
            </div>
            <div class="f gc-more">
                <label for="fGerm">Germination %</label>
                <select class="form-control" id="fGerm">
                    <option value="">All</option>
                    <option value="95-101">95% and above</option>
                    <option value="90-95">90% to 95%</option>
                    <option value="80-90">80% to 90%</option>
                    <option value="70-80">70% to 80%</option>
                    <option value="50-70">50% to 70%</option>
                    <option value="0-50">Below 50%</option>
                </select>
            </div>
            <div class="f gc-more">
                <label for="fFail">Failure %</label>
                <select class="form-control" id="fFail">
                    <option value="">All</option>
                    <option value="0-5">Below 5%</option>
                    <option value="5-10">5% to 10%</option>
                    <option value="10-20">10% to 20%</option>
                    <option value="20-30">20% to 30%</option>
                    <option value="30-50">30% to 50%</option>
                    <option value="50-101">50% and above</option>
                </select>
            </div>
            <div class="f gc-more">
                <label for="fFrom">Sown from</label>
                <input type="date" class="form-control" id="fFrom" value="<?php echo date('Y-m-d', strtotime('-60 days')); ?>">
            </div>
            <div class="f gc-more">
                <label for="fTo">Sown to</label>
                <input type="date" class="form-control" id="fTo" max="<?php echo date('Y-m-d'); ?>">
            </div>
            <div class="fa-btns gc-more">
                <button type="button" class="btn btn-light btn-sm" id="btnClear">Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport"><i class="fa fa-file-excel"></i><span class="hide-phone"> Download</span></button>
            </div>
        </div>
        <div class="gc-count" id="fCount">Loading&hellip;</div>
        <div class="gc-table-wrap gc-desk">
            <table class="gc-table">
                <thead>
                    <tr>
                        <th class="num">Sr.</th><th>Sown on</th><th>Order no</th><th>Client order</th><th>Client</th><th>Product</th><th>Part</th>
                        <th class="num">Trays</th><th>Checks (day after sowing: germination)</th><th>Last check</th><th class="num">Germination %</th>
                        <th class="num">Failure %</th><th class="num">Expected good plants</th><th>Status</th><th class="acts"></th>
                    </tr>
                </thead>
                <tbody id="repBody"><tr><td colspan="15" class="gc-empty">Loading&hellip;</td></tr></tbody>
            </table>
        </div>
        <div class="gc-cards gc-phone" id="repCards"></div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo gc_asset('js/gc_common.js'); ?>"></script>
<script src="<?php echo gc_asset('js/gc_report.js'); ?>"></script>
