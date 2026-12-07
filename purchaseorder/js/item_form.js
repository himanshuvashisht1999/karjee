/*
 * Shared "Add / Edit Item" form (partials/item_form_modal.php), Tally style.
 * Pages may define window.onItemSaved = function (res) { ... } to reload their own lists.
 * Global names (openNewItemModal, editItem, saveNewItem, refreshCats, ...) are kept because
 * list rows and buttons call them.
 *
 * Category type: in a SEED category every item is a pack of one seed (Seed Master). The form then
 * shows the seed picker (existing seed of the chosen crop, or "+ New seed" made in the same save).
 */
var ITF = {
    units: {},          // code -> { code, name, type, decimals }
    loaded: false,
    catTypes: {},       // CategoryID -> SEED / ITEM
    seeds: {},          // SeedID -> row of the seed picker list
    vendorsLoaded: false,
    editSeedId: 0,      // seed of the item being edited (0 = none)
    editItemName: '',
    // 1 <alt> = X <base>
    standard: {
        'KG|GM': 1000, 'GM|KG': 0.001, 'GM|MG': 1000, 'KG|MG': 1000000,
        'QTL|KG': 100, 'MT|KG': 1000, 'MT|QTL': 10,
        'LTR|ML': 1000, 'ML|LTR': 0.001, 'CBM|LTR': 1000,
        'DOZEN|NOS': 12, 'DOZEN|PCS': 12, 'PAIR|NOS': 2, 'PAIR|PCS': 2,
        'MTR|CM': 100, 'MTR|MM': 1000, 'CM|MM': 10, 'FT|INCH': 12
    }
};

function itfEsc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

function itfUnitName(code) {
    if (!code) return '';
    var u = ITF.units[code];
    return u ? u.name + ' (' + code + ')' : code;
}

function itfUnitShort(code) {
    return code || 'base unit';
}

/* ---------- units ---------- */
function loadUomOptions(callback) {
    $.post('ajax_po.php', { action: 'list_uoms', for_items: 1 }, function (res) {
        ITF.units = {};
        var opts = '<option value="">Select unit</option>';
        (res && res.units ? res.units : []).forEach(function (u) {
            ITF.units[u.code] = u;
            opts += '<option value="' + itfEsc(u.code) + '">' + itfEsc(u.name) + ' (' + itfEsc(u.code) + ')</option>';
        });
        var base = $('#pBaseUom').val(), alt = $('#pAltUom').val();
        $('#pBaseUom').html(opts).val(base);
        $('#pAltUom').html(opts.replace('<option value="">Select unit</option>', '<option value="">None</option>')).val(alt);
        ITF.loaded = true;
        if (typeof callback === 'function') callback();
    }, 'json');
}

// a unit saved on an item but not in the list (e.g. switched off in UOM Master) is still shown
function itfEnsureUnitOption(selectId, code) {
    if (!code) return;
    var sel = $(selectId);
    if (sel.find('option[value="' + code.replace(/"/g, '') + '"]').length === 0) {
        sel.append('<option value="' + itfEsc(code) + '">' + itfEsc(code) + '</option>');
    }
}

function itfSyncUnits(fromUser) {
    var base = $('#pBaseUom').val();
    var alt = $('#pAltUom').val();
    var msg = '';
    $('.itf-base-label').text(base ? base : 'base unit');
    $('#itfBaseName').text(base || 'base unit');
    $('#itfAltName').text(alt || '');

    if (alt && base && alt !== base) {
        $('#itfConvBox').removeClass('d-none');
        var f = parseFloat($('#pConversionFactor').val());
        var std = ITF.standard[alt + '|' + base];
        if (fromUser && std && (!(f > 0) || f === 1)) {
            $('#pConversionFactor').val(std);
            f = std;
        }
        if (!(f > 0) || f === 1) {
            msg = '<span class="itf-warn">Enter how many ' + itfEsc(base) + ' are in 1 ' + itfEsc(alt) + '. If 1 ' + itfEsc(alt) + ' is the same as 1 ' + itfEsc(base) + ', choose "None" as alternate unit.</span>';
        } else {
            msg = 'Orders can be made in ' + itfEsc(alt) + ' or ' + itfEsc(base) + '. Receiving 1 ' + itfEsc(alt) + ' adds ' + f + ' ' + itfEsc(base) + ' to stock.';
        }
    } else {
        $('#itfConvBox').addClass('d-none');
        if (alt && base && alt === base) {
            msg = '<span class="itf-warn">The alternate unit is the same as the base unit. Choose "None".</span>';
        } else if (base) {
            msg = 'Orders and stock are both in ' + itfEsc(base) + '.';
        }
    }
    $('#itfUnitMsg').html(msg);
}

/* ---------- GST ---------- */
function itfSyncGst() {
    var tax = $('#pGstTaxability').val();
    var rateBox = $('#pGstRate');
    if (tax === 'Taxable') {
        rateBox.prop('disabled', false);
        $('#itfHsnStar').removeClass('d-none');
        var r = parseFloat(rateBox.val()) || 0;
        if (r > 0) {
            var half = Math.round(r / 2 * 1000) / 1000;
            $('#itfGstSplit').html('Same state: CGST ' + half + '% + SGST ' + half + '%<br>Other state: IGST ' + r + '%');
        } else {
            $('#itfGstSplit').html('<span class="itf-warn">Enter the GST rate.</span>');
        }
    } else {
        rateBox.val('').prop('disabled', true);
        $('#itfHsnStar').addClass('d-none');
        $('#itfGstSplit').html(tax ? 'No GST on this item.' : '<span class="itf-warn">Choose Taxable, Exempt or Nil Rated.</span>');
    }
}

/* ---------- opening stock ---------- */
function itfAddOpeningRow(data) {
    var rowId = 'op_' + Date.now() + Math.floor(Math.random() * 1000);
    var html = '<tr id="' + rowId + '">' +
        '<td><select class="form-select form-select-sm itf-op-loc" name="op_location[]">' + $('#itfLocOptions').html() + '</select></td>' +
        '<td><input type="number" step="any" min="0" class="form-control form-control-sm itf-op-qty" name="op_qty[]" oninput="itfCalcOpening()"></td>' +
        '<td><input type="number" step="any" min="0" class="form-control form-control-sm itf-op-rate" name="op_rate[]" oninput="itfCalcOpening()"></td>' +
        '<td class="text-end itf-op-value">0.00</td>' +
        '<td class="text-center"><button type="button" class="btn btn-link btn-sm text-danger p-0" title="Remove (sets this location\'s opening stock to 0)" onclick="$(\'#' + rowId + '\').remove(); itfCalcOpening();"><i class="fas fa-times"></i></button></td>' +
        '</tr>';
    $('#itfOpeningRows').append(html);
    if (data) {
        var row = $('#' + rowId);
        var locSel = row.find('.itf-op-loc');
        if (locSel.find('option[value="' + parseInt(data.location_id, 10) + '"]').length === 0) {
            locSel.append('<option value="' + parseInt(data.location_id, 10) + '">' + itfEsc(data.location_name || ('Location #' + data.location_id)) + '</option>');
        }
        locSel.val(String(parseInt(data.location_id, 10)));
        row.find('.itf-op-qty').val(parseFloat(data.quantity) || 0);
        row.find('.itf-op-rate').val(parseFloat(data.rate) || 0);
    }
    itfCalcOpening();
}

function itfCalcOpening() {
    $('#itfOpeningRows tr').each(function () {
        var q = parseFloat($(this).find('.itf-op-qty').val()) || 0;
        var r = parseFloat($(this).find('.itf-op-rate').val()) || 0;
        $(this).find('.itf-op-value').text((q * r).toFixed(2));
    });
}

/* ---------- open / edit / save ---------- */
function itfShowModal() {
    var el = document.getElementById('newItemModal');
    (bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el)).show();
}

function itfReset() {
    $('#newItemForm')[0].reset();
    $('#edit_item_id').val('');
    $('#pItemName').removeClass('is-invalid is-valid');
    $('#itemNameCheckMsg').html('');
    $('#newItemSubCat').html('<option value="">Select category first</option>');
    $('#pBaseUom').val('');
    $('#pAltUom').val('');
    $('#pConversionFactor').val('');
    $('#itfOpeningRows').empty();
    $('#itfSaveBtn').prop('disabled', false);
    ITF.editSeedId = 0;
    ITF.editItemName = '';
    ITF.seeds = {};
    $('#pSeedMode').val('');
    $('#pSeedId').val('');
    $('#pSeedPick').html('<option value="">Choose the crop first</option>');
    $('#itfSeedCard').addClass('d-none').empty();
    $('#itfNewSeed').addClass('d-none');
    $('#pPackWeight').val('');
    $('#pMainPack').prop('checked', false);
    itfApplyCatType(false);
    itfSyncUnits(false);
    itfSyncGst();
}

function openNewItemModal() {
    itfReset();
    $('#modalTitle').text('Add item');
    var go = function () { itfSyncUnits(false); itfShowModal(); };
    if (!ITF.loaded) loadUomOptions(go); else go();
}

/* ---------- category type + seed of the pack ---------- */
function itfCatType(catId) {
    var id = (catId === undefined) ? $('#newItemCat').val() : catId;
    if (!id) return '';
    var t = ITF.catTypes[id];
    if (!t) t = $('#newItemCat option[value="' + String(id).replace(/"/g, '') + '"]').attr('data-type') || '';
    return t;
}

// show / hide the seed parts for the chosen category; fromUser = the user just chose it
function itfApplyCatType(fromUser) {
    var type = itfCatType();
    var isSeed = (type === 'SEED');
    var badge = $('#itfCatType');
    if (type) {
        badge.removeClass('d-none seed item').addClass(isSeed ? 'seed' : 'item').text(isSeed ? 'Seed category' : 'Item category');
        $('#itfCatTypeChange').removeClass('d-none');
    } else {
        badge.addClass('d-none');
        $('#itfCatTypeChange').addClass('d-none');
    }
    $('#itfSeedBlock').toggleClass('d-none', !isSeed);
    $('.itf-seed-only').toggleClass('d-none', !isSeed);
    $('#itfSubStar').toggleClass('d-none', !isSeed);
    $('#itfNameStar').toggleClass('d-none', isSeed);
    $('#itfPackQtyLabel').html(isSeed ? 'Seeds per packet' : 'Contents per pack <span class="itf-note">(for information only)</span>');
    if (!isSeed) {
        $('#pSeedMode').val('');
        $('#pSeedId').val('');
        $('#pItemName').attr('placeholder', 'e.g. Fertilizer XYZ - 25 kg');
    }
    // a new seed pack: packets, no GST on seeds (HSN 1209), batch + expiry kept
    if (isSeed && fromUser && !$('#edit_item_id').val()) {
        if (!$('#pBaseUom').val() && ITF.units['PKT']) {
            $('#pBaseUom').val('PKT');
            $('#pAltUom').val('');
            $('#pConversionFactor').val('');
        }
        if (!$('#pGstTaxability').val()) $('#pGstTaxability').val('Exempt');
        if (!$('#pHsn').val()) $('#pHsn').val('1209');
        $('#pBatchRequired').prop('checked', true);
        $('#pExpiryRequired').prop('checked', true);
        itfSyncUnits(false);
        itfSyncGst();
    }
    itfNamePreview();
}

function itfSeedLabel(s) {
    var bits = [s.VarietyofSeed, s.TypeOfSeed, s.BrandName].filter(function (b) { return b && String(b).trim() !== ''; });
    var packs = parseInt(s.packs, 10) || 0;
    return s.SeedName + (bits.length ? ' - ' + bits.join(' / ') : '') + ' (' + packs + (packs === 1 ? ' pack' : ' packs') + ')' +
        (String(s.Status).toLowerCase() === 'inactive' ? ' [Inactive]' : '');
}

// seeds of the chosen category + crop into the picker; selectId = seed to select (edit)
function itfLoadSeeds(selectId, done) {
    var cat = $('#newItemCat').val(), sub = $('#newItemSubCat').val();
    var pick = $('#pSeedPick');
    ITF.seeds = {};
    if (itfCatType() !== 'SEED' || !cat || !sub) {
        pick.html('<option value="">Choose the crop first</option>');
        itfSeedPicked();
        if (typeof done === 'function') done();
        return;
    }
    pick.html('<option value="">Loading seeds...</option>');
    $.post('ajax_po.php', { action: 'list_seeds', category_id: cat, subcategory_id: sub }, function (res) {
        var opts = '<option value="">Select seed</option>';
        (res && res.seeds ? res.seeds : []).forEach(function (s) {
            ITF.seeds[s.SeedID] = s;
            opts += '<option value="' + parseInt(s.SeedID, 10) + '">' + itfEsc(itfSeedLabel(s)) + '</option>';
        });
        opts += '<option value="__new">+ New seed (not in the list)</option>';
        pick.html(opts);
        if (selectId && pick.find('option[value="' + parseInt(selectId, 10) + '"]').length === 0) {
            // linked to a seed of another crop (old data): still show it
            pick.find('option[value="__new"]').before('<option value="' + parseInt(selectId, 10) + '">Seed #' + parseInt(selectId, 10) + ' (other crop)</option>');
        }
        pick.val(selectId ? String(selectId) : '');
        itfSeedPicked();
        if (typeof done === 'function') done();
    }, 'json');
}

function itfSeedPicked() {
    var v = $('#pSeedPick').val();
    var card = $('#itfSeedCard');
    $('#itfNewSeed').toggleClass('d-none', v !== '__new');
    if (v === '__new') {
        $('#pSeedMode').val('new');
        $('#pSeedId').val('');
        card.addClass('d-none').empty();
        if (!ITF.vendorsLoaded) {
            $.post('ajax_po.php', { action: 'list_seed_vendors' }, function (res) {
                var cur = $('#nsVendor').val();
                $('#nsVendor').html(res.options).val(cur || '');
                ITF.vendorsLoaded = true;
            }, 'json');
        }
        // a new seed made from an existing item that had none: start from the item name
        if (!$('#nsSeedName').val() && ITF.editItemName && !ITF.editSeedId) $('#nsSeedName').val(ITF.editItemName);
        if (!$('#edit_item_id').val()) $('#pMainPack').prop('checked', true);
        $('#itfSeedHint').text('The new seed and this pack are saved together. Later changes to the seed are made in Seed Master.');
    } else if (v) {
        $('#pSeedMode').val('existing');
        $('#pSeedId').val(v);
        card.removeClass('d-none').html('<span class="itf-note">Loading seed...</span>');
        $.post('ajax_po.php', { action: 'get_seed', seed_id: v }, function (res) {
            if (!res || res.status !== 'success') { card.html('<span class="itf-warn">' + itfEsc((res && res.message) || 'Seed could not be loaded.') + '</span>'); return; }
            var s = res.seed, packs = res.packs || [];
            var editId = parseInt($('#edit_item_id').val(), 10) || 0;
            var others = packs.filter(function (p) { return parseInt(p.item_id, 10) !== editId; });
            var row = function (l, val) { return (val !== null && val !== undefined && String(val).trim() !== '') ? '<span class="me-3"><span class="lbl">' + l + ':</span> ' + itfEsc(val) + '</span>' : ''; };
            var html = '<div class="fw-bold mb-1"><i class="fas fa-seedling text-success me-1"></i>' + itfEsc(s.SeedName) + ' <span class="itf-note">(' + itfEsc(s.sku || ('seed #' + s.SeedID)) + ')</span>' +
                (String(s.Status).toLowerCase() === 'inactive' ? ' <span class="badge bg-secondary">Inactive in Seed Master</span>' : '') + '</div>' +
                '<div>' + row('Crop', s.crop) + row('Variety', s.VarietyofSeed) + row('Type', s.TypeOfSeed) + row('Brand', s.BrandName) +
                row('Company', s.CompanyName) + row('Vendor', s.vendor) + row('Growing days', s.growingdays || '') + '</div>' +
                '<div class="itf-note mt-1">Demand uses: ' + (s.CountPerPackate ? itfEsc(s.CountPerPackate) + ' seeds' : 'seeds per packet not set') +
                (s.WeightPerPacket ? ', ' + itfEsc(s.WeightPerPacket) + ' g' : '') + ' per packet (from the main pack).</div>';
            html += '<div class="mt-1"><span class="lbl">Other packs of this seed:</span> ' + (others.length ? others.map(function (p) {
                return itfEsc(p.item_name) + (parseInt(p.is_main_pack, 10) === 1 ? ' <span class="badge bg-success-subtle text-success border border-success-subtle">Main pack</span>' : '') +
                    (p.status === 'Inactive' ? ' <span class="badge bg-secondary">Inactive</span>' : '');
            }).join(', ') : 'none') + '</div>';
            card.html(html);
            // the first pack of a seed is its main pack
            if (!editId && others.length === 0) $('#pMainPack').prop('checked', true);
            ITF.seeds[s.SeedID] = $.extend({}, ITF.seeds[s.SeedID] || {}, { SeedName: s.SeedName });
            itfNamePreview();
        }, 'json');
        $('#itfSeedHint').text('Seed details (name, variety, brand, growing days) are edited in Seed Master. Pack details are edited here.');
    } else {
        $('#pSeedMode').val('');
        $('#pSeedId').val('');
        card.addClass('d-none').empty();
        $('#itfSeedHint').text(ITF.editItemName && !ITF.editSeedId && $('#edit_item_id').val()
            ? 'This item is not linked to a seed yet. Choose its seed, or "+ New seed" to make one from it.'
            : 'Seed details (name, variety, brand, growing days) are edited in Seed Master. Pack details are edited here.');
    }
    itfNamePreview();
}

// seed packs: an empty item name becomes "<seed name> - <pack size>"
function itfNamePreview() {
    if (itfCatType() !== 'SEED') return;
    var seedName = '';
    var v = $('#pSeedPick').val();
    if (v === '__new') {
        seedName = $('#nsSeedName').val().trim();
        if (!seedName) {
            var crop = $('#newItemSubCat').val() ? $('#newItemSubCat option:selected').text().trim() : '';
            seedName = (crop + ' ' + $('#nsVariety').val().trim()).trim();
        }
    } else if (v && ITF.seeds[v]) {
        seedName = ITF.seeds[v].SeedName || '';
    }
    var pack = $('#pPackSize').val().trim();
    var w = parseFloat($('#pPackWeight').val());
    if (!pack && w > 0) pack = w + ' g';
    $('#pItemName').attr('placeholder', seedName ? 'Empty = "' + seedName + (pack ? ' - ' + pack : '') + '"' : 'Made from the seed name and pack size if empty');
}

function itfChangeCatType() {
    var catId = $('#newItemCat').val();
    if (!catId) return;
    var cur = itfCatType(catId);
    var name = $('#newItemCat option:selected').text().replace(/ \(Seed\)$/, '');
    Swal.fire({
        title: 'Category type',
        html: '<div class="text-start small">Category <b>' + itfEsc(name) + '</b> is now ' + (cur === 'SEED' ? 'a <b>Seed</b>' : 'an <b>Item</b>') + ' category.<br>' +
            'It can change only when everything in it fits the new type (Seed: all items are seed packs; Item: no seeds and no seed packs).</div>',
        input: 'select',
        inputOptions: { SEED: 'Seed category', ITEM: 'Item category' },
        inputValue: cur || 'ITEM',
        showCancelButton: true,
        confirmButtonText: 'Change'
    }).then(function (r) {
        if (!r.isConfirmed || r.value === cur) return;
        $.post('ajax_po.php', { action: 'set_cat_type', category_id: catId, category_type: r.value }, function (res) {
            if (res.status === 'success') {
                Swal.fire({ icon: 'success', title: 'Saved', text: res.message, timer: 1600, showConfirmButton: false });
                refreshCats(catId);
            } else {
                Swal.fire('Not changed', res.message || 'Error', 'error');
            }
        }, 'json');
    });
}

function editItem(id) {
    $.post('ajax_po.php', { action: 'get_item_details', item_id: id }, function (res) {
        if (!res || res.status !== 'success') {
            Swal.fire('Error', (res && res.message) || 'Item could not be loaded.', 'error');
            return;
        }
        var fill = function () {
            var item = res.data;
            itfReset();
            $('#edit_item_id').val(item.item_id);
            $('#pItemName').val(item.item_name);
            $('#pSku').val(item.sku);
            ITF.editSeedId = parseInt(item.seed_id, 10) || 0;
            ITF.editItemName = item.item_name || '';
            if (item.category_id && item.category_type) ITF.catTypes[item.category_id] = item.category_type;
            $('#newItemCat').val(item.category_id);
            itfApplyCatType(false);
            loadSubCats(item.category_id, item.subcategory_id, function () {
                if (itfCatType() === 'SEED') itfLoadSeeds(ITF.editSeedId || '');
            });
            $('#pPackSize').val(item.unit_size || '');
            $('#pPackQty').val(parseFloat(item.pack_qty) > 0 && parseFloat(item.pack_qty) !== 1 ? parseFloat(item.pack_qty) : '');
            $('#pPackWeight').val(parseFloat(item.pack_weight_g) > 0 ? parseFloat(item.pack_weight_g) : '');
            $('#pMainPack').prop('checked', parseInt(item.is_main_pack, 10) === 1);

            itfEnsureUnitOption('#pBaseUom', item.base_uom);
            $('#pBaseUom').val(item.base_uom || '');
            var alt = (item.purchase_uom && item.purchase_uom !== item.base_uom) ? item.purchase_uom : '';
            itfEnsureUnitOption('#pAltUom', alt);
            $('#pAltUom').val(alt);
            var f = parseFloat(item.conversion_factor) || 1;
            $('#pConversionFactor').val(alt && f !== 1 ? f : '');

            $('#pGstTaxability').val(item.gst_taxability || '');
            $('#pHsn').val(item.hsn_code || '');
            itfSyncGst();
            if (item.gst_taxability === 'Taxable') $('#pGstRate').val(parseFloat(item.tax_percent) || '');

            $('#pPurchasePrice').val(parseFloat(item.purchase_price) || '');
            $('#pMrp').val(parseFloat(item.mrp) || '');
            $('#pMinStock').val(parseFloat(item.min_stock) || '');
            $('#pBatchRequired').prop('checked', parseInt(item.batch_required, 10) === 1);
            $('#pExpiryRequired').prop('checked', parseInt(item.expiry_required, 10) === 1);
            $('#pDesc').val(item.description || '');
            $('#pPhoto').val('');

            (item.opening || []).forEach(function (o) { itfAddOpeningRow(o); });

            itfSyncUnits(false);
            itfSyncGst();
            $('#modalTitle').text('Edit item #' + item.item_id);
            itfShowModal();
        };
        if (!ITF.loaded) loadUomOptions(fill); else fill();
    }, 'json');
}

function itfValidate() {
    var errors = [];
    var isSeed = itfCatType() === 'SEED';
    if (!$('#newItemCat').val()) errors.push('Choose the category.');
    if (isSeed) {
        var mode = $('#pSeedMode').val();
        if (!$('#newItemSubCat').val()) errors.push('Choose the sub category (crop): seed packs need it.');
        else if (mode === 'new') {
            if (!$('#nsVariety').val().trim()) errors.push('Enter the variety of the new seed.');
            if (!$('#nsType').val()) errors.push('Choose the seed type of the new seed.');
        } else if (mode !== 'existing' || !$('#pSeedId').val()) {
            errors.push('Choose the seed of this pack, or "+ New seed".');
        }
        if ($('#pPackWeight').val() !== '' && parseFloat($('#pPackWeight').val()) < 0) errors.push('The packet weight cannot be below 0.');
    } else {
        if (!$('#pItemName').val().trim()) errors.push('Enter the item name.');
        if (ITF.editSeedId > 0 && $('#newItemCat').val()) errors.push('This item is a seed pack, so it can only be in a Seed category.');
    }
    var base = $('#pBaseUom').val(), alt = $('#pAltUom').val();
    if (!base) errors.push('Choose the base unit.');
    if (alt && base) {
        var f = parseFloat($('#pConversionFactor').val());
        if (alt === base) errors.push('The alternate unit is the same as the base unit. Choose "None".');
        else if (!(f > 0) || f === 1) errors.push('Enter how many ' + base + ' are in 1 ' + alt + ' (or choose "None" as alternate unit).');
    }
    var tax = $('#pGstTaxability').val();
    if (!tax) errors.push('Choose GST taxability (Taxable, Exempt or Nil Rated).');
    if (tax === 'Taxable') {
        if (!(parseFloat($('#pGstRate').val()) > 0)) errors.push('Enter the GST rate.');
        if (!$('#pHsn').val().trim()) errors.push('Enter the HSN code (needed for a taxable item).');
    }
    var seen = {};
    $('#itfOpeningRows tr').each(function () {
        var loc = $(this).find('.itf-op-loc').val();
        var q = $(this).find('.itf-op-qty').val();
        if (!loc && q !== '' && parseFloat(q) !== 0) errors.push('Opening stock: choose the location for every row.');
        if (loc) {
            if (seen[loc]) errors.push('Opening stock: each location only once.');
            seen[loc] = true;
            if (q !== '' && parseFloat(q) < 0) errors.push('Opening stock cannot be below 0.');
        }
    });
    return errors.filter(function (e, i, a) { return a.indexOf(e) === i; });
}

function saveNewItem() {
    var errors = itfValidate();
    if (errors.length) {
        Swal.fire({ icon: 'warning', title: 'Please check', html: errors.map(itfEsc).join('<br>') });
        return;
    }
    var form = $('#newItemForm');
    var formData = new FormData(form[0]);
    if ($('#pGstTaxability').val() !== 'Taxable') formData.set('tax_percent', '0');
    var btn = $('#itfSaveBtn').prop('disabled', true);
    $.ajax({
        url: 'ajax_po.php',
        type: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        dataType: 'json',
        success: function (res) {
            btn.prop('disabled', false);
            if (res.status === 'success') {
                Swal.fire({ icon: 'success', title: 'Saved', text: res.message, timer: 1800, showConfirmButton: false });
                var el = document.getElementById('newItemModal');
                var m = bootstrap.Modal.getInstance(el);
                if (m) m.hide();
                if (typeof window.onItemSaved === 'function') window.onItemSaved(res);
            } else {
                Swal.fire('Not saved', res.message || 'Error', 'error');
            }
        },
        error: function () {
            btn.prop('disabled', false);
            Swal.fire('Error', 'Server communication error. Nothing was saved.', 'error');
        }
    });
}

/* ---------- categories ---------- */
function refreshCats(selectedId) {
    $.post('ajax_po.php', { action: 'list_cats' }, function (res) {
        var cur = selectedId || $('#newItemCat').val();
        ITF.catTypes = res.types || {};
        $('#newItemCat').html(res.options);
        if ($('#filterCategory').length) {
            var f = $('#filterCategory').val();
            $('#filterCategory').html('<option value="">All Categories</option>' + $('<div>').append($(res.options).filter('option[value!=""]')).html()).val(f);
        }
        if (cur) {
            $('#newItemCat').val(cur);
            if (selectedId) {
                itfApplyCatType(true);
                loadSubCats(cur, null, function () { itfLoadSeeds(); });
            } else {
                itfApplyCatType(false);
            }
        }
    }, 'json');
}

function loadSubCats(catId, selectSub, done) {
    if (!catId) {
        $('#newItemSubCat').html('<option value="">Select category first</option>');
        if (typeof done === 'function') done();
        return;
    }
    $.post('ajax_po.php', { action: 'list_subcats', cat_id: catId }, function (res) {
        $('#newItemSubCat').html(res.options);
        if (selectSub) $('#newItemSubCat').val(String(selectSub));
        if (typeof done === 'function') done();
    }, 'json');
}

function refreshSubCats() {
    var catId = $('#newItemCat').val();
    if (catId) loadSubCats(catId, $('#newItemSubCat').val());
    else Swal.fire('Note', 'Choose a category first.', 'info');
}

function openAddCatModal() {
    $('#newCatName').val('');
    $('input[name="newCatType"]').prop('checked', false);
    var el = document.getElementById('addCatModal');
    (bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el)).show();
}

function saveQuickCat() {
    var name = $('#newCatName').val().trim();
    var type = $('input[name="newCatType"]:checked').val() || '';
    if (!name) { Swal.fire('Category', 'Enter the category name.', 'warning'); return; }
    if (!type) { Swal.fire('Category', 'Choose the type: Seed or Item.', 'warning'); return; }
    $.post('ajax_po.php', { action: 'save_quick_cat', name: name, category_type: type }, function (res) {
        if (res.status === 'success') {
            var m = bootstrap.Modal.getInstance(document.getElementById('addCatModal'));
            if (m) m.hide();
            refreshCats(res.new_id);
        } else {
            Swal.fire('Error', res.message, 'error');
        }
    }, 'json');
}

function openAddSubCatModal() {
    var catId = $('#newItemCat').val();
    if (!catId) {
        Swal.fire('Choose category', 'Please choose the category first.', 'warning');
        return;
    }
    $('#targetCatId').val(catId);
    $('#targetCatName').val($('#newItemCat option:selected').text().replace(/ \(Seed\)$/, ''));
    $('#targetCatType').text(itfCatType(catId) === 'SEED'
        ? 'Seed category: the sub category is a crop, and its items are seed packs.'
        : 'Item category: its items are not seeds.');
    $('#newSubCatName').val('');
    var el = document.getElementById('addSubCatModal');
    (bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el)).show();
}

function saveQuickSubCat() {
    var name = $('#newSubCatName').val().trim();
    var catId = $('#targetCatId').val();
    if (!name || !catId) return;
    $.post('ajax_po.php', { action: 'save_quick_subcat', name: name, category_id: catId }, function (res) {
        if (res.status === 'success') {
            var m = bootstrap.Modal.getInstance(document.getElementById('addSubCatModal'));
            if (m) m.hide();
            loadSubCats(catId, res.new_id, function () { itfLoadSeeds(); });
        } else {
            Swal.fire('Error', res.message, 'error');
        }
    }, 'json');
}

/* ---------- start ---------- */
$(function () {
    loadUomOptions();
    refreshCats();

    $('#pBaseUom, #pAltUom').on('change', function () { itfSyncUnits(true); });
    $('#pConversionFactor').on('input', function () { itfSyncUnits(false); });
    $('#pGstTaxability').on('change', itfSyncGst);
    $('#pGstRate').on('input', itfSyncGst);

    // category type + seed of the pack
    $('#newItemCat').on('change', function () {
        itfApplyCatType(true);
        loadSubCats(this.value, null, function () { itfLoadSeeds(); });
    });
    $('#newItemSubCat').on('change', function () { itfLoadSeeds(); });
    $('#pSeedPick').on('change', itfSeedPicked);
    $('#pPackSize, #pPackWeight, #nsVariety, #nsSeedName').on('input', itfNamePreview);

    // same / similar item name already in the master?
    var nameTimer = null;
    $('#pItemName').on('input', function () {
        var val = $(this).val().trim();
        var msgDiv = $('#itemNameCheckMsg');
        if (val.length < 2) {
            msgDiv.html('');
            $('#pItemName').removeClass('is-invalid is-valid');
            return;
        }
        clearTimeout(nameTimer);
        nameTimer = setTimeout(function () {
            $.post('ajax_po.php', { action: 'check_item_name', name: val, current_id: $('#edit_item_id').val() || 0 }, function (res) {
                if (!res || res.status !== 'success') return;
                if (res.is_exact) {
                    $('#pItemName').addClass('is-invalid').removeClass('is-valid');
                    msgDiv.html('<div class="itf-warn">An item with this name already exists: <b>' + itfEsc(res.exact_item.item_name) + '</b></div>');
                } else if (res.count > 0) {
                    $('#pItemName').removeClass('is-invalid is-valid');
                    msgDiv.html('<div class="itf-note">Similar items: ' + res.matches.map(function (m) { return '<b>' + itfEsc(m.name) + '</b>'; }).join(', ') + '</div>');
                } else {
                    $('#pItemName').removeClass('is-invalid').addClass('is-valid');
                    msgDiv.html('');
                }
            }, 'json');
        }, 250);
    });
});
