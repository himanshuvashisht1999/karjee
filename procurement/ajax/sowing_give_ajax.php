<?php
/**
 * Procurement > Give Seeds for Sowing.
 *
 * list : sowings in a date range (plus earlier ones still not fully given = late), per sowing:
 *        packets needed, already given, left to give; per seed: packets in each store and open purchase orders.
 *        The figures come from the Seed Requirement calculation (functions/demand_functions.php), so both pages agree.
 * give : seeds for the chosen sowings to one person; each sowing can come from several stores. One slip
 *        (proc_issue, purpose Sowing) per store used, one line per sowing, all in one transaction.
 *        Each line keeps its batch (stockorder_no) and sowing line (sowingschedulid), so the sowing shows as given.
 *        Stock is taken out with reference_type PROC_ISSUE, like any other slip.
 */
require_once dirname(__DIR__) . '/includes/ajax_boot.php';
require_once dirname(__DIR__) . '/functions/demand_functions.php';

try {
    switch ($action) {
        case 'list':
            proc_ok(sg_list($krf, $hrm, proc_post('from'), proc_post('to'), proc_post('late', '30')));
        case 'give':
            $r = sg_give($krf, $hrm);
            proc_ok($r, "Slip {$r['slips'][0]['issue_no']} saved: seeds for {$r['lines']} sowing(s) issued to {$r['person']} from {$r['slips'][0]['store']}.");
        default:
            proc_fail('Unknown action.');
    }
} catch (Throwable $e) {
    proc_fail($e->getMessage());
}

/** $late: how far back late (not fully given) sowings are shown: number of days, "all" or "0" (none). */
function sg_list(mysqli $krf, mysqli $hrm, string $from, string $to, string $late = '30'): array
{
    $from = dem_date($from) ?: date('Y-m-d');
    $to = dem_date($to) ?: date('Y-m-d', strtotime('+7 days'));
    if ($to < $from) {
        throw new Exception('"To" date is before "From" date.');
    }
    $today = date('Y-m-d');
    $lateFrom = $late === 'all' ? '0000-00-00' : date('Y-m-d', strtotime($from . ' -' . max(0, (int) $late) . ' days'));
    $lateTotal = 0;
    // All open sowings up to the end date, so earlier ones that are still not given show as late
    $reg = dem_register($krf, '', $to);
    $codes = proc_location_codes($hrm);

    $seeds = [];
    foreach ($reg['seeds'] as $s) {
        $seeds[(int) $s['seed_id']] = [
            'seed_id' => (int) $s['seed_id'], 'name' => $s['name'], 'per_pkt' => (float) $s['per_pkt'],
            'item_ids' => array_values(array_map(function ($i) { return $i['item_id']; },
                array_filter($s['items'], function ($i) { return ($i['status'] ?? 'Active') !== 'Inactive'; }))),
            'stores' => [], 'total_pkt' => 0.0, 'pos' => [],
        ];
    }

    // Packets actually given for each sowing line (old slips without a sowing line fall back to the batch figure)
    $givenBySowing = [];
    foreach (proc_rows($krf,
        "SELECT COALESCE(ii.sowingschedulid, i.sowingschedulid) AS sid, SUM(ii.qty - ii.returned_qty) AS pkt
         FROM proc_issue_items ii JOIN proc_issue i ON i.issue_id = ii.issue_id
         WHERE i.status = 'Posted' AND COALESCE(ii.sowingschedulid, i.sowingschedulid) IS NOT NULL
         GROUP BY COALESCE(ii.sowingschedulid, i.sowingschedulid)") as $g) {
        $givenBySowing[(int) $g['sid']] = max(0, (float) $g['pkt']);
    }

    $lines = [];
    foreach ($reg['lines'] as $l) {
        $s = $seeds[(int) $l['seed_id']] ?? null;
        $per = $s ? $s['per_pkt'] : 0.0;
        $needPkt = $per > 0 ? (int) ceil(round($l['need'], 3) / $per) : null;
        // Given / left are decided in seeds (issued = seeds given for this batch, counted up to what is needed)
        $done = $per > 0 && $l['issued'] >= $l['need'] - 0.5;
        $leftPkt = $needPkt === null ? null : ($done ? 0 : max(1, (int) ceil(round(($l['need'] - $l['issued']) / $per, 3))));
        $givenPkt = $givenBySowing[(int) $l['id']] ?? ($per > 0 ? round($l['issued'] / $per, 2) : 0.0);
        $inRange = $l['due_date'] >= $from && $l['due_date'] <= $to;
        // Earlier than the shown dates and already past its sowing date (an upcoming sowing is never late)
        $lateOld = $l['due_date'] < $from && $l['due_date'] < $today && !$done;
        if ($lateOld) {
            $lateTotal++;   // every late one, also those hidden by the late filter
        }
        // Earlier sowings: shown while still to give (late), and once given (marked Given) inside the late window
        $earlierGiven = $l['due_date'] < $from && $l['due_date'] < $today && $done && $givenPkt > 0;
        if (!$inRange && !(($lateOld || $earlierGiven) && $l['due_date'] >= $lateFrom)) {
            continue;
        }
        $late = $l['due_date'] < $today && !$done;
        $lines[] = [
            'id' => $l['id'], 'due' => $l['due_date'], 'seed_id' => $l['seed_id'], 'seed' => $l['seed_name'],
            'batch' => $l['batch'], 'client' => $l['client'], 'type' => $l['type'], 'order_no' => $l['order_no'],
            'product' => $l['product'], 'root' => $l['root'], 'plants' => $l['plants'],
            'give_at' => $codes[$l['sow_loc_code']] ?? null,   // sowing location from the sowing plan (store list sno)
            'need_seeds' => round($l['need']), 'need_pkt' => $needPkt, 'given_pkt' => $givenPkt, 'left_pkt' => $leftPkt,
            'state' => $needPkt === null ? 'nocount' : ($done ? 'given' : ($givenPkt > 0 || $l['issued'] > 0 ? 'part' : 'none')),
            'late' => $late, 'days_late' => $late ? (int) ((strtotime($today) - strtotime($l['due_date'])) / 86400) : 0,
        ];
    }

    // Stock per store and open orders, for the seeds on this page
    $itemSeed = [];
    foreach ($seeds as $sid => $s) {
        foreach ($s['item_ids'] as $iid) {
            $itemSeed[$iid] = $sid;
        }
    }
    if ($itemSeed) {
        $ids = array_keys($itemSeed);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        foreach (proc_rows($krf, "SELECT seed_id AS item_id, location_id, quantity FROM inventory_stock_location WHERE seed_id IN ($ph) AND quantity > 0",
            str_repeat('i', count($ids)), $ids) as $r) {
            $sid = $itemSeed[(int) $r['item_id']];
            $loc = (int) $r['location_id'];
            $seeds[$sid]['stores'][$loc] = round(($seeds[$sid]['stores'][$loc] ?? 0) + (float) $r['quantity'], 3);
            $seeds[$sid]['total_pkt'] = round($seeds[$sid]['total_pkt'] + (float) $r['quantity'], 3);
        }
        foreach (proc_rows($krf,
            "SELECT i.item_id, p.po_id, p.po_no, p.status, p.expected_date, SUM(GREATEST(i.qty - i.received_qty, 0) * i.conversion_factor) AS pkt
             FROM proc_po_items i JOIN proc_po p ON p.po_id = i.po_id
             WHERE p.status IN ('Approved', 'Partial') AND i.item_id IN ($ph)
             GROUP BY i.item_id, p.po_id HAVING pkt > 0 ORDER BY p.po_date", str_repeat('i', count($ids)), $ids) as $r) {
            $seeds[$itemSeed[(int) $r['item_id']]]['pos'][] = [
                'po_id' => (int) $r['po_id'], 'po_no' => $r['po_no'], 'pkt' => round((float) $r['pkt'], 3), 'due' => $r['expected_date'],
            ];
        }
    }
    $used = array_flip(array_map(function ($l) { return $l['seed_id']; }, $lines));
    $locs = proc_locations($hrm);
    return [
        'from' => $from, 'to' => $to, 'today' => $today, 'late_hidden' => $lateTotal - count(array_filter($lines, function ($l) use ($from) { return $l['due'] < $from && $l['late']; })),
        'lines' => $lines,
        'seeds' => array_values(array_filter($seeds, function ($s) use ($used) { return isset($used[$s['seed_id']]); })),
        'stores' => array_map(function ($id) use ($locs) { return ['id' => $id, 'name' => $locs[$id]]; }, array_keys($locs)),
    ];
}

/**
 * Give seeds for several sowings to one person: ONE slip. Each sowing can be taken from several stores
 * (lines g_sowing[], g_loc[], g_qty[] in packets); every slip line keeps its store (proc_issue_items.location_id).
 * All in one transaction: saved completely, or not at all.
 */
function sg_give(mysqli $krf, mysqli $hrm): array
{
    $date = proc_post('issue_date');
    $empId = (int) proc_post('employee_id', 0);
    $remarks = proc_post('remarks');
    $projectid = (int) proc_post('projectid', 0);
    $user = proc_user();

    if (!dem_date($date)) {
        throw new Exception('Please enter the date.');
    }
    if ($date > date('Y-m-d')) {
        throw new Exception('The date cannot be in the future.');
    }
    $locs = proc_locations($hrm);
    $emp = proc_row($hrm,
        "SELECT EmployeeID, TRIM(CONCAT_WS(' ', FirstName, NULLIF(MiddleName, ''), LastName)) AS name
         FROM hrm_employeesmaster WHERE EmployeeID = ? AND Status = 'Active'", 'i', [$empId]);
    if (!$emp) {
        throw new Exception('Please choose the person who takes the seeds (active staff only).');
    }

    // [store][sowing] => packets; Give at (where the seeds are used) per sowing: g_to[]
    $want = [];
    $giveAt = [];
    foreach ((array) ($_POST['g_sowing'] ?? []) as $k => $sid) {
        $sid = (int) $sid;
        $loc = (int) ($_POST['g_loc'][$k] ?? 0);
        $qty = round((float) ($_POST['g_qty'][$k] ?? 0), 3);
        if ($sid <= 0 || $qty == 0.0) {
            continue;
        }
        if ($qty < 0) {
            throw new Exception('Packets cannot be negative.');
        }
        if (!isset($locs[$loc])) {
            throw new Exception('A line has no store.');
        }
        $to = (int) ($_POST['g_to'][$k] ?? 0);
        if (!isset($locs[$to])) {
            throw new Exception('Please choose the sowing location for every sowing.');
        }
        $giveAt[$sid] = $to;
        $want[$loc][$sid] = ($want[$loc][$sid] ?? 0) + $qty;
    }
    if (!$want) {
        throw new Exception('Enter the packets to issue for at least one sowing.');
    }

    $sowings = [];
    $krf->begin_transaction();
    try {
        $rows = [];
        $taken = [];
        foreach ($want as $locId => $bySowing) {
            foreach ($bySowing as $sid => $qty) {
                $l = proc_row($krf,
                    "SELECT ss.sowingschedulid, ss.stockorder_no, ss.seedid, ss.roottype, DATE(ss.sowing_date) AS due, sm.SeedName
                     FROM krf_polyhouse_sowingschedule ss LEFT JOIN seed_master sm ON sm.SeedID = ss.seedid
                     WHERE ss.sowingschedulid = ?", 'i', [$sid]);
                if (!$l) {
                    throw new Exception("Sowing line #{$sid} not found.");
                }
                // The seed's stock records in this store (usually one); take from the fullest first.
                // Packets already taken from a record by an earlier row of this save are counted.
                $items = proc_rows($krf,
                    "SELECT m.item_id, m.item_name, m.seed_id, m.base_uom, COALESCE(s.quantity, 0) AS here
                     FROM inventory_purchase_item_master m
                     LEFT JOIN inventory_stock_location s ON s.seed_id = m.item_id AND s.location_id = ?
                     WHERE m.seed_id = ? AND (m.status = 'Active' OR m.status IS NULL)
                     ORDER BY here DESC, m.item_id", 'is', [$locId, (string) $l['seedid']]);
                if (!$items) {
                    throw new Exception(trim((string) $l['SeedName']) . ': this seed has no stock record yet.');
                }
                $left = $qty;
                foreach ($items as $n => $it) {
                    $key = $locId . '|' . $it['item_id'];
                    $free = max(0, (float) $it['here'] - ($taken[$key] ?? 0));
                    $take = $n === count($items) - 1 ? $left : min($left, $free);   // the last record takes the rest (stock check reports any shortage)
                    if ($take <= 0) {
                        continue;
                    }
                    $taken[$key] = ($taken[$key] ?? 0) + $take;
                    $rows[] = ['loc' => (int) $locId, 'sow' => $l, 'item' => $it, 'qty' => round($take, 3)];
                    $left = round($left - $take, 3);
                    if ($left <= 0) {
                        break;
                    }
                }
                $sowings[$sid] = true;
            }
        }
        $storeIds = array_keys($want);
        $batches = array_values(array_unique(array_map(function ($r) { return $r['sow']['stockorder_no']; }, $rows)));
        $no = proc_next_doc_no($krf, 'ISS', $date);
        $stmt = proc_exec($krf,
            "INSERT INTO proc_issue (issue_no, projectid, location_id, to_location_id, issue_date, employee_id, employee_name, purpose, stockorder_no,
                    sowingschedulid, status, remarks, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'Sowing', ?, ?, 'Posted', ?, ?, NOW())",
            'siiisississ',
            [$no, $projectid, (int) $storeIds[0], count(array_unique($giveAt)) === 1 ? (int) reset($giveAt) : null,
             $date, $empId, $emp['name'], count($batches) === 1 ? $batches[0] : null,
             count($sowings) === 1 ? (int) $rows[0]['sow']['sowingschedulid'] : null, $remarks, $user]);
        $issueId = (int) $stmt->insert_id;
        $stmt->close();

        $names = [];
        foreach ($rows as $r) {
            $it = $r['item'];
            $sow = $r['sow'];
            proc_exec($krf,
                "INSERT INTO proc_issue_items (issue_id, item_id, location_id, to_location_id, seed_id, item_name, unit_name, qty, remark, stockorder_no, sowingschedulid)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                'iiiisssdssi',
                [$issueId, (int) $it['item_id'], $r['loc'], $giveAt[(int) $sow['sowingschedulid']], $it['seed_id'], trim($it['item_name']), $it['base_uom'], $r['qty'],
                 'Sowing ' . date('d-m-Y', strtotime($sow['due'])), $sow['stockorder_no'], (int) $sow['sowingschedulid']]);
            // Throws "Not enough stock ..." if this store does not have it; then nothing at all is saved
            proc_stock_move($krf, (int) $it['item_id'], $r['loc'], -$r['qty'], 'PROC_ISSUE', $issueId,
                "Issue {$no} to {$emp['name']} for sowing ({$sow['stockorder_no']})");
            $names[] = trim($it['item_name']) . ' ' . proc_qty($r['qty']) . ' ' . $it['base_uom'] . ' (' . $sow['stockorder_no'] .
                (count($storeIds) > 1 ? ', ' . $locs[$r['loc']] : '') . ')';
        }
        $storeNames = array_map(function ($id) use ($locs) { return $locs[$id]; }, $storeIds);
        proc_history($krf, 'ISS', $issueId, $no, 'ISSUED', "To {$emp['name']} from " . implode(', ', $storeNames) . ' for sowing: ' . implode(', ', $names));
        $slips = [['issue_id' => $issueId, 'issue_no' => $no, 'store' => implode(', ', $storeNames)]];
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return ['slips' => $slips, 'lines' => count($sowings), 'person' => $emp['name']];
}
