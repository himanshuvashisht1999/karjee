<?php
/**
 * Missing Sticker Reprint - shared functions.
 *
 * A tray whose sticker got lost / printed twice is kept aside. Its real code is one of the codes of the
 * same production order that were printed but never scanned at the next step:
 *   stage 'germ' : sowing tray still in status 'Sowing' (not yet scanned out of sowing / into germination)
 *   stage 'bed'  : polyhouse tray in status 'Polyhouse' whose bed verification is still not done
 * This page lists those codes lot-wise and reprints the chosen ones with the same label as the first print.
 */

const SR_LOT_STATUSES = "'Sowing','Germination','Polyhouse','Tray Received At Germination','Tray Allocated To Polyhouse'";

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

/** Production orders that have at least one printed but unscanned code. */
function sr_orders(mysqli $db, int $pid): array
{
    $sql = "SELECT so, SUM(germ) AS germ, SUM(bed) AS bed FROM (
                SELECT stockorder_no AS so, COUNT(*) AS germ, 0 AS bed
                FROM krf_polyhouse_sowingplant_details
                WHERE projectid = ? AND status = 'Sowing' AND (tedit IS NULL OR tedit = '') AND IFNULL(barcode,'') <> ''
                GROUP BY stockorder_no
                UNION ALL
                SELECT stockorder_no, 0, COUNT(*)
                FROM krf_polyhouse_plant_details
                WHERE projectid = ? AND status = 'Polyhouse' AND (tedit IS NULL OR tedit = '')
                  AND (bed_verify IS NULL OR bed_verify = '' OR bed_verify = '0000-00-00 00:00:00') AND IFNULL(barcode,'') <> ''
                GROUP BY stockorder_no
            ) t WHERE IFNULL(so,'') <> '' GROUP BY so ORDER BY so DESC";
    $out = [];
    foreach (sr_rows($db, $sql, 'ss', [(string)$pid, (string)$pid]) as $r) {
        $out[] = ['so' => $r['so'], 'germ' => (int)$r['germ'], 'bed' => (int)$r['bed']];
    }
    return $out;
}

/** The text typed may be a production order or a tray code: return the production order. */
function sr_resolve_order(mysqli $db, int $pid, string $q): string
{
    $q = trim($q);
    if ($q === '') return '';
    $hit = sr_rows($db, "SELECT stockorder_no FROM krf_polyhouse_sowingplant_details WHERE projectid = ? AND stockorder_no = ? LIMIT 1", 'ss', [(string)$pid, $q]);
    if ($hit) return $hit[0]['stockorder_no'];
    $hit = sr_rows($db, "SELECT stockorder_no FROM krf_polyhouse_sowingplant_details WHERE projectid = ? AND barcode = ? AND (tedit IS NULL OR tedit = '') LIMIT 1", 'ss', [(string)$pid, $q]);
    if ($hit) return $hit[0]['stockorder_no'];
    $hit = sr_rows($db, "SELECT stockorder_no FROM krf_polyhouse_plant_details WHERE projectid = ? AND barcode = ? AND (tedit IS NULL OR tedit = '') LIMIT 1", 'ss', [(string)$pid, $q]);
    return $hit ? (string)$hit[0]['stockorder_no'] : '';
}

/** Where an already-scanned code is now (for the "double sticker" message). */
function sr_code_info(mysqli $db, int $pid, string $barcode): ?array
{
    $r = sr_rows($db,
        "SELECT p.status, p.bed_no, p.bed_verifyat, p.bed_verifyby, m.polyhousename
         FROM krf_polyhouse_plant_details p LEFT JOIN krf_polyhouse_master m ON m.polyhouseid = p.polyhouseid
         WHERE p.projectid = ? AND p.barcode = ? AND (p.tedit IS NULL OR p.tedit = '') ORDER BY p.polyhouseplantid DESC LIMIT 1",
        'ss', [(string)$pid, $barcode]);
    if ($r) {
        return [
            'status' => (string)$r[0]['status'],
            'where' => trim(($r[0]['polyhousename'] ?? '') . ' ' . ($r[0]['bed_no'] ?? '')),
            'verified_at' => (string)($r[0]['bed_verifyat'] ?? ''),
            'verified_by' => (string)($r[0]['bed_verifyby'] ?? ''),
        ];
    }
    $r = sr_rows($db, "SELECT status FROM krf_polyhouse_sowingplant_details WHERE projectid = ? AND barcode = ? AND (tedit IS NULL OR tedit = '') LIMIT 1", 'ss', [(string)$pid, $barcode]);
    return $r ? ['status' => (string)$r[0]['status'], 'where' => '', 'verified_at' => '', 'verified_by' => ''] : null;
}

function sr_lot_key(string $roottype, string $batch, string $lotno): string
{
    return $roottype . '|' . $batch . '|' . $lotno;
}

/**
 * Lots of an order exactly the way the sowing page's "Print QR" groups them
 * (getTrayGroupedData: roottype, sowing batch or seed lot, seed lot), with the label data of the first tray.
 */
function sr_lots(mysqli $db, int $pid, string $so): array
{
    $rows = sr_rows($db,
        "SELECT roottype, sowingbatchno, lotno, traycavity, seedid, sowingdate_internal, dispatchdate_internal, status
         FROM krf_polyhouse_sowingplant_details
         WHERE projectid = ? AND stockorder_no = ? AND status IN (" . SR_LOT_STATUSES . ") AND (tedit IS NULL OR tedit = '')
         ORDER BY stockorder_no, lotno, tray_position, bed_no, row_no, column_no",
        'ss', [(string)$pid, $so]);

    $seedNames = [];
    $lots = [];
    foreach ($rows as $r) {
        $batch = (string)($r['sowingbatchno'] !== null && $r['sowingbatchno'] !== '' ? $r['sowingbatchno'] : $r['lotno']);
        $key = sr_lot_key((string)$r['roottype'], $batch, (string)$r['lotno']);
        if (!isset($lots[$key])) {
            $sid = (string)$r['seedid'];
            if (!array_key_exists($sid, $seedNames)) {
                $s = sr_rows($db, "SELECT SeedName FROM seed_master WHERE LCASE(Status) = 'active' AND ProjectId = ? AND SeedID = ? LIMIT 1", 'ss', [(string)$pid, $sid]);
                $seedNames[$sid] = $s ? (string)$s[0]['SeedName'] : '';
            }
            $lots[$key] = [
                'key' => $key,
                'roottype' => (string)$r['roottype'],
                'batch' => $batch,
                'lotno' => (string)$r['lotno'],
                'seedname' => $seedNames[$sid],
                'traycavity' => (string)$r['traycavity'],
                'sowingdate_internal' => (string)$r['sowingdate_internal'],
                'dispatchdate_internal' => (string)$r['dispatchdate_internal'],
                'tray_count' => 0,      // trays in the lot (the "(count X cavity)" on the sticker)
                'germ_pending' => 0,
                'bed_total' => 0,
                'bed_pending' => 0,
            ];
        }
        $lots[$key]['tray_count']++;
        if ($r['status'] === 'Sowing') $lots[$key]['germ_pending']++;
    }
    return $lots;
}

/** Everything the page needs for one production order. */
function sr_order_detail(mysqli $db, int $pid, string $so): array
{
    $lots = sr_lots($db, $pid, $so);

    // Stage 1: printed, still in sowing (not scanned to the next step)
    $germ = sr_rows($db,
        "SELECT barcode, roottype, sowingbatchno, lotno, created_at
         FROM krf_polyhouse_sowingplant_details
         WHERE projectid = ? AND stockorder_no = ? AND status = 'Sowing' AND (tedit IS NULL OR tedit = '') AND IFNULL(barcode,'') <> ''",
        'ss', [(string)$pid, $so]);

    // Stage 2: in the polyhouse, bed verification not done
    $poly = sr_rows($db,
        "SELECT p.barcode, p.roottype, p.sowingbatchno, p.batchno, p.lotno, p.bed_no, p.bed_verify, m.polyhousename
         FROM krf_polyhouse_plant_details p
         LEFT JOIN krf_polyhouse_master m ON m.polyhouseid = p.polyhouseid
         WHERE p.projectid = ? AND p.stockorder_no = ? AND p.status = 'Polyhouse' AND (p.tedit IS NULL OR p.tedit = '')
           AND IFNULL(p.barcode,'') <> ''",
        'ss', [(string)$pid, $so]);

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
    foreach ($germ as $g) {
        $batch = (string)($g['sowingbatchno'] !== null && $g['sowingbatchno'] !== '' ? $g['sowingbatchno'] : $g['lotno']);
        $codes[] = [
            'barcode' => (string)$g['barcode'],
            'stage' => 'germ',
            'lot' => sr_lot_key((string)$g['roottype'], $batch, (string)$g['lotno']),
            'where' => 'Sowing',
            'log' => $log[$g['barcode']] ?? null,
        ];
    }
    foreach ($poly as $p) {
        $batch = (string)($p['sowingbatchno'] ?: ($p['batchno'] ?: $p['lotno']));
        $key = sr_lot_key((string)$p['roottype'], $batch, (string)$p['lotno']);
        if (isset($lots[$key])) $lots[$key]['bed_total']++;
        $verified = !($p['bed_verify'] === null || $p['bed_verify'] === '' || $p['bed_verify'] === '0000-00-00 00:00:00');
        if ($verified) continue;
        if (isset($lots[$key])) $lots[$key]['bed_pending']++;
        $codes[] = [
            'barcode' => (string)$p['barcode'],
            'stage' => 'bed',
            'lot' => $key,
            'where' => trim(($p['polyhousename'] ?? '') . ' ' . ($p['bed_no'] ?? '')),
            'log' => $log[$p['barcode']] ?? null,
        ];
    }
    usort($codes, function ($a, $b) {
        return strcmp($a['lot'], $b['lot']) ?: strnatcmp($a['barcode'], $b['barcode']);
    });

    $lots = array_values(array_filter($lots, function ($l) {
        return $l['germ_pending'] > 0 || $l['bed_pending'] > 0;
    }));
    usort($lots, function ($a, $b) { return strnatcmp($a['batch'], $b['batch']); });

    return ['so' => $so, 'lots' => $lots, 'codes' => $codes, 'log_ready' => sr_log_table_ready($db)];
}

/**
 * Re-checks the chosen codes on the server: each must belong to the order and still be unscanned.
 * Returns [labels, rows] where rows carry stage and lot for the log.
 */
function sr_check_codes(mysqli $db, int $pid, string $so, array $barcodes): array
{
    $detail = sr_order_detail($db, $pid, $so);
    $lotsByKey = [];
    foreach (sr_lots($db, $pid, $so) as $k => $l) $lotsByKey[$k] = $l;
    $pending = [];
    foreach ($detail['codes'] as $c) $pending[$c['barcode']] = $c;

    $rows = [];
    $bad = [];
    foreach (array_unique($barcodes) as $bc) {
        $bc = trim((string)$bc);
        if ($bc === '') continue;
        if (!isset($pending[$bc]) || !isset($lotsByKey[$pending[$bc]['lot']])) { $bad[] = $bc; continue; }
        $c = $pending[$bc];
        $rows[] = ['barcode' => $bc, 'stage' => $c['stage'], 'lot' => $lotsByKey[$c['lot']]];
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
