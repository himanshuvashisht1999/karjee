<?php
/**
 * Step 1 of counting a tray: read the tray QR (phone camera) or type it. Used by index.php and session.php.
 * Driven by js/gc_qr.js (window.GCQr). $qrAllowSkip = true shows "This tray has no QR label".
 */
$qrAllowSkip = !empty($qrAllowSkip);
?>
<div id="qrStep" class="gc-qrstep" style="display:none">
    <div class="cam-step-title"><i class="fa fa-qrcode"></i> Scan the tray QR</div>
    <div id="qrReader" class="gc-qr-box"></div>
    <div class="gc-warn mt-2" id="qrCamMsg" style="display:none"></div>
    <label for="qrInput" class="mt-2 mb-1">Or type the tray QR</label>
    <div class="input-group">
        <input type="text" class="form-control mono text-uppercase" id="qrInput" maxlength="100" placeholder="e.g. BYL429" autocomplete="off">
        <div class="input-group-append">
            <button type="button" class="btn btn-gc" id="qrFind">Find</button>
        </div>
    </div>
    <div class="hint" id="qrMsg"></div>
    <div id="qrResult"></div>
    <?php if ($qrAllowSkip): ?>
        <div class="text-center mt-2"><button type="button" class="btn btn-link btn-sm" id="qrSkip">This tray has no QR label</button></div>
    <?php endif; ?>
</div>
