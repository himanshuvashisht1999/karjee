<?php
// Polyhouse Location Errors: not in the sidebar menu, open by URL (polyhousetracking/data_errors.php?k=...).
// Lists trays whose location is wrong for their polyhouse, with a Fix location button per group.
include('../header.php');
$srv = function (string $rel): string {
    $full = dirname(__DIR__) . '/' . $rel;
    return '../' . $rel . '?v=' . (is_file($full) ? filemtime($full) : time());
};
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($srv('procurement/css/procurement.css')); ?>">
<style>
    #dePage .de-tiles .proc-tile { cursor: pointer; }
    #dePage .de-tiles .proc-tile.on { border-color: #2e7d32; box-shadow: 0 0 0 2px #c8e6c9; }
    #dePage .de-tiles .proc-tile .hint { color: #4b5563; font-size: 12px; }
    #dePage .de-info { color: #111827; font-size: 13px; padding: 2px 2px 8px; }
    #dePage .de-wrap { max-height: 640px; overflow: auto; }
    #dePage .de-wrap thead th { position: sticky; top: 0; z-index: 1; }
    #dePage .de-err { display: inline-block; background: #fdecea; color: #b42318; border-radius: 4px; padding: 1px 6px; margin: 1px 2px 1px 0; font-size: 12px; font-weight: 600; white-space: nowrap; }
    #dePage .de-bad { color: #b42318; font-weight: 700; }
    #dePage .de-exp { color: #2e7d32; font-weight: 700; }
    #dePage tr.de-group { cursor: pointer; }
    #dePage tr.de-open td { background: #f1f8f1; }
    #dePage tr.de-detail > td { background: #fafafa; padding: 8px 12px 12px 36px; }
    #dePage .de-trays { width: auto; min-width: 60%; margin: 0; }
    #dePage .de-trays th, #dePage .de-trays td { padding: 3px 10px !important; font-size: 12px; }
    #dePage .de-caret { color: #6b7280; width: 14px; display: inline-block; }
    #dePage td, #dePage th { white-space: nowrap; }
    #dePage .btn.de-fix { padding: 2px 10px; font-size: 12px; font-weight: 600; background: #2e7d32; border-color: #2e7d32; color: #fff; margin: 1px 0; }
    #dePage .btn.de-fix:hover { background: #1b5e20; color: #fff; }
    #dePage .btn.de-fix:disabled { opacity: .6; }
</style>

<div class="proc-page" id="dePage">

    <div class="proc-head">
        <div>
            <h4>Polyhouse Location Errors</h4>
            <div class="sub">Trays whose saved location is not the location of their polyhouse. Use Fix location to correct a group.</div>
        </div>
    </div>

    <div class="proc-tiles de-tiles" id="deTiles"></div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="deFind">Find</label>
                <input type="search" class="form-control" id="deFind" placeholder="Order, product, polyhouse, bed or location" autocomplete="off">
            </div>
            <div class="pf-field" style="flex:0 1 250px;min-width:200px;">
                <label for="deType">Error</label>
                <select class="form-control" id="deType"><option value="">All location errors</option></select>
            </div>
            <div class="pf-field" style="flex:0 1 200px;min-width:180px;">
                <label for="deScope">Trays</label>
                <select class="form-control" id="deScope">
                    <option value="">Still in polyhouse</option>
                    <option value="all">All rows (also dispatched / removed)</option>
                </select>
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" id="deClear">Clear</button>
                <button type="button" class="btn btn-light btn-sm" id="deRefresh" title="Refresh"><i class="fa fa-refresh"></i></button>
            </div>
        </div>
        <div class="de-info" id="deInfo">Loading...</div>
        <div class="proc-table-wrap de-wrap">
            <table class="table proc-table">
                <thead><tr>
                    <th class="text-end">Sr.</th><th>Error</th><th>Saved location</th><th>Should be</th><th>Polyhouse</th><th>Bed</th>
                    <th>Order</th><th>Product</th><th>Status</th><th class="text-end">Trays</th><th>Fix</th>
                </tr></thead>
                <tbody id="deRows"><tr><td colspan="11" class="proc-empty">Loading...</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo htmlspecialchars($srv('polyhousetracking/js/data_errors.js')); ?>"></script>
