<?php
/* Grafting Process > Set Target (user, 2026-12-10): day target = trays ONE labour must finish, per grafting unit (its location) and date.
   Copy of the old Grafting Module > Set Grafting Target, same table krf_grafting_target_daily, so both see the same targets.
   Used by the Allocate page (Today's target, 5-day history) and the Bonus Report. */
include('../header.php');
include_once('functions/graft_functions.php');
?>
<link rel="stylesheet" href="<?php echo gf_asset('css/grafting.css'); ?>">

<div class="gf-page" id="gfTargetPage" data-projectid="<?php echo (int) $projectid; ?>">

    <div class="gf-head">
        <div class="t"><h4><i class="fa fa-bullseye"></i> Set Target</h4>
            <span class="muted">Trays one labour must finish in a day, per grafting unit. Bonus = trays done − target.</span></div>
        <button type="button" class="btn btn-gf" id="tNew"><i class="fa fa-plus-square"></i> New Target</button>
    </div>

    <div class="gf-card">
        <div class="gf-bar">
            <div class="gf-field">
                <label for="fFrom">From</label>
                <input type="date" class="form-control" id="fFrom" data-wf="today" value="<?php echo date('Y-m-01'); ?>">
            </div>
            <div class="gf-field">
                <label for="fTo">To</label>
                <input type="date" class="form-control" id="fTo" value="<?php echo date('Y-m-t'); ?>">
            </div>
            <div class="gf-field">
                <label for="fUnit">Grafting unit</label>
                <select class="form-control" id="fUnit"><option value="">All grafting units</option></select>
            </div>
        </div>
        <div class="gf-count" id="gfCount"></div>
        <div class="gf-table-wrap">
            <table class="gf-table gp-table gx-list">
                <thead>
                    <tr><th class="num">Sr.</th><th>Date</th><th>Day</th><th>Grafting unit</th><th>Location</th>
                        <th class="num">Target trays / labour</th><th>Tray</th><th>Set by</th><th></th></tr>
                </thead>
                <tbody id="gfBody"><tr><td colspan="9" class="gf-empty">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>
</div>
<!-- New / Change target (popup, like Grafting Module > Set Grafting Target > New Target) -->
<div class="modal fade gf-modal" id="tModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="tTitle">New Grafting Target</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="tUnit">Grafting unit <span class="text-danger">*</span></label>
                    <select class="form-control" id="tUnit"><option value="">Select grafting unit</option></select>
                </div>
                <div class="form-row">
                    <div class="form-group col-6">
                        <label for="tFrom">Target date <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" id="tFrom" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="form-group col-6">
                        <label for="tTo">End date <small class="muted">(for many days)</small></label>
                        <input type="date" class="form-control" id="tTo" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label class="mb-0"><input type="checkbox" id="tSkipTue"> Skip Tuesdays (weekly off)</label>
                </div>
                <div class="form-row">
                    <div class="form-group col-8">
                        <label for="tTray">Tray used for grafting</label>
                        <select class="form-control" id="tTray"></select>
                    </div>
                    <div class="form-group col-4">
                        <label for="tPpt">Plants / tray</label>
                        <input type="number" class="form-control" id="tPpt" min="0" step="1">
                    </div>
                </div>
                <div class="form-group mb-1">
                    <label for="tTrays"><b>Target trays per labour</b> <span class="text-danger">*</span></label>
                    <input type="number" class="form-control form-control-lg" id="tTrays" min="1" step="1" placeholder="e.g. 15">
                </div>
                <div class="muted" id="tHint"></div>
                <div class="gf-msg gf-warn mt-1" id="tMsg"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-dismiss="modal">Close</button>
                <button type="button" class="btn btn-gf" id="tSave"><i class="fa fa-save"></i> Save Daily Grafting Target</button>
            </div>
        </div>
    </div>
</div>
<div id="gfToast"></div>

<?php include('../footer.php'); ?>
<script src="<?php echo gf_asset('js/grafting_common.js'); ?>"></script>
<script src="<?php echo gf_asset('js/target.js'); ?>"></script>
