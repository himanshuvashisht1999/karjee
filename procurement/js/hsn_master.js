/* Procurement > HSN Master: HSN codes with GST rate, and which items / seeds are in each */
(function ($, P) {
    'use strict';

    var AJAX = 'ajax/hsn_ajax.php';
    var hsn = [], items = [], company = {}, states = {}, rates = [];
    var hsnById = {}, sel = {}, view = 'hsn';

    function rateText(r) { return P.qty(r) + ' %'; }
    function hsnLabel(h) { return h.hsn_code + ' · ' + h.description + ' · ' + rateText(h.gst_rate); }

    /* ---------- load ---------- */

    function load() {
        return $.when(P.post(AJAX, { action: 'list' }), P.post(AJAX, { action: 'items' })).then(function (a, b) {
            var d = a.data;
            hsn = d.hsn || [];
            company = d.company || {};
            states = d.states || {};
            rates = d.rates || [];
            items = b.data || [];
            hsnById = {};
            hsn.forEach(function (h) { hsnById[h.hsn_id] = h; });
            fillSelects();
            render();
        }, function (msg) {
            $('#hsnBody, #itemBody').html('<tr><td colspan="8" class="proc-empty text-danger">' + P.esc(msg) + '</td></tr>');
        });
    }

    function fillSelects() {
        var keepRate = $('#hRate').val();
        $('#hRate').html('<option value="">All rates</option>' + rates.map(function (r) {
            return '<option value="' + r + '">' + rateText(r) + '</option>';
        }).join('')).val(keepRate);
        $('#hGst').html('<option value="">Select</option>' + rates.map(function (r) { return '<option value="' + r + '">' + rateText(r) + '</option>'; }).join(''));

        var active = hsn.filter(function (h) { return h.status === 'Active'; });
        var keepH = $('#iHsn').val(), keepB = $('#bHsn').val();
        $('#iHsn').html('<option value="">Any</option><option value="none">No HSN yet</option>' + hsn.map(function (h) {
            return '<option value="' + h.hsn_id + '">' + P.esc(hsnLabel(h)) + '</option>';
        }).join('')).val(keepH || '');
        $('#bHsn').html('<option value="">Choose HSN to set</option>' + active.map(function (h) {
            return '<option value="' + h.hsn_id + '">' + P.esc(hsnLabel(h)) + '</option>';
        }).join('')).val(keepB || '');

        var cats = {};
        items.forEach(function (i) { if (i.category) { cats[i.category] = true; } });
        var keepC = $('#iCat').val();
        $('#iCat').html('<option value="">All categories</option>' + Object.keys(cats).sort().map(function (c) {
            return '<option value="' + P.esc(c) + '">' + P.esc(c) + '</option>';
        }).join('')).val(keepC || '');

        $('#cState').html('<option value="">Select</option>' + Object.keys(states).map(function (c) {
            return '<option value="' + c + '">' + c + ' · ' + P.esc(states[c]) + '</option>';
        }).join(''));
        $('#companyLine').html(company.gstin ? 'GSTIN <b>' + P.esc(company.gstin) + '</b> · ' + P.esc(company.state)
            : 'State: <b>' + P.esc(company.state || '') + '</b> · GSTIN not set');
    }

    /* ---------- tiles ---------- */

    function renderTiles() {
        $('#tHsn').text(hsn.filter(function (h) { return h.status === 'Active'; }).length);
        $('#tWith').text(items.filter(function (i) { return i.hsn_id; }).length);
        $('#tNoItem').text(items.filter(function (i) { return !i.hsn_id && i.type === 'Item'; }).length);
        $('#tNoSeed').text(items.filter(function (i) { return !i.hsn_id && i.type === 'Seed'; }).length);
    }

    function setView(v) {
        view = v;
        $('.view-switch .btn').removeClass('active').filter('[data-view="' + v + '"]').addClass('active');
        $('#viewHsn').toggle(v === 'hsn');
        $('#viewItems').toggle(v === 'items');
        renderSel();
        P.fitTables();
    }

    function tile(id, fn) {
        $('#' + id).on('click keydown', function (e) {
            if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') { return; }
            e.preventDefault();
            fn();
        });
    }
    tile('tileHsn', function () { $('#hSearch').val(''); $('#hRate').val(''); $('#hStatus').val('Active'); setView('hsn'); renderHsn(); });
    tile('tileWith', function () { resetItemFilters(); $('#iHsn').val(''); setView('items'); renderItems(); });
    tile('tileWithout', function () { resetItemFilters(); $('#iType').val('Item'); $('#iHsn').val('none'); setView('items'); renderItems(); });
    tile('tileSeedWithout', function () { resetItemFilters(); $('#iType').val('Seed'); $('#iHsn').val('none'); setView('items'); renderItems(); });
    function resetItemFilters() { $('#iSearch').val(''); $('#iType').val(''); $('#iCat').val(''); $('#iHsn').val(''); }

    $('.view-switch .btn').on('click', function () { setView($(this).data('view')); });

    /* ---------- HSN codes ---------- */

    function filteredHsn() {
        var q = $('#hSearch').val().toLowerCase().trim(), r = $('#hRate').val(), s = $('#hStatus').val();
        return hsn.filter(function (h) {
            if (r !== '' && Number(r) !== h.gst_rate) { return false; }
            if (s && h.status !== s) { return false; }
            return !q || (h.hsn_code + ' ' + h.description).toLowerCase().indexOf(q) !== -1;
        });
    }

    function renderHsn() {
        var list = filteredHsn();
        $('#hCount').html(P.showing(list.length, hsn.length, 'HSN codes'));
        if (!list.length) {
            $('#hsnBody').html('<tr><td colspan="7" class="proc-empty">' + (hsn.length ? 'No HSN codes match your filters.' : 'No HSN codes yet. Click "Add HSN".') + '</td></tr>');
            return;
        }
        $('#hsnBody').html(list.map(function (h) {
            var on = h.status === 'Active';
            return '<tr data-id="' + h.hsn_id + '">' +
                '<td class="hsn-chip name">' + P.esc(h.hsn_code) + '</td>' +
                '<td>' + P.esc(h.description) + '</td>' +
                '<td class="num"><span class="gst-pill">' + rateText(h.gst_rate) + '</span></td>' +
                '<td class="num">' + (h.items ? '<a href="#" class="js-show" data-type="Item">' + h.items + '</a>' : P.dash) + '</td>' +
                '<td class="num">' + (h.seeds ? '<a href="#" class="js-show" data-type="Seed">' + h.seeds + '</a>' : P.dash) + '</td>' +
                '<td>' + P.badge(h.status) + '</td>' +
                '<td class="row-actions">' +
                '<button type="button" class="btn btn-light btn-icon js-edit">Edit</button> ' +
                (on ? '<button type="button" class="btn btn-outline-success btn-icon js-assign" title="Tick items and seeds to put in this HSN">Add items</button> ' : '') +
                '<button type="button" class="btn btn-light btn-icon js-toggle">' + (on ? 'Stop using' : 'Use again') + '</button>' +
                '</td></tr>';
        }).join(''));
    }

    $('#hSearch').on('input', renderHsn);
    $('#hRate, #hStatus').on('change', renderHsn);

    function hsnFromRow(el) { return hsnById[$(el).closest('tr').data('id')]; }

    $('#hsnBody').on('click', '.js-show', function (e) {
        e.preventDefault();
        var h = hsnFromRow(this);
        resetItemFilters();
        $('#iType').val($(this).data('type'));
        $('#iHsn').val(String(h.hsn_id));
        setView('items');
        renderItems();
    });

    // "Add items": go to Items & seeds, show those without HSN, with this HSN chosen in the bar
    $('#hsnBody').on('click', '.js-assign', function () {
        var h = hsnFromRow(this);
        resetItemFilters();
        $('#iHsn').val('none');
        sel = {};
        setView('items');
        $('#bHsn').val(String(h.hsn_id));
        renderItems();
        P.toast('info', 'Tick the items and seeds for HSN ' + h.hsn_code + ', then click "Set HSN".');
    });

    $('#btnAdd').on('click', function () {
        $('#hsnForm')[0].reset();
        $('#hId').val('0');
        $('#hEditNote').hide();
        $('#hsnModalTitle').text('Add HSN');
        $('#hsnModal').modal('show');
    });

    $('#hsnBody').on('click', '.js-edit', function () {
        var h = hsnFromRow(this);
        $('#hId').val(h.hsn_id);
        $('#hCode').val(h.hsn_code);
        $('#hDesc').val(h.description);
        $('#hGst').val(String(h.gst_rate));
        var n = h.items + h.seeds;
        $('#hEditNote').text(n ? 'Changing the code or GST rate changes it for all ' + n + ' item(s) / seed(s) in this HSN.' : '').toggle(n > 0);
        $('#hsnModalTitle').text('Edit HSN ' + h.hsn_code);
        $('#hsnModal').modal('show');
    });

    $('#hCode').on('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 8); });

    $('#hsnForm').on('submit', function (e) {
        e.preventDefault();
        var $b = $('#btnSaveHsn').prop('disabled', true);
        P.post(AJAX, $(this).serialize() + '&action=save').then(function (res) {
            $('#hsnModal').modal('hide');
            P.toast('success', res.message);
            load();
        }, function (msg) { P.error(msg); }).always(function () { $b.prop('disabled', false); });
    });

    $('#hsnBody').on('click', '.js-toggle', function () {
        var h = hsnFromRow(this), off = h.status === 'Active';
        P.confirm((off ? 'Stop using HSN ' : 'Use HSN ') + h.hsn_code + (off ? '?' : ' again?'),
            off ? 'It cannot be chosen for items any more. Items already in it keep it.' : '', off ? 'Stop using' : 'Use again').then(function () {
            P.post(AJAX, { action: 'toggle_status', hsn_id: h.hsn_id }).then(function (res) {
                P.toast('success', res.message);
                load();
            }, function (msg) { P.error(msg); });
        });
    });

    $('#btnExportHsn').on('click', function () {
        P.csv('HSN_Master', [['HSN code', 'Description', 'GST %', 'Items', 'Seeds', 'Status']].concat(filteredHsn().map(function (h) {
            return [h.hsn_code, h.description, h.gst_rate, h.items, h.seeds, P.STATUS_TEXT[h.status] || h.status];
        })));
    });

    /* ---------- Items & seeds ---------- */

    function filteredItems() {
        var q = $('#iSearch').val().toLowerCase().trim(), t = $('#iType').val(), c = $('#iCat').val(), hh = $('#iHsn').val();
        return items.filter(function (i) {
            if (t && i.type !== t) { return false; }
            if (c && i.category !== c) { return false; }
            if (hh === 'none' && i.hsn_id) { return false; }
            if (hh && hh !== 'none' && String(i.hsn_id) !== hh) { return false; }
            return !q || (i.name + ' ' + i.sku + ' ' + i.old_code + ' ' + (hsnById[i.hsn_id] ? hsnById[i.hsn_id].hsn_code : '')).toLowerCase().indexOf(q) !== -1;
        });
    }

    function renderItems() {
        var list = filteredItems();
        $('#iCount').html(P.showing(list.length, items.length, 'items and seeds'));
        if (!list.length) {
            $('#itemBody').html('<tr><td colspan="7" class="proc-empty">Nothing matches your filters.</td></tr>');
            $('#chkAll').prop('checked', false);
            renderSel();
            return;
        }
        $('#itemBody').html(list.map(function (i) {
            var h = hsnById[i.hsn_id];
            return '<tr data-id="' + i.item_id + '">' +
                '<td><input type="checkbox" class="chk" aria-label="Tick"' + (sel[i.item_id] ? ' checked' : '') + '></td>' +
                '<td class="name">' + P.esc(i.name) + (i.sku && i.type === 'Item' ? '<span class="inline-note">' + P.esc(i.sku) + '</span>' : '') + '</td>' +
                '<td>' + (i.type === 'Seed' ? '<span class="type-seed"><i class="fa fa-leaf"></i> Seed</span>' : 'Item') + '</td>' +
                '<td>' + (P.esc(i.category) || P.dash) + '</td>' +
                '<td>' + (h ? '<span class="hsn-chip">' + P.esc(h.hsn_code) + '</span><span class="hsn-desc">' + P.esc(h.description) + '</span>'
                    : '<span class="no-hsn">No HSN</span>' + (i.old_code ? '<span class="old-code" title="Typed before the HSN Master; not a valid HSN code">old: ' + P.esc(i.old_code) + '</span>' : '')) + '</td>' +
                '<td class="num">' + (h ? '<span class="gst-pill">' + rateText(h.gst_rate) + '</span>' : P.dash) + '</td>' +
                '<td class="row-actions"><button type="button" class="btn btn-light btn-icon js-change">' + (h ? 'Change HSN' : 'Set HSN') + '</button></td>' +
                '</tr>';
        }).join(''));
        $('#chkAll').prop('checked', list.every(function (i) { return sel[i.item_id]; }));
        renderSel();
    }

    function renderSel() {
        var n = Object.keys(sel).length;
        $('#selBar').toggleClass('show', view === 'items' && n > 0);
        $('#selText').html('<b>' + n + '</b> ticked');
        P.fitTables();
    }

    $('#iSearch').on('input', renderItems);
    $('#iType, #iCat, #iHsn').on('change', renderItems);

    $('#itemBody').on('change', '.chk', function () {
        var id = $(this).closest('tr').data('id');
        if (this.checked) { sel[id] = true; } else { delete sel[id]; }
        renderSel();
    });
    $('#chkAll').on('change', function () {
        var on = this.checked;
        filteredItems().forEach(function (i) { if (on) { sel[i.item_id] = true; } else { delete sel[i.item_id]; } });
        renderItems();
    });
    $('#btnClearSel').on('click', function () { sel = {}; renderItems(); });

    function assign(hsnId, ids) {
        return P.post(AJAX, { action: 'assign', hsn_id: hsnId, 'item_ids[]': ids }).then(function (res) {
            P.toast('success', res.message);
            sel = {};
            return load();
        }, function (msg) { P.error(msg); });
    }

    $('#btnSet').on('click', function () {
        var hid = $('#bHsn').val(), ids = Object.keys(sel);
        if (!hid) { P.error('Choose the HSN to set.'); return; }
        var h = hsnById[hid];
        var moving = ids.filter(function (id) { var it = items.filter(function (x) { return String(x.item_id) === id; })[0]; return it && it.hsn_id && String(it.hsn_id) !== hid; }).length;
        P.confirm('Put ' + ids.length + ' item(s) / seed(s) in HSN ' + h.hsn_code + '?',
            h.description + ', GST ' + rateText(h.gst_rate) + '.' + (moving ? ' ' + moving + ' of them move from another HSN.' : ''), 'Set HSN')
            .then(function () { assign(hid, ids); });
    });

    $('#btnRemove').on('click', function () {
        var ids = Object.keys(sel);
        P.confirm('Take ' + ids.length + ' item(s) / seed(s) out of their HSN?', 'They will have no HSN and no GST rate until you set one again.', 'Remove HSN')
            .then(function () { assign(0, ids); });
    });

    // One row: pick an HSN from a list
    $('#itemBody').on('click', '.js-change', function () {
        var id = $(this).closest('tr').data('id');
        var it = items.filter(function (x) { return x.item_id === id; })[0];
        var opts = { '': 'No HSN' };
        hsn.filter(function (h) { return h.status === 'Active' || h.hsn_id === it.hsn_id; }).forEach(function (h) { opts[h.hsn_id] = hsnLabel(h); });
        Swal.fire({
            title: 'HSN for ' + it.name,
            input: 'select',
            inputOptions: opts,
            inputValue: it.hsn_id ? String(it.hsn_id) : '',
            showCancelButton: true,
            confirmButtonText: 'Save'
        }).then(function (r) {
            if (!r.isConfirmed || String(r.value) === String(it.hsn_id || '')) { return; }
            assign(r.value || 0, [id]);
        });
    });

    $('#btnExportItems').on('click', function () {
        P.csv('Items_and_seeds_HSN', [['Item / seed', 'Type', 'Category', 'HSN code', 'HSN description', 'GST %']].concat(filteredItems().map(function (i) {
            var h = hsnById[i.hsn_id];
            return [i.name, i.type, i.category, h ? h.hsn_code : '', h ? h.description : '', h ? h.gst_rate : ''];
        })));
    });

    /* ---------- our GST details ---------- */

    $('#btnCompany').on('click', function () {
        $('#cGstin').val(company.gstin || '').trigger('input');
        $('#cState').val(company.state_code || '');
        $('#companyModal').modal('show');
    });
    $('#cGstin').on('input', function () {
        var g = this.value.toUpperCase().replace(/\s/g, '');
        this.value = g;
        var hint = 'The state is taken from the first two digits.';
        if (g.length === 15) {
            if (/^\d{2}[A-Z]{5}\d{4}[A-Z][A-Z0-9]Z[A-Z0-9]$/.test(g) && states[g.substr(0, 2)]) {
                $('#cState').val(g.substr(0, 2));
                hint = 'State: ' + states[g.substr(0, 2)];
            } else {
                hint = 'This GSTIN does not look right.';
            }
        }
        $('#cState').prop('disabled', g.length === 15 && hint.indexOf('State:') === 0);
        $('#cGstinHint').text(hint).toggleClass('text-danger', hint.indexOf('not') !== -1);
    });
    $('#companyForm').on('submit', function (e) {
        e.preventDefault();
        var $b = $('#btnSaveCompany').prop('disabled', true);
        P.post(AJAX, { action: 'save_company', company_gstin: $('#cGstin').val(), company_state_code: $('#cState').val() }).then(function (res) {
            $('#companyModal').modal('hide');
            P.toast('success', res.message);
            load();
        }, function (msg) { P.error(msg); }).always(function () { $b.prop('disabled', false); });
    });

    function render() {
        renderTiles();
        renderHsn();
        renderItems();
    }

    load();
})(jQuery, window.Proc);
