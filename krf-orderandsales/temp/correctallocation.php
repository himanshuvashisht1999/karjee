<?php
/**
 * Order Allocation & Polyhouse Tray Status Correction Dashboard
 * Location: krf-orderandsales/temp/correctallocation.php
 * 
 * Verifies and repairs discrepancies between:
 * 1. krf_readystock_allocation (planned beds, trays, plants, allocate_ordqty)
 * 2. krf_polyhouse_plant_details (physical trays marked Final Dispatch / Loaded / Readytosale)
 * 3. krf_readytosale_stocks & tray movement history
 */

error_reporting(E_ALL);
ini_set('display_errors', 0);
date_default_timezone_set('Asia/Kolkata');

// Database Connection
if (file_exists(__DIR__ . '/../../connection.php')) {
    require_once __DIR__ . '/../../connection.php';
} elseif (file_exists('../../connection.php')) {
    require_once '../../connection.php';
} else {
    require_once 'connection.php';
}

$db = (isset($krfconn) && $krfconn instanceof mysqli) ? $krfconn : $conn;
if ($db instanceof mysqli) {
    @$db->set_charset("utf8mb4");
}

@session_start();
$currentUser = $_SESSION['loginname'] ?? $_SESSION['username'] ?? $_SESSION['loginid'] ?? 'Admin Correction';

// Helper: JSON output & exit
function outJson($arr) {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// -----------------------------------------------------------------------------
// AJAX CONTROLLER
// -----------------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['ajax_action'])) {
    $action = trim($_POST['ajax_action']);

    // 1. Fix Polyhouse Trays for a Batch (Mark Missing Trays as Dispatched)
    if ($action === 'fix_polyhouse_trays') {
        $psono = trim($_POST['psono'] ?? '');
        $stockorder_no = trim($_POST['stockorder_no'] ?? '');
        $targetTrays = intval($_POST['target_trays'] ?? 0);
        $polyhouseId = trim($_POST['polyhouse_id'] ?? '');
        $bedNo = trim($_POST['bed_no'] ?? '');
        $targetStatus = trim($_POST['target_status'] ?? 'Final Dispatch');

        if (empty($psono) || empty($stockorder_no) || $targetTrays <= 0) {
            outJson(['status' => 'error', 'message' => 'Invalid parameters provided.']);
        }

        $escPso = $db->real_escape_string($psono);
        $escStock = $db->real_escape_string($stockorder_no);
        $escPoly = $db->real_escape_string($polyhouseId);
        $escBed = $db->real_escape_string($bedNo);
        $escTargetSt = $db->real_escape_string($targetStatus);
        $escUser = $db->real_escape_string($currentUser);

        // Fetch clientid and invoice number from allocation
        $qRsa = $db->query("
            SELECT clientid, invoice_number, productname, productid
            FROM krf_readystock_allocation 
            WHERE psono = '{$escPso}' AND stockorder_no = '{$escStock}' AND (tedit IS NULL OR tedit = '')
            LIMIT 1
        ");
        $rsaRow = ($qRsa && $qRsa->num_rows > 0) ? $qRsa->fetch_assoc() : [];
        $clientId = $rsaRow['clientid'] ?? '';
        $escClientId = $db->real_escape_string($clientId);
        $prodName = $rsaRow['productname'] ?? '';
        $escProdName = $db->real_escape_string($prodName);

        // Current marked trays for this order & batch
        $qCur = $db->query("
            SELECT COUNT(*) AS cnt 
            FROM krf_polyhouse_plant_details
            WHERE dispd_agst_psono = '{$escPso}'
              AND stockorder_no = '{$escStock}'
              AND status IN ('Final Dispatch', 'Dispatched', 'ReadyToDispatch', 'Loaded')
              AND (tedit IS NULL OR tedit = '')
        ");
        $curCount = ($qCur) ? intval($qCur->fetch_assoc()['cnt'] ?? 0) : 0;
        $needed = $targetTrays - $curCount;

        if ($needed <= 0) {
            outJson(['status' => 'info', 'message' => "Batch already has {$curCount} trays marked (target is {$targetTrays}). No additional trays needed."]);
        }

        // Find available candidate trays in krf_polyhouse_plant_details
        // Priority 1: Same batch, same polyhouse, same bed
        // Priority 2: Same batch, any available tray
        $candQuery = "
            SELECT polyhouseplantid, barcode, polyhouseid, bed_no, status, workingstatus
            FROM krf_polyhouse_plant_details
            WHERE stockorder_no = '{$escStock}'
              AND (dispd_agst_psono IS NULL OR dispd_agst_psono = '' OR dispd_agst_psono = '0')
              AND status NOT IN ('Final Dispatch', 'Dispatched', 'Loaded', 'Loading', 'Empty After Shifting', 'Removed', 'Tray Dead')
              AND (tedit IS NULL OR tedit = '')
            ORDER BY 
                CASE WHEN (polyhouseid = '{$escPoly}' OR polyhouseid = 3) AND (bed_no = '{$escBed}' OR bed_no LIKE '%{$escBed}%') THEN 1 ELSE 2 END,
                CASE WHEN status = 'Readytosale' THEN 1 WHEN status = 'Clip Stick Removal' THEN 2 ELSE 3 END,
                polyhouseplantid ASC
            LIMIT {$needed}
        ";
        $qCand = $db->query($candQuery);
        $candidates = [];
        if ($qCand) {
            while ($c = $qCand->fetch_assoc()) {
                $candidates[] = $c;
            }
        }

        if (empty($candidates)) {
            outJson(['status' => 'error', 'message' => "No unassigned candidate trays found in batch {$stockorder_no} to mark as {$targetStatus}."]);
        }

        $db->begin_transaction();
        try {
            $updatedPolyIds = [];
            $updatedBarcodes = [];
            $txNo = 'CORR-DISP-' . date('YmdHis') . '-' . rand(100, 999);

            foreach ($candidates as $cand) {
                $pid = (int)$cand['polyhouseplantid'];
                $bc = $cand['barcode'];
                $prevSt = $cand['status'];
                $ph = (int)($cand['polyhouseid'] ?? 0);
                $b = $cand['bed_no'] ?? '';

                $updatedPolyIds[] = $pid;
                $updatedBarcodes[] = $bc;

                // Log tray movement history
                $histSql = "
                    INSERT INTO krf_traymovement_history (
                        transaction_no, companyid, subcompanyid, projectid,
                        psono, stockorder_no, clientid, productname,
                        activity_type, barcode, from_polyhouse_id, from_bed_no,
                        previous_status, current_status, live_plant_count,
                        reason_for_movement, movement_date, movement_time,
                        created_by, created_at
                    ) VALUES (
                        '{$txNo}', 1, 1, '1',
                        '{$escPso}', '{$escStock}', '{$escClientId}', '{$escProdName}',
                        'CORRECTION_DISPATCH', '{$bc}', {$ph}, '{$b}',
                        '{$prevSt}', '{$escTargetSt}', 125,
                        'Corrected polyhouse tray dispatch status to match allocation ({$targetTrays} target)',
                        CURDATE(), CURTIME(), '{$escUser}', NOW()
                    )
                ";
                $db->query($histSql);
            }

            $idList = implode(',', $updatedPolyIds);
            $bcList = "'" . implode("','", array_map([$db, 'real_escape_string'], $updatedBarcodes)) . "'";

            // Update krf_polyhouse_plant_details
            $db->query("
                UPDATE krf_polyhouse_plant_details
                SET status = '{$escTargetSt}',
                    workingstatus = '{$escTargetSt}',
                    dispd_agst_psono = '{$escPso}',
                    dispd_agst_stockorderno = '{$escStock}',
                    dispd_agst_clientid = '{$escClientId}',
                    dispatchdate_internal = CURDATE(),
                    dispatchat = NOW(),
                    dispatchby = '{$escUser}',
                    movementremark = CONCAT_WS(' | ', NULLIF(movementremark, ''), 'Dispatched corrected to match allocation'),
                    updated_at = NOW(),
                    updated_by = '{$escUser}'
                WHERE polyhouseplantid IN ({$idList})
            ");

            // Update krf_readytosale_stocks
            $db->query("
                UPDATE krf_readytosale_stocks
                SET status = 'Dispatched',
                    dispd_agst_psono = '{$escPso}',
                    dispd_agst_stockorderno = '{$escStock}',
                    dispd_agst_clientid = '{$escClientId}',
                    dispatchat = NOW(),
                    dispatchby = '{$escUser}',
                    updated_at = NOW()
                WHERE barcode IN ({$bcList}) OR polyhouseplantid IN ({$idList})
            ");

            $db->commit();
            $markedCount = count($candidates);
            $newTotal = $curCount + $markedCount;
            outJson([
                'status' => 'success',
                'message' => "Successfully marked {$markedCount} trays as {$targetStatus}. Batch now has {$newTotal} of {$targetTrays} trays marked.",
                'marked_count' => $markedCount,
                'new_total' => $newTotal
            ]);
        } catch (Exception $e) {
            $db->rollback();
            outJson(['status' => 'error', 'message' => 'Transaction failed: ' . $e->getMessage()]);
        }
    }

    // 2. Re-Balance Multi-Batch Order Trays (Sync both batches in one click)
    if ($action === 'rebalance_order_trays') {
        $psono = trim($_POST['psono'] ?? '');
        if (empty($psono)) {
            outJson(['status' => 'error', 'message' => 'PSONO is required.']);
        }
        $escPso = $db->real_escape_string($psono);
        $escUser = $db->real_escape_string($currentUser);

        // Fetch all active RSA rows for this order
        $qRsa = $db->query("
            SELECT id, stockorder_no, allocate_ordqty, healthyplant, dispatchqty, allocatedbed, clientid, productname
            FROM krf_readystock_allocation
            WHERE psono = '{$escPso}' AND (tedit IS NULL OR tedit = '') AND LOWER(IFNULL(status, '')) != 'cancel'
            ORDER BY id ASC
        ");
        if (!$qRsa || $qRsa->num_rows === 0) {
            outJson(['status' => 'error', 'message' => "No active allocation records found for order {$psono}."]);
        }

        $db->begin_transaction();
        try {
            $summaryLogs = [];

            while ($rsa = $qRsa->fetch_assoc()) {
                $stk = trim($rsa['stockorder_no']);
                $escStk = $db->real_escape_string($stk);
                $clientId = $rsa['clientid'] ?? '';
                $escClientId = $db->real_escape_string($clientId);
                $prodName = $rsa['productname'] ?? '';
                $escProd = $db->real_escape_string($prodName);

                $beds = json_decode($rsa['allocatedbed'] ?? '', true);
                $expectedTrays = 0;
                $targetPoly = '';
                $targetBed = '';
                if (is_array($beds)) {
                    foreach ($beds as $b) {
                        $expectedTrays += intval($b['tray_count'] ?? 0);
                        if (empty($targetPoly) && !empty($b['polyhouse_id'])) $targetPoly = $b['polyhouse_id'];
                        if (empty($targetBed) && !empty($b['bed_name'])) $targetBed = $b['bed_name'];
                    }
                }
                if ($expectedTrays <= 0) {
                    $allocPlants = intval($rsa['allocate_ordqty'] ?? 0);
                    $expectedTrays = (int)ceil($allocPlants / 125);
                }

                // Check actual marked in polyhouse
                $qCur = $db->query("
                    SELECT polyhouseplantid, barcode, status
                    FROM krf_polyhouse_plant_details
                    WHERE dispd_agst_psono = '{$escPso}'
                      AND stockorder_no = '{$escStk}'
                      AND status IN ('Final Dispatch', 'Dispatched', 'ReadyToDispatch', 'Loaded')
                      AND (tedit IS NULL OR tedit = '')
                    ORDER BY polyhouseplantid ASC
                ");
                $curTrays = [];
                while ($c = $qCur->fetch_assoc()) $curTrays[] = $c;
                $curCount = count($curTrays);

                if ($curCount < $expectedTrays) {
                    // Needs more trays marked
                    $needed = $expectedTrays - $curCount;
                    $escPoly = $db->real_escape_string($targetPoly);
                    $escBed = $db->real_escape_string($targetBed);

                    $qCand = $db->query("
                        SELECT polyhouseplantid, barcode, polyhouseid, bed_no, status
                        FROM krf_polyhouse_plant_details
                        WHERE stockorder_no = '{$escStk}'
                          AND (dispd_agst_psono IS NULL OR dispd_agst_psono = '' OR dispd_agst_psono = '0')
                          AND status NOT IN ('Final Dispatch', 'Dispatched', 'Loaded', 'Loading', 'Empty After Shifting', 'Removed', 'Tray Dead')
                          AND (tedit IS NULL OR tedit = '')
                        ORDER BY 
                            CASE WHEN (polyhouseid = '{$escPoly}' OR polyhouseid = 3) AND (bed_no = '{$escBed}' OR bed_no LIKE '%{$escBed}%') THEN 1 ELSE 2 END,
                            CASE WHEN status = 'Readytosale' THEN 1 WHEN status = 'Clip Stick Removal' THEN 2 ELSE 3 END,
                            polyhouseplantid ASC
                        LIMIT {$needed}
                    ");
                    $candidates = [];
                    while ($cand = $qCand->fetch_assoc()) $candidates[] = $cand;

                    if (!empty($candidates)) {
                        $updIds = array_column($candidates, 'polyhouseplantid');
                        $updBc = array_column($candidates, 'barcode');
                        $idStr = implode(',', $updIds);
                        $bcStr = "'" . implode("','", array_map([$db, 'real_escape_string'], $updBc)) . "'";

                        $db->query("
                            UPDATE krf_polyhouse_plant_details
                            SET status = 'Final Dispatch',
                                workingstatus = 'Final Dispatch',
                                dispd_agst_psono = '{$escPso}',
                                dispd_agst_stockorderno = '{$escStk}',
                                dispd_agst_clientid = '{$escClientId}',
                                dispatchdate_internal = CURDATE(),
                                dispatchat = NOW(),
                                dispatchby = '{$escUser}',
                                updated_at = NOW(),
                                updated_by = '{$escUser}'
                            WHERE polyhouseplantid IN ({$idStr})
                        ");
                        $db->query("
                            UPDATE krf_readytosale_stocks
                            SET status = 'Dispatched',
                                dispd_agst_psono = '{$escPso}',
                                dispd_agst_stockorderno = '{$escStk}',
                                dispd_agst_clientid = '{$escClientId}',
                                dispatchat = NOW(),
                                dispatchby = '{$escUser}',
                                updated_at = NOW()
                            WHERE barcode IN ({$bcStr}) OR polyhouseplantid IN ({$idStr})
                        ");
                        $summaryLogs[] = "Batch {$stk}: Added " . count($candidates) . " trays to Final Dispatch (now {$expectedTrays} trays).";
                    }
                } elseif ($curCount > $expectedTrays) {
                    // Has excess trays marked! Revert excess back to Readytosale
                    $excessCount = $curCount - $expectedTrays;
                    $toRevert = array_slice($curTrays, -$excessCount);
                    $revIds = array_column($toRevert, 'polyhouseplantid');
                    $revBc = array_column($toRevert, 'barcode');
                    $idStr = implode(',', $revIds);
                    $bcStr = "'" . implode("','", array_map([$db, 'real_escape_string'], $revBc)) . "'";

                    $db->query("
                        UPDATE krf_polyhouse_plant_details
                        SET status = 'Readytosale',
                            workingstatus = 'Polyhouse',
                            dispd_agst_psono = NULL,
                            dispd_agst_stockorderno = NULL,
                            dispd_agst_clientid = NULL,
                            updated_at = NOW(),
                            updated_by = '{$escUser}'
                        WHERE polyhouseplantid IN ({$idStr})
                    ");
                    $db->query("
                        UPDATE krf_readytosale_stocks
                        SET status = 'Readytosale',
                            dispd_agst_psono = NULL,
                            dispd_agst_stockorderno = NULL,
                            dispd_agst_clientid = NULL,
                            updated_at = NOW()
                        WHERE barcode IN ({$bcStr}) OR polyhouseplantid IN ({$idStr})
                    ");
                    $summaryLogs[] = "Batch {$stk}: Reverted {$excessCount} excess trays back to Readytosale (now {$expectedTrays} trays).";
                } else {
                    $summaryLogs[] = "Batch {$stk}: Already perfectly matched ({$expectedTrays} trays).";
                }
            }

            $db->commit();
            outJson([
                'status' => 'success',
                'message' => implode(' | ', $summaryLogs)
            ]);
        } catch (Exception $e) {
            $db->rollback();
            outJson(['status' => 'error', 'message' => 'Re-balance failed: ' . $e->getMessage()]);
        }
    }

    // 3. Fix Allocation Quantity (Sync allocate_ordqty with allocatedbed total_plants)
    if ($action === 'fix_rsa_allocation_qty') {
        $rsaId = intval($_POST['rsa_id'] ?? 0);
        if ($rsaId <= 0) {
            outJson(['status' => 'error', 'message' => 'Invalid RSA ID.']);
        }

        $q = $db->query("SELECT id, allocatedbed, allocate_ordqty, healthyplant, dispatchqty FROM krf_readystock_allocation WHERE id = {$rsaId} LIMIT 1");
        if (!$q || $q->num_rows === 0) {
            outJson(['status' => 'error', 'message' => 'RSA record not found.']);
        }
        $row = $q->fetch_assoc();
        $beds = json_decode($row['allocatedbed'] ?? '', true);
        $totalPlants = 0;
        if (is_array($beds)) {
            foreach ($beds as $b) {
                $totalPlants += intval($b['total_plants'] ?? ($b['plants'] ?? 0));
            }
        }

        if ($totalPlants <= 0) {
            outJson(['status' => 'error', 'message' => 'Cannot determine target plants from allocatedbed JSON.']);
        }

        $escUser = $db->real_escape_string($currentUser);
        $db->query("
            UPDATE krf_readystock_allocation
            SET allocate_ordqty = {$totalPlants},
                healthyplant = {$totalPlants},
                dispatchqty = CASE WHEN status = 'dispatched' THEN {$totalPlants} ELSE dispatchqty END,
                updated_at = NOW(),
                updated_by = '{$escUser}'
            WHERE id = {$rsaId}
        ");

        outJson([
            'status' => 'success',
            'message' => "Allocation ID {$rsaId} corrected to {$totalPlants} plants.",
            'new_qty' => $totalPlants
        ]);
    }

    // 4. Load Tray List for Modal
    if ($action === 'load_trays_modal') {
        $psono = trim($_POST['psono'] ?? '');
        $stockorder_no = trim($_POST['stockorder_no'] ?? '');
        $escPso = $db->real_escape_string($psono);
        $escStock = $db->real_escape_string($stockorder_no);

        $q = $db->query("
            SELECT polyhouseplantid, barcode, polyhouseid, bed_no, status, workingstatus, dispd_agst_psono, updated_at, updated_by
            FROM krf_polyhouse_plant_details
            WHERE stockorder_no = '{$escStock}'
              AND (tedit IS NULL OR tedit = '')
            ORDER BY 
                CASE WHEN dispd_agst_psono = '{$escPso}' THEN 1 ELSE 2 END,
                CASE WHEN status = 'Final Dispatch' THEN 1 WHEN status = 'Readytosale' THEN 2 ELSE 3 END,
                polyhouseplantid ASC
        ");

        $trays = [];
        if ($q) {
            while ($r = $q->fetch_assoc()) {
                $trays[] = $r;
            }
        }
        outJson(['status' => 'success', 'trays' => $trays]);
    }

    // 5. Manual Batch Tray Status Update (from modal selection)
    if ($action === 'manual_tray_status_update') {
        $barcodes = $_POST['barcodes'] ?? [];
        $newStatus = trim($_POST['new_status'] ?? '');
        $psono = trim($_POST['psono'] ?? '');
        $stockorder_no = trim($_POST['stockorder_no'] ?? '');

        if (!is_array($barcodes) || empty($barcodes) || empty($newStatus)) {
            outJson(['status' => 'error', 'message' => 'No trays selected or invalid status.']);
        }

        $escPso = $db->real_escape_string($psono);
        $escStock = $db->real_escape_string($stockorder_no);
        $escSt = $db->real_escape_string($newStatus);
        $escUser = $db->real_escape_string($currentUser);
        $bcEsc = "'" . implode("','", array_map([$db, 'real_escape_string'], $barcodes)) . "'";

        $psoSet = ($newStatus === 'Final Dispatch' || $newStatus === 'Loaded' || $newStatus === 'ReadyToDispatch') 
            ? ", dispd_agst_psono = '{$escPso}', dispd_agst_stockorderno = '{$escStock}'" 
            : ", dispd_agst_psono = NULL, dispd_agst_stockorderno = NULL, dispd_agst_clientid = NULL";

        $db->query("
            UPDATE krf_polyhouse_plant_details
            SET status = '{$escSt}',
                workingstatus = '{$escSt}'{$psoSet},
                updated_at = NOW(),
                updated_by = '{$escUser}'
            WHERE barcode IN ({$bcEsc})
        ");

        $rtsSt = ($newStatus === 'Final Dispatch') ? 'Dispatched' : $newStatus;
        $db->query("
            UPDATE krf_readytosale_stocks
            SET status = '{$rtsSt}'{$psoSet},
                updated_at = NOW()
            WHERE barcode IN ({$bcEsc})
        ");

        outJson(['status' => 'success', 'message' => count($barcodes) . " trays updated to {$newStatus}."]);
    }

    outJson(['status' => 'error', 'message' => 'Unknown action.']);
}

// -----------------------------------------------------------------------------
// PAGE QUERY & DATA AUDIT
// -----------------------------------------------------------------------------
$searchPsono = trim($_GET['psono'] ?? '');
$searchStock = trim($_GET['stockorder_no'] ?? '');
$filterMismatch = trim($_GET['filter'] ?? 'all'); // 'all', 'mismatched_only', 'dispatched', 'readytoload'

$whereClauses = ["(rsa.tedit IS NULL OR rsa.tedit = '')", "LOWER(IFNULL(rsa.status, '')) != 'cancel'"];
if (!empty($searchPsono)) {
    $escSearchPso = $db->real_escape_string($searchPsono);
    $whereClauses[] = "rsa.psono LIKE '%{$escSearchPso}%'";
}
if (!empty($searchStock)) {
    $escSearchStk = $db->real_escape_string($searchStock);
    $whereClauses[] = "rsa.stockorder_no LIKE '%{$escSearchStk}%'";
}
if ($filterMismatch === 'dispatched') {
    $whereClauses[] = "LOWER(IFNULL(rsa.status, '')) = 'dispatched'";
} elseif ($filterMismatch === 'readytoload') {
    $whereClauses[] = "LOWER(IFNULL(rsa.status, '')) = 'readytoload'";
}

$whereSql = implode(' AND ', $whereClauses);

// Fetch allocations
$allocSql = "
    SELECT 
        rsa.id,
        rsa.psono,
        rsa.stockorder_no,
        rsa.allocate_stockorder_no,
        rsa.clientid,
        rsa.productid,
        rsa.productname,
        rsa.allocate_ordqty,
        rsa.healthyplant,
        rsa.dispatchqty,
        rsa.allocatedbed,
        rsa.status,
        rsa.invoice_number,
        rsa.created_at,
        pso.clientname
    FROM krf_readystock_allocation rsa
    LEFT JOIN krf_provisional_sales_order pso ON rsa.psono = pso.psono
    WHERE {$whereSql}
    ORDER BY rsa.id DESC
    LIMIT 200
";

$qAlloc = $db->query($allocSql);
$rows = [];
$totalAudited = 0;
$trayMismatches = 0;
$qtyMismatches = 0;
$perfectMatches = 0;

if ($qAlloc) {
    while ($r = $qAlloc->fetch_assoc()) {
        $totalAudited++;
        $psono = trim($r['psono']);
        $stockorder_no = trim($r['stockorder_no']);
        $escPso = $db->real_escape_string($psono);
        $escStock = $db->real_escape_string($stockorder_no);

        // Parse allocatedbed JSON
        $beds = json_decode($r['allocatedbed'] ?? '', true);
        $expectedTrays = 0;
        $expectedPlants = 0;
        $bedListStr = [];
        $firstPolyId = '';
        $firstBedName = '';

        if (is_array($beds)) {
            foreach ($beds as $b) {
                $tc = intval($b['tray_count'] ?? 0);
                $tp = intval($b['total_plants'] ?? ($b['plants'] ?? 0));
                $expectedTrays += $tc;
                $expectedPlants += $tp;
                $phName = $b['polyhouse_name'] ?? 'PH';
                $bName = $b['bed_name'] ?? $b['bed_no'] ?? 'Bed';
                $bedListStr[] = "{$phName} | {$bName} ({$tc} Trays / {$tp} Plants)";
                if (empty($firstPolyId) && !empty($b['polyhouse_id'])) $firstPolyId = $b['polyhouse_id'];
                if (empty($firstBedName) && !empty($b['bed_name'])) $firstBedName = $b['bed_name'];
            }
        }
        if ($expectedTrays <= 0) {
            $expectedTrays = (int)ceil(intval($r['allocate_ordqty']) / 125);
            $expectedPlants = intval($r['allocate_ordqty']);
        }

        // Count marked trays in krf_polyhouse_plant_details
        $qPpd = $db->query("
            SELECT 
                status,
                COUNT(*) as cnt
            FROM krf_polyhouse_plant_details
            WHERE dispd_agst_psono = '{$escPso}'
              AND stockorder_no = '{$escStock}'
              AND (tedit IS NULL OR tedit = '')
            GROUP BY status
        ");
        $ppdStatusCounts = [];
        $totalMarkedDispatched = 0;
        if ($qPpd) {
            while ($pRow = $qPpd->fetch_assoc()) {
                $st = $pRow['status'];
                $cnt = (int)$pRow['cnt'];
                $ppdStatusCounts[$st] = $cnt;
                if (in_array(strtolower($st), ['final dispatch', 'dispatched'])) {
                    $totalMarkedDispatched += $cnt;
                } elseif (in_array(strtolower($st), ['loaded', 'readytodispatch']) && strtolower($r['status']) !== 'dispatched') {
                    $totalMarkedDispatched += $cnt;
                }
            }
        }

        // Available candidate trays in batch (unassigned)
        $qAvail = $db->query("
            SELECT COUNT(*) as avail_cnt
            FROM krf_polyhouse_plant_details
            WHERE stockorder_no = '{$escStock}'
              AND (dispd_agst_psono IS NULL OR dispd_agst_psono = '' OR dispd_agst_psono = '0')
              AND status NOT IN ('Final Dispatch', 'Dispatched', 'Loaded', 'Loading', 'Empty After Shifting', 'Removed', 'Tray Dead')
              AND (tedit IS NULL OR tedit = '')
        ");
        $availTraysInBatch = ($qAvail) ? (int)$qAvail->fetch_assoc()['avail_cnt'] : 0;

        // Check discrepancies
        $trayDiff = $totalMarkedDispatched - $expectedTrays;
        $isTrayMismatch = ($expectedTrays > 0 && $trayDiff !== 0);
        $isQtyMismatch = ($expectedPlants > 0 && intval($r['allocate_ordqty']) !== $expectedPlants);

        if ($isTrayMismatch) $trayMismatches++;
        if ($isQtyMismatch) $qtyMismatches++;
        if (!$isTrayMismatch && !$isQtyMismatch) $perfectMatches++;

        // Filter out matches if mismatched_only selected
        if ($filterMismatch === 'mismatched_only' && !$isTrayMismatch && !$isQtyMismatch) {
            continue;
        }

        $r['expected_trays'] = $expectedTrays;
        $r['expected_plants'] = $expectedPlants;
        $r['bed_list_str'] = implode('<br>', $bedListStr);
        $r['first_poly_id'] = $firstPolyId;
        $r['first_bed_name'] = $firstBedName;
        $r['ppd_status_counts'] = $ppdStatusCounts;
        $r['marked_dispatched_trays'] = $totalMarkedDispatched;
        $r['avail_trays_in_batch'] = $availTraysInBatch;
        $r['tray_diff'] = $trayDiff;
        $r['is_tray_mismatch'] = $isTrayMismatch;
        $r['is_qty_mismatch'] = $isQtyMismatch;

        $rows[] = $r;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Allocation & Polyhouse Tray Status Correction | Karjee Farm</title>
    <!-- Fonts & Icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        :root {
            --primary: #10b981;
            --primary-dark: #059669;
            --secondary: #6366f1;
            --danger: #ef4444;
            --warning: #f59e0b;
            --dark: #0f172a;
            --light-bg: #f8fafc;
            --card-border: #e2e8f0;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--light-bg);
            color: #334155;
            padding-bottom: 60px;
        }

        .header-section {
            background: linear-gradient(135deg, #064e3b 0%, #047857 50%, #059669 100%);
            color: white;
            padding: 24px 0;
            margin-bottom: 24px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
        }

        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 16px 20px;
            border: 1px solid var(--card-border);
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.03);
            display: flex;
            align-items: center;
            gap: 16px;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.06);
        }
        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }
        .stat-val {
            font-size: 24px;
            font-weight: 700;
            line-height: 1.1;
        }
        .stat-lbl {
            font-size: 13px;
            color: #64748b;
            font-weight: 500;
        }

        .filter-card {
            background: white;
            border-radius: 12px;
            border: 1px solid var(--card-border);
            padding: 16px 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.03);
        }

        .table-card {
            background: white;
            border-radius: 12px;
            border: 1px solid var(--card-border);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
            overflow: hidden;
        }

        .custom-table {
            margin-bottom: 0;
            font-size: 13px;
        }
        .custom-table th {
            background-color: #f1f5f9;
            color: #475569;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 11px;
            letter-spacing: 0.5px;
            padding: 12px 14px;
            vertical-align: middle;
            border-bottom: 1px solid #cbd5e1;
        }
        .custom-table td {
            padding: 12px 14px;
            vertical-align: middle;
            border-bottom: 1px solid #e2e8f0;
        }
        .custom-table tr:hover td {
            background-color: #f8fafc;
        }

        .badge-code {
            font-family: 'JetBrains Mono', monospace;
            font-size: 11.5px;
            padding: 4px 8px;
            border-radius: 6px;
        }

        .btn-action {
            font-size: 12px;
            font-weight: 500;
            padding: 5px 10px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.15s ease;
        }

        .modal-code-table {
            font-size: 12px;
            font-family: 'JetBrains Mono', monospace;
        }
    </style>
</head>
<body>

    <!-- Header -->
    <header class="header-section">
        <div class="container-fluid px-4">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h4 class="mb-1 fw-bold"><i class="fa-solid fa-screwdriver-wrench me-2"></i>Order Allocation & Polyhouse Tray Status Correction</h4>
                    <p class="mb-0 text-white-50 small">Verify and align planned allocations with physical polyhouse tray statuses (krf_polyhouse_plant_details)</p>
                </div>
                <div class="d-flex gap-2">
                    <a href="../timetable_finaldispatch.php" class="btn btn-outline-light btn-sm"><i class="fa fa-calendar-alt me-1"></i> Timetable Dispatch</a>
                    <a href="../../readytoload/readytoload.php" class="btn btn-outline-light btn-sm"><i class="fa fa-truck-loading me-1"></i> Ready to Load</a>
                </div>
            </div>
        </div>
    </header>

    <div class="container-fluid px-4">

        <!-- KPI Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-3 col-sm-6">
                <div class="stat-card">
                    <div class="stat-icon bg-primary text-white"><i class="fa-solid fa-list-check"></i></div>
                    <div>
                        <div class="stat-val"><?= $totalAudited ?></div>
                        <div class="stat-lbl">Audited Allocations</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="stat-card">
                    <div class="stat-icon bg-danger text-white"><i class="fa-solid fa-triangle-exclamation"></i></div>
                    <div>
                        <div class="stat-val text-danger"><?= $trayMismatches ?></div>
                        <div class="stat-lbl">Tray Count Mismatches</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="stat-card">
                    <div class="stat-icon bg-warning text-white"><i class="fa-solid fa-sliders"></i></div>
                    <div>
                        <div class="stat-val text-warning"><?= $qtyMismatches ?></div>
                        <div class="stat-lbl">Allocation Qty Mismatches</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="stat-card">
                    <div class="stat-icon bg-success text-white"><i class="fa-solid fa-circle-check"></i></div>
                    <div>
                        <div class="stat-val text-success"><?= $perfectMatches ?></div>
                        <div class="stat-lbl">Perfect Matches</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter & Search Card -->
        <div class="filter-card">
            <form method="GET" action="" class="row g-2 align-items-center">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-muted mb-1">Search by PSONO</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><i class="fa fa-hashtag"></i></span>
                        <input type="text" name="psono" class="form-control" placeholder="e.g. KF-PS-01945" value="<?= htmlspecialchars($searchPsono) ?>">
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold text-muted mb-1">Search by Batch / Stock Order</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><i class="fa fa-boxes-stacked"></i></span>
                        <input type="text" name="stockorder_no" class="form-control" placeholder="e.g. RSO-bed-08-18-10" value="<?= htmlspecialchars($searchStock) ?>">
                    </div>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold text-muted mb-1">Filter Discrepancy</label>
                    <select name="filter" class="form-select form-select-sm">
                        <option value="all" <?= ($filterMismatch === 'all') ? 'selected' : '' ?>>All Allocations</option>
                        <option value="mismatched_only" <?= ($filterMismatch === 'mismatched_only') ? 'selected' : '' ?>>Mismatched Only</option>
                        <option value="dispatched" <?= ($filterMismatch === 'dispatched') ? 'selected' : '' ?>>Dispatched Only</option>
                        <option value="readytoload" <?= ($filterMismatch === 'readytoload') ? 'selected' : '' ?>>Ready to Load Only</option>
                    </select>
                </div>
                <div class="col-md-4 d-flex align-items-end gap-2 pt-3">
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fa fa-filter me-1"></i> Apply Filter</button>
                    <a href="correctallocation.php" class="btn btn-outline-secondary btn-sm"><i class="fa fa-rotate-left me-1"></i> Reset</a>
                    <a href="correctallocation.php?psono=KF-PS-01945" class="btn btn-outline-success btn-sm"><i class="fa fa-bolt me-1"></i> Quick Test: KF-PS-01945</a>
                </div>
            </form>
        </div>

        <!-- Main Audit Table -->
        <div class="table-card">
            <div class="table-responsive">
                <table class="table custom-table">
                    <thead>
                        <tr>
                            <th width="4%">ID</th>
                            <th width="14%">Order (PSONO) & Client</th>
                            <th width="14%">Batch & Product</th>
                            <th width="16%">Allocated Bed (Planned)</th>
                            <th width="18%">Polyhouse Status (Actual Trays)</th>
                            <th width="12%">Allocation Record</th>
                            <th width="22%">Action & Correction</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">
                                    <i class="fa fa-info-circle fa-2x mb-2 text-secondary d-block"></i>
                                    No allocation records found matching your filter criteria.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($rows as $r): ?>
                                <?php
                                    $trClass = '';
                                    if ($r['is_tray_mismatch']) {
                                        $trClass = 'table-danger-subtle';
                                    } elseif ($r['is_qty_mismatch']) {
                                        $trClass = 'table-warning-subtle';
                                    }
                                ?>
                                <tr id="row-<?= $r['id'] ?>" class="<?= $trClass ?>">
                                    <td class="fw-bold text-muted"><?= $r['id'] ?></td>
                                    <td>
                                        <div class="fw-bold text-primary font-monospace"><?= htmlspecialchars($r['psono']) ?></div>
                                        <div class="small text-truncate" style="max-width: 170px;" title="<?= htmlspecialchars($r['clientname'] ?? $r['clientid']) ?>">
                                            <i class="fa fa-user me-1 text-muted"></i><?= htmlspecialchars($r['clientname'] ?: $r['clientid']) ?>
                                        </div>
                                        <?php if (!empty($r['invoice_number'])): ?>
                                            <span class="badge bg-secondary-subtle text-secondary font-monospace mt-1"><i class="fa fa-file-invoice me-1"></i><?= htmlspecialchars($r['invoice_number']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="badge-code bg-light text-dark border d-inline-block mb-1">
                                            <i class="fa fa-box me-1 text-secondary"></i><?= htmlspecialchars($r['stockorder_no']) ?>
                                        </div>
                                        <div class="small fw-semibold text-truncate" style="max-width: 180px;" title="<?= htmlspecialchars($r['productname']) ?>">
                                            <?= htmlspecialchars($r['productname']) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="small"><?= $r['bed_list_str'] ?: '<span class="text-muted">No bed specified</span>' ?></div>
                                        <div class="mt-1 small fw-bold text-dark">
                                            Planned: <span class="badge bg-primary text-white"><?= $r['expected_trays'] ?> Trays</span> (<?= number_format($r['expected_plants']) ?> plants)
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1 mb-1">
                                            <?php if (empty($r['ppd_status_counts'])): ?>
                                                <span class="badge bg-secondary text-white">0 Trays Marked for PSO</span>
                                            <?php else: ?>
                                                <?php foreach ($r['ppd_status_counts'] as $st => $c): ?>
                                                    <?php
                                                        $bColor = 'bg-secondary';
                                                        if (strtolower($st) === 'final dispatch') $bColor = 'bg-success';
                                                        elseif (strtolower($st) === 'loaded') $bColor = 'bg-info text-dark';
                                                        elseif (strtolower($st) === 'readytodispatch') $bColor = 'bg-warning text-dark';
                                                    ?>
                                                    <span class="badge <?= $bColor ?>"><?= htmlspecialchars($st) ?>: <?= $c ?></span>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <!-- Discrepancy indicator -->
                                        <?php if ($r['tray_diff'] === 0): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle">
                                                <i class="fa fa-check me-1"></i> Exact Match: <?= $r['marked_dispatched_trays'] ?> / <?= $r['expected_trays'] ?>
                                            </span>
                                        <?php elseif ($r['tray_diff'] < 0): ?>
                                            <span class="badge bg-danger text-white">
                                                <i class="fa fa-exclamation-triangle me-1"></i> Short by <?= abs($r['tray_diff']) ?> Trays (<?= $r['marked_dispatched_trays'] ?> of <?= $r['expected_trays'] ?> marked)
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">
                                                <i class="fa fa-exclamation-circle me-1"></i> Excess by <?= $r['tray_diff'] ?> Trays (<?= $r['marked_dispatched_trays'] ?> of <?= $r['expected_trays'] ?> marked)
                                            </span>
                                        <?php endif; ?>

                                        <div class="small text-muted mt-1">
                                            <i class="fa fa-layer-group me-1"></i><?= $r['avail_trays_in_batch'] ?> available trays in batch
                                        </div>
                                    </td>
                                    <td>
                                        <div class="small">
                                            Qty: <span class="fw-bold <?= $r['is_qty_mismatch'] ? 'text-danger' : 'text-dark' ?>"><?= number_format($r['allocate_ordqty']) ?></span>
                                        </div>
                                        <div class="small text-muted">Healthy: <?= number_format($r['healthyplant']) ?></div>
                                        <div class="small text-muted">Disp Qty: <?= number_format($r['dispatchqty']) ?></div>
                                        <span class="badge bg-secondary-subtle text-dark border mt-1 font-monospace"><?= htmlspecialchars($r['status']) ?></span>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1">
                                            <!-- Fix Missing Trays Button -->
                                            <?php if ($r['tray_diff'] < 0): ?>
                                                <button type="button" class="btn btn-sm btn-danger btn-action" 
                                                        onclick="fixPolyhouseTrays('<?= htmlspecialchars($r['psono']) ?>', '<?= htmlspecialchars($r['stockorder_no']) ?>', <?= $r['expected_trays'] ?>, '<?= htmlspecialchars($r['first_poly_id']) ?>', '<?= htmlspecialchars($r['first_bed_name']) ?>', '<?= htmlspecialchars($r['status'] === 'dispatched' ? 'Final Dispatch' : 'Loaded') ?>')">
                                                    <i class="fa fa-wrench"></i> Mark Missing <?= abs($r['tray_diff']) ?> Trays
                                                </button>
                                            <?php endif; ?>

                                            <!-- Re-balance Multi-Batch Button -->
                                            <button type="button" class="btn btn-sm btn-outline-primary btn-action" 
                                                    onclick="rebalanceOrderTrays('<?= htmlspecialchars($r['psono']) ?>')">
                                                <i class="fa fa-scale-balanced"></i> Re-Balance Order
                                            </button>

                                            <!-- Fix Allocation Qty Button -->
                                            <?php if ($r['is_qty_mismatch']): ?>
                                                <button type="button" class="btn btn-sm btn-warning text-dark btn-action" 
                                                        onclick="fixAllocationQty(<?= $r['id'] ?>, <?= $r['expected_plants'] ?>)">
                                                    <i class="fa fa-pen"></i> Fix Qty (<?= number_format($r['expected_plants']) ?>)
                                                </button>
                                            <?php endif; ?>

                                            <!-- View Trays Modal Button -->
                                            <button type="button" class="btn btn-sm btn-outline-secondary btn-action" 
                                                    onclick="openTraysModal('<?= htmlspecialchars($r['psono']) ?>', '<?= htmlspecialchars($r['stockorder_no']) ?>')">
                                                <i class="fa fa-table-list"></i> View Trays
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- View & Manual Edit Trays Modal -->
    <div class="modal fade" id="traysDetailModal" tabindex="-1" aria-labelledby="traysDetailModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title" id="traysDetailModalLabel"><i class="fa fa-boxes me-2"></i>Batch Trays in Polyhouse</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-3">
                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                        <div>
                            <span class="badge bg-primary fs-6 me-2" id="modalBatchBadge"></span>
                            <span class="badge bg-secondary fs-6" id="modalPsoBadge"></span>
                        </div>
                        <div class="d-flex gap-2 align-items-center">
                            <span class="small text-muted" id="selectedTraysCount">0 trays selected</span>
                            <div class="dropdown">
                                <button class="btn btn-sm btn-success dropdown-toggle" type="button" id="markSelectedDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="fa fa-check-circle me-1"></i> Update Selected Status
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="markSelectedDropdown">
                                    <li><a class="dropdown-item" href="javascript:void(0)" onclick="applyManualStatus('Final Dispatch')"><i class="fa fa-truck me-2 text-success"></i>Mark as Final Dispatch (Assign to PSO)</a></li>
                                    <li><a class="dropdown-item" href="javascript:void(0)" onclick="applyManualStatus('Loaded')"><i class="fa fa-box me-2 text-info"></i>Mark as Loaded (Assign to PSO)</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="javascript:void(0)" onclick="applyManualStatus('Readytosale')"><i class="fa fa-rotate-left me-2 text-warning"></i>Revert to Readytosale (Unassign)</a></li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm table-bordered custom-table modal-code-table" id="modalTraysTable">
                            <thead>
                                <tr class="bg-light">
                                    <th width="4%"><input type="checkbox" id="selectAllModalCheckboxes" onchange="toggleSelectAllTrays(this)"></th>
                                    <th width="8%">ID</th>
                                    <th width="20%">Barcode</th>
                                    <th width="12%">Polyhouse</th>
                                    <th width="12%">Bed No</th>
                                    <th width="14%">Status</th>
                                    <th width="14%">Working Status</th>
                                    <th width="16%">Assigned PSO</th>
                                </tr>
                            </thead>
                            <tbody id="modalTraysTbody">
                                <tr>
                                    <td colspan="8" class="text-center py-3 text-muted">Loading trays...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let currentModalPso = '';
        let currentModalStock = '';

        // 1. Fix Polyhouse Trays (Mark Missing Trays)
        function fixPolyhouseTrays(psono, stockorder_no, targetTrays, polyhouseId, bedNo, targetStatus) {
            Swal.fire({
                title: 'Confirm Tray Dispatch Correction',
                html: `Mark missing trays for batch <b>${stockorder_no}</b> in order <b>${psono}</b>?<br><br>
                       <span class="text-muted">Target trays from allocation: <b>${targetTrays}</b>. Trays will be assigned and marked as <b>${targetStatus}</b>.</span>`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#ef4444',
                cancelButtonColor: '#64748b',
                confirmButtonText: '<i class="fa fa-wrench me-1"></i> Yes, Mark Trays'
            }).then((res) => {
                if (res.isConfirmed) {
                    Swal.fire({ title: 'Processing...', text: 'Marking trays in polyhouse...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
                    
                    fetch('correctallocation.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: new URLSearchParams({
                            ajax_action: 'fix_polyhouse_trays',
                            psono: psono,
                            stockorder_no: stockorder_no,
                            target_trays: targetTrays,
                            polyhouse_id: polyhouseId,
                            bed_no: bedNo,
                            target_status: targetStatus
                        })
                    })
                    .then(r => r.json())
                    .then(data => {
                        if (data.status === 'success') {
                            Swal.fire('Success!', data.message, 'success').then(() => window.location.reload());
                        } else {
                            Swal.fire('Notice', data.message, data.status === 'info' ? 'info' : 'error');
                        }
                    })
                    .catch(err => Swal.fire('Error', 'Request failed: ' + err, 'error'));
                }
            });
        }

        // 2. Re-Balance Multi-Batch Order Trays
        function rebalanceOrderTrays(psono) {
            Swal.fire({
                title: 'Re-Balance Order Trays?',
                html: `This will scan all allocated batches for order <b>${psono}</b>.<br><br>
                       It will mark missing trays as dispatched and revert excess trays back to Readytosale so each batch perfectly matches its planned allocation.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3b82f6',
                cancelButtonColor: '#64748b',
                confirmButtonText: '<i class="fa fa-scale-balanced me-1"></i> Yes, Re-Balance All Batches'
            }).then((res) => {
                if (res.isConfirmed) {
                    Swal.fire({ title: 'Balancing Trays...', text: 'Aligning batch trays...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

                    fetch('correctallocation.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: new URLSearchParams({
                            ajax_action: 'rebalance_order_trays',
                            psono: psono
                        })
                    })
                    .then(r => r.json())
                    .then(data => {
                        if (data.status === 'success') {
                            Swal.fire('Success!', data.message, 'success').then(() => window.location.reload());
                        } else {
                            Swal.fire('Error', data.message, 'error');
                        }
                    })
                    .catch(err => Swal.fire('Error', 'Request failed: ' + err, 'error'));
                }
            });
        }

        // 3. Fix Allocation Qty
        function fixAllocationQty(rsaId, targetPlants) {
            Swal.fire({
                title: 'Correct Allocation Quantity?',
                html: `Set allocation ID <b>#${rsaId}</b> quantity to <b>${targetPlants.toLocaleString()}</b> plants to match planned bed allocation?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#f59e0b',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Yes, Correct Qty'
            }).then((res) => {
                if (res.isConfirmed) {
                    fetch('correctallocation.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: new URLSearchParams({
                            ajax_action: 'fix_rsa_allocation_qty',
                            rsa_id: rsaId
                        })
                    })
                    .then(r => r.json())
                    .then(data => {
                        if (data.status === 'success') {
                            Swal.fire('Corrected!', data.message, 'success').then(() => window.location.reload());
                        } else {
                            Swal.fire('Error', data.message, 'error');
                        }
                    })
                    .catch(err => Swal.fire('Error', 'Request failed: ' + err, 'error'));
                }
            });
        }

        // 4. View Trays Modal
        function openTraysModal(psono, stockorder_no) {
            currentModalPso = psono;
            currentModalStock = stockorder_no;

            document.getElementById('modalBatchBadge').textContent = 'Batch: ' + stockorder_no;
            document.getElementById('modalPsoBadge').textContent = 'PSO: ' + psono;
            document.getElementById('modalTraysTbody').innerHTML = '<tr><td colspan="8" class="text-center py-4 text-muted"><i class="fa fa-spinner fa-spin me-2"></i>Loading trays...</td></tr>';
            document.getElementById('selectAllModalCheckboxes').checked = false;
            updateSelectedTraysCount();

            const modal = new bootstrap.Modal(document.getElementById('traysDetailModal'));
            modal.show();

            fetch('correctallocation.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    ajax_action: 'load_trays_modal',
                    psono: psono,
                    stockorder_no: stockorder_no
                })
            })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'success' && data.trays) {
                    renderModalTrays(data.trays, psono);
                } else {
                    document.getElementById('modalTraysTbody').innerHTML = '<tr><td colspan="8" class="text-center text-danger py-4">Failed to load trays.</td></tr>';
                }
            })
            .catch(err => {
                document.getElementById('modalTraysTbody').innerHTML = `<tr><td colspan="8" class="text-center text-danger py-4">Error: ${err}</td></tr>`;
            });
        }

        function renderModalTrays(trays, psono) {
            if (trays.length === 0) {
                document.getElementById('modalTraysTbody').innerHTML = '<tr><td colspan="8" class="text-center text-muted py-4">No trays found in this batch.</td></tr>';
                return;
            }

            let html = '';
            trays.forEach(t => {
                const isAssignedToThisPso = (t.dispd_agst_psono === psono);
                let stBadgeClass = 'bg-secondary';
                if (t.status === 'Final Dispatch') stBadgeClass = 'bg-success';
                else if (t.status === 'Loaded') stBadgeClass = 'bg-info text-dark';
                else if (t.status === 'Readytosale') stBadgeClass = 'bg-primary';

                html += `
                    <tr class="${isAssignedToThisPso ? 'table-success-subtle' : ''}">
                        <td><input type="checkbox" class="tray-modal-checkbox" value="${t.barcode}" onchange="updateSelectedTraysCount()"></td>
                        <td>${t.polyhouseplantid}</td>
                        <td class="fw-bold">${t.barcode}</td>
                        <td>PH ${t.polyhouseid || '-'}</td>
                        <td>${t.bed_no || '-'}</td>
                        <td><span class="badge ${stBadgeClass}">${t.status}</span></td>
                        <td><span class="small text-muted">${t.workingstatus || '-'}</span></td>
                        <td>
                            ${isAssignedToThisPso 
                                ? `<span class="badge bg-success"><i class="fa fa-check me-1"></i>${t.dispd_agst_psono}</span>` 
                                : (t.dispd_agst_psono ? `<span class="badge bg-secondary">${t.dispd_agst_psono}</span>` : '<span class="text-muted small">None</span>')}
                        </td>
                    </tr>
                `;
            });
            document.getElementById('modalTraysTbody').innerHTML = html;
            updateSelectedTraysCount();
        }

        function toggleSelectAllTrays(masterCheckbox) {
            const cbs = document.querySelectorAll('.tray-modal-checkbox');
            cbs.forEach(cb => cb.checked = masterCheckbox.checked);
            updateSelectedTraysCount();
        }

        function updateSelectedTraysCount() {
            const count = document.querySelectorAll('.tray-modal-checkbox:checked').length;
            document.getElementById('selectedTraysCount').textContent = `${count} trays selected`;
        }

        function applyManualStatus(newStatus) {
            const selected = Array.from(document.querySelectorAll('.tray-modal-checkbox:checked')).map(cb => cb.value);
            if (selected.length === 0) {
                Swal.fire('No Trays Selected', 'Please check at least one tray.', 'warning');
                return;
            }

            Swal.fire({
                title: `Update ${selected.length} Trays?`,
                html: `Set status to <b>${newStatus}</b> for ${selected.length} selected trays?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#10b981',
                confirmButtonText: 'Yes, Update'
            }).then((res) => {
                if (res.isConfirmed) {
                    fetch('correctallocation.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: new URLSearchParams({
                            ajax_action: 'manual_tray_status_update',
                            psono: currentModalPso,
                            stockorder_no: currentModalStock,
                            new_status: newStatus,
                            'barcodes[]': selected
                        })
                    })
                    .then(r => r.json())
                    .then(data => {
                        if (data.status === 'success') {
                            Swal.fire('Updated!', data.message, 'success').then(() => openTraysModal(currentModalPso, currentModalStock));
                        } else {
                            Swal.fire('Error', data.message, 'error');
                        }
                    })
                    .catch(err => Swal.fire('Error', 'Request failed: ' + err, 'error'));
                }
            });
        }
    </script>
</body>
</html>
