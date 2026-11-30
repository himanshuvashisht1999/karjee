<?php
/**
 * Duplicate Tray (Barcode) Audit & Status/T-Edit Management Tool
 * File: krf-orderandsales/temp/getduplicatetry.php
 * 
 * Features:
 * - Detects all duplicate trays (barcodes) in krf_polyhouse_plant_details
 * - Interactive Grid (DataTables) with 1st column checkbox for selection
 * - Bulk and row-level updates for 'status' and 'tedit' (and 'teditremark')
 * - Smart selection helper (e.g., auto-select duplicate copies while preserving original)
 * - Visual grouping of duplicates with badge counters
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
$currentUser = $_SESSION['loginname'] ?? $_SESSION['username'] ?? $_SESSION['loginid'] ?? 'Admin';

// JSON Response Helper
function respondJson($data) {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// -----------------------------------------------------------------------------
// AJAX CONTROLLER
// -----------------------------------------------------------------------------
if (isset($_REQUEST['ajax_action'])) {
    $action = trim($_REQUEST['ajax_action']);

    // 1. Fetch Duplicate Trays
    if ($action === 'fetch_duplicate_trays') {
        $filterStatus = trim($_REQUEST['status'] ?? '');
        $filterTedit  = trim($_REQUEST['tedit_filter'] ?? '');
        $searchBarcode = trim($_REQUEST['barcode'] ?? '');
        $searchStockOrder = trim($_REQUEST['stockorder_no'] ?? '');

        // Query to find duplicate barcodes
        $whereBarcode = "WHERE p.barcode IS NOT NULL AND p.barcode != ''";
        if (!empty($searchBarcode)) {
            $escBc = $db->real_escape_string($searchBarcode);
            $whereBarcode .= " AND p.barcode LIKE '%{$escBc}%'";
        }
        if (!empty($searchStockOrder)) {
            $escSo = $db->real_escape_string($searchStockOrder);
            $whereBarcode .= " AND p.stockorder_no LIKE '%{$escSo}%'";
        }

        // Subquery finding barcodes having count > 1
        $dupSubquery = "
            SELECT barcode, COUNT(*) as dup_count
            FROM krf_polyhouse_plant_details p
            {$whereBarcode}
            GROUP BY barcode
            HAVING dup_count > 1
        ";

        // Main query joining back to get all instances
        $mainSql = "
            SELECT 
                p.polyhouseplantid,
                p.barcode,
                p.stockorder_no,
                p.sowingbatchno,
                p.sowingplantid,
                p.psono,
                p.productid,
                p.productname,
                p.polyhouseid,
                p.bed_no,
                p.tray_position,
                p.qtypertray,
                p.status,
                p.workingstatus,
                p.health_status,
                p.growth_stage,
                p.tedit,
                p.teditremark,
                p.planted_date,
                p.sowing_date,
                p.created_at,
                p.created_by,
                p.updated_at,
                p.updated_by,
                d.dup_count
            FROM ({$dupSubquery}) d
            INNER JOIN krf_polyhouse_plant_details p ON p.barcode = d.barcode
            WHERE 1=1
        ";

        if (!empty($filterStatus)) {
            $escSt = $db->real_escape_string($filterStatus);
            $mainSql .= " AND p.status = '{$escSt}'";
        }

        if ($filterTedit === 'empty') {
            $mainSql .= " AND (p.tedit IS NULL OR p.tedit = '')";
        } elseif ($filterTedit === 'filled') {
            $mainSql .= " AND (p.tedit IS NOT NULL AND p.tedit != '')";
        }

        $mainSql .= " ORDER BY p.barcode ASC, p.polyhouseplantid ASC";

        $res = $db->query($mainSql);
        if (!$res) {
            respondJson(['status' => 'error', 'message' => 'Query error: ' . $db->error]);
        }

        $rows = [];
        $barcodeGroups = [];
        $totalTeditEmpty = 0;
        $totalTeditFilled = 0;
        $totalActive = 0;
        $totalRemoved = 0;

        while ($r = $res->fetch_assoc()) {
            $bc = $r['barcode'];
            if (!isset($barcodeGroups[$bc])) {
                $barcodeGroups[$bc] = 0;
            }
            $barcodeGroups[$bc]++;
            $r['group_index'] = $barcodeGroups[$bc]; // 1 = first/primary, 2+ = duplicate copies
            $r['is_original'] = ($barcodeGroups[$bc] === 1);

            $hasTedit = (!empty($r['tedit']));
            if ($hasTedit) {
                $totalTeditFilled++;
            } else {
                $totalTeditEmpty++;
            }

            if (in_array(strtolower($r['status']), ['removed', 'tray dead'])) {
                $totalRemoved++;
            } else {
                $totalActive++;
            }

            $rows[] = $r;
        }

        respondJson([
            'status' => 'success',
            'data' => $rows,
            'summary' => [
                'total_groups' => count($barcodeGroups),
                'total_rows'   => count($rows),
                'tedit_empty'  => $totalTeditEmpty,
                'tedit_filled' => $totalTeditFilled,
                'total_active' => $totalActive,
                'total_removed'=> $totalRemoved
            ]
        ]);
    }

    // 2. Update Status and T-Edit
    if ($action === 'update_duplicate_trays') {
        $ids = $_POST['ids'] ?? [];
        $targetStatus = trim($_POST['status'] ?? '');
        $targetTedit  = trim($_POST['tedit'] ?? '');
        $targetRemark = trim($_POST['teditremark'] ?? '');
        $syncWorkingStatus = isset($_POST['sync_workingstatus']) ? (bool)$_POST['sync_workingstatus'] : true;

        if (empty($ids) || !is_array($ids)) {
            respondJson(['status' => 'error', 'message' => 'Please select at least one tray to update.']);
        }

        // Sanitize IDs
        $sanitizedIds = [];
        foreach ($ids as $id) {
            $intId = intval($id);
            if ($intId > 0) {
                $sanitizedIds[] = $intId;
            }
        }

        if (empty($sanitizedIds)) {
            respondJson(['status' => 'error', 'message' => 'Invalid tray IDs provided.']);
        }

        // Validate status from allowed ENUM values
        $validStatuses = [
            'ReadyToAllocated','Allocated','Polyhouse','Internal Dispatch','ReadyToDispatch',
            'Final Dispatch','Healing','Hardening','Clip Stick Removal','Removed','Readytosale',
            'OpenStock','UseForCorrection','Loading','Loaded','Move for Grafting','Grafted',
            'Empty After Grafting','Empty After Shifting','Remove After Over Age','Tray Dead',
            'Bed Shifting','Polyhouse Shifting','reverify','Move for Opensale'
        ];

        if (!empty($targetStatus) && !in_array($targetStatus, $validStatuses)) {
            respondJson(['status' => 'error', 'message' => 'Invalid status selected: ' . htmlspecialchars($targetStatus)]);
        }

        $idList = implode(',', $sanitizedIds);
        $escUser = $db->real_escape_string($currentUser);

        $setParts = [];
        if (!empty($targetStatus)) {
            $escSt = $db->real_escape_string($targetStatus);
            $setParts[] = "status = '{$escSt}'";
            if ($syncWorkingStatus) {
                $setParts[] = "workingstatus = '{$escSt}'";
            }
        }

        // Handle tedit
        $escTedit = $db->real_escape_string($targetTedit);
        $setParts[] = "tedit = '{$escTedit}'";

        if ($targetRemark !== '') {
            $escRemark = $db->real_escape_string($targetRemark);
            $setParts[] = "teditremark = '{$escRemark}'";
        }

        $setParts[] = "updated_at = NOW()";
        $setParts[] = "updated_by = '{$escUser}'";

        if (empty($setParts)) {
            respondJson(['status' => 'error', 'message' => 'No fields to update.']);
        }

        $setSql = implode(', ', $setParts);
        $updateSql = "UPDATE krf_polyhouse_plant_details SET {$setSql} WHERE polyhouseplantid IN ({$idList})";

        $db->begin_transaction();
        try {
            $result = $db->query($updateSql);
            if (!$result) {
                throw new Exception($db->error);
            }
            $affected = $db->affected_rows;
            $db->commit();

            respondJson([
                'status' => 'success',
                'message' => "Successfully updated {$affected} tray record(s).",
                'affected_rows' => $affected
            ]);
        } catch (Exception $e) {
            $db->rollback();
            respondJson(['status' => 'error', 'message' => 'Update failed: ' . $e->getMessage()]);
        }
    }

    // 3. Quick Clean Action (Auto-mark all secondary duplicate copies with status 'Removed' & tedit 'NOW()')
    if ($action === 'quick_clean_duplicates') {
        $cleanTedit = trim($_POST['tedit'] ?? date('Y-m-d H:i:s'));
        $cleanRemark = trim($_POST['teditremark'] ?? 'Duplicate tray removed (Auto-cleaned)');
        $targetStatus = trim($_POST['status'] ?? 'Removed');

        // Subquery finding duplicate barcodes
        $dupQuery = "
            SELECT p.polyhouseplantid, p.barcode
            FROM (
                SELECT barcode
                FROM krf_polyhouse_plant_details
                WHERE barcode IS NOT NULL AND barcode != ''
                GROUP BY barcode
                HAVING COUNT(*) > 1
            ) d
            INNER JOIN krf_polyhouse_plant_details p ON p.barcode = d.barcode
            ORDER BY p.barcode ASC, p.polyhouseplantid ASC
        ";

        $res = $db->query($dupQuery);
        if (!$res) {
            respondJson(['status' => 'error', 'message' => 'Query error: ' . $db->error]);
        }

        $seenBarcodes = [];
        $secondaryIds = [];

        while ($row = $res->fetch_assoc()) {
            $bc = $row['barcode'];
            $id = intval($row['polyhouseplantid']);

            if (!isset($seenBarcodes[$bc])) {
                // First seen instance is preserved as the original
                $seenBarcodes[$bc] = $id;
            } else {
                // Subsequent instances are duplicates to be marked
                $secondaryIds[] = $id;
            }
        }

        if (empty($secondaryIds)) {
            respondJson(['status' => 'info', 'message' => 'No secondary duplicate trays found to clean.']);
        }

        $idList = implode(',', $secondaryIds);
        $escUser = $db->real_escape_string($currentUser);
        $escStatus = $db->real_escape_string($targetStatus);
        $escTedit = $db->real_escape_string($cleanTedit);
        $escRemark = $db->real_escape_string($cleanRemark);

        $updateSql = "
            UPDATE krf_polyhouse_plant_details
            SET status = '{$escStatus}',
                workingstatus = '{$escStatus}',
                tedit = '{$escTedit}',
                teditremark = '{$escRemark}',
                updated_at = NOW(),
                updated_by = '{$escUser}'
            WHERE polyhouseplantid IN ({$idList})
        ";

        $db->begin_transaction();
        try {
            $db->query($updateSql);
            $affected = $db->affected_rows;
            $db->commit();

            respondJson([
                'status' => 'success',
                'message' => "Successfully cleaned {$affected} duplicate trays across " . count($seenBarcodes) . " barcode groups.",
                'affected_rows' => $affected,
                'groups_cleaned' => count($seenBarcodes)
            ]);
        } catch (Exception $e) {
            $db->rollback();
            respondJson(['status' => 'error', 'message' => 'Clean failed: ' . $e->getMessage()]);
        }
    }

    // 4. Delete Duplicate Trays from Database (SQL DELETE - Strictly protects Primary entries)
    if ($action === 'delete_duplicate_trays') {
        $ids = $_POST['ids'] ?? [];
        if (empty($ids) || !is_array($ids)) {
            respondJson(['status' => 'error', 'message' => 'Please select at least one tray to delete.']);
        }

        $sanitizedIds = [];
        foreach ($ids as $id) {
            $intId = intval($id);
            if ($intId > 0) {
                $sanitizedIds[] = $intId;
            }
        }

        if (empty($sanitizedIds)) {
            respondJson(['status' => 'error', 'message' => 'No valid tray IDs provided.']);
        }

        $idList = implode(',', $sanitizedIds);

        // Fetch selected records and barcodes
        $q = $db->query("
            SELECT polyhouseplantid, barcode
            FROM krf_polyhouse_plant_details
            WHERE polyhouseplantid IN ({$idList})
        ");

        if (!$q || $q->num_rows === 0) {
            respondJson(['status' => 'error', 'message' => 'Selected tray records not found in database.']);
        }

        $requestedRows = [];
        $barcodes = [];
        while ($r = $q->fetch_assoc()) {
            $requestedRows[] = $r;
            $barcodes[] = "'" . $db->real_escape_string($r['barcode']) . "'";
        }

        // For each barcode, find the MIN(polyhouseplantid) which is the PRIMARY record
        $bcList = implode(',', array_unique($barcodes));
        $primaryQuery = $db->query("
            SELECT barcode, MIN(polyhouseplantid) as primary_id
            FROM krf_polyhouse_plant_details
            WHERE barcode IN ({$bcList})
            GROUP BY barcode
        ");

        $primaryMap = [];
        if ($primaryQuery) {
            while ($p = $primaryQuery->fetch_assoc()) {
                $primaryMap[$p['barcode']] = intval($p['primary_id']);
            }
        }

        $deletableIds = [];
        $protectedIds = [];

        foreach ($requestedRows as $r) {
            $id = intval($r['polyhouseplantid']);
            $bc = $r['barcode'];
            $primId = $primaryMap[$bc] ?? 0;

            if ($id === $primId) {
                // Primary record: strictly PROTECT, do NOT remove from database!
                $protectedIds[] = $id;
            } else {
                // Secondary duplicate copy: allowed to remove from database
                $deletableIds[] = $id;
            }
        }

        if (empty($deletableIds)) {
            respondJson([
                'status' => 'warning',
                'message' => 'No records were deleted! All ' . count($protectedIds) . ' selected entries are Primary (Original) records and cannot be removed from the database.',
                'protected_count' => count($protectedIds),
                'deleted_count' => 0
            ]);
        }

        $delList = implode(',', $deletableIds);

        $db->begin_transaction();
        try {
            $delRes = $db->query("DELETE FROM krf_polyhouse_plant_details WHERE polyhouseplantid IN ({$delList})");
            if (!$delRes) {
                throw new Exception($db->error);
            }
            $deletedCount = $db->affected_rows;
            $db->commit();

            $msg = "Successfully removed {$deletedCount} duplicate entry(ies) from the database.";
            if (count($protectedIds) > 0) {
                $msg .= " (" . count($protectedIds) . " primary entry(ies) were protected and NOT deleted).";
            }

            respondJson([
                'status' => 'success',
                'message' => $msg,
                'deleted_count' => $deletedCount,
                'protected_count' => count($protectedIds)
            ]);
        } catch (Exception $e) {
            $db->rollback();
            respondJson(['status' => 'error', 'message' => 'Failed to delete from database: ' . $e->getMessage()]);
        }
    }

    respondJson(['status' => 'error', 'message' => 'Invalid action']);
}

// -----------------------------------------------------------------------------
// HTML PAGE RENDER
// -----------------------------------------------------------------------------
$enumStatuses = [
    'Removed' => 'Removed (Recommended for Duplicates)',
    'Polyhouse' => 'Polyhouse',
    'Readytosale' => 'Readytosale',
    'Tray Dead' => 'Tray Dead',
    'UseForCorrection' => 'UseForCorrection',
    'Allocated' => 'Allocated',
    'Final Dispatch' => 'Final Dispatch',
    'Move for Opensale' => 'Move for Opensale',
    'Move for Grafting' => 'Move for Grafting',
    'Grafted' => 'Grafted',
    'Empty After Grafting' => 'Empty After Grafting',
    'Empty After Shifting' => 'Empty After Shifting',
    'Remove After Over Age' => 'Remove After Over Age',
    'reverify' => 'reverify',
    'Loading' => 'Loading',
    'Loaded' => 'Loaded',
    'Healing' => 'Healing',
    'Hardening' => 'Hardening',
    'Clip Stick Removal' => 'Clip Stick Removal',
    'Internal Dispatch' => 'Internal Dispatch',
    'ReadyToDispatch' => 'ReadyToDispatch',
    'ReadyToAllocated' => 'ReadyToAllocated',
    'Bed Shifting' => 'Bed Shifting',
    'Polyhouse Shifting' => 'Polyhouse Shifting',
    'OpenStock' => 'OpenStock'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Duplicate Tray Management & Status/T-Edit Update | Karjee Farm</title>
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    
    <!-- FontAwesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- DataTables 1.13.7 CSS -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/select/1.7.0/css/select.bootstrap5.min.css">
    
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        :root {
            --brand-primary: #059669;
            --brand-dark: #064e3b;
            --brand-accent: #0284c7;
            --brand-danger: #dc2626;
            --brand-warning: #d97706;
            --bg-page: #f1f5f9;
            --card-border: #e2e8f0;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background-color: var(--bg-page);
            color: #1e293b;
            padding-bottom: 80px;
        }

        .header-banner {
            background: linear-gradient(135deg, #064e3b 0%, #059669 50%, #0d9488 100%);
            color: white;
            padding: 24px 0;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            margin-bottom: 24px;
        }

        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 18px 20px;
            border: 1px solid var(--card-border);
            box-shadow: 0 2px 8px rgba(0,0,0,0.03);
            transition: all 0.2s ease;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(0,0,0,0.06);
        }
        .stat-num {
            font-size: 1.85rem;
            font-weight: 700;
            line-height: 1.2;
            font-family: 'JetBrains Mono', monospace;
        }
        .stat-label {
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #64748b;
        }

        .action-panel {
            background: white;
            border-radius: 12px;
            border: 1px solid var(--card-border);
            box-shadow: 0 2px 10px rgba(0,0,0,0.04);
            padding: 20px;
            margin-bottom: 20px;
        }

        .table-container {
            background: white;
            border-radius: 12px;
            border: 1px solid var(--card-border);
            box-shadow: 0 4px 14px rgba(0,0,0,0.04);
            padding: 20px;
        }

        table.dataTable {
            font-size: 0.88rem;
            border-collapse: separate !important;
            border-spacing: 0;
        }
        table.dataTable thead th {
            background-color: #f8fafc;
            color: #475569;
            font-weight: 600;
            border-bottom: 2px solid #cbd5e1 !important;
            vertical-align: middle;
            white-space: nowrap;
        }
        table.dataTable tbody td {
            vertical-align: middle;
            padding: 10px 12px;
        }

        .barcode-mono {
            font-family: 'JetBrains Mono', monospace;
            font-weight: 600;
            color: #0f172a;
        }

        .group-odd {
            background-color: #ffffff !important;
        }
        .group-even {
            background-color: #f8fafc !important;
        }
        .row-original {
            border-left: 4px solid #10b981 !important;
        }
        .row-duplicate {
            border-left: 4px solid #f59e0b !important;
        }

        .badge-status {
            font-size: 0.78rem !important;
            font-weight: 600 !important;
            padding: 5px 10px !important;
            border-radius: 6px !important;
            display: inline-block !important;
            text-align: center !important;
            letter-spacing: 0.3px;
            box-shadow: 0 1px 2px rgba(0,0,0,0.08);
            /* Default fallback: solid dark background with bold white text */
            background-color: #475569 !important;
            color: #ffffff !important;
            white-space: nowrap;
        }
        .status-Polyhouse { background-color: #0284c7 !important; color: #ffffff !important; }
        .status-Removed { background-color: #dc2626 !important; color: #ffffff !important; }
        .status-Readytosale { background-color: #16a34a !important; color: #ffffff !important; }
        .status-Allocated { background-color: #d97706 !important; color: #ffffff !important; }
        .status-TrayDead { background-color: #475569 !important; color: #ffffff !important; }
        .status-FinalDispatch { background-color: #9333ea !important; color: #ffffff !important; }
        .status-MoveforOpensale { background-color: #0891b2 !important; color: #ffffff !important; }
        .status-MoveforGrafting { background-color: #0d9488 !important; color: #ffffff !important; }
        .status-Grafted { background-color: #059669 !important; color: #ffffff !important; }
        .status-EmptyAfterGrafting { background-color: #64748b !important; color: #ffffff !important; }
        .status-EmptyAfterShifting { background-color: #64748b !important; color: #ffffff !important; }
        .status-RemoveAfterOverAge { background-color: #b91c1c !important; color: #ffffff !important; }
        .status-reverify { background-color: #ea580c !important; color: #ffffff !important; }
        .status-Loading { background-color: #4f46e5 !important; color: #ffffff !important; }
        .status-Loaded { background-color: #4338ca !important; color: #ffffff !important; }
        .status-Healing { background-color: #2563eb !important; color: #ffffff !important; }
        .status-Hardening { background-color: #3b82f6 !important; color: #ffffff !important; }
        .status-ClipStickRemoval { background-color: #7c3aed !important; color: #ffffff !important; }
        .status-InternalDispatch { background-color: #8b5cf6 !important; color: #ffffff !important; }
        .status-ReadyToDispatch { background-color: #10b981 !important; color: #ffffff !important; }
        .status-ReadyToAllocated { background-color: #f59e0b !important; color: #ffffff !important; }
        .status-BedShifting { background-color: #6366f1 !important; color: #ffffff !important; }
        .status-PolyhouseShifting { background-color: #6366f1 !important; color: #ffffff !important; }
        .status-OpenStock { background-color: #0284c7 !important; color: #ffffff !important; }
        .status-UseForCorrection { background-color: #e11d48 !important; color: #ffffff !important; }

        .tedit-tag {
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.78rem;
            padding: 2px 6px;
            border-radius: 4px;
            background: #f1f5f9;
            color: #334155;
            border: 1px solid #cbd5e1;
        }

        .custom-chk {
            width: 19px;
            height: 19px;
            cursor: pointer;
        }

        .floating-action-bar {
            position: fixed;
            bottom: 20px;
            left: 50%;
            transform: translateX(-50%);
            background: #1e293b;
            color: white;
            padding: 12px 24px;
            border-radius: 50px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.25);
            display: flex;
            align-items: center;
            gap: 16px;
            z-index: 1050;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .floating-action-bar.hidden {
            transform: translate(-50%, 150%);
            opacity: 0;
            pointer-events: none;
        }
    </style>
</head>
<body>

    <!-- Header Banner -->
    <div class="header-banner">
        <div class="container-fluid px-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div>
                    <h2 class="mb-1 fw-bold text-white d-flex align-items-center gap-2">
                        <i class="fa-solid fa-clone text-warning"></i>
                        Duplicate Tray (Try) Auditor & Status/T-Edit Update
                    </h2>
                    <p class="mb-0 text-white-50 small">
                        Find duplicate tray barcodes in <code>krf_polyhouse_plant_details</code> and update their <code>status</code> &amp; <code>tedit</code>.
                    </p>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-warning fw-semibold shadow-sm" id="btnQuickCleanModal">
                        <i class="fa-solid fa-wand-magic-sparkles me-1"></i> Auto-Clean All Duplicates
                    </button>
                    <button class="btn btn-light fw-semibold shadow-sm" id="btnRefreshGrid">
                        <i class="fa-solid fa-arrows-rotate me-1"></i> Refresh
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="container-fluid px-4">

        <!-- KPI Summary Cards -->
        <div class="row g-3 mb-4">
            <div class="col-xl-3 col-md-6">
                <div class="stat-card d-flex align-items-center justify-content-between">
                    <div>
                        <div class="stat-label">Duplicate Barcodes</div>
                        <div class="stat-num text-danger" id="statTotalGroups">0</div>
                        <small class="text-muted">Unique tray barcodes with &gt;1 entry</small>
                    </div>
                    <div class="fs-1 text-danger opacity-25">
                        <i class="fa-solid fa-barcode"></i>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card d-flex align-items-center justify-content-between">
                    <div>
                        <div class="stat-label">Total Duplicate Trays</div>
                        <div class="stat-num text-primary" id="statTotalRows">0</div>
                        <small class="text-muted">Total physical tray rows in database</small>
                    </div>
                    <div class="fs-1 text-primary opacity-25">
                        <i class="fa-solid fa-layer-group"></i>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card d-flex align-items-center justify-content-between">
                    <div>
                        <div class="stat-label">Pending Action (Empty T-Edit)</div>
                        <div class="stat-num text-warning" id="statTeditEmpty">0</div>
                        <small class="text-muted">Trays without <code>tedit</code> timestamp/flag</small>
                    </div>
                    <div class="fs-1 text-warning opacity-25">
                        <i class="fa-solid fa-clock"></i>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card d-flex align-items-center justify-content-between">
                    <div>
                        <div class="stat-label">Processed (With T-Edit)</div>
                        <div class="stat-num text-success" id="statTeditFilled">0</div>
                        <small class="text-muted">Trays already marked / cleaned</small>
                    </div>
                    <div class="fs-1 text-success opacity-25">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter & Bulk Update Operations Panel -->
        <div class="action-panel">
            <div class="row g-3 align-items-end">
                <!-- Filters -->
                <div class="col-lg-2 col-md-4">
                    <label class="form-label fw-semibold small text-muted">Status Filter</label>
                    <select class="form-select form-select-sm" id="filterStatus">
                        <option value="">All Statuses</option>
                        <option value="Polyhouse">Polyhouse</option>
                        <option value="Removed">Removed</option>
                        <option value="Readytosale">Readytosale</option>
                        <option value="Allocated">Allocated</option>
                        <option value="Final Dispatch">Final Dispatch</option>
                        <option value="Move for Opensale">Move for Opensale</option>
                        <option value="Tray Dead">Tray Dead</option>
                    </select>
                </div>
                <div class="col-lg-2 col-md-4">
                    <label class="form-label fw-semibold small text-muted">T-Edit Filter</label>
                    <select class="form-select form-select-sm" id="filterTedit">
                        <option value="" selected>All Duplicate Trays</option>
                        <option value="empty">Only Empty T-Edit (Needs Clean)</option>
                        <option value="filled">Only Has T-Edit (Cleaned)</option>
                    </select>
                </div>
                <div class="col-lg-2 col-md-4">
                    <label class="form-label fw-semibold small text-muted">Barcode Search</label>
                    <input type="text" class="form-control form-select-sm" id="searchBarcode" placeholder="e.g. AQX096 or TRY...">
                </div>
                <div class="col-lg-2 col-md-4">
                    <label class="form-label fw-semibold small text-muted">Stock Order No</label>
                    <input type="text" class="form-control form-select-sm" id="searchStockOrder" placeholder="e.g. KFP6126">
                </div>
                <div class="col-lg-2 col-md-4 d-flex gap-2">
                    <button class="btn btn-sm btn-primary flex-grow-1 fw-semibold" id="btnApplyFilter">
                        <i class="fa-solid fa-filter me-1"></i> Apply Filter
                    </button>
                    <button class="btn btn-sm btn-outline-secondary" id="btnResetFilter" title="Reset Filters">
                        <i class="fa-solid fa-rotate-left"></i>
                    </button>
                </div>
            </div>

            <hr class="my-3 text-muted">

            <!-- Selection and Bulk Action Toolbar -->
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="fw-semibold text-secondary small me-1">Smart Select:</span>
                    <button class="btn btn-sm btn-outline-primary" id="btnSelectAll">
                        <i class="fa-regular fa-square-check me-1"></i> Select All
                    </button>
                    <button class="btn btn-sm btn-outline-secondary" id="btnDeselectAll">
                        <i class="fa-regular fa-square me-1"></i> Deselect All
                    </button>
                    <button class="btn btn-sm btn-outline-warning text-dark fw-semibold" id="btnSelectDuplicatesOnly" title="Selects duplicate copies only while leaving the 1st original tray unselected">
                        <i class="fa-solid fa-clone me-1 text-warning"></i> Select Duplicate Copies Only
                    </button>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <button class="btn btn-sm btn-danger fw-semibold" id="btnDeleteSelectedDbTop" title="Delete selected duplicate copies from the database (Primary records are protected)">
                        <i class="fa-solid fa-trash-can me-1"></i> Delete Selected from DB
                    </button>
                    <span class="badge bg-dark fs-6 px-3 py-2" id="selectedCountBadge">0 trays selected</span>
                </div>
            </div>
        </div>

        <!-- Grid Container -->
        <div class="table-container">
            <div class="table-responsive">
                <table id="trayGrid" class="table table-hover w-100 align-middle">
                    <thead>
                        <tr>
                            <th style="width: 40px;" class="text-center">
                                <input type="checkbox" class="form-check-input custom-chk" id="checkAllMaster" title="Select / Deselect All">
                            </th>
                            <th>Tray ID</th>
                            <th>Barcode</th>
                            <th>Role / Duplicate</th>
                            <th>Status</th>
                            <th>T-Edit</th>
                            <th>T-Edit Remark</th>
                            <th>Product Name</th>
                            <th>Stock Order No</th>
                            <th>Batch No</th>
                            <th>Polyhouse / Bed</th>
                            <th>Created At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- Populated by DataTables via AJAX -->
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- Floating Bulk Update Action Bar (Sticky at bottom when items selected) -->
    <div class="floating-action-bar hidden" id="floatingActionBar">
        <div class="d-flex align-items-center gap-2">
            <i class="fa-solid fa-check-circle text-success fs-5"></i>
            <span class="fw-bold" id="floatingCountText">0 trays selected</span>
        </div>
        <div class="vr bg-secondary my-1"></div>
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-sm btn-primary fw-semibold" id="btnOpenBulkModal">
                <i class="fa-solid fa-pen-to-square me-1"></i> Update Status &amp; T-Edit
            </button>
            <button class="btn btn-sm btn-warning text-dark fw-semibold" id="btnQuickMarkRemoved" title="Set status='Removed' and tedit=NOW()">
                <i class="fa-solid fa-tag me-1"></i> Mark Status Removed
            </button>
            <button class="btn btn-sm btn-danger fw-semibold" id="btnDeleteDbFloating" title="Permanently delete duplicate entries from database (Primary records are protected)">
                <i class="fa-solid fa-trash-can me-1"></i> Delete Duplicates from DB
            </button>
            <button class="btn btn-sm btn-outline-light" id="btnCancelSelection" title="Clear Selection">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
    </div>

    <!-- Modal: Bulk Update Status and T-Edit -->
    <div class="modal fade" id="modalBulkUpdate" tabindex="-1" aria-labelledby="modalBulkUpdateLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content shadow-lg border-0">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="modalBulkUpdateLabel">
                        <i class="fa-solid fa-pen-to-square me-2"></i> Update Status &amp; T-Edit
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-info py-2 px-3 small d-flex align-items-center gap-2 mb-3">
                        <i class="fa-solid fa-info-circle fs-5"></i>
                        <div>
                            Updating <strong id="modalSelectedCount">0</strong> selected tray record(s) in <code>krf_polyhouse_plant_details</code>.
                        </div>
                    </div>

                    <form id="formBulkUpdate">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">New Status <span class="text-danger">*</span></label>
                            <select class="form-select" id="bulkTargetStatus" required>
                                <?php foreach ($enumStatuses as $val => $label): ?>
                                    <option value="<?= htmlspecialchars($val) ?>" <?= ($val === 'Removed') ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted">For duplicate entries, 'Removed' is the standard status.</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">T-Edit Value (tedit) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="bulkTargetTedit" required value="<?= date('Y-m-d H:i:s') ?>">
                                <button class="btn btn-outline-secondary" type="button" id="btnSetTeditNow" title="Set Current Timestamp">
                                    <i class="fa-regular fa-clock me-1"></i> Now
                                </button>
                                <button class="btn btn-outline-secondary" type="button" id="btnSetTeditRm" title="Set 'rm'">
                                    'rm'
                                </button>
                            </div>
                            <small class="text-muted">Standard format is timestamp (<code><?= date('Y-m-d H:i:s') ?></code>) or flag (<code>rm</code>).</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">T-Edit Remark (teditremark)</label>
                            <input type="text" class="form-control" id="bulkTargetRemark" value="Duplicate tray removed">
                        </div>

                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" role="switch" id="bulkSyncWorkingStatus" checked>
                            <label class="form-check-label small" for="bulkSyncWorkingStatus">
                                Also synchronize <code>workingstatus</code> to match <code>status</code>
                            </label>
                        </div>
                    </form>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-success fw-semibold" id="btnConfirmBulkUpdate">
                        <i class="fa-solid fa-floppy-disk me-1"></i> Save &amp; Apply Update
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: Auto-Clean All Duplicates Confirmation -->
    <div class="modal fade" id="modalAutoClean" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content shadow-lg border-0">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title fw-bold">
                        <i class="fa-solid fa-wand-magic-sparkles me-2"></i> Auto-Clean All Duplicate Trays
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="mb-2">
                        This automated routine will scan every duplicate barcode in <code>krf_polyhouse_plant_details</code>:
                    </p>
                    <ul class="text-muted small mb-3">
                        <li><strong>Preserves 1st Tray:</strong> The primary original record (lowest ID) remains intact.</li>
                        <li><strong>Cleans Subsequent Copies:</strong> All duplicate copies are marked as:
                            <ul>
                                <li><code>status</code> &rarr; <strong>Removed</strong></li>
                                <li><code>workingstatus</code> &rarr; <strong>Removed</strong></li>
                                <li><code>tedit</code> &rarr; <strong>Current Timestamp</strong></li>
                                <li><code>teditremark</code> &rarr; <strong>Duplicate tray removed (Auto-cleaned)</strong></li>
                            </ul>
                        </li>
                    </ul>
                    <div class="alert alert-warning py-2 small mb-0">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i> This operation will modify all secondary duplicate trays across the database.
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-warning fw-bold" id="btnConfirmAutoClean">
                        <i class="fa-solid fa-check-double me-1"></i> Execute Auto-Clean
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts: jQuery, Bootstrap 5, DataTables -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.bootstrap5.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>

    <script>
    $(document).ready(function() {
        let selectedTrayIds = new Set();
        let bulkModal = new bootstrap.Modal(document.getElementById('modalBulkUpdate'));
        let autoCleanModal = new bootstrap.Modal(document.getElementById('modalAutoClean'));

        // Initialize DataTable
        const table = $('#trayGrid').DataTable({
            processing: true,
            pageLength: 50,
            lengthMenu: [[25, 50, 100, 250, -1], [25, 50, 100, 250, "All"]],
            order: [[2, 'asc'], [1, 'asc']], // Order by Barcode, then ID
            dom: "<'row mb-2'<'col-sm-12 col-md-6 d-flex align-items-center gap-2'lB><'col-sm-12 col-md-6'f>>" +
                 "<'row'<'col-sm-12'tr>>" +
                 "<'row mt-2'<'col-sm-12 col-md-5'i><'col-sm-12 col-md-7'p>>",
            buttons: [
                {
                    extend: 'excelHtml5',
                    text: '<i class="fa-solid fa-file-excel me-1"></i> Excel',
                    className: 'btn btn-sm btn-outline-success',
                    exportOptions: { columns: [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11] }
                },
                {
                    extend: 'print',
                    text: '<i class="fa-solid fa-print me-1"></i> Print',
                    className: 'btn btn-sm btn-outline-dark',
                    exportOptions: { columns: [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11] }
                }
            ],
            ajax: {
                url: 'getduplicatetry.php',
                type: 'POST',
                data: function(d) {
                    d.ajax_action = 'fetch_duplicate_trays';
                    d.status = $('#filterStatus').val();
                    d.tedit_filter = $('#filterTedit').val();
                    d.barcode = $('#searchBarcode').val();
                    d.stockorder_no = $('#searchStockOrder').val();
                },
                dataSrc: function(json) {
                    if (json.status !== 'success') {
                        Swal.fire('Error', json.message || 'Failed to load duplicate trays', 'error');
                        return [];
                    }

                    // Update KPI counters
                    $('#statTotalGroups').text(json.summary.total_groups.toLocaleString());
                    $('#statTotalRows').text(json.summary.total_rows.toLocaleString());
                    $('#statTeditEmpty').text(json.summary.tedit_empty.toLocaleString());
                    $('#statTeditFilled').text(json.summary.tedit_filled.toLocaleString());

                    return json.data;
                }
            },
            columns: [
                // 0: Checkbox
                {
                    data: 'polyhouseplantid',
                    orderable: false,
                    searchable: false,
                    className: 'text-center',
                    render: function(data, type, row) {
                        const isChecked = selectedTrayIds.has(String(data)) ? 'checked' : '';
                        const isDup = !row.is_original;
                        return `<input type="checkbox" class="form-check-input custom-chk row-chk" 
                                    value="${data}" 
                                    data-barcode="${row.barcode}" 
                                    data-is-duplicate="${isDup ? '1' : '0'}" 
                                    ${isChecked}>`;
                    }
                },
                // 1: ID
                {
                    data: 'polyhouseplantid',
                    render: function(data) {
                        return `<span class="badge bg-light text-dark border">#${data}</span>`;
                    }
                },
                // 2: Barcode
                {
                    data: 'barcode',
                    render: function(data, type, row) {
                        return `<div class="d-flex align-items-center gap-1">
                                    <span class="barcode-mono">${data}</span>
                                    <span class="badge rounded-pill bg-danger-subtle text-danger border border-danger-subtle" title="${row.dup_count} instances of this barcode">
                                        ${row.dup_count}x
                                    </span>
                                </div>`;
                    }
                },
                // 3: Role / Duplicate Rank
                {
                    data: 'is_original',
                    render: function(data, type, row) {
                        if (data) {
                            return `<span class="badge bg-success-subtle text-success border border-success-subtle">
                                        <i class="fa-solid fa-star me-1"></i> Primary (#${row.group_index})
                                    </span>`;
                        } else {
                            return `<span class="badge bg-warning-subtle text-warning border border-warning-subtle">
                                        <i class="fa-solid fa-copy me-1"></i> Duplicate (#${row.group_index})
                                    </span>`;
                        }
                    }
                },
                // 4: Status
                {
                    data: 'status',
                    render: function(data) {
                        if (!data || data.trim() === '') {
                            return `<span class="badge bg-secondary text-white">Not Set</span>`;
                        }
                        const cleanSt = data.replace(/\s+/g, '');
                        return `<span class="badge badge-status status-${cleanSt}">${data}</span>`;
                    }
                },
                // 5: T-Edit
                {
                    data: 'tedit',
                    render: function(data) {
                        if (data && data.trim() !== '') {
                            return `<span class="tedit-tag"><i class="fa-solid fa-tag me-1 text-primary"></i>${data}</span>`;
                        }
                        return `<span class="text-muted fst-italic small">Empty</span>`;
                    }
                },
                // 6: T-Edit Remark
                {
                    data: 'teditremark',
                    render: function(data) {
                        return data ? `<span class="small text-truncate d-inline-block" style="max-width: 140px;" title="${data}">${data}</span>` : '-';
                    }
                },
                // 7: Product Name
                {
                    data: 'productname',
                    render: function(data) {
                        return data ? `<span class="small fw-medium" title="${data}">${data}</span>` : '-';
                    }
                },
                // 8: Stock Order No
                {
                    data: 'stockorder_no',
                    render: function(data) {
                        return data ? `<code class="text-primary">${data}</code>` : '-';
                    }
                },
                // 9: Batch No
                {
                    data: 'sowingbatchno',
                    render: function(data) {
                        return data ? `<span class="small">${data}</span>` : '-';
                    }
                },
                // 10: Polyhouse / Bed
                {
                    data: null,
                    render: function(data, type, row) {
                        const ph = row.polyhouseid ? `PH-${row.polyhouseid}` : '';
                        const bed = row.bed_no || '';
                        return `<span class="small text-muted">${[ph, bed].filter(Boolean).join(' / ') || '-'}</span>`;
                    }
                },
                // 11: Created At
                {
                    data: 'created_at',
                    render: function(data) {
                        return data ? `<span class="small text-muted">${data.substring(0, 16)}</span>` : '-';
                    }
                },
                // 12: Actions
                {
                    data: null,
                    orderable: false,
                    searchable: false,
                    className: 'text-center text-nowrap',
                    render: function(data, type, row) {
                        const isDup = !row.is_original;
                        const deleteBtn = isDup
                            ? `<button class="btn btn-sm btn-outline-danger py-0 px-2 btn-delete-db-single" 
                                    data-id="${row.polyhouseplantid}"
                                    data-barcode="${row.barcode || ''}"
                                    title="Delete Duplicate Entry from Database">
                                    <i class="fa-solid fa-trash-can"></i>
                               </button>`
                            : `<button class="btn btn-sm btn-light border py-0 px-2 text-muted btn-primary-locked" 
                                    data-id="${row.polyhouseplantid}"
                                    data-barcode="${row.barcode || ''}"
                                    title="Protected: Primary original entry cannot be removed from database"
                                    type="button">
                                    <i class="fa-solid fa-shield-halved text-success"></i>
                               </button>`;

                        return `<div class="btn-group btn-group-sm">
                                    <button class="btn btn-sm btn-outline-primary py-0 px-2 btn-edit-single" 
                                        data-id="${row.polyhouseplantid}"
                                        data-barcode="${row.barcode || ''}"
                                        data-status="${row.status || ''}"
                                        data-tedit="${row.tedit || ''}"
                                        data-remark="${row.teditremark || ''}"
                                        title="Edit Status & T-Edit">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </button>
                                    ${deleteBtn}
                                </div>`;
                    }
                }
            ],
            rowCallback: function(row, data) {
                // Add left border indicator
                if (data.is_original) {
                    $(row).addClass('row-original');
                } else {
                    $(row).addClass('row-duplicate');
                }
            },
            drawCallback: function() {
                updateSelectionUI();
            }
        });

        // Sync UI for selection counts
        function updateSelectionUI() {
            const count = selectedTrayIds.size;
            $('#selectedCountBadge').text(`${count} tray${count === 1 ? '' : 's'} selected`);
            $('#floatingCountText').text(`${count} tray${count === 1 ? '' : 's'} selected`);
            $('#modalSelectedCount').text(count);

            if (count > 0) {
                $('#floatingActionBar').removeClass('hidden');
                $('#selectedCountBadge').removeClass('bg-dark').addClass('bg-primary');
            } else {
                $('#floatingActionBar').addClass('hidden');
                $('#selectedCountBadge').removeClass('bg-primary').addClass('bg-dark');
            }

            // Update master check state
            const allCheckboxes = $('#trayGrid tbody input.row-chk');
            const totalOnPage = allCheckboxes.length;
            const checkedOnPage = allCheckboxes.filter(':checked').length;
            if (totalOnPage > 0 && checkedOnPage === totalOnPage) {
                $('#checkAllMaster').prop('checked', true).prop('indeterminate', false);
            } else if (checkedOnPage > 0) {
                $('#checkAllMaster').prop('checked', false).prop('indeterminate', true);
            } else {
                $('#checkAllMaster').prop('checked', false).prop('indeterminate', false);
            }
        }

        // Row Checkbox Click
        $('#trayGrid tbody').on('change', 'input.row-chk', function() {
            const id = String($(this).val());
            if ($(this).is(':checked')) {
                selectedTrayIds.add(id);
            } else {
                selectedTrayIds.delete(id);
            }
            updateSelectionUI();
        });

        // Master Checkbox Click
        $('#checkAllMaster').on('change', function() {
            const isChecked = $(this).is(':checked');
            $('#trayGrid tbody input.row-chk').each(function() {
                const id = String($(this).val());
                $(this).prop('checked', isChecked);
                if (isChecked) {
                    selectedTrayIds.add(id);
                } else {
                    selectedTrayIds.delete(id);
                }
            });
            updateSelectionUI();
        });

        // Smart Select: Select All Across Data
        $('#btnSelectAll').on('click', function() {
            table.rows().every(function() {
                const rowData = this.data();
                if (rowData && rowData.polyhouseplantid) {
                    selectedTrayIds.add(String(rowData.polyhouseplantid));
                }
            });
            $('#trayGrid tbody input.row-chk').prop('checked', true);
            updateSelectionUI();
        });

        // Smart Select: Deselect All
        $('#btnDeselectAll, #btnCancelSelection').on('click', function() {
            selectedTrayIds.clear();
            $('#trayGrid tbody input.row-chk').prop('checked', false);
            $('#checkAllMaster').prop('checked', false).prop('indeterminate', false);
            updateSelectionUI();
        });

        // Smart Select: Select Duplicate Copies Only (Keeps 1st instance unselected)
        $('#btnSelectDuplicatesOnly').on('click', function() {
            selectedTrayIds.clear();
            table.rows().every(function() {
                const rowData = this.data();
                if (rowData && rowData.polyhouseplantid && !rowData.is_original) {
                    selectedTrayIds.add(String(rowData.polyhouseplantid));
                }
            });
            $('#trayGrid tbody input.row-chk').each(function() {
                const isDup = $(this).data('is-duplicate') === 1;
                $(this).prop('checked', isDup);
            });
            updateSelectionUI();
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'info',
                title: `Selected ${selectedTrayIds.size} duplicate copies (preserved primary originals)`,
                showConfirmButton: false,
                timer: 3000
            });
        });

        // Filter Handlers
        $('#btnApplyFilter').on('click', function() {
            table.ajax.reload();
        });
        $('#btnResetFilter').on('click', function() {
            $('#filterStatus').val('');
            $('#filterTedit').val('empty');
            $('#searchBarcode').val('');
            $('#searchStockOrder').val('');
            table.ajax.reload();
        });
        $('#btnRefreshGrid').on('click', function() {
            table.ajax.reload(null, false);
        });

        // Quick button helpers inside Bulk Modal
        $('#btnSetTeditNow').on('click', function() {
            const now = new Date();
            const yyyy = now.getFullYear();
            const mm = String(now.getMonth() + 1).padStart(2, '0');
            const dd = String(now.getDate()).padStart(2, '0');
            const hh = String(now.getHours()).padStart(2, '0');
            const mi = String(now.getMinutes()).padStart(2, '0');
            const ss = String(now.getSeconds()).padStart(2, '0');
            $('#bulkTargetTedit').val(`${yyyy}-${mm}-${dd} ${hh}:${mi}:${ss}`);
        });
        $('#btnSetTeditRm').on('click', function() {
            $('#bulkTargetTedit').val('rm');
        });

        // Open Bulk Update Modal
        $('#btnOpenBulkModal').on('click', function() {
            if (selectedTrayIds.size === 0) {
                Swal.fire('Warning', 'Please select at least one tray from the grid.', 'warning');
                return;
            }
            $('#btnSetTeditNow').trigger('click');
            bulkModal.show();
        });

        // Single Row Edit Button
        $('#trayGrid tbody').on('click', '.btn-edit-single', function() {
            const id = String($(this).data('id'));
            const st = $(this).data('status');
            const tedit = $(this).data('tedit') || '';
            const remark = $(this).data('remark') || '';

            selectedTrayIds.clear();
            selectedTrayIds.add(id);
            $('#trayGrid tbody input.row-chk').prop('checked', false);
            $(`#trayGrid tbody input.row-chk[value="${id}"]`).prop('checked', true);
            updateSelectionUI();

            if (st) $('#bulkTargetStatus').val(st);
            $('#bulkTargetTedit').val(tedit || new Date().toISOString().slice(0, 19).replace('T', ' '));
            $('#bulkTargetRemark').val(remark || 'Duplicate tray updated');

            bulkModal.show();
        });

        // Single Row Delete Duplicate from Database Button
        $('#trayGrid tbody').on('click', '.btn-delete-db-single', function() {
            const id = String($(this).data('id'));
            const barcode = $(this).data('barcode') || '';

            Swal.fire({
                title: 'Delete from Database?',
                html: `Are you sure you want to permanently <strong>DELETE</strong> duplicate tray entry <strong>#${id}</strong> (Barcode: <code>${barcode}</code>) from the database?<br><br>
                       <div class="alert alert-success py-2 mb-2 small text-start">
                           <i class="fa-solid fa-shield-halved me-1"></i> <strong>Safety Guard:</strong> The primary original tray for <code>${barcode}</code> will remain completely intact.
                       </div>
                       <small class="text-danger"><i class="fa-solid fa-triangle-exclamation me-1"></i> This record will be permanently deleted from <code>krf_polyhouse_plant_details</code>.</small>`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#64748b',
                confirmButtonText: '<i class="fa-solid fa-trash-can me-1"></i> Yes, Delete from DB'
            }).then((res) => {
                if (res.isConfirmed) {
                    Swal.fire({
                        title: 'Deleting...',
                        text: 'Removing duplicate record from database',
                        allowOutsideClick: false,
                        didOpen: () => Swal.showLoading()
                    });

                    $.ajax({
                        url: 'getduplicatetry.php',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            ajax_action: 'delete_duplicate_trays',
                            ids: [id]
                        },
                        success: function(response) {
                            if (response.status === 'success') {
                                selectedTrayIds.delete(id);
                                updateSelectionUI();
                                table.ajax.reload(null, false);
                                Swal.fire('Deleted!', response.message, 'success');
                            } else if (response.status === 'warning') {
                                Swal.fire('Protected!', response.message, 'warning');
                            } else {
                                Swal.fire('Error', response.message || 'Delete failed', 'error');
                            }
                        },
                        error: function() {
                            Swal.fire('Error', 'Server request failed', 'error');
                        }
                    });
                }
            });
        });

        // Click on Protected Primary Entry (Shield icon)
        $('#trayGrid tbody').on('click', '.btn-primary-locked', function() {
            const id = $(this).data('id');
            const barcode = $(this).data('barcode') || '';
            Swal.fire({
                icon: 'info',
                title: 'Primary Entry Protected',
                html: `Tray <strong>#${id}</strong> is the <strong>Primary (Original)</strong> entry for barcode <code>${barcode}</code>.<br><br>
                       <span class="badge bg-success px-3 py-2 fs-6"><i class="fa-solid fa-shield-halved me-1"></i> Cannot be deleted from database</span><br><br>
                       Only duplicate copies (<span class="badge bg-warning text-dark">Duplicate #2+</span>) can be removed from the database to ensure the original tray history is never lost.`
            });
        });

        // Bulk Delete Duplicates from Database (Hooked to Top and Floating action buttons)
        function executeBulkDeleteFromDb() {
            const ids = Array.from(selectedTrayIds);
            if (ids.length === 0) {
                Swal.fire('Warning', 'Please select at least one tray from the grid.', 'warning');
                return;
            }

            // Inspect which selected IDs are duplicates vs primary
            let dupCount = 0;
            let primCount = 0;
            table.rows().every(function() {
                const rowData = this.data();
                if (rowData && selectedTrayIds.has(String(rowData.polyhouseplantid))) {
                    if (rowData.is_original) {
                        primCount++;
                    } else {
                        dupCount++;
                    }
                }
            });

            if (dupCount === 0) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Cannot Delete Primary Trays',
                    html: `All <strong>${primCount}</strong> selected tray(s) are <strong>Primary (Original)</strong> records.<br><br>
                           <span class="badge bg-success p-2 fs-6"><i class="fa-solid fa-shield-halved me-1"></i> Primary records are protected and cannot be removed from the database.</span><br><br>
                           Please select duplicate copies (marked with <span class="badge bg-warning text-dark">Duplicate #2+</span>) to remove them.`
                });
                return;
            }

            let htmlNotice = `Are you sure you want to permanently <strong>DELETE ${dupCount}</strong> duplicate tray record(s) from the database?<br><br>`;
            if (primCount > 0) {
                htmlNotice += `<div class="alert alert-info py-2 mb-2 small text-start">
                                  <i class="fa-solid fa-shield-halved me-1"></i> <strong>${primCount} Primary Tray(s) Protected:</strong> Primary original trays will NOT be touched.
                               </div>`;
            }
            htmlNotice += `<small class="text-danger"><i class="fa-solid fa-triangle-exclamation me-1"></i> Only verified duplicate copies will be permanently deleted from <code>krf_polyhouse_plant_details</code>.</small>`;

            Swal.fire({
                title: 'Delete Duplicates from Database?',
                html: htmlNotice,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#64748b',
                confirmButtonText: `<i class="fa-solid fa-trash-can me-1"></i> Yes, Delete ${dupCount} Duplicate(s)`
            }).then((res) => {
                if (res.isConfirmed) {
                    Swal.fire({
                        title: 'Deleting...',
                        text: 'Removing duplicates from database',
                        allowOutsideClick: false,
                        didOpen: () => Swal.showLoading()
                    });

                    $.ajax({
                        url: 'getduplicatetry.php',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            ajax_action: 'delete_duplicate_trays',
                            ids: ids
                        },
                        success: function(response) {
                            if (response.status === 'success') {
                                selectedTrayIds.clear();
                                updateSelectionUI();
                                table.ajax.reload(null, false);
                                Swal.fire('Deleted!', response.message, 'success');
                            } else if (response.status === 'warning') {
                                Swal.fire('Protected', response.message, 'warning');
                            } else {
                                Swal.fire('Error', response.message || 'Delete failed', 'error');
                            }
                        },
                        error: function() {
                            Swal.fire('Error', 'Server request failed', 'error');
                        }
                    });
                }
            });
        }

        $('#btnDeleteSelectedDbTop, #btnDeleteDbFloating').on('click', executeBulkDeleteFromDb);

        // Confirm Bulk Update Execution
        $('#btnConfirmBulkUpdate').on('click', function() {
            const ids = Array.from(selectedTrayIds);
            if (ids.length === 0) {
                Swal.fire('Warning', 'No trays selected.', 'warning');
                return;
            }

            const targetStatus = $('#bulkTargetStatus').val();
            const targetTedit  = $('#bulkTargetTedit').val().trim();
            const targetRemark = $('#bulkTargetRemark').val().trim();
            const syncWorking  = $('#bulkSyncWorkingStatus').is(':checked') ? 1 : 0;

            if (!targetTedit) {
                Swal.fire('Validation', 'Please provide a value for T-Edit (e.g. current date/time or "rm").', 'warning');
                return;
            }

            Swal.fire({
                title: 'Confirm Update',
                html: `Are you sure you want to update <strong>${ids.length}</strong> tray(s)?<br><br>
                       <strong>New Status:</strong> <span class="badge bg-primary">${targetStatus}</span><br>
                       <strong>T-Edit:</strong> <code>${targetTedit}</code><br>
                       <strong>Remark:</strong> <em>${targetRemark || '-'}</em>`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#059669',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Yes, Update Trays'
            }).then((res) => {
                if (res.isConfirmed) {
                    Swal.fire({
                        title: 'Updating...',
                        text: 'Applying changes to database',
                        allowOutsideClick: false,
                        didOpen: () => Swal.showLoading()
                    });

                    $.ajax({
                        url: 'getduplicatetry.php',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            ajax_action: 'update_duplicate_trays',
                            ids: ids,
                            status: targetStatus,
                            tedit: targetTedit,
                            teditremark: targetRemark,
                            sync_workingstatus: syncWorking
                        },
                        success: function(response) {
                            if (response.status === 'success') {
                                bulkModal.hide();
                                selectedTrayIds.clear();
                                updateSelectionUI();
                                table.ajax.reload(null, false);
                                Swal.fire('Success', response.message, 'success');
                            } else {
                                Swal.fire('Error', response.message || 'Update failed', 'error');
                            }
                        },
                        error: function(xhr, status, error) {
                            Swal.fire('Server Error', error || 'Failed to communicate with server', 'error');
                        }
                    });
                }
            });
        });

        // Quick Mark Removed (From Floating Bar)
        $('#btnQuickMarkRemoved').on('click', function() {
            const ids = Array.from(selectedTrayIds);
            if (ids.length === 0) return;

            const now = new Date().toISOString().slice(0, 19).replace('T', ' ');

            Swal.fire({
                title: 'Quick Mark as Removed',
                html: `Mark <strong>${ids.length}</strong> selected tray(s) as:<br>
                       - Status: <strong>Removed</strong><br>
                       - T-Edit: <code>${now}</code><br>
                       - Remark: <em>Duplicate tray removed</em>`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Yes, Mark Removed'
            }).then((res) => {
                if (res.isConfirmed) {
                    Swal.fire({
                        title: 'Updating...',
                        didOpen: () => Swal.showLoading()
                    });

                    $.ajax({
                        url: 'getduplicatetry.php',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            ajax_action: 'update_duplicate_trays',
                            ids: ids,
                            status: 'Removed',
                            tedit: now,
                            teditremark: 'Duplicate tray removed',
                            sync_workingstatus: 1
                        },
                        success: function(response) {
                            if (response.status === 'success') {
                                selectedTrayIds.clear();
                                updateSelectionUI();
                                table.ajax.reload(null, false);
                                Swal.fire('Success', response.message, 'success');
                            } else {
                                Swal.fire('Error', response.message, 'error');
                            }
                        },
                        error: function() {
                            Swal.fire('Error', 'Server request failed', 'error');
                        }
                    });
                }
            });
        });

        // Auto-Clean All Duplicates Modal Trigger
        $('#btnQuickCleanModal').on('click', function() {
            autoCleanModal.show();
        });

        // Auto-Clean Execute
        $('#btnConfirmAutoClean').on('click', function() {
            autoCleanModal.hide();
            Swal.fire({
                title: 'Auto-Cleaning Duplicates...',
                text: 'Analyzing duplicate barcode groups and updating secondary records',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });

            $.ajax({
                url: 'getduplicatetry.php',
                type: 'POST',
                dataType: 'json',
                data: {
                    ajax_action: 'quick_clean_duplicates',
                    status: 'Removed',
                    tedit: new Date().toISOString().slice(0, 19).replace('T', ' '),
                    teditremark: 'Duplicate tray removed (Auto-cleaned)'
                },
                success: function(response) {
                    if (response.status === 'success') {
                        selectedTrayIds.clear();
                        updateSelectionUI();
                        table.ajax.reload();
                        Swal.fire('Clean Complete', response.message, 'success');
                    } else if (response.status === 'info') {
                        Swal.fire('Clean', response.message, 'info');
                    } else {
                        Swal.fire('Error', response.message, 'error');
                    }
                },
                error: function() {
                    Swal.fire('Error', 'Failed to execute auto-clean', 'error');
                }
            });
        });
    });
    </script>
</body>
</html>
