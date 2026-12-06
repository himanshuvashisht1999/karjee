/* Polyhouse > Receive from Grafting > Scan trays (receive_scan.php, ajax/poly_ajax.php).
 * Pick the location, scan one tray of each order -> a card per order: total sent, trays received (less = the grafting unit is told),
 * bed lines (polyhouse + bed + trays, any polyhouses of the location; room = capacity - trays in the bed now - trays put on it by
 * other lines/cards) -> Receive all (one save). */
(function ($) {
    'use strict';

    var init = { waiting: [], pending: [] }, cards = [], busy = false;

    function pl(n, w) { return GF.n(n) + ' ' + w + (+n === 1 ? '' : 's'); }
    function num(v) { var n = parseInt(v, 10); return isNaN(n) ? 0 : n; }
    function phInfo(c, ph) { return c.polyhouses.filter(function (p) { return String(p.id) === String(ph); })[0]; }
    function bedInfo(c, ph, bed) { var p = phInfo(c, ph); return p ? p.beds.filter(function (b) { return b.bed === bed; })[0] : null; }
    function placed(c) { return c.rows.reduce(function (a, r) { return a + (r.ph && r.bed ? num(r.n) : 0); }, 0); }
    // trays other cards (and other lines of this card) put on this bed of this polyhouse
    function usedElsewhere(c, ph, bed, rowIdx) {
        var u = 0;
        cards.forEach(function (o) {
            o.rows.forEach(function (r, j) { if (String(r.ph) === String(ph) && r.bed === bed && !(o === c && j === rowIdx)) { u += num(r.n); } });
        });
        return u;
    }
    function room(c, ph, bed, rowIdx) { var b = bedInfo(c, ph, bed); return b ? Math.max(0, b.free - usedElsewhere(c, ph, bed, rowIdx)) : 0; }
    function phRoom(c, ph, rowIdx) {
        var p = phInfo(c, ph);
        return p ? p.beds.reduce(function (a, b) { return a + room(c, ph, b.bed, rowIdx); }, 0) : 0;
    }

    /* ---------- location ---------- */
    function loadInit(keep) {
        GF.post({ action: 'recv_init' }).done(function (r) {
            init = r.data;
            var ids = {};
            init.waiting.forEach(function (l) { ids[l.id] = true; });
            keep = keep || localStorage.getItem('gfRecvLoc') || '';
            $('#rsLoc').html('<option value="">' + (init.waiting.length ? 'Pick location' : 'No trays waiting in any location') + '</option>' + init.waiting.map(function (l) {
                return '<option value="' + GF.esc(l.id) + '">' + GF.esc(l.name) + ' · ' + pl(l.trays, 'tray') + ' waiting</option>';
            }).join('')).val(ids[keep] ? keep : (init.waiting.length === 1 ? String(init.waiting[0].id) : ''));
            if ($('#rsLoc').val() === null) { $('#rsLoc').val(''); }
            waiting();
        }).fail(function (m) { say(m, false); });
    }
    function waiting() {
        var loc = $('#rsLoc').val();
        var list = init.pending.filter(function (p) { return String(p.to_locationid) === loc; });
        var tot = list.reduce(function (a, p) { return a + +p.trays; }, 0);
        $('#rsWait').html(loc ? (list.length ? pl(list.length, 'order') + ' · ' + pl(tot, 'tray') + ' waiting: ' +
            list.map(function (p) { return '<b class="mono">' + GF.esc(p.stockorder_no) + '</b> (' + p.trays + ')'; }).join(', ') : 'Nothing waiting in this location.') : '');
    }

    /* ---------- scan -> card ---------- */
    function add(fromCam) {
        var code = (typeof fromCam === 'string' ? fromCam : $('#rsScan').val()).trim().toUpperCase();
        $('#rsScan').val('');
        $('#rsMsg').text('');
        if (!code || busy) { return; }
        busy = true;
        GF.post({ action: 'recv_lookup', barcode: code, location: $('#rsLoc').val() }).done(function (r) {
            var c = r.data, had = cards.filter(function (x) { return x.stockorder_no === c.stockorder_no; })[0];
            if (had) {
                say(code + ': ' + c.stockorder_no + ' is already in the list (card ' + (cards.indexOf(had) + 1) + ').', false);
                flash(had.stockorder_no);
                return;
            }
            if (!$('#rsLoc').val()) { $('#rsLoc').val(String(c.locationid)); localStorage.setItem('gfRecvLoc', c.locationid); waiting(); }
            c.got = c.trays;
            c.remark = '';
            c.rows = [];
            cards.push(c);
            fill(c);
            render();
            flash(c.stockorder_no);
            say(code + ' · ' + c.stockorder_no + ' · ' + pl(c.trays, 'tray') + ' sent. Check the beds.', true);
            if (fromCam && navigator.vibrate) { navigator.vibrate(80); }
        }).fail(function (m) { say(m, false); }).always(function () { busy = false; if (!cam) { $('#rsScan').trigger('focus'); } });
    }

    function say(m, ok) {
        $('#rsMsg').toggleClass('gf-warn', !ok).toggleClass('ok-txt', !!ok).text(m);
        $('#rsLast').text(m).toggleClass('ok', !!ok);
    }
    function flash(order) {
        var $c = $('#rsBody .ss-card').filter(function () { return $(this).data('order') === order; });
        $c.addClass('dc-changed');
        setTimeout(function () { $c.removeClass('dc-changed'); }, 1500);
    }

    // put the trays not yet on a bed on beds with room: the polyhouses already picked on this card first, then the others, in order
    function fill(c) {
        c.rows = c.rows.filter(function (r) { return r.ph && r.bed && num(r.n) > 0; });
        var left = c.got - placed(c), mine = {};
        c.rows.forEach(function (r) { mine[r.ph] = true; });
        var order = c.polyhouses.filter(function (p) { return mine[p.id]; }).concat(c.polyhouses.filter(function (p) { return !mine[p.id]; }));
        order.forEach(function (p) {
            p.beds.forEach(function (b) {
                if (left <= 0) { return; }
                var row = c.rows.filter(function (r) { return String(r.ph) === String(p.id) && r.bed === b.bed; })[0], idx = row ? c.rows.indexOf(row) : -1;
                var free = room(c, p.id, b.bed, idx) - (row ? num(row.n) : 0);
                if (free <= 0) { return; }
                var n = Math.min(free, left);
                if (row) { row.n = num(row.n) + n; } else { c.rows.push({ ph: String(p.id), bed: b.bed, n: n }); }
                left -= n;
            });
        });
        if (!c.rows.length && c.got > 0) { c.rows.push({ ph: c.polyhouses.length === 1 ? String(c.polyhouses[0].id) : '', bed: '', n: '' }); }
    }

    /* ---------- cards ---------- */
    function phOptions(c, j) {
        var r = c.rows[j];
        return '<option value="">Pick polyhouse</option>' + c.polyhouses.map(function (p) {
            var rm = phRoom(c, p.id, j), own = String(r.ph) === String(p.id);
            return '<option value="' + p.id + '"' + (own ? ' selected' : '') + (rm > 0 || own ? '' : ' disabled') + '>' +
                GF.esc(p.name) + ' · ' + (p.beds.length ? (rm > 0 ? 'room ' + rm : 'full') : 'no beds') + '</option>';
        }).join('');
    }
    function bedOptions(c, j) {
        var r = c.rows[j], p = phInfo(c, r.ph);
        if (!p) { return '<option value="">Pick polyhouse first</option>'; }
        return '<option value="">Pick bed</option>' + p.beds.map(function (b) {
            var rm = room(c, p.id, b.bed, j), own = r.bed === b.bed;
            return '<option value="' + GF.esc(b.bed) + '"' + (own ? ' selected' : '') + (rm > 0 || own ? '' : ' disabled') + '>' +
                GF.esc(b.bed) + ' · ' + (rm > 0 ? 'room ' + rm : 'full') + '</option>';
        }).join('');
    }

    // compact card: [order + product + sent] [trays received] [beds] [remove]; stacks on a phone
    function cardHtml(c, i) {
        var from = {};
        c.sends.forEach(function (s) { from[s.from] = true; });
        return '<div class="ss-card rs-card" data-order="' + GF.esc(c.stockorder_no) + '" data-i="' + i + '">' +
            '<div class="rs-a"><span class="ss-no">' + (i + 1) + '</span>' +
                '<div class="ss-title"><b class="mono">' + GF.esc(c.stockorder_no) + '</b><span title="' + GF.esc(c.product_name) + '">' + GF.esc(c.product_name) + '</span>' +
                '<small title="' + GF.esc(c.sends.map(function (s) { return s.send_no; }).join(', ')) + '">To ' + GF.esc(c.location) + ' · Sent <b>' + pl(c.trays, 'tray') + '</b> · ' + GF.n(c.plants) + ' plants · ' + GF.esc(Object.keys(from).join(', ')) + '</small></div>' +
                '<button type="button" class="btn btn-sm btn-light border rsDel rs-del-m" title="Remove"><i class="fa fa-trash"></i></button></div>' +
            '<div class="rs-b"><label>Trays received</label>' +
                '<div class="ss-step"><button type="button" class="btn btn-light border rsGotStep" data-d="-1" aria-label="One less">−</button>' +
                '<input type="number" inputmode="numeric" class="form-control ssN rsGot" min="0" max="' + c.trays + '" step="1" value="' + c.got + '">' +
                '<button type="button" class="btn btn-light border rsGotStep" data-d="1" aria-label="One more">+</button></div>' +
                '<div class="rs-less"></div>' +
                '<input type="text" class="form-control rs-remark rsRemark" maxlength="400" placeholder="Why less (optional)" value="' + GF.esc(c.remark) + '"' + (c.got < c.trays ? '' : ' style="display:none"') + '></div>' +
            '<div class="rs-beds"><label>Put in polyhouse · bed</label>' +
                c.rows.map(function (r, j) {
                    return '<div class="rs-bed" data-j="' + j + '"><select class="form-control rsPhSel" title="Polyhouse">' + phOptions(c, j) + '</select>' +
                        '<select class="form-control rsBed" title="Bed">' + bedOptions(c, j) + '</select>' +
                        '<input type="number" inputmode="numeric" class="form-control rsN" min="1" step="1" value="' + GF.esc(r.n) + '" placeholder="Trays">' +
                        '<button type="button" class="btn btn-light border rsBedDel" title="Remove bed"><i class="fa fa-times"></i></button></div>';
                }).join('') +
                (c.polyhouses.some(function (p) { return p.beds.length; }) ? '' : '<div class="gf-msg gf-warn">No beds in the polyhouse master for the polyhouses of ' + GF.esc(c.location) + '.</div>') +
                '<div class="rs-bed-btns"><button type="button" class="btn btn-sm btn-gf-o rsBedAdd"><i class="fa fa-plus"></i> Polyhouse / bed</button> ' +
                '<button type="button" class="btn btn-sm btn-light border rsFill" title="Put the trays left on beds with room: polyhouses already picked first, then the others"><i class="fa fa-magic"></i> Fill</button>' +
                '<span class="rs-left"></span></div></div>' +
            '<button type="button" class="btn btn-sm btn-light border rsDel rs-del-d" title="Remove"><i class="fa fa-trash"></i></button>' +
            '</div>';
    }

    function render() {
        $('#rsBody').html(cards.map(cardHtml).join('') || '<div class="gf-empty">Pick the location and scan a tray of an order.</div>');
        $('#rsSaveBox').toggle(cards.length > 0);
        check();
    }
    function renderCard(i) {
        $('#rsBody .ss-card').eq(i).replaceWith(cardHtml(cards[i], i));
        // room on the other cards changed too: refresh their bed lists only
        $('#rsBody .ss-card').each(function (k) {
            if (k === i) { return; }
            var c = cards[k];
            $(this).find('.rs-bed').each(function () {
                var j = +$(this).data('j');
                $(this).find('.rsPhSel').html(phOptions(c, j));
                $(this).find('.rsBed').html(bedOptions(c, j));
            });
        });
        check();
    }

    // messages + red boxes; returns the first problem or ''
    function check() {
        var bad = '', tGot = 0, tSent = 0, tLess = 0;
        cards.forEach(function (c, i) {
            var $c = $('#rsBody .ss-card').eq(i), p = placed(c), left = c.got - p, err = '';
            tGot += c.got; tSent += c.trays; tLess += Math.max(0, c.trays - c.got);
            var gotBad = c.got < 0 || c.got > c.trays;
            $c.find('.rsGot').toggleClass('dc-miss', gotBad);
            if (gotBad) { err = c.stockorder_no + ': trays received must be 0 to ' + c.trays + '.'; }
            c.rows.forEach(function (r, j) {
                var $r = $c.find('.rs-bed').eq(j), n = num(r.n), ok = r.ph && r.bed, rm = ok ? room(c, r.ph, r.bed, j) : 0;
                var where = ok ? (phInfo(c, r.ph) || {}).name + ' ' + r.bed : '';
                var over = ok && n > rm, missPh = !r.ph && n > 0, miss = r.ph && !r.bed && n > 0, zero = ok && n < 1;
                $r.find('.rsN').toggleClass('dc-miss', !!(over || zero));
                $r.find('.rsPhSel').toggleClass('dc-miss', !!missPh);
                $r.find('.rsBed').toggleClass('dc-miss', !!(miss || missPh));
                if (!err && over) { err = c.stockorder_no + ': ' + where + ' has room for ' + pl(rm, 'tray') + ' only.'; }
                if (!err && missPh) { err = c.stockorder_no + ': please pick the polyhouse and bed for ' + pl(n, 'tray') + '.'; }
                if (!err && miss) { err = c.stockorder_no + ': please pick the bed for ' + pl(n, 'tray') + '.'; }
                if (!err && zero) { err = c.stockorder_no + ': please enter the trays for ' + where + '.'; }
            });
            if (!err && left !== 0 && !gotBad) { err = c.stockorder_no + ': ' + (left > 0 ? pl(left, 'tray') + ' still to put on a bed.' : pl(-left, 'tray') + ' more on beds than received.'); }
            $c.find('.rs-left').html(gotBad ? '' : left === 0 ? '<span class="ok-txt"><i class="fa fa-check"></i> All ' + c.got + ' on beds</span>'
                : '<span class="bad">' + (left > 0 ? pl(left, 'tray') + ' still to place' : pl(-left, 'tray') + ' too many') + '</span>');
            $c.find('.rs-less').html(c.got < c.trays && !gotBad ? '<span class="bad"><i class="fa fa-exclamation-triangle"></i> ' + pl(c.trays - c.got, 'tray') + ' less than sent: the grafting unit will be told.</span>' : '');
            $c.find('.rsRemark').toggle(c.got < c.trays);
            if (!bad) { bad = err; }
        });
        $('#rsCount').text(cards.length ? pl(cards.length, 'order') : 'No orders scanned.');
        $('#rsTot').html(cards.length ? 'Receive: <b>' + GF.n(tGot) + '</b> of ' + pl(tSent, 'tray') + (tLess ? ' · <span class="bad">' + GF.n(tLess) + ' less</span>' : '') : '');
        return bad;
    }

    function save() {
        var bad = check(), loc = $('#rsLoc').val();
        $('#rsSaveMsg').text('');
        if (!cards.length) { return; }
        if (!loc) { $('#rsSaveMsg').text('Please pick the location.'); return; }
        if (bad) { $('#rsSaveMsg').text(bad); return; }
        var less = cards.filter(function (c) { return c.got < c.trays; });
        if (less.length && !confirm(less.map(function (c) { return c.stockorder_no + ': ' + c.got + ' of ' + c.trays + ' received'; }).join('\n') +
            '\n\nThe trays not received go back to the grafting unit as "less received". Save?')) { return; }
        var items = cards.map(function (c) {
            var beds = [];
            c.rows.forEach(function (r) { if (r.ph && r.bed && num(r.n) > 0) { beds.push({ ph: +r.ph, bed: r.bed, n: num(r.n) }); } });
            return { barcode: c.barcode, received: c.got, beds: beds, remark: c.got < c.trays ? c.remark : '' };
        });
        $('#rsSave').prop('disabled', true);
        GF.post({ action: 'recv_save', location: loc, items: JSON.stringify(items) }).done(function (r) {
            GF.toast(r.message || 'Received.');
            say(r.message || 'Received.', true);
            cards = [];
            render();
            loadInit(loc);
        }).fail(function (m) { $('#rsSaveMsg').text(m); }).always(function () { $('#rsSave').prop('disabled', false); });
    }

    /* ---------- camera (stays on) ---------- */
    var cam = null, lastCode = '', lastAt = 0;
    function camOn() {
        if (typeof Html5Qrcode === 'undefined') { say('Camera scanner could not load. Please check the internet and refresh.', false); return; }
        $('#rsScan').trigger('blur');
        $('#rsCamBox').show();
        $('#rsCam').html('<i class="fa fa-stop"></i> Stop camera');
        cam = new Html5Qrcode('rsReader');
        cam.start({ facingMode: 'environment' }, { fps: 10, qrbox: 220 }, function (text) {
            var now = Date.now();
            if (busy || (text === lastCode && now - lastAt < 3000)) { return; }
            lastCode = text; lastAt = now;
            add(text);
        }).catch(function (e) {
            say('Camera not started: ' + (e && e.message ? e.message : e) + ' (the browser must allow the camera).', false);
            camOff();
        });
    }
    function camOff() {
        var c = cam;
        cam = null;
        $('#rsCamBox').hide();
        $('#rsCam').html('<i class="fa fa-camera"></i> Camera');
        lastCode = '';
        if (c) { c.stop().then(function () { c.clear(); }, function () {}); }
    }

    $(function () {
        render();
        loadInit();
        $('#rsLoc').on('change', function () {
            if (cards.length && !confirm('The scanned orders are for another location. Remove them and change the location?')) {
                $(this).val(String(cards[0].locationid));
                return;
            }
            cards = [];
            render();
            localStorage.setItem('gfRecvLoc', $(this).val());
            waiting();
        });
        $('#rsScan').trigger('focus').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); add(); } });
        $('#rsAdd').on('click', function () { add(); });
        $('#rsCam').on('click', function () { if (cam) { camOff(); } else { camOn(); } });
        $('#rsSave').on('click', save);

        var $b = $('#rsBody');
        function ci(el) { return +$(el).closest('.ss-card').data('i'); }
        function rj(el) { return +$(el).closest('.rs-bed').data('j'); }
        $b.on('input', '.rsGot', function () {
            var c = cards[ci(this)];
            c.got = num($(this).val());
            $('#rsSaveMsg').text('');
            check();
        }).on('change', '.rsGot', function () {
            var i = ci(this), c = cards[i];
            if (c.got >= 0 && c.got <= c.trays && placed(c) > c.got) { c.rows = []; fill(c); renderCard(i); }   // fewer received: put on beds again
        }).on('click', '.rsGotStep', function () {
            var i = ci(this), c = cards[i];
            c.got = Math.max(0, Math.min(c.trays, c.got + +$(this).data('d')));
            if (placed(c) > c.got) { c.rows = []; }
            fill(c);
            renderCard(i);
        }).on('input', '.rsRemark', function () {
            cards[ci(this)].remark = $(this).val();
        }).on('change', '.rsPhSel', function () {
            var i = ci(this), r = cards[i].rows[rj(this)];
            r.ph = $(this).val();
            r.bed = '';
            $('#rsSaveMsg').text('');
            renderCard(i);
        }).on('change', '.rsBed', function () {
            var i = ci(this), c = cards[i], j = rj(this), r = c.rows[j];
            r.bed = $(this).val();
            if (r.bed && !num(r.n)) { r.n = Math.min(room(c, r.ph, r.bed, j), Math.max(0, c.got - placed(c))) || ''; }
            $('#rsSaveMsg').text('');
            renderCard(i);
        }).on('input', '.rsN', function () {
            var c = cards[ci(this)];
            c.rows[rj(this)].n = $(this).val();
            $('#rsSaveMsg').text('');
            check();
        }).on('change', '.rsN', function () {
            renderCard(ci(this));   // room shown on the other cards
        }).on('click', '.rsBedDel', function () {
            var i = ci(this);
            cards[i].rows.splice(rj(this), 1);
            renderCard(i);
        }).on('click', '.rsBedAdd', function () {
            var i = ci(this);
            var last = cards[i].rows[cards[i].rows.length - 1];
            cards[i].rows.push({ ph: last ? last.ph : (cards[i].polyhouses.length === 1 ? String(cards[i].polyhouses[0].id) : ''), bed: '', n: '' });
            renderCard(i);
        }).on('click', '.rsFill', function () {
            var i = ci(this);
            fill(cards[i]);
            renderCard(i);
        }).on('click', '.rsDel', function () {
            cards.splice(ci(this), 1);
            render();
        });
        $(window).on('beforeunload', function () { if (cards.length) { return 'Orders scanned but not received.'; } });
    });
})(jQuery);
