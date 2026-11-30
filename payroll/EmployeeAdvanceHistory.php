<?php
include('header.php');
?>
<style>
  .advh-card { background: #fff; border: 1px solid #e9ecef; border-radius: 10px; box-shadow: 0 1px 3px rgba(0,0,0,.04); }
  .advh-kpi { padding: 12px 16px; cursor: pointer; transition: border-color .15s, box-shadow .15s; }
  .advh-kpi:hover { border-color: #b6c8dc; }
  .advh-kpi.active { border-color: #1f3b57; box-shadow: 0 0 0 2px rgba(31,59,87,.15); }
  .advh-kpi .lbl { font-size: 11px; font-weight: 700; letter-spacing: .04em; color: #6c757d; text-transform: uppercase; }
  .advh-kpi .val { font-size: 20px; font-weight: 700; color: #212529; line-height: 1.3; }
  .advh-kpi .sub { font-size: 12px; color: #6c757d; }

  .advh-filters .form-label { font-size: 12px; font-weight: 600; color: #212529; margin-bottom: 3px; }

  .advh-scroll { max-height: calc(100vh - 360px); min-height: 240px; overflow: auto; border-top: 1px solid #dee2e6; }
  #advHistoryTbl { margin: 0; border-collapse: separate; border-spacing: 0; width: 100%; }
  #advHistoryTbl th, #advHistoryTbl td { padding: 6px 10px; font-size: 13px; vertical-align: middle; border-bottom: 1px solid #e9ecef; border-right: 1px solid #f1f3f5; color: #212529; }
  #advHistoryTbl thead th { position: sticky; top: 0; z-index: 3; background: #1f3b57; color: #fff; white-space: nowrap; font-weight: 600; }
  #advHistoryTbl thead th.sortable { cursor: pointer; user-select: none; }
  #advHistoryTbl thead th .sort-ic { opacity: .5; margin-left: 3px; }
  #advHistoryTbl thead th.sorted .sort-ic { opacity: 1; }
  #advHistoryTbl tbody tr:nth-child(even) > td { background: #f8fafc; }
  #advHistoryTbl tbody tr:hover > td { background: #eef5ff; }
  #advHistoryTbl .col-remark { min-width: 200px; max-width: 320px; white-space: normal; word-break: normal; overflow-wrap: anywhere; }
  #advHistoryTbl .col-emp { min-width: 200px; }
  /* Action column always visible on narrow screens */
  #advHistoryTbl th.col-action, #advHistoryTbl td.col-action { position: sticky; right: 0; z-index: 2; background: #fff; box-shadow: -1px 0 0 #dee2e6; }
  #advHistoryTbl thead th.col-action { z-index: 4; background: #1f3b57; }
  #advHistoryTbl tbody tr:nth-child(even) > td.col-action { background: #f8fafc; }
  #advHistoryTbl tr.advh-deleted > td { color: #9aa0a6; }
  #advHistoryTbl tr.advh-deleted > td.strike { text-decoration: line-through; }
  #advHistoryTbl .badge { font-size: 11px; font-weight: 600; }
  #advHistoryTbl .advh-del-btn.disabled-look { opacity: .4; cursor: not-allowed; }
  #advHistoryTbl tr.table-success > td { background: #d1f2df !important; transition: background .4s; }

  .advh-pager .page-link { padding: 3px 10px; font-size: 13px; }
</style>

<div class="content container-fluid">
  <!-- Page Header -->
  <div class="d-md-flex d-block align-items-center justify-content-between mb-3">
    <div>
      <h4 class="mb-1 text-dark fw-bold"><i class="ti ti-history me-2 text-primary"></i>Advance History</h4>
      <p class="text-muted mb-0 fs-13">Every salary advance entry, newest first. Edit or delete an entry while it is unpaid.</p>
    </div>
    <div class="d-flex gap-2 mt-2 mt-md-0">
      <a href="<?php echo $rooturl; ?>EmployeeAdvanceList.php?k=<?php echo urlencode($key); ?>" class="btn btn-outline-secondary px-3">
        <i class="ti ti-arrow-left me-1"></i> Advance List
      </a>
      <button type="button" class="btn btn-outline-success px-3" id="advHistExport">
        <i class="ti ti-file-spreadsheet me-1"></i> Export Excel
      </button>
    </div>
  </div>

  <!-- Summary (click a card to filter) -->
  <div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
      <div class="advh-card advh-kpi h-100" data-status="">
        <div class="lbl">Entries</div>
        <div class="val" id="kpiEntries">0</div>
        <div class="sub" id="kpiEntriesSub">Total ₹ 0.00</div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="advh-card advh-kpi h-100" data-status="pending">
        <div class="lbl">Unpaid</div>
        <div class="val text-warning-emphasis" id="kpiUnpaid">₹ 0.00</div>
        <div class="sub" id="kpiUnpaidSub">0 entries · can edit / delete</div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="advh-card advh-kpi h-100" data-status="paid">
        <div class="lbl">Paid / Deducted</div>
        <div class="val text-success" id="kpiPaid">₹ 0.00</div>
        <div class="sub" id="kpiPaidSub">0 entries · amount locked</div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="advh-card advh-kpi h-100" data-status="deleted">
        <div class="lbl">Deleted</div>
        <div class="val text-danger" id="kpiDeleted">0</div>
        <div class="sub">click to show deleted entries</div>
      </div>
    </div>
  </div>

  <!-- Filters -->
  <div class="advh-card p-3 mb-3 advh-filters">
    <div class="row g-2 align-items-end">
      <div class="col-md-6 col-xl-3">
        <label class="form-label" for="advHistSearch">Search</label>
        <div class="input-group input-group-sm">
          <span class="input-group-text bg-white"><i class="ti ti-search"></i></span>
          <input type="text" id="advHistSearch" class="form-control" placeholder="Name, ID, remark, request no...">
        </div>
      </div>
      <div class="col-md-6 col-xl-2">
        <label class="form-label" for="advHistEmp">Employee</label>
        <select id="advHistEmp" class="form-select form-select-sm"><option value="">All Employees</option></select>
      </div>
      <div class="col-6 col-md-3 col-xl-2">
        <label class="form-label" for="advHistFrom">Advance Date From</label>
        <input type="date" id="advHistFrom" class="form-control form-control-sm">
      </div>
      <div class="col-6 col-md-3 col-xl-2">
        <label class="form-label" for="advHistTo">To</label>
        <input type="date" id="advHistTo" class="form-control form-control-sm">
      </div>
      <div class="col-6 col-md-3 col-xl-2">
        <label class="form-label" for="advHistStatus">Status</label>
        <select id="advHistStatus" class="form-select form-select-sm">
          <option value="">All (not deleted)</option>
          <option value="pending">Unpaid</option>
          <option value="paid">Paid / Deducted</option>
          <option value="deleted">Deleted</option>
        </select>
      </div>
      <div class="col-6 col-md-3 col-xl-1 d-grid">
        <button type="button" class="btn btn-sm btn-light border px-3" id="advHistClear" title="Clear all filters"><i class="ti ti-filter-off me-1"></i>Clear</button>
      </div>
    </div>
  </div>

  <!-- Table -->
  <div class="advh-card">
    <div class="d-flex flex-wrap justify-content-between align-items-center px-3 py-2 gap-2">
      <div class="small text-muted" id="advHistShowing">Loading...</div>
      <div class="d-flex align-items-center gap-2 small">
        <span class="text-muted">Rows per page</span>
        <select id="advHistPageSize" class="form-select form-select-sm" style="width: auto;">
          <option value="25">25</option>
          <option value="50" selected>50</option>
          <option value="100">100</option>
          <option value="0">All</option>
        </select>
      </div>
    </div>
    <div class="advh-scroll">
      <table class="table" id="advHistoryTbl">
        <thead>
          <tr>
            <th class="text-center">S.No</th>
            <th class="sortable" data-sort="AdvanceDate">Advance Date<i class="ti ti-arrows-sort sort-ic"></i></th>
            <th class="sortable col-emp" data-sort="EmployeeID">Employee<i class="ti ti-arrows-sort sort-ic"></i></th>
            <th class="sortable text-end" data-sort="AdvanceAmount">Amount<i class="ti ti-arrows-sort sort-ic"></i></th>
            <th class="sortable text-end" data-sort="DeductionPerMonth">Monthly Deduction<i class="ti ti-arrows-sort sort-ic"></i></th>
            <th class="col-remark">Remark</th>
            <th class="sortable" data-sort="StatusKey">Status<i class="ti ti-arrows-sort sort-ic"></i></th>
            <th>Request No</th>
            <th class="sortable" data-sort="CreatedAt">Added On<i class="ti ti-arrows-sort sort-ic"></i></th>
            <th class="text-center col-action">Action</th>
          </tr>
        </thead>
        <tbody>
          <tr><td colspan="10" class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm me-2"></span>Loading advance history...</td></tr>
        </tbody>
      </table>
    </div>
    <div class="d-flex flex-wrap justify-content-between align-items-center px-3 py-2 gap-2 border-top">
      <div class="small text-muted" id="advHistTotalLine"></div>
      <nav><ul class="pagination pagination-sm mb-0 advh-pager" id="advHistPager"></ul></nav>
    </div>
  </div>
</div>

<?php include('footer.php'); ?>
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
<script src="<?php echo $rooturl; ?>assets/js/employee_advance.js?v=<?php echo filemtime(__DIR__ . '/assets/js/employee_advance.js'); ?>"></script>
<script type="text/javascript">
var advAll = [];          // every entry loaded (incl. deleted)
var advById = {};
var advFiltered = [];
var advSort = { key: null, dir: "desc" };  // null = server order (newest first)
var advPage = 1;

function advStatus(r) {
    if (r.Status === 'Rejected') return 'deleted';
    if (r.Status === 'Approved' || r.Status === 'Closed' || r.LockReason) return 'paid';
    return 'pending';
}
function advStatusBadge(r) {
    const k = r.StatusKey;
    if (k === 'deleted') return '<span class="badge bg-danger-subtle text-danger border border-danger-subtle">Deleted</span>';
    if (k === 'paid') {
        const label = (r.Status === 'Approved' || r.Status === 'Closed') ? 'Paid' : 'Paid / Deducted';
        return `<span class="badge bg-success-subtle text-success border border-success-subtle" title="${advEsc(r.LockReason || '')}">${label}</span>`;
    }
    return '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Unpaid</span>';
}

// always load deleted too; the Status filter decides what is shown
function loadAdvanceHistory(keepPage) {
    var fd = new FormData();
    fd.append("projectid", $("body").data("projectid"));
    fd.append("showDeleted", "1");
    $.ajax({
        url: advBaseUrl() + 'modal/hrm_salarymodal.php?action=fetchAllEmployeeAdvanceEntries',
        type: 'POST', data: fd, contentType: false, processData: false, dataType: 'json'
    }).done(function(res) {
        advAll = (res && res.status === "success") ? (res.entries || []) : [];
        advById = {};
        advAll.forEach(function(r) { r.StatusKey = advStatus(r); advById[r.AdvanceID] = r; });
        fillEmployeeFilter();
        applyAdvanceFilters(keepPage);
    }).fail(function() {
        $("#advHistoryTbl tbody").html('<tr><td colspan="10" class="text-center text-danger py-4">Failed to load advance history.</td></tr>');
        $("#advHistShowing").text("");
    });
}

// called by employee_advance.js after an edit / delete is saved
function onAdvanceChanged() { loadAdvanceHistory(true); }

function fillEmployeeFilter() {
    const cur = $("#advHistEmp").val();
    const seen = {};
    const list = [];
    advAll.forEach(function(r) {
        if (seen[r.EmployeeID]) return;
        seen[r.EmployeeID] = true;
        list.push({ id: r.EmployeeID, name: r.FullName || '', inactive: parseInt(r.EmpInactive, 10) });
    });
    list.sort((a, b) => (parseInt(a.id, 10) || 0) - (parseInt(b.id, 10) || 0));
    let html = '<option value="">All Employees</option>';
    list.forEach(e => { html += `<option value="${advEsc(e.id)}">${advEsc(e.id)} - ${advEsc(e.name)}${e.inactive ? ' (Resigned)' : ''}</option>`; });
    $("#advHistEmp").html(html).val(cur || "");
    if ($.fn.select2 && !$("#advHistEmp").hasClass("select2-hidden-accessible")) {
        $("#advHistEmp").select2({ width: '100%', placeholder: 'All Employees', allowClear: true });
    } else {
        $("#advHistEmp").trigger("change.select2");
    }
}

function applyAdvanceFilters(keepPage) {
    const q = ($("#advHistSearch").val() || "").toLowerCase().trim();
    const emp = $("#advHistEmp").val() || "";
    const from = $("#advHistFrom").val(), to = $("#advHistTo").val();
    const st = $("#advHistStatus").val();

    // rows matching everything except Status (used for the cards)
    const base = advAll.filter(function(r) {
        if (emp && String(r.EmployeeID) !== String(emp)) return false;
        if (from && (r.AdvanceDate || '') < from) return false;
        if (to && (r.AdvanceDate || '') > to) return false;
        if (q) {
            const t = `${r.EmployeeID} ${r.FullName || ''} ${r.Remarks || ''} ${r.request_no || ''}`.toLowerCase();
            if (t.indexOf(q) === -1) return false;
        }
        return true;
    });
    updateAdvanceCards(base);

    advFiltered = base.filter(r => st ? r.StatusKey === st : r.StatusKey !== 'deleted');
    if (advSort.key) {
        const k = advSort.key, mul = advSort.dir === "asc" ? 1 : -1;
        const num = ["AdvanceAmount", "DeductionPerMonth", "EmployeeID"].includes(k);
        advFiltered = advFiltered.map((r, i) => ({ r, i })).sort(function(a, b) {
            let va = a.r[k] ?? '', vb = b.r[k] ?? '';
            if (num) { va = parseFloat(va) || 0; vb = parseFloat(vb) || 0; return (va - vb) * mul || a.i - b.i; }
            return String(va).localeCompare(String(vb), undefined, { numeric: true }) * mul || a.i - b.i;
        }).map(x => x.r);
    }
    if (!keepPage) advPage = 1;
    $(".advh-kpi").removeClass("active").filter(`[data-status="${st}"]`).addClass("active");
    renderAdvanceRows();
}

function updateAdvanceCards(rows) {
    let n = 0, total = 0, un = 0, unN = 0, pd = 0, pdN = 0, del = 0;
    rows.forEach(function(r) {
        const a = parseFloat(r.AdvanceAmount || 0);
        if (r.StatusKey === 'deleted') { del++; return; }
        n++; total += a;
        if (r.StatusKey === 'pending') { un += a; unN++; } else { pd += a; pdN++; }
    });
    $("#kpiEntries").text(n);
    $("#kpiEntriesSub").text('Total ₹ ' + advMoney(total));
    $("#kpiUnpaid").text('₹ ' + advMoney(un));
    $("#kpiUnpaidSub").text(`${unN} entr${unN === 1 ? 'y' : 'ies'} · can edit / delete`);
    $("#kpiPaid").text('₹ ' + advMoney(pd));
    $("#kpiPaidSub").text(`${pdN} entr${pdN === 1 ? 'y' : 'ies'} · amount locked`);
    $("#kpiDeleted").text(del);
}

function renderAdvanceRows() {
    const size = parseInt($("#advHistPageSize").val(), 10) || 0;
    const total = advFiltered.length;
    const pages = size ? Math.max(1, Math.ceil(total / size)) : 1;
    if (advPage > pages) advPage = pages;
    const start = size ? (advPage - 1) * size : 0;
    const rows = size ? advFiltered.slice(start, start + size) : advFiltered;

    let html = "", sum = 0;
    advFiltered.forEach(r => { if (r.StatusKey !== 'deleted') sum += parseFloat(r.AdvanceAmount || 0); });
    rows.forEach(function(r, i) {
        const deleted = r.StatusKey === 'deleted';
        let action = '<span class="text-muted">-</span>';
        if (!deleted) {
            action = `<button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 advh-edit-btn" data-advid="${advEsc(r.AdvanceID)}" title="Edit"><i class="ti ti-pencil"></i></button>
                      <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2 ms-1 advh-del-btn ${r.LockReason ? 'disabled-look' : ''}" data-advid="${advEsc(r.AdvanceID)}" title="${advEsc(r.LockReason ? 'Cannot delete: ' + r.LockReason : 'Delete')}"><i class="ti ti-trash"></i></button>`;
        }
        const resigned = parseInt(r.EmpInactive, 10) ? ' <span class="badge bg-secondary-subtle text-secondary border ms-1" title="Not shown in the Advance List">Resigned</span>' : '';
        html += `<tr data-advid="${advEsc(r.AdvanceID)}" class="${deleted ? 'advh-deleted' : ''}">
            <td class="text-center">${start + i + 1}</td>
            <td class="text-nowrap fw-semibold strike">${advEsc(r.FormattedDate)}</td>
            <td class="col-emp strike"><span class="fw-bold text-primary">${advEsc(r.EmployeeID)}</span> - ${advEsc(r.FullName || '')}${resigned}</td>
            <td class="text-end text-nowrap fw-semibold strike">₹ ${advMoney(r.AdvanceAmount)}</td>
            <td class="text-end text-nowrap strike">₹ ${advMoney(r.DeductionPerMonth)}</td>
            <td class="col-remark">${advEsc(r.Remarks || '-')}</td>
            <td class="text-nowrap">${advStatusBadge(r)}</td>
            <td class="text-nowrap">${advEsc(r.request_no || '-')}</td>
            <td class="text-nowrap small text-muted">${advEsc(r.AddedOn)}</td>
            <td class="text-center text-nowrap col-action">${action}</td>
        </tr>`;
    });
    if (!total) html = '<tr><td colspan="10" class="text-center text-muted py-4">No advance entries match these filters.</td></tr>';
    $("#advHistoryTbl tbody").html(html);

    $("#advHistShowing").text(total ? `Showing ${start + 1}–${start + rows.length} of ${total} entr${total === 1 ? 'y' : 'ies'}` : 'No entries');
    $("#advHistTotalLine").html(total ? `Total of these entries: <b>₹ ${advMoney(sum)}</b>` : '');
    renderAdvancePager(pages);
    updateAdvanceSortIcons();
}

function renderAdvancePager(pages) {
    if (pages <= 1) { $("#advHistPager").html(""); return; }
    const item = (p, label, dis, act) => `<li class="page-item ${dis ? 'disabled' : ''} ${act ? 'active' : ''}"><a class="page-link" href="#" data-page="${p}">${label}</a></li>`;
    let html = item(advPage - 1, '‹', advPage === 1, false);
    const shown = new Set([1, pages, advPage - 1, advPage, advPage + 1]);
    let last = 0;
    for (let p = 1; p <= pages; p++) {
        if (!shown.has(p)) continue;
        if (p - last > 1) html += '<li class="page-item disabled"><span class="page-link">…</span></li>';
        html += item(p, p, false, p === advPage);
        last = p;
    }
    html += item(advPage + 1, '›', advPage === pages, false);
    $("#advHistPager").html(html);
}

function updateAdvanceSortIcons() {
    $("#advHistoryTbl thead th.sortable").each(function() {
        const on = advSort.key === $(this).data("sort");
        $(this).toggleClass("sorted", on).find(".sort-ic")
            .attr("class", "ti sort-ic " + (on ? (advSort.dir === "asc" ? "ti-sort-ascending" : "ti-sort-descending") : "ti-arrows-sort"));
    });
}

// ---- events ----
$(document).on("input", "#advHistSearch", function() { applyAdvanceFilters(); });
$(document).on("change", "#advHistEmp, #advHistFrom, #advHistTo, #advHistStatus", function() { applyAdvanceFilters(); });
$(document).on("change", "#advHistPageSize", function() { advPage = 1; renderAdvanceRows(); });
$(document).on("click", "#advHistPager a.page-link", function(e) {
    e.preventDefault();
    const p = parseInt($(this).data("page"), 10);
    if (p >= 1) { advPage = p; renderAdvanceRows(); $(".advh-scroll").scrollTop(0); }
});
$(document).on("click", ".advh-kpi", function() {
    $("#advHistStatus").val($(this).data("status") || "");
    applyAdvanceFilters();
});
$(document).on("click", "#advHistClear", function() {
    $("#advHistSearch, #advHistFrom, #advHistTo").val("");
    $("#advHistStatus").val("");
    $("#advHistEmp").val("").trigger("change.select2");
    advSort = { key: null, dir: "desc" };
    applyAdvanceFilters();
});
$(document).on("click", "#advHistoryTbl thead th.sortable", function() {
    const k = $(this).data("sort");
    if (advSort.key === k) advSort.dir = advSort.dir === "asc" ? "desc" : "asc";
    else advSort = { key: k, dir: ["AdvanceDate", "CreatedAt", "AdvanceAmount", "DeductionPerMonth"].includes(k) ? "desc" : "asc" };
    applyAdvanceFilters(true);
});
$(document).on("click", ".advh-edit-btn", function() { advOpenEdit(advById[$(this).data("advid")], null); });
$(document).on("click", ".advh-del-btn", function() { advOpenDelete(advById[$(this).data("advid")], null); });

// Excel: all filtered rows (every page)
$(document).on("click", "#advHistExport", function() {
    if (typeof XLSX === 'undefined') { advNotify("error", "Excel export library not loaded."); return; }
    if (!advFiltered.length) { advNotify("error", "No entries to export."); return; }
    const head = ["S.No", "Advance Date", "Employee ID", "Employee Name", "Amount", "Monthly Deduction", "Remark", "Status", "Request No", "Added On"];
    const label = r => r.StatusKey === 'deleted' ? 'Deleted' : (r.StatusKey === 'paid' ? ((r.Status === 'Approved' || r.Status === 'Closed') ? 'Paid' : 'Paid / Deducted') : 'Unpaid');
    const aoa = [["Advance History"], [], head].concat(advFiltered.map((r, i) => [
        i + 1, r.FormattedDate, r.EmployeeID, r.FullName || '', parseFloat(r.AdvanceAmount || 0), parseFloat(r.DeductionPerMonth || 0),
        r.Remarks || '', label(r), r.request_no || '', r.AddedOn
    ]));
    const ws = XLSX.utils.aoa_to_sheet(aoa);
    ws['!cols'] = [{ wch: 6 }, { wch: 13 }, { wch: 11 }, { wch: 28 }, { wch: 12 }, { wch: 16 }, { wch: 34 }, { wch: 15 }, { wch: 18 }, { wch: 20 }];
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, "Advance History");
    XLSX.writeFile(wb, "Advance_History.xlsx");
});

$(document).ready(function() { loadAdvanceHistory(); });
</script>
