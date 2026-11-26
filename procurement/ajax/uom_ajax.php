<?php
/**
 * Procurement > Units (UOM) master. Table: karjeefarm.inventory_uom_master (shared with the old module).
 * Items store the unit CODE (inventory_purchase_item_master.base_uom / purchase_uom / sale_uom),
 * so the code of a unit that items use cannot be changed.
 */
require_once dirname(__DIR__) . '/includes/ajax_boot.php';

const UOM_TYPES = ['QUANTITY', 'WEIGHT', 'VOLUME', 'LENGTH', 'AREA', 'TIME', 'OTHER'];

try {
    switch ($action) {
        case 'list':
            proc_ok(uom_list($krf));
        case 'save':
            $id = uom_save($krf);
            proc_ok(['uom_id' => $id], 'Unit saved.');
        case 'toggle_status':
            $st = uom_toggle($krf, (int) proc_post('uom_id'));
            proc_ok(['status' => $st], 'Unit is now ' . ($st ? 'in use' : 'not in use') . '.');
        default:
            proc_fail('Unknown action.');
    }
} catch (Throwable $e) {
    proc_fail($e->getMessage());
}

function uom_usage(mysqli $krf): array
{
    $use = [];
    foreach (proc_rows($krf,
        "SELECT u, COUNT(DISTINCT item_id) AS n FROM (
             SELECT item_id, UPPER(base_uom) AS u FROM inventory_purchase_item_master
             UNION ALL SELECT item_id, UPPER(purchase_uom) FROM inventory_purchase_item_master
             UNION ALL SELECT item_id, UPPER(sale_uom) FROM inventory_purchase_item_master
         ) x WHERE u IS NOT NULL AND u <> '' GROUP BY u") as $r) {
        $use[$r['u']] = (int) $r['n'];
    }
    return $use;
}

function uom_list(mysqli $krf): array
{
    $use = uom_usage($krf);
    $rows = proc_rows($krf,
        "SELECT uom_id, uom_code, uom_name, uom_symbol, uom_type, decimal_places, status
         FROM inventory_uom_master ORDER BY uom_type, uom_code");
    foreach ($rows as &$r) {
        $r['uom_id'] = (int) $r['uom_id'];
        $r['decimal_places'] = (int) $r['decimal_places'];
        $r['status'] = (int) $r['status'] === 1 ? 'Active' : 'Inactive';
        $r['items'] = $use[strtoupper($r['uom_code'])] ?? 0;
    }
    return $rows;
}

function uom_save(mysqli $krf): int
{
    $id = (int) proc_post('uom_id', 0);
    $code = strtoupper(preg_replace('/\s+/', '', proc_post('uom_code')));
    $name = proc_post('uom_name');
    $symbol = proc_post('uom_symbol');
    $type = strtoupper(proc_post('uom_type'));
    $dec = (int) proc_post('decimal_places', 2);

    if (!preg_match('/^[A-Z0-9_\-]{1,20}$/', $code)) {
        throw new Exception('Code is required: letters and numbers only, up to 20 (e.g. KG, PKT).');
    }
    if ($name === '' || mb_strlen($name) > 100) {
        throw new Exception('Unit name is required (100 characters at most).');
    }
    if ($symbol === '') {
        $symbol = strtolower($code);
    }
    if (!in_array($type, UOM_TYPES, true)) {
        throw new Exception('Please choose the unit type.');
    }
    if ($dec < 0 || $dec > 4) {
        throw new Exception('Decimal places must be 0 to 4.');
    }

    $dup = proc_row($krf, "SELECT uom_id FROM inventory_uom_master WHERE UPPER(uom_code) = ? AND uom_id <> ?", 'si', [$code, $id]);
    if ($dup) {
        throw new Exception("Unit code {$code} already exists.");
    }

    $userId = proc_user_int();
    $krf->begin_transaction();
    try {
        if ($id > 0) {
            $old = proc_row($krf, "SELECT uom_code FROM inventory_uom_master WHERE uom_id = ? FOR UPDATE", 'i', [$id]);
            if (!$old) {
                throw new Exception('Unit not found.');
            }
            if (strtoupper($old['uom_code']) !== $code) {
                $use = uom_usage($krf);
                if (!empty($use[strtoupper($old['uom_code'])])) {
                    throw new Exception("Code {$old['uom_code']} is used by {$use[strtoupper($old['uom_code'])]} item(s) and cannot be changed. You can still change the name.");
                }
            }
            proc_exec($krf,
                "UPDATE inventory_uom_master SET uom_code = ?, uom_name = ?, uom_symbol = ?, uom_type = ?,
                        decimal_places = ?, updated_by = ?, updated_at = NOW() WHERE uom_id = ?",
                'ssssiii', [$code, $name, $symbol, $type, $dec, $userId, $id]);
            proc_history($krf, 'UOM', $id, $code, 'EDITED', $name);
        } else {
            $stmt = proc_exec($krf,
                "INSERT INTO inventory_uom_master (uom_code, uom_name, uom_symbol, uom_type, decimal_places, status, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, 1, ?, NOW())",
                'ssssii', [$code, $name, $symbol, $type, $dec, $userId]);
            $id = (int) $stmt->insert_id;
            $stmt->close();
            proc_history($krf, 'UOM', $id, $code, 'CREATED', $name);
        }
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return $id;
}

function uom_toggle(mysqli $krf, int $id): int
{
    $r = proc_row($krf, "SELECT uom_code, status FROM inventory_uom_master WHERE uom_id = ?", 'i', [$id]);
    if (!$r) {
        throw new Exception('Unit not found.');
    }
    $new = (int) $r['status'] === 1 ? 0 : 1;
    $krf->begin_transaction();
    try {
        proc_exec($krf, "UPDATE inventory_uom_master SET status = ?, updated_by = ?, updated_at = NOW() WHERE uom_id = ?",
            'iii', [$new, proc_user_int(), $id]);
        proc_history($krf, 'UOM', $id, $r['uom_code'], 'STATUS', 'Status changed to ' . ($new ? 'Active' : 'Inactive'));
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return $new;
}
