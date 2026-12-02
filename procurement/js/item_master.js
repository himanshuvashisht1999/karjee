/* Procurement > Item master */
(function ($, P) {
    'use strict';

    var AJAX = 'ajax/item_ajax.php';
    var items = [];
    var lk = { categories: [], uoms: [] };

    function isLow(i) { return i.min_stock > 0 && i.stock < i.min_stock; }

    function uomOptions(selected, allowEmpty) {
        var html = allowEmpty ? '<option value="">Same as Base UOM</option>' : '<option value="">Select</option>';
        var found = !selected;
        lk.uoms.forEach(function (u) {
            if (u.code.toUpperCase() === String(selected || '').toUpperCase()) { found = true; }
            html += '<option value="' + P.esc(u.code) + '">' + P.esc(u.code + ' - ' + u.name) + '</option>';
        });
        if (!found) { html += '<option value="' + P.esc(selected) + '">' + P.esc(selected) + ' (not in use)</option>'; }
        return html;
    }

    function loadLookups() {
        return P.post(AJAX, { action: 'lookups' }).then(function (res) {
            lk = res.data;
            $('#btnSeedLink').toggle(!lk.sync_on);
            fillHsn(0);
            var catOpts = '<option value="">Select</option>' + lk.categories.map(function (c) {
                return '<option value="' + P.esc(c.id) + '">' + P.esc(c.name) + '</option>';
            }).join('');
            $('#iCat').html(catOpts);
            $('#fCat').html('<option value="">All categories</option>' + lk.categories.map(function (c) {
                return '<option value="' + P.esc(c.id) + '">' + P.esc(c.name) + '</option>';
            }).join(''));
        });
    }

    function load() {
        P.post(AJAX, { action: 'list' }).then(function (res) {
            items = res.data || [];
            var active = items.filter(function (i) { return i.status === 'Active'; });
            $('#tActive').text(active.length);
            $('#tInStock').text(active.filter(function (i) { return i.stock > 0; }).length);
            $('#tLow').text(active.filter(isLow).length);
            $('#tNoHsn').text(items.length - active.length);
            render();
        }, function (msg) {
            $('#listBody').html('<tr><td colspan="8" class="proc-empty text-danger">' + P.esc(msg) + '</td></tr>');
        });
    }

    function filtered() {
        var q = $('#fSearch').val().toLowerCase().trim(), c = $('#fCat').val(), st = $('#fStock').val(), s = $('#fStatus').val();
        return items.filter(function (i) {
            if (s && i.status !== s) { return false; }
            if (c && i.category_id !== c) { return false; }
            if (st === 'in' && !(i.stock > 0)) { return false; }
            if (st === 'none' && i.stock > 0) { return false; }
            if (st === 'low' && !isLow(i)) { return false; }
            return !q || (i.name + ' ' + i.sku + ' ' + i.hsn).toLowerCase().indexOf(q) !== -1;
        });
    }

    function render() {
        var list = filtered();
        $('#fCount').html(P.showing(list.length, items.length, 'items'));
        if (!list.length) {
            $('#listBody').html('<tr><td colspan="8" class="proc-empty">No items match your filters.</td></tr>');
            return;
        }
        // Draw at most 500 rows at a time to keep the page quick
        $('#listBody').html(list.slice(0, 500).map(function (i) {
            var on = i.status === 'Active';
            var stock = i.stock > 0 || i.min_stock > 0
                ? '<span class="' + (isLow(i) ? 'text-danger font-weight-bold' : '') + '">' + P.qty(i.stock) + '</span>'
                : P.dash;
            // Unit chips like the old item master: stock / buy / sale unit and the factor, plus tracking controls
            var chips = '<span class="u-chip" title="Stock is counted in">Base: ' + P.esc(i.base_uom || '—') + '</span>' +
                '<span class="u-chip buy" title="Bought from the vendor in">Pur: ' + P.esc(i.purchase_uom || i.base_uom || '—') + '</span>' +
                '<span class="u-chip sale" title="Sold / issued in">Sale: ' + P.esc(i.sale_uom || i.base_uom || '—') + '</span>' +
                '<span class="u-factor" title="1 Purchase UOM = this many Base UOM">Factor: ' + P.qty(i.conversion || 1) + '</span>' +
                (i.batch ? '<span class="u-chip ctl" title="Batch / lot no. is written when goods come">Batch</span>' : '') +
                (i.expiry ? '<span class="u-chip ctl" title="Expiry date is written when goods come">Expiry</span>' : '') +
                (i.serial ? '<span class="u-chip ctl" title="Each piece has a serial no.">Serial</span>' : '');
            var photo = i.photo ? '<img class="it-photo" src="' + P.esc(i.photo) + '" alt="" loading="lazy">' : '<div class="it-photo-ph"><i class="fa fa-cube"></i></div>';
            return '<tr data-id="' + i.item_id + '">' +
                '<td>' + photo + '</td>' +
                '<td class="name"><div class="it-name">' + P.esc(i.name) + '</div>' +
                '<div class="it-cat">' + (P.esc(i.category_name) || 'No category') + (i.subcategory_name ? ' &rsaquo; ' + P.esc(i.subcategory_name) : '') +
                (i.sku ? '<span class="sku">' + P.esc(i.sku) + '</span>' : '') +
                (i.hsn_id ? '<span class="sku" title="HSN · GST">HSN ' + P.esc(i.hsn) + ' · ' + P.qty(i.gst) + ' %</span>' : '') + '</div>' +
                '</td>' +
                '<td class="unit-cell"><div class="u-chips">' + chips + '</div>' + (i.pack_text ? '<div class="pack-text">' + P.esc(i.pack_text) + '</div>' : '<div class="pack-text muted">No pack sizes</div>') + '</td>' +
                '<td class="num">' + (i.purchase_price ? P.money(i.purchase_price) : P.dash) + '</td>' +
                '<td class="num">' + (i.min_stock ? P.qty(i.min_stock) : P.dash) + '</td>' +
                '<td class="num">' + stock + '</td>' +
                '<td>' + P.badge(i.status) + '</td>' +
                '<td class="row-actions">' +
                '<button type="button" class="btn btn-light btn-icon js-edit">Edit</button> ' +
                '<button type="button" class="btn btn-light btn-icon js-toggle">' + (on ? 'Stop using' : 'Use again') + '</button>' +
                '</td></tr>';
        }).join('') + (list.length > 500 ? '<tr><td colspan="8" class="proc-empty">Only the first 500 are shown. Use search or filters to find an item.</td></tr>' : ''));
    }

    $('#fSearch').on('input', render);
    $('#fCat, #fStock, #fStatus').on('change', render);

    /* ---------- form ---------- */

    function fillSubs(catId, selected) {
        var c = lk.categories.filter(function (x) { return x.id === catId; })[0];
        var html = '<option value="0">None</option>';
        var found = !selected;
        (c ? c.subs : []).forEach(function (s) {
            if (s.id === selected) { found = true; }
            html += '<option value="' + s.id + '">' + P.esc(s.name) + '</option>';
        });
        if (!found) { html += '<option value="' + selected + '">(inactive sub-category)</option>'; }
        $('#iSub').html(html).val(String(selected || 0));
    }

    function convHint() {
        var b = $('#iBase').val(), p = $('#iPurchase').val() || b;
        var same = !p || p === b;
        $('#iConv').prop('readonly', same);
        if (same) { $('#iConv').val(1); }
        $('#iConvHint').text(b && p && !same ? '1 ' + p + ' = ' + ($('#iConv').val() || '?') + ' ' + b : 'Same as Base UOM, keep 1');
    }

    function packRow(u) {
        u = u || { id: 0, unit: '', size: '', pack_qty: 1, purchase_price: 0, mrp: 0, status: 'Active' };
        var $tr = $('<tr>' +
            '<td><input type="hidden" name="u_id[]" value="' + u.id + '"><select class="form-control form-control-sm" name="u_unit[]">' + uomOptions(u.unit, false) + '</select></td>' +
            '<td><input type="text" class="form-control form-control-sm" name="u_size[]" maxlength="50" value="' + P.esc(u.size) + '" placeholder="e.g. 10 g"></td>' +
            '<td><input type="number" class="form-control form-control-sm text-right" name="u_pack_qty[]" min="0" step="any" value="' + u.pack_qty + '"></td>' +
            '<td><input type="number" class="form-control form-control-sm text-right" name="u_price[]" min="0" step="0.01" value="' + u.purchase_price + '"></td>' +
            '<td><input type="number" class="form-control form-control-sm text-right" name="u_mrp[]" min="0" step="0.01" value="' + u.mrp + '"></td>' +
            '<td><select class="form-control form-control-sm" name="u_status[]"><option>Active</option><option>Inactive</option></select></td>' +
            '<td><button type="button" class="btn btn-outline-danger btn-icon js-del-pack" title="Remove"><i class="fa fa-times"></i></button></td>' +
            '</tr>');
        $tr.find('select[name="u_unit[]"]').val(u.unit);
        $tr.find('select[name="u_status[]"]').val(u.status);
        $('#packBody').append($tr);
    }

    /** Small preview of the item photo in the form. */
    function showPhoto(src) {
        $('#iPhotoPrev').html(src ? '<img src="' + P.esc(src) + '" alt="">' : '<div class="ph"><i class="fa fa-picture-o"></i></div>');
    }

    function openForm(it) {
        $('#itemForm')[0].reset();
        $('#packBody').empty();
        $('#iBase').html(uomOptions(it ? it.base_uom : '', false));
        $('#iPurchase').html(uomOptions(it ? it.purchase_uom : '', true));
        $('#iSale').html(uomOptions(it ? it.sale_uom : '', true));
        $('#iSale').val(it && it.sale_uom && it.sale_uom !== it.base_uom ? it.sale_uom : '');
        $('#iBatch').prop('checked', !!(it && it.batch));
        $('#iExpiry').prop('checked', !!(it && it.expiry));
        $('#iSerial').prop('checked', !!(it && it.serial));
        $('#iPhoto').val('');
        $('#iRemovePhoto').prop('checked', false);
        $('#iRemoveWrap').toggle(!!(it && it.photo));
        showPhoto(it && it.photo ? it.photo : '');
        $('#iId').val(it ? it.item_id : 0);
        if (it) {
            if (it.category_id && !$('#iCat option').filter(function () { return this.value === it.category_id; }).length) {
                $('#iCat').append($('<option>').val(it.category_id).text(it.category_id + ' (not in use)'));
            }
            $('#iName').val(it.name);
            $('#iSku').val(it.sku);
            $('#iHsn').val(it.hsn);
            fillHsn(it.hsn_id || 0);
            $('#iCat').val(it.category_id);
            fillSubs(it.category_id, it.subcategory_id);
            var gstOpt = function () { return $('#iGst option').filter(function () { return Number(this.value) === it.gst; }); };
            if (!gstOpt().length) { $('#iGst').append($('<option>').val(it.gst).text(it.gst)); }
            gstOpt().prop('selected', true);
            $('#iBase').val(it.base_uom);
            $('#iPurchase').val(it.purchase_uom === it.base_uom ? '' : it.purchase_uom);
            $('#iConv').val(it.conversion || 1);
            $('#iMin').val(it.min_stock);
            $('#iPrice').val(it.purchase_price);
            $('#iMrp').val(it.mrp);
            $('#iDesc').val(it.description);
            it.units.forEach(packRow);
        } else {
            fillSubs('', 0);
            fillHsn(0);
        }
        convHint();
        $('#itemModalTitle').text(it ? 'Edit Purchase Item (#' + it.item_id + ')' : 'Add New Purchase Item');
        // Seed items: name, category and sub-category are kept in Seed Master
        var locked = !!(it && it.seed_locked);
        $('#iName').prop('readonly', locked);
        $('#iCat, #iSub').prop('disabled', locked);
        $('#iSeedNote').toggle(locked);
        $('#itemModal').modal('show');
    }

    /** HSN dropdown from the HSN Master (an HSN not in use shows only when the item already has it). */
    function fillHsn(selId) {
        var list = (lk.hsn || []).filter(function (h) { return h.active || h.id === selId; });
        $('#iHsnId').html('<option value="0">No HSN</option>' + list.map(function (h) {
            return '<option value="' + h.id + '">' + P.esc(h.code + ' · ' + h.desc + ' · GST ' + P.qty(h.rate) + ' %' + (h.active ? '' : ' (not in use)')) + '</option>';
        }).join('')).val(String(selId || 0));
        showGst();
    }
    function showGst() {
        var id = Number($('#iHsnId').val()) || 0;
        var h = (lk.hsn || []).filter(function (x) { return x.id === id; })[0];
        $('#iGstShow').val(h ? P.qty(h.rate) + ' %' : '\u2014');
    }
    $('#iHsnId').on('change', showGst);
    $('#lnkHsn').on('click', function (e) { e.preventDefault(); window.open('hsn_master.php?k=' + encodeURIComponent(P.key()), '_blank'); });

    $('#btnAdd').on('click', function () { openForm(null); });

    $('#listBody').on('click', '.js-edit', function () {
        P.post(AJAX, { action: 'get', item_id: $(this).closest('tr').data('id') })
            .then(function (res) { openForm(res.data); }, function (msg) { P.error(msg, 'Error'); });
    });

    $('#iCat').on('change', function () {
        var c = lk.categories.filter(function (x) { return x.id === $('#iCat').val(); })[0];
        fillSubs($(this).val(), 0);
        if (c && c.hsn && !$('#iHsn').val()) { $('#iHsn').val(c.hsn); }
        // New item: start with the category's HSN when it is in the HSN Master
        if (c && c.hsn && Number($('#iHsnId').val()) === 0) {
            var h = (lk.hsn || []).filter(function (x) { return x.active && x.code === c.hsn; })[0];
            if (h) { $('#iHsnId').val(String(h.id)); showGst(); }
        }
    });
    $('#iBase, #iPurchase').on('change', convHint);
    $('#iConv').on('input', convHint);
    $('#iHsn').on('input', function () { this.value = this.value.replace(/\D/g, ''); });
    $('#btnAddPack').on('click', function () { packRow(null); });

    $('#iPhoto').on('change', function () {
        var f = this.files && this.files[0];
        if (!f) { return; }
        if (f.size > 3 * 1024 * 1024) { P.error('The photo is too big. Please use a picture under 3 MB.'); this.value = ''; return; }
        var r = new FileReader();
        r.onload = function (e) { showPhoto(e.target.result); };
        r.readAsDataURL(f);
        $('#iRemovePhoto').prop('checked', false);
    });

    /** Ask for a name, save it on the Categories side, then pick it in the form. */
    function quickAdd(kind) {
        var catId = $('#iCat').val();
        if (kind === 'sub' && !catId) { P.error('Choose the category first.', 'No category'); return; }
        var catName = $('#iCat option:selected').text();
        Swal.fire({
            title: kind === 'cat' ? 'Add New Category' : 'Add New SubCategory in ' + catName,
            input: 'text', inputPlaceholder: kind === 'cat' ? 'e.g. Fertilizers' : 'e.g. Water soluble',
            showCancelButton: true, confirmButtonText: 'Add',
            inputValidator: function (v) { return String(v || '').trim() ? undefined : 'Please enter a name.'; }
        }).then(function (r) {
            if (!r.isConfirmed) { return; }
            var data = kind === 'cat' ? { action: 'save_category', name: r.value } : { action: 'save_subcategory', category_id: catId, name: r.value };
            P.post('ajax/category_ajax.php', data).then(function (res) {
                P.toast('success', res.message);
                loadLookups().then(function () {
                    if (kind === 'cat') {
                        $('#iCat').val(res.data.category_id);
                        fillSubs(res.data.category_id, 0);
                    } else {
                        $('#iCat').val(catId);
                        fillSubs(catId, Number(res.data.subcategory_id));
                    }
                });
            }, function (msg) { P.error(msg); });
        });
    }
    $('#btnAddCat').on('click', function () { quickAdd('cat'); });
    $('#btnAddSub').on('click', function () { quickAdd('sub'); });
    $('#packBody').on('click', '.js-del-pack', function () { $(this).closest('tr').remove(); });

    $('#itemForm').on('submit', function (e) {
        e.preventDefault();
        var $b = $('#btnSave').prop('disabled', true);
        // Sent as form data so the photo file goes with it
        var fd = new FormData(this);
        fd.append('action', 'save');
        $.ajax({ url: AJAX, method: 'POST', data: fd, processData: false, contentType: false, dataType: 'json' })
            .then(function (res) {
                if (!res || res.status !== 'success') { P.error(res && res.message ? res.message : 'Something went wrong.'); return; }
                $('#itemModal').modal('hide');
                P.toast('success', res.message);
                load();
            }, function (xhr) {
                P.error((xhr.responseJSON && xhr.responseJSON.message) || 'Could not reach the server. Please try again.');
            }).always(function () { $b.prop('disabled', false); });
    });

    $('#listBody').on('click', '.js-toggle', function () {
        var id = $(this).closest('tr').data('id');
        var it = items.filter(function (x) { return x.item_id === id; })[0];
        var off = it.status === 'Active';
        P.confirm((off ? 'Stop using ' : 'Use again: ') + it.name + '?',
            off ? 'You will not be able to pick this item on a new order. Stock and old orders stay as they are.' : '', off ? 'Stop using' : 'Use again')
            .then(function () {
                P.post(AJAX, { action: 'toggle_status', item_id: id }).then(function (res) {
                    P.toast('success', res.message);
                    load();
                }, function (msg) { P.error(msg, 'Error'); });
            });
    });

    $('#btnExport').on('click', function () {
        P.csv('Items', [['SKU / Item Code', 'Item / Product Name', 'Category', 'Sub Category', 'Base UOM', 'Purchase UOM', 'Conversion Factor', 'Sale UOM', 'Packaging Variants', 'Batch Control', 'Expiry Control', 'Serial Control', 'Purchase Price', 'Minimum Stock Level', 'Stock available', 'Status']]
            .concat(filtered().map(function (i) {
                return [i.sku, i.name, i.category_name, i.subcategory_name, i.base_uom, i.purchase_uom, i.conversion, i.sale_uom, i.pack_text,
                    i.batch ? 'Yes' : 'No', i.expiry ? 'Yes' : 'No', i.serial ? 'Yes' : 'No',
                    i.purchase_price, i.min_stock, i.stock, P.STATUS_TEXT[i.status] || i.status];
            })));
    });

    loadLookups().then(load, function (msg) { P.error(msg, 'Error'); });
})(jQuery, window.Proc);
