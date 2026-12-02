<?php
/**
 * Missing Sticker Reprint - JSON actions.
 *   orders : production orders with polyhouse data where some sowing tray codes are not in the polyhouse
 *   detail : lots + missing codes of one production order (typed order no. or a tray code)
 *   tspl   : re-checks the chosen codes and returns the printer commands (nothing is saved)
 *   log    : saves the codes that were sent to the printer (krf_qr_reprint_log)
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 2) . '/connection.php';
require_once dirname(__DIR__) . '/functions/sticker_reprint_functions.php';

function sr_json(array $data, int $code = 200): void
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
    sr_json(['ok' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
}

/** @var mysqli $krfconn */
$projectid = (int)($_SESSION['projectid'] ?? 17);
if ($projectid <= 0) $projectid = 17;
$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
    if ($action === 'orders') {
        sr_json(['ok' => true, 'orders' => sr_orders($krfconn, $projectid)]);
    }

    if ($action === 'detail') {
        $q = trim((string)($_POST['q'] ?? ''));
        $so = sr_resolve_order($krfconn, $projectid, $q);
        if ($so === '') sr_json(['ok' => false, 'message' => 'No production order or tray code "' . $q . '" found.']);
        $d = sr_order_detail($krfconn, $projectid, $so);
        $d['ok'] = true;
        $d['searched_code'] = ($q !== $so) ? $q : '';
        $d['searched_info'] = $d['searched_code'] !== '' ? sr_code_info($krfconn, $projectid, $q) : null;
        sr_json($d);
    }

    if ($action === 'tspl' || $action === 'log') {
        $so = trim((string)($_POST['so'] ?? ''));
        $barcodes = json_decode((string)($_POST['barcodes'] ?? '[]'), true);
        if ($so === '' || !is_array($barcodes) || !$barcodes) sr_json(['ok' => false, 'message' => 'Select at least one code.']);
        if (count($barcodes) > 200) sr_json(['ok' => false, 'message' => 'Print at most 200 stickers at a time.']);

        [$rows, $bad] = sr_check_codes($krfconn, $projectid, $so, $barcodes);
        if ($bad && $action === 'tspl') {
            sr_json(['ok' => false, 'message' => 'These codes are already in the polyhouse or are not part of ' . $so . ': ' . implode(', ', $bad) . '. Click Refresh and select again.']);
        }

        if ($action === 'tspl') {
            $labels = [];
            foreach ($rows as $r) $labels[] = sr_label($so, $r['lot'], $r['barcode']);
            sr_json(['ok' => true, 'tspl' => sr_tspl($labels), 'count' => count($labels)]);
        }

        // log: the printer accepted the job
        if (!sr_log_table_ready($krfconn)) sr_json(['ok' => false, 'message' => 'Print log table is missing (run sticker_reprint/sql/01_create_reprint_log.sql).']);
        $aside = (int)($_POST['trays_aside'] ?? 0);
        $by = trim((string)($_POST['printed_by'] ?? ''));
        if ($by === '') $by = trim((string)($_SESSION['loginname'] ?? $_SESSION['username'] ?? ''));
        $by = substr($by, 0, 150);
        $stmt = $krfconn->prepare("INSERT INTO krf_qr_reprint_log
            (projectid, stockorder_no, barcode, stage, roottype, sowingbatchno, lotno, trays_aside, printed_by, printed_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        if (!$stmt) throw new RuntimeException('Log insert could not be prepared.');
        $n = 0;
        foreach ($rows as $r) {
            $stage = substr('Not in polyhouse: ' . $r['status'], 0, 45);
            $stmt->bind_param('issssssis', $projectid, $so, $r['barcode'], $stage, $r['lot']['roottype'], $r['lot']['batch'], $r['lot']['lotno'], $aside, $by);
            if ($stmt->execute()) $n++;
        }
        $stmt->close();
        sr_json(['ok' => true, 'logged' => $n]);
    }

    sr_json(['ok' => false, 'message' => 'Unknown action.'], 400);
} catch (Throwable $e) {
    error_log('sticker_reprint: ' . $e->getMessage());
    sr_json(['ok' => false, 'message' => 'Server error: ' . $e->getMessage()], 500);
}
