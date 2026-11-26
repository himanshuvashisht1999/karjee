/* Procurement > Give stock to a person (items, not seeds)
   Top: date, person, purpose. "Add an item" row: store → item → quantity → note → Add.
   Added lines are listed below (one per store + item); one slip is saved per store. */
(function ($, P) {
    'use strict';

    var AJAX = 'ajax/issue_ajax.php';
    var $page = $('#issFormPage');
    var k = encodeURIComponent(P.key());
    var storeName = {};
    var stockByStore = {};      // store id => { item id => {id, name, sku, uom, stock} }
    var wantItem = Number($page.data('item')) || 0;   // from the Stock page "Give" button

    /* ---------- add row ---------- */

    /** Already in the list for this store + item. */
    function addedQty(loc, itemId) {
        var q = 0;
        $('#giveBody tr[data-loc="' + loc + '"][data-item="' + itemId + '"]').each(function () { q += Number($(this).find('.s-qty').val()) || 0; });
        return q;
    }

    function current() {
        var loc = $('#aLoc').val(), itemId = $('#aItem').val();
        return (loc && itemId && stockByStore[loc]) ? stockByStore[loc][itemId] : null;
    }

    function hint() {
        var loc = $('#aLoc').val(), it = current();
        $('#aUnit').text(it ? it.uom : '');
        if (!loc) { $('#addHint').text('Choose the store first.'); return; }
        if (!it) {
            var n = stockByStore[loc] ? Object.keys(stockByStore[loc]).length : 0;
            $('#addHint').text(n ? n + ' item(s) in ' + storeName[loc] + '. Choose the item.' : storeName[loc] + ' has no items in stock.');
            return;
        }
        var already = addedQty(loc, it.id), left = it.stock - already, q = Number($('#aQty').val()) || 0;
        var txt = 'In ' + storeName[loc] + ': <b>' + P.qty(it.stock) + ' ' + P.esc(it.uom) + '</b>' + (already ? ' · already added ' + P.qty(already) + ', ' + P.qty(left) + ' available' : '');
        if (q > left + 0.0005) { txt += ' · <span class="bad">Only ' + P.qty(left) + ' can be issued</span>'; }
        $('#addHint').html(txt);
    }

    /** Items of a store, with their stock, into the Item list. */
    function loadStore(loc, selectItem) {
        $('#aItem').html('<option value=""></option>').trigger('change.select2');
        if (!loc) { hint(); return; }
        var fill = function () {
            var items = stockByStore[loc];
            $('#aItem').html('<option value=""></option>' + Object.keys(items).map(function (id) { return items[id]; })
                .sort(function (a, b) { return a.name.localeCompare(b.name); })
                .map(function (s) {
                    return '<option value="' + s.id + '">' + P.esc(s.name + (s.sku ? '  [' + s.sku + ']' : '') + '  — ' + P.qty(s.stock) + ' ' + s.uom) + '</option>';
                }).join(''));
            if (selectItem && items[selectItem]) { $('#aItem').val(String(selectItem)); }
            $('#aItem').trigger('change.select2');
            hint();
            if (selectItem && items[selectItem]) { setTimeout(function () { $('#aQty').focus(); }, 50); }
            else if (!selectItem) { setTimeout(function () { $('#aItem').select2('open'); }, 50); }
        };
        if (stockByStore[loc]) { fill(); return; }
        P.post(AJAX, { action: 'location_stock', location_id: loc }).then(function (res) {
            stockByStore[loc] = {};
            (res.data || []).forEach(function (s) { stockByStore[loc][s.id] = s; });
            fill();
        }, function (msg) { P.error(msg, 'Something went wrong'); });
    }

    /** Put the add row into the list (adds to an existing line of the same store + item). Keeps the store for the next item. */
    function addToList() {
        var loc = $('#aLoc').val(), it = current(), q = Number($('#aQty').val()) || 0, note = $.trim($('#aNote').val());
        if (!loc) { P.error('Choose the store.', 'Not added'); return; }
        if (!it) { P.error('Choose the item.', 'Not added'); $('#aItem').select2('open'); return; }
        if (!(q > 0)) { P.error('Enter the issue quantity.', 'Not added'); $('#aQty').focus(); return; }
        var left = it.stock - addedQty(loc, it.id);
        if (q > left + 0.0005) { P.error('Only ' + P.qty(left) + ' ' + it.uom + ' of ' + it.name + ' can be issued from ' + storeName[loc] + '.', 'Not added'); return; }

        $('#giveBody tr.empty').remove();
        var $tr = $('#giveBody tr[data-loc="' + loc + '"][data-item="' + it.id + '"]').first();
        if ($tr.length) {
            $tr.find('.s-qty').val(Math.round(((Number($tr.find('.s-qty').val()) || 0) + q) * 1000) / 1000);
            if (note) { $tr.find('.s-note').val(note); }
        } else {
            $tr = $('<tr data-loc="' + loc + '" data-item="' + it.id + '">' +
                '<td class="sr"></td>' +
                '<td>' + P.esc(storeName[loc]) + '<input type="hidden" name="s_loc[]" value="' + loc + '"></td>' +
                '<td class="name">' + P.esc(it.name) + (it.sku ? '<span class="inline-note">' + P.esc(it.sku) + '</span>' : '') +
                '<input type="hidden" name="s_item[]" value="' + it.id + '"></td>' +
                '<td class="num">' + P.qty(it.stock) + '</td>' +
                '<td class="num"><input type="number" class="form-control text-right q s-qty" name="s_qty[]" min="0" step="any" value="' + q + '"></td>' +
                '<td>' + P.esc(it.uom) + '</td>' +
                '<td><input type="text" class="form-control s-note" name="s_remark[]" maxlength="300" value="' + P.esc(note) + '"></td>' +
                '<td class="row-actions"><button type="button" class="btn btn-light btn-icon text-danger js-del" title="Remove from the list"><i class="fa fa-trash"></i> Remove</button></td></tr>');
            $('#giveBody').append($tr);
        }
        $tr.removeClass('flash'); void $tr[0].offsetWidth; $tr.addClass('flash');
        // Ready for the next item from the same store
        $('#aItem').val('').trigger('change.select2');
        $('#aQty').val('');
        $('#aNote').val('');
        refreshList();
        hint();
        setTimeout(function () { $('#aItem').select2('open'); }, 50);
    }

    function refreshList() {
        var $rows = $('#giveBody tr').not('.empty');
        if (!$rows.length) {
            $('#giveBody').html('<tr class="empty"><td colspan="8" class="proc-empty">Add items above. They show here.</td></tr>');
        }
        var stores = {}, bad = 0;
        $rows.each(function (i) {
            var loc = $(this).data('loc'), id = $(this).data('item');
            var it = stockByStore[loc] && stockByStore[loc][id];
            var q = Number($(this).find('.s-qty').val()) || 0;
            var over = it && addedQty(loc, id) > it.stock + 0.0005;
            $(this).find('.sr').text(i + 1);
            $(this).find('.s-qty').toggleClass('is-invalid', !!over || !(q > 0)).attr('title', over ? 'Only ' + P.qty(it.stock) + ' in this store' : '');
            if (over || !(q > 0)) { bad++; }
            stores[loc] = true;
        });
        var n = $rows.length, s = Object.keys(stores).length;
        $('#listHint').text(n ? n + ' item(s)' + (s > 1 ? ' from ' + s + ' stores' : '') : 'Nothing added yet.');
        $('#saveInfo').text(s > 1 ? 'From ' + s + ' stores, on one slip.' : '');
        return { n: n, stores: s, bad: bad };
    }

    /* ---------- events ---------- */
    $('#aLoc').on('change', function () { loadStore($(this).val()); });
    $('#aItem').on('change', function () { hint(); if ($(this).val()) { setTimeout(function () { $('#aQty').focus(); }, 30); } });
    $('#aQty').on('input', hint);
    $('#aQty, #aNote').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); addToList(); } });
    $('#btnAdd').on('click', addToList);
    $('#giveBody').on('input', '.s-qty', function () { refreshList(); hint(); });
    $('#giveBody').on('click', '.js-del', function () { $(this).closest('tr').remove(); refreshList(); hint(); });
    $('#fBatch').on('input', function () { this.value = this.value.toUpperCase(); });

    P.post(AJAX, { action: 'lookups' }).then(function (res) {
        var lk = res.data;
        $('#fDate').val(lk.today).attr('max', lk.today);
        lk.locations.forEach(function (l) { storeName[l.id] = l.name; });
        $('#fTo').html('<option value="">Select</option>' + lk.locations.map(function (l) { return '<option value="' + l.id + '">' + P.esc(l.name) + '</option>'; }).join(''));
        $('#aLoc').html('<option value="">Select store</option>' + lk.locations.map(function (l) {
            var n = l.items || 0;
            return '<option value="' + l.id + '"' + (n ? '' : ' disabled') + '>' + P.esc(l.name) + ' (' + (n ? n + ' item' + (n === 1 ? '' : 's') : 'empty') + ')</option>';
        }).join(''));
        $('#aItem').select2({ placeholder: 'Type to search items in this store', width: '100%' });
        $('#fEmp').html('<option value=""></option>' + lk.employees.map(function (e) {
            return '<option value="' + e.id + '">' + P.esc(e.name + (e.mobile ? ' · ' + e.mobile : '')) + '</option>';
        }).join('')).select2({ placeholder: 'Type to search staff', width: '100%' });
        $('#fPurpose').html(lk.purposes.filter(function (p) { return p !== 'Sowing'; }).concat(['Sowing'])
            .map(function (p) { return '<option>' + P.esc(p) + '</option>'; }).join('')).val('Field use');

        // From the Stock page: store and item already chosen
        var loc = Number($page.data('loc')) || 0;
        if (loc && $('#aLoc option[value="' + loc + '"]').length) {
            $('#aLoc').val(String(loc));
            loadStore(String(loc), wantItem);
        }
    }, function (msg) { P.error(msg, 'Something went wrong'); });

    $('#issForm').on('submit', function (e) {
        e.preventDefault();
        var c = refreshList();
        if (!$('#fEmp').val()) { P.error('Please choose the person.'); return; }
        if (!$('#fTo').val()) { P.error('Please choose "Used at (location)": where the items are taken to and used.'); return; }
        if (!c.n) { P.error('Add at least one item.'); return; }
        if (c.bad) { P.error('Some quantities are more than the store has, or empty. Check the boxes marked in red.'); return; }
        var data = $(this).serialize() + '&action=save&projectid=' + encodeURIComponent($page.data('projectid'));
        var who = $('#fEmp option:selected').text().split(' · ')[0];
        P.confirm('Issue ' + c.n + ' item(s) to ' + who + ' at ' + $('#fTo option:selected').text() + '?', (c.stores > 1 ? 'From ' + c.stores + ' stores, on one slip. ' : '') + 'They are taken out of stock now.', 'Issue').then(function () {
            var $b = $('#btnSave').prop('disabled', true);
            P.post(AJAX, data).then(function (res) {
                var slips = res.data.slips || [];
                Swal.fire({ icon: 'success', title: res.message, timer: 1800, showConfirmButton: false }).then(function () {
                    window.location.href = slips.length > 1 ? 'issue_list.php?k=' + k : 'issue_view.php?k=' + k + '&id=' + res.data.issue_id;
                });
            }, function (msg) { P.error(msg); $b.prop('disabled', false); });
        });
    });
})(jQuery, window.Proc);
