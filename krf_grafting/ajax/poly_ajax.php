<?php
/**
 * Grafted trays grafting unit -> polyhouse (functions/graft_poly.php, SQL 21).
 *   Send to Polyhouse:      send_init, send_lookup, send_vehicles, send_save, send_list, send_change, send_cancel, short_action
 *   Receive from Grafting:  recv_init, recv_lookup, recv_save, recv_list
 * Answers {status, message, data} like ajax/grafting_ajax.php.
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 2) . '/connection.php';
require_once dirname(__DIR__) . '/functions/graft_functions.php';
require_once dirname(__DIR__) . '/functions/graft_poly.php';

gf_require_login();

/** @var mysqli $krfconn */
$krf = $krfconn;
$hrm = $hrmconn ?? null;
$action = gf_post('action');
$projectid = (int) gf_post('projectid', 0);
if ($projectid <= 0) {
    gf_fail('Project is missing. Please open the page again from the menu.');
}
$today = date('Y-m-d');

/** Send rows with location names (list on Send to Polyhouse). */
function gp_send_rows(mysqli $krf, $hrm, int $projectid, string $where, array $p): array
{
    $rows = gf_rows($krf, "SELECT id, send_no, grafting_unit_id, grafting_unit_name, bedrackname, shelf_level, stockorder_no, product_name,
            to_locationid, to_polyhouseid, to_polyhouse_name, vehicle_trip_id, trip_no, vehicle_id, vehicle_name, freight_amount, trays, plants, received_trays, received_plants, short_trays, status,
            sent_by, sent_at, received_at, short_action, short_by, short_at, remark,
            (SELECT GROUP_CONCAT(DISTINCT pm.polyhousename ORDER BY pm.polyhousename SEPARATOR ', ') FROM krf_graft_poly_send_tray t
               JOIN krf_polyhouse_master pm ON pm.polyhouseid = t.to_polyhouseid WHERE t.send_id = s.id AND t.state = 'Received') received_in
        FROM krf_graft_poly_send s WHERE projectid = ? $where ORDER BY id DESC LIMIT 3000", array_merge([$projectid], $p));
    $names = gf_location_names($hrm, array_column($rows, 'to_locationid'));
    foreach ($rows as &$r) {
        $r['to_location'] = $names[$r['to_locationid']] ?? $r['to_locationid'];
    }
    unset($r);
    return $rows;
}

try {
    /* ================= Send to Polyhouse (grafting unit) ================= */
    if ($action === 'send_init') {
        $units = [];
        foreach (gf_units($krf, $projectid) as $u) {
            $units[] = ['id' => (int) $u['polyhouseid'], 'name' => $u['polyhousename']];
        }
        gf_ok(gp_polyhouses($krf, $hrm, $projectid) + ['units' => $units]);
    }

    if ($action === 'send_lookup') {
        $code = strtoupper(trim((string) gf_post('barcode')));
        if ($code === '') {
            gf_fail('Please scan a tray.');
        }
        $t = gp_send_lookup($krf, $projectid, $code);
        unset($t['row']);
        // where this order was sent before (to suggest the same location)
        $last = gf_rows($krf, "SELECT to_locationid FROM krf_graft_poly_send WHERE projectid = ? AND stockorder_no = ? AND status <> 'Cancelled'
            ORDER BY id DESC LIMIT 1", [$projectid, $t['stockorder_no']]);
        $t['last'] = $last[0] ?? null;
        gf_ok($t);
    }

    /* items = [{barcode, trays}, ...] (one line per scanned order + rack + level), all to one LOCATION, in one transaction.
       The polyhouse is picked when the trays are received. Old single form (barcode + trays) still works. */
    if ($action === 'send_vehicles') {
        // vehicles + freight for the plants of the scan page, from the grafting unit's location to the picked location
        $fromId = trim((string) gf_post('from'));
        $to = gp_location($krf, $hrm, $projectid, trim((string) gf_post('location')));
        if ($fromId === '') {
            gf_fail('Please scan a tray first.');
        }
        if (!$to) {
            gf_fail('Please pick the location first.');
        }
        gf_ok(gp_vehicle_options($krf, $hrm, $projectid, $fromId, $to['locationid'], max(0, (int) gf_post('plants', 0)), (int) gf_post('one_trip', 0) === 1));
    }

    if ($action === 'send_save') {
        $items = json_decode((string) gf_post('items', ''), true);
        if (!is_array($items) || !$items) {
            $items = [['barcode' => gf_post('barcode'), 'trays' => gf_post('trays', 0)]];
        }
        if (count($items) > 200) {
            gf_fail('Please send at most 200 lines at a time.');
        }
        $ph = gp_location($krf, $hrm, $projectid, trim((string) gf_post('location')));
        if (!$ph) {
            gf_fail('Please pick the location.');
        }
        $vehicleId = (int) gf_post('vehicle', 0);   // 0 = no vehicle
        $user = gf_user();
        $krf->begin_transaction();
        $done = [];
        $seen = [];
        $ids = [];
        $froms = [];
        $totT = 0;
        $totP = 0;
        // check every line first (before any tray changes), then send
        $todo = [];
        foreach ($items as $it) {
            $code = strtoupper(trim((string) ($it['barcode'] ?? '')));
            $want = (int) ($it['trays'] ?? 0);
            if ($code === '') {
                continue;
            }
            $t = gp_send_lookup($krf, $projectid, $code);
            $place = ($t['rack'] ?: 'no rack') . ($t['level'] !== '' ? ' level ' . $t['level'] : '');
            if ($want < 1) {
                throw new RuntimeException('Please enter the trays to send (1 or more) for ' . $t['stockorder_no'] . ' on ' . $place . '.');
            }
            $key = $t['grafting_unit_id'] . '|' . $t['rack'] . '|' . $t['level'] . '|' . $t['stockorder_no'];
            if (isset($seen[$key])) {
                throw new RuntimeException($t['stockorder_no'] . ' on ' . $place . ' is in the list twice. Please keep one line.');
            }
            $seen[$key] = true;
            $froms[$t['from_locationid']] = true;
            $todo[] = [$code, $want, $t, $place];
        }
        if ($vehicleId > 0 && count($froms) > 1) {
            throw new RuntimeException('One vehicle trip takes trays from one location only. Please send the grafting units of each location separately.');
        }
        foreach ($todo as [$code, $want, $t, $place]) {
            $trays = gp_rack_trays($krf, $projectid, $t['row'], true);
            if ($want > count($trays)) {
                throw new RuntimeException('Only ' . count($trays) . ' trays of order ' . $t['stockorder_no'] . ' are on ' . $place . ' now.');
            }
            $r = gp_send_one($krf, $projectid, $t, $code, array_slice($trays, 0, $want), $ph, $user);
            $done[] = $r['send_no'];
            $ids[] = $r['id'];
            $totT += $want;
            $totP += $r['plants'];
        }
        if (!$done) {
            throw new RuntimeException('Please scan a tray.');
        }
        // vehicle: freight worked out again here for the plants really sent, one new krf_vehicletrip row for the batch
        $trip = '';
        if ($vehicleId > 0) {
            $opt = gp_vehicle_options($krf, $hrm, $projectid, (string) array_key_first($froms), $ph['locationid'], $totP, (int) gf_post('one_trip', 0) === 1);
            $veh = null;
            foreach ($opt['vehicles'] as $v) {
                if ($v['id'] === $vehicleId) {
                    $veh = $v;
                }
            }
            if (!$veh) {
                throw new RuntimeException('This vehicle is not active in the vehicle master. Please pick another.');
            }
            [$tid, $tno] = gp_make_trip($krf, $projectid, $opt, $veh, implode(', ', $done) . ' | ' . $totT . ' grafted trays | ' . number_format($totP) . ' plants'
                . ($veh['trips'] > 1 ? ' | ' . $veh['trips'] . ' trips' : '') . ($veh['over'] > 0 ? ' | all in one trip, ' . number_format($veh['over']) . ' over capacity' : '') . ' | ' . $opt['km'] . ' km | by ' . $user);
            $in = implode(',', array_fill(0, count($ids), '?'));
            gf_exec($krf, "UPDATE krf_graft_poly_send SET vehicle_trip_id = ?, trip_no = ?, vehicle_id = ?, vehicle_name = ?, freight_amount = ? WHERE id IN ($in)",
                array_merge([$tid, $tno, $veh['id'], trim($veh['name'] . ' ' . $veh['no']), $veh['total']], $ids))->close();
            $trip = ' Vehicle ' . trim($veh['name'] . ' ' . $veh['no']) . ', trip ' . $tno . ($veh['trips'] > 1 ? ' (' . $veh['trips'] . ' trips)' : '')
                . ($veh['over'] > 0 ? ' (all in one trip, ' . number_format($veh['over']) . ' plants over capacity)' : '')
                . ', ' . $opt['km'] . ' km, freight Rs ' . number_format($veh['total'], 2) . '.';
        }
        $krf->commit();
        gf_ok(['send_nos' => $done], (count($done) === 1
            ? $done[0] . ': ' . $totT . ' trays (' . number_format($totP) . ' plants) of ' . $t['stockorder_no'] . ' sent to ' . $ph['location_name'] . '.'
            : count($done) . ' orders sent to ' . $ph['location_name'] . ': ' . $totT . ' trays, ' . number_format($totP) . ' plants (' . $done[0] . ' to ' . end($done) . ').') . $trip);
    }

    if ($action === 'send_list') {
        $from = gf_date(gf_post('from'), date('Y-m-d', strtotime('-30 day')));
        $to = gf_date(gf_post('to'), $today);
        if ($to < $from) {
            gf_fail('"To" date is before "From" date.');
        }
        $where = ' AND DATE(sent_at) BETWEEN ? AND ?';
        $p = [$from, $to];
        $unit = (int) gf_post('unit', 0);
        if ($unit > 0) {
            $where .= ' AND grafting_unit_id = ?';
            $p[] = $unit;
        }
        $rows = gp_send_rows($krf, $hrm, $projectid, $where, $p);
        // short trays waiting for a decision, any date
        $short = gp_send_rows($krf, $hrm, $projectid, " AND status = 'Short'" . ($unit > 0 ? ' AND grafting_unit_id = ?' : ''), $unit > 0 ? [$unit] : []);
        gf_ok(['rows' => $rows, 'short' => $short, 'from' => $from, 'to' => $to]);
    }

    if ($action === 'send_change') {
        // change the location of a send not received yet
        $id = (int) gf_post('id', 0);
        $loc = gp_location($krf, $hrm, $projectid, trim((string) gf_post('location')));
        if (!$loc) {
            gf_fail('Please pick the location.');
        }
        $krf->begin_transaction();
        $s = gf_rows($krf, "SELECT * FROM krf_graft_poly_send WHERE id = ? AND projectid = ? FOR UPDATE", [$id, $projectid]);
        if (!$s || $s[0]['status'] !== 'Sent') {
            $krf->rollback();
            gf_fail('Only a send not received yet can be changed. Please refresh.');
        }
        $s = $s[0];
        if ($s['vehicle_trip_id']) {
            $krf->rollback();
            gf_fail($s['send_no'] . ' goes by vehicle trip ' . $s['trip_no'] . ' (freight for that location). Please cancel it and send again to the other location.');
        }
        $old = gf_location_names($hrm, [$s['to_locationid']])[$s['to_locationid']] ?? $s['to_locationid'];
        gf_exec($krf, "UPDATE krf_graft_poly_send SET to_locationid = ?, to_polyhouseid = NULL, to_polyhouse_name = NULL, updated_by = ?,
                remark = CONCAT(IFNULL(CONCAT(remark, ' | '), ''), ?) WHERE id = ?",
            [$loc['locationid'], gf_user(), 'Changed from ' . $old . ' to ' . $loc['location_name'] . ' by ' . gf_user() . ' on ' . date('d-m-Y H:i'), $id])->close();
        $krf->commit();
        gf_ok([], $s['send_no'] . ' now goes to ' . $loc['location_name'] . '.');
    }

    if ($action === 'send_cancel') {
        $id = (int) gf_post('id', 0);
        $krf->begin_transaction();
        $s = gf_rows($krf, "SELECT * FROM krf_graft_poly_send WHERE id = ? AND projectid = ? FOR UPDATE", [$id, $projectid]);
        if (!$s || $s[0]['status'] !== 'Sent') {
            $krf->rollback();
            gf_fail('Only a send not received yet can be cancelled. Please refresh.');
        }
        $s = $s[0];
        $tr = gf_rows($krf, "SELECT polyhouseplantid FROM krf_graft_poly_send_tray WHERE send_id = ? AND state = 'Sent' FOR UPDATE", [$id]);
        $user = gf_user();
        $note = "[Moved to 'Grafted' | " . count($tr) . ' tray(s) by ' . $user . ' on ' . date('d-M-Y h:i A') . ' | Note: ' . $s['send_no'] . ' cancelled, trays stay in ' . $s['grafting_unit_name'] . ']';
        gp_set_status($krf, array_column($tr, 'polyhouseplantid'), 'Move for Polyhouse', 'Grafted', $note, $user);
        gf_exec($krf, "UPDATE krf_graft_poly_send_tray SET state = 'Cancelled' WHERE send_id = ? AND state = 'Sent'", [$id])->close();
        gf_exec($krf, "UPDATE krf_graft_poly_send SET status = 'Cancelled', updated_by = ? WHERE id = ?", [$user, $id])->close();
        gp_trip_follow($krf, $s['vehicle_trip_id'] ? (int) $s['vehicle_trip_id'] : null);
        $krf->commit();
        gf_ok([], $s['send_no'] . ' cancelled: ' . count($tr) . ' trays are back on ' . ($s['bedrackname'] ?: 'no rack') . ' in ' . $s['grafting_unit_name'] . '.');
    }

    if ($action === 'short_action') {
        // trays the polyhouse did not receive: back to the grafting unit rack, or lost (Tray Dead)
        $id = (int) gf_post('id', 0);
        $back = gf_post('what') === 'back';
        $krf->begin_transaction();
        $s = gf_rows($krf, "SELECT * FROM krf_graft_poly_send WHERE id = ? AND projectid = ? FOR UPDATE", [$id, $projectid]);
        if (!$s || $s[0]['status'] !== 'Short') {
            $krf->rollback();
            gf_fail('Nothing short on this send. Please refresh.');
        }
        $s = $s[0];
        $tr = gf_rows($krf, "SELECT polyhouseplantid FROM krf_graft_poly_send_tray WHERE send_id = ? AND state = 'Short' FOR UPDATE", [$id]);
        $user = gf_user();
        $to = $back ? 'Grafted' : 'Tray Dead';
        $note = "[Moved to '" . $to . "' | " . count($tr) . ' tray(s) by ' . $user . ' on ' . date('d-M-Y h:i A') . ' | Note: not received in ' . (gf_location_names($hrm, [$s['to_locationid']])[$s['to_locationid']] ?? $s['to_locationid'])
            . ' (' . $s['send_no'] . ')' . ($back ? ', back to ' . ($s['bedrackname'] ?: 'no rack') . ' in ' . $s['grafting_unit_name'] : ', marked lost') . ']';
        gp_set_status($krf, array_column($tr, 'polyhouseplantid'), 'Move for Polyhouse', $to, $note, $user);
        gf_exec($krf, "UPDATE krf_graft_poly_send_tray SET state = ? WHERE send_id = ? AND state = 'Short'", [$back ? 'Back to rack' : 'Lost', $id])->close();
        gf_exec($krf, "UPDATE krf_graft_poly_send SET status = 'Closed', short_action = ?, short_by = ?, short_at = NOW(), updated_by = ? WHERE id = ?",
            [$back ? 'Back to rack' : 'Lost', $user, $user, $id])->close();
        $krf->commit();
        gf_ok([], count($tr) . ' trays of ' . $s['send_no'] . ($back ? ' are back on ' . ($s['bedrackname'] ?: 'no rack') . ' in ' . $s['grafting_unit_name'] . '.' : ' marked lost (Tray Dead).'));
    }

    /* ================= Receive from Grafting (polyhouse) ================= */
    if ($action === 'recv_init') {
        // locations with trays sent to them and not received yet
        $rows = gf_rows($krf, "SELECT s.to_locationid id, COUNT(DISTINCT s.stockorder_no) orders, SUM(s.trays) trays
            FROM krf_graft_poly_send s WHERE s.projectid = ? AND s.status = 'Sent' GROUP BY s.to_locationid", [$projectid]);
        $names = gf_location_names($hrm, array_column($rows, 'id'));
        foreach ($rows as &$r) {
            $r['name'] = $names[$r['id']] ?? $r['id'];
        }
        unset($r);
        usort($rows, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
        $pend = gf_rows($krf, "SELECT s.to_locationid, s.stockorder_no, s.product_name, s.grafting_unit_name, COUNT(*) sends, SUM(s.trays) trays, SUM(s.plants) plants,
                MIN(s.sent_at) first_at, MAX(s.sent_at) last_at
            FROM krf_graft_poly_send s WHERE s.projectid = ? AND s.status = 'Sent'
            GROUP BY s.to_locationid, s.stockorder_no, s.product_name, s.grafting_unit_name ORDER BY MIN(s.sent_at)", [$projectid]);
        foreach ($pend as &$r) {
            $r['location'] = $names[$r['to_locationid']] ?? $r['to_locationid'];
        }
        unset($r);
        $all = gp_polyhouses($krf, $hrm, $projectid);
        gf_ok(['waiting' => $rows, 'pending' => $pend, 'locations' => $all['locations'], 'all_polyhouses' => $all['polyhouses']]);
    }

    if ($action === 'recv_lookup') {
        // one tray of an order -> all trays of that order sent to its location + the polyhouses (and beds) of that location
        $code = strtoupper(trim((string) gf_post('barcode')));
        $locid = trim((string) gf_post('location'));
        if ($code === '') {
            gf_fail('Please scan a tray.');
        }
        $st = gf_rows($krf, "SELECT s.stockorder_no, s.product_name, s.to_locationid, s.send_no, st.state, s.status
            FROM krf_graft_poly_send_tray st JOIN krf_graft_poly_send s ON s.id = st.send_id
            WHERE s.projectid = ? AND st.barcode = ? ORDER BY st.id DESC LIMIT 1", [$projectid, $code]);
        if (!$st) {
            gf_fail($code . ' was not sent from a grafting unit.');
        }
        $st = $st[0];
        if ($st['state'] !== 'Sent' || $st['status'] !== 'Sent') {
            gf_fail($code . ' (' . $st['send_no'] . ') is ' . strtolower($st['state'] === 'Sent' ? $st['status'] : $st['state']) . ', nothing to receive.');
        }
        $locName = gf_location_names($hrm, [$st['to_locationid']])[$st['to_locationid']] ?? $st['to_locationid'];
        if ($locid !== '' && $st['to_locationid'] !== $locid) {
            gf_fail($code . ' is sent to ' . $locName . ', not to this location.');
        }
        $pend = gp_pending($krf, $projectid, $st['stockorder_no'], $st['to_locationid'], false);
        $sends = [];
        foreach ($pend as $p) {
            $sends[$p['send_no']] = ['send_no' => $p['send_no'], 'from' => $p['grafting_unit_name'], 'sent_at' => $p['sent_at'], 'trays' => ($sends[$p['send_no']]['trays'] ?? 0) + 1];
        }
        $phs = gp_location_beds($krf, $projectid, $st['to_locationid'], gp_tray_type($pend));
        if (!$phs) {
            gf_fail($locName . ' has no polyhouse in the polyhouse master.');
        }
        gf_ok(['barcode' => $code, 'stockorder_no' => $st['stockorder_no'], 'product_name' => $st['product_name'],
            'locationid' => $st['to_locationid'], 'location' => $locName,
            'trays' => count($pend), 'plants' => array_sum(array_column($pend, 'plants')), 'sends' => array_values($sends), 'polyhouses' => $phs]);
    }

    /* items = [{barcode, received, beds: [{ph, bed, n}, ...], remark}, ...] (one per order), all sent to one location;
       beds can be in any polyhouses of that location. One transaction. */
    if ($action === 'recv_save') {
        $loc = gp_location($krf, $hrm, $projectid, trim((string) gf_post('location')));
        if (!$loc) {
            gf_fail('Please pick the location.');
        }
        $items = json_decode((string) gf_post('items', ''), true);
        if (!is_array($items) || !$items) {
            gf_fail('Please scan a tray.');
        }
        if (count($items) > 100) {
            gf_fail('Please receive at most 100 orders at a time.');
        }
        $user = gf_user();
        $krf->begin_transaction();
        $done = [];
        $seen = [];
        // check every card first (same order twice, trays received), then save
        foreach ($items as $it) {
            $code = strtoupper(trim((string) ($it['barcode'] ?? '')));
            if ($code === '') {
                continue;
            }
            if (!isset($it['received']) || $it['received'] === '' || !is_numeric($it['received'])) {
                throw new RuntimeException($code . ': please enter the trays received (0 if none came).');
            }
            $o = gf_rows($krf, "SELECT s.stockorder_no FROM krf_graft_poly_send_tray st JOIN krf_graft_poly_send s ON s.id = st.send_id
                WHERE s.projectid = ? AND st.barcode = ? ORDER BY st.id DESC LIMIT 1", [$projectid, $code]);
            $order = $o ? $o[0]['stockorder_no'] : $code;
            if (isset($seen[$order])) {
                throw new RuntimeException($order . ' is in the list twice. Please keep one card.');
            }
            $seen[$order] = true;
        }
        foreach ($items as $it) {
            $code = strtoupper(trim((string) ($it['barcode'] ?? '')));
            if ($code === '') {
                continue;
            }
            $done[] = gp_receive_one($krf, $projectid, $loc, $code, (int) $it['received'], is_array($it['beds'] ?? null) ? $it['beds'] : [],
                trim((string) ($it['remark'] ?? '')), $user);
        }
        if (!$done) {
            throw new RuntimeException('Please scan a tray.');
        }
        // vehicle trips of these orders: all their sends received -> trip Delivered
        $ord = array_column($done, 'order');
        foreach (gf_rows($krf, "SELECT DISTINCT vehicle_trip_id FROM krf_graft_poly_send WHERE projectid = ? AND to_locationid = ? AND vehicle_trip_id IS NOT NULL
                AND stockorder_no IN (" . implode(',', array_fill(0, count($ord), '?')) . ")", array_merge([$projectid, $loc['locationid']], $ord)) as $tr) {
            gp_trip_follow($krf, (int) $tr['vehicle_trip_id']);
        }
        $krf->commit();
        $short = array_sum(array_column($done, 'short'));
        $tail = $short ? ' ' . $short . ($short === 1 ? ' tray' : ' trays') . ' less received: the grafting unit is told.' : '';
        if (count($done) === 1) {
            $r = $done[0];
            gf_ok(['receipt_ids' => [$r['receipt_id']]], $r['got']
                ? 'Received ' . $r['got'] . ' trays (' . number_format($r['plants']) . ' plants) of ' . $r['order'] . ': ' . implode(', ', $r['parts']) . '.' . $tail
                : 'Nothing received of ' . $r['order'] . '.' . $tail);
        }
        gf_ok(['receipt_ids' => array_column($done, 'receipt_id')], count($done) . ' orders received in ' . $loc['location_name'] . ': '
            . array_sum(array_column($done, 'got')) . ' trays, ' . number_format(array_sum(array_column($done, 'plants'))) . ' plants.' . $tail);
    }

    if ($action === 'recv_list') {
        $from = gf_date(gf_post('from'), date('Y-m-d', strtotime('-30 day')));
        $to = gf_date(gf_post('to'), $today);
        $p = [$projectid, $from, $to];
        $w = '';
        if (trim((string) gf_post('location')) !== '') {
            $w = ' AND r.locationid = ?';
            $p[] = trim((string) gf_post('location'));
        }
        $rows = gf_rows($krf, "SELECT r.*, (SELECT GROUP_CONCAT(CONCAT(IFNULL(CONCAT(b.polyhouse_name, ' '), ''), b.bed_no, ': ', b.trays) ORDER BY b.id SEPARATOR ', ')
                    FROM krf_graft_poly_receipt_bed b WHERE b.receipt_id = r.id) beds,
                (SELECT MAX(s.product_name) FROM krf_graft_poly_send s WHERE s.projectid = r.projectid AND s.stockorder_no = r.stockorder_no) product_name
            FROM krf_graft_poly_receipt r WHERE r.projectid = ? AND DATE(r.received_at) BETWEEN ? AND ?$w ORDER BY r.id DESC LIMIT 3000", $p);
        $names = gf_location_names($hrm, array_column($rows, 'locationid'));
        foreach ($rows as &$r) {
            $r['location'] = $names[$r['locationid']] ?? $r['locationid'];
        }
        unset($r);
        gf_ok(['rows' => $rows, 'from' => $from, 'to' => $to]);
    }

    gf_fail('Unknown action.');
} catch (Throwable $e) {
    @$krf->rollback();
    gf_fail($e->getMessage());
}
