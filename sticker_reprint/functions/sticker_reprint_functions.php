<?php
/**
 * Missing Sticker Reprint - shared functions.
 *
 * One sowing tray = one row in krf_polyhouse_sowingplant_details with a unique QR code. When the tray reaches the
 * polyhouse it gets a row in krf_polyhouse_plant_details with the same code. For a production order that already
 * has polyhouse rows, every sowing tray whose code has NO polyhouse row (same order + same code) is missing: its
 * sticker was probably lost, so it was never scanned in. The check is code by code, not by count, because a
 * count can hide gaps (e.g. "UnConfirmSowing" trays that were still scanned into the polyhouse).
 * This page lists those codes lot-wise and reprints the chosen ones with the same label as the first print.
 */

/** Sowing trays that count (UnConfirmSowing, Removed and Dead do not). */
const SR_LOT_STATUSES = "'Sowing','Germination','Polyhouse','Tray Received At Germination','Tray Allocated To Polyhouse'";

const SR_NOT_EDITED = "(tedit IS NULL OR tedit = '')";

function sr_rows(mysqli $db, string $sql, string $types = '', array $params = []): array
{
    $stmt = $db->prepare($sql);
    if (!$stmt) throw new RuntimeException('Query could not be prepared: ' . $db->error);
    try {
        if ($types !== '') $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) throw new RuntimeException('Query failed: ' . $stmt->error);
        $res = $stmt->get_result();
        return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    } finally {
        $stmt->close();
    }
}

function sr_log_table_ready(mysqli $db): bool
{
    static $ready = null;
    if ($ready === null) {
        $r = $db->query("SHOW TABLES LIKE 'krf_qr_reprint_log'");
        $ready = $r && $r->num_rows > 0;
    }
    return $ready;
}

/**
 * Production orders that have polyhouse rows AND at least one sowing tray whose code is not in the polyhouse.
 * The codes are TEXT columns (no usable index for a join), so both lists are read once and compared in PHP
 * (about 1-2 s and 25 MB for the whole table, much faster than the same join in SQL).
 */
function sr_orders(mysqli $db, int $pid): array
{
    $p = $db->real_escape_string((string)$pid);
    $poly = [];
    $polyCodes = [];   // order => distinct codes in polyhouse
    $r = $db->query("SELECT stockorder_no, barcode FROM krf_polyhouse_plant_details
                     WHERE projectid = '$p' AND " . SR_NOT_EDITED . " AND IFNULL(barcode,'') <> '' AND IFNULL(stockorder_no,'') <> ''",
                    MYSQLI_USE_RESULT);
    if (!$r) throw new RuntimeException('Polyhouse trays could not be read: ' . $db->error);
    while ($x = $r->fetch_row()) {
        $k = $x[0] . "\t" . $x[1];
        if (!isset($poly[$k])) {
            $poly[$k] = true;
            $polyCodes[$x[0]] = ($polyCodes[$x[0]] ?? 0) + 1;
        }
    }
    $r->free();

    $out = [];
    $r = $db->query("SELECT stockorder_no, barcode FROM krf_polyhouse_sowingplant_details
                     WHERE projectid = '$p' AND " . SR_NOT_EDITED . " AND IFNULL(barcode,'') <> ''
                       AND status IN (" . SR_LOT_STATUSES . ")",
                    MYSQLI_USE_RESULT);
    if (!$r) throw new RuntimeException('Sowing trays could not be read: ' . $db->error);
    while ($x = $r->fetch_row()) {
        $so = $x[0];
        if (!isset($polyCodes[$so])) continue;              // no polyhouse data for this order yet
        if (!isset($out[$so])) $out[$so] = ['so' => $so, 'sowing' => 0, 'in_poly' => 0, 'missing' => 0];
        $out[$so]['sowing']++;
        if (isset($poly[$so . "\t" . $x[1]])) $out[$so]['in_poly']++;
        else $out[$so]['missing']++;
    }
    $r->free();
    unset($poly);

    $out = array_filter($out, function ($o) { return $o['missing'] > 0; });

    // Seed names and sowing dates of the listed orders (for the filters).
    if ($out) {
        $keys = array_keys($out);
        $ph = implode(',', array_fill(0, count($keys), '?'));
        $seedIds = [];
        $info = sr_rows($db,
            "SELECT stockorder_no, MIN(sowingdate_internal) AS sow_from, MAX(sowingdate_internal) AS sow_to,
                    GROUP_CONCAT(DISTINCT seedid) AS seeds
             FROM krf_polyhouse_sowingplant_details
             WHERE projectid = ? AND stockorder_no IN ($ph) AND status IN (" . SR_LOT_STATUSES . ") AND " . SR_NOT_EDITED . "
             GROUP BY stockorder_no",
            str_repeat('s', count($keys) + 1), array_merge([(string)$pid], $keys));
        foreach ($info as $i) foreach (explode(',', (string)$i['seeds']) as $sid) if ($sid !== '') $seedIds[$sid] = true;
        $names = [];
        if ($seedIds) {
            $ids = array_map('strval', array_keys($seedIds));
            $ph2 = implode(',', array_fill(0, count($ids), '?'));
            foreach (sr_rows($db, "SELECT SeedID, SeedName FROM seed_master WHERE ProjectId = ? AND SeedID IN ($ph2)",
                str_repeat('s', count($ids) + 1), array_merge([(string)$pid], $ids)) as $s) {
                $names[(string)$s['SeedID']] = (string)$s['SeedName'];
            }
        }
        foreach ($info as $i) {
            $so = (string)$i['stockorder_no'];
            if (!isset($out[$so])) continue;
            $seed = [];
            foreach (explode(',', (string)$i['seeds']) as $sid) if ($sid !== '') $seed[] = $names[$sid] ?? $sid;
            $out[$so]['seed'] = implode(', ', array_unique($seed));
            $out[$so]['sow_from'] = (string)$i['sow_from'];
            $out[$so]['sow_to'] = (string)$i['sow_to'];
        }
    }

    $out = array_values($out);
    usort($out, function ($a, $b) { return strnatcmp($b['so'], $a['so']); });
    return $out;
}

/** The text typed may be a production order or a tray code: return the production order. */
function sr_resolve_order(mysqli $db, int $pid, string $q): string
{
    $q = trim($q);
    if ($q === '') return '';
    $hit = sr_rows($db, "SELECT stockorder_no FROM krf_polyhouse_sowingplant_details WHERE projectid = ? AND stockorder_no = ? LIMIT 1", 'ss', [(string)$pid, $q]);
    if ($hit) return $hit[0]['stockorder_no'];
    $hit = sr_rows($db, "SELECT stockorder_no FROM krf_polyhouse_sowingplant_details WHERE projectid = ? AND barcode = ? AND " . SR_NOT_EDITED . " LIMIT 1", 'ss', [(string)$pid, $q]);
    if ($hit) return $hit[0]['stockorder_no'];
    $hit = sr_rows($db, "SELECT stockorder_no FROM krf_polyhouse_plant_details WHERE projectid = ? AND barcode = ? AND " . SR_NOT_EDITED . " LIMIT 1", 'ss', [(string)$pid, $q]);
    return $hit ? (string)$hit[0]['stockorder_no'] : '';
}

/** Where a scanned code is now in the polyhouse (for the "double sticker" message), or null. */
function sr_code_info(mysqli $db, int $pid, string $barcode): ?array
{
    $r = sr_rows($db,
        "SELECT p.status, p.bed_no, m.polyhousename
         FROM krf_polyhouse_plant_details p LEFT JOIN krf_polyhouse_master m ON m.polyhouseid = p.polyhouseid
         WHERE p.projectid = ? AND p.barcode = ? AND (p.tedit IS NULL OR p.tedit = '') ORDER BY p.polyhouseplantid DESC LIMIT 1",
        'ss', [(string)$pid, $barcode]);
    if (!$r) return null;
    return [
        'status' => (string)$r[0]['status'],
        'where' => trim(($r[0]['polyhousename'] ?? '') . ' ' . ($r[0]['bed_no'] ?? '')),
    ];
}

function sr_lot_key(string $roottype, string $batch, string $lotno): string
{
    return $roottype . '|' . $batch . '|' . $lotno;
}

function sr_row_lot_key(array $r): string
{
    $batch = (string)($r['sowingbatchno'] !== null && $r['sowingbatchno'] !== '' ? $r['sowingbatchno'] : $r['lotno']);
    return sr_lot_key((string)$r['roottype'], $batch, (string)$r['lotno']);
}

/** Sowing trays of one order that count (one row per tray, unique code). */
function sr_sowing_trays(mysqli $db, int $pid, string $so): array
{
    return sr_rows($db,
        "SELECT barcode, roottype, sowingbatchno, lotno, traycavity, seedid, sowingdate_internal, dispatchdate_internal, status
         FROM krf_polyhouse_sowingplant_details
         WHERE projectid = ? AND stockorder_no = ? AND status IN (" . SR_LOT_STATUSES . ") AND " . SR_NOT_EDITED . "
         ORDER BY stockorder_no, lotno, tray_position, bed_no, row_no, column_no",
        'ss', [(string)$pid, $so]);
}

/**
 * Lots of an order exactly the way the sowing page's "Print QR" groups them
 * (getTrayGroupedData: roottype, sowing batch or seed lot, seed lot), with the label data of the first tray.
 */
function sr_lots(mysqli $db, int $pid, array $trays): array
{
    $seedNames = [];
    $lots = [];
    foreach ($trays as $r) {
        $key = sr_row_lot_key($r);
        if (!isset($lots[$key])) {
            $sid = (string)$r['seedid'];
            if (!array_key_exists($sid, $seedNames)) {
                $s = sr_rows($db, "SELECT SeedName FROM seed_master WHERE LCASE(Status) = 'active' AND ProjectId = ? AND SeedID = ? LIMIT 1", 'ss', [(string)$pid, $sid]);
                $seedNames[$sid] = $s ? (string)$s[0]['SeedName'] : '';
            }
            $lots[$key] = [
                'key' => $key,
                'roottype' => (string)$r['roottype'],
                'batch' => (string)($r['sowingbatchno'] !== null && $r['sowingbatchno'] !== '' ? $r['sowingbatchno'] : $r['lotno']),
                'lotno' => (string)$r['lotno'],
                'seedname' => $seedNames[$sid],
                'traycavity' => (string)$r['traycavity'],
                'sowingdate_internal' => (string)$r['sowingdate_internal'],
                'dispatchdate_internal' => (string)$r['dispatchdate_internal'],
                'tray_count' => 0,      // trays in the lot (the "(count X cavity)" on the sticker)
                'missing' => 0,
            ];
        }
        $lots[$key]['tray_count']++;
    }
    return $lots;
}

/** Distinct codes of one order that are in the polyhouse (any status). */
function sr_poly_codes(mysqli $db, int $pid, string $so): array
{
    $set = [];
    foreach (sr_rows($db,
        "SELECT DISTINCT barcode FROM krf_polyhouse_plant_details
         WHERE projectid = ? AND stockorder_no = ? AND " . SR_NOT_EDITED . " AND IFNULL(barcode,'') <> ''",
        'ss', [(string)$pid, $so]) as $r) {
        $set[(string)$r['barcode']] = true;
    }
    return $set;
}

/** Everything the page needs for one production order. */
function sr_order_detail(mysqli $db, int $pid, string $so): array
{
    $trays = sr_sowing_trays($db, $pid, $so);
    $lots = sr_lots($db, $pid, $trays);
    $poly = sr_poly_codes($db, $pid, $so);

    $log = [];
    if (sr_log_table_ready($db)) {
        foreach (sr_rows($db,
            "SELECT barcode, COUNT(*) AS times, MAX(printed_at) AS last_at,
                    SUBSTRING_INDEX(GROUP_CONCAT(printed_by ORDER BY printed_at DESC SEPARATOR '\n'), '\n', 1) AS last_by
             FROM krf_qr_reprint_log WHERE projectid = ? AND stockorder_no = ? GROUP BY barcode",
            'ss', [(string)$pid, $so]) as $l) {
            $log[$l['barcode']] = ['times' => (int)$l['times'], 'last_at' => $l['last_at'], 'last_by' => $l['last_by']];
        }
    }

    $codes = [];
    $sowingCount = 0;
    foreach ($trays as $t) {
        $bc = (string)$t['barcode'];
        if ($bc === '') continue;
        $sowingCount++;
        if (!$poly || isset($poly[$bc])) continue;   // no polyhouse data yet: nothing counts as missing
        $key = sr_row_lot_key($t);
        $lots[$key]['missing']++;
        $codes[] = [
            'barcode' => $bc,
            'lot' => $key,
            'status' => (string)$t['status'],   // where the sowing table says the tray is
            'log' => $log[$bc] ?? null,
        ];
    }
    usort($codes, function ($a, $b) {
        return strcmp($a['lot'], $b['lot']) ?: strnatcmp($a['barcode'], $b['barcode']);
    });

    $lots = array_values(array_filter($lots, function ($l) { return $l['missing'] > 0; }));
    usort($lots, function ($a, $b) { return strnatcmp($a['batch'], $b['batch']); });

    return [
        'so' => $so,
        'sowing_trays' => $sowingCount,
        'in_poly' => $poly ? $sowingCount - count($codes) : 0,
        'has_poly' => count($poly) > 0,
        'lots' => $lots,
        'codes' => $codes,
        'log_ready' => sr_log_table_ready($db),
    ];
}

/**
 * Re-checks the chosen codes on the server: each must belong to the order and still be missing in the polyhouse.
 * Returns [rows, bad] where rows carry the sowing status and lot for the log.
 */
function sr_check_codes(mysqli $db, int $pid, string $so, array $barcodes): array
{
    $trays = sr_sowing_trays($db, $pid, $so);
    $lots = sr_lots($db, $pid, $trays);
    $poly = sr_poly_codes($db, $pid, $so);
    $missing = [];
    foreach ($trays as $t) {
        $bc = (string)$t['barcode'];
        if ($bc !== '' && $poly && !isset($poly[$bc])) $missing[$bc] = $t;
    }

    $rows = [];
    $bad = [];
    foreach (array_unique($barcodes) as $bc) {
        $bc = trim((string)$bc);
        if ($bc === '') continue;
        if (!isset($missing[$bc])) { $bad[] = $bc; continue; }
        $t = $missing[$bc];
        $rows[] = ['barcode' => $bc, 'status' => (string)$t['status'], 'lot' => $lots[sr_row_lot_key($t)]];
    }
    return [$rows, $bad];
}

/** Same label text as krf-orderandsales/qrcode_print_sowingtray.php. */
function sr_seed_label(string $name): string
{
    if (preg_match('/non[\s_-]?grafted/i', $name)) return preg_replace('/non[\s_-]?grafted/i', 'NGR', $name);
    if (preg_match('/grafted/i', $name)) return preg_replace('/grafted/i', 'GR', $name);
    return $name;
}

function sr_label(string $so, array $lot, string $barcode): array
{
    $seed = sr_seed_label($lot['seedname']) . '(' . $lot['tray_count'] . 'X' . $lot['traycavity'] . ')';
    $sw = date('d-M', strtotime($lot['sowingdate_internal']));
    $dl = date('d-M', strtotime($lot['dispatchdate_internal']));
    $date = ($sw === $dl) ? $sw : $sw . '/' . $dl;
    return [
        'qr' => substr($barcode, 0, 19),
        'title' => substr($so, 0, 8) . '(' . substr($barcode, -8) . ')',
        'name' => substr($seed, 0, 19),
        'qty' => substr($lot['lotno'], 0, 19),
        'pod' => substr($date, 0, 19),
    ];
}

/** Same TSPL as krf-orderandsales/qrcode_print_sowingtray.php (2 labels per row, 78.6 x 12 mm). */
function sr_tspl(array $labels): string
{
    $t = ['SIZE 78.6 mm, 12 mm', 'GAP 3 mm, 0', 'DENSITY 10', 'SPEED 2', 'DIRECTION 1', 'SET TEAR ON', 'REFERENCE 0, 10'];
    $n = count($labels);
    foreach (array_values($labels) as $i => $l) {
        $col = $i % 2;
        if ($col === 0) $t[] = 'CLS';
        $x = $col * 304;
        $clean = function ($s) { return str_replace('"', "'", (string)$s); };
        $t[] = 'QRCODE ' . ($x + 30) . ',20,L,3,A,0,M2,"' . $clean($l['qr']) . '"';
        $tx = $x + 112;
        $t[] = 'TEXT ' . $tx . ',20,"1",0,1,1,"' . $clean(substr($l['title'], 0, 24)) . '"';
        $t[] = 'TEXT ' . $tx . ',38,"1",0,1,1,"' . $clean(substr($l['name'], 0, 22)) . '"';
        $t[] = 'TEXT ' . $tx . ',56,"1",0,1,1,"Lt.' . $clean($l['qty']) . '"';
        $t[] = 'TEXT ' . $tx . ',74,"1",0,1,1,"Dt.' . $clean($l['pod']) . '"';
        if ($col === 1 || $i === $n - 1) $t[] = 'PRINT 1,1';
    }
    return implode("\n", $t) . "\n";
}
