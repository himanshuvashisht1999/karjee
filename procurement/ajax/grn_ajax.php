<?php
/**
 * Procurement > Goods receipt (GRN).
 * Tables: karjeefarm.proc_grn, proc_grn_items; updates proc_po_items.received_qty and proc_po.status;
 * stock goes into inventory_stock_location + inventory_transactions_log (reference_type PROC_GRN).
 *
 * Rules:
 *   - Only an Approved or Partly received PO can be received.
 *   - More or less than ordered may come (order 1000 kg, 1200 or 900 comes). Extra is added to stock and the order line.
 *   - complete=1: nothing more will come, so the order is marked Completed (status Closed) after this delivery.
 *   - Only accepted quantity counts as received and goes into stock (in the item's stock unit).
 *   - A GRN can be edited (grn_id posted with save) while nothing was returned from it: the old figures are taken
 *     out of stock and off the order, then the new ones are saved under the same receipt number, in one transaction.
 *     Refused if the old stock is no longer there (already given out or moved).
 *   - A GRN can be cancelled only if nothing was returned from it and the stock is still there;
 *     cancelling takes the stock out again and puts the quantity back as pending on the PO.
 */
require_once dirname(__DIR__) . '/includes/ajax_boot.php';

try {
    switch ($action) {
        case 'open_pos':
            proc_ok(grn_open_pos($krf));
        case 'po':
            proc_ok(grn_po($krf, $hrm, (int) proc_post('po_id')));
        case 'save':
            $r = grn_save($krf, $hrm);
            proc_ok($r, $r['edited'] ? "Receipt {$r['grn_no']} changed. Stock updated." : "Receipt {$r['grn_no']} saved. Goods added to stock.");
        case 'get':
            proc_ok(grn_get_for_edit($krf, $hrm, (int) proc_post('grn_id')));
        case 'list':
            proc_ok(grn_list($krf, $hrm));
        case 'gst_register':
            proc_ok(grn_gst_register($krf));
        case 'cancel':
            $no = grn_cancel($krf, (int) proc_post('grn_id'), proc_post('reason'));
            proc_ok([], "Receipt {$no} cancelled. Goods taken out of stock again.");
        default:
            proc_fail('Unknown action.');
    }
} catch (Throwable $e) {
    proc_fail($e->getMessage());
}

/* ------------------------------------------------------------------ */

/** POs that can be received, with how much is pending. */
function grn_open_pos(mysqli $krf): array
{
    $rows = proc_rows($krf,
        "SELECT p.po_id, p.po_no, p.order_type, p.po_date, p.expected_date, p.vendor_name, p.status, p.total_amount,
                SUM(GREATEST(i.qty - i.received_qty, 0)) AS pending_qty, COUNT(i.po_item_id) AS line_count
         FROM proc_po p JOIN proc_po_items i ON i.po_id = p.po_id
         WHERE p.status IN ('Approved', 'Partial')
         GROUP BY p.po_id ORDER BY p.po_date, p.po_id");
    foreach ($rows as &$r) {
        $r['po_id'] = (int) $r['po_id'];
        $r['pending_qty'] = (float) $r['pending_qty'];
        $r['total_amount'] = (float) $r['total_amount'];
    }
    return $rows;
}

/** One PO with its lines and pending quantities, for the GRN form. */
function grn_po(mysqli $krf, mysqli $hrm, int $poId, int $editGrnId = 0): array
{
    $po = proc_row($krf, "SELECT po_id, po_no, po_date, expected_date, vendor_paytoid, vendor_name, vendor_gstno, location_id,
                                 tax_type, status FROM proc_po WHERE po_id = ?", 'i', [$poId]);
    if (!$po) {
        throw new Exception('Purchase order not found.');
    }
    if (!$editGrnId && !in_array($po['status'], ['Approved', 'Partial'], true)) {
        throw new Exception("Order {$po['po_no']} is " . strtolower(proc_status_text($po['status'])) . ". Only an approved or partly received order can be received.");
    }
    // When a receipt is edited, its own quantities count as not yet received
    $mine = [];
    if ($editGrnId) {
        foreach (proc_rows($krf, "SELECT po_item_id, accepted_qty FROM proc_grn_items WHERE grn_id = ?", 'i', [$editGrnId]) as $m) {
            $mine[(int) $m['po_item_id']] = ($mine[(int) $m['po_item_id']] ?? 0) + (float) $m['accepted_qty'];
        }
    }
    $base = [];
    $itemTax = [];
    foreach (proc_rows($krf, "SELECT i.item_id, m.base_uom, m.hsn_code, m.tax_percent FROM proc_po_items i
                              LEFT JOIN inventory_purchase_item_master m ON m.item_id = i.item_id WHERE i.po_id = ?", 'i', [$poId]) as $b) {
        $base[(int) $b['item_id']] = $b['base_uom'];
        $itemTax[(int) $b['item_id']] = ['hsn' => (string) $b['hsn_code'], 'gst' => (float) $b['tax_percent']];
    }
    $lines = [];
    $last = po_last_prices($krf);   // latest price per item, used when the order line has no price
    foreach (proc_rows($krf, "SELECT * FROM proc_po_items WHERE po_id = ? ORDER BY line_no, po_item_id", 'i', [$poId]) as $l) {
        $recv = (float) $l['received_qty'] - ($mine[(int) $l['po_item_id']] ?? 0);
        $pending = max(0, round((float) $l['qty'] - $recv, 3));
        $lines[] = [
            'po_item_id' => (int) $l['po_item_id'],
            'item_id'    => (int) $l['item_id'],
            'item_name'  => $l['item_name'],
            'hsn'        => ($itemTax[(int) $l['item_id']]['hsn'] ?? '') !== '' ? $itemTax[(int) $l['item_id']]['hsn'] : (string) $l['hsn_code'],
            'item_gst'   => $itemTax[(int) $l['item_id']]['gst'] ?? 0.0,   // GST rate of the item's HSN today
            'unit'       => $l['unit_name'],
            'conversion' => (float) $l['conversion_factor'],
            'base_uom'   => $base[(int) $l['item_id']] ?? $l['unit_name'],
            'ordered'    => (float) $l['qty'],
            'received'   => round($recv, 3),
            'pending'    => $pending,
            'rate'       => (float) $l['rate'],
            'last_rate'  => isset($last[(int) $l['item_id']]) ? round($last[(int) $l['item_id']]['base_rate'] * ((float) $l['conversion_factor'] > 0 ? (float) $l['conversion_factor'] : 1), 2) : 0,
            'last_from'  => isset($last[(int) $l['item_id']]) ? $last[(int) $l['item_id']]['doc'] . ', ' . date('d-m-Y', strtotime($last[(int) $l['item_id']]['date'])) : '',
            'disc_pct'   => (float) $l['discount_pct'],
            'gst_pct'    => (float) $l['gst_pct'],
        ];
    }
    $po['po_id'] = (int) $po['po_id'];
    $po['location_id'] = (int) $po['location_id'];
    $po['lines'] = $lines;
    $locs = [];
    foreach (proc_locations($hrm) as $id => $name) {
        $locs[] = ['id' => $id, 'name' => $name];
    }
    $po['locations'] = $locs;
    $po['today'] = date('Y-m-d');
    $tax = grn_tax_mode($krf, (string) $po['vendor_gstno']);
    $po['registered'] = $tax['registered'];
    $po['inter'] = $tax['inter'];
    return $po;
}

/** A posted receipt with its order, for the edit form. */
function grn_get_for_edit(mysqli $krf, mysqli $hrm, int $grnId): array
{
    $g = proc_row($krf, "SELECT * FROM proc_grn WHERE grn_id = ?", 'i', [$grnId]);
    if (!$g) {
        throw new Exception('Receipt not found.');
    }
    if ($g['status'] !== 'Posted') {
        throw new Exception("Receipt {$g['grn_no']} is " . strtolower(proc_status_text($g['status'])) . ' and cannot be changed.');
    }
    $items = proc_rows($krf, "SELECT * FROM proc_grn_items WHERE grn_id = ?", 'i', [$grnId]);
    foreach ($items as $it) {
        if ((float) $it['returned_qty'] > 0) {
            throw new Exception("Goods from receipt {$g['grn_no']} were already returned to the vendor, so it cannot be changed. Cancel the return first.");
        }
    }
    $po = grn_po($krf, $hrm, (int) $g['po_id'], $grnId);
    $vals = [];
    foreach ($items as $it) {
        $vals[(int) $it['po_item_id']] = [
            'received' => (float) $it['received_qty'], 'accepted' => (float) $it['accepted_qty'], 'reason' => $it['reject_reason'] ?? '',
            'rate' => (float) $it['rate'], 'amount' => (float) $it['taxable_amount'], 'remark' => $it['remark'] ?? '', 'gst' => (float) $it['gst_pct'],
            'batch' => $it['batch_no'] ?? '', 'expiry' => $it['expiry_date'] ?? '',
        ];
    }
    return [
        'grn' => [
            'grn_id' => (int) $g['grn_id'], 'grn_no' => $g['grn_no'], 'grn_date' => $g['grn_date'], 'location_id' => (int) $g['location_id'],
            'vendor_invoice_no' => $g['vendor_invoice_no'] ?? '', 'vendor_invoice_date' => $g['vendor_invoice_date'] ?? '',
            'vehicle_no' => $g['vehicle_no'] ?? '', 'transporter' => $g['transporter'] ?? '', 'remarks' => $g['remarks'] ?? '',
            'discount_type' => $g['discount_type'] ?? '', 'discount_value' => (float) ($g['discount_value'] ?? 0),
            'round_off' => (float) ($g['round_off'] ?? 0),
        ],
        'po'     => $po,
        'values' => $vals,
    ];
}

/** How a vendor is taxed: registered (has a GSTIN) and inter (GSTIN of another state than ours -> IGST). */
function grn_tax_mode(mysqli $krf, string $vendorGstin): array
{
    $gstin = strtoupper(trim($vendorGstin));
    $registered = $gstin !== '';
    $sc = proc_gst_state_code($gstin);
    return ['registered' => $registered, 'inter' => $registered && $sc !== '' && $sc !== proc_company_gst($krf)['state_code']];
}

/** Line figures from a typed amount (before GST), same keys as proc_calc_line. */
function grn_line_from_taxable(float $taxable, float $gstPct, bool $inter): array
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

/**
 * GST purchase register: one row per receipt, HSN and GST rate (posted receipts in the date range).
 * Values are after the receipt discount, like the tax on the bill.
 */
function grn_gst_register(mysqli $krf): array
{
    $from = proc_post('from');
    $to = proc_post('to');
    $where = "g.status = 'Posted'";
    $types = '';
    $params = [];
    if ($from !== '' && grn_valid_date($from)) { $where .= ' AND g.grn_date >= ?'; $types .= 's'; $params[] = $from; }
    if ($to !== '' && grn_valid_date($to)) { $where .= ' AND g.grn_date <= ?'; $types .= 's'; $params[] = $to; }
    return proc_rows($krf,
        "SELECT g.grn_date, g.grn_no, p.po_no, p.vendor_name, p.vendor_gstno, g.vendor_invoice_no, g.vendor_invoice_date,
                COALESCE(g.tax_type, p.tax_type) AS tax_type, COALESCE(NULLIF(gi.hsn_code, ''), pi.hsn_code, '') AS hsn, gi.gst_pct,
                ROUND(SUM(gi.taxable_amount - gi.discount_amount), 2) AS taxable, ROUND(SUM(gi.cgst_amount), 2) AS cgst,
                ROUND(SUM(gi.sgst_amount), 2) AS sgst, ROUND(SUM(gi.igst_amount), 2) AS igst
         FROM proc_grn g JOIN proc_po p ON p.po_id = g.po_id
         JOIN proc_grn_items gi ON gi.grn_id = g.grn_id AND gi.accepted_qty > 0
         JOIN proc_po_items pi ON pi.po_item_id = gi.po_item_id
         WHERE {$where}
         GROUP BY g.grn_id, hsn, gi.gst_pct
         ORDER BY g.grn_date, g.grn_id, hsn", $types, $params);
}

function grn_valid_date(string $d): bool
{
    return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);
}

function grn_save(mysqli $krf, mysqli $hrm): array
{
    $poId = (int) proc_post('po_id', 0);
    $grnDate = proc_post('grn_date');
    $locId = (int) proc_post('location_id', 0);
    $invNo = mb_substr(proc_post('vendor_invoice_no'), 0, 60);
    $invDate = proc_post('vendor_invoice_date');
    $vehicle = strtoupper(mb_substr(proc_post('vehicle_no'), 0, 30));
    $transporter = mb_substr(proc_post('transporter'), 0, 150);
    $remarks = proc_post('remarks');
    $projectid = (int) proc_post('projectid', 0);
    $user = proc_user();
    $editId = (int) proc_post('grn_id', 0);   // > 0: change this receipt

    if (!grn_valid_date($grnDate)) {
        throw new Exception('Please enter the receipt date.');
    }
    if ($grnDate > date('Y-m-d')) {
        throw new Exception('Receipt date cannot be in the future.');
    }
    if ($invDate !== '') {
        if (!grn_valid_date($invDate)) {
            throw new Exception('Vendor invoice date is not valid.');
        }
        if ($invDate > $grnDate) {
            throw new Exception('Vendor invoice date cannot be after the receipt date.');
        }
    } else {
        $invDate = null;
    }
    $locs = proc_locations($hrm);
    if (!isset($locs[$locId])) {
        throw new Exception('Please choose the location the goods are stored at.');
    }

    $krf->begin_transaction();
    try {
        $po = proc_row($krf, "SELECT * FROM proc_po WHERE po_id = ? FOR UPDATE", 'i', [$poId]);
        if (!$po) {
            throw new Exception('Purchase order not found.');
        }
        $old = null;
        $oldLines = [];   // po_item_id => grn_item_id of the receipt being changed
        if ($editId) {
            $old = proc_row($krf, "SELECT * FROM proc_grn WHERE grn_id = ? FOR UPDATE", 'i', [$editId]);
            if (!$old || (int) $old['po_id'] !== $poId) {
                throw new Exception('Receipt not found.');
            }
            if ($old['status'] !== 'Posted') {
                throw new Exception("Receipt {$old['grn_no']} is " . strtolower(proc_status_text($old['status'])) . ' and cannot be changed.');
            }
            if (in_array($po['status'], ['Draft', 'Cancelled'], true)) {
                throw new Exception("Order {$po['po_no']} is " . strtolower(proc_status_text($po['status'])) . '.');
            }
            // Take the old figures back out: stock at the old store, and "received" on the order
            foreach (proc_rows($krf, "SELECT * FROM proc_grn_items WHERE grn_id = ? FOR UPDATE", 'i', [$editId]) as $it) {
                if ((float) $it['returned_qty'] > 0) {
                    throw new Exception("Goods from receipt {$old['grn_no']} were already returned to the vendor, so it cannot be changed. Cancel the return first.");
                }
                if ((float) $it['accepted_qty'] > 0) {
                    try {
                        proc_stock_move($krf, (int) $it['item_id'], (int) $old['location_id'], -(float) $it['accepted_base_qty'], 'PROC_GRN_EDIT', $editId,
                            "GRN {$old['grn_no']} changed: old figures taken out");
                    } catch (Exception $e) {
                        throw new Exception('Some goods from this receipt were already issued or moved, so the old figures cannot be taken back. ' . $e->getMessage());
                    }
                    proc_exec($krf, "UPDATE proc_po_items SET received_qty = GREATEST(received_qty - ?, 0) WHERE po_item_id = ?",
                        'di', [(float) $it['accepted_qty'], (int) $it['po_item_id']]);
                }
            }
            // Old lines are kept (by order line) and updated below, so their ids stay the same for returns that point at them
            foreach (proc_rows($krf, "SELECT grn_item_id, po_item_id FROM proc_grn_items WHERE grn_id = ?", 'i', [$editId]) as $o) {
                $oldLines[(int) $o['po_item_id']] = (int) $o['grn_item_id'];
            }
        } elseif (!in_array($po['status'], ['Approved', 'Partial'], true)) {
            throw new Exception("Order {$po['po_no']} is " . strtolower(proc_status_text($po['status'])) . " and cannot be received.");
        }
        if ($grnDate < $po['po_date']) {
            throw new Exception('Receipt date cannot be before the order date (' . date('d-m-Y', strtotime($po['po_date'])) . ').');
        }
        if ($invNo !== '') {
            $dup = proc_row($krf,
                "SELECT grn_no FROM proc_grn WHERE vendor_paytoid = ? AND vendor_invoice_no = ? AND status = 'Posted' AND grn_id <> ? LIMIT 1",
                'isi', [(int) $po['vendor_paytoid'], $invNo, $editId]);
            if ($dup) {
                throw new Exception("Vendor invoice {$invNo} is already entered on {$dup['grn_no']}.");
            }
        }

        $poLines = [];
        foreach (proc_rows($krf, "SELECT * FROM proc_po_items WHERE po_id = ? FOR UPDATE", 'i', [$poId]) as $l) {
            $poLines[(int) $l['po_item_id']] = $l;
        }
        // GST: vendor with a GSTIN in our state -> CGST + SGST, other state -> IGST, no GSTIN -> no GST
        $taxMode = grn_tax_mode($krf, (string) $po['vendor_gstno']);
        $inter = $taxMode['inter'];
        $itemHsn = [];
        foreach (proc_rows($krf, "SELECT m.item_id, m.hsn_code FROM inventory_purchase_item_master m
                                  JOIN proc_po_items i ON i.item_id = m.item_id WHERE i.po_id = ?", 'i', [$poId]) as $h) {
            $itemHsn[(int) $h['item_id']] = (string) $h['hsn_code'];
        }

        // Lines: g_po_item[], g_received[], g_accepted[], g_reason[], g_batch[], g_expiry[]
        $lines = [];
        foreach ((array) ($_POST['g_po_item'] ?? []) as $k => $pid) {
            $pid = (int) $pid;
            $l = $poLines[$pid] ?? null;
            if (!$l) {
                throw new Exception('A line does not belong to this order.');
            }
            $recv = round((float) ($_POST['g_received'][$k] ?? 0), 3);
            $acc = round((float) ($_POST['g_accepted'][$k] ?? 0), 3);
            if ($recv == 0.0 && $acc == 0.0) {
                continue; // not delivered this time
            }
            $name = $l['item_name'];
            if ($recv < 0 || $acc < 0) {
                throw new Exception("{$name}: quantity cannot be negative.");
            }
            if ($acc > $recv + 0.0005) {
                throw new Exception("{$name}: accepted ({$acc}) cannot be more than received ({$recv}).");
            }
            $rej = round($recv - $acc, 3);
            $reason = mb_substr(trim((string) ($_POST['g_reason'][$k] ?? '')), 0, 300);
            if ($rej > 0 && $reason === '') {
                throw new Exception("{$name}: please give the reason " . proc_qty($rej) . ' was rejected.');
            }
            $expiry = trim((string) ($_POST['g_expiry'][$k] ?? ''));
            if ($expiry !== '' && !grn_valid_date($expiry)) {
                throw new Exception("{$name}: expiry date is not valid.");
            }
            // Price on the vendor bill: starts as the order price, can be changed here; the order keeps its own price.
            // Or the line amount (for the accepted quantity) is typed and the price per unit is worked out from it.
            $rateIn = trim((string) ($_POST['g_rate'][$k] ?? ''));
            $rate = $rateIn === '' ? (float) $l['rate'] : round((float) $rateIn, 2);
            if ($rate < 0 || !is_numeric($rateIn === '' ? '0' : $rateIn)) {
                throw new Exception("{$name}: price is not valid.");
            }
            $amtIn = trim((string) ($_POST['g_amount'][$k] ?? ''));
            $byAmount = (($_POST['g_mode'][$k] ?? '') === 'AMT') && $amtIn !== '';
            if ($byAmount) {
                if (!is_numeric($amtIn) || (float) $amtIn < 0) {
                    throw new Exception("{$name}: amount is not valid.");
                }
                $amount = $acc > 0 ? round((float) $amtIn, 2) : 0.0;
                $keep = 1 - (float) $l['discount_pct'] / 100;
                $rate = ($acc > 0 && $keep > 0) ? round($amount / ($acc * $keep), 2) : $rate;
            }
            // GST % on the vendor bill: starts as the order's, can be changed for this receipt
            $gstIn = trim((string) ($_POST['g_gst'][$k] ?? ''));
            $gstPct = !$taxMode['registered'] ? 0.0 : ($gstIn === '' ? (float) $l['gst_pct'] : round((float) $gstIn, 2));
            if (!in_array($gstPct, proc_gst_rates(), true)) {
                throw new Exception("{$name}: GST % is not a valid GST rate.");
            }
            $calc = proc_calc_line($acc, $rate, (float) $l['discount_pct'], 0, $inter);
            if ($byAmount) {   // keep the typed amount exactly (price per unit is rounded to paise)
                $calc = grn_line_from_taxable($amount, 0, $inter) + $calc;
            }
            $lines[] = [
                'po_item_id' => $pid, 'item_id' => (int) $l['item_id'], 'seed_id' => $l['seed_id'], 'item_name' => $name,
                'conv' => (float) $l['conversion_factor'], 'recv' => $recv, 'acc' => $acc, 'rej' => $rej,
                'acc_base' => round($acc * (float) $l['conversion_factor'], 3), 'rate' => $rate,
                'gst_pct' => $gstPct, 'hsn' => mb_substr(($itemHsn[(int) $l['item_id']] ?? '') !== '' ? $itemHsn[(int) $l['item_id']] : (string) $l['hsn_code'], 0, 8), 'batch' => mb_substr(trim((string) ($_POST['g_batch'][$k] ?? '')), 0, 60),
                'expiry' => $expiry !== '' ? $expiry : null, 'reason' => $reason,
                'remark' => mb_substr(trim((string) ($_POST['g_remark'][$k] ?? '')), 0, 300), 'share' => 0.0,
            ] + $calc;
        }
        if (!$lines) {
            throw new Exception('Please enter the quantity received for at least one item.');
        }
        $sub = $gst = 0.0;
        foreach ($lines as $l) {
            $sub = round($sub + $l['taxable'], 2);
            $gst = round($gst + $l['gst'], 2);
        }
        // Discount on the whole receipt: percent or rupees. Shared out over the lines by value (the last line
        // takes the paise left over), so a later return takes off the same share.
        $discType = in_array(proc_post('disc_type'), ['PCT', 'AMT'], true) ? proc_post('disc_type') : null;
        $discValue = round((float) proc_post('disc_value', 0), 2);
        if ($discValue < 0) {
            throw new Exception('Discount cannot be negative.');
        }
        if (!$discType || $discValue == 0.0) {
            $discType = null;
            $discValue = 0.0;
        }
        if ($discType === 'PCT' && $discValue > 100) {
            throw new Exception('Discount cannot be more than 100 %.');
        }
        $discAmt = $discType === 'PCT' ? round($sub * $discValue / 100, 2) : $discValue;
        if ($discAmt > $sub + 0.004) {
            throw new Exception('Discount (Rs ' . number_format($discAmt, 2) . ') cannot be more than the value of the goods (Rs ' . number_format($sub, 2) . ').');
        }
        if ($discAmt > 0) {
            $lastPos = null;
            foreach ($lines as $i => $l) {
                if ($l['taxable'] > 0) { $lastPos = $i; }
            }
            $given = 0.0;
            foreach ($lines as $i => &$l) {
                if ($l['taxable'] <= 0) { continue; }
                $l['share'] = $i === $lastPos ? round($discAmt - $given, 2) : round($discAmt * $l['taxable'] / $sub, 2);
                $given = round($given + $l['share'], 2);
            }
            unset($l);
        }
        $taxable = round($sub - $discAmt, 2);
        // GST is worked out on each line's value after its share of the receipt discount
        $gst = $cgst = $sgst = $igst = 0.0;
        foreach ($lines as &$l) {
            $t = grn_line_from_taxable(round($l['taxable'] - $l['share'], 2), $l['gst_pct'], $inter);
            $l['cgst'] = $t['cgst'];
            $l['sgst'] = $t['sgst'];
            $l['igst'] = $t['igst'];
            $l['gst'] = $t['gst'];
            $l['total'] = $t['total'];
            $cgst = round($cgst + $t['cgst'], 2);
            $sgst = round($sgst + $t['sgst'], 2);
            $igst = round($igst + $t['igst'], 2);
        }
        unset($l);
        $gst = round($cgst + $sgst + $igst, 2);
        $roundOff = round((float) proc_post('round_off', 0), 2);
        if (abs($roundOff) > 5) {
            throw new Exception('Round off can be at most Rs 5 up or down.');
        }
        $total = round($taxable + $gst + $roundOff, 2);
        $taxType = $inter ? 'INTER' : 'INTRA';
        if ($gst > 0 && ($invNo === '' || !$invDate)) {
            throw new Exception('GST is charged on this receipt, so please enter the vendor bill number and bill date.');
        }

        if ($old) {
            $grnNo = $old['grn_no'];
            $grnId = $editId;
            proc_exec($krf,
                "UPDATE proc_grn SET location_id = ?, grn_date = ?, vendor_invoice_no = ?, vendor_invoice_date = ?, vehicle_no = ?, transporter = ?,
                        subtotal = ?, discount_type = ?, discount_value = ?, discount_amount = ?,
                        taxable_amount = ?, gst_amount = ?, cgst_amount = ?, sgst_amount = ?, igst_amount = ?, round_off = ?, total_amount = ?,
                        tax_type = ?, remarks = ? WHERE grn_id = ?",
                'isssss' . 'dsdd' . 'ddddddd' . 'ss' . 'i',
                [$locId, $grnDate, $invNo, $invDate, $vehicle, $transporter, $sub, $discType, $discValue, $discAmt,
                 $taxable, $gst, $cgst, $sgst, $igst, $roundOff, $total, $taxType, $remarks, $grnId]);
        } else {
        $grnNo = proc_next_doc_no($krf, 'GRN', $grnDate);
        $stmt = proc_exec($krf,
            "INSERT INTO proc_grn (grn_no, projectid, po_id, vendor_paytoid, location_id, grn_date, vendor_invoice_no, vendor_invoice_date,
                    vehicle_no, transporter, status, subtotal, discount_type, discount_value, discount_amount,
                    taxable_amount, gst_amount, cgst_amount, sgst_amount, igst_amount, round_off, total_amount, tax_type, remarks, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Posted', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            'siiiisssss' . 'dsdd' . 'ddddddd' . 'sss',
            [$grnNo, $projectid, $poId, (int) $po['vendor_paytoid'], $locId, $grnDate, $invNo, $invDate, $vehicle, $transporter,
             $sub, $discType, $discValue, $discAmt, $taxable, $gst, $cgst, $sgst, $igst, $roundOff, $total, $taxType, $remarks, $user]);
        $grnId = (int) $stmt->insert_id;
        $stmt->close();
        }

        foreach ($lines as $l) {
            $keepId = $oldLines[$l['po_item_id']] ?? 0;
            if ($keepId) {
                unset($oldLines[$l['po_item_id']]);
                proc_exec($krf,
                    "UPDATE proc_grn_items SET item_id = ?, seed_id = ?, conversion_factor = ?, received_qty = ?, accepted_qty = ?, rejected_qty = ?,
                            accepted_base_qty = ?, rate = ?, taxable_amount = ?, discount_amount = ?, gst_pct = ?, cgst_amount = ?, sgst_amount = ?, igst_amount = ?,
                            gst_amount = ?, line_total = ?, batch_no = ?, expiry_date = ?, reject_reason = ?, remark = ?, hsn_code = ? WHERE grn_item_id = ?",
                    'is' . 'dddddddddddddd' . 'sssss' . 'i',
                    [$l['item_id'], $l['seed_id'], $l['conv'], $l['recv'], $l['acc'], $l['rej'], $l['acc_base'],
                     $l['rate'], $l['taxable'], $l['share'], $l['gst_pct'], $l['cgst'], $l['sgst'], $l['igst'], $l['gst'], $l['total'],
                     $l['batch'], $l['expiry'], $l['reason'], $l['remark'], $l['hsn'], $keepId]);
            } else {
            proc_exec($krf,
                "INSERT INTO proc_grn_items (grn_id, po_item_id, item_id, seed_id, unit_id, conversion_factor, received_qty, accepted_qty,
                        rejected_qty, accepted_base_qty, rate, taxable_amount, discount_amount, gst_pct, cgst_amount, sgst_amount, igst_amount,
                        gst_amount, line_total, batch_no, expiry_date, reject_reason, remark, hsn_code)
                 VALUES (?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                'iiis' . 'dddddddddddddd' . 'sssss',
                [$grnId, $l['po_item_id'], $l['item_id'], $l['seed_id'], $l['conv'], $l['recv'], $l['acc'], $l['rej'], $l['acc_base'],
                 $l['rate'], $l['taxable'], $l['share'], $l['gst_pct'], $l['cgst'], $l['sgst'], $l['igst'], $l['gst'], $l['total'],
                 $l['batch'], $l['expiry'], $l['reason'], $l['remark'], $l['hsn']]);
            }
            if ($l['acc'] > 0) {
                proc_exec($krf, "UPDATE proc_po_items SET received_qty = received_qty + ? WHERE po_item_id = ?", 'di', [$l['acc'], $l['po_item_id']]);
                proc_stock_move($krf, $l['item_id'], $locId, $l['acc_base'], 'PROC_GRN', $grnId,
                    "GRN {$grnNo} against {$po['po_no']}" . ($invNo !== '' ? ", invoice {$invNo}" : ''));
            }
        }

        foreach ($oldLines as $goneId) {
            proc_exec($krf, "UPDATE proc_grn_items SET received_qty = 0, accepted_qty = 0, rejected_qty = 0, accepted_base_qty = 0,
                                taxable_amount = 0, discount_amount = 0, cgst_amount = 0, sgst_amount = 0, igst_amount = 0, gst_amount = 0,
                                line_total = 0 WHERE grn_item_id = ?", 'i', [$goneId]);
        }
        $newStatus = proc_po_refresh_status($krf, $poId);
        // "Nothing more will come": mark the order completed even though less came than ordered
        if (proc_post('complete') === '1' && in_array($newStatus, ['Approved', 'Partial'], true)) {
            proc_exec($krf, "UPDATE proc_po SET status = 'Closed', closed_by = ?, closed_at = NOW(), close_reason = ? WHERE po_id = ?",
                'ssi', [$user, "Marked completed on {$grnNo}: nothing more will come.", $poId]);
            proc_history($krf, 'PO', $poId, $po['po_no'], 'CLOSED', "Marked completed on {$grnNo}: nothing more will come.", $poId);
            $newStatus = 'Closed';
        }
        $rejTotal = 0.0;
        foreach ($lines as $l) {
            $rejTotal += $l['rej'];
        }
        proc_history($krf, 'GRN', $grnId, $grnNo, $old ? 'EDITED' : 'RECEIVED', ($old ? 'Changed: ' : '') .
            count($lines) . ' item(s) at ' . $locs[$locId] . ($rejTotal > 0 ? ', some rejected' : '') .
            ($discAmt > 0 ? ', discount Rs ' . number_format($discAmt, 2) . ($discType === 'PCT' ? ' (' . proc_qty($discValue) . ' %)' : '') : '') .
            ', value Rs ' . number_format($total, 2) . '. PO is now ' . $newStatus, $poId);
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return ['grn_id' => $grnId, 'grn_no' => $grnNo, 'po_status' => $newStatus, 'edited' => (bool) $editId];
}

function grn_list(mysqli $krf, mysqli $hrm): array
{
    $where = ['1=1'];
    $types = '';
    $params = [];
    foreach (['from' => '>=', 'to' => '<='] as $f => $op) {
        $v = proc_post($f);
        if ($v !== '' && grn_valid_date($v)) {
            $where[] = "g.grn_date {$op} ?";
            $types .= 's';
            $params[] = $v;
        }
    }
    $poId = (int) proc_post('po_id', 0);
    if ($poId > 0) {
        $where[] = 'g.po_id = ?';
        $types .= 'i';
        $params[] = $poId;
    }
    $rows = proc_rows($krf,
        "SELECT g.grn_id, g.grn_no, g.grn_date, g.po_id, p.po_no, p.order_type, p.vendor_name, g.location_id, g.vendor_invoice_no,
                g.vendor_invoice_date, g.status, g.total_amount, g.created_by,
                COUNT(i.grn_item_id) AS line_count, COALESCE(SUM(i.rejected_qty), 0) AS rejected, COALESCE(SUM(i.returned_qty), 0) AS returned
         FROM proc_grn g JOIN proc_po p ON p.po_id = g.po_id LEFT JOIN proc_grn_items i ON i.grn_id = g.grn_id
         WHERE " . implode(' AND ', $where) . "
         GROUP BY g.grn_id ORDER BY g.grn_date DESC, g.grn_id DESC", $types, $params);
    $locs = proc_locations($hrm);
    foreach ($rows as &$r) {
        $r['grn_id'] = (int) $r['grn_id'];
        $r['po_id'] = (int) $r['po_id'];
        $r['total_amount'] = (float) $r['total_amount'];
        $r['lines'] = (int) $r['line_count'];
        $r['has_rejects'] = (float) $r['rejected'] > 0;
        $r['has_returns'] = (float) $r['returned'] > 0;
        $r['location'] = $locs[(int) $r['location_id']] ?? '';
        unset($r['line_count'], $r['rejected'], $r['returned']);
    }
    return $rows;
}

function grn_cancel(mysqli $krf, int $grnId, string $reason): string
{
    $reason = mb_substr(trim($reason), 0, 500);
    if ($reason === '') {
        throw new Exception('Please give a reason for cancelling.');
    }
    $krf->begin_transaction();
    try {
        $g = proc_row($krf, "SELECT * FROM proc_grn WHERE grn_id = ? FOR UPDATE", 'i', [$grnId]);
        if (!$g) {
            throw new Exception('Receipt not found.');
        }
        if ($g['status'] !== 'Posted') {
            throw new Exception("Receipt {$g['grn_no']} is already " . strtolower(proc_status_text($g['status'])) . ".");
        }
        $po = proc_row($krf, "SELECT po_no, status FROM proc_po WHERE po_id = ? FOR UPDATE", 'i', [(int) $g['po_id']]);
        if ($po['status'] === 'Closed') {
            throw new Exception("Order {$po['po_no']} is marked completed, so its receipts cannot be cancelled.");
        }
        $items = proc_rows($krf, "SELECT * FROM proc_grn_items WHERE grn_id = ?", 'i', [$grnId]);
        foreach ($items as $it) {
            if ((float) $it['returned_qty'] > 0) {
                throw new Exception("Goods from receipt {$g['grn_no']} were already returned to the vendor. Cancel the return first.");
            }
        }
        foreach ($items as $it) {
            if ((float) $it['accepted_qty'] > 0) {
                proc_stock_move($krf, (int) $it['item_id'], (int) $g['location_id'], -(float) $it['accepted_base_qty'], 'PROC_GRN_CANCEL', $grnId,
                    "GRN {$g['grn_no']} cancelled: {$reason}");
                proc_exec($krf, "UPDATE proc_po_items SET received_qty = GREATEST(received_qty - ?, 0) WHERE po_item_id = ?",
                    'di', [(float) $it['accepted_qty'], (int) $it['po_item_id']]);
            }
        }
        proc_exec($krf, "UPDATE proc_grn SET status = 'Cancelled', cancelled_by = ?, cancelled_at = NOW(), cancel_reason = ? WHERE grn_id = ?",
            'ssi', [proc_user(), $reason, $grnId]);
        $newStatus = proc_po_refresh_status($krf, (int) $g['po_id']);
        proc_history($krf, 'GRN', $grnId, $g['grn_no'], 'CANCELLED', $reason . '. PO is now ' . $newStatus, (int) $g['po_id']);
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return $g['grn_no'];
}
