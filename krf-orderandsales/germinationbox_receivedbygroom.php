<?php
include('../header.php');
include('functions/product_functions.php');
include('functions/vendor_functions.php');
include('functions/seed_functions.php');
date_default_timezone_set("Asia/Calcutta");
$mdid = "";
if (isset($_GET['mdid'])) {
    $mdid = $_GET['mdid'];
}
$dddr = loginmodulesdetails_frommaster($authconn, $companyid, $subcompanyid, $projectid, "moduleid", $mdid);
$groupid = "";
if (count($dddr) > 0) {
    $groupid = $dddr[0]['groupid'];
}
?>
<!-- Google Fonts: Outfit & Inter -->
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<!-- Bootstrap CSS -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<!-- Font Awesome & Bootstrap Icons -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">

<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>

<!-- QR Code Scanner Library -->
<script src="https://unpkg.com/html5-qrcode@2.3.7/html5-qrcode.min.js"></script>

<style>
    :root {
        --primary-blue: #0d6efd;
        --secondary-blue: #0284c7;
        --primary-green: #10b981;
        --secondary-green: #059669;
        --warning-amber: #f59e0b;
        --danger-red: #ef4444;
        --app-bg: #f1f5f9;
        --card-bg: #ffffff;
        --text-dark: #0f172a;
        --text-muted: #64748b;
        --border-color: #e2e8f0;
        --app-radius-lg: 20px;
        --app-radius-md: 14px;
        --app-radius-sm: 10px;
        --card-shadow: 0 4px 20px -2px rgba(15, 23, 42, 0.08);
    }

    *, *::before, *::after {
        box-sizing: border-box;
    }

    body {
        font-family: 'Outfit', 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        background-color: var(--app-bg);
        color: var(--text-dark);
        -webkit-font-smoothing: antialiased;
    }

    /* --- Universal Word-Wrap & Anti-Overlap System --- */
    .btn, button, input[type="button"], input[type="submit"], 
    .btn-update-top, .btn-refresh, .btn-mobile-action, .confirm-btn-premium,
    #captureScanBtn, #startScan, #stopScan, #toggleFlash, #ManualStartScan,
    #fetchManualgbox, #topConfirmGboxBtn, #confirmGboxReceivedbtn, .btn-remove-box {
        white-space: normal !important;
        word-wrap: break-word !important;
        overflow-wrap: break-word !important;
        word-break: break-word !important;
        line-height: 1.35 !important;
        text-align: center;
        min-height: 42px;
        height: auto;
    }

    .badge {
        white-space: normal !important;
        word-break: break-word !important;
        overflow-wrap: break-word !important;
        line-height: 1.25 !important;
    }

    /* Prevent clipping and overlap on all text containers */
    .text-no-overlap {
        overflow-wrap: break-word !important;
        word-break: break-word !important;
        white-space: normal !important;
    }

    /* --- Mobile App Frame Container --- */
    /* Mobile-first: sleek app frame max 680px, expands smoothly on tablet/desktop */
    .app-mobile-container {
        width: 100%;
        max-width: 680px;
        margin: 0 auto;
        padding: 10px 12px 140px;
        transition: max-width 0.25s ease, width 0.25s ease;
    }

    @media (min-width: 992px) {
        .app-mobile-container {
            width: 98% !important;
            max-width: 1400px !important;
            margin: 0 auto !important;
            padding: 20px 24px 120px !important;
        }
    }

    /* --- Mobile App Header --- */
    .mobile-app-header {
        background: linear-gradient(135deg, #0d6efd 0%, #0284c7 100%);
        border-radius: var(--app-radius-lg);
        padding: 0.9rem 1.2rem;
        color: white;
        margin-bottom: 0.85rem;
        box-shadow: 0 10px 25px rgba(13, 110, 253, 0.2);
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        position: relative;
        overflow: hidden;
        border: none;
    }

    .mobile-app-header::after {
        content: '';
        position: absolute;
        top: -30px;
        right: -30px;
        width: 120px;
        height: 120px;
        background: radial-gradient(circle, rgba(255, 255, 255, 0.2) 0%, rgba(255, 255, 255, 0) 70%);
        pointer-events: none;
    }

    .header-icon-circle {
        width: 44px;
        height: 44px;
        background: rgba(255, 255, 255, 0.2);
        border: 1.5px solid rgba(255, 255, 255, 0.35);
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 14px;
        font-size: 1.3rem;
        flex-shrink: 0;
        backdrop-filter: blur(4px);
    }

    .header-text-block {
        flex: 1;
        min-width: 0;
    }

    .header-text-block h5 {
        font-weight: 800;
        margin: 0;
        letter-spacing: -0.3px;
        font-size: 1.15rem;
        line-height: 1.25;
        word-break: break-word;
    }

    .header-subtitle {
        font-size: 0.75rem;
        opacity: 0.9;
        font-weight: 500;
        display: flex;
        align-items: center;
        gap: 6px;
        margin-top: 2px;
    }

    .btn-refresh {
        background: rgba(255, 255, 255, 0.18) !important;
        border: 1px solid rgba(255, 255, 255, 0.4) !important;
        color: white !important;
        padding: 0.5rem 1rem !important;
        border-radius: 12px !important;
        font-weight: 700 !important;
        font-size: 0.82rem !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 6px !important;
        backdrop-filter: blur(8px) !important;
        transition: all 0.2s ease !important;
        cursor: pointer;
    }

    .btn-refresh:hover, .btn-refresh:active {
        background: rgba(255, 255, 255, 0.3) !important;
        color: white !important;
        transform: scale(0.97);
    }

    /* --- Mobile Sticky Quick-Action Bar --- */
    .top-action-bar {
        background: rgba(255, 255, 255, 0.98);
        backdrop-filter: blur(12px);
        border-radius: var(--app-radius-md);
        padding: 0.75rem 0.9rem;
        box-shadow: 0 8px 24px rgba(13, 110, 253, 0.12);
        border: 1.5px solid #0d6efd;
        margin-bottom: 0.85rem;
        position: sticky;
        top: 8px;
        z-index: 1020;
        transition: all 0.25s ease;
    }

    .btn-update-top {
        background: linear-gradient(135deg, #10b981 0%, #059669 100%) !important;
        border: none !important;
        color: white !important;
        border-radius: 12px !important;
        font-weight: 700 !important;
        font-size: 0.92rem !important;
        padding: 0.65rem 1rem !important;
        min-height: 46px !important;
        height: auto !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 8px !important;
        flex-wrap: wrap !important;
        box-shadow: 0 4px 14px rgba(16, 185, 129, 0.3) !important;
        transition: all 0.25s ease !important;
        cursor: pointer;
    }

    .btn-update-top:hover:not(:disabled) {
        transform: translateY(-2px);
        box-shadow: 0 6px 18px rgba(16, 185, 129, 0.45) !important;
    }

    .btn-update-top:active:not(:disabled) {
        transform: scale(0.97);
    }

    .btn-update-top:disabled {
        background: #94a3b8 !important;
        box-shadow: none !important;
        cursor: not-allowed;
        opacity: 0.65;
    }

    /* --- Content Cards --- */
    .content-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: var(--app-radius-lg);
        padding: 1.15rem;
        box-shadow: var(--card-shadow);
        margin-bottom: 1rem !important;
        transition: all 0.2s ease;
    }

    .card-title-premium {
        font-size: 0.98rem;
        font-weight: 800;
        color: var(--text-dark);
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        flex-wrap: wrap;
    }

    /* --- Today's Stats Cards --- */
    .stats-card-modern {
        background: #ffffff;
        border-radius: 16px;
        padding: 0.85rem 1rem;
        border: 1px solid #e2e8f0;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.03);
        display: flex;
        align-items: center;
        gap: 12px;
        height: 100%;
        transition: all 0.2s ease;
    }

    .stats-card-modern:hover {
        border-color: #cbd5e1;
        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06);
    }

    .stats-icon-circle {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
        color: white;
        flex-shrink: 0;
    }

    .stats-info-block {
        flex: 1;
        min-width: 0;
    }

    .stats-label {
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        color: var(--text-muted);
        letter-spacing: 0.4px;
        margin-bottom: 2px;
        line-height: 1.2;
        word-break: break-word;
    }

    .stats-value {
        font-size: 1.15rem;
        font-weight: 800;
        color: var(--text-dark);
        line-height: 1.2;
        word-break: break-word;
    }

    /* --- Scanner Interface --- */
    .scanner-wrapper {
        background: #f8fafc;
        border-radius: var(--app-radius-lg);
        padding: 1.25rem;
        border: 2px solid #e2e8f0;
        text-align: center;
        margin-bottom: 1rem;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        position: relative;
        overflow: hidden;
    }

    .scanner-active {
        border-color: var(--primary-blue);
        background: #ffffff;
        box-shadow: 0 12px 36px rgba(13, 110, 253, 0.12);
    }

    .reader-container {
        position: relative;
        width: 100%;
        max-width: 320px;
        margin: 0 auto;
        border-radius: 20px;
        overflow: hidden;
        background: #000;
        box-shadow: 0 12px 30px rgba(0, 0, 0, 0.22);
    }

    #reader {
        width: 100% !important;
        border: none !important;
    }

    #reader video {
        border-radius: 20px;
        object-fit: cover;
    }

    /* Custom Scanner Overlay */
    .scanner-overlay {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        z-index: 5;
        pointer-events: none;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .scan-region-highlight {
        position: absolute;
        width: 220px;
        height: 220px;
        border: 2px solid rgba(255, 255, 255, 0.4);
        border-radius: 20px;
        box-shadow: 0 0 0 4000px rgba(0, 0, 0, 0.5);
    }

    .scan-line {
        position: absolute;
        width: 100%;
        height: 4px;
        background: linear-gradient(to right, transparent, var(--primary-blue), transparent);
        box-shadow: 0 0 15px var(--primary-blue);
        top: 0;
        z-index: 10;
        animation: scanMove 2.5s ease-in-out infinite;
    }

    @keyframes scanMove {
        0% { top: 10%; opacity: 0; }
        20% { opacity: 1; }
        80% { opacity: 1; }
        100% { top: 90%; opacity: 0; }
    }

    .scanner-corner {
        position: absolute;
        width: 28px;
        height: 28px;
        border: 4px solid var(--primary-blue);
        z-index: 11;
    }

    .corner-tl { top: 0; left: 0; border-right: none; border-bottom: none; border-top-left-radius: 10px; }
    .corner-tr { top: 0; right: 0; border-left: none; border-bottom: none; border-top-right-radius: 10px; }
    .corner-bl { bottom: 0; left: 0; border-right: none; border-top: none; border-bottom-left-radius: 10px; }
    .corner-br { bottom: 0; right: 0; border-left: none; border-top: none; border-bottom-right-radius: 10px; }

    .scan-success-flash {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(16, 185, 129, 0.4);
        z-index: 20;
        display: none;
        animation: flashAnim 0.5s ease-out;
    }

    @keyframes flashAnim {
        0% { opacity: 1; }
        100% { opacity: 0; }
    }

    /* Dynamic Scanner State Borders */
    .scanner-wrapper.scanner-not-captured {
        border-color: #ef4444 !important;
        box-shadow: 0 12px 30px rgba(239, 68, 68, 0.15) !important;
    }
    .scanner-wrapper.scanner-not-captured .scanner-corner {
        border-color: #ef4444 !important;
    }
    .scanner-wrapper.scanner-not-captured .scan-line {
        background: linear-gradient(to right, transparent, #ef4444, transparent) !important;
        box-shadow: 0 0 15px #ef4444 !important;
    }

    .scanner-wrapper.scanner-captured {
        border-color: #10b981 !important;
        box-shadow: 0 12px 30px rgba(16, 185, 129, 0.2) !important;
        background: #f0fdf4 !important;
    }
    .scanner-wrapper.scanner-captured .scanner-corner {
        border-color: #10b981 !important;
    }
    .scanner-wrapper.scanner-captured .scan-line {
        background: linear-gradient(to right, transparent, #10b981, transparent) !important;
        box-shadow: 0 0 15px #10b981 !important;
    }

    .scanner-wrapper.scanner-duplicate {
        border-color: #f59e0b !important;
        box-shadow: 0 12px 30px rgba(245, 158, 11, 0.25) !important;
        background: #fffbeb !important;
    }
    .scanner-wrapper.scanner-duplicate .scanner-corner {
        border-color: #f59e0b !important;
    }
    .scanner-wrapper.scanner-duplicate .scan-line {
        background: linear-gradient(to right, transparent, #f59e0b, transparent) !important;
        box-shadow: 0 0 15px #f59e0b !important;
    }

    /* --- Mobile Action Buttons --- */
    .btn-mobile-action {
        border-radius: 12px;
        padding: 0.55rem 1rem;
        font-size: 0.85rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        transition: all 0.2s ease;
        min-height: 42px;
        height: auto;
        white-space: normal !important;
        word-break: break-word !important;
    }

    .btn-mobile-action:active {
        transform: scale(0.96);
    }

    /* --- Manual Input Styling (Screenshot Match) --- */
    .manual-input-group {
        border: 1.5px solid #cbd5e1;
        border-radius: 14px;
        background: #ffffff;
        transition: all 0.2s ease;
        overflow: hidden;
    }

    .manual-input-group:focus-within {
        border-color: #0d6efd !important;
        box-shadow: 0 0 0 3.5px rgba(13, 110, 253, 0.2) !important;
    }

    .manual-input-group .form-control {
        border: none !important;
        outline: none !important;
        box-shadow: none !important;
        background: transparent !important;
    }

    .manual-input-group .input-group-text {
        border: none !important;
        background: transparent !important;
    }

    .btn-verify-main {
        background: #0d6efd !important;
        border: none !important;
        color: #ffffff !important;
        border-radius: 14px !important;
        min-height: 48px !important;
        font-weight: 700 !important;
        font-size: 0.95rem !important;
        transition: all 0.2s ease !important;
        box-shadow: 0 4px 14px rgba(13, 110, 253, 0.25) !important;
    }

    .btn-verify-main:hover {
        background: #0b5ed7 !important;
        transform: translateY(-1px);
        box-shadow: 0 6px 18px rgba(13, 110, 253, 0.35) !important;
    }

    .btn-verify-main:active {
        transform: scale(0.98);
    }

    .btn-camera-toggle {
        border: 1.5px solid #0d6efd !important;
        color: #0d6efd !important;
        background: #ffffff !important;
        border-radius: 14px !important;
        min-height: 48px !important;
        font-weight: 700 !important;
        font-size: 0.92rem !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 6px !important;
        transition: all 0.2s ease !important;
        padding: 0.5rem 1.25rem !important;
        flex-shrink: 0 !important;
    }

    .btn-camera-toggle:hover {
        background: #0d6efd !important;
        color: #ffffff !important;
    }

    .btn-camera-toggle:active {
        transform: scale(0.98);
    }

    /* --- Scanned Box Mobile Cards --- */
    .mobile-box-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 0.85rem 1rem;
        margin-bottom: 0.75rem;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
        transition: all 0.25s ease;
        position: relative;
    }

    .mobile-box-card:hover {
        border-color: #cbd5e1;
        box-shadow: 0 4px 14px rgba(0, 0, 0, 0.08);
    }

    .mobile-box-card:active {
        background: #f8fafc;
        transform: scale(0.99);
    }

    .mobile-box-title {
        font-size: 0.98rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.35;
        word-break: break-word;
        overflow-wrap: break-word;
        margin-bottom: 3px;
    }

    .mobile-box-subtitle {
        font-size: 0.78rem;
        color: #64748b;
        font-weight: 600;
        word-break: break-word;
    }

    .btn-remove-box {
        width: 36px;
        height: 36px;
        min-height: 36px !important;
        border-radius: 50%;
        border: 1px solid #fecaca;
        background: #fef2f2;
        color: #ef4444;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        transition: all 0.2s ease;
        cursor: pointer;
        padding: 0;
    }

    .btn-remove-box:hover, .btn-remove-box:active {
        background: #ef4444;
        color: #ffffff;
        border-color: #ef4444;
        transform: scale(1.08);
    }

    .mobile-meta-grid {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        align-items: center;
        margin-top: 8px;
        padding-top: 8px;
        border-top: 1px dashed #e2e8f0;
    }

    .mobile-meta-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        background: #f1f5f9;
        color: #334155;
        padding: 4px 9px;
        border-radius: 20px;
        font-size: 0.76rem;
        font-weight: 600;
        word-break: break-word;
    }

    /* Duplicate Flash Pulse Animation */
    @keyframes duplicatePulse {
        0% { transform: scale(1); box-shadow: 0 0 0 0 rgba(245, 158, 11, 0.8); background-color: #fffbeb; }
        50% { transform: scale(1.02); box-shadow: 0 0 0 10px rgba(245, 158, 11, 0); background-color: #fef3c7; }
        100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(245, 158, 11, 0); background-color: #ffffff; }
    }

    .duplicate-highlight-anim {
        animation: duplicatePulse 1s ease-in-out 3;
        border: 2px solid #f59e0b !important;
        position: relative;
        z-index: 2;
    }

    /* --- Desktop Table Design --- */
    .scanned-boxes-table {
        width: 100%;
        border-collapse: collapse;
    }

    .scanned-boxes-table th {
        background: #f8fafc;
        padding: 12px;
        font-size: 0.75rem;
        font-weight: 800;
        text-transform: uppercase;
        color: var(--text-muted);
        text-align: left;
        border-bottom: 2px solid #e2e8f0;
    }

    .scanned-boxes-table td {
        padding: 12px;
        font-size: 0.88rem;
        border-bottom: 1px solid #f1f5f9;
        vertical-align: middle;
    }

    .total-row {
        background: #f0f7ff;
        font-weight: 800;
    }

    .confirm-btn-premium {
        background: #0d6efd !important;
        color: white !important;
        border: none !important;
        border-radius: 12px !important;
        padding: 0.65rem 1.4rem !important;
        font-weight: 700 !important;
        font-size: 0.92rem !important;
        transition: all 0.25s ease !important;
        box-shadow: 0 4px 14px rgba(13, 110, 253, 0.25) !important;
    }

    .confirm-btn-premium:hover {
        background: #0b5ed7 !important;
        transform: translateY(-2px);
        box-shadow: 0 6px 20px rgba(13, 110, 253, 0.35) !important;
    }

    @media (max-width: 767.98px) {
        .app-mobile-container {
            padding: 8px 10px 140px;
        }

        .mobile-app-header {
            padding: 0.75rem 0.9rem;
            border-radius: 16px;
            margin-bottom: 0.75rem;
        }

        .header-text-block h5 {
            font-size: 1.05rem;
        }

        .content-card {
            border-radius: 16px;
            padding: 0.9rem;
            margin-bottom: 0.85rem !important;
        }

        .scanner-wrapper {
            padding: 0.9rem;
            border-radius: 18px;
        }

        .reader-container {
            max-width: 100% !important;
            border-radius: 16px;
            max-height: 250px;
        }

        .scan-region-highlight {
            width: 180px;
            height: 180px;
        }
    }
</style>

<div class="app-mobile-container">
    <div id="printparameterdiv"></div>

    <!-- Mobile App Top Bar Header -->
    <div class="mobile-app-header">
        <div class="d-flex align-items-center gap-2 gap-sm-3 flex-grow-1" style="min-width: 0;">
            <div class="header-icon-circle">
                <i class="bi bi-box-arrow-in-down"></i>
            </div>
            <div class="header-text-block">
                <h5><?php echo _t('germination_box_received'); ?></h5>
                <div class="header-subtitle">
                    <span class="badge bg-white text-primary rounded-pill px-2 py-0" style="font-size: 0.65rem;">G-Room Intake</span>
                    <span>Verify & Confirm Boxes</span>
                </div>
            </div>
        </div>
        <button class="btn btn-refresh" onclick="window.location.reload();">
            <i class="fa fa-sync"></i>
            <span><?php echo _t('refresh'); ?></span>
        </button>
    </div>

    <?php
    // Query to count today's received germination boxes at Groom
    $today_received_count = 0;
    $today_received_trays = 0;
    $todayQuery = "SELECT COUNT(*) as box_count, SUM(traycountinbox) as tray_count 
                   FROM krf_polyhouse_germinated_boxes 
                   WHERE status = 'ReceivedAfterSowing' 
                     AND projectid = ? 
                     AND DATE(received_at) = CURDATE()";
    if ($stmtToday = $krfconn->prepare($todayQuery)) {
        $stmtToday->bind_param("i", $projectid);
        $stmtToday->execute();
        $resToday = $stmtToday->get_result()->fetch_assoc();
        $today_received_count = (int)($resToday['box_count'] ?? 0);
        $today_received_trays = (int)($resToday['tray_count'] ?? 0);
        $stmtToday->close();
    }
    ?>

    <!-- Mobile-First Sticky Action Bar: Sowing Location & Update Button -->
    <div id="topActionBar" class="top-action-bar shadow-sm">
        <div class="row g-2 align-items-center">
            <div class="col-12 col-md-6">
                <div>
                    <label class="d-md-none text-muted fw-bold mb-1" style="font-size: 0.7rem; text-transform: uppercase;">
                        <i class="bi bi-geo-alt-fill text-primary me-1"></i> Sowing Location
                    </label>
                    <div class="input-group">
                        <span class="input-group-text bg-white border-primary-subtle text-primary d-none d-md-flex" style="border-radius: 12px 0 0 12px;">
                            <i class="bi bi-geo-alt-fill"></i>
                        </span>
                        <select id="topTargetLocationList" class="form-select border-primary-subtle shadow-none text-no-overlap" style="border-radius: 12px; font-size: 0.88rem; font-weight: 600; min-height: 44px;">
                            <option value="" disabled selected>Loading locations...</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-6">
                <button type="button" id="topConfirmGboxBtn" class="btn btn-update-top w-100 shadow-sm" disabled>
                    <i class="bi bi-check2-circle fs-5"></i>
                    <span>CONFIRM RECEIVED</span>
                    <span class="badge bg-white text-dark rounded-pill px-2 py-1 top-scanned-count" style="font-size: 0.75rem;">0 Boxes</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Summary Stats: Today's Intake (Responsive for Mobile & Desktop) -->
    <div class="row g-2 mb-3">
        <div class="col-6">
            <div class="stats-card-modern" style="border-left: 4px solid #0d6efd;">
                <div class="stats-icon-circle" style="background: linear-gradient(135deg, #0d6efd 0%, #0dcaf0 100%);">
                    <i class="bi bi-box-seam-fill"></i>
                </div>
                <div class="stats-info-block">
                    <div class="stats-label">Today's Received</div>
                    <div class="stats-value text-primary"><?php echo $today_received_count; ?> Boxes</div>
                </div>
            </div>
        </div>
        <div class="col-6">
            <div class="stats-card-modern" style="border-left: 4px solid #10b981;">
                <div class="stats-icon-circle" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%);">
                    <i class="bi bi-grid-3x3-gap-fill"></i>
                </div>
                <div class="stats-info-block">
                    <div class="stats-label">Today's Trays</div>
                    <div class="stats-value text-success"><?php echo $today_received_trays; ?> Trays</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scanner / Verification Section -->
    <div class="row g-3">
        <div class="col-12">
            <div class="content-card">
                <div class="card-title-premium mb-3">
                    <span class="d-flex align-items-center gap-2">
                        <i class="bi bi-qr-code-scan text-primary fs-5"></i>
                        <span><?php echo _t('box_verification'); ?></span>
                    </span>
                </div>

                <!-- Manual Input View (Default on Page Load as shown in screenshot) -->
                <div id="manualQrCodeSearchDiv">
                    <div class="input-group mb-3 manual-input-group shadow-sm">
                        <span class="input-group-text text-muted" style="border-radius: 14px 0 0 14px; font-size: 1.15rem; padding: 0 14px;">
                            <i class="bi bi-qr-code"></i>
                        </span>
                        <input type="text" id="manualQrCode" autocomplete="off" class="form-control ps-1" style="border-radius: 0 14px 14px 0; min-height: 48px; font-size: 0.95rem; font-weight: 500;" placeholder="Scan or type QR code / Box ID...">
                    </div>
                    <div class="d-flex gap-2 align-items-center">
                        <button id="fetchManualgbox" class="btn btn-verify-main flex-grow-1 text-no-overlap">
                            <?php echo _t('verify'); ?>
                        </button>
                        <button class="btn btn-camera-toggle text-no-overlap" id="QRcodeStartScan">
                            <i class="bi bi-camera fs-5"></i>
                            <span>Camera</span>
                        </button>
                    </div>
                </div>

                <!-- QR Scanner View (Hidden by default, toggled via Camera button) -->
                <div id="qrcodescannerdiv" class="scanner-wrapper mt-3" style="display: none;">
                    <div class="reader-container">
                        <div id="reader"></div>
                        <div class="scanner-overlay" id="scannerOverlay" style="display:none;">
                            <div class="scan-region-highlight">
                                <div class="scan-line"></div>
                                <div class="scanner-corner corner-tl"></div>
                                <div class="scanner-corner corner-tr"></div>
                                <div class="scanner-corner corner-bl"></div>
                                <div class="scanner-corner corner-br"></div>
                            </div>
                            <div class="scan-success-flash" id="successFlash"></div>
                        </div>
                    </div>
                    
                    <!-- Camera Selection Dropdown -->
                    <div id="cameraSelectDiv" class="mt-2 px-2 mx-auto" style="max-width: 320px; display: none;">
                        <label class="text-start mb-1 fw-bold text-muted d-block" style="font-size: 0.72rem; text-transform: uppercase;">
                            <i class="bi bi-camera-fill me-1 text-primary"></i> Camera Lens
                        </label>
                        <select id="cameraSelection" class="form-select border-primary-subtle shadow-sm" style="border-radius: 12px; min-height: 42px; font-size: 0.85rem; font-weight: 500;"></select>
                    </div>

                    <!-- Scanner Status Badge -->
                    <div id="scannerStatusDiv" class="mt-3 text-center" style="display:none;">
                        <span id="scannerStatus" class="badge bg-light text-secondary shadow-sm border py-2 px-3 text-no-overlap" style="border-radius: 20px; font-size: 0.82rem; font-weight: 600; display: inline-flex; align-items: center; gap: 8px;">
                            <i class="bi bi-broadcast text-danger pulse"></i><span>Scanner Active: Looking for QR Code...</span>
                        </span>
                    </div>

                    <!-- Google Lens Mode Shutter Button -->
                    <div id="captureScanBtnDiv" class="mt-3 px-2 mx-auto" style="max-width: 320px; display: none;">
                        <button id="captureScanBtn" class="btn btn-success w-100 py-2 shadow-sm text-no-overlap" style="border-radius: 14px; border: none; background: linear-gradient(135deg, #10b981 0%, #059669 100%); font-size: 0.9rem; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 46px;">
                            <i class="bi bi-camera-fill fs-5"></i><span>Capture & Scan (Google Lens)</span>
                        </button>
                    </div>

                    <div class="mt-3 d-flex justify-content-center gap-2 flex-wrap">
                        <button id="startScan" class="btn btn-primary btn-mobile-action"><?php echo _t('start'); ?></button>
                        <button id="stopScan" class="btn btn-danger btn-mobile-action" style="display:none;"><?php echo _t('stop'); ?></button>
                        <button id="toggleFlash" class="btn btn-warning btn-mobile-action text-dark"><i class="bi bi-lightning-fill"></i> Flash</button>
                        <button id="ManualStartScan" class="btn btn-outline-secondary btn-mobile-action"><i class="bi bi-keyboard"></i> <?php echo _t('manual'); ?></button>
                    </div>
                </div>

                <div id="noResult" class="alert alert-danger mt-3 text-center" style="display:none; border-radius:12px;">
                    <i class="bi bi-exclamation-triangle me-2"></i> <?php echo _t('no_matching_box'); ?>
                </div>
            </div>
        </div>

        <!-- Scanned Items Section (Mobile Cards + Desktop Table) -->
        <div class="col-12">
            <div id="BoxDetailsInfo" class="content-card">
                <div class="card-title-premium border-bottom pb-2 mb-3">
                    <span class="d-flex align-items-center gap-2">
                        <i class="bi bi-list-check text-primary fs-5"></i>
                        <span>Scanned Boxes Details</span>
                    </span>
                    <span class="badge bg-primary rounded-pill px-3 py-2" id="scannedBoxCountBadge" style="font-size: 0.85rem; font-weight: 700;">0 Boxes</span>
                </div>

                <!-- Mobile Card List View (Visible on Mobile screens) -->
                <div id="scannedGBoxesMobileList" class="d-md-none mb-3">
                    <div class="text-center py-4 text-muted empty-state-box">
                        <i class="bi bi-qr-code-scan d-block mb-2 text-primary" style="font-size: 2.2rem; opacity: 0.6;"></i>
                        <span class="fw-semibold">No boxes scanned yet.</span>
                        <small class="d-block text-muted mt-1">Scan box QR code above to add it to the list.</small>
                    </div>
                </div>

                <!-- Desktop Table View (Visible on Tablet & Desktop screens) -->
                <div class="table-responsive d-none d-md-block" style="max-height: 340px;">
                    <table class="scanned-boxes-table" id="scannedGBoxesTable">
                        <thead>
                            <tr>
                                <th>Product / Stock Order</th>
                                <th>Box ID</th>
                                <th>Trays</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td colspan="4" class="text-center py-4 text-muted">
                                    <i class="bi bi-qr-code-scan d-block mb-2 text-primary" style="font-size: 2.2rem; opacity: 0.6;"></i>
                                    <span class="fw-semibold">No boxes scanned yet.</span>
                                </td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="total-row" style="display:none;">
                                <td colspan="2" class="text-end">Total Trays Scanned:</td>
                                <td id="totalTraysSum" class="text-success fw-bold">0</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- Mobile Total Summary Bar -->
                <div id="mobileTotalSummary" class="d-md-none p-2 mt-2 bg-light rounded-3 text-center fw-bold text-dark border" style="display:none;">
                    Total Trays Scanned: <span class="badge bg-success fs-6 ms-1" id="mobileTotalTraysSum">0</span>
                </div>

                <!-- Bottom Batch Action Div (Synchronized with top bar) -->
                <div id="batchActionDiv" class="mt-4" style="display:none;">
                    <div id="polyhouseCapacitySection" class="bg-light p-3 rounded-4 mb-3 border">
                        <h6 class="fw-bold mb-3 d-flex align-items-center gap-2">
                            <i class="bi bi-geo-alt-fill text-primary"></i> Confirm Received Location
                        </h6>

                        <div class="row g-2 mb-3">
                            <div class="col-12">
                                <label class="text-muted fw-bold mb-1" style="font-size: 0.72rem; text-transform: uppercase;">Sowing Location</label>
                                <select id="targetLocationList" class="form-select border-primary-subtle shadow-none text-no-overlap" style="border-radius:12px; min-height: 44px;"></select>
                            </div>
                            <div class="col-12 mt-2">
                                <button class="btn confirm-btn-premium w-100 py-2 fw-bold text-no-overlap" id="confirmGboxReceivedbtn" style="min-height: 46px;">
                                    <i class="bi bi-check2-circle me-1"></i> CONFIRM RECEIVED
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script type="text/javascript" src="<?php echo $prefix; ?>krf-orderandsales/js/pjs_function.js"></script>

<script>
    let qrReader = null;
    let isScanning = false;
    let torchOn = false;
    let scannedBoxes = [];
    let lastScannedCode = null;
    let scanLockTimeout = null;
    let activeBedNo = null;
    let activePhId = null;
    let isCameraListLoaded = false;
    let autoScanInterval = null;
    let isProcessingScan = false; // Atomic guard to prevent race conditions and duplicate scans

    $(document).ready(function () {
        const projectid = $("body").data("projectid");

        // Explicit Close Handler for Custom Close Buttons
        $(document).on("click", ".btn-close-custom", function () {
            $(this).closest(".modal").modal("hide");
        });

        // Load locations into both top and bottom location dropdowns
        LoadProductionLocations(projectid, '', ['topTargetLocationList', 'targetLocationList']);

        function LoadProductionLocations(projectid, selectedId, dropdownIds) {
            let companyid = $("body").data("companyid");
            let subcompanyid = $("body").data("subcompanyid");
            let routurl = $("body").data("routurl");
            if (!Array.isArray(dropdownIds)) dropdownIds = [dropdownIds];
            $.ajax({
                url: routurl + "krf-orderandsales/modal/product_modal.php?action=GetProductionLocationList",
                type: "POST",
                data: { projectid: projectid, companyid: companyid, subcompanyid: subcompanyid },
                dataType: "json",
                success: function (res) {
                    let options = '<option value="" selected disabled>Select Sowing Location</option>';
                    if (Array.isArray(res)) {
                        res.forEach(function (loc) {
                            options += `<option value="${loc.LocationId}">${loc.LocationName}</option>`;
                        });
                    }
                    dropdownIds.forEach(id => {
                        $("#" + id).html(options);
                        if (selectedId) {
                            $("#" + id).val(selectedId);
                        }
                    });
                }
            });
        }

        // Two-way synchronization between top and bottom location dropdowns
        $(document).on("change", "#topTargetLocationList", function () {
            $("#targetLocationList").val($(this).val());
        });
        $(document).on("change", "#targetLocationList", function () {
            $("#topTargetLocationList").val($(this).val());
        });

        // Unified Confirm Received Handler (triggered by top or bottom button)
        async function confirmReceivedGbox() {
            if (scannedBoxes.length === 0) {
                Swal.fire({
                    icon: 'warning',
                    title: 'No Boxes Scanned',
                    text: 'Please scan or verify at least one germination box before confirming.',
                    confirmButtonColor: '#f59e0b',
                    customClass: { popup: 'rounded-4 shadow-lg' }
                });
                return false;
            }

            const sowinglocationid = $("#topTargetLocationList").val() || $("#targetLocationList").val();
            if (!sowinglocationid) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Location Required',
                    text: 'Please select a Sowing Location from the dropdown before confirming.',
                    confirmButtonColor: '#f59e0b',
                    customClass: { popup: 'rounded-4 shadow-lg' }
                });
                return false;
            }

            const boxIds = scannedBoxes.map(b => b.boxid);
            let totalTrays = scannedBoxes.reduce((acc, b) => acc + (parseInt(b.traycountinbox) || 0), 0);

            const confirmRes = await Swal.fire({
                title: 'Confirm Received?',
                html: `<p class="mb-2">Are you sure you want to mark <b>${boxIds.length} Box(es)</b> (${totalTrays} Trays) as received in the Germination Room?</p>`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#10b981',
                cancelButtonColor: '#64748b',
                confirmButtonText: '<i class="bi bi-check2"></i> Yes, Confirm Received',
                cancelButtonText: 'Cancel',
                customClass: { popup: 'rounded-4 shadow-lg' }
            });

            if (!confirmRes.isConfirmed) return false;

            Swal.fire({
                title: 'Receiving Boxes...',
                text: 'Updating status in Germination Room...',
                allowOutsideClick: false,
                didOpen: () => { Swal.showLoading(); }
            });

            const routurl = $("body").data("routurl");
            const companyid = $("body").data("companyid");
            const subcompanyid = $("body").data("subcompanyid");
            const projectid = $("body").data("projectid");
            const loginid = $("body").data("loginid");

            const fd = new FormData();
            fd.append("companyid", companyid);
            fd.append("subcompanyid", subcompanyid);
            fd.append("projectid", projectid);
            fd.append("loginid", loginid);
            fd.append("sowinglocationid", sowinglocationid);
            fd.append("boxids", JSON.stringify(boxIds));

            try {
                const response = await fetch(routurl + "krf-orderandsales/modal/polihouse_modal.php?action=UpdateReceivedGboxatGroom", {
                    method: 'POST',
                    body: fd
                });
                const res = await response.json();
                if (res.status === "success") {
                    await Swal.fire({
                        icon: 'success',
                        title: 'Received Successfully!',
                        text: res.message || 'Boxes marked as received in Germination Room.',
                        confirmButtonColor: '#10b981',
                        customClass: { popup: 'rounded-4 shadow-lg' }
                    });
                    scannedBoxes = [];
                    renderScannedBoxes();
                    window.location.reload();
                } else {
                    Swal.fire('Error', res.message || 'Could not update boxes.', 'error');
                }
            } catch (err) {
                Swal.fire('Error', 'Failed to communicate with server', 'error');
            }
        }

        // Attach click handler to both top and bottom update buttons
        $("#topConfirmGboxBtn, #confirmGboxReceivedbtn").on("click", confirmReceivedGbox);

        let globalAudioCtx = null;
        function initAudioContext() {
            try {
                if (!globalAudioCtx) {
                    globalAudioCtx = new (window.AudioContext || window.webkitAudioContext)();
                }
                if (globalAudioCtx && globalAudioCtx.state === 'suspended') {
                    globalAudioCtx.resume();
                }
            } catch (e) { console.warn("Failed to initialize AudioContext:", e); }
        }

        // Tap/Click anywhere on the document to proactively unlock AudioContext (autoplay work-around)
        $(document).on("click touchstart", function () {
            initAudioContext();
        });

        function playBeep() {
            try {
                initAudioContext();
                if (!globalAudioCtx) return;
                
                const oscillator = globalAudioCtx.createOscillator();
                const gainNode = globalAudioCtx.createGain();
                oscillator.connect(gainNode);
                gainNode.connect(globalAudioCtx.destination);
                oscillator.type = 'sine';
                oscillator.frequency.setValueAtTime(880, globalAudioCtx.currentTime);
                gainNode.gain.setValueAtTime(0.1, globalAudioCtx.currentTime);
                oscillator.start();
                oscillator.stop(globalAudioCtx.currentTime + 0.12);
            } catch (e) { console.warn("Audio feedback failed:", e); }
        }

        function playWarningBeep() {
            try {
                initAudioContext();
                if (!globalAudioCtx) return;
                const oscillator = globalAudioCtx.createOscillator();
                const gainNode = globalAudioCtx.createGain();
                oscillator.connect(gainNode);
                gainNode.connect(globalAudioCtx.destination);
                oscillator.type = 'sawtooth';
                oscillator.frequency.setValueAtTime(320, globalAudioCtx.currentTime);
                gainNode.gain.setValueAtTime(0.15, globalAudioCtx.currentTime);
                oscillator.start();
                oscillator.stop(globalAudioCtx.currentTime + 0.25);
            } catch (e) { console.warn("Warning audio failed:", e); }
        }

        /* --- Duplicate Box Detection, Visual Highlight & Prompt Handler --- */
        function highlightBoxItem(index) {
            if (index < 0) return;
            // Highlight mobile card view
            const $mobileCard = $("#scannedGBoxesMobileList .mobile-box-card").eq(index);
            if ($mobileCard.length) {
                $mobileCard[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                $mobileCard.addClass('duplicate-highlight-anim');
                setTimeout(() => { $mobileCard.removeClass('duplicate-highlight-anim'); }, 3200);
            }
            // Highlight desktop table row view
            const $tableRow = $("#scannedGBoxesTable tbody tr").eq(index);
            if ($tableRow.length) {
                $tableRow[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                $tableRow.addClass('duplicate-highlight-anim');
                setTimeout(() => { $tableRow.removeClass('duplicate-highlight-anim'); }, 3200);
            }
        }

        function showDuplicateBoxPrompt(box, scannedCode) {
            playWarningBeep();
            isProcessingScan = true; // Lock scanning to avoid multiple popups

            const boxIdText = box && box.boxid ? box.boxid : scannedCode;
            const codeDisplay = scannedCode || (box ? box.qrcode : '');

            // Find index of existing item in scanned list
            const existingIndex = scannedBoxes.findIndex(b => 
                (b.boxid && String(b.boxid) === String(boxIdText)) || 
                (b.qrcode && String(b.qrcode).trim().toLowerCase() === String(codeDisplay).trim().toLowerCase())
            );

            // Visually highlight the box item in the list below
            if (existingIndex !== -1) {
                highlightBoxItem(existingIndex);
            }

            // Update camera viewfinder to Amber duplicate state
            $("#qrcodescannerdiv")
                .removeClass('scanner-not-captured scanner-captured')
                .addClass('scanner-duplicate');

            // Update real-time status pill
            $("#scannerStatus")
                .html('<i class="bi bi-exclamation-triangle-fill text-dark"></i><span>Already added in below scanned grid list to update! (Box #' + boxIdText + ')</span>')
                .removeClass('bg-light text-secondary bg-success text-white bg-danger text-white bg-info text-white')
                .addClass('bg-warning text-dark');

            // Show Toast Alert
            iziToast.warning({
                title: 'Already Added',
                message: 'Box #' + boxIdText + ' is already added in below scanned grid list to update.',
                position: 'topRight',
                timeout: 3500
            });

            // Prompt message modal requested by user:
            // "allready add in below scann grid list to update"
            Swal.fire({
                icon: 'warning',
                title: 'Already Added!',
                html: `
                    <div class="text-center">
                        <div class="alert alert-warning py-2 px-3 mb-3 fw-bold text-no-overlap" style="font-size: 0.95rem; border-radius: 12px; border: 1px solid #fde68a;">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i> Already added in below scanned grid list to update!
                        </div>
                        <div class="card p-2 text-start bg-light border-0 rounded-3 mb-2 small">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Box ID:</span>
                                <span class="fw-bold text-primary">#${box.boxid || boxIdText}</span>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Product:</span>
                                <span class="fw-bold text-dark text-end text-truncate" style="max-width: 180px;">${box.productname || 'N/A'}</span>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Stock Order:</span>
                                <span class="fw-bold text-secondary">#${box.stockorderno || 'N/A'}</span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="text-muted">Trays in Box:</span>
                                <span class="fw-bold text-success">${box.traycountinbox || 0} Trays</span>
                            </div>
                        </div>
                        <div class="text-muted small">
                            <i class="bi bi-arrow-down-circle text-primary me-1"></i> Check the highlighted box card in the list below.
                        </div>
                    </div>
                `,
                confirmButtonText: '<i class="bi bi-check2"></i> Got It',
                confirmButtonColor: '#f59e0b',
                allowOutsideClick: false,
                customClass: {
                    popup: 'rounded-4 shadow-lg border-0',
                    confirmButton: 'btn fw-bold px-4 py-2 rounded-3 text-no-overlap'
                }
            }).then(() => {
                // Resume scanner safely after user acknowledges
                setTimeout(() => {
                    resumeScanner();
                }, 800);
            });
        }

        /* --- Scanner Operations --- */
        // Load available cameras for multi-lens support
        function loadCameras(activeTrackLabel = null) {
            if (isCameraListLoaded) {
                if (activeTrackLabel) {
                    Html5Qrcode.getCameras().then(cameras => {
                        const activeCam = cameras.find(c => c.label === activeTrackLabel);
                        if (activeCam) {
                            $("#cameraSelection").val(activeCam.id);
                        }
                    }).catch(() => {});
                }
                return Promise.resolve();
            }

            return new Promise((resolve, reject) => {
                if (typeof Html5Qrcode === "undefined") {
                    reject("Html5Qrcode not defined");
                    return;
                }
                Html5Qrcode.getCameras().then(cameras => {
                    if (cameras && cameras.length > 0) {
                        let options = '';
                        cameras.forEach((camera, index) => {
                            let label = camera.label || `Camera ${index + 1}`;
                            if (label.toLowerCase().includes('back') || label.toLowerCase().includes('environment') || label.toLowerCase().includes('rear')) {
                                label = `Rear Camera ${index + 1} 📷`;
                            } else if (label.toLowerCase().includes('front') || label.toLowerCase().includes('user')) {
                                label = `Front Camera ${index + 1} 🤳`;
                            }
                            options += `<option value="${camera.id}">${label}</option>`;
                        });
                        $("#cameraSelection").html(options);
                        isCameraListLoaded = true;
                        
                        if (cameras.length > 1) {
                            $("#cameraSelectDiv").slideDown();
                        }
                        
                        let activeCam = null;
                        if (activeTrackLabel) {
                            activeCam = cameras.find(c => c.label === activeTrackLabel);
                        }
                        
                        if (!activeCam) {
                            activeCam = cameras.find(c => {
                                const lbl = (c.label || '').toLowerCase();
                                return lbl.includes('back') || lbl.includes('environment') || lbl.includes('rear');
                            });
                        }
                        
                        if (!activeCam) {
                            activeCam = cameras.find(c => {
                                const lbl = (c.label || '').toLowerCase();
                                return !lbl.includes('front') && !lbl.includes('user');
                            });
                        }
                        
                        if (!activeCam && cameras.length > 0) {
                            activeCam = cameras[0];
                        }
                        
                        if (activeCam) {
                            $("#cameraSelection").val(activeCam.id);
                        }
                        resolve(cameras);
                    } else {
                        resolve([]);
                    }
                }).catch(err => {
                    console.warn("Unable to query cameras:", err);
                    resolve([]);
                });
            });
        }

        function initScanner(cameraId = null) {
            if (typeof Html5Qrcode === "undefined") return;
            if (isScanning) return;
            
            if (!qrReader) {
                qrReader = new Html5Qrcode("reader");
            }
            isScanning = true;

            let cameraTarget = { facingMode: "environment" };
            let videoConstraintsObj = {
                facingMode: "environment",
                width: { ideal: 1920 },
                height: { ideal: 1080 }
            };

            if (cameraId) {
                cameraTarget = cameraId;
                videoConstraintsObj = {
                    deviceId: cameraId,
                    width: { ideal: 1920 },
                    height: { ideal: 1080 }
                };
            } else {
                const selectedCameraId = $("#cameraSelection").val();
                if (selectedCameraId) {
                    cameraTarget = selectedCameraId;
                    videoConstraintsObj = {
                        deviceId: selectedCameraId,
                        width: { ideal: 1920 },
                        height: { ideal: 1080 }
                    };
                }
            }
            
            const config = { 
                fps: 15,
                formatsToSupport: [ 
                    typeof Html5QrcodeSupportedFormats !== "undefined" 
                        ? Html5QrcodeSupportedFormats.QR_CODE 
                        : 0 
                ],
                experimentalFeatures: {
                    useBarCodeDetectorIfSupported: true
                },
                videoConstraints: videoConstraintsObj
            };

            qrReader.start(
                cameraTarget,
                config,
                onScanSuccess,
                onScanFailure
            ).then(() => {
                $("#startScan").hide();
                $("#stopScan").show();
                $("#qrcodescannerdiv").addClass('scanner-active scanner-not-captured').removeClass('scanner-captured scanner-duplicate');
                $("#scannerOverlay").fadeIn();
                $("#scannerStatusDiv").slideDown();
                $("#captureScanBtnDiv").slideDown();
                $("#scannerStatus").html('<i class="bi bi-broadcast text-danger pulse"></i><span>Scanner Active: Looking for QR Code...</span>').removeClass('bg-success text-white bg-warning text-dark bg-danger text-white bg-info text-white').addClass('bg-light text-secondary');
                
                const readerWidth = $("#reader").width();
                const boxSize = Math.floor(readerWidth * 0.75);
                $(".scan-region-highlight").css({
                    width: boxSize + "px",
                    height: boxSize + "px"
                });

                let activeTrackLabel = null;
                try {
                    const track = qrReader.getRunningTrack();
                    if (track) {
                        activeTrackLabel = track.label;
                        const capabilities = track.getCapabilities ? track.getCapabilities() : {};
                        const constraints = { advanced: [] };
                        let appliedAny = false;
                        if (capabilities.focusMode && capabilities.focusMode.includes("continuous")) {
                            constraints.advanced.push({ focusMode: "continuous" });
                            appliedAny = true;
                        }
                        if (capabilities.zoom) {
                            let minZoom = capabilities.zoom.min || 1;
                            let maxZoom = capabilities.zoom.max || 1;
                            let idealZoom = Math.min(Math.max(1.8, minZoom), maxZoom);
                            constraints.advanced.push({ zoom: idealZoom });
                            appliedAny = true;
                        }
                        if (appliedAny && track.applyConstraints) {
                            track.applyConstraints(constraints);
                        }
                    }
                } catch (e) { console.warn("Failed to apply track capabilities:", e); }

                loadCameras(activeTrackLabel);
                startBackgroundNativeScan();

            }).catch(err => { 
                isScanning = false;
                console.error("Scanner Error:", err);
                if (cameraId) {
                    initScanner(null);
                } else {
                    iziToast.error({ title: 'Scanner Error', message: 'Could not access camera.', position: 'topRight' });
                }
            });
        }

        window.stopScanner = function () {
            if (autoScanInterval) {
                clearInterval(autoScanInterval);
                autoScanInterval = null;
            }
            if (qrReader && isScanning) {
                return qrReader.stop().then(() => {
                    isScanning = false;
                    $("#startScan").show();
                    $("#stopScan").hide();
                    $("#qrcodescannerdiv").removeClass('scanner-active scanner-not-captured scanner-captured scanner-duplicate');
                    $("#scannerOverlay").hide();
                    $("#scannerStatusDiv").slideUp();
                    $("#captureScanBtnDiv").slideUp();
                }).catch((err) => { 
                    console.error("Stop failed:", err);
                    isScanning = false;
                });
            }
            return Promise.resolve();
        };

        function onScanSuccess(decodedText) {
            if (!decodedText || isProcessingScan) return;
            decodedText = String(decodedText).trim();
            if (decodedText === lastScannedCode) return;

            // Immediate pre-check: prevent duplicate scan if already in list
            const existingBox = scannedBoxes.find(b => 
                (b.qrcode && String(b.qrcode).trim().toLowerCase() === decodedText.toLowerCase()) || 
                (b.boxid && String(b.boxid).trim() === decodedText)
            );

            if (existingBox) {
                lastScannedCode = decodedText;
                clearTimeout(scanLockTimeout);
                scanLockTimeout = setTimeout(() => { lastScannedCode = null; }, 3000);

                // Show Prompt: already added in below scanned grid list to update!
                showDuplicateBoxPrompt(existingBox, decodedText);
                return;
            }

            lastScannedCode = decodedText;
            clearTimeout(scanLockTimeout);
            scanLockTimeout = setTimeout(() => { lastScannedCode = null; }, 3000);

            // Update real-time status: Code successfully parsed!
            $("#scannerStatus")
                .html('<i class="bi bi-qr-code text-white"></i><span>QR Code Read: ' + decodedText + '</span>')
                .removeClass('bg-light text-secondary bg-warning text-dark bg-danger text-white bg-info text-white')
                .addClass('bg-success text-white');

            // Turn camera frame border GREEN (Captured state)
            $("#qrcodescannerdiv").removeClass('scanner-not-captured scanner-duplicate').addClass('scanner-captured');

            // Smart Capture Feedback
            playBeep();
            $("#successFlash").show().fadeOut(400);
            
            if (navigator.vibrate) navigator.vibrate(100);

            fetchNewGerminationBox(decodedText);
        }

        function onScanFailure(error) { }

        $("#toggleFlash").on("click", async function () {
            if (!qrReader || !isScanning) return;
            try {
                const track = qrReader.getRunningTrack();
                if (track) {
                    torchOn = !torchOn;
                    await track.applyConstraints({ advanced: [{ torch: torchOn }] });
                }
            } catch (err) { }
        });

        function resumeScanner() {
            lastScannedCode = null;
            isProcessingScan = false;
            if (isScanning) {
                $("#scannerStatus")
                    .html('<i class="bi bi-broadcast text-danger pulse"></i><span>Scanner Active: Looking for QR Code...</span>')
                    .removeClass('bg-success text-white bg-warning text-dark bg-danger text-white bg-info text-white')
                    .addClass('bg-light text-secondary');
                $("#qrcodescannerdiv").removeClass('scanner-captured scanner-duplicate').addClass('scanner-not-captured');
            }
        }

        function fetchNewGerminationBox(qrCodeValue) {
            if (!qrCodeValue) return;
            qrCodeValue = String(qrCodeValue).trim();

            if (isProcessingScan) return;

            const rawRouturl = $("body").data("routurl") || "";
            const routurl = rawRouturl ? (rawRouturl.endsWith('/') ? rawRouturl : rawRouturl + '/') : '';
            const companyid = $("body").data("companyid");
            const subcompanyid = $("body").data("subcompanyid");
            const projectid = $("body").data("projectid");
            $("#manualQrCode").val("");

            // Pre-AJAX duplicate check against existing scanned boxes
            const existingBox = scannedBoxes.find(b => 
                (b.qrcode && String(b.qrcode).trim().toLowerCase() === qrCodeValue.toLowerCase()) || 
                (b.boxid && String(b.boxid).trim() === qrCodeValue)
            );

            if (existingBox) {
                showDuplicateBoxPrompt(existingBox, qrCodeValue);
                return;
            }

            // Atomic lock to block concurrent frames / multi-trigger scans
            isProcessingScan = true;
            lastScannedCode = qrCodeValue;

            $.ajax({
                url: routurl + "krf-orderandsales/modal/polihouse_modal.php?action=GerminationBoxDataAfterSowing",
                type: "POST",
                dataType: "json",
                data: { qrcode: qrCodeValue, companyid, subcompanyid, projectid },
                success: function (res) {
                    console.log("GerminationBoxDataAfterSowing response:", res);

                    if (!res || res.status === "error" || !res.boxid) {
                        isProcessingScan = false;
                        const errMsg = (res && res.message) ? res.message : 'Invalid box QR code or box data not found in system.';
                        $("#scannerStatus")
                            .html('<i class="bi bi-x-circle text-white"></i><span>Invalid Code: ' + qrCodeValue + '</span>')
                            .removeClass('bg-light text-secondary bg-success text-white bg-warning text-dark bg-info text-white')
                            .addClass('bg-danger text-white');

                        Swal.fire({
                            icon: 'error',
                            title: 'Box Verification Error',
                            html: '<p class="mb-2 text-danger fw-semibold">' + errMsg + '</p><div class="badge bg-secondary p-2 fs-6">QR Code: ' + qrCodeValue + '</div>',
                            confirmButtonText: 'OK',
                            confirmButtonColor: '#ef4444',
                            customClass: { popup: 'rounded-4 shadow-lg' }
                        }).then(() => {
                            resumeScanner();
                        });

                    } else if (res.status === 'already_received_groom' || res.receivedstatus === 'ReceivedAfterSowing') {
                        isProcessingScan = false;
                        $("#scannerStatus")
                            .html('<i class="bi bi-info-circle text-white"></i><span>Already Received: #' + res.boxid + '</span>')
                            .removeClass('bg-light text-secondary bg-success text-white bg-warning text-dark bg-danger text-white')
                            .addClass('bg-info text-white');

                        Swal.fire({
                            icon: 'info',
                            title: 'Already Received in G-Room',
                            html: '<p class="mb-2"><strong>Box #' + res.boxid + '</strong> (' + qrCodeValue + ') was already received in the Germination Room.</p>' +
                                  (res.received_at ? '<div class="alert alert-info py-2 mb-0 small text-start"><i class="bi bi-clock-history me-1"></i><strong>Received Date & Time:</strong> ' + res.received_at + '</div>' : ''),
                            confirmButtonText: 'OK',
                            confirmButtonColor: '#0d6efd',
                            customClass: { popup: 'rounded-4 shadow-lg' }
                        }).then(() => {
                            resumeScanner();
                        });

                    } else if (res.status === 'already_received_polyhouse' || res.receivedstatus === 'ReceivedAtPolyhouse') {
                        isProcessingScan = false;
                        $("#scannerStatus")
                            .html('<i class="bi bi-info-circle text-white"></i><span>Already at Polyhouse: #' + res.boxid + '</span>')
                            .removeClass('bg-light text-secondary bg-success text-white bg-warning text-dark bg-danger text-white')
                            .addClass('bg-info text-white');

                        Swal.fire({
                            icon: 'warning',
                            title: 'Already Received at Polyhouse',
                            html: '<p class="mb-2"><strong>Box #' + res.boxid + '</strong> (' + qrCodeValue + ') has already been verified and received at the Polyhouse.</p>',
                            confirmButtonText: 'OK',
                            confirmButtonColor: '#f59e0b',
                            customClass: { popup: 'rounded-4 shadow-lg' }
                        }).then(() => {
                            resumeScanner();
                        });

                    } else {
                        // Strict post-AJAX deduplication check before pushing
                        const alreadyExists = scannedBoxes.find(b => 
                            (b.boxid && String(b.boxid) === String(res.boxid)) || 
                            (b.qrcode && String(b.qrcode).trim().toLowerCase() === qrCodeValue.toLowerCase())
                        );

                        if (alreadyExists) {
                            isProcessingScan = false;
                            showDuplicateBoxPrompt(alreadyExists, qrCodeValue);
                            return;
                        }

                        // Success: Box found and verified!
                        res.qrcode = qrCodeValue;
                        scannedBoxes.push(res);
                        renderScannedBoxes();
                        $("#manualQrCode").val("");

                        iziToast.success({
                            title: 'Box Added',
                            message: 'Box ID #' + res.boxid + ' added to received list.',
                            position: 'topRight',
                            timeout: 2500
                        });

                        $("#scannerStatus")
                            .html('<i class="bi bi-check-circle-fill text-white"></i><span>Added Box ID: #' + res.boxid + '</span>')
                            .removeClass('bg-light text-secondary bg-warning text-dark bg-danger text-white bg-info text-white')
                            .addClass('bg-success text-white');

                        /* Auto-set Sowing Location on both top and bottom dropdowns */
                        if (res.sowinglocationid && res.sowinglocationid != "0") {
                            $("#topTargetLocationList").val(res.sowinglocationid);
                            $("#targetLocationList").val(res.sowinglocationid);
                        }

                        // Release processing lock and resume scanner after short delay
                        setTimeout(() => {
                            resumeScanner();
                        }, 1200);
                    }
                },
                error: function(xhr, status, error) {
                    isProcessingScan = false;
                    let errDetail = 'Failed to query box data from server.';
                    if (xhr.status === 404) {
                        errDetail = 'Server API endpoint not found (HTTP 404). Please check connection URL.';
                    } else if (xhr.status === 500) {
                        errDetail = 'Internal Server Error (HTTP 500). Please check server logs or database connectivity.';
                    } else if (status === 'parsererror') {
                        errDetail = 'Server response could not be parsed as JSON.';
                    } else if (status === 'timeout') {
                        errDetail = 'Request timed out. Please check network connection.';
                    }

                    $("#scannerStatus")
                        .html('<i class="bi bi-cloud-slash text-white"></i><span>Server Communication Error!</span>')
                        .removeClass('bg-light text-secondary bg-success text-white bg-warning text-dark bg-info text-white')
                        .addClass('bg-danger text-white');

                    Swal.fire({
                        icon: 'error',
                        title: 'Server Connection Error',
                        html: '<p class="mb-2">Failed to query box data from server.</p>' +
                              '<div class="alert alert-danger py-2 mb-0 small text-start"><strong>Detail:</strong> ' + errDetail + '<br><strong>Scanned Code:</strong> ' + qrCodeValue + '</div>',
                        confirmButtonText: 'OK',
                        confirmButtonColor: '#ef4444',
                        customClass: { popup: 'rounded-4 shadow-lg' }
                    }).then(() => {
                        resumeScanner();
                    });
                }
            });
        }

        function renderScannedBoxes() {
            // Deduplicate scannedBoxes by boxid to guarantee no duplicate entries ever appear
            const uniqueMap = new Map();
            scannedBoxes.forEach(item => {
                if (item && item.boxid && !uniqueMap.has(String(item.boxid))) {
                    uniqueMap.set(String(item.boxid), item);
                }
            });
            scannedBoxes = Array.from(uniqueMap.values());

            const $tbody = $("#scannedGBoxesTable tbody").empty();
            const $mobileList = $("#scannedGBoxesMobileList").empty();
            let totalTrays = 0;

            const count = scannedBoxes.length;
            const countLabel = count + (count === 1 ? " Box" : " Boxes");
            $("#scannedBoxCountBadge").text(countLabel);

            // Update Top Bar & Bottom Bar Buttons
            if (count > 0) {
                $("#topConfirmGboxBtn").prop("disabled", false).addClass("active-pulse");
                $("#confirmGboxReceivedbtn").prop("disabled", false);
                $(".top-scanned-count").text(countLabel);
            } else {
                $("#topConfirmGboxBtn").prop("disabled", true).removeClass("active-pulse");
                $("#confirmGboxReceivedbtn").prop("disabled", true);
                $(".top-scanned-count").text("0 Boxes");
            }

            if (count === 0) {
                $tbody.append('<tr><td colspan="4" class="text-center py-4 text-muted"><i class="bi bi-qr-code-scan d-block mb-2 text-primary" style="font-size: 2.2rem; opacity: 0.6;"></i>No boxes scanned yet.</td></tr>');
                $mobileList.append(`
                    <div class="text-center py-4 text-muted empty-state-box">
                        <i class="bi bi-qr-code-scan d-block mb-2 text-primary" style="font-size: 2.2rem; opacity: 0.6;"></i>
                        <span class="fw-semibold">No boxes scanned yet.</span>
                        <small class="d-block text-muted mt-1">Scan box QR code above to add it to the list.</small>
                    </div>
                `);
                $("#batchActionDiv").hide();
                $("#mobileTotalSummary").hide();
                $(".total-row").hide();
                return;
            }

            scannedBoxes.forEach((box, index) => {
                const trays = parseInt(box.traycountinbox) || 0;
                totalTrays += trays;

                // Desktop Table Row
                $tbody.append(`
                    <tr id="table-row-box-${box.boxid}">
                        <td>
                            <div class="fw-bold text-primary">${box.productname || 'Box Item'}</div>
                            <div class="small text-muted">Order #${box.stockorderno || ''}</div>
                        </td>
                        <td><span class="badge bg-primary-subtle text-primary px-2 py-1">#${box.boxid}</span></td>
                        <td><span class="fw-bold text-success">${trays}</span> Trays</td>
                        <td>
                            <button class="btn btn-sm btn-outline-danger remove-box" data-index="${index}" title="Remove box">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    </tr>
                `);

                // Mobile Touch-Friendly Card View
                $mobileList.append(`
                    <div class="mobile-box-card" id="mobile-card-box-${box.boxid}">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge bg-primary text-white rounded-pill px-2 py-1" style="font-size: 0.78rem;">#${box.boxid}</span>
                                <span class="badge bg-secondary-subtle text-secondary rounded-pill px-2 py-1" style="font-size: 0.72rem;">Order #${box.stockorderno || 'N/A'}</span>
                            </div>
                            <button class="btn-remove-box remove-box" data-index="${index}" title="Remove box">
                                <i class="bi bi-trash3-fill"></i>
                            </button>
                        </div>
                        <div class="mobile-box-title text-no-overlap mt-2">${box.productname || 'Box Item'}</div>
                        <div class="mobile-meta-grid">
                            <div class="mobile-meta-pill">
                                <i class="bi bi-layers-fill text-success"></i>
                                <span>${trays} Trays</span>
                            </div>
                            <div class="mobile-meta-pill">
                                <i class="bi bi-qr-code text-muted"></i>
                                <span class="text-truncate" style="max-width: 140px;">${box.qrcode || ('Box #' + box.boxid)}</span>
                            </div>
                            <div class="mobile-meta-pill ms-auto bg-success-subtle text-success">
                                <i class="bi bi-check-circle-fill"></i>
                                <span>Ready to Receive</span>
                            </div>
                        </div>
                    </div>
                `);
            });

            $("#totalTraysSum").text(totalTrays);
            $("#mobileTotalTraysSum").text(totalTrays);
            $(".total-row").show();
            $("#mobileTotalSummary").show();
            $("#batchActionDiv").show();
        }

        $(document).on("click", ".remove-box", function () {
            const idx = $(this).data("index");
            if (idx !== undefined && idx !== null) {
                scannedBoxes.splice(idx, 1);
                renderScannedBoxes();
            }
        });

        $("#fetchManualgbox").on("click", function () {
            const qrValue = $("#manualQrCode").val();
            if (qrValue) fetchNewGerminationBox(qrValue);
        });

        $("#manualQrCode").on("keypress", function (e) {
            if (e.which === 13) fetchNewGerminationBox($(this).val());
        });

        $("#startScan").on("click", initScanner);
        $("#stopScan").on("click", stopScanner);
        $("#ManualStartScan").on("click", function () {
            stopScanner();
            $("#qrcodescannerdiv").slideUp(200, function () {
                $("#manualQrCodeSearchDiv").slideDown(200, function () {
                    $("#manualQrCode").focus();
                });
            });
        });
        $("#QRcodeStartScan").on("click", function () {
            $("#manualQrCodeSearchDiv").slideUp(200, function () {
                $("#qrcodescannerdiv").slideDown(200, function () {
                    initScanner();
                });
            });
        });

        window.captureAndScanFrame = function () {
            if (!qrReader || !isScanning || isProcessingScan) return;

            try {
                const video = document.querySelector("#reader video");
                if (!video) {
                    iziToast.error({ title: 'Error', message: 'Camera video stream not found.', position: 'topRight' });
                    return;
                }

                $("#scannerStatus")
                    .html('<i class="fa fa-spinner fa-spin text-white"></i><span>Analyzing Captured Frame...</span>')
                    .removeClass('bg-light text-secondary bg-warning text-dark bg-danger text-white bg-info text-white')
                    .addClass('bg-primary text-white');

                const canvas = document.createElement("canvas");
                canvas.width = video.videoWidth || 1920;
                canvas.height = video.videoHeight || 1080;
                const ctx = canvas.getContext("2d");
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);

                if (typeof BarcodeDetector !== "undefined") {
                    const detector = new BarcodeDetector({ formats: ['qr_code'] });
                    detector.detect(canvas)
                        .then(barcodes => {
                            if (barcodes && barcodes.length > 0) {
                                const decodedText = barcodes[0].rawValue;
                                onScanSuccess(decodedText);
                            } else {
                                runScanFileFallback(canvas);
                            }
                        })
                        .catch(err => {
                            runScanFileFallback(canvas);
                        });
                } else {
                    runScanFileFallback(canvas);
                }

            } catch (e) {
                console.error("Capture scan failed:", e);
                iziToast.error({ title: 'Error', message: 'Photo capture failed.', position: 'topRight' });
            }
        };

        function runScanFileFallback(canvas) {
            let targetWidth = canvas.width;
            let targetHeight = canvas.height;
            if (targetWidth > 960) {
                const ratio = 960 / targetWidth;
                targetWidth = 960;
                targetHeight = Math.floor(targetHeight * ratio);
            }

            const downscaleCanvas = document.createElement("canvas");
            downscaleCanvas.width = targetWidth;
            downscaleCanvas.height = targetHeight;
            const downscaleCtx = downscaleCanvas.getContext("2d");
            downscaleCtx.drawImage(canvas, 0, 0, targetWidth, targetHeight);

            downscaleCanvas.toBlob((blob) => {
                if (!blob) {
                    handleScanError();
                    return;
                }
                const file = new File([blob], "captured-frame.png", { type: "image/png" });

                qrReader.scanFile(file, false)
                    .then(decodedText => {
                        if (!isProcessingScan) {
                            onScanSuccess(decodedText);
                        }
                    })
                    .catch(err => {
                        handleScanError();
                    });
            }, "image/png");
        }

        function handleScanError() {
            isProcessingScan = false;
            iziToast.error({ 
                title: 'Not Detected', 
                message: 'Scan failed. Move closer, adjust lighting and try again.', 
                position: 'topRight' 
            });
            $("#scannerStatus")
                .html('<i class="bi bi-broadcast text-danger pulse"></i><span>Scanner Active: Looking for QR Code...</span>')
                .removeClass('bg-primary text-white')
                .addClass('bg-light text-secondary');
        }

        function startBackgroundNativeScan() {
            if (autoScanInterval) {
                clearInterval(autoScanInterval);
                autoScanInterval = null;
            }

            if (typeof BarcodeDetector === "undefined") {
                return;
            }

            let retries = 0;
            const findVideoAndStart = setInterval(() => {
                const video = document.querySelector("#reader video");
                if (video) {
                    clearInterval(findVideoAndStart);
                    
                    const detector = new BarcodeDetector({ formats: ['qr_code'] });
                    autoScanInterval = setInterval(() => {
                        if (isScanning && !lastScannedCode && !isProcessingScan) {
                            detector.detect(video)
                                .then(barcodes => {
                                    if (barcodes && barcodes.length > 0 && isScanning && !lastScannedCode && !isProcessingScan) {
                                        const decodedText = barcodes[0].rawValue;
                                        onScanSuccess(decodedText);
                                    }
                                })
                                .catch(err => { });
                        }
                    }, 250);
                } else {
                    retries++;
                    if (retries > 20) {
                        clearInterval(findVideoAndStart);
                    }
                }
            }, 200);
        }

        // Bind explicit shutter button
        $("#captureScanBtn").off("click").on("click", function () {
            window.captureAndScanFrame();
        });

        // Tap-to-Focus and Auto-Capture trigger on scanner container
        $("#reader").off("click").on("click", function () {
            if (qrReader && isScanning && !isProcessingScan) {
                try {
                    const track = qrReader.getRunningTrack();
                    if (track && track.applyConstraints) {
                        track.applyConstraints({
                            advanced: [{ focusMode: "continuous" }]
                        });
                        iziToast.info({ 
                            title: 'Refocusing', 
                            message: 'Refocusing camera & capturing frame...', 
                            timeout: 800, 
                            position: 'bottomCenter',
                            animateInside: false,
                            transitionIn: 'fadeInUp',
                            transitionOut: 'fadeOutDown'
                        });
                    }
                } catch (e) { }

                setTimeout(() => {
                    if (isScanning && !isProcessingScan) {
                        window.captureAndScanFrame();
                    }
                }, 350);
            }
        });

        // Restart scanner on camera selection change
        $("#cameraSelection").off("change").on("change", function () {
            const selectedId = $(this).val();
            if (isScanning && selectedId) {
                stopScanner().then(() => {
                    initScanner(selectedId);
                });
            } else if (selectedId) {
                initScanner(selectedId);
            }
        });

        // Default: Manual Input View (Focus input field, camera stays OFF until requested)
        setTimeout(function () {
            $("#manualQrCode").focus();
        }, 150);

    });
</script>
