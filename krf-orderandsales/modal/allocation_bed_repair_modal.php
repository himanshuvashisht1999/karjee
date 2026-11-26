<?php
/**
 * Allocation Bed Repair - server side for krf-orderandsales/allocation_bed_repair.php
 *
 * Finds order lines (psono + product) whose krf_readystock_allocation rows are wrong because older
 * code wrote the order total into every batch row / never updated allocatedbed / left duplicate rows,
 * and fixes them one order line at a time. Every fix is logged in krf_readystock_allocation_repair_log
 * with the old values, so it can be undone.
 *
 * Actions (POST): list, preview, fix, history, undo
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

require_once dirname(__DIR__, 2) . '/connection.php';
require_once dirname(__DIR__) . '/functions/rsa_batch_split_functions.php';

if (session_status() === PHP_SESSION_NONE) session_start();
function abr_out(array $data): void { ob_end_clean(); echo json_encode($data); exit; }
if (!isset($_SESSION['sessionid']) || $_SESSION['sessionid'] !== session_id()) {
    abr_out(['status' => 'error', 'message' => 'Your session has expired. Please log in again.']);
}
$user = trim((string)($_SESSION['loginname'] ?? ''));
if ($user === '') $user = 'ID ' . ($_SESSION['loginid'] ?? '?');

/** @var mysqli $krfconn */
$krfconn->query("
    CREATE TABLE IF NOT EXISTS krf_readystock_allocation_repair_log (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        repair_no VARCHAR(40) NOT NULL,
        rsa_id BIGINT NOT NULL,
        psono VARCHAR(100) NULL,
        productid VARCHAR(100) NULL,
        action VARCHAR(30) NOT NULL,
        old_values LONGTEXT NULL,
        new_values LONGTEXT NULL,
        basis VARCHAR(40) NULL,
        fixed_by VARCHAR(255) NULL,
        fixed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        undone_by VARCHAR(255) NULL,
        undone_at DATETIME NULL,
        KEY idx_repair_no (repair_no),
        KEY idx_rsa (rsa_id),
        KEY idx_psono (psono)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$action = $_POST['action'] ?? '';

/** Candidate order lines: 2+ active allocation rows for one psono + product. */
function abr_candidates(mysqli $c, string $search = ''): array
{
    $where = "psono IS NOT NULL AND psono != ''
              AND LOWER(IFNULL(status, '')) NOT IN ('cancel', 'cancelled')
              AND (tedit IS NULL OR tedit = '' OR tedit = '0')";
    $params = [];
    if ($search !== '') {
        $where .= " AND (psono LIKE ? OR productname LIKE ? OR stockorder_no LIKE ? OR allocate_stockorder_no LIKE ?)";
        $like = '%' . $search . '%';
        $params = [$like, $like, $like, $like];
    }
    $sql = "SELECT psono, productid, MAX(productname) AS productname, COUNT(*) AS n
            FROM krf_readystock_allocation WHERE {$where}
            GROUP BY psono, productid HAVING n >= 2 ORDER BY MAX(id) DESC";
    $st = $c->prepare($sql);
    if (!$st) return [];
    if ($params) $st->bind_param(str_repeat('s', count($params)), ...$params);
    $st->execute();
    $res = $st->get_result();
    $out = [];
    while ($r = $res->fetch_assoc()) $out[] = $r;
    $st->close();
    return $out;
}

function abr_client_names(mysqli $c, array $psonos): array
{
    $psonos = array_values(array_unique(array_filter($psonos)));
    if (empty($psonos)) return [];
    $in = implode(',', array_map(fn($p) => "'" . $c->real_escape_string($p) . "'", $psonos));
    $map = [];
    $q = $c->query("SELECT psono, clientname FROM krf_provisional_sales_order WHERE psono IN ({$in})");
    if ($q) while ($r = $q->fetch_assoc()) $map[$r['psono']] = trim((string)$r['clientname']);
    return $map;
}

/** Simple label for the list. */
function abr_kind(array $fix): string
{
    $kinds = [];
    foreach ($fix['rows'] as $r) {
        foreach ($r['changes'] as $ch) {
            if ($ch === 'cancel_duplicate') $kinds['duplicate'] = 1;
            else if ($ch === 'cancel_no_trays') $kinds['no_trays'] = 1;
            else $kinds[$fix['basis'] === 'loaded_trays' ? 'split' : 'check'] = 1;
        }
    }
    return implode(',', array_keys($kinds));
}

if ($action === 'list') {
    $search = trim((string)($_POST['search'] ?? ''));
    $lines = [];
    foreach (abr_candidates($krfconn, $search) as $g) {
        $fix = rsa_compute_line_fix($krfconn, (string)$g['psono'], (string)$g['productid'], (string)$g['productname']);
        if (!$fix['needs_fix']) continue;
        $lines[] = [
            'psono' => $fix['psono'],
            'productid' => $fix['productid'],
            'productname' => $fix['productname'],
            'order_qty' => $fix['order_qty'],
            'rows' => count($fix['rows']),
            'rows_sum' => array_sum(array_map(fn($r) => $r['current']['allocate_ordqty'], $fix['rows'])),
            'basis' => $fix['basis'],
            'kind' => abr_kind($fix),
        ];
    }
    $names = abr_client_names($krfconn, array_column($lines, 'psono'));
    foreach ($lines as &$l) $l['clientname'] = $names[$l['psono']] ?? '';
    unset($l);
    abr_out(['status' => 'success', 'lines' => $lines]);
}

if ($action === 'preview') {
    $psono = trim((string)($_POST['psono'] ?? ''));
    $pid = trim((string)($_POST['productid'] ?? ''));
    if ($psono === '') abr_out(['status' => 'error', 'message' => 'Order number missing.']);
    $fix = rsa_compute_line_fix($krfconn, $psono, $pid);
    $names = abr_client_names($krfconn, [$psono]);
    $fix['clientname'] = $names[$psono] ?? '';
    abr_out(['status' => 'success', 'line' => $fix]);
}

if ($action === 'fix') {
    $psono = trim((string)($_POST['psono'] ?? ''));
    $pid = trim((string)($_POST['productid'] ?? ''));
    $choices = json_decode((string)($_POST['rows'] ?? '[]'), true);
    if ($psono === '' || !is_array($choices) || empty($choices)) abr_out(['status' => 'error', 'message' => 'Nothing to save.']);

    $fix = rsa_compute_line_fix($krfconn, $psono, $pid);
    $byId = [];
    foreach ($fix['rows'] as $r) $byId[$r['id']] = $r;

    // The rows on screen must still be the rows in the database (someone may have changed the order).
    foreach ($choices as $ch) {
        if (!isset($byId[(int)($ch['id'] ?? 0)])) {
            abr_out(['status' => 'error', 'message' => 'This order changed after you opened it. Please open it again.']);
        }
    }

    $full = [];
    $q = $krfconn->query("SELECT * FROM krf_readystock_allocation WHERE id IN (" . implode(',', array_map('intval', array_keys($byId))) . ")");
    if ($q) while ($r = $q->fetch_assoc()) $full[(int)$r['id']] = $r;

    $repairNo = 'RSAFIX-' . date('YmdHis') . '-' . rand(100, 999);
    $krfconn->begin_transaction();
    try {
        $log = $krfconn->prepare("INSERT INTO krf_readystock_allocation_repair_log (repair_no, rsa_id, psono, productid, action, old_values, new_values, basis, fixed_by) VALUES (?,?,?,?,?,?,?,?,?)");
        $upd = $krfconn->prepare("UPDATE krf_readystock_allocation SET allocate_ordqty = ?, healthyplant = ?, dispatchqty = ?, allocatedbed = ?, updated_at = NOW(), updated_by = ? WHERE id = ?");
        $cancel = $krfconn->prepare("UPDATE krf_readystock_allocation SET status = 'cancel', tedit = '1', teditremark = ?, updated_at = NOW(), updated_by = ? WHERE id = ?");
        $done = 0;
        foreach ($choices as $ch) {
            $id = (int)$ch['id'];
            $mode = (string)($ch['mode'] ?? 'skip');
            if ($mode === 'skip') continue;
            $old = $full[$id] ?? null;
            if (!$old) continue;
            $oldJson = json_encode($old);

            if ($mode === 'cancel') {
                $reason = 'Cancelled by Allocation Bed Repair (' . ($byId[$id]['changes'][0] === 'cancel_duplicate' ? 'duplicate of row ' . $byId[$id]['duplicate_of'] : 'no trays loaded from this batch') . ') on ' . date('d-M-Y H:i') . ' by ' . $user . ' [' . $repairNo . ']';
                $reason = substr($reason, 0, 490);
                $cancel->bind_param('ssi', $reason, $user, $id);
                $cancel->execute();
                $newJson = json_encode(['status' => 'cancel', 'tedit' => '1', 'teditremark' => $reason]);
            } else {
                $qty = max(0, (int)($ch['allocate_ordqty'] ?? $byId[$id]['proposed']['allocate_ordqty']));
                $dqty = max(0, (int)($ch['dispatchqty'] ?? $byId[$id]['proposed']['dispatchqty']));
                $beds = $byId[$id]['proposed']['allocatedbed'];
                if (!empty(rsa_bed_entries($beds)) && rsa_bed_plants_sum($beds) !== $qty) $beds = rsa_scale_bed_json($beds, $qty);
                $upd->bind_param('iiissi', $qty, $qty, $dqty, $beds, $user, $id);
                $upd->execute();
                $newJson = json_encode(['allocate_ordqty' => $qty, 'healthyplant' => $qty, 'dispatchqty' => $dqty, 'allocatedbed' => $beds]);
            }
            $basis = $fix['basis'];
            $log->bind_param('sisssssss', $repairNo, $id, $psono, $pid, $mode, $oldJson, $newJson, $basis, $user);
            $log->execute();
            $done++;
        }
        if ($done === 0) {
            $krfconn->rollback();
            abr_out(['status' => 'error', 'message' => 'Nothing was selected to change.']);
        }
        $krfconn->commit();
        abr_out(['status' => 'success', 'message' => "Fixed {$done} row(s) of {$psono}.", 'repair_no' => $repairNo]);
    } catch (Throwable $e) {
        $krfconn->rollback();
        abr_out(['status' => 'error', 'message' => 'Could not save: ' . $e->getMessage()]);
    }
}

if ($action === 'history') {
    $rows = [];
    $q = $krfconn->query("
        SELECT repair_no, MAX(psono) AS psono, MAX(productid) AS productid, COUNT(*) AS rows_changed,
               GROUP_CONCAT(CONCAT('#', rsa_id, ' ', action) ORDER BY rsa_id SEPARATOR ', ') AS detail,
               MAX(fixed_by) AS fixed_by, MAX(fixed_at) AS fixed_at, MAX(undone_by) AS undone_by, MAX(undone_at) AS undone_at
        FROM krf_readystock_allocation_repair_log
        GROUP BY repair_no ORDER BY MAX(fixed_at) DESC LIMIT 200
    ");
    if ($q) while ($r = $q->fetch_assoc()) $rows[] = $r;
    abr_out(['status' => 'success', 'history' => $rows]);
}

if ($action === 'undo') {
    $repairNo = trim((string)($_POST['repair_no'] ?? ''));
    if ($repairNo === '') abr_out(['status' => 'error', 'message' => 'Repair number missing.']);
    $st = $krfconn->prepare("SELECT id, rsa_id, old_values FROM krf_readystock_allocation_repair_log WHERE repair_no = ? AND undone_at IS NULL");
    $st->bind_param('s', $repairNo);
    $st->execute();
    $res = $st->get_result();
    $items = [];
    while ($r = $res->fetch_assoc()) $items[] = $r;
    $st->close();
    if (empty($items)) abr_out(['status' => 'error', 'message' => 'Already undone, or not found.']);

    $krfconn->begin_transaction();
    try {
        $restore = $krfconn->prepare("UPDATE krf_readystock_allocation SET allocate_ordqty = ?, healthyplant = ?, dispatchqty = ?, allocatedbed = ?, status = ?, tedit = ?, teditremark = ?, updated_at = NOW(), updated_by = ? WHERE id = ?");
        foreach ($items as $it) {
            $o = json_decode($it['old_values'], true);
            if (!is_array($o)) continue;
            $a = (int)$o['allocate_ordqty']; $h = (int)$o['healthyplant']; $d = (int)$o['dispatchqty'];
            $b = $o['allocatedbed']; $s = $o['status']; $t = $o['tedit']; $tr = $o['teditremark'];
            $rid = (int)$it['rsa_id'];
            $restore->bind_param('iiisssssi', $a, $h, $d, $b, $s, $t, $tr, $user, $rid);
            $restore->execute();
        }
        $mark = $krfconn->prepare("UPDATE krf_readystock_allocation_repair_log SET undone_by = ?, undone_at = NOW() WHERE repair_no = ? AND undone_at IS NULL");
        $mark->bind_param('ss', $user, $repairNo);
        $mark->execute();
        $krfconn->commit();
        abr_out(['status' => 'success', 'message' => 'Undone. The rows have their old values again.']);
    } catch (Throwable $e) {
        $krfconn->rollback();
        abr_out(['status' => 'error', 'message' => 'Could not undo: ' . $e->getMessage()]);
    }
}

abr_out(['status' => 'error', 'message' => 'Unknown action.']);
