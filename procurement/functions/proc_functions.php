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

    /** GST rates an HSN can have (old and new GST slabs). */
    function proc_gst_rates(): array
    {
        return [0.0, 0.1, 0.25, 1.0, 1.5, 3.0, 5.0, 6.0, 7.5, 12.0, 18.0, 28.0, 40.0];
    }

    /** GST state codes and names (first two digits of a GSTIN). */
    function proc_gst_states(): array
    {
        return ['01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand',
            '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim',
            '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya',
            '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh',
            '24' => 'Gujarat', '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa',
            '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry', '35' => 'Andaman and Nicobar Islands',
            '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh'];
    }

    /** Our own GST details (saved on the HSN Master page): gstin, state_code, state. State defaults to PROC_COMPANY_STATE_CODE. */
    function proc_company_gst(mysqli $krf): array
    {
        $v = [];
        foreach (proc_rows($krf, "SELECT name, value FROM proc_settings WHERE name IN ('company_gstin', 'company_state_code')") as $r) {
            $v[$r['name']] = (string) $r['value'];
        }
        $code = ($v['company_state_code'] ?? '') !== '' ? $v['company_state_code'] : PROC_COMPANY_STATE_CODE;
        $states = proc_gst_states();
        return ['gstin' => $v['company_gstin'] ?? '', 'state_code' => $code, 'state' => $states[$code] ?? ''];
    }

    /**
     * Put items (and seeds: their stock items) in an HSN, or take them out ($hsn = null).
     * Also fills the old item columns hsn_code / tax_percent / igst / cgst / sgst that older modules read.
     * $hsn: a proc_hsn row (hsn_id, hsn_code, gst_rate). Returns how many items changed.
     */
    function proc_hsn_apply(mysqli $krf, array $itemIds, ?array $hsn): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $itemIds), function ($i) { return $i > 0; })));
        if (!$ids) {
            return 0;
        }
        $hid = $hsn ? (int) $hsn['hsn_id'] : null;
        $code = $hsn ? (string) $hsn['hsn_code'] : '';
        $rate = $hsn ? (float) $hsn['gst_rate'] : 0.0;
        $half = round($rate / 2, 2);
        $n = 0;
        foreach (array_chunk($ids, 200) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = proc_exec($krf,
                "UPDATE inventory_purchase_item_master SET hsn_id = ?, hsn_code = ?, tax_percent = ?, igst = ?, cgst = ?, sgst = ?
                 WHERE item_id IN ({$in})",
                'isdddd' . str_repeat('i', count($chunk)), array_merge([$hid, $code, $rate, $rate, $half, $half], $chunk));
            $n += $stmt->affected_rows;
            $stmt->close();
        }
        return $n;
    }

    /** Amount in words, Indian system (lakh, crore). */
    function proc_words(float $amount): string
    {
        $n = (int) round($amount);
        if ($n === 0) {
            return 'Zero';
        }
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen',
            'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        $two = function ($x) use ($ones, $tens) {
            return $x < 20 ? $ones[$x] : trim($tens[intdiv($x, 10)] . ' ' . $ones[$x % 10]);
        };
        $three = function ($x) use ($ones, $two) {
            $h = intdiv($x, 100);
            $r = $x % 100;
            return trim(($h ? $ones[$h] . ' Hundred ' : '') . ($r ? $two($r) : ''));
        };
        $parts = [];
        foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand']] as [$div, $label]) {
            if ($n >= $div) {
                $parts[] = ($div === 10000000 ? proc_words((float) intdiv($n, $div)) : $two(intdiv($n, $div))) . ' ' . $label;
                $n %= $div;
            }
        }
        if ($n) {
            $parts[] = $three($n);
        }
        return trim(implode(' ', $parts));
    }

    /** Amount in words with paise: "One Thousand One Hundred Eighty Rupees and Fifty Paise". */
    function proc_amount_words(float $amount): string
    {
        $r = (int) floor(round($amount, 2));
        $p = (int) round((round($amount, 2) - $r) * 100);
        return 'Rupees ' . proc_words((float) $r) . ($p ? ' and ' . proc_words((float) $p) . ' Paise' : '') . ' only';
    }

    /**
     * HSN-wise tax summary (like the table at the bottom of a Tally GST invoice).
     * $rows: [['hsn' => .., 'rate' => GST %, 'taxable' => value after discount, 'cgst' => .., 'sgst' => .., 'igst' => ..], ...]
     */
    function proc_hsn_summary_html(array $rows, bool $inter): string
    {
        $g = [];
        foreach ($rows as $r) {
            $key = ($r['hsn'] !== '' ? $r['hsn'] : '-') . '|' . (float) $r['rate'];
            if (!isset($g[$key])) {
                $g[$key] = ['hsn' => $r['hsn'] !== '' ? $r['hsn'] : '—', 'rate' => (float) $r['rate'], 'taxable' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0];
            }
            foreach (['taxable', 'cgst', 'sgst', 'igst'] as $f) {
                $g[$key][$f] = round($g[$key][$f] + (float) $r[$f], 2);
            }
        }
        if (!$g) {
            return '';
        }
        ksort($g);
        $tot = ['taxable' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0];
        $h = '<table class="table table-sm lines hsn-sum mb-2"><thead><tr><th>HSN</th><th class="num">Taxable value</th>';
        $h .= $inter ? '<th class="num">IGST %</th><th class="num">IGST</th>'
                     : '<th class="num">CGST %</th><th class="num">CGST</th><th class="num">SGST %</th><th class="num">SGST</th>';
        $h .= '<th class="num">Total tax</th></tr></thead><tbody>';
        foreach ($g as $r) {
            $tax = round($r['cgst'] + $r['sgst'] + $r['igst'], 2);
            $h .= '<tr><td>' . proc_h($r['hsn']) . '</td><td class="num">' . number_format($r['taxable'], 2) . '</td>';
            $h .= $inter ? '<td class="num">' . proc_qty($r['rate']) . '</td><td class="num">' . number_format($r['igst'], 2) . '</td>'
                         : '<td class="num">' . proc_qty($r['rate'] / 2) . '</td><td class="num">' . number_format($r['cgst'], 2) . '</td>'
                           . '<td class="num">' . proc_qty($r['rate'] / 2) . '</td><td class="num">' . number_format($r['sgst'], 2) . '</td>';
            $h .= '<td class="num">' . number_format($tax, 2) . '</td></tr>';
            foreach ($tot as $f => $v) {
                $tot[$f] = round($v + $r[$f], 2);
            }
        }
        $h .= '<tr class="font-weight-bold"><td>Total</td><td class="num">' . number_format($tot['taxable'], 2) . '</td>';
        $h .= $inter ? '<td></td><td class="num">' . number_format($tot['igst'], 2) . '</td>'
                     : '<td></td><td class="num">' . number_format($tot['cgst'], 2) . '</td><td></td><td class="num">' . number_format($tot['sgst'], 2) . '</td>';
        $h .= '<td class="num">' . number_format($tot['cgst'] + $tot['sgst'] + $tot['igst'], 2) . '</td></tr></tbody></table>';
        return $h;
    }

    /** CGST / SGST / IGST of a value at a GST rate (same rounding as proc_calc_line). */
    function proc_split_tax(float $taxable, float $rate, bool $inter): array
    {
        if ($inter) {
            return ['cgst' => 0.0, 'sgst' => 0.0, 'igst' => round($taxable * $rate / 100, 2)];
        }
        $half = round($taxable * $rate / 200, 2);
        return ['cgst' => $half, 'sgst' => $half, 'igst' => 0.0];
    }

    /** GST state code from a GSTIN (first two digits), or ''. */
    function proc_gst_state_code(string $gstin): string
    {
        $gstin = strtoupper(trim($gstin));
        return preg_match('/^(\d{2})[A-Z0-9]{13}$/', $gstin, $m) ? $m[1] : '';
    }

    /**
     * Latest price of every item, per its stock unit (rate / conversion), so the order form can fill the price.
     * Looks at goods receipts and purchase orders of this module AND of the old Purchase Order module
     * (inventory_purchase_*), and keeps the most recent one by date. On the same date a receipt wins over an
     * order (what was really paid). Cancelled orders and zero prices are skipped.
     * Returns [item_id => ['base_rate' => .., 'src' => 'received'|'ordered', 'doc' => .., 'date' => ..]]
     */
    function po_last_prices(mysqli $krf): array
    {
        $out = [];
        $take = function ($id, $baseRate, $src, $doc, $date) use (&$out) {
            $id = (int) $id;
            if ($id <= 0 || !($baseRate > 0)) { return; }
            $key = (string) $date . '|' . ($src === 'received' ? '1' : '0');
            if (!isset($out[$id]) || strcmp($key, $out[$id]['_key']) > 0) {
                $out[$id] = ['base_rate' => round($baseRate, 4), 'src' => $src, 'doc' => (string) $doc, 'date' => (string) $date, '_key' => $key];
            }
        };
        $conv = function ($c) { return (float) $c > 0 ? (float) $c : 1.0; };

        // This module: receipts, then orders (rows come newest first; $take keeps the newest per item)
        foreach (proc_rows($krf,
            "SELECT gi.item_id, gi.rate, gi.conversion_factor, g.grn_no, g.grn_date
             FROM proc_grn_items gi JOIN proc_grn g ON g.grn_id = gi.grn_id
             WHERE g.status = 'Posted' AND gi.accepted_qty > 0 AND gi.rate > 0
             ORDER BY g.grn_date DESC, g.grn_id DESC, gi.grn_item_id DESC") as $r) {
            $take($r['item_id'], (float) $r['rate'] / $conv($r['conversion_factor']), 'received', $r['grn_no'], $r['grn_date']);
        }
        foreach (proc_rows($krf,
            "SELECT pi.item_id, pi.rate, pi.conversion_factor, p.po_no, p.po_date
             FROM proc_po_items pi JOIN proc_po p ON p.po_id = pi.po_id
             WHERE p.status <> 'Cancelled' AND pi.rate > 0
             ORDER BY p.po_date DESC, p.po_id DESC, pi.po_item_id DESC") as $r) {
            $take($r['item_id'], (float) $r['rate'] / $conv($r['conversion_factor']), 'ordered', $r['po_no'], $r['po_date']);
        }

        // Old Purchase Order module (seed_id there = item_id). Its prices are per stock unit (uom_mode BASE),
        // else per purchase unit (divide by the conversion). Skipped quietly if those tables are not there.
        try {
            foreach (proc_rows($krf,
                "SELECT ri.item_id, ri.unit_price, oi.uom_mode, oi.conversion_factor, r.invoice_no, o.po_number, r.received_date
                 FROM inventory_purchase_receipt_items ri
                 JOIN inventory_purchase_receipts r ON r.receipt_id = ri.receipt_id
                 LEFT JOIN inventory_purchase_orders o ON o.po_id = r.po_id
                 LEFT JOIN inventory_purchase_order_items oi ON oi.po_id = r.po_id AND oi.seed_id = ri.item_id
                 WHERE ri.unit_price > 0 AND ri.quantity > 0") as $r) {
                $c = ($r['uom_mode'] ?? 'BASE') === 'BASE' ? 1.0 : $conv($r['conversion_factor']);
                $doc = trim((string) ($r['po_number'] ?: $r['invoice_no']));
                $take($r['item_id'], (float) $r['unit_price'] / $c, 'received', $doc, substr((string) $r['received_date'], 0, 10));
            }
            foreach (proc_rows($krf,
                "SELECT oi.seed_id AS item_id, oi.unit_price, oi.uom_mode, oi.conversion_factor, o.po_number, o.po_date
                 FROM inventory_purchase_order_items oi JOIN inventory_purchase_orders o ON o.po_id = oi.po_id
                 WHERE o.status <> 'Cancelled' AND oi.unit_price > 0") as $r) {
                $c = ($r['uom_mode'] ?? 'BASE') === 'BASE' ? 1.0 : $conv($r['conversion_factor']);
                $take($r['item_id'], (float) $r['unit_price'] / $c, 'ordered', $r['po_number'], substr((string) $r['po_date'], 0, 10));
            }
        } catch (Throwable $e) {
            // old module tables missing on this server: use this module's prices only
        }

        foreach ($out as &$v) { unset($v['_key']); }
        unset($v);
        return $out;
    }
}
