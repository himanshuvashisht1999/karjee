<?php
/**
 * Seed Master is the one place for seeds. Procurement keeps a stock item for each seed
 * (inventory_purchase_item_master.seed_id = seed_master.SeedID) so orders, receipts and stock work the same
 * for seeds and for other items.
 *
 * This file:
 *   - finds which existing item probably is a seed (name matching), for the "Match seeds to items" page;
 *   - creates the item for a seed;
 *   - keeps seed items in step with Seed Master (sl_sync), once the admin has turned it on
 *     (proc_settings.seed_sync_on = '1', set from the match page).
 */

if (!function_exists('sl_tokens')) {

    /** Words that say nothing about which seed it is. */
    function sl_stop_words(): array
    {
        return ['f', 'f1', 'hy', 'hybrid', 'seed', 'seeds', 'g', 'gm', 'gms', 'grm', 'grms', 'gram', 'kg', 'ks', 'k', 'ltr', 'no',
            'n', 'pkt', 'packet', 'the', 'and', 'of', 'grafted', 'nongrafted', 'root', 'stock', 'rootstock', 'super'];
    }

    /** "Vnr Brinjal F1-212" -> ['vnr','brinjal','212'] */
    function sl_tokens(string $name): array
    {
        $s = strtolower($name);
        $s = preg_replace('/([a-z])([0-9])/', '$1 $2', $s);
        $s = preg_replace('/([0-9])([a-z])/', '$1 $2', $s);
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
        $stop = array_flip(sl_stop_words());
        $out = [];
        foreach (preg_split('/\s+/', trim($s)) as $t) {
            if ($t === '' || isset($stop[$t])) {
                continue;
            }
            if ($t === '1' || $t === '0') {
                continue; // the "1" of "F 1"
            }
            $out[$t] = true;
        }
        // array keys turn number words like '15' into integers: give them back as text
        return array_map('strval', array_keys($out));
    }

    /**
     * Crop and company names: they say what kind of seed it is, not which variety,
     * so they never count towards a match ("Tomato Jawan" is not "Nunhems Tomato Power Up").
     */
    function sl_generic_words(): array
    {
        return ['tomato', 'toamato', 'totamato', 'brinjal', 'chilli', 'chill', 'chilly', 'pepper', 'hot', 'capsicum', 'cabbage',
            'cauliflower', 'couliflower', 'foolgobhi', 'cucumber', 'watermelon', 'melon', 'musk', 'gourd', 'bitter', 'bottle',
            'sponge', 'spong', 'ridge', 'papaya', 'papita', 'okra', 'bhindi', 'pumpkin', 'onion', 'marigold', 'round', 'oval',
            'vnr', 'syngenta', 'sapraise', 'seminis', 'nunhems', 'clause', 'kalash', 'ksp', 'noble', 'nbh', 'ankur', 'nangwoo',
            'sungro', 'sungrow', 'akshay', 'namdhari', 'acsen', 'mahindra', 'rasi', 'sakata', 'advanta', 'mahy', 'samant', 'ns'];
    }

    function sl_same_word(string $a, string $b): bool
    {
        if ($a === $b) {
            return true;
        }
        $len = min(strlen($a), strlen($b));
        if ($len < 7 || ctype_digit($a) || ctype_digit($b)) {
            return false;
        }
        // Small spelling differences only in long words: one letter for 7, two for 8+ (shershah / shershaah, millenium / mellenium)
        return levenshtein($a, $b) <= ($len >= 8 ? 2 : 1);
    }

    /**
     * Share of the seed's variety words (not crop or company names) found in the item name, 0 to 1.
     * A seed with no variety word (just "Brinjal") never matches anything.
     */
    function sl_score(array $seedTok, array $itemTok): float
    {
        $generic = array_flip(sl_generic_words());
        // Small numbers (pack sizes like 15, 10) say nothing about the variety either
        $variety = array_values(array_filter($seedTok, function ($t) use ($generic) {
            return !isset($generic[$t]) && !(ctype_digit($t) && strlen($t) <= 2);
        }));
        if (!$variety || !$itemTok) {
            return 0.0;
        }
        $found = 0;
        $numbersOk = true;
        foreach ($variety as $s) {
            $hit = false;
            foreach ($itemTok as $i) {
                if (sl_same_word($s, $i)) {
                    $hit = true;
                    break;
                }
            }
            if ($hit) {
                $found++;
            } elseif (ctype_digit($s)) {
                $numbersOk = false; // a different number means a different variety
            }
        }
        $score = $found / count($variety);
        return $numbersOk ? $score : min($score, 0.4);
    }

    /**
     * Categories that hold seeds: the ones Seed Master uses (except "other"), rootstock, and any category named like "seed".
     * Seeds are created only in Seed Master, so these categories are not offered on the Items page.
     */
    function sl_seed_categories(mysqli $krf): array
    {
        static $cache = null;
        if ($cache === null) {
            $cache = [];
            foreach (proc_rows($krf,
                "SELECT c.CategoryID FROM plant_category_master c
                 WHERE LOWER(TRIM(c.CategoryName)) NOT IN ('other', 'others')
                   AND (c.CategoryID IN (SELECT DISTINCT CategoryID FROM seed_master WHERE CategoryID IS NOT NULL)
                        OR c.CategoryID = 'RTSK11' OR LOWER(c.CategoryName) LIKE '%seed%' OR LOWER(c.CategoryName) LIKE '%rootstock%')") as $r) {
                $cache[] = (string) $r['CategoryID'];
            }
        }
        return $cache;
    }

    /** A seed item: linked to a Seed Master seed, or kept in a seed category. */
    function sl_is_seed_item(mysqli $krf, $seedId, $categoryId): bool
    {
        return !in_array((string) ($seedId ?? ''), ['', '0'], true) || in_array((string) $categoryId, sl_seed_categories($krf), true);
    }

    /**
     * Seed Master is the only place for seeds, so keeping seed stock records in step is always on
     * (the old proc_settings.seed_sync_on switch is no longer needed).
     */
    function sl_is_on(mysqli $krf): bool
    {
        return true;
    }

    /** Active seeds that have no item yet. */
    function sl_seeds_without_item(mysqli $krf): array
    {
        return proc_rows($krf,
            "SELECT sm.SeedID AS seed_id, TRIM(sm.SeedName) AS name, sm.CategoryID AS category_id, sm.CountPerPackate AS per_pkt,
                    sm.BrandName AS brand, c.CategoryName AS category_name
             FROM seed_master sm
             LEFT JOIN plant_category_master c ON c.CategoryID = sm.CategoryID
             WHERE (sm.Status = 'Active' OR sm.Status IS NULL OR sm.Status = '')
               AND NOT EXISTS (SELECT 1 FROM inventory_purchase_item_master i WHERE i.seed_id = CAST(sm.SeedID AS CHAR))
             ORDER BY sm.SeedName");
    }

    /** Items not linked to any seed, in categories that seeds use (the only places a seed item could be). */
    function sl_unlinked_items(mysqli $krf): array
    {
        return proc_rows($krf,
            "SELECT i.item_id, TRIM(i.item_name) AS name, i.sku, i.category_id, c.CategoryName AS category_name
             FROM inventory_purchase_item_master i
             LEFT JOIN plant_category_master c ON c.CategoryID = i.category_id
             WHERE IFNULL(i.seed_id, '') IN ('', '0')
               AND (i.status = 'Active' OR i.status IS NULL)
               AND i.category_id IN (SELECT DISTINCT CategoryID FROM seed_master)
             ORDER BY i.item_name");
    }

    /**
     * For each seed without an item: up to 3 items that probably are the same seed (score >= 0.5), best first.
     * Returns [seed_id => [['item_id'=>, 'name'=>, 'score'=>], ...]]
     */
    function sl_suggestions(array $seeds, array $items): array
    {
        $itemTok = [];
        foreach ($items as $it) {
            $itemTok[(int) $it['item_id']] = sl_tokens($it['name']);
        }
        $out = [];
        foreach ($seeds as $s) {
            $st = sl_tokens($s['name']);
            $c = [];
            foreach ($items as $it) {
                $sc = sl_score($st, $itemTok[(int) $it['item_id']]);
                if ($sc >= 0.5) {
                    $c[] = ['item_id' => (int) $it['item_id'], 'name' => $it['name'], 'score' => round($sc, 2)];
                }
            }
            usort($c, function ($a, $b) { return $b['score'] <=> $a['score']; });
            $out[(int) $s['seed_id']] = array_slice($c, 0, 3);
        }
        return $out;
    }

    /** Make the stock item for a seed (unit PKT). Returns the new item_id. Runs inside the caller's transaction if any. */
    function sl_create_item(mysqli $krf, int $seedId): int
    {
        $s = proc_row($krf, "SELECT SeedID, SeedName, CategoryID, SubCategoryID, Price FROM seed_master WHERE SeedID = ?", 'i', [$seedId]);
        if (!$s) {
            throw new Exception('Seed not found.');
        }
        $have = proc_row($krf, "SELECT item_id, item_name FROM inventory_purchase_item_master WHERE seed_id = ? LIMIT 1", 's', [(string) $seedId]);
        if ($have) {
            return (int) $have['item_id'];
        }
        $name = trim(preg_replace('/\s+/', ' ', (string) $s['SeedName']));
        if ($name === '') {
            throw new Exception("Seed #{$seedId} has no name in Seed Master.");
        }
        $cat = (string) $s['CategoryID'];
        if (!proc_row($krf, "SELECT 1 FROM plant_category_master WHERE CategoryID = ?", 's', [$cat])) {
            throw new Exception("The category of seed {$name} ({$cat}) is not in the category list.");
        }
        $p = str_pad(strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 3)), 3, 'X');
        do {
            $sku = 'ITEM-' . $p . random_int(100, 9999);
        } while (proc_row($krf, "SELECT 1 FROM inventory_purchase_item_master WHERE sku = ?", 's', [$sku]));
        $stmt = proc_exec($krf,
            "INSERT INTO inventory_purchase_item_master
                (seed_id, item_name, sku, category_id, subcategory_id, base_uom, purchase_uom, sale_uom, conversion_factor,
                 cgst, sgst, igst, tax_percent, purchase_price, description, status)
             VALUES (?, ?, ?, ?, ?, 'PKT', 'PKT', 'PKT', 1, 0, 0, 0, 0, ?, ?, 'Active')",
            'ssssids', [(string) $seedId, $name, $sku, $cat, (int) $s['SubCategoryID'], (float) $s['Price'], 'Stock item for a seed in Seed Master']);
        $id = (int) $stmt->insert_id;
        $stmt->close();
        proc_history($krf, 'ITEM', $id, $name, 'CREATED', "For seed #{$seedId} from Seed Master, code {$sku}");
        return $id;
    }

    /** Link an existing item to a seed (the admin confirmed they are the same). */
    function sl_link_item(mysqli $krf, int $seedId, int $itemId)
    {
        $it = proc_row($krf, "SELECT item_name, seed_id FROM inventory_purchase_item_master WHERE item_id = ? FOR UPDATE", 'i', [$itemId]);
        if (!$it) {
            throw new Exception("Item #{$itemId} not found.");
        }
        if (!in_array((string) $it['seed_id'], ['', '0'], true) && $it['seed_id'] !== null) {
            throw new Exception("Item '{$it['item_name']}' is already linked to another seed.");
        }
        if (proc_row($krf, "SELECT 1 FROM inventory_purchase_item_master WHERE seed_id = ? LIMIT 1", 's', [(string) $seedId])) {
            throw new Exception("Seed #{$seedId} already has an item.");
        }
        proc_exec($krf, "UPDATE inventory_purchase_item_master SET seed_id = ? WHERE item_id = ?", 'si', [(string) $seedId, $itemId]);
        proc_history($krf, 'ITEM', $itemId, $it['item_name'], 'EDITED', "Linked to seed #{$seedId} in Seed Master");
    }

    /** Linked seed items whose name, category or sub-category differ from Seed Master. */
    function sl_name_changes(mysqli $krf): array
    {
        $rows = proc_rows($krf,
            "SELECT i.item_id, TRIM(i.item_name) AS old_name, TRIM(sm.SeedName) AS new_name,
                    i.category_id AS old_cat, sm.CategoryID AS new_cat, i.subcategory_id AS old_sub, sm.SubCategoryID AS new_sub
             FROM inventory_purchase_item_master i
             JOIN seed_master sm ON CAST(sm.SeedID AS CHAR) = i.seed_id
             WHERE IFNULL(i.seed_id, '') NOT IN ('', '0')
               AND (BINARY TRIM(i.item_name) <> BINARY TRIM(sm.SeedName) OR IFNULL(i.category_id, '') <> IFNULL(sm.CategoryID, '')
                    OR IFNULL(i.subcategory_id, 0) <> IFNULL(sm.SubCategoryID, 0))
             ORDER BY sm.SeedName");
        // Extra spaces in Seed Master names are tidied when copied, so they are not a change
        $norm = function ($s) { return preg_replace('/\s+/', ' ', trim((string) $s)); };
        return array_values(array_filter($rows, function ($c) use ($norm) {
            return $norm($c['old_name']) !== $norm($c['new_name']) || (string) $c['old_cat'] !== (string) $c['new_cat']
                || (int) $c['old_sub'] !== (int) $c['new_sub'];
        }));
    }

    /** Copy the name, category and sub-category from Seed Master onto its item. */
    function sl_apply_name_changes(mysqli $krf, array $changes): int
    {
        $n = 0;
        foreach ($changes as $c) {
            $newName = trim(preg_replace('/\s+/', ' ', (string) $c['new_name']));
            if ($newName === '') {
                continue;
            }
            proc_exec($krf, "UPDATE inventory_purchase_item_master SET item_name = ?, category_id = ?, subcategory_id = ? WHERE item_id = ?",
                'ssii', [$newName, (string) $c['new_cat'], (int) $c['new_sub'], (int) $c['item_id']]);
            if (trim((string) $c['old_name']) !== $newName) {
                proc_history($krf, 'ITEM', (int) $c['item_id'], $newName, 'EDITED', 'Name taken from Seed Master (was: ' . $c['old_name'] . ')');
            }
            $n++;
        }
        return $n;
    }

    /**
     * Keep seed items in step with Seed Master. Does nothing until the admin turned it on.
     *   - names / categories of seed items follow Seed Master;
     *   - a seed with no item gets one, unless an unlinked item looks like it (that one waits for the admin).
     * Returns ['created' => n, 'renamed' => n, 'waiting' => n]. Safe to call on every page load; runs once per request.
     */
    function sl_sync(mysqli $krf): array
    {
        static $done = null;
        if ($done !== null) {
            return $done;
        }
        $done = ['created' => 0, 'renamed' => 0, 'waiting' => 0];
        if (!sl_is_on($krf)) {
            return $done;
        }
        $krf->begin_transaction();
        try {
            $done = sl_sync_steps($krf);
            $krf->commit();
        } catch (Throwable $e) {
            $krf->rollback();
            $done = ['created' => 0, 'renamed' => 0, 'waiting' => 0, 'error' => $e->getMessage()];
            error_log('[procurement seed sync] ' . $e->getMessage());
        }
        return $done;
    }

    /** The sync work itself, inside the caller's transaction. */
    function sl_sync_steps(mysqli $krf): array
    {
        $done = ['created' => 0, 'linked' => 0, 'renamed' => 0, 'waiting' => 0, 'failed' => []];
        $seeds = sl_seeds_without_item($krf);
        // Old seed items from the inventory module that still hold stock: a seed takes one over when the
        // names clearly match (score >= 0.9, no equal second choice), so that stock is kept. Others get a new record.
        $withStock = [];
        foreach (sl_unlinked_items($krf) as $it) {
            $q = proc_row($krf, "SELECT COALESCE(SUM(quantity), 0) AS q FROM inventory_stock_location WHERE seed_id = ?", 'i', [(int) $it['item_id']]);
            if ((float) $q['q'] != 0.0) {
                $withStock[] = $it;
            }
        }
        $sugg = ($seeds && $withStock) ? sl_suggestions($seeds, $withStock) : [];
        $taken = [];
        foreach ($seeds as $s) {
            $c = $sugg[(int) $s['seed_id']] ?? [];
            if ($c && $c[0]['score'] >= 0.9 && (!isset($c[1]) || $c[1]['score'] < $c[0]['score']) && empty($taken[$c[0]['item_id']])) {
                sl_link_item($krf, (int) $s['seed_id'], $c[0]['item_id']);
                $taken[$c[0]['item_id']] = true;
                $done['linked']++;
                continue;
            }
            // One bad seed (no name, unknown category) must not stop every other seed from getting its record
            try {
                sl_create_item($krf, (int) $s['seed_id']);
                $done['created']++;
            } catch (Throwable $e) {
                $done['failed'][] = $s['name'] . ': ' . $e->getMessage();
                error_log('[procurement seed sync] seed #' . $s['seed_id'] . ' ' . $e->getMessage());
            }
        }
        $done['renamed'] = sl_apply_name_changes($krf, sl_name_changes($krf));
        return $done;
    }
}
