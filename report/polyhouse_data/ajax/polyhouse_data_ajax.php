<?php
/**
 * Report > Polyhouse Data (report/polyhouse_data/) - JSON, read only.
 *
 * Every tray in krf_polyhouse_plant_details (tedit blank), in ANY status, grouped by production order
 * (stockorder_no) and status. The page sums the statuses the user ticks (all by default):
 *   Sown plants          = plants per tray (qtypertray).
 *   Germination failures = failure count marked on the tray (failurecount), never more than the tray holds.
 *   Total plants         = sown plants - germination failures.
 *   Dispatched = trays in status "Final Dispatch".
 *   Pending    = all other ticked statuses (worked out on the page).
 * Plant, expected delivery date and order status come from krf_production_stockorder.
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 3) . '/connection.php';
require_once dirname(__DIR__, 2) . '/functions/stock_functions.php';

function pd_json(array $data, int $code = 200): void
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
    pd_json(['ok' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
}

/** @var mysqli $krfconn */
$action = $_POST['action'] ?? $_GET['action'] ?? '';
const PD_DISPATCHED = 'Final Dispatch';
const PD_NO_STATUS = 'No status';

try {
    if ($action !== 'list') {
        pd_json(['ok' => false, 'message' => 'Unknown action.'], 400);
    }
    $products = os_products($krfconn);

    // 1. Trays and plants per production order + status (+ product, for orders without a product)
    $sown = "GREATEST(CAST(IFNULL(NULLIF(p.qtypertray,''),0) AS SIGNED), 0)";
    $fail = "LEAST(GREATEST(IFNULL(p.failurecount,0), 0), {$sown})";
    $res = $krfconn->query("SELECT TRIM(p.stockorder_no) AS so, IFNULL(p.status,'') AS st, IFNULL(p.productid,'') AS pid,
                                   MAX(p.productname) AS pname, COUNT(*) AS trays,
                                   SUM({$sown}) AS sown, SUM({$fail}) AS fail
                            FROM krf_polyhouse_plant_details p
                            WHERE " . os_live_row('p') . "
                            GROUP BY TRIM(p.stockorder_no), IFNULL(p.status,''), IFNULL(p.productid,'')");
    if (!$res) throw new Exception('Trays: ' . $krfconn->error);
    $orders = [];
    $statuses = [];
    while ($r = $res->fetch_assoc()) {
        $so = (string)$r['so'];
        $st = trim((string)$r['st']) !== '' ? trim((string)$r['st']) : PD_NO_STATUS;
        if (!isset($orders[$so])) $orders[$so] = ['so' => $so, 'st' => [], 'tp' => [], 'tpname' => ''];
        $O = &$orders[$so];
        $sw = (int)$r['sown'];
        $fl = (int)$r['fail'];
        // per status: [trays, total plants (sown - failures), sown plants, germination failures]
        if (!isset($O['st'][$st])) $O['st'][$st] = [0, 0, 0, 0];
        $O['st'][$st][0] += (int)$r['trays'];
        $O['st'][$st][1] += $sw - $fl;
        $O['st'][$st][2] += $sw;
        $O['st'][$st][3] += $fl;
        // the tray product with the most trays, used when the production order has no product
        $O['tp'][$r['pid']] = ($O['tp'][$r['pid']] ?? 0) + (int)$r['trays'];
        if ($O['tpname'] === '') $O['tpname'] = (string)$r['pname'];
        unset($O);
        if (!isset($statuses[$st])) $statuses[$st] = ['name' => $st, 'trays' => 0, 'plants' => 0];
        $statuses[$st]['trays'] += (int)$r['trays'];
        $statuses[$st]['plants'] += $sw - $fl;
    }

    // 2. Production orders
    $info = [];
    $res = $krfconn->query("SELECT TRIM(stockorder_no) AS so, productid, product_name, quantity, expected_delivery_date, status
                            FROM krf_production_stockorder");
    if (!$res) throw new Exception('Production orders: ' . $krfconn->error);
    while ($r = $res->fetch_assoc()) $info[(string)$r['so']] = $r;

    $out = [];
    foreach ($orders as $so => $O) {
        $I = $info[$so] ?? null;
        $pid = trim((string)($I['productid'] ?? ''));
        if ($pid === '' || !isset($products[$pid])) {
            arsort($O['tp']);
            $tpid = (string)array_key_first($O['tp']);
            if ($pid === '' || isset($products[$tpid])) $pid = $tpid;
        }
        $name = trim((string)($I['product_name'] ?? '')) ?: $O['tpname'];
        if (isset($products[$pid])) {
            $P = $products[$pid];
            $crop = $P['crop']; $variety = $P['variety']; $g = $P['grafted']; $name = $P['name'];
        } else {
            $crop = 'Other'; $variety = $name !== '' ? $name : ('Product ' . $pid); $g = (bool)preg_match('/^grafted/i', $name);
        }
        $due = trim((string)($I['expected_delivery_date'] ?? ''));
        $type = preg_match('/^(KFP|RSO|OS)/i', $so, $m) ? strtoupper($m[1]) : 'Other';
        $st = [];
        foreach ($O['st'] as $k => $v) $st[$k] = $v;
        $out[] = [
            'so' => $so !== '' ? $so : '(no production order)', 'type' => $type,
            'crop' => $crop, 'variety' => $variety, 'g' => $g ? 1 : 0, 'name' => $name,
            'qty' => (int)($I['quantity'] ?? 0),
            'due' => ($due === '' || strpos($due, '0000') === 0) ? '' : substr($due, 0, 10),
            'ost' => trim((string)($I['status'] ?? '')),
            'st' => $st,
        ];
    }
    usort($out, fn($a, $b) => strnatcasecmp($a['so'], $b['so']));
    $statuses = array_values($statuses);
    usort($statuses, fn($a, $b) => $b['plants'] <=> $a['plants']);

    pd_json(['ok' => true, 'dispatched' => PD_DISPATCHED, 'statuses' => $statuses, 'orders' => $out, 'today' => date('Y-m-d')]);
} catch (Throwable $e) {
    pd_json(['ok' => false, 'message' => 'Could not load the report: ' . $e->getMessage()], 500);
}
