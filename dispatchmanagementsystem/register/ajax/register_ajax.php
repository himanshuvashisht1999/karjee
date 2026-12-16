<?php
/**
 * Dispatch Management > Dispatch Register (dispatchmanagementsystem/register/) - JSON, read only.
 * Rules are at the top of functions/register_functions.php.
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 3) . '/connection.php';
require_once dirname(__DIR__, 3) . '/report/functions/stock_functions.php';
require_once dirname(__DIR__) . '/functions/register_functions.php';

function dreg_json(array $data, int $code = 200): void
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
    dreg_json(['ok' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
}

/** @var mysqli $krfconn */
$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    if ($action !== 'list') {
        dreg_json(['ok' => false, 'message' => 'Unknown action.'], 400);
    }
    $data = dreg_load($krfconn);
    dreg_json(['ok' => true, 'lines' => $data['lines'], 'from' => $data['from'], 'today' => date('Y-m-d'), 'at' => date('H:i')]);
} catch (Throwable $e) {
    dreg_json(['ok' => false, 'message' => 'Could not load the register: ' . $e->getMessage()], 500);
}
