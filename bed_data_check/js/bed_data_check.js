/* Bed Data Check: lists tray records in beds that are probably wrong (read only). */
(function ($) {
    'use strict';

    var AJAX = 'ajax/bed_data_check_ajax.php';
    var data = null;
    var tab = 'old';
    var shown = [];
    var phNames = {};
    var codesRows = [], codesTitle = '';

    var HELP = {
        old: '<b>What it is:</b> trays still recorded in a bed although their dispatch date passed long ago. <b>What to do:</b> go to the bed. If the trays are gone, they were dispatched, removed or dead without being updated: correct them. If they are still there, update their stage or dispatch date.',
        unverified: '<b>What it is:</b> trays that reached the polyhouse 2 or more days ago but were never scanned in Bed Verification. Their bed is only a guess, so they may be in another bed. <b>What to do:</b> scan them in "Physical Verification of Tray for Bed".',
        overfull: '<b>What it is:</b> beds with more trays on record than they can hold, so some of these records must be wrong. Capacity is the largest capacity set for the bed. <b>What to do:</b> count the trays in the bed and verify them; the extra records are usually old or unverified trays (see the columns).',
        other: '<b>What it is:</b> trays with no bed, with a bed name that does not exist in that polyhouse, or with a blank status (broken record). <b>What to do:</b> find the trays and verify them into the right bed, or fix the polyhouse bed list.'
    };

    var COLS = {
        old: [
            ['ph', 'Polyhouse'], ['bed_no', 'Bed'], ['stockorder_no', 'Order'], ['productname', 'Product'], ['status', 'Status'],
            ['trays', 'Trays', 'num'], ['sown', 'Sown', 'date'], ['due', 'Dispatch date', 'date'], ['days_late', 'Days late', 'num late'],
            ['verified', 'Verified', 'num'], ['last_verify', 'Last verified', 'date'], ['_codes', '']
        ],
        unverified: [
            ['ph', 'Polyhouse'], ['bed_no', 'Bed (guess)'], ['stockorder_no', 'Order'], ['productname', 'Product'],
            ['trays', 'Trays', 'num'], ['arrived', 'Arrived', 'date'], ['days_waiting', 'Days waiting', 'num late'], ['due', 'Dispatch date', 'date'], ['_codes', '']
        ],
        overfull: [
            ['ph', 'Polyhouse'], ['bed_no', 'Bed'], ['capacity', 'Capacity', 'num'], ['trays', 'On record', 'num'], ['over', 'Extra', 'num late'],
            ['unverified', 'Not verified', 'num'], ['old_trays', 'Old (15+ days late)', 'num'], ['orders', 'Orders', 'wrap'], ['_codes', '']
        ],
        other: [
            ['problem', 'Problem', 'badge'], ['ph', 'Polyhouse'], ['bed_no', 'Bed'], ['stockorder_no', 'Order'], ['productname', 'Product'],
            ['status', 'Status'], ['trays', 'Trays', 'num'], ['due', 'Dispatch date', 'date'], ['last_update', 'Last update', 'date'], ['_codes', '']
        ]
    };

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function fmt(n) { return (Number(n) || 0).toLocaleString('en-IN'); }
    function fmtDate(d) {
        if (!d || String(d).indexOf('0000') === 0) return '';
        var p = String(d).slice(0, 10).split('-');
        if (p.length !== 3) return d;
        return p[2] + ' ' + ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][parseInt(p[1], 10) - 1] + ' ' + p[0].slice(2);
    }
    function orderType(so) {
        so = String(so || '').toUpperCase();
        if (so.indexOf('KFP') === 0) return 'KFP';
        if (so.indexOf('RSO') === 0) return 'RSO';
        return 'other';
    }
    function post(params) {
        return $.ajax({ url: AJAX, type: 'POST', data: params, dataType: 'json' }).then(function (r) {
            if (!r || !r.ok) return $.Deferred().reject({ message: (r && r.message) || 'Request failed.' });
            return r;
        }, function (x) {
            return $.Deferred().reject({ message: (x.responseJSON && x.responseJSON.message) || 'Network error. Please try again.' });
        });
    }
    function warn(m) { if (window.Swal) Swal.fire({ icon: 'warning', title: 'Check', html: m }); else alert(m); }

    function load() {
        $('#bdcCount').text('Loading…');
        $('#bdcBody').html('<tr><td class="proc-empty">Loading&hellip;</td></tr>');
        post({ action: 'load', polyhouseid: $('#fPh').val() || 0, days: $('#fDays').val() }).then(function (r) {
            data = r;
            phNames = r.polyhouses || {};
            if ($('#fPh option').length <= 1) {
                Object.keys(phNames).forEach(function (id) { $('#fPh').append($('<option>').val(id).text(phNames[id])); });
            }
            ['old', 'unverified', 'overfull', 'other'].forEach(function (k) {
                (r[k] || []).forEach(function (row) { row.ph = phNames[row.polyhouseid] || ('PH ' + row.polyhouseid); });
            });
            render();
        }, function (e) {
            $('#bdcCount').text(e.message);
            $('#bdcBody').html('<tr><td class="proc-empty">' + esc(e.message) + '</td></tr>');
        });
    }

    function filtered(k) {
        var type = $('#fType').val();
        var q = $.trim($('#fSearch').val()).toLowerCase();
        return (data[k] || []).filter(function (r) {
            if (type) {
                if (k === 'overfull') {
                    var any = String(r.orders || '').split(', ').some(function (o) { return orderType(o) === type; });
                    if (!any) return false;
                } else if (orderType(r.stockorder_no) !== type) return false;
            }
            if (q) {
                var hay = [r.ph, r.bed_no, r.stockorder_no, r.productname, r.orders, r.status, r.problem].join(' ').toLowerCase();
                if (hay.indexOf(q) < 0) return false;
            }
            return true;
        });
    }

    function render() {
        if (!data) return;
        ['old', 'unverified', 'overfull', 'other'].forEach(function (k) {
            var rows = filtered(k);
            var n = k === 'overfull' ? rows.length : rows.reduce(function (s, r) { return s + (Number(r.trays) || 0); }, 0);
            $('#c_' + k).text(fmt(n) + (k === 'overfull' ? ' beds' : ' trays'));
        });
        $('#bdcTabs .proc-tile').removeClass('active').filter('[data-tab="' + tab + '"]').addClass('active');
        $('#fDaysWrap').toggle(tab === 'old');
        $('#bdcHelp').html(HELP[tab]);

        var cols = COLS[tab];
        $('#bdcHead').html('<th class="bdc-no">Sr.</th>' + cols.map(function (c) {
            return '<th class="' + (c[2] && c[2].indexOf('num') >= 0 ? 'num' : '') + '">' + esc(c[1]) + '</th>';
        }).join(''));

        shown = filtered(tab);
        // one polyhouse chosen: list it bed by bed (Bed-1, Bed-2 ... Bed-10), then order no.
        if ($('#fPh').val() !== '0') {
            shown.sort(function (a, b) {
                return natCmp(a.bed_no, b.bed_no) || natCmp(a.stockorder_no, b.stockorder_no) || natCmp(a.status, b.status);
            });
        }
        if (!shown.length) {
            $('#bdcBody').html('<tr><td colspan="' + (cols.length + 1) + '" class="proc-empty">Nothing found. This list is clean for the chosen filters.</td></tr>');
        } else {
            $('#bdcBody').html(shown.map(function (r, i) {
                return '<tr><td class="bdc-no">' + (i + 1) + '</td>' + cols.map(function (c) {
                    var key = c[0], kind = c[2] || '', v = r[key];
                    if (key === '_codes') return '<td class="num"><button type="button" class="btn btn-light btn-sm bdcCodes" data-i="' + i + '">Tray codes</button></td>';
                    if (kind === 'date') return '<td>' + esc(fmtDate(v)) + '</td>';
                    if (kind.indexOf('num') >= 0) {
                        var n = Number(v) || 0;
                        return '<td class="num' + (kind.indexOf('late') >= 0 && n > 0 ? ' bdc-late' : '') + (n === 0 ? ' zero' : '') + '">' + (n === 0 ? '-' : fmt(n)) + '</td>';
                    }
                    if (kind === 'badge') return '<td><span class="proc-badge cancelled">' + esc(v) + '</span></td>';
                    if (key === 'status' && v === '') return '<td><span class="proc-badge cancelled">blank</span></td>';
                    if (key === 'bed_no' && v === '') return '<td><span class="proc-badge cancelled">no bed</span></td>';
                    if (kind === 'wrap') return '<td class="bdc-wrapcell">' + esc(v) + '</td>';
                    return '<td' + (key === 'bed_no' || key === 'stockorder_no' ? ' class="name"' : '') + '>' + esc(v) + '</td>';
                }).join('') + '</tr>';
            }).join(''));
        }
        var trays = shown.reduce(function (s, r) { return s + (Number(r.trays) || 0); }, 0);
        $('#bdcCount').html('<b>' + fmt(shown.length) + '</b> rows, <b>' + fmt(trays) + '</b> trays on record. Updated ' + esc(data.at) + '.');
    }

    /* ---------- Tray codes of one row ---------- */
    function showCodes(r) {
        var f = { polyhouseid: r.polyhouseid, bed_no: r.bed_no };
        if (tab !== 'overfull') { f.stockorder_no = r.stockorder_no; f.status = r.status; }
        codesTitle = r.ph + ' ' + (r.bed_no || '(no bed)') + (r.stockorder_no ? ' - ' + r.stockorder_no : '');
        $('#codesTitle').text(codesTitle);
        $('#codesInfo').text('Loading…');
        $('#codesBody').html('');
        $('#codesModal').modal('show');
        post({ action: 'codes', check: tab, filter: JSON.stringify(f), days: $('#fDays').val() }).then(function (res) {
            codesRows = res.codes;
            $('#codesInfo').html('<b>' + fmt(codesRows.length) + '</b> tray codes' + (codesRows.length >= 3000 ? ' (first 3,000 only)' : '') + '.');
            $('#codesBody').html(codesRows.map(function (c, i) {
                return '<tr><td class="bdc-no">' + (i + 1) + '</td><td class="name font-monospace">' + esc(c.barcode) + '</td><td>' + esc(c.stockorder_no) +
                    '</td><td>' + (c.status === '' ? '<span class="proc-badge cancelled">blank</span>' : esc(c.status)) + '</td><td>' + esc(c.bed_no || '') +
                    '</td><td>' + esc(fmtDate(c.due)) + '</td><td>' + esc(fmtDate(c.bed_verifyat)) + '</td></tr>';
            }).join('') || '<tr><td colspan="7" class="proc-empty">No codes.</td></tr>');
        }, function (e) { $('#codesInfo').text(e.message); });
    }

    /* ---------- Excel (CSV) ---------- */
    function csvCell(v) { v = String(v == null ? '' : v); return /[",\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; }
    function download(name, lines) {
        var blob = new Blob(['﻿' + lines.map(function (l) { return l.map(csvCell).join(','); }).join('\r\n')], { type: 'text/csv;charset=utf-8' });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = name;
        document.body.appendChild(a);
        a.click();
        setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
    }
    function exportList() {
        if (!shown.length) { warn('Nothing to download.'); return; }
        var cols = COLS[tab].filter(function (c) { return c[0] !== '_codes'; });
        var lines = [['Sr.'].concat(cols.map(function (c) { return c[1]; }))];
        shown.forEach(function (r, i) {
            lines.push([i + 1].concat(cols.map(function (c) { return c[2] === 'date' ? fmtDate(r[c[0]]) : r[c[0]]; })));
        });
        download('bed_data_check_' + tab + '.csv', lines);
    }

    /* ---------- PDF: one section per polyhouse, beds in order (Bed-1, Bed-2 ... Bed-10) ---------- */
    var TAB_NAME = {
        old: 'Old trays still in bed',
        unverified: 'Bed not verified (2+ days)',
        overfull: 'Beds over capacity',
        other: 'No bed / wrong bed / blank status'
    };
    function natCmp(a, b) {
        a = String(a == null ? '' : a); b = String(b == null ? '' : b);
        if (a === '' && b !== '') return 1;          // no bed at the end
        if (b === '' && a !== '') return -1;
        return a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' });
    }
    function loadScript(src) {
        return new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = src; s.onload = resolve; s.onerror = function () { reject(new Error('Could not load ' + src)); };
            document.head.appendChild(s);
        });
    }
    function pdfReady() {
        var J = window.jspdf && window.jspdf.jsPDF;
        try { return J && typeof new J().autoTable === 'function' ? J : null; } catch (e) { return null; }
    }
    // The footer loads two different jsPDF copies; load a known pair when the working one is not there.
    function ensurePdf() {
        var J = pdfReady();
        if (J) return Promise.resolve(J);
        return loadScript('https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js')
            .then(function () { return loadScript('https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js'); })
            .then(function () {
                var K = pdfReady();
                if (!K) throw new Error('PDF library did not load.');
                return K;
            });
    }

    function exportPdf() {
        if (!data) return;
        if (!shown.length) { warn('Nothing to download.'); return; }
        var $b = $('#btnPdf').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> PDF');
        ensurePdf().then(function (JsPDF) {
            var cols = COLS[tab].filter(function (c) { return c[0] !== '_codes' && c[0] !== 'ph'; });
            var numIdx = [];
            cols.forEach(function (c, i) { if ((c[2] || '').indexOf('num') >= 0) numIdx.push(i + 1); });

            // group by polyhouse (in name order), beds ascending inside
            var groups = {};
            shown.forEach(function (r) { (groups[r.ph] = groups[r.ph] || []).push(r); });
            var phs = Object.keys(groups).sort(natCmp);

            var doc = new JsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
            var pageW = doc.internal.pageSize.getWidth();
            var filt = [];
            if ($('#fPh').val() !== '0') filt.push($('#fPh option:selected').text());
            if (tab === 'old') filt.push('Dispatch date passed by ' + $('#fDays option:selected').text().toLowerCase());
            if ($('#fType').val()) filt.push($('#fType option:selected').text());
            if ($.trim($('#fSearch').val())) filt.push('Search: ' + $.trim($('#fSearch').val()));
            var printed = new Date().toLocaleString('en-IN', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

            phs.forEach(function (ph, gi) {
                if (gi > 0) doc.addPage();
                var rows = groups[ph].slice().sort(function (a, b) {
                    return natCmp(a.bed_no, b.bed_no) || natCmp(a.stockorder_no, b.stockorder_no) || natCmp(a.status, b.status);
                });
                var trays = rows.reduce(function (s, r) { return s + (Number(r.trays) || 0); }, 0);

                doc.setFont('helvetica', 'bold'); doc.setFontSize(14); doc.setTextColor(17, 24, 39);
                doc.text('Bed Data Check - ' + TAB_NAME[tab], 12, 13);
                doc.setFontSize(12); doc.setTextColor(46, 125, 50);
                doc.text(ph, 12, 20);
                doc.setFont('helvetica', 'normal'); doc.setFontSize(9); doc.setTextColor(55, 65, 81);
                doc.text(rows.length + ' rows, ' + trays.toLocaleString('en-IN') + ' trays on record. Beds in order.' +
                    (filt.length ? '  Filters: ' + filt.join(', ') : ''), 12, 25.5);
                doc.text('Printed ' + printed, pageW - 12, 13, { align: 'right' });

                doc.autoTable({
                    startY: 29,
                    head: [['Sr.'].concat(cols.map(function (c) { return c[1]; })).concat(['Checked'])],
                    body: rows.map(function (r, i) {
                        return [i + 1].concat(cols.map(function (c) {
                            var v = r[c[0]], kind = c[2] || '';
                            if (kind === 'date') return fmtDate(v);
                            if (kind.indexOf('num') >= 0) { var n = Number(v) || 0; return n ? n.toLocaleString('en-IN') : '-'; }
                            if (c[0] === 'bed_no' && v === '') return 'no bed';
                            if (c[0] === 'status' && v === '') return 'blank';
                            return v == null ? '' : String(v);
                        })).concat(['']);
                    }),
                    theme: 'grid',
                    styles: { font: 'helvetica', fontSize: 8, cellPadding: 1.6, textColor: [17, 24, 39], lineColor: [209, 213, 219], lineWidth: 0.1, overflow: 'linebreak' },
                    headStyles: { fillColor: [46, 125, 50], textColor: 255, fontStyle: 'bold' },
                    alternateRowStyles: { fillColor: [243, 248, 243] },
                    columnStyles: (function () {
                        var s = { 0: { cellWidth: 9, halign: 'right' } };
                        numIdx.forEach(function (i) { s[i] = { halign: 'right' }; });
                        var bedIdx = cols.findIndex(function (c) { return c[0] === 'bed_no'; });
                        if (bedIdx >= 0) s[bedIdx + 1] = { fontStyle: 'bold' };
                        s[cols.length + 1] = { cellWidth: 16 };
                        return s;
                    })(),
                    margin: { left: 12, right: 12, top: 14, bottom: 12 },
                    didDrawPage: function () {
                        doc.setFontSize(8); doc.setTextColor(107, 114, 128);
                        doc.text(ph + ' - ' + TAB_NAME[tab], 12, doc.internal.pageSize.getHeight() - 6);
                    }
                });
            });

            var total = doc.internal.getNumberOfPages();
            for (var p = 1; p <= total; p++) {
                doc.setPage(p);
                doc.setFontSize(8); doc.setTextColor(107, 114, 128);
                doc.text('Page ' + p + ' of ' + total, pageW - 12, doc.internal.pageSize.getHeight() - 6, { align: 'right' });
            }
            var phPart = $('#fPh').val() !== '0' ? $('#fPh option:selected').text() : 'all_polyhouses';
            doc.save(('bed_data_check_' + tab + '_' + phPart).replace(/[^A-Za-z0-9_-]+/g, '_') + '.pdf');
        }).catch(function (e) {
            warn(esc((e && e.message) || 'PDF could not be made.'));
        }).then(function () {
            $b.prop('disabled', false).html('<i class="fa fa-file-pdf-o"></i> PDF');
        });
    }

    /* ---------- Events ---------- */
    $('#bdcTabs').on('click keydown', '.proc-tile', function (e) {
        if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
        tab = $(this).data('tab');
        render();
    });
    $('#fPh, #fDays').on('change', load);
    $('#fType').on('change', render);
    $('#fSearch').on('input', render);
    $('#btnReload').on('click', load);
    $('#btnExport').on('click', exportList);
    $('#btnPdf').on('click', exportPdf);
    $(document).on('click', '.bdcCodes', function () { var r = shown[Number($(this).data('i'))]; if (r) showCodes(r); });
    $('#codesExport').on('click', function () {
        if (!codesRows.length) return;
        var lines = [['Sr.', 'Code', 'Order', 'Status', 'Bed', 'Dispatch date', 'Last verified']];
        codesRows.forEach(function (c, i) { lines.push([i + 1, c.barcode, c.stockorder_no, c.status, c.bed_no, fmtDate(c.due), fmtDate(c.bed_verifyat)]); });
        download('tray_codes_' + codesTitle.replace(/[^A-Za-z0-9-]+/g, '_') + '.csv', lines);
    });

    load();
})(jQuery);
