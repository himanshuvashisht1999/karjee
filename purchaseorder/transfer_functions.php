<?php
// Stock transfers between locations.
// Lines are keyed on the item master id (inventory_transfer_items.master_item_id;
// the column item_id of that table is the line's own row id).
require_once __DIR__ . '/po_common.php';

/**
 * $data: from_location, to_location, remarks, items: [{ item_id (or old name seed_id), qty }]
 */
function createTransferRequest($conn, $data)
{
    $from = (int)($data['from_location'] ?? 0);
    $to = (int)($data['to_location'] ?? 0);
    $remarks = (string)($data['remarks'] ?? '');
    if ($from <= 0 || $to <= 0) {
        return ["status" => "error", "message" => "Please select both the From and the To location."];
    }
    if ($from === $to) {
        return ["status" => "error", "message" => "From and To location cannot be the same."];
    }
    $lines = [];
    foreach ((array)($data['items'] ?? []) as $item) {
        $itemId = (int)($item['item_id'] ?? ($item['seed_id'] ?? 0));
        $qty = (float)($item['qty'] ?? 0);
        if ($itemId > 0 && $qty > 0) {
            $lines[] = [$itemId, $qty];
        }
    }
    if (empty($lines)) {
        return ["status" => "error", "message" => "Please add at least one item with a quantity."];
    }
    $user = po_user();

    return po_transaction($conn, function (mysqli $c) use ($from, $to, $remarks, $lines, $user) {
        $reqDate = date("Y-m-d");
        $reqNum = "TR-" . date("Ymd") . "-" . rand(1000, 9999);
        $stmt = $c->prepare("INSERT INTO inventory_transfer_requests
            (request_number, from_location_id, to_location_id, request_date, remarks, status, requested_by)
            VALUES (?, ?, ?, ?, ?, 'Pending', ?)");
        $stmt->bind_param("siisss", $reqNum, $from, $to, $reqDate, $remarks, $user);
        $stmt->execute();
        $reqId = (int)$stmt->insert_id;
        $stmt->close();

        $stmtItem = $c->prepare("INSERT INTO inventory_transfer_items (request_id, master_item_id, seed_id, quantity_requested) VALUES (?, ?, ?, ?)");
        foreach ($lines as [$itemId, $qty]) {
            $seedId = po_seed_of_item($c, $itemId);
            $stmtItem->bind_param("iiid", $reqId, $itemId, $seedId, $qty);
            $stmtItem->execute();
        }
        $stmtItem->close();
        return ["status" => "success", "message" => "Transfer request $reqNum created.", "req_id" => $reqId];
    });
}

/**
 * Dispatch: take the approved quantity out of the From location.
 * $approvedItems = [ { item_id: <transfer line row id>, approved_qty: Y }, ... ]
 */
function approveTransferRequest($conn, $reqId, $approvedItems)
{
    $reqId = (int)$reqId;
    $req = $conn->query("SELECT * FROM inventory_transfer_requests WHERE request_id = $reqId")->fetch_assoc();
    if (!$req || $req['status'] != 'Pending') {
        return ["status" => "error", "message" => "This transfer is not waiting for dispatch (already dispatched or cancelled)."];
    }
    $fromLoc = (int)$req['from_location_id'];
    $fromLocName = po_location_map()[$fromLoc] ?? "Location #$fromLoc";
    $toLocName = po_location_map()[(int)$req['to_location_id']] ?? ('Location #' . $req['to_location_id']);

    return po_transaction($conn, function (mysqli $c) use ($req, $reqId, $fromLoc, $fromLocName, $toLocName, $approvedItems) {
        $sent = 0;
        foreach ((array)$approvedItems as $item) {
            $lineId = (int)$item['item_id'];
            $qty = (float)$item['approved_qty'];
            if ($qty < 0) {
                throw new Exception("Quantity cannot be below 0.");
            }

            $line = $c->query("SELECT ti.item_id, ti.master_item_id, COALESCE(im.item_name, CONCAT('Item #', ti.master_item_id)) AS item_name, COALESCE(im.sku, '') AS sku
                               FROM inventory_transfer_items ti
                               LEFT JOIN inventory_purchase_item_master im ON im.item_id = ti.master_item_id
                               WHERE ti.item_id = $lineId AND ti.request_id = $reqId")->fetch_assoc();
            if (!$line) {
                throw new Exception("A transfer line was not found. Please open the transfer again.");
            }
            $itemId = (int)$line['master_item_id'];
            $itemName = $line['item_name'] . ($line['sku'] !== '' ? " ({$line['sku']})" : '');

            $c->query("UPDATE inventory_transfer_items SET quantity_approved = $qty WHERE item_id = $lineId");

            if ($qty > 0) {
                $avail = po_stock_qty($c, $itemId, $fromLoc, true);
                if ($avail < $qty) {
                    throw new Exception("Not enough stock of \"$itemName\" at $fromLocName: you want to send $qty, only $avail is in stock.");
                }
                po_move_stock($c, $itemId, $fromLoc, -$qty, 'TRANSFER_OUT', 'TR_REQ', $reqId, "Sent to $toLocName ({$req['request_number']})");
                $sent++;
            }
        }
        if ($sent === 0) {
            throw new Exception("Please enter a quantity to send for at least one item.");
        }
        $c->query("UPDATE inventory_transfer_requests SET status = 'Dispatched' WHERE request_id = $reqId");
        return ["status" => "success", "message" => "Transfer dispatched. Stock taken out of $fromLocName; it shows as \"on the way\" until $toLocName receives it."];
    });
}

/** Receive: add the dispatched quantity at the To location. */
function receiveTransferRequest($conn, $reqId)
{
    $reqId = (int)$reqId;
    $req = $conn->query("SELECT * FROM inventory_transfer_requests WHERE request_id = $reqId")->fetch_assoc();
    if (!$req || $req['status'] != 'Dispatched') {
        return ["status" => "error", "message" => "Only a dispatched transfer can be received."];
    }
    $toLoc = (int)$req['to_location_id'];
    $fromLocName = po_location_map()[(int)$req['from_location_id']] ?? ('Location #' . $req['from_location_id']);
    $user = po_user();

    return po_transaction($conn, function (mysqli $c) use ($req, $reqId, $toLoc, $fromLocName, $user) {
        $res = $c->query("SELECT master_item_id, quantity_approved FROM inventory_transfer_items WHERE request_id = $reqId AND quantity_approved > 0");
        while ($line = $res->fetch_assoc()) {
            $itemId = (int)$line['master_item_id'];
            if ($itemId <= 0) {
                throw new Exception("A transfer line has no item.");
            }
            po_move_stock($c, $itemId, $toLoc, (float)$line['quantity_approved'], 'TRANSFER_IN', 'TR_REQ', $reqId,
                "Received from $fromLocName ({$req['request_number']}) by $user");
        }
        $c->query("UPDATE inventory_transfer_requests SET status = 'Completed' WHERE request_id = $reqId");
        return ["status" => "success", "message" => "Items received and stock added."];
    });
}

function getTransferRequests($conn = null, $status = '', $locationId = null)
{
    if (!$conn || !($conn instanceof mysqli)) {
        $conn = (isset($GLOBALS['krfconn']) && ($GLOBALS['krfconn'] instanceof mysqli)) ? $GLOBALS['krfconn'] : ($GLOBALS['conn'] ?? null);
    }
    if (!$conn) return [];
    $locationMap = po_location_map();

    $sql = "SELECT r.*,
            COUNT(ti.item_id) as total_items,
            COALESCE(SUM(ti.quantity_requested), 0) as total_req_qty,
            COALESCE(SUM(ti.quantity_approved), 0) as total_app_qty
            FROM inventory_transfer_requests r
            LEFT JOIN inventory_transfer_items ti ON r.request_id = ti.request_id
            WHERE 1=1";
    if ($status) {
        $statusEsc = $conn->real_escape_string($status);
        $sql .= " AND r.status = '$statusEsc'";
    }
    if (!empty($locationId) && $locationId !== 'all' && (int)$locationId > 0) {
        $locId = (int)$locationId;
        $sql .= " AND (r.from_location_id = $locId OR r.to_location_id = $locId)";
    }
    $sql .= " GROUP BY r.request_id ORDER BY r.created_at DESC";

    $res = $conn->query($sql);
    $data = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $row['FromName'] = $locationMap[$row['from_location_id']] ?? ('Location #' . $row['from_location_id']);
            $row['ToName'] = $locationMap[$row['to_location_id']] ?? ('Location #' . $row['to_location_id']);
            $data[] = $row;
        }
    }
    return $data;
}

function getTransferRequestDetails($conn = null, $id = 0)
{
    if (!$conn || !($conn instanceof mysqli)) {
        $conn = (isset($GLOBALS['krfconn']) && ($GLOBALS['krfconn'] instanceof mysqli)) ? $GLOBALS['krfconn'] : ($GLOBALS['conn'] ?? null);
    }
    if (!$conn || empty($id)) return null;
    $locationMap = po_location_map();

    $id = (int)$id;
    $reqRes = $conn->query("SELECT r.* FROM inventory_transfer_requests r WHERE r.request_id = $id");
    $req = $reqRes ? $reqRes->fetch_assoc() : null;

    if ($req) {
        $req['FromName'] = $locationMap[$req['from_location_id']] ?? ('Location #' . $req['from_location_id']);
        $req['ToName'] = $locationMap[$req['to_location_id']] ?? ('Location #' . $req['to_location_id']);
        $fromLoc = (int)$req['from_location_id'];

        $itemsRes = $conn->query("SELECT i.*,
                                  COALESCE(im.item_name, CONCAT('Item #', i.master_item_id)) as SeedName,
                                  COALESCE(im.sku, '') as sku,
                                  COALESCE(im.base_uom, im.unit, 'Unit') as base_uom,
                                  COALESCE(im.purchase_uom, im.unit, 'Unit') as purchase_uom,
                                  COALESCE(im.batch_required, 0) as batch_required,
                                  COALESCE(im.expiry_required, 0) as expiry_required,
                                  COALESCE(im.serial_required, 0) as serial_required,
                                  COALESCE(isl.quantity, 0) as SourceStock
                                  FROM inventory_transfer_items i
                                  LEFT JOIN inventory_purchase_item_master im ON im.item_id = i.master_item_id
                                  LEFT JOIN inventory_stock_location isl ON isl.item_id = i.master_item_id AND isl.location_id = $fromLoc
                                  WHERE i.request_id = $id");
        $req['items'] = [];
        if ($itemsRes) {
            while ($row = $itemsRes->fetch_assoc()) {
                $req['items'][] = $row;
            }
        }
    }
    return $req;
}
