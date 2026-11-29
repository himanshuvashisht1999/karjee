<?php
/**
 * Bed Data Check - JSON actions (read only).
 *   load  : all four checks for one polyhouse (or all)
 *   codes : tray codes behind one row
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 2) . '/connection.php';
require_once dirname(__DIR__) . '/functions/bed_data_check_functions.php';

function bdc_json(array $data, int $code = 200): void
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
    bdc_json(['ok' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
}

/** @var mysqli $krfconn */
$projectid = (int)($_SESSION['projectid'] ?? 17);
if ($projectid <= 0) $projectid = 17;
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$ph = (int)($_POST['polyhouseid'] ?? 0);
$days = (int)($_POST['days'] ?? 15);
if ($days < 0 || $days > 365) $days = 15;

try {
    if ($action === 'load') {
        $phs = bdc_polyhouses($krfconn, $projectid);
        $names = [];
        foreach ($phs as $id => $p) $names[$id] = $p['name'];
        bdc_json([
            'ok' => true,
            'polyhouses' => $names,
            'old' => bdc_old($krfconn, $projectid, $ph, $days),
            'unverified' => bdc_unverified($krfconn, $projectid, $ph),
            'overfull' => bdc_overfull($krfconn, $projectid, $ph, $phs),
            'other' => bdc_other($krfconn, $projectid, $ph, $phs),
            'days' => $days,
            'at' => date('d M Y, h:i A'),
        ]);
    }

    if ($action === 'codes') {
        $check = (string)($_POST['check'] ?? '');
        $f = json_decode((string)($_POST['filter'] ?? '{}'), true);
        if (!is_array($f) || empty($f['polyhouseid'])) bdc_json(['ok' => false, 'message' => 'Row not found.']);
        bdc_json(['ok' => true, 'codes' => bdc_codes($krfconn, $projectid, $check, $f, $days)]);
    }

    bdc_json(['ok' => false, 'message' => 'Unknown action.'], 400);
} catch (Throwable $e) {
    error_log('bed_data_check: ' . $e->getMessage());
    bdc_json(['ok' => false, 'message' => 'Server error: ' . $e->getMessage()], 500);
}
