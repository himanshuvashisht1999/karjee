<?php
include('header.php');
$currentYear = intval(date('Y'));
$currentMonth = intval(date('n'));
?>
<style>
  .arrear-kpi-card { transition: transform 0.15s ease, box-shadow 0.15s ease; border: none; }
  .arrear-kpi-card:hover { transform: translateY(-2px); box-shadow: 0 6px 18px rgba(0,0,0,0.08) !important; }
  .view-pill-btn { border-radius: 20px; font-size: 13px; font-weight: 600; padding: 6px 16px; transition: all 0.2s ease; }
  .view-pill-btn.active { background-color: #0d6efd; color: #fff !important; box-shadow: 0 2px 6px rgba(13,110,253,0.3); }
  .badge-status-approved { background-color: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; }
  .badge-status-processed { background-color: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; }
  .badge-status-pending { background-color: #fef9c3; color: #a16207; border: 1px solid #fef08a; }
  .badge-status-rejected { background-color: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; }
  .table-arrear th { position: sticky; top: 0; z-index: 2; background-color: #f8fafc; }
  .btn-action-icon { width: 32px; height: 32px; padding: 0; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; border: 1px solid transparent; }
  .btn-action-icon:hover { transform: scale(1.05); }
  .avatar-initial { width: 34px; height: 34px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; font-size: 13px; }
</style>

<div class="content container-fluid">
  <!-- Page Header -->
  <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-4">
    <div>
      <h4 class="mb-1 text-dark fw-bold">
        <i class="ti ti-file-dollar me-2 text-primary"></i>Report of Employee Arrears &amp; Month Allocations
      </h4>
      <p class="text-muted mb-0 fs-13">Manage employee arrear allocations against salary months, track additions and view current year history.</p>
    </div>
    <div class="d-flex gap-2 mt-2 mt-md-0">
      <a class="btn btn-outline-primary shadow-sm rounded-2 px-3 py-2 fw-semibold" id="btnArrearHistoryPage" href="<?php echo $rooturl; ?>EmployeeArrearHistory.php?k=<?php echo urlencode($key); ?>" title="Full Year History (<?php echo $currentYear; ?>)">
        <i class="ti ti-history me-1"></i> History (<?php echo $currentYear; ?>)
      </a>
      <button class="btn btn-primary shadow-sm rounded-2 px-3 py-2 fw-semibold" id="btnOpenAddArrearModal">
        <i class="ti ti-plus me-1"></i> + Add Arrear
      </button>
    </div>
  </div>

  <!-- Arrear KPI Summary Cards (Before Grid) -->
  <div id="arrearSummaryDiv" class="mb-4">
    <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-5 g-3">
      <!-- Total Employees Card -->
      <div class="col">
        <div class="card border-0 shadow-sm rounded-3 bg-white h-100 arrear-kpi-card">
          <div class="card-body p-3">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <small class="text-uppercase text-muted fw-bold" style="font-size: 0.72rem; letter-spacing: 0.5px;">EMPLOYEES</small>
                <h4 class="fw-bold text-dark mb-0 mt-1" id="kpiTotalEmp">0</h4>
              </div>
              <div class="avatar avatar-md bg-primary-subtle text-primary rounded-circle d-flex align-items-center justify-content-center p-2">
                <i class="ti ti-users fs-3"></i>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Total Arrear Current Year Card -->
      <div class="col">
        <div class="card border-0 shadow-sm rounded-3 bg-white h-100 arrear-kpi-card">
          <div class="card-body p-3">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <small class="text-uppercase text-muted fw-bold" style="font-size: 0.72rem; letter-spacing: 0.5px;">TOTAL ARREAR (<?php echo $currentYear; ?>)</small>
                <h5 class="fw-bold text-primary mb-0 mt-1" id="kpiTotalCurYear">₹ 0.00</h5>
              </div>
              <div class="avatar avatar-md bg-info-subtle text-info rounded-circle d-flex align-items-center justify-content-center p-2">
                <i class="ti ti-cash fs-3"></i>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Selected Month Arrear Card -->
      <div class="col">
        <div class="card border-0 shadow-sm rounded-3 bg-white h-100 arrear-kpi-card">
          <div class="card-body p-3">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <small class="text-uppercase text-muted fw-bold" style="font-size: 0.72rem; letter-spacing: 0.5px;" id="kpiMonthLabel">SELECTED MONTH</small>
                <h5 class="fw-bold text-warning mb-0 mt-1" id="kpiMonthArrear">₹ 0.00</h5>
              </div>
              <div class="avatar avatar-md bg-warning-subtle text-warning rounded-circle d-flex align-items-center justify-content-center p-2">
                <i class="ti ti-calendar-event fs-3"></i>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Processed In Salary Card -->
      <div class="col">
        <div class="card border-0 shadow-sm rounded-3 bg-white h-100 arrear-kpi-card">
          <div class="card-body p-3">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <small class="text-uppercase text-muted fw-bold" style="font-size: 0.72rem; letter-spacing: 0.5px;">PROCESSED IN SALARY</small>
                <h5 class="fw-bold text-secondary mb-0 mt-1" id="kpiProcessed">₹ 0.00</h5>
              </div>
              <div class="avatar avatar-md bg-secondary-subtle text-secondary rounded-circle d-flex align-items-center justify-content-center p-2">
                <i class="ti ti-circle-check fs-3"></i>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Pending / Unpaid Arrear Card -->
      <div class="col">
        <div class="card border-0 shadow-sm rounded-3 bg-white h-100 arrear-kpi-card">
          <div class="card-body p-3">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <small class="text-uppercase text-muted fw-bold" style="font-size: 0.72rem; letter-spacing: 0.5px;">PENDING ARREAR</small>
                <h5 class="fw-bold text-success mb-0 mt-1" id="kpiPending">₹ 0.00</h5>
              </div>
              <div class="avatar avatar-md bg-success-subtle text-success rounded-circle d-flex align-items-center justify-content-center p-2">
                <i class="ti ti-wallet fs-3"></i>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Main Table Card -->
  <div class="card shadow-sm border-0 rounded-3">
    <!-- Filter and Search Controls Bar -->
    <div class="p-3 bg-light border-bottom rounded-top-3">
      <div class="row align-items-center justify-content-between g-2">
        <!-- Search Input -->
        <div class="col-12 col-md-4">
          <div class="input-group shadow-sm rounded-2">
            <span class="input-group-text bg-white border-end-0"><i class="ti ti-search text-muted"></i></span>
            <input type="search" class="form-control border-start-0 ps-0" placeholder="Search by Employee ID, Name..." id="searchArrearTbl" oninput="filterArrearTable();">
          </div>
        </div>

        <!-- Filter Dropdowns & View Toggles -->
        <div class="col-12 col-md-8">
          <div class="d-flex align-items-center justify-content-md-end flex-wrap gap-2">
            <!-- Salary Year Dropdown -->
            <div class="d-flex align-items-center gap-1">
              <label class="small text-muted fw-semibold mb-0 d-none d-lg-inline">Year:</label>
              <select class="form-select form-select-sm shadow-sm" id="filterYear" style="width: 100px;" onchange="loadArrearData();">
                <?php
                for ($y = $currentYear - 2; $y <= $currentYear + 1; $y++) {
                    $sel = ($y == $currentYear) ? 'selected' : '';
                    echo "<option value='$y' $sel>$y</option>";
                }
                ?>
              </select>
            </div>

            <!-- Salary Month Dropdown -->
            <div class="d-flex align-items-center gap-1">
              <label class="small text-muted fw-semibold mb-0 d-none d-lg-inline">Month:</label>
              <select class="form-select form-select-sm shadow-sm" id="filterMonth" style="width: 135px;" onchange="loadArrearData();">
                <option value="all">All Months</option>
                <?php
                for ($m = 1; $m <= 12; $m++) {
                    $mName = date('F', mktime(0, 0, 0, $m, 10));
                    $sel = ($m == $currentMonth) ? 'selected' : '';
                    echo "<option value='$m' $sel>$mName ($m)</option>";
                }
                ?>
              </select>
            </div>

            <!-- Status Dropdown -->
            <div class="d-flex align-items-center gap-1">
              <select class="form-select form-select-sm shadow-sm" id="filterStatus" style="width: 125px;" onchange="loadArrearData();">
                <option value="all">All Status</option>
                <option value="Approved">Approved</option>
                <option value="Pending">Pending</option>
                <option value="Processed">Processed</option>
              </select>
            </div>

            <!-- Export to Excel Button -->
            <button class="btn btn-outline-success btn-sm shadow-sm rounded-2 px-3 py-1.5 fw-semibold d-inline-flex align-items-center gap-1" onclick="exportArrearsToExcel();">
              <i class="ti ti-file-spreadsheet"></i> Export Excel
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Grid Table -->
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="emplistArreartbl">
          <thead class="bg-light text-dark fw-semibold" style="border-bottom: 2px solid #e2e8f0;">
            <tr>
              <th style="width: 120px;">Employee ID</th>
              <th style="min-width: 200px;">Employee Name</th>
              <th style="min-width: 160px;">Department</th>
              <th style="min-width: 150px;">Allocated Month</th>
              <th style="min-width: 140px;">Arrear Amount</th>
              <th style="min-width: 150px;">Arrear Type</th>
              <th style="min-width: 180px;">Remarks</th>
              <th style="min-width: 120px;">Status</th>
              <th class="text-end" style="width: 110px;">Actions</th>
            </tr>
          </thead>
          <tbody id="arrearTbody">
            <tr>
              <td colspan="9" class="text-center text-muted py-5">
                <div class="spinner-border text-primary spinner-border-sm me-2" role="status"></div>
                Loading arrear records...
              </td>
            </tr>
          </tbody>
          <tfoot class="bg-light fw-bold text-dark" style="border-top: 2px solid #cbd5e1;">
            <tr>
              <td colspan="4" class="text-end fw-bold ps-3">TOTAL:</td>
              <td id="tblTotalArrearAmt" class="fw-bold text-primary fs-14">₹ 0.00</td>
              <td colspan="4" class="text-muted small" id="tblRecordCount">0 record(s)</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- ========================================================================= -->
<!-- Modal 1: Add / Edit Employee Arrear Modal                                 -->
<!-- ========================================================================= -->
<div class="modal fade" id="addArrearModal" tabindex="-1" aria-labelledby="addArrearModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content border-0 shadow-lg rounded-3">
      <form id="employeeArrearForm" onsubmit="saveEmployeeArrearForm(event);">
        <div class="modal-header bg-primary text-white py-3">
          <div class="d-flex align-items-center">
            <i class="ti ti-coin me-2 fs-4"></i>
            <h5 class="modal-title mb-0 text-white fw-bold" id="addArrearModalLabel">Allocate Employee Arrear</h5>
          </div>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>

        <div class="modal-body p-4 bg-white">
          <input type="hidden" name="ArrearID" id="formArrearID" value="">

          <div class="row g-3">
            <!-- Select Employee (Select2) -->
            <div class="col-md-12">
              <label class="form-label fw-bold text-dark fs-13 mb-1">
                <i class="ti ti-user me-1 text-primary"></i> Select Employee <span class="text-danger">*</span>
              </label>
              <select class="form-select select2 w-100" name="EmployeeID" id="formEmployeeID" required>
                <option value="">-- Select Employee --</option>
              </select>
            </div>

            <!-- Salary Year & Month against which Arrear is Allocated -->
            <div class="col-md-6">
              <label class="form-label fw-bold text-dark fs-13 mb-1">
                <i class="ti ti-calendar me-1 text-primary"></i> Salary Year <span class="text-danger">*</span>
              </label>
              <select class="form-select" name="SalaryYear" id="formSalaryYear" required>
                <?php
                for ($y = $currentYear - 2; $y <= $currentYear + 2; $y++) {
                    $sel = ($y == $currentYear) ? 'selected' : '';
                    echo "<option value='$y' $sel>$y</option>";
                }
                ?>
              </select>
            </div>

            <div class="col-md-6">
              <label class="form-label fw-bold text-dark fs-13 mb-1">
                <i class="ti ti-calendar-event me-1 text-primary"></i> Salary Month (Against which Arrear to Pay) <span class="text-danger">*</span>
              </label>
              <select class="form-select" name="SalaryMonth" id="formSalaryMonth" required>
                <?php
                for ($m = 1; $m <= 12; $m++) {
                    $mName = date('F', mktime(0, 0, 0, $m, 10));
                    $sel = ($m == $currentMonth) ? 'selected' : '';
                    echo "<option value='$m' $sel>$mName ($m)</option>";
                }
                ?>
              </select>
              <div id="formCalculatedMonthsNotice" class="mt-1" style="font-size: 0.78rem;"></div>
            </div>

            <!-- Arrear Amount -->
            <div class="col-md-6">
              <label class="form-label fw-bold text-dark fs-13 mb-1">
                <i class="ti ti-currency-rupee me-1 text-success"></i> Arrear Amount (₹) <span class="text-danger">*</span>
              </label>
              <div class="input-group">
                <span class="input-group-text bg-light fw-bold">₹</span>
                <input type="number" class="form-control fw-bold" name="ArrearAmount" id="formArrearAmount" placeholder="Enter arrear amount" step="0.01" min="0.01" required>
              </div>
            </div>

            <!-- Arrear Type / Purpose -->
            <div class="col-md-6">
              <label class="form-label fw-bold text-dark fs-13 mb-1">
                <i class="ti ti-tag me-1 text-secondary"></i> Arrear Type / Purpose <span class="text-danger">*</span>
              </label>
              <select class="form-select" name="ArrearType" id="formArrearType" required>
                <option value="Salary Revision">Salary Revision / Wage Increment</option>
                <option value="Increment Arrear">Increment Arrear</option>
                <option value="Attendance Correction">Attendance / Leave Correction</option>
                <option value="Overtime / Extra Pay">Overtime / Extra Duty Arrear</option>
                <option value="Designation Promotion">Designation Promotion Arrear</option>
                <option value="Special Incentive">Special Incentive / Bonus Arrear</option>
                <option value="Previous Month Adjustment">Previous Month Adjustment</option>
                <option value="Other">Other Adjustment</option>
              </select>
            </div>

            <!-- Hidden Arrear Date (Auto-filled with current date in background) -->
            <input type="hidden" name="ArrearDate" id="formArrearDate" value="<?php echo date('Y-m-d'); ?>">

            <!-- Remarks / Notes -->
            <div class="col-md-12">
              <label class="form-label fw-bold text-dark fs-13 mb-1">
                <i class="ti ti-notes me-1 text-secondary"></i> Remarks / Reason
              </label>
              <textarea class="form-control" rows="3" name="Remarks" id="formRemarks" placeholder="Enter reason, approval reference or additional notes..."></textarea>
            </div>
          </div>
        </div>

        <div class="modal-footer bg-light py-3 border-top d-flex justify-content-end gap-2">
          <input type="hidden" name="companyid" value="<?php echo $companyid ?? ''; ?>">
          <input type="hidden" name="subcompanyid" value="<?php echo $subcompanyid ?? ''; ?>">
          <input type="hidden" name="projectid" value="<?php echo $projectid ?? ''; ?>">
          <input type="hidden" name="loginname" value="<?php echo $_SESSION['loginname'] ?? 'Admin'; ?>">

          <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">
            <i class="ti ti-x me-1"></i> Cancel
          </button>
          <button type="submit" class="btn btn-primary px-4 shadow-sm" id="btnSaveArrear">
            <i class="ti ti-device-floppy me-1"></i> Save Arrear
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ========================================================================= -->
<!-- Modal 2: Employee Arrear History Breakdown Modal                          -->
<!-- ========================================================================= -->
<div class="modal fade" id="arrearDetailsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-xl">
    <div class="modal-content border-0 shadow-lg rounded-3">
      <div class="modal-header bg-primary text-white py-3">
        <div class="d-flex align-items-center justify-content-between w-100 me-2">
          <div class="d-flex align-items-center">
            <i class="ti ti-history me-2 fs-4 text-warning"></i>
            <h5 class="modal-title mb-0 text-white fw-bold">
              Arrear History (<?php echo $currentYear; ?>) — <span id="modalEmpTitle" class="text-warning">-</span>
            </h5>
          </div>
          <button class="btn btn-light btn-sm shadow-sm text-success fw-bold px-3 py-1 me-2" onclick="exportModalHistoryToExcel();">
            <i class="ti ti-file-spreadsheet me-1"></i> Export Excel
          </button>
        </div>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body p-4" style="background-color: #f8fafc;">
        <!-- Modal KPI Summary Cards -->
        <div class="row g-3 mb-4 text-center">
          <div class="col-4">
            <div class="card border-0 shadow-sm h-100 bg-white">
              <div class="card-body p-3">
                <small class="text-muted d-block text-truncate fw-bold" style="font-size: 0.72rem;">TOTAL ARREARS (<?php echo $currentYear; ?>)</small>
                <h5 class="text-primary mb-0 fw-bold mt-1" id="mKpiTotal">₹ 0.00</h5>
              </div>
            </div>
          </div>
          <div class="col-4">
            <div class="card border-0 shadow-sm h-100 bg-white">
              <div class="card-body p-3">
                <small class="text-muted d-block text-truncate fw-bold" style="font-size: 0.72rem;">PROCESSED IN SALARY</small>
                <h5 class="text-success mb-0 fw-bold mt-1" id="mKpiProcessed">₹ 0.00</h5>
              </div>
            </div>
          </div>
          <div class="col-4">
            <div class="card border-0 shadow-sm h-100 bg-white">
              <div class="card-body p-3">
                <small class="text-muted d-block text-truncate fw-bold" style="font-size: 0.72rem;">PENDING ARREARS</small>
                <h5 class="text-warning mb-0 fw-bold mt-1" id="mKpiPending">₹ 0.00</h5>
              </div>
            </div>
          </div>
        </div>

        <!-- History Table in Modal -->
        <div class="card border-0 shadow-sm rounded-3">
          <div class="card-body p-0">
            <div class="table-responsive" style="max-height: 420px; overflow-y: auto;">
              <table class="table table-hover align-middle mb-0" id="modalHistoryTbl">
                <thead class="bg-light text-dark fw-semibold sticky-top">
                  <tr>
                    <th>#</th>
                    <th>Allocation Date</th>
                    <th>Salary Month</th>
                    <th>Arrear Amount</th>
                    <th>Arrear Type</th>
                    <th>Remarks</th>
                    <th>Status</th>
                    <th>Created By</th>
                  </tr>
                </thead>
                <tbody id="modalHistoryTbody">
                  <tr>
                    <td colspan="8" class="text-center text-muted py-4">No arrear records found for this employee.</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      <div class="modal-footer bg-light py-2 border-top">
        <button type="button" class="btn btn-secondary px-4 btn-sm" data-bs-dismiss="modal">Close</button>
      </div>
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
var currentMonth = <?php echo $currentMonth; ?>;
var currentDay = <?php echo intval(date('j')); ?>;

// Smart default month rule:
//   Day 1–19  → previous month (salary for current month not ready yet)
//   Day 20–31 → current month (salary cycle end, arrear applicable now)
var smartDefaultMonth = (function() {
    if (currentDay >= 20) {
        return currentMonth; // Current month
    } else {
        // Previous month (wrap to December of previous year if January)
        return currentMonth > 1 ? currentMonth - 1 : 12;
    }
})();

// If smart default falls in a previous year (e.g. Jan + day<20 → Dec prev year),
// track that so the year dropdown can also reflect it
var smartDefaultYear = (currentDay < 20 && currentMonth === 1) ? currentYear - 1 : currentYear;

var allArrearData = [];
var isEditingArrear = false;
var monthNames = [
    "", "January", "February", "March", "April", "May", "June", 
    "July", "August", "September", "October", "November", "December"
];

$(document).ready(function() {
    // Initialize Select2 on Employee dropdown
    if ($.fn.select2) {
        $('#formEmployeeID').select2({
            dropdownParent: $('#addArrearModal'),
            placeholder: '-- Select Employee --',
            allowClear: true,
            width: '100%'
        });
    }

    // Load active employees list for the modal dropdown
    loadActiveEmployeesForDropdown();

    // Load Initial Arrear Grid Data
    loadArrearData();

    // Employee or Year change in Arrear Modal -> filter out already calculated salary months
    $('#formEmployeeID').on('change', function() {
        if (isEditingArrear) return;
        updateAvailableSalaryMonths();
    });

    $('#formSalaryYear').on('change', function() {
        updateAvailableSalaryMonths();
    });

    // Open Add Arrear Modal Click
    $('#btnOpenAddArrearModal').on('click', function() {
        $('#employeeArrearForm')[0].reset();
        $('#formArrearID').val('');
        $('#addArrearModalLabel').html('<i class="ti ti-coin me-2"></i>Allocate Employee Arrear');
        // Set year to smartDefaultYear (handles Jan + day<20 → prev year)
        $('#formSalaryYear').val(smartDefaultYear);
        $('#formArrearDate').val(new Date().toISOString().split('T')[0]);
        $('#formEmployeeID').val('').trigger('change.select2');
        updateAvailableSalaryMonths(smartDefaultMonth);
        $('#addArrearModal').modal('show');
    });
});

// Update Available Salary Months (Hide already calculated salary months + future months)
function updateAvailableSalaryMonths(preselectedMonth, allowMonth) {
    var empId = $('#formEmployeeID').val();
    var year = parseInt($('#formSalaryYear').val() || currentYear);
    var $monthSelect = $('#formSalaryMonth');
    var $notice = $('#formCalculatedMonthsNotice');
    var $btnSave = $('#btnSaveArrear');

    // Determine the max allowed month for the selected year:
    // - Future year  → no months allowed (arrear must be for past/current)
    // - Current year → only months up to current month
    // - Past year    → all 12 months allowed (filtered by salary calculation)
    var maxAllowedMonth;
    if (year > currentYear) {
        maxAllowedMonth = 0; // No months allowed for a future year
    } else if (year === currentYear) {
        maxAllowedMonth = currentMonth; // Only up to current month
    } else {
        maxAllowedMonth = 12; // All months for past years
    }

    if (!empId) {
        if (maxAllowedMonth === 0) {
            $monthSelect.html('<option value="">No months available for future year</option>').prop('disabled', true);
            $notice.html('<span class="text-warning"><i class="ti ti-alert-triangle me-1"></i> Arrear cannot be allocated for a future salary year.</span>');
            $btnSave.prop('disabled', true);
            return;
        }

        // When no employee is selected, only show the smart default month
        // (and current month if different from smart default) so user sees
        // only relevant months — not all previous months of the year.
        var targetMonth = preselectedMonth || smartDefaultMonth;

        // For past years show all months; for current year restrict to smart window
        var opts = '<option value="">-- Select Month --</option>';
        if (year < currentYear) {
            // Past year: show all 12 months, default to preselected
            for (var m = 1; m <= 12; m++) {
                var isSel = (m == targetMonth) ? 'selected' : '';
                opts += `<option value="${m}" ${isSel}>${monthNames[m]} (${m})</option>`;
            }
        } else {
            // Current year: only show the smart default month
            // If smart default != current month, also show current month as option
            var showMonths = [];
            if (smartDefaultMonth !== currentMonth) {
                showMonths.push(smartDefaultMonth); // e.g. Oct (previous)
                showMonths.push(currentMonth);       // e.g. Nov (current)
            } else {
                showMonths.push(smartDefaultMonth);  // just the one month
            }
            showMonths.forEach(function(m) {
                if (m >= 1 && m <= maxAllowedMonth) {
                    var isSel = (m == targetMonth) ? 'selected' : '';
                    opts += `<option value="${m}" ${isSel}>${monthNames[m]} (${m})</option>`;
                }
            });
        }

        $monthSelect.html(opts).prop('disabled', false);
        $notice.html('<span class="text-muted"><i class="ti ti-info-circle me-1"></i>Select an employee to see uncalculated salary months.</span>');
        $btnSave.prop('disabled', false);
        return;
    }

    // Future year — block immediately without calling server
    if (maxAllowedMonth === 0) {
        $monthSelect.html('<option value="">No months available for future year</option>').prop('disabled', true);
        $notice.html('<span class="text-warning fw-semibold"><i class="ti ti-alert-triangle me-1"></i> Arrear cannot be allocated for a future salary year.</span>');
        $btnSave.prop('disabled', true);
        return;
    }

    $monthSelect.prop('disabled', true);
    $notice.html('<span class="spinner-border spinner-border-sm text-primary me-1"></span> Checking calculated salary months...');

    $.ajax({
        url: routurl + 'modal/hrm_salarymodal.php?action=getEmployeeCalculatedSalaryMonths',
        type: 'POST',
        data: {
            EmployeeID: empId,
            SalaryYear: year
        },
        dataType: 'json',
        success: function(res) {
            $monthSelect.prop('disabled', false);
            var calcMonths = (res && res.status === 'success' && res.calculated_months) ? res.calculated_months.map(Number) : [];

            var optionsHtml = '';
            var availableCount = 0;
            var excludedCalc = [];    // months skipped because salary calculated
            var excludedFuture = [];  // months skipped because they are in the future

            for (var m = 1; m <= 12; m++) {
                // Skip future months (beyond maxAllowedMonth for selected year)
                if (m > maxAllowedMonth) {
                    excludedFuture.push(monthNames[m]);
                    continue;
                }

                // Skip months where salary is already calculated
                // (unless this is the month we're editing — allowMonth)
                if (calcMonths.includes(m) && (!allowMonth || m !== parseInt(allowMonth))) {
                    excludedCalc.push(monthNames[m]);
                    continue;
                }

                availableCount++;
                var isSelected = false;
                if (preselectedMonth && m == preselectedMonth) {
                    // Editing: restore exact month
                    isSelected = true;
                } else if (!preselectedMonth) {
                    // New arrear: prefer smartDefaultMonth, fallback to currentMonth
                    if (m == smartDefaultMonth && !calcMonths.includes(smartDefaultMonth)) {
                        isSelected = true;
                    } else if (m == currentMonth && calcMonths.includes(smartDefaultMonth) && !calcMonths.includes(currentMonth)) {
                        isSelected = true;
                    }
                }

                optionsHtml += `<option value="${m}" ${isSelected ? 'selected' : ''}>${monthNames[m]} (${m})</option>`;
            }

            if (availableCount === 0) {
                optionsHtml = '<option value="">No eligible months available</option>';
                $monthSelect.html(optionsHtml).prop('disabled', true);
                var noMonthMsg = '';
                if (excludedCalc.length > 0 && excludedFuture.length === 0) {
                    noMonthMsg = `All salary months for year ${year} are already calculated for this employee.`;
                } else if (excludedFuture.length > 0 && excludedCalc.length === 0) {
                    noMonthMsg = `No past or current months available for year ${year}.`;
                } else {
                    noMonthMsg = `All past/current months for year ${year} are already calculated for this employee.`;
                }
                $notice.html(`<span class="text-danger fw-semibold"><i class="ti ti-alert-triangle me-1"></i> ${noMonthMsg}</span>`);
                $btnSave.prop('disabled', true);
            } else {
                $monthSelect.html(optionsHtml).prop('disabled', false);
                // If nothing currently selected, select first available option
                if (!$monthSelect.val() && $monthSelect.find('option').length > 0) {
                    $monthSelect.find('option:first').prop('selected', true);
                }
                $btnSave.prop('disabled', false);

                // Build notice message
                var noticeparts = [];
                if (excludedCalc.length > 0) {
                    noticeparts.push(`<b>${excludedCalc.join(', ')}</b> skipped (salary already calculated)`);
                }
                if (excludedFuture.length > 0) {
                    noticeparts.push(`<b>${excludedFuture.join(', ')}</b> skipped (future month)`);
                }
                if (noticeparts.length > 0) {
                    $notice.html(`<span class="text-danger"><i class="ti ti-ban me-1"></i> ${noticeparts.join(' &amp; ')}.</span>`);
                } else {
                    $notice.html('<span class="text-success"><i class="ti ti-check me-1"></i> All eligible months available for allocation.</span>');
                }
            }
        },
        error: function() {
            $monthSelect.prop('disabled', false);
            $notice.html('');
            $btnSave.prop('disabled', false);
        }
    });
}

// Load Active Employees for Dropdown
function loadActiveEmployeesForDropdown() {
    if (typeof fetchEmployeeDatawithOtherifno_callback === 'function') {
        fetchEmployeeDatawithOtherifno_callback('allactive', 'allactive', function(res) {
            populateEmployeeSelect(res);
        });
    } else {
        $.ajax({
            url: routurl + 'modal/hrm_salarymodal.php?action=fetchEmployeeDatawithOtherifno',
            type: 'POST',
            data: { shortby: 'allactive', shortbyvalue: 'allactive', projectid: projectid },
            dataType: 'json',
            success: function(res) {
                populateEmployeeSelect(res);
            }
        });
    }
}

function populateEmployeeSelect(res) {
    var opts = '<option value="">-- Select Employee --</option>';
    if (res && res.length > 0) {
        for (var i = 0; i < res.length; i++) {
            var emp = res[i];
            var name = (emp.FullName || (emp.TitleName + ' ' + emp.FirstName + ' ' + emp.MiddleName + ' ' + emp.LastName)).replace(/\s+/g, ' ').trim();
            var dept = emp.DepartmentName ? ' (' + emp.DepartmentName + ')' : '';
            opts += `<option value="${emp.EmployeeID}">${emp.EmployeeID} - ${name}${dept}</option>`;
        }
    }
    $('#formEmployeeID').html(opts);
}

// Load Arrear List Data from Backend
function loadArrearData() {
    var year = $('#filterYear').val();
    var month = $('#filterMonth').val();
    var status = $('#filterStatus').val();

    $('#arrearTbody').html(`
        <tr>
            <td colspan="9" class="text-center text-muted py-5">
                <div class="spinner-border text-primary spinner-border-sm me-2" role="status"></div>
                Loading arrear records...
            </td>
        </tr>
    `);

    $.ajax({
        url: routurl + 'modal/hrm_salarymodal.php?action=fetchEmployeeArrearList',
        type: 'POST',
        data: {
            projectid: projectid,
            salary_year: year,
            salary_month: month,
            status: status
        },
        dataType: 'json',
        success: function(res) {
            if (res && res.status === 'success') {
                allArrearData = res.data || [];
                updateKpiCards(res.kpi || {});
                renderArrearTable(allArrearData);
            } else {
                $('#arrearTbody').html(`
                    <tr>
                        <td colspan="9" class="text-center text-danger py-4">
                            <i class="ti ti-alert-circle me-1"></i> ${res.message || 'Error fetching records'}
                        </td>
                    </tr>
                `);
            }
        },
        error: function(xhr, status, error) {
            console.error("fetchEmployeeArrearList error:", status, error, xhr.responseText);
            var errMsg = 'Failed to connect to server.';
            if (xhr.responseJSON && xhr.responseJSON.message) {
                errMsg = xhr.responseJSON.message;
            } else if (xhr.status) {
                errMsg += ' (HTTP ' + xhr.status + ')';
            }
            $('#arrearTbody').html(`
                <tr>
                    <td colspan="9" class="text-center text-danger py-4">
                        <i class="ti ti-alert-triangle me-1"></i> ${errMsg}
                    </td>
                </tr>
            `);
        }
    });
}

// Update Top KPI Cards
function updateKpiCards(kpi) {
    $('#kpiTotalEmp').text(kpi.TotalEmployees || 0);
    $('#kpiTotalCurYear').text('₹ ' + (kpi.TotalCurYearArrear || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
    $('#kpiMonthArrear').text('₹ ' + (kpi.SelectedMonthArrear || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
    $('#kpiProcessed').text('₹ ' + (kpi.TotalProcessed || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
    $('#kpiPending').text('₹ ' + (kpi.TotalPending || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}));

    var mVal = $('#filterMonth').val();
    var yVal = $('#filterYear').val();
    if (mVal === 'all') {
        $('#kpiMonthLabel').text('ALL MONTHS (' + yVal + ')');
    } else {
        var mText = $('#filterMonth option:selected').text().split(' ')[0];
        $('#kpiMonthLabel').text(mText.toUpperCase() + ' ' + yVal);
    }
}

// Render Table Rows
function renderArrearTable(data) {
    if (!data || data.length === 0) {
        $('#arrearTbody').html(`
            <tr>
                <td colspan="9" class="text-center text-muted py-5">
                    <i class="ti ti-folder-off fs-1 text-muted d-block mb-2"></i>
                    No arrear records allocated for the selected criteria.
                </td>
            </tr>
        `);
        $('#tblTotalArrearAmt').text('₹ 0.00');
        $('#tblRecordCount').text('0 record(s)');
        return;
    }

    var html = '';
    var totalSum = 0;

    data.forEach(function(row, idx) {
        totalSum += row.ArrearAmountRaw;

        var empDashUrl = `${routurl}empPanel/index.php?k=${encodeURIComponent(key)}&empid=${encodeURIComponent(row.EmployeeID)}&accessby=adminu`;
        var empIdLink = `<a href="${empDashUrl}" target="_blank" class="fw-bold text-primary text-decoration-none" title="Open Employee Dashboard">${row.EmployeeID}</a>`;
        var amtFormatted = '₹ ' + row.ArrearAmountRaw.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});

        var statusBadge = '';
        var isProcessed = (row.Status === 'Processed');
        if (isProcessed) {
            statusBadge = '<span class="badge badge-status-processed fw-semibold px-2 py-1"><i class="ti ti-check me-1"></i>Processed</span>';
        } else if (row.Status === 'Approved') {
            statusBadge = '<span class="badge badge-status-approved fw-semibold px-2 py-1"><i class="ti ti-circle-check me-1"></i>Approved</span>';
        } else if (row.Status === 'Pending') {
            statusBadge = '<span class="badge badge-status-pending fw-semibold px-2 py-1"><i class="ti ti-clock me-1"></i>Pending</span>';
        } else {
            statusBadge = `<span class="badge bg-light text-secondary border px-2 py-1">${row.Status || 'Active'}</span>`;
        }

        var avatarColors = ['bg-primary-subtle text-primary', 'bg-success-subtle text-success', 'bg-warning-subtle text-warning', 'bg-info-subtle text-info', 'bg-danger-subtle text-danger'];
        var colorClass = avatarColors[idx % avatarColors.length];
        var initial = (row.FullName || 'E').charAt(0).toUpperCase();

        var editBtn = '';
        var delBtn = '';
        if (isProcessed) {
            editBtn = `<button class="btn btn-sm btn-light btn-action-icon text-muted" disabled title="Cannot edit processed arrear"><i class="ti ti-edit"></i></button>`;
            delBtn = `<button class="btn btn-sm btn-light btn-action-icon text-muted" disabled title="Cannot delete processed arrear"><i class="ti ti-trash"></i></button>`;
        } else {
            editBtn = `<button class="btn btn-sm btn-outline-primary btn-action-icon" onclick="editArrear(${row.ArrearID})" title="Edit Arrear"><i class="ti ti-edit"></i></button>`;
            delBtn = `<button class="btn btn-sm btn-outline-danger btn-action-icon" onclick="deleteArrear(${row.ArrearID})" title="Delete Arrear"><i class="ti ti-trash"></i></button>`;
        }

        var viewHistoryBtn = `<button class="btn btn-sm btn-outline-info btn-action-icon" onclick="openEmployeeHistoryModal(${row.EmployeeID}, '${escapeHtml(row.FullName)}')" title="View History Breakdown"><i class="ti ti-eye"></i></button>`;

        html += `
            <tr data-emp="${escapeHtml((row.EmployeeID + ' ' + row.FullName + ' ' + (row.DepartmentName || '')).toLowerCase())}">
                <td>${empIdLink}</td>
                <td>
                    <div class="d-flex align-items-center gap-2">
                        <span class="avatar-initial ${colorClass}">${initial}</span>
                        <div>
                            <div class="fw-bold text-dark">${escapeHtml(row.FullName)}</div>
                            <small class="text-muted">${escapeHtml(row.DesignationName || '')}</small>
                        </div>
                    </div>
                </td>
                <td><span class="badge bg-light text-dark border">${escapeHtml(row.DepartmentName || 'General')}</span></td>
                <td>
                    <span class="fw-semibold text-dark"><i class="ti ti-calendar me-1 text-primary"></i>${row.SalaryMonthFormatted}</span>
                </td>
                <td class="fw-bold text-dark fs-14">${amtFormatted}</td>
                <td><span class="badge bg-secondary-subtle text-secondary">${escapeHtml(row.ArrearType || 'Salary Revision')}</span></td>
                <td><small class="text-muted" title="${escapeHtml(row.Remarks || '')}">${escapeHtml(row.Remarks || '-')}</small></td>
                <td>${statusBadge}</td>
                <td class="text-end">
                    <div class="d-flex align-items-center justify-content-end gap-1">
                        ${viewHistoryBtn}
                        ${editBtn}
                        ${delBtn}
                    </div>
                </td>
            </tr>
        `;
    });

    $('#arrearTbody').html(html);
    $('#tblTotalArrearAmt').text('₹ ' + totalSum.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
    $('#tblRecordCount').text(data.length + ' record(s)');
}

// Client-side search filtering
function filterArrearTable() {
    var q = ($('#searchArrearTbl').val() || '').trim().toLowerCase();
    var $rows = $('#arrearTbody tr');

    var visibleCount = 0;
    var visibleSum = 0;

    $rows.each(function() {
        var empInfo = $(this).data('emp');
        if (empInfo !== undefined) {
            if (!q || empInfo.indexOf(q) !== -1) {
                $(this).show();
                visibleCount++;
            } else {
                $(this).hide();
            }
        }
    });

    $('#tblRecordCount').text(visibleCount + ' record(s) matching');
}

// Save or Update Arrear
function saveEmployeeArrearForm(e) {
    e.preventDefault();
    var formEl = document.getElementById('employeeArrearForm');
    var formData = new FormData(formEl);

    var $btn = $('#btnSaveArrear');
    $btn.prop('disabled', true).html('<i class="ti ti-spinner fa-spin me-1"></i> Saving...');

    $.ajax({
        url: routurl + 'modal/hrm_salarymodal.php?action=saveEmployeeArrear',
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        dataType: 'json',
        success: function(res) {
            $btn.prop('disabled', false).html('<i class="ti ti-device-floppy me-1"></i> Save Arrear');
            if (res && res.status === 'success') {
                Swal.fire({
                    icon: 'success',
                    title: 'Saved Successfully',
                    text: res.message || 'Arrear allocated successfully!',
                    timer: 1800,
                    showConfirmButton: false
                });
                $('#addArrearModal').modal('hide');
                loadArrearData();
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Save Failed',
                    text: (res && res.message) ? res.message : 'Could not save arrear.'
                });
            }
        },
        error: function(xhr, status, error) {
            $btn.prop('disabled', false).html('<i class="ti ti-device-floppy me-1"></i> Save Arrear');
            Swal.fire({
                icon: 'error',
                title: 'Network Error',
                text: 'Server connection failed. Please try again.'
            });
        }
    });
}

// Edit Arrear - Populate Modal
function editArrear(arrearId) {
    var record = allArrearData.find(function(r) { return parseInt(r.ArrearID) === parseInt(arrearId); });
    if (!record) return;

    if (record.Status === 'Processed') {
        Swal.fire({
            icon: 'warning',
            title: 'Record Locked',
            text: 'This arrear has already been processed in salary calculation and cannot be edited.'
        });
        return;
    }

    $('#formArrearID').val(record.ArrearID);
    $('#addArrearModalLabel').html('<i class="ti ti-edit me-2"></i>Edit Employee Arrear Allocation');
    $('#formSalaryYear').val(record.SalaryYear);
    $('#formArrearAmount').val(record.ArrearAmountRaw);
    $('#formArrearDate').val(record.ArrearDate || new Date().toISOString().split('T')[0]);
    $('#formArrearType').val(record.ArrearType || 'Salary Revision');
    $('#formRemarks').val(record.Remarks || '');

    isEditingArrear = true;
    $('#formEmployeeID').val(record.EmployeeID).trigger('change.select2');
    isEditingArrear = false;
    updateAvailableSalaryMonths(record.SalaryMonth, record.SalaryMonth);

    $('#addArrearModal').modal('show');
}

// Delete Arrear
function deleteArrear(arrearId) {
    var record = allArrearData.find(function(r) { return parseInt(r.ArrearID) === parseInt(arrearId); });
    if (!record) return;

    if (record.Status === 'Processed') {
        Swal.fire({
            icon: 'warning',
            title: 'Record Locked',
            text: 'This arrear has already been processed in salary calculation and cannot be deleted.'
        });
        return;
    }

    Swal.fire({
        title: 'Delete Arrear Entry?',
        html: `Are you sure you want to delete arrear allocation of <strong>₹ ${record.ArrearAmountRaw.toFixed(2)}</strong> for <strong>${escapeHtml(record.FullName)}</strong>?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#6c757d',
        confirmButtonText: '<i class="ti ti-trash me-1"></i> Yes, Delete'
    }).then((result) => {
        if (result.isConfirmed) {
            Swal.fire({
                title: 'Deleting...',
                allowOutsideClick: false,
                didOpen: () => { Swal.showLoading(); }
            });

            $.ajax({
                url: routurl + 'modal/hrm_salarymodal.php?action=deleteEmployeeArrear',
                type: 'POST',
                data: { ArrearID: arrearId },
                dataType: 'json',
                success: function(res) {
                    if (res && res.status === 'success') {
                        Swal.fire({
                            icon: 'success',
                            title: 'Deleted',
                            text: res.message || 'Arrear entry deleted.',
                            timer: 1500,
                            showConfirmButton: false
                        });
                        loadArrearData();
                    } else {
                        Swal.fire('Error', res.message || 'Could not delete arrear.', 'error');
                    }
                },
                error: function() {
                    Swal.fire('Error', 'Server connection error.', 'error');
                }
            });
        }
    });
}

// Open Employee Arrear History Breakdown Modal
function openEmployeeHistoryModal(empId, empName) {
    $('#modalEmpTitle').text(empName + ' (' + empId + ')');
    $('#modalHistoryTbody').html(`
        <tr>
            <td colspan="8" class="text-center py-4">
                <div class="spinner-border text-primary spinner-border-sm me-2"></div> Loading history for ${currentYear}...
            </td>
        </tr>
    `);
    $('#arrearDetailsModal').modal('show');

    $.ajax({
        url: routurl + 'modal/hrm_salarymodal.php?action=fetchEmployeeArrearHistory',
        type: 'POST',
        data: {
            projectid: projectid,
            EmployeeID: empId,
            year: currentYear
        },
        dataType: 'json',
        success: function(res) {
            if (res && res.status === 'success' && res.data && res.data.length > 0) {
                var rows = res.data;
                var total = 0;
                var proc = 0;
                var pend = 0;
                var html = '';

                rows.forEach(function(r, idx) {
                    var amt = r.ArrearAmountRaw;
                    total += amt;
                    if (r.Status === 'Processed') proc += amt;
                    else pend += amt;

                    var stBadge = (r.Status === 'Processed')
                        ? '<span class="badge badge-status-processed px-2 py-1">Processed</span>'
                        : '<span class="badge badge-status-approved px-2 py-1">Approved</span>';

                    html += `
                        <tr>
                            <td>${idx + 1}</td>
                            <td>${r.ArrearDateFormatted}</td>
                            <td class="fw-semibold text-dark">${r.SalaryMonthFormatted}</td>
                            <td class="fw-bold text-dark">₹ ${amt.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                            <td><span class="badge bg-secondary-subtle text-secondary">${escapeHtml(r.ArrearType || 'Salary Revision')}</span></td>
                            <td><small class="text-muted">${escapeHtml(r.Remarks || '-')}</small></td>
                            <td>${stBadge}</td>
                            <td><small class="text-muted">${escapeHtml(r.CreatedBy || '-')}</small></td>
                        </tr>
                    `;
                });

                $('#modalHistoryTbody').html(html);
                $('#mKpiTotal').text('₹ ' + total.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
                $('#mKpiProcessed').text('₹ ' + proc.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
                $('#mKpiPending').text('₹ ' + pend.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
            } else {
                $('#modalHistoryTbody').html('<tr><td colspan="8" class="text-center text-muted py-4">No arrear records found for this employee in ' + currentYear + '.</td></tr>');
                $('#mKpiTotal').text('₹ 0.00');
                $('#mKpiProcessed').text('₹ 0.00');
                $('#mKpiPending').text('₹ 0.00');
            }
        },
        error: function() {
            $('#modalHistoryTbody').html('<tr><td colspan="8" class="text-center text-danger py-4">Failed to load history records.</td></tr>');
        }
    });
}

// Export Main Table to Excel
function exportArrearsToExcel() {
    if (!allArrearData || allArrearData.length === 0) {
        Swal.fire('No Data', 'There are no records to export.', 'warning');
        return;
    }

    var year = $('#filterYear').val();
    var monthName = $('#filterMonth option:selected').text();
    var filename = 'Employee_Arrears_' + year + '_' + monthName.replace(/[^a-zA-Z0-9]/g, '_') + '.xlsx';

    var aoa = [
        ['Employee Arrear Allocation Report'],
        ['Salary Year: ' + year, 'Salary Month: ' + monthName, 'Generated On: ' + new Date().toLocaleString()],
        [],
        ['S.No', 'Employee ID', 'Employee Name', 'Department', 'Designation', 'Allocated Salary Month', 'Arrear Amount (₹)', 'Arrear Type', 'Allocation Date', 'Remarks', 'Status']
    ];

    allArrearData.forEach(function(r, idx) {
        aoa.push([
            idx + 1,
            String(r.EmployeeID),
            r.FullName,
            r.DepartmentName || '',
            r.DesignationName || '',
            r.SalaryMonthFormatted,
            r.ArrearAmountRaw,
            r.ArrearType || '',
            r.ArrearDateFormatted || '',
            r.Remarks || '',
            r.Status || 'Approved'
        ]);
    });

    if (typeof XLSX !== 'undefined') {
        var wb = XLSX.utils.book_new();
        var ws = XLSX.utils.aoa_to_sheet(aoa);
        ws['!cols'] = [
            { wch: 6 }, { wch: 14 }, { wch: 24 }, { wch: 18 }, { wch: 18 }, { wch: 20 }, { wch: 16 }, { wch: 20 }, { wch: 15 }, { wch: 25 }, { wch: 14 }
        ];
        XLSX.utils.book_append_sheet(wb, ws, "Arrear Allocations");
        XLSX.writeFile(wb, filename);
    } else {
        alert('Excel export library not available.');
    }
}

// Export Modal Table to Excel
function exportModalHistoryToExcel() {
    var tbl = document.getElementById('modalHistoryTbl');
    if (!tbl) return;
    if (typeof XLSX !== 'undefined') {
        // plain text only: no links, no Action column
        var wb = XLSX.utils.table_to_book(cleanTableForExcel(tbl), { sheet: "Employee Arrear History" });
        XLSX.writeFile(wb, 'Employee_Arrear_History_' + currentYear + '.xlsx');
    }
}

function escapeHtml(text) {
    if (!text) return '';
    return String(text).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
}
</script>
