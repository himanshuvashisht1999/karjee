<?php
/** Tray popup (js/gc_traymodal.js): tray QR -> order + check found -> count by camera or by hand. Used by scan.php. */
?>
<!-- Tray popup: scan the tray QR -> its order and check are found (a check is started when none is open) ->
     count the tray right here (camera or by hand) -> Save & next tray goes back to the QR. (js/gc_traymodal.js) -->
<div class="modal fade gc-modal" id="trayPop" tabindex="-1" role="dialog" aria-labelledby="tpTitle" data-backdrop="static">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="tpTitle">Scan tray</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <div class="tp-head" id="tpHead" style="display:none"></div>

                <?php include __DIR__ . '/qr_step.php'; ?>

                <?php include __DIR__ . '/cam_panel.php'; ?>

                <!-- Count by hand -->
                <div id="tpForm" style="display:none">
                    <div class="gc-counts">
                        <div class="c-total">
                            <label for="tpTotal">Total cavities</label>
                            <input type="number" class="form-control" id="tpTotal" min="1" max="1000" inputmode="numeric">
                        </div>
                        <div class="c-germ">
                            <label for="tpGerm">Germinated</label>
                            <input type="number" class="form-control" id="tpGerm" min="0" inputmode="numeric">
                            <div class="gc-step"><button type="button" class="btn btn-light" data-tp-step="tpGerm" data-by="-1">&minus;1</button><button type="button" class="btn btn-light" data-tp-step="tpGerm" data-by="1">+1</button></div>
                        </div>
                        <div class="c-fail">
                            <label for="tpFail">Failed</label>
                            <input type="number" class="form-control" id="tpFail" min="0" inputmode="numeric">
                            <div class="gc-step"><button type="button" class="btn btn-light" data-tp-step="tpFail" data-by="-1">&minus;1</button><button type="button" class="btn btn-light" data-tp-step="tpFail" data-by="1">+1</button></div>
                        </div>
                    </div>
                    <div class="hint text-center">Type germinated <b>or</b> failed; the other is filled in.</div>
                    <div class="gc-live" id="tpLive"></div>
                    <div class="tp-photo">
                        <span class="tp-photo-lbl">Tray photo <span class="muted">(optional)</span></span>
                        <button type="button" class="btn btn-light btn-sm" id="tpTake"><i class="fa fa-camera"></i> Take photo</button>
                        <label for="tpUpload" class="btn btn-light btn-sm mb-0"><i class="fa fa-image"></i> Upload</label>
                        <input type="file" id="tpUpload" accept="image/*" class="d-none">
                        <input type="file" id="tpCapture" accept="image/*" capture="environment" class="d-none">
                        <span class="tp-photo-prev" id="tpPhotoPrev" style="display:none">
                            <img id="tpPhotoImg" class="tp-thumb" alt="Tray photo">
                            <button type="button" class="btn btn-link btn-sm text-danger p-0" id="tpPhotoDel" title="Remove photo">&times;</button>
                        </span>
                    </div>
                    <div id="tpCamBox" class="mt-2" style="display:none"></div>
                    <input type="text" class="form-control form-control-sm mt-2" id="tpRemark" maxlength="500" placeholder="Remark (optional)">
                    <?php if (GC_CAMERA_COUNT): ?>
                    <div class="text-center mt-1"><button type="button" class="btn btn-link btn-sm" id="tpUseCamera"><i class="fa fa-camera"></i> Count with camera instead</button></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="modal-footer" id="tpFooter" style="display:none">
                <button type="button" class="btn btn-gc-outline" id="tpSaveClose">Save &amp; close</button>
                <button type="button" class="btn btn-gc" id="tpSaveNext"><i class="fa fa-qrcode"></i> Save &amp; next tray</button>
            </div>
        </div>
    </div>
</div>

