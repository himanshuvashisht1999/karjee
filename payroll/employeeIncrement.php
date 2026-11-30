<?php
if(isset($_GET['vw'])==1){

}else{
  require('header.php');
}
?>
<style>
.search-autocomplete-wrapper {
    position: relative;
}
.search-autocomplete-results {
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    z-index: 1050;
    max-height: 380px;
    overflow-y: auto;
    background: #ffffff !important;
    border: 2px solid #3b82f6 !important;
    border-radius: 0 0 10px 10px;
    box-shadow: 0 15px 35px rgba(0, 0, 0, 0.2) !important;
    display: none;
}
.search-result-item {
    padding: 12px 18px !important;
    border-bottom: 1px solid #e2e8f0 !important;
    cursor: pointer !important;
    transition: all 0.2s ease !important;
    background: #ffffff !important;
    font-size: 15px !important;
    line-height: 1.5 !important;
}
.search-result-item:hover, .search-result-item.active-item {
    background-color: #f0f9ff !important;
    border-left: 4px solid #2563eb !important;
}
.search-result-item:last-child {
    border-bottom: none !important;
}
.emp-title-name {
    font-size: 16px !important;
    font-weight: 700 !important;
    color: #0f172a !important;
    display: flex !important;
    align-items: center !important;
    gap: 8px !important;
}
.emp-meta-badge {
    font-size: 13px !important;
    font-weight: 500 !important;
    color: #475569 !important;
    margin-top: 5px !important;
    display: flex !important;
    flex-wrap: wrap !important;
    gap: 14px !important;
}
.emp-meta-badge strong {
    color: #0f172a !important;
    font-weight: 600 !important;
}
.emp-id-tag {
    font-size: 12px !important;
    padding: 2px 8px !important;
    border-radius: 4px !important;
    background-color: #f1f5f9 !important;
    color: #334155 !important;
    border: 1px solid #cbd5e1 !important;
    font-weight: 600 !important;
}
#employeeincrementcontainer table tfoot tr td,
.inc-summary-total-row,
.inc-summary-total-row td {
    font-size: 16px !important;
    line-height: 1.6 !important;
    padding: 12px 16px !important;
    height: auto !important;
    vertical-align: middle !important;
    background-color: #d1fae5 !important;
}
/* Old + Increment = New strip */
.inc-sum-lbl { font-size: 12.5px !important; color: #64748b !important; line-height: 1.4 !important; }
.inc-sum-val { font-size: 20px !important; font-weight: 700 !important; line-height: 1.3 !important; }
.inc-sum-new { font-size: 26px !important; font-weight: 800 !important; color: #15803d !important; line-height: 1.3 !important; }
.inc-sum-op { font-size: 26px !important; font-weight: 700 !important; color: #94a3b8 !important; }
#incBreakupTable td, #incBreakupTable th { font-size: 14px !important; }
/* % / ₹ toggle: clear selected state */
.inc-mode-group .btn { background: #fff !important; color: #15803d !important; border-color: #15803d !important; }
.inc-mode-group .btn-check:checked + .btn { background: #15803d !important; color: #fff !important; border-color: #15803d !important; }
</style>

<div class="container mt-3 mb-5" id="employeeincrementcontainer">
    <h4 class="text-center fw-bold text-dark mb-3"><i class="fa fa-line-chart me-2 text-primary"></i> Employee Salary Increment</h4>

    <!-- Card 1: Search Employee -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white py-3 border-bottom">
            <h5 class="fw-bold text-dark mb-0"><i class="fa fa-search me-2 text-primary"></i> Search & Select Employee</h5>
        </div>
        <div class="card-body p-4">
            <div class="row">
                <div class="col-md-12 search-autocomplete-wrapper">
                    <label class="form-label fw-semibold text-dark">Search Employee (Name, Father Name, Joining Date, Contact No)</label>
                    <div class="input-group input-group-lg shadow-sm">
                        <span class="input-group-text bg-white"><i class="fa fa-search text-muted"></i></span>
                        <input type="text" id="empSearchInput" class="form-control fw-semibold" placeholder="Type Employee Name, Father Name, DOJ (YYYY-MM-DD), or Contact No..." autocomplete="off" />
                        <button class="btn btn-outline-secondary" type="button" id="clearSearchBtn"><i class="fa fa-times"></i> Clear</button>
                    </div>
                    <div id="empDropdownMenu" class="search-autocomplete-results"></div>
                </div>
            </div>

            <!-- Selected Employee Info Card (Hidden initially) -->
            <div id="selectedEmpInfoCard" class="mt-4 p-3 bg-light rounded border border-primary border-opacity-25 d-none">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <h5 class="fw-bold text-primary mb-1" id="selEmpName">--</h5>
                        <div class="d-flex flex-wrap gap-3 text-muted small mt-1">
                            <span><i class="fa fa-user me-1"></i> Father: <strong class="text-dark" id="selEmpFather">--</strong></span>
                            <span><i class="fa fa-calendar me-1"></i> DOJ: <strong class="text-dark" id="selEmpDOJ">--</strong></span>
                            <span><i class="fa fa-phone me-1"></i> Contact: <strong class="text-dark" id="selEmpContact">--</strong></span>
                            <span><i class="fa fa-id-badge me-1"></i> ID: <strong class="text-dark" id="selEmpID">--</strong></span>
                        </div>
                    </div>
                    <span class="badge bg-success px-3 py-2 fs-6">Selected</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Increment Workflow Div (Hidden until employee selected) -->
    <div id="incrementSectionDiv" class="d-none">
        <!-- One card: increment inputs, Old + Increment = New, editable new breakup, save -->
        <div class="card shadow-sm border-success">
            <div class="card-header bg-success text-white py-2">
                <h5 class="fw-bold mb-0 text-white" style="font-size:16px !important;"><i class="fa fa-line-chart me-2"></i> Salary Increment</h5>
            </div>
            <div class="card-body p-3">
                <!-- 1. Inputs in one row -->
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold text-dark mb-1">Increment by</label>
                        <div class="btn-group w-100 inc-mode-group" role="group">
                            <input type="radio" class="btn-check" name="incrementType" id="incTypePercent" value="Percentage" checked>
                            <label class="btn btn-outline-success fw-bold" for="incTypePercent">Percentage %</label>
                            <input type="radio" class="btn-check" name="incrementType" id="incTypeAmount" value="Amount">
                            <label class="btn btn-outline-success fw-bold" for="incTypeAmount">Amount ₹</label>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-6">
                        <label for="incrementValueInput" class="form-label fw-semibold text-dark mb-1">Increment <span id="incValueLabel">(%)</span> <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0" class="form-control fw-bold border-success" id="incrementValueInput" placeholder="e.g. 5" value="" />
                    </div>
                    <div class="col-lg-3 col-md-6">
                        <label for="affectedFromDate" class="form-label fw-semibold text-dark mb-1">Effective From <span class="text-danger">*</span></label>
                        <input type="date" class="form-control fw-semibold" id="affectedFromDate" value="" />
                    </div>
                    <div class="col-lg-4 col-md-6">
                        <label for="incrementRemarks" class="form-label fw-semibold text-dark mb-1">Remarks</label>
                        <input type="text" class="form-control" id="incrementRemarks" placeholder="e.g. Annual appraisal 2026" />
                    </div>
                    <div class="col-12 mt-1">
                        <small class="text-muted" id="incCurStartHint"></small>
                    </div>
                </div>

                <!-- 2. Old + Increment = New -->
                <div class="d-flex flex-wrap align-items-center justify-content-center gap-3 p-3 mt-3 rounded border bg-light text-center">
                    <div><div class="inc-sum-lbl">Old Gross</div><div class="inc-sum-val text-secondary" id="previewOldGross">₹ 0.00</div></div>
                    <div class="inc-sum-op">+</div>
                    <div><div class="inc-sum-lbl">Increment (<span id="previewIncTag">0%</span>)</div><div class="inc-sum-val text-primary" id="previewIncAddition">₹ 0.00</div></div>
                    <div class="inc-sum-op">=</div>
                    <div><div class="inc-sum-lbl">New Monthly Gross</div><div class="inc-sum-new" id="previewNewGross">₹ 0.00</div></div>
                    <div class="vr d-none d-md-block mx-2"></div>
                    <div><div class="inc-sum-lbl">New Annual CTC</div><div class="inc-sum-val text-dark" id="previewNewCTC">₹ 0.00</div></div>
                </div>

                <!-- 3. New breakup (editable) -->
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3 mb-1">
                    <div class="small text-muted">Type the <b>New Monthly</b> (or <b>New Annual</b>) amount for each component. Nothing changes by itself — the total must equal the New Monthly Gross before you can save.</div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="incResetBreakupBtn"><i class="fa fa-undo me-1"></i> Reset to old amounts</button>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0" id="incBreakupTable" style="min-width: 760px;">
                        <thead class="table-light">
                            <tr>
                                <th>Component</th>
                                <th class="text-end">Old Monthly</th>
                                <th style="width: 130px;">% (view only)</th>
                                <th class="text-end" style="width: 140px;">New Monthly</th>
                                <th class="text-end" style="width: 150px;">New Annual</th>
                                <th class="text-end">Change</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            // key, label, % base, kind (pct = keeps its %, fixed = keeps its amount, balance = Special)
                            $incRowsDef = [
                                ['basic', 'Basic Salary', 'Gross', 'pct'],
                                ['hra', 'HRA', 'Basic', 'pct'],
                                ['conveyance', 'Conveyance', 'Gross', 'fixed'],
                                ['special', 'Special Allowance', 'Gross', 'balance'],
                            ];
                            foreach ($incRowsDef as $r) {
                                list($k, $label, $baseLbl, $kind) = $r;
                                // every component is typed by hand (New Monthly or New Annual); % is shown for information only
                                echo '<tr class="inc-row" data-comp="' . $k . '" data-kind="' . $kind . '">
                                    <td class="fw-bold">' . $label . '</td>
                                    <td class="text-end text-muted inc-old">₹ 0.00</td>
                                    <td class="text-muted small"><span class="inc-pct-show">0.00</span>% of ' . $baseLbl . '</td>
                                    <td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end fw-bold inc-mon" value="0.00"></td>
                                    <td><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end inc-ann" value="0.00"></td>
                                    <td class="text-end text-primary fw-semibold inc-chg">₹ 0.00</td>
                                </tr>';
                            }
                            ?>
                        </tbody>
                        <tfoot>
                            <tr class="table-success fw-bold">
                                <td>Total Gross</td>
                                <td class="text-end" id="footOldGross">₹ 0.00</td>
                                <td></td>
                                <td class="text-end text-success" id="footNewGross">₹ 0.00</td>
                                <td class="text-end" id="footNewCTC">₹ 0.00</td>
                                <td class="text-end text-primary" id="footIncGross">+ ₹ 0.00</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- 4. Check + save -->
                <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                    <div class="alert py-2 mb-0 fw-semibold flex-grow-1 d-none" id="incCheckMsg"></div>
                    <button type="button" class="btn btn-success px-4 py-2 fw-bold shadow-sm ms-auto" id="saveIncrementBtn">
                        <i class="fa fa-check-circle me-1"></i> Save Increment
                    </button>
                </div>
            </div>
        </div>

        <!-- Card 5: Salary Increment History Log -->
        <div class="card shadow-sm border-0 mt-4">
            <div class="card-header bg-white py-3 border-bottom">
                <h5 class="fw-bold text-dark mb-0"><i class="fa fa-history me-2 text-primary"></i> Salary Increment History Log</h5>
            </div>
            <div class="card-body p-4">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle text-center mb-0" id="incrementHistoryTable">
                        <thead class="table-dark">
                            <tr>
                                <th>#</th>
                                <th>Affected From Date</th>
                                <th>Valid Till Date</th>
                                <th>Increment Type</th>
                                <th>Value</th>
                                <th>Previous Gross (₹)</th>
                                <th>Increment Amount (₹)</th>
                                <th>New Gross (₹)</th>
                                <th>New Annual CTC (₹)</th>
                                <th>Remarks</th>
                                <th>Updated Date</th>
                            </tr>
                        </thead>
                        <tbody id="incrementHistoryTbody">
                            <tr><td colspan="11" class="text-center text-muted">No increment history found for this employee</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
if(isset($_GET['vw'])==1){

}else{
  require('footer.php');
}
?>

<script type="text/javascript">
let activeSearchIndex = -1;
let selectedEmployeeData = null;
let currentSalaryData = {
    gross: 0,
    ctc: 0,
    basic: 0,
    hra: 0,
    conveyance: 0,
    special: 0
};
let calculatedNewSalary = {
    gross: 0,
    ctc: 0,
    basic: 0,
    hra: 0,
    conveyance: 0,
    special: 0,
    incAmount: 0,
    incValue: 0
};

// Autocomplete Search Input Keydown & Input Handlers
$(document).on("input", "#empSearchInput", function() {
    let query = $(this).val().trim();
    if (query.length >= 1) {
        fetchEmployeeSearchResults(query);
    } else {
        $("#empDropdownMenu").hide().empty();
        activeSearchIndex = -1;
    }
});

$(document).on("keydown", "#empSearchInput", function(e) {
    let $items = $("#empDropdownMenu .search-result-item");
    if ($items.length === 0) return;

    if (e.key === "ArrowDown") {
        e.preventDefault();
        activeSearchIndex++;
        if (activeSearchIndex >= $items.length) activeSearchIndex = 0;
        highlightSearchResultItem($items);
    } else if (e.key === "ArrowUp") {
        e.preventDefault();
        activeSearchIndex--;
        if (activeSearchIndex < 0) activeSearchIndex = $items.length - 1;
        highlightSearchResultItem($items);
    } else if (e.key === "Enter") {
        e.preventDefault();
        if (activeSearchIndex >= 0 && activeSearchIndex < $items.length) {
            $items.eq(activeSearchIndex).click();
        }
    } else if (e.key === "Escape") {
        $("#empDropdownMenu").hide();
        activeSearchIndex = -1;
    }
});

function highlightSearchResultItem($items) {
    $items.removeClass("active-item");
    if (activeSearchIndex >= 0 && activeSearchIndex < $items.length) {
        let $active = $items.eq(activeSearchIndex);
        $active.addClass("active-item");
        $active[0].scrollIntoView({ block: "nearest", behavior: "smooth" });
    }
}

function fetchEmployeeSearchResults(query) {
    let baseurl = $("body").data("routurl") || "";
    $.ajax({
        type: "POST",
        url: baseurl + "modal/hrm_modal.php?action=SearchEmployeeForIncrement",
        data: {
            search: query,
            companyid: $("body").data("companyid"),
            subcompanyid: $("body").data("subcompanyid")
        },
        dataType: 'JSON',
        success: function(res) {
            let html = "";
            activeSearchIndex = -1;
            if (res && res.length > 0) {
                res.forEach(function(emp, index) {
                    html += `
                        <div class="search-result-item" data-empindex="${index}">
                            <div class="emp-title-name">
                                <i class="fa fa-user-circle text-primary" style="font-size: 18px !important;"></i>
                                <span>${emp.FullName}</span>
                                <span class="emp-id-tag">ID: ${emp.EmployeeID}</span>
                            </div>
                            <div class="emp-meta-badge">
                                <span><i class="fa fa-user me-1 text-secondary"></i> Father: <strong>${emp.FatherName}</strong></span>
                                <span><i class="fa fa-calendar me-1 text-secondary"></i> DOJ: <strong>${emp.DateOfJoining}</strong></span>
                                <span><i class="fa fa-phone me-1 text-secondary"></i> Contact: <strong>${emp.ContactNo}</strong></span>
                            </div>
                        </div>
                    `;
                });
                $("#empDropdownMenu").html(html).show();

                // Save current results on window object
                window._searchEmployeeResults = res;
            } else {
                $("#empDropdownMenu").html('<div class="p-3 text-center text-muted">No matching employee found</div>').show();
            }
        }
    });
}

$(document).on("click", ".search-result-item", function() {
    let index = $(this).data("empindex");
    if (window._searchEmployeeResults && window._searchEmployeeResults[index]) {
        selectEmployeeForIncrement(window._searchEmployeeResults[index]);
    }
});

$(document).on("click", "#clearSearchBtn", function() {
    $("#empSearchInput").val('');
    $("#empDropdownMenu").hide().empty();
    $("#selectedEmpInfoCard").addClass("d-none");
    $("#incrementSectionDiv").addClass("d-none");
    selectedEmployeeData = null;
    activeSearchIndex = -1;
});

function selectEmployeeForIncrement(emp) {
    selectedEmployeeData = emp;
    $("#empSearchInput").val(emp.FullName + " (" + emp.EmployeeID + ")");
    $("#empDropdownMenu").hide();

    $("#selEmpName").text(emp.FullName);
    $("#selEmpFather").text(emp.FatherName);
    $("#selEmpDOJ").text(emp.DateOfJoining);
    $("#selEmpContact").text(emp.ContactNo);
    $("#selEmpID").text(emp.EmployeeID);
    $("#selectedEmpInfoCard").removeClass("d-none");

    loadEmployeeSalaryAndHistory(emp.EmployeeID);
}

function loadEmployeeSalaryAndHistory(employeeid) {
    let baseurl = $("body").data("routurl") || "";

    // 1. Fetch current salary details
    hrm_EarningComponentWithSalaryDetails(employeeid, function(slData) {
        let monthlyGross = 0;
        let basicVal = 0;
        let hraVal = 0;
        let conveyanceVal = 0;
        let specialVal = 0;

        let currentStart = "";
        if (slData && slData.length > 0) {
            // amounts come from the current salary row (a % stored in EmployeeEarningValue is never used as rupees)
            let item = slData[0];
            basicVal = parseFloat(item.BasicSalary) || 0;
            hraVal = parseFloat(item.HRA) || 0;
            conveyanceVal = parseFloat(item.ConveyanceAllowance) || 0;
            specialVal = parseFloat(item.SpecialAllowance) || 0;
            monthlyGross = Math.round((basicVal + hraVal + conveyanceVal + specialVal) * 100) / 100;
            if (item.affectedfrom && item.affectedfrom !== "0000-00-00") currentStart = String(item.affectedfrom).slice(0, 10);
        }

        currentSalaryData = {
            gross: monthlyGross,
            ctc: monthlyGross * 12,
            basic: basicVal,
            hra: hraVal,
            conveyance: conveyanceVal,
            special: specialVal,
            start: currentStart
        };
        $("#incCurStartHint").text(currentStart
            ? "Current salary is from " + currentStart.split("-").reverse().join("-") + " — the effective date must be after this."
            : "");
        // default effective date: 1st of next month (and after the current salary start)
        let d = new Date(); d = new Date(d.getFullYear(), d.getMonth() + 1, 1);
        const ymd = x => x.getFullYear() + "-" + String(x.getMonth() + 1).padStart(2, "0") + "-" + String(x.getDate()).padStart(2, "0");
        while (currentStart && ymd(d) <= currentStart) d = new Date(d.getFullYear(), d.getMonth() + 1, 1);
        $("#affectedFromDate").val(ymd(d));
        $("#incrementValueInput").val("");
        incResetRows();

        $("#oldGrossText").text("₹ " + formatNum(currentSalaryData.gross));
        $("#oldCTCText").text("Annual CTC: ₹ " + formatNum(currentSalaryData.ctc));
        $("#oldBasicVal").text("₹ " + formatNum(currentSalaryData.basic));
        $("#oldHRAVal").text("₹ " + formatNum(currentSalaryData.hra));
        $("#oldConveyanceVal").text("₹ " + formatNum(currentSalaryData.conveyance));
        $("#oldSpecialVal").text("₹ " + formatNum(currentSalaryData.special));

        $("#incrementSectionDiv").removeClass("d-none");
        recalculateIncrementPreview();
    });

    // 2. Fetch history log
    $.ajax({
        type: "POST",
        url: baseurl + "modal/hrm_modal.php?action=GetEmployeeIncrementHistory",
        data: { employeeid: employeeid },
        dataType: 'JSON',
        success: function(histData) {
            let hhtml = "";
            if (histData && histData.length > 0) {
                histData.forEach(function(row, idx) {
                    let validTillBadge = (row.ValidTillDateFormatted === 'Present' || row.ValidTillDateFormatted === 'Active') 
                        ? '<span class="badge bg-success">Present</span>' 
                        : '<span class="badge bg-secondary">' + row.ValidTillDateFormatted + '</span>';

                    let incValText = (row.IncrementType === 'Initial Salary' || row.IncrementValue === 0) 
                        ? '-' 
                        : (row.IncrementType === 'Percentage' ? row.IncrementValue + '%' : '₹ ' + formatNum(row.IncrementValue));

                    let incAmtText = (row.IncrementAmount > 0) 
                        ? ('+ ₹ ' + formatNum(row.IncrementAmount)) 
                        : '₹ 0.00';

                    hhtml += `
                        <tr>
                            <td>${idx + 1}</td>
                            <td><span class="badge bg-primary">${row.AffectedFromDateFormatted}</span></td>
                            <td>${validTillBadge}</td>
                            <td><span class="badge ${row.IncrementType === 'Initial Salary' ? 'bg-info text-dark' : 'bg-dark'}">${row.IncrementType}</span></td>
                            <td>${incValText}</td>
                            <td>₹ ${formatNum(row.PreviousGross)}</td>
                            <td class="${row.IncrementAmount > 0 ? 'text-success fw-bold' : 'text-muted'}">${incAmtText}</td>
                            <td class="fw-bold text-success">₹ ${formatNum(row.NewGross)}</td>
                            <td class="fw-bold text-dark">₹ ${formatNum(row.NewCTC)}</td>
                            <td>${row.Remarks || '-'}</td>
                            <td class="text-muted small">${row.CreatedDateFormatted}</td>
                        </tr>
                    `;
                });
            } else {
                hhtml = '<tr><td colspan="11" class="text-center text-muted">No increment history found for this employee</td></tr>';
            }
            $("#incrementHistoryTbody").html(hhtml);
        }
    });
}

// Increment Type Radio Change
$(document).on("change", "input[name='incrementType']", function() {
    let mode = $(this).val();
    if (mode === "Percentage") {
        $("#incValueLabel").text("(%)");
        $("#incrementValueInput").attr("placeholder", "Enter % e.g. 10");
    } else {
        $("#incValueLabel").text("(₹)");
        $("#incrementValueInput").attr("placeholder", "Enter Amount e.g. 5000");
    }
    recalculateIncrementPreview();
});

// Increment Input Change
$(document).on("input change", "#incrementValueInput", function() {
    recalculateIncrementPreview();
});

/* =====================================================================
   New salary breakup after the increment - typed by hand
   - Increment % / ₹ only sets the target: New Monthly Gross = Old Gross + Increment
   - Each component's New Monthly / New Annual is typed by the admin (they stay in step:
     Annual = Monthly x 12); nothing is changed automatically
   - % column is information only (Basic % of Gross, HRA % of Basic, others % of Gross)
   - Save only when the components add up exactly to the New Monthly Gross
   ===================================================================== */
const INC_COMPS = ["basic", "hra", "conveyance", "special"];
let incModel = {}; // comp -> new monthly amount
function incR2(n) { return Math.round((parseFloat(n) || 0) * 100) / 100; }
function incNum(v) { var n = parseFloat(v); return isNaN(n) ? 0 : n; }
function incRow(comp) { return $("#incBreakupTable tr.inc-row[data-comp='" + comp + "']"); }
function incSet($inp, val) { if ($inp.length && $inp[0] !== document.activeElement) $inp.val((parseFloat(val) || 0).toFixed(2)); }

// new amounts start equal to the old amounts
function incResetRows() {
    incModel = {
        basic: incR2(currentSalaryData.basic),
        hra: incR2(currentSalaryData.hra),
        conveyance: incR2(currentSalaryData.conveyance),
        special: incR2(currentSalaryData.special)
    };
    recalculateIncrementPreview();
}

function incNewGross() {
    var incMode = $("input[name='incrementType']:checked").val();
    var incVal = incNum($("#incrementValueInput").val());
    var oldGross = currentSalaryData.gross;
    var incAmount = incR2(incMode === "Percentage" ? oldGross * incVal / 100 : incVal);
    return { incMode: incMode, incVal: incVal, incAmount: incAmount, newGross: incR2(oldGross + incAmount) };
}

function recalculateIncrementPreview() {
    if (!("basic" in incModel)) return;
    var g = incNewGross(), gross = g.newGross;
    var old = { basic: currentSalaryData.basic, hra: currentSalaryData.hra, conveyance: currentSalaryData.conveyance, special: currentSalaryData.special };
    var fmtChg = function (v) { return Math.abs(v) < 0.005 ? "₹ 0.00" : (v > 0 ? "+ ₹ " : "- ₹ ") + formatNum(Math.abs(v)); };
    var total = 0;
    INC_COMPS.forEach(function (comp) {
        var amt = incModel[comp], $tr = incRow(comp);
        total += amt;
        var base = comp === "hra" ? incModel.basic : gross;
        $tr.find(".inc-old").text("₹ " + formatNum(old[comp]));
        incSet($tr.find(".inc-mon"), amt);
        incSet($tr.find(".inc-ann"), amt * 12);
        $tr.find(".inc-pct-show").text(base > 0 ? (amt / base * 100).toFixed(2) : "0.00");
        $tr.find(".inc-chg").text(fmtChg(amt - old[comp]))
            .toggleClass("text-danger", amt - old[comp] < -0.005).toggleClass("text-primary", amt - old[comp] >= -0.005);
    });
    total = incR2(total);

    calculatedNewSalary = {
        gross: gross,
        ctc: gross * 12,
        basic: incModel.basic,
        hra: incModel.hra,
        conveyance: incModel.conveyance,
        special: incModel.special,
        incAmount: g.incAmount,
        incValue: g.incVal,
        incMode: g.incMode
    };

    $("#previewOldGross").text("₹ " + formatNum(currentSalaryData.gross));
    $("#previewIncAddition").text("₹ " + formatNum(g.incAmount));
    $("#previewIncTag").text(g.incMode === "Percentage" ? (g.incVal || 0) + "%" : "₹");
    $("#previewNewGross").text("₹ " + formatNum(gross));
    $("#previewNewCTC").text("₹ " + formatNum(gross * 12));
    $("#footOldGross").text("₹ " + formatNum(currentSalaryData.gross));
    $("#footNewGross").text("₹ " + formatNum(total));
    $("#footNewCTC").text("₹ " + formatNum(total * 12));
    var totalChg = incR2(total - currentSalaryData.gross);
    $("#footIncGross").text((totalChg < 0 ? "- ₹ " : "+ ₹ ") + formatNum(Math.abs(totalChg)));
    // total row turns red until it matches the New Monthly Gross
    $("#footNewGross").toggleClass("text-success", Math.abs(total - gross) <= 0.01).toggleClass("text-danger", Math.abs(total - gross) > 0.01);

    var st = incCheckState();
    $("#incCheckMsg").removeClass("d-none alert-success alert-danger alert-warning")
        .addClass(st.ok ? "alert-success" : (st.level || "alert-danger"))
        .html(st.ok
            ? '<i class="fa fa-check-circle me-1"></i> Components total ₹ ' + formatNum(total) + ' = New Monthly Gross ₹ ' + formatNum(gross) + ' — ready to save'
            : '<i class="fa fa-exclamation-triangle me-1"></i> ' + $("<div>").text(st.msg).html());
}

// checks before saving: increment > 0, nothing below zero, components = New Monthly Gross
function incCheckState() {
    var s = calculatedNewSalary;
    var total = incR2(s.basic + s.hra + s.conveyance + s.special);
    var diff = incR2(s.gross - total);
    var neg = [];
    if (s.basic < 0) neg.push("Basic Salary");
    if (s.hra < 0) neg.push("HRA");
    if (s.conveyance < 0) neg.push("Conveyance");
    if (s.special < 0) neg.push("Special Allowance");
    if (!(s.incAmount > 0)) return { ok: false, level: "alert-warning", msg: "Enter the increment (% or ₹) first." };
    if (neg.length) return { ok: false, msg: neg.join(", ") + " cannot be below zero." };
    if (diff > 0.01) return { ok: false, level: "alert-warning", msg: "Components total ₹ " + formatNum(total) + " — ₹ " + formatNum(diff) + " still to add to reach the New Monthly Gross ₹ " + formatNum(s.gross) + "." };
    if (diff < -0.01) return { ok: false, msg: "Components total ₹ " + formatNum(total) + " is ₹ " + formatNum(-diff) + " more than the New Monthly Gross ₹ " + formatNum(s.gross) + ". Reduce a component." };
    return { ok: true, msg: "" };
}

/* ---- events: only the box you type in changes (Monthly <-> Annual of the same row) ---- */
$(document).on("input change", "#incBreakupTable .inc-mon", function () {
    incModel[$(this).closest("tr").data("comp")] = incR2(incNum($(this).val()));
    recalculateIncrementPreview();
});
$(document).on("input change", "#incBreakupTable .inc-ann", function () {
    incModel[$(this).closest("tr").data("comp")] = incR2(incNum($(this).val()) / 12);
    recalculateIncrementPreview();
});
$(document).on("blur", "#incBreakupTable input", function () { setTimeout(recalculateIncrementPreview, 0); });
$(document).on("click", "#incResetBreakupBtn", function () { incResetRows(); });

// Save Increment Button Click
$(document).on("click", "#saveIncrementBtn", function() {
    if (!selectedEmployeeData || !selectedEmployeeData.EmployeeID) {
        alertmessage('error', 'Please select an employee first.');
        return;
    }
    if (calculatedNewSalary.incAmount <= 0) {
        alertmessage('warning', 'Please enter a valid increment value greater than 0.');
        $('#incrementValueInput').focus();
        return;
    }
    let affectedDate = $("#affectedFromDate").val();
    if (!affectedDate) {
        alertmessage('warning', 'Please select the Affected / Effective From date.');
        $('#affectedFromDate').focus();
        return;
    }
    if (currentSalaryData.start && affectedDate <= currentSalaryData.start) {
        alertmessage('error', 'Effective date must be after the current salary start date (' + currentSalaryData.start.split("-").reverse().join("-") + ').');
        $('#affectedFromDate').focus();
        return;
    }
    recalculateIncrementPreview();
    let incState = incCheckState();
    if (!incState.ok) {
        alertmessage('error', incState.msg);
        return;
    }

    let baseurl = $("body").data("routurl") || "";
    let formData = new FormData();
    formData.append("companyid", $("body").data("companyid"));
    formData.append("subcompanyid", $("body").data("subcompanyid"));
    formData.append("projectid", $("body").data("projectid"));
    formData.append("loginid", $("body").data("loginid"));
    formData.append("addedby", $("body").data("loginname"));

    formData.append("employeeid", selectedEmployeeData.EmployeeID);
    formData.append("previousGross", currentSalaryData.gross);
    formData.append("previousCTC", currentSalaryData.ctc);
    formData.append("incrementType", calculatedNewSalary.incMode);
    formData.append("incrementValue", calculatedNewSalary.incValue);
    formData.append("incrementAmount", calculatedNewSalary.incAmount);
    formData.append("newGross", calculatedNewSalary.gross);
    formData.append("newCTC", calculatedNewSalary.ctc);

    formData.append("previousBasic", currentSalaryData.basic);
    formData.append("newBasic", calculatedNewSalary.basic);
    formData.append("previousHRA", currentSalaryData.hra);
    formData.append("newHRA", calculatedNewSalary.hra);
    formData.append("previousConveyance", currentSalaryData.conveyance);
    formData.append("newConveyance", calculatedNewSalary.conveyance);
    formData.append("previousSpecial", currentSalaryData.special);
    formData.append("newSpecial", calculatedNewSalary.special);

    formData.append("affectedFromDate", affectedDate);
    formData.append("remarks", $("#incrementRemarks").val());

    $.ajax({
        type: "POST",
        url: baseurl + "modal/hrm_modal.php?action=SaveEmployeeSalaryIncrement",
        data: formData,
        contentType: false,
        processData: false,
        cache: false,
        dataType: 'JSON',
        success: function(res) {
            if (res.status === "success" || res.status === "Success") {
                SweetAlertmessageFadein('success', res.message);
                loadEmployeeSalaryAndHistory(selectedEmployeeData.EmployeeID);
                $("#incrementValueInput").val("");
                $("#incrementRemarks").val('');
            } else {
                alertmessage('error', res.message || 'Failed to save salary increment.');
            }
        },
        error: function(err) {
            alertmessage('error', 'An error occurred while saving the salary increment.');
        }
    });
});

function formatNum(num) {
    return (parseFloat(num) || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
</script>
