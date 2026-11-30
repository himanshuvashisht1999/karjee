<?php
include('header.php');
$currentYear = intval(date('Y'));
$currentMonth = intval(date('n'));
?>
<style>
  .arrh-card { background: #fff; border: 1px solid #e9ecef; border-radius: 10px; box-shadow: 0 1px 3px rgba(0,0,0,.04); }
  .arrh-kpi { padding: 12px 16px; cursor: pointer; transition: border-color .15s, box-shadow .15s; }
  .arrh-kpi:hover { border-color: #b6c8dc; }
  .arrh-kpi.active { border-color: #1f3b57; box-shadow: 0 0 0 2px rgba(31,59,87,.15); }
  .arrh-kpi .lbl { font-size: 11px; font-weight: 700; letter-spacing: .04em; color: #6c757d; text-transform: uppercase; }
  .arrh-kpi .val { font-size: 20px; font-weight: 700; color: #212529; line-height: 1.3; }
  .arrh-kpi .sub { font-size: 12px; color: #6c757d; }

  .arrh-filters .form-label { font-size: 12px; font-weight: 600; color: #212529; margin-bottom: 3px; }

  .arrh-scroll { max-height: calc(100vh - 360px); min-height: 240px; overflow: auto; border-top: 1px solid #dee2e6; }
  #arrHistoryTbl { margin: 0; border-collapse: separate; border-spacing: 0; width: 100%; }
  #arrHistoryTbl th, #arrHistoryTbl td { padding: 8px 12px; font-size: 13px; vertical-align: middle; border-bottom: 1px solid #e9ecef; border-right: 1px solid #f1f3f5; color: #212529; }
  #arrHistoryTbl thead th { position: sticky; top: 0; z-index: 3; background: #1f3b57; color: #fff; white-space: nowrap; font-weight: 600; }
  #arrHistoryTbl tbody tr:nth-child(even) > td { background: #f8fafc; }
  #arrHistoryTbl tbody tr:hover > td { background: #eef5ff; }
  #arrHistoryTbl .col-remark { min-width: 200px; max-width: 320px; white-space: normal; word-break: normal; }
  #arrHistoryTbl th.col-action, #arrHistoryTbl td.col-action { position: sticky; right: 0; z-index: 2; background: #fff; box-shadow: -1px 0 0 #dee2e6; }
  #arrHistoryTbl thead th.col-action { z-index: 4; background: #1f3b57; }
  #arrHistoryTbl tbody tr:nth-child(even) > td.col-action { background: #f8fafc; }
  .badge-status-approved { background-color: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; font-weight: 600; }
  .badge-status-processed { background-color: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; font-weight: 600; }
  .badge-status-pending { background-color: #fef9c3; color: #a16207; border: 1px solid #fef08a; font-weight: 600; }
</style>

<div class="content container-fluid">
  <!-- Page Header -->
  <div class="d-md-flex d-block align-items-center justify-content-between mb-3">
    <div>
      <h4 class="mb-1 text-dark fw-bold"><i class="ti ti-history me-2 text-primary"></i>Employee Arrear History (Current Year: <?php echo $currentYear; ?>)</h4>
      <p class="text-muted mb-0 fs-13">Complete history of all employee arrear allocations for <?php echo $currentYear; ?> against salary months.</p>
    </div>
    <div class="d-flex gap-2 mt-2 mt-md-0">
      <a href="<?php echo $rooturl; ?>EmployeeArrearList.php?k=<?php echo urlencode($key); ?>" class="btn btn-outline-secondary px-3">
        <i class="ti ti-arrow-left me-1"></i> Arrear Monthly Grid
      </a>
      <button type="button" class="btn btn-outline-success px-3" id="arrHistExport">
        <i class="ti ti-file-spreadsheet me-1"></i> Export Excel
      </button>
    </div>
  </div>

  <!-- KPI Summary Cards -->
  <div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
      <div class="arrh-card arrh-kpi h-100" data-status="">
        <div class="lbl">TOTAL ENTRIES (<?php echo $currentYear; ?>)</div>
        <div class="val text-dark" id="kpiHistEntries">0</div>
        <div class="sub" id="kpiHistEntriesSub">Total ₹ 0.00</div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="arrh-card arrh-kpi h-100" data-status="Approved">
        <div class="lbl">APPROVED / UNPROCESSED</div>
        <div class="val text-primary" id="kpiHistApproved">₹ 0.00</div>
        <div class="sub" id="kpiHistApprovedSub">0 entries</div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="arrh-card arrh-kpi h-100" data-status="Processed">
        <div class="lbl">PROCESSED IN SALARY</div>
        <div class="val text-success" id="kpiHistProcessed">₹ 0.00</div>
        <div class="sub" id="kpiHistProcessedSub">0 entries · locked</div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="arrh-card arrh-kpi h-100">
        <div class="lbl">YEAR FILTER</div>
        <div class="val text-secondary"><?php echo $currentYear; ?></div>
        <div class="sub">Current Financial &amp; Salary Year</div>
      </div>
    </div>
  </div>

  <!-- Filter Controls -->
  <div class="arrh-card p-3 mb-3 arrh-filters">
    <div class="row g-2 align-items-end">
      <div class="col-md-6 col-xl-3">
        <label class="form-label" for="arrHistSearch">Search</label>
        <div class="input-group input-group-sm">
          <span class="input-group-text bg-white"><i class="ti ti-search"></i></span>
          <input type="text" id="arrHistSearch" class="form-control" placeholder="Employee ID, Name, remarks...">
        </div>
      </div>

      <div class="col-md-6 col-xl-3">
        <label class="form-label" for="arrHistEmp">Employee</label>
        <select id="arrHistEmp" class="form-select form-select-sm select2">
          <option value="">All Employees</option>
        </select>
      </div>

      <div class="col-6 col-md-3 col-xl-2">
        <label class="form-label" for="arrHistMonth">Salary Month</label>
        <select id="arrHistMonth" class="form-select form-select-sm">
          <option value="">All Months</option>
          <?php
          for ($m = 1; $m <= 12; $m++) {
              $mName = date('F', mktime(0, 0, 0, $m, 10));
              echo "<option value='$m'>$mName ($m)</option>";
          }
          ?>
        </select>
      </div>

      <div class="col-6 col-md-3 col-xl-2">
        <label class="form-label" for="arrHistStatus">Status</label>
        <select id="arrHistStatus" class="form-select form-select-sm">
          <option value="">All Statuses</option>
          <option value="Approved">Approved</option>
          <option value="Processed">Processed</option>
          <option value="Pending">Pending</option>
        </select>
      </div>

      <div class="col-12 col-xl-2 d-flex gap-2">
        <button type="button" class="btn btn-sm btn-light border px-3 flex-fill" id="arrHistClear" title="Clear Filters">
          <i class="ti ti-filter-off me-1"></i> Clear
        </button>
      </div>
    </div>
  </div>

  <!-- Table Card -->
  <div class="arrh-card">
    <div class="d-flex flex-wrap justify-content-between align-items-center px-3 py-2 gap-2 border-bottom bg-light">
      <div class="small fw-semibold text-muted" id="arrHistShowing">Loading history for <?php echo $currentYear; ?>...</div>
    </div>
    <div class="arrh-scroll">
      <table class="table" id="arrHistoryTbl">
        <thead>
          <tr>
            <th style="width: 50px;">#</th>
            <th style="width: 110px;">Date</th>
            <th style="width: 120px;">Emp ID</th>
            <th style="min-width: 180px;">Employee Name</th>
            <th style="min-width: 140px;">Department</th>
            <th style="min-width: 140px;">Salary Month</th>
            <th style="min-width: 120px;">Arrear Amount</th>
            <th style="min-width: 140px;">Arrear Type</th>
            <th class="col-remark">Remarks</th>
            <th style="width: 100px;">Status</th>
            <th style="width: 110px;">Created By</th>
          </tr>
        </thead>
        <tbody id="arrHistoryTbody">
          <tr>
            <td colspan="11" class="text-center text-muted py-5">
              <div class="spinner-border spinner-border-sm text-primary me-2"></div> Loading records...
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php include('footer.php'); ?>
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>

<script type="text/javascript">
var routurl = $("body").data("routurl") || $("#hidden_routurl").val() || "";
if (routurl && !routurl.endsWith('/')) {
    routurl += '/';
}
var key = $("body").data("key") || "";
var projectid = $("body").data("projectid") || "";
var currentYear = <?php echo $currentYear; ?>;

var histRecords = [];

$(document).ready(function() {
    loadActiveEmployees();
    loadHistoryData();

    $('#arrHistSearch, #arrHistEmp, #arrHistMonth, #arrHistStatus').on('change input', function() {
        filterHistoryTable();
    });

    $('#arrHistClear').on('click', function() {
        $('#arrHistSearch').val('');
        $('#arrHistEmp').val('').trigger('change');
        $('#arrHistMonth').val('');
        $('#arrHistStatus').val('');
        filterHistoryTable();
    });

    $('#arrHistExport').on('click', function() {
        exportHistoryExcel();
    });
});

function loadActiveEmployees() {
    if (typeof fetchEmployeeDatawithOtherifno_callback === 'function') {
        fetchEmployeeDatawithOtherifno_callback('allactive', 'allactive', function(res) {
            populateEmpFilter(res);
        });
    } else {
        $.ajax({
            url: routurl + 'modal/hrm_salarymodal.php?action=fetchEmployeeDatawithOtherifno',
            type: 'POST',
            data: { shortby: 'allactive', shortbyvalue: 'allactive', projectid: projectid },
            dataType: 'json',
            success: function(res) {
                populateEmpFilter(res);
            }
        });
    }
}

function populateEmpFilter(res) {
    var opts = '<option value="">All Employees</option>';
    if (res && res.length > 0) {
        for (var i = 0; i < res.length; i++) {
            var emp = res[i];
            var name = (emp.FullName || (emp.TitleName + ' ' + emp.FirstName + ' ' + emp.MiddleName + ' ' + emp.LastName)).replace(/\s+/g, ' ').trim();
            opts += `<option value="${emp.EmployeeID}">${emp.EmployeeID} - ${name}</option>`;
        }
    }
    $('#arrHistEmp').html(opts);
}

function loadHistoryData() {
    $.ajax({
        url: routurl + 'modal/hrm_salarymodal.php?action=fetchEmployeeArrearHistory',
        type: 'POST',
        data: {
            projectid: projectid,
            year: currentYear
        },
        dataType: 'json',
        success: function(res) {
            if (res && res.status === 'success') {
                histRecords = res.data || [];
                renderHistoryTable(histRecords);
                updateHistoryKpis(histRecords);
            } else {
                var msg = (res && res.message) ? res.message : 'Failed to fetch history records.';
                $('#arrHistoryTbody').html('<tr><td colspan="11" class="text-center text-danger py-4"><i class="ti ti-alert-circle me-1"></i> ' + msg + '</td></tr>');
            }
        },
        error: function(xhr, status, error) {
            console.error("fetchEmployeeArrearHistory error:", status, error, xhr.responseText);
            var errMsg = 'Error connecting to server.';
            if (xhr.responseJSON && xhr.responseJSON.message) {
                errMsg = xhr.responseJSON.message;
            } else if (xhr.status) {
                errMsg += ' (HTTP ' + xhr.status + ')';
            }
            $('#arrHistoryTbody').html('<tr><td colspan="11" class="text-center text-danger py-4"><i class="ti ti-alert-triangle me-1"></i> ' + errMsg + '</td></tr>');
        }
    });
}

function updateHistoryKpis(records) {
    var total = 0;
    var proc = 0;
    var app = 0;

    records.forEach(function(r) {
        var amt = r.ArrearAmountRaw;
        total += amt;
        if (r.Status === 'Processed') proc += amt;
        else app += amt;
    });

    $('#kpiHistEntries').text(records.length);
    $('#kpiHistEntriesSub').text('Total ₹ ' + total.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
    $('#kpiHistApproved').text('₹ ' + app.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
    $('#kpiHistApprovedSub').text(records.filter(r => r.Status !== 'Processed').length + ' entries');
    $('#kpiHistProcessed').text('₹ ' + proc.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
    $('#kpiHistProcessedSub').text(records.filter(r => r.Status === 'Processed').length + ' entries · locked');
}

function renderHistoryTable(data) {
    if (!data || data.length === 0) {
        $('#arrHistoryTbody').html('<tr><td colspan="11" class="text-center text-muted py-5"><i class="ti ti-folder-off fs-1 d-block mb-2"></i>No arrear history records found for ' + currentYear + '.</td></tr>');
        $('#arrHistShowing').text('Showing 0 of 0 entries');
        return;
    }

    var html = '';
    data.forEach(function(r, idx) {
        var empDashUrl = `${routurl}empPanel/index.php?k=${encodeURIComponent(key)}&empid=${encodeURIComponent(r.EmployeeID)}&accessby=adminu`;
        var empIdLink = `<a href="${empDashUrl}" target="_blank" class="fw-bold text-primary text-decoration-none">${r.EmployeeID}</a>`;
        var amtStr = '₹ ' + r.ArrearAmountRaw.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});

        var stBadge = (r.Status === 'Processed')
            ? '<span class="badge badge-status-processed px-2 py-1"><i class="ti ti-check me-1"></i>Processed</span>'
            : '<span class="badge badge-status-approved px-2 py-1"><i class="ti ti-circle-check me-1"></i>Approved</span>';

        html += `
            <tr data-emp="${escapeHtml((r.EmployeeID + ' ' + r.FullName + ' ' + (r.Remarks || '')).toLowerCase())}"
                data-empid="${r.EmployeeID}"
                data-month="${r.SalaryMonth}"
                data-status="${r.Status}">
                <td>${idx + 1}</td>
                <td>${r.ArrearDateFormatted}</td>
                <td>${empIdLink}</td>
                <td class="fw-semibold text-dark">${escapeHtml(r.FullName)}</td>
                <td><span class="badge bg-light text-dark border">${escapeHtml(r.DepartmentName || 'General')}</span></td>
                <td><span class="fw-semibold text-dark"><i class="ti ti-calendar me-1 text-primary"></i>${r.SalaryMonthFormatted}</span></td>
                <td class="fw-bold text-dark fs-14">${amtStr}</td>
                <td><span class="badge bg-secondary-subtle text-secondary">${escapeHtml(r.ArrearType || 'Salary Revision')}</span></td>
                <td class="col-remark"><small class="text-muted">${escapeHtml(r.Remarks || '-')}</small></td>
                <td>${stBadge}</td>
                <td><small class="text-muted">${escapeHtml(r.CreatedBy || '-')}</small></td>
            </tr>
        `;
    });

    $('#arrHistoryTbody').html(html);
    $('#arrHistShowing').text('Showing ' + data.length + ' entries for Year ' + currentYear);
}

function filterHistoryTable() {
    var q = ($('#arrHistSearch').val() || '').trim().toLowerCase();
    var emp = $('#arrHistEmp').val();
    var month = $('#arrHistMonth').val();
    var status = $('#arrHistStatus').val();

    var $rows = $('#arrHistoryTbody tr');
    var visible = 0;

    $rows.each(function() {
        var empText = $(this).data('emp');
        if (empText === undefined) return;

        var rowEmpId = String($(this).data('empid'));
        var rowMonth = String($(this).data('month'));
        var rowStatus = String($(this).data('status'));

        var matchQ = !q || empText.indexOf(q) !== -1;
        var matchEmp = !emp || rowEmpId === String(emp);
        var matchMonth = !month || rowMonth === String(month);
        var matchStatus = !status || rowStatus.toLowerCase() === status.toLowerCase();

        if (matchQ && matchEmp && matchMonth && matchStatus) {
            $(this).show();
            visible++;
        } else {
            $(this).hide();
        }
    });

    $('#arrHistShowing').text('Showing ' + visible + ' of ' + histRecords.length + ' entries');
}

function exportHistoryExcel() {
    if (!histRecords || histRecords.length === 0) {
        Swal.fire('No Data', 'No records to export.', 'warning');
        return;
    }

    var aoa = [
        ['Employee Arrear Full Year History (' + currentYear + ')'],
        ['Generated On: ' + new Date().toLocaleString(), 'Total Records: ' + histRecords.length],
        [],
        ['S.No', 'Allocation Date', 'Employee ID', 'Employee Name', 'Department', 'Salary Month', 'Arrear Amount (₹)', 'Arrear Type', 'Remarks', 'Status', 'Created By']
    ];

    histRecords.forEach(function(r, idx) {
        aoa.push([
            idx + 1,
            r.ArrearDateFormatted,
            String(r.EmployeeID),
            r.FullName,
            r.DepartmentName || '',
            r.SalaryMonthFormatted,
            r.ArrearAmountRaw,
            r.ArrearType || '',
            r.Remarks || '',
            r.Status || 'Approved',
            r.CreatedBy || ''
        ]);
    });

    if (typeof XLSX !== 'undefined') {
        var wb = XLSX.utils.book_new();
        var ws = XLSX.utils.aoa_to_sheet(aoa);
        ws['!cols'] = [
            { wch: 6 }, { wch: 15 }, { wch: 14 }, { wch: 24 }, { wch: 18 }, { wch: 18 }, { wch: 16 }, { wch: 20 }, { wch: 25 }, { wch: 14 }, { wch: 15 }
        ];
        XLSX.utils.book_append_sheet(wb, ws, "Arrear History " + currentYear);
        XLSX.writeFile(wb, 'Employee_Arrear_History_' + currentYear + '.xlsx');
    }
}

function escapeHtml(text) {
    if (!text) return '';
    return String(text).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
}
</script>
