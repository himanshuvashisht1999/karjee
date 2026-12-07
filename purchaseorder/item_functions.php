<?php
/*
 * Item master (Tally-style stock item): save, opening stock, unit helpers.
 *
 *   base_uom          unit stock is counted in
 *   purchase_uom      alternate unit (= base_uom when there is none)
 *   conversion_factor 1 alternate unit = conversion_factor base units (1 when there is no alternate unit)
 *   gst_taxability    Taxable / Exempt / Nil Rated; tax_percent = the one GST rate
 *                     (cgst = sgst = half, igst = rate are kept filled for older screens)
 *   unit_size         pack size text (one pack size = one item); pack_qty = contents per pack
 *                     (seeds per packet for a seed pack); pack_weight_g = packet weight (seed packs)
 *   seed_id, is_main_pack  seed packs only (category type SEED), see seed_link.php
 *   inventory_opening_stock: opening qty per location (base unit); changing it moves stock by the difference
 */
require_once __DIR__ . '/po_common.php';
require_once __DIR__ . '/seed_link.php';

const PO_GST_TAXABILITY = ['Taxable', 'Exempt', 'Nil Rated'];

/** Units of measure: code => [name, type, decimals, uqc, for_items, status]. */
function po_units(mysqli $conn): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = [];
    $res = $conn->query("SELECT * FROM inventory_uom_master ORDER BY uom_name");
    while ($res && ($r = $res->fetch_assoc())) {
        $cache[strtoupper($r['uom_code'])] = [
            'code' => $r['uom_code'],
            'name' => $r['uom_name'],
            'type' => $r['uom_type'],
            'decimals' => (int)($r['decimal_places'] ?? 2),
            'uqc' => $r['uqc'] ?? '',
            'for_items' => (int)($r['for_items'] ?? 1),
            'status' => (int)($r['status'] ?? 1),
        ];
    }
    return $cache;
}

/** Decimal places allowed for a unit (2 when the unit is not in the UOM Master). */
function po_unit_decimals(mysqli $conn, ?string $code): int
{
    $u = po_units($conn)[strtoupper((string)$code)] ?? null;
    return $u ? max(0, (int)$u['decimals']) : 2;
}

/** Error text when $qty has more decimals than the unit allows (e.g. 2.5 packets), else ''. */
function po_qty_decimals_error(mysqli $conn, float $qty, ?string $unit, string $what): string
{
    $dec = po_unit_decimals($conn, $unit);
    if (abs(round($qty, $dec) - $qty) > 0.0000001) {
        return $dec === 0
            ? "$what: $unit is counted in whole numbers ($qty is not allowed)."
            : "$what: $unit allows $dec decimal places ($qty is not allowed).";
    }
    return '';
}

/** Units of an item for orders: base, and alternate when it is set up properly. */
function po_item_units(array $item): array
{
    $base = (string)($item['base_uom'] ?? '');
    $alt = (string)($item['purchase_uom'] ?? '');
    $f = (float)($item['conversion_factor'] ?? 1);
    $altOk = ($alt !== '' && $alt !== $base && $f > 0 && abs($f - 1) > 0.0000001);
    return [
        'base' => $base,
        'alt' => $altOk ? $alt : '',
        'factor' => $altOk ? $f : 1.0,
        // an alternate unit was chosen but "1 Box = ? Nos" was never filled in
        'conversion_missing' => ($alt !== '' && $alt !== $base && !$altOk),
    ];
}

/** Opening stock rows of an item with location names. */
function po_item_opening(mysqli $conn, int $itemId): array
{
    $map = po_location_map();
    $rows = [];
    $res = $conn->query("SELECT location_id, quantity, rate FROM inventory_opening_stock WHERE item_id = $itemId ORDER BY location_id");
    while ($res && ($r = $res->fetch_assoc())) {
        $r['location_name'] = $map[$r['location_id']] ?? ('Location #' . $r['location_id']);
        $rows[] = $r;
    }
    return $rows;
}

/**
 * Save an item from the shared item form ($post = $_POST, $files = $_FILES).
 * Returns ['status' => 'success', 'message', 'new_id', 'new_name', 'sku'] or an error.
 *
 * Seed rules (seed_link.php): in a SEED category the item is a pack of one seed:
 *   seed_mode 'existing' + seed_id, or seed_mode 'new' + ns_* fields (the seed is made in the
 *   same save). The item's category / sub category are the seed's. In an ITEM category the item
 *   has no seed; a seed pack cannot move to an ITEM category.
 */
function po_save_item(mysqli $conn, array $post, array $files = []): array
{
    $id = (int)($post['edit_item_id'] ?? ($post['item_id'] ?? 0));
    $name = trim(preg_replace('/\s+/', ' ', (string)($post['item_name'] ?? '')));
    $sku = trim((string)($post['sku'] ?? ''));
    $cat = trim((string)($post['category_id'] ?? ''));
    $subcat = (int)($post['subcategory_id'] ?? 0);
    $base = strtoupper(trim((string)($post['base_uom'] ?? '')));
    $alt = strtoupper(trim((string)($post['purchase_uom'] ?? '')));
    $factor = (float)($post['conversion_factor'] ?? 0);
    $tax = trim((string)($post['gst_taxability'] ?? ''));
    $rate = (float)($post['tax_percent'] ?? 0);
    $hsn = trim((string)($post['hsn_code'] ?? ''));
    $packSize = trim((string)($post['unit_size'] ?? ''));
    $packQty = (float)($post['pack_qty'] ?? 0);
    $packWeight = (float)($post['pack_weight_g'] ?? 0);
    $price = (float)($post['purchase_price'] ?? 0);
    $mrp = (float)($post['mrp'] ?? 0);
    $minStock = (float)($post['min_stock'] ?? 0);
    $batch = !empty($post['batch_required']) ? 1 : 0;
    $expiry = !empty($post['expiry_required']) ? 1 : 0;
    $desc = trim((string)($post['description'] ?? ''));
    $user = po_user();

    // ---- checks ----
    $err = [];
    if ($cat === '') $err[] = 'Choose the category.';
    if ($base === '') $err[] = 'Choose the base unit.';
    $units = po_units($conn);
    $old = null;
    if ($id > 0) {
        $old = $conn->query("SELECT * FROM inventory_purchase_item_master WHERE item_id = $id")->fetch_assoc();
        if (!$old) {
            return ['status' => 'error', 'message' => 'Item not found. It may have been deleted.'];
        }
    }

    // ---- category type: seed pack or plain item ----
    $catType = $cat !== '' ? po_cat_type($conn, $cat) : '';
    if ($cat !== '' && $catType === '') {
        return ['status' => 'error', 'message' => 'The chosen category was not found. Refresh the category list.'];
    }
    $subName = $subcat > 0 ? po_subcat_name($conn, $subcat, $cat) : null;
    if ($subcat > 0 && $subName === null) {
        $err[] = 'The sub category does not belong to the chosen category.';
    }
    $oldSeedId = $old ? po_seed_id_value($old['seed_id']) : 0;
    $seedMode = '';        // 'existing' / 'new' for a seed pack
    $seedId = 0;
    $seed = null;          // existing seed row
    $newSeed = null;       // data for po_seed_create
    $seedName = '';
    if ($catType === 'ITEM') {
        if ($oldSeedId > 0) {
            $s = po_seed_row($conn, $oldSeedId);
            return ['status' => 'error', 'message' => 'This item is a pack of seed "' . ($s['SeedName'] ?? ('#' . $oldSeedId))
                . '", so it can only be in a Seed category. To stop buying it, make it Inactive.'];
        }
    } elseif ($catType === 'SEED') {
        $seedMode = (string)($post['seed_mode'] ?? '');
        if ($subcat <= 0) {
            $err[] = 'Choose the sub category (crop): seed packs need it.';
        } elseif ($seedMode === 'existing') {
            $seedId = po_seed_id_value($post['seed_id'] ?? '');
            $seed = $seedId > 0 ? po_seed_row($conn, $seedId) : null;
            if (!$seed) {
                $err[] = 'Choose the seed of this pack, or make a new seed.';
            } elseif (trim((string)$seed['CategoryID']) !== $cat || (int)$seed['SubCategoryID'] !== $subcat) {
                $err[] = 'Seed "' . $seed['SeedName'] . '" is in another category / crop. Choose the category and crop of the seed.';
            } elseif (strcasecmp((string)$seed['Status'], 'Inactive') === 0 && (!$old || $oldSeedId !== $seedId)) {
                $err[] = 'Seed "' . $seed['SeedName'] . '" is Inactive in Seed Master. Make it Active there first.';
            } else {
                $seedName = trim((string)$seed['SeedName']);
            }
        } elseif ($seedMode === 'new') {
            $newSeed = [
                'category_id' => $cat,
                'subcategory_id' => $subcat,
                'variety' => trim((string)($post['ns_variety'] ?? '')),
                'type' => trim((string)($post['ns_type'] ?? '')),
                'brand' => trim((string)($post['ns_brand'] ?? '')),
                'company' => trim((string)($post['ns_company'] ?? '')),
                'seed_name' => trim(preg_replace('/\s+/', ' ', (string)($post['ns_seed_name'] ?? ''))),
                'growingdays' => trim((string)($post['ns_growingdays'] ?? '')),
                'vendor_id' => trim((string)($post['ns_vendor_id'] ?? '')),
                'login' => trim((string)($_SESSION['loginid'] ?? $user)),
            ];
            if ($newSeed['variety'] === '') {
                $err[] = 'Enter the variety of the new seed.';
            }
            if (!in_array($newSeed['type'], PO_SEED_TYPES, true)) {
                $err[] = 'Choose the seed type of the new seed.';
            }
            $seedName = $newSeed['seed_name'] !== '' ? $newSeed['seed_name'] : po_seed_auto_name((string)$subName, $newSeed['variety']);
        } else {
            $err[] = 'Choose the seed of this pack, or make a new seed.';
        }
    }
    if ($packWeight < 0) $err[] = 'The packet weight cannot be below 0.';
    if ($catType === 'SEED' && $packSize === '' && $packWeight > 0) {
        $packSize = po_seed_num_text($packWeight) . ' g';
    }
    // seed packs: empty name = "<seed name> - <pack size>"
    if ($name === '' && $catType === 'SEED' && $seedName !== '') {
        $name = $seedName . ($packSize !== '' ? ' - ' . $packSize : '');
    }
    // (a seed pack without its seed already has an error above; its name comes from the seed)
    if ($name === '' && !($catType === 'SEED' && $seedName === '')) $err[] = 'Enter the item name.';
    if (mb_strlen($name) > 250) $err[] = 'The item name is too long.';

    if ($base !== '' && !isset($units[$base]) && !($old && strtoupper((string)$old['base_uom']) === $base)) {
        $err[] = "Unit $base is not in the UOM Master.";
    }
    if ($alt === '' || $alt === $base) {
        $alt = $base;
        $factor = 1.0;
    } else {
        if (!isset($units[$alt]) && !($old && strtoupper((string)$old['purchase_uom']) === $alt)) {
            $err[] = "Unit $alt is not in the UOM Master.";
        }
        if (!($factor > 0) || abs($factor - 1) < 0.0000001) {
            $err[] = "Enter how many $base are in 1 $alt (or choose \"None\" as alternate unit).";
        }
    }
    if (!in_array($tax, PO_GST_TAXABILITY, true)) {
        $err[] = 'Choose GST taxability (Taxable, Exempt or Nil Rated).';
    } elseif ($tax === 'Taxable') {
        if (!($rate > 0) || $rate > 100) $err[] = 'Enter the GST rate (above 0).';
        if ($hsn === '') $err[] = 'Enter the HSN code (needed for a taxable item).';
    } else {
        $rate = 0.0;
    }
    if ($price < 0 || $mrp < 0 || $minStock < 0 || $packQty < 0) $err[] = 'Rates, reorder level and contents cannot be below 0.';
    if ($packQty <= 0) $packQty = 1.0;

    // opening stock rows (only when the form sent its opening section)
    $opening = null;
    if (!empty($post['opening_present'])) {
        $opening = [];
        $locs = (array)($post['op_location'] ?? []);
        $qtys = (array)($post['op_qty'] ?? []);
        $rates = (array)($post['op_rate'] ?? []);
        foreach ($locs as $k => $loc) {
            $loc = (int)$loc;
            $q = (float)($qtys[$k] ?? 0);
            $r = (float)($rates[$k] ?? 0);
            if ($loc <= 0) {
                if ($q != 0) $err[] = 'Opening stock: choose the location for every row.';
                continue;
            }
            if (isset($opening[$loc])) {
                $err[] = 'Opening stock: each location only once.';
                continue;
            }
            if ($q < 0 || $r < 0) $err[] = 'Opening stock and rate cannot be below 0.';
            if ($base !== '' && ($e = po_qty_decimals_error($conn, $q, $base, 'Opening stock')) !== '') $err[] = $e;
            $opening[$loc] = [$q, $r];
        }
    }
    if ($err) {
        return ['status' => 'error', 'message' => implode(' ', array_unique($err))];
    }

    // base unit cannot change once the item has stock movements or order lines in the old unit
    if ($old && strtoupper((string)$old['base_uom']) !== $base && trim((string)$old['base_uom']) !== '') {
        $used = $conn->query("SELECT (SELECT COUNT(*) FROM inventory_transactions_log WHERE item_id = $id)
                                   + (SELECT COUNT(*) FROM inventory_purchase_order_items WHERE item_id = $id) AS n")->fetch_assoc();
        if ((int)$used['n'] > 0) {
            return ['status' => 'error', 'message' => "The base unit cannot be changed from {$old['base_uom']} to $base: this item already has stock or orders counted in {$old['base_uom']}. Make a new item instead."];
        }
    }

    $esc = $conn->real_escape_string($name);
    $dup = $conn->query("SELECT item_name, sku FROM inventory_purchase_item_master WHERE LOWER(item_name) = LOWER('$esc') AND item_id <> $id LIMIT 1");
    if ($dup && ($d = $dup->fetch_assoc())) {
        return ['status' => 'error', 'message' => "An item named \"{$d['item_name']}\" already exists" . ($d['sku'] ? " (code {$d['sku']})" : '') . '.'
            . ($catType === 'SEED' ? ' This seed may already have a pack of this size; otherwise enter another pack size or item name.' : '')];
    }
    if ($sku !== '') {
        $skuEsc = $conn->real_escape_string($sku);
        $dup = $conn->query("SELECT item_name FROM inventory_purchase_item_master WHERE sku = '$skuEsc' AND item_id <> $id LIMIT 1");
        if ($dup && ($d = $dup->fetch_assoc())) {
            return ['status' => 'error', 'message' => "Item code $sku is already used by \"{$d['item_name']}\"."];
        }
    }

    // photo (saved before the database; an unused file is harmless)
    $photo = '';
    if (isset($files['item_photo']) && (int)$files['item_photo']['error'] === 0) {
        $ext = strtolower(pathinfo((string)$files['item_photo']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            return ['status' => 'error', 'message' => 'The photo must be a JPG, PNG, GIF or WEBP image.'];
        }
        $dir = dirname(__DIR__) . '/uploads/items/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $file = 'item_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
        if (@move_uploaded_file($files['item_photo']['tmp_name'], $dir . $file)) {
            $photo = 'uploads/items/' . $file;
        }
    }

    $half = round($rate / 2, 2);
    $taxNull = $tax;
    $skuOrNull = $sku !== '' ? $sku : null;
    $hsnOrNull = $hsn !== '' ? $hsn : null;
    $packOrNull = $packSize !== '' ? mb_substr($packSize, 0, 50) : null;
    $weightOrNull = $packWeight > 0 ? round($packWeight, 3) : null;
    $wantMain = !empty($post['is_main_pack']);
    if ($newSeed !== null) {
        $newSeed['photo_path'] = $photo;
        $newSeed['weight'] = $packWeight;      // the first pack of a new seed is its main pack
        $newSeed['count'] = $packQty > 1 ? $packQty : 0;
    }

    return po_transaction($conn, function (mysqli $c) use ($id, $name, $skuOrNull, $cat, $subcat, $base, $alt, $factor, $hsnOrNull, $taxNull, $half, $rate,
        $packOrNull, $packQty, $weightOrNull, $price, $mrp, $minStock, $batch, $expiry, $desc, $photo, $opening, $user,
        $catType, $seedId, $newSeed, $oldSeedId, $wantMain) {
        if ($id > 0) {
            $sql = "UPDATE inventory_purchase_item_master SET
                        item_name = ?, sku = ?, category_id = ?, subcategory_id = ?,
                        base_uom = ?, purchase_uom = ?, sale_uom = ?, conversion_factor = ?,
                        hsn_code = ?, gst_taxability = ?, cgst = ?, sgst = ?, igst = ?, tax_percent = ?,
                        unit_size = ?, pack_qty = ?, pack_weight_g = ?, purchase_price = ?, mrp = ?, min_stock = ?,
                        batch_required = ?, expiry_required = ?, serial_required = 0, description = ?"
                . ($photo !== '' ? ", photo_path = ?" : "") . " WHERE item_id = ?";
            $stmt = $c->prepare($sql);
            $types = "sssisssdssddddsdddddiis";
            $params = [$name, $skuOrNull, $cat, $subcat, $base, $alt, $base, $factor, $hsnOrNull, $taxNull, $half, $half, $rate, $rate,
                $packOrNull, $packQty, $weightOrNull, $price, $mrp, $minStock, $batch, $expiry, $desc];
            if ($photo !== '') {
                $types .= "s";
                $params[] = $photo;
            }
            $types .= "i";
            $params[] = $id;
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $stmt->close();
            $itemId = $id;
        } else {
            $stmt = $c->prepare("INSERT INTO inventory_purchase_item_master
                (item_name, sku, category_id, subcategory_id, base_uom, purchase_uom, sale_uom, conversion_factor,
                 hsn_code, gst_taxability, cgst, sgst, igst, tax_percent, unit_size, pack_qty, pack_weight_g, purchase_price, mrp, min_stock,
                 batch_required, expiry_required, serial_required, description, photo_path, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, 'Active')");
            $stmt->bind_param("sssisssdssddddsdddddiiss", $name, $skuOrNull, $cat, $subcat, $base, $alt, $base, $factor, $hsnOrNull, $taxNull,
                $half, $half, $rate, $rate, $packOrNull, $packQty, $weightOrNull, $price, $mrp, $minStock, $batch, $expiry, $desc, $photo);
            $stmt->execute();
            $itemId = (int)$stmt->insert_id;
            $stmt->close();
            if ($skuOrNull === null) {
                $prefix = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name), 0, 3));
                $auto = 'ITEM-' . ($prefix !== '' ? $prefix : 'X') . $itemId;
                $c->query("UPDATE inventory_purchase_item_master SET sku = '" . $c->real_escape_string($auto) . "' WHERE item_id = $itemId");
            }
        }

        // ---- seed link ----
        $seedMsg = '';
        if ($catType === 'SEED') {
            if ($newSeed !== null) {
                $seedId = po_seed_create($c, $newSeed);
                $seedMsg = ' New seed #' . $seedId . ' made in Seed Master.';
            }
            $sidStr = (string)$seedId;
            $st = $c->prepare("UPDATE inventory_purchase_item_master SET seed_id = ? WHERE item_id = ?");
            $st->bind_param('si', $sidStr, $itemId);
            $st->execute();
            $st->close();
            if ($oldSeedId > 0 && $oldSeedId !== $seedId) {
                // the pack moved to another seed: it is no main pack of the old seed any more
                $c->query("UPDATE inventory_purchase_item_master SET is_main_pack = 0 WHERE item_id = $itemId");
                po_seed_set_main_pack($c, $oldSeedId, 0);
                po_seed_sync_from_main_pack($c, $oldSeedId);
            }
            if ($wantMain) {
                po_seed_set_main_pack($c, $seedId, $itemId);
            } else {
                $c->query("UPDATE inventory_purchase_item_master SET is_main_pack = 0 WHERE item_id = $itemId AND is_main_pack = 1");
                po_seed_set_main_pack($c, $seedId, 0);   // another pack, or this one when it is the only pack
            }
            po_seed_sync_from_main_pack($c, $seedId);
        } else {
            $c->query("UPDATE inventory_purchase_item_master SET seed_id = NULL, is_main_pack = 0
                       WHERE item_id = $itemId AND (seed_id IS NOT NULL OR is_main_pack <> 0)");
        }

        // opening stock: move stock by the difference per location
        $openMsg = '';
        if ($opening !== null) {
            $map = po_location_map();
            $existing = [];
            $res = $c->query("SELECT location_id, quantity, rate FROM inventory_opening_stock WHERE item_id = $itemId FOR UPDATE");
            while ($r = $res->fetch_assoc()) {
                $existing[(int)$r['location_id']] = [(float)$r['quantity'], (float)$r['rate']];
            }
            $locIds = array_unique(array_merge(array_keys($existing), array_keys($opening)));
            foreach ($locIds as $loc) {
                $newQ = $opening[$loc][0] ?? 0.0;
                $newR = $opening[$loc][1] ?? ($existing[$loc][1] ?? 0.0);
                $oldQ = $existing[$loc][0] ?? 0.0;
                $diff = round($newQ - $oldQ, 3);
                $locName = $map[$loc] ?? "Location #$loc";
                if (abs($diff) > 0.0000001) {
                    if ($diff < 0) {
                        $have = po_stock_qty($c, $itemId, $loc, true);
                        if ($have + $diff < -0.0000001) {
                            throw new Exception("Opening stock at $locName cannot go down to $newQ: only $have is in stock there now (the rest was already used or sent).");
                        }
                    }
                    // trans_type is an enum (IN/OUT/ADJ/TRANSFER_*): opening stock = ADJ with reference OPENING
                    po_move_stock($c, $itemId, $loc, $diff, 'ADJ', 'OPENING', $itemId,
                        "Opening stock at $locName set to $newQ (was $oldQ) by $user");
                    $openMsg = ' Opening stock updated.';
                }
                if ($newQ <= 0) {
                    $c->query("DELETE FROM inventory_opening_stock WHERE item_id = $itemId AND location_id = $loc");
                } else {
                    $st = $c->prepare("INSERT INTO inventory_opening_stock (item_id, location_id, quantity, rate, created_by)
                                       VALUES (?, ?, ?, ?, ?)
                                       ON DUPLICATE KEY UPDATE quantity = VALUES(quantity), rate = VALUES(rate),
                                                               updated_by = VALUES(created_by), updated_at = NOW()");
                    $st->bind_param("iidds", $itemId, $loc, $newQ, $newR, $user);
                    $st->execute();
                    $st->close();
                }
            }
        }

        $row = $c->query("SELECT item_name, sku, seed_id, is_main_pack FROM inventory_purchase_item_master WHERE item_id = $itemId")->fetch_assoc();
        return ['status' => 'success', 'message' => "Item \"{$row['item_name']}\" saved." . $seedMsg . $openMsg,
                'new_id' => $itemId, 'new_name' => $row['item_name'], 'sku' => $row['sku'],
                'seed_id' => po_seed_id_value($row['seed_id']), 'is_main_pack' => (int)$row['is_main_pack']];
    });
}
