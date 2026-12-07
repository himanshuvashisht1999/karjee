<?php
// Settings > Statutory Rates: default PF / ESI / TDS rates (hrm_PayrollDeductionsMaster).
// A new employee gets these rates; each employee's own rate is in hrm_EmployeeDeductionsComponents
// and can be changed on the employee's Salary page (✎ Change rate).
require('header.php');
?>
<style>
#statratescontainer { max-width: 1400px; }
#statratestable th { font-size: 13px; color: #111827; white-space: nowrap; }
#statratestable td { font-size: 13px; color: #111827; vertical-align: middle; }
#statratestable .input-group { flex-wrap: nowrap; width: 200px; }
#statratestable .input-group input { width: 70px; flex: 0 0 70px; }
#statratestable .input-group select { width: 82px; flex: 0 0 82px; padding-right: 22px; }
#statratestable .stat-note { font-size: 12px; color: #6b7280; }
#statratestable td:first-child { white-space: normal; min-width: 260px; }
</style>
<div class="container mt-2 mb-4" id="statratescontainer">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <h5 class="fw-bold text-dark mb-0">Statutory Rates (PF / ESI / TDS)</h5>
        <span class="text-muted small">Default rates for new employees. To change one employee, use ✎ Change rate on that employee's Salary page.</span>
    </div>
    <?php if ($loginroleid >= 3) { ?>
        <div class="alert alert-warning">Only admin can see this page.</div>
    <?php } else { ?>
    <div class="card shadow-sm border-0">
        <div class="card-body p-2">
            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle mb-0" id="statratestable">
                    <thead class="table-light">
                        <tr>
                            <th>Deduction</th>
                            <th>Employee share (deducted from salary)</th>
                            <th>Company share (paid by company)</th>
                            <th>Employees</th>
                            <th class="text-center">Save</th>
                        </tr>
                    </thead>
                    <tbody id="statratesbody">
                        <tr><td colspan="5" class="text-center text-muted">Loading...</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="small text-muted mt-2 px-1">
                Changing a rate does not change salary that is already saved or paid. Salary saved but not sent for payment changes after <b>Recalculate Salary</b>.
            </div>
        </div>
    </div>
    <?php } ?>
</div>
<?php require('footer.php'); ?>
<script type="text/javascript">
var statRatesList = [];

function statEsc(v) { return $('<div>').text(v == null ? '' : String(v)).html(); }
function statNum(v) { var n = parseFloat(v); return isNaN(n) ? 0 : Math.round(n * 100) / 100; }
function statIsFixedType(t) { return /^fixed$/i.test(String(t || '')); }
function statBaseName(b) { return /^(gross|ctc)$/i.test(String(b || '')) ? 'Gross' : 'Basic'; }

function statRateCell(id, who, type, value, base) {
    var fixed = statIsFixedType(type);
    return '<div class="input-group input-group-sm">'
        + '<input type="number" step="0.01" min="0"' + (fixed ? '' : ' max="100"') + ' class="form-control text-end" id="sr_' + who + 'val_' + id + '" value="' + statNum(value) + '">'
        + (fixed ? '<span class="input-group-text">₹ fixed</span>'
                 : '<span class="input-group-text">% of</span><select class="form-select" id="sr_' + who + 'base_' + id + '"><option value="Basic"' + (statBaseName(base) === 'Basic' ? ' selected' : '') + '>Basic</option><option value="Gross"' + (statBaseName(base) === 'Gross' ? ' selected' : '') + '>Gross</option></select>')
        + '</div>';
}

function loadStatutoryRates() {
    $.ajax({
        type: "POST",
        url: $("body").data("routurl") + "modal/hrm_modal.php?action=statutoryRatesList",
        data: { companyid: $("body").data("companyid") },
        dataType: "JSON",
        success: function (res) {
            if (!res || res.status !== "Success") {
                $("#statratesbody").html('<tr><td colspan="5" class="text-center text-danger">' + statEsc(res && res.message ? res.message : "Could not load the rates.") + '</td></tr>');
                return;
            }
            statRatesList = res.data || [];
            if (!statRatesList.length) {
                $("#statratesbody").html('<tr><td colspan="5" class="text-center text-muted">No statutory deductions found.</td></tr>');
                return;
            }
            var html = '';
            statRatesList.forEach(function (r) {
                var id = parseInt(r.DeductionId, 10), note = '';
                if (id === 1) note = 'Company share is split: pension (EPS) 8.33 % of max ₹ 15,000, the rest to PF. EDLI 0.5 % + admin 0.5 % + 0.01 % are extra.';
                if (id === 3) note = 'Only when Monthly Gross is ₹ 21,000 or less.';
                html += '<tr>'
                    + '<td><b>' + statEsc(r.DeductionName) + '</b>' + (r.sortname ? ' (' + statEsc(r.sortname) + ')' : '') + (note ? '<div class="stat-note">' + note + '</div>' : '') + '</td>'
                    + '<td>' + statRateCell(id, 'emp', r.EmployeeDeductionType, r.EmployeeDeductionValue, r.EmployeeDeductionBase) + '</td>'
                    + '<td>' + statRateCell(id, 'com', r.EmployerDeductionType, r.EmployerDeductionValue, r.EmployerDeductionBase) + '</td>'
                    + '<td class="small">' + r.same_rate + ' on this rate<br>' + r.own_rate + ' with their own rate<br><span class="text-muted">' + r.switched_on + ' switched on</span></td>'
                    + '<td class="text-center"><button type="button" class="btn btn-success btn-sm stat-rate-save" data-id="' + id + '"><i class="fa fa-save"></i> Save</button></td>'
                    + '</tr>';
            });
            $("#statratesbody").html(html);
        },
        error: function () {
            $("#statratesbody").html('<tr><td colspan="5" class="text-center text-danger">Could not load the rates.</td></tr>');
        }
    });
}

$(document).on("click", ".stat-rate-save", function () {
    var id = parseInt($(this).data("id"), 10), r = null;
    statRatesList.forEach(function (x) { if (parseInt(x.DeductionId, 10) === id) r = x; });
    if (!r) return;
    var data = {
        companyid: $("body").data("companyid"),
        deductionid: id,
        empval: $.trim($("#sr_empval_" + id).val()),
        empbase: $("#sr_empbase_" + id).length ? $("#sr_empbase_" + id).val() : '',
        comval: $.trim($("#sr_comval_" + id).val()),
        combase: $("#sr_combase_" + id).length ? $("#sr_combase_" + id).val() : ''
    };
    var checks = [[data.empval, "Employee share", r.EmployeeDeductionType], [data.comval, "Company share", r.EmployerDeductionType]];
    for (var i = 0; i < checks.length; i++) {
        var v = parseFloat(checks[i][0]);
        if (checks[i][0] === "" || isNaN(v) || v < 0) { Swal.fire("Check the rate", checks[i][1] + " must be a number, 0 or more.", "warning"); return; }
        if (!statIsFixedType(checks[i][2]) && v > 100) { Swal.fire("Check the rate", checks[i][1] + " cannot be more than 100 %.", "warning"); return; }
    }
    Swal.fire({
        title: "Save " + statEsc(r.DeductionName) + " rate?",
        html: '<div class="text-start small">'
            + '<label class="d-flex gap-2 align-items-start"><input type="checkbox" id="statApplyEmp" class="mt-1" checked>'
            + '<span>Also give the new rate to the <b>' + r.same_rate + '</b> employee(s) who have the old default rate. '
            + 'The <b>' + r.own_rate + '</b> employee(s) with their own rate are not changed.</span></label>'
            + '<div class="text-muted mt-2">If you untick it, only new employees get the new rate.</div></div>',
        showCancelButton: true,
        confirmButtonText: "Save",
        cancelButtonText: "Cancel",
        preConfirm: function () { return $("#statApplyEmp").is(":checked") ? "1" : "0"; }
    }).then(function (res) {
        if (!res.isConfirmed) return;
        data.applytoemployees = res.value;
        $.ajax({
            type: "POST",
            url: $("body").data("routurl") + "modal/hrm_modal.php?action=saveStatutoryRate",
            data: data,
            dataType: "JSON",
            success: function (out) {
                if (out && out.status === "Success") {
                    Swal.fire("Saved", out.message, "success");
                    loadStatutoryRates();
                } else {
                    Swal.fire("Not saved", out && out.message ? out.message : "Something went wrong.", "error");
                }
            },
            error: function () { Swal.fire("Not saved", "Something went wrong.", "error"); }
        });
    });
});

if ($("#statratesbody").length) loadStatutoryRates();
</script>
