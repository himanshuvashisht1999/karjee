/* Report > Product Wise Tracking: plants available to sell, crop -> variety -> batch -> bed. */
(function ($) {
    'use strict';

    var AJAX = 'ajax/product_wise_tracking_ajax.php';
    var STAGES = [
        { key: 'av_planned', label: 'To sow' },
        { key: 'av_sowing', label: 'Sowing' },
        { key: 'av_germ', label: 'Germination' },
        { key: 'av_poly', label: 'Polyhouse' },   // growing + ready to sell (grafted: root + scion seedling pairs)
        { key: 'av_graft', label: 'Grafted' }     // grafted plants after grafting
    ];
    function addPoly(r) { r.av_poly = (Number(r.av_growing) || 0) + (Number(r.av_ready) || 0); return r; }
    var all = [];
    var picked = {};        // stage key => true; none picked = all stages
    var openProducts = {};
    var shownProducts = [];

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function fmt(n) { return (Number(n) || 0).toLocaleString('en-IN'); }
    function numCell(n, cls) {
        n = Number(n) || 0;
        return '<td class="num ' + (cls || '') + (n === 0 ? ' zero' : '') + '">' + (n === 0 ? '-' : fmt(n)) + '</td>';
    }
    function fmtDate(d) {
        if (!d) return '';
        var p = d.split('-');
        if (p.length !== 3) return d;
        return p[2] + ' ' + ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][parseInt(p[1], 10) - 1] + ' ' + p[0].slice(2);
    }

    function activeStages() {
        var a = STAGES.filter(function (s) { return picked[s.key]; });
        return a.length ? a : STAGES;
    }
    function total(r, stages) {
        return stages.reduce(function (t, s) { return t + (Number(r[s.key]) || 0); }, 0);
    }
    function searchOk(r) {
        var crop = $('#fCrop').val(), variety = $('#fVariety').val(), type = $('#fType').val();
        if (type && r.type !== type) return false;
        if (crop && r.crop !== crop) return false;
        if (variety && r.variety !== variety) return false;
        var q = $.trim($('#fSearch').val()).toLowerCase();
        return !q || (r.crop + ' ' + r.variety + ' ' + r.product + ' ' + r.batch + ' ' + r.psono).toLowerCase().indexOf(q) >= 0;
    }

    /** Fill the Crop list once, and the Variety list for the chosen crop. */
    function fillCrops() {
        var crops = {}, type = $('#fType').val();
        all.forEach(function (r) { if (!type || r.type === type) crops[r.crop] = true; });
        var cur = $('#fCrop').val();
        $('#fCrop').html('<option value="">All crops</option>' + Object.keys(crops).sort().map(function (c) {
            return '<option value="' + esc(c) + '"' + (c === cur ? ' selected' : '') + '>' + esc(c) + '</option>';
        }).join(''));
        fillVarieties();
    }
    function fillVarieties() {
        var crop = $('#fCrop').val(), type = $('#fType').val(), cur = $('#fVariety').val(), list = {};
        all.forEach(function (r) { if ((!crop || r.crop === crop) && (!type || r.type === type)) list[r.variety] = r.crop; });
        var names = Object.keys(list).sort();
        $('#fVariety').html('<option value="">All varieties</option>' + names.map(function (v) {
            return '<option value="' + esc(v) + '"' + (v === cur ? ' selected' : '') + '>' + esc(v) + (crop ? '' : ' (' + esc(list[v]) + ')') + '</option>';
        }).join(''));
        if (cur && !list.hasOwnProperty(cur)) $('#fVariety').val('');
    }

    function render() {
        var stages = activeStages();
        var searched = all.filter(searchOk);

        // Stage buttons: available plants in each stage (for the search)
        STAGES.forEach(function (s) {
            $('#t_' + s.key).text(fmt(searched.reduce(function (t, r) { return t + (Number(r[s.key]) || 0); }, 0)));
        });
        var anyPicked = STAGES.some(function (s) { return picked[s.key]; });
        $('#osTiles').toggleClass('has-sel', anyPicked);
        $('#osTiles .proc-tile').each(function () { $(this).toggleClass('active', !!picked[$(this).data('stage')]); });
        $('#fStagesText').text(anyPicked ? stages.map(function (s) { return s.label; }).join(', ') : 'All stages');

        // Header
        $('#osHead').html('<th class="os-sr">Sr.</th><th>Crop</th><th>Variety / Batch</th><th>Sown on</th>' +
            stages.map(function (s) { return '<th class="num">' + s.label + '</th>'; }).join('') +
            '<th class="num os-open-h">Available to sell</th>');
        var cols = 5 + stages.length;

        // Rows: only batches with plants available in the chosen stages
        var rows = searched.filter(function (r) { return total(r, stages) > 0; });
        var byProd = {};
        rows.forEach(function (r) {
            // One row per crop + variety + plant type (the same variety on two rootstocks is one row)
            var key = r.crop + '|' + r.variety + '|' + r.type;
            if (!byProd[key]) byProd[key] = { productid: key, product: r.product, crop: r.crop, variety: r.variety, type: r.type, batches: [] };
            if (byProd[key].product.indexOf(r.product) < 0) byProd[key].product += ' / ' + r.product;
            byProd[key].batches.push(r);
        });
        var prods = Object.keys(byProd).map(function (k) {
            var p = byProd[k];
            p.sum = {};
            STAGES.forEach(function (s) { p.sum[s.key] = p.batches.reduce(function (t, b) { return t + (Number(b[s.key]) || 0); }, 0); });
            p.total = total(p.sum, stages);
            p.batches.sort(function (a, b) { return total(b, stages) - total(a, stages); });
            return p;
        }).sort(function (a, b) { return a.crop.localeCompare(b.crop) || b.total - a.total; });
        shownProducts = prods;

        var html = [];
        prods.forEach(function (p, i) {
            var isOpen = !!openProducts[p.productid];
            html.push('<tr class="os-prod' + (isOpen ? ' open' : '') + '" data-pid="' + esc(p.productid) + '">' +
                '<td class="os-sr">' + (i + 1) + '</td>' +
                '<td><span class="os-crop">' + esc(p.crop) + '</span></td>' +
                '<td class="os-name" title="' + esc(p.product) + '"><span class="os-caret"><i class="fa fa-caret-right"></i></span>' + esc(p.variety) +
                (p.type === 'Grafted' ? ' <span class="os-gtag">Grafted</span>' : '') +
                '<span class="os-sub">' + p.batches.length + ' batch' + (p.batches.length > 1 ? 'es' : '') + '</span></td><td></td>' +
                stages.map(function (s) { return numCell(p.sum[s.key]); }).join('') +
                numCell(p.total, 'os-open') + '</tr>');
            if (isOpen) {
                p.batches.forEach(function (b) {
                    var sown = b.sown_on ? fmtDate(b.sown_on) + '<span class="os-sub">' + b.age + ' days</span>'
                        : '<span class="os-sub" style="margin:0">' + (b.sow_plan ? 'to sow on ' + fmtDate(b.sow_plan) : 'not sown yet') + '</span>';
                    html.push('<tr class="os-batch" data-batch="' + esc(b.batch) + '"><td></td><td></td>' +
                        '<td class="os-name">' + esc(b.batch) + '</td><td>' + sown + '</td>' +
                        stages.map(function (s) { return numCell(b[s.key]); }).join('') +
                        numCell(total(b, stages), 'os-open') + '</tr>');
                });
            }
        });
        if (!html.length) html.push('<tr><td colspan="' + cols + '" class="proc-empty">No plants available for these stages.</td></tr>');
        $('#osBody').html(html.join(''));

        var grand = 0;
        $('#osFoot').html(prods.length ? '<tr><td></td><td>Total</td><td></td><td></td>' + stages.map(function (s) {
            var t = prods.reduce(function (a, p) { return a + p.sum[s.key]; }, 0);
            grand += t;
            return '<td class="num">' + fmt(t) + '</td>';
        }).join('') + '<td class="num">' + fmt(grand) + '</td></tr>' : '');

        $('#fCount').text(prods.length + ' varieties, ' + rows.length + ' batches' + (window.osCalcAt ? '  ·  updated ' + window.osCalcAt : ''));
        var anyClosed = prods.some(function (p) { return !openProducts[p.productid]; });
        $('#btnExpand').html('<i class="fa fa-list"></i> ' + (anyClosed ? 'Show all batches' : 'Hide all batches'));
    }

    function load() {
        $('#osBody').html('<tr><td colspan="9" class="proc-empty"><i class="fa fa-spinner fa-spin"></i> Loading open stock&hellip;</td></tr>');
        $('#osFoot').html('');
        $.post(AJAX, { action: 'list' }, null, 'json').done(function (res) {
            if (!res || !res.ok) { fail(res && res.message); return; }
            all = (res.rows || []).map(addPoly);
            window.osCalcAt = res.at || '';
            fillCrops();
            render();
        }).fail(function (xhr) { fail(xhr.responseJSON && xhr.responseJSON.message); });
    }
    function fail(msg) {
        $('#osBody').html('<tr><td colspan="9" class="proc-empty" style="color:#b91c1c">' + esc(msg || 'Could not load open stock. Please try again.') + '</td></tr>');
        $('#fCount').text('');
    }

    function openBatch(batch) {
        $('#batchTitle').text('Batch ' + batch);
        $('#batchSum').html('<i class="fa fa-spinner fa-spin"></i> Loading&hellip;');
        $('#bedBody').html('');
        $('#batchModal').modal('show');
        $.post(AJAX, { action: 'batch', batch: batch }, null, 'json').done(function (res) {
            if (!res || !res.ok || !res.batch) { $('#batchSum').text((res && res.message) || 'No data for this batch.'); return; }
            var b = addPoly(res.batch);
            $('#batchTitle').html('Batch ' + esc(b.batch) + ' <span class="os-sub" style="color:#fff">' + esc(b.crop) + ' &middot; ' + esc(b.variety) + '</span>');
            var boxes = STAGES.filter(function (s) { return b[s.key] > 0; }).map(function (s) {
                return '<div class="box"><div class="l">' + s.label + '</div><div class="v">' + fmt(b[s.key]) + '</div></div>';
            });
            boxes.push('<div class="box open"><div class="l">Available to sell</div><div class="v">' + fmt(total(b, STAGES)) + '</div></div>');
            var info = [];
            if (b.sown_on) info.push('Sown on ' + fmtDate(b.sown_on) + ' (' + b.age + ' days)');
            else if (b.sow_plan) info.push('To sow on ' + fmtDate(b.sow_plan));
            if (b.type === 'Grafted') {
                info.push('Grafted plant = 1 root + 1 scion. Not yet grafted: roots ' + fmt(b.roots) + ', scions ' + fmt(b.scions) +
                    ' (counted as ' + fmt(Math.min(b.roots, b.scions)) + ' plants)');
            }
            $('#batchSum').html(boxes.join('') + (info.length ? '<div class="os-sown">' + info.join('<br>') + '</div>' : ''));

            var beds = res.beds || [];
            $('#bedBody').html(beds.length ? beds.map(function (r, i) {
                return '<tr><td class="os-sr">' + (i + 1) + '</td><td>' + esc(r.stage) + '</td><td>' + esc(r.location) + '</td><td>' + esc(r.polyhouse) +
                    '</td><td>' + esc(r.bed) + '</td><td class="num">' + fmt(r.trays) + '</td><td class="num"><b>' + fmt(r.plants) + '</b></td></tr>';
            }).join('') : '<tr><td colspan="7" class="proc-empty">' + (b.av_planned ? 'Not sown yet.' : 'No trays found.') + '</td></tr>');
        }).fail(function () { $('#batchSum').text('Could not load the batch.'); });
    }

    function exportCsv() {
        var stages = activeStages();
        var lines = [['Crop', 'Variety', 'Product', 'Batch', 'Sown on'].concat(stages.map(function (s) { return s.label; })).concat(['Available to sell'])];
        all.filter(searchOk).filter(function (r) { return total(r, stages) > 0; })
            .sort(function (a, b) { return a.crop.localeCompare(b.crop) || a.variety.localeCompare(b.variety) || total(b, stages) - total(a, stages); })
            .forEach(function (r) {
                lines.push([r.crop, r.variety, r.product, r.batch, r.sown_on].concat(stages.map(function (s) { return r[s.key]; })).concat([total(r, stages)]));
            });
        var csv = lines.map(function (l) {
            return l.map(function (v) { v = v == null ? '' : String(v); return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }).join(',');
        }).join('\r\n');
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
        a.download = 'product_wise_tracking_' + new Date().toISOString().slice(0, 10) + '.csv';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
    }

    $(function () {
        var t;
        $('#fSearch').on('input', function () { clearTimeout(t); t = setTimeout(render, 200); });
        $('#btnClear').on('click', function () {
            picked = {}; $('#fSearch').val(''); $('#fType').val(''); $('#fCrop').val(''); fillCrops(); $('#fVariety').val('');
            render();
        });
        $('#fType').on('change', function () {
            var crop = $('#fCrop').val();
            fillCrops();
            if (crop && !$('#fCrop option').filter(function () { return this.value === crop; }).length) { $('#fCrop').val(''); fillVarieties(); }
            render();
        });
        $('#fCrop').on('change', function () { $('#fVariety').val(''); fillVarieties(); render(); });
        $('#fVariety').on('change', render);
        $('#btnReload').on('click', load);
        $('#btnExport').on('click', exportCsv);
        $('#btnExpand').on('click', function () {
            var anyClosed = shownProducts.some(function (p) { return !openProducts[p.productid]; });
            openProducts = {};
            if (anyClosed) shownProducts.forEach(function (p) { openProducts[p.productid] = true; });
            render();
        });
        $('#osTiles').on('click keypress', '.proc-tile', function (e) {
            if (e.type === 'keypress' && e.which !== 13) return;
            var k = $(this).data('stage');
            if (picked[k]) delete picked[k]; else picked[k] = true;
            render();
        });
        $('#osBody').on('click', 'tr.os-prod', function () {
            var pid = String($(this).data('pid'));
            if (openProducts[pid]) delete openProducts[pid]; else openProducts[pid] = true;
            render();
        });
        $('#osBody').on('click', 'tr.os-batch', function () { openBatch(String($(this).data('batch'))); });
        load();
    });
})(jQuery);
