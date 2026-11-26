<?php
/**
 * Germination Check: download the camera-counted trays as a labelled training dataset for Roboflow (YOLO format).
 *
 * Every tray counted with the camera keeps its straightened image (warped_path: one grid cell = one cavity) and the
 * final cavity map after the admin's checks (cell_map, row by row, 1 = germinated). From these two every cavity gets
 * a box and a class, so the dataset needs no drawing by hand:
 *   class 0 = empty, class 1 = germinated; box = the cavity's cell.
 *
 * Zip: data.yaml, README.txt, train/images/*.jpg, train/labels/*.txt  -> upload the zip to a Roboflow
 * Object Detection project ("Upload data"), then "Generate" a version and "Train".
 *
 * GET from / to = check dates (optional). Login required (same check as header.php).
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');
require_once dirname(__DIR__) . '/connection.php';
require_once __DIR__ . '/functions/gc_functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['sessionid']) || $_SESSION['sessionid'] !== session_id()) {
    http_response_code(401);
    exit('Please log in again.');
}

/** @var mysqli $krfconn */
$krf = $krfconn;
$where = ["t.cell_map IS NOT NULL", "t.warped_path IS NOT NULL", "t.cell_rows IS NOT NULL", "s.status <> 'Cancelled'"];
$types = '';
$params = [];
foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
    $d = isset($_GET[$k]) ? (string) $_GET[$k] : '';
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        $where[] = "s.check_date $op ?";
        $params[] = $d;
        $types .= 's';
    }
}
$rows = gc_rows($krf, "SELECT t.entry_id, t.tray_qr, t.cell_rows, t.cell_cols, t.cell_map, t.warped_path, s.session_no, s.stockorder_no, s.product_name
        FROM krf_germination_session_tray t JOIN krf_germination_session s ON s.session_id = t.session_id
        WHERE " . implode(' AND ', $where) . " ORDER BY t.entry_id", $types, $params);

$tmp = tempnam(sys_get_temp_dir(), 'gcx');
$zip = new ZipArchive();
if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
    http_response_code(500);
    exit('The zip file could not be made on the server.');
}
$n = 0;
$cells = 0;
foreach ($rows as $r) {
    $file = __DIR__ . '/' . $r['warped_path'];
    $rr = (int) $r['cell_rows'];
    $cc = (int) $r['cell_cols'];
    $map = (string) $r['cell_map'];
    if (!is_file($file) || $rr < 1 || $cc < 1 || strlen($map) !== $rr * $cc) {
        continue;
    }
    $name = 'tray_' . $r['entry_id'] . '_' . preg_replace('/[^A-Za-z0-9]+/', '', (string) ($r['tray_qr'] ?: 'noqr'));
    $lines = [];
    for ($i = 0; $i < $rr * $cc; $i++) {
        $row = intdiv($i, $cc);
        $col = $i % $cc;
        $lines[] = sprintf('%d %.6f %.6f %.6f %.6f', $map[$i] === '1' ? 1 : 0, ($col + 0.5) / $cc, ($row + 0.5) / $rr, 1 / $cc, 1 / $rr);
    }
    $zip->addFile($file, 'train/images/' . $name . '.jpg');
    $zip->addFromString('train/labels/' . $name . '.txt', implode("\n", $lines) . "\n");
    $n++;
    $cells += $rr * $cc;
}
$zip->addFromString('data.yaml', "train: train/images\nval: train/images\nnc: 2\nnames: ['empty', 'germinated']\n");
$zip->addFromString('README.txt', "Karjee Farms germination training data\n"
    . "Trays: $n, cavities labelled: $cells (made " . date('d-m-Y H:i') . ")\n\n"
    . "Each image is one tray, straightened so every cavity is one cell of the grid.\n"
    . "Each label line is one cavity: class (0 = empty, 1 = germinated), centre x, centre y, width, height (0-1).\n"
    . "The classes come from the admin-checked result of the tray, not from the model.\n\n"
    . "Roboflow: create an Object Detection project, Upload data -> drop this zip (YOLO format is detected),\n"
    . "Generate a version (no resize crop that cuts trays; keep 'Auto-Orient'), Train. Then put the model id and\n"
    . "version in germination_check/config/roboflow.php and set 'enabled' => true.\n");
$zip->close();

if ($n === 0) {
    @unlink($tmp);
    header('Content-Type: text/plain; charset=utf-8');
    exit('No camera-counted trays with a saved straightened photo yet. Count some trays with "Scan tray" first.');
}
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="germination_training_' . date('Ymd_His') . '_' . $n . 'trays.zip"');
header('Content-Length: ' . filesize($tmp));
readfile($tmp);
@unlink($tmp);
