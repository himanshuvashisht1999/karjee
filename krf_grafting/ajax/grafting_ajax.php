<?php
/**
 * New Grafting module: all ajax actions.
 *   plan          grafted orders due for grafting in a date window (default: next 7 days)
 *   order_detail  trays per date / polyhouse of one order + its demands
 *   create_demand new demand for an order (many per order allowed): grafting unit + full trays of root / scion
 *   demands       list of demands (Grafting Demands page)
 *   cancel_demand cancel an open demand
 *   alloc_detail  one demand + its order's root / scion trays per polyhouse bed, with plants still free and this demand's allocation
 *   alloc_vehicles   vehicles + freight from the beds' location to the grafting unit's location for the plants typed (sql 26)
 *   save_allocation  plants taken from each bed for a demand (Dispatch Management > Grafting Demand Allocation); optional vehicle -> krf_vehicletrip (Planned)
 *   loading_list  allocated demands with their beds, for Polyhouse > Grafting Demand Loading
 *   ready_scan / ready_mark / ready_undo / ready_list   Polyhouse > Mark Ready for Grafting (sql 36): a bed's Polyhouse trays -> Ready for Grafting
 *   stage_scan / stage_move / stage_undo / stage_list / stage_beds   Polyhouse > Grafted Tray Stages (sql 38): Hardening -> Clip Stick Removal -> Readytosale, Empty After Shifting
 *   scan_tray     a scanned tray: its location / polyhouse / bed (bed_no), the matching allocated bed and the trays that will move
 *   confirm_load  move those trays to 'Move for Grafting' (one row per tray in krf_graft_demand_loading, with sent_by / sent_at)
 *   receive_detail  trays sent for a demand and not yet received, per bed, plus earlier receipts
 *   receive_demand  grafting team confirms the total root / scion plants received (krf_graft_demand_receipt)
 *   labour_list   Labour Allocation: one row per production order with root / scion received, plants given, trays given on the day, sowing dates
 *   labour_detail one order: plants left, grafting units, labours of the unit's location, master day target
 *   labour_add    Allocate: one new row per save (labour, grafting unit, trays) + one sticker per tray (krf_graft_done_tray)
 *   sticker_list  allocation rows of an order with stickers made / printed / scanned
 *   sticker_view  stickers of one allocation row (barcode, printed, scanned, rack) for the View popup
 *   sticker_print TSPL stickers of allocation rows (QZ Tray prints them)
 *   sticker_printed  marks stickers printed after QZ Tray took them
 *   alloc_delete  nothing scanned: delete the row; some scanned: remove only the trays not scanned (plants free again)
 *   done_list     Tray Receive list: trays scanned (finished) in the days picked
 *   scan_lookup   Scan trays: details of a scanned tray sticker (labour, order, unit, date) + racks of its grafting unit
 *   scan_save     scanned trays finished: put on one rack of their grafting unit (krf_polyhouse_plant_details, status Grafted)
 *   report        Reports page: any report (order, demand, labour, unit, rack, day, product, trays) for the dates + grafting unit picked
 *   bonus_report  per labour per day: master target, trays given, scanned (finished), bonus = finished - target (trays only)
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 2) . '/connection.php';
require_once dirname(__DIR__) . '/functions/graft_functions.php';
require_once dirname(__DIR__) . '/functions/graft_reports.php';
require_once dirname(__DIR__) . '/functions/graft_poly.php';
require_once dirname(__DIR__) . '/functions/graft_ready.php';
require_once dirname(__DIR__) . '/functions/graft_stage.php';

gf_require_login();

/** @var mysqli $krfconn */
$krf = $krfconn;
$action = gf_post('action');
$projectid = (int) gf_post('projectid', 0);
if ($projectid <= 0) {
    gf_fail('Project is missing. Please open the page again from the menu.');
}

$today = date('Y-m-d');

try {
    if ($action === 'plan') {
        $from = gf_date(gf_post('from'), $today);
        $to = gf_date(gf_post('to'), date('Y-m-d', strtotime('+6 day')));
        if ($to < $from) {
            gf_fail('"To" date is before "From" date.');
        }
        if ((strtotime($to) - strtotime($from)) / 86400 > 62) {
            gf_fail('Please pick at most 2 months.');
        }
        $plan = gf_plan($krf, $projectid, $from, $to, gf_match(gf_post('match')));
        $plan['from'] = $from;
        $plan['to'] = $to;
        gf_ok($plan);
    }

    if ($action === 'order_detail') {
        $no = gf_post('stockorder_no');
        $from = gf_date(gf_post('from'), $today);
        $to = gf_date(gf_post('to'), date('Y-m-d', strtotime('+6 day')));
        if ($no === '') {
            gf_fail('Order number is missing.');
        }
        gf_ok(gf_order_detail($krf, $projectid, $no, $from, $to, gf_match(gf_post('match'))));
    }

    if ($action === 'create_demand') {
        $no = gf_post('stockorder_no');
        $root = (int) gf_post('root_qty', 0);
        $scion = (int) gf_post('scion_qty', 0);
        $remark = mb_substr(gf_post('remark'), 0, 500);
        $unitId = (int) gf_post('grafting_unit_id', 0);
        $demandDate = gf_date(gf_post('demand_date'), '');   // the day the demand is made: today unless the user changed it

        if ($no === '') {
            gf_fail('Order number is missing.');
        }
        if ($unitId <= 0) {
            gf_fail('Please select the grafting unit.');
        }
        if ($demandDate === '') {
            gf_fail('Please enter the Demand For date.');
        }
        if ($demandDate < date('Y-m-d')) {
            gf_fail('Demand For cannot be a past date. Pick today or a later day.');
        }
        $unit = null;
        foreach (gf_grafting_units($krf, $projectid) as $u) {
            if ((int) $u['polyhouseid'] === $unitId) {
                $unit = $u;
            }
        }
        if (!$unit) {
            gf_fail('This grafting unit was not found. Only active polyhouses with structure type GraftingUnit can be used.');
        }
        // The days picked on the plan (the trays the demand is made from)
        $from = gf_date(gf_post('from'), $today);
        $to = gf_date(gf_post('to'), date('Y-m-d', strtotime('+6 day')));
        if ($root <= 0 || $scion <= 0) {
            gf_fail('Root and scion plants must be more than 0.');
        }
        // One grafted plant needs one root and one scion
        $total = min($root, $scion);

        $krf->begin_transaction();
        // Lock the order row, so two people cannot demand the same plants at once
        $ord = gf_rows($krf, "SELECT s.stockorder_no, s.psono, s.clientid, s.productid, s.product_name, s.quantity, s.projectid
            FROM krf_production_stockorder s " . gf_grafted_join() . "
            WHERE s.stockorder_no = ? AND s.projectid = ? FOR UPDATE", [$no, $projectid]);
        if (!$ord) {
            $krf->rollback();
            gf_fail('This order was not found, or its product is not a grafted plant.');
        }
        $ord = $ord[0];

        // Root / scion come only from this order's trays due for grafting in these days
        // ("Match date by": root (default) = root due in these days + scion of any date; scion = the other way; both = each side by date)
        $match = gf_match(gf_post('match'));
        $key = gf_match_side($match);
        $ms = gf_match_sql($match);
        $tw = gf_tray_where();
        $pl = gf_plants_sql();
        $have = ['Root' => 0, 'Scion' => 0];
        foreach (gf_rows($krf, "SELECT d.roottype, SUM($pl) plants FROM krf_polyhouse_plant_details d
                WHERE d.projectid = ? AND $tw AND d.stockorder_no = ? AND $ms
                GROUP BY d.roottype", [$projectid, $no, $from, $to]) as $r) {
            $have[$r['roottype']] = (int) $r['plants'];
        }
        // Expected grafting date = from the plan: the earliest internal dispatch date of the matched side's trays in these days.
        // The demand date is typed in the popup (today by default).
        $date = gf_rows($krf, "SELECT MIN(d.dispatchdate_internal) dt FROM krf_polyhouse_plant_details d
                WHERE d.projectid = ? AND $tw AND d.stockorder_no = ? AND d.dispatchdate_internal BETWEEN ? AND ?" . ($key !== '' ? ' AND d.roottype = ?' : ''),
                array_merge([$projectid, $no, $from, $to], $key !== '' ? [$key] : []))[0]['dt'] ?? '';
        if (!$date) {
            $krf->rollback();
            gf_fail('This order has no root or scion trays due for grafting ' . gf_dmy($from) . ' to ' . gf_dmy($to) . '.');
        }
        $zero = ['total' => 0, 'root' => 0, 'scion' => 0, 'count' => 0];
        // Left to demand = total root / scion due in these days minus demands with grafting date in these days
        // (user, 2026-12-03: not from the production order qty)
        $usedHere = gf_demanded($krf, [$no], $from, $to)[$no] ?? $zero;
        $usedAll = gf_demanded($krf, [$no])[$no] ?? $zero;   // the side of any date uses every open demand of the order

        // Demand still waiting in the polyhouse (already moved trays are out of $have and out of these)
        $leftRoot = $have['Root'] - (($key === 'Scion' ? $usedAll : $usedHere)['root_open'] ?? 0);
        $leftScion = $have['Scion'] - (($key === 'Root' ? $usedAll : $usedHere)['scion_open'] ?? 0);
        $days = gf_dmy($from) . ' to ' . gf_dmy($to);
        $errors = [];
        if ($root > $leftRoot) {
            $errors[] = 'Root plants (' . number_format($root) . ') is more than the root plants of this order ' . ($key === 'Scion' ? 'in the polyhouse (any date)' : 'due ' . $days) . ' and not yet demanded (' . number_format(max(0, $leftRoot)) . ').';
        }
        if ($scion > $leftScion) {
            $errors[] = 'Scion plants (' . number_format($scion) . ') is more than the scion plants of this order ' . ($key === 'Root' ? 'in the polyhouse (any date)' : 'due ' . $days) . ' and not yet demanded (' . number_format(max(0, $leftScion)) . ').';
        }
        // Full trays only (or exactly all that is pending)
        $sizes = gf_tray_sizes($krf, $projectid, [$no], $from, $to, $match)[$no] ?? [];
        $rootTray = $sizes['Root'] ?? 0;
        $scionTray = $sizes['Scion'] ?? 0;
        if (!$errors) {
            $errors = array_values(array_filter([
                gf_full_tray_error('Root', $root, $rootTray, max(0, $leftRoot)),
                gf_full_tray_error('Scion', $scion, $scionTray, max(0, $leftScion)),
            ]));
        }
        if ($errors) {
            $krf->rollback();
            gf_fail(implode("\n", $errors));
        }

        $st = gf_exec($krf, "INSERT INTO krf_graft_demand
                (projectid, stockorder_no, psono, clientid, productid, product_name, grafting_unit_id, grafting_unit_name, demand_date, grafting_date,
                 total_qty, root_qty, root_tray_size, scion_qty, scion_tray_size, remark, status, created_by)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Open',?)",
            [$projectid, $no, $ord['psono'], $ord['clientid'], $ord['productid'], $ord['product_name'], $unitId, $unit['polyhousename'], $demandDate, $date,
             $total, $root, $rootTray ?: null, $scion, $scionTray ?: null,
             $remark !== '' ? $remark : null, gf_user()]);
        $id = $krf->insert_id;
        $st->close();
        $demandNo = 'GD-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
        gf_exec($krf, "UPDATE krf_graft_demand SET demand_no = ? WHERE id = ?", [$demandNo, $id])->close();
        $krf->commit();
        gf_ok(['id' => $id, 'demand_no' => $demandNo, 'grafting_date' => $date], 'Demand ' . $demandNo . ' saved, expected grafting date ' . gf_dmy($date) . '.');
    }

    if ($action === 'demands') {
        $from = gf_date(gf_post('from'), '');
        $to = gf_date(gf_post('to'), '');
        // by = 'demand': filter on the day the demand was made (Demand Allocation page); else on the grafting date
        $dateCol = gf_post('by') === 'demand' ? 'g.demand_date' : 'g.grafting_date';
        $where = ['g.projectid = ?'];
        $params = [$projectid];
        if ($from !== '') {
            $where[] = "$dateCol >= ?";
            $params[] = $from;
        }
        if ($to !== '') {
            $where[] = "$dateCol <= ?";
            $params[] = $to;
        }
        $rows = gf_rows($krf, "SELECT g.*, cm.client_name, s.quantity order_qty,
                   COALESCE(a.root_alloc, 0) root_alloc, COALESCE(a.scion_alloc, 0) scion_alloc,
                   COALESCE(a.beds_left, 0) beds_left, COALESCE(a.trays_left, 0) trays_left,
                   COALESCE(l.root_sent, 0) root_sent, COALESCE(l.scion_sent, 0) scion_sent,
                   COALESCE(l.root_sent_trays, 0) root_sent_trays, COALESCE(l.scion_sent_trays, 0) scion_sent_trays,
                   COALESCE(l.pending_trays, 0) pending_trays, COALESCE(l.pending_plants, 0) pending_plants,
                   COALESCE(rc.root_received, 0) root_received, COALESCE(rc.scion_received, 0) scion_received, rc.last_received_at
            FROM krf_graft_demand g
            LEFT JOIN (SELECT demand_id,
                              SUM(IF(roottype = 'Root', plants, 0)) root_sent, SUM(IF(roottype = 'Scion', plants, 0)) scion_sent,
                              SUM(roottype = 'Root') root_sent_trays, SUM(roottype = 'Scion') scion_sent_trays,
                              SUM(received_at IS NULL) pending_trays, SUM(IF(received_at IS NULL, plants, 0)) pending_plants
                       FROM krf_graft_demand_loading GROUP BY demand_id) l ON l.demand_id = g.id
            LEFT JOIN (SELECT demand_id, SUM(received_root_plants) root_received, SUM(received_scion_plants) scion_received, MAX(received_at) last_received_at
                       FROM krf_graft_demand_receipt GROUP BY demand_id) rc ON rc.demand_id = g.id
            LEFT JOIN (SELECT demand_id, SUM(IF(roottype = 'Root', alloc_qty, 0)) root_alloc, SUM(IF(roottype = 'Scion', alloc_qty, 0)) scion_alloc,
                              SUM(loaded_at IS NULL) beds_left, SUM(IF(loaded_at IS NULL, alloc_trays, 0)) trays_left   -- allocated beds not yet sent
                       FROM krf_graft_demand_allocation WHERE status = 'Active' GROUP BY demand_id) a ON a.demand_id = g.id
            LEFT JOIN krf_production_stockorder s ON s.stockorder_no = g.stockorder_no
            LEFT JOIN krf_client_master cm ON cm.client_id = g.clientid
            WHERE " . implode(' AND ', $where) . "
            ORDER BY $dateCol DESC, g.id DESC LIMIT 5000", $params);
        // plain product name like the Grafting Plan: crop + (Root: X · Scion: Y)
        $seeds = gf_order_seeds($krf, array_column($rows, 'stockorder_no'));
        foreach ($rows as &$r) {
            $r += gf_graft_name((string) $r['product_name'], $seeds[$r['stockorder_no']]['Root'] ?? '', $seeds[$r['stockorder_no']]['Scion'] ?? '');
        }
        unset($r);
        gf_ok(['demands' => $rows]);
    }

    if ($action === 'alloc_detail') {
        $id = (int) gf_post('id', 0);
        $dem = gf_rows($krf, "SELECT g.*, cm.client_name FROM krf_graft_demand g
            LEFT JOIN krf_client_master cm ON cm.client_id = g.clientid
            WHERE g.id = ? AND g.projectid = ?", [$id, $projectid]);
        if (!$dem) {
            gf_fail('Demand not found.');
        }
        $beds = gf_alloc_beds($krf, $projectid, $dem[0]['stockorder_no'], $id);
        $names = gf_location_names($hrmconn ?? null, array_column($beds, 'locationid'));
        foreach ($beds as &$b) {
            $b['location'] = $names[$b['locationid']] ?? ($b['locationid'] !== '' ? $b['locationid'] : 'No location');
        }
        unset($b);
        // vehicle trips of the saved allocation, one per location of the beds
        $trips = gf_rows($krf, "SELECT from_locationid, from_location_name, roottype, vehicle_trip_id, trip_no, vehicle_id, vehicle_name, root_plants, scion_plants,
                trips, one_trip, freight_km, freight_amount
            FROM krf_graft_demand_trip WHERE demand_id = ? AND status = 'Active' ORDER BY id", [$id]);
        gf_ok(['demand' => $dem[0], 'beds' => $beds, 'trips' => $trips]);
    }

    if ($action === 'alloc_vehicles') {
        // vehicles + freight for the plants typed in the allocation popup: beds' location -> grafting unit's location
        $dem = gf_rows($krf, "SELECT g.grafting_unit_id, pm.locationid FROM krf_graft_demand g
            LEFT JOIN krf_polyhouse_master pm ON pm.polyhouseid = g.grafting_unit_id WHERE g.id = ? AND g.projectid = ?", [(int) gf_post('id', 0), $projectid]);
        if (!$dem || (string) $dem[0]['locationid'] === '') {
            gf_fail('The grafting unit of this demand has no location in the polyhouse master.');
        }
        $fromId = trim((string) gf_post('from'));
        if ($fromId === '') {
            gf_fail('Please enter the plants to take from a bed first.');
        }
        gf_ok(gp_vehicle_options($krf, $hrmconn ?? null, $projectid, $fromId, (string) $dem[0]['locationid'], max(0, (int) gf_post('plants', 0)), (int) gf_post('one_trip', 0) === 1));
    }

    if ($action === 'save_allocation') {
        $id = (int) gf_post('id', 0);
        // vehicles: [{from: locationid, side: ''|Root|Scion, vehicle: id, one_trip: 0/1}]: one per location of the beds picked,
        // or two for a location whose root and scion go in separate vehicles (side Root + side Scion); empty = no vehicle
        $vehicles = json_decode((string) gf_post('vehicles', '[]'), true);
        $vehicles = is_array($vehicles) ? $vehicles : [];
        $items = json_decode((string) gf_post('items', '[]'), true);
        if (!is_array($items)) {
            gf_fail('Allocation data is not valid.');
        }
        $krf->begin_transaction();
        $dem = gf_rows($krf, "SELECT * FROM krf_graft_demand WHERE id = ? AND projectid = ? FOR UPDATE", [$id, $projectid]);
        if (!$dem) {
            $krf->rollback();
            gf_fail('Demand not found.');
        }
        $dem = $dem[0];
        if ($dem['status'] === 'Cancelled') {
            $krf->rollback();
            gf_fail('This demand is cancelled. It cannot be allocated.');
        }
        $ld = gf_rows($krf, "SELECT COUNT(*) n FROM krf_graft_demand_allocation WHERE demand_id = ? AND status = 'Active' AND loaded_at IS NOT NULL", [$id]);
        if ((int) $ld[0]['n'] > 0) {
            $krf->rollback();
            gf_fail('Trays of this demand are already moved for grafting in Grafting Demand Loading. The allocation cannot be changed now.');
        }
        // Beds of this order with plants still free (other demands' allocations already taken off)
        $beds = [];
        foreach (gf_alloc_beds($krf, $projectid, $dem['stockorder_no'], $id) as $b) {
            $beds[$b['key']] = $b;
        }
        $save = [];
        $errors = [];
        $tot = ['Root' => 0, 'Scion' => 0];
        foreach ($items as $it) {
            $key = (string) ($it['key'] ?? '');
            $qty = (int) ($it['qty'] ?? 0);
            if ($qty === 0) {
                continue;
            }
            if ($qty < 0) {
                $errors[] = 'Plants cannot be less than 0.';
                continue;
            }
            if (!isset($beds[$key])) {
                $errors[] = 'A bed in the list is no longer in the polyhouse. Please open the demand again.';
                continue;
            }
            $b = $beds[$key];
            if ($qty > $b['free']) {
                $where = $b['roottype'] . ' ' . $b['polyhouse'] . ' / ' . ($b['bed'] !== '' ? $b['bed'] : 'no bed') . ': ';
                $errors[] = $b['poly_trays'] > 0 && $qty <= $b['free'] + $b['poly_plants']
                    ? $where . 'you cannot allocate ' . number_format($qty) . ' plants. Only ' . number_format($b['free']) . ' plants are Ready for Grafting; '
                        . number_format($b['poly_trays']) . ' trays (' . number_format($b['poly_plants']) . ' plants) are not. First mark them Ready for Grafting (Polyhouse > Mark Ready for Grafting).'
                    : $where . number_format($qty) . ' is more than the plants Ready for Grafting and free in this bed (' . number_format($b['free']) . ').'
                        . ($b['poly_trays'] > 0 ? ' ' . number_format($b['poly_trays']) . ' trays of this bed are not Ready for Grafting yet.' : '');
                continue;
            }
            // Whole trays only: plants must be full trays, or all free plants of the bed (last tray can be short)
            if ($b['tray_size'] > 0 && $qty % $b['tray_size'] !== 0 && $qty !== $b['free']) {
                $errors[] = $b['roottype'] . ' ' . $b['polyhouse'] . ' / ' . ($b['bed'] !== '' ? $b['bed'] : 'no bed') . ': '
                    . number_format($qty) . ' plants is not full trays of ' . $b['tray_size'] . '.';
                continue;
            }
            $save[] = [$b, $qty];
            $tot[$b['roottype']] += $qty;
        }
        if ($errors) {
            $krf->rollback();
            gf_fail(implode("\n", array_unique($errors)));
        }
        if (!$save) {
            $krf->rollback();
            gf_fail('Please enter the plants to take from at least one bed.');
        }
        // Earlier allocation of this demand is kept as history
        gf_exec($krf, "UPDATE krf_graft_demand_allocation SET status = 'Replaced', replaced_by = ?, replaced_at = NOW()
            WHERE demand_id = ? AND status = 'Active'", [gf_user(), $id])->close();
        foreach ($save as [$b, $qty]) {
            gf_exec($krf, "INSERT INTO krf_graft_demand_allocation
                    (demand_id, demand_no, projectid, stockorder_no, roottype, polyhouseid, polyhouse_name, bed_no, tray_size, alloc_qty, alloc_trays, status, ready_only, created_by)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,'Active',1,?)",
                [$id, $dem['demand_no'], $projectid, $dem['stockorder_no'], $b['roottype'], $b['polyhouseid'], $b['polyhouse'], $b['bed'],
                 $b['tray_size'], $qty, $b['tray_size'] > 0 ? ceil($qty / $b['tray_size']) : null, gf_user()])->close();
        }
        // Vehicles: ONE trip per location of the beds picked (root and scion can be in different locations, 2026-12-10).
        // Every trip of the earlier allocation is cancelled; a new krf_vehicletrip row (Planned) per location with a vehicle picked.
        $note = 'Allocation of ' . $dem['demand_no'] . ' saved again by ' . gf_user();
        gp_trip_set($krf, $dem['vehicle_trip_id'] ? (int) $dem['vehicle_trip_id'] : null, 'Cancelled', $note);
        foreach (gf_rows($krf, "SELECT id, vehicle_trip_id FROM krf_graft_demand_trip WHERE demand_id = ? AND status = 'Active'", [$id]) as $old) {
            gp_trip_set($krf, $old['vehicle_trip_id'] ? (int) $old['vehicle_trip_id'] : null, 'Cancelled', $note);
        }
        gf_exec($krf, "UPDATE krf_graft_demand_trip SET status = 'Cancelled', cancelled_by = ?, cancelled_at = NOW() WHERE demand_id = ? AND status = 'Active'",
            [gf_user(), $id])->close();
        // plants per location (root / scion) of the beds saved
        $byLoc = [];
        foreach ($save as [$b, $qty]) {
            $l = (string) $b['locationid'];
            $byLoc[$l] = $byLoc[$l] ?? ['Root' => 0, 'Scion' => 0];
            $byLoc[$l][$b['roottype']] += $qty;
        }
        $picks = [];   // locationid|side => [vehicle id, all in one trip]; side '' = root + scion together, Root / Scion = separate vehicles
        foreach ($vehicles as $p) {
            $side = (string) ($p['side'] ?? '');
            if ((int) ($p['vehicle'] ?? 0) > 0 && in_array($side, ['', 'Root', 'Scion'], true)) {
                $picks[(string) ($p['from'] ?? '') . '|' . $side] = [(int) $p['vehicle'], !empty($p['one_trip'])];
            }
        }
        // Trip groups: [locationid, side, plants]; a location with a Root or Scion pick (and both sides typed) is split in two (user, 2026-12-12)
        $groups = [];
        foreach ($byLoc as $l => $pl) {
            $sep = $pl['Root'] > 0 && $pl['Scion'] > 0 && (isset($picks[$l . '|Root']) || isset($picks[$l . '|Scion']));
            if ($sep) {
                $groups[] = [$l, 'Root', ['Root' => $pl['Root'], 'Scion' => 0]];
                $groups[] = [$l, 'Scion', ['Root' => 0, 'Scion' => $pl['Scion']]];
            } else {
                $groups[] = [$l, '', $pl];
            }
        }
        $trip = '';
        $made = [];
        if ($picks) {
            foreach ($groups as [$l, $side, $pl]) {
                if (!isset($picks[$l . '|' . $side])) {
                    throw new RuntimeException('Please pick a vehicle for every trip of the beds picked.');
                }
            }
            $unit = gf_rows($krf, "SELECT locationid FROM krf_polyhouse_master WHERE polyhouseid = ?", [$dem['grafting_unit_id']]);
            if (!$unit || (string) $unit[0]['locationid'] === '') {
                throw new RuntimeException('The grafting unit of this demand has no location in the polyhouse master.');
            }
            foreach ($groups as [$l, $side, $pl]) {
                [$vehicleId, $oneTrip] = $picks[$l . '|' . $side];
                $opt = gp_vehicle_options($krf, $hrmconn ?? null, $projectid, (string) $l, (string) $unit[0]['locationid'], $pl['Root'] + $pl['Scion'], $oneTrip);
                $veh = null;
                foreach ($opt['vehicles'] as $v) {
                    if ($v['id'] === $vehicleId) {
                        $veh = $v;
                    }
                }
                if (!$veh) {
                    throw new RuntimeException('The vehicle picked for ' . ($opt['from']['name'] ?? $l) . ' is not active in the vehicle master. Please pick another.');
                }
                [$tid, $tno] = gp_make_trip($krf, $projectid, $opt, $veh, $dem['demand_no'] . ' | ' . $dem['stockorder_no'] . ' | root ' . number_format($pl['Root'])
                    . ' + scion ' . number_format($pl['Scion']) . ' plants' . ($side !== '' ? ' | ' . $side . ' only (separate vehicle)' : '') . (count($groups) > 1 ? ' | 1 of ' . count($groups) . ' trips' : '')
                    . ($veh['trips'] > 1 ? ' | ' . $veh['trips'] . ' trips' : '')
                    . ($veh['over'] > 0 ? ' | all in one trip, ' . number_format($veh['over']) . ' over capacity' : '') . ' | ' . $opt['km'] . ' km | by ' . gf_user(),
                    ['status' => 'Planned', 'purpose' => 'Root / scion plants for grafting', 'type' => 'Polyhouse to Grafting',
                     'note' => 'Planned in Grafting Demand Allocation ' . $dem['demand_no'] . ' by ' . gf_user()]);
                $vname = trim($veh['name'] . ' ' . $veh['no']);
                gf_exec($krf, "INSERT INTO krf_graft_demand_trip (demand_id, demand_no, projectid, from_locationid, from_location_name, roottype, vehicle_trip_id, trip_no,
                        vehicle_id, vehicle_name, root_plants, scion_plants, trips, one_trip, freight_km, freight_amount, status, created_by)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Active',?)",
                    [$id, $dem['demand_no'], $projectid, $l, $opt['from']['name'] ?? null, $side !== '' ? $side : null, $tid, $tno, $veh['id'], $vname, $pl['Root'], $pl['Scion'],
                     max(1, (int) $veh['trips']), $oneTrip ? 1 : 0, $opt['km'], $veh['total'], gf_user()])->close();
                $made[] = ['tid' => $tid, 'tno' => $tno, 'vid' => $veh['id'], 'vname' => $vname, 'km' => $opt['km'], 'amt' => (float) $veh['total']];
                $trip .= ' ' . ($opt['from']['name'] ?? $l) . ($side !== '' ? ' (' . strtolower($side) . ')' : '') . ': ' . $vname . ', trip ' . $tno . ($veh['trips'] > 1 ? ' (' . $veh['trips'] . ' trips)' : '')
                    . ($veh['over'] > 0 ? ' (all in one trip, ' . number_format($veh['over']) . ' plants over capacity)' : '')
                    . ', ' . $opt['km'] . ' km, freight Rs ' . number_format($veh['total'], 2) . '.';
            }
        }
        // demand row = all trips together (first trip id kept for old pages; numbers / names joined; freight added; km only when one trip)
        $tf = $made ? [$made[0]['tid'], implode(', ', array_column($made, 'tno')), $made[0]['vid'], mb_substr(implode(' + ', array_column($made, 'vname')), 0, 255),
                count($made) === 1 ? $made[0]['km'] : null, array_sum(array_column($made, 'amt'))]
            : [null, null, null, null, null, null];
        gf_exec($krf, "UPDATE krf_graft_demand SET vehicle_trip_id = ?, trip_no = ?, vehicle_id = ?, vehicle_name = ?, freight_km = ?, freight_amount = ? WHERE id = ?",
            array_merge($tf, [$id]))->close();
        $krf->commit();
        gf_ok($tot, 'Allocation saved for ' . $dem['demand_no'] . ': root ' . number_format($tot['Root']) . ', scion ' . number_format($tot['Scion']) . '.' . $trip);
    }
    /* ---------- Polyhouse > Mark Ready for Grafting (sql 36): scan one tray, its bed's Polyhouse trays become Ready for Grafting ---------- */
    if ($action === 'ready_scan') {
        $code = trim((string) gf_post('barcode'));
        if ($code === '') {
            gf_fail('Please scan a tray.');
        }
        $t = gr_find_tray($krf, $hrmconn ?? null, $projectid, $code);
        $t += gf_graft_name((string) $t['product_name']);
        gf_ok($t);
    }

    if ($action === 'ready_mark') {
        $code = trim((string) gf_post('barcode'));
        if ($code === '') {
            gf_fail('Please scan a tray.');
        }
        [$mid, $n, $plants, $t] = gr_mark($krf, $hrmconn ?? null, $projectid, $code, mb_substr(gf_post('remark'), 0, 400));
        gf_ok(['mark_id' => $mid, 'trays' => $n, 'plants' => $plants], number_format($n) . ' trays (' . number_format($plants) . ' plants) of '
            . $t['polyhouse'] . ' / ' . ($t['bed'] !== '' ? $t['bed'] : 'no bed') . ' (' . $t['roottype'] . ', ' . $t['stockorder_no'] . ') are Ready for Grafting.');
    }

    if ($action === 'ready_undo') {
        $reason = mb_substr(gf_post('reason'), 0, 300);
        if ($reason === '') {
            gf_fail('Please write why it is undone.');
        }
        [$n, $plants, $m] = gr_undo($krf, $projectid, (int) gf_post('id', 0), $reason);
        gf_ok(['trays' => $n], $n ? number_format($n) . ' trays (' . number_format($plants) . ' plants) of ' . $m['polyhouse_name'] . ' / ' . ($m['bed_no'] !== '' ? $m['bed_no'] : 'no bed')
            . ' are back in Polyhouse.' : 'Undone. Its trays had already moved on, so no tray changed.');
    }

    if ($action === 'ready_list') {
        $from = gf_date(gf_post('from'), $today);
        $to = gf_date(gf_post('to'), $today);
        if ($to < $from) {
            gf_fail('"To" date is before "From" date.');
        }
        $rows = gr_list($krf, $hrmconn ?? null, $projectid, $from, $to);
        foreach ($rows as &$r) {
            $r += gf_graft_name((string) $r['product_name']);
        }
        unset($r);
        gf_ok(['marks' => $rows, 'from' => $from, 'to' => $to]);
    }

    if ($action === 'stage_scan') {
        $code = trim((string) gf_post('barcode'));
        if ($code === '') {
            gf_fail('Please scan a grafted tray.');
        }
        $t = gs_find($krf, $hrmconn ?? null, $projectid, $code);
        $t += gf_graft_name((string) $t['product_name']);
        gf_ok($t);
    }

    if ($action === 'stage_move') {
        $code = trim((string) gf_post('barcode'));
        if ($code === '') {
            gf_fail('Please scan a grafted tray.');
        }
        $act = (string) gf_post('step');
        [$mid, $n, $plants, $lost, $t] = gs_move($krf, $hrmconn ?? null, $projectid, $code, $act, max(0, (int) gf_post('trays', 0)),
            (string) gf_post('from'), mb_substr(gf_post('remark'), 0, 400));
        $to = gs_actions()[$act]['to'];
        gf_ok(['move_id' => $mid, 'trays' => $n], number_format($n) . ' trays of ' . $t['stockorder_no'] . ' in ' . gs_bed_text($t) . ' are now ' . $to
            . ($act === 'empty' ? ': ' . number_format($plants - $lost) . ' plants put into other trays' . ($lost ? ', ' . number_format($lost) . ' plants had no empty place and are counted as lost' : '') : ' (' . number_format($plants) . ' plants)') . '.');
    }

    if ($action === 'stage_undo') {
        $reason = mb_substr(gf_post('reason'), 0, 300);
        if ($reason === '') {
            gf_fail('Please write why it is undone.');
        }
        [$n, $m] = gs_undo($krf, $projectid, (int) gf_post('id', 0), $reason);
        gf_ok(['trays' => $n], number_format($n) . ' trays of ' . $m['stockorder_no'] . ' in ' . $m['polyhouse_name'] . ' / ' . ($m['bed_no'] !== '' ? $m['bed_no'] : 'no bed')
            . ' are back in ' . $m['from_status'] . '.');
    }

    if ($action === 'stage_list') {
        $from = gf_date(gf_post('from'), $today);
        $to = gf_date(gf_post('to'), $today);
        if ($to < $from) {
            gf_fail('"To" date is before "From" date.');
        }
        $rows = gs_list($krf, $hrmconn ?? null, $projectid, $from, $to);
        foreach ($rows as &$r) {
            $r += gf_graft_name((string) $r['product_name']);
        }
        unset($r);
        gf_ok(['moves' => $rows, 'from' => $from, 'to' => $to]);
    }

    if ($action === 'stage_beds') {
        $rows = gs_beds($krf, $hrmconn ?? null, $projectid);
        foreach ($rows as &$r) {
            $r += gf_graft_name((string) $r['product_name']);
        }
        unset($r);
        gf_ok(['beds' => $rows, 'today' => $today]);
    }

    if ($action === 'loading_list') {
        $from = gf_date(gf_post('from'), '');
        $to = gf_date(gf_post('to'), '');
        $where = ["a.projectid = ?", "a.status = 'Active'", "g.status <> 'Cancelled'"];
        $params = [$projectid];
        if ($from !== '') {
            $where[] = 'g.grafting_date >= ?';
            $params[] = $from;
        }
        if ($to !== '') {
            $where[] = 'g.grafting_date <= ?';
            $params[] = $to;
        }
        $rows = gf_rows($krf, "SELECT a.*, g.grafting_date, g.demand_date, g.grafting_unit_name, g.product_name, g.clientid, g.root_qty, g.scion_qty,
                   cm.client_name, pm.locationid
            FROM krf_graft_demand_allocation a
            JOIN krf_graft_demand g ON g.id = a.demand_id
            LEFT JOIN krf_client_master cm ON cm.client_id = g.clientid
            LEFT JOIN krf_polyhouse_master pm ON pm.polyhouseid = a.polyhouseid
            WHERE " . implode(' AND ', $where) . "
            ORDER BY g.grafting_date, a.demand_id, a.roottype, a.polyhouse_name, a.bed_no LIMIT 5000", $params);
        $names = gf_location_names($hrmconn ?? null, array_column($rows, 'locationid'));
        $demands = [];
        foreach ($rows as $r) {
            $id = (int) $r['demand_id'];
            if (!isset($demands[$id])) {
                $demands[$id] = [
                    'id' => $id, 'demand_no' => $r['demand_no'], 'grafting_date' => $r['grafting_date'], 'demand_date' => $r['demand_date'], 'stockorder_no' => $r['stockorder_no'],
                    'product_name' => $r['product_name'], 'client_name' => $r['client_name'] ?: $r['clientid'], 'grafting_unit_name' => $r['grafting_unit_name'],
                    'root_qty' => (int) $r['root_qty'], 'scion_qty' => (int) $r['scion_qty'], 'beds' => [],
                ];
            }
            $size = (int) $r['tray_size'];
            $demands[$id]['beds'][] = [
                'allocation_id' => (int) $r['id'], 'roottype' => $r['roottype'], 'location' => $names[$r['locationid']] ?? ($r['locationid'] ?: 'No location'),
                'polyhouse' => $r['polyhouse_name'], 'bed' => $r['bed_no'], 'tray_size' => $size, 'alloc_qty' => (int) $r['alloc_qty'],
                'alloc_trays' => $size > 0 ? (int) ceil($r['alloc_qty'] / $size) : 0,
                'loaded_trays' => $r['loaded_at'] ? (int) $r['loaded_trays'] : null, 'loaded_plants' => $r['loaded_at'] ? (int) $r['loaded_plants'] : null,
                'loaded_by' => $r['loaded_by'], 'loaded_at' => $r['loaded_at'], 'scanned_barcode' => $r['scanned_barcode'],
                'test_barcode' => (!$r['loaded_at'] && gf_is_localhost())
                    ? gf_test_tray($krf, $projectid, $r['stockorder_no'], $r['roottype'], (string) $r['polyhouseid'], (string) $r['bed_no'], $size) : '',
            ];
        }
        gf_ok(['demands' => array_values($demands)]);
    }

    if ($action === 'scan_tray' || $action === 'confirm_load') {
        $id = (int) gf_post('demand_id', 0);
        $code = trim((string) gf_post('barcode'));
        if ($id <= 0) {
            gf_fail('Demand is missing.');
        }
        if ($code === '') {
            gf_fail('Please scan a tray.');
        }
        $confirm = $action === 'confirm_load';
        if ($confirm) {
            $krf->begin_transaction();
        }
        $dem = gf_rows($krf, "SELECT * FROM krf_graft_demand WHERE id = ? AND projectid = ?" . ($confirm ? ' FOR UPDATE' : ''), [$id, $projectid]);
        if (!$dem || $dem[0]['status'] === 'Cancelled') {
            if ($confirm) { $krf->rollback(); }
            gf_fail('This demand was not found or is cancelled.');
        }
        $dem = $dem[0];
        // The tray (newest row with this barcode, not edited away)
        $tray = gf_rows($krf, "SELECT d.polyhouseplantid, d.barcode, d.stockorder_no, d.productname, d.roottype, d.status, d.polyhouseid,
                   COALESCE(d.bed_no, '') bed, CAST(d.qtypertray AS SIGNED) tray_size, d.lotno, COALESCE(pm.polyhousename, d.polyhouseid) polyhouse, pm.locationid
            FROM krf_polyhouse_plant_details d
            LEFT JOIN krf_polyhouse_master pm ON pm.polyhouseid = d.polyhouseid
            WHERE d.projectid = ? AND d.barcode = ? AND (d.tedit IS NULL OR d.tedit = '')
            ORDER BY d.polyhouseplantid DESC LIMIT 1", [$projectid, $code]);
        if (!$tray) {
            if ($confirm) { $krf->rollback(); }
            gf_fail('Tray ' . $code . ' was not found.');
        }
        $t = $tray[0];
        $t['location'] = gf_location_names($hrmconn ?? null, [$t['locationid']])[$t['locationid']] ?? ($t['locationid'] ?: 'No location');
        $where = 'Tray ' . $t['barcode'] . ': ' . $t['location'] . ' / ' . $t['polyhouse'] . ' / ' . ($t['bed'] !== '' ? $t['bed'] : 'no bed') . ' (' . $t['roottype'] . ', ' . $t['stockorder_no'] . ')';
        $stop = '';
        if ($t['stockorder_no'] !== $dem['stockorder_no']) {
            $stop = $where . ' is not of order ' . $dem['stockorder_no'] . '.';
        } elseif (!in_array($t['status'], ['Polyhouse', 'Ready for Grafting'], true)) {
            $stop = $where . ' is not in the polyhouse now (status: ' . $t['status'] . ').';
        }
        $al = null;
        if ($stop === '') {
            $als = gf_rows($krf, "SELECT * FROM krf_graft_demand_allocation WHERE demand_id = ? AND status = 'Active' AND roottype = ?
                    AND polyhouseid = ? AND bed_no = ? AND tray_size = ?" . ($confirm ? ' FOR UPDATE' : ''),
                [$id, $t['roottype'], $t['polyhouseid'], $t['bed'], $t['tray_size']]);
            if (!$als) {
                $stop = $where . ' is not in a bed allocated to ' . $dem['demand_no'] . '.';
            } elseif ($als[0]['loaded_at']) {
                $stop = 'This bed is already loaded for ' . $dem['demand_no'] . ' (' . number_format($als[0]['loaded_trays']) . ' trays by ' . $als[0]['loaded_by'] . ').';
            } elseif ((int) $als[0]['ready_only'] === 1 && $t['status'] !== 'Ready for Grafting') {
                // sql 36: allocations saved after the change load only Ready for Grafting trays
                $stop = $where . ' is not Ready for Grafting yet. Mark its bed Ready for Grafting first (Polyhouse > Mark Ready for Grafting).';
            } else {
                $al = $als[0];
            }
        }
        if ($stop !== '') {
            if ($confirm) { $krf->rollback(); }
            gf_fail($stop);
        }
        $move = gf_load_trays($krf, $al, (int) $t['polyhouseplantid'], $confirm);
        $plants = array_sum(array_column($move, 'plants'));
        $info = ['tray' => $t, 'allocation_id' => (int) $al['id'], 'alloc_qty' => (int) $al['alloc_qty'], 'tray_size' => (int) $al['tray_size'],
                 'trays' => count($move), 'plants' => $plants, 'barcodes' => array_column($move, 'barcode')];
        if (!$confirm) {
            gf_ok($info);
        }
        if (!$move) {
            $krf->rollback();
            gf_fail((int) $al['ready_only'] === 1 ? 'No tray of this bed is Ready for Grafting now.' : 'No tray of this bed is in the polyhouse now.');
        }
        $ids = array_map('intval', array_column($move, 'polyhouseplantid'));
        $user = gf_user();
        $note = "[Moved to 'Move for Grafting' | " . count($ids) . ' tray(s) by ' . $user . ' on ' . date('d-M-Y h:i A') . ' | Note: Grafting demand ' . $dem['demand_no'] . ']';
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = gf_exec($krf, "UPDATE krf_polyhouse_plant_details
            SET status = 'Move for Grafting', move_at = CURDATE(), updated_by = ?,
                movementremark = IF(movementremark IS NULL OR movementremark = '', ?, CONCAT(movementremark, '\n', ?))
            WHERE status IN ('Polyhouse', 'Ready for Grafting') AND polyhouseplantid IN ($in)", array_merge([$user, $note, $note], $ids));
        $n = $st->affected_rows;
        $st->close();
        if ($n !== count($ids)) {
            $krf->rollback();
            gf_fail('Some trays changed while loading. Please scan again.');
        }
        foreach ($move as $m) {
            gf_exec($krf, "INSERT INTO krf_graft_demand_loading
                    (allocation_id, demand_id, demand_no, projectid, stockorder_no, roottype, polyhouseplantid, barcode, polyhouseid, bed_no,
                     plants, previous_status, new_status, scanned_barcode, sent_by, sent_at, created_by)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,'Move for Grafting',?,?,NOW(),?)",
                [$al['id'], $id, $dem['demand_no'], $projectid, $dem['stockorder_no'], $al['roottype'], $m['polyhouseplantid'], $m['barcode'],
                 $al['polyhouseid'], $al['bed_no'], $m['plants'], $m['status'], $t['barcode'], $user, $user])->close();
        }
        gf_exec($krf, "UPDATE krf_graft_demand_allocation SET loaded_trays = ?, loaded_plants = ?, scanned_barcode = ?, loaded_by = ?, loaded_at = NOW()
            WHERE id = ?", [count($ids), $plants, $t['barcode'], $user, $al['id']])->close();
        // trip of this tray's location (one trip per location); old allocations: the single trip on the demand
        $trips = gf_demand_trips($krf, $id, (string) $t['locationid'], (string) $t['roottype']);   // root and scion can have separate trips
        foreach ($trips ?: [$dem['vehicle_trip_id']] as $tid) {
            gp_trip_set($krf, $tid ? (int) $tid : null, 'Dispatched', 'Trays of ' . $dem['demand_no'] . ' loaded by ' . $user);
        }
        $krf->commit();
        gf_ok($info, count($ids) . ' trays (' . number_format($plants) . ' plants) of ' . $t['polyhouse'] . ' / ' . $t['bed'] . ' moved for grafting.');
    }

    if ($action === 'receive_detail') {
        $id = (int) gf_post('id', 0);
        $dem = gf_rows($krf, "SELECT g.*, cm.client_name FROM krf_graft_demand g LEFT JOIN krf_client_master cm ON cm.client_id = g.clientid
            WHERE g.id = ? AND g.projectid = ?", [$id, $projectid]);
        if (!$dem) {
            gf_fail('Demand not found.');
        }
        $pending = gf_rows($krf, "SELECT l.roottype, COALESCE(pm.polyhousename, l.polyhouseid) polyhouse, l.bed_no bed,
                   COUNT(*) trays, SUM(l.plants) plants, MIN(l.barcode) first_barcode, MAX(l.barcode) last_barcode,
                   MAX(l.sent_by) sent_by, MAX(l.sent_at) sent_at
            FROM krf_graft_demand_loading l
            LEFT JOIN krf_polyhouse_master pm ON pm.polyhouseid = l.polyhouseid
            WHERE l.demand_id = ? AND l.received_at IS NULL
            GROUP BY l.roottype, polyhouse, l.bed_no
            ORDER BY l.roottype, polyhouse, l.bed_no", [$id]);
        $receipts = gf_rows($krf, "SELECT * FROM krf_graft_demand_receipt WHERE demand_id = ? ORDER BY id DESC", [$id]);
        gf_ok(['demand' => $dem[0], 'pending' => $pending, 'receipts' => $receipts]);
    }

    if ($action === 'receive_demand') {
        $id = (int) gf_post('id', 0);
        $rootQ = gf_post('root_qty', '');
        $scionQ = gf_post('scion_qty', '');
        $remark = mb_substr(gf_post('remark'), 0, 500);
        if (!preg_match('/^\d+$/', (string) $rootQ) || !preg_match('/^\d+$/', (string) $scionQ)) {
            gf_fail('Please enter the root and scion plants received (whole numbers, 0 or more).');
        }
        $rootQ = (int) $rootQ;
        $scionQ = (int) $scionQ;
        $krf->begin_transaction();
        $dem = gf_rows($krf, "SELECT * FROM krf_graft_demand WHERE id = ? AND projectid = ? FOR UPDATE", [$id, $projectid]);
        if (!$dem) {
            $krf->rollback();
            gf_fail('Demand not found.');
        }
        $dem = $dem[0];
        // Every tray sent for this demand and not yet received
        $rows = gf_rows($krf, "SELECT id, roottype, plants FROM krf_graft_demand_loading WHERE demand_id = ? AND received_at IS NULL FOR UPDATE", [$id]);
        if (!$rows) {
            $krf->rollback();
            gf_fail('Nothing is waiting to be received for ' . $dem['demand_no'] . '.');
        }
        $sent = ['Root' => [0, 0], 'Scion' => [0, 0]];
        foreach ($rows as $r) {
            $sent[$r['roottype']][0]++;
            $sent[$r['roottype']][1] += (int) $r['plants'];
        }
        $errors = [];
        if ($rootQ > $sent['Root'][1]) {
            $errors[] = 'Root received (' . number_format($rootQ) . ') is more than the root plants sent (' . number_format($sent['Root'][1]) . ').';
        }
        if ($scionQ > $sent['Scion'][1]) {
            $errors[] = 'Scion received (' . number_format($scionQ) . ') is more than the scion plants sent (' . number_format($sent['Scion'][1]) . ').';
        }
        if ($errors) {
            $krf->rollback();
            gf_fail(implode("\n", $errors));
        }
        $user = gf_user();
        $st = gf_exec($krf, "INSERT INTO krf_graft_demand_receipt
                (demand_id, demand_no, projectid, stockorder_no, sent_root_trays, sent_root_plants, sent_scion_trays, sent_scion_plants,
                 received_root_plants, received_scion_plants, remark, received_by, received_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())",
            [$id, $dem['demand_no'], $projectid, $dem['stockorder_no'], $sent['Root'][0], $sent['Root'][1], $sent['Scion'][0], $sent['Scion'][1],
             $rootQ, $scionQ, $remark !== '' ? $remark : null, $user]);
        $rid = $krf->insert_id;
        $st->close();
        $ids = array_map('intval', array_column($rows, 'id'));
        $in = implode(',', array_fill(0, count($ids), '?'));
        gf_exec($krf, "UPDATE krf_graft_demand_loading SET receipt_id = ?, received_by = ?, received_at = NOW()
            WHERE received_at IS NULL AND id IN ($in)", array_merge([$rid, $user], $ids))->close();
        // vehicle trip Delivered when every allocated bed is loaded and nothing is waiting to be received
        $left = gf_rows($krf, "SELECT (SELECT COUNT(*) FROM krf_graft_demand_allocation WHERE demand_id = ? AND status = 'Active' AND loaded_at IS NULL)
            + (SELECT COUNT(*) FROM krf_graft_demand_loading WHERE demand_id = ? AND received_at IS NULL) n", [$id, $id]);
        if ((int) $left[0]['n'] === 0) {
            foreach (gf_demand_trips($krf, $id) ?: [$dem['vehicle_trip_id']] as $tid) {   // every trip of the demand
                gp_trip_set($krf, $tid ? (int) $tid : null, 'Delivered', 'Root / scion of ' . $dem['demand_no'] . ' received by ' . $user);
            }
        }
        $krf->commit();
        gf_ok(['receipt_id' => $rid], 'Received for ' . $dem['demand_no'] . ': root ' . number_format($rootQ) . ', scion ' . number_format($scionQ) . ' plants.');
    }

    if ($action === 'cancel_demand') {
        $id = (int) gf_post('id', 0);
        $reason = mb_substr(gf_post('reason'), 0, 500);
        if ($id <= 0) {
            gf_fail('Demand is missing.');
        }
        if ($reason === '') {
            gf_fail('Please write why the demand is cancelled.');
        }
        $al = gf_rows($krf, "SELECT COUNT(*) n FROM krf_graft_demand_allocation WHERE demand_id = ? AND status = 'Active'", [$id]);
        if ((int) $al[0]['n'] > 0) {
            gf_fail('This demand is already allocated in Grafting Demand Allocation. It cannot be cancelled here.');
        }
        $st = gf_exec($krf, "UPDATE krf_graft_demand SET status = 'Cancelled', cancelled_by = ?, cancelled_at = NOW(), cancel_reason = ?
            WHERE id = ? AND projectid = ? AND status = 'Open'", [gf_user(), $reason, $id, $projectid]);
        $n = $st->affected_rows;
        $st->close();
        if ($n !== 1) {
            gf_fail('Only an open demand can be cancelled.');
        }
        gf_ok([], 'Demand cancelled.');
    }

    /* ---------- Labour Allocation: per production order; each Allocate save is one row with its own tray stickers ---------- */
    if ($action === 'labour_list') {
        $date = gf_date(gf_post('date'), $today);
        $stock = gf_order_stock($krf, $projectid);
        $rows = [];
        if ($stock) {
            $day = [];
            foreach (gf_rows($krf, "SELECT stockorder_no, SUM(given_trays) trays, COUNT(DISTINCT labourid) labours
                    FROM krf_graft_labour_allocation WHERE projectid = ? AND status = 'Active' AND alloc_date = ? GROUP BY stockorder_no", [$projectid, $date]) as $r) {
                $day[$r['stockorder_no']] = $r;
            }
            // sowing date of the root / scion trays received for the order
            $sow = [];
            foreach (gf_rows($krf, "SELECT g.stockorder_no, l.roottype,
                        MIN(COALESCE(p.sowing_date, p.sowingdate_internal)) sow_from, MAX(COALESCE(p.sowing_date, p.sowingdate_internal)) sow_to
                    FROM krf_graft_demand_loading l
                    JOIN krf_graft_demand g ON g.id = l.demand_id
                    JOIN krf_polyhouse_plant_details p ON p.polyhouseplantid = l.polyhouseplantid
                    WHERE g.projectid = ? AND g.status <> 'Cancelled' AND l.received_at IS NOT NULL
                    GROUP BY g.stockorder_no, l.roottype", [$projectid]) as $r) {
                $sow[$r['stockorder_no']][$r['roottype'] === 'Root' ? 'root' : 'scion'] = [$r['sow_from'], $r['sow_to']];
            }
            $ids = array_column($stock, 'demand_id');
            $info = [];
            foreach (gf_rows($krf, "SELECT id, product_name FROM krf_graft_demand WHERE id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")", $ids) as $g) {
                $info[(int) $g['id']] = $g;
            }
            foreach ($stock as $k => $st) {
                $d = $day[$k] ?? ['trays' => 0, 'labours' => 0];
                $rows[] = $st + ['product_name' => $info[$st['demand_id']]['product_name'] ?? '', 'day_trays' => (int) $d['trays'], 'day_labours' => (int) $d['labours'],
                    'sow_root' => $sow[$k]['root'] ?? null, 'sow_scion' => $sow[$k]['scion'] ?? null];
            }
            usort($rows, function ($x, $y) { return $x['stockorder_no'] <=> $y['stockorder_no']; });
        }
        $units = [];   // every active grafting unit of Polyhouse Master (picker on the page)
        foreach (gf_units($krf, $projectid) as $u) {
            $units[] = ['id' => (int) $u['polyhouseid'], 'name' => $u['polyhousename']];
        }
        gf_ok(['rows' => $rows, 'date' => $date, 'units' => $units]);
    }

    if ($action === 'labour_detail') {
        $order = trim((string) gf_post('order'));
        $date = gf_date(gf_post('date'), $today);
        $stock = gf_order_stock($krf, $projectid, [$order])[$order] ?? null;
        if (!$stock) {
            gf_fail('No plants are received yet for order ' . $order . '.');
        }
        $dem = gf_rows($krf, "SELECT id, stockorder_no, product_name, grafting_unit_id FROM krf_graft_demand WHERE id = ?", [$stock['demand_id']])[0];
        $units = gf_units($krf, $projectid);
        if (!$units) {
            gf_fail('No grafting unit in the polyhouse master (structure type GraftingUnit).');
        }
        $unit = (int) gf_post('unit', 0);
        if (!isset($units[$unit])) {
            $unit = isset($units[(int) $dem['grafting_unit_id']]) ? (int) $dem['grafting_unit_id'] : (int) array_key_first($units);
        }
        $loc = (string) $units[$unit]['locationid'];
        $labours = gf_labours($hrmconn ?? null, $loc, false);
        if (!$labours) {
            // nobody has grafting skill = yes at this location: every active labour
            $labours = gf_labours($hrmconn ?? null, $loc, true);
        }
        $mine = [];
        foreach (gf_rows($krf, "SELECT labourid, SUM(given_trays) trays FROM krf_graft_labour_allocation
                WHERE projectid = ? AND stockorder_no = ? AND alloc_date = ? AND status = 'Active' GROUP BY labourid", [$projectid, $order, $date]) as $r) {
            $mine[$r['labourid']] = (int) $r['trays'];
        }
        $list = [];
        foreach ($labours as $lid => $name) {
            $list[] = ['labourid' => (string) $lid, 'name' => $name, 'trays' => $mine[$lid] ?? 0];
        }
        $trays = gf_grafted_trays($krf);
        gf_ok([
            'order' => $order, 'product_name' => $dem['product_name'], 'stock' => $stock, 'date' => $date, 'labours' => $list,
            'units' => array_values(array_map(function ($u) { return ['id' => (int) $u['polyhouseid'], 'name' => $u['polyhousename']]; }, $units)), 'unit' => $unit,
            'tray' => $trays ? $trays[0] : null,
            'target' => gf_master_targets($krf, $projectid, [$loc], $date, $date)[$loc][$date] ?? null,
        ]);
    }

    if ($action === 'labour_history') {
        // Allocate page: one labour's last 5 days (up to the allocation day): trays given, finished (scanned), master target, bonus
        // Same rules as the Bonus Report: bonus = finished - target of the day; no target = no bonus; today with nothing scanned = not counted yet.
        $lid = trim((string) gf_post('labourid'));
        $to = gf_date(gf_post('date'), $today);
        $from = date('Y-m-d', strtotime($to . ' -4 day'));
        $unitLoc = '';
        $units = gf_units($krf, $projectid);
        if (isset($units[(int) gf_post('unit', 0)])) {
            $unitLoc = (string) $units[(int) gf_post('unit', 0)]['locationid'];
        }
        if ($lid === '') {
            gf_fail('Labour is missing.');
        }
        $rows = gf_rows($krf, "SELECT a.alloc_date, a.locationid, a.stockorder_no, a.given_trays, COALESCE(s.n, 0) finished
            FROM krf_graft_labour_allocation a
            LEFT JOIN (SELECT labour_allocation_id, COUNT(*) n FROM krf_graft_done_tray WHERE scanned_at IS NOT NULL GROUP BY labour_allocation_id) s
              ON s.labour_allocation_id = a.id
            WHERE a.projectid = ? AND a.status = 'Active' AND a.labourid = ? AND a.alloc_date BETWEEN ? AND ?
            ORDER BY a.alloc_date, a.id", [$projectid, $lid, $from, $to]);
        $locs = array_filter(array_merge(array_column($rows, 'locationid'), [$unitLoc]));
        $targets = gf_master_targets($krf, $projectid, $locs, $from, $to);
        $days = [];
        for ($d = $to; $d >= $from; $d = date('Y-m-d', strtotime($d . ' -1 day'))) {
            $days[$d] = ['date' => $d, 'given' => 0, 'finished' => 0, 'orders' => [], 'loc' => $unitLoc];
        }
        foreach ($rows as $r) {
            $x = &$days[$r['alloc_date']];
            $x['given'] += (int) $r['given_trays'];
            $x['finished'] += (int) $r['finished'];
            $x['orders'][$r['stockorder_no']] = $r['stockorder_no'];
            $x['loc'] = (string) $r['locationid'];   // target of the location where the labour worked that day
            unset($x);
        }
        $out = [];
        foreach ($days as $x) {
            $target = $targets[$x['loc']][$x['date']] ?? null;
            $counted = $x['finished'] > 0 || $x['date'] < $today;
            $out[] = ['date' => $x['date'], 'given' => $x['given'], 'finished' => $x['finished'], 'target' => $target,
                'bonus' => ($target !== null && $counted && $x['given'] > 0) ? max(0, $x['finished'] - $target) : null,
                'short' => ($target !== null && $counted && $x['given'] > 0) ? max(0, $target - $x['finished']) : null,
                'orders' => implode(', ', $x['orders'])];
        }
        gf_ok(['labourid' => $lid, 'days' => $out]);
    }

    if ($action === 'labour_add') {
        $order = trim((string) gf_post('order'));
        $unitId = (int) gf_post('unit', 0);
        $date = gf_date(gf_post('date'), '');
        $lid = trim((string) gf_post('labourid'));
        $trays = (string) gf_post('trays');
        if ($date === '' || $date < $today) {
            gf_fail('Trays can be given only for today or a later day.');
        }
        if ($lid === '') {
            gf_fail('Please pick a labour.');
        }
        if (!preg_match('/^\d+$/', $trays) || (int) $trays < 1) {
            gf_fail('Please enter the trays (1 or more).');
        }
        $trays = (int) $trays;
        $units = gf_units($krf, $projectid);
        if (!isset($units[$unitId])) {
            gf_fail('Please pick the grafting unit.');
        }
        $unit = $units[$unitId];
        $tt = gf_grafted_trays($krf);
        if (!$tt) {
            gf_fail('No grafted tray type in the tray master.');
        }
        $tray = $tt[0];
        $cav = (int) $tray['cavity_count'];
        $names = gf_labours($hrmconn ?? null, (string) $unit['locationid'], true, [$lid]);
        if (!isset($names[$lid])) {
            gf_fail('Labour ' . $lid . ' is not an active labour of ' . $unit['polyhousename'] . '\'s location.');
        }
        $krf->begin_transaction();
        // lock the order's demands, so two people cannot give away the same plants at once
        gf_rows($krf, "SELECT id FROM krf_graft_demand WHERE projectid = ? AND stockorder_no = ? FOR UPDATE", [$projectid, $order]);
        $stock = gf_order_stock($krf, $projectid, [$order])[$order] ?? null;
        if (!$stock) {
            $krf->rollback();
            gf_fail('No plants are received yet for order ' . $order . '.');
        }
        $free = $stock['usable'] - $stock['allocated'];
        if ($trays * $cav > $free) {
            $krf->rollback();
            gf_fail('Only ' . number_format(max(0, intdiv(max(0, $free), $cav))) . ' trays (' . number_format(max(0, $free)) . ' plants) are left to give for order ' . $order . '.');
        }
        $dem = gf_rows($krf, "SELECT * FROM krf_graft_demand WHERE id = ?", [$stock['demand_id']])[0];
        $user = gf_user();
        gf_exec($krf, "INSERT INTO krf_graft_labour_allocation
                (projectid, alloc_date, demand_id, demand_no, stockorder_no, product_name, grafting_unit_id, grafting_unit_name, locationid,
                 labourid, labourname, tray_id, tray_code, tray_name, plants_per_tray, given_trays, given_plants, status, created_by)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Active',?)",
            [$projectid, $date, $dem['id'], $dem['demand_no'], $order, $dem['product_name'], $unitId, $unit['polyhousename'], $unit['locationid'],
             $lid, $names[$lid], $tray['tray_id'], $tray['tray_code'], $tray['tray_name'], $cav, $trays, $trays * $cav, $user])->close();
        $aid = $krf->insert_id;
        $a = gf_rows($krf, "SELECT * FROM krf_graft_labour_allocation WHERE id = ?", [$aid])[0];
        $made = gf_make_stickers($krf, $projectid, $a, $user);
        $krf->commit();
        gf_ok(['id' => $aid, 'stickers' => $made], 'Saved: ' . $trays . ' trays to ' . $names[$lid] . ' (' . $unit['polyhousename'] . ').');
    }

    /* ---------- Stickers: allocation rows of an order, print their tray stickers ---------- */
    if ($action === 'sticker_list') {
        // one order (Stickers page), or every order with allocation date from / to (Allocated Trays page)
        $order = trim((string) gf_post('order'));
        $where = "a.projectid = ? AND a.status = 'Active'";
        $p = [$projectid];
        if ($order !== '') {
            $where .= ' AND a.stockorder_no = ?';
            $p[] = $order;
        } else {
            $from = gf_date(gf_post('from'), '');
            $to = gf_date(gf_post('to'), '');
            if ($from !== '') {
                $where .= ' AND a.alloc_date >= ?';
                $p[] = $from;
            }
            if ($to !== '') {
                $where .= ' AND a.alloc_date <= ?';
                $p[] = $to;
            }
        }
        $rows = gf_rows($krf, "SELECT a.id, a.alloc_date, a.labourid, a.labourname, a.grafting_unit_id, a.grafting_unit_name, a.given_trays, a.stockorder_no, a.product_name,
                a.created_by, a.created_at,
                COUNT(dt.id) made, COALESCE(SUM(dt.print_count > 0), 0) printed, COALESCE(SUM(dt.scanned_at IS NOT NULL), 0) scanned
            FROM krf_graft_labour_allocation a LEFT JOIN krf_graft_done_tray dt ON dt.labour_allocation_id = a.id
            WHERE $where
            GROUP BY a.id ORDER BY a.alloc_date DESC, a.id DESC LIMIT 5000", $p);
        $units = [];   // every active grafting unit of Polyhouse Master, for the filter
        foreach (gf_units($krf, $projectid) as $u) {
            $units[] = ['id' => (int) $u['polyhouseid'], 'name' => $u['polyhousename']];
        }
        gf_ok(['rows' => $rows, 'order' => $order, 'units' => $units]);
    }

    if ($action === 'sticker_view') {
        $id = (int) gf_post('id', 0);
        $krf->begin_transaction();
        $a = gf_rows($krf, "SELECT * FROM krf_graft_labour_allocation WHERE id = ? AND projectid = ? AND status = 'Active' FOR UPDATE", [$id, $projectid]);
        if (!$a) {
            $krf->rollback();
            gf_fail('Row not found. Please refresh.');
        }
        $a = $a[0];
        gf_make_stickers($krf, $projectid, $a, gf_user());   // rows allocated before stickers existed
        $st = gf_rows($krf, "SELECT id, barcode, tray_no, plants, print_count, last_printed_at, scanned_at, bedrackname, shelf_level, is_bonus
            FROM krf_graft_done_tray WHERE labour_allocation_id = ? ORDER BY tray_no", [$id]);
        $krf->commit();
        gf_ok(['row' => ['id' => (int) $a['id'], 'alloc_date' => $a['alloc_date'], 'labourid' => $a['labourid'], 'labourname' => $a['labourname'],
            'stockorder_no' => $a['stockorder_no'], 'grafting_unit_name' => $a['grafting_unit_name'], 'given_trays' => (int) $a['given_trays'],
            'dispatch_date' => gf_order_dispatch($krf, $projectid, [$a['stockorder_no']])[$a['stockorder_no']] ?? ''], 'stickers' => $st]);
    }
    if ($action === 'sticker_print') {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) gf_post('ids')))));
        if (!$ids) {
            gf_fail('Nothing to print.');
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $krf->begin_transaction();
        $user = gf_user();
        // rows allocated before stickers existed get their stickers now
        foreach (gf_rows($krf, "SELECT * FROM krf_graft_labour_allocation WHERE id IN ($in) AND projectid = ? AND status = 'Active' FOR UPDATE", array_merge($ids, [$projectid])) as $a) {
            gf_make_stickers($krf, $projectid, $a, $user);
        }
        // trays = sticker ids ticked in the View popup (only those); else every sticker of the rows (only_new: not printed yet)
        $pick = array_values(array_filter(array_map('intval', explode(',', (string) gf_post('trays')))));
        $pickSql = $pick ? ' AND dt.id IN (' . implode(',', array_fill(0, count($pick), '?')) . ')' : '';
        $labels = gf_rows($krf, "SELECT dt.id, dt.barcode, dt.stockorder_no, dt.labourid, dt.labourname, dt.grafting_unit_name, dt.work_date, dt.tray_no, a.given_trays
            FROM krf_graft_done_tray dt JOIN krf_graft_labour_allocation a ON a.id = dt.labour_allocation_id
            WHERE dt.labour_allocation_id IN ($in) AND a.status = 'Active'" . (gf_post('only_new') === '1' ? ' AND dt.print_count = 0' : '') . $pickSql . "
            ORDER BY a.alloc_date, a.id, dt.tray_no", array_merge($ids, $pick));
        if (!$labels) {
            $krf->rollback();
            gf_fail(gf_post('only_new') === '1' ? 'All stickers are already printed.' : 'No sticker to print.');
        }
        $disp = gf_order_dispatch($krf, $projectid, array_column($labels, 'stockorder_no'));
        foreach ($labels as &$l) {
            $l['dispatch_date'] = $disp[$l['stockorder_no']] ?? '';
        }
        unset($l);
        $krf->commit();   // stickers made; they count as printed only when the page says the printer took them (sticker_printed)
        gf_ok(['tspl' => gf_tspl($labels), 'count' => count($labels), 'ids' => array_column($labels, 'id')]);
    }

    if ($action === 'sticker_printed') {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) gf_post('ids')))));
        if ($ids) {
            gf_exec($krf, "UPDATE krf_graft_done_tray SET print_count = print_count + 1, last_printed_at = NOW() WHERE projectid = ? AND id IN ("
                . implode(',', array_fill(0, count($ids), '?')) . ")", array_merge([$projectid], $ids))->close();
        }
        gf_ok(['count' => count($ids)]);
    }

    /* ---------- Set Target (target.php, user 2026-12-10): day target per labour, per grafting unit location and date.
       Same table as the old "Set Grafting Target" (krf_grafting_target_daily), so both modules see the same targets.
       Rows saved here have productid '' (target is per location, not per product); the Allocate page / Bonus Report read
       location + date only (gf_master_targets, latest row wins). Delete = tedit 'deleted' on every row of that location + date. ---------- */
    if ($action === 'target_list') {
        $from = gf_date(gf_post('from'), date('Y-m-01'));
        $to = gf_date(gf_post('to'), date('Y-m-t'));
        if ($to < $from) {
            gf_fail('"To" date is before "From" date.');
        }
        $units = [];
        foreach (gf_units($krf, $projectid) as $u) {
            $units[] = ['id' => (int) $u['polyhouseid'], 'name' => $u['polyhousename'], 'locationid' => (string) $u['locationid']];
        }
        // one row per location + date: the latest row (the one the module uses)
        $rows = gf_rows($krf, "SELECT t.id, t.locationid, t.target_date, t.target_traycount, t.trayid, t.plantpertray, t.productid,
                COALESCE(NULLIF(t.update_by, ''), t.created_by) set_by, t.updated_at
            FROM krf_grafting_target_daily t
            JOIN (SELECT MAX(id) id FROM krf_grafting_target_daily
                  WHERE projectid = ? AND target_date BETWEEN ? AND ? AND (tedit IS NULL OR tedit = '') GROUP BY locationid, target_date) l ON l.id = t.id
            ORDER BY t.target_date DESC, t.locationid", [(string) $projectid, $from, $to]);
        $names = gf_location_names($hrmconn ?? null, array_merge(array_column($rows, 'locationid'), array_column($units, 'locationid')));
        $trays = [];
        foreach (gf_grafted_trays($krf) as $t) {
            $trays[] = ['id' => (int) $t['tray_id'], 'name' => $t['tray_name'], 'cavity' => (int) $t['cavity_count']];
        }
        gf_ok(['rows' => $rows, 'units' => $units, 'locations' => $names, 'trays' => $trays, 'from' => $from, 'to' => $to]);
    }

    if ($action === 'target_save') {
        $units = gf_units($krf, $projectid);
        $uid = (int) gf_post('unit', 0);
        if (!isset($units[$uid])) {
            gf_fail('Please pick the grafting unit.');
        }
        $loc = (string) $units[$uid]['locationid'];
        if ($loc === '') {
            gf_fail('This grafting unit has no location in Polyhouse Master.');
        }
        $from = gf_date(gf_post('from'), '');
        $to = gf_date(gf_post('to'), $from);
        if ($from === '') {
            gf_fail('Please pick the date.');
        }
        if ($to < $from) {
            gf_fail('"To" date is before "From" date.');
        }
        if ((strtotime($to) - strtotime($from)) / 86400 > 366) {
            gf_fail('Please pick at most one year.');
        }
        $tr = (string) gf_post('trays', '');
        if (!preg_match('/^\d+$/', $tr) || (int) $tr < 1) {
            gf_fail('Please enter the target trays per labour (a whole number, 1 or more).');
        }
        $tr = (int) $tr;
        $trayId = (int) gf_post('trayid', 0);
        $ppt = max(0, (int) gf_post('plantpertray', 0));
        $skipTue = gf_post('skip_tuesday') === '1';   // Tuesday = weekly off (user, 2026-12-10)
        $user = gf_user();
        $n = 0;
        $krf->begin_transaction();
        for ($d = $from; $d <= $to; $d = date('Y-m-d', strtotime($d . ' +1 day'))) {
            if ($skipTue && date('w', strtotime($d)) === '2') {
                continue;
            }
            // rows of the old page (per product) for this location + date get the same target, so no old number wins later
            gf_exec($krf, "UPDATE krf_grafting_target_daily SET target_traycount = ?, trayid = ?, plantpertray = ?, target_plants = ?, update_by = ?, updated_at = NOW()
                WHERE projectid = ? AND locationid = ? AND target_date = ? AND (tedit IS NULL OR tedit = '')",
                [$tr, $trayId ?: null, $ppt ?: null, $ppt ? $ppt * $tr : null, $user, (string) $projectid, $loc, $d])->close();
            gf_exec($krf, "INSERT INTO krf_grafting_target_daily (projectid, productid, product_sku, locationid, target_date, trayid, target_traycount, target_plants, plantpertray, remarks, created_by)
                VALUES (?, '', '', ?, ?, ?, ?, ?, ?, 'krf_grafting Set Target', ?)
                ON DUPLICATE KEY UPDATE target_traycount = VALUES(target_traycount), trayid = VALUES(trayid), target_plants = VALUES(target_plants),
                    plantpertray = VALUES(plantpertray), update_by = VALUES(created_by), updated_at = NOW(), tedit = NULL, teditremark = NULL, id = LAST_INSERT_ID(id)",
                [(string) $projectid, $loc, $d, $trayId ? (string) $trayId : null, $tr, $ppt ? $ppt * $tr : null, $ppt ?: null, $user])->close();
            $n++;
        }
        if (!$n) {
            $krf->rollback();
            gf_fail('No day to save (only Tuesdays picked).');
        }
        $krf->commit();
        gf_ok(['days' => $n], 'Target ' . $tr . ' trays per labour saved for ' . $units[$uid]['polyhousename'] . ': ' . $n . ' day' . ($n > 1 ? 's' : '') . ' (' . gf_dmy($from) . ($to !== $from ? ' to ' . gf_dmy($to) : '') . ').');
    }

    if ($action === 'target_delete') {
        $id = (int) gf_post('id', 0);
        $t = gf_rows($krf, "SELECT locationid, target_date FROM krf_grafting_target_daily WHERE id = ? AND projectid = ?", [$id, (string) $projectid]);
        if (!$t) {
            gf_fail('Target not found. Please refresh.');
        }
        gf_exec($krf, "UPDATE krf_grafting_target_daily SET tedit = 'deleted', teditremark = ?, update_by = ?, updated_at = NOW()
            WHERE projectid = ? AND locationid = ? AND target_date = ? AND (tedit IS NULL OR tedit = '')",
            ['Deleted on krf_grafting Set Target', gf_user(), (string) $projectid, $t[0]['locationid'], $t[0]['target_date']])->close();
        gf_ok([], 'Target of ' . gf_dmy($t[0]['target_date']) . ' deleted.');
    }

    if ($action === 'alloc_more') {
        // Allocated Trays "+ More" (user, 2026-12-10): give MORE trays to the same row (same labour, order, unit, day), new stickers only for
        // the added trays (T21..T30 of 30). Only rows of today or later (past days stay as they were for the bonus). trays = 0: only the info.
        $id = (int) gf_post('id', 0);
        $more = (string) gf_post('trays', '0');
        if (!preg_match('/^\d+$/', $more)) {
            gf_fail('Please enter the trays (a whole number).');
        }
        $more = (int) $more;
        $krf->begin_transaction();
        $a = gf_rows($krf, "SELECT * FROM krf_graft_labour_allocation WHERE id = ? AND projectid = ? AND status = 'Active' FOR UPDATE", [$id, $projectid]);
        if (!$a) {
            $krf->rollback();
            gf_fail('Row not found. Please refresh.');
        }
        $a = $a[0];
        if ($a['alloc_date'] < $today) {
            $krf->rollback();
            gf_fail('This row is of ' . gf_dmy($a['alloc_date']) . '. More trays can be added only to rows of today or a later day: allocate them on Labour Allocation.');
        }
        // lock the order's demands, so two people cannot give away the same plants at once (same as Allocate)
        gf_rows($krf, "SELECT id FROM krf_graft_demand WHERE projectid = ? AND stockorder_no = ? FOR UPDATE", [$projectid, $a['stockorder_no']]);
        $stock = gf_order_stock($krf, $projectid, [$a['stockorder_no']])[$a['stockorder_no']] ?? null;
        $cav = max(1, (int) $a['plants_per_tray']);
        $free = $stock ? $stock['usable'] - $stock['allocated'] : 0;
        $info = ['id' => $id, 'given_trays' => (int) $a['given_trays'], 'plants_per_tray' => $cav, 'free_plants' => max(0, $free),
            'free_trays' => max(0, intdiv(max(0, $free), $cav)), 'labourname' => $a['labourname'], 'labourid' => $a['labourid'],
            'stockorder_no' => $a['stockorder_no'], 'alloc_date' => $a['alloc_date'], 'grafting_unit_name' => $a['grafting_unit_name']];
        if ($more === 0) {
            $krf->rollback();
            gf_ok($info);
        }
        if ($more * $cav > $free) {
            $krf->rollback();
            gf_fail('Only ' . number_format($info['free_trays']) . ' trays (' . number_format($info['free_plants']) . ' plants) are left to give for order ' . $a['stockorder_no'] . '.');
        }
        $given = (int) $a['given_trays'] + $more;
        gf_exec($krf, "UPDATE krf_graft_labour_allocation SET given_trays = ?, given_plants = ?, updated_by = ? WHERE id = ?",
            [$given, $given * $cav, gf_user(), $id])->close();
        $a['given_trays'] = $given;
        $made = gf_make_stickers($krf, $projectid, $a, gf_user());
        $krf->commit();
        gf_ok(['id' => $id, 'given_trays' => $given, 'stickers' => $made],
            $more . ' more trays given to ' . $a['labourname'] . ': now ' . $given . ' trays. Print the ' . $made . ' new stickers.');
    }

    if ($action === 'alloc_delete') {
        $id = (int) gf_post('id', 0);
        $krf->begin_transaction();
        $a = gf_rows($krf, "SELECT * FROM krf_graft_labour_allocation WHERE id = ? AND projectid = ? AND status = 'Active' FOR UPDATE", [$id, $projectid]);
        if (!$a) {
            $krf->rollback();
            gf_fail('Row not found. Please refresh.');
        }
        $sc = (int) gf_rows($krf, "SELECT COUNT(*) n FROM krf_graft_done_tray WHERE labour_allocation_id = ? AND scanned_at IS NOT NULL", [$id])[0]['n'];
        if ($sc) {
            $a = $a[0];
            if ($sc >= (int) $a['given_trays']) {
                $krf->rollback();
                gf_fail('All ' . $sc . ' trays of this row are scanned. Nothing to remove.');
            }
            $pl = (int) gf_rows($krf, "SELECT COALESCE(SUM(plants), 0) n FROM krf_graft_done_tray WHERE labour_allocation_id = ? AND scanned_at IS NOT NULL", [$id])[0]['n'];
            gf_exec($krf, "DELETE FROM krf_graft_done_tray WHERE labour_allocation_id = ? AND scanned_at IS NULL", [$id])->close();
            gf_exec($krf, "UPDATE krf_graft_labour_allocation SET given_trays = ?, given_plants = ?, completed_trays = ?, completed_plants = ?, updated_by = ? WHERE id = ?",
                [$sc, $pl, $sc, $pl, gf_user(), $id])->close();
            $krf->commit();
            gf_ok([], 'Removed ' . ((int) $a['given_trays'] - $sc) . ' trays not scanned of ' . $a['labourname'] . '. The row keeps its ' . $sc . ' scanned trays.');
        }
        gf_exec($krf, "DELETE FROM krf_graft_done_tray WHERE labour_allocation_id = ? AND scanned_at IS NULL", [$id])->close();
        gf_exec($krf, "UPDATE krf_graft_labour_allocation SET status = 'Cancelled', updated_by = ? WHERE id = ?", [gf_user(), $id])->close();
        $krf->commit();
        gf_ok([], 'Deleted: ' . $a[0]['given_trays'] . ' trays of ' . $a[0]['labourname'] . '.');
    }

    /* ---------- Tray Receive: scan tray stickers, put them on a rack of their grafting unit ---------- */
    if ($action === 'done_list') {
        $from = gf_date(gf_post('from'), $today);
        $to = gf_date(gf_post('to'), $today);
        if ($to < $from) {
            gf_fail('"To" date is before "From" date.');
        }
        if ((strtotime($to) - strtotime($from)) / 86400 > 366) {
            gf_fail('Please pick at most one year.');
        }
        $rows = gf_rows($krf, "SELECT dt.barcode, dt.tray_no, dt.plants, dt.is_bonus, dt.scanned_at, dt.scanned_by, dt.bedrackname, dt.shelf_level,
                a.alloc_date, a.labourid, a.labourname, a.stockorder_no, a.product_name, a.grafting_unit_id, a.grafting_unit_name, a.given_trays
            FROM krf_graft_done_tray dt JOIN krf_graft_labour_allocation a ON a.id = dt.labour_allocation_id
            WHERE dt.projectid = ? AND a.status = 'Active' AND dt.scanned_at IS NOT NULL AND DATE(dt.scanned_at) BETWEEN ? AND ?
            ORDER BY dt.scanned_at DESC, dt.id DESC LIMIT 5000", [$projectid, $from, $to]);
        $units = [];
        foreach (gf_units($krf, $projectid) as $u) {
            $units[] = ['id' => (int) $u['polyhouseid'], 'name' => $u['polyhousename']];
        }
        gf_ok(['rows' => $rows, 'units' => $units, 'from' => $from, 'to' => $to]);
    }
    if ($action === 'scan_lookup') {
        $code = strtoupper(trim((string) gf_post('barcode')));
        if ($code === '') {
            gf_fail('Please scan a tray sticker.');
        }
        $t = gf_rows($krf, "SELECT dt.id, dt.barcode, dt.tray_no, dt.plants, dt.scanned_at, dt.scanned_by, dt.bedrackname, dt.shelf_level, dt.work_date,
                a.id alloc_id, a.labourid, a.labourname, a.stockorder_no, a.product_name, a.grafting_unit_id, a.grafting_unit_name, a.given_trays, a.status
            FROM krf_graft_done_tray dt JOIN krf_graft_labour_allocation a ON a.id = dt.labour_allocation_id
            WHERE dt.projectid = ? AND dt.barcode = ?", [$projectid, $code]);
        if (!$t) {
            gf_fail($code . ' is not a grafting tray sticker.');
        }
        $t = $t[0];
        if ($t['status'] !== 'Active') {
            gf_fail($code . ': its allocation was deleted.');
        }
        $units = gf_units($krf, $projectid);
        $t['racks'] = gf_unit_racks($units[(int) $t['grafting_unit_id']]['beddetails'] ?? null);
        gf_ok($t);
    }

    if ($action === 'scan_save') {
        // barcodes scanned + one rack per grafting unit: racks = {"<unit id>": {"bed": "Rack-1", "level": "2"}, ...}
        $codes = json_decode((string) gf_post('barcodes', '[]'), true);
        $racks = json_decode((string) gf_post('racks', '{}'), true);
        if (!is_array($codes) || !$codes) {
            gf_fail('Please scan the trays first.');
        }
        if (!is_array($racks)) {
            $racks = [];
        }
        $codes = array_values(array_unique(array_map(function ($c) { return strtoupper(trim((string) $c)); }, $codes)));
        $krf->begin_transaction();
        $in = implode(',', array_fill(0, count($codes), '?'));
        // lock the stickers: a tray scanned by two people at the same time is saved only once
        $rows = gf_rows($krf, "SELECT dt.*, a.alloc_date, a.locationid, a.tray_id, a.tray_code, a.status a_status, g.psono, g.productid, a.product_name
            FROM krf_graft_done_tray dt
            JOIN krf_graft_labour_allocation a ON a.id = dt.labour_allocation_id
            JOIN krf_graft_demand g ON g.id = a.demand_id
            WHERE dt.projectid = ? AND dt.barcode IN ($in) ORDER BY dt.id FOR UPDATE", array_merge([$projectid], $codes));
        $found = array_column($rows, null, 'barcode');
        foreach ($codes as $c) {
            if (!isset($found[$c])) {
                $krf->rollback();
                gf_fail($c . ' is not a grafting tray sticker.');
            }
            if ($found[$c]['a_status'] !== 'Active') {
                $krf->rollback();
                gf_fail($c . ': its allocation was deleted.');
            }
            if ($found[$c]['scanned_at']) {
                $krf->rollback();
                gf_fail($c . ' is already scanned (' . ($found[$c]['bedrackname'] ?: 'no rack') . ($found[$c]['shelf_level'] ? ' level ' . $found[$c]['shelf_level'] : '') . ').');
            }
        }
        // every grafting unit of these trays needs one of its own racks
        $units = gf_units($krf, $projectid);
        $put = [];
        foreach (array_unique(array_map('intval', array_column($rows, 'grafting_unit_id'))) as $uid) {
            $unit = $units[$uid] ?? null;
            if (!$unit) {
                $krf->rollback();
                gf_fail('A grafting unit of these trays is not active in the polyhouse master.');
            }
            $bed = trim((string) ($racks[$uid]['bed'] ?? ''));
            $level = trim((string) ($racks[$uid]['level'] ?? ''));
            if ($bed === '') {
                $krf->rollback();
                gf_fail('Please pick the rack for ' . $unit['polyhousename'] . '.');
            }
            $okRack = false;
            foreach (gf_unit_racks($unit['beddetails']) as $r) {
                if ($r['bed'] === $bed && (string) $r['level'] === $level) {
                    $okRack = true;
                }
            }
            if (!$okRack) {
                $krf->rollback();
                gf_fail('Rack ' . $bed . ($level !== '' ? ' level ' . $level : '') . ' is not in ' . $unit['polyhousename'] . '.');
            }
            $put[$uid] = ['unit' => $unit, 'bed' => $bed, 'level' => $level, 'n' => 0];
        }
        $user = gf_user();
        $now = date('Y-m-d');
        $days = [];
        $allocs = [];
        foreach ($rows as $t) {
            $p = &$put[(int) $t['grafting_unit_id']];
            $unit = $p['unit'];
            // the grafted tray in the polyhouse (status Grafted, like the old module), on the rack picked for its unit
            $st = gf_exec($krf, "INSERT INTO krf_polyhouse_plant_details
                    (planted_date, psono, stockorder_no, roottype, source_type, locationid, polyhouseid, bedrackname, shelf_level, graftingdate, labourid, labourname,
                     cultivation_type, projectid, barcode, productid, productname, tray_id, tray_code, qtypertray, health_status, status, workingstatus,
                     movementremark, created_by, updated_by)
                VALUES (?,?,?,'Grafted','Graft',?,?,?,?,?,?,?,'Tray',?,?,?,?,?,?,?,'Healthy','Grafted','Grafted',?,?,?)",
                [$t['alloc_date'], $t['psono'], $t['stockorder_no'], $unit['locationid'], (string) $unit['polyhouseid'], $p['bed'], $p['level'], $now, $t['labourid'], $t['labourname'],
                 (string) $projectid, $t['barcode'], $t['productid'], (string) $t['product_name'], $t['tray_id'], $t['tray_code'], (int) $t['plants'],
                 'Grafted for order ' . $t['stockorder_no'] . ' by ' . $t['labourname'] . ', scanned on ' . gf_dmy($now) . ' to ' . $p['bed'] . ' - krf_grafting Tray Receive',
                 $user, $user]);
            $pid = $krf->insert_id;
            $st->close();
            gf_exec($krf, "UPDATE krf_graft_done_tray SET polyhouseplantid = ?, scanned_at = NOW(), scanned_by = ?, bedrackname = ?, shelf_level = ? WHERE id = ?",
                [$pid, $user, $p['bed'], $p['level'], $t['id']])->close();
            $p['n']++;
            unset($p);
            $days[$t['alloc_date']][] = $t['labourid'];
            $allocs[(int) $t['labour_allocation_id']] = true;
        }
        // finished trays of each allocation row = its scanned stickers
        foreach (array_keys($allocs) as $aid) {
            gf_exec($krf, "UPDATE krf_graft_labour_allocation a
                JOIN (SELECT labour_allocation_id, COUNT(*) n, SUM(plants) pl FROM krf_graft_done_tray WHERE labour_allocation_id = ? AND scanned_at IS NOT NULL) s
                  ON s.labour_allocation_id = a.id
                SET a.completed_trays = s.n, a.completed_plants = s.pl, a.completed_at = NOW(), a.completed_by = ? WHERE a.id = ?", [$aid, $user, $aid])->close();
        }
        foreach ($days as $d => $labs) {
            gf_mark_bonus($krf, $projectid, $d, $labs);
        }
        $krf->commit();
        $msg = [];
        foreach ($put as $p) {
            $msg[] = $p['n'] . ' trays on ' . $p['bed'] . ($p['level'] !== '' ? ' level ' . $p['level'] : '') . ' (' . $p['unit']['polyhousename'] . ')';
        }
        gf_ok(['count' => count($rows)], 'Saved: ' . implode(', ', $msg) . '.');
    }

    /* ---------- Bonus report: per labour per day, scanned trays against the master target (trays only, no money) ---------- */
    if ($action === 'report') {
        $type = gf_post('type');
        $types = gf_report_types();
        if (!isset($types[$type])) {
            gf_fail('Please pick a report.');
        }
        $from = gf_date(gf_post('from'), date('Y-m-01'));
        $to = gf_date(gf_post('to'), $today);
        if ($to < $from) {
            gf_fail('"To" date is before "From" date.');
        }
        if ((strtotime($to) - strtotime($from)) / 86400 > 366) {
            gf_fail('Please pick at most one year.');
        }
        $units = [];
        foreach (gf_units($krf, $projectid) as $u) {
            $units[] = ['id' => (int) $u['polyhouseid'], 'name' => $u['polyhousename']];
        }
        $out = gf_report($krf, $projectid, $type, $from, $to, (int) gf_post('unit', 0), $hrmconn ?? null);
        gf_ok($out + ['type' => $type, 'name' => $types[$type]['name'], 'basis' => $types[$type]['basis'], 'units' => $units, 'from' => $from, 'to' => $to]);
    }

    /* ---------- Tray Tracking page: finished + received grafted trays still in their grafting unit, by rack ---------- */
    if ($action === 'tracking') {
        // trays now in the grafting unit; rack, level and dispatch date are filtered on the page
        $units = [];
        foreach (gf_units($krf, $projectid) as $u) {
            $units[] = ['id' => (int) $u['polyhouseid'], 'name' => $u['polyhousename'], 'racks' => gf_unit_racks($u['beddetails'])];
        }
        gf_ok(gf_tray_tracking($krf, $hrmconn ?? null, $projectid, (int) gf_post('unit', 0)) + ['units' => $units]);
    }

    if ($action === 'bonus_report') {
        $from = gf_date(gf_post('from'), date('Y-m-01'));
        $to = gf_date(gf_post('to'), $today);
        if ($to < $from) {
            gf_fail('"To" date is before "From" date.');
        }
        if ((strtotime($to) - strtotime($from)) / 86400 > 366) {
            gf_fail('Please pick at most one year.');
        }
        $rows = gf_rows($krf, "SELECT a.alloc_date, a.locationid, a.labourid, a.labourname, a.stockorder_no, a.grafting_unit_name, a.given_trays,
                COALESCE(s.n, 0) finished, COALESCE(s.pl, 0) plants
            FROM krf_graft_labour_allocation a
            LEFT JOIN (SELECT labour_allocation_id, COUNT(*) n, SUM(plants) pl FROM krf_graft_done_tray WHERE scanned_at IS NOT NULL GROUP BY labour_allocation_id) s
              ON s.labour_allocation_id = a.id
            WHERE a.projectid = ? AND a.status = 'Active' AND a.alloc_date BETWEEN ? AND ?
            ORDER BY a.labourname, a.labourid, a.alloc_date, a.id", [$projectid, $from, $to]);
        $targets = gf_master_targets($krf, $projectid, array_column($rows, 'locationid'), $from, $to);
        $days = [];
        foreach ($rows as $r) {
            $k = $r['labourid'] . '|' . $r['alloc_date'];
            if (!isset($days[$k])) {
                $days[$k] = ['labourid' => $r['labourid'], 'labourname' => $r['labourname'], 'date' => $r['alloc_date'], 'unit' => $r['grafting_unit_name'],
                    'target' => $targets[$r['locationid']][$r['alloc_date']] ?? null, 'given' => 0, 'finished' => 0, 'plants' => 0, 'demands' => [], 'notes' => ''];
            }
            $d = &$days[$k];
            $d['given'] += (int) $r['given_trays'];
            $d['finished'] += (int) $r['finished'];
            $d['plants'] += (int) $r['plants'];
            $d['demands'][$r['stockorder_no']] = $r['stockorder_no'];
            unset($d);
        }
        $lab = [];
        foreach ($days as $d) {
            if (!$d['finished'] && $d['date'] >= $today) {
                continue;   // today / later with nothing scanned yet: not counted until trays are scanned
            }
            $d['bonus'] = $d['target'] !== null ? max(0, $d['finished'] - $d['target']) : null;
            $d['short'] = $d['target'] !== null ? max(0, $d['target'] - $d['finished']) : null;
            $d['demands'] = implode(', ', $d['demands']);
            $id = $d['labourid'];
            if (!isset($lab[$id])) {
                $lab[$id] = ['labourid' => $id, 'labourname' => $d['labourname'], 'units' => [], 'days' => 0, 'no_target_days' => 0,
                    'target_trays' => 0, 'given_trays' => 0, 'completed_trays' => 0, 'bonus_trays' => 0, 'bonus_days' => 0, 'short_trays' => 0, 'plants' => 0, 'rows' => []];
            }
            $l = &$lab[$id];
            $l['days']++;
            if ($d['unit']) {
                $l['units'][$d['unit']] = true;
            }
            if ($d['target'] === null) {
                $l['no_target_days']++;
            } else {
                $l['target_trays'] += $d['target'];
                $l['bonus_trays'] += $d['bonus'];
                $l['short_trays'] += $d['short'];
                $l['bonus_days'] += $d['bonus'] > 0 ? 1 : 0;
            }
            $l['given_trays'] += $d['given'];
            $l['completed_trays'] += $d['finished'];
            $l['plants'] += $d['plants'];
            $l['rows'][] = $d;
            unset($l);
        }
        foreach ($lab as &$l) {
            $l['units'] = implode(', ', array_keys($l['units']));
        }
        unset($l);
        gf_ok(['labours' => array_values($lab), 'from' => $from, 'to' => $to]);
    }

    gf_fail('Unknown action.');
} catch (Throwable $e) {
    @$krf->rollback();
    gf_fail($e->getMessage());
}
