<?php
/*
 * Dispatch Management > Dispatch Register (dispatchmanagementsystem/register/index.php).
 * Every order on one page with how far it has gone: to allocate, allocated not loaded,
 * in crop loading, loaded not gone, dispatched. Pick a period (late, today, this week, this month ...) and a stage.
 * Read only. Rules are at the top of functions/register_functions.php.
 */
include('../../header.php');
$dregv = function (string $rel): string {
    $full = dirname(__DIR__, 2) . '/' . $rel;
    return '../../' . $rel . '?v=' . (is_file($full) ? filemtime($full) : time());
};
?>
<link rel="stylesheet" href="<?php echo htmlspecialchars($dregv('dispatchmanagementsystem/register/css/register.css')); ?>">

<div id="dreg">

    <!-- Title + tools -->
    <div class="dr-top">
        <div class="dr-title">
            <span class="dr-logo"><i class="fa fa-truck"></i></span>
            <div>
                <h1>Dispatch Register</h1>
                <div class="dr-sub" id="drPeriodText">Loading&hellip;</div>
            </div>
        </div>
        <div class="dr-tools no-print">
            <span class="dr-at" id="drAt"></span>
            <button type="button" class="dr-btn" id="btnExcel" title="Download as Excel"><i class="fa fa-file-excel-o"></i><span> Excel</span></button>
            <button type="button" class="dr-btn" id="btnPrint" title="Print"><i class="fa fa-print"></i><span> Print</span></button>
            <button type="button" class="dr-btn" id="btnReload" title="Refresh"><i class="fa fa-refresh"></i></button>
        </div>
    </div>

    <!-- 1. When -->
    <div class="dr-periods no-print" id="drPeriods">
        <button type="button" data-p="late" class="late" title="Delivery date passed, plants not sent"><i class="fa fa-exclamation-circle"></i> Late <span class="dr-pc" id="pcLate"></span></button>
        <div class="dr-seg">
            <button type="button" data-p="today">Today</button>
            <button type="button" data-p="week">This week</button>
            <button type="button" data-p="nextweek">Next week</button>
            <button type="button" data-p="month">This month</button>
            <button type="button" data-p="nextmonth">Next month</button>
            <button type="button" data-p="all">All</button>
        </div>
        <span class="dr-own" title="Own dates">
            <i class="fa fa-calendar"></i>
            <input type="date" id="dFrom" title="From date"><span>&ndash;</span><input type="date" id="dTo" title="To date">
        </span>
    </div>

    <!-- 2. Steps -->
    <div class="dr-flow" id="drFlow">
        <button type="button" class="dr-step s-new" data-s="new" title="Confirmed, no plants allocated yet">
            <span class="dr-ic"><i class="fa fa-list-ul"></i></span>
            <span class="dr-tx"><b>To allocate</b><span class="dr-big" id="sv-new">0</span><span class="dr-small" id="so-new"></span></span>
        </button>
        <button type="button" class="dr-step s-alloc" data-s="alloc" title="Plants allocated from beds, not loaded yet">
            <span class="dr-ic"><i class="fa fa-th"></i></span>
            <span class="dr-tx"><b>Allocated</b><span class="dr-big" id="sv-alloc">0</span><span class="dr-small" id="so-alloc"></span></span>
        </button>
        <button type="button" class="dr-step s-loading" data-s="loading" title="Sent to Crop Loading">
            <span class="dr-ic"><i class="fa fa-cubes"></i></span>
            <span class="dr-tx"><b>In loading</b><span class="dr-big" id="sv-loading">0</span><span class="dr-small" id="so-loading"></span></span>
        </button>
        <button type="button" class="dr-step s-loaded" data-s="loaded" title="Trays on the vehicle, not dispatched yet">
            <span class="dr-ic"><i class="fa fa-truck"></i></span>
            <span class="dr-tx"><b>Loaded, not gone</b><span class="dr-big" id="sv-loaded">0</span><span class="dr-small" id="so-loaded"></span></span>
        </button>
        <button type="button" class="dr-step s-sent" data-s="sent" title="Plants dispatched">
            <span class="dr-ic"><i class="fa fa-check"></i></span>
            <span class="dr-tx"><b>Dispatched</b><span class="dr-big" id="sv-sent">0</span><span class="dr-small" id="so-sent"></span></span>
        </button>
    </div>
    <div class="dr-bar" id="drBar" title="Plants in each step"></div>

    <!-- 3. Find -->
    <div class="dr-find no-print">
        <div class="dr-search"><i class="fa fa-search"></i><input type="search" id="fSearch" placeholder="Search farmer, phone, order, place, variety"></div>
        <select id="fCrop" style="width:170px"><option value="">All crops</option></select>
        <select id="fState" style="width:170px"><option value="">All states</option></select>
        <div class="dr-seg small">
            <button type="button" id="lnkAll" title="Show every step">All steps</button>
            <button type="button" id="lnkPending" title="Every step except Dispatched">Not dispatched</button>
        </div>
        <label class="dr-chk"><input type="checkbox" id="fGroup" checked> By date</label>
        <span class="dr-head-line" id="drCount"></span>
        <span id="drGoAll"></span>
    </div>

    <div class="dr-table-wrap">
        <table class="dr-table">
            <colgroup id="drCols"></colgroup>
            <thead id="drHead"></thead>
            <tbody id="drBody"><tr><td colspan="12" class="dr-empty">Loading&hellip;</td></tr></tbody>
            <tfoot id="drFoot"></tfoot>
        </table>
    </div>

    <div class="dr-note no-print">
        <b>How to read:</b> one line for each crop of an order. <b>Delivery</b> = delivery date on the order (red = late).
        <b>Allocated</b> = plants given from polyhouse beds, not loaded yet. <b>In loading</b> = sent to Crop Loading.
        <b>Loaded</b> = trays scanned onto the vehicle, not dispatched yet. <b>Pending</b> = ordered &minus; dispatched.
        Dispatched lines are placed on the day they were sent. Cancelled orders are not shown. Orders booked in the last 12 months.
    </div>
</div>

<?php include('../../footer.php'); ?>
<script src="<?php echo htmlspecialchars($dregv('dispatchmanagementsystem/register/js/register.js')); ?>"></script>
