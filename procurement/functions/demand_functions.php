<?php

/**
 * Procurement > Seed Requirement register ("Seeds Order & Inward").
 *
 * Where the numbers come from (karjeefarm):
 *   krf_polyhouse_sowingschedule      one line per batch + seed + sowing date. sowingqty = plants + failure buffer (seeds).
 *                                     Grafted products have two lines: Root (rootstock seed) and Scion.
 *   krf_polyhouse_sowingplant_details trays already sown; SUM(traycavity) = seeds already sown for a line.
 *   krf_production_stockorder         the batch; clientid C00001 (Karjee Farms) = OPEN STOCK, any other client = FARMER ORDER.
 *   seed_master                       seed name, CountPerPackate (seeds in one packet), vendor hint.
 *   inventory_purchase_item_master    item for a seed (seed_id = SeedID); stock is kept in packets (PKT).
 *   inventory_stock_location          stock (seed_id column = item_id).
 *   proc_po / proc_po_items           packets ordered and not yet received (Approved / Partly received POs).
 *
 * Per seed, what we have (stock, then open POs) is matched to the earliest due dates first,
 * so each line shows: in stock, on order, and pending (still to buy).
 */
require_once __DIR__ . '/seed_link.php';

if (!defined('DEM_OPEN_CLIENT')) {
    define('DEM_OPEN_CLIENT', 'C00001');
    define('DEM_ACTIVE', "('pending','inprogress','in progress','edited')");
}

function dem_date(string $d): string
{
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) ? $d : '';
}

function dem_register(mysqli $krf, string $from = '', string $to = ''): array
{
    sl_sync($krf); // Seed Master is the one place for seeds: make sure every seed has its stock item
    $to = dem_date($to);
    $from = dem_date($from);
    $where = "LCASE(IFNULL(ss.status, 'pending')) IN " . DEM_ACTIVE . "
              AND ss.sowing_date IS NOT NULL AND ss.sowing_date <> '0000-00-00' AND IFNULL(ss.seedid, 0) > 0";
    $types = '';
    $params = [];
    // "from" only limits which lines are returned. Stock, orders and slips are always matched over every open
    // line up to "to" (earliest first), so Seed Requirement and Give Seeds for Sowing show the same figures.
    if ($to !== '') {
        $where .= ' AND ss.sowing_date <= ?';
        $types .= 's';
        $params[] = $to;
    }

    $lines = proc_rows($krf,
        "SELECT ss.sowingschedulid, ss.stockorder_no, ss.psono, ss.productid, ss.productname, ss.roottype, ss.seedid,
                ss.orderqty, ss.sowingqty, ss.failurebufferpercent, DATE(ss.sowing_date) AS due_date, LCASE(ss.status) AS status,
                ps.clientid, ps.psono AS order_psono, cm.client_name, ss.locationid AS sow_loc, ps.sowinglocationid AS order_loc
         FROM krf_polyhouse_sowingschedule ss
         LEFT JOIN krf_production_stockorder ps ON ps.stockorder_no = ss.stockorder_no
         LEFT JOIN krf_client_master cm ON cm.client_id = ps.clientid
         WHERE {$where}
         ORDER BY ss.sowing_date, ss.sowingschedulid", $types, $params);
    if (!$lines) {
        return ['lines' => [], 'seeds' => [], 'today' => date('Y-m-d')];
    }

    // Seeds already sown for each batch + root/scion + seed
    $orders = array_values(array_unique(array_map(function ($l) { return (string) $l['stockorder_no']; }, $lines)));
    $sown = [];
    foreach (array_chunk($orders, 400) as $chunk) {
        $ph = implode(',', array_fill(0, count($chunk), '?'));
        foreach (proc_rows($krf,
            "SELECT stockorder_no, roottype, seedid, SUM(IFNULL(traycavity, 0)) AS sown
             FROM krf_polyhouse_sowingplant_details WHERE stockorder_no IN ($ph)
             GROUP BY stockorder_no, roottype, seedid", str_repeat('s', count($chunk)), $chunk) as $s) {
            $sown[$s['stockorder_no'] . '|' . strtolower((string) $s['roottype']) . '|' . (int) $s['seedid']] = (float) $s['sown'];
        }
    }

    // Plants already allocated to each batch's order (krf_readystock_allocation, not cancelled): the order is
    // (partly) covered with plants, so those plants need no sowing. E.g. an order filled from ready stock,
    // whose sowing plan line was left "pending".
    $allocated = [];
    foreach (array_chunk($orders, 400) as $chunk) {
        $ph = implode(',', array_fill(0, count($chunk), '?'));
        foreach (proc_rows($krf,
            "SELECT allocate_stockorder_no AS batch, SUM(allocate_ordqty) AS plants
             FROM krf_readystock_allocation
             WHERE allocate_stockorder_no IN ($ph) AND LCASE(IFNULL(status, '')) NOT IN ('cancel', 'cancelled')
             GROUP BY allocate_stockorder_no", str_repeat('s', count($chunk)), $chunk) as $a) {
            $allocated[(string) $a['batch']] = (float) $a['plants'];
        }
    }

    // Seed details, linked items, stock and open POs
    $seedIds = array_values(array_unique(array_map(function ($l) { return (int) $l['seedid']; }, $lines)));
    $ph = implode(',', array_fill(0, count($seedIds), '?'));
    $seeds = [];
    foreach (proc_rows($krf,
        "SELECT sm.SeedID, sm.SeedName, sm.CountPerPackate, sm.Price, sm.VendorID, vm.VendorName
         FROM seed_master sm LEFT JOIN vendor_master vm ON vm.VendorID = sm.VendorID
         WHERE sm.SeedID IN ($ph)", str_repeat('i', count($seedIds)), $seedIds) as $s) {
        $seeds[(int) $s['SeedID']] = [
            'seed_id'   => (int) $s['SeedID'],
            'name'      => trim((string) $s['SeedName']),
            'per_pkt'   => (float) $s['CountPerPackate'],
            'price'     => (float) $s['Price'],
            'vendor'    => $s['VendorName'] ?? '',
            'items'     => [],
            'stock_pkt' => 0.0,
            'onpo_pkt'  => 0.0,
            'draft_pkt' => 0.0,
            'need'      => 0.0,
            'covered_stock' => 0.0,
            'covered_po'    => 0.0,
            'pending'   => 0.0,
        ];
    }
    $itemSeed = [];
    foreach (proc_rows($krf,
        "SELECT item_id, seed_id, item_name, base_uom, status FROM inventory_purchase_item_master
         WHERE seed_id IN ($ph)", str_repeat('s', count($seedIds)), array_map('strval', $seedIds)) as $it) {
        $sid = (int) $it['seed_id'];
        if (!isset($seeds[$sid])) {
            continue;
        }
        $seeds[$sid]['items'][] = ['item_id' => (int) $it['item_id'], 'name' => trim($it['item_name']), 'uom' => $it['base_uom'], 'status' => $it['status']];
        $itemSeed[(int) $it['item_id']] = $sid;
    }
    if ($itemSeed) {
        $ids = array_keys($itemSeed);
        $iph = implode(',', array_fill(0, count($ids), '?'));
        foreach (proc_rows($krf,
            "SELECT s.seed_id AS item_id, SUM(s.quantity) AS q FROM inventory_stock_location s
             JOIN inventory_purchase_item_master m ON m.item_id = s.seed_id AND (m.status = 'Active' OR m.status IS NULL)
             WHERE s.seed_id IN ($iph) GROUP BY s.seed_id",
            str_repeat('i', count($ids)), $ids) as $s) {
            $seeds[$itemSeed[(int) $s['item_id']]]['stock_pkt'] += max(0, (float) $s['q']);
        }
        foreach (proc_rows($krf,
            "SELECT i.item_id, p.status, SUM(GREATEST(i.qty - i.received_qty, 0) * i.conversion_factor) AS open_base
             FROM proc_po_items i JOIN proc_po p ON p.po_id = i.po_id
             WHERE p.status IN ('Draft', 'Approved', 'Partial') AND i.item_id IN ($iph)
             GROUP BY i.item_id, p.status", str_repeat('i', count($ids)), $ids) as $o) {
            $k = $o['status'] === 'Draft' ? 'draft_pkt' : 'onpo_pkt';
            $seeds[$itemSeed[(int) $o['item_id']]][$k] += (float) $o['open_base'];
        }
    }

    // Seeds already issued to people for a batch (not given back): they left stock but are still needed
    // until the trays are sown, so they cover that batch's lines first.
    // Given for one sowing line (Give Seeds for Sowing) counts for that line; given only for a batch (older slips)
    // is shared by that batch's lines of the seed, earliest first. All in seeds.
    $issuedLine = [];   // sowingschedulid => seeds
    $poolIssued = [];   // batch|seed => seeds
    foreach (proc_rows($krf,
        "SELECT COALESCE(ii.sowingschedulid, i.sowingschedulid) AS sid,
                COALESCE(NULLIF(ii.stockorder_no, ''), i.stockorder_no) AS stockorder_no, ii.seed_id, SUM(ii.qty - ii.returned_qty) AS pkt
         FROM proc_issue_items ii JOIN proc_issue i ON i.issue_id = ii.issue_id
         WHERE i.status = 'Posted' AND IFNULL(ii.seed_id, '') <> ''
           AND (COALESCE(ii.sowingschedulid, i.sowingschedulid) IS NOT NULL OR IFNULL(COALESCE(NULLIF(ii.stockorder_no, ''), i.stockorder_no), '') <> '')
         GROUP BY COALESCE(ii.sowingschedulid, i.sowingschedulid), COALESCE(NULLIF(ii.stockorder_no, ''), i.stockorder_no), ii.seed_id") as $r) {
        $sid = (int) $r['seed_id'];
        if (!isset($seeds[$sid]) || !($seeds[$sid]['per_pkt'] > 0)) {
            continue;
        }
        $seedsGiven = max(0, (float) $r['pkt']) * $seeds[$sid]['per_pkt'];
        if ($r['sid'] !== null) {
            $issuedLine[(int) $r['sid']] = ($issuedLine[(int) $r['sid']] ?? 0) + $seedsGiven;
        } else {
            $k = $r['stockorder_no'] . '|' . $sid;
            $poolIssued[$k] = ($poolIssued[$k] ?? 0) + $seedsGiven;
        }
    }

    // Seeds available per seed to hand out to lines, earliest due date first
    $poolStock = [];
    $poolPo = [];
    foreach ($seeds as $sid => $s) {
        $poolStock[$sid] = $s['per_pkt'] > 0 ? $s['stock_pkt'] * $s['per_pkt'] : 0.0;
        $poolPo[$sid] = $s['per_pkt'] > 0 ? $s['onpo_pkt'] * $s['per_pkt'] : 0.0;
    }

    // Packets actually handed out for each sowing line (Give Seeds for Sowing; old slips: the sowing on the slip)
    $givenPkt = [];
    foreach (proc_rows($krf,
        "SELECT COALESCE(ii.sowingschedulid, i.sowingschedulid) AS sid, SUM(ii.qty - ii.returned_qty) AS pkt
         FROM proc_issue_items ii JOIN proc_issue i ON i.issue_id = ii.issue_id
         WHERE i.status = 'Posted' AND COALESCE(ii.sowingschedulid, i.sowingschedulid) IS NOT NULL
         GROUP BY COALESCE(ii.sowingschedulid, i.sowingschedulid)") as $g) {
        $givenPkt[(int) $g['sid']] = max(0, round((float) $g['pkt'], 3));
    }

    $out = [];
    foreach ($lines as $l) {
        $sid = (int) $l['seedid'];
        $key = $l['stockorder_no'] . '|' . strtolower((string) $l['roottype']) . '|' . $sid;
        // Trays sown are counted per batch + root/scion + seed: shared by its lines, earliest first
        $sownQty = min((float) $l['sowingqty'], $sown[$key] ?? 0.0);
        if (isset($sown[$key])) {
            $sown[$key] -= $sownQty;
        }
        // Covered = trays sown, or plants already allocated to the order (in seeds, by the line's seeds-per-plant),
        // whichever is more: a batch whose own grown plants were allocated is not counted twice.
        $orderQty = (float) $l['orderqty'];
        $allocPlants = min($orderQty, $allocated[(string) $l['stockorder_no']] ?? 0.0);
        $allocSeeds = $orderQty > 0 ? (float) $l['sowingqty'] * ($allocPlants / $orderQty) : 0.0;
        $coveredByStock = max(0.0, $allocSeeds - $sownQty);
        $need = max(0.0, (float) $l['sowingqty'] - $sownQty - $coveredByStock);
        $ik = $l['stockorder_no'] . '|' . $sid;
        // Seeds sown came out of what was given: given for this line first, then given for the batch
        $linked = $issuedLine[(int) $l['sowingschedulid']] ?? 0.0;
        $linkedLeft = max(0.0, $linked - $sownQty);
        $sownBeyond = max(0.0, $sownQty - $linked);
        if ($sownBeyond > 0 && isset($poolIssued[$ik])) {
            $poolIssued[$ik] = max(0.0, $poolIssued[$ik] - $sownBeyond);
        }
        if ($need <= 0) {
            continue; // fully sown already
        }
        $open = (string) $l['clientid'] === DEM_OPEN_CLIENT;
        $fromIssued = min($need, $linkedLeft);
        if (isset($poolIssued[$ik]) && $fromIssued < $need) {
            $more = min($need - $fromIssued, $poolIssued[$ik]);
            $poolIssued[$ik] -= $more;
            $fromIssued += $more;
        }
        $afterIssued = $need - $fromIssued;
        $fromStock = isset($poolStock[$sid]) ? min($afterIssued, $poolStock[$sid]) : 0.0;
        if (isset($poolStock[$sid])) {
            $poolStock[$sid] -= $fromStock;
        }
        $rest = $afterIssued - $fromStock;
        $fromPo = isset($poolPo[$sid]) ? min($rest, $poolPo[$sid]) : 0.0;
        if (isset($poolPo[$sid])) {
            $poolPo[$sid] -= $fromPo;
        }
        $pending = $rest - $fromPo;
        if ($from !== '' && $l['due_date'] < $from) {
            continue; // before the shown dates: it used its share of stock and orders, but is not listed
        }
        if (isset($seeds[$sid])) {
            $seeds[$sid]['need'] += $need;
            $seeds[$sid]['covered_stock'] += $fromStock;
            $seeds[$sid]['issued'] = ($seeds[$sid]['issued'] ?? 0) + $fromIssued;
            $seeds[$sid]['covered_po'] += $fromPo;
            $seeds[$sid]['pending'] += $pending;
        }
        $out[] = [
            'id'         => (int) $l['sowingschedulid'],
            'due_date'   => $l['due_date'],
            'seed_id'    => $sid,
            'seed_name'  => $seeds[$sid]['name'] ?? ('Seed #' . $sid),
            'type'       => $open ? 'OPEN' : 'FARMER',
            'batch'      => $l['stockorder_no'],
            'order_no'   => $open ? '' : (string) ($l['order_psono'] ?: $l['psono']),
            'client'     => $open ? 'Karjee Farms (open sale)' : (string) ($l['client_name'] ?? $l['clientid']),
            'product'    => $l['productname'],
            'root'       => $l['roottype'],
            'plants'     => (float) $l['orderqty'],
            'buffer'     => (float) $l['failurebufferpercent'],
            'sowing_qty' => (float) $l['sowingqty'],
            'sown'       => $sownQty,
            'allocated_plants' => $allocPlants,   // plants already allocated to this order from ready stock
            'need'       => $need,
            'issued'     => round($fromIssued),
            'given_pkt'  => $givenPkt[(int) $l['sowingschedulid']] ?? 0,
            'in_stock'   => round($fromStock),
            'on_po'      => round($fromPo),
            'pending'    => round($pending),
            'status'     => $l['status'],
            'sow_loc_code' => (string) ($l['sow_loc'] ?: $l['order_loc']),   // where it is sown (production location code)
        ];
    }

    $seedList = [];
    foreach ($seeds as $s) {
        if ($s['need'] <= 0) {
            continue;
        }
        $s['pending_pkt'] = $s['per_pkt'] > 0 ? (int) ceil(round($s['pending'], 3) / $s['per_pkt']) : null;
        $s['need_pkt'] = $s['per_pkt'] > 0 ? round($s['need'] / $s['per_pkt'], 2) : null;
        $seedList[] = $s;
    }
    usort($seedList, function ($a, $b) { return strcmp($a['name'], $b['name']); });
    return ['lines' => $out, 'seeds' => $seedList, 'today' => date('Y-m-d')];
}

function dem_set_count(mysqli $krf, int $seedId, string $count)
{
    // Whole numbers only ("2.5" used to become 25); commas and spaces are allowed: 2,000
    $clean = preg_replace('/[\s,]/', '', $count);
    $n = ctype_digit($clean) ? (int) $clean : 0;
    if ($n <= 0 || $n > 10000000) {
        throw new Exception('Seeds per packet must be a whole number more than 0.');
    }
    $s = proc_row($krf, "SELECT SeedName, CountPerPackate FROM seed_master WHERE SeedID = ?", 'i', [$seedId]);
    if (!$s) {
        throw new Exception('Seed not found.');
    }
    $krf->begin_transaction();
    try {
        proc_exec($krf, "UPDATE seed_master SET CountPerPackate = ?, UpdateAt = NOW() WHERE SeedID = ?", 'si', [(string) $n, $seedId]);
        proc_history($krf, 'SEED', $seedId, $s['SeedName'], 'EDITED', 'Seeds per packet ' . ($s['CountPerPackate'] ?: 'blank') . ' -> ' . $n);
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
}
