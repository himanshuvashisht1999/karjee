<?php
/**
 * Dispatch Management > Dispatch Register (dispatchmanagementsystem/register/). Read only.
 * Shared by the page (index.php) and its JSON (ajax/register_ajax.php).
 * Needs report/functions/stock_functions.php (os_products, os_live_row) loaded first.
 *
 * One row per plant (product) of every order, with how far it has gone on the way out:
 *
 *   Ordered     = sales order lines (krf_sales_order_items, tedit blank, not cancelled, box packing left out),
 *                 added up per order + product. Orders not confirmed yet (booking Draft / Pending approval /
 *                 Emergency sowing, no sales order) come from the booking lines.
 *   Allocated   = krf_readystock_allocation rows of the order + product that are still open
 *                 (status allocated / readytoload / blank): allocate_ordqty - dispatchqty.
 *   In loading  = invoice lines (sales_invoice_items) still readytoload / readytodispatch: sent to Crop Loading.
 *   Loaded      = trays with status Loaded / ReadyToDispatch for the order (dispd_agst_psono, else psono) and product:
 *                 scanned onto the vehicle, not dispatched yet.
 *   Dispatched  = invoice lines dispatched (item or invoice), or the order lines marked Dispatched / FullDispatch /
 *                 PartialDispatch, whichever is larger (same rule as Report > Sales Orders).
 *   Pending     = ordered - dispatched.
 *
 *   Stage (of the part still pending): Loaded, not gone > In crop loading > Allocated, not loaded > To allocate.
 *   All plants sent = Dispatched. Booking still Draft / Pending approval / Emergency sowing (a sales order is
 *   made at booking too) and nothing sent = Waiting confirmation.
 *   Due date    = order line confirmdeliverydate, else deliverydate (earliest of the lines still to send).
 *   Sent on     = last time a dispatched invoice line of the order + product was updated.
 *
 * Orders booked in the last DREG_MONTHS months are read.
 */

const DREG_MONTHS = 12;

/** Text with single spaces; '' when it is only question marks (Hindi saved into a latin1 column). */
function dreg_text($v): string
{
    $v = trim(preg_replace('/\s+/', ' ', (string)$v));
    return preg_match('/^[\s?]*$/', $v) ? '' : $v;
}

/** yyyy-mm-dd or '' */
function dreg_date($v): string
{
    $v = trim((string)$v);
    if ($v === '' || strpos($v, '0000-00-00') === 0) return '';
    return substr($v, 0, 10);
}

/** All rows of a query (throws on error). */
function dreg_rows(mysqli $db, string $sql): array
{
    $res = $db->query($sql);
    if ($res === false) throw new RuntimeException($db->error);
    $out = [];
    while ($r = $res->fetch_assoc()) $out[] = $r;
    $res->free();
    return $out;
}

/** SQL: not a box packing line. */
function dreg_not_box(string $a, string $pid, string $pname): string
{
    return "IFNULL({$a}.{$pid},'') <> 'BOX_PACKING' AND IFNULL({$a}.{$pname},'') NOT LIKE 'Box Packing%'";
}

/**
 * Every order line booked in the last DREG_MONTHS months (cancelled left out), with its stage.
 * @return array ['lines' => [...], 'from' => 'Y-m-d']
 */
function dreg_load(mysqli $db): array
{
    $from = date('Y-m-d', strtotime('-' . DREG_MONTHS . ' months'));
    $since = "p.created_at >= '{$from} 00:00:00'";
    $products = os_products($db);
    $plantOf = function (string $pid, string $name) use ($products): array {
        if (isset($products[$pid])) {
            $p = $products[$pid];
            return [$p['crop'], $p['variety'], $p['grafted'] ? 1 : 0];
        }
        $g = preg_match('/^grafted/i', trim($name)) ? 1 : 0;
        $n = preg_replace('/^(Non-?Grafted|Grafted)\s*-\s*/i', '', $name);
        if (preg_match('/^([^,]+),\s*([^(]+)/', $n, $m)) return [ucwords(strtolower(trim($m[1]))), strtoupper(trim($m[2])), $g];
        return ['Other', $name !== '' ? $name : ('Product ' . $pid), $g];
    };

    /* ---------- 1. Orders ---------- */
    $orders = [];
    foreach (dreg_rows($db, "SELECT p.psono, p.clientname, p.mobileno, p.districtname, p.statename, p.status, p.created_at,
                c.client_name AS cname, c.phones AS cmobile,
                so.sono, so.clientname AS soname, so.mobileno AS somobile, so.districtname AS sodist, so.statename AS sostate, so.status AS sost
            FROM krf_provisional_sales_order p
            LEFT JOIN krf_client_master c ON c.client_id = p.clientid
            LEFT JOIN krf_sales_order so ON so.psono = p.psono AND " . os_live_row('so') . "
            WHERE {$since} AND " . os_live_row('p') . "
            ORDER BY p.id") as $r) {
        $ps = trim((string)$r['psono']);
        if ($ps === '') continue;
        $cancel = strcasecmp(trim((string)$r['status']), 'Cancelled') === 0 || strcasecmp(trim((string)$r['sost']), 'Cancelled') === 0;
        if ($cancel) { unset($orders[$ps]); $orders[$ps] = null; continue; }
        if (array_key_exists($ps, $orders)) continue;
        $orders[$ps] = [
            'no' => $ps, 'so' => trim((string)$r['sono']), 'hasSo' => $r['sono'] !== null,
            'st' => strtolower(trim((string)$r['status'])),
            'name' => dreg_text($r['soname']) ?: (dreg_text($r['clientname']) ?: dreg_text($r['cname'])),
            'phone' => dreg_text($r['somobile']) ?: (dreg_text($r['mobileno']) ?: (preg_split('~[\s,/;]+~', trim((string)$r['cmobile']))[0] ?? '')),
            'place' => implode(', ', array_filter([dreg_text($r['sodist']) ?: dreg_text($r['districtname']), dreg_text($r['sostate']) ?: dreg_text($r['statename'])])),
            'booked' => dreg_date($r['created_at']),
            'lines' => [],
        ];
    }
    $orders = array_filter($orders);
    if (!$orders) return ['lines' => [], 'from' => $from];

    $blank = fn(string $pid, string $name) => ['pid' => $pid, 'name' => $name, 'q' => 0, 'a' => 0.0, 'due' => '', 'dueAll' => '',
        'lineDq' => 0, 'inv' => 0, 'invLoad' => 0, 'alloc' => 0, 'loaded' => 0, 'ltrays' => 0, 'sentOn' => '', 'first' => PHP_INT_MAX];

    /* ---------- 2. Sales order lines ---------- */
    $soiProduct = [];
    foreach (dreg_rows($db, "SELECT i.id, i.psono, i.product_id, i.product_name, i.quantity, IFNULL(i.amount,0) AS amount,
                LOWER(TRIM(IFNULL(i.status,''))) AS st, IFNULL(i.dispatchedqty,0) AS dq, i.deliverydate, i.confirmdeliverydate
            FROM krf_sales_order_items i
            JOIN krf_provisional_sales_order p ON p.psono = i.psono
            WHERE {$since} AND " . os_live_row('i') . " AND " . dreg_not_box('i', 'product_id', 'product_name') . "
            ORDER BY i.id") as $r) {
        $ps = trim((string)$r['psono']);
        if (!isset($orders[$ps]) || !$orders[$ps]['hasSo']) continue;
        $qty = (int)$r['quantity'];
        if (in_array($r['st'], ['cancelled', 'cancel'], true) || $qty <= 0) continue;
        $pid = trim((string)$r['product_id']);
        $O = &$orders[$ps];
        if (!isset($O['lines'][$pid])) $O['lines'][$pid] = $blank($pid, trim((string)$r['product_name']));
        $L = &$O['lines'][$pid];
        $L['first'] = min($L['first'], (int)$r['id']);
        $soiProduct[(int)$r['id']] = [$ps, $pid];
        $L['q'] += $qty;
        $L['a'] += (float)$r['amount'];
        $sent = in_array($r['st'], ['dispatched', 'fulldispatch', 'partialdispatch'], true);
        if ($sent) $L['lineDq'] += ((int)$r['dq'] > 0 ? min($qty, (int)$r['dq']) : $qty);
        $d = dreg_date($r['confirmdeliverydate']) ?: dreg_date($r['deliverydate']);
        if ($d !== '') {
            if (!$sent && ($L['due'] === '' || $d < $L['due'])) $L['due'] = $d;
            if ($d > $L['dueAll']) $L['dueAll'] = $d;
        }
        unset($L, $O);
    }

    /* ---------- 3. Booking lines: orders not confirmed yet ---------- */
    foreach (dreg_rows($db, "SELECT i.id, i.psono, i.product_id, i.product_name, i.quantity, IFNULL(i.amount,0) AS amount,
                LOWER(TRIM(IFNULL(i.status,''))) AS st, IFNULL(i.tedit,'') AS tedit, i.expecteddeliverydate
            FROM krf_provisional_sales_order_items i
            JOIN krf_provisional_sales_order p ON p.psono = i.psono
            WHERE {$since} AND " . dreg_not_box('i', 'product_id', 'product_name') . "
            ORDER BY i.id") as $r) {
        $ps = trim((string)$r['psono']);
        if (!isset($orders[$ps]) || $orders[$ps]['hasSo']) continue;
        // tedit is also used as a log here: only "Removed by" deletes a line
        if (stripos($r['tedit'], 'Removed by') === 0 || in_array($r['st'], ['cancelled', 'cancel'], true)) continue;
        $qty = max(0, (int)$r['quantity']);
        if ($qty <= 0) continue;
        $pid = trim((string)$r['product_id']);
        $O = &$orders[$ps];
        if (!isset($O['lines'][$pid])) $O['lines'][$pid] = $blank($pid, trim((string)$r['product_name']));
        $L = &$O['lines'][$pid];
        $L['first'] = min($L['first'], (int)$r['id']);
        $L['q'] += $qty;
        $L['a'] += (float)$r['amount'];
        $d = dreg_date($r['expecteddeliverydate']);
        if ($d !== '' && ($L['due'] === '' || $d < $L['due'])) $L['due'] = $d;
        unset($L, $O);
    }

    /** The line of the order a row belongs to: its own product, else the only plant of the order. */
    $lineKey = function (string $ps, string $pid) use (&$orders): string {
        if (isset($orders[$ps]['lines'][$pid])) return $pid;
        $keys = array_keys($orders[$ps]['lines'] ?? []);
        return count($keys) === 1 ? (string)$keys[0] : '';
    };

    /* ---------- 4. Invoices: dispatched and in crop loading ---------- */
    foreach (dreg_rows($db, "SELECT s.psono, s.productid, s.original_soi_id, s.quantity, s.updated_at,
                LOWER(IFNULL(s.status,'')) AS st, LOWER(IFNULL(h.status,'')) AS hst
            FROM sales_invoice_items s
            JOIN krf_provisional_sales_order p ON p.psono = s.psono
            LEFT JOIN sales_invoice h ON h.invoiceno = s.invoiceno
            WHERE {$since} AND IFNULL(s.is_box_packing,0) = 0 AND " . dreg_not_box('s', 'productid', 'productname') . "
              AND " . os_live_row('s') . "
              AND LOWER(IFNULL(s.status,'')) <> 'cancelled' AND LOWER(IFNULL(h.status,'')) <> 'cancelled'") as $r) {
        $ps = trim((string)$r['psono']);
        $qty = (int)$r['quantity'];
        if (!isset($orders[$ps]) || $qty <= 0) continue;
        $done = $r['st'] === 'dispatched' || $r['hst'] === 'dispatched';
        $loading = !$done && (in_array($r['st'], ['readytoload', 'readytodispatch'], true) || in_array($r['hst'], ['readytoload', 'readytodispatch'], true));
        if (!$done && !$loading) continue;
        $soi = (int)$r['original_soi_id'];
        $pid = ($soi > 0 && isset($soiProduct[$soi]) && $soiProduct[$soi][0] === $ps) ? $soiProduct[$soi][1] : $lineKey($ps, trim((string)$r['productid']));
        if ($pid === '') continue;
        $L = &$orders[$ps]['lines'][$pid];
        if ($done) {
            $L['inv'] += $qty;
            $d = dreg_date($r['updated_at']);
            if ($d > $L['sentOn']) $L['sentOn'] = $d;
        } else {
            $L['invLoad'] += $qty;
        }
        unset($L);
    }

    /* ---------- 5. Allocations still open ---------- */
    $psList = implode(',', array_map(fn($p) => "'" . $db->real_escape_string($p) . "'", array_keys($orders)));
    foreach (dreg_rows($db, "SELECT psono, productid, SUM(GREATEST(allocate_ordqty - IFNULL(dispatchqty,0), 0)) AS q
            FROM krf_readystock_allocation
            WHERE psono IN ($psList) AND IFNULL(tedit,'') = ''
              AND LOWER(TRIM(IFNULL(status,''))) IN ('allocated', 'readytoload', '')
            GROUP BY psono, productid") as $r) {
        $ps = trim((string)$r['psono']);
        $pid = $lineKey($ps, trim((string)$r['productid']));
        if ($pid !== '') $orders[$ps]['lines'][$pid]['alloc'] += (int)$r['q'];
    }

    /* ---------- 6. Trays loaded on the vehicle, not dispatched ---------- */
    foreach (dreg_rows($db, "SELECT COALESCE(NULLIF(dispd_agst_psono,''), psono) AS ps, productid, COUNT(*) AS trays, SUM(qtypertray) AS q
            FROM krf_polyhouse_plant_details
            WHERE status IN ('Loaded', 'ReadyToDispatch') AND IFNULL(tedit,'') = ''
              AND COALESCE(NULLIF(dispd_agst_psono,''), psono) IN ($psList)
            GROUP BY 1, 2") as $r) {
        $ps = trim((string)$r['ps']);
        $pid = $lineKey($ps, trim((string)$r['productid']));
        if ($pid === '') continue;
        $orders[$ps]['lines'][$pid]['loaded'] += (int)$r['q'];
        $orders[$ps]['lines'][$pid]['ltrays'] += (int)$r['trays'];
    }

    /* ---------- 7. One row per plant with its stage ---------- */
    $wait = ['draft' => 'Draft', 'pending approval' => 'Pending approval', 'emergency sowing' => 'Emergency sowing'];
    $out = [];
    foreach ($orders as $O) {
        $lines = $O['lines'];
        uasort($lines, fn($a, $b) => $a['first'] <=> $b['first']);
        foreach ($lines as $pid => $L) {
            if ($L['q'] <= 0) continue;
            [$crop, $variety, $g] = $plantOf((string)$pid, $L['name']);
            $sent = min($L['q'], max($L['inv'], $L['lineDq']));
            $pend = max(0, $L['q'] - $sent);
            // Provisional (not confirmed) orders are left out of the register (user, 2026-12-14)
            if (!$O['hasSo'] || (isset($wait[$O['st']]) && $sent <= 0)) continue;
            if ($pend <= 0) {
                $stage = 'sent'; $note = '';
            } elseif ($L['loaded'] > 0) {
                $stage = 'loaded'; $note = '';
            } elseif ($L['invLoad'] > 0) {
                $stage = 'loading'; $note = '';
            } elseif ($L['alloc'] > 0) {
                $stage = 'alloc'; $note = '';
            } else {
                $stage = 'new'; $note = '';
            }
            $out[] = [
                'no' => $O['no'], 'so' => $O['so'], 'name' => $O['name'], 'phone' => $O['phone'], 'place' => $O['place'],
                'booked' => $O['booked'], 'crop' => $crop, 'variety' => $variety, 'g' => $g,
                'due' => $L['due'] ?: $L['dueAll'], 'sentOn' => $L['sentOn'],
                'q' => $L['q'], 'alloc' => min($L['alloc'], $pend), 'loading' => min($L['invLoad'], $pend),
                'loaded' => min($L['loaded'], $pend), 'trays' => $L['ltrays'], 'sent' => $sent, 'pend' => $pend,
                'amt' => round($L['a'], 2), 'stage' => $stage, 'note' => $note,
            ];
        }
    }
    return ['lines' => $out, 'from' => $from];
}
