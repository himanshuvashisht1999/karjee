<?php
/**
 * Polyhouse Location Errors (page polyhousetracking/data_errors.php, not in the menu).
 *   list         : tray rows in krf_polyhouse_plant_details whose location is wrong for their polyhouse
 *                  (location does not match the polyhouse master, location empty, or location not in the location master),
 *                  grouped by location + polyhouse + bed + order + product + status.
 *   trays        : the tray rows (QR codes) of one group.
 *   fix_location : set the location of one group's trays to the polyhouse's location.
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 2) . '/connection.php';

function de_json(array $data, int $code = 200): void
{
    while (ob_get_level() > 0) ob_end_clean();
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['sessionid']) || $_SESSION['sessionid'] !== session_id()) {
    de_json(['ok' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
}

/** @var mysqli $krfconn */
/** @var mysqli $hrmconn */
$projectid = (int)($_SESSION['projectid'] ?? 17);
if ($projectid <= 0) $projectid = 17;
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Trays in these statuses are no longer in the polyhouse. Skipped unless "All rows" is chosen.
const DE_DONE_STATUSES = ['Final Dispatch', 'Removed', 'Remove After Over Age', 'Empty After Shifting', 'Empty After Grafting', 'Tray Dead'];

function de_rows(mysqli $db, string $sql, string $types = '', array $params = []): array
{
    $stmt = $db->prepare($sql);
    if (!$stmt) throw new RuntimeException('Query could not be prepared: ' . $db->error);
    try {
        if ($types !== '') $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) throw new RuntimeException('Query failed: ' . $stmt->error);
        $res = $stmt->get_result();
        return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    } finally {
        $stmt->close();
    }
}

function de_exec(mysqli $db, string $sql, string $types, array $params): int
{
    $stmt = $db->prepare($sql);
    if (!$stmt) throw new RuntimeException('Query could not be prepared: ' . $db->error);
    try {
        $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) throw new RuntimeException('Query failed: ' . $stmt->error);
        return $stmt->affected_rows;
    } finally {
        $stmt->close();
    }
}

/** Common WHERE for tray rows: live rows of this project, optionally only trays still in the polyhouse. */
function de_scope_sql(bool $all): string
{
    $sql = " p.projectid = ? AND (p.tedit IS NULL OR p.tedit = '') ";
    if (!$all) {
        $in = "'" . implode("','", DE_DONE_STATUSES) . "'";
        $sql .= " AND IFNULL(p.status,'') NOT IN ($in) AND IFNULL(p.workingstatus,'') NOT IN ($in) ";
    }
    return $sql;
}

/** WHERE part (and params) that picks exactly the rows of one group. */
function de_group_where(array $k): array
{
    return [
        " AND IFNULL(p.locationid,'') = ? AND IFNULL(p.polyhouseid,'') = ? AND TRIM(IFNULL(p.bed_no,'')) = ?
          AND IFNULL(p.stockorder_no,'') = ? AND IFNULL(p.productid,'') = ? AND IFNULL(p.status,'') = ? ",
        'ssssss',
        [$k['locationid'], $k['polyhouseid'], $k['bed'], $k['so'], $k['productid'], $k['status']],
    ];
}

/** Active polyhouses of the project: id => name, location. */
function de_polyhouses(mysqli $db, int $pid): array
{
    $out = [];
    foreach (de_rows($db,
        "SELECT polyhouseid, polyhousename, locationid FROM krf_polyhouse_master
         WHERE projectid = ? AND status = 'Active' AND (tedit IS NULL OR tedit = '')",
        'i', [$pid]) as $r) {
        $out[(string)$r['polyhouseid']] = ['name' => (string)$r['polyhousename'], 'location' => (string)$r['locationid']];
    }
    return $out;
}

function de_locations(mysqli $hrm, int $pid): array
{
    $out = [];
    foreach (de_rows($hrm, "SELECT locationid, locationname FROM hrm_AttendanceLocationMaster WHERE projectid = ?",
        's', [(string)$pid]) as $r) {
        $out[(string)$r['locationid']] = (string)$r['locationname'];
    }
    return $out;
}

function de_list(mysqli $db, mysqli $hrm, int $pid, bool $all): array
{
    $ph = de_polyhouses($db, $pid);
    $loc = de_locations($hrm, $pid);

    $groups = de_rows($db,
        "SELECT IFNULL(p.locationid,'') AS locationid, IFNULL(p.polyhouseid,'') AS polyhouseid,
                TRIM(IFNULL(p.bed_no,'')) AS bed, IFNULL(p.stockorder_no,'') AS so, IFNULL(p.productid,'') AS productid,
                MAX(p.productname) AS productname, IFNULL(p.status,'') AS status,
                COUNT(*) AS trays, MAX(IFNULL(p.updated_at, p.created_at)) AS changed_at
         FROM krf_polyhouse_plant_details p
         WHERE " . de_scope_sql($all) . "
         GROUP BY IFNULL(p.locationid,''), IFNULL(p.polyhouseid,''), TRIM(IFNULL(p.bed_no,'')),
                  IFNULL(p.stockorder_no,''), IFNULL(p.productid,''), IFNULL(p.status,'')",
        'i', [$pid]);

    $rows = [];
    foreach ($groups as $g) {
        $phId = trim((string)$g['polyhouseid']);
        $locId = trim((string)$g['locationid']);
        $expectedLoc = $ph[$phId]['location'] ?? '';
        $errors = [];

        if ($locId === '') $errors[] = 'no_location';
        elseif (!isset($loc[$locId])) $errors[] = 'location_not_found';
        if ($locId !== '' && $expectedLoc !== '' && $locId !== $expectedLoc) $errors[] = 'location_mismatch';
        if (!$errors) continue;

        $rows[] = [
            'locationid'     => $locId,
            'location'       => $loc[$locId] ?? '',
            'polyhouseid'    => $phId,
            'polyhouse'      => $ph[$phId]['name'] ?? '',
            'expected_locid' => $expectedLoc,
            'expected_loc'   => $expectedLoc !== '' ? ($loc[$expectedLoc] ?? $expectedLoc) : '',
            'bed'            => (string)$g['bed'],
            'so'             => (string)$g['so'],
            'productid'      => (string)$g['productid'],
            'productname'    => (string)$g['productname'],
            'status'         => (string)$g['status'],
            'trays'          => (int)$g['trays'],
            'changed_at'     => $g['changed_at'],
            'errors'         => $errors,
        ];
    }

    usort($rows, function ($a, $b) {
        return strnatcasecmp($a['polyhouse'] ?: $a['polyhouseid'], $b['polyhouse'] ?: $b['polyhouseid'])
            ?: strnatcasecmp($a['bed'], $b['bed'])
            ?: strnatcasecmp($a['so'], $b['so'])
            ?: strcmp($a['status'], $b['status']);
    });
    return $rows;
}

/** Tray rows of one group (same keys as the list grouping). */
function de_trays(mysqli $db, int $pid, bool $all, array $k): array
{
    [$gw, $gt, $gp] = de_group_where($k);
    return de_rows($db,
        "SELECT p.polyhouseplantid AS id, p.barcode, p.tray_id, p.status, p.workingstatus,
                p.planted_date, p.created_at, p.created_by, p.updated_at, p.updated_by
         FROM krf_polyhouse_plant_details p
         WHERE " . de_scope_sql($all) . $gw . "
         ORDER BY p.polyhouseplantid
         LIMIT 3000",
        'i' . $gt, array_merge([$pid], $gp));
}

/** Set the location of the group's trays to the polyhouse's location. */
function de_fix_location(mysqli $db, mysqli $hrm, int $pid, bool $all, array $k, string $user): array
{
    $ph = de_polyhouses($db, $pid);
    if (!isset($ph[$k['polyhouseid']])) throw new RuntimeException('Polyhouse not found in the active master.');
    $newLoc = $ph[$k['polyhouseid']]['location'];
    if ($newLoc === '' || $newLoc === $k['locationid']) throw new RuntimeException('Location already matches the polyhouse.');
    $loc = de_locations($hrm, $pid);
    $note = ' [Data fix ' . date('d-m-Y H:i') . ': location ' . ($loc[$k['locationid']] ?? ($k['locationid'] ?: 'empty'))
          . ' to ' . ($loc[$newLoc] ?? $newLoc) . ' by ' . $user . ']';

    [$gw, $gt, $gp] = de_group_where($k);
    $n = de_exec($db,
        "UPDATE krf_polyhouse_plant_details p
         SET p.locationid = ?, p.remarks = CONCAT(IFNULL(p.remarks,''), ?), p.updated_at = NOW(), p.updated_by = ?
         WHERE " . de_scope_sql($all) . $gw,
        'sssi' . $gt, array_merge([$newLoc, $note, $user, $pid], $gp));
    return ['updated' => $n, 'message' => $n . ' trays moved to location ' . ($loc[$newLoc] ?? $newLoc) . '.'];
}

try {
    $all = (($_POST['scope'] ?? '') === 'all');
    if ($action === 'list') {
        de_json(['ok' => true, 'rows' => de_list($krfconn, $hrmconn, $projectid, $all)]);
    }

    $k = [];
    foreach (['locationid', 'polyhouseid', 'bed', 'so', 'productid', 'status'] as $f) {
        $k[$f] = trim((string)($_POST[$f] ?? ''));
    }
    if ($action === 'trays') {
        de_json(['ok' => true, 'rows' => de_trays($krfconn, $projectid, $all, $k)]);
    }
    if ($action === 'fix_location') {
        $user = trim((string)($_SESSION['loginname'] ?? $_SESSION['loginid'] ?? 'System'));
        if ($user === '') $user = 'System';
        de_json(['ok' => true] + de_fix_location($krfconn, $hrmconn, $projectid, $all, $k, $user));
    }
    de_json(['ok' => false, 'message' => 'Unknown action.'], 400);
} catch (Throwable $e) {
    de_json(['ok' => false, 'message' => $e->getMessage()], 500);
}
