<?php
/**
 * krf_readystock_allocation - per-batch quantities and beds
 * ==========================================================
 * One sales-order line (psono + product) can be allocated from SEVERAL batches. Each batch is
 * its own krf_readystock_allocation row with its own beds in `allocatedbed`, e.g.
 *      RSO-bed-07-11-10  Bed-7  9,000 plants
 *      RSO-bed-08-18-10  Bed-8  4,000 plants      (order line = 13,000)
 *
 * Older code wrote the ORDER total into every batch row (13,000 + 13,000) and never rewrote
 * `allocatedbed` with the trays that were really loaded. These helpers split a total over the
 * batch rows instead, and rebuild `allocatedbed` from the loaded trays.
 *
 * Used by:
 *   - readytoload/model/readytoload_model.php        (confirm_final_dispatch)
 *   - krf-orderandsales/modal/finaldispatch_modal.php (UpdateDispatchInvoiceStep1Products)
 *   - krf-orderandsales/allocation_bed_repair.php     (repair page for old wrong rows)
 */

if (!function_exists('rsa_lr_split')) {

    /**
     * Split $total over keys in proportion to $weights (largest remainder: whole numbers that
     * always add up to $total). All weights 0 -> equal split.
     * @param array<int|string,float|int> $weights
     * @return array<int|string,int>
     */
    function rsa_lr_split(array $weights, int $total): array
    {
        $out = [];
        if (empty($weights)) return $out;
        $total = max(0, $total);
        $sumW = 0.0;
        foreach ($weights as $w) $sumW += max(0, (float)$w);
        if ($sumW <= 0) {
            foreach ($weights as $k => $w) $weights[$k] = 1;
            $sumW = count($weights);
        }
        $rem = [];
        $given = 0;
        foreach ($weights as $k => $w) {
            $exact = $total * max(0, (float)$w) / $sumW;
            $out[$k] = (int)floor($exact);
            $rem[$k] = $exact - $out[$k];
            $given += $out[$k];
        }
        arsort($rem);
        $left = $total - $given;
        foreach (array_keys($rem) as $k) {
            if ($left <= 0) break;
            $out[$k]++;
            $left--;
        }
        return $out;
    }

    /** Real bed entries of an allocatedbed JSON (skips placeholder beds like "Bed", "RSO-..."). */
    function rsa_bed_entries($json): array
    {
        $arr = is_array($json) ? $json : json_decode((string)$json, true);
        if (!is_array($arr)) return [];
        $out = [];
        foreach ($arr as $b) {
            if (!is_array($b)) continue;
            $out[] = $b;
        }
        return $out;
    }

    /** Sum of "plants" in an allocatedbed JSON. */
    function rsa_bed_plants_sum($json): int
    {
        $s = 0;
        foreach (rsa_bed_entries($json) as $b) $s += (int)($b['plants'] ?? 0);
        return $s;
    }

    /** Sum of "tray_count" in an allocatedbed JSON. */
    function rsa_bed_trays_sum($json): int
    {
        $s = 0;
        foreach (rsa_bed_entries($json) as $b) $s += (int)($b['tray_count'] ?? 0);
        return $s;
    }

    /** Short text like "Bed-7: 72 trays / 9,000" for lists. */
    function rsa_bed_summary($json): string
    {
        $parts = [];
        foreach (rsa_bed_entries($json) as $b) {
            $bed = trim((string)($b['bed_name'] ?? ($b['bed_no'] ?? '?')));
            $parts[] = $bed . ': ' . (int)($b['tray_count'] ?? 0) . ' trays / ' . number_format((int)($b['plants'] ?? 0));
        }
        return $parts ? implode(', ', $parts) : '-';
    }

    /**
     * Keep the beds and tray counts of an allocatedbed JSON but re-spread the plants so they add
     * up to $newTotal (needed when the row's quantity changes).
     */
    function rsa_scale_bed_json($json, int $newTotal): ?string
    {
        $beds = rsa_bed_entries($json);
        if (empty($beds)) return is_string($json) ? $json : null;
        $w = [];
        foreach ($beds as $i => $b) {
            $w[$i] = (int)($b['plants'] ?? 0) > 0 ? (int)$b['plants'] : max(1, (int)($b['tray_count'] ?? 1));
        }
        $split = rsa_lr_split($w, $newTotal);
        foreach ($beds as $i => &$b) {
            $extra = (int)($b['extra_plants'] ?? 0);
            $b['plants'] = $split[$i];
            $b['total_plants'] = $split[$i] + $extra;
        }
        unset($b);
        return json_encode(array_values($beds));
    }

    /** polyhouseid => polyhousename */
    function rsa_polyhouse_names(mysqli $c, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (empty($ids)) return [];
        $map = [];
        $q = $c->query("SELECT polyhouseid, polyhousename FROM krf_polyhouse_master WHERE polyhouseid IN (" . implode(',', $ids) . ")");
        if ($q) {
            while ($r = $q->fetch_assoc()) $map[(int)$r['polyhouseid']] = trim((string)$r['polyhousename']);
        }
        return $map;
    }

    /**
     * Split $totalPlants over allocation rows by the trays that were really loaded from each row's
     * batch, and rebuild each row's allocatedbed from those trays.
     *
     * @param array $rows  [['id','stockorder_no','allocate_stockorder_no','allocatedbed','polyhouse'], ...]
     * @param array $trays [['stockorder_no','bed_no','polyhouseid','qtypertray'], ...]  loaded / dispatched trays
     * @return array id => ['share'=>int, 'trays'=>int, 'capacity'=>int, 'beds_json'=>?string]
     */
    function rsa_split_by_trays(mysqli $c, array $rows, array $trays, int $totalPlants): array
    {
        $res = [];
        if (empty($rows)) return $res;

        $batchToRow = [];
        $phNames = [];
        $trayIdByRow = [];
        // Rows in id order: if two rows share a batch, the NEWEST row gets that batch's trays.
        usort($rows, fn($a, $b) => (int)$a['id'] <=> (int)$b['id']);
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $res[$id] = ['share' => 0, 'trays' => 0, 'capacity' => 0, 'beds_json' => null];
            foreach (['allocate_stockorder_no', 'stockorder_no'] as $col) {
                $b = strtolower(trim((string)($r[$col] ?? '')));
                if ($b !== '') $batchToRow[$b] = $id;
            }
            foreach (rsa_bed_entries($r['allocatedbed'] ?? '') as $be) {
                if (!empty($be['polyhouse_id']) && !empty($be['polyhouse_name'])) $phNames[(int)$be['polyhouse_id']] = $be['polyhouse_name'];
                if (!isset($trayIdByRow[$id]) && isset($be['tray_id'])) $trayIdByRow[$id] = $be['tray_id'];
            }
        }

        $beds = [];        // id => key => [phid, bed, count, cap]
        $unmatched = [];
        foreach ($trays as $t) {
            $b = strtolower(trim((string)($t['stockorder_no'] ?? '')));
            $id = $batchToRow[$b] ?? null;
            if ($id === null) { $unmatched[] = $t; continue; }
            rsa__add_tray($beds, $res, $id, $t);
        }
        if (!empty($unmatched)) {
            // Trays whose batch is not on any row: give them to the row with the most trays.
            $best = array_key_first($res);
            foreach ($res as $id => $info) if ($info['trays'] > $res[$best]['trays']) $best = $id;
            foreach ($unmatched as $t) rsa__add_tray($beds, $res, $best, $t);
        }

        $weights = [];
        foreach ($res as $id => $info) $weights[$id] = $info['capacity'];
        $shares = rsa_lr_split($weights, $totalPlants);

        $allPh = [];
        foreach ($beds as $list) foreach ($list as $e) $allPh[] = $e['phid'];
        $phNames = $phNames + rsa_polyhouse_names($c, $allPh);

        $rowPh = [];
        foreach ($rows as $r) $rowPh[(int)$r['id']] = trim((string)($r['polyhouse'] ?? ''));

        foreach ($res as $id => &$info) {
            $info['share'] = (int)($shares[$id] ?? 0);
            if (empty($beds[$id])) continue;
            $bw = [];
            foreach ($beds[$id] as $k => $e) $bw[$k] = $e['cap'];
            $bedPlants = rsa_lr_split($bw, $info['share']);
            $json = [];
            foreach ($beds[$id] as $k => $e) {
                $json[] = [
                    'polyhouse_id'   => (string)$e['phid'],
                    'polyhouse_name' => $phNames[$e['phid']] ?? ($rowPh[$id] !== '' ? $rowPh[$id] : ''),
                    'bed_name'       => $e['bed'],
                    'bed_no'         => $e['bed'],
                    'tray_id'        => $trayIdByRow[$id] ?? null,
                    'cavity_count'   => $e['count'] > 0 ? (int)round($e['cap'] / $e['count']) : 126,
                    'tray_count'     => $e['count'],
                    'plants'         => (int)$bedPlants[$k],
                    'total_plants'   => (int)$bedPlants[$k],
                    'extra_plants'   => 0,
                    'source'         => 'loaded_trays',
                ];
            }
            $info['beds_json'] = json_encode($json);
        }
        unset($info);
        return $res;
    }

    function rsa__add_tray(array &$beds, array &$res, int $id, array $t): void
    {
        $cap = (int)($t['qtypertray'] ?? 0);
        if ($cap <= 0) $cap = 126;
        $phid = (int)($t['polyhouseid'] ?? 0);
        $bed = trim((string)($t['bed_no'] ?? ''));
        if ($bed === '') $bed = 'Bed';
        $k = $phid . '|' . strtolower($bed);
        if (!isset($beds[$id][$k])) $beds[$id][$k] = ['phid' => $phid, 'bed' => $bed, 'count' => 0, 'cap' => 0];
        $beds[$id][$k]['count']++;
        $beds[$id][$k]['cap'] += $cap;
        $res[$id]['trays']++;
        $res[$id]['capacity'] += $cap;
    }

    /** Active allocation rows of one order line. */
    function rsa_active_rows(mysqli $c, string $psono, string $productId, string $productName = ''): array
    {
        $rows = [];
        $st = $c->prepare("
            SELECT id, psono, clientid, stockorder_no, allocate_stockorder_no, productid, productname, polyhouse,
                   allocatedbed, allocate_ordqty, healthyplant, unhealthyplant, dispatchqty, shiftingqty, isshifted,
                   status, invoice_number, created_at, updated_at, updated_by
            FROM krf_readystock_allocation
            WHERE psono = ? AND psono != ''
              AND (productid = ? OR (? != '' AND productname = ?))
              AND LOWER(IFNULL(status, '')) NOT IN ('cancel', 'cancelled')
              AND (tedit IS NULL OR tedit = '' OR tedit = '0')
            ORDER BY id ASC
        ");
        if ($st) {
            $st->bind_param('ssss', $psono, $productId, $productName, $productName);
            $st->execute();
            $r = $st->get_result();
            while ($row = $r->fetch_assoc()) $rows[] = $row;
            $st->close();
        }
        return $rows;
    }

    /**
     * Work out what one order line's allocation rows SHOULD hold.
     * - Trays already loaded / dispatched for the order -> split by those trays, beds = real trays.
     * - Nothing loaded yet -> split the order quantity by each row's own planned beds.
     * @return array ['psono','productid','productname','order_qty','basis','rows'=>[...], 'needs_fix'=>bool]
     */
    function rsa_compute_line_fix(mysqli $c, string $psono, string $productId, string $productName = ''): array
    {
        $rows = rsa_active_rows($c, $psono, $productId, $productName);
        $out = ['psono' => $psono, 'productid' => $productId, 'productname' => $productName,
                'clientid' => '', 'order_qty' => 0, 'basis' => '', 'rows' => [], 'needs_fix' => false, 'trays_found' => 0];
        if (empty($rows)) return $out;
        if ($productName === '') $productName = (string)$rows[0]['productname'];
        $out['productname'] = $productName;
        $out['clientid'] = (string)$rows[0]['clientid'];

        // Order line quantity from the sales order (box packing excluded)
        $orderQty = 0;
        $st = $c->prepare("
            SELECT IFNULL(SUM(quantity), 0) AS q
            FROM krf_sales_order_items
            WHERE (psono = ? OR sono = ?) AND (product_id = ? OR product_name = ?)
              AND product_id != 'BOX_PACKING'
              AND LOWER(TRIM(IFNULL(status, ''))) NOT IN ('cancelled', 'rejected', 'cancel')
              AND (tedit IS NULL OR tedit = '')
        ");
        if ($st) {
            $st->bind_param('ssss', $psono, $psono, $productId, $productName);
            $st->execute();
            $orderQty = (int)($st->get_result()->fetch_assoc()['q'] ?? 0);
            $st->close();
        }
        $plannedSum = 0;
        foreach ($rows as $r) $plannedSum += rsa_bed_plants_sum($r['allocatedbed']);
        if ($orderQty <= 0) $orderQty = $plannedSum > 0 ? $plannedSum : (int)max(array_map(fn($r) => (int)$r['allocate_ordqty'], $rows));
        $out['order_qty'] = $orderQty;

        // Trays loaded / dispatched against this order for this product
        $trays = [];
        $st = $c->prepare("
            SELECT stockorder_no, bed_no, polyhouseid, qtypertray
            FROM krf_polyhouse_plant_details
            WHERE dispd_agst_psono = ?
              AND (productid = ? OR productname = ?)
              AND status IN ('Final Dispatch', 'Loaded', 'ReadyToDispatch')
              AND (tedit IS NULL OR tedit = '')
        ");
        if ($st) {
            $st->bind_param('sss', $psono, $productId, $productName);
            $st->execute();
            $r = $st->get_result();
            while ($t = $r->fetch_assoc()) $trays[] = $t;
            $st->close();
        }
        $out['trays_found'] = count($trays);

        // 1. Duplicate rows of the SAME batch (an old row was not cancelled when a new one was
        //    saved): keep the newest, cancel the older ones.
        $byBatch = [];
        foreach ($rows as $r) {
            $bk = strtolower(trim((string)($r['allocate_stockorder_no'] ?: $r['stockorder_no'])));
            $byBatch[$bk][] = $r;
        }
        $kept = [];
        $cancelIds = [];
        $sharedBatch = false;   // same batch on 2+ rows that are NOT duplicates (e.g. trip 1 + trip 2)
        foreach ($byBatch as $list) {
            usort($list, fn($a, $b) => (int)$b['id'] <=> (int)$a['id']);
            $batchSum = 0;
            foreach ($list as $x) $batchSum += (int)$x['allocate_ordqty'];
            if (count($list) > 1 && $orderQty > 0 && $batchSum > $orderQty) {
                $kept[] = $list[0];
                for ($i = 1; $i < count($list); $i++) $cancelIds[(int)$list[$i]['id']] = (int)$list[0]['id'];
            } else {
                foreach ($list as $x) $kept[] = $x;
                if (count($list) > 1) $sharedBatch = true;
            }
        }
        usort($kept, fn($a, $b) => (int)$a['id'] <=> (int)$b['id']);
        $allDispatched = true;
        foreach ($kept as $r) if (strtolower(trim((string)$r['status'])) !== 'dispatched') $allDispatched = false;
        $staleIds = [];

        $proposed = [];
        foreach ($rows as $r) {   // default: no change
            $proposed[(int)$r['id']] = [
                'allocate_ordqty' => (int)$r['allocate_ordqty'],
                'healthyplant'    => (int)$r['healthyplant'],
                'dispatchqty'     => (int)$r['dispatchqty'],
                'allocatedbed'    => $r['allocatedbed'],
                'trays_loaded'    => 0,
            ];
        }
        $keptSum = 0;
        foreach ($kept as $r) $keptSum += (int)$r['allocate_ordqty'];

        if (count($kept) >= 2 && !empty($trays) && $allDispatched && !$sharedBatch) {
            // 2. Several batches, all dispatched: split by the real trays (reliable).
            $out['basis'] = 'loaded_trays';
            $split = rsa_split_by_trays($c, $kept, $trays, $orderQty);
            foreach ($kept as $r) {
                $id = (int)$r['id'];
                $s = $split[$id];
                if ($s['trays'] === 0) {
                    // Nothing was loaded from this batch at all -> stale row
                    $staleIds[$id] = true;
                    continue;
                }
                $isDispatched = strtolower(trim((string)$r['status'])) === 'dispatched';
                $proposed[$id] = [
                    'allocate_ordqty' => $s['share'],
                    'healthyplant'    => $s['share'],
                    'dispatchqty'     => $isDispatched ? $s['share'] : (int)$r['dispatchqty'],
                    'allocatedbed'    => $s['beds_json'] ?? $r['allocatedbed'],
                    'trays_loaded'    => $s['trays'],
                ];
            }
        } else if (count($kept) >= 2 && !$sharedBatch && $orderQty > 0 && $keptSum > $orderQty) {
            // 3. Several batches, nothing loaded yet, and together they hold MORE than the order:
            //    each row back to its own planned beds (scaled down if the beds are over the order).
            //    No tray evidence -> a suggestion the user can edit.
            $out['basis'] = 'planned_beds';
            $w = [];
            foreach ($kept as $r) {
                $p = rsa_bed_plants_sum($r['allocatedbed']);
                $w[(int)$r['id']] = $p > 0 ? $p : max(0, (int)$r['allocate_ordqty']);
            }
            $wSum = array_sum($w);
            $shares = $wSum > $orderQty ? rsa_lr_split($w, $orderQty) : array_map('intval', $w);
            foreach ($kept as $r) {
                $id = (int)$r['id'];
                $share = (int)$shares[$id];
                $bedJson = $r['allocatedbed'];
                if (rsa_bed_plants_sum($bedJson) !== $share && !empty(rsa_bed_entries($bedJson))) $bedJson = rsa_scale_bed_json($bedJson, $share);
                $proposed[$id] = [
                    'allocate_ordqty' => $share,
                    'healthyplant'    => $share,
                    'dispatchqty'     => (int)$r['dispatchqty'],
                    'allocatedbed'    => $bedJson,
                    'trays_loaded'    => 0,
                ];
            }
        } else {
            $out['basis'] = !empty($cancelIds) ? 'duplicates' : 'ok';
        }
        if (!empty($cancelIds) && $out['basis'] !== 'duplicates') $out['basis'] .= '+duplicates';

        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $p = $proposed[$id];
            $reasons = [];
            if (isset($cancelIds[$id]) || isset($staleIds[$id])) {
                $out['needs_fix'] = true;
                $out['rows'][] = [
                    'id' => $id,
                    'stockorder_no' => $r['allocate_stockorder_no'] ?: $r['stockorder_no'],
                    'status' => $r['status'],
                    'invoice_number' => $r['invoice_number'],
                    'current' => [
                        'allocate_ordqty' => (int)$r['allocate_ordqty'],
                        'healthyplant'    => (int)$r['healthyplant'],
                        'dispatchqty'     => (int)$r['dispatchqty'],
                        'allocatedbed'    => $r['allocatedbed'],
                        'beds'            => rsa_bed_summary($r['allocatedbed']),
                    ],
                    'proposed' => $p + ['beds' => rsa_bed_summary($p['allocatedbed'])],
                    'changes' => [isset($cancelIds[$id]) ? 'cancel_duplicate' : 'cancel_no_trays'],
                    'duplicate_of' => $cancelIds[$id] ?? null,
                ];
                continue;
            }
            if ((int)$r['allocate_ordqty'] !== $p['allocate_ordqty']) $reasons[] = 'qty';
            if ((int)$r['healthyplant'] !== $p['healthyplant']) $reasons[] = 'healthy';
            if ((int)$r['dispatchqty'] !== $p['dispatchqty']) $reasons[] = 'dispatchqty';
            if (rsa_bed_summary($r['allocatedbed']) !== rsa_bed_summary($p['allocatedbed'])) $reasons[] = 'beds';
            if ($reasons) $out['needs_fix'] = true;
            $out['rows'][] = [
                'id' => $id,
                'stockorder_no' => $r['allocate_stockorder_no'] ?: $r['stockorder_no'],
                'status' => $r['status'],
                'invoice_number' => $r['invoice_number'],
                'current' => [
                    'allocate_ordqty' => (int)$r['allocate_ordqty'],
                    'healthyplant'    => (int)$r['healthyplant'],
                    'dispatchqty'     => (int)$r['dispatchqty'],
                    'allocatedbed'    => $r['allocatedbed'],
                    'beds'            => rsa_bed_summary($r['allocatedbed']),
                ],
                'proposed' => $p + ['beds' => rsa_bed_summary($p['allocatedbed'])],
                'changes' => $reasons,
            ];
        }
        return $out;
    }
}
