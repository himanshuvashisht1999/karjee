<?php
/**
 * Procurement > Stock Issue: hand stock from a location to a person.
 * Tables: karjeefarm.proc_issue, proc_issue_items; stock via proc_stock_move() (reference types
 * PROC_ISSUE, PROC_ISSUE_RETURN, PROC_ISSUE_CANCEL). People: hrmplus.hrm_employeesmaster (Active).
 */
require_once dirname(__DIR__) . '/includes/ajax_boot.php';
require_once dirname(__DIR__) . '/functions/seed_link.php';

const ISSUE_PURPOSES = ['Sowing', 'Grafting', 'Nursery work', 'Field use', 'Other'];

try {
    switch ($action) {
        case 'lookups':
            proc_ok(iss_lookups($hrm, $krf));
        case 'location_stock':
            proc_ok(iss_location_stock($krf, (int) proc_post('location_id')));
        case 'sowing_prefill':
            proc_ok(iss_sowing_prefill($krf, (int) proc_post('sowing_id')));
        case 'save':
            $r = iss_save($krf, $hrm);
            proc_ok($r, "Slip {$r['issue_no']} saved. Stock taken out of {$r['slips'][0]['store']}.");
        case 'list':
            proc_ok(iss_list($krf, $hrm));
        case 'return_unused':
            $n = iss_return($krf, (int) proc_post('issue_id'));
            proc_ok([], "Unused stock returned to store on slip {$n}.");
        case 'cancel':
            $n = iss_cancel($krf, (int) proc_post('issue_id'), proc_post('reason'));
            proc_ok([], "Slip {$n} cancelled. Stock put back in the store.");
        default:
            proc_fail('Unknown action.');
    }
} catch (Throwable $e) {
    proc_fail($e->getMessage());
}

/* ------------------------------------------------------------------ */

function iss_employees(mysqli $hrm): array
{
    $out = [];
    foreach (proc_rows($hrm,
        "SELECT EmployeeID, TRIM(CONCAT_WS(' ', FirstName, NULLIF(MiddleName, ''), LastName)) AS name, MobileNo
         FROM hrm_employeesmaster WHERE Status = 'Active' ORDER BY FirstName, LastName") as $e) {
        $out[(int) $e['EmployeeID']] = ['id' => (int) $e['EmployeeID'], 'name' => $e['name'], 'mobile' => $e['MobileNo'] ?? ''];
    }
    return $out;
}

function iss_lookups(mysqli $hrm, ?mysqli $krf = null): array
{
    $locs = [];
    foreach (proc_locations($hrm) as $id => $name) {
        $locs[] = ['id' => $id, 'name' => $name];
    }
    // How many items (not seeds) each store has in stock, for the store list
    if ($krf) {
        $count = [];
        foreach (proc_rows($krf,
            "SELECT s.location_id, m.seed_id, m.category_id FROM inventory_stock_location s
             JOIN inventory_purchase_item_master m ON m.item_id = s.seed_id WHERE s.quantity > 0") as $r) {
            if (!sl_is_seed_item($krf, $r['seed_id'], $r['category_id'])) {
                $count[(int) $r['location_id']] = ($count[(int) $r['location_id']] ?? 0) + 1;
            }
        }
        foreach ($locs as &$l) {
            $l['items'] = $count[$l['id']] ?? 0;
        }
        unset($l);
    }
    return ['employees' => array_values(iss_employees($hrm)), 'locations' => $locs, 'purposes' => ISSUE_PURPOSES, 'today' => date('Y-m-d')];
}

/** Items that have stock at a location. */
function iss_location_stock(mysqli $krf, int $locId): array
{
    $rows = proc_rows($krf,
        "SELECT s.seed_id AS item_id, s.quantity, m.item_name, m.sku, m.base_uom, m.seed_id, m.category_id
         FROM inventory_stock_location s JOIN inventory_purchase_item_master m ON m.item_id = s.seed_id
         WHERE s.location_id = ? AND s.quantity > 0 ORDER BY m.item_name", 'i', [$locId]);
    // Seeds are given from "Give Seeds for Sowing", not here
    $rows = array_values(array_filter($rows, function ($r) use ($krf) { return !sl_is_seed_item($krf, $r['seed_id'], $r['category_id']); }));
    return array_map(function ($r) {
        return ['id' => (int) $r['item_id'], 'name' => trim($r['item_name']), 'sku' => $r['sku'] ?? '', 'uom' => $r['base_uom'] ?: 'NOS',
            'stock' => (float) $r['quantity'], 'seed_id' => $r['seed_id'] ?? ''];
    }, $rows);
}

/** For "Issue for sowing" from the seed requirement register: batch, seed item, packets still needed. */
function iss_sowing_prefill(mysqli $krf, int $sid): array
{
    $l = proc_row($krf,
        "SELECT ss.sowingschedulid, ss.stockorder_no, ss.productname, ss.roottype, ss.seedid, ss.sowingqty, DATE(ss.sowing_date) AS due,
                sm.SeedName, sm.CountPerPackate
         FROM krf_polyhouse_sowingschedule ss LEFT JOIN seed_master sm ON sm.SeedID = ss.seedid
         WHERE ss.sowingschedulid = ?", 'i', [$sid]);
    if (!$l) {
        throw new Exception('Sowing line not found.');
    }
    $sown = proc_row($krf, "SELECT COALESCE(SUM(traycavity), 0) AS s FROM krf_polyhouse_sowingplant_details
                            WHERE stockorder_no = ? AND roottype = ? AND seedid = ?", 'ssi', [$l['stockorder_no'], $l['roottype'], (int) $l['seedid']]);
    $need = max(0, (float) $l['sowingqty'] - (float) $sown['s']);
    $issued = proc_row($krf, "SELECT COALESCE(SUM(ii.qty - ii.returned_qty), 0) AS q FROM proc_issue_items ii JOIN proc_issue i ON i.issue_id = ii.issue_id
                              WHERE i.status = 'Posted' AND COALESCE(ii.sowingschedulid, i.sowingschedulid) = ?", 'i', [$sid]);
    $items = proc_rows($krf, "SELECT item_id, item_name FROM inventory_purchase_item_master WHERE seed_id = ? AND (status = 'Active' OR status IS NULL)",
        's', [(string) $l['seedid']]);
    $perPkt = (float) $l['CountPerPackate'];
    return [
        'sowing_id'   => (int) $l['sowingschedulid'],
        'batch'       => $l['stockorder_no'],
        'product'     => $l['productname'],
        'root'        => $l['roottype'],
        'due'         => $l['due'],
        'seed_name'   => $l['SeedName'],
        'need_seeds'  => $need,
        'per_pkt'     => $perPkt,
        'need_pkt'    => $perPkt > 0 ? (int) ceil($need / $perPkt) : null,
        'issued_pkt'  => (float) $issued['q'],
        'item_ids'    => array_map(function ($i) { return (int) $i['item_id']; }, $items),
    ];
}

/**
 * Give items to one person: ONE slip, even when the items come from several stores.
 * Each line has its own store (s_loc[], s_item[], s_qty[], s_remark[]) kept on the line (proc_issue_items.location_id);
 * the slip's location_id is the first store. An old form that sends one location_id for all lines still works.
 */
function iss_save(mysqli $krf, mysqli $hrm): array
{
    $headLoc = (int) proc_post('location_id', 0);
    $toLoc = (int) proc_post('to_location_id', 0);   // Give at: where the items are used
    $date = proc_post('issue_date');
    $empId = (int) proc_post('employee_id', 0);
    $purpose = proc_post('purpose');
    $batch = mb_substr(strtoupper(trim(proc_post('stockorder_no'))), 0, 50);
    $remarks = proc_post('remarks');
    $projectid = (int) proc_post('projectid', 0);
    $user = proc_user();

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
        throw new Exception('Please enter the date.');
    }
    if ($date > date('Y-m-d')) {
        throw new Exception('The date cannot be in the future.');
    }
    $locs = proc_locations($hrm);
    if (!isset($locs[$toLoc])) {
        throw new Exception('Please choose "Used at (location)": where the items are taken to and used.');
    }
    $emps = iss_employees($hrm);
    if (!isset($emps[$empId])) {
        throw new Exception('Please choose the person who takes the stock (active staff only).');
    }
    if (!in_array($purpose, ISSUE_PURPOSES, true)) {
        throw new Exception('Please choose what it is used for.');
    }
    if ($batch !== '' && !proc_row($krf, "SELECT 1 FROM krf_production_stockorder WHERE stockorder_no = ?", 's', [$batch])) {
        throw new Exception("Batch {$batch} was not found.");
    }

    // [store][item] => qty + note; the same item from the same store twice is added together
    $want = [];
    foreach ((array) ($_POST['s_item'] ?? []) as $k => $itemId) {
        $itemId = (int) $itemId;
        $qty = round((float) ($_POST['s_qty'][$k] ?? 0), 3);
        $loc = (int) ($_POST['s_loc'][$k] ?? $headLoc);
        if ($itemId <= 0 && $qty == 0.0) {
            continue;
        }
        if ($itemId <= 0) {
            throw new Exception('Line ' . ($k + 1) . ': please choose the item.');
        }
        if ($qty <= 0) {
            throw new Exception('Line ' . ($k + 1) . ': quantity must be more than 0.');
        }
        if (!isset($locs[$loc])) {
            throw new Exception('Line ' . ($k + 1) . ': please choose the store.');
        }
        if (!isset($want[$loc][$itemId])) {
            $want[$loc][$itemId] = ['qty' => 0.0, 'remark' => ''];
        }
        $want[$loc][$itemId]['qty'] += $qty;
        $r = trim((string) ($_POST['s_remark'][$k] ?? ''));
        if ($r !== '') {
            $want[$loc][$itemId]['remark'] = mb_substr($r, 0, 300);
        }
    }
    if (!$want) {
        throw new Exception('Please add at least one item.');
    }

    $krf->begin_transaction();
    try {
        $storeIds = array_keys($want);
        $no = proc_next_doc_no($krf, 'ISS', $date);
        $stmt = proc_exec($krf,
            "INSERT INTO proc_issue (issue_no, projectid, location_id, to_location_id, issue_date, employee_id, employee_name, purpose, stockorder_no,
                    sowingschedulid, status, remarks, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, 'Posted', ?, ?, NOW())",
            'siiisisssss',
            [$no, $projectid, (int) $storeIds[0], $toLoc, $date, $empId, $emps[$empId]['name'], $purpose, $batch !== '' ? $batch : null, $remarks, $user]);
        $issueId = (int) $stmt->insert_id;
        $stmt->close();

        $names = [];
        foreach ($want as $locId => $items) {
            foreach ($items as $itemId => $w) {
                $it = proc_row($krf, "SELECT item_name, seed_id, category_id, base_uom FROM inventory_purchase_item_master WHERE item_id = ?", 'i', [$itemId]);
                if (!$it) {
                    throw new Exception("Item #{$itemId} not found.");
                }
                if (sl_is_seed_item($krf, $it['seed_id'], $it['category_id'])) {
                    throw new Exception(trim($it['item_name']) . ' is a seed. Seeds are issued from "Issue Seeds for Sowing".');
                }
                proc_exec($krf,
                    "INSERT INTO proc_issue_items (issue_id, item_id, location_id, to_location_id, seed_id, item_name, unit_name, qty, remark, stockorder_no, sowingschedulid)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL)",
                    'iiiisssdss', [$issueId, $itemId, (int) $locId, $toLoc, $it['seed_id'], trim($it['item_name']), $it['base_uom'], $w['qty'], $w['remark'],
                                  $batch !== '' ? $batch : null]);
                // Throws "Not enough stock ..." when the store does not have it; then nothing at all is saved
                proc_stock_move($krf, $itemId, (int) $locId, -$w['qty'], 'PROC_ISSUE', $issueId,
                    "Issue {$no} to {$emps[$empId]['name']} for {$purpose}" . ($batch !== '' ? " ({$batch})" : ''));
                $names[] = trim($it['item_name']) . ' ' . proc_qty($w['qty']) . ' ' . $it['base_uom'] . (count($want) > 1 ? ' from ' . $locs[$locId] : '');
            }
        }
        $storeNames = array_map(function ($id) use ($locs) { return $locs[$id]; }, $storeIds);
        proc_history($krf, 'ISS', $issueId, $no, 'ISSUED',
            "To {$emps[$empId]['name']} from " . implode(', ', $storeNames) . ", used at {$locs[$toLoc]}, for {$purpose}" . ($batch !== '' ? " ({$batch})" : '') . ': ' . implode(', ', $names));
        $slips = [['issue_id' => $issueId, 'issue_no' => $no, 'store' => implode(', ', $storeNames)]];
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    // issue_id / issue_no of the first slip are kept for callers that expect one slip
    return ['slips' => $slips, 'issue_id' => $slips[0]['issue_id'], 'issue_no' => $slips[0]['issue_no']];
}

function iss_list(mysqli $krf, mysqli $hrm): array
{
    $where = ['1=1'];
    $types = '';
    $params = [];
    foreach (['from' => '>=', 'to' => '<='] as $f => $op) {
        $v = proc_post($f);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            $where[] = "i.issue_date {$op} ?";
            $types .= 's';
            $params[] = $v;
        }
    }
    $rows = proc_rows($krf,
        "SELECT i.issue_id, i.issue_no, i.issue_date, i.location_id, i.employee_id, i.employee_name, i.purpose, i.stockorder_no,
                i.status, i.created_by,
                GROUP_CONCAT(CONCAT(ii.item_name, ' ', TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM ii.qty)), ' ', IFNULL(ii.unit_name, ''))
                             ORDER BY ii.issue_item_id SEPARATOR '; ') AS items,
                SUM(ii.returned_qty) AS returned,
                GROUP_CONCAT(DISTINCT COALESCE(ii.location_id, i.location_id) ORDER BY ii.issue_item_id) AS line_locs,
                GROUP_CONCAT(DISTINCT COALESCE(ii.to_location_id, i.to_location_id) ORDER BY ii.issue_item_id) AS give_at_ids
         FROM proc_issue i LEFT JOIN proc_issue_items ii ON ii.issue_id = i.issue_id
         WHERE " . implode(' AND ', $where) . "
         GROUP BY i.issue_id ORDER BY i.issue_date DESC, i.issue_id DESC", $types, $params);
    $locs = proc_locations($hrm);
    foreach ($rows as &$r) {
        $r['issue_id'] = (int) $r['issue_id'];
        // All stores the slip took stock from
        $ids = array_filter(array_unique(array_map('intval', explode(',', (string) ($r['line_locs'] ?: $r['location_id'])))));
        $r['location'] = implode(', ', array_map(function ($id) use ($locs) { return $locs[$id] ?? ('Store ' . $id); }, $ids));
        unset($r['line_locs']);
        // Give at: where it was taken to and used (empty on slips made before this was added)
        $to = array_filter(array_unique(array_map('intval', explode(',', (string) $r['give_at_ids']))));
        $r['give_at'] = implode(', ', array_map(function ($id) use ($locs) { return $locs[$id] ?? ('Store ' . $id); }, $to));
        unset($r['give_at_ids']);
        $r['has_returns'] = (float) $r['returned'] > 0;
        unset($r['returned']);
    }
    return $rows;
}

/** Take back unused stock from the person: r_item[] (issue_item_id), r_qty[]. */
function iss_return(mysqli $krf, int $issueId): string
{
    $krf->begin_transaction();
    try {
        $i = proc_row($krf, "SELECT * FROM proc_issue WHERE issue_id = ? FOR UPDATE", 'i', [$issueId]);
        if (!$i) {
            throw new Exception('Issue not found.');
        }
        if ($i['status'] !== 'Posted') {
            throw new Exception("Issue {$i['issue_no']} is " . strtolower(proc_status_text($i['status'])) . ".");
        }
        $lines = [];
        foreach (proc_rows($krf, "SELECT * FROM proc_issue_items WHERE issue_id = ? FOR UPDATE", 'i', [$issueId]) as $l) {
            $lines[(int) $l['issue_item_id']] = $l;
        }
        $done = [];
        foreach ((array) ($_POST['r_item'] ?? []) as $k => $lid) {
            $l = $lines[(int) $lid] ?? null;
            $q = round((float) ($_POST['r_qty'][$k] ?? 0), 3);
            if (!$l || $q == 0.0) {
                continue;
            }
            $left = round((float) $l['qty'] - (float) $l['returned_qty'], 3);
            if ($q < 0 || $q > $left + 0.0005) {
                throw new Exception("{$l['item_name']}: only " . proc_qty($left) . " {$l['unit_name']} is still with the person.");
            }
            proc_exec($krf, "UPDATE proc_issue_items SET returned_qty = returned_qty + ? WHERE issue_item_id = ?", 'di', [$q, (int) $lid]);
            $lines[(int) $lid]['returned_qty'] = (float) $l['returned_qty'] + $q;   // the same line sent twice is checked against the new figure
            proc_stock_move($krf, (int) $l['item_id'], (int) ($l['location_id'] ?: $i['location_id']), $q, 'PROC_ISSUE_RETURN', $issueId,
                "Unused stock returned to store on {$i['issue_no']} by {$i['employee_name']}");
            $done[] = $l['item_name'] . ' ' . proc_qty($q) . ' ' . $l['unit_name'];
        }
        if (!$done) {
            throw new Exception('Enter the quantity returned for at least one item.');
        }
        proc_history($krf, 'ISS', $issueId, $i['issue_no'], 'RETURNED', 'Returned to store: ' . implode(', ', $done));
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return $i['issue_no'];
}

function iss_cancel(mysqli $krf, int $issueId, string $reason): string
{
    $reason = mb_substr(trim($reason), 0, 500);
    if ($reason === '') {
        throw new Exception('Please give a reason for cancelling.');
    }
    $krf->begin_transaction();
    try {
        $i = proc_row($krf, "SELECT * FROM proc_issue WHERE issue_id = ? FOR UPDATE", 'i', [$issueId]);
        if (!$i) {
            throw new Exception('Issue not found.');
        }
        if ($i['status'] !== 'Posted') {
            throw new Exception("Issue {$i['issue_no']} is already " . strtolower(proc_status_text($i['status'])) . ".");
        }
        foreach (proc_rows($krf, "SELECT * FROM proc_issue_items WHERE issue_id = ?", 'i', [$issueId]) as $l) {
            $back = round((float) $l['qty'] - (float) $l['returned_qty'], 3);
            if ($back > 0) {
                proc_stock_move($krf, (int) $l['item_id'], (int) ($l['location_id'] ?: $i['location_id']), $back, 'PROC_ISSUE_CANCEL', $issueId,
                    "Issue {$i['issue_no']} cancelled: {$reason}");
            }
        }
        proc_exec($krf, "UPDATE proc_issue SET status = 'Cancelled', cancelled_by = ?, cancelled_at = NOW(), cancel_reason = ? WHERE issue_id = ?",
            'ssi', [proc_user(), $reason, $issueId]);
        proc_history($krf, 'ISS', $issueId, $i['issue_no'], 'CANCELLED', $reason . '. Stock put back.');
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return $i['issue_no'];
}
