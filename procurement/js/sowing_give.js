/* Procurement > Give Seeds for Sowing */
(function ($, P) {
    'use strict';

    var AJAX = 'ajax/sowing_give_ajax.php';
    var k = encodeURIComponent(P.key());
    var data = { lines: [], seeds: [], stores: [] };
    var seedById = {};
    var storeName = {};
    var sel = {};          // sowing id => true
    var lookupsDone = false;

    var STATE_TEXT = { given: 'Fully issued', part: 'Partly issued', none: 'Not issued', nocount: 'Packet size not set' };

    /* ---------- dates ---------- */
    function iso(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
    function setRange(r) {
        var t = new Date(); t.setHours(12, 0, 0, 0);
        var from = new Date(t), to = new Date(t);
        if (r === 'next7') { to.setDate(t.getDate() + 7); }
        if (r === 'week' || r === 'nextweek') {
            var dow = (t.getDay() + 6) % 7;                  // Monday = 0
            from.setDate(t.getDate() - dow + (r === 'nextweek' ? 7 : 0));
            to = new Date(from); to.setDate(from.getDate() + 6);
        }
        // data-default keeps the dates when a card or "Clear filters" resets the other filters
        $('#fFrom').val(iso(from)).attr('data-default', iso(from));
        $('#fTo').val(iso(to)).attr('data-default', iso(to));
        $('.range-btns .btn').removeClass('active').filter('[data-range="' + r + '"]').addClass('active');
    }

    function load() {
        $('#listBody').html('<tr><td colspan="11" class="proc-empty">Loading&hellip;</td></tr>');
        P.post(AJAX, { action: 'list', from: $('#fFrom').val(), to: $('#fTo').val(), late: $('#fLate').val() }).then(function (res) {
            data = res.data;
            seedById = {};
            data.seeds.forEach(function (s) { seedById[s.seed_id] = s; });
            storeName = {};
            data.stores.forEach(function (s) { storeName[s.id] = s.name; });
            var ids = {};
            data.lines.forEach(function (l) { ids[l.id] = true; });
            Object.keys(sel).forEach(function (id) { if (!ids[id]) { delete sel[id]; } });
            $('#lateNote').text(data.late_hidden > 0 ? '· ' + data.late_hidden + ' late sowing(s) before these dates not shown (choose them in "Late sowings")' : '');
            render();
        }, function (msg) {
            $('#listBody').html('<tr><td colspan="11" class="proc-empty text-danger">' + P.esc(msg) + '</td></tr>');
        });
    }

    /* ---------- list ---------- */
    P.quickTests.given = function (l) { return l.state === 'given'; };
    P.quickTests.open = function (l) { return l.state !== 'given'; };
    P.quickTests.late = function (l) { return l.late; };

    function filtered() {
        var q = $('#fSearch').val().toLowerCase().trim(), st = $('#fState').val();
        return data.lines.filter(function (l) {
            if (!P.quickOk(l)) { return false; }
            if (st === 'open' && l.state === 'given') { return false; }
            if (st === 'given' && l.state !== 'given') { return false; }
            return !q || [l.seed, l.batch, l.client, l.order_no, l.product].join(' ').toLowerCase().indexOf(q) !== -1;
        });
    }

    function storesText(s) {
        if (!s || !Object.keys(s.stores).length) { return ''; }
        return Object.keys(s.stores).map(function (id) { return (storeName[id] || 'Store ' + id) + ' ' + P.qty(s.stores[id]); }).join(' · ');
    }

    function render() {
        var list = filtered(), all = data.lines;
        $('#tAll').text(all.length);
        $('#tGiven').text(all.filter(function (l) { return l.state === 'given'; }).length);
        $('#tOpen').text(all.filter(function (l) { return l.state !== 'given'; }).length);
        $('#tLate').text(all.filter(function (l) { return l.late; }).length);
        $('#fCount').html(P.showing(list.length, all.length, 'sowings') + ' &middot; ' + P.date(data.from) + ' to ' + P.date(data.to));
        if (!list.length) {
            $('#listBody').html('<tr><td colspan="11" class="proc-empty">' + (all.length ? 'No sowings match your filters.' : 'No sowings in these days.') + '</td></tr>');
            renderSel();
            return;
        }
        $('#listBody').html(list.map(function (l) {
            var s = seedById[l.seed_id] || { stores: {}, total_pkt: 0, pos: [] };
            var canGive = l.state !== 'given' && l.need_pkt !== null;
            var who = l.type === 'OPEN' ? 'Own stock' : (l.client + (l.order_no ? ' · ' + l.order_no : ''));
            var pos = s.pos.length ? s.pos.map(function (p) {
                return '<a class="po-chip" href="po_view.php?k=' + k + '&id=' + p.po_id + '" title="' + P.esc(P.qty(p.pkt) + ' packets pending' + (p.due ? ', due ' + P.date(p.due) : '')) + '">' +
                    P.esc(p.po_no) + ' · ' + P.qty(p.pkt) + '</a>';
            }).join('') : P.dash;
            return '<tr data-id="' + l.id + '" class="' + (l.late ? 'is-late ' : '') + (l.state === 'given' ? 'is-given' : '') + '">' +
                '<td><input type="checkbox" class="chk" aria-label="Select"' + (sel[l.id] ? ' checked' : '') + (canGive ? '' : ' disabled') + '></td>' +
                '<td class="due text-nowrap">' + P.date(l.due) + (l.late ? '<span class="late-tag" title="Sowing date passed ' + l.days_late + ' day(s) ago">' + l.days_late + 'd late</span>' : '') + '</td>' +
                '<td class="name" title="' + P.esc(l.seed + (l.root === 'Root' ? ' (rootstock)' : ' (main)')) + '">' + P.esc(l.seed) + '<span class="inline-note">' + (l.root === 'Root' ? 'rootstock' : 'main') + '</span></td>' +
                '<td class="who" title="' + P.esc(l.batch + ' · ' + who + ' · ' + l.product) + '"><span class="font-monospace">' + P.esc(l.batch) + '</span><span class="inline-note">' + P.esc(who) + (l.give_at ? ' · at ' + P.esc(storeName[l.give_at] || '') : '') + '</span></td>' +
                '<td class="num" title="' + P.esc(P.qty(l.need_seeds) + ' seeds still to sow') + '">' + (l.need_pkt === null ? P.dash : P.qty(l.need_pkt)) + '</td>' +
                '<td class="num">' + (l.given_pkt ? P.qty(l.given_pkt) : P.dash) + '</td>' +
                '<td class="num qty-big">' + (l.left_pkt === null ? P.dash : (l.left_pkt ? P.qty(l.left_pkt) : '0')) + '</td>' +
                '<td class="num" title="' + P.esc(storesText(s)) + '">' + (s.total_pkt ? P.qty(s.total_pkt) : '<span class="text-danger font-weight-bold">0</span>') + '</td>' +
                '<td>' + pos + '</td>' +
                '<td><span class="sg-state ' + l.state + '">' + STATE_TEXT[l.state] + '</span></td>' +
                '<td class="row-actions">' + (canGive ? '<button type="button" class="btn btn-light btn-icon js-give-one">Issue</button>' : '') + '</td></tr>';
        }).join(''));
        renderSel();
    }

    function selected() {
        return data.lines.filter(function (l) { return sel[l.id]; }).sort(function (a, b) { return a.due < b.due ? -1 : (a.due > b.due ? 1 : a.id - b.id); });
    }
    function renderSel() {
        var list = selected();
        var pkts = list.reduce(function (a, l) { return a + (l.left_pkt || 0); }, 0);
        $('#selBar').toggleClass('show', list.length > 0);
        $('#selText').html('<b>' + list.length + '</b> sowing' + (list.length === 1 ? '' : 's') + ' selected &middot; <b>' + P.qty(pkts) + '</b> packets pending to issue');
        P.fitTables();
    }

    /* ---------- give ---------- */
    function openGive() {
        if (!selected().length) { return; }
        var go = function () {
            if ($('#gToAll option').length < 2) {
                $('#gToAll').append(data.stores.map(function (s) { return '<option value="' + s.id + '">' + P.esc(s.name) + '</option>'; }).join(''));
            }
            $('#gToAll').val('');
            if ($('#gFromAll option').length < 2) {
                $('#gFromAll').append(data.stores.map(function (s) { return '<option value="' + s.id + '">' + P.esc(s.name) + '</option>'; }).join(''));
            }
            $('#gFromAll').val('');
            fillGive('');
            $('#giveModal').modal('show');
        };
        if (lookupsDone) { go(); return; }
        P.post('ajax/issue_ajax.php', { action: 'lookups' }).then(function (res) {
            var lk = res.data;
            $('#gEmp').html('<option value=""></option>' + lk.employees.map(function (e) {
                return '<option value="' + e.id + '">' + P.esc(e.name + (e.mobile ? ' · ' + e.mobile : '')) + '</option>';
            }).join('')).select2({ placeholder: 'Type to search staff', width: '100%', dropdownParent: $('#giveModal') });
            $('#gDate').val(lk.today).attr('max', lk.today);
            lookupsDone = true;
            go();
        }, function (msg) { P.error(msg, 'Something went wrong'); });
    }

    /** Location options for "Give at", with the chosen one selected. */
    function giveAtOptions(sel) {
        return '<option value="">Choose</option>' + data.stores.map(function (s) {
            return '<option value="' + s.id + '"' + (String(s.id) === String(sel || '') ? ' selected' : '') + '>' + P.esc(s.name) + '</option>';
        }).join('');
    }

    /** Stores that have a seed, most first: [{id, name, qty}] */
    function storesOf(seedId) {
        var s = seedById[seedId] || { stores: {} };
        return Object.keys(s.stores).map(function (id) { return { id: id, name: storeName[id] || ('Store ' + id), qty: s.stores[id] }; })
            .filter(function (x) { return x.qty > 0; })
            .sort(function (a, b) { return b.qty - a.qty; });
    }

    /** "From store" options for a seed: every store, with how many packets of this seed it has. */
    function fromOptions(seedId, selId) {
        var have = (seedById[seedId] || { stores: {} }).stores;
        var list = data.stores.map(function (st) { return { id: String(st.id), name: st.name, qty: Number(have[st.id]) || 0 }; })
            .sort(function (a, b) { return b.qty - a.qty || a.name.localeCompare(b.name); });
        return '<option value="">Choose store</option>' + list.map(function (st) {
            return '<option value="' + st.id + '"' + (st.id === String(selId || '') ? ' selected' : '') + '>' +
                P.esc(st.name) + ' (' + P.qty(st.qty) + ' pkt)</option>';
        }).join('');
    }

    /** One "take": From store + packets for a sowing row. */
    function takeHtml(l, locId, qty, extra) {
        return '<div class="take"><input type="hidden" name="g_sowing[]" value="' + l.id + '"><input type="hidden" class="g-to-h" name="g_to[]" value="">' +
            '<select class="form-control g-loc" name="g_loc[]" title="Store the seeds are taken out of">' + fromOptions(l.seed_id, locId) + '</select>' +
            '<input type="number" class="form-control text-right q g-qty" name="g_qty[]" min="0" step="any" value="' + (qty || '') + '" placeholder="pkt">' +
            (extra ? '<button type="button" class="btn btn-light btn-icon js-del-take" title="Remove this store"><i class="fa fa-times"></i></button>' : '') + '</div>';
    }

    /**
     * Rows of the give panel. Each row says which store the seeds come from (and how many packets). It starts
     * with the store that has the most of the seed; when one store is not enough a second store line is added.
     * "+ Another store" adds one more. Stock of a seed is shared between its rows, earliest sowing first.
     * fromAll: a store chosen in "From store (all rows)", or '' for the store with the most stock.
     */
    function fillGive(fromAll) {
        var avail = {};   // seed => store => packets not yet used by an earlier row
        $('#giveBody').html(selected().map(function (l) {
            var stores = storesOf(l.seed_id);
            if (!avail[l.seed_id]) {
                avail[l.seed_id] = {};
                stores.forEach(function (st) { avail[l.seed_id][st.id] = st.qty; });
            }
            var need = l.left_pkt || 0, takes = [];
            var order = fromAll ? [{ id: String(fromAll) }] : stores;
            order.forEach(function (st) {
                if (need <= 0 && takes.length) { return; }
                var take = Math.max(0, Math.min(need, Math.floor(avail[l.seed_id][st.id] || 0)));
                if (!take && takes.length) { return; }
                avail[l.seed_id][st.id] = (avail[l.seed_id][st.id] || 0) - take;
                need -= take;
                takes.push(takeHtml(l, st.id, take, takes.length > 0));
            });
            if (!takes.length) { takes.push(takeHtml(l, '', 0, false)); }
            var none = !stores.length;
            return '<tr data-id="' + l.id + '" data-seed="' + l.seed_id + '" data-left="' + (l.left_pkt || 0) + '">' +
                '<td class="text-nowrap">' + P.date(l.due) + (l.late ? '<span class="late-tag">late</span>' : '') + '</td>' +
                '<td class="name">' + P.esc(l.seed) + '</td>' +
                '<td class="font-monospace">' + P.esc(l.batch) + '</td>' +
                '<td class="num">' + P.qty(l.left_pkt || 0) + '</td>' +
                '<td><div class="takes">' + takes.join('') + '</div>' +
                (none ? '<div class="warn">No stock in any store. Receive the seed first (Goods Received).</div>'
                    : '<button type="button" class="btn btn-link btn-sm p-0 js-add-take"><i class="fa fa-plus"></i> Another store</button>') + '</td>' +
                '<td class="num font-weight-bold row-total"></td>' +
                '<td><select class="form-control g-to" title="Where these seeds are taken to and sown">' + giveAtOptions(l.give_at) + '</select>' +
                (l.give_at ? '' : '<div class="warn">Not in sowing plan: choose</div>') + '</td>' +
                '<td class="warn"></td></tr>';
        }).join(''));
        checkGive();
    }

    /** Totals per row and store; red when a store does not have that much of a seed, or no store is chosen. */
    function checkGive() {
        var use = {}, total = 0, bad = 0, short = 0, noStore = 0, storesUsed = {};
        $('#giveBody .take').each(function () {
            var sid = $(this).closest('tr').data('seed'), loc = $(this).find('.g-loc').val(), q = Number($(this).find('.g-qty').val()) || 0;
            if (!loc) { return; }
            var key = sid + '|' + loc;
            use[key] = (use[key] || 0) + q;
            if (q > 0) { storesUsed[loc] = true; }
        });
        $('#giveBody .take').each(function () {
            var sid = $(this).closest('tr').data('seed'), loc = $(this).find('.g-loc').val(), q = Number($(this).find('.g-qty').val()) || 0;
            var have = loc ? ((seedById[sid] && seedById[sid].stores[loc]) || 0) : 0;
            var missing = !loc && q > 0;
            var over = !!loc && use[sid + '|' + loc] > have + 0.0005;
            if (missing) { noStore++; }
            $(this).find('.g-loc').toggleClass('is-invalid', missing);
            $(this).find('.g-qty').toggleClass('is-invalid', over).attr('title', over ? 'Only ' + P.qty(have) + ' in this store' : '');
        });
        $('#giveBody tr').each(function () {
            var rowTotal = 0, over = $(this).find('.g-qty.is-invalid, .g-loc.is-invalid').length > 0, left = Number($(this).data('left')) || 0;
            $(this).find('.g-qty').each(function () { rowTotal += Number(this.value) || 0; });
            total += rowTotal;
            $(this).find('.row-total').text(rowTotal ? P.qty(rowTotal) : '');
            var msg = '';
            if (over) { msg = $(this).find('.g-loc.is-invalid').length ? 'Choose the store' : 'More than the store has'; bad++; }
            else if (rowTotal < left) { msg = rowTotal ? 'Part issue: ' + P.qty(left - rowTotal) + ' pending' : 'Not issued now'; short++; }
            else if (rowTotal > left) { msg = P.qty(rowTotal - left) + ' more than required'; }
            $(this).find('td.warn').last().text(msg);
        });
        var n = Object.keys(storesUsed).length;
        $('#giveTotal').text(P.qty(total) + ' packets in total' + (n ? ' · from ' + Object.keys(storesUsed).map(function (id) { return storeName[id] || id; }).join(', ') : ''));
        $('#giveHint').text(noStore ? 'Choose the store the seeds are taken from.' :
            (bad ? 'Some rows ask for more than that store has. Lower them, or take the rest from another store.' :
            (short ? 'Rows issued in part stay on the list as "Partly issued" until the rest is issued.' : 'Each row is taken out of the store shown. Use "Another store" to take part from a second store.')));
        return { bad: bad, total: total, stores: n };
    }

    $('#giveBody').on('click', '.js-add-take', function () {
        var $tr = $(this).closest('tr'), id = $tr.data('id');
        var l = data.lines.filter(function (x) { return String(x.id) === String(id); })[0];
        if (!l) { return; }
        var used = $tr.find('.g-loc').map(function () { return this.value; }).get();
        var next = storesOf(l.seed_id).filter(function (st) { return used.indexOf(String(st.id)) < 0; })[0];
        $tr.find('.takes').append(takeHtml(l, next ? next.id : '', 0, true));
        checkGive();
    });
    $('#giveBody').on('click', '.js-del-take', function () { $(this).closest('.take').remove(); checkGive(); });
    $('#giveBody').on('change', '.g-loc', checkGive);
    $('#gFromAll').on('change', function () { fillGive($(this).val()); $('#gToAll').trigger('change'); });
    /* ---------- events ---------- */
    $('.range-btns').on('click', '.btn', function () { setRange($(this).data('range')); load(); });
    $('#fFrom, #fTo').on('change', function () {
        $('.range-btns .btn').removeClass('active');
        $('#fFrom').attr('data-default', $('#fFrom').val());
        $('#fTo').attr('data-default', $('#fTo').val());
        load();
    });
    $('#fLate').on('change', load);
    $('#fSearch').on('input', render);
    $('#fState').on('change', render);
    $('#btnClear').on('click', function () {
        P.quick = null;
        $('.proc-tile').removeClass('active');
        $('#fSearch').val('');
        $('#fState').val('');
        var lateChanged = $('#fLate').val() !== '0';
        $('#fLate').val('0');
        setRange('next7');
        load();
        if (!lateChanged) { return; }
    });

    $('#listBody').on('change', '.chk', function () {
        var id = $(this).closest('tr').data('id');
        if (this.checked) { sel[id] = true; } else { delete sel[id]; }
        renderSel();
    });
    $('#chkAll').on('change', function () {
        var on = this.checked;
        filtered().forEach(function (l) {
            if (l.state === 'given' || l.need_pkt === null) { return; }
            if (on) { sel[l.id] = true; } else { delete sel[l.id]; }
        });
        render();
    });
    $('#btnClearSel').on('click', function () { sel = {}; $('#chkAll').prop('checked', false); render(); });
    $('#btnGive').on('click', openGive);

    /* ---------- create a purchase order for the selected sowings ---------- */

    /**
     * Opens the seed PO form straight away with one line per selected seed: packets still to give for the
     * selected sowings (whole packets). Quantities and prices can be changed on the PO form.
     */
    function openMakePo() {
        var bySeed = {}, order = [], noItem = [];
        selected().forEach(function (l) {
            if (!(l.left_pkt > 0)) { return; }
            var w = bySeed[l.seed_id];
            if (!w) { w = bySeed[l.seed_id] = { seed_id: l.seed_id, name: l.seed, left: 0, batches: [] }; order.push(w); }
            w.left += l.left_pkt;
            if (w.batches.indexOf(l.batch) < 0) { w.batches.push(l.batch); }
        });
        var lines = [];
        order.forEach(function (w) {
            var s = seedById[w.seed_id] || { item_ids: [] };
            if (!s.item_ids.length) { noItem.push(w.name); return; }
            lines.push({ item_id: s.item_ids[0], qty: Math.ceil(w.left - 0.0001), seed: w.name,
                remark: ('For sowing: ' + w.batches.join(', ')).substr(0, 480) });
        });
        if (!lines.length) {
            P.error(order.length ? 'These seeds have no stock record yet: ' + noItem.join(', ') + '. Open Seed Requirement to fix them.'
                : 'The selected sowings have nothing pending to issue.', 'Cannot make an order');
            return;
        }
        try {
            sessionStorage.setItem('proc_po_prefill', JSON.stringify({ lines: lines, note: 'Made from Issue Seeds for Sowing',
                source: 'Issue Seeds for Sowing', skipped: noItem }));
        } catch (e) {
            P.error('Your browser did not allow this. Please allow this site to save data and try again.');
            return;
        }
        window.location.href = 'po_form.php?k=' + k + '&prefill=demand';
    }
    $('#btnMakePo').on('click', openMakePo);
    $('#listBody').on('click', '.js-give-one', function () {
        sel = {};
        sel[$(this).closest('tr').data('id')] = true;
        render();
        openGive();
    });

    $('#giveBody').on('input', '.g-qty', checkGive);
    $('#gToAll').on('change', function () {
        var v = $(this).val();
        $('#giveBody tr').each(function () {
            var l = data.lines.filter(function (x) { return String(x.id) === String($(this).data('id')); }, this)[0] || {};
            $(this).find('.g-to').val(v || (l.give_at ? String(l.give_at) : '')).removeClass('is-invalid');
        });
    });
    $('#giveBody').on('change', '.g-to', function () { $(this).removeClass('is-invalid'); });

    $('#giveForm').on('submit', function (e) {
        e.preventDefault();
        var c = checkGive();
        if (!$('#gEmp').val()) { P.error('Please choose the person.'); return; }
        if (c.bad) { P.error($('#giveBody .g-loc.is-invalid').length ? 'Choose the store for the rows marked in red.' : 'Some rows ask for more than that store has. Check the boxes marked in red.'); return; }
        if (!(c.total > 0)) { P.error('Enter the packets to issue for at least one sowing.'); return; }
        var missing = 0;
        $('#giveBody tr').each(function () {
            var to = $(this).find('.g-to').val() || '';
            var giving = 0;
            $(this).find('.g-qty').each(function () { giving += Number(this.value) || 0; });
            $(this).find('.g-to-h').val(to);
            var bad = giving > 0 && !to;
            $(this).find('.g-to').toggleClass('is-invalid', bad);
            if (bad) { missing++; }
        });
        if (missing) { P.error('Choose the sowing location for the rows marked in red.'); return; }
        var data2 = $(this).serialize() + '&action=give&projectid=' + encodeURIComponent($('#sgPage').data('projectid'));
        var who = $('#gEmp option:selected').text().split(' · ')[0];
        P.confirm('Issue ' + P.qty(c.total) + ' packets to ' + who + '?', (c.stores ? 'From ' + $('#giveTotal').text().split(' · from ')[1] + (c.stores > 1 ? ', on one slip' : '') + '. ' : '') + 'They are taken out of stock now.', 'Issue').then(function () {
            var $b = $('#btnSaveGive').prop('disabled', true);
            P.post(AJAX, data2).then(function (res) {
                $('#giveModal').modal('hide');
                sel = {};
                var slips = res.data.slips || [];
                Swal.fire({ icon: 'success', title: res.message, showCancelButton: true,
                    confirmButtonText: slips.length > 1 ? 'See the slips' : 'Open the slip', cancelButtonText: 'Stay here' })
                    .then(function (r) {
                        if (!r.isConfirmed) { return; }
                        window.location.href = slips.length > 1 ? 'issue_list.php?k=' + k : 'issue_view.php?k=' + k + '&id=' + slips[0].issue_id;
                    });
                load();
            }, function (msg) { P.error(msg); }).always(function () { $b.prop('disabled', false); });
        });
    });

    $('#btnExport').on('click', function () {
        P.csv('Seeds_for_Sowing', [['Sowing date', 'Late (days)', 'Seed', 'Rootstock / main', 'Batch', 'Customer', 'Order no.', 'Product',
            'Required (pkt)', 'Issued (pkt)', 'Pending (pkt)', 'Stock available (all stores)', 'Coming on PO', 'Status']].concat(filtered().map(function (l) {
            var s = seedById[l.seed_id] || { total_pkt: 0, pos: [] };
            return [l.due, l.late ? l.days_late : '', l.seed, l.root === 'Root' ? 'Rootstock' : 'Main', l.batch, l.type === 'OPEN' ? 'Own stock' : l.client,
                l.order_no, l.product, l.need_pkt, l.given_pkt, l.left_pkt, s.total_pkt,
                s.pos.map(function (p) { return p.po_no + ' (' + p.pkt + ')'; }).join(', '), STATE_TEXT[l.state]];
        })));
    });

    setRange('next7');
    load();
})(jQuery, window.Proc);
