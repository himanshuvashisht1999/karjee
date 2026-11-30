<?php
/**
 * Client ID & Name Discrepancy Correction Dashboard
 * Location: krf-orderandsales/temp/clientidcorrection.php
 *
 * Scans, analyzes, and repairs orders where:
 * The Order Client Name does NOT match the Client Master record for that Client ID.
 *
 * Key Capabilities:
 * - Detects "Same Phone, Different Name" scenarios (e.g. JITENDRA KUMAR vs VIRENDRA KUMAR on 9098446760).
 * - Interactive KPI filter cards.
 * - 1-by-1 modal prompt to verify & update: Mobile Number, State, District, City/Village, Tahseel.
 * - Strict PSONO-level updates across all 6 order and transaction tables.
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
$currentUser = $_SESSION['loginname'] ?? $_SESSION['username'] ?? $_SESSION['loginid'] ?? 'Admin User';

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

    // 1. Single 1-by-1 Order Client Details Update (Modal Submission)
    if ($action === 'save_single_order_client') {
        $psono = trim($_POST['psono'] ?? '');
        $clientName = trim($_POST['client_name'] ?? '');
        $mobileNo = trim($_POST['mobile_no'] ?? '');
        $stateName = trim($_POST['state_name'] ?? '');
        $stateId = trim($_POST['state_id'] ?? '');
        $districtName = trim($_POST['district_name'] ?? '');
        $districtId = trim($_POST['district_id'] ?? '');
        $cityName = trim($_POST['city_name'] ?? '');
        $tahseel = trim($_POST['tahseel'] ?? '');
        $deliveryAddress = trim($_POST['delivery_address'] ?? '');
        $resolutionType = trim($_POST['resolution_type'] ?? 'create_new'); // 'create_new' or 'use_existing' or 'update_master'
        $targetClientId = trim($_POST['target_client_id'] ?? '');

        if (empty($psono) || empty($clientName) || empty($mobileNo)) {
            outJson(['status' => 'error', 'message' => 'PSONO, Client Name, and Mobile Number are required.']);
        }

        // Fetch order details
        $psoQ = $db->prepare("SELECT * FROM krf_provisional_sales_order WHERE psono = ? LIMIT 1");
        $psoQ->bind_param("s", $psono);
        $psoQ->execute();
        $order = $psoQ->get_result()->fetch_assoc();
        $psoQ->close();

        if (!$order) {
            outJson(['status' => 'error', 'message' => "Order {$psono} not found."]);
        }

        $companyId = intval($order['companyid'] ?? 19);
        $subcompanyId = intval($order['subcompanyid'] ?? 12);
        $projectId = intval($order['projectid'] ?? 17);

        // Resolve stateid and districtid if missing
        if (empty($stateId) && !empty($stateName)) {
            $stQ = $db->prepare("SELECT stateid FROM master_states WHERE LOWER(TRIM(statename)) = LOWER(TRIM(?)) LIMIT 1");
            if ($stQ) {
                $stQ->bind_param("s", $stateName);
                $stQ->execute();
                $stR = $stQ->get_result()->fetch_assoc();
                if ($stR) $stateId = $stR['stateid'];
                $stQ->close();
            }
        }
        if (empty($districtId) && !empty($districtName)) {
            $dtQ = $db->prepare("SELECT districtid FROM master_districts WHERE LOWER(TRIM(districtname)) = LOWER(TRIM(?)) LIMIT 1");
            if ($dtQ) {
                $dtQ->bind_param("s", $districtName);
                $dtQ->execute();
                $dtR = $dtQ->get_result()->fetch_assoc();
                if ($dtR) $districtId = $dtR['districtid'];
                $dtQ->close();
            }
        }

        if (empty($deliveryAddress)) {
            $deliveryAddress = trim($cityName . ($districtName ? ", " . $districtName : "") . ($stateName ? ", " . $stateName : ""));
        }

        $db->begin_transaction();
        try {
            $finalClientId = '';

            if ($resolutionType === 'create_new') {
                // Generate next clean client_id
                $idQ = $db->query("
                    SELECT IFNULL(MAX(CAST(SUBSTRING(client_id, 2) AS UNSIGNED)), 0) + 1 AS next_num 
                    FROM krf_client_master 
                    WHERE client_id LIKE 'C%'
                ");
                $nextNum = intval($idQ->fetch_assoc()['next_num'] ?? 1);
                $finalClientId = 'C' . str_pad($nextNum, 5, '0', STR_PAD_LEFT);

                // Insert into krf_client_master
                $insMaster = $db->prepare("
                    INSERT INTO krf_client_master (
                        companyid, subcompanyid, projectid, client_id, client_name, 
                        phones, stateid, statename, districtid, districtname, 
                        cityname, tahseel, invoicing_address
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $insMaster->bind_param(
                    "iiissssssssss",
                    $companyId, $subcompanyId, $projectId, $finalClientId, $clientName,
                    $mobileNo, $stateId, $stateName, $districtId, $districtName,
                    $cityName, $tahseel, $deliveryAddress
                );
                if (!$insMaster->execute()) {
                    throw new Exception("Failed to insert client into Master: " . $insMaster->error);
                }
                $insMaster->close();

            } elseif ($resolutionType === 'update_master') {
                // Update existing client master record
                if (empty($targetClientId)) {
                    throw new Exception("Target Client ID to update is missing.");
                }
                $finalClientId = $targetClientId;
                $upMaster = $db->prepare("
                    UPDATE krf_client_master SET 
                        client_name = ?, phones = ?, stateid = ?, statename = ?, 
                        districtid = ?, districtname = ?, cityname = ?, tahseel = ?, invoicing_address = ?
                    WHERE client_id = ?
                ");
                $upMaster->bind_param(
                    "ssssssssss",
                    $clientName, $mobileNo, $stateId, $stateName,
                    $districtId, $districtName, $cityName, $tahseel, $deliveryAddress,
                    $finalClientId
                );
                if (!$upMaster->execute()) {
                    throw new Exception("Failed to update Client Master: " . $upMaster->error);
                }
                $upMaster->close();

            } else {
                // Link to existing verified client ID
                if (empty($targetClientId)) {
                    throw new Exception("Target Client ID cannot be empty.");
                }
                $finalClientId = $targetClientId;
            }

            // -----------------------------------------------------------------
            // UPDATE ORDER & TRANSACTION TABLES ONLY AGAINST THIS PSONO
            // -----------------------------------------------------------------

            // 1. krf_provisional_sales_order
            $u1 = $db->prepare("
                UPDATE krf_provisional_sales_order SET 
                    clientid = ?, clientname = ?, mobileno = ?, 
                    statename = ?, districtname = ?, delivery_address = ?
                WHERE psono = ?
            ");
            $u1->bind_param("sssssss", $finalClientId, $clientName, $mobileNo, $stateName, $districtName, $deliveryAddress, $psono);
            $u1->execute();
            $u1->close();

            // 2. krf_provisional_sales_order_items
            $u2 = $db->prepare("UPDATE krf_provisional_sales_order_items SET clientid = ? WHERE psono = ?");
            $u2->bind_param("ss", $finalClientId, $psono);
            $u2->execute();
            $u2->close();

            // 3. krf_sales_order
            $u3 = $db->prepare("
                UPDATE krf_sales_order SET 
                    clientid = ?, clientname = ?, mobileno = ?, 
                    statename = ?, districtname = ?, delivery_address = ?
                WHERE psono = ?
            ");
            $u3->bind_param("sssssss", $finalClientId, $clientName, $mobileNo, $stateName, $districtName, $deliveryAddress, $psono);
            $u3->execute();
            $u3->close();

            // 4. krf_sales_order_items
            $u4 = $db->prepare("UPDATE krf_sales_order_items SET clientid = ? WHERE psono = ?");
            $u4->bind_param("ss", $finalClientId, $psono);
            $u4->execute();
            $u4->close();

            // 5. krf_production_stockorder
            $u5 = $db->prepare("UPDATE krf_production_stockorder SET clientid = ? WHERE psono = ?");
            $u5->bind_param("ss", $finalClientId, $psono);
            $u5->execute();
            $u5->close();

            // 6. advance_payment_transactions
            $u6 = $db->prepare("UPDATE advance_payment_transactions SET clientid = ?, clientname = ? WHERE invoiceno = ?");
            $u6->bind_param("sss", $finalClientId, $clientName, $psono);
            $u6->execute();
            $u6->close();

            $db->commit();
            outJson([
                'status' => 'success',
                'message' => "Order {$psono} successfully updated with Client ID {$finalClientId} ({$clientName})!",
                'client_id' => $finalClientId,
                'client_name' => $clientName
            ]);
        } catch (Exception $e) {
            $db->rollback();
            outJson(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    // 2. Batch Process for Clean / Verified Selections
    if ($action === 'process_selected') {
        $items = $_POST['items'] ?? [];
        if (!is_array($items) || empty($items)) {
            outJson(['status' => 'error', 'message' => 'No orders selected.']);
        }

        $processedCount = 0;
        $errorCount = 0;
        $logs = [];

        foreach ($items as $item) {
            $psono = trim($item['psono'] ?? '');
            $actionType = trim($item['action_type'] ?? '');
            $targetClientId = trim($item['target_clientid'] ?? '');

            if (empty($psono)) continue;

            $psoStmt = $db->prepare("SELECT * FROM krf_provisional_sales_order WHERE psono = ? LIMIT 1");
            $psoStmt->bind_param("s", $psono);
            $psoStmt->execute();
            $order = $psoStmt->get_result()->fetch_assoc();
            $psoStmt->close();

            if (!$order) {
                $errorCount++;
                $logs[] = ["psono" => $psono, "status" => "error", "message" => "Order not found."];
                continue;
            }

            $orderName = trim($order['clientname'] ?? '');
            $orderPhone = trim($order['mobileno'] ?? '');
            $companyId = intval($order['companyid'] ?? 19);
            $subcompanyId = intval($order['subcompanyid'] ?? 12);
            $projectId = intval($order['projectid'] ?? 17);
            $stateName = trim($order['statename'] ?? '');
            $districtName = trim($order['districtname'] ?? '');
            $delAddress = trim($order['delivery_address'] ?? '');

            $db->begin_transaction();
            try {
                $finalClientId = '';
                $finalClientName = $orderName;

                if ($actionType === 'create_new') {
                    $idQ = $db->query("
                        SELECT IFNULL(MAX(CAST(SUBSTRING(client_id, 2) AS UNSIGNED)), 0) + 1 AS next_num 
                        FROM krf_client_master 
                        WHERE client_id LIKE 'C%'
                    ");
                    $nextNum = intval($idQ->fetch_assoc()['next_num'] ?? 1);
                    $finalClientId = 'C' . str_pad($nextNum, 5, '0', STR_PAD_LEFT);

                    $insMaster = $db->prepare("
                        INSERT INTO krf_client_master (
                            companyid, subcompanyid, projectid, client_id, client_name, 
                            phones, statename, districtname, invoicing_address
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $insMaster->bind_param(
                        "iiissssss",
                        $companyId, $subcompanyId, $projectId, $finalClientId, $finalClientName,
                        $orderPhone, $stateName, $districtName, $delAddress
                    );
                    $insMaster->execute();
                    $insMaster->close();

                } elseif ($actionType === 'use_existing' || $actionType === 'custom_id') {
                    if (empty($targetClientId)) throw new Exception("Target Client ID empty.");
                    $vMaster = $db->prepare("SELECT client_id, client_name FROM krf_client_master WHERE client_id = ? LIMIT 1");
                    $vMaster->bind_param("s", $targetClientId);
                    $vMaster->execute();
                    $mRow = $vMaster->get_result()->fetch_assoc();
                    $vMaster->close();
                    if (!$mRow) throw new Exception("Client ID {$targetClientId} not in Master.");
                    $finalClientId = $mRow['client_id'];
                    $finalClientName = $mRow['client_name'];
                }

                $u1 = $db->prepare("UPDATE krf_provisional_sales_order SET clientid = ?, clientname = ? WHERE psono = ?");
                $u1->bind_param("sss", $finalClientId, $finalClientName, $psono);
                $u1->execute();
                $u1->close();

                $u2 = $db->prepare("UPDATE krf_provisional_sales_order_items SET clientid = ? WHERE psono = ?");
                $u2->bind_param("ss", $finalClientId, $psono);
                $u2->execute();
                $u2->close();

                $u3 = $db->prepare("UPDATE krf_sales_order SET clientid = ?, clientname = ? WHERE psono = ?");
                $u3->bind_param("sss", $finalClientId, $finalClientName, $psono);
                $u3->execute();
                $u3->close();

                $u4 = $db->prepare("UPDATE krf_sales_order_items SET clientid = ? WHERE psono = ?");
                $u4->bind_param("ss", $finalClientId, $psono);
                $u4->execute();
                $u4->close();

                $u5 = $db->prepare("UPDATE krf_production_stockorder SET clientid = ? WHERE psono = ?");
                $u5->bind_param("ss", $finalClientId, $psono);
                $u5->execute();
                $u5->close();

                $u6 = $db->prepare("UPDATE advance_payment_transactions SET clientid = ?, clientname = ? WHERE invoiceno = ?");
                $u6->bind_param("sss", $finalClientId, $finalClientName, $psono);
                $u6->execute();
                $u6->close();

                $db->commit();
                $processedCount++;
                $logs[] = ["psono" => $psono, "status" => "success", "client_id" => $finalClientId, "client_name" => $finalClientName];
            } catch (Exception $ex) {
                $db->rollback();
                $errorCount++;
                $logs[] = ["psono" => $psono, "status" => "error", "message" => $ex->getMessage()];
            }
        }

        outJson([
            'status' => 'success',
            'processed' => $processedCount,
            'errors' => $errorCount,
            'logs' => $logs,
            'message' => "Successfully processed {$processedCount} order(s)."
        ]);
    }
}

// -----------------------------------------------------------------------------
// PRELOAD MASTER STATES & DISTRICTS
// -----------------------------------------------------------------------------
$stQ = $db->query("SELECT stateid, statename FROM master_states WHERE IFNULL(statename,'') != '' ORDER BY statename");
$statesList = [];
while ($stRow = $stQ->fetch_assoc()) {
    $statesList[] = $stRow;
}

$dtQ = $db->query("SELECT stateid, districtid, districtname FROM master_districts WHERE IFNULL(districtname,'') != '' ORDER BY districtname");
$districtsList = [];
while ($dtRow = $dtQ->fetch_assoc()) {
    $districtsList[] = $dtRow;
}

// -----------------------------------------------------------------------------
// DATA RETRIEVAL FOR GRID: ONLY TRUE MISMATCHES (Order Client != Master Owner)
// -----------------------------------------------------------------------------
$gridSql = "
    SELECT 
        p.psono,
        p.companyid,
        p.subcompanyid,
        p.projectid,
        p.clientid AS current_clientid,
        p.clientname AS order_clientname,
        p.mobileno AS order_mobileno,
        p.delivery_address,
        p.districtname,
        p.statename,
        p.created_at,
        c.client_name AS master_clientname,
        c.phones AS master_phones,
        c.cityname AS master_cityname,
        c.tahseel AS master_tahseel,
        so.sono,
        (
            SELECT COUNT(DISTINCT LOWER(TRIM(p2.clientname)))
            FROM krf_provisional_sales_order p2
            WHERE p2.clientid = p.clientid
        ) AS multi_name_count
    FROM krf_provisional_sales_order p
    LEFT JOIN krf_client_master c ON p.clientid = c.client_id
    LEFT JOIN (
        SELECT psono, GROUP_CONCAT(sono SEPARATOR ', ') AS sono
        FROM krf_sales_order
        GROUP BY psono
    ) so ON p.psono = so.psono
    WHERE p.clientid IS NOT NULL AND p.clientid != ''
      AND (
          c.client_id IS NULL 
          OR LOWER(TRIM(p.clientname)) != LOWER(TRIM(c.client_name))
      )
    ORDER BY p.psono DESC
";
$gridRes = $db->query($gridSql);
$rows = [];
$totalDiscrepancies = 0;
$samePhoneDiffNameCount = 0;
$exactMatchCount = 0;
$newClientCount = 0;
$sharedIdCount = 0;

if ($gridRes) {
    while ($row = $gridRes->fetch_assoc()) {
        $totalDiscrepancies++;
        $isShared = (intval($row['multi_name_count'] ?? 0) > 1);
        if ($isShared) $sharedIdCount++;

        $orderPhone = trim($row['order_mobileno'] ?? '');
        $orderName = trim($row['order_clientname'] ?? '');

        $match = null;
        $diagnosticType = 'not_found';

        if (!empty($orderPhone)) {
            $mQ = $db->prepare("
                SELECT client_id, client_name, phones, districtname, statename, cityname, tahseel 
                FROM krf_client_master 
                WHERE phones LIKE ? 
                LIMIT 1
            ");
            $phoneLike = "%" . $orderPhone . "%";
            $mQ->bind_param("s", $phoneLike);
            $mQ->execute();
            $mRes = $mQ->get_result();
            if ($mRes && $mRes->num_rows > 0) {
                $match = $mRes->fetch_assoc();
                if (strtolower(trim($match['client_name'])) === strtolower(trim($orderName))) {
                    $diagnosticType = 'exact_match';
                    $exactMatchCount++;
                } else {
                    $diagnosticType = 'same_phone_diff_name';
                    $samePhoneDiffNameCount++;
                }
            }
            $mQ->close();
        }

        if (!$match && !empty($orderName)) {
            $mQ2 = $db->prepare("
                SELECT client_id, client_name, phones, districtname, statename, cityname, tahseel 
                FROM krf_client_master 
                WHERE LOWER(TRIM(client_name)) = LOWER(TRIM(?))
                LIMIT 1
            ");
            $mQ2->bind_param("s", $orderName);
            $mQ2->execute();
            $mRes2 = $mQ2->get_result();
            if ($mRes2 && $mRes2->num_rows > 0) {
                $match = $mRes2->fetch_assoc();
                $diagnosticType = 'name_match_diff_phone';
            }
            $mQ2->close();
        }

        if ($diagnosticType === 'not_found') {
            $newClientCount++;
        }

        $row['diagnostic_type'] = $diagnosticType;
        $row['is_shared_id'] = $isShared;
        $row['suggested_match'] = $match;
        $rows[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Client ID & Name Discrepancy Correction</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

  <style>
    body {
      font-family: 'Inter', sans-serif;
      background-color: #f1f5f9;
      color: #1e293b;
      padding-bottom: 75px;
    }
    .header-banner {
      background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%);
      color: #fff;
      padding: 1.5rem 2rem;
      border-radius: 12px;
      margin-bottom: 1.5rem;
      box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
    }
    .kpi-card {
      background: #fff;
      border-radius: 12px;
      padding: 1.25rem 1.5rem;
      border: 2px solid transparent;
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
      cursor: pointer;
      user-select: none;
      transition: all 0.2s ease-in-out;
      position: relative;
    }
    .kpi-card:hover {
      transform: translateY(-3px);
      box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
    }
    .kpi-card.active-filter {
      border-color: #2563eb !important;
      background-color: #f0f7ff !important;
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.2) !important;
    }
    .kpi-card.active-filter::after {
      content: "ACTIVE FILTER";
      position: absolute;
      top: 8px;
      right: 12px;
      font-size: 0.65rem;
      font-weight: 700;
      background: #2563eb;
      color: #fff;
      padding: 2px 6px;
      border-radius: 4px;
      letter-spacing: 0.5px;
    }
    .kpi-num {
      font-size: 2rem;
      font-weight: 700;
      line-height: 1.1;
    }
    .table-container {
      background: #fff;
      border-radius: 12px;
      padding: 1.5rem;
      border: 1px solid #e2e8f0;
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
    }
    .badge-pso {
      background-color: #e0f2fe;
      color: #0369a1;
      font-weight: 600;
      font-size: 0.85rem;
      padding: 0.35rem 0.6rem;
      border-radius: 6px;
    }
    .badge-cid {
      background-color: #fee2e2;
      color: #b91c1c;
      font-weight: 700;
      padding: 0.35rem 0.55rem;
      border-radius: 6px;
    }
    .badge-alert {
      background-color: #fef3c7;
      color: #b45309;
      font-weight: 600;
      padding: 0.35rem 0.6rem;
      border-radius: 6px;
      border: 1px solid #fde68a;
    }
    .badge-match {
      background-color: #dcfce7;
      color: #15803d;
      font-weight: 600;
      padding: 0.35rem 0.6rem;
      border-radius: 6px;
    }
    .badge-new {
      background-color: #f3e8ff;
      color: #7e22ce;
      font-weight: 600;
      padding: 0.35rem 0.6rem;
      border-radius: 6px;
    }
    .sticky-actions-bar {
      position: sticky;
      bottom: 15px;
      background: #0f172a;
      color: #fff;
      padding: 1rem 1.5rem;
      border-radius: 12px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.4);
      z-index: 1000;
      margin-top: 1rem;
    }
    .table th {
      background-color: #f8fafc;
      font-size: 0.82rem;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      color: #64748b;
    }
    .row-selected {
      background-color: #eff6ff !important;
    }
    .btn-update-details {
      background-color: #f8fafc;
      border: 1px solid #cbd5e1;
      font-weight: 600;
      font-size: 0.82rem;
      padding: 0.35rem 0.75rem;
      color: #1e293b;
      transition: all 0.15s;
    }
    .btn-update-details:hover {
      background-color: #2563eb;
      color: #fff;
      border-color: #2563eb;
    }
  </style>
</head>
<body>

<div class="container-fluid px-4 py-3">

  <!-- Header Banner -->
  <div class="header-banner d-flex justify-content-between align-items-center">
    <div>
      <h3 class="fw-bold mb-1"><i class="fa-solid fa-users-gear me-2"></i> Client ID & Name Discrepancy Correction</h3>
      <p class="mb-0 opacity-75">Click any card below to filter. For orders with same phone but different name, update 1-by-1 with verified details.</p>
    </div>
    <div>
      <a href="../provisionalsaleorder_review.php" class="btn btn-outline-light btn-sm me-2"><i class="fa fa-arrow-left me-1"></i> Back to Orders</a>
      <button class="btn btn-light btn-sm fw-semibold" onclick="location.reload();"><i class="fa fa-sync-alt me-1"></i> Refresh</button>
    </div>
  </div>

  <!-- Clickable KPI Filter Cards -->
  <div class="row g-3 mb-4">
    <!-- Card 1: All True Discrepancies -->
    <div class="col-md-3">
      <div class="kpi-card border-start border-4 border-danger active-filter" id="card_all" data-filter="all">
        <div class="text-muted small fw-semibold text-uppercase">Total Discrepancies</div>
        <div class="kpi-num text-danger"><?php echo $totalDiscrepancies; ?></div>
        <div class="small text-muted">Click to show all mismatches</div>
      </div>
    </div>

    <!-- Card 2: Same Phone, Different Name -->
    <div class="col-md-3">
      <div class="kpi-card border-start border-4 border-warning" id="card_same_phone_diff_name" data-filter="same_phone_diff_name">
        <div class="text-muted small fw-semibold text-uppercase">Same Phone, Diff Name</div>
        <div class="kpi-num text-warning"><?php echo $samePhoneDiffNameCount; ?></div>
        <div class="small text-muted">Update 1-by-1 with Mobile/City</div>
      </div>
    </div>

    <!-- Card 3: Exact Match in Master -->
    <div class="col-md-3">
      <div class="kpi-card border-start border-4 border-success" id="card_exact_match" data-filter="exact_match">
        <div class="text-muted small fw-semibold text-uppercase">Exact Match in Master</div>
        <div class="kpi-num text-success"><?php echo $exactMatchCount; ?></div>
        <div class="small text-muted">Name & Mobile match another ID</div>
      </div>
    </div>

    <!-- Card 4: New Client (Not in Master) -->
    <div class="col-md-3">
      <div class="kpi-card border-start border-4 border-purple" style="border-left-color: #9333ea !important;" id="card_not_found" data-filter="not_found">
        <div class="text-muted small fw-semibold text-uppercase">New Client (Not in Master)</div>
        <div class="kpi-num" style="color: #9333ea;"><?php echo $newClientCount; ?></div>
        <div class="small text-muted">Clean new Client ID will be created</div>
      </div>
    </div>
  </div>

  <!-- Table Container -->
  <div class="table-container">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
      <div class="d-flex align-items-center gap-2">
        <span class="badge bg-secondary p-2" id="selectedCountBadge"><i class="fa fa-check-square me-1"></i> 0 Orders Selected</span>
        <button class="btn btn-outline-primary btn-sm" id="btnSelectAll"><i class="fa fa-check-double me-1"></i> Select All</button>
        <button class="btn btn-outline-secondary btn-sm" id="btnDeselectAll"><i class="fa fa-times me-1"></i> Deselect All</button>
        <span class="badge bg-light text-dark border p-2" id="activeFilterPill"><i class="fa fa-filter text-primary me-1"></i> Showing: <strong>All Discrepancies (<?php echo $totalDiscrepancies; ?>)</strong></span>
      </div>
      <div>
        <span class="small text-muted"><i class="fa fa-info-circle text-primary me-1"></i> Check the checkbox for an order, then click <strong>Proceed to Selected Order</strong> to edit details.</span>
      </div>
    </div>

    <div class="table-responsive">
      <table id="discrepancyTable" class="table table-hover align-middle mb-0" style="width:100%">
        <thead>
          <tr>
            <th class="text-center" style="width: 40px;"><input type="checkbox" id="thMasterCheck" class="form-check-input"></th>
            <th>PSONO / Date</th>
            <th>Order Client (Actual Customer)</th>
            <th>Wrongly Assigned ID</th>
            <th>Current Master Owner of that ID</th>
            <th>Diagnostic Match</th>
            <th style="min-width: 180px;">Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $idx => $r): 
            $psono = htmlspecialchars($r['psono']);
            $orderName = htmlspecialchars($r['order_clientname']);
            $orderPhone = htmlspecialchars($r['order_mobileno']);
            $orderState = htmlspecialchars($r['statename'] ?? '');
            $orderDistrict = htmlspecialchars($r['districtname'] ?? '');
            $orderCity = htmlspecialchars($r['master_cityname'] ?? '');
            $orderTahseel = htmlspecialchars($r['master_tahseel'] ?? '');
            $orderAddress = htmlspecialchars($r['delivery_address'] ?? '');

            $currCid = htmlspecialchars($r['current_clientid']);
            $masterName = htmlspecialchars($r['master_clientname'] ?? '— (Not Found in Master)');
            $masterPhone = htmlspecialchars($r['master_phones'] ?? '—');
            
            $diagType = $r['diagnostic_type'];
            $match = $r['suggested_match'];
            $matchedCid = $match ? htmlspecialchars($match['client_id']) : '';
            $matchedName = $match ? htmlspecialchars($match['client_name']) : '';
            $matchedPhone = $match ? htmlspecialchars($match['phones']) : '';
          ?>
          <tr id="row_<?php echo $psono; ?>" 
              data-psono="<?php echo $psono; ?>" 
              data-diag-type="<?php echo $diagType; ?>"
              data-clientname="<?php echo $orderName; ?>"
              data-mobileno="<?php echo $orderPhone; ?>"
              data-statename="<?php echo $orderState; ?>"
              data-districtname="<?php echo $orderDistrict; ?>"
              data-cityname="<?php echo $orderCity; ?>"
              data-tahseel="<?php echo $orderTahseel; ?>"
              data-address="<?php echo $orderAddress; ?>"
              data-matched-cid="<?php echo $matchedCid; ?>"
              data-matched-name="<?php echo $matchedName; ?>"
              data-current-cid="<?php echo $currCid; ?>"
              data-current-mastername="<?php echo $masterName; ?>">
            
            <td class="text-center">
              <input type="checkbox" class="form-check-input row-checkbox" value="<?php echo $psono; ?>">
            </td>
            <td>
              <span class="badge-pso"><?php echo $psono; ?></span>
              <?php if (!empty($r['sono'])): ?>
                <div class="small text-muted mt-1"><i class="fa fa-file-invoice text-primary"></i> <?php echo htmlspecialchars($r['sono']); ?></div>
              <?php endif; ?>
              <div class="small text-muted"><?php echo date('d-M-Y', strtotime($r['created_at'])); ?></div>
            </td>
            <td>
              <div class="fw-bold text-dark fs-6"><?php echo $orderName; ?></div>
              <div class="small text-muted"><i class="fa fa-phone text-secondary"></i> <?php echo $orderPhone ?: 'N/A'; ?></div>
              <div class="small text-muted"><i class="fa fa-map-marker-alt text-secondary"></i> <?php echo htmlspecialchars($orderDistrict . ($orderState ? ', ' . $orderState : '')); ?></div>
            </td>
            <td>
              <span class="badge-cid fs-6"><?php echo $currCid; ?></span>
              <?php if ($r['is_shared_id']): ?>
                <div class="badge bg-danger mt-1" style="font-size:0.7rem;"><i class="fa fa-exclamation-triangle"></i> Shared ID (<?php echo $r['multi_name_count']; ?> names)</div>
              <?php endif; ?>
            </td>
            <td>
              <div class="fw-bold text-danger"><?php echo $masterName; ?></div>
              <div class="small text-muted"><i class="fa fa-phone"></i> <?php echo $masterPhone; ?></div>
              <div class="small text-danger fst-italic">≠ Mismatch with Order</div>
            </td>
            <td>
              <?php if ($diagType === 'same_phone_diff_name'): ?>
                <span class="badge-alert"><i class="fa fa-exclamation-circle text-warning me-1"></i> Same Phone, Diff Name!</span>
                <div class="small text-muted mt-1">Master: <strong><?php echo $matchedName; ?></strong> (<?php echo $matchedCid; ?>)</div>
                <div class="small text-danger fw-semibold">Update 1-by-1 with Mobile/City</div>
              <?php elseif ($diagType === 'exact_match'): ?>
                <span class="badge-match"><i class="fa fa-check-circle me-1"></i> Exact Match: <?php echo $matchedCid; ?></span>
                <div class="small text-dark fw-semibold mt-1"><?php echo $matchedName; ?> (<?php echo $matchedPhone; ?>)</div>
              <?php else: ?>
                <span class="badge-new"><i class="fa fa-user-plus me-1"></i> New Client (Not in Master)</span>
                <div class="small text-muted mt-1">Will generate clean next ID</div>
              <?php endif; ?>
            </td>
            <td>
              <button class="btn btn-update-details btn-sm w-100 mb-1 btn-open-modal" data-psono="<?php echo $psono; ?>">
                <i class="fa fa-pencil-alt text-primary me-1"></i> Update Details
              </button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Sticky Actions Bar -->
  <div class="sticky-actions-bar">
    <div class="d-flex align-items-center gap-3">
      <span class="fs-6 fw-bold" id="barSelectedCount">0 Orders Checked</span>
      <span class="text-white-50">|</span>
      <span class="small text-white-50">Check an order and click Proceed to verify and update its Mobile, State, District, and City.</span>
    </div>
    <div class="d-flex align-items-center gap-2">
      <button class="btn btn-warning btn-sm" id="btnSelectVisible"><i class="fa fa-check-square me-1"></i> Select Visible</button>
      <button class="btn btn-primary fw-bold px-4" id="btnProceedSelected" disabled>
        <i class="fa fa-arrow-right me-1"></i> Proceed to Selected Order
      </button>
    </div>
  </div>

</div>

<!-- ========================================================================= -->
<!-- CLIENT DETAILS MODAL (Ask Mobile, State, District, City/Village, Tahseel) -->
<!-- ========================================================================= -->
<div class="modal fade" id="clientDetailsModal" tabindex="-1" aria-labelledby="clientDetailsModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header bg-primary text-white py-3">
        <h5 class="modal-title fw-bold" id="clientDetailsModalLabel">
          <i class="fa fa-user-edit me-2"></i> Update Client Details for Order: <span id="modal_psono_badge" class="badge bg-light text-primary"></span>
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4">
        
        <!-- Warning / Context Banner -->
        <div id="modal_alert_box" class="alert alert-warning d-flex align-items-center mb-3 py-2 px-3 small">
          <i class="fa fa-exclamation-triangle fa-2x me-3 text-warning"></i>
          <div>
            <div class="fw-bold" id="modal_alert_title">Same Phone, Different Name Detected</div>
            <div id="modal_alert_desc">Current Master ID belongs to another customer. Verify and enter correct details below.</div>
          </div>
        </div>

        <form id="clientDetailsForm">
          <input type="hidden" id="modal_psono" name="psono">
          <input type="hidden" id="modal_state_id" name="state_id">
          <input type="hidden" id="modal_district_id" name="district_id">

          <div class="row g-3">
            <!-- Client Name -->
            <div class="col-md-6">
              <label class="form-label fw-bold small text-dark"><i class="fa fa-user me-1 text-primary"></i> Client Name <span class="text-danger">*</span></label>
              <input type="text" class="form-control" id="modal_client_name" name="client_name" required placeholder="Enter customer full name">
            </div>

            <!-- Mobile Number -->
            <div class="col-md-6">
              <label class="form-label fw-bold small text-dark"><i class="fa fa-phone me-1 text-primary"></i> Client Mobile Number <span class="text-danger">*</span></label>
              <input type="tel" class="form-control" id="modal_mobile_no" name="mobile_no" maxlength="10" required placeholder="10-digit mobile number">
            </div>

            <!-- State -->
            <div class="col-md-6">
              <label class="form-label fw-bold small text-dark"><i class="fa fa-map me-1 text-primary"></i> State <span class="text-danger">*</span></label>
              <select class="form-select" id="modal_state_name" name="state_name" required>
                <option value="">-- Select State --</option>
                <?php foreach ($statesList as $st): ?>
                  <option value="<?php echo htmlspecialchars($st['statename']); ?>" data-stateid="<?php echo htmlspecialchars($st['stateid']); ?>">
                    <?php echo htmlspecialchars($st['statename']); ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <!-- District -->
            <div class="col-md-6">
              <label class="form-label fw-bold small text-dark"><i class="fa fa-city me-1 text-primary"></i> District <span class="text-danger">*</span></label>
              <select class="form-select" id="modal_district_name" name="district_name" required>
                <option value="">-- Select District --</option>
              </select>
            </div>

            <!-- City / Village -->
            <div class="col-md-6">
              <label class="form-label fw-bold small text-dark"><i class="fa fa-building me-1 text-primary"></i> City / Village <span class="text-danger">*</span></label>
              <input type="text" class="form-control" id="modal_city_name" name="city_name" placeholder="Enter City, Town, or Village" required>
            </div>

            <!-- Block / Tahseel -->
            <div class="col-md-6">
              <label class="form-label fw-bold small text-dark"><i class="fa fa-landmark me-1 text-primary"></i> Block / Tahseel</label>
              <input type="text" class="form-control" id="modal_tahseel" name="tahseel" placeholder="Enter Block or Tahseel">
            </div>

            <!-- Delivery / Full Address -->
            <div class="col-12">
              <label class="form-label fw-bold small text-dark"><i class="fa fa-location-dot me-1 text-primary"></i> Full Address</label>
              <input type="text" class="form-control" id="modal_delivery_address" name="delivery_address" placeholder="Address">
            </div>
          </div>

          <hr class="my-4">

          <!-- Resolution Action Selection -->
          <div class="mb-3">
            <label class="form-label fw-bold small text-dark text-uppercase">Resolution Mode in Client Master</label>
            <div class="p-3 bg-light rounded-3 border">
              
              <div class="form-check mb-2">
                <input class="form-check-input modal-res-radio" type="radio" name="modal_resolution_type" id="res_create_new" value="create_new" checked>
                <label class="form-check-label fw-bold text-purple" style="color:#7e22ce;" for="res_create_new">
                  <i class="fa fa-plus-circle text-primary me-1"></i> Create New Client ID in Master (Recommended)
                </label>
                <div class="small text-muted ps-4">Creates a brand new Client ID (e.g. C02985) for this customer with the verified details above. Original master owner remains untouched.</div>
              </div>

              <div class="form-check mb-2" id="res_update_master_container">
                <input class="form-check-input modal-res-radio" type="radio" name="modal_resolution_type" id="res_update_master" value="update_master">
                <label class="form-check-label fw-bold text-danger" for="res_update_master">
                  <i class="fa fa-pen-to-square text-danger me-1"></i> Overwrite & Update Existing Client <span id="res_current_cid_badge" class="badge bg-danger"></span>
                </label>
                <div class="small text-muted ps-4">Renames the existing client in Master with the name and details entered above.</div>
              </div>

              <div class="form-check">
                <input class="form-check-input modal-res-radio" type="radio" name="modal_resolution_type" id="res_link_existing" value="use_existing">
                <label class="form-check-label fw-bold text-success" for="res_link_existing">
                  <i class="fa fa-link text-success me-1"></i> Link to Existing Client ID:
                </label>
                <input type="text" class="form-control form-control-sm d-inline-block ms-2" id="modal_target_client_id" style="width: 130px;" placeholder="e.g. C02016">
                <div class="small text-muted ps-4 mt-1">Links this order to an existing registered Client ID without creating a new master record.</div>
              </div>

            </div>
          </div>

          <div class="d-flex justify-content-end gap-2 mt-4">
            <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary px-4 fw-bold" id="btnModalSave">
              <i class="fa fa-save me-1"></i> Confirm & Update Order
            </button>
          </div>
        </form>

      </div>
    </div>
  </div>
</div>

<!-- Scripts -->
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

<script>
// Preloaded Master Data
window.ALL_DISTRICTS = <?php echo json_encode($districtsList); ?>;

$(document).ready(function() {
  let activeCardFilter = 'all';

  // Custom DataTables filter for card clicks
  $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
    if (activeCardFilter === 'all') {
      return true;
    }
    const rowNode = settings.aoData[dataIndex].nTr;
    if (!rowNode) return true;

    const diagType = $(rowNode).attr('data-diag-type') || '';
    if (activeCardFilter === diagType) {
      return true;
    }
    return false;
  });

  const table = $('#discrepancyTable').DataTable({
    pageLength: 25,
    lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, "All"]],
    order: [[1, 'desc']],
    columnDefs: [
      { orderable: false, targets: [0, 6] }
    ],
    language: {
      search: "_INPUT_",
      searchPlaceholder: "Search PSONO, Client Name, Mobile, Client ID..."
    }
  });

  // Card Click Event for Instant Filtering
  $('.kpi-card').on('click', function() {
    $('.kpi-card').removeClass('active-filter');
    $(this).addClass('active-filter');

    activeCardFilter = $(this).data('filter') || 'all';

    let filterLabel = 'All Discrepancies (<?php echo $totalDiscrepancies; ?>)';
    if (activeCardFilter === 'same_phone_diff_name') {
      filterLabel = 'Same Phone, Diff Name (<?php echo $samePhoneDiffNameCount; ?>)';
    } else if (activeCardFilter === 'exact_match') {
      filterLabel = 'Exact Match in Master (<?php echo $exactMatchCount; ?>)';
    } else if (activeCardFilter === 'not_found') {
      filterLabel = 'New Clients (<?php echo $newClientCount; ?>)';
    }

    $('#activeFilterPill').html('<i class="fa fa-filter text-primary me-1"></i> Showing: <strong>' + filterLabel + '</strong>');
    table.draw();
    $('#thMasterCheck').prop('checked', false);
    updateSelectedCount();
  });

  function updateSelectedCount() {
    const checkedCount = $('.row-checkbox:checked').length;
    $('#selectedCountBadge').html('<i class="fa fa-check-square me-1"></i> ' + checkedCount + ' Orders Selected');
    $('#barSelectedCount').text(checkedCount + ' Orders Checked');
    $('#btnProceedSelected').prop('disabled', checkedCount === 0);
  }

  // Row selection handler
  $(document).on('change', '.row-checkbox', function() {
    const $tr = $(this).closest('tr');
    if ($(this).is(':checked')) {
      $tr.addClass('row-selected');
    } else {
      $tr.removeClass('row-selected');
    }
    updateSelectedCount();
  });

  // Master check handler (checks all currently visible rows)
  $('#thMasterCheck').on('change', function() {
    const isChecked = $(this).is(':checked');
    $('#discrepancyTable tbody tr:visible .row-checkbox').prop('checked', isChecked).trigger('change');
  });

  $('#btnSelectAll').on('click', function() {
    $('.row-checkbox').prop('checked', true).trigger('change');
  });

  $('#btnSelectVisible').on('click', function() {
    $('#discrepancyTable tbody tr:visible .row-checkbox').prop('checked', true).trigger('change');
  });

  $('#btnDeselectAll').on('click', function() {
    $('.row-checkbox').prop('checked', false).trigger('change');
  });

  // Helper: Populate districts for given state
  function populateDistricts(stateName, selectedDistrict = '') {
    const $stateOpt = $('#modal_state_name option:selected');
    const stateId = $stateOpt.data('stateid') || '';
    $('#modal_state_id').val(stateId);

    const $distSelect = $('#modal_district_name');
    $distSelect.empty().append('<option value="">-- Select District --</option>');

    if (!stateName) return;

    const filtered = window.ALL_DISTRICTS.filter(function(d) {
      return (stateId && String(d.stateid) === String(stateId)) || 
             (d.statename && d.statename.toLowerCase() === stateName.toLowerCase());
    });

    let foundSelected = false;
    filtered.forEach(function(d) {
      const isSel = (selectedDistrict && d.districtname.toLowerCase() === selectedDistrict.toLowerCase());
      if (isSel) foundSelected = true;
      $distSelect.append(
        $('<option>', {
          value: d.districtname,
          text: d.districtname,
          selected: isSel,
          'data-distid': d.districtid
        })
      );
    });

    if (selectedDistrict && !foundSelected) {
      $distSelect.append($('<option>', { value: selectedDistrict, text: selectedDistrict, selected: true }));
    }

    const $distOpt = $distSelect.find('option:selected');
    $('#modal_district_id').val($distOpt.data('distid') || '');
  }

  $('#modal_state_name').on('change', function() {
    populateDistricts($(this).val());
  });

  $('#modal_district_name').on('change', function() {
    $('#modal_district_id').val($(this).find('option:selected').data('distid') || '');
  });

  // Open Modal for an Order
  function openOrderDetailsModal(psono) {
    const $row = $('#row_' + psono);
    if (!$row.length) return;

    const clientName = $row.data('clientname') || '';
    const mobileNo = $row.data('mobileno') || '';
    const stateName = $row.data('statename') || 'Chhattisgarh';
    const districtName = $row.data('districtname') || '';
    const cityName = $row.data('cityname') || '';
    const tahseel = $row.data('tahseel') || '';
    const address = $row.data('address') || '';
    const currentCid = $row.data('current-cid') || '';
    const masterName = $row.data('current-mastername') || '';
    const matchedCid = $row.data('matched-cid') || '';
    const diagType = $row.data('diag-type') || '';

    $('#modal_psono').val(psono);
    $('#modal_psono_badge').text(psono);
    $('#modal_client_name').val(clientName);
    $('#modal_mobile_no').val(mobileNo);
    $('#modal_city_name').val(cityName);
    $('#modal_tahseel').val(tahseel);
    $('#modal_delivery_address').val(address);

    $('#res_current_cid_badge').text(currentCid + ' (' + masterName + ')');
    $('#modal_target_client_id').val(matchedCid || currentCid);

    // Set State & Districts
    $('#modal_state_name').val(stateName);
    populateDistricts(stateName, districtName);

    // Alert Banner Context
    if (diagType === 'same_phone_diff_name') {
      $('#modal_alert_box').removeClass('alert-info alert-success').addClass('alert-warning').show();
      $('#modal_alert_title').text('Same Phone, Different Name Detected!');
      $('#modal_alert_desc').html(`Mobile <strong>${mobileNo}</strong> is registered in Master to <strong>${masterName}</strong> (${currentCid}), but order is for <strong>${clientName}</strong>.`);
      $('#res_create_new').prop('checked', true);
    } else if (diagType === 'exact_match') {
      $('#modal_alert_box').removeClass('alert-warning alert-info').addClass('alert-success').show();
      $('#modal_alert_title').text('Exact Match Found in Master');
      $('#modal_alert_desc').html(`Customer <strong>${clientName}</strong> already has verified ID: <strong>${matchedCid}</strong> in Client Master.`);
      $('#res_link_existing').prop('checked', true);
    } else {
      $('#modal_alert_box').removeClass('alert-warning alert-success').addClass('alert-info').show();
      $('#modal_alert_title').text('New Customer Registration');
      $('#modal_alert_desc').html(`No master record found for <strong>${clientName}</strong> (${mobileNo}). Please verify city and district to create a new client.`);
      $('#res_create_new').prop('checked', true);
    }

    const modal = new bootstrap.Modal(document.getElementById('clientDetailsModal'));
    modal.show();
  }

  // Row "Update Details" button click
  $(document).on('click', '.btn-open-modal', function() {
    const psono = $(this).data('psono');
    openOrderDetailsModal(psono);
  });

  // Bottom "Proceed to Selected Order" Button Click
  $('#btnProceedSelected').on('click', function() {
    const checkedRows = $('.row-checkbox:checked');
    if (checkedRows.length === 0) {
      Swal.fire('No Selection', 'Please check an order checkbox first.', 'warning');
      return;
    }

    if (checkedRows.length === 1) {
      const psono = $(checkedRows[0]).val();
      openOrderDetailsModal(psono);
    } else {
      // Multiple orders selected
      Swal.fire({
        title: 'Multiple Orders Selected (' + checkedRows.length + ')',
        text: 'For orders with same phone but different names, each order should be verified 1-by-1 with correct city/village. Would you like to start verifying with the first selected order?',
        icon: 'info',
        showCancelButton: true,
        confirmButtonText: '<i class="fa fa-user-edit me-1"></i> Open Details for First Order',
        cancelButtonText: 'Cancel'
      }).then((res) => {
        if (res.isConfirmed) {
          const firstPsono = $(checkedRows[0]).val();
          openOrderDetailsModal(firstPsono);
        }
      });
    }
  });

  // Modal Form Submission
  $('#clientDetailsForm').on('submit', function(e) {
    e.preventDefault();

    const psono = $('#modal_psono').val();
    const clientName = $('#modal_client_name').val().trim();
    const mobileNo = $('#modal_mobile_no').val().trim();
    const stateName = $('#modal_state_name').val();
    const stateId = $('#modal_state_id').val();
    const districtName = $('#modal_district_name').val();
    const districtId = $('#modal_district_id').val();
    const cityName = $('#modal_city_name').val().trim();
    const tahseel = $('#modal_tahseel').val().trim();
    const address = $('#modal_delivery_address').val().trim();
    const resType = $('input[name="modal_resolution_type"]:checked').val() || 'create_new';
    const targetCid = $('#modal_target_client_id').val().trim();

    if (!clientName || !mobileNo || !stateName || !districtName || !cityName) {
      Swal.fire('Required Fields Missing', 'Please fill Client Name, Mobile, State, District, and City/Village.', 'warning');
      return;
    }

    if (!/^[6-9]\d{9}$/.test(mobileNo)) {
      Swal.fire('Invalid Mobile', 'Please enter a valid 10-digit mobile number starting with 6, 7, 8, or 9.', 'warning');
      return;
    }

    $('#btnModalSave').prop('disabled', true).html('<i class="fa fa-spinner fa-spin me-1"></i> Saving...');

    $.ajax({
      url: 'clientidcorrection.php',
      type: 'POST',
      dataType: 'json',
      data: {
        ajax_action: 'save_single_order_client',
        psono: psono,
        client_name: clientName,
        mobile_no: mobileNo,
        state_name: stateName,
        state_id: stateId,
        district_name: districtName,
        district_id: districtId,
        city_name: cityName,
        tahseel: tahseel,
        delivery_address: address,
        resolution_type: resType,
        target_client_id: targetCid
      },
      success: function(resp) {
        $('#btnModalSave').prop('disabled', false).html('<i class="fa fa-save me-1"></i> Confirm & Update Order');
        if (resp.status === 'success') {
          bootstrap.Modal.getInstance(document.getElementById('clientDetailsModal')).hide();
          Swal.fire({
            title: 'Updated Successfully!',
            html: `
              <p class="mb-1">${resp.message}</p>
              <div class="small text-muted">All 6 order and transaction tables have been updated for <strong>${psono}</strong>.</div>
            `,
            icon: 'success',
            confirmButtonText: 'OK'
          }).then(() => {
            location.reload();
          });
        } else {
          Swal.fire('Error', resp.message || 'Failed to update order.', 'error');
        }
      },
      error: function(xhr) {
        $('#btnModalSave').prop('disabled', false).html('<i class="fa fa-save me-1"></i> Confirm & Update Order');
        Swal.fire('Server Error', 'Communication error: ' + xhr.statusText, 'error');
      }
    });
  });
});
</script>

</body>
</html>
