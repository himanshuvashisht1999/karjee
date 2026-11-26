/* Germination Check: list of checks + "Start a check" popup */
(function ($, GC) {
    'use strict';

    var rows = [];
    var quick = '';          // tile filter: open / done / low / ''
    var picked = null;       // order picked in the popup
    var timer = null;

    function load() {
        var st = $('#fStatus').val();
        GC.post({ action: 'session_list', q: $('#fSearch').val(), status: st === 'all' ? 'any' : st, from: $('#fFrom').val(), to: $('#fTo').val() })
            .then(function (res) {
                rows = res.data.rows || [];
                GC.lowPct = Number(res.data.low_pct) || GC.lowPct;
                tiles();
                render();
            }, function (msg) {
                $('#listBody').html('<tr><td colspan="16" class="gc-empty">' + GC.esc(msg) + '</td></tr>');
            });
    }

    function isLow(r) { return r.status === 'Completed' && r.germination_pct !== null && Number(r.germination_pct) < GC.lowPct; }

    function tiles() {
        var open = 0, done = 0, low = 0, trays = 0, cav = 0, germ = 0;
        rows.forEach(function (r) {
            if (r.status === 'Open') { open++; }
            if (r.status === 'Completed') {
                done++;
                cav += Number(r.cavities_checked);
                germ += Number(r.germinated);
            }
            if (isLow(r)) { low++; }
            if (r.status !== 'Cancelled') { trays += Number(r.trays_checked); }
        });
        $('#tOpen').text(GC.int(open));
        $('#tDone').text(GC.int(done));
        $('#tLow').text(GC.int(low));
        $('#tTrays').text(GC.int(trays));
        $('#tAvg').html(cav > 0 ? GC.pct(GC.pctOf(germ, cav)) : '-');
    }

    function filtered() {
        return rows.filter(function (r) {
            if (quick === 'open') { return r.status === 'Open'; }
            if (quick === 'done') { return r.status === 'Completed'; }
            if (quick === 'low') { return isLow(r); }
            return true;
        });
    }

    function render() {
        var list = filtered();
        $('.gc-tile').removeClass('on');
        if (quick) { $('.gc-tile[data-quick="' + quick + '"]').addClass('on'); }
        $('#fCount').html('Showing <b>' + list.length + '</b> check' + (list.length === 1 ? '' : 's') + '. Tap a check to open it.');
        if (!list.length) {
            $('#listBody').html('<tr><td colspan="16" class="gc-empty">No checks found.</td></tr>');
            $('#listCards').html('<div class="gc-empty">No checks found.</div>');
            return;
        }
        var html = list.map(function (r, i) {
            var fpct = GC.pctOf(r.failed, r.cavities_checked);
            var short = Number(r.trays_checked) < Number(r.min_trays) && r.status === 'Open';
            return '<tr class="click" data-id="' + r.session_id + '">' +
                '<td class="num">' + (i + 1) + '</td>' +
                '<td class="mono"><b>' + GC.esc(r.session_no) + '</b> <span class="muted">#' + r.check_no + '</span></td>' +
                '<td>' + GC.date(r.check_date) + '</td>' +
                '<td class="mono">' + GC.esc(r.stockorder_no) + '</td>' +
                '<td>' + GC.esc(r.product_name) + '</td>' +
                '<td>' + (r.part_label ? GC.esc(r.part_label) : GC.dash) + '</td>' +
                '<td class="num">' + (r.days_after_sowing !== null ? r.days_after_sowing : GC.dash) + '</td>' +
                '<td class="num">' + GC.int(r.total_trays) + '</td>' +
                '<td class="num">' + GC.int(r.trays_checked) + ' <span class="muted">/ ' + GC.int(r.min_trays) + '</span>' +
                (short ? ' <i class="fa fa-exclamation-circle" style="color:#b45309" title="Fewer than the minimum trays"></i>' : '') + '</td>' +
                '<td class="num">' + GC.int(r.cavities_checked) + '</td>' +
                '<td class="num pct-good">' + GC.int(r.germinated) + '</td>' +
                '<td class="num pct-fail">' + GC.int(r.failed) + '</td>' +
                '<td class="num ' + GC.pctCls(r.germination_pct) + '">' + GC.pct(r.germination_pct) + '</td>' +
                '<td class="num pct-fail">' + GC.pct(fpct) + '</td>' +
                '<td>' + GC.statusBadge(r.status) + '</td>' +
                '<td>' + GC.esc(r.created_by) + '</td>' +
                '</tr>';
        }).join('');
        $('#listBody').html(html);
        // Phone: one card per check
        $('#listCards').html(list.map(function (r) {
            var fpct = GC.pctOf(r.failed, r.cavities_checked);
            return '<div class="gc-mcard click" data-id="' + r.session_id + '">' +
                '<div class="top"><b class="mono">' + GC.esc(r.stockorder_no) + '</b>' + (r.part_label ? ' <span class="muted">' + GC.esc(r.part_label) + '</span>' : '') +
                '<span class="right">' + GC.statusBadge(r.status) + '</span></div>' +
                '<div class="prod">' + GC.esc(r.product_name) + '</div>' +
                '<div class="meta">' + GC.esc(r.session_no) + ' &middot; ' + GC.date(r.check_date) +
                (r.days_after_sowing !== null ? ' &middot; day ' + r.days_after_sowing : '') + '</div>' +
                '<div class="nums">' +
                '<div><span>Trays</span><b>' + GC.int(r.trays_checked) + '/' + GC.int(r.min_trays) + '</b></div>' +
                '<div><span>Germinated</span><b class="' + GC.pctCls(r.germination_pct) + '">' + GC.pct(r.germination_pct) + '</b></div>' +
                '<div><span>Failed</span><b class="pct-fail">' + GC.pct(fpct) + '</b></div>' +
                '</div></div>';
        }).join(''));
    }

    function exportList() {
        var list = filtered();
        GC.downloadCsv('germination_checks.csv',
            ['Sr.', 'Check no', 'Check date', 'Order no', 'Client order', 'Product', 'Part', 'Days after sowing', 'Trays in order',
                'Minimum trays', 'Trays checked', 'Cavities checked', 'Germinated', 'Failed', 'Germination %', 'Failure %', 'Status', 'Started by'],
            list.map(function (r, i) {
                var g = r.germination_pct !== null ? Number(r.germination_pct).toFixed(1) : '';
                var f = Number(r.cavities_checked) > 0 ? (Number(r.failed) * 100 / Number(r.cavities_checked)).toFixed(1) : '';
                return [i + 1, r.session_no, GC.date(r.check_date), r.stockorder_no, r.psono, r.product_name, r.part_label,
                    r.days_after_sowing, r.total_trays, r.min_trays, r.trays_checked, r.cavities_checked, r.germinated, r.failed, g, f,
                    { Open: 'Open', Completed: 'Finished', Cancelled: 'Cancelled' }[r.status] || r.status, r.created_by];
            }));
    }

    /* ---------- Start a check ---------- */
    function orderBox(d) {
        var prev = (d.previous || []).map(function (p) {
            return '<div class="row-kv"><span>' + GC.esc(p.session_no) + ' (check ' + p.check_no + ', ' + GC.date(p.check_date) + ')</span><b>' +
                GC.pct(p.germination_pct) + ' &middot; ' + GC.esc({ Open: 'Open', Completed: 'Finished' }[p.status] || p.status) + '</b></div>';
        }).join('');
        var html = '<div class="gc-order-box">' +
            '<div class="row-kv"><span>Product</span><b>' + GC.esc(d.product_name) + '</b></div>' +
            (d.part_label ? '<div class="row-kv"><span>Part</span><b>' + GC.esc(d.part_label) + ' trays</b></div>' : '') +
            '<div class="row-kv"><span>Client order</span><b>' + GC.esc(d.psono || '-') + '</b></div>' +
            '<div class="row-kv"><span>Sown on</span><b>' + GC.date(d.sowing_date) + '</b></div>' +
            '<div class="row-kv"><span>Trays sown</span><b>' + GC.int(d.trays) + ' trays (' + GC.int(d.cavities) + ' cavities)</b></div>' +
            '<div class="row-kv"><span>Trays to check (minimum 10%)</span><b>' + GC.int(d.min_trays) + ' trays</b></div>' +
            (prev ? '<div class="mt-2 mb-1"><b>Earlier checks of this order</b></div>' + prev : '') +
            '</div>';
        if (d.open_session) {
            html += '<div class="gc-warn">Check <b>' + GC.esc(d.open_session.session_no) + '</b> of this order is still open. ' +
                '<a href="' + GC.esc(GC.sessionUrl(d.open_session.session_id)) + '">Continue that check</a> instead.</div>';
        }
        return html;
    }

    function initOrderPicker() {
        $('#nOrder').select2({
            dropdownParent: $('#newModal'),
            placeholder: 'Type order no, client order or product',
            allowClear: true,
            minimumInputLength: 0,
            ajax: {
                url: GC.url, type: 'POST', dataType: 'json', delay: 300,
                data: function (p) { return { action: 'orders_search', q: p.term || '' }; },
                processResults: function (res) { return { results: res && res.data ? res.data : [] }; }
            },
            templateResult: function (o) {
                if (!o.stockorder_no) { return o.text; }
                return $('<div>').append(
                    $('<div>').css('font-weight', 600).text(o.stockorder_no + (o.part_label ? ' (' + o.part_label + ')' : '')),
                    $('<div>').css({ fontSize: '12px' }).text(o.product_name + ' · sown ' + GC.date(o.sowing_date) + ' · ' + o.trays + ' trays')
                );
            }
        }).on('select2:select', function (e) {
            var o = e.params.data;
            picked = null;
            $('#nSave').prop('disabled', true);
            $('#nOrderBox').html('<div class="muted mt-2">Loading&hellip;</div>');
            GC.post({ action: 'order_info', stockorder_no: o.stockorder_no, part: o.part }).then(function (res) {
                picked = { stockorder_no: o.stockorder_no, part: o.part, info: res.data };
                $('#nOrderBox').html(orderBox(res.data));
                $('#nSave').prop('disabled', !!res.data.open_session);
            }, function (msg) {
                $('#nOrderBox').html('<div class="gc-warn">' + GC.esc(msg) + '</div>');
            });
        }).on('select2:clear', function () {
            picked = null;
            $('#nOrderBox').empty();
            $('#nSave').prop('disabled', true);
        });
    }

    function startCheck(e) {
        e.preventDefault();
        if (!picked) { return; }
        var date = $('#nDate').val();
        if (!date) { GC.error('Please pick the check date.'); return; }
        $('#nSave').prop('disabled', true).text('Starting…');
        GC.post({ action: 'session_create', stockorder_no: picked.stockorder_no, part: picked.part, check_date: date, remarks: $('#nRemarks').val() })
            .then(function (res) {
                window.location.href = GC.sessionUrl(res.data.session_id);
            }, function (msg, res) {
                $('#nSave').prop('disabled', false).text('Start check');
                if (res && res.status === 'exists' && res.data) {
                    GC.confirm('Check already open', msg, 'Open it').then(function (ok) {
                        if (ok) { window.location.href = GC.sessionUrl(res.data.session_id); }
                    });
                    return;
                }
                GC.error(msg);
            });
    }

    $(function () {
        initOrderPicker();
        load();

        $('#fSearch').on('input', function () { clearTimeout(timer); timer = setTimeout(load, 350); });
        $('#fStatus, #fFrom, #fTo').on('change', load);
        $('#btnClear').on('click', function () {
            $('#fSearch, #fFrom, #fTo').val('');
            $('#fStatus').val('');
            quick = '';
            load();
        });
        $('#btnExport').on('click', exportList);
        $('.gc-tile[data-quick]').on('click', function () {
            var q = $(this).data('quick') || '';
            quick = (q === 'all' || q === quick) ? '' : q;
            render();
        });
        $('#listBody, #listCards').on('click', '.click', function () {
            window.location.href = GC.sessionUrl($(this).data('id'));
        });

        $('#btnNew').on('click', function () {
            picked = null;
            $('#nOrder').val(null).trigger('change');
            $('#nOrderBox').empty();
            $('#nRemarks').val('');
            $('#nSave').prop('disabled', true).text('Start check');
            $('#newModal').modal('show');
        });
        $('#newModal').on('shown.bs.modal', function () { $('#nOrder').select2('open'); });
        $('#newForm').on('submit', startCheck);
    });
})(jQuery, window.GC);
/* Phone: show / hide the extra filters */
jQuery(function ($) {
    $('#btnMoreF').on('click', function () { $('.gc-filters').toggleClass('show-more'); });
});
/* "Training data for Roboflow" downloads the trays of the chosen check dates */
jQuery(function ($) {
    function trainingLink() {
        var q = $.param({ from: $('#fFrom').val() || '', to: $('#fTo').val() || '' });
        $('#btnTraining').attr('href', 'export_training.php?' + q);
    }
    $('#fFrom, #fTo').on('change', trainingLink);
    trainingLink();
});
