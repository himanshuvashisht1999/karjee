<?php
/**
 * Germination Check: every ajax action. POST "action" picks one. Replies are JSON.
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 2) . '/connection.php';
require_once dirname(__DIR__) . '/functions/gc_functions.php';

gc_require_login();

/** @var mysqli $krfconn */
$krf = $krfconn;
$krf->set_charset('utf8mb4');
$action = gc_post('action');

try {
    switch ($action) {

        /* ---------- Orders that have sown trays, for the "Start a check" picker ---------- */
        case 'orders_search': {
            $q = gc_post('q');
            $params = [];
            $types = '';
            $where = "stockorder_no IS NOT NULL AND stockorder_no <> '' AND (status IS NULL OR status <> 'Removed')";
            if ($q !== '') {
                $where .= " AND (stockorder_no LIKE ? OR psono LIKE ? OR productname LIKE ?)";
                $like = '%' . $q . '%';
                $params = [$like, $like, $like];
                $types = 'sss';
            } else {
                $where .= " AND sowing_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)";
            }
            $rows = gc_rows($krf, "SELECT stockorder_no, roottype, MAX(psono) psono, MAX(productname) product_name,
                        MIN(sowing_date) sowing_date, COUNT(*) trays
                    FROM krf_polyhouse_sowingplant_details WHERE $where
                    GROUP BY stockorder_no, roottype ORDER BY MIN(sowing_date) DESC, stockorder_no, roottype LIMIT 60", $types, $params);
            $out = [];
            foreach ($rows as $r) {
                $part = (string) $r['roottype'];
                $label = gc_part_label($part, (string) $r['product_name']);
                $out[] = [
                    'id' => $r['stockorder_no'] . '|' . $part,
                    'text' => $r['stockorder_no'] . ($label !== '' ? ' (' . $label . ')' : '') . ' - ' . $r['product_name'],
                    'stockorder_no' => $r['stockorder_no'],
                    'part' => $part,
                    'part_label' => $label,
                    'psono' => $r['psono'],
                    'product_name' => $r['product_name'],
                    'sowing_date' => $r['sowing_date'],
                    'trays' => (int) $r['trays'],
                ];
            }
            gc_ok($out);
        }

        /* ---------- Order-wise report: every sown order + part, its latest check, open check ---------- */
        case 'order_report': {
            $where = ["d.stockorder_no IS NOT NULL", "d.stockorder_no <> ''", "(d.status IS NULL OR d.status <> 'Removed')",
                "d.sowing_date <= CURDATE()"];
            $types = '';
            $params = [];
            $from = gc_post('from');
            $to = gc_post('to');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
                $from = date('Y-m-d', strtotime('-60 days'));
            }
            $where[] = 'd.sowing_date >= ?';
            $params[] = $from;
            $types .= 's';
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
                $where[] = 'd.sowing_date <= ?';
                $params[] = $to;
                $types .= 's';
            }
            $q = gc_post('q');
            if ($q !== '') {
                $where[] = '(d.stockorder_no LIKE ? OR d.psono LIKE ? OR d.productname LIKE ?)';
                $like = '%' . $q . '%';
                array_push($params, $like, $like, $like);
                $types .= 'sss';
            }
            $rows = gc_rows($krf, "SELECT d.stockorder_no, d.roottype, MAX(d.psono) psono, MAX(d.productname) product_name,
                    MIN(d.sowing_date) sowing_date, DATEDIFF(CURDATE(), MIN(d.sowing_date)) days_since_sowing,
                    COUNT(*) trays, COALESCE(SUM(d.traycavity), 0) cavities
                FROM krf_polyhouse_sowingplant_details d WHERE " . implode(' AND ', $where) . "
                GROUP BY d.stockorder_no, d.roottype ORDER BY MIN(d.sowing_date) DESC, MAX(d.psono), d.stockorder_no, d.roottype LIMIT 1500",
                $types, $params);
            if (!$rows) {
                gc_ok(['rows' => [], 'from' => $from, 'low_pct' => GC_LOW_PCT, 'min_percent' => GC_MIN_PERCENT]);
            }

            $orders = array_values(array_unique(array_column($rows, 'stockorder_no')));
            $ph = implode(',', array_fill(0, count($orders), '?'));
            $ts = str_repeat('s', count($orders));

            // Client of each production order
            $clients = [];
            foreach (gc_rows($krf, "SELECT o.stockorder_no, MAX(c.client_name) client_name FROM krf_production_stockorder o
                    LEFT JOIN krf_client_master c ON c.client_id = o.clientid WHERE o.stockorder_no IN ($ph) GROUP BY o.stockorder_no",
                $ts, $orders) as $c) {
                $clients[$c['stockorder_no']] = $c['client_name'];
            }

            // Checks of these orders (newest first)
            $checks = [];
            foreach (gc_rows($krf, "SELECT session_id, session_no, check_no, stockorder_no, roottype, check_date, DATEDIFF(check_date, sowing_date) AS days_after_sowing,
                    status, trays_checked, min_trays,
                    cavities_checked, germinated, failed, germination_pct
                    FROM krf_germination_session WHERE stockorder_no IN ($ph) AND status <> 'Cancelled'
                    ORDER BY check_date DESC, session_id DESC", $ts, $orders) as $s) {
                $checks[$s['stockorder_no'] . '|' . $s['roottype']][] = $s;
            }

            foreach ($rows as &$r) {
                $r['trays'] = (int) $r['trays'];
                $r['cavities'] = (int) $r['cavities'];
                $r['min_trays'] = gc_min_trays($r['trays']);
                $r['part_label'] = gc_part_label((string) $r['roottype'], (string) $r['product_name']);
                $r['client_name'] = $clients[$r['stockorder_no']] ?? null;
                $list = $checks[$r['stockorder_no'] . '|' . $r['roottype']] ?? [];
                $r['checks_done'] = 0;
                $r['open'] = null;
                $r['last'] = null;
                $r['history'] = [];
                foreach (array_reverse($list) as $s) {   // oldest first: check 1, check 2, ...
                    $r['history'][] = ['session_id' => (int) $s['session_id'], 'check_no' => (int) $s['check_no'], 'check_date' => $s['check_date'],
                        'days' => $s['days_after_sowing'] !== null ? (int) $s['days_after_sowing'] : null, 'status' => $s['status'],
                        'trays_checked' => (int) $s['trays_checked'], 'germination_pct' => $s['germination_pct'] !== null ? (float) $s['germination_pct'] : null];
                }
                foreach ($list as $s) {
                    if ($s['status'] === 'Open' && !$r['open']) {
                        $r['open'] = ['session_id' => (int) $s['session_id'], 'session_no' => $s['session_no'],
                            'trays_checked' => (int) $s['trays_checked'], 'min_trays' => (int) $s['min_trays']];
                    }
                    if ($s['status'] === 'Completed') {
                        $r['checks_done']++;
                        if (!$r['last']) {
                            $cav = (int) $s['cavities_checked'];
                            $r['last'] = ['session_id' => (int) $s['session_id'], 'session_no' => $s['session_no'], 'check_date' => $s['check_date'],
                                'trays_checked' => (int) $s['trays_checked'], 'germination_pct' => $s['germination_pct'] !== null ? (float) $s['germination_pct'] : null,
                                'failure_pct' => $cav > 0 ? round(((int) $s['failed']) * 100 / $cav, 2) : null,
                                'expected_plants' => ($s['germination_pct'] !== null) ? (int) round($r['cavities'] * ((float) $s['germination_pct']) / 100) : null];
                        }
                    }
                }
                $r['state'] = $r['open'] ? 'progress' : ($r['last'] ? 'checked' : 'not_checked');
            }
            unset($r);
            gc_ok(['rows' => $rows, 'from' => $from, 'low_pct' => GC_LOW_PCT, 'min_percent' => GC_MIN_PERCENT]);
        }

        /* ---------- Order page: the order + part and every check (session) of it ---------- */
        case 'order_sessions': {
            $order = gc_post('stockorder_no');
            $part = gc_post('part');
            $st = gc_order_stats($krf, $order, $part);
            if (!$st) {
                gc_fail('No sown trays found for this order.');
            }
            $st['stockorder_no'] = $order;
            $st['part'] = $part;
            $st['part_label'] = gc_part_label($part, (string) $st['product_name']);
            $st['days_since_sowing'] = $st['sowing_date'] ? (int) floor((strtotime(date('Y-m-d')) - strtotime($st['sowing_date'])) / 86400) : null;
            $c = gc_row($krf, "SELECT MAX(c.client_name) client_name FROM krf_production_stockorder o
                    LEFT JOIN krf_client_master c ON c.client_id = o.clientid WHERE o.stockorder_no = ?", 's', [$order]);
            $st['client_name'] = $c ? $c['client_name'] : null;
            $st['min_percent'] = GC_MIN_PERCENT;
            $sessions = gc_rows($krf, "SELECT session_id, session_no, check_no, check_date, DATEDIFF(check_date, sowing_date) AS days_after_sowing,
                    status, total_trays, min_trays, trays_checked, cavities_checked, germinated, failed, germination_pct, remarks,
                    created_by, created_at, completed_by, completed_at
                FROM krf_germination_session WHERE stockorder_no = ? AND roottype = ? ORDER BY check_no DESC, session_id DESC", 'ss', [$order, $part]);
            gc_ok(['order' => $st, 'sessions' => $sessions, 'low_pct' => GC_LOW_PCT]);
        }

        /* ---------- Details of one order + part before starting ---------- */
        case 'order_info': {
            $order = gc_post('stockorder_no');
            $part = gc_post('part');
            $st = gc_order_stats($krf, $order, $part);
            if (!$st) {
                gc_fail('No sown trays found for this order.');
            }
            $st['part_label'] = gc_part_label($part, (string) $st['product_name']);
            $st['previous'] = gc_rows($krf, "SELECT session_id, session_no, check_no, check_date, trays_checked, germination_pct, status
                    FROM krf_germination_session WHERE stockorder_no = ? AND roottype = ? AND status <> 'Cancelled'
                    ORDER BY check_date DESC, session_id DESC", 'ss', [$order, $part]);
            $open = gc_row($krf, "SELECT session_id, session_no FROM krf_germination_session
                    WHERE stockorder_no = ? AND roottype = ? AND status = 'Open' LIMIT 1", 'ss', [$order, $part]);
            $st['open_session'] = $open;
            gc_ok($st);
        }

        /* ---------- Start a check ---------- */
        case 'session_create': {
            $order = gc_post('stockorder_no');
            $part = gc_post('part');
            $date = gc_post('check_date', date('Y-m-d'));
            $remarks = mb_substr(gc_post('remarks'), 0, 500);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d')) {
                gc_fail('Please pick a check date that is today or earlier.');
            }
            $krf->begin_transaction();
            $open = gc_row($krf, "SELECT session_id, session_no FROM krf_germination_session
                    WHERE stockorder_no = ? AND roottype = ? AND status = 'Open' LIMIT 1 FOR UPDATE", 'ss', [$order, $part]);
            if ($open) {
                $krf->rollback();
                gc_json(['status' => 'exists', 'message' => 'Check ' . $open['session_no'] . ' of this order is still open. Finish it first.',
                    'data' => ['session_id' => (int) $open['session_id']]]);
            }
            $st = gc_order_stats($krf, $order, $part);
            if (!$st) {
                $krf->rollback();
                gc_fail('No sown trays found for this order.');
            }
            if ($st['sowing_date'] && $date < $st['sowing_date']) {
                $krf->rollback();
                gc_fail('The check date cannot be before the sowing date (' . date('d-m-Y', strtotime($st['sowing_date'])) . ').');
            }
            $new = gc_insert_session($krf, $order, $part, $st, $date, $remarks);
            $krf->commit();
            gc_ok(['session_id' => $new['id'], 'session_no' => $new['no']], 'Check ' . $new['no'] . ' started.');
        }

        /* ---------- Tray QR scanned: which order is it, and which check does it go into ----------
           create = 1: when the order has no open check, a new one is started (today) automatically. */
        case 'tray_resolve': {
            $qr = mb_substr(gc_post('tray_qr'), 0, 100);
            if ($qr === '') {
                gc_fail('Please scan or type the tray QR.');
            }
            $t = gc_row($krf, "SELECT sowingplantid, stockorder_no, roottype, trayid, traycavity, sowing_date, status, bed_no, polyhouseid
                    FROM krf_polyhouse_sowingplant_details WHERE barcode = ? ORDER BY sowingplantid DESC LIMIT 1", 's', [$qr]);
            if (!$t) {
                gc_fail('Tray ' . $qr . ' was not found. Check the QR and try again.');
            }
            if ($t['status'] === 'Removed') {
                gc_fail('Tray ' . $qr . ' is marked as removed.');
            }
            if (!$t['stockorder_no']) {
                gc_fail('Tray ' . $qr . ' is not linked to a production order.');
            }
            // only trays whose bed is physically verified can be counted
            $ver = gc_tray_bed_verified($krf, (int) $t['sowingplantid'], $qr, gc_bed_text($krf, $t['polyhouseid'], $t['bed_no']));
            if (!$ver['ok']) {
                gc_json(['status' => 'error', 'code' => 'BED_NOT_VERIFIED', 'message' => $ver['message']]);
            }
            $order = $t['stockorder_no'];
            $part = (string) $t['roottype'];
            $krf->begin_transaction();
            $st = gc_order_stats($krf, $order, $part);
            if (!$st) {
                $krf->rollback();
                gc_fail('No sown trays found for order ' . $order . '.');
            }
            $sel = "SELECT session_id, session_no, check_no, trays_checked, min_trays, total_trays FROM krf_germination_session ";
            $s = gc_row($krf, $sel . "WHERE stockorder_no = ? AND roottype = ? AND status = 'Open' LIMIT 1 FOR UPDATE", 'ss', [$order, $part]);
            $created = false;
            if (!$s && gc_post('create') === '1') {
                $new = gc_insert_session($krf, $order, $part, $st, date('Y-m-d'), '');
                $s = gc_row($krf, $sel . "WHERE session_id = ?", 'i', [$new['id']]);
                $created = true;
            }
            $krf->commit();
            $done = $s ? gc_row($krf, "SELECT entry_id FROM krf_germination_session_tray WHERE session_id = ? AND tray_qr = ?",
                'is', [(int) $s['session_id'], $qr]) : null;
            $last = gc_row($krf, "SELECT check_no, germination_pct FROM krf_germination_session WHERE stockorder_no = ? AND roottype = ?
                    AND status = 'Completed' ORDER BY check_date DESC, session_id DESC LIMIT 1", 'ss', [$order, $part]);
            $bedInfo = null;
            $thisBed = null;
            if ($s) {
                $bedInfo = gc_session_beds($krf, ['session_id' => (int) $s['session_id'], 'stockorder_no' => $order, 'roottype' => $part,
                    'status' => 'Open', 'min_trays' => (int) $s['min_trays']]);
                $k = gc_bed_key($t['polyhouseid'], $t['bed_no']);
                foreach ($bedInfo['beds'] as $b) {
                    if ($b['key'] === $k) {
                        $thisBed = $b + ['label' => gc_bed_label($b)];
                    }
                }
                $s['min_trays'] = $bedInfo['need_total'];
            }
            gc_ok([
                'tray' => ['qr' => $qr, 'traycavity' => (int) $t['traycavity'], 'trayid' => (int) $t['trayid'],
                    'sowing_date' => $t['sowing_date'], 'bed_no' => $t['bed_no']],
                'order' => ['stockorder_no' => $order, 'part' => $part, 'part_label' => gc_part_label($part, (string) $st['product_name']),
                    'product_name' => $st['product_name'], 'psono' => $st['psono'], 'trays' => $st['trays'], 'min_trays' => $st['min_trays'],
                    'sowing_date' => $st['sowing_date']],
                'session' => $s ? ['session_id' => (int) $s['session_id'], 'session_no' => $s['session_no'], 'check_no' => (int) $s['check_no'],
                    'trays_checked' => (int) $s['trays_checked'], 'min_trays' => (int) $s['min_trays'], 'total_trays' => (int) $s['total_trays']] : null,
                'created' => $created,
                'already_counted' => (bool) $done,
                'last' => $last,
                'beds' => $bedInfo,
                'bed' => $thisBed,
                'layouts' => gc_tray_layouts($krf),   // rows x columns per tray type, for the camera grid
                'rf' => gc_rf_public(),
            ]);
        }

        /* ---------- Checks list ---------- */
        case 'session_list': {
            $where = ['1=1'];
            $types = '';
            $params = [];
            $q = gc_post('q');
            if ($q !== '') {
                $where[] = '(s.session_no LIKE ? OR s.stockorder_no LIKE ? OR s.psono LIKE ? OR s.product_name LIKE ?)';
                $like = '%' . $q . '%';
                array_push($params, $like, $like, $like, $like);
                $types .= 'ssss';
            }
            $status = gc_post('status');
            if (in_array($status, ['Open', 'Completed', 'Cancelled'], true)) {
                $where[] = 's.status = ?';
                $params[] = $status;
                $types .= 's';
            } elseif ($status === '') {
                $where[] = "s.status <> 'Cancelled'";
            }
            foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
                $d = gc_post($k);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                    $where[] = "s.check_date $op ?";
                    $params[] = $d;
                    $types .= 's';
                }
            }
            $rows = gc_rows($krf, "SELECT s.session_id, s.session_no, s.check_no, s.stockorder_no, s.psono, s.product_name, s.roottype,
                    s.sowing_date, s.check_date, DATEDIFF(s.check_date, s.sowing_date) AS days_after_sowing,
                    s.total_trays, s.min_trays, s.trays_checked, s.cavities_checked, s.germinated, s.failed, s.germination_pct,
                    s.status, s.created_by, s.completed_at
                FROM krf_germination_session s WHERE " . implode(' AND ', $where) . "
                ORDER BY s.check_date DESC, s.session_id DESC LIMIT 2000", $types, $params);
            foreach ($rows as &$r) {
                $r['part_label'] = gc_part_label((string) $r['roottype'], (string) $r['product_name']);
            }
            unset($r);
            gc_ok(['rows' => $rows, 'low_pct' => GC_LOW_PCT]);
        }

        /* ---------- One check with its trays ---------- */
        case 'session_get': {
            $sid = (int) gc_post('session_id');
            $s = gc_row($krf, "SELECT s.*, DATEDIFF(s.check_date, s.sowing_date) AS days_after_sowing
                    FROM krf_germination_session s WHERE s.session_id = ?", 'i', [$sid]);
            if (!$s) {
                gc_fail('This check was not found.');
            }
            $s['part_label'] = gc_part_label((string) $s['roottype'], (string) $s['product_name']);
            $st = gc_order_stats($krf, $s['stockorder_no'], $s['roottype']);
            $s['usual_cavity'] = $st ? $st['usual_cavity'] : 0;
            $s['trays_now'] = $st ? $st['trays'] : 0;
            $trays = gc_rows($krf, "SELECT entry_id, sowingplantid, tray_qr, trayid, polyhouseid, bed_no, total_cavities, germinated, failed, source,
                    auto_total, auto_germinated, cell_rows, cell_cols, auto_cell_map, cell_map, photo_path, warped_path, count_method, model_ref, unsure_cells, remarks, entered_by, entered_at, edited_by, edited_at
                    FROM krf_germination_session_tray WHERE session_id = ? ORDER BY entry_id", 'i', [$sid]);
            $prev = gc_rows($krf, "SELECT session_id, session_no, check_no, check_date, DATEDIFF(check_date, sowing_date) AS days_after_sowing,
                    trays_checked, germination_pct, status FROM krf_germination_session
                    WHERE stockorder_no = ? AND roottype = ? AND status <> 'Cancelled' ORDER BY check_date, session_id",
                'ss', [$s['stockorder_no'], $s['roottype']]);
            $s['usual_trayid'] = $st ? $st['usual_trayid'] : 0;
            $c = gc_row($krf, "SELECT MAX(c.client_name) client_name FROM krf_production_stockorder o
                    LEFT JOIN krf_client_master c ON c.client_id = o.clientid WHERE o.stockorder_no = ?", 's', [$s['stockorder_no']]);
            $s['client_name'] = $c ? $c['client_name'] : null;
            $bedInfo = gc_session_beds($krf, $s);
            $s['min_trays'] = $s['status'] === 'Open' ? $bedInfo['need_total'] : $s['min_trays'];
            gc_ok(['session' => $s, 'trays' => $trays, 'checks' => $prev, 'low_pct' => GC_LOW_PCT, 'layouts' => gc_tray_layouts($krf),
                'rf' => gc_rf_public(), 'beds' => $bedInfo]);
        }

        /* ---------- Save rows x columns of a tray type (used to split the photo into cavities) ---------- */
        case 'layout_save': {
            $trayid = (int) gc_post('trayid');
            $r = (int) gc_post('rows');
            $c = (int) gc_post('cols');
            $t = gc_row($krf, "SELECT tray_name, cavity_count FROM krf_tray_master WHERE tray_id = ?", 'i', [$trayid]);
            if (!$t) {
                gc_fail('Tray type not found.');
            }
            if ($r < 1 || $c < 1 || $r * $c !== (int) $t['cavity_count']) {
                gc_fail('Rows x columns must be ' . $t['cavity_count'] . ' for ' . $t['tray_name'] . ' (' . $r . ' x ' . $c . ' = ' . ($r * $c) . ').');
            }
            gc_exec($krf, "INSERT INTO krf_germination_tray_layout (trayid, tray_rows, tray_cols, updated_by) VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE tray_rows = VALUES(tray_rows), tray_cols = VALUES(tray_cols), updated_by = VALUES(updated_by)",
                'iiis', [$trayid, $r, $c, gc_user()]);
            gc_ok(gc_tray_layouts($krf), 'Tray layout saved.');
        }

        /* ---------- Find a tray of this order by its QR ---------- */
        case 'tray_lookup': {
            $sid = (int) gc_post('session_id');
            $qr = gc_post('tray_qr');
            $s = gc_row($krf, "SELECT stockorder_no, roottype FROM krf_germination_session WHERE session_id = ?", 'i', [$sid]);
            if (!$s || $qr === '') {
                gc_fail('Tray QR missing.');
            }
            gc_ok(gc_find_tray($krf, $s, $qr, $sid, (int) gc_post('entry_id')));
        }

        /* ---------- Count a straightened tray image with the Roboflow model ----------
           The page sends ONE image per tray (already straightened, one grid cell per cavity). The API key stays here.
           Reply: predictions with centre / size in pixels of that image, class 'g' (germinated) / 'e' (empty), confidence. */
        case 'rf_count': {
            $cfg = gc_rf_config();
            if (!$cfg['enabled']) {
                gc_fail('The counting model is not connected yet.');
            }
            if (empty($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
                gc_fail('The tray image did not reach the server.');
            }
            if ($_FILES['image']['size'] > 8 * 1024 * 1024) {
                gc_fail('The tray image is too large.');
            }
            $info = @getimagesize($_FILES['image']['tmp_name']);
            if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
                gc_fail('The tray image could not be read.');
            }
            $b64 = base64_encode(file_get_contents($_FILES['image']['tmp_name']));
            if ($cfg['mode'] === 'seedling_workflow') {
                // Roboflow Workflow (ready-made model, e.g. SAM 3 with the prompt "seedling"): no training needed
                $url = rtrim($cfg['api_base'], '/') . '/' . rawurlencode($cfg['workspace']) . '/workflows/' . rawurlencode($cfg['workflow_id']);
                $inputs = array_merge((array) $cfg['workflow_inputs'], [$cfg['image_input'] => ['type' => 'base64', 'value' => $b64]]);
                $post = json_encode(['api_key' => $cfg['api_key'], 'inputs' => $inputs]);
                $headers = ['Content-Type: application/json'];
            } else {
                // Model trained on our trays: classes germinated / empty per cavity
                $url = rtrim($cfg['api_base'], '/') . '/' . rawurlencode($cfg['model']) . '/' . (int) $cfg['version'] . '?' . http_build_query([
                    'api_key' => $cfg['api_key'], 'confidence' => (int) $cfg['min_confidence'], 'overlap' => 30, 'format' => 'json']);
                $post = $b64;
                $headers = ['Content-Type: application/x-www-form-urlencoded'];
            }
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $post,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => (int) $cfg['timeout'],
                CURLOPT_CONNECTTIMEOUT => 10,
            ]);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($body === false || $code !== 200) {
                error_log('[germination_check] roboflow ' . $code . ' ' . $err . ' ' . substr((string) $body, 0, 300));
                $why = '';
                $j = json_decode((string) $body, true);
                if (is_array($j) && !empty($j['message'])) {
                    $why = ': ' . mb_substr((string) $j['message'], 0, 120);
                }
                gc_fail('Roboflow did not answer (' . ($code ?: 'no connection') . $why . '). The colour rule is used for this tray.');
            }
            $res = json_decode($body, true);
            $preds = is_array($res) ? gc_rf_find_predictions($res) : null;
            if ($preds === null) {
                error_log('[germination_check] roboflow answer without predictions: ' . substr((string) $body, 0, 300));
                gc_fail('Roboflow sent an answer without seedling boxes. Check the Workflow output. The colour rule is used for this tray.');
            }
            $g = array_map('strtolower', (array) $cfg['germinated_classes']);
            $e = array_map('strtolower', (array) $cfg['empty_classes']);
            $out = [];
            foreach ($preds as $p) {
                $conf = (float) ($p['confidence'] ?? 1);
                if ($cfg['mode'] === 'seedling_workflow') {
                    if ($conf < (float) $cfg['seedling_min_conf']) {
                        continue;
                    }
                    $k = 'g';                          // every box is a seedling
                } else {
                    $cls = strtolower((string) ($p['class'] ?? ''));
                    $k = in_array($cls, $g, true) ? 'g' : (in_array($cls, $e, true) ? 'e' : null);
                    if ($k === null) {
                        continue;
                    }
                }
                $out[] = ['x' => (float) $p['x'], 'y' => (float) $p['y'], 'w' => (float) ($p['width'] ?? 0), 'h' => (float) ($p['height'] ?? 0),
                    'c' => $k, 'conf' => round($conf, 4)];
            }
            gc_ok(['predictions' => $out, 'image' => ['w' => (int) $info[0], 'h' => (int) $info[1]],
                'mode' => $cfg['mode'] === 'seedling_workflow' ? 'seedling' : 'cavity', 'model_ref' => $cfg['model_ref']]);
        }

        /* ---------- Add or change a tray ---------- */
        case 'tray_save': {
            $sid = (int) gc_post('session_id');
            $entryId = (int) gc_post('entry_id');
            $krf->begin_transaction();
            $s = gc_row($krf, "SELECT * FROM krf_germination_session WHERE session_id = ? FOR UPDATE", 'i', [$sid]);
            if (!$s) {
                $krf->rollback();
                gc_fail('This check was not found.');
            }
            if ($s['status'] !== 'Open') {
                $krf->rollback();
                gc_fail('This check is ' . strtolower($s['status']) . '. Reopen it to change trays.');
            }
            $old = null;
            if ($entryId > 0) {
                $old = gc_row($krf, "SELECT * FROM krf_germination_session_tray WHERE entry_id = ? AND session_id = ?", 'ii', [$entryId, $sid]);
                if (!$old) {
                    $krf->rollback();
                    gc_fail('This tray entry was not found. Please reload the page.');
                }
            }

            $qr = mb_substr(gc_post('tray_qr'), 0, 100);
            $tray = null;
            if ($qr === '' && !$old) {
                $krf->rollback();
                gc_fail('Please scan the tray QR first. Only trays whose bed is physically verified can be counted.');
            }
            if ($qr !== '') {
                // a tray already counted in this check can be changed even if its bed changed since
                $tray = gc_find_tray($krf, $s, $qr, $sid, $entryId, !($old && $old['tray_qr'] === $qr));
                if (!$tray['ok']) {
                    $krf->rollback();
                    gc_fail($tray['message']);
                }
            }
            $total = (int) gc_post('total_cavities');
            $germ = (int) gc_post('germinated');
            $failed = (int) gc_post('failed');
            if ($total < 1 || $total > 1000) {
                $krf->rollback();
                gc_fail('Total cavities must be between 1 and 1000.');
            }
            if ($tray && $tray['traycavity'] > 0 && $total > $tray['traycavity']) {
                $krf->rollback();
                gc_fail('This tray has only ' . $tray['traycavity'] . ' cavities.');
            }
            if ($germ < 0 || $failed < 0) {
                $krf->rollback();
                gc_fail('Germinated and failed cannot be less than 0.');
            }
            if ($germ + $failed !== $total) {
                $krf->rollback();
                gc_fail('Germinated + Failed must be equal to Total cavities (' . $germ . ' + ' . $failed . ' is not ' . $total . ').');
            }

            // How entered: camera counts arrive as auto_total / auto_germinated; a changed camera count becomes AUTO_EDITED.
            $autoTotal = gc_post('auto_total') !== '' ? (int) gc_post('auto_total') : ($old ? ($old['auto_total'] !== null ? (int) $old['auto_total'] : null) : null);
            $autoGerm = gc_post('auto_germinated') !== '' ? (int) gc_post('auto_germinated') : ($old ? ($old['auto_germinated'] !== null ? (int) $old['auto_germinated'] : null) : null);
            // Cavity maps of a camera count (row by row, 1 = germinated). A new camera count sends cam_new = 1;
            // otherwise the saved maps are kept. auto_* always come from the camera's own map, never from typing.
            $cellRows = $old && $old['cell_rows'] !== null ? (int) $old['cell_rows'] : null;
            $cellCols = $old && $old['cell_cols'] !== null ? (int) $old['cell_cols'] : null;
            $autoMap = $old ? $old['auto_cell_map'] : null;
            $cellMap = $old ? $old['cell_map'] : null;
            if (gc_post('cam_new') === '1') {
                $cellRows = (int) gc_post('cell_rows');
                $cellCols = (int) gc_post('cell_cols');
                $autoMap = (string) gc_post('auto_cell_map');
                $cellMap = (string) gc_post('cell_map');
                $n = $cellRows * $cellCols;
                if ($cellRows < 1 || $cellCols < 1 || $n > 1000 || strlen($autoMap) !== $n || !preg_match('/^[01]+$/', $autoMap)) {
                    $krf->rollback();
                    gc_fail('The camera count could not be read. Please count the tray again.');
                }
                if (strlen($cellMap) !== $n || !preg_match('/^[01]+$/', $cellMap)) {
                    $cellMap = null;
                }
                $autoTotal = $n;
                $autoGerm = substr_count($autoMap, '1');
            }
            // The tapped map is only kept while it still matches the saved counts.
            if ($cellMap !== null && (strlen($cellMap) !== $total || substr_count($cellMap, '1') !== $germ)) {
                $cellMap = null;
            }

            if ($autoTotal !== null && $autoGerm !== null) {
                $source = ($autoTotal === $total && $autoGerm === $germ) ? 'AUTO' : 'AUTO_EDITED';
            } else {
                $source = 'MANUAL';
            }

            // Photo: new upload, keep, or remove.
            $photo = $old ? $old['photo_path'] : null;
            $oldPhotoToDelete = null;
            if (!empty($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
                $saved = gc_save_photo($_FILES['photo'], $sid);
                if (!$saved['ok']) {
                    $krf->rollback();
                    gc_fail($saved['message']);
                }
                $oldPhotoToDelete = $photo;
                $photo = $saved['path'];
            } elseif (gc_post('remove_photo') === '1') {
                $oldPhotoToDelete = $photo;
                $photo = null;
            }
            // Straightened tray image of a camera count (training data with cell_map)
            $warped = $old ? $old['warped_path'] : null;
            $oldWarpedToDelete = null;
            if (gc_post('cam_new') === '1' && !empty($_FILES['warped']) && $_FILES['warped']['error'] !== UPLOAD_ERR_NO_FILE) {
                $sw = gc_save_photo($_FILES['warped'], $sid);
                if ($sw['ok']) {
                    $oldWarpedToDelete = $warped;
                    $warped = $sw['path'];
                }
            }
            $method = $old ? $old['count_method'] : null;
            $modelRef = $old ? $old['model_ref'] : null;
            $unsure = $old && $old['unsure_cells'] !== null ? (int) $old['unsure_cells'] : null;
            if (gc_post('cam_new') === '1') {
                $method = gc_post('count_method') === 'MODEL' ? 'MODEL' : 'GREEN';
                $modelRef = $method === 'MODEL' ? mb_substr(gc_post('model_ref'), 0, 100) : null;
                $unsure = $method === 'MODEL' ? max(0, (int) gc_post('unsure_cells')) : null;
            } elseif (!$old) {
                $method = 'HAND';
            }

            $remarks = mb_substr(gc_post('remarks'), 0, 500);
            $remarks = $remarks !== '' ? $remarks : null;
            $qrVal = $qr !== '' ? $qr : null;
            $spid = $tray ? $tray['sowingplantid'] : null;
            $trayid = $tray ? $tray['trayid'] : null;

            if ($old) {
                gc_exec($krf, "UPDATE krf_germination_session_tray SET sowingplantid = ?, tray_qr = ?, trayid = ?, total_cavities = ?,
                        germinated = ?, failed = ?, source = ?, auto_total = ?, auto_germinated = ?, cell_rows = ?, cell_cols = ?,
                        auto_cell_map = ?, cell_map = ?, photo_path = ?, warped_path = ?, count_method = ?, model_ref = ?, unsure_cells = ?,
                        remarks = ?, edited_by = ?, edited_at = NOW() WHERE entry_id = ?",
                    'isiiiisiiiissssssissi', [$spid, $qrVal, $trayid, $total, $germ, $failed, $source, $autoTotal, $autoGerm, $cellRows, $cellCols,
                        $autoMap, $cellMap, $photo, $warped, $method, $modelRef, $unsure, $remarks, gc_user(), $entryId]);
                gc_log($krf, $sid, 'TRAY_CHANGE', [
                    'before' => ['qr' => $old['tray_qr'], 'total' => (int) $old['total_cavities'], 'germinated' => (int) $old['germinated'], 'failed' => (int) $old['failed']],
                    'after' => ['qr' => $qrVal, 'total' => $total, 'germinated' => $germ, 'failed' => $failed, 'source' => $source],
                ], $entryId);
            } else {
                gc_exec($krf, "INSERT INTO krf_germination_session_tray (session_id, sowingplantid, tray_qr, trayid, total_cavities, germinated,
                        failed, source, auto_total, auto_germinated, cell_rows, cell_cols, auto_cell_map, cell_map, photo_path, warped_path,
                        count_method, model_ref, unsure_cells, remarks, entered_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    'iisiiiisiiiissssssiss', [$sid, $spid, $qrVal, $trayid, $total, $germ, $failed, $source, $autoTotal, $autoGerm, $cellRows, $cellCols,
                        $autoMap, $cellMap, $photo, $warped, $method, $modelRef, $unsure, $remarks, gc_user()]);
                $entryId = (int) $krf->insert_id;
                gc_log($krf, $sid, 'TRAY_ADD', ['qr' => $qrVal, 'total' => $total, 'germinated' => $germ, 'failed' => $failed, 'source' => $source], $entryId);
            }
            // the bed the tray is in now (the 10% rule is per bed)
            gc_exec($krf, "UPDATE krf_germination_session_tray SET polyhouseid = ?, bed_no = ? WHERE entry_id = ?", 'isi',
                [$tray && $tray['polyhouseid'] > 0 ? $tray['polyhouseid'] : null, $tray && trim((string) $tray['bed_no']) !== '' ? trim($tray['bed_no']) : null, $entryId]);
            $totals = gc_recalc($krf, $sid);
            $bedInfo = gc_session_beds($krf, $s);
            $thisKey = $tray ? gc_bed_key($tray['polyhouseid'], $tray['bed_no']) : null;
            $thisBed = null;
            foreach ($bedInfo['beds'] as $b) {
                if ($b['key'] === $thisKey) {
                    $thisBed = $b + ['label' => gc_bed_label($b)];
                }
            }
            $krf->commit();
            if ($oldPhotoToDelete) {
                gc_delete_photo($oldPhotoToDelete);
            }
            if ($oldWarpedToDelete) {
                gc_delete_photo($oldWarpedToDelete);
            }
            gc_ok(['entry_id' => $entryId, 'totals' => $totals, 'beds' => $bedInfo, 'bed' => $thisBed], 'Tray saved.');
        }

        /* ---------- Remove a tray ---------- */
        case 'tray_delete': {
            $sid = (int) gc_post('session_id');
            $entryId = (int) gc_post('entry_id');
            $krf->begin_transaction();
            $s = gc_row($krf, "SELECT status FROM krf_germination_session WHERE session_id = ? FOR UPDATE", 'i', [$sid]);
            if (!$s || $s['status'] !== 'Open') {
                $krf->rollback();
                gc_fail('Trays can only be removed while the check is open.');
            }
            $old = gc_row($krf, "SELECT * FROM krf_germination_session_tray WHERE entry_id = ? AND session_id = ?", 'ii', [$entryId, $sid]);
            if (!$old) {
                $krf->rollback();
                gc_fail('This tray entry was not found. Please reload the page.');
            }
            gc_exec($krf, "DELETE FROM krf_germination_session_tray WHERE entry_id = ?", 'i', [$entryId]);
            gc_log($krf, $sid, 'TRAY_REMOVE', ['qr' => $old['tray_qr'], 'total' => (int) $old['total_cavities'],
                'germinated' => (int) $old['germinated'], 'failed' => (int) $old['failed'], 'source' => $old['source']], $entryId);
            $totals = gc_recalc($krf, $sid);
            $krf->commit();
            foreach (['photo_path', 'warped_path'] as $f) {
                if ($old[$f]) {
                    gc_delete_photo($old[$f]);
                }
            }
            gc_ok(['totals' => $totals], 'Tray removed.');
        }

        /* ---------- Finish / reopen / cancel ---------- */
        case 'session_finish':
        case 'session_reopen':
        case 'session_cancel': {
            $sid = (int) gc_post('session_id');
            $krf->begin_transaction();
            $s = gc_row($krf, "SELECT * FROM krf_germination_session WHERE session_id = ? FOR UPDATE", 'i', [$sid]);
            if (!$s) {
                $krf->rollback();
                gc_fail('This check was not found.');
            }
            if ($action === 'session_finish') {
                if ($s['status'] !== 'Open') {
                    $krf->rollback();
                    gc_fail('Only an open check can be finished.');
                }
                $t = gc_recalc($krf, $sid);
                $bedInfo = gc_session_beds($krf, $s);
                if (!$bedInfo['all_done']) {
                    $left = [];
                    foreach ($bedInfo['beds'] as $b) {
                        if (!$b['done']) {
                            $left[] = gc_bed_label($b) . ' (' . $b['left'] . ' more)';
                        }
                    }
                    $krf->rollback();
                    gc_fail('Every bed needs at least ' . GC_MIN_PERCENT . '% of its trays. Still to scan: ' . implode(', ', array_slice($left, 0, 6))
                        . (count($left) > 6 ? ' and ' . (count($left) - 6) . ' more beds' : '') . '.');
                }
                gc_exec($krf, "UPDATE krf_germination_session SET status = 'Completed', completed_by = ?, completed_at = NOW() WHERE session_id = ?",
                    'si', [gc_user(), $sid]);
                gc_log($krf, $sid, 'FINISH', $t);
                $msg = 'Check finished.';
            } elseif ($action === 'session_reopen') {
                if ($s['status'] !== 'Completed') {
                    $krf->rollback();
                    gc_fail('Only a finished check can be reopened.');
                }
                $open = gc_row($krf, "SELECT session_no FROM krf_germination_session WHERE stockorder_no = ? AND roottype = ? AND status = 'Open'
                        AND session_id <> ? LIMIT 1", 'ssi', [$s['stockorder_no'], $s['roottype'], $sid]);
                if ($open) {
                    $krf->rollback();
                    gc_fail('Check ' . $open['session_no'] . ' of this order is open. Finish or cancel it first.');
                }
                gc_exec($krf, "UPDATE krf_germination_session SET status = 'Open', completed_by = NULL, completed_at = NULL WHERE session_id = ?", 'i', [$sid]);
                gc_log($krf, $sid, 'REOPEN', null);
                $msg = 'Check reopened. You can change trays now.';
            } else {
                if ($s['status'] === 'Cancelled') {
                    $krf->rollback();
                    gc_fail('This check is already cancelled.');
                }
                $reason = mb_substr(gc_post('reason'), 0, 300);
                if ($reason === '') {
                    $krf->rollback();
                    gc_fail('Please write why this check is cancelled.');
                }
                gc_exec($krf, "UPDATE krf_germination_session SET status = 'Cancelled', remarks = CONCAT(COALESCE(remarks, ''),
                        IF(remarks IS NULL OR remarks = '', '', ' | '), ?) WHERE session_id = ?", 'si', ['Cancelled: ' . $reason, $sid]);
                gc_log($krf, $sid, 'CANCEL', ['reason' => $reason]);
                $msg = 'Check cancelled.';
            }
            $krf->commit();
            gc_ok(['session_id' => $sid], $msg);
        }

        /* ---------- History of a check ---------- */
        case 'session_log': {
            $sid = (int) gc_post('session_id');
            gc_ok(gc_rows($krf, "SELECT action, details, done_by, done_at FROM krf_germination_log WHERE session_id = ? ORDER BY log_id DESC",
                'i', [$sid]));
        }

        default:
            gc_fail('Unknown action.');
    }
} catch (Throwable $e) {
    if (isset($krf) && $krf instanceof mysqli) {
        try {
            $krf->rollback();
        } catch (Throwable $ignore) {
        }
    }
    error_log('[germination_check] ' . $action . ': ' . $e->getMessage());
    if ($e instanceof mysqli_sql_exception && (int) $e->getCode() === 1062) {
        gc_fail('This tray is already in this check.');
    }
    gc_fail('Something went wrong: ' . $e->getMessage());
}

/**
 * First list of boxes (items with x, y, width, height) anywhere in a Roboflow answer. Model answers have it at
 * "predictions"; Workflow answers nest it under outputs[0].<output name>(.predictions).
 */
function gc_rf_find_predictions($node, int $depth = 0): ?array
{
    if (!is_array($node) || $depth > 8) {
        return null;
    }
    if ($node && array_keys($node) === range(0, count($node) - 1)) {
        $first = $node[0];
        if (is_array($first) && isset($first['x'], $first['y'], $first['width'], $first['height'])) {
            return $node;
        }
    }
    if (isset($node['predictions']) && is_array($node['predictions']) && $node['predictions'] === []) {
        return [];
    }
    foreach ($node as $v) {
        $r = gc_rf_find_predictions($v, $depth + 1);
        if ($r !== null) {
            return $r;
        }
    }
    return null;
}

/**
 * Insert a new check (session) of an order + part. Call inside a transaction, after making sure no check of it is open.
 */
function gc_insert_session(mysqli $krf, string $order, string $part, array $st, string $date, string $remarks): array
{
    $n = gc_row($krf, "SELECT COUNT(*) c FROM krf_germination_session WHERE stockorder_no = ? AND roottype = ? AND status <> 'Cancelled'",
        'ss', [$order, $part]);
    $checkNo = ((int) $n['c']) + 1;
    $tmp = 'TMP-' . bin2hex(random_bytes(6));
    gc_exec($krf, "INSERT INTO krf_germination_session (session_no, check_no, stockorder_no, psono, projectid, productid, product_name,
            roottype, sowing_date, check_date, total_trays, total_cavities_sown, min_percent, min_trays, remarks, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
        'sississsssiidiss', [$tmp, $checkNo, $order, $st['psono'], $st['projectid'] !== null ? (int) $st['projectid'] : null,
            $st['productid'], $st['product_name'], $part, $st['sowing_date'], $date, $st['trays'], $st['cavities'],
            (float) GC_MIN_PERCENT, $st['min_trays'], $remarks !== '' ? $remarks : null, gc_user()]);
    $sid = (int) $krf->insert_id;
    $no = 'GC-' . str_pad((string) $sid, 6, '0', STR_PAD_LEFT);
    gc_exec($krf, "UPDATE krf_germination_session SET session_no = ? WHERE session_id = ?", 'si', [$no, $sid]);
    gc_log($krf, $sid, 'START', ['order' => $order, 'part' => $part, 'trays' => $st['trays'], 'min_trays' => $st['min_trays'], 'date' => $date]);
    return ['id' => $sid, 'no' => $no];
}

/**
 * Tray of the check's order + part with this QR. Returns ok=false with a message when it is not usable.
 */
function gc_find_tray(mysqli $krf, array $s, string $qr, int $sid, int $entryId, bool $checkVerified = true): array
{
    $t = gc_row($krf, "SELECT sowingplantid, trayid, traycavity, sowing_date, status, bed_no, polyhouseid
            FROM krf_polyhouse_sowingplant_details WHERE stockorder_no = ? AND roottype = ? AND barcode = ? ORDER BY sowingplantid DESC LIMIT 1",
        'sss', [$s['stockorder_no'], $s['roottype'], $qr]);
    if (!$t) {
        $other = gc_row($krf, "SELECT stockorder_no, roottype FROM krf_polyhouse_sowingplant_details WHERE barcode = ? ORDER BY sowingplantid DESC LIMIT 1",
            's', [$qr]);
        $msg = $other
            ? 'Tray ' . $qr . ' belongs to order ' . $other['stockorder_no'] . ' (' . ($other['roottype'] === 'Root' ? 'Rootstock' : 'Scion') . ' tray), not to this check.'
            : 'Tray ' . $qr . ' was not found.';
        return ['ok' => false, 'message' => $msg];
    }
    if ($t['status'] === 'Removed') {
        return ['ok' => false, 'message' => 'Tray ' . $qr . ' is marked as removed.'];
    }
    $ver = $checkVerified ? gc_tray_bed_verified($krf, (int) $t['sowingplantid'], $qr, gc_bed_text($krf, $t['polyhouseid'], $t['bed_no'])) : ['ok' => true];
    if (!$ver['ok']) {
        return ['ok' => false, 'message' => $ver['message']];
    }
    $dup = gc_row($krf, "SELECT entry_id FROM krf_germination_session_tray WHERE session_id = ? AND tray_qr = ? AND entry_id <> ?",
        'isi', [$sid, $qr, $entryId]);
    if ($dup) {
        return ['ok' => false, 'message' => 'Tray ' . $qr . ' is already in this check.'];
    }
    return ['ok' => true, 'sowingplantid' => (int) $t['sowingplantid'], 'trayid' => (int) $t['trayid'],
        'traycavity' => (int) $t['traycavity'], 'sowing_date' => $t['sowing_date'], 'bed_no' => $t['bed_no'], 'status' => $t['status'],
        'polyhouseid' => (int) $t['polyhouseid']];
}

/** Save an uploaded tray photo under uploads/YYYY/MM/. Only real JPEG / PNG / WEBP images. */
function gc_save_photo(array $file, int $sid): array
{
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'message' => 'The photo could not be uploaded. Please try again.'];
    }
    if ($file['size'] > GC_MAX_PHOTO_BYTES) {
        return ['ok' => false, 'message' => 'The photo is too large (max 8 MB).'];
    }
    $info = @getimagesize($file['tmp_name']);
    $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
    if (!$info || !$ext) {
        return ['ok' => false, 'message' => 'Please upload a photo (JPG, PNG or WEBP).'];
    }
    $rel = 'uploads/' . date('Y') . '/' . date('m');
    $dir = dirname(__DIR__) . '/' . $rel;
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return ['ok' => false, 'message' => 'The photo folder could not be created on the server.'];
    }
    $name = 'gc' . $sid . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        return ['ok' => false, 'message' => 'The photo could not be saved on the server.'];
    }
    return ['ok' => true, 'path' => $rel . '/' . $name];
}

function gc_delete_photo(string $rel)
{
    if (!preg_match('#^uploads/\d{4}/\d{2}/[A-Za-z0-9_]+\.(jpg|png|webp)$#', $rel)) {
        return;
    }
    $full = dirname(__DIR__) . '/' . $rel;
    if (is_file($full)) {
        @unlink($full);
    }
}
