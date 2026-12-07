<?php include "../connection.php"; require_once __DIR__ . "/po_common.php"; po_require_login_page(); ?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Item Master Catalog - Inventory Management</title>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <!-- Select2 -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet" />

    <style>
        :root {
            --primary-gradient: linear-gradient(135deg, #e2f2fe 0%, #dbeafe 100%);
            --accent-green: linear-gradient(135deg, #10b981 0%, #059669 100%);
            --accent-blue: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
            --glass-bg: rgba(255, 255, 255, 0.95);
            --card-shadow: 0 4px 12px rgba(5, 44, 101, 0.05);
            --border-radius: 12px;
        }

        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background-color: #f1f5f9;
            color: #1e293b;
            font-size: 0.88rem;
            letter-spacing: -0.01em;
            padding-bottom: 3rem;
        }

        .font-monospace, .sku-pill, .stock-sku, .stock-num {
            font-family: 'JetBrains Mono', monospace !important;
        }

        /* Hero Header */
        .hero-header {
            background: linear-gradient(135deg, #e2f2fe 0%, #dbeafe 100%);
            border: 1px solid #cbd5e1;
            border-radius: var(--border-radius);
            padding: 0.6rem 1rem;
            color: #052c65;
            box-shadow: 0 4px 12px rgba(5, 44, 101, 0.05);
            margin-bottom: 0.65rem;
            position: relative;
            overflow: hidden;
        }

        .hero-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -10%;
            width: 350px;
            height: 350px;
            background: radial-gradient(circle, rgba(59, 130, 246, 0.1) 0%, rgba(255, 255, 255, 0) 70%);
            border-radius: 50%;
            pointer-events: none;
        }

        .hero-title {
            font-weight: 700;
            font-size: 1.25rem;
            color: #052c65;
            letter-spacing: -0.3px;
            margin-bottom: 0.1rem;
        }

        .hero-subtitle {
            font-size: 0.78rem;
            color: #334155;
            margin-bottom: 0;
        }

        /* KPI Stat Cards */
        .kpi-card {
            background: #ffffff;
            border-radius: 10px;
            padding: 0.5rem 0.75rem;
            box-shadow: var(--card-shadow);
            border: 1px solid #cbd5e1;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            gap: 0.65rem;
        }

        .kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.06);
            border-color: #94a3b8;
        }

        .kpi-icon-box {
            width: 38px;
            height: 38px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            flex-shrink: 0;
        }

        .kpi-blue { background: #eff6ff; color: #2563eb; }
        .kpi-green { background: #ecfdf5; color: #059669; }
        .kpi-purple { background: #f5f3ff; color: #7c3aed; }

        .kpi-value {
            font-size: 1.25rem;
            font-weight: 700;
            color: #052c65;
            line-height: 1.1;
        }

        .kpi-label {
            font-size: 0.72rem;
            font-weight: 600;
            color: #475569;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }

        /* Filter Control Card */
        .filter-card {
            background: #ffffff;
            border-radius: 10px;
            padding: 0.5rem 0.75rem;
            box-shadow: var(--card-shadow);
            border: 1px solid #cbd5e1;
            margin-bottom: 0.65rem;
        }

        .search-input-group .form-control {
            border-radius: 8px;
            padding-left: 2.3rem;
            border: 1px solid #cbd5e1;
            height: 36px;
            font-size: 0.85rem;
        }

        .search-input-group .form-control:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12);
        }

        .search-icon-inside {
            position: absolute;
            left: 0.75rem;
            top: 50%;
            transform: translateY(-50%);
            color: #64748b;
            font-size: 0.85rem;
            z-index: 10;
        }

        /* Item Master Table Card */
        .table-card {
            background: #ffffff;
            border-radius: 10px;
            box-shadow: var(--card-shadow);
            border: 1px solid #cbd5e1;
            overflow: hidden;
        }

        .table-header-dark {
            background: linear-gradient(135deg, #e2f2fe 0%, #dbeafe 100%);
            color: #052c65;
            border-bottom: 1px solid #cbd5e1;
            padding: 0.45rem 0.85rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .table-custom {
            margin-bottom: 0;
        }

        .table-custom th {
            background: #e2f2fe;
            color: #052c65;
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            padding: 0.35rem 0.6rem;
            border-bottom: 2px solid #cbd5e1;
        }

        .table-custom td {
            padding: 0.3rem 0.6rem;
            font-size: 0.75rem;
            vertical-align: middle;
            border-bottom: 1px solid #e2e8f0;
        }

        .table-custom tbody tr:hover {
            background-color: #f8fafc;
        }

        /* Styled Pills & Badges */
        .sku-pill {
            background: #1e293b;
            color: #ffffff;
            font-weight: 700;
            font-size: 0.78rem;
            padding: 0.3rem 0.7rem;
            border-radius: 6px;
            letter-spacing: 0.5px;
            display: inline-block;
        }

        .category-pill {
            background: #e0f2fe;
            color: #0369a1;
            font-weight: 600;
            font-size: 0.7rem;
            padding: 0.15rem 0.55rem;
            border-radius: 12px;
            border: 1px solid #bae6fd;
            display: inline-block;
        }

        .unit-pill {
            background: #f1f5f9;
            color: #334155;
            font-weight: 600;
            font-size: 0.7rem;
            padding: 0.15rem 0.45rem;
            border-radius: 6px;
            border: 1px solid #e2e8f0;
            display: inline-block;
        }

        .badge-variation-count {
            background: #64748b;
            color: #fff;
            font-size: 0.65rem;
            font-weight: 700;
            padding: 0.15rem 0.35rem;
            border-radius: 5px;
        }

        .price-tag {
            font-weight: 700;
            color: #059669;
            font-size: 0.8rem;
        }

        .badge-status {
            font-weight: 600;
            font-size: 0.7rem;
            padding: 0.15rem 0.5rem;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
        }

        .badge-status.active {
            background: #dcfce7;
            color: #15803d;
            border: 1px solid #bbf7d0;
        }

        .badge-status.inactive {
            background: #fee2e2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }

        .item-photo-thumb {
            width: 28px;
            height: 28px;
            object-fit: cover;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
        }

        .item-photo-placeholder {
            width: 28px;
            height: 28px;
            border-radius: 6px;
            background: #f1f5f9;
            border: 1px dashed #cbd5e1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .item-name-title {
            font-size: 0.82rem;
            letter-spacing: -0.2px;
        }

        .super-small {
            font-size: 0.7rem;
        }

        /* Buttons */
        .btn-add-item {
            background: var(--accent-green);
            color: #ffffff;
            font-weight: 600;
            border-radius: 10px;
            padding: 0.55rem 1.35rem;
            border: none;
            box-shadow: 0 4px 14px rgba(16, 185, 129, 0.3);
            transition: all 0.3s ease;
        }

        .btn-add-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
            color: #ffffff;
        }

        .btn-action-edit {
            background: #0284c7;
            color: #ffffff;
            font-weight: 600;
            border: 1px solid #0284c7;
            border-radius: 5px;
            padding: 0.15rem 0.42rem;
            font-size: 0.68rem;
            transition: all 0.2s ease;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 3px;
        }

        .btn-action-edit:hover {
            background: #0369a1;
            color: #ffffff;
            border-color: #0369a1;
            transform: translateY(-1px);
        }

        .btn-action-deactivate {
            background: #fff7ed;
            color: #c2410c;
            border: 1px solid #fed7aa;
            font-weight: 600;
            border-radius: 5px;
            padding: 0.15rem 0.42rem;
            font-size: 0.68rem;
            transition: all 0.2s ease;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 3px;
        }

        .btn-action-deactivate:hover {
            background: #ea580c;
            color: #ffffff;
            border-color: #ea580c;
            transform: translateY(-1px);
        }

        .btn-action-activate {
            background: #f0fdf4;
            color: #15803d;
            border: 1px solid #bbf7d0;
            font-weight: 600;
            border-radius: 5px;
            padding: 0.15rem 0.42rem;
            font-size: 0.68rem;
            transition: all 0.2s ease;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 3px;
        }

        .btn-action-activate:hover {
            background: #16a34a;
            color: #ffffff;
            border-color: #16a34a;
            transform: translateY(-1px);
        }

        .btn-action-delete {
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #fecaca;
            font-weight: 600;
            border-radius: 5px;
            padding: 0.15rem 0.42rem;
            font-size: 0.68rem;
            transition: all 0.2s ease;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 3px;
        }

        .btn-action-delete:hover {
            background: #dc2626;
            color: #ffffff;
            border-color: #dc2626;
            transform: translateY(-1px);
        }

        /* Modals */
        .modal-content {
            border-radius: 16px;
            border: none;
            overflow: hidden;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }

        .modal-header-solid-blue {
            background-color: #2563eb;
            color: #ffffff;
            padding: 1rem 1.5rem;
        }

        .modal-footer {
            border-top: 1px solid #e2e8f0;
            background-color: #f8fafc;
            padding: 0.75rem 1.5rem;
        }

        .form-label {
            color: #334155;
            font-weight: 600;
            font-size: 0.8rem;
            margin-bottom: 0.35rem;
        }

        .form-control,
        .form-select {
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            font-size: 0.85rem;
            padding: 0.45rem 0.75rem;
            transition: all 0.2s ease;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
        }

        .btn-secondary {
            background: #f1f5f9;
            color: #475569;
            border: 1px solid #cbd5e1;
            font-weight: 600;
        }

        .btn-secondary:hover {
            background: #e2e8f0;
            color: #1e293b;
        }

        .table-mini thead th {
            background: #f8fafc;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
            padding: 0.4rem 0.5rem;
            border-bottom: 1px solid #e2e8f0;
        }

        .table-mini tbody td {
            padding: 0.3rem 0.4rem;
        }

        .section-separator {
            border-bottom: 2px dashed #e2e8f0;
            margin: 1.25rem 0;
        }
    </style>
</head>

<body>

    <div class="container-fluid py-4 px-4">
        <!-- Header Section -->
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <div>
                <h4 class="page-title mb-1"><i class="fas fa-boxes-stacked me-2 text-primary"></i>Purchase Item Master
                </h4>
                <p class="text-muted small mb-0">Manage master inventory purchase catalogue, variants, units, and
                    pricing</p>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-outline-primary btn-sm rounded-2 px-3 py-1 fw-semibold" onclick="fetchItemMaster()" title="Refresh Item Master Data">
                    <i class="fas fa-sync-alt me-1"></i> Refresh
                </button>
                <button class="btn btn-add-item" onclick="openNewItemModal()">
                    <i class="fas fa-plus-circle me-1"></i> Add New Item
                </button>
            </div>
        </div>

        <!-- Metric Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="kpi-card">
                    <div class="kpi-icon-box kpi-blue">
                        <i class="fas fa-box"></i>
                    </div>
                    <div>
                        <div class="kpi-value" id="kpiTotalItems">0</div>
                        <div class="kpi-label">Total Purchase Items</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="kpi-card">
                    <div class="kpi-icon-box kpi-green">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div>
                        <div class="kpi-value" id="kpiActiveItems">0</div>
                        <div class="kpi-label">Active Items</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="kpi-card">
                    <div class="kpi-icon-box kpi-purple">
                        <i class="fas fa-tags"></i>
                    </div>
                    <div>
                        <div class="kpi-value" id="kpiTotalCategories">0</div>
                        <div class="kpi-label">Active Categories</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter Control Card -->
        <div class="filter-card">
            <div class="row g-2 align-items-center">
                <div class="col-md-4">
                    <div class="position-relative search-input-group">
                        <i class="fas fa-search search-icon-inside"></i>
                        <input type="text" id="filterSearch" class="form-control" placeholder="Search by Item Name, SKU Code, or HSN Code...">
                    </div>
                </div>
                <div class="col-md-3">
                    <select id="filterCategory" class="form-select form-select-sm" style="height: 36px; border-radius: 8px;" onchange="fetchItemMaster()">
                        <option value="">All Categories</option>
                    </select>
                </div>
                <div class="col-md-5 d-flex gap-2">
                    <select id="filterStatus" class="form-select form-select-sm" style="height: 36px; border-radius: 8px;" onchange="fetchItemMaster()">
                        <option value="">All Statuses</option>
                        <option value="Active">Active Only</option>
                        <option value="Inactive">Inactive Only</option>
                    </select>
                    <select id="filterCheck" class="form-select form-select-sm" style="height: 36px; border-radius: 8px;" onchange="fetchItemMaster()" title="Items that need attention">
                        <option value="">All items</option>
                        <option value="conversion">Conversion missing (1 Box = ? Nos)</option>
                        <option value="gst">GST not set</option>
                        <option value="seed">Seed not linked (Seed category)</option>
                    </select>
                    <button class="btn btn-sm btn-outline-secondary rounded-2 px-3" onclick="resetFilters()" title="Reset Filters">
                        <i class="fas fa-undo"></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- Main Card: Purchase Item Master List -->
        <div class="table-card">
            <div class="table-header-dark">
                <span class="fw-bold fs-6" style="color:#052c65;"><i class="fas fa-list me-2"></i> Master Product Items</span>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-1 rounded-pill" id="recordCountBadge">0 Records</span>
            </div>
            <div class="table-responsive">
                <table class="table align-middle table-custom" id="itemMasterTable">
                    <thead>
                        <tr>
                            <th style="width: 50px;" class="text-center">Photo</th>
                            <th>Item Name & Category</th>
                            <th style="width: 230px;">Units, pack &amp; GST</th>
                            <th style="width: 120px;">Purchase rate</th>
                            <th style="width: 85px;">Status</th>
                            <th style="width: 215px; min-width: 215px;" class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="itemsTableBody">
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">
                                <div class="spinner-border spinner-border-sm text-primary me-2"></div>
                                Loading Item Master records...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- Add / Edit item: shared Tally-style form (also used on the Purchase Orders page) -->
    <?php include __DIR__ . '/partials/item_form_modal.php'; ?>

    <!-- JS Scripts -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="js/item_form.js?v=<?php echo filemtime(__DIR__ . '/js/item_form.js'); ?>"></script>

    <script>
        // the shared item form reloads this list after a save
        window.onItemSaved = function () { fetchItemMaster(); };

        $(document).ready(function () {
            fetchItemMaster();
            $("#filterSearch").on("keyup search", function () {
                fetchItemMaster();
            });
        });

        function fetchItemMaster() {
            const search = $("#filterSearch").val();
            const categoryId = $("#filterCategory").val();
            const status = $("#filterStatus").val();
            const check = $("#filterCheck").val();

            $.ajax({
                url: 'ajax_po.php',
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'list_item_master',
                    search: search,
                    category_id: categoryId,
                    status: status,
                    check: check
                },
                success: function (res) {
                    if (res && res.rows) {
                        $('#itemsTableBody').html(res.rows);
                    }
                    if (res && res.stats) {
                        $('#kpiTotalItems').text(res.stats.total || 0);
                        $('#kpiActiveItems').text(res.stats.active || 0);
                        $('#kpiTotalCategories').text(res.stats.categories || 0);
                        $('#recordCountBadge').text((res.stats.shown || 0) + ' shown of ' + (res.stats.total || 0));
                        $('#filterCheck option[value="conversion"]').text('Conversion missing (1 Box = ? Nos): ' + (res.stats.conversion_missing || 0));
                        $('#filterCheck option[value="gst"]').text('GST not set: ' + (res.stats.gst_missing || 0));
                        $('#filterCheck option[value="seed"]').text('Seed not linked (Seed category): ' + (res.stats.seed_missing || 0));
                    }
                },
                error: function (xhr, status, error) {
                    console.error("fetchItemMaster Error:", status, error, xhr.responseText);
                    $('#itemsTableBody').html(`<tr><td colspan="6" class="text-center text-danger py-4"><i class="fas fa-exclamation-triangle me-1"></i> Error loading data. Please check server logs or refresh.</td></tr>`);
                }
            });
        }

        function resetFilters() {
            $("#filterSearch").val('');
            $("#filterCategory").val('');
            $("#filterStatus").val('');
            $("#filterCheck").val('');
            fetchItemMaster();
        }

        function toggleItemStatus(itemId, newStatus) {
            let actionText = newStatus === 'Active' ? 'activate' : 'deactivate';
            let btnColor   = newStatus === 'Active' ? '#10b981' : '#f59e0b';
            Swal.fire({
                title: (newStatus === 'Active' ? 'Activate Item?' : 'Deactivate Item?'),
                text: `Are you sure you want to ${actionText} this item?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: btnColor,
                cancelButtonColor: '#6b7280',
                confirmButtonText: `Yes, ${actionText}`
            }).then((result) => {
                if (result.isConfirmed) {
                    $.post('ajax_po.php', { action: 'toggle_item_status', item_id: itemId, status: newStatus }, function (res) {
                        if (res.status === 'success') {
                            Swal.fire({ icon: 'success', title: 'Updated', text: res.message, timer: 1500, showConfirmButton: false });
                            fetchItemMaster();
                        } else {
                            Swal.fire('Error', res.message, 'error');
                        }
                    }, 'json');
                }
            });
        }

        function deleteItemMaster(itemId, itemName) {
            Swal.fire({
                title: 'Delete Item?',
                text: `Are you sure you want to permanently delete "${itemName || 'this item'}"? This action cannot be undone.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ef4444',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Yes, delete permanently'
            }).then((result) => {
                if (result.isConfirmed) {
                    $.post('ajax_po.php', { action: 'delete_item_master', item_id: itemId }, function (res) {
                        if (res.status === 'success') {
                            Swal.fire({ icon: 'success', title: 'Deleted', text: res.message, timer: 1500, showConfirmButton: false });
                            fetchItemMaster();
                        } else {
                            Swal.fire('Cannot Delete', res.message, 'error');
                        }
                    }, 'json');
                }
            });
        }
    </script>
</body>
</html>
