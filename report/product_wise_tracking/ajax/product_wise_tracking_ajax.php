<?php
/**
 * Product Wise Tracking - JSON actions (read only).
 *   list   : every non-grafted batch with its open stock numbers
 *   batch  : one batch, farmers waiting on it, and where its plants are (bed-wise)
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 3) . '/connection.php';
require_once dirname(__DIR__, 2) . '/functions/stock_functions.php';

function os_json(array $data, int $code = 200): void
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
    os_json(['ok' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
}

/** @var mysqli $krfconn */
/** @var mysqli $hrmconn */
$projectid = (int)($_SESSION['projectid'] ?? 17);
if ($projectid <= 0) $projectid = 17;
$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    if ($action === 'list') {
        $rows = os_compute_batches($krfconn, $projectid);
        os_json(['ok' => true, 'rows' => $rows, 'at' => date('d M Y, h:i A')]);
    }

    if ($action === 'batch') {
        $batch = trim((string)($_POST['batch'] ?? $_GET['batch'] ?? ''));
        if ($batch === '') os_json(['ok' => false, 'message' => 'Batch is missing.'], 400);
        $rows = os_compute_batches($krfconn, $projectid, $batch);
        os_json([
            'ok' => true,
            'batch' => $rows[0] ?? null,
            'farmers' => os_batch_promises($krfconn, $projectid, $batch),
            'beds' => os_batch_beds($krfconn, isset($hrmconn) ? $hrmconn : null, $projectid, $batch),
        ]);
    }

    os_json(['ok' => false, 'message' => 'Unknown action.'], 400);
} catch (Throwable $e) {
    error_log('product_wise_tracking_ajax: ' . $e->getMessage());
    os_json(['ok' => false, 'message' => 'Could not load open stock. Please try again.'], 500);
}
