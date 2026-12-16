/* Dispatch Management > Dispatch Register: every order line with its step on the way out. */
(function ($) {
    'use strict';

    var AJAX = 'ajax/register_ajax.php';
    var lines = [], TODAY = '';
    var period = { p: 'week', from: '', to: '' };
    var stages = {};                       // selected steps (empty = all)
    var OPEN = ['new', 'alloc', 'loading', 'loaded'];
    var STEP = {
        'new': 'To allocate', alloc: 'Allocated, not loaded',
        loading: 'In crop loading', loaded: 'Loaded, not gone', sent: 'Dispatched'
    };
    var DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function fmt(n) { return (Number(n) || 0).toLocaleString('en-IN'); }
    function dt(s) { return new Date(s + 'T00:00:00'); }
    function ymd(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
    function addDays(s, n) { var d = dt(s); d.setDate(d.getDate() + n); return ymd(d); }
    /** 16-12-26 */
    function dmy(s) { return s ? s.slice(8, 10) + '-' + s.slice(5, 7) + '-' + s.slice(2, 4) : ''; }
    /** Tue, 16 Dec 2026 */
    function nice(s) { var d = dt(s); return DAYS[d.getDay()] + ', ' + d.getDate() + ' ' + MONTHS[d.getMonth()] + ' ' + d.getFullYear(); }

    /* ---------- Period ---------- */
    function range() {
        var t = TODAY, d = dt(t), mon, first;
        switch (period.p) {
            case 'today': return [t, t];
            case 'week':
            case 'nextweek':
                mon = addDays(t, -((d.getDay() + 6) % 7));
                if (period.p === 'nextweek') mon = addDays(mon, 7);
                return [mon, addDays(mon, 6)];
            case 'month':
            case 'nextmonth':
                first = new Date(d.getFullYear(), d.getMonth() + (period.p === 'nextmonth' ? 1 : 0), 1);
                return [ymd(first), ymd(new Date(first.getFullYear(), first.getMonth() + 1, 0))];
            case 'own': return [period.from || '0000-00-00', period.to || '9999-12-31'];
        }
        return null;
    }
    /** Date a line is placed on: dispatched lines on the day sent, others on the delivery date. */
    function dateOf(l) { return l.stage === 'sent' ? (l.sentOn || l.due) : l.due; }
    function isLate(l) { return OPEN.indexOf(l.stage) >= 0 && l.due && l.due < TODAY; }
    function inPeriod(l) {
        if (period.p === 'all') return true;
        if (period.p === 'late') return isLate(l);
        var r = range(), d = dateOf(l);
        return !!d && d >= r[0] && d <= r[1];
    }

    /* ---------- Filters ---------- */
    function matchFind(l) {
        var q = $.trim($('#fSearch').val()).toLowerCase(), crop = $('#fCrop').val(), st = $('#fState').val();
        if (crop && l.crop !== crop) return false;
        if (st && stateOf(l) !== st) return false;
        if (q) {
            if (!l._s) l._s = [l.no, l.so, l.name, l.phone, l.place, l.crop, l.variety].join(' ').toLowerCase();
            if (l._s.indexOf(q) < 0) return false;
        }
        return true;
    }
    function stateOf(l) { var p = l.place.split(', '); return p.length > 1 ? p[p.length - 1] : ''; }
    function anyStage() { return Object.keys(stages).length > 0; }
    function shown() {
        return lines.filter(function (l) { return inPeriod(l) && matchFind(l) && (!anyStage() || stages[l.stage]); });
    }
    function fillSelect(sel, list, allText) {
        var cur = $(sel).val(), html = '<option value="">' + allText + '</option>';
        list.forEach(function (v) { html += '<option value="' + esc(v) + '">' + esc(v) + '</option>'; });
        $(sel).html(html).val(list.indexOf(cur) >= 0 ? cur : '');
        if ($(sel).data('select2')) $(sel).trigger('change.select2');   // refresh the Select2 box
    }
    /** Searchable drop-downs (Select2, loaded by footer.php) like the other pages */
    function initSelect2() {
        if (!$.fn.select2) return;
        $('#fCrop, #fState').each(function () {
            $(this).select2({ width: 'style', dropdownAutoWidth: true, allowClear: true, placeholder: $(this).find('option:first').text() });
        });
    }

    /* ---------- Render ---------- */
    function renderFlow() {
        var S = {};
        Object.keys(STEP).forEach(function (k) { S[k] = { q: 0, o: {}, n: 0, x: 0 }; });
        // the plants actually allocated / in loading / loaded in that step
        var EXTRA = { alloc: ['alloc', 'allocated'], loading: ['loading', 'in loading'], loaded: ['loaded', 'loaded'] };
        lines.forEach(function (l) {
            if (!inPeriod(l) || !matchFind(l)) return;
            var s = S[l.stage];
            s.q += l.stage === 'sent' ? l.sent : l.pend;
            if (EXTRA[l.stage]) s.x += l[EXTRA[l.stage][0]];
            s.o[l.no] = 1; s.n++;
        });
        var total = 0, bar = [];
        Object.keys(S).forEach(function (k) {
            var no = Object.keys(S[k].o).length;
            total += S[k].q;
            $('#sv-' + k).text(fmt(S[k].q));
            $('#so-' + k).html(no ? fmt(no) + ' order' + (no === 1 ? '' : 's') + (EXTRA[k] && S[k].x ? ' · <b>' + fmt(S[k].x) + '</b> ' + EXTRA[k][1] : '') : 'none')
                .attr('title', no ? fmt(no) + ' orders, ' + fmt(S[k].n) + ' lines' + (EXTRA[k] ? ', ' + fmt(S[k].x) + ' plants ' + EXTRA[k][1] : '') : '');
        });
        // Coloured bar: share of plants in each step
        Object.keys(S).forEach(function (k) {
            if (!S[k].q || !total) return;
            var p = S[k].q * 100 / total;
            bar.push('<span class="b-' + k + (stages[k] ? ' on' : '') + '" data-s="' + k + '" style="width:' + p.toFixed(2) + '%" title="' +
                esc(STEP[k] + ': ' + fmt(S[k].q) + ' plants (' + Math.round(p) + '%)') + '"></span>');
        });
        $('#drBar').html(bar.join(''));
        $('#drFlow .dr-step').each(function () {
            var k = $(this).data('s');
            $(this).toggleClass('on', !!stages[k]);
        });
        var nSel = Object.keys(stages).length;
        $('#lnkAll').toggleClass('on', nSel === 0);
        $('#lnkPending').toggleClass('on', nSel === OPEN.length && !stages.sent);
        // Late count on the button (independent of the period)
        var late = {}, nl = 0;
        lines.forEach(function (l) { if (isLate(l) && matchFind(l)) { late[l.no] = 1; nl++; } });
        var nLate = Object.keys(late).length;
        $('#pcLate').text(nLate ? nLate : '').toggle(nLate > 0);
        // Period text
        var r = range(), txt;
        if (period.p === 'late') txt = 'Late orders: delivery date passed, plants not sent yet';
        else if (period.p === 'all') txt = 'All dates';
        else txt = r[0] === r[1] ? nice(r[0]) : nice(r[0]) + ' – ' + nice(r[1]);
        if (period.p !== 'late' && period.p !== 'all' && nLate) {
            txt += ' <a href="#" class="dr-late-link" title="' + fmt(nl) + ' lines">· ' + fmt(nLate) + ' order' + (nLate === 1 ? '' : 's') + ' late, see them</a>';
        }
        $('#drPeriodText').html(txt);
        $('#drPeriods button').each(function () { $(this).toggleClass('on', $(this).data('p') === period.p); });
        $('#drPeriods .dr-own').toggleClass('on', period.p === 'own');
    }
    var SHORT = { 'new': 'To allocate', alloc: 'Allocated', loading: 'In loading', loaded: 'Loaded', sent: 'Dispatched' };
    function stepChip(l) {
        var tip = STEP[l.stage];
        if (l.stage !== 'sent' && l.sent > 0) tip += ' · ' + fmt(l.sent) + ' already sent';
        if (l.stage === 'loaded' && l.trays) tip += ' · ' + fmt(l.trays) + ' trays loaded';
        return '<span class="dr-chip c-' + l.stage + '" title="' + esc(tip) + '">' + SHORT[l.stage] + '</span>';
    }
    /** Thin line under the step: share of the ordered plants sent / loaded / in loading / allocated. */
    function miniBar(l) {
        if (!l.q) return '';
        var parts = [['sent', l.sent], ['loaded', l.loaded], ['loading', Math.max(0, l.loading - l.loaded)], ['alloc', Math.max(0, l.alloc - Math.max(l.loading, l.loaded))]],
            h = '', used = 0;
        parts.forEach(function (p) {
            var w = Math.min(100 - used, p[1] * 100 / l.q);
            if (w > 0) { h += '<i class="b-' + p[0] + '" style="width:' + w.toFixed(1) + '%"></i>'; used += w; }
        });
        return '<span class="dr-mini" title="' + esc(Math.round(l.sent * 100 / l.q) + '% sent') + '">' + h + '</span>';
    }
    /* ---------- Next step: button that opens the page where that work is done ---------- */
    // m = menu module id (sidebar link), f = page path from the site root
    var NEXT = {
        'new':   { t: 'Allocate',  m: '188692751', f: 'krf-orderandsales/timetable_finaldispatch.php', page: 'Allocation & Dispatch Schedule', tip: 'Allocate plants from polyhouse beds' },
        alloc:   { t: 'To loading', m: '188692751', f: 'krf-orderandsales/timetable_finaldispatch.php', page: 'Allocation & Dispatch Schedule', tip: 'Make the invoice and send to Crop Loading' },
        loading: { t: 'Load',      m: '6144427',   f: 'readytoload/readytoload.php', page: 'Crop Loading for Dispatch', tip: 'Scan the trays onto the vehicle' },
        loaded:  { t: 'Gate pass', m: '997370972', f: 'krf-orderandsales/gatepass_generator.php', page: 'Vehicle Gate Pass', tip: 'Make the gate pass and dispatch' },
        sent:    { t: 'Track',     m: '981996886', f: 'order_tracking/index.php', page: 'Order Tracking', tip: 'See the order history' }
    };
    function nextBtn(l) {
        var n = NEXT[l.stage];
        return n ? '<button type="button" class="dr-go g-' + l.stage + '" data-s="' + l.stage + '" data-no="' + esc(l.no) + '" title="' +
            esc('Now: ' + STEP[l.stage] + '. Next: ' + n.tip + ' - opens ' + n.page + ' (order no. is copied, paste it in the search)') + '">' + n.t + ' <i class="fa fa-angle-right"></i></button>' : '';
    }
    function toast(msg) {
        var $t = $('#drToast');
        if (!$t.length) $t = $('<div id="drToast"></div>').appendTo('#dreg');
        $t.html(msg).addClass('show');
        clearTimeout(toast.tm); toast.tm = setTimeout(function () { $t.removeClass('show'); }, 3500);
    }
    function copyText(s) {
        try { if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(s).catch(function () { copyOld(s); }); return; } } catch (e) { /* fall back */ }
        copyOld(s);
    }
    function copyOld(s) {
        var ta = $('<textarea style="position:fixed;left:-9999px">').val(s).appendTo('body');
        ta[0].select(); try { document.execCommand('copy'); } catch (e) { /* ignore */ } ta.remove();
    }
    /** Open the page of a step: through the sidebar link (same as clicking the menu), else in a new tab. */
    function goStep(s, no) {
        var n = NEXT[s]; if (!n) return;
        if (no) copyText(no);
        var link = null;
        try { if (window.parent !== window) link = window.parent.document.querySelector('a.dashboard-link[data-moduleid="' + n.m + '"]'); } catch (e) { link = null; }
        if (link) { link.click(); return; }
        if (window.parent !== window) {
            toast('<b>' + esc(n.page) + '</b> is not in your menu. Ask admin for access.');
            return;
        }
        var root = location.href.split('dispatchmanagementsystem/')[0], k = new URLSearchParams(location.search).get('k');
        window.open(root + n.f + '?iframe=true' + (k ? '&k=' + encodeURIComponent(k) : ''), '_blank');
        if (no) toast('Order no. <b>' + esc(no) + '</b> copied.');
    }

    /** Footer total: in lakh when it does not fit (83.36 L), full number on mouse over */
    function tot(n) {
        var big = n >= 1000000 && $('#dreg').width() < 1400;
        return '<td class="num" title="' + fmt(n) + '">' + (big ? (n / 100000).toFixed(2) + ' L' : fmt(n)) + '</td>';
    }
    function num(n, cls) { return '<td class="num' + (cls ? ' ' + cls : '') + '">' + (n ? fmt(n) : '<span class="dr-dash">-</span>') + '</td>'; }
    /* ---------- Show 50 lines at a time ---------- */
    var PAGE = 50, paging = null, observer = null;
    function isDataRow(h) { return h.indexOf('<tr class="dr-day') !== 0; }
    /** Append the next PAGE data lines (with their date headings). all = true: append everything (print). */
    function showMore(all) {
        if (!paging) return;
        var p = paging, out = [], n = 0;
        while (p.at < p.rows.length) {
            if (!all && n >= PAGE) break;
            var h = p.rows[p.at++];
            if (isDataRow(h) && h.indexOf('dr-empty') < 0) n++;
            out.push(h);
        }
        p.shownLines += n;
        $('#drMore').remove();
        $('#drBody').append(out.join(''));
        if (p.at < p.rows.length) {
            $('#drBody').append('<tr id="drMore"><td colspan="' + p.nc + '"><i class="fa fa-spinner fa-spin"></i> Showing ' + fmt(p.shownLines) + ' of ' + fmt(p.total) +
                ' lines &middot; scroll down for the next ' + Math.min(PAGE, p.total - p.shownLines) + ' &middot; <a href="#" class="dr-showall">show all</a></td></tr>');
            watchMore();
        }
    }
    function watchMore() {
        var el = document.getElementById('drMore');
        if (!el) return;
        if ('IntersectionObserver' in window) {
            if (!observer) observer = new IntersectionObserver(function (ents) {
                ents.forEach(function (e) { if (e.isIntersecting) { observer.unobserve(e.target); setTimeout(function () { showMore(); }, 0); } });
            }, { rootMargin: '300px 0px' });
            observer.observe(el);
        }
    }
    function render() {
        renderFlow();
        var list = shown(), group = $('#fGroup').is(':checked');
        list.sort(function (a, b) {
            var da = dateOf(a) || '9999', db = dateOf(b) || '9999';
            if (da !== db) return da < db ? -1 : 1;
            return a.no < b.no ? -1 : (a.no > b.no ? 1 : 0);
        });
        // Dispatched only: newest first
        if (Object.keys(stages).length === 1 && stages.sent) list.reverse();

        var html = [], prevDay = null, prevOrder = null, sr = 0, lastGo = null, T = { q: 0, alloc: 0, loading: 0, loaded: 0, sent: 0, pend: 0 }, orders = {};
        // Group headers: date, orders and plants pending of that date
        var dayInfo = {};
        list.forEach(function (l) {
            var d = dateOf(l) || '';
            var x = dayInfo[d] || (dayInfo[d] = { o: {}, pend: 0 });
            x.o[l.no] = 1; x.pend += l.pend;
        });
        // Columns: delivery date only when not grouped by date (the group line shows it); place only on a wide screen
        // px = fixed width (always shown in full), no px = shares the rest (long text cut with "...")
        var C = [], wideScreen = $('#dreg').width() >= 1150, NW = wideScreen ? 78 : 64;
        C.push({ k: 'sr', t: 'Sr.', px: 34, tip: 'Serial number of the order' });
        if (!group) C.push({ k: 'due', t: 'Delivery', px: 74 });
        C.push({ k: 'no', t: 'Order no.', px: 106 }, { k: 'farmer', t: 'Farmer' });
        if (wideScreen) C.push({ k: 'place', t: 'Place' });
        C.push({ k: 'crop', t: 'Crop / variety' },
            { k: 'q', t: 'Ordered', px: NW, n: 1 }, { k: 'alloc', t: wideScreen ? 'Allocated' : 'Alloc.', px: NW, n: 1, tip: 'Allocated from polyhouse beds, not loaded yet' },
            { k: 'loading', t: 'Loading', px: NW, n: 1, tip: 'Sent to Crop Loading, not loaded yet' },
            { k: 'loaded', t: 'Loaded', px: NW, n: 1, tip: 'Trays scanned onto the vehicle, not dispatched yet' },
            { k: 'sent', t: 'Sent', px: NW, n: 1, tip: 'Dispatched' }, { k: 'pend', t: 'Pending', px: NW, n: 1, tip: 'Ordered - dispatched' },
            { k: 'go', t: 'Next work', px: 104, tip: 'Open the page for the next work' });
        if (wideScreen) C.splice(C.length - 1, 0, { k: 'step', t: 'Step', px: 108 });
        var NC = C.length;
        $('#drCols').html(C.map(function (c) { return '<col' + (c.px ? ' style="width:' + c.px + 'px"' : '') + '>'; }).join(''));
        $('#drHead').html('<tr>' + C.map(function (c) {
            return '<th' + (c.n ? ' class="num"' : '') + (c.tip ? ' title="' + esc(c.tip) + '"' : '') + '>' + c.t + '</th>';
        }).join('') + '</tr>');

        list.forEach(function (l) {
            var d = dateOf(l) || '';
            if (group && d !== prevDay) {
                var x = dayInfo[d], no = Object.keys(x.o).length, late = d && d < TODAY;
                html.push('<tr class="dr-day' + (d === TODAY ? ' today' : '') + '"><td colspan="' + NC + '">' +
                    '<b>' + (d ? nice(d) : 'No date') + '</b>' + (d === TODAY ? ' <span class="dr-today">Today</span>' : '') +
                    '<span class="dr-dayinfo">' + fmt(no) + ' order' + (no === 1 ? '' : 's') +
                    (x.pend ? ' · <b>' + fmt(x.pend) + '</b> plants pending' : '') + (late && x.pend ? ' <span class="dr-late">late</span>' : '') +
                    '</span></td></tr>');
                prevOrder = null;
            }
            prevDay = d;
            var same = prevOrder === l.no;
            prevOrder = l.no;
            if (!orders[l.no]) orders[l.no] = ++sr;
            var prevGo = same ? lastGo : null; lastGo = l.stage;

            T.q += l.q; T.alloc += l.alloc; T.loading += l.loading; T.loaded += l.loaded; T.sent += l.sent; T.pend += l.pend;
            var late = isLate(l);
            var cropTxt = l.crop + ' ' + l.variety + (l.g ? ' (grafted)' : '');
            var who = l.name + (l.phone ? ' · ' + l.phone : '') + (l.place ? ' · ' + l.place : '');
            var cell = {
                sr: '<td class="num dr-sr">' + (same ? '' : orders[l.no]) + '</td>',
                go: '<td class="dr-gocell' + (wideScreen ? '' : ' dr-stepcell') + '">' + (same && prevGo === l.stage ? '' : nextBtn(l)) + (wideScreen ? '' : miniBar(l)) + '</td>',
                due: '<td class="' + (late ? 'dr-late-d' : '') + '" title="' + esc('Delivery ' + dmy(l.due) + (l.sentOn ? ', sent ' + dmy(l.sentOn) : '')) + '">' +
                    (same ? '' : (l.due ? dmy(l.due) : '-')) + '</td>',
                no: '<td title="' + esc(l.no + (l.so ? ' / ' + l.so : '') + (l.due ? ' · delivery ' + dmy(l.due) : '')) + '">' +
                    (same ? '' : '<span class="dr-no' + (late ? ' late' : '') + '">' + esc(l.no) + '</span>') + '</td>',
                farmer: '<td title="' + esc(who) + '">' + (same ? '' : '<span class="dr-name">' + esc(l.name) + '</span>' + (l.phone && wideScreen ? ' <span class="dr-sm">' + esc(l.phone) + '</span>' : '')) + '</td>',
                place: '<td class="dr-sm" title="' + esc(l.place) + '">' + (same ? '' : esc(l.place)) + '</td>',
                crop: '<td title="' + esc(cropTxt) + '"><b>' + esc(l.crop) + '</b> ' + esc(l.variety) + (l.g ? ' <span class="dr-g" title="Grafted">G</span>' : '') + '</td>',
                q: num(l.q, 'b'), alloc: num(l.alloc), loading: num(l.loading), loaded: num(l.loaded), sent: num(l.sent, 'green'),
                pend: num(l.pend, l.pend ? 'b' : ''), step: '<td class="dr-stepcell">' + stepChip(l) + miniBar(l) + '</td>'
            };
            html.push('<tr class="' + (same ? 'dr-same' : 'dr-first') + '">' + C.map(function (c) { return cell[c.k]; }).join('') + '</tr>');
        });
        if (!html.length) html.push('<tr><td colspan="' + NC + '" class="dr-empty">Nothing here for this period and step.</td></tr>');
        // Show the first PAGE lines; the next PAGE come when the user scrolls near the end
        paging = { rows: html, at: 0, nc: NC, total: list.length, shownLines: 0 };
        $('#drBody').empty();
        showMore();
        var no = Object.keys(orders).length, nText = C.findIndex(function (c) { return c.k === 'q'; });
        $('#drFoot').html(list.length ? '<tr><td colspan="' + nText + '">Total: ' + fmt(no) + ' order' + (no === 1 ? '' : 's') + ', ' + fmt(list.length) + ' line' + (list.length === 1 ? '' : 's') + '</td>' +
            '' + tot(T.q) + '' + tot(T.alloc) + tot(T.loading) +
            '' + tot(T.loaded) + '' + tot(T.sent) + tot(T.pend) + new Array(NC - C.findIndex(function (c) { return c.k === 'pend'; })).join('<td></td>') + '</tr>' : '');
        var one = Object.keys(stages).length === 1 ? Object.keys(stages)[0] : '';
        $('#drGoAll').html(one && NEXT[one] ? '<button type="button" class="dr-go big g-' + one + '" data-s="' + one + '">Open ' + esc(NEXT[one].page) + ' <i class="fa fa-angle-right"></i></button>' : '');
        var stTxt = anyStage() ? Object.keys(stages).map(function (k) { return STEP[k]; }).join(', ') : 'all steps';
        $('#drCount').html('<b>' + fmt(no) + '</b> orders · <b>' + fmt(list.length) + '</b> lines · ' + esc(stTxt));
    }

    /* ---------- Load ---------- */
    function load() {
        $('#drBody').html('<tr><td colspan="12" class="dr-empty">Loading&hellip;</td></tr>');
        $.post(AJAX, { action: 'list' }, null, 'json').done(function (res) {
            if (!res || !res.ok) {
                $('#drBody').html('<tr><td colspan="12" class="dr-empty">' + esc((res && res.message) || 'Could not load.') + '</td></tr>');
                return;
            }
            lines = res.lines || [];
            TODAY = res.today;
            $('#drAt').text('Updated ' + res.at);
            var crops = {}, states = {};
            lines.forEach(function (l) { crops[l.crop] = 1; var s = stateOf(l); if (s) states[s] = 1; });
            fillSelect('#fCrop', Object.keys(crops).sort(), 'All crops');
            fillSelect('#fState', Object.keys(states).sort(), 'All states');
            render();
        }).fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not load. Please try again.';
            $('#drBody').html('<tr><td colspan="12" class="dr-empty">' + esc(msg) + '</td></tr>');
        });
    }

    /* ---------- Excel ---------- */
    function excel() {
        var out = [['Delivery date', 'Sent on', 'Order no.', 'Sales order', 'Farmer', 'Phone', 'Place', 'Crop', 'Variety', 'Grafted',
                    'Ordered', 'Allocated', 'In loading', 'Loaded', 'Dispatched', 'Pending', 'Step', 'Late']];
        var list = shown().sort(function (a, b) { var da = dateOf(a) || '9999', db = dateOf(b) || '9999'; return da < db ? -1 : (da > db ? 1 : (a.no < b.no ? -1 : 1)); });
        list.forEach(function (l) {
            out.push([dmy(l.due), dmy(l.sentOn), l.no, l.so, l.name, l.phone, l.place, l.crop, l.variety, l.g ? 'Yes' : '',
                      l.q, l.alloc, l.loading, l.loaded, l.sent, l.pend, STEP[l.stage], isLate(l) ? 'Yes' : '']);
        });
        var csv = out.map(function (r) {
            return r.map(function (x) { x = x == null ? '' : String(x); return /[",\n]/.test(x) ? '"' + x.replace(/"/g, '""') + '"' : x; }).join(',');
        }).join('\r\n');
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
        a.download = 'dispatch_register_' + TODAY + '.csv';
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
    }

    $(function () {
        var tm;
        $('#drPeriods').on('click', 'button', function () { period = { p: $(this).data('p') }; $('#dFrom, #dTo').val(''); render(); });
        $('#drPeriodText').on('click', '.dr-late-link', function (e) { e.preventDefault(); period = { p: 'late' }; render(); });
        $('#dFrom, #dTo').on('change', function () {
            period = { p: 'own', from: $('#dFrom').val(), to: $('#dTo').val() };
            if (!period.from && !period.to) period = { p: 'all' };
            render();
        });
        $('#drFlow, #drBar').on('click', '.dr-step, span[data-s]', function () {
            var k = $(this).data('s');
            if (stages[k] && Object.keys(stages).length === 1) stages = {};
            else { stages = {}; stages[k] = true; }
            render();
        });
        $('#lnkPending').on('click', function (e) { e.preventDefault(); stages = {}; OPEN.forEach(function (k) { stages[k] = true; }); render(); });
        $('#dreg').on('click', '.dr-go', function (e) { e.stopPropagation(); goStep($(this).data('s'), $(this).data('no') ? String($(this).data('no')) : ''); });
        $('#lnkAll').on('click', function (e) { e.preventDefault(); stages = {}; render(); });
        $('#fSearch').on('input', function () { clearTimeout(tm); tm = setTimeout(render, 200); });
        initSelect2();
        $('#fCrop, #fState, #fGroup').on('change', render);
        $('#btnReload').on('click', load);
        $('#btnExcel').on('click', excel);
        $('#btnPrint').on('click', function () { showMore(true); setTimeout(function () { window.print(); }, 50); });
        window.addEventListener('beforeprint', function () { showMore(true); });
        $('#drBody').on('click', '.dr-showall', function (e) { e.preventDefault(); showMore(true); });
        if (!('IntersectionObserver' in window)) $(window).on('scroll', function () { var m = document.getElementById('drMore'); if (m && m.getBoundingClientRect().top < window.innerHeight + 300) showMore(); });
        var wide = null;
        $(window).on('resize', function () {
            var w = $('#dreg').width() >= 1150;
            if (lines.length && w !== wide) render();
            wide = w;
        });
        load();
    });
})(jQuery);
