<?php
/**
 * Report > Sales Orders: shared by the page (index.php) and its JSON (ajax/sales_orders_ajax.php).
 */

/** Months of orders shown when the page opens (by booking date). */
const SOR_DEFAULT_MONTHS = 1;

/** Default booking date range: the last 1 month up to today, as ['from' => 'Y-m-d', 'to' => 'Y-m-d']. */
function sor_default_range(): array
{
    return [
        'from' => date('Y-m-d', strtotime('-' . SOR_DEFAULT_MONTHS . ' months')),
        'to'   => date('Y-m-d'),
    ];
}

/** Booking date range to use: the dates sent ('' = no limit on that side; missing or wrong = default). */
function sor_pick_range($from, $to): array
{
    $def = sor_default_range();
    $ok = function ($v, string $fallback): string {
        if ($v === null) return $fallback;
        $v = trim((string)$v);
        if ($v === '') return '';
        $d = DateTime::createFromFormat('Y-m-d', $v);
        return ($d && $d->format('Y-m-d') === $v) ? $v : $fallback;
    };
    $r = ['from' => $ok($from, $def['from']), 'to' => $ok($to, $def['to'])];
    if ($r['from'] !== '' && $r['to'] !== '' && $r['from'] > $r['to']) $r = ['from' => $r['to'], 'to' => $r['from']];
    return $r;
}
