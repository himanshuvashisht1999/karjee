/* Germination Check: one order (+ part) with all its checks. Start a new check, or add trays to any check. */
(function ($, GC) {
    'use strict';

    var $page = $('#gcOrder');
    var order = String($page.data('order') || ''), part = String($page.data('part') || '');
    var O = null, sessions = [];

    function today() {
        var d = new Date();
        return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
    }

    function load() {
        return GC.post({ action: 'order_sessions', stockorder_no: order, part: part }).then(function (res) {
            O = res.data.order;
            sessions = res.data.sessions || [];
            GC.lowPct = Number(res.data.low_pct) || GC.lowPct;
            render();
        }, function (msg) {
            $('#oInfo').html('<span class="pct-low">' + GC.esc(msg) + '</span>');
            $('#oBody').html('<tr><td colspan="11" class="gc-empty">' + GC.esc(msg) + '</td></tr>');
            $('#btnNewCheck').hide();
        });
    }

    function openSession() { return sessions.filter(function (s) { return s.status === 'Open'; })[0] || null; }
    function lastDone() { return sessions.filter(function (s) { return s.status === 'Completed'; })[0] || null; }

    function progress(s) { return GC.trayProgress(s.trays_checked, s.min_trays, s.total_trays, O.min_percent); }

    function statusBadge(s) {
        if (s.status === 'Open') {
            var p = progress(s);
            return p.ready ? '<span class="gc-badge completed">Open &middot; ready to finish</span>'
                : '<span class="gc-badge open">Open &middot; ' + (p.min - p.done) + ' more tray' + (p.min - p.done === 1 ? '' : 's') + ' needed</span>';
        }
        return GC.statusBadge(s.status);
    }

    function actions(s, compact) {
        var view = '<a class="btn btn-gc-outline btn-sm" href="' + GC.esc(GC.sessionUrl(s.session_id)) + '">View</a>';
        if (s.status === 'Open') {
            return '<a class="btn btn-gc btn-sm" href="' + GC.esc(GC.sessionUrl(s.session_id)) + '"><i class="fa fa-camera"></i> Add trays</a>';
        }
        if (s.status === 'Completed') {
            return view + (compact ? '' : ' ') + '<button type="button" class="btn btn-light btn-sm btn-more" data-id="' + s.session_id + '"><i class="fa fa-plus"></i> Add trays</button>';
        }
        return view;
    }

    function render() {
        var title = O.stockorder_no + (O.part_label ? ' (' + O.part_label + ')' : '');
        $('#oTitle').text(title);
        $('#oSub').text(O.product_name || '');
        document.title = 'Germination ' + title;
        var kv = function (k, v) { return '<span><span class="k">' + k + ':</span> <span class="v">' + v + '</span></span>'; };
        $('#oInfo').html(
            kv('Product', GC.esc(O.product_name || '')) +
            (O.client_name ? kv('Client', GC.esc(O.client_name)) : '') +
            kv('Client order', GC.esc(O.psono || '-')) +
            kv('Sown on', GC.date(O.sowing_date) + (O.days_since_sowing !== null ? ' (' + O.days_since_sowing + ' days ago)' : '')) +
            kv('Trays sown', GC.int(O.trays) + ' (' + GC.int(O.cavities) + ' cavities)') +
            kv('Each check needs', 'at least ' + GC.int(O.min_trays) + ' trays (' + O.min_percent + '% of ' + GC.int(O.trays) + ')')
        );

        var L = lastDone();
        $('#oTiles').show();
        $('#tChecks').text(sessions.filter(function (s) { return s.status !== 'Cancelled'; }).length);
        if (L) {
            var fp = GC.pctOf(L.failed, L.cavities_checked);
            $('#tGerm').html(GC.pct(L.germination_pct) + ' <span style="font-size:12px;font-weight:400">check ' + L.check_no + ', day ' + L.days_after_sowing + '</span>');
            $('#tFail').html(GC.pct(fp));
            $('#tEst').text(L.germination_pct !== null ? GC.int(Math.round(O.cavities * Number(L.germination_pct) / 100)) : '-');
        } else {
            $('#tGerm').text('Not checked');
            $('#tFail, #tEst').text('-');
        }

        var op = openSession();
        if (op) {
            var p = progress(op);
            $('#oOpenNote').show().html('Check ' + op.check_no + ' is open: ' + GC.esc(p.text) + '. ' +
                (p.ready ? 'The minimum is reached, so it can be finished.' : 'Add ' + (p.min - p.done) + ' more trays, then finish it.') +
                ' <a href="' + GC.esc(GC.sessionUrl(op.session_id)) + '"><b>Add trays to check ' + op.check_no + '</b></a>');
            $('#btnNewCheck').html('<i class="fa fa-camera"></i> Continue check ' + op.check_no);
        } else {
            $('#oOpenNote').hide();
            $('#btnNewCheck').html('<i class="fa fa-plus"></i> ' + (sessions.length ? 'Start check ' + (Math.max.apply(null, sessions.map(function (s) { return Number(s.check_no); })) + 1) : 'Start first check'));
        }

        $('#oCount').text(sessions.length + ' check' + (sessions.length === 1 ? '' : 's'));
        if (!sessions.length) {
            var empty = 'No checks yet. Tap <b>Start first check</b> and photograph at least ' + GC.int(O.min_trays) + ' trays.';
            $('#oBody').html('<tr><td colspan="11" class="gc-empty">' + empty + '</td></tr>');
            $('#oCards').html('<div class="gc-empty">' + empty + '</div>');
            return;
        }
        $('#oBody').html(sessions.map(function (s) {
            var p = progress(s), fp = GC.pctOf(s.failed, s.cavities_checked), cancelled = s.status === 'Cancelled';
            return '<tr' + (cancelled ? ' class="muted-row"' : '') + '>' +
                '<td class="num"><b>' + s.check_no + '</b></td>' +
                '<td>' + GC.date(s.check_date) + ' <span class="muted mono">' + GC.esc(s.session_no) + '</span></td>' +
                '<td class="num">' + (s.days_after_sowing !== null ? s.days_after_sowing : GC.dash) + '</td>' +
                '<td>' + progressBar(p) + '</td>' +
                '<td class="num pct-good">' + GC.int(s.germinated) + '</td>' +
                '<td class="num pct-fail">' + GC.int(s.failed) + '</td>' +
                '<td class="num ' + GC.pctCls(s.germination_pct) + '">' + GC.pct(s.germination_pct) + '</td>' +
                '<td class="num pct-fail">' + GC.pct(fp) + '</td>' +
                '<td>' + statusBadge(s) + '</td>' +
                '<td>' + GC.esc(s.created_by || '') + '</td>' +
                '<td class="acts">' + actions(s) + '</td>' +
                '</tr>';
        }).join(''));
        $('#oCards').html(sessions.map(function (s) {
            var p = progress(s), fp = GC.pctOf(s.failed, s.cavities_checked);
            return '<div class="gc-mcard' + (s.status === 'Cancelled' ? ' muted-row' : '') + '">' +
                '<div class="top"><b>Check ' + s.check_no + '</b> <span class="muted">' + GC.date(s.check_date) +
                (s.days_after_sowing !== null ? ' &middot; day ' + s.days_after_sowing : '') + '</span><span class="right">' + statusBadge(s) + '</span></div>' +
                '<div class="mt-1">' + progressBar(p) + '</div>' +
                '<div class="nums">' +
                '<div><span>Germinated</span><b class="' + GC.pctCls(s.germination_pct) + '">' + GC.pct(s.germination_pct) + '</b></div>' +
                '<div><span>Failed</span><b class="pct-fail">' + GC.pct(fp) + '</b></div>' +
                '<div><span>Cavities</span><b>' + GC.int(s.cavities_checked) + '</b></div>' +
                '</div>' +
                '<div class="acts">' + actions(s, true) + '</div>' +
                '</div>';
        }).join(''));
    }

    /** Small bar: trays checked against the 10% minimum. */
    function progressBar(p) {
        var w = Math.min(100, p.done * 100 / p.min);
        return '<div class="gc-mini"><div class="gc-progress"><div class="bar' + (p.ready ? ' done' : '') + '" style="width:' + w + '%"></div></div>' +
            '<span>' + p.done + ' of ' + p.min + ' trays &middot; ' + p.pctOfTrays + '%' + (p.ready ? ' <i class="fa fa-check pct-good"></i>' : '') + '</span></div>';
    }

    function newCheck() {
        var op = openSession();
        if (op) { window.location.href = GC.sessionUrl(op.session_id); return; }
        var n = sessions.length ? Math.max.apply(null, sessions.map(function (s) { return Number(s.check_no); })) + 1 : 1;
        var L = lastDone();
        GC.confirm('Start check ' + n + ' of this order?', O.stockorder_no + ' - ' + O.product_name + '.' +
            (L ? ' Last finished: check ' + L.check_no + ' on day ' + L.days_after_sowing + ', ' + GC.pct(L.germination_pct).replace(/<[^>]+>/g, '') + '.' : '') +
            ' Photograph at least ' + O.min_trays + ' trays.', 'Start').then(function (ok) {
            if (!ok) { return; }
            GC.post({ action: 'session_create', stockorder_no: order, part: part, check_date: today() }).then(function (res) {
                window.location.href = GC.sessionUrl(res.data.session_id);
            }, function (msg, res) {
                if (res && res.status === 'exists' && res.data) { window.location.href = GC.sessionUrl(res.data.session_id); return; }
                GC.error(msg);
            });
        });
    }

    /** Add trays to a finished check: it is reopened first (the report then shows the check before it until this one is finished again). */
    function addToFinished(id) {
        var s = sessions.filter(function (x) { return Number(x.session_id) === Number(id); })[0];
        if (!s) { return; }
        GC.confirm('Add trays to check ' + s.check_no + '?', 'Check ' + s.check_no + ' is finished. It will be opened again so you can add trays. ' +
            'Finish it again when done; until then the report shows the check before it.', 'Open and add trays').then(function (ok) {
            if (!ok) { return; }
            GC.post({ action: 'session_reopen', session_id: s.session_id }).then(function () {
                window.location.href = GC.sessionUrl(s.session_id);
            }, GC.error);
        });
    }

    $(function () {
        if (!order) {
            $('#oInfo').html('<span class="pct-low">No order selected.</span>');
            $('#btnNewCheck').hide();
            return;
        }
        load();
        $('#btnNewCheck').on('click', newCheck);
        $('#oBody, #oCards').on('click', '.btn-more', function () { addToFinished($(this).data('id')); });
    });
})(jQuery, window.GC);
