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
                        WHEN LOWER(TRIM(IFNULL(status, ''))) IN ('polyhouse','readytosale','partial dispatched','partialdispatched','openstock')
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

if (!function_exists('as_batch_avail_bal')) {
    // Avail Bal of a batch for an order — SAME formula as the Avail Bal column on the Allocate screen:
    //   available  = status Polyhouse/Readytosale/Partial Dispatched/PartialDispatched/Openstock (qty − failurecount), tedit empty
    //   ph total   = all trays (tedit empty)
    //   consumed   = other statuses (full qty) + failurecount of available trays,
    //                WITHOUT Loaded / Ready To Dispatch / Final Dispatch / Dispatched (those are in Assigned already)
    //   assigned   = plants allocated to OTHER orders (not $excludePsono)
    //   Avail Bal  = 0 if nothing in PH, else MIN(available, MAX(ord, ph total) − assigned − consumed)
    // RSO batch with no trays of its own: parent batch plants (same as the screen). Returns null if the batch is unknown.
    function as_batch_avail_bal($krfconn, $stk, $excludePsono) {
        $av = "LOWER(TRIM(IFNULL(ppd.status, ''))) IN ('polyhouse', 'readytosale', 'partial dispatched', 'partialdispatched', 'openstock')";
        $od = "LOWER(TRIM(IFNULL(ppd.status, ''))) IN ('loaded', 'readytodispatch', 'ready to dispatch', 'final dispatch', 'finaldispatch', 'dispatched', 'fulldispatch', 'full dispatch')";
        $st = $krfconn->prepare("
            SELECT pso.quantity AS total_qty,
                   (SELECT IFNULL(SUM(CAST(IFNULL(ppd.qtypertray, 0) AS SIGNED)), 0)
                    FROM krf_polyhouse_plant_details ppd WHERE ppd.stockorder_no = pso.stockorder_no AND (ppd.tedit IS NULL OR ppd.tedit = '')) AS ph_total,
                   (SELECT IFNULL(SUM(CASE WHEN {$av} THEN GREATEST(0, CAST(IFNULL(ppd.qtypertray, 0) AS SIGNED) - CAST(IFNULL(ppd.failurecount, 0) AS SIGNED)) ELSE 0 END), 0)
                    FROM krf_polyhouse_plant_details ppd WHERE ppd.stockorder_no = pso.stockorder_no AND (ppd.tedit IS NULL OR ppd.tedit = '')) AS ph_avail,
                   (SELECT IFNULL(SUM(CASE WHEN {$av} THEN LEAST(CAST(IFNULL(ppd.qtypertray, 0) AS SIGNED), GREATEST(0, CAST(IFNULL(ppd.failurecount, 0) AS SIGNED)))
                                           WHEN {$od} THEN 0 ELSE CAST(IFNULL(ppd.qtypertray, 0) AS SIGNED) END), 0)
                    FROM krf_polyhouse_plant_details ppd WHERE ppd.stockorder_no = pso.stockorder_no AND (ppd.tedit IS NULL OR ppd.tedit = '')) AS consumed_for_bal,
                   (SELECT IFNULL(SUM(poc.consumed_qty), 0)
                    FROM krf_productionorder_consumed poc
                    LEFT JOIN krf_provisional_sales_order prov ON (poc.psono = prov.psono)
                    WHERE (poc.allocated_stockorderno = pso.stockorder_no OR (IFNULL(poc.allocated_stockorderno, '') = '' AND poc.stockorderno = pso.stockorder_no))
                      AND (poc.psono != ? OR poc.psono IS NULL OR ? = '')
                      -- same as the Assigned column: confirmed rows of other orders, dispatched ones included
                      AND LOWER(TRIM(IFNULL(poc.confirmstatus, ''))) = 'confirmed'
                      AND (prov.status IS NULL OR LOWER(prov.status) != 'draft')
                      AND IFNULL(poc.tedit, '') = '') AS other_allocated_qty
            FROM krf_production_stockorder pso
            WHERE pso.stockorder_no = ? LIMIT 1
        ");
        if (!$st) return null;
        $st->bind_param("sss", $excludePsono, $excludePsono, $stk);
        $st->execute();
        $r = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$r) return null;
        $ord = intval($r['total_qty'] ?? 0);
        $phTotal = intval($r['ph_total'] ?? 0);
        $phAvail = intval($r['ph_avail'] ?? 0);
        $consumed = intval($r['consumed_for_bal'] ?? 0);
        $other = intval($r['other_allocated_qty'] ?? 0);
        if ($phTotal <= 0) {
            // RSO batch without its own trays: use the parent batch's plants in PH (as the screen does)
            $pa = as_batch_ph_avail($krfconn, $stk);
            $phTotal = ($ord > 0) ? min($ord, $pa) : $pa;
            $phAvail = $phTotal;
            $consumed = 0;
        }
        $bal = ($phTotal <= 0 || $phAvail <= 0) ? 0 : min($phAvail, max(0, max($ord, $phTotal) - ($other + $consumed)));
        return ['avail_bal' => $bal, 'ord' => $ord, 'ph_total' => $phTotal, 'ph_avail' => $phAvail, 'consumed' => $consumed, 'other' => $other];
    }
}

if (!function_exists('as_batch_free_balance')) {
    // Free plants of a batch for an order = Avail Bal (same formula as the Allocate screen).
    function as_batch_free_balance($krfconn, $stk, $excludePsono) {
        $b = as_batch_avail_bal($krfconn, $stk, $excludePsono);
        return $b ? (int)$b['avail_bal'] : 0;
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
                (soi_id, psono, sono, stockorderno, product_id, product_name, consumed_qty, wastage_qty, projectid, created_by, created_at, updated_at,
                 confirmstatus, remark, original_stockorder_no, original_orderqty, allocated_stockorderno, allocated_psono,
                 allocate_healthyplant, allocate_unhealthyplant, isshifted, percentextrashifting, extraqtyforshifting,
                 dispatchedqty, allocatedby, allocatedat, status, tedit, teditremark)
            SELECT soi_id, psono, sono, stockorderno, product_id, product_name, ?, wastage_qty, projectid, ?, NOW(), NOW(),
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

if (!function_exists('as_poc_line_cond')) {
    // SQL condition: only the consumed rows of ONE order line (krf_sales_order_items.id).
    // Rows not yet linked (soi_id NULL) count only when the order has just one line of this product
    // (same product on 2+ lines with different delivery dates must never mix). '' when the line is unknown.
    function as_poc_line_cond($krfconn, $soiId, $psono, $productId, $alias = '') {
        $soiId = (int)$soiId;
        if ($soiId <= 0) return '';
        $a = $alias !== '' ? $alias . '.' : '';
        $ep = $krfconn->real_escape_string((string)$psono);
        $ed = $krfconn->real_escape_string((string)$productId);
        return " AND ({$a}soi_id = {$soiId} OR ({$a}soi_id IS NULL AND (SELECT COUNT(*) FROM krf_sales_order_items s_l
                    WHERE s_l.psono = '{$ep}' AND s_l.product_id = '{$ed}' AND IFNULL(s_l.tedit, '') = '') <= 1))";
    }
}

if (!function_exists('as_line_rsa_products')) {
    // Product ids under which an order line's krf_readystock_allocation rows are saved.
    // A batch of another variety can be given to a line (VNR 446 line gets an UNNATI batch): the allocation row then
    // carries the BATCH's product, while the order line / consumed row / invoice keep the order's product.
    // So: the line's own product + the product saved on this order's allocation rows of the line's batches
    // (batches = $batches, else the line's open consumed rows), except a product that another open line of the same
    // order books itself (that line's rows must never be touched).
    function as_line_rsa_products($krfconn, $psono, $orderPid, array $batches = []) {
        $orderPid = trim((string)$orderPid);
        $out = $orderPid !== '' ? [$orderPid] : [];
        $psono = trim((string)$psono);
        if ($psono === '' || $orderPid === '') return $out;
        $ep = $krfconn->real_escape_string($psono);
        $ed = $krfconn->real_escape_string($orderPid);
        $batches = array_values(array_unique(array_filter(array_map('trim', $batches))));
        if (empty($batches)) {
            $res = $krfconn->query("SELECT DISTINCT COALESCE(NULLIF(TRIM(allocated_stockorderno), ''), TRIM(stockorderno)) AS b
                FROM krf_productionorder_consumed
                WHERE psono = '{$ep}' AND product_id = '{$ed}' AND IFNULL(tedit, '') = ''
                  AND LOWER(IFNULL(status, '')) NOT IN ('cancel', 'cancelled')");
            while ($res && $r = $res->fetch_assoc()) if ($r['b'] !== '' && $r['b'] !== null) $batches[] = $r['b'];
        }
        if (empty($batches)) return $out;
        $in = implode(',', array_map(function ($b) use ($krfconn) { return "'" . $krfconn->real_escape_string($b) . "'"; }, $batches));
        $res = $krfconn->query("SELECT DISTINCT TRIM(productid) AS pid FROM krf_readystock_allocation
            WHERE psono = '{$ep}' AND COALESCE(NULLIF(TRIM(allocate_stockorder_no), ''), TRIM(stockorder_no)) IN ({$in})
              AND NULLIF(TRIM(IFNULL(productid, '')), '') IS NOT NULL AND TRIM(productid) <> '{$ed}'");
        $extra = [];
        while ($res && $r = $res->fetch_assoc()) $extra[] = (string)$r['pid'];
        if (empty($extra)) return $out;
        $other = [];
        $res = $krfconn->query("SELECT DISTINCT TRIM(product_id) AS pid FROM krf_sales_order_items
            WHERE psono = '{$ep}' AND IFNULL(tedit, '') = '' AND TRIM(product_id) <> '{$ed}'");
        while ($res && $r = $res->fetch_assoc()) $other[] = (string)$r['pid'];
        foreach ($extra as $p) if (!in_array($p, $other, true)) $out[] = $p;
        return array_values(array_unique($out));
    }
}

if (!function_exists('as_sql_in_list')) {
    // 'a','b' list for SQL IN (...), escaped.
    function as_sql_in_list($krfconn, array $vals) {
        $vals = array_values(array_unique(array_map('strval', $vals)));
        if (empty($vals)) return "''";
        return implode(',', array_map(function ($v) use ($krfconn) { return "'" . $krfconn->real_escape_string($v) . "'"; }, $vals));
    }
}

if (!function_exists('as_set_poc_soi')) {
    // Link a consumed row to its order line (only if not linked yet).
    function as_set_poc_soi($krfconn, $pocId, $soiId) {
        $pocId = (int)$pocId; $soiId = (int)$soiId;
        if ($pocId <= 0 || $soiId <= 0) return;
        $krfconn->query("UPDATE krf_productionorder_consumed SET soi_id = {$soiId} WHERE id = {$pocId} AND soi_id IS NULL");
    }
}

if (!function_exists('as_copy_row')) {
    // Copy one row of $table (all columns except id) with some columns changed. Returns the new id.
    function as_copy_row($krfconn, $table, $id, array $set) {
        static $cols = [];
        if (!isset($cols[$table])) {
            $cols[$table] = [];
            $rc = $krfconn->query("SHOW COLUMNS FROM `{$table}`");
            while ($rc && $c = $rc->fetch_assoc()) if ($c['Field'] !== 'id') $cols[$table][] = $c['Field'];
        }
        $sel = []; $types = ''; $vals = [];
        foreach ($cols[$table] as $c) {
            if (array_key_exists($c, $set)) {
                if ($set[$c] === null) { $sel[] = 'NULL'; }
                else { $sel[] = '?'; $types .= 's'; $vals[] = (string)$set[$c]; }
            } else $sel[] = "`{$c}`";
        }
        $st = $krfconn->prepare("INSERT INTO `{$table}` (`" . implode('`,`', $cols[$table]) . "`) SELECT " . implode(',', $sel) . " FROM `{$table}` WHERE id = ?");
        if (!$st) throw new Exception("Copy in {$table} failed: " . $krfconn->error);
        $types .= 'i'; $vals[] = (int)$id;
        $st->bind_param($types, ...$vals);
        if (!$st->execute()) throw new Exception("Copy in {$table} failed: " . $st->error);
        $newId = (int)$krfconn->insert_id;
        $st->close();
        return $newId;
    }
}

if (!function_exists('as_apply_dispatch_to_consumed')) {
    /**
     * Dispatch of one ORDER LINE -> krf_productionorder_consumed (user's rule, 2026-12-02):
     *  - same product, dispatched qty = allocated qty    -> only status (FullDispatch) on the line's rows
     *  - dispatched qty < allocated qty                  -> old row keeps the PENDING qty (stays allocated, same batch)
     *                                                       + ONE new row for the dispatched qty with status FullDispatch
     *  - product changed (dispatched as another product) -> same split; the new row carries the dispatched product
     *                                                       (and batch); an old row left with 0 pending is closed
     * Rows are those of this line only (soi_id; see as_poc_line_cond), open and not yet dispatched.
     * $o: soi_id, psono, booked_product_id, disp_product_id, disp_product_name, disp_batch (optional), qty, loginid
     * Returns ['rows' => rows found, 'full' => n, 'split' => n, 'closed' => n, 'left' => qty not matched].
     */
    function as_apply_dispatch_to_consumed($krfconn, array $o) {
        $soiId = (int)($o['soi_id'] ?? 0);
        $psono = trim((string)($o['psono'] ?? ''));
        $booked = trim((string)($o['booked_product_id'] ?? ''));
        $dispPid = trim((string)($o['disp_product_id'] ?? ''));
        $dispPname = trim((string)($o['disp_product_name'] ?? ''));
        $dispBatch = trim((string)($o['disp_batch'] ?? ''));
        $qty = (int)round((float)($o['qty'] ?? 0));
        $login = (string)($o['loginid'] ?? 'system');
        // order line split on partial dispatch: dispatched rows belong to the NEW (dispatched) line
        $newSoi = (int)($o['new_row_soi_id'] ?? 0);
        $out = ['rows' => 0, 'full' => 0, 'split' => 0, 'closed' => 0, 'left' => $qty];
        if ($psono === '' || $booked === '' || $qty <= 0) return $out;
        $changed = ($dispPid !== '' && $dispPid !== $booked);

        $ep = $krfconn->real_escape_string($psono);
        $eb = $krfconn->real_escape_string($booked);
        $res = $krfconn->query("SELECT id, consumed_qty, allocate_healthyplant, stockorderno, allocated_stockorderno
            FROM krf_productionorder_consumed
            WHERE psono = '{$ep}' AND product_id = '{$eb}' AND IFNULL(tedit, '') = ''
              AND LOWER(TRIM(IFNULL(status, ''))) NOT IN ('dispatched', 'fulldispatch', 'cancelled', 'cancel')
              " . as_poc_line_cond($krfconn, $soiId, $psono, $booked) . "
            ORDER BY id ASC");
        $rows = [];
        while ($res && $r = $res->fetch_assoc()) $rows[] = $r;
        $out['rows'] = count($rows);
        if (!$rows) return $out;

        $now = date('d-M-Y H:i');
        $stamp = date('Y-m-d H:i:s');
        $full = $krfconn->prepare("UPDATE krf_productionorder_consumed
            SET status = 'FullDispatch', dispatchedqty = CAST(consumed_qty AS SIGNED), dispatchedby = ?, dispatchedat = NOW(), updated_at = NOW(),
                soi_id = IF(? > 0, ?, soi_id)
            WHERE id = ? AND IFNULL(tedit, '') = ''");
        $fullSoi = $newSoi > 0 ? $newSoi : 0;
        if (!$full) throw new Exception("Consumed update failed: " . $krfconn->error);
        $left = $qty;
        foreach ($rows as $r) {
            if ($left <= 0) break;
            $rid = (int)$r['id'];
            $rq = (int)round((float)$r['consumed_qty']);
            if ($rq <= 0) continue;
            $take = min($rq, $left);
            if (!$changed && $take === $rq) {
                // whole row dispatched with the same product: status only
                $full->bind_param("siii", $login, $fullSoi, $fullSoi, $rid);
                $full->execute();
                $out['full']++;
            } else {
                // ONE new row for the dispatched part (status FullDispatch)
                $hp = (int)($r['allocate_healthyplant'] ?? 0);
                $set = [
                    'consumed_qty' => $take,
                    'allocate_healthyplant' => $hp > 0 ? $take : $hp,
                    'status' => 'FullDispatch',
                    'dispatchedqty' => $take,
                    'dispatchedby' => $login,
                    'dispatchedat' => $stamp,
                    'created_at' => $stamp,
                    'updated_at' => $stamp,
                    'tedit' => null,
                    'teditremark' => null,
                    'remark' => "Dispatched {$take} of row #{$rid}" . ($changed ? " as product {$dispPid}" : "") . " on {$now} by {$login}",
                ];
                if ($newSoi > 0) $set['soi_id'] = $newSoi; elseif ($soiId > 0) $set['soi_id'] = $soiId;
                if ($changed) {
                    $set['product_id'] = $dispPid;
                    if ($dispPname !== '') $set['product_name'] = $dispPname;
                    if ($dispBatch !== '') { $set['stockorderno'] = $dispBatch; $set['allocated_stockorderno'] = $dispBatch; }
                }
                $newId = as_copy_row($krfconn, 'krf_productionorder_consumed', $rid, $set);

                // old row keeps the pending qty (still allocated), or is closed when nothing is left
                $pending = $rq - $take;
                if ($pending > 0) {
                    $u = $krfconn->prepare("UPDATE krf_productionorder_consumed
                        SET consumed_qty = ?,
                            allocate_healthyplant = IF(IFNULL(allocate_healthyplant, 0) > 0, GREATEST(0, allocate_healthyplant - ?), allocate_healthyplant),
                            remark = CONCAT(IFNULL(remark, ''), ?), updated_at = NOW(),
                            soi_id = IF(soi_id IS NULL AND ? > 0, ?, soi_id)
                        WHERE id = ? AND IFNULL(tedit, '') = ''");
                    $note = " | {$take} dispatched (row #{$newId}), {$pending} pending";
                    $u->bind_param("iisiii", $pending, $take, $note, $soiId, $soiId, $rid);
                    $u->execute();
                    $u->close();
                    $out['split']++;
                } else {
                    $u = $krfconn->prepare("UPDATE krf_productionorder_consumed
                        SET tedit = '1', confirmstatus = 'product_changed', teditremark = ?, updated_at = NOW()
                        WHERE id = ? AND IFNULL(tedit, '') = ''");
                    $note = "All {$take} dispatched as product {$dispPid} (row #{$newId}) on {$now} by {$login}";
                    $u->bind_param("si", $note, $rid);
                    $u->execute();
                    $u->close();
                    $out['closed']++;
                }
            }
            $left -= $take;
        }
        $full->close();
        $out['left'] = max(0, $left);
        return $out;
    }
}

if (!function_exists('as_split_bed_json')) {
    // Split an allocatedbed JSON into the dispatched part ($take plants, taken bed by bed in order) and the rest.
    // Tray counts follow the plants of each bed. Returns [dispatchedJson, pendingJson] (null when no beds).
    function as_split_bed_json($json, $take) {
        $beds = json_decode((string)$json, true);
        if (!is_array($beds) || empty($beds)) return [null, null];
        $d = []; $p = []; $left = (int)$take;
        foreach ($beds as $b) {
            $pl = (int)($b['plants'] ?? 0);
            $tr = (int)($b['tray_count'] ?? 0);
            $t = min($pl, max(0, $left));
            if ($t > 0) {
                $dt = ($pl > 0 && $tr > 0) ? (int)ceil($tr * $t / $pl) : $tr;
                $x = $b; $x['plants'] = $t; $x['total_plants'] = $t; $x['tray_count'] = $dt; $x['extra_plants'] = 0;
                $d[] = $x;
                if ($pl - $t > 0) { $y = $b; $y['plants'] = $pl - $t; $y['total_plants'] = $pl - $t; $y['tray_count'] = max(1, $tr - $dt); $p[] = $y; }
                $left -= $t;
            } else {
                $p[] = $b;
            }
        }
        return [json_encode(array_values($d)), json_encode(array_values($p))];
    }
}

if (!function_exists('as_split_order_line')) {
    /**
     * Partial dispatch of an order line (krf_sales_order_items): same idea as the consumed rule.
     * The OLD line keeps the PENDING quantity (keeps its id, allocation and gets the remaining delivery date);
     * a NEW line is made for the dispatched quantity (money fields split by quantity). Returns the new line id.
     */
    function as_split_order_line($krfconn, $soiId, $dispQty, $remainingDate, $login) {
        $soiId = (int)$soiId; $dispQty = (int)$dispQty;
        $r = $krfconn->query("SELECT * FROM krf_sales_order_items WHERE id = {$soiId} LIMIT 1");
        $row = $r ? $r->fetch_assoc() : null;
        if (!$row) throw new Exception("Order line #{$soiId} not found.");
        $qty = (int)$row['quantity'];
        if ($dispQty <= 0 || $dispQty >= $qty) throw new Exception("Not a partial dispatch for line #{$soiId}.");
        $pend = $qty - $dispQty;
        $f = $dispQty / max(1, $qty);
        $money = ['taxableamount', 'cgst_amount', 'sgst_amount', 'igst_amount', 'discount_amount', 'freight_charges', 'tax_amount', 'amount', 'roundoffamount'];
        $now = date('d-M-Y H:i');
        $set = [
            'quantity' => $dispQty,
            'allocate_ordqty' => min((int)$row['allocate_ordqty'], $dispQty),
            'reservedqty' => min((int)$row['reservedqty'], $dispQty),
            'balancereservedqty' => 0,
            'healthyplant' => min((int)$row['healthyplant'], $dispQty),
            'shiftingqty' => (int)round((int)$row['shiftingqty'] * $f),
            'dispatchedqty' => 0,
            'remark' => trim(($row['remark'] ?? '') . " | Dispatched part ({$dispQty}) of line #{$soiId} on {$now} by {$login}", ' |'),
            'tedit' => null, 'teditremark' => null,
        ];
        foreach ($money as $m) if (isset($row[$m]) && $row[$m] !== null && $row[$m] !== '') $set[$m] = round((float)$row[$m] * $f, 2);
        $newId = as_copy_row($krfconn, 'krf_sales_order_items', $soiId, $set);

        // old line = pending part
        $sets = ["quantity = {$pend}",
                 "allocate_ordqty = GREATEST(0, IFNULL(allocate_ordqty, 0) - {$dispQty})",
                 "reservedqty = GREATEST(0, IFNULL(reservedqty, 0) - {$dispQty})",
                 "healthyplant = GREATEST(0, IFNULL(healthyplant, 0) - {$dispQty})",
                 "shiftingqty = GREATEST(0, IFNULL(shiftingqty, 0) - " . (int)round((int)$row['shiftingqty'] * $f) . ")",
                 "balancereservedqty = GREATEST(0, {$pend} - GREATEST(0, IFNULL(allocate_ordqty, 0) - {$dispQty}))"];
        foreach ($money as $m) if (isset($row[$m]) && $row[$m] !== null && $row[$m] !== '') $sets[] = "{$m} = " . round((float)$row[$m] - round((float)$row[$m] * $f, 2), 2);
        if (!empty($remainingDate)) {
            $d = date('Y-m-d', strtotime($remainingDate));
            $sets[] = "deliverydate = '{$d}'";
            $sets[] = "confirmdeliverydate = '{$d}'";
        }
        $note = $krfconn->real_escape_string(" | {$dispQty} dispatched as line #{$newId}, {$pend} pending" . (!empty($remainingDate) ? " (next delivery {$remainingDate})" : "") . " on {$now} by {$login}");
        $sets[] = "remark = CONCAT(IFNULL(remark, ''), '{$note}')";
        $sets[] = "ammendedby = '" . $krfconn->real_escape_string($login) . "'";
        $sets[] = "updateamended = NOW()";
        if (!$krfconn->query("UPDATE krf_sales_order_items SET " . implode(', ', $sets) . " WHERE id = {$soiId}")) {
            throw new Exception("Could not update order line #{$soiId}: " . $krfconn->error);
        }
        return $newId;
    }
}

if (!function_exists('as_split_rsa_for_dispatch')) {
    /**
     * Partial dispatch -> krf_readystock_allocation of THIS order + product + batch:
     * the dispatched plants go to a row with status 'dispatched' (beds = the part taken), the rest stays 'allocated'
     * on the old row with the remaining beds. A row dispatched in full just gets status 'dispatched'.
     */
    function as_split_rsa_for_dispatch($krfconn, $psono, $productId, $batch, $dispQty, $login) {
        $ep = $krfconn->real_escape_string($psono);
        $eb = $krfconn->real_escape_string($batch);
        // order's product + the batch's own product when a batch of another variety was given to this line
        $prodIn = as_sql_in_list($krfconn, as_line_rsa_products($krfconn, $psono, $productId, $batch !== '' ? array_map('trim', explode(',', $batch)) : []));
        $res = $krfconn->query("SELECT id, allocate_ordqty, allocatedbed FROM krf_readystock_allocation
            WHERE psono = '{$ep}' AND productid IN ({$prodIn}) AND (tedit IS NULL OR tedit = '')
              AND (allocate_stockorder_no = '{$eb}' OR stockorder_no = '{$eb}' OR '{$eb}' = '')
              AND LOWER(IFNULL(status, '')) NOT IN ('dispatched', 'cancel')
            ORDER BY id ASC");
        $left = (int)$dispQty; $n = 0;
        $el = $krfconn->real_escape_string($login);
        while ($res && ($row = $res->fetch_assoc()) && $left > 0) {
            $rid = (int)$row['id']; $q = (int)$row['allocate_ordqty'];
            if ($q <= 0) continue;
            $take = min($q, $left);
            if ($take === $q) {
                $krfconn->query("UPDATE krf_readystock_allocation SET status = 'dispatched', dispatchqty = {$take}, updated_by = '{$el}', updated_at = NOW() WHERE id = {$rid}");
            } else {
                [$dJson, $pJson] = as_split_bed_json($row['allocatedbed'], $take);
                $set = ['allocate_ordqty' => $take, 'healthyplant' => $take, 'dispatchqty' => $take, 'status' => 'dispatched',
                        'updated_by' => $login, 'updated_at' => date('Y-m-d H:i:s'), 'tedit' => null, 'teditremark' => null];
                if ($dJson !== null) $set['allocatedbed'] = $dJson;
                as_copy_row($krfconn, 'krf_readystock_allocation', $rid, $set);
                $pend = $q - $take;
                $bedSql = ($pJson !== null) ? ", allocatedbed = '" . $krfconn->real_escape_string($pJson) . "'" : "";
                $krfconn->query("UPDATE krf_readystock_allocation SET allocate_ordqty = {$pend}, healthyplant = GREATEST(0, healthyplant - {$take}){$bedSql},
                    updated_by = '{$el}', updated_at = NOW() WHERE id = {$rid}");
            }
            $left -= $take; $n++;
        }
        return $n;
    }
}
