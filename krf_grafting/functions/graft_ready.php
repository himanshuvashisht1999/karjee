<?php
/**
 * Ready for Grafting (user, 2026-12-12, sql 36).
 * Polyhouse > Mark Ready for Grafting: scan one tray; every 'Polyhouse' tray of that order + root/scion + polyhouse + bed +
 * plants per tray (the same bed key as Grafting Demand Allocation) becomes 'Ready for Grafting'. Undo puts the trays of
 * one mark back to 'Polyhouse' (only while they are not needed by an allocation).
 * Grafting Demand Allocation allocates only Ready for Grafting plants (gf_alloc_beds: ready / free).
 */

if (!function_exists('gr_find_tray')) {

    /** Status of a tray ready for grafting (one place, so a rename is one change). */
    function gr_ready(): string
    {
        return 'Ready for Grafting';
    }

    /**
     * The scanned tray (newest row with this barcode, not edited away) and its bed: trays / plants still 'Polyhouse'
     * (will be marked) and already 'Ready for Grafting'. Fails with a plain message when the tray cannot be marked.
     */
    function gr_find_tray(mysqli $krf, $hrm, int $projectid, string $code): array
    {
        $t = gf_rows($krf, "SELECT d.polyhouseplantid, d.barcode, d.stockorder_no, d.roottype, d.status, d.polyhouseid,
                   COALESCE(d.bed_no, '') bed, CAST(d.qtypertray AS SIGNED) tray_size, COALESCE(d.source_type, 'Seed') source_type,
                   COALESCE(pm.polyhousename, d.polyhouseid) polyhouse, COALESCE(pm.locationid, '') locationid,
                   s.product_name, s.clientid, cm.client_name, p.IsGrafted
            FROM krf_polyhouse_plant_details d
            LEFT JOIN krf_polyhouse_master pm ON pm.polyhouseid = d.polyhouseid
            LEFT JOIN krf_production_stockorder s ON s.stockorder_no = d.stockorder_no
            LEFT JOIN product_master p ON p.productID = s.productid AND p.projectid = s.projectid
            LEFT JOIN krf_client_master cm ON cm.client_id = s.clientid
            WHERE d.projectid = ? AND d.barcode = ? AND (d.tedit IS NULL OR d.tedit = '')
            ORDER BY d.polyhouseplantid DESC LIMIT 1", [$projectid, $code]);
        if (!$t) {
            throw new RuntimeException('Tray ' . $code . ' was not found.');
        }
        $t = $t[0];
        $t['tray_size'] = (int) $t['tray_size'];
        $t['location'] = gf_location_names($hrm, [$t['locationid']])[$t['locationid']] ?? ($t['locationid'] !== '' ? $t['locationid'] : 'No location');
        $where = 'Tray ' . $t['barcode'] . ' (' . $t['stockorder_no'] . ', ' . $t['roottype'] . ', ' . $t['polyhouse'] . ' / ' . ($t['bed'] !== '' ? $t['bed'] : 'no bed') . ')';
        if (($t['IsGrafted'] ?? '') !== 'Grafted') {
            throw new RuntimeException($where . ' is not of a grafted product.');
        }
        if (!in_array($t['roottype'], ['Root', 'Scion'], true) || $t['source_type'] === 'Graft') {
            throw new RuntimeException($where . ' is not a root or scion tray.');
        }
        if (!in_array($t['status'], ['Polyhouse', gr_ready()], true)) {
            throw new RuntimeException($where . ' is not in the polyhouse now (status: ' . ($t['status'] !== '' ? $t['status'] : 'empty') . ').');
        }
        $t['bed_info'] = gr_bed_counts($krf, $projectid, $t);
        return $t;
    }

    /** Trays / plants of the tray's bed per status (Polyhouse / Ready for Grafting), plus allocations not loaded yet. */
    function gr_bed_counts(mysqli $krf, int $projectid, array $t): array
    {
        $pl = gf_plants_sql();
        $out = ['poly_trays' => 0, 'poly_plants' => 0, 'ready_trays' => 0, 'ready_plants' => 0, 'allocated' => 0, 'demands' => ''];
        foreach (gf_rows($krf, "SELECT d.status, COUNT(*) trays, SUM($pl) plants FROM krf_polyhouse_plant_details d
                WHERE d.projectid = ? AND d.stockorder_no = ? AND d.roottype = ? AND d.polyhouseid = ? AND COALESCE(d.bed_no, '') = ?
                  AND CAST(d.qtypertray AS SIGNED) = ? AND (d.tedit IS NULL OR d.tedit = '') AND COALESCE(d.source_type,'Seed') <> 'Graft'
                  AND d.status IN ('Polyhouse', ?)
                GROUP BY d.status", [$projectid, $t['stockorder_no'], $t['roottype'], $t['polyhouseid'], $t['bed'], $t['tray_size'], gr_ready()]) as $r) {
            $k = $r['status'] === 'Polyhouse' ? 'poly' : 'ready';
            $out[$k . '_trays'] = (int) $r['trays'];
            $out[$k . '_plants'] = (int) $r['plants'];
        }
        $a = gf_rows($krf, "SELECT COALESCE(SUM(alloc_qty), 0) q, GROUP_CONCAT(DISTINCT demand_no ORDER BY demand_no SEPARATOR ', ') nos
            FROM krf_graft_demand_allocation WHERE stockorder_no = ? AND roottype = ? AND polyhouseid = ? AND bed_no = ? AND tray_size = ?
              AND status = 'Active' AND loaded_at IS NULL AND ready_only = 1",
            [$t['stockorder_no'], $t['roottype'], $t['polyhouseid'], $t['bed'], $t['tray_size']]);
        $out['allocated'] = (int) ($a[0]['q'] ?? 0);
        $out['demands'] = (string) ($a[0]['nos'] ?? '');
        return $out;
    }

    /** Mark every 'Polyhouse' tray of the scanned tray's bed Ready for Grafting. Returns [mark id, trays, plants]. */
    function gr_mark(mysqli $krf, $hrm, int $projectid, string $code, string $remark): array
    {
        $t = gr_find_tray($krf, $hrm, $projectid, $code);
        $pl = gf_plants_sql();
        $krf->begin_transaction();
        $trays = gf_rows($krf, "SELECT d.polyhouseplantid, d.barcode, $pl plants FROM krf_polyhouse_plant_details d
            WHERE d.projectid = ? AND d.stockorder_no = ? AND d.roottype = ? AND d.polyhouseid = ? AND COALESCE(d.bed_no, '') = ?
              AND CAST(d.qtypertray AS SIGNED) = ? AND (d.tedit IS NULL OR d.tedit = '') AND COALESCE(d.source_type,'Seed') <> 'Graft'
              AND d.status = 'Polyhouse'
            ORDER BY d.polyhouseplantid FOR UPDATE", [$projectid, $t['stockorder_no'], $t['roottype'], $t['polyhouseid'], $t['bed'], $t['tray_size']]);
        if (!$trays) {
            $krf->rollback();
            throw new RuntimeException('All trays of this bed (' . $t['polyhouse'] . ' / ' . ($t['bed'] !== '' ? $t['bed'] : 'no bed') . ', '
                . $t['roottype'] . ', ' . $t['stockorder_no'] . ') are already Ready for Grafting.');
        }
        $user = gf_user();
        $ids = array_map('intval', array_column($trays, 'polyhouseplantid'));
        $plants = array_sum(array_column($trays, 'plants'));
        $note = "[Moved to '" . gr_ready() . "' | " . count($ids) . ' tray(s) by ' . $user . ' on ' . date('d-M-Y h:i A')
            . ' | Note: bed ' . ($t['bed'] !== '' ? $t['bed'] : 'no bed') . ($remark !== '' ? ' | ' . $remark : '') . ']';
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = gf_exec($krf, "UPDATE krf_polyhouse_plant_details SET status = ?, updated_by = ?,
                movementremark = IF(movementremark IS NULL OR movementremark = '', ?, CONCAT(movementremark, '\n', ?))
            WHERE status = 'Polyhouse' AND polyhouseplantid IN ($in)", array_merge([gr_ready(), $user, $note, $note], $ids));
        $n = $st->affected_rows;
        $st->close();
        if ($n !== count($ids)) {
            $krf->rollback();
            throw new RuntimeException('Some trays of this bed changed while marking. Please scan again.');
        }
        $st = gf_exec($krf, "INSERT INTO krf_graft_ready_mark (projectid, stockorder_no, product_name, roottype, polyhouseid, polyhouse_name, locationid,
                bed_no, tray_size, trays, plants, scanned_barcode, remark, status, marked_by)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,'Active',?)",
            [$projectid, $t['stockorder_no'], $t['product_name'], $t['roottype'], $t['polyhouseid'], $t['polyhouse'], $t['locationid'],
             $t['bed'], $t['tray_size'], count($ids), $plants, $t['barcode'], $remark !== '' ? $remark : null, $user]);
        $mid = $krf->insert_id;
        $st->close();
        foreach (array_chunk($trays, 200) as $part) {
            $vals = [];
            $p = [];
            foreach ($part as $x) {
                $vals[] = '(?,?,?,?)';
                array_push($p, $mid, $x['polyhouseplantid'], $x['barcode'], $x['plants']);
            }
            gf_exec($krf, "INSERT INTO krf_graft_ready_mark_tray (mark_id, polyhouseplantid, barcode, plants) VALUES " . implode(',', $vals), $p)->close();
        }
        $krf->commit();
        return [$mid, count($ids), $plants, $t];
    }

    /**
     * Undo one mark: its trays still Ready for Grafting go back to Polyhouse. Refused when the bed would then have fewer
     * ready plants than the allocations (saved after sql 36) still waiting to be loaded from it.
     */
    function gr_undo(mysqli $krf, int $projectid, int $markId, string $reason): array
    {
        $krf->begin_transaction();
        $m = gf_rows($krf, "SELECT * FROM krf_graft_ready_mark WHERE id = ? AND projectid = ? FOR UPDATE", [$markId, $projectid]);
        if (!$m || $m[0]['status'] !== 'Active') {
            $krf->rollback();
            throw new RuntimeException('This mark was not found or is already undone.');
        }
        $m = $m[0];
        $trays = gf_rows($krf, "SELECT d.polyhouseplantid, " . gf_plants_sql() . " plants
            FROM krf_graft_ready_mark_tray mt
            JOIN krf_polyhouse_plant_details d ON d.polyhouseplantid = mt.polyhouseplantid
            WHERE mt.mark_id = ? AND d.status = ? FOR UPDATE", [$markId, gr_ready()]);
        $t = ['stockorder_no' => $m['stockorder_no'], 'roottype' => $m['roottype'], 'polyhouseid' => $m['polyhouseid'], 'bed' => $m['bed_no'], 'tray_size' => (int) $m['tray_size']];
        $b = gr_bed_counts($krf, $projectid, $t);
        $back = array_sum(array_column($trays, 'plants'));
        if ($trays && $b['allocated'] > 0 && $b['ready_plants'] - $back < $b['allocated']) {
            $krf->rollback();
            throw new RuntimeException('Cannot undo: ' . number_format($b['allocated']) . ' plants of this bed are allocated to ' . $b['demands']
                . ' and not loaded yet. Change that allocation first in Grafting Demand Allocation.');
        }
        $user = gf_user();
        if ($trays) {
            $ids = array_map('intval', array_column($trays, 'polyhouseplantid'));
            $note = "[Moved back to 'Polyhouse' | " . count($ids) . ' tray(s) by ' . $user . ' on ' . date('d-M-Y h:i A') . ' | Note: Ready for Grafting undone'
                . ($reason !== '' ? ' | ' . $reason : '') . ']';
            $in = implode(',', array_fill(0, count($ids), '?'));
            gf_exec($krf, "UPDATE krf_polyhouse_plant_details SET status = 'Polyhouse', updated_by = ?,
                    movementremark = IF(movementremark IS NULL OR movementremark = '', ?, CONCAT(movementremark, '\n', ?))
                WHERE status = ? AND polyhouseplantid IN ($in)", array_merge([$user, $note, $note, gr_ready()], $ids))->close();
        }
        gf_exec($krf, "UPDATE krf_graft_ready_mark SET status = 'Undone', undone_trays = ?, undone_by = ?, undone_at = NOW(),
                remark = CONCAT_WS(' | ', remark, ?) WHERE id = ?", [count($trays), $user, $reason !== '' ? 'Undo: ' . $reason : null, $markId])->close();
        $krf->commit();
        return [count($trays), $back, $m];
    }

    /** Marks made between two days (search on the page). Trays still ready = trays of the mark still Ready for Grafting now. */
    function gr_list(mysqli $krf, $hrm, int $projectid, string $from, string $to): array
    {
        $rows = gf_rows($krf, "SELECT m.*, s.clientid, cm.client_name,
                   (SELECT COUNT(*) FROM krf_graft_ready_mark_tray mt JOIN krf_polyhouse_plant_details d ON d.polyhouseplantid = mt.polyhouseplantid
                    WHERE mt.mark_id = m.id AND d.status = ?) still_ready
            FROM krf_graft_ready_mark m
            LEFT JOIN krf_production_stockorder s ON s.stockorder_no = m.stockorder_no
            LEFT JOIN krf_client_master cm ON cm.client_id = s.clientid
            WHERE m.projectid = ? AND m.marked_at >= ? AND m.marked_at < DATE_ADD(?, INTERVAL 1 DAY)
            ORDER BY m.id DESC LIMIT 3000", [gr_ready(), $projectid, $from, $to]);
        $names = gf_location_names($hrm, array_column($rows, 'locationid'));
        foreach ($rows as &$r) {
            $r['location'] = $names[$r['locationid']] ?? ($r['locationid'] ?: 'No location');
            foreach (['id', 'tray_size', 'trays', 'plants', 'undone_trays', 'still_ready'] as $k) {
                $r[$k] = (int) $r[$k];
            }
        }
        unset($r);
        return $rows;
    }
}
