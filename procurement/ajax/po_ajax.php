<?php
/**
 * Procurement > Purchase orders.
 * Tables: karjeefarm.proc_po, proc_po_items, proc_history, proc_doc_series.
 *
 * Status flow:
 *   Draft     -> made by the order form (it only saves drafts); approved on the order's details page; can be cancelled
 *   Approved  -> sent to vendor; goods can be received (GRN); cancel only while nothing is received
 *   Edit      -> allowed for Draft and Approved while the order has no goods receipt at all (a cancelled receipt
 *                counts too: its lines point at the order lines). Editing an approved order puts it back to Draft.
 *   Partial   -> some goods received; can be short-closed (Closed) if the rest will not come
 *   Received  -> everything received
 * All amounts are worked out again here; numbers sent by the browser are never trusted.
 */
require_once dirname(__DIR__) . '/includes/ajax_boot.php';
require_once dirname(__DIR__) . '/functions/seed_link.php';

try {
    switch ($action) {
        case 'lookups':
            sl_sync($krf); // every seed has its item before the item list is built
            proc_ok(po_lookups($krf, $acc, $hrm));
        case 'list':
            proc_ok(po_list($krf, $hrm));
        case 'get':
            $po = po_get($krf, $hrm, (int) proc_post('po_id'));
            if (!$po) {
                proc_fail('Purchase order not found.');
            }
            proc_ok($po);
        case 'save':
            $r = po_save($krf, $acc, $hrm);
            proc_ok($r, $r['approved'] ? "Order {$r['po_no']} saved and approved." : "Order {$r['po_no']} saved as draft.");
        case 'approve':
            $no = po_set_status($krf, (int) proc_post('po_id'), 'approve', '');
            proc_ok([], "Order {$no} approved.");
        case 'cancel':
            $no = po_set_status($krf, (int) proc_post('po_id'), 'cancel', proc_post('reason'));
            proc_ok([], "Order {$no} cancelled.");
        case 'close':
            $no = po_set_status($krf, (int) proc_post('po_id'), 'close', proc_post('reason'));
            proc_ok([], "Order {$no} marked as completed. The rest will not be waited for.");
        default:
            proc_fail('Unknown action.');
    }
} catch (Throwable $e) {
    proc_fail($e->getMessage());
}

/* ------------------------------------------------------------------ */

function po_locations(mysqli $hrm): array
{
    $out = [];
    foreach (proc_rows($hrm, "SELECT sno, LocationName FROM hrm_AttendanceLocationMaster ORDER BY LocationName") as $r) {
        $out[(int) $r['sno']] = $r['LocationName'];
    }
    return $out;
}

/** Active vendors with what the PO form needs (state code for GST, terms). */
function po_vendors(mysqli $krf, mysqli $acc): array
{
    $profiles = [];
    foreach (proc_rows($krf, "SELECT paytoid, status, state_code, state, payment_terms, credit_days FROM proc_vendor_profile") as $p) {
        $profiles[(string) $p['paytoid']] = $p;
    }
    $out = [];
    $seen = [];
    foreach (proc_rows($acc,
        "SELECT paytoid, paytoname, gstno FROM supplier_authorizedperson WHERE paytoid > 0 ORDER BY paytoname") as $s) {
        $k = (string) $s['paytoid'];
        $p = $profiles[$k] ?? [];
        if (isset($seen[$k]) || ($p['status'] ?? 'Active') !== 'Active') {
            continue;
        }
        $seen[$k] = true;
        $sc = proc_gst_state_code((string) $s['gstno']);
        if ($sc === '') {
            $sc = (string) ($p['state_code'] ?? '');
        }
        $out[] = [
            'id'            => (int) $s['paytoid'],
            'name'          => $s['paytoname'],
            'gstno'         => $s['gstno'] ?? '',
            'state_code'    => $sc,
            'payment_terms' => $p['payment_terms'] ?? '',
            'credit_days'   => (int) ($p['credit_days'] ?? 0),
        ];
    }
    return $out;
}

// po_last_prices() is in functions/proc_functions.php (also used by the goods received form)

function po_lookups(mysqli $krf, mysqli $acc, mysqli $hrm): array
{
    $last = po_last_prices($krf);
    $items = [];
    foreach (proc_rows($krf,
        "SELECT i.item_id, i.item_name, i.sku, i.hsn_code, i.base_uom, i.purchase_uom, i.conversion_factor, i.purchase_price,
                i.tax_percent, i.igst, i.cgst, i.sgst, i.seed_id, i.category_id, s.SubCategoryName AS crop
         FROM inventory_purchase_item_master i
         LEFT JOIN plant_subcategory_master s ON s.SubCategoryID = i.subcategory_id
         WHERE i.status = 'Active' OR i.status IS NULL ORDER BY i.item_name") as $r) {
        if (sl_is_seed_item($krf, $r['seed_id'], $r['category_id']) && in_array((string) ($r['seed_id'] ?? ''), ['', '0'], true)) {
            continue;   // old seed item without a Seed Master link: its stock could never be given out
        }
        $gst = (float) $r['tax_percent'] > 0 ? (float) $r['tax_percent']
            : ((float) $r['igst'] > 0 ? (float) $r['igst'] : (float) $r['cgst'] + (float) $r['sgst']);
        $items[] = [
            'id'         => (int) $r['item_id'],
            'name'       => trim($r['item_name']),
            'sku'        => $r['sku'] ?? '',
            'hsn'        => $r['hsn_code'] ?? '',
            'base_uom'   => $r['base_uom'] ?: 'NOS',
            'buy_uom'    => $r['purchase_uom'] ?: ($r['base_uom'] ?: 'NOS'),
            'conversion' => (float) $r['conversion_factor'] > 0 ? (float) $r['conversion_factor'] : 1,
            'price'      => (float) $r['purchase_price'],
            'gst'        => $gst,
            'is_seed'    => sl_is_seed_item($krf, $r['seed_id'], $r['category_id']),
            'crop'       => trim((string) ($r['crop'] ?? '')),
            'last'       => $last[(int) $r['item_id']] ?? null,
        ];
    }
    $locs = [];
    foreach (po_locations($hrm) as $id => $name) {
        $locs[] = ['id' => $id, 'name' => $name];
    }
    return [
        'vendors'            => po_vendors($krf, $acc),
        'items'              => $items,
        'locations'          => $locs,
        'company_state_code' => proc_company_gst($krf)['state_code'],
        'gst_rates'          => proc_gst_rates(),
        'today'              => date('Y-m-d'),
    ];
}

function po_list(mysqli $krf, mysqli $hrm): array
{
    $where = ['1=1'];
    $types = '';
    $params = [];
    $from = proc_post('from');
    $to = proc_post('to');
    if ($from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        $where[] = 'p.po_date >= ?';
        $types .= 's';
        $params[] = $from;
    }
    if ($to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $where[] = 'p.po_date <= ?';
        $types .= 's';
        $params[] = $to;
    }
    $rows = proc_rows($krf,
        "SELECT p.po_id, p.po_no, p.order_type, p.po_date, p.expected_date, p.vendor_paytoid, p.vendor_name, p.location_id, p.status,
                p.total_amount, p.created_by, p.approved_by,
                COUNT(i.po_item_id) AS line_count, COALESCE(SUM(i.qty), 0) AS qty, COALESCE(SUM(i.received_qty), 0) AS received,
                COALESCE(AVG(LEAST(i.received_qty / NULLIF(i.qty, 0), 1)), 0) AS rec_ratio,
                (SELECT COUNT(*) FROM proc_grn g WHERE g.po_id = p.po_id) AS grn_count
         FROM proc_po p LEFT JOIN proc_po_items i ON i.po_id = p.po_id
         WHERE " . implode(' AND ', $where) . "
         GROUP BY p.po_id ORDER BY p.po_date DESC, p.po_id DESC", $types, $params);
    $locs = po_locations($hrm);
    $today = date('Y-m-d');
    foreach ($rows as &$r) {
        $r['po_id'] = (int) $r['po_id'];
        $r['vendor_paytoid'] = (int) $r['vendor_paytoid'];
        $r['total_amount'] = (float) $r['total_amount'];
        $r['lines'] = (int) $r['line_count'];
        // Each line counts by its own share (units differ between lines); extra goods do not push it past 100 %
        $r['received_pct'] = (int) round(100 * (float) $r['rec_ratio']);
        $r['location'] = $locs[(int) $r['location_id']] ?? '';
        $r['overdue'] = in_array($r['status'], ['Approved', 'Partial'], true) && $r['expected_date'] && $r['expected_date'] < $today;
        unset($r['qty'], $r['received'], $r['line_count'], $r['rec_ratio']);
    }
    return $rows;
}

function po_get(mysqli $krf, mysqli $hrm, int $id)
{
    $po = proc_row($krf, "SELECT * FROM proc_po WHERE po_id = ?", 'i', [$id]);
    if (!$po) {
        return null;
    }
    $po['items'] = proc_rows($krf, "SELECT * FROM proc_po_items WHERE po_id = ? ORDER BY line_no, po_item_id", 'i', [$id]);
    $po['history'] = proc_rows($krf,
        "SELECT doc_type, doc_no, action, details, done_by, done_at FROM proc_history WHERE po_id = ? ORDER BY done_at, hist_id",
        'i', [$id]);
    $locs = po_locations($hrm);
    $po['location'] = $locs[(int) $po['location_id']] ?? '';
    $po['has_grn'] = po_has_grn($krf, (int) $po['po_id']);
    $po['can_edit'] = in_array($po['status'], ['Draft', 'Approved'], true) && !$po['has_grn'];
    $po['can_approve'] = $po['status'] === 'Draft';
    $received = 0.0;
    foreach ($po['items'] as $it) {
        $received += (float) $it['received_qty'];
    }
    $po['can_cancel'] = in_array($po['status'], ['Draft', 'Approved'], true) && $received == 0.0;
    $po['can_close'] = $po['status'] === 'Partial';
    return $po;
}

function po_save(mysqli $krf, mysqli $acc, mysqli $hrm): array
{
    $id = (int) proc_post('po_id', 0);
    $approve = false;   // the form only saves drafts; approving is done on the order's details page
    $orderType = proc_post('order_type') === 'SEED' ? 'SEED' : 'ITEM';   // a new order's type; an edited order keeps its own
    $vendorId = (int) proc_post('vendor_paytoid', 0);
    $poDate = proc_post('po_date');
    $expDate = proc_post('expected_date');
    $locId = (int) proc_post('location_id', 0);
    $taxType = 'INTRA';   // worked out from the vendor below
    $other = (float) proc_post('other_charges', 0);
    $payTerms = mb_substr(proc_post('payment_terms'), 0, 200);
    $terms = proc_post('terms');
    $remarks = proc_post('remarks');
    $projectid = (int) proc_post('projectid', 0);
    $user = proc_user();

    // Header checks
    $vendor = null;
    foreach (po_vendors($krf, $acc) as $v) {
        if ($v['id'] === $vendorId) {
            $vendor = $v;
        }
    }
    if (!$vendor) {
        throw new Exception('Please choose an active vendor.');
    }
    // GST (prices are without GST; GST is added on top): a vendor with a GSTIN in our state -> CGST + SGST,
    // in another state -> IGST, no GSTIN -> no GST.
    $registered = trim((string) $vendor['gstno']) !== '';
    $taxType = $registered && $vendor['state_code'] !== '' && $vendor['state_code'] !== proc_company_gst($krf)['state_code'] ? 'INTER' : 'INTRA';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $poDate) || !strtotime($poDate)) {
        throw new Exception('Please enter the order date.');
    }
    if ($poDate > date('Y-m-d')) {
        throw new Exception('Order date cannot be in the future.');
    }
    if ($expDate !== '') {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expDate) || !strtotime($expDate)) {
            throw new Exception('Expected delivery date is not valid.');
        }
        if ($expDate < $poDate) {
            throw new Exception('Expected delivery date cannot be before the order date.');
        }
    } else {
        $expDate = null;
    }
    $locs = po_locations($hrm);
    if (!isset($locs[$locId])) {
        throw new Exception('Please choose the delivery location.');
    }
    if ($other < 0 || $other > 10000000) {
        throw new Exception('Other charges must be 0 or more.');
    }
    $other = round($other, 2);

    // Lines: it_item[], it_unit[] (BASE / BUY), it_qty[], it_rate[], it_disc[], it_gst[], it_remark[]
    $itemsById = [];
    if ($id > 0) {
        $t = proc_row($krf, "SELECT order_type FROM proc_po WHERE po_id = ?", 'i', [$id]);
        if ($t) {
            $orderType = $t['order_type'];
        }
    }
    foreach (proc_rows($krf, "SELECT item_id, item_name, seed_id, category_id, hsn_code, base_uom, purchase_uom, conversion_factor, status
                              FROM inventory_purchase_item_master") as $r) {
        $itemsById[(int) $r['item_id']] = $r;
    }
    $lines = [];
    $seen = [];
    $inter = $taxType === 'INTER';
    foreach ((array) ($_POST['it_item'] ?? []) as $k => $itemId) {
        $itemId = (int) $itemId;
        if ($itemId <= 0) {
            continue;
        }
        $n = count($lines) + 1;
        $it = $itemsById[$itemId] ?? null;
        if (!$it) {
            throw new Exception("Line {$n}: item not found.");
        }
        if ($it['status'] === 'Inactive') {
            throw new Exception("Line {$n}: '{$it['item_name']}' is inactive.");
        }
        $isSeed = sl_is_seed_item($krf, $it['seed_id'], $it['category_id']);
        if ($isSeed && in_array((string) ($it['seed_id'] ?? ''), ['', '0'], true)) {
            throw new Exception("Line {$n}: '{$it['item_name']}' is an old seed item not linked to Seed Master. Order the seed from its Seed Master name.");
        }
        if ($orderType === 'SEED' && !$isSeed) {
            throw new Exception("Line {$n}: '{$it['item_name']}' is not a seed. Put it on an item order.");
        }
        if ($orderType === 'ITEM' && $isSeed) {
            throw new Exception("Line {$n}: '{$it['item_name']}' is a seed. Put it on a seed order.");
        }
        $unitMode = ($_POST['it_unit'][$k] ?? 'BUY') === 'BASE' ? 'BASE' : 'BUY';
        $qty = (float) ($_POST['it_qty'][$k] ?? 0);
        $rate = (float) ($_POST['it_rate'][$k] ?? 0);
        $disc = (float) ($_POST['it_disc'][$k] ?? 0);
        $gst = $registered ? round((float) ($_POST['it_gst'][$k] ?? 0), 2) : 0.0;   // vendor without GSTIN: no GST
        if ($qty <= 0) {
            throw new Exception("Line {$n} ({$it['item_name']}): quantity must be more than 0.");
        }
        if ($rate < 0) {
            throw new Exception("Line {$n} ({$it['item_name']}): rate cannot be negative.");
        }
        if ($disc < 0 || $disc > 100) {
            throw new Exception("Line {$n} ({$it['item_name']}): discount must be 0 to 100 %.");
        }
        if (!in_array($gst, proc_gst_rates(), true)) {
            throw new Exception("Line {$n} ({$it['item_name']}): GST % is not a valid GST rate.");
        }
        $key = $itemId . '|' . $unitMode;
        if (isset($seen[$key])) {
            throw new Exception("'{$it['item_name']}' is on the order twice in the same unit. Please put it on one line.");
        }
        $seen[$key] = true;

        $base = $it['base_uom'] ?: 'NOS';
        $buy = $it['purchase_uom'] ?: $base;
        $conv = (float) $it['conversion_factor'] > 0 ? (float) $it['conversion_factor'] : 1.0;
        if ($unitMode === 'BASE' || $buy === $base) {
            $unitName = $base;
            $conv = 1.0;
        } else {
            $unitName = $buy;
        }
        $qty = round($qty, 3);
        $calc = proc_calc_line($qty, round($rate, 2), round($disc, 2), $gst, $inter);
        $lines[] = [
            'item_id' => $itemId, 'seed_id' => $it['seed_id'], 'item_name' => trim($it['item_name']), 'hsn' => $it['hsn_code'],
            'unit_name' => $unitName, 'conv' => $conv, 'qty' => $qty, 'base_qty' => round($qty * $conv, 3),
            'rate' => round($rate, 2), 'disc_pct' => round($disc, 2), 'gst_pct' => $gst,
            'remark' => mb_substr(trim((string) ($_POST['it_remark'][$k] ?? '')), 0, 500),
        ] + $calc;
    }
    if (!$lines) {
        throw new Exception('Please add at least one item.');
    }

    $sum = ['gross' => 0, 'disc' => 0, 'taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'gst' => 0];
    foreach ($lines as $l) {
        foreach ($sum as $k => $v) {
            $sum[$k] = round($v + $l[$k], 2);
        }
    }
    $beforeRound = round($sum['taxable'] + $sum['gst'] + $other, 2);
    $total = round($beforeRound);
    $roundOff = round($total - $beforeRound, 2);

    $krf->begin_transaction();
    try {
        if ($id > 0) {
            $old = proc_row($krf, "SELECT po_no, status FROM proc_po WHERE po_id = ? FOR UPDATE", 'i', [$id]);
            if (!$old) {
                throw new Exception('Purchase order not found.');
            }
            if (!in_array($old['status'], ['Draft', 'Approved'], true)) {
                throw new Exception("Order {$old['po_no']} is " . strtolower(proc_status_text($old['status'])) . " and can no longer be edited.");
            }
            if (po_has_grn($krf, $id)) {
                throw new Exception("Goods have already been received against order {$old['po_no']}, so it can no longer be edited.");
            }
            $wasApproved = $old['status'] === 'Approved';
            $poNo = $old['po_no'];
            proc_exec($krf,
                "UPDATE proc_po SET vendor_paytoid = ?, vendor_name = ?, vendor_gstno = ?, po_date = ?, expected_date = ?,
                        location_id = ?, tax_type = ?, subtotal = ?, discount_amount = ?, taxable_amount = ?, cgst_amount = ?,
                        sgst_amount = ?, igst_amount = ?, gst_amount = ?, other_charges = ?, round_off = ?, total_amount = ?,
                        payment_terms = ?, terms = ?, remarks = ?, updated_by = ?
                 WHERE po_id = ?",
                'issssis' . 'dddddddddd' . 'ssss' . 'i',
                [$vendorId, $vendor['name'], $vendor['gstno'], $poDate, $expDate, $locId, $taxType,
                 $sum['gross'], $sum['disc'], $sum['taxable'], $sum['cgst'], $sum['sgst'], $sum['igst'], $sum['gst'], $other, $roundOff, $total,
                 $payTerms, $terms, $remarks, $user, $id]);
            proc_exec($krf, "DELETE FROM proc_po_items WHERE po_id = ?", 'i', [$id]); // no goods receipt yet: nothing points at these lines
            if ($wasApproved) {   // changed after approval: approve it again
                proc_exec($krf, "UPDATE proc_po SET status = 'Draft', approved_by = NULL, approved_at = NULL WHERE po_id = ?", 'i', [$id]);
            }
            $hist = 'EDITED';
        } else {
            $poNo = proc_next_doc_no($krf, 'PO', $poDate);
            $stmt = proc_exec($krf,
                "INSERT INTO proc_po (po_no, order_type, projectid, vendor_paytoid, vendor_name, vendor_gstno, po_date, expected_date, location_id,
                        tax_type, status, subtotal, discount_amount, taxable_amount, cgst_amount, sgst_amount, igst_amount, gst_amount,
                        other_charges, round_off, total_amount, payment_terms, terms, remarks, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Draft', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                'ssiissssis' . 'dddddddddd' . 'ssss',
                [$poNo, $orderType, $projectid, $vendorId, $vendor['name'], $vendor['gstno'], $poDate, $expDate, $locId, $taxType,
                 $sum['gross'], $sum['disc'], $sum['taxable'], $sum['cgst'], $sum['sgst'], $sum['igst'], $sum['gst'], $other, $roundOff, $total,
                 $payTerms, $terms, $remarks, $user]);
            $id = (int) $stmt->insert_id;
            $stmt->close();
            $hist = 'CREATED';
        }

        $ln = 0;
        foreach ($lines as $l) {
            $ln++;
            proc_exec($krf,
                "INSERT INTO proc_po_items (po_id, line_no, item_id, seed_id, item_name, hsn_code, unit_id, unit_name, conversion_factor,
                        qty, base_qty, rate, discount_pct, discount_amount, taxable_amount, gst_pct, cgst_amount, sgst_amount,
                        igst_amount, gst_amount, line_total, remark)
                 VALUES (?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                'iiissss' . 'ddddddddddddd' . 's',
                [$id, $ln, $l['item_id'], $l['seed_id'], $l['item_name'], $l['hsn'], $l['unit_name'], $l['conv'],
                 $l['qty'], $l['base_qty'], $l['rate'], $l['disc_pct'], $l['disc'], $l['taxable'], $l['gst_pct'],
                 $l['cgst'], $l['sgst'], $l['igst'], $l['gst'], $l['total'], $l['remark']]);
        }

        proc_history($krf, 'PO', $id, $poNo, $hist,
            count($lines) . ' item(s), total Rs ' . number_format($total, 2) . ', vendor ' . $vendor['name'] .
            (!empty($wasApproved) ? '. Was approved: back to draft, approve again' : ''), $id);

        if ($approve) {
            po_apply_status($krf, $id, $poNo, 'approve', '');
        }
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return ['po_id' => $id, 'po_no' => $poNo, 'approved' => $approve];
}

/** True when the order has any goods receipt (also a cancelled one). */
function po_has_grn(mysqli $krf, int $poId): bool
{
    return (int) (proc_row($krf, "SELECT COUNT(*) AS n FROM proc_grn WHERE po_id = ?", 'i', [$poId])['n'] ?? 0) > 0;
}

/** approve / cancel / close inside an open transaction. */
function po_apply_status(mysqli $krf, int $id, string $poNo, string $what, string $reason)
{
    $user = proc_user();
    if ($what === 'approve') {
        proc_exec($krf, "UPDATE proc_po SET status = 'Approved', approved_by = ?, approved_at = NOW() WHERE po_id = ?", 'si', [$user, $id]);
        proc_history($krf, 'PO', $id, $poNo, 'APPROVED', 'Approved, ready to receive goods', $id);
    } elseif ($what === 'cancel') {
        proc_exec($krf, "UPDATE proc_po SET status = 'Cancelled', closed_by = ?, closed_at = NOW(), close_reason = ? WHERE po_id = ?",
            'ssi', [$user, $reason, $id]);
        proc_history($krf, 'PO', $id, $poNo, 'CANCELLED', $reason, $id);
    } else {
        proc_exec($krf, "UPDATE proc_po SET status = 'Closed', closed_by = ?, closed_at = NOW(), close_reason = ? WHERE po_id = ?",
            'ssi', [$user, $reason, $id]);
        proc_history($krf, 'PO', $id, $poNo, 'CLOSED', $reason, $id);
    }
}

function po_set_status(mysqli $krf, int $id, string $what, string $reason): string
{
    $reason = mb_substr(trim($reason), 0, 500);
    $krf->begin_transaction();
    try {
        $po = proc_row($krf, "SELECT po_no, status FROM proc_po WHERE po_id = ? FOR UPDATE", 'i', [$id]);
        if (!$po) {
            throw new Exception('Purchase order not found.');
        }
        $st = $po['status'];
        if ($what === 'approve' && $st !== 'Draft') {
            throw new Exception("Order {$po['po_no']} is " . strtolower(proc_status_text($st)) . "; only a draft can be approved.");
        }
        if ($what === 'cancel') {
            if (!in_array($st, ['Draft', 'Approved'], true)) {
                throw new Exception("Order {$po['po_no']} is " . strtolower(proc_status_text($st)) . " and cannot be cancelled.");
            }
            $rec = proc_row($krf, "SELECT COALESCE(SUM(received_qty), 0) AS r FROM proc_po_items WHERE po_id = ?", 'i', [$id]);
            if ((float) $rec['r'] > 0) {
                throw new Exception("Goods are already received on order {$po['po_no']}. Mark it as completed instead of cancelling.");
            }
            if ($reason === '') {
                throw new Exception('Please give a reason for cancelling.');
            }
        }
        if ($what === 'close') {
            if ($st !== 'Partial') {
                throw new Exception("Only a partly received order can be marked completed. Order {$po['po_no']} is " . strtolower(proc_status_text($st)) . ".");
            }
            if ($reason === '') {
                throw new Exception('Please say why the rest will not come.');
            }
        }
        po_apply_status($krf, $id, $po['po_no'], $what, $reason);
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return $po['po_no'];
}
