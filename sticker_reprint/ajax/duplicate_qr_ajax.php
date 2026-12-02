<?php
/**
 * Duplicate Tray QR (page sticker_reprint/duplicate_qr.php, not in the menu).
 *   list : every krf_polyhouse_plant_details row whose tray code (barcode) is used by more than one row.
 * Read only: nothing is changed.
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 2) . '/connection.php';
require_once dirname(__DIR__) . '/functions/sticker_reprint_functions.php';

function dq_json(array $data, int $code = 200): void
{
    while (ob_get_level() > 0) ob_end_clean();
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['sessionid']) || $_SESSION['sessionid'] !== session_id()) {
    dq_json(['ok' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
}

/** @var mysqli $krfconn */
$projectid = (int)($_SESSION['projectid'] ?? 17);
if ($projectid <= 0) $projectid = 17;
$action = $_POST['action'] ?? $_GET['action'] ?? '';

/** Rows of every tray code that is used more than once in polyhouse plant details. */
function dq_list(mysqli $db, int $pid): array
{
    $codes = [];
    foreach (sr_rows($db,
        "SELECT barcode, COUNT(*) AS n FROM krf_polyhouse_plant_details
         WHERE projectid = ? AND IFNULL(barcode,'') <> ''
         GROUP BY barcode HAVING COUNT(*) > 1",
        's', [(string)$pid]) as $r) {
        $codes[(string)$r['barcode']] = (int)$r['n'];
    }
    if (!$codes) return [];

    $rows = [];
    foreach (array_chunk(array_keys($codes), 500) as $chunk) {
        $in = implode(',', array_fill(0, count($chunk), '?'));
        $rows = array_merge($rows, sr_rows($db,
            "SELECT polyhouseplantid AS id, barcode, stockorder_no AS so, productname, variety,
                    bedrackname AS bed, status, planted_date, created_at, created_by, IFNULL(tedit,'') AS tedit
             FROM krf_polyhouse_plant_details
             WHERE projectid = ? AND barcode IN ($in)",
            's' . str_repeat('s', count($chunk)), array_merge([(string)$pid], $chunk)));
    }

    // Group by code: how many rows, and whether all rows are in the same production order.
    $orders = [];
    foreach ($rows as $r) $orders[$r['barcode']][(string)$r['so']] = true;
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['times'] = $codes[$r['barcode']] ?? 0;
        $r['orders'] = count($orders[$r['barcode']]);
    }
    unset($r);
    usort($rows, function ($a, $b) {
        return strnatcmp($a['barcode'], $b['barcode']) ?: ($a['id'] <=> $b['id']);
    });
    return $rows;
}

try {
    if ($action === 'list') {
        dq_json(['ok' => true, 'rows' => dq_list($krfconn, $projectid)]);
    }
    dq_json(['ok' => false, 'message' => 'Unknown action.'], 400);
} catch (Throwable $e) {
    dq_json(['ok' => false, 'message' => $e->getMessage()], 500);
}
