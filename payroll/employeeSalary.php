<?php
$empid = "";
if(isset($_GET['vw'])==1){
    $key=$_GET['k'];
    $rooturl="";
}else{
    require('header.php');
    if(isset($_GET['empid'])){
        $empid = $_GET['empid'];
        $eep=fetchEmployeeData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $empid);
        // TitleName,FirstName,MiddleName,LastName,Gender
        $employeeName = str_replace("  ", "", $eep[0]['TitleName'].' '.$eep[0]['FirstName'].' '.$eep[0]['MiddleName'].' '.$eep[0]['LastName']);
    }
    
}
?>
<style>
.custom-toggle-switch {
    position: relative;
    display: inline-block;
    width: 52px;
    height: 28px;
    flex-shrink: 0;
}
.custom-toggle-switch input {
    opacity: 0;
    width: 0;
    height: 0;
}
.custom-toggle-switch .slider {
    position: absolute;
    cursor: pointer;
    top: 0; left: 0; right: 0; bottom: 0;
    background-color: #e2e8f0;
    transition: .25s ease;
    border-radius: 28px;
    border: 1.5px solid #cbd5e1;
}
.custom-toggle-switch .slider:before {
    position: absolute;
    content: "";
    height: 20px;
    width: 20px;
    left: 3px;
    bottom: 2.5px;
    background-color: #ffffff;
    transition: .25s ease;
    border-radius: 50%;
    box-shadow: 0 2px 5px rgba(0,0,0,0.25);
}
.custom-toggle-switch input:checked + .slider {
    background-color: #10b981;
    border-color: #059669;
}
.custom-toggle-switch input:checked + .slider:before {
    transform: translateX(23px);
}
.switch-status-tag {
    font-size: 11px !important;
    font-weight: 700 !important;
    min-width: 42px;
    text-align: center;
    border-radius: 6px;
}
/* employee share / company share line under each statutory switch */
.stat-share {
    border-top: 1px dashed #cbd5e1;
    margin-top: 10px;
    padding-top: 8px;
    font-size: 13px;
    color: #111827;
}
.stat-share .stat-who { color: #6b7280; }
.stat-share .stat-amt { font-weight: 700; }
.stat-share .stat-note { color: #6b7280; font-size: 12px; margin-top: 2px; }
.stat-rate-edit { padding: 1px 8px; font-size: 12px; }
</style>
<div class="container mt-2" id="employeesalarycontainer">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <a href="employees.php?k=<?php echo $key; ?>&mdid=<?php echo isset($mdid)?$mdid:''; ?>" class="btn btn-outline-success btn-sm fw-semibold shadow-sm d-inline-flex align-items-center gap-1" style="border-radius: 8px; padding: 6px 14px; font-size: 13.5px;">
            <i class="fa fa-arrow-left me-1"></i> Back to Employee Master
        </a>
    </div>
    <h4 class="text-center" id="headingsalcal"><?php echo $employeeName != "" ? "Salary of " . $employeeName : "Employee Salary"; ?></h4>
    <!-- Employee Name Select -->
    <div class="row mb-3">
        <div class="col-12">
            <label class="fw-semibold">Employee Name</label>
            <select class="form-select select2" id="employeelistfordeduction"></select>
        </div>
    </div>
    <!-- Card 1: Deduction Details -->
    <div class="card shadow-sm border-0 mb-4" id="card1">
        <div class="card-header bg-white py-3 border-bottom">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="fw-bold text-dark mb-1">Statutory Compliances of Employee Salary</h5>
                    <span class="text-muted small">Which of these statutory compliances are applicable for employee</span>
                </div>
                <button class="btn btn-primary btn-sm fw-semibold addDeductiontoEmployee" id="addDeductionbtn">
                    <i class="fa fa-plus-circle me-1"></i> Add statutory compliances
                </button>
            </div>
        </div>
        <div class="card-body p-4" id="deductioncontainerid">
            <div id="deductionhtmlid"></div>
            <div class="row mt-4">
                <div class="col-12 text-center">
                    <button class="btn btn-primary px-4 py-2 fw-semibold shadow-sm" data-employeeid='<?php echo $empid; ?>'
                        id="savtodbEmpDeductions"
                        onclick="savetodb_EmpDeductions('deductioncontainerid','savtodbEmpDeductions');">
                        <i class="fa fa-save me-2"></i> Save statutory compliances & Next
                    </button>
                </div>
            </div>
        </div>
    </div>
    <!-- Card 2: Earning & Salary -->
    <div class="card mt-4 shadow-sm border-primary" id="card2">
        <div class="card-header bg-primary text-white">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="mb-0 text-white"><i class="fa fa-money me-2"></i> Monthly Salary Breakup & CTC Details</h5>
                    <small class="text-white-50">Enter Monthly Gross or CTC, then set each component by %, monthly or annual amount. The total must equal the Monthly Gross.</small>
                </div>
                <button class="btn btn-sm btn-light text-primary fw-bold addEarningtoEmployee" id="addEarningbtn">
                    <i class="fa fa-plus-circle me-1"></i> Add Earning
                </button>
            </div>
        </div>
        <div class="card-body" id="earningcomplonentcont">
            <div class="row mt-2 g-3 align-items-center bg-light p-3 rounded border mb-3">
                <div class="col-md-3">
                    <label class="form-label fw-bold">Currency</label>
                    <select id="currencyofempsalary" class="form-select"></select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-bold text-primary">
                        Monthly Gross Salary <span class="symbollabel"></span>
                    </label>
                    <input type="number" step="0.01" class="form-control fw-bold border-primary shadow-sm" id="monthlygrosssalary" placeholder="0.00" />
                </div>
                <div class="col-md-5">
                    <label class="form-label fw-bold">
                        CTC Pay (Annually) <span class="symbollabel"></span>
                    </label>
                    <input type="number" step="0.01" class="form-control fw-bold bg-white" id="ctcsalary" data-componentname="ctc" data-componentpercent="" placeholder="0.00" />
                </div>
            </div>

            <div class="row mt-3">
                <div class="col-12">
                    <div class="form-check">
                        <input type="checkbox" class="form-check-input" name="isbasicasctc" id="isbasicasctc" />
                        <label class="form-check-label fw-semibold" for="isbasicasctc">Is the Basic salary 100% of the CTC?</label>
                    </div>
                </div>
                <div class="col-12 mt-2">
                    <div class="small text-muted mb-2">
                        Type in any box — <b>%</b>, <b>Monthly</b> or <b>Annual</b> — and the other two update for that row. <b>Conveyance Allowance</b> is fixed (max ₹1,600/month) and <b>Special Allowance</b> automatically takes the remaining amount of Monthly Gross.
                    </div>
                    <div class="alert alert-warning py-2 small d-none" id="salLoadMsg"></div>
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover align-middle mb-0" id="salarycomponenttable">
                            <thead class="table-light">
                                <tr>
                                    <th>Salary Component</th>
                                    <th style="width: 260px;">Percentage</th>
                                    <th class="text-end" style="width: 220px;">Monthly Amount (<span class="symbollabel">₹</span>)</th>
                                    <th class="text-end" style="width: 220px;">Annual Amount (<span class="symbollabel">₹</span>)</th>
                                </tr>
                            </thead>
                            <tbody id="earningcomponentstbody"></tbody>
                            <tbody id="deductioncomponentstbody"></tbody>
                            <tfoot id="salarycomponenttfoot"></tfoot>
                        </table>
                    </div>
                    <div class="alert py-2 mt-2 mb-0 fw-semibold d-none" id="salCheckMsg"></div>
                </div>
            </div>

            <div class="row mt-4">
                <div class="col-12 text-center">
                    <button class="btn btn-primary btn-lg px-4 shadow" data-employeeid='<?php echo $empid; ?>'
                        id="savtodbEmpEarningComponents"
                        onclick="if (salValidateBeforeSave()) savetodb_EmpEarningComponentsnew('earningcomplonentcont','savtodbEmpEarningComponents');">
                        <i class="fa fa-save me-2"></i> Save Salary Breakup & Earning Details
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Card 3: Salary & Deduction Net Payable Summary -->
    <div class="card mt-4 border-success shadow-sm" id="card3">
        <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
            <strong style="font-size: 16px !important; line-height: 1.5 !important;"><i class="fa fa-calculator me-2"></i> Salary & Net Payable Summary</strong>
            <span class="badge bg-light text-success fw-bold px-3 py-2" id="summary_employee_tag">Real-Time Calculation</span>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="p-3 bg-light rounded text-center border h-100 d-flex flex-column justify-content-center">
                        <span class="text-muted d-block mb-1 font-weight-bold" style="font-size: 13px;">Gross Monthly Salary</span>
                        <h3 class="text-success fw-bold mb-1" id="summary_monthly_gross">₹ 0.00</h3>
                        <span class="text-muted small" id="summary_annual_gross">Annual Gross: ₹ 0.00</span>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 bg-light rounded text-center border h-100 d-flex flex-column justify-content-center">
                        <span class="text-muted d-block mb-1 font-weight-bold" style="font-size: 13px;">Total Monthly Deductions</span>
                        <h3 class="text-danger fw-bold mb-1" id="summary_monthly_deductions">₹ 0.00</h3>
                        <span class="text-muted small" id="summary_deductions_breakdown">PF: ₹0 | ESI: ₹0 | PT: ₹0</span>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 bg-success bg-opacity-10 rounded text-center border border-success h-100 d-flex flex-column justify-content-center">
                        <span class="text-success d-block mb-1 font-weight-bold" style="font-size: 13px;">Net Payable Salary (Monthly)</span>
                        <h3 class="text-dark fw-bold mb-1" id="summary_monthly_netpayable">₹ 0.00</h3>
                        <span class="text-success font-weight-bold small" id="summary_annual_netpayable">Annual Net: ₹ 0.00</span>
                    </div>
                </div>
            </div>
            <div class="alert alert-success py-2 mt-3 mb-0 small d-none" id="summary_company_share"></div>
            
            <!-- Detailed Deductions List Table -->
            <div class="table-responsive mt-3">
                <table class="table table-bordered table-sm align-middle text-center mb-0" id="deductionbreakdowntable">
                    <thead class="table-light">
                        <tr>
                            <th class="text-start">Deduction Component</th>
                            <th>Status</th>
                            <th class="text-end">Monthly Amount (₹)</th>
                            <th class="text-end">Annual Amount (₹)</th>
                        </tr>
                    </thead>
                    <tbody id="deductionbreakdowntbody">
                        <tr><td colspan="4" class="text-center text-muted">No statutory deductions applied</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Navigation Buttons -->
    <div class="row mt-4 mb-4">
        <div class="col-6">
            <button type="button" class="btn btn-primary px-4 fw-bold" id="prevButton"
                onclick="handleSalaryPrevNav()">
                <i class="fa fa-arrow-left me-1" aria-hidden="true"></i> Back
            </button>
        </div>
        <div class="col-6 text-end">
            <button type="button" class="btn btn-primary px-4 fw-bold" id="nextButton"
                onclick="handleSalaryNextNav()">
                Next <i class="fa fa-arrow-right ms-1" aria-hidden="true"></i>
            </button>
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
let companyid = $("body").data("companyid");
let subcompanyid = $("body").data("subcompanyid");
let projectid = $("body").data("projectid");
let employeeid = "<?php echo $empid; ?>";

function goToEmployeeWork() {
    var selEmp = $('#employeelistfordeduction').val() || "<?php echo $empid; ?>";
    var urlParams = new URLSearchParams(window.location.search);
    var k = urlParams.get('k') || '';
    var vw = urlParams.get('vw') || '';
    
    var targetUrl = 'employeeWork.php?';
    if (k) targetUrl += 'k=' + encodeURIComponent(k) + '&';
    if (vw) targetUrl += 'vw=' + encodeURIComponent(vw) + '&';
    if (selEmp) targetUrl += 'empid=' + encodeURIComponent(selEmp);
    
    window.location.href = targetUrl;
}

function handleSalaryPrevNav() {
    if (typeof currentCard !== 'undefined' && currentCard > 1) {
        navigateCardWithContainerid('prev','prevButton','nextButton','employeesalarycontainer');
    } else {
        goToEmployeeWork();
    }
}

function handleSalaryNextNav() {
    navigateCardWithContainerid('next','prevButton','nextButton','employeesalarycontainer');
}

// Override navigateCardWithContainerid behavior to keep Back button always visible
var _origNavigateCard = window.navigateCardWithContainerid;
window.navigateCardWithContainerid = function(direction, prevButtonId, nextButtonId, cardContainerId) {
    if (typeof _origNavigateCard === 'function') {
        _origNavigateCard(direction, prevButtonId, nextButtonId, cardContainerId);
    }
    // Always show Back button so user can go back to employeeWork page
    $('#' + prevButtonId).removeClass('d-none').show();
    
    // Manage Next button on last card
    const $cards = $("#" + cardContainerId + " .card");
    if (typeof currentCard !== 'undefined' && currentCard >= $cards.length) {
        $('#' + nextButtonId).addClass('d-none');
    } else {
        $('#' + nextButtonId).removeClass('d-none').show();
    }
};

navigateCardWithContainerid('next','prevButton','nextButton','employeesalarycontainer');
$('#prevButton').removeClass('d-none').show();

// Currency list
courrencylist_callback('all', 'all', function(res) {
    if (res && res.length > 0) {
        var crlist = "";
        if (res.length > 1) {
            crlist += "<option value='' disabled>Choose Currency Name</option>";
        }
        for (var i = 0; i < res.length; i++) {
            crlist += "<option value='" + res[i].CurrencyCode + "' " +
                      "data-currencyname='" + res[i].CurrencyName + "' " +
                      "data-currencycode='" + res[i].CurrencyCode + "' " +
                      "data-currencysymbol='" + res[i].CurrencySymbol + "'>" + 
                      res[i].CurrencyCode + "</option>";
        }
        if (crlist) {
            $("#currencyofempsalary").html(crlist);
            $("#currencyofempsalary").val("INR").trigger("change");
        }
    } else {
        $("#currencyofempsalary").html("<option value='' disabled>No data available</option>");
    }
});

$(document).on("change", "#currencyofempsalary", function(){
    var crsymbol=$("#currencyofempsalary option:selected").data("currencysymbol") || "₹";
    $(".symbollabel").html(crsymbol);
});

fetchEmployeeData_callback('allactive','allactive',function(res){
    var empoption="";
    if(res.length>0){
        if(res.length>1){
            empoption +="<option value='' disabled selected>Select employee</option>";
        }
        for (var i = 0; i < res.length; i++) {
            var empCode = res[i].EmployeeID;
            var empLabel = res[i].FullName + (empCode ? " (" + empCode + ")" : "");
            empoption +="<option value='"+res[i].EmployeeID+"'>"+empLabel+"</option>";
        }
        if(empoption){
            $("#employeelistfordeduction").html(empoption);
            if(employeeid){
                $("#employeelistfordeduction").val(employeeid).trigger("change");
            }
        }
    }
});

hrm_deductioncomponent('defaultforemployee','defaultforemployee',function(res){
    if(res.length>0){
        var htmrow="";
        for (var i = 0; i < res.length; i++) {
            // master (default) rates; the employee's own rates are put on the switch when an employee is picked
            var mRates = 'data-memptype="' + statAttr(res[i].EmployeeDeductionType) + '" data-mempval="' + statAttr(res[i].EmployeeDeductionValue) + '" data-mempbase="' + statAttr(res[i].EmployeeDeductionBase)
                + '" data-mcomtype="' + statAttr(res[i].EmployerDeductionType) + '" data-mcomval="' + statAttr(res[i].EmployerDeductionValue) + '" data-mcombase="' + statAttr(res[i].EmployerDeductionBase) + '"';
            htmrow += '<div class="row g-2 mt-2">';
            htmrow += '  <div class="col-12">';
            htmrow += '    <div class="p-3 bg-light rounded border mb-2 shadow-sm">';
            htmrow += '    <div class="d-flex align-items-center justify-content-between">';
            htmrow += '      <label class="fw-semibold text-dark fs-14 mb-0 cursor-pointer me-3" for="component_' + res[i].DeductionId + '">';
            htmrow += '        Is applicable for ' + res[i].DeductionName + ' ('+ res[i].sortname +')?';
            htmrow += '      </label>';
            htmrow += '      <div class="d-flex align-items-center gap-2">';
            htmrow += '        <span class="badge bg-secondary text-white px-2 py-1 switch-status-tag" id="tag_component_' + res[i].DeductionId + '">OFF</span>';
            htmrow += '        <label class="custom-toggle-switch mb-0">';
            htmrow += '          <input class="deductioncomponent" type="checkbox"';
            htmrow += '                 name="deductioncomponent" id="component_' + res[i].DeductionId + '"';
            var dName = String(res[i].DeductionName || '');
            if (res[i].sortname && dName.indexOf('(' + res[i].sortname + ')') === -1) dName += ' (' + res[i].sortname + ')';
            htmrow += '                 data-componentid="' + res[i].DeductionId + '" data-dname="' + $('<div>').text(dName).html().replace(/"/g, '&quot;') + '" ' + mRates + ' value="' + res[i].DeductionId + '">';
            htmrow += '          <span class="slider round"></span>';
            htmrow += '        </label>';
            htmrow += '      </div>';
            htmrow += '    </div>';
            htmrow += '    <div class="stat-share d-none" id="share_component_' + res[i].DeductionId + '"></div>';
            htmrow += '    </div>';
            htmrow += '  </div>';
            htmrow += '</div>';
        }
        $("#deductionhtmlid").html(htmrow);
        statApplyEmployeeRows(); // employee may already be loaded
    }
});

/* ---------------------------------------------------------------------
   PF / ESI / TDS: employee share + company share
   - Default rate = master hrm_PayrollDeductionsMaster (copied in for a new employee)
   - The employee's own rate = hrm_EmployeeDeductionsComponents, changed with ✎, saved with
     "Save statutory compliances & Next"
   - Same rules as the salary calculation (statutoryShareFromRow / calculatePFDetails_Salary /
     calculateESIC_Salary in functions/hrm_FunctionMaster.php)
   --------------------------------------------------------------------- */
var statEmpRows = null; // the picked employee's saved rows (switches on and off); null = not loaded

function statAttr(v) { return $('<div>').text(v == null ? '' : String(v)).html().replace(/"/g, '&quot;'); }
function statR2(n) { return Math.round((Number(n) + Number.EPSILON) * 100) / 100; }
function statIsFixed(type) { return /^fixed$/i.test(String(type || '')); }
function statOnGross(base) { return /^(gross|ctc)$/i.test(String(base || '')); }
// who = "emp" (employee) or "com" (company); prefix "m" = master default
function statRate($sw, who, prefix) {
    var p = prefix || '';
    return {
        type: String($sw.data(p + who + "type") || "Percentage"),
        value: getNum($sw.data(p + who + "val"), 0),
        base: statOnGross($sw.data(p + who + "base")) ? "Gross" : "Basic"
    };
}
function statSameRate(a, b) {
    return statIsFixed(a.type) === statIsFixed(b.type) && statR2(a.value) === statR2(b.value) && (statIsFixed(a.type) || a.base === b.base);
}
function statRateText(r) {
    if (statIsFixed(r.type)) return "₹ " + formatNum(r.value) + " fixed";
    return String(statR2(r.value)) + " % of " + r.base;
}
function statShareAmt(r, basic, gross) {
    if (statIsFixed(r.type)) return statR2(r.value);
    return statR2((r.base === "Gross" ? gross : basic) * r.value / 100);
}
// company PF: pension (EPS) 8.33% of max ₹15,000, rest to PF, plus EDLI 0.5% + admin 0.5% + 0.01%
function statPfCompany(r, basic, gross) {
    var out = { share: 0, charges: 0, total: 0 };
    if (!(basic > 0)) return out;
    var raw = statIsFixed(r.type) ? r.value : (r.base === "Gross" ? gross : basic) * r.value / 100;
    if (!(raw > 0)) return out;
    var epsBase = Math.min(r.base === "Gross" ? gross : basic, 15000);
    var eps = Math.min(statR2(epsBase * 0.0833), statR2(raw));
    var pf = statR2(raw - eps);
    out.share = statR2(eps + pf);
    out.charges = statR2(statR2(epsBase * 0.005) + statR2(epsBase * 0.005) + statR2(epsBase * 0.0001));
    out.total = statR2(out.share + out.charges);
    return out;
}

// put the employee's own rates (or the master default) on each switch, switch on what is active
function statApplyEmployeeRows() {
    if (statEmpRows === null) return;
    $("input[name='deductioncomponent']").each(function () {
        var $sw = $(this), id = String($sw.data("componentid")), row = null;
        statEmpRows.forEach(function (r) { if (String(r.DeductionId) === id) row = r; });
        if (row) {
            $sw.data({ emptype: row.EmployeeDeductionType, empval: row.EmployeeDeductionValue, empbase: row.EmployeeDeductionBase,
                       comtype: row.EmployerDeductionType, comval: row.EmployerDeductionValue, combase: row.EmployerDeductionBase });
        } else {
            $sw.data({ emptype: $sw.data("memptype"), empval: $sw.data("mempval"), empbase: $sw.data("mempbase"),
                       comtype: $sw.data("mcomtype"), comval: $sw.data("mcomval"), combase: $sw.data("mcombase") });
        }
        $sw.data("ratedirty", 0);
        $sw.prop("checked", !!(row && String(row.isactive) === "1"));
    });
    calculateSalaryBreakupAndNetPayable('deduction');
}
function statMarkSaved() {
    $("input[name='deductioncomponent']").data("ratedirty", 0);
    salRecalc();
}

// share line under one switch
function statRenderShareLine($sw, info) {
    var $box = $("#share_" + $sw.attr("id"));
    if (!$box.length) return;
    if (!$sw.is(":checked")) { $box.addClass("d-none").empty(); return; }
    var html = '';
    if (info.fixedRule) {
        html = '<span class="stat-who">Employee pays:</span> <span class="stat-amt">₹ ' + formatNum(info.empAmt) + '</span> <span class="stat-who">(' + info.fixedRule + ')</span>';
    } else {
        var empR = statRate($sw, "emp"), comR = statRate($sw, "com");
        var custom = !statSameRate(empR, statRate($sw, "emp", "m")) || !statSameRate(comR, statRate($sw, "com", "m"));
        html = '<div class="d-flex flex-wrap align-items-center gap-2">'
            + '<span><span class="stat-who">Employee pays:</span> ' + statRateText(empR) + ' = <span class="stat-amt text-danger">₹ ' + formatNum(info.empAmt) + '</span></span>'
            + '<span class="text-muted">|</span>'
            + '<span><span class="stat-who">Company pays:</span> ' + (comR.value > 0 ? statRateText(comR) + ' = <span class="stat-amt text-success">₹ ' + formatNum(info.comAmt) + '</span>' : 'nothing') + '</span>'
            + (custom ? '<span class="badge bg-warning text-dark" title="Different from the default rate in Settings > Statutory Rates">Own rate</span>' : '')
            + ($sw.data("ratedirty") ? '<span class="badge bg-danger" title="Click Save statutory compliances to keep it">Not saved</span>' : '')
            + '<button type="button" class="btn btn-outline-primary btn-sm stat-rate-edit ms-auto" data-for="' + $sw.attr("id") + '"><i class="fa fa-pencil"></i> Change rate</button>'
            + '</div>';
    }
    if (info.note) html += '<div class="stat-note">' + info.note + '</div>';
    $box.html(html).removeClass("d-none");
}

// ✎ Change rate for this employee
$(document).on("click", ".stat-rate-edit", function () {
    var $sw = $("#" + $(this).data("for"));
    if (!$sw.length) return;
    var empR = statRate($sw, "emp"), comR = statRate($sw, "com");
    var mEmp = statRate($sw, "emp", "m"), mCom = statRate($sw, "com", "m");
    function rateRow(key, label, r) {
        var fixed = statIsFixed(r.type);
        return '<div class="mb-3 text-start"><label class="form-label fw-semibold mb-1" for="statRate_' + key + '">' + label + '</label>'
            + '<div class="input-group">'
            + '<input type="number" step="0.01" min="0"' + (fixed ? '' : ' max="100"') + ' class="form-control" id="statRate_' + key + '" value="' + statR2(r.value) + '">'
            + (fixed ? '<span class="input-group-text">₹ fixed</span>'
                     : '<span class="input-group-text">% of</span><select class="form-select" id="statBase_' + key + '" style="max-width:120px;"><option value="Basic">Basic</option><option value="Gross">Gross</option></select>')
            + '</div></div>';
    }
    Swal.fire({
        title: "Change rate",
        html: '<div class="text-start small mb-3"><b>' + $('<div>').text(String($sw.data("dname") || "")).html() + '</b> for this employee only.</div>'
            + rateRow("emp", "Employee share (deducted from salary)", empR)
            + rateRow("com", "Company share (paid by company)", comR)
            + '<div class="text-start small text-muted">Default rate: employee ' + statRateText(mEmp) + ', company ' + statRateText(mCom) + '.<br>Click <b>Save statutory compliances</b> after this to keep it.</div>',
        showCancelButton: true,
        showDenyButton: true,
        confirmButtonText: "OK",
        denyButtonText: "Use default rate",
        cancelButtonText: "Cancel",
        focusConfirm: false,
        didOpen: function () {
            $("#statBase_emp").val(empR.base);
            $("#statBase_com").val(comR.base);
        },
        preConfirm: function () {
            var out = {};
            var checks = [["emp", "Employee share", empR], ["com", "Company share", comR]];
            for (var i = 0; i < checks.length; i++) {
                var key = checks[i][0], raw = $.trim($("#statRate_" + key).val());
                var v = parseFloat(raw);
                if (raw === "" || isNaN(v) || v < 0) { Swal.showValidationMessage(checks[i][1] + " must be a number, 0 or more."); return false; }
                if (!statIsFixed(checks[i][2].type) && v > 100) { Swal.showValidationMessage(checks[i][1] + " cannot be more than 100 %."); return false; }
                out[key + "val"] = statR2(v);
                out[key + "base"] = $("#statBase_" + key).length ? $("#statBase_" + key).val() : checks[i][2].base;
            }
            return out;
        }
    }).then(function (res) {
        if (res.isConfirmed && res.value) {
            $sw.data({ empval: res.value.empval, empbase: res.value.empbase, comval: res.value.comval, combase: res.value.combase });
        } else if (res.isDenied) {
            $sw.data({ emptype: $sw.data("memptype"), empval: $sw.data("mempval"), empbase: $sw.data("mempbase"),
                       comtype: $sw.data("mcomtype"), comval: $sw.data("mcomval"), combase: $sw.data("mcombase") });
        } else {
            return;
        }
        $sw.data("ratedirty", 1);
        salRecalc();
    });
});

function syncSwitchTags() {
    $("input[name='deductioncomponent']").each(function() {
        var id = $(this).attr('id');
        var isChecked = $(this).is(':checked');
        if (isChecked) {
            $('#tag_' + id).removeClass('bg-secondary').addClass('bg-success').text('ON');
        } else {
            $('#tag_' + id).removeClass('bg-success').addClass('bg-secondary').text('OFF');
        }
    });
}

$(document).on("change", "input[name='deductioncomponent']", function() {
    syncSwitchTags();
    calculateSalaryBreakupAndNetPayable('deduction');
});

$(document).on("change", "#employeelistfordeduction", function(){
    var selEmpId = $(this).val();
    $("#savtodbEmpDeductions").data("employeeid", selEmpId);
    $("#savtodbEmpEarningComponents").data("employeeid", selEmpId);
    $("#headingsalcal").html("Salary of "+$("#employeelistfordeduction option:selected").text());
    
    hrm_EarningComponentWithSalaryDetails(selEmpId, function(slData){
        $("#ctcsalary").val('');
        $("#monthlygrosssalary").val('');
        $("#earningcomponentstbody").empty();
        $("#isbasicasctc").prop("checked", false);

        if (slData && slData.length > 0) {
            let ehtmrow = ``;
            var totalAnnualCTC = 0;
            slData.forEach(item => { if (parseFloat(item.CTCY) > 0) totalAnnualCTC = parseFloat(item.CTCY); });
            var isNewSalary = !(totalAnnualCTC > 0); // nothing saved yet -> start from the master defaults

            slData.forEach(item => {
                const cid = parseInt(item.ComponentId);
                let monthlysalary = 0;
                switch (cid) {
                    case 1: monthlysalary = parseFloat(item.BasicSalary) || 0; break;
                    case 2: monthlysalary = parseFloat(item.HRA) || 0; break;
                    case 4: monthlysalary = parseFloat(item.ConveyanceAllowance) || 0; break;
                    case 6: monthlysalary = parseFloat(item.SpecialAllowance) || 0; break;
                    default: monthlysalary = (item.EmployeeEarningType == "Percentage") ? 0 : (parseFloat(item.EmployeeEarningValue) || 0); break;
                }
                const isConv = (cid === 4);
                const isBal = (cid === 6); // Special Allowance automatically takes the rest of Monthly Gross
                const isPct = (!isConv && !isBal) && (cid === 1 || cid === 2 || item.EmployeeEarningType == "Percentage");
                const baseKey = (isPct && cid !== 1 && cid !== 2 && String(item.EmployeeEarningBase || "").toLowerCase() === "basic") ? "basic" : "gross";
                const baseLabel = baseKey === "basic" ? "Basic" : "Gross";
                const savedVal = parseFloat(item.EmployeeEarningValue) || 0;
                if (isConv && monthlysalary > 1600) monthlysalary = 1600;
                const defaultPct = (cid === 1) ? 50 : ((cid === 2) ? 40 : savedVal);
                // starting point: saved amount (or master default for a new salary)
                let startAmt = monthlysalary, startPct = isPct ? (isNewSalary ? defaultPct : savedVal) : 0, startMode = "amt";
                if (isNewSalary) {
                    if (isPct) { startMode = "pct"; }
                    else if (!isBal) { startAmt = isConv ? Math.min(1600, savedVal) : savedVal; }
                } else if (isPct) {
                    startMode = "pct-from-amt"; // % worked out from the saved amount once Gross is known
                }
                const common = `data-EmployeeEarningType="${item.EmployeeEarningType}" data-EmployeeEarningBase="${item.EmployeeEarningBase}" data-EmployeeEarningValue="${item.EmployeeEarningValue}" data-Frequency="${item.Frequency}" data-trcomponentname="${item.ComponentName}" data-trcomponentid="${cid}" data-ispercentrow="${isPct ? "yes" : "no"}" data-basekey="${baseKey}" data-startamt="${startAmt}" data-startpct="${startPct}" data-startmode="${startMode}"`;
                let pctBox = "";
                if (isBal) {
                    pctBox = `<div><span class="badge bg-light text-dark border">Balancing amount</span><div class="small text-muted mt-1">Rest of Monthly Gross</div></div>`;
                } else if (isConv) {
                    pctBox = `<div><span class="badge bg-light text-dark border">Fixed amount</span><div class="small text-muted mt-1">Max ₹1,600 / month</div></div>`;
                } else {
                    pctBox = `<div class="input-group input-group-sm">
                            <span class="input-group-text">% of ${baseLabel}</span>
                            <input type="number" step="0.01" min="0" class="form-control ${isPct ? "earningpercent" : "salpct"}" id="${isPct ? "earningPercent_" : "salPct_"}${cid}" value="0.00"/>
                       </div>${isPct ? "" : `<div class="small text-muted mt-1">Fixed amount (saved as ₹ amount)</div>`}`;
                }
                ehtmrow += `<tr class="${isPct ? "" : "trcomponentname"} sal-row${isBal ? " sal-balancing" : ""}" ${common}>
                    <td class="fw-bold text-dark">${item.ComponentName}</td>
                    <td>${pctBox}</td>
                    <td><input type="number" step="0.01" min="0"${isConv ? ' max="1600"' : ''} class="form-control text-end monthlycontribution fw-semibold${isBal ? " bg-light" : ""}" id="earningmonthly_${cid}" value="${monthlysalary.toFixed(2)}" ${isBal ? "readonly tabindex='-1'" : ""}/></td>
                    <td><input type="number" step="0.01" min="0"${isConv ? ' max="19200"' : ''} class="form-control text-end yearlycontribution fw-semibold${isBal ? " bg-light" : ""}" ${isPct ? `data-percentinputid="earningPercent_${cid}"` : ""} id="earningyearly_${cid}" value="${(monthlysalary * 12).toFixed(2)}" ${isBal ? "readonly tabindex='-1'" : ""}/></td>
                </tr>`;
            });

            $("#earningcomponentstbody").html(ehtmrow);
            salInitRows(isNewSalary ? 0 : totalAnnualCTC);
        }
    });
    
    // employee's PF / ESI / TDS rows, switched on and off, with the employee's own rates
    statEmpRows = null;
    $.ajax({
        type: "POST",
        url: $("body").data("routurl") + "modal/hrm_modal.php?action=hrm_EmployeeDeductionComponent",
        data: {
            companyid: $("body").data("companyid"),
            subcompanyid: $("body").data("subcompanyid"),
            projectid: $("body").data("projectid"),
            employeeid: selEmpId,
            withinactive: "1"
        },
        dataType: "JSON",
        success: function (eData) {
            if (String($("#employeelistfordeduction").val()) !== String(selEmpId)) return; // another employee picked meanwhile
            statEmpRows = Array.isArray(eData) ? eData : [];
            statApplyEmployeeRows();
        }
    });
});

/* =====================================================================
   Salary calculator
   - Monthly Gross <-> CTC (Annual) keep each other in step (CTC = Gross x 12)
   - Every component: % / Monthly / Annual are all editable and stay in step
   - "% of Basic" rows follow Basic; other rows are % of Gross
   - The value typed last (% or amount) is kept when Gross / Basic changes
   - Special Allowance is typed by hand like the others (no automatic balancing);
     Save only when all components add up to the Monthly Gross
   ===================================================================== */
function formatNum(val) {
    var num = parseFloat(val);
    return isNaN(num) ? '0.00' : num.toFixed(2);
}
function getNum(val, defaultVal) {
    if (val === undefined || val === null || val === '') return defaultVal;
    var n = parseFloat(val);
    return isNaN(n) ? defaultVal : n;
}
function salR2(n) { return Math.round((parseFloat(n) || 0) * 100) / 100; }
function salRows() { return $("#earningcomponentstbody tr.sal-row"); }
function salCid($tr) { return parseInt($tr.data("trcomponentid"), 10); }
function salPctInput($tr) { return $tr.find("input.earningpercent, input.salpct"); }
// write a value unless the user is typing in that box right now
function salSet($inp, val) { if ($inp.length && $inp[0] !== document.activeElement) $inp.val(formatNum(val)); }

// load: starting state of each row, then Gross / CTC
function salInitRows(savedCTCY) {
    var sum = 0;
    salRows().each(function () {
        var $tr = $(this);
        $tr.data("amt", salR2($tr.data("startamt")));
        $tr.data("pct", parseFloat($tr.data("startpct")) || 0);
        $tr.data("mode", String($tr.data("startmode") || "amt"));
        sum += salR2($tr.data("startamt"));
    });
    sum = salR2(sum);
    var gross = savedCTCY > 0 ? salR2(savedCTCY / 12) : 0;
    $("#monthlygrosssalary").val(gross > 0 ? formatNum(gross) : "");
    $("#ctcsalary").val(savedCTCY > 0 ? formatNum(savedCTCY) : "");
    salRecalc();
    // the saved breakup did not add up to the saved Gross -> tell the admin
    var msg = "";
    if (savedCTCY > 0 && Math.abs(sum - gross) > 0.01) {
        msg = "The saved breakup (₹ " + formatNum(sum) + ") does not add up to the saved Monthly Gross (₹ " + formatNum(gross) + "). Correct the components and press Save.";
    }
    $("#salLoadMsg").toggleClass("d-none", !msg).text(msg);
}

function salRecalc() {
    var gross = salR2(getNum($("#monthlygrosssalary").val(), 0));
    var basicAmt = 0, others = 0;
    var $rows = salRows();
    // Basic first (others may depend on it), balancing row last
    var rank = function (el) { var $e = $(el); return salCid($e) === 1 ? 0 : ($e.hasClass("sal-balancing") ? 2 : 1); };
    $rows.toArray().sort(function (a, b) { return rank(a) - rank(b); }).forEach(function (el) {
        var $tr = $(el);
        if ($tr.hasClass("sal-balancing")) {
            var bal = salR2(gross - others);
            $tr.data("amt", bal).data("pct", gross > 0 ? bal / gross * 100 : 0);
            return;
        }
        var base = $tr.data("basekey") === "basic" ? basicAmt : gross;
        var mode = $tr.data("mode");
        if (mode === "pct-from-amt") { // first load of a saved salary: keep the saved amount, work out the %
            $tr.data("pct", base > 0 ? $tr.data("amt") / base * 100 : (parseFloat($tr.data("startpct")) || 0)).data("mode", "pct");
        } else if (mode === "pct") {
            $tr.data("amt", salR2(base * ($tr.data("pct") || 0) / 100));
        } else {
            var amtVal = salR2($tr.data("amt"));
            if (salCid($tr) === 4 && amtVal > 1600) {
                amtVal = 1600;
                $tr.data("amt", amtVal);
            }
            $tr.data("pct", base > 0 ? amtVal / base * 100 : 0);
        }
        if (salCid($tr) === 1) basicAmt = $tr.data("amt");
        others += $tr.data("amt");
    });

    var total = 0;
    $rows.each(function () {
        var $tr = $(this), amt = $tr.data("amt") || 0;
        total += amt;
        salSet($tr.find("input.monthlycontribution"), amt);
        salSet($tr.find("input.yearlycontribution"), amt * 12);
        salSet(salPctInput($tr), $tr.data("pct") || 0);
        $("#salPctShow_" + salCid($tr)).text(formatNum($tr.data("pct") || 0));
        $tr.toggleClass("table-danger", gross > 0 && amt < 0);
    });
    salShowCheck();
    salRenderDeductionsAndTotals(basicAmt, salR2(total));
}

// total check: components must add up to Monthly Gross, none below zero
function salCheckState() {
    var gross = salR2(getNum($("#monthlygrosssalary").val(), 0));
    var total = 0, negative = [];
    salRows().each(function () {
        var amt = $(this).data("amt") || 0;
        total += amt;
        if (amt < 0) negative.push($(this).find("td:first").text().trim());
    });
    total = salR2(total);
    var diff = salR2(total - gross), msg = "", level = "alert-danger";
    if (!salRows().length) msg = "No salary components found for this employee.";
    else if (!(gross > 0)) { msg = "Enter Monthly Gross Salary or CTC first."; level = "alert-warning"; }
    else if (negative.length) msg = negative.join(", ") + " cannot be below zero.";
    else if (diff < -0.01) { msg = "Components total ₹ " + formatNum(total) + " — ₹ " + formatNum(-diff) + " still to add to reach the Monthly Gross ₹ " + formatNum(gross) + "."; level = "alert-warning"; }
    else if (diff > 0.01) msg = "Components total ₹ " + formatNum(total) + " is ₹ " + formatNum(diff) + " more than the Monthly Gross ₹ " + formatNum(gross) + ". Reduce a component.";
    return { ok: msg === "", msg: msg, level: level, gross: gross, total: total };
}
function salShowCheck() {
    var st = salCheckState();
    var $box = $("#salCheckMsg");
    if (!salRows().length) { $box.addClass("d-none"); return st; }
    $box.removeClass("d-none alert-success alert-danger alert-warning").addClass(st.ok ? "alert-success" : st.level)
        .html(st.ok
            ? '<i class="fa fa-check-circle me-1"></i> Components total ₹ ' + formatNum(st.total) + ' = Monthly Gross ₹ ' + formatNum(st.gross) + ' &nbsp;|&nbsp; Annual ₹ ' + formatNum(st.gross * 12) + ' — ready to save'
            : '<i class="fa fa-exclamation-triangle me-1"></i> ' + $("<div>").text(st.msg).html());
    return st;
}
function salValidateBeforeSave() {
    salRecalc();
    var st = salCheckState();
    if (!st.ok) { alertmessage("error", st.msg); return false; }
    $("#ctcsalary").val(formatNum(st.gross * 12)); // CTC is always Gross x 12
    return true;
}

/* ---- events ---- */
$(document).on("input change", "#monthlygrosssalary", function () {
    salSet($("#ctcsalary"), getNum($(this).val(), 0) * 12);
    salRecalc();
});
$(document).on("input change", "#ctcsalary", function () {
    salSet($("#monthlygrosssalary"), getNum($(this).val(), 0) / 12);
    salRecalc();
});
$(document).on("input change", "#earningcomponentstbody input.earningpercent, #earningcomponentstbody input.salpct", function () {
    $(this).closest("tr").data("pct", getNum($(this).val(), 0)).data("mode", "pct");
    $("#isbasicasctc").prop("checked", false);
    salRecalc();
});
$(document).on("input change", "#earningcomponentstbody input.monthlycontribution", function () {
    var $tr = $(this).closest("tr");
    if ($tr.hasClass("sal-balancing")) return;
    var amt = salR2(getNum($(this).val(), 0));
    if (salCid($tr) === 4 && amt > 1600) {
        amt = 1600;
        $(this).val(1600);
    }
    $tr.data("amt", amt).data("mode", "amt");
    $("#isbasicasctc").prop("checked", false);
    salRecalc();
});
$(document).on("input change", "#earningcomponentstbody input.yearlycontribution", function () {
    var $tr = $(this).closest("tr");
    if ($tr.hasClass("sal-balancing")) return;
    var amt = salR2(getNum($(this).val(), 0) / 12);
    if (salCid($tr) === 4 && amt > 1600) {
        amt = 1600;
        $(this).val(19200);
    }
    $tr.data("amt", amt).data("mode", "amt");
    $("#isbasicasctc").prop("checked", false);
    salRecalc();
});
// tidy every box once you leave it (2 decimals, all values in step)
$(document).on("blur", "#earningcomponentstbody input, #monthlygrosssalary, #ctcsalary", function () {
    if ((this.id === "monthlygrosssalary" || this.id === "ctcsalary") && $(this).val() !== "") $(this).val(formatNum($(this).val()));
    setTimeout(salRecalc, 0);
});

// "Basic = 100%": Basic 100% of Gross, all others 0 (untick to get the previous values back)
$(document).on("click", "#isbasicasctc", function () {
    var on = $(this).is(":checked");
    salRows().each(function () {
        var $tr = $(this);
        if (on) {
            $tr.data("snap", { amt: $tr.data("amt"), pct: $tr.data("pct"), mode: $tr.data("mode") });
            if (salCid($tr) === 1) $tr.data("pct", 100).data("mode", "pct");
            else if (!$tr.hasClass("sal-balancing")) $tr.data("amt", 0).data("pct", 0).data("mode", "amt");
        } else if ($tr.data("snap")) {
            var s = $tr.data("snap");
            $tr.data("amt", s.amt).data("pct", s.pct).data("mode", s.mode);
        }
    });
    salRecalc();
});

// the statutory switches still call this name
function calculateSalaryBreakupAndNetPayable() { salRecalc(); }

function salRenderDeductionsAndTotals(basicMonthly, totalEarningMonthly) {
    var totalEarningYearly = totalEarningMonthly * 12;

    // 5. Statutory Deductions Calculation (each employee's own rate, see statRate)
    var epfAmount = 0, esicAmount = 0, ptAmount = 0, taxAmount = 0, otherAmount = 0;
    var companyParts = [], companyTotal = 0;
    var deductionRowsHtml = '';
    var tableDeductionRows = `<tr class="table-light"><td colspan="4" class="fw-bold text-danger"><i class="fa fa-minus-circle me-1"></i> Statutory Deductions (Applied Compliances)</td></tr>`;
    var appliedCount = 0;

    syncSwitchTags();

    $("input[name='deductioncomponent']").each(function () {
        var isChecked = $(this).is(":checked");
        var dId = parseInt($(this).data("componentid") || $(this).val());
        // deduction name (stored on the switch); fall back to the switch's label text
        var dLabel = $('<div>').text(String($(this).data("dname") || $("label[for='" + this.id + "']").text().replace(/^Is applicable for\s*/i, "").replace(/\?$/, "").trim() || ("Deduction " + dId))).html();
        var dMonthly = 0;
        var $sw = $(this);
        var empR = statRate($sw, "emp"), comR = statRate($sw, "com");
        var shareInfo = { empAmt: 0, comAmt: 0, note: "", fixedRule: "" };

        if (isChecked) {
            appliedCount++;
            if (dId === 1) {
                // EPF: employee's rate (default 12% of Basic); company share split into pension + PF, plus charges
                epfAmount = basicMonthly > 0 ? statShareAmt(empR, basicMonthly, totalEarningMonthly) : 0;
                dMonthly = epfAmount;
                var pfc = statPfCompany(comR, basicMonthly, totalEarningMonthly);
                shareInfo.comAmt = pfc.share;
                if (pfc.total > 0) {
                    shareInfo.note = "Company's full PF cost with EDLI and admin charges (₹ " + formatNum(pfc.charges) + "): ₹ " + formatNum(pfc.total);
                    companyParts.push("PF ₹ " + formatNum(pfc.total));
                    companyTotal += pfc.total;
                }
            } else if (dId === 3) {
                // ESIC: only when Monthly Gross is ₹21,000 or less
                if (totalEarningMonthly <= 21000 && totalEarningMonthly > 0) {
                    esicAmount = statShareAmt(empR, basicMonthly, totalEarningMonthly);
                    shareInfo.comAmt = statShareAmt(comR, basicMonthly, totalEarningMonthly);
                    if (shareInfo.comAmt > 0) {
                        companyParts.push("ESI ₹ " + formatNum(shareInfo.comAmt));
                        companyTotal += shareInfo.comAmt;
                    }
                } else {
                    esicAmount = 0;
                    if (totalEarningMonthly > 21000) shareInfo.note = "Not deducted: Monthly Gross is more than ₹ 21,000.";
                }
                dMonthly = esicAmount;
            } else if (dId === 2 || dId === 5) {
                // Professional Tax (PT)
                if (totalEarningMonthly > 15000) {
                    ptAmount = 200;
                } else {
                    ptAmount = 0;
                }
                dMonthly = ptAmount;
                shareInfo.fixedRule = "₹ 200 when Monthly Gross is more than ₹ 15,000";
            } else if (dId === 4) {
                // Income Tax / TDS (employee's rate, as in the salary calculation)
                taxAmount = statShareAmt(empR, basicMonthly, totalEarningMonthly);
                dMonthly = taxAmount;
                shareInfo.comAmt = statShareAmt(comR, basicMonthly, totalEarningMonthly);
            } else {
                dMonthly = statShareAmt(empR, basicMonthly, totalEarningMonthly);
                otherAmount += dMonthly;
                shareInfo.comAmt = statShareAmt(comR, basicMonthly, totalEarningMonthly);
            }
            shareInfo.empAmt = dMonthly;
            if (dId !== 1 && dId !== 3 && shareInfo.comAmt > 0) {
                companyParts.push(dLabel + " ₹ " + formatNum(shareInfo.comAmt));
                companyTotal += shareInfo.comAmt;
            }
        }
        statRenderShareLine($sw, shareInfo);
        if (isChecked) {

            var dRow = `
                <tr>
                    <td class="ps-4 fw-semibold text-danger text-start">${dLabel}</td>
                    <td><span class="badge bg-danger bg-opacity-10 text-danger border border-danger">Statutory Deduction</span></td>
                    <td class="text-end fw-bold text-danger">- ₹ ${formatNum(dMonthly)}</td>
                    <td class="text-end text-muted">- ₹ ${formatNum(dMonthly * 12)}</td>
                </tr>
            `;
            deductionRowsHtml += dRow;
            tableDeductionRows += dRow;
        }
    });

    if (appliedCount === 0) {
        deductionRowsHtml = '<tr><td colspan="4" class="text-center text-muted">No statutory deductions selected / applicable</td></tr>';
        tableDeductionRows += '<tr><td colspan="4" class="text-center text-muted fst-italic">No statutory deductions applied</td></tr>';
    }

    var totalMonthlyDeduction = statR2(epfAmount + esicAmount + ptAmount + taxAmount + otherAmount);
    var totalAnnualDeduction = totalMonthlyDeduction * 12;

    var netPayableMonthly = Math.max(0, totalEarningMonthly - totalMonthlyDeduction);
    var netPayableAnnual = netPayableMonthly * 12;

    $('#deductioncomponentstbody').html(tableDeductionRows);

    // Update main table footer with Gross, Deductions, and Net Payable Salary!
    $("#salarycomponenttfoot").html(`
        <tr class="summary-gross-row border-top border-2">
            <td colspan='2' class="text-end fw-bold" style="font-size: 15px !important; color: #15803d !important; padding: 10px 14px !important;">Total Gross Salary (Monthly & Annual CTC):</td>
            <td class="text-end fw-bold" style="font-size: 16px !important; color: #15803d !important; padding: 10px 14px !important;">₹ ${formatNum(totalEarningMonthly)}</td>
            <td class="text-end fw-bold" style="font-size: 16px !important; color: #15803d !important; padding: 10px 14px !important;">₹ ${formatNum(totalEarningYearly)}</td>
        </tr>
        <tr class="summary-deduction-row border-top">
            <td colspan='2' class="text-end fw-bold" style="font-size: 15px !important; color: #dc2626 !important; padding: 10px 14px !important;">Total Statutory Deductions:</td>
            <td class="text-end fw-bold" style="font-size: 16px !important; color: #dc2626 !important; padding: 10px 14px !important;">- ₹ ${formatNum(totalMonthlyDeduction)}</td>
            <td class="text-end fw-bold" style="font-size: 16px !important; color: #dc2626 !important; padding: 10px 14px !important;">- ₹ ${formatNum(totalAnnualDeduction)}</td>
        </tr>
        <tr class="summary-netpayable-row" style="background-color: #d1fae5 !important; border-top: 2.5px solid #10b981 !important;">
            <td colspan='2' class="text-end fw-bold" style="font-size: 17px !important; color: #047857 !important; padding: 12px 14px !important;"><i class="fa fa-check-circle me-1"></i> Net Payable Salary:</td>
            <td class="text-end fw-bold" style="font-size: 18px !important; color: #064e3b !important; padding: 12px 14px !important;">₹ ${formatNum(netPayableMonthly)}</td>
            <td class="text-end fw-bold" style="font-size: 18px !important; color: #064e3b !important; padding: 12px 14px !important;">₹ ${formatNum(netPayableAnnual)}</td>
        </tr>
    `);

    // Update UI Summary Card
    $('#summary_monthly_gross').text('₹ ' + formatNum(totalEarningMonthly));
    $('#summary_annual_gross').text('Annual Gross: ₹ ' + formatNum(totalEarningYearly));

    $('#summary_monthly_deductions').text('- ₹ ' + formatNum(totalMonthlyDeduction));
    $('#summary_deductions_breakdown').text(`PF: ₹${formatNum(epfAmount)} | ESI: ₹${formatNum(esicAmount)}` + (ptAmount > 0 ? ` | PT: ₹${formatNum(ptAmount)}` : ``) + (taxAmount > 0 ? ` | TDS: ₹${formatNum(taxAmount)}` : ``));
    // what the company pays on top of the salary (not deducted from the employee)
    if (companyParts.length) {
        $('#summary_company_share').removeClass('d-none').html('<i class="fa fa-building me-1"></i> <b>Company pays on top of salary:</b> ' + companyParts.join(' + ') + ' = <b>₹ ' + formatNum(companyTotal) + ' / month</b> (₹ ' + formatNum(companyTotal * 12) + ' / year). Not deducted from the employee.');
    } else {
        $('#summary_company_share').addClass('d-none').empty();
    }

    $('#summary_monthly_netpayable').text('₹ ' + formatNum(netPayableMonthly));
    $('#summary_annual_netpayable').text('Annual Net: ₹ ' + formatNum(netPayableAnnual));

    $('#deductionbreakdowntbody').html(deductionRowsHtml);
}
</script>