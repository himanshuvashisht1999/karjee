/* Report > Excel Order Check: the client's Excel order lines checked against the software orders. */
(function ($) {
    'use strict';

    var AJAX = 'ajax/excel_order_check_ajax.php';
    var rows = [], SHEETS = [], IMPORT = null, NODATE = 0;
    var TODAY = '', START = '', RANGE = { from: '', to: '' };
    var sort = { key: 'date', dir: 1 };
    var RES = { missing: 'Not in software', crop: 'Crop not in order', issue: 'Different', ok: 'OK', xlcancel: 'Cancelled in Excel' };
    var RES_ORDER = ['missing', 'crop', 'issue', 'ok', 'xlcancel'];
    var ISS = { cancelled: 'Cancelled in software', qty: 'Plants different', variety: 'Variety different', type: 'Plant type different', phone: 'Phone different' };

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function fmt(n) { return (Number(n) || 0).toLocaleString('en-IN'); }
    function money(n) { return '₹' + (Number(n) || 0).toLocaleString('en-IN', { minimumFractionDigits: 0, maximumFractionDigits: 2 }); }
    /** yyyy-mm-dd -> dd-mm-yy */
    function dmy(d) { return d ? d.slice(8, 10) + '-' + d.slice(5, 7) + '-' + d.slice(2, 4) : ''; }
    function many(n, word) { return fmt(n) + ' ' + word + (n === 1 ? '' : 's'); }
    /** Delivery OK column of the Excel says OK */
    /** Status of the line in the client Excel, from its Delivery OK and Sowing OK columns: { c: code, t: text } */
    var XS_ORDER = ['booked', 'ready', 'sown', 'other', 'delivered', 'cancelled'];
    function xlStatus(r) {
        var d = $.trim(r.del || ''), s = $.trim(r.sow || '');
        if (r.res === 'xlcancel' || /cancel/i.test(d) || /cancel/i.test(s)) return { c: 'cancelled', t: 'Cancelled' };
        if (/\bok\b/i.test(d)) return { c: 'delivered', t: 'Delivered' };
        if (d) return { c: 'other', t: d };                       // H, a date ... as written
        if (/\bok\b/i.test(s)) return { c: 'sown', t: 'Sowing OK' };
        if (/ready/i.test(s)) return { c: 'ready', t: 'Sowing ready' };
        if (s) return { c: 'other', t: 'Sowing: ' + s };
        return { c: 'booked', t: 'Booked' };            // nothing marked yet
    }
    /** All status columns of the Excel, for the tooltip and the download */
    function xlStatusTip(r) {
        return 'In the Excel: Delivery OK: ' + (r.del || '-') + ' · Sowing OK: ' + (r.sow || '-') + ' · Software update: ' + (r.swu || '-');
    }
    /** One bill of the Excel (bill no. + date + farmer) */
    function billKey(r) { return (r.bill || ('row' + r.id)) + '|' + r.date + '|' + (r.ph || r.farmer); }
    function notIn(r) { return r.res === 'missing' || r.res === 'crop'; }

    /* ---------- Filters ---------- */
    function matchShow(r, show) {
        switch (show) {
            case 'all': return true;
            case 'problems': return notIn(r) || r.res === 'issue';
            case 'notin': return notIn(r);
            case 'missing': case 'crop': case 'issue': case 'ok': case 'xlcancel': return r.res === show;
        }
        if (show.indexOf('iss:') === 0) return r.res === 'issue' && r.iss.indexOf(show.slice(4)) >= 0;
        return true;
    }
    function filtered(ignoreShow) {
        var q = $.trim($('#fSearch').val()).toLowerCase(), crop = $('#fCrop').val(), xs = $('#fXs').val(),
            show = ignoreShow ? 'all' : $('#fShow').val();
        // (booking dates are applied by the server)
        return rows.filter(function (r) {
            if (crop && r.crop.toUpperCase() !== crop) return false;
            if (xs && r.xs.c !== xs) return false;
            if (q && (r.farmer + ' ' + r.ph + ' ' + r.ph2 + ' ' + r.bill + ' ' + (r.sw ? r.sw.no : '')).toLowerCase().indexOf(q) < 0) return false;
            return matchShow(r, show);
        });
    }
    function fillCrops() {
        var crops = {}, cur = $('#fCrop').val(), html = '<option value="">All crops</option>';
        rows.forEach(function (r) { if (r.crop) crops[r.crop.toUpperCase()] = 1; });
        Object.keys(crops).sort().forEach(function (c) { html += '<option value="' + esc(c) + '">' + esc(c) + '</option>'; });
        $('#fCrop').html(html).val(crops[cur] ? cur : '');
    }

    /* ---------- Sorting ---------- */
    var COLS = [
        { k: 'sr', t: 'Sr.', cls: 'eoc-sr', tip: 'Serial no.' },
        { k: 'date', t: 'Bill no. / booking date', tip: 'Bill no. and booking date in the Excel' },
        { k: 'farmer', t: 'Farmer / phone', tip: 'Farmer name and phone number in the Excel' },
        { k: 'crop', t: 'Crop / variety' },
        { k: 'q', t: 'Plants', num: 1, tip: 'Total order in the Excel' },
        { k: 'amt', t: 'Amount (₹)', num: 1, tip: 'Total amount in the Excel, in rupees' },
        { k: 'xs', t: 'Excel status', tip: 'Status in the client Excel (Delivery OK, Sowing OK and Software update columns)' },
        { k: 'res', t: 'Problem' },
        { k: 'sw', t: 'Software order', tip: 'Order found in the software (plants, status)' }
    ];
    function sortVal(r, key) {
        switch (key) {
            case 'bill': return r.bill;
            case 'date': return r.date;
            case 'farmer': return r.farmer.toLowerCase();
            case 'crop': return r.crop.toLowerCase() + ' ' + r.variety.toLowerCase();
            case 'q': return r.q;
            case 'amt': return r.amt == null ? -1 : r.amt;
            case 'xs': return XS_ORDER.indexOf(r.xs.c);
            case 'res': return RES_ORDER.indexOf(r.res);
            case 'sw': return r.sw ? r.sw.no : '';
        }
        return '';
    }
    function cmp(x, y) { return x < y ? -1 : (x > y ? 1 : 0); }
    function doSort(list) {
        var k = sort.key, d = sort.dir;
        return list.sort(function (a, b) {
            // same value: by date, lines of one bill together, in Excel order
            return cmp(sortVal(a, k), sortVal(b, k)) * d || cmp(a.date, b.date) || cmp(billKey(a), billKey(b)) || (a.id - b.id);
        });
    }
    function headHtml() {
        return '<tr>' + COLS.map(function (c) {
            var cls = (c.cls || '') + (c.num ? ' num' : '') + (c.k !== 'sr' ? ' sortable' : '') +
                (c.k === sort.key ? (sort.dir > 0 ? ' sort-asc' : ' sort-desc') : '');
            return '<th class="' + cls + '" data-k="' + c.k + '"' +
                ' title="' + esc((c.tip ? c.tip + '. ' : '') + (c.k !== 'sr' ? 'Click to sort' : '')) + '">' + c.t + '</th>';
        }).join('') + '</tr>';
    }

    /* ---------- Render ---------- */
    function chip(code, text) { return '<span class="eoc-chip c-' + code + '">' + esc(text) + '</span>'; }
    /** Problem cell: what is wrong, with the software values that differ */
    function problemCell(r) {
        var chips = [], det = [], sw = r.sw || {};
        if (r.res === 'issue') r.iss.forEach(function (i) { chips.push(chip(i, ISS[i] || i)); });
        else chips.push(chip(r.res, RES[r.res] || r.res));
        if (r.res === 'issue' || r.res === 'xlcancel') {
            if (r.iss.indexOf('qty') >= 0 && sw.q != null) det.push('Software: ' + fmt(sw.q) + ' plants');
            if (r.iss.indexOf('variety') >= 0 && sw.variety) det.push('Software variety: ' + sw.variety);
            if (r.iss.indexOf('type') >= 0) det.push('Software: ' + (sw.g ? 'grafted' : 'normal'));
        }
        if (r.note) det.push(r.note);
        if (r.dup) chips.push('<span class="eoc-tag dup" title="' + esc(r.dup) + '">typed twice?</span>');
        var d = det.join(' · ');
        return '<td class="eoc-prob">' + chips.join(' ') + (d ? '<div class="eoc-det" title="' + esc(d) + '">' + esc(d) + '</div>' : '') + '</td>';
    }
    function swCell(r) {
        var sw = r.sw;
        if (!sw || !sw.no) return '<td class="eoc-swc eoc-small">-</td>';
        // one order no. per line, at most 2 (the rest in the tooltip)
        var nos = sw.no.split(', '), shown = nos.slice(0, 2).map(function (n) { return '<div class="eoc-ono">' + esc(n) + '</div>'; }).join('');
        if (nos.length > 2) shown += '<div class="eoc-sw">+' + (nos.length - 2) + ' more</div>';
        var tip = sw.farmer ? 'Software: ' + sw.farmer + (sw.mobile ? ' (' + sw.mobile + ')' : '') + ', booked ' + dmy(sw.date) + ', ' + sw.crop + ' ' + sw.variety
                            : (nos.length > 1 ? 'Orders of this farmer near this date: ' + sw.no : '');
        return '<td class="eoc-swc"' + (tip ? ' title="' + esc(tip) + '"' : '') + '>' + shown +
            (sw.q != null ? '<div class="eoc-sw">' + fmt(sw.q) + ' plants · ' + esc(sw.st) + '</div>' : '') + '</td>';
    }
    function sums(list) {
        var T = { n: list.length, q: 0, a: 0, bills: {} };
        list.forEach(function (r) { T.q += r.q; T.a += r.amt || 0; T.bills[billKey(r)] = 1; });
        T.nBills = Object.keys(T.bills).length;
        return T;
    }
    function render() {
        // Tiles: every filter except Show, so they don't change when a tile is clicked
        var base = filtered(true), A = sums(base),
            N = sums(base.filter(notIn)),
            I = base.filter(function (r) { return r.res === 'issue'; }),
            O = sums(base.filter(function (r) { return r.res === 'ok'; })),
            C = base.filter(function (r) { return r.res === 'xlcancel'; }),
            nCan = I.filter(function (r) { return r.iss.indexOf('cancelled') >= 0; }).length;
        $('#tAll').text(fmt(A.n));
        $('#tAllSub').text(many(A.nBills, 'bill') + ' · ' + fmt(A.q) + ' plants');
        $('#tNot').text(fmt(N.n));
        $('#tNotSub').text(many(N.nBills, 'bill') + ' · ' + fmt(N.q) + ' plants · ' + money(Math.round(N.a)));
        $('#tIss').text(fmt(I.length));
        $('#tIssSub').text(fmt(nCan) + ' cancelled in software');
        $('#tOk').text(fmt(O.n));
        $('#tOkSub').text(fmt(O.q) + ' plants');
        $('#tCan').text(fmt(C.length));
        var show = $('#fShow').val();
        $('.eoc-tiles .proc-tile.clickable').each(function () {
            var s = String($(this).data('show'));
            $(this).toggleClass('active', s === show || (s === 'issue' && show.indexOf('iss:') === 0) || (s === 'notin' && (show === 'missing' || show === 'crop')));
        });

        var list = doSort(filtered(false)), html = [], prev = null, grouped = sort.key === 'date' || sort.key === 'bill';
        $('#eocHead').html(headHtml());
        list.forEach(function (r, n) {
            var k = billKey(r), first = !grouped || k !== prev;
            prev = k;
            var cls = (first ? 'eoc-bfirst' : 'eoc-more') + (r.res === 'xlcancel' ? ' eoc-cancel' : '') + (notIn(r) ? ' eoc-notin' : '');
            html.push('<tr class="' + cls + '">' +
                '<td class="eoc-sr">' + (n + 1) + '</td>' +
                '<td class="eoc-bd" title="' + esc((SHEETS[r.sh] || '') + ', row ' + r.rn) + '"><div class="eoc-bill">' + esc(r.bill || '-') + '</div>' +
                    '<div class="eoc-sub">' + dmy(r.date) + '</div></td>' +
                // farmer name with the phone below it; crop with the variety below it
                '<td class="eoc-bd" title="' + esc(r.farmer + (r.place ? ', ' + r.place : '') + (r.ph ? '\nPhone: ' + r.ph : '') + (r.ph2 ? ', ' + r.ph2 : '')) + '">' +
                    '<div class="eoc-name">' + esc(r.farmer) + '</div><div class="eoc-sub">' + esc(r.ph || 'no phone') + (r.ph2 ? ' +1' : '') + '</div></td>' +
                '<td title="' + esc(r.crop + ' / ' + r.variety + (r.g ? ' (grafted)' : '')) + '"><div class="eoc-crop">' + esc(r.crop) + '</div>' +
                    '<div class="eoc-sub"><span class="eoc-var">' + esc(r.variety || '-') + '</span>' + (r.g ? '<span class="eoc-tag g">Grafted</span>' : '') + '</div></td>' +
                '<td class="num eoc-qty">' + fmt(r.q) + '</td>' +
                '<td class="num">' + (r.amt == null ? '<span class="eoc-small">-</span>' : fmt(r.amt)) + '</td>' +
                '<td class="eoc-xsc" title="' + esc(xlStatusTip(r)) + '"><span class="eoc-xs x-' + r.xs.c + '">' + esc(r.xs.t) + '</span>' +
                    (r.swu ? '<div class="eoc-sub">Software: ' + esc(r.swu) + '</div>' : '') + '</td>' +
                problemCell(r) + swCell(r) + '</tr>');
        });
        if (!html.length) {
            var msg = !IMPORT ? 'No Excel uploaded yet. Click "Upload new Excel".' : (rows.length ? 'No lines match these filters.' : 'No Excel lines booked in these dates.');
            html.push('<tr><td colspan="' + COLS.length + '" class="proc-empty">' + esc(msg) + '</td></tr>');
        }
        $('#eocBody').html(html.join(''));

        var S = sums(list);
        $('#eocFoot').html(list.length ? '<tr><td></td><td colspan="3">Total (' + many(S.n, 'line') + ' · ' + many(S.nBills, 'bill') + ')</td>' +
            '<td class="num">' + fmt(S.q) + '</td><td class="num">' + fmt(Math.round(S.a)) + '</td><td colspan="3"></td></tr>' : '');
        var bold = function (n, word) { return '<b>' + fmt(n) + '</b> ' + word + (n === 1 ? '' : 's'); };
        $('#fCount').html(bold(S.n, 'line') + ' &nbsp;·&nbsp; ' + bold(S.nBills, 'bill') + ' &nbsp;·&nbsp; <b>' + fmt(S.q) + '</b> plants &nbsp;·&nbsp; ' +
            '<span class="eoc-range">' + esc(rangeText()) + '</span>' + (window.eocAt ? ' &nbsp;·&nbsp; checked ' + window.eocAt : ''));
    }
    function rangeText() {
        if (!RANGE.from && !RANGE.to) return 'all booking dates';
        if (!RANGE.to) return 'booked from ' + dmy(RANGE.from);
        if (!RANGE.from) return 'booked up to ' + dmy(RANGE.to);
        return 'booked ' + dmy(RANGE.from) + ' to ' + dmy(RANGE.to);
    }
    function importText() {
        if (!IMPORT) return '<i class="fa fa-info-circle"></i> No Excel uploaded yet. Click <b>Upload new Excel</b> and choose the client\'s order list.';
        var at = IMPORT.at || '';
        return '<i class="fa fa-file-excel-o"></i> Excel: <b>' + esc(IMPORT.file) + '</b> &nbsp;·&nbsp; uploaded ' + dmy(at.slice(0, 10)) + ' ' + at.slice(11, 16) +
            (IMPORT.by ? ' by ' + esc(IMPORT.by) : '') + ' &nbsp;·&nbsp; <span title="' + esc(IMPORT.sheets) + '">' + fmt(IMPORT.rows) + ' lines</span>' +
            (IMPORT.first ? ', booked ' + dmy(IMPORT.first) + ' to ' + dmy(IMPORT.last) : '') +
            (NODATE ? ' &nbsp;·&nbsp; <span class="eoc-warn">' + many(NODATE, 'line') + ' without a booking date (not checked)</span>' : '');
    }

    /* ---------- Load / export ---------- */
    var loadNo = 0;
    function load() {
        var my = ++loadNo;
        $('#eocBody').html('<tr><td colspan="' + COLS.length + '" class="proc-empty">Checking the Excel against the software&hellip;</td></tr>');
        $('#fCount').text('Loading…');
        $.post(AJAX, { action: 'list', from: $('#fFrom').val() || '', to: $('#fTo').val() || '' }, null, 'json').done(function (res) {
            if (my !== loadNo) return;   // an older request (dates changed again since)
            if (!res || !res.ok) { fail((res && res.message) || 'Could not load the report.'); return; }
            rows = res.rows || [];
            rows.forEach(function (r) { r.xs = xlStatus(r); });
            SHEETS = res.sheets || [];
            IMPORT = res.import || null;
            NODATE = res.noDate || 0;
            TODAY = res.today || new Date().toISOString().slice(0, 10);
            START = res.start || START;
            RANGE = { from: res.from || '', to: res.to || '' };
            $('#fFrom').val(RANGE.from);   // show the range the server used
            $('#fTo').val(RANGE.to);
            var n = new Date();
            window.eocAt = ('0' + n.getHours()).slice(-2) + ':' + ('0' + n.getMinutes()).slice(-2);
            $('#eocImport').html(importText());
            fillCrops();
            render();
        }).fail(function (xhr) {
            if (my !== loadNo) return;
            fail((xhr.responseJSON && xhr.responseJSON.message) || 'Could not load the report. Please try again.');
        });
    }
    function fail(msg) {
        $('#eocHead').html(headHtml());
        $('#eocBody').html('<tr><td colspan="' + COLS.length + '" class="proc-empty">' + esc(msg) + '</td></tr>');
        $('#fCount').text('');
        $('#eocImport').html(importText());
    }
    function exportCsv() {
        var out = [['Sr. no.', 'Sheet', 'Sheet row', 'Bill no.', 'Booking date', 'Farmer name', 'Village / district', 'Phone number', 'Phone 2',
                    'Crop', 'Variety', 'Plant type', 'Plants', 'Amount', 'Expected delivery', 'Excel status', 'Delivery OK (Excel)', 'Sowing OK (Excel)', 'Software update (Excel)', 'Result', 'Differences',
                    'Software order no.', 'Software booking date', 'Software farmer', 'Software phone', 'Software crop', 'Software variety',
                    'Software plants', 'Software status', 'Details']];
        doSort(filtered(false)).forEach(function (r, n) {
            var sw = r.sw || {};
            out.push([n + 1, SHEETS[r.sh] || '', r.rn, r.bill, dmy(r.date), r.farmer, r.place, r.ph, r.ph2, r.crop, r.variety,
                      r.g ? 'Grafted' : 'Normal', r.q, r.amt == null ? '' : r.amt, dmy(r.due), r.xs.t, r.del, r.sow, r.swu, RES[r.res] || r.res,
                      r.iss.map(function (i) { return ISS[i] || i; }).join(', '), sw.no || '', dmy(sw.date || ''), sw.farmer || '',
                      sw.mobile || '', sw.crop || '', sw.variety || '', sw.q == null ? '' : sw.q, sw.st || '',
                      [r.note, r.dup].filter(Boolean).join('. ')]);
        });
        var csv = out.map(function (line) {
            return line.map(function (x) { x = x == null ? '' : String(x); return /[",\n]/.test(x) ? '"' + x.replace(/"/g, '""') + '"' : x; }).join(',');
        }).join('\r\n');
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
        a.download = 'excel_order_check_' + new Date().toISOString().slice(0, 10) + '.csv';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
    }

    /* ---------- Upload a new Excel ---------- */
    function upMsg(text, cls) { $('#upMsg').attr('class', 'eoc-up-msg' + (cls ? ' ' + cls : '')).html(text); }
    function upload() {
        var f = $('#upFile')[0].files[0];
        if (!f) { upMsg('Please choose the Excel file.', 'err'); return; }
        if (!/\.xlsx$/i.test(f.name)) { upMsg('Please choose an Excel .xlsx file.', 'err'); return; }
        if (IMPORT && !window.confirm('"' + f.name + '" will replace the Excel uploaded on ' + dmy((IMPORT.at || '').slice(0, 10)) +
            ' ("' + IMPORT.file + '"). Continue?')) return;
        var fd = new FormData();
        fd.append('action', 'import');
        fd.append('file', f);
        fd.append('by', $('#hidden_loginname').val() || '');
        $('#btnUpGo').prop('disabled', true);
        upMsg('<i class="fa fa-spinner fa-spin"></i> Reading the Excel&hellip; this takes a few seconds.', '');
        $.ajax({ url: AJAX, type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json' }).done(function (res) {
            if (!res || !res.ok) { upMsg(esc((res && res.message) || 'Could not import the Excel.'), 'err'); return; }
            // show the sheets read, so a wrong file is seen at once (the modal stays open)
            upMsg('Done: ' + fmt(res.import.rows) + ' lines read from: ' + esc(res.import.sheets) + '. The list below is checked again.', 'ok');
            $('#upFile').val('');
            load();
        }).fail(function (xhr) {
            upMsg(esc((xhr.responseJSON && xhr.responseJSON.message) || 'Could not import the Excel. Please try again.'), 'err');
        }).always(function () { $('#btnUpGo').prop('disabled', false); });
    }

    $(function () {
        var t;
        $('#fSearch').on('input', function () { clearTimeout(t); t = setTimeout(render, 200); });
        $('#fShow, #fCrop, #fXs').on('change', render);
        $('#fFrom, #fTo').on('change', function () {
            if ($('#fFrom').val() !== RANGE.from || $('#fTo').val() !== RANGE.to) load();
        });
        $('#btnClear').on('click', function () {
            $('#fSearch').val('');
            $('#fShow').val('problems');
            $('#fCrop, #fXs').val('');
            // back to 17-08-2026 .. today
            if (START) { $('#fFrom').val(START); $('#fTo').val(TODAY); }
            if ($('#fFrom').val() !== RANGE.from || $('#fTo').val() !== RANGE.to) load(); else render();
        });
        $('#btnReload').on('click', load);
        $('#btnExport').on('click', exportCsv);
        $('#btnUpload').on('click', function () {
            $('#upFile').val('');
            upMsg('', '');
            $('#uploadModal').modal('show');
        });
        $('#btnUpGo').on('click', upload);
        // Tiles: choose what to show (click again to go back to the problems)
        $('.eoc-tiles').on('click keydown', '.proc-tile.clickable', function (e) {
            if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
            e.preventDefault();
            var s = String($(this).data('show'));
            $('#fShow').val($(this).hasClass('active') ? 'problems' : s);
            render();
        });
        $('#eocHead').on('click', 'th.sortable', function () {
            var k = $(this).data('k');
            if (sort.key === k) sort.dir = -sort.dir;
            else { sort.key = k; sort.dir = ['q', 'amt'].indexOf(k) >= 0 ? -1 : 1; }
            render();
        });
        load();
    });
})(jQuery);
