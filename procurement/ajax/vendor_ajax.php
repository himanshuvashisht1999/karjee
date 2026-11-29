<?php
/**
 * Procurement > Vendor master: ajax actions.
 *
 * A vendor lives in the accounts database, the same place the old purchaseorder
 * module and the accounts payments use:
 *   krf_accounting.tbl_payto_master          (payee, bank details)  key: paytoid
 *   krf_accounting.supplier_authorizedperson (marks the payee as a supplier)
 * Extra details (mobile, city, state, terms, Active/Inactive) are kept in
 *   karjeefarm.proc_vendor_profile           key: paytoid
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 2) . '/connection.php';
require_once dirname(__DIR__) . '/functions/proc_functions.php';

proc_require_login();

/** @var mysqli $krfconn */
/** @var mysqli $mconn */
$krf = $krfconn;
$acc = $mconn;
$action = proc_post('action');

try {
    switch ($action) {
        case 'list':
            proc_ok(vendor_list($krf, $acc));
        case 'get':
            $v = vendor_get($krf, $acc, (int) proc_post('paytoid'));
            if (!$v) {
                proc_fail('Vendor not found.');
            }
            proc_ok($v);
        case 'save':
            $paytoid = vendor_save($krf, $acc);
            proc_ok(['paytoid' => $paytoid], 'Vendor saved.');
        case 'toggle_status':
            $status = vendor_toggle_status($krf, $acc, (int) proc_post('paytoid'));
            proc_ok(['status' => $status], 'Vendor is now ' . strtolower(proc_status_text($status)) . '.');
        case 'search_payees':
            proc_ok(vendor_search_payees($acc, proc_post('q')));
        default:
            proc_fail('Unknown action.');
    }
} catch (Throwable $e) {
    proc_fail($e->getMessage());
}

/* ------------------------------------------------------------------ */

/** Mobile number to show: profile first, then payto master, then the old INT column if it looks real. */
function vendor_pick_mobile($profileMobile, $paytoMobile, $sapMobile): string
{
    foreach ([$profileMobile, $paytoMobile] as $m) {
        if (trim((string) $m) !== '') {
            return trim((string) $m);
        }
    }
    $sapMobile = (string) $sapMobile;
    // 2147483647 is the INT(11) maximum: the real number was cut off when saved.
    if ($sapMobile !== '' && $sapMobile !== '0' && $sapMobile !== '2147483647') {
        return $sapMobile;
    }
    return '';
}

function vendor_list(mysqli $krf, mysqli $acc): array
{
    $suppliers = proc_rows($acc,
        "SELECT s.sno, s.paytoid, s.paytoname, s.gstno, s.panno, s.mobileno AS sap_mobile, s.emailaddress,
                s.supplieraddress, s.bankname, s.accountno, s.ifsccode,
                p.mobileno AS payto_mobile, p.city AS payto_city, p.state AS payto_state
         FROM supplier_authorizedperson s
         LEFT JOIN tbl_payto_master p ON p.sno = (
             SELECT MIN(p2.sno) FROM tbl_payto_master p2 WHERE p2.paytoid = s.paytoid
         )
         WHERE s.paytoid IS NOT NULL AND s.paytoid > 0
         ORDER BY s.paytoname");

    $profiles = [];
    foreach (proc_rows($krf, "SELECT * FROM proc_vendor_profile") as $r) {
        $profiles[(string) $r['paytoid']] = $r;
    }

    // Purchase totals from the new module (cancelled POs not counted)
    $totals = [];
    foreach (proc_rows($krf,
        "SELECT vendor_paytoid, COUNT(*) AS po_count, SUM(total_amount) AS po_value, MAX(po_date) AS last_po
         FROM proc_po WHERE status <> 'Cancelled' GROUP BY vendor_paytoid") as $r) {
        $totals[(string) $r['vendor_paytoid']] = $r;
    }

    $out = [];
    $seen = [];
    foreach ($suppliers as $s) {
        $key = (string) $s['paytoid'];
        if (isset($seen[$key])) {
            continue; // same payee marked as supplier twice: show once
        }
        $seen[$key] = true;
        $pr = $profiles[$key] ?? [];
        $t = $totals[$key] ?? [];
        $out[] = [
            'sno'            => (int) $s['sno'],
            'paytoid'        => (int) $s['paytoid'],
            'vendor_code'    => $pr['vendor_code'] ?? '',
            'name'           => $s['paytoname'],
            'vendor_type'    => $pr['vendor_type'] ?? '',
            'contact_person' => $pr['contact_person'] ?? '',
            'mobile'         => vendor_pick_mobile($pr['mobile'] ?? '', $s['payto_mobile'], $s['sap_mobile']),
            'email'          => $s['emailaddress'] ?? '',
            'gstno'          => $s['gstno'] ?? '',
            'city'           => ($pr['city'] ?? '') !== '' ? $pr['city'] : ($s['payto_city'] ?? ''),
            'state'          => ($pr['state'] ?? '') !== '' ? $pr['state'] : ($s['payto_state'] ?? ''),
            'status'         => $pr['status'] ?? 'Active',
            'po_count'       => (int) ($t['po_count'] ?? 0),
            'po_value'       => (float) ($t['po_value'] ?? 0),
            'last_po'        => $t['last_po'] ?? '',
        ];
    }
    return $out;
}

function vendor_get(mysqli $krf, mysqli $acc, int $paytoid)
{
    if ($paytoid <= 0) {
        return null;
    }
    $s = proc_row($acc,
        "SELECT s.sno, s.paytoid, s.paytoname, s.gstno, s.panno, s.mobileno AS sap_mobile, s.emailaddress,
                s.supplieraddress, s.bankname, s.accountno, s.ifsccode, s.remark,
                p.mobileno AS payto_mobile, p.city AS payto_city, p.state AS payto_state, p.postalcode
         FROM supplier_authorizedperson s
         LEFT JOIN tbl_payto_master p ON p.sno = (
             SELECT MIN(p2.sno) FROM tbl_payto_master p2 WHERE p2.paytoid = s.paytoid
         )
         WHERE s.paytoid = ? ORDER BY s.sno LIMIT 1", 'i', [$paytoid]);
    if (!$s) {
        return null;
    }
    $pr = proc_row($krf, "SELECT * FROM proc_vendor_profile WHERE paytoid = ?", 'i', [$paytoid]) ?: [];

    return [
        'sno'            => (int) $s['sno'],
        'paytoid'        => (int) $s['paytoid'],
        'vendor_code'    => $pr['vendor_code'] ?? '',
        'name'           => $s['paytoname'],
        'vendor_type'    => $pr['vendor_type'] ?? '',
        'contact_person' => $pr['contact_person'] ?? '',
        'mobile'         => vendor_pick_mobile($pr['mobile'] ?? '', $s['payto_mobile'], $s['sap_mobile']),
        'alt_mobile'     => $pr['alt_mobile'] ?? '',
        'email'          => $s['emailaddress'] ?? '',
        'gstno'          => $s['gstno'] ?? '',
        'panno'          => $s['panno'] ?? '',
        'address'        => $s['supplieraddress'] ?? '',
        'city'           => ($pr['city'] ?? '') !== '' ? $pr['city'] : ($s['payto_city'] ?? ''),
        'state'          => ($pr['state'] ?? '') !== '' ? $pr['state'] : ($s['payto_state'] ?? ''),
        'pincode'        => ($pr['pincode'] ?? '') !== '' ? $pr['pincode'] : ($s['postalcode'] ?? ''),
        'bankname'       => $s['bankname'] ?? '',
        'accountno'      => $s['accountno'] ?? '',
        'ifsccode'       => $s['ifsccode'] ?? '',
        'payment_terms'  => $pr['payment_terms'] ?? '',
        'credit_days'    => (int) ($pr['credit_days'] ?? 0),
        'remark'         => $s['remark'] ?? '',
        'status'         => $pr['status'] ?? 'Active',
    ];
}

/** Check the form. Returns the cleaned values, or throws with a message for the user. */
function vendor_read_form(): array
{
    $f = [
        'name'           => preg_replace('/\s+/', ' ', proc_post('name')),
        'vendor_type'    => proc_post('vendor_type'),
        'contact_person' => proc_post('contact_person'),
        'mobile'         => preg_replace('/\D/', '', proc_post('mobile')),
        'alt_mobile'     => preg_replace('/\D/', '', proc_post('alt_mobile')),
        'email'          => proc_post('email'),
        'gstno'          => strtoupper(str_replace(' ', '', proc_post('gstno'))),
        'panno'          => strtoupper(str_replace(' ', '', proc_post('panno'))),
        'address'        => proc_post('address'),
        'city'           => proc_post('city'),
        'state'          => proc_post('state'),
        'pincode'        => preg_replace('/\D/', '', proc_post('pincode')),
        'bankname'       => proc_post('bankname'),
        'accountno'      => str_replace(' ', '', proc_post('accountno')),
        'ifsccode'       => strtoupper(str_replace(' ', '', proc_post('ifsccode'))),
        'payment_terms'  => proc_post('payment_terms'),
        'credit_days'    => max(0, (int) proc_post('credit_days', 0)),
        'remark'         => proc_post('remark'),
    ];

    if ($f['name'] === '') {
        throw new Exception('Vendor name is required.');
    }
    if (mb_strlen($f['name']) > 200) {
        throw new Exception('Vendor name is too long (200 characters at most).');
    }
    if ($f['mobile'] !== '' && !preg_match('/^[6-9]\d{9}$/', $f['mobile'])) {
        throw new Exception('Mobile number must be 10 digits.');
    }
    if ($f['alt_mobile'] !== '' && !preg_match('/^\d{10,12}$/', $f['alt_mobile'])) {
        throw new Exception('Alternate number must be 10 to 12 digits.');
    }
    if ($f['email'] !== '' && !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Email address is not valid.');
    }
    if ($f['gstno'] !== '' && !preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][A-Z0-9]Z[A-Z0-9]$/', $f['gstno'])) {
        throw new Exception('GST number is not valid. Example: 22AAAAA0000A1Z5');
    }
    if ($f['panno'] !== '' && !preg_match('/^[A-Z]{5}\d{4}[A-Z]$/', $f['panno'])) {
        throw new Exception('PAN is not valid. Example: AAAAA0000A');
    }
    if ($f['gstno'] !== '' && $f['panno'] !== '' && substr($f['gstno'], 2, 10) !== $f['panno']) {
        throw new Exception('PAN does not match the PAN inside the GST number.');
    }
    if ($f['gstno'] !== '' && $f['panno'] === '') {
        $f['panno'] = substr($f['gstno'], 2, 10);
    }
    if ($f['pincode'] !== '' && !preg_match('/^\d{6}$/', $f['pincode'])) {
        throw new Exception('Pincode must be 6 digits.');
    }
    if ($f['ifsccode'] !== '' && !preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $f['ifsccode'])) {
        throw new Exception('IFSC code is not valid. Example: SBIN0001234');
    }
    if ($f['accountno'] !== '' && !preg_match('/^\d{6,20}$/', $f['accountno'])) {
        throw new Exception('Bank account number must be 6 to 20 digits.');
    }
    $f['state_code'] = proc_gst_state_code($f['gstno']);
    return $f;
}

/** Add or edit a vendor. Returns its paytoid. */
function vendor_save(mysqli $krf, mysqli $acc): int
{
    $f = vendor_read_form();
    $paytoid = (int) proc_post('paytoid', 0);      // > 0 when editing
    $linkPaytoid = (int) proc_post('link_paytoid', 0); // existing accounts payee to mark as supplier
    $companyid = (string) (int) proc_post('companyid', 0);
    $subcompanyid = (string) (int) proc_post('subcompanyid', 0);
    $projectid = (string) (int) proc_post('projectid', 0);
    $user = proc_user();
    $loginid = (string) ($_SESSION['loginid'] ?? '');

    // Duplicate checks among suppliers (name, or GST number)
    $dup = proc_row($acc,
        "SELECT paytoid, paytoname FROM supplier_authorizedperson
         WHERE LOWER(TRIM(paytoname)) = LOWER(?) AND paytoid <> ? LIMIT 1",
        'si', [$f['name'], $paytoid]);
    if ($dup) {
        throw new Exception("A vendor named '{$dup['paytoname']}' already exists.");
    }
    if ($f['gstno'] !== '') {
        $dup = proc_row($acc,
            "SELECT paytoname FROM supplier_authorizedperson
             WHERE UPPER(TRIM(gstno)) = ? AND paytoid <> ? LIMIT 1",
            'si', [$f['gstno'], $paytoid]);
        if ($dup) {
            throw new Exception("GST number {$f['gstno']} is already used by vendor '{$dup['paytoname']}'.");
        }
    }

    $acc->begin_transaction();
    $krf->begin_transaction();
    try {
        if ($paytoid > 0) {
            $exists = proc_row($acc, "SELECT sno FROM supplier_authorizedperson WHERE paytoid = ? LIMIT 1", 'i', [$paytoid]);
            if (!$exists) {
                throw new Exception('Vendor not found.');
            }
            // The INT mobileno column is left as it is; the mobile is kept in the VARCHAR columns.
            proc_exec($acc,
                "UPDATE supplier_authorizedperson
                 SET paytoname = ?, gstno = ?, panno = ?, emailaddress = ?, supplieraddress = ?,
                     bankname = ?, accountno = ?, ifsccode = ?, remark = ?
                 WHERE paytoid = ?",
                'sssssssssi',
                [$f['name'], $f['gstno'], $f['panno'], $f['email'], $f['address'],
                 $f['bankname'], $f['accountno'], $f['ifsccode'], $f['remark'], $paytoid]);
            proc_exec($acc,
                "UPDATE tbl_payto_master
                 SET paytoname = ?, bankname = ?, accountno = ?, ifsccode = ?, mobileno = ?, emailaddress = ?,
                     address = ?, city = ?, state = ?, postalcode = ?, taxid = ?
                 WHERE paytoid = ?",
                'sssssssssssi',
                [$f['name'], $f['bankname'], $f['accountno'], $f['ifsccode'], $f['mobile'], $f['email'],
                 $f['address'], $f['city'], $f['state'], $f['pincode'], $f['panno'], $paytoid]);
            $action = 'EDITED';
        } else {
            if ($linkPaytoid > 0) {
                $payee = proc_row($acc, "SELECT paytoid, paytoname FROM tbl_payto_master WHERE paytoid = ? ORDER BY sno LIMIT 1", 'i', [$linkPaytoid]);
                if (!$payee) {
                    throw new Exception('The selected accounts payee was not found.');
                }
                $f['name'] = $payee['paytoname']; // keep the payee's name exactly as Accounts has it
                $already = proc_row($acc, "SELECT paytoname FROM supplier_authorizedperson WHERE paytoid = ? LIMIT 1", 'i', [$linkPaytoid]);
                if ($already) {
                    throw new Exception("'{$already['paytoname']}' is already a vendor.");
                }
                // The payee name replaced the typed name, so check names again
                if (proc_row($acc, "SELECT 1 FROM supplier_authorizedperson WHERE LOWER(TRIM(paytoname)) = LOWER(TRIM(?)) LIMIT 1", 's', [$f['name']])) {
                    throw new Exception("A vendor named '{$f['name']}' already exists.");
                }
                $paytoid = $linkPaytoid;
            } else {
                // Reuse an accounts payee with exactly this name, as the old module does
                $payee = proc_row($acc,
                    "SELECT paytoid, sno FROM tbl_payto_master WHERE LOWER(TRIM(paytoname)) = LOWER(?) ORDER BY sno LIMIT 1",
                    's', [$f['name']]);
                if ($payee) {
                    $paytoid = (int) ($payee['paytoid'] ?: $payee['sno']);
                }
            }

            if ($paytoid <= 0) {
                $stmt = proc_exec($acc,
                    "INSERT INTO tbl_payto_master
                        (cmp_id, subcmp_id, projectid, paytoname, bankname, accountno, ifsccode, mobileno,
                         emailaddress, address, city, state, postalcode, country, taxid, paytoaddby)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'India', ?, ?)",
                    'iisssssssssssss',
                    [(int) $companyid, (int) $subcompanyid, $projectid, $f['name'], $f['bankname'], $f['accountno'],
                     $f['ifsccode'], $f['mobile'], $f['email'], $f['address'], $f['city'], $f['state'],
                     $f['pincode'], $f['panno'], $user]);
                $sno = (int) $stmt->insert_id;
                $stmt->close();
                // paytoid = sno, the same pattern the rest of the application uses
                proc_exec($acc, "UPDATE tbl_payto_master SET paytoid = ? WHERE sno = ?", 'ii', [$sno, $sno]);
                $paytoid = $sno;
            }

            proc_exec($acc,
                "INSERT INTO supplier_authorizedperson
                    (companyid, subcompanyid, projectid, loginid, paytoid, paytoname, bankname, accountno, ifsccode,
                     panno, gstno, emailaddress, supplieraddress, remark, loginby, edatetime)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                'ssssissssssssss',
                [$companyid, $subcompanyid, $projectid, $loginid, $paytoid, $f['name'], $f['bankname'],
                 $f['accountno'], $f['ifsccode'], $f['panno'], $f['gstno'], $f['email'], $f['address'],
                 $f['remark'], $user]);
            $action = 'CREATED';
        }

        $code = 'V' . str_pad((string) $paytoid, 5, '0', STR_PAD_LEFT);
        proc_exec($krf,
            "INSERT INTO proc_vendor_profile
                (paytoid, vendor_code, vendor_type, contact_person, mobile, alt_mobile, city, state, state_code,
                 pincode, payment_terms, credit_days, status, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active', ?, NOW())
             ON DUPLICATE KEY UPDATE
                vendor_type = VALUES(vendor_type), contact_person = VALUES(contact_person),
                mobile = VALUES(mobile), alt_mobile = VALUES(alt_mobile), city = VALUES(city),
                state = VALUES(state), state_code = VALUES(state_code), pincode = VALUES(pincode),
                payment_terms = VALUES(payment_terms), credit_days = VALUES(credit_days),
                updated_by = ?",
            'issssssssssiss',
            [$paytoid, $code, $f['vendor_type'], $f['contact_person'], $f['mobile'], $f['alt_mobile'],
             $f['city'], $f['state'], $f['state_code'], $f['pincode'], $f['payment_terms'],
             $f['credit_days'], $user, $user]);

        proc_history($krf, 'VENDOR', $paytoid, $f['name'], $action,
            $action === 'CREATED' ? 'Vendor added' : 'Vendor details changed');

        $krf->commit();
        $acc->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        $acc->rollback();
        throw $e;
    }
    return $paytoid;
}

function vendor_toggle_status(mysqli $krf, mysqli $acc, int $paytoid): string
{
    $s = proc_row($acc, "SELECT paytoname FROM supplier_authorizedperson WHERE paytoid = ? LIMIT 1", 'i', [$paytoid]);
    if (!$s) {
        throw new Exception('Vendor not found.');
    }
    $pr = proc_row($krf, "SELECT status FROM proc_vendor_profile WHERE paytoid = ?", 'i', [$paytoid]);
    $new = ($pr && $pr['status'] === 'Inactive') ? 'Active' : 'Inactive';
    $user = proc_user();
    $code = 'V' . str_pad((string) $paytoid, 5, '0', STR_PAD_LEFT);

    $krf->begin_transaction();
    try {
        proc_exec($krf,
            "INSERT INTO proc_vendor_profile (paytoid, vendor_code, status, created_by, created_at)
             VALUES (?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE status = VALUES(status), updated_by = ?",
            'issss', [$paytoid, $code, $new, $user, $user]);
        proc_history($krf, 'VENDOR', $paytoid, $s['paytoname'], 'STATUS', 'Status changed to ' . $new);
        $krf->commit();
    } catch (Throwable $e) {
        $krf->rollback();
        throw $e;
    }
    return $new;
}

/** Accounts payees that are not suppliers yet, for "use an existing payee". */
function vendor_search_payees(mysqli $acc, string $q): array
{
    if (mb_strlen($q) < 2) {
        return [];
    }
    $like = '%' . $q . '%';
    return proc_rows($acc,
        "SELECT p.paytoid AS id, MIN(p.paytoname) AS text
         FROM tbl_payto_master p
         WHERE p.paytoid IS NOT NULL AND p.paytoid > 0 AND p.paytoname LIKE ?
           AND NOT EXISTS (SELECT 1 FROM supplier_authorizedperson s WHERE s.paytoid = p.paytoid)
         GROUP BY p.paytoid
         ORDER BY text
         LIMIT 30", 's', [$like]);
}
