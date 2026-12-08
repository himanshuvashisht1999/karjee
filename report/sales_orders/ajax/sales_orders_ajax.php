<?php
/**
 * Report > Sales Orders (report/sales_orders/) - JSON, read only.
 * One row per plant of every booked order, all statuses. The rules are on sor_load_orders()
 * in functions/sales_orders_functions.php.
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 3) . '/connection.php';
require_once dirname(__DIR__, 2) . '/functions/stock_functions.php';
require_once dirname(__DIR__) . '/functions/sales_orders_functions.php';

function sor_json(array $data, int $code = 200): void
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
    sor_json(['ok' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
}

/** @var mysqli $krfconn */
$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    if ($action !== 'list') {
        sor_json(['ok' => false, 'message' => 'Unknown action.'], 400);
    }

    $range = sor_pick_range($_POST['from'] ?? null, $_POST['to'] ?? null);
    $out = sor_load_orders($krfconn, $range);

    sor_json(['ok' => true, 'orders' => $out, 'today' => date('Y-m-d'),
              'from' => $range['from'], 'to' => $range['to'], 'def' => sor_default_range()]);
} catch (Throwable $e) {
    sor_json(['ok' => false, 'message' => 'Could not load the report: ' . $e->getMessage()], 500);
}
