<?php
/**
 * First lines of every procurement ajax file:
 * JSON only, login required, connections ready as $krf (karjeefarm), $acc (krf_accounting), $hrm (hrmplus).
 */
ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once dirname(__DIR__, 2) . '/connection.php';
require_once dirname(__DIR__) . '/functions/proc_functions.php';

proc_require_login();

/** @var mysqli $krfconn */
/** @var mysqli $mconn */
/** @var mysqli $hrmconn */
$krf = $krfconn;
$acc = $mconn;
$hrm = $hrmconn;
$action = proc_post('action');
