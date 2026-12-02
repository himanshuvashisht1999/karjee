/* Procurement > Vendor master */
(function ($) {
    'use strict';

    var AJAX = 'ajax/vendor_ajax.php';
    var $page = $('#vendorPage');
    var vendors = [];

    var GST_STATES = {
        '01': 'Jammu and Kashmir', '02': 'Himachal Pradesh', '03': 'Punjab', '05': 'Uttarakhand', '06': 'Haryana',
        '07': 'Delhi', '08': 'Rajasthan', '09': 'Uttar Pradesh', '10': 'Bihar', '11': 'Sikkim', '12': 'Arunachal Pradesh',
        '13': 'Nagaland', '14': 'Manipur', '15': 'Mizoram', '16': 'Tripura', '17': 'Meghalaya', '18': 'Assam',
        '19': 'West Bengal', '20': 'Jharkhand', '21': 'Odisha', '22': 'Chhattisgarh', '23': 'Madhya Pradesh',
        '24': 'Gujarat', '27': 'Maharashtra', '29': 'Karnataka', '30': 'Goa', '32': 'Kerala', '33': 'Tamil Nadu',
        '36': 'Telangana', '37': 'Andhra Pradesh'
    };

    function esc(v) {
        return $('<div>').text(v == null ? '' : String(v)).html();
    }

    function money(n) {
        return Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function post(data) {
        return $.ajax({ url: AJAX, method: 'POST', data: data, dataType: 'json' })
            .then(function (res) {
                if (!res || res.status !== 'success') {
                    return $.Deferred().reject(res && res.message ? res.message : 'Something went wrong.');
                }
                return res;
            }, function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not reach the server. Please try again.';
                return $.Deferred().reject(msg);
            });
    }

    function toast(icon, title) {
        Swal.fire({ icon: icon, title: title, timer: 1800, showConfirmButton: false, toast: true, position: 'bottom-end' });
    }

    /* ---------- list ---------- */

    function load() {
        post({ action: 'list' }).then(function (res) {
            vendors = res.data || [];
            renderTiles();
            render();
        }, function (msg) {
            $('#vendorBody').html('<tr><td colspan="9" class="proc-empty text-danger">' + esc(msg) + '</td></tr>');
        });
    }

    function renderTiles() {
        var active = vendors.filter(function (v) { return v.status === 'Active'; }).length;
        $('#tTotal').text(vendors.length);
        $('#tActive').text(active);
        $('#tInactive').text(vendors.length - active);
        $('#tNoGst').text(vendors.filter(function (v) { return v.po_count > 0; }).length);
    }

    window.Proc.quickTests.orders = function (v) { return v.po_count > 0; };   // "Have orders" card

    function filtered() {
        var q = $('#fSearch').val().toLowerCase().trim();
        var st = $('#fStatus').val();
        var ty = $('#fType').val();
        return vendors.filter(function (v) {
            if (!window.Proc.quickOk(v)) { return false; }
            if (st && v.status !== st) { return false; }
            if (ty && v.vendor_type !== ty) { return false; }
            if (!q) { return true; }
            return [v.vendor_code, v.name, v.gstno, v.mobile, v.city, v.state, v.contact_person]
                .join(' ').toLowerCase().indexOf(q) !== -1;
        });
    }

    function render() {
        var rows = filtered();
        $('#fCount').html(window.Proc.showing(rows.length, vendors.length, 'vendors'));
        if (!rows.length) {
            $('#vendorBody').html('<tr><td colspan="9" class="proc-empty">No vendors match your filters.</td></tr>');
            return;
        }
        var html = rows.map(function (v) {
            var contact = [v.contact_person, v.mobile].filter(Boolean).map(esc).join(' &middot; ');
            var place = [v.city, v.state].filter(Boolean).map(esc).join(', ');
            var isActive = v.status === 'Active';
            return '<tr data-id="' + v.paytoid + '">' +
                '<td class="font-monospace">' + esc(v.vendor_code || ('#' + v.paytoid)) + '</td>' +
                '<td class="name">' + esc(v.name) + (v.gstno ? '<span class="inline-note" title="GSTIN">GSTIN ' + esc(v.gstno) + '</span>' : '') +
                (v.email ? '<span class="inline-note">' + esc(v.email) + '</span>' : '') + '</td>' +
                '<td>' + (esc(v.vendor_type) || '<span class="muted">&mdash;</span>') + '</td>' +
                '<td>' + (contact || '<span class="muted">&mdash;</span>') + '</td>' +
                '<td>' + (place || '<span class="muted">&mdash;</span>') + '</td>' +
                '<td class="num">' + v.po_count + '</td>' +
                '<td class="num">' + money(v.po_value) + '</td>' +
                '<td>' + window.Proc.badge(v.status) + '</td>' +
                '<td class="row-actions">' +
                '<button type="button" class="btn btn-light btn-icon js-edit">Edit</button> ' +
                '<button type="button" class="btn btn-light btn-icon js-toggle">' +
                (isActive ? 'Stop using' : 'Use again') + '</button>' +
                '</td></tr>';
        }).join('');
        $('#vendorBody').html(html);
    }

    $('#fSearch').on('input', render);
    $('#fStatus, #fType').on('change', render);

    /* ---------- add / edit ---------- */

    function resetForm() {
        var form = $('#vendorForm')[0];
        form.reset();
        $('#vPaytoid').val('0');
        $('#vLinkPayee').val(null).trigger('change');
        $('#vGstHint').text('');
        $('#vName, #vPan').prop('readonly', false);
    }

    function fillForm(v) {
        $('#vPaytoid').val(v.paytoid);
        $('#vName').val(v.name);
        $('#vType').val(v.vendor_type);
        $('#vContact').val(v.contact_person);
        $('#vMobile').val(v.mobile);
        $('#vAltMobile').val(v.alt_mobile);
        $('#vEmail').val(v.email);
        $('#vPan').val(v.panno);
        $('#vGst').val(v.gstno).trigger('input');   // a valid GSTIN fills PAN and state
        $('#vPincode').val(v.pincode);
        $('#vAddress').val(v.address);
        $('#vCity').val(v.city);
        if (v.state && !$('#vState option').filter(function () { return this.value === v.state; }).length) {
            $('#vState').append($('<option>').val(v.state).text(v.state));
        }
        $('#vState').val(v.state);
        $('#vBank').val(v.bankname);
        $('#vAccount').val(v.accountno);
        $('#vIfsc').val(v.ifsccode);
        $('#vTerms').val(v.payment_terms);
        $('#vCredit').val(v.credit_days);
        $('#vRemark').val(v.remark);
    }

    $('#btnAddVendor').on('click', function () {
        resetForm();
        $('#vendorModalTitle').text('Add vendor');
        $('#linkPayeeGroup').show();
        $('#vendorModal').modal('show');
    });

    $('#vendorBody').on('click', '.js-edit', function () {
        var id = $(this).closest('tr').data('id');
        post({ action: 'get', paytoid: id }).then(function (res) {
            resetForm();
            fillForm(res.data);
            $('#vendorModalTitle').text('Edit vendor: ' + res.data.name);
            $('#linkPayeeGroup').hide();
            $('#vendorModal').modal('show');
        }, function (msg) { Swal.fire('Error', msg, 'error'); });
    });

    // Picking an existing payee fills the name; the rest is typed in.
    $('#vLinkPayee').select2({
        dropdownParent: $('#vendorModal'),
        placeholder: 'Type 2+ letters to search payees',
        allowClear: true,
        minimumInputLength: 2,
        ajax: {
            url: AJAX,
            type: 'POST',
            dataType: 'json',
            delay: 300,
            data: function (params) { return { action: 'search_payees', q: params.term }; },
            processResults: function (res) { return { results: (res && res.data) || [] }; }
        }
    }).on('select2:select', function (e) {
        $('#vName').val(e.params.data.text).prop('readonly', true);
    }).on('select2:clear select2:unselect', function () {
        $('#vName').prop('readonly', false);
    });

    // Digits only
    $('#vMobile, #vAltMobile, #vPincode, #vAccount').on('input', function () {
        this.value = this.value.replace(/\D/g, '');
    });

    // GST no. fills PAN and state
    $('#vGst').on('input', function () {
        var g = this.value.toUpperCase().replace(/\s/g, '');
        this.value = g;
        var hint = '';
        if (g.length === 15) {
            if (/^\d{2}[A-Z]{5}\d{4}[A-Z][A-Z0-9]Z[A-Z0-9]$/.test(g)) {
                var st = GST_STATES[g.substr(0, 2)];
                hint = st ? 'State: ' + st : '';
                $('#vPan').val(g.substr(2, 10)).prop('readonly', true);
                if (st && !$('#vState').val()) { $('#vState').val(st); }
            } else {
                hint = 'This GST number does not look right.';
            }
        } else {
            $('#vPan').prop('readonly', false);
        }
        $('#vGstHint').text(hint).toggleClass('text-danger', hint.indexOf('not') !== -1);
    });

    $('#vendorForm').on('submit', function (e) {
        e.preventDefault();
        if (!$('#vName').val().trim()) {
            Swal.fire('Required', 'Please enter the vendor name.', 'warning');
            return;
        }
        var data = $(this).serializeArray();
        data.push({ name: 'action', value: 'save' });
        data.push({ name: 'companyid', value: $page.data('companyid') });
        data.push({ name: 'subcompanyid', value: $page.data('subcompanyid') });
        data.push({ name: 'projectid', value: $page.data('projectid') });

        var $btn = $('#btnSaveVendor').prop('disabled', true);
        post($.param(data)).then(function (res) {
            $('#vendorModal').modal('hide');
            toast('success', res.message || 'Vendor saved.');
            load();
        }, function (msg) {
            Swal.fire('Could not save', msg, 'error');
        }).always(function () { $btn.prop('disabled', false); });
    });

    /* ---------- activate / deactivate ---------- */

    $('#vendorBody').on('click', '.js-toggle', function () {
        var id = $(this).closest('tr').data('id');
        var v = vendors.filter(function (x) { return x.paytoid === id; })[0];
        if (!v) { return; }
        var deactivate = v.status === 'Active';
        Swal.fire({
            icon: 'question',
            title: (deactivate ? 'Stop using ' : 'Use again: ') + v.name + '?',
            text: deactivate ? 'You will not be able to pick this vendor on a new order. Old orders stay as they are.' : 'You can pick this vendor on new orders again.',
            showCancelButton: true,
            confirmButtonText: deactivate ? 'Stop using' : 'Use again'
        }).then(function (r) {
            if (!r.isConfirmed) { return; }
            post({ action: 'toggle_status', paytoid: id }).then(function (res) {
                toast('success', res.message);
                load();
            }, function (msg) { Swal.fire('Error', msg, 'error'); });
        });
    });

    /* ---------- export ---------- */

    $('#btnExport').on('click', function () {
        window.Proc.csv('Vendors', [['Code', 'Vendor', 'GSTIN', 'Type', 'Contact person', 'Mobile', 'Email', 'City', 'State', 'Orders', 'Order value', 'Status']]
            .concat(filtered().map(function (v) {
                return [v.vendor_code, v.name, v.gstno || '', v.vendor_type, v.contact_person, v.mobile, v.email, v.city, v.state,
                    v.po_count, Number(v.po_value || 0).toFixed(2), window.Proc.STATUS_TEXT[v.status] || v.status];
            })));
    });

    load();
})(jQuery);
