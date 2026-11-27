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
    $(document).on('click', '.bdcCodes', function () { var r = shown[Number($(this).data('i'))]; if (r) showCodes(r); });
    $('#codesExport').on('click', function () {
        if (!codesRows.length) return;
        var lines = [['Sr.', 'Code', 'Order', 'Status', 'Bed', 'Dispatch date', 'Last verified']];
        codesRows.forEach(function (c, i) { lines.push([i + 1, c.barcode, c.stockorder_no, c.status, c.bed_no, fmtDate(c.due), fmtDate(c.bed_verifyat)]); });
        download('tray_codes_' + codesTitle.replace(/[^A-Za-z0-9-]+/g, '_') + '.csv', lines);
    });

    load();
})(jQuery);
