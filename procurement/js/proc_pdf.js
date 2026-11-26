/* Procurement: "PDF" button on the detail pages (order, goods receipt, return, give-stock slip).
   Builds a real A4 PDF (text, not a picture) from the document on the page (.po-doc), in the same green design.
   Uses jsPDF + jsPDF-AutoTable, which footer.php loads. */
(function ($, P) {
    'use strict';

    var GREEN = [27, 94, 32], GREEN2 = [46, 125, 50], DEEP = [20, 83, 45], TINT = [246, 251, 246], LINE = [215, 232, 216];
    var INK = [17, 24, 39], GREY = [75, 85, 99];
    var M = 12;          // page margin, mm
    var PAGE_H = 297, PAGE_W = 210, BOTTOM = 282;

    /** Text as the PDF font can print it (no ₹ in the standard fonts). */
    function clean(s) {
        return String(s == null ? '' : s).replace(/₹/g, 'Rs').replace(/ /g, ' ').replace(/[ \t]+/g, ' ')
            .replace(/\n\s*\n+/g, '\n').trim();
    }
    /** Visible text of an element, leaving out anything marked no-print. */
    function textOf(el) {
        var $c = $(el).clone();
        $c.find('.no-print, script, style').remove();
        $c.find('br').replaceWith('\n');
        $c.find('div, li, p, tr').each(function () { $(this).append('\n'); });
        return clean($c.text());
    }

    function build() {
        var JsPDF = window.jspdf && window.jspdf.jsPDF;
        var $doc = $('.po-doc').first();
        if (!JsPDF || !$doc.length) {
            P.error('The PDF tool did not load. Please refresh the page and try again, or use Print.', 'Could not make the PDF');
            return;
        }
        var pdf = new JsPDF({ unit: 'mm', format: 'a4' });
        if (typeof pdf.autoTable !== 'function') {
            P.error('The PDF table tool did not load. Please refresh the page and try again, or use Print.', 'Could not make the PDF');
            return;
        }
        var y = 0;
        function need(h) {
            if (y + h > BOTTOM) { pdf.addPage(); y = 16; }
        }

        /* ---- 1. Green title band ---- */
        var $head = $doc.children('.d-flex').first();
        var company = clean($head.find('.co-name').first().text());
        var address = clean($head.find('.co-name').first().nextAll('.small, .text-muted').first().text());
        var $right = $head.find('.text-right').first();
        var title = clean($right.find('h2').text());
        var number = clean($right.find('.font-monospace').first().text());
        var extra = $right.children('.small').map(function () { return clean($(this).text()); }).get().filter(Boolean);

        var bandH = Math.max(32, 22 + extra.length * 4.6);
        pdf.setFillColor.apply(pdf, GREEN);
        pdf.rect(0, 0, PAGE_W, bandH, 'F');
        pdf.setFillColor.apply(pdf, GREEN2);
        pdf.triangle(PAGE_W * 0.55, 0, PAGE_W, 0, PAGE_W, bandH, 'F');
        pdf.setFillColor(129, 199, 132); pdf.rect(0, bandH, PAGE_W * 0.55, 1.4, 'F');
        pdf.setFillColor(255, 179, 0); pdf.rect(PAGE_W * 0.55, bandH, PAGE_W * 0.25, 1.4, 'F');
        pdf.setFillColor(239, 143, 0); pdf.rect(PAGE_W * 0.8, bandH, PAGE_W * 0.2, 1.4, 'F');

        pdf.setTextColor(255, 255, 255);
        pdf.setFont('helvetica', 'bold'); pdf.setFontSize(17);
        pdf.text(company || 'Karjee Farms', M, 14);
        pdf.setFont('helvetica', 'normal'); pdf.setFontSize(8.5);
        pdf.text(pdf.splitTextToSize(address, 95), M, 20);
        pdf.setFont('helvetica', 'bold'); pdf.setFontSize(16);
        pdf.text(title, PAGE_W - M, 14, { align: 'right' });
        if (number) {
            pdf.setFontSize(10.5);
            var nw = pdf.getTextWidth(number) + 6;
            pdf.setFillColor(255, 255, 255);
            pdf.setGState && pdf.setGState(new pdf.GState({ opacity: 0.18 }));
            pdf.roundedRect(PAGE_W - M - nw, 17, nw, 6.4, 1.2, 1.2, 'F');
            pdf.setGState && pdf.setGState(new pdf.GState({ opacity: 1 }));
            pdf.text(number, PAGE_W - M - 3, 21.6, { align: 'right' });
        }
        pdf.setFont('helvetica', 'normal'); pdf.setFontSize(8.5);
        extra.forEach(function (t, i) {
            var warn = /draft|cancel/i.test(t);
            if (warn) { pdf.setFont('helvetica', 'bold'); pdf.setTextColor(255, 205, 210); }
            pdf.text(t, PAGE_W - M, 27.5 + i * 4.6, { align: 'right' });
            if (warn) { pdf.setFont('helvetica', 'normal'); pdf.setTextColor(255, 255, 255); }
        });
        y = bandH + 8;

        /* ---- 2. The rest of the document, in page order ---- */
        $doc.children().not($head).not('.no-print').each(function () {
            var $el = $(this);
            if ($el.find('.box').length) { boxes($el.find('.box')); return; }
            if ($el.is('.table-responsive, table') || $el.children('table.lines').length || $el.find('table.lines').length && !$el.find('table.tot').length) {
                $el.find('table.lines').addBack('table.lines').each(function () { lines(this); });
                $el.children().not('.table-responsive, table').each(function () { para(textOf(this), this); });
                return;
            }
            if ($el.find('table.tot').length) { totals($el); return; }
            if ($el.find('.sign').length) { signs($el.find('.sign')); return; }
            para(textOf(this), this);
        });

        /* ---- page footer ---- */
        var pages = pdf.internal.getNumberOfPages();
        var d = new Date();
        var made = ('0' + d.getDate()).slice(-2) + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + d.getFullYear();
        for (var p = 1; p <= pages; p++) {
            pdf.setPage(p);
            pdf.setDrawColor.apply(pdf, LINE); pdf.setLineWidth(0.3);
            pdf.line(M, PAGE_H - 11, PAGE_W - M, PAGE_H - 11);
            pdf.setFont('helvetica', 'normal'); pdf.setFontSize(7.5); pdf.setTextColor.apply(pdf, GREY);
            pdf.text((company || 'Karjee Farms') + '  ·  ' + title + ' ' + number + '  ·  made on ' + made, M, PAGE_H - 7);
            pdf.text('Page ' + p + ' of ' + pages, PAGE_W - M, PAGE_H - 7, { align: 'right' });
        }
        pdf.save((number || title || 'document').replace(/[\/\\:*?"<>| ]+/g, '-') + '.pdf');

        /* ---------- parts ---------- */

        function boxes($boxes) {
            var gap = 6, n = $boxes.length, w = (PAGE_W - 2 * M - gap * (n - 1)) / n;
            var data = $boxes.map(function () {
                var $b = $(this).clone();
                var ttl = clean($b.find('.ttl').first().text());
                $b.find('.ttl').first().remove();
                var main = clean($b.children('.font-weight-bold').first().text());
                $b.children('.font-weight-bold').first().remove();
                var rest = textOf($b[0]).split('\n').map(clean).filter(Boolean);
                pdf.setFontSize(8.8);
                var restLines = [];
                rest.forEach(function (r) { restLines = restLines.concat(pdf.splitTextToSize(r, w - 9)); });
                return { ttl: ttl, main: main, rest: restLines };
            }).get();
            var h = Math.max.apply(null, data.map(function (b) { return 10 + (b.main ? 5.5 : 0) + b.rest.length * 4.2 + 3; }));
            need(h);
            data.forEach(function (b, i) {
                var x = M + i * (w + gap);
                pdf.setFillColor.apply(pdf, TINT); pdf.setDrawColor.apply(pdf, LINE); pdf.setLineWidth(0.3);
                pdf.roundedRect(x, y, w, h, 2, 2, 'FD');
                pdf.setFillColor.apply(pdf, GREEN2); pdf.rect(x, y, 1.3, h, 'F');
                var ty = y + 6;
                pdf.setFont('helvetica', 'bold'); pdf.setFontSize(7.8); pdf.setTextColor.apply(pdf, GREEN);
                pdf.text(b.ttl.toUpperCase(), x + 5, ty);
                ty += 5.5;
                if (b.main) {
                    pdf.setFontSize(11.5); pdf.setTextColor.apply(pdf, INK);
                    pdf.text(pdf.splitTextToSize(b.main, w - 9)[0], x + 5, ty);
                    ty += 5.2;
                }
                pdf.setFont('helvetica', 'normal'); pdf.setFontSize(8.8); pdf.setTextColor.apply(pdf, INK);
                b.rest.forEach(function (r) { pdf.text(r, x + 5, ty); ty += 4.2; });
            });
            y += h + 6;
        }

        function lines(table) {
            var $t = $(table);
            var keep = [];
            var head = [];
            $t.find('thead tr').first().children('th, td').each(function (i) {
                if ($(this).hasClass('no-print')) { return; }
                keep.push(i);
                head.push(clean($(this).text()));
            });
            var right = keep.map(function (i) { return $t.find('thead tr').first().children().eq(i).hasClass('num'); });
            var body = [];
            $t.find('tbody tr').each(function () {
                var cells = $(this).children('td, th');
                if (cells.length === 1) { body.push([{ content: textOf(cells[0]), colSpan: keep.length, styles: { fontStyle: 'italic' } }]); return; }
                body.push(keep.map(function (i) { return textOf(cells[i]); }));
            });
            var foot = [];
            $t.find('tfoot tr').each(function () {
                var row = [];
                $(this).children('td, th').each(function () {
                    if ($(this).hasClass('no-print')) { return; }
                    row.push({ content: textOf(this), colSpan: Number(this.colSpan) || 1 });
                });
                foot.push(row);
            });
            var colStyles = {};
            right.forEach(function (r, i) { if (r) { colStyles[i] = { halign: 'right' }; } });
            pdf.autoTable({
                startY: y, head: [head], body: body, foot: foot.length ? foot : undefined, margin: { left: M, right: M, bottom: 16 },
                theme: 'grid', columnStyles: colStyles, showFoot: 'lastPage',
                styles: { font: 'helvetica', fontSize: 8.8, cellPadding: 2.2, textColor: INK, lineColor: LINE, lineWidth: 0.2, valign: 'top' },
                headStyles: { fillColor: GREEN, textColor: 255, fontStyle: 'bold', fontSize: 8, halign: 'left' },
                footStyles: { fillColor: [232, 245, 233], textColor: DEEP, fontStyle: 'bold' },
                alternateRowStyles: { fillColor: TINT },
                didParseCell: function (h) { if (h.section === 'head' && right[h.column.index]) { h.cell.styles.halign = 'right'; } }
            });
            y = pdf.lastAutoTable.finalY + 6;
        }

        function totals($row) {
            var $tot = $row.find('table.tot').first();
            var rows = $tot.find('tr').map(function () {
                var c = $(this).children('td, th');
                return [[clean($(c[0]).text()), clean($(c[1]).text())]];
            }).get();
            var grandIdx = $tot.find('tr').index($tot.find('tr.grand').first());
            var $left = $row.children().filter(function () { return !$(this).find('table.tot').length; });
            var leftText = $left.map(function () { return textOf(this); }).get().join('\n');
            var totW = 78, leftW = PAGE_W - 2 * M - totW - 8;
            pdf.setFontSize(8.8);
            var leftLines = [];
            leftText.split('\n').forEach(function (l) { leftLines = leftLines.concat(pdf.splitTextToSize(l, leftW)); });
            need(Math.min(60, Math.max(rows.length * 7.5, leftLines.length * 4.2)) + 4);
            var startY = y;
            pdf.autoTable({
                startY: startY, body: rows, theme: 'grid', tableWidth: totW, margin: { left: PAGE_W - M - totW, right: M },
                styles: { font: 'helvetica', fontSize: 9.5, cellPadding: 2.4, textColor: INK, lineColor: LINE, lineWidth: 0.2 },
                columnStyles: { 1: { halign: 'right' } },
                didParseCell: function (h) {
                    if (h.row.index === grandIdx) {
                        h.cell.styles.fillColor = GREEN; h.cell.styles.textColor = 255; h.cell.styles.fontStyle = 'bold'; h.cell.styles.fontSize = 11;
                    }
                }
            });
            var endTot = pdf.lastAutoTable.finalY;
            var ly = startY + 4;
            leftLines.forEach(function (l) {
                l = clean(l);
                if (!l || ly > BOTTOM) { return; }
                pdf.setFontSize(8.8);
                var lab = l.match(/^([^:]{2,30}:)\s*(.*)$/);
                if (/^(terms|note for|why |reason)/i.test(l) && !lab) {          // a heading line
                    ly += 1.5;
                    pdf.setFont('helvetica', 'bold'); pdf.setTextColor.apply(pdf, GREEN);
                    pdf.text(l, M, ly);
                } else if (lab) {                                               // "Label: value"
                    pdf.setFont('helvetica', 'bold'); pdf.setTextColor.apply(pdf, GREEN);
                    pdf.text(lab[1], M, ly);
                    var lw = pdf.getTextWidth(lab[1] + ' ');
                    pdf.setFont('helvetica', 'normal'); pdf.setTextColor.apply(pdf, INK);
                    pdf.text(lab[2], M + lw, ly);
                } else {
                    pdf.setFont('helvetica', 'normal'); pdf.setTextColor.apply(pdf, INK);
                    pdf.text(l, M, ly);
                }
                ly += 4.2;
            });
            y = Math.max(endTot, ly) + 6;
        }

        function para(text, el) {
            if (!text) { return; }
            var warn = $(el).is('.text-danger') || $(el).find('.text-danger').length;
            pdf.setFont('helvetica', 'normal'); pdf.setFontSize(8.8);
            var all = [];
            text.split('\n').forEach(function (l) { all = all.concat(pdf.splitTextToSize(l, PAGE_W - 2 * M)); });
            need(all.length * 4.2 + 2);
            pdf.setTextColor.apply(pdf, warn ? [198, 40, 40] : INK);
            all.forEach(function (l) { pdf.text(l, M, y + 3); y += 4.2; });
            y += 3;
        }

        function signs($signs) {
            need(26);
            var n = $signs.length, gap = 10, w = (PAGE_W - 2 * M - gap * (n - 1)) / n;
            var ly = Math.max(y + 18, y);
            $signs.each(function (i) {
                var x = M + i * (w + gap);
                var parts = textOf(this).split('\n').map(clean).filter(Boolean);
                pdf.setDrawColor(156, 163, 175); pdf.setLineWidth(0.3);
                pdf.setLineDashPattern && pdf.setLineDashPattern([1.2, 1], 0);
                pdf.line(x, ly, x + w, ly);
                pdf.setLineDashPattern && pdf.setLineDashPattern([], 0);
                pdf.setFont('helvetica', 'normal'); pdf.setFontSize(8.5); pdf.setTextColor.apply(pdf, GREY);
                pdf.text(parts[0] || '', x + w / 2, ly + 4.5, { align: 'center' });
                if (parts[1]) { pdf.setFont('helvetica', 'bold'); pdf.setTextColor.apply(pdf, INK); pdf.text(parts.slice(1).join(' '), x + w / 2, ly + 9, { align: 'center' }); }
            });
            y = ly + 14;
        }
    }

    $(document).on('click', '.js-pdf', function () {
        var $b = $(this).prop('disabled', true);
        setTimeout(function () {
            try { build(); } catch (e) { P.error('Something went wrong while making the PDF: ' + e.message, 'Could not make the PDF'); }
            $b.prop('disabled', false);
        }, 30);
    });
})(jQuery, window.Proc);
