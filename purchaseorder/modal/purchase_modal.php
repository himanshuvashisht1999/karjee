<?php
error_reporting(E_ALL);
ini_set('display_errors', '0');
ob_start();
require(__DIR__ . '/../../connection.php');
require_once(__DIR__ . '/../po_common.php');
require(__DIR__ . '/../../loginCell/functions/login_functions.php');
include(__DIR__ . '/../../krf-orderandsales/functions/orders_functions.php');
include(__DIR__ . '/../../krf-orderandsales/functions/product_functions.php');
include(__DIR__ . '/../../krf-orderandsales/functions/seed_functions.php');
header('Content-Type: application/json');
po_require_login_json();

$action = $_GET['action'] ?? '';

if ($action == "processInventoryAlerts") {
    $res = processInventoryAlertsAndPO($krfconn, po_user());
    echo json_encode($res);
    exit;
}

/*
 * Seeds to buy for the next 7 days of sowing.
 * processInventoryAlertsAndPO() works out, per seed: packets needed, packets in stock
 * (all locations) and packets already on open orders; only the shortfall is shown.
 * Rows already on an order ("Ordered") are not shown again.
 */
if ($action == "getSystemGeneratedDemand") {
    $projectid = (int)($_POST['projectid'] ?? 0);

    if (function_exists('processInventoryAlertsAndPO')) {
        processInventoryAlertsAndPO($krfconn, po_user());
    }

    $returnarray = [];
    $qry = "SELECT a.id, a.stockorder_no, a.productname, a.seedid, a.seedname, a.vendor_id,
                   a.required_qty as TotalDemandQty, a.packets_needed, a.need_packets, a.stock_qty, a.on_order_qty,
                   COALESCE(NULLIF(a.unit_price, 0), NULLIF(sm.Price, 0), NULLIF(ipm.purchase_price, 0), 0) as unit_price,
                   a.order_date, a.sowing_date, a.status
            FROM inventory_purchase_demand_alerts a
            LEFT JOIN seed_master sm ON a.seedid = sm.SeedID
            LEFT JOIN inventory_purchase_item_master ipm ON ipm.seed_id REGEXP '^[0-9]+$' AND ipm.seed_id + 0 = a.seedid
            WHERE (a.projectid = ? OR ? = 0) AND a.status = 'Pending' AND (a.po_id IS NULL OR a.po_id = 0)
            GROUP BY a.id
            ORDER BY a.sowing_date ASC, a.stockorder_no ASC";

    $stmt = $krfconn->prepare($qry);
    $stmt->bind_param("ii", $projectid, $projectid);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $returnarray[] = $row;
        }
    }

    echo json_encode($returnarray);
    exit;
}

if ($action == "getVendors") {
    $res = $krfconn->query("SELECT VendorID, VendorName FROM vendor_master ORDER BY VendorName ASC");
    $data = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) $data[] = $row;
    }
    echo json_encode($data);
    exit;
}

/*
 * Make an order from demand rows.
 * Lines: seed_id[] = seed_master SeedID, quantity[] = packets, price[] = rate.
 * Each line gets item_id = the item master row of that seed (made from the seed master when
 * the seed has no item yet) and seed_id = the SeedID. created_by stays 'System' (marks a
 * demand order); the user's name goes in remarks.
 */
if ($action == "saveNewPurchaseOrder") {
    $vendor_id = trim((string)($_POST['vendor_id'] ?? ''));
    $po_date = !empty($_POST['po_date']) ? $_POST['po_date'] : date('Y-m-d');
    $expected_delivery = !empty($_POST['expected_delivery']) ? $_POST['expected_delivery'] : null;
    $alert_id_str = (string)($_POST['alert_id'] ?? '');

    $seed_ids = (array)($_POST['seed_id'] ?? []);
    $quantities = (array)($_POST['quantity'] ?? []);
    $prices = (array)($_POST['price'] ?? []);

    if ($vendor_id === '' || empty($seed_ids)) {
        echo json_encode(["status" => "error", "message" => "Please select a vendor and at least one seed."]);
        exit;
    }

    $lines = [];
    foreach ($seed_ids as $i => $sid) {
        $seedId = (int)$sid;
        $qty = (float)($quantities[$i] ?? 0);
        if ($seedId > 0 && $qty > 0) {
            $lines[] = ['seed_id' => $seedId, 'qty' => $qty, 'price' => (float)($prices[$i] ?? 0)];
        }
    }
    if (empty($lines)) {
        echo json_encode(["status" => "error", "message" => "Please enter a quantity for at least one seed."]);
        exit;
    }
    $alertIds = array_values(array_filter(array_map('intval', explode(',', $alert_id_str))));
    $user = po_user();

    $res = null;
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $po_number = po_next_number($krfconn, $po_date);
        $res = po_transaction($krfconn, function (mysqli $c) use ($po_number, $vendor_id, $po_date, $expected_delivery, $lines, $alertIds, $user) {
            // demand rows must still be open (not ordered by someone else in the meantime)
            if (!empty($alertIds)) {
                $idList = implode(',', $alertIds);
                $taken = $c->query("SELECT COUNT(*) AS n FROM inventory_purchase_demand_alerts
                                    WHERE id IN ($idList) AND (status <> 'Pending' OR po_id > 0) FOR UPDATE")->fetch_assoc();
                if ((int)$taken['n'] > 0) {
                    throw new Exception("Some of these seeds are already on an order. Please reload the page.");
                }
            }

            // item + rate per line
            $total = 0;
            foreach ($lines as $k => $l) {
                $itemId = po_item_for_seed($c, $l['seed_id']);
                if ($itemId <= 0) {
                    throw new Exception("Seed #{$l['seed_id']} has no stock item and none can be made: it is not in the seed master, or its category is not a Seed category. Check it in Seed Master / Item Master.");
                }
                $lines[$k]['item_id'] = $itemId;
                if ($l['price'] <= 0) {
                    // rate: seed master price, else item master price, else the last bill's rate for this item
                    $p = $c->query("SELECT COALESCE(NULLIF(sm.Price, 0), NULLIF(im.purchase_price, 0),
                                        (SELECT ri.unit_price FROM inventory_purchase_receipt_items ri
                                         WHERE ri.item_id = im.item_id AND ri.unit_price > 0 ORDER BY ri.receipt_item_id DESC LIMIT 1), 0) AS rate
                                    FROM inventory_purchase_item_master im
                                    LEFT JOIN seed_master sm ON sm.SeedID = {$l['seed_id']}
                                    WHERE im.item_id = $itemId")->fetch_assoc();
                    $lines[$k]['price'] = (float)($p['rate'] ?? 0);
                }
                $total += $lines[$k]['qty'] * $lines[$k]['price'];
            }

            $remarks = "Made by $user from System Generated PO Demand";
            $hstmt = $c->prepare("INSERT INTO inventory_purchase_orders
                (po_number, vendor_id, po_date, expected_date, taxable_amount, gst_amount, total_amount, status, created_by, remarks)
                VALUES (?, ?, ?, ?, ?, 0, ?, 'Draft', 'System', ?)");
            $hstmt->bind_param("ssssdds", $po_number, $vendor_id, $po_date, $expected_delivery, $total, $total, $remarks);
            $hstmt->execute();
            $po_id = (int)$hstmt->insert_id;
            $hstmt->close();

            $istmt = $c->prepare("INSERT INTO inventory_purchase_order_items
                (po_id, item_id, seed_id, quantity, base_quantity, unit_price, taxable_amount, total_price, received_qty)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)");
            foreach ($lines as $l) {
                $lineTotal = $l['qty'] * $l['price'];
                $istmt->bind_param("iiiddddd", $po_id, $l['item_id'], $l['seed_id'], $l['qty'], $l['qty'], $l['price'], $lineTotal, $lineTotal);
                $istmt->execute();
            }
            $istmt->close();

            if (!empty($alertIds)) {
                $idList = implode(',', $alertIds);
                $c->query("UPDATE inventory_purchase_demand_alerts SET status = 'Ordered', po_id = $po_id WHERE id IN ($idList)");

                // write the order number on the stock orders behind these demand rows
                $soRes = $c->query("SELECT stockorder_no FROM inventory_purchase_demand_alerts WHERE id IN ($idList)");
                $soNos = [];
                while ($so = $soRes->fetch_assoc()) {
                    foreach (explode(',', (string)$so['stockorder_no']) as $n) {
                        $n = trim($n);
                        if ($n !== '') $soNos[$n] = true;
                    }
                }
                if (!empty($soNos)) {
                    $poNumEsc = $c->real_escape_string($po_number);
                    $inList = implode(',', array_map(function ($n) use ($c) { return "'" . $c->real_escape_string($n) . "'"; }, array_keys($soNos)));
                    $c->query("UPDATE krf_production_stockorder SET po_number = '$poNumEsc', po_id = $po_id
                               WHERE stockorder_no IN ($inList) AND (po_id IS NULL OR po_id = 0)");
                }
            }
            return ["status" => "success", "po_number" => $po_number, "po_id" => $po_id];
        });
        if ($res['status'] === 'success' || stripos($res['message'] ?? '', 'Duplicate entry') === false) {
            break;
        }
    }
    echo json_encode($res);
    exit;
}

echo json_encode(["status" => "error", "message" => "Unknown action."]);
