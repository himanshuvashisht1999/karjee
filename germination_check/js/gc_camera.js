/*
 * Germination Check: count a tray from a photo, in the browser (free, works offline, nothing is sent anywhere to count).
 *
 * 1. Photo: the phone camera (or a saved photo) is loaded and shrunk to max 2400 px.
 * 2. Corners: the admin drags 4 dots onto the tray corners; the grid is drawn live so it can be lined up.
 * 3. Count: the tray is straightened (perspective warp), split into rows x columns, and in the middle of every cavity
 *    the share of green pixels is measured. Green share >= threshold -> germinated, else failed.
 * 4. Review: cavities are drawn green / red; a tap flips one. The threshold slider recounts.
 *
 * Exposes window.GCCam.open(opts) where opts = { rows, cols, label, guess, onDone(result), onCancel(), onLayout() }.
 * result = { rows, cols, total, germinated, failed, autoGerminated, autoMap, cellMap, photo (Blob) }.
 */
(function ($, window) {
    'use strict';

    var CELL = 64;          // px per cavity in the straightened tray (also the image the model sees)
    var INSET = 0.15;       // part of each cavity edge left out (leaves from the next cavity)
    var STORE_KEY = 'gc_cam_threshold_v2';

    var st = null;          // current scan
    var opts = {};

    function threshold() {
        var v = 3;
        try { v = Number(window.localStorage.getItem(STORE_KEY)) || 3; } catch (e) { /* storage blocked */ }
        return Math.min(40, Math.max(1, v));
    }
    function saveThreshold(v) {
        try { window.localStorage.setItem(STORE_KEY, String(v)); } catch (e) { /* storage blocked */ }
    }

    var stream = null;      // live camera
    var liveToken = 0;      // changes on every stop, so a camera that answers late is closed again

    function step(n) {
        $('#camStep1').toggle(n === 1);
        $('#camStep2').toggle(n === 2);
        $('#camStep3').toggle(n === 3);
        if (n === 1) { startLive(); } else { stopLive(); }
    }

    /* ---------- 1a. Live camera with a tray-shaped guide frame ---------- */
    function video() { return document.getElementById('camVideo'); }

    function showNoLive(msg) {
        $('#camLive').hide();
        $('#camShutter, #camTurnLive').hide();
        $('#camNoLive').show().find('.msg').text(msg);
        $('#camTakeAlt').css('display', '');
    }

    function startLive() {
        if (stream) { return; }
        $('#camNoLive').hide();
        $('#camTakeAlt').hide();
        if (!window.isSecureContext || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            showNoLive('The live camera works only on a secure (https) address. Use "Take photo" or "Upload photo".');
            return;
        }
        $('#camLive').show();
        $('#camShutter, #camTurnLive').show().prop('disabled', true);
        $('#camLiveHint').text('Opening camera…');
        var token = ++liveToken;
        navigator.mediaDevices.getUserMedia({
            audio: false,
            video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } }
        }).then(function (s) {
            if (token !== liveToken || !st) { s.getTracks().forEach(function (t) { t.stop(); }); return; }
            stream = s;
            var v = video();
            v.srcObject = s;
            v.onloadedmetadata = function () {
                v.play().catch(function () { /* autoplay blocked: user taps */ });
                $('#camShutter, #camTurnLive').prop('disabled', false);
                $('#camLiveHint').text('Fit the tray inside the green frame, then tap the round button');
                drawGuide();
            };
            v.onplaying = drawGuide;
        }).catch(function (err) {
            if (token !== liveToken) { return; }
            var denied = err && (err.name === 'NotAllowedError' || err.name === 'SecurityError');
            showNoLive(denied ? 'Camera permission was refused. Allow the camera for this site, or use "Take photo" / "Upload photo".'
                : 'The camera could not be opened. Use "Take photo" or "Upload photo".');
        });
    }

    function stopLive() {
        liveToken++;
        if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); }
        stream = null;
        var v = video();
        if (v) { v.srcObject = null; }
    }

    /** Guide frame in 0..1 of the video, shaped like the tray (square cavities), as large as fits with a margin. */
    function guideRect() {
        var v = video(), vw = v.videoWidth || 16, vh = v.videoHeight || 9;
        var big = Math.max(st.rows, st.cols), small = Math.min(st.rows, st.cols);
        var wide = (vw >= vh) !== !!st.swap;
        var ratio = wide ? big / small : small / big;           // guide width / height
        var maxW = vw * 0.9, maxH = vh * 0.9;
        var gw = Math.min(maxW, maxH * ratio), gh = gw / ratio;
        return { x0: (vw - gw) / 2 / vw, y0: (vh - gh) / 2 / vh, x1: (vw + gw) / 2 / vw, y1: (vh + gh) / 2 / vh, wide: wide };
    }

    function drawGuide() {
        var v = video(), cv = document.getElementById('camGuide');
        if (!v || !cv || !v.videoWidth) { return; }
        // Size the video to fit the screen width and ~58% of its height, keeping its shape (so the frame lines up).
        var box = document.getElementById('camLive');
        var availW = (box.parentNode.clientWidth || 320), availH = Math.max(220, window.innerHeight * 0.58);
        var k = Math.min(availW / v.videoWidth, availH / v.videoHeight);
        var w = Math.round(v.videoWidth * k), h = Math.round(v.videoHeight * k);
        box.style.width = w + 'px';
        v.style.width = w + 'px';
        v.style.height = h + 'px';
        v.style.minHeight = '0';
        var ratio = window.devicePixelRatio || 1;
        cv.width = Math.round(w * ratio);
        cv.height = Math.round(h * ratio);
        var g = guideRect(), ctx = cv.getContext('2d');
        var x0 = g.x0 * cv.width, y0 = g.y0 * cv.height, x1 = g.x1 * cv.width, y1 = g.y1 * cv.height;
        ctx.clearRect(0, 0, cv.width, cv.height);
        ctx.fillStyle = 'rgba(0,0,0,.45)';
        ctx.fillRect(0, 0, cv.width, y0);
        ctx.fillRect(0, y1, cv.width, cv.height - y1);
        ctx.fillRect(0, y0, x0, y1 - y0);
        ctx.fillRect(x1, y0, cv.width - x1, y1 - y0);
        var big = Math.max(st.rows, st.cols), small = Math.min(st.rows, st.cols);
        var nx = g.wide ? big : small, ny = g.wide ? small : big;
        ctx.strokeStyle = 'rgba(255,235,59,.55)';
        ctx.lineWidth = ratio;
        ctx.beginPath();
        for (var i = 1; i < nx; i++) { var x = x0 + (x1 - x0) * i / nx; ctx.moveTo(x, y0); ctx.lineTo(x, y1); }
        for (var j = 1; j < ny; j++) { var y = y0 + (y1 - y0) * j / ny; ctx.moveTo(x0, y); ctx.lineTo(x1, y); }
        ctx.stroke();
        ctx.strokeStyle = '#00e676';
        ctx.lineWidth = 3 * ratio;
        ctx.strokeRect(x0, y0, x1 - x0, y1 - y0);
    }

    function capture() {
        var v = video();
        if (!v || !v.videoWidth) { return; }
        var g = guideRect();
        var c = document.createElement('canvas');
        c.width = v.videoWidth;
        c.height = v.videoHeight;
        c.getContext('2d').drawImage(v, 0, 0);
        st.swap = false;                     // the guide corners already say which way the tray lies
        setSource(c, [[g.x0, g.y0], [g.x1, g.y0], [g.x1, g.y1], [g.x0, g.y1]]);
    }

    /* ---------- 1b. Photo from the phone camera app or a saved file ---------- */
    function loadPhoto(file) {
        var url = URL.createObjectURL(file);
        var img = new Image();
        img.onload = function () {
            URL.revokeObjectURL(url);
            st.swap = false;
            setSource(img, null);
        };
        img.onerror = function () {
            URL.revokeObjectURL(url);
            window.GC.error('This file could not be read as a photo.');
        };
        img.src = url;
    }

    /**
     * Use an image / canvas as the tray photo (shrunk to max 2400 px). norm = 4 corners in 0..1 (from the guide frame):
     * then it is counted at once; without corners the admin places them first.
     */
    function setSource(srcEl, norm) {
        var sw = srcEl.naturalWidth || srcEl.width, sh = srcEl.naturalHeight || srcEl.height;
        var k = Math.min(1, 2400 / Math.max(sw, sh));
        var c = document.createElement('canvas');
        c.width = Math.round(sw * k);
        c.height = Math.round(sh * k);
        var ctx = c.getContext('2d');
        ctx.drawImage(srcEl, 0, 0, c.width, c.height);
        st.src = c;
        st.srcData = ctx.getImageData(0, 0, c.width, c.height);
        st.photo = null;
        c.toBlob(function (b) { if (st) { st.photo = b; } }, 'image/jpeg', 0.82);
        var w = c.width, h = c.height;
        if (norm) {
            st.corners = norm.map(function (p) { return { x: p[0] * w, y: p[1] * h }; });
            count();
        } else {
            var mx = w * 0.08, my = h * 0.08;
            st.corners = [{ x: mx, y: my }, { x: w - mx, y: my }, { x: w - mx, y: h - my }, { x: mx, y: h - my }];
            step(2);
            setTimeout(drawCorners, 30);
        }
    }

    /* ---------- 2. Corners ---------- */
    function cornerCanvas() { return document.getElementById('camCorners'); }

    function fitCanvas(canvas, w, h) {
        var box = canvas.parentNode.clientWidth || 320;
        var maxH = Math.max(220, window.innerHeight * (window.innerWidth < 768 ? 0.5 : 0.6));
        var k = Math.min(box / w, maxH / h);
        var ratio = window.devicePixelRatio || 1;
        canvas.style.width = Math.round(w * k) + 'px';
        canvas.style.height = Math.round(h * k) + 'px';
        canvas.width = Math.round(w * k * ratio);
        canvas.height = Math.round(h * k * ratio);
        return k * ratio;          // image px -> canvas px
    }

    /** Point at (u, v) in 0..1 inside the corner quad (straight-line mix, good enough for drawing). */
    function quadPoint(c, u, v) {
        var top = { x: c[0].x + (c[1].x - c[0].x) * u, y: c[0].y + (c[1].y - c[0].y) * u };
        var bot = { x: c[3].x + (c[2].x - c[3].x) * u, y: c[3].y + (c[2].y - c[3].y) * u };
        return { x: top.x + (bot.x - top.x) * v, y: top.y + (bot.y - top.y) * v };
    }

    function gridSize() {
        // The longer side of the tray in the photo gets the larger number of cavities.
        var c = st.corners;
        var d = function (a, b) { return Math.hypot(a.x - b.x, a.y - b.y); };
        var wide = (d(c[0], c[1]) + d(c[3], c[2])) / 2 >= (d(c[0], c[3]) + d(c[1], c[2])) / 2;
        var big = Math.max(st.rows, st.cols), small = Math.min(st.rows, st.cols);
        var cols = wide ? big : small, rows = wide ? small : big;
        if (st.swap) { var t = cols; cols = rows; rows = t; }
        return { rows: rows, cols: cols };
    }

    function drawCorners() {
        var cv = cornerCanvas();
        if (!cv || !st.src) { return; }
        var k = fitCanvas(cv, st.src.width, st.src.height);
        st.cornerScale = k;
        var ctx = cv.getContext('2d');
        ctx.drawImage(st.src, 0, 0, cv.width, cv.height);
        var c = st.corners.map(function (p) { return { x: p.x * k, y: p.y * k }; });
        var g = gridSize();
        ctx.lineWidth = Math.max(1, k * 1.2);
        ctx.strokeStyle = 'rgba(255,235,59,.75)';
        ctx.beginPath();
        for (var i = 1; i < g.cols; i++) { var a = quadPoint(c, i / g.cols, 0), b = quadPoint(c, i / g.cols, 1); ctx.moveTo(a.x, a.y); ctx.lineTo(b.x, b.y); }
        for (var j = 1; j < g.rows; j++) { var p = quadPoint(c, 0, j / g.rows), q = quadPoint(c, 1, j / g.rows); ctx.moveTo(p.x, p.y); ctx.lineTo(q.x, q.y); }
        ctx.stroke();
        ctx.lineWidth = Math.max(2, 3 * (window.devicePixelRatio || 1));
        ctx.strokeStyle = '#00e676';
        ctx.beginPath();
        ctx.moveTo(c[0].x, c[0].y);
        c.slice(1).forEach(function (pt) { ctx.lineTo(pt.x, pt.y); });
        ctx.closePath();
        ctx.stroke();
        var r = 14 * (window.devicePixelRatio || 1);
        c.forEach(function (pt, idx) {
            ctx.beginPath();
            ctx.arc(pt.x, pt.y, r, 0, Math.PI * 2);
            ctx.fillStyle = st.drag === idx ? 'rgba(255,235,59,.9)' : 'rgba(0,230,118,.55)';
            ctx.fill();
            ctx.lineWidth = 3;
            ctx.strokeStyle = '#fff';
            ctx.stroke();
        });
        $('#camGridTxt').text(g.rows + ' rows x ' + g.cols + ' columns');
    }

    function canvasPoint(cv, ev) {
        var r = cv.getBoundingClientRect();
        var ratio = cv.width / r.width;
        return { x: (ev.clientX - r.left) * ratio, y: (ev.clientY - r.top) * ratio };
    }

    function bindCornerDrag() {
        var cv = cornerCanvas();
        cv.addEventListener('pointerdown', function (ev) {
            if (!st || !st.src) { return; }
            var p = canvasPoint(cv, ev), k = st.cornerScale, best = -1, bestD = 1e9;
            st.corners.forEach(function (c, i) {
                var d = Math.hypot(c.x * k - p.x, c.y * k - p.y);
                if (d < bestD) { bestD = d; best = i; }
            });
            if (bestD > 60 * (window.devicePixelRatio || 1)) { return; }
            st.drag = best;
            try { cv.setPointerCapture(ev.pointerId); } catch (e) { /* not a real pointer */ }
            ev.preventDefault();
            drawCorners();
        });
        cv.addEventListener('pointermove', function (ev) {
            if (!st || st.drag == null) { return; }
            var p = canvasPoint(cv, ev), k = st.cornerScale;
            st.corners[st.drag] = {
                x: Math.min(st.src.width, Math.max(0, p.x / k)),
                y: Math.min(st.src.height, Math.max(0, p.y / k))
            };
            drawCorners();
        });
        var end = function () { if (st && st.drag != null) { st.drag = null; drawCorners(); } };
        cv.addEventListener('pointerup', end);
        cv.addEventListener('pointercancel', end);
    }

    /* ---------- 3. Straighten + count ---------- */

    /** Homography taking the unit square corners (0,0) (1,0) (1,1) (0,1) to the quad q. Returns [a..h]. */
    function squareToQuad(q) {
        var x0 = q[0].x, y0 = q[0].y, x1 = q[1].x, y1 = q[1].y, x2 = q[2].x, y2 = q[2].y, x3 = q[3].x, y3 = q[3].y;
        var dx1 = x1 - x2, dx2 = x3 - x2, dx3 = x0 - x1 + x2 - x3;
        var dy1 = y1 - y2, dy2 = y3 - y2, dy3 = y0 - y1 + y2 - y3;
        var g = 0, h = 0;
        if (dx3 !== 0 || dy3 !== 0) {
            var den = dx1 * dy2 - dx2 * dy1;
            g = (dx3 * dy2 - dx2 * dy3) / den;
            h = (dx1 * dy3 - dx3 * dy1) / den;
        }
        return [x1 - x0 + g * x1, x3 - x0 + h * x3, x0, y1 - y0 + g * y1, y3 - y0 + h * y3, y0, g, h];
    }

    function warp(g) {
        var W = g.cols * CELL, H = g.rows * CELL;
        var m = squareToQuad(st.corners);
        var src = st.srcData, sw = src.width, sh = src.height, sd = src.data;
        var out = new ImageData(W, H), od = out.data;
        for (var y = 0; y < H; y++) {
            var v = (y + 0.5) / H;
            for (var x = 0; x < W; x++) {
                var u = (x + 0.5) / W;
                var z = m[6] * u + m[7] * v + 1;
                var sx = Math.round((m[0] * u + m[1] * v + m[2]) / z);
                var sy = Math.round((m[3] * u + m[4] * v + m[5]) / z);
                var o = (y * W + x) * 4;
                if (sx < 0 || sy < 0 || sx >= sw || sy >= sh) { od[o + 3] = 255; continue; }
                var s = (sy * sw + sx) * 4;
                od[o] = sd[s]; od[o + 1] = sd[s + 1]; od[o + 2] = sd[s + 2]; od[o + 3] = 255;
            }
        }
        return out;
    }

    /** Is this pixel plant green? Hue 55-170 deg, not grey, not too dark, green clearly above red and blue. */
    function isGreen(r, g, b) {
        var max = Math.max(r, g, b), min = Math.min(r, g, b);
        if (max < 45 || max !== g) { return false; }
        var s = (max - min) / max;
        if (s < 0.2) { return false; }
        var hue = 60 * ((b - r) / (max - min)) + 120;
        return hue >= 55 && hue <= 170 && (2 * g - r - b) > 25;
    }

    function measure(img, g) {
        var W = img.width, d = img.data, fr = [];
        var a = Math.floor(CELL * INSET), b = CELL - a;
        for (var row = 0; row < g.rows; row++) {
            for (var col = 0; col < g.cols; col++) {
                var green = 0, all = 0;
                for (var y = row * CELL + a; y < row * CELL + b; y++) {
                    for (var x = col * CELL + a; x < col * CELL + b; x++) {
                        var o = (y * W + x) * 4;
                        all++;
                        if (isGreen(d[o], d[o + 1], d[o + 2])) { green++; }
                    }
                }
                fr.push(all ? green / all : 0);
            }
        }
        return fr;
    }

    /*
     * Count: straighten -> colour rule (always, as fallback) -> if the Roboflow model is connected, send this ONE
     * straightened image to the server, which asks the model. Each cavity takes the most confident prediction whose
     * centre falls in it. Cavities with no prediction or low confidence are "unsure": shown yellow, and every one must
     * be checked (tap to change, or "the rest are right") before the tray can be saved.
     */
    function count() {
        var g = gridSize();
        st.grid = g;
        st.warped = warp(g);
        st.fractions = measure(st.warped, g);
        var n = g.rows * g.cols;
        st.flip = new Array(n).fill(0);
        st.unsure = new Array(n).fill(0);
        st.checked = new Array(n).fill(0);
        st.conf = null;
        st.method = 'GREEN';
        st.modelRef = '';
        st.modelMsg = '';
        classify();
        st.warpedBlob = null;
        var c = document.createElement('canvas');
        c.width = st.warped.width;
        c.height = st.warped.height;
        c.getContext('2d').putImageData(st.warped, 0, 0);
        var rf = opts.rf || {};
        step(3);
        if (!rf.enabled) {
            c.toBlob(function (bl) { if (st) { st.warpedBlob = bl; } }, 'image/jpeg', 0.9);
            setTimeout(drawResult, 30);
            return;
        }
        busy(true, 'Counting with Roboflow…');
        setTimeout(drawResult, 30);
        var token = st;
        c.toBlob(function (bl) {
            if (st !== token) { return; }
            st.warpedBlob = bl;
            var fd = new FormData();
            fd.append('action', 'rf_count');
            fd.append('image', bl, 'tray.jpg');
            window.GC.post(fd, { processData: false, contentType: false }).then(function (res) {
                if (st !== token) { return; }
                applyModel(res.data, Number(rf.unsure_below) || 0.7);
            }, function (msg) {
                if (st !== token) { return; }
                st.modelMsg = String(msg);
            }).always(function () {
                if (st !== token) { return; }
                busy(false);
                drawResult();
            });
        }, 'image/jpeg', 0.9);
    }

    function applyModel(d, unsureBelow) {
        var g = st.grid, n = g.rows * g.cols;
        var iw = d.image && d.image.w ? d.image.w : g.cols * CELL, ih = d.image && d.image.h ? d.image.h : g.rows * CELL;
        var best = new Array(n).fill(null);
        (d.predictions || []).forEach(function (p) {
            var col = Math.floor(p.x / (iw / g.cols)), row = Math.floor(p.y / (ih / g.rows));
            if (col < 0 || row < 0 || col >= g.cols || row >= g.rows) { return; }
            var i = row * g.cols + col;
            if (!best[i] || p.conf > best[i].conf) { best[i] = p; }
        });
        st.conf = new Array(n).fill(0);
        if (d.mode === 'seedling') {
            // Ready-made model found seedlings: a cavity with a seedling centre in it = germinated, none = failed.
            // Boxes much bigger than a cavity (SAM 3 sometimes returns one strip over many seedlings) are not counted;
            // the cavities they cover that have no normal seedling box are shown yellow "?" for the admin to look at.
            // A seedling with low confidence also makes its cavity yellow. Checking yellow cavities is optional.
            var cw = iw / g.cols, ch = ih / g.rows, sure = new Array(n).fill(null), bigCover = new Array(n).fill(0);
            (d.predictions || []).forEach(function (p) {
                if (p.w > cw * 2.2 || p.h > ch * 2.2) {
                    var c0 = Math.max(0, Math.floor((p.x - p.w / 2) / cw)), c1 = Math.min(g.cols - 1, Math.floor((p.x + p.w / 2) / cw));
                    var r0 = Math.max(0, Math.floor((p.y - p.h / 2) / ch)), r1 = Math.min(g.rows - 1, Math.floor((p.y + p.h / 2) / ch));
                    for (var r = r0; r <= r1; r++) { for (var c = c0; c <= c1; c++) { bigCover[r * g.cols + c] = 1; } }
                    return;
                }
                var col = Math.floor(p.x / cw), row = Math.floor(p.y / ch);
                if (col < 0 || row < 0 || col >= g.cols || row >= g.rows) { return; }
                var i = row * g.cols + col;
                if (!sure[i] || p.conf > sure[i].conf) { sure[i] = p; }
            });
            st.auto = sure.map(function (p, i) {
                if (!p) {
                    if (bigCover[i]) { st.unsure[i] = 1; }
                    return 0;
                }
                st.conf[i] = p.conf;
                if (p.conf < unsureBelow) { st.unsure[i] = 1; }
                return 1;
            });
            st.method = 'MODEL';
            st.modelRef = d.model_ref || '';
            return;
        }
        st.auto = best.map(function (p, i) {
            if (!p) { st.unsure[i] = 1; return st.auto[i]; }        // nothing found: keep the colour guess, ask the admin
            st.conf[i] = p.conf;
            if (p.conf < unsureBelow) { st.unsure[i] = 1; }
            return p.c === 'g' ? 1 : 0;
        });
        st.method = 'MODEL';
        st.modelRef = d.model_ref || '';
    }

    function busy(on, text) {
        $('#camBusy').toggle(!!on).text(text || '');
        $('#camUse, #camUseNext, #camAdjust').prop('disabled', !!on);
    }

    function classify() {
        var t = Number($('#camThreshold').val()) / 100;
        st.auto = st.fractions.map(function (f) { return f >= t ? 1 : 0; });
    }

    function current() { return st.auto.map(function (a, i) { return a ^ st.flip[i]; }); }
    function pendingUnsure() { return st.unsure.reduce(function (s, u, i) { return s + (u && !st.checked[i] ? 1 : 0); }, 0); }
    function mustCheck() { return !!(opts.rf && opts.rf.require_check); }

    function drawResult() {
        var cv = document.getElementById('camResult');
        var g = st.grid, W = g.cols * CELL, H = g.rows * CELL;
        var k = fitCanvas(cv, W, H);
        st.resultScale = k;
        var tmp = document.createElement('canvas');
        tmp.width = W;
        tmp.height = H;
        tmp.getContext('2d').putImageData(st.warped, 0, 0);
        var ctx = cv.getContext('2d');
        ctx.drawImage(tmp, 0, 0, cv.width, cv.height);
        var cur = current(), cs = CELL * k, lw = Math.max(1.5, k * 1.6);
        cur.forEach(function (on, i) {
            var x = (i % g.cols) * cs, y = Math.floor(i / g.cols) * cs;
            var ask = st.unsure[i] && !st.checked[i];
            if (!on) {
                ctx.fillStyle = 'rgba(229,57,53,.35)';
                ctx.fillRect(x + lw, y + lw, cs - 2 * lw, cs - 2 * lw);
            }
            ctx.lineWidth = ask ? lw * 2.2 : lw;
            ctx.strokeStyle = ask ? '#ffd600' : (on ? '#00e676' : '#e53935');
            ctx.strokeRect(x + lw, y + lw, cs - 2 * lw, cs - 2 * lw);
            if (ask) {
                ctx.fillStyle = '#ffd600';
                ctx.font = 'bold ' + Math.round(cs * 0.42) + 'px sans-serif';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText('?', x + cs / 2, y + cs / 2);
            } else if (st.flip[i]) {
                ctx.beginPath();
                ctx.arc(x + cs - 5 * lw, y + 5 * lw, 2.5 * lw, 0, Math.PI * 2);
                ctx.fillStyle = '#ffeb3b';
                ctx.fill();
            }
        });
        var germ = cur.reduce(function (s, v) { return s + v; }, 0), total = cur.length;
        var flips = st.flip.reduce(function (s, v) { return s + v; }, 0);
        var pending = pendingUnsure();
        $('#camCounts').html(
            '<div>Total<b>' + total + '</b></div>' +
            '<div class="g">Germinated<b>' + germ + '</b></div>' +
            '<div class="f">Failed<b>' + (total - germ) + '</b></div>' +
            '<div class="g">Germination<b>' + (Math.round(germ * 1000 / total) / 10) + '%</b></div>');
        var note = '';
        if (st.method === 'MODEL') {
            note = pending
                ? (mustCheck() ? '<b>Check ' + pending + ' yellow cavit' + (pending === 1 ? 'y' : 'ies') + '</b>: tap it if it is wrong, or tap "The yellow ones are right".'
                    : 'Counted by Roboflow. ' + pending + ' yellow cavit' + (pending === 1 ? 'y is' : 'ies are') + ' less sure: tap one if it is wrong.')
                : 'Counted by Roboflow' + (st.unsure.some(Boolean) ? ', unsure cavities checked' : '') + '. Tap any wrong cavity to change it.';
        } else if (st.modelMsg) {
            note = '<span class="pct-low">' + window.GC.esc(st.modelMsg) + '</span>';
        } else {
            note = 'Green box = germinated, red = failed. Tap a wrong cavity to change it.';
        }
        $('#camModelNote').html(note);
        $('#camFlipTxt').text(flips ? flips + ' cavit' + (flips === 1 ? 'y' : 'ies') + ' changed by you. Tap again to undo.' : '');
        $('#camConfirmRest').toggle(pending > 0 && mustCheck()).text('The ' + pending + ' yellow one' + (pending === 1 ? ' is' : 's are') + ' right');
        $('.cam-threshold').toggle(st.method !== 'MODEL');
        if (!$('#camBusy').is(':visible')) {
            $('#camUse, #camUseNext').prop('disabled', mustCheck() && pending > 0);
        }
    }

    function bindResultTap() {
        var cv = document.getElementById('camResult');
        cv.addEventListener('click', function (ev) {
            if (!st || !st.grid || $('#camBusy').is(':visible')) { return; }
            var p = canvasPoint(cv, ev), cs = CELL * st.resultScale;
            var col = Math.floor(p.x / cs), row = Math.floor(p.y / cs);
            if (col < 0 || row < 0 || col >= st.grid.cols || row >= st.grid.rows) { return; }
            var i = row * st.grid.cols + col;
            st.flip[i] = st.flip[i] ? 0 : 1;
            st.checked[i] = 1;          // a tapped unsure cavity counts as checked
            drawResult();
        });
    }

    function done(next) {
        if (mustCheck() && pendingUnsure() > 0) { return; }
        var cur = current();
        var germ = cur.reduce(function (s, v) { return s + v; }, 0);
        var res = {
            rows: st.grid.rows, cols: st.grid.cols, total: cur.length, germinated: germ, failed: cur.length - germ,
            autoGerminated: st.auto.reduce(function (s, v) { return s + v; }, 0),
            autoMap: st.auto.join(''), cellMap: cur.join(''), photo: st.photo || null, warped: st.warpedBlob || null,
            method: st.method, modelRef: st.modelRef, unsure: st.unsure.reduce(function (s, v) { return s + v; }, 0)
        };
        var cb = opts.onDone;
        close();
        if (cb) { cb(res, !!next); }
    }

    function close() {
        stopLive();
        $('#camPanel').hide();
        st = null;
    }

    function layoutText() {
        $('#camLayoutTxt').text((opts.label ? opts.label + ': ' : '') + st.rows + ' rows x ' + st.cols + ' columns');
        $('#camLayoutGuess').toggle(!!opts.guess);
    }

    var GCCam = {
        /** Start a scan. Call setLayout() later if the tray type changes. */
        open: function (o) {
            opts = o || {};
            st = { rows: Number(opts.rows) || 1, cols: Number(opts.cols) || 1, swap: false, drag: null };
            $('#camThreshold').val(threshold());
            $('#camThresholdTxt').text(threshold() + '%');
            $('#camFile, #camFileCapture').val('');
            layoutText();
            $('#camPanel').show();
            step(1);
        },
        setLayout: function (rows, cols, label, guess) {
            if (!st) { return; }
            opts.label = label;
            opts.guess = guess;
            st.rows = rows;
            st.cols = cols;
            layoutText();
            if ($('#camStep1').is(':visible')) { drawGuide(); }
            if ($('#camStep2').is(':visible')) { drawCorners(); }
            if ($('#camStep3').is(':visible')) { count(); }
        },
        isOpen: function () { return !!st; },
        close: close
    };

    $(function () {
        if (!document.getElementById('camPanel')) { return; }
        bindCornerDrag();
        bindResultTap();
        $('#camFile, #camFileCapture').on('change', function () {
            var f = this.files && this.files[0];
            if (f && st) { loadPhoto(f); }
            this.value = '';
        });
        $('.cam-retake').on('click', function () { step(1); });
        $('#camShutter').on('click', capture);
        $('#camTurnLive').on('click', function () { st.swap = !st.swap; drawGuide(); });
        $('#camCount').on('click', count);
        $('#camAdjust').on('click', function () { step(2); setTimeout(drawCorners, 30); });
        $('#camRotate').on('click', function () {
            st.swap = !st.swap;
            if ($('#camStep3').is(':visible')) { count(); } else { drawCorners(); }
        });
        $('#camThreshold').on('input', function () {
            var v = Number(this.value);
            $('#camThresholdTxt').text(v + '%');
            saveThreshold(v);
            if (st && st.fractions) { classify(); drawResult(); }
        });
        $('#camUse').on('click', function () { done(false); });
        $('#camConfirmRest').on('click', function () {
            if (!st) { return; }
            st.unsure.forEach(function (u, i) { if (u) { st.checked[i] = 1; } });
            drawResult();
        });
        $('#camUseNext').on('click', function () { done(true); });
        $('#camCancel').on('click', function () {
            var cb = opts.onCancel;
            close();
            if (cb) { cb(); }
        });
        $('#camLayoutBtn').on('click', function () { if (opts.onLayout) { opts.onLayout(); } });
        $(window).on('resize', function () {
            if (!st) { return; }
            if ($('#camStep1').is(':visible')) { drawGuide(); }
            if ($('#camStep2').is(':visible')) { drawCorners(); }
            if ($('#camStep3').is(':visible')) { drawResult(); }
        });
    });

    window.GCCam = GCCam;
})(jQuery, window);
