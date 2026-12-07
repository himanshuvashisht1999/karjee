<?php
require_once __DIR__ . '/po_common.php';
require_once __DIR__ . '/item_functions.php';

function getPurchaseOrders($conn, $filters = [])
{
    if (!$conn || !($conn instanceof mysqli)) {
        return [];
    }

    $supplierMap = [];
    $accountingDb = (isset($GLOBALS['conn']) && ($GLOBALS['conn'] instanceof mysqli)) ? $GLOBALS['conn'] : null;
    if ($accountingDb) {
        $sRes = $accountingDb->query("SELECT paytoid, paytoname FROM supplier_authorizedperson");
        if ($sRes) {
            while ($sRow = $sRes->fetch_assoc()) {
                if (!empty($sRow['paytoid']) && !empty($sRow['paytoname'])) {
                    $supplierMap[$sRow['paytoid']] = $sRow['paytoname'];
                }
            }
        }
    }

    $krfDb = (isset($GLOBALS['krfconn']) && ($GLOBALS['krfconn'] instanceof mysqli)) ? $GLOBALS['krfconn'] : $conn;
    if ($krfDb && ($krfDb instanceof mysqli)) {
        $vRes = $krfDb->query("SELECT VendorID, VendorName FROM vendor_master");
        if ($vRes) {
            while ($vRow = $vRes->fetch_assoc()) {
                if (!empty($vRow['VendorID']) && !empty($vRow['VendorName'])) {
                    $supplierMap[$vRow['VendorID']] = $vRow['VendorName'];
                }
            }
        }
    }

    // Amount: the order total; when the order has no rates (0) the received bills are shown instead.
    $sql = "SELECT po.*,
                   COALESCE(
                       NULLIF(po.total_amount, 0),
                       NULLIF((SELECT SUM(CASE
                                   WHEN poi.total_price > 0 THEN poi.total_price
                                   ELSE poi.quantity * COALESCE(NULLIF(poi.unit_price, 0), ipm.purchase_price, 0)
                               END)
                               FROM inventory_purchase_order_items poi
                               LEFT JOIN inventory_purchase_item_master ipm ON ipm.item_id = poi.item_id
                               WHERE poi.po_id = po.po_id), 0),
                       r.total_receipt_amount,
                       0
                   ) AS calculated_total_amount,
                   r.receipt_id,
                   r.invoice_no,
                   r.invoice_date,
                   r.received_date,
                   r.received_by,
                   r.receipt_created_at,
                   r.total_receipt_amount,
                   r.receipt_count
            FROM inventory_purchase_orders po
            LEFT JOIN (
                SELECT
                    po_id,
                    MAX(receipt_id) as receipt_id,
                    GROUP_CONCAT(DISTINCT invoice_no ORDER BY receipt_id DESC SEPARATOR ', ') as invoice_no,
                    MAX(invoice_date) as invoice_date,
                    MAX(received_date) as received_date,
                    SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(NULLIF(received_by, ''), 'Admin') ORDER BY receipt_id DESC SEPARATOR '||'), '||', 1) as received_by,
                    MAX(created_at) as receipt_created_at,
                    SUM(total_amount) as total_receipt_amount,
                    COUNT(receipt_id) as receipt_count
                FROM inventory_purchase_receipts
                GROUP BY po_id
            ) r ON po.po_id = r.po_id
            WHERE 1=1";

    if (!empty($filters['status'])) {
        $sql .= " AND po.status = '" . $conn->real_escape_string($filters['status']) . "'";
    }

    if (!empty($filters['search'])) {
        $term = $conn->real_escape_string($filters['search']);
        $matchingVendorIds = [];
        foreach ($supplierMap as $vId => $vName) {
            if (stripos($vName, $filters['search']) !== false) {
                $matchingVendorIds[] = "'" . $conn->real_escape_string($vId) . "'";
            }
        }
        $vendorClause = !empty($matchingVendorIds) ? " OR po.vendor_id IN (" . implode(',', $matchingVendorIds) . ")" : "";
        $sql .= " AND (po.po_number LIKE '%$term%' OR r.invoice_no LIKE '%$term%' $vendorClause)";
    }

    $sql .= " ORDER BY po.created_at DESC";

    $result = $conn->query($sql);
    $data = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $vId = $row['vendor_id'];
            $row['VendorName'] = $supplierMap[$vId] ?? 'N/A';
            $data[] = $row;
        }
    }
    return $data;
}

function getPurchaseOrderById($conn, $id)
{
    $id = (int)$id;
    if ($id <= 0 || !$conn || !($conn instanceof mysqli))
        return null;

    // Fetch Main PO
    $stmt = $conn->prepare("SELECT po.* FROM inventory_purchase_orders po WHERE po.po_id = ?");
    if (!$stmt) return null;
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $po = $res ? $res->fetch_assoc() : null;

    if ($po) {
        // Fetch Vendor Info from supplier_authorizedperson or vendor_master
        $accountingDb = (isset($GLOBALS['conn']) && ($GLOBALS['conn'] instanceof mysqli)) ? $GLOBALS['conn'] : null;
        $po['VendorName'] = 'N/A';
        $po['Address'] = '';
        $po['City'] = '';
        $po['State'] = '';
        $po['Phone'] = '';
        if ($accountingDb && !empty($po['vendor_id'])) {
            $vId = $accountingDb->real_escape_string($po['vendor_id']);
            $vRes = $accountingDb->query("SELECT paytoname, mobileno FROM supplier_authorizedperson WHERE paytoid = '$vId' LIMIT 1");
            if ($vRes && $vRow = $vRes->fetch_assoc()) {
                $po['VendorName'] = $vRow['paytoname'];
                $po['Phone'] = $vRow['mobileno'];
            }
        }
        if (($po['VendorName'] === 'N/A' || empty($po['VendorName'])) && !empty($po['vendor_id'])) {
            $krfDb = (isset($GLOBALS['krfconn']) && ($GLOBALS['krfconn'] instanceof mysqli)) ? $GLOBALS['krfconn'] : $conn;
            if ($krfDb && ($krfDb instanceof mysqli)) {
                $vId = $krfDb->real_escape_string($po['vendor_id']);
                $vRes = $krfDb->query("SELECT VendorName FROM vendor_master WHERE VendorID = '$vId' LIMIT 1");
                if ($vRes && $vRow = $vRes->fetch_assoc()) {
                    $po['VendorName'] = $vRow['VendorName'];
                }
            }
        }

        // GST split on screens: vendor in another state -> IGST, else CGST + SGST
        $po['vendor_state'] = po_vendor_state_code((string)($po['vendor_id'] ?? ''));
        $po['company_state'] = po_company_state_code();

        // Order lines: item_id is the item master row, seed_id the seed (only for seed items).
        // A demand line whose seed has no item yet still shows the seed name.
        $stmtItems = $conn->prepare("SELECT poi.*,
                                    poi.item_id AS item_id,
                                    COALESCE(poi.seed_id, 0) AS master_seed_id,
                                    COALESCE(im.item_name, s.SeedName, 'Item') AS item_name,
                                    COALESCE(im.sku, s.sku, '') AS sku,
                                    COALESCE(NULLIF(im.base_uom, ''), im.unit, 'PKT') AS base_uom,
                                    COALESCE(NULLIF(im.purchase_uom, ''), NULLIF(im.base_uom, ''), im.unit, 'PKT') AS purchase_uom,
                                    COALESCE(u.unit, '') AS unit,
                                    COALESCE(NULLIF(u.unit_size, ''), im.unit_size, '') AS unit_size,
                                    COALESCE(im.cgst, 0) AS m_cgst,
                                    COALESCE(im.sgst, 0) AS m_sgst,
                                    COALESCE(im.igst, 0) AS m_igst,
                                    COALESCE(im.tax_percent, 0) AS m_tax_percent,
                                    COALESCE(im.batch_required, 0) AS batch_required,
                                    COALESCE(im.expiry_required, 0) AS expiry_required,
                                    COALESCE(im.serial_required, 0) AS serial_required
                                    FROM inventory_purchase_order_items poi
                                    LEFT JOIN inventory_purchase_item_master im ON im.item_id = poi.item_id
                                    LEFT JOIN seed_master s ON s.SeedID = poi.seed_id AND poi.item_id IS NULL
                                    LEFT JOIN inventory_purchase_item_units u ON poi.unit_id = u.item_unit_id
                                    WHERE poi.po_id = ?
                                    ORDER BY poi.po_item_id");
        $po['items'] = [];
        if ($stmtItems) {
            $stmtItems->bind_param("i", $id);
            $stmtItems->execute();
            $resItems = $stmtItems->get_result();
            if ($resItems) {
                while ($row = $resItems->fetch_assoc()) {
                    // old lines with a pack row (unit_id) keep that pack's unit; new lines use the item's alternate unit
                    if ($row['unit'] !== '') {
                        $row['purchase_uom'] = $row['unit'];
                    }
                    if (empty($row['uom_mode'])) {
                        $row['uom_mode'] = !empty($row['unit_id']) ? 'PURCHASE' : 'BASE';
                    }
                    $row['conversion_factor'] = (float)($row['conversion_factor'] ?? 1) > 0 ? (float)$row['conversion_factor'] : 1.0;
                    // the unit this line is ordered / received in, and "1 BOX = 10 NOS" when it is not the base unit
                    $row['line_uom'] = ($row['uom_mode'] === 'PURCHASE') ? $row['purchase_uom'] : $row['base_uom'];
                    $row['line_decimals'] = po_unit_decimals($conn, $row['line_uom']);
                    $row['base_decimals'] = po_unit_decimals($conn, $row['base_uom']);
                    $row['conversion_text'] = ($row['line_uom'] !== $row['base_uom'] && abs($row['conversion_factor'] - 1) > 0.0000001)
                        ? '1 ' . $row['line_uom'] . ' = ' . po_fmt_qty($row['conversion_factor']) . ' ' . $row['base_uom']
                        : '';
                    // Fallback for GST if not already set in PO item record
                    if (empty($row['gst_percent']) || (float)$row['gst_percent'] == 0) {
                        $mCgst = (float)($row['m_cgst'] ?? 0);
                        $mSgst = (float)($row['m_sgst'] ?? 0);
                        $mIgst = (float)($row['m_igst'] ?? 0);
                        $mTax = (float)($row['m_tax_percent'] ?? 0);
                        if ($mIgst > 0 || $mCgst > 0 || $mSgst > 0 || $mTax > 0) {
                            $row['cgst_percent'] = $mCgst;
                            $row['sgst_percent'] = $mSgst;
                            $row['igst_percent'] = $mIgst;
                            $row['gst_percent'] = ($mIgst > 0) ? $mIgst : (($mCgst + $mSgst > 0) ? ($mCgst + $mSgst) : $mTax);
                        }
                    }
                    if (empty($row['taxable_amount']) || (float)$row['taxable_amount'] == 0) {
                        $row['taxable_amount'] = (float)$row['quantity'] * (float)$row['unit_price'];
                    }
                    if (empty($row['gst_amount']) || (float)$row['gst_amount'] == 0) {
                        $row['gst_amount'] = (float)$row['taxable_amount'] * ((float)($row['gst_percent'] ?? 0) / 100);
                    }
                    if (empty($row['total_price']) || (float)$row['total_price'] == 0) {
                        $row['total_price'] = (float)$row['taxable_amount'] + (float)$row['gst_amount'];
                    }
                    $po['items'][] = $row;
                }
            }
        }

        // Fetch Purchase Receipts / Invoice Records
        $locationMap = po_location_map();
        $recRes = $conn->query("SELECT r.* FROM inventory_purchase_receipts r WHERE r.po_id = $id ORDER BY r.receipt_id DESC");
        $po['receipts'] = [];
        if ($recRes) {
            while ($rRow = $recRes->fetch_assoc()) {
                $rRow['location_name'] = $locationMap[$rRow['location_id']] ?? ('Main Location #' . $rRow['location_id']);
                $po['receipts'][] = $rRow;
            }
        }
    }

    return $po;
}

/**
 * Save a manual order. Each line: { item_id, uom_mode (BASE / PURCHASE = the item's alternate unit),
 * qty (in that unit), price (per that unit), gst_percent }.
 * The conversion comes from the item master, never from the browser; amounts are worked out here;
 * the GST rate is split into CGST + SGST or IGST from the vendor's state (GSTIN).
 * (Old screens sent the item id as "seed_id"; that is still accepted.)
 */
function savePurchaseOrder($conn, $data)
{
    $vendorId = (string)($data['vendor_id'] ?? '');
    $poDate = !empty($data['po_date']) ? $data['po_date'] : date('Y-m-d');
    $expDate = !empty($data['expected_date']) ? $data['expected_date'] : null;
    $items = is_array($data['items'] ?? null) ? $data['items'] : [];

    if ($vendorId === '') {
        return ["status" => "error", "message" => "Please select a vendor."];
    }
    $vendorState = po_vendor_state_code($vendorId);
    $lines = [];
    foreach ($items as $item) {
        $itemId = (int)($item['item_id'] ?? ($item['seed_id'] ?? 0));
        $qty = (float)($item['qty'] ?? 0);
        if ($itemId <= 0 || $qty <= 0) {
            continue;
        }
        $res = $conn->query("SELECT item_id, item_name, base_uom, purchase_uom, conversion_factor
                             FROM inventory_purchase_item_master WHERE item_id = $itemId");
        $im = $res ? $res->fetch_assoc() : null;
        if (!$im) {
            return ["status" => "error", "message" => "Item #$itemId was not found. Please reload the page."];
        }
        $u = po_item_units($im);
        $mode = (($item['uom_mode'] ?? '') === 'PURCHASE') ? 'PURCHASE' : 'BASE';
        if ($mode === 'PURCHASE' && $u['alt'] === '') {
            return ["status" => "error", "message" => "{$im['item_name']}: no alternate unit is set up (1 {$im['purchase_uom']} = ? {$u['base']}). Order it in {$u['base']} or fill the conversion in the item master."];
        }
        $conv = ($mode === 'PURCHASE') ? $u['factor'] : 1.0;
        $lineUnit = ($mode === 'PURCHASE') ? $u['alt'] : $u['base'];
        $err = po_qty_decimals_error($conn, $qty, $lineUnit, "Quantity of {$im['item_name']}");
        if ($err !== '') {
            return ["status" => "error", "message" => $err];
        }
        $price = round((float)($item['price'] ?? 0), 2);
        $gstPercent = round((float)($item['gst_percent'] ?? 0), 3);
        if ($price < 0 || $gstPercent < 0 || $gstPercent > 100) {
            return ["status" => "error", "message" => "{$im['item_name']}: rate or GST % is not valid."];
        }
        [$cgst, $sgst, $igst] = po_gst_split($gstPercent, $vendorState);
        $taxable = round($qty * $price, 2);
        $gstAmt = round($taxable * $gstPercent / 100, 2);
        $lines[] = [
            'item_id' => $itemId,
            'unit_id' => null,               // old pack rows are not used for new lines
            'uom_mode' => $mode,
            'conv' => $conv,
            'qty' => $qty,
            'price' => $price,
            'taxable' => $taxable,
            'gst' => $gstPercent,
            'cgst' => $cgst,
            'sgst' => $sgst,
            'igst' => $igst,
            'gst_amt' => $gstAmt,
            'total' => round($taxable + $gstAmt, 2),
        ];
    }
    if (empty($lines)) {
        return ["status" => "error", "message" => "Please add at least one item with a quantity."];
    }

    $taxableAmount = array_sum(array_column($lines, 'taxable'));
    $gstAmount = array_sum(array_column($lines, 'gst_amt'));
    $totalAmount = array_sum(array_column($lines, 'total'));
    $user = po_user();

    // The order number is unique; if two people save at the same moment, try the next number.
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $poNumber = po_next_number($conn, $poDate);
        $res = po_transaction($conn, function (mysqli $c) use ($poNumber, $vendorId, $poDate, $expDate, $taxableAmount, $gstAmount, $totalAmount, $user, $lines) {
            $stmt = $c->prepare("INSERT INTO inventory_purchase_orders
                (po_number, vendor_id, po_date, expected_date, taxable_amount, gst_amount, total_amount, status, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'Draft', ?)");
            $stmt->bind_param("ssssddds", $poNumber, $vendorId, $poDate, $expDate, $taxableAmount, $gstAmount, $totalAmount, $user);
            $stmt->execute();
            $poId = (int)$stmt->insert_id;
            $stmt->close();

            $stmtItem = $c->prepare("INSERT INTO inventory_purchase_order_items
                (po_id, item_id, seed_id, unit_id, uom_mode, conversion_factor, quantity, base_quantity, unit_price,
                 taxable_amount, gst_percent, cgst_percent, sgst_percent, igst_percent, gst_amount, total_price, received_qty)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)");
            foreach ($lines as $l) {
                $seedId = po_seed_of_item($c, $l['item_id']);
                $baseQty = $l['qty'] * $l['conv'];
                $stmtItem->bind_param(
                    "iiiisddddddddddd",
                    $poId, $l['item_id'], $seedId, $l['unit_id'], $l['uom_mode'], $l['conv'], $l['qty'], $baseQty, $l['price'],
                    $l['taxable'], $l['gst'], $l['cgst'], $l['sgst'], $l['igst'], $l['gst_amt'], $l['total']
                );
                $stmtItem->execute();
            }
            $stmtItem->close();
            return ["status" => "success", "message" => "Purchase Order ($poNumber) created successfully", "po_id" => $poId];
        });
        if ($res['status'] === 'success' || stripos($res['message'] ?? '', 'Duplicate entry') === false) {
            return $res;
        }
    }
    return $res;
}
