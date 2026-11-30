<?php
/**
 * Order-level payment balance (one provisional order dispatched in several invoices).
 *
 * Payments are recorded against the order (psono / sono), not against one invoice. When an order
 * is dispatched in parts, every saved invoice uses up the order's payments first-in-first-out:
 * the oldest payment pays the oldest invoice. So the money left for the invoice being prepared is
 *     all order payments - what the earlier saved invoices already used.
 * Without this, each invoice counted the full advance again (KF-PS-01974: ₹5,000 counted on both
 * KF/26-27/818 for ₹1,000 and KF/26-27/819 for ₹7,800).
 */

if (!function_exists('ob_invoice_amount')) {

    function ob_invoice_amount(array $inv): float
    {
        $p = (float)($inv['payableamount'] ?? 0);
        return $p > 0 ? $p : (float)($inv['invoiceamount'] ?? 0);
    }

    /** Saved, not cancelled invoices of an order, oldest first. */
    function ob_saved_invoices(mysqli $db, string $psono, string $sono = ''): array
    {
        if ($psono === '' && $sono === '') return [];
        $sql = "SELECT id, invoiceno, invoicedate, payableamount, invoiceamount, status
                FROM sales_invoice
                WHERE " . ($psono !== '' ? 'psono = ?' : 'sono = ?') . "
                  AND LOWER(IFNULL(status, '')) <> 'cancelled' AND (tedit IS NULL OR tedit = '')
                ORDER BY id ASC";
        $stmt = $db->prepare($sql);
        if (!$stmt) return [];
        $key = $psono !== '' ? $psono : $sono;
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    /**
     * Saved invoices that come before the invoice being prepared / viewed.
     * A new (not yet saved) invoice comes after all saved ones; a saved invoice comes after the ones saved before it.
     */
    function ob_earlier_invoices(mysqli $db, string $psono, string $sono, string $currentInvoiceNo): array
    {
        $all = ob_saved_invoices($db, $psono, $sono);
        $currentId = 0;
        foreach ($all as $inv) {
            if ($currentInvoiceNo !== '' && (string)$inv['invoiceno'] === $currentInvoiceNo) { $currentId = (int)$inv['id']; break; }
        }
        $out = [];
        foreach ($all as $inv) {
            if ($currentInvoiceNo !== '' && (string)$inv['invoiceno'] === $currentInvoiceNo) continue;
            if ($currentId > 0 && (int)$inv['id'] > $currentId) continue;
            $out[] = $inv;
        }
        return $out;
    }

    /**
     * Lets the earlier invoices use the payments, oldest payment first.
     * $payments: rows with advanceamount and otherdiscount, already sorted oldest first. Each row gets
     * 'used_by_earlier_invoices' (amount of that payment already used) and 'used_by_invoices' (invoice numbers).
     * Returns ['used' => total used, 'invoices' => [[invoiceno, amount, covered]]].
     */
    function ob_apply_earlier_invoices(array $earlierInvoices, array &$payments): array
    {
        $left = [];
        foreach ($payments as $i => $p) {
            $payments[$i]['used_by_earlier_invoices'] = 0.0;
            $payments[$i]['used_by_invoices'] = [];
            $left[$i] = round((float)($p['advanceamount'] ?? 0) + (float)($p['otherdiscount'] ?? 0), 2);
        }
        $used = 0.0;
        $list = [];
        foreach ($earlierInvoices as $inv) {
            $need = round(ob_invoice_amount($inv), 2);
            $covered = 0.0;
            foreach ($left as $i => $amt) {
                if ($need <= 0.009) break;
                if ($amt <= 0.009) continue;
                $take = min($amt, $need);
                $left[$i] = round($amt - $take, 2);
                $need = round($need - $take, 2);
                $covered += $take;
                $payments[$i]['used_by_earlier_invoices'] = round($payments[$i]['used_by_earlier_invoices'] + $take, 2);
                $payments[$i]['used_by_invoices'][] = (string)$inv['invoiceno'];
            }
            $used += $covered;
            $list[] = ['invoiceno' => (string)$inv['invoiceno'], 'amount' => round(ob_invoice_amount($inv), 2), 'covered' => round($covered, 2)];
        }
        return ['used' => round($used, 2), 'invoices' => $list];
    }

    /** Plant amount of an order not yet billed in any saved invoice (box packing excluded on both sides). */
    function ob_unbilled_items_amount(mysqli $db, string $psono, array $savedInvoices): float
    {
        if ($psono === '') return 0.0;
        $e = $db->real_escape_string($psono);
        $soTot = 0.0;
        $q = $db->query("SELECT IFNULL(SUM(COALESCE(NULLIF(amount, 0), taxableamount, quantity * rate)), 0) AS t
                         FROM krf_sales_order_items
                         WHERE psono = '{$e}' AND LOWER(IFNULL(status, '')) NOT IN ('cancelled', 'cancel', 'deleted', 'removed')
                           AND product_id <> 'BOX_PACKING' AND (tedit IS NULL OR tedit = '')");
        if ($q && $r = $q->fetch_assoc()) $soTot = (float)$r['t'];
        $billed = 0.0;
        $ids = array_map('intval', array_column($savedInvoices, 'id'));
        if ($ids) {
            $q = $db->query("SELECT IFNULL(SUM(COALESCE(NULLIF(amount, 0), taxableamount, quantity * rate)), 0) AS t
                             FROM sales_invoice_items
                             WHERE invoice_id IN (" . implode(',', $ids) . ") AND LOWER(IFNULL(status, '')) <> 'cancelled' AND productid <> 'BOX_PACKING' AND (tedit IS NULL OR tedit = '')");
            if ($q && $r = $q->fetch_assoc()) $billed = (float)$r['t'];
        }
        return round(max(0.0, $soTot - $billed), 2);
    }
}
