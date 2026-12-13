<?php
/**
 * Customer Ledger & customer advance - JSON.
 * Used by krf_customer_ledger/index.php, krf_customer_ledger/client_missing.php and the bill screen
 * (krf-orderandsales/timetable_finaldispatch.php). Rules: functions/customer_advance_functions.php.
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 2) . '/connection.php';
require_once dirname(__DIR__) . '/functions/customer_advance_functions.php';
date_default_timezone_set('Asia/Calcutta');

function cl_json(array $data, int $code = 200): void
{
    if (ob_get_length()) ob_clean();
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['sessionid']) || $_SESSION['sessionid'] !== session_id()) {
    cl_json(['ok' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
}

/** @var mysqli $krfconn */
@$krfconn->set_charset('utf8mb4');
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$loginid = trim((string)($_SESSION['loginid'] ?? 'Admin'));
$loginname = trim((string)($_SESSION['loginname'] ?? $loginid));
$roleid = (int)($_SESSION['loginroleid'] ?? 99);

function cl_scope(): array
{
    $c = (int)($_POST['companyid'] ?? 0);
    $s = (int)($_POST['subcompanyid'] ?? 0);
    $p = (int)($_POST['projectid'] ?? 0);
    if ($c <= 0 || $s <= 0 || $p <= 0) throw new RuntimeException('Company / project is missing. Open the page again from the menu.');
    return [$c, $s, $p];
}

function cl_date(?string $v, string $def): string
{
    $v = trim((string)$v);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : $def;
}

/** Start of the current financial year (1 April). */
function cl_fy_start(): string
{
    $y = (int)date('Y');
    if ((int)date('n') < 4) $y--;
    return sprintf('%04d-04-01', $y);
}

function cl_cancel_remark(string $in, string $loginname): string
{
    $now = date('d-M-Y H:i:s');
    return ($in !== '' ? $in : 'Cancelled') . " (Cancelled by {$loginname} on {$now})";
}

try {
    switch ($action) {

        case 'clients': {   // customer search for the drop-down
            $q = trim((string)($_POST['q'] ?? $_GET['q'] ?? ''));
            $like = '%' . $q . '%';
            $st = $krfconn->prepare("SELECT client_id, client_name, phones, districtname FROM krf_client_master
                                     WHERE (client_name LIKE ? OR phones LIKE ? OR client_id LIKE ?) AND IFNULL(client_id, '') NOT IN ('', '0')
                                     ORDER BY client_name LIMIT 40");
            $st->bind_param('sss', $like, $like, $like);
            $st->execute();
            $res = $st->get_result();
            $out = [];
            while ($r = $res->fetch_assoc()) {
                $out[] = ['id' => $r['client_id'], 'text' => trim($r['client_name'] . ' - ' . $r['phones'] . ' (' . $r['client_id'] . ')' . ($r['districtname'] ? ', ' . $r['districtname'] : ''))];
            }
            $st->close();
            cl_json(['ok' => true, 'results' => $out]);
        }

        case 'list': {   // every customer with a balance (Sundry Debtors view)
            [$c, $s, $p] = cl_scope();
            $L = ca_ledger_entries($krfconn, $c, $s, $p);
            $open = ca_openings($krfconn, $c, $s, $p);
            $wal = ca_all_wallets($krfconn, $c, $s, $p);
            $tot = [];
            $blank = ['dr' => 0.0, 'cr' => 0.0, 'opening' => 0.0, 'bills' => 0, 'last' => ''];
            foreach ($L['entries'] as $e) {
                $t = &$tot[$e['clientid']];
                if ($t === null) $t = $blank;
                $t['dr'] += $e['dr'];
                $t['cr'] += $e['cr'];
                if ($e['kind'] === 'Bill') $t['bills']++;
                if ($e['date'] > $t['last']) $t['last'] = $e['date'];
                unset($t);
            }
            foreach ($open as $cid => $o) { $tot[$cid] = $tot[$cid] ?? $blank; $tot[$cid]['opening'] = $o['signed']; }
            foreach ($wal as $cid => $w) { $tot[$cid] = $tot[$cid] ?? $blank; }
            foreach ($L['pending'] as $cid => $v) { $tot[$cid] = $tot[$cid] ?? $blank; }
            $det = ca_client_details($krfconn, array_keys($tot));
            $rows = [];
            foreach ($tot as $cid => $t) {
                $cid = (string)$cid;
                $bal = round($t['opening'] + $t['dr'] - $t['cr'], 2);
                $rows[] = [
                    'clientid' => $cid,
                    'name' => $det[$cid]['client_name'] ?? ($L['names'][$cid] ?? ''),
                    'phone' => $det[$cid]['phones'] ?? '',
                    'district' => $det[$cid]['districtname'] ?? '',
                    'opening' => round($t['opening'], 2),
                    'dr' => round($t['dr'], 2),
                    'cr' => round($t['cr'], 2),
                    'balance' => $bal,
                    'advance' => $wal[$cid]['free'] ?? 0.0,
                    'pending' => round(($L['pending'][$cid] ?? 0), 2),
                    'bills' => $t['bills'],
                    'last' => $t['last'],
                    'noid' => !ca_valid_client($cid),
                ];
            }
            usort($rows, fn($a, $b) => strcasecmp($a['name'], $b['name']));
            cl_json(['ok' => true, 'rows' => $rows]);
        }

        case 'customer': {   // one customer: advance, orders, ledger for the dates
            [$c, $s, $p] = cl_scope();
            $cid = trim((string)($_POST['clientid'] ?? ''));
            if (!ca_valid_client($cid)) throw new RuntimeException('Choose the customer.');
            $from = cl_date($_POST['from'] ?? '', cl_fy_start());
            $to = cl_date($_POST['to'] ?? '', date('Y-m-d'));
            if ($from > $to) [$from, $to] = [$to, $from];

            $det = ca_client_details($krfconn, [$cid])[$cid] ?? null;
            $L = ca_ledger_entries($krfconn, $c, $s, $p, $cid);
            $open = ca_openings($krfconn, $c, $s, $p, $cid)[$cid] ?? null;

            $bf = 0.0;
            $rows = [];
            $all = $L['entries'];
            if ($open) {
                $o = $open['row'];
                array_unshift($all, ['clientid' => $cid, 'date' => (string)$o['asof_date'], 'kind' => 'Opening', 'ref' => '', 'order' => '',
                    'detail' => 'Opening balance' . ($o['remarks'] ? ' - ' . $o['remarks'] : ''),
                    'dr' => $o['balance_type'] === 'Dr' ? (float)$o['amount'] : 0.0, 'cr' => $o['balance_type'] === 'Cr' ? (float)$o['amount'] : 0.0, 'sort' => 0, 'id' => 0]);
                usort($all, fn($a, $b) => [$a['date'], $a['sort'], $a['id']] <=> [$b['date'], $b['sort'], $b['id']]);
            }
            $dr = 0.0;
            $cr = 0.0;
            foreach ($all as $e) {
                if ($e['date'] < $from) { $bf += $e['dr'] - $e['cr']; continue; }
                if ($e['date'] > $to) continue;
                $dr += $e['dr'];
                $cr += $e['cr'];
                $rows[] = $e;
            }
            $run = $bf;
            foreach ($rows as &$e) { $run = round($run + $e['dr'] - $e['cr'], 2); $e['balance'] = $run; }
            unset($e);

            $w = ca_wallet($krfconn, $c, $s, $p, $cid);
            $walletRows = array_map(function ($r) {
                return [
                    'sno' => (int)$r['sno'], 'date' => $r['paymentdate'], 'purpose' => $r['purposeofpayment'],
                    'amount' => round((float)$r['advanceamount'], 2), 'mode' => $r['sourceofpayment'], 'utr' => $r['utrnumber'],
                    'ref' => $r['paymentref_no'], 'verification' => $r['verification'], 'remarks' => $r['remarks'],
                    'by' => $r['receivedby'], 'receipt' => $r['receiptpath'],
                ];
            }, $w['rows']);

            cl_json(['ok' => true,
                'client' => ['clientid' => $cid, 'name' => $det['client_name'] ?? ($L['names'][$cid] ?? ''), 'phone' => $det['phones'] ?? '',
                             'district' => $det['districtname'] ?? '', 'address' => $det['invoicing_address'] ?? ''],
                'from' => $from, 'to' => $to,
                'ledger' => ['bf' => round($bf, 2), 'dr' => round($dr, 2), 'cr' => round($cr, 2), 'closing' => round($bf + $dr - $cr, 2), 'rows' => $rows],
                'opening' => $open ? $open['row'] : null,
                'advance' => ['free' => $w['free'], 'unverified' => $w['unverified'], 'rows' => $walletRows],
                'pending' => round($L['pending'][$cid] ?? 0, 2),
                'orders' => ca_customer_orders($krfconn, $c, $s, $p, $cid),
                'can_opening' => $roleid < 3,
            ]);
        }

        case 'receive': {
            [$c, $s, $p] = cl_scope();
            $path = '';
            if (!isset($_FILES['receipt']) || $_FILES['receipt']['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Proof of payment (photo or PDF) is compulsory.');
            }
            {
                $ext = strtolower(pathinfo((string)$_FILES['receipt']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true)) throw new RuntimeException('Receipt must be a photo (jpg, png) or a PDF.');
                if ($_FILES['receipt']['size'] > 8 * 1024 * 1024) throw new RuntimeException('Receipt file is too big (max 8 MB).');
                $rel = "attachementfile/{$c}/{$s}/{$p}/OrderPaymentReceipt/" . date('Y-m-d') . '/';
                $dir = dirname(__DIR__, 2) . '/' . $rel;
                if (!is_dir($dir)) mkdir($dir, 0777, true);
                $fn = time() . '_custadv_' . bin2hex(random_bytes(3)) . '.' . $ext;
                if (!move_uploaded_file($_FILES['receipt']['tmp_name'], $dir . $fn)) throw new RuntimeException('Could not save the receipt file.');
                $path = $rel . $fn;
            }
            $r = ca_receive($krfconn, [
                'companyid' => $c, 'subcompanyid' => $s, 'projectid' => $p,
                'clientid' => $_POST['clientid'] ?? '', 'amount' => $_POST['amount'] ?? 0, 'mode' => $_POST['mode'] ?? '',
                'date' => $_POST['date'] ?? '', 'utr' => $_POST['utr'] ?? '', 'remarks' => mb_substr(trim((string)($_POST['remarks'] ?? '')), 0, 300),
                'location' => mb_substr(trim((string)($_POST['location'] ?? '')), 0, 200),
                'receivedby' => mb_substr(trim((string)($_POST['receivedby'] ?? '')), 0, 200),
                'bankid' => trim((string)($_POST['bankid'] ?? '')),
                'loginid' => $loginid, 'loginname' => $loginname, 'receiptpath' => $path,
            ]);
            cl_json(['ok' => true] + $r);
        }

        case 'apply': {
            $r = ca_apply($krfconn, trim((string)($_POST['psono'] ?? '')), (float)($_POST['amount'] ?? 0),
                mb_substr(trim((string)($_POST['remark'] ?? '')), 0, 200), $loginid, $loginname);
            cl_json(['ok' => true] + $r);
        }

        case 'return': {
            $r = ca_return($krfconn, trim((string)($_POST['psono'] ?? '')), (float)($_POST['amount'] ?? 0),
                mb_substr(trim((string)($_POST['remark'] ?? '')), 0, 200), $loginid, $loginname);
            cl_json(['ok' => true] + $r);
        }

        case 'cancel_move': {
            $r = ca_cancel_move($krfconn, (int)($_POST['sno'] ?? 0), cl_cancel_remark(trim((string)($_POST['remark'] ?? '')), $loginname));
            cl_json(['ok' => true] + $r);
        }

        case 'cancel_receipt': {
            $r = ca_cancel_receipt($krfconn, (int)($_POST['sno'] ?? 0), cl_cancel_remark(trim((string)($_POST['remark'] ?? '')), $loginname));
            cl_json(['ok' => true] + $r);
        }

        case 'save_opening': {
            if ($roleid >= 3) throw new RuntimeException('Only admin can change an opening balance.');
            [$c, $s, $p] = cl_scope();
            $cid = trim((string)($_POST['clientid'] ?? ''));
            if (!ca_valid_client($cid)) throw new RuntimeException('Choose the customer.');
            $amt = round((float)($_POST['amount'] ?? 0), 2);
            $type = ($_POST['type'] ?? '') === 'Cr' ? 'Cr' : 'Dr';
            $date = cl_date($_POST['date'] ?? '', '');
            $rem = mb_substr(trim((string)($_POST['remarks'] ?? '')), 0, 300);
            if ($amt < 0) throw new RuntimeException('Amount cannot be minus. Choose Dr or Cr instead.');
            if ($date === '') throw new RuntimeException('Enter the opening date.');
            $name = ca_client_details($krfconn, [$cid])[$cid]['client_name'] ?? '';
            if ($amt <= 0) {
                $st = $krfconn->prepare("DELETE FROM krf_customer_opening_balance WHERE companyid = ? AND subcompanyid = ? AND projectid = ? AND clientid = ?");
                $st->bind_param('iiis', $c, $s, $p, $cid);
                $st->execute();
                $st->close();
                cl_json(['ok' => true, 'message' => 'Opening balance removed.']);
            }
            $st = $krfconn->prepare("INSERT INTO krf_customer_opening_balance (companyid, subcompanyid, projectid, clientid, clientname, amount, balance_type, asof_date, remarks, created_by)
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                                     ON DUPLICATE KEY UPDATE clientname = VALUES(clientname), amount = VALUES(amount), balance_type = VALUES(balance_type),
                                       asof_date = VALUES(asof_date), remarks = VALUES(remarks), updated_by = ?, updated_at = NOW()");
            $amtS = number_format($amt, 2, '.', '');
            $st->bind_param('iiissssssss', $c, $s, $p, $cid, $name, $amtS, $type, $date, $rem, $loginname, $loginname);
            if (!$st->execute()) throw new RuntimeException('Save failed: ' . $st->error);
            $st->close();
            cl_json(['ok' => true, 'message' => 'Opening balance saved.']);
        }

        case 'bill_info': {   // bill screen: customer advance of the order's customer
            $ord = ca_order($krfconn, trim((string)($_POST['psono'] ?? '')));
            if (!$ord) throw new RuntimeException('Order not found.');
            if (!ca_valid_client((string)$ord['clientid'])) throw new RuntimeException("Order {$ord['psono']} has no customer id.");
            $c = (int)$ord['companyid']; $s = (int)$ord['subcompanyid']; $p = (int)$ord['projectid'];
            $w = ca_wallet($krfconn, $c, $s, $p, (string)$ord['clientid']);
            $others = [];
            foreach (ca_customer_orders($krfconn, $c, $s, $p, (string)$ord['clientid']) as $o) {
                if ($o['psono'] === $ord['psono'] || $o['free'] <= 0.009) continue;
                $others[] = $o;
            }
            cl_json(['ok' => true, 'psono' => $ord['psono'], 'clientid' => $ord['clientid'], 'clientname' => $ord['clientname'],
                     'free' => $w['free'], 'unverified' => $w['unverified'], 'others' => $others]);
        }

        case 'missing_list': {   // payments saved with no customer id
            $st = $krfconn->prepare("SELECT t.sno, t.paymentdate, t.advanceamount, t.invoiceno, t.clientname, t.sourceofpayment, t.utrnumber, t.verification, t.purposeofpayment
                                     FROM advance_payment_transactions t
                                     WHERE (t.clientid IS NULL OR TRIM(t.clientid) IN ('', '0')) AND (t.tedit IS NULL OR t.tedit = '')
                                     ORDER BY t.paymentdate DESC, t.sno DESC");
            $st->execute();
            $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
            $st->close();
            $maps = ca_order_maps($krfconn);
            foreach ($rows as &$r) {
                [$cid, $cname, $psono] = ca_row_client($maps, (string)$r['invoiceno'], '', '');
                $r['order_clientid'] = ca_valid_client($cid) ? $cid : '';
                $r['order_clientname'] = ca_valid_client($cid) ? $cname : '';
            }
            unset($r);
            cl_json(['ok' => true, 'rows' => $rows]);
        }

        case 'missing_fix': {   // copy the customer id from the order to the payment row
            $sno = (int)($_POST['sno'] ?? 0);
            $st = $krfconn->prepare("SELECT sno, invoiceno, clientid FROM advance_payment_transactions WHERE sno = ? AND (tedit IS NULL OR tedit = '')");
            $st->bind_param('i', $sno);
            $st->execute();
            $r = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$r) throw new RuntimeException('Payment not found.');
            if (ca_valid_client(trim((string)$r['clientid']))) throw new RuntimeException('This payment already has a customer id.');
            $ord = ca_order($krfconn, (string)$r['invoiceno']);
            if (!$ord || !ca_valid_client((string)$ord['clientid'])) throw new RuntimeException('The order of this payment has no customer id either. Fix the order first.');
            $st = $krfconn->prepare("UPDATE advance_payment_transactions SET clientid = ?, clientname = IF(IFNULL(clientname, '') = '', ?, clientname)
                                     WHERE sno = ? AND (clientid IS NULL OR TRIM(clientid) IN ('', '0'))");
            $st->bind_param('ssi', $ord['clientid'], $ord['clientname'], $sno);
            $st->execute();
            $n = $st->affected_rows;
            $st->close();
            cl_json(['ok' => $n === 1, 'message' => $n === 1 ? "Customer {$ord['clientname']} ({$ord['clientid']}) set on this payment." : 'Nothing changed.']);
        }

        default:
            cl_json(['ok' => false, 'message' => 'Unknown action.'], 400);
    }
} catch (Throwable $e) {
    cl_json(['ok' => false, 'message' => $e->getMessage()]);
}
