<?php
/*
 * Shared helpers for the Inventory Management System (purchaseorder/).
 *
 * Item id vs seed id (2026-12-06):
 *   item_id = inventory_purchase_item_master.item_id  -> what we buy and keep in stock
 *   seed_id = seed_master.SeedID                       -> only for seed items (item_master.seed_id)
 *   Stock (inventory_stock_location), the stock log, receipt lines, order lines and
 *   transfer lines (master_item_id) are all keyed on item_id. seed_id is extra information.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/seed_link.php';   // seeds and their packs (po_item_for_seed)

function po_logged_in(): bool
{
    return isset($_SESSION['sessionid']) && $_SESSION['sessionid'] === session_id();
}

/** For JSON endpoints: stop with a JSON error when the user is not logged in. */
function po_require_login_json(): void
{
    if (po_logged_in()) {
        return;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(401);
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Your session has expired. Please log in again.']);
    exit;
}

/** For pages: send the whole window to the login page when the user is not logged in. */
function po_require_login_page(): void
{
    if (po_logged_in()) {
        return;
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $root = ($https ? 'https' : 'http') . '://' . $host;
    $prefix = ($host === 'localhost' || $host === '192.168.1.65') ? $root . '/krf_amanaccounting/' : $root . '/';
    echo "<script>top.location.href = " . json_encode($prefix . 'loginCell/index.php') . ";</script>";
    exit;
}

/** Name of the logged-in user, for created_by / received_by. */
function po_user(): string
{
    $name = trim((string)($_SESSION['loginname'] ?? ''));
    return $name !== '' ? $name : 'User';
}

/**
 * Run $work inside a transaction where every failed query throws, so a half-done
 * save is rolled back (connection.php turns mysqli errors off for the whole app).
 * $work returns the result array; on error the transaction is rolled back and an
 * error array is returned.
 */
function po_transaction(mysqli $conn, callable $work): array
{
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $conn->begin_transaction();
        $result = $work($conn);
        $conn->commit();
        return $result;
    } catch (Throwable $e) {
        try {
            $conn->rollback();
        } catch (Throwable $ignore) {
        }
        return ['status' => 'error', 'message' => $e->getMessage()];
    } finally {
        mysqli_report(MYSQLI_REPORT_OFF);
    }
}

/** Real seed id of an item (null when the item is not a seed). */
function po_seed_of_item(mysqli $conn, int $itemId): ?int
{
    if ($itemId <= 0) {
        return null;
    }
    $res = $conn->query("SELECT seed_id FROM inventory_purchase_item_master WHERE item_id = $itemId");
    $row = $res ? $res->fetch_assoc() : null;
    $sid = $row ? trim((string)$row['seed_id']) : '';
    return (ctype_digit($sid) && (int)$sid > 0) ? (int)$sid : null;
}

/**
 * Item master row (pack) for a seed: its main pack, else an Active pack, else any pack.
 * When the seed has no pack yet, one is made from seed_master (name, category, sub
 * category, price, seeds per packet, weight) so it can be ordered, received and kept in
 * stock, but only when the seed's category is a Seed category (sql/05).
 * Returns the item_id, or 0 when the seed is unknown or cannot have a pack.
 */
function po_item_for_seed(mysqli $conn, int $seedId, bool $create = true): int
{
    if ($seedId <= 0) {
        return 0;
    }
    $sid = $conn->real_escape_string((string)$seedId);
    $res = $conn->query("SELECT item_id FROM inventory_purchase_item_master
                         WHERE seed_id = '$sid'
                         ORDER BY is_main_pack DESC, (status = 'Active') DESC, item_id ASC LIMIT 1");
    if ($res && ($row = $res->fetch_assoc())) {
        return (int)$row['item_id'];
    }
    if (!$create) {
        return 0;
    }
    // first pack (main pack) of the seed, only in a Seed category (else 0)
    return po_seed_make_main_pack($conn, $seedId, 'Made automatically from the seed master for a demand order.');
}

/** Location names from hrmplus (sno => name). */
function po_location_map(): array
{
    static $map = null;
    if ($map !== null) {
        return $map;
    }
    $map = [];
    $hrm = (isset($GLOBALS['hrmconn']) && ($GLOBALS['hrmconn'] instanceof mysqli)) ? $GLOBALS['hrmconn'] : null;
    if ($hrm) {
        $res = @$hrm->query("SELECT sno, LocationName FROM hrm_AttendanceLocationMaster");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $map[$r['sno']] = $r['LocationName'];
            }
        }
    }
    return $map;
}

/** Add (or take away, with a negative qty) stock of an item at a location and write the log row. */
function po_move_stock(mysqli $conn, int $itemId, int $locationId, float $qty, string $transType, string $refType, int $refId, string $notes): void
{
    $seedId = po_seed_of_item($conn, $itemId);
    $stmt = $conn->prepare("INSERT INTO inventory_stock_location (item_id, seed_id, location_id, quantity)
                            VALUES (?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity), seed_id = VALUES(seed_id)");
    $stmt->bind_param('iiid', $itemId, $seedId, $locationId, $qty);
    $stmt->execute();
    $stmt->close();

    $log = $conn->prepare("INSERT INTO inventory_transactions_log
        (item_id, seed_id, location_id, qty_change, trans_type, reference_type, reference_id, notes)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $log->bind_param('iiidssis', $itemId, $seedId, $locationId, $qty, $transType, $refType, $refId, $notes);
    $log->execute();
    $log->close();
}

/** Stock of one item at one location (locks the row when $forUpdate). */
function po_stock_qty(mysqli $conn, int $itemId, int $locationId, bool $forUpdate = false): float
{
    $sql = "SELECT quantity FROM inventory_stock_location WHERE item_id = $itemId AND location_id = $locationId" . ($forUpdate ? " FOR UPDATE" : "");
    $res = $conn->query($sql);
    $row = $res ? $res->fetch_assoc() : null;
    return $row ? (float)$row['quantity'] : 0.0;
}

/** Next order number PO-YYYY-NNNN for the year of $poDate (highest number of that year + 1). */
function po_next_number(mysqli $conn, string $poDate): string
{
    $year = date('Y', strtotime($poDate ?: 'now'));
    $res = $conn->query("SELECT MAX(CAST(SUBSTRING(po_number, 9) AS UNSIGNED)) AS n
                         FROM inventory_purchase_orders WHERE po_number REGEXP '^PO-$year-[0-9]+$'");
    $n = ($res && ($row = $res->fetch_assoc())) ? (int)$row['n'] : 0;
    return 'PO-' . $year . '-' . str_pad((string)($n + 1), 4, '0', STR_PAD_LEFT);
}

/* ---------- GST split by state (Tally: the rate is on the item, the split on the voucher) ---------- */

/** Company GSTIN, as printed on the purchase order PDF. Its first two digits are the state code. */
const PO_COMPANY_GSTIN = '22BWJPG1381G1ZU';

function po_company_state_code(): string
{
    return substr(PO_COMPANY_GSTIN, 0, 2);
}

/** State code (first two digits) of a valid GSTIN, else ''. */
function po_gstin_state(?string $gstin): string
{
    $g = strtoupper(trim((string)$gstin));
    return preg_match('/^[0-9]{2}[A-Z0-9]{13}$/', $g) ? substr($g, 0, 2) : '';
}

/**
 * State code of a vendor from its GSTIN: manual orders use krf_accounting.supplier_authorizedperson
 * (paytoid), demand orders karjeefarm.vendor_master (VendorID). '' when unknown.
 */
function po_vendor_state_code(string $vendorId): string
{
    static $cache = [];
    if ($vendorId === '') {
        return '';
    }
    if (array_key_exists($vendorId, $cache)) {
        return $cache[$vendorId];
    }
    $state = '';
    $acc = (isset($GLOBALS['conn']) && ($GLOBALS['conn'] instanceof mysqli)) ? $GLOBALS['conn'] : null;
    $krf = (isset($GLOBALS['krfconn']) && ($GLOBALS['krfconn'] instanceof mysqli)) ? $GLOBALS['krfconn'] : null;
    if ($acc) {
        $v = $acc->real_escape_string($vendorId);
        $r = @$acc->query("SELECT gstno FROM supplier_authorizedperson WHERE paytoid = '$v' LIMIT 1");
        if ($r && ($row = $r->fetch_assoc())) {
            $state = po_gstin_state($row['gstno'] ?? '');
        }
    }
    if ($state === '' && $krf) {
        $v = $krf->real_escape_string($vendorId);
        $r = @$krf->query("SELECT GSTNo FROM vendor_master WHERE VendorID = '$v' LIMIT 1");
        if ($r && ($row = $r->fetch_assoc())) {
            $state = po_gstin_state($row['GSTNo'] ?? '');
        }
    }
    return $cache[$vendorId] = $state;
}

/**
 * [cgst %, sgst %, igst %] for a GST rate: vendor in another state -> IGST, otherwise
 * (same state, or vendor without GSTIN) -> CGST + SGST, half each.
 */
function po_gst_split(float $rate, string $vendorState): array
{
    if ($rate <= 0) {
        return [0.0, 0.0, 0.0];
    }
    if ($vendorState !== '' && $vendorState !== po_company_state_code()) {
        return [0.0, 0.0, $rate];
    }
    $half = round($rate / 2, 3);
    return [$half, $half, 0.0];
}

/** 12.500 -> "12.5", 10.000 -> "10" (quantities and factors for display). */
function po_fmt_qty($n): string
{
    $s = number_format((float)$n, 4, '.', '');
    $s = rtrim(rtrim($s, '0'), '.');
    return ($s === '' || $s === '-0') ? '0' : $s;
}
