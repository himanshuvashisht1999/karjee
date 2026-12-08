<?php
/**
 * Report > Excel Order Check (report/excel_order_check/) - JSON.
 *   list   = Excel order lines booked in the date range, each checked against the software orders (read only)
 *   import = upload a new client Excel (.xlsx): its order lines replace the last upload's
 * Rules: functions/excel_order_check_functions.php
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 3) . '/connection.php';
require_once dirname(__DIR__, 2) . '/functions/stock_functions.php';
require_once dirname(__DIR__, 2) . '/sales_orders/functions/sales_orders_functions.php';
require_once dirname(__DIR__) . '/functions/excel_order_check_functions.php';

function eoc_json(array $data, int $code = 200): void
{
    if (ob_get_length()) ob_clean();
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['sessionid']) || $_SESSION['sessionid'] !== session_id()) {
    eoc_json(['ok' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
}

/** @var mysqli $krfconn */
$action = $_POST['action'] ?? $_GET['action'] ?? '';

/** Import details for the page. */
function eoc_import_info(array $i): ?array
{
    if (!$i) return null;
    return ['id' => (int)$i['id'], 'file' => $i['file_name'], 'sheets' => $i['sheets'], 'rows' => (int)$i['total_rows'],
            'first' => (string)$i['first_date'], 'last' => (string)$i['last_date'], 'by' => $i['imported_by'], 'at' => $i['imported_at']];
}

try {
    if ($action === 'import') {
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) eoc_json(['ok' => false, 'message' => 'Please choose the Excel file.'], 400);
        if ($f['error'] !== UPLOAD_ERR_OK) eoc_json(['ok' => false, 'message' => 'The file could not be uploaded (error ' . (int)$f['error'] . '). It may be too big.'], 400);
        $name = basename((string)$f['name']);
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'xlsx') eoc_json(['ok' => false, 'message' => 'Please choose an Excel .xlsx file (in Excel: Save As > Excel Workbook).'], 400);
        @set_time_limit(300);
        $user = trim((string)($_SESSION['loginname'] ?? '')) ?: trim((string)($_POST['by'] ?? ''));
        $i = eoc_import($krfconn, $f['tmp_name'], $name, $user !== '' ? $user : 'User');
        eoc_json(['ok' => true, 'import' => eoc_import_info($i)]);
    }

    if ($action !== 'list') {
        eoc_json(['ok' => false, 'message' => 'Unknown action.'], 400);
    }

    $range = eoc_pick_range($_POST['from'] ?? null, $_POST['to'] ?? null);
    $imp = eoc_latest_import($krfconn);
    $base = ['ok' => true, 'today' => date('Y-m-d'), 'start' => EOC_START, 'from' => $range['from'], 'to' => $range['to'],
             'import' => eoc_import_info($imp), 'noDate' => 0, 'rows' => [], 'sheets' => []];
    if (!$imp) eoc_json($base);

    $xl = eoc_excel_rows($krfconn, (int)$imp['id'], $range['from'], $range['to']);
    $base['noDate'] = eoc_count_no_date($krfconn, (int)$imp['id']);
    if (!$xl) eoc_json($base);

    // software orders booked from 15 days before the first Excel date (same farmer may be booked a little earlier)
    $first = $xl[0]['booking_date'];
    $orders = sor_load_orders($krfconn, ['from' => date('Y-m-d', strtotime($first . ' -15 days')), 'to' => '']);
    $res = eoc_match($xl, $orders, eoc_client_phones($krfconn, array_column($orders, 'cid')));

    $rows = []; $sheets = [];   // sheet names are sent once, each row has the number of its sheet
    foreach ($xl as $i => $x) {
        if (!isset($sheets[$x['sheet_name']])) $sheets[$x['sheet_name']] = count($sheets);
        $r = $res[$i];
        $place = implode(', ', array_filter([$x['village'], $x['district']], fn($v) => $v !== ''));
        $rows[] = [
            'id' => (int)$x['id'], 'sh' => $sheets[$x['sheet_name']], 'rn' => (int)$x['sheet_row'], 'bill' => $x['bill_no'],
            'date' => $x['booking_date'], 'farmer' => $x['farmer_name'], 'place' => $place,
            'ph' => $x['phone'], 'ph2' => $x['phone2'], 'crop' => $x['crop'], 'variety' => $x['variety'], 'g' => (int)$x['grafted'],
            'q' => (int)$x['qty'], 'amt' => $x['amount'] === null ? null : (float)$x['amount'], 'due' => (string)$x['delivery_date'],
            'del' => $x['delivery_ok'], 'sow' => $x['sowing_ok'], 'swu' => preg_replace('/ 00:00:00$/', '', $x['software_update']),
            'res' => $r['res'], 'iss' => $r['iss'], 'sw' => $r['sw'],
            'note' => implode('. ', $r['note']), 'dup' => $r['dup'],
        ];
    }
    $base['rows'] = $rows;
    $base['sheets'] = array_keys($sheets);
    eoc_json($base);
} catch (Throwable $e) {
    eoc_json(['ok' => false, 'message' => ($action === 'import' ? 'Could not import the Excel: ' : 'Could not load the report: ') . $e->getMessage()], 500);
}
