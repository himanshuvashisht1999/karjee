<?php
/**
 * Open Sale Demand (krf_opensale_demand/, sql 01).
 *
 *  Dispatch Management > Open Sale Demand (demand_list.php)
 *    location -> polyhouse -> product (crop) -> variety (product) -> the Ready to sale trays of that variety
 *    (krf_polyhouse_plant_details status 'Readytosale') per bed + plants per tray. The user types the plants to take
 *    from each bed: full trays, or all free plants of the bed (free = plants minus other open demands not loaded yet).
 *    Open sale centre (polyhouse master, structure type OpenSale) + optional vehicle (krf_vehicletrip, Planned).
 *
 *  Polyhouse > Open Sale Demand Loading (demand_loading.php)
 *    scan ONE tray of a bed -> the trays given for that bed (scanned first) are SENT: status 'Move for Opensale'
 *    (+ krf_readytosale_stocks 'Move for Opensale'), not sellable yet. Trip: first bed loaded -> Dispatched.
 *
 *  Receiving (sql 03, user 2026-12-07) on Dispatch Management > Open Sale Demand: the centre person confirms the trays
 *    received per bed. Received trays -> krf_opensale_stocks (status OpenSale, sellable) at the centre's location, like
 *    the existing Move for Opensale, and krf_polyhouse_plant_details status 'OpenSale' (sql 04, user 2026-12-07);
 *    trays not received -> lost ('Tray Dead'). All beds loaded + nothing left to receive -> trip Delivered.
 *
 * Reuses the grafting helpers (gf_rows, gf_exec, gf_ok ...) and vehicle code (gp_vehicle_options, gp_make_trip, gp_trip_set).
 */

require_once dirname(__DIR__, 2) . '/krf_grafting/functions/graft_functions.php';
require_once dirname(__DIR__, 2) . '/krf_grafting/functions/graft_poly.php';

if (!function_exists('osd_asset')) {

    /** Path for a css / js file, relative to krf_opensale_demand/ (may start with ../krf_grafting/), with a version. */
    function osd_asset(string $relPath): string
    {
        $full = dirname(__DIR__) . '/' . $relPath;
        return gf_h($relPath . '?v=' . (is_file($full) ? filemtime($full) : time()));
    }

    /** Plants in a tray, like the open sale counter: plants per tray - failed - already dispatched. Alias d. */
    function osd_plants_sql(): string
    {
        return "GREATEST(COALESCE(CAST(d.qtypertray AS SIGNED), 0) - COALESCE(d.failurecount, 0) - COALESCE(CAST(NULLIF(d.dispatchqty, '') AS SIGNED), 0), 0)";
    }

    /** Ready to sale trays still in a bed. Alias d = krf_polyhouse_plant_details. */
    function osd_ready_where(): string
    {
        return "d.status = 'Readytosale' AND (d.tedit IS NULL OR d.tedit = '')";
    }

    /** Open sale centres: polyhouse master rows with structure type / type OpenSale. */
    function osd_centres(mysqli $krf, $hrm, int $projectid): array
    {
        $rows = gf_rows($krf, "SELECT polyhouseid, polyhousename, locationid FROM krf_polyhouse_master
            WHERE projectid = ? AND (status = 'Active' OR status IS NULL) AND (tedit IS NULL OR tedit = '')
              AND (structure_type = 'OpenSale' OR type = 'OpenSale')
            ORDER BY polyhousename", [$projectid]);
        $names = gf_location_names($hrm, array_column($rows, 'locationid'));
        return array_map(function ($r) use ($names) {
            return ['id' => (int) $r['polyhouseid'], 'name' => $r['polyhousename'], 'locationid' => (string) $r['locationid'],
                'location' => $names[$r['locationid']] ?? (string) $r['locationid']];
        }, $rows);
    }

    /** One open sale centre or null. */
    function osd_centre(mysqli $krf, $hrm, int $projectid, int $id): ?array
    {
        foreach (osd_centres($krf, $hrm, $projectid) as $c) {
            if ($c['id'] === $id) {
                return $c;
            }
        }
        return null;
    }

    /**
     * Ready to sale stock per polyhouse + variety, for the pickers of the demand popup.
     * free = plants minus open demands (beds not loaded yet).
     */
    function osd_stock(mysqli $krf, $hrm, int $projectid): array
    {
        $pl = osd_plants_sql();
        $rw = osd_ready_where();
        $rows = gf_rows($krf, "SELECT d.polyhouseid, COALESCE(pm.polyhousename, d.polyhouseid) polyhouse,
                   COALESCE(NULLIF(pm.locationid, ''), d.locationid, '') locationid,
                   d.productid, COALESCE(p.ProductName, d.productname) product_name,
                   COALESCE(p.ProductTypeID, '') crop_id, COALESCE(sc.SubCategoryName, 'Other') crop_name,
                   COUNT(*) trays, SUM($pl) plants
            FROM krf_polyhouse_plant_details d
            LEFT JOIN krf_polyhouse_master pm ON pm.polyhouseid = d.polyhouseid
            LEFT JOIN product_master p ON p.ProductID = d.productid
            LEFT JOIN plant_subcategory_master sc ON sc.SubCategoryID = p.ProductTypeID
            WHERE d.projectid = ? AND $rw AND $pl > 0
            GROUP BY d.polyhouseid, polyhouse, locationid, d.productid, product_name, crop_id, crop_name", [$projectid]);
        $used = [];
        foreach (gf_rows($krf, "SELECT polyhouseid, productid, SUM(alloc_qty) q, SUM(alloc_trays) t FROM krf_opensale_demand_bed
                WHERE projectid = ? AND status = 'Active' AND loaded_at IS NULL GROUP BY polyhouseid, productid", [$projectid]) as $u) {
            $used[$u['polyhouseid'] . '|' . $u['productid']] = $u;
        }
        $names = gf_location_names($hrm, array_column($rows, 'locationid'));
        $locs = [];
        $phs = [];
        $items = [];
        foreach ($rows as $r) {
            $lid = (string) $r['locationid'];
            $phId = (int) $r['polyhouseid'];
            $u = $used[$phId . '|' . $r['productid']] ?? ['q' => 0, 't' => 0];
            $free = max(0, (int) $r['plants'] - (int) $u['q']);
            $locs[$lid] = $locs[$lid] ?? ['id' => $lid, 'name' => $names[$lid] ?? ($lid !== '' ? $lid : 'No location'), 'plants' => 0, 'free' => 0];
            $locs[$lid]['plants'] += (int) $r['plants'];
            $locs[$lid]['free'] += $free;
            $phs[$phId] = $phs[$phId] ?? ['id' => $phId, 'name' => (string) $r['polyhouse'], 'locationid' => $lid, 'plants' => 0, 'free' => 0];
            $phs[$phId]['plants'] += (int) $r['plants'];
            $phs[$phId]['free'] += $free;
            $items[] = ['polyhouseid' => $phId, 'productid' => (string) $r['productid'], 'product_name' => (string) $r['product_name'],
                'crop_id' => (string) $r['crop_id'], 'crop_name' => (string) $r['crop_name'],
                'trays' => (int) $r['trays'], 'plants' => (int) $r['plants'], 'free' => $free];
        }
        $locs = array_values($locs);
        usort($locs, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
        $phs = array_values($phs);
        usort($phs, function ($a, $b) { return strnatcasecmp($a['name'], $b['name']); });
        usort($items, function ($a, $b) { return [$a['crop_name'], $a['product_name']] <=> [$b['crop_name'], $b['product_name']]; });
        return ['locations' => $locs, 'polyhouses' => $phs, 'items' => $items, 'centres' => osd_centres($krf, $hrm, $projectid)];
    }

    /**
     * Beds of one polyhouse with Ready to sale trays of one variety: one row per bed + plants per tray.
     * free / free_trays = what other open demands (not loaded yet) have not taken.
     */
    function osd_beds(mysqli $krf, int $projectid, int $polyhouseid, string $productid): array
    {
        $pl = osd_plants_sql();
        $rw = osd_ready_where();
        $rows = gf_rows($krf, "SELECT COALESCE(d.bedrackname, '') bed, CAST(d.qtypertray AS SIGNED) tray_size, COUNT(*) trays, SUM($pl) plants,
                   MIN(d.sowing_date) sown_from, MAX(d.sowing_date) sown_to, COUNT(DISTINCT d.stockorder_no) orders
            FROM krf_polyhouse_plant_details d
            WHERE d.projectid = ? AND $rw AND d.polyhouseid = ? AND d.productid = ? AND $pl > 0
            GROUP BY bed, tray_size", [$projectid, $polyhouseid, $productid]);
        $used = [];
        foreach (gf_rows($krf, "SELECT bedrackname, tray_size, SUM(alloc_qty) q, SUM(alloc_trays) t FROM krf_opensale_demand_bed
                WHERE projectid = ? AND polyhouseid = ? AND productid = ? AND status = 'Active' AND loaded_at IS NULL
                GROUP BY bedrackname, tray_size", [$projectid, $polyhouseid, $productid]) as $u) {
            $used[$u['bedrackname'] . '|' . (int) $u['tray_size']] = $u;
        }
        foreach ($rows as &$r) {
            $r['tray_size'] = (int) $r['tray_size'];
            $r['key'] = $r['bed'] . '|' . $r['tray_size'];
            $u = $used[$r['key']] ?? ['q' => 0, 't' => 0];
            $r['trays'] = (int) $r['trays'];
            $r['plants'] = (int) $r['plants'];
            $r['orders'] = (int) $r['orders'];
            $r['other'] = (int) $u['q'];
            $r['other_trays'] = (int) $u['t'];
            $r['free'] = max(0, $r['plants'] - $r['other']);
            $r['free_trays'] = max(0, $r['trays'] - $r['other_trays']);
            if ($r['free_trays'] === 0) {
                $r['free'] = 0;
            }
        }
        unset($r);
        usort($rows, function ($a, $b) { return strnatcasecmp($a['bed'], $b['bed']) ?: $a['tray_size'] <=> $b['tray_size']; });
        return $rows;
    }

    /** Trays a bed gives: plants typed / plants per tray, or every free tray when all free plants are taken. */
    function osd_alloc_trays(array $b, int $qty): int
    {
        if ($qty === $b['free']) {
            return $b['free_trays'];
        }
        return $b['tray_size'] > 0 ? intdiv($qty, $b['tray_size']) : 0;
    }

    /** Empty string when the plants typed for a bed are fine, else the reason. */
    function osd_bed_error(array $b, int $qty): string
    {
        $name = ($b['bed'] !== '' ? $b['bed'] : 'No bed') . ' (' . $b['tray_size'] . ' per tray)';
        if ($qty < 0) {
            return $name . ': plants cannot be less than 0.';
        }
        if ($qty > $b['free']) {
            return $name . ': ' . number_format($qty) . ' is more than the free plants of this bed (' . number_format($b['free']) . ').';
        }
        if ($b['tray_size'] > 0 && $qty % $b['tray_size'] !== 0 && $qty !== $b['free']) {
            return $name . ': ' . number_format($qty) . ' plants is not full trays of ' . $b['tray_size'] . ' (or all ' . number_format($b['free']) . ' free).';
        }
        return '';
    }

    /**
     * Loading: Ready to sale trays of the bed of one demand bed row (variety, polyhouse, bed, plants per tray):
     * scanned tray first, then fuller trays, then oldest sowing. Only the trays given to the bed (alloc_trays).
     */
    function osd_load_trays(mysqli $krf, array $bed, int $firstId = 0, bool $lock = false): array
    {
        $pl = osd_plants_sql();
        $rw = osd_ready_where();
        $trays = gf_rows($krf, "SELECT d.*, $pl plants
            FROM krf_polyhouse_plant_details d
            WHERE d.projectid = ? AND $rw AND d.polyhouseid = ? AND d.productid = ? AND COALESCE(d.bedrackname, '') = ?
              AND CAST(d.qtypertray AS SIGNED) = ? AND $pl > 0
            ORDER BY (d.polyhouseplantid = ?) DESC, plants DESC, d.sowing_date, d.polyhouseplantid" . ($lock ? ' FOR UPDATE' : ''),
            [$bed['projectid'], $bed['polyhouseid'], $bed['productid'], $bed['bedrackname'], $bed['tray_size'], $firstId]);
        return array_slice($trays, 0, max(0, (int) $bed['alloc_trays']));
    }

    /** krf_opensale_stocks.open_sale_location is a list (Karjee / Sargawa / Mansoon): the value for a centre name. */
    function osd_centre_short(string $name): string
    {
        $n = strtolower($name);
        if (strpos($n, 'sargw') !== false || strpos($n, 'sargaw') !== false) {
            return 'Sargawa';
        }
        if (strpos($n, 'mansoon') !== false) {
            return 'Mansoon';
        }
        if (strpos($n, 'karjee') !== false) {
            return 'Karjee';
        }
        return '';
    }


    /** Appends a line to remarks of krf_readytosale_stocks rows of these plant rows; optional new status / location. Only rows in status $from. */
    function osd_rts_update(mysqli $krf, array $ids, string $from, string $note, array $set = []): void
    {
        if (!$ids) {
            return;
        }
        $cols = '';
        $p = [];
        foreach ($set as $c => $v) {
            $cols .= $c . ' = ?, ';
            $p[] = $v;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        gf_exec($krf, "UPDATE krf_readytosale_stocks
            SET $cols remarks = CONCAT(COALESCE(remarks, ''), IF(COALESCE(remarks, '') = '', '', ' | '), ?)
            WHERE polyhouseplantid IN ($in) AND LOWER(REPLACE(status, ' ', '')) = ?",
            array_merge($p, [$note], array_map('strval', $ids), [strtolower(str_replace(' ', '', $from))]))->close();
    }

    /**
     * Loading: the trays of one bed are SENT to the open sale centre (status 'Move for Opensale', not sellable until received).
     * Call inside the transaction, trays locked. Returns plants sent.
     */
    function osd_send_trays(mysqli $krf, array $dem, array $bed, array $trays, string $scanned, string $user): int
    {
        $ids = array_map('intval', array_column($trays, 'polyhouseplantid'));
        $note = "[Moved to 'Move for Opensale' | " . count($ids) . ' tray(s) by ' . $user . ' on ' . date('d-M-Y h:i A')
            . ' | Note: Open sale demand ' . $dem['demand_no'] . ' from ' . $bed['polyhouse_name'] . ' / ' . ($bed['bedrackname'] !== '' ? $bed['bedrackname'] : 'no bed')
            . ', sent to ' . $dem['centre_name'] . ']';
        $n = gp_set_status($krf, $ids, 'Readytosale', 'Move for Opensale', $note, $user,
            ['workingstatus' => 'Move for Opensale', 'growth_stage' => 'Move for Opensale']);
        if ($n !== count($ids)) {
            throw new RuntimeException('Some trays of this bed changed while loading. Please scan again.');
        }
        // Ready to sale stock rows leave the polyhouse stock; their location becomes the centre when received
        osd_rts_update($krf, $ids, 'Readytosale', $note, ['status' => 'Move for Opensale']);
        $plants = 0;
        foreach ($trays as $t) {
            $p = (int) $t['plants'];
            $plants += $p;
            gf_exec($krf, "INSERT INTO krf_opensale_demand_loading
                    (bed_id, demand_id, demand_no, projectid, polyhouseplantid, barcode, stockorder_no, polyhouseid, bedrackname, plants,
                     previous_status, new_status, state, centre_id, scanned_barcode, loaded_by)
                VALUES (?,?,?,?,?,?,?,?,?,?,'Readytosale','Move for Opensale','Sent',?,?,?)",
                [$bed['id'], $dem['id'], $dem['demand_no'], $dem['projectid'], (int) $t['polyhouseplantid'], (string) $t['barcode'], (string) $t['stockorder_no'],
                 $bed['polyhouseid'], $bed['bedrackname'], $p, $dem['centre_id'], $scanned, $user])->close();
        }
        gf_exec($krf, "UPDATE krf_opensale_demand_bed SET loaded_trays = ?, loaded_plants = ?, scanned_barcode = ?, loaded_by = ?, loaded_at = NOW() WHERE id = ?",
            [count($ids), $plants, $scanned, $user, $bed['id']])->close();
        return $plants;
    }

    /** Trays of a demand sent and not received yet: loading row (lid, bed_id, plants) + its plant row. Locked when $lock. */
    function osd_sent_trays(mysqli $krf, int $demandId, bool $lock = false): array
    {
        return gf_rows($krf, "SELECT l.id lid, l.bed_id, l.plants sent_plants, l.loaded_at, b.polyhouse_name bed_polyhouse, d.*
            FROM krf_opensale_demand_loading l
            JOIN krf_opensale_demand_bed b ON b.id = l.bed_id
            JOIN krf_polyhouse_plant_details d ON d.polyhouseplantid = l.polyhouseplantid
            WHERE l.demand_id = ? AND l.state = 'Sent'
            ORDER BY l.bed_id, l.id" . ($lock ? ' FOR UPDATE' : ''), [$demandId]);
    }

    /**
     * Receiving: these sent trays arrived at the centre -> plant rows status 'OpenSale' (status, workingstatus, growth_stage;
     * user 2026-12-07) + open sale stock (krf_opensale_stocks, status OpenSale), same columns and update rule as the existing
     * Move for Opensale; ready to sale stock rows get the centre's location. Call inside the transaction.
     */
    function osd_receive_trays(mysqli $krf, array $dem, array $trays, int $receiptId, string $user): int
    {
        if (!$trays) {
            return 0;
        }
        $ids = array_map('intval', array_column($trays, 'polyhouseplantid'));
        $note = "[Moved to 'OpenSale' | Received at " . $dem['centre_name'] . ' | ' . count($ids) . ' tray(s) by ' . $user . ' on ' . date('d-M-Y h:i A')
            . ' | Note: Open sale demand ' . $dem['demand_no'] . ']';
        $n = gp_set_status($krf, $ids, 'Move for Opensale', 'OpenSale', $note, $user, ['workingstatus' => 'OpenSale', 'growth_stage' => 'OpenSale']);
        if ($n !== count($ids)) {
            throw new RuntimeException('Some trays of ' . $dem['demand_no'] . ' are no longer in Move for Opensale (moved by another page). Please open the demand again.');
        }
        osd_rts_update($krf, $ids, 'Move for Opensale', $note, ['locationid' => (string) $dem['centre_locationid'], 'locationname' => (string) $dem['centre_name']]);
        $short = osd_centre_short((string) $dem['centre_name']);
        $plants = 0;
        foreach ($trays as $t) {
            $p = (int) $t['sent_plants'];
            $plants += $p;
            gf_exec($krf, "INSERT INTO krf_opensale_stocks (
                    polyhouseplantid, barcode, stockorder_no, psono, projectid, productid, productname, variety,
                    trayid, tray_code, qtypertray, actual_plant_count, from_locationid, from_locationname,
                    from_polyhouseid, from_polyhousename, from_bed_no, open_sale_location, opensale_locationid, movement_reason,
                    status, remarks, created_by, created_at, updated_at)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Move for Opensale','OpenSale',?,?,NOW(),NOW())
                ON DUPLICATE KEY UPDATE
                    polyhouseplantid = VALUES(polyhouseplantid), status = 'OpenSale', open_sale_location = VALUES(open_sale_location),
                    opensale_locationid = VALUES(opensale_locationid), movement_reason = VALUES(movement_reason),
                    actual_plant_count = VALUES(actual_plant_count), from_locationid = VALUES(from_locationid),
                    from_locationname = VALUES(from_locationname), from_polyhouseid = VALUES(from_polyhouseid),
                    from_polyhousename = VALUES(from_polyhousename), from_bed_no = VALUES(from_bed_no), remarks = VALUES(remarks), updated_at = NOW()",
                [(int) $t['polyhouseplantid'], (string) $t['barcode'], (string) $t['stockorder_no'], (string) $t['psono'], (int) ($t['projectid'] ?: $dem['projectid']),
                 (string) $t['productid'], (string) $t['productname'], (string) $t['variety'], (int) ($t['tray_id'] ?: 1), (string) $t['tray_code'],
                 (int) $t['qtypertray'], $p, (string) $dem['locationid'], (string) $dem['location_name'], (string) $dem['polyhouseid'], (string) $t['bed_polyhouse'],
                 (string) ($t['bed_no'] !== null && $t['bed_no'] !== '' ? $t['bed_no'] : $t['bedrackname']), $short, (string) $dem['centre_locationid'],
                 $note, $user])->close();
        }
        $lin = implode(',', array_fill(0, count($trays), '?'));
        gf_exec($krf, "UPDATE krf_opensale_demand_loading SET state = 'Received', receipt_id = ?, received_by = ?, received_at = NOW()
            WHERE state = 'Sent' AND id IN ($lin)", array_merge([$receiptId, $user], array_map('intval', array_column($trays, 'lid'))))->close();
        return $plants;
    }

    /** Receiving: sent trays that did not arrive are lost (user, 2026-12-07): status 'Tray Dead'. Call inside the transaction. */
    function osd_lose_trays(mysqli $krf, array $dem, array $trays, int $receiptId, string $remark, string $user): void
    {
        if (!$trays) {
            return;
        }
        $ids = array_map('intval', array_column($trays, 'polyhouseplantid'));
        $note = "[Moved to 'Tray Dead' | " . count($ids) . ' tray(s) by ' . $user . ' on ' . date('d-M-Y h:i A')
            . ' | Note: not received at ' . $dem['centre_name'] . ', open sale demand ' . $dem['demand_no'] . ($remark !== '' ? ': ' . $remark : '') . ']';
        if (gp_set_status($krf, $ids, 'Move for Opensale', 'Tray Dead', $note, $user, ['workingstatus' => 'Tray Dead', 'growth_stage' => 'Tray Dead']) !== count($ids)) {
            throw new RuntimeException('Some trays of ' . $dem['demand_no'] . ' are no longer in Move for Opensale (moved by another page). Please open the demand again.');
        }
        osd_rts_update($krf, $ids, 'Move for Opensale', $note, ['status' => 'Tray Dead']);
        $lin = implode(',', array_fill(0, count($trays), '?'));
        gf_exec($krf, "UPDATE krf_opensale_demand_loading SET state = 'Lost', receipt_id = ?, received_by = ?, received_at = NOW()
            WHERE state = 'Sent' AND id IN ($lin)", array_merge([$receiptId, $user], array_map('intval', array_column($trays, 'lid'))))->close();
    }

    /** After loading / receiving / cancelling: no bed left to load and nothing left to receive -> trip Delivered. */
    function osd_trip_done(mysqli $krf, array $dem, string $user): void
    {
        if (!$dem['vehicle_trip_id']) {
            return;
        }
        $c = gf_rows($krf, "SELECT
                (SELECT COUNT(*) FROM krf_opensale_demand_bed WHERE demand_id = ? AND status = 'Active' AND loaded_at IS NULL) to_load,
                (SELECT COUNT(*) FROM krf_opensale_demand_loading WHERE demand_id = ? AND state = 'Sent') to_receive,
                (SELECT COUNT(*) FROM krf_opensale_demand_loading WHERE demand_id = ?) loaded", [$dem['id'], $dem['id'], $dem['id']])[0];
        if ((int) $c['to_load'] === 0 && (int) $c['to_receive'] === 0) {
            gp_trip_set($krf, (int) $dem['vehicle_trip_id'], (int) $c['loaded'] > 0 ? 'Delivered' : 'Cancelled',
                (int) $c['loaded'] > 0 ? 'All trays of ' . $dem['demand_no'] . ' received at ' . $dem['centre_name'] . ' (' . $user . ')' : $dem['demand_no'] . ' cancelled by ' . $user);
        }
    }

    /**
     * Stage of a demand from its beds (beds carry sent = trays loaded and not received yet):
     * To load / Part loaded / To receive / Received / Closed / Cancelled.
     */
    function osd_stage(array $d): string
    {
        if ($d['status'] === 'Cancelled') {
            return 'Cancelled';
        }
        $active = 0;
        $loaded = 0;
        $sent = 0;
        foreach ($d['beds'] as $b) {
            $sent += (int) ($b['sent_trays'] ?? 0);
            if ($b['status'] === 'Active') {
                $active++;
                $loaded += $b['loaded_at'] ? 1 : 0;
            }
        }
        if ($sent > 0) {
            return 'To receive';
        }
        if ($d['status'] === 'Closed') {
            return 'Closed';
        }
        return $active > 0 && $loaded === $active ? 'Received' : ($loaded > 0 ? 'Part loaded' : 'To load');
    }
}
