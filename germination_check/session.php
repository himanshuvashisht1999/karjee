<?php
include('../header.php');
include_once('functions/gc_functions.php');
$sid = isset($_GET['id']) ? (int) $_GET['id'] : 0;
?>
<link rel="stylesheet" href="<?php echo gc_asset('css/germination.css'); ?>">

<div class="gc-page" id="gcSession" data-id="<?php echo $sid; ?>">

    <div class="gc-head">
        <div class="title">
            <a href="<?php echo gc_h(gc_link('index.php')); ?>" class="gc-back"><i class="fa fa-arrow-left"></i> Orders</a>
            <h4 id="hTitle">Germination check</h4>
            <span id="hStatus"></span>
            <span class="sub" id="hSub"></span>
        </div>
        <div class="actions">
            <button type="button" class="btn btn-light btn-sm" id="btnLog"><i class="fa fa-history"></i><span class="hide-phone"> History</span></button>
            <button type="button" class="btn btn-light btn-sm" id="btnExport"><i class="fa fa-file-excel"></i><span class="hide-phone"> Download</span></button>
        </div>
    </div>

    <div class="gc-card">
        <div class="gc-info" id="infoStrip"><span class="muted">Loading&hellip;</span></div>
        <div class="gc-progress-row">
            <div class="gc-progress"><div class="bar" id="progBar" style="width:0"></div></div>
            <div class="gc-progress-txt" id="progTxt"></div>
        </div>
    </div>

    <div class="gc-tiles">
        <div class="gc-tile t-slate"><div class="ic"><i class="fa fa-th"></i></div>
            <div><div class="lbl">Trays checked</div><div class="val" id="tTrays">0</div></div></div>
        <div class="gc-tile t-blue"><div class="ic"><i class="fa fa-border-all"></i></div>
            <div><div class="lbl">Cavities checked</div><div class="val" id="tCav">0</div></div></div>
        <div class="gc-tile t-green"><div class="ic"><i class="fa fa-seedling"></i></div>
            <div><div class="lbl">Germinated</div><div class="val" id="tGerm">0</div></div></div>
        <div class="gc-tile t-red"><div class="ic"><i class="fa fa-times"></i></div>
            <div><div class="lbl">Failed</div><div class="val" id="tFail">0</div></div></div>
        <div class="gc-tile t-teal"><div class="ic"><i class="fa fa-percentage"></i></div>
            <div><div class="lbl">Germination % / Failure %</div><div class="val" id="tPct">-</div></div></div>
        <div class="gc-tile t-amber"><div class="ic"><i class="fa fa-leaf"></i></div>
            <div><div class="lbl" title="Cavities sown in the whole order x germination %">Expected good plants in order</div><div class="val" id="tEst">-</div></div></div>
    </div>

    <div class="gc-actionbar" id="actionBar">
        <?php if (GC_CAMERA_COUNT): ?>
        <button type="button" class="btn btn-gc" id="btnCamera"><i class="fa fa-camera"></i> Scan tray</button>
        <button type="button" class="btn btn-gc-outline" id="btnAdd"><i class="fa fa-keyboard"></i> Add by hand</button>
        <?php else: ?>
        <button type="button" class="btn btn-gc" id="btnAdd"><i class="fa fa-qrcode"></i> Scan tray</button>
        <?php endif; ?>
        <span class="spacer"></span>
        <button type="button" class="btn btn-gc" id="btnFinish"><i class="fa fa-check"></i> Finish check</button>
        <button type="button" class="btn btn-gc-outline" id="btnReopen" style="display:none"><i class="fa fa-redo"></i> Reopen</button>
        <button type="button" class="btn btn-gc-red" id="btnCancel"><i class="fa fa-ban"></i> Cancel check</button>
    </div>

    <div class="gc-card">
        <div class="gc-card-title"><span>Checked trays</span><span class="muted" id="trayCount"></span></div>
        <div class="gc-table-wrap gc-desk">
            <table class="gc-table">
                <thead>
                    <tr>
                        <th class="num">Tray</th><th>Tray QR</th><th class="num">Cavities</th><th class="num">Germinated</th><th class="num">Failed</th>
                        <th class="num">Germination %</th><th>How entered</th><th>Photo</th><th>Remarks</th><th>Entered by</th><th class="acts"></th>
                    </tr>
                </thead>
                <tbody id="trayBody"><tr><td colspan="11" class="gc-empty">Loading&hellip;</td></tr></tbody>
                <tfoot id="trayFoot"></tfoot>
            </table>
        </div>
        <div class="gc-cards gc-phone" id="trayCards"></div>
    </div>

    <div class="gc-card" id="trendCard" style="display:none">
        <div class="gc-card-title"><span>All checks of this order</span></div>
        <div class="gc-card-body"><div class="gc-trend" id="trend"></div></div>
    </div>
</div>

<!-- Add / change a tray -->
<div class="modal fade gc-modal" id="trayModal" tabindex="-1" role="dialog" aria-labelledby="trayModalTitle" data-backdrop="static">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form id="trayForm" autocomplete="off" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="trayModalTitle">Add tray</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="eId" value="0">
                    <input type="hidden" id="eAutoTotal" value="">
                    <input type="hidden" id="eAutoGerm" value="">

                    <?php include __DIR__ . '/includes/qr_step.php'; ?>

                    <?php include __DIR__ . '/includes/cam_panel.php'; ?>

                    <div id="formPanel">
                    <div class="gc-qrline" id="eQrLine"></div>
                    <div class="text-right mb-2">
                        <?php if (GC_CAMERA_COUNT): ?>
                        <button type="button" class="btn btn-gc-outline btn-sm" id="btnCountPhoto"><i class="fa fa-camera"></i> Count with camera</button>
                        <?php endif; ?>
                    </div>

                    <div class="gc-counts">
                        <div class="c-total">
                            <label for="eTotal">Total cavities <span class="req">*</span></label>
                            <input type="number" class="form-control" id="eTotal" min="1" max="1000" inputmode="numeric">
                        </div>
                        <div class="c-germ">
                            <label for="eGerm">Germinated <span class="req">*</span></label>
                            <input type="number" class="form-control" id="eGerm" min="0" inputmode="numeric">
                            <div class="gc-step"><button type="button" class="btn btn-light" data-step="eGerm" data-by="-1">&minus;1</button><button type="button" class="btn btn-light" data-step="eGerm" data-by="1">+1</button></div>
                        </div>
                        <div class="c-fail">
                            <label for="eFail">Failed <span class="req">*</span></label>
                            <input type="number" class="form-control" id="eFail" min="0" inputmode="numeric">
                            <div class="gc-step"><button type="button" class="btn btn-light" data-step="eFail" data-by="-1">&minus;1</button><button type="button" class="btn btn-light" data-step="eFail" data-by="1">+1</button></div>
                        </div>
                    </div>
                    <div class="hint text-center">Type germinated <b>or</b> failed; the other one is filled for you.</div>
                    <div class="gc-live" id="eLive"></div>
                    <div class="hint text-center" id="eAutoNote" style="display:none"></div>

                    <div class="form-group mt-3">
                        <label for="ePhoto">Tray photo</label>
                        <div class="tp-photo">
                            <button type="button" class="btn btn-light btn-sm" id="eTake"><i class="fa fa-camera"></i> Take photo</button>
                            <label for="ePhoto" class="btn btn-light btn-sm mb-0"><i class="fa fa-image"></i> Upload</label>
                        </div>
                        <input type="file" id="ePhoto" accept="image/*" class="d-none">
                        <input type="file" id="eCapture" accept="image/*" capture="environment" class="d-none">
                        <div id="eCamBox" class="mt-2" style="display:none"></div>
                        <div class="hint">Optional. Take it from straight above the tray.</div>
                        <div class="gc-photo-prev" id="ePhotoPrev">
                            <img alt="Tray photo" id="ePhotoImg">
                            <div><button type="button" class="btn btn-link btn-sm text-danger p-0" id="btnRemovePhoto">Remove photo</button></div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="eRemarks">Remarks</label>
                        <input type="text" class="form-control" id="eRemarks" maxlength="500" placeholder="Optional">
                    </div>
                    </div><!-- /formPanel -->
                </div>
                <div class="modal-footer" id="trayFooter">
                    <button type="button" class="btn btn-light" data-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-gc-outline" id="btnSaveNext">Save &amp; add next</button>
                    <button type="submit" class="btn btn-gc" id="btnSave">Save tray</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- History -->
<div class="modal fade gc-modal" id="logModal" tabindex="-1" role="dialog" aria-labelledby="logModalTitle">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="logModalTitle">History of this check</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body p-0">
                <div class="gc-table-wrap">
                    <table class="gc-table"><thead><tr><th>When</th><th>Who</th><th>What</th><th>Details</th></tr></thead>
                        <tbody id="logBody"></tbody></table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Photo viewer -->
<div class="modal fade gc-modal" id="photoModal" tabindex="-1" role="dialog" aria-label="Tray photo">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="photoTitle">Tray photo</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body text-center"><img id="photoBig" alt="Tray photo" style="max-width:100%;max-height:75vh"></div>
        </div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo gc_asset('js/gc_common.js'); ?>"></script>
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="<?php echo gc_asset('js/gc_qr.js'); ?>"></script>
<script src="<?php echo gc_asset('js/gc_photo.js'); ?>"></script>
<script src="<?php echo gc_asset('js/gc_camera.js'); ?>"></script>
<script src="<?php echo gc_asset('js/gc_session.js'); ?>"></script>
