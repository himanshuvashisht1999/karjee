<?php
/**
 * Procurement > Item master.
 * Tables (karjeefarm, shared with the old purchaseorder module):
 *   inventory_purchase_item_master  one row per item
 *   inventory_purchase_item_units   pack variants of an item (e.g. PKT of 10 g, 2000 seeds)
 *   inventory_stock_location        stock; its seed_id column holds the item_id (same as the old module's receive)
 * Pack variants are updated in place (never deleted and re-inserted) so their ids stay valid on old POs.
 */
require_once dirname(__DIR__) . '/includes/ajax_boot.php';
require_once dirname(__DIR__) . '/functions/seed_link.php';

try {
    switch ($action) {
        case 'lookups':
            proc_ok(item_lookups($krf));
        case 'list':
            sl_sync($krf); // seeds in Seed Master get their item, names follow Seed Master
            proc_ok(item_list($krf));
        case 'get':
            $it = item_get($krf, (int) proc_post('item_id'));
            if (!$it) {
                proc_fail('Item not found.');
            }
            proc_ok($it);
        case 'save':
            $id = item_save($krf);
            proc_ok(['item_id' => $id], 'Item saved.');
        case 'toggle_status':
            $st = item_toggle($krf, (int) proc_post('item_id'));
            proc_ok(['status' => $st], 'Item is now ' . strtolower(proc_status_text($st)) . '.');
        default:
            proc_fail('Unknown action.');
    }
} catch (Throwable $e) {
    proc_fail($e->getMessage());
}

/** Active categories with their active sub-categories, and active units. */
function item_lookups(mysqli $krf): array
{
    $subs = [];
    foreach (proc_rows($krf,
        "SELECT SubCategoryID, SubCategoryName, CategoryID FROM plant_subcategory_master
         WHERE (LOWER(Status) = 'active' OR Status IS NULL OR Status = '') ORDER BY SubCategoryName") as $s) {
        $subs[$s['CategoryID']][] = ['id' => (int) $s['SubCategoryID'], 'name' => $s['SubCategoryName']];
    }
    $cats = [];
    foreach (proc_rows($krf,
        "SELECT CategoryID, CategoryName, HSNCode FROM plant_category_master
         WHERE CategoryID IS NOT NULL AND CategoryID <> '' AND (LOWER(Status) = 'active' OR Status IS NULL OR Status = '')
         ORDER BY CategoryName") as $c) {
        if (in_array((string) $c['CategoryID'], sl_seed_categories($krf), true)) {
            continue; // seeds are added in Seed Master
        }
        $cats[] = ['id' => $c['CategoryID'], 'name' => $c['CategoryName'], 'hsn' => $c['HSNCode'] ?? '', 'subs' => $subs[$c['CategoryID']] ?? []];
    }
    $uoms = proc_rows($krf, "SELECT uom_code AS code, uom_name AS name, decimal_places AS decimals FROM inventory_uom_master WHERE status = 1 ORDER BY uom_code");
    $seedItems = 0;
    foreach (proc_rows($krf, "SELECT seed_id, category_id FROM inventory_purchase_item_master") as $r) {
        $seedItems += sl_is_seed_item($krf, $r['seed_id'], $r['category_id']) ? 1 : 0;
    }
    $hsn = array_map(function ($h) { return ['id' => (int) $h['hsn_id'], 'code' => $h['hsn_code'], 'desc' => $h['description'], 'rate' => (float) $h['gst_rate'], 'active' => $h['status'] === 'Active']; },
        proc_rows($krf, "SELECT hsn_id, hsn_code, description, gst_rate, status FROM proc_hsn ORDER BY hsn_code"));
    return ['categories' => $cats, 'uoms' => $uoms, 'seed_items' => $seedItems, 'sync_on' => sl_is_on($krf), 'hsn' => $hsn];
}

/** GST % of an item row: tax_percent, else IGST, else CGST + SGST. */
function item_gst(array $r): float
{
    foreach (['tax_percent', 'igst'] as $k) {
        if ((float) ($r[$k] ?? 0) > 0) {
            return (float) $r[$k];
        }
    }
    return (float) ($r['cgst'] ?? 0) + (float) ($r['sgst'] ?? 0);
}

function item_list(mysqli $krf): array
{
    $stock = [];
    foreach (proc_rows($krf, "SELECT seed_id AS item_id, SUM(quantity) AS qty FROM inventory_stock_location GROUP BY seed_id") as $s) {
        $stock[(int) $s['item_id']] = (float) $s['qty'];
    }
    $units = [];
    $packText = [];
    foreach (proc_rows($krf,
        "SELECT item_id, COUNT(*) n,
                GROUP_CONCAT(CONCAT(unit, IF(IFNULL(unit_size, '') <> '', CONCAT(' (', unit_size, ')'), '')) ORDER BY item_unit_id SEPARATOR ', ') AS txt
         FROM inventory_purchase_item_units WHERE status = 'Active' GROUP BY item_id") as $u) {
        $units[(int) $u['item_id']] = (int) $u['n'];
        $packText[(int) $u['item_id']] = (string) $u['txt'];
    }
    $rows = proc_rows($krf,
        "SELECT i.item_id, i.seed_id, i.item_name, i.sku, i.category_id, i.subcategory_id, i.base_uom, i.purchase_uom,
                i.conversion_factor, i.hsn_code, i.hsn_id, i.cgst, i.sgst, i.igst, i.tax_percent, i.purchase_price, i.mrp,
                i.min_stock, i.status, i.sale_uom, i.photo_path, i.batch_required, i.expiry_required, i.serial_required,
                c.CategoryName AS category_name, s.SubCategoryName AS subcategory_name
         FROM inventory_purchase_item_master i
         LEFT JOIN plant_category_master c ON c.CategoryID = i.category_id
         LEFT JOIN plant_subcategory_master s ON s.SubCategoryID = i.subcategory_id
         ORDER BY i.item_name");
    $out = [];
    foreach ($rows as $r) {
        if (sl_is_seed_item($krf, $r['seed_id'], $r['category_id'])) {
            continue; // seeds are kept in Seed Master, not on this page
        }
        $id = (int) $r['item_id'];
        $out[] = [
            'item_id'          => $id,
            'seed_id'          => $r['seed_id'] ?? '',
            'is_seed'          => !in_array((string) ($r['seed_id'] ?? ''), ['', '0'], true),
            'name'             => trim($r['item_name']),
            'sku'              => $r['sku'] ?? '',
            'category_id'      => $r['category_id'] ?? '',
            'category_name'    => $r['category_name'] ?? '',
            'subcategory_name' => $r['subcategory_name'] ?? '',
            'base_uom'         => $r['base_uom'] ?? '',
            'purchase_uom'     => $r['purchase_uom'] ?? '',
            'conversion'       => (float) $r['conversion_factor'],
            'hsn'              => $r['hsn_code'] ?? '',
            'hsn_id'           => (int) ($r['hsn_id'] ?? 0),
            'gst'              => item_gst($r),
            'purchase_price'   => (float) $r['purchase_price'],
            'min_stock'        => (float) $r['min_stock'],
            'stock'            => $stock[$id] ?? 0,
            'packs'            => $units[$id] ?? 0,
            'pack_text'        => $packText[$id] ?? '',
            'sale_uom'         => $r['sale_uom'] ?: ($r['base_uom'] ?? ''),
            'photo'            => item_photo_url($r['photo_path'] ?? ''),
            'batch'            => (int) $r['batch_required'] === 1,
            'expiry'           => (int) $r['expiry_required'] === 1,
            'serial'           => (int) $r['serial_required'] === 1,
            'status'           => $r['status'] ?: 'Active',
        ];
    }
    return $out;
}

/** Web path of an item photo for pages in procurement/ (photos are saved in /uploads/items/, shared with the old item master). */
function item_photo_url(string $path): string
{
    return $path !== '' ? '../' . ltrim($path, '/') : '';
}

/**
 * Save an uploaded item photo (field item_photo) into uploads/items/. Returns the stored path
 * ("uploads/items/..."), '' when no file was sent. Images only (jpg, png, webp, gif), up to 3 MB.
 */
function item_save_photo(): string
{
    if (empty($_FILES['item_photo']) || ($_FILES['item_photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    $f = $_FILES['item_photo'];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('The photo could not be uploaded. Please try again with a smaller picture.');
    }
    if ($f['size'] > 3 * 1024 * 1024) {
        throw new Exception('The photo is too big. Please use a picture under 3 MB.');
    }
    $info = @getimagesize($f['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
    if (!$info || !isset($types[$info[2]])) {
        throw new Exception('The photo must be a picture (JPG, PNG, WEBP or GIF).');
    }
    $dir = dirname(__DIR__, 2) . '/uploads/items/';
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
        throw new Exception('The photo folder could not be made on the server.');
    }
    $name = 'item_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $types[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) {
        throw new Exception('The photo could not be saved on the server.');
    }
    return 'uploads/items/' . $name;
}

function item_get(mysqli $krf, int $id)
{
    $r = proc_row($krf, "SELECT * FROM inventory_purchase_item_master WHERE item_id = ?", 'i', [$id]);
    if (!$r) {
        return null;
    }
    $units = proc_rows($krf,
        "SELECT item_unit_id, unit, unit_size, pack_qty, purchase_price, mrp, status
         FROM inventory_purchase_item_units WHERE item_id = ? ORDER BY item_unit_id", 'i', [$id]);
    return [
        'item_id'        => (int) $r['item_id'],
        'seed_id'        => $r['seed_id'] ?? '',
        // Seed items: name and category come from Seed Master once the sync is on
        'seed_locked'    => !in_array((string) ($r['seed_id'] ?? ''), ['', '0'], true) && sl_is_on($krf),
        'name'           => trim($r['item_name']),
        'sku'            => $r['sku'] ?? '',
        'category_id'    => $r['category_id'] ?? '',
        'subcategory_id' => (int) $r['subcategory_id'],
        'base_uom'       => $r['base_uom'] ?? '',
        'purchase_uom'   => $r['purchase_uom'] ?? '',
        'sale_uom'       => $r['sale_uom'] ?? '',
        'batch'          => (int) $r['batch_required'] === 1,
        'expiry'         => (int) $r['expiry_required'] === 1,
        'serial'         => (int) $r['serial_required'] === 1,
        'photo'          => item_photo_url($r['photo_path'] ?? ''),
        'conversion'     => (float) $r['conversion_factor'],
        'hsn'            => $r['hsn_code'] ?? '',
        'hsn_id'         => (int) ($r['hsn_id'] ?? 0),
        'gst'            => item_gst($r),
        'purchase_price' => (float) $r['purchase_price'],
        'mrp'            => (float) $r['mrp'],
        'min_stock'      => (float) $r['min_stock'],
        'description'    => $r['description'] ?? '',
        'status'         => $r['status'] ?: 'Active',
        'units'          => array_map(function ($u) {
            return [
                'id'             => (int) $u['item_unit_id'],
                'unit'           => $u['unit'] ?? '',
                'size'           => $u['unit_size'] ?? '',
                'pack_qty'       => (float) $u['pack_qty'],
                'purchase_price' => (float) $u['purchase_price'],
                'mrp'            => (float) $u['mrp'],
                'status'         => $u['status'] ?: 'Active',
            ];
        }, $units),
    ];
}

function item_num($v, string $label, float $max = 99999999): float
{
    $v = trim((string) $v);
    if ($v === '') {
        return 0.0;
    }
    if (!is_numeric($v) || (float) $v < 0 || (float) $v > $max) {
        throw new Exception("{$label} must be a number from 0 to " . number_format($max) . '.');
    }
    return (float) $v;
}

function item_save(mysqli $krf): int
{
    $id = (int) proc_post('item_id', 0);
    $name = preg_replace('/\s+/', ' ', proc_post('name'));
    $sku = strtoupper(preg_replace('/\s+/', '', proc_post('sku')));
    $cat = proc_post('category_id');
    $subcat = (int) proc_post('subcategory_id', 0);
    // Seeds are created and changed only in Seed Master (Production Masters)
    if (in_array((string) $cat, sl_seed_categories($krf), true)) {
        throw new Exception('Seeds are added in Seed Master (Production Masters). This page is for other items, like fertilizer or panni.');
    }
    if ($id > 0) {
        $cur = proc_row($krf, "SELECT seed_id, category_id FROM inventory_purchase_item_master WHERE item_id = ?", 'i', [$id]);
        if ($cur && sl_is_seed_item($krf, $cur['seed_id'], $cur['category_id'])) {
            throw new Exception('This is a seed. Change it in Seed Master (Production Masters).');
        }
    }
    // Seed items: once the Seed Master sync is on, name / category / sub-category always come from Seed Master
    if ($id > 0 && sl_is_on($krf)) {
        $seedRow = proc_row($krf,
            "SELECT TRIM(sm.SeedName) AS name, sm.CategoryID, sm.SubCategoryID
             FROM inventory_purchase_item_master i JOIN seed_master sm ON CAST(sm.SeedID AS CHAR) = i.seed_id
             WHERE i.item_id = ? AND IFNULL(i.seed_id, '') NOT IN ('', '0')", 'i', [$id]);
        if ($seedRow) {
            $name = preg_replace('/\s+/', ' ', $seedRow['name']);
            $cat = (string) $seedRow['CategoryID'];
            $subcat = (int) $seedRow['SubCategoryID'];
        }
    }
    $base = strtoupper(proc_post('base_uom'));
    $purchase = strtoupper(proc_post('purchase_uom'));
    $conv = item_num(proc_post('conversion', 1), 'Conversion', 1000000);
    $hsn = preg_replace('/\D/', '', proc_post('hsn'));
    $gst = item_num(proc_post('gst', 0), 'GST %', 100);
    // HSN Master: the chosen HSN gives the code and the GST rate. No HSN chosen: an old typed code is kept as it was.
    $hsnId = (int) proc_post('hsn_id', 0);
    if ($hsnId > 0) {
        $hrow = proc_row($krf, "SELECT hsn_code, gst_rate, status FROM proc_hsn WHERE hsn_id = ?", 'i', [$hsnId]);
        if (!$hrow) {
            throw new Exception('The chosen HSN is not in the HSN Master.');
        }
        $hsn = $hrow['hsn_code'];
        $gst = (float) $hrow['gst_rate'];
    } elseif ($hsn !== '' && proc_row($krf, "SELECT 1 FROM proc_hsn WHERE hsn_code = ?", 's', [$hsn])) {
        $hsn = '';   // the item was taken out of its HSN
        $gst = 0.0;
    }
    $price = item_num(proc_post('purchase_price', 0), 'Purchase price');
    $mrp = item_num(proc_post('mrp', 0), 'MRP');
    $minStock = item_num(proc_post('min_stock', 0), 'Minimum stock');
    $desc = proc_post('description');
    $sale = strtoupper(proc_post('sale_uom'));
    $batchReq = proc_post('batch_required') === '1' ? 1 : 0;
    $expiryReq = proc_post('expiry_required') === '1' ? 1 : 0;
    $serialReq = proc_post('serial_required') === '1' ? 1 : 0;
    $removePhoto = proc_post('remove_photo') === '1';

    if ($name === '' || mb_strlen($name) > 255) {
        throw new Exception('Item name is required (255 characters at most).');
    }
    $catRow = proc_row($krf, "SELECT CategoryName FROM plant_category_master WHERE CategoryID = ?", 's', [$cat]);
    if (!$catRow) {
        throw new Exception('Please choose a category.');
    }
    if ($subcat > 0 && !proc_row($krf, "SELECT 1 FROM plant_subcategory_master WHERE SubCategoryID = ? AND CategoryID = ?", 'is', [$subcat, $cat])) {
        throw new Exception('The sub-category does not belong to this category.');
    }
    $uomOk = function ($code) use ($krf) {
        return $code !== '' && proc_row($krf, "SELECT 1 FROM inventory_uom_master WHERE UPPER(uom_code) = ?", 's', [$code]);
    };
    if (!$uomOk($base)) {
        throw new Exception('Please choose the stock (base) unit.');
    }
    if ($purchase === '') {
        $purchase = $base;
    }
    if (!$uomOk($purchase)) {
        throw new Exception('Please choose the purchase unit.');
    }
    if ($purchase === $base) {
        $conv = 1;
    }
    if ($sale === '') {
        $sale = $base;   // sold / given in the stock unit unless another unit is chosen
    }
    if (!$uomOk($sale)) {
        throw new Exception('Please choose the sale unit.');
    }
    if ($conv <= 0) {
        throw new Exception('Conversion must be more than 0: how many ' . $base . ' are in one ' . $purchase . '.');
    }
    if ($hsn !== '' && !preg_match('/^\d{4,8}$/', $hsn)) {
        throw new Exception('HSN code must be 4 to 8 digits.');
    }
    if (!in_array($gst, proc_gst_rates(), true)) {
        throw new Exception('GST % must be a valid GST rate (0, 0.25, 3, 5, 12, 18 or 28 ...).');
    }

    $dup = proc_row($krf, "SELECT item_id, item_name, sku FROM inventory_purchase_item_master WHERE LOWER(TRIM(item_name)) = LOWER(?) AND item_id <> ? LIMIT 1",
        'si', [$name, $id]);
    if ($dup && empty($seedRow)) { // a seed item keeps its Seed Master name even if another item has the same name
        throw new Exception("An item named '{$dup['item_name']}' already exists (SKU {$dup['sku']}).");
    }
    if ($sku !== '') {
        $dup = proc_row($krf, "SELECT item_name FROM inventory_purchase_item_master WHERE sku = ? AND item_id <> ? LIMIT 1", 'si', [$sku, $id]);
        if ($dup) {
            throw new Exception("SKU {$sku} is already used by '{$dup['item_name']}'.");
        }
    }

    // Pack variants from the form: u_id[], u_unit[], u_size[], u_pack_qty[], u_price[], u_mrp[], u_status[]
    $units = [];
    $uUnit = (array) ($_POST['u_unit'] ?? []);
    foreach ($uUnit as $k => $u) {
        $u = strtoupper(trim((string) $u));
        $size = trim((string) ($_POST['u_size'][$k] ?? ''));
        if ($u === '' && $size === '') {
            continue;
        }
        if (!$uomOk($u)) {
            throw new Exception('Pack row ' . ($k + 1) . ': please choose its unit.');
        }
        $units[] = [
            'id'     => (int) ($_POST['u_id'][$k] ?? 0),
            'unit'   => $u,
            'size'   => mb_substr($size, 0, 50),
            'pack'   => item_num($_POST['u_pack_qty'][$k] ?? 1, 'Pack quantity') ?: 1,
            'price'  => item_num($_POST['u_price'][$k] ?? 0, 'Pack price'),
            'mrp'    => item_num($_POST['u_mrp'][$k] ?? 0, 'Pack MRP'),
            'status' => (($_POST['u_status'][$k] ?? 'Active') === 'Inactive') ? 'Inactive' : 'Active',
        ];
    }

    $half = round($gst / 2, 2);
    // Photo: saved once everything above is valid (an error below rolls back the row, the file stays unused)
    $photoPath = item_save_photo();
    $krf->begin_transaction();
    try {
        if ($id > 0) {
            if (!proc_row($krf, "SELECT 1 FROM inventory_purchase_item_master WHERE item_id = ? FOR UPDATE", 'i', [$id])) {
                throw new Exception('Item not found.');
            }
            if ($sku === '') {
                $sku = proc_row($krf, "SELECT sku FROM inventory_purchase_item_master WHERE item_id = ?", 'i', [$id])['sku'] ?? '';
            }
            proc_exec($krf,
                "UPDATE inventory_purchase_item_master SET item_name = ?, sku = ?, category_id = ?, subcategory_id = ?,
                        base_uom = ?, purchase_uom = ?, conversion_factor = ?, hsn_code = ?, cgst = ?, sgst = ?, igst = ?,
                        tax_percent = ?, purchase_price = ?, mrp = ?, min_stock = ?, description = ?,
                        sale_uom = ?, batch_required = ?, expiry_required = ?, serial_required = ?
                 WHERE item_id = ?",
                'sssissdsddddddds' . 'siii' . 'i',
                [$name, $sku, $cat, $subcat, $base, $purchase, $conv, $hsn, $half, $half, $gst, $gst, $price, $mrp, $minStock, $desc,
                 $sale, $batchReq, $expiryReq, $serialReq, $id]);
            $hist = 'EDITED';
        } else {
            if ($sku === '') {
                $sku = item_new_sku($krf, $name);
            }
            $stmt = proc_exec($krf,
                "INSERT INTO inventory_purchase_item_master
                    (item_name, sku, category_id, subcategory_id, base_uom, purchase_uom, sale_uom, conversion_factor, hsn_code,
                     cgst, sgst, igst, tax_percent, purchase_price, mrp, min_stock, description, batch_required, expiry_required, serial_required, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')",
                'sssisssds' . 'ddddddd' . 's' . 'iii',
                [$name, $sku, $cat, $subcat, $base, $purchase, $sale, $conv, $hsn, $half, $half, $gst, $gst, $price, $mrp, $minStock, $desc,
                 $batchReq, $expiryReq, $serialReq]);
            $id = (int) $stmt->insert_id;
            $stmt->close();
            $hist = 'CREATED';
        }

        // Pack variants: update the ones that exist, add new ones. Rows left out are made Inactive (kept for old POs).
        $keep = [];
        foreach ($units as $u) {
            if ($u['id'] > 0 && proc_row($krf, "SELECT 1 FROM inventory_purchase_item_units WHERE item_unit_id = ? AND item_id = ?", 'ii', [$u['id'], $id])) {
                proc_exec($krf,
                    "UPDATE inventory_purchase_item_units SET unit = ?, unit_size = ?, pack_qty = ?, purchase_price = ?, mrp = ?, status = ?
                     WHERE item_unit_id = ?",
                    'ssdddsi', [$u['unit'], $u['size'], $u['pack'], $u['price'], $u['mrp'], $u['status'], $u['id']]);
                $keep[] = $u['id'];
            } else {
                $stmt = proc_exec($krf,
                    "INSERT INTO inventory_purchase_item_units (item_id, unit, unit_size, pack_qty, purchase_price, mrp, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?)",
                    'issddds', [$id, $u['unit'], $u['size'], $u['pack'], $u['price'], $u['mrp'], $u['status']]);
                $keep[] = (int) $stmt->insert_id;
                $stmt->close();
            }
        }
        if ($keep) {
            $in = implode(',', array_map('intval', $keep));
            proc_exec($krf, "UPDATE inventory_purchase_item_units SET status = 'Inactive' WHERE item_id = ? AND item_unit_id NOT IN ($in)", 'i', [$id]);
        } else {
            proc_exec($krf, "UPDATE inventory_purchase_item_units SET status = 'Inactive' WHERE item_id = ?", 'i', [$id]);
        }

        if ($photoPath !== '' || $removePhoto) {
            proc_exec($krf, "UPDATE inventory_purchase_item_master SET photo_path = ? WHERE item_id = ?", 'si', [$photoPath !== '' ? $photoPath : null, $id]);
        }
        // Link to the HSN Master (or no HSN)
        proc_exec($krf, "UPDATE inventory_purchase_item_master SET hsn_id = ? WHERE item_id = ?", 'ii', [$hsnId > 0 ? $hsnId : null, $id]);
        proc_history($krf, 'ITEM', $id, $name, $hist, 'SKU ' . $sku);
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return $id;
}

/** ITEM-<3 letters><3 digits>, the same pattern as existing items. */
function item_new_sku(mysqli $krf, string $name): string
{
    $p = str_pad(strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 3)), 3, 'X');
    for ($i = 0; $i < 100; $i++) {
        $sku = 'ITEM-' . $p . random_int(100, 999);
        if (!proc_row($krf, "SELECT 1 FROM inventory_purchase_item_master WHERE sku = ?", 's', [$sku])) {
            return $sku;
        }
    }
    return 'ITEM-' . $p . random_int(1000, 99999);
}

function item_toggle(mysqli $krf, int $id): string
{
    $r = proc_row($krf, "SELECT item_name, status FROM inventory_purchase_item_master WHERE item_id = ?", 'i', [$id]);
    if (!$r) {
        throw new Exception('Item not found.');
    }
    $new = ($r['status'] === 'Inactive') ? 'Active' : 'Inactive';
    $krf->begin_transaction();
    try {
        proc_exec($krf, "UPDATE inventory_purchase_item_master SET status = ? WHERE item_id = ?", 'si', [$new, $id]);
        proc_history($krf, 'ITEM', $id, $r['item_name'], 'STATUS', 'Status changed to ' . $new);
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return $new;
}
