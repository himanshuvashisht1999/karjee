<?php
/**
 * Germination Check module: shared helpers.
 *
 * Tables (karjeefarm): krf_germination_session, krf_germination_session_tray, krf_germination_log.
 * Reads (never writes): krf_polyhouse_sowingplant_details (sown trays, one row per tray), krf_tray_master.
 * A "production order" here is a stock order (stockorder_no, e.g. KFP8373). Grafted orders have Root and
 * Scion trays; each part is checked on its own.
 */

if (!defined('GC_MIN_PERCENT')) {
    /** At least this % of an order's trays must be checked before a check can be finished. */
    define('GC_MIN_PERCENT', 10);
    /** Germination below this % is shown as low (red). */
    define('GC_LOW_PCT', 80);
    /** Largest photo accepted (the page shrinks photos before sending, so this is only a guard). */
    define('GC_MAX_PHOTO_BYTES', 8 * 1024 * 1024);
    /**
     * Camera counting of the plants (photo -> grid -> germinated / failed per cavity). OFF for now: the counting model
     * is not finished, so trays are counted by hand (germinated / failed typed in). The tray QR is still scanned.
     * Set to true to show "Scan tray" camera counting again; nothing else needs to change.
     */
    define('GC_CAMERA_COUNT', false);
}

if (!function_exists('gc_json')) {

    function gc_json(array $data, int $httpCode = 200)
    {
        if (ob_get_length()) {
            ob_clean();
        }
        http_response_code($httpCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data);
        exit;
    }

    function gc_ok($data = [], string $message = '')
    {
        gc_json(['status' => 'success', 'message' => $message, 'data' => $data]);
    }

    function gc_fail(string $message, int $httpCode = 200)
    {
        gc_json(['status' => 'error', 'message' => $message], $httpCode);
    }

    /** Same login check as header.php. */
    function gc_require_login()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!isset($_SESSION['sessionid']) || $_SESSION['sessionid'] !== session_id()) {
            gc_fail('Your session has expired. Please log in again.', 401);
        }
    }

    function gc_user(): string
    {
        $name = $_SESSION['loginname'] ?? '';
        if ($name === '' && isset($_SESSION['loginid'])) {
            $name = 'ID ' . $_SESSION['loginid'];
        }
        return $name !== '' ? $name : 'SYSTEM';
    }

    function gc_post(string $key, $default = '')
    {
        if (!isset($_POST[$key])) {
            return $default;
        }
        return is_string($_POST[$key]) ? trim($_POST[$key]) : $_POST[$key];
    }

    function gc_exec(mysqli $db, string $sql, string $types = '', array $params = [])
    {
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            throw new Exception('Database error: ' . $db->error);
        }
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            throw new Exception('Database error: ' . $err);
        }
        return $stmt;
    }

    function gc_rows(mysqli $db, string $sql, string $types = '', array $params = []): array
    {
        $stmt = gc_exec($db, $sql, $types, $params);
        $res = $stmt->get_result();
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();
        return $rows;
    }

    function gc_row(mysqli $db, string $sql, string $types = '', array $params = [])
    {
        $rows = gc_rows($db, $sql, $types, $params);
        return $rows[0] ?? null;
    }

    function gc_h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /** Link to a page of this module that keeps the dashboard's "k" and "iframe" settings (no second header inside the dashboard). */
    function gc_link(string $page, array $params = []): string
    {
        $q = [];
        foreach (['k', 'iframe'] as $key) {
            if (isset($_GET[$key]) && is_string($_GET[$key])) {
                $q[$key] = $_GET[$key];
            }
        }
        $q = array_merge($q, $params);
        return $page . ($q ? '?' . http_build_query($q) : '');
    }

    /** Asset URL with a version so phones pick up new files. */
    function gc_asset(string $relPath): string
    {
        $full = dirname(__DIR__) . '/' . $relPath;
        $v = is_file($full) ? filemtime($full) : time();
        return gc_h($relPath . '?v=' . $v);
    }

    /** Trays of an order that count: everything sown except removed trays. */
    function gc_tray_where(): string
    {
        return "stockorder_no = ? AND roottype = ? AND (status IS NULL OR status <> 'Removed')";
    }

    /** Trays, cavities, sowing date and usual tray size of one order + part. */
    function gc_order_stats(mysqli $krf, string $order, string $part): ?array
    {
        $row = gc_row($krf, "SELECT COUNT(*) AS trays, COALESCE(SUM(traycavity), 0) AS cavities,
                    MIN(sowing_date) AS sowing_date, MAX(psono) AS psono, MAX(projectid) AS projectid,
                    MAX(productid) AS productid, MAX(productname) AS product_name
                FROM krf_polyhouse_sowingplant_details WHERE " . gc_tray_where(), 'ss', [$order, $part]);
        if (!$row || (int) $row['trays'] === 0) {
            return null;
        }
        $common = gc_row($krf, "SELECT trayid, traycavity, COUNT(*) n FROM krf_polyhouse_sowingplant_details
                WHERE " . gc_tray_where() . " GROUP BY trayid, traycavity ORDER BY n DESC LIMIT 1", 'ss', [$order, $part]);
        $row['trays'] = (int) $row['trays'];
        $row['cavities'] = (int) $row['cavities'];
        $row['usual_cavity'] = $common ? (int) $common['traycavity'] : 0;
        $row['usual_trayid'] = $common ? (int) $common['trayid'] : 0;
        $row['min_trays'] = gc_min_trays($row['trays']);
        return $row;
    }

    function gc_min_trays(int $trays): int
    {
        return max(1, (int) ceil($trays * GC_MIN_PERCENT / 100));
    }

    /** Part label: grafted orders show Rootstock / Scion, others nothing. */
    function gc_part_label(string $part, string $productName): string
    {
        if (stripos($productName, 'grafted') === 0 && stripos($productName, 'nongrafted') !== 0) {
            return $part === 'Root' ? 'Rootstock' : 'Scion';
        }
        return $part === 'Root' ? 'Rootstock' : '';
    }

    /**
     * Rows x columns of every tray type. Saved layouts win; otherwise a starting guess by cavity count
     * (guess = true, the page asks the admin to confirm it).
     */
    function gc_tray_layouts(mysqli $krf): array
    {
        $guess = [209 => [11, 19], 126 => [7, 18], 104 => [8, 13], 98 => [7, 14], 72 => [6, 12], 70 => [7, 10],
            60 => [6, 10], 50 => [5, 10], 42 => [6, 7], 40 => [5, 8], 1 => [1, 1]];
        $rows = gc_rows($krf, "SELECT t.tray_id, t.tray_name, t.cavity_count, l.tray_rows, l.tray_cols
                FROM krf_tray_master t LEFT JOIN krf_germination_tray_layout l ON l.trayid = t.tray_id ORDER BY t.cavity_count DESC");
        $out = [];
        foreach ($rows as $r) {
            $cav = (int) $r['cavity_count'];
            if ($r['tray_rows'] !== null) {
                $rc = [(int) $r['tray_rows'], (int) $r['tray_cols']];
                $isGuess = false;
            } else {
                $rc = $guess[$cav] ?? gc_layout_guess($cav);
                $isGuess = true;
            }
            $out[] = ['trayid' => (int) $r['tray_id'], 'name' => $r['tray_name'], 'cavities' => $cav,
                'rows' => $rc[0], 'cols' => $rc[1], 'guess' => $isGuess];
        }
        return $out;
    }

    /** Most square rows x cols for a cavity count with no known layout. */
    function gc_layout_guess(int $cav): array
    {
        $best = [1, max(1, $cav)];
        for ($r = 1; $r * $r <= $cav; $r++) {
            if ($cav % $r === 0) {
                $best = [$r, intdiv($cav, $r)];
            }
        }
        return $best;
    }

    /**
     * Roboflow settings: config/roboflow.php (not in git) over these defaults. Missing file = colour rule only.
     */
    function gc_rf_config(): array
    {
        static $cfg = null;
        if ($cfg !== null) {
            return $cfg;
        }
        $cfg = ['enabled' => false, 'api_key' => '', 'mode' => 'seedling_workflow',
            'workspace' => '', 'workflow_id' => '', 'workflow_inputs' => [], 'image_input' => 'image', 'seedling_min_conf' => 0.30,
            'model' => '', 'version' => 1, 'germinated_classes' => ['germinated'], 'empty_classes' => ['empty', 'failed'], 'min_confidence' => 20,
            'api_base' => 'https://serverless.roboflow.com', 'unsure_below' => 0.50, 'require_check' => false, 'timeout' => 30];
        $file = dirname(__DIR__) . '/config/roboflow.php';
        if (is_file($file)) {
            $user = include $file;
            if (is_array($user)) {
                $cfg = array_merge($cfg, $user);
            }
        }
        $cfg['mode'] = $cfg['mode'] === 'cavity_model' ? 'cavity_model' : 'seedling_workflow';
        $ready = $cfg['mode'] === 'cavity_model' ? $cfg['model'] !== '' : ($cfg['workspace'] !== '' && $cfg['workflow_id'] !== '');
        $cfg['enabled'] = !empty($cfg['enabled']) && $cfg['api_key'] !== '' && $ready;
        $cfg['model_ref'] = $cfg['mode'] === 'cavity_model' ? $cfg['model'] . '/' . (int) $cfg['version']
            : 'workflow:' . $cfg['workspace'] . '/' . $cfg['workflow_id'];
        return $cfg;
    }

    /** What the page may know about the model (never the key). */
    function gc_rf_public(): array
    {
        $c = gc_rf_config();
        return ['enabled' => $c['enabled'], 'mode' => $c['mode'], 'model_ref' => $c['enabled'] ? $c['model_ref'] : '',
            'unsure_below' => (float) $c['unsure_below'], 'require_check' => (bool) $c['require_check']];
    }

    /**
     * Beds of a check and the 10% rule per bed.
     * Every bed (polyhouse + bed) holding trays of the order needs CEIL(trays x 10%) scanned trays, minimum 1. Trays not
     * yet in a bed are one group "No bed yet" with the same rule. A scanned tray counts for the bed it was in when scanned.
     * Also keeps the check's min_trays = sum of the bed needs (open checks), so every page shows the same target.
     *
     * Returns ['beds' => [...], 'all_done', 'beds_total', 'beds_done', 'need_total', 'unassigned' (trays with no QR)].
     */
    function gc_session_beds(mysqli $krf, array $s): array
    {
        $pct = GC_MIN_PERCENT;
        // trays per bed, and how many of them sit in a physically verified bed (newest polyhouse row of the tray).
        // Matched in PHP: the two tables keep sowingplantid in different column types / collations.
        $trs = gc_rows($krf, "SELECT sowingplantid, COALESCE(polyhouseid, 0) ph, COALESCE(NULLIF(TRIM(bed_no), ''), '') bed
                FROM krf_polyhouse_sowingplant_details WHERE " . gc_tray_where(), 'ss', [$s['stockorder_no'], $s['roottype']]);
        $verified = gc_verified_trays($krf, array_column($trs, 'sowingplantid'));
        $agg = [];
        foreach ($trs as $t) {
            $k = $t['ph'] . "\t" . $t['bed'];
            if (!isset($agg[$k])) {
                $agg[$k] = ['ph' => $t['ph'], 'bed' => $t['bed'], 'trays' => 0, 'verified' => 0];
            }
            $agg[$k]['trays']++;
            if (isset($verified[(string) $t['sowingplantid']])) {
                $agg[$k]['verified']++;
            }
        }
        $rows = array_values($agg);
        $scan = gc_rows($krf, "SELECT COALESCE(polyhouseid, 0) ph, COALESCE(bed_no, '') bed, COUNT(*) n, SUM(tray_qr IS NULL) noqr
                FROM krf_germination_session_tray WHERE session_id = ? GROUP BY ph, bed", 'i', [(int) $s['session_id']]);
        $names = [];
        foreach (gc_rows($krf, "SELECT polyhouseid, polyhousename FROM krf_polyhouse_master") as $p) {
            $names[(int) $p['polyhouseid']] = $p['polyhousename'];
        }
        $beds = [];
        $make = function ($ph, $bed) use (&$beds, $names) {
            $key = gc_bed_key($ph, $bed);
            if (!isset($beds[$key])) {
                $none = $key === 'none';
                $beds[$key] = ['key' => $key, 'polyhouseid' => (int) $ph, 'polyhouse' => $none ? '' : ($names[(int) $ph] ?? ((int) $ph ? 'Polyhouse ' . (int) $ph : '')),
                    'bed' => $none ? 'No bed yet' : $bed, 'trays' => 0, 'verified' => 0, 'waiting' => 0, 'need' => 0, 'scanned' => 0, 'done' => false];
            }
            return $key;
        };
        foreach ($rows as $r) {
            $k = $make($r['ph'], $r['bed']);
            $beds[$k]['trays'] = (int) $r['trays'];
            $beds[$k]['verified'] = (int) $r['verified'];
            $beds[$k]['waiting'] = (int) $r['trays'] - (int) $r['verified'];      // bed physical verification pending
            // 10% of the trays that can be scanned (verified bed), minimum 1; nothing needed while none is verified
            $beds[$k]['need'] = $r['verified'] > 0 ? max(1, (int) ceil($r['verified'] * $pct / 100)) : 0;
        }
        $unassigned = 0;
        foreach ($scan as $r) {
            $k = $make($r['ph'], $r['bed']);
            if ($k === 'none' && (int) $r['noqr'] > 0) {
                $unassigned += (int) $r['noqr'];      // typed without a tray QR: no bed known, counts for no bed
            }
            $beds[$k]['scanned'] += (int) $r['n'] - ($k === 'none' ? (int) $r['noqr'] : 0);
        }
        $done = 0;
        $needTotal = 0;
        $waitingTotal = 0;
        foreach ($beds as &$b) {
            $b['pending'] = $b['need'] === 0 && $b['scanned'] === 0;       // only unverified trays: not counted yet
            $b['done'] = $b['scanned'] >= $b['need'];
            $waitingTotal += $b['waiting'];
            $b['left'] = max(0, $b['need'] - $b['scanned']);
            $done += $b['done'] ? 1 : 0;
            $needTotal += $b['need'];
        }
        unset($b);
        uasort($beds, function ($a, $b) {
            if ($a['key'] === 'none' || $b['key'] === 'none') {
                return $a['key'] === 'none' ? 1 : -1;
            }
            return strnatcasecmp($a['polyhouse'] . ' ' . $a['bed'], $b['polyhouse'] . ' ' . $b['bed']);
        });
        if (($s['status'] ?? 'Open') === 'Open' && $needTotal > 0 && (int) ($s['min_trays'] ?? 0) !== $needTotal) {
            gc_exec($krf, "UPDATE krf_germination_session SET min_trays = ? WHERE session_id = ? AND status = 'Open'", 'ii', [$needTotal, (int) $s['session_id']]);
        }
        // beds with only unverified trays are shown but do not count (they cannot be scanned yet)
        $counted = array_filter($beds, function ($b) { return !$b['pending']; });
        $doneCounted = count(array_filter($counted, function ($b) { return $b['done']; }));
        return ['beds' => array_values($beds), 'all_done' => $counted && $doneCounted === count($counted), 'beds_total' => count($counted),
            'beds_done' => $doneCounted, 'need_total' => $needTotal, 'unassigned' => $unassigned, 'waiting_total' => $waitingTotal];
    }

    /**
     * Which of these trays (sowingplantid) have a physically verified bed: newest krf_polyhouse_plant_details row per tray
     * with bed_verify filled. Returns [sowingplantid => true]. Ids are sent as strings so the lookup uses the column's own
     * type and collation (and its index).
     */
    function gc_verified_trays(mysqli $krf, array $ids): array
    {
        $ids = array_values(array_unique(array_map('strval', array_filter($ids, function ($v) { return $v !== null && $v !== ''; }))));
        $latest = [];
        foreach (array_chunk($ids, 800) as $chunk) {
            $ph = implode(',', array_fill(0, count($chunk), '?'));
            foreach (gc_rows($krf, "SELECT sowingplantid, polyhouseplantid, bed_verify FROM krf_polyhouse_plant_details WHERE sowingplantid IN ($ph)",
                str_repeat('s', count($chunk)), $chunk) as $r) {
                $id = (string) $r['sowingplantid'];
                if (!isset($latest[$id]) || (int) $r['polyhouseplantid'] > $latest[$id]['pid']) {
                    $latest[$id] = ['pid' => (int) $r['polyhouseplantid'], 'ok' => trim((string) $r['bed_verify']) !== ''];
                }
            }
        }
        $out = [];
        foreach ($latest as $id => $v) {
            if ($v['ok']) {
                $out[$id] = true;
            }
        }
        return $out;
    }

    /**
     * Is the tray's bed physically verified? The tray's newest row in krf_polyhouse_plant_details (by sowingplantid)
     * must have bed_verify filled. Returns ['ok' => bool, 'message' => why not].
     */
    function gc_tray_bed_verified(mysqli $krf, int $sowingplantid, string $qr, string $bedLabel): array
    {
        $p = gc_row($krf, "SELECT bed_verify FROM krf_polyhouse_plant_details WHERE sowingplantid = ? ORDER BY polyhouseplantid DESC LIMIT 1",
            's', [(string) $sowingplantid]);
        if (!$p) {
            return ['ok' => false, 'message' => 'Tray ' . $qr . ' is not placed in a polyhouse bed yet, so its bed physical verification is pending. '
                . 'Trays can be scanned only after their bed is physically verified.'];
        }
        if (trim((string) $p['bed_verify']) === '') {
            return ['ok' => false, 'message' => 'Bed physical verification is pending' . ($bedLabel !== '' ? ' for ' . $bedLabel : '')
                . '. Verify the bed first, then scan tray ' . $qr . '.'];
        }
        return ['ok' => true, 'message' => ''];
    }

    /** "PH NO 07 · Bed-3" for a polyhouse id + bed name, '' when the tray has no bed. */
    function gc_bed_text(mysqli $krf, $ph, $bed): string
    {
        $bed = trim((string) $bed);
        $name = '';
        if ((int) $ph > 0) {
            $r = gc_row($krf, "SELECT polyhousename FROM krf_polyhouse_master WHERE polyhouseid = ?", 'i', [(int) $ph]);
            $name = $r ? $r['polyhousename'] : 'Polyhouse ' . (int) $ph;
        }
        return trim($name . ($name !== '' && $bed !== '' ? ' · ' : '') . $bed);
    }

    function gc_bed_key($ph, $bed): string
    {
        $bed = trim((string) $bed);
        return ((int) $ph > 0 || $bed !== '') ? (int) $ph . '|' . $bed : 'none';
    }

    /** "PH NO 09 · Bed-11" or "No bed yet" */
    function gc_bed_label(array $b): string
    {
        return $b['key'] === 'none' ? 'No bed yet' : trim(($b['polyhouse'] ? $b['polyhouse'] . ' · ' : '') . ($b['bed'] !== '' ? $b['bed'] : 'bed not set'));
    }

    /** Re-add the tray totals of a check and store them on the check row. */
    function gc_recalc(mysqli $krf, int $sid): array
    {
        $t = gc_row($krf, "SELECT COUNT(*) trays, COALESCE(SUM(total_cavities),0) cav, COALESCE(SUM(germinated),0) g,
                COALESCE(SUM(failed),0) f FROM krf_germination_session_tray WHERE session_id = ?", 'i', [$sid]);
        $cav = (int) $t['cav'];
        $pct = $cav > 0 ? round(((int) $t['g']) * 100 / $cav, 2) : null;
        gc_exec($krf, "UPDATE krf_germination_session SET trays_checked = ?, cavities_checked = ?, germinated = ?, failed = ?,
                germination_pct = ? WHERE session_id = ?", 'iiiidi', [(int) $t['trays'], $cav, (int) $t['g'], (int) $t['f'], $pct, $sid]);
        return ['trays' => (int) $t['trays'], 'cavities' => $cav, 'germinated' => (int) $t['g'], 'failed' => (int) $t['f'], 'pct' => $pct];
    }

    function gc_log(mysqli $krf, int $sid, string $action, $details = null, ?int $entryId = null)
    {
        gc_exec($krf, "INSERT INTO krf_germination_log (session_id, entry_id, action, details, done_by) VALUES (?, ?, ?, ?, ?)",
            'iisss', [$sid, $entryId, $action, is_array($details) ? json_encode($details) : $details, gc_user()]);
    }
}
