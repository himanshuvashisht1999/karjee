/* Procurement > Stock */
(function ($, P) {
    'use strict';

    var AJAX = 'ajax/stock_ajax.php';
    var k = encodeURIComponent(P.key());
    var items = [];
    var byId = {};
    var sel = {};

    var STATE_TEXT = { ok: 'In stock', low: 'Running low', out: 'Out of stock' };

    function load() {
        P.post(AJAX, { action: 'list' }).then(function (res) {
            items = res.data.items || [];
            byId = {};
            items.forEach(function (i) { byId[i.item_id] = i; });
            P.fillOptions($('#fCat'), items.map(function (i) { return i.category; }), 'All categories');
            var cur = $('#fStore').val();
            $('#fStore').html('<option value="">All stores</option>' + res.data.stores.map(function (s) {
                return '<option value="' + s.id + '">' + P.esc(s.name) + '</option>';
            }).join('')).val(cur || '');
            render();
        }, function (msg) {
            $('#listBody').html('<tr><td colspan="10" class="proc-empty text-danger">' + P.esc(msg) + '</td></tr>');
        });
    }

    /** Quantity of an item in the chosen store (or all stores). */
    function qtyIn(i, storeId) {
        if (!storeId) { return i.total; }
        var s = i.stores.filter(function (x) { return String(x.location_id) === String(storeId); })[0];
        return s ? s.qty : 0;
    }

    /** Items that pass the filters. ignoreStock: leave out the Stock filter (the cards count from that, so they stay steady). */
    function filtered(ignoreStock) {
        var q = $('#fSearch').val().toLowerCase().trim(), t = $('#fType').val(), c = $('#fCat').val(),
            store = $('#fStore').val(), st = ignoreStock ? '' : $('#fStock').val();
        return items.filter(function (i) {
            if (t === 'other' && i.is_seed) { return false; }
            if (t === 'seed' && !i.is_seed) { return false; }
            if (c && i.category !== c) { return false; }
            var q2 = qtyIn(i, store);
            if (st === 'have' && !(q2 > 0)) { return false; }
            if (st === 'out' && q2 > 0) { return false; }
            if (st === 'low' && i.state !== 'low') { return false; }
            return !q || (i.name + ' ' + i.sku + ' ' + i.category).toLowerCase().indexOf(q) !== -1;
        });
    }

    function render() {
        var list = filtered(), base = filtered(true), store = $('#fStore').val();
        $('#tShown').text(base.length);
        $('#tHave').text(base.filter(function (i) { return qtyIn(i, store) > 0; }).length);
        $('#tLow').text(base.filter(function (i) { return i.state === 'low'; }).length);
        $('#tOut').text(base.filter(function (i) { return !(qtyIn(i, store) > 0); }).length);
        $('#fCount').html(P.showing(list.length, items.length, 'items') +
            (store ? ' &middot; "Stock available" shows <b>' + P.esc($('#fStore option:selected').text()) + '</b> only' : ''));
        if (!list.length) {
            $('#listBody').html('<tr><td colspan="10" class="proc-empty">No items match your filters.</td></tr>');
            renderSel();
            return;
        }
        $('#listBody').html(list.map(function (i) {
            var q = qtyIn(i, store);
            var where = i.stores.length ? '<span class="st-where">' + i.stores.map(function (s) {
                return '<span>' + P.esc(s.location) + ' <b>' + P.qty(s.qty) + '</b></span>';
            }).join('') + '</span>' : P.dash;
            // Seeds have no Give here: they are given against their sowing (Give Seeds for Sowing), so each order shows what it got
            var give = i.is_seed ? '' : q > 0
                ? '<a class="btn btn-outline-success btn-icon" href="' + giveUrl(i, store) + '">Issue</a> '
                : '<button type="button" class="btn btn-light btn-icon" disabled title="No stock available">Issue</button> ';
            return '<tr data-id="' + i.item_id + '">' +
                '<td><input type="checkbox" class="chk" aria-label="Select"' + (sel[i.item_id] ? ' checked' : '') + '></td>' +
                '<td class="name" title="' + P.esc(i.name) + '">' + P.esc(i.name) + (i.is_seed ? ' <span class="proc-badge approved">seed</span>' : '') +
                (i.sku ? '<span class="inline-note">' + P.esc(i.sku) + '</span>' : '') + '</td>' +
                '<td>' + (P.esc(i.category) || P.dash) + '</td>' +
                '<td class="num qty-big">' + P.qty(q) + '</td>' +
                '<td>' + P.esc(i.unit) + '</td>' +
                '<td>' + where + '</td>' +
                '<td class="num">' + (i.coming ? P.qty(i.coming) : P.dash) + '</td>' +
                '<td class="num">' + (i.min ? P.qty(i.min) : P.dash) + '</td>' +
                '<td><span class="st-state ' + i.state + '">' + STATE_TEXT[i.state] + '</span></td>' +
                '<td class="row-actions">' + give +
                '<button type="button" class="btn btn-outline-primary btn-icon js-order">Order</button> ' +
                '<button type="button" class="btn btn-light btn-icon js-hist">History</button></td></tr>';
        }).join(''));
        renderSel();
    }

    /** Give-stock form for this item, from the chosen store or the store that has the most. */
    function giveUrl(i, store) {
        var loc = store || (i.stores[0] ? i.stores[0].location_id : '');
        return 'issue_form.php?k=' + k + '&item=' + i.item_id + (loc ? '&loc=' + loc : '');
    }

    function renderSel() {
        var n = Object.keys(sel).length;
        $('#selBar').toggleClass('show', n > 0);
        $('#selText').html('<b>' + n + '</b> item' + (n === 1 ? '' : 's') + ' selected. A purchase order will be started with these items; you fill in how much.');
        P.fitTables();
    }

    function orderItems(ids) {
        var seeds = ids.filter(function (id) { return byId[id].is_seed; }).length;
        if (seeds && seeds < ids.length) {
            P.error('Seeds and other items go on separate orders. Select only seeds, or only other items.', 'Two kinds of items selected');
            return;
        }
        var lines = ids.map(function (id) {
            var i = byId[id];
            return { item_id: i.item_id, qty: '', remark: '', seed: i.name, vendor: '' };
        });
        try {
            sessionStorage.setItem('proc_po_prefill', JSON.stringify({ lines: lines, note: 'Made from the Stock page', source: 'Stock', type: seeds ? 'SEED' : 'ITEM' }));
        } catch (e) {
            P.error('Your browser did not allow this. Please allow this site to save data and try again.');
            return;
        }
        window.location.href = 'po_form.php?k=' + k + '&prefill=stock';
    }

    /* ---------- events ---------- */

    $('#fSearch').on('input', render);
    $('#fType, #fCat, #fStore, #fStock').on('change', render);

    $('#listBody').on('change', '.chk', function () {
        var id = $(this).closest('tr').data('id');
        if (this.checked) { sel[id] = true; } else { delete sel[id]; }
        renderSel();
    });
    $('#chkAll').on('change', function () {
        var on = this.checked;
        filtered().forEach(function (i) { if (on) { sel[i.item_id] = true; } else { delete sel[i.item_id]; } });
        render();
    });
    $('#btnClearSel').on('click', function () { sel = {}; $('#chkAll').prop('checked', false); render(); });
    $('#btnMakePo').on('click', function () { orderItems(Object.keys(sel)); });
    $('#listBody').on('click', '.js-order', function () { orderItems([$(this).closest('tr').data('id')]); });

    $('#listBody').on('click', '.js-hist', function () {
        var id = $(this).closest('tr').data('id');
        $('#histTitle').text('Stock history: ' + byId[id].name);
        $('#histBody').html('<tr><td colspan="5" class="proc-empty">Loading&hellip;</td></tr>');
        $('#histModal').modal('show');
        P.post(AJAX, { action: 'history', item_id: id }).then(function (res) {
            var d = res.data;
            if (!d.moves.length) {
                $('#histBody').html('<tr><td colspan="5" class="proc-empty">No stock movements yet.</td></tr>');
                return;
            }
            var page = { grn: 'grn_view.php', ret: 'return_view.php', iss: 'issue_view.php' };
            $('#histBody').html(d.moves.map(function (m) {
                var doc = m.doc ? (page[m.kind] ? '<a href="' + page[m.kind] + '?k=' + k + '&id=' + m.doc_id + '">' + P.esc(m.doc) + '</a>' : P.esc(m.doc)) : P.dash;
                return '<tr><td>' + P.date(m.date) + ' <span class="inline-note">' + String(m.date).substr(11, 5) + '</span></td>' +
                    '<td>' + P.esc(m.what) + '</td><td>' + P.esc(m.store) + '</td>' +
                    '<td class="num ' + (m.qty >= 0 ? 'mv-in' : 'mv-out') + '">' + (m.qty >= 0 ? '+' : '') + P.qty(m.qty) + ' ' + P.esc(d.item.unit) + '</td>' +
                    '<td class="font-monospace">' + doc + '</td></tr>';
            }).join(''));
        }, function (msg) { $('#histBody').html('<tr><td colspan="5" class="proc-empty text-danger">' + P.esc(msg) + '</td></tr>'); });
    });

    $('#btnExport').on('click', function () {
        var store = $('#fStore').val();
        P.csv('Stock', [['Item', 'Code', 'Category', 'Stock available', 'Unit', 'Where', 'Coming on PO', 'Alert below', 'Status']].concat(filtered().map(function (i) {
            return [i.name, i.sku, i.category, qtyIn(i, store), i.unit, i.stores.map(function (s) { return s.location + ' ' + s.qty; }).join('; '),
                i.coming, i.min, STATE_TEXT[i.state]];
        })));
    });

    load();
})(jQuery, window.Proc);
