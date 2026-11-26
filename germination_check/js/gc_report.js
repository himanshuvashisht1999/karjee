/* Germination Check: order-wise report (main page). One row per production order (+ part for grafted orders). */
(function ($, GC) {
    'use strict';

    var rows = [];
    var minPct = 10;
    var quick = '';
    var building = false;   // true while dropdown options are rebuilt (their change events are ignored)
    var NO_CLIENT = '(No client)';

    function load() {
        GC.post({ action: 'order_report', from: $('#fFrom').val(), to: $('#fTo').val() }).then(function (res) {
            rows = res.data.rows || [];
            GC.lowPct = Number(res.data.low_pct) || GC.lowPct;
            minPct = Number(res.data.min_percent) || minPct;
            if (!$('#fFrom').val() && res.data.from) { $('#fFrom').val(res.data.from); }
            buildOptions();
            tiles();
            render();
        }, function (msg) {
            $('#repBody').html('<tr><td colspan="15" class="gc-empty">' + GC.esc(msg) + '</td></tr>');
            $('#repCards').html('<div class="gc-empty">' + GC.esc(msg) + '</div>');
        });
    }

    function isLow(r) { return r.last && r.last.germination_pct !== null && r.last.germination_pct < GC.lowPct; }

    /* ---------- Order / Client / Product dropdowns ---------- */
    function clientOf(r) { return r.client_name || NO_CLIENT; }
    var pickers = {
        fOrder: { all: 'All orders', key: function (r) { return r.stockorder_no; },
            label: function (r) { return [r.stockorder_no, r.psono, r.client_name].filter(Boolean).join(' · '); } },
        fClient: { all: 'All clients', key: clientOf, label: clientOf },
        fProduct: { all: 'All products', key: function (r) { return r.product_name || ''; }, label: function (r) { return r.product_name || ''; } }
    };

    /** Rows matching the dropdowns, leaving out one dropdown (used to build that dropdown's own options). */
    function matchPickers(r, skip) {
        return Object.keys(pickers).every(function (id) {
            if (id === skip) { return true; }
            var v = $('#' + id).val();
            return !v || pickers[id].key(r) === v;
        });
    }

    /** Fill each dropdown with the values found in the orders that match the other two dropdowns, with counts. */
    function buildOptions() {
        building = true;
        Object.keys(pickers).forEach(function (id) {
            var p = pickers[id], cur = $('#' + id).val(), seen = {}, list = [];
            rows.forEach(function (r) {
                if (!matchPickers(r, id)) { return; }
                var k = p.key(r);
                if (!k) { return; }
                if (!seen[k]) { seen[k] = { key: k, label: p.label(r), n: 0 }; list.push(seen[k]); }
                seen[k].n++;
            });
            if (id !== 'fOrder') { list.sort(function (a, b) { return a.label.localeCompare(b.label); }); }
            if (cur && !seen[cur]) { list.unshift({ key: cur, label: cur, n: 0 }); }
            $('#' + id).html('<option value=""></option>' + list.map(function (o) {
                return '<option value="' + GC.esc(o.key) + '"' + (o.key === cur ? ' selected' : '') + '>' + GC.esc(o.label) + ' (' + o.n + ')</option>';
            }).join('')).trigger('change.select2');
        });
        building = false;
    }

    function base() { return rows.filter(function (r) { return matchPickers(r, null); }); }

    function tiles() {
        var rows = base();
        var c = { all: rows.length, not_checked: 0, progress: 0, checked: 0, low: 0 }, cav = 0, good = 0;
        rows.forEach(function (r) {
            c[r.state]++;
            if (isLow(r)) { c.low++; }
            if (r.last && r.last.germination_pct !== null) {
                cav += r.cavities;
                good += r.cavities * r.last.germination_pct / 100;
            }
        });
        $('#tAll').text(GC.int(c.all));
        $('#tNot').text(GC.int(c.not_checked));
        $('#tProg').text(GC.int(c.progress));
        $('#tDone').text(GC.int(c.checked));
        $('#tLow').text(GC.int(c.low));
        $('#tAvg').html(cav ? GC.pct(good * 100 / cav) : '-');
    }

    /** "80-90" -> true when 80 <= value < 90 (from the last finished check). Empty range = everything. */
    function inRange(range, value) {
        if (!range) { return true; }
        if (value === null || value === undefined) { return false; }       // not checked yet: no % to compare
        var p = range.split('-'), v = Number(value);
        return v >= Number(p[0]) && v < Number(p[1]);
    }

    function filtered() {
        var st = quick || $('#fState').val(), gr = $('#fGerm').val(), fr = $('#fFail').val();
        return base().filter(function (r) {
            if (st && (st === 'low' ? !isLow(r) : r.state !== st)) { return false; }
            if (!inRange(gr, r.last ? r.last.germination_pct : null)) { return false; }
            if (!inRange(fr, r.last ? r.last.failure_pct : null)) { return false; }
            return true;
        });
    }

    /** Germination change of the latest finished check against the one before it, e.g. +12.5. */
    function change(r) {
        var done = (r.history || []).filter(function (h) { return h.status === 'Completed' && h.germination_pct !== null; });
        if (done.length < 2) { return null; }
        return Math.round((done[done.length - 1].germination_pct - done[done.length - 2].germination_pct) * 10) / 10;
    }
    function changeTxt(r) {
        var c = change(r);
        if (c === null) { return ''; }
        return ' <span class="gc-chg ' + (c >= 0 ? 'up' : 'down') + '" title="Change from the check before">' + (c >= 0 ? '&#9650; +' : '&#9660; ') + c + '</span>';
    }

    /** One chip per check, oldest first: "1 · day 5 · 62%". Each opens that check. */
    function historyChips(r) {
        if (!r.history || !r.history.length) { return GC.dash; }
        return '<span class="gc-hist">' + r.history.map(function (h) {
            var txt = '<b>' + h.check_no + '</b>' + (h.days !== null ? ' &middot; day ' + h.days : '') + ' &middot; ' +
                (h.status === 'Open' ? 'in progress' : GC.pct(h.germination_pct));
            return '<a class="chip ' + (h.status === 'Open' ? 'open' : GC.pctCls(h.germination_pct)) + '" href="' + GC.esc(GC.sessionUrl(h.session_id)) +
                '" title="Check ' + h.check_no + ' on ' + GC.date(h.check_date) + ', ' + h.trays_checked + ' trays">' + txt + '</a>';
        }).join('') + '</span>';
    }

    function stateBadge(r) {
        if (r.state === 'progress') {
            var p = GC.trayProgress(r.open.trays_checked, r.open.min_trays, r.trays, minPct);
            return p.ready
                ? '<span class="gc-badge completed" title="' + GC.esc(p.text) + '">Ready to finish &middot; ' + p.short + '</span>'
                : '<span class="gc-badge open" title="' + GC.esc(p.text) + '">In progress &middot; ' + p.short + ' (need ' + minPct + '%)</span>';
        }
        if (r.state === 'checked') {
            return isLow(r) ? '<span class="gc-badge low">Checked &middot; low</span>' : '<span class="gc-badge completed">Checked</span>';
        }
        return '<span class="gc-badge notchecked">Not checked</span>';
    }

    /** The one button that matters for the row. */
    function actionBtn(r) {
        var url = GC.esc(GC.orderUrl(r.stockorder_no, r.roottype));
        if (r.state === 'not_checked') {
            return '<a class="btn btn-gc btn-sm" href="' + url + '"><i class="fa fa-camera"></i> Start check</a>';
        }
        if (r.state === 'progress') {
            return '<a class="btn btn-gc btn-sm" href="' + url + '"><i class="fa fa-camera"></i> Continue</a>';
        }
        return '<a class="btn btn-gc-outline btn-sm" href="' + url + '">Open</a>';
    }

    function render() {
        var list = filtered();
        $('.gc-tile').removeClass('on');
        if (quick) { $('.gc-tile[data-quick="' + quick + '"]').addClass('on'); }
        $('#fCount').html('Showing <b>' + list.length + '</b> order' + (list.length === 1 ? '' : 's') + ' sown from ' + GC.date($('#fFrom').val()) +
            ($('#fTo').val() ? ' to ' + GC.date($('#fTo').val()) : '') + '.');
        if (!list.length) {
            $('#repBody').html('<tr><td colspan="15" class="gc-empty">No orders found for these filters.</td></tr>');
            $('#repCards').html('<div class="gc-empty">No orders found for these filters.</div>');
            return;
        }
        $('#repBody').html(list.map(function (r, n) {
            var L = r.last;
            return '<tr class="click" data-url="' + GC.esc(GC.orderUrl(r.stockorder_no, r.roottype)) + '">' +
                '<td class="num">' + (n + 1) + '</td>' +
                '<td>' + GC.date(r.sowing_date) + ' <span class="muted">(' + r.days_since_sowing + ' d)</span></td>' +
                '<td class="mono"><b>' + GC.esc(r.stockorder_no) + '</b></td>' +
                '<td class="mono">' + GC.esc(r.psono || '') + '</td>' +
                '<td>' + GC.esc(r.client_name || '') + '</td>' +
                '<td>' + GC.esc(r.product_name) + '</td>' +
                '<td>' + (r.part_label ? GC.esc(r.part_label) : GC.dash) + '</td>' +
                '<td class="num">' + GC.int(r.trays) + '</td>' +
                '<td>' + historyChips(r) + '</td>' +
                '<td>' + (L ? GC.date(L.check_date) + ' <span class="muted">(' + L.trays_checked + ' trays)</span>' : GC.dash) + '</td>' +
                '<td class="num ' + (L ? GC.pctCls(L.germination_pct) : '') + '">' + (L ? GC.pct(L.germination_pct) + changeTxt(r) : GC.dash) + '</td>' +
                '<td class="num pct-fail">' + (L ? GC.pct(L.failure_pct) : GC.dash) + '</td>' +
                '<td class="num">' + (L && L.expected_plants !== null ? GC.int(L.expected_plants) : GC.dash) + '</td>' +
                '<td>' + stateBadge(r) + '</td>' +
                '<td class="acts">' + actionBtn(r) + '</td>' +
                '</tr>';
        }).join(''));
        $('#repCards').html(list.map(function (r) {
            var L = r.last;
            return '<div class="gc-mcard click" data-url="' + GC.esc(GC.orderUrl(r.stockorder_no, r.roottype)) + '">' +
                '<div class="top"><b class="mono">' + GC.esc(r.stockorder_no) + '</b>' + (r.part_label ? ' <span class="muted">' + GC.esc(r.part_label) + '</span>' : '') +
                '<span class="right">' + stateBadge(r) + '</span></div>' +
                '<div class="prod">' + GC.esc(r.product_name) + '</div>' +
                '<div class="meta">' + [GC.esc(r.client_name || ''), GC.esc(r.psono || ''), 'sown ' + GC.date(r.sowing_date) + ' (' + r.days_since_sowing + ' d)',
                    GC.int(r.trays) + ' trays'].filter(Boolean).join(' &middot; ') + '</div>' +
                (L ? '<div class="nums">' +
                    '<div><span>Germinated</span><b class="' + GC.pctCls(L.germination_pct) + '">' + GC.pct(L.germination_pct) + '</b></div>' +
                    '<div><span>Failed</span><b class="pct-fail">' + GC.pct(L.failure_pct) + '</b></div>' +
                    '<div><span>Good plants</span><b>' + (L.expected_plants !== null ? GC.int(L.expected_plants) : '-') + '</b></div>' +
                    '</div><div class="meta">Last check ' + GC.date(L.check_date) + ', ' + L.trays_checked + ' trays' + changeTxt(r) + '</div>' : '') +
                (r.history && r.history.length > 1 ? '<div class="meta">Checks: ' + historyChips(r) + '</div>' : '') +
                '<div class="acts">' + actionBtn(r) + '</div>' +
                '</div>';
        }).join(''));
    }

    function exportList() {
        GC.downloadCsv('germination_by_order.csv',
            ['Sr.', 'Sown on', 'Days since sowing', 'Order no', 'Client order', 'Client', 'Product', 'Part', 'Trays', 'Cavities', 'Checks done',
                'All checks (day: %)', 'Last check', 'Trays checked', 'Germination %', 'Failure %', 'Expected good plants', 'Status'],
            filtered().map(function (r, n) {
                var L = r.last;
                var st = { not_checked: 'Not checked', progress: 'In progress (' + (r.open ? r.open.trays_checked + ' of ' + r.open.min_trays + ' trays' : '') + ')', checked: 'Checked' }[r.state];
                return [n + 1, GC.date(r.sowing_date), r.days_since_sowing, r.stockorder_no, r.psono, r.client_name, r.product_name, r.part_label,
                    r.trays, r.cavities, r.checks_done, (r.history || []).map(function (h) { return 'Check ' + h.check_no + ' day ' + h.days + ': ' + (h.status === 'Open' ? 'in progress' : (h.germination_pct !== null ? h.germination_pct.toFixed(1) + '%' : '-')); }).join(' | '), L ? GC.date(L.check_date) : '', L ? L.trays_checked : '',
                    L && L.germination_pct !== null ? L.germination_pct.toFixed(1) : '', L && L.failure_pct !== null ? L.failure_pct.toFixed(1) : '',
                    L ? L.expected_plants : '', st];
            }));
    }

    window.GCReport = { reload: function () { load(); } };

    $(function () {
        load();
        Object.keys(pickers).forEach(function (id) {
            $('#' + id).select2({ placeholder: pickers[id].all, allowClear: true, width: '100%',
                templateResult: function (o) { return o.id ? o.text : null; }   // hide the empty 'all' option in the list
            }).on('change', function () {
                if (building) { return; }
                buildOptions();
                tiles();
                render();
            });
        });
        $('#fFrom, #fTo').on('change', load);
        $('#fState').on('change', function () { quick = ''; render(); });
        $('#fGerm, #fFail').on('change', render);
        $('#btnClear').on('click', function () {
            $('#fTo').val('');
            building = true;
            $('#fOrder, #fClient, #fProduct').val(null).trigger('change');
            building = false;
            $('#fFrom').val('');
            $('#fState, #fGerm, #fFail').val('');
            quick = '';
            load();
        });
        $('#btnExport').on('click', exportList);
        $('#btnMoreF').on('click', function () { $('.gc-filters').toggleClass('show-more'); });
        $('.gc-tile[data-quick]').on('click', function () {
            var q = $(this).data('quick') || '';
            quick = (q === quick) ? '' : q;
            $('#fState').val('');
            render();
        });
        // Tap a row / card (not a link inside it) to open the order page with its checks
        $('#repBody, #repCards').on('click', '.click', function (ev) {
            if ($(ev.target).closest('a, button').length) { return; }
            window.location.href = $(this).data('url');
        });
    });
})(jQuery, window.GC);

