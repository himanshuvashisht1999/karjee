<?php
/**
 * Report > Open Stock - JSON (read only). Only polyhouse trays (krf_polyhouse_plant_details) count.
 *
 *   Total plants  = plants in the polyhouse now: plants per tray - failure count, for trays in
 *                   the counted statuses (tedit blank): os_default_tray_statuses(), or what an admin ticks
 *                   on the page (os_pick_tray_statuses, report/functions/stock_functions.php).
 *                   Grafted products: root trays only (scion trays would count each plant twice).
 *   Farmer orders = krf_productionorder_consumed rows still waiting, on batches that have counted trays
 *                   (Karjee's own orders are not there). Skipped: Cancelled rows, and orders whose psono
 *                   is in krf_polyhouse_plant_details.dispd_agst_psono (trays dispatched against it).
 *                   Waiting = consumed_qty - dispatchedqty (user, 2026-11-29).
 *   Open for sale = Total - Farmer orders (worked out on the page).
 *
 *   list : one row per batch + product, with its numbers per farm location + tray type (trays, plants,
 *          orders) and its expected
 *          delivery date (krf_production_stockorder) for the 3-periods-a-month view.
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 3) . '/connection.php';
require_once dirname(__DIR__, 2) . '/functions/stock_functions.php';


function osr_json(array $data, int $code = 200): void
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
    osr_json(['ok' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
}

/** @var mysqli $krfconn */
$projectid = (int)($_SESSION['projectid'] ?? 17);
if ($projectid <= 0) $projectid = 17;
$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    if ($action === 'statuses') {
        // Tray status choices for the admin filter (every status in the table, with trays and plants)
        osr_json(['ok' => true, 'admin' => os_is_status_admin(), 'default' => os_default_tray_statuses(),
                  'options' => os_tray_status_options($krfconn, (int)$projectid)]);
    }
    if ($action === 'list') {
        $pid = (int)$projectid;
        $products = os_products($krfconn);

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

        // 1. Plants per batch + product + location
        // Tray statuses counted: the default, or what an admin ticked on the page (only statuses that exist)
        $statusList = os_pick_tray_statuses($krfconn, $pid, $_POST['statuses'] ?? null);
        $statuses = os_in_list(array_map([$krfconn, 'real_escape_string'], $statusList));
        $net = "GREATEST(CAST(IFNULL(NULLIF(p.qtypertray,''),0) AS SIGNED) - IFNULL(p.failurecount,0), 0)";
        // ...and per tray type (plants per tray), with the number of trays
        $sql = "SELECT p.stockorder_no AS so, p.productid, IFNULL(p.locationid,'') AS loc,
                       CAST(IFNULL(NULLIF(p.qtypertray,''),0) AS SIGNED) AS size,
                       COUNT(*) AS trays, SUM({$net}) AS total
                FROM krf_polyhouse_plant_details p
                WHERE " . os_live_row('p') . " AND p.projectid = '{$pid}'
                  AND p.status IN ({$statuses})
                  AND NOT (p.roottype = 'Scion'
                           AND p.productid IN (SELECT ProductID FROM product_master WHERE IsGrafted = 'Grafted'))
                GROUP BY p.stockorder_no, p.productid, loc, size";
        $res = $krfconn->query($sql);
        if (!$res) throw new RuntimeException($krfconn->error);
        $batches = [];   // so => [productid => ["loc|size" => [loc, size, trays, total]]]
        while ($r = $res->fetch_assoc()) {
            if ((int)$r['total'] <= 0) continue;
            $l = $locName($r['loc']);
            $batches[$r['so']][(string)$r['productid']][$l . '|' . (int)$r['size']] =
                ['loc' => $l, 'size' => (int)$r['size'], 'trays' => (int)$r['trays'], 'total' => (int)$r['total']];
        }

        // 2. Farmer orders per batch + product (only batches that have counted trays)
        $orders = [];   // so => [productid => qty]
        $res = $krfconn->query("SELECT COALESCE(NULLIF(c.allocated_stockorderno,''), c.stockorderno) AS so,
                                       c.product_id,
                                       SUM(GREATEST(ROUND(IFNULL(c.consumed_qty,0)) - IFNULL(c.dispatchedqty,0), 0)) AS qty
                                FROM krf_productionorder_consumed c
                                WHERE " . os_live_row('c') . " AND c.projectid = '{$pid}'
                                  AND LOWER(IFNULL(c.status,'')) <> 'cancelled'
                                  -- trays were dispatched against this order: it is dispatched
                                  AND IFNULL(c.psono,'') NOT IN (SELECT DISTINCT d.dispd_agst_psono FROM krf_polyhouse_plant_details d
                                                      WHERE IFNULL(d.dispd_agst_psono,'') <> '')
                                GROUP BY so, c.product_id");
        if (!$res) throw new RuntimeException($krfconn->error);
        while ($r = $res->fetch_assoc()) {
            $so = (string)$r['so'];
            if (!isset($batches[$so]) || (int)$r['qty'] <= 0) continue;
            $prod = (string)$r['product_id'];
            if (!isset($batches[$so][$prod])) {
                // Order product differs from the trays' product: give it to the batch's biggest product
                $sizes = array_map(function ($l) { return array_sum(array_column($l, 'total')); }, $batches[$so]);
                arsort($sizes);
                $prod = (string)key($sizes);
            }
            $orders[$so][$prod] = ($orders[$so][$prod] ?? 0) + (int)$r['qty'];
        }

        // 3. Expected delivery date per batch (krf_production_stockorder), for the period view
        $dates = [];   // so => Y-m-d
        $res = $krfconn->query("SELECT stockorder_no, MIN(expected_delivery_date) AS d
                                FROM krf_production_stockorder
                                WHERE projectid = '{$pid}' AND expected_delivery_date IS NOT NULL
                                  AND expected_delivery_date > '1000-01-01'
                                GROUP BY stockorder_no");
        if (!$res) throw new RuntimeException($krfconn->error);
        while ($r = $res->fetch_assoc()) {
            if (isset($batches[$r['stockorder_no']])) $dates[(string)$r['stockorder_no']] = substr((string)$r['d'], 0, 10);
        }

        // 4. Rows; an order is for the whole batch, so it is shared over locations (and tray types) by their plants
        $rows = [];
        foreach ($batches as $so => $prods) {
            foreach ($prods as $prod => $locs) {
                $p = $products[$prod] ?? ['name' => 'Product ' . $prod, 'crop' => 'Other', 'variety' => 'Product ' . $prod, 'grafted' => false];
                $ord = (int)($orders[$so][$prod] ?? 0);
                $share = $ord > 0 ? os_share($ord, array_map(function ($l) { return $l['total']; }, $locs)) : [];
                $out = [];
                foreach ($locs as $k => $n) {
                    // one entry per location + tray type; the page adds them up per location
                    $out[] = ['loc' => $n['loc'], 'size' => $n['size'], 'trays' => $n['trays'], 'total' => $n['total'], 'orders' => $share[$k] ?? 0];
                }
                $rows[] = [
                    'batch' => (string)$so, 'productid' => $prod, 'product' => $p['name'],
                    'date' => $dates[$so] ?? '',   // expected delivery date ('' = not set)
                    'crop' => $p['crop'], 'variety' => $p['variety'], 'type' => $p['grafted'] ? 'Grafted' : 'Non-grafted',
                    'locs' => $out,
                ];
            }
        }
        osr_json(['ok' => true, 'rows' => $rows, 'statuses' => $statusList, 'at' => date('d M Y, h:i A')]);
    }
    osr_json(['ok' => false, 'message' => 'Unknown action.'], 400);
} catch (Throwable $e) {
    error_log('open_stock_ajax: ' . $e->getMessage());
    osr_json(['ok' => false, 'message' => 'Could not load open stock. Please try again.'], 500);
}
