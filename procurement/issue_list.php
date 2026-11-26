<?php
include('../header.php');
include_once('functions/proc_functions.php');
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">

<div class="proc-page" id="issListPage">

    <div class="proc-head">
        <div>
            <h4>Stock Issued to Staff</h4>
            <div class="sub">Seeds and other stock issued to staff for sowing or other work. Issued stock is taken out of the store.</div>
        </div>
        <div class="head-actions">
            <a class="btn btn-proc btn-sm" href="issue_form.php?k=<?php echo urlencode($key); ?>"><i class="fa fa-plus"></i> Issue stock</a>
        </div>
    </div>

    <div class="proc-tiles">
        <div class="proc-tile" data-all><div class="lbl">Slips shown</div><div class="val" id="tCount">0</div></div>
        <div class="proc-tile" data-all><div class="lbl">People</div><div class="val" id="tPeople">0</div></div>
        <div class="proc-tile" data-set='{"fPurpose":"Sowing"}'><div class="lbl">For sowing</div><div class="val" id="tSowing">0</div></div>
        <div class="proc-tile" data-quick="ret"><div class="lbl">Some stock returned</div><div class="val" id="tRet">0</div></div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Slip no., person, item or batch">
            </div>
            <div class="pf-field">
                <label for="fPerson">Person</label>
                <select class="form-control" id="fPerson"><option value="">All people</option></select>
            </div>
            <div class="pf-field">
                <label for="fGiveAt">Used at</label>
                <select class="form-control" id="fGiveAt"><option value="">All places</option></select>
            </div>
            <div class="pf-field">
                <label for="fPurpose">Used for</label>
                <select class="form-control" id="fPurpose">
                    <option value="">All</option><option>Sowing</option><option>Grafting</option><option>Nursery work</option><option>Field use</option><option>Other</option>
                </select>
            </div>
            <div class="pf-field">
                <label for="fStatus">Status</label>
                <select class="form-control" id="fStatus" data-default="Posted">
                    <option value="">All</option><option value="Posted" selected>Done</option><option value="Cancelled">Cancelled</option>
                </select>
            </div>
            <div class="pf-field pf-date">
                <label for="fFrom">Date from</label>
                <input type="date" class="form-control" id="fFrom">
            </div>
            <div class="pf-field pf-date">
                <label for="fTo">Date to</label>
                <input type="date" class="form-control" id="fTo">
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" data-clear-filters>Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport" title="Download this list as an Excel file"><i class="fa fa-file-excel-o"></i> Excel</button>
            </div>
        </div>
        <div class="pf-summary"><span id="fCount">Loading&hellip;</span></div>
        <div class="proc-table-wrap">
            <table class="table proc-table">
                <thead><tr><th>Slip no.</th><th>Date</th><th>Issued to</th><th>Used for</th><th>Batch</th><th>From store</th><th>Used at</th><th>Items</th><th>Status</th><th class="row-actions"></th></tr></thead>
                <tbody id="listBody"><tr><td colspan="10" class="proc-empty">Loading&hellip;</td></tr></tbody>
            </table>
        </div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script>
(function ($, P) {
    'use strict';
    var AJAX = 'ajax/issue_ajax.php', rows = [], k = encodeURIComponent(P.key());

    function load() {
        P.post(AJAX, { action: 'list', from: $('#fFrom').val(), to: $('#fTo').val() }).then(function (res) {
            rows = res.data || [];
            P.fillOptions($('#fPerson'), rows.map(function (r) { return r.employee_name; }), 'All people');
            P.fillOptions($('#fGiveAt'), [].concat.apply([], rows.map(function (r) { return r.give_at ? r.give_at.split(', ') : []; })), 'All places');
            render();
        }, function (msg) { $('#listBody').html('<tr><td colspan="10" class="proc-empty text-danger">' + P.esc(msg) + '</td></tr>'); });
    }
    P.quickTests.ret = function (r) { return r.has_returns; };   // "Some stock given back" card

    function filtered() {
        var q = $('#fSearch').val().toLowerCase().trim(), p = $('#fPurpose').val(), s = $('#fStatus').val(), who = $('#fPerson').val(), at = $('#fGiveAt').val();
        return rows.filter(function (r) {
            if (at && (', ' + r.give_at + ', ').indexOf(', ' + at + ', ') === -1) { return false; }
            if (!P.quickOk(r)) { return false; }
            if (p && r.purpose !== p) { return false; }
            if (s && r.status !== s) { return false; }
            if (who && r.employee_name !== who) { return false; }
            return !q || [r.issue_no, r.employee_name, r.items, r.stockorder_no].join(' ').toLowerCase().indexOf(q) !== -1;
        });
    }
    function render() {
        var list = filtered(), done = list.filter(function (r) { return r.status === 'Posted'; });
        $('#tCount').text(list.length);
        $('#tPeople').text(done.map(function (r) { return r.employee_id; }).filter(function (v, i, a) { return a.indexOf(v) === i; }).length);
        $('#tSowing').text(done.filter(function (r) { return r.purpose === 'Sowing'; }).length);
        $('#tRet').text(done.filter(function (r) { return r.has_returns; }).length);
        $('#fCount').html(P.showing(list.length, rows.length, 'slips'));
        if (!list.length) {
            $('#listBody').html('<tr><td colspan="10" class="proc-empty">' + (rows.length ? 'No slips match your filters.' : 'No stock issued yet.') + '</td></tr>');
            return;
        }
        $('#listBody').html(list.map(function (r) {
            var view = 'issue_view.php?k=' + k + '&id=' + r.issue_id;
            return '<tr><td class="font-monospace name"><a href="' + view + '">' + P.esc(r.issue_no) + '</a></td>' +
                '<td class="text-nowrap">' + P.date(r.issue_date) + '</td>' +
                '<td>' + P.esc(r.employee_name) + '</td><td>' + P.esc(r.purpose) + '</td>' +
                '<td class="font-monospace">' + (P.esc(r.stockorder_no) || P.dash) + '</td>' +
                '<td>' + P.esc(r.location) + '</td>' +
                '<td>' + (P.esc(r.give_at) || P.dash) + '</td>' +
                '<td class="wrap">' + P.esc(r.items) + (r.has_returns ? ' <span class="inline-note">(some returned)</span>' : '') + '</td>' +
                '<td>' + P.badge(r.status) + '</td>' +
                '<td class="row-actions"><a class="btn btn-light btn-icon" href="' + view + '">Open</a></td></tr>';
        }).join(''));
    }
    $('#fSearch').on('input', render);
    $('#fPurpose, #fStatus, #fPerson, #fGiveAt').on('change', render);
    $('#fFrom, #fTo').on('change', load);
    $('#btnExport').on('click', function () {
        P.csv('Stock_Issued_to_Staff', [['Slip no.', 'Date', 'Issued to', 'Used for', 'Batch', 'From store', 'Used at', 'Items', 'Status', 'Entered by']].concat(filtered().map(function (r) {
            return [r.issue_no, r.issue_date, r.employee_name, r.purpose, r.stockorder_no || '', r.location, r.give_at || '', r.items, P.STATUS_TEXT[r.status] || r.status, r.created_by || ''];
        })));
    });
    load();
})(jQuery, window.Proc);
</script>
