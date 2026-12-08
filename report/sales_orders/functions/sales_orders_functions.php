<?php
/**
 * Report > Sales Orders: shared by the page (index.php) and its JSON (ajax/sales_orders_ajax.php).
 * sor_load_orders() is also used by Report > Excel Order Check (report/excel_order_check/).
 * It needs report/functions/stock_functions.php (os_products, os_live_row) loaded first.
 */

/** Months of orders shown when the page opens (by booking date). */
const SOR_DEFAULT_MONTHS = 1;

/** Default booking date range: the last 1 month up to today, as ['from' => 'Y-m-d', 'to' => 'Y-m-d']. */
function sor_default_range(): array
{
    return [
        'from' => date('Y-m-d', strtotime('-' . SOR_DEFAULT_MONTHS . ' months')),
        'to'   => date('Y-m-d'),
    ];
}

/** Booking date range to use: the dates sent ('' = no limit on that side; missing or wrong = default). */
function sor_pick_range($from, $to): array
{
    $def = sor_default_range();
    $ok = function ($v, string $fallback): string {
        if ($v === null) return $fallback;
        $v = trim((string)$v);
        if ($v === '') return '';
        $d = DateTime::createFromFormat('Y-m-d', $v);
        return ($d && $d->format('Y-m-d') === $v) ? $v : $fallback;
    };
    $r = ['from' => $ok($from, $def['from']), 'to' => $ok($to, $def['to'])];
    if ($r['from'] !== '' && $r['to'] !== '' && $r['from'] > $r['to']) $r = ['from' => $r['to'], 'to' => $r['from']];
    return $r;
}

/** Text with single spaces; '' when it is only question marks (Hindi saved into a latin1 column). */
function sor_text($v): string
{
    $v = trim(preg_replace('/\s+/', ' ', (string)$v));
    return preg_match('/^[\s?]*$/', $v) ? '' : $v;
}

/** yyyy-mm-dd or '' */
function sor_date($v): string
{
    $v = trim((string)$v);
    if ($v === '' || strpos($v, '0000-00-00') === 0) return '';
    return substr($v, 0, 10);
}

/** SQL: not a box packing line (box packing is a charge, not a plant). */
function sor_not_box(string $a, string $pid, string $pname): string
{
    return "IFNULL({$a}.{$pid},'') <> 'BOX_PACKING' AND IFNULL({$a}.{$pname},'') NOT LIKE 'Box Packing%'";
}

/**
 * Every booked order in the booking date range, one entry per order with one line per plant. Read only.
 * Used by Report > Sales Orders and Report > Excel Order Check.
 *
 * One row per plant (product = crop + variety, grafted or not) of every booked order, ALL statuses.
 * An order with 2 crops of 2 varieties each gives 4 rows.
 *
 *   Orders        = krf_provisional_sales_order (the booking; every status: Draft, Pending Approval,
 *                   Emergency Sowing, Confirmed, Cancelled). Booking date = its created_at.
 *                   Only orders booked in the date range are read.
 *   Plant lines   = once confirmed, the sales order lines (krf_sales_order_items, tedit blank): they hold
 *                   later changes, delivery dates and the dispatch status. Before that (no sales order),
 *                   the booking lines (krf_provisional_sales_order_items).
 *                   Lines of one product are added up (a part dispatch splits a line in two).
 *                   Box packing lines are not plants and are left out.
 *   Cancelled row = the order is cancelled, or every line of that plant is cancelled / removed.
 *                   A cancelled sales order line may hold 0 plants: the booked quantity is shown then.
 *   Status        = Cancelled / Draft / Pending approval / Emergency sowing from the order. For a confirmed
 *                   order, plants dispatched = dispatched invoice lines (sales_invoice_items, item or invoice
 *                   'dispatched'), or the order lines marked Dispatched / FullDispatch / PartialDispatch,
 *                   whichever is larger: open sale counter invoices never update the order line, and some
 *                   old lines were dispatched without an invoice. dispatchedqty on the order line is not
 *                   reliable, so a part dispatch counts the invoice. All plants sent = Dispatched, some = Part dispatched,
 *                   invoice being loaded = Loading, order line allocated = Allocated, otherwise Confirmed.
 *   Amount        = line amount (quantity x rate after discount, as saved on the order); 0 with a full
 *                   discount = free plants ('free' flag).
 *
 * @param array $range ['from' => 'Y-m-d' or '', 'to' => 'Y-m-d' or ''] booking dates ('' = no limit)
 * @return array orders: [{no, sono, cid, client, mobile, date, time, lines: [{crop, variety, g, q, a, due, st, dq, free}]}]
 */
function sor_load_orders(mysqli $db, array $range): array
{
    $where = '1=1';
    if ($range['from'] !== '') $where .= " AND p.created_at >= '" . $db->real_escape_string($range['from']) . " 00:00:00'";
    if ($range['to'] !== '')   $where .= " AND p.created_at <= '" . $db->real_escape_string($range['to']) . " 23:59:59'";

    $products = os_products($db);
    $plantOf = function (string $pid, string $name) use ($products): array {
        if (isset($products[$pid])) {
            $p = $products[$pid];
            return ['crop' => $p['crop'], 'variety' => $p['variety'], 'g' => $p['grafted'] ? 1 : 0];
        }
        // Not in the product master: read "NonGrafted-Tomato, SAAHO (SAAHO)"
        $g = preg_match('/^grafted/i', trim($name)) ? 1 : 0;
        $n = preg_replace('/^(Non-?Grafted|Grafted)\s*-\s*/i', '', $name);
        if (preg_match('/^([^,]+),\s*([^(]+)/', $n, $m)) {
            return ['crop' => ucwords(strtolower(trim($m[1]))), 'variety' => strtoupper(trim($m[2])), 'g' => $g];
        }
        return ['crop' => 'Other', 'variety' => $name !== '' ? $name : ('Product ' . $pid), 'g' => $g];
    };

    // 1. Orders booked in the range (every status) + their sales order, if confirmed
    $orders = [];
    $res = $db->query("SELECT p.psono, p.clientid, p.clientname, p.mobileno, p.status, p.created_at, p.expecteddelivery,
                                   c.client_name AS cname, c.phones AS cmobile,
                                   so.sono, so.status AS sostatus
                            FROM krf_provisional_sales_order p
                            LEFT JOIN krf_client_master c ON c.client_id = p.clientid
                            LEFT JOIN krf_sales_order so ON so.psono = p.psono AND " . os_live_row('so') . "
                            WHERE {$where}
                            ORDER BY p.created_at DESC, p.id DESC");
    if (!$res) throw new Exception('Orders: ' . $db->error);
    while ($r = $res->fetch_assoc()) {
        $ps = trim((string)$r['psono']);
        if ($ps === '' || isset($orders[$ps])) continue;
        $orders[$ps] = [
            'no'     => $ps,
            'sono'   => trim((string)$r['sono']),
            'hasSo'  => $r['sono'] !== null,
            'cid'    => trim((string)$r['clientid']),
            'client' => sor_text($r['clientname']) ?: (sor_text($r['cname']) ?: trim((string)$r['clientid'])),
            // the client master may hold several numbers: take the first
            'mobile' => trim((string)$r['mobileno']) ?: (preg_split('~[\s,/;]+~', trim((string)$r['cmobile']))[0] ?? ''),
            'date'   => sor_date($r['created_at']),
            'time'   => (string)$r['created_at'],
            'due'    => sor_date($r['expecteddelivery']),
            'st'     => trim((string)$r['status']),
            'sost'   => trim((string)$r['sostatus']),
            'so'     => [],   // product id => sales order lines summed
            'pv'     => [],   // product id => booking lines summed
        ];
    }

    $blankPart = function (string $pid, string $name): array {
        return ['pid' => $pid, 'name' => $name, 'q' => 0, 'a' => 0.0, 'disc' => 0.0, 'n' => 0, 'disp' => 0, 'dq' => 0,
                'load' => 0, 'alloc' => 0, 'inv' => 0, 'invLoad' => 0, 'due' => '', 'dueAll' => '',
                'cq' => 0, 'ca' => 0.0, 'cn' => 0, 'rq' => 0, 'ra' => 0.0, 'rid' => 0, 'rdue' => '', 'first' => PHP_INT_MAX];
    };

    if ($orders) {
        // 2. Sales order lines (confirmed orders)
        $soiProduct = [];   // sales order line id => [psono, product id] (to place invoice lines)
        $res = $db->query("SELECT i.id, i.psono, i.product_id, i.product_name, i.quantity, IFNULL(i.amount,0) AS amount,
                                       IFNULL(i.discount_amount,0) AS disc,
                                       LOWER(TRIM(IFNULL(i.status,''))) AS st, IFNULL(i.dispatchedqty,0) AS dq, i.deliverydate
                                FROM krf_sales_order_items i
                                JOIN krf_provisional_sales_order p ON p.psono = i.psono
                                WHERE {$where} AND " . os_live_row('i') . " AND " . sor_not_box('i', 'product_id', 'product_name') . "
                                ORDER BY i.id");
        if (!$res) throw new Exception('Sales order lines: ' . $db->error);
        while ($r = $res->fetch_assoc()) {
            $ps = trim((string)$r['psono']);
            if (!isset($orders[$ps]) || !$orders[$ps]['hasSo']) continue;
            $pid = trim((string)$r['product_id']);
            if (!isset($orders[$ps]['so'][$pid])) $orders[$ps]['so'][$pid] = $blankPart($pid, trim((string)$r['product_name']));
            $L = &$orders[$ps]['so'][$pid];
            $L['first'] = min($L['first'], (int)$r['id']);
            $soiProduct[(int)$r['id']] = [$ps, $pid];
            $qty = (int)$r['quantity'];
            $st = $r['st'];
            $d = sor_date($r['deliverydate']);
            if ($st === 'cancelled' || $st === 'cancel' || $qty <= 0) {
                $L['cq'] += max(0, $qty); $L['ca'] += (float)$r['amount']; $L['cn']++;
                if ($d !== '' && $d > $L['rdue']) $L['rdue'] = $d;
            } else {
                $L['q'] += $qty; $L['a'] += (float)$r['amount']; $L['disc'] += (float)$r['disc']; $L['n']++;
                // line status: used for the dispatch only when the order has no invoice (old orders)
                $sent = in_array($st, ['dispatched', 'fulldispatch', 'partialdispatch'], true);
                if ($sent) { $L['disp']++; $L['dq'] += ((int)$r['dq'] > 0 ? min($qty, (int)$r['dq']) : $qty); }
                elseif ($st === 'readytoload') $L['load']++;
                elseif ($st === 'allocated' || $st === 'partial allocated') $L['alloc']++;
                if ($d !== '') {
                    if (!$sent && ($L['due'] === '' || $d < $L['due'])) $L['due'] = $d;   // earliest still to send
                    if ($d > $L['dueAll']) $L['dueAll'] = $d;
                }
            }
            unset($L);
        }

        // 2b. Invoice lines: what left the farm (dispatched) and what is being loaded now (same rule as Farmer Orders & Dispatch)
        $res = $db->query("SELECT s.psono, s.productid, s.original_soi_id, s.quantity,
                                       LOWER(IFNULL(s.status,'')) AS st, LOWER(IFNULL(h.status,'')) AS hst
                                FROM sales_invoice_items s
                                JOIN krf_provisional_sales_order p ON p.psono = s.psono
                                LEFT JOIN sales_invoice h ON h.invoiceno = s.invoiceno
                                WHERE {$where} AND IFNULL(s.is_box_packing,0) = 0 AND " . sor_not_box('s', 'productid', 'productname') . "
                                  AND " . os_live_row('s') . "
                                  AND LOWER(IFNULL(s.status,'')) <> 'cancelled' AND LOWER(IFNULL(h.status,'')) <> 'cancelled'");
        if (!$res) throw new Exception('Invoices: ' . $db->error);
        while ($r = $res->fetch_assoc()) {
            $ps = trim((string)$r['psono']);
            $qty = (int)$r['quantity'];
            if (!isset($orders[$ps]) || !$orders[$ps]['hasSo'] || $qty <= 0) continue;
            $done = ($r['st'] === 'dispatched' || $r['hst'] === 'dispatched');
            $loading = !$done && (in_array($r['st'], ['readytoload', 'readytodispatch'], true) || in_array($r['hst'], ['readytoload', 'readytodispatch'], true));
            if (!$done && !$loading) continue;
            $O = &$orders[$ps];
            // Which plant of the order: its order line, else its own product, else the only plant still on the order
            $soi = (int)$r['original_soi_id'];
            $pid = ($soi > 0 && isset($soiProduct[$soi]) && $soiProduct[$soi][0] === $ps) ? $soiProduct[$soi][1] : '';
            if ($pid === '' || empty($O['so'][$pid]['n'])) $pid = trim((string)$r['productid']);
            if (empty($O['so'][$pid]['n'])) {
                $live = array_keys(array_filter($O['so'], fn($x) => $x['n'] > 0));
                $pid = count($live) === 1 ? (string)$live[0] : '';
            }
            if ($pid !== '') {
                if ($done) $O['so'][$pid]['inv'] += $qty; else $O['so'][$pid]['invLoad'] += $qty;
            }
            unset($O);
        }

        // 3. Booking lines (orders not confirmed yet, and the booked quantity of cancelled lines)
        $res = $db->query("SELECT i.id, i.psono, i.product_id, i.product_name, i.quantity, IFNULL(i.amount,0) AS amount,
                                       IFNULL(i.discount_amount,0) AS disc,
                                       LOWER(TRIM(IFNULL(i.status,''))) AS st, IFNULL(i.tedit,'') AS tedit, i.expecteddeliverydate
                                FROM krf_provisional_sales_order_items i
                                JOIN krf_provisional_sales_order p ON p.psono = i.psono
                                WHERE {$where} AND " . sor_not_box('i', 'product_id', 'product_name') . "
                                ORDER BY i.id");
        if (!$res) throw new Exception('Booking lines: ' . $db->error);
        while ($r = $res->fetch_assoc()) {
            $ps = trim((string)$r['psono']);
            if (!isset($orders[$ps])) continue;
            $pid = trim((string)$r['product_id']);
            if (!isset($orders[$ps]['pv'][$pid])) $orders[$ps]['pv'][$pid] = $blankPart($pid, trim((string)$r['product_name']));
            $L = &$orders[$ps]['pv'][$pid];
            $L['first'] = min($L['first'], (int)$r['id']);
            $qty = max(0, (int)$r['quantity']);
            $d = sor_date($r['expecteddeliverydate']);
            // tedit here is also used as a log ("Rejection undone ...", "Reallocated ..."): only "Removed by" deletes a line
            $removed = stripos($r['tedit'], 'Removed by') === 0;
            if ($removed) {
                if ((int)$r['id'] > $L['rid']) { $L['rid'] = (int)$r['id']; $L['rq'] = $qty; $L['ra'] = (float)$r['amount']; }
                if ($d !== '' && $d > $L['rdue']) $L['rdue'] = $d;
            } elseif ($r['st'] === 'cancelled' || $r['st'] === 'cancel') {
                $L['cq'] += $qty; $L['ca'] += (float)$r['amount']; $L['cn']++;
                if ($d !== '' && $d > $L['rdue']) $L['rdue'] = $d;
            } else {
                $L['q'] += $qty; $L['a'] += (float)$r['amount']; $L['disc'] += (float)$r['disc']; $L['n']++;
                if ($d !== '' && ($L['due'] === '' || $d < $L['due'])) $L['due'] = $d;
                if ($d > $L['dueAll']) $L['dueAll'] = $d;
            }
            unset($L);
        }
    }

    // 4. One row per plant of each order
    $ORDER_ST = ['draft' => 'Draft', 'pending approval' => 'Pending approval', 'emergency sowing' => 'Emergency sowing'];
    $out = [];
    foreach ($orders as $O) {
        $orderCancelled = strcasecmp($O['st'], 'Cancelled') === 0 || strcasecmp($O['sost'], 'Cancelled') === 0;
        $orderSt = $ORDER_ST[strtolower($O['st'])] ?? '';
        $src = $O['hasSo'] ? $O['so'] : $O['pv'];
        // A plant only on the booking (never reached the sales order) is shown as cancelled
        if ($O['hasSo']) {
            foreach ($O['pv'] as $pid => $P) {
                if (!isset($src[$pid])) { $P['q'] = 0; $P['n'] = 0; $src[$pid] = $P; }
            }
        }
        uasort($src, fn($a, $b) => $a['first'] <=> $b['first']);   // order in which the plants were booked
        $lines = [];
        foreach ($src as $pid => $L) {
            $P = $O['pv'][$pid] ?? null;
            $live = $L['n'] > 0;
            $sentQty = 0;
            if ($live && !$orderCancelled) {
                $qty = $L['q']; $amt = $L['a'];
                $due = $L['due'] !== '' ? $L['due'] : $L['dueAll'];
                // Plants dispatched: the larger of dispatched invoices and order lines marked dispatched
                // (open sale counter invoices never update the order line; some old lines were dispatched without an invoice)
                $sentQty = min($qty, max($L['inv'], $L['dq']));
                $loadQty = $L['invLoad'] + $L['load'];
                if ($orderSt !== '') {
                    $st = $orderSt;
                } elseif (!$O['hasSo']) {
                    $st = 'Confirmed';
                } elseif ($sentQty >= $qty) {
                    $st = 'Dispatched';
                } elseif ($sentQty > 0) {
                    $st = 'Part dispatched';
                } elseif ($loadQty > 0) {
                    $st = 'Loading';
                } elseif ($L['alloc'] > 0) {
                    $st = 'Allocated';
                } else {
                    $st = 'Confirmed';
                }
            } else {
                // Cancelled: the plants that were on the order (0 on a cancelled sales order line = take the booking)
                $st = 'Cancelled';
                if ($live) { $qty = $L['q']; $amt = $L['a']; }
                elseif ($L['cq'] > 0) { $qty = $L['cq']; $amt = $L['ca']; }
                elseif ($P && $P['q'] > 0) { $qty = $P['q']; $amt = $P['a']; }
                elseif ($P && $P['cq'] > 0) { $qty = $P['cq']; $amt = $P['ca']; }
                elseif ($P && $P['rq'] > 0) { $qty = $P['rq']; $amt = $P['ra']; }
                else { $qty = $L['rq']; $amt = $L['ra']; }
                $due = $L['due'] ?: ($L['dueAll'] ?: ($L['rdue'] ?: ($P ? ($P['due'] ?: $P['rdue']) : '')));
            }
            if ($qty <= 0 && $st === 'Cancelled' && $amt <= 0) continue;   // nothing to show
            $pl = $plantOf((string)$pid, $L['name']);
            $lines[] = [
                'crop' => $pl['crop'], 'variety' => $pl['variety'], 'g' => $pl['g'],
                'q'    => $qty, 'a' => round($amt, 2), 'due' => $due ?: $O['due'],
                'st'   => $st, 'dq' => $st === 'Part dispatched' ? $sentQty : 0,
                // amount 0 because of a full discount (free plants)
                'free' => ($st !== 'Cancelled' && $qty > 0 && abs($amt) < 0.005 && $L['disc'] > 0) ? 1 : 0,
            ];
        }
        if (!$lines) continue;
        $out[] = [
            'no' => $O['no'], 'sono' => $O['sono'], 'cid' => $O['cid'], 'client' => $O['client'],
            'mobile' => $O['mobile'], 'date' => $O['date'], 'time' => substr($O['time'], 11, 5), 'lines' => $lines,
        ];
    }

    return $out;
}
