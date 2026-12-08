<?php
/**
 * Report > Excel Order Check (report/excel_order_check/).
 *
 * The client keeps its own order list in Excel ("Karjee Farm Total Order List"). This page imports that
 * workbook (tables krf_excel_order_import + krf_excel_order_rows, see sql/01_excel_order_tables.sql)
 * and checks every Excel order line against the orders in the software (sor_load_orders() of the
 * Sales Orders report), to show the orders that are not in the software, or that differ.
 *
 * Import: every sheet whose header row has farmer, crop, booking date and total order columns is read
 * (the grafted and normal order lists, Syngenta orders). Sowing reports and other sheets are skipped.
 * A sheet whose name starts with "Gr" is a grafted order list. Each import replaces the rows of the last one.
 *
 * Matching (one Excel line = one software line of the same farmer, crop and variety):
 *   Farmer   = same phone (last 10 digits; the farmer's phones in the client master count too) booked from
 *              15 days before to 60 days after the Excel date, or the phone differs by one digit
 *              (typing mistake), or a similar name booked 7 days before to 30 days after.
 *              Without the same phone, the plants must agree too (else it is another farmer).
 *   Crop     = Excel crop words (Hindi or English: TARBUJ = Watermelon, MIRCH = Chilli ...) => software crop.
 *   Variety  = same or close spelling, or the same model number (SUN 704 = SUNGRO 704).
 *   The best pairs win (same phone, same variety, same plants, close dates, a live line before a cancelled one,
 *   the lines of one Excel bill in one software order); then two Excel lines may share
 *   one software line when the plants fit, and one Excel line may be split over several software lines.
 * Result per Excel line:
 *   missing  = the farmer has no order in the software near that date
 *   crop     = the farmer has orders near that date, but not this crop / variety
 *   issue    = found, with differences: cancelled in software, plants, variety, grafted / normal, phone
 *   ok       = found, no difference
 *   xlcancel = cancelled in the Excel ("cancel" in Delivery OK or in the farmer name, or no crop and no plants)
 */

/** First booking in the software: the check starts here by default. */
const EOC_START = '2026-08-17';

/** Booking dates to check: the dates sent ('' = no limit on that side; missing or wrong = 17-08-2026 to today). */
function eoc_pick_range($from, $to): array
{
    $ok = function ($v, string $fallback): string {
        if ($v === null) return $fallback;
        $v = trim((string)$v);
        if ($v === '') return '';
        $d = DateTime::createFromFormat('Y-m-d', $v);
        return ($d && $d->format('Y-m-d') === $v) ? $v : $fallback;
    };
    $r = ['from' => $ok($from, EOC_START), 'to' => $ok($to, date('Y-m-d'))];
    if ($r['from'] !== '' && $r['to'] !== '' && $r['from'] > $r['to']) $r = ['from' => $r['to'], 'to' => $r['from']];
    return $r;
}

/** Excel header (lower case, letters and digits only) => field. */
const EOC_HEADERS = [
    'billno' => 'bill', 'voucher' => 'bill', 'sbillno' => 'sbill',
    'bookingdate' => 'date',
    'farmername' => 'farmer', 'farmersname' => 'farmer', 'farmer' => 'farmer',
    'village' => 'village', 'district' => 'district', 'state' => 'state',
    'contactno' => 'phone', 'contactno1' => 'phone', 'contect' => 'phone', 'cont' => 'phone',
    'contactno02' => 'phone2', 'contactno2' => 'phone2',
    'crop' => 'crop', 'product' => 'crop',
    'veriety' => 'variety', 'variety' => 'variety',
    'totalorder' => 'qty', 'qnt' => 'qty',
    'rate' => 'rate', 'totalamount' => 'amount',
    'deliveryok' => 'delok', 'delok' => 'delok', 'diliveryok' => 'delok',
    'sowingok' => 'sowok', 'softwairupdate' => 'swupdate', 'softwareupdate' => 'swupdate', 'remark' => 'remark',
    'expecteddeliverydate' => 'due', 'delivery' => 'due',
];

/** Excel crop (Hindi / English, letters only, upper case) => software crops. */
const EOC_CROPS = [
    'TOMATO' => ['Tomato'], 'TAMATAR' => ['Tomato'], 'BRINJAL' => ['Brinjal'], 'BAIGAN' => ['Brinjal'],
    'SHIMLA' => ['Capsicum'], 'CAPSICUM' => ['Capsicum'], 'MIRCH' => ['Chilli'], 'MIRCHI' => ['Chilli'], 'CHILLI' => ['Chilli'],
    'TARBUJ' => ['Watermelon'], 'WATERMELON' => ['Watermelon'], 'GOBHI' => ['Cauliflower', 'Cabbage'],
    'BANDHI' => ['Cabbage'], 'BANDHA' => ['Cabbage'], 'CABBAGE' => ['Cabbage'], 'KARELA' => ['Bitter Gourd'],
    'GENDAFULL' => ['Kolkata Cutting', 'Marigold', 'Other'], 'PAPITA' => ['Papaya'], 'KOHDA' => ['Pumpkin', 'Ash Gourd'],
    'KADDU' => ['Pumpkin', 'Ash Gourd'], 'LOUKI' => ['Bottle Gourd'], 'KHEERA' => ['Cucumber'], 'KHIRA' => ['Cucumber'],
    'ONION' => ['Onion'], 'DODKA' => ['Sponge Gourd', 'Ridge Gourd'], 'TARAI' => ['Ridge Gourd', 'Sponge Gourd'],
    'STRAWBERRY' => ['Strawberry'],
];

/* ====================================================================================
 * Import
 * ==================================================================================== */

/** Excel date (dd-mm-yyyy, dd/mm/yy, yyyy-mm-dd or an Excel day number) => 'Y-m-d', or '' when not a date. */
function eoc_to_date($v): string
{
    $v = trim((string)$v);
    if ($v === '') return '';
    $ok = function (int $y, int $m, int $d): string { return checkdate($m, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $m, $d) : ''; };
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) return $ok((int)$m[1], (int)$m[2], (int)$m[3]);
    if (preg_match('/^(\d{1,2})[\/\-. ]+(\d{1,2})[\/\-. ]+(\d{2,4})$/', $v, $m)) {
        $y = strlen($m[3]) === 2 ? 2000 + (int)$m[3] : (int)$m[3];
        return $ok($y, (int)$m[2], (int)$m[1]);
    }
    if (is_numeric($v) && $v > 30000 && $v < 60000) return gmdate('Y-m-d', ((int)$v - 25569) * 86400);
    return '';
}

/** Number from an Excel cell, or null. */
function eoc_num($v): ?float
{
    $v = str_replace([',', '₹', ' '], '', trim((string)$v));
    return is_numeric($v) ? round((float)$v, 2) : null;
}

/** Text cut to a column width. */
function eoc_cut($v, int $len): string
{
    $v = trim(preg_replace('/\s+/u', ' ', (string)$v));
    return function_exists('mb_substr') ? mb_substr($v, 0, $len, 'UTF-8') : substr($v, 0, $len);
}

/**
 * Read the order lines of the client's workbook.
 * @return array ['rows' => [...], 'sheets' => [sheet name => lines read]]
 */
function eoc_read_workbook(string $path): array
{
    require_once dirname(__DIR__, 3) . '/SimpleXLSX.php';
    $x = \SimpleXLSX::parse($path);
    if (!$x) throw new Exception('This file could not be read as an Excel (.xlsx) file: ' . \SimpleXLSX::parseError());
    $norm = function ($h): string { return strtolower(preg_replace('/[^a-z0-9]+/i', '', (string)$h)); };
    $rows = []; $sheets = [];
    foreach ($x->sheetNames() as $si => $name) {
        $data = $x->rows($si);
        // header row: one of the first 5 rows with farmer, crop, booking date and total order columns
        $col = null; $hr = 0;
        foreach (array_slice($data, 0, 5) as $ri => $r) {
            $c = [];
            foreach ($r as $ci => $h) {
                $f = EOC_HEADERS[$norm($h)] ?? null;
                if ($f !== null && !isset($c[$f])) $c[$f] = $ci;
            }
            if (isset($c['farmer'], $c['crop'], $c['date'], $c['qty'])) { $col = $c; $hr = $ri; break; }
        }
        if ($col === null) continue;   // not an order list
        $n = 0;
        foreach ($data as $ri => $r) {
            if ($ri <= $hr) continue;
            $g = function (string $f) use ($col, $r): string { return isset($col[$f]) ? trim((string)($r[$col[$f]] ?? '')) : ''; };
            if ($g('farmer') === '' && $g('crop') === '') continue;
            $qty = $g('qty');
            $rows[] = [
                'sheet' => eoc_cut($name, 100), 'row' => $ri + 1, 'bill' => eoc_cut(strtoupper($g('bill')), 50),
                'date' => eoc_to_date($g('date')), 'date_text' => eoc_cut($g('date'), 50),
                'farmer' => eoc_cut($g('farmer'), 200), 'village' => eoc_cut($g('village'), 150),
                'district' => eoc_cut($g('district'), 100), 'state' => eoc_cut($g('state'), 100),
                'phone' => eoc_cut($g('phone'), 60), 'phone2' => eoc_cut($g('phone2'), 60),
                'crop' => eoc_cut($g('crop'), 100), 'variety' => eoc_cut($g('variety'), 200),
                'grafted' => stripos(ltrim($name), 'gr') === 0 ? 1 : 0,
                'qty' => (int)preg_replace('/\D/', '', explode('.', $qty)[0]), 'qty_text' => eoc_cut($qty, 50),
                'rate' => eoc_num($g('rate')), 'amount' => eoc_num($g('amount')), 'due' => eoc_to_date($g('due')),
                'delok' => eoc_cut($g('delok'), 100), 'sowok' => eoc_cut($g('sowok'), 100),
                'swupdate' => eoc_cut($g('swupdate'), 100), 'remark' => eoc_cut($g('remark'), 500),
            ];
            $n++;
        }
        $sheets[$name] = $n;
    }
    if (!$rows) throw new Exception('No order list found in this file. A sheet needs a header row with Farmer name, Crop, Booking date and Total order.');
    return ['rows' => $rows, 'sheets' => $sheets];
}

/**
 * Save the workbook's order lines as a new import; the rows of older imports are deleted.
 * @return array the new import (eoc_latest_import())
 */
function eoc_import(mysqli $db, string $path, string $fileName, string $user): array
{
    $wb = eoc_read_workbook($path);
    $dates = array_filter(array_column($wb['rows'], 'date'));
    $sheetTxt = implode(', ', array_map(fn($s, $n) => "$s ($n)", array_keys($wb['sheets']), $wb['sheets']));
    $q = function (string $sql) use ($db) {
        $r = $db->query($sql);
        if ($r === false) throw new Exception('Saving the Excel failed: ' . $db->error);
        return $r;
    };
    $s = fn($v) => "'" . $db->real_escape_string((string)$v) . "'";
    $d = fn($v) => $v === '' ? 'NULL' : $s($v);
    $n = fn($v) => $v === null ? 'NULL' : (string)$v;
    $db->begin_transaction();
    try {
        $q("INSERT INTO krf_excel_order_import (file_name, sheets, total_rows, first_date, last_date, imported_by, imported_at)
            VALUES (" . $s(eoc_cut($fileName, 255)) . ", " . $s(eoc_cut($sheetTxt, 1000)) . ", " . count($wb['rows']) . ", "
            . $d($dates ? min($dates) : '') . ", " . $d($dates ? max($dates) : '') . ", " . $s(eoc_cut($user, 100)) . ", NOW())");
        $id = (int)$db->insert_id;
        foreach (array_chunk($wb['rows'], 500) as $chunk) {
            $vals = [];
            foreach ($chunk as $r) {
                $vals[] = "($id, " . $s($r['sheet']) . ", {$r['row']}, " . $s($r['bill']) . ", " . $d($r['date']) . ", " . $s($r['date_text']) . ", "
                    . $s($r['farmer']) . ", " . $s($r['village']) . ", " . $s($r['district']) . ", " . $s($r['state']) . ", "
                    . $s($r['phone']) . ", " . $s($r['phone2']) . ", " . $s($r['crop']) . ", " . $s($r['variety']) . ", {$r['grafted']}, "
                    . "{$r['qty']}, " . $s($r['qty_text']) . ", " . $n($r['rate']) . ", " . $n($r['amount']) . ", " . $d($r['due']) . ", "
                    . $s($r['delok']) . ", " . $s($r['sowok']) . ", " . $s($r['swupdate']) . ", " . $s($r['remark']) . ")";
            }
            $q("INSERT INTO krf_excel_order_rows (import_id, sheet_name, sheet_row, bill_no, booking_date, booking_date_text,
                    farmer_name, village, district, state, phone, phone2, crop, variety, grafted, qty, qty_text, rate, amount,
                    delivery_date, delivery_ok, sowing_ok, software_update, remark) VALUES " . implode(",\n", $vals));
        }
        // only the newest Excel is kept (the import list stays as a history)
        $q("DELETE FROM krf_excel_order_rows WHERE import_id <> $id");
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    return eoc_latest_import($db);
}

/** The newest import ([] when nothing was imported yet). */
function eoc_latest_import(mysqli $db): array
{
    $r = $db->query("SELECT id, file_name, sheets, total_rows, first_date, last_date, imported_by, imported_at
                     FROM krf_excel_order_import ORDER BY id DESC LIMIT 1");
    if ($r === false) throw new Exception('The Excel order tables are missing: run sql/01_excel_order_tables.sql. (' . $db->error . ')');
    $i = $r->fetch_assoc();
    return $i ? $i : [];
}

/** Excel lines of an import booked in the range ('' = no limit). Lines without a valid booking date are left out. */
function eoc_excel_rows(mysqli $db, int $importId, string $from, string $to): array
{
    $w = "import_id = $importId AND booking_date IS NOT NULL";
    if ($from !== '') $w .= " AND booking_date >= '" . $db->real_escape_string($from) . "'";
    if ($to !== '')   $w .= " AND booking_date <= '" . $db->real_escape_string($to) . "'";
    $r = $db->query("SELECT * FROM krf_excel_order_rows WHERE $w ORDER BY booking_date, id");
    if ($r === false) throw new Exception('Excel lines: ' . $db->error);
    $out = [];
    while ($x = $r->fetch_assoc()) $out[] = $x;
    return $out;
}

/** Lines of the import without a valid booking date (they cannot be checked). */
function eoc_count_no_date(mysqli $db, int $importId): int
{
    $r = $db->query("SELECT COUNT(*) AS n FROM krf_excel_order_rows WHERE import_id = $importId AND booking_date IS NULL");
    return $r ? (int)$r->fetch_assoc()['n'] : 0;
}

/** client id => [10-digit phone => 1] from the client master (a client may have several numbers). */
function eoc_client_phones(mysqli $db, array $cids): array
{
    $out = [];
    $cids = array_values(array_filter(array_unique($cids), fn($c) => $c !== ''));
    foreach (array_chunk($cids, 500) as $chunk) {
        $in = implode(',', array_map(fn($c) => "'" . $db->real_escape_string($c) . "'", $chunk));
        $res = $db->query("SELECT client_id, phones FROM krf_client_master WHERE client_id IN ($in)");
        if ($res === false) throw new Exception('Client phones: ' . $db->error);
        while ($r = $res->fetch_assoc()) {
            foreach (preg_split('~[\s,/;]+~', (string)$r['phones']) as $p) {
                if (($p = eoc_phone10($p)) !== '') $out[$r['client_id']][$p] = 1;
            }
        }
    }
    return $out;
}

/* ====================================================================================
 * Matching
 * ==================================================================================== */

function eoc_phone10($p): string
{
    $d = preg_replace('/\D/', '', (string)$p);
    return strlen($d) >= 10 ? substr($d, -10) : '';
}

/** Name in capitals, letters only, without Mr / Shri ... */
function eoc_nname($s): string
{
    $s = strtoupper(preg_replace('/[^A-Za-z ]+/', ' ', (string)$s));
    $t = array_filter(preg_split('/\s+/', $s), fn($w) => $w !== '' && !in_array($w, ['MR', 'MRS', 'SHRI', 'SRI', 'SMT'], true));
    return implode(' ', $t);
}

/** Keys to find similar names fast: the first 2 letters of every word and of the name without spaces. */
function eoc_name_keys(string $n): array
{
    if ($n === '') return [];
    $k = [];
    foreach (explode(' ', $n) as $w) $k[substr($w, 0, 2)] = 1;
    $k[substr(str_replace(' ', '', $n), 0, 2)] = 1;
    return array_keys($k);
}

/** Same farmer name, allowing spelling and spacing differences. */
function eoc_name_like(string $a, string $b): bool
{
    static $cache = [];
    if ($a === '' || $b === '') return false;
    if ($a === $b) return true;
    $key = $a < $b ? "$a|$b" : "$b|$a";
    if (isset($cache[$key])) return $cache[$key];
    $ta = explode(' ', $a); $tb = explode(' ', $b);
    sort($ta); sort($tb);
    $res = false;
    similar_text(implode(' ', $ta), implode(' ', $tb), $pct);
    if ($pct >= 85) $res = true;
    if (!$res) {
        // written with / without spaces: "UJJAWAL KANT SAHU" = "UJJAWALKANT SAHU"
        similar_text(str_replace(' ', '', $a), str_replace(' ', '', $b), $pct2);
        if ($pct2 >= 88) $res = true;
    }
    if (!$res) {
        // every word of the shorter name is in the longer one (2+ words)
        $short = count($ta) <= count($tb) ? $ta : $tb; $long = count($ta) <= count($tb) ? $tb : $ta;
        if (count($short) >= 2 && !array_diff($short, $long)) $res = true;
    }
    return $cache[$key] = $res;
}

function eoc_nvar($s): string { return strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', (string)$s)); }

/** Same variety: same or close spelling, or the same model number. "A/B" in the Excel = A or B. */
function eoc_var_like(string $xlVar, string $swVar): bool
{
    static $cache = [];
    $key = $xlVar . '|' . $swVar;
    if (isset($cache[$key])) return $cache[$key];
    $v = eoc_nvar($swVar);
    $res = false;
    if ($v !== '') {
        foreach (preg_split('~/~', $xlVar) as $opt) {
            $o = eoc_nvar($opt);
            if ($o === '') continue;
            if ($o === $v) { $res = true; break; }
            if (strlen($o) >= 4 && strlen($v) >= 4 && (strpos($v, $o) !== false || strpos($o, $v) !== false)) { $res = true; break; }
            $max = max(strlen($o), strlen($v));
            if ($max >= 5 && levenshtein($o, $v) <= ($max >= 7 ? 2 : 1)) { $res = true; break; }
            if ($max >= 6) { similar_text($o, $v, $pct); if ($pct >= 80) { $res = true; break; } }   // KAYATO GEN = KYOTO GEM
            // same model number and no other number: SUN 704 = SUNGRO 704 (but VNR 212 <> VNR 218)
            preg_match_all('/\d{3,}/', $o, $a); preg_match_all('/\d{3,}/', $v, $b);
            if ($a[0] && $a[0] == $b[0]) { $res = true; break; }
        }
    }
    return $cache[$key] = $res;
}

/** Day number of a 'Y-m-d' date. */
function eoc_day(string $d): int { return (int)floor(strtotime($d . ' 00:00:00 UTC') / 86400); }

/** The 10 keys of a phone with one digit blanked: two numbers one digit apart share one key. */
function eoc_phone_keys(string $p): array
{
    $k = [];
    for ($i = 0; $i < 10; $i++) $k[] = substr_replace($p, '_', $i, 1);
    return $k;
}

/**
 * Check the Excel lines against the software orders.
 * @param array $xlRows  rows of krf_excel_order_rows
 * @param array $orders  sor_load_orders() output (booked from 15 days before the first Excel date)
 * @param array $cphones eoc_client_phones() of the orders' clients
 * @return array one result per Excel line (same order), see the file header for 'res'
 */
function eoc_match(array $xlRows, array $orders, array $cphones): array
{
    // ---------- software lines ----------
    $S = []; $byPhone = []; $byPhoneKey = []; $byName = []; $swCrops = [];
    foreach ($orders as $o) {
        $ph = [];
        if (($p = eoc_phone10($o['mobile'])) !== '') $ph[$p] = 1;
        foreach ($cphones[$o['cid']] ?? [] as $p => $_) $ph[$p] = 1;
        $nn = eoc_nname($o['client']);
        $keys = eoc_name_keys($nn);
        foreach ($o['lines'] as $l) {
            $i = count($S);
            $S[] = ['no' => $o['no'], 'date' => $o['date'], 'day' => eoc_day($o['date']), 'client' => $o['client'], 'mobile' => $o['mobile'],
                    'nname' => $nn, 'phones' => array_keys($ph), 'crop' => $l['crop'], 'variety' => $l['variety'],
                    'g' => (int)$l['g'], 'q' => (int)$l['q'], 'st' => $l['st'], 'used' => false, 'taken' => 0];
            $swCrops[strtoupper(preg_replace('/[^A-Za-z]+/', '', $l['crop']))] = $l['crop'];
            foreach ($ph as $p => $_) {
                $byPhone[$p][] = $i;
                foreach (eoc_phone_keys($p) as $k) $byPhoneKey[$k][] = [$i, $p];
            }
            foreach ($keys as $k) $byName[$k][] = $i;
        }
    }

    // ---------- Excel lines ----------
    $X = [];
    foreach ($xlRows as $r) {
        $ck = strtoupper(preg_replace('/[^A-Za-z]+/', '', $r['crop']));
        $crops = EOC_CROPS[$ck] ?? (isset($swCrops[$ck]) ? [$swCrops[$ck]] : []);
        $qn = (int)$r['qty'];
        $X[] = $r + [
            'ph'    => array_values(array_unique(array_filter([eoc_phone10($r['phone']), eoc_phone10($r['phone2'])]))),
            'nname' => eoc_nname($r['farmer_name']),
            'crops' => $crops,
            'g'     => (int)$r['grafted'],
            'qn'    => $qn,
            'day'   => eoc_day($r['booking_date']),
            'xlCancel' => stripos($r['delivery_ok'], 'cancel') !== false || stripos($r['farmer_name'], 'cancel') !== false
                          || (trim($r['crop']) === '' && $qn === 0),
        ];
    }

    // Software lines of the same farmer near the date: [line => 'phone' | 'phone1' (one digit off) | 'name']
    $farmerLines = function (array $e) use (&$S, $byPhone, $byPhoneKey, $byName): array {
        $out = [];
        $in = function (int $i, int $lo, int $hi) use (&$S, $e): bool { $d = $S[$i]['day'] - $e['day']; return $d >= $lo && $d <= $hi; };
        foreach ($e['ph'] as $p) foreach ($byPhone[$p] ?? [] as $i) if ($in($i, -15, 60)) $out[$i] = 'phone';
        foreach ($e['ph'] as $p) foreach (eoc_phone_keys($p) as $k) foreach ($byPhoneKey[$k] ?? [] as [$i, $q]) {
            if ($q !== $p && !isset($out[$i]) && $in($i, -15, 60)) $out[$i] = 'phone1';
        }
        foreach (eoc_name_keys($e['nname']) as $k) foreach ($byName[$k] ?? [] as $i) {
            if (!isset($out[$i]) && $in($i, -7, 30) && eoc_name_like($e['nname'], $S[$i]['nname'])) $out[$i] = 'name';
        }
        return $out;
    };

    // ---------- 1. every (Excel line, software line) pair of the same farmer and crop, scored ----------
    $pairs = []; $cand = [];
    foreach ($X as $xi => $e) {
        $fl = $farmerLines($e);
        $cand[$xi] = $fl;
        foreach ($fl as $si => $how) {
            $s = $S[$si];
            if (!in_array($s['crop'], $e['crops'], true)) continue;
            $vok = eoc_var_like($e['variety'], $s['variety']);
            $qEq = $e['qn'] > 0 && $s['q'] === $e['qn'];
            $qClose = $e['qn'] > 0 && abs($s['q'] - $e['qn']) <= 0.25 * $e['qn'];
            // without the same phone number the plants must agree too (else it is another farmer)
            if ($how === 'name' && !($qClose && ($vok || $qEq))) continue;
            if ($how === 'phone1' && !($vok || $qClose)) continue;
            // A live software line of the same variety counts much more than a cancelled one (an order cancelled and
            // booked again matches the new order); for a line cancelled in the Excel the other way round.
            $sameStatus = ($e['xlCancel'] && $s['st'] === 'Cancelled') || (!$e['xlCancel'] && $s['st'] !== 'Cancelled');
            $score = 1000 + ($how === 'phone' ? 300 : ($how === 'phone1' ? 200 : 0)) + ($vok ? 200 : 0) + ($s['g'] === $e['g'] ? 60 : 0)
                   - abs($s['day'] - $e['day']) * 2 + ($qEq ? 120 : ($qClose ? 40 : 0))
                   + ($sameStatus ? ($vok ? 150 : 15) : 0);
            $pairs[] = [$score, $xi, $si, $how, $vok];
        }
    }
    // Lines of one Excel bill go to one software order: +100 for every other line of the same bill that has
    // a line of the same variety in that software order (G659 Akshita + VNR 212 = KF-PS-00661 Akshita + VNR 212).
    // Only live software lines count for a live Excel line (a cancelled copy of the whole bill must not win).
    $billOf = fn(array $e): string => ($e['bill_no'] !== '' ? $e['bill_no'] : 'row' . $e['id']) . '|' . $e['booking_date'] . '|' . ($e['ph'][0] ?? $e['nname']);
    $inOrder = [];   // bill => software order no. => [Excel line => 1] (lines with a same-variety line in that order)
    foreach ($pairs as [, $xi, $si, , $vok]) {
        if ($vok && ($X[$xi]['xlCancel'] === ($S[$si]['st'] === 'Cancelled'))) $inOrder[$billOf($X[$xi])][$S[$si]['no']][$xi] = 1;
    }
    foreach ($pairs as &$p) {
        if (!$p[4] || $X[$p[1]]['xlCancel'] !== ($S[$p[2]]['st'] === 'Cancelled')) continue;   // only for a same-variety, same-status pair
        $others = count($inOrder[$billOf($X[$p[1]])][$S[$p[2]]['no']] ?? []) - 1;
        $p[0] += 100 * min(2, max(0, $others));
    }
    unset($p);
    usort($pairs, fn($a, $b) => $b[0] <=> $a[0] ?: $a[1] <=> $b[1] ?: $a[2] <=> $b[2]);
    $res = [];
    foreach ($pairs as [$score, $xi, $si, $how, $vok]) {
        if (isset($res[$xi]) || $S[$si]['used']) continue;
        $S[$si]['used'] = true;
        $S[$si]['taken'] = $X[$xi]['qn'];
        $res[$xi] = ['si' => $si, 'how' => $how, 'vok' => $vok, 'extra' => [], 'shared' => false];
    }
    // same farmer for sure: same phone, or one digit off with a similar name
    $sure = fn(array $e, string $how, array $s): bool => $how === 'phone' || ($how === 'phone1' && eoc_name_like($e['nname'], $s['nname']));
    // 2. two Excel lines in one software line (the software plants cover both): 6000 + 3000 = 9000
    foreach ($X as $xi => $e) {
        if (isset($res[$xi]) || $e['qn'] <= 0) continue;
        foreach ($cand[$xi] as $si => $how) {
            $s = $S[$si];
            if (!$s['used'] || !$sure($e, $how, $s) || !in_array($s['crop'], $e['crops'], true) || !eoc_var_like($e['variety'], $s['variety'])) continue;
            if ($s['taken'] + $e['qn'] > $s['q']) continue;
            $S[$si]['taken'] += $e['qn'];
            $res[$xi] = ['si' => $si, 'how' => $how, 'vok' => true, 'extra' => [], 'shared' => true];
            break;
        }
    }
    // 3. one Excel line in several software lines (more plants in the Excel than on the matched line)
    foreach ($res as $xi => &$m) {
        $e = $X[$xi]; $s0 = $S[$m['si']];
        if ($m['shared'] || $e['qn'] <= $s0['q']) continue;
        $sum = $s0['q'];
        foreach ($cand[$xi] as $si => $how) {
            $s = $S[$si];
            if ($s['used'] || !$sure($e, $how, $s) || !in_array($s['crop'], $e['crops'], true) || !eoc_var_like($e['variety'], $s['variety'])) continue;
            if ($sum + $s['q'] > $e['qn']) continue;
            $S[$si]['used'] = true; $S[$si]['taken'] = $s['q'];
            $m['extra'][] = $si; $sum += $s['q'];
            if ($sum === $e['qn']) break;
        }
    }
    unset($m);

    // ---------- result per Excel line ----------
    $lineTxt = fn(array $s): string => $s['crop'] . ' ' . $s['variety'] . ($s['g'] ? ' (grafted)' : '') . ' ' . number_format($s['q']) . ($s['st'] === 'Cancelled' ? ' [cancelled]' : '');
    $out = [];
    foreach ($X as $xi => $e) {
        $r = ['res' => '', 'iss' => [], 'sw' => null, 'note' => [], 'dup' => ''];
        if (isset($res[$xi])) {
            $m = $res[$xi]; $s = $S[$m['si']];
            $swQty = $s['q']; $nos = [$s['no']]; $sts = [$s['st']];
            foreach ($m['extra'] as $xsi) { $swQty += $S[$xsi]['q']; $nos[] = $S[$xsi]['no']; $sts[] = $S[$xsi]['st']; }
            $r['sw'] = ['no' => implode(', ', array_values(array_unique($nos))), 'date' => $s['date'], 'farmer' => $s['client'],
                        'mobile' => $s['mobile'], 'crop' => $s['crop'], 'variety' => $s['variety'], 'g' => $s['g'], 'q' => $swQty,
                        'st' => implode(', ', array_values(array_unique($sts)))];
            if (!$e['xlCancel'] && !array_diff($sts, ['Cancelled'])) $r['iss'][] = 'cancelled';
            if (!$m['shared'] && $e['qn'] !== $swQty) $r['iss'][] = 'qty';
            if (!$m['vok']) $r['iss'][] = 'variety';
            if ($s['g'] !== $e['g']) $r['iss'][] = 'type';
            if ($m['how'] !== 'phone') $r['iss'][] = 'phone';
            if ($m['how'] === 'name') $r['note'][] = 'Matched by name: phone in software is ' . ($s['mobile'] ?: 'blank');
            if ($m['how'] === 'phone1') $r['note'][] = 'Phone differs by one digit: software has ' . $s['mobile'];
            if ($m['extra']) $r['note'][] = 'Split over ' . (count($m['extra']) + 1) . ' software lines';
            if ($m['shared']) $r['note'][] = 'One software line of ' . number_format($s['q']) . ' plants covers this and another Excel line';
            $r['res'] = $r['iss'] ? 'issue' : 'ok';
        } else {
            // the farmer is surely in the software only with the same phone (or one digit off and a similar name)
            $sureL = []; $similar = [];
            foreach ($cand[$xi] as $si => $how) {
                if ($sure($e, $how, $S[$si])) $sureL[$S[$si]['no']][] = $si;
                else $similar[$S[$si]['no']] = $S[$si]['client'] . ($S[$si]['mobile'] !== '' ? ' ' . $S[$si]['mobile'] : '');
            }
            if ($sureL) {
                $txt = [];
                foreach ($sureL as $no => $idx) {
                    $txt[] = $no . ' (' . $S[$idx[0]]['date'] . '): ' . implode(', ', array_unique(array_map(fn($si) => $lineTxt($S[$si]), $idx)));
                }
                $r['res'] = 'crop';
                $r['sw'] = ['no' => implode(', ', array_keys($sureL))];
                $r['note'][] = 'Farmer\'s software orders near this date: ' . implode(' | ', $txt);
            } else {
                $r['res'] = 'missing';
                if (!$e['ph']) $r['note'][] = 'No phone number in the Excel';
                $any = [];
                foreach ($e['ph'] as $p) foreach ($byPhone[$p] ?? [] as $si) $any[$S[$si]['no']] = $S[$si]['date'];
                if ($any) $r['note'][] = 'Same phone has software orders on other dates: ' . implode(', ', array_map(fn($no, $d) => "$no ($d)", array_keys($any), $any));
                if ($similar) $r['note'][] = 'Similar name in software (other phone, other plants): ' . implode(', ', array_map(fn($no, $c) => "$no $c", array_keys($similar), $similar));
            }
            if (!$e['crops']) $r['note'][] = 'Crop name "' . $e['crop'] . '" is not known';
        }
        if ($e['xlCancel']) $r['res'] = 'xlcancel';
        $out[$xi] = $r;
    }

    // Lines not found that have a twin in the Excel (same farmer, crop, variety, plants, within 10 days): maybe typed twice
    $groups = [];
    foreach ($X as $xi => $e) $groups[strtoupper($e['crop']) . '|' . eoc_nvar($e['variety']) . '|' . $e['qn']][] = $xi;
    foreach ($out as $xi => &$r) {
        if ($r['res'] !== 'missing' && $r['res'] !== 'crop') continue;
        $e = $X[$xi];
        foreach ($groups[strtoupper($e['crop']) . '|' . eoc_nvar($e['variety']) . '|' . $e['qn']] as $xj) {
            $f = $X[$xj];
            if ($xj === $xi || abs($f['day'] - $e['day']) > 10) continue;
            if (!array_intersect($e['ph'], $f['ph']) && !eoc_name_like($e['nname'], $f['nname'])) continue;
            $r['dup'] = 'Same plants again in the Excel: bill ' . ($f['bill_no'] ?: '-') . ', ' . $f['booking_date'] . ' (' . $f['sheet_name'] . ' row ' . $f['sheet_row'] . '). Maybe typed twice in the Excel.';
            break;
        }
    }
    unset($r);
    return $out;
}
