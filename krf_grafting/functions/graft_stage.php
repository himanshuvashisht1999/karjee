<?php
/**
 * Grafted tray stages in the polyhouse (user, 2026-12-12, sql 38).
 *
 *   Receive from Grafting -> Hardening -> Clip Stick Removal -> Readytosale -> (dispatch: Ready to Load / Final Dispatch)
 *                                    \-> Empty After Shifting (trays emptied when plants are put together)
 *
 * Polyhouse > Grafted Tray Stages (grafted_stages.php): scan one grafted tray (source_type 'Graft'); the step works on the
 * trays of its order in that polyhouse + bed that are in the step's "from" stage (all of them, or the number typed).
 *   clip   Hardening          -> Clip Stick Removal
 *   ready  Clip Stick Removal -> Readytosale  (+ its krf_readytosale_stocks row: made now, or the old open row set to Readytosale)
 *   empty  Hardening / Clip Stick Removal -> Empty After Shifting: the trays with the fewest plants; their plants fill the gaps
 *          (failurecount) of the other trays of that bed and stage; plants with no gap left are counted as lost.
 * Each step = one krf_graft_stage_move row + its trays with what they were before. Undo puts exactly that back, and is
 * refused when a tray (or its ready-to-sale row) has moved on since (loaded, dispatched, next stage...).
 */

if (!function_exists('gs_actions')) {

    /** The steps: from stage(s), to status, growth_stage / workingstatus to write. */
    function gs_actions(): array
    {
        return [
            'clip'  => ['label' => 'Clip Stick Removal', 'from' => ['Hardening'], 'to' => 'Clip Stick Removal', 'growth' => 'Clip Stick Removal', 'working' => 'Clip Stick Removal'],
            'ready' => ['label' => 'Ready to Sale', 'from' => ['Clip Stick Removal'], 'to' => 'Readytosale', 'growth' => 'ReadyToSale', 'working' => 'Polyhouse'],
            'empty' => ['label' => 'Empty After Shifting', 'from' => ['Hardening', 'Clip Stick Removal'], 'to' => 'Empty After Shifting', 'growth' => 'Empty After Shifting', 'working' => 'Empty After Shifting'],
        ];
    }

    /** Stages shown for a bed (in this order). */
    function gs_stages(): array
    {
        return ['Hardening', 'Clip Stick Removal', 'Readytosale'];
    }

    function gs_bed_text(array $t): string
    {
        return $t['polyhouse'] . ' / ' . ($t['bed'] !== '' ? $t['bed'] : 'no bed');
    }

    /** The scanned grafted tray and the trays / plants of its order in that bed per stage. */
    function gs_find(mysqli $krf, $hrm, int $projectid, string $code): array
    {
        $t = gf_rows($krf, "SELECT d.polyhouseplantid, d.barcode, d.stockorder_no, d.status, d.polyhouseid, COALESCE(d.bed_no, '') bed,
                   COALESCE(d.source_type, 'Seed') source_type, COALESCE(pm.polyhousename, d.polyhouseid) polyhouse,
                   COALESCE(pm.locationid, d.locationid, '') locationid, COALESCE(s.product_name, d.productname) product_name, s.clientid, cm.client_name
            FROM krf_polyhouse_plant_details d
            LEFT JOIN krf_polyhouse_master pm ON pm.polyhouseid = d.polyhouseid
            LEFT JOIN krf_production_stockorder s ON s.stockorder_no = d.stockorder_no AND (s.tedit IS NULL OR s.tedit = '')
            LEFT JOIN krf_client_master cm ON cm.client_id = s.clientid
            WHERE d.projectid = ? AND d.barcode = ? AND (d.tedit IS NULL OR d.tedit = '')
            ORDER BY d.polyhouseplantid DESC LIMIT 1", [$projectid, $code]);
        if (!$t) {
            throw new RuntimeException('Tray ' . $code . ' was not found.');
        }
        $t = $t[0];
        if ($t['source_type'] !== 'Graft') {
            throw new RuntimeException('Tray ' . $t['barcode'] . ' is not a grafted tray (it is a ' . ($t['source_type'] === 'Seed' ? 'seed' : $t['source_type']) . ' tray).');
        }
        if ($t['status'] === 'Move for Polyhouse') {
            throw new RuntimeException('Tray ' . $t['barcode'] . ' is not received yet. Receive it first on Receive from Grafting.');
        }
        if (!in_array($t['status'], gs_stages(), true)) {
            throw new RuntimeException('Tray ' . $t['barcode'] . ' (' . $t['stockorder_no'] . ') is not in a polyhouse stage now (status: '
                . ($t['status'] !== '' ? $t['status'] : 'empty') . ').');
        }
        $t['location'] = gf_location_names($hrm, [$t['locationid']])[$t['locationid']] ?? ($t['locationid'] !== '' ? $t['locationid'] : 'No location');
        $t['stages'] = gs_bed_counts($krf, $projectid, $t);
        return $t;
    }

    /** Trays / plants / oldest move day of one order in one bed, per stage. */
    function gs_bed_counts(mysqli $krf, int $projectid, array $t): array
    {
        $out = [];
        foreach (gs_stages() as $s) {
            $out[$s] = ['trays' => 0, 'plants' => 0, 'since' => null];
        }
        $in = implode(',', array_fill(0, count(gs_stages()), '?'));
        foreach (gf_rows($krf, "SELECT d.status, COUNT(*) trays, SUM(" . gf_plants_sql() . ") plants, MIN(d.move_at) since
                FROM krf_polyhouse_plant_details d
                WHERE d.projectid = ? AND d.stockorder_no = ? AND d.polyhouseid = ? AND COALESCE(d.bed_no, '') = ?
                  AND d.source_type = 'Graft' AND (d.tedit IS NULL OR d.tedit = '') AND d.status IN ($in)
                GROUP BY d.status", array_merge([$projectid, $t['stockorder_no'], $t['polyhouseid'], $t['bed']], gs_stages())) as $r) {
            $out[$r['status']] = ['trays' => (int) $r['trays'], 'plants' => (int) $r['plants'], 'since' => $r['since']];
        }
        return $out;
    }

    /** Open ready-to-sale row of a tray (not edited away, not dispatched / removed). */
    function gs_rts_row(mysqli $krf, int $projectid, array $tray): ?array
    {
        $r = gf_rows($krf, "SELECT id, status FROM krf_readytosale_stocks
            WHERE projectid = ? AND barcode = ? AND polyhouseplantid = ? AND (tedit IS NULL OR tedit = '')
              AND status IN ('Hardening', 'Clip Stick Removal', 'Readytosale', 'Ready to sale', 'ReadyToSale')
            ORDER BY id DESC LIMIT 1 FOR UPDATE", [$projectid, (string) $tray['barcode'], (string) $tray['polyhouseplantid']]);
        return $r ? $r[0] : null;
    }

    /**
     * Do one step on the scanned tray's bed. $n = trays (0 = all in the from stage), $from = stage for 'empty'.
     * Returns [move id, trays, plants, lost, $t].
     */
    function gs_move(mysqli $krf, $hrm, int $projectid, string $code, string $action, int $n, string $from, string $remark): array
    {
        $acts = gs_actions();
        if (!isset($acts[$action])) {
            throw new RuntimeException('Unknown step.');
        }
        $a = $acts[$action];
        if ($action !== 'empty' || !in_array($from, $a['from'], true)) {
            $from = $a['from'][0];
        }
        if ($action === 'empty' && $n <= 0) {
            throw new RuntimeException('Please enter how many trays became empty.');
        }
        $t = gs_find($krf, $hrm, $projectid, $code);
        $pl = gf_plants_sql();
        $krf->begin_transaction();
        try {
            $trays = gf_rows($krf, "SELECT d.polyhouseplantid, d.barcode, d.status, d.growth_stage, d.workingstatus, d.failurecount,
                    CAST(d.qtypertray AS SIGNED) size, d.tray_id, d.psono, d.productid, d.productname, $pl plants
                FROM krf_polyhouse_plant_details d
                WHERE d.projectid = ? AND d.stockorder_no = ? AND d.polyhouseid = ? AND COALESCE(d.bed_no, '') = ?
                  AND d.source_type = 'Graft' AND (d.tedit IS NULL OR d.tedit = '') AND d.status = ?
                ORDER BY " . ($action === 'empty' ? 'plants, d.polyhouseplantid DESC' : '(d.polyhouseplantid = ?) DESC, d.move_at, d.polyhouseplantid') . " FOR UPDATE",
                $action === 'empty' ? [$projectid, $t['stockorder_no'], $t['polyhouseid'], $t['bed'], $from]
                    : [$projectid, $t['stockorder_no'], $t['polyhouseid'], $t['bed'], $from, (int) $t['polyhouseplantid']]);
            if (!$trays) {
                throw new RuntimeException('No tray of ' . $t['stockorder_no'] . ' in ' . gs_bed_text($t) . ' is in ' . $from . ' now.');
            }
            if ($n > count($trays)) {
                throw new RuntimeException('Only ' . count($trays) . ' trays of ' . $t['stockorder_no'] . ' in ' . gs_bed_text($t) . ' are in ' . $from . '.');
            }
            if ($action === 'empty' && $n >= count($trays)) {
                throw new RuntimeException('Some trays must stay to take the plants: ' . count($trays) . ' trays are in ' . $from
                    . ', so at most ' . (count($trays) - 1) . ' can become empty. Use the Movement page (Tray Dead / Removed) when all plants are dead.');
            }
            $take = $n > 0 ? array_slice($trays, 0, $n) : $trays;
            $user = gf_user();
            $ids = array_map('intval', array_column($take, 'polyhouseplantid'));
            $plants = array_sum(array_column($take, 'plants'));

            // empty: plants of the emptied trays go into the gaps of the other trays (biggest gap first)
            $fills = [];
            $lost = 0;
            if ($action === 'empty') {
                $left = $plants;
                $rest = array_slice($trays, count($take));
                usort($rest, function ($x, $y) { return ((int) $y['failurecount']) <=> ((int) $x['failurecount']); });
                foreach ($rest as $r) {
                    $gap = min((int) $r['failurecount'], (int) $r['size']);
                    if ($left <= 0 || $gap <= 0) {
                        continue;
                    }
                    $put = min($gap, $left);
                    $left -= $put;
                    $fills[] = $r + ['put' => $put, 'new_fail' => (int) $r['failurecount'] - $put];
                }
                $lost = $left;
            }

            $note = "[Moved to '" . $a['to'] . "' | " . count($ids) . ' tray(s) by ' . $user . ' on ' . date('d-M-Y h:i A') . ' | Note: Grafted Tray Stages, '
                . gs_bed_text($t) . ($action === 'empty' ? ', ' . ($plants - $lost) . ' plants put into other trays' . ($lost ? ', ' . $lost . ' lost' : '') : '')
                . ($remark !== '' ? ' | ' . $remark : '') . ']';
            $in = implode(',', array_fill(0, count($ids), '?'));
            $st = gf_exec($krf, "UPDATE krf_polyhouse_plant_details SET status = ?, growth_stage = ?, workingstatus = ?, move_at = CURDATE(), updated_at = NOW(), updated_by = ?,
                    movementremark = IF(movementremark IS NULL OR movementremark = '', ?, CONCAT(movementremark, '\n', ?))
                WHERE status = ? AND polyhouseplantid IN ($in)", array_merge([$a['to'], $a['growth'], $a['working'], $user, $note, $note, $from], $ids));
            $done = $st->affected_rows;
            $st->close();
            if ($done !== count($ids)) {
                throw new RuntimeException('Some trays of this bed changed while saving. Please scan again.');
            }
            foreach ($fills as $f) {
                $fn = "[Plants added | " . $f['put'] . ' plants from emptied trays by ' . $user . ' on ' . date('d-M-Y h:i A') . ']';
                gf_exec($krf, "UPDATE krf_polyhouse_plant_details SET failurecount = ?, updated_at = NOW(), updated_by = ?,
                        movementremark = IF(movementremark IS NULL OR movementremark = '', ?, CONCAT(movementremark, '\n', ?))
                    WHERE polyhouseplantid = ?", [$f['new_fail'], $user, $fn, $fn, (int) $f['polyhouseplantid']])->close();
            }

            $st = gf_exec($krf, "INSERT INTO krf_graft_stage_move (projectid, stockorder_no, product_name, polyhouseid, polyhouse_name, locationid, bed_no, action,
                    from_status, to_status, trays, plants, plants_lost, scanned_barcode, remark, status, moved_by)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Active',?)",
                [$projectid, $t['stockorder_no'], $t['product_name'], (string) $t['polyhouseid'], $t['polyhouse'], $t['locationid'], $t['bed'], $action,
                 $from, $a['to'], count($ids), $plants, $lost, $t['barcode'], $remark !== '' ? $remark : null, $user]);
            $mid = $krf->insert_id;
            $st->close();

            // ready-to-sale stock rows (same columns as the rest of the software)
            $so = null;
            foreach ($take as $x) {
                $rts = gs_rts_row($krf, $projectid, $x);
                $rtsId = $rts ? (int) $rts['id'] : null;
                $rtsPrev = $rts ? $rts['status'] : null;
                $created = 0;
                if ($action === 'ready') {
                    if ($rts && $rts['status'] !== 'Readytosale') {
                        gf_exec($krf, "UPDATE krf_readytosale_stocks SET status = 'Readytosale', bedqrcode = ?, updated_at = NOW(),
                                remarks = CONCAT(COALESCE(remarks, ''), IF(COALESCE(remarks, '') = '', '', ' | '), ?) WHERE id = ?",
                            [$t['bed'], 'Ready to sale: Grafted Tray Stages (' . $mid . ')', $rtsId])->close();
                    } elseif (!$rts) {
                        if ($so === null) {
                            $r = gf_rows($krf, "SELECT psono, clientid, IFNULL(confirmdeliverydate, expected_delivery_date) delivery FROM krf_production_stockorder
                                WHERE projectid = ? AND stockorder_no = ? AND (tedit IS NULL OR tedit = '') ORDER BY id DESC LIMIT 1", [$projectid, $t['stockorder_no']]);
                            $so = $r ? $r[0] : ['psono' => null, 'clientid' => null, 'delivery' => null];
                        }
                        gf_exec($krf, "INSERT INTO krf_readytosale_stocks (stockorder_no, psono, projectid, productionclientid, productid, productname, trayid, qtypertray,
                                locationid, locationname, polyhouseplantid, barcode, bedqrcode, deliverydate, remarks, status, created_by, created_at, updated_at)
                            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Readytosale',?,NOW(),NOW())",
                            [$t['stockorder_no'], ($x['psono'] ?? '') !== '' ? $x['psono'] : ($so['psono'] ?: null), $projectid, $so['clientid'], (string) $x['productid'],
                             (string) $x['productname'], (int) $x['tray_id'], (int) $x['plants'], $t['locationid'], $t['location'], (string) $x['polyhouseplantid'],
                             (string) $x['barcode'], $t['bed'], $so['delivery'], 'Ready to sale: Grafted Tray Stages (' . $mid . ')', $user])->close();
                        $rtsId = $krf->insert_id;
                        $created = 1;
                    }
                } elseif ($rts) {
                    gf_exec($krf, "UPDATE krf_readytosale_stocks SET status = ?, updated_at = NOW(),
                            remarks = CONCAT(COALESCE(remarks, ''), IF(COALESCE(remarks, '') = '', '', ' | '), ?) WHERE id = ?",
                        [$a['to'], $a['to'] . ': Grafted Tray Stages (' . $mid . ')', $rtsId])->close();
                }
                gf_exec($krf, "INSERT INTO krf_graft_stage_move_tray (move_id, polyhouseplantid, barcode, role, plants, prev_status, prev_growth_stage, prev_workingstatus,
                        prev_failurecount, rts_id, rts_created, rts_prev_status) VALUES (?,?,?,'moved',?,?,?,?,?,?,?,?)",
                    [$mid, (int) $x['polyhouseplantid'], $x['barcode'], (int) $x['plants'], $x['status'], $x['growth_stage'], $x['workingstatus'],
                     $x['failurecount'] === null ? null : (string) $x['failurecount'], $rtsId, $created, $rtsPrev])->close();
            }
            foreach ($fills as $f) {
                gf_exec($krf, "INSERT INTO krf_graft_stage_move_tray (move_id, polyhouseplantid, barcode, role, plants, prev_status, prev_failurecount, new_failurecount)
                    VALUES (?,?,?,'filled',?,?,?,?)",
                    [$mid, (int) $f['polyhouseplantid'], $f['barcode'], (int) $f['put'], $f['status'], $f['failurecount'] === null ? null : (string) $f['failurecount'], $f['new_fail']])->close();
            }
            $krf->commit();
        } catch (Throwable $e) {
            $krf->rollback();
            throw $e;
        }
        return [$mid, count($ids), $plants, $lost, $t];
    }

    /** Undo one step: exactly its trays back to what they were. Refused when any of them moved on since. */
    function gs_undo(mysqli $krf, int $projectid, int $moveId, string $reason): array
    {
        $krf->begin_transaction();
        try {
            $m = gf_rows($krf, "SELECT * FROM krf_graft_stage_move WHERE id = ? AND projectid = ? FOR UPDATE", [$moveId, $projectid]);
            if (!$m || $m[0]['status'] !== 'Active') {
                throw new RuntimeException('This step was not found or is already undone.');
            }
            $m = $m[0];
            $rows = gf_rows($krf, "SELECT mt.*, d.status cur_status, d.failurecount cur_fail, d.tedit, r.status rts_status, r.tedit rts_tedit
                FROM krf_graft_stage_move_tray mt
                LEFT JOIN krf_polyhouse_plant_details d ON d.polyhouseplantid = mt.polyhouseplantid
                LEFT JOIN krf_readytosale_stocks r ON r.id = mt.rts_id
                WHERE mt.move_id = ? FOR UPDATE", [$moveId]);
            $moved = [];
            foreach ($rows as $r) {
                if ($r['role'] === 'moved') {
                    if ($r['cur_status'] !== $m['to_status'] || ($r['tedit'] !== null && $r['tedit'] !== '')) {
                        $moved[] = $r['barcode'] . ' (' . ($r['cur_status'] ?: 'removed') . ')';
                    } elseif ($r['rts_id'] && ($r['rts_status'] !== $m['to_status'] || ($r['rts_tedit'] !== null && $r['rts_tedit'] !== ''))) {
                        $moved[] = $r['barcode'] . ' (ready-to-sale stock ' . ($r['rts_status'] ?: 'removed') . ')';
                    }
                } elseif ((string) $r['cur_fail'] !== (string) $r['new_failurecount']) {
                    $moved[] = $r['barcode'] . ' (plant count changed since)';
                }
            }
            if ($moved) {
                throw new RuntimeException('Cannot undo: ' . count($moved) . ' trays have moved on since: ' . implode(', ', array_slice($moved, 0, 8))
                    . (count($moved) > 8 ? ' …' : '') . '.');
            }
            $user = gf_user();
            $n = 0;
            foreach ($rows as $r) {
                if ($r['role'] === 'filled') {
                    gf_exec($krf, "UPDATE krf_polyhouse_plant_details SET failurecount = ?, updated_at = NOW(), updated_by = ? WHERE polyhouseplantid = ?",
                        [$r['prev_failurecount'] === null ? null : (int) $r['prev_failurecount'], $user, (int) $r['polyhouseplantid']])->close();
                    continue;
                }
                $note = "[Moved back to '" . $r['prev_status'] . "' | by " . $user . ' on ' . date('d-M-Y h:i A') . ' | Note: Grafted Tray Stages step ' . $moveId
                    . ' undone' . ($reason !== '' ? ' | ' . $reason : '') . ']';
                $st = gf_exec($krf, "UPDATE krf_polyhouse_plant_details SET status = ?, growth_stage = ?, workingstatus = ?, updated_at = NOW(), updated_by = ?,
                        movementremark = IF(movementremark IS NULL OR movementremark = '', ?, CONCAT(movementremark, '\n', ?))
                    WHERE polyhouseplantid = ? AND status = ?",
                    [$r['prev_status'], $r['prev_growth_stage'], $r['prev_workingstatus'], $user, $note, $note, (int) $r['polyhouseplantid'], $m['to_status']]);
                $n += $st->affected_rows;
                $st->close();
                if ($r['rts_id']) {
                    if ((int) $r['rts_created'] === 1) {
                        gf_exec($krf, "DELETE FROM krf_readytosale_stocks WHERE id = ? AND status = 'Readytosale'", [(int) $r['rts_id']])->close();
                    } elseif ($r['rts_prev_status'] !== null && $r['rts_prev_status'] !== $r['rts_status']) {
                        gf_exec($krf, "UPDATE krf_readytosale_stocks SET status = ?, updated_at = NOW(),
                                remarks = CONCAT(COALESCE(remarks, ''), ' | ', ?) WHERE id = ?",
                            [$r['rts_prev_status'], 'Undo: Grafted Tray Stages (' . $moveId . ')', (int) $r['rts_id']])->close();
                    }
                }
            }
            gf_exec($krf, "UPDATE krf_graft_stage_move SET status = 'Undone', undone_trays = ?, undone_by = ?, undone_at = NOW(),
                    remark = CONCAT_WS(' | ', remark, ?) WHERE id = ?", [$n, $user, $reason !== '' ? 'Undo: ' . $reason : null, $moveId])->close();
            $krf->commit();
        } catch (Throwable $e) {
            $krf->rollback();
            throw $e;
        }
        return [$n, $m];
    }

    /** Steps done between two days (History). */
    function gs_list(mysqli $krf, $hrm, int $projectid, string $from, string $to): array
    {
        $rows = gf_rows($krf, "SELECT m.*, s.clientid, cm.client_name
            FROM krf_graft_stage_move m
            LEFT JOIN krf_production_stockorder s ON s.stockorder_no = m.stockorder_no AND (s.tedit IS NULL OR s.tedit = '')
            LEFT JOIN krf_client_master cm ON cm.client_id = s.clientid
            WHERE m.projectid = ? AND m.moved_at >= ? AND m.moved_at < DATE_ADD(?, INTERVAL 1 DAY)
            ORDER BY m.id DESC LIMIT 3000", [$projectid, $from, $to]);
        $names = gf_location_names($hrm, array_column($rows, 'locationid'));
        foreach ($rows as &$r) {
            $r['location'] = $names[$r['locationid']] ?? ($r['locationid'] ?: 'No location');
            foreach (['id', 'trays', 'plants', 'plants_lost', 'undone_trays'] as $k) {
                $r[$k] = (int) $r[$k];
            }
        }
        unset($r);
        return $rows;
    }

    /** Beds now: grafted trays per order + polyhouse + bed with trays / plants per stage and the oldest day in each stage. */
    function gs_beds(mysqli $krf, $hrm, int $projectid): array
    {
        $in = implode(',', array_fill(0, count(gs_stages()), '?'));
        $rows = gf_rows($krf, "SELECT d.stockorder_no, d.polyhouseid, COALESCE(d.bed_no, '') bed, d.status, COUNT(*) trays, SUM(" . gf_plants_sql() . ") plants,
                   MIN(d.move_at) since, MIN(d.barcode) barcode, MAX(COALESCE(pm.polyhousename, d.polyhouseid)) polyhouse,
                   MAX(COALESCE(pm.locationid, d.locationid, '')) locationid, MAX(d.productname) productname
            FROM krf_polyhouse_plant_details d
            LEFT JOIN krf_polyhouse_master pm ON pm.polyhouseid = d.polyhouseid
            WHERE d.projectid = ? AND d.source_type = 'Graft' AND (d.tedit IS NULL OR d.tedit = '') AND d.status IN ($in)
            GROUP BY d.stockorder_no, d.polyhouseid, COALESCE(d.bed_no, ''), d.status
            LIMIT 20000", array_merge([$projectid], gs_stages()));
        $info = [];
        $nos = array_values(array_unique(array_column($rows, 'stockorder_no')));
        foreach (array_chunk($nos, 500) as $part) {
            $q = implode(',', array_fill(0, count($part), '?'));
            foreach (gf_rows($krf, "SELECT s.stockorder_no, s.product_name, s.clientid, cm.client_name FROM krf_production_stockorder s
                    LEFT JOIN krf_client_master cm ON cm.client_id = s.clientid
                    WHERE s.projectid = ? AND s.stockorder_no IN ($q) AND (s.tedit IS NULL OR s.tedit = '')", array_merge([$projectid], $part)) as $s) {
                $info[$s['stockorder_no']] = $s;
            }
        }
        $names = gf_location_names($hrm, array_column($rows, 'locationid'));
        $out = [];
        foreach ($rows as $r) {
            $k = $r['stockorder_no'] . '|' . $r['polyhouseid'] . '|' . $r['bed'];
            if (!isset($out[$k])) {
                $i = $info[$r['stockorder_no']] ?? [];
                $out[$k] = ['stockorder_no' => $r['stockorder_no'], 'product_name' => $i['product_name'] ?? $r['productname'],
                    'clientid' => $i['clientid'] ?? '', 'client_name' => $i['client_name'] ?? '', 'polyhouse' => (string) $r['polyhouse'],
                    'location' => $names[$r['locationid']] ?? ($r['locationid'] ?: 'No location'), 'bed' => $r['bed'], 'barcode' => $r['barcode'], 'stages' => []];
                foreach (gs_stages() as $s) {
                    $out[$k]['stages'][$s] = ['trays' => 0, 'plants' => 0, 'since' => null];
                }
            }
            $out[$k]['stages'][$r['status']] = ['trays' => (int) $r['trays'], 'plants' => (int) $r['plants'], 'since' => $r['since']];
        }
        $out = array_values($out);
        usort($out, function ($a, $b) { return [$a['location'], $a['polyhouse'], $a['bed'], $a['stockorder_no']] <=> [$b['location'], $b['polyhouse'], $b['bed'], $b['stockorder_no']]; });
        return $out;
    }
}
