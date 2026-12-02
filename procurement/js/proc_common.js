/* Procurement module: helpers shared by every page. Exposes window.Proc */
(function ($, window) {
    'use strict';

    var Proc = {};

    Proc.esc = function (v) {
        return $('<div>').text(v == null ? '' : String(v)).html();
    };

    Proc.money = function (n) {
        return Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };

    Proc.qty = function (n) {
        var x = Number(n || 0);
        return x.toLocaleString('en-IN', { maximumFractionDigits: 3 });
    };

    Proc.round2 = function (n) {
        return Math.round((Number(n) || 0) * 100) / 100;
    };

    Proc.dash = '<span class="muted">&mdash;</span>';

    /** dd-mm-yyyy from yyyy-mm-dd */
    Proc.date = function (d) {
        if (!d || d.indexOf('0000') === 0) { return ''; }
        var p = String(d).substr(0, 10).split('-');
        return p.length === 3 ? p[2] + '-' + p[1] + '-' + p[0] : d;
    };

    /** POST to an ajax file. Resolves with the reply when status = success, rejects with a message. */
    Proc.post = function (url, data) {
        return $.ajax({ url: url, method: 'POST', data: data, dataType: 'json' })
            .then(function (res) {
                if (!res || res.status !== 'success') {
                    return $.Deferred().reject(res && res.message ? res.message : 'Something went wrong.');
                }
                return res;
            }, function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not reach the server. Please try again.';
                return $.Deferred().reject(msg);
            });
    };

    /*
     * Popups show names typed by users (vendors, items, staff ...). SweetAlert2 shows a title, and the short form
     * Swal.fire(title, message, icon), as HTML, so a name with HTML in it would run. On Procurement pages every
     * title and message is shown as plain text; only an explicit 'html' option (which the page escapes) stays HTML.
     */
    if (window.Swal && !window.Swal._procSafe) {
        var swalFire = window.Swal.fire.bind(window.Swal);
        window.Swal.fire = function (a, b, c) {
            var cfg = (a && typeof a === 'object') ? $.extend({}, a) : { title: a, text: b, icon: c };
            if (cfg.title != null) { cfg.title = Proc.esc(cfg.title); }
            if (cfg.text != null && cfg.html == null) { cfg.text = String(cfg.text); }
            return swalFire(cfg);
        };
        window.Swal._procSafe = true;
    }

    Proc.toast = function (icon, title) {
        Swal.fire({ icon: icon, title: title, timer: 1800, showConfirmButton: false, toast: true, position: 'bottom-end' });
    };

    Proc.error = function (msg, title) {
        Swal.fire(title || 'Could not save', msg, 'error');
    };

    /** Ask yes/no; resolves only on yes. Optional text input when opts.input is set. */
    Proc.confirm = function (title, text, confirmText, opts) {
        opts = opts || {};
        var d = $.Deferred();
        var cfg = {
            icon: opts.icon || 'question',
            title: title,
            text: text,
            showCancelButton: true,
            confirmButtonText: confirmText || 'Yes'
        };
        if (opts.input) {
            cfg.input = 'text';
            cfg.inputPlaceholder = opts.input;
            cfg.inputValidator = function (v) { return opts.inputRequired && !String(v || '').trim() ? 'Please enter a reason.' : undefined; };
        }
        Swal.fire(cfg).then(function (r) { if (r.isConfirmed) { d.resolve(r.value); } });
        return d.promise();
    };

    /** Save a Blob as a file. */
    Proc.saveBlob = function (blob, fileName) {
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = fileName;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000);
    };

    /** A cell value for Excel: real numbers stay numbers, yyyy-mm-dd becomes dd-mm-yyyy, the rest is text. */
    function excelValue(c) {
        if (c === null || c === undefined) { return ''; }
        if (typeof c === 'number') { return isFinite(c) ? c : ''; }
        if (typeof c === 'boolean') { return c ? 'Yes' : 'No'; }
        var s = String(c);
        // Numbers stay numbers; long whole numbers (mobile numbers, codes) stay text so Excel does not add commas
        if (/^-?(0|[1-9]\d{0,6})(\.\d+)?$/.test(s)) { return Number(s); }
        var d = s.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2}))?/);
        if (d) { return d[3] + '-' + d[2] + '-' + d[1] + (d[4] ? ' ' + d[4] : ''); }
        return s;
    }

    /**
     * Download rows (array of arrays, first row = headings) as a real Excel file (.xlsx):
     * title, what was shown, green heading row, borders, number format, filter buttons and frozen heading.
     * Uses ExcelJS (loaded by footer.php); falls back to CSV if it is missing.
     */
    Proc.excel = function (fileBase, rows) {
        var stamp = new Date().toISOString().slice(0, 10);
        if (!window.ExcelJS) { return Proc.csvFile(fileBase, rows); }
        var title = $.trim($('.proc-head h4').first().clone().children().remove().end().text()) || fileBase.replace(/_/g, ' ');
        var shown = $.trim($('#fCount').text());
        var wb = new window.ExcelJS.Workbook();
        wb.creator = 'Karjee Farms';
        var ws = wb.addWorksheet(title.substr(0, 31), { views: [{ state: 'frozen', ySplit: 3 }] });
        var head = rows[0] || [];
        var cols = head.length + 1;   // + Sr.
        ws.mergeCells(1, 1, 1, cols);
        ws.getCell(1, 1).value = 'Karjee Farms · ' + title;
        ws.getCell(1, 1).font = { bold: true, size: 14, color: { argb: 'FFFFFFFF' } };
        ws.getCell(1, 1).fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF1B5E20' } };
        ws.getCell(1, 1).alignment = { vertical: 'middle' };
        ws.getRow(1).height = 24;
        ws.mergeCells(2, 1, 2, cols);
        var d = new Date();
        ws.getCell(2, 1).value = 'Downloaded on ' + ('0' + d.getDate()).slice(-2) + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + d.getFullYear() +
            ' ' + ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2) + (shown ? '  ·  ' + shown : '');
        ws.getCell(2, 1).font = { italic: true, size: 10, color: { argb: 'FF374151' } };
        var hr = ws.getRow(3);
        ['Sr.'].concat(head).forEach(function (h, i) {
            var c = hr.getCell(i + 1);
            c.value = h;
            c.font = { bold: true, color: { argb: 'FFFFFFFF' } };
            c.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF2E7D32' } };
            c.alignment = { vertical: 'middle', wrapText: true };
            c.border = { top: { style: 'thin', color: { argb: 'FF1B5E20' } }, bottom: { style: 'thin', color: { argb: 'FF1B5E20' } } };
        });
        hr.height = 20;
        var widths = ['Sr.'].concat(head).map(function (h) { return Math.max(6, String(h).length + 2); });
        rows.slice(1).forEach(function (r, n) {
            var row = ws.getRow(n + 4);
            [n + 1].concat(r).forEach(function (v, i) {
                var c = row.getCell(i + 1);
                c.value = excelValue(v);
                if (typeof c.value === 'number' && i > 0) { c.numFmt = Math.round(c.value) === c.value ? '#,##0' : '#,##0.00'; }
                c.border = { bottom: { style: 'hair', color: { argb: 'FFD7E8D8' } } };
                if (n % 2 === 1) { c.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFF2F8F2' } }; }
                widths[i] = Math.min(60, Math.max(widths[i], String(c.value).length + 2));
            });
        });
        widths.forEach(function (w, i) { ws.getColumn(i + 1).width = w; });
        ws.autoFilter = { from: { row: 3, column: 1 }, to: { row: 3, column: cols } };
        return wb.xlsx.writeBuffer().then(function (buf) {
            Proc.saveBlob(new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }), fileBase + '_' + stamp + '.xlsx');
        }, function () { Proc.csvFile(fileBase, rows); });
    };
    /** Old name: every list's Download button calls Proc.csv; it now makes an Excel file. */
    Proc.csv = Proc.excel;

    /** Plain CSV (only used when ExcelJS could not load). */
    Proc.csvFile = function (fileBase, rows) {
        var lines = rows.map(function (r) {
            return r.map(function (c) { return '"' + String(c == null ? '' : c).replace(/"/g, '""') + '"'; }).join(',');
        });
        Proc.saveBlob(new Blob(['\ufeff' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' }), fileBase + '_' + new Date().toISOString().slice(0, 10) + '.csv');
    };

    /** Value of the login key (?k=) so links between pages keep the session. */
    Proc.key = function () {
        return new URLSearchParams(window.location.search).get('k') || '';
    };

    // Select2 4.0.3 (loaded by footer.php) does not focus its search box with jQuery 3.6, so typing goes nowhere.
    $(document).on('select2:open', function () {
        setTimeout(function () {
            var f = document.querySelector('.select2-container--open .select2-search__field');
            if (f) { f.focus(); }
        }, 0);
    });

    /** Status label with plain wording, coloured by status. */
    Proc.STATUS_TEXT = { Partial: 'Partly received', Posted: 'Done', Approved: 'Approved', Draft: 'Draft', Received: 'Received',
        Closed: 'Completed', Cancelled: 'Cancelled', Active: 'In use', Inactive: 'Not in use' };
    Proc.badge = function (status) {
        var s = String(status || '');
        return '<span class="proc-badge ' + Proc.esc(s.toLowerCase()) + '">' + Proc.esc(Proc.STATUS_TEXT[s] || s) + '</span>';
    };

    /** "Seeds" / "Other items" tag for an order. */
    Proc.orderType = function (t) {
        return t === 'SEED'
            ? '<span class="type-tag seed"><i class="fa fa-leaf"></i> Seeds</span>'
            : '<span class="type-tag item"><i class="fa fa-cubes"></i> Other items</span>';
    };

    /** Fill a <select> with the distinct values of one field, keeping the current choice. */
    Proc.fillOptions = function ($sel, values, allText) {
        var cur = $sel.val();
        var uniq = values.filter(function (v, i, a) { return v && a.indexOf(v) === i; }).sort();
        $sel.html('<option value="">' + Proc.esc(allText) + '</option>' + uniq.map(function (v) {
            return '<option value="' + Proc.esc(v) + '">' + Proc.esc(v) + '</option>';
        }).join(''));
        if (cur && uniq.indexOf(cur) !== -1) { $sel.val(cur); }
    };

    /** "Showing 12 of 260 items" for the line under the filters. */
    Proc.showing = function (shown, total, noun) {
        return shown === total
            ? 'Showing all <b>' + total + '</b> ' + noun
            : 'Showing <b>' + shown + '</b> of <b>' + total + '</b> ' + noun;
    };

    /** Put every filter in a .pf-bar back to its data-default value (or empty), without telling the page yet. */
    function resetFilters($bar) {
        var dateChanged = false;
        $bar.find('input, select').not('[type=button], [data-keep]').each(function () {   // data-keep: a choice the cards and Clear filters leave alone
            var def = $(this).attr('data-default');
            var v = def !== undefined ? def : ($(this).is('select') ? ($(this).find('option').first().val() || '') : '');
            if (this.type === 'date' && $(this).val() !== v) { dateChanged = true; }
            $(this).val(v);
            if ($(this).data('select2')) { $(this).trigger('change.select2'); }
        });
        return dateChanged;
    }
    /** Tell the page once that filters changed: one redraw, plus a reload when a date changed. */
    function filtersChanged($bar, dateChanged) {
        var $fields = $bar.find('input, select').not('[type=button]');
        $fields.filter('[type=search], [type=text]').first().trigger('input');
        $fields.filter('select').first().trigger('change');
        if (dateChanged) { $fields.filter('[type=date]').first().trigger('change'); }
    }

    /* "Clear filters" button (data-clear-filters) */
    $(document).on('click', '[data-clear-filters]', function () {
        Proc.quick = null;
        $('.proc-tile').removeClass('active');
        var $bar = $(this).closest('.pf-bar');
        filtersChanged($bar, resetFilters($bar));
    });

    /* ---------- Click a summary card to filter the list by it ----------
       On the card:  data-set='{"fStatus":"Draft"}'  sets filters (by element id),
                     data-quick="late"               uses a rule the page put in Proc.quickTests,
                     data-view="seeds"               switches the page view first,
                     data-all                        just clears the filters,
                     data-href="page.php"            opens another page.
       Clicking the same card again clears it. */
    Proc.quick = null;
    Proc.quickTests = {};
    /** For a page filter: true when the row passes the card rule that is switched on (if any). */
    Proc.quickOk = function (row) {
        var t = Proc.quick && Proc.quickTests[Proc.quick];
        return !t || !!t(row);
    };
    $(function () {
        $('.proc-tile[data-set], .proc-tile[data-quick], .proc-tile[data-all], .proc-tile[data-href]').addClass('clickable')
            .attr({ role: 'button', tabindex: 0, title: 'Click to show these' });
    });
    $(document).on('click keydown', '.proc-tile.clickable', function (e) {
        if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') { return; }
        e.preventDefault();
        var $t = $(this);
        if ($t.data('href')) {
            var href = String($t.data('href'));
            window.location.href = href + (href.indexOf('?') === -1 ? '?' : '&') + 'k=' + encodeURIComponent(Proc.key());
            return;
        }
        var wasOn = $t.hasClass('active');
        var $bar = $('.pf-bar').first();
        var dateChanged = resetFilters($bar);
        Proc.quick = null;
        $('.proc-tile').removeClass('active');
        if (!wasOn && !$t.is('[data-all]')) {
            var set = $t.data('set') || {};
            Object.keys(set).forEach(function (id) { $('#' + id).val(set[id]); });
            Proc.quick = $t.data('quick') || null;
            $t.addClass('active');
        }
        if ($t.data('view')) { $('.view-switch .btn[data-view="' + $t.data('view') + '"]').trigger('click'); }
        filtersChanged($bar, dateChanged);
    });


    /* ---------- Summary tiles get an icon that matches their label ---------- */
    var TILE_ICONS = [
        [/late|passed/i, 'fa-clock-o'], [/reject|returned|not in use|out of stock/i, 'fa-exclamation-triangle'],
        [/low|fix|check/i, 'fa-bell'], [/value|₹/i, 'fa-inr'], [/vendor/i, 'fa-truck'], [/people/i, 'fa-users'],
        [/seed|sowing/i, 'fa-leaf'], [/order|approval|waiting/i, 'fa-file-text-o'], [/receipt|received/i, 'fa-download'],
        [/slip|given/i, 'fa-hand-o-right'], [/stock|in use/i, 'fa-cubes'], [/debit/i, 'fa-sticky-note-o'], [/./, 'fa-tags']
    ];
    Proc.tileIcons = function () {
        $('.proc-tile').each(function () {
            if ($(this).children('.tile-ic').length) { return; }
            var lbl = $(this).children('.lbl').text();
            var ic = TILE_ICONS.filter(function (t) { return t[0].test(lbl); })[0][1];
            $(this).prepend('<span class="tile-ic" aria-hidden="true"><i class="fa ' + ic + '"></i></span>');
        });
    };
    $(Proc.tileIcons);
    /* ---------- Tables fill the rest of the screen ---------- */

    /** Give every visible table area the height that is left below it, so the page itself does not need to scroll. */
    Proc.fitTables = function () {
        $('.proc-table-wrap:visible').each(function () {
            var top = this.getBoundingClientRect().top + window.pageYOffset;
            var below = $('.proc-savebar.show:visible, .proc-savebar:not(.sel-bar):visible').outerHeight() || 0;
            var h = Math.max(320, Math.floor(window.innerHeight - top - below - 18));
            this.style.maxHeight = h + 'px';
        });
    };
    $(function () { Proc.fitTables(); setTimeout(Proc.fitTables, 300); });
    $(window).on('load resize', Proc.fitTables);
    $(document).ajaxComplete(function () { setTimeout(Proc.fitTables, 50); });
    $(document).on('click', '.view-switch .btn', function () { setTimeout(Proc.fitTables, 0); });

    /* ---------- Click a column heading to sort (up, then down) ---------- */

    /** Value of a cell for sorting: dates dd-mm-yyyy, numbers (1,04,000 / 5,000.00), or text. Empty and "—" go last. */
    function sortValue(td) {
        var t = $.trim(td.getAttribute('data-sort') || td.textContent || '');
        if (!t || t === '—' || t === '-' || t === '–') { return null; }
        var d = t.match(/^(\d{2})-(\d{2})-(\d{4})/);
        if (d) { return { n: Number(d[3] + d[2] + d[1]) }; }
        if (/^[-\d₹]/.test(t)) {
            var m = t.replace(/[₹,\s]/g, '').match(/^-?\d+(\.\d+)?/);
            if (m) { return { n: parseFloat(m[0]) }; }
        }
        return { s: t.toLowerCase() };
    }

    function compareValues(a, b, dir) {
        if (a === null && b === null) { return 0; }
        if (a === null) { return 1; }            // empty cells always at the bottom
        if (b === null) { return -1; }
        var r;
        if (a.n !== undefined && b.n !== undefined) { r = a.n - b.n; }
        else if (a.n !== undefined) { r = -1; }  // numbers before words
        else if (b.n !== undefined) { r = 1; }
        else { r = a.s.localeCompare(b.s, undefined, { numeric: true }); }
        return dir === 'desc' ? -r : r;
    }

    function applySort(table) {
        var col = table.getAttribute('data-sort-col');
        if (col === null) { return; }
        col = Number(col);
        var dir = table.getAttribute('data-sort-dir') || 'asc';
        var tbody = table.tBodies[0];
        if (!tbody) { return; }
        var heads = table.tHead ? table.tHead.rows[0].cells.length : 0;
        var rows = [], others = [];
        $(tbody.rows).each(function () {
            (this.cells.length === heads ? rows : others).push(this);
        });
        if (rows.length < 2) { return; }
        var keyed = rows.map(function (tr, i) { return { tr: tr, v: sortValue(tr.cells[col]), i: i }; });
        keyed.sort(function (a, b) { return compareValues(a.v, b.v, dir) || a.i - b.i; });
        table._sorting = true;
        keyed.forEach(function (k) { tbody.appendChild(k.tr); });
        others.forEach(function (tr) { tbody.appendChild(tr); });   // "only first 500" notes stay last
        // Throw away the change notes our own re-ordering just made, or the watcher would sort again forever
        if (table._sortObserver) { table._sortObserver.takeRecords(); }
        table._sorting = false;
    }

    /**
     * Sr. no. column on every list table: added after the tick-box column (or first). The number itself comes
     * from a CSS counter, so it is always 1, 2, 3 ... in the order shown, after sorting or filtering too.
     */
    /** Icon for an action button, picked from its text (Open, Edit, Give ...). */
    var ACTION_ICONS = [
        [/^open|^view/i, 'fa-eye'], [/^edit/i, 'fa-pencil'], [/^approve/i, 'fa-check'], [/^receive/i, 'fa-truck'],
        [/^give|^issue/i, 'fa-hand-o-right'], [/^order/i, 'fa-shopping-cart'], [/^history/i, 'fa-history'],
        [/^stop using/i, 'fa-ban'], [/^use again/i, 'fa-check-circle'], [/seeds per packet|^set/i, 'fa-sliders'],
        [/^cancel/i, 'fa-times'], [/^print/i, 'fa-print'], [/back$|^return/i, 'fa-undo']
    ];
    /** "Action" heading over the buttons column, and an icon on every button in it. */
    function actionCells(table) {
        $(table.tHead ? table.tHead.rows[0].cells : []).filter('.row-actions').each(function () {
            if (!$.trim(this.textContent)) { this.textContent = 'Action'; }
        });
        $(table.tBodies[0]).find('td.row-actions .btn').each(function () {
            if ($(this).children('i.fa').length) { return; }
            var txt = $.trim($(this).text());
            var m = ACTION_ICONS.filter(function (a) { return a[0].test(txt); })[0];
            if (m) { $(this).prepend('<i class="fa ' + m[1] + '" aria-hidden="true"></i> '); }
        });
    }

    function srPos(table) { return $(table).hasClass("sticky-first") ? 1 : 0; }
    function srFill(table) {
        if (!table.tHead || !table.tBodies[0]) { return; }
        var head = table.tHead.rows[0], p = srPos(table);
        if (!table._srReady) {
            table._srReady = true;
            $(table).addClass("has-sr");
            var th = document.createElement("th");
            th.className = "sr-col no-sort";
            th.textContent = "Sr.";
            head.insertBefore(th, head.cells[p] || null);
        }
        var n = head.cells.length;
        $(table.tBodies[0].rows).each(function () {
            var c = this.cells;
            if (c.length === 1 && c[0].colSpan > 1) {          // "Loading" / "No rows" line spans the table
                if (!this._srDone) { c[0].colSpan += 1; this._srDone = true; }
                return;
            }
            if (c.length === n - 1) {
                var td = document.createElement("td");
                td.className = "sr-col";
                this.insertBefore(td, c[p] || null);
            }
            if (this.cells.length === n) { this.classList.add("sr-row"); }
        });
        // Totals row: widen its first cell so the totals stay under their own columns
        $(table.tFoot ? table.tFoot.rows : []).each(function () {
            if (this._srDone || !this.cells.length) { return; }
            var span = 0;
            $(this.cells).each(function () { span += this.colSpan || 1; });
            if (span === n - 1) { this.cells[0].colSpan = (this.cells[0].colSpan || 1) + 1; }
            this._srDone = true;
        });
        actionCells(table);
    }
    Proc.srFill = srFill;

    /** Mark headings as sortable and keep the chosen order when the page redraws the rows. */
    function setupSort(table) {
        if (table._sortReady || !table.tHead || !table.tBodies[0]) { return; }
        table._sortReady = true;
        srFill(table);
        $(table.tHead.rows[0].cells).each(function () {
            var $th = $(this);
            if ($th.find('input').length || $th.hasClass('row-actions') || $th.hasClass('no-sort') || !$.trim($th.text())) { return; }
            $th.addClass('sortable').attr('title', 'Click to sort');
        });
        if (window.MutationObserver) {
            table._sortObserver = new MutationObserver(function () {
                if (table._sorting) { return; }
                srFill(table);       // new rows get their Sr. cell before they are sorted
                applySort(table);
                table._sortObserver.takeRecords();
            });
            table._sortObserver.observe(table.tBodies[0], { childList: true });
        }
    }

    $(function () { $('.proc-table-wrap table').each(function () { setupSort(this); }); });

    $(document).on('click', '.proc-table-wrap thead th.sortable', function () {
        var table = $(this).closest('table')[0];
        var col = this.cellIndex;
        var same = Number(table.getAttribute('data-sort-col')) === col && table.getAttribute('data-sort-col') !== null;
        var dir = same && table.getAttribute('data-sort-dir') === 'asc' ? 'desc' : 'asc';
        table.setAttribute('data-sort-col', col);
        table.setAttribute('data-sort-dir', dir);
        $(table.tHead.rows[0].cells).removeClass('sort-asc sort-desc');
        $(this).addClass('sort-' + dir);
        applySort(table);
    });

    /* ---------- number boxes: digits only ----------
     * Every <input type="number"> in the module takes only digits: no minus, no "+", no "e", no letters.
     * A decimal point is allowed only when the box takes decimals (step "any" or a step like 0.01); boxes
     * with no step (credit days, decimal places) take whole numbers only. Decimals are cut to the step
     * (0.01 -> 2 places, "any" -> 3 places, like the stock tables). Pasted text is cleaned, a value above
     * "max" is brought down to max, and the mouse wheel no longer changes a focused box by accident.
     * Works for boxes added later (table rows, pop-ups) because the handlers sit on the document. */
    function numInfo(el) {
        var step = (el.getAttribute('step') || '').toLowerCase();
        var places = 0;
        if (step === 'any') { places = 3; }
        else if (step && Number(step) > 0 && Math.floor(Number(step)) !== Number(step)) {
            places = Math.min(4, (String(step).split('.')[1] || '').length);
        }
        var min = el.getAttribute('min');
        if (min && /\./.test(min)) { places = Math.max(places, (min.split('.')[1] || '').length); }
        var max = el.getAttribute('max');
        return { places: places, max: max !== null && max !== '' && !isNaN(Number(max)) ? Number(max) : null };
    }

    /** Keep digits and (when allowed) one decimal point with at most `places` decimals. */
    function cleanNum(text, info) {
        var t = String(text == null ? '' : text).replace(/,/g, '').replace(info.places ? /[^0-9.]/g : /[^0-9]/g, '');
        if (info.places) {
            var i = t.indexOf('.');
            if (i >= 0) { t = t.slice(0, i + 1) + t.slice(i + 1).replace(/\./g, '').slice(0, info.places); }
        }
        if (info.max !== null && t !== '' && t !== '.' && Number(t) > info.max) { t = String(info.max); }
        return t;
    }
    Proc.cleanNum = function (el) { return cleanNum(el.value, numInfo(el)); };

    $(document).on('keydown', 'input[type=number]', function (e) {
        if (e.ctrlKey || e.metaKey || e.altKey) { return; }   // copy, paste, select all ...
        var k = e.key;
        if (!k || k.length !== 1) { return; }                 // arrows, Tab, Backspace, Delete, Enter ...
        if (/[0-9]/.test(k)) { return; }
        if ((k === '.' ) && numInfo(this).places > 0) { return; }
        e.preventDefault();                                   // minus, plus, e, letters, comma, spaces ...
    });

    // Text put in all at once (drag and drop, some phone keyboards, autofill): clean it instead of losing it.
    $(document).on('beforeinput', 'input[type=number]', function (e) {
        var ev = e.originalEvent || e, data = ev.data;
        if (!data || data.length < 2 || !/^insert/.test(ev.inputType || '')) { return; }
        var info = numInfo(this);
        if (cleanNum(data, info) === data) { return; }
        e.preventDefault();
        var t = cleanNum(String(this.value || '') + data, info);
        this.value = t === '.' ? '' : t;
        $(this).trigger('input').trigger('change');
    });

    $(document).on('paste', 'input[type=number]', function (e) {
        var cd = (e.originalEvent || e).clipboardData;
        if (!cd) { return; }
        e.preventDefault();
        var t = cleanNum(cd.getData('text'), numInfo(this));
        if (t === '.') { t = ''; }
        this.value = t;
        $(this).trigger('input').trigger('change');
    });

    $(document).on('input', 'input[type=number]', function () {
        // The browser gives '' for text it cannot read as a number (for example "1-2"): empty the box then.
        if (this.validity && this.validity.badInput) { this.value = ''; return; }
        var v = this.value;
        if (v === '') { return; }
        var info = numInfo(this), n = Number(v);
        if (n < 0) { this.value = String(Math.abs(n)); v = this.value; n = Number(v); }   // e.g. arrow keys past 0 on an old browser
        if (info.max !== null && n > info.max) { this.value = String(info.max); return; }
        if (info.places === 0 && /\./.test(v)) { this.value = String(Math.floor(n)); return; }
        var dot = v.indexOf('.');
        if (dot >= 0 && v.length - dot - 1 > info.places) { this.value = v.slice(0, dot + 1 + info.places); }
    });

    // Scrolling the page with the mouse over a focused number box must not change its value.
    $(document).on('wheel', 'input[type=number]', function () { if (document.activeElement === this) { this.blur(); } });

    window.Proc = Proc;
})(jQuery, window);
