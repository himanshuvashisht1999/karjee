<?php
/**
 * Grafting Process > Reports (reports.php): every grafting report in one place.
 * gf_report() returns the columns + rows of the report picked; the page draws any of them the same way.
 *
 *   order   Production order wise  (demand date)  asked / sent / received root + scion, trays given, finished, pending, plants left to give
 *   demand  Demand wise            (demand date)  each demand with sent and received plants
 *   labour  Labour wise            (work date)    days, target, trays given, finished, pending, bonus, plants
 *   unit    Grafting unit wise     (work date)    labours, trays given, finished, pending, bonus, plants
 *   rack    Rack wise              (scanned date) finished trays put on each rack of each grafting unit
 *   day     Day wise               (work date)    labours, trays given, finished, bonus, plants per day
 *   product Product wise           (work date)    orders, labours, trays given, finished, plants
 * Tray Tracking has its own page (tray_tracking.php, gf_tray_tracking): where the trays are now and how many.
 *   trays   Tray details           (work date)    every tray sticker: printed, scanned, bonus, where it is now
 */

if (!function_exists('gf_report')) {

    function gf_report_types(): array
    {
        return [
            'order'   => ['name' => 'Production order wise', 'basis' => 'Demand date'],
            'demand'  => ['name' => 'Demand wise', 'basis' => 'Demand date'],
            'labour'  => ['name' => 'Labour wise', 'basis' => 'Work date'],
            'unit'    => ['name' => 'Grafting unit wise', 'basis' => 'Work date'],
            'rack'    => ['name' => 'Rack wise', 'basis' => 'Scanned date'],
            'day'     => ['name' => 'Day wise', 'basis' => 'Work date'],
            'product' => ['name' => 'Product wise', 'basis' => 'Work date'],
            'trays'   => ['name' => 'Tray details', 'basis' => 'Work date'],
        ];
    }

    /** Active allocation rows of the period (work date) with their sticker counts. */
    function gf_report_allocs(mysqli $krf, int $projectid, string $from, string $to, int $unit): array
    {
        $p = [$projectid, $from, $to];
        $w = '';
        if ($unit > 0) {
            $w = ' AND a.grafting_unit_id = ?';
            $p[] = $unit;
        }
        return gf_rows($krf, "SELECT a.id, a.alloc_date, a.locationid, a.labourid, a.labourname, a.stockorder_no, a.product_name, a.grafting_unit_id,
                a.grafting_unit_name, a.given_trays, a.given_plants,
                COALESCE(s.stickers, 0) stickers, COALESCE(s.printed, 0) printed, COALESCE(s.done, 0) done, COALESCE(s.done_pl, 0) done_pl, COALESCE(s.bonus, 0) bonus
            FROM krf_graft_labour_allocation a
            LEFT JOIN (SELECT labour_allocation_id, COUNT(*) stickers, SUM(print_count > 0) printed, SUM(scanned_at IS NOT NULL) done,
                              SUM(IF(scanned_at IS NOT NULL, plants, 0)) done_pl, SUM(IF(scanned_at IS NOT NULL, is_bonus, 0)) bonus
                       FROM krf_graft_done_tray GROUP BY labour_allocation_id) s ON s.labour_allocation_id = a.id
            WHERE a.projectid = ? AND a.status = 'Active' AND a.alloc_date BETWEEN ? AND ?$w
            ORDER BY a.alloc_date, a.id", $p);
    }

    /** Adds one allocation row to a group row. */
    function gf_report_add(array &$g, array $a): void
    {
        $g['given_trays'] = ($g['given_trays'] ?? 0) + (int) $a['given_trays'];
        $g['given_plants'] = ($g['given_plants'] ?? 0) + (int) $a['given_plants'];
        $g['done'] = ($g['done'] ?? 0) + (int) $a['done'];
        $g['done_pl'] = ($g['done_pl'] ?? 0) + (int) $a['done_pl'];
        $g['pending'] = $g['given_trays'] - $g['done'];
        $g['bonus'] = ($g['bonus'] ?? 0) + (int) $a['bonus'];
        $g['_lab'][$a['labourid']] = true;
        $g['_ord'][$a['stockorder_no']] = true;
        $g['_day'][$a['alloc_date']] = true;
    }

    /** Turns the helper sets (_lab, _ord, _day) into counts and drops them. */
    function gf_report_close(array $rows): array
    {
        foreach ($rows as &$r) {
            foreach (['_lab' => 'labours', '_ord' => 'orders', '_day' => 'days'] as $k => $n) {
                if (isset($r[$k])) {
                    $r[$n] = count($r[$k]);
                    unset($r[$k]);
                }
            }
        }
        unset($r);
        return array_values($rows);
    }

    /**
     * Where every grafted tray (sticker) given in the period is NOW:
     *   not scanned            -> With labour (the labour still has it)
     *   scanned                -> its krf_polyhouse_plant_details row: location, polyhouse, rack / bed, level, status
     * Each row gets 'where' (With labour / In grafting unit / In polyhouse / Dispatch / Removed) and 'now_at' (one text of the place).
     */
    function gf_report_tray_places(mysqli $krf, $hrm, int $projectid, string $from, string $to, int $unit): array
    {
        $p = [$projectid, $from, $to];
        $w = '';
        if ($unit > 0) {
            $w = ' AND a.grafting_unit_id = ?';
            $p[] = $unit;
        }
        $rows = gf_rows($krf, "SELECT dt.barcode, dt.tray_no, dt.plants, dt.print_count, dt.scanned_at, dt.is_bonus, a.alloc_date, a.stockorder_no, a.product_name,
                a.labourid, a.labourname, a.grafting_unit_id, a.grafting_unit_name, a.given_trays,
                pd.polyhouseplantid pid, pd.status pstatus, pd.locationid plocation, pd.polyhouseid ppoly, pd.bedrackname pbed, pd.shelf_level plevel, pd.tedit ptedit,
                pm.polyhousename ppolyname
            FROM krf_graft_done_tray dt
            JOIN krf_graft_labour_allocation a ON a.id = dt.labour_allocation_id
            LEFT JOIN krf_polyhouse_plant_details pd ON pd.polyhouseplantid = dt.polyhouseplantid
            LEFT JOIN krf_polyhouse_master pm ON pm.polyhouseid = pd.polyhouseid
            WHERE a.projectid = ? AND a.status = 'Active' AND a.alloc_date BETWEEN ? AND ?$w
            ORDER BY a.alloc_date DESC, a.id DESC, dt.tray_no
            LIMIT 20000", $p);
        $locs = gf_location_names($hrm, array_column($rows, 'plocation'));
        $gone = ['Removed', 'Tray Dead', 'Remove After Over Age', 'Empty After Grafting', 'Empty After Shifting'];
        $sent = ['Internal Dispatch', 'ReadyToDispatch', 'Final Dispatch', 'Loading', 'Loaded', 'Move for Opensale', 'OpenSale']; // Readytosale / OpenStock: still in the polyhouse
        foreach ($rows as &$r) {
            $r['location'] = $r['polyhouse'] = $r['rack'] = $r['level'] = '';
            if (!$r['scanned_at']) {
                $r['where'] = 'With labour';
                $r['status'] = 'Not finished';
                $r['now_at'] = 'With ' . $r['labourname'];
            } elseif (!$r['pid'] || ($r['ptedit'] !== null && $r['ptedit'] !== '')) {
                $r['where'] = 'Removed';
                $r['status'] = $r['pid'] ? 'Edited / removed' : 'No polyhouse row';
                $r['now_at'] = 'Removed';
            } else {
                $r['location'] = $locs[$r['plocation']] ?? (string) $r['plocation'];
                $r['polyhouse'] = (string) ($r['ppolyname'] ?? $r['ppoly']);
                $r['rack'] = (string) $r['pbed'];
                $r['level'] = (string) $r['plevel'];
                $r['status'] = (string) $r['pstatus'];
                $r['where'] = in_array($r['status'], $gone, true) ? 'Removed'
                    : (in_array($r['status'], $sent, true) ? 'Dispatch'
                    : ((int) $r['ppoly'] === (int) $r['grafting_unit_id'] ? 'In grafting unit' : 'In polyhouse'));
                $r['now_at'] = trim($r['polyhouse'] . ($r['rack'] !== '' ? ' · ' . $r['rack'] : ' · no rack') . ($r['level'] !== '' ? ' level ' . $r['level'] : ''));
            }
        }
        unset($r);
        return $rows;
    }

    /**
     * Tray Tracking page (tray_tracking.php): grafted trays finished by the labours, received (scanned on Tray Receive)
     * and still in their grafting unit (krf_polyhouse_plant_details status Grafted, polyhouse = the grafting unit).
     * Expected dispatch date = the order's date from gf_order_dispatch (same as the D: date on the sticker).
     * Returns places (one row per grafting unit + rack + level + order) and trays (each tray).
     */
    function gf_tray_tracking(mysqli $krf, $hrm, int $projectid, int $unit): array
    {
        $p = [$projectid];
        $w = '';
        if ($unit > 0) {
            $w = ' AND a.grafting_unit_id = ?';
            $p[] = $unit;
        }
        $trays = gf_rows($krf, "SELECT dt.barcode, dt.tray_no, dt.plants, dt.scanned_at, a.alloc_date, a.stockorder_no, a.product_name, a.labourid, a.labourname,
                a.grafting_unit_id, a.grafting_unit_name, a.given_trays, pd.locationid, COALESCE(pd.bedrackname, '') rack, COALESCE(pd.shelf_level, '') level
            FROM krf_graft_done_tray dt
            JOIN krf_graft_labour_allocation a ON a.id = dt.labour_allocation_id
            JOIN krf_polyhouse_plant_details pd ON pd.polyhouseplantid = dt.polyhouseplantid
            WHERE a.projectid = ? AND a.status = 'Active' AND dt.scanned_at IS NOT NULL
              AND pd.status = 'Grafted' AND pd.polyhouseid = a.grafting_unit_id AND (pd.tedit IS NULL OR pd.tedit = '')$w
            ORDER BY a.grafting_unit_name, pd.bedrackname, pd.shelf_level, dt.scanned_at
            LIMIT 20000", $p);
        $locs = gf_location_names($hrm, array_column($trays, 'locationid'));
        $disp = gf_order_dispatch($krf, $projectid, array_column($trays, 'stockorder_no'));
        $rows = [];
        $out = [];
        foreach ($trays as $t) {
            $d = (string) ($disp[$t['stockorder_no']] ?? '');
            $got = substr((string) $t['scanned_at'], 0, 10);
            $k = $t['grafting_unit_id'] . '|' . $t['rack'] . '|' . $t['level'] . '|' . $t['stockorder_no'];
            if (!isset($rows[$k])) {
                $rows[$k] = ['key' => $k, 'grafting_unit_id' => (int) $t['grafting_unit_id'], 'grafting_unit_name' => $t['grafting_unit_name'],
                    'location' => $locs[$t['locationid']] ?? (string) $t['locationid'], 'rack' => $t['rack'], 'level' => (string) $t['level'],
                    'stockorder_no' => $t['stockorder_no'], 'product_name' => $t['product_name'], 'dispatch_date' => $d,
                    'trays' => 0, 'plants' => 0, 'names' => [], 'first' => $got, 'last' => $got];
            }
            $g = &$rows[$k];
            $g['trays']++;
            $g['plants'] += (int) $t['plants'];
            $g['names'][$t['labourname']] = ($g['names'][$t['labourname']] ?? 0) + 1;
            $g['first'] = min($g['first'], $got);
            $g['last'] = max($g['last'], $got);
            unset($g);
            $out[] = ['key' => $k, 'barcode' => $t['barcode'], 'alloc_date' => $t['alloc_date'], 'stockorder_no' => $t['stockorder_no'], 'product_name' => $t['product_name'],
                'labourid' => $t['labourid'], 'labourname' => $t['labourname'], 'tray' => $t['tray_no'] . ' / ' . $t['given_trays'], 'plants' => (int) $t['plants'],
                'scanned_at' => $t['scanned_at'], 'rack' => $t['rack'], 'level' => (string) $t['level'], 'dispatch_date' => $d];
        }
        foreach ($rows as &$r) {   // labours who finished the trays: "NAME 10, NAME 4"
            arsort($r['names']);
            $r['names'] = implode(', ', array_map(function ($n, $c) { return $n . ' ' . $c; }, array_keys($r['names']), $r['names']));
        }
        unset($r);
        return ['places' => array_values($rows), 'trays' => $out];
    }

    function gf_report(mysqli $krf, int $projectid, string $type, string $from, string $to, int $unit, $hrm = null): array
    {

        $T = ['k' => 'given_trays', 't' => 'Trays given', 'f' => 'num'];
        $D = ['k' => 'done', 't' => 'Finished trays', 'f' => 'num'];
        $P = ['k' => 'pending', 't' => 'Pending trays', 'f' => 'num', 'tip' => 'Trays given and not scanned yet'];
        $B = ['k' => 'bonus', 't' => 'Bonus trays', 'f' => 'num'];
        $PL = ['k' => 'done_pl', 't' => 'Plants grafted', 'f' => 'num'];

        if ($type === 'order' || $type === 'demand') {
            $p = [$projectid, $from, $to];
            $w = '';
            if ($unit > 0) {
                $w = ' AND g.grafting_unit_id = ?';
                $p[] = $unit;
            }
            $dem = gf_rows($krf, "SELECT g.id, g.demand_no, g.demand_date, g.grafting_date, g.stockorder_no, g.product_name, g.grafting_unit_name, g.status,
                    g.total_qty, g.root_qty, g.scion_qty,
                    COALESCE(l.sent_root, 0) sent_root, COALESCE(l.sent_scion, 0) sent_scion,
                    COALESCE(rc.rec_root, 0) rec_root, COALESCE(rc.rec_scion, 0) rec_scion
                FROM krf_graft_demand g
                LEFT JOIN (SELECT demand_id, SUM(IF(roottype = 'Root', plants, 0)) sent_root, SUM(IF(roottype = 'Scion', plants, 0)) sent_scion
                           FROM krf_graft_demand_loading WHERE sent_at IS NOT NULL AND (tedit IS NULL OR tedit = '') GROUP BY demand_id) l ON l.demand_id = g.id
                LEFT JOIN (SELECT demand_id, SUM(received_root_plants) rec_root, SUM(received_scion_plants) rec_scion
                           FROM krf_graft_demand_receipt WHERE (tedit IS NULL OR tedit = '') GROUP BY demand_id) rc ON rc.demand_id = g.id
                WHERE g.projectid = ? AND g.demand_date BETWEEN ? AND ?$w
                ORDER BY g.demand_date, g.id", $p);

            if ($type === 'demand') {
                foreach ($dem as &$d) {
                    $d['received'] = ($d['rec_root'] || $d['rec_scion']) ? 'Yes' : (($d['sent_root'] || $d['sent_scion']) ? 'Sent' : 'No');
                }
                unset($d);
                return ['rows' => $dem, 'drill' => 'stockorder_no', 'cols' => [
                    ['k' => 'demand_no', 't' => 'Demand no.', 'f' => 'mono'], ['k' => 'demand_date', 't' => 'Demand date', 'f' => 'date'],
                    ['k' => 'grafting_date', 't' => 'Grafting date', 'f' => 'date'], ['k' => 'stockorder_no', 't' => 'Order no.', 'f' => 'mono'],
                    ['k' => 'product_name', 't' => 'Product', 'f' => 'prod'], ['k' => 'grafting_unit_name', 't' => 'Grafting unit'],
                    ['k' => 'total_qty', 't' => 'Plants to graft', 'f' => 'num'], ['k' => 'root_qty', 't' => 'Root asked', 'f' => 'num'],
                    ['k' => 'scion_qty', 't' => 'Scion asked', 'f' => 'num'], ['k' => 'sent_root', 't' => 'Root sent', 'f' => 'num'],
                    ['k' => 'sent_scion', 't' => 'Scion sent', 'f' => 'num'], ['k' => 'rec_root', 't' => 'Root received', 'f' => 'num'],
                    ['k' => 'rec_scion', 't' => 'Scion received', 'f' => 'num'], ['k' => 'received', 't' => 'Received'], ['k' => 'status', 't' => 'Status'],
                ]];
            }

            // one row per production order; trays of the order = all its labour allocations (any date)
            $rows = [];
            foreach ($dem as $d) {
                $k = $d['stockorder_no'];
                if (!isset($rows[$k])) {
                    $rows[$k] = ['stockorder_no' => $k, 'product_name' => $d['product_name'], 'units' => [], 'demands' => 0, 'first' => $d['demand_date'],
                        'total_qty' => 0, 'root_qty' => 0, 'scion_qty' => 0, 'sent_root' => 0, 'sent_scion' => 0, 'rec_root' => 0, 'rec_scion' => 0];
                }
                $r = &$rows[$k];
                if ($d['status'] !== 'Cancelled') {
                    $r['demands']++;
                    foreach (['total_qty', 'root_qty', 'scion_qty'] as $f) {
                        $r[$f] += (int) $d[$f];
                    }
                }
                foreach (['sent_root', 'sent_scion', 'rec_root', 'rec_scion'] as $f) {
                    $r[$f] += (int) $d[$f];
                }
                $r['units'][$d['grafting_unit_name']] = true;
                unset($r);
            }
            if ($rows) {
                $keys = array_keys($rows);
                $in = implode(',', array_fill(0, count($keys), '?'));
                foreach (gf_rows($krf, "SELECT a.stockorder_no, SUM(a.given_trays) given_trays, SUM(a.given_plants) given_plants,
                        SUM(COALESCE(s.done, 0)) done, SUM(COALESCE(s.done_pl, 0)) done_pl, COUNT(DISTINCT a.labourid) labours
                    FROM krf_graft_labour_allocation a
                    LEFT JOIN (SELECT labour_allocation_id, SUM(scanned_at IS NOT NULL) done, SUM(IF(scanned_at IS NOT NULL, plants, 0)) done_pl
                               FROM krf_graft_done_tray GROUP BY labour_allocation_id) s ON s.labour_allocation_id = a.id
                    WHERE a.projectid = ? AND a.status = 'Active' AND a.stockorder_no IN ($in)
                    GROUP BY a.stockorder_no", array_merge([$projectid], $keys)) as $a) {
                    $rows[$a['stockorder_no']] += ['given_trays' => (int) $a['given_trays'], 'given_plants' => (int) $a['given_plants'],
                        'done' => (int) $a['done'], 'done_pl' => (int) $a['done_pl'], 'labours' => (int) $a['labours']];
                }
                foreach ($rows as &$r) {
                    $r += ['given_trays' => 0, 'given_plants' => 0, 'done' => 0, 'done_pl' => 0, 'labours' => 0];
                    $r['pending'] = $r['given_trays'] - $r['done'];
                    $r['left'] = max(0, min($r['rec_root'], $r['rec_scion']) - $r['given_plants']);
                    $r['units'] = implode(', ', array_keys($r['units']));
                }
                unset($r);
            }
            return ['rows' => array_values($rows), 'drill' => 'stockorder_no', 'cols' => [
                ['k' => 'stockorder_no', 't' => 'Order no.', 'f' => 'mono'], ['k' => 'product_name', 't' => 'Product', 'f' => 'prod'],
                ['k' => 'units', 't' => 'Grafting unit'], ['k' => 'first', 't' => 'First demand', 'f' => 'date'], ['k' => 'demands', 't' => 'Demands', 'f' => 'num'],
                ['k' => 'total_qty', 't' => 'Plants to graft', 'f' => 'num'], ['k' => 'rec_root', 't' => 'Root received', 'f' => 'num'],
                ['k' => 'rec_scion', 't' => 'Scion received', 'f' => 'num'], ['k' => 'left', 't' => 'Plants left to give', 'f' => 'num', 'tip' => 'Smaller of root / scion received, less plants given to labours'],
                ['k' => 'labours', 't' => 'Labours', 'f' => 'num'], $T, ['k' => 'given_plants', 't' => 'Plants given', 'f' => 'num'], $D, $P, $PL,
            ]];
        }

        if ($type === 'rack') {
            $p = [$projectid, $from, $to];
            $w = '';
            if ($unit > 0) {
                $w = ' AND dt.grafting_unit_id = ?';
                $p[] = $unit;
            }
            $rows = gf_rows($krf, "SELECT dt.grafting_unit_name, dt.bedrackname, dt.shelf_level, COUNT(*) done, SUM(dt.plants) done_pl,
                    COUNT(DISTINCT dt.stockorder_no) orders, COUNT(DISTINCT dt.labourid) labours, MIN(dt.scanned_at) first_at, MAX(dt.scanned_at) last_at
                FROM krf_graft_done_tray dt
                JOIN krf_graft_labour_allocation a ON a.id = dt.labour_allocation_id AND a.status = 'Active'
                WHERE dt.projectid = ? AND dt.scanned_at IS NOT NULL AND DATE(dt.scanned_at) BETWEEN ? AND ?$w
                GROUP BY dt.grafting_unit_id, dt.grafting_unit_name, dt.bedrackname, dt.shelf_level
                ORDER BY dt.grafting_unit_name, dt.bedrackname, dt.shelf_level", $p);
            return ['rows' => $rows, 'drill' => 'bedrackname', 'cols' => [
                ['k' => 'grafting_unit_name', 't' => 'Grafting unit'], ['k' => 'bedrackname', 't' => 'Rack'], ['k' => 'shelf_level', 't' => 'Level'],
                ['k' => 'orders', 't' => 'Orders', 'f' => 'num'], ['k' => 'labours', 't' => 'Labours', 'f' => 'num'], $D, $PL,
                ['k' => 'first_at', 't' => 'First scan', 'f' => 'dt'], ['k' => 'last_at', 't' => 'Last scan', 'f' => 'dt'],
            ]];
        }

        if ($type === 'trays') {
            $rows = [];
            foreach (gf_report_tray_places($krf, $hrm, $projectid, $from, $to, $unit) as $t) {
                $rows[] = ['barcode' => $t['barcode'], 'alloc_date' => $t['alloc_date'], 'stockorder_no' => $t['stockorder_no'], 'product_name' => $t['product_name'],
                    'labourid' => $t['labourid'], 'labourname' => $t['labourname'], 'grafting_unit_name' => $t['grafting_unit_name'],
                    'tray' => $t['tray_no'] . ' / ' . $t['given_trays'], 'plants' => $t['plants'], 'printed' => (int) $t['print_count'] > 0 ? 'Yes' : 'No',
                    'state' => $t['scanned_at'] ? 'Finished' : 'Pending', 'scanned_at' => $t['scanned_at'],
                    'bonus' => $t['scanned_at'] && (int) $t['is_bonus'] === 1 ? 'Bonus' : '',
                    'where' => $t['where'], 'location' => $t['location'], 'now_at' => $t['now_at'], 'status' => $t['status']];
            }
            return ['rows' => $rows, 'cols' => [
                ['k' => 'barcode', 't' => 'Tray', 'f' => 'mono'], ['k' => 'alloc_date', 't' => 'Given on', 'f' => 'date'],
                ['k' => 'stockorder_no', 't' => 'Order no.', 'f' => 'mono'], ['k' => 'product_name', 't' => 'Product', 'f' => 'prod'],
                ['k' => 'labourid', 't' => 'Labour ID', 'f' => 'mono'], ['k' => 'labourname', 't' => 'Labour', 'f' => 'b'],
                ['k' => 'grafting_unit_name', 't' => 'Grafting unit'], ['k' => 'tray', 't' => 'Tray no.', 'f' => 'r'], ['k' => 'plants', 't' => 'Plants', 'f' => 'num'],
                ['k' => 'printed', 't' => 'Printed'], ['k' => 'state', 't' => 'Grafting'], ['k' => 'scanned_at', 't' => 'Scanned on', 'f' => 'dt'], ['k' => 'bonus', 't' => 'Bonus'],
                ['k' => 'where', 't' => 'Where', 'f' => 'b'], ['k' => 'location', 't' => 'Location'], ['k' => 'now_at', 't' => 'Now at'], ['k' => 'status', 't' => 'Status'],
            ]];
        }

        $allocs = gf_report_allocs($krf, $projectid, $from, $to, $unit);
        $rows = [];

        if ($type === 'labour') {
            // day target per labour from Set Grafting Target (per location and day); no target = no bonus that day
            $targets = gf_master_targets($krf, $projectid, array_column($allocs, 'locationid'), $from, $to);
            $seen = [];
            foreach ($allocs as $a) {
                $k = $a['labourid'];
                if (!isset($rows[$k])) {
                    $rows[$k] = ['labourid' => $k, 'labourname' => $a['labourname'], '_u' => [], 'target' => 0, 'no_target' => 0];
                }
                gf_report_add($rows[$k], $a);
                $rows[$k]['_u'][$a['grafting_unit_name']] = true;
                $dk = $k . '|' . $a['alloc_date'];
                if (!isset($seen[$dk])) {
                    $seen[$dk] = true;
                    $t = $targets[$a['locationid']][$a['alloc_date']] ?? null;
                    if ($t === null) {
                        $rows[$k]['no_target']++;
                    } else {
                        $rows[$k]['target'] += (int) $t;
                    }
                }
            }
            foreach ($rows as &$r) {
                $r['units'] = implode(', ', array_keys($r['_u']));
                unset($r['_u']);
            }
            unset($r);
            usort($rows, function ($a, $b) { return strcasecmp($a['labourname'], $b['labourname']); });
            return ['rows' => gf_report_close($rows), 'drill' => 'labourid', 'cols' => [
                ['k' => 'labourid', 't' => 'Labour ID', 'f' => 'mono'], ['k' => 'labourname', 't' => 'Labour', 'f' => 'b'], ['k' => 'units', 't' => 'Grafting unit'],
                ['k' => 'days', 't' => 'Days worked', 'f' => 'num'], ['k' => 'orders', 't' => 'Orders', 'f' => 'num'],
                ['k' => 'target', 't' => 'Target trays', 'f' => 'num', 'tip' => 'Sum of the day targets from Set Grafting Target'], $T, $D, $P, $B, $PL,
                ['k' => 'no_target', 't' => 'Days without target', 'f' => 'num', 'tip' => 'No target set: no bonus counted on those days'],
            ]];
        }

        $map = [
            'unit'    => ['grafting_unit_id', ['grafting_unit_name' => 'Grafting unit']],
            'day'     => ['alloc_date', ['alloc_date' => 'Day']],
            'product' => ['product_name', ['product_name' => 'Product']],
        ];
        if (!isset($map[$type])) {
            gf_fail('Please pick a report.');
        }
        [$key, $head] = $map[$type];
        foreach ($allocs as $a) {
            $k = (string) $a[$key];
            if (!isset($rows[$k])) {
                $rows[$k] = [];
                foreach ($head as $f => $t) {
                    $rows[$k][$f] = $a[$f];
                }
            }
            gf_report_add($rows[$k], $a);
        }
        $first = array_key_first($head);
        $cols = [['k' => $first, 't' => $head[$first], 'f' => $type === 'day' ? 'date' : ($type === 'product' ? 'prod' : 'b')]];
        if ($type !== 'day') {
            $cols[] = ['k' => 'days', 't' => 'Days', 'f' => 'num'];
        }
        if ($type !== 'product') {
            $cols[] = ['k' => 'orders', 't' => 'Orders', 'f' => 'num'];
        }
        $cols[] = ['k' => 'labours', 't' => 'Labours', 'f' => 'num'];
        $cols = array_merge($cols, [$T, ['k' => 'given_plants', 't' => 'Plants given', 'f' => 'num'], $D, $P, $B, $PL]);
        if ($type === 'day') {
            krsort($rows);
        } else {
            uasort($rows, function ($a, $b) use ($first) { return strcasecmp((string) $a[$first], (string) $b[$first]); });
        }
        return ['rows' => gf_report_close($rows), 'drill' => $first, 'cols' => $cols];
    }
}
