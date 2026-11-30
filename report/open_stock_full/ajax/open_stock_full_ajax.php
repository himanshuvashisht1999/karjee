<?php
/**
 * Report > Open Stock (Full) - JSON (read only). A batch from production order to polyhouse.
 * Each plant is counted once, at the stage it is in now:
 *
 *   Not sown    = confirmed production order (krf_production_stockorder) whose sowing has not started:
 *                 planned plants = sowing schedule qty, else order qty + 30%. No date limit.
 *   Sowing      = sowing trays (krf_polyhouse_sowingplant_details) status 'Sowing' / SowingInProcess: cavities.
 *   Germination = sowing trays in germination ('Sowing' / GerminationInProcess, 'Tray Received At Germination',
 *                 'Tray Allocated To Polyhouse' - not yet in the polyhouse table): cavities x latest germination %.
 *   Polyhouse   = krf_polyhouse_plant_details, same rule as Report > Open Stock: plants per tray - failure count,
 *                 the counted statuses (default, or what an admin ticks on the page), tedit blank.
 *   Grafted products: root side only everywhere (scion would count each plant twice); graft trays are root too.
 *
 *   Farmer orders = krf_productionorder_consumed: consumed_qty - dispatchedqty, not Cancelled, not an order
 *                   whose psono has trays dispatched against it (dispd_agst_psono); batches with plants only.
 *   Open for sale = Total plants - Farmer orders (on the page).
 *
 *   list : one row per batch + product: entries per location + stage + tray type (trays, plants, farmer
 *          orders) and the expected delivery date. The page shows free stock only (plants - farmer orders).
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 3) . '/connection.php';
require_once dirname(__DIR__, 2) . '/functions/stock_functions.php';

/** Extra planned on a production order when there is no sowing schedule. */
const OSF_EXTRA = 1.3;

function osf_json(array $data, int $code = 200): void
{
    if (ob_get_length()) ob_clean();
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['sessionid']) || $_SESSION['sessionid'] !== session_id()) {
    osf_json(['ok' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
}

/** @var mysqli $krfconn */
$projectid = (int)($_SESSION['projectid'] ?? 17);
if ($projectid <= 0) $projectid = 17;
$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    if ($action === 'statuses') {
        // Tray status choices for the admin filter (every status in the table, with trays and plants)
        osf_json(['ok' => true, 'admin' => os_is_status_admin(), 'default' => os_default_tray_statuses(),
                  'options' => os_tray_status_options($krfconn, (int)$projectid)]);
    }
    if ($action === 'list') {
        $pid = (int)$projectid;
        $products = os_products($krfconn);
        $isGrafted = function ($prod) use ($products) { return !empty($products[(string)$prod]['grafted']); };
        $isScion = function ($roottype) { return strcasecmp(trim((string)$roottype), 'Scion') === 0; };

        // Farm location names
        $locNames = [];
        /** @var mysqli $hrmconn */
        if (isset($hrmconn) && $hrmconn instanceof mysqli) {
            $res = $hrmconn->query("SELECT LocationId, LocationName FROM hrm_AttendanceLocationMaster");
            while ($res && $r = $res->fetch_assoc()) $locNames[(string)$r['LocationId']] = $r['LocationName'];
        }
        $locName = function ($id) use ($locNames) {
            $id = (string)$id;
            return $id === '' ? 'Location not set' : ($locNames[$id] ?? $id);
        };


        // so => prod => "loc|stage|size" => [loc, stage, size, trays, total]   (stage: plan, sowing, germ, poly)
        $plants = [];
        $add = function ($so, $prod, $loc, $stage, $size, $trays, $n) use (&$plants) {
            $n = (int)$n;
            if ($n <= 0 || $so === '') return;
            $k = $loc . '|' . $stage . '|' . (int)$size;
            $e = &$plants[$so][(string)$prod][$k];
            if (!$e) $e = ['loc' => $loc, 'stage' => $stage, 'size' => (int)$size, 'trays' => 0, 'total' => 0];
            $e['trays'] += (int)$trays;
            $e['total'] += $n;
        };
        $started = [];   // so => true once sowing started (counted side) or polyhouse / graft trays exist

        // 1. Sowing and germination trays (tray type = cavities per tray)
        $germPct = os_germination_pct($krfconn, $pid);
        $isSow = "s.status = 'Sowing' AND s.workingstatus = 'SowingInProcess'";
        $isGerm = "(s.status = 'Sowing' AND IFNULL(s.workingstatus,'') <> 'SowingInProcess')
                   OR s.status IN ('Tray Received At Germination','Tray Allocated To Polyhouse')";
        $res = $krfconn->query("SELECT s.stockorder_no AS so, s.productid, IFNULL(s.roottype,'') AS roottype,
                       IFNULL(NULLIF(s.locationid,''), IFNULL(s.sowinglocationid,'')) AS loc,
                       CAST(IFNULL(s.traycavity,0) AS SIGNED) AS size,
                       SUM(CASE WHEN IFNULL(s.status,'') NOT IN ('UnConfirmSowing','') THEN 1 ELSE 0 END) AS rows_sown,
                       SUM(CASE WHEN {$isSow} THEN 1 ELSE 0 END) AS sow_trays,
                       SUM(CASE WHEN {$isSow} THEN s.traycavity ELSE 0 END) AS sowing,
                       SUM(CASE WHEN {$isGerm} THEN 1 ELSE 0 END) AS germ_trays,
                       SUM(CASE WHEN {$isGerm} THEN s.traycavity ELSE 0 END) AS germ
                FROM krf_polyhouse_sowingplant_details s
                WHERE " . os_live_row('s') . " AND s.projectid = '{$pid}'
                  AND IFNULL(s.stockorder_no,'') <> ''
                GROUP BY s.stockorder_no, s.productid, s.roottype, loc, size");
        if (!$res) throw new RuntimeException($krfconn->error);
        while ($r = $res->fetch_assoc()) {
            $so = (string)$r['so'];
            if ($isGrafted($r['productid']) && $isScion($r['roottype'])) continue;   // grafted: root side only
            if ((int)$r['rows_sown'] > 0) $started[$so] = true;
            $loc = $locName($r['loc']);
            $add($so, $r['productid'], $loc, 'sowing', $r['size'], $r['sow_trays'], $r['sowing']);
            $germ = (int)$r['germ'];
            $pct = $germPct[$so . '|' . $r['roottype']] ?? ($germPct[$so] ?? null);
            if ($germ > 0 && $pct !== null) $germ = (int)round($germ * $pct / 100);
            $add($so, $r['productid'], $loc, 'germ', $r['size'], $r['germ_trays'], $germ);
        }

        // 2. Polyhouse trays (same rule as Report > Open Stock; tray type = plants per tray)
        // Tray statuses counted: the default, or what an admin ticked on the page (only statuses that exist)
        $statusList = os_pick_tray_statuses($krfconn, $pid, $_POST['statuses'] ?? null);
        $statuses = os_in_list(array_map([$krfconn, 'real_escape_string'], $statusList));
        $net = "GREATEST(CAST(IFNULL(NULLIF(p.qtypertray,''),0) AS SIGNED) - IFNULL(p.failurecount,0), 0)";
        $counted = "p.status IN ({$statuses})
                    AND NOT (p.roottype = 'Scion' AND p.productid IN (SELECT ProductID FROM product_master WHERE IsGrafted = 'Grafted'))";
        $res = $krfconn->query("SELECT p.stockorder_no AS so, p.productid, IFNULL(p.locationid,'') AS loc,
                       CAST(IFNULL(NULLIF(p.qtypertray,''),0) AS SIGNED) AS size,
                       SUM(CASE WHEN {$counted} THEN 1 ELSE 0 END) AS trays,
                       SUM(CASE WHEN {$counted} THEN {$net} ELSE 0 END) AS poly
                FROM krf_polyhouse_plant_details p
                WHERE " . os_live_row('p') . " AND p.projectid = '{$pid}' AND IFNULL(p.stockorder_no,'') <> ''
                GROUP BY p.stockorder_no, p.productid, loc, size");
        if (!$res) throw new RuntimeException($krfconn->error);
        while ($r = $res->fetch_assoc()) {
            $so = (string)$r['so'];
            $started[$so] = true;   // the batch reached the polyhouse: nothing left to sow
            $add($so, $r['productid'], $locName($r['loc']), 'poly', $r['size'], $r['trays'], $r['poly']);
        }

        // 3. Confirmed production orders: expected delivery date, and the plan if sowing has not started (no trays yet)
        $plan = [];   // so => schedule qty (root side for grafted)
        $res = $krfconn->query("SELECT stockorder_no, IFNULL(roottype,'') AS roottype, MAX(sowingqty) AS qty
                                FROM krf_polyhouse_sowingschedule
                                WHERE " . os_live_row('krf_polyhouse_sowingschedule') . " AND projectid = '{$pid}'
                                GROUP BY stockorder_no, roottype");
        if (!$res) throw new RuntimeException($krfconn->error);
        while ($r = $res->fetch_assoc()) {
            if ($isScion($r['roottype']) || (int)$r['qty'] <= 0) continue;
            $so = (string)$r['stockorder_no'];
            $plan[$so] = max($plan[$so] ?? 0, (int)$r['qty']);
        }
        $dates = [];
        $res = $krfconn->query("SELECT stockorder_no AS so, productid, quantity, status, expected_delivery_date AS d,
                                       IFNULL(sowinglocationid,'') AS loc
                                FROM krf_production_stockorder
                                WHERE " . os_live_row('krf_production_stockorder') . " AND projectid = '{$pid}'
                                  AND IFNULL(stockorder_no,'') <> ''");
        if (!$res) throw new RuntimeException($krfconn->error);
        while ($r = $res->fetch_assoc()) {
            $so = (string)$r['so'];
            $d = substr((string)$r['d'], 0, 10);
            if ($d > '1000-01-01') $dates[$so] = $d;
            if ($r['status'] !== 'Confirmed' || !empty($started[$so])) continue;
            $qty = $plan[$so] ?? (int)round((int)$r['quantity'] * OSF_EXTRA);
            $add($so, $r['productid'], $locName($r['loc']), 'plan', 0, 0, $qty);
        }

        // 4. Farmer orders still waiting, on batches that have plants
        $orders = [];
        $res = $krfconn->query("SELECT COALESCE(NULLIF(c.allocated_stockorderno,''), c.stockorderno) AS so, c.product_id,
                                       SUM(GREATEST(ROUND(IFNULL(c.consumed_qty,0)) - IFNULL(c.dispatchedqty,0), 0)) AS qty
                                FROM krf_productionorder_consumed c
                                WHERE " . os_live_row('c') . " AND c.projectid = '{$pid}'
                                  AND LOWER(IFNULL(c.status,'')) <> 'cancelled'
                                  AND IFNULL(c.psono,'') NOT IN (SELECT DISTINCT d.dispd_agst_psono FROM krf_polyhouse_plant_details d
                                                                 WHERE IFNULL(d.dispd_agst_psono,'') <> '')
                                GROUP BY so, c.product_id");
        if (!$res) throw new RuntimeException($krfconn->error);
        $sizeOf = function ($entries) { return array_sum(array_column($entries, 'total')); };
        while ($r = $res->fetch_assoc()) {
            $so = (string)$r['so'];
            if ((int)$r['qty'] <= 0 || empty($plants[$so])) continue;
            $prod = (string)$r['product_id'];
            if (!isset($plants[$so][$prod])) {
                // Order product differs from the batch's product: give it to the batch's biggest product
                $sizes = array_map($sizeOf, $plants[$so]);
                arsort($sizes);
                $prod = (string)key($sizes);
            }
            $orders[$so][$prod] = ($orders[$so][$prod] ?? 0) + (int)$r['qty'];
        }

        // 5. Rows; an order is for the whole batch, so it is shared over its entries (location, stage, tray type) by plants
        $rows = [];
        foreach ($plants as $so => $prods) {
            foreach ($prods as $prod => $entries) {
                $p = $products[$prod] ?? ['name' => 'Product ' . $prod, 'crop' => 'Other', 'variety' => 'Product ' . $prod, 'grafted' => false];
                $weights = array_map(function ($e) { return $e['total']; }, $entries);
                if (array_sum($weights) <= 0) continue;
                $ord = (int)($orders[$so][$prod] ?? 0);
                $share = $ord > 0 ? os_share($ord, $weights) : [];
                $out = [];
                foreach ($entries as $k => $e) {
                    $e['orders'] = $share[$k] ?? 0;
                    $out[] = $e;
                }
                $rows[] = [
                    'batch' => (string)$so, 'productid' => (string)$prod, 'product' => $p['name'],
                    'crop' => $p['crop'], 'variety' => $p['variety'], 'type' => $p['grafted'] ? 'Grafted' : 'Non-grafted',
                    'date' => $dates[$so] ?? '',
                    'locs' => $out,
                ];
            }
        }
        osf_json(['ok' => true, 'rows' => $rows, 'statuses' => $statusList, 'at' => date('d M Y, h:i A')]);
    }
    osf_json(['ok' => false, 'message' => 'Unknown action.'], 400);
} catch (Throwable $e) {
    error_log('open_stock_full_ajax: ' . $e->getMessage());
    osf_json(['ok' => false, 'message' => 'Could not load open stock. Please try again.'], 500);
}
