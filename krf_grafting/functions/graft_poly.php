<?php
/**
 * Grafted trays: grafting unit -> polyhouse (SQL 21).
 *
 *  Send to Polyhouse (grafting, send_polyhouse.php)
 *    scan one grafted tray -> its order on that rack + level of the grafting unit (status Grafted) -> trays to send,
 *    location -> Save: those trays get status 'Move for Polyhouse' (krf_graft_poly_send + _tray); the polyhouse is picked on receive (SQL 24).
 *    Before it is received: change the location, or cancel (trays back to Grafted).
 *    Trays the polyhouse did not receive are 'Short': grafting person picks Back to rack (Grafted) or Mark lost (Tray Dead).
 *
 *  Receive from Grafting (polyhouse, receive_grafting.php)
 *    pick the location, scan one tray of an order -> all trays of that order sent to that location (top total),
 *    trays received (can be less) and trays per polyhouse + bed of that location (room = capacity for this tray type - trays in the bed) ->
 *    Save: those trays get status 'Readytosale' on their bed (+ one krf_readytosale_stocks row each); trays not received = Short.
 */

if (!function_exists('gp_in_bed_statuses')) {

    /** Statuses of trays that take a place in a bed (same list as Bed Data Check). */
    function gp_in_bed_statuses(): array
    {
        return ['Polyhouse', 'Readytosale', 'Hardening', 'Healing', 'Clip Stick Removal', 'Allocated', 'Loading', 'Move for Opensale', 'OpenStock', 'reverify', 'Bed Shifting', ''];
    }

    /** Polyhouses a grafting unit can send to (polyhouse master, not grafting units), with location names. */
    function gp_polyhouses(mysqli $krf, $hrm, int $projectid): array
    {
        $rows = gf_rows($krf, "SELECT polyhouseid, polyhousename, locationid, structure_type FROM krf_polyhouse_master
            WHERE projectid = ? AND status = 'Active' AND (tedit IS NULL OR tedit = '') AND IFNULL(structure_type, '') <> 'GraftingUnit'
            ORDER BY locationid, polyhousename", [$projectid]);
        $names = gf_location_names($hrm, array_column($rows, 'locationid'));
        $locs = [];
        $phs = [];
        foreach ($rows as $r) {
            $lid = (string) $r['locationid'];
            $locs[$lid] = ['id' => $lid, 'name' => $names[$lid] ?? ($lid ?: 'No location')];
            $phs[] = ['id' => (int) $r['polyhouseid'], 'name' => $r['polyhousename'], 'locationid' => $lid];
        }
        $locs = array_values($locs);
        usort($locs, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
        return ['locations' => $locs, 'polyhouses' => $phs];
    }

    /** One polyhouse of the master (not a grafting unit), or null. */
    function gp_polyhouse(mysqli $krf, int $projectid, int $id): ?array
    {
        $r = gf_rows($krf, "SELECT polyhouseid, polyhousename, locationid, beddetails FROM krf_polyhouse_master
            WHERE projectid = ? AND polyhouseid = ? AND status = 'Active' AND (tedit IS NULL OR tedit = '') AND IFNULL(structure_type, '') <> 'GraftingUnit'", [$projectid, $id]);
        return $r[0] ?? null;
    }

    /** The grafted tray scanned at the grafting unit: its plant row + order / rack / level, and the trays of that order there. */
    function gp_send_lookup(mysqli $krf, int $projectid, string $code): array
    {
        $t = gf_rows($krf, "SELECT polyhouseplantid, barcode, status, polyhouseid, locationid, bedrackname, shelf_level, stockorder_no, productid, productname
            FROM krf_polyhouse_plant_details WHERE projectid = ? AND barcode = ? AND (tedit IS NULL OR tedit = '')
            ORDER BY polyhouseplantid DESC LIMIT 1", [(string) $projectid, $code]);
        if (!$t) {
            throw new RuntimeException($code . ' is not a tray in the polyhouse data.');
        }
        $t = $t[0];
        if ($t['status'] === 'Move for Polyhouse') {
            $s = gf_rows($krf, "SELECT s.send_no FROM krf_graft_poly_send_tray st JOIN krf_graft_poly_send s ON s.id = st.send_id
                WHERE st.polyhouseplantid = ? AND st.state IN ('Sent', 'Short') ORDER BY st.id DESC LIMIT 1", [$t['polyhouseplantid']]);
            throw new RuntimeException($code . ' is already sent' . ($s ? ' (' . $s[0]['send_no'] . ')' : '') . '.');
        }
        $units = gf_units($krf, $projectid);
        if (!isset($units[(int) $t['polyhouseid']])) {
            throw new RuntimeException($code . ' is not in a grafting unit (status ' . ($t['status'] ?: 'blank') . ').');
        }
        if ($t['status'] !== 'Grafted') {
            throw new RuntimeException($code . ' has status ' . ($t['status'] ?: 'blank') . ', not Grafted.');
        }
        $unit = $units[(int) $t['polyhouseid']];
        $all = gp_rack_trays($krf, $projectid, $t, false);
        return [
            'barcode' => $code, 'stockorder_no' => $t['stockorder_no'], 'productid' => $t['productid'], 'product_name' => $t['productname'],
            'grafting_unit_id' => (int) $unit['polyhouseid'], 'grafting_unit_name' => $unit['polyhousename'], 'from_locationid' => (string) $unit['locationid'],
            'rack' => (string) $t['bedrackname'], 'level' => (string) $t['shelf_level'],
            'trays' => count($all), 'plants' => array_sum(array_column($all, 'plants')), 'tray_plants' => array_map('intval', array_column($all, 'plants')), 'row' => $t,
        ];
    }

    /** Trays of the same order on the same rack + level of the grafting unit with status Grafted (scanned tray first). */
    function gp_rack_trays(mysqli $krf, int $projectid, array $t, bool $lock): array
    {
        return gf_rows($krf, "SELECT polyhouseplantid, barcode, GREATEST(IFNULL(qtypertray, 0) - IFNULL(failurecount, 0), 0) plants
            FROM krf_polyhouse_plant_details
            WHERE projectid = ? AND polyhouseid = ? AND stockorder_no = ? AND status = 'Grafted' AND (tedit IS NULL OR tedit = '')
              AND IFNULL(bedrackname, '') = ? AND IFNULL(shelf_level, '') = ?
            ORDER BY (polyhouseplantid = ?) DESC, polyhouseplantid" . ($lock ? ' FOR UPDATE' : ''),
            [(string) $projectid, (string) $t['polyhouseid'], $t['stockorder_no'], (string) $t['bedrackname'], (string) $t['shelf_level'], (int) $t['polyhouseplantid']]);
    }

    /** Next send number GPS-00001 of the project (call inside the transaction). */
    function gp_next_send_no(mysqli $krf, int $projectid): string
    {
        $r = gf_rows($krf, "SELECT send_no FROM krf_graft_poly_send WHERE projectid = ? ORDER BY id DESC LIMIT 1 FOR UPDATE", [$projectid]);
        $n = $r ? (int) preg_replace('/\D/', '', $r[0]['send_no']) : 0;
        return 'GPS-' . str_pad((string) ($n + 1), 5, '0', STR_PAD_LEFT);
    }

    /** A location polyhouses can receive in: ['locationid', 'location_name'] or null (only locations with a polyhouse that is not a grafting unit). */
    function gp_location(mysqli $krf, $hrm, int $projectid, string $locid): ?array
    {
        foreach (gp_polyhouses($krf, $hrm, $projectid)['locations'] as $l) {
            if ($locid !== '' && (string) $l['id'] === $locid) {
                return ['locationid' => $locid, 'location_name' => $l['name']];
            }
        }
        return null;
    }

    /* ---------- vehicle + freight (Send to Polyhouse, sql 25) ---------- */

    /** Location with its map point (hrm location master, OfficeLat / OfficeLng), or null. */
    function gp_loc_point($hrm, int $projectid, string $locid): ?array
    {
        if ($locid === '') {
            return null;
        }
        // HRM connection, else Karjee connection + HRM database name (gf_locmaster_rows)
        try {
            $r = gf_locmaster_rows($hrm, 'LocationId AS id, LocationName AS name, OfficeLat AS lat, OfficeLng AS lng',
                'LocationId = ? AND ProjectID = ? LIMIT 1', [$locid, (string) $projectid]);
        } catch (Throwable $e) {
            throw new RuntimeException('Location master could not be read: ' . $e->getMessage());
        }
        if (!$r) {
            return null;
        }
        return ['id' => (string) $r[0]['id'], 'name' => (string) $r[0]['name'],
            'lat' => is_numeric($r[0]['lat']) ? (float) $r[0]['lat'] : 0.0, 'lng' => is_numeric($r[0]['lng']) ? (float) $r[0]['lng'] : 0.0];
    }

    /** Km between two locations, straight line like Internal Dispatch (haversine, 2 decimals); null when a location has no map point. */
    function gp_km(array $a, array $b): ?float
    {
        if ($a['id'] === $b['id']) {
            return 0.0;
        }
        if (!$a['lat'] || !$a['lng'] || !$b['lat'] || !$b['lng']) {
            return null;
        }
        $r = M_PI / 180;
        $h = sin(($b['lat'] - $a['lat']) * $r / 2) ** 2 + cos($a['lat'] * $r) * cos($b['lat'] * $r) * sin(($b['lng'] - $a['lng']) * $r / 2) ** 2;
        return round(6371 * 2 * atan2(sqrt($h), sqrt(1 - $h)), 2);
    }

    /**
     * Vehicles for $plants plants from location $fromId to $toId, freight per Dispatch Management (getFreightSuggestion:
     * krf_freight_master slab of the km, fixed or rate x km). Trips = plants / plants capacity rounded up; total = charge x trips.
     * $oneTrip (user, 2026-12-06): all plants in ONE trip even when more than the capacity (e.g. 11,000 in a 10,000 vehicle);
     * trips = 1, total = charge, 'over' = plants above the capacity.
     * Throws RuntimeException with a plain message.
     */
    function gp_vehicle_options(mysqli $krf, $hrm, int $projectid, string $fromId, string $toId, int $plants, bool $oneTrip = false): array
    {
        require_once dirname(__DIR__, 2) . '/krf-orderandsales/functions/vehicle_functions.php';
        $from = gp_loc_point($hrm, $projectid, $fromId);
        $to = gp_loc_point($hrm, $projectid, $toId);
        if (!$from || !$to) {
            throw new RuntimeException('Location ' . (!$from ? $fromId : $toId) . ' not found in the location master (hrm_AttendanceLocationMaster, project ' . $projectid . ').');
        }
        $km = gp_km($from, $to);
        if ($km === null) {
            throw new RuntimeException('No map point (latitude / longitude) for ' . (!$from['lat'] || !$from['lng'] ? $from['name'] : $to['name'])
                . ' in the location master, so the km and freight cannot be worked out.');
        }
        $s = getFreightSuggestion($krf, $projectid, $km, $plants);
        $list = [];
        foreach ($s['suggestions'] ?? [] as $v) {
            $cap = (int) $v['plantscapacity'];
            $trips = $cap > 0 && $plants > 0 && !$oneTrip ? (int) ceil($plants / $cap) : 1;
            $list[] = ['id' => (int) $v['vehicleid'], 'name' => (string) $v['vehiclename'], 'no' => (string) $v['vehicleno'], 'capacity' => $cap,
                'charge' => round((float) $v['charge'], 2), 'calc' => (string) ($v['calculationtype'] ?? 'fixed'), 'trips' => $trips,
                'over' => $oneTrip && $cap > 0 ? max(0, $plants - $cap) : 0,
                'total' => round((float) $v['charge'] * $trips, 2)];
        }
        return ['from' => $from, 'to' => $to, 'km' => $km, 'plants' => $plants, 'one_trip' => $oneTrip, 'slab' => (string) ($s['range_label'] ?? ''),
            'best' => !empty($s['best_vehicle']) ? (int) $s['best_vehicle']['vehicleid'] : 0, 'vehicles' => $list];
    }

    /** New krf_vehicletrip row (status Dispatched) + its status history. Call inside the transaction. Returns [trip_id, trip_no].
        $kind (optional): status, purpose, type, note (history text) - Grafting Demand Allocation uses Planned / Polyhouse to Grafting. */
    function gp_make_trip(mysqli $krf, int $projectid, array $opt, array $veh, string $remark, array $kind = []): array
    {
        $kind += ['status' => 'Dispatched', 'purpose' => 'Grafted trays to polyhouse', 'type' => 'Grafting to Polyhouse',
            'note' => 'Grafted trays sent to ' . $opt['to']['name'] . ' by ' . gf_user()];
        $no = '';
        for ($i = 0; $i < 20 && $no === ''; $i++) {
            $try = 'TRIP-' . date('Ymd') . '-' . strtoupper(substr(uniqid('', true), -4));
            if (!gf_rows($krf, "SELECT trip_id FROM krf_vehicletrip WHERE trip_no = ? LIMIT 1", [$try])) {
                $no = $try;
            }
            usleep(1000);
        }
        if ($no === '') {
            throw new RuntimeException('Could not make a trip number. Please try again.');
        }
        $by = min((int) ($_SESSION['loginid'] ?? 0), 2147483647);
        gf_exec($krf, "INSERT INTO krf_vehicletrip (trip_no, project_id, vehicle_id, vehicle_no, from_location_id, from_location_name, from_lat, from_lon,
                to_location_id, to_location_name, to_lat, to_lon, distance_km, distance_source, freight_amount, freight_discount_percent, payable_freight_amount,
                purpose_to_move, dispatch_type, move_for, dispatch_time, status, delivery_date, remarks, created_by)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,'GPS',?,0,?,?,?,CURDATE(),IF(? = 'Planned', NULL, NOW()),?,CURDATE(),?,?)",
            [$no, (string) $projectid, $veh['id'], $veh['no'] !== '' ? $veh['no'] : $veh['name'],
             $opt['from']['id'], $opt['from']['name'], $opt['from']['lat'] ?: null, $opt['from']['lng'] ?: null,
             $opt['to']['id'], $opt['to']['name'], $opt['to']['lat'] ?: null, $opt['to']['lng'] ?: null,
             $opt['km'], $veh['total'], $veh['total'], $kind['purpose'], $kind['type'], $kind['status'], $kind['status'], mb_substr($remark, 0, 1000), $by])->close();
        $tid = (int) $krf->insert_id;
        gf_exec($krf, "INSERT INTO krf_vehicletrip_status_history (trip_id, status, remarks, created_by) VALUES (?, ?, ?, ?)",
            [$tid, $kind['status'], mb_substr($kind['note'], 0, 500), $by])->close();
        return [$tid, $no];
    }

    /** Move a trip to $to (Dispatched / Delivered / Cancelled) unless it is already there or finished; adds a history row. */
    function gp_trip_set(mysqli $krf, ?int $tripId, string $to, string $note): void
    {
        if (!$tripId) {
            return;
        }
        $st = gf_exec($krf, "UPDATE krf_vehicletrip SET status = ?, dispatch_time = IF(? = 'Dispatched' AND dispatch_time IS NULL, NOW(), dispatch_time),
                delivered_time = IF(? = 'Delivered', NOW(), delivered_time)
            WHERE trip_id = ? AND status NOT IN ('Delivered', 'Cancelled') AND status <> ?", [$to, $to, $to, $tripId, $to]);
        $n = $st->affected_rows;
        $st->close();
        if ($n > 0) {
            gf_exec($krf, "INSERT INTO krf_vehicletrip_status_history (trip_id, status, remarks, created_by) VALUES (?, ?, ?, ?)",
                [$tripId, $to, mb_substr($note, 0, 500), min((int) ($_SESSION['loginid'] ?? 0), 2147483647)])->close();
        }
    }

    /** After a send of a trip is cancelled or received: all sends cancelled -> trip Cancelled; none left Sent (some received) -> Delivered. */
    function gp_trip_follow(mysqli $krf, ?int $tripId): void
    {
        if (!$tripId) {
            return;
        }
        $c = gf_rows($krf, "SELECT SUM(status = 'Sent') sent, SUM(status <> 'Cancelled') live FROM krf_graft_poly_send WHERE vehicle_trip_id = ?", [$tripId])[0];
        $to = (int) $c['live'] === 0 ? 'Cancelled' : ((int) $c['sent'] === 0 ? 'Delivered' : '');
        if ($to === '') {
            return;
        }
        $st = gf_exec($krf, "UPDATE krf_vehicletrip SET status = ?, delivered_time = IF(? = 'Delivered', NOW(), delivered_time)
            WHERE trip_id = ? AND status NOT IN ('Delivered', 'Cancelled')", [$to, $to, $tripId]);
        $n = $st->affected_rows;
        $st->close();
        if ($n > 0) {
            gf_exec($krf, "INSERT INTO krf_vehicletrip_status_history (trip_id, status, remarks, created_by) VALUES (?, ?, ?, ?)",
                [$tripId, $to, $to === 'Delivered' ? 'Grafted trays received in the polyhouse by ' . gf_user() : 'All sends of the trip cancelled by ' . gf_user(),
                 min((int) ($_SESSION['loginid'] ?? 0), 2147483647)])->close();
        }
    }

    /** One send: the given trays of one order + rack + level go to location $dest (status Move for Polyhouse); the polyhouse is picked on receive.
        Call inside the transaction, trays locked. */
    function gp_send_one(mysqli $krf, int $projectid, array $t, string $code, array $trays, array $dest, string $user): array
    {
        $want = count($trays);
        $no = gp_next_send_no($krf, $projectid);
        $note = "[Moved to 'Move for Polyhouse' | " . $want . ' tray(s) by ' . $user . ' on ' . date('d-M-Y h:i A') . ' | Note: ' . $no . ' from '
            . $t['grafting_unit_name'] . ' ' . ($t['rack'] ?: 'no rack') . ($t['level'] !== '' ? ' level ' . $t['level'] : '') . ' to ' . $dest['location_name'] . ']';
        if (gp_set_status($krf, array_column($trays, 'polyhouseplantid'), 'Grafted', 'Move for Polyhouse', $note, $user) !== $want) {
            throw new RuntimeException('Some trays of ' . $t['stockorder_no'] . ' changed while saving. Please scan again.');
        }
        $plants = array_sum(array_column($trays, 'plants'));
        gf_exec($krf, "INSERT INTO krf_graft_poly_send
                (send_no, projectid, grafting_unit_id, grafting_unit_name, from_locationid, bedrackname, shelf_level, stockorder_no, productid, product_name,
                 to_locationid, to_polyhouseid, to_polyhouse_name, trays, plants, status, scanned_barcode, sent_by, updated_by)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Sent',?,?,?)",
            [$no, $projectid, $t['grafting_unit_id'], $t['grafting_unit_name'], $t['from_locationid'], $t['rack'], $t['level'], $t['stockorder_no'],
             (string) $t['productid'], (string) $t['product_name'], (string) $dest['locationid'], null, null,
             $want, $plants, $code, $user, $user])->close();
        $sid = $krf->insert_id;
        foreach ($trays as $x) {
            gf_exec($krf, "INSERT INTO krf_graft_poly_send_tray (send_id, projectid, polyhouseplantid, barcode, plants, state) VALUES (?,?,?,?,?,'Sent')",
                [$sid, $projectid, (int) $x['polyhouseplantid'], $x['barcode'], (int) $x['plants']])->close();
        }
        return ['id' => $sid, 'send_no' => $no, 'plants' => $plants];
    }

    /** Appends a line to movementremark of plant rows and sets status (only rows still in $from status). Returns rows changed. */
    function gp_set_status(mysqli $krf, array $ids, string $from, string $to, string $note, string $user, array $extra = []): int
    {
        if (!$ids) {
            return 0;
        }
        $set = '';
        $p = [$to, $user, $note, $note];
        foreach ($extra as $col => $v) {
            $set .= ', ' . $col . ' = ?';
            $p[] = $v;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = gf_exec($krf, "UPDATE krf_polyhouse_plant_details
            SET status = ?, move_at = CURDATE(), updated_by = ?,
                movementremark = IF(movementremark IS NULL OR movementremark = '', ?, CONCAT(movementremark, '\n', ?))$set
            WHERE status = ? AND polyhouseplantid IN ($in)", array_merge($p, [$from], array_map('intval', $ids)));
        $n = $st->affected_rows;
        $st->close();
        return $n;
    }

    /**
     * Beds of a polyhouse for receiving: capacity for this tray type (x layers), trays in the bed now, free places.
     * Capacity of the tray type of the trays received; when that type has no capacity, the biggest capacity of the bed.
     */
    function gp_beds(mysqli $krf, int $projectid, array $ph, int $trayId): array
    {
        $in = gp_in_bed_statuses();
        $used = [];
        foreach (gf_rows($krf, "SELECT bed_no, COUNT(*) n FROM krf_polyhouse_plant_details
                WHERE projectid = ? AND polyhouseid = ? AND (tedit IS NULL OR tedit = '') AND status IN (" . implode(',', array_fill(0, count($in), '?')) . ")
                  AND IFNULL(bed_no, '') <> '' GROUP BY bed_no", array_merge([(string) $projectid, (string) $ph['polyhouseid']], $in)) as $r) {
            $used[(string) $r['bed_no']] = (int) $r['n'];
        }
        $out = [];
        foreach ((array) json_decode((string) $ph['beddetails'], true) as $b) {
            $name = trim((string) ($b['bedname'] ?? $b['bedno'] ?? $b['bed_no'] ?? ''));
            if ($name === '' || isset($out[$name])) {
                continue;
            }
            $layers = max(1, (int) ($b['layercount'] ?? 1));
            $type = 0;
            $max = 0;
            $tc = $b['traycapacity'] ?? 0;
            if (is_array($tc)) {
                foreach ($tc as $c) {
                    $cap = (int) ($c['capacity'] ?? 0);
                    $max = max($max, $cap);
                    if ($trayId > 0 && (int) ($c['tray_id'] ?? 0) === $trayId) {
                        $type = $cap;
                    }
                }
            } else {
                $max = (int) $tc;
            }
            $cap = ($type > 0 ? $type : $max) * $layers;
            $now = $used[$name] ?? 0;
            $out[$name] = ['bed' => $name, 'capacity' => $cap, 'in_bed' => $now, 'free' => max(0, $cap - $now)];
        }
        uksort($out, 'strnatcasecmp');
        return array_values($out);
    }

    /** Trays of an order sent to a location and not received yet (send status Sent). */
    function gp_pending(mysqli $krf, int $projectid, string $order, string $locationid, bool $lock): array
    {
        return gf_rows($krf, "SELECT st.id st_id, st.send_id, st.polyhouseplantid, st.barcode, st.plants, s.send_no, s.grafting_unit_name, s.sent_at,
                p.status pstatus, p.tray_id
            FROM krf_graft_poly_send_tray st
            JOIN krf_graft_poly_send s ON s.id = st.send_id
            JOIN krf_polyhouse_plant_details p ON p.polyhouseplantid = st.polyhouseplantid
            WHERE s.projectid = ? AND s.stockorder_no = ? AND s.to_locationid = ? AND s.status = 'Sent' AND st.state = 'Sent'
            ORDER BY s.id, st.id" . ($lock ? ' FOR UPDATE' : ''), [$projectid, $order, $locationid]);
    }

    /** Most used tray type of pending trays (bed capacity is per tray type). */
    function gp_tray_type(array $pend): int
    {
        $types = array_count_values(array_map('intval', array_column($pend, 'tray_id')));
        arsort($types);
        return (int) (array_key_first($types) ?? 0);
    }

    /** Polyhouses of a location (not grafting units) with their beds and room for this tray type. */
    function gp_location_beds(mysqli $krf, int $projectid, string $locationid, int $trayId): array
    {
        $out = [];
        foreach (gf_rows($krf, "SELECT polyhouseid, polyhousename, locationid, beddetails FROM krf_polyhouse_master
                WHERE projectid = ? AND locationid = ? AND status = 'Active' AND (tedit IS NULL OR tedit = '') AND IFNULL(structure_type, '') <> 'GraftingUnit'
                ORDER BY polyhousename", [$projectid, $locationid]) as $ph) {
            $out[] = ['id' => (int) $ph['polyhouseid'], 'name' => $ph['polyhousename'], 'beds' => gp_beds($krf, $projectid, $ph, $trayId)];
        }
        usort($out, function ($a, $b) { return strnatcasecmp($a['name'], $b['name']); });
        return $out;
    }

    /**
     * Receive one order sent to location $loc: $got trays (0..sent) put on $beds = [[ph => polyhouseid, bed => name, n => trays], ...]
     * (any polyhouses of that location); the rest are Short (grafting unit decides).
     * Call inside the transaction. Bed room is read again here, so trays saved by an earlier order of the same save count.
     * Trays become Readytosale (+ one krf_readytosale_stocks row each). Throws RuntimeException with a plain message.
     */
    function gp_receive_one(mysqli $krf, int $projectid, array $loc, string $code, int $got, array $beds, string $remark, string $user): array
    {
        $locid = (string) $loc['locationid'];
        $st = gf_rows($krf, "SELECT s.stockorder_no FROM krf_graft_poly_send_tray st JOIN krf_graft_poly_send s ON s.id = st.send_id
            WHERE s.projectid = ? AND st.barcode = ? AND st.state = 'Sent' AND s.status = 'Sent' AND s.to_locationid = ? ORDER BY st.id DESC LIMIT 1",
            [$projectid, $code, $locid]);
        if (!$st) {
            throw new RuntimeException($code . ' has nothing to receive in ' . $loc['location_name'] . ' now. Please refresh.');
        }
        $order = $st[0]['stockorder_no'];
        if ($got < 0) {
            throw new RuntimeException($order . ': please enter the trays received (0 if none came).');
        }
        // bed lines: same polyhouse + bed added together
        $want = [];
        foreach ($beds as $l) {
            $n = (int) ($l['n'] ?? 0);
            $phid = (int) ($l['ph'] ?? 0);
            $bed = trim((string) ($l['bed'] ?? ''));
            if ($n <= 0) {
                continue;
            }
            if ($phid <= 0 || $bed === '') {
                throw new RuntimeException($order . ': please pick the polyhouse and bed for ' . $n . ' trays.');
            }
            $k = $phid . '|' . $bed;
            $want[$k] = ['ph' => $phid, 'bed' => $bed, 'n' => ($want[$k]['n'] ?? 0) + $n];
        }
        if (array_sum(array_column($want, 'n')) !== $got) {
            throw new RuntimeException($order . ': trays put on beds (' . array_sum(array_column($want, 'n')) . ') must be the same as trays received (' . $got . ').');
        }
        $pend = gp_pending($krf, $projectid, $order, $locid, true);
        if ($got > count($pend)) {
            throw new RuntimeException('Only ' . count($pend) . ' trays of ' . $order . ' are sent to ' . $loc['location_name'] . '.');
        }
        // each polyhouse: of this location, bed exists and has room
        $phs = [];
        $trayType = gp_tray_type($pend);
        foreach ($want as $w) {
            if (!isset($phs[$w['ph']])) {
                $ph = gp_polyhouse($krf, $projectid, $w['ph']);
                if (!$ph || (string) $ph['locationid'] !== $locid) {
                    throw new RuntimeException($order . ': that polyhouse is not in ' . $loc['location_name'] . '.');
                }
                $ph['bedinfo'] = array_column(gp_beds($krf, $projectid, $ph, $trayType), null, 'bed');
                $phs[$w['ph']] = $ph;
            }
            $ph = $phs[$w['ph']];
            $bi = $ph['bedinfo'][$w['bed']] ?? null;
            if (!$bi) {
                throw new RuntimeException($order . ': ' . $w['bed'] . ' is not a bed of ' . $ph['polyhousename'] . '.');
            }
            if ($w['n'] > $bi['free']) {
                throw new RuntimeException($order . ': ' . $ph['polyhousename'] . ' ' . $w['bed'] . ' has room for ' . $bi['free'] . ' more trays only (capacity '
                    . $bi['capacity'] . ', ' . $bi['in_bed'] . ' in it now).');
            }
        }
        // scanned tray first, then in the order they were sent
        usort($pend, function ($a, $b) use ($code) { return [$a['barcode'] !== $code, $a['st_id']] <=> [$b['barcode'] !== $code, $b['st_id']]; });
        $take = array_slice($pend, 0, $got);
        $short = array_slice($pend, $got);
        $plants = array_sum(array_column($take, 'plants'));
        $phNames = implode(', ', array_unique(array_map(function ($w) use ($phs) { return $phs[$w['ph']]['polyhousename']; }, $want)));
        $onePh = count($phs) === 1 ? (int) array_key_first($phs) : null;
        gf_exec($krf, "INSERT INTO krf_graft_poly_receipt (projectid, stockorder_no, polyhouseid, polyhouse_name, locationid, sent_trays, received_trays, received_plants,
                short_trays, scanned_barcode, remark, received_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",
            [$projectid, $order, $onePh, $phNames !== '' ? $phNames : null, $locid, count($pend), $got, $plants, count($short), $code, $remark !== '' ? $remark : null, $user])->close();
        $rid = $krf->insert_id;
        // order facts for the ready-to-sale rows
        $soRow = gf_rows($krf, "SELECT psono, clientid, IFNULL(confirmdeliverydate, expected_delivery_date) delivery FROM krf_production_stockorder
            WHERE projectid = ? AND stockorder_no = ? AND (tedit IS NULL OR tedit = '') ORDER BY id DESC LIMIT 1", [$projectid, $order]);
        $so = ['psono' => ($soRow[0]['psono'] ?? '') !== '' ? $soRow[0]['psono'] : null, 'clientid' => $soRow[0]['clientid'] ?? null, 'delivery' => $soRow[0]['delivery'] ?? null];
        $dispatch = function_exists('gf_order_dispatch') ? (gf_order_dispatch($krf, $projectid, [$order])[$order] ?? null) : null;
        $i = 0;
        $parts = [];
        foreach ($want as $w) {
            $ph = $phs[$w['ph']];
            $b = $w['bed'];
            $n = $w['n'];
            $part = array_slice($take, $i, $n);
            $i += $n;
            $parts[] = $ph['polyhousename'] . ' ' . $b . ' ' . $n;
            $note = "[Moved to 'Readytosale' | " . $n . ' tray(s) by ' . $user . ' on ' . date('d-M-Y h:i A') . ' | Note: received from grafting in '
                . $ph['polyhousename'] . ' ' . $b . ' (receipt ' . $rid . ')]';
            $ids = array_column($part, 'polyhouseplantid');
            // plant row: now in this polyhouse + bed, ready to sale (same fields as other ready-to-sale trays)
            if (gp_set_status($krf, $ids, 'Move for Polyhouse', 'Readytosale', $note, $user,
                    ['locationid' => $locid, 'polyhouseid' => (string) $ph['polyhouseid'], 'bed_no' => $b, 'bedrackname' => $b,
                     'shelf_level' => null, 'bedqrcode' => $b, 'growth_stage' => 'ReadyToSale', 'workingstatus' => 'Polyhouse']) !== count($ids)) {
                throw new RuntimeException('Some trays of ' . $order . ' changed while saving. Please scan again.');
            }
            $in = implode(',', array_fill(0, count($ids), '?'));
            gf_exec($krf, "UPDATE krf_polyhouse_plant_details SET psono = IFNULL(NULLIF(psono, ''), ?), dispatchdate_internal = IFNULL(dispatchdate_internal, ?),
                    health_status = IFNULL(NULLIF(health_status, ''), 'Healthy'), updated_at = NOW() WHERE polyhouseplantid IN ($in)",
                array_merge([$so['psono'], $dispatch], array_map('intval', $ids)))->close();
            // ready-to-sale stock: one row per tray (skipped when the tray already has an open one)
            foreach (gf_rows($krf, "SELECT polyhouseplantid, barcode, tray_id, psono, productid, productname,
                        GREATEST(IFNULL(qtypertray, 0) - IFNULL(failurecount, 0), 0) qty
                    FROM krf_polyhouse_plant_details p WHERE polyhouseplantid IN ($in)
                      AND NOT EXISTS (SELECT 1 FROM krf_readytosale_stocks r WHERE r.projectid = ? AND r.polyhouseplantid = CAST(p.polyhouseplantid AS CHAR)
                                      AND r.status = 'Readytosale' AND (r.tedit IS NULL OR r.tedit = ''))",
                    array_merge(array_map('intval', $ids), [$projectid])) as $t) {
                gf_exec($krf, "INSERT INTO krf_readytosale_stocks (stockorder_no, psono, projectid, productionclientid, productid, productname, trayid, qtypertray,
                        locationid, locationname, polyhouseplantid, barcode, bedqrcode, deliverydate, remarks, status, created_by, created_at, updated_at)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Readytosale',?,NOW(),NOW())",
                    [$order, $t['psono'], $projectid, $so['clientid'], (string) $t['productid'], (string) $t['productname'], (int) $t['tray_id'], (int) $t['qty'],
                     $locid, (string) ($loc['location_name'] ?? ''), (string) $t['polyhouseplantid'], (string) $t['barcode'], $b,
                     $so['delivery'], 'Received from grafting: ' . $ph['polyhousename'] . ' ' . $b . ' (receipt ' . $rid . ')', $user])->close();
            }
            $in = implode(',', array_fill(0, count($part), '?'));
            gf_exec($krf, "UPDATE krf_graft_poly_send_tray SET state = 'Received', receipt_id = ?, to_polyhouseid = ?, to_bed = ?, received_at = NOW() WHERE id IN ($in)",
                array_merge([$rid, (int) $ph['polyhouseid'], $b], array_map('intval', array_column($part, 'st_id'))))->close();
            gf_exec($krf, "INSERT INTO krf_graft_poly_receipt_bed (receipt_id, polyhouseid, polyhouse_name, bed_no, trays, plants) VALUES (?,?,?,?,?,?)",
                [$rid, (int) $ph['polyhouseid'], $ph['polyhousename'], $b, $n, array_sum(array_column($part, 'plants'))])->close();
        }
        if ($short) {
            $in = implode(',', array_fill(0, count($short), '?'));
            gf_exec($krf, "UPDATE krf_graft_poly_send_tray SET state = 'Short', receipt_id = ? WHERE id IN ($in)",
                array_merge([$rid], array_map('intval', array_column($short, 'st_id'))))->close();
        }
        // each send: received / short and its new status
        foreach (array_unique(array_column($pend, 'send_id')) as $sid) {
            gf_exec($krf, "UPDATE krf_graft_poly_send s
                JOIN (SELECT send_id, SUM(state = 'Received') r, SUM(IF(state = 'Received', plants, 0)) rp, SUM(state = 'Short') sh
                      FROM krf_graft_poly_send_tray WHERE send_id = ? GROUP BY send_id) x ON x.send_id = s.id
                SET s.received_trays = x.r, s.received_plants = x.rp, s.short_trays = x.sh, s.status = IF(x.sh > 0, 'Short', 'Received'),
                    s.received_at = NOW(), s.updated_by = ? WHERE s.id = ?", [(int) $sid, $user, (int) $sid])->close();
        }
        return ['receipt_id' => $rid, 'order' => $order, 'sent' => count($pend), 'got' => $got, 'plants' => $plants, 'short' => count($short), 'parts' => $parts];
    }
}
