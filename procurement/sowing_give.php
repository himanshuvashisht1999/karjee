<?php
include('../header.php');
include_once('functions/proc_functions.php');
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">
<style>
    .sg-state { font-size: 12px; font-weight: 700; padding: 2px 9px; border-radius: 999px; border: 1px solid transparent; white-space: nowrap; }
    .sg-state.given { background: #e8f5e9; color: #1b5e20; border-color: #a5d6a7; }
    .sg-state.part { background: #fff8e1; color: #8a5a00; border-color: #ffe08a; }
    .sg-state.none { background: #f3f4f6; color: #1f2937; border-color: #d1d5db; }
    .sg-state.nocount { background: #fff4e0; color: #9a4b00; border-color: #f6cf8f; }
    .late-tag { display: inline-block; margin-left: 6px; font-size: 11px; font-weight: 700; color: #fff; background: #c62828; padding: 1px 7px; border-radius: 999px; white-space: nowrap; }
    tr.is-late td { background: #fff5f5 !important; }
    tr.is-late td.due { color: #b71c1c; font-weight: 700; }
    tr.is-given td { color: #4b5563; }
    td.qty-big { font-weight: 700; }
    .po-chip { display: inline-block; margin: 1px 4px 1px 0; padding: 0 7px; border-radius: 6px; background: #e3f0fc; color: #0d3c78 !important; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .range-btns .btn { padding: 4px 10px; }
    .range-btns .btn.active { background: #1b5e20 !important; color: #fff !important; border-color: #1b5e20 !important; }
    #giveModal .table td { vertical-align: middle !important; padding: 5px 8px !important; }
    #giveModal .q { width: 90px; }
    #giveModal .warn { color: #b71c1c; font-size: 12px; font-weight: 600; }
    #giveModal .take { display: flex; align-items: center; gap: 6px; margin: 2px 0; }
    #giveModal .take .g-loc { min-width: 190px; height: 30px; padding: 2px 6px; }
    #giveModal .take .st { font-size: 12.5px; font-weight: 600; white-space: nowrap; }
    #giveModal .take .q { width: 72px; height: 30px; }
    #giveModal .g-to { min-width: 140px; height: 32px; }
    #giveModal .g-to.is-invalid { border-color: #c62828; }
    #sgPage .pf-bar .pf-field:first-child { flex: 0 0 auto; }
    #sgPage .range-btns { display: flex; flex-wrap: nowrap; }
    #sgPage .range-btns .btn { white-space: nowrap; }
    #sgPage .pf-date { min-width: 150px; flex: 0 0 150px; }
    #sgPage td.who { max-width: 200px; overflow: hidden; text-overflow: ellipsis; }
    #sgPage td.name { max-width: 190px; overflow: hidden; text-overflow: ellipsis; }
    #sgPage td.due { white-space: nowrap; }
    .sel-bar { display: none; }
    .sel-bar.show { display: flex; }
</style>

<div class="proc-page" id="sgPage" data-projectid="<?php echo proc_h($projectid); ?>">

    <div class="proc-head">
        <div>
            <h4>Issue Seeds for Sowing</h4>
            <div class="sub">Sowings in the chosen days. Tick the rows, then click Issue to staff.</div>
        </div>
    </div>

    <div class="proc-tiles">
        <div class="proc-tile" data-all><div class="lbl">Sowings shown</div><div class="val" id="tAll">0</div></div>
        <div class="proc-tile green" data-quick="given"><div class="lbl">Fully issued</div><div class="val" id="tGiven">0</div></div>
        <div class="proc-tile" data-quick="open"><div class="lbl">Pending issue</div><div class="val" id="tOpen">0</div></div>
        <div class="proc-tile red" data-quick="late"><div class="lbl">Late: sowing date passed</div><div class="val" id="tLate">0</div></div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field">
                <label>Days</label>
                <div class="btn-group range-btns" role="group" aria-label="Days">
                    <button type="button" class="btn btn-light btn-sm active" data-range="next7">Next 7 days</button>
                    <button type="button" class="btn btn-light btn-sm" data-range="week">This week</button>
                    <button type="button" class="btn btn-light btn-sm" data-range="nextweek">Next week</button>
                </div>
            </div>
            <div class="pf-field pf-date">
                <label for="fFrom">Sowing date from</label>
                <input type="date" class="form-control" id="fFrom">
            </div>
            <div class="pf-field pf-date">
                <label for="fTo">Sowing date to</label>
                <input type="date" class="form-control" id="fTo">
            </div>
            <div class="pf-field">
                <label for="fState">Show</label>
                <select class="form-control" id="fState">
                    <option value="">All</option>
                    <option value="open">Pending issue</option>
                    <option value="given">Fully issued</option>
                </select>
            </div>
            <div class="pf-field">
                <label for="fLate">Late sowings</label>
                <select class="form-control" id="fLate" data-default="0" data-keep title="Sowings before the dates above that are still not fully issued">
                    <option value="0" selected>Only the dates above</option>
                    <option value="30">Also late: last 30 days</option>
                    <option value="all">Also late: all</option>
                </select>
            </div>
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Seed, batch or customer">
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" id="btnClear">Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport" title="Download this list as an Excel file"><i class="fa fa-file-excel-o"></i> Excel</button>
            </div>
        </div>
        <div class="pf-summary"><span id="fCount">Loading&hellip;</span> <span id="lateNote" class="muted"></span></div>
        <div class="proc-table-wrap">
            <table class="table proc-table sticky-first">
                <thead>
                    <tr>
                        <th style="width:40px"><input type="checkbox" id="chkAll" title="Select all that still need seeds" aria-label="Select all"></th>
                        <th>Sowing date</th><th>Seed</th><th>Batch / customer</th>
                        <th class="num" title="Packets required for the seeds still to sow">Required (pkt)</th>
                        <th class="num" title="Packets already issued to staff for this sowing">Issued (pkt)</th>
                        <th class="num" title="Required minus issued">Pending (pkt)</th>
                        <th class="num" title="Packets of this seed in all stores now">Stock available</th>
                        <th title="Purchase orders for this seed that have not fully arrived">Coming on PO</th>
                        <th>Status</th><th class="row-actions"></th>
                    </tr>
                </thead>
                <tbody id="listBody"><tr><td colspan="11" class="proc-empty">Loading&hellip;</td></tr></tbody>
            </table>
        </div>
    </div>

    <div class="proc-savebar sel-bar mt-3" id="selBar">
        <span class="savebar-info" id="selText"></span>
        <button type="button" class="btn btn-light btn-sm" id="btnClearSel">Clear selection</button>
        <button type="button" class="btn btn-proc btn-sm btn-proc-alt" id="btnMakePo" title="Make a seed purchase order for the selected sowings"><i class="fa fa-shopping-cart"></i> Create PO</button>
        <button type="button" class="btn btn-proc btn-sm" id="btnGive"><i class="fa fa-hand-o-right"></i> Issue to staff</button>
    </div>
</div>

<!-- Give the selected sowings' seeds to one person -->
<div class="modal fade proc-modal" id="giveModal" tabindex="-1" role="dialog" aria-labelledby="giveTitle">
    <div class="modal-dialog modal-xl" role="document">
        <form class="modal-content" id="giveForm" autocomplete="off" novalidate>
            <div class="modal-header">
                <h5 class="modal-title" id="giveTitle">Issue seeds to staff</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group col-md-3">
                        <label for="gEmp">Issue to (staff) <span class="req">*</span></label>
                        <select class="form-control" id="gEmp" name="employee_id" required></select>
                    </div>
                    <div class="form-group col-md-2">
                        <label for="gDate">Date <span class="req">*</span></label>
                        <input type="date" class="form-control" id="gDate" name="issue_date" required>
                    </div>
                    <div class="form-group col-md-2">
                        <label for="gFromAll" title="The store the seeds are taken out of. Each row starts with the store that has the most of that seed.">From store (all rows)</label>
                        <select class="form-control" id="gFromAll"><option value="">Most stock first</option></select>
                    </div>
                    <div class="form-group col-md-2">
                        <label for="gToAll" title="Where the seeds are taken to and sown. Each row starts with the sowing location from the sowing plan.">Sowing location (all rows)</label>
                        <select class="form-control" id="gToAll"><option value="">As in sowing plan</option></select>
                    </div>
                    <div class="form-group col-md-3">
                        <label for="gNote">Note</label>
                        <input type="text" class="form-control" id="gNote" name="remarks" maxlength="300">
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table proc-table mb-0">
                        <thead><tr><th>Sowing date</th><th>Seed</th><th>Batch</th><th class="num">Pending</th><th>From store <span class="req">*</span> &amp; packets</th><th class="num">Issuing now</th><th>Sowing location <span class="req">*</span></th><th></th></tr></thead>
                        <tbody id="giveBody"></tbody>
                    </table>
                </div>
                <div class="hint mt-2" id="giveHint"></div>
            </div>
            <div class="modal-footer">
                <span class="mr-auto font-weight-bold" id="giveTotal"></span>
                <button type="button" class="btn btn-light btn-sm" data-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-proc btn-sm" id="btnSaveGive"><i class="fa fa-save"></i> Save issue</button>
            </div>
        </form>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script src="<?php echo proc_asset('js/sowing_give.js'); ?>"></script>
