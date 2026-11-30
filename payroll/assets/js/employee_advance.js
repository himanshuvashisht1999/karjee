/* Employee Advance: shared helpers + Edit / Delete of one advance entry.
   Used by EmployeeAdvanceList.php (Advance Details modal) and EmployeeAdvanceHistory.php.
   Each page defines onAdvanceChanged() to reload its own data after a save. */

function advMoney(n) {
    return (parseFloat(n) || 0).toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
}
function advEsc(s) {
    return String(s === undefined || s === null ? "" : s)
        .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
}
function advBaseUrl() {
    var u = $("body").data("routurl") || $("#hidden_routurl").val() || (typeof routurl !== 'undefined' ? routurl : '') || "../";
    return u.endsWith('/') ? u : u + '/';
}
function advNotify(type, msg) {
    if (typeof alertmessage === 'function') alertmessage(type, msg);
    else if (typeof Swal !== 'undefined') Swal.fire(type === "success" ? "Done" : "Error", msg, type);
    else alert(msg);
}
function advSwalTarget(modalId) {
    return (modalId && document.getElementById(modalId)) || 'body';
}

function advPost(action, fields, empId) {
    var fd = new FormData();
    fd.append("companyid", $("body").data("companyid"));
    fd.append("subcompanyid", $("body").data("subcompanyid"));
    fd.append("projectid", $("body").data("projectid"));
    fd.append("loginname", $("body").data("loginname") || $("input[name='loginname']").val() || "");
    fd.append("EmployeeID", empId);
    Object.keys(fields).forEach(k => fd.append(k, fields[k]));
    return $.ajax({
        url: advBaseUrl() + 'modal/hrm_salarymodal.php?action=' + action,
        type: 'POST', data: fd, contentType: false, processData: false, dataType: 'json'
    }).then(function(res) {
        if (res && res.status === "success") {
            advNotify("success", res.message || "Saved");
            // each page defines onAdvanceChanged() to reload what it shows
            if (typeof onAdvanceChanged === 'function') onAdvanceChanged();
            return res;
        }
        return $.Deferred().reject(res && res.message ? res.message : "Something went wrong.").promise();
    }, function() {
        return $.Deferred().reject("Server error, please try again.").promise();
    });
}

// Enter in a text / number / date box = click Save (SweetAlert does not do this for custom HTML forms)
function advEnterSaves(popup) {
    $(popup).find("input").on("keydown", function(e) {
        if (e.key === "Enter") { e.preventDefault(); e.stopPropagation(); Swal.clickConfirm(); }
    });
}

// Edit form for one advance. a = advance row (AdvanceID, EmployeeID, AdvanceDate, AdvanceAmount, DeductionPerMonth, Remarks, request_no, LockReason)
// modalId = id of the Bootstrap modal it is opened from (SweetAlert must sit inside it, else the modal's focus trap blocks the inputs); empty on a plain page
function advOpenEdit(a, modalId) {
    if (!a || typeof Swal === 'undefined') return;
    const locked = a.LockReason || '';
    const dateVal = (a.AdvanceDate && a.AdvanceDate !== '0000-00-00') ? a.AdvanceDate : '';
    const who = a.FullName ? `<div class="text-muted small mb-2">${advEsc(a.EmployeeID)} - ${advEsc(a.FullName)}</div>` : '';
    Swal.fire({
        target: advSwalTarget(modalId),
        title: 'Edit Advance',
        width: 560,
        didOpen: (popup) => { $(locked ? "#advEdDed" : "#advEdAmount").trigger("focus"); advEnterSaves(popup); },
        html: `
            <div class="text-start">
                ${who}
                ${locked ? `<div class="alert alert-warning py-2 small mb-3"><i class="ti ti-lock me-1"></i>Amount and date are locked: ${advEsc(locked)} You can still change Monthly Deduction and Remark.</div>` : ''}
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label fw-semibold mb-1">Advance Date</label>
                        <input type="date" id="advEdDate" class="form-control" value="${advEsc(dateVal)}" ${locked ? 'disabled' : ''}>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold mb-1">Advance Amount (₹)</label>
                        <input type="number" id="advEdAmount" class="form-control" min="1" step="0.01" value="${advEsc(parseFloat(a.AdvanceAmount || 0))}" ${locked ? 'disabled' : ''}>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold mb-1">Monthly Deduction (₹)</label>
                        <input type="number" id="advEdDed" class="form-control" min="0" step="0.01" value="${advEsc(parseFloat(a.DeductionPerMonth || 0))}">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold mb-1">Remark</label>
                        <textarea id="advEdRemark" class="form-control" rows="2">${advEsc(a.Remarks || '')}</textarea>
                    </div>
                </div>
                ${a.request_no && !locked ? `<small class="text-muted d-block mt-2">Payment request ${advEsc(a.request_no)} will be updated to the new amount.</small>` : ''}
            </div>`,
        showCancelButton: true,
        confirmButtonText: '<i class="ti ti-device-floppy me-1"></i>Save',
        cancelButtonText: 'Cancel',
        focusConfirm: false,
        showLoaderOnConfirm: true,
        allowOutsideClick: () => !Swal.isLoading(),
        preConfirm: () => {
            const date = $("#advEdDate").val();
            const amt = parseFloat($("#advEdAmount").val());
            const ded = parseFloat($("#advEdDed").val() || 0);
            if (!date) { Swal.showValidationMessage('Select the Advance Date'); return false; }
            if (!(amt > 0)) { Swal.showValidationMessage('Advance Amount must be more than 0'); return false; }
            if (ded < 0 || ded > amt) { Swal.showValidationMessage('Monthly Deduction must be between 0 and the Advance Amount'); return false; }
            return advPost("updateEmployeeAdvanceEntry", {
                AdvanceID: a.AdvanceID, AdvanceDate: date, AdvanceAmount: amt, DeductionPerMonth: ded,
                Remarks: ($("#advEdRemark").val() || '').trim()
            }, a.EmployeeID).catch(msg => { Swal.showValidationMessage(msg); return false; });
        }
    });
}

function advOpenDelete(a, modalId) {
    if (!a || typeof Swal === 'undefined') return;
    if (a.LockReason) {
        Swal.fire({ target: advSwalTarget(modalId), title: 'Cannot delete', text: 'This advance cannot be deleted: ' + a.LockReason, icon: 'warning' });
        return;
    }
    const who = a.FullName ? ` for <b>${advEsc(a.EmployeeID)} - ${advEsc(a.FullName)}</b>` : '';
    Swal.fire({
        target: advSwalTarget(modalId),
        title: 'Delete this advance?',
        html: `<div class="text-start">
                <p class="mb-2">₹ ${advMoney(a.AdvanceAmount)} given on <b>${advEsc(a.FormattedDate)}</b>${who} will be removed${a.request_no ? ` and payment request <b>${advEsc(a.request_no)}</b> will be cancelled` : ''}.</p>
                <label class="form-label fw-semibold mb-1">Reason</label>
                <input type="text" id="advDelReason" class="form-control" maxlength="200" placeholder="Why is it deleted? (optional)">
               </div>`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: '<i class="ti ti-trash me-1"></i>Delete',
        confirmButtonColor: '#dc3545',
        cancelButtonText: 'Cancel',
        didOpen: (popup) => advEnterSaves(popup),
        showLoaderOnConfirm: true,
        allowOutsideClick: () => !Swal.isLoading(),
        preConfirm: () => advPost("deleteEmployeeAdvanceEntry", {
            AdvanceID: a.AdvanceID, reason: ($("#advDelReason").val() || '').trim()
        }, a.EmployeeID).catch(msg => { Swal.showValidationMessage(msg); return false; })
    });
}
