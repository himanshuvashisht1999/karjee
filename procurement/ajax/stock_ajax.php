<?php
/**
 * Procurement > Stock: how much of each item is in each store, how much is still coming on orders,
 * and the movement history of one item.
 * Stock: inventory_stock_location (seed_id column = item_id), movements: inventory_transactions_log.
 */
require_once dirname(__DIR__) . '/includes/ajax_boot.php';
require_once dirname(__DIR__) . '/functions/seed_link.php';

try {
    switch ($action) {
        case 'list':
            sl_sync($krf);
            proc_ok(stk_list($krf, $hrm));
        case 'history':
            proc_ok(stk_history($krf, $hrm, (int) proc_post('item_id')));
        default:
            proc_fail('Unknown action.');
    }
} catch (Throwable $e) {
    proc_fail($e->getMessage());
}

function stk_list(mysqli $krf, mysqli $hrm): array
{
    $locs = proc_locations($hrm);

    $byItem = [];
    foreach (proc_rows($krf, "SELECT seed_id AS item_id, location_id, quantity FROM inventory_stock_location WHERE quantity <> 0") as $s) {
        $byItem[(int) $s['item_id']][] = [
            'location_id' => (int) $s['location_id'],
            'location'    => $locs[(int) $s['location_id']] ?? ('Store ' . $s['location_id']),
            'qty'         => (float) $s['quantity'],
        ];
    }
    // Still to come on approved / partly received orders, in the item's stock unit
    $coming = [];
    foreach (proc_rows($krf,
        "SELECT i.item_id, SUM(GREATEST(i.qty - i.received_qty, 0) * i.conversion_factor) AS q
         FROM proc_po_items i JOIN proc_po p ON p.po_id = i.po_id
         WHERE p.status IN ('Approved', 'Partial') GROUP BY i.item_id") as $c) {
        $coming[(int) $c['item_id']] = (float) $c['q'];
    }

    $out = [];
    foreach (proc_rows($krf,
        "SELECT i.item_id, i.item_name, i.sku, i.seed_id, i.base_uom, i.min_stock, i.status, i.category_id,
                c.CategoryName AS category_name
         FROM inventory_purchase_item_master i
         LEFT JOIN plant_category_master c ON c.CategoryID = i.category_id
         WHERE i.status = 'Active' OR i.status IS NULL
         ORDER BY i.item_name") as $r) {
        $id = (int) $r['item_id'];
        $stores = $byItem[$id] ?? [];
        usort($stores, function ($a, $b) { return $b['qty'] <=> $a['qty']; });
        $total = array_sum(array_column($stores, 'qty'));
        $min = (float) $r['min_stock'];
        $out[] = [
            'item_id'  => $id,
            'name'     => trim($r['item_name']),
            'sku'      => $r['sku'] ?? '',
            'is_seed'  => sl_is_seed_item($krf, $r['seed_id'], $r['category_id']),
            'category' => $r['category_name'] ?? '',
            'unit'     => $r['base_uom'] ?: 'NOS',
            'stores'   => $stores,
            'total'    => round($total, 3),
            'coming'   => round($coming[$id] ?? 0, 3),
            'min'      => $min,
            'state'    => $total <= 0 ? 'out' : ($min > 0 && $total < $min ? 'low' : 'ok'),
        ];
    }
    $storeList = [];
    foreach ($locs as $lid => $name) {
        $storeList[] = ['id' => $lid, 'name' => $name];
    }
    return ['items' => $out, 'stores' => $storeList];
}

/** Last 100 stock movements of one item, newest first, with the document number and a link target. */
function stk_history(mysqli $krf, mysqli $hrm, int $itemId): array
{
    $it = proc_row($krf, "SELECT item_id, item_name, base_uom FROM inventory_purchase_item_master WHERE item_id = ?", 'i', [$itemId]);
    if (!$it) {
        throw new Exception('Item not found.');
    }
    $locs = proc_locations($hrm);
    $rows = proc_rows($krf,
        "SELECT log_id, location_id, qty_change, trans_type, reference_type, reference_id, notes, created_at
         FROM inventory_transactions_log WHERE seed_id = ? ORDER BY created_at DESC, log_id DESC LIMIT 100", 'i', [$itemId]);

    // Document numbers for the procurement movements
    $docs = ['grn' => [], 'ret' => [], 'iss' => []];
    foreach ($rows as $r) {
        $t = (string) $r['reference_type'];
        if (strpos($t, 'PROC_GRN') === 0) { $docs['grn'][] = (int) $r['reference_id']; }
        if (strpos($t, 'PROC_RETURN') === 0) { $docs['ret'][] = (int) $r['reference_id']; }
        if (strpos($t, 'PROC_ISSUE') === 0) { $docs['iss'][] = (int) $r['reference_id']; }
    }
    $num = ['grn' => [], 'ret' => [], 'iss' => []];
    $map = ['grn' => ['proc_grn', 'grn_id', 'grn_no'], 'ret' => ['proc_return', 'return_id', 'return_no'], 'iss' => ['proc_issue', 'issue_id', 'issue_no']];
    foreach ($map as $k => $m) {
        $ids = array_values(array_unique($docs[$k]));
        if ($ids) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            foreach (proc_rows($krf, "SELECT {$m[1]} AS id, {$m[2]} AS no FROM {$m[0]} WHERE {$m[1]} IN ($ph)", str_repeat('i', count($ids)), $ids) as $d) {
                $num[$k][(int) $d['id']] = $d['no'];
            }
        }
    }

    $labels = [
        'PROC_GRN'           => ['Received from vendor', 'grn'],
        'PROC_GRN_CANCEL'    => ['Receipt cancelled', 'grn'],
        'PROC_GRN_EDIT'      => ['Receipt changed (old figures taken out)', 'grn'],
        'PROC_RETURN'        => ['Returned to vendor', 'ret'],
        'PROC_RETURN_CANCEL' => ['Return cancelled', 'ret'],
        'PROC_ISSUE'         => ['Issued to staff', 'iss'],
        'PROC_ISSUE_RETURN'  => ['Returned to store by staff', 'iss'],
        'PROC_ISSUE_CANCEL'  => ['Slip cancelled', 'iss'],
        'RECEIPT'            => ['Received (old inventory module)', ''],
        'TR_REQ'             => ['Moved to another store (old module)', ''],
    ];
    $out = [];
    foreach ($rows as $r) {
        $t = (string) $r['reference_type'];
        $lab = $labels[$t] ?? [$t ?: 'Stock change', ''];
        $kind = $lab[1];
        $out[] = [
            'date'   => $r['created_at'],
            'store'  => $locs[(int) $r['location_id']] ?? ('Store ' . $r['location_id']),
            'qty'    => (float) $r['qty_change'],
            'what'   => $lab[0],
            'doc'    => $kind ? ($num[$kind][(int) $r['reference_id']] ?? '') : '',
            'kind'   => $kind,
            'doc_id' => (int) $r['reference_id'],
            'note'   => $r['notes'] ?? '',
        ];
    }
    return ['item' => ['id' => (int) $it['item_id'], 'name' => trim($it['item_name']), 'unit' => $it['base_uom']], 'moves' => $out];
}
