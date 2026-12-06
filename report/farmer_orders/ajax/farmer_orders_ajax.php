<?php
/**
 * Farmer Orders & Dispatch (report/farmer_orders/) - JSON, read only.
 *
 *   Orders     = krf_sales_order (not Cancelled, tedit blank) whose provisional order is not Cancelled.
 *                Ordered plants = its krf_sales_order_items lines (not cancelled, tedit blank, no box packing).
 *                A part dispatch splits a line in two, so the lines always add up to the order.
 *   Dispatched = sales_invoice_items (no box packing, not cancelled) where the item OR its invoice
 *                (sales_invoice) is 'dispatched'. Items still 'readytoload' / 'readytodispatch' are
 *                "Loading": not dispatched yet, so they stay in Pending.
 *                Old orders (Aug 2026) were dispatched before invoices existed: when an order has no
 *                invoice at all, lines marked Dispatched / FullDispatch / PartialDispatch count as
 *                dispatched (dispatchedqty, else the line quantity).
 *   Pending    = Ordered - Dispatched, never below 0 (worked out on the page).
 *   Order date = booking date of the provisional order (else the sales order date). Only orders in the
 *                date range are sent: the last 3 months by default; only admins may choose other dates
 *                (functions/farmer_orders_functions.php).
 *
 *   An invoice line belongs to the product of its order line (original_soi_id), else to its own product.
 *   A product that was sent but is not in the order goes to the order's only product, or gets its own
 *   line with 0 ordered ("sent in place of the ordered plant").
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 3) . '/connection.php';
require_once dirname(__DIR__, 2) . '/functions/stock_functions.php';
require_once dirname(__DIR__) . '/functions/farmer_orders_functions.php';

function fo_json(array $data, int $code = 200): void
{
    if (ob_get_length()) ob_clean();
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['sessionid']) || $_SESSION['sessionid'] !== session_id()) {
    fo_json(['ok' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
}

/** @var mysqli $krfconn */
$action = $_POST['action'] ?? $_GET['action'] ?? '';

/** Text with single spaces; '' when it is only question marks (Hindi saved into a latin1 column). */
function fo_text($v): string
{
    $v = trim(preg_replace('/\s+/', ' ', (string)$v));
    return preg_match('/^[\s?]*$/', $v) ? '' : $v;
}

/** yyyy-mm-dd or '' */
function fo_date($v): string
{
    $v = trim((string)$v);
    if ($v === '' || strpos($v, '0000-00-00') === 0) return '';
    return substr($v, 0, 10);
}

try {
    if ($action !== 'list') {
        fo_json(['ok' => false, 'message' => 'Unknown action.'], 400);
    }

    // Order date range: last 3 months by default; admins may send other dates ('' = no limit)
    $range = fo_pick_range($_POST['from'] ?? null, $_POST['to'] ?? null);

    $products = os_products($krfconn);
    $plantOf = function (string $pid, string $name) use ($products): array {
        if (isset($products[$pid])) {
            $p = $products[$pid];
            return ['crop' => $p['crop'], 'variety' => $p['variety'], 'grafted' => $p['grafted'], 'name' => $p['name']];
        }
        $grafted = (bool)preg_match('/^grafted/i', trim($name));
        return ['crop' => 'Other', 'variety' => $name !== '' ? $name : ('Product ' . $pid), 'grafted' => $grafted, 'name' => $name];
    };

    // 1. Orders (one per psono)
    $orders = [];
    // District / state from the client master when the order's own text is blank or unreadable
    $res = $krfconn->query("SELECT so.psono, so.sono, so.clientid, so.clientname, so.mobileno, so.districtname, so.statename,
                                   c.client_name AS cname, c.districtname AS cdistrict, c.statename AS cstate,
                                   so.status, so.created_at, p.created_at AS booked_at, p.status AS pstatus
                            FROM krf_sales_order so
                            LEFT JOIN krf_provisional_sales_order p ON p.psono = so.psono
                            LEFT JOIN krf_client_master c ON c.client_id = so.clientid
                            WHERE IFNULL(so.status,'') <> 'Cancelled' AND " . os_live_row('so') . "
                              AND IFNULL(p.status,'') <> 'Cancelled'");
    if (!$res) throw new Exception('Orders: ' . $krfconn->error);
    while ($r = $res->fetch_assoc()) {
        $ps = trim((string)$r['psono']);
        if ($ps === '' || isset($orders[$ps])) continue;
        $odate = fo_date($r['booked_at'] ?: $r['created_at']);
        if ($range['from'] !== '' && ($odate === '' || $odate < $range['from'])) continue;
        if ($range['to'] !== '' && ($odate === '' || $odate > $range['to'])) continue;
        $orders[$ps] = [
            'no'       => $ps,
            'sono'     => (string)$r['sono'],
            'cid'      => trim((string)$r['clientid']),
            'client'   => fo_text($r['clientname']) ?: (fo_text($r['cname']) ?: trim((string)$r['clientid'])),
            'mobile'   => trim((string)$r['mobileno']),
            'district' => ucwords(strtolower(fo_text($r['districtname']) ?: fo_text($r['cdistrict']))),
            'state'    => ucwords(strtolower(fo_text($r['statename']) ?: fo_text($r['cstate']))),
            'date'     => $odate,
            'approval' => $r['pstatus'] === 'Pending Approval',
            'lines'    => [],   // product id => line
            'hasInv'   => false,
            'last'     => '',   // last dispatch date
        ];
    }

    // 2. Order lines, per order + product
    $soiProduct = [];   // order line id => [psono, product id] (to place invoice lines)
    $res = $krfconn->query("SELECT i.id, i.psono, i.product_id, i.product_name, i.quantity, i.status,
                                   IFNULL(i.dispatchedqty,0) AS dq, i.deliverydate
                            FROM krf_sales_order_items i
                            WHERE " . os_live_row('i') . " AND LOWER(IFNULL(i.status,'')) <> 'cancelled'
                              AND IFNULL(i.product_id,'') <> 'BOX_PACKING' AND IFNULL(i.product_name,'') NOT LIKE 'Box Packing%'");   // box packing lines are not plants
    if (!$res) throw new Exception('Order lines: ' . $krfconn->error);
    while ($r = $res->fetch_assoc()) {
        $ps = trim((string)$r['psono']);
        if (!isset($orders[$ps])) continue;
        $pid = trim((string)$r['product_id']);
        $soiProduct[(int)$r['id']] = [$ps, $pid];
        $L = &$orders[$ps]['lines'];
        if (!isset($L[$pid])) {
            $L[$pid] = ['pid' => $pid, 'pname' => trim((string)$r['product_name']), 'ordered' => 0,
                        'lineDisp' => 0, 'disp' => 0, 'loading' => 0, 'due' => '', 'dueAll' => ''];
        }
        $qty = (int)$r['quantity'];
        $L[$pid]['ordered'] += $qty;
        $st = strtolower(trim((string)$r['status']));
        $lineDone = in_array($st, ['dispatched', 'fulldispatch', 'partialdispatch'], true);
        if ($lineDone) $L[$pid]['lineDisp'] += ((int)$r['dq'] > 0 ? (int)$r['dq'] : $qty);
        $d = fo_date($r['deliverydate']);
        if ($d !== '') {
            if (!$lineDone && ($L[$pid]['due'] === '' || $d < $L[$pid]['due'])) $L[$pid]['due'] = $d;   // earliest still to send
            if ($d > $L[$pid]['dueAll']) $L[$pid]['dueAll'] = $d;
        }
        unset($L);
    }

    // 3. Invoice lines (what left the farm, and what is being loaded now)
    $res = $krfconn->query("SELECT s.psono, s.productid, s.productname, s.original_soi_id, s.quantity,
                                   LOWER(IFNULL(s.status,'')) AS st, LOWER(IFNULL(h.status,'')) AS hst,
                                   IFNULL(h.invoicedate, DATE(s.created_at)) AS idate
                            FROM sales_invoice_items s
                            LEFT JOIN sales_invoice h ON h.invoiceno = s.invoiceno
                            WHERE IFNULL(s.is_box_packing,0) = 0 AND s.productid <> 'BOX_PACKING' AND IFNULL(s.productname,'') NOT LIKE 'Box Packing%'
                              AND " . os_live_row('s') . "
                              AND LOWER(IFNULL(s.status,'')) <> 'cancelled' AND LOWER(IFNULL(h.status,'')) <> 'cancelled'");
    if (!$res) throw new Exception('Invoices: ' . $krfconn->error);
    while ($r = $res->fetch_assoc()) {
        $ps = trim((string)$r['psono']);
        if (!isset($orders[$ps])) continue;
        $qty = (int)$r['quantity'];
        if ($qty <= 0) continue;
        $done = ($r['st'] === 'dispatched' || $r['hst'] === 'dispatched');
        $loading = !$done && (in_array($r['st'], ['readytoload', 'readytodispatch'], true) || in_array($r['hst'], ['readytoload', 'readytodispatch'], true));
        if (!$done && !$loading) continue;
        $O = &$orders[$ps];
        $O['hasInv'] = true;
        // Which product of the order: its order line, else its own product, else the only product
        $soi = (int)$r['original_soi_id'];
        $pid = '';
        if ($soi > 0 && isset($soiProduct[$soi]) && $soiProduct[$soi][0] === $ps) $pid = $soiProduct[$soi][1];
        if ($pid === '' || !isset($O['lines'][$pid])) $pid = trim((string)$r['productid']);
        if (!isset($O['lines'][$pid])) {
            if (count($O['lines']) === 1) {
                $pid = (string)array_key_first($O['lines']);
            } else {
                $O['lines'][$pid] = ['pid' => $pid, 'pname' => trim((string)$r['productname']), 'ordered' => 0,
                                     'lineDisp' => 0, 'disp' => 0, 'loading' => 0, 'due' => '', 'dueAll' => '', 'extra' => true];
            }
        }
        if ($done) {
            $O['lines'][$pid]['disp'] += $qty;
            $d = fo_date($r['idate']);
            if ($d > $O['last']) $O['last'] = $d;
        } else {
            $O['lines'][$pid]['loading'] += $qty;
        }
        unset($O);
    }

    // 4. Final rows
    $out = [];
    foreach ($orders as $O) {
        if (!$O['lines']) continue;
        $lines = [];
        foreach ($O['lines'] as $L) {
            // Orders with no invoice at all (old ones): the order line status says what went
            $disp = $O['hasInv'] ? $L['disp'] : $L['lineDisp'];
            if ($L['ordered'] <= 0 && $disp <= 0 && $L['loading'] <= 0) continue;
            $pl = $plantOf($L['pid'], $L['pname']);
            $lines[] = [
                'pid'     => $L['pid'],
                'crop'    => $pl['crop'],
                'variety' => $pl['variety'],
                'g'       => $pl['grafted'] ? 1 : 0,
                'name'    => $pl['name'] !== '' ? $pl['name'] : $L['pname'],
                'o'       => $L['ordered'],
                'd'       => $disp,
                'l'       => $L['loading'],
                'due'     => $L['due'] !== '' ? $L['due'] : $L['dueAll'],
                'x'       => !empty($L['extra']) ? 1 : 0,
            ];
        }
        if (!$lines) continue;
        usort($lines, fn($a, $b) => [$a['x'], $a['crop'], $a['variety']] <=> [$b['x'], $b['crop'], $b['variety']]);
        $out[] = [
            'no' => $O['no'], 'cid' => $O['cid'], 'client' => $O['client'], 'mobile' => $O['mobile'],
            'district' => $O['district'], 'state' => $O['state'], 'date' => $O['date'],
            'last' => $O['last'], 'ap' => $O['approval'] ? 1 : 0, 'lines' => $lines,
        ];
    }

    fo_json(['ok' => true, 'orders' => $out, 'today' => date('Y-m-d'),
             'admin' => fo_is_admin(), 'from' => $range['from'], 'to' => $range['to'], 'def' => fo_default_range()]);
} catch (Throwable $e) {
    fo_json(['ok' => false, 'message' => 'Could not load the report: ' . $e->getMessage()], 500);
}
