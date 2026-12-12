<?php
/**
 * Bed Data Check - finds tray records in polyhouse beds that are probably wrong.
 * Read only: nothing here changes data.
 *
 *   old       : tray still recorded in a bed although its dispatch date passed N days ago
 *   unverified: tray in status Polyhouse, bed verification not done 2+ days after it arrived
 *   overfull  : bed with more trays recorded than it can hold
 *   other     : tray in a bed status with no bed, a bed name that is not in the polyhouse, or a blank status
 */

/** Statuses of a tray that still sits in a bed. ('' = blank status, a broken record.) */
const BDC_IN_BED = "'Polyhouse','Ready for Grafting','Readytosale','Hardening','Healing','Clip Stick Removal','Allocated','Loading','Move for Opensale','OpenStock','reverify','Bed Shifting',''";

function bdc_rows(mysqli $db, string $sql, string $types = '', array $params = []): array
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

/** Polyhouses with their beds: [polyhouseid => [name, structure, beds => [bedname => [cap, cap_by_type]]]] */
function bdc_polyhouses(mysqli $db, int $pid): array
{
    $out = [];
    foreach (bdc_rows($db, "SELECT polyhouseid, polyhousename, structure_type, beddetails FROM krf_polyhouse_master WHERE projectid = ? ORDER BY polyhouseid", 's', [(string)$pid]) as $p) {
        $beds = [];
        $json = json_decode((string)$p['beddetails'], true);
        if (is_array($json)) {
            foreach ($json as $b) {
                if (!is_array($b)) continue;
                $name = $b['bedno'] ?? $b['bed_no'] ?? $b['bedname'] ?? null;
                if ($name === null || $name === '') continue;
                $layers = max(1, (int)($b['layercount'] ?? 1));
                $byType = [];
                $tc = $b['traycapacity'] ?? 0;
                if (is_array($tc)) {
                    foreach ($tc as $t) {
                        if (is_array($t) && (int)($t['capacity'] ?? 0) > 0) $byType[(string)($t['tray_name'] ?? '')] = (int)$t['capacity'] * $layers;
                    }
                } elseif ((int)$tc > 0) {
                    $byType[''] = (int)$tc * $layers;
                }
                $beds[(string)$name] = ['cap' => $byType ? max($byType) : 0, 'by_type' => $byType];
            }
        }
        $out[(int)$p['polyhouseid']] = ['name' => (string)$p['polyhousename'], 'structure' => (string)$p['structure_type'], 'beds' => $beds];
    }
    return $out;
}

function bdc_ph_filter(int $ph, string $alias = ''): string
{
    return $ph > 0 ? " AND {$alias}polyhouseid = " . (int)$ph : '';
}

/** 1. Trays still in a bed long after their dispatch date. */
function bdc_old(mysqli $db, int $pid, int $ph, int $days): array
{
    return bdc_rows($db,
        "SELECT polyhouseid, IFNULL(bed_no,'') AS bed_no, stockorder_no, IFNULL(productname,'') AS productname, status,
                COUNT(*) AS trays, MIN(sowingdate_internal) AS sown, MAX(dispatchdate_internal) AS due,
                DATEDIFF(CURDATE(), MAX(dispatchdate_internal)) AS days_late,
                SUM(bed_verify IS NOT NULL AND bed_verify <> '') AS verified, MAX(bed_verifyat) AS last_verify, MAX(updated_at) AS last_update
         FROM krf_polyhouse_plant_details
         WHERE projectid = ? AND (tedit IS NULL OR tedit = '') AND status IN (" . BDC_IN_BED . ")
           AND dispatchdate_internal IS NOT NULL AND dispatchdate_internal < CURDATE() - INTERVAL ? DAY" . bdc_ph_filter($ph) . "
         GROUP BY polyhouseid, bed_no, stockorder_no, productname, status
         ORDER BY days_late DESC, polyhouseid, bed_no",
        'si', [(string)$pid, $days]);
}

/** 2. Arrived in the polyhouse 2+ days ago, bed verification still not done. */
function bdc_unverified(mysqli $db, int $pid, int $ph): array
{
    return bdc_rows($db,
        "SELECT polyhouseid, IFNULL(bed_no,'') AS bed_no, stockorder_no, IFNULL(productname,'') AS productname, status,
                COUNT(*) AS trays, MIN(DATE(created_at)) AS arrived, DATEDIFF(CURDATE(), MIN(DATE(created_at))) AS days_waiting,
                MAX(dispatchdate_internal) AS due
         FROM krf_polyhouse_plant_details
         WHERE projectid = ? AND (tedit IS NULL OR tedit = '') AND status IN ('Polyhouse', 'Ready for Grafting')
           AND (bed_verify IS NULL OR bed_verify = '' OR bed_verify = '0000-00-00 00:00:00')
           AND created_at < CURDATE() - INTERVAL 2 DAY" . bdc_ph_filter($ph) . "
         GROUP BY polyhouseid, bed_no, stockorder_no, productname, status
         ORDER BY days_waiting DESC, polyhouseid, bed_no",
        's', [(string)$pid]);
}

/** 3. Beds holding more trays (on record) than they can. */
function bdc_overfull(mysqli $db, int $pid, int $ph, array $phs): array
{
    $rows = bdc_rows($db,
        "SELECT polyhouseid, bed_no, COUNT(*) AS trays,
                SUM(bed_verify IS NOT NULL AND bed_verify <> '' AND bed_verify <> '0000-00-00 00:00:00') AS verified,
                SUM(dispatchdate_internal < CURDATE() - INTERVAL 15 DAY) AS old_trays,
                GROUP_CONCAT(DISTINCT stockorder_no ORDER BY stockorder_no SEPARATOR ', ') AS orders
         FROM krf_polyhouse_plant_details
         WHERE projectid = ? AND (tedit IS NULL OR tedit = '') AND status IN (" . BDC_IN_BED . ")
           AND IFNULL(bed_no,'') <> ''" . bdc_ph_filter($ph) . "
         GROUP BY polyhouseid, bed_no",
        's', [(string)$pid]);
    $out = [];
    foreach ($rows as $r) {
        $bed = $phs[(int)$r['polyhouseid']]['beds'][$r['bed_no']] ?? null;
        if (!$bed || $bed['cap'] <= 0) continue;          // unknown beds are listed under "other"
        $over = (int)$r['trays'] - $bed['cap'];
        if ($over <= 0) continue;
        $r['capacity'] = $bed['cap'];
        $r['over'] = $over;
        $r['unverified'] = (int)$r['trays'] - (int)$r['verified'];
        $out[] = $r;
    }
    usort($out, function ($a, $b) { return $b['over'] <=> $a['over']; });
    return $out;
}

/** 4. No bed, a bed that does not exist in that polyhouse, or a blank status. */
function bdc_other(mysqli $db, int $pid, int $ph, array $phs): array
{
    $rows = bdc_rows($db,
        "SELECT polyhouseid, IFNULL(bed_no,'') AS bed_no, stockorder_no, IFNULL(productname,'') AS productname, status,
                COUNT(*) AS trays, MAX(dispatchdate_internal) AS due, MAX(updated_at) AS last_update
         FROM krf_polyhouse_plant_details
         WHERE projectid = ? AND (tedit IS NULL OR tedit = '') AND status IN (" . BDC_IN_BED . ")" . bdc_ph_filter($ph) . "
         GROUP BY polyhouseid, bed_no, stockorder_no, productname, status",
        's', [(string)$pid]);
    $out = [];
    foreach ($rows as $r) {
        $p = $phs[(int)$r['polyhouseid']] ?? null;
        $problem = '';
        if ($r['status'] === '') $problem = 'Blank status';
        elseif (!$p) $problem = 'Polyhouse not found';
        elseif ($r['bed_no'] === '') $problem = 'No bed';
        elseif ($p['beds'] && !isset($p['beds'][$r['bed_no']])) $problem = 'Bed not in this polyhouse';
        if ($problem === '') continue;
        $r['problem'] = $problem;
        $out[] = $r;
    }
    usort($out, function ($a, $b) { return strcmp($a['problem'], $b['problem']) ?: ($b['trays'] <=> $a['trays']); });
    return $out;
}

/** Tray codes behind one row, for the physical check. */
function bdc_codes(mysqli $db, int $pid, string $check, array $f, int $days): array
{
    $where = "projectid = ? AND (tedit IS NULL OR tedit = '') AND polyhouseid = ?";
    $types = 'si';
    $params = [(string)$pid, (int)($f['polyhouseid'] ?? 0)];
    if (array_key_exists('bed_no', $f)) {
        if ((string)$f['bed_no'] === '') $where .= " AND IFNULL(bed_no,'') = ''";
        else { $where .= ' AND bed_no = ?'; $types .= 's'; $params[] = (string)$f['bed_no']; }
    }
    if (array_key_exists('stockorder_no', $f)) { $where .= ' AND stockorder_no = ?'; $types .= 's'; $params[] = (string)$f['stockorder_no']; }
    if (array_key_exists('status', $f)) { $where .= ' AND status = ?'; $types .= 's'; $params[] = (string)$f['status']; }
    else $where .= ' AND status IN (' . BDC_IN_BED . ')';
    if ($check === 'old') { $where .= ' AND dispatchdate_internal < CURDATE() - INTERVAL ? DAY'; $types .= 'i'; $params[] = $days; }
    if ($check === 'unverified') $where .= " AND (bed_verify IS NULL OR bed_verify = '' OR bed_verify = '0000-00-00 00:00:00') AND created_at < CURDATE() - INTERVAL 2 DAY";

    return bdc_rows($db,
        "SELECT barcode, stockorder_no, status, bed_no, dispatchdate_internal AS due, bed_verifyat, bed_verifyby
         FROM krf_polyhouse_plant_details WHERE $where ORDER BY stockorder_no, barcode LIMIT 3000",
        $types, $params);
}
