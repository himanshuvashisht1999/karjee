/*!
 * Receipt Scanner — reads UTR / reference number and amount from UPI payment slips
 * (PhonePe, Google Pay, Paytm, BHIM, bank apps, QR settlement slips, phone photos...).
 *
 * Used by krf-orderandsales/paymentadvicemanual.php (browser) and by the Node test runner in
 * krf-orderandsales/tests/receipt_scanner/ (same parsing code, so every fix is regression-tested).
 *
 * How it reads a slip:
 *  1. Image prep: grayscale, invert dark-mode screens, enlarge. "photo" mode also sharpens
 *     (for pictures of a phone taken with another phone).
 *  2. Reference number by LABEL, in this priority order:
 *       UTR  >  UPI Ref / UPI Txn ID  >  Transaction ID / Txn ID  >  Ref No / Customer Ref No  >  RRN
 *     The value may sit on the same line or the next line, and long values that wrap onto a
 *     second line are joined. Phone numbers, masked accounts (XXXX1578), UPI IDs, dates are never used.
 *     Exception: a letters+digits ID (Canara "CAN66F...") is replaced by a clean 12-digit reference
 *     from the same slip when there is one, because OCR cannot read those IDs the same way twice.
 *  3. Amount by SCORE: a ₹ sign in front, an "Amount/Paid/Total" label, the size of the text
 *     (the amount is usually the biggest number), "Rupees three hundred" in words, and how many
 *     times the same amount repeats on the slip. A ₹ misread as a leading 2/3/7/8 is detected
 *     when the same amount repeats with different leading digits (₹1 -> "21" and "31").
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.ReceiptScanner = factory();
})(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  // ---------------------------------------------------------------------------------------------
  // Reference number (UTR / Transaction ID / Ref No)
  // ---------------------------------------------------------------------------------------------
  // Lower priority number wins. Order matters inside the list only for display.
  const REF_LABELS = [
    { p: 1, name: 'UTR', re: /\bUTR\b(?:\s*(?:No|Number|Ref)\b\.?)?/i },
    { p: 2, name: 'UPI Ref No', re: /\bUPI\s*(?:Ref(?:erence)?|Txn|Transaction)\.?\s*(?:No|ID|Number)?\b\.?/i },
    { p: 3, name: 'Transaction ID', re: /\b(?:Transaction|Txn|Trans)\.?\s*(?:ID|No|Number|Ref)\b\.?/i },
    { p: 4, name: 'Ref No', re: /\b(?:Customer\s*)?Ref(?:erence)?\b\.?(?:\s*(?:No|Number|ID)\b\.?)?/i },
    { p: 5, name: 'RRN', re: /\bRRN\b/i }
  ];
  const ANY_LABEL_RE = /\b(?:UTR|RRN|Ref(?:erence)?|Transaction|Txn|Date|Time|Amount|From|To|Status|Remarks?|Debited|Credited|Paid|Sent|Name|VPA|UPI\s*ID)\b/i;

  // Common OCR letter/digit confusions inside numbers.
  function fixDigits(s) {
    return s.replace(/[Oo]/g, '0').replace(/[Il|!]/g, '1').replace(/[Ss]/g, '5').replace(/B/g, '8');
  }

  function digitCount(s) { return (s.match(/\d/g) || []).length; }

  function isPhone(v) { return /^(?:\+?91)?[6-9]\d{9}$/.test(v); }

  // Clean a candidate reference value; returns null if it cannot be a reference number.
  function cleanRef(raw) {
    if (!raw) return null;
    let v = String(raw).replace(/[^A-Za-z0-9]/g, '');
    if (!v) return null;
    // Mostly-numeric value -> repair O/I/S misreads; IDs with real letters (CAN66F..., T2611...) are kept.
    const letters = v.replace(/[0-9]/g, '');
    if (letters.length && letters.length <= 2 && v.length >= 10 && /^[0-9OoIl|SsB]+$/.test(v)) v = fixDigits(v);
    if (v.length < 8 || v.length > 40) return null;
    if (digitCount(v) < 6) return null;
    if (/X{3,}/i.test(v)) return null;          // masked account / card number
    if (isPhone(v)) return null;
    return v.toUpperCase();
  }

  // Take the reference value from the text that follows a label on the same line.
  function valueFromRest(rest) {
    rest = rest.replace(/^[\s:.\-#=]*(?:(?:No|ID|Number)\b\.?[\s:.\-#=]*)?/i, '');
    if (!rest) return null;
    if (/@/.test(rest.split(/\s+/)[0])) return null;               // UPI handle
    const toks = rest.split(/\s+/).filter(Boolean);
    let v = toks[0] || '';
    // Dates and times are never references ("2026-11-20", "20/11/2026", "11:31:11").
    if (/^\d{1,4}[\-\/.]\d{1,2}[\-\/.]\d{1,4}/.test(v) || /\d:\d/.test(v)) return null;
    // Digits printed in groups ("7700 8574 6137") -> join the groups.
    if (/^\d{2,6}$/.test(v)) {
      let i = 1;
      while (i < toks.length && /^\d{2,6}$/.test(toks[i]) && (v + toks[i]).length <= 40) v += toks[i++];
    }
    return cleanRef(v) ? v : null;
  }

  function isStandaloneValueLine(line) {
    const t = line.trim();
    return /^[\(\[]?[A-Za-z0-9]{1,40}[\)\]]?(?:\s+\S{1,2})?$/.test(t) && !ANY_LABEL_RE.test(t);
  }

  /**
   * Find the payment reference (UTR / Txn ID / Ref No).
   * @returns {{value:string,label:string,priority:number}|null}
   */
  function extractReference(text) {
    const lines = String(text || '').split(/\r?\n/).map(l => l.trim()).filter(Boolean);
    const found = [];

    for (let i = 0; i < lines.length; i++) {
      const line = lines[i];
      let best = null;
      for (const L of REF_LABELS) {
        const m = line.match(L.re);
        if (m && (!best || L.p < best.L.p)) best = { L, m };
      }
      if (!best) continue;
      // "UPI ID: abc@okaxis" is a handle, not a reference.
      if (/\bUPI\s*ID\b/i.test(line) && /@/.test(line)) continue;

      const rest = line.slice(best.m.index + best.m[0].length);
      let raw = valueFromRest(rest);
      let valueLine = i;

      // Value on the next line(s), e.g. "Transaction ID" \n "111236400334".
      if (!raw) {
        for (let j = i + 1; j <= Math.min(i + 2, lines.length - 1); j++) {
          const cand = lines[j].split(/\s+/)[0];
          if (/^\(?[A-Za-z]+\)?$/.test(lines[j])) continue;          // "(RRN)", "No." etc.
          const v = valueFromRest(lines[j]);
          if (v) { raw = v; valueLine = j; break; }
          if (cand && /@/.test(cand)) break;
        }
      }
      if (!raw) continue;

      // Long value wrapped onto the next line: "1697944327382026111" \n "9090240", "CAN66F...99F" \n "8C".
      let joined = raw.replace(/[^A-Za-z0-9]/g, '');
      if (joined.length >= 15 && valueLine + 1 < lines.length) {
        const next = lines[valueLine + 1].trim();
        const tok = next.split(/\s+/)[0];
        if (isStandaloneValueLine(next) && /^[A-Za-z0-9]{1,24}$/.test(tok) && /\d/.test(tok) && (joined + tok).length <= 40) {
          joined += tok;
        }
      }
      const value = cleanRef(joined);
      if (value) found.push({ value, label: best.L.name, priority: best.L.p, line: i });
    }

    if (found.length) {
      found.sort((a, b) => a.priority - b.priority || a.line - b.line);
      // IDs that mix letters and digits (Canara "CAN66F04596D...") are misread by OCR (8->S, 6->G)
      // and come out different on every upload, which also defeats the duplicate-UTR check.
      // If the slip also shows a clean 12-digit UPI reference (Customer Ref No / RRN), use that.
      const top = found[0];
      // PhonePe "T2611201524219776382736" is letters only in its fixed "T" prefix - that one is fine.
      if (/[A-Z]/.test(top.value.replace(/^T(?=\d{15,}$)/, ''))) {
        const numeric = found.find(f => /^\d{12}$/.test(f.value));
        if (numeric) return numeric;
        const loose = standalone12(lines);
        if (loose) return Object.assign(loose, { label: 'Ref No (12-digit)', priority: top.priority });
      }
      return top;
    }

    // No label read: fall back to a standalone 12-digit UPI reference (never phone/account/UPI ID).
    return standalone12(lines);
  }

  function standalone12(lines) {
    for (const line of lines) {
      if (/@|X{3,}|\+91/i.test(line)) continue;
      const m = line.match(/(?:^|[^\dA-Za-z])(\d{12})(?![\dA-Za-z])/);
      if (m && !isPhone(m[1])) return { value: m[1], label: 'Number on slip', priority: 9 };
    }
    return null;
  }

  // ---------------------------------------------------------------------------------------------
  // Amount
  // ---------------------------------------------------------------------------------------------
  const CURRENCY_GLYPHS = '₹¥$£€%*?~=#>_';
  const MONTHS = 'Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:t(?:ember)?)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?';
  const AMOUNT_LABEL_RE = /\b(?:Amount|Amt|Paid|Total|Rs\.?|INR|Received|Debited|Credited|Sent|Settled)\b/i;

  // Remove things that look like numbers but are not amounts.
  function maskNonAmounts(line, refValue) {
    let s = line;
    s = s.replace(/[\w.\-+]+@[\w.\-]+/g, ' ');                                        // UPI IDs
    s = s.replace(/\+91[\s\-]*[\d\s\-]{10,13}/g, ' ');                                  // phone
    s = s.replace(new RegExp('\\b\\d{1,2}[\\s\\/\\-.,]*(?:' + MONTHS + ')\\b[\\s\\/\\-.,]*(?:\\d{4}|\\d{2}(?!\\d|,\\d))?', 'gi'), ' ');
    s = s.replace(new RegExp('\\b(?:' + MONTHS + ')\\s+\\d{1,2}\\b,?\\s*(?:\\d{4})?', 'gi'), ' ');
    s = s.replace(/\b\d{4}[\/\-.]\d{1,2}[\/\-.]\d{1,2}\b/g, ' ');                       // 2026-11-20
    s = s.replace(/\b\d{1,2}[\/\-.]\d{1,2}[\/\-.]\d{2,4}\b/g, ' ');                     // 20/11/2026
    s = s.replace(/\b\d{1,2}:\d{2}(?::\d{1,2})?\s*(?:am|pm)?\b/gi, ' ');                // 11:46 AM
    s = s.replace(/\b20[2-3]\d\b/g, ' ');                                               // year
    s = s.replace(/\b[A-Za-z]*X{3,}[A-Za-z]*\d*\b/gi, ' ');                             // XXXX1578
    // Account last digits after a bank name: "Axis Bank - 6215", "SBI 6798", "Bank of India 4049", "A/c ending 3115"
    s = s.replace(/\b(?:Bank(?:\s+of\s+[A-Za-z]+)?|SBI|HDFC|ICICI|Axis|PNB|BOI|BOB|Canara|Kotak|IDFC|Yes|IndusInd|Union|Federal|Paytm\s+Payments|Airtel\s+Payments|Savings|Current|Account|A\/c|Ending|Card)\b[\s\-:.,]*(?:ending\s*|no\.?\s*)?[xX*•.]*\s*\d{3,6}\b/gi, ' ');
    // Reference values after their label, including digits printed in groups:
    // "Ref No: 6324 0178 4379", "UTR No. 7700 8574 6137", "TID: 68261762".
    s = s.replace(/\b(?:TID|MID|ID|No|Ref(?:erence)?|UTR|RRN|A\/c|Acc(?:oun)?t?|Txn|VPA)\b\.?(?:\s*(?:No|ID|Number)\b\.?)?\s*[:.\-#]*\s*[A-Za-z0-9]+(?:\s+\d{2,6}\b)*/gi, ' ');
    s = s.replace(/[A-Za-z0-9]*\d{9,}[A-Za-z0-9]*/g, ' ');                              // long ids
    if (refValue) {
      s = s.split(refValue).join(' ');
      // the same reference printed with spaces between digit groups
      if (refValue.length <= 40) s = s.replace(new RegExp(refValue.split('').map(c => c.replace(/[^A-Za-z0-9]/g, '')).join('\\s?'), 'gi'), ' ');
    }
    s = s.replace(/\b\d+(?:G|GB|MB|KB|%)\b/gi, ' ');                                    // 4G, 46%
    return s;
  }

  function parseAmountNumber(str) {
    if (!str) return null;
    let s = String(str).replace(/[Oo]/g, '0');
    // Thousands-dot (10.000) or multiple dots (1.00.000) -> separators.
    if ((s.match(/\./g) || []).length > 1) s = s.replace(/\./g, '');
    else if (/^\d{1,3}(?:,\d{2,3})*\.\d{3}$/.test(s) || /^\d+\.\d{3}$/.test(s)) s = s.replace(/\./g, '');
    s = s.replace(/,/g, '').replace(/[^0-9.]/g, '');
    const v = parseFloat(s);
    return (!isNaN(v) && v > 0 && v < 100000000) ? Math.round(v * 100) / 100 : null;
  }

  // "Rupees three hundred only" -> 300 ; "One Lakh Twenty Thousand" -> 120000
  function wordsToNumber(phrase) {
    const units = { zero: 0, one: 1, two: 2, three: 3, four: 4, five: 5, six: 6, seven: 7, eight: 8, nine: 9, ten: 10,
      eleven: 11, twelve: 12, thirteen: 13, fourteen: 14, fifteen: 15, sixteen: 16, seventeen: 17, eighteen: 18, nineteen: 19,
      twenty: 20, thirty: 30, forty: 40, fourty: 40, fifty: 50, sixty: 60, seventy: 70, eighty: 80, ninety: 90 };
    const scales = { hundred: 100, thousand: 1000, lakh: 100000, lakhs: 100000, lac: 100000, crore: 10000000, crores: 10000000 };
    let total = 0, current = 0, any = false;
    for (const w of phrase.toLowerCase().replace(/-/g, ' ').split(/\s+/)) {
      if (w in units) { current += units[w]; any = true; }
      else if (w === 'hundred') { current = (current || 1) * 100; any = true; }
      else if (w in scales) { total += (current || 1) * scales[w]; current = 0; any = true; }
      else if (w === 'and' || w === '') continue;
      else if (w === 'only' || w === 'paise' || w === 'rupees' || w === 'rupee') break;
      else if (any) break;
    }
    const v = total + current;
    return any && v > 0 ? v : null;
  }

  const NUMBER_WORD_RE = /^(?:zero|one|two|three|four|five|six|seven|eight|nine|ten|eleven|twelve|thirteen|fourteen|fifteen|sixteen|seventeen|eighteen|nineteen|twenty|thirty|forty|fourty|fifty|sixty|seventy|eighty|ninety|hundred|thousand|lakhs?|lac|crores?|and)$/i;

  function amountFromWords(text) {
    const flat = String(text || '').replace(/[\r\n]+/g, ' ').replace(/-/g, ' ');
    // words AFTER "Rupees"/"INR"
    const after = flat.match(/\b(?:Rupees?|INR)\s+((?:[A-Za-z]+\s+){0,14}[A-Za-z]+)/i);
    if (after) {
      const v = wordsToNumber(after[1]);
      if (v) return v;
    }
    // words BEFORE "Rupees": walk back over number words
    const re = /\bRupees?\b/gi;
    let m;
    while ((m = re.exec(flat)) !== null) {
      const before = flat.slice(Math.max(0, m.index - 160), m.index).trim().split(/\s+/);
      const phrase = [];
      for (let i = before.length - 1; i >= 0 && NUMBER_WORD_RE.test(before[i]); i--) phrase.unshift(before[i]);
      if (phrase.length) {
        const v = wordsToNumber(phrase.join(' '));
        if (v) return v;
      }
    }
    return null;
  }

  /**
   * Find the paid amount.
   * @param {string} text   OCR text
   * @param {Array}  words  Tesseract words [{text, h}] (h = text height in px), optional
   * @param {object} opts   {inputAmount, refValue}
   * @returns {{value:number, source:string, confident:boolean, matchedInput:boolean}|null}
   */
  function extractAmount(text, words, opts) {
    opts = opts || {};
    const inputAmount = parseFloat(opts.inputAmount) || 0;
    const lines = String(text || '').split(/\r?\n/);

    // Text height of each number as Tesseract saw it.
    const heightOf = {};
    const leadOf = {};
    let maxH = 0;
    (words || []).forEach(w => {
      const k = String(w.text || '').replace(/[^0-9.,]/g, '');
      if (!k || !/\d/.test(k)) return;
      const h = w.h || 0;
      heightOf[k] = Math.max(heightOf[k] || 0, h);
      if (w.lead) (leadOf[k] = leadOf[k] || []).push(w.lead);
    });

    const tokens = [];
    const glyphClass = '[' + CURRENCY_GLYPHS.replace(/[\]\\^-]/g, '\\$&') + ']';
    const tokRe = new RegExp('(' + glyphClass + '|\\b(?:Rs\\.?|INR|Re\\.?)\\s*)?\\s*(\\d{1,3}(?:,\\d{2,3})+(?:\\.\\d{1,2})?|\\d+(?:\\.\\d{1,2})?)(?![\\d])', 'gi');

    for (let i = 0; i < lines.length; i++) {
      const masked = maskNonAmounts(lines[i], opts.refValue);
      const labelAbove = [1, 2].some(k => i - k >= 0 && /^\s*(?:Amount|Amount\s+Paid|Total(?:\s+Amount)?|Paid|You\s+paid)\s*:?\s*$/i.test(lines[i - k]));
      const labelHere = AMOUNT_LABEL_RE.test(lines[i]) || labelAbove;
      let m;
      tokRe.lastIndex = 0;
      while ((m = tokRe.exec(masked)) !== null) {
        const raw = m[2];
        const glyph = (m[1] || '').trim();
        // ₹ itself, Rs/INR, or the usual ₹ misreads (¥ $ £ €) always count. Junk glyphs from icons
        // (~ ? = # > _ * %) only count in front of something that looks like money.
        const moneyShape = /[,.]/.test(raw) || raw.replace(/\D/g, '').length >= 3;
        const symbol = !!glyph && (/^(?:[₹¥$£€]|Rs|INR|Re)/i.test(glyph) || moneyShape);
        const value = parseAmountNumber(raw);
        if (!value) continue;
        const key = raw.replace(/[^0-9.,]/g, '');
        const h = heightOf[key] || heightOf[(m[1] || '').trim() + key] || 0;
        maxH = Math.max(maxH, h);
        const digits = raw.replace(/[^0-9]/g, '');
        let alt = null, suspectLead = false, glued = false;
        // ₹ misread as a leading 2/3/7/8 ("₹1" -> "21", "₹300.00" -> "2300.00", "₹35,000" -> "235,000").
        if (!symbol && /^[2378]/.test(digits) && digits.length >= 2) {
          const stripped = raw.replace(/^[2378],?/, '');
          alt = parseAmountNumber(stripped);
          // Per-character evidence from Tesseract (see wordsFromResult).
          for (const L of (leadOf[key] || [])) {
            if (L.ch !== digits[0]) continue;
            if (L.wRatio >= 1.6) glued = true;                                       // ₹ glued onto a real digit
            else if (L.conf < 97 && L.restConf - L.conf >= 4 && (L.wRatio === 0 || (L.wRatio > 0.55 && L.wRatio < 1.35))) suspectLead = true;
          }
          if (glued) { alt = null; suspectLead = false; }
        }
        tokens.push({ raw, value, alt, symbol: symbol || glued, h, label: labelHere, decimals: /\.\d{1,2}$/.test(raw), comma: /,/.test(raw), lead: digits[0], suspectLead });
      }
    }

    // Amount in words: "Rupees three hundred only" (bank apps) or
    // "Fifteen Thousand One Hundred Ninety Five Rupees" (Paytm), possibly wrapped over two lines.
    let wordsValue = amountFromWords(text);

    if (!tokens.length && !wordsValue) return null;

    // If the user already typed the amount and the slip shows it (directly or as the ₹-misread
    // variant), accept it.
    if (inputAmount > 0) {
      const hit = tokens.some(t => Math.abs(t.value - inputAmount) < 0.01 || (t.alt && Math.abs(t.alt - inputAmount) < 0.01))
        || (wordsValue && Math.abs(wordsValue - inputAmount) < 0.01);
      if (hit) return { value: inputAmount, source: 'matches entered amount', confident: true, matchedInput: true };
    }

    // Score every possible value.
    const score = {};
    const add = (v, s) => { if (v) score[v] = (score[v] || 0) + s; };
    for (const t of tokens) {
      // Tiny bare numbers (icons, signal bars, phone edges, "1d") are weak unless something else
      // supports them, and they do not get the big-text bonus.
      const bare = !t.symbol && !t.label && !t.decimals && !t.comma && t.raw.length <= 2;
      const sizeBonus = maxH > 0 ? (t.h / maxH) * (bare ? 0.75 : 2.5) : 0;
      let base = 1 + sizeBonus + (t.label ? 1.5 : 0) + (t.decimals ? 0.5 : 0) + (t.comma ? 0.5 : 0);
      if (bare) base -= 0.75;
      // A shaky, normal-width leading digit is the ₹ sign: move the weight to the stripped value.
      add(t.value, base + (t.symbol ? 2.5 : 0) - (t.suspectLead ? 1.5 : 0));
      if (t.alt) add(t.alt, base - 0.25 + (t.suspectLead ? 2.5 : 0));
    }
    // Same amount repeated with different leading digits -> those digits were a misread ₹.
    const byAlt = {};
    tokens.filter(t => t.alt).forEach(t => { (byAlt[t.alt] = byAlt[t.alt] || new Set()).add(t.lead); });
    Object.keys(byAlt).forEach(v => { if (byAlt[v].size >= 2) add(parseFloat(v), 3); });
    // Amount in words is very reliable: OCR noise almost never forms a valid number phrase.
    if (wordsValue) add(wordsValue, 5);

    const ranked = Object.keys(score).map(v => ({ v: parseFloat(v), s: score[v] }))
      .sort((a, b) => b.s - a.s || b.v - a.v);
    if (!ranked.length) return null;
    const top = ranked[0], second = ranked[1];
    const src = wordsValue === top.v ? 'amount in words' : (tokens.some(t => t.symbol && t.value === top.v) ? '₹ amount' : 'largest amount');
    return { value: top.v, source: src, confident: !second || top.s - second.s >= 1, matchedInput: false };
  }

  // ---------------------------------------------------------------------------------------------
  // Full parse
  // ---------------------------------------------------------------------------------------------
  function parse(text, words, opts) {
    opts = opts || {};
    const ref = extractReference(text);
    const amount = extractAmount(text, words, { inputAmount: opts.inputAmount, refValue: ref ? ref.value : null });
    return { ref, amount };
  }

  /**
   * Combine pass 1 (screenshot settings) and pass 2 (photo settings).
   * Reference: the better label wins (pass 1 on a tie, it is the cleaner read).
   * Amount: scored over BOTH texts together, so a ₹ read as "3" in one pass and "2" in the other
   * ("34,800" / "24,800") is recognised as a misread and gives 4800.
   * @param {{text, words}} p1
   * @param {{text, words}} p2
   */
  function parsePasses(passes, opts) {
    opts = opts || {};
    let ref = null;
    for (const p of passes) {
      const r = extractReference(p.text);
      if (r && (!ref || r.priority < ref.priority)) ref = r;
    }
    const amount = extractAmount(passes.map(p => p.text).join('\n'), [].concat.apply([], passes.map(p => p.words || [])),
      { inputAmount: opts.inputAmount, refValue: ref ? ref.value : null });
    return { ref, amount };
  }
  function parseTwoPasses(p1, p2, opts) { return parsePasses([p1, p2], opts); }

  function amountUnsure(result, inputAmount) {
    inputAmount = parseFloat(inputAmount) || 0;
    return !result.amount || (inputAmount > 0 && !result.amount.matchedInput) || (!inputAmount && !result.amount.confident);
  }

  function needsSecondPass(result, inputAmount) {
    return !result.ref || result.ref.priority >= 9 || amountUnsure(result, inputAmount);
  }

  // Pass 3 (sparse text, Tesseract PSM 11) finds very large amounts ("₹15,195" on Paytm) that the
  // normal page layout treats as a picture and skips. Only runs when the amount is still unsure.
  const needsThirdPass = amountUnsure;

  // ---------------------------------------------------------------------------------------------
  // Image preparation (pure pixel function, shared by browser and tests)
  // ---------------------------------------------------------------------------------------------
  function averageBrightness(d) {
    let s = 0, n = 0;
    for (let i = 0; i < d.length; i += 40) { s += 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2]; n++; }
    return n ? s / n : 255;
  }

  /** Grayscale, invert dark screens, sharpen in photo mode. Works in place on RGBA data. */
  function preprocessPixels(d, w, h, mode, darkHint) {
    const dark = (typeof darkHint === 'boolean') ? darkHint : averageBrightness(d) < 125;
    const g = new Float32Array(w * h);
    for (let p = 0, i = 0; p < g.length; p++, i += 4) {
      let v = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
      g[p] = dark ? 255 - v : v;
    }
    let out = g;
    if (mode === 'photo') {
      out = new Float32Array(w * h);
      for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
          const p = y * w + x;
          if (x === 0 || y === 0 || x === w - 1 || y === h - 1) { out[p] = g[p]; continue; }
          out[p] = 5 * g[p] - g[p - 1] - g[p + 1] - g[p - w] - g[p + w];
        }
      }
    }
    for (let p = 0, i = 0; p < out.length; p++, i += 4) {
      const v = out[p] < 0 ? 0 : (out[p] > 255 ? 255 : out[p]);
      d[i] = d[i + 1] = d[i + 2] = v; d[i + 3] = 255;
    }
    return dark;
  }

  // Target height per mode: small text needs to be big enough for Tesseract.
  function scaleFor(height, mode) {
    // "photo" = second look, much bigger: a ₹ glued to the first digit then reads as one wide
    // glyph instead of an extra "3", and small grey text (Paytm "Ref. No") becomes readable.
    if (mode === 'sparse') return Math.max(0.5, Math.min(2, 1400 / height));
    const target = mode === 'photo' ? 4000 : 2200;
    return Math.max(1, Math.min(3, target / height));
  }

  // Browser only: File -> prepared PNG Blob.
  function prepareImageBlob(file, mode) {
    return new Promise((resolve) => {
      if (!file || !file.type || file.type.indexOf('image/') === -1) { resolve(file); return; }
      const url = URL.createObjectURL(file);
      const img = new Image();
      img.onload = function () {
        try {
          let scale = scaleFor(img.height, mode);
          // Keep the canvas under ~12 MP so phones don't run out of memory.
          while (img.width * scale * img.height * scale > 12e6 && scale > 1) scale -= 0.25;
          const w = Math.round(img.width * scale), h = Math.round(img.height * scale);
          const canvas = document.createElement('canvas');
          canvas.width = w; canvas.height = h;
          const ctx = canvas.getContext('2d');
          ctx.imageSmoothingEnabled = true;
          ctx.imageSmoothingQuality = 'high';
          ctx.drawImage(img, 0, 0, w, h);
          const data = ctx.getImageData(0, 0, w, h);
          preprocessPixels(data.data, w, h, mode);
          ctx.putImageData(data, 0, 0);
          URL.revokeObjectURL(url);
          canvas.toBlob(b => resolve(b || file), 'image/png');
        } catch (e) { URL.revokeObjectURL(url); resolve(file); }
      };
      img.onerror = () => { URL.revokeObjectURL(url); resolve(file); };
      img.src = url;
    });
  }

  /**
   * Tesseract words -> [{text, h, lead}] where lead describes the first digit of a number:
   *   conf     its confidence, restConf = lowest confidence of the other digits
   *   wRatio   its width / typical width of the other digits (1 = normal, ~2 = ₹ glued onto it)
   * Used to tell "₹ read as an extra 3" (low confidence, normal width) from a real leading 3.
   */
  function wordsFromResult(data) {
    return ((data && data.words) || []).map(w => {
      const o = { text: w.text, h: w.bbox ? (w.bbox.y1 - w.bbox.y0) : 0 };
      const sy = (w.symbols || []).filter(s => /\d/.test(s.text) && s.bbox);
      if (sy.length >= 2) {
        const first = sy[0], rest = sy.slice(1);
        const widths = rest.filter(s => s.text !== '1').map(s => s.bbox.x1 - s.bbox.x0).sort((a, b) => a - b);
        const medW = widths.length ? widths[Math.floor(widths.length / 2)] : 0;
        o.lead = {
          ch: first.text,
          conf: Math.round(first.confidence),
          restConf: Math.round(Math.min.apply(null, rest.map(s => s.confidence))),
          wRatio: medW ? Math.round(((first.bbox.x1 - first.bbox.x0) / medW) * 100) / 100 : 0
        };
      }
      return o;
    });
  }

  /**
   * Browser only: run OCR (one pass, a second "photo" pass only when needed) and parse.
   * @param {File} file
   * @param {object} opts {inputAmount, onProgress(pct, passNo), Tesseract}
   * @returns {Promise<{ref, amount, text}>}
   */
  async function scanFile(file, opts) {
    opts = opts || {};
    const T = opts.Tesseract || (typeof Tesseract !== 'undefined' ? Tesseract : null);
    if (!T) throw new Error('OCR library not loaded');
    let pass = 1;
    const worker = await T.createWorker('eng', 1, {
      logger: m => { if (m.status === 'recognizing text' && opts.onProgress) opts.onProgress(Math.round(m.progress * 100), pass); }
    });
    try {
      const img1 = await prepareImageBlob(file, 'screen');
      const r1 = await worker.recognize(img1, {}, { text: true, blocks: true });
      const p1 = { text: r1.data.text || '', words: wordsFromResult(r1.data) };
      let result = parse(p1.text, p1.words, opts);
      let text = p1.text;
      result.passes = 1;

      const passes = [p1];
      if (needsSecondPass(result, opts.inputAmount)) {
        pass = 2;
        const img2 = await prepareImageBlob(file, 'photo');
        const r2 = await worker.recognize(img2, {}, { text: true, blocks: true });
        passes.push({ text: r2.data.text || '', words: wordsFromResult(r2.data) });
        result = parsePasses(passes, opts);
      }
      if (needsThirdPass(result, opts.inputAmount)) {
        pass = 3;
        const img3 = await prepareImageBlob(file, 'sparse');
        await worker.setParameters({ tessedit_pageseg_mode: '11' });
        const r3 = await worker.recognize(img3, {}, { text: true, blocks: true });
        await worker.setParameters({ tessedit_pageseg_mode: '3' });
        passes.push({ text: r3.data.text || '', words: wordsFromResult(r3.data) });
        result = parsePasses(passes, opts);
      }
      result.passes = passes.length;
      text = passes.map(p => p.text).join('\n');
      return Object.assign({ text }, result);
    } finally {
      await worker.terminate();
    }
  }

  return {
    parse, parsePasses, parseTwoPasses, needsSecondPass, needsThirdPass, extractReference, extractAmount, wordsToNumber, parseAmountNumber,
    preprocessPixels, scaleFor, prepareImageBlob, wordsFromResult, scanFile
  };
});
