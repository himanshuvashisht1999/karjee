<?php
/**
 * Procurement > Purchase return (goods sent back to the vendor), always against a posted GRN.
 * Tables: karjeefarm.proc_return, proc_return_items; updates proc_grn_items.returned_qty and proc_po_items.returned_qty;
 * stock leaves the GRN's location: inventory_stock_location + inventory_transactions_log (reference_type PROC_RETURN).
 *
 * Rules:
 *   - Return quantity of a line cannot be more than (accepted - already returned) on that GRN line.
 *   - The stock must still be at the GRN's location.
 *   - A return does not reopen the PO's pending quantity; it is settled with the vendor by debit note.
 *   - Cancelling a return puts the stock back.
 */
require_once dirname(__DIR__) . '/includes/ajax_boot.php';

try {
    switch ($action) {
        case 'open_grns':
            proc_ok(ret_open_grns($krf));
        case 'grn':
            proc_ok(ret_grn($krf, $hrm, (int) proc_post('grn_id')));
        case 'save':
            $r = ret_save($krf, $hrm);
            proc_ok($r, "Return {$r['return_no']} saved. Goods taken out of stock.");
        case 'list':
            proc_ok(ret_list($krf, $hrm));
        case 'cancel':
            $no = ret_cancel($krf, (int) proc_post('return_id'), proc_post('reason'));
            proc_ok([], "Return {$no} cancelled. Stock put back.");
        default:
            proc_fail('Unknown action.');
    }
} catch (Throwable $e) {
    proc_fail($e->getMessage());
}

/* ------------------------------------------------------------------ */

/** Posted GRNs that still have goods that can be returned. */
function ret_open_grns(mysqli $krf): array
{
    $rows = proc_rows($krf,
        "SELECT g.grn_id, g.grn_no, g.grn_date, g.vendor_invoice_no, p.po_no, p.vendor_name,
                SUM(GREATEST(i.accepted_qty - i.returned_qty, 0)) AS returnable
         FROM proc_grn g JOIN proc_po p ON p.po_id = g.po_id JOIN proc_grn_items i ON i.grn_id = g.grn_id
         WHERE g.status = 'Posted'
         GROUP BY g.grn_id HAVING returnable > 0
         ORDER BY g.grn_date DESC, g.grn_id DESC");
    foreach ($rows as &$r) {
        $r['grn_id'] = (int) $r['grn_id'];
        $r['returnable'] = (float) $r['returnable'];
    }
    return $rows;
}

/** One GRN with its lines and returnable quantity, for the return form. */
function ret_grn(mysqli $krf, mysqli $hrm, int $grnId): array
{
    $g = proc_row($krf,
        "SELECT g.grn_id, g.grn_no, g.grn_date, g.location_id, g.vendor_invoice_no, g.status, g.po_id,
                p.po_no, p.vendor_name, p.vendor_gstno, COALESCE(g.tax_type, p.tax_type) AS tax_type
         FROM proc_grn g JOIN proc_po p ON p.po_id = g.po_id WHERE g.grn_id = ?", 'i', [$grnId]);
    if (!$g) {
        throw new Exception('Receipt not found.');
    }
    if ($g['status'] !== 'Posted') {
        throw new Exception("Receipt {$g['grn_no']} is " . strtolower(proc_status_text($g['status'])) . "; goods cannot be returned from it.");
    }
    $lines = [];
    foreach (proc_rows($krf,
        "SELECT gi.grn_item_id, gi.item_id, gi.accepted_qty, gi.returned_qty, gi.conversion_factor, gi.batch_no,
                pi.item_name, pi.unit_name, gi.rate, pi.discount_pct, gi.gst_pct, m.base_uom, gi.taxable_amount, gi.discount_amount
         FROM proc_grn_items gi JOIN proc_po_items pi ON pi.po_item_id = gi.po_item_id
         LEFT JOIN inventory_purchase_item_master m ON m.item_id = gi.item_id
         WHERE gi.grn_id = ? AND gi.accepted_qty > 0 ORDER BY pi.line_no, gi.grn_item_id", 'i', [$grnId]) as $l) {
        $stock = proc_row($krf, "SELECT quantity FROM inventory_stock_location WHERE seed_id = ? AND location_id = ?",
            'ii', [(int) $l['item_id'], (int) $g['location_id']]);
        $lines[] = [
            'grn_item_id' => (int) $l['grn_item_id'],
            'item_name'   => $l['item_name'],
            'unit'        => $l['unit_name'],
            'base_uom'    => $l['base_uom'] ?: $l['unit_name'],
            'conversion'  => (float) $l['conversion_factor'],
            'batch'       => $l['batch_no'] ?? '',
            'accepted'    => (float) $l['accepted_qty'],
            'returned'    => (float) $l['returned_qty'],
            'returnable'  => max(0, round((float) $l['accepted_qty'] - (float) $l['returned_qty'], 3)),
            'stock_base'  => $stock ? (float) $stock['quantity'] : 0.0,
            'rate'        => (float) $l['rate'],
            'disc_pct'    => (float) $l['discount_pct'],
            'gst_pct'     => (float) $l['gst_pct'],
            'disc_ratio'  => (float) $l['taxable_amount'] > 0 ? round((float) $l['discount_amount'] / (float) $l['taxable_amount'], 6) : 0,   // receipt discount share
        ];
    }
    $locs = proc_locations($hrm);
    $g['grn_id'] = (int) $g['grn_id'];
    $g['location'] = $locs[(int) $g['location_id']] ?? '';
    $g['lines'] = $lines;
    $g['today'] = date('Y-m-d');
    return $g;
}

function ret_valid_date(string $d): bool
{
    return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);
}

function ret_save(mysqli $krf, mysqli $hrm): array
{
    $grnId = (int) proc_post('grn_id', 0);
    $date = proc_post('return_date');
    $reason = mb_substr(proc_post('reason'), 0, 500);
    $debitNote = mb_substr(proc_post('debit_note_no'), 0, 60);
    $remarks = proc_post('remarks');
    $projectid = (int) proc_post('projectid', 0);
    $user = proc_user();

    if (!ret_valid_date($date)) {
        throw new Exception('Please enter the return date.');
    }
    if ($date > date('Y-m-d')) {
        throw new Exception('Return date cannot be in the future.');
    }
    if ($reason === '') {
        throw new Exception('Please give the reason for the return.');
    }

    $krf->begin_transaction();
    try {
        $g = proc_row($krf, "SELECT * FROM proc_grn WHERE grn_id = ? FOR UPDATE", 'i', [$grnId]);
        if (!$g) {
            throw new Exception('Receipt not found.');
        }
        if ($g['status'] !== 'Posted') {
            throw new Exception("Receipt {$g['grn_no']} is " . strtolower(proc_status_text($g['status'])) . "; goods cannot be returned from it.");
        }
        if ($date < $g['grn_date']) {
            throw new Exception('Return date cannot be before the date it was received (' . date('d-m-Y', strtotime($g['grn_date'])) . ').');
        }
        $po = proc_row($krf, "SELECT po_id, po_no, tax_type FROM proc_po WHERE po_id = ?", 'i', [(int) $g['po_id']]);
        $inter = ($g['tax_type'] ?: $po['tax_type']) === 'INTER';   // as on the receipt

        $grnLines = [];
        foreach (proc_rows($krf,
            "SELECT gi.*, pi.item_name, pi.unit_name, gi.rate AS po_rate, pi.discount_pct, gi.gst_pct AS po_gst
             FROM proc_grn_items gi JOIN proc_po_items pi ON pi.po_item_id = gi.po_item_id
             WHERE gi.grn_id = ? FOR UPDATE", 'i', [$grnId]) as $l) {
            $grnLines[(int) $l['grn_item_id']] = $l;
        }

        // Lines: r_grn_item[], r_qty[], r_reason[]
        $lines = [];
        $usedNow = [];
        foreach ((array) ($_POST['r_grn_item'] ?? []) as $k => $gid) {
            $gid = (int) $gid;
            $l = $grnLines[$gid] ?? null;
            if (!$l) {
                throw new Exception('A line does not belong to this delivery.');
            }
            $qty = round((float) ($_POST['r_qty'][$k] ?? 0), 3);
            if ($qty == 0.0) {
                continue;
            }
            $name = $l['item_name'];
            if ($qty < 0) {
                throw new Exception("{$name}: quantity cannot be negative.");
            }
            // The same line can be sent twice: count what this return already takes from it
            $used = $usedNow[$gid] ?? 0.0;
            $left = round((float) $l['accepted_qty'] - (float) $l['returned_qty'] - $used, 3);
            $usedNow[$gid] = $used + $qty;
            if ($qty > $left + 0.0005) {
                throw new Exception("{$name}: only " . proc_qty($left) . " {$l['unit_name']} can be returned from this delivery.");
            }
            $calc = proc_calc_line($qty, (float) $l['po_rate'], (float) $l['discount_pct'], (float) $l['po_gst'], $inter);
            // The receipt had a discount on the whole bill: take this line's share off the returned value too
            if ((float) $l['discount_amount'] > 0 && (float) $l['taxable_amount'] > 0) {
                $net = round($calc['taxable'] * (1 - (float) $l['discount_amount'] / (float) $l['taxable_amount']), 2);
                $calc = ret_line_from_taxable($net, (float) $l['po_gst'], $inter) + $calc;
            }
            $lines[] = [
                'grn_item_id' => $gid, 'po_item_id' => (int) $l['po_item_id'], 'item_id' => (int) $l['item_id'], 'seed_id' => $l['seed_id'],
                'item_name' => $name, 'conv' => (float) $l['conversion_factor'], 'qty' => $qty,
                'base' => round($qty * (float) $l['conversion_factor'], 3), 'rate' => (float) $l['po_rate'], 'gst_pct' => (float) $l['po_gst'],
                'hsn' => (string) ($l['hsn_code'] ?? ''),
                'reason' => mb_substr(trim((string) ($_POST['r_reason'][$k] ?? '')), 0, 300),
            ] + $calc;
        }
        if (!$lines) {
            throw new Exception('Please enter the quantity to return for at least one item.');
        }

        $taxable = $gst = $cgst = $sgst = $igst = 0.0;
        foreach ($lines as $l) {
            $taxable = round($taxable + $l['taxable'], 2);
            $cgst = round($cgst + $l['cgst'], 2);
            $sgst = round($sgst + $l['sgst'], 2);
            $igst = round($igst + $l['igst'], 2);
        }
        $gst = round($cgst + $sgst + $igst, 2);
        $total = round($taxable + $gst, 2);

        $no = proc_next_doc_no($krf, 'PRN', $date);
        $stmt = proc_exec($krf,
            "INSERT INTO proc_return (return_no, projectid, grn_id, po_id, vendor_paytoid, location_id, return_date, reason, debit_note_no,
                    status, taxable_amount, gst_amount, cgst_amount, sgst_amount, igst_amount, total_amount, remarks, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Posted', ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            'siiiiisss' . 'dddddd' . 'ss',
            [$no, $projectid, $grnId, (int) $g['po_id'], (int) $g['vendor_paytoid'], (int) $g['location_id'], $date, $reason, $debitNote,
             $taxable, $gst, $cgst, $sgst, $igst, $total, $remarks, $user]);
        $retId = (int) $stmt->insert_id;
        $stmt->close();

        foreach ($lines as $l) {
            proc_exec($krf,
                "INSERT INTO proc_return_items (return_id, grn_item_id, po_item_id, item_id, seed_id, unit_id, conversion_factor, qty, base_qty,
                        rate, taxable_amount, gst_pct, cgst_amount, sgst_amount, igst_amount, gst_amount, line_total, reason, hsn_code)
                 VALUES (?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                'iiiis' . 'ddddddddddd' . 'ss',
                [$retId, $l['grn_item_id'], $l['po_item_id'], $l['item_id'], $l['seed_id'], $l['conv'], $l['qty'], $l['base'],
                 $l['rate'], $l['taxable'], $l['gst_pct'], $l['cgst'], $l['sgst'], $l['igst'], $l['gst'], $l['total'], $l['reason'], $l['hsn']]);
            proc_exec($krf, "UPDATE proc_grn_items SET returned_qty = returned_qty + ? WHERE grn_item_id = ?", 'di', [$l['qty'], $l['grn_item_id']]);
            proc_exec($krf, "UPDATE proc_po_items SET returned_qty = returned_qty + ? WHERE po_item_id = ?", 'di', [$l['qty'], $l['po_item_id']]);
            proc_stock_move($krf, $l['item_id'], (int) $g['location_id'], -$l['base'], 'PROC_RETURN', $retId,
                "Return {$no} to vendor, from {$g['grn_no']}: {$reason}");
        }

        proc_history($krf, 'PRN', $retId, $no, 'RETURNED',
            count($lines) . " item(s) from {$g['grn_no']}, value Rs " . number_format($total, 2) . ". Reason: {$reason}", (int) $g['po_id']);
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return ['return_id' => $retId, 'return_no' => $no];
}

function ret_list(mysqli $krf, mysqli $hrm): array
{
    $where = ['1=1'];
    $types = '';
    $params = [];
    foreach (['from' => '>=', 'to' => '<='] as $f => $op) {
        $v = proc_post($f);
        if ($v !== '' && ret_valid_date($v)) {
            $where[] = "r.return_date {$op} ?";
            $types .= 's';
            $params[] = $v;
        }
    }
    $rows = proc_rows($krf,
        "SELECT r.return_id, r.return_no, r.return_date, r.grn_id, g.grn_no, r.po_id, p.po_no, p.vendor_name, r.location_id,
                r.reason, r.debit_note_no, r.status, r.total_amount, r.created_by, COUNT(i.return_item_id) AS line_count
         FROM proc_return r JOIN proc_grn g ON g.grn_id = r.grn_id JOIN proc_po p ON p.po_id = r.po_id
         LEFT JOIN proc_return_items i ON i.return_id = r.return_id
         WHERE " . implode(' AND ', $where) . "
         GROUP BY r.return_id ORDER BY r.return_date DESC, r.return_id DESC", $types, $params);
    $locs = proc_locations($hrm);
    foreach ($rows as &$r) {
        foreach (['return_id', 'grn_id', 'po_id'] as $c) {
            $r[$c] = (int) $r[$c];
        }
        $r['total_amount'] = (float) $r['total_amount'];
        $r['lines'] = (int) $r['line_count'];
        $r['location'] = $locs[(int) $r['location_id']] ?? '';
        unset($r['line_count']);
    }
    return $rows;
}

function ret_cancel(mysqli $krf, int $retId, string $reason): string
{
    $reason = mb_substr(trim($reason), 0, 500);
    if ($reason === '') {
        throw new Exception('Please give a reason for cancelling.');
    }
    $krf->begin_transaction();
    try {
        $r = proc_row($krf, "SELECT * FROM proc_return WHERE return_id = ? FOR UPDATE", 'i', [$retId]);
        if (!$r) {
            throw new Exception('Return not found.');
        }
        if ($r['status'] !== 'Posted') {
            throw new Exception("Return {$r['return_no']} is already " . strtolower(proc_status_text($r['status'])) . ".");
        }
        foreach (proc_rows($krf, "SELECT * FROM proc_return_items WHERE return_id = ?", 'i', [$retId]) as $it) {
            proc_stock_move($krf, (int) $it['item_id'], (int) $r['location_id'], (float) $it['base_qty'], 'PROC_RETURN_CANCEL', $retId,
                "Return {$r['return_no']} cancelled: {$reason}");
            proc_exec($krf, "UPDATE proc_grn_items SET returned_qty = GREATEST(returned_qty - ?, 0) WHERE grn_item_id = ?",
                'di', [(float) $it['qty'], (int) $it['grn_item_id']]);
            proc_exec($krf, "UPDATE proc_po_items SET returned_qty = GREATEST(returned_qty - ?, 0) WHERE po_item_id = ?",
                'di', [(float) $it['qty'], (int) $it['po_item_id']]);
        }
        proc_exec($krf, "UPDATE proc_return SET status = 'Cancelled', cancelled_by = ?, cancelled_at = NOW(), cancel_reason = ? WHERE return_id = ?",
            'ssi', [proc_user(), $reason, $retId]);
        proc_history($krf, 'PRN', $retId, $r['return_no'], 'CANCELLED', $reason . '. Stock put back.', (int) $r['po_id']);
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return $r['return_no'];
}

/** Line figures from a value before GST, same keys as proc_calc_line. */
function ret_line_from_taxable(float $taxable, float $gstPct, bool $inter): array
{
    if ($inter) {
        $igst = round($taxable * $gstPct / 100, 2);
        $cgst = $sgst = 0.0;
    } else {
        $cgst = round($taxable * $gstPct / 200, 2);
        $sgst = $cgst;
        $igst = 0.0;
    }
    $gst = round($cgst + $sgst + $igst, 2);
    return ['taxable' => $taxable, 'cgst' => $cgst, 'sgst' => $sgst, 'igst' => $igst, 'gst' => $gst, 'total' => round($taxable + $gst, 2)];
}
