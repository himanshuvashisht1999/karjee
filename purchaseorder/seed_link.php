<?php
/*
 * Seeds and their packs, for Inventory (purchaseorder/). Rules agreed with the user on 2026-12-07:
 *
 *  - Category type (plant_category_master.category_type, sql/05):
 *      SEED = every item in it is a seed pack and must be linked to a seed (seed_master);
 *      ITEM = never linked. Sub categories and items follow their main category.
 *  - One seed = one seed_master row. Each pack size = one item with seed_id = SeedID.
 *  - In Inventory a seed is made from the item form (Seed category, "+ New seed"), together
 *    with its first pack (the main pack), in the same save.
 *  - The Orders module Seed Master (krf-orderandsales/: seedmaster_review.php, addNewSeed.php,
 *    Excel import) works exactly as before, the user's choice "for now" (2026-12-07): it writes
 *    seed_master only and does not use this file. A seed added there gets its pack when Inventory
 *    needs one (po_item_for_seed -> po_seed_make_main_pack, Seed categories only).
 *  - Each seed has one main pack (is_main_pack = 1): the pack demand orders buy. Its seeds
 *    per packet (pack_qty) and weight (pack_weight_g) are copied to seed_master
 *    CountPerPackate / WeightPerPacket (which the demand uses) when the pack is saved.
 *  - po_seed_set_pack_values, po_seed_ensure_main_pack, po_seed_sync_items and po_seed_usage
 *    are not used for now: they are for linking Seed Master later (weight / count to the main
 *    pack, packs follow a seed edit, delete only an unused seed). Tested on 2026-12-07.
 *
 * The functions throw RuntimeException with a message for the user. Call them inside a
 * transaction with mysqli errors turned into exceptions (po_transaction does that).
 */

const PO_SEED_TYPES = ['Hybrid', 'Open Pollinated', 'Desi'];

/** '148' -> 148; empty, 0 or not a number -> 0 */
function po_seed_id_value($value): int
{
    $s = trim((string)$value);
    return (ctype_digit($s) && (int)$s > 0) ? (int)$s : 0;
}

/** 'SEED', 'ITEM', or '' when the category does not exist. */
function po_cat_type(mysqli $c, string $catId): string
{
    $catId = trim($catId);
    if ($catId === '') {
        return '';
    }
    $st = $c->prepare("SELECT category_type FROM plant_category_master WHERE CategoryID = ? LIMIT 1");
    if (!$st) {
        throw new RuntimeException('The category type column is missing: run purchaseorder/sql/05 first.');
    }
    $st->bind_param('s', $catId);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$row) {
        return '';
    }
    return strtoupper(trim((string)$row['category_type'])) === 'SEED' ? 'SEED' : 'ITEM';
}

/** Name of a sub category when it belongs to the category, else null. */
function po_subcat_name(mysqli $c, int $subId, string $catId): ?string
{
    if ($subId <= 0) {
        return null;
    }
    $st = $c->prepare("SELECT SubCategoryName FROM plant_subcategory_master WHERE SubCategoryID = ? AND CategoryID = ? LIMIT 1");
    $st->bind_param('is', $subId, $catId);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    return $row ? trim((string)$row['SubCategoryName']) : null;
}

function po_seed_row(mysqli $c, int $seedId, bool $forUpdate = false): ?array
{
    if ($seedId <= 0) {
        return null;
    }
    $res = $c->query("SELECT * FROM seed_master WHERE SeedID = $seedId LIMIT 1" . ($forUpdate ? " FOR UPDATE" : ""));
    $row = $res ? $res->fetch_assoc() : null;
    return $row ?: null;
}

/** Seed name the way Seed Master makes it: "<crop> <variety>". */
function po_seed_auto_name(string $crop, string $variety): string
{
    return trim(preg_replace('/\s+/', ' ', trim($crop) . ' ' . trim($variety)));
}

/** Project id for new seeds: the user's project, else the one most seeds use. */
function po_seed_project(mysqli $c): string
{
    $p = trim((string)($_SESSION['projectid'] ?? ''));
    if ($p !== '') {
        return $p;
    }
    $res = $c->query("SELECT ProjectId FROM seed_master WHERE ProjectId IS NOT NULL AND ProjectId <> ''
                      GROUP BY ProjectId ORDER BY COUNT(*) DESC LIMIT 1");
    $row = $res ? $res->fetch_assoc() : null;
    return $row ? (string)$row['ProjectId'] : '';
}

/**
 * Seed type as it is saved: Hybrid / Open Pollinated / Desi, or a type some seed already
 * has (old seeds use e.g. NORMAL), spelled the way it is saved. '' when not allowed.
 */
function po_seed_type_value(mysqli $c, string $type): string
{
    $type = trim($type);
    if ($type === '') {
        return '';
    }
    foreach (PO_SEED_TYPES as $t) {
        if (strcasecmp($t, $type) === 0) {
            return $t;
        }
    }
    $st = $c->prepare("SELECT TypeOfSeed FROM seed_master WHERE LOWER(TRIM(TypeOfSeed)) = LOWER(?) LIMIT 1");
    $st->bind_param('s', $type);
    $st->execute();
    $row = $st->get_result()->fetch_row();
    $st->close();
    return $row ? trim((string)$row[0]) : '';
}

/**
 * Make a new seed (Inventory item form or Seed Master). $d keys:
 *   category_id, subcategory_id, variety, type, brand, company, seed_name (optional),
 *   growingdays, vendor_id, description, photo_path, other_photos (JSON, optional),
 *   weight (g), count (seeds per packet), login, status (optional, default Active),
 *   sku (optional: used when free, else a new code is made), project (optional)
 * Returns the new SeedID. The caller makes the first pack (item form, or po_seed_make_main_pack).
 */
function po_seed_create(mysqli $c, array $d): int
{
    $cat = trim((string)($d['category_id'] ?? ''));
    $sub = (int)($d['subcategory_id'] ?? 0);
    if (po_cat_type($c, $cat) !== 'SEED') {
        throw new RuntimeException('A seed can only be made in a Seed category.');
    }
    $crop = po_subcat_name($c, $sub, $cat);
    if ($crop === null) {
        throw new RuntimeException('Choose the sub category (crop) of the new seed.');
    }
    $variety = trim((string)($d['variety'] ?? ''));
    if ($variety === '') {
        throw new RuntimeException('Enter the variety of the new seed.');
    }
    $type = po_seed_type_value($c, (string)($d['type'] ?? ''));
    if ($type === '') {
        throw new RuntimeException('Choose the seed type: Hybrid, Open Pollinated or Desi.');
    }
    $brand = trim((string)($d['brand'] ?? ''));
    $company = trim((string)($d['company'] ?? ''));
    $vendor = trim((string)($d['vendor_id'] ?? ''));
    if ($vendor !== '') {
        $st = $c->prepare("SELECT 1 FROM vendor_master WHERE VendorID = ? LIMIT 1");
        $st->bind_param('s', $vendor);
        $st->execute();
        $found = (bool)$st->get_result()->fetch_row();
        $st->close();
        if (!$found) {
            throw new RuntimeException('The chosen vendor was not found.');
        }
    }
    $daysRaw = trim((string)($d['growingdays'] ?? ''));
    if ($daysRaw !== '' && (!ctype_digit($daysRaw) || (int)$daysRaw > 1000)) {
        throw new RuntimeException('Growing days must be a whole number of days.');
    }
    $days = $daysRaw === '' ? 0 : (int)$daysRaw;
    $name = trim(preg_replace('/\s+/', ' ', (string)($d['seed_name'] ?? '')));
    if ($name === '') {
        $name = po_seed_auto_name($crop, $variety);
    }
    if (mb_strlen($name) > 200 || mb_strlen($variety) > 200 || mb_strlen($brand) > 100 || mb_strlen($company) > 100) {
        throw new RuntimeException('Seed name / variety is too long (200 letters), brand / company 100 letters.');
    }

    // same seed already there?
    $subStr = (string)$sub;
    $st = $c->prepare("SELECT SeedID, SeedName FROM seed_master
                       WHERE CategoryID = ? AND SubCategoryID = ? AND LOWER(TRIM(VarietyofSeed)) = LOWER(?)
                         AND TypeOfSeed = ? AND LOWER(TRIM(COALESCE(BrandName, ''))) = LOWER(?) LIMIT 1");
    $st->bind_param('sssss', $cat, $subStr, $variety, $type, $brand);
    $st->execute();
    $dup = $st->get_result()->fetch_assoc();
    $st->close();
    if ($dup) {
        throw new RuntimeException('This seed already exists: ' . $dup['SeedName'] . ' (seed #' . $dup['SeedID'] . '). Use that seed instead of making a new one.');
    }
    $st = $c->prepare("SELECT SeedID FROM seed_master WHERE LOWER(TRIM(SeedName)) = LOWER(?) LIMIT 1");
    $st->bind_param('s', $name);
    $st->execute();
    $dupName = $st->get_result()->fetch_assoc();
    $st->close();
    if ($dupName) {
        throw new RuntimeException('A seed named "' . $name . '" already exists (seed #' . $dupName['SeedID'] . '). Use that seed, or give the new seed another name (e.g. add the brand).');
    }

    if (!function_exists('generateSeedSKU')) {
        require_once dirname(__DIR__) . '/krf-orderandsales/functions/seed_functions.php';
    }
    $project = trim((string)($d['project'] ?? ''));
    if ($project === '') {
        $project = po_seed_project($c);
    }
    // seed code: the one given (form suggestion / Excel) when no seed has it, else a new one
    $sku = trim((string)($d['sku'] ?? ''));
    if ($sku !== '') {
        $st = $c->prepare("SELECT COUNT(*) FROM seed_master WHERE sku = ?");
        $st->bind_param('s', $sku);
        $st->execute();
        if ((int)$st->get_result()->fetch_row()[0] > 0) {
            $sku = '';
        }
        $st->close();
    }
    if ($sku === '') {
        $skuRes = generateSeedSKU($c, $project, $cat, $subStr, $variety, $type, $brand);
        $sku = (string)($skuRes['sku'] ?? '');
    }
    if ($sku === '') {
        throw new RuntimeException('The seed code (SKU) could not be made.');
    }

    $weight = is_numeric(trim((string)($d['weight'] ?? ''))) ? (float)$d['weight'] : 0.0;
    $count = is_numeric(trim((string)($d['count'] ?? ''))) ? (float)$d['count'] : 0.0;
    if ($weight < 0 || $count < 0) {
        throw new RuntimeException('Weight and seeds per packet cannot be below 0.');
    }
    $weightStr = $weight > 0 ? po_seed_num_text($weight) : '';
    $countStr = $count > 0 ? po_seed_num_text($count) : '';
    $desc = trim((string)($d['description'] ?? ''));
    $photo = trim((string)($d['photo_path'] ?? ''));
    $other = trim((string)($d['other_photos'] ?? ''));
    if ($other === '' || !is_array(json_decode($other, true))) {
        $other = '[]';
    }
    $login = trim((string)($d['login'] ?? ''));
    $status = strcasecmp(trim((string)($d['status'] ?? '')), 'Inactive') === 0 ? 'Inactive' : 'Active';
    $st = $c->prepare("INSERT INTO seed_master
        (SeedName, CategoryID, SubCategoryID, TypeOfSeed, VarietyofSeed, sku, BrandName, CompanyName, VendorID,
         Description, Status, WeightPerPacket, CountPerPackate, CreatedBy, ProjectId, MainPhotoPath, OtherPhotoPaths,
         growingdays, CreatedAt)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
    $st->bind_param('sssssssssssssssssi', $name, $cat, $subStr, $type, $variety, $sku, $brand, $company, $vendor,
        $desc, $status, $weightStr, $countStr, $login, $project, $photo, $other, $days);
    $st->execute();
    $newId = (int)$st->insert_id;
    $st->close();
    if ($newId <= 0) {
        throw new RuntimeException('The seed could not be saved.');
    }
    return $newId;
}

/** 10.000 -> "10", 12.5 -> "12.5" (seed_master keeps these as text) */
function po_seed_num_text(float $n): string
{
    $s = rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
    return $s === '' ? '0' : $s;
}

/** Packs (items) of a seed, main pack first. */
function po_seed_packs(mysqli $c, int $seedId): array
{
    if ($seedId <= 0) {
        return [];
    }
    $sid = $c->real_escape_string((string)$seedId);
    $res = $c->query("SELECT item_id, item_name, sku, unit_size, pack_qty, pack_weight_g, is_main_pack, status,
                             category_id, subcategory_id, base_uom
                      FROM inventory_purchase_item_master
                      WHERE seed_id = '$sid'
                      ORDER BY is_main_pack DESC, (status = 'Active') DESC, item_id ASC");
    $rows = [];
    while ($res && ($r = $res->fetch_assoc())) {
        $rows[] = $r;
    }
    return $rows;
}

/**
 * Make $itemId the main pack of its seed (and no other pack), or, with $itemId = 0,
 * pick one when the seed has none (Active first, oldest).
 */
function po_seed_set_main_pack(mysqli $c, int $seedId, int $itemId = 0): void
{
    if ($seedId <= 0) {
        return;
    }
    $sid = $c->real_escape_string((string)$seedId);
    if ($itemId <= 0) {
        $res = $c->query("SELECT item_id FROM inventory_purchase_item_master WHERE seed_id = '$sid' AND is_main_pack = 1 LIMIT 1");
        if ($res && $res->fetch_row()) {
            return;
        }
        $res = $c->query("SELECT item_id FROM inventory_purchase_item_master WHERE seed_id = '$sid'
                          ORDER BY (status = 'Active') DESC, item_id ASC LIMIT 1");
        $row = $res ? $res->fetch_row() : null;
        if (!$row) {
            return;
        }
        $itemId = (int)$row[0];
    }
    $c->query("UPDATE inventory_purchase_item_master SET is_main_pack = IF(item_id = $itemId, 1, 0)
               WHERE seed_id = '$sid' AND is_main_pack <> IF(item_id = $itemId, 1, 0)");
}

/**
 * Copy the main pack's seeds per packet and weight to seed_master (what the demand uses).
 * A value the pack does not have (blank) leaves the seed's value as it is.
 */
function po_seed_sync_from_main_pack(mysqli $c, int $seedId): void
{
    if ($seedId <= 0) {
        return;
    }
    $sid = $c->real_escape_string((string)$seedId);
    $res = $c->query("SELECT pack_qty, pack_weight_g FROM inventory_purchase_item_master
                      WHERE seed_id = '$sid' AND is_main_pack = 1 LIMIT 1");
    $main = $res ? $res->fetch_assoc() : null;
    if (!$main) {
        return;
    }
    $sets = [];
    $types = '';
    $params = [];
    $count = (float)$main['pack_qty'];
    if ($count > 1) {
        $sets[] = 'CountPerPackate = ?';
        $types .= 's';
        $params[] = po_seed_num_text($count);
    }
    $weight = (float)$main['pack_weight_g'];
    if ($main['pack_weight_g'] !== null && $weight > 0) {
        $sets[] = 'WeightPerPacket = ?';
        $types .= 's';
        $params[] = po_seed_num_text($weight);
    }
    if (!$sets) {
        return;
    }
    $types .= 'i';
    $params[] = $seedId;
    $st = $c->prepare("UPDATE seed_master SET " . implode(', ', $sets) . ", UpdateAt = NOW() WHERE SeedID = ?");
    $st->bind_param($types, ...$params);
    $st->execute();
    $st->close();
}

/** Pack size text for a weight in grams: 5 -> "5 g". */
function po_seed_size_text(float $grams): string
{
    return po_seed_num_text($grams) . ' g';
}

/** Grams in a pack size text ("5 g", "5g", "5 gm", "10 grm", "5"), or null when it is not a plain gram size. */
function po_seed_size_grams(string $size): ?float
{
    if (preg_match('/^\s*([0-9]+(?:\.[0-9]+)?)\s*(g|gm|gms|gr|grm|grms|gram|grams)?\s*$/i', $size, $m)) {
        return (float)$m[1];
    }
    return null;
}

/**
 * Make the first pack (main pack) of a seed from seed_master: name "<seed> - <weight> g",
 * PKT, seeds per packet / weight from the seed, GST Exempt, HSN 1209, batch + expiry kept.
 * Only for a seed in a Seed category. Returns the new item_id, or 0 when no pack can be made.
 */
function po_seed_make_main_pack(mysqli $c, int $seedId, string $desc = ''): int
{
    if ($seedId <= 0) {
        return 0;
    }
    $res = $c->query("SELECT s.SeedID, s.SeedName, s.CategoryID, s.SubCategoryID, s.Price, s.Status,
                             s.WeightPerPacket, s.CountPerPackate, s.MainPhotoPath, c.category_type
                      FROM seed_master s
                      LEFT JOIN plant_category_master c ON c.CategoryID = s.CategoryID
                      WHERE s.SeedID = $seedId LIMIT 1");
    $seed = $res ? $res->fetch_assoc() : null;
    if (!$seed || strtoupper(trim((string)$seed['category_type'])) !== 'SEED') {
        return 0;
    }
    $w = trim((string)$seed['WeightPerPacket']);
    $weight = (is_numeric($w) && (float)$w > 0) ? (float)$w : null;
    $n = trim((string)$seed['CountPerPackate']);
    $count = (is_numeric($n) && (float)$n > 0) ? (float)$n : 1.0;
    $size = $weight !== null ? po_seed_size_text($weight) : null;
    $seedName = trim((string)$seed['SeedName']) !== '' ? trim((string)$seed['SeedName']) : ('Seed #' . $seedId);
    $name = $size !== null ? $seedName . ' - ' . $size : $seedName;
    // item names are unique, like the item master screen keeps them
    $st = $c->prepare("SELECT item_id FROM inventory_purchase_item_master WHERE LOWER(item_name) = LOWER(?) LIMIT 1");
    if (!$st) {
        return 0;
    }
    $st->bind_param('s', $name);
    $st->execute();
    $taken = (bool)$st->get_result()->fetch_row();
    $st->close();
    if ($taken) {
        $name .= ' (seed ' . $seedId . ')';
    }
    $sku = 'SEED-' . $seedId;
    $st = $c->prepare("SELECT item_id FROM inventory_purchase_item_master WHERE sku = ? LIMIT 1");
    $st->bind_param('s', $sku);
    $st->execute();
    if ($st->get_result()->fetch_row()) {
        $sku .= '-' . time();
    }
    $st->close();
    $cat = (string)$seed['CategoryID'];
    $sub = (int)$seed['SubCategoryID'];
    $price = is_numeric(trim((string)$seed['Price'])) ? (float)$seed['Price'] : 0.0;
    $status = strcasecmp((string)$seed['Status'], 'Inactive') === 0 ? 'Inactive' : 'Active';
    $photo = trim((string)$seed['MainPhotoPath']);
    $seedStr = (string)$seedId;
    if ($desc === '') {
        $desc = 'First pack of the seed, made from Seed Master.';
    }
    $st = $c->prepare("INSERT INTO inventory_purchase_item_master
        (seed_id, is_main_pack, item_name, sku, category_id, subcategory_id, base_uom, purchase_uom, sale_uom, unit,
         conversion_factor, unit_size, pack_qty, pack_weight_g, hsn_code, gst_taxability, batch_required, expiry_required,
         purchase_price, description, photo_path, status)
        VALUES (?, 1, ?, ?, ?, ?, 'PKT', 'PKT', 'PKT', 'PKT', 1, ?, ?, ?, '1209', 'Exempt', 1, 1, ?, ?, ?, ?)");
    if (!$st) {
        return 0;
    }
    $st->bind_param('ssssisdddsss', $seedStr, $name, $sku, $cat, $sub, $size, $count, $weight, $price, $desc, $photo, $status);
    $ok = $st->execute();
    $newId = $ok ? (int)$st->insert_id : 0;
    $st->close();
    if ($newId > 0) {
        po_seed_set_main_pack($c, $seedId, $newId);
    }
    return $newId;
}

/**
 * A seed in a Seed category with no pack at all gets its main pack (e.g. after it was moved
 * into a Seed category). Returns the new item_id, or 0 when nothing was made.
 */
function po_seed_ensure_main_pack(mysqli $c, int $seedId): int
{
    if ($seedId <= 0 || po_seed_packs($c, $seedId)) {
        return 0;
    }
    return po_seed_make_main_pack($c, $seedId);
}

/**
 * Weight (g) / seeds per packet entered in Seed Master (form or Excel). They belong to the
 * seed's main pack, so they are written there and then copied to seed_master:
 *   - main pack: pack_weight_g / pack_qty set; when the weight changes, a plain gram pack
 *     size ("5 g") and a name ending in " - 5 g" follow ("... - 10 g");
 *   - no pack yet and a Seed category: the values go on the seed and its main pack is made;
 *   - not a Seed category: the values stay on the seed only.
 * A blank value leaves that value as it is. With $oldSeed (the seed_master row before the
 * save), a value equal to the seed's current value counts as not changed and is left alone,
 * so saving other seed fields never overwrites the pack with an old seed value.
 * Returns a short note for the message ('' = none).
 */
function po_seed_set_pack_values(mysqli $c, int $seedId, string $weightRaw, string $countRaw, ?array $oldSeed = null): string
{
    $weightRaw = trim($weightRaw);
    $countRaw = trim($countRaw);
    if (($weightRaw !== '' && (!is_numeric($weightRaw) || (float)$weightRaw < 0))
        || ($countRaw !== '' && (!is_numeric($countRaw) || (float)$countRaw < 0))) {
        throw new RuntimeException('Weight and count per packet must be numbers (0 or more).');
    }
    $w = ($weightRaw !== '' && (float)$weightRaw > 0) ? (float)$weightRaw : null;
    $n = ($countRaw !== '' && (float)$countRaw > 0) ? (float)$countRaw : null;
    if ($oldSeed !== null) {
        $ow = trim((string)($oldSeed['WeightPerPacket'] ?? ''));
        if ($w !== null && is_numeric($ow) && abs((float)$ow - $w) < 0.0001) {
            $w = null;
        }
        $on = trim((string)($oldSeed['CountPerPackate'] ?? ''));
        if ($n !== null && is_numeric($on) && abs((float)$on - $n) < 0.0001) {
            $n = null;
        }
    }
    if ($w === null && $n === null) {
        return '';
    }
    po_seed_set_main_pack($c, $seedId, 0);
    $packs = po_seed_packs($c, $seedId);
    $main = ($packs && (int)$packs[0]['is_main_pack'] === 1) ? $packs[0] : null;

    if (!$main) {
        $st = $c->prepare("UPDATE seed_master SET WeightPerPacket = ?, CountPerPackate = ?, UpdateAt = NOW() WHERE SeedID = ?");
        $old = po_seed_row($c, $seedId);
        $wStr = $w !== null ? po_seed_num_text($w) : (string)($old['WeightPerPacket'] ?? '');
        $nStr = $n !== null ? po_seed_num_text($n) : (string)($old['CountPerPackate'] ?? '');
        $st->bind_param('ssi', $wStr, $nStr, $seedId);
        $st->execute();
        $st->close();
        $itemId = po_seed_make_main_pack($c, $seedId);
        if ($itemId <= 0) {
            return '';
        }
        $r = $c->query("SELECT item_name FROM inventory_purchase_item_master WHERE item_id = $itemId");
        $row = $r ? $r->fetch_row() : null;
        return 'Its main pack "' . ($row ? $row[0] : '#' . $itemId) . '" was added in Inventory -> Item Master.';
    }

    $itemId = (int)$main['item_id'];
    $changed = [];
    $shownName = (string)$main['item_name'];
    if ($n !== null && abs((float)$main['pack_qty'] - $n) > 0.0001) {
        $st = $c->prepare("UPDATE inventory_purchase_item_master SET pack_qty = ? WHERE item_id = ?");
        $st->bind_param('di', $n, $itemId);
        $st->execute();
        $st->close();
        $changed[] = 'seeds per packet';
    }
    $oldW = $main['pack_weight_g'] !== null ? (float)$main['pack_weight_g'] : null;
    if ($w !== null && ($oldW === null || abs($oldW - $w) > 0.0001)) {
        $oldSize = trim((string)$main['unit_size']);
        $sizeGrams = $oldSize === '' ? null : po_seed_size_grams($oldSize);
        $newSize = $oldSize;
        $newName = (string)$main['item_name'];
        if ($oldSize === '' || ($sizeGrams !== null && ($oldW === null || abs($sizeGrams - $oldW) < 0.0001))) {
            $newSize = po_seed_size_text($w);
            $suffix = ' - ' . $oldSize;
            if ($oldSize !== '' && mb_strtolower(mb_substr($newName, -mb_strlen($suffix))) === mb_strtolower($suffix)) {
                $newName = mb_substr($newName, 0, mb_strlen($newName) - mb_strlen($suffix)) . ' - ' . $newSize;
                $st = $c->prepare("SELECT item_id FROM inventory_purchase_item_master WHERE LOWER(item_name) = LOWER(?) AND item_id <> ? LIMIT 1");
                $st->bind_param('si', $newName, $itemId);
                $st->execute();
                if ($st->get_result()->fetch_row()) {
                    $newName .= ' (seed ' . $seedId . ')';
                }
                $st->close();
            }
        }
        $st = $c->prepare("UPDATE inventory_purchase_item_master SET pack_weight_g = ?, unit_size = ?, item_name = ? WHERE item_id = ?");
        $st->bind_param('dssi', $w, $newSize, $newName, $itemId);
        $st->execute();
        $st->close();
        $changed[] = 'weight';
        $shownName = $newName;
    }
    po_seed_sync_from_main_pack($c, $seedId);
    return $changed ? 'Main pack "' . $shownName . '" in Inventory updated (' . implode(', ', $changed) . ').' : '';
}

/**
 * After a Seed Master edit: packs follow the seed. $old / $new are seed_master rows
 * (SeedName, CategoryID, SubCategoryID, Status).
 *   - name changed: packs whose name starts with the old seed name get the new name
 *     in front ("BITTER GOURD BATUK - 50g" -> "BITTER GOURD BATUK F1 - 50g"); other names stay;
 *   - category / sub category changed: all packs move;
 *   - seed made Inactive: all packs Inactive (making the seed Active again leaves the packs).
 * Returns counts for the message.
 */
function po_seed_sync_items(mysqli $c, int $seedId, array $old, array $new): array
{
    $out = ['renamed' => 0, 'moved' => 0, 'deactivated' => 0];
    $packs = po_seed_packs($c, $seedId);
    if (!$packs) {
        return $out;
    }
    $oldName = trim((string)($old['SeedName'] ?? ''));
    $newName = trim((string)($new['SeedName'] ?? ''));
    if ($oldName !== '' && $newName !== '' && $oldName !== $newName) {
        $len = mb_strlen($oldName);
        foreach ($packs as $p) {
            $name = (string)$p['item_name'];
            if (mb_strtolower(mb_substr($name, 0, $len)) !== mb_strtolower($oldName)) {
                continue;
            }
            $renamed = $newName . mb_substr($name, $len);
            $id = (int)$p['item_id'];
            $st = $c->prepare("SELECT item_id FROM inventory_purchase_item_master WHERE LOWER(item_name) = LOWER(?) AND item_id <> ? LIMIT 1");
            $st->bind_param('si', $renamed, $id);
            $st->execute();
            $taken = (bool)$st->get_result()->fetch_row();
            $st->close();
            if ($taken) {
                $renamed .= ' (seed ' . $seedId . ')';
            }
            $st = $c->prepare("UPDATE inventory_purchase_item_master SET item_name = ? WHERE item_id = ?");
            $st->bind_param('si', $renamed, $id);
            $st->execute();
            $st->close();
            $out['renamed']++;
        }
    }
    $newCat = trim((string)($new['CategoryID'] ?? ''));
    $newSub = (int)($new['SubCategoryID'] ?? 0);
    if ($newCat !== '' && ($newCat !== trim((string)($old['CategoryID'] ?? '')) || $newSub !== (int)($old['SubCategoryID'] ?? 0))) {
        $sid = (string)$seedId;
        $st = $c->prepare("UPDATE inventory_purchase_item_master SET category_id = ?, subcategory_id = ?
                           WHERE seed_id = ? AND NOT (category_id <=> ? AND subcategory_id <=> ?)");
        $st->bind_param('sissi', $newCat, $newSub, $sid, $newCat, $newSub);
        $st->execute();
        $out['moved'] = $st->affected_rows;
        $st->close();
    }
    if (strcasecmp(trim((string)($new['Status'] ?? '')), 'Inactive') === 0) {
        $sid = $c->real_escape_string((string)$seedId);
        $c->query("UPDATE inventory_purchase_item_master SET status = 'Inactive' WHERE seed_id = '$sid' AND status = 'Active'");
        $out['deactivated'] = $c->affected_rows;
    }
    return $out;
}

/**
 * Where a seed is used: [label => count], from a fixed list of the tables that keep a
 * seed id. (information_schema is not scanned: on the local copy a query that opened
 * every table crashed MySQL on 2026-12-07.) A table or column that does not exist is skipped.
 */
function po_seed_usage(mysqli $c, int $seedId): array
{
    $used = [];
    if ($seedId <= 0) {
        return $used;
    }
    $sid = $c->real_escape_string((string)$seedId);
    $places = [
        'stock items (packs)'   => ['inventory_purchase_item_master', ['seed_id']],
        'products'              => ['product_master', ['SeedId', 'ScionSeedId']],
        'sowing schedule'       => ['krf_polyhouse_sowingschedule', ['seedid']],
        'sowing plant details'  => ['krf_polyhouse_sowingplant_details', ['seedid']],
        'resowing orders'       => ['krf_resowing_production_order', ['seedid']],
        'purchase order lines'  => ['inventory_purchase_order_items', ['seed_id']],
        'receipt lines'         => ['inventory_purchase_receipt_items', ['seed_id']],
        'seed demand'           => ['inventory_purchase_demand_alerts', ['seedid']],
        'stock rows'            => ['inventory_stock_location', ['seed_id']],
        'stock log'             => ['inventory_transactions_log', ['seed_id']],
        'transfer lines'        => ['inventory_transfer_items', ['seed_id']],
    ];
    $checks = [];
    foreach ($places as $label => [$table, $cols]) {
        $where = implode(' OR ', array_map(function ($col) use ($sid) {
            return "`$col` = '$sid'";
        }, $cols));
        $checks[$label] = "SELECT COUNT(*) FROM `$table` WHERE $where";
    }
    foreach ($checks as $label => $sql) {
        try {
            $q = $c->query($sql);
        } catch (Throwable $e) {
            $q = false;
        }
        $n = $q ? (int)$q->fetch_row()[0] : 0;
        if ($n > 0) {
            $used[$label] = $n;
        }
    }
    return $used;
}
