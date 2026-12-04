<?php
/**
 * Sales Order number (sono) generator.
 *
 * Old numbers were 'KF-CS-' + rand(0, 9999). With only 10,000 values and 2,000+ used,
 * about 1 in 4 new orders picked a number already taken; the INSERT failed on the
 * UNIQUE key (sales_order_no) and the Sales Order was silently not created.
 *
 * New numbers are sequential with 5+ digits (KF-CS-10001, KF-CS-10002, ...), so they
 * can never meet an old 4-digit number and never run out. Callers must still retry
 * on a duplicate-key error (two users saving at the same moment).
 */

if (!function_exists('generateUniqueSalesOrderNo')) {
    function generateUniqueSalesOrderNo($conn)
    {
        $next = 10001;
        $res = @$conn->query("SELECT MAX(CAST(SUBSTRING(sono, 7) AS UNSIGNED)) AS maxno
                              FROM krf_sales_order
                              WHERE sono REGEXP '^KF-CS-[0-9]{5,}$'");
        if ($res && ($row = $res->fetch_assoc()) && (int)$row['maxno'] >= $next) {
            $next = (int)$row['maxno'] + 1;
        }

        // Skip any number already present (safety net; normally the first one is free)
        for ($i = 0; $i < 100; $i++, $next++) {
            $cand = 'KF-CS-' . $next;
            $chk = @$conn->query("SELECT 1 FROM krf_sales_order WHERE sono = '" . $conn->real_escape_string($cand) . "' LIMIT 1");
            if ($chk && $chk->num_rows === 0) {
                return $cand;
            }
        }
        return 'KF-CS-' . $next;
    }
}

if (!function_exists('soStmtExecute')) {
    /**
     * Execute a prepared statement and report the result the same way whether
     * mysqli is set to throw exceptions or not. Returns [ok, errno, error].
     */
    function soStmtExecute($stmt)
    {
        try {
            $ok = $stmt->execute();
            return [$ok, $ok ? 0 : (int)$stmt->errno, $ok ? '' : (string)$stmt->error];
        } catch (\mysqli_sql_exception $e) {
            return [false, (int)$e->getCode(), $e->getMessage()];
        }
    }
}
