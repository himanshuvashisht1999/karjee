<?php
/**
 * Deallocate & Swap (Allocate Stock Order screen).
 *
 * Order A (e.g. Sankalp) wants plants from batch X that are held by order B (e.g. Amar).
 * B gives up `take_qty` plants on X and gets the same number from other batch(es) right away,
 * so B always keeps its full quantity. The freed plants are then allocated to A by the normal
 * UpdateAllocation save, in the SAME transaction (all or nothing).
 *
 * Tables written: krf_productionorder_consumed (close B's row, insert B's remainder + replacement rows),
 * krf_readystock_allocation (same, only if B already had bed rows for X), krf_allocation_history.
 * Trays (krf_polyhouse_plant_details) are never changed.
 */

if (!function_exists('as_is_admin')) {
    // Same admin rule as the dispatch screen buttons: login role 0, 1 or 2.
    function as_is_admin() {
        if (!isset($_SESSION['loginroleid']) || $_SESSION['loginroleid'] === '') return false;
        return intval($_SESSION['loginroleid']) < 3;
    }
}

if (!function_exists('as_batch_info')) {
    // productid + psono of a batch (production stock order, else ready-to-sale stock).
    function as_batch_info($krfconn, $stk) {
        $info = ['productid' => '', 'psono' => '', 'found' => false];
        $st = $krfconn->prepare("SELECT productid, psono FROM krf_production_stockorder WHERE stockorder_no = ? LIMIT 1");
        if ($st) {
            $st->bind_param("s", $stk);
            $st->execute();
            if ($r = $st->get_result()->fetch_assoc()) {
                $info = ['productid' => (string)$r['productid'], 'psono' => trim((string)$r['psono']), 'found' => true];
            }
            $st->close();
        }
        if (!$info['found']) {
            $st = $krfconn->prepare("SELECT productid FROM krf_readytosale_stocks WHERE stockorder_no = ? LIMIT 1");
            if ($st) {
                $st->bind_param("s", $stk);
                $st->execute();
                if ($r = $st->get_result()->fetch_assoc()) {
                    $info = ['productid' => (string)$r['productid'], 'psono' => '', 'found' => true];
                }
                $st->close();
            }
        }
        return $info;
    }
}

if (!function_exists('as_batch_ph_avail')) {
    // Healthy plants of the batch now in the polyhouse (same statuses as the Allocate screen), RSO parent fallback.
    function as_batch_ph_avail($krfconn, $stk) {
        $sqlFor = function ($s) use ($krfconn) {
            $e = $krfconn->real_escape_string($s);
            return "SELECT IFNULL(SUM(CASE
                        WHEN LOWER(TRIM(IFNULL(status, ''))) IN ('polyhouse','readytosale','partial dispatched','partialdispatched','openstock','loaded')
                          OR LOWER(TRIM(IFNULL(workingstatus, ''))) IN ('polyhouse','readytosale','partial dispatched','partialdispatched','loaded')
                        THEN GREATEST(0, CAST(IFNULL(qtypertray,0) AS SIGNED) - CAST(IFNULL(failurecount,0) AS SIGNED)) ELSE 0 END), 0) AS p
                    FROM krf_polyhouse_plant_details
                    WHERE stockorder_no = '{$e}' AND (tedit IS NULL OR tedit = '')";
        };
        $res = $krfconn->query($sqlFor($stk));
        $p = $res ? intval($res->fetch_assoc()['p'] ?? 0) : 0;
        if ($p <= 0 && stripos($stk, 'RSO') === 0 && function_exists('resolveRsoParentBatch')) {
            $pInfo = resolveRsoParentBatch($krfconn, $stk);
            if ($pInfo && !empty($pInfo['parent_batch'])) {
                $res = $krfconn->query($sqlFor($pInfo['parent_batch']));
                $p = $res ? intval($res->fetch_assoc()['p'] ?? 0) : 0;
            }
        }
        return $p;
    }
}

if (!function_exists('as_batch_free_balance')) {
    // Same formula as UpdateAllocation's save-time check:
    // max(order qty, healthy ready plants) - plants promised to other orders (not $excludePsono).
    function as_batch_free_balance($krfconn, $stk, $excludePsono) {
        $st = $krfconn->prepare("
            SELECT pso.quantity AS total_qty,
                   (SELECT IFNULL(SUM(CASE WHEN LOWER(IFNULL(ppd.health_status, '')) = 'healthy' AND LOWER(IFNULL(ppd.status, '')) IN ('openstock', 'polyhouse', 'readytosale') THEN GREATEST(0, CAST(IFNULL(ppd.qtypertray, 0) AS SIGNED) - CAST(IFNULL(ppd.failurecount, 0) AS SIGNED)) ELSE 0 END), 0)
                    FROM krf_polyhouse_plant_details ppd WHERE ppd.stockorder_no = pso.stockorder_no) AS polyhouse_ready_qty,
                   (SELECT IFNULL(SUM(poc.consumed_qty), 0)
                    FROM krf_productionorder_consumed poc
                    LEFT JOIN krf_provisional_sales_order prov ON (poc.psono = prov.psono)
                    WHERE (poc.allocated_stockorderno = pso.stockorder_no OR (IFNULL(poc.allocated_stockorderno, '') = '' AND poc.stockorderno = pso.stockorder_no))
                      AND (poc.psono != ? OR poc.psono IS NULL OR ? = '')
                      AND LOWER(IFNULL(poc.confirmstatus, '')) IN ('confirmed', 'pending')
                      AND LOWER(IFNULL(poc.status, '')) != 'dispatched'
                      AND (prov.status IS NULL OR LOWER(prov.status) != 'draft')
                      AND IFNULL(poc.tedit, '') = '') AS other_allocated_qty
            FROM krf_production_stockorder pso
            WHERE pso.stockorder_no = ? LIMIT 1
        ");
        if (!$st) return 0;
        $st->bind_param("sss", $excludePsono, $excludePsono, $stk);
        $st->execute();
        $r = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$r) return 0;
        $total = intval($r['total_qty'] ?? 0);
        $ready = intval($r['polyhouse_ready_qty'] ?? 0);
        $cap = ($ready > 0) ? max($total, $ready) : $total;
        return max(0, $cap - intval($r['other_allocated_qty'] ?? 0));
    }
}

if (!function_exists('as_is_shifted_val')) {
    // isshifted is saved as 1/0 by Save Allocation and as yes/no by Ready to Load
    function as_is_shifted_val($v) {
        $v = strtolower(trim((string)$v));
        return ($v === '1' || $v === 'yes');
    }
}

if (!function_exists('as_reduce_beds_json')) {
    // Take $take plants off a bed JSON list, starting from the last bed. Returns JSON (or the input if not a list).
    function as_reduce_beds_json($json, $take, $isShifted) {
        $arr = json_decode((string)$json, true);
        if (!is_array($arr) || empty($arr)) return $json;
        for ($i = count($arr) - 1; $i >= 0 && $take > 0; $i--) {
            $pl = intval($arr[$i]['plants'] ?? 0);
            $cut = min($pl, $take);
            if ($cut <= 0) continue;
            $arr[$i]['plants'] = $pl - $cut;
            $tot = intval($arr[$i]['total_plants'] ?? $pl) - $cut;
            $arr[$i]['total_plants'] = max($arr[$i]['plants'], $tot);
            $cav = intval($arr[$i]['cavity_count'] ?? 126);
            if ($cav <= 0) $cav = 126;
            $eff = ($isShifted ? max(1, $cav - 1) : $cav);
            $oldTrays = intval($arr[$i]['tray_count'] ?? 0);
            $newTrays = (int)ceil($arr[$i]['total_plants'] / $eff);
            // fewer plants can never need more trays than this bed had before
            $arr[$i]['tray_count'] = ($oldTrays > 0) ? min($oldTrays, $newTrays) : $newTrays;
            $take -= $cut;
        }
        $arr = array_values(array_filter($arr, function ($b) { return intval($b['plants'] ?? 0) > 0; }));
        return json_encode($arr);
    }
}

if (!function_exists('as_stale_allocation')) {
    /**
     * Is this allocation row "extra" (nothing in the order needs it)? Returns ['stale' => bool, 'why' => text].
     * Extra = the order is cancelled, OR the order no longer has this product (line cancelled / qty 0),
     * OR the order's other allocation rows for this product already cover the order quantity.
     * Only open rows (pending/allocated, nothing dispatched) can be extra.
     */
    function as_stale_allocation($krfconn, $pocId) {
        $out = ['stale' => false, 'why' => '', 'poc' => null];
        $st = $krfconn->prepare("SELECT * FROM krf_productionorder_consumed WHERE id = ? LIMIT 1");
        $st->bind_param("i", $pocId);
        $st->execute();
        $poc = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$poc) return $out;
        $out['poc'] = $poc;
        if (trim((string)$poc['tedit']) !== '') return $out;
        if (!in_array(strtolower(trim((string)$poc['status'])), ['pending', 'readytoallocate', 'allocated'], true)) return $out;
        if (intval($poc['dispatchedqty'] ?? 0) > 0) return $out;

        $ps = trim((string)$poc['psono']);
        $so = trim((string)$poc['sono']);
        $pid = (string)$poc['product_id'];

        // Whole order cancelled?
        $st = $krfconn->prepare("SELECT status FROM krf_sales_order WHERE (psono = ? AND ? <> '') OR (sono = ? AND ? <> '') LIMIT 1");
        $st->bind_param("ssss", $ps, $ps, $so, $so);
        $st->execute();
        $soRow = $st->get_result()->fetch_assoc();
        $st->close();
        if ($soRow && strtolower(trim((string)$soRow['status'])) === 'cancelled') {
            $out['stale'] = true;
            $out['why'] = 'Order is cancelled';
            return $out;
        }

        // Quantity the order still has for this product (sales order lines, else provisional order lines)
        $st = $krfconn->prepare("SELECT COUNT(*) n,
                SUM(CASE WHEN product_id = ? AND IFNULL(tedit,'') = '' AND LOWER(IFNULL(status,'')) <> 'cancelled' THEN GREATEST(0, quantity) ELSE 0 END) need
            FROM krf_sales_order_items WHERE (psono = ? AND ? <> '') OR (sono = ? AND ? <> '')");
        $st->bind_param("sssss", $pid, $ps, $ps, $so, $so);
        $st->execute();
        $r = $st->get_result()->fetch_assoc();
        $st->close();
        if (intval($r['n'] ?? 0) > 0) {
            $need = intval($r['need'] ?? 0);
        } else {
            $st = $krfconn->prepare("SELECT SUM(GREATEST(0, quantity)) need FROM krf_provisional_sales_order_items
                WHERE psono = ? AND product_id = ? AND IFNULL(tedit,'') = '' AND LOWER(IFNULL(status,'')) <> 'cancelled'");
            $st->bind_param("ss", $ps, $pid);
            $st->execute();
            $need = intval($st->get_result()->fetch_assoc()['need'] ?? 0);
            $st->close();
            if ($ps === '') return $out;   // cannot tell
        }
        if ($need <= 0) {
            $out['stale'] = true;
            $out['why'] = 'This product is cancelled / not in the order';
            return $out;
        }

        // Other allocation rows of the same order + product
        $st = $krfconn->prepare("SELECT IFNULL(SUM(consumed_qty),0) q FROM krf_productionorder_consumed
            WHERE id <> ? AND product_id = ? AND ((psono = ? AND ? <> '') OR (sono = ? AND ? <> ''))
              AND IFNULL(tedit,'') = '' AND LOWER(IFNULL(confirmstatus,'')) = 'confirmed' AND LOWER(IFNULL(status,'')) <> 'cancelled'");
        $id = intval($poc['id']);
        $st->bind_param("isssss", $id, $pid, $ps, $ps, $so, $so);
        $st->execute();
        $others = intval(round(floatval($st->get_result()->fetch_assoc()['q'] ?? 0)));
        $st->close();
        if ($others >= $need) {
            $out['stale'] = true;
            $out['why'] = 'Order needs ' . number_format($need) . ', other allocations already cover ' . number_format($others);
        }
        return $out;
    }
}

if (!function_exists('as_validate_swaps')) {
    /**
     * Read-only checks. Returns ['ok' => bool, 'message' => string, 'swaps' => [...], 'credit' => [batch => qty], 'demand' => [batch => qty]].
     * $requestByBatch: [batch => plants order A asks for on that batch (base + extra)].
     */
    function as_validate_swaps($krfconn, $swapsRaw, $targetPsono, $targetSono, $requestByBatch) {
        $out = ['ok' => false, 'message' => '', 'swaps' => [], 'credit' => [], 'demand' => []];
        $seenPoc = [];
        foreach ($swapsRaw as $sw) {
            $pocId = intval($sw['source_poc_id'] ?? 0);
            $take = intval($sw['take_qty'] ?? 0);
            $reason = trim((string)($sw['reason'] ?? ''));
            $reps = is_array($sw['replacements'] ?? null) ? $sw['replacements'] : [];
            if ($pocId <= 0 || $take <= 0) { $out['message'] = "Deallocate: wrong order row or quantity."; return $out; }
            if (isset($seenPoc[$pocId])) { $out['message'] = "Deallocate: the same order row is used twice."; return $out; }
            $seenPoc[$pocId] = true;
            if ($reason === '') $reason = 'No reason given';

            $st = $krfconn->prepare("SELECT * FROM krf_productionorder_consumed WHERE id = ? LIMIT 1");
            $st->bind_param("i", $pocId);
            $st->execute();
            $poc = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$poc || trim((string)$poc['tedit']) !== '') { $out['message'] = "Deallocate: this order's allocation was changed by someone else. Please reload the screen."; return $out; }

            $bPsono = trim((string)$poc['psono']);
            $bSono = trim((string)$poc['sono']);
            $label = $bSono ?: $bPsono;
            if (strtolower(trim((string)$poc['confirmstatus'])) !== 'confirmed') { $out['message'] = "Deallocate: order {$label} is not confirmed."; return $out; }
            if (!in_array(strtolower(trim((string)$poc['status'])), ['pending', 'readytoallocate', 'allocated'], true)) {
                $out['message'] = "Cannot deallocate order {$label}: its plants are already {$poc['status']}.";
                return $out;
            }
            if (intval($poc['dispatchedqty'] ?? 0) > 0) { $out['message'] = "Cannot deallocate order {$label}: some plants are already dispatched."; return $out; }
            if (($targetPsono !== '' && strcasecmp($bPsono, $targetPsono) === 0) || ($targetSono !== '' && strcasecmp($bSono, $targetSono) === 0)) {
                $out['message'] = "Deallocate: you cannot deallocate the same order you are allocating.";
                return $out;
            }
            $consumed = intval(round(floatval($poc['consumed_qty'])));
            if ($take > $consumed) { $out['message'] = "Deallocate: order {$label} has only " . number_format($consumed) . " plants on this batch."; return $out; }

            $src = trim((string)$poc['allocated_stockorderno']) !== '' ? trim((string)$poc['allocated_stockorderno']) : trim((string)$poc['stockorderno']);
            if (empty($requestByBatch[$src])) {
                $out['message'] = "Deallocate: the freed plants of batch {$src} must be allocated to this order. Enter a quantity for {$src}.";
                return $out;
            }

            // Order B cancelled?
            if ($bPsono !== '') {
                $st = $krfconn->prepare("SELECT status FROM krf_sales_order WHERE psono = ? LIMIT 1");
                $st->bind_param("s", $bPsono);
                $st->execute();
                $so = $st->get_result()->fetch_assoc();
                $st->close();
                if ($so && strtolower(trim((string)$so['status'])) === 'cancelled') { $out['message'] = "Order {$label} is cancelled."; return $out; }
            }

            // Loaded / ready-to-dispatch trays for B on this batch?
            if ($bPsono !== '') {
                $st = $krfconn->prepare("SELECT COUNT(*) c FROM krf_polyhouse_plant_details
                    WHERE dispd_agst_psono = ? AND stockorder_no = ? AND (tedit IS NULL OR tedit = '')
                      AND LOWER(TRIM(IFNULL(status,''))) IN ('loaded','readytodispatch')");
                $st->bind_param("ss", $bPsono, $src);
                $st->execute();
                $c = intval($st->get_result()->fetch_assoc()['c'] ?? 0);
                $st->close();
                if ($c > 0) { $out['message'] = "Cannot deallocate order {$label}: {$c} trays of batch {$src} are already loaded for it."; return $out; }

                // Open dispatch invoice for B with this product on this batch?
                $pid = (string)$poc['product_id'];
                $st = $krfconn->prepare("SELECT COUNT(*) c FROM sales_invoice_items
                    WHERE psono = ? AND productid = ? AND IFNULL(tedit,'') = ''
                      AND LOWER(TRIM(IFNULL(status,''))) NOT IN ('cancelled','cancel')
                      AND FIND_IN_SET(?, REPLACE(IFNULL(stockorder_no,''), ' ', '')) > 0");
                $st->bind_param("sss", $bPsono, $pid, $src);
                $st->execute();
                $c = intval($st->get_result()->fetch_assoc()['c'] ?? 0);
                $st->close();
                if ($c > 0) { $out['message'] = "Cannot deallocate order {$label}: it already has a dispatch invoice from batch {$src}."; return $out; }
            }

            // Replacement batches: full quantity, same product, not the same batch, plants in PH.
            $sumRep = 0;
            $cleanReps = [];
            foreach ($reps as $rp) {
                $rStk = trim((string)($rp['stockorder_no'] ?? ''));
                $rQty = intval($rp['qty'] ?? 0);
                if ($rStk === '' || $rQty <= 0) continue;
                if (strcasecmp($rStk, $src) === 0) { $out['message'] = "Replacement batch cannot be the same batch {$src}."; return $out; }
                $bi = as_batch_info($krfconn, $rStk);
                if (!$bi['found']) { $out['message'] = "Replacement batch {$rStk} not found."; return $out; }
                if ((string)$bi['productid'] !== (string)$poc['product_id']) { $out['message'] = "Replacement batch {$rStk} is a different product."; return $out; }
                if (as_batch_ph_avail($krfconn, $rStk) <= 0) { $out['message'] = "Replacement batch {$rStk}: plant not available in PH."; return $out; }
                $sumRep += $rQty;
                $cleanReps[] = ['stockorder_no' => $rStk, 'qty' => $rQty, 'psono' => $bi['psono'], 'beds' => $rp['beds'] ?? []];
                $out['demand'][$rStk] = ($out['demand'][$rStk] ?? 0) + $rQty;
            }
            if ($sumRep !== $take) {
                $out['message'] = "Order {$label} must get back exactly " . number_format($take) . " plants from other batches (now " . number_format($sumRep) . ").";
                return $out;
            }
            $out['credit'][$src] = ($out['credit'][$src] ?? 0) + $take;
            $out['swaps'][] = ['poc' => $poc, 'src' => $src, 'take' => $take, 'reason' => $reason, 'reps' => $cleanReps, 'label' => $label];
        }

        // Each replacement batch must have enough free plants for order A's own request on it + all replacements on it.
        foreach ($out['demand'] as $stk => $need) {
            $free = as_batch_free_balance($krfconn, $stk, $targetPsono) + intval($out['credit'][$stk] ?? 0);
            $total = $need + intval($requestByBatch[$stk] ?? 0);
            if ($total > $free) {
                $out['message'] = "Batch {$stk} has only " . number_format($free) . " free plants, but " . number_format($total) . " are needed. Choose another batch.";
                return $out;
            }
        }
        $out['ok'] = true;
        return $out;
    }
}

if (!function_exists('as_apply_swaps')) {
    // Writes. Call inside the open transaction. Throws on any failure. Returns a short note for the user.
    function as_apply_swaps($krfconn, $validated, $targetPsono, $targetSono, $loginid, $projectid) {
        $notes = [];
        $swapNo = 'SWP-' . date('ymdHis') . '-' . rand(100, 999);
        $forOrder = $targetSono ?: $targetPsono;

        $hist = $krfconn->prepare("INSERT INTO krf_allocation_history
            (swap_no, action, psono, sono, product_id, from_stockorderno, to_stockorderno, qty, old_poc_id, new_poc_id, for_psono, reason, created_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        if (!$hist) throw new Exception("History table krf_allocation_history is missing. Run SQL file allocation_swap/01 first.");
        $logH = function ($action, $poc, $from, $to, $qty, $oldId, $newId, $reason) use ($hist, $swapNo, $targetPsono, $loginid) {
            $ps = (string)$poc['psono']; $so = (string)$poc['sono']; $pid = intval($poc['product_id']);
            $hist->bind_param("sssssssiiisss", $swapNo, $action, $ps, $so, $pid, $from, $to, $qty, $oldId, $newId, $targetPsono, $reason, $loginid);
            if (!$hist->execute()) throw new Exception("Could not save swap history: " . $hist->error);
        };

        // Copy of B's row with new qty / batch. Columns not listed get table defaults.
        $insCopy = $krfconn->prepare("
            INSERT INTO krf_productionorder_consumed
                (psono, sono, stockorderno, product_id, product_name, consumed_qty, wastage_qty, projectid, created_by, created_at, updated_at,
                 confirmstatus, remark, original_stockorder_no, original_orderqty, allocated_stockorderno, allocated_psono,
                 allocate_healthyplant, allocate_unhealthyplant, isshifted, percentextrashifting, extraqtyforshifting,
                 dispatchedqty, allocatedby, allocatedat, status, tedit, teditremark)
            SELECT psono, sono, stockorderno, product_id, product_name, ?, wastage_qty, projectid, ?, NOW(), NOW(),
                   'Confirmed', CONCAT(IFNULL(remark,''), ?), original_stockorder_no, original_orderqty, ?, ?,
                   IF(IFNULL(allocate_healthyplant,0) > 0, ?, allocate_healthyplant), ?, isshifted, percentextrashifting, ?,
                   dispatchedqty, ?, NOW(), status, NULL, NULL
            FROM krf_productionorder_consumed WHERE id = ?");
        $closeOld = $krfconn->prepare("UPDATE krf_productionorder_consumed
            SET tedit = '1', confirmstatus = 'deallocated', teditremark = ?, updated_at = NOW()
            WHERE id = ? AND IFNULL(tedit,'') = ''");
        if (!$insCopy || !$closeOld) throw new Exception("Swap: could not prepare order rows: " . $krfconn->error);

        foreach ($validated['swaps'] as $sw) {
            $poc = $sw['poc'];
            $oldId = intval($poc['id']);
            $src = $sw['src'];
            $take = $sw['take'];
            $consumed = intval(round(floatval($poc['consumed_qty'])));
            $remain = $consumed - $take;
            $reason = $sw['reason'];

            // 1. B keeps the rest on the same batch.
            if ($remain > 0) {
                $q = (float)$remain;
                $rm = " | {$swapNo}: kept {$remain} on {$src}, gave {$take} to {$forOrder}";
                $allocStk = $poc['allocated_stockorderno'];   // keep NULL as NULL
                $allocPso = $poc['allocated_psono'];
                $unh = intval($poc['allocate_unhealthyplant'] ?? 0);
                $ext = intval($poc['extraqtyforshifting'] ?? 0);
                $insCopy->bind_param("dssssiiisi", $q, $loginid, $rm, $allocStk, $allocPso, $remain, $unh, $ext, $loginid, $oldId);
                if (!$insCopy->execute()) throw new Exception("Swap: could not save remaining plants: " . $insCopy->error);
                $logH('KEEP', $poc, $src, $src, $remain, $oldId, intval($krfconn->insert_id), $reason);
            }

            // 2. B gets the same number from the replacement batch(es).
            foreach ($sw['reps'] as $rp) {
                $q = (float)$rp['qty'];
                $qi = intval($rp['qty']);
                $rm = " | {$swapNo}: {$qi} moved from {$src} to {$rp['stockorder_no']} (plants of {$src} given to {$forOrder})";
                $rStk = $rp['stockorder_no'];
                $rPso = (string)$rp['psono'];
                $zero = 0;
                $insCopy->bind_param("dssssiiisi", $q, $loginid, $rm, $rStk, $rPso, $qi, $zero, $zero, $loginid, $oldId);
                if (!$insCopy->execute()) throw new Exception("Swap: could not save replacement plants: " . $insCopy->error);
                $logH('REPLACE', $poc, $src, $rStk, $qi, $oldId, intval($krfconn->insert_id), $reason);
            }

            // 3. Close B's old row.
            $tr = "Deallocated {$take} by {$loginid} on " . date('d-m-Y H:i') . " ({$swapNo}) for {$forOrder}: {$reason}";
            $tr = mb_substr($tr, 0, 500);
            $closeOld->bind_param("si", $tr, $oldId);
            $closeOld->execute();
            if ($closeOld->affected_rows !== 1) throw new Exception("Order {$sw['label']} was changed by someone else. Please reload and try again.");
            $logH('DEALLOCATE', $poc, $src, $src, $take, $oldId, 0, $reason);

            // 4. Bed rows (only if B already has them for this batch).
            as_swap_bed_rows($krfconn, $poc, $src, $take, $sw['reps'], $swapNo, $loginid, $projectid);

            $repTxt = implode(', ', array_map(function ($r) { return number_format($r['qty']) . ' from ' . $r['stockorder_no']; }, $sw['reps']));
            $notes[] = "{$sw['label']} now gets {$repTxt} (instead of {$src})";
        }
        $hist->close();
        $insCopy->close();
        $closeOld->close();
        return "Swap {$swapNo}: " . implode('; ', $notes) . ".";
    }
}

if (!function_exists('as_swap_bed_rows')) {
    function as_swap_bed_rows($krfconn, $poc, $src, $take, $reps, $swapNo, $loginid, $projectid) {
        $bPsono = trim((string)$poc['psono']);
        if ($bPsono === '') return;
        $pid = (string)$poc['product_id'];
        $st = $krfconn->prepare("SELECT * FROM krf_readystock_allocation
            WHERE psono = ? AND productid = ?
              AND (allocate_stockorder_no = ? OR (IFNULL(allocate_stockorder_no,'') = '' AND stockorder_no = ?))
              AND LOWER(IFNULL(status,'')) NOT IN ('cancel','dispatched')
              AND (tedit IS NULL OR tedit = '')
            ORDER BY id DESC");
        $st->bind_param("ssss", $bPsono, $pid, $src, $src);
        $st->execute();
        $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();
        if (empty($rows)) return;

        $close = $krfconn->prepare("UPDATE krf_readystock_allocation SET tedit = '1', teditremark = ?, updated_at = NOW(), updated_by = ? WHERE id = ?");
        $ins = $krfconn->prepare("INSERT INTO krf_readystock_allocation
            (projectid, polyhouse, psono, stockorder_no, allocate_stockorder_no, clientid, productid, productname, allocatedbed,
             allocate_ordqty, healthyplant, unhealthyplant, isshifted, percentextrashifting, shiftingqty,
             created_at, created_by, updated_at, updated_by, status, tedit, teditremark)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, NOW(), ?, ?, NULL, NULL)");
        if (!$close || !$ins) throw new Exception("Swap: could not prepare bed rows: " . $krfconn->error);

        $left = $take;
        $tmpl = $rows[0];
        foreach ($rows as $r) {
            if ($left <= 0) break;
            $q = intval($r['allocate_ordqty']);
            $cut = min($q, $left);
            if ($cut <= 0) continue;
            $left -= $cut;
            $rid = intval($r['id']);
            $tr = "{$swapNo}: {$cut} plants moved to other batch";
            $close->bind_param("ssi", $tr, $loginid, $rid);
            if (!$close->execute()) throw new Exception("Swap: could not close bed row: " . $close->error);
            $newQ = $q - $cut;
            if ($newQ > 0) {
                $beds = as_reduce_beds_json($r['allocatedbed'], $cut, as_is_shifted_val($r['isshifted']));
                $healthy = $newQ;
                $unh = intval($r['unhealthyplant']);
                $sh = (string)($r['isshifted'] ?? '0'); $pct = intval($r['percentextrashifting']); $shq = intval($r['shiftingqty']);
                $pj = intval($r['projectid']); $status = (string)$r['status'];
                $ins->bind_param("issssssssiiisiisss", $pj, $r['polyhouse'], $r['psono'], $r['stockorder_no'], $r['allocate_stockorder_no'], $r['clientid'],
                    $r['productid'], $r['productname'], $beds, $newQ, $healthy, $unh, $sh, $pct, $shq, $loginid, $loginid, $status);
                if (!$ins->execute()) throw new Exception("Swap: could not save bed row: " . $ins->error);
            }
        }

        foreach ($reps as $rp) {
            $q = intval($rp['qty']);
            $beds = $rp['beds'];
            $sum = 0;
            if (is_array($beds)) foreach ($beds as $b) $sum += intval($b['plants'] ?? 0);
            if (!is_array($beds) || empty($beds) || $sum !== $q) {
                $beds = [["polyhouse_id" => "", "polyhouse_name" => "", "bed_name" => "Bed", "tray_count" => (int)ceil($q / (as_is_shifted_val($tmpl['isshifted']) ? 125 : 126)),
                          "plants" => $q, "total_plants" => $q, "extra_plants" => 0]];
            }
            $bedsJson = json_encode(array_values($beds));
            $ph = function_exists('resolvePolyhouseName') ? resolvePolyhouseName($krfconn, $rp['stockorder_no'], $bedsJson, '') : '';
            $pj = intval($tmpl['projectid'] ?: $projectid);
            $zero = 0;
            $sh = (string)($tmpl['isshifted'] ?? '0'); $pct = intval($tmpl['percentextrashifting']);
            $status = 'allocated';
            $rStk = $rp['stockorder_no'];
            $ins->bind_param("issssssssiiisiisss", $pj, $ph, $tmpl['psono'], $rStk, $rStk, $tmpl['clientid'],
                $tmpl['productid'], $tmpl['productname'], $bedsJson, $q, $q, $zero, $sh, $pct, $zero, $loginid, $loginid, $status);
            if (!$ins->execute()) throw new Exception("Swap: could not save replacement bed row: " . $ins->error);
        }
        $close->close();
        $ins->close();
    }
}
