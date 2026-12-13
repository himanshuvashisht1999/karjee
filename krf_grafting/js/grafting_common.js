/* New Grafting module: shared helpers (window.GF). */
(function ($) {
    'use strict';

    var GF = {
        ajaxUrl: 'ajax/grafting_ajax.php',
        projectid: function () { return $('.gf-page').data('projectid'); },

        // lists: only the newest request of each shows (quick clicks on the week arrows must not show an older week)
        latestOnly: ['stage_list', 'stage_beds', 'plan', 'demands', 'loading_list', 'done_list', 'report', 'bonus_report', 'recv_list', 'send_list', 'labour_list', 'sticker_list'],
        _seq: {},

        post: function (data) {
            data.projectid = GF.projectid();
            var act = data.action, seq = GF._seq[act] = (GF._seq[act] || 0) + 1;
            var stale = function () { return GF.latestOnly.indexOf(act) >= 0 && GF._seq[act] !== seq; };
            return $.ajax({ url: GF.ajaxUrl, type: 'POST', data: data, dataType: 'json' })
                .then(function (r) {
                    if (stale()) { return $.Deferred().promise(); }   // an older answer: never shown
                    if (!r || r.status !== 'success') {
                        return $.Deferred().reject((r && r.message) || 'Something went wrong.').promise();
                    }
                    return r;
                }, function (xhr) {
                    if (stale()) { return $.Deferred().promise(); }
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

        /**
         * Short grafted product name (user, 2026-12-10), same as PHP gf_graft_name:
         * "Grafted-WATERMELON, Candy (SAHARA)" -> {crop: WATERMELON, root: SAHARA, scion: Candy, text: "WATERMELON (Root: SAHARA · Scion: Candy)"}.
         * Root / scion seed names from the server (root_name / scion_name) win over the product name parts.
         */
        graftName: function (product, root, scion) {
            var p = String(product || '').replace(/^\s*grafted\s*[-:]?\s*/i, '').trim();
            var m = p.match(/\(([^)]*)\)\s*$/), pRoot = m ? m[1].trim() : '';
            p = p.replace(/\([^)]*\)\s*$/, '').trim();
            var i = p.indexOf(','), crop = (i >= 0 ? p.slice(0, i) : p).trim() || p, pScion = i >= 0 ? p.slice(i + 1).trim() : '';
            root = root || pRoot; scion = scion || pScion;
            var bits = [];
            if (root) { bits.push('Root: ' + root); }
            if (scion) { bits.push('Scion: ' + scion); }
            return { crop: crop, root: root, scion: scion, text: crop + (bits.length ? ' (' + bits.join(' · ') + ')' : '') };
        },
        /** Product cell HTML: crop in bold (cell style), "(Root: X · Scion: Y)" smaller. x = row with product_name (+ crop / root_name / scion_name). */
        pname: function (x) {
            var g = GF.graftName(x.product_name || x.display_name || '', x.root_name, x.scion_name), bits = [];
            if (!g.crop) { return GF.esc(x.product_name || ''); }
            if (g.root) { bits.push('Root: ' + GF.esc(g.root)); }
            if (g.scion) { bits.push('Scion: ' + GF.esc(g.scion)); }
            return GF.esc(g.crop) + (bits.length ? ' <span class="gp-rs">(' + bits.join(' · ') + ')</span>' : '');
        },
        /** Plain short name (title, search, Download). */
        ptext: function (x) { return x.display_name || GF.graftName(x.product_name, x.root_name, x.scion_name).text; },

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

        /*
         * Month + week date filter (user, 2026-12-07: on every grafting page, like the Production Sowing Schedule).
         * Opt in with <input id="fFrom" data-wf="..."> next to #fTo. data-wf lists extra choices shown first:
         *   all = All dates (both empty), today = Today, last30 = Last 30 days, onward = Today onwards (from today, no end).
         * Weeks run Monday to Sunday; a month lists every week that has a day in it, plus "Whole month" and "Custom dates…"
         * (which shows the From / To boxes). The arrows move one week and roll into the next / previous month by themselves.
         * #fFrom / #fTo stay the page's real dates: a choice sets them and fires 'change' on #fTo once; when the page's own
         * code sets them (Clear filters etc.) the month / week lists follow.
         */
        weekFilter: function () {
            var $f = $('#fFrom[data-wf]'), $t = $('#fTo');
            if (!$f.length || !$t.length) { return; }
            var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
            var QUICK = { all: 'All dates', today: 'Today', last30: 'Last 30 days', onward: 'Today onwards' };
            var extra = String($f.data('wf') || '').split(',').filter(function (k) { return QUICK[k]; });
            var busy = false, tm = null;

            function ymd(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
            function toDate(s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }
            function plus(s, n) { var d = toDate(s); d.setDate(d.getDate() + n); return ymd(d); }
            function monday(s) { var d = toDate(s), w = d.getDay(); d.setDate(d.getDate() - (w === 0 ? 6 : w - 1)); return ymd(d); }
            function quick(k) {
                var t = GF.today();
                return { all: ['', ''], today: [t, t], last30: [plus(t, -30), t], onward: [t, ''] }[k];
            }
            function range(v) {   // option value -> [from, to]
                if (v.indexOf('q:') === 0) { return quick(v.substr(2)); }
                return v.substr(2).split('|');
            }

            // the boxes: Select month + Select week with arrows, before From (From / To show only for Custom dates)
            var $ff = $f.closest('.gf-field'), $tf = $t.closest('.gf-field');
            var $m = $('<div class="gf-field gf-wk-month"><label for="fMonth">Select month</label><select class="form-control" id="fMonth"></select></div>');
            var $w = $('<div class="gf-field gf-wk-weekf"><label for="fWeek">Select week </label><div class="gf-wk">' +
                '<select class="form-control" id="fWeek"></select>' +
                '<button type="button" class="btn gf-wk-prev" id="btnPrevWeek" title="Previous week"><i class="fa fa-chevron-left"></i></button>' +
                '<button type="button" class="btn gf-wk-next" id="btnNextWeek" title="Next week"><i class="fa fa-chevron-right"></i></button></div></div>');
            $ff.find('label').children().appendTo($w.find('label'));   // e.g. the report's "(by ... date)" note
            $m.insertBefore($ff);
            $w.insertBefore($ff);
            $ff.add($tf).addClass('gf-wk-custom');
            var $ms = $('#fMonth'), $ws = $('#fWeek');

            function addMonth(m) {   // a month (yyyy-mm) in the list, in order
                if ($ms.find('option[value="' + m + '"]').length) { return; }
                var p = m.split('-'), $o = $('<option value="' + m + '">' + MONTHS[+p[1] - 1] + '-' + p[0] + '</option>'), done = false;
                $ms.find('option').each(function () { if (!done && this.value !== 'all' && this.value > m) { $o.insertBefore(this); done = true; } });
                if (!done) { $ms.append($o); }
            }
            // "All months" first when the page offers All dates (user, 2026-12-13: Grafting Plan)
            var hasAll = extra.indexOf('all') >= 0;
            if (hasAll) { $ms.append('<option value="all">All months</option>'); }
            var now = toDate(GF.today());
            for (var i = -3; i <= 6; i++) { addMonth(ymd(new Date(now.getFullYear(), now.getMonth() + i, 1)).substr(0, 7)); }
            $ms.val(GF.today().substr(0, 7));

            function fillWeeks() {
                if ($ms.val() === 'all') { $ws.html('<option value="q:all">' + QUICK.all + '</option>'); return; }
                var m = $ms.val(), first = m + '-01', p = m.split('-'), last = ymd(new Date(+p[0], +p[1], 0)), thisWeek = monday(GF.today());
                var html = extra.map(function (k) { return '<option value="q:' + k + '">' + QUICK[k] + '</option>'; });
                html.push('<option value="m:' + first + '|' + last + '">Whole month (' + GF.d(first) + ' to ' + GF.d(last) + ')</option>');
                for (var w = monday(first), n = 1; w <= last; w = plus(w, 7), n++) {
                    html.push('<option value="w:' + w + '|' + plus(w, 6) + '">Week ' + n + ': ' + GF.d(w) + ' to ' + GF.d(plus(w, 6)) + (w === thisWeek ? ' (this week)' : '') + '</option>');
                }
                html.push('<option value="custom">Custom dates…</option>');
                $ws.html(html.join(''));
            }

            // month to show for f..t: stay on the month shown if they touch it, else the month of f (or of t)
            function monthFor(f, t, useEnd) {
                var cur = $ms.val() || '';
                if (cur && f.substr(0, 7) <= cur && t.substr(0, 7) >= cur) { return cur; }
                return (useEnd ? t : f).substr(0, 7);
            }

            // month + week lists from the dates in From / To
            function sync() {
                var f = $f.val(), t = $t.val();
                if (hasAll && !f && !t) {   // All dates -> All months
                    $ms.val('all');
                    fillWeeks();
                    $ws.val('q:all');
                    $ff.add($tf).hide();
                    return;
                }
                var m = f && t ? monthFor(f, t, false) : GF.today().substr(0, 7);   // today onwards: this month
                addMonth(m);
                $ms.val(m);
                fillWeeks();
                var pick = 'custom';
                $ws.find('option').each(function () {
                    if (this.value === 'custom') { return; }
                    var r = range(this.value);
                    if (r[0] === f && r[1] === t) { pick = this.value; return false; }
                });
                $ws.val(pick);
                $ff.add($tf).toggle(pick === 'custom');
            }

            function setDates(f, t) {
                busy = true;
                $f.val(f);
                $t.val(t);
                busy = false;
                sync();
                $t.trigger('change');   // the page loads (once: its handlers are bound to both boxes)
            }

            function pick(v) {
                if (v === 'custom') { $ff.add($tf).show(); return; }
                var r = range(v);
                setDates(r[0], r[1]);
            }

            function step(dir) {
                var v = $ws.val(), weeks = $ws.find('option').map(function () { return this.value; }).get().filter(function (x) { return x.indexOf('w:') === 0; });
                var i = weeks.indexOf(v);
                if (i >= 0 && weeks[i + dir]) { pick(weeks[i + dir]); return; }
                var f = $f.val(), t = $t.val(), from;
                if (!f || !t) { from = monday(GF.today()); }   // all dates / today onwards: go to this week
                else { from = dir > 0 ? monday(plus(t, 1)) : monday(plus(f, -1)); }
                var to = plus(from, 6), m = monthFor(from, to, dir < 0);
                addMonth(m);
                $ms.val(m);
                setDates(from, to);
            }

            $ms.on('change', function () {
                var m = $ms.val(), wk = monday(GF.today());
                if (m === 'all') { pick('q:all'); return; }
                fillWeeks();
                var first = $ws.find('option[value^="w:"]').first().val();
                pick(m === GF.today().substr(0, 7) && $ws.find('option[value="w:' + wk + '|' + plus(wk, 6) + '"]').length ? 'w:' + wk + '|' + plus(wk, 6) : first);
            });
            $ws.on('change', function () { pick($ws.val()); });
            $('#btnPrevWeek').on('click', function () { step(-1); });
            $('#btnNextWeek').on('click', function () { step(1); });

            // the page's own code setting the dates (Clear filters, a report row...) -> the lists follow
            var desc = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
            [$f[0], $t[0]].forEach(function (el) {
                Object.defineProperty(el, 'value', {
                    configurable: true,
                    get: function () { return desc.get.call(this); },
                    set: function (val) {
                        desc.set.call(this, val);
                        if (!busy) { clearTimeout(tm); tm = setTimeout(sync, 0); }
                    }
                });
            });
            sync();
        },

        /*
         * Same month + week filter for a page that needs ONE day (Labour Allocation: the day labour is allocated for).
         * Opt in with <input id="fDate" data-wf-day min="yyyy-mm-dd">. Shows Select month, Select week (arrows move a week)
         * and Day (the 7 days of the week; days before min are greyed out). Sets #fDate and fires its 'change'.
         */
        dayFilter: function () {
            var $d = $('#fDate[data-wf-day]');
            if (!$d.length) { return; }
            var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
            var min = $d.attr('min') || '';
            function ymd(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
            function toDate(s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }
            function plus(s, n) { var d = toDate(s); d.setDate(d.getDate() + n); return ymd(d); }
            function monday(s) { var d = toDate(s), w = d.getDay(); d.setDate(d.getDate() - (w === 0 ? 6 : w - 1)); return ymd(d); }

            var $df = $d.closest('.gf-field').hide();
            $('<div class="gf-field gf-wk-month"><label for="fMonth">Select month</label><select class="form-control" id="fMonth"></select></div>' +
              '<div class="gf-field gf-wk-weekf"><label for="fWeek">Select week</label><div class="gf-wk"><select class="form-control" id="fWeek"></select>' +
              '<button type="button" class="btn gf-wk-prev" id="btnPrevWeek" title="Previous week"><i class="fa fa-chevron-left"></i></button>' +
              '<button type="button" class="btn gf-wk-next" id="btnNextWeek" title="Next week"><i class="fa fa-chevron-right"></i></button></div></div>' +
              '<div class="gf-field"><label for="fDay">' + ($df.find('label').text() || 'Day') + '</label><select class="form-control" id="fDay"></select></div>').insertBefore($df);
            var $ms = $('#fMonth'), $ws = $('#fWeek'), $ys = $('#fDay');

            var now = toDate(GF.today()), start = min ? toDate(min) : new Date(now.getFullYear(), now.getMonth() - 3, 1);
            for (var i = 0; i <= 9; i++) {
                var m = new Date(start.getFullYear(), start.getMonth() + i, 1);
                $ms.append('<option value="' + ymd(m).substr(0, 7) + '">' + MONTHS[m.getMonth()] + '-' + m.getFullYear() + '</option>');
            }
            function addMonth(m) {
                if ($ms.find('option[value="' + m + '"]').length) { return; }
                var p = m.split('-');
                $ms.append('<option value="' + m + '">' + MONTHS[+p[1] - 1] + '-' + p[0] + '</option>');
            }

            function fillWeeks() {   // Monday-Sunday weeks of the month, not those wholly before min
                var m = $ms.val(), first = m + '-01', p = m.split('-'), last = ymd(new Date(+p[0], +p[1], 0)), thisWeek = monday(GF.today()), html = [];
                for (var w = monday(first), n = 1; w <= last; w = plus(w, 7), n++) {
                    if (min && plus(w, 6) < min) { continue; }
                    html.push('<option value="' + w + '">Week ' + n + ': ' + GF.d(w) + ' to ' + GF.d(plus(w, 6)) + (w === thisWeek ? ' (this week)' : '') + '</option>');
                }
                $ws.html(html.join(''));
            }
            function fillDays(w) {
                var html = [];
                for (var i = 0; i < 7; i++) {
                    var d = plus(w, i);
                    html.push('<option value="' + d + '"' + (min && d < min ? ' disabled' : '') + '>' + GF.weekday(d) + ' ' + GF.d(d) + (d === GF.today() ? ' (today)' : '') + '</option>');
                }
                $ys.html(html.join(''));
            }
            // show a day: its month (or the month shown, if the week touches it), its week, the day
            function show(day, keepMonth) {
                var w = monday(day), cur = $ms.val();
                var m = keepMonth && cur && w.substr(0, 7) <= cur && plus(w, 6).substr(0, 7) >= cur ? cur : day.substr(0, 7);
                addMonth(m);
                $ms.val(m);
                fillWeeks();
                $ws.val(w);
                fillDays(w);
                $ys.val(day);
            }
            function setDay(day) {
                show(day, true);
                if ($d.val() !== day) { $d.val(day).trigger('change'); }
            }
            // in a week: the same weekday as now, else the first day allowed
            function dayIn(w) {
                var wd = (toDate($d.val() || GF.today()).getDay() + 6) % 7, d = plus(w, wd);
                if (min && d < min) { d = min > plus(w, 6) ? plus(w, 6) : min; }
                return d;
            }

            $ms.on('change', function () {
                var m = $ms.val();
                fillWeeks();
                var w = m === GF.today().substr(0, 7) ? monday(GF.today()) : $ws.find('option').first().val();
                if (w) { $ws.val(w); setDay(m === GF.today().substr(0, 7) ? GF.today() : (min && w < min ? min : w)); }
            });
            $ws.on('change', function () { setDay(dayIn($ws.val())); });
            $ys.on('change', function () { setDay($ys.val()); });
            $('#btnPrevWeek').on('click', function () {
                var w = plus(monday($d.val() || GF.today()), -7);
                if (min && plus(w, 6) < min) { GF.toast('Labour cannot be allocated for a past day.', false); return; }
                setDay(dayIn(w));
            });
            $('#btnNextWeek').on('click', function () { setDay(dayIn(plus(monday($d.val() || GF.today()), 7))); });
            show($d.val() || GF.today(), false);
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
        GF.weekFilter();
        GF.dayFilter();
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
