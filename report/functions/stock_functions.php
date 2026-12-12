<?php
/**
 * Report module - shared stock calculation (open stock per batch).
 * Used by report/product_wise_tracking and report/open_stock.
 *
 * Open stock of a production batch (stockorder_no) = plants still alive in that batch
 * minus what farmers are still waiting for from it.
 *
 * NON-GRAFTED
 *   Live plants   = trays in sowing + trays in germination (x germination % if checked)
 *                   + polyhouse trays (plants per tray - dead in tray)
 *                   (a batch not sown yet counts its planned sowing qty, order + 30%)
 *   Example: farmer orders 100, we sow 130 -> open 30; 20 die -> live 110, open 10.
 *
 * GRAFTED (one grafted plant = one root + one scion)
 *   Order 10,000 -> sowing plan Root 13,000 + Scion 13,000 (26,000 seeds).
 *   Before grafting: possible plants = the smaller of live roots and live scions (pairs).
 *   After grafting:  live trays with source_type 'Graft'.
 *   Root/scion trays in "Move for Grafting" are used up (the Graft trays replace them).
 *   A side (root or scion) not sown yet counts its planned sowing qty.
 *
 *   Farmer need   = open allocations on the batch (krf_productionorder_consumed):
 *                   ordered qty (+ shifting extra) - already dispatched
 *   Open stock    = Live - Farmer need   (never below 0)
 *   Available per stage: farmer orders are covered first from the most grown plants.
 */

if (!function_exists('os_compute_batches')) {

    /** "To sow" counts a production order only when its sowing is due within this many days. */
    if (!defined('OS_TOSOW_DAYS')) define('OS_TOSOW_DAYS', 30);
    /** ...and not when its sowing date passed more than this many days ago without any sowing. */
    if (!defined('OS_TOSOW_OVERDUE_DAYS')) define('OS_TOSOW_OVERDUE_DAYS', 15);

    /** Polyhouse tray statuses that still hold living plants. */
    function os_live_statuses(): array
    {
        return ['Polyhouse', 'Ready for Grafting', 'Hardening', 'Clip Stick Removal', 'Healing', 'Grafted', 'Readytosale', 'Allocated', 'Loaded'];
    }

    /** Polyhouse tray statuses that are ready to sell (subset of live). */
    function os_ready_statuses(): array
    {
        return ['Readytosale', 'Allocated', 'Loaded'];
    }

    function os_in_list(array $items): string
    {
        return "'" . implode("','", $items) . "'";
    }

    /** "not archived" condition for the tedit pattern used across the app. */
    function os_live_row(string $alias): string
    {
        return "({$alias}.tedit IS NULL OR {$alias}.tedit = '')";
    }

    /**
     * SQL: tray p still holds living plants (incl. open-sale trays not sold, graft trays being grafted).
     * Open sale trays: 'Move for Opensale', or 'OpenSale' once received at the centre (Open Sale Demand, 2026-12-07).
     */
    function os_live_tray_sql(): string
    {
        $live = os_in_list(os_live_statuses());
        return "(p.status IN ({$live})
                 OR (p.status IN ('Move for Opensale', 'OpenSale') AND os.polyhouseplantid IS NULL)
                 OR (IFNULL(p.status,'') = '' AND p.workingstatus = 'Grafting' AND p.source_type = 'Graft'))";
    }

    /** SQL join: open-sale trays already sold. */
    function os_sold_join(): string
    {
        return "LEFT JOIN (SELECT DISTINCT polyhouseplantid FROM krf_opensale_stocks
                           WHERE status = 'Sold' AND " . os_live_row('krf_opensale_stocks') . ") os
                       ON os.polyhouseplantid = p.polyhouseplantid";
    }

    /**
     * Remaining quantity a farmer still waits for on one allocation row.
     * Cancelled / dispatched rows wait for nothing.
     */
    function os_promise_remaining(array $r): int
    {
        $status = strtolower(trim((string)$r['status']));
        if (in_array($status, ['cancelled', 'dispatched', 'fulldispatch'], true)) {
            return 0;
        }
        $alloc = (int)$r['allocate_healthyplant'];
        if (in_array($status, ['pending', 'readytoallocate'], true) || $alloc <= 0) {
            $qty = (int)round((float)$r['consumed_qty']);
        } else {
            $qty = $alloc + (int)$r['extraqtyforshifting'];
        }
        return max(0, $qty - (int)$r['dispatchedqty']);
    }

    /**
     * Products: [ProductID => [name, sku, crop, variety, grafted]].
     * Crop = seed sub-category, variety = seed variety. Grafted products use the scion seed
     * (the root is a rootstock). If the seed is missing, both are read from the product name
     * ("Grafted-Tomato, SAAHO (SARTHI)" -> Tomato / SAAHO).
     */
    function os_products(mysqli $krf): array
    {
        $out = [];
        $res = $krf->query("SELECT p.ProductID, p.ProductName, p.sku, p.IsGrafted,
                                   IFNULL(sc.SubCategoryName, '') AS crop, IFNULL(s.VarietyofSeed, '') AS variety
                            FROM product_master p
                            LEFT JOIN seed_master s
                                   ON s.SeedID = IF(p.IsGrafted = 'Grafted', p.ScionSeedId, p.SeedId)
                            LEFT JOIN plant_subcategory_master sc ON sc.SubCategoryID = s.SubCategoryID
                            WHERE p.IsGrafted IN ('NonGrafted','Grafted') AND " . os_live_row('p'));
        $nice = function ($v) { return ucwords(strtolower(trim(preg_replace('/\s+/', ' ', (string)$v)))); };
        while ($res && $r = $res->fetch_assoc()) {
            $crop = $nice($r['crop']);
            $variety = trim((string)$r['variety']);
            if ($crop === '' || $variety === '') {
                $name = preg_replace('/^(Non-?Grafted|Grafted)\s*-\s*/i', '', (string)$r['ProductName']);
                if (preg_match('/^([^,]+),\s*([^(]+)/', $name, $m)) {
                    if ($crop === '') $crop = $nice($m[1]);
                    if ($variety === '') $variety = trim($m[2]);
                }
            }
            $out[(string)$r['ProductID']] = [
                'name' => $r['ProductName'], 'sku' => (string)$r['sku'],
                'crop' => $crop !== '' ? $crop : 'Other',
                'variety' => $variety !== '' ? strtoupper($variety) : $r['ProductName'],
                'grafted' => $r['IsGrafted'] === 'Grafted',
            ];
        }
        return $out;
    }

    /** Client names by client_id. */
    function os_client_names(mysqli $krf, array $ids): array
    {
        $ids = array_values(array_filter(array_unique($ids), fn($v) => $v !== '' && $v !== null));
        if (!$ids) return [];
        $safe = array_map(fn($v) => "'" . $krf->real_escape_string($v) . "'", $ids);
        $out = [];
        $res = $krf->query("SELECT client_id, client_name FROM krf_client_master WHERE client_id IN (" . implode(',', $safe) . ")");
        while ($res && $r = $res->fetch_assoc()) {
            $out[$r['client_id']] = $r['client_name'];
        }
        return $out;
    }

    /** Latest germination % per batch (key "batch|Root", "batch|Scion" and "batch"). */
    function os_germination_pct(mysqli $krf, int $projectid): array
    {
        $out = [];
        $res = $krf->query("SELECT stockorder_no, IFNULL(roottype,'') AS roottype, germination_pct FROM krf_germination_session
                            WHERE projectid = {$projectid} AND germination_pct IS NOT NULL
                            ORDER BY check_date, session_id");
        while ($res && $r = $res->fetch_assoc()) {   // later checks overwrite earlier ones
            $out[$r['stockorder_no']] = (float)$r['germination_pct'];
            if ($r['roottype'] !== '') $out[$r['stockorder_no'] . '|' . $r['roottype']] = (float)$r['germination_pct'];
        }
        return $out;
    }

    /** Side of a tray: 'all' for non-grafted, 'Root' / 'Scion' seedlings or 'graft' for grafted. */
    function os_side(bool $grafted, ?string $roottype, bool $isGraftTray = false): string
    {
        if (!$grafted) return 'all';
        if ($isGraftTray) return 'graft';
        return strcasecmp((string)$roottype, 'Scion') === 0 ? 'Scion' : 'Root';
    }

    /**
     * Every batch with live plants, a farmer still waiting, or a sowing still to do.
     * $onlyBatch limits it to one stockorder_no.
     * $sowRange decides which not-yet-sown orders count as "To sow":
     *   null                          = default window (sowing date from 15 days ago to 30 days ahead)
     *   ['from' => d, 'to' => d]      = only orders whose planned sowing date is in that range (Y-m-d)
     *   false                         = none (only plants already sown)
     * The other side of a grafted batch that is already half sown always counts.
     */
    function os_compute_batches(mysqli $krf, int $projectid, string $onlyBatch = '', $sowRange = null): array
    {
        $products = os_products($krf);
        if (!$products) return [];
        $prodIn = os_in_list(array_map([$krf, 'real_escape_string'], array_keys($products)));
        $pid = (int)$projectid;
        $one = $onlyBatch !== '' ? $krf->real_escape_string($onlyBatch) : '';
        $isGrafted = function ($productid) use ($products) { return !empty($products[(string)$productid]['grafted']); };

        $b = [];      // stockorder_no => batch info
        $sides = [];  // stockorder_no => side => counts
        $blank = function (string $so) {
            return [
                'batch' => $so, 'psono' => '', 'clientid' => '', 'productid' => '', 'order_qty' => 0,
                'prod_status' => '', 'created' => '', 'delivery' => '', 'sown_on' => '',
                'lost' => 0, 'dispatched' => 0, 'need' => 0, 'farmers' => 0, 'germ_pct' => null, 'confirmed' => false,
            ];
        };
        $side = function (string $so, string $s) use (&$sides) {
            if (!isset($sides[$so][$s])) {
                $sides[$so][$s] = ['sowing' => 0, 'germ' => 0, 'growing' => 0, 'ready' => 0, 'rows' => 0, 'plan' => 0, 'lost' => 0, 'disp' => 0];
            }
        };
        $touch = function (string $so, $productid) use (&$b, $blank) {
            if (!isset($b[$so])) { $b[$so] = $blank($so); $b[$so]['productid'] = (string)$productid; }
        };
        $setSown = function (string $so, $date) use (&$b) {
            if (!empty($date)) {
                $d = substr($date, 0, 10);
                if ($b[$so]['sown_on'] === '' || $d < $b[$so]['sown_on']) $b[$so]['sown_on'] = $d;
            }
        };

        // 1. Production orders + sowing plan per side
        $w = $one !== '' ? " AND ps.stockorder_no = '{$one}'" : '';
        $res = $krf->query("SELECT ps.stockorder_no, ps.psono, ps.clientid, ps.productid, ps.quantity, ps.status,
                                   DATE(ps.created_at) AS created, ps.expected_delivery_date, ps.sowingdate, ps.scionsowingdate
                            FROM krf_production_stockorder ps
                            WHERE " . os_live_row('ps') . " AND ps.projectid = {$pid} AND ps.productid IN ({$prodIn})
                              AND ps.stockorder_no IS NOT NULL AND ps.stockorder_no <> '' {$w}");
        while ($res && $r = $res->fetch_assoc()) {
            $so = $r['stockorder_no'];
            $row = $blank($so);
            $row['psono'] = (string)$r['psono'];
            $row['clientid'] = (string)$r['clientid'];
            $row['productid'] = (string)$r['productid'];
            $row['order_qty'] = (int)$r['quantity'];
            $row['prod_status'] = (string)$r['status'];
            $row['created'] = (string)$r['created'];
            $row['delivery'] = (string)$r['expected_delivery_date'];
            $row['confirmed'] = $r['status'] === 'Confirmed';
            $b[$so] = $row;
            $default = (int)round((int)$r['quantity'] * 1.3);
            if ($isGrafted($r['productid'])) {
                $side($so, 'Root'); $side($so, 'Scion');
                $sides[$so]['Root']['plan'] = $default;
                $sides[$so]['Scion']['plan'] = $default;
                $sides[$so]['Root']['plan_date'] = (string)$r['sowingdate'];
                $sides[$so]['Scion']['plan_date'] = (string)($r['scionsowingdate'] ?: $r['sowingdate']);
            } else {
                $side($so, 'all');
                $sides[$so]['all']['plan'] = $default;
                $sides[$so]['all']['plan_date'] = (string)$r['sowingdate'];
            }
        }
        $w = $one !== '' ? " AND stockorder_no = '{$one}'" : '';
        $res = $krf->query("SELECT stockorder_no, IFNULL(roottype,'') AS roottype, MAX(sowingqty) AS qty, MIN(sowing_date) AS d
                            FROM krf_polyhouse_sowingschedule
                            WHERE " . os_live_row('krf_polyhouse_sowingschedule') . " {$w}
                            GROUP BY stockorder_no, roottype");
        while ($res && $r = $res->fetch_assoc()) {
            $so = $r['stockorder_no'];
            if (!isset($b[$so]) || (int)$r['qty'] <= 0) continue;
            $s = os_side($isGrafted($b[$so]['productid']), $r['roottype']);
            $side($so, $s);
            $sides[$so][$s]['plan'] = (int)$r['qty'];
            if (!empty($r['d'])) $sides[$so][$s]['plan_date'] = substr($r['d'], 0, 10);
        }

        // 2. Sowing / germination trays (before the polyhouse)
        $germPct = os_germination_pct($krf, $pid);
        $w = $one !== '' ? " AND s.stockorder_no = '{$one}'" : '';
        $res = $krf->query("SELECT s.stockorder_no, IFNULL(s.roottype,'') AS roottype, MAX(s.productid) AS productid,
                  SUM(CASE WHEN s.status NOT IN ('UnConfirmSowing','') THEN 1 ELSE 0 END) AS rows_sown,
                  SUM(CASE WHEN s.status = 'Sowing' AND s.workingstatus = 'SowingInProcess' THEN s.traycavity ELSE 0 END) AS sowing,
                  SUM(CASE WHEN (s.status = 'Sowing' AND IFNULL(s.workingstatus,'') <> 'SowingInProcess')
                             OR s.status IN ('Tray Received At Germination','Tray Allocated To Polyhouse')
                           THEN s.traycavity ELSE 0 END) AS germ,
                  SUM(CASE WHEN s.status IN ('Removed','Dead') THEN s.traycavity ELSE 0 END) AS lost,
                  MIN(CASE WHEN s.status NOT IN ('UnConfirmSowing','') THEN s.sowing_date END) AS sown_on
                FROM krf_polyhouse_sowingplant_details s
                WHERE " . os_live_row('s') . " AND s.projectid = '{$pid}' AND s.productid IN ({$prodIn})
                  AND s.stockorder_no IS NOT NULL AND s.stockorder_no <> '' {$w}
                GROUP BY s.stockorder_no, s.roottype");
        while ($res && $r = $res->fetch_assoc()) {
            $so = $r['stockorder_no'];
            $touch($so, $r['productid']);
            $s = os_side($isGrafted($b[$so]['productid']), $r['roottype']);
            $side($so, $s);
            $sides[$so][$s]['rows'] += (int)$r['rows_sown'];
            $sides[$so][$s]['sowing'] += (int)$r['sowing'];
            $sides[$so][$s]['lost'] += (int)$r['lost'];
            $germ = (int)$r['germ'];
            $pct = $germPct[$so . '|' . $r['roottype']] ?? ($germPct[$so] ?? null);
            if ($germ > 0 && $pct !== null) {
                $alive = (int)round($germ * $pct / 100);
                $b[$so]['germ_pct'] = $pct;
                $sides[$so][$s]['lost'] += $germ - $alive;
                $germ = $alive;
            }
            $sides[$so][$s]['germ'] += $germ;
            $setSown($so, $r['sown_on']);
        }

        // 3. Polyhouse trays (seedlings, grafted trays, non-grafted plants)
        $ready = os_in_list(os_ready_statuses());
        $net = "GREATEST(CAST(IFNULL(NULLIF(p.qtypertray,''),0) AS SIGNED) - IFNULL(p.failurecount,0), 0)";
        $liveSql = os_live_tray_sql();
        $w = $one !== '' ? " AND p.stockorder_no = '{$one}'" : '';
        $res = $krf->query("SELECT p.stockorder_no, IFNULL(p.roottype,'') AS roottype,
                  (p.source_type = 'Graft') AS graft, MAX(p.productid) AS productid, COUNT(*) AS rows_all,
                  SUM(CASE WHEN {$liveSql} AND p.status NOT IN ({$ready}) THEN {$net} ELSE 0 END) AS growing,
                  SUM(CASE WHEN p.status IN ({$ready}) THEN {$net} ELSE 0 END) AS ready,
                  SUM(CASE WHEN p.status IN ('Tray Dead','Removed','Remove After Over Age')
                           THEN CAST(IFNULL(NULLIF(p.qtypertray,''),0) AS SIGNED)
                           ELSE IFNULL(p.failurecount,0) END) AS lost,
                  SUM(CASE WHEN p.status IN ('Final Dispatch','Internal Dispatch')
                           THEN IFNULL(NULLIF(CAST(IFNULL(NULLIF(p.dispatchqty,''),0) AS SIGNED),0), {$net})
                           WHEN p.status IN ('Move for Opensale', 'OpenSale') AND os.polyhouseplantid IS NOT NULL THEN {$net}
                           ELSE 0 END) AS dispatched,
                  MIN(p.sowing_date) AS sown_on
                FROM krf_polyhouse_plant_details p
                " . os_sold_join() . "
                WHERE " . os_live_row('p') . " AND p.projectid = '{$pid}' AND p.productid IN ({$prodIn})
                  AND p.stockorder_no IS NOT NULL AND p.stockorder_no <> '' {$w}
                GROUP BY p.stockorder_no, p.roottype, (p.source_type = 'Graft')");
        while ($res && $r = $res->fetch_assoc()) {
            $so = $r['stockorder_no'];
            $touch($so, $r['productid']);
            $s = os_side($isGrafted($b[$so]['productid']), $r['roottype'], (int)$r['graft'] === 1);
            $side($so, $s);
            $sides[$so][$s]['rows'] += (int)$r['rows_all'];
            $sides[$so][$s]['growing'] += (int)$r['growing'];
            $sides[$so][$s]['ready'] += (int)$r['ready'];
            $sides[$so][$s]['lost'] += (int)$r['lost'];
            $sides[$so][$s]['disp'] += (int)$r['dispatched'];
            $setSown($so, $r['sown_on']);
        }

        // 4. Farmers still waiting (open allocations)
        $w = $one !== '' ? " AND COALESCE(NULLIF(c.allocated_stockorderno,''), c.stockorderno) = '{$one}'" : '';
        $res = $krf->query("SELECT COALESCE(NULLIF(c.allocated_stockorderno,''), c.stockorderno) AS batch, c.status,
                       c.consumed_qty, c.allocate_healthyplant, c.extraqtyforshifting, c.dispatchedqty
                FROM krf_productionorder_consumed c
                WHERE " . os_live_row('c') . " AND c.projectid = {$pid}
                  AND c.status NOT IN ('Cancelled','dispatched','FullDispatch') {$w}");
        while ($res && $r = $res->fetch_assoc()) {
            $so = (string)$r['batch'];
            if (!isset($b[$so])) continue;
            $rem = os_promise_remaining($r);
            if ($rem > 0) { $b[$so]['need'] += $rem; $b[$so]['farmers']++; }
        }

        // 5. Finish each batch
        $clients = os_client_names($krf, array_column($b, 'clientid'));
        $out = [];
        foreach ($b as $so => $row) {
            $prod = $products[$row['productid']] ?? null;
            if (!$prod) continue;
            $sd = $sides[$so] ?? [];
            // A side not sown yet counts its planned qty: only on a confirmed production order whose
            // sowing is due within the next OS_TOSOW_DAYS days (season plans months ahead are left out)
            $limit = date('Y-m-d', strtotime('+' . OS_TOSOW_DAYS . ' days'));
            $row['sow_plan'] = '';
            // Once one side of a grafted batch is sown, the other side counts whatever its date
            // (scion is often sown weeks after root)
            $started = false;
            foreach ($sd as $x) { if ($x['rows'] > 0) $started = true; }
            $stale = date('Y-m-d', strtotime('-' . OS_TOSOW_OVERDUE_DAYS . ' days'));
            if (is_array($sowRange)) { $stale = $sowRange['from']; $limit = $sowRange['to']; }
            $planned = function (string $s) use ($sd, &$row, $limit, $started, $stale, $sowRange) {
                if (!isset($sd[$s]) || !$row['confirmed'] || $sd[$s]['rows'] > 0) return 0;
                if (!empty($sd['graft']['rows'])) return 0;   // grafting already started: no more sowing to count
                $d = substr((string)($sd[$s]['plan_date'] ?? ''), 0, 10);
                $hasDate = $d !== '' && $d !== '0000-00-00';
                if ($hasDate && ($row['sow_plan'] === '' || $d < $row['sow_plan'])) $row['sow_plan'] = $d;
                if ($started) return (int)$sd[$s]['plan'];
                if ($sowRange === false) return 0;               // only plants already sown
                if (!$hasDate) return is_array($sowRange) ? 0 : (int)$sd[$s]['plan'];
                if ($d > $limit) return 0;                       // sowing too far ahead
                if ($d < $stale) return 0;                       // sowing date long past and still not sown
                return (int)$sd[$s]['plan'];
            };

            if ($prod['grafted']) {
                $stageOf = function (string $s) use ($sd, $planned) {
                    $x = $sd[$s] ?? ['sowing' => 0, 'germ' => 0, 'growing' => 0, 'ready' => 0];
                    return ['seedl' => $x['growing'] + $x['ready'], 'germ' => $x['germ'], 'sowing' => $x['sowing'], 'planned' => $planned($s)];
                };
                $R = $stageOf('Root');
                $S = $stageOf('Scion');
                // Pairs: walk from the most grown stage down; a pair sits at the stage of its less grown half
                $pairs = []; $cumR = 0; $cumS = 0; $done = 0;
                foreach (['seedl', 'germ', 'sowing', 'planned'] as $st) {
                    $cumR += $R[$st]; $cumS += $S[$st];
                    $pairs[$st] = max(0, min($cumR, $cumS) - $done);
                    $done += $pairs[$st];
                }
                $g = $sd['graft'] ?? ['growing' => 0, 'ready' => 0];
                $row['planned'] = $pairs['planned'];
                $row['sowing'] = $pairs['sowing'];
                $row['germ'] = $pairs['germ'];
                $row['growing'] = $pairs['seedl'];
                $row['ready'] = 0;
                $row['graft'] = $g['growing'] + $g['ready'];
                $row['roots'] = array_sum($R);
                $row['scions'] = array_sum($S);
                // In grafted plants (pairs): graft-tray losses + seedling losses counted as pairs (root + scion / 2)
                $lostSeed = (int)($sd['Root']['lost'] ?? 0) + (int)($sd['Scion']['lost'] ?? 0);
                $dispSeed = (int)($sd['Root']['disp'] ?? 0) + (int)($sd['Scion']['disp'] ?? 0);
                $row['lost'] = (int)($sd['graft']['lost'] ?? 0) + (int)round($lostSeed / 2);
                $row['dispatched'] = (int)($sd['graft']['disp'] ?? 0) + (int)round($dispSeed / 2);
            } else {
                $a = $sd['all'] ?? ['sowing' => 0, 'germ' => 0, 'growing' => 0, 'ready' => 0];
                $row['planned'] = $planned('all');
                $row['sowing'] = $a['sowing'];
                $row['germ'] = $a['germ'];
                $row['growing'] = $a['growing'];
                $row['ready'] = $a['ready'];
                $row['graft'] = 0;
                $row['lost'] = (int)($sd['all']['lost'] ?? 0);
                $row['dispatched'] = (int)($sd['all']['disp'] ?? 0);
            }
            $row['live'] = $row['planned'] + $row['sowing'] + $row['germ'] + $row['growing'] + $row['ready'] + $row['graft'];
            if ($row['live'] <= 0 && $row['need'] <= 0) continue;   // finished batch
            // Cancelled / removed production order with no plants: old promises on it are dead, skip it
            if ($row['live'] <= 0 && in_array(strtolower($row['prod_status']), ['cancelled', 'removed', 'remove', 'delete'], true)) continue;

            $row['open'] = max(0, $row['live'] - $row['need']);
            $row['short'] = max(0, $row['need'] - $row['live']);
            // Available (open) per stage: farmer orders are covered first from the most grown plants
            $left = $row['need'];
            foreach (['graft', 'ready', 'growing', 'germ', 'sowing', 'planned'] as $st) {
                $take = min($left, $row[$st]);
                $row['av_' . $st] = $row[$st] - $take;
                $left -= $take;
            }
            $isFarmer = stripos($row['psono'], 'KF-PS') === 0 && $row['clientid'] !== 'C00001';
            $row['kind'] = $isFarmer ? 'Farmer' : 'Self';
            $row['client'] = $isFarmer ? ($clients[$row['clientid']] ?? $row['clientid']) : 'Karjee (own)';
            $row['product'] = $prod['name'];
            $row['sku'] = $prod['sku'];
            $row['crop'] = $prod['crop'];
            $row['variety'] = $prod['variety'];
            $row['type'] = $prod['grafted'] ? 'Grafted' : 'Non-grafted';
            $row['stage'] = $row['graft'] > 0 ? 'Grafted'
                : ($row['ready'] > 0 ? 'Ready to sell'
                : ($row['growing'] > 0 ? 'Polyhouse'
                : ($row['germ'] > 0 ? 'Germination'
                : ($row['sowing'] > 0 ? 'Sowing'
                : ($row['planned'] > 0 ? 'To sow' : 'No plants left')))));
            $row['age'] = $row['sown_on'] !== '' ? (int)((time() - strtotime($row['sown_on'])) / 86400) : null;
            unset($row['confirmed']);
            $out[] = $row;
        }
        return $out;
    }

    /**
     * Per batch and farm location: ['live' | 'lost' | 'disp' => [stockorder_no => [location name => plants]]].
     * Raw tray counts (sowing / germination trays by cavity, polyhouse trays by plants per tray),
     * used only as weights to share a batch's live / dead / dispatched numbers out over its locations.
     */
    function os_batch_location_plants(mysqli $krf, ?mysqli $hrm, int $projectid): array
    {
        $pid = (int)$projectid;
        $names = [];
        if ($hrm instanceof mysqli) {
            $res = $hrm->query("SELECT LocationId, LocationName FROM hrm_AttendanceLocationMaster");
            while ($res && $r = $res->fetch_assoc()) $names[$r['LocationId']] = $r['LocationName'];
        }
        $name = function ($id) use ($names) {
            $id = (string)$id;
            if ($id === '') return 'Location not set';
            return $names[$id] ?? $id;
        };
        $out = ['live' => [], 'lost' => [], 'disp' => []];
        $add = function ($kind, $so, $loc, $n) use (&$out, $name) {
            $n = (int)$n;
            if ($n <= 0) return;
            $l = $name($loc);
            $out[$kind][$so][$l] = ($out[$kind][$so][$l] ?? 0) + $n;
        };

        $res = $krf->query("SELECT s.stockorder_no, IFNULL(NULLIF(s.locationid,''), IFNULL(s.sowinglocationid,'')) AS loc,
                  SUM(CASE WHEN s.status IN ('Sowing','Tray Received At Germination','Tray Allocated To Polyhouse') THEN s.traycavity ELSE 0 END) AS live,
                  SUM(CASE WHEN s.status IN ('Removed','Dead') THEN s.traycavity ELSE 0 END) AS lost
                FROM krf_polyhouse_sowingplant_details s
                WHERE " . os_live_row('s') . " AND s.projectid = '{$pid}'
                GROUP BY s.stockorder_no, loc");
        while ($res && $r = $res->fetch_assoc()) {
            $add('live', $r['stockorder_no'], $r['loc'], $r['live']);
            $add('lost', $r['stockorder_no'], $r['loc'], $r['lost']);
        }

        $net = "GREATEST(CAST(IFNULL(NULLIF(p.qtypertray,''),0) AS SIGNED) - IFNULL(p.failurecount,0), 0)";
        $res = $krf->query("SELECT p.stockorder_no, IFNULL(p.locationid,'') AS loc,
                  SUM(CASE WHEN " . os_live_tray_sql() . " THEN {$net} ELSE 0 END) AS live,
                  SUM(CASE WHEN p.status IN ('Tray Dead','Removed','Remove After Over Age')
                           THEN CAST(IFNULL(NULLIF(p.qtypertray,''),0) AS SIGNED)
                           ELSE IFNULL(p.failurecount,0) END) AS lost,
                  SUM(CASE WHEN p.status IN ('Final Dispatch','Internal Dispatch')
                           OR (p.status IN ('Move for Opensale', 'OpenSale') AND os.polyhouseplantid IS NOT NULL) THEN {$net} ELSE 0 END) AS disp
                FROM krf_polyhouse_plant_details p
                " . os_sold_join() . "
                WHERE " . os_live_row('p') . " AND p.projectid = '{$pid}'
                GROUP BY p.stockorder_no, loc");
        while ($res && $r = $res->fetch_assoc()) {
            $add('live', $r['stockorder_no'], $r['loc'], $r['live']);
            $add('lost', $r['stockorder_no'], $r['loc'], $r['lost']);
            $add('disp', $r['stockorder_no'], $r['loc'], $r['disp']);
        }
        return $out;
    }

    /**
     * Share $total out over the weights in $weights (same keys), whole numbers that add up to $total.
     */
    function os_share(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        $out = array_fill_keys(array_keys($weights), 0);
        if ($total <= 0 || $sum <= 0) return $out;
        $given = 0; $big = null;
        foreach ($weights as $k => $w) {
            $out[$k] = (int)floor($total * $w / $sum);
            $given += $out[$k];
            if ($big === null || $w > $weights[$big]) $big = $k;
        }
        $out[$big] += $total - $given;   // rounding remainder to the biggest location
        return $out;
    }

    /** Farmers waiting on one batch, row by row. */
    function os_batch_promises(mysqli $krf, int $projectid, string $batch): array
    {
        $so = $krf->real_escape_string($batch);
        $pid = (int)$projectid;
        $sql = "SELECT c.psono, c.sono, c.status, c.consumed_qty, c.allocate_healthyplant, c.extraqtyforshifting,
                       c.dispatchedqty, DATE(c.created_at) AS created,
                       COALESCE(pso.clientname, so.clientname, '') AS client
                FROM krf_productionorder_consumed c
                LEFT JOIN krf_provisional_sales_order pso ON pso.psono = c.psono AND " . os_live_row('pso') . "
                LEFT JOIN krf_sales_order so ON so.sono = c.sono AND c.sono <> '' AND " . os_live_row('so') . "
                WHERE " . os_live_row('c') . " AND c.projectid = {$pid}
                  AND c.status NOT IN ('Cancelled','dispatched','FullDispatch')
                  AND COALESCE(NULLIF(c.allocated_stockorderno,''), c.stockorderno) = '{$so}'
                ORDER BY c.created_at";
        $out = [];
        $res = $krf->query($sql);
        while ($res && $r = $res->fetch_assoc()) {
            $rem = os_promise_remaining($r);
            if ($rem <= 0) continue;
            $out[] = [
                'psono' => (string)$r['psono'], 'sono' => (string)$r['sono'], 'client' => (string)$r['client'],
                'status' => (string)$r['status'], 'created' => (string)$r['created'],
                'ordered' => (int)round((float)$r['consumed_qty']), 'extra' => (int)$r['extraqtyforshifting'],
                'dispatched' => (int)$r['dispatchedqty'], 'waiting' => $rem,
            ];
        }
        return $out;
    }

    /** Where the live plants of one batch are: bed-wise polyhouse trays + sowing/germination trays. */
    function os_batch_beds(mysqli $krf, ?mysqli $hrm, int $projectid, string $batch): array
    {
        $so = $krf->real_escape_string($batch);
        $pid = (int)$projectid;
        $ready = os_in_list(os_ready_statuses());
        $net = "GREATEST(CAST(IFNULL(NULLIF(p.qtypertray,''),0) AS SIGNED) - IFNULL(p.failurecount,0), 0)";
        $stage = "CASE WHEN p.source_type = 'Graft' THEN 'Grafted'
                       WHEN p.roottype = 'Root' THEN 'Root seedlings'
                       WHEN p.roottype = 'Scion' THEN 'Scion seedlings'
                       ELSE 'Polyhouse' END";

        $rows = [];
        $sql = "SELECT {$stage} AS stage, p.locationid, p.polyhouseid, IFNULL(ph.polyhousename, '') AS polyhouse, IFNULL(p.bed_no,'') AS bed,
                  COUNT(*) AS trays,
                  SUM({$net}) AS plants,
                  SUM(IFNULL(p.failurecount,0)) AS dead,
                  SUM(CASE WHEN p.status IN ({$ready}) THEN {$net} ELSE 0 END) AS ready,
                  GROUP_CONCAT(DISTINCT p.status ORDER BY p.status SEPARATOR ', ') AS statuses
                FROM krf_polyhouse_plant_details p
                LEFT JOIN krf_polyhouse_master ph ON ph.polyhouseid = p.polyhouseid
                " . os_sold_join() . "
                WHERE " . os_live_row('p') . " AND p.projectid = '{$pid}' AND p.stockorder_no = '{$so}'
                  AND " . os_live_tray_sql() . "
                GROUP BY 1, p.locationid, p.polyhouseid, ph.polyhousename, p.bed_no
                ORDER BY 1, ph.polyhousename, p.bed_no";
        $res = $krf->query($sql);
        while ($res && $r = $res->fetch_assoc()) {
            $rows[] = [
                'stage' => $r['stage'], 'locationid' => (string)$r['locationid'],
                'polyhouse' => $r['polyhouse'] !== '' ? $r['polyhouse'] : ('Polyhouse ' . $r['polyhouseid']),
                'bed' => $r['bed'] !== '' ? $r['bed'] : '-', 'trays' => (int)$r['trays'], 'plants' => (int)$r['plants'],
                'dead' => (int)$r['dead'], 'ready' => (int)$r['ready'], 'statuses' => (string)$r['statuses'],
            ];
        }

        $sql = "SELECT IFNULL(NULLIF(s.locationid,''), s.sowinglocationid) AS locationid,
                  CONCAT(CASE WHEN s.roottype IN ('Root','Scion') THEN CONCAT(s.roottype, ' - ') ELSE '' END,
                         CASE WHEN s.status = 'Sowing' AND s.workingstatus = 'SowingInProcess' THEN 'Sowing' ELSE 'Germination' END) AS stage,
                  COUNT(*) AS trays, SUM(s.traycavity) AS plants
                FROM krf_polyhouse_sowingplant_details s
                WHERE " . os_live_row('s') . " AND s.projectid = '{$pid}' AND s.stockorder_no = '{$so}'
                  AND s.status IN ('Sowing','Tray Received At Germination','Tray Allocated To Polyhouse')
                GROUP BY 1, 2";
        $res = $krf->query($sql);
        while ($res && $r = $res->fetch_assoc()) {
            $rows[] = [
                'stage' => $r['stage'], 'locationid' => (string)$r['locationid'], 'polyhouse' => '-', 'bed' => '-',
                'trays' => (int)$r['trays'], 'plants' => (int)$r['plants'], 'dead' => 0, 'ready' => 0,
                'statuses' => '',
            ];
        }

        // Location names live in hrmplus
        $locNames = [];
        if ($hrm instanceof mysqli) {
            $res = $hrm->query("SELECT LocationId, LocationName FROM hrm_AttendanceLocationMaster");
            while ($res && $r = $res->fetch_assoc()) $locNames[$r['LocationId']] = $r['LocationName'];
        }
        foreach ($rows as &$r) {
            $r['location'] = $locNames[$r['locationid']] ?? ($r['locationid'] !== '' ? $r['locationid'] : '-');
            unset($r['locationid']);
        }
        unset($r);
        return $rows;
    }
}

if (!function_exists('os_tray_status_options')) {

    /** Login roles that may change the tray statuses counted in the open stock reports (login_role_master). */
    if (!defined('OS_STATUS_ADMIN_ROLES')) define('OS_STATUS_ADMIN_ROLES', [0, 1, 2, 3]);   // Web Administrator, Super Admin, Admin, Project Admin

    /** Default tray statuses counted as "plants we have now" (user, 2026-11-29). */
    function os_default_tray_statuses(): array
    {
        return ['ReadyToAllocated', 'Allocated', 'Polyhouse', 'Ready for Grafting', 'Readytosale', 'OpenStock', 'Loading', 'Grafted'];
    }

    /** Statuses whose plants have left, died or are counted again elsewhere: shown with a warning. */
    function os_risky_tray_statuses(): array
    {
        return ['Final Dispatch', 'Internal Dispatch', 'Dispatched', 'Move for Grafting', 'Removed', 'Tray Dead',
                'Remove After Over Age', 'Empty After Shifting', 'Empty After Grafting'];
    }

    function os_is_status_admin(): bool
    {
        if (!isset($_SESSION['loginroleid']) || $_SESSION['loginroleid'] === '' || !is_numeric($_SESSION['loginroleid'])) return false;
        return in_array((int)$_SESSION['loginroleid'], OS_STATUS_ADMIN_ROLES, true);
    }

    /** Every tray status in the polyhouse table with trays and plants (plants per tray - failure count). */
    function os_tray_status_options(mysqli $krf, int $projectid): array
    {
        $pid = (int)$projectid;
        $out = [];
        $res = $krf->query("SELECT p.status, COUNT(*) AS trays,
                                   SUM(GREATEST(CAST(IFNULL(NULLIF(p.qtypertray,''),0) AS SIGNED) - IFNULL(p.failurecount,0), 0)) AS plants
                            FROM krf_polyhouse_plant_details p
                            WHERE " . os_live_row('p') . " AND p.projectid = '{$pid}' AND IFNULL(p.status,'') <> ''
                            GROUP BY p.status ORDER BY trays DESC");
        while ($res && $r = $res->fetch_assoc()) {
            $out[] = ['status' => (string)$r['status'], 'trays' => (int)$r['trays'], 'plants' => (int)$r['plants'],
                      'risky' => in_array($r['status'], os_risky_tray_statuses(), true)];
        }
        return $out;
    }

    /**
     * Tray statuses to count. Only an admin may choose (the choice comes from the page); everyone else, or an
     * empty choice, gets the default. A chosen status must exist in the table, so nothing else reaches the SQL.
     */
    function os_pick_tray_statuses(mysqli $krf, int $projectid, $requested): array
    {
        $default = os_default_tray_statuses();
        if (!os_is_status_admin() || !is_array($requested) || !$requested) return $default;
        $exists = array_column(os_tray_status_options($krf, $projectid), 'status');
        $pick = array_values(array_intersect($exists, array_map('strval', $requested)));
        return $pick ?: $default;
    }
}
