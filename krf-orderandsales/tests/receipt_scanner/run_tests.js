/**
 * Receipt scanner regression tests.
 *
 *   cd krf-orderandsales/tests/receipt_scanner
 *   npm install          (first time only)
 *   node run_tests.js                 -> every slip, both with an empty amount box and with the right amount typed
 *   node run_tests.js canara          -> only slips whose file name contains "canara"
 *   node run_tests.js --fresh         -> ignore the OCR cache and re-read the images
 *
 * It runs the same two passes as the page (screen settings, then photo settings when needed) and the
 * same parser (../../js/receipt_scanner.js). Image scaling here uses Jimp instead of the browser canvas.
 */
const fs = require('fs');
const path = require('path');
const Jimp = require('jimp');
const { createWorker } = require('tesseract.js');
const RS = require('../../js/receipt_scanner.js');

const args = process.argv.slice(2);
const fresh = args.includes('--fresh');
const filter = args.find(a => !a.startsWith('--')) || '';
const expected = JSON.parse(fs.readFileSync(path.join(__dirname, 'expected.json'), 'utf8'));
const cacheDir = path.join(__dirname, '.ocr_cache');
if (!fs.existsSync(cacheDir)) fs.mkdirSync(cacheDir);

async function ocr(worker, file, mode) {
  const cacheFile = path.join(cacheDir, file + '.' + mode + '.json');
  if (!fresh && fs.existsSync(cacheFile)) return JSON.parse(fs.readFileSync(cacheFile, 'utf8'));
  const img = await Jimp.read(path.join(__dirname, 'slips', file));
  const dark = (() => { const d = img.bitmap.data; let s = 0, n = 0; for (let i = 0; i < d.length; i += 40) { s += 0.299*d[i]+0.587*d[i+1]+0.114*d[i+2]; n++; } return s / n < 125; })();
  const sc = RS.scaleFor(img.bitmap.height, mode);
  img.resize(Math.round(img.bitmap.width * sc), Math.round(img.bitmap.height * sc), Jimp.RESIZE_BICUBIC);
  RS.preprocessPixels(img.bitmap.data, img.bitmap.width, img.bitmap.height, mode, dark);
  await worker.setParameters({ tessedit_pageseg_mode: mode === 'sparse' ? '11' : '3' });
  const r = await worker.recognize(await img.getBufferAsync(Jimp.MIME_PNG), {}, { text: true, blocks: true });
  const out = { text: r.data.text || '', words: RS.wordsFromResult(r.data) };
  fs.writeFileSync(cacheFile, JSON.stringify(out));
  return out;
}

// Same decision as ReceiptScanner.scanFile in the browser.
async function scan(worker, file, inputAmount) {
  const p1 = await ocr(worker, file, 'screen');
  let res = RS.parse(p1.text, p1.words, { inputAmount });
  const passes = [p1];
  if (RS.needsSecondPass(res, inputAmount)) {
    passes.push(await ocr(worker, file, 'photo'));
    res = RS.parsePasses(passes, { inputAmount });
  }
  if (RS.needsThirdPass(res, inputAmount)) {
    passes.push(await ocr(worker, file, 'sparse'));
    res = RS.parsePasses(passes, { inputAmount });
  }
  return Object.assign({ passes: passes.length }, res);
}

// Text-only cases: formats we have no slip image for yet (OCR text written the way Tesseract returns it).
const TEXT_CASES = [
  { name: 'phone number is never the UTR', text: 'Sent by\n+91 98765 43210\nTransaction ID\n412345678901\n₹2,500', ref: '412345678901', amount: 2500 },
  { name: 'UPI Ref No grouped digits', text: 'Paid ₹ 12,000.00\nUPI Ref No: 4123 4567 8901', ref: '412345678901', amount: 12000 },
  { name: 'BHIM UPI Transaction ID', text: 'BHIM\n₹750\nUPI Transaction ID\n633712345678\nFrom: ABC Bank XXXX4521', ref: '633712345678', amount: 750 },
  { name: 'Indian lakh format', text: 'Amount\nRs. 2,50,000\nUTR No. 309912345678', ref: '309912345678', amount: 250000 },
  { name: 'O read for 0 in UTR', text: 'UTR: 77OO85746137\n₹500', ref: '770085746137', amount: 500 },
  { name: 'UPI ID line is not a reference', text: 'UPI ID: karjee.123456789012@hdfcbank\nRef No: 521234567890\n₹999', ref: '521234567890', amount: 999 },
  { name: 'masked account not amount', text: 'Debited from XXXXXX6879\n₹1,200\nUTR: 112233445566', ref: '112233445566', amount: 1200 },
  { name: 'amount in words wins over noise', text: 'Amount\n2300.00\nRupees three hundred only\nUTR 112233445567', ref: '112233445567', amount: 300 },
  { name: 'Paytm words before Rupees', text: 'Fifteen Thousand One Hundred Ninety Five\nRupees\nAxis Bank - 6215\n20 Nov, 12:55 PM | Ref No: 6324 0178 4379', ref: '632401784379', amount: 15195 },
  { name: 'bank last digits not amount', text: '₹2,000\nFrom SBI 6798\nUTR: 334455667788', ref: '334455667788', amount: 2000 }
];

(async () => {
  let pass = 0, fail = 0;
  if (!filter || filter === 'text') {
    for (const c of TEXT_CASES) {
      const r = RS.parse(c.text, [], {});
      const ref = r.ref ? r.ref.value : null, amt = r.amount ? r.amount.value : null;
      const ok = ref === c.ref && amt === c.amount;
      ok ? pass++ : fail++;
      console.log(`${ok ? 'PASS' : 'FAIL'}  [text] ${c.name.padEnd(34)} ref=${ref}${ref === c.ref ? '' : ' <-- want ' + c.ref}  amount=${amt}${amt === c.amount ? '' : ' <-- want ' + c.amount}`);
    }
    if (filter === 'text') { console.log(`\n${pass} passed, ${fail} failed`); process.exit(fail ? 1 : 0); }
  }

  const worker = await createWorker('eng', 1);
  for (const file of Object.keys(expected).filter(f => !f.startsWith('_') && f.includes(filter))) {
    const exp = expected[file];
    // empty amount box, the right amount typed, and a WRONG amount typed (must still report the slip amount)
    for (const typed of [0, exp.amount, exp.amount * 10 + 7]) {
      const r = await scan(worker, file, typed);
      const ref = r.ref ? r.ref.value : null;
      const amt = r.amount ? r.amount.value : null;
      const ok = ref === exp.ref && amt === exp.amount;
      ok ? pass++ : fail++;
      console.log(`${ok ? 'PASS' : 'FAIL'}  ${file.padEnd(28)} typed=${String(typed).padEnd(6)} passes=${r.passes}  ` +
        `ref=${ref} (${r.ref ? r.ref.label : '-'})${ref === exp.ref ? '' : '  <-- want ' + exp.ref}  ` +
        `amount=${amt} (${r.amount ? r.amount.source : '-'})${amt === exp.amount ? '' : '  <-- want ' + exp.amount}`);
    }
  }
  await worker.terminate();
  console.log(`\n${pass} passed, ${fail} failed`);
  process.exit(fail ? 1 : 0);
})();
