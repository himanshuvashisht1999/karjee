<?php
// Multi-location inventory: stock views and goods receiving.
// Stock is keyed on item_id (inventory_purchase_item_master.item_id); seed_id is only extra info.
require_once __DIR__ . '/po_common.php';
require_once __DIR__ . '/item_functions.php';

function getLocations($conn = null)
{
    $hrmDb = (isset($GLOBALS['hrmconn']) && ($GLOBALS['hrmconn'] instanceof mysqli))
             ? $GLOBALS['hrmconn']
             : ((isset($conn) && ($conn instanceof mysqli)) ? $conn : ($GLOBALS['conn'] ?? null));

    $locs = [];
    if ($hrmDb) {
        $res = @$hrmDb->query("SELECT sno as location_id, LocationName as location_name FROM hrm_AttendanceLocationMaster ORDER BY LocationName");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $locs[] = $row;
            }
        }
    }
    return $locs;
}

function po_v2_conn($conn)
{
    if (!$conn || !($conn instanceof mysqli)) {
        $conn = (isset($GLOBALS['krfconn']) && ($GLOBALS['krfconn'] instanceof mysqli)) ? $GLOBALS['krfconn'] : ($GLOBALS['conn'] ?? null);
    }
    return $conn;
}

/**
 * Goods sent by transfer but not received yet: [item_id][to_location_id] => qty.
 */
function getInTransitStock($conn = null): array
{
    $conn = po_v2_conn($conn);
    $out = [];
    if (!$conn) return $out;
    $res = $conn->query("SELECT ti.master_item_id AS item_id, tr.to_location_id, SUM(ti.quantity_approved) AS qty
                         FROM inventory_transfer_items ti
                         JOIN inventory_transfer_requests tr ON tr.request_id = ti.request_id
                         WHERE tr.status = 'Dispatched' AND ti.quantity_approved > 0 AND ti.master_item_id > 0
                         GROUP BY ti.master_item_id, tr.to_location_id");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $out[(int)$r['item_id']][(int)$r['to_location_id']] = (float)$r['qty'];
        }
    }
    return $out;
}

// Stock per item per location. $itemId = item master id.
function getInventoryWithLocation($conn = null, $locationId = null, $itemId = null, $dateFrom = null, $dateTo = null)
{
    $conn = po_v2_conn($conn);
    if (!$conn) {
        return [];
    }
    $locationMap = po_location_map();

    $where = " WHERE 1=1";
    if ($locationId !== null && $locationId !== '' && $locationId !== 'all') {
        $where .= " AND isl.location_id = " . intval($locationId);
    }
    if ($itemId !== null && $itemId !== '' && $itemId !== 'all') {
        $where .= " AND isl.item_id = " . intval($itemId);
    }

    $dateFilter = "";
    if ($dateFrom && $dateTo) {
        $dFrom = $conn->real_escape_string($dateFrom);
        $dTo = $conn->real_escape_string($dateTo);
        $dateFilter = " AND date(t.created_at) BETWEEN '$dFrom' AND '$dTo'";
    }

    $sql = "SELECT
                COALESCE(im.item_name, CONCAT('Item #', isl.item_id)) as SeedName,
                COALESCE(im.sku, '') as sku,
                COALESCE(im.category_id, 'General') as category_name,
                COALESCE(im.base_uom, im.unit, 'Unit') as base_uom,
                COALESCE(im.min_stock, 0) as reorder_level,
                (SELECT SUM(s2.quantity) FROM inventory_stock_location s2 WHERE s2.item_id = isl.item_id) as item_total_stock,
                isl.quantity as stock_quantity,
                isl.last_updated,
                isl.location_id,
                isl.item_id,
                isl.seed_id as real_seed_id,
                COALESCE(trans.total_purchase, 0) as total_purchase,
                COALESCE(trans.total_used, 0) as total_used
            FROM inventory_stock_location isl
            LEFT JOIN inventory_purchase_item_master im ON im.item_id = isl.item_id
            LEFT JOIN (
                SELECT
                    t.item_id,
                    t.location_id,
                    SUM(CASE WHEN t.qty_change > 0 THEN t.qty_change ELSE 0 END) as total_purchase,
                    SUM(CASE WHEN t.qty_change < 0 THEN ABS(t.qty_change) ELSE 0 END) as total_used
                FROM inventory_transactions_log t
                WHERE 1=1 $dateFilter
                GROUP BY t.item_id, t.location_id
            ) trans ON trans.item_id = isl.item_id AND trans.location_id = isl.location_id
            $where
            ORDER BY SeedName ASC";

    $res = $conn->query($sql);
    $data = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $row['location_name'] = $locationMap[$row['location_id']] ?? ('Location #' . $row['location_id']);
            $stockQty = (float)$row['stock_quantity'];
            $totPurch = (float)$row['total_purchase'];
            $totUsed = (float)$row['total_used'];

            // If no transactions logged yet but physical stock exists, treat opening stock as total purchase
            if (!$dateFilter && $totPurch == 0 && $totUsed == 0 && $stockQty > 0) {
                $totPurch = $stockQty;
            }

            // The screens pass this id back as "seed_id"; it is the ITEM id.
            $row['seed_id'] = $row['item_id'];
            $row['total_purchase'] = $totPurch;
            $row['total_used'] = $totUsed;
            $row['balance_quantity'] = $stockQty;
            $row['quantity'] = $stockQty;
            $row['current_stock'] = $stockQty;
            $row['quantity_formatted'] = number_format($stockQty, 2);
            $data[] = $row;
        }
    }
    return $data;
}

// Get Stock Aggregated across all locations item-wise
function getInventoryAggregatedByItem($conn = null, $itemId = null, $dateFrom = null, $dateTo = null)
{
    $detailed = getInventoryWithLocation($conn, null, $itemId, $dateFrom, $dateTo);
    $aggregated = [];

    foreach ($detailed as $row) {
        $key = $row['item_id'];
        if (!isset($aggregated[$key])) {
            $aggregated[$key] = [
                'item_id' => $row['item_id'],
                'seed_id' => $row['item_id'],
                'SeedName' => $row['SeedName'],
                'sku' => $row['sku'],
                'category_name' => $row['category_name'] ?? 'General',
                'base_uom' => $row['base_uom'] ?? 'Unit',
                'unit' => $row['base_uom'] ?? 'Unit',
                'reorder_level' => (float)($row['reorder_level'] ?? 0),
                'item_total_stock' => (float)($row['item_total_stock'] ?? 0),
                'total_purchase' => 0,
                'total_used' => 0,
                'stock_quantity' => 0,
                'current_stock' => 0,
                'balance_quantity' => 0,
                'location_count' => 0,
                'locations' => [],
                'locations_breakdown' => [],
                'last_updated' => $row['last_updated']
            ];
        }

        $aggregated[$key]['total_purchase'] += (float)$row['total_purchase'];
        $aggregated[$key]['total_used'] += (float)$row['total_used'];
        $aggregated[$key]['stock_quantity'] += (float)$row['stock_quantity'];
        $aggregated[$key]['current_stock'] = $aggregated[$key]['stock_quantity'];
        $aggregated[$key]['balance_quantity'] += (float)$row['balance_quantity'];
        $aggregated[$key]['location_count']++;

        $locItem = [
            'location_id' => $row['location_id'],
            'location_name' => $row['location_name'],
            'stock_quantity' => (float)$row['stock_quantity'],
            'quantity' => (float)$row['stock_quantity'],
            'current_stock' => (float)$row['stock_quantity'],
            'quantity_formatted' => number_format((float)$row['stock_quantity'], 2),
            'total_purchase' => (float)$row['total_purchase'],
            'total_used' => (float)$row['total_used'],
            'balance_quantity' => (float)$row['balance_quantity'],
            'last_updated' => $row['last_updated']
        ];

        $aggregated[$key]['locations'][] = $locItem;
        $aggregated[$key]['locations_breakdown'][] = $locItem;

        if (!empty($row['last_updated']) && $row['last_updated'] > $aggregated[$key]['last_updated']) {
            $aggregated[$key]['last_updated'] = $row['last_updated'];
        }
    }

    return array_values($aggregated);
}

// Location breakdown and history of one item ($itemId = item master id)
function getItemLocationBreakdown($conn = null, $itemId = 0, $dateFrom = null, $dateTo = null)
{
    $conn = po_v2_conn($conn);
    $itemId = intval($itemId);
    if (!$conn || $itemId <= 0) {
        return ['status' => 'error', 'message' => 'Invalid item parameters.'];
    }

    $itemName = 'Item #' . $itemId;
    $sku = '';
    $idRes = $conn->query("SELECT item_id, seed_id, item_name, sku FROM inventory_purchase_item_master WHERE item_id = $itemId LIMIT 1");
    if ($idRes && $idRow = $idRes->fetch_assoc()) {
        $itemName = $idRow['item_name'];
        $sku = $idRow['sku'];
    }

    $locationRows = getInventoryWithLocation($conn, null, $itemId, $dateFrom, $dateTo);

    $sumPurchase = 0;
    $sumUsed = 0;
    $sumStock = 0;
    $sumBalance = 0;

    foreach ($locationRows as &$loc) {
        $sumPurchase += (float)$loc['total_purchase'];
        $sumUsed += (float)$loc['total_used'];
        $sumStock += (float)$loc['stock_quantity'];
        $sumBalance += (float)$loc['balance_quantity'];
        $loc['quantity'] = (float)$loc['stock_quantity'];
        $loc['quantity_formatted'] = number_format((float)$loc['stock_quantity'], 2);
    }
    unset($loc);

    // Goods sent by transfer that the receiving location has not received yet
    $locationMap = po_location_map();
    $inTransitTotal = 0;
    $transit = getInTransitStock($conn);
    foreach (($transit[$itemId] ?? []) as $toLoc => $qty) {
        $inTransitTotal += $qty;
        $locationRows[] = [
            'location_id' => $toLoc,
            'location_name' => 'On the way to ' . ($locationMap[$toLoc] ?? ('Location #' . $toLoc)) . ': ' . number_format($qty, 2) . ' (sent, not received yet)',
            'stock_quantity' => 0,
            'quantity' => 0,
            'current_stock' => 0,
            'quantity_formatted' => number_format($qty, 2, '.', ''),
            'total_purchase' => 0,
            'total_used' => 0,
            'balance_quantity' => 0,
            'in_transit' => $qty,
            'last_updated' => null,
        ];
    }

    if (!$dateFrom && $sumPurchase == 0 && $sumUsed == 0 && $sumStock > 0) {
        $sumPurchase = $sumStock;
    }

    $summary = [
        'total_purchase' => $sumPurchase,
        'total_purchased' => number_format($sumPurchase, 2),
        'total_used' => number_format($sumUsed, 2),
        'stock_quantity' => $sumStock,
        'current_stock' => number_format($sumStock, 2),
        'balance_quantity' => $sumBalance,
        'balance_qty' => number_format($sumBalance, 2),
        'in_transit' => number_format($inTransitTotal, 2),
        'location_count' => count($locationRows)
    ];

    $dateFilter = "";
    if ($dateFrom && $dateTo) {
        $dFrom = $conn->real_escape_string($dateFrom);
        $dTo = $conn->real_escape_string($dateTo);
        $dateFilter = " AND date(created_at) BETWEEN '$dFrom' AND '$dTo'";
    }

    $txRes = $conn->query("SELECT log_id, location_id, qty_change, trans_type, reference_type, reference_id, notes, created_at
                           FROM inventory_transactions_log
                           WHERE item_id = $itemId $dateFilter
                           ORDER BY created_at DESC, log_id DESC
                           LIMIT 50");
    $transactions = [];
    if ($txRes) {
        while ($t = $txRes->fetch_assoc()) {
            $t['location_name'] = $locationMap[$t['location_id']] ?? ('Location #' . $t['location_id']);
            $transactions[] = $t;
        }
    }

    return [
        'status' => 'success',
        'item' => [
            'item_id' => $itemId,
            'seed_id' => $itemId,
            'item_name' => $itemName,
            'sku' => $sku
        ],
        'summary' => $summary,
        'locations' => $locationRows,
        'transactions' => $transactions
    ];
}

/**
 * Receive goods (with the vendor's bill) against an order, or without an order.
 *
 * $data: po_id, location_id, invoice_no, invoice_date, received_date, mark_complete (0/1),
 *        items: [{ po_item_id, item_id, qty (in the order line's unit), price, gst_percent,
 *                  batch_no, expiry_date }]  (amounts and the CGST/SGST/IGST split are worked out here)
 *   - Stock gets the base quantity: qty x the order line's conversion (1 BOX = 10 NOS). Extra lines are in the base unit.
 *
 * Rules (agreed 2026-12-06):
 *   - More than the ordered quantity may be received.
 *   - The order stays "Partial" (open) until the user ticks "order complete"; then it is
 *     "Received" and nothing more can be received against it.
 *   - The same bill number cannot be entered twice for the same vendor.
 *   - Order lines keep their own item; a demand line whose seed has no item yet gets one.
 */
function finalizePurchaseReceipt($conn, $data)
{
    $poId = (int)($data['po_id'] ?? 0);
    $locationId = (int)($data['location_id'] ?? 0);
    $invoiceNo = trim((string)($data['invoice_no'] ?? ''));
    $invoiceDate = !empty($data['invoice_date']) ? $data['invoice_date'] : null;
    $receivedDate = !empty($data['received_date']) ? $data['received_date'] : date('Y-m-d');
    $markComplete = !empty($data['mark_complete']);
    $items = is_array($data['items'] ?? null) ? $data['items'] : [];
    $user = po_user();

    if ($locationId <= 0) {
        return ["status" => "error", "message" => "Please select the location where the goods arrived."];
    }
    if ($invoiceNo === '') {
        return ["status" => "error", "message" => "Please enter the bill (invoice) number from the vendor."];
    }

    $vendorId = '';
    if ($poId > 0) {
        $poRes = $conn->query("SELECT po_number, status, vendor_id FROM inventory_purchase_orders WHERE po_id = $poId");
        $po = $poRes ? $poRes->fetch_assoc() : null;
        if (!$po) {
            return ["status" => "error", "message" => "Order not found."];
        }
        $st = strtolower((string)$po['status']);
        if ($st === 'received') {
            return ["status" => "error", "message" => "Order {$po['po_number']} is marked complete. Nothing more can be received against it."];
        }
        if ($st === 'cancelled') {
            return ["status" => "error", "message" => "Order {$po['po_number']} is cancelled."];
        }
        $vendorId = (string)$po['vendor_id'];
    }

    // Same bill number already entered for this vendor?
    $invEsc = $conn->real_escape_string($invoiceNo);
    $vendorClause = $vendorId !== ''
        ? "po.vendor_id = '" . $conn->real_escape_string($vendorId) . "'"
        : "r.po_id IS NULL OR r.po_id = 0";
    $dupRes = $conn->query("SELECT r.receipt_id, po.po_number, r.received_date
                            FROM inventory_purchase_receipts r
                            LEFT JOIN inventory_purchase_orders po ON po.po_id = r.po_id
                            WHERE LOWER(TRIM(r.invoice_no)) = LOWER('$invEsc') AND ($vendorClause)
                            LIMIT 1");
    if ($dupRes && ($dup = $dupRes->fetch_assoc())) {
        $where = !empty($dup['po_number']) ? " on order {$dup['po_number']}" : '';
        return ["status" => "error", "message" => "Bill number \"$invoiceNo\" is already entered for this vendor{$where} (received {$dup['received_date']}). Please check the bill number."];
    }

    // Clean the lines. Amounts are worked out here; the GST rate is split from the vendor's state.
    $vendorState = $vendorId !== '' ? po_vendor_state_code($vendorId) : '';
    $lines = [];
    foreach ($items as $it) {
        $qty = round((float)($it['qty'] ?? 0), 3);
        if ($qty <= 0) {
            continue;
        }
        $price = round((float)($it['price'] ?? 0), 2);
        $gstP = round((float)($it['gst_percent'] ?? 0), 3);
        if ($price < 0 || $gstP < 0 || $gstP > 100) {
            return ["status" => "error", "message" => "A line has a rate or GST % that is not valid."];
        }
        [$cgst, $sgst, $igst] = po_gst_split($gstP, $vendorState);
        $taxable = round($qty * $price, 2);
        $gstAmt = round($taxable * $gstP / 100, 2);
        $batch = trim((string)($it['batch_no'] ?? ''));
        $expiry = trim((string)($it['expiry_date'] ?? ''));
        if ($expiry !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiry)) {
            return ["status" => "error", "message" => "Expiry date \"$expiry\" is not a valid date."];
        }
        $lines[] = [
            'po_item_id' => (int)($it['po_item_id'] ?? 0),
            'item_id' => (int)($it['item_id'] ?? 0),
            'unit_id' => null,
            'mode' => 'BASE',
            'conv' => 1.0,
            'qty' => $qty,
            'base_qty' => $qty,
            'price' => $price,
            'taxable' => $taxable,
            'gst' => $gstP,
            'cgst' => $cgst,
            'sgst' => $sgst,
            'igst' => $igst,
            'gst_amt' => $gstAmt,
            'total' => round($taxable + $gstAmt, 2),
            'batch' => function_exists('mb_substr') ? mb_substr($batch, 0, 60) : substr($batch, 0, 60),
            'expiry' => $expiry !== '' ? $expiry : null,
            'unit_text' => '',
            'base_uom' => '',
        ];
    }
    if (empty($lines)) {
        return ["status" => "error", "message" => "Please enter the quantity received for at least one item."];
    }

    return po_transaction($conn, function (mysqli $c) use ($poId, $locationId, $invoiceNo, $invoiceDate, $receivedDate, $markComplete, $lines, $user) {
        foreach ($lines as $k => $l) {
            if ($l['po_item_id'] > 0) {
                // Order lines: item, unit and conversion come from the order line itself, not from the screen
                $lr = $c->query("SELECT poi.po_item_id, poi.item_id, poi.seed_id, poi.unit_id, poi.uom_mode, poi.conversion_factor,
                                        COALESCE(u.unit, '') AS pack_unit
                                 FROM inventory_purchase_order_items poi
                                 LEFT JOIN inventory_purchase_item_units u ON u.item_unit_id = poi.unit_id
                                 WHERE poi.po_item_id = {$l['po_item_id']} AND poi.po_id = $poId FOR UPDATE")->fetch_assoc();
                if (!$lr) {
                    throw new Exception("An order line was not found. Please open the order again.");
                }
                $itemId = (int)$lr['item_id'];
                if ($itemId <= 0 && (int)$lr['seed_id'] > 0) {
                    // demand line whose seed had no item: make / find the item now and remember it on the line
                    $itemId = po_item_for_seed($c, (int)$lr['seed_id']);
                    if ($itemId > 0) {
                        $c->query("UPDATE inventory_purchase_order_items SET item_id = $itemId WHERE po_item_id = {$l['po_item_id']}");
                    }
                }
                if ($itemId <= 0) {
                    throw new Exception("An order line has no item. Please add the item to the Item Master first.");
                }
                $mode = (string)($lr['uom_mode'] ?? '');
                if ($mode === '') {
                    $mode = !empty($lr['unit_id']) ? 'PURCHASE' : 'BASE';
                }
                $conv = (float)($lr['conversion_factor'] ?? 1);
                $lines[$k]['item_id'] = $itemId;
                $lines[$k]['unit_id'] = !empty($lr['unit_id']) ? (int)$lr['unit_id'] : null;
                $lines[$k]['mode'] = ($mode === 'PURCHASE') ? 'PURCHASE' : 'BASE';
                $lines[$k]['conv'] = ($mode === 'PURCHASE' && $conv > 0) ? $conv : 1.0;
                $packUnit = (string)$lr['pack_unit'];
            } else {
                // Extra lines (not on the order) are received in the item's base unit
                if ($l['item_id'] <= 0) {
                    throw new Exception("Please select the item for every extra line.");
                }
                $packUnit = '';
            }

            $im = $c->query("SELECT item_name, base_uom, purchase_uom, batch_required, expiry_required
                             FROM inventory_purchase_item_master WHERE item_id = {$lines[$k]['item_id']}")->fetch_assoc();
            if (!$im) {
                throw new Exception("Item #{$lines[$k]['item_id']} is not in the Item Master.");
            }
            $name = $im['item_name'];
            $base = (string)$im['base_uom'];
            $lineUnit = ($lines[$k]['mode'] === 'PURCHASE') ? ($packUnit !== '' ? $packUnit : (string)$im['purchase_uom']) : $base;
            $lines[$k]['unit_text'] = $lineUnit;
            $lines[$k]['base_uom'] = $base;

            // decimals: the bill quantity in its unit, and the stock quantity in the base unit
            $err = po_qty_decimals_error($c, $l['qty'], $lineUnit, "Quantity of $name");
            if ($err !== '') {
                throw new Exception($err);
            }
            $baseQty = round($l['qty'] * $lines[$k]['conv'], 3);
            if ($lines[$k]['conv'] != 1.0) {
                $err = po_qty_decimals_error($c, $baseQty, $base, "$name: " . po_fmt_qty($l['qty']) . " $lineUnit = " . po_fmt_qty($baseQty) . " $base");
                if ($err !== '') {
                    throw new Exception($err);
                }
            }
            $lines[$k]['base_qty'] = $baseQty;

            // batch and expiry, when the item keeps them
            if (!empty($im['batch_required']) && $l['batch'] === '') {
                throw new Exception("$name: please enter the batch number.");
            }
            if (!empty($im['expiry_required']) && $l['expiry'] === null) {
                throw new Exception("$name: please enter the expiry date.");
            }
            if ($l['expiry'] !== null && $l['expiry'] < $receivedDate) {
                throw new Exception("$name: expiry date {$l['expiry']} is before the received date $receivedDate.");
            }
        }

        $taxableAmount = array_sum(array_column($lines, 'taxable'));
        $gstAmount = array_sum(array_column($lines, 'gst_amt'));
        $totalAmount = array_sum(array_column($lines, 'total'));
        $poIdOrNull = $poId > 0 ? $poId : null;

        $stmtR = $c->prepare("INSERT INTO inventory_purchase_receipts
            (po_id, invoice_no, invoice_date, received_date, received_by, location_id, taxable_amount, gst_amount, total_amount)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmtR->bind_param("issssiddd", $poIdOrNull, $invoiceNo, $invoiceDate, $receivedDate, $user, $locationId, $taxableAmount, $gstAmount, $totalAmount);
        $stmtR->execute();
        $receiptId = (int)$stmtR->insert_id;
        $stmtR->close();

        $stmtRI = $c->prepare("INSERT INTO inventory_purchase_receipt_items
            (receipt_id, po_item_id, item_id, seed_id, unit_id, uom_mode, conversion_factor, quantity, base_quantity,
             unit_price, taxable_amount, gst_percent, cgst_percent, sgst_percent, igst_percent, gst_amount, total_price,
             batch_no, expiry_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

        foreach ($lines as $l) {
            $seedId = po_seed_of_item($c, $l['item_id']);
            $poItemId = $l['po_item_id'] > 0 ? $l['po_item_id'] : null;
            $batchOrNull = $l['batch'] !== '' ? $l['batch'] : null;
            $expiryOrNull = $l['expiry'];
            $stmtRI->bind_param("iiiiisdddddddddddss", $receiptId, $poItemId, $l['item_id'], $seedId, $l['unit_id'], $l['mode'],
                $l['conv'], $l['qty'], $l['base_qty'], $l['price'], $l['taxable'], $l['gst'], $l['cgst'], $l['sgst'], $l['igst'],
                $l['gst_amt'], $l['total'], $batchOrNull, $expiryOrNull);
            $stmtRI->execute();

            // stock log note: bill, conversion, batch, expiry
            $notes = "Bill #$invoiceNo received on $receivedDate" . ($poId > 0 ? '' : ' (no order)');
            if ($l['conv'] != 1.0) {
                $notes .= ", " . po_fmt_qty($l['qty']) . " {$l['unit_text']} = " . po_fmt_qty($l['base_qty']) . " {$l['base_uom']}";
            }
            if ($l['batch'] !== '') {
                $notes .= ", batch {$l['batch']}";
            }
            if ($l['expiry'] !== null) {
                $notes .= ", expiry {$l['expiry']}";
            }

            if ($poItemId) {
                // received quantity may go above the ordered quantity
                $c->query("UPDATE inventory_purchase_order_items SET received_qty = received_qty + {$l['qty']} WHERE po_item_id = $poItemId");
                // an order line without a rate takes the bill's rate, so the order shows a real amount
                if ($l['price'] > 0) {
                    $p = $l['price'];
                    $g = $l['gst'];
                    $c->query("UPDATE inventory_purchase_order_items
                               SET unit_price = $p,
                                   gst_percent = IF(gst_percent > 0, gst_percent, $g),
                                   taxable_amount = ROUND(quantity * $p, 2),
                                   gst_amount = ROUND(quantity * $p * IF(gst_percent > 0, gst_percent, $g) / 100, 2),
                                   total_price = ROUND(quantity * $p * (1 + IF(gst_percent > 0, gst_percent, $g) / 100), 2)
                               WHERE po_item_id = $poItemId AND COALESCE(unit_price, 0) = 0");
                }
            }

            po_move_stock($c, $l['item_id'], $locationId, $l['base_qty'], 'IN', 'RECEIPT', $receiptId, $notes);
        }
        $stmtRI->close();

        $message = "Bill #$invoiceNo saved and stock added.";
        if ($poId > 0) {
            // order totals again (lines may have got a rate from this bill)
            $c->query("UPDATE inventory_purchase_orders po
                       JOIN (SELECT po_id, SUM(taxable_amount) t, SUM(gst_amount) g, SUM(total_price) s
                             FROM inventory_purchase_order_items WHERE po_id = $poId GROUP BY po_id) x ON x.po_id = po.po_id
                       SET po.taxable_amount = x.t, po.gst_amount = x.g, po.total_amount = x.s
                       WHERE po.po_id = $poId AND COALESCE(po.total_amount, 0) = 0");
            if ($markComplete) {
                $stmtC = $c->prepare("UPDATE inventory_purchase_orders SET status = 'Received', completed_by = ?, completed_at = NOW() WHERE po_id = ?");
                $stmtC->bind_param("si", $user, $poId);
                $stmtC->execute();
                $stmtC->close();
                $message .= " The order is marked complete; no more goods can be received against it.";
            } else {
                $c->query("UPDATE inventory_purchase_orders SET status = 'Partial' WHERE po_id = $poId");
                $message .= " The order stays open for more goods.";
            }
        }
        return ["status" => "success", "message" => $message, "receipt_id" => $receiptId];
    });
}

/** Mark an order complete without receiving anything more (e.g. the vendor will not send the rest). */
function completePurchaseOrder($conn, $poId)
{
    $poId = (int)$poId;
    $res = $conn->query("SELECT po_number, status FROM inventory_purchase_orders WHERE po_id = $poId");
    $po = $res ? $res->fetch_assoc() : null;
    if (!$po) {
        return ["status" => "error", "message" => "Order not found."];
    }
    if ($po['status'] !== 'Partial') {
        return ["status" => "error", "message" => "Only an order that is part received can be marked complete here."];
    }
    $user = po_user();
    $stmt = $conn->prepare("UPDATE inventory_purchase_orders SET status = 'Received', completed_by = ?, completed_at = NOW() WHERE po_id = ? AND status = 'Partial'");
    $stmt->bind_param("si", $user, $poId);
    $stmt->execute();
    $stmt->close();
    return ["status" => "success", "message" => "Order {$po['po_number']} is marked complete. No more goods can be received against it."];
}

/** Stock used / issued at a location (e.g. seeds sown). Stock cannot go below 0. */
function recordStockUse($conn, $itemId, $locationId, $qty, $note)
{
    $itemId = (int)$itemId;
    $locationId = (int)$locationId;
    $qty = (float)$qty;
    $note = trim((string)$note);
    if ($itemId <= 0 || $locationId <= 0 || $qty <= 0) {
        return ["status" => "error", "message" => "Please choose the item, the location and a quantity above 0."];
    }
    $user = po_user();
    return po_transaction($conn, function (mysqli $c) use ($itemId, $locationId, $qty, $note, $user) {
        $have = po_stock_qty($c, $itemId, $locationId, true);
        if ($have < $qty) {
            throw new Exception("Only " . number_format($have, 2) . " in stock at this location. You cannot use $qty.");
        }
        $text = 'Used' . ($note !== '' ? ': ' . $note : '') . ' (by ' . $user . ')';
        po_move_stock($c, $itemId, $locationId, -$qty, 'OUT', 'USE', 0, $text);
        return ["status" => "success", "message" => "Stock use saved. " . number_format($have - $qty, 2) . " left at this location."];
    });
}
