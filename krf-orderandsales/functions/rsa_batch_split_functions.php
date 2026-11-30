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
}
