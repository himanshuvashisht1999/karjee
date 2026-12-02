/* Procurement > Purchase order create / edit */
(function ($, P) {
    'use strict';

    var AJAX = 'ajax/po_ajax.php';
    var $page = $('#poFormPage');
    var poId = Number($page.data('po-id')) || 0;
    var k = encodeURIComponent(P.key());
    var lk = null;
    var itemsById = {};
    var approveClicked = '0';
    var registered = true;   // vendor has a GSTIN (no vendor chosen yet: assume yes); no GSTIN = no GST
    var orderType = $('#fOrderType').val() === 'SEED' ? 'SEED' : 'ITEM';   // seed order or item order

    /** Set the order type: title, tag, and which items can be picked. */
    function setType(t, title) {
        orderType = t === 'SEED' ? 'SEED' : 'ITEM';
        $('#fOrderType').val(orderType);
        $('#pageTitle').html(P.esc(title || ('New ' + (orderType === 'SEED' ? 'seed' : 'item') + ' order')) + ' <span class="order-chip">' + P.orderType(orderType) + '</span>');
    }
    function typeItems() {
        return lk.items.filter(function (it) { return !!it.is_seed === (orderType === 'SEED'); });
    }
    var DEFAULT_TERMS = '1. Please mention this PO number on your invoice and delivery challan.\n' +
        '2. Goods must match the quoted specification; rejected goods will be returned at the vendor\'s cost.\n' +
        '3. Deliver to the location given above within the expected date.';

    /* ---------- line maths: same as the server ---------- */

    function r2(n) { return Math.round((Number(n) || 0) * 100) / 100; }

    function calcLine(qty, rate, disc, gst, inter) {
        var gross = r2(qty * rate), d = r2(gross * disc / 100), taxable = r2(gross - d), cgst = 0, sgst = 0, igst = 0;
        if (inter) { igst = r2(taxable * gst / 100); } else { cgst = r2(taxable * gst / 200); sgst = cgst; }
        var g = r2(cgst + sgst + igst);
        return { gross: gross, disc: d, taxable: taxable, cgst: cgst, sgst: sgst, igst: igst, gst: g, total: r2(taxable + g) };
    }

    function recalc() {
        var inter = $('#fTaxType').val() === 'INTER';
        var s = { gross: 0, disc: 0, taxable: 0, cgst: 0, sgst: 0, igst: 0, gst: 0 };
        $('#lineBody tr').each(function (i) {
            var $tr = $(this);
            $tr.find('.ln').text(i + 1);
            var c = calcLine(Number($tr.find('.it-qty').val()) || 0, Number($tr.find('.it-rate').val()) || 0,
                Number($tr.find('.it-disc').val()) || 0, registered ? (Number($tr.find('.it-gst').val()) || 0) : 0, inter);
            $tr.find('.a-taxable').text(P.money(c.taxable));
            $tr.find('.a-gst').text(P.money(c.gst));
            $tr.find('.a-total').text(P.money(c.taxable));   // amount before GST; GST is added in the totals
            if ($tr.find('.it-item').val()) {
                Object.keys(s).forEach(function (key) { s[key] = r2(s[key] + c[key]); });
            }
        });
        var other = r2(Number($('#fOther').val()) || 0);
        var before = r2(s.taxable + s.gst + other);
        var total = Math.round(before);
        $('#sGross').text(P.money(s.gross));
        $('#sDisc').text(P.money(s.disc));
        $('#sTaxable').text(P.money(s.taxable));
        $('#sCgst').text(P.money(s.cgst));
        $('#sSgst').text(P.money(s.sgst));
        $('#sIgst').text(P.money(s.igst));
        $('#sRound').text(P.money(r2(total - before)));
        $('#sTotal').text(P.money(total));
        $('.r-intra').toggle(!inter);
        $('.r-inter').toggle(inter);
        $('#lineBody .it-gst').css('opacity', registered ? 1 : 0.45);
    }

    /* ---------- lines ---------- */

    function unitOptions(it, selected) {
        if (!it) { return '<option value="BUY">&mdash;</option>'; }
        var html = '<option value="BUY">' + P.esc(it.buy_uom) + '</option>';
        if (it.buy_uom !== it.base_uom) {
            html += '<option value="BASE">' + P.esc(it.base_uom) + '</option>';
        }
        return html;
    }

    /**
     * Latest price of an item for the chosen unit: the newest receipt or order (this module or the old
     * Purchase Order module), else the purchase price saved in Items, else '' (blank). Price is optional.
     */
    function lastRate(it, unitMode) {
        if (!it) { return ''; }
        var conv = it.conversion || 1;
        if (it.last && it.last.base_rate > 0) {
            return r2(it.last.base_rate * (unitMode === 'BASE' ? 1 : conv));
        }
        if (it.price > 0) {   // Items purchase price is for one Purchase UOM
            return r2(unitMode === 'BASE' && it.buy_uom !== it.base_uom ? it.price / conv : it.price);
        }
        return '';
    }

    /** Text under the item: code, pack size, and where the price came from. Plain text (shown with .text()). */
    function itemMeta(it, unitMode) {
        if (!it) { return ''; }
        var bits = [];
        if (it.sku && !it.is_seed) { bits.push(it.sku); }
        bits.push(it.hsn ? 'HSN ' + it.hsn : 'No HSN');
        if (it.buy_uom !== it.base_uom && unitMode !== 'BASE') {
            bits.push('1 ' + it.buy_uom + ' = ' + P.qty(it.conversion) + ' ' + it.base_uom);
        }
        var unit = unitMode === 'BASE' ? it.base_uom : it.buy_uom;
        if (it.last && it.last.base_rate > 0) {
            bits.push((it.last.src === 'received' ? 'Latest price (received) ' : 'Latest price (ordered) ') + P.money(lastRate(it, unitMode)) +
                ' / ' + unit + ' (' + it.last.doc + ', ' + P.date(it.last.date) + ')');
        } else if (it.price > 0) {
            bits.push('Price from Items: ' + P.money(lastRate(it, unitMode)) + ' / ' + unit);
        } else {
            bits.push('No price yet (price is optional)');
        }
        return bits.join(' · ');
    }

    // A new empty order adds a blank row after each item you pick. When the items come filled in
    // (from Stock, Seed Requirement, Issue Seeds, or editing a saved order) no blank row is added: use "+ Add item".
    var autoBlank = true;

    function addLine(data) {
        data = data || {};
        var $tr = $('<tr>' +
            '<td class="ln muted"></td>' +
            '<td class="c-item"><select class="form-control it-item" name="it_item[]"></select>' +
            '<div class="item-meta"></div>' +
            '<input type="text" class="form-control form-control-sm mt-1 it-remark" name="it_remark[]" maxlength="500" placeholder="Note for this item (optional)" style="display:none"></td>' +
            '<td class="c-unit"><select class="form-control it-unit" name="it_unit[]">' + unitOptions(null) + '</select></td>' +
            '<td class="c-num"><input type="number" class="form-control text-right it-qty" name="it_qty[]" min="0" step="any"></td>' +
            '<td class="c-num"><input type="number" class="form-control text-right it-rate" name="it_rate[]" min="0" step="0.01" placeholder="Optional"></td>' +
            '<td class="c-pct"><input type="number" class="form-control text-right it-disc" name="it_disc[]" min="0" max="100" step="0.01" value="0"></td>' +
            '<td class="c-pct"><select class="form-control text-right it-gst" name="it_gst[]">' + gstOptions() + '</select></td>' +
            '<td class="c-amt a-total font-weight-bold">0.00</td>' +
            '<td class="text-nowrap"><button type="button" class="btn btn-link btn-sm p-0 mr-1 js-note" title="Add a note"><i class="fa fa-comment-o"></i></button>' +
            '<button type="button" class="btn btn-link btn-sm text-danger p-0 js-del" title="Remove"><i class="fa fa-trash"></i></button></td>' +
            '</tr>');
        $('#lineBody').append($tr);

        var $sel = $tr.find('.it-item');
        $sel.select2({
            data: [{ id: '', text: '' }].concat(typeItems().map(function (it) {
                // Seeds show their crop (some seed names are only a code, like "104")
                var crop = it.is_seed && it.crop && it.name.toLowerCase().indexOf(it.crop.toLowerCase()) === -1 ? ' · ' + it.crop : '';
                return { id: it.id, text: it.name + crop + (it.sku && !it.is_seed ? '  [' + it.sku + ']' : '') };
            })),
            placeholder: orderType === 'SEED' ? 'Type to search seeds' : 'Type to search items (fertilizer, panni, pipes ...)',
            width: '100%'
        });

        if (data.item_id) {
            if (!itemsById[data.item_id]) {
                // Item made inactive after the draft was saved: show it so the user sees what to replace
                $sel.append(new Option(data.item_name + ' (not in use)', data.item_id, true, true));
            }
            $sel.val(String(data.item_id)).trigger('change.select2');
            var it = itemsById[data.item_id];
            $tr.find('.it-unit').html(unitOptions(it || { buy_uom: data.unit_name, base_uom: data.unit_name }))
                .val(it && data.unit_name === it.base_uom && it.base_uom !== it.buy_uom ? 'BASE' : 'BUY');
            $tr.find('.it-qty').val(data.qty === '' ? '' : Number(data.qty));
            $tr.find('.it-rate').val(data.rate === '' || data.rate == null ? '' : Number(data.rate));
            $tr.find('.it-disc').val(Number(data.discount_pct));
            setGst($tr, Number(data.gst_pct));
            if (data.remark) { $tr.find('.it-remark').val(data.remark).show(); }
            $tr.find('.item-meta').text(itemMeta(it, $tr.find('.it-unit').val()));
        }
        recalc();
        return $tr;
    }

    function gstOptions() {
        return ((lk && lk.gst_rates) || [0, 5, 12, 18, 28]).map(function (r) { return '<option value="' + r + '">' + P.qty(r) + '</option>'; }).join('');
    }
    /** GST % of a line: from the item's HSN (or the saved order line). A vendor without GSTIN pays no GST. */
    function setGst($tr, rate) {
        var $s = $tr.find('.it-gst'), r = Number(rate) || 0;
        if (!$s.find('option').filter(function () { return Number(this.value) === r; }).length) { $s.append('<option value="' + r + '">' + P.qty(r) + '</option>'); }
        $s.find('option').filter(function () { return Number(this.value) === r; }).first().prop('selected', true);
    }

    $('#lineBody').on('select2:select', '.it-item', function () {
        var $tr = $(this).closest('tr');
        var it = itemsById[$(this).val()];
        if (!it) { return; }
        $tr.find('.it-unit').html(unitOptions(it)).val('BUY');
        $tr.find('.it-rate').val(lastRate(it, 'BUY'));   // latest price, else Items purchase price, else blank
        setGst($tr, it.gst);
        $tr.find('.item-meta').text(itemMeta(it, 'BUY'));
        $tr.find('.it-qty').focus();
        if (autoBlank && !$('#lineBody tr').filter(function () { return !$(this).find('.it-item').val(); }).length) { addLine(); }
        recalc();
    });

    $('#lineBody').on('change', '.it-unit', function () {
        var $tr = $(this).closest('tr');
        var it = itemsById[$tr.find('.it-item').val()];
        if (!it) { return; }
        // Switching unit converts the rate so the line value stays the same
        var rate = Number($tr.find('.it-rate').val()) || 0;
        if (it.conversion > 0 && rate) {
            $tr.find('.it-rate').val(r2($(this).val() === 'BASE' ? rate / it.conversion : rate * it.conversion));
        }
        $tr.find('.item-meta').text(itemMeta(it, $(this).val()));
        recalc();
    });

    $('#lineBody').on('input change', '.it-qty, .it-rate, .it-disc, .it-gst', recalc);
    $('#lineBody').on('click', '.js-del', function () {
        $(this).closest('tr').remove();
        if (!$('#lineBody tr').length) { addLine(); }
        recalc();
    });
    $('#lineBody').on('click', '.js-note', function () {
        $(this).closest('tr').find('.it-remark').toggle().focus();
    });
    $('#btnAddLine').on('click', function () { addLine().find('.it-item').select2('open'); });
    $('#fOther').on('input', recalc);
    $('#fTaxType').on('change', recalc);

    /* ---------- vendor ---------- */

    function vendorById(id) {
        return lk.vendors.filter(function (v) { return v.id === Number(id); })[0];
    }

    $('#fVendor').on('change', function () {
        var v = vendorById($(this).val());
        if (!v) { $('#vendorHint').text(''); return; }
        applyVendorTax(v);
        if (!$('#fPayTerms').val()) {
            $('#fPayTerms').val(v.payment_terms || (v.credit_days ? v.credit_days + ' days credit' : ''));
        }
        recalc();
    });

    /** CGST + SGST (same state), IGST (other state), or no GST (vendor without GSTIN). */
    function applyVendorTax(v) {
        registered = !v || !!(v.gstno && String(v.gstno).trim());
        var inter = registered && !!v && !!v.state_code && v.state_code !== lk.company_state_code;
        $('#fTaxType').val(inter ? 'INTER' : 'INTRA');
        $('#lineBody .it-gst').prop('disabled', false).css('opacity', registered ? 1 : 0.45)
            .attr('title', registered ? '' : 'This vendor has no GSTIN, so no GST is charged');
        $('#vendorHint').addClass('gst-note').text(!v ? '' : (!registered ? 'No GSTIN: GST is not charged on this order.'
            : (inter ? 'GSTIN ' + v.gstno + ' (other state): IGST' : 'GSTIN ' + v.gstno + ' (same state): CGST + SGST')));
    }

    /* ---------- load ---------- */

    function fillLookups() {
        lk.items.forEach(function (it) { itemsById[it.id] = it; });
        $('#fVendor').html('<option value=""></option>' + lk.vendors.map(function (v) {
            return '<option value="' + v.id + '">' + P.esc(v.name) + '</option>';
        }).join('')).select2({ placeholder: 'Type to search vendors', width: '100%' });
        $('#fLocation').html('<option value="">Select</option>' + lk.locations.map(function (l) {
            return '<option value="' + l.id + '">' + P.esc(l.name) + '</option>';
        }).join(''));
    }

    function fillPo(po) {
        if (!po.can_edit) {
            Swal.fire('This order cannot be changed', po.has_grn ? 'Goods have already been received against order ' + po.po_no + '.' :
                'Order ' + po.po_no + ' is already ' + (P.STATUS_TEXT[po.status] || po.status).toLowerCase() + '.', 'info')
                .then(function () { window.location.href = 'po_view.php?k=' + k + '&id=' + po.po_id; });
            return;
        }
        setType(po.order_type, 'Edit order ' + po.po_no);
        $('#pageSub').text(po.status === 'Approved'
            ? 'This order is approved. Saving your changes puts it back to draft; approve it again on the next page.'
            : 'Draft made by ' + (po.created_by || '') + ' on ' + P.date(po.created_at) + '.');
        if (!vendorById(po.vendor_paytoid)) {
            $('#fVendor').append(new Option(po.vendor_name + ' (not in use)', po.vendor_paytoid));
        }
        $('#fVendor').val(String(po.vendor_paytoid)).trigger('change.select2');
        var v = vendorById(po.vendor_paytoid);
        $('#fDate').val(po.po_date);
        $('#fExpected').val(po.expected_date || '');
        $('#fLocation').val(String(po.location_id));
        $('#fTaxType').val('INTRA');
        $('#fPayTerms').val(po.payment_terms || '');
        $('#fTerms').val(po.terms || '');
        $('#fRemarks').val(po.remarks || '');
        $('#fOther').val(Number(po.other_charges));
        po.items.forEach(addLine);
        applyVendorTax(v || { gstno: po.vendor_gstno, state_code: '' });
        if (!v) { $('#fTaxType').val(po.tax_type || 'INTRA'); }
        autoBlank = false;
        recalc();
    }

    /**
     * Lines handed over (sessionStorage 'proc_po_prefill') by Seed Requirement (prefill=demand: quantities
     * are packets, so the line uses the item's stock unit) or by the Stock page (prefill=stock: no quantity
     * yet, buying unit). Returns true when lines were added.
     */
    function applyPrefill() {
        var m = /[?&]prefill=(demand|stock)\b/.exec(window.location.search);
        if (!m) { return false; }
        var fromStock = m[1] === 'stock';
        var pre = null;
        try {
            pre = JSON.parse(sessionStorage.getItem('proc_po_prefill') || 'null');
            sessionStorage.removeItem('proc_po_prefill');
        } catch (e) { pre = null; }
        if (!pre || !pre.lines || !pre.lines.length) { return false; }
        if (pre.type) { setType(pre.type); }
        var skipped = (pre.skipped || []).slice();
        pre.lines.forEach(function (l) {
            var it = itemsById[l.item_id];
            if (!it) { skipped.push(l.seed); return; }
            addLine({ item_id: it.id, item_name: it.name, unit_name: fromStock ? it.buy_uom : it.base_uom, qty: l.qty,
                rate: lastRate(it, fromStock || it.buy_uom === it.base_uom ? 'BUY' : 'BASE'),
                discount_pct: 0, gst_pct: it.gst, remark: l.remark });
        });
        if ($('#lineBody tr').length) { autoBlank = false; } else { addLine(); }
        $('#fRemarks').val(pre.note || '');
        $('#pageSub').text(fromStock
            ? 'Items were filled in from the Stock page. Choose the vendor and enter how much to buy.'
            : 'Items were filled in from ' + (pre.source || 'Seed Requirement') + '. Choose the vendor and check the prices before saving.' +
                (pre.vendors && pre.vendors.length ? ' Usual vendor: ' + pre.vendors.join(', ') + '.' : ''));
        if (fromStock) { setTimeout(function () { $('#lineBody .it-qty').first().focus(); }, 100); }
        if (skipped.length) {
            P.error('These were left out (not in use, or no stock record yet): ' + skipped.join(', '), 'Some lines skipped');
        }
        return true;
    }

    P.post(AJAX, { action: 'lookups' }).then(function (res) {
        lk = res.data;
        fillLookups();
        if (!poId) { setType(orderType); }
        if (poId) {
            P.post(AJAX, { action: 'get', po_id: poId }).then(function (r) { fillPo(r.data); }, function (msg) { P.error(msg, 'Something went wrong'); });
        } else {
            $('#fDate').val(lk.today).attr('max', lk.today);
            $('#fTerms').val(DEFAULT_TERMS);
            if (lk.locations.length === 1) { $('#fLocation').val(String(lk.locations[0].id)); }
            if (!applyPrefill()) { addLine(); }
        }
    }, function (msg) { P.error(msg, 'Something went wrong'); });

    /* ---------- save ---------- */

    $('#poForm').on('click', 'button[type=submit]', function () { approveClicked = String($(this).data('approve')); });

    $('#poForm').on('submit', function (e) {
        e.preventDefault();
        // Drop empty lines before sending
        var $empty = $('#lineBody tr').filter(function () { return !$(this).find('.it-item').val(); });
        $empty.find('input, select').prop('disabled', true);
        var data = $(this).serialize() + '&action=save&approve=' + approveClicked + '&projectid=' + encodeURIComponent($page.data('projectid'));
        $empty.find('input, select').prop('disabled', false);

        var go = function () {
            var $btns = $('#poForm button[type=submit]').prop('disabled', true);
            P.post(AJAX, data).then(function (res) {
                Swal.fire({ icon: 'success', title: res.message, timer: 1500, showConfirmButton: false }).then(function () {
                    window.location.href = 'po_view.php?k=' + k + '&id=' + res.data.po_id;
                });
            }, function (msg) {
                P.error(msg);
                $btns.prop('disabled', false);
            });
        };
        if (approveClicked === '1') {
            P.confirm('Save and approve this order?', 'Total Rs ' + $('#sTotal').text() + '. You cannot change the order after this.', 'Save and approve').then(go);
        } else {
            go();
        }
    });
})(jQuery, window.Proc);
