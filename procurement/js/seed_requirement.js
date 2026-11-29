/* Procurement > Seed Requirement */
(function ($, P) {
    'use strict';

    var AJAX = 'ajax/demand_ajax.php';
    var k = encodeURIComponent(P.key());
    var data = { lines: [], seeds: [], today: '' };
    var seedById = {};
    var view = 'lines';
    var selLines = {};
    var selSeeds = {};

    function n0(x) { return Math.round(Number(x) || 0).toLocaleString('en-IN'); }
    function blank(x) { return x ? n0(x) : ''; }

    // Default window: sowing dates from 30 days ago (not sown yet) to 30 days ahead.
    // "Clear filters" goes back to these dates; empty "from" shows every old line too.
    function defaultDates() {
        var d = new Date();
        d.setDate(d.getDate() + 30);
        var to = d.toISOString().slice(0, 10);
        d.setDate(d.getDate() - 60);
        var from = d.toISOString().slice(0, 10);
        $('#fTo').val(to).attr('data-default', to);
        $('#fFrom').val(from).attr('data-default', from);
    }

    // keep = true after fixing a seed: keep the ticked rows and only redraw the numbers
    function load(keep) {
        $('#lineBody').html('<tr><td colspan="11" class="proc-empty">Loading&hellip;</td></tr>');
        P.post(AJAX, { action: 'register', from: $('#fFrom').val(), to: $('#fTo').val() }).then(function (res) {
            data = res.data;
            seedById = {};
            data.seeds.forEach(function (s) { seedById[s.seed_id] = s; });
            if (!keep) { selLines = {}; selSeeds = {}; }
            fillPickers();
            render();
        }, function (msg) {
            $('#lineBody').html('<tr><td colspan="11" class="proc-empty text-danger">' + P.esc(msg) + '</td></tr>');
        });
    }

    /** What is missing on a seed before packets can be worked out or bought. */
    function seedProblems(s) {
        var p = [];
        if (!s) { return p; }
        if (!s.items.length) { p.push('not matched to an item yet'); }
        if (!(s.per_pkt > 0)) { p.push('seeds per packet not set'); }
        return p;
    }

    /** Yellow warnings on a seed, each one a button that fixes it. */
    function fixButtons(s) {
        if (!s) { return ""; }
        var html = "";
        if (!s.items.length) {
            html += ' <a class="fix-pill" href="seed_link.php?k=' + k + '&seed=' + s.seed_id + '" title="This seed looks like an old item. Check it on the Match seeds page">+ Match to item</a>';
        }
        if (!(s.per_pkt > 0)) {
            html += " <button type=\"button\" class=\"fix-pill js-fix-count\" data-seed=\"" + s.seed_id + "\" title=\"Click to enter how many seeds are in one packet\">+ Set seeds per packet</button>";
        }
        return html;
    }

    // Cards: "Sowing date passed, not sown" (sowing lines) and "Seeds that need fixing" (seeds)
    P.quickTests.late = function (r) { return r.due_date === undefined || (r.due_date < data.today && r.pending > 0); };
    P.quickTests.fix = function (r) { return r.items === undefined || seedProblems(r).length > 0; };

    /** Seed and Product dropdowns, from the sowings loaded (keeps the current choice). */
    function fillPickers() {
        P.fillOptions($('#fSeed'), data.lines.map(function (l) { return l.seed_name; }), 'All seeds');
        P.fillOptions($('#fProduct'), data.lines.map(function (l) { return l.product; }), 'All products');
        $('#fSeed, #fProduct').each(function () {
            if (!$(this).data('select2')) { $(this).select2({ width: '100%' }); } else { $(this).trigger('change.select2'); }
        });
    }

    function filteredLines() {
        var q = $('#fSearch').val().toLowerCase().trim(), t = $('#fType').val(), show = $('#fShow').val();
        var seed = $('#fSeed').val(), prod = $('#fProduct').val();
        return data.lines.filter(function (l) {
            if (!P.quickOk(l)) { return false; }
            if (t && l.type !== t) { return false; }
            if (seed && l.seed_name !== seed) { return false; }
            if (prod && l.product !== prod) { return false; }
            if (show === 'pending' && !(l.pending > 0)) { return false; }
            return !q || [l.seed_name, l.product, l.batch, l.client, l.order_no].join(' ').toLowerCase().indexOf(q) !== -1;
        });
    }

    function filteredSeeds() {
        var q = $('#fSearch').val().toLowerCase().trim(), show = $('#fShow').val();
        var seed = $('#fSeed').val(), prod = $('#fProduct').val();
        // Product chosen: only the seeds that product needs
        var forProd = null;
        if (prod) {
            forProd = {};
            data.lines.forEach(function (l) { if (l.product === prod) { forProd[l.seed_id] = true; } });
        }
        return data.seeds.filter(function (s) {
            if (!P.quickOk(s)) { return false; }
            if (seed && s.name !== seed) { return false; }
            if (forProd && !forProd[s.seed_id]) { return false; }
            if (show === 'pending' && !(s.pending > 0.5)) { return false; }
            return !q || s.name.toLowerCase().indexOf(q) !== -1;
        });
    }

    function renderTiles() {
        $('#tLines').text(data.lines.length);
        $('#tOverdue').text(data.lines.filter(function (l) { return l.due_date < data.today && l.pending > 0; }).length);
        $('#tShort').text(data.seeds.filter(function (s) { return s.pending > 0.5; }).length);
        $('#tFix').text(data.seeds.filter(function (s) { return seedProblems(s).length; }).length);
    }

    function renderLines() {
        var list = filteredLines();
        $('#fCount').html(P.showing(list.length, data.lines.length, 'sowings'));
        if (!list.length) {
            $('#lineBody').html('<tr><td colspan="11" class="proc-empty">Nothing matches your filters.' +
                ($('#fShow').val() === 'pending' ? ' Everything in these dates is already covered.' : '') + '</td></tr>');
            $('#lineFoot').empty();
            return;
        }
        var tot = { f: 0, o: 0, i: 0, s: 0, p: 0, pe: 0 };
        $('#lineBody').html(list.map(function (l) {
            var s = seedById[l.seed_id];
            var probs = seedProblems(s);
            tot.f += l.type === 'FARMER' ? l.need : 0;
            tot.o += l.type === 'OPEN' ? l.need : 0;
            tot.i += l.issued; tot.s += l.in_stock; tot.p += l.on_po; tot.pe += l.pending;
            var late = l.due_date < data.today && l.pending > 0;
            var cls = (late ? 'late ' : '') + (l.pending > 0 ? '' : 'covered');
            var who = l.type === 'OPEN' ? 'Own stock' : (l.client + (l.order_no ? ' · ' + l.order_no : ''));
            var dateTip = late ? 'Sowing date has passed and it is not sown yet' : (l.status === 'inprogress' ? 'Sowing has started' : '');
            var needTip = l.sown > 0 ? n0(l.sown) + ' of ' + n0(l.sowing_qty) + ' already sown' : '';
            return '<tr data-id="' + l.id + '" class="' + cls + '">' +
                '<td><input type="checkbox" class="chk-line" aria-label="Select"' + (selLines[l.id] ? ' checked' : '') + (l.pending > 0 ? '' : ' disabled') + '></td>' +
                '<td class="due" title="' + P.esc(dateTip) + '">' + P.date(l.due_date) + (l.status === 'inprogress' ? ' <span class="inline-note">started</span>' : '') + '</td>' +
                '<td class="name">' + P.esc(l.seed_name) + '<span class="inline-note">' + (l.root === 'Root' ? 'rootstock' : 'main') + '</span>' +
                fixButtons(s) + '</td>' +
                '<td><span class="type-pill ' + l.type + '">' + (l.type === 'OPEN' ? 'OWN' : 'FARMER') + '</span></td>' +
                '<td class="num font-weight-bold" title="' + P.esc(needTip) + '">' + n0(l.need) + (l.sown > 0 ? ' <span class="inline-note">part sown</span>' : '') + '</td>' +
                '<td class="num" title="' + P.esc(l.given_pkt ? P.qty(l.given_pkt) + ' packet(s) issued for this sowing' : '') + '">' + blank(l.issued) +
                (l.given_pkt ? ' <span class="inline-note">' + P.qty(l.given_pkt) + ' pkt</span>' : '') + '</td>' +
                '<td class="num">' + blank(l.in_stock) + '</td>' +
                '<td class="num">' + blank(l.on_po) + '</td>' +
                '<td class="num buy' + (l.pending > 0 ? '' : ' ok') + '">' + (l.pending > 0 ? n0(l.pending) : 'Covered') + '</td>' +
                '<td class="who"><span class="font-monospace">' + P.esc(l.batch) + '</span><span class="inline-note">' + P.esc(who) + '</span></td>' +
                '<td class="prod" title="' + P.esc(n0(l.plants) + ' plants + ' + n0(l.buffer) + '% extra for failures') + '">' + P.esc(l.product) +
                '<span class="inline-note">' + n0(l.plants) + ' plants</span></td>' +
                '</tr>';
        }).join(''));
        $('#lineFoot').html('<tr><td></td><td colspan="2">Total shown</td><td class="muted" title="Farmer orders ' + n0(tot.f) + ' · own stock ' + n0(tot.o) + '"></td>' +
            '<td class="num">' + n0(tot.f + tot.o) + '</td><td class="num">' + n0(tot.i) + '</td><td class="num">' + n0(tot.s) + '</td><td class="num">' + n0(tot.p) +
            '</td><td class="num">' + n0(tot.pe) + '</td><td colspan="2"></td></tr>');
    }

    function renderSeeds() {
        var list = filteredSeeds();
        $('#fCount').html(P.showing(list.length, data.seeds.length, 'seeds'));
        if (!list.length) {
            $('#seedBody').html('<tr><td colspan="11" class="proc-empty">Nothing matches your filters.</td></tr>');
            return;
        }
        $('#seedBody').html(list.map(function (s) {
            var probs = seedProblems(s);
            var canBuy = s.pending > 0.5;
            var actions = '';
            if (s.per_pkt > 0) {
                actions = '<button type="button" class="btn btn-light btn-icon js-set-count">Change seeds per packet</button>';
            }
            var itemNote = s.items.length ? s.items.map(function (i) { return P.esc(i.name); }).join(', ') : '';
            return '<tr data-seed="' + s.seed_id + '">' +
                '<td><input type="checkbox" class="chk-seed" aria-label="Select"' + (selSeeds[s.seed_id] ? ' checked' : '') + (canBuy ? '' : ' disabled') + '></td>' +
                '<td class="name">' + P.esc(s.name) + (itemNote ? '<span class="inline-note">item: ' + itemNote + '</span>' : '') +
                fixButtons(s) + '</td>' +
                '<td class="num">' + (s.per_pkt > 0 ? n0(s.per_pkt) : P.dash) + '</td>' +
                '<td class="num">' + n0(s.need) + '</td>' +
                '<td class="num">' + (s.need_pkt !== null ? P.qty(s.need_pkt) : P.dash) + '</td>' +
                '<td class="num">' + (s.stock_pkt ? P.qty(s.stock_pkt) : P.dash) + '</td>' +
                '<td class="num">' + (s.onpo_pkt ? P.qty(s.onpo_pkt) : P.dash) + (s.draft_pkt ? '<span class="inline-note">+' + P.qty(s.draft_pkt) + ' draft</span>' : '') + '</td>' +
                '<td class="num buy' + (canBuy ? '' : ' ok') + '">' + (canBuy ? n0(s.pending) : 'Covered') + '</td>' +
                '<td class="num font-weight-bold">' + (canBuy ? (s.pending_pkt !== null ? n0(s.pending_pkt) : '?') : '') + '</td>' +
                '<td>' + (P.esc(s.vendor) || P.dash) + '</td>' +
                '<td class="row-actions">' + actions + '</td></tr>';
        }).join(''));
    }

    function renderSel() {
        var n = view === 'lines' ? Object.keys(selLines).length : Object.keys(selSeeds).length;
        $('#selBar').toggleClass('show', n > 0);
        P.fitTables();
        $('#selText').html('<b>' + n + '</b> ' + (view === 'lines' ? (n === 1 ? 'sowing' : 'sowings') : (n === 1 ? 'seed' : 'seeds')) +
            ' selected. A purchase order will be filled in with the packets to buy.');
    }

    function render() {
        renderTiles();
        if (view === 'lines') { renderLines(); } else { renderSeeds(); }
        renderSel();
    }

    /* ---------- events ---------- */

    $('.view-switch .btn').on('click', function () {
        view = $(this).data('view');
        $('.view-switch .btn').removeClass('active');
        $(this).addClass('active');
        $('#viewLines').toggle(view === 'lines');
        $('#viewSeeds').toggle(view === 'seeds');
        $('#fType').closest('.pf-field').toggle(view === 'lines');
        render();
    });
    $('#fSearch').on('input', render);
    $('#fType, #fShow, #fSeed, #fProduct').on('change', render);
    $('#fFrom, #fTo').on('change', load);

    $('#lineBody').on('change', '.chk-line', function () {
        var id = $(this).closest('tr').data('id');
        if (this.checked) { selLines[id] = true; } else { delete selLines[id]; }
        renderSel();
    });
    $('#chkAllLines').on('change', function () {
        var on = this.checked;
        filteredLines().forEach(function (l) { if (l.pending > 0) { if (on) { selLines[l.id] = true; } else { delete selLines[l.id]; } } });
        render();
    });
    $('#seedBody').on('change', '.chk-seed', function () {
        var id = $(this).closest('tr').data('seed');
        if (this.checked) { selSeeds[id] = true; } else { delete selSeeds[id]; }
        renderSel();
    });
    $('#chkAllSeeds').on('change', function () {
        var on = this.checked;
        filteredSeeds().forEach(function (s) { if (s.pending > 0.5) { if (on) { selSeeds[s.seed_id] = true; } else { delete selSeeds[s.seed_id]; } } });
        render();
    });
    $('#btnClearSel').on('click', function () { selLines = {}; selSeeds = {}; $('#chkAllLines, #chkAllSeeds').prop('checked', false); render(); });

    /* ---------- fix a seed straight from its row ---------- */

    function seedFromButton(btn) {
        var id = $(btn).data('seed') || $(btn).closest('tr').data('seed');
        return seedById[id];
    }

    /** Ask how many seeds are in one packet and save it. */
    function askCount(s) {
        Swal.fire({
            title: 'How many seeds are in one packet?',
            text: s.name,
            input: 'number',
            inputValue: s.per_pkt > 0 ? s.per_pkt : '',
            inputAttributes: { min: 1, step: 1 },
            showCancelButton: true,
            confirmButtonText: 'Save',
            cancelButtonText: 'Later',
            inputValidator: function (v) { return /^\d+$/.test(String(v).trim()) && Number(v) > 0 ? undefined : 'Enter a whole number more than 0, for example 2000'; }
        }).then(function (r) {
            if (!r.isConfirmed) { load(true); return; }
            P.post(AJAX, { action: 'set_count', seed_id: s.seed_id, count: r.value }).then(function (res) {
                P.toast('success', res.message);
                load(true);
            }, function (msg) { P.error(msg); });
        });
    }

    $(document).on('click', '.js-set-count, .js-fix-count', function (e) {
        e.stopPropagation();
        var s = seedFromButton(this);
        if (s) { askCount(s); }
    });

    /* ---------- make a purchase order ---------- */

    $('#btnMakePo').on('click', function () {
        var want = {};   // seed_id -> { seeds, notes[] }
        if (view === 'lines') {
            data.lines.forEach(function (l) {
                if (!selLines[l.id] || !(l.pending > 0)) { return; }
                var w = want[l.seed_id] || (want[l.seed_id] = { seeds: 0, notes: [] });
                w.seeds += l.pending;
                w.notes.push(l.batch + ' ' + P.date(l.due_date).substr(0, 5));
            });
        } else {
            Object.keys(selSeeds).forEach(function (id) {
                var s = seedById[id];
                if (s && s.pending > 0.5) { want[id] = { seeds: s.pending, notes: [] }; }
            });
        }
        var lines = [], problems = [];
        Object.keys(want).forEach(function (id) {
            var s = seedById[id], w = want[id];
            var probs = seedProblems(s);
            if (probs.length) { problems.push(s.name + ': ' + probs.join(', ')); return; }
            var item = s.items.filter(function (i) { return i.status !== 'Inactive'; })[0] || s.items[0];
            var pkts = Math.ceil(Math.round(w.seeds) / s.per_pkt);
            var note = n0(w.seeds) + ' seeds (' + n0(s.per_pkt) + ' per packet)' + (w.notes.length ? ' for ' + w.notes.join(', ') : '');
            lines.push({ item_id: item.item_id, qty: pkts, remark: note.substr(0, 480), seed: s.name, vendor: s.vendor });
        });
        if (problems.length) {
            Swal.fire({ icon: 'warning', title: 'Please fix these seeds first', html: problems.map(P.esc).join('<br>') +
                '<div class="small mt-2">Click the yellow buttons on those rows to fix them, then try again.</div>' });
            return;
        }
        if (!lines.length) { return; }
        var vendors = lines.map(function (l) { return l.vendor; }).filter(function (v, i, a) { return v && a.indexOf(v) === i; });
        try {
            sessionStorage.setItem('proc_po_prefill', JSON.stringify({ lines: lines, note: 'Made from Seed Requirement', vendors: vendors }));
        } catch (e) {
            P.error('Your browser did not allow this. Please allow this site to save data and try again.');
            return;
        }
        window.location.href = 'po_form.php?k=' + k + '&prefill=demand';
    });

    /* ---------- download ---------- */

    $('#btnExport').on('click', function () {
        if (view === 'lines') {
            P.csv('Seed_Requirement', [['Sowing date', 'Seed', 'Rootstock / main', 'Order for', 'Seeds needed', 'Issued (seeds)', 'Issued (packets)', 'Stock available', 'Ordered', 'To buy',
                'Batch', 'Customer', 'Order no.', 'Product', 'Plants', 'Extra %', 'Already sown']].concat(filteredLines().map(function (l) {
                return [l.due_date, l.seed_name, l.root === 'Root' ? 'Rootstock' : 'Main plant', l.type === 'OPEN' ? 'Own stock' : 'Farmer order',
                    Math.round(l.need), l.issued, l.given_pkt, l.in_stock, l.on_po, l.pending, l.batch, l.client, l.order_no, l.product, l.plants, l.buffer, Math.round(l.sown)];
            })));
        } else {
            P.csv('Seed_Requirement_by_Seed', [['Seed', 'Seeds in 1 packet', 'Seeds needed', 'Packets needed', 'Packets available', 'Packets ordered', 'Packets in draft orders',
                'Seeds to buy', 'Packets to buy', 'Usual vendor', 'Item']].concat(filteredSeeds().map(function (s) {
                return [s.name, s.per_pkt || '', Math.round(s.need), s.need_pkt === null ? '' : s.need_pkt, s.stock_pkt, s.onpo_pkt, s.draft_pkt,
                    Math.round(s.pending), s.pending_pkt === null ? '' : s.pending_pkt, s.vendor, s.items.map(function (i) { return i.name; }).join('; ')];
            })));
        }
    });

    defaultDates();
    load();
})(jQuery, window.Proc);
