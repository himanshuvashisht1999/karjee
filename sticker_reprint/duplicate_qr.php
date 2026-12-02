<?php
// Duplicate Tray QR: not in the sidebar menu, open by URL (sticker_reprint/duplicate_qr.php).
include('../header.php');
$srv = function (string $rel): string {
    $full = dirname(__DIR__) . '/' . $rel;
    return '../' . $rel . '?v=' . (is_file($full) ? filemtime($full) : time());
};
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($srv('procurement/css/procurement.css')); ?>">
<link rel="stylesheet" href="<?php echo htmlspecialchars($srv('sticker_reprint/css/sticker_reprint.css')); ?>">

<div class="proc-page" id="dqPage">

    <div class="proc-head">
        <div>
            <h4>Duplicate Tray QR in Polyhouse</h4>
            <div class="sub">Tray QR codes that are saved more than once in polyhouse plant details.</div>
        </div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="dqFind">Find</label>
                <input type="search" class="form-control" id="dqFind" placeholder="Tray code, production order or seed" autocomplete="off">
            </div>
            <div class="pf-field sr-f-date">
                <label for="dqShow">Show</label>
                <select class="form-control" id="dqShow">
                    <option value="">All</option>
                    <option value="same">Same production order</option>
                    <option value="diff">Different production orders</option>
                </select>
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" id="dqClear">Clear</button>
                <button type="button" class="btn btn-light btn-sm" id="dqRefresh" title="Refresh"><i class="fa fa-refresh"></i></button>
            </div>
        </div>
        <div class="sr-orders-info" id="dqInfo">Loading...</div>
        <div class="proc-table-wrap sr-codes-wrap dq-wrap">
            <table class="table proc-table sr-table">
                <thead><tr>
                    <th class="sr-no">Sr.</th><th>Tray code</th><th class="text-end">Times</th><th>Production order</th>
                    <th>Seed</th><th>Bed</th><th>Status</th><th>Planted date</th><th>Entry by</th><th>Entry at</th><th class="text-end">Row id</th>
                </tr></thead>
                <tbody id="dqRows"><tr><td colspan="11" class="proc-empty">Loading...</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo htmlspecialchars($srv('sticker_reprint/js/duplicate_qr.js')); ?>"></script>
