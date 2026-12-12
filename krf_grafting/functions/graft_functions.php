<?php
/**
 * New Grafting module (krf_grafting/): shared helpers.
 *
 * Source of the plan: krf_polyhouse_plant_details
 *   - status 'Polyhouse' or 'Ready for Grafting' (sql 36), tedit empty; only Ready for Grafting plants can be allocated
 *   - dispatchdate_internal = the day the tray goes for grafting
 *   - roottype Root / Scion; trays that are already grafted (source_type 'Graft') are skipped
 *   - plants in a tray = qtypertray - failurecount
 * Only orders whose product is grafted (product_master.IsGrafted = 'Grafted').
 *
 * Demands: krf_graft_demand (one order can have many). Open demands count as used.
 */

if (!function_exists('gf_json')) {

    function gf_json(array $data, int $code = 200)
    {
        if (ob_get_length()) {
            ob_clean();
        }
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data);
        exit;
    }

    function gf_ok($data = [], string $message = '')
    {
        gf_json(['status' => 'success', 'message' => $message, 'data' => $data]);
    }

    function gf_fail(string $message, int $code = 200)
    {
        gf_json(['status' => 'error', 'message' => $message], $code);
    }

    function gf_require_login()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!isset($_SESSION['sessionid']) || $_SESSION['sessionid'] !== session_id()) {
            gf_fail('Your session has expired. Please log in again.', 401);
        }
    }

    function gf_user(): string
    {
        $name = $_SESSION['loginname'] ?? '';
        if ($name === '' && isset($_SESSION['loginid'])) {
            $name = 'ID ' . $_SESSION['loginid'];
        }
        return $name !== '' ? $name : 'SYSTEM';
    }

    function gf_post(string $key, $default = '')
    {
        if (!isset($_POST[$key])) {
            return $default;
        }
        return is_string($_POST[$key]) ? trim($_POST[$key]) : $_POST[$key];
    }

    function gf_h($s): string
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }

    function gf_asset(string $relPath): string
    {
        $full = dirname(__DIR__) . '/' . $relPath;
        return gf_h($relPath . '?v=' . (is_file($full) ? filemtime($full) : time()));
    }

    /** A valid Y-m-d date, or the default. */
    function gf_date($value, string $default): string
    {
        $d = DateTime::createFromFormat('Y-m-d', (string) $value);
        return ($d && $d->format('Y-m-d') === $value) ? $value : $default;
    }

    /** 2026-12-09 -> 09-12-2026 */
    function gf_dmy(string $ymd): string
    {
        $p = explode('-', $ymd);
        return count($p) === 3 ? $p[2] . '-' . $p[1] . '-' . $p[0] : $ymd;
    }

    /** Run a prepared query and return all rows. */
    function gf_rows(mysqli $db, string $sql, array $params = []): array
    {
        $st = $db->prepare($sql);
        if (!$st) {
            throw new RuntimeException('Query error: ' . $db->error);
        }
        if ($params) {
            $st->bind_param(str_repeat('s', count($params)), ...array_map('strval', $params));
        }
        if (!$st->execute()) {
            throw new RuntimeException('Query error: ' . $st->error);
        }
        $res = $st->get_result();
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        $st->close();
        return $rows;
    }

    function gf_exec(mysqli $db, string $sql, array $params = []): mysqli_stmt
    {
        $st = $db->prepare($sql);
        if (!$st) {
            throw new RuntimeException('Query error: ' . $db->error);
        }
        if ($params) {
            $st->bind_param(str_repeat('s', count($params)), ...array_map(function ($v) {
                return $v === null ? null : (string) $v;
            }, $params));
        }
        if (!$st->execute()) {
            throw new RuntimeException('Save error: ' . $st->error);
        }
        return $st;
    }

    /** SQL pieces shared by every tray query (trays still in the polyhouse: Polyhouse or Ready for Grafting, sql 36). Alias d = krf_polyhouse_plant_details. */
    function gf_tray_where(): string
    {
        return "d.status IN ('Polyhouse', 'Ready for Grafting')
            AND (d.tedit IS NULL OR d.tedit = '')
            AND d.roottype IN ('Root','Scion')
            AND COALESCE(d.source_type,'Seed') <> 'Graft'";
    }

    /**
     * "Match date by" on the Grafting Plan (user, 2026-12-07). The days picked are matched to:
     *   root  (default) - the ROOT trays' internal dispatch date; the order's scion still in the polyhouse is used whatever its date
     *   scion           - the SCION trays' date; root of any date
     *   both            - each side by its own date (root and scion both due in the days picked)
     */
    function gf_match($m): string
    {
        return in_array($m, ['root', 'scion', 'both'], true) ? $m : 'root';
    }

    /** Tray date condition for the match (alias d). Bind [$from, $to]. */
    function gf_match_sql(string $m): string
    {
        if ($m === 'both') {
            return 'd.dispatchdate_internal BETWEEN ? AND ?';
        }
        return "(d.roottype <> '" . ($m === 'root' ? 'Root' : 'Scion') . "' OR d.dispatchdate_internal BETWEEN ? AND ?)";
    }

    /** Side whose date is matched ('Root' / 'Scion'), or '' for both. */
    function gf_match_side(string $m): string
    {
        return $m === 'both' ? '' : ($m === 'root' ? 'Root' : 'Scion');
    }

    function gf_plants_sql(): string
    {
        return "GREATEST(COALESCE(CAST(d.qtypertray AS SIGNED),0) - COALESCE(d.failurecount,0), 0)";
    }

    /** Grafted orders only. Alias s = krf_production_stockorder. */
    function gf_grafted_join(): string
    {
        return "JOIN product_master p ON p.productID = s.productid AND p.projectid = s.projectid AND p.IsGrafted = 'Grafted'";
    }


    /**
     * Open demands per order: total / root / scion used.
     * With $from and $to: only demands whose grafting date is in those days.
     * @return array stockorder_no => [total, root, scion, count]
     */
    function gf_demanded(mysqli $krf, array $orders, string $from = '', string $to = ''): array
    {
        $out = [];
        if (!$orders) {
            return $out;
        }
        $in = implode(',', array_fill(0, count($orders), '?'));
        $params = $orders;
        $dates = '';
        if ($from !== '' && $to !== '') {
            $dates = ' AND grafting_date BETWEEN ? AND ?';
            $params[] = $from;
            $params[] = $to;
        }
        // root_open / scion_open = demand still waiting in the polyhouse: demand minus plants already moved
        // for grafting in Grafting Demand Loading (those trays are no longer in the polyhouse count).
        $rows = gf_rows($krf, "SELECT g.stockorder_no, SUM(g.total_qty) t, SUM(g.root_qty) r, SUM(g.scion_qty) s, COUNT(*) n,
                   SUM(GREATEST(g.root_qty - COALESCE(l.root_loaded, 0), 0)) ro, SUM(GREATEST(g.scion_qty - COALESCE(l.scion_loaded, 0), 0)) so
            FROM krf_graft_demand g
            LEFT JOIN (SELECT demand_id, SUM(IF(roottype = 'Root', loaded_plants, 0)) root_loaded, SUM(IF(roottype = 'Scion', loaded_plants, 0)) scion_loaded
                       FROM krf_graft_demand_allocation WHERE status = 'Active' AND loaded_at IS NOT NULL GROUP BY demand_id) l ON l.demand_id = g.id
            WHERE g.status <> 'Cancelled' AND g.stockorder_no IN ($in)" . str_replace('grafting_date', 'g.grafting_date', $dates) . " GROUP BY g.stockorder_no", $params);
        foreach ($rows as $r) {
            $out[$r['stockorder_no']] = ['total' => (int) $r['t'], 'root' => (int) $r['r'], 'scion' => (int) $r['s'], 'count' => (int) $r['n'],
                                         'root_open' => (int) $r['ro'], 'scion_open' => (int) $r['so']];
        }
        return $out;
    }

    /**
     * Grafting plan: grafted orders with Root or Scion trays due for grafting between $from and $to.
     * Only these trays can be demanded; the order's plants due on other days are not used.
     */
    function gf_plan(mysqli $krf, int $projectid, string $from, string $to, string $match = 'root'): array
    {
        $tw = gf_tray_where();
        $pl = gf_plants_sql();
        $match = gf_match($match);
        $key = gf_match_side($match);

        // 1. Orders that have trays due in the window (root / scion match: that side due in the window; the other side any date)
        $only = '';
        $params = [$projectid, $from, $to];
        if ($key !== '') {
            // first the orders whose matched side is due in the days (a sub-query here is very slow on the big table)
            $keyNos = array_column(gf_rows($krf, "SELECT DISTINCT d.stockorder_no FROM krf_polyhouse_plant_details d
                WHERE d.projectid = ? AND $tw AND d.roottype = ? AND d.dispatchdate_internal BETWEEN ? AND ?", [$projectid, $key, $from, $to]), 'stockorder_no');
            if (!$keyNos) {
                return ['orders' => [], 'days' => [], 'units' => gf_grafting_units($krf, $projectid), 'match' => $match];
            }
            $only = ' AND d.stockorder_no IN (' . implode(',', array_fill(0, count($keyNos), '?')) . ')';
            $params = array_merge($params, $keyNos);
        }
        $due = gf_rows($krf, "SELECT d.stockorder_no, d.roottype, d.dispatchdate_internal dt,
                   COUNT(*) trays, SUM($pl) plants, SUM(COALESCE(CAST(d.qtypertray AS SIGNED),0)) sown, SUM(COALESCE(d.failurecount,0)) failed,
                   SUM(d.status = 'Ready for Grafting') ready_trays, SUM(IF(d.status = 'Ready for Grafting', $pl, 0)) ready_plants
            FROM krf_polyhouse_plant_details d
            JOIN krf_production_stockorder s ON s.stockorder_no = d.stockorder_no
            " . gf_grafted_join() . "
            WHERE d.projectid = ? AND $tw AND " . gf_match_sql($match) . $only . "
            GROUP BY d.stockorder_no, d.roottype, d.dispatchdate_internal
            ORDER BY d.dispatchdate_internal", $params);

        if (!$due) {
            return ['orders' => [], 'days' => [], 'units' => gf_grafting_units($krf, $projectid)];
        }
        $orders = [];
        $days = [];
        foreach ($due as $r) {
            $no = $r['stockorder_no'];
            $side = $r['roottype'] === 'Root' ? 'root' : 'scion';
            if (!isset($orders[$no])) {
                $orders[$no] = [
                    'stockorder_no' => $no,
                    'root' => ['trays' => 0, 'plants' => 0, 'sown' => 0, 'failed' => 0, 'ready_trays' => 0, 'ready' => 0, 'dates' => []],
                    'scion' => ['trays' => 0, 'plants' => 0, 'sown' => 0, 'failed' => 0, 'ready_trays' => 0, 'ready' => 0, 'dates' => []],
                    'first_date' => '',
                ];
            }
            $o = &$orders[$no];
            $o[$side]['trays'] += (int) $r['trays'];
            $o[$side]['plants'] += (int) $r['plants'];
            $o[$side]['sown'] += (int) $r['sown'];
            $o[$side]['failed'] += (int) $r['failed'];
            $o[$side]['ready_trays'] += (int) $r['ready_trays'];   // marked Ready for Grafting (sql 36)
            $o[$side]['ready'] += (int) $r['ready_plants'];
            $o[$side]['dates'][$r['dt']] = ($o[$side]['dates'][$r['dt']] ?? 0) + (int) $r['plants'];
            // grafting date = earliest date of the matched side (both: of either side)
            if (($key === '' || $r['roottype'] === $key) && ($o['first_date'] === '' || $r['dt'] < $o['first_date'])) {
                $o['first_date'] = $r['dt'];
            }
            unset($o);

            if ($r['dt'] < $from || $r['dt'] > $to) {
                continue;   // the other side's dates outside the days picked are not plan days
            }
            if (!isset($days[$r['dt']])) {
                $days[$r['dt']] = ['date' => $r['dt'], 'root' => 0, 'scion' => 0, 'orders' => []];
            }
            $days[$r['dt']][$side] += (int) $r['plants'];
            $days[$r['dt']]['orders'][$no] = true;
        }

        $nos = array_keys($orders);
        $in = implode(',', array_fill(0, count($nos), '?'));

        // 2. Order details + client
        $info = gf_rows($krf, "SELECT s.stockorder_no, s.psono, s.clientid, s.productid, s.product_name, s.quantity, s.status,
                   s.expected_delivery_date, IFNULL(s.confirmdeliverydate, s.expected_delivery_date) dispatch_date, cm.client_name
            FROM krf_production_stockorder s
            LEFT JOIN krf_client_master cm ON cm.client_id = s.clientid
            WHERE s.stockorder_no IN ($in)", $nos);
        foreach ($info as $r) {
            $orders[$r['stockorder_no']] += [
                'psono' => $r['psono'], 'clientid' => $r['clientid'], 'client_name' => $r['client_name'] ?: $r['clientid'],
                'productid' => $r['productid'], 'product_name' => $r['product_name'], 'order_qty' => (int) $r['quantity'],
                'order_status' => $r['status'], 'delivery_date' => $r['expected_delivery_date'],
                'dispatch_date' => (string) ($r['dispatch_date'] ?? ''),   // order's dispatch date: confirmed delivery date, else expected
            ];
        }

        // 2b. Plain name for the list: crop without "Grafted-", with root / scion variety (from the sowing seeds)
        $seeds = gf_order_seeds($krf, $nos);
        foreach ($orders as $no => &$o) {
            $o += gf_graft_name($o['product_name'] ?? '', $seeds[$no]['Root'] ?? '', $seeds[$no]['Scion'] ?? '');
        }
        unset($o);

        // 3. Open demands. The order qty counts every demand of the order. Root / scion plants that can
        //    still be demanded come ONLY from this order's trays due in these days, less the demands
        //    with grafting date in these days (plants due on other days are not used).
        $dem = gf_demanded($krf, $nos);
        $demHere = gf_demanded($krf, $nos, $from, $to);
        $zero = ['total' => 0, 'root' => 0, 'scion' => 0, 'count' => 0];
        foreach ($orders as $no => &$o) {
            $d = $dem[$no] ?? $zero;
            $w = $demHere[$no] ?? $zero;
            $o['demanded'] = $d;
            $o['demanded_here'] = $w;
            $o['left_to_demand'] = max(0, ($o['order_qty'] ?? 0) - $d['total']);
            // the side matched to the days uses the demands of these days; the other side (any date) uses every open demand of the order
            $o['root_free'] = max(0, $o['root']['plants'] - (($key === 'Scion' ? $d : $w)['root_open'] ?? 0));
            $o['scion_free'] = max(0, $o['scion']['plants'] - (($key === 'Root' ? $d : $w)['scion_open'] ?? 0));
            ksort($o['root']['dates']);
            ksort($o['scion']['dates']);
        }
        unset($o);

        // 4. Tray size per order and side (plants per tray of the trays due); a demand must be full trays
        $sizes = gf_tray_sizes($krf, $projectid, $nos, $from, $to, $match);
        foreach ($orders as $no => &$o) {
            $o['root_tray'] = $sizes[$no]['Root'] ?? 0;
            $o['scion_tray'] = $sizes[$no]['Scion'] ?? 0;
        }
        unset($o);

        foreach ($days as &$d) {
            $d['orders'] = count($d['orders']);
        }
        unset($d);
        ksort($days);

        $list = array_values($orders);
        usort($list, function ($a, $b) {
            return [$a['first_date'], $a['product_name'] ?? ''] <=> [$b['first_date'], $b['product_name'] ?? ''];
        });
        return ['orders' => $list, 'days' => array_values($days), 'units' => gf_grafting_units($krf, $projectid), 'match' => $match];
    }

    /** Grafting units = active polyhouse master rows with structure type GraftingUnit. */
    function gf_grafting_units(mysqli $krf, int $projectid): array
    {
        return gf_rows($krf, "SELECT polyhouseid, polyhousename FROM krf_polyhouse_master
            WHERE projectid = ? AND structure_type = 'GraftingUnit' AND status = 'Active' AND (tedit IS NULL OR tedit = '')
            ORDER BY polyhousename", [$projectid]);
    }

    /**
     * Plants per tray of each order's Root / Scion trays due in the days picked.
     * If an order has trays of more than one size, the size with most trays is used.
     * @return array stockorder_no => ['Root' => 126, 'Scion' => 209]
     */
    function gf_tray_sizes(mysqli $krf, int $projectid, array $orders, string $from, string $to, string $match = 'both'): array
    {
        $out = [];
        if (!$orders) {
            return $out;
        }
        $tw = gf_tray_where();
        $in = implode(',', array_fill(0, count($orders), '?'));
        $rows = gf_rows($krf, "SELECT d.stockorder_no, d.roottype, CAST(d.qtypertray AS SIGNED) sz, COUNT(*) n
            FROM krf_polyhouse_plant_details d
            WHERE d.projectid = ? AND $tw AND d.stockorder_no IN ($in) AND " . gf_match_sql(gf_match($match)) . "
            GROUP BY d.stockorder_no, d.roottype, sz
            ORDER BY n DESC, sz DESC", array_merge([$projectid], $orders, [$from, $to]));
        foreach ($rows as $r) {
            if ((int) $r['sz'] > 0 && !isset($out[$r['stockorder_no']][$r['roottype']])) {
                $out[$r['stockorder_no']][$r['roottype']] = (int) $r['sz'];
            }
        }
        return $out;
    }

    /**
     * Full-tray check: qty must be whole trays, or exactly all plants still pending
     * (the last tray can hold fewer plants because of germination failure).
     * Returns '' when fine, else the message with the nearest full-tray quantities.
     */
    function gf_full_tray_error(string $side, int $qty, int $size, int $pending): string
    {
        if ($size <= 0 || $qty % $size === 0 || $qty === $pending) {
            return '';
        }
        $low = intdiv($qty, $size) * $size;
        $high = $low + $size;
        $ok = [];
        if ($low > 0) {
            $ok[] = number_format($low) . ' (' . ($low / $size) . ' trays)';
        }
        if ($high <= $pending) {
            $ok[] = number_format($high) . ' (' . ($high / $size) . ' trays)';
        }
        if ($pending > 0 && $pending % $size !== 0) {
            $ok[] = number_format($pending) . ' (all pending)';
        }
        return $side . ' plants (' . number_format($qty) . ') is not full trays of ' . $size . '. Use ' . implode(' or ', $ok) . '.';
    }

    /**
     * Allocation screen: the order's Root / Scion trays still in the polyhouse (Polyhouse or Ready for Grafting), one row per
     * polyhouse + bed + side + plants per tray. Only Ready for Grafting plants can be allocated (user, 2026-12-12, sql 36):
     *   ready_* = trays / plants marked Ready for Grafting; poly_* = trays / plants not marked yet (still Polyhouse);
     *   free = ready plants minus what OTHER demands have allocated from them; mine = what this demand has allocated now.
     * Allocations saved before sql 36 (ready_only = 0) load Polyhouse trays first; only what Polyhouse trays cannot cover
     * is taken off the ready plants.
     */
    function gf_alloc_beds(mysqli $krf, int $projectid, string $no, int $demandId): array
    {
        $tw = gf_tray_where();
        $pl = gf_plants_sql();
        $rows = gf_rows($krf, "SELECT d.roottype, d.polyhouseid, COALESCE(pm.polyhousename, d.polyhouseid) polyhouse,
                   COALESCE(pm.locationid, '') locationid, COALESCE(d.bed_no, '') bed, CAST(d.qtypertray AS SIGNED) tray_size,
                   MIN(d.dispatchdate_internal) due_from, MAX(d.dispatchdate_internal) due_to,
                   COUNT(*) trays, SUM($pl) plants,
                   SUM(d.status = 'Ready for Grafting') ready_trays, SUM(IF(d.status = 'Ready for Grafting', $pl, 0)) ready_plants
            FROM krf_polyhouse_plant_details d
            LEFT JOIN krf_polyhouse_master pm ON pm.polyhouseid = d.polyhouseid
            WHERE d.projectid = ? AND $tw AND d.stockorder_no = ?
            GROUP BY d.roottype, d.polyhouseid, polyhouse, locationid, bed, tray_size
            ORDER BY d.roottype, locationid, polyhouse, due_from, bed", [$projectid, $no]);
        $used = [];
        foreach (gf_rows($krf, "SELECT roottype, polyhouseid, bed_no, tray_size,
                    SUM(IF(demand_id <> ? AND ready_only = 1, alloc_qty, 0)) other_ready, SUM(IF(demand_id <> ? AND ready_only = 0, alloc_qty, 0)) other_old,
                    SUM(IF(demand_id = ?, alloc_qty, 0)) mine
                FROM krf_graft_demand_allocation WHERE stockorder_no = ? AND status = 'Active' AND loaded_at IS NULL
                GROUP BY roottype, polyhouseid, bed_no, tray_size", [$demandId, $demandId, $demandId, $no]) as $u) {
            $used[$u['roottype'] . '|' . $u['polyhouseid'] . '|' . $u['bed_no'] . '|' . (int) $u['tray_size']] = $u;
        }
        foreach ($rows as &$r) {
            $r['key'] = $r['roottype'] . '|' . $r['polyhouseid'] . '|' . $r['bed'] . '|' . (int) $r['tray_size'];
            $u = $used[$r['key']] ?? ['other_ready' => 0, 'other_old' => 0, 'mine' => 0];
            foreach (['tray_size', 'plants', 'trays', 'ready_trays', 'ready_plants'] as $k) {
                $r[$k] = (int) $r[$k];
            }
            $r['poly_trays'] = $r['trays'] - $r['ready_trays'];
            $r['poly_plants'] = max(0, $r['plants'] - $r['ready_plants']);
            $oldOnReady = max(0, (int) $u['other_old'] - $r['poly_plants']);   // old allocations Polyhouse trays cannot cover
            $r['other'] = (int) $u['other_ready'] + $oldOnReady;
            $r['mine'] = (int) $u['mine'];
            $r['free'] = max(0, $r['ready_plants'] - $r['other']);
        }
        unset($r);
        return $rows;
    }

    /** Why the location master could not be read in this request ('' = it was read). Pages show it, so a live problem is visible. */
    function gf_location_error(?string $set = null): string
    {
        static $err = '';
        if ($set !== null) {
            $err = $set;
        }
        return $err;
    }

    /**
     * Rows of the HRM location master (hrm_AttendanceLocationMaster, exact case: live MySQL on Linux is case-sensitive).
     * Two ways, so one broken connection does not break the page:
     *   1. the HRM connection ($hrmconn), like dispatch_internal location_master;
     *   2. the Karjee connection + HRM database name from connection.php ($config['db_hrm']), like
     *      krf-orderandsales/modal/polihouse_modal.php.
     * Throws with both reasons when neither works.
     */
    function gf_locmaster_rows($hrm, string $select, string $where, array $params): array
    {
        $why = [];
        if ($hrm instanceof mysqli) {
            try {
                return gf_rows($hrm, "SELECT $select FROM hrm_AttendanceLocationMaster WHERE $where", $params);
            } catch (Throwable $e) {
                $why[] = 'HRM connection: ' . $e->getMessage();
            }
        } else {
            $why[] = 'no HRM connection';
        }
        $krf = $GLOBALS['krfconn'] ?? null;
        $db = (string) ($GLOBALS['config']['db_hrm'] ?? '');
        if ($krf instanceof mysqli && preg_match('/^[A-Za-z0-9_]+$/', $db)) {
            try {
                return gf_rows($krf, "SELECT $select FROM `$db`.hrm_AttendanceLocationMaster WHERE $where", $params);
            } catch (Throwable $e) {
                $why[] = 'Karjee connection (' . $db . '): ' . $e->getMessage();
            }
        } else {
            $why[] = 'no HRM database name in connection.php';
        }
        throw new RuntimeException(implode(' | ', $why));
    }

    /**
     * Location names from the HRM location master (gf_locmaster_rows: HRM connection, else Karjee connection).
     * Read every time, nothing stored: a location added in HRM shows at once. On failure the id is shown and
     * gf_location_error() says why.
     * @return array locationid => name
     */
    function gf_location_names($hrm, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $ids))));
        if (!$ids) {
            return [];
        }
        $out = [];
        try {
            $in = implode(',', array_fill(0, count($ids), '?'));
            foreach (gf_locmaster_rows($hrm, 'LocationId AS id, LocationName AS name', "LocationId IN ($in)", $ids) as $r) {
                if (trim((string) $r['name']) !== '') {
                    $out[(string) $r['id']] = (string) $r['name'];
                }
            }
        } catch (Throwable $e) {
            gf_location_error($e->getMessage());
        }
        return $out;
    }

    /**
     * Loading: the trays to move for one allocation row (one bed of one demand).
     * Trays of the order in that bed / side / tray size: Ready for Grafting only for allocations saved after sql 36
     * (ready_only = 1); older allocations take Polyhouse trays first, then Ready for Grafting ones. The scanned tray
     * first, then by due date. Count = allocated plants / plants per tray (full trays), or every tray when all were allocated.
     */
    function gf_load_trays(mysqli $krf, array $al, int $firstId = 0, bool $lock = false): array
    {
        $pl = gf_plants_sql();
        $readyOnly = (int) ($al['ready_only'] ?? 0) === 1;
        $trays = gf_rows($krf, "SELECT d.polyhouseplantid, d.barcode, d.status, d.lotno, d.dispatchdate_internal, $pl plants
            FROM krf_polyhouse_plant_details d
            WHERE d.projectid = ? AND " . ($readyOnly ? "d.status = 'Ready for Grafting'" : "d.status IN ('Polyhouse', 'Ready for Grafting')") . "
              AND (d.tedit IS NULL OR d.tedit = '') AND d.roottype IN ('Root','Scion') AND COALESCE(d.source_type,'Seed') <> 'Graft'
              AND d.stockorder_no = ? AND d.roottype = ? AND d.polyhouseid = ?
              AND COALESCE(d.bed_no, '') = ? AND CAST(d.qtypertray AS SIGNED) = ?
            ORDER BY (d.polyhouseplantid = ?) DESC" . ($readyOnly ? '' : ", (d.status = 'Polyhouse') DESC") . ", d.dispatchdate_internal, d.polyhouseplantid" . ($lock ? ' FOR UPDATE' : ''),
            [$al['projectid'], $al['stockorder_no'], $al['roottype'], $al['polyhouseid'], $al['bed_no'], $al['tray_size'], $firstId]);
        $size = (int) $al['tray_size'];
        $qty = (int) $al['alloc_qty'];
        $all = array_sum(array_column($trays, 'plants'));
        $n = ($size > 0 && $qty % $size === 0 && $qty < $all) ? intdiv($qty, $size) : count($trays);
        return array_slice($trays, 0, min($n, count($trays)));
    }

    /** Root / scion seed variety per production order, from its sowing rows (most used seed per side): [order => [Root => .., Scion => ..]]. */
    function gf_order_seeds(mysqli $krf, array $nos): array
    {
        $nos = array_values(array_unique(array_filter(array_map('strval', $nos))));
        if (!$nos) {
            return [];
        }
        $seeds = [];
        foreach (gf_rows($krf, "SELECT s.stockorder_no, s.roottype, COALESCE(NULLIF(m.VarietyofSeed, ''), m.SeedName) seed, COUNT(*) n
            FROM krf_polyhouse_sowingplant_details s
            JOIN seed_master m ON m.SeedID = s.seedid
            WHERE s.stockorder_no IN (" . implode(',', array_fill(0, count($nos), '?')) . ")
            GROUP BY s.stockorder_no, s.roottype, s.seedid
            ORDER BY n DESC", $nos) as $r) {
            $seeds[$r['stockorder_no']][$r['roottype']] = $seeds[$r['stockorder_no']][$r['roottype']] ?? trim((string) $r['seed']);
        }
        return $seeds;
    }

    /**
     * "Grafted-WATERMELON, Candy (SAHARA)" -> crop "WATERMELON", root "SAHARA", scion "Candy",
     * display_name "WATERMELON (Root: SAHARA · Scion: Candy)". Seed names given win over the product name parts.
     */
    function gf_graft_name(string $product, string $root = '', string $scion = ''): array
    {
        $p = trim(preg_replace('/^\s*grafted\s*[-:]?\s*/i', '', $product));
        $pRoot = preg_match('/\(([^)]*)\)\s*$/', $p, $m) ? trim($m[1]) : '';
        $p = trim(preg_replace('/\([^)]*\)\s*$/', '', $p));
        $parts = array_map('trim', explode(',', $p, 2));
        $crop = $parts[0] !== '' ? $parts[0] : $p;
        $root = $root !== '' ? $root : $pRoot;
        $scion = $scion !== '' ? $scion : ($parts[1] ?? '');
        $bits = [];
        if ($root !== '') {
            $bits[] = 'Root: ' . $root;
        }
        if ($scion !== '') {
            $bits[] = 'Scion: ' . $scion;
        }
        return ['crop' => $crop, 'root_name' => $root, 'scion_name' => $scion,
            'display_name' => $crop . ($bits ? ' (' . implode(' · ', $bits) . ')' : '')];
    }

    /** TESTING ONLY: true when the page is opened on this laptop (localhost / 127.0.0.1), never on live or the office server. */
    function gf_is_localhost(): bool
    {
        $h = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        return in_array($h, ['localhost', '127.0.0.1'], true);
    }

    /** TESTING ONLY (user, 2026-12-10): barcode of one tray of an allocated bed still in the polyhouse, to click instead of scanning. */
    function gf_test_tray(mysqli $krf, int $projectid, string $order, string $side, string $polyhouseId, string $bed, int $size): string
    {
        $r = gf_rows($krf, "SELECT barcode FROM krf_polyhouse_plant_details
            WHERE projectid = ? AND stockorder_no = ? AND roottype = ? AND polyhouseid = ? AND COALESCE(bed_no, '') = ?
              AND CAST(qtypertray AS SIGNED) = ? AND status IN ('Ready for Grafting', 'Polyhouse') AND (tedit IS NULL OR tedit = '') AND barcode <> ''
            ORDER BY (status = 'Ready for Grafting') DESC, polyhouseplantid LIMIT 1", [$projectid, $order, $side, $polyhouseId, $bed, $size]);
        return $r ? (string) $r[0]['barcode'] : '';
    }

    /**
     * krf_vehicletrip ids of a demand's active trips (krf_graft_demand_trip: one per location, or one per location + side when
     * root and scion go in separate vehicles). Only the given location when passed; with $side (Root / Scion) only the trip that
     * carries that side (the location's joint trip or its trip for that side).
     */
    function gf_demand_trips(mysqli $krf, int $demandId, ?string $locationId = null, ?string $side = null): array
    {
        $sql = "SELECT vehicle_trip_id FROM krf_graft_demand_trip WHERE demand_id = ? AND status = 'Active' AND vehicle_trip_id IS NOT NULL";
        $p = [$demandId];
        if ($locationId !== null) {
            $sql .= ' AND from_locationid = ?';
            $p[] = $locationId;
        }
        if ($side !== null && $side !== '') {
            $sql .= ' AND (roottype IS NULL OR roottype = ?)';
            $p[] = $side;
        }
        return array_map('intval', array_column(gf_rows($krf, $sql, $p), 'vehicle_trip_id'));
    }

    /** One order: trays due per date / side / plants per tray (in the window) and its demands. */
    function gf_order_detail(mysqli $krf, int $projectid, string $no, string $from, string $to, string $match = 'both'): array
    {
        $tw = gf_tray_where();
        $pl = gf_plants_sql();
        // seed name (root / scion variety) comes from the sowing row: sowingplant_details.seedid -> seed_master
        $rows = gf_rows($krf, "SELECT d.dispatchdate_internal dt, d.roottype, d.qtypertray,
                   COALESCE(MAX(sm.SeedName), '') seed_name, COALESCE(MAX(sm.BrandName), '') seed_brand,
                   COUNT(*) trays, SUM($pl) plants, SUM(d.status = 'Ready for Grafting') ready_trays, SUM(IF(d.status = 'Ready for Grafting', $pl, 0)) ready_plants
            FROM krf_polyhouse_plant_details d
            LEFT JOIN krf_polyhouse_sowingplant_details sw ON sw.sowingplantid = d.sowingplantid
            LEFT JOIN seed_master sm ON sm.SeedID = sw.seedid
            WHERE d.projectid = ? AND $tw AND d.stockorder_no = ? AND " . gf_match_sql(gf_match($match)) . "
            GROUP BY d.dispatchdate_internal, d.roottype, sm.SeedID, d.qtypertray
            ORDER BY d.dispatchdate_internal, d.roottype, seed_name, d.qtypertray", [$projectid, $no, $from, $to]);
        $dem = gf_rows($krf, "SELECT * FROM krf_graft_demand WHERE stockorder_no = ? ORDER BY id DESC", [$no]);
        return ['trays' => $rows, 'demands' => $dem];
    }
    /**
     * Labour allocation: per demand, the plants received from the polyhouse (krf_graft_demand_receipt).
     * Usable = min(root received, scion received): one root + one scion per grafted plant.
     * Allocated = plants given to labours (Active rows, every day; the finished trays once entered, else the trays given),
     * except the rows of $skipDate when given.
     */
    /**
     * Received plants for labour allocation, per production order (all demands and receipts of the order together).
     * usable = smaller of root / scion received; allocated = plants given to labours (finished plants once trays are scanned).
     * Returns [stockorder_no => row].
     */
    function gf_order_key(string $order, $unit = 0): string
    {
        return $order;
    }

    function gf_order_stock(mysqli $krf, int $projectid, array $keys = []): array
    {
        $out = [];
        foreach (gf_rows($krf, "SELECT g.stockorder_no, MIN(g.id) demand_id, GROUP_CONCAT(g.demand_no ORDER BY g.id SEPARATOR ', ') demand_nos, COUNT(*) demands,
                SUM(rc.root_received) root_received, SUM(rc.scion_received) scion_received
            FROM krf_graft_demand g
            JOIN (SELECT demand_id, SUM(received_root_plants) root_received, SUM(received_scion_plants) scion_received
                  FROM krf_graft_demand_receipt GROUP BY demand_id) rc ON rc.demand_id = g.id
            WHERE g.projectid = ? AND g.status <> 'Cancelled'
            GROUP BY g.stockorder_no", [$projectid]) as $r) {
            $k = $r['stockorder_no'];
            if ($keys && !in_array($k, $keys, true)) {
                continue;
            }
            $usable = min((int) $r['root_received'], (int) $r['scion_received']);
            $out[$k] = ['key' => $k, 'stockorder_no' => $k, 'demand_id' => (int) $r['demand_id'], 'demand_nos' => $r['demand_nos'], 'demands' => (int) $r['demands'],
                'root_received' => (int) $r['root_received'], 'scion_received' => (int) $r['scion_received'], 'usable' => $usable, 'allocated' => 0];
        }
        if ($out) {
            // plants given to labours: trays not scanned yet are still with the labour (Remove not scanned on the Stickers page gives them back)
            foreach (gf_rows($krf, "SELECT stockorder_no, SUM(given_plants) plants FROM krf_graft_labour_allocation
                WHERE projectid = ? AND status = 'Active' GROUP BY stockorder_no", [$projectid]) as $r) {
                if (isset($out[$r['stockorder_no']])) {
                    $out[$r['stockorder_no']]['allocated'] = (int) $r['plants'];
                }
            }
        }
        foreach ($out as &$o) {
            $o['free'] = max(0, $o['usable'] - $o['allocated']);
        }
        unset($o);
        return $out;
    }

    /** Grafting units (polyhouse master, structure type GraftingUnit) with their location. */
    function gf_units(mysqli $krf, int $projectid): array
    {
        $out = [];
        foreach (gf_rows($krf, "SELECT polyhouseid, polyhousename, locationid, beddetails FROM krf_polyhouse_master
            WHERE projectid = ? AND structure_type = 'GraftingUnit' AND status = 'Active' AND (tedit IS NULL OR tedit = '')
            ORDER BY polyhousename", [$projectid]) as $r) {
            $out[(int) $r['polyhouseid']] = $r;
        }
        return $out;
    }

    /** Racks / beds and levels of a grafting unit from its polyhouse master bed details: [['bed' => 'Rack-1', 'level' => '1'], ...]. */
    function gf_unit_racks(?string $beddetails): array
    {
        $out = [];
        foreach ((array) json_decode((string) $beddetails, true) as $b) {
            $bed = trim((string) ($b['bedname'] ?? ''));
            if ($bed === '') {
                continue;
            }
            $lv = (string) ($b['layercount'] ?? '');
            $out[$bed . '|' . $lv] = ['bed' => $bed, 'level' => $lv];
        }
        return array_values($out);
    }

    /** One sticker row per tray of an allocation row (makes only the missing ones). Returns how many were made. */
    function gf_make_stickers(mysqli $krf, int $projectid, array $a, string $user): int
    {
        $have = (int) gf_rows($krf, "SELECT COUNT(*) n FROM krf_graft_done_tray WHERE labour_allocation_id = ?", [$a['id']])[0]['n'];
        $made = 0;
        // all tray numbers of this save at once (one check of the plant table instead of one per tray: Save was slow, 2026-12-10)
        $codes = gf_new_barcodes($krf, max(0, (int) $a['given_trays'] - $have));
        for ($no = $have + 1; $no <= (int) $a['given_trays']; $no++) {
            gf_exec($krf, "INSERT INTO krf_graft_done_tray
                    (labour_allocation_id, projectid, work_date, demand_id, demand_no, stockorder_no, grafting_unit_id, grafting_unit_name,
                     labourid, labourname, tray_no, is_bonus, barcode, plants, created_by)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,0,?,?,?)",
                [$a['id'], $projectid, $a['alloc_date'], $a['demand_id'], $a['demand_no'], $a['stockorder_no'], $a['grafting_unit_id'], $a['grafting_unit_name'],
                 $a['labourid'], $a['labourname'], $no, array_shift($codes), (int) $a['plants_per_tray'], $user])->close();
            $made++;
        }
        return $made;
    }

    /** Grafted tray types (tray master, category "Grafted"); all trays when none is marked Grafted. */
    function gf_grafted_trays(mysqli $krf): array
    {
        $sql = "SELECT t.tray_id, t.tray_code, t.tray_name, t.cavity_count, c.category_name
            FROM krf_tray_master t JOIN krf_tray_category c ON c.category_id = t.category_id
            WHERE t.cavity_count > 0 %s ORDER BY t.cavity_count DESC, t.tray_name";
        $rows = gf_rows($krf, sprintf($sql, "AND c.category_name = 'Grafted'"));
        return $rows ?: gf_rows($krf, sprintf($sql, ''));
    }

    /**
     * Active labours of a location from HRM. Grafting-skill labours only, unless $all.
     * Returns [EmployeeID => name].
     */
    function gf_labours($hrm, string $locationid, bool $all = false, array $onlyIds = []): array
    {
        if (!($hrm instanceof mysqli) || $locationid === '') {
            return [];
        }
        $sql = "SELECT EmployeeID, TRIM(CONCAT_WS(' ', NULLIF(FirstName, ''), NULLIF(MiddleName, ''), NULLIF(LastName, ''))) name
            FROM hrm_LabourMaster WHERE Status = 'Active' AND locationid = ?" . ($all ? '' : " AND graftingskill = 'yes'");
        $params = [$locationid];
        if ($onlyIds) {
            $sql .= ' AND EmployeeID IN (' . implode(',', array_fill(0, count($onlyIds), '?')) . ')';
            $params = array_merge($params, array_values($onlyIds));
        }
        $out = [];
        foreach (gf_rows($hrm, $sql . ' ORDER BY FirstName, MiddleName, LastName', $params) as $r) {
            $out[$r['EmployeeID']] = $r['name'] !== '' ? $r['name'] : $r['EmployeeID'];
        }
        return $out;
    }
    /**
     * A new unique grafting tray number: GN + 6 digits from the counter krf_graft_barcode_seq (sql 18).
     * Must run inside the caller's transaction: the counter row stays locked until commit, so two saves at the
     * same time wait for each other and never get the same number. Numbers already used anywhere are skipped.
     */
    function gf_new_barcode(mysqli $krf): string
    {
        $seq = gf_rows($krf, "SELECT last_no FROM krf_graft_barcode_seq WHERE prefix = 'GN' FOR UPDATE");
        if (!$seq) {
            gf_exec($krf, "INSERT IGNORE INTO krf_graft_barcode_seq (prefix, last_no) VALUES ('GN', 0)")->close();
            $seq = gf_rows($krf, "SELECT last_no FROM krf_graft_barcode_seq WHERE prefix = 'GN' FOR UPDATE");
        }
        $n = (int) $seq[0]['last_no'];
        for ($i = 0; $i < 1000; $i++) {
            $n++;
            if ($n > 999999) {
                throw new RuntimeException('Grafting tray numbers GN000001-GN999999 are all used. Please ask the admin to extend the number.');
            }
            $code = 'GN' . str_pad((string) $n, 6, '0', STR_PAD_LEFT);
            $used = gf_rows($krf, "SELECT (SELECT COUNT(*) FROM krf_polyhouse_plant_details WHERE barcode = ?) + (SELECT COUNT(*) FROM krf_graft_done_tray WHERE barcode = ?) n", [$code, $code]);
            if ((int) $used[0]['n'] === 0) {
                gf_exec($krf, "UPDATE krf_graft_barcode_seq SET last_no = ? WHERE prefix = 'GN'", [$n])->close();
                return $code;
            }
        }
        throw new RuntimeException('Could not make a new tray number. Please try again.');
    }

    /**
     * $count new unique grafting tray numbers (GN + 6 digits) in one go. Same rules as gf_new_barcode (locked counter
     * krf_graft_barcode_seq, numbers used in krf_polyhouse_plant_details or krf_graft_done_tray are skipped), but the plant
     * table (240k+ rows, barcode not indexed first) is read ONCE for the whole batch instead of once per tray.
     * Must run inside the caller's transaction.
     */
    function gf_new_barcodes(mysqli $krf, int $count): array
    {
        if ($count <= 0) {
            return [];
        }
        $seq = gf_rows($krf, "SELECT last_no FROM krf_graft_barcode_seq WHERE prefix = 'GN' FOR UPDATE");
        if (!$seq) {
            gf_exec($krf, "INSERT IGNORE INTO krf_graft_barcode_seq (prefix, last_no) VALUES ('GN', 0)")->close();
            $seq = gf_rows($krf, "SELECT last_no FROM krf_graft_barcode_seq WHERE prefix = 'GN' FOR UPDATE");
        }
        $n = (int) $seq[0]['last_no'];
        $out = [];
        for ($round = 0; $round < 20 && count($out) < $count; $round++) {
            $want = ($count - count($out)) + 20;   // a few spare numbers in case some are already used
            $cand = [];
            for ($i = 1; $i <= $want; $i++) {
                if ($n + $i > 999999) {
                    break;
                }
                $cand[] = 'GN' . str_pad((string) ($n + $i), 6, '0', STR_PAD_LEFT);
            }
            if (!$cand) {
                throw new RuntimeException('Grafting tray numbers GN000001-GN999999 are all used. Please ask the admin to extend the number.');
            }
            $in = implode(',', array_fill(0, count($cand), '?'));
            $used = array_flip(array_merge(
                array_column(gf_rows($krf, "SELECT barcode FROM krf_polyhouse_plant_details WHERE barcode IN ($in)", $cand), 'barcode'),
                array_column(gf_rows($krf, "SELECT barcode FROM krf_graft_done_tray WHERE barcode IN ($in)", $cand), 'barcode')));
            foreach ($cand as $code) {
                $n = (int) substr($code, 2);
                if (!isset($used[$code])) {
                    $out[] = $code;
                    if (count($out) === $count) {
                        break;
                    }
                }
            }
        }
        if (count($out) < $count) {
            throw new RuntimeException('Could not make new tray numbers. Please try again.');
        }
        gf_exec($krf, "UPDATE krf_graft_barcode_seq SET last_no = ? WHERE prefix = 'GN'", [$n])->close();
        return $out;
    }

    /**
     * Expected dispatch date per order for the stickers: latest dispatchdate_internal (krf_polyhouse_plant_details)
     * of the order's ROOT trays received at the grafting unit. Returns [stockorder_no => Y-m-d].
     */
    function gf_order_dispatch(mysqli $krf, int $projectid, array $orders): array
    {
        $orders = array_values(array_unique(array_filter(array_map('strval', $orders))));
        if (!$orders) {
            return [];
        }
        $out = [];
        foreach (gf_rows($krf, "SELECT g.stockorder_no, MAX(p.dispatchdate_internal) dt
                FROM krf_graft_demand_loading l
                JOIN krf_graft_demand g ON g.id = l.demand_id
                JOIN krf_polyhouse_plant_details p ON p.polyhouseplantid = l.polyhouseplantid
                WHERE g.projectid = ? AND g.status <> 'Cancelled' AND l.roottype = 'Root' AND l.received_at IS NOT NULL
                  AND g.stockorder_no IN (" . implode(',', array_fill(0, count($orders), '?')) . ")
                GROUP BY g.stockorder_no", array_merge([$projectid], $orders)) as $r) {
            $out[$r['stockorder_no']] = $r['dt'];
        }
        return $out;
    }

    /**
     * TSPL for grafting tray stickers (78.6 x 12 mm, 2 per row, like the old grafting module):
     * QR = barcode, then order no. + barcode + tray no., labour, grafting unit, G: grafting date + D: expected dispatch date.
     */
    /** Sticker labour line: first name + employee ID ("AARTI KRF-783"), user 2026-12-10. */
    function gf_sticker_who(string $name, string $id): string
    {
        $first = preg_split('/\s+/', trim($name))[0] ?? '';
        return trim($first . ' ' . $id);
    }

    function gf_tspl(array $labels): string
    {
        $clean = function ($s, $n) { return substr(str_replace(['"', "\r", "\n"], ['', ' ', ' '], (string) $s), 0, $n); };
        $t = ['SIZE 78.6 mm, 12 mm', 'GAP 3 mm, 0', 'DENSITY 10', 'SPEED 2', 'DIRECTION 1', 'SET TEAR ON', 'REFERENCE 0, 10'];
        foreach (array_values($labels) as $i => $l) {
            $col = $i % 2;
            if ($col === 0) {
                $t[] = 'CLS';
            }
            $x = $col * 304;
            $tx = $x + 112;
            $t[] = 'QRCODE ' . ($x + 30) . ',20,L,3,A,0,M2,"' . $clean($l['barcode'], 20) . '"';
            // line 1: order no. + tray barcode (no tray no. T1/22: user, 2026-12-10). The label is only 12 mm high, so no 5th line; 24 chars fit
            $t[] = 'TEXT ' . $tx . ',20,"1",0,1,1,"' . $clean($l['stockorder_no'] . ' ' . $l['barcode'], 24) . '"';
            // line 2: labour first name + ID, e.g. "AARTI KRF-783"
            $t[] = 'TEXT ' . $tx . ',38,"1",0,1,1,"' . $clean(gf_sticker_who((string) $l['labourname'], (string) ($l['labourid'] ?? '')), 22) . '"';
            $t[] = 'TEXT ' . $tx . ',56,"1",0,1,1,"' . $clean($l['grafting_unit_name'], 22) . '"';
            $t[] = 'TEXT ' . $tx . ',74,"1",0,1,1,"' . $clean('G:' . date('d-m-y', strtotime($l['work_date'])) . ' D:' . (!empty($l['dispatch_date']) ? date('d-m-y', strtotime($l['dispatch_date'])) : '-'), 24) . '"';
            if ($col === 1 || $i === count($labels) - 1) {
                $t[] = 'PRINT 1,1';
            }
        }
        return implode("\n", $t) . "\n";
    }
    /**
     * Day target per labour from the master "Set Grafting Target" (krf_grafting_target_daily.target_traycount),
     * per location and day, like the old grafting module. Returns [locationid][Y-m-d] => trays (latest row wins).
     */
    function gf_master_targets(mysqli $krf, int $projectid, array $locs, string $from, string $to): array
    {
        $locs = array_values(array_unique(array_filter(array_map('strval', $locs))));
        if (!$locs) {
            return [];
        }
        $out = [];
        foreach (gf_rows($krf, "SELECT locationid, target_date, target_traycount FROM krf_grafting_target_daily
                WHERE projectid = ? AND target_date BETWEEN ? AND ? AND (tedit IS NULL OR tedit = '')
                  AND locationid IN (" . implode(',', array_fill(0, count($locs), '?')) . ") ORDER BY id",
                array_merge([(string) $projectid, $from, $to], $locs)) as $r) {
            if ((int) $r['target_traycount'] > 0) {
                $out[$r['locationid']][$r['target_date']] = (int) $r['target_traycount'];
            }
        }
        return $out;
    }

    /**
     * Marks which scanned trays of a labour's day are bonus trays: the trays scanned after the first <target> of the day
     * (in scan order). No target set = no bonus tray. Stickers not scanned are never bonus.
     */
    function gf_mark_bonus(mysqli $krf, int $projectid, string $date, array $labourIds): void
    {
        $labourIds = array_values(array_unique(array_filter(array_map('strval', $labourIds))));
        if (!$labourIds) {
            return;
        }
        $in = implode(',', array_fill(0, count($labourIds), '?'));
        $trays = gf_rows($krf, "SELECT dt.id, dt.is_bonus, dt.scanned_at, a.labourid, a.locationid FROM krf_graft_done_tray dt
            JOIN krf_graft_labour_allocation a ON a.id = dt.labour_allocation_id
            WHERE a.projectid = ? AND a.alloc_date = ? AND a.status = 'Active' AND a.labourid IN ($in)
            ORDER BY a.labourid, dt.scanned_at IS NULL, dt.scanned_at, dt.id", array_merge([$projectid, $date], $labourIds));
        $targets = gf_master_targets($krf, $projectid, array_column($trays, 'locationid'), $date, $date);
        $count = [];
        foreach ($trays as $t) {
            $bonus = 0;
            if ($t['scanned_at']) {
                $count[$t['labourid']] = ($count[$t['labourid']] ?? 0) + 1;
                $target = $targets[$t['locationid']][$date] ?? null;
                $bonus = ($target !== null && $count[$t['labourid']] > $target) ? 1 : 0;
            }
            if ((int) $t['is_bonus'] !== $bonus) {
                gf_exec($krf, "UPDATE krf_graft_done_tray SET is_bonus = ? WHERE id = ?", [$bonus, $t['id']])->close();
            }
        }
    }

}
