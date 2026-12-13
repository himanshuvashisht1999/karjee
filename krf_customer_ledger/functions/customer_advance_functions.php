<?php
/**
 * Customer Ledger & customer advance (krf_customer_ledger/).
 *
 * All money stays in advance_payment_transactions. Two new kinds of rows:
 *  - 'customeradvance': money received for a customer, not for one order. invoiceno = '' (empty).
 *    It starts unverified, like every payment, and can be used only after it is verified.
 *  - 'advanceapply': a pair of rows with one reference, moving money between the customer advance and an order:
 *      APL-...  customer advance -> order : minus row with invoiceno '' + plus row with invoiceno = psono
 *      RET-...  order -> customer advance : minus row on the order + plus row with invoiceno ''
 *    Both rows are verified. The order sees a normal plus (or minus) row, so every old screen that adds up an
 *    order's payments keeps working. At customer level the pair adds up to 0.
 * Customer advance balance = active 'customeradvance' (verified) + 'advanceapply' rows with invoiceno '' of the customer.
 *
 * The Customer Ledger is calculated, not stored: opening balance + bills (Dr) - money received (Cr).
 * Bills and order payments belong to the ORDER's customer (krf_provisional_sales_order.clientid): some old payment
 * rows have clientid 0 and a few bills/payments carry a second id of the same farmer.
 * remarks column is latin1: write "Rs." not the rupee sign.
 */

require_once dirname(__DIR__, 2) . '/krf-orderandsales/functions/order_balance_functions.php';

if (!function_exists('ca_order')) {

    define('CA_RECEIPT', 'customeradvance');
    define('CA_MOVE', 'advanceapply');
    define('CA_MODES', ['cash', 'cheque', 'upi']);   // same values as Payment Receive Receipt (paymentadvicemanual.php)

    function ca_mode_label(string $m): string
    {
        $k = strtolower(trim($m));
        return ['cash' => 'Cash', 'cheque' => 'Cheque', 'upi' => 'UPI / Bank'][$k] ?? trim($m);
    }

    function ca_money(float $v): string
    {
        return 'Rs. ' . number_format($v, 2);
    }

    /** Order header (provisional order, else sale order header). A sale order number is turned into its psono. */
    function ca_order(mysqli $db, string $no): ?array
    {
        $no = trim($no);
        if ($no === '') return null;
        foreach (["SELECT psono, companyid, subcompanyid, projectid, clientid, clientname, status FROM krf_provisional_sales_order WHERE psono = ? AND (tedit IS NULL OR tedit = '') LIMIT 1",
                  "SELECT psono, companyid, subcompanyid, projectid, clientid, clientname, status FROM krf_sales_order WHERE psono = ? ORDER BY id DESC LIMIT 1",
                  "SELECT psono, companyid, subcompanyid, projectid, clientid, clientname, status FROM krf_sales_order WHERE sono = ? ORDER BY id DESC LIMIT 1"] as $sql) {
            $st = $db->prepare($sql);
            if (!$st) continue;
            $st->bind_param('s', $no);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            if ($row) {
                if ((string)$row['psono'] !== $no) {
                    // came from a sono: prefer the provisional order header
                    $p = ca_order($db, (string)$row['psono']);
                    if ($p) return $p;
                }
                return $row;
            }
        }
        return null;
    }

    function ca_order_cancelled(array $o): bool
    {
        return in_array(strtolower(trim((string)($o['status'] ?? ''))), ['cancel', 'cancelled', 'deleted', 'removed'], true);
    }

    function ca_valid_client(string $cid): bool
    {
        $cid = trim($cid);
        return $cid !== '' && $cid !== '0';
    }

    /** Customer advance of one customer: verified money free to use, unverified money waiting, and the rows. */
    function ca_wallet(mysqli $db, int $c, int $s, int $p, string $clientid, bool $forUpdate = false): array
    {
        $out = ['free' => 0.0, 'unverified' => 0.0, 'rows' => []];
        if (!ca_valid_client($clientid)) return $out;
        $sql = "SELECT sno, clientid, clientname, advanceamount, verification, purposeofpayment, paymentdate, sourceofpayment,
                       utrnumber, paymentref_no, remarks, receivedby, receiptpath, allocated_datetime
                FROM advance_payment_transactions
                WHERE companyid = ? AND subcompanyid = ? AND projectid = ? AND clientid = ?
                  AND IFNULL(invoiceno, '') = '' AND purposeofpayment IN ('" . CA_RECEIPT . "', '" . CA_MOVE . "')
                  AND (tedit IS NULL OR tedit = '') AND transaction_type = 'Receipt'
                ORDER BY paymentdate ASC, sno ASC" . ($forUpdate ? ' FOR UPDATE' : '');
        $st = $db->prepare($sql);
        if (!$st) throw new RuntimeException('Prepare failed: ' . $db->error);
        $st->bind_param('iiis', $c, $s, $p, $clientid);
        $st->execute();
        $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();
        foreach ($rows as $r) {
            $amt = (float)$r['advanceamount'];
            $ver = strtolower(trim((string)$r['verification']));
            if ($r['purposeofpayment'] === CA_MOVE || $ver === 'verified') $out['free'] += $amt;
            elseif ($ver !== 'rejected') $out['unverified'] += $amt;
        }
        $out['free'] = round($out['free'], 2);
        $out['unverified'] = round($out['unverified'], 2);
        $out['rows'] = $rows;
        return $out;
    }

    function ca_new_ref(string $prefix): string
    {
        return $prefix . '-' . date('ymdHis') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
    }

    /** Writes the two rows of one move. $toOrder true: customer advance -> order, else order -> customer advance. */
    function ca_insert_move(mysqli $db, array $ord, float $amount, bool $toOrder, string $ref, string $remark, string $loginid, string $loginname): void
    {
        $ins = $db->prepare("
            INSERT INTO advance_payment_transactions
            (companyid, subcompanyid, projectid, clientid, clientname, advanceamount, otherdiscount, roundoffamount, utrnumber, paymentdate,
             purposeofpayment, invoiceno, sourceofpayment, receivedtoaccountid, paymentref_no, receivedby, receivedlocation, receiptpath,
             remarks, allocated_datetime, allocatedby, verification, verificationby, verificationat, transaction_type)
            VALUES (?, ?, ?, ?, ?, ?, 0, 0, ?, ?, '" . CA_MOVE . "', ?, 'Customer Advance', '', ?, ?, '', '', ?, NOW(), ?, 'verified', ?, NOW(), 'Receipt')");
        if (!$ins) throw new RuntimeException('Prepare failed: ' . $db->error);
        $psono = (string)$ord['psono'];
        $amtTxt = number_format($amount, 2);
        $extra = $remark !== '' ? ' | ' . $remark : '';
        $today = date('Y-m-d');
        $rows = $toOrder
            ? [[-$amount, '', "Customer advance Rs. {$amtTxt} used on order {$psono} by {$loginname}{$extra}"],
               [$amount, $psono, "Customer advance Rs. {$amtTxt} used on this order by {$loginname}{$extra}"]]
            : [[-$amount, $psono, "Rs. {$amtTxt} sent back to customer advance by {$loginname}{$extra}"],
               [$amount, '', "Rs. {$amtTxt} sent back from order {$psono} by {$loginname}{$extra}"]];
        foreach ($rows as [$amt, $inv, $rem]) {
            $amtStr = number_format($amt, 2, '.', '');
            $ins->bind_param('iiisssssssssss', $ord['companyid'], $ord['subcompanyid'], $ord['projectid'], $ord['clientid'], $ord['clientname'],
                $amtStr, $ref, $today, $inv, $ref, $loginname, $rem, $loginid, $loginid);
            if (!$ins->execute()) throw new RuntimeException('Save failed: ' . $ins->error);
        }
        $ins->close();
    }

    /** Checks an order for a move; returns the order header. */
    function ca_order_for_move(mysqli $db, string $psono): array
    {
        $ord = ca_order($db, $psono);
        if (!$ord) throw new RuntimeException("Order {$psono} not found.");
        if (ca_order_cancelled($ord)) throw new RuntimeException("Order {$ord['psono']} is cancelled.");
        if (!ca_valid_client((string)$ord['clientid'])) throw new RuntimeException("Order {$ord['psono']} has no customer id.");
        return $ord;
    }

    /** Uses customer advance on an order. */
    function ca_apply(mysqli $db, string $psono, float $amount, string $remark, string $loginid, string $loginname): array
    {
        $amount = round($amount, 2);
        if ($amount <= 0) throw new RuntimeException('Enter the amount to use.');
        $ord = ca_order_for_move($db, $psono);
        $db->begin_transaction();
        try {
            $w = ca_wallet($db, (int)$ord['companyid'], (int)$ord['subcompanyid'], (int)$ord['projectid'], (string)$ord['clientid'], true);
            if ($amount > $w['free'] + 0.009) {
                throw new RuntimeException('Customer advance free to use is only ' . ca_money($w['free']) . '.'
                    . ($w['unverified'] > 0.009 ? ' ' . ca_money($w['unverified']) . ' more is waiting for verification.' : ''));
            }
            $ref = ca_new_ref('APL');
            ca_insert_move($db, $ord, $amount, true, $ref, $remark, $loginid, $loginname);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }
        return ['ref' => $ref, 'psono' => $ord['psono'], 'message' => ca_money($amount) . " customer advance used on order {$ord['psono']} (Ref: {$ref})."];
    }

    /** Sends an order's free advance (verified, not used by its bills) back to the customer advance. */
    function ca_return(mysqli $db, string $psono, float $amount, string $remark, string $loginid, string $loginname): array
    {
        $amount = round($amount, 2);
        if ($amount <= 0) throw new RuntimeException('Enter the amount to send back.');
        $ord = ca_order_for_move($db, $psono);
        $db->begin_transaction();
        try {
            $f = ob_free_advance($db, (string)$ord['psono'], true);
            if ($amount > $f['free'] + 0.009) {
                throw new RuntimeException("Order {$ord['psono']} has only " . ca_money($f['free']) . ' advance free (verified and not used by its bills).');
            }
            $ref = ca_new_ref('RET');
            ca_insert_move($db, $ord, $amount, false, $ref, $remark, $loginid, $loginname);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }
        return ['ref' => $ref, 'psono' => $ord['psono'], 'message' => ca_money($amount) . " sent back from order {$ord['psono']} to customer advance (Ref: {$ref})."];
    }

    /** Cancels both rows of one move, if the side that got the money has not used it. */
    function ca_cancel_move(mysqli $db, int $sno, string $cancelRemark): array
    {
        $db->begin_transaction();
        try {
            $st = $db->prepare("SELECT paymentref_no FROM advance_payment_transactions WHERE sno = ? AND purposeofpayment = '" . CA_MOVE . "'");
            $st->bind_param('i', $sno);
            $st->execute();
            $ref = trim((string)($st->get_result()->fetch_assoc()['paymentref_no'] ?? ''));
            $st->close();
            if ($ref === '') throw new RuntimeException('This customer advance entry was not found.');
            $st = $db->prepare("SELECT sno, companyid, subcompanyid, projectid, clientid, advanceamount, invoiceno, tedit FROM advance_payment_transactions WHERE paymentref_no = ? AND purposeofpayment = '" . CA_MOVE . "' FOR UPDATE");
            $st->bind_param('s', $ref);
            $st->execute();
            $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
            $st->close();
            $ordRow = null;
            $walRow = null;
            foreach ($rows as $r) {
                if (trim((string)$r['invoiceno']) === '') $walRow = $r; else $ordRow = $r;
            }
            if (count($rows) !== 2 || !$ordRow || !$walRow) throw new RuntimeException("This customer advance entry ({$ref}) is incomplete. Ask Accounts to check it.");
            $act1 = trim((string)$ordRow['tedit']) === '';
            $act2 = trim((string)$walRow['tedit']) === '';
            if (!$act1 && !$act2) throw new RuntimeException("This entry ({$ref}) is already cancelled.");
            if (!$act1 || !$act2) throw new RuntimeException("One side of this entry ({$ref}) was already changed. Ask Accounts to check it.");
            $amt = round(abs((float)$ordRow['advanceamount']), 2);
            $psono = (string)$ordRow['invoiceno'];
            if ((float)$ordRow['advanceamount'] > 0) {
                // advance was used on the order: the order must still have it free
                $f = ob_free_advance($db, $psono, true);
                if ($f['free'] + 0.009 < $amt) {
                    throw new RuntimeException("Order {$psono} has already used this money in its bill (free there now: " . ca_money($f['free']) . '). Cancel that bill first.');
                }
            } else {
                // money was sent back to the customer advance: it must still be free there
                $w = ca_wallet($db, (int)$walRow['companyid'], (int)$walRow['subcompanyid'], (int)$walRow['projectid'], (string)$walRow['clientid'], true);
                if ($w['free'] + 0.009 < $amt) {
                    throw new RuntimeException('This money was already used from the customer advance (free now: ' . ca_money($w['free']) . '). Cancel that use first.');
                }
            }
            $up = $db->prepare("UPDATE advance_payment_transactions SET tedit = '1', teditremark = ?, transaction_type = 'Cancel' WHERE sno IN (?, ?)");
            $a = (int)$ordRow['sno'];
            $b = (int)$walRow['sno'];
            $up->bind_param('sii', $cancelRemark, $a, $b);
            if (!$up->execute()) throw new RuntimeException('Cancel failed: ' . $up->error);
            $up->close();
            $db->commit();
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }
        return ['message' => 'Customer advance entry of ' . ca_money($amt) . " ({$ref}) cancelled on both sides (order {$psono} and customer advance)."];
    }

    /** Receives money as customer advance (unverified until Accounts verify it). */
    function ca_receive(mysqli $db, array $d): array
    {
        $c = (int)$d['companyid'];
        $s = (int)$d['subcompanyid'];
        $p = (int)$d['projectid'];
        $cid = trim((string)$d['clientid']);
        $amount = round((float)$d['amount'], 2);
        $mode = trim((string)$d['mode']);
        $date = trim((string)$d['date']);
        $utr = trim((string)($d['utr'] ?? ''));
        if (!ca_valid_client($cid)) throw new RuntimeException('Choose the customer.');
        if ($amount <= 0) throw new RuntimeException('Enter the amount received.');
        if (!in_array($mode, CA_MODES, true)) throw new RuntimeException('Choose how the money was paid.');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d')) throw new RuntimeException('Enter a correct payment date (not in the future).');
        $bank = trim((string)($d['bankid'] ?? ''));
        $location = trim((string)($d['location'] ?? ''));
        $receivedBy = trim((string)($d['receivedby'] ?? ''));
        if ($mode === 'cash') {
            if ($receivedBy === '' || $location === '') throw new RuntimeException('Cash received by and received location are required.');
            $utr = '';
            $bank = '';
        } else {
            if ($utr === '') throw new RuntimeException($mode === 'cheque' ? 'Cheque / Transaction No is compulsory for Cheque payment.' : 'Transaction No / UTR Number is compulsory for UPI / Bank payment.');
            if ($bank === '') throw new RuntimeException('Please select deposited bank account.');
            $location = '';
            $receivedBy = '';
        }
        if (trim((string)($d['receiptpath'] ?? '')) === '') throw new RuntimeException('Proof of payment (photo or PDF) is compulsory.');
        if ($utr !== '') {
            $st = $db->prepare("SELECT sno, invoiceno, advanceamount FROM advance_payment_transactions WHERE utrnumber = ? AND (tedit IS NULL OR tedit = '') AND transaction_type = 'Receipt' LIMIT 1");
            $st->bind_param('s', $utr);
            $st->execute();
            $dup = $st->get_result()->fetch_assoc();
            $st->close();
            if ($dup) throw new RuntimeException("This reference number {$utr} is already saved (" . ca_money((float)$dup['advanceamount'])
                . ($dup['invoiceno'] !== '' ? " on order {$dup['invoiceno']}" : ' as customer advance') . ').');
        }
        $name = trim((string)($d['clientname'] ?? ''));
        $st = $db->prepare("SELECT client_name FROM krf_client_master WHERE client_id = ? LIMIT 1");
        $st->bind_param('s', $cid);
        $st->execute();
        $cm = $st->get_result()->fetch_assoc();
        $st->close();
        if (!$cm && $name === '') throw new RuntimeException("Customer {$cid} not found.");
        if ($cm) $name = (string)$cm['client_name'];
        $amtStr = number_format($amount, 2, '.', '');
        $remarks = trim((string)($d['remarks'] ?? ''));
        $loginid = (string)$d['loginid'];
        $loginname = (string)$d['loginname'];
        $receipt = (string)($d['receiptpath'] ?? '');
        if ($receivedBy === '') $receivedBy = $loginname;   // UPI / cheque: the person who entered it
        $ins = $db->prepare("
            INSERT INTO advance_payment_transactions
            (companyid, subcompanyid, projectid, clientid, clientname, advanceamount, otherdiscount, roundoffamount, utrnumber, paymentdate,
             purposeofpayment, invoiceno, sourceofpayment, receivedtoaccountid, paymentref_no, receivedby, receivedlocation, receiptpath,
             remarks, allocated_datetime, allocatedby, verification, transaction_type)
            VALUES (?, ?, ?, ?, ?, ?, 0, 0, ?, ?, '" . CA_RECEIPT . "', '', ?, ?, '', ?, ?, ?, ?, NULL, ?, 'unverified', 'Receipt')");
        if (!$ins) throw new RuntimeException('Prepare failed: ' . $db->error);
        $ins->bind_param('iiissssssssssss', $c, $s, $p, $cid, $name, $amtStr, $utr, $date, $mode, $bank, $receivedBy, $location, $receipt, $remarks, $loginid);
        if (!$ins->execute()) throw new RuntimeException('Save failed: ' . $ins->error);
        $sno = (int)$ins->insert_id;
        $ins->close();
        return ['sno' => $sno, 'message' => ca_money($amount) . " received as customer advance for {$name}. It can be used after Accounts verify it."];
    }

    /** Cancels a customer advance receipt that has not been used. */
    function ca_cancel_receipt(mysqli $db, int $sno, string $cancelRemark): array
    {
        $db->begin_transaction();
        try {
            $st = $db->prepare("SELECT * FROM advance_payment_transactions WHERE sno = ? AND purposeofpayment = '" . CA_RECEIPT . "' FOR UPDATE");
            $st->bind_param('i', $sno);
            $st->execute();
            $r = $st->get_result()->fetch_assoc();
            $st->close();
            if (!$r) throw new RuntimeException('Customer advance receipt not found.');
            if (trim((string)$r['tedit']) !== '' || $r['transaction_type'] !== 'Receipt') throw new RuntimeException('This receipt is already cancelled.');
            $amt = round((float)$r['advanceamount'], 2);
            if (strtolower((string)$r['verification']) === 'verified') {
                $w = ca_wallet($db, (int)$r['companyid'], (int)$r['subcompanyid'], (int)$r['projectid'], (string)$r['clientid'], true);
                if ($w['free'] + 0.009 < $amt) {
                    throw new RuntimeException('Part of this money is already used on orders (customer advance free now: ' . ca_money($w['free']) . '). Send it back from the order or cancel that use first.');
                }
            }
            $up = $db->prepare("UPDATE advance_payment_transactions SET tedit = '1', teditremark = ?, transaction_type = 'Cancel' WHERE sno = ?");
            $up->bind_param('si', $cancelRemark, $sno);
            if (!$up->execute()) throw new RuntimeException('Cancel failed: ' . $up->error);
            $up->close();
            $db->commit();
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }
        return ['message' => 'Customer advance receipt of ' . ca_money($amt) . ' cancelled.'];
    }

    /** Orders of a customer (not cancelled) with paid / billed / still to bill / free advance. */
    function ca_customer_orders(mysqli $db, int $c, int $s, int $p, string $clientid): array
    {
        $out = [];
        if (!ca_valid_client($clientid)) return $out;
        $st = $db->prepare("SELECT psono, status, created_at FROM krf_provisional_sales_order
                            WHERE clientid = ? AND companyid = ? AND subcompanyid = ? AND projectid = ? AND (tedit IS NULL OR tedit = '')
                              AND LOWER(IFNULL(status, '')) NOT IN ('cancel', 'cancelled', 'deleted', 'removed')
                            ORDER BY id ASC");
        $st->bind_param('siii', $clientid, $c, $s, $p);
        $st->execute();
        $res = $st->get_result();
        while ($o = $res->fetch_assoc()) {
            $f = ob_free_advance($db, (string)$o['psono']);
            // money the order still needs: its saved bills + what is still to bill - all money on the order
            $need = round(max(0.0, $f['billed'] + $f['unbilled'] - $f['paid']), 2);
            $out[] = array_merge($f, [
                'psono' => $o['psono'],
                'status' => $o['status'],
                'order_date' => !empty($o['created_at']) ? date('d-m-Y', strtotime($o['created_at'])) : '',
                'need' => $need,
            ]);
        }
        $st->close();
        return $out;
    }

    /* ------------------------------ Ledger ------------------------------ */

    /** psono => [clientid, clientname]; sono => psono. */
    function ca_order_maps(mysqli $db): array
    {
        $pso = [];
        $q = $db->query("SELECT psono, clientid, clientname FROM krf_sales_order WHERE IFNULL(psono, '') <> '' ORDER BY id ASC");
        while ($q && $r = $q->fetch_assoc()) $pso[(string)$r['psono']] = [(string)$r['clientid'], (string)$r['clientname']];
        $q = $db->query("SELECT psono, clientid, clientname FROM krf_provisional_sales_order WHERE IFNULL(psono, '') <> '' AND (tedit IS NULL OR tedit = '')");
        while ($q && $r = $q->fetch_assoc()) $pso[(string)$r['psono']] = [(string)$r['clientid'], (string)$r['clientname']];   // provisional order wins
        $so = [];
        $q = $db->query("SELECT sono, psono FROM krf_sales_order WHERE IFNULL(sono, '') <> '' AND IFNULL(psono, '') <> ''");
        while ($q && $r = $q->fetch_assoc()) $so[(string)$r['sono']] = (string)$r['psono'];
        return ['pso' => $pso, 'so' => $so];
    }

    /** Customer of a row that points at an order number (psono or sono); falls back to the row's own client. */
    function ca_row_client(array $maps, string $orderNo, string $ownCid, string $ownName): array
    {
        $orderNo = trim($orderNo);
        $psono = $orderNo;
        if ($orderNo !== '' && !isset($maps['pso'][$orderNo]) && isset($maps['so'][$orderNo])) $psono = $maps['so'][$orderNo];
        if ($orderNo !== '' && isset($maps['pso'][$psono]) && ca_valid_client($maps['pso'][$psono][0])) {
            return [$maps['pso'][$psono][0], $maps['pso'][$psono][1], $psono];
        }
        return [trim($ownCid), $ownName, $psono];
    }

    function ca_purpose_label(string $purpose, string $orderNo): string
    {
        $p = strtolower(trim($purpose));
        if ($p === CA_RECEIPT) return 'Customer advance';
        if (strpos($p, 'open sale') !== false) return 'Open sale payment';
        if ($p === 'paymentagainstinvoice' || strpos($p, 'balance') !== false) return 'Payment against bill';
        if (strpos($p, 'advance') !== false) return 'Advance on order';
        return $purpose !== '' ? $purpose : 'Payment';
    }

    /**
     * All ledger entries (every customer, or one). Each entry: clientid, clientname, date, kind (Bill / Receipt /
     * Discount / Refund), ref, order, detail, dr, cr, sort. Also unverified receipts (not in the ledger) per customer.
     * Customer moves (advanceapply) and order-to-order moves (advancetransfer) are left out: they add up to 0 for the customer.
     */
    function ca_ledger_entries(mysqli $db, int $c, int $s, int $p, ?string $onlyClient = null): array
    {
        $maps = ca_order_maps($db);
        $entries = [];
        $pending = [];   // clientid => unverified amount
        $names = [];

        $st = $db->prepare("SELECT id, invoiceno, invoicedate, psono, sono, clientid, clientname, payableamount, invoiceamount, status
                            FROM sales_invoice
                            WHERE companyid = ? AND subcompanyid = ? AND projectid = ?
                              AND LOWER(IFNULL(status, '')) <> 'cancelled' AND (tedit IS NULL OR tedit = '')");
        $st->bind_param('iii', $c, $s, $p);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            [$cid, $cname, $psono] = ca_row_client($maps, (string)($r['psono'] ?: $r['sono']), (string)$r['clientid'], (string)$r['clientname']);
            if ($onlyClient !== null && $cid !== $onlyClient) continue;
            $amt = round(ob_invoice_amount($r), 2);
            $names[$cid] = $names[$cid] ?? (string)$r['clientname'];
            $entries[] = ['clientid' => $cid, 'date' => (string)$r['invoicedate'], 'kind' => 'Bill', 'ref' => (string)$r['invoiceno'],
                          'order' => $psono, 'detail' => 'Sale bill' . (strtolower((string)$r['status']) !== 'dispatched' ? ' (' . $r['status'] . ')' : ''),
                          'dr' => $amt, 'cr' => 0.0, 'sort' => 1, 'id' => (int)$r['id']];
        }
        $st->close();

        $st = $db->prepare("SELECT sno, clientid, clientname, advanceamount, otherdiscount, paymentdate, purposeofpayment, invoiceno,
                                   sourceofpayment, utrnumber, paymentref_no, verification, transaction_type
                            FROM advance_payment_transactions
                            WHERE companyid = ? AND subcompanyid = ? AND projectid = ?
                              AND (tedit IS NULL OR tedit = '')
                              AND transaction_type IN ('Receipt', 'Retained Advance', 'Refund Pending', 'Refunded Receipt', 'Refund')
                              AND IFNULL(purposeofpayment, '') NOT IN ('advancetransfer', '" . CA_MOVE . "')");
        $st->bind_param('iii', $c, $s, $p);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            [$cid, $cname, $psono] = ca_row_client($maps, (string)$r['invoiceno'], (string)$r['clientid'], (string)$r['clientname']);
            if ($onlyClient !== null && $cid !== $onlyClient) continue;
            $names[$cid] = $names[$cid] ?? (string)$r['clientname'];
            $amt = round((float)$r['advanceamount'], 2);
            $disc = round((float)$r['otherdiscount'], 2);
            $ver = strtolower(trim((string)$r['verification']));
            $ref = trim((string)($r['utrnumber'] ?: $r['paymentref_no']));
            $mode = ca_mode_label((string)$r['sourceofpayment']);
            if ($r['transaction_type'] === 'Refund') {
                if ($ver === 'rejected') continue;
                $entries[] = ['clientid' => $cid, 'date' => (string)$r['paymentdate'], 'kind' => 'Refund', 'ref' => $ref, 'order' => $psono,
                              'detail' => 'Money paid back' . ($mode !== '' ? ' (' . $mode . ')' : ''), 'dr' => abs($amt), 'cr' => 0.0, 'sort' => 3, 'id' => (int)$r['sno']];
                continue;
            }
            if ($ver !== 'verified') {
                if ($ver !== 'rejected' && $amt > 0) $pending[$cid] = round(($pending[$cid] ?? 0) + $amt, 2);
                continue;
            }
            if (abs($amt) > 0.009) {
                $label = ca_purpose_label((string)$r['purposeofpayment'], $psono);
                if ($r['transaction_type'] === 'Retained Advance') $label = 'Advance kept after order cancel';
                $entries[] = ['clientid' => $cid, 'date' => (string)$r['paymentdate'], 'kind' => 'Receipt', 'ref' => $ref, 'order' => $psono,
                              'detail' => $label . ($mode !== '' ? ' - ' . $mode : ''), 'dr' => 0.0, 'cr' => $amt, 'sort' => 2, 'id' => (int)$r['sno']];
            }
            if ($disc > 0.009) {
                $entries[] = ['clientid' => $cid, 'date' => (string)$r['paymentdate'], 'kind' => 'Discount', 'ref' => $ref, 'order' => $psono,
                              'detail' => 'Discount allowed', 'dr' => 0.0, 'cr' => $disc, 'sort' => 2, 'id' => (int)$r['sno']];
            }
        }
        $st->close();

        usort($entries, function ($a, $b) {
            return [$a['date'], $a['sort'], $a['id']] <=> [$b['date'], $b['sort'], $b['id']];
        });
        return ['entries' => $entries, 'pending' => $pending, 'names' => $names];
    }

    /** Opening balances: clientid => [signed amount (Dr +, Cr -), row]. */
    function ca_openings(mysqli $db, int $c, int $s, int $p, ?string $onlyClient = null): array
    {
        $out = [];
        $sql = "SELECT * FROM krf_customer_opening_balance WHERE companyid = ? AND subcompanyid = ? AND projectid = ?" . ($onlyClient !== null ? ' AND clientid = ?' : '');
        $st = $db->prepare($sql);
        if (!$st) return $out;   // table not created yet
        if ($onlyClient !== null) $st->bind_param('iiis', $c, $s, $p, $onlyClient); else $st->bind_param('iii', $c, $s, $p);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) {
            $signed = round((float)$r['amount'] * ($r['balance_type'] === 'Cr' ? -1 : 1), 2);
            $out[(string)$r['clientid']] = ['signed' => $signed, 'row' => $r];
        }
        $st->close();
        return $out;
    }

    /** Customer advance free (verified) per customer, for the list page. */
    function ca_all_wallets(mysqli $db, int $c, int $s, int $p): array
    {
        $out = [];
        $st = $db->prepare("SELECT clientid,
                                   SUM(CASE WHEN purposeofpayment = '" . CA_MOVE . "' OR verification = 'verified' THEN advanceamount ELSE 0 END) AS free,
                                   SUM(CASE WHEN purposeofpayment = '" . CA_RECEIPT . "' AND verification = 'unverified' THEN advanceamount ELSE 0 END) AS unver
                            FROM advance_payment_transactions
                            WHERE companyid = ? AND subcompanyid = ? AND projectid = ? AND IFNULL(invoiceno, '') = ''
                              AND purposeofpayment IN ('" . CA_RECEIPT . "', '" . CA_MOVE . "')
                              AND (tedit IS NULL OR tedit = '') AND transaction_type = 'Receipt'
                            GROUP BY clientid");
        $st->bind_param('iii', $c, $s, $p);
        $st->execute();
        $res = $st->get_result();
        while ($r = $res->fetch_assoc()) $out[(string)$r['clientid']] = ['free' => round((float)$r['free'], 2), 'unverified' => round((float)$r['unver'], 2)];
        $st->close();
        return $out;
    }

    /** Customer master details for a list of ids. */
    function ca_client_details(mysqli $db, array $ids): array
    {
        $out = [];
        $ids = array_values(array_unique(array_filter(array_map('strval', $ids), 'ca_valid_client')));
        foreach (array_chunk($ids, 500) as $chunk) {
            $marks = implode(',', array_fill(0, count($chunk), '?'));
            $st = $db->prepare("SELECT client_id, client_name, phones, districtname, invoicing_address FROM krf_client_master WHERE client_id IN ($marks)");
            $st->bind_param(str_repeat('s', count($chunk)), ...$chunk);
            $st->execute();
            $res = $st->get_result();
            while ($r = $res->fetch_assoc()) $out[(string)$r['client_id']] = $r;
            $st->close();
        }
        return $out;
    }
}
