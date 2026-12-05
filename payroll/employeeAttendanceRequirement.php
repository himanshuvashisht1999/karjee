<?php
include('header.php');
?>
<style>
  .att-req-kpi-card { transition: transform 0.15s ease, box-shadow 0.15s ease; border: none; }
  .att-req-kpi-card:hover { transform: translateY(-2px); box-shadow: 0 6px 18px rgba(0,0,0,0.08) !important; }
  .view-pill-btn { border-radius: 20px; font-size: 13px; font-weight: 600; padding: 6px 16px; transition: all 0.2s ease; cursor: pointer; border: 1px solid #dee2e6; background: #fff; color: #495057; }
  .view-pill-btn:hover { background-color: #f8f9fa; }
  .view-pill-btn.active { background-color: #0d6efd; color: #fff !important; border-color: #0d6efd; box-shadow: 0 2px 6px rgba(13,110,253,0.3); }
  .view-pill-btn.active.pill-no { background-color: #f59e0b; border-color: #f59e0b; color: #fff !important; box-shadow: 0 2px 6px rgba(245,158,11,0.35); }
  .view-pill-btn.active.pill-yes { background-color: #10b981; border-color: #10b981; color: #fff !important; box-shadow: 0 2px 6px rgba(16,185,129,0.35); }
  .badge-req-no { background-color: #fef3c7; color: #b45309; border: 1px solid #fde68a; font-weight: 700; }
  .badge-req-yes { background-color: #d1fae5; color: #047857; border: 1px solid #a7f3d0; font-weight: 600; }
  .table-att-req th { position: sticky; top: 0; z-index: 2; background-color: #f8fafc; font-size: 11px; text-transform: uppercase; letter-spacing: 0.4px; white-space: nowrap; }
  .table-att-req td { font-size: 12px; vertical-align: middle; }
  .table-att-req { width: 100%; table-layout: auto; }
  .btn-action-icon { width: 28px; height: 28px; padding: 0; display: inline-flex; align-items: center; justify-content: center; border-radius: 6px; border: 1px solid #e2e8f0; background: #fff; transition: all 0.15s ease; }
  .btn-action-icon:hover { transform: scale(1.08); background: #f1f5f9; }
  .avatar-initial { width: 28px; height: 28px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-weight: 700; font-size: 11px; flex-shrink: 0; }
  @media (max-width: 768px) {
    .table-att-req th, .table-att-req td { font-size: 10px; padding: 6px 4px; }
    .avatar-initial { width: 24px; height: 24px; font-size: 10px; }
    .badge { font-size: 10px !important; padding: 2px 5px !important; }
  }
  .form-switch .form-check-input.switch-att-req { width: 42px; height: 22px; cursor: pointer; }
  .form-switch .form-check-input.switch-att-req:checked { background-color: #10b981; border-color: #10b981; }
  .form-switch .form-check-input.switch-att-req:not(:checked) { background-color: #f59e0b; border-color: #f59e0b; }
</style>

<div class="content container-fluid">
  <!-- Page Header -->
  <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-4">
    <div>
      <h4 class="mb-1 text-dark fw-bold">
        <i class="ti ti-calendar-off me-2 text-primary"></i>Employee Attendance Requirement for Salary Calculation
      </h4>
      <p class="text-muted mb-0 fs-13">Configure whether employee attendance is required for monthly salary calculation. Employees marked as 'NO' are exempt from attendance and receive 100% full salary without attendance deductions.</p>
    </div>
    <div class="d-flex gap-2 mt-2 mt-md-0">
      <button class="btn btn-outline-success shadow-sm rounded-2 px-3 py-2 fw-semibold d-inline-flex align-items-center gap-1" onclick="exportRequirementListToExcel();">
        <i class="ti ti-file-spreadsheet"></i> Export Excel
      </button>
      <button class="btn btn-primary shadow-sm rounded-2 px-3 py-2 fw-semibold d-inline-flex align-items-center gap-1" id="btnOpenMarkModal">
        <i class="ti ti-user-plus"></i> + Mark Employee (YES / NO)
      </button>
    </div>
  </div>

  <!-- KPI Summary Cards -->
  <div class="mb-4">
    <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 g-3">
      <!-- Total Active Employees Card -->
      <div class="col">
        <div class="card border-0 shadow-sm rounded-3 bg-white h-100 att-req-kpi-card">
          <div class="card-body p-3">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <small class="text-uppercase text-muted fw-bold" style="font-size: 0.72rem; letter-spacing: 0.5px;">TOTAL ACTIVE EMPLOYEES</small>
                <h4 class="fw-bold text-dark mb-0 mt-1" id="kpiTotalEmp">0</h4>
              </div>
              <div class="avatar avatar-md bg-primary-subtle text-primary rounded-circle d-flex align-items-center justify-content-center p-2" style="width: 46px; height: 46px;">
                <i class="ti ti-users fs-3"></i>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Attendance Not Required (NO) Card - Highlighted -->
      <div class="col">
        <div class="card border-0 shadow-sm rounded-3 bg-white h-100 att-req-kpi-card" style="border-left: 4px solid #f59e0b !important;">
          <div class="card-body p-3">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <small class="text-uppercase text-warning fw-bold" style="font-size: 0.72rem; letter-spacing: 0.5px;">ATTENDANCE NOT REQUIRED (NO)</small>
                <div class="d-flex align-items-baseline gap-2 mt-1">
                  <h4 class="fw-bold text-warning mb-0" id="kpiNotReqEmp">0</h4>
                  <small class="text-muted fw-semibold" id="kpiNotReqPercent">(0%)</small>
                </div>
              </div>
              <div class="avatar avatar-md bg-warning-subtle text-warning rounded-circle d-flex align-items-center justify-content-center p-2" style="width: 46px; height: 46px;">
                <i class="ti ti-calendar-off fs-3"></i>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Attendance Required (YES) Card -->
      <div class="col">
        <div class="card border-0 shadow-sm rounded-3 bg-white h-100 att-req-kpi-card" style="border-left: 4px solid #10b981 !important;">
          <div class="card-body p-3">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <small class="text-uppercase text-success fw-bold" style="font-size: 0.72rem; letter-spacing: 0.5px;">ATTENDANCE REQUIRED (YES)</small>
                <div class="d-flex align-items-baseline gap-2 mt-1">
                  <h4 class="fw-bold text-success mb-0" id="kpiReqEmp">0</h4>
                  <small class="text-muted fw-semibold" id="kpiReqPercent">(0%)</small>
                </div>
              </div>
              <div class="avatar avatar-md bg-success-subtle text-success rounded-circle d-flex align-items-center justify-content-center p-2" style="width: 46px; height: 46px;">
                <i class="ti ti-calendar-check fs-3"></i>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Filter & Search Card -->
  <div class="card border-0 shadow-sm rounded-3 mb-4 bg-white">
    <div class="card-body p-3">
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
        <!-- Filter View Pills: Default is "NO" (Attendance Not Required) -->
        <div class="d-flex flex-wrap align-items-center gap-2" id="filterPillsContainer">
          <button type="button" class="view-pill-btn pill-no active" data-filter="no" id="btnFilterNo">
            <i class="ti ti-calendar-off me-1"></i> Attendance Not Required (NO)
            <span class="badge bg-white text-dark ms-1 rounded-pill" id="badgePillNo">0</span>
          </button>
          <button type="button" class="view-pill-btn pill-yes" data-filter="yes" id="btnFilterYes">
            <i class="ti ti-calendar-check me-1"></i> Attendance Required (YES)
            <span class="badge bg-white text-dark ms-1 rounded-pill" id="badgePillYes">0</span>
          </button>
          <button type="button" class="view-pill-btn" data-filter="all" id="btnFilterAll">
            <i class="ti ti-list me-1"></i> All Employees
            <span class="badge bg-secondary ms-1 rounded-pill" id="badgePillAll">0</span>
          </button>
        </div>

        <!-- Right Side: Department Filter & Live Search -->
        <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
          <!-- Department Filter -->
          <div style="min-width: 180px;">
            <select class="form-select form-select-sm shadow-none" id="filterDepartment">
              <option value="all">All Departments</option>
            </select>
          </div>

          <!-- Live Search Input -->
          <div class="input-group input-group-sm" style="width: 260px;">
            <span class="input-group-text bg-light border-end-0"><i class="ti ti-search text-muted"></i></span>
            <input type="text" class="form-control border-start-0 shadow-none" id="searchRequirementInput" placeholder="Search ID, name, dept...">
            <button class="btn btn-outline-secondary border-start-0" type="button" id="btnClearSearch" title="Clear search" style="display:none;">
              <i class="ti ti-x"></i>
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Main Data Table Card -->
  <div class="card border-0 shadow-sm rounded-3 bg-white">
    <div class="card-header bg-white border-bottom py-3 d-flex align-items-center justify-content-between">
      <div class="d-flex align-items-center gap-2">
        <h5 class="card-title fw-bold text-dark mb-0" id="tableHeaderTitle">
          <i class="ti ti-calendar-off me-2 text-warning"></i>Employees with Attendance NOT Required (NO)
        </h5>
        <span class="badge bg-primary-subtle text-primary rounded-pill px-2.5 py-1" id="recordCountBadge">0 records</span>
      </div>
      <div class="text-muted fs-12">
        <i class="ti ti-info-circle me-1"></i>Toggle switch or click edit to change attendance requirement.
      </div>
    </div>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 table-att-req" id="attendanceRequirementTable">
          <thead>
            <tr>
              <th class="text-center" style="width: 40px;">#</th>
              <th style="min-width: 180px;">Employee Name &amp; Designation</th>
              <th style="min-width: 100px;">Joining Date</th>
              <th class="text-center" style="min-width: 200px;">isAttendanceRequired</th>
              <th style="min-width: 160px;">Remarks / Reason</th>
              <th style="min-width: 100px;">Last Updated</th>
              <th class="text-center" style="width: 60px;">Action</th>
            </tr>
          </thead>
          <tbody id="attendanceRequirementTbody">
            <tr>
              <td colspan="7" class="text-center py-5">
                <div class="spinner-border text-primary" role="status">
                  <span class="visually-hidden">Loading...</span>
                </div>
                <p class="text-muted mt-2 mb-0">Loading employees attendance requirement data...</p>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
    <div class="card-footer bg-white border-top py-2 d-flex align-items-center justify-content-between">
      <small class="text-muted" id="footerSummaryText">Showing 0 records</small>
      <small class="text-muted"><i class="ti ti-shield-check text-success me-1"></i>Default is <strong>YES</strong>. 'NO' bypasses attendance punches during salary calculation.</small>
    </div>
  </div>
</div>

<!-- Modal: Mark Employee Attendance Requirement (YES / NO) -->
<div class="modal fade" id="markRequirementModal" tabindex="-1" aria-labelledby="markRequirementModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-primary text-white py-3">
        <h5 class="modal-title fw-bold" id="markRequirementModalLabel">
          <i class="ti ti-user-check me-2"></i>Mark Employee Attendance Requirement
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form id="attendanceRequirementForm">
        <div class="modal-body p-4">
          <!-- Employee Select -->
          <div class="mb-3">
            <label for="modalEmployeeSelect" class="form-label fw-bold text-dark fs-13">
              Employee <span class="text-danger">*</span>
            </label>
            <select class="form-select select2" id="modalEmployeeSelect" name="EmployeeID" required style="width: 100%;">
              <option value="">-- Choose Employee --</option>
            </select>
            <div class="form-text fs-12 mt-1" id="selectedEmpCurrentStatusText"></div>
          </div>

          <!-- Attendance Requirement Radio -->
          <div class="mb-3">
            <label class="form-label fw-bold text-dark fs-13">
              Attendance Required for Salary Calculation? <span class="text-danger">*</span>
            </label>
            <div class="border rounded-3 p-3 bg-light">
              <div class="form-check mb-2">
                <input class="form-check-input" type="radio" name="isAttendanceRequired" id="optReqNo" value="no" checked>
                <label class="form-check-label fw-bold text-dark" for="optReqNo">
                  <span class="badge badge-req-no px-2 py-1 me-1"><i class="ti ti-calendar-off me-1"></i>NO</span>
                  Attendance Not Required (Exempt)
                </label>
                <div class="text-muted fs-12 ms-4">
                  Employee does NOT need daily attendance punches. Salary calculation will pay 100% full month salary with 0 LOP / absence deduction.
                </div>
              </div>
              <hr class="my-2">
              <div class="form-check">
                <input class="form-check-input" type="radio" name="isAttendanceRequired" id="optReqYes" value="yes">
                <label class="form-check-label fw-bold text-dark" for="optReqYes">
                  <span class="badge badge-req-yes px-2 py-1 me-1"><i class="ti ti-check me-1"></i>YES</span>
                  Attendance Required (Default)
                </label>
                <div class="text-muted fs-12 ms-4">
                  Standard tracking. Salary calculation is based on daily punches, leaves, and approvals.
                </div>
              </div>
            </div>
          </div>

          <!-- Remarks / Reason -->
          <div class="mb-2">
            <label for="modalRemarkInput" class="form-label fw-bold text-dark fs-13">
              Remarks / Exemption Reason
            </label>
            <textarea class="form-control shadow-none" id="modalRemarkInput" name="remark" rows="2" placeholder="e.g. Director, Managing Partner, Field Marketing, Remote Consultant, Management Approval..."></textarea>
            <div class="form-text fs-12">Optional note or justification for audit records.</div>
          </div>
        </div>
        <div class="modal-footer bg-light py-2">
          <button type="button" class="btn btn-outline-secondary px-3" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary px-4 fw-semibold" id="btnSaveRequirement">
            <span class="spinner-border spinner-border-sm me-1 d-none" id="spinnerSaveReq"></span>
            <i class="ti ti-device-floppy me-1"></i> Save Changes
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php include('footer.php'); ?>
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>

<script type="text/javascript">
var routurl = $("body").data("routurl") || $("#hidden_routurl").val() || "";
var projectid = $("body").data("projectid") || "";
var currentFilter = 'no'; // Default to 'NO' as requested by user
var allLoadedData = [];
var filteredData = [];
var activeEmployeesDropdownData = [];

$(document).ready(function() {
    // Initialize select2 if available
    if ($.fn.select2) {
        $('#modalEmployeeSelect').select2({
            dropdownParent: $('#markRequirementModal'),
            placeholder: '-- Search & Choose Employee --',
            allowClear: true,
            width: '100%'
        });
    }

    // Load initial data
    loadRequirementData('no');
    loadDropdownEmployees();

    // Filter view pill click
    $('#filterPillsContainer').on('click', '.view-pill-btn', function() {
        var filterVal = $(this).data('filter');
        $('#filterPillsContainer .view-pill-btn').removeClass('active');
        $(this).addClass('active');
        currentFilter = filterVal;
        
        // Update Table Title
        if (filterVal === 'no') {
            $('#tableHeaderTitle').html('<i class="ti ti-calendar-off me-2 text-warning"></i>Employees with Attendance NOT Required (NO)');
        } else if (filterVal === 'yes') {
            $('#tableHeaderTitle').html('<i class="ti ti-calendar-check me-2 text-success"></i>Employees with Attendance REQUIRED (YES)');
        } else {
            $('#tableHeaderTitle').html('<i class="ti ti-users me-2 text-primary"></i>All Employees Attendance Requirement');
        }

        loadRequirementData(filterVal);
    });

    // Department filter change
    $('#filterDepartment').on('change', function() {
        applyClientFilters();
    });

    // Search input typing
    $('#searchRequirementInput').on('input', function() {
        var val = $(this).val().trim();
        if (val.length > 0) {
            $('#btnClearSearch').show();
        } else {
            $('#btnClearSearch').hide();
        }
        applyClientFilters();
    });

    // Clear search
    $('#btnClearSearch').on('click', function() {
        $('#searchRequirementInput').val('');
        $(this).hide();
        applyClientFilters();
    });

    // Open Add Modal
    $('#btnOpenMarkModal').on('click', function() {
        $('#attendanceRequirementForm')[0].reset();
        $('#modalEmployeeSelect').val('').trigger('change.select2');
        $('#selectedEmpCurrentStatusText').html('');
        $('#optReqNo').prop('checked', true);
        $('#modalRemarkInput').val('');
        $('#markRequirementModalLabel').html('<i class="ti ti-user-check me-2"></i>Mark Employee Attendance Requirement');
        $('#modalEmployeeSelect').prop('disabled', false);
        $('#markRequirementModal').modal('show');
    });

    // Employee dropdown selection change in modal
    $('#modalEmployeeSelect').on('change', function() {
        var empId = $(this).val();
        if (!empId) {
            $('#selectedEmpCurrentStatusText').html('');
            return;
        }
        var emp = activeEmployeesDropdownData.find(function(e) { return e.EmployeeID == empId; });
        if (emp) {
            var currNorm = emp.isAttendanceRequiredNormalized || (emp.isAttendanceRequired == 'no' ? 'NO' : 'YES');
            if (currNorm === 'NO') {
                $('#optReqNo').prop('checked', true);
                $('#selectedEmpCurrentStatusText').html('<span class="badge badge-req-no me-1">Current: NO</span> Attendance is currently NOT required for this employee.');
            } else {
                $('#optReqYes').prop('checked', true);
                $('#selectedEmpCurrentStatusText').html('<span class="badge badge-req-yes me-1">Current: YES</span> Attendance is currently required for this employee.');
            }
            if (emp.remark) {
                $('#modalRemarkInput').val(emp.remark);
            }
        }
    });

    // Form submission
    $('#attendanceRequirementForm').on('submit', function(e) {
        e.preventDefault();
        var empId = $('#modalEmployeeSelect').val();
        var reqVal = $('input[name="isAttendanceRequired"]:checked').val() || 'yes';
        var remark = $('#modalRemarkInput').val().trim();

        if (!empId) {
            Swal.fire('Required', 'Please select an employee.', 'warning');
            return;
        }

        $('#btnSaveRequirement').prop('disabled', true);
        $('#spinnerSaveReq').removeClass('d-none');

        $.ajax({
            url: routurl + 'modal/hrm_salarymodal.php?action=updateEmployeeAttendanceRequirement',
            type: 'POST',
            data: {
                EmployeeID: empId,
                isAttendanceRequired: reqVal,
                remark: remark,
                projectid: projectid
            },
            dataType: 'json',
            success: function(res) {
                $('#btnSaveRequirement').prop('disabled', false);
                $('#spinnerSaveReq').addClass('d-none');
                if (res && res.status === 'success') {
                    $('#markRequirementModal').modal('hide');
                    Swal.fire({
                        icon: 'success',
                        title: 'Updated Successfully',
                        text: res.message,
                        timer: 2000,
                        showConfirmButton: false
                    });
                    loadRequirementData(currentFilter);
                    loadDropdownEmployees();
                } else {
                    Swal.fire('Error', res.message || 'Failed to update requirement.', 'error');
                }
            },
            error: function(err) {
                $('#btnSaveRequirement').prop('disabled', false);
                $('#spinnerSaveReq').addClass('d-none');
                Swal.fire('Error', 'Server connection error.', 'error');
            }
        });
    });
});

// Load main table data via AJAX
function loadRequirementData(filterVal) {
    filterVal = filterVal || currentFilter;
    $('#attendanceRequirementTbody').html(`
        <tr>
            <td colspan="7" class="text-center py-5">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="text-muted mt-2 mb-0">Loading employees attendance requirement data...</p>
            </td>
        </tr>
    `);

    $.ajax({
        url: routurl + 'modal/hrm_salarymodal.php?action=fetchAttendanceRequirementList',
        type: 'POST',
        data: {
            projectid: projectid,
            filter: filterVal,
            status: 'Active'
        },
        dataType: 'json',
        success: function(res) {
            if (res && res.status === 'success') {
                allLoadedData = res.data || [];

                // Update KPIs
                var kpi = res.kpi || {};
                var total = parseInt(kpi.totalEmployees || 0);
                var notReq = parseInt(kpi.totalNotRequired || 0);
                var req = parseInt(kpi.totalRequired || 0);

                $('#kpiTotalEmp').text(total);
                $('#kpiNotReqEmp').text(notReq);
                $('#kpiReqEmp').text(req);

                var notReqPct = total > 0 ? Math.round((notReq / total) * 100) : 0;
                var reqPct = total > 0 ? Math.round((req / total) * 100) : 0;

                $('#kpiNotReqPercent').text(`(${notReqPct}%)`);
                $('#kpiReqPercent').text(`(${reqPct}%)`);

                $('#badgePillNo').text(notReq);
                $('#badgePillYes').text(req);
                $('#badgePillAll').text(total);

                // Populate departments dropdown if empty
                if ($('#filterDepartment option').length <= 1 && res.departments && res.departments.length > 0) {
                    var deptOpts = '<option value="all">All Departments</option>';
                    res.departments.forEach(function(d) {
                        deptOpts += `<option value="${d.DepartmentID}">${d.DepartmentName}</option>`;
                    });
                    $('#filterDepartment').html(deptOpts);
                }

                applyClientFilters();
            } else {
                $('#attendanceRequirementTbody').html(`
                    <tr>
                        <td colspan="7" class="text-center py-5 text-danger">
                            <i class="ti ti-alert-triangle fs-2 d-block mb-2"></i>
                            Failed to load attendance requirement data.
                        </td>
                    </tr>
                `);
            }
        },
        error: function() {
            $('#attendanceRequirementTbody').html(`
                <tr>
                    <td colspan="7" class="text-center py-5 text-danger">
                        <i class="ti ti-wifi-off fs-2 d-block mb-2"></i>
                        Server connection error while fetching data.
                    </td>
                </tr>
            `);
        }
    });
}

// Client-side filtering for live search and department
function applyClientFilters() {
    var search = $('#searchRequirementInput').val().toLowerCase().trim();
    var deptId = $('#filterDepartment').val();

    filteredData = allLoadedData.filter(function(row) {
        // Department check
        if (deptId && deptId !== 'all' && row.DepartmentID != deptId) {
            return false;
        }

        // Search check
        if (search) {
            var fullName = (row.FullName || '').toLowerCase();
            var empId = String(row.EmployeeID || '').toLowerCase();
            var dept = (row.DepartmentName || '').toLowerCase();
            var desig = (row.DesignationName || '').toLowerCase();
            var mobile = (row.MobileNo || '').toLowerCase();
            var remark = (row.remark || '').toLowerCase();

            if (fullName.indexOf(search) === -1 &&
                empId.indexOf(search) === -1 &&
                dept.indexOf(search) === -1 &&
                desig.indexOf(search) === -1 &&
                mobile.indexOf(search) === -1 &&
                remark.indexOf(search) === -1) {
                return false;
            }
        }
        return true;
    });

    renderTableRows(filteredData);
}

// Render Table Rows
function renderTableRows(data) {
    var tbody = $('#attendanceRequirementTbody');
    tbody.empty();

    var count = data.length;
    $('#recordCountBadge').text(count + ' record' + (count === 1 ? '' : 's'));
    $('#footerSummaryText').text('Showing ' + count + ' record' + (count === 1 ? '' : 's'));

    if (count === 0) {
        var emptyMsg = (currentFilter === 'no') 
            ? 'No employees are marked as "NO" (Attendance Not Required). All employees currently require attendance.'
            : 'No employees found matching the selected filters.';
        tbody.html(`
            <tr>
                <td colspan="7" class="text-center py-5">
                    <div class="text-muted">
                        <i class="ti ti-search fs-1 text-secondary opacity-50 d-block mb-2"></i>
                        <h6 class="fw-bold mb-1">${emptyMsg}</h6>
                        <p class="small text-muted mb-0">Use the "+ Mark Employee" button above to exempt employees from attendance for salary calculation.</p>
                    </div>
                </td>
            </tr>
        `);
        return;
    }

    var avatarColors = [
        'bg-primary-subtle text-primary',
        'bg-success-subtle text-success',
        'bg-danger-subtle text-danger',
        'bg-warning-subtle text-warning',
        'bg-info-subtle text-info',
        'bg-secondary-subtle text-secondary'
    ];

    data.forEach(function(row, idx) {
        var isNo = (row.isAttendanceRequiredNormalized === 'NO');
        var colorClass = avatarColors[row.EmployeeID % avatarColors.length];
        var initial = (row.FirstName ? row.FirstName.charAt(0) : (row.FullName ? row.FullName.charAt(0) : 'E')).toUpperCase();
        var dojText = row.DateOfJoining ? formatDateDMY(row.DateOfJoining) : '-';
        var updatedText = row.updated_at ? formatDateDMY(row.updated_at) : '-';
        var remarkDisplay = row.remark ? escapeHtml(row.remark) : '<span class="text-muted fst-italic fs-12">No remarks</span>';

        var badgeHtml = isNo 
            ? `<span class="badge badge-req-no px-2.5 py-1.5 rounded-pill"><i class="ti ti-calendar-off me-1"></i>NO (Exempt)</span>`
            : `<span class="badge badge-req-yes px-2.5 py-1.5 rounded-pill"><i class="ti ti-check me-1"></i>YES (Required)</span>`;

        var switchChecked = !isNo ? 'checked' : '';
        var switchTitle = isNo 
            ? 'Currently NO. Click to require attendance (YES)' 
            : 'Currently YES. Click to exempt from attendance (NO)';

        var trHtml = `
            <tr data-employee-id="${row.EmployeeID}">
                <td class="text-center fw-semibold text-muted" style="font-size:11px;">${idx + 1}</td>
                <td>
                    <div class="d-flex align-items-center gap-2">
                        <div class="avatar-initial ${colorClass}">${initial}</div>
                        <div>
                            <div class="fw-bold text-dark fs-12">${escapeHtml(row.FullName || 'Unnamed')}</div>
                            <div class="text-muted" style="font-size:11px;">
                                <span class="text-primary font-monospace">#${row.EmployeeID}</span>
                                ${row.DesignationName ? ' &middot; ' + escapeHtml(row.DesignationName) : ''}
                                ${row.DepartmentName ? ' &middot; <span class=\'badge bg-light text-dark border\' style=\'font-size:10px;\'>' + escapeHtml(row.DepartmentName) + '</span>' : ''}
                            </div>
                        </div>
                    </div>
                </td>
                <td style="font-size:11px; white-space:nowrap; color:#64748b;">${dojText}</td>
                <td class="text-center">
                    <div class="d-flex align-items-center justify-content-center gap-2">
                        <div class="form-check form-switch m-0" title="${switchTitle}">
                            <input class="form-check-input switch-att-req" type="checkbox" role="switch" ${switchChecked} onchange="toggleRequirementSwitch(${row.EmployeeID}, this)">
                        </div>
                        <div>${badgeHtml}</div>
                    </div>
                </td>
                <td style="max-width: 160px; font-size:11px; color:#374151;">
                    <div class="text-truncate" title="${escapeHtml(row.remark || '')}">${remarkDisplay}</div>
                </td>
                <td style="font-size:11px; white-space:nowrap; color:#94a3b8;">${updatedText}</td>
                <td class="text-center">
                    <button class="btn btn-action-icon text-primary shadow-sm" onclick='openEditRequirementModal(${JSON.stringify(row)})' title="Edit requirement and remarks">
                        <i class="ti ti-edit" style="font-size:13px;"></i>
                    </button>
                </td>
            </tr>
        `;
        tbody.append(trHtml);
    });
}

// Instant toggle switch in table row
function toggleRequirementSwitch(employeeId, checkboxEl) {
    var isChecked = $(checkboxEl).is(':checked');
    var newVal = isChecked ? 'yes' : 'no';
    var newDisplay = isChecked ? 'YES (Attendance Required)' : 'NO (Attendance Not Required / Exempt)';

    var confirmTitle = isChecked 
        ? 'Set Attendance to REQUIRED (YES)?' 
        : 'Set Attendance to NOT REQUIRED (NO)?';
    var confirmText = isChecked
        ? `Employee #${employeeId} will now require daily attendance punches and approvals for salary calculation.`
        : `Employee #${employeeId} will be EXEMPT from attendance punches and will receive 100% full salary without attendance deductions.`;

    Swal.fire({
        title: confirmTitle,
        text: confirmText,
        icon: isChecked ? 'question' : 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, Confirm',
        cancelButtonText: 'Cancel',
        confirmButtonColor: isChecked ? '#10b981' : '#f59e0b',
        cancelButtonColor: '#6c757d'
    }).then(function(result) {
        if (result.isConfirmed) {
            $.ajax({
                url: routurl + 'modal/hrm_salarymodal.php?action=updateEmployeeAttendanceRequirement',
                type: 'POST',
                data: {
                    EmployeeID: employeeId,
                    isAttendanceRequired: newVal,
                    projectid: projectid
                },
                dataType: 'json',
                success: function(res) {
                    if (res && res.status === 'success') {
                        Swal.fire({
                            icon: 'success',
                            title: 'Status Updated',
                            text: res.message,
                            timer: 1800,
                            showConfirmButton: false
                        });
                        loadRequirementData(currentFilter);
                        loadDropdownEmployees();
                    } else {
                        // Revert checkbox state
                        $(checkboxEl).prop('checked', !isChecked);
                        Swal.fire('Error', res.message || 'Failed to update requirement.', 'error');
                    }
                },
                error: function() {
                    $(checkboxEl).prop('checked', !isChecked);
                    Swal.fire('Error', 'Server connection error.', 'error');
                }
            });
        } else {
            // User cancelled -> revert switch state
            $(checkboxEl).prop('checked', !isChecked);
        }
    });
}

// Open Edit Modal for a specific row
function openEditRequirementModal(row) {
    $('#attendanceRequirementForm')[0].reset();
    $('#markRequirementModalLabel').html('<i class="ti ti-edit me-2"></i>Edit Attendance Requirement - #' + row.EmployeeID + ' ' + (row.FullName || ''));
    
    // Set employee in select
    $('#modalEmployeeSelect').val(row.EmployeeID).trigger('change.select2');
    $('#modalEmployeeSelect').prop('disabled', true); // Cannot change employee when editing

    var isNo = (row.isAttendanceRequiredNormalized === 'NO' || row.isAttendanceRequired == 'no');
    if (isNo) {
        $('#optReqNo').prop('checked', true);
        $('#selectedEmpCurrentStatusText').html('<span class="badge badge-req-no me-1">Current: NO</span> Attendance is currently NOT required.');
    } else {
        $('#optReqYes').prop('checked', true);
        $('#selectedEmpCurrentStatusText').html('<span class="badge badge-req-yes me-1">Current: YES</span> Attendance is currently required.');
    }

    $('#modalRemarkInput').val(row.remark || '');
    $('#markRequirementModal').modal('show');
}

// Re-enable employee select if modal is closed
$('#markRequirementModal').on('hidden.bs.modal', function () {
    $('#modalEmployeeSelect').prop('disabled', false);
});

// Load active employees for the modal select2 dropdown
function loadDropdownEmployees() {
    $.ajax({
        url: routurl + 'modal/hrm_salarymodal.php?action=getActiveEmployeesForRequirementDropdown',
        type: 'POST',
        data: { projectid: projectid },
        dataType: 'json',
        success: function(res) {
            if (res && res.status === 'success' && res.data) {
                activeEmployeesDropdownData = res.data;
                var opts = '<option value="">-- Choose Employee --</option>';
                res.data.forEach(function(emp) {
                    var statusTag = (emp.isAttendanceRequiredNormalized === 'NO') ? ' [Current: NO - Exempt]' : ' [Current: YES]';
                    var dept = emp.DepartmentName ? ' (' + emp.DepartmentName + ')' : '';
                    opts += `<option value="${emp.EmployeeID}">#${emp.EmployeeID} - ${emp.FullName}${dept}${statusTag}</option>`;
                });
                $('#modalEmployeeSelect').html(opts);
            }
        }
    });
}

// Export to Excel using SheetJS
function exportRequirementListToExcel() {
    if (!filteredData || filteredData.length === 0) {
        Swal.fire('No Data', 'There are no records to export.', 'warning');
        return;
    }

    var exportRows = [];
    filteredData.forEach(function(row, idx) {
        exportRows.push({
            "S.No": idx + 1,
            "Employee ID": row.EmployeeID,
            "Employee Name": row.FullName || '',
            "Designation": row.DesignationName || '',
            "Department": row.DepartmentName || '',
            "Joining Date": row.DateOfJoining ? formatDateDMY(row.DateOfJoining) : '',
            "Attendance Required": row.isAttendanceRequiredNormalized || (row.isAttendanceRequired == 'no' ? 'NO' : 'YES'),
            "Exemption Effect": (row.isAttendanceRequiredNormalized === 'NO' ? 'Exempt from Attendance (100% Salary)' : 'Punches & Leaves Tracked'),
            "Remarks / Reason": row.remark || '',
            "Last Updated": row.updated_at ? formatDateDMY(row.updated_at) : ''
        });
    });

    if (typeof XLSX !== 'undefined') {
        var ws = XLSX.utils.json_to_sheet(exportRows);
        var wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, "Attendance Requirement");
        var filename = 'Employee_Attendance_Requirement_' + (currentFilter.toUpperCase()) + '_' + new Date().toISOString().split('T')[0] + '.xlsx';
        XLSX.writeFile(wb, filename);
    } else {
        alert('Excel library not loaded.');
    }
}

// Utility: Format Date YYYY-MM-DD to DD-Mon-YYYY
function formatDateDMY(dateStr) {
    if (!dateStr) return '';
    var d = new Date(dateStr);
    if (isNaN(d.getTime())) return dateStr;
    var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    var day = ('0' + d.getDate()).slice(-2);
    var month = months[d.getMonth()];
    var year = d.getFullYear();
    return day + '-' + month + '-' + year;
}

// Utility: Escape HTML
function escapeHtml(text) {
    if (!text) return '';
    return String(text)
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}
</script>

