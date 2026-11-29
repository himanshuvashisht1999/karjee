<?php
/**
 * Procurement > Match seeds to items.
 * Seed Master is the one place for seeds. This page links seeds to old items that are the same seed,
 * then turns on the automatic sync (functions/seed_link.php).
 */
require_once dirname(__DIR__) . '/includes/ajax_boot.php';
require_once dirname(__DIR__) . '/functions/seed_link.php';

try {
    switch ($action) {
        case 'state':
            proc_ok(sk_state($krf));
        case 'save':
            $r = sk_save($krf);
            proc_ok($r, sk_message($r));
        default:
            proc_fail('Unknown action.');
    }
} catch (Throwable $e) {
    proc_fail($e->getMessage());
}

function sk_state(mysqli $krf): array
{
    $seeds = sl_seeds_without_item($krf);
    $items = sl_unlinked_items($krf);
    $sugg = sl_suggestions($seeds, $items);
    $toCheck = [];
    $toCreate = [];
    foreach ($seeds as $s) {
        $row = [
            'seed_id'  => (int) $s['seed_id'],
            'name'     => $s['name'],
            'category' => $s['category_name'] ?? $s['category_id'],
            'brand'    => $s['brand'] ?? '',
            'suggest'  => $sugg[(int) $s['seed_id']] ?? [],
        ];
        if ($row['suggest']) {
            $toCheck[] = $row;
        } else {
            $toCreate[] = $row;
        }
    }
    $changes = array_map(function ($c) {
        return ['item_id' => (int) $c['item_id'], 'old_name' => $c['old_name'], 'new_name' => $c['new_name']];
    }, sl_name_changes($krf));
    $linked = proc_row($krf, "SELECT COUNT(*) n FROM inventory_purchase_item_master WHERE IFNULL(seed_id, '') NOT IN ('', '0')");
    return [
        'on'        => sl_is_on($krf),
        'to_check'  => $toCheck,
        'to_create' => $toCreate,
        'items'     => array_map(function ($i) {
            return ['item_id' => (int) $i['item_id'], 'name' => $i['name'], 'category' => $i['category_name'] ?? ''];
        }, $items),
        'renames'   => $changes,
        'linked'    => (int) $linked['n'],
    ];
}

/**
 * choice[<seed_id>] = <item_id> (same seed), 'new' (make a new item) or 'later' (decide later).
 * turn_on = 1: switch on the automatic sync, which then also makes items for seeds with no match
 * and copies names and categories from Seed Master onto seed items.
 */
function sk_save(mysqli $krf): array
{
    $choices = (array) ($_POST['choice'] ?? []);
    $turnOn = proc_post('turn_on') === '1';
    $user = proc_user();
    $res = ['linked' => 0, 'created' => 0, 'later' => 0, 'auto_created' => 0, 'renamed' => 0, 'waiting' => 0, 'turned_on' => false];

    // The same item cannot be the match for two seeds
    $picked = [];
    foreach ($choices as $seedId => $c) {
        if (ctype_digit((string) $c)) {
            if (isset($picked[$c])) {
                throw new Exception('The same item is chosen for two seeds. Each item can match only one seed.');
            }
            $picked[$c] = true;
        }
    }

    $krf->begin_transaction();
    try {
        foreach ($choices as $seedId => $c) {
            $seedId = (int) $seedId;
            if ($seedId <= 0) {
                continue;
            }
            if (ctype_digit((string) $c) && (int) $c > 0) {
                sl_link_item($krf, $seedId, (int) $c);
                $res['linked']++;
            } elseif ($c === 'new') {
                sl_create_item($krf, $seedId);
                $res['created']++;
            } else {
                $res['later']++;
            }
        }
        if ($turnOn && !sl_is_on($krf)) {
            proc_exec($krf,
                "INSERT INTO proc_settings (name, value, updated_by, updated_at) VALUES ('seed_sync_on', '1', ?, NOW())
                 ON DUPLICATE KEY UPDATE value = '1', updated_by = VALUES(updated_by)", 's', [$user]);
            proc_history($krf, 'SETTING', 0, 'seed_sync_on', 'EDITED', 'Seed Master sync turned on');
            $res['turned_on'] = true;
        }
        if (sl_is_on($krf)) {
            $s = sl_sync_steps($krf);
            $res['auto_created'] = $s['created'];
            $res['renamed'] = $s['renamed'];
            $res['waiting'] = $s['waiting'];
        }
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return $res;
}

function sk_message(array $r): string
{
    $bits = [];
    if ($r['linked']) {
        $bits[] = $r['linked'] . ' seed(s) matched to an existing item';
    }
    if ($r['created'] + $r['auto_created']) {
        $bits[] = ($r['created'] + $r['auto_created']) . ' new item(s) made';
    }
    if ($r['renamed']) {
        $bits[] = $r['renamed'] . ' item name(s) now follow Seed Master';
    }
    if ($r['waiting']) {
        $bits[] = $r['waiting'] . ' seed(s) still waiting for you to check';
    }
    return $bits ? implode('. ', $bits) . '.' : 'Nothing to change.';
}
