<?php
/**
 * Open Sale Demand: all ajax actions.
 *   stock          Ready to sale stock per polyhouse + variety (pickers of the demand popup) + open sale centres
 *   beds           beds of one polyhouse with Ready to sale trays of one variety (plants, trays, free)
 *   vehicles       vehicles + freight from the polyhouse location to the open sale centre location for the plants typed
 *   create_demand  new demand: plants taken from each bed (full trays) + centre + optional vehicle (krf_vehicletrip, Planned)
 *   demands        demands with their beds (both pages)
 *   cancel_demand  nothing loaded: demand Cancelled; part loaded: beds not loaded cancelled, demand Closed
 *   scan_tray      a scanned tray: its bed of the demand and the trays that will move
 *   confirm_load   those trays are sent: 'Move for Opensale' (not sellable until received)
 *   receive        open sale centre confirms trays received per bed (sql 03): received -> krf_opensale_stocks (OpenSale),
 *                  not received -> lost ('Tray Dead'); one krf_opensale_demand_receipt row
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 2) . '/connection.php';
require_once dirname(__DIR__) . '/functions/osd_functions.php';

gf_require_login();

/** @var mysqli $krfconn */
$krf = $krfconn;
$hrm = $hrmconn ?? null;
$action = gf_post('action');
$projectid = (int) gf_post('projectid', 0);
if ($projectid <= 0) {
    gf_fail('Project is missing. Please open the page again from the menu.');
}

/** The polyhouse plants are taken from (not a grafting unit / open sale centre), or null. */
function osd_polyhouse(mysqli $krf, int $projectid, int $id, bool $lock = false): ?array
{
    $r = gf_rows($krf, "SELECT polyhouseid, polyhousename, locationid FROM krf_polyhouse_master
        WHERE projectid = ? AND polyhouseid = ?" . ($lock ? ' FOR UPDATE' : ''), [$projectid, $id]);
    return $r[0] ?? null;
}

/**
 * Demands (with beds) for the list pages.
 * A demand saved while live could not read the location master has the location id as location_name: the real name
 * is shown and saved back (2026-12-07), so no manual SQL is needed for those rows.
 */
function osd_demands(mysqli $krf, int $projectid, string $from, string $to, int $onlyId = 0, $hrm = null): array
{
    $where = ['g.projectid = ?'];
    $params = [$projectid];
    if ($onlyId > 0) {
        $where[] = 'g.id = ?';
        $params[] = $onlyId;
    }
    if ($from !== '') {
        $where[] = 'g.demand_date >= ?';
        $params[] = $from;
    }
    if ($to !== '') {
        $where[] = 'g.demand_date <= ?';
        $params[] = $to;
    }
    $rows = gf_rows($krf, "SELECT g.* FROM krf_opensale_demand g WHERE " . implode(' AND ', $where) . " ORDER BY g.demand_date DESC, g.id DESC LIMIT 3000", $params);
    if (!$rows) {
        return [];
    }
    $byId = [];
    foreach ($rows as $r) {
        $r['id'] = (int) $r['id'];
        $r['beds'] = [];
        $byId[$r['id']] = $r;
    }
    // location id saved as the name -> real name (shown + saved back, only those rows)
    $bad = array_filter($byId, function ($d) { return (string) $d['location_name'] === (string) $d['locationid'] && (string) $d['locationid'] !== ''; });
    if ($bad) {
        $names = gf_location_names($hrm, array_column($bad, 'locationid'));
        foreach ($bad as $id => $d) {
            $nm = $names[(string) $d['locationid']] ?? '';
            if ($nm !== '') {
                $byId[$id]['location_name'] = $nm;
                gf_exec($krf, "UPDATE krf_opensale_demand SET location_name = ? WHERE id = ? AND location_name = locationid", [$nm, $id])->close();
            }
        }
    }
    $in = implode(',', array_fill(0, count($byId), '?'));
    foreach (gf_rows($krf, "SELECT * FROM krf_opensale_demand_bed WHERE demand_id IN ($in) ORDER BY demand_id, id", array_keys($byId)) as $b) {
        $byId[(int) $b['demand_id']]['beds'][] = [
            'id' => (int) $b['id'], 'bed' => $b['bedrackname'], 'tray_size' => (int) $b['tray_size'], 'alloc_qty' => (int) $b['alloc_qty'],
            'alloc_trays' => (int) $b['alloc_trays'], 'status' => $b['status'],
            'loaded_trays' => $b['loaded_at'] ? (int) $b['loaded_trays'] : null, 'loaded_plants' => $b['loaded_at'] ? (int) $b['loaded_plants'] : null,
            'loaded_by' => $b['loaded_by'], 'loaded_at' => $b['loaded_at'], 'scanned_barcode' => $b['scanned_barcode'],
            'polyhouseid' => (int) $b['polyhouseid'], 'productid' => $b['productid'], 'projectid' => (int) $b['projectid'], 'bedrackname' => $b['bedrackname'],
        ];
    }
    // Trays per bed: sent (not received yet) / received / lost
    $cnt = [];
    foreach (gf_rows($krf, "SELECT bed_id, state, COUNT(*) trays, SUM(plants) plants FROM krf_opensale_demand_loading
            WHERE demand_id IN ($in) GROUP BY bed_id, state", array_keys($byId)) as $c) {
        $cnt[(int) $c['bed_id']][$c['state']] = [(int) $c['trays'], (int) $c['plants']];
    }
    $receipts = [];
    foreach (gf_rows($krf, "SELECT * FROM krf_opensale_demand_receipt WHERE demand_id IN ($in) ORDER BY id", array_keys($byId)) as $r) {
        $receipts[(int) $r['demand_id']][] = $r;
    }
    foreach ($byId as &$d) {
        foreach ($d['beds'] as &$b) {
            $c = $cnt[$b['id']] ?? [];
            [$b['sent_trays'], $b['sent_plants']] = $c['Sent'] ?? [0, 0];
            [$b['received_trays'], $b['received_plants']] = $c['Received'] ?? [0, 0];
            [$b['lost_trays'], $b['lost_plants']] = $c['Lost'] ?? [0, 0];
        }
        unset($b);
        usort($d['beds'], function ($a, $b) { return strnatcasecmp($a['bed'], $b['bed']) ?: $a['tray_size'] <=> $b['tray_size']; });
        $d['receipts'] = $receipts[$d['id']] ?? [];
        $d['stage'] = osd_stage($d);
    }
    unset($d);
    return array_values($byId);
}

try {
    if ($action === 'stock') {
        // loc_error: why location names could not be read (the page shows it instead of silently showing ids)
        // null = the server still has the old krf_grafting/functions/graft_functions.php
        gf_ok(osd_stock($krf, $hrm, $projectid) + ['loc_error' => function_exists('gf_location_error') ? gf_location_error() : null]);
    }

    if ($action === 'beds') {
        $ph = (int) gf_post('polyhouseid', 0);
        $prod = trim((string) gf_post('productid'));
        if ($ph <= 0 || $prod === '') {
            gf_fail('Please select the polyhouse and the variety.');
        }
        gf_ok(['beds' => osd_beds($krf, $projectid, $ph, $prod)]);
    }

    if ($action === 'vehicles') {
        $ph = osd_polyhouse($krf, $projectid, (int) gf_post('polyhouseid', 0));
        $centre = osd_centre($krf, $hrm, $projectid, (int) gf_post('centre', 0));
        if (!$ph || (string) $ph['locationid'] === '') {
            gf_fail('This polyhouse has no location in the polyhouse master.');
        }
        if (!$centre) {
            gf_fail('Please select the open sale centre first.');
        }
        gf_ok(gp_vehicle_options($krf, $hrm, $projectid, (string) $ph['locationid'], $centre['locationid'], max(0, (int) gf_post('plants', 0)),
            (int) gf_post('one_trip', 0) === 1));
    }

    if ($action === 'create_demand') {
        $demandDate = gf_date(gf_post('demand_date'), '');
        $phId = (int) gf_post('polyhouseid', 0);
        $prod = trim((string) gf_post('productid'));
        $centreId = (int) gf_post('centre', 0);
        $vehicleId = (int) gf_post('vehicle', 0);
        $oneTrip = (int) gf_post('one_trip', 0) === 1;
        $remark = mb_substr((string) gf_post('remark'), 0, 500);
        $items = json_decode((string) gf_post('items', '[]'), true);
        if ($demandDate === '') {
            gf_fail('Please enter the demand date.');
        }
        if ($phId <= 0 || $prod === '') {
            gf_fail('Please select the location, polyhouse, product and variety.');
        }
        if (!is_array($items)) {
            gf_fail('Bed data is not valid.');
        }
        $centre = osd_centre($krf, $hrm, $projectid, $centreId);
        if (!$centre) {
            gf_fail('Please select the open sale centre.');
        }
        $prodRow = gf_rows($krf, "SELECT p.ProductID, p.ProductName, p.ProductTypeID, sc.SubCategoryName FROM product_master p
            LEFT JOIN plant_subcategory_master sc ON sc.SubCategoryID = p.ProductTypeID WHERE p.ProductID = ?", [$prod]);
        if (!$prodRow) {
            gf_fail('This variety was not found in the product master.');
        }
        $prodRow = $prodRow[0];

        $krf->begin_transaction();
        // Lock the polyhouse row: two people cannot take the same bed plants at the same time
        $ph = osd_polyhouse($krf, $projectid, $phId, true);
        if (!$ph) {
            $krf->rollback();
            gf_fail('This polyhouse was not found.');
        }
        $beds = [];
        foreach (osd_beds($krf, $projectid, $phId, $prod) as $b) {
            $beds[$b['key']] = $b;
        }
        $save = [];
        $errors = [];
        $tot = ['plants' => 0, 'trays' => 0];
        foreach ($items as $it) {
            $key = (string) ($it['key'] ?? '');
            $qty = (int) ($it['qty'] ?? 0);
            if ($qty === 0) {
                continue;
            }
            if (!isset($beds[$key])) {
                $errors[] = 'A bed in the list has no free Ready to sale trays now. Please pick the variety again.';
                continue;
            }
            $err = osd_bed_error($beds[$key], $qty);
            if ($err !== '') {
                $errors[] = $err;
                continue;
            }
            $trays = osd_alloc_trays($beds[$key], $qty);
            if ($trays <= 0) {
                $errors[] = ($beds[$key]['bed'] ?: 'No bed') . ': no free tray.';
                continue;
            }
            $save[] = [$beds[$key], $qty, $trays];
            $tot['plants'] += $qty;
            $tot['trays'] += $trays;
        }
        if ($errors) {
            $krf->rollback();
            gf_fail(implode("\n", array_unique($errors)));
        }
        if (!$save) {
            $krf->rollback();
            gf_fail('Please enter the plants to take from at least one bed.');
        }
        $locName = gf_location_names($hrm, [$ph['locationid']])[$ph['locationid']] ?? (string) $ph['locationid'];
        $user = gf_user();
        gf_exec($krf, "INSERT INTO krf_opensale_demand
                (projectid, demand_date, locationid, location_name, polyhouseid, polyhouse_name, crop_id, crop_name, productid, product_name,
                 centre_id, centre_name, centre_locationid, total_plants, total_trays, remark, status, one_trip, created_by)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Open',?,?)",
            [$projectid, $demandDate, (string) $ph['locationid'], $locName, $phId, $ph['polyhousename'], (string) $prodRow['ProductTypeID'],
             (string) ($prodRow['SubCategoryName'] ?? ''), $prod, $prodRow['ProductName'], $centre['id'], $centre['name'], $centre['locationid'],
             $tot['plants'], $tot['trays'], $remark !== '' ? $remark : null, $oneTrip ? 1 : 0, $user])->close();
        $id = (int) $krf->insert_id;
        $no = 'OSD-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
        gf_exec($krf, "UPDATE krf_opensale_demand SET demand_no = ? WHERE id = ?", [$no, $id])->close();
        foreach ($save as [$b, $qty, $trays]) {
            gf_exec($krf, "INSERT INTO krf_opensale_demand_bed
                    (demand_id, demand_no, projectid, polyhouseid, polyhouse_name, productid, bedrackname, tray_size, alloc_qty, alloc_trays, status, created_by)
                VALUES (?,?,?,?,?,?,?,?,?,?,'Active',?)",
                [$id, $no, $projectid, $phId, $ph['polyhousename'], $prod, $b['bed'], $b['tray_size'], $qty, $trays, $user])->close();
        }
        $trip = '';
        if ($vehicleId > 0) {
            if ((string) $ph['locationid'] === '') {
                throw new RuntimeException('This polyhouse has no location in the polyhouse master, so no vehicle can be planned.');
            }
            $opt = gp_vehicle_options($krf, $hrm, $projectid, (string) $ph['locationid'], $centre['locationid'], $tot['plants'], $oneTrip);
            $veh = null;
            foreach ($opt['vehicles'] as $v) {
                if ($v['id'] === $vehicleId) {
                    $veh = $v;
                }
            }
            if (!$veh) {
                throw new RuntimeException('This vehicle is not active in the vehicle master. Please pick another.');
            }
            [$tid, $tno] = gp_make_trip($krf, $projectid, $opt, $veh, $no . ' | ' . $prodRow['ProductName'] . ' | ' . number_format($tot['plants']) . ' plants, '
                . number_format($tot['trays']) . ' trays | ' . $ph['polyhousename'] . ' to ' . $centre['name']
                . ($veh['trips'] > 1 ? ' | ' . $veh['trips'] . ' trips' : '') . ($veh['over'] > 0 ? ' | all in one trip, ' . number_format($veh['over']) . ' over capacity' : '')
                . ' | ' . $opt['km'] . ' km | by ' . $user,
                ['status' => 'Planned', 'purpose' => 'Ready to sale plants for open sale', 'type' => 'Polyhouse to Open Sale',
                 'note' => 'Planned in Open Sale Demand ' . $no . ' by ' . $user]);
            gf_exec($krf, "UPDATE krf_opensale_demand SET vehicle_trip_id = ?, trip_no = ?, vehicle_id = ?, vehicle_name = ?, freight_km = ?, freight_amount = ? WHERE id = ?",
                [$tid, $tno, $veh['id'], trim($veh['name'] . ' ' . $veh['no']), $opt['km'], $veh['total'], $id])->close();
            $trip = ' Vehicle ' . trim($veh['name'] . ' ' . $veh['no']) . ', trip ' . $tno . ($veh['trips'] > 1 ? ' (' . $veh['trips'] . ' trips)' : '')
                . ', ' . $opt['km'] . ' km, freight Rs ' . number_format($veh['total'], 2) . '.';
        }
        $krf->commit();
        gf_ok(['id' => $id, 'demand_no' => $no], 'Demand ' . $no . ' saved: ' . number_format($tot['plants']) . ' plants in ' . number_format($tot['trays'])
            . ' trays from ' . count($save) . ' bed' . (count($save) > 1 ? 's' : '') . ' to ' . $centre['name'] . '.' . $trip);
    }

    if ($action === 'demands') {
        gf_ok(['demands' => osd_demands($krf, $projectid, gf_date(gf_post('from'), ''), gf_date(gf_post('to'), ''), 0, $hrm)]);
    }

    if ($action === 'cancel_demand') {
        $id = (int) gf_post('id', 0);
        $reason = mb_substr(trim((string) gf_post('reason')), 0, 500);
        if ($reason === '') {
            gf_fail('Please write why the demand is cancelled.');
        }
        $krf->begin_transaction();
        $dem = gf_rows($krf, "SELECT * FROM krf_opensale_demand WHERE id = ? AND projectid = ? FOR UPDATE", [$id, $projectid]);
        if (!$dem) {
            $krf->rollback();
            gf_fail('Demand not found.');
        }
        $dem = $dem[0];
        if ($dem['status'] !== 'Open') {
            $krf->rollback();
            gf_fail('This demand is already ' . strtolower($dem['status']) . '.');
        }
        $c = gf_rows($krf, "SELECT SUM(loaded_at IS NOT NULL) loaded, SUM(loaded_at IS NULL) todo FROM krf_opensale_demand_bed
            WHERE demand_id = ? AND status = 'Active' FOR UPDATE", [$id])[0];
        if ((int) $c['todo'] === 0) {
            $krf->rollback();
            gf_fail('All beds of this demand are loaded. Nothing is left to cancel.');
        }
        $user = gf_user();
        gf_exec($krf, "UPDATE krf_opensale_demand_bed SET status = 'Cancelled' WHERE demand_id = ? AND status = 'Active' AND loaded_at IS NULL", [$id])->close();
        $part = (int) $c['loaded'] > 0;
        gf_exec($krf, "UPDATE krf_opensale_demand SET status = ?, cancelled_by = ?, cancelled_at = NOW(), cancel_reason = ? WHERE id = ?",
            [$part ? 'Closed' : 'Cancelled', $user, $reason, $id])->close();
        // Trip: nothing loaded -> Cancelled; loaded trays all received -> Delivered; else it waits for the receiving
        osd_trip_done($krf, $dem, $user);
        $krf->commit();
        gf_ok([], $part ? $dem['demand_no'] . ' closed: the beds not loaded are cancelled. Loaded trays still go to the open sale centre.' : $dem['demand_no'] . ' cancelled.');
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
        $stop = function (string $m) use ($confirm, $krf) {
            if ($confirm) {
                $krf->rollback();
            }
            gf_fail($m);
        };
        $dem = gf_rows($krf, "SELECT * FROM krf_opensale_demand WHERE id = ? AND projectid = ?" . ($confirm ? ' FOR UPDATE' : ''), [$id, $projectid]);
        if (!$dem) {
            $stop('Demand not found.');
        }
        $dem = $dem[0];
        if ($dem['status'] !== 'Open') {
            $stop($dem['demand_no'] . ' is ' . strtolower($dem['status']) . '. Nothing can be loaded.');
        }
        $pl = osd_plants_sql();
        $traySql = "SELECT d.polyhouseplantid, d.barcode, d.stockorder_no, d.productid, d.productname, d.status, d.polyhouseid,
                   COALESCE(d.bedrackname, '') bed, CAST(d.qtypertray AS SIGNED) tray_size, $pl plants,
                   COALESCE(pm.polyhousename, d.polyhouseid) polyhouse, COALESCE(NULLIF(pm.locationid, ''), d.locationid) locationid
            FROM krf_polyhouse_plant_details d
            LEFT JOIN krf_polyhouse_master pm ON pm.polyhouseid = d.polyhouseid
            WHERE d.projectid = ? AND (d.tedit IS NULL OR d.tedit = '') AND ";
        $tray = gf_rows($krf, $traySql . "d.barcode = ? ORDER BY d.polyhouseplantid DESC LIMIT 1", [$projectid, $code]);
        if (!$tray) {
            // RSO QR (user, 2026-12-13): one QR for all trays of an RSO order (bedqrcode / stockorder_no = RSO-...).
            // Take a tray of that order in this demand's polyhouse + product, in a bed still to load, Ready to sale first.
            $open = array_column(gf_rows($krf, "SELECT bedrackname FROM krf_opensale_demand_bed WHERE demand_id = ? AND status = 'Active' AND loaded_at IS NULL", [$id]), 'bedrackname');
            $inOpen = $open ? "COALESCE(d.bedrackname, '') IN (" . implode(',', array_fill(0, count($open), '?')) . ")" : '0';
            $tray = gf_rows($krf, $traySql . "(d.bedqrcode = ? OR d.stockorder_no = ?) AND d.polyhouseid = ? AND d.productid = ?
                ORDER BY ($inOpen) DESC, (d.status = 'Readytosale') DESC, d.polyhouseplantid DESC LIMIT 1",
                array_merge([$projectid, $code, $code, (int) $dem['polyhouseid'], (string) $dem['productid']], $open));
            if (!$tray && gf_rows($krf, "SELECT 1 FROM krf_polyhouse_plant_details d WHERE d.projectid = ? AND (d.tedit IS NULL OR d.tedit = '')
                    AND (d.bedqrcode = ? OR d.stockorder_no = ?) LIMIT 1", [$projectid, $code, $code])) {
                $stop($code . ' has no ' . $dem['product_name'] . ' tray in ' . $dem['polyhouse_name'] . '.');
            }
        }
        if (!$tray) {
            $stop('Tray ' . $code . ' was not found.');
        }
        $t = $tray[0];
        $t['location'] = gf_location_names($hrm, [$t['locationid']])[$t['locationid']] ?? ($t['locationid'] ?: 'No location');
        $where = 'Tray ' . $t['barcode'] . ' (' . $t['polyhouse'] . ' / ' . ($t['bed'] !== '' ? $t['bed'] : 'no bed') . ', ' . $t['productname'] . ')';
        if ((string) $t['productid'] !== (string) $dem['productid']) {
            $stop($where . ' is not ' . $dem['product_name'] . '.');
        }
        if ((int) $t['polyhouseid'] !== (int) $dem['polyhouseid']) {
            $stop($where . ' is not in ' . $dem['polyhouse_name'] . '.');
        }
        // The scanned tray only shows which bed to load; the Ready to sale trays of that bed are loaded.
        // A tray already marked 'Move for Opensale' / 'OpenSale' (e.g. by the old Move to Open Sale screen) can still
        // show its bed (user, 2026-12-13); it is not moved again.
        if ($t['status'] !== 'Readytosale' && !in_array($t['status'], ['Move for Opensale', 'OpenSale'], true)) {
            $stop($where . ' is not Ready to sale now (status: ' . ($t['status'] ?: 'blank') . ').');
        }
        if ($t['status'] === 'Readytosale' && (int) $t['plants'] <= 0) {
            $stop($where . ' has no plants left.');
        }
        $bed = gf_rows($krf, "SELECT * FROM krf_opensale_demand_bed WHERE demand_id = ? AND status = 'Active' AND bedrackname = ? AND tray_size = ?"
            . ($confirm ? ' FOR UPDATE' : ''), [$id, $t['bed'], (int) $t['tray_size']]);
        if (!$bed) {
            $stop($where . ' is not in a bed of ' . $dem['demand_no'] . ' (' . $t['tray_size'] . ' per tray).');
        }
        $bed = $bed[0];
        if ($bed['loaded_at']) {
            $stop('This bed is already loaded for ' . $dem['demand_no'] . ' (' . number_format($bed['loaded_trays']) . ' trays by ' . $bed['loaded_by'] . ').');
        }
        $move = osd_load_trays($krf, $bed, (int) $t['polyhouseplantid'], $confirm);
        if (!$move) {
            $stop('No Ready to sale tray of this bed is left.');
        }
        $plants = array_sum(array_map('intval', array_column($move, 'plants')));
        unset($t['plants']);
        $info = ['tray' => $t, 'bed_id' => (int) $bed['id'], 'alloc_qty' => (int) $bed['alloc_qty'], 'alloc_trays' => (int) $bed['alloc_trays'],
                 'tray_size' => (int) $bed['tray_size'], 'trays' => count($move), 'plants' => $plants, 'barcodes' => array_column($move, 'barcode'),
                 'centre_name' => $dem['centre_name']];
        if (!$confirm) {
            gf_ok($info);
        }
        $user = gf_user();
        $moved = osd_send_trays($krf, $dem, $bed, $move, $t['barcode'], $user);
        // Vehicle: first bed loaded -> Dispatched (Delivered when everything is received)
        $left = (int) gf_rows($krf, "SELECT COUNT(*) n FROM krf_opensale_demand_bed WHERE demand_id = ? AND status = 'Active' AND loaded_at IS NULL", [$id])[0]['n'];
        gp_trip_set($krf, $dem['vehicle_trip_id'] ? (int) $dem['vehicle_trip_id'] : null, 'Dispatched', 'Trays of ' . $dem['demand_no'] . ' loaded by ' . $user);
        $krf->commit();
        gf_ok($info + ['left' => $left], count($move) . ' trays (' . number_format($moved) . ' plants) of ' . $bed['polyhouse_name'] . ' / '
            . ($bed['bedrackname'] !== '' ? $bed['bedrackname'] : 'no bed') . ' sent to ' . $dem['centre_name'] . '. They are sold there after the centre receives them.');
    }

    if ($action === 'receive') {
        // Open sale centre: trays received per bed (default all sent); fewer = the rest are lost (Tray Dead), reason needed
        $id = (int) gf_post('id', 0);
        $remark = mb_substr(trim((string) gf_post('remark')), 0, 500);
        $items = json_decode((string) gf_post('items', '[]'), true);
        if (!is_array($items)) {
            gf_fail('Receiving data is not valid.');
        }
        $got = [];
        foreach ($items as $it) {
            $got[(int) ($it['bed_id'] ?? 0)] = (int) ($it['received'] ?? -1);
        }
        $krf->begin_transaction();
        $dem = gf_rows($krf, "SELECT * FROM krf_opensale_demand WHERE id = ? AND projectid = ? FOR UPDATE", [$id, $projectid]);
        if (!$dem) {
            $krf->rollback();
            gf_fail('Demand not found.');
        }
        $dem = $dem[0];
        $sent = osd_sent_trays($krf, $id, true);
        if (!$sent) {
            $krf->rollback();
            gf_fail('Nothing of ' . $dem['demand_no'] . ' is waiting to be received. Please refresh.');
        }
        $byBed = [];
        foreach ($sent as $t) {
            $byBed[(int) $t['bed_id']][] = $t;
        }
        $recv = [];
        $lost = [];
        $errors = [];
        foreach ($byBed as $bedId => $trays) {
            $n = count($trays);
            if (!array_key_exists($bedId, $got)) {
                $errors[] = 'Trays sent from ' . ($trays[0]['bedrackname'] ?: 'a bed') . ' changed. Please open the demand again.';
                continue;
            }
            $r = $got[$bedId];
            if ($r < 0 || $r > $n) {
                $errors[] = ($trays[0]['bedrackname'] ?: 'No bed') . ': trays received must be 0 to ' . $n . '.';
                continue;
            }
            // Received = the first trays sent, the rest are lost (counts per bed, user 2026-12-07)
            $recv = array_merge($recv, array_slice($trays, 0, $r));
            $lost = array_merge($lost, array_slice($trays, $r));
        }
        if ($errors) {
            $krf->rollback();
            gf_fail(implode("\n", array_unique($errors)));
        }
        if ($lost && $remark === '') {
            $krf->rollback();
            gf_fail(count($lost) . ' tray' . (count($lost) > 1 ? 's are' : ' is') . ' not received and will be marked lost (Tray Dead). Please write the reason.');
        }
        $user = gf_user();
        $plantsSent = array_sum(array_map('intval', array_column($sent, 'sent_plants')));
        gf_exec($krf, "INSERT INTO krf_opensale_demand_receipt
                (demand_id, demand_no, projectid, centre_id, centre_name, trays_sent, trays_received, trays_lost, plants_sent, plants_received, remark, received_by)
            VALUES (?,?,?,?,?,?,?,?,?,0,?,?)",
            [$id, $dem['demand_no'], $projectid, $dem['centre_id'], $dem['centre_name'], count($sent), count($recv), count($lost), $plantsSent,
             $remark !== '' ? $remark : null, $user])->close();
        $rid = (int) $krf->insert_id;
        $plants = osd_receive_trays($krf, $dem, $recv, $rid, $user);
        osd_lose_trays($krf, $dem, $lost, $rid, $remark, $user);
        gf_exec($krf, "UPDATE krf_opensale_demand_receipt SET plants_received = ? WHERE id = ?", [$plants, $rid])->close();
        osd_trip_done($krf, $dem, $user);
        $krf->commit();
        gf_ok(['receipt_id' => $rid], $dem['demand_no'] . ': ' . count($recv) . ' trays (' . number_format($plants) . ' plants) received at ' . $dem['centre_name']
            . ($lost ? ', ' . count($lost) . ' marked lost (Tray Dead).' : '.'));
    }

    gf_fail('Unknown action.');
} catch (Throwable $e) {
    if (isset($krf) && $krf instanceof mysqli) {
        try { $krf->rollback(); } catch (Throwable $x) {}
    }
    gf_fail($e->getMessage());
}
