<?php
/**
 * Procurement module: shared helpers.
 *
 * Connections (from connection.php):
 *   $krfconn -> karjeefarm      (proc_* tables, items, stock)
 *   $mconn   -> krf_accounting  (supplier_authorizedperson, tbl_payto_master)
 *   $hrmconn -> hrmplus         (hrm_AttendanceLocationMaster)
 */

if (!defined('PROC_COMPANY_STATE_CODE')) {
    /** GST state code of Karjee Farms (22 = Chhattisgarh). A vendor from another state is charged IGST. */
    define('PROC_COMPANY_STATE_CODE', '22');
    define('PROC_COMPANY_STATE', 'Chhattisgarh');
}

if (!function_exists('proc_json')) {

    /** Send a JSON reply and stop. */
    function proc_json(array $data, int $httpCode = 200)
    {
        if (ob_get_length()) {
            ob_clean();
        }
        http_response_code($httpCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data);
        exit;
    }

    function proc_ok($data = [], string $message = '')
    {
        proc_json(['status' => 'success', 'message' => $message, 'data' => $data]);
    }

    function proc_fail(string $message, int $httpCode = 200)
    {
        proc_json(['status' => 'error', 'message' => $message], $httpCode);
    }

    /** Ajax files call this first: the user must be logged in (same check as header.php). */
    function proc_require_login()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!isset($_SESSION['sessionid']) || $_SESSION['sessionid'] !== session_id()) {
            proc_fail('Your session has expired. Please log in again.', 401);
        }
    }

    /** Name of the logged-in user, for created_by / done_by. */
    function proc_user(): string
    {
        $name = $_SESSION['loginname'] ?? '';
        if ($name === '' && isset($_SESSION['loginid'])) {
            $name = 'ID ' . $_SESSION['loginid'];
        }
        return $name !== '' ? $name : 'SYSTEM';
    }

    /**
     * Login id for old INT(11) "created_by" columns. Login ids can be 10 digit mobile numbers,
     * which do not fit in INT(11), so those are stored as NULL (the name is in proc_history).
     */
    function proc_user_int()
    {
        $id = $_SESSION['loginid'] ?? '';
        return (ctype_digit((string) $id) && (int) $id <= 2147483647) ? (int) $id : null;
    }

    function proc_post(string $key, $default = '')
    {
        if (!isset($_POST[$key])) {
            return $default;
        }
        return is_string($_POST[$key]) ? trim($_POST[$key]) : $_POST[$key];
    }

    /** Run a prepared statement. Returns the statement, or throws. */
    function proc_exec(mysqli $db, string $sql, string $types = '', array $params = [])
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

    /** All rows of a SELECT as associative arrays. */
    function proc_rows(mysqli $db, string $sql, string $types = '', array $params = []): array
    {
        $stmt = proc_exec($db, $sql, $types, $params);
        $res = $stmt->get_result();
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();
        return $rows;
    }

    function proc_row(mysqli $db, string $sql, string $types = '', array $params = [])
    {
        $rows = proc_rows($db, $sql, $types, $params);
        return $rows[0] ?? null;
    }

    /** Financial year label for a date, April to March: 2026-11-21 -> "26-27". */
    function proc_fin_year(string $date = ''): string
    {
        $ts = $date !== '' ? strtotime($date) : time();
        $y = (int) date('Y', $ts);
        $m = (int) date('n', $ts);
        $start = $m >= 4 ? $y : $y - 1;
        return substr((string) $start, 2) . '-' . substr((string) ($start + 1), 2);
    }

    /**
     * Next document number, e.g. PO/26-27/0001.
     * Must be called inside a transaction: the series row is locked until commit,
     * so two users never get the same number.
     */
    function proc_next_doc_no(mysqli $krf, string $docType, string $date = ''): string
    {
        $fy = proc_fin_year($date);
        proc_exec($krf, "INSERT IGNORE INTO proc_doc_series (doc_type, fin_year, prefix, last_no) VALUES (?, ?, ?, 0)",
            'sss', [$docType, $fy, $docType]);
        $row = proc_row($krf, "SELECT prefix, last_no FROM proc_doc_series WHERE doc_type = ? AND fin_year = ? FOR UPDATE",
            'ss', [$docType, $fy]);
        $next = ((int) $row['last_no']) + 1;
        proc_exec($krf, "UPDATE proc_doc_series SET last_no = ? WHERE doc_type = ? AND fin_year = ?",
            'iss', [$next, $docType, $fy]);
        return $row['prefix'] . '/' . $fy . '/' . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /** Write one history row. */
    function proc_history(mysqli $krf, string $docType, $docId, $docNo, string $action, string $details = '', $poId = null)
    {
        $user = proc_user();
        $docId = (int) $docId;
        $docNo = (string) $docNo;
        $poId = $poId !== null ? (int) $poId : null;
        proc_exec($krf,
            "INSERT INTO proc_history (doc_type, doc_id, doc_no, po_id, action, details, done_by, done_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            'sisisss', [$docType, $docId, $docNo, $poId, $action, $details, $user]);
    }

    /** HTML-escape for output. */
    function proc_h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Amounts of one line (PO, GRN or return), rounded to paise.
     * gross = qty x rate, then discount %, then GST on the taxable value:
     * CGST + SGST (half each) when $inter is false, IGST when true.
     */
    function proc_calc_line(float $qty, float $rate, float $discPct, float $gstPct, bool $inter): array
    {
        $gross = round($qty * $rate, 2);
        $disc = round($gross * $discPct / 100, 2);
        $taxable = round($gross - $disc, 2);
        if ($inter) {
            $igst = round($taxable * $gstPct / 100, 2);
            $cgst = $sgst = 0.0;
        } else {
            $cgst = round($taxable * $gstPct / 200, 2);
            $sgst = $cgst;
            $igst = 0.0;
        }
        $gst = round($cgst + $sgst + $igst, 2);
        return ['gross' => $gross, 'disc' => $disc, 'taxable' => $taxable, 'cgst' => $cgst, 'sgst' => $sgst,
            'igst' => $igst, 'gst' => $gst, 'total' => round($taxable + $gst, 2)];
    }

    /**
     * Add (positive) or take out (negative) stock of an item at a location, and log it.
     * Same tables as the old purchaseorder module: inventory_stock_location is keyed by (seed_id, location_id)
     * and its seed_id column holds the item_id. Taking out more than is in stock throws.
     */
    function proc_stock_move(mysqli $krf, int $itemId, int $locationId, float $qty, string $refType, int $refId, string $notes)
    {
        if ($qty == 0.0) {
            return;
        }
        if ($qty < 0) {
            $cur = proc_row($krf, "SELECT quantity FROM inventory_stock_location WHERE seed_id = ? AND location_id = ? FOR UPDATE",
                'ii', [$itemId, $locationId]);
            $have = $cur ? (float) $cur['quantity'] : 0.0;
            if ($have + $qty < -0.0005) {
                $name = proc_row($krf, "SELECT item_name FROM inventory_purchase_item_master WHERE item_id = ?", 'i', [$itemId]);
                throw new Exception('Not enough stock of ' . trim($name['item_name'] ?? ('item ' . $itemId)) . ' at this location: '
                    . rtrim(rtrim(number_format($have, 3, '.', ''), '0'), '.') . ' in stock, '
                    . rtrim(rtrim(number_format(-$qty, 3, '.', ''), '0'), '.') . ' needed.');
            }
        }
        proc_exec($krf,
            "INSERT INTO inventory_stock_location (item_id, seed_id, location_id, quantity) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity), item_id = VALUES(item_id)",
            'iiid', [$itemId, $itemId, $locationId, $qty]);
        proc_exec($krf,
            "INSERT INTO inventory_transactions_log (item_id, seed_id, location_id, qty_change, trans_type, reference_type, reference_id, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            'iiidssis', [$itemId, $itemId, $locationId, $qty, $qty > 0 ? 'IN' : 'OUT', $refType, $refId, $notes]);
    }

    /**
     * Status a PO should have from its lines: Approved (nothing received), Partial or Received. Closed/Cancelled are kept.
     * received_qty counts accepted goods only. A purchase return does not reopen the PO (it is settled by debit note).
     */
    function proc_po_refresh_status(mysqli $krf, int $poId): string
    {
        $po = proc_row($krf, "SELECT status FROM proc_po WHERE po_id = ? FOR UPDATE", 'i', [$poId]);
        if (!$po || in_array($po['status'], ['Closed', 'Cancelled', 'Draft'], true)) {
            return $po['status'] ?? '';
        }
        $r = proc_row($krf,
            "SELECT SUM(received_qty > 0) AS any_rec, SUM(received_qty < qty - 0.0005) AS pending
             FROM proc_po_items WHERE po_id = ?", 'i', [$poId]);
        $new = (int) $r['pending'] === 0 ? 'Received' : ((int) $r['any_rec'] > 0 ? 'Partial' : 'Approved');
        if ($new !== $po['status']) {
            proc_exec($krf, "UPDATE proc_po SET status = ? WHERE po_id = ?", 'si', [$new, $poId]);
        }
        return $new;
    }

    /** Locations [sno => name] from hrmplus.hrm_AttendanceLocationMaster (the same list the old module uses). */
    /** Location codes used by production (e.g. LOC6905e0fd5ab05) => location sno, from the same location list. */
    function proc_location_codes(mysqli $hrm): array
    {
        $out = [];
        foreach (proc_rows($hrm, "SELECT sno, LocationId FROM hrm_AttendanceLocationMaster WHERE IFNULL(LocationId, '') <> ''") as $r) {
            $out[(string) $r['LocationId']] = (int) $r['sno'];
        }
        return $out;
    }

    function proc_locations(mysqli $hrm): array
    {
        $out = [];
        foreach (proc_rows($hrm, "SELECT sno, LocationName FROM hrm_AttendanceLocationMaster ORDER BY LocationName") as $r) {
            $out[(int) $r['sno']] = $r['LocationName'];
        }
        return $out;
    }

    /** Status shown to people (same words as Proc.STATUS_TEXT in proc_common.js). */
    function proc_status_text(string $status): string
    {
        $map = ['Partial' => 'Partly received', 'Closed' => 'Completed', 'Posted' => 'Done', 'Active' => 'In use', 'Inactive' => 'Not in use'];
        return $map[$status] ?? $status;
    }

    /** 12.500 -> "12.5", 3.000 -> "3" */
    function proc_qty($n): string
    {
        $s = number_format((float) $n, 3, '.', '');
        return rtrim(rtrim($s, '0'), '.');
    }

    /** Path of a file inside procurement/ with ?v=<modified time>, so browsers pick up changes. */
    function proc_asset(string $relPath): string
    {
        $full = dirname(__DIR__) . '/' . $relPath;
        $v = is_file($full) ? filemtime($full) : time();
        return proc_h($relPath . '?v=' . $v);
    }

    /** GST state code from a GSTIN (first two digits), or ''. */
    function proc_gst_state_code(string $gstin): string
    {
        $gstin = strtoupper(trim($gstin));
        return preg_match('/^(\d{2})[A-Z0-9]{13}$/', $gstin, $m) ? $m[1] : '';
    }
}
