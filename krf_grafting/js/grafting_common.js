/* New Grafting module: shared helpers (window.GF). */
(function ($) {
    'use strict';

    var GF = {
        ajaxUrl: 'ajax/grafting_ajax.php',
        projectid: function () { return $('.gf-page').data('projectid'); },

        post: function (data) {
            data.projectid = GF.projectid();
            return $.ajax({ url: GF.ajaxUrl, type: 'POST', data: data, dataType: 'json' })
                .then(function (r) {
                    if (!r || r.status !== 'success') {
                        return $.Deferred().reject((r && r.message) || 'Something went wrong.').promise();
                    }
                    return r;
                }, function (xhr) {
                    var msg = (xhr.responseJSON && xhr.responseJSON.message) || ('Server error (' + xhr.status + ').');
                    return $.Deferred().reject(msg).promise();
                });
        },

        esc: function (s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        },

        n: function (v) {
            v = Number(v) || 0;
            return v.toLocaleString('en-IN');
        },

        /** 2026-12-09 -> 09-12-2026 */
        d: function (s) {
            if (!s) { return ''; }
            var p = String(s).substr(0, 10).split('-');
            return p.length === 3 ? p[2] + '-' + p[1] + '-' + p[0] : s;
        },

        weekday: function (s) {
            var p = String(s).split('-');
            return ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][new Date(+p[0], +p[1] - 1, +p[2]).getDay()];
        },

        today: function () {
            var t = new Date();
            return t.getFullYear() + '-' + ('0' + (t.getMonth() + 1)).slice(-2) + '-' + ('0' + t.getDate()).slice(-2);
        },

        toast: function (msg, ok) {
            var $t = $('#gfToast');
            $t.stop(true, true).removeClass('ok err').addClass(ok === false ? 'err' : 'ok').text(msg).fadeIn(150);
            clearTimeout(GF._tt);
            GF._tt = setTimeout(function () { $t.fadeOut(300); }, ok === false ? 6000 : 3000);
        },

        /** Make the list as tall as the window allows (from its top down to the bottom of the screen). */
        /**
         * Striped card lists (user, 2026-12-06: every Grafting Process listing like the Grafting Plan cards).
         * A table with class gf-cards shows each row as a card; each cell gets its column heading as a label
         * (two-row headings joined: "Root plants · Sent"). Labels are set again whenever the page redraws the rows.
         */
        cards: function (table) {
            var heads = [], $t = $(table), grid = [];
            $t.find('thead tr').each(function (r) {
                grid[r] = grid[r] || [];
                var c = 0;
                $(this).children('th').each(function () {
                    while (grid[r][c] !== undefined) { c++; }
                    var cs = +this.colSpan || 1, rs = +this.rowSpan || 1, txt = $(this).text().trim();
                    for (var i = 0; i < rs; i++) {
                        grid[r + i] = grid[r + i] || [];
                        for (var j = 0; j < cs; j++) { grid[r + i][c + j] = { txt: txt, row: r }; }
                    }
                    c += cs;
                });
            });
            var cols = grid.length ? grid[0].length : 0;
            for (var c = 0; c < cols; c++) {
                var parts = [];
                grid.forEach(function (row) { var h = row[c]; if (h && h.txt && parts.indexOf(h.txt) < 0) { parts.push(h.txt); } });
                heads[c] = parts.join(' · ');
            }
            $t.children('tbody, tfoot').children('tr').each(function () {
                var c = 0, $tr = $(this), cells = $tr.children('td');
                $tr.toggleClass('gc-msg', cells.length === 1 && (+cells[0].colSpan || 1) >= cols - 1);
                cells.each(function () {
                    var cs = +this.colSpan || 1, label = heads[c] || '';
                    this.setAttribute('data-label', $tr.parent().is('tfoot') && (cs > 1 || /^total/i.test($(this).text().trim())) ? '' : label);
                    $(this).toggleClass('gc-sr', c === 0 && cs === 1 && /^sr\.?$/i.test(label))
                        .toggleClass('gc-act', !label && !$tr.hasClass('gc-msg'))
                        .toggleClass('gc-full', cs >= cols - 1);
                    c += cs;
                });
            });
        },

        fitTable: function () {
            var $w = $('.gf-table-wrap').filter(function () { return !$(this).find('table.gf-cards').length; });
            if (!$w.length) { return; }
            var top = $w[0].getBoundingClientRect().top + window.pageYOffset;
            $w.css('max-height', Math.max(420, window.innerHeight - top - 24) + 'px');
            // a second header row sits right under the first one
            $w.each(function () {
                var $r = $(this).find('thead tr');
                if ($r.length > 1) { $r.eq(1).find('th').css('top', $r.eq(0).outerHeight() + 'px'); }
            });
        },

        /** Download rows (array of arrays, first row = headings) as a CSV file Excel opens. */
        csv: function (name, rows) {
            var text = rows.map(function (r) {
                return r.map(function (c) {
                    c = String(c == null ? '' : c);
                    return /[",\n]/.test(c) ? '"' + c.replace(/"/g, '""') + '"' : c;
                }).join(',');
            }).join('\r\n');
            var blob = new Blob(['﻿' + text], { type: 'text/csv;charset=utf-8' });
            var a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = name;
            document.body.appendChild(a);
            a.click();
            setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
        }
    };

    window.GF = GF;
    $(function () {
        GF.fitTable();
        $(window).on('resize', GF.fitTable);
        // card lists: label the cells now and after every redraw of the rows
        $('table.gf-cards').each(function () {
            var t = this, busy = false;
            $(t).closest('.gf-table-wrap').addClass('gc-wrap').css('max-height', '');
            GF.cards(t);
            new MutationObserver(function () {
                if (busy) { return; }
                busy = true;
                setTimeout(function () { GF.cards(t); busy = false; }, 0);
            }).observe(t, { childList: true, subtree: true });
        });
    });
})(jQuery);
