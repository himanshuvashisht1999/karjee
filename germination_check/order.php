<?php
include('../header.php');
include_once('functions/gc_functions.php');
$order = isset($_GET['order']) ? (string) $_GET['order'] : '';
$part = isset($_GET['part']) ? (string) $_GET['part'] : '';
?>
<link rel="stylesheet" href="<?php echo gc_asset('css/germination.css'); ?>">

<div class="gc-page" id="gcOrder" data-order="<?php echo gc_h($order); ?>" data-part="<?php echo gc_h($part); ?>">

    <div class="gc-head">
        <div class="title">
            <a href="<?php echo gc_h(gc_link('index.php')); ?>" class="gc-back"><i class="fa fa-arrow-left"></i> Orders</a>
            <h4 id="oTitle"><?php echo gc_h($order); ?></h4>
            <span class="sub" id="oSub"></span>
        </div>
    </div>

    <div class="gc-card">
        <div class="gc-info" id="oInfo"><span class="muted">Loading&hellip;</span></div>
    </div>

    <div class="gc-tiles" id="oTiles" style="display:none">
        <div class="gc-tile t-teal"><div class="ic"><i class="fa fa-seedling"></i></div>
            <div><div class="lbl">Germination (last finished check)</div><div class="val" id="tGerm">-</div></div></div>
        <div class="gc-tile t-red"><div class="ic"><i class="fa fa-times"></i></div>
            <div><div class="lbl">Failure</div><div class="val" id="tFail">-</div></div></div>
        <div class="gc-tile t-amber"><div class="ic"><i class="fa fa-leaf"></i></div>
            <div><div class="lbl">Expected good plants</div><div class="val" id="tEst">-</div></div></div>
        <div class="gc-tile t-slate"><div class="ic"><i class="fa fa-list"></i></div>
            <div><div class="lbl">Checks</div><div class="val" id="tChecks">0</div></div></div>
    </div>

    <div class="gc-actionbar">
        <button type="button" class="btn btn-gc" id="btnNewCheck"><i class="fa fa-plus"></i> Start new check</button>
    </div>
    <div class="gc-warn mb-2" id="oOpenNote" style="display:none"></div>

    <div class="gc-card">
        <div class="gc-card-title"><span>Germination checks of this order</span><span class="muted" id="oCount"></span></div>
        <div class="gc-table-wrap gc-desk">
            <table class="gc-table">
                <thead>
                    <tr>
                        <th class="num">Check</th><th>Check date</th><th class="num">Day after sowing</th><th>Trays checked (minimum 10%)</th>
                        <th class="num">Germinated</th><th class="num">Failed</th><th class="num">Germination %</th><th class="num">Failure %</th>
                        <th>Status</th><th>Started by</th><th class="acts"></th>
                    </tr>
                </thead>
                <tbody id="oBody"><tr><td colspan="11" class="gc-empty">Loading&hellip;</td></tr></tbody>
            </table>
        </div>
        <div class="gc-cards gc-phone" id="oCards"></div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo gc_asset('js/gc_common.js'); ?>"></script>
<script src="<?php echo gc_asset('js/gc_order.js'); ?>"></script>
