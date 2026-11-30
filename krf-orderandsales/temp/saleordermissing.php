<?php
/**
 * Missing Confirmed Sales Order Items Auditor & Data Correction Module
 * Location: /krf-orderandsales/temp/saleordermissing.php
 * 
 * Identifies any product that has Confirmed status in krf_provisional_sales_order_items
 * but is missing in 'krf_sales_order_items' and/or 'krf_productionorder_consumed'.
 * Provides an interactive grid and 1-click/bulk insertion options for data correction.
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}

// Database Connection
if (file_exists(__DIR__ . '/../../connection.php')) {
    require_once __DIR__ . '/../../connection.php';
} elseif (file_exists('../../connection.php')) {
    require_once '../../connection.php';
} else {
    require_once 'connection.php';
}

$db = (isset($krfconn) && $krfconn instanceof mysqli) ? $krfconn : $conn;
$loginname = $_SESSION['loginname'] ?? 'Admin Audit';
$loginid = $_SESSION['loginid'] ?? 1;

// -------------------------------------------------------------------------
// HELPER FUNCTIONS FOR INSERTION & SYNC
// -------------------------------------------------------------------------

/**
 * Generate a unique sales order number (KF-CS-XXXX)
 */
function generateUniqueSono($db) {
    do {
        $sono = 'KF-CS-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        $chk = $db->query("SELECT id FROM krf_sales_order WHERE sono = '$sono'");
    } while ($chk && $chk->num_rows > 0);
    return $sono;
}

/**
 * Ensure Sales Order Header exists for the given PSONO
 */
function ensureSalesOrderExists($db, $psono, $loginname = 'Admin Audit') {
    $psono = trim($psono);
    $st = $db->prepare("SELECT sono, id, status, total_amount, grand_total FROM krf_sales_order WHERE psono = ? LIMIT 1");
    $st->bind_param("s", $psono);
    $st->execute();
    $res = $st->get_result();
    if ($res && $res->num_rows > 0) {
        $row = $res->fetch_assoc();
        $st->close();
        return ['status' => 'exists', 'sono' => $row['sono'], 'so_id' => $row['id']];
    }
    $st->close();

    // Fetch provisional sales order details
    $pStmt = $db->prepare("SELECT * FROM krf_provisional_sales_order WHERE psono = ? LIMIT 1");
    $pStmt->bind_param("s", $psono);
    $pStmt->execute();
    $pRes = $pStmt->get_result();
    if (!$pRes || $pRes->num_rows === 0) {
        $pStmt->close();
        throw new Exception("Provisional sales order '$psono' not found in krf_provisional_sales_order.");
    }
    $pso = $pRes->fetch_assoc();
    $pStmt->close();

    $sono = generateUniqueSono($db);
    $companyid = intval($pso['companyid'] ?? 0);
    $subcompanyid = intval($pso['subcompanyid'] ?? 0);
    $projectid = intval($pso['projectid'] ?? 0);
    $clientid = (string)($pso['clientid'] ?? '');
    $clientname = (string)($pso['clientname'] ?? '');
    $emailid = (string)($pso['emailid'] ?? '');
    $address = (string)($pso['address'] ?? '');
    $delivery_address = (string)($pso['delivery_address'] ?? '');
    $districtname = (string)($pso['districtname'] ?? '');
    $statename = (string)($pso['statename'] ?? '');
    $mobileno = (string)($pso['mobileno'] ?? '');
    $payment_terms = (string)($pso['payment_terms'] ?? '');
    $remarks = (string)($pso['remarks'] ?? '');

    $ins = $db->prepare("
        INSERT INTO krf_sales_order (
            sono, psono, companyid, subcompanyid, projectid, clientid, clientname,
            emailid, address, delivery_address, districtname, statename, mobileno,
            payment_terms, remarks, total_amount, grand_total, status, created_by, created_at, updated_at
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?, ?,
            ?, ?, 0.00, 0.00, 'Confirmed', ?, NOW(), NOW()
        )
    ");
    if (!$ins) {
        throw new Exception("Prepare failed for krf_sales_order: " . $db->error);
    }

    $ins->bind_param(
        "ssiiisssssssssss",
        $sono,
        $psono,
        $companyid,
        $subcompanyid,
        $projectid,
        $clientid,
        $clientname,
        $emailid,
        $address,
        $delivery_address,
        $districtname,
        $statename,
        $mobileno,
        $payment_terms,
        $remarks,
        $loginname
    );
    $ins->execute();
    $soId = $ins->insert_id;
    $ins->close();

    return ['status' => 'created', 'sono' => $sono, 'so_id' => $soId];
}

/**
 * Recalculate Sales Order Header Totals from items
 */
function recalculateSalesOrderTotals($db, $sono, $loginname = 'Admin Audit') {
    $sono = trim($sono);
    if (empty($sono)) return;
    $totStmt = $db->prepare("SELECT IFNULL(SUM(amount), 0) AS total_items FROM krf_sales_order_items WHERE sono = ? AND IFNULL(tedit, '') = ''");
    $totStmt->bind_param("s", $sono);
    $totStmt->execute();
    $res = $totStmt->get_result()->fetch_assoc();
    $itemsTotal = floatval($res['total_items'] ?? 0);
    $totStmt->close();

    $up = $db->prepare("UPDATE krf_sales_order SET total_amount = ?, grand_total = ?, updated_at = NOW(), updated_by = ? WHERE sono = ?");
    if ($up) {
        $up->bind_param("ddss", $itemsTotal, $itemsTotal, $loginname, $sono);
        $up->execute();
        $up->close();
    }
}

/**
 * Insert a Provisional Item into krf_sales_order_items
 */
function insertMissingSalesOrderItem($db, $psoi_id, $overrideData = [], $loginname = 'Admin Audit') {
    $psoi_id = intval($psoi_id);
    $stmt = $db->prepare("SELECT * FROM krf_provisional_sales_order_items WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $psoi_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if (!$res || $res->num_rows === 0) {
        $stmt->close();
        throw new Exception("Provisional sales item #$psoi_id not found.");
    }
    $psoi = $res->fetch_assoc();
    $stmt->close();

    $psono = trim((string)$psoi['psono']);
    $productId = trim((string)$psoi['product_id']);
    $stockorder_no = isset($overrideData['stockorder_no']) ? trim((string)$overrideData['stockorder_no']) : trim((string)($psoi['stockorder_no'] ?? ''));
    $qty = (isset($overrideData['quantity']) && is_numeric($overrideData['quantity']) && $overrideData['quantity'] > 0)
        ? intval($overrideData['quantity']) : intval($psoi['quantity']);
    $rate = (isset($overrideData['rate']) && is_numeric($overrideData['rate']) && $overrideData['rate'] >= 0)
        ? floatval($overrideData['rate']) : floatval($psoi['rate']);
    $amount = round($qty * $rate, 2);
    $expDeliveryDate = !empty($overrideData['deliverydate'])
        ? date('Y-m-d', strtotime($overrideData['deliverydate']))
        : (!empty($psoi['expecteddeliverydate']) ? date('Y-m-d', strtotime($psoi['expecteddeliverydate'])) : date('Y-m-d'));
    $customRemark = isset($overrideData['remark']) && trim($overrideData['remark']) !== ''
        ? trim($overrideData['remark'])
        : 'Inserted via Missing Order Auditor for data correction';

    // 1. Check if item already exists in krf_sales_order_items
    $chkQuery = "SELECT id FROM krf_sales_order_items WHERE psono = ? AND IFNULL(tedit, '') = '' AND (";
    $chkParams = [$psono];
    $chkTypes = "s";
    if (!empty($stockorder_no)) {
        $chkQuery .= "stockorder_no = ? OR ";
        $chkParams[] = $stockorder_no;
        $chkTypes .= "s";
    }
    $chkQuery .= "(CAST(product_id AS CHAR) = ? AND deliverydate = ?)) LIMIT 1";
    $chkParams[] = $productId;
    $chkParams[] = $expDeliveryDate;
    $chkTypes .= "ss";

    $chk = $db->prepare($chkQuery);
    $chk->bind_param($chkTypes, ...$chkParams);
    $chk->execute();
    $chkRes = $chk->get_result();
    if ($chkRes && $chkRes->num_rows > 0) {
        $existing = $chkRes->fetch_assoc();
        $chk->close();
        return [
            'status' => 'already_exists',
            'message' => "Sales order item already exists for PSONO $psono (ID #{$existing['id']}).",
            'soi_id' => $existing['id']
        ];
    }
    $chk->close();

    // 2. Ensure Sales Order Header exists
    $soInfo = ensureSalesOrderExists($db, $psono, $loginname);
    $sono = $soInfo['sono'];

    // 3. Prepare figures & shifting qty (1 bonus plant per 126 tray = CEIL(quantity / 125))
    $shiftingqty = intval(ceil($qty / 125));
    $taxableAmount = round($amount, 2);
    $roundoff = floatval($psoi['roundoffamount'] ?? 0);
    $cgstP = floatval($psoi['cgst_percent'] ?? 0);
    $cgstA = floatval($psoi['cgst_amount'] ?? 0);
    $sgstP = floatval($psoi['sgst_percent'] ?? 0);
    $sgstA = floatval($psoi['sgst_amount'] ?? 0);
    $igstP = floatval($psoi['igst_percent'] ?? 0);
    $igstA = floatval($psoi['igst_amount'] ?? 0);
    $discP = floatval($psoi['discount_percent'] ?? 0);
    $discA = floatval($psoi['discount_amount'] ?? 0);
    $freight = floatval($psoi['freight_charges'] ?? 0);
    $projectid = intval($psoi['projectid'] ?? 0);
    $clientid = (string)($psoi['clientid'] ?? '');
    $sku = (string)($psoi['product_sku'] ?? '');
    $prodName = (string)($psoi['product_name'] ?? '');

    // 4. Insert into krf_sales_order_items
    $ins = $db->prepare("
        INSERT INTO krf_sales_order_items (
            sono, psono, projectid, clientid, product_sku, product_id, product_name,
            quantity, rate, taxableamount, cgst_percent, cgst_amount, sgst_percent, sgst_amount,
            igst_percent, igst_amount, discount_percent, discount_amount, freight_charges,
            tax_amount, amount, roundoffamount, deliverydate, created_by, status,
            stockorder_no, isshifted, shiftingqty, remark, updateamended
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?,
            0.00, ?, ?, ?, ?, 'Confirmed',
            ?, 'yes', ?, ?, NOW()
        )
    ");
    if (!$ins) {
        throw new Exception("Prepare failed for krf_sales_order_items: " . $db->error);
    }

    $ins->bind_param(
        "ssissssidddddddddddddsssis",
        $sono,
        $psono,
        $projectid,
        $clientid,
        $sku,
        $productId,
        $prodName,
        $qty,
        $rate,
        $taxableAmount,
        $cgstP,
        $cgstA,
        $sgstP,
        $sgstA,
        $igstP,
        $igstA,
        $discP,
        $discA,
        $freight,
        $amount,
        $roundoff,
        $expDeliveryDate,
        $loginname,
        $stockorder_no,
        $shiftingqty,
        $customRemark
    );
    $ins->execute();
    $newSoiId = $ins->insert_id;
    $ins->close();

    // 5. Recalculate header totals
    recalculateSalesOrderTotals($db, $sono, $loginname);

    return [
        'status' => 'success',
        'message' => "Successfully inserted into Sales Order Items (SOI #$newSoiId, SO #$sono)!",
        'soi_id' => $newSoiId,
        'sono' => $sono,
        'so_created' => ($soInfo['status'] === 'created')
    ];
}

/**
 * Insert a Provisional Item into krf_productionorder_consumed
 */
function insertMissingProductionOrderConsumed($db, $psoi_id, $overrideData = [], $loginname = 'Admin Audit') {
    $psoi_id = intval($psoi_id);
    $stmt = $db->prepare("SELECT * FROM krf_provisional_sales_order_items WHERE id = ? LIMIT 1");
    $stmt->bind_param("i", $psoi_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if (!$res || $res->num_rows === 0) {
        $stmt->close();
        throw new Exception("Provisional sales item #$psoi_id not found.");
    }
    $psoi = $res->fetch_assoc();
    $stmt->close();

    $psono = trim((string)$psoi['psono']);
    $rawPid = trim((string)$psoi['product_id']);
    $prodName = (string)($psoi['product_name'] ?? '');
    $isBoxCharge = ($rawPid === 'BOX_PACKING' || stripos($prodName, 'Box Packing Charges') !== false || stripos($rawPid, 'BOX') !== false);
    
    $stockorder_no = isset($overrideData['stockorder_no']) ? trim((string)$overrideData['stockorder_no']) : trim((string)($psoi['stockorder_no'] ?? ''));
    if ($isBoxCharge && empty($stockorder_no)) {
        $stockorder_no = 'BOX_PACKING';
    }

    $qty = (isset($overrideData['quantity']) && is_numeric($overrideData['quantity']) && $overrideData['quantity'] > 0)
        ? intval($overrideData['quantity']) : intval($psoi['quantity']);
    $numericPid = is_numeric($rawPid) ? intval($rawPid) : 0;
    $projectid = intval($psoi['projectid'] ?? 0);
    $customRemark = isset($overrideData['remark']) && trim($overrideData['remark']) !== ''
        ? trim($overrideData['remark'])
        : 'Inserted via Missing Order Auditor for data correction';

    // 1. Check if already exists in krf_productionorder_consumed
    if ($isBoxCharge) {
        $chk = $db->prepare("SELECT id FROM krf_productionorder_consumed WHERE psono = ? AND IFNULL(tedit, '') = '' AND (product_id = 0 OR stockorderno = 'BOX_PACKING' OR product_name LIKE '%Box Packing%') LIMIT 1");
        $chk->bind_param("s", $psono);
    } elseif (!empty($stockorder_no)) {
        $chk = $db->prepare("SELECT id FROM krf_productionorder_consumed WHERE psono = ? AND IFNULL(tedit, '') = '' AND (stockorderno = ? OR original_stockorder_no = ? OR allocated_stockorderno = ?) LIMIT 1");
        $chk->bind_param("ssss", $psono, $stockorder_no, $stockorder_no, $stockorder_no);
    } else {
        $chk = $db->prepare("SELECT id FROM krf_productionorder_consumed WHERE psono = ? AND IFNULL(tedit, '') = '' AND product_id = ? LIMIT 1");
        $chk->bind_param("si", $psono, $numericPid);
    }
    $chk->execute();
    $chkRes = $chk->get_result();
    if ($chkRes && $chkRes->num_rows > 0) {
        $existing = $chkRes->fetch_assoc();
        $chk->close();
        return [
            'status' => 'already_exists',
            'message' => "Consumed production record already exists for PSONO $psono (POC ID #{$existing['id']}).",
            'poc_id' => $existing['id']
        ];
    }
    $chk->close();

    // 2. Lookup SONO if present in krf_sales_order or krf_sales_order_items
    $sono = '';
    $chkSo = $db->query("SELECT sono FROM krf_sales_order WHERE psono = '" . $db->real_escape_string($psono) . "' LIMIT 1");
    if ($chkSo && $r = $chkSo->fetch_assoc()) {
        $sono = $r['sono'];
    } else {
        $chkSoi = $db->query("SELECT sono FROM krf_sales_order_items WHERE psono = '" . $db->real_escape_string($psono) . "' AND sono IS NOT NULL AND sono != '' LIMIT 1");
        if ($chkSoi && $r = $chkSoi->fetch_assoc()) {
            $sono = $r['sono'];
        }
    }

    // 3. Insert into krf_productionorder_consumed
    $ins = $db->prepare("
        INSERT INTO krf_productionorder_consumed (
            psono, sono, stockorderno, original_stockorder_no, product_id, product_name,
            consumed_qty, original_orderqty, wastage_qty, projectid, confirmstatus, status,
            remark, created_by, extraqtyforshifting, created_at, updated_at
        ) VALUES (
            ?, ?, ?, ?, ?, ?,
            ?, ?, 0.000, ?, 'Confirmed', 'pending',
            ?, ?, 0, NOW(), NOW()
        )
    ");
    if (!$ins) {
        throw new Exception("Prepare failed for krf_productionorder_consumed: " . $db->error);
    }

    $cQty = floatval($qty);
    $origQty = intval($qty);

    $ins->bind_param(
        "ssssisddiss",
        $psono,
        $sono,
        $stockorder_no,
        $stockorder_no,
        $numericPid,
        $prodName,
        $cQty,
        $origQty,
        $projectid,
        $customRemark,
        $loginname
    );
    $ins->execute();
    $newPocId = $ins->insert_id;
    $ins->close();

    return [
        'status' => 'success',
        'message' => "Successfully inserted into Consumed Production Stock (POC #$newPocId)!",
        'poc_id' => $newPocId,
        'sono' => $sono
    ];
}

// -------------------------------------------------------------------------
// AJAX ENDPOINT HANDLER
// -------------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action'])) {
    while (ob_get_level()) {
        ob_end_clean();
    }
    ob_start();
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'];

    try {
        if ($action === 'insert_soi') {
            $psoi_id = intval($_POST['psoi_id'] ?? 0);
            if ($psoi_id <= 0) throw new Exception("Invalid provisional item ID.");
            $res = insertMissingSalesOrderItem($db, $psoi_id, $_POST, $loginname);
            ob_clean();
            echo json_encode(['success' => true] + $res);
            exit;
        }

        if ($action === 'insert_poc') {
            $psoi_id = intval($_POST['psoi_id'] ?? 0);
            if ($psoi_id <= 0) throw new Exception("Invalid provisional item ID.");
            $res = insertMissingProductionOrderConsumed($db, $psoi_id, $_POST, $loginname);
            ob_clean();
            echo json_encode(['success' => true] + $res);
            exit;
        }

        if ($action === 'insert_both') {
            $psoi_id = intval($_POST['psoi_id'] ?? 0);
            if ($psoi_id <= 0) throw new Exception("Invalid provisional item ID.");
            
            $db->begin_transaction();
            try {
                $soiRes = insertMissingSalesOrderItem($db, $psoi_id, $_POST, $loginname);
                $pocRes = insertMissingProductionOrderConsumed($db, $psoi_id, $_POST, $loginname);
                $db->commit();

                ob_clean();
                echo json_encode([
                    'success' => true,
                    'message' => "Successfully inserted into both Sales Order Items and Consumed Stock!",
                    'soi' => $soiRes,
                    'poc' => $pocRes
                ]);
            } catch (Throwable $e) {
                $db->rollback();
                throw $e;
            }
            exit;
        }

        if ($action === 'bulk_insert') {
            $itemsJson = $_POST['items'] ?? '[]';
            $items = json_decode($itemsJson, true);
            if (!is_array($items) || empty($items)) {
                throw new Exception("No items provided for bulk insertion.");
            }

            $successCount = 0;
            $alreadyCount = 0;
            $errors = [];

            foreach ($items as $entry) {
                $psoi_id = intval($entry['psoi_id'] ?? 0);
                $target = trim($entry['target'] ?? 'both'); // 'soi', 'poc', 'both', 'missing'
                $missingSoi = !empty($entry['missing_soi']);
                $missingPoc = !empty($entry['missing_poc']);

                if ($psoi_id <= 0) continue;

                try {
                    $needSoi = ($target === 'both' || $target === 'soi' || ($target === 'missing' && $missingSoi));
                    $needPoc = ($target === 'both' || $target === 'poc' || ($target === 'missing' && $missingPoc));

                    if ($needSoi) {
                        $soiRes = insertMissingSalesOrderItem($db, $psoi_id, [], $loginname);
                        if ($soiRes['status'] === 'success') $successCount++;
                        elseif ($soiRes['status'] === 'already_exists') $alreadyCount++;
                    }

                    if ($needPoc) {
                        $pocRes = insertMissingProductionOrderConsumed($db, $psoi_id, [], $loginname);
                        if ($pocRes['status'] === 'success') $successCount++;
                        elseif ($pocRes['status'] === 'already_exists') $alreadyCount++;
                    }
                } catch (Throwable $e) {
                    $errors[] = "Item #$psoi_id: " . $e->getMessage();
                }
            }

            ob_clean();
            echo json_encode([
                'success' => true,
                'success_count' => $successCount,
                'already_count' => $alreadyCount,
                'error_count' => count($errors),
                'errors' => $errors,
                'message' => "Bulk operation finished! $successCount inserts performed, $alreadyCount already present, " . count($errors) . " errors."
            ]);
            exit;
        }

        throw new Exception("Unknown action: $action");
    } catch (Throwable $e) {
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

// -------------------------------------------------------------------------
// DATA RETRIEVAL (FAST IN-MEMORY INDEXING)
// -------------------------------------------------------------------------
$t0 = microtime(true);

// 1. Fetch Provisional Sales Order Headers
$parentOrders = [];
$res = $db->query("SELECT psono, clientid, clientname, mobileno, districtname, statename, created_at, status, payment_terms FROM krf_provisional_sales_order WHERE psono IS NOT NULL AND psono != ''");
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $parentOrders[trim($r['psono'])] = $r;
    }
}

// 2. Fetch Sales Order Headers
$salesOrders = [];
$res = $db->query("SELECT id, sono, psono, clientid, clientname, status, total_amount, grand_total, created_at FROM krf_sales_order WHERE psono IS NOT NULL AND psono != ''");
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $salesOrders[trim($r['psono'])] = $r;
    }
}

// 3. Fetch Sales Order Items
$soiByPsoStock = [];
$soiByPsoProdDate = [];
$soiByPsoProd = [];
$res = $db->query("SELECT id, sono, psono, stockorder_no, product_id, product_name, quantity, rate, amount, deliverydate, status, isshifted, shiftingqty, remark FROM krf_sales_order_items WHERE psono IS NOT NULL AND psono != '' AND IFNULL(tedit, '') = ''");
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $p = trim($r['psono']);
        $stk = trim((string)($r['stockorder_no'] ?? ''));
        $pid = trim((string)($r['product_id'] ?? ''));
        $dt = trim((string)($r['deliverydate'] ?? ''));
        if ($stk !== '') {
            $soiByPsoStock[$p . '___' . $stk][] = $r;
        }
        if ($pid !== '') {
            $soiByPsoProd[$p . '___' . $pid][] = $r;
            if ($dt !== '') {
                $soiByPsoProdDate[$p . '___' . $pid . '___' . $dt][] = $r;
            }
        }
    }
}

// 4. Fetch Production Order Consumed Records
$pocByPsoStock = [];
$pocByPsoProd = [];
$res = $db->query("SELECT id, psono, sono, stockorderno, original_stockorder_no, allocated_stockorderno, product_id, product_name, consumed_qty, confirmstatus, status, remark FROM krf_productionorder_consumed WHERE psono IS NOT NULL AND psono != '' AND IFNULL(tedit, '') = ''");
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $p = trim($r['psono']);
        $stk1 = trim((string)($r['stockorderno'] ?? ''));
        $stk2 = trim((string)($r['original_stockorder_no'] ?? ''));
        $stk3 = trim((string)($r['allocated_stockorderno'] ?? ''));
        $pid = trim((string)($r['product_id'] ?? ''));
        if ($stk1 !== '') $pocByPsoStock[$p . '___' . $stk1][] = $r;
        if ($stk2 !== '' && $stk2 !== $stk1) $pocByPsoStock[$p . '___' . $stk2][] = $r;
        if ($stk3 !== '' && $stk3 !== $stk1 && $stk3 !== $stk2) $pocByPsoStock[$p . '___' . $stk3][] = $r;
        if ($pid !== '') $pocByPsoProd[$p . '___' . $pid][] = $r;
    }
}

// 5. Query Provisional Items with Confirmed Status
$missingGrid = [];
$stats = [
    'total_missing' => 0,
    'missing_soi' => 0,
    'missing_poc' => 0,
    'missing_both' => 0,
    'total_qty' => 0,
    'total_amount' => 0.0,
    'orders_count' => []
];

$res = $db->query("
    SELECT psoi.* 
    FROM krf_provisional_sales_order_items psoi
    WHERE (psoi.status = 'Confirmed' OR psoi.status IS NULL OR psoi.status = '')
      AND IFNULL(psoi.status, '') != 'Cancelled'
      AND IFNULL(psoi.tedit, '') = ''
    ORDER BY psoi.psono DESC, psoi.id ASC
");

if ($res) {
    while ($item = $res->fetch_assoc()) {
        $p = trim($item['psono']);
        $parent = $parentOrders[$p] ?? null;
        $parentStatus = $parent ? trim((string)$parent['status']) : '';
        $itemStatus = trim((string)($item['status'] ?? ''));

        // Identify if confirmed
        $isConfirmed = ($itemStatus === 'Confirmed' || ($parentStatus === 'Confirmed' && $itemStatus !== 'Cancelled'));
        if (!$isConfirmed) {
            continue;
        }

        $stk = trim((string)($item['stockorder_no'] ?? ''));
        $pid = trim((string)($item['product_id'] ?? ''));
        $pname = trim((string)($item['product_name'] ?? ''));
        $dt = trim((string)($item['expecteddeliverydate'] ?? ''));

        // Match in Sales Order Items (SOI)
        $matchingSoi = null;
        if ($stk !== '' && isset($soiByPsoStock[$p . '___' . $stk])) {
            $matchingSoi = $soiByPsoStock[$p . '___' . $stk][0];
        } elseif ($dt !== '' && isset($soiByPsoProdDate[$p . '___' . $pid . '___' . $dt])) {
            $matchingSoi = $soiByPsoProdDate[$p . '___' . $pid . '___' . $dt][0];
        } elseif (isset($soiByPsoProd[$p . '___' . $pid])) {
            $matchingSoi = $soiByPsoProd[$p . '___' . $pid][0];
        }

        // Match in Production Order Consumed (POC)
        $matchingPoc = null;
        if ($stk !== '' && isset($pocByPsoStock[$p . '___' . $stk])) {
            $matchingPoc = $pocByPsoStock[$p . '___' . $stk][0];
        } else {
            $isBoxCharge = ($pid === 'BOX_PACKING' || $stk === 'BOX_PACKING' || stripos($pname, 'Box Packing Charges') !== false);
            if ($isBoxCharge) {
                if (isset($pocByPsoStock[$p . '___BOX_PACKING'])) {
                    $matchingPoc = $pocByPsoStock[$p . '___BOX_PACKING'][0];
                } elseif (isset($pocByPsoProd[$p . '___BOX_PACKING'])) {
                    $matchingPoc = $pocByPsoProd[$p . '___BOX_PACKING'][0];
                } elseif (isset($pocByPsoProd[$p . '___0'])) {
                    $matchingPoc = $pocByPsoProd[$p . '___0'][0];
                }
            } elseif ($pid !== '' && isset($pocByPsoProd[$p . '___' . $pid])) {
                $matchingPoc = $pocByPsoProd[$p . '___' . $pid][0];
            }
        }

        $isMissingSoi = ($matchingSoi === null);
        $isMissingPoc = ($matchingPoc === null);

        // Keep only if missing in SOI OR POC
        if ($isMissingSoi || $isMissingPoc) {
            $salesOrder = $salesOrders[$p] ?? null;
            $qty = intval($item['quantity']);
            $amt = floatval($item['amount']);

            $stats['total_missing']++;
            $stats['total_qty'] += $qty;
            $stats['total_amount'] += $amt;
            $stats['orders_count'][$p] = true;

            if ($isMissingSoi && $isMissingPoc) {
                $stats['missing_both']++;
                $stats['missing_soi']++;
                $stats['missing_poc']++;
                $typeClass = 'missing-both';
            } elseif ($isMissingSoi) {
                $stats['missing_soi']++;
                $typeClass = 'missing-soi';
            } else {
                $stats['missing_poc']++;
                $typeClass = 'missing-poc';
            }

            $missingGrid[] = [
                'item' => $item,
                'parent' => $parent,
                'sales_order' => $salesOrder,
                'soi' => $matchingSoi,
                'poc' => $matchingPoc,
                'missing_soi' => $isMissingSoi,
                'missing_poc' => $isMissingPoc,
                'type_class' => $typeClass
            ];
        }
    }
}
$t1 = microtime(true);
$loadTime = round($t1 - $t0, 3);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Missing Confirmed Order Items Auditor & Data Correction</title>
    
    <!-- Google Fonts & FontAwesome -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        :root {
            --bg-body: #090d16;
            --bg-card: #111827;
            --bg-card-alt: #1a2234;
            --border-color: #243046;
            --border-subtle: #1e293b;
            --text-main: #f8fafc;
            --text-muted: #94a3b8;
            --text-dim: #64748b;
            
            --primary: #3b82f6;
            --primary-hover: #2563eb;
            --primary-light: rgba(59, 130, 246, 0.12);

            --success: #10b981;
            --success-hover: #059669;
            --success-light: rgba(16, 185, 129, 0.12);

            --danger: #ef4444;
            --danger-hover: #dc2626;
            --danger-light: rgba(239, 68, 68, 0.15);

            --warning: #f59e0b;
            --warning-hover: #d97706;
            --warning-light: rgba(245, 158, 11, 0.14);

            --purple: #8b5cf6;
            --purple-light: rgba(139, 92, 246, 0.14);

            --info: #06b6d4;
            --info-light: rgba(6, 182, 212, 0.12);

            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.2), 0 2px 4px -1px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.3), 0 4px 6px -2px rgba(0, 0, 0, 0.15);
            --radius-md: 10px;
            --radius-lg: 14px;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--bg-body);
            color: var(--text-main);
            min-height: 100vh;
            padding: 24px 20px 80px;
            line-height: 1.5;
        }

        .container {
            max-width: 1750px;
            margin: 0 auto;
        }

        /* Top Bar */
        .top-navbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 24px;
            padding-bottom: 18px;
            border-bottom: 1px solid var(--border-color);
            flex-wrap: wrap;
            gap: 16px;
        }

        .brand-title {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .brand-icon {
            width: 46px;
            height: 46px;
            border-radius: var(--radius-md);
            background: linear-gradient(135deg, #ef4444 0%, #f97316 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 22px;
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.35);
        }

        .brand-title h1 {
            font-size: 22px;
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #ffffff;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .brand-title p {
            font-size: 13px;
            color: var(--text-muted);
            margin-top: 2px;
        }

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-size: 13px;
            font-weight: 600;
            padding: 8px 16px;
            border-radius: 8px;
            border: 1px solid transparent;
            cursor: pointer;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            line-height: 1.3;
        }

        .btn-primary {
            background-color: var(--primary);
            color: #ffffff;
            border-color: var(--primary);
        }
        .btn-primary:hover {
            background-color: var(--primary-hover);
        }

        .btn-success {
            background-color: var(--success);
            color: #ffffff;
            border-color: var(--success);
        }
        .btn-success:hover {
            background-color: var(--success-hover);
        }

        .btn-warning {
            background-color: var(--warning);
            color: #111827;
            border-color: var(--warning);
        }
        .btn-warning:hover {
            background-color: var(--warning-hover);
        }

        .btn-danger {
            background-color: var(--danger);
            color: #ffffff;
            border-color: var(--danger);
        }
        .btn-danger:hover {
            background-color: var(--danger-hover);
        }

        .btn-outline {
            background: transparent;
            border-color: var(--border-color);
            color: var(--text-muted);
        }
        .btn-outline:hover {
            background: var(--bg-card-alt);
            color: var(--text-main);
            border-color: #3b4d6e;
        }

        .btn-sm {
            padding: 5px 11px;
            font-size: 12px;
            border-radius: 6px;
        }

        /* Metric Summary Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }

        .stat-card {
            background-color: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            padding: 18px 20px;
            display: flex;
            align-items: center;
            gap: 16px;
            transition: transform 0.2s, border-color 0.2s;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            border-color: #3b4d6e;
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            flex-shrink: 0;
        }

        .icon-red { background: var(--danger-light); color: var(--danger); }
        .icon-blue { background: var(--primary-light); color: var(--primary); }
        .icon-amber { background: var(--warning-light); color: var(--warning); }
        .icon-purple { background: var(--purple-light); color: var(--purple); }
        .icon-green { background: var(--success-light); color: var(--success); }

        .stat-details h4 {
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--text-muted);
            margin-bottom: 4px;
        }

        .stat-details .stat-val {
            font-size: 24px;
            font-weight: 800;
            color: var(--text-main);
            line-height: 1.1;
        }

        .stat-details .stat-sub {
            font-size: 11px;
            color: var(--text-dim);
            margin-top: 4px;
        }

        /* Filter Controls */
        .toolbar {
            background-color: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            padding: 16px 20px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
        }

        .filter-tabs {
            display: flex;
            background: #0d131f;
            padding: 4px;
            border-radius: 10px;
            border: 1px solid var(--border-color);
            gap: 4px;
            flex-wrap: wrap;
        }

        .tab-btn {
            background: transparent;
            border: none;
            color: var(--text-muted);
            padding: 6px 14px;
            font-size: 12px;
            font-weight: 600;
            border-radius: 7px;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .tab-btn:hover {
            color: var(--text-main);
            background: rgba(255, 255, 255, 0.05);
        }

        .tab-btn.active {
            background: var(--primary);
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(59, 130, 246, 0.4);
        }

        .tab-badge {
            background: rgba(255, 255, 255, 0.2);
            color: inherit;
            padding: 1px 6px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 700;
        }

        .search-box {
            position: relative;
            min-width: 280px;
        }

        .search-box i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-dim);
            font-size: 14px;
        }

        .search-box input {
            width: 100%;
            padding: 8px 14px 8px 36px;
            background-color: #0d131f;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-main);
            font-size: 13px;
            outline: none;
            transition: border-color 0.2s;
        }

        .search-box input:focus {
            border-color: var(--primary);
        }

        .bulk-bar {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Table Card */
        .table-card {
            background-color: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            overflow: hidden;
            box-shadow: var(--shadow-md);
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        table.custom-grid {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
            text-align: left;
        }

        table.custom-grid th {
            background-color: #0e1524;
            color: var(--text-muted);
            font-weight: 700;
            text-transform: uppercase;
            font-size: 11px;
            letter-spacing: 0.05em;
            padding: 14px 16px;
            border-bottom: 1px solid var(--border-color);
            white-space: nowrap;
        }

        table.custom-grid td {
            padding: 14px 16px;
            border-bottom: 1px solid var(--border-subtle);
            vertical-align: middle;
            color: #e2e8f0;
        }

        table.custom-grid tr:hover td {
            background-color: rgba(255, 255, 255, 0.02);
        }

        tr.row-resolved td {
            opacity: 0.45;
            background-color: rgba(16, 185, 129, 0.03) !important;
            text-decoration: line-through;
        }

        /* Badges */
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 3px 8px;
            font-size: 11px;
            font-weight: 700;
            border-radius: 6px;
            letter-spacing: 0.02em;
            white-space: nowrap;
        }

        .badge-red { background: var(--danger-light); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.3); }
        .badge-green { background: var(--success-light); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.3); }
        .badge-amber { background: var(--warning-light); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.3); }
        .badge-blue { background: var(--primary-light); color: #60a5fa; border: 1px solid rgba(59, 130, 246, 0.3); }
        .badge-purple { background: var(--purple-light); color: #c084fc; border: 1px solid rgba(139, 92, 246, 0.3); }
        .badge-neutral { background: rgba(255, 255, 255, 0.07); color: #cbd5e1; border: 1px solid rgba(255, 255, 255, 0.12); }

        .mono {
            font-family: 'JetBrains Mono', monospace;
            font-size: 12px;
        }

        /* Order Info Block */
        .order-title {
            font-weight: 700;
            color: #ffffff;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .client-title {
            font-weight: 600;
            color: #ffffff;
        }

        .sub-text {
            font-size: 11px;
            color: var(--text-dim);
            margin-top: 2px;
        }

        /* Product Box */
        .product-name-txt {
            font-weight: 700;
            color: #f1f5f9;
            margin-bottom: 3px;
        }

        /* Action Buttons Group */
        .action-cell {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        /* Custom Checkbox */
        .custom-chk {
            width: 16px;
            height: 16px;
            cursor: pointer;
            accent-color: var(--primary);
        }

        /* Empty State */
        .empty-container {
            padding: 80px 20px;
            text-align: center;
        }
        .empty-icon {
            font-size: 54px;
            color: var(--success);
            margin-bottom: 16px;
            opacity: 0.9;
        }
        .empty-title {
            font-size: 20px;
            font-weight: 800;
            color: #ffffff;
            margin-bottom: 6px;
        }
        .empty-sub {
            color: var(--text-muted);
            font-size: 13px;
            max-width: 500px;
            margin: 0 auto;
        }

        /* Modal Styles */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.75);
            backdrop-filter: blur(4px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            padding: 20px;
        }

        .modal-card {
            background-color: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-lg);
            width: 100%;
            max-width: 650px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            overflow: hidden;
            animation: modalFadeIn 0.2s ease-out;
        }

        @keyframes modalFadeIn {
            from { opacity: 0; transform: scale(0.96); }
            to { opacity: 1; transform: scale(1); }
        }

        .modal-header {
            padding: 16px 22px;
            background-color: #0e1524;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .modal-header h3 {
            font-size: 16px;
            font-weight: 700;
            color: #ffffff;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .modal-close {
            background: none;
            border: none;
            color: var(--text-dim);
            font-size: 18px;
            cursor: pointer;
            transition: color 0.2s;
        }
        .modal-close:hover {
            color: #ffffff;
        }

        .modal-body {
            padding: 22px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 14px;
            margin-bottom: 16px;
        }

        .form-full {
            grid-column: span 2;
        }

        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: var(--text-muted);
            margin-bottom: 6px;
        }

        .form-control {
            width: 100%;
            padding: 8px 12px;
            background-color: #0d131f;
            border: 1px solid var(--border-color);
            border-radius: 7px;
            color: #ffffff;
            font-size: 13px;
            outline: none;
            transition: border-color 0.2s;
        }
        .form-control:focus {
            border-color: var(--primary);
        }

        .form-control[readonly] {
            background-color: #090e17;
            color: var(--text-dim);
            cursor: not-allowed;
        }

        .modal-footer {
            padding: 14px 22px;
            background-color: #0e1524;
            border-top: 1px solid var(--border-color);
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
        }

        /* Shimmer Loading */
        .loading-spin {
            animation: spin 1s linear infinite;
        }
        @keyframes spin { 100% { transform: rotate(360deg); } }
    </style>
</head>
<body>

<div class="container">
    <!-- Top Navbar -->
    <div class="top-navbar">
        <div class="brand-title">
            <div class="brand-icon">
                <i class="fa-solid fa-triangle-exclamation"></i>
            </div>
            <div>
                <h1>
                    Missing Sales Order Items Auditor
                    <span class="badge badge-amber"><i class="fa-solid fa-screwdriver-wrench"></i> Data Correction</span>
                </h1>
                <p>Audits confirmed items in Provisional Orders that are missing in Sales Order Items (<code class="mono">krf_sales_order_items</code>) and/or Consumed Stock (<code class="mono">krf_productionorder_consumed</code>).</p>
            </div>
        </div>

        <div class="nav-actions">
            <a href="../provisionalsaleorder_review.php" class="btn btn-outline btn-sm">
                <i class="fa-solid fa-list-check"></i> Provisional Review
            </a>
            <a href="../finalsaleorder_review.php" class="btn btn-outline btn-sm">
                <i class="fa-solid fa-file-invoice"></i> Final Orders
            </a>
            <a href="checkordercancel.php" class="btn btn-outline btn-sm">
                <i class="fa-solid fa-ban"></i> Cancel Auditor
            </a>
            <button onclick="location.reload()" class="btn btn-primary btn-sm">
                <i class="fa-solid fa-rotate"></i> Refresh Data
            </button>
        </div>
    </div>

    <!-- Summary Metrics -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon icon-red">
                <i class="fa-solid fa-layer-group"></i>
            </div>
            <div class="stat-details">
                <h4>Total Missing Items</h4>
                <div class="stat-val" id="stat-total-missing"><?= number_format($stats['total_missing']) ?></div>
                <div class="stat-sub">Across <?= count($stats['orders_count']) ?> confirmed provisional orders</div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon icon-blue">
                <i class="fa-solid fa-file-invoice"></i>
            </div>
            <div class="stat-details">
                <h4>Missing in Sales Items</h4>
                <div class="stat-val" id="stat-missing-soi"><?= number_format($stats['missing_soi']) ?></div>
                <div class="stat-sub"><code class="mono">krf_sales_order_items</code></div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon icon-amber">
                <i class="fa-solid fa-boxes-stacked"></i>
            </div>
            <div class="stat-details">
                <h4>Missing in Consumed Stock</h4>
                <div class="stat-val" id="stat-missing-poc"><?= number_format($stats['missing_poc']) ?></div>
                <div class="stat-sub"><code class="mono">krf_productionorder_consumed</code></div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon icon-purple">
                <i class="fa-solid fa-cubes"></i>
            </div>
            <div class="stat-details">
                <h4>Missing in Both Tables</h4>
                <div class="stat-val" id="stat-missing-both"><?= number_format($stats['missing_both']) ?></div>
                <div class="stat-sub">Requires dual insertion</div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon icon-green">
                <i class="fa-solid fa-indian-rupee-sign"></i>
            </div>
            <div class="stat-details">
                <h4>Missing Order Value</h4>
                <div class="stat-val">₹<?= number_format($stats['total_amount'], 2) ?></div>
                <div class="stat-sub"><?= number_format($stats['total_qty']) ?> Plants in total</div>
            </div>
        </div>
    </div>

    <!-- Toolbar Filters -->
    <div class="toolbar">
        <div class="filter-tabs">
            <button class="tab-btn active" onclick="setFilter('all', this)">
                <i class="fa-solid fa-list-ul"></i> All Missing
                <span class="tab-badge" id="badge-all"><?= count($missingGrid) ?></span>
            </button>
            <button class="tab-btn" onclick="setFilter('missing-soi', this)">
                <i class="fa-solid fa-file-circle-xmark"></i> Missing in SOI
                <span class="tab-badge"><?= $stats['missing_soi'] ?></span>
            </button>
            <button class="tab-btn" onclick="setFilter('missing-poc', this)">
                <i class="fa-solid fa-box-archive"></i> Missing in POC
                <span class="tab-badge"><?= $stats['missing_poc'] ?></span>
            </button>
            <button class="tab-btn" onclick="setFilter('missing-both', this)">
                <i class="fa-solid fa-arrows-split-up-and-left"></i> Missing in Both
                <span class="tab-badge"><?= $stats['missing_both'] ?></span>
            </button>
        </div>

        <div class="search-box">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input type="text" id="filterInput" placeholder="Filter by PSONO, SO#, Client, Product, Stock#..." onkeyup="filterGrid()">
        </div>

        <div class="bulk-bar">
            <button class="btn btn-outline btn-sm" onclick="exportToCsv()">
                <i class="fa-solid fa-file-csv"></i> Export CSV
            </button>
            <button class="btn btn-primary btn-sm" id="btnBulkSync" onclick="runBulkSync()" disabled>
                <i class="fa-solid fa-wand-magic-sparkles"></i> Auto-Fix Selected (<span id="selectedCount">0</span>)
            </button>
        </div>
    </div>

    <!-- Table Card -->
    <div class="table-card">
        <?php if (empty($missingGrid)): ?>
            <div class="empty-container">
                <div class="empty-icon"><i class="fa-solid fa-circle-check"></i></div>
                <div class="empty-title">All Confirmed Orders Fully In Sync!</div>
                <div class="empty-sub">Every product in confirmed provisional sales orders is accurately accounted for in both Sales Order Items (<code class="mono">krf_sales_order_items</code>) and Production Consumed Stock (<code class="mono">krf_productionorder_consumed</code>).</div>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="custom-grid" id="auditGrid">
                    <thead>
                        <tr>
                            <th style="width: 35px; text-align: center;">
                                <input type="checkbox" class="custom-chk" id="selectAllChk" onchange="toggleSelectAll(this)">
                            </th>
                            <th style="width: 45px; text-align: center;">#</th>
                            <th>Order Identifiers</th>
                            <th>Client Information</th>
                            <th>Product & Stock Order</th>
                            <th style="text-align: right;">Qty & Rate</th>
                            <th style="text-align: right;">Amount (₹)</th>
                            <th>Expected Delivery</th>
                            <th>Sales Items (SOI)</th>
                            <th>Consumed Stock (POC)</th>
                            <th style="text-align: center;">Actions for Correction</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($missingGrid as $idx => $row): 
                            $it = $row['item'];
                            $pso = $row['parent'];
                            $so = $row['sales_order'];
                            $soi = $row['soi'];
                            $poc = $row['poc'];
                            $psoiId = $it['id'];
                            $psono = $it['psono'];
                            $stk = trim((string)($it['stockorder_no'] ?? ''));
                            $pid = trim((string)($it['product_id'] ?? ''));
                            $pname = (string)($it['product_name'] ?? '');
                            $qty = intval($it['quantity']);
                            $rate = floatval($it['rate']);
                            $amt = floatval($it['amount']);
                            $delDate = !empty($it['expecteddeliverydate']) ? $it['expecteddeliverydate'] : '-';
                            $shiftingqty = ceil($qty / 125);
                            $searchHaystack = strtolower(implode(' ', [
                                $psono,
                                ($so['sono'] ?? ''),
                                ($pso['clientname'] ?? ''),
                                ($pso['mobileno'] ?? ''),
                                $pname,
                                $pid,
                                $stk,
                                $delDate
                            ]));
                        ?>
                        <tr class="grid-row <?= $row['type_class'] ?>" 
                            id="row-<?= $psoiId ?>"
                            data-psoi-id="<?= $psoiId ?>"
                            data-psono="<?= htmlspecialchars($psono) ?>"
                            data-product-id="<?= htmlspecialchars($pid) ?>"
                            data-product-name="<?= htmlspecialchars($pname) ?>"
                            data-stockorder-no="<?= htmlspecialchars($stk) ?>"
                            data-quantity="<?= $qty ?>"
                            data-rate="<?= $rate ?>"
                            data-amount="<?= $amt ?>"
                            data-deliverydate="<?= htmlspecialchars($delDate) ?>"
                            data-missing-soi="<?= $row['missing_soi'] ? '1' : '0' ?>"
                            data-missing-poc="<?= $row['missing_poc'] ? '1' : '0' ?>"
                            data-search="<?= htmlspecialchars($searchHaystack) ?>">
                            
                            <!-- Selection Checkbox -->
                            <td style="text-align: center;">
                                <input type="checkbox" class="custom-chk row-chk" 
                                       value="<?= $psoiId ?>"
                                       data-missing-soi="<?= $row['missing_soi'] ? '1' : '0' ?>"
                                       data-missing-poc="<?= $row['missing_poc'] ? '1' : '0' ?>"
                                       onchange="updateBulkState()">
                            </td>

                            <!-- Index # -->
                            <td style="text-align: center; color: var(--text-dim);" class="mono">
                                <?= $idx + 1 ?>
                            </td>

                            <!-- Order Identifiers -->
                            <td>
                                <div class="order-title">
                                    <span class="mono"><?= htmlspecialchars($psono) ?></span>
                                    <span class="badge badge-green">Confirmed</span>
                                </div>
                                <div class="sub-text">
                                    <?php if ($so && !empty($so['sono'])): ?>
                                        <span class="badge badge-blue mono"><i class="fa-solid fa-receipt"></i> SO: <?= htmlspecialchars($so['sono']) ?></span>
                                    <?php else: ?>
                                        <span class="badge badge-red"><i class="fa-solid fa-circle-exclamation"></i> No Sales Order</span>
                                    <?php endif; ?>
                                </div>
                                <div class="sub-text">
                                    <i class="fa-regular fa-clock"></i> <?= !empty($pso['created_at']) ? date('d M Y', strtotime($pso['created_at'])) : '-' ?>
                                </div>
                            </td>

                            <!-- Client Info -->
                            <td>
                                <div class="client-title"><?= htmlspecialchars($pso['clientname'] ?? 'Client ID: ' . ($it['clientid'] ?? '-')) ?></div>
                                <?php if (!empty($pso['mobileno'])): ?>
                                    <div class="sub-text"><i class="fa-solid fa-phone"></i> <?= htmlspecialchars($pso['mobileno']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($pso['districtname'])): ?>
                                    <div class="sub-text"><i class="fa-solid fa-location-dot"></i> <?= htmlspecialchars($pso['districtname']) ?>, <?= htmlspecialchars($pso['statename'] ?? '') ?></div>
                                <?php endif; ?>
                            </td>

                            <!-- Product & Stock Order -->
                            <td>
                                <div class="product-name-txt"><?= htmlspecialchars($pname) ?></div>
                                <div style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap;">
                                    <span class="badge badge-neutral">ID: <?= htmlspecialchars($pid) ?></span>
                                    <?php if (!empty($it['product_sku'])): ?>
                                        <span class="badge badge-neutral">SKU: <?= htmlspecialchars($it['product_sku']) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($stk)): ?>
                                        <span class="badge badge-purple mono"><i class="fa-solid fa-warehouse"></i> <?= htmlspecialchars($stk) ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- Qty & Rate -->
                            <td style="text-align: right;">
                                <div style="font-weight: 700; color: #ffffff;"><?= number_format($qty) ?></div>
                                <div class="sub-text">@ ₹<?= number_format($rate, 2) ?></div>
                                <div class="sub-text" title="1 bonus plant per 126 tray">Bonus: +<?= $shiftingqty ?></div>
                            </td>

                            <!-- Amount -->
                            <td style="text-align: right;">
                                <div style="font-weight: 800; color: #10b981; font-size: 14px;">₹<?= number_format($amt, 2) ?></div>
                                <div class="sub-text">Tax incl.</div>
                            </td>

                            <!-- Expected Delivery Date -->
                            <td>
                                <div style="font-weight: 600; color: #e2e8f0;"><?= date('d M Y', strtotime($delDate)) ?></div>
                                <div class="sub-text mono"><?= htmlspecialchars($delDate) ?></div>
                            </td>

                            <!-- Sales Order Items (SOI) Status -->
                            <td id="soi-status-<?= $psoiId ?>">
                                <?php if ($row['missing_soi']): ?>
                                    <span class="badge badge-red">
                                        <i class="fa-solid fa-xmark"></i> MISSING
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge-green">
                                        <i class="fa-solid fa-check"></i> Present (#<?= $soi['id'] ?>)
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Consumed Stock (POC) Status -->
                            <td id="poc-status-<?= $psoiId ?>">
                                <?php if ($row['missing_poc']): ?>
                                    <span class="badge badge-amber">
                                        <i class="fa-solid fa-xmark"></i> MISSING
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge-green">
                                        <i class="fa-solid fa-check"></i> Present (#<?= $poc['id'] ?>)
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Actions for Data Correction -->
                            <td style="text-align: center;">
                                <div class="action-cell" id="action-cell-<?= $psoiId ?>" style="justify-content: center;">
                                    <?php if ($row['missing_soi'] && $row['missing_poc']): ?>
                                        <button class="btn btn-success btn-sm" onclick="insertOne(<?= $psoiId ?>, 'both')" title="Insert into both SOI and POC">
                                            <i class="fa-solid fa-plus-circle"></i> Insert Both
                                        </button>
                                    <?php else: ?>
                                        <?php if ($row['missing_soi']): ?>
                                            <button class="btn btn-primary btn-sm" onclick="insertOne(<?= $psoiId ?>, 'soi')" title="Insert into Sales Order Items">
                                                <i class="fa-solid fa-file-invoice"></i> + Insert SOI
                                            </button>
                                        <?php endif; ?>

                                        <?php if ($row['missing_poc']): ?>
                                            <button class="btn btn-warning btn-sm" onclick="insertOne(<?= $psoiId ?>, 'poc')" title="Insert into Production Consumed Stock">
                                                <i class="fa-solid fa-warehouse"></i> + Insert POC
                                            </button>
                                        <?php endif; ?>
                                    <?php endif; ?>

                                    <button class="btn btn-outline btn-sm" onclick="openReviewModal(<?= $psoiId ?>)" title="Review or edit data before inserting">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Review & Edit Modal -->
<div class="modal-overlay" id="editModal">
    <div class="modal-card">
        <div class="modal-header">
            <h3><i class="fa-solid fa-pen-to-square" style="color: var(--primary);"></i> Review & Insert Item</h3>
            <button class="modal-close" onclick="closeReviewModal()">&times;</button>
        </div>
        <div class="modal-body">
            <form id="correctForm" onsubmit="event.preventDefault(); submitCustomInsert();">
                <input type="hidden" id="modalPsoiId" name="psoi_id">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label>Provisional Order (PSONO)</label>
                        <input type="text" id="modalPsono" class="form-control mono" readonly>
                    </div>
                    <div class="form-group">
                        <label>Product ID</label>
                        <input type="text" id="modalProductId" class="form-control mono" readonly>
                    </div>
                    <div class="form-group form-full">
                        <label>Product Name</label>
                        <input type="text" id="modalProductName" class="form-control" readonly>
                    </div>
                    <div class="form-group">
                        <label>Quantity (Plants)</label>
                        <input type="number" id="modalQuantity" name="quantity" class="form-control" required min="1" oninput="calculateModalAmount()">
                    </div>
                    <div class="form-group">
                        <label>Rate (₹ / Plant)</label>
                        <input type="number" step="0.01" id="modalRate" name="rate" class="form-control" required min="0" oninput="calculateModalAmount()">
                    </div>
                    <div class="form-group">
                        <label>Calculated Amount (₹)</label>
                        <input type="text" id="modalAmount" class="form-control" readonly>
                    </div>
                    <div class="form-group">
                        <label>Stock Order Number</label>
                        <input type="text" id="modalStockOrderNo" name="stockorder_no" class="form-control mono" placeholder="e.g. KFP9023">
                    </div>
                    <div class="form-group">
                        <label>Expected Delivery Date</label>
                        <input type="date" id="modalDeliveryDate" name="deliverydate" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>Target Tables for Insertion</label>
                        <select id="modalTarget" name="target" class="form-control">
                            <option value="both">Both Tables (SOI + POC)</option>
                            <option value="soi">Sales Order Items only (SOI)</option>
                            <option value="poc">Consumed Stock only (POC)</option>
                        </select>
                    </div>
                    <div class="form-group form-full">
                        <label>Audit Remark</label>
                        <input type="text" id="modalRemark" name="remark" class="form-control" value="Inserted via Missing Order Auditor for data correction">
                    </div>
                </div>

                <div class="modal-footer" style="padding: 0; margin-top: 14px; border: none; background: transparent;">
                    <button type="button" class="btn btn-outline btn-sm" onclick="closeReviewModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="btnSubmitModal">
                        <i class="fa-solid fa-floppy-disk"></i> Confirm & Insert
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let currentFilter = 'all';

// Quick Filter Tabs
function setFilter(type, btn) {
    currentFilter = type;
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    filterGrid();
}

// Live Search & Type Filtering
function filterGrid() {
    const query = document.getElementById('filterInput').value.trim().toLowerCase();
    const rows = document.querySelectorAll('.grid-row');

    rows.forEach(row => {
        const text = row.getAttribute('data-search') || '';
        const matchesQuery = !query || text.includes(query);
        let matchesType = true;

        if (currentFilter === 'missing-soi') {
            matchesType = (row.getAttribute('data-missing-soi') === '1');
        } else if (currentFilter === 'missing-poc') {
            matchesType = (row.getAttribute('data-missing-poc') === '1');
        } else if (currentFilter === 'missing-both') {
            matchesType = (row.getAttribute('data-missing-soi') === '1' && row.getAttribute('data-missing-poc') === '1');
        }

        row.style.display = (matchesQuery && matchesType) ? '' : 'none';
    });
}

// Checkbox Multi-Select Handling
function toggleSelectAll(master) {
    const isChecked = master.checked;
    document.querySelectorAll('.row-chk').forEach(chk => {
        const row = chk.closest('tr');
        if (row && row.style.display !== 'none' && !row.classList.contains('row-resolved')) {
            chk.checked = isChecked;
        }
    });
    updateBulkState();
}

function updateBulkState() {
    const selected = document.querySelectorAll('.row-chk:checked');
    const btn = document.getElementById('btnBulkSync');
    const cntSpan = document.getElementById('selectedCount');
    if (cntSpan) cntSpan.textContent = selected.length;
    if (btn) btn.disabled = (selected.length === 0);
}

// Helper: safely parse JSON response
async function parseJsonResponse(res) {
    const text = await res.text();
    try {
        return JSON.parse(text);
    } catch (e) {
        const cleanText = text.replace(/<[^>]*>?/gm, ' ').replace(/\s+/g, ' ').trim();
        throw new Error(cleanText || "Server returned an unexpected response.");
    }
}

// Single Item Insertion Action
function insertOne(psoiId, target) {
    const actionMap = {
        'soi': { title: 'Insert into Sales Order Items', act: 'insert_soi' },
        'poc': { title: 'Insert into Consumed Stock', act: 'insert_poc' },
        'both': { title: 'Insert into Both Tables', act: 'insert_both' }
    };
    const actInfo = actionMap[target] || actionMap['both'];

    Swal.fire({
        title: actInfo.title + '?',
        text: 'This will create the missing record(s) with confirmed status for item #' + psoiId + '.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#3b82f6',
        cancelButtonColor: '#475569',
        confirmButtonText: 'Yes, Insert Now'
    }).then((result) => {
        if (result.isConfirmed) {
            Swal.fire({
                title: 'Inserting...',
                text: 'Please wait while data is synchronized.',
                allowOutsideClick: false,
                didOpen: () => { Swal.showLoading(); }
            });

            const formData = new FormData();
            formData.append('action', actInfo.act);
            formData.append('psoi_id', psoiId);

            fetch('saleordermissing.php', {
                method: 'POST',
                body: formData
            })
            .then(parseJsonResponse)
            .then(data => {
                if (data.success) {
                    Swal.fire('Success!', data.message, 'success');
                    markRowResolved(psoiId, target, data);
                } else {
                    Swal.fire('Error', data.message || 'Failed to insert.', 'error');
                }
            })
            .catch(err => {
                Swal.fire('Operation Error', err.message, 'error');
            });
        }
    });
}

// Mark Row as Resolved in DOM
function markRowResolved(psoiId, target, data) {
    const row = document.getElementById('row-' + psoiId);
    if (!row) return;

    if (target === 'soi' || target === 'both') {
        const soiCol = document.getElementById('soi-status-' + psoiId);
        const soiId = data.soi_id || (data.soi && data.soi.soi_id) || 'New';
        if (soiCol) soiCol.innerHTML = '<span class="badge badge-green"><i class="fa-solid fa-check"></i> Present (#' + soiId + ')</span>';
        row.setAttribute('data-missing-soi', '0');
    }

    if (target === 'poc' || target === 'both') {
        const pocCol = document.getElementById('poc-status-' + psoiId);
        const pocId = data.poc_id || (data.poc && data.poc.poc_id) || 'New';
        if (pocCol) pocCol.innerHTML = '<span class="badge badge-green"><i class="fa-solid fa-check"></i> Present (#' + pocId + ')</span>';
        row.setAttribute('data-missing-poc', '0');
    }

    const missingSoi = row.getAttribute('data-missing-soi') === '1';
    const missingPoc = row.getAttribute('data-missing-poc') === '1';

    if (!missingSoi && !missingPoc) {
        row.classList.add('row-resolved');
        const actCell = document.getElementById('action-cell-' + psoiId);
        if (actCell) actCell.innerHTML = '<span class="badge badge-green"><i class="fa-solid fa-circle-check"></i> Resolved</span>';
        const chk = row.querySelector('.row-chk');
        if (chk) {
            chk.checked = false;
            chk.disabled = true;
        }
    } else {
        // Re-render button for remaining missing table
        const actCell = document.getElementById('action-cell-' + psoiId);
        if (actCell) {
            if (missingSoi) {
                actCell.innerHTML = '<button class="btn btn-primary btn-sm" onclick="insertOne(' + psoiId + ', \'soi\')"><i class="fa-solid fa-file-invoice"></i> + Insert SOI</button>';
            } else if (missingPoc) {
                actCell.innerHTML = '<button class="btn btn-warning btn-sm" onclick="insertOne(' + psoiId + ', \'poc\')"><i class="fa-solid fa-warehouse"></i> + Insert POC</button>';
            }
        }
    }
    updateBulkState();
}

// Bulk Sync
function runBulkSync() {
    const selected = document.querySelectorAll('.row-chk:checked');
    if (selected.length === 0) return;

    Swal.fire({
        title: 'Auto-Fix ' + selected.length + ' Selected Items?',
        text: 'Missing records will be inserted into Sales Order Items and/or Consumed Stock automatically.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#3b82f6',
        cancelButtonColor: '#475569',
        confirmButtonText: 'Yes, Auto-Fix All'
    }).then((result) => {
        if (result.isConfirmed) {
            Swal.fire({
                title: 'Executing Bulk Sync...',
                text: 'Please wait while records are processed.',
                allowOutsideClick: false,
                didOpen: () => { Swal.showLoading(); }
            });

            const items = [];
            selected.forEach(chk => {
                items.push({
                    psoi_id: parseInt(chk.value),
                    target: 'missing',
                    missing_soi: chk.getAttribute('data-missing-soi') === '1',
                    missing_poc: chk.getAttribute('data-missing-poc') === '1'
                });
            });

            const formData = new FormData();
            formData.append('action', 'bulk_insert');
            formData.append('items', JSON.stringify(items));

            fetch('saleordermissing.php', {
                method: 'POST',
                body: formData
            })
            .then(parseJsonResponse)
            .then(data => {
                if (data.success) {
                    Swal.fire('Bulk Sync Complete', data.message, 'success').then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire('Error', data.message || 'Bulk sync encountered an error.', 'error');
                }
            })
            .catch(err => {
                Swal.fire('Operation Error', err.message, 'error');
            });
        }
    });
}

// Modal Review & Edit
function openReviewModal(psoiId) {
    const row = document.getElementById('row-' + psoiId);
    if (!row) return;

    document.getElementById('modalPsoiId').value = psoiId;
    document.getElementById('modalPsono').value = row.getAttribute('data-psono') || '';
    document.getElementById('modalProductId').value = row.getAttribute('data-product-id') || '';
    document.getElementById('modalProductName').value = row.getAttribute('data-product-name') || '';
    document.getElementById('modalQuantity').value = row.getAttribute('data-quantity') || 0;
    document.getElementById('modalRate').value = row.getAttribute('data-rate') || 0;
    document.getElementById('modalStockOrderNo').value = row.getAttribute('data-stockorder-no') || '';
    document.getElementById('modalDeliveryDate').value = row.getAttribute('data-deliverydate') || '';

    const missingSoi = row.getAttribute('data-missing-soi') === '1';
    const missingPoc = row.getAttribute('data-missing-poc') === '1';
    const sel = document.getElementById('modalTarget');
    if (missingSoi && missingPoc) sel.value = 'both';
    else if (missingSoi) sel.value = 'soi';
    else if (missingPoc) sel.value = 'poc';

    calculateModalAmount();
    document.getElementById('editModal').style.display = 'flex';
}

function closeReviewModal() {
    document.getElementById('editModal').style.display = 'none';
}

function calculateModalAmount() {
    const q = parseFloat(document.getElementById('modalQuantity').value) || 0;
    const r = parseFloat(document.getElementById('modalRate').value) || 0;
    document.getElementById('modalAmount').value = '₹' + (q * r).toFixed(2);
}

function submitCustomInsert() {
    const psoiId = document.getElementById('modalPsoiId').value;
    const target = document.getElementById('modalTarget').value;
    const form = document.getElementById('correctForm');
    const formData = new FormData(form);

    let actionName = 'insert_both';
    if (target === 'soi') actionName = 'insert_soi';
    else if (target === 'poc') actionName = 'insert_poc';

    formData.append('action', actionName);

    Swal.fire({
        title: 'Inserting with Overrides...',
        allowOutsideClick: false,
        didOpen: () => { Swal.showLoading(); }
    });

    fetch('saleordermissing.php', {
        method: 'POST',
        body: formData
    })
    .then(parseJsonResponse)
    .then(data => {
        if (data.success) {
            closeReviewModal();
            Swal.fire('Success!', data.message, 'success');
            markRowResolved(psoiId, target, data);
        } else {
            Swal.fire('Error', data.message || 'Failed to insert.', 'error');
        }
    })
    .catch(err => {
        Swal.fire('Operation Error', err.message, 'error');
    });
}

// Export CSV
function exportToCsv() {
    const rows = document.querySelectorAll('.grid-row');
    if (rows.length === 0) {
        Swal.fire('Notice', 'No missing items to export.', 'info');
        return;
    }

    let csv = "PSONO,SO Header,Product ID,Product Name,Stock Order No,Quantity,Rate,Amount,Delivery Date,Missing in SOI,Missing in POC\n";
    rows.forEach(r => {
        if (r.style.display !== 'none') {
            const psono = '"' + (r.getAttribute('data-psono') || '') + '"';
            const soHeader = '"' + (r.querySelector('.order-title + div .badge')?.textContent.trim() || '') + '"';
            const pid = '"' + (r.getAttribute('data-product-id') || '') + '"';
            const pname = '"' + (r.getAttribute('data-product-name') || '').replace(/"/g, '""') + '"';
            const stk = '"' + (r.getAttribute('data-stockorder-no') || '') + '"';
            const qty = r.getAttribute('data-quantity') || 0;
            const rate = r.getAttribute('data-rate') || 0;
            const amt = r.getAttribute('data-amount') || 0;
            const delDate = '"' + (r.getAttribute('data-deliverydate') || '') + '"';
            const mSoi = r.getAttribute('data-missing-soi') === '1' ? 'YES' : 'NO';
            const mPoc = r.getAttribute('data-missing-poc') === '1' ? 'YES' : 'NO';

            csv += `${psono},${soHeader},${pid},${pname},${stk},${qty},${rate},${amt},${delDate},${mSoi},${mPoc}\n`;
        }
    });

    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.setAttribute('href', url);
    link.setAttribute('download', 'missing_sales_order_items_' + new Date().toISOString().slice(0, 10) + '.csv');
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}
</script>

</body>
</html>
