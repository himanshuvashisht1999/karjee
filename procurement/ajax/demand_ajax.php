<?php
/**
 * Procurement > Seed Requirement register. The calculation lives in functions/demand_functions.php
 * (also used by the Give Seeds for Sowing page).
 */
require_once dirname(__DIR__) . '/includes/ajax_boot.php';
require_once dirname(__DIR__) . '/functions/demand_functions.php';

try {
    switch ($action) {
        case 'register':
            proc_ok(dem_register($krf, proc_post('from'), proc_post('to')));
        case 'set_count':
            dem_set_count($krf, (int) proc_post('seed_id'), proc_post('count'));
            proc_ok([], 'Seeds per packet saved.');
        default:
            proc_fail('Unknown action.');
    }
} catch (Throwable $e) {
    proc_fail($e->getMessage());
}
