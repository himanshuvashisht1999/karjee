<?php
/**
 * Procurement > Categories and sub-categories.
 * Tables (karjeefarm, shared with the old purchase module and the plant/seed masters):
 *   plant_category_master    key CategoryID (VARCHAR, e.g. FER92)
 *   plant_subcategory_master key SubCategoryID (AUTO_INCREMENT), CategoryID = parent
 * Nothing is ever deleted: a category can only be made Inactive.
 */
require_once dirname(__DIR__) . '/includes/ajax_boot.php';

try {
    switch ($action) {
        case 'list':
            proc_ok(cat_list($krf));
        case 'save_category':
            $id = cat_save($krf);
            proc_ok(['category_id' => $id], 'Category saved.');
        case 'save_subcategory':
            $id = subcat_save($krf);
            proc_ok(['subcategory_id' => $id], 'Sub-category saved.');
        case 'toggle_category':
            $st = cat_toggle($krf, 'cat', proc_post('id'));
            proc_ok(['status' => $st], 'Category is now ' . strtolower(proc_status_text($st)) . '.');
        case 'toggle_subcategory':
            $st = cat_toggle($krf, 'sub', proc_post('id'));
            proc_ok(['status' => $st], 'Sub-category is now ' . strtolower(proc_status_text($st)) . '.');
        default:
            proc_fail('Unknown action.');
    }
} catch (Throwable $e) {
    proc_fail($e->getMessage());
}

function cat_is_active($status): bool
{
    $s = strtolower(trim((string) $status));
    return $s === '' || $s === 'active';
}

function cat_list(mysqli $krf): array
{
    $itemsByCat = [];
    $itemsBySub = [];
    foreach (proc_rows($krf,
        "SELECT category_id, subcategory_id, COUNT(*) n FROM inventory_purchase_item_master GROUP BY category_id, subcategory_id") as $r) {
        $itemsByCat[$r['category_id']] = ($itemsByCat[$r['category_id']] ?? 0) + (int) $r['n'];
        $itemsBySub[(string) $r['subcategory_id']] = ($itemsBySub[(string) $r['subcategory_id']] ?? 0) + (int) $r['n'];
    }

    $subs = [];
    foreach (proc_rows($krf,
        "SELECT SubCategoryID, SubCategoryName, Description, CategoryID, Status, sku
         FROM plant_subcategory_master ORDER BY SubCategoryName") as $s) {
        $subs[$s['CategoryID']][] = [
            'id'          => (int) $s['SubCategoryID'],
            'name'        => $s['SubCategoryName'],
            'description' => $s['Description'] ?? '',
            'sku'         => $s['sku'] ?? '',
            'status'      => cat_is_active($s['Status']) ? 'Active' : 'Inactive',
            'items'       => $itemsBySub[(string) $s['SubCategoryID']] ?? 0,
        ];
    }

    $out = [];
    foreach (proc_rows($krf,
        "SELECT CategoryID, CategoryName, HSNCode, Description, Status, sku
         FROM plant_category_master WHERE CategoryID IS NOT NULL AND CategoryID <> '' ORDER BY CategoryName") as $c) {
        $out[] = [
            'id'            => $c['CategoryID'],
            'name'          => $c['CategoryName'],
            'hsn'           => $c['HSNCode'] ?? '',
            'description'   => $c['Description'] ?? '',
            'status'        => cat_is_active($c['Status']) ? 'Active' : 'Inactive',
            'items'         => $itemsByCat[$c['CategoryID']] ?? 0,
            'subcategories' => $subs[$c['CategoryID']] ?? [],
        ];
    }
    return $out;
}

/** 3 letters of the name + 2 digits, e.g. "Fertilizers" -> FER27. Tries until it finds a free one. */
function cat_new_id(mysqli $krf, string $name): string
{
    $prefix = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 3));
    $prefix = str_pad($prefix, 3, 'X');
    for ($i = 0; $i < 200; $i++) {
        $id = $prefix . str_pad((string) random_int(10, 99), 2, '0', STR_PAD_LEFT);
        if ($i >= 90) {
            $id = $prefix . random_int(100, 999);
        }
        if (!proc_row($krf, "SELECT 1 FROM plant_category_master WHERE CategoryID = ?", 's', [$id])) {
            return $id;
        }
    }
    throw new Exception('Could not make a new category code. Please try again.');
}

function cat_save(mysqli $krf): string
{
    $id = proc_post('id');
    $name = preg_replace('/\s+/', ' ', proc_post('name'));
    $hsn = preg_replace('/\D/', '', proc_post('hsn'));
    $desc = proc_post('description');
    $projectid = (string) (int) proc_post('projectid', 17);
    $user = proc_user();

    if ($name === '' || mb_strlen($name) > 200) {
        throw new Exception('Category name is required (200 characters at most).');
    }
    if ($hsn !== '' && !preg_match('/^\d{4,8}$/', $hsn)) {
        throw new Exception('HSN code must be 4 to 8 digits.');
    }
    $dup = proc_row($krf, "SELECT CategoryID FROM plant_category_master WHERE LOWER(TRIM(CategoryName)) = LOWER(?) AND CategoryID <> ?",
        'ss', [$name, $id]);
    if ($dup) {
        throw new Exception("A category named '{$name}' already exists.");
    }

    $krf->begin_transaction();
    try {
        if ($id !== '') {
            if (!proc_row($krf, "SELECT 1 FROM plant_category_master WHERE CategoryID = ?", 's', [$id])) {
                throw new Exception('Category not found.');
            }
            proc_exec($krf, "UPDATE plant_category_master SET CategoryName = ?, HSNCode = ?, Description = ?, UpdateAt = NOW() WHERE CategoryID = ?",
                'ssss', [$name, $hsn, $desc, $id]);
            proc_history($krf, 'CATEGORY', 0, $id, 'EDITED', $name);
        } else {
            $id = cat_new_id($krf, $name);
            $sku = substr($id, 0, 3) . '01';
            proc_exec($krf,
                "INSERT INTO plant_category_master (CategoryID, sku, CategoryName, HSNCode, Description, ProjectId, Status, CreatedAt, CreatedBy)
                 VALUES (?, ?, ?, ?, ?, ?, 'Active', NOW(), ?)",
                'sssssss', [$id, $sku, $name, $hsn, $desc, $projectid, $user]);
            proc_history($krf, 'CATEGORY', 0, $id, 'CREATED', $name);
        }
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return $id;
}

function subcat_save(mysqli $krf): int
{
    $id = (int) proc_post('id', 0);
    $catId = proc_post('category_id');
    $name = preg_replace('/\s+/', ' ', proc_post('name'));
    $desc = proc_post('description');
    $projectid = (string) (int) proc_post('projectid', 17);
    $user = proc_user();

    if ($name === '' || mb_strlen($name) > 200) {
        throw new Exception('Sub-category name is required (200 characters at most).');
    }
    if (!proc_row($krf, "SELECT 1 FROM plant_category_master WHERE CategoryID = ?", 's', [$catId])) {
        throw new Exception('Please choose the category first.');
    }
    $dup = proc_row($krf,
        "SELECT SubCategoryID FROM plant_subcategory_master WHERE CategoryID = ? AND LOWER(TRIM(SubCategoryName)) = LOWER(?) AND SubCategoryID <> ?",
        'ssi', [$catId, $name, $id]);
    if ($dup) {
        throw new Exception("'{$name}' already exists in this category.");
    }

    $krf->begin_transaction();
    try {
        if ($id > 0) {
            $old = proc_row($krf, "SELECT CategoryID FROM plant_subcategory_master WHERE SubCategoryID = ?", 'i', [$id]);
            if (!$old) {
                throw new Exception('Sub-category not found.');
            }
            proc_exec($krf, "UPDATE plant_subcategory_master SET SubCategoryName = ?, Description = ?, UpdateAt = NOW() WHERE SubCategoryID = ?",
                'ssi', [$name, $desc, $id]);
            proc_history($krf, 'SUBCATEGORY', $id, $name, 'EDITED', 'Category ' . $catId);
        } else {
            $sku = str_pad(strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 3)), 3, 'X') . str_pad((string) random_int(1, 99), 2, '0', STR_PAD_LEFT);
            $stmt = proc_exec($krf,
                "INSERT INTO plant_subcategory_master (sku, SubCategoryName, Description, CategoryID, ProjectId, Status, CreatedAt, CreatedBy)
                 VALUES (?, ?, ?, ?, ?, 'Active', NOW(), ?)",
                'ssssss', [$sku, $name, $desc, $catId, $projectid, $user]);
            $id = (int) $stmt->insert_id;
            $stmt->close();
            proc_history($krf, 'SUBCATEGORY', $id, $name, 'CREATED', 'Category ' . $catId);
        }
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return $id;
}

function cat_toggle(mysqli $krf, string $kind, $id): string
{
    if ($kind === 'cat') {
        $r = proc_row($krf, "SELECT CategoryName AS name, Status FROM plant_category_master WHERE CategoryID = ?", 's', [(string) $id]);
    } else {
        $r = proc_row($krf, "SELECT SubCategoryName AS name, Status FROM plant_subcategory_master WHERE SubCategoryID = ?", 'i', [(int) $id]);
    }
    if (!$r) {
        throw new Exception('Not found.');
    }
    $new = cat_is_active($r['Status']) ? 'Inactive' : 'Active';
    $krf->begin_transaction();
    try {
        if ($kind === 'cat') {
            proc_exec($krf, "UPDATE plant_category_master SET Status = ?, UpdateAt = NOW() WHERE CategoryID = ?", 'ss', [$new, (string) $id]);
            proc_history($krf, 'CATEGORY', 0, (string) $id, 'STATUS', 'Status changed to ' . $new);
        } else {
            proc_exec($krf, "UPDATE plant_subcategory_master SET Status = ?, UpdateAt = NOW() WHERE SubCategoryID = ?", 'si', [$new, (int) $id]);
            proc_history($krf, 'SUBCATEGORY', (int) $id, $r['name'], 'STATUS', 'Status changed to ' . $new);
        }
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return $new;
}
