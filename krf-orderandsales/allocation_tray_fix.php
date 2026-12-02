<?php
// Wrong tray counts in krf_readystock_allocation.allocatedbed — list + fix.
// Open directly: krf-orderandsales/allocation_tray_fix.php (no sidebar menu, no new table).
//
// Rule for each bed in the JSON:
//   needed  = CEIL(plants ÷ 125) when shifted (1 free plant per tray), CEIL((plants + extra) ÷ 126) when not shifted
//             (125 / 126 = tray size − 1 / tray size, from cavity_count in the JSON)
//   correct = trays that batch has on that bed, when fewer than needed AND those trays can hold the plants (trays × 126 ≥ plants);
//             otherwise needed. Rows without an order no (psono) are not shown.
//   WRONG   = saved tray_count is MORE than correct
// Fix: old row closed (tedit='1' + remark), corrected copy saved. Plants are not changed.
if (session_status() === PHP_SESSION_NONE) session_start();
date_default_timezone_set("Asia/Calcutta");
require_once(__DIR__ . '/../connection.php');

$isAjax = isset($_REQUEST['action']);
if (!isset($_SESSION['sessionid']) || $_SESSION['sessionid'] !== session_id()) {
    if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['status' => 'error', 'message' => 'Please log in again.']); exit; }
    echo "<div style='font-family:sans-serif;padding:30px'>Please log in first, then open this page again.</div>"; exit;
}
$loginid = $_SESSION['loginid'] ?? $_SESSION['userid'] ?? 'admin';

function atf_is_shifted($v) { $v = strtolower(trim((string)$v)); return $v === '1' || $v === 'yes'; }

// Trays a batch really has on each polyhouse + bed (trays with plants, any status except empty / cancelled)
function atf_bed_trays($krfconn, array $batches) {
    $out = [];
    $batches = array_values(array_unique(array_filter($batches)));
    if (empty($batches)) return $out;
    foreach (array_chunk($batches, 300) as $chunk) {
        $in = implode(',', array_map(function ($b) use ($krfconn) { return "'" . $krfconn->real_escape_string($b) . "'"; }, $chunk));
        $res = $krfconn->query("
            SELECT stockorder_no, polyhouseid, LOWER(TRIM(COALESCE(NULLIF(TRIM(bedrackname), ''), bed_no))) AS bed,
                   COUNT(DISTINCT COALESCE(NULLIF(barcode, ''), NULLIF(tray_code, ''), polyhouseplantid)) AS trays
            FROM krf_polyhouse_plant_details
            WHERE stockorder_no IN ($in)
              AND (tedit IS NULL OR tedit = '')
              AND LOWER(IFNULL(status, '')) NOT LIKE 'empty%'
              AND LOWER(IFNULL(status, '')) NOT IN ('cancel', 'cancelled')
              AND (CAST(IFNULL(qtypertray, 0) AS SIGNED) - CAST(IFNULL(failurecount, 0) AS SIGNED)) > 0
            GROUP BY stockorder_no, polyhouseid, bed");
        if ($res) while ($r = $res->fetch_assoc()) $out[$r['stockorder_no'] . '|' . $r['polyhouseid'] . '|' . $r['bed']] = (int)$r['trays'];
    }
    return $out;
}

// Check one allocation row. Returns null if fine, else details with the corrected JSON.
function atf_check_row(array $row, array $bedTrays) {
    $beds = json_decode((string)$row['allocatedbed'], true);
    if (!is_array($beds) || empty($beds)) return null;
    $shifted = atf_is_shifted($row['isshifted']);
    $batch = trim($row['allocate_stockorder_no'] ?: $row['stockorder_no']);
    $wrong = false; $oldT = 0; $newT = 0; $lines = [];
    foreach ($beds as $i => $b) {
        $saved = (int)($b['tray_count'] ?? 0);
        $plants = (int)($b['plants'] ?? 0);
        $total = (int)($b['total_plants'] ?? 0);
        $use = $shifted ? $plants : max($plants, $total);
        $cav = (int)($b['cavity_count'] ?? 126); if ($cav <= 0) $cav = 126;
        $per = $shifted ? max(1, $cav - 1) : $cav;
        $needed = $use > 0 ? (int)ceil($use / $per) : $saved;
        $key = $batch . '|' . ($b['polyhouse_id'] ?? '') . '|' . strtolower(trim((string)($b['bed_name'] ?? ($b['bed_no'] ?? ''))));
        $real = $bedTrays[$key] ?? 0;
        // Bed's tray count is used only when those trays can really hold these plants (full trays, e.g. 166 × 126 = 20,916).
        // Older rows whose bed has since been shifted / merged into fewer trays fall back to the formula.
        $correct = ($real > 0 && $real < $needed && $real * $cav >= $use) ? $real : $needed;
        if ($correct <= 0) $correct = $saved;
        $oldT += $saved;
        if ($saved > $correct) { $wrong = true; $beds[$i]['tray_count'] = $correct; $newT += $correct; }
        else $newT += $saved;
        $lines[] = [
            'bed' => trim(($b['polyhouse_name'] ?? '') . ' ' . ($b['bed_name'] ?? ($b['bed_no'] ?? ''))),
            'plants' => $use, 'saved' => $saved, 'needed' => $needed, 'real' => $real,
            'correct' => ($saved > $correct) ? $correct : $saved, 'wrong' => $saved > $correct
        ];
    }
    if (!$wrong) return null;
    return ['old_trays' => $oldT, 'new_trays' => $newT, 'shifted' => $shifted, 'beds' => $lines, 'new_json' => json_encode(array_values($beds))];
}

function atf_load_rows($krfconn, $ids = null) {
    $where = "(tedit IS NULL OR tedit = '') AND NULLIF(TRIM(IFNULL(psono, '')), '') IS NOT NULL
              AND LOWER(IFNULL(status, '')) NOT IN ('cancel', 'cancelled', 'dispatched')
              AND allocatedbed IS NOT NULL AND allocatedbed LIKE '[%'";
    if (is_array($ids)) {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (empty($ids)) return [];
        $where .= " AND id IN (" . implode(',', $ids) . ")";
    }
    $rows = [];
    $res = $krfconn->query("SELECT * FROM krf_readystock_allocation WHERE $where ORDER BY id DESC");
    if ($res) while ($r = $res->fetch_assoc()) $rows[] = $r;
    return $rows;
}

function atf_loaded_trays($krfconn, $psono, $productid) {
    if ($psono === '') return 0;
    $p = $krfconn->real_escape_string($psono); $pid = $krfconn->real_escape_string((string)$productid);
    $r = $krfconn->query("SELECT COUNT(DISTINCT COALESCE(NULLIF(barcode, ''), CONCAT('ID_', polyhouseplantid))) n
        FROM krf_polyhouse_plant_details WHERE dispd_agst_psono = '$p' AND productid = '$pid'
          AND LOWER(TRIM(status)) IN ('loaded', 'readytodispatch', 'ready to dispatch')");
    return $r ? (int)($r->fetch_assoc()['n'] ?? 0) : 0;
}

if ($isAjax) {
    header('Content-Type: application/json');
    $action = $_REQUEST['action'];

    if ($action === 'list') {
        $rows = atf_load_rows($krfconn);
        $bedTrays = atf_bed_trays($krfconn, array_map(function ($r) { return trim($r['allocate_stockorder_no'] ?: $r['stockorder_no']); }, $rows));
        $list = [];
        foreach ($rows as $r) {
            $chk = atf_check_row($r, $bedTrays);
            if (!$chk) continue;
            $loaded = atf_loaded_trays($krfconn, (string)$r['psono'], $r['productid']);
            unset($chk['new_json']);
            $list[] = array_merge($chk, [
                'id' => (int)$r['id'], 'psono' => $r['psono'], 'batch' => trim($r['allocate_stockorder_no'] ?: $r['stockorder_no']),
                'product' => $r['productname'], 'qty' => (int)$r['allocate_ordqty'], 'status' => $r['status'],
                'loaded' => $loaded, 'created_at' => $r['created_at'],
                // more trays loaded than the corrected count: fixing would block dispatch, so leave it for a person to check
                'can_fix' => !($loaded > $chk['new_trays'])
            ]);
        }
        echo json_encode(['status' => 'success', 'rows' => $list]); exit;
    }

    if ($action === 'fix') {
        $ids = json_decode($_POST['ids'] ?? '[]', true);
        if (!is_array($ids) || empty($ids)) { echo json_encode(['status' => 'error', 'message' => 'Nothing selected.']); exit; }
        $rows = atf_load_rows($krfconn, $ids);
        $bedTrays = atf_bed_trays($krfconn, array_map(function ($r) { return trim($r['allocate_stockorder_no'] ?: $r['stockorder_no']); }, $rows));
        $fixed = 0; $skipped = []; $now = date('d-M-Y H:i');
        foreach ($rows as $r) {
            $chk = atf_check_row($r, $bedTrays);   // checked again on the server, never trusted from the screen
            if (!$chk) { $skipped[] = "#{$r['id']} already correct"; continue; }
            if (atf_loaded_trays($krfconn, (string)$r['psono'], $r['productid']) > $chk['new_trays']) { $skipped[] = "#{$r['id']} more trays loaded than correct count"; continue; }
            $oldId = (int)$r['id'];
            $krfconn->begin_transaction();
            try {
                $ins = $krfconn->prepare("INSERT INTO krf_readystock_allocation
                    (projectid, polyhouse, psono, stockorder_no, allocate_stockorder_no, clientid, productid, productname, allocatedbed,
                     allocate_ordqty, healthyplant, dispatchqty, invoice_number, invoice_date, unhealthyplant, isshifted, percentextrashifting, shiftingqty,
                     created_at, created_by, updated_at, updated_by, status, tedit, teditremark)
                    SELECT projectid, polyhouse, psono, stockorder_no, allocate_stockorder_no, clientid, productid, productname, ?,
                     allocate_ordqty, healthyplant, dispatchqty, invoice_number, invoice_date, unhealthyplant, isshifted, percentextrashifting, shiftingqty,
                     created_at, created_by, NOW(), ?, status, NULL, NULL
                    FROM krf_readystock_allocation WHERE id = ?");
                if (!$ins) throw new Exception($krfconn->error);
                $ins->bind_param("ssi", $chk['new_json'], $loginid, $oldId);
                if (!$ins->execute()) throw new Exception($ins->error);
                $ins->close();
                $remark = "Tray count corrected {$chk['old_trays']} -> {$chk['new_trays']} (tray fix page) on {$now} by {$loginid}";
                $upd = $krfconn->prepare("UPDATE krf_readystock_allocation SET tedit = '1', teditremark = ?, updated_at = NOW(), updated_by = ? WHERE id = ? AND (tedit IS NULL OR tedit = '')");
                if (!$upd) throw new Exception($krfconn->error);
                $upd->bind_param("ssi", $remark, $loginid, $oldId);
                $upd->execute();
                if ($upd->affected_rows !== 1) throw new Exception("changed by someone else");
                $upd->close();
                $krfconn->commit();
                $fixed++;
            } catch (Throwable $e) {
                $krfconn->rollback();
                $skipped[] = "#{$oldId} " . $e->getMessage();
            }
        }
        echo json_encode(['status' => 'success', 'fixed' => $fixed, 'skipped' => $skipped,
            'message' => "Fixed {$fixed} row(s)." . (count($skipped) ? " Skipped " . count($skipped) . "." : "")]);
        exit;
    }
    // Duplicate allocation rows: same order + batch + product + quantity, more than one open row
    if ($action === 'dup_list' || $action === 'dup_close') {
        $res = $krfconn->query("
            SELECT psono, allocate_stockorder_no, stockorder_no, productid, productname, allocate_ordqty, status,
                   COUNT(*) AS n,
                   GROUP_CONCAT(id ORDER BY id) AS ids, GROUP_CONCAT(DATE_FORMAT(created_at, '%d-%m-%Y %H:%i') ORDER BY id SEPARATOR ' | ') AS created
            FROM krf_readystock_allocation
            WHERE (tedit IS NULL OR tedit = '') AND NULLIF(TRIM(IFNULL(psono, '')), '') IS NOT NULL
              AND LOWER(IFNULL(status, '')) IN ('allocated', 'readytoload')
            GROUP BY psono, allocate_stockorder_no, stockorder_no, productid, productname, allocate_ordqty, status
            HAVING COUNT(*) > 1
            ORDER BY MAX(id) DESC");
        $groups = [];
        while ($res && $g = $res->fetch_assoc()) {
            $ids = array_map('intval', explode(',', $g['ids']));
            $groups[] = ['psono' => $g['psono'], 'batch' => $g['allocate_stockorder_no'] ?: $g['stockorder_no'], 'product' => $g['productname'],
                         'qty' => (int)$g['allocate_ordqty'], 'status' => $g['status'], 'ids' => $ids, 'keep' => max($ids), 'created' => $g['created']];
        }
        if ($action === 'dup_list') { echo json_encode(['status' => 'success', 'groups' => $groups]); exit; }

        // dup_close: close the extra copies (keep the newest row of each chosen group), checked again here
        $want = json_decode($_POST['keep_ids'] ?? '[]', true);
        $want = is_array($want) ? array_map('intval', $want) : [];
        $closed = 0; $now = date('d-M-Y H:i');
        $upd = $krfconn->prepare("UPDATE krf_readystock_allocation SET tedit = '1', status = 'cancel', teditremark = ?, updated_at = NOW(), updated_by = ?
                                  WHERE id = ? AND (tedit IS NULL OR tedit = '')");
        foreach ($groups as $g) {
            if (!in_array($g['keep'], $want, true)) continue;
            foreach ($g['ids'] as $id) {
                if ($id === $g['keep']) continue;
                $rm = "Duplicate of #{$g['keep']} closed (tray fix page) on {$now} by {$loginid}";
                $upd->bind_param("ssi", $rm, $loginid, $id);
                $upd->execute();
                $closed += $upd->affected_rows;
            }
        }
        echo json_encode(['status' => 'success', 'closed' => $closed, 'message' => "Closed {$closed} duplicate row(s). The newest row of each order was kept."]); exit;
    }
    // Consumed rows not linked to an order line (same product on 2+ lines with different delivery dates)
    if ($action === 'link_list') {
        $rows = [];
        $res = $krfconn->query("SELECT id, psono, product_id, product_name, stockorderno, allocated_stockorderno, consumed_qty, status, created_at
            FROM krf_productionorder_consumed
            WHERE soi_id IS NULL AND IFNULL(tedit, '') = '' AND NULLIF(TRIM(IFNULL(psono, '')), '') IS NOT NULL
              AND LOWER(IFNULL(status, '')) NOT IN ('dispatched', 'fulldispatch', 'cancelled', 'cancel')
            ORDER BY psono, product_id, id");
        while ($res && $r = $res->fetch_assoc()) {
            $lines = [];
            $q = $krfconn->query("SELECT id, quantity, deliverydate, stockorder_no, status FROM krf_sales_order_items
                WHERE psono = '" . $krfconn->real_escape_string($r['psono']) . "' AND product_id = '" . $krfconn->real_escape_string($r['product_id']) . "'
                  AND IFNULL(tedit, '') = '' ORDER BY deliverydate, id");
            while ($q && $l = $q->fetch_assoc()) $lines[] = $l;
            if (empty($lines)) continue;   // no order lines (e.g. internal transfer) — nothing to link to
            $r['lines'] = $lines;
            $rows[] = $r;
        }
        echo json_encode(['status' => 'success', 'rows' => $rows]); exit;
    }
    if ($action === 'link_save') {
        $pocId = (int)($_POST['poc_id'] ?? 0); $soiId = (int)($_POST['soi_id'] ?? 0);
        // the line must belong to the same order + product as the consumed row
        $ok = $krfconn->query("SELECT poc.id FROM krf_productionorder_consumed poc JOIN krf_sales_order_items soi
              ON soi.id = {$soiId} AND soi.psono = poc.psono AND soi.product_id = poc.product_id
            WHERE poc.id = {$pocId} AND poc.soi_id IS NULL AND IFNULL(poc.tedit, '') = ''");
        if (!$ok || $ok->num_rows !== 1) { echo json_encode(['status' => 'error', 'message' => 'This line does not belong to the same order and product, or the row is already linked.']); exit; }
        $krfconn->query("UPDATE krf_productionorder_consumed SET soi_id = {$soiId} WHERE id = {$pocId} AND soi_id IS NULL");
        echo json_encode(['status' => 'success', 'message' => "Row #{$pocId} linked to order line #{$soiId}."]); exit;
    }
    // Allocation rows left open after re-allocation: an open allocation (allocated / readytoload) of an order
    // whose batch is in NO open consumed row of that order any more (old code did not close rows of a batch of
    // another variety, e.g. UNNATI batch on a VNR 446 line). Closed only when no tray of it is loaded.
    if ($action === 'open_list' || $action === 'open_close') {
        $res = $krfconn->query("
            SELECT r.id, r.psono, COALESCE(NULLIF(TRIM(r.allocate_stockorder_no), ''), TRIM(r.stockorder_no)) AS batch,
                   r.productid, r.productname, r.allocate_ordqty, r.status, r.created_at
            FROM krf_readystock_allocation r
            WHERE (r.tedit IS NULL OR r.tedit = '') AND NULLIF(TRIM(IFNULL(r.psono, '')), '') IS NOT NULL
              AND LOWER(IFNULL(r.status, '')) IN ('allocated', 'readytoload')
              AND NOT EXISTS (SELECT 1 FROM krf_productionorder_consumed p
                    WHERE p.psono = r.psono AND IFNULL(p.tedit, '') = '' AND LOWER(IFNULL(p.status, '')) NOT IN ('cancel', 'cancelled')
                      AND COALESCE(NULLIF(TRIM(p.allocated_stockorderno), ''), TRIM(p.stockorderno)) = COALESCE(NULLIF(TRIM(r.allocate_stockorder_no), ''), TRIM(r.stockorder_no)))
            ORDER BY r.id DESC");
        $list = [];
        while ($res && $r = $res->fetch_assoc()) {
            $ep = $krfconn->real_escape_string($r['psono']); $eb = $krfconn->real_escape_string($r['batch']);
            $q = $krfconn->query("SELECT COUNT(*) n FROM krf_polyhouse_plant_details WHERE dispd_agst_psono = '{$ep}' AND stockorder_no = '{$eb}'
                                  AND LOWER(TRIM(IFNULL(status, ''))) IN ('loaded', 'readytodispatch', 'ready to dispatch')");
            $loaded = $q ? (int)($q->fetch_assoc()['n'] ?? 0) : 0;
            $q = $krfconn->query("SELECT GROUP_CONCAT(CONCAT(product_name, ' (', status, ')') SEPARATOR ', ') l FROM krf_sales_order_items WHERE psono = '{$ep}' AND IFNULL(tedit, '') = ''");
            $lines = $q ? (string)($q->fetch_assoc()['l'] ?? '') : '';
            $list[] = ['id' => (int)$r['id'], 'psono' => $r['psono'], 'batch' => $r['batch'], 'product' => $r['productname'],
                       'qty' => (int)$r['allocate_ordqty'], 'status' => $r['status'], 'created' => $r['created_at'],
                       'order_lines' => $lines, 'loaded' => $loaded, 'can_close' => $loaded === 0];
        }
        if ($action === 'open_list') { echo json_encode(['status' => 'success', 'rows' => $list]); exit; }

        $want = json_decode($_POST['ids'] ?? '[]', true);
        $want = is_array($want) ? array_map('intval', $want) : [];
        $closed = 0; $now = date('d-M-Y H:i');
        $upd = $krfconn->prepare("UPDATE krf_readystock_allocation SET tedit = '1', status = 'cancel', teditremark = ?, updated_at = NOW(), updated_by = ?
                                  WHERE id = ? AND (tedit IS NULL OR tedit = '')");
        foreach ($list as $r) {   // checked again here: only rows still in the list and with nothing loaded
            if (!$r['can_close'] || !in_array($r['id'], $want, true)) continue;
            $rm = "Left open after re-allocation (batch {$r['batch']} not in any open consumed row), closed (tray fix page) on {$now} by {$loginid}";
            $upd->bind_param("ssi", $rm, $loginid, $r['id']);
            $upd->execute();
            $closed += $upd->affected_rows;
        }
        echo json_encode(['status' => 'success', 'message' => "Closed {$closed} row(s)."]); exit;
    }

    // Invoice line product not the same as the allocated batch's product (invoice made before a batch of another
    // variety was allocated; re-allocation used to change only the batch no). Invoice gets the batch's product.
    // Quantity, rate and amounts are not changed.
    if ($action === 'inv_list' || $action === 'inv_fix') {
        $res = $krfconn->query("SELECT id, psono, invoiceno, stockorder_no, productid, productname, quantity, status FROM sales_invoice_items
            WHERE (tedit IS NULL OR tedit = '') AND LOWER(IFNULL(status, '')) NOT IN ('dispatched', 'cancelled', 'cancel')
              AND IFNULL(is_box_packing, 0) = 0 AND NULLIF(TRIM(IFNULL(stockorder_no, '')), '') IS NOT NULL
              AND NULLIF(TRIM(IFNULL(psono, '')), '') IS NOT NULL
            ORDER BY id DESC");
        $list = [];
        while ($res && $s = $res->fetch_assoc()) {
            $batches = array_values(array_filter(array_map('trim', explode(',', $s['stockorder_no']))));
            if (empty($batches)) continue;
            $inB = implode(',', array_map(function ($b) use ($krfconn) { return "'" . $krfconn->real_escape_string($b) . "'"; }, $batches));
            $ep = $krfconn->real_escape_string($s['psono']);
            $q = $krfconn->query("SELECT DISTINCT TRIM(productid) pid, TRIM(productname) pname FROM krf_readystock_allocation
                WHERE psono = '{$ep}' AND COALESCE(NULLIF(TRIM(allocate_stockorder_no), ''), TRIM(stockorder_no)) IN ({$inB})
                  AND (tedit IS NULL OR tedit = '') AND LOWER(IFNULL(status, '')) NOT IN ('cancel', 'cancelled')
                  AND NULLIF(TRIM(IFNULL(productid, '')), '') IS NOT NULL");
            $bp = [];
            while ($q && $r = $q->fetch_assoc()) $bp[$r['pid']] = $r['pname'];
            if (count($bp) !== 1) continue;   // no allocation, or batches of 2+ products: left alone
            $pid = (string)key($bp); $pname = (string)current($bp);
            if ($pid === trim((string)$s['productid'])) continue;
            $list[] = ['id' => (int)$s['id'], 'psono' => $s['psono'], 'invoiceno' => $s['invoiceno'], 'batch' => $s['stockorder_no'],
                       'qty' => (int)$s['quantity'], 'status' => $s['status'], 'inv_pid' => $s['productid'], 'inv_product' => $s['productname'],
                       'alloc_pid' => $pid, 'alloc_product' => $pname];
        }
        if ($action === 'inv_list') { echo json_encode(['status' => 'success', 'rows' => $list]); exit; }

        $want = json_decode($_POST['ids'] ?? '[]', true);
        $want = is_array($want) ? array_map('intval', $want) : [];
        $fixed = 0; $now = date('d-M-Y H:i');
        $upd = $krfconn->prepare("UPDATE sales_invoice_items SET productid = ?, productname = ?,
                remarks = CONCAT_WS('\n', NULLIF(TRIM(remarks), ''), ?), updated_at = NOW()
            WHERE id = ? AND productid = ? AND (tedit IS NULL OR tedit = '') AND LOWER(IFNULL(status, '')) NOT IN ('dispatched', 'cancelled', 'cancel')");
        foreach ($list as $r) {
            if (!in_array($r['id'], $want, true)) continue;
            $note = "Product changed {$r['inv_product']} -> {$r['alloc_product']} (allocated batch {$r['batch']}) (tray fix page) on {$now} by {$loginid}";
            $upd->bind_param("sssis", $r['alloc_pid'], $r['alloc_product'], $note, $r['id'], $r['inv_pid']);
            $upd->execute();
            $fixed += $upd->affected_rows;
        }
        echo json_encode(['status' => 'success', 'message' => "Fixed {$fixed} invoice line(s)."]); exit;
    }
    echo json_encode(['status' => 'error', 'message' => 'Unknown action.']); exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Allocation Tray Fix</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.12.4/dist/sweetalert2.all.min.js"></script>
<style>
  body { background:#f4f7f5; color:#111; font-size:13px; }
  .hdr { background:#1f6f43; color:#fff; padding:8px 14px; display:flex; align-items:center; gap:12px; flex-wrap:wrap; }
  .hdr h1 { font-size:16px; margin:0; font-weight:700; }
  table td, table th { white-space:nowrap; vertical-align:middle; }
  .bedline { font-size:12px; }
  .bad { color:#b91c1c; font-weight:700; }
  .good { color:#15803d; font-weight:700; }
</style>
</head>
<body>
<div class="hdr">
  <h1><i class="fa fa-screwdriver-wrench me-1"></i> Allocation Tray Fix</h1>
  <span class="small">Allocations where more trays are saved than needed. Plants are not changed.</span>
  <span class="ms-auto d-flex gap-2 align-items-center">
    <input id="q" class="form-control form-control-sm" style="width:220px" placeholder="Search order / batch / product">
    <button class="btn btn-sm btn-light" id="btnReload"><i class="fa fa-rotate"></i> Reload</button>
    <button class="btn btn-sm btn-warning fw-bold" id="btnFixAll"><i class="fa fa-check-double"></i> Fix All Shown</button>
  </span>
</div>
<div class="p-2">
  <div class="small text-muted mb-2">
    Correct trays per bed = plants ÷ 125 when shifted (1 free plant per tray), ÷ 126 when not shifted, rounded up —
    or the trays that batch really has on that bed when those full trays hold all the plants. Dispatched, cancelled and rows without an order no are not shown.
  </div>
  <div id="summary" class="mb-2 fw-bold"></div>
  <div class="table-responsive bg-white border rounded">
    <table class="table table-sm table-hover mb-0">
      <thead class="table-light"><tr>
        <th>ID</th><th>Order</th><th>Batch</th><th>Product</th><th class="text-end">Plants</th><th>Shifted</th>
        <th>Beds: saved → correct</th><th class="text-end">Saved</th><th class="text-end">Correct</th><th class="text-end">Loaded</th><th>Status</th><th></th>
      </tr></thead>
      <tbody id="tb"><tr><td colspan="12" class="text-center py-4 text-muted">Loading…</td></tr></tbody>
    </table>
  </div>

  <div class="d-flex align-items-center gap-2 mt-4 mb-2">
    <h2 class="h6 fw-bold mb-0"><i class="fa fa-link me-1"></i> Allocations not linked to an order line</h2>
    <span class="small text-muted">Same product on 2+ lines of one order (different delivery dates). Pick the line each allocation belongs to.</span>
  </div>
  <div class="table-responsive bg-white border rounded">
    <table class="table table-sm table-hover mb-0">
      <thead class="table-light"><tr><th>Row</th><th>Order</th><th>Product</th><th>Batch</th><th class="text-end">Plants</th><th>Status</th><th>Order line (delivery date · qty · batch)</th><th></th></tr></thead>
      <tbody id="tbLink"><tr><td colspan="8" class="text-center py-3 text-muted">Loading…</td></tr></tbody>
    </table>
  </div>

  <div class="d-flex align-items-center gap-2 mt-4 mb-2">
    <h2 class="h6 fw-bold mb-0"><i class="fa fa-clone me-1"></i> Duplicate allocations</h2>
    <span class="small text-muted">Same order, batch, product and quantity saved more than once (open rows). The newest row is kept; extra copies are closed, not deleted.</span>
    <button class="btn btn-sm btn-warning fw-bold ms-auto" id="btnDupAll"><i class="fa fa-check-double"></i> Close All Extra Copies</button>
  </div>
  <div class="table-responsive bg-white border rounded">
    <table class="table table-sm table-hover mb-0">
      <thead class="table-light"><tr><th>Order</th><th>Batch</th><th>Product</th><th class="text-end">Plants</th><th>Status</th><th>Rows (oldest → newest)</th><th>Saved at</th><th></th></tr></thead>
      <tbody id="tbDup"><tr><td colspan="8" class="text-center py-3 text-muted">Loading…</td></tr></tbody>
    </table>
  </div>

  <div class="d-flex align-items-center gap-2 mt-4 mb-2">
    <h2 class="h6 fw-bold mb-0"><i class="fa fa-door-open me-1"></i> Allocations left open after re-allocation</h2>
    <span class="small text-muted">Open allocation whose batch is no longer allocated to the order (old rows of a batch of another variety were not closed on re-allocation). Closed, not deleted.</span>
    <button class="btn btn-sm btn-warning fw-bold ms-auto" id="btnOpenAll"><i class="fa fa-check-double"></i> Close All</button>
  </div>
  <div class="table-responsive bg-white border rounded">
    <table class="table table-sm table-hover mb-0">
      <thead class="table-light"><tr><th>ID</th><th>Order</th><th>Batch</th><th>Product (batch)</th><th class="text-end">Plants</th><th>Status</th><th>Order lines now</th><th>Saved at</th><th></th></tr></thead>
      <tbody id="tbOpen"><tr><td colspan="9" class="text-center py-3 text-muted">Loading…</td></tr></tbody>
    </table>
  </div>

  <div class="d-flex align-items-center gap-2 mt-4 mb-2">
    <h2 class="h6 fw-bold mb-0"><i class="fa fa-file-invoice me-1"></i> Invoice product not same as allocation</h2>
    <span class="small text-muted">Invoice line shows the order's product, but a batch of another variety is allocated. Invoice gets the batch's product. Quantity, rate and amount are not changed.</span>
    <button class="btn btn-sm btn-warning fw-bold ms-auto" id="btnInvAll"><i class="fa fa-check-double"></i> Fix All</button>
  </div>
  <div class="table-responsive bg-white border rounded">
    <table class="table table-sm table-hover mb-0">
      <thead class="table-light"><tr><th>Line</th><th>Order</th><th>Invoice</th><th>Batch</th><th class="text-end">Plants</th><th>Status</th><th>Invoice product → Allocation product</th><th></th></tr></thead>
      <tbody id="tbInv"><tr><td colspan="8" class="text-center py-3 text-muted">Loading…</td></tr></tbody>
    </table>
  </div>
</div>
<script>
let rows = [];
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));

function load() {
  $("#tb").html('<tr><td colspan="12" class="text-center py-4 text-muted">Loading…</td></tr>');
  $.getJSON("allocation_tray_fix.php", { action: "list" }, res => {
    if (!res || res.status !== "success") { $("#tb").html(`<tr><td colspan="12" class="text-danger p-3">${esc(res && res.message || 'Could not load')}</td></tr>`); return; }
    rows = res.rows || [];
    render();
  }).fail(() => $("#tb").html('<tr><td colspan="12" class="text-danger p-3">Server error.</td></tr>'));
}

function shown() {
  let q = ($("#q").val() || "").toLowerCase().trim();
  return rows.filter(r => !q || [r.psono, r.batch, r.product, String(r.id)].join(" ").toLowerCase().includes(q));
}

function render() {
  let list = shown();
  let fixable = list.filter(r => r.can_fix);
  $("#summary").html(list.length
    ? `${list.length} wrong row(s) · extra trays saved: <span class="bad">${list.reduce((s, r) => s + (r.old_trays - r.new_trays), 0).toLocaleString()}</span>`
    : '<span class="good"><i class="fa fa-circle-check"></i> No wrong tray counts.</span>');
  $("#btnFixAll").prop("disabled", fixable.length === 0).html(`<i class="fa fa-check-double"></i> Fix All Shown (${fixable.length})`);
  if (!list.length) { $("#tb").html('<tr><td colspan="12" class="text-center py-4 text-muted">Nothing to fix.</td></tr>'); return; }
  $("#tb").html(list.map(r => `
    <tr>
      <td class="text-muted">${r.id}</td>
      <td class="fw-bold">${esc(r.psono)}</td>
      <td class="font-monospace">${esc(r.batch)}</td>
      <td>${esc(r.product)}</td>
      <td class="text-end">${Number(r.qty).toLocaleString()}</td>
      <td>${r.shifted ? 'Yes' : 'No'}</td>
      <td class="bedline">${r.beds.map(b => `${esc(b.bed)}: ${b.wrong ? `<span class="bad">${b.saved}</span> → <span class="good">${b.correct}</span>` : b.saved}<span class="text-muted"> (${Number(b.plants).toLocaleString()}P${b.real ? ', bed has ' + b.real + 'T' : ''})</span>`).join('<br>')}</td>
      <td class="text-end bad">${r.old_trays}</td>
      <td class="text-end good">${r.new_trays}</td>
      <td class="text-end">${r.loaded || '-'}</td>
      <td>${esc(r.status)}</td>
      <td>${r.can_fix
        ? `<button class="btn btn-sm btn-success py-0 btn-fix" data-id="${r.id}"><i class="fa fa-check"></i> Fix</button>`
        : `<span class="text-danger small" title="More trays are already loaded than the correct count. Check loading first.">Loaded ${r.loaded} &gt; ${r.new_trays}, check</span>`}</td>
    </tr>`).join(''));
}

function fix(ids, label) {
  Swal.fire({
    title: label, html: 'Tray counts will be corrected. Plants are not changed.<br>Old rows are kept (closed) for history.',
    icon: 'question', showCancelButton: true, confirmButtonText: 'Yes, fix', confirmButtonColor: '#15803d',
    showLoaderOnConfirm: true, allowOutsideClick: () => !Swal.isLoading(),
    preConfirm: () => $.post("allocation_tray_fix.php", { action: "fix", ids: JSON.stringify(ids) }, null, "json")
      .then(res => { if (!res || res.status !== "success") { Swal.showValidationMessage(res && res.message || 'Could not fix'); return false; } return res; })
      .catch(() => { Swal.showValidationMessage('Server error'); return false; })
  }).then(r => {
    if (!r.isConfirmed || !r.value) return;
    let sk = (r.value.skipped || []);
    Swal.fire({ icon: 'success', title: r.value.message, html: sk.length ? '<div class="small text-start">' + sk.map(esc).join('<br>') + '</div>' : '' });
    load();
  });
}

$(document).on("click", ".btn-fix", function () { let id = parseInt($(this).data("id")); fix([id], `Fix row #${id}?`); });
$("#btnFixAll").on("click", () => { let ids = shown().filter(r => r.can_fix).map(r => r.id); if (ids.length) fix(ids, `Fix ${ids.length} row(s)?`); });
let dups = [];
function loadDup() {
  $.getJSON("allocation_tray_fix.php", { action: "dup_list" }, res => {
    dups = (res && res.groups) || [];
    $("#btnDupAll").prop("disabled", !dups.length).html(`<i class="fa fa-check-double"></i> Close All Extra Copies (${dups.length})`);
    if (!dups.length) { $("#tbDup").html('<tr><td colspan="8" class="text-center py-3 good"><i class="fa fa-circle-check"></i> No duplicate allocations.</td></tr>'); return; }
    $("#tbDup").html(dups.map(g => `<tr>
      <td class="fw-bold">${esc(g.psono)}</td><td class="font-monospace">${esc(g.batch)}</td><td>${esc(g.product)}</td>
      <td class="text-end">${Number(g.qty).toLocaleString()}</td><td>${esc(g.status)}</td>
      <td>${g.ids.map(id => id === g.keep ? `<b class="good">#${id} keep</b>` : `<span class="bad">#${id}</span>`).join(', ')}</td>
      <td class="small text-muted">${esc(g.created)}</td>
      <td><button class="btn btn-sm btn-success py-0 btn-dup" data-keep="${g.keep}"><i class="fa fa-check"></i> Close extra</button></td>
    </tr>`).join(''));
  });
}
function closeDup(keeps, label) {
  Swal.fire({ title: label, html: 'Extra copies will be closed (tedit = 1, status cancel). The newest row of each order is kept. Nothing is deleted.',
    icon: 'question', showCancelButton: true, confirmButtonText: 'Yes, close', confirmButtonColor: '#15803d',
    showLoaderOnConfirm: true, allowOutsideClick: () => !Swal.isLoading(),
    preConfirm: () => $.post("allocation_tray_fix.php", { action: "dup_close", keep_ids: JSON.stringify(keeps) }, null, "json")
      .then(r => { if (!r || r.status !== "success") { Swal.showValidationMessage(r && r.message || 'Could not close'); return false; } return r; })
      .catch(() => { Swal.showValidationMessage('Server error'); return false; })
  }).then(r => { if (!r.isConfirmed || !r.value) return; Swal.fire({ icon: 'success', title: r.value.message }); loadDup(); load(); });
}
$(document).on("click", ".btn-dup", function () { closeDup([parseInt($(this).data("keep"))], "Close extra copies of this allocation?"); });
$("#btnDupAll").on("click", () => { if (dups.length) closeDup(dups.map(g => g.keep), `Close extra copies in ${dups.length} order(s)?`); });
$("#btnReload").on("click", () => { load(); loadDup(); loadLink(); loadOpen(); loadInv(); });

// shared confirm + post for the two old-data sections
function postFix(action, ids, title, html, after) {
  Swal.fire({ title, html, icon: 'question', showCancelButton: true, confirmButtonText: 'Yes', confirmButtonColor: '#15803d',
    showLoaderOnConfirm: true, allowOutsideClick: () => !Swal.isLoading(),
    preConfirm: () => $.post("allocation_tray_fix.php", { action, ids: JSON.stringify(ids) }, null, "json")
      .then(r => { if (!r || r.status !== "success") { Swal.showValidationMessage(r && r.message || 'Could not save'); return false; } return r; })
      .catch(() => { Swal.showValidationMessage('Server error'); return false; })
  }).then(r => { if (!r.isConfirmed || !r.value) return; Swal.fire({ icon: 'success', title: r.value.message }); after(); });
}

let openRows = [];
function loadOpen() {
  $.getJSON("allocation_tray_fix.php", { action: "open_list" }, res => {
    openRows = (res && res.rows) || [];
    let ok = openRows.filter(r => r.can_close);
    $("#btnOpenAll").prop("disabled", !ok.length).html(`<i class="fa fa-check-double"></i> Close All (${ok.length})`);
    if (!openRows.length) { $("#tbOpen").html('<tr><td colspan="9" class="text-center py-3 good"><i class="fa fa-circle-check"></i> No allocations left open.</td></tr>'); return; }
    $("#tbOpen").html(openRows.map(r => `<tr>
      <td class="text-muted">#${r.id}</td><td class="fw-bold">${esc(r.psono)}</td><td class="font-monospace">${esc(r.batch)}</td>
      <td>${esc(r.product)}</td><td class="text-end">${Number(r.qty).toLocaleString()}</td><td>${esc(r.status)}</td>
      <td class="small">${esc(r.order_lines || '-')}</td><td class="small text-muted">${esc(r.created)}</td>
      <td>${r.can_close ? `<button class="btn btn-sm btn-success py-0 btn-open" data-id="${r.id}"><i class="fa fa-check"></i> Close</button>`
                        : `<span class="text-danger small">${r.loaded} tray(s) loaded, check</span>`}</td>
    </tr>`).join(''));
  });
}
const closeOpen = (ids, t) => postFix("open_close", ids, t, 'These allocation rows will be closed (tedit = 1, status cancel). Nothing is deleted.', () => { loadOpen(); load(); loadDup(); });
$(document).on("click", ".btn-open", function () { let id = parseInt($(this).data("id")); closeOpen([id], `Close row #${id}?`); });
$("#btnOpenAll").on("click", () => { let ids = openRows.filter(r => r.can_close).map(r => r.id); if (ids.length) closeOpen(ids, `Close ${ids.length} row(s)?`); });

let invRows = [];
function loadInv() {
  $.getJSON("allocation_tray_fix.php", { action: "inv_list" }, res => {
    invRows = (res && res.rows) || [];
    $("#btnInvAll").prop("disabled", !invRows.length).html(`<i class="fa fa-check-double"></i> Fix All (${invRows.length})`);
    if (!invRows.length) { $("#tbInv").html('<tr><td colspan="8" class="text-center py-3 good"><i class="fa fa-circle-check"></i> All invoice products match the allocation.</td></tr>'); return; }
    $("#tbInv").html(invRows.map(r => `<tr>
      <td class="text-muted">#${r.id}</td><td class="fw-bold">${esc(r.psono)}</td><td>${esc(r.invoiceno)}</td><td class="font-monospace">${esc(r.batch)}</td>
      <td class="text-end">${Number(r.qty).toLocaleString()}</td><td>${esc(r.status)}</td>
      <td><span class="bad">${esc(r.inv_product)}</span> → <span class="good">${esc(r.alloc_product)}</span></td>
      <td><button class="btn btn-sm btn-success py-0 btn-inv" data-id="${r.id}"><i class="fa fa-check"></i> Fix</button></td>
    </tr>`).join(''));
  });
}
const fixInv = (ids, t) => postFix("inv_fix", ids, t, "Invoice line product will be set to the allocated batch's product. Quantity, rate and amount stay the same.", loadInv);
$(document).on("click", ".btn-inv", function () { let id = parseInt($(this).data("id")); fixInv([id], `Fix invoice line #${id}?`); });
$("#btnInvAll").on("click", () => { if (invRows.length) fixInv(invRows.map(r => r.id), `Fix ${invRows.length} invoice line(s)?`); });
loadOpen();
loadInv();
loadDup();
function loadLink() {
  $.getJSON("allocation_tray_fix.php", { action: "link_list" }, res => {
    let rows = (res && res.rows) || [];
    if (!rows.length) { $("#tbLink").html('<tr><td colspan="8" class="text-center py-3 good"><i class="fa fa-circle-check"></i> All open allocations are linked.</td></tr>'); return; }
    $("#tbLink").html(rows.map(r => `<tr>
      <td class="text-muted">#${r.id}</td><td class="fw-bold">${esc(r.psono)}</td><td>${esc(r.product_name)}</td>
      <td class="font-monospace">${esc(r.allocated_stockorderno || r.stockorderno)}</td>
      <td class="text-end">${Number(r.consumed_qty).toLocaleString()}</td><td>${esc(r.status)}</td>
      <td><select class="form-select form-select-sm link-sel" data-poc="${r.id}"><option value="">— pick line —</option>${(r.lines || []).map(l =>
        `<option value="${l.id}">#${l.id} · ${esc(l.deliverydate || '-')} · ${Number(l.quantity).toLocaleString()} · ${esc(l.stockorder_no || '-')}</option>`).join('')}</select></td>
      <td><button class="btn btn-sm btn-success py-0 btn-link-save" data-poc="${r.id}"><i class="fa fa-link"></i> Link</button></td>
    </tr>`).join(''));
  });
}
$(document).on("click", ".btn-link-save", function () {
  let poc = $(this).data("poc"), soi = $(`.link-sel[data-poc="${poc}"]`).val();
  if (!soi) { Swal.fire('Pick a line', 'Choose the order line first.', 'info'); return; }
  $.post("allocation_tray_fix.php", { action: "link_save", poc_id: poc, soi_id: soi }, null, "json").done(r => {
    if (!r || r.status !== 'success') { Swal.fire('Not linked', (r && r.message) || 'Error', 'error'); return; }
    Swal.fire({ icon: 'success', title: r.message, timer: 1500, showConfirmButton: false }); loadLink();
  });
});
loadLink();
$("#q").on("input", render);
load();
</script>
</body>
</html>
