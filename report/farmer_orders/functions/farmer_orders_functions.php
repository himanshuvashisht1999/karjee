<?php
/**
 * Report > Farmer Orders & Dispatch: shared by the page (index.php) and its JSON (ajax/farmer_orders_ajax.php).
 * Needs report/functions/stock_functions.php (os_is_status_admin).
 */

/** Months of orders shown by default (by order date). */
const FO_DEFAULT_MONTHS = 3;

/** Admin (login roles 0-3, same rule as the Open Stock admin filters) may choose any order dates. */
function fo_is_admin(): bool
{
    return function_exists('os_is_status_admin') && os_is_status_admin();
}

/** Default order date range: the last 3 months up to today, as ['from' => 'Y-m-d', 'to' => 'Y-m-d']. */
function fo_default_range(): array
{
    return [
        'from' => date('Y-m-d', strtotime('-' . FO_DEFAULT_MONTHS . ' months')),
        'to'   => date('Y-m-d'),
    ];
}

/**
 * Order date range to use. Admins: the dates they sent ('' = no limit on that side; a missing value = default).
 * Everyone else: always the default range, whatever was sent.
 */
function fo_pick_range($from, $to): array
{
    $def = fo_default_range();
    if (!fo_is_admin()) return $def;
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
