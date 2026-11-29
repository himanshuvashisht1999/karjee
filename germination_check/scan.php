<?php
include('../header.php');
include_once('functions/gc_functions.php');
$sid = isset($_GET['id']) ? (int) $_GET['id'] : 0;
?>
<link rel="stylesheet" href="<?php echo gc_asset('css/germination.css'); ?>">

<div class="gc-page" id="gcScan" data-id="<?php echo $sid; ?>">

    <div class="gc-head">
        <div class="title">
            <a href="<?php echo gc_h(gc_link('index.php')); ?>" class="gc-back"><i class="fa fa-arrow-left"></i> Orders</a>
            <h4>Scan trays</h4>
            <span class="sub">Scan a tray QR and count it. Every bed of the order needs <?php echo GC_MIN_PERCENT; ?>% of its trays, then finish the check.</span>
        </div>
    </div>

    <div class="gc-scanbar sp-bar">
        <?php if (GC_CAMERA_COUNT): ?>
        <button type="button" class="btn btn-gc" id="btnScanTray"><i class="fa fa-camera"></i> Scan tray</button>
        <button type="button" class="btn btn-gc-outline" id="btnHandTray"><i class="fa fa-keyboard"></i> Add by hand</button>
        <?php else: ?>
        <button type="button" class="btn btn-gc sp-one" id="btnHandTray"><i class="fa fa-qrcode"></i> Scan tray</button>
        <span class="hint">Scan the tray QR, then type how many germinated and failed.</span>
        <?php endif; ?>
    </div>

    <div class="gc-card sp-empty" id="spEmpty">
        <div class="gc-card-body text-center">
            <div class="sp-empty-ic"><i class="fa fa-qrcode"></i></div>
            <b>Scan a tray to start.</b>
            <div class="muted">The tray's production order, its beds and the trays already scanned show here.</div>
        </div>
    </div>

    <div id="spOrder" style="display:none">
        <div class="gc-card">
            <div class="gc-card-body sp-order">
                <div class="sp-order-top">
                    <div>
                        <div class="sp-order-no"><span class="mono" id="spOrderNo"></span> <span class="muted" id="spPart"></span></div>
                        <div id="spProduct"></div>
                        <div class="muted" id="spMeta"></div>
                    </div>
                    <div class="sp-order-check" id="spCheck"></div>
                </div>
                <div class="sp-totals" id="spTotals"></div>
                <div class="gc-progress-row px-0 pb-0 pt-2">
                    <div class="gc-progress"><div class="bar" id="spBar" style="width:0"></div></div>
                    <div class="gc-progress-txt" id="spBarTxt"></div>
                </div>
                <div class="sp-finish">
                    <button type="button" class="btn btn-gc btn-block" id="btnFinish"><i class="fa fa-check"></i> Finish check</button>
                    <div class="hint text-center" id="spFinishHint"></div>
                </div>
            </div>
        </div>

        <div class="gc-card">
            <div class="gc-card-title"><span><i class="fa fa-th-large"></i> Beds of this order: <?php echo GC_MIN_PERCENT; ?>% of each</span><span class="muted" id="spBedCount"></span></div>
            <div class="sp-beds" id="spBeds"></div>
        </div>

        <div class="gc-card">
            <div class="gc-card-title"><span><i class="fa fa-list"></i> Trays scanned in this check</span>
                <a class="btn btn-light btn-sm" id="spFullLink" href="#">Open check page</a></div>
            <div class="sp-trays" id="spTrays"></div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/tray_popup.php'; ?>

<?php include('../footer.php'); ?>
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="<?php echo gc_asset('js/gc_common.js'); ?>"></script>
<script src="<?php echo gc_asset('js/gc_qr.js'); ?>"></script>
<script src="<?php echo gc_asset('js/gc_photo.js'); ?>"></script>
<script src="<?php echo gc_asset('js/gc_camera.js'); ?>"></script>
<script src="<?php echo gc_asset('js/gc_traymodal.js'); ?>"></script>
<script src="<?php echo gc_asset('js/gc_scan.js'); ?>"></script>
