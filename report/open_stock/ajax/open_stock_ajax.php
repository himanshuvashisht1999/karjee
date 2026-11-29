<?php
/**
 * Report > Open Stock - JSON (read only).
 *   list : one row per batch with total plants and what farmers still wait for;
 *          the page adds them up per crop and variety.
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
    if ($action === 'list') {
        // Plants still to be sown: only orders whose planned sowing date is in the chosen range;
        // no dates = only plants already sown
        $isDate = function ($v) { return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false; };
        $from = trim((string)($_POST['sow_from'] ?? ''));
        $to = trim((string)($_POST['sow_to'] ?? ''));
        if ($from === '' && $to === '') {
            $sowRange = false;
        } else {
            if ($from !== '' && !$isDate($from)) osr_json(['ok' => false, 'message' => 'Please pick a valid From date.'], 400);
            if ($to !== '' && !$isDate($to)) osr_json(['ok' => false, 'message' => 'Please pick a valid To date.'], 400);
            $sowRange = ['from' => $from !== '' ? $from : '1900-01-01', 'to' => $to !== '' ? $to : '2999-12-31'];
            if ($sowRange['from'] > $sowRange['to']) osr_json(['ok' => false, 'message' => 'From date is after To date.'], 400);
        }
        /** @var mysqli $hrmconn */
        $locPlants = os_batch_location_plants($krfconn, isset($hrmconn) ? $hrmconn : null, $projectid);
        $rows = [];
        foreach (os_compute_batches($krfconn, $projectid, '', $sowRange) as $r) {
            // Per location: live, dead and dispatched plants are shared out by where the batch's trays
            // are / were; farmer orders still waiting are shared out by live plants (an order is for the
            // whole batch, not for one location). The page shows:
            //   Total = live + dead + dispatched, Farmer orders = waiting + dispatched,
            //   Open for sale = Total - Dead - Farmer orders (= live - waiting)
            $so = $r['batch'];
            $grown = (int)$r['live'] - (int)$r['planned'];
            $wLive = $locPlants['live'][$so] ?? [];
            $fallback = $wLive ?: ($locPlants['lost'][$so] ?? []) ?: ($locPlants['disp'][$so] ?? []) ?: ['Location not set' => 1];
            $live = $grown > 0 ? os_share($grown, $wLive ?: $fallback) : [];
            if ((int)$r['planned'] > 0) $live['To sow (not sown yet)'] = (int)$r['planned'];
            $dead = (int)$r['lost'] > 0 ? os_share((int)$r['lost'], ($locPlants['lost'][$so] ?? []) ?: $fallback) : [];
            $disp = (int)$r['dispatched'] > 0 ? os_share((int)$r['dispatched'], ($locPlants['disp'][$so] ?? []) ?: $fallback) : [];
            $wait = [];
            if ((int)$r['need'] > 0) {
                $wait = array_sum($live) > 0 ? os_share((int)$r['need'], $live) : ['Orders not sown yet' => (int)$r['need']];
            }
            $locs = [];
            foreach (array_unique(array_merge(array_keys($live), array_keys($dead), array_keys($disp), array_keys($wait))) as $l) {
                $locs[] = ['loc' => $l, 'live' => $live[$l] ?? 0, 'dead' => $dead[$l] ?? 0, 'disp' => $disp[$l] ?? 0, 'wait' => $wait[$l] ?? 0];
            }
            $rows[] = [
                'batch' => $r['batch'], 'productid' => $r['productid'], 'product' => $r['product'],
                'crop' => $r['crop'], 'variety' => $r['variety'], 'type' => $r['type'],
                'kind' => $r['kind'], 'client' => $r['client'], 'sown_on' => $r['sown_on'], 'sow_plan' => $r['sow_plan'] ?? '',
                'planned' => (int)$r['planned'],                 // not sown yet (due within 30 days)
                'grown' => (int)$r['live'] - (int)$r['planned'], // sown and alive
                'orders' => (int)$r['need'],                     // farmers still waiting
                'locs' => $locs,
            ];
        }
        osr_json(['ok' => true, 'rows' => $rows, 'at' => date('d M Y, h:i A')]);
    }
    osr_json(['ok' => false, 'message' => 'Unknown action.'], 400);
} catch (Throwable $e) {
    error_log('open_stock_ajax: ' . $e->getMessage());
    osr_json(['ok' => false, 'message' => 'Could not load open stock. Please try again.'], 500);
}
