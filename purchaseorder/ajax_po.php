<?php
ob_start();
error_reporting(0);
ini_set('display_errors', '0');

require_once dirname(__DIR__) . "/connection.php";
require_once __DIR__ . "/po_common.php";
require_once __DIR__ . "/po_functions.php";
require_once __DIR__ . "/item_functions.php";

header('Content-Type: application/json');
po_require_login_json();

// Normalize DB connections across all hosting environments
if (!isset($krfconn) || !($krfconn instanceof mysqli)) {
    $krfconn = (isset($conn) && ($conn instanceof mysqli)) ? $conn : null;
}
if (!isset($conn) || !($conn instanceof mysqli)) {
    $conn = (isset($krfconn) && ($krfconn instanceof mysqli)) ? $krfconn : null;
}

$action = $_POST['action'] ?? '';

if ($action == 'list_pos') {
    $filters = [
        'status' => $_POST['status'] ?? '',
        'search' => $_POST['search'] ?? ''
    ];
    $pos = getPurchaseOrders($krfconn, $filters);

    // Compute Overall PO Stats across the entire system
    $totalCount = 0;
    $draftCount = 0;
    $partialCount = 0;
    $receivedCount = 0;
    $cancelledCount = 0;
    $totalVal = 0;

    $statQ = $krfconn->query("SELECT
        COUNT(*) as total_orders,
        SUM(CASE WHEN LOWER(status) = 'draft' OR status IS NULL OR status = '' THEN 1 ELSE 0 END) as draft_orders,
        SUM(CASE WHEN LOWER(status) = 'partial' THEN 1 ELSE 0 END) as partial_orders,
        SUM(CASE WHEN LOWER(status) = 'received' THEN 1 ELSE 0 END) as received_orders,
        SUM(CASE WHEN LOWER(status) = 'cancelled' THEN 1 ELSE 0 END) as cancelled_orders,
        SUM(CASE WHEN LOWER(status) != 'cancelled' THEN COALESCE(NULLIF(total_amount, 0), (SELECT SUM(total_price) FROM inventory_purchase_order_items WHERE po_id = inventory_purchase_orders.po_id), 0) ELSE 0 END) as total_val
        FROM inventory_purchase_orders");
    if ($statQ && $sRow = $statQ->fetch_assoc()) {
        $totalCount = intval($sRow['total_orders'] ?? 0);
        $draftCount = intval($sRow['draft_orders'] ?? 0);
        $partialCount = intval($sRow['partial_orders'] ?? 0);
        $receivedCount = intval($sRow['received_orders'] ?? 0);
        $cancelledCount = intval($sRow['cancelled_orders'] ?? 0);
        $totalVal = floatval($sRow['total_val'] ?? 0);
    }

    $isReceivedOnly = (strtolower($filters['status']) === 'received');
    $displayedTotal = 0;
    $rows = "";

    if ($isReceivedOnly) {
        $headers = "<tr>
            <th>PO Number</th>
            <th>Vendor / Supplier</th>
            <th>PO Date</th>
            <th>Invoice #</th>
            <th>Invoice Date</th>
            <th>Received / Updated</th>
            <th>Amount</th>
            <th>Status</th>
            <th>Actions</th>
        </tr>";
    } else {
        $headers = "<tr>
            <th>PO Number</th>
            <th>Vendor / Supplier</th>
            <th>Date</th>
            <th>Amount</th>
            <th>Status</th>
            <th>Actions</th>
        </tr>";
    }

    if (count($pos) > 0) {
        foreach ($pos as $po) {
            $amt = (float)(!empty($po['total_amount']) && (float)$po['total_amount'] > 0 ? $po['total_amount'] : ($po['calculated_total_amount'] ?? 0));
            $displayedTotal += $amt;
            $stLower = strtolower($po['status'] ?? 'draft');
            $isReceived = ($stLower === 'received');
            $isCancelled = ($stLower === 'cancelled');
            $isPartial = ($stLower === 'partial');
            $isDraft = !$isReceived && !$isCancelled && !$isPartial;

            if ($isReceived) {
                $doneBy = !empty($po['completed_by']) ? " title='Marked complete by " . htmlspecialchars($po['completed_by'], ENT_QUOTES) . "'" : "";
                $statusBadge = "<span class='badge bg-success-subtle text-success border border-success-subtle px-3 py-1 rounded-pill fw-bold'{$doneBy}><i class='fas fa-check-circle me-1'></i>Received (complete)</span>";
            } else if ($isCancelled) {
                $statusBadge = "<span class='badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-1 rounded-pill fw-bold'><i class='fas fa-ban me-1'></i>Cancelled</span>";
            } else if ($isPartial) {
                $statusBadge = "<span class='badge bg-info-subtle text-info-emphasis border border-info-subtle px-3 py-1 rounded-pill fw-bold'><i class='fas fa-truck-loading me-1'></i>Part received</span>";
            } else {
                $statusBadge = "<span class='badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-1 rounded-pill fw-bold'><i class='fas fa-clock me-1'></i>Draft</span>";
            }
            
            $poNumHtml = "<span class='fw-bold text-dark font-monospace'><i class='fas fa-file-invoice text-primary me-1 opacity-75'></i>{$po['po_number']}</span>";
            $vendorHtml = !empty($po['VendorName']) ? "<span class='fw-semibold text-secondary'>{$po['VendorName']}</span>" : "<span class='text-muted small'>N/A</span>";
            $dateHtml = "<span class='text-muted super-small'><i class='far fa-calendar-alt me-1 text-info'></i>{$po['po_date']}</span>";
            $amountHtml = "<span class='fw-bold text-primary fs-6'>₹" . number_format($amt, 2) . "</span>";

            // If status is Draft, show Remove PO button. If status is Received or Cancelled, do not show remove PO.
            $deleteBtn = ($isDraft) 
                ? "<button class='btn btn-sm btn-outline-danger rounded-2 fw-semibold' onclick='deletePO({$po['po_id']}, \"{$po['po_number']}\")' title='Remove / Cancel Purchase Order'><i class='fas fa-trash-alt me-1'></i>Remove</button>" 
                : "";

            // Goods can be received until the order is marked complete (Received) or cancelled
            $receiveBtn = ($isDraft || $isPartial)
                ? "<button class='btn btn-sm btn-outline-success me-1 rounded-2 fw-semibold' onclick='receivePO({$po['po_id']})' title='Receive Goods'><i class='fas fa-box-open me-1'></i>Receive</button>"
                : "";
            if ($isPartial) {
                $receiveBtn .= "<button class='btn btn-sm btn-outline-secondary me-1 rounded-2 fw-semibold' onclick='completePO({$po['po_id']}, \"{$po['po_number']}\")' title='No more goods will come for this order'><i class='fas fa-flag-checkered me-1'></i>Mark complete</button>";
            }

            // Show PDF button only for Draft orders
            $pdfBtn = ($isDraft) 
                ? "<a href='generate_po_pdf.php?po_id={$po['po_id']}' target='_blank' class='btn btn-sm btn-outline-danger me-1 rounded-2 fw-semibold' title='Download / Print PDF'><i class='fas fa-file-pdf me-1'></i>PDF</a>" 
                : "";

            if ($isReceivedOnly) {
                $invNo = !empty($po['invoice_no']) 
                    ? "<span class='badge bg-light text-dark border font-monospace fw-bold'><i class='fas fa-receipt me-1 text-primary'></i>" . htmlspecialchars($po['invoice_no']) . "</span>" 
                    : "<span class='text-muted small'>-</span>";

                $invDate = (!empty($po['invoice_date']) && $po['invoice_date'] != '0000-00-00') 
                    ? "<span class='text-muted super-small'><i class='far fa-calendar-alt me-1 text-primary'></i>{$po['invoice_date']}</span>" 
                    : "<span class='text-muted small'>-</span>";

                $recUser = !empty($po['received_by']) 
                    ? htmlspecialchars($po['received_by']) 
                    : (!empty($po['created_by']) ? htmlspecialchars($po['created_by']) : 'Admin');

                $recDate = (!empty($po['received_date']) && $po['received_date'] != '0000-00-00') 
                    ? $po['received_date'] 
                    : (!empty($po['receipt_created_at']) ? date('Y-m-d', strtotime($po['receipt_created_at'])) : '-');

                $recByHtml = "<div><span class='badge bg-info-subtle text-info border super-small'><i class='fas fa-user-check me-1'></i>{$recUser}</span></div><div class='super-small text-muted mt-1'><i class='fas fa-clock me-1 text-secondary'></i>{$recDate}</div>";

                $previewBtn = !empty($po['receipt_id']) 
                    ? "<button class='btn btn-sm btn-outline-info me-1 rounded-2 fw-semibold' onclick='previewInvoice({$po['receipt_id']})' title='Preview Invoice Document'><i class='fas fa-file-invoice me-1'></i>Invoice</button>" 
                    : "";

                $rows .= "<tr>
                    <td>{$poNumHtml}</td>
                    <td>{$vendorHtml}</td>
                    <td>{$dateHtml}</td>
                    <td>{$invNo}</td>
                    <td>{$invDate}</td>
                    <td>{$recByHtml}</td>
                    <td>{$amountHtml}</td>
                    <td>{$statusBadge}</td>
                    <td class='text-nowrap'>
                        <button class='btn btn-sm btn-outline-primary me-1 rounded-2 fw-semibold' onclick='viewPO({$po['po_id']})' title='View Order Details'><i class='fas fa-eye me-1'></i>View</button>
                        {$previewBtn}
                        {$receiveBtn}
                    </td>
                </tr>";
            } else {
                $rows .= "<tr>
                    <td>{$poNumHtml}</td>
                    <td>{$vendorHtml}</td>
                    <td>{$dateHtml}</td>
                    <td>{$amountHtml}</td>
                    <td>{$statusBadge}</td>
                    <td class='text-nowrap'>
                        <button class='btn btn-sm btn-outline-primary me-1 rounded-2 fw-semibold' onclick='viewPO({$po['po_id']})' title='View Order Details'><i class='fas fa-eye me-1'></i>View</button>
                        {$pdfBtn}
                        {$receiveBtn}
                        {$deleteBtn}
                    </td>
                </tr>";
            }
        }

        // Generate Footer Total
        if ($isReceivedOnly) {
            $footer = "<tr class='fw-bold bg-light border-top border-2'>
                <td colspan='6' class='text-end text-uppercase text-secondary py-3'>Total Received Amount (" . count($pos) . " Orders):</td>
                <td class='text-success fw-bold fs-6 py-3'>₹" . number_format($displayedTotal, 2) . "</td>
                <td colspan='2'></td>
            </tr>";
        } else {
            $statusLabel = !empty($filters['status']) ? htmlspecialchars($filters['status']) : 'All';
            $footer = "<tr class='fw-bold bg-light border-top border-2'>
                <td colspan='3' class='text-end text-uppercase text-secondary py-3'>Total {$statusLabel} Amount (" . count($pos) . " Orders):</td>
                <td class='text-primary fw-bold fs-6 py-3'>₹" . number_format($displayedTotal, 2) . "</td>
                <td colspan='2'></td>
            </tr>";
        }
    } else {
        $colSpan = $isReceivedOnly ? 9 : 6;
        $rows = "<tr>
            <td colspan='{$colSpan}' class='text-center py-5 text-muted'>
                <div class='empty-state-box'>
                    <i class='fas fa-file-invoice fs-1 d-block mb-3 opacity-25 text-primary'></i>
                    <h6 class='fw-bold text-secondary mb-1'>No Purchase Orders Found</h6>
                    <p class='small text-muted mb-0'>Try adjusting your search query or status filter.</p>
                </div>
            </td>
        </tr>";
        $footer = "";
    }

    echo json_encode([
        'headers' => $headers,
        'rows' => $rows,
        'footer' => $footer,
        'stats' => [
            'total' => $totalCount,
            'draft' => $draftCount,
            'partial' => $partialCount,
            'received' => $receivedCount,
            'cancelled' => $cancelledCount,
            'total_val' => '₹' . number_format($totalVal, 2)
        ]
    ]);
    exit;
}

if ($action == 'delete_po' || $action == 'cancel_po') {
    $poId = intval($_POST['po_id'] ?? 0);
    $remark = trim($_POST['remark'] ?? $_POST['remarks'] ?? 'Cancelled by user');

    if ($poId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Purchase Order ID.']);
        exit;
    }

    // Check PO status
    $stmt = $krfconn->prepare("SELECT po_number, status, remarks FROM inventory_purchase_orders WHERE po_id = ?");
    if (!$stmt) {
        echo json_encode(['status' => 'error', 'message' => 'DB prepare error: ' . $krfconn->error]);
        exit;
    }
    $stmt->bind_param("i", $poId);
    $stmt->execute();
    $res = $stmt->get_result();
    $po = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    if (!$po) {
        echo json_encode(['status' => 'error', 'message' => 'Purchase Order not found.']);
        exit;
    }

    if (strtolower($po['status']) === 'received') {
        echo json_encode(['status' => 'error', 'message' => 'Cannot remove or cancel a Received Purchase Order.']);
        exit;
    }

    // Also check if any receipts exist
    $recCheck = $krfconn->query("SELECT COUNT(*) AS total_receipts FROM inventory_purchase_receipts WHERE po_id = {$poId}");
    if ($recCheck && ($recRow = $recCheck->fetch_assoc()) && (int)$recRow['total_receipts'] > 0) {
        echo json_encode(['status' => 'error', 'message' => 'Cannot cancel PO because goods receipts have already been recorded against it.']);
        exit;
    }

    $krfconn->begin_transaction();
    try {
        // 1. Update inventory_purchase_orders: status = 'Cancelled', remarks = ?
        $stmtPo = $krfconn->prepare("UPDATE inventory_purchase_orders SET status = 'Cancelled', remarks = ? WHERE po_id = ?");
        if ($stmtPo) {
            $stmtPo->bind_param("si", $remark, $poId);
            $stmtPo->execute();
            $stmtPo->close();
        }

        // 2. Update inventory_purchase_order_items: status = 'Cancelled', remark = ?
        $stmtItems = $krfconn->prepare("UPDATE inventory_purchase_order_items SET status = 'Cancelled', remark = ? WHERE po_id = ?");
        if ($stmtItems) {
            $stmtItems->bind_param("si", $remark, $poId);
            $stmtItems->execute();
            $stmtItems->close();
        }

        // 3. Reset any linked demands in inventory_purchase_demand_alerts and krf_production_stockorder if they exist
        @$krfconn->query("UPDATE inventory_purchase_demand_alerts SET status = 'Pending', po_id = NULL WHERE po_id = {$poId}");
        @$krfconn->query("UPDATE krf_production_stockorder SET po_number = NULL, po_id = NULL WHERE po_id = {$poId}");

        $krfconn->commit();
        echo json_encode([
            'status' => 'success',
            'message' => "Purchase Order #{$po['po_number']} status updated to 'Cancelled' with remark."
        ]);
    } catch (Exception $e) {
        $krfconn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Failed to cancel PO: ' . $e->getMessage()]);
    }
    exit;
}

if ($action == 'delete_po_item') {
    $poItemId = intval($_POST['po_item_id'] ?? 0);
    $poId = intval($_POST['po_id'] ?? 0);

    if ($poItemId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid PO Item ID.']);
        exit;
    }

    // Check item record
    $stmt = $krfconn->prepare("SELECT poi.*, po.status AS po_status FROM inventory_purchase_order_items poi LEFT JOIN inventory_purchase_orders po ON po.po_id = poi.po_id WHERE poi.po_item_id = ?");
    if (!$stmt) {
        echo json_encode(['status' => 'error', 'message' => 'DB prepare error: ' . $krfconn->error]);
        exit;
    }
    $stmt->bind_param("i", $poItemId);
    $stmt->execute();
    $res = $stmt->get_result();
    $item = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    if (!$item) {
        echo json_encode(['status' => 'error', 'message' => 'PO item entry not found.']);
        exit;
    }

    if ($poId <= 0) {
        $poId = intval($item['po_id']);
    }

    // Lines can only be removed from an order that has not received anything yet
    if (strtolower((string)($item['po_status'] ?? '')) !== 'draft') {
        echo json_encode(['status' => 'error', 'message' => 'Lines can only be removed from a Draft order (nothing received yet).']);
        exit;
    }
    if ((float)($item['received_qty'] ?? 0) > 0) {
        echo json_encode(['status' => 'error', 'message' => 'Cannot remove item because it has already been received in inventory.']);
        exit;
    }

    $krfconn->begin_transaction();
    try {
        // Delete item from inventory_purchase_order_items
        $del = $krfconn->prepare("DELETE FROM inventory_purchase_order_items WHERE po_item_id = ?");
        if ($del) {
            $del->bind_param("i", $poItemId);
            $del->execute();
            $del->close();
        }

        // Recalculate totals for the PO
        if ($poId > 0) {
            $sumRes = $krfconn->query("SELECT 
                COALESCE(SUM(taxable_amount), 0) AS total_taxable, 
                COALESCE(SUM(gst_amount), 0) AS total_gst, 
                COALESCE(SUM(total_price), 0) AS grand_total,
                COUNT(*) AS remaining_items,
                SUM(CASE WHEN received_qty >= quantity AND quantity > 0 THEN 1 ELSE 0 END) AS fully_received_count,
                SUM(CASE WHEN received_qty > 0 THEN 1 ELSE 0 END) AS any_received_count
                FROM inventory_purchase_order_items WHERE po_id = {$poId}");
            
            if ($sumRes && ($sum = $sumRes->fetch_assoc())) {
                $remItems = (int)$sum['remaining_items'];
                $totTaxable = (float)$sum['total_taxable'];
                $totGst = (float)$sum['total_gst'];
                $grandTot = (float)$sum['grand_total'];
                $fullRec = (int)$sum['fully_received_count'];
                $anyRec = (int)$sum['any_received_count'];

                $newPoStatus = 'Draft';
                if ($remItems > 0 && $fullRec === $remItems) {
                    $newPoStatus = 'Received';
                } else if ($anyRec > 0) {
                    $newPoStatus = 'Partial';
                } else if ($remItems === 0) {
                    $newPoStatus = 'Draft';
                }

                $upPo = $krfconn->prepare("UPDATE inventory_purchase_orders SET taxable_amount = ?, gst_amount = ?, total_amount = ?, status = ? WHERE po_id = ?");
                if ($upPo) {
                    $upPo->bind_param("dddsi", $totTaxable, $totGst, $grandTot, $newPoStatus, $poId);
                    $upPo->execute();
                    $upPo->close();
                }
            }
        }

        $krfconn->commit();
        echo json_encode([
            'status' => 'success',
            'message' => 'Item entry removed from Purchase Order successfully.'
        ]);
    } catch (Exception $e) {
        $krfconn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Failed to remove item: ' . $e->getMessage()]);
    }
    exit;
}

if ($action == 'list_vendors') {
    // UPDATED: Fetch from supplier_authorizedperson (Vendor/Supplier List)
    // Table: supplier_authorizedperson (sno as ID, paytoname as Name)

    $res = $conn->query("SELECT paytoid, paytoname, gstno FROM supplier_authorizedperson ORDER BY paytoname");

    // data-state = first two digits of the vendor's GSTIN: another state than ours -> IGST, else CGST + SGST
    $options = "<option value=''>Select Vendor</option>";
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $vid = htmlspecialchars((string)$row['paytoid'], ENT_QUOTES);
            $vnm = htmlspecialchars((string)$row['paytoname'], ENT_QUOTES);
            $st = po_gstin_state($row['gstno'] ?? '');
            $options .= "<option value='{$vid}' data-state='{$st}'>{$vnm}</option>";
        }
    } else {
        $options .= "<option disabled>No Vendors Found</option>";
    }

    echo json_encode(['options' => $options, 'company_state' => po_company_state_code()]);
    exit;
}

if ($action == 'list_items') {
    $res = $krfconn->query("SELECT item_id, item_name, sku, seed_id FROM inventory_purchase_item_master WHERE status='Active' ORDER BY item_name");
    $options = "<option value=''>Select Item</option>";
    $items = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $sid = !empty($row['seed_id']) ? $row['seed_id'] : '0';
            $options .= "<option value='{$row['item_id']}' data-seed-id='{$sid}'>{$row['item_name']} ({$row['sku']})</option>";
            $items[] = [
                'id' => (string) $row['item_id'],
                'seed_id' => (string) $sid,
                'name' => (string) $row['item_name'],
                'sku' => (string) ($row['sku'] ?? ''),
                'text' => $row['item_name'] . (!empty($row['sku']) ? " ({$row['sku']})" : "")
            ];
        }
    }
    echo json_encode(['options' => $options, 'items' => $items]);
    exit;
}

if ($action == 'list_uoms') {
    // active units; for_items = 1 gives only the units that can be an item's unit
    $onlyItems = !empty($_POST['for_items']);
    $units = [];
    $options = "<option value=''>Select UOM</option>";
    foreach (po_units($krfconn) as $u) {
        if ($u['status'] !== 1 || ($onlyItems && $u['for_items'] !== 1)) {
            continue;
        }
        $units[] = ['code' => $u['code'], 'name' => $u['name'], 'type' => $u['type'], 'decimals' => $u['decimals'], 'uqc' => $u['uqc']];
        $code = htmlspecialchars($u['code'], ENT_QUOTES);
        $nm = htmlspecialchars($u['name'], ENT_QUOTES);
        $options .= "<option value='$code'>$nm ($code)</option>";
    }
    echo json_encode(['options' => $options, 'units' => $units]);
    exit;
}

if ($action == 'create_po') {
    $data = [
        'vendor_id' => $_POST['vendor_id'],
        'po_date' => $_POST['po_date'],
        'expected_date' => $_POST['expected_date'],
        'items' => json_decode($_POST['items'], true)
    ];

    $res = savePurchaseOrder($krfconn, $data);
    echo json_encode($res);
    exit;
}

if ($action == 'get_po') {
    $id = $_POST['po_id'];
    $po = getPurchaseOrderById($krfconn, $id);
    if ($po) {
        // Format Items HTML
        $itemsHtml = "";
        $totalTaxable = 0;
        $totalGst = 0;
        $grandTotal = 0;

        foreach ($po['items'] as $item) {
            $h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES); };
            $unitDesc = !empty($item['unit_size']) ? " <small class='text-muted'>Pack: " . $h($item['unit_size']) . "</small>" : "";

            // the unit the line is ordered in, and its conversion to the stock (base) unit
            $lineUom = $h($item['line_uom']);
            $baseUomText = $h($item['base_uom']);
            $convText = $item['conversion_text'] !== '' ? " &middot; " . $h($item['conversion_text']) : '';
            $uomModeBadge = "<span class='badge bg-light text-dark border me-1'><i class='fas fa-ruler-combined me-1 text-primary'></i>{$lineUom}{$convText}</span>";

            $trackingBadges = "";
            if (!empty($item['batch_required'])) {
                $trackingBadges .= "<span class='badge bg-info-subtle text-info border me-1'><i class='fas fa-barcode me-1'></i>Batch no.</span>";
            }
            if (!empty($item['expiry_required'])) {
                $trackingBadges .= "<span class='badge bg-danger-subtle text-danger border me-1'><i class='fas fa-calendar-times me-1'></i>Expiry date</span>";
            }

            $qtyDetail = ($item['conversion_text'] !== '')
                ? " <small class='text-muted d-block'>= " . po_fmt_qty((float)$item['quantity'] * $item['conversion_factor']) . " {$baseUomText}</small>"
                : "";

            $taxable = (float)($item['taxable_amount'] ?? ((float)$item['quantity'] * (float)$item['unit_price']));
            $gstP = (float)($item['gst_percent'] ?? 0);
            $gstAmt = (float)($item['gst_amount'] ?? ($taxable * ($gstP / 100)));
            $lineTot = (float)($item['total_price'] ?? ($taxable + $gstAmt));

            $totalTaxable += $taxable;
            $totalGst += $gstAmt;
            $grandTotal += $lineTot;

            $igstP = (float)($item['igst_percent'] ?? 0);
            $splitText = $gstP > 0
                ? ($igstP > 0 ? "IGST " . po_fmt_qty($igstP) . "%" : "CGST " . po_fmt_qty($gstP / 2) . "% + SGST " . po_fmt_qty($gstP / 2) . "%")
                : '';
            $gstBadge = ($gstP > 0)
                ? "<span class='badge bg-warning-subtle text-dark border'>" . po_fmt_qty($gstP) . "% (₹" . number_format($gstAmt, 2) . ")</span><small class='text-muted d-block'>{$splitText}</small>"
                : "<span class='badge bg-light text-muted border'>0%</span>";

            $itemsHtml .= "<tr>
                <td>
                    <div class='fw-bold text-dark'>" . $h($item['item_name']) . " <span class='text-muted small'>(" . $h($item['sku']) . ")</span></div>
                    {$unitDesc}
                    <div class='mt-1 d-flex flex-wrap gap-1 align-items-center'>
                        {$uomModeBadge}
                        {$trackingBadges}
                    </div>
                </td>
                <td>
                    <span class='fw-bold fs-6 text-dark'>" . po_fmt_qty($item['quantity']) . " {$lineUom}</span>
                    {$qtyDetail}
                </td>
                <td class='fw-semibold'>₹" . number_format($item['unit_price'], 2) . "</td>
                <td>₹" . number_format($taxable, 2) . "</td>
                <td>{$gstBadge}</td>
                <td class='fw-bold text-primary'>₹" . number_format($lineTot, 2) . "</td>
                <td><span class='badge bg-light text-dark border px-2 py-1'>" . po_fmt_qty($item['received_qty']) . " {$lineUom}</span></td>
            </tr>";
        }
        $po['items_html'] = $itemsHtml;
        $po['total_taxable'] = $totalTaxable;
        $po['total_gst'] = $totalGst;
        $po['grand_total'] = $grandTotal;

        // Build Receipts / Invoice HTML Card
        $receiptsHtml = "";
        if (!empty($po['receipts'])) {
            $receiptsHtml .= "<div class='card bg-light border-0 rounded-3 p-3 mb-4 border-start border-success border-4 shadow-sm'>";
            $receiptsHtml .= "<div class='d-flex justify-content-between align-items-center mb-3'><h6 class='fw-bold text-success mb-0'><i class='fas fa-file-invoice me-2'></i>Vendor Invoice & Receipt Records</h6><span class='badge bg-success-subtle text-success border border-success-subtle px-3 py-1 rounded-pill fw-bold'><i class='fas fa-check-circle me-1'></i>Verified Invoice</span></div>";
            $receiptsHtml .= "<div class='row g-3'>";
            foreach ($po['receipts'] as $rec) {
                $invNo = !empty($rec['invoice_no']) ? $rec['invoice_no'] : 'N/A';
                $invDate = !empty($rec['invoice_date']) ? $rec['invoice_date'] : 'N/A';
                $recDate = !empty($rec['received_date']) ? $rec['received_date'] : 'N/A';
                $locName = !empty($rec['location_name']) ? $rec['location_name'] : 'N/A';
                $recAmt = "₹" . number_format($rec['total_amount'], 2);

                $receiptsHtml .= "<div class='col-md-6 col-lg-4'>
                    <div class='p-3 bg-white border rounded-3 shadow-sm h-100 d-flex flex-column justify-content-between'>
                        <div>
                            <div class='d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom'>
                                <span class='font-monospace fw-bold text-dark fs-6'><i class='fas fa-receipt me-1 text-primary'></i>Bill #: {$invNo}</span>
                                <button type='button' class='btn btn-xs btn-outline-primary fw-bold rounded-2 px-2 py-0' style='font-size:0.75rem;' onclick='previewInvoice({$rec['receipt_id']})' title='Preview Invoice Document'><i class='fas fa-eye me-1'></i>Preview</button>
                            </div>
                            <div class='super-small text-muted mb-1'><i class='far fa-calendar-alt me-1 text-info'></i>Invoice Date: <strong>{$invDate}</strong></div>
                            <div class='super-small text-muted mb-1'><i class='fas fa-truck-loading me-1 text-warning'></i>Received Date: <strong>{$recDate}</strong></div>
                            <div class='super-small text-muted mb-1'><i class='fas fa-warehouse me-1 text-secondary'></i>Location: <strong>{$locName}</strong></div>
                        </div>
                        <div class='fw-bold text-success mt-2 pt-2 border-top text-end fs-6'>Total: {$recAmt}</div>
                    </div>
                </div>";
            }
            $receiptsHtml .= "</div></div>";
        }
        $po['receipts_html'] = $receiptsHtml;

        echo json_encode(['status' => 'success', 'data' => $po]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'PO not found']);
    }
    exit;
}


if ($action == 'get_receipt_details') {
    $receiptId = intval($_POST['receipt_id']);
    
    // Fetch receipt header
    $recRes = $krfconn->query("SELECT r.*, po.po_number, po.po_date, po.vendor_id
                               FROM inventory_purchase_receipts r
                               LEFT JOIN inventory_purchase_orders po ON r.po_id = po.po_id
                               WHERE r.receipt_id = $receiptId");
    $rec = $recRes ? $recRes->fetch_assoc() : null;

    if ($rec) {
        $rec['VendorName'] = 'Supplier';
        if (!empty($rec['vendor_id'])) {
            if (isset($conn) && $conn) {
                $vId = $conn->real_escape_string($rec['vendor_id']);
                $vRes = $conn->query("SELECT paytoname FROM supplier_authorizedperson WHERE paytoid = '$vId' LIMIT 1");
                if ($vRes && $vRow = $vRes->fetch_assoc()) {
                    $rec['VendorName'] = $vRow['paytoname'];
                }
            }
            if (($rec['VendorName'] === 'Supplier' || empty($rec['VendorName'])) && isset($krfconn) && $krfconn) {
                $vId = $krfconn->real_escape_string($rec['vendor_id']);
                $vRes2 = $krfconn->query("SELECT VendorName FROM vendor_master WHERE VendorID = '$vId' LIMIT 1");
                if ($vRes2 && $vRow2 = $vRes2->fetch_assoc()) {
                    $rec['VendorName'] = $vRow2['VendorName'];
                }
            }
        }

        global $hrmconn;
        $locName = 'Main Location #' . $rec['location_id'];
        if (isset($hrmconn) && $hrmconn) {
            $lRes = $hrmconn->query("SELECT LocationName FROM hrm_AttendanceLocationMaster WHERE sno = {$rec['location_id']}");
            if ($lRes && $lRow = $lRes->fetch_assoc()) {
                $locName = $lRow['LocationName'];
            }
        }
        $rec['location_name'] = $locName;

        // Fetch receipt items
        $itemsRes = $krfconn->query("SELECT ri.*, 
                                     COALESCE(m_item.item_name, CONCAT('Item #', ri.item_id)) as item_name,
                                     COALESCE(m_item.sku, '') as sku,
                                     COALESCE(NULLIF(m_item.base_uom, ''), m_item.unit, 'Unit') as base_uom,
                                     COALESCE(NULLIF(u.unit, ''), NULLIF(m_item.purchase_uom, ''), m_item.base_uom, 'Unit') as alt_uom,
                                     COALESCE(m_item.cgst, 0) as m_cgst,
                                     COALESCE(m_item.sgst, 0) as m_sgst,
                                     COALESCE(m_item.igst, 0) as m_igst,
                                     COALESCE(m_item.tax_percent, 0) as m_tax_percent
                                     FROM inventory_purchase_receipt_items ri
                                     LEFT JOIN inventory_purchase_item_master m_item ON m_item.item_id = ri.item_id
                                     LEFT JOIN inventory_purchase_item_units u ON u.item_unit_id = ri.unit_id
                                     WHERE ri.receipt_id = $receiptId");
        $itemsHtml = "";
        $recTaxable = 0;
        $recGst = 0;
        $recTotal = 0;

        if ($itemsRes && $itemsRes->num_rows > 0) {
            while ($row = $itemsRes->fetch_assoc()) {
                // bill line unit (alternate unit when received in it) and what went into stock
                $isAlt = (($row['uom_mode'] ?? '') === 'PURCHASE');
                $uomText = htmlspecialchars($isAlt ? $row['alt_uom'] : $row['base_uom'], ENT_QUOTES);
                $stockNote = '';
                if ($isAlt && (float)$row['conversion_factor'] != 1.0 && $row['base_quantity'] !== null) {
                    $stockNote .= "<small class='text-muted d-block'>= " . po_fmt_qty($row['base_quantity']) . " " . htmlspecialchars($row['base_uom'], ENT_QUOTES) . " in stock</small>";
                }
                if (!empty($row['batch_no'])) {
                    $stockNote .= "<small class='text-muted d-block'>Batch: " . htmlspecialchars($row['batch_no'], ENT_QUOTES) . "</small>";
                }
                if (!empty($row['expiry_date'])) {
                    $stockNote .= "<small class='text-muted d-block'>Expiry: " . htmlspecialchars($row['expiry_date'], ENT_QUOTES) . "</small>";
                }
                $taxable = (float)($row['taxable_amount'] ?? ((float)$row['quantity'] * (float)$row['unit_price']));
                $gstP = (float)($row['gst_percent'] ?? 0);
                if ($gstP == 0) {
                    $mCgst = (float)($row['m_cgst'] ?? 0);
                    $mSgst = (float)($row['m_sgst'] ?? 0);
                    $mIgst = (float)($row['m_igst'] ?? 0);
                    $mTax = (float)($row['m_tax_percent'] ?? 0);
                    $gstP = ($mIgst > 0) ? $mIgst : (($mCgst + $mSgst > 0) ? ($mCgst + $mSgst) : $mTax);
                }
                $gstAmt = (float)($row['gst_amount'] ?? ($taxable * ($gstP / 100)));
                $lineTot = (float)($row['total_price'] ?? ($taxable + $gstAmt));

                $recTaxable += $taxable;
                $recGst += $gstAmt;
                $recTotal += $lineTot;

                $igstP = (float)($row['igst_percent'] ?? 0);
                $splitText = $gstP > 0
                    ? ($igstP > 0 ? "IGST " . po_fmt_qty($igstP) . "%" : "CGST " . po_fmt_qty($gstP / 2) . "% + SGST " . po_fmt_qty($gstP / 2) . "%")
                    : '';
                $gstBadge = ($gstP > 0)
                    ? "<span class='badge bg-warning-subtle text-dark border'>" . po_fmt_qty($gstP) . "% (₹" . number_format($gstAmt, 2) . ")</span><small class='text-muted d-block'>{$splitText}</small>"
                    : "<span class='badge bg-light text-muted border'>0%</span>";

                $skuHtml = !empty($row['sku']) ? " <small class='text-muted'>(" . htmlspecialchars($row['sku']) . ")</small>" : "";

                $itemsHtml .= "<tr>
                    <td><span class='fw-bold text-dark'>" . htmlspecialchars($row['item_name']) . "</span>{$skuHtml}</td>
                    <td>" . po_fmt_qty($row['quantity']) . " <small class='text-muted'>{$uomText}</small>{$stockNote}</td>
                    <td>₹" . number_format($row['unit_price'], 2) . "</td>
                    <td>₹" . number_format($taxable, 2) . "</td>
                    <td>{$gstBadge}</td>
                    <td class='fw-bold text-primary'>₹" . number_format($lineTot, 2) . "</td>
                </tr>";
            }
        }
        $rec['items_html'] = $itemsHtml;
        $rec['taxable_total'] = $recTaxable;
        $rec['gst_total'] = $recGst;
        $rec['total_amount'] = $recTotal > 0 ? $recTotal : (float)($rec['total_amount'] ?? 0);
        echo json_encode(['status' => 'success', 'data' => $rec]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Receipt details not found']);
    }
    exit;
}

if ($action == 'receive_po') {
    $data = [
        'po_id' => $_POST['po_id'] ?? 0,
        'location_id' => $_POST['location_id'] ?? 0,
        'invoice_no' => $_POST['invoice_no'] ?? '',
        'invoice_date' => $_POST['invoice_date'] ?? '',
        'received_date' => $_POST['received_date'] ?? '',
        'mark_complete' => !empty($_POST['mark_complete']) && $_POST['mark_complete'] !== '0',
        'items' => json_decode($_POST['items'] ?? '[]', true)
    ];

    include_once "po_functions_v2.php";
    echo json_encode(finalizePurchaseReceipt($krfconn, $data));
    exit;
}

// "Mark complete": no more goods will come for a part-received order
if ($action == 'complete_po') {
    include_once "po_functions_v2.php";
    echo json_encode(completePurchaseOrder($krfconn, (int)($_POST['po_id'] ?? 0)));
    exit;
}

// Stock used / issued at a location (stock OUT)
if ($action == 'record_stock_use') {
    include_once "po_functions_v2.php";
    echo json_encode(recordStockUse(
        $krfconn,
        (int)($_POST['item_id'] ?? 0),
        (int)($_POST['location_id'] ?? 0),
        (float)($_POST['qty'] ?? 0),
        $_POST['note'] ?? ''
    ));
    exit;
}

if ($action == 'list_inventory') {
    $locId = $_POST['location_id'] ?? null;
    $itemId = $_POST['item_id'] ?? null;
    $dateFrom = $_POST['date_from'] ?? null;
    $dateTo = $_POST['date_to'] ?? null;
    $isRealtime = !empty($_POST['is_realtime']);
    $rows = "";
    // reorder level (item master "Reorder level"): total stock of the item across all locations below it
    $lowCount = 0;
    $lowSeen = [];
    $lowBadge = function (array $row) use (&$lowCount, &$lowSeen) {
        $min = (float)($row['reorder_level'] ?? 0);
        $total = (float)($row['item_total_stock'] ?? 0);
        if ($min <= 0 || $total >= $min) {
            return ['', 0];
        }
        if (!isset($lowSeen[$row['item_id']])) {
            $lowSeen[$row['item_id']] = true;
            $lowCount++;
        }
        $u = htmlspecialchars((string)($row['base_uom'] ?? ''), ENT_QUOTES);
        return ["<span class='badge bg-danger-subtle text-danger border border-danger-subtle mt-1'><i class='fas fa-exclamation-triangle me-1'></i>Below reorder level: " . po_fmt_qty($total) . " of " . po_fmt_qty($min) . " $u</span>", 1];
    };

    // If v2
    include_once "po_functions_v2.php";

    $isAllLocations = ($locId === null || $locId === '');

    if ($isAllLocations && function_exists('getInventoryAggregatedByItem')) {
        // Aggregate stock item-wise across all locations
        $data = getInventoryAggregatedByItem($krfconn, $itemId, $dateFrom, $dateTo);
        foreach ($data as $row) {
            $stockQty = (float)$row['stock_quantity'];
            $totalPurchase = (float)($row['total_purchase'] ?? 0);
            $totalUsed = (float)($row['total_used'] ?? 0);
            $balanceQty = (float)($row['balance_quantity'] ?? ($totalPurchase - $totalUsed));
            $locCount = (int)($row['location_count'] ?? 1);
            $seedNameEsc = htmlspecialchars($row['SeedName'], ENT_QUOTES);
            $skuEsc = htmlspecialchars($row['sku'], ENT_QUOTES);
            $seedId = (int)$row['item_id']; // item master id (the screens call it seed_id)

            [$low, $isLow] = $lowBadge($row);
            $locBadge = "<span class='badge-all-locs'><i class='fas fa-layer-group me-1.5 text-primary'></i> All Locations ({$locCount})</span>";

            $rows .= "<tr data-low='{$isLow}'>
                <td style='width: 140px;'><span class='stock-sku'>{$row['sku']}</span></td>
                <td><div class='stock-item-name'>{$row['SeedName']}</div>{$low}</td>
                <td>{$locBadge}</td>
                <td class='text-end'><span class='stock-num'>" . number_format($totalPurchase, 2) . "</span></td>
                <td class='text-end'><span class='stock-num text-muted'>" . number_format($totalUsed, 2) . "</span></td>
                <td class='text-end'><span class='stock-num stock-num-primary'>" . number_format($stockQty, 2) . "</span></td>
                <td class='text-end'><span class='stock-num stock-num-success'>" . number_format($balanceQty, 2) . "</span></td>
                <td class='text-center'>
                    <button type='button' class='btn-view-details' onclick=\"viewItemLocationBreakdown({$seedId}, '{$seedNameEsc}', '{$skuEsc}')\" title='View Location-wise Stock Details'>
                        <i class='fas fa-eye'></i> View Details
                    </button>
                </td>
            </tr>";
        }
        // items with a reorder level that have no stock at any location are low too
        $noStockSql = "SELECT im.item_id, im.item_name, im.sku, im.base_uom, im.min_stock FROM inventory_purchase_item_master im
                       WHERE im.status = 'Active' AND im.min_stock > 0
                         AND NOT EXISTS (SELECT 1 FROM inventory_stock_location s WHERE s.item_id = im.item_id AND s.quantity > 0)"
                     . (($itemId !== null && $itemId !== '' && $itemId !== 'all') ? " AND im.item_id = " . (int)$itemId : '') . " ORDER BY im.item_name";
        $nsRes = $krfconn->query($noStockSql);
        while ($nsRes && ($ns = $nsRes->fetch_assoc())) {
            if (isset($lowSeen[$ns['item_id']])) {
                continue;
            }
            [$low] = $lowBadge(['item_id' => $ns['item_id'], 'reorder_level' => $ns['min_stock'], 'item_total_stock' => 0, 'base_uom' => $ns['base_uom']]);
            $nm = htmlspecialchars($ns['item_name'], ENT_QUOTES);
            $sk = htmlspecialchars((string)$ns['sku'], ENT_QUOTES);
            $rows .= "<tr data-low='1'>
                <td style='width: 140px;'><span class='stock-sku'>{$sk}</span></td>
                <td><div class='stock-item-name'>{$nm}</div>{$low}</td>
                <td><span class='text-muted small'>No stock at any location</span></td>
                <td class='text-end'><span class='stock-num'>0.00</span></td>
                <td class='text-end'><span class='stock-num text-muted'>0.00</span></td>
                <td class='text-end'><span class='stock-num stock-num-primary'>0.00</span></td>
                <td class='text-end'><span class='stock-num stock-num-success'>0.00</span></td>
                <td class='text-center'>-</td>
            </tr>";
        }
    } else if (function_exists('getInventoryWithLocation')) {
        // Filter by specific location
        $data = getInventoryWithLocation($krfconn, $locId, $itemId, $dateFrom, $dateTo);
        foreach ($data as $row) {
            $stockQty = (float)$row['stock_quantity'];
            $lastUpdated = !empty($row['last_updated']) ? date('Y-m-d H:i', strtotime($row['last_updated'])) : '-';
            $seedNameEsc = htmlspecialchars($row['SeedName'], ENT_QUOTES);
            $skuEsc = htmlspecialchars($row['sku'], ENT_QUOTES);
            $seedId = (int)$row['item_id']; // item master id (the screens call it seed_id)
            $locationId = (int)$row['location_id'];

            if ($isRealtime) {
                $totalPurchase = (float)($row['total_purchase'] ?? 0);
                $totalUsed = (float)($row['total_used'] ?? 0);
                [$low, $isLow] = $lowBadge($row);
                $balanceQty = (float)($row['balance_quantity'] ?? ($totalPurchase - $totalUsed));

                $rows .= "<tr data-low='{$isLow}'>
                    <td style='width: 140px;'><span class='stock-sku'>{$row['sku']}</span></td>
                    <td><div class='stock-item-name'>{$row['SeedName']}</div>{$low}</td>
                    <td><span class='badge-single-loc'><i class='fas fa-map-marker-alt me-1.5 text-success'></i> {$row['location_name']}</span></td>
                    <td class='text-end'><span class='stock-num'>" . number_format($totalPurchase, 2) . "</span></td>
                    <td class='text-end'><span class='stock-num text-muted'>" . number_format($totalUsed, 2) . "</span></td>
                    <td class='text-end'><span class='stock-num stock-num-primary'>" . number_format($stockQty, 2) . "</span></td>
                    <td class='text-end'><span class='stock-num stock-num-success'>" . number_format($balanceQty, 2) . "</span></td>
                    <td class='text-center'>
                        <button type='button' class='btn-view-details' onclick=\"viewItemLocationBreakdown({$seedId}, '{$seedNameEsc}', '{$skuEsc}', {$locationId})\" title='View Stock & Transaction Details'>
                            <i class='fas fa-eye'></i> View Details
                        </button>
                    </td>
                </tr>";
            } else {
                $rows .= "<tr>
                    <td style='width: 140px;'><span class='stock-sku'>{$row['sku']}</span></td>
                    <td><div class='stock-item-name'>{$row['SeedName']}</div></td>
                    <td><span class='badge-single-loc'><i class='fas fa-map-marker-alt me-1.5 text-success'></i> {$row['location_name']}</span></td>
                    <td class='text-end'><span class='stock-num stock-num-primary'>" . number_format($stockQty, 2) . "</span></td>
                    <td><small class='text-muted font-monospace'>{$lastUpdated}</small></td>
                    <td class='text-center'>
                        <button type='button' class='btn-view-details' onclick=\"viewItemLocationBreakdown({$seedId}, '{$seedNameEsc}', '{$skuEsc}', {$locationId})\">
                            <i class='fas fa-eye'></i> View Details
                        </button>
                    </td>
                </tr>";
            }
        }
    } else {
        $cols = $isRealtime ? 8 : 6;
        $rows = "<tr><td colspan='{$cols}' class='text-center py-4 text-muted'>Function 'getInventoryWithLocation' not found.</td></tr>";
    }

    if (empty($rows)) {
        $cols = $isRealtime ? 8 : 6;
        $rows = "<tr><td colspan='{$cols}' class='text-center py-4 text-muted'>No stock found for selected criteria.</td></tr>";
    }

    echo json_encode(['rows' => $rows, 'low_count' => $lowCount]);
    exit;
}

if ($action == 'get_item_location_breakdown') {
    include_once "po_functions_v2.php";
    // item master id; older screens send it as seed_id
    $seedId = (int)($_POST['item_id'] ?? ($_POST['seed_id'] ?? 0));
    $dateFrom = $_POST['date_from'] ?? null;
    $dateTo = $_POST['date_to'] ?? null;

    if ($seedId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Item ID.']);
        exit;
    }

    $result = getItemLocationBreakdown($krfconn, $seedId, $dateFrom, $dateTo);
    echo json_encode($result);
    exit;
}


if ($action == 'list_cats') {
    // every category with its type (SEED = seed packs linked to Seed Master, ITEM = plain items)
    $res = $krfconn->query("SELECT CategoryID, CategoryName, category_type FROM plant_category_master WHERE (LOWER(Status)='active' OR Status IS NULL OR Status='') AND CategoryID != '' AND CategoryID IS NOT NULL ORDER BY CategoryName ASC");
    $options = "<option value='' data-type=''>Select Category</option>";
    $types = [];
    while ($res && ($row = $res->fetch_assoc())) {
        $type = strtoupper((string)$row['category_type']) === 'SEED' ? 'SEED' : 'ITEM';
        $types[$row['CategoryID']] = $type;
        $label = htmlspecialchars($row['CategoryName'], ENT_QUOTES) . ($type === 'SEED' ? ' (Seed)' : '');
        $options .= "<option value='" . htmlspecialchars($row['CategoryID'], ENT_QUOTES) . "' data-type='$type'>$label</option>";
    }
    echo json_encode(['options' => $options, 'types' => $types]);
    exit;
}

if ($action == 'list_subcats') {
    $catId = trim($_POST['cat_id'] ?? '');
    $options = "<option value=''>Select SubCategory</option>";
    if (!empty($catId)) {
        $stmt = $krfconn->prepare("SELECT SubCategoryID, SubCategoryName FROM plant_subcategory_master WHERE CategoryID = ? AND (LOWER(Status) = 'active' OR Status IS NULL OR Status = '') ORDER BY SubCategoryName ASC");
        $stmt->bind_param("s", $catId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $options .= "<option value='" . (int)$row['SubCategoryID'] . "'>" . htmlspecialchars($row['SubCategoryName'], ENT_QUOTES) . "</option>";
        }
    }
    echo json_encode(['options' => $options]);
    exit;
}

if ($action == 'list_locations') {
    $options = "<option value=''>Select Location</option>";
    $connToUse = isset($hrmconn) ? $hrmconn : (isset($krfconn) ? $krfconn : null);
    
    if ($connToUse) {
        $sql = "SELECT sno, LocationId, LocationName FROM hrm_AttendanceLocationMaster ORDER BY LocationName";
        $res = $connToUse->query($sql);
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $options .= "<option value='{$row['sno']}'>{$row['LocationName']}</option>";
            }
        }
    }

    echo json_encode(['options' => $options]);
    exit;
}

if ($action == 'save_quick_cat') {
    $name = trim(preg_replace('/\s+/', ' ', $_POST['name'] ?? ''));
    $type = strtoupper(trim($_POST['category_type'] ?? ''));
    if ($name === '') {
        echo json_encode(['status' => 'error', 'message' => 'Category name is required.']);
        exit;
    }
    if (!in_array($type, ['SEED', 'ITEM'], true)) {
        echo json_encode(['status' => 'error', 'message' => 'Choose the category type: Seed or Item.']);
        exit;
    }

    // Check if category already exists
    $chk = $krfconn->prepare("SELECT CategoryID, CategoryName, category_type FROM plant_category_master WHERE LOWER(CategoryName) = LOWER(?)");
    $chk->bind_param("s", $name);
    $chk->execute();
    $chkRes = $chk->get_result();
    if ($chkRes->num_rows > 0) {
        $existing = $chkRes->fetch_assoc();
        $exType = strtoupper((string)$existing['category_type']) === 'SEED' ? 'SEED' : 'ITEM';
        if ($exType !== $type) {
            echo json_encode(['status' => 'error', 'message' => "Category \"{$existing['CategoryName']}\" already exists as " . ($exType === 'SEED' ? 'a Seed' : 'an Item') . " category."]);
            exit;
        }
        echo json_encode(['status' => 'success', 'new_id' => $existing['CategoryID'], 'message' => 'Category already exists']);
        exit;
    }

    // Generate a CategoryID that is not taken yet (3 letters + 2 digits, then 3 digits)
    $clean = preg_replace('/[^A-Za-z0-9]/', '', $name);
    $prefix = strtoupper(substr($clean, 0, 3));
    if (strlen($prefix) < 3) $prefix = str_pad($prefix, 3, 'C');
    $catId = '';
    $idChk = $krfconn->prepare("SELECT 1 FROM plant_category_master WHERE CategoryID = ? LIMIT 1");
    for ($try = 0; $try < 200 && $catId === ''; $try++) {
        $cand = $prefix . ($try < 90 ? sprintf("%02d", rand(10, 99)) : sprintf("%03d", rand(100, 999)));
        $idChk->bind_param("s", $cand);
        $idChk->execute();
        if (!$idChk->get_result()->fetch_row()) {
            $catId = $cand;
        }
    }
    if ($catId === '') {
        echo json_encode(['status' => 'error', 'message' => 'Could not make a free category code. Try another name.']);
        exit;
    }
    $sku = $prefix . "01";
    $projectId = isset($_SESSION['projectid']) ? $_SESSION['projectid'] : (isset($_COOKIE['projectid']) ? $_COOKIE['projectid'] : 17);
    $createdBy = (string)($_SESSION['loginid'] ?? po_user());

    $stmt = $krfconn->prepare("INSERT INTO plant_category_master (CategoryID, sku, CategoryName, category_type, ProjectId, Status, CreatedAt, CreatedBy) VALUES (?, ?, ?, ?, ?, 'Active', NOW(), ?)");
    $stmt->bind_param("ssssss", $catId, $sku, $name, $type, $projectId, $createdBy);
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'new_id' => $catId, 'category_type' => $type]);
    } else {
        echo json_encode(['status' => 'error', 'message' => $stmt->error]);
    }
    exit;
}

if ($action == 'set_cat_type') {
    // change a category between Seed and Item, only when everything in it fits the new type
    $catId = trim($_POST['category_id'] ?? '');
    $type = strtoupper(trim($_POST['category_type'] ?? ''));
    if ($catId === '' || !in_array($type, ['SEED', 'ITEM'], true)) {
        echo json_encode(['status' => 'error', 'message' => 'Choose the category and the type.']);
        exit;
    }
    $cur = po_cat_type($krfconn, $catId);
    if ($cur === '') {
        echo json_encode(['status' => 'error', 'message' => 'Category not found.']);
        exit;
    }
    if ($cur === $type) {
        echo json_encode(['status' => 'success', 'message' => 'No change.', 'category_type' => $type]);
        exit;
    }
    $catEsc = $krfconn->real_escape_string($catId);
    if ($type === 'ITEM') {
        $n = $krfconn->query("SELECT
                (SELECT COUNT(*) FROM seed_master WHERE CategoryID = '$catEsc') AS seeds,
                (SELECT COUNT(*) FROM inventory_purchase_item_master WHERE category_id = '$catEsc'
                   AND COALESCE(seed_id, '') REGEXP '^[1-9][0-9]*$') AS packs")->fetch_assoc();
        if ((int)$n['seeds'] > 0 || (int)$n['packs'] > 0) {
            echo json_encode(['status' => 'error', 'message' => "This category has {$n['seeds']} seed(s) in Seed Master and {$n['packs']} seed pack(s), so it stays a Seed category. Move them to another Seed category first."]);
            exit;
        }
    } else {
        $n = $krfconn->query("SELECT COUNT(*) AS items FROM inventory_purchase_item_master WHERE category_id = '$catEsc'
                                AND NOT (COALESCE(seed_id, '') REGEXP '^[1-9][0-9]*$')")->fetch_assoc();
        if ((int)$n['items'] > 0) {
            echo json_encode(['status' => 'error', 'message' => "This category has {$n['items']} item(s) that are not seed packs, so it stays an Item category. Move them to another Item category first."]);
            exit;
        }
    }
    $stmt = $krfconn->prepare("UPDATE plant_category_master SET category_type = ?, UpdateAt = NOW() WHERE CategoryID = ?");
    $stmt->bind_param("ss", $type, $catId);
    $stmt->execute();
    echo json_encode(['status' => 'success', 'message' => 'Category is now ' . ($type === 'SEED' ? 'a Seed' : 'an Item') . ' category.', 'category_type' => $type]);
    exit;
}

if ($action == 'list_seeds') {
    // seeds of a category + crop for the item form's seed picker
    $catId = trim($_POST['category_id'] ?? '');
    $subId = (int)($_POST['subcategory_id'] ?? 0);
    $seeds = [];
    if ($catId !== '' && $subId > 0) {
        $subStr = (string)$subId;
        $stmt = $krfconn->prepare("SELECT s.SeedID, s.SeedName, s.VarietyofSeed, s.TypeOfSeed, s.BrandName, s.CompanyName, s.Status,
                                          s.WeightPerPacket, s.CountPerPackate, s.growingdays, s.sku,
                                          (SELECT COUNT(*) FROM inventory_purchase_item_master i WHERE i.seed_id = CONCAT('', s.SeedID)) AS packs
                                   FROM seed_master s
                                   WHERE s.CategoryID = ? AND s.SubCategoryID = ?
                                   ORDER BY (s.Status = 'Inactive'), s.SeedName");
        $stmt->bind_param("ss", $catId, $subStr);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $seeds[] = $row;
        }
    }
    echo json_encode(['status' => 'success', 'seeds' => $seeds]);
    exit;
}

if ($action == 'get_seed') {
    $seedId = (int)($_POST['seed_id'] ?? 0);
    $seed = po_seed_row($krfconn, $seedId);
    if (!$seed) {
        echo json_encode(['status' => 'error', 'message' => 'Seed not found.']);
        exit;
    }
    $crop = po_subcat_name($krfconn, (int)$seed['SubCategoryID'], (string)$seed['CategoryID']);
    $vendor = '';
    if (trim((string)$seed['VendorID']) !== '') {
        $st = $krfconn->prepare("SELECT VendorName FROM vendor_master WHERE VendorID = ? LIMIT 1");
        $st->bind_param("s", $seed['VendorID']);
        $st->execute();
        $v = $st->get_result()->fetch_assoc();
        $vendor = $v ? (string)$v['VendorName'] : '';
    }
    echo json_encode(['status' => 'success', 'seed' => [
        'SeedID' => (int)$seed['SeedID'], 'SeedName' => $seed['SeedName'], 'sku' => $seed['sku'],
        'CategoryID' => $seed['CategoryID'], 'SubCategoryID' => (int)$seed['SubCategoryID'], 'crop' => (string)$crop,
        'VarietyofSeed' => $seed['VarietyofSeed'], 'TypeOfSeed' => $seed['TypeOfSeed'], 'BrandName' => $seed['BrandName'],
        'CompanyName' => $seed['CompanyName'], 'vendor' => $vendor, 'growingdays' => (int)$seed['growingdays'],
        'WeightPerPacket' => $seed['WeightPerPacket'], 'CountPerPackate' => $seed['CountPerPackate'], 'Status' => $seed['Status'],
    ], 'packs' => po_seed_packs($krfconn, $seedId)]);
    exit;
}

if ($action == 'list_seed_vendors') {
    // vendors of the Seed Master (karjeefarm.vendor_master)
    $res = $krfconn->query("SELECT VendorID, VendorName FROM vendor_master
                            WHERE (Status IS NULL OR Status = '' OR LOWER(Status) = 'active') ORDER BY VendorName");
    $options = "<option value=''>No vendor</option>";
    while ($res && ($row = $res->fetch_assoc())) {
        $options .= "<option value='" . htmlspecialchars($row['VendorID'], ENT_QUOTES) . "'>" . htmlspecialchars($row['VendorName'], ENT_QUOTES) . "</option>";
    }
    echo json_encode(['options' => $options]);
    exit;
}

if ($action == 'save_quick_subcat') {
    $name = trim($_POST['name'] ?? '');
    $catId = trim($_POST['category_id'] ?? '');

    if (empty($name) || empty($catId)) {
        echo json_encode(['status' => 'error', 'message' => 'Subcategory name and parent category are required.']);
        exit;
    }

    // Check if subcategory already exists for this category
    $chk = $krfconn->prepare("SELECT SubCategoryID FROM plant_subcategory_master WHERE LOWER(SubCategoryName) = LOWER(?) AND CategoryID = ?");
    $chk->bind_param("ss", $name, $catId);
    $chk->execute();
    $chkRes = $chk->get_result();
    if ($chkRes->num_rows > 0) {
        $existing = $chkRes->fetch_assoc();
        echo json_encode(['status' => 'success', 'new_id' => $existing['SubCategoryID'], 'message' => 'Subcategory already exists']);
        exit;
    }

    // Generate SKU
    $clean = preg_replace('/[^A-Za-z0-9]/', '', $name);
    $prefix = strtoupper(substr($clean, 0, 3));
    if (strlen($prefix) < 3) $prefix = str_pad($prefix, 3, 'X');
    $sku = $prefix . sprintf("%02d", rand(1, 99));
    $projectId = isset($_SESSION['projectid']) ? $_SESSION['projectid'] : (isset($_COOKIE['projectid']) ? $_COOKIE['projectid'] : 17);
    $user = isset($_SESSION['username']) ? $_SESSION['username'] : (isset($_SESSION['loginname']) ? $_SESSION['loginname'] : 'SYSTEM');

    $stmt = $krfconn->prepare("INSERT INTO plant_subcategory_master (sku, SubCategoryName, CategoryID, ProjectId, Status, CreatedAt, CreatedBy) VALUES (?, ?, ?, ?, 'Active', NOW(), ?)");
    $stmt->bind_param("sssss", $sku, $name, $catId, $projectId, $user);
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'new_id' => $stmt->insert_id]);
    } else {
        echo json_encode(['status' => 'error', 'message' => $stmt->error]);
    }
    exit;
}

if ($action == 'list_item_master') {
    if (ob_get_length()) ob_clean();
    try {
        $search = isset($_POST['search']) ? trim($krfconn->real_escape_string($_POST['search'])) : '';
        $catId = isset($_POST['category_id']) ? trim($krfconn->real_escape_string($_POST['category_id'])) : '';
        $status = isset($_POST['status']) ? trim($krfconn->real_escape_string($_POST['status'])) : '';
        $check = $_POST['check'] ?? '';

        $where = [];
        if ($search !== '') {
            $where[] = "(i.item_name LIKE '%$search%' OR i.sku LIKE '%$search%' OR i.hsn_code LIKE '%$search%')";
        }
        if ($catId !== '') {
            $where[] = "i.category_id = '$catId'";
        }
        if ($status !== '') {
            $where[] = "i.status = '$status'";
        }
        if ($check === 'conversion') {
            // an alternate unit was chosen but "1 Box = ? Nos" is still 1
            $where[] = "COALESCE(i.purchase_uom, '') <> '' AND i.purchase_uom <> i.base_uom AND COALESCE(i.conversion_factor, 1) = 1";
        } elseif ($check === 'gst') {
            $where[] = "(i.gst_taxability IS NULL OR i.gst_taxability = '')";
        } elseif ($check === 'seed') {
            // item in a Seed category that is not linked to a seed yet
            $where[] = "c.category_type = 'SEED' AND NOT (COALESCE(i.seed_id, '') REGEXP '^[1-9][0-9]*$')";
        }
        $whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

        $res = $krfconn->query("SELECT i.*, c.CategoryName, c.category_type, s.SeedName AS seed_name, s.Status AS seed_status
                                FROM inventory_purchase_item_master i
                                LEFT JOIN plant_category_master c ON i.category_id = c.CategoryID
                                LEFT JOIN seed_master s ON i.seed_id = CONCAT('', s.SeedID)
                                $whereSql
                                ORDER BY i.item_name ASC");

        $totalStats = $krfconn->query("SELECT COUNT(*) AS total, SUM(im.status = 'Active') AS active,
                                              SUM(COALESCE(im.purchase_uom, '') <> '' AND im.purchase_uom <> im.base_uom AND COALESCE(im.conversion_factor, 1) = 1) AS conv_missing,
                                              SUM(im.gst_taxability IS NULL OR im.gst_taxability = '') AS gst_missing,
                                              SUM(c2.category_type = 'SEED' AND NOT (COALESCE(im.seed_id, '') REGEXP '^[1-9][0-9]*$')) AS seed_missing
                                       FROM inventory_purchase_item_master im
                                       LEFT JOIN plant_category_master c2 ON c2.CategoryID = im.category_id")->fetch_assoc();
        $catStats = $krfconn->query("SELECT COUNT(DISTINCT category_id) AS total_cats FROM inventory_purchase_item_master WHERE category_id <> '' AND category_id IS NOT NULL")->fetch_assoc();

        $rows = "";
        $shown = 0;
        while ($res && ($row = $res->fetch_assoc())) {
            $shown++;
            $itemId = (int)$row['item_id'];
            $h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES); };
            $isActive = strtolower((string)$row['status']) === 'active';
            $statusBadge = $isActive
                ? "<span class='badge-status active'><i class='fas fa-check-circle me-1'></i>Active</span>"
                : "<span class='badge-status inactive'><i class='fas fa-times-circle me-1'></i>Inactive</span>";
            $photoHtml = !empty($row['photo_path'])
                ? "<img src='../" . $h($row['photo_path']) . "' class='item-photo-thumb shadow-sm' alt='Item Photo'>"
                : "<div class='item-photo-placeholder'><i class='fas fa-box-open text-muted fs-6'></i></div>";
            $catHtml = !empty($row['CategoryName'])
                ? "<span class='category-pill'><i class='fas fa-tag me-1 text-primary opacity-75'></i>" . $h($row['CategoryName']) . "</span>"
                : "<span class='text-muted small'>Uncategorized</span>";
            // seed pack: which seed, main pack; Seed category item without a seed is flagged
            $seedHtml = '';
            if (strtoupper((string)$row['category_type']) === 'SEED') {
                if (!empty($row['seed_name'])) {
                    $seedHtml = "<div class='super-small mt-1'><i class='fas fa-seedling text-success me-1'></i>Seed: " . $h($row['seed_name'])
                        . ((int)$row['is_main_pack'] === 1 ? " <span class='badge bg-success-subtle text-success border border-success-subtle' title='Demand orders buy this pack'>Main pack</span>" : '')
                        . (strcasecmp((string)$row['seed_status'], 'Inactive') === 0 ? " <span class='badge bg-secondary'>Seed inactive</span>" : '')
                        . "</div>";
                } else {
                    $seedHtml = "<div class='mt-1'><span class='badge bg-danger-subtle text-danger border border-danger-subtle' title='Edit the item and choose its seed (or make a new seed)'>Seed not linked</span></div>";
                }
            }
            $codeHtml = !empty($row['sku']) ? "<span class='text-muted super-small me-2'>Code: " . $h($row['sku']) . "</span>" : "";
            $hsnHtml = !empty($row['hsn_code']) ? "<span class='text-muted super-small'>HSN: " . $h($row['hsn_code']) . "</span>" : "";

            // units: base + alternate ("1 Box = 10 Nos")
            $u = po_item_units($row);
            $base = $u['base'] !== '' ? $u['base'] : '?';
            $unitHtml = "<span class='unit-pill'>" . $h($base) . "</span>";
            if ($u['alt'] !== '') {
                $unitHtml .= " <span class='badge bg-light text-dark border'>1 " . $h($u['alt']) . " = " . (float)$u['factor'] . " " . $h($base) . "</span>";
            } elseif ($u['conversion_missing']) {
                $unitHtml .= " <span class='badge bg-danger-subtle text-danger border border-danger-subtle' title='Edit the item and fill in the conversion'>Set: 1 " . $h($row['purchase_uom']) . " = ? " . $h($base) . "</span>";
            }
            if (trim((string)$row['unit_size']) !== '') {
                $unitHtml .= "<div class='super-small text-muted mt-1'>Pack: " . $h($row['unit_size']) . "</div>";
            }
            // GST
            $tax = (string)($row['gst_taxability'] ?? '');
            if ($tax === 'Taxable') {
                $gstHtml = "<span class='badge bg-light text-dark border'>GST " . (float)$row['tax_percent'] . "%</span>";
            } elseif ($tax !== '') {
                $gstHtml = "<span class='badge bg-light text-dark border'>" . $h($tax) . "</span>";
            } else {
                $gstHtml = "<span class='badge bg-warning-subtle text-dark border border-warning-subtle' title='Edit the item and choose Taxable, Exempt or Nil Rated'>GST not set</span>";
            }
            $rate = (float)$row['purchase_price'];
            $rateHtml = $rate > 0 ? "<span class='price-tag'>&#8377;" . number_format($rate, 2) . "</span><div class='super-small text-muted'>per " . $h($base) . "</div>" : "<span class='text-muted small'>-</span>";
            if ((float)$row['mrp'] > 0) {
                $rateHtml .= "<div class='super-small text-muted'>MRP &#8377;" . number_format((float)$row['mrp'], 2) . "</div>";
            }

            $safeItemName = $h($row['item_name']);
            $statusActionBtn = $isActive
                ? "<button class='btn btn-sm btn-action-deactivate' onclick='toggleItemStatus({$itemId}, \"Inactive\")' title='Deactivate Item'><i class='fas fa-ban me-1'></i>Deactivate</button>"
                : "<button class='btn btn-sm btn-action-activate' onclick='toggleItemStatus({$itemId}, \"Active\")' title='Activate Item'><i class='fas fa-check me-1'></i>Activate</button>";
            $deleteBtn = "<button class='btn btn-sm btn-action-delete' onclick='deleteItemMaster({$itemId}, \"{$safeItemName}\")' title='Delete Item Permanently'><i class='fas fa-trash me-1'></i>Delete</button>";

            $rows .= "<tr data-sku='" . $h($row['sku']) . "'>
                <td class='text-center'>{$photoHtml}</td>
                <td>
                    <div class='d-flex align-items-center gap-2 flex-wrap'>
                        <div class='fw-bold text-dark item-name-title'>{$safeItemName}</div>
                        {$catHtml}
                    </div>
                    <div class='mt-1'>{$codeHtml}{$hsnHtml}</div>
                    {$seedHtml}
                </td>
                <td>{$unitHtml}<div class='mt-1'>{$gstHtml}</div></td>
                <td>{$rateHtml}</td>
                <td>{$statusBadge}</td>
                <td class='text-center' style='white-space: nowrap; min-width: 215px;'>
                    <div class='d-inline-flex align-items-center gap-1 justify-content-center flex-nowrap'>
                        <button class='btn btn-sm btn-action-edit' onclick='editItem({$itemId})' title='Edit Item Details'><i class='fas fa-pen me-1'></i>Edit</button>
                        {$statusActionBtn}
                        {$deleteBtn}
                    </div>
                </td>
            </tr>";
        }
        if ($shown === 0) {
            $rows = "<tr><td colspan='6' class='text-center py-4 text-muted'>No items found. Try another search or filter.</td></tr>";
        }

        echo json_encode([
            'rows' => $rows,
            'stats' => [
                'total' => (int)($totalStats['total'] ?? 0),
                'active' => (int)($totalStats['active'] ?? 0),
                'categories' => (int)($catStats['total_cats'] ?? 0),
                'conversion_missing' => (int)($totalStats['conv_missing'] ?? 0),
                'gst_missing' => (int)($totalStats['gst_missing'] ?? 0),
                'seed_missing' => (int)($totalStats['seed_missing'] ?? 0),
                'shown' => $shown
            ]
        ]);
    } catch (Throwable $e) {
        echo json_encode([
            'rows' => "<tr><td colspan='6' class='text-center text-danger py-4'>Error: " . htmlspecialchars($e->getMessage()) . "</td></tr>",
            'stats' => ['total' => 0, 'active' => 0, 'categories' => 0]
        ]);
    }
    exit;
}

if ($action == 'check_item_name') {
    if (ob_get_length()) ob_clean();
    $name = isset($_POST['name']) ? trim($krfconn->real_escape_string($_POST['name'])) : '';
    $currentId = isset($_POST['current_id']) ? (int)$_POST['current_id'] : 0;

    if (empty($name)) {
        echo json_encode(['status' => 'empty', 'is_exact' => false, 'count' => 0, 'matches' => []]);
        exit;
    }

    $idWhere = ($currentId > 0) ? " AND item_id != '$currentId'" : "";

    // 1. Exact match check (case-insensitive)
    $exactRes = @$krfconn->query("SELECT item_id, item_name, sku FROM inventory_purchase_item_master WHERE LOWER(item_name) = LOWER('$name') $idWhere LIMIT 1");
    $exactMatch = ($exactRes && $exactRes instanceof mysqli_result && $exactRes->num_rows > 0) ? $exactRes->fetch_assoc() : null;

    // 2. Similar / Partial matches check
    $similarRes = @$krfconn->query("SELECT item_id, item_name, sku FROM inventory_purchase_item_master WHERE item_name LIKE '%$name%' $idWhere ORDER BY item_name ASC LIMIT 5");
    $matches = [];
    if ($similarRes && $similarRes instanceof mysqli_result && $similarRes->num_rows > 0) {
        while ($row = $similarRes->fetch_assoc()) {
            $matches[] = [
                'id' => $row['item_id'],
                'name' => $row['item_name'],
                'sku' => $row['sku']
            ];
        }
    }

    echo json_encode([
        'status' => 'success',
        'is_exact' => ($exactMatch !== null),
        'exact_item' => $exactMatch,
        'count' => count($matches),
        'matches' => $matches
    ]);
    exit;
}

if ($action == 'get_item_details') {
    $id = (int)($_POST['item_id'] ?? 0);
    $res = $krfconn->query("SELECT * FROM inventory_purchase_item_master WHERE item_id = $id");
    if ($res && $row = $res->fetch_assoc()) {
        $u = po_item_units($row);
        $row['alt_uom'] = $u['alt'];                 // '' when there is no working alternate unit
        $row['alt_factor'] = $u['factor'];           // 1 alternate unit = alt_factor base units
        $row['conversion_missing'] = $u['conversion_missing'];
        $row['base_decimals'] = po_unit_decimals($krfconn, $u['base']);
        $row['alt_decimals'] = $u['alt'] !== '' ? po_unit_decimals($krfconn, $u['alt']) : null;
        $row['opening'] = po_item_opening($krfconn, $id);
        $row['units'] = [];                          // old pack rows are not used any more (one pack size = one item)
        // seed pack: category type, its seed and the seed's other packs
        $row['category_type'] = po_cat_type($krfconn, (string)$row['category_id']);
        $row['seed_id'] = po_seed_id_value($row['seed_id']);
        $row['seed_packs'] = $row['seed_id'] > 0 ? po_seed_packs($krfconn, $row['seed_id']) : [];
        echo json_encode(['status' => 'success', 'data' => $row]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Item not found']);
    }
    exit;
}

if ($action == 'save_purchase_item' || $action == 'save_item') {
    // shared Tally-style item form (partials/item_form_modal.php); rules in item_functions.php
    if (ob_get_length()) ob_clean();
    echo json_encode(po_save_item($krfconn, $_POST, $_FILES));
    exit;
}

if ($action == 'toggle_item_status') {
    if (ob_get_length()) ob_clean();
    $id = isset($_POST['item_id']) ? (int)$_POST['item_id'] : 0;
    $newStatus = (isset($_POST['status']) && in_array($_POST['status'], ['Active', 'Inactive'])) ? $_POST['status'] : 'Inactive';

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Item ID.']);
        exit;
    }
    // a pack of an Inactive seed stays Inactive (the seed is switched on in Seed Master)
    if ($newStatus === 'Active') {
        $sRow = $krfconn->query("SELECT s.SeedName, s.Status FROM inventory_purchase_item_master i
                                 JOIN seed_master s ON i.seed_id = CONCAT('', s.SeedID)
                                 WHERE i.item_id = $id LIMIT 1");
        $sRow = $sRow ? $sRow->fetch_assoc() : null;
        if ($sRow && strcasecmp((string)$sRow['Status'], 'Inactive') === 0) {
            echo json_encode(['status' => 'error', 'message' => "Seed \"{$sRow['SeedName']}\" is Inactive in Seed Master. Make the seed Active there first."]);
            exit;
        }
    }

    $stmt = $krfconn->prepare("UPDATE inventory_purchase_item_master SET status = ? WHERE item_id = ?");
    $stmt->bind_param("si", $newStatus, $id);
    if ($stmt->execute()) {
        echo json_encode(['status' => 'success', 'message' => "Item status updated to {$newStatus}."]);
    } else {
        echo json_encode(['status' => 'error', 'message' => $stmt->error]);
    }
    exit;
}

if ($action == 'delete_item_master') {
    if (ob_get_length()) ob_clean();
    $id = isset($_POST['item_id']) ? (int)$_POST['item_id'] : 0;

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Item ID.']);
        exit;
    }

    // Check if used in Purchase Orders or Receipts
    // Used anywhere? (orders, receipts, stock, transfers, stock log) -> only deactivate
    $linkSql = "SELECT
        (SELECT COUNT(*) FROM inventory_purchase_order_items WHERE item_id = $id) +
        (SELECT COUNT(*) FROM inventory_purchase_receipt_items WHERE item_id = $id) +
        (SELECT COUNT(*) FROM inventory_stock_location WHERE item_id = $id) +
        (SELECT COUNT(*) FROM inventory_transfer_items WHERE master_item_id = $id) +
        (SELECT COUNT(*) FROM inventory_transactions_log WHERE item_id = $id) AS cnt";
    $linkRes = $krfconn->query($linkSql);
    $totalLinked = ($linkRes && $linkRes instanceof mysqli_result) ? (int)$linkRes->fetch_assoc()['cnt'] : -1;

    if ($totalLinked !== 0) {
        echo json_encode([
            'status' => 'error',
            'message' => $totalLinked > 0
                ? "Cannot delete item. It is used in {$totalLinked} order / receipt / stock / transfer record(s). You can deactivate it instead."
                : "Could not check where this item is used, so it was not deleted. You can deactivate it instead."
        ]);
        exit;
    }

    // seed pack: a seed keeps at least one pack; deleting the main pack makes another pack main
    $packSeedId = po_seed_of_item($krfconn, $id) ?? 0;
    if ($packSeedId > 0) {
        $packs = po_seed_packs($krfconn, $packSeedId);
        if (count($packs) <= 1) {
            echo json_encode(['status' => 'error', 'message' => 'This is the only pack of its seed, so it cannot be deleted. Make it Inactive, or make the seed Inactive in Seed Master.']);
            exit;
        }
    }

    // Delete photo if exists
    $photoRes = @$krfconn->query("SELECT photo_path FROM inventory_purchase_item_master WHERE item_id = '$id'");
    if ($photoRes && $photoRes instanceof mysqli_result && $photoRes->num_rows > 0) {
        $pRow = $photoRes->fetch_assoc();
        if (!empty($pRow['photo_path']) && file_exists('../' . $pRow['photo_path'])) {
            @unlink('../' . $pRow['photo_path']);
        }
    }

    // Delete units and item record
    @$krfconn->query("DELETE FROM inventory_purchase_item_units WHERE item_id = '$id'");
    $stmt = $krfconn->prepare("DELETE FROM inventory_purchase_item_master WHERE item_id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        if ($packSeedId > 0) {
            po_seed_set_main_pack($krfconn, $packSeedId, 0);
            po_seed_sync_from_main_pack($krfconn, $packSeedId);
        }
        echo json_encode(['status' => 'success', 'message' => 'Item deleted permanently.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => $stmt->error]);
    }
    exit;
}

// --- TRANSFER LOGIC ---

if ($action == 'list_transfers') {
    include_once "transfer_functions.php";
    $status = $_POST['status'] ?? '';
    $search = $_POST['search'] ?? '';
    $location_id = $_POST['location_id'] ?? 'all';

    $reqs = getTransferRequests($krfconn, $status, $location_id);

    $totalCount = count($reqs);
    $pendingCount = 0;
    $dispatchedCount = 0;
    $completedCount = 0;

    $html = "";
    if (count($reqs) > 0) {
        foreach ($reqs as $row) {
            $st = $row['status'];
            if ($st === 'Completed') $completedCount++;
            else if ($st === 'Dispatched') $dispatchedCount++;
            else $pendingCount++;

            // Filter search if provided
            if (!empty($search)) {
                $searchTerm = strtolower($search);
                if (strpos(strtolower($row['request_number']), $searchTerm) === false &&
                    strpos(strtolower($row['FromName']), $searchTerm) === false &&
                    strpos(strtolower($row['ToName']), $searchTerm) === false) {
                    continue;
                }
            }

            $badgeClass = match ($st) {
                'Completed' => 'bg-success-subtle text-success border border-success-subtle',
                'Dispatched' => 'bg-info-subtle text-info border border-info-subtle',
                'Pending' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                default => 'bg-secondary-subtle text-secondary border border-secondary-subtle'
            };

            $displayQty = ($st === 'Pending') ? (float)$row['total_req_qty'] : ((float)$row['total_app_qty'] > 0 ? (float)$row['total_app_qty'] : (float)$row['total_req_qty']);
            $itemCount = (int)($row['total_items'] ?? 0);
            $itemText = $itemCount == 1 ? "1 Item" : "{$itemCount} Items";
            $qtyHtml = "<span class='fw-bold text-dark fs-6'>" . number_format($displayQty, 2) . "</span> <small class='text-muted super-small'>({$itemText})</small>";

            $reqNumHtml = "<span class='fw-bold text-dark font-monospace'><i class='fas fa-truck-moving text-primary me-1 opacity-75'></i>{$row['request_number']}</span>";
            $routeHtml = "<span class='fw-semibold text-secondary'>{$row['FromName']} <i class='fas fa-arrow-right text-primary mx-1'></i> {$row['ToName']}</span>";
            $dateHtml = "<span class='text-muted super-small'><i class='far fa-calendar-alt me-1 text-info'></i>{$row['request_date']}</span>";
            $statusBadge = "<span class='badge {$badgeClass} px-3 py-1 rounded-pill fw-bold'>{$st}</span>";

            $actionBtns = "<button class='btn btn-sm btn-outline-primary me-1 rounded-2 fw-semibold' onclick='viewTransfer({$row['request_id']})' title='View Details'><i class='fas fa-eye me-1'></i>View</button>";

            if ($st == 'Pending') {
                $actionBtns .= "<button class='btn btn-sm btn-outline-warning me-1 rounded-2 fw-semibold' onclick='approveTransfer({$row['request_id']})' title='Dispatch Stock'><i class='fas fa-truck-loading me-1'></i>Dispatch</button>";
            } else if ($st == 'Dispatched') {
                $actionBtns .= "<button class='btn btn-sm btn-outline-success rounded-2 fw-semibold' onclick='receiveTransfer({$row['request_id']})' title='Receive Stock'><i class='fas fa-box-open me-1'></i>Receive</button>";
            }

            $html .= "<tr>
                 <td>{$reqNumHtml}</td>
                 <td>{$routeHtml}</td>
                 <td>{$qtyHtml}</td>
                 <td>{$dateHtml}</td>
                 <td>{$statusBadge}</td>
                 <td>{$actionBtns}</td>
             </tr>";
        }
    }

    if (empty($html)) {
        $html = "<tr>
            <td colspan='6' class='text-center py-5 text-muted'>
                <div class='empty-state-box'>
                    <i class='fas fa-exchange-alt fs-1 d-block mb-3 opacity-25 text-primary'></i>
                    <h6 class='fw-bold text-secondary mb-1'>No Transfer Requests Found</h6>
                    <p class='small text-muted mb-0'>Try adjusting search query or status filter.</p>
                </div>
            </td>
        </tr>";
    }

    echo json_encode([
        'rows' => $html,
        'stats' => [
            'total' => $totalCount,
            'pending' => $pendingCount,
            'dispatched' => $dispatchedCount,
            'completed' => $completedCount
        ]
    ]);
    exit;
}

if ($action == 'list_location_inventory_and_transactions') {
    include_once "transfer_functions.php";
    include_once "po_functions_v2.php";

    $location_id = $_POST['location_id'] ?? 'all';
    $search = trim($_POST['search'] ?? '');
    $trans_type_filter = $_POST['trans_type_filter'] ?? 'all'; // 'all', 'in', 'out'

    $locationMap = [];
    $hrmDb = (isset($GLOBALS['hrmconn']) && ($GLOBALS['hrmconn'] instanceof mysqli)) ? $GLOBALS['hrmconn'] : null;
    if ($hrmDb) {
        $locRes = @$hrmDb->query("SELECT sno, LocationName FROM hrm_AttendanceLocationMaster");
        if ($locRes) {
            while ($l = $locRes->fetch_assoc()) {
                $locationMap[$l['sno']] = $l['LocationName'];
            }
        }
    }

    $isAll = ($location_id === 'all' || empty($location_id) || $location_id === '0');
    $locId = $isAll ? 0 : intval($location_id);

    // 1. Stock Inventory Rows
    $stockRows = "";
    $totalStockQty = 0;
    $totalStockItemsCount = 0;

    if ($isAll) {
        // Aggregate by item across all locations
        $items = getInventoryAggregatedByItem($krfconn, null);
        if (!empty($search)) {
            $st = strtolower($search);
            $items = array_filter($items, function($it) use ($st) {
                return (strpos(strtolower($it['SeedName']), $st) !== false ||
                        strpos(strtolower($it['sku']), $st) !== false ||
                        strpos(strtolower($it['category_name'] ?? ''), $st) !== false);
            });
        }
        $totalStockItemsCount = count($items);
        foreach ($items as $it) {
            $stockVal = (float)($it['stock_quantity'] ?? $it['current_stock'] ?? $it['quantity'] ?? 0);
            $totalStockQty += $stockVal;

            $locBadges = "";
            $locList = $it['locations'] ?? $it['locations_breakdown'] ?? [];
            if (!empty($locList) && is_array($locList)) {
                foreach ($locList as $lb) {
                    $qtyVal = (float)($lb['quantity'] ?? $lb['stock_quantity'] ?? 0);
                    $locBadges .= "<span class='badge bg-light text-dark border me-1 mb-1' style='font-size:0.75rem;'><i class='fas fa-map-marker-alt text-primary me-1'></i>" . htmlspecialchars($lb['location_name']) . ": <strong class='stock-num'>" . number_format($qtyVal, 2) . "</strong></span> ";
                }
            } else {
                $locBadges = "<span class='badge badge-all-locs'><i class='fas fa-globe me-1'></i>All Warehouses</span>";
            }

            $uom = htmlspecialchars($it['base_uom'] ?? $it['unit'] ?? 'Unit');
            $skuBadge = !empty($it['sku']) ? "<span class='stock-sku'>".htmlspecialchars($it['sku'])."</span>" : "<span class='text-muted small'>-</span>";

            $stockRows .= "<tr>
                <td class='ps-3'>{$skuBadge}</td>
                <td>
                    <div class='stock-item-name'>" . htmlspecialchars($it['SeedName']) . "</div>
                    <small class='text-muted'>" . htmlspecialchars($it['category_name'] ?? 'General') . "</small>
                </td>
                <td>{$locBadges}</td>
                <td class='text-end'><span class='stock-num stock-num-success fs-6'>" . number_format($stockVal, 2) . "</span> <small class='text-muted'>{$uom}</small></td>
                <td class='text-center'>
                    <button class='btn btn-view-details' onclick='openItemStockDetailModal(" . intval($it['seed_id']) . ", \"" . htmlspecialchars(addslashes($it['SeedName']), ENT_QUOTES) . "\")'>
                        <i class='fas fa-chart-pie me-1'></i> Breakdown
                    </button>
                </td>
            </tr>";
        }
    } else {
        // Specific location stock
        $whereSearch = "";
        if (!empty($search)) {
            $sEsc = $krfconn->real_escape_string($search);
            $whereSearch = " AND (s_item.item_name LIKE '%$sEsc%' OR s_item.sku LIKE '%$sEsc%')";
        }
        $sqlStock = "SELECT
            isl.item_id AS seed_id,
            isl.location_id,
            isl.quantity as stock_qty,
            isl.last_updated,
            COALESCE(s_item.item_name, CONCAT('Item #', isl.item_id)) as item_name,
            COALESCE(s_item.sku, '') as sku,
            COALESCE(s_item.category_id, 'General') as category,
            COALESCE(s_item.base_uom, s_item.unit, 'Unit') as unit
        FROM inventory_stock_location isl
        LEFT JOIN inventory_purchase_item_master s_item ON s_item.item_id = isl.item_id
        WHERE isl.location_id = $locId $whereSearch
        ORDER BY item_name ASC";

        $resStock = $krfconn->query($sqlStock);
        if ($resStock && $resStock->num_rows > 0) {
            $totalStockItemsCount = $resStock->num_rows;
            while ($r = $resStock->fetch_assoc()) {
                $stockVal = (float)$r['stock_qty'];
                $totalStockQty += $stockVal;
                $uom = htmlspecialchars($r['unit'] ?: 'Unit');
                $skuBadge = !empty($r['sku']) ? "<span class='stock-sku'>".htmlspecialchars($r['sku'])."</span>" : "<span class='text-muted small'>-</span>";
                $locName = $locationMap[$r['location_id']] ?? ('Location #' . $r['location_id']);

                $stockRows .= "<tr>
                    <td class='ps-3'>{$skuBadge}</td>
                    <td>
                        <div class='stock-item-name'>" . htmlspecialchars($r['item_name']) . "</div>
                        <small class='text-muted'>" . htmlspecialchars($r['category']) . "</small>
                    </td>
                    <td><span class='badge badge-single-loc'><i class='fas fa-map-marker-alt me-1'></i>" . htmlspecialchars($locName) . "</span></td>
                    <td class='text-end'><span class='stock-num stock-num-success fs-6'>" . number_format($stockVal, 2) . "</span> <small class='text-muted'>{$uom}</small></td>
                    <td class='text-center'>
                        <button class='btn btn-view-details' onclick='openItemStockDetailModal(" . intval($r['seed_id']) . ", \"" . htmlspecialchars(addslashes($r['item_name']), ENT_QUOTES) . "\")'>
                            <i class='fas fa-history me-1'></i> History
                        </button>
                    </td>
                </tr>";
            }
        }
    }

    if (empty($stockRows)) {
        $stockRows = "<tr><td colspan='5' class='text-center py-5 text-muted'><i class='fas fa-boxes fa-2x mb-2 d-block opacity-25'></i>No stock items found for the selected location filter.</td></tr>";
    }

    // 2. In & Out Transactions Ledger
    $whereTx = " WHERE 1=1";
    if (!$isAll) {
        $whereTx .= " AND t.location_id = $locId";
    }
    if (!empty($search)) {
        $sEsc = $krfconn->real_escape_string($search);
        $whereTx .= " AND (s_item.item_name LIKE '%$sEsc%' OR s_item.sku LIKE '%$sEsc%' OR t.notes LIKE '%$sEsc%' OR t.reference_id LIKE '%$sEsc%')";
    }
    if ($trans_type_filter === 'in') {
        $whereTx .= " AND t.qty_change > 0";
    } else if ($trans_type_filter === 'out') {
        $whereTx .= " AND t.qty_change < 0";
    }

    $sqlTx = "SELECT 
        t.log_id,
        t.seed_id,
        t.location_id,
        t.qty_change,
        t.trans_type,
        t.reference_type,
        t.reference_id,
        t.notes,
        t.created_at,
        COALESCE(s_item.item_name, CONCAT('Item #', t.item_id)) as item_name,
        COALESCE(s_item.sku, '') as sku,
        COALESCE(s_item.base_uom, s_item.unit, 'Unit') as unit,
        tr.request_number
    FROM inventory_transactions_log t
    LEFT JOIN inventory_purchase_item_master s_item ON s_item.item_id = t.item_id
    LEFT JOIN inventory_transfer_requests tr ON t.reference_type = 'TR_REQ' AND tr.request_id = t.reference_id
    $whereTx
    ORDER BY t.created_at DESC, t.log_id DESC
    LIMIT 200";

    $resTx = $krfconn->query($sqlTx);
    $txRows = "";
    $totalInQty = 0;
    $totalOutQty = 0;
    $totalInCount = 0;
    $totalOutCount = 0;

    if ($resTx && $resTx->num_rows > 0) {
        while ($t = $resTx->fetch_assoc()) {
            $qty = (float)$t['qty_change'];
            $isIn = ($qty > 0);
            if ($isIn) {
                $totalInQty += $qty;
                $totalInCount++;
            } else {
                $totalOutQty += abs($qty);
                $totalOutCount++;
            }

            $dateFormatted = date('d-M-Y H:i', strtotime($t['created_at']));
            $locName = $locationMap[$t['location_id']] ?? ('Location #' . $t['location_id']);
            $skuBadge = !empty($t['sku']) ? "<span class='stock-sku'>".htmlspecialchars($t['sku'])."</span>" : "<span class='text-muted small'>-</span>";
            $uom = htmlspecialchars($t['unit'] ?: 'Unit');

            $rawType = strtoupper(trim($t['trans_type'] ?? ''));
            if (empty($rawType) || ($rawType === 'ADJ' && ($t['reference_type'] ?? '') === 'OPENING')) {
                $rawType = strtoupper(trim($t['reference_type'] ?? ''));
            }

            if ($isIn) {
                $typeBadge = "<span class='badge bg-success-subtle text-success border border-success-subtle px-2 py-1 fw-bold'><i class='fas fa-arrow-down me-1'></i>" . ($rawType ?: 'IN') . "</span>";
                $inHtml = "<span class='stock-num stock-num-success fw-bold'>+" . number_format($qty, 2) . "</span> <small class='text-muted'>{$uom}</small>";
                $outHtml = "<span class='text-muted'>-</span>";
            } else {
                $typeBadge = "<span class='badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 fw-bold'><i class='fas fa-arrow-up me-1'></i>" . ($rawType ?: 'OUT') . "</span>";
                $inHtml = "<span class='text-muted'>-</span>";
                $outHtml = "<span class='stock-num text-danger fw-bold'>-" . number_format(abs($qty), 2) . "</span> <small class='text-muted'>{$uom}</small>";
            }

            if (!empty($t['request_number'])) {
                $refId = htmlspecialchars($t['request_number']);
            } else if (($t['reference_type'] ?? '') === 'RECEIPT' && !empty($t['reference_id'])) {
                $refId = 'Receipt #' . (int)$t['reference_id'];
            } else {
                $refId = !empty($t['reference_id']) ? htmlspecialchars($t['reference_id']) : '-';
            }
            $notes = !empty($t['notes']) ? htmlspecialchars($t['notes']) : '-';

            $txRows .= "<tr>
                <td class='ps-3 text-nowrap'><span class='text-muted small'><i class='far fa-clock me-1 text-primary'></i>{$dateFormatted}</span></td>
                <td>
                    <div class='d-flex align-items-center'>
                        <span class='me-2'>{$skuBadge}</span>
                        <div>
                            <span class='stock-item-name'>" . htmlspecialchars($t['item_name']) . "</span>
                        </div>
                    </div>
                </td>
                <td><span class='badge badge-single-loc'><i class='fas fa-map-marker-alt me-1'></i>" . htmlspecialchars($locName) . "</span></td>
                <td>{$typeBadge}</td>
                <td class='text-end'>{$inHtml}</td>
                <td class='text-end'>{$outHtml}</td>
                <td><span class='font-monospace small text-dark fw-semibold'>{$refId}</span></td>
                <td class='pe-3 small text-muted text-break'>{$notes}</td>
            </tr>";
        }
    }

    if (empty($txRows)) {
        $txRows = "<tr><td colspan='8' class='text-center py-5 text-muted'><i class='fas fa-exchange-alt fa-2x mb-2 d-block opacity-25'></i>No transactions found matching your filter.</td></tr>";
    }

    // 3. Transfers count
    $transfers = getTransferRequests($krfconn, '', $isAll ? null : $locId);
    $pendingTransfers = 0;
    $dispatchedTransfers = 0;
    $completedTransfers = 0;
    foreach ($transfers as $tr) {
        if ($tr['status'] === 'Pending') $pendingTransfers++;
        else if ($tr['status'] === 'Dispatched') $dispatchedTransfers++;
        else if ($tr['status'] === 'Completed') $completedTransfers++;
    }
    // quantity sent but not yet received (to this location, or to any location for "all")
    $inTransitQty = 0;
    foreach (getInTransitStock($krfconn) as $byLoc) {
        foreach ($byLoc as $toLoc => $q) {
            if ($isAll || (int)$toLoc === $locId) $inTransitQty += $q;
        }
    }

    echo json_encode([
        'status' => 'success',
        'stock_rows' => $stockRows,
        'tx_rows' => $txRows,
        'stats' => [
            'total_items_count' => $totalStockItemsCount,
            'total_stock_qty' => number_format($totalStockQty, 2),
            'total_in_qty' => number_format($totalInQty, 2),
            'total_out_qty' => number_format($totalOutQty, 2),
            'total_in_count' => $totalInCount,
            'total_out_count' => $totalOutCount,
            'pending_transfers' => $pendingTransfers,
            'dispatched_transfers' => $dispatchedTransfers,
            'completed_transfers' => $completedTransfers,
            'in_transit_qty' => number_format($inTransitQty, 2)
        ]
    ]);
    exit;
}

if ($action == 'save_transfer_request') {
    include_once "transfer_functions.php";

    $data = [
        'from_location' => $_POST['from_location'],
        'to_location' => $_POST['to_location'],
        'remarks' => $_POST['remarks'],
        'items' => json_decode($_POST['items'], true)
    ];

    $res = createTransferRequest($krfconn, $data);
    echo json_encode($res);
    exit;
}

if ($action == 'get_transfer_details') {
    include_once "transfer_functions.php";
    $id = $_POST['id'];
    $data = getTransferRequestDetails($krfconn, $id);

    if ($data) {
        $itemsHtml = "";
        foreach ($data['items'] as $item) {
            $baseUomText = $item['base_uom'] ?: 'Unit';
            $uomBadge = "<span class='badge bg-primary-subtle text-primary border me-1 super-small'><i class='fas fa-ruler me-1'></i>Base: {$baseUomText}</span>";
            
            $trackingBadges = "";
            if (!empty($item['batch_required'])) {
                $trackingBadges .= "<span class='badge bg-info-subtle text-info border me-1 super-small'><i class='fas fa-barcode me-1'></i>Batch Req</span>";
            }
            if (!empty($item['expiry_required'])) {
                $trackingBadges .= "<span class='badge bg-danger-subtle text-danger border me-1 super-small'><i class='fas fa-calendar-times me-1'></i>Expiry Req</span>";
            }
            if (!empty($item['serial_required'])) {
                $trackingBadges .= "<span class='badge bg-secondary-subtle text-dark border me-1 super-small'><i class='fas fa-hashtag me-1'></i>Serial Req</span>";
            }

            $availStock = (float)($item['SourceStock'] ?? 0);
            $stockBadgeClass = ($availStock >= $item['quantity_requested']) ? 'success' : 'danger';
            $stockBadge = "<span class='badge bg-{$stockBadgeClass}-subtle text-{$stockBadgeClass} border border-{$stockBadgeClass}-subtle px-2 py-1'><i class='fas fa-boxes me-1'></i>Avail: {$availStock} {$baseUomText}</span>";

            $itemsHtml .= "<tr>
                 <td>
                    <div class='fw-bold text-dark'>{$item['SeedName']} <span class='text-muted small'>({$item['sku']})</span></div>
                    <div class='mt-1 d-flex flex-wrap gap-1 align-items-center'>
                        {$uomBadge}
                        {$trackingBadges}
                    </div>
                 </td>
                 <td><span class='fw-bold fs-6 text-dark'>{$item['quantity_requested']}</span> <small class='text-muted'>{$baseUomText}</small></td>
                 <td><span class='fw-bold fs-6 text-primary'>{$item['quantity_approved']}</span> <small class='text-muted'>{$baseUomText}</small></td>
                 <td>{$stockBadge}</td>
             </tr>";
        }
        $data['items_html'] = $itemsHtml;
        echo json_encode(['status' => 'success', 'data' => $data]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Not Found']);
    }
    exit;
}

if ($action == 'approve_transfer') {
    include_once "transfer_functions.php";
    $id = $_POST['request_id'];
    $itemsRaw = json_decode($_POST['items'], true); // { item_id: qty }

    // Map JSON object to array required by function
    $approvedItems = [];
    foreach ($itemsRaw as $itemId => $qty) {
        $approvedItems[] = ['item_id' => $itemId, 'approved_qty' => $qty];
    }

    $res = approveTransferRequest($krfconn, $id, $approvedItems);
    echo json_encode($res);
    exit;
}

if ($action == 'receive_transfer') {
    include_once "transfer_functions.php";
    $id = $_POST['request_id'];
    $res = receiveTransferRequest($krfconn, $id);
    echo json_encode($res);
    exit;
}

if ($action == 'get_stock') {
    // item master id; older screens send it as seed_id
    $itemId = intval($_POST['item_id'] ?? ($_POST['seed_id'] ?? 0));
    $locationId = intval($_POST['location_id'] ?? 0);
    $stock = 0;

    if ($krfconn && $itemId > 0 && $locationId > 0) {
        $stock = po_stock_qty($krfconn, $itemId, $locationId);
    }

    echo json_encode(['status' => 'success', 'stock' => $stock]);
    exit;
}

// --- WAREHOUSE MASTER LOGIC REMOVED ---

if ($action == 'save_supplier') {
    $paytoname = trim($_POST['paytoname'] ?? '');
    $mobileno = trim($_POST['mobileno'] ?? '');
    $emailaddress = trim($_POST['emailaddress'] ?? '');
    $gstno = trim($_POST['gstno'] ?? '');
    $panno = trim($_POST['panno'] ?? '');
    $supplieraddress = trim($_POST['supplieraddress'] ?? '');
    $bankname = trim($_POST['bankname'] ?? '');
    $accountno = trim($_POST['accountno'] ?? '');
    $ifsccode = trim($_POST['ifsccode'] ?? '');
    $remark = trim($_POST['remark'] ?? '');

    if (empty($paytoname)) {
        echo json_encode(['status' => 'error', 'message' => 'Supplier name is required.']);
        exit;
    }

    // --- STEP 1: Duplicate Check ---
    $dupCheck = $conn->prepare("SELECT sno FROM supplier_authorizedperson WHERE paytoname = ? LIMIT 1");
    $dupCheck->bind_param("s", $paytoname);
    $dupCheck->execute();
    $dupCheck->store_result();
    if ($dupCheck->num_rows > 0) {
        echo json_encode(['status' => 'error', 'message' => "Supplier '{$paytoname}' already exists in the system."]);
        exit;
    }
    $dupCheck->close();

    // Also check tbl_payto_master
    $dupCheck2 = $conn->prepare("SELECT sno, paytoid FROM tbl_payto_master WHERE paytoname = ? LIMIT 1");
    $dupCheck2->bind_param("s", $paytoname);
    $dupCheck2->execute();
    $dupRes2 = $dupCheck2->get_result()->fetch_assoc();
    $dupCheck2->close();

    $conn->begin_transaction();
    try {
        if ($dupRes2) {
            // Already in payto_master — reuse existing paytoid
            $paytoid = $dupRes2['paytoid'] ?: $dupRes2['sno'];
        } else {
            // --- STEP 2: Insert into tbl_payto_master ---
            $stmtPayto = $conn->prepare(
                "INSERT INTO tbl_payto_master (paytoname, bankname, accountno, ifsccode, mobileno, emailaddress, address, taxid)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );
            if (!$stmtPayto)
                throw new Exception("Payto prepare failed: " . $conn->error);

            $stmtPayto->bind_param(
                "ssssssss",
                $paytoname,
                $bankname,
                $accountno,
                $ifsccode,
                $mobileno,
                $emailaddress,
                $supplieraddress,
                $panno
            );
            if (!$stmtPayto->execute())
                throw new Exception("Payto insert failed: " . $stmtPayto->error);

            $paytoMasterSno = $stmtPayto->insert_id;

            // Set paytoid = sno (self-referencing ID pattern common in this schema)
            $conn->query("UPDATE tbl_payto_master SET paytoid = {$paytoMasterSno} WHERE sno = {$paytoMasterSno}");
            $paytoid = $paytoMasterSno;
            $stmtPayto->close();
        }

        // --- STEP 3: Insert into supplier_authorizedperson with paytoid ---
        $stmtSup = $conn->prepare(
            "INSERT INTO supplier_authorizedperson
                (paytoid, paytoname, mobileno, emailaddress, gstno, panno, supplieraddress, bankname, accountno, ifsccode, remark, edatetime)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())"
        );
        if (!$stmtSup)
            throw new Exception("Supplier prepare failed: " . $conn->error);

        $stmtSup->bind_param(
            "issssssssss",
            $paytoid,
            $paytoname,
            $mobileno,
            $emailaddress,
            $gstno,
            $panno,
            $supplieraddress,
            $bankname,
            $accountno,
            $ifsccode,
            $remark
        );
        if (!$stmtSup->execute())
            throw new Exception("Supplier insert failed: " . $stmtSup->error);

        $newSupSno = $stmtSup->insert_id;
        $stmtSup->close();

        $conn->commit();
        echo json_encode([
            'status' => 'success',
            'message' => "Supplier '{$paytoname}' saved successfully.",
            'new_id' => $newSupSno,
            'paytoid' => $paytoid
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

if ($action == 'get_stock_details') {
    // item master id; older screens send it as seed_id
    $item_id = intval($_POST['item_id'] ?? ($_POST['seed_id'] ?? 0));
    $location_id = intval($_POST['location_id'] ?? 0);

    $sql = "SELECT created_at as transaction_date, trans_type as transaction_type, qty_change as quantity, reference_id, reference_type, notes
            FROM inventory_transactions_log
            WHERE item_id = $item_id
            AND location_id = $location_id
            ORDER BY created_at DESC";
    $res = $krfconn->query($sql);
    $rows = "";
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $type = !empty($row['transaction_type']) ? $row['transaction_type'] : ($row['reference_type'] ?? 'TRANS');
            $qty = (float)$row['quantity'];
            $isPurchase = ($qty > 0);
            $p = $isPurchase ? number_format($qty, 2) : '-';
            $u = !$isPurchase ? number_format(abs($qty), 2) : '-';
            $refNote = !empty($row['notes']) ? $row['notes'] : (!empty($row['reference_id']) ? "#{$row['reference_id']}" : '-');
            $rows .= "<tr>
                <td class='ps-3 py-2'>" . date('d-M-Y H:i', strtotime($row['transaction_date'])) . "</td>
                <td class='py-2'><span class='badge " . ($isPurchase ? 'bg-success text-white' : 'bg-secondary text-white') . "'>" . htmlspecialchars($type) . "</span></td>
                <td class='py-2 text-end fw-bold text-success'>" . $p . "</td>
                <td class='py-2 text-end fw-bold text-danger'>" . $u . "</td>
                <td class='pe-3 py-2 text-end small text-muted'>" . htmlspecialchars($refNote) . "</td>
            </tr>";
        }
    }
    if (empty($rows)) {
        $rows = "<tr><td colspan='5' class='text-center py-5 text-muted'><i class='fas fa-receipt fa-2x mb-2 d-block opacity-25'></i>No transaction history found for this item.</td></tr>";
    }
    echo json_encode(['rows' => $rows]);
    exit;
}
?>