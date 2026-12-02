<?php
/**
 * Procurement > HSN Master (like a Tally stock group with GST details).
 * Tables: karjeefarm.proc_hsn; inventory_purchase_item_master.hsn_id (items and the stock items of seeds);
 *         proc_settings (company_gstin, company_state_code).
 * Changing the code or GST rate of an HSN copies it onto every item in it (old columns hsn_code / tax_percent / igst / cgst / sgst).
 */
require_once dirname(__DIR__) . '/includes/ajax_boot.php';
require_once dirname(__DIR__) . '/functions/seed_link.php';

try {
    switch ($action) {
        case 'list':
            proc_ok(['hsn' => hsn_list($krf), 'company' => proc_company_gst($krf), 'states' => proc_gst_states(), 'rates' => proc_gst_rates()]);
        case 'items':
            proc_ok(hsn_items($krf));
        case 'save':
            $r = hsn_save($krf);
            proc_ok($r, "HSN {$r['hsn_code']} saved." . ($r['items_updated'] ? " {$r['items_updated']} item(s) / seed(s) updated." : ''));
        case 'toggle_status':
            $st = hsn_toggle($krf, (int) proc_post('hsn_id'));
            proc_ok(['status' => $st], 'HSN is now ' . ($st === 'Active' ? 'in use' : 'not in use') . '.');
        case 'assign':
            $r = hsn_assign($krf);
            proc_ok($r, $r['message']);
        case 'save_company':
            proc_ok(hsn_save_company($krf), 'Your GST details are saved.');
        default:
            proc_fail('Unknown action.');
    }
} catch (Throwable $e) {
    proc_fail($e->getMessage());
}

function hsn_list(mysqli $krf): array
{
    $count = [];
    foreach (proc_rows($krf,
        "SELECT hsn_id, seed_id, category_id FROM inventory_purchase_item_master
         WHERE hsn_id IS NOT NULL AND (status = 'Active' OR status IS NULL)") as $r) {
        $k = sl_is_seed_item($krf, $r['seed_id'], $r['category_id']) ? 'seeds' : 'items';
        $count[(int) $r['hsn_id']][$k] = ($count[(int) $r['hsn_id']][$k] ?? 0) + 1;
    }
    $rows = proc_rows($krf, "SELECT hsn_id, hsn_code, description, gst_rate, status, updated_by, updated_at FROM proc_hsn ORDER BY hsn_code");
    foreach ($rows as &$r) {
        $id = (int) $r['hsn_id'];
        $r['hsn_id'] = $id;
        $r['gst_rate'] = (float) $r['gst_rate'];
        $r['items'] = $count[$id]['items'] ?? 0;
        $r['seeds'] = $count[$id]['seeds'] ?? 0;
    }
    return $rows;
}

/** Every item and seed in use, with its HSN, for the "Items & seeds" tab and the assign window. */
function hsn_items(mysqli $krf): array
{
    $out = [];
    foreach (proc_rows($krf,
        "SELECT i.item_id, i.seed_id, i.item_name, i.sku, i.category_id, i.hsn_id, i.hsn_code,
                c.CategoryName AS category, TRIM(sm.SeedName) AS seed_name
         FROM inventory_purchase_item_master i
         LEFT JOIN plant_category_master c ON c.CategoryID = i.category_id
         LEFT JOIN seed_master sm ON CAST(sm.SeedID AS CHAR) = i.seed_id AND IFNULL(i.seed_id, '') NOT IN ('', '0')
         WHERE i.status = 'Active' OR i.status IS NULL
         ORDER BY i.item_name") as $r) {
        $seed = sl_is_seed_item($krf, $r['seed_id'], $r['category_id']);
        $out[] = [
            'item_id'  => (int) $r['item_id'],
            'name'     => trim($r['seed_name'] ?: $r['item_name']),
            'sku'      => $r['sku'] ?? '',
            'type'     => $seed ? 'Seed' : 'Item',
            'category' => $r['category'] ?? '',
            'hsn_id'   => $r['hsn_id'] !== null ? (int) $r['hsn_id'] : 0,
            'old_code' => $r['hsn_id'] === null ? trim((string) $r['hsn_code']) : '',   // a code typed before the HSN Master, not in it
        ];
    }
    return $out;
}

function hsn_get(mysqli $krf, int $id): ?array
{
    $r = proc_row($krf, "SELECT * FROM proc_hsn WHERE hsn_id = ?", 'i', [$id]);
    return $r ?: null;
}

function hsn_save(mysqli $krf): array
{
    $id = (int) proc_post('hsn_id', 0);
    $code = preg_replace('/\D/', '', proc_post('hsn_code'));
    $desc = trim(preg_replace('/\s+/', ' ', proc_post('description')));
    $rateIn = trim(proc_post('gst_rate'));
    $rate = round((float) $rateIn, 2);
    if (!preg_match('/^(\d{4}|\d{6}|\d{8})$/', $code)) {
        throw new Exception('HSN code must be 4, 6 or 8 digits.');
    }
    if ($desc === '') {
        throw new Exception('Please write what this HSN is for, for example "Seeds for sowing".');
    }
    if ($rateIn === '' || !in_array($rate, proc_gst_rates(), true)) {
        throw new Exception('Please choose the GST rate.');
    }
    $desc = mb_substr($desc, 0, 255);
    $dup = proc_row($krf, "SELECT hsn_id FROM proc_hsn WHERE hsn_code = ? AND hsn_id <> ?", 'si', [$code, $id]);
    if ($dup) {
        throw new Exception("HSN {$code} is already in the list.");
    }
    $user = proc_user();
    $updated = 0;
    $krf->begin_transaction();
    try {
        if ($id > 0) {
            $old = hsn_get($krf, $id);
            if (!$old) {
                throw new Exception('HSN not found.');
            }
            proc_exec($krf, "UPDATE proc_hsn SET hsn_code = ?, description = ?, gst_rate = ?, updated_by = ?, updated_at = NOW() WHERE hsn_id = ?",
                'ssdsi', [$code, $desc, $rate, $user, $id]);
            if ($old['hsn_code'] !== $code || (float) $old['gst_rate'] !== $rate) {
                // Every item / seed in this HSN gets the new code and rate
                $ids = array_map(function ($r) { return (int) $r['item_id']; },
                    proc_rows($krf, "SELECT item_id FROM inventory_purchase_item_master WHERE hsn_id = ?", 'i', [$id]));
                $updated = proc_hsn_apply($krf, $ids, ['hsn_id' => $id, 'hsn_code' => $code, 'gst_rate' => $rate]);
                proc_history($krf, 'HSN', $id, $code, 'EDITED',
                    ($old['hsn_code'] !== $code ? "Code {$old['hsn_code']} -> {$code}. " : '') .
                    ((float) $old['gst_rate'] !== $rate ? 'GST ' . proc_qty($old['gst_rate']) . ' % -> ' . proc_qty($rate) . ' %. ' : '') .
                    count($ids) . ' item(s) / seed(s) updated.');
            }
        } else {
            $stmt = proc_exec($krf, "INSERT INTO proc_hsn (hsn_code, description, gst_rate, status, created_by, created_at) VALUES (?, ?, ?, 'Active', ?, NOW())",
                'ssds', [$code, $desc, $rate, $user]);
            $id = (int) $stmt->insert_id;
            $stmt->close();
            proc_history($krf, 'HSN', $id, $code, 'CREATED', $desc . ', GST ' . proc_qty($rate) . ' %');
        }
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return ['hsn_id' => $id, 'hsn_code' => $code, 'items_updated' => $updated];
}

function hsn_toggle(mysqli $krf, int $id): string
{
    $r = hsn_get($krf, $id);
    if (!$r) {
        throw new Exception('HSN not found.');
    }
    $new = $r['status'] === 'Active' ? 'Inactive' : 'Active';
    proc_exec($krf, "UPDATE proc_hsn SET status = ?, updated_by = ?, updated_at = NOW() WHERE hsn_id = ?", 'ssi', [$new, proc_user(), $id]);
    return $new;
}

/** Put the ticked items / seeds in an HSN (hsn_id 0 = take them out of their HSN). item_ids[] */
function hsn_assign(mysqli $krf): array
{
    $hid = (int) proc_post('hsn_id', 0);
    $ids = array_map('intval', (array) ($_POST['item_ids'] ?? []));
    if (!$ids) {
        throw new Exception('Please tick at least one item or seed.');
    }
    $hsn = null;
    if ($hid > 0) {
        $hsn = hsn_get($krf, $hid);
        if (!$hsn) {
            throw new Exception('HSN not found.');
        }
        if ($hsn['status'] !== 'Active') {
            throw new Exception("HSN {$hsn['hsn_code']} is not in use. Use it again first.");
        }
    }
    $krf->begin_transaction();
    try {
        $n = proc_hsn_apply($krf, $ids, $hsn);
        proc_history($krf, 'HSN', $hid, $hsn ? $hsn['hsn_code'] : '', $hsn ? 'ASSIGNED' : 'REMOVED',
            count($ids) . ' item(s) / seed(s) ' . ($hsn ? 'put in this HSN' : 'taken out of their HSN'));
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return ['changed' => $n, 'message' => $hsn
        ? count($ids) . " item(s) / seed(s) are now in HSN {$hsn['hsn_code']} (GST " . proc_qty($hsn['gst_rate']) . ' %).'
        : count($ids) . ' item(s) / seed(s) now have no HSN.'];
}

function hsn_save_company(mysqli $krf): array
{
    $gstin = strtoupper(preg_replace('/\s+/', '', proc_post('company_gstin')));
    $state = preg_replace('/\D/', '', proc_post('company_state_code'));
    if ($gstin !== '' && !preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][A-Z0-9]Z[A-Z0-9]$/', $gstin)) {
        throw new Exception('GSTIN is not valid. Example: 22AAAAA0000A1Z5');
    }
    if ($gstin !== '') {
        $state = substr($gstin, 0, 2);   // the state is the first two digits of the GSTIN
    }
    if (!isset(proc_gst_states()[$state])) {
        throw new Exception('Please choose your state.');
    }
    $user = proc_user();
    foreach (['company_gstin' => $gstin, 'company_state_code' => $state] as $k => $v) {
        proc_exec($krf, "INSERT INTO proc_settings (name, value, updated_by, updated_at) VALUES (?, ?, ?, NOW())
                         ON DUPLICATE KEY UPDATE value = VALUES(value), updated_by = VALUES(updated_by), updated_at = NOW()",
            'sss', [$k, $v, $user]);
    }
    return proc_company_gst($krf);
}
