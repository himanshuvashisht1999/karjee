<?php 
ob_start();
@ini_set('display_errors', 0);
@ini_set('display_startup_errors', 0);
error_reporting(0);
require('../../connection.php');
require('../functions/admin_functionmaster.php');
require('../functions/comanphp_functions.php');
require('../functions/hrm_FunctionMaster.php');
require('../functions/hrm_insertupdatesalary_functions.php');
require('../pdfroutines/tcpdf/tcpdf.php');
@ini_set('display_errors', 0);
error_reporting(0);
$action=$_GET['action'];
if($action=="EmployeelistforCalculateAttendancehtml"){
    $companyid = $_POST['companyid'] ?? null;
    $subcompanyid = $_POST['subcompanyid'] ?? null;
    $projectid = $_POST['projectid'] ?? null;
    $salaryyearmonth = $_POST['salaryyearmonth'] ?? null;
    $salaryyearmonthexp = explode("-", $salaryyearmonth);
    $attyear = $salaryyearmonthexp[0];
    $attmonth = $salaryyearmonthexp[1];
    $emplist = fetchEmployeeDataForSalaryCalculation($hrmconn, $companyid, $subcompanyid, $projectid, $attyear, $attmonth);
    $emplt='';
    if(count($emplist)>0){
        $sno=1;
        $empname="";
        foreach ($emplist as $eemkey) {
            $empname = $eemkey['FirstName'].' '.$eemkey['MiddleName'].' '.$eemkey['LastName'];

            // employee salary details
            $empsl=fetchEmployeeSalaryData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $eemkey['EmployeeID'], $salaryyearmonth);
            $empsalary =0;
            if(count($empsl)>0){
                $emkkey = $empsl[0];
                $empsalary = floatval($emkkey['BasicSalary'] + $emkkey['HRA'] + $emkkey['ConveyanceAllowance'] + $emkkey['SpecialAllowance'] + $emkkey['Deductions']);
            }


            // check if already exist salary attendance
            $empatt=fetchEmployeeCalculatedAttendance($hrmconn, $companyid, $subcompanyid, $projectid, $attyear, $attmonth, "EmployeeID", $eemkey['EmployeeID']);
            $daysinmonth=0;
            $workingdaysinmonth =0;    
            $CalculatedPresentDays=0;
            $empHoliDays = 0;
            $empWeekOffcount = 0;
            if(count($empatt)>0){
                $CalculatedPresentDays =$empatt[0]['CalculatedPresentDays']; 
                // TotalDaysInMonth,WorkingDaysInMonth,WeekOffDays
                $daysinmonth = $empatt[0]['TotalDaysInMonth'];
                $workingdaysinmonth = $empatt[0]['WorkingDaysInMonth'];
                $empWeekOffcount = $empatt[0]['WeekOffDays'];
                $empHoliDays = $empatt[0]['HoliDays'];
            }else{
                // $daysinmonth=getDaysInMonthForSalary($attyear,$attmonth);
                // $workingdaysinmonth = getWorkingDaysInMonth($hrmconn, $companyid, $subcompanyid, $projectid, $eemkey['EmployeeID'], $attyear, $attmonth);
                // $empWeekOffcount = getEmployeeWeekOffCountInMonth($hrmconn, $companyid, $subcompanyid, $projectid, $eemkey['EmployeeID'], $attyear, $attmonth);
                // $empHoliDays = getHoliDaysInMonth($hrmconn, $companyid, $subcompanyid, $projectid, $eemkey['EmployeeID'], $attyear, $attmonth);
            }

            $emplt .= '<tr data-companyid="'.$companyid.'" data-subcompanyid="'.$subcompanyid.'" data-projectid="'.$projectid.'" data-employeeid="'.$eemkey['EmployeeID'].'" data-employeename="'.$empname.'" data-attendanceyear="'.$attyear.'" data-attendancemonth="'.$attmonth.'">
               <td>'.$sno.'</td>
               <td>'.$empname.'</td>
               <td>'.$empsalary.'</td>
               <td>'.$daysinmonth.'</td>
               <td>'.$empHoliDays.'</td>
               <td>'.$empWeekOffcount.'</td>
               <td>'.$workingdaysinmonth.'</td>
               <td><input type="number" class="form-control presentdays" value="'.$CalculatedPresentDays.'" /></td>
           </tr>';
            $sno++;
        }
    }else{
        $emplt .= '<tr><td colspan="8" class="text-center">No employees found for the selected salary month.</td></tr>';
    }
    echo json_encode($emplt);    
}else if($action=="EmployeeSalaryforpayslip"){
    $companyid = $_POST['companyid'];
    $subcompanyid = $_POST['subcompanyid'];
    $projectid = $_POST['projectid'];
    $salaryyear = $_POST['salaryyear'];
    $salarymonth = $_POST['salarymonth'];
    $shortby = $_POST['shortby'];
    $shortbyvalue = $_POST['shortbyvalue'];
    if($shortby=="all"){
        $shortby = "salarymonth";
        $shortbyvalue = $salarymonth; 
    }
    
    $empcldSl=getEmployeeCalculatedSalary($hrmconn, $companyid, $subcompanyid, $projectid, $salaryyear, $salarymonth, $shortby, $shortbyvalue);
    $contribMap = getEmployerContributionsMap($hrmconn, $companyid, $subcompanyid, $projectid, $salaryyear, $salarymonth);
    $payslipdata=[];
    if(count($empcldSl)>0){
        foreach ($empcldSl as $slckey) {
            // employee data
            $empdata = fetchEmployeeData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $slckey['EmployeeID']);
            $EmployeeName = "";
            $DateOfBirth = "";
            $DateOfJoining = "";
            $DesignationID = "";
            $Email = "";
            $MobileNo = "";
            $PanNumber = "";
            $DOJDMY ="";
            $DesignationName ="";
            $DepartmentName="";
            if(count($empdata)>0){
                $EmployeeName = $empdata[0]['FullName'];
                $DateOfBirth = $empdata[0]['DateOfBirth'];
                if($empdata[0]['DateOfJoining']){
                    $DOJDMY = date('d-M-Y', strtotime($empdata[0]['DateOfJoining']));
                }
                $DateOfJoining = $empdata[0]['DateOfJoining'];
                if($empdata[0]['DesignationID']){
                    $DsN=fetchDesignationsMaster($hrmconn,$companyid, 'DesignationID', $empdata[0]['DesignationID']);
                    $DesignationName = $DsN[0]['DesignationName']; 
                }
                $DesignationID = $empdata[0]['DesignationID'];
                if($empdata[0]['DepartmentID']){
                    $DpI=fetchDepartmentMaster($hrmconn,$companyid, 'DepartmentID', $empdata[0]['DepartmentID']);
                    $DepartmentName=$DpI[0]['DepartmentName'];
                }

                $Email = $empdata[0]['Email'];
                $MobileNo = $empdata[0]['MobileNo'];
                $PanNumber = $empdata[0]['PanNumber'];
            }

            // Employee Attendance Data
            $attdata = fetchEmployeeCalculatedAttendance($hrmconn, $companyid, $subcompanyid, $projectid, $salaryyear, $salarymonth, 'EmployeeID', $slckey['EmployeeID']);
            $TotalDaysInMonth = "";
            $WorkingDaysInMonth = "";
            $PresentDays = "";
            $AbsentDays = "";
            $CalculatedPresentDays = "";
            if(count($attdata)>0){
                $TotalDaysInMonth = $attdata[0]['TotalDaysInMonth'];
                $WorkingDaysInMonth = $attdata[0]['WorkingDaysInMonth'];
                $PresentDays = $attdata[0]['PresentDays'];
                $AbsentDays = $attdata[0]['AbsentDays'];
                $CalculatedPresentDays = !empty($attdata[0]['TotalPayableDays']) ? $attdata[0]['TotalPayableDays'] : $attdata[0]['CalculatedPresentDays'];
            } else {
                $CalculatedPresentDays = $slckey['CalculatedPresentDays'] ?? 0;
            }

            // Employee Deductions
            $ddctdata = getEmployeeSalaryDeductions($hrmconn, $companyid, $subcompanyid, $projectid, $slckey['EmployeeID'], $salaryyear, $salarymonth);
            $EPFDeduction=0;
            $ESICDeduction=0;
            $IncomeTaxDeduction=0;
            $otherDeduction=0;
            if(count($ddctdata)>0){
                foreach ($ddctdata as $ddctkey) {
                    if($ddctkey['DeductionId']==1){
                        $EPFDeduction = $ddctkey['DeductionAmount'];
                    }else if($ddctkey['DeductionId']==3){
                        $ESICDeduction = $ddctkey['DeductionAmount'];
                    }else if($ddctkey['DeductionId']==4){
                        $IncomeTaxDeduction = $ddctkey['DeductionAmount'];
                    }else{
                        $otherDeduction +=  $ddctkey['DeductionAmount'];
                    }
                }
            }

            $calculatedNetSalary = floatval(
                ($slckey['BasicSalary'] ?? 0) + 
                ($slckey['HRA'] ?? 0) + 
                ($slckey['Conveyance'] ?? 0) + 
                ($slckey['Allowances'] ?? 0) + 
                ($slckey['OvertimePay'] ?? 0) + 
                ($slckey['ArrearAmount'] ?? 0)
            ) - (
                floatval($EPFDeduction) + 
                floatval($ESICDeduction) + 
                floatval($IncomeTaxDeduction) + 
                floatval($otherDeduction) + 
                floatval($slckey['AdvanceDeduction'] ?? 0)
            );

            $finalNetSalary = number_format(max(0, $calculatedNetSalary), 2, '.', '');
            $eidInt = (int)($slckey['EmployeeID'] ?? 0);
            $employerEPF = isset($contribMap['epf'][$eidInt])
                ? $contribMap['epf'][$eidInt]
                : (floatval($EPFDeduction) > 0 ? floatval(calculatePFDetails_Salary($slckey['BasicSalary'] ?? 0)['total_employer_cost'] ?? 0) : 0);
            $employerESIC = isset($contribMap['esic'][$eidInt])
                ? $contribMap['esic'][$eidInt]
                : (floatval($ESICDeduction) > 0 ? round(floatval($slckey['BasicSalary'] ?? 0) * 0.0325, 2) : 0);

            $payslipdata[]=array('EmployeeID'=>$slckey['EmployeeID'], 'EmployeeName'=>$EmployeeName, 'DateOfBirth'=>$DateOfBirth, 'DateOfJoining'=>$DateOfJoining, 'DesignationName'=>$DesignationName, 'DepartmentName'=>$DepartmentName, 'Email'=>$Email, 'MobileNo'=>$MobileNo, 'TotalDaysInMonth'=>$TotalDaysInMonth, 'PresentDays'=>$PresentDays, 'AbsentDays'=>$AbsentDays, 'CalculatedPresentDays'=>$CalculatedPresentDays, 'EPFDeduction'=>$EPFDeduction, 'ESICDeduction'=>$ESICDeduction, 'EmployerEPF'=>round($employerEPF, 2), 'EmployerESIC'=>round($employerESIC, 2), 'IncomeTaxDeduction'=>$IncomeTaxDeduction, 'otherDeduction'=>$otherDeduction, 'AdvanceDeduction'=>$slckey['AdvanceDeduction']??'0.00', 'GrossSalary'=>$slckey['GrossSalary']??'0.00', 'BasicSalary'=>$slckey['BasicSalary']??'0.00', 'HRA'=>$slckey['HRA']??'0.00', 'Conveyance'=>$slckey['Conveyance']??'0.00', 'Allowances'=>$slckey['Allowances']??'0.00', 'ArrearAmount'=>$slckey['ArrearAmount']??'0.00', 'NetSalary'=>$finalNetSalary, 'SalaryID'=>$slckey['SalaryID'], 'SalaryYear'=>$slckey['SalaryYear'], 'SalaryMonth'=>$slckey['SalaryMonth']);

        }
    }
    echo json_encode($payslipdata);
}else if($action=="fetchEmployeeSalaryFromMaster_callback"){
    $companyid = $_POST['companyid'];
    $subcompanyid = $_POST['subcompanyid'];
    $projectid = $_POST['projectid'];
    $EmployeeId = $_POST['EmployeeId'];
    $empSalary=fetchEmployeeSalaryData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $EmployeeId);
    echo json_encode($empSalary);
}else if($action=="fetchEmployeeAdvanceFromMaster"){
    $companyid = $_POST['companyid'];
    $subcompanyid = $_POST['subcompanyid'];
    $projectid = $_POST['projectid'];
    $shortby = $_POST['shortby'];
    $shortbyvalue = $_POST['shortbyvalue'];
    $empSalary=fetchEmployeeAdvanceMasterData($hrmconn, $companyid, $subcompanyid, $projectid, $shortby, $shortbyvalue);
    echo json_encode($empSalary);
}else if($action=="fetchEmployeeAdvanceDetailsHistory"){
    try {
        $companyid = $_POST['companyid'] ?? '';
        $subcompanyid = $_POST['subcompanyid'] ?? '';
        $projectid = $_POST['projectid'] ?? '';
        $EmployeeID = $_POST['EmployeeID'] ?? '';

        // Allocations
        $allocations = [];
        $stmt1 = $hrmconn->prepare("SELECT AdvanceID, EmployeeID, AdvanceAmount, DeductionPerMonth, AdvanceDate, Remarks, Status, request_no, CreatedAt, CreatedAt AS created_at FROM hrm_EmployeeAdvance WHERE EmployeeID = ? AND (Status IS NULL OR Status <> 'Rejected') ORDER BY AdvanceID ASC");
        if($stmt1){
            $stmt1->bind_param("s", $EmployeeID);
            $stmt1->execute();
            $res1 = $stmt1->get_result();
            while($r = $res1->fetch_assoc()){
                $dateVal = (!empty($r['AdvanceDate']) && $r['AdvanceDate'] != '0000-00-00') ? $r['AdvanceDate'] : ($r['CreatedAt'] ?? '');
                $r['FormattedDate'] = !empty($dateVal) ? date('d-M-Y', strtotime($dateVal)) : '-';
                $r['AdvanceRemark'] = $r['Remarks'] ?? '';
                // Edit / delete rules (amount & date are locked once paid or deducted)
                $r['LockReason'] = advanceLockReason($hrmconn, $conn, $r, $projectid);
                $allocations[] = $r;
            }
            $stmt1->close();
        }

        // Deductions
        $deductions = [];
        $stmt2 = $hrmconn->prepare("SELECT id, EmployeeID, TransactionDate, DebitAmount, CreditAmount, BalanceAmount, Description, MonthYearSalary, TransactionType, PaymentType, CreatedAt, CreatedAt AS created_at FROM hrm_EmployeeAdvanceSummary WHERE EmployeeID = ? ORDER BY id ASC");
        if($stmt2){
            $stmt2->bind_param("s", $EmployeeID);
            $stmt2->execute();
            $res2 = $stmt2->get_result();
            while($r = $res2->fetch_assoc()){
                $dateVal = !empty($r['TransactionDate']) ? $r['TransactionDate'] : (!empty($r['MonthYearSalary']) ? $r['MonthYearSalary'] : ($r['CreatedAt'] ?? ''));
                $r['FormattedDate'] = (!empty($dateVal) && $dateVal != '0000-00-00') ? date('d-M-Y', strtotime($dateVal)) : (!empty($r['MonthYearSalary']) ? $r['MonthYearSalary'] : '-');
                $deductions[] = $r;
            }
            $stmt2->close();
        }

        // Employee Data
        $empData = fetchEmployeeData($hrmconn, $companyid, $subcompanyid, $projectid, 'EmployeeID', $EmployeeID);
        if (empty($empData)) {
            $altStm = $hrmconn->prepare("SELECT em.*, CONCAT_WS(' ', IFNULL(em.TitleName, ''), IFNULL(em.FirstName, ''), IFNULL(em.MiddleName, ''), IFNULL(em.LastName, '')) AS FullName FROM hrm_EmployeesMaster em WHERE em.EmployeeID = ?");
            if ($altStm) {
                $altStm->bind_param("s", $EmployeeID);
                $altStm->execute();
                $altRes = $altStm->get_result();
                if ($altRow = $altRes->fetch_assoc()) {
                    $empData = [$altRow];
                }
                $altStm->close();
            }
        }
        $empName = !empty($empData) ? trim(($empData[0]['TitleName'] ?? '') . ' ' . ($empData[0]['FirstName'] ?? '') . ' ' . ($empData[0]['MiddleName'] ?? '') . ' ' . ($empData[0]['LastName'] ?? '')) : '';
        if (empty($empName) && !empty($empData[0]['FullName'])) {
            $empName = trim($empData[0]['FullName']);
        }

        echo json_encode([
            'status' => 'success',
            'EmployeeID' => $EmployeeID,
            'EmployeeName' => $empName,
            'allocations' => $allocations,
            'deductions' => $deductions
        ]);
    } catch (Throwable $e) {
        echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage()
        ]);
    }
    exit;
}else if($action=="fetchAllEmployeeAdvanceEntries"){
    // Advance History: every "Add To Advance" entry of the project (newest first)
    $projectid   = $_POST['projectid'] ?? '';
    $showDeleted = ($_POST['showDeleted'] ?? '') === '1';
    $sql = "SELECT a.AdvanceID, a.EmployeeID, a.AdvanceDate, a.AdvanceAmount, a.DeductionPerMonth, a.Remarks, a.Status,
                   a.request_no, a.CreatedAt, a.UpdatedAt,
                   IF(e.EmployeeID IS NULL OR NOT (e.tedit IS NULL OR e.tedit = '') OR e.Status = 'Resigned', 1, 0) AS EmpInactive,
                   TRIM(REPLACE(CONCAT_WS(' ', IFNULL(e.TitleName,''), IFNULL(e.FirstName,''), IFNULL(e.MiddleName,''), IFNULL(e.LastName,'')), '  ', ' ')) AS FullName
            FROM hrm_EmployeeAdvance a
            LEFT JOIN hrm_EmployeesMaster e ON e.EmployeeID = a.EmployeeID AND e.projectid = a.ProjectID
            WHERE a.ProjectID = ? " . ($showDeleted ? "" : "AND (a.Status IS NULL OR a.Status <> 'Rejected') ") . "
            ORDER BY a.AdvanceDate DESC, a.AdvanceID DESC";
    $st = $hrmconn->prepare($sql);
    $st->bind_param("s", $projectid);
    $st->execute();
    $res = $st->get_result();
    $rows = [];
    while ($r = $res->fetch_assoc()) {
        $d = (!empty($r['AdvanceDate']) && $r['AdvanceDate'] != '0000-00-00') ? $r['AdvanceDate'] : '';
        $r['FormattedDate'] = $d ? date('d-M-Y', strtotime($d)) : '-';
        $r['AddedOn'] = !empty($r['CreatedAt']) ? date('d-M-Y h:i A', strtotime($r['CreatedAt'])) : '-';
        $r['LockReason'] = ($r['Status'] === 'Rejected') ? 'this advance is deleted.' : advanceLockReason($hrmconn, $conn, $r, $projectid);
        $rows[] = $r;
    }
    $st->close();
    echo json_encode(['status' => 'success', 'entries' => $rows]);
    exit;
}else if($action=="updateEmployeeAdvanceEntry" || $action=="deleteEmployeeAdvanceEntry"){
    // Edit / delete one advance from the Advance Details ledger
    $companyid    = $_POST['companyid'] ?? '';
    $subcompanyid = $_POST['subcompanyid'] ?? '';
    $projectid    = $_POST['projectid'] ?? '';
    $EmployeeID   = $_POST['EmployeeID'] ?? '';
    $AdvanceID    = intval($_POST['AdvanceID'] ?? 0);
    $loginname    = trim($_POST['loginname'] ?? '');

    $st = $hrmconn->prepare("SELECT * FROM hrm_EmployeeAdvance WHERE AdvanceID = ? AND EmployeeID = ? AND ProjectID = ? AND (Status IS NULL OR Status <> 'Rejected') LIMIT 1");
    $st->bind_param("iss", $AdvanceID, $EmployeeID, $projectid);
    $st->execute();
    $adv = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$adv) {
        echo json_encode(['status' => 'error', 'message' => 'Advance entry not found (it may have been deleted already).']);
        exit;
    }
    $lockReason = advanceLockReason($hrmconn, $conn, $adv, $projectid);
    $requestNo  = trim((string)($adv['request_no'] ?? ''));
    $stamp      = date('Y-m-d H:i:s') . ($loginname !== '' ? ' by ' . $loginname : '');

    if ($action == "deleteEmployeeAdvanceEntry") {
        if ($lockReason !== '') {
            echo json_encode(['status' => 'error', 'message' => 'Cannot delete: ' . $lockReason]);
            exit;
        }
        $reason = trim($_POST['reason'] ?? '');
        $hrmconn->begin_transaction();
        $conn->begin_transaction();
        try {
            // kept as "Rejected" for history; totals and payroll skip Rejected entries
            $newRemark = trim(($adv['Remarks'] ?? '') . ' [Deleted ' . $stamp . ($reason !== '' ? ': ' . $reason : '') . ']');
            $u = $hrmconn->prepare("UPDATE hrm_EmployeeAdvance SET Status = 'Rejected', Remarks = ? WHERE AdvanceID = ?");
            $u->bind_param("si", $newRemark, $AdvanceID);
            if (!$u->execute()) throw new Exception($u->error);
            $u->close();

            if ($requestNo !== '') {
                // cancel the unpaid payment request in accounting (same way accounting removes rows)
                $tremark = 'Advance deleted from payroll' . ($reason !== '' ? ': ' . $reason : '');
                foreach (['tbl_paymentrequest', 'tbl_paymentrequest_breakdown'] as $tbl) {
                    $r = $conn->prepare("UPDATE $tbl SET tedit = ?, tedit_remark = ?, uploadflag = NULL WHERE request_no = ? AND projectid = ? AND (tedit IS NULL OR tedit = '')");
                    $r->bind_param("ssss", $stamp, $tremark, $requestNo, $projectid);
                    if (!$r->execute()) throw new Exception($r->error);
                    $r->close();
                }
            }
            $hrmconn->commit();
            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'Advance deleted' . ($requestNo !== '' ? ' and payment request ' . $requestNo . ' cancelled.' : '.')]);
        } catch (Throwable $e) {
            $hrmconn->rollback();
            $conn->rollback();
            echo json_encode(['status' => 'error', 'message' => 'Delete failed: ' . $e->getMessage()]);
        }
        exit;
    }

    // ---- update ----
    $newDate   = trim($_POST['AdvanceDate'] ?? '');
    $newAmount = round(floatval($_POST['AdvanceAmount'] ?? 0), 2);
    $newDed    = round(floatval($_POST['DeductionPerMonth'] ?? 0), 2);
    $newRemark = trim($_POST['Remarks'] ?? '');
    $oldAmount = round(floatval($adv['AdvanceAmount']), 2);
    $oldDate   = (string)$adv['AdvanceDate'];

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $newDate) || !strtotime($newDate)) {
        echo json_encode(['status' => 'error', 'message' => 'Enter a valid Advance Date.']);
        exit;
    }
    if ($newAmount <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Advance Amount must be more than 0.']);
        exit;
    }
    if ($newDed < 0 || $newDed > $newAmount) {
        echo json_encode(['status' => 'error', 'message' => 'Monthly Deduction must be between 0 and the Advance Amount.']);
        exit;
    }
    if ($lockReason !== '' && ($newAmount != $oldAmount || $newDate !== $oldDate)) {
        echo json_encode(['status' => 'error', 'message' => 'Amount and date cannot be changed: ' . $lockReason . ' Only Monthly Deduction and Remark can be changed.']);
        exit;
    }

    $hrmconn->begin_transaction();
    $conn->begin_transaction();
    try {
        $u = $hrmconn->prepare("UPDATE hrm_EmployeeAdvance SET AdvanceDate = ?, AdvanceAmount = ?, DeductionPerMonth = ?, Remarks = ?, UpdatedAt = CURRENT_TIMESTAMP WHERE AdvanceID = ?");
        $u->bind_param("sddsi", $newDate, $newAmount, $newDed, $newRemark, $AdvanceID);
        if (!$u->execute()) throw new Exception($u->error);
        $u->close();

        // keep the unpaid payment request in step with the advance
        if ($requestNo !== '' && $lockReason === '') {
            $amtStr = (string)$newAmount;
            $r = $conn->prepare("UPDATE tbl_paymentrequest SET before_editamount = IF(request_amount <> ?, request_amount, before_editamount), request_amount = ?, paymentduedate = ?, uploadflag = NULL WHERE request_no = ? AND projectid = ? AND (tedit IS NULL OR tedit = '')");
            $r->bind_param("sssss", $amtStr, $amtStr, $newDate, $requestNo, $projectid);
            if (!$r->execute()) throw new Exception($r->error);
            $r->close();
            $r = $conn->prepare("UPDATE tbl_paymentrequest_breakdown SET before_editamount = IF(ammount <> ?, ammount, before_editamount), ammount = ?, taxableamount = ?, description = ?, uploadflag = NULL WHERE request_no = ? AND projectid = ? AND (tedit IS NULL OR tedit = '')");
            $r->bind_param("ssssss", $amtStr, $amtStr, $amtStr, $newRemark, $requestNo, $projectid);
            if (!$r->execute()) throw new Exception($r->error);
            $r->close();
        }
        $hrmconn->commit();
        $conn->commit();
        echo json_encode(['status' => 'success', 'message' => 'Advance updated' . (($requestNo !== '' && $lockReason === '' && $newAmount != $oldAmount) ? ' (payment request ' . $requestNo . ' amount also updated).' : '.')]);
    } catch (Throwable $e) {
        $hrmconn->rollback();
        $conn->rollback();
        echo json_encode(['status' => 'error', 'message' => 'Update failed: ' . $e->getMessage()]);
    }
    exit;
}

if (!function_exists('getActualHrmTableName')) {
    function getActualHrmTableName($conn, $name) {
        static $cache = [];
        $key = strtolower($name);
        if (isset($cache[$key])) return $cache[$key];
        $q = @$conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($name) . "'");
        if ($q && $q->num_rows > 0) {
            $row = $q->fetch_array();
            $cache[$key] = $row[0];
            return $row[0];
        }
        $all = @$conn->query("SHOW TABLES");
        if ($all) {
            while ($row = $all->fetch_array()) {
                if (strcasecmp($row[0], $name) === 0) {
                    $cache[$key] = $row[0];
                    return $row[0];
                }
            }
        }
        $cache[$key] = $name;
        return $name;
    }
}

if (!function_exists('ensureEmployeeArrearTableExists')) {
    function ensureEmployeeArrearTableExists($hrmconn) {
        static $checked = false;
        if ($checked) return;
        try {
            $tblArrear = getActualHrmTableName($hrmconn, 'hrm_employeearrear');
            $sql = "CREATE TABLE IF NOT EXISTS `{$tblArrear}` (
              `ArrearID` int(11) NOT NULL AUTO_INCREMENT,
              `CompanyID` varchar(50) DEFAULT NULL,
              `SubCompanyID` varchar(50) DEFAULT NULL,
              `ProjectID` varchar(50) DEFAULT NULL,
              `EmployeeID` int(11) NOT NULL,
              `SalaryYear` int(4) NOT NULL,
              `SalaryMonth` int(2) NOT NULL,
              `ArrearAmount` decimal(12,2) NOT NULL DEFAULT 0.00,
              `ArrearDate` date DEFAULT NULL,
              `ArrearType` varchar(100) DEFAULT 'Salary Revision',
              `Remarks` text DEFAULT NULL,
              `Status` varchar(20) DEFAULT 'Approved',
              `SalaryID` int(11) DEFAULT NULL,
              `CreatedBy` varchar(100) DEFAULT NULL,
              `CreatedAt` timestamp NOT NULL DEFAULT current_timestamp(),
              `UpdatedAt` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
              PRIMARY KEY (`ArrearID`),
              KEY `idx_emp_month` (`EmployeeID`,`SalaryYear`,`SalaryMonth`),
              KEY `idx_project` (`ProjectID`),
              KEY `idx_status` (`Status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
            @$hrmconn->query($sql);

            $tblSalary = getActualHrmTableName($hrmconn, 'hrm_employeecalculatedsalary');
            $checkCol = @$hrmconn->query("SHOW COLUMNS FROM `{$tblSalary}` LIKE 'ArrearAmount'");
            if ($checkCol && $checkCol->num_rows == 0) {
                @$hrmconn->query("ALTER TABLE `{$tblSalary}` ADD COLUMN `ArrearAmount` decimal(12,2) NOT NULL DEFAULT 0.00 AFTER `OvertimePay`");
            }
        } catch (Throwable $ignore) {
            // Suppress error
        }
        $checked = true;
    }
}

if($action == "fetchEmployeeArrearList"){
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    try {
        ensureEmployeeArrearTableExists($hrmconn);

        $tblArrear = getActualHrmTableName($hrmconn, 'hrm_employeearrear');
        $tblEmp = getActualHrmTableName($hrmconn, 'hrm_employeesmaster');
        $tblDept = getActualHrmTableName($hrmconn, 'hrm_departmentmaster');
        $tblDesig = getActualHrmTableName($hrmconn, 'hrm_designationsmaster');

        $projectid = $_POST['projectid'] ?? $_GET['projectid'] ?? '';
        $salaryYear = intval($_POST['salary_year'] ?? $_GET['salary_year'] ?? date('Y'));
        $salaryMonth = isset($_POST['salary_month']) && $_POST['salary_month'] !== '' && $_POST['salary_month'] !== 'all' ? intval($_POST['salary_month']) : null;
        $statusFilter = trim($_POST['status'] ?? $_GET['status'] ?? '');

        $whereClauses = ["(a.Status IS NULL OR a.Status != 'Rejected')"];
        $params = [];
        $types = "";

        if (!empty($projectid)) {
            $whereClauses[] = "a.ProjectID = ?";
            $params[] = $projectid;
            $types .= "s";
        }
        if ($salaryYear > 0) {
            $whereClauses[] = "a.SalaryYear = ?";
            $params[] = $salaryYear;
            $types .= "i";
        }
        if ($salaryMonth !== null && $salaryMonth > 0) {
            $whereClauses[] = "a.SalaryMonth = ?";
            $params[] = $salaryMonth;
            $types .= "i";
        }
        if (!empty($statusFilter) && $statusFilter !== 'all') {
            $whereClauses[] = "a.Status = ?";
            $params[] = $statusFilter;
            $types .= "s";
        }

        $whereSql = implode(" AND ", $whereClauses);

        $sql = "SELECT a.ArrearID, a.CompanyID, a.SubCompanyID, a.ProjectID, a.EmployeeID, a.SalaryYear, a.SalaryMonth, 
                       a.ArrearAmount, a.ArrearDate, a.ArrearType, a.Remarks, a.Status, a.SalaryID, a.CreatedBy, a.CreatedAt,
                       CONCAT_WS(' ', IFNULL(e.TitleName, ''), IFNULL(e.FirstName, ''), IFNULL(e.MiddleName, ''), IFNULL(e.LastName, '')) AS FullName,
                       e.Email, e.MobileNo,
                       d.DepartmentName, des.DesignationName
                FROM `{$tblArrear}` a
                LEFT JOIN `{$tblEmp}` e ON a.EmployeeID = e.EmployeeID AND (e.tedit IS NULL OR e.tedit = '')
                LEFT JOIN `{$tblDept}` d ON e.DepartmentID = d.DepartmentID
                LEFT JOIN `{$tblDesig}` des ON e.DesignationID = des.DesignationID
                WHERE $whereSql
                ORDER BY a.SalaryYear DESC, a.SalaryMonth DESC, a.ArrearID DESC";

        $stmt = $hrmconn->prepare($sql);
        if (!$stmt) {
            echo json_encode(['status' => 'error', 'message' => 'Database prepare error: ' . $hrmconn->error, 'data' => [], 'kpi' => []]);
            exit;
        }
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        $totalArrearSelected = 0;

        while($r = $res->fetch_assoc()){
            $r['FullName'] = preg_replace('/\s+/', ' ', trim($r['FullName'] ?? ''));
            $r['ArrearAmountRaw'] = floatval($r['ArrearAmount']);
            $r['MonthName'] = date('F', mktime(0, 0, 0, intval($r['SalaryMonth']), 10));
            $r['SalaryMonthFormatted'] = $r['MonthName'] . ' ' . $r['SalaryYear'];
            $r['ArrearDateFormatted'] = !empty($r['ArrearDate']) ? date('d-M-Y', strtotime($r['ArrearDate'])) : '-';
            $totalArrearSelected += $r['ArrearAmountRaw'];
            $rows[] = $r;
        }
        $stmt->close();

        // Calculate overall KPIs for current year
        $curYear = intval(date('Y'));
        $projEsc = !empty($projectid) ? " AND a.ProjectID = '" . $hrmconn->real_escape_string($projectid) . "'" : "";
        $kpiSql = "SELECT 
                    COUNT(DISTINCT a.EmployeeID) as TotalEmployees,
                    IFNULL(SUM(CASE WHEN a.SalaryYear = $curYear THEN a.ArrearAmount ELSE 0 END), 0) as TotalCurYearArrear,
                    IFNULL(SUM(CASE WHEN a.Status = 'Processed' THEN a.ArrearAmount ELSE 0 END), 0) as TotalProcessed,
                    IFNULL(SUM(CASE WHEN a.Status != 'Processed' THEN a.ArrearAmount ELSE 0 END), 0) as TotalPending
                   FROM `{$tblArrear}` a
                   WHERE (a.Status IS NULL OR a.Status != 'Rejected') $projEsc";
        $kpiRes = $hrmconn->query($kpiSql);
        $kpiData = $kpiRes ? $kpiRes->fetch_assoc() : [
            'TotalEmployees' => 0, 'TotalCurYearArrear' => 0, 'TotalProcessed' => 0, 'TotalPending' => 0
        ];

        echo json_encode([
            'status' => 'success',
            'data' => $rows,
            'kpi' => [
                'TotalEmployees' => intval($kpiData['TotalEmployees'] ?? 0),
                'TotalCurYearArrear' => floatval($kpiData['TotalCurYearArrear'] ?? 0),
                'SelectedMonthArrear' => $totalArrearSelected,
                'TotalProcessed' => floatval($kpiData['TotalProcessed'] ?? 0),
                'TotalPending' => floatval($kpiData['TotalPending'] ?? 0),
            ]
        ]);
    } catch (Throwable $e) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Server error: ' . $e->getMessage(),
            'data' => [],
            'kpi' => [
                'TotalEmployees' => 0,
                'TotalCurYearArrear' => 0,
                'SelectedMonthArrear' => 0,
                'TotalProcessed' => 0,
                'TotalPending' => 0
            ]
        ]);
    }
    exit;
}else if($action == "fetchEmployeeArrearHistory"){
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    try {
        ensureEmployeeArrearTableExists($hrmconn);

        $tblArrear = getActualHrmTableName($hrmconn, 'hrm_employeearrear');
        $tblEmp = getActualHrmTableName($hrmconn, 'hrm_employeesmaster');
        $tblDept = getActualHrmTableName($hrmconn, 'hrm_departmentmaster');
        $tblDesig = getActualHrmTableName($hrmconn, 'hrm_designationsmaster');

        $projectid = $_POST['projectid'] ?? $_GET['projectid'] ?? '';
        $employeeID = $_POST['EmployeeID'] ?? $_GET['EmployeeID'] ?? null;
        $historyYear = intval($_POST['year'] ?? $_GET['year'] ?? date('Y'));

        $whereClauses = ["(a.Status IS NULL OR a.Status != 'Rejected')"];
        $params = [];
        $types = "";

        if (!empty($projectid)) {
            $whereClauses[] = "a.ProjectID = ?";
            $params[] = $projectid;
            $types .= "s";
        }
        if ($historyYear > 0) {
            $whereClauses[] = "a.SalaryYear = ?";
            $params[] = $historyYear;
            $types .= "i";
        }
        if (!empty($employeeID)) {
            $whereClauses[] = "a.EmployeeID = ?";
            $params[] = $employeeID;
            $types .= "s";
        }

        $whereSql = implode(" AND ", $whereClauses);

        $sql = "SELECT a.ArrearID, a.CompanyID, a.SubCompanyID, a.ProjectID, a.EmployeeID, a.SalaryYear, a.SalaryMonth, 
                       a.ArrearAmount, a.ArrearDate, a.ArrearType, a.Remarks, a.Status, a.SalaryID, a.CreatedBy, a.CreatedAt,
                       CONCAT_WS(' ', IFNULL(e.TitleName, ''), IFNULL(e.FirstName, ''), IFNULL(e.MiddleName, ''), IFNULL(e.LastName, '')) AS FullName,
                       d.DepartmentName, des.DesignationName
                FROM `{$tblArrear}` a
                LEFT JOIN `{$tblEmp}` e ON a.EmployeeID = e.EmployeeID AND (e.tedit IS NULL OR e.tedit = '')
                LEFT JOIN `{$tblDept}` d ON e.DepartmentID = d.DepartmentID
                LEFT JOIN `{$tblDesig}` des ON e.DesignationID = des.DesignationID
                WHERE $whereSql
                ORDER BY a.SalaryYear DESC, a.SalaryMonth DESC, a.ArrearDate DESC, a.ArrearID DESC";

        $stmt = $hrmconn->prepare($sql);
        if (!$stmt) {
            echo json_encode(['status' => 'error', 'message' => 'Database prepare error: ' . $hrmconn->error, 'data' => []]);
            exit;
        }
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        $sumAmount = 0;
        while($r = $res->fetch_assoc()){
            $r['FullName'] = preg_replace('/\s+/', ' ', trim($r['FullName'] ?? ''));
            $r['ArrearAmountRaw'] = floatval($r['ArrearAmount']);
            $r['MonthName'] = date('F', mktime(0, 0, 0, intval($r['SalaryMonth']), 10));
            $r['SalaryMonthFormatted'] = $r['MonthName'] . ' ' . $r['SalaryYear'];
            $r['ArrearDateFormatted'] = !empty($r['ArrearDate']) ? date('d-M-Y', strtotime($r['ArrearDate'])) : '-';
            $sumAmount += $r['ArrearAmountRaw'];
            $rows[] = $r;
        }
        $stmt->close();

        echo json_encode([
            'status' => 'success',
            'year' => $historyYear,
            'data' => $rows,
            'total_amount' => $sumAmount,
            'count' => count($rows)
        ]);
    } catch (Throwable $e) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Server error: ' . $e->getMessage(),
            'year' => $historyYear ?? date('Y'),
            'data' => [],
            'total_amount' => 0,
            'count' => 0
        ]);
    }
    exit;
}else if($action == "getEmployeeCalculatedSalaryMonths"){
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    try {
        ensureEmployeeArrearTableExists($hrmconn);
        $tblSalary = getActualHrmTableName($hrmconn, 'hrm_employeecalculatedsalary');

        $employeeID = intval($_POST['EmployeeID'] ?? $_GET['EmployeeID'] ?? 0);
        $salaryYear = intval($_POST['SalaryYear'] ?? $_GET['SalaryYear'] ?? date('Y'));

        if ($employeeID <= 0 || $salaryYear <= 0) {
            echo json_encode([
                'status' => 'success',
                'employee_id' => $employeeID,
                'salary_year' => $salaryYear,
                'calculated_months' => []
            ]);
            exit;
        }

        $stmt = $hrmconn->prepare("SELECT DISTINCT SalaryMonth FROM `{$tblSalary}` WHERE EmployeeID = ? AND SalaryYear = ? ORDER BY SalaryMonth ASC");
        $calcMonths = [];
        if ($stmt) {
            $stmt->bind_param("ii", $employeeID, $salaryYear);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $calcMonths[] = intval($r['SalaryMonth']);
            }
            $stmt->close();
        }

        echo json_encode([
            'status' => 'success',
            'employee_id' => $employeeID,
            'salary_year' => $salaryYear,
            'calculated_months' => $calcMonths
        ]);
    } catch (Throwable $e) {
        echo json_encode([
            'status' => 'error',
            'message' => 'Server error: ' . $e->getMessage(),
            'employee_id' => $employeeID ?? 0,
            'salary_year' => $salaryYear ?? date('Y'),
            'calculated_months' => []
        ]);
    }
    exit;
}else if($action == "saveEmployeeArrear"){
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    try {
        ensureEmployeeArrearTableExists($hrmconn);
        $tblArrear = getActualHrmTableName($hrmconn, 'hrm_employeearrear');
        $tblSalary = getActualHrmTableName($hrmconn, 'hrm_employeecalculatedsalary');

        $arrearID = intval($_POST['ArrearID'] ?? 0);
        $employeeID = intval($_POST['EmployeeID'] ?? 0);
        $salaryYear = intval($_POST['SalaryYear'] ?? date('Y'));
        $salaryMonth = intval($_POST['SalaryMonth'] ?? date('n'));
        $arrearAmount = round(floatval($_POST['ArrearAmount'] ?? 0), 2);
        $arrearDate = !empty($_POST['ArrearDate']) ? trim($_POST['ArrearDate']) : date('Y-m-d');
        $arrearType = trim($_POST['ArrearType'] ?? 'Salary Revision');
        $remarks = trim($_POST['Remarks'] ?? $_POST['ArrearRemark'] ?? '');
        $companyid = $_POST['companyid'] ?? '';
        $subcompanyid = $_POST['subcompanyid'] ?? '';
        $projectid = $_POST['projectid'] ?? '';
        $createdBy = trim($_POST['loginname'] ?? $_SESSION['loginname'] ?? 'Admin');

        if ($employeeID <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Please select a valid employee.']);
            exit;
        }
        if ($arrearAmount <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Arrear amount must be greater than 0.']);
            exit;
        }
        if ($salaryMonth < 1 || $salaryMonth > 12) {
            echo json_encode(['status' => 'error', 'message' => 'Please select a valid salary month (1-12).']);
            exit;
        }
        if ($salaryYear < 2000 || $salaryYear > 2099) {
            echo json_encode(['status' => 'error', 'message' => 'Please enter a valid salary year.']);
            exit;
        }

        // Validation: Already calculated salary month cannot be selected for arrear allocation
        $chkSal = $hrmconn->prepare("SELECT SalaryID FROM `{$tblSalary}` WHERE EmployeeID = ? AND SalaryYear = ? AND SalaryMonth = ? LIMIT 1");
        if ($chkSal) {
            $chkSal->bind_param("iii", $employeeID, $salaryYear, $salaryMonth);
            $chkSal->execute();
            $resSal = $chkSal->get_result()->fetch_assoc();
            $chkSal->close();
            if ($resSal) {
                $mName = date('F', mktime(0, 0, 0, $salaryMonth, 10));
                echo json_encode([
                    'status' => 'error', 
                    'message' => "Salary for {$mName} {$salaryYear} has already been calculated for this employee. Arrear cannot be allocated against an already calculated salary month."
                ]);
                exit;
            }
        }

        if ($arrearID > 0) {
            $chk = $hrmconn->query("SELECT Status, SalaryID FROM `{$tblArrear}` WHERE ArrearID = $arrearID LIMIT 1");
            if ($chk && $rChk = $chk->fetch_assoc()) {
                if ($rChk['Status'] === 'Processed') {
                    echo json_encode(['status' => 'error', 'message' => 'This arrear has already been processed in salary and cannot be edited.']);
                    exit;
                }
            }
            $stmt = $hrmconn->prepare("UPDATE `{$tblArrear}` SET EmployeeID = ?, SalaryYear = ?, SalaryMonth = ?, ArrearAmount = ?, ArrearDate = ?, ArrearType = ?, Remarks = ?, CompanyID = ?, SubCompanyID = ?, ProjectID = ?, CreatedBy = ? WHERE ArrearID = ?");
            $stmt->bind_param("iiidsssssssi", $employeeID, $salaryYear, $salaryMonth, $arrearAmount, $arrearDate, $arrearType, $remarks, $companyid, $subcompanyid, $projectid, $createdBy, $arrearID);
            if ($stmt->execute()) {
                $stmt->close();
                echo json_encode(['status' => 'success', 'message' => 'Arrear updated successfully!']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $hrmconn->error]);
            }
        } else {
            $stmt = $hrmconn->prepare("INSERT INTO `{$tblArrear}` (CompanyID, SubCompanyID, ProjectID, EmployeeID, SalaryYear, SalaryMonth, ArrearAmount, ArrearDate, ArrearType, Remarks, Status, CreatedBy) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Approved', ?)");
            $stmt->bind_param("sssiidsssss", $companyid, $subcompanyid, $projectid, $employeeID, $salaryYear, $salaryMonth, $arrearAmount, $arrearDate, $arrearType, $remarks, $createdBy);
            if ($stmt->execute()) {
                $newId = $stmt->insert_id;
                $stmt->close();
                echo json_encode(['status' => 'success', 'message' => 'Arrear allocated successfully against salary month!', 'arrear_id' => $newId]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $hrmconn->error]);
            }
        }
    } catch (Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => 'Server error: ' . $e->getMessage()]);
    }
    exit;
}else if($action == "deleteEmployeeArrear"){
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    try {
        ensureEmployeeArrearTableExists($hrmconn);
        $tblArrear = getActualHrmTableName($hrmconn, 'hrm_employeearrear');

        $arrearID = intval($_POST['ArrearID'] ?? 0);
        if ($arrearID <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid Arrear ID.']);
            exit;
        }

        $chk = $hrmconn->query("SELECT Status, SalaryID FROM `{$tblArrear}` WHERE ArrearID = $arrearID LIMIT 1");
        if ($chk && $rChk = $chk->fetch_assoc()) {
            if ($rChk['Status'] === 'Processed') {
                echo json_encode(['status' => 'error', 'message' => 'This arrear has already been processed in salary and cannot be deleted.']);
                exit;
            }
        }

        $del = $hrmconn->prepare("UPDATE `{$tblArrear}` SET Status = 'Rejected' WHERE ArrearID = ?");
        $del->bind_param("i", $arrearID);
        if ($del->execute()) {
            $del->close();
            echo json_encode(['status' => 'success', 'message' => 'Arrear entry deleted successfully.']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $hrmconn->error]);
        }
    } catch (Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => 'Server error: ' . $e->getMessage()]);
    }
    exit;
}else if($action=="InsertOrUpdateCalculatedAttendance_Payroll"){
    $companyid = $_POST['companyid'] ?? null;
    $subcompanyid = $_POST['subcompanyid'] ?? null;
    $projectid = $_POST['projectid'] ?? null;
    $salaryyearmonth = $_POST['salaryyearmonth'] ?? null;
    $salaryyearmonthexp = explode("-", $salaryyearmonth);
    $attyear = $salaryyearmonthexp[0];
    $attmonth = $salaryyearmonthexp[1];
    $empattdata = json_decode($_POST['empattdata'], true);
    $loginname = $_POST['loginname'];
    // print_r($empattdata);
    $returnmsg=[];
    if(count($empattdata)>0){
        foreach ($empattdata as $ematkey) {
            $fetcheatt=fetchEmployeeCalculatedAttendance($hrmconn, $ematkey['companyid'], $ematkey['subcompanyid'], $ematkey['projectid'], $ematkey['attendanceyear'], $ematkey['attendancemonth'], "EmployeeID", $ematkey['employeeid']);
            if(count($fetcheatt)>0){
                $daysinmonth=getDaysInMonthForSalary($ematkey['attendanceyear'], $ematkey['attendancemonth']);
                
                $workingdaysinmonth = getWorkingDaysInMonth($hrmconn, $ematkey['companyid'], $ematkey['subcompanyid'], $ematkey['projectid'], $ematkey['employeeid'], $ematkey['attendanceyear'], $ematkey['attendancemonth']);
                
                $ttlHolidays = getHoliDaysInMonth($hrmconn, $ematkey['companyid'], $ematkey['subcompanyid'], $ematkey['projectid'], $ematkey['employeeid'], $ematkey['attendanceyear'], $ematkey['attendancemonth']);
                
                $empWeekOffcount = getEmployeeWeekOffCountInMonth($hrmconn, $ematkey['companyid'], $ematkey['subcompanyid'], $ematkey['projectid'], $ematkey['employeeid'], $ematkey['attendanceyear'], $ematkey['attendancemonth']);

                // update claculated attendance
                $stmt = $hrmconn->prepare("UPDATE hrm_EmployeeCalculateAttendance SET WorkingDaysInMonth =?, WeekOffDays = ?, HoliDays = ?, PresentDays = ? WHERE CompanyID = ? AND ProjectID = ? AND EmployeeID = ? AND AttendanceYear = ? AND AttendanceMonth = ?");
                $stmt->bind_param("sssiiiiii", $workingdaysinmonth, $empWeekOffcount, $ttlHolidays, $ematkey['calculatepresentdays'], $ematkey['companyid'], $ematkey['projectid'], $ematkey['employeeid'], $ematkey['attendanceyear'], $ematkey['attendancemonth']);
                if ($stmt->execute()) {
                    $returnmsg[] = array("status"=>"Success", "message"=>"✅ Attendance updated successfully!", "employeeid"=>$ematkey['employeeid'], 'employeename'=>$ematkey['employeename']);
                } else {
                    $returnmsg[] = array("status"=>"Error", "message"=>"❌ Error updating attendance: " . $stmt->error, "employeeid"=>$ematkey['employeeid'], 'employeename'=>$ematkey['employeename']);
                }
                $stmt->close();
            }else{
                // insert calculated attendance
                $daysinmonth=getDaysInMonthForSalary($ematkey['attendanceyear'], $ematkey['attendancemonth']);
                
                $workingdaysinmonth = getWorkingDaysInMonth($hrmconn, $ematkey['companyid'], $ematkey['subcompanyid'], $ematkey['projectid'], $ematkey['employeeid'], $ematkey['attendanceyear'], $ematkey['attendancemonth']);
                
                $ttlHolidays = getHoliDaysInMonth($hrmconn, $ematkey['companyid'], $ematkey['subcompanyid'], $ematkey['projectid'], $ematkey['employeeid'], $ematkey['attendanceyear'], $ematkey['attendancemonth']);
                
                $empWeekOffcount = getEmployeeWeekOffCountInMonth($hrmconn, $companyid, $subcompanyid, $projectid, $ematkey['employeeid'], $ematkey['attendanceyear'], $ematkey['attendancemonth']);
                
                // Prepare the SQL statement
                $stmt = $hrmconn->prepare("INSERT INTO hrm_EmployeeCalculateAttendance (EmployeeID, CompanyID, SubCompanyID, ProjectID, AttendanceYear, AttendanceMonth, TotalDaysInMonth, WorkingDaysInMonth, WeekOffDays, HoliDays, PresentDays, AbsentDays, TotalApproveLeave, HalfDays, LateArrivals, ExtraWorkingDays, Comments) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

                $absentdays = 0;
                $TotalApproveLeave = 0; 
                $HalfDays = 0;
                $LateArrivals = 0;
                $extraDays = 0;
                $Comments = 'Attendance calculated on date '.date('Y-m-d').' by '.$loginname;
                $ttldays= floatval($workingdaysinmonth + $ttlHolidays + $empWeekOffcount);


                if($workingdaysinmonth>$ematkey['calculatepresentdays']){
                    $absentdays = $workingdaysinmonth - $ematkey['calculatepresentdays'];
                }else if($ematkey['calculatepresentdays']>$workingdaysinmonth){
                    $extraDays = $ematkey['calculatepresentdays'] - $workingdaysinmonth;
                }

                // Bind parameters (s = string, i = integer, d = decimal)
                $stmt->bind_param("isssiiiddddddddds", 
                    $ematkey['employeeid'], 
                    $ematkey['companyid'], 
                    $ematkey['subcompanyid'], 
                    $ematkey['projectid'], 
                    $ematkey['attendanceyear'], 
                    $ematkey['attendancemonth'], 
                    $daysinmonth, 
                    $workingdaysinmonth, 
                    $empWeekOffcount,
                    $ttlHolidays, 
                    $ematkey['calculatepresentdays'], 
                    $absentdays, 
                    $TotalApproveLeave, 
                    $HalfDays, 
                    $LateArrivals,
                    $extraDays, 
                    $Comments
                );
                if ($stmt->execute()) {
                    $returnmsg[] = array("status"=>"Success", "message"=>"✅  Attendance record inserted successfully!", "employeeid"=>$ematkey['employeeid'], 'employeename'=>$ematkey['employeename']);
                } else {
                    $returnmsg[] = array("status"=>"Error", "message"=>"❌ Error inserting record: " . $stmt->error, "employeeid"=>$ematkey['employeeid'], 'employeename'=>$ematkey['employeename']);
                }
                $stmt->close();
            }
        }
    }
    echo json_encode($returnmsg);
}else if($action=="fetchAttendanceRequirementList"){
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    try {
        $tblEmp = getActualHrmTableName($hrmconn, 'hrm_employeesmaster');
        $tblDept = getActualHrmTableName($hrmconn, 'hrm_departmentmaster');
        $tblDesig = getActualHrmTableName($hrmconn, 'hrm_designationsmaster');

        $projectid = $_POST['projectid'] ?? $_GET['projectid'] ?? '';
        $companyid = $_POST['companyid'] ?? $_GET['companyid'] ?? '';
        $subcompanyid = $_POST['subcompanyid'] ?? $_GET['subcompanyid'] ?? '';
        $filterReq = strtolower(trim($_POST['filter'] ?? $_GET['filter'] ?? 'no')); // 'no', 'yes', 'all'
        $status = trim($_POST['status'] ?? $_GET['status'] ?? 'Active');
        $departmentId = trim($_POST['department_id'] ?? $_GET['department_id'] ?? '');
        $search = trim($_POST['search'] ?? $_GET['search'] ?? '');

        // 1. KPI Counts for the project / active employees
        $kpiTotal = 0;
        $kpiNotReq = 0;
        $kpiReq = 0;

        $kpiSql = "SELECT 
                    COUNT(*) as total_emp,
                    SUM(CASE WHEN LOWER(IFNULL(isAttendanceRequired, 'yes')) = 'no' THEN 1 ELSE 0 END) as total_not_req,
                    SUM(CASE WHEN LOWER(IFNULL(isAttendanceRequired, 'yes')) != 'no' THEN 1 ELSE 0 END) as total_req
                   FROM `{$tblEmp}`
                   WHERE (tedit IS NULL OR tedit = '') AND Status = 'Active'";
        if (!empty($projectid)) {
            $kpiSql .= " AND projectid = '" . $hrmconn->real_escape_string($projectid) . "'";
        }
        $kpiRes = $hrmconn->query($kpiSql);
        if ($kpiRes && $kRow = $kpiRes->fetch_assoc()) {
            $kpiTotal = intval($kRow['total_emp']);
            $kpiNotReq = intval($kRow['total_not_req']);
            $kpiReq = intval($kRow['total_req']);
        }

        // 2. Fetch Department List for Filter
        $departments = [];
        $deptSql = "SELECT DISTINCT d.DepartmentID, d.DepartmentName 
                    FROM `{$tblDept}` d
                    INNER JOIN `{$tblEmp}` e ON d.DepartmentID = e.DepartmentID
                    WHERE (e.tedit IS NULL OR e.tedit = '')
                    ORDER BY d.DepartmentName ASC";
        $deptRes = $hrmconn->query($deptSql);
        if ($deptRes) {
            while ($dRow = $deptRes->fetch_assoc()) {
                if (!empty($dRow['DepartmentID']) && !empty($dRow['DepartmentName'])) {
                    $departments[] = $dRow;
                }
            }
        }

        // 3. Main Data Query with Filters
        $where = ["(e.tedit IS NULL OR e.tedit = '')"];
        $params = [];
        $types = "";

        if (!empty($projectid)) {
            $where[] = "e.projectid = ?";
            $params[] = $projectid;
            $types .= "s";
        }
        if (!empty($status) && $status !== 'all') {
            $where[] = "e.Status = ?";
            $params[] = $status;
            $types .= "s";
        }
        if (!empty($departmentId) && $departmentId !== 'all') {
            $where[] = "e.DepartmentID = ?";
            $params[] = $departmentId;
            $types .= "s";
        }

        // Filter by isAttendanceRequired: 'no' (default), 'yes', 'all'
        if ($filterReq === 'no') {
            $where[] = "LOWER(IFNULL(e.isAttendanceRequired, 'yes')) = 'no'";
        } else if ($filterReq === 'yes') {
            $where[] = "LOWER(IFNULL(e.isAttendanceRequired, 'yes')) != 'no'";
        }

        if (!empty($search)) {
            $where[] = "(e.EmployeeID LIKE ? OR e.FirstName LIKE ? OR e.LastName LIKE ? OR e.MobileNo LIKE ? OR d.DepartmentName LIKE ? OR des.DesignationName LIKE ?)";
            $searchParam = "%{$search}%";
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
            $params[] = $searchParam;
            $types .= "ssssss";
        }

        $whereClause = implode(" AND ", $where);
        $sql = "SELECT e.EmployeeID, e.TitleName, e.FirstName, e.MiddleName, e.LastName,
                       CONCAT_WS(' ', IFNULL(e.TitleName, ''), IFNULL(e.FirstName, ''), IFNULL(e.MiddleName, ''), IFNULL(e.LastName, '')) AS FullName,
                       e.Email, e.MobileNo, e.DateOfJoining, e.DateOfResignation, e.Status,
                       IFNULL(e.isAttendanceRequired, 'yes') as isAttendanceRequired,
                       e.remark, e.updated_at,
                       d.DepartmentID, d.DepartmentName,
                       des.DesignationID, des.DesignationName
                FROM `{$tblEmp}` e
                LEFT JOIN `{$tblDept}` d ON e.DepartmentID = d.DepartmentID
                LEFT JOIN `{$tblDesig}` des ON e.DesignationID = des.DesignationID
                WHERE $whereClause
                ORDER BY e.EmployeeID ASC";

        $stmt = $hrmconn->prepare($sql);
        if (!$stmt) {
            echo json_encode(['status' => 'error', 'message' => 'Prepare failed: ' . $hrmconn->error, 'data' => [], 'kpi' => []]);
            exit;
        }
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        while ($r = $res->fetch_assoc()) {
            $r['isAttendanceRequiredNormalized'] = (strtolower(trim($r['isAttendanceRequired'] ?? 'yes')) === 'no') ? 'NO' : 'YES';
            $rows[] = $r;
        }
        $stmt->close();

        echo json_encode([
            'status' => 'success',
            'data' => $rows,
            'kpi' => [
                'totalEmployees' => $kpiTotal,
                'totalNotRequired' => $kpiNotReq,
                'totalRequired' => $kpiReq
            ],
            'departments' => $departments
        ]);
        exit;
    } catch (Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage(), 'data' => [], 'kpi' => []]);
        exit;
    }
}else if($action=="updateEmployeeAttendanceRequirement"){
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    try {
        $tblEmp = getActualHrmTableName($hrmconn, 'hrm_employeesmaster');
        $employeeId = intval($_POST['EmployeeID'] ?? 0);
        $reqVal = strtolower(trim($_POST['isAttendanceRequired'] ?? 'yes'));
        $reqVal = ($reqVal === 'no') ? 'no' : 'yes';
        $remark = trim($_POST['remark'] ?? '');

        if ($employeeId <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid Employee ID']);
            exit;
        }

        if (!empty($remark)) {
            $stmt = $hrmconn->prepare("UPDATE `{$tblEmp}` SET isAttendanceRequired = ?, remark = ?, updated_at = NOW() WHERE EmployeeID = ?");
            $stmt->bind_param("ssi", $reqVal, $remark, $employeeId);
        } else {
            $stmt = $hrmconn->prepare("UPDATE `{$tblEmp}` SET isAttendanceRequired = ?, updated_at = NOW() WHERE EmployeeID = ?");
            $stmt->bind_param("si", $reqVal, $employeeId);
        }

        if (!$stmt->execute()) {
            echo json_encode(['status' => 'error', 'message' => 'Update failed: ' . $stmt->error]);
            exit;
        }
        $stmt->close();

        // If marked as 'no', also update current month's calculated attendance if already generated
        if ($reqVal === 'no') {
            $curYear = date('Y');
            $curMonth = date('n');
            $tblCalcAtt = getActualHrmTableName($hrmconn, 'hrm_employeecalculateattendance');
            @$hrmconn->query("UPDATE `{$tblCalcAtt}` 
                             SET CalculatedPresentDays = TotalDaysInMonth, 
                                 TotalPayableDays = TotalDaysInMonth, 
                                 AbsentDays = 0, 
                                 LOP = 0, 
                                 LateArrivals = 0, 
                                 LateDeductionDays = 0, 
                                 latedeductiondays = 0 
                             WHERE EmployeeID = '{$employeeId}' 
                               AND (AttendanceYear = '{$curYear}' OR AttendanceYear = " . intval($curYear) . ") 
                               AND (AttendanceMonth = '{$curMonth}' OR AttendanceMonth = " . intval($curMonth) . ")");
        }

        $disp = ($reqVal === 'no') ? 'NO (Attendance Not Required)' : 'YES (Attendance Required)';
        echo json_encode(['status' => 'success', 'message' => "Attendance requirement marked as {$disp} successfully for Employee #{$employeeId}."]);
        exit;
    } catch (Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        exit;
    }
}else if($action=="bulkUpdateAttendanceRequirement"){
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    try {
        $tblEmp = getActualHrmTableName($hrmconn, 'hrm_employeesmaster');
        $employeeIds = $_POST['employee_ids'] ?? [];
        if (is_string($employeeIds)) {
            $employeeIds = json_decode($employeeIds, true) ?? [];
        }
        $reqVal = strtolower(trim($_POST['isAttendanceRequired'] ?? 'yes'));
        $reqVal = ($reqVal === 'no') ? 'no' : 'yes';
        $remark = trim($_POST['remark'] ?? '');

        if (!is_array($employeeIds) || empty($employeeIds)) {
            echo json_encode(['status' => 'error', 'message' => 'No employees selected']);
            exit;
        }

        $updatedCount = 0;
        foreach ($employeeIds as $eid) {
            $empId = intval($eid);
            if ($empId <= 0) continue;
            if (!empty($remark)) {
                $st = $hrmconn->prepare("UPDATE `{$tblEmp}` SET isAttendanceRequired = ?, remark = ?, updated_at = NOW() WHERE EmployeeID = ?");
                $st->bind_param("ssi", $reqVal, $remark, $empId);
            } else {
                $st = $hrmconn->prepare("UPDATE `{$tblEmp}` SET isAttendanceRequired = ?, updated_at = NOW() WHERE EmployeeID = ?");
                $st->bind_param("si", $reqVal, $empId);
            }
            if ($st->execute()) {
                $updatedCount++;
            }
            $st->close();
        }

        $disp = ($reqVal === 'no') ? 'NO (Attendance Not Required)' : 'YES (Attendance Required)';
        echo json_encode(['status' => 'success', 'message' => "Marked {$updatedCount} employee(s) as {$disp} successfully."]);
        exit;
    } catch (Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        exit;
    }
}else if($action=="getActiveEmployeesForRequirementDropdown"){
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');
    try {
        $tblEmp = getActualHrmTableName($hrmconn, 'hrm_employeesmaster');
        $tblDept = getActualHrmTableName($hrmconn, 'hrm_departmentmaster');
        $tblDesig = getActualHrmTableName($hrmconn, 'hrm_designationsmaster');
        $projectid = $_POST['projectid'] ?? $_GET['projectid'] ?? '';

        $sql = "SELECT e.EmployeeID,
                       CONCAT_WS(' ', IFNULL(e.TitleName, ''), IFNULL(e.FirstName, ''), IFNULL(e.MiddleName, ''), IFNULL(e.LastName, '')) AS FullName,
                       IFNULL(e.isAttendanceRequired, 'yes') as isAttendanceRequired,
                       e.remark,
                       d.DepartmentName,
                       des.DesignationName
                FROM `{$tblEmp}` e
                LEFT JOIN `{$tblDept}` d ON e.DepartmentID = d.DepartmentID
                LEFT JOIN `{$tblDesig}` des ON e.DesignationID = des.DesignationID
                WHERE (e.tedit IS NULL OR e.tedit = '') AND e.Status = 'Active'";
        if (!empty($projectid)) {
            $sql .= " AND e.projectid = '" . $hrmconn->real_escape_string($projectid) . "'";
        }
        $sql .= " ORDER BY e.EmployeeID ASC";
        $res = $hrmconn->query($sql);
        $list = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $row['isAttendanceRequiredNormalized'] = (strtolower(trim($row['isAttendanceRequired'])) === 'no') ? 'NO' : 'YES';
                $list[] = $row;
            }
        }
        echo json_encode(['status' => 'success', 'data' => $list]);
        exit;
    } catch (Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage(), 'data' => []]);
        exit;
    }
}else if($action=="checkPendingAttendanceAndLeave"){
    $companyid = $_POST['companyid'] ?? null;
    $subcompanyid = $_POST['subcompanyid'] ?? null;
    $projectid = $_POST['projectid'] ?? null;
    $yearmonth = $_POST['yearmonth'] ?? null;

    $pendingAtt = 0;
    $pendingLeave = 0;

    if (!empty($yearmonth) && !empty($projectid)) {
        $exp = explode("-", $yearmonth);
        $year = $exp[0];
        $month = sprintf("%02d", intval($exp[1]));
        $startDate = "$year-$month-01";
        $endDate = date('Y-m-t', strtotime($startDate));

        // 1. Check pending attendance requests (exclude employees where attendance is not required)
        $tblEmp = getActualHrmTableName($hrmconn, 'hrm_employeesmaster');
        $attSql = "SELECT COUNT(*) as cnt FROM hrm_employeeattendance a
                   JOIN `{$tblEmp}` em ON a.EmployeeID = em.EmployeeID
                   WHERE a.ProjectID = ? 
                     AND (a.tedit IS NULL OR a.tedit = '') 
                     AND (a.ApprovalStatus = 'Pending' OR a.Status = 'Pending' OR a.Status = 'Edited') 
                     AND a.AttendanceDate BETWEEN ? AND ?
                     AND (em.isAttendanceRequired IS NULL OR LOWER(em.isAttendanceRequired) != 'no')";
        $stmtAtt = $hrmconn->prepare($attSql);
        if ($stmtAtt) {
            $stmtAtt->bind_param("sss", $projectid, $startDate, $endDate);
            $stmtAtt->execute();
            $resAtt = $stmtAtt->get_result();
            if ($r = $resAtt->fetch_assoc()) {
                $pendingAtt = intval($r['cnt']);
            }
            $stmtAtt->close();
        }

        // 2. Check pending leave applications
        $leaveSql = "SELECT COUNT(*) as cnt FROM hrm_employeeleaves 
                     WHERE ProjectID = ? 
                       AND Status = 'Pending' 
                       AND ((LeaveStartDate BETWEEN ? AND ?) 
                         OR (LeaveEndDate BETWEEN ? AND ?) 
                         OR (LeaveStartDate <= ? AND LeaveEndDate >= ?))";
        $stmtLeave = $hrmconn->prepare($leaveSql);
        if ($stmtLeave) {
            $stmtLeave->bind_param("sssssss", $projectid, $startDate, $endDate, $startDate, $endDate, $startDate, $endDate);
            $stmtLeave->execute();
            $resLeave = $stmtLeave->get_result();
            if ($r = $resLeave->fetch_assoc()) {
                $pendingLeave = intval($r['cnt']);
            }
            $stmtLeave->close();
        }
    }

    echo json_encode([
        "status" => "success",
        "pendingAttendance" => $pendingAtt,
        "pendingLeaves" => $pendingLeave,
        "isReady" => ($pendingAtt == 0 && $pendingLeave == 0)
    ]);
}else if($action=="fetcheEmployeeCalculatedAttendance"){
    $companyid = $_POST['companyid'];
    $subcompanyid = $_POST['subcompanyid'];
    $projectid = $_POST['projectid'];
    $yearmonth = explode("-", $_POST['yearmonth']);
    $year = $yearmonth[0];
    $month = $yearmonth[1];
    $forceRecalculate = isset($_POST['force_recalculate']) && $_POST['force_recalculate'] === '1';
    $calattt=calculateMonthlyAttendance_forSalary($hrmconn, $companyid, $subcompanyid, $projectid, $year, $month, $forceRecalculate);
    echo $calattt;
}else if($action=="saveCalculatedAttendance"){
    $companyid = $_POST['companyid'];
    $subcompanyid = $_POST['subcompanyid'];
    $projectid = $_POST['projectid'];
    $loginname = $_POST['loginname'];
    $loginid = $_POST['loginid'];
    $yearmonth = explode("-", $_POST['yearmonth']);
    $year = $yearmonth[0];
    $month = $yearmonth[1];
    $data = json_decode($_POST['attendanceData'], true);
    $result = saveCalculatedAttendance($hrmconn,$companyid,$subcompanyid,$projectid,$loginid,$loginname,$year,$month,$_POST['attendanceData']);
    
    // In addition to saving attendance, also compute & save initial calculated salary for all employees into hrm_EmployeeCalculatedSalary
    /*if(is_array($data) && count($data) > 0){
        $salaryyearmonth = sprintf("%04d-%02d", intval($year), intval($month));
        $attyear = intval($year);
        $attmonth = intval($month);
        $MonthYearSalary = $attyear . "-" . str_pad($attmonth, 2, "0", STR_PAD_LEFT);

        foreach ($data as $row) {
            $empId = $row['EmployeeID'] ?? null;
            if(empty($empId)) continue;

            $CalculatedPresentDays = (isset($row['TotalPayableDays']) && $row['TotalPayableDays'] !== '' && floatval($row['TotalPayableDays']) >= 0) 
                ? floatval($row['TotalPayableDays']) 
                : floatval($row['CalculatedPresentDays'] ?? 0);
            
            $daysinmonth = intval($row['TotalDaysInMonth'] ?? 0);
            if($daysinmonth <= 0) {
                $daysinmonth = intval(date("t", strtotime($salaryyearmonth . "-01")));
            }

            $emplist = fetchEmployeeData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $empId);
            if(count($emplist) > 0){
                $eemkey = $emplist[0];
                $empname = trim($eemkey['FirstName'].' '.$eemkey['MiddleName'].' '.$eemkey['LastName']);
                
                $empsl = fetchEmployeeSalaryData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $empId, $salaryyearmonth);
                if(empty($empsl)){
                    $empsl = fetchEmployeeSalaryData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $empId, null);
                }

                if(count($empsl) > 0){
                    $emkkey = $empsl[0];
                    $PaymentDate = $emkkey['PaymentDate'] ?? "";
                    $CurrencyCode = $emkkey['CurrencyCode'] ?? "INR";
                    $PaymentMethod = $emkkey['PaymentMethod'] ?? "Bank Transfer";

                    $calGross = calculateGrossSalary($emkkey['GrossSalary'], $daysinmonth, $CalculatedPresentDays);
                    $calBasic = calculateBasicSalary($emkkey['BasicSalary'], $daysinmonth, $CalculatedPresentDays);
                    $calHRA = calculateHRASalary($emkkey['HRA'], $daysinmonth, $CalculatedPresentDays);
                    $calConveyance = calculateConveyanceSalary($emkkey['ConveyanceAllowance'], $daysinmonth, $CalculatedPresentDays);
                    $calAllowance = calculateAllowanceSalary($emkkey['SpecialAllowance'], $daysinmonth, $CalculatedPresentDays);

                    // Advance deduction
                    $empAdv = fetchEmployeeAdvanceMasterData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $empId);
                    $AdvdeductionPerMonth = floatval($empAdv[0]['DeductionPerMonth'] ?? 0);

                    // Employee deductions
                    $empddct = getEmployeeDeductionsComponents($hrmconn, $companyid, $subcompanyid, $projectid, $empId);
                    $calEmpPFContribution = 0;
                    $calEmpESICContribution = 0;
                    $calEmpTaxDeduction = 0;
                    $calEmpOtherDeduction = 0;
                    $calOvertimePay = 0;
                    $calArrearAmount = 0;
                    ensureEmployeeArrearTableExists($hrmconn);
                    $tblArrearName = getActualHrmTableName($hrmconn, 'hrm_employeearrear');
                    $stArr = $hrmconn->prepare("SELECT IFNULL(SUM(ArrearAmount), 0) as totArr FROM `{$tblArrearName}` WHERE EmployeeID = ? AND SalaryYear = ? AND SalaryMonth = ? AND (Status IS NULL OR Status != 'Rejected')");
                    if ($stArr) {
                        $stArr->bind_param("iii", $empId, $attyear, $attmonth);
                        $stArr->execute();
                        $calArrearAmount = floatval($stArr->get_result()->fetch_assoc()['totArr'] ?? 0);
                        $stArr->close();
                    }
                    $EPFdata = [];
                    $ESICdata = [];
                    $deductionData = [];

                    if(count($empddct) > 0){
                        foreach ($empddct as $empddkey) {
                            $dedId = intval($empddkey['DeductionId']);
                            $deductionAmount = 0;

                            if($dedId == 1){ // PF
                                $pfDetails = calculatePFDetails_Salary($calBasic, $empddkey, $calGross);
                                $calEmpPFContribution = floatval($pfDetails['employee_contribution'] ?? 0);
                                $deductionAmount = $calEmpPFContribution;
                                if($deductionAmount > 0){
                                    $EPFdata = [
                                        'companyid' => $companyid,
                                        'subcompanyid' => $subcompanyid,
                                        'projectid' => $projectid,
                                        'EmployeeId' => $empId,
                                        'DeductionId' => $dedId,
                                        'DeductionName' => $empddkey['DeductionName'] ?? 'EPF',
                                        'BasicSalary' => $calBasic,
                                        'EmployeePF' => $pfDetails['employee_contribution'],
                                        'EPS' => $pfDetails['eps_contribution'],
                                        'EmployerPF' => $pfDetails['employer_contribution'],
                                        'EDLI' => $pfDetails['edli_contribution'],
                                        'PFAdmin' => $pfDetails['epf_admin_charges'],
                                        'EDLIAdmin' => $pfDetails['edli_admin_charges'],
                                        'SalaryYear' => $attyear,
                                        'SalaryMonth' => $attmonth,
                                        'DeductedFromSalaryId' => ''
                                    ];
                                }
                            } else if($dedId == 3){ // ESIC
                                $esicDetails = calculateESIC_Salary($emkkey['GrossSalary'], $calBasic, $empddkey, $calGross);
                                $calEmpESICContribution = floatval($esicDetails['employee_contribution'] ?? 0);
                                $deductionAmount = $calEmpESICContribution;
                                if($deductionAmount > 0){
                                    $ESICdata = [
                                        'companyid' => $companyid,
                                        'subcompanyid' => $subcompanyid,
                                        'projectid' => $projectid,
                                        'EmployeeId' => $empId,
                                        'DeductionId' => $dedId,
                                        'DeductionName' => $empddkey['DeductionName'] ?? 'ESIC',
                                        'GrossSalary' => $calGross,
                                        'EmployeeESIC' => $esicDetails['employee_contribution'],
                                        'EmployerESIC' => $esicDetails['employer_contribution'],
                                        'SalaryYear' => $attyear,
                                        'SalaryMonth' => $attmonth,
                                        'DeductedFromSalaryId' => ''
                                    ];
                                }
                            } else if($dedId == 4){ // Tax
                                $calEmpTaxDeduction = 0;
                                $dedType = strtolower($empddkey['EmployeeDeductionType'] ?? '');
                                $dedBase = strtolower($empddkey['EmployeeDeductionBase'] ?? '');
                                if($dedType == "" || $dedType == "fixed"){
                                    $calEmpTaxDeduction = floatval($empddkey['EmployeeDeductionValue'] ?? 0);
                                } else if($dedType == "percentage"){
                                    if($dedBase == "gross"){
                                        $calEmpTaxDeduction = round(($calGross * floatval($empddkey['EmployeeDeductionValue'])) / 100, 2);
                                    } else if($dedBase == "basic"){
                                        $calEmpTaxDeduction = round(($calBasic * floatval($empddkey['EmployeeDeductionValue'])) / 100, 2);
                                    }
                                }
                                $deductionAmount = $calEmpTaxDeduction;
                            } else { // Other
                                $dedBase = strtolower($empddkey['EmployeeDeductionBase'] ?? '');
                                if($dedBase == "gross"){
                                    $calEmpOtherDeduction += calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'], $empddkey['EmployeeDeductionValue'], $calGross);
                                    $deductionAmount = calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'], $empddkey['EmployeeDeductionValue'], $calGross);
                                } else if($dedBase == "basic"){
                                    $calEmpOtherDeduction += calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'], $empddkey['EmployeeDeductionValue'], $calBasic);
                                    $deductionAmount = calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'], $empddkey['EmployeeDeductionValue'], $calBasic);
                                } else {
                                    $calEmpOtherDeduction += calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'], $empddkey['EmployeeDeductionValue'], "");
                                    $deductionAmount = calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'], $empddkey['EmployeeDeductionValue'], "");
                                }
                            }

                            if($deductionAmount > 0){
                                $deductionData[] = [
                                    'companyid' => $companyid,
                                    'subcompanyid' => $subcompanyid,
                                    'projectid' => $projectid,
                                    'EmployeeId' => $empId,
                                    'DeductionId' => $dedId,
                                    'DeductionName' => $empddkey['DeductionName'] ?? '',
                                    'DeductionType' => $empddkey['EmployeeDeductionType'] ?? '',
                                    'DeductionBase' => $empddkey['EmployeeDeductionBase'] ?? '',
                                    'DeductionValue' => $empddkey['EmployeeDeductionValue'] ?? 0,
                                    'DeductionAmount' => $deductionAmount,
                                    'SalaryYear' => $attyear,
                                    'SalaryMonth' => $attmonth,
                                    'DeductedFromSalaryId' => ''
                                ];
                            }
                        }
                    }

                    $ttldeduction = floatval($calEmpPFContribution + $calEmpESICContribution + $calEmpTaxDeduction + $calEmpOtherDeduction);
                    $grossEarnings = floatval($calBasic + $calHRA + $calConveyance + $calAllowance + $calOvertimePay + $calArrearAmount);
                    $netSalaryBeforeAdv = floatval($grossEarnings - $ttldeduction);

                    if (floatval($AdvdeductionPerMonth) > floatval($netSalaryBeforeAdv)) {
                        $AdvdeductionPerMonth = max(0, $netSalaryBeforeAdv);
                    }
                    $rawNetPayAmount = max(0, floatval($netSalaryBeforeAdv) - floatval($AdvdeductionPerMonth));
                    $roundedNetSalary = round($rawNetPayAmount);
                    $roundOffVal = round($roundedNetSalary - $rawNetPayAmount, 2);

                    $description = 'Salary Processed for the month '.$attyear.'-'.$attmonth;
                    $salaryData = [
                        'EmployeeID' => $empId,
                        'CompanyID' => $companyid,
                        'SubCompanyID' => $subcompanyid,
                        'ProjectID' => $projectid,
                        'SalaryYear' => $attyear,
                        'SalaryMonth' => $attmonth,
                        'GrossSalary' => $calGross,
                        'BasicSalary' => $calBasic,
                        'HRA' => $calHRA,
                        'Conveyance' => $calConveyance,
                        'Allowances' => $calAllowance,
                        'OvertimePay' => $calOvertimePay,
                        'ArrearAmount' => $calArrearAmount,
                        'Deductions' => $ttldeduction,
                        'AdvanceDeduction' => $AdvdeductionPerMonth,
                        'NetSalary' => $roundedNetSalary,
                        'RoundOff' => $roundOffVal,
                        'PaymentDate' => $PaymentDate,
                        'CurrencyCode' => $CurrencyCode,
                        'PaymentMethod' => $PaymentMethod,
                        'Comments' => 'Salary Processed on ' . date("Y-m-d") . ' for month ' . $attyear . '-' . $attmonth
                    ];

                    $jSalaryResult = insertOrUpdateEmployeeCalculatedSalary($hrmconn, $salaryData);
                    $SalaryResult = json_decode($jSalaryResult, true);
                    if(!empty($SalaryResult['SalaryID'])){
                        $salId = intval($SalaryResult['SalaryID']);
                        @$hrmconn->query("UPDATE hrm_EmployeeCalculatedSalary SET NetSalary = '{$roundedNetSalary}', RoundOff = '{$roundOffVal}' WHERE SalaryID = '{$salId}'");

                        if(!empty($deductionData)){
                            foreach ($deductionData as &$ded) {
                                $ded['DeductedFromSalaryId'] = $salId;
                            }
                            unset($ded);
                            insertOrUpdateEmployeeDeductionTransaction($hrmconn, $deductionData);
                        }

                        if(!empty($EPFdata)){
                            $EPFdata['DeductedFromSalaryId'] = $salId;
                            insertOrUpdateEmployeeEPF($hrmconn, $EPFdata);
                        }

                        if(!empty($ESICdata)){
                            $ESICdata['DeductedFromSalaryId'] = $salId;
                            insertOrUpdateEmployeeESIC($hrmconn, $ESICdata);
                        }

                        if($AdvdeductionPerMonth > 0){
                            try {
                                insertEmployeeAdvanceSummary($hrmconn, '', $projectid, $empId, date('Y-m-d'), $AdvdeductionPerMonth, '', '', '', $description, 'Debit', 'AdjustSalary', '', $MonthYearSalary, '', $salId);
                            } catch(Exception $ex) {}
                        }
                    }
                }
            }
        }
    }*/

    echo $result;
}else if($action=="EmplistforCalculateSalaryhtml"){
    $companyid = $_POST['companyid'] ?? null;
    $subcompanyid = $_POST['subcompanyid'] ?? null;
    $projectid = $_POST['projectid'] ?? null;
    $salaryyearmonth = $_POST['salaryyearmonth'] ?? null;
    $salaryyearmonthexp = explode("-", $salaryyearmonth);
    $attyear = $salaryyearmonthexp[0];
    $attmonth = $salaryyearmonthexp[1];
    // check if already exist salary attendance
    $empatt=fetchEmployeeCalculatedAttendance($hrmconn, $companyid, $subcompanyid, $projectid, $attyear, $attmonth, "all");
    // Salary hold: badge for held salaries, Hold / Release button for admin
    $salHoldMap = getSalaryHoldMap($hrmconn, $companyid, $subcompanyid, $projectid, $attyear, $attmonth);
    $salHoldAdmin = payrollAdminFromSession($authconn);
    $canHoldSalary = !empty($salHoldAdmin["ok"]);
    // left before this month (attendance saved before the resignation was entered): not listed,
    // unless that salary is already sent for payment
    $leftBeforeMonth = getEmployeesLeftBeforeMonth($hrmconn, $projectid, $attyear, $attmonth);
    $daysinmonth=0;
    $workingdaysinmonth =0;
    $CalculatedPresentDays=0;
    $emplt="";
    $sno=1;
    $processedEmpIds = [];
    if(count($empatt)>0){
        foreach ($empatt as $calatkey) {
            $processedEmpIds[] = $calatkey['EmployeeID'];
            if (isset($leftBeforeMonth[intval($calatkey['EmployeeID'])])
                && isSalaryPaymentRequested($hrmconn, $companyid, $subcompanyid, $projectid, $calatkey['EmployeeID'], $attyear, $attmonth) === '') {
                continue;
            }
            // TotalDaysInMonth,WorkingDaysInMonth,WeekOffDays,TotalPayableDays
            $daysinmonth = intval($calatkey['TotalDaysInMonth'] ?? 0);
            if ($daysinmonth <= 0) {
                $daysinmonth = intval(date("t", strtotime($salaryyearmonth . "-01")));
            }
            $CalculatedPresentDays = (isset($calatkey['TotalPayableDays']) && $calatkey['TotalPayableDays'] !== '' && floatval($calatkey['TotalPayableDays']) >= 0) ? floatval($calatkey['TotalPayableDays']) : floatval($calatkey['CalculatedPresentDays']);
            $workingdaysinmonth = $calatkey['WorkingDaysInMonth'];
            $emplist = fetchEmployeeData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $calatkey['EmployeeID']);
            // print_r($emplist);
            if(count($emplist)>0){
                $empname="";
                foreach ($emplist as $eemkey) {
                    $empname = $eemkey['FirstName'].' '.$eemkey['MiddleName'].' '.$eemkey['LastName'];
                    $isAttReq = strtolower(trim($eemkey['isAttendanceRequired'] ?? 'yes'));
                    if ($isAttReq === 'no') {
                        $CalculatedPresentDays = floatval($daysinmonth);
                    }

                    // checkcalculated Salary
                    $caltdsal = getEmployeeCalculatedSalary($hrmconn, $companyid, $subcompanyid, $projectid, $attyear, $attmonth, "EmployeeID", $eemkey['EmployeeID']);
                    $calculatedstatus="";
                    $calst="";
                    if(count($caltdsal)>0){
                        $calculatedstatus="calculated";
                        $calst = "<span class='badge badge-pill badge-success'>calculated</span>";
                        if (trim((string)($caltdsal[0]['requestno'] ?? '')) !== '') {
                            $calst = "<span class='badge bg-dark' title='Salary already sent for payment (Request No. " . htmlspecialchars($caltdsal[0]['requestno'], ENT_QUOTES) . "). It will not change.'>sent for payment</span>";
                        }
                    }
                    // employee salary details
                    $empsl=fetchEmployeeSalaryData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $eemkey['EmployeeID'], $salaryyearmonth);
                    if(empty($empsl)){
                        $empsl=fetchEmployeeSalaryData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $eemkey['EmployeeID'], null);
                    }
                    $calGross = 0;
                    $calBasic = 0;
                    $calHRA = 0;
                    $calConveyance = 0;
                    $calAllowance = 0;
                    $calEmpPFContribution = 0;
                    $calEmpESICContribution = 0;
                    $calEmpTaxDeduction = 0;
                    $calEmpOtherDeduction = 0;
                    $calOvertimePay = 0;
                    $calArrearAmount = 0;
                    ensureEmployeeArrearTableExists($hrmconn);
                    $tblArrearName = getActualHrmTableName($hrmconn, 'hrm_employeearrear');
                    $stArr = $hrmconn->prepare("SELECT IFNULL(SUM(ArrearAmount), 0) as totArr FROM `{$tblArrearName}` WHERE EmployeeID = ? AND SalaryYear = ? AND SalaryMonth = ? AND (Status IS NULL OR Status != 'Rejected')");
                    if ($stArr) {
                        $empIdVal = intval($eemkey['EmployeeID']);
                        $stArr->bind_param("iii", $empIdVal, $attyear, $attmonth);
                        $stArr->execute();
                        $calArrearAmount = floatval($stArr->get_result()->fetch_assoc()['totArr'] ?? 0);
                        $stArr->close();
                    }
                    $ttldeduction =0;
                    $netPayAmount = 0;
                    $AdvdeductionPerMonth=0;
                    $grossSalaryMaster = 0;
                    if(count($empsl)>0){
                        $emkkey = $empsl[0];
                        $grossSalaryMaster = floatval($emkkey['GrossSalary'] ?? 0);
                        $calGross = calculateGrossSalary($emkkey['GrossSalary'], $daysinmonth, $CalculatedPresentDays);
                        $calBasic = calculateBasicSalary($emkkey['BasicSalary'], $daysinmonth, $CalculatedPresentDays);
                        $calHRA = calculateHRASalary($emkkey['HRA'], $daysinmonth, $CalculatedPresentDays);
                        $calConveyance = calculateConveyanceSalary($emkkey['ConveyanceAllowance'], $daysinmonth, $CalculatedPresentDays);
                        $calAllowance = calculateAllowanceSalary($emkkey['SpecialAllowance'], $daysinmonth, $CalculatedPresentDays);

                        // advance agains salary deduction
                        $empSalary=fetchEmployeeAdvanceMasterData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $eemkey['EmployeeID']);
                        
                        $AdvdeductionPerMonth = min($empSalary[0]['NetAdvance'],$empSalary[0]['DeductionPerMonth']);
                        // salary already saved for this month: the advance balance already has this month's
                        // deduction taken out, so keep the advance that was saved (recalculation must not change it)
                        if (count($caltdsal) > 0) {
                            $AdvdeductionPerMonth = floatval($caltdsal[0]['AdvanceDeduction'] ?? 0);
                        }

                        // employee deduction
                        $empddct=getEmployeeDeductionsComponents($hrmconn, $companyid, $subcompanyid, $projectid, $eemkey['EmployeeID']);                            
                        $calEmpPFContribution = 0;
                        $calEmpESICContribution = 0;
                        $calEmpTaxDeduction = 0;
                        $calEmpOtherDeduction = 0;
                        $calOvertimePay = 0;
                        $ttldeduction =0;
                        $netPayAmount = 0;
                        if(count($empddct)>0){
                            foreach ($empddct as $empddkey) {
                                if($empddkey['DeductionId']==1){
                                    $pfDetails = calculatePFDetails_Salary($calBasic, $empddkey, $calGross);
                                    $calEmpPFContribution = $pfDetails['employee_contribution'];
                                }else if($empddkey['DeductionId']==3){
                                    $esicDetails = calculateESIC_Salary($emkkey['GrossSalary'], $calBasic, $empddkey, $calGross);

                                    $calEmpESICContribution = $esicDetails['employee_contribution'];
                                }else if($empddkey['DeductionId']==4){
                                    $calEmpTaxDeduction = 0;
                                    if ($empddkey['EmployeeDeductionType'] == "" || strtolower($empddkey['EmployeeDeductionType']) == "fixed") {
                                        $calEmpTaxDeduction = $empddkey['EmployeeDeductionValue'] ?? 0;
                                    }else if($empddkey['EmployeeDeductionType']=="Percentage" || $empddkey['EmployeeDeductionType']=="percentage"){
                                        // echo "txtbse: ".$empddkey['EmployeeDeductionBase'];
                                        if(strtolower($empddkey['EmployeeDeductionBase'])=="gross"){
                                            $calEmpTaxDeduction = round(($calGross * $empddkey['EmployeeDeductionValue'])/100, 2) ?? 0;
                                        }else if(strtolower($empddkey['EmployeeDeductionBase'])=="basic"){
                                            $calEmpTaxDeduction = round(($calBasic * $empddkey['EmployeeDeductionValue'])/100, 2) ?? 0;
                                        }
                                    }
                                }else{
                                    if(strtolower($empddkey['EmployeeDeductionType'])=="gross"){
                                        $calEmpOtherDeduction += calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'],$empddkey['EmployeeDeductionValue'],$calGross);
                                    }else if(strtolower($empddkey['EmployeeDeductionType'])=="basic"){
                                        $calEmpOtherDeduction += calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'],$empddkey['EmployeeDeductionValue'],$calBasic);
                                    }
                                }
                            }
                        }
                        $ttldeduction = floatval($calEmpPFContribution + $calEmpESICContribution + $calEmpTaxDeduction + $calEmpOtherDeduction);
                        $grossEarnings = floatval($calBasic + $calHRA + $calConveyance + $calAllowance + $calOvertimePay + $calArrearAmount);
                        $netSalaryBeforeAdv = floatval($grossEarnings - $ttldeduction);

                        if (floatval($AdvdeductionPerMonth) > floatval($netSalaryBeforeAdv)) {
                            $AdvdeductionPerMonth = max(0, $netSalaryBeforeAdv);
                        }
                        $rawNetPayAmount = max(0, floatval($netSalaryBeforeAdv) - floatval($AdvdeductionPerMonth));
                        
                        $netPayAmount = round($rawNetPayAmount);
                        $roundOffVal = round($netPayAmount - $rawNetPayAmount, 2);

                    }                    

                    $empDashUrl = 'empPanel/index.php?empid='.$eemkey['EmployeeID'].'&accessby=adminu';
                    $noAttBadge = ($isAttReq === 'no') ? ' <sup><span class="badge bg-warning text-dark ms-1" style="font-size:10px;"><i class="ti ti-calendar-off me-1"></i>No Att Req</span></sup>' : '';
                    $empCombinedLink = '<a href="'.$empDashUrl.'" target="_blank" class="text-decoration-none" title="Click to open Employee Dashboard for attendance edit/correction"><span class="fw-bold text-danger me-1">'.$eemkey['EmployeeID'].'</span> - '.$empname.'</a> <sup>'.$calst.'</sup>' . $noAttBadge
                        . salaryHoldCellHtml($salHoldMap[intval($eemkey['EmployeeID'])] ?? null, $canHoldSalary, count($caltdsal) > 0 && trim((string)($caltdsal[0]['requestno'] ?? '')) !== '');

                    $emplt .= '<tr data-companyid="'.$companyid.'" data-subcompanyid="'.$subcompanyid.'" data-projectid="'.$projectid.'" data-employeeid="'.$eemkey['EmployeeID'].'" data-employeename="'.$empname.'" data-attendanceyear="'.$attyear.'" data-attendancemonth="'.$attmonth.'" data-calculatedstatus="'.$calculatedstatus.'" data-netpayableamount="'.$netPayAmount.'" data-roundoff="'.$roundOffVal.'" data-advdeduction="'.$AdvdeductionPerMonth.'" data-arrearamount="'.$calArrearAmount.'">
                       <td>'.$sno.'</td>
                       <td class="employeename text-start" style="text-align:left !important;">'.$empCombinedLink.'</td>
                       <td class="grosssalary fw-semibold text-dark">'.$grossSalaryMaster.'</td>
                       <td class="presentdays">'.$CalculatedPresentDays.'</td>
                       <td class="basic">'.$calBasic.'</td>
                       <td class="hra">'.$calHRA.'</td>
                       <td class="allowances">'.$calConveyance.'</td>
                       <td class="allowances">'.$calAllowance.'</td>
                       <td class="arrearamount fw-semibold text-primary">'.$calArrearAmount.'</td>
                       <td class="epfdeduction">'.$calEmpPFContribution.'</td>
                       <td class="esicdeduction">'.$calEmpESICContribution.'</td>
                       <td class="emptaxdeduction">'.$calEmpTaxDeduction.'</td>
                       <td class="advdeduction" contenteditable="true">'.$AdvdeductionPerMonth.'</td>
                       <td class="otherdeduction">'.$calEmpOtherDeduction.'</td>
                       <td class="netpayable">'.$netPayAmount.'</td>
                   </tr>';
                }
            }
            $sno++;
        }
    }

    // Also include any active employees whose attendance is NOT required (isAttendanceRequired = 'no') but not yet in $empatt
    $allEligible = fetchEmployeeDataForSalaryCalculation($hrmconn, $companyid, $subcompanyid, $projectid, $attyear, $attmonth);
    if (!empty($allEligible)) {
        foreach ($allEligible as $eemkey) {
            if (in_array($eemkey['EmployeeID'], $processedEmpIds)) {
                continue;
            }
            $isAttReq = strtolower(trim($eemkey['isAttendanceRequired'] ?? 'yes'));
            if ($isAttReq !== 'no') {
                continue;
            }
            $processedEmpIds[] = $eemkey['EmployeeID'];

            $daysinmonth = intval(date("t", strtotime($salaryyearmonth . "-01")));
            $CalculatedPresentDays = floatval($daysinmonth);
            $workingdaysinmonth = $daysinmonth;
            $empname = trim($eemkey['FirstName'].' '.$eemkey['MiddleName'].' '.$eemkey['LastName']);

            // checkcalculated Salary
            $caltdsal = getEmployeeCalculatedSalary($hrmconn, $companyid, $subcompanyid, $projectid, $attyear, $attmonth, "EmployeeID", $eemkey['EmployeeID']);
            $calculatedstatus = "";
            $calst = "";
            if (count($caltdsal) > 0) {
                $calculatedstatus = "calculated";
                $calst = "<span class='badge badge-pill badge-success'>calculated</span>";
                if (trim((string)($caltdsal[0]['requestno'] ?? '')) !== '') {
                    $calst = "<span class='badge bg-dark' title='Salary already sent for payment (Request No. " . htmlspecialchars($caltdsal[0]['requestno'], ENT_QUOTES) . "). It will not change.'>sent for payment</span>";
                }
            }

            // employee salary details
            $empsl = fetchEmployeeSalaryData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $eemkey['EmployeeID'], $salaryyearmonth);
            if (empty($empsl)) {
                $empsl = fetchEmployeeSalaryData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $eemkey['EmployeeID'], null);
            }
            $calGross = 0;
            $calBasic = 0;
            $calHRA = 0;
            $calConveyance = 0;
            $calAllowance = 0;
            $calEmpPFContribution = 0;
            $calEmpESICContribution = 0;
            $calEmpTaxDeduction = 0;
            $calEmpOtherDeduction = 0;
            $calOvertimePay = 0;
            $calArrearAmount = 0;
            ensureEmployeeArrearTableExists($hrmconn);
            $tblArrearName = getActualHrmTableName($hrmconn, 'hrm_employeearrear');
            $stArr = $hrmconn->prepare("SELECT IFNULL(SUM(ArrearAmount), 0) as totArr FROM `{$tblArrearName}` WHERE EmployeeID = ? AND SalaryYear = ? AND SalaryMonth = ? AND (Status IS NULL OR Status != 'Rejected')");
            if ($stArr) {
                $empIdVal = intval($eemkey['EmployeeID']);
                $stArr->bind_param("iii", $empIdVal, $attyear, $attmonth);
                $stArr->execute();
                $calArrearAmount = floatval($stArr->get_result()->fetch_assoc()['totArr'] ?? 0);
                $stArr->close();
            }
            $ttldeduction = 0;
            $netPayAmount = 0;
            $AdvdeductionPerMonth = 0;
            $grossSalaryMaster = 0;
            if (count($empsl) > 0) {
                $emkkey = $empsl[0];
                $grossSalaryMaster = floatval($emkkey['GrossSalary'] ?? 0);
                $calGross = calculateGrossSalary($emkkey['GrossSalary'], $daysinmonth, $CalculatedPresentDays);
                $calBasic = calculateBasicSalary($emkkey['BasicSalary'], $daysinmonth, $CalculatedPresentDays);
                $calHRA = calculateHRASalary($emkkey['HRA'], $daysinmonth, $CalculatedPresentDays);
                $calConveyance = calculateConveyanceSalary($emkkey['ConveyanceAllowance'], $daysinmonth, $CalculatedPresentDays);
                $calAllowance = calculateAllowanceSalary($emkkey['SpecialAllowance'], $daysinmonth, $CalculatedPresentDays);

                $empSalary = fetchEmployeeAdvanceMasterData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $eemkey['EmployeeID']);
                $AdvdeductionPerMonth = min($empSalary[0]['NetAdvance'] ?? 0, $empSalary[0]['DeductionPerMonth'] ?? 0);
                // salary already saved for this month: keep the advance that was saved (see above)
                if (count($caltdsal) > 0) {
                    $AdvdeductionPerMonth = floatval($caltdsal[0]['AdvanceDeduction'] ?? 0);
                }

                $empddct = getEmployeeDeductionsComponents($hrmconn, $companyid, $subcompanyid, $projectid, $eemkey['EmployeeID']);                            
                if (count($empddct) > 0) {
                    foreach ($empddct as $empddkey) {
                        if ($empddkey['DeductionId'] == 1) {
                            $pfDetails = calculatePFDetails_Salary($calBasic, $empddkey, $calGross);
                            $calEmpPFContribution = $pfDetails['employee_contribution'];
                        } else if ($empddkey['DeductionId'] == 3) {
                            $esicDetails = calculateESIC_Salary($emkkey['GrossSalary'], $calBasic, $empddkey, $calGross);
                            $calEmpESICContribution = $esicDetails['employee_contribution'];
                        } else if ($empddkey['DeductionId'] == 4) {
                            $dedType = strtolower($empddkey['EmployeeDeductionType'] ?? '');
                            $dedBase = strtolower($empddkey['EmployeeDeductionBase'] ?? '');
                            if ($dedType == "" || $dedType == "fixed") {
                                $calEmpTaxDeduction = floatval($empddkey['EmployeeDeductionValue'] ?? 0);
                            } else if ($dedType == "percentage") {
                                if ($dedBase == "gross") {
                                    $calEmpTaxDeduction = round(($calGross * floatval($empddkey['EmployeeDeductionValue'])) / 100, 2);
                                } else if ($dedBase == "basic") {
                                    $calEmpTaxDeduction = round(($calBasic * floatval($empddkey['EmployeeDeductionValue'])) / 100, 2);
                                }
                            }
                        } else {
                            $dedBase = strtolower($empddkey['EmployeeDeductionBase'] ?? '');
                            if ($dedBase == "gross") {
                                $calEmpOtherDeduction += calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'], $empddkey['EmployeeDeductionValue'], $calGross);
                            } else if ($dedBase == "basic") {
                                $calEmpOtherDeduction += calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'], $empddkey['EmployeeDeductionValue'], $calBasic);
                            } else {
                                $calEmpOtherDeduction += calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'], $empddkey['EmployeeDeductionValue'], "");
                            }
                        }
                    }
                }
                $ttldeduction = floatval($calEmpPFContribution + $calEmpESICContribution + $calEmpTaxDeduction + $calEmpOtherDeduction);
                $grossEarnings = floatval($calBasic + $calHRA + $calConveyance + $calAllowance + $calOvertimePay + $calArrearAmount);
                $netSalaryBeforeAdv = floatval($grossEarnings - $ttldeduction);

                if (floatval($AdvdeductionPerMonth) > floatval($netSalaryBeforeAdv)) {
                    $AdvdeductionPerMonth = max(0, $netSalaryBeforeAdv);
                }
                $rawNetPayAmount = max(0, floatval($netSalaryBeforeAdv) - floatval($AdvdeductionPerMonth));
                $netPayAmount = round($rawNetPayAmount);
                $roundOffVal = round($netPayAmount - $rawNetPayAmount, 2);
            }

            $empDashUrl = 'empPanel/index.php?empid=' . $eemkey['EmployeeID'] . '&accessby=adminu';
            $noAttBadge = ' <sup><span class="badge bg-warning text-dark ms-1" style="font-size:10px;"><i class="ti ti-calendar-off me-1"></i>No Att Req</span></sup>';
            $empCombinedLink = '<a href="' . $empDashUrl . '" target="_blank" class="text-decoration-none"><span class="fw-bold text-danger me-1">' . $eemkey['EmployeeID'] . '</span> - ' . $empname . '</a> <sup>' . $calst . '</sup>' . $noAttBadge
                . salaryHoldCellHtml($salHoldMap[intval($eemkey['EmployeeID'])] ?? null, $canHoldSalary, count($caltdsal) > 0 && trim((string)($caltdsal[0]['requestno'] ?? '')) !== '');

            $emplt .= '<tr data-companyid="' . $companyid . '" data-subcompanyid="' . $subcompanyid . '" data-projectid="' . $projectid . '" data-employeeid="' . $eemkey['EmployeeID'] . '" data-employeename="' . $empname . '" data-attendanceyear="' . $attyear . '" data-attendancemonth="' . $attmonth . '" data-calculatedstatus="' . $calculatedstatus . '" data-netpayableamount="' . $netPayAmount . '" data-roundoff="' . $roundOffVal . '" data-advdeduction="' . $AdvdeductionPerMonth . '" data-arrearamount="' . $calArrearAmount . '">
               <td>' . $sno . '</td>
               <td class="employeename text-start" style="text-align:left !important;">' . $empCombinedLink . '</td>
               <td class="grosssalary fw-semibold text-dark">' . $grossSalaryMaster . '</td>
               <td class="presentdays">' . $CalculatedPresentDays . '</td>
               <td class="basic">' . $calBasic . '</td>
               <td class="hra">' . $calHRA . '</td>
               <td class="allowances">' . $calConveyance . '</td>
               <td class="allowances">' . $calAllowance . '</td>
               <td class="arrearamount fw-semibold text-primary">' . $calArrearAmount . '</td>
               <td class="epfdeduction">' . $calEmpPFContribution . '</td>
               <td class="esicdeduction">' . $calEmpESICContribution . '</td>
               <td class="emptaxdeduction">' . $calEmpTaxDeduction . '</td>
               <td class="advdeduction" contenteditable="true">' . $AdvdeductionPerMonth . '</td>
               <td class="otherdeduction">' . $calEmpOtherDeduction . '</td>
               <td class="netpayable">' . $netPayAmount . '</td>
           </tr>';
            $sno++;
        }
    }
    echo json_encode($emplt);   
}else if($action=="CalculatedSalaryData"){
    $companyid = $_POST['companyid'] ?? null;
    $subcompanyid = $_POST['subcompanyid'] ?? null;
    $projectid = $_POST['projectid'] ?? null;
    $salaryyearmonth = $_POST['salaryyearmonth'] ?? null;
    $salaryyearmonthexp = explode("-", $salaryyearmonth);
    $attyear = $salaryyearmonthexp[0];
    $attmonth = $salaryyearmonthexp[1];
    $calculatessalary = getEmployeeCalculatedSalary($hrmconn, $companyid, $subcompanyid, $projectid, $attyear, $attmonth, 'All', "");
    $calsallist=array();
    if(count($calculatessalary)>0){
        foreach ($calculatessalary as $calsalkey) {
            $emplist = fetchEmployeeData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $calsalkey['EmployeeID']);
            if(count($emplist)>0){
                foreach ($emplist as $eemkey) {
                    $EmployeeID = $eemkey['EmployeeID'];
                    $paytoid = $eemkey['paytoid'];
                    $EmployeeName = $eemkey['FirstName'].' '.$eemkey['MiddleName'].' '.$eemkey['LastName'];
                }
            }
            $calsallist[]=array('EmployeeID'=>$EmployeeID, 'EmployeeName'=>$EmployeeName, 'SalaryID'=>$calsalkey['SalaryID'], 'SalaryYear'=>$calsalkey['SalaryYear'], 'SalaryMonth'=>$calsalkey['SalaryMonth'], 'GrossSalary'=>$calsalkey['GrossSalary'], 'BasicSalary'=>$calsalkey['BasicSalary'], 'HRA'=>$calsalkey['HRA'], 'Conveyance'=>$calsalkey['Conveyance'], 'Allowances'=>$calsalkey['Allowances'], 'NetSalary'=>$calsalkey['NetSalary'], 'ReferenceNo'=>$calsalkey['requestno']);
        }
    }
    echo json_encode($calsallist);
}else if($action=="PendingBookFromCalculatedSalaryData"){
    $companyid = $_POST['companyid'] ?? null;
    $subcompanyid = $_POST['subcompanyid'] ?? null;
    $projectid = $_POST['projectid'] ?? null;
    $salaryyearmonth = $_POST['salaryyearmonth'] ?? null;
    $salaryyearmonthexp = explode("-", $salaryyearmonth);
    $attyear = $salaryyearmonthexp[0];
    $attmonth = $salaryyearmonthexp[1];
    
    $calculatessalary = getEmployeeCalculatedSalary($hrmconn, $companyid, $subcompanyid, $projectid, $attyear, $attmonth, 'pendingforbook', "");
    // Salaries on hold are listed, but cannot be selected for Create Book
    $holdMap = getSalaryHoldMap($hrmconn, $companyid, $subcompanyid, $projectid, $attyear, $attmonth);
    // resigned before this month: that salary is not paid (not listed)
    $leftBeforeMonth = getEmployeesLeftBeforeMonth($hrmconn, $projectid, $attyear, $attmonth);
    $calsallist=array();
    if(count($calculatessalary)>0){
        foreach ($calculatessalary as $calsalkey) {
            if (isset($leftBeforeMonth[intval($calsalkey['EmployeeID'])])) {
                continue;
            }
            $emplist = fetchEmployeeData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $calsalkey['EmployeeID']);
            if(count($emplist)>0){
                foreach ($emplist as $eemkey) {
                    $EmployeeID = $eemkey['EmployeeID'];
                    $paytoid = $eemkey['paytoid'];
                    $EmployeeName = $eemkey['FirstName'].' '.$eemkey['MiddleName'].' '.$eemkey['LastName'];
                }
            }
            $attdata = fetchEmployeeCalculatedAttendance($hrmconn, $companyid, $subcompanyid, $projectid, $attyear, $attmonth, "EmployeeID", $calsalkey['EmployeeID']);
            $presentDays = $attdata[0]['TotalPayableDays'] ?? 0;

            $holdRow = $holdMap[intval($calsalkey['EmployeeID'])] ?? null;
            $calsallist[]=array('EmployeeID'=>$EmployeeID, 'EmployeeName'=>$EmployeeName, 'SalaryID'=>$calsalkey['SalaryID'], 'SalaryYear'=>$calsalkey['SalaryYear'], 'SalaryMonth'=>$calsalkey['SalaryMonth'], 'payableDays'=>$presentDays, 'GrossSalary'=>$calsalkey['GrossSalary'], 'BasicSalary'=>$calsalkey['BasicSalary'], 'HRA'=>$calsalkey['HRA'], 'Conveyance'=>$calsalkey['Conveyance'], 'Allowances'=>$calsalkey['Allowances'], 'NetSalary'=>$calsalkey['NetSalary'], 'ReferenceNo'=>$calsalkey['requestno'], 'OnHold'=>$holdRow ? 1 : 0, 'HoldReason'=>$holdRow['HoldReason'] ?? '');
        }
    }
    echo json_encode($calsallist);
}else if($action=="InsertOrUpdateCalculatedSalary_Payroll"){
    $companyid = $_POST['companyid'] ?? null;
    $subcompanyid = $_POST['subcompanyid'] ?? null;
    $projectid = $_POST['projectid'] ?? null;
    $loginname = $_POST['loginname'] ?? '';
    $subprojectid = 0;
    $salaryyearmonth = $_POST['salaryyearmonth'] ?? null;
    $salaryyearmonthexp = explode("-", $salaryyearmonth);
    $attyear = $salaryyearmonthexp[0];
    $attmonth = $salaryyearmonthexp[1];
    $MonthYearSalary = $attyear . "-" . str_pad($attmonth, 2, "0", STR_PAD_LEFT);
    $empSalaryData = json_decode($_POST['empSalaryData'], true);

    if(is_array($empSalaryData) && count($empSalaryData) > 0){
        $uniqueEmpSalaryData = [];
        $seenEmployees = [];
        foreach ($empSalaryData as $item) {
            $empId = $item['employeeid'] ?? '';
            if (!in_array($empId, $seenEmployees)) {
                $seenEmployees[] = $empId;
                $uniqueEmpSalaryData[] = $item;
            }
        }
        $empSalaryData = $uniqueEmpSalaryData;
    }

    $SalaryResultMsg = [];
    if(is_array($empSalaryData) && count($empSalaryData) > 0){
        foreach ($empSalaryData as $empSalkey) {
            $currentEmpId = $empSalkey['employeeid'] ?? '';
            $currentEmpName = $empSalkey['employeename'] ?? '';

            try {
                $emplist = fetchEmployeeData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $currentEmpId);
                if(empty($emplist)){
                    $SalaryResultMsg[] = [
                        'status' => 'error',
                        'message' => 'Employee details not found',
                        'employeeid' => $currentEmpId,
                        'employeename' => $currentEmpName
                    ];
                    continue;
                }

                $eemkey = $emplist[0];
                $empname = trim($eemkey['FirstName'] . ' ' . $eemkey['MiddleName'] . ' ' . $eemkey['LastName']);
                if(empty($currentEmpName)) $currentEmpName = $empname;
                $isAttReq = strtolower(trim($eemkey['isAttendanceRequired'] ?? 'yes'));

                // salary already sent for payment: never change it (saving again / recalculation skips it)
                $paidReqNo = isSalaryPaymentRequested($hrmconn, $companyid, $subcompanyid, $projectid, $currentEmpId, $attyear, $attmonth);
                if ($paidReqNo !== '') {
                    $SalaryResultMsg[] = [
                        'status' => 'skipped',
                        'message' => 'Already sent for payment (Request No. ' . $paidReqNo . '), not changed',
                        'employeeid' => $currentEmpId,
                        'employeename' => $currentEmpName
                    ];
                    continue;
                }

                // resigned before this month: no salary for this month
                $leftOn = payrollValidDate($eemkey['DateOfResignation'] ?? '');
                if ($leftOn !== '' && $leftOn < sprintf('%04d-%02d-01', intval($attyear), intval($attmonth))) {
                    $SalaryResultMsg[] = [
                        'status' => 'skipped',
                        'message' => 'Left on ' . date('d/m/Y', strtotime($leftOn)) . ', before this month, not saved',
                        'employeeid' => $currentEmpId,
                        'employeename' => $currentEmpName
                    ];
                    continue;
                }

                $empatt = fetchEmployeeCalculatedAttendance($hrmconn, $companyid, $subcompanyid, $projectid, $attyear, $attmonth, "EmployeeID", $currentEmpId);
                if(empty($empatt)){
                    if ($isAttReq === 'no') {
                        $daysinmonth = intval(date("t", strtotime($salaryyearmonth . "-01")));
                        $CalculatedPresentDays = floatval($daysinmonth);
                    } else {
                        $SalaryResultMsg[] = [
                            'status' => 'error',
                            'message' => 'Attendance not calculated for this month',
                            'employeeid' => $currentEmpId,
                            'employeename' => $currentEmpName
                        ];
                        continue;
                    }
                } else {
                    $calatkey = $empatt[0];
                    $daysinmonth = intval($calatkey['TotalDaysInMonth'] ?? 0);
                    if($daysinmonth <= 0){
                        $daysinmonth = intval(date("t", strtotime($salaryyearmonth . "-01")));
                    }
                    if ($isAttReq === 'no') {
                        $CalculatedPresentDays = floatval($daysinmonth);
                    } else {
                        $CalculatedPresentDays = (isset($calatkey['TotalPayableDays']) && $calatkey['TotalPayableDays'] !== '' && floatval($calatkey['TotalPayableDays']) >= 0) 
                            ? floatval($calatkey['TotalPayableDays']) 
                            : floatval($calatkey['CalculatedPresentDays'] ?? 0);
                    }
                }

                // Employee salary details (with fallback if dated version doesn't exist)
                $empsl = fetchEmployeeSalaryData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $currentEmpId, $salaryyearmonth);
                if(empty($empsl)){
                    $empsl = fetchEmployeeSalaryData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $currentEmpId, null);
                }

                if(empty($empsl)){
                    $SalaryResultMsg[] = [
                        'status' => 'error',
                        'message' => 'Salary structure missing in Employee Master',
                        'employeeid' => $currentEmpId,
                        'employeename' => $currentEmpName
                    ];
                    continue;
                }

                $emkkey = $empsl[0];
                $PaymentDate = $emkkey['PaymentDate'] ?? '';
                $CurrencyCode = $emkkey['CurrencyCode'] ?? 'INR';
                $PaymentMethod = $emkkey['PaymentMethod'] ?? 'Bank Transfer';

                $calGross = calculateGrossSalary($emkkey['GrossSalary'], $daysinmonth, $CalculatedPresentDays);
                $calBasic = calculateBasicSalary($emkkey['BasicSalary'], $daysinmonth, $CalculatedPresentDays);
                $calHRA = calculateHRASalary($emkkey['HRA'], $daysinmonth, $CalculatedPresentDays);
                $calConveyance = calculateConveyanceSalary($emkkey['ConveyanceAllowance'], $daysinmonth, $CalculatedPresentDays);
                $calAllowance = calculateAllowanceSalary($emkkey['SpecialAllowance'], $daysinmonth, $CalculatedPresentDays);

                $AdvanceDeduction = floatval($empSalkey['advanceagainstdeduction'] ?? 0);

                // Employee deductions
                $empddct = getEmployeeDeductionsComponents($hrmconn, $companyid, $subcompanyid, $projectid, $currentEmpId);
                $calEmpPFContribution = 0;
                $calEmpESICContribution = 0;
                $calEmpTaxDeduction = 0;
                $calEmpOtherDeduction = 0;
                $calOvertimePay = 0;
                $calArrearAmount = 0;
                ensureEmployeeArrearTableExists($hrmconn);
                $tblArrearName = getActualHrmTableName($hrmconn, 'hrm_employeearrear');
                $stArr = $hrmconn->prepare("SELECT IFNULL(SUM(ArrearAmount), 0) as totArr FROM `{$tblArrearName}` WHERE EmployeeID = ? AND SalaryYear = ? AND SalaryMonth = ? AND (Status IS NULL OR Status != 'Rejected')");
                if ($stArr) {
                    $stArr->bind_param("iii", $currentEmpId, $attyear, $attmonth);
                    $stArr->execute();
                    $calArrearAmount = floatval($stArr->get_result()->fetch_assoc()['totArr'] ?? 0);
                    $stArr->close();
                }
                $EPFdata = [];
                $ESICdata = [];
                $deductionData = [];

                if(count($empddct) > 0){
                    foreach ($empddct as $empddkey) {
                        $dedId = intval($empddkey['DeductionId']);
                        $deductionAmount = 0;

                        if($dedId == 1){ // PF
                            $pfDetails = calculatePFDetails_Salary($calBasic, $empddkey, $calGross);
                            $calEmpPFContribution = floatval($pfDetails['employee_contribution'] ?? 0);
                            $deductionAmount = $calEmpPFContribution;
                            if($deductionAmount > 0){
                                $EPFdata = [
                                    'companyid' => $companyid,
                                    'subcompanyid' => $subcompanyid,
                                    'projectid' => $projectid,
                                    'EmployeeId' => $currentEmpId,
                                    'DeductionId' => $dedId,
                                    'DeductionName' => $empddkey['DeductionName'] ?? 'EPF',
                                    'BasicSalary' => $calBasic,
                                    'EmployeePF' => $pfDetails['employee_contribution'],
                                    'EPS' => $pfDetails['eps_contribution'],
                                    'EmployerPF' => $pfDetails['employer_contribution'],
                                    'EDLI' => $pfDetails['edli_contribution'],
                                    'PFAdmin' => $pfDetails['epf_admin_charges'],
                                    'EDLIAdmin' => $pfDetails['edli_admin_charges'],
                                    'SalaryYear' => $attyear,
                                    'SalaryMonth' => $attmonth,
                                    'DeductedFromSalaryId' => ''
                                ];
                            }
                        } else if($dedId == 3){ // ESIC
                            $esicDetails = calculateESIC_Salary($emkkey['GrossSalary'], $calBasic, $empddkey, $calGross);
                            $calEmpESICContribution = floatval($esicDetails['employee_contribution'] ?? 0);
                            $deductionAmount = $calEmpESICContribution;
                            if($deductionAmount > 0){
                                $ESICdata = [
                                    'companyid' => $companyid,
                                    'subcompanyid' => $subcompanyid,
                                    'projectid' => $projectid,
                                    'EmployeeId' => $currentEmpId,
                                    'DeductionId' => $dedId,
                                    'DeductionName' => $empddkey['DeductionName'] ?? 'ESIC',
                                    'GrossSalary' => $calGross,
                                    'EmployeeESIC' => $esicDetails['employee_contribution'],
                                    'EmployerESIC' => $esicDetails['employer_contribution'],
                                    'SalaryYear' => $attyear,
                                    'SalaryMonth' => $attmonth,
                                    'DeductedFromSalaryId' => ''
                                ];
                            }
                        } else if($dedId == 4){ // Tax
                            $calEmpTaxDeduction = 0;
                            $dedType = strtolower($empddkey['EmployeeDeductionType'] ?? '');
                            $dedBase = strtolower($empddkey['EmployeeDeductionBase'] ?? '');
                            if($dedType == "" || $dedType == "fixed"){
                                $calEmpTaxDeduction = floatval($empddkey['EmployeeDeductionValue'] ?? 0);
                            } else if($dedType == "percentage"){
                                if($dedBase == "gross"){
                                    $calEmpTaxDeduction = round(($calGross * floatval($empddkey['EmployeeDeductionValue'])) / 100, 2);
                                } else if($dedBase == "basic"){
                                    $calEmpTaxDeduction = round(($calBasic * floatval($empddkey['EmployeeDeductionValue'])) / 100, 2);
                                }
                            }
                            $deductionAmount = $calEmpTaxDeduction;
                        } else { // Other
                            $dedBase = strtolower($empddkey['EmployeeDeductionBase'] ?? '');
                            if($dedBase == "gross"){
                                $calEmpOtherDeduction += calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'], $empddkey['EmployeeDeductionValue'], $calGross);
                                $deductionAmount = calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'], $empddkey['EmployeeDeductionValue'], $calGross);
                            } else if($dedBase == "basic"){
                                $calEmpOtherDeduction += calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'], $empddkey['EmployeeDeductionValue'], $calBasic);
                                $deductionAmount = calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'], $empddkey['EmployeeDeductionValue'], $calBasic);
                            } else {
                                $calEmpOtherDeduction += calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'], $empddkey['EmployeeDeductionValue'], "");
                                $deductionAmount = calculateOtherDeduction_Salary($empddkey['EmployeeDeductionType'], $empddkey['EmployeeDeductionValue'], "");
                            }
                        }

                        if($deductionAmount > 0){
                            $deductionData[] = [
                                'companyid' => $companyid,
                                'subcompanyid' => $subcompanyid,
                                'projectid' => $projectid,
                                'EmployeeId' => $currentEmpId,
                                'DeductionId' => $dedId,
                                'DeductionName' => $empddkey['DeductionName'] ?? '',
                                'DeductionType' => $empddkey['EmployeeDeductionType'] ?? '',
                                'DeductionBase' => $empddkey['EmployeeDeductionBase'] ?? '',
                                'DeductionValue' => $empddkey['EmployeeDeductionValue'] ?? 0,
                                'DeductionAmount' => $deductionAmount,
                                'SalaryYear' => $attyear,
                                'SalaryMonth' => $attmonth,
                                'DeductedFromSalaryId' => ''
                            ];
                        }
                    }
                }

                $ttldeduction = floatval($calEmpPFContribution + $calEmpESICContribution + $calEmpTaxDeduction + $calEmpOtherDeduction);
                $grossEarnings = floatval($calBasic + $calHRA + $calConveyance + $calAllowance + $calOvertimePay + $calArrearAmount);
                $netSalaryBeforeAdv = floatval($grossEarnings - $ttldeduction);

                if (floatval($AdvanceDeduction) > floatval($netSalaryBeforeAdv)) {
                    $AdvanceDeduction = max(0, $netSalaryBeforeAdv);
                }
                $rawNetPayAmount = max(0, floatval($netSalaryBeforeAdv) - floatval($AdvanceDeduction));
                $roundedNetSalary = round($rawNetPayAmount);
                $roundOffVal = round($roundedNetSalary - $rawNetPayAmount, 2);

                $description = 'Salary Processed for the month ' . $attyear . '-' . $attmonth;
                $salaryData = [
                    'EmployeeID' => $currentEmpId,
                    'CompanyID' => $companyid,
                    'SubCompanyID' => $subcompanyid,
                    'ProjectID' => $projectid,
                    'SalaryYear' => $attyear,
                    'SalaryMonth' => $attmonth,
                    'GrossSalary' => $calGross,
                    'BasicSalary' => $calBasic,
                    'HRA' => $calHRA,
                    'Conveyance' => $calConveyance,
                    'Allowances' => $calAllowance,
                    'OvertimePay' => $calOvertimePay,
                    'ArrearAmount' => $calArrearAmount,
                    'Deductions' => $ttldeduction,
                    'AdvanceDeduction' => $AdvanceDeduction,
                    'NetSalary' => $roundedNetSalary,
                    'RoundOff' => $roundOffVal,
                    'PaymentDate' => $PaymentDate,
                    'CurrencyCode' => $CurrencyCode,
                    'PaymentMethod' => $PaymentMethod,
                    'Comments' => 'Salary Processed for the month ' . $attyear . '-' . $attmonth
                ];

                $jSalaryResult = insertOrUpdateEmployeeCalculatedSalary($hrmconn, $salaryData);
                $SalaryResult = json_decode($jSalaryResult, true);

                if(!empty($SalaryResult['SalaryID'])){
                    $salId = intval($SalaryResult['SalaryID']);
                    @$hrmconn->query("UPDATE hrm_EmployeeCalculatedSalary SET NetSalary = '{$roundedNetSalary}', RoundOff = '{$roundOffVal}' WHERE SalaryID = '{$salId}'");

                    // Update linked employee arrears to Processed status
                    $tblArrearName = getActualHrmTableName($hrmconn, 'hrm_employeearrear');
                    @$hrmconn->query("UPDATE `{$tblArrearName}` SET Status = 'Processed', SalaryID = '{$salId}' WHERE EmployeeID = '{$currentEmpId}' AND SalaryYear = '{$attyear}' AND SalaryMonth = '{$attmonth}' AND (Status IS NULL OR Status != 'Rejected')");

                    if(!empty($deductionData)){
                        foreach ($deductionData as &$ded) {
                            $ded['DeductedFromSalaryId'] = $salId;
                        }
                        unset($ded);
                        insertOrUpdateEmployeeDeductionTransaction($hrmconn, $deductionData);
                    }

                    if(!empty($EPFdata)){
                        $EPFdata['DeductedFromSalaryId'] = $salId;
                        insertOrUpdateEmployeeEPF($hrmconn, $EPFdata);
                    }

                    if(!empty($ESICdata)){
                        $ESICdata['DeductedFromSalaryId'] = $salId;
                        insertOrUpdateEmployeeESIC($hrmconn, $ESICdata);
                    }

                    if($AdvanceDeduction > 0){
                        try {
                            insertEmployeeAdvanceSummary($hrmconn, '', $projectid, $currentEmpId, date('Y-m-d'), $AdvanceDeduction, '', '', '', $description, 'Debit', 'AdjustSalary', '', $MonthYearSalary, '', $salId);
                        } catch(Exception $ex) {}
                    } else {
                        // saved again with no advance (e.g. recalculated to 0 days): take back the advance
                        // deduction an earlier save of this salary made, so the advance balance is right
                        $delAdv = $hrmconn->prepare("DELETE FROM hrm_EmployeeAdvanceSummary WHERE projectid = ? AND EmployeeID = ? AND MonthYearSalary = ? AND PaymentType = 'AdjustSalary' AND SalaryID = ?");
                        if ($delAdv) {
                            $projectidStr = (string)$projectid;
                            $empIdStr = (string)$currentEmpId;
                            $delAdv->bind_param("sssi", $projectidStr, $empIdStr, $MonthYearSalary, $salId);
                            $delAdv->execute();
                            $delAdv->close();
                        }
                    }

                    if ($isAttReq === 'no') {
                        // Keep hrm_EmployeeCalculateAttendance synchronized with 100% full payable days & 0 LOP
                        $tblCalcAtt = getActualHrmTableName($hrmconn, 'hrm_employeecalculateattendance');
                        $checkAtt = $hrmconn->prepare("SELECT AttendanceID FROM `{$tblCalcAtt}` WHERE EmployeeID = ? AND AttendanceYear = ? AND AttendanceMonth = ?");
                        if ($checkAtt) {
                            $checkAtt->bind_param("iii", $currentEmpId, $attyear, $attmonth);
                            $checkAtt->execute();
                            $attRes = $checkAtt->get_result();
                            if ($attRes->num_rows > 0) {
                                $updAtt = $hrmconn->prepare("UPDATE `{$tblCalcAtt}` 
                                    SET TotalDaysInMonth = ?, WorkingDaysInMonth = ?, PresentDays = ?, CalculatedPresentDays = ?, TotalPayableDays = ?, AbsentDays = 0, LOP = 0, LateArrivals = 0, LateDeductionDays = 0, latedeductiondays = 0, Comments = 'Attendance Not Required - Full Salary Calculated' 
                                    WHERE EmployeeID = ? AND AttendanceYear = ? AND AttendanceMonth = ?");
                                $updAtt->bind_param("dddddiii", $daysinmonth, $daysinmonth, $daysinmonth, $daysinmonth, $daysinmonth, $currentEmpId, $attyear, $attmonth);
                                $updAtt->execute();
                                $updAtt->close();
                            } else {
                                $insAtt = $hrmconn->prepare("INSERT INTO `{$tblCalcAtt}` 
                                    (EmployeeID, CompanyID, SubCompanyID, ProjectID, AttendanceYear, AttendanceMonth, TotalDaysInMonth, WorkingDaysInMonth, WeekOffDays, HoliDays, PresentDays, AbsentDays, TotalApproveLeave, HalfDays, LateArrivals, ExtraWorkingDays, CalculatedPresentDays, LOP, TotalPayableDays, Comments, created_by) 
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, 0, 0, 0, 0, 0, ?, 0, ?, 'Attendance Not Required - Full Salary Calculated', ?)");
                                $insAtt->bind_param("isssiiddddds", $currentEmpId, $companyid, $subcompanyid, $projectid, $attyear, $attmonth, $daysinmonth, $daysinmonth, $daysinmonth, $daysinmonth, $daysinmonth, $loginname);
                                $insAtt->execute();
                                $insAtt->close();
                            }
                            $checkAtt->close();
                        }
                    }
                }

                $SalaryResultMsg[] = [
                    'status' => $SalaryResult['status'] ?? 'success',
                    'message' => $SalaryResult['message'] ?? 'Salary processed successfully.',
                    'employeeid' => $currentEmpId,
                    'employeename' => $currentEmpName
                ];

            } catch (Throwable $e) {
                $SalaryResultMsg[] = [
                    'status' => 'error',
                    'message' => 'Exception: ' . $e->getMessage(),
                    'employeeid' => $currentEmpId,
                    'employeename' => $currentEmpName
                ];
            }
        }
    }

    echo json_encode($SalaryResultMsg);
}else if($action=="CreateBookFromCalculatedSalaryData"){
    $companyid = $_POST['companyid'] ?? null;
    $subcompanyid = $_POST['subcompanyid'] ?? null;
    $projectid = $_POST['projectid'] ?? null;
    $loginname = $_POST['loginname'];
    $loginid = $_POST['loginid'];
    $subprojectid=0;
    $empSalaryData = json_decode($_POST['empSalaryData'], true);
    // print_r($empSalaryData);
    // die();
    $rrmsg=array();
    if(count($empSalaryData)>0){
        foreach ($empSalaryData as $sstkey) {
            // Salary on hold is never sent for payment
            $heldNow = getSalaryHoldMap($hrmconn, $companyid, $subcompanyid, $projectid, $sstkey['salaryyear'], $sstkey['salarymonth'], $sstkey['employeeid']);
            if (count($heldNow) > 0) {
                $rrmsg[] = array('status'=>'hold', 'message'=>'<br/>Salary of employee '.intval($sstkey['employeeid']).' is on hold, not sent for payment.');
                continue;
            }
            // Resigned before this month: no salary for this month
            $leftNow = getEmployeesLeftBeforeMonth($hrmconn, $projectid, $sstkey['salaryyear'], $sstkey['salarymonth']);
            if (isset($leftNow[intval($sstkey['employeeid'])])) {
                $rrmsg[] = array('status'=>'hold', 'message'=>'<br/>Employee '.intval($sstkey['employeeid']).' left on '.date('d/m/Y', strtotime($leftNow[intval($sstkey['employeeid'])])).', before this month, so this salary is not sent for payment.');
                continue;
            }
            $emplist = fetchEmployeeData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $sstkey['employeeid']);
            $empname="";
            $paytoid="";
            if(count($emplist)>0){
                $breakdowndata=array();
                foreach ($emplist as $eemkey) {
                    $EmployeeID = $eemkey['EmployeeID'];
                    $EmpEmail = $eemkey['Email'];
                    $EmpMobileNo = $eemkey['MobileNo'];
                    $empname = $eemkey['FirstName'].' '.$eemkey['MiddleName'].' '.$eemkey['LastName'];
                    if($eemkey['paytoid']){
                        $paytoid = $eemkey['paytoid'];
                    }else{
                        $empBank=getEmployeeBankDetails($hrmconn, $companyid, $subcompanyid, $projectid, $sstkey['employeeid']);
                        $BankName = $empBank[0]['BankName']??'';
                        $AccountNumber = $empBank[0]['AccountNumber']??'';
                        $IFSCCode = $empBank[0]['IFSCCode']??'';
                        $SWIFTCode = $empBank[0]['SWIFTCode']??'';
                        $IBAN = $empBank[0]['IBAN']??'';
                        $SortCode = $empBank[0]['SortCode']??'';
                        $paytoin = savetodbnewpayto_hrm($conn,$empname,$AccountNumber,$BankName,$IFSCCode,$IBAN,$SWIFTCode,$SortCode,$companyid,$subcompanyid,$projectid,$EmpMobileNo,$EmpEmail,$loginname);
                        $paytoid = $paytoin[0]['paytoid'];
                        if($paytoid){
                            $hrmconn->query("UPDATE hrm_EmployeesMaster SET paytoid='".$paytoid."' WHERE (tedit IS NULL OR tedit = '') AND companyid = '".$companyid."' AND subcompanyid = '".$subcompanyid."' AND projectid = '".$projectid."' and EmployeeID='".$EmployeeID."'");
                        }
                    }
                }
            }

            $lastinserted = getEmployeeCalculatedSalary($hrmconn, $companyid, $subcompanyid, $projectid,$sstkey['salaryyear'], $sstkey['salarymonth'], 'EmployeeID', $sstkey['employeeid']);
            // print_r($lastinserted);
            $NetSalary = $lastinserted[0]['NetSalary'];
            $SalaryID = $lastinserted[0]['SalaryID'];
            $TextRemark = $lastinserted[0]['Comments'];
            // provided code is 3.16
            // clientprovided_purposecode
            $ppt = getpurposenamewithcat_hrm($mconn,$companyid,$subcompanyid,$projectid,"clientprovided_purposecode","3.16");
            $purposecode = $ppt[0]['purposecode'];

            $payslipdoc="";
            $breakdowndata[]=array('beneficiaryname'=>$empname, 'beneficiaryamount'=>$NetSalary, 'purposecode'=>$purposecode??'', 'textremark'=>$TextRemark, 'document'=>$payslipdoc);
            // print_r($breakdowndata); 
            $transaction_type = "Online";
            if($NetSalary>0 && $empname){
                $sspp=reconstructBookFromSalary($mconn, $companyid, $subcompanyid, $projectid, $subprojectid, $NetSalary, $paytoid, $EmployeeID, $transaction_type, $breakdowndata, $loginname);
                if($sspp['status']=="success"){
                    $hrmconn->query("UPDATE hrm_EmployeeCalculatedSalary SET requestno='".$sspp['referenceno']."' where CompanyID='".$companyid."' and SubCompanyID='".$subcompanyid."' and ProjectID='".$projectid."' and EmployeeID='".$EmployeeID."' and SalaryYear='".$sstkey['salaryyear']."' and SalaryMonth='".$sstkey['salarymonth']."'");
                    $rrmsg[]=array('status'=>'success', 'message'=>'<br/>Salary book has been created for transfer the salary to the employee '.$empname);
                }else{
                    $rrmsg[]=array('status'=>'error', 'message'=>'<br/>Salary book was not created for the salary transfer of employee '.$empname);
                }
            }else{
                $rrmsg[]=array('status'=>'error', 'message'=>'<br/>Some details are missing or incorrect for creating a book entry to transfer the employee’s salary. '.$empname);
            }
        }
    }else{
        $rrmsg[]=array('status'=>'error', 'message'=>'Data not available');
    }
    echo json_encode($rrmsg);
}else if($action=="EmployeeSalarySlipCreat"){
    // any unexpected server error comes back as a readable message instead of a blank 500
    set_exception_handler(function ($ex) {
        while (ob_get_level()) ob_end_clean();
        http_response_code(200);
        header('Content-Type: application/json');
        echo json_encode(['status' => 'Error', 'message' => 'Payslip error: ' . $ex->getMessage(), 'filepath' => '']);
        exit;
    });
    $SalaryId = $_POST['SalaryId'];
    $ESQ = "SELECT * FROM hrm_EmployeeCalculatedSalary WHERE SalaryID = ?";
    $esstm = $hrmconn->prepare($ESQ);
    $payableDays=0;
    $companyname ="";
    $projectname ="";
    $rtmsg=array();
    if ($esstm) {
        $esstm->bind_param('i', $SalaryId);
        if ($esstm->execute()) {
            $result = $esstm->get_result();
            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                // Attendance details
                $att=fetchEmployeeCalculatedAttendance($hrmconn, $row['CompanyID'], $row['SubCompanyID'], $row['ProjectID'], $row['SalaryYear'], $row['SalaryMonth'], "EmployeeID", $row['EmployeeID']);
                $payableDays = (isset($att[0]['TotalPayableDays'])) ? str_replace(".00", "", $att[0]['TotalPayableDays']) : 0;
                // company details
                $cmpCompanyId = $row['CompanyID'] ?? '';
                // tbl_project_master is not in hrmplus - use $conn like the other salary reports.
                // A failed lookup only leaves the name blank; it must never stop the payslip.
                $cmpprj = [];
                try {
                    $cmpprj = getprojectdetailwithcmpsubcmp($conn, $row['CompanyID'], $row['SubCompanyID'], "withauthrizedprojects", $row['ProjectID']);
                } catch (Throwable $e) {
                    $cmpprj = [];
                }
                $companyname = $cmpprj[0]['companyname'] ?? '';
                $projectname = $cmpprj[0]['projectname'] ?? '';

                // employeeInformation
                $eDkey = fetchEmployeeData($hrmconn, $row['CompanyID'], $row['SubCompanyID'], $row['ProjectID'], 'EmployeeID', $row['EmployeeID']);
                if(empty($eDkey)){
                    $altStm = $hrmconn->prepare("SELECT em.*, CONCAT_WS(' ', IFNULL(em.TitleName, ''), IFNULL(em.FirstName, ''), IFNULL(em.MiddleName, ''), IFNULL(em.LastName, '')) AS FullName FROM hrm_EmployeesMaster em WHERE em.EmployeeID = ?");
                    if ($altStm) {
                        $altStm->bind_param("s", $row['EmployeeID']);
                        $altStm->execute();
                        $altRes = $altStm->get_result();
                        if ($altRow = $altRes->fetch_assoc()) {
                            $eDkey = [$altRow];
                        }
                        $altStm->close();
                    }
                }
                $EmployeeName="";
                $GenderName="";
                $DateOfJoining="";
                $EmploymentTypeid="";
                $DesignationID="";
                $DepartmentID="";
                $Email="";
                if(count($eDkey)>0){
                    $EmployeeName=$eDkey[0]['TitleName'].' '.$eDkey[0]['FirstName'].' '.$eDkey[0]['MiddleName'].' '.$eDkey[0]['LastName'];
                    $GenderName=$eDkey[0]['Gender'] ?? '';
                    $DateOfJoining="N/A";
                    if(!empty($eDkey[0]['DateOfJoining'])){
                        $DateOfJoining=date('d-M-Y', strtotime($eDkey[0]['DateOfJoining']));
                    }
                    $EmploymentTypeid=$eDkey[0]['EmploymentTypeid'] ?? '';
                    $Email=$eDkey[0]['Email'] ?? '';
                    
                    $DesignationID=$eDkey[0]['DesignationID'] ?? '';
                    $DesignationName="N/A";
                    if(!empty($eDkey[0]['DesignationID'])){
                        $DsN=fetchDesignationsMaster($hrmconn, $cmpCompanyId, 'DesignationID', $eDkey[0]['DesignationID']);
                        $DesignationName = $DsN[0]['DesignationName'] ?? 'N/A'; 
                    }
                    $DepartmentID=$eDkey[0]['DepartmentID'] ?? '';
                    $DepartmentName="N/A";
                    if(!empty($eDkey[0]['DepartmentID'])){
                        $DpI=fetchDepartmentMaster($hrmconn, $cmpCompanyId, 'DepartmentID', $eDkey[0]['DepartmentID']);
                        $DepartmentName=$DpI[0]['DepartmentName'] ?? 'N/A';
                    }

                    $EmpDdct = getEmployeeSalaryDeductions($hrmconn, $row['CompanyID'], $row['SubCompanyID'], $row['ProjectID'], $row['EmployeeID'], $row['SalaryYear'], $row['SalaryMonth']);
                    $EPF=0;
                    $ESIC=0;
                    $INCOMTAX=0;
                    $OtherDeduction=0;
                    if(count($EmpDdct)>0){
                        foreach ($EmpDdct as $ddRow) {
                            if($ddRow['DeductionId']==1){
                                $EPF = $ddRow['DeductionAmount'];
                            }else if($ddRow['DeductionId']==3){
                                $ESIC = $ddRow['DeductionAmount'];
                            }else if($ddRow['DeductionId']==4){
                                $INCOMTAX = $ddRow['DeductionAmount'];
                            }else{
                                $OtherDeduction += $ddRow['DeductionAmount'];
                            }
                        }
                    }

                    $EmployeeData = array('CompanyID'=>$row['CompanyID'], 'ProjectID'=>$row['ProjectID'], 'EmployeeID'=>$row['EmployeeID'], 'EmployeeName'=>$EmployeeName,'GenderName'=>$GenderName,'DateOfJoining'=>$DateOfJoining,'DesignationName'=>$DesignationName,'DepartmentName'=>$DepartmentName,'SalaryYear'=>$row['SalaryYear'], 'SalaryMonth'=>$row['SalaryMonth'], 'GrossSalary'=>$row['GrossSalary'], 'BasicSalary'=>$row['BasicSalary'], 'HRA'=>$row['HRA'], 'Conveyance'=>$row['Conveyance'], 'Allowances'=>$row['Allowances'], 'OvertimePay'=>$row['OvertimePay'], 'ArrearAmount'=>$row['ArrearAmount'], 'EPF'=>$EPF, 'ESIC'=>$ESIC, 'INCOMTAX'=>$INCOMTAX, 'OtherDeduction'=>$OtherDeduction, 'NetSalary'=>$row['NetSalary'], 'WorkedDays'=>$payableDays);
                    $outputFolder = "../TempPaySlip";
                    if (!is_dir($outputFolder)) {
                        mkdir($outputFolder, 0777, true);
                    }
                    $headerImage="";
                    $footerImage="";
                    $outputFilePath = $outputFolder."/".$row['ProjectID'].'_'.$row['EmployeeID'].'_'.$row['SalaryYear']."_".$row['SalaryMonth'].".pdf";
                    try {
                        createEmployeePaySlipWithHeaderFooter($outputFilePath,$companyname,$projectname,$EmployeeData);
                        $rtmsg = array('status'=>'Success', 'message'=>'Payslip generated', 'filepath'=>str_replace("../", "", $outputFilePath));
                    } catch (Exception $e) {
                        $rtmsg = array('status'=>'Error', 'message'=>'Failed to generate payslip PDF: ' . $e->getMessage(), 'filepath'=>'');
                    }
                } else {
                    $rtmsg = array('status'=>'Error', 'message'=>'Employee record not found for Employee ID: ' . $row['EmployeeID'], 'filepath'=>'');
                }
            } else {
                $rtmsg = array('status'=>'Error', 'message'=>'No salary record found for Salary ID: ' . $SalaryId, 'filepath'=>'');
            }
        } else {
            $rtmsg = array('status'=>'Error', 'message'=>"Query execution failed: " . $esstm->error, 'filepath'=>'');
        }
        $esstm->close(); // Close statement
    } else {
        $rtmsg = array('status'=>'Error', 'message'=>"Statement preparation failed: " . $hrmconn->error, 'filepath'=>'');
    }
    echo json_encode($rtmsg);
}else if($action=="RemoveFileFromPath"){
    if(isset($_POST['filePath'])) {
        $filePath = "../".$_POST['filePath'];
        if ($filePath && file_exists($filePath)) {
            if (unlink($filePath)) {
                echo json_encode(["status" => "success", "message" => "File deleted successfully."]);
            } else {
                echo json_encode(["status" => "error", "message" => "Failed to delete file."]);
            }
        } else {
            echo json_encode(["status" => "error", "message" => "File not found. =" .$filePath]);
        }
    } else {
        echo json_encode(["status" => "error", "message" => "No file path provided."]);
    }
}else if($action=="GetEPFreporthtml"){
    $CompanyID = $_POST['companyid'];
    $SubCompanyID = $_POST['subcompanyid'];
    $ProjectID = $_POST['projectid'];
    $SalaryYear = $_POST['salaryyear'];
    $SalaryMonth = $_POST['salarymonth'];
    $html = getEPFReportHTML($conn, $hrmconn, $CompanyID, $SubCompanyID, $ProjectID, $SalaryYear, $SalaryMonth);
    echo $html; // or return $html in API response
}else if($action=="GetSalaryreporthtml"){
    $CompanyID = $_POST['companyid'];
    $SubCompanyID = $_POST['subcompanyid'];
    $ProjectID = $_POST['projectid'];
    $SalaryYear = $_POST['salaryyear'];
    $SalaryMonth = $_POST['salarymonth'];
    $html = getSalaryReportHTML($conn, $hrmconn, $CompanyID, $SubCompanyID, $ProjectID, $SalaryYear, $SalaryMonth);
    echo $html; // or return $html in API response
}else if($action=="GetEPFChallanText"){
    $CompanyID = $_POST['companyid'];
    $SubCompanyID = $_POST['subcompanyid'];
    $ProjectID = $_POST['projectid'];
    $SalaryYear = $_POST['salaryyear'];
    $SalaryMonth = $_POST['salarymonth'];

    $EPFTRAN = getEPFTransactions($hrmconn, $CompanyID, $SubCompanyID, $ProjectID, $SalaryYear, $SalaryMonth);
    $lines = [];
    if (count($EPFTRAN) > 0) {
        foreach ($EPFTRAN as $epdkey) {
            $empId = $epdkey['EmployeeId'];
            $pf_uanno = getEmployeeDeductionRegId($hrmconn, $CompanyID, $ProjectID, $empId, 1);
            $EmpData = fetchEmployeeData($hrmconn, $CompanyID, $SubCompanyID, $ProjectID, 'EmployeeID', $empId);
            $empName = !empty($EmpData) ? $EmpData[0]['FullName'] : '';

            $sldata = getEmployeeCalculatedSalary($hrmconn, $CompanyID, $SubCompanyID, $ProjectID, $SalaryYear, $SalaryMonth, 'employeeid', $empId);
            $payable_gross = $sldata[0]['GrossSalary'] ?? 0;
            $EPF_Wages = $epdkey['EmployeePF'] ?? 0;
            $EPS_Wages = $epdkey['EPS'] ?? 0;
            $EDLI_Wages = $epdkey['EDLI'] ?? 0;
            $EE_Share_Remitted = round($epdkey['EmployeePF'] ?? 0);
            $EPS_Contribution = round($epdkey['EPS'] ?? 0);
            $ER_Share_Remitted = round($epdkey['EmployerPF'] ?? 0);
            $NCP_Days = getNCPDays($hrmconn, $CompanyID, $SubCompanyID, $ProjectID, $empId, $SalaryYear, $SalaryMonth);
            $Refunds = 0;

            $lines[] = $pf_uanno . "#~#" . strtoupper($empName) . "#~#" . $payable_gross . "#~#" . $EPF_Wages . "#~#" . $EPS_Wages . "#~#" . $EDLI_Wages . "#~#" . $EE_Share_Remitted . "#~#" . $EPS_Contribution . "#~#" . $ER_Share_Remitted . "#~#" . $NCP_Days . "#~#" . $Refunds;
        }
    }

    echo json_encode([
        'filename' => "{$ProjectID}_{$SalaryYear}_{$SalaryMonth}_EPF_Challan.txt",
        'content' => implode("\r\n", $lines)
    ]);
    exit;
}else if($action == "AddUpdateAdvnceApprovalDetails"){
    try {
        // Start transaction (use hrmconn for hrm_EmployeeAdvance, main conn for request)
        $hrmconn->begin_transaction();
        $conn->begin_transaction();

        // Fetch POST data safely
        $CompanyID    = $_POST['companyid'] ?? null;
        $SubCompanyID = $_POST['subcompanyid'] ?? null;
        $ProjectID    = $_POST['projectid'] ?? null;
        $LoginId      = $_POST['loginid'] ?? null;
        $loginname    = $_POST['loginname'] ?? '';

        // Fetched Employee details
        $EmpD = fetchEmployeeData(
            $hrmconn,
            $CompanyID,
            $SubCompanyID,
            $ProjectID,
            "EmployeeID",
            $_POST['EmployeeID'] ?? null
        );
        $paytoid = $EmpD[0]['paytoid'] ?? null;

        // Get purpose code
        $ssqp = $conn->query("SELECT purposecode 
                              FROM purpose_code_master 
                              WHERE projectid='" . $conn->real_escape_string($ProjectID) . "' 
                              AND TRIM(provided_code) in ('42.00','42.01')");
        $purposecode = "";
        if ($ssqp && $ssqp->num_rows > 0) {
            $prow = $ssqp->fetch_assoc();
            $purposecode = $prow['purposecode'];
        }

        // Prepare advance data
        $advanceData = [
            "ProjectID"        => $ProjectID,
            "AdvanceID"        => $_POST['AdvanceID'] ?? null,
            "EmployeeID"       => $_POST['EmployeeID'] ?? null,
            "AdvanceDate"      => !empty($_POST['AdvanceDate']) ? $_POST['AdvanceDate'] : date('Y-m-d'),
            "AdvanceAmount"    => floatval($_POST['AdvanceAmount'] ?? 0),
            "DeductionPerMonth"=> floatval($_POST['DeductionPerMonth'] ?? 0),        
            "Purpose"          => $purposecode ?? '',
            "ApprovedBy"       => $LoginId,
            "Remarks"          => $_POST['AdvanceRemark'] ?? '',
            "Status"           => $_POST['Status'] ?? 'Pending'
        ];

        if ($purposecode) {
            // Save or update advance
            $result = saveEmployeeAdvance($hrmconn, $advanceData);

            if (!empty($result['status']) && strtolower($result['status']) === "success" && !empty($paytoid)) {

                $modeoftransfer = "Online";

                $reqadv = CreateRequestforEmployeeAdvance(
                    $conn,
                    $hrmconn,
                    $CompanyID,
                    $SubCompanyID,
                    $ProjectID,
                    "",
                    $paytoid,
                    $modeoftransfer,
                    $advanceData['AdvanceAmount'],
                    $advanceData['Remarks'],
                    $purposecode ?? '',
                    $loginname,
                    "",
                    "Pre-Payment",
                    $advanceData['AdvanceDate']
                );

                // ✅ If request fails -> rollback both
                if (empty($reqadv['status']) || strtolower($reqadv['status']) !== 'success') {
                    $hrmconn->rollback();
                    $conn->rollback();
                    echo json_encode([
                        "status" => "Error",
                        "message" => "Advance saved but request creation failed. Rolled back."
                    ]);
                    exit;
                }else{
                    if (!empty($reqadv['requestno']) && !empty($result['advanceid'])) {
                        $hrmconn->query("UPDATE hrm_EmployeeAdvance SET request_no='" . $hrmconn->real_escape_string($reqadv['requestno']) . "' WHERE AdvanceID='" . $hrmconn->real_escape_string($result['advanceid']) . "'");
                    }
                }

                // ✅ Both succeeded -> commit
                $hrmconn->commit();
                $conn->commit();

                echo json_encode($reqadv);
                exit;
            } else {
                // Advance insert/update failed
                $hrmconn->rollback();
                $conn->rollback();

                echo json_encode($result);
                exit;
            }
        } else {
            echo json_encode([
                "status" => "Error",
                "message" => "Advance Against Purpose not defined."
            ]);
            exit;
        }

    } catch (Exception $e) {
        // Rollback on fatal error
        if ($hrmconn && $hrmconn->errno) $hrmconn->rollback();
        if ($conn && $conn->errno) $conn->rollback();

        echo json_encode([
            "status" => "Error",
            "message" => "Transaction failed: " . $e->getMessage()
        ]);
        exit;
    }
} else if ($action == "getEmployeeDailyAttendanceDetail") {
    $companyid = $_POST['companyid'] ?? null;
    $subcompanyid = $_POST['subcompanyid'] ?? null;
    $projectid = $_POST['projectid'] ?? null;
    $employeeid = $_POST['employeeid'] ?? null;
    $yearmonth = $_POST['yearmonth'] ?? null;

    if (!$companyid || !$projectid || !$employeeid || !$yearmonth) {
        echo json_encode(["status" => "error", "message" => "Missing parameters"]);
        exit;
    }

    $ymParts = explode("-", $yearmonth);
    $year = $ymParts[0];
    $month = $ymParts[1];
    $firstDay = $year . "-" . str_pad($month, 2, "0", STR_PAD_LEFT) . "-01";
    $lastDay = date("Y-m-t", strtotime($firstDay));
    $TotalDaysInMonth = intval(date("t", strtotime($firstDay)));

    // Employee name, shift In time, joining / resignation date
    $empStmt = $hrmconn->prepare("SELECT EmployeeID, FirstName, LastName, InTime, DateOfJoining, DateOfResignation FROM hrm_EmployeesMaster WHERE EmployeeID=?");
    $empStmt->bind_param("i", $employeeid);
    $empStmt->execute();
    $empRow = $empStmt->get_result()->fetch_assoc();
    $empStmt->close();
    if (!$empRow) {
        echo json_encode(["status" => "error", "message" => "Employee not found"]);
        exit;
    }
    $empName = trim(($empRow['FirstName'] ?? '') . " " . ($empRow['LastName'] ?? ''));

    // Same day-by-day rule as the Salary Calculation table:
    // sandwich rule, and days before joining / after resignation are not counted
    $monthAtt = buildEmployeeMonthAttendance($hrmconn, $companyid, $subcompanyid, $projectid, $empRow, $firstDay, $lastDay);
    $scheduledInTime = $monthAtt['scheduled_in'];
    $cnt = $monthAtt['counts'];
    $summary = [
        "present" => $cnt['present'],
        "half" => $cnt['half'],
        "absent" => $cnt['absent'],
        "leave" => $cnt['leave'],
        "weekoff" => $cnt['weekoff'],
        "holiday" => $cnt['holiday'],
        "sandwich" => $cnt['sandwich']
    ];

    $statusMap = [
        "present" => ["Present", "success"],
        "half" => ["Half Day", "info"],
        "absent" => ["Absent", "danger"],
        "leave" => ["Leave", "warning"],
        "holiday" => ["Holiday", "primary"],
        "weekoff" => ["Week Off", "secondary"],
        "notjoined" => ["Not Joined", "light"],
        "left" => ["Left", "light"]
    ];

    $dailyData = [];
    foreach ($monthAtt['days'] as $date => $day) {
        $d = strtotime($date);
        $dayName = date("D", $d);
        $status = $statusMap[$day['code']][0];
        $statusClass = $statusMap[$day['code']][1];
        if ($day['sandwich']) {
            $status = "Absent (Sandwich)";
            $statusClass = "danger";
        } else if (!empty($day['no_attendance'])) {
            $status = "Absent (No attendance in month)";
            $statusClass = "danger";
        }
        // Admin changed the status of this day
        $isChanged = ($day['forced'] ?? '') !== '';
        $changedFrom = $isChanged ? ($day['changed_from'] ?? '') : '';
        if ($isChanged) {
            $status .= ($changedFrom !== '' && $changedFrom !== $day['code'] && isset($statusMap[$changedFrom]))
                ? " (was " . $statusMap[$changedFrom][0] . ")"
                : " (set by admin)";
        }
        // Status that is counted for salary (sandwich / no-attendance days count as absent)
        $effectiveCode = ($day['sandwich'] || !empty($day['no_attendance'])) ? "absent" : $day['code'];
        $inService = ($day['code'] !== "notjoined" && $day['code'] !== "left");

        $isLate = false;
        $lateByStr = '';
        if ($day['late_in'] !== '') {
            $isLate = true;
            $diffSec = strtotime($day['late_in']) - strtotime($scheduledInTime);
            $mins = floor($diffSec / 60);
            if ($mins >= 60) {
                $lateByStr = floor($mins / 60) . "h " . ($mins % 60) . "m late";
            } else {
                $lateByStr = $mins . " mins late";
            }
        }

        $dailyData[] = [
            "date" => date("d-M-Y", $d),
            "date_ymd" => $date,
            "date_formatted" => date("d-M-Y", $d),
            "day" => $dayName,
            "day_name" => $dayName,
            "code" => $day['code'],
            "status" => $status,
            "statusclass" => $statusClass,
            "changed_from" => $changedFrom,
            "is_changed" => $isChanged,
            "effective_code" => $effectiveCode,
            "can_change_status" => $inService,
            "intime" => $day['in'],
            "in_time" => $day['in'],
            "outtime" => $day['out'],
            "scheduled_in" => date('h:i A', strtotime($scheduledInTime)),
            "is_late" => $isLate,
            "late_by" => $lateByStr
        ];
    }

    $win = $monthAtt['window'];
    $service = [
        "total_days" => $win['total_days'],
        "service_days" => $win['service_days'],
        "not_joined_days" => $win['not_joined_days'],
        "left_days" => $win['left_days'],
        "from" => date("d-M-Y", strtotime($win['from'])),
        "to" => date("d-M-Y", strtotime($win['to'])),
        "doj" => $win['doj'] !== '' ? date("d-M-Y", strtotime($win['doj'])) : '',
        "dor" => $win['dor'] !== '' ? date("d-M-Y", strtotime($win['dor'])) : '',
        "early_punch" => $win['early_punch'],
        "late_punch" => $win['late_punch'],
        "no_attendance" => $monthAtt['no_attendance']
    ];

    echo json_encode([
        "status" => "success",
        "employeename" => $empName,
        "employeeid" => $employeeid,
        "monthyear" => date("F Y", strtotime($firstDay)),
        "summary" => $summary,
        "daily" => $dailyData,
        "service" => $service,
        "payment_requestno" => isSalaryPaymentRequested($hrmconn, $companyid, $subcompanyid, $projectid, $employeeid, $year, $month)
    ]);
    exit;
} else if ($action == "recalculateSalaryMonth") {
    // Admin: salary of the month is already saved and must be calculated again.
    // mode=check -> numbers for the confirm popup.
    // mode=run   -> saved attendance of every employee whose salary is NOT yet sent for payment is refreshed
    //               from the attendance logs (late deduction applied / waived choice is kept).
    //               The page then shows the salary again; admin checks it and clicks Save Salary.
    // Employees whose salary is already sent for payment (requestno) are never changed.
    $adm = payrollAdminFromSession($authconn);
    if (!$adm['ok']) {
        echo json_encode(["status" => "error", "message" => $adm['message']]);
        exit;
    }

    $companyid = intval($_POST['companyid'] ?? 0);
    $subcompanyid = intval($_POST['subcompanyid'] ?? 0);
    $projectid = intval($_POST['projectid'] ?? 0);
    $mode = trim($_POST['mode'] ?? 'check');
    $ymParts = explode("-", trim($_POST['yearmonth'] ?? ''));
    $yInt = intval($ymParts[0] ?? 0);
    $mInt = intval($ymParts[1] ?? 0);
    if (!$companyid || !$projectid || $yInt < 2000 || $mInt < 1 || $mInt > 12) {
        echo json_encode(["status" => "error", "message" => "Please choose the salary month again."]);
        exit;
    }
    $monthName = date('M Y', mktime(0, 0, 0, $mInt, 1, $yInt));
    $yStr = (string)$yInt;
    $mStr = str_pad($mInt, 2, "0", STR_PAD_LEFT);
    $cStr = (string)$companyid;
    $scStr = (string)$subcompanyid;
    $pStr = (string)$projectid;

    // saved salary of the month, and which of it is already sent for payment
    $savedCount = 0;
    $locked = [];   // EmployeeID => request no
    $st = $hrmconn->prepare("SELECT EmployeeID, requestno FROM hrm_EmployeeCalculatedSalary
                             WHERE CompanyID=? AND SubCompanyID=? AND ProjectID=? AND SalaryYear=? AND SalaryMonth=?");
    $st->bind_param("sssii", $cStr, $scStr, $pStr, $yInt, $mInt);
    $st->execute();
    $rs = $st->get_result();
    while ($r = $rs->fetch_assoc()) {
        $savedCount++;
        if (trim((string)$r['requestno']) !== '') {
            $locked[intval($r['EmployeeID'])] = $r['requestno'];
        }
    }
    $st->close();

    if ($savedCount === 0) {
        echo json_encode(["status" => "error", "message" => "Salary of " . $monthName . " is not saved yet. Use Save Attendance, View Salary and Save Salary."]);
        exit;
    }

    // resigned before this month but attendance / salary of this month saved (saved before the
    // resignation was entered) and not sent for payment: recalculation removes it
    $leftMap = getEmployeesLeftBeforeMonth($hrmconn, $projectid, $yInt, $mInt);
    $leftSaved = [];   // EmployeeID => "9 - Name (left 31/10/2026)"
    if (count($leftMap) > 0) {
        $ids = implode(",", array_map('intval', array_keys($leftMap)));
        $lq = $hrmconn->query("SELECT e.EmployeeID, TRIM(CONCAT(IFNULL(e.FirstName,''), ' ', IFNULL(e.LastName,''))) AS nm
                               FROM hrm_EmployeesMaster e
                               WHERE e.projectid=" . $projectid . " AND e.EmployeeID IN ($ids)
                                 AND (EXISTS (SELECT 1 FROM hrm_EmployeeCalculateAttendance a WHERE a.EmployeeID=e.EmployeeID AND a.ProjectID='" . $pStr . "' AND a.AttendanceYear=" . $yInt . " AND a.AttendanceMonth=" . $mInt . ")
                                   OR EXISTS (SELECT 1 FROM hrm_EmployeeCalculatedSalary s WHERE s.EmployeeID=e.EmployeeID AND s.ProjectID='" . $pStr . "' AND s.SalaryYear=" . $yInt . " AND s.SalaryMonth=" . $mInt . "))");
        while ($lq && ($l = $lq->fetch_assoc())) {
            $lid = intval($l['EmployeeID']);
            if (!isset($locked[$lid])) {
                $leftSaved[$lid] = $lid . " - " . $l['nm'] . " (left " . date('d/m/Y', strtotime($leftMap[$lid])) . ")";
            }
        }
    }

    if ($mode === "check") {
        $lockedList = [];
        if (count($locked) > 0) {
            $ids = implode(",", array_map('intval', array_keys($locked)));
            $nm = $hrmconn->query("SELECT EmployeeID, TRIM(CONCAT(IFNULL(FirstName,''), ' ', IFNULL(LastName,''))) AS nm FROM hrm_EmployeesMaster WHERE EmployeeID IN ($ids) AND projectid=" . $projectid);
            $names = [];
            while ($nm && ($n = $nm->fetch_assoc())) {
                $names[intval($n['EmployeeID'])] = $n['nm'];
            }
            foreach ($locked as $eid => $req) {
                $lockedList[] = $eid . " - " . ($names[$eid] ?? '') . " (Request No. " . $req . ")";
            }
        }
        echo json_encode([
            "status" => "success",
            "month" => $monthName,
            "saved" => $savedCount,
            "locked" => count($locked),
            "open" => $savedCount - count($locked),
            "locked_list" => $lockedList,
            "left_list" => array_values($leftSaved)
        ]);
        exit;
    }

    if ($mode !== "run") {
        echo json_encode(["status" => "error", "message" => "Unknown request."]);
        exit;
    }

    // employees with saved attendance this month
    $attEmp = [];
    $st = $hrmconn->prepare("SELECT DISTINCT EmployeeID FROM hrm_EmployeeCalculateAttendance
                             WHERE CompanyID=? AND SubCompanyID=? AND ProjectID=?
                               AND (AttendanceYear=? OR AttendanceYear=?) AND (AttendanceMonth=? OR AttendanceMonth=?)");
    $st->bind_param("iiissss", $companyid, $subcompanyid, $projectid, $yStr, $yInt, $mStr, $mInt);
    $st->execute();
    $rs = $st->get_result();
    while ($r = $rs->fetch_assoc()) {
        $attEmp[] = intval($r['EmployeeID']);
    }
    $st->close();

    // whole month calculated once from the logs, then each employee's saved attendance is refreshed
    $freshAll = json_decode(calculateMonthlyAttendance_forSalary($hrmconn, $companyid, $subcompanyid, $projectid, $yInt, $mStr, true), true);
    $updated = 0;
    $skippedLocked = 0;
    $failed = [];

    // left before this month: remove that saved attendance / salary instead of refreshing it
    $removedLeft = [];
    foreach ($leftSaved as $lid => $label) {
        $rm = removeUnpaidSalaryAfterLeaving($hrmconn, $projectid, $lid, $leftMap[$lid], $yInt, $mInt);
        if (count($rm["removed"]) > 0) {
            $removedLeft[] = $label;
        } else {
            $failed[] = $lid;
        }
    }

    foreach ($attEmp as $eid) {
        if (isset($locked[$eid])) {
            $skippedLocked++;
            continue;
        }
        if (isset($leftSaved[$eid])) {
            continue;
        }
        $r = refreshSavedAttendanceForEmployee($hrmconn, $companyid, $subcompanyid, $projectid, $eid, $yInt, $mInt, $freshAll);
        if ($r === "updated") {
            $updated++;
        } else if ($r === "failed") {
            $failed[] = $eid;
        }
    }

    echo json_encode([
        "status" => "success",
        "month" => $monthName,
        "updated" => $updated,
        "skipped_locked" => $skippedLocked,
        "failed" => $failed,
        "removed_left" => $removedLeft,
        "message" => "Attendance taken again from the logs for " . $updated . " employee(s)."
    ]);
    exit;
} else if ($action == "updateDailyAttendanceTime") {
    // Admin changes In / Out time of one day from the Salary Calculation popup.
    // Both times empty = remove the punch (day becomes Absent).
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $sessLoginId = $_SESSION['loginid'] ?? '';
    if (empty($_SESSION['sessionid']) || $_SESSION['sessionid'] !== session_id() || $sessLoginId === '') {
        echo json_encode(["status" => "error", "message" => "Please login again."]);
        exit;
    }

    // Take the role from the login table, not from the browser
    $loginroleid = 99;
    $loginname = $sessLoginId;
    $lgStmt = $authconn->prepare("SELECT loginroleid, loginname FROM login_user_master WHERE loginid=? AND (tedit IS NULL OR tedit='') LIMIT 1");
    if ($lgStmt) {
        $lgStmt->bind_param("s", $sessLoginId);
        $lgStmt->execute();
        $lgRow = $lgStmt->get_result()->fetch_assoc();
        $lgStmt->close();
        if ($lgRow) {
            $loginroleid = intval($lgRow['loginroleid']);
            $loginname = $lgRow['loginname'] ?: $sessLoginId;
        }
    }
    if ($loginroleid > 2) {
        echo json_encode(["status" => "error", "message" => "Only admin can change attendance time here."]);
        exit;
    }

    $companyid = intval($_POST['companyid'] ?? 0);
    $subcompanyid = intval($_POST['subcompanyid'] ?? 0);
    $projectid = intval($_POST['projectid'] ?? 0);
    $employeeid = intval($_POST['employeeid'] ?? 0);
    $attdate = trim($_POST['attdate'] ?? '');
    $intime = trim($_POST['intime'] ?? '');
    $outtime = trim($_POST['outtime'] ?? '');

    $dt = DateTime::createFromFormat('Y-m-d', $attdate);
    if (!$companyid || !$projectid || !$employeeid || !$dt || $dt->format('Y-m-d') !== $attdate) {
        echo json_encode(["status" => "error", "message" => "Missing details."]);
        exit;
    }
    $removePunch = ($intime === '' && $outtime === '');
    if (!$removePunch) {
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $intime) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $outtime)) {
            echo json_encode(["status" => "error", "message" => "Enter both In Time and Out Time."]);
            exit;
        }
        if ($outtime <= $intime) {
            echo json_encode(["status" => "error", "message" => "Out Time must be after In Time."]);
            exit;
        }
    }

    $year = $dt->format('Y');
    $month = $dt->format('m');

    // Employee must belong to this project
    $empChk = $hrmconn->prepare("SELECT EmployeeID, DateOfJoining, DateOfResignation FROM hrm_EmployeesMaster WHERE EmployeeID=? AND companyid=? AND projectid=? LIMIT 1");
    $empChk->bind_param("iii", $employeeid, $companyid, $projectid);
    $empChk->execute();
    $empOk = $empChk->get_result()->fetch_assoc();
    $empChk->close();
    if (!$empOk) {
        echo json_encode(["status" => "error", "message" => "Employee not found in this project."]);
        exit;
    }

    // Days before joining / after resignation are not counted, so no time change there
    $mFirst = $dt->format('Y-m-01');
    $mLast = $dt->format('Y-m-t');
    $svcWin = getEmployeeServiceWindow($empOk['DateOfJoining'], $empOk['DateOfResignation'], $mFirst, $mLast,
        getEmployeeCountedPunchDates($hrmconn, $employeeid, $projectid, $mFirst, $mLast));
    $outsideSvc = payrollDayOutsideService($attdate, $svcWin);
    if ($outsideSvc === "notjoined") {
        echo json_encode(["status" => "error", "message" => "Employee joined on " . date('d-M-Y', strtotime($svcWin['doj'])) . ". Days before joining are not counted. Correct the joining date in Employee master if it is wrong."]);
        exit;
    }
    if ($outsideSvc === "left") {
        echo json_encode(["status" => "error", "message" => "Employee left on " . date('d-M-Y', strtotime($svcWin['dor'])) . ". Days after leaving are not counted."]);
        exit;
    }

    $payReqNo = isSalaryPaymentRequested($hrmconn, $companyid, $subcompanyid, $projectid, $employeeid, $year, $month);
    if ($payReqNo !== "") {
        echo json_encode(["status" => "error", "message" => "Salary payment request (" . $payReqNo . ") is already made for this month. Time cannot be changed."]);
        exit;
    }

    // Current punches of that day
    $rows = [];
    $rStmt = $hrmconn->prepare("SELECT AttendanceID, TIME_FORMAT(CheckInTime, '%H:%i') AS in_t, TIME_FORMAT(CheckOutTime, '%H:%i') AS out_t
                                FROM hrm_EmployeeAttendance
                                WHERE (tedit IS NULL OR tedit='') AND EmployeeID=? AND ProjectID=? AND AttendanceDate=?
                                ORDER BY AttendanceID");
    $rStmt->bind_param("iis", $employeeid, $projectid, $attdate);
    $rStmt->execute();
    $rRes = $rStmt->get_result();
    while ($r = $rRes->fetch_assoc()) {
        $rows[] = $r;
    }
    $rStmt->close();

    if ($removePunch && count($rows) === 0) {
        echo json_encode(["status" => "error", "message" => "There is no punch on this day."]);
        exit;
    }

    $now = date('Y-m-d H:i:s');
    $nowShow = date('d-m-Y H:i');
    $oldTimes = [];
    foreach ($rows as $r) {
        $oldTimes[] = ($r['in_t'] ?: '-') . " to " . ($r['out_t'] ?: '-');
    }
    $oldText = count($oldTimes) ? implode(", ", $oldTimes) : "no punch";
    $removeNote = "Removed by " . $loginname . " on " . $now . " (Salary Calculation)";

    $hrmconn->begin_transaction();
    try {
        $runStmt = function ($stmt) use ($hrmconn) {
            if (!$stmt || !$stmt->execute()) {
                throw new Exception($stmt ? $stmt->error : $hrmconn->error);
            }
        };
        $delStmt = $hrmconn->prepare("UPDATE hrm_EmployeeAttendance SET Status='Removed', ApprovalStatus=NULL, tedit=?,
                                      ApprovalRemarks=CONCAT_WS(' | ', NULLIF(ApprovalRemarks,''), ?)
                                      WHERE AttendanceID=? AND EmployeeID=? AND ProjectID=?");

        if ($removePunch) {
            $note = "Punch removed by " . $loginname . " on " . $nowShow . " (Salary Calculation). Old time: " . $oldText;
            foreach ($rows as $r) {
                $aid = intval($r['AttendanceID']);
                $delStmt->bind_param("ssiii", $removeNote, $note, $aid, $employeeid, $projectid);
                $runStmt($delStmt);
            }
            $msg = "Punch removed. Day is now Absent.";
        } else {
            $checkIn = $attdate . " " . $intime . ":00";
            $checkOut = $attdate . " " . $outtime . ":00";
            $diff = (new DateTime($checkIn))->diff(new DateTime($checkOut));
            $workingHours = $diff->format('%H:%I');
            $note = "Time changed by " . $loginname . " on " . $nowShow . " (Salary Calculation). Old time: " . $oldText . ". New time: " . $intime . " to " . $outtime;

            if (count($rows) > 0) {
                // Keep the first punch row (photo / location stay), change its time
                $keepId = intval($rows[0]['AttendanceID']);
                $upStmt = $hrmconn->prepare("UPDATE hrm_EmployeeAttendance SET CheckInTime=?, CheckOutTime=?, WorkingHours=?,
                                             Status='Present', ApprovalStatus='Approved', ApprovedBy=?, ApprovedDateTime=NOW(),
                                             ApprovalRemarks=CONCAT_WS(' | ', NULLIF(ApprovalRemarks,''), ?)
                                             WHERE AttendanceID=? AND EmployeeID=? AND ProjectID=?");
                $upStmt->bind_param("sssssiii", $checkIn, $checkOut, $workingHours, $loginname, $note, $keepId, $employeeid, $projectid);
                $runStmt($upStmt);
                $upStmt->close();

                // Other punches of the same day are removed, so the day has one time only
                for ($i = 1; $i < count($rows); $i++) {
                    $aid = intval($rows[$i]['AttendanceID']);
                    $delStmt->bind_param("ssiii", $removeNote, $note, $aid, $employeeid, $projectid);
                    $runStmt($delStmt);
                }
            } else {
                $insStmt = $hrmconn->prepare("INSERT INTO hrm_EmployeeAttendance
                    (ProjectID, EmployeeID, AttendanceDate, CheckInTime, CheckOutTime, WorkingHours, Status, ApprovalStatus, ApprovedBy, ApprovedDateTime, ApprovalRemarks, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, 'Present', 'Approved', ?, NOW(), ?, ?)");
                $projStr = (string)$projectid;
                $insStmt->bind_param("sisssssss", $projStr, $employeeid, $attdate, $checkIn, $checkOut, $workingHours, $loginname, $note, $sessLoginId);
                $runStmt($insStmt);
                $insStmt->close();
            }
            $msg = "Time saved.";
        }
        $delStmt->close();

        $hrmconn->commit();
    } catch (Throwable $e) {
        $hrmconn->rollback();
        echo json_encode(["status" => "error", "message" => "Could not save. " . $e->getMessage()]);
        exit;
    }

    // A status set by admin for this day is removed: the day follows the new time now
    try {
        $tcNote = "Time changed";
        $tcStmt = $hrmconn->prepare("UPDATE hrm_EmployeeDayStatusChange SET tedit=?, undo_by=?, undo_at=?
                                     WHERE (tedit IS NULL OR tedit='') AND EmployeeID=? AND ProjectID=? AND ChangeDate=?");
        if ($tcStmt) {
            $tcStmt->bind_param("sssiis", $tcNote, $loginname, $now, $employeeid, $projectid, $attdate);
            if ($tcStmt->execute() && $tcStmt->affected_rows > 0) {
                $msg .= " The status set for this day was removed, it now follows the time.";
            }
            $tcStmt->close();
        }
    } catch (Throwable $e) {
        // table not there yet: nothing to remove
    }

    // Saved attendance of this month (if any) gets the new day counts, late deduction choice kept
    $msg .= savedAttendanceRefreshNote($hrmconn, $companyid, $subcompanyid, $projectid, $employeeid, $year, $month);

    echo json_encode([
        "status" => "success",
        "message" => $msg
    ]);
    exit;
} else if ($action == "changeDayStatus") {
    // Admin changes the status of one day of an employee (mode=set + newstatus: present / half / absent /
    // leave / weekoff / holiday), or takes the change back (mode=undo), from the Daily Breakdown popup.
    // Punches and leave records are not touched; only salary counting changes.
    $adm = payrollAdminFromSession($authconn);
    if (!$adm["ok"]) {
        echo json_encode(["status" => "error", "message" => $adm["message"] === "Only admin can do this." ? "Only admin can change the day status." : $adm["message"]]);
        exit;
    }
    $loginname = $adm["loginname"];

    $companyid = intval($_POST['companyid'] ?? 0);
    $subcompanyid = intval($_POST['subcompanyid'] ?? 0);
    $projectid = intval($_POST['projectid'] ?? 0);
    $employeeid = intval($_POST['employeeid'] ?? 0);
    $daydate = trim($_POST['daydate'] ?? '');
    $mode = trim($_POST['mode'] ?? '');
    $newStatus = trim($_POST['newstatus'] ?? '');
    $remark = mb_substr(trim($_POST['remark'] ?? ''), 0, 255);
    if ($mode === "absent") {
        // older page (only "Mark Absent" button)
        $mode = "set";
        $newStatus = "absent";
    }
    $options = payrollDayStatusOptions();

    $dt = DateTime::createFromFormat('Y-m-d', $daydate);
    if (!$companyid || !$projectid || !$employeeid || !$dt || $dt->format('Y-m-d') !== $daydate || !in_array($mode, ["set", "undo"], true)
        || ($mode === "set" && !isset($options[$newStatus]))) {
        echo json_encode(["status" => "error", "message" => "Missing details."]);
        exit;
    }
    $year = $dt->format('Y');
    $month = $dt->format('m');
    $mFirst = $dt->format('Y-m-01');
    $mLast = $dt->format('Y-m-t');

    $empChk = $hrmconn->prepare("SELECT EmployeeID, InTime, DateOfJoining, DateOfResignation FROM hrm_EmployeesMaster WHERE EmployeeID=? AND companyid=? AND projectid=? LIMIT 1");
    $empChk->bind_param("iii", $employeeid, $companyid, $projectid);
    $empChk->execute();
    $empRow = $empChk->get_result()->fetch_assoc();
    $empChk->close();
    if (!$empRow) {
        echo json_encode(["status" => "error", "message" => "Employee not found in this project."]);
        exit;
    }

    $payReqNo = isSalaryPaymentRequested($hrmconn, $companyid, $subcompanyid, $projectid, $employeeid, $year, $month);
    if ($payReqNo !== "") {
        echo json_encode(["status" => "error", "message" => "Salary payment request (" . $payReqNo . ") is already made for this month. Day status cannot be changed."]);
        exit;
    }

    if (!ensureDayStatusChangeTable($hrmconn)) {
        echo json_encode(["status" => "error", "message" => "Could not save: table hrm_EmployeeDayStatusChange is missing. Run payroll/sql/002_day_status_change.sql."]);
        exit;
    }

    $now = date('Y-m-d H:i:s');
    $dateShow = $dt->format('d-M-Y');

    if ($mode === "set") {
        // Status of the day right now, by the same rule as the salary
        $monthAtt = buildEmployeeMonthAttendance($hrmconn, $companyid, $subcompanyid, $projectid, $empRow, $mFirst, $mLast);
        $day = $monthAtt['days'][$daydate] ?? null;
        if (!$day || $day['code'] === "notjoined" || $day['code'] === "left") {
            echo json_encode(["status" => "error", "message" => "This day is outside the employee's service period, it is not counted."]);
            exit;
        }
        $nowCode = ($day['sandwich'] || !empty($day['no_attendance'])) ? "absent" : $day['code'];
        if ($nowCode === $newStatus && ($day['forced'] ?? '') !== '') {
            echo json_encode(["status" => "error", "message" => "This day is already " . $options[$newStatus] . "."]);
            exit;
        }
        // status by the rule (before any earlier change), kept for history
        $ruleCode = ($day['forced'] ?? '') !== '' ? ($day['changed_from'] ?? $nowCode) : $nowCode;

        $hrmconn->begin_transaction();
        try {
            // an earlier change of the same day is replaced (kept as history)
            $replaced = "Replaced";
            $rep = $hrmconn->prepare("UPDATE hrm_EmployeeDayStatusChange SET tedit=?, undo_by=?, undo_at=?
                                      WHERE (tedit IS NULL OR tedit='') AND EmployeeID=? AND ProjectID=? AND ChangeDate=?");
            $rep->bind_param("sssiis", $replaced, $loginname, $now, $employeeid, $projectid, $daydate);
            if (!$rep->execute()) {
                throw new Exception($rep->error);
            }
            $rep->close();

            $ins = $hrmconn->prepare("INSERT INTO hrm_EmployeeDayStatusChange
                    (CompanyID, SubCompanyID, ProjectID, EmployeeID, ChangeDate, OldStatus, NewStatus, Remark, created_by, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $remarkVal = $remark !== '' ? $remark : null;
            $ins->bind_param("iiiissssss", $companyid, $subcompanyid, $projectid, $employeeid, $daydate, $ruleCode, $newStatus, $remarkVal, $loginname, $now);
            if (!$ins->execute()) {
                throw new Exception($ins->error);
            }
            $ins->close();
            $hrmconn->commit();
        } catch (Throwable $e) {
            $hrmconn->rollback();
            echo json_encode(["status" => "error", "message" => "Could not save. " . $e->getMessage()]);
            exit;
        }
        $msg = $dateShow . " is now " . $options[$newStatus] . ".";
        if ($newStatus === "leave") {
            $msg .= " (Counted as paid leave in salary only, leave balance is not changed.)";
        }
    } else {
        $undoNote = "Undo";
        $upd = $hrmconn->prepare("UPDATE hrm_EmployeeDayStatusChange SET tedit=?, undo_by=?, undo_at=?
                                  WHERE (tedit IS NULL OR tedit='') AND EmployeeID=? AND ProjectID=? AND ChangeDate=?");
        $upd->bind_param("sssiis", $undoNote, $loginname, $now, $employeeid, $projectid, $daydate);
        if (!$upd->execute()) {
            echo json_encode(["status" => "error", "message" => "Could not save. " . $upd->error]);
            exit;
        }
        $undone = $upd->affected_rows;
        $upd->close();
        if ($undone < 1) {
            echo json_encode(["status" => "error", "message" => "The status of this day was not changed."]);
            exit;
        }
        $msg = "Undo done. " . $dateShow . " is counted by punches / leave / holiday again.";
    }

    // Saved attendance of this month (if any) gets the new day counts, late deduction choice kept
    $msg .= savedAttendanceRefreshNote($hrmconn, $companyid, $subcompanyid, $projectid, $employeeid, $year, $month);

    echo json_encode([
        "status" => "success",
        "message" => $msg
    ]);
    exit;
} else if ($action == "holdSalary") {
    // Admin holds one employee's salary of a month (mode=hold) or releases it (mode=release).
    // A held salary is still calculated / saved, but Create Book does not send it for payment.
    $adm = payrollAdminFromSession($authconn);
    if (!$adm["ok"]) {
        echo json_encode(["status" => "error", "message" => $adm["message"] === "Only admin can do this." ? "Only admin can hold or release salary." : $adm["message"]]);
        exit;
    }
    $loginname = $adm["loginname"];

    $companyid = intval($_POST['companyid'] ?? 0);
    $subcompanyid = intval($_POST['subcompanyid'] ?? 0);
    $projectid = intval($_POST['projectid'] ?? 0);
    $employeeid = intval($_POST['employeeid'] ?? 0);
    $year = intval($_POST['salaryyear'] ?? 0);
    $month = intval($_POST['salarymonth'] ?? 0);
    $mode = trim($_POST['mode'] ?? '');
    $remark = mb_substr(trim($_POST['remark'] ?? ''), 0, 255);

    if (!$companyid || !$projectid || !$employeeid || $year < 2000 || $month < 1 || $month > 12 || !in_array($mode, ["hold", "release"], true)) {
        echo json_encode(["status" => "error", "message" => "Missing details."]);
        exit;
    }
    $monthName = date("M Y", mktime(0, 0, 0, $month, 1, $year));

    $empChk = $hrmconn->prepare("SELECT EmployeeID FROM hrm_EmployeesMaster WHERE EmployeeID=? AND companyid=? AND projectid=? LIMIT 1");
    $empChk->bind_param("iii", $employeeid, $companyid, $projectid);
    $empChk->execute();
    $empOk = $empChk->get_result()->fetch_assoc();
    $empChk->close();
    if (!$empOk) {
        echo json_encode(["status" => "error", "message" => "Employee not found in this project."]);
        exit;
    }

    if (!ensureSalaryHoldTable($hrmconn)) {
        echo json_encode(["status" => "error", "message" => "Could not save: table hrm_EmployeeSalaryHold is missing. Run payroll/sql/003_salary_hold.sql."]);
        exit;
    }

    $payReqNo = isSalaryPaymentRequested($hrmconn, $companyid, $subcompanyid, $projectid, $employeeid, $year, $month);
    $current = getSalaryHoldMap($hrmconn, $companyid, $subcompanyid, $projectid, $year, $month, $employeeid);
    $now = date('Y-m-d H:i:s');

    if ($mode === "hold") {
        if ($payReqNo !== "") {
            echo json_encode(["status" => "error", "message" => "Salary of " . $monthName . " is already sent for payment (Request No. " . $payReqNo . "), it cannot be held now."]);
            exit;
        }
        if (count($current) > 0) {
            echo json_encode(["status" => "error", "message" => "Salary of " . $monthName . " is already on hold."]);
            exit;
        }
        if ($remark === '') {
            echo json_encode(["status" => "error", "message" => "Enter the reason for holding the salary."]);
            exit;
        }
        $ins = $hrmconn->prepare("INSERT INTO hrm_EmployeeSalaryHold
                (CompanyID, SubCompanyID, ProjectID, EmployeeID, SalaryYear, SalaryMonth, HoldReason, held_by, held_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $ins->bind_param("iiiiiisss", $companyid, $subcompanyid, $projectid, $employeeid, $year, $month, $remark, $loginname, $now);
        if (!$ins->execute()) {
            echo json_encode(["status" => "error", "message" => "Could not save. " . $ins->error]);
            exit;
        }
        $ins->close();
        $msg = "Salary of " . $monthName . " is on hold. It will not be sent for payment until you release it.";
    } else {
        if (count($current) === 0) {
            echo json_encode(["status" => "error", "message" => "Salary of " . $monthName . " is not on hold."]);
            exit;
        }
        $released = "Released";
        $remarkVal = $remark !== '' ? $remark : null;
        $upd = $hrmconn->prepare("UPDATE hrm_EmployeeSalaryHold SET tedit=?, ReleaseRemark=?, released_by=?, released_at=?
                                  WHERE (tedit IS NULL OR tedit='') AND CompanyID=? AND SubCompanyID=? AND ProjectID=?
                                    AND EmployeeID=? AND SalaryYear=? AND SalaryMonth=?");
        $upd->bind_param("ssssiiiiii", $released, $remarkVal, $loginname, $now, $companyid, $subcompanyid, $projectid, $employeeid, $year, $month);
        if (!$upd->execute()) {
            echo json_encode(["status" => "error", "message" => "Could not save. " . $upd->error]);
            exit;
        }
        $upd->close();
        $msg = "Salary of " . $monthName . " is released. It can now be sent for payment from Salary Approval.";
    }

    $newHold = getSalaryHoldMap($hrmconn, $companyid, $subcompanyid, $projectid, $year, $month, $employeeid);
    echo json_encode([
        "status" => "success",
        "message" => $msg,
        "on_hold" => count($newHold) > 0,
        "hold_html" => salaryHoldCellHtml($newHold[$employeeid] ?? null, true, $payReqNo !== "")
    ]);
    exit;
} else if ($action == "getEpfEsicApplicableEmployeeList") {
    $companyid = $_POST['companyid'] ?? '';
    $subcompanyid = $_POST['subcompanyid'] ?? '';
    $projectid = $_POST['projectid'] ?? '';
    $filterType = $_POST['filterType'] ?? 'applicable_any'; // applicable_any (default), epf_only, esic_only, both, all, not_applicable

    $sql = "SELECT 
                e.EmployeeID,
                CONCAT_WS(' ', IFNULL(e.TitleName, ''), IFNULL(e.FirstName, ''), IFNULL(e.MiddleName, ''), IFNULL(e.LastName, '')) AS FullName,
                e.DateOfJoining,
                e.Status,
                e.WorkLocation,
                e.PanNumber,
                e.AadharNumber,
                e.MobileNo,
                e.Email,
                desg.DesignationName,
                
                epf.id AS epf_id,
                /* same rule as Employee List / Work Details: active row first, else latest row with a value */
                (SELECT d.regid FROM hrm_EmployeeDeductionsComponents d WHERE d.EmployeeId = e.EmployeeID AND d.companyid = e.companyid AND d.projectid = e.projectid AND d.DeductionId = 1 AND d.regid IS NOT NULL AND d.regid <> ''
                   ORDER BY (d.tedit IS NULL OR d.tedit = '') DESC, d.id DESC LIMIT 1) AS epf_regid,
                epf.EmployeeDeductionValue AS epf_emp_val,
                epf.EmployeeDeductionType AS epf_emp_type,
                epf.EmployerDeductionValue AS epf_empr_val,
                epf.EmployerDeductionType AS epf_empr_type,
                
                esic.id AS esic_id,
                (SELECT d.regid FROM hrm_EmployeeDeductionsComponents d WHERE d.EmployeeId = e.EmployeeID AND d.companyid = e.companyid AND d.projectid = e.projectid AND d.DeductionId = 3 AND d.regid IS NOT NULL AND d.regid <> ''
                   ORDER BY (d.tedit IS NULL OR d.tedit = '') DESC, d.id DESC LIMIT 1) AS esic_regid,
                esic.EmployeeDeductionValue AS esic_emp_val,
                esic.EmployeeDeductionType AS esic_emp_type,
                esic.EmployerDeductionValue AS esic_empr_val,
                esic.EmployerDeductionType AS esic_empr_type

            FROM hrm_EmployeesMaster e

            LEFT JOIN hrm_DesignationsMaster desg 
                ON desg.DesignationID = e.DesignationID 
               AND (desg.tedit IS NULL OR desg.tedit = '')

            LEFT JOIN hrm_EmployeeDeductionsComponents epf 
                ON epf.EmployeeId = e.EmployeeID 
               AND epf.companyid = e.companyid 
               AND epf.projectid = e.projectid 
               AND (epf.DeductionId = 1 OR UPPER(epf.DeductionName) LIKE '%EPF%' OR UPPER(epf.DeductionName) LIKE '%PF%') 
               AND (epf.tedit IS NULL OR epf.tedit = '')

            LEFT JOIN hrm_EmployeeDeductionsComponents esic 
                ON esic.EmployeeId = e.EmployeeID 
               AND esic.companyid = e.companyid 
               AND esic.projectid = e.projectid 
               AND (esic.DeductionId = 3 OR UPPER(esic.DeductionName) LIKE '%ESIC%' OR UPPER(esic.DeductionName) LIKE '%ESI%') 
               AND (esic.tedit IS NULL OR esic.tedit = '')

            WHERE e.companyid = ? 
              AND e.subcompanyid = ? 
              AND e.projectid = ? 
              AND (e.tedit IS NULL OR e.tedit = '')
            GROUP BY e.EmployeeID
            ORDER BY e.EmployeeID ASC";

    $stmt = $hrmconn->prepare($sql);
    $stmt->bind_param("iii", $companyid, $subcompanyid, $projectid);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $list = [];
    while ($row = $result->fetch_assoc()) {
        $hasEpf = !empty($row['epf_id']);
        $hasEsic = !empty($row['esic_id']);
        
        if ($filterType == 'epf_only' && !$hasEpf) continue;
        if ($filterType == 'esic_only' && !$hasEsic) continue;
        if ($filterType == 'both' && (!$hasEpf || !$hasEsic)) continue;
        if ($filterType == 'applicable_any' && (!$hasEpf && !$hasEsic)) continue;
        if ($filterType == 'not_applicable' && ($hasEpf || $hasEsic)) continue;

        $row['hasEpf'] = $hasEpf;
        $row['hasEsic'] = $hasEsic;
        $list[] = $row;
    }
    echo json_encode($list);
    exit;
} else if ($action == "updateEpfEsicRegNumbers") {
    $companyid = $_POST['companyid'] ?? '';
    $subcompanyid = $_POST['subcompanyid'] ?? '';
    $projectid = $_POST['projectid'] ?? '';
    $EmployeeID = $_POST['EmployeeID'] ?? '';
    $epf_regid = trim($_POST['epf_regid'] ?? '');
    $esic_regid = trim($_POST['esic_regid'] ?? '');

    if (empty($EmployeeID)) {
        echo json_encode(["status" => "error", "message" => "Invalid Employee ID."]);
        exit;
    }

    // Same save as Employee List / Work Details (saveEmployeeDeductionRegId):
    // updates the active row, else the latest (switched-off) row, and never adds an active row,
    // so typing a number here does not switch EPF / ESIC on for payroll.
    $okEpf  = saveEmployeeDeductionRegId($hrmconn, $companyid, $subcompanyid, $projectid, $EmployeeID, 1, 'Employee Provident Fund', $epf_regid);
    $okEsic = saveEmployeeDeductionRegId($hrmconn, $companyid, $subcompanyid, $projectid, $EmployeeID, 3, 'Employee State Insurance', $esic_regid);
    if (!$okEpf || !$okEsic) {
        echo json_encode(["status" => "error", "message" => "Could not save " . (!$okEpf ? "EPF UAN" : "ESIC IP No.") . ". Please try again."]);
        exit;
    }

    echo json_encode(["status" => "success", "message" => "EPF & ESIC Registration Numbers updated successfully!"]);
    exit;
} else if ($action == "GetBankSalaryreporthtml") {
    $CompanyID = $_POST['companyid'];
    $SubCompanyID = $_POST['subcompanyid'];
    $ProjectID = $_POST['projectid'];
    $SalaryYear = $_POST['salaryyear'];
    $SalaryMonth = $_POST['salarymonth'];
    $slrepthtml = getBankSalaryReportHTML($conn, $hrmconn, $CompanyID, $SubCompanyID, $ProjectID, $SalaryYear, $SalaryMonth);
    echo $slrepthtml;
    exit;
}

function createEmployeePaySlipWithHeaderFooter($outputFile, $companyname, $projectname, $EmployeeData, $headerImage = null, $footerImage = null, $a1 = 40, $a2 = 20, $b1 = 15, $b2 = 40) {
    global $hrmconn;

    if (!class_exists('CustomPDF')) {
        class CustomPDF extends TCPDF {
            public $companyname;
            public $projectname;
            public $headerImage;
            public $footerImage;
            public $a1;
            public $a2;
            public $b1;
            public $b2;

            public function setHeaderFooterData($headerImage, $footerImage, $companyname, $projectname, $a1, $a2, $b1, $b2) {
                $this->headerImage = $headerImage;
                $this->footerImage = $footerImage;
                $this->companyname = $companyname;
                $this->projectname = $projectname;
                $this->a1 = $a1;
                $this->a2 = $a2;
                $this->b1 = $b1;
                $this->b2 = $b2;
            }

            public function Header() {
                if ($this->headerImage) {
                    $this->Image($this->headerImage, 10, 10, $this->a1, $this->a2);
                }
                $this->SetFont('helvetica', 'B', 14);
                $this->SetXY(50, 10);
                $this->Cell(100, 10, 'PAY SLIP', 0, 1, 'C');

                if ($this->projectname) {
                    $this->SetFont('helvetica', '', 10);
                    $this->SetXY(50, 20);
                    $this->Cell(100, 10, $this->projectname, 0, 1, 'C');
                }
            }

            public function Footer() {
                if ($this->footerImage) {
                    $this->SetY(-$this->b1);
                    $this->Image($this->footerImage, 10, $this->GetY(), $this->b2);
                }
                $this->SetY(-15);
                $this->SetFont('helvetica', 'I', 6);
                $this->Cell(0, 6, 'This is system generated payslip ', 0, 1, 'C');
                $this->Cell(0, 10, 'Page ' . $this->getAliasNumPage() . '/' . $this->getAliasNbPages(), 0, false, 'C');
            }
        }
    }

    if (!empty($EmployeeData)) {
        // Create new PDF document
        $pdf = new CustomPDF('P', PDF_UNIT, 'A4', true, 'UTF-8', false);
        $pdf->setHeaderFooterData($headerImage, $footerImage, $companyname, $projectname, $a1, $a2, $b1, $b2);

        // Set document properties
        $pdf->SetCreator(PDF_CREATOR);
        $pdf->SetTitle('Employee Payslip');
        $pdf->SetMargins(15, 30, 15);
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->SetFont('helvetica', '', 9);
        $pdf->AddPage();

        // Employee Details
        $employeeName = $EmployeeData['EmployeeName'] ?? 'N/A';
        $payperiod = date('M-Y', strtotime(($EmployeeData['SalaryYear'] ?? date('Y')) . '-' . ($EmployeeData['SalaryMonth'] ?? date('m')) . '-01'));
        $employeeId = $EmployeeData['EmployeeID'] ?? 'N/A';
        $companyid = $_POST['companyid'] ?? $EmployeeData['CompanyID'] ?? 0;
        $projectid = $_POST['projectid'] ?? $EmployeeData['ProjectID'] ?? 0;
        $uanNo = getEmployeeDeductionRegId($hrmconn, $companyid, $projectid, $employeeId, 1);
        $esicNo = getEmployeeDeductionRegId($hrmconn, $companyid, $projectid, $employeeId, 3);
        $dateOfJoining = $EmployeeData['DateOfJoining'] ?? 'N/A';
        $DesignationName = $EmployeeData['DesignationName'] ?? 'N/A';
        $DepartmentName = $EmployeeData['DepartmentName'] ?? 'N/A';
        $WorkedDays = $EmployeeData['WorkedDays'] ?? 'N/A';

        $TotalEarning = number_format(floatval(($EmployeeData['BasicSalary'] ?? 0) + ($EmployeeData['HRA'] ?? 0) + ($EmployeeData['Conveyance'] ?? 0) + ($EmployeeData['Allowances'] ?? 0)), 2);

        $TotalDeduction = number_format(floatval(($EmployeeData['EPF'] ?? 0) + ($EmployeeData['ESIC'] ?? 0) + ($EmployeeData['INCOMTAX'] ?? 0) + ($EmployeeData['OtherDeduction'] ?? 0)), 2);
        $NetSalary = (($EmployeeData['BasicSalary'] ?? 0) + ($EmployeeData['HRA'] ?? 0) + ($EmployeeData['Conveyance'] ?? 0) + ($EmployeeData['Allowances'] ?? 0)) - (($EmployeeData['EPF'] ?? 0) + ($EmployeeData['ESIC'] ?? 0) + ($EmployeeData['INCOMTAX'] ?? 0) + ($EmployeeData['OtherDeduction'] ?? 0));

        // Employee Info Table
         $pdf->SetFont('helvetica', '', 8);
        $pdf->SetFillColor(230, 230, 230);
        $pdf->Cell(45, 7, "Employee Name:", 1, 0, 'L', true);
        $pdf->Cell(45, 7, $employeeName, 1, 0, 'L');
        $pdf->Cell(45, 7, "Employee ID:", 1, 0, 'L', true);
        $pdf->Cell(45, 7, $employeeId, 1, 1, 'L');

        $pdf->Cell(45, 7, "Designation:", 1, 0, 'L', true);
        $pdf->Cell(45, 7, $DesignationName, 1, 0, 'L');
        $pdf->Cell(45, 7, "UAN No:", 1, 0, 'L', true);
        $pdf->Cell(45, 7, $uanNo, 1, 1, 'L');
        
        $pdf->Cell(45, 7, "Date of Joining:", 1, 0, 'L', true);
        $pdf->Cell(45, 7, $dateOfJoining, 1, 0, 'L');
        $pdf->Cell(45, 7, "ESIC No:", 1, 0, 'L', true);
        $pdf->Cell(45, 7, $esicNo, 1, 1, 'L');

        $pdf->Cell(45, 7, "Pay Period:", 1, 0, 'L', true);
        $pdf->Cell(45, 7, $payperiod, 1, 0, 'L');
        $pdf->Cell(45, 7, "Worked Days:", 1, 0, 'L', true);
        $pdf->Cell(45, 7, $WorkedDays, 1, 1, 'L');

        // Salary Breakdown
        $pdf->Ln(5);
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->Cell(90, 7, "Earnings Components", 1, 0, 'C', true);
        $pdf->Cell(90, 7, "Deductions Components", 1, 1, 'C', true);

         $pdf->SetFont('helvetica', '', 8);
        $pdf->Cell(60, 7, "Basic Salary", 1, 0, 'L');
        $pdf->Cell(30, 7, number_format($EmployeeData['BasicSalary'] ?? 0, 2), 1, 0, 'R');
        $pdf->Cell(60, 7, "PF", 1, 0, 'L');
        $pdf->Cell(30, 7, number_format($EmployeeData['EPF'] ?? 0, 2), 1, 1, 'R');

        $pdf->Cell(60, 7, "House Rent Allowance", 1, 0, 'L');
        $pdf->Cell(30, 7, number_format($EmployeeData['HRA'] ?? 0, 2), 1, 0, 'R');
        $pdf->Cell(60, 7, "ESIC", 1, 0, 'L');
        $pdf->Cell(30, 7, number_format($EmployeeData['ESIC'] ?? 0, 2), 1, 1, 'R');

        $pdf->Cell(60, 7, "Conveyance", 1, 0, 'L');
        $pdf->Cell(30, 7, number_format($EmployeeData['Conveyance'] ?? 0, 2), 1, 0, 'R');
        $pdf->Cell(60, 7, "Income Tax", 1, 0, 'L');
        $pdf->Cell(30, 7, number_format($EmployeeData['INCOMTAX'] ?? 0, 2), 1, 1, 'R');

        $pdf->Cell(60, 7, "Allowances", 1, 0, 'L');
        $pdf->Cell(30, 7, number_format($EmployeeData['Allowances'] ?? 0, 2), 1, 0, 'R');
        $pdf->Cell(60, 7, "Other Deduction", 1, 0, 'L');
        $pdf->Cell(30, 7, number_format($EmployeeData['OtherDeduction'] ?? 0, 2), 1, 1, 'R');

        $pdf->Cell(60, 4, "", 1, 0, 'L');
        $pdf->Cell(30, 4, "", 1, 0, 'R');
        $pdf->Cell(60, 4, "", 1, 0, 'L');
        $pdf->Cell(30, 4, "", 1, 1, 'R');

        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->Cell(60, 7, "Total Earnings", 1, 0, 'L', true);
        $pdf->Cell(30, 7, $TotalEarning, 1, 0, 'R', true);
        $pdf->Cell(60, 7, "Total Deductions", 1, 0, 'L', true);
        $pdf->Cell(30, 7, $TotalDeduction, 1, 1, 'R', true);
        
        $pdf->Cell(60, 7, "", 1, 0, 'L', true);
        $pdf->Cell(30, 7, "", 1, 0, 'R', true);
        $pdf->Cell(60, 7, "Net Salary", 1, 0, 'L', true);
        $pdf->Cell(30, 7, number_format(($NetSalary), 2), 1, 1, 'R', true);

        // Footer Signature       
        $pdf->Ln(10);
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->Cell(90, 8, "Authorized Signatory", 0, 0, 'L');
        $pdf->Cell(90, 8, "Employee Signature", 0, 1, 'R');

        $pdf->Ln(5);
        $pdf->Cell(90, 8, "____________________", 0, 0, 'L');
        $pdf->Cell(90, 8, "____________________", 0, 1, 'R');

        // Save PDF
        $pdf->Output($outputFile, 'F');
    }
}

function getEPFReportHTML($conn, $hrmconn, $CompanyID, $SubCompanyID, $ProjectID, $SalaryYear, $SalaryMonth) {
    $total_payable_gross = 0;
    $total_EPF_Wages = 0;
    $total_EPS_Wages = 0;
    $total_EDLI_Wages = 0;
    $total_EE_Share_Remitted = 0;
    $total_EPS_Contribution = 0;
    $total_ER_Share_Remitted = 0;
    $total_NCP_Days = 0;
    $total_Refunds = 0;
    ob_start(); // Start capturing output
    ?>
    <table border="1" class="table2excel" id="EPFReporthtml" style="color:black;">
        <thead>
        <tr>
            <th>UAN</th>
            <th>Name</th>
            <th>Gross Wages</th>
            <th>EPF Wages</th>
            <th>EPS Wages</th>
            <th>EDLI Wages</th>
            <th>EE_Share Remitted</th>
            <th>EPS Contribution</th>
            <th>ER Share Remitted</th>
            <th>NCP Days</th>
            <th>Refunds</th>
        </tr>
        </thead>
        <tbody>
        <?php
        $EPFTRAN = getEPFTransactions($hrmconn, $CompanyID, $SubCompanyID, $ProjectID, $SalaryYear, $SalaryMonth);
        if (count($EPFTRAN) > 0) {
            foreach ($EPFTRAN as $epdkey) {
                $EmpData = fetchEmployeeData($hrmconn, $CompanyID, $SubCompanyID, $ProjectID, 'EmployeeID', $epdkey['EmployeeId']);
                $EmployeeName = $EmpData[0]['FullName'] ?? '';
                $pf_uanno = getEmployeeDeductionRegId($hrmconn, $CompanyID, $ProjectID, $epdkey['EmployeeId'], 1);

                $sldata = getEmployeeCalculatedSalary($hrmconn, $CompanyID, $SubCompanyID, $ProjectID, $SalaryYear, $SalaryMonth, 'employeeid', $epdkey['EmployeeId']);

                $payable_gross = $sldata[0]['GrossSalary'] ?? 0;
                $EPF_Wages = $epdkey['EmployeePF'] ?? 0;
                $EPS_Wages = $epdkey['EPS'] ?? 0;
                $EDLI_Wages = $epdkey['EDLI'] ?? 0;
                $EE_Share_Remitted = round($epdkey['EmployeePF'] ?? 0);
                $EPS_Contribution = round($epdkey['EPS'] ?? 0);
                $ER_Share_Remitted = round($epdkey['EmployerPF'] ?? 0);
                $NCP_Days = getNCPDays($hrmconn, $CompanyID, $SubCompanyID, $ProjectID, $epdkey['EmployeeId'], $SalaryYear, $SalaryMonth);
                $Refunds = 0;
                ?>
                <tr>
                    <td style="text-align:center; mso-number-format:'\@';"><?php echo $pf_uanno; ?></td>
                    <td><?php echo strtoupper($EmployeeName); ?></td>
                    <td style="text-align:center"><?php echo $payable_gross; ?></td>
                    <td style="text-align:center"><?php echo $EPF_Wages; ?></td>
                    <td style="text-align:center"><?php echo $EPS_Wages; ?></td>
                    <td style="text-align:center"><?php echo $EDLI_Wages; ?></td>
                    <td style="text-align:center"><?php echo $EE_Share_Remitted; ?></td>
                    <td style="text-align:center"><?php echo $EPS_Contribution; ?></td>
                    <td style="text-align:center"><?php echo $ER_Share_Remitted; ?></td>
                    <td style="text-align:center"><?php echo $NCP_Days; ?></td>
                    <td style="text-align:center"><?php echo $Refunds; ?></td>
                </tr>
                <?php
                $total_payable_gross += $payable_gross;
                $total_EPF_Wages += $EPF_Wages;
                $total_EPS_Wages += $EPS_Wages;
                $total_EDLI_Wages += $EDLI_Wages;
                $total_EE_Share_Remitted += $EE_Share_Remitted;
                $total_EPS_Contribution += $EPS_Contribution;
                $total_ER_Share_Remitted += $ER_Share_Remitted;
                $total_NCP_Days += $NCP_Days;
                $total_Refunds += $Refunds;
            }
            ?>
        </tbody>
        <tfoot>
        <tr style="font-weight:bold;">
            <td colspan="2">Total</td>
            <td style="text-align:center"><?php echo $total_payable_gross; ?></td>
            <td style="text-align:center"><?php echo $total_EPF_Wages; ?></td>
            <td style="text-align:center"><?php echo $total_EPS_Wages; ?></td>
            <td style="text-align:center"><?php echo $total_EDLI_Wages; ?></td>
            <td style="text-align:center"><?php echo $total_EE_Share_Remitted; ?></td>
            <td style="text-align:center"><?php echo $total_EPS_Contribution; ?></td>
            <td style="text-align:center"><?php echo $total_ER_Share_Remitted; ?></td>
            <td style="text-align:center"><?php echo $total_NCP_Days; ?></td>
            <td style="text-align:center"><?php echo $total_Refunds; ?></td>
        </tr>
        </tfoot>
        <?php
        } else {
            ?>
            <tr><td colspan="11" class="w3-center">No Data Available</td></tr>
            </tbody>
            <?php
        }
        ?>
    </table>
    <?php

    return ob_get_clean(); // Return the captured HTML
}

function getEmployerContributionsMap($hrmconn, $companyid, $subcompanyid, $projectid, $salaryyear, $salarymonth) {
    $epfMap = [];
    $esicMap = [];

    $epfRows = getEPFTransactions($hrmconn, $companyid, $subcompanyid, $projectid, $salaryyear, $salarymonth);
    if (is_array($epfRows)) {
        foreach ($epfRows as $erow) {
            $eid = (int)($erow['EmployeeId'] ?? 0);
            if ($eid <= 0) continue;
            $totEr = floatval($erow['TotalEmployer'] ?? 0);
            if ($totEr <= 0) {
                $totEr = floatval($erow['EmployerPF'] ?? 0)
                    + floatval($erow['EPS'] ?? 0)
                    + floatval($erow['EDLI'] ?? 0)
                    + floatval($erow['PFAdmin'] ?? 0)
                    + floatval($erow['EDLIAdmin'] ?? 0);
            }
            $epfMap[$eid] = ($epfMap[$eid] ?? 0) + $totEr;
        }
    }

    $sqlEsic = "SELECT EmployeeId, EmployerESIC FROM hrm_EmployeeESICTransactions WHERE companyid = ? AND subcompanyid = ? AND projectid = ? AND SalaryYear = ? AND SalaryMonth = ?";
    if ($stmt = $hrmconn->prepare($sqlEsic)) {
        $stmt->bind_param("iiiii", $companyid, $subcompanyid, $projectid, $salaryyear, $salarymonth);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($srow = $res->fetch_assoc()) {
            $eid = (int)($srow['EmployeeId'] ?? 0);
            if ($eid <= 0) continue;
            $esicMap[$eid] = ($esicMap[$eid] ?? 0) + floatval($srow['EmployerESIC'] ?? 0);
        }
        $stmt->close();
    }

    return ['epf' => $epfMap, 'esic' => $esicMap];
}

function getSalaryReportHTML($conn, $hrmconn, $CompanyID, $SubCompanyID, $ProjectID, $SalaryYear, $SalaryMonth) {
    $cmpprj=getprojectdetailwithcmpsubcmp($conn, $CompanyID, $SubCompanyID,"withauthrizedprojects",$ProjectID);
    $companyname = $cmpprj[0]['companyname'];
    $projectname = $cmpprj[0]['projectname'];

    $salaryyearmonth = date('M-Y', strtotime($SalaryYear.'-'.$SalaryMonth.'-01'));
    
    $SLL = getEmployeeCalculatedSalary($hrmconn, $CompanyID, $SubCompanyID, $ProjectID, $SalaryYear, $SalaryMonth, "salarymonth", $SalaryMonth);

    if (empty($SLL)) {
        return "<p>No salary data available.</p>";
    }

    $contribMap = getEmployerContributionsMap($hrmconn, $CompanyID, $SubCompanyID, $ProjectID, $SalaryYear, $SalaryMonth);

    // Initialize totals
    $ttl_gs = $ttl_bs = $ttl_hs = $ttl_conv = $ttl_as = $ttl_arr = $ttl_ditax = $ttl_dpf = $ttl_dsi = $ttl_adv = $ttl_dod = $ttl_er_pf = $ttl_er_si = $ttl_ntpay = 0;

    ob_start(); // Start capturing HTML
    ?>
    <table id="SalaryReporthtml" style="color:black;">
        <thead>
            <tr><th colspan="22" style="font-weight:bold; font-size:16px; color: black;">Company Name: <?php echo $projectname; ?></th></tr>
            <tr><th colspan="22" style="font-weight:bold; font-size:16px; color: black;">Titile : Salary Sheet Report for the Month of <?php echo $salaryyearmonth; ?></th></tr>
            <tr>
                <th colspan="10"></th>
                <th colspan="5" style="text-align:center; font-weight:bold;">Employee Deduction</th>
                <th colspan="2" style="text-align:center; font-weight:bold;">Employer Contribution</th>
                <th colspan="5"></th>
            </tr>
            <tr>
                <th style="width:50px;">S. No.</th>
                <th>E ID</th>
                <th>Employee Name</th>
                <th>Payable Days</th>
                <th>Gross Salary</th>
                <th>Basic Salary</th>
                <th>HRA</th>
                <th>Conveyance</th>
                <th>Allowances</th>
                <th>Arr. Amount</th>
                <th>Itax Deduction</th>
                <th>EPF</th>
                <th>ESIC</th>
                <th>Advance Deduction</th>
                <th>Other Deduction</th>
                <th>EPF</th>
                <th>ESIC</th>
                <th>Bank Name</th>
                <th>Bank Account No</th>
                <th>Bank IFS Code</th>
                <th>Net Salary Payable</th>
                <th>Request No</th>
            </tr>
        </thead>
        <tbody>
        <?php
        $i = 1;
        foreach ($SLL as $row) {
            // Attendance
            $att = fetchEmployeeCalculatedAttendance($hrmconn, $row['CompanyID'], $row['SubCompanyID'], $row['ProjectID'], $row['SalaryYear'], $row['SalaryMonth'], "EmployeeID", $row['EmployeeID']);
            $payableDays = !empty($att[0]['TotalPayableDays']) ? $att[0]['TotalPayableDays'] : (!empty($att[0]['CalculatedPresentDays']) ? $att[0]['CalculatedPresentDays'] : 0);
            $payableDays = str_replace(".00", "", (string)$payableDays);

            // Bank details
            $Ebnak = getEmployeeBankDetails($hrmconn, $row['CompanyID'], $row['SubCompanyID'], $row['ProjectID'], $row['EmployeeID']);
            $EmpBankName = $EmpAccountNumber = $EmpBankIFSCCode = "";
            if (!empty($Ebnak)) {
                $EmpBankName = $Ebnak[0]['BankName'] ?? "";
                $EmpAccountNumber = $Ebnak[0]['AccountNumber'] ?? "";
                $EmpBankIFSCCode = $Ebnak[0]['IFSCCode'] ?? "";
            }

            // Employee information
            $eDkey = fetchEmployeeData($hrmconn, $row['CompanyID'], $row['SubCompanyID'], $row['ProjectID'], 'EmployeeID', $row['EmployeeID']);
            $EmployeeName = "";
            $INCOMTAX = $EPF = $ESIC = $OtherDeduction = 0;
            if (!empty($eDkey)) {
                $EmployeeName = trim(($eDkey[0]['TitleName'] ?? "") . " " . ($eDkey[0]['FirstName'] ?? "") . " " . ($eDkey[0]['MiddleName'] ?? "") . " " . ($eDkey[0]['LastName'] ?? ""));

                $EmpDdct = getEmployeeSalaryDeductions($hrmconn, $row['CompanyID'], $row['SubCompanyID'], $row['ProjectID'], $row['EmployeeID'], $row['SalaryYear'], $row['SalaryMonth']);
                if (!empty($EmpDdct)) {
                    foreach ($EmpDdct as $ded) {
                        switch ($ded['DeductionId'] ?? 0) {
                            case 1: $EPF = $ded['DeductionAmount']; break;
                            case 3: $ESIC = $ded['DeductionAmount']; break;
                            case 4: $INCOMTAX = $ded['DeductionAmount']; break;
                            default: $OtherDeduction += $ded['DeductionAmount']; break;
                        }
                    }
                }
            }

            $advDed = floatval($row['AdvanceDeduction'] ?? 0);
            $eidInt = (int)($row['EmployeeID'] ?? 0);
            $employerEPF = isset($contribMap['epf'][$eidInt])
                ? $contribMap['epf'][$eidInt]
                : (floatval($EPF) > 0 ? floatval(calculatePFDetails_Salary($row['BasicSalary'] ?? 0)['total_employer_cost'] ?? 0) : 0);
            $employerESIC = isset($contribMap['esic'][$eidInt])
                ? $contribMap['esic'][$eidInt]
                : (floatval($ESIC) > 0 ? round(floatval($row['BasicSalary'] ?? 0) * 0.0325, 2) : 0);

            $calcNet = floatval(($row['BasicSalary'] ?? 0) + ($row['HRA'] ?? 0) + ($row['Conveyance'] ?? 0) + ($row['Allowances'] ?? 0) + ($row['OvertimePay'] ?? 0) + ($row['ArrearAmount'] ?? 0)) - (floatval($INCOMTAX + $EPF + $ESIC + $OtherDeduction) + $advDed);
            $netSalaryVal = (isset($row['NetSalary']) && floatval($row['NetSalary']) > 0) ? floatval($row['NetSalary']) : max(0, $calcNet);
            $netSalaryFormatted = number_format($netSalaryVal, 2, '.', '');
            $arrAmt = floatval($row['ArrearAmount'] ?? 0);
            ?>
            <tr>
                <td><center><?php echo $i++; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $row['EmployeeID']; ?></center></td>
                <td style="white-space: nowrap;"><?php echo strtoupper($EmployeeName); ?></td>
                <td style="mso-number-format:'\@';"><center><?php echo $payableDays; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $row['GrossSalary']; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $row['BasicSalary']; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $row['HRA']; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $row['Conveyance'] ?? 0; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $row['Allowances']; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $arrAmt; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $INCOMTAX; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $EPF; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $ESIC; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo number_format($advDed, 2, '.', ''); ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $OtherDeduction; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo number_format($employerEPF, 2, '.', ''); ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo number_format($employerESIC, 2, '.', ''); ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $EmpBankName; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $EmpAccountNumber; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $EmpBankIFSCCode; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $netSalaryFormatted; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $row['requestno'] ?? ''; ?></center></td>
            </tr>
            <?php
            // Accumulate totals
            $ttl_gs += $row['GrossSalary'];
            $ttl_bs += $row['BasicSalary'];
            $ttl_hs += $row['HRA'];
            $ttl_conv += ($row['Conveyance'] ?? 0);
            $ttl_as += $row['Allowances'];
            $ttl_arr += $arrAmt;
            $ttl_ditax += $INCOMTAX;
            $ttl_dpf += $EPF;
            $ttl_dsi += $ESIC;
            $ttl_adv += $advDed;
            $ttl_dod += $OtherDeduction;
            $ttl_er_pf += $employerEPF;
            $ttl_er_si += $employerESIC;
            $ttl_ntpay += $netSalaryVal;
        }
        ?>
        </tbody>
        <tfoot>
            <tr style="font-weight:bold;">
                <td colspan="4">Total</td>
                <td><center><?php echo $ttl_gs; ?></center></td>
                <td><center><?php echo $ttl_bs; ?></center></td>
                <td><center><?php echo $ttl_hs; ?></center></td>
                <td><center><?php echo $ttl_conv; ?></center></td>
                <td><center><?php echo $ttl_as; ?></center></td>
                <td><center><?php echo $ttl_arr; ?></center></td>
                <td><center><?php echo $ttl_ditax; ?></center></td>
                <td><center><?php echo $ttl_dpf; ?></center></td>
                <td><center><?php echo $ttl_dsi; ?></center></td>
                <td><center><?php echo number_format($ttl_adv, 2, '.', ''); ?></center></td>
                <td><center><?php echo $ttl_dod; ?></center></td>
                <td><center><?php echo number_format($ttl_er_pf, 2, '.', ''); ?></center></td>
                <td><center><?php echo number_format($ttl_er_si, 2, '.', ''); ?></center></td>
                <td></td>
                <td></td>
                <td></td>
                <td><center><?php echo $ttl_ntpay; ?></center></td>
                <td></td>
            </tr>
        </tfoot>
    </table>
    <?php
    return ob_get_clean(); // Return the HTML as string
}

function getBankSalaryReportHTML($conn, $hrmconn, $CompanyID, $SubCompanyID, $ProjectID, $SalaryYear, $SalaryMonth) {
    $cmpprj = getprojectdetailwithcmpsubcmp($conn, $CompanyID, $SubCompanyID, "withauthrizedprojects", $ProjectID);
    $companyname = $cmpprj[0]['companyname'] ?? '';
    $projectname = $cmpprj[0]['projectname'] ?? '';

    $salaryyearmonth = date('M-Y', strtotime($SalaryYear.'-'.$SalaryMonth.'-01'));
    
    $SLL = getEmployeeCalculatedSalary($hrmconn, $CompanyID, $SubCompanyID, $ProjectID, $SalaryYear, $SalaryMonth, "salarymonth", $SalaryMonth);

    if (empty($SLL)) {
        return "<p>No salary data available.</p>";
    }

    $ttl_ntpay = 0;

    ob_start();
    ?>
    <table id="BankSalaryReporthtml" style="color:black;">
        <thead>
            <tr><th colspan="7" style="font-weight:bold; font-size:16px; color: black;">Company Name: <?php echo $projectname; ?></th></tr>
            <tr><th colspan="7" style="font-weight:bold; font-size:16px; color: black;">Title : Salary Sheet for Bank for the Month of <?php echo $salaryyearmonth; ?></th></tr>
            <tr>
                <th style="width:50px;">S. No.</th>
                <th>Employee ID</th>
                <th>Employee Name</th>
                <th>Bank Name</th>
                <th>Account Number</th>
                <th>IFSC Code</th>
                <th>Net Payable Amount</th>
            </tr>
        </thead>
        <tbody>
        <?php
        $i = 1;
        foreach ($SLL as $row) {
            // Bank details
            $Ebnak = getEmployeeBankDetails($hrmconn, $row['CompanyID'], $row['SubCompanyID'], $row['ProjectID'], $row['EmployeeID']);
            $EmpBankName = $EmpAccountNumber = $EmpBankIFSCCode = "";
            if (!empty($Ebnak)) {
                $EmpBankName = $Ebnak[0]['BankName'] ?? "";
                $EmpAccountNumber = $Ebnak[0]['AccountNumber'] ?? "";
                $EmpBankIFSCCode = $Ebnak[0]['IFSCCode'] ?? "";
            }

            // Employee name
            $eDkey = fetchEmployeeData($hrmconn, $row['CompanyID'], $row['SubCompanyID'], $row['ProjectID'], 'EmployeeID', $row['EmployeeID']);
            $EmployeeName = "";
            $INCOMTAX = $EPF = $ESIC = $OtherDeduction = 0;
            if (!empty($eDkey)) {
                $EmployeeName = trim(($eDkey[0]['TitleName'] ?? "") . " " . ($eDkey[0]['FirstName'] ?? "") . " " . ($eDkey[0]['MiddleName'] ?? "") . " " . ($eDkey[0]['LastName'] ?? ""));

                $EmpDdct = getEmployeeSalaryDeductions($hrmconn, $row['CompanyID'], $row['SubCompanyID'], $row['ProjectID'], $row['EmployeeID'], $row['SalaryYear'], $row['SalaryMonth']);
                if (!empty($EmpDdct)) {
                    foreach ($EmpDdct as $ded) {
                        switch ($ded['DeductionId'] ?? 0) {
                            case 1: $EPF = $ded['DeductionAmount']; break;
                            case 5: $ESIC = $ded['DeductionAmount']; break;
                            case 6: $INCOMTAX = $ded['DeductionAmount']; break;
                            default: $OtherDeduction += $ded['DeductionAmount']; break;
                        }
                    }
                }
            }

            $calcNet = floatval(($row['BasicSalary'] ?? 0) + ($row['HRA'] ?? 0) + ($row['Conveyance'] ?? 0) + ($row['Allowances'] ?? 0) + ($row['OvertimePay'] ?? 0) + ($row['ArrearAmount'] ?? 0)) - (floatval($INCOMTAX + $EPF + $ESIC + $OtherDeduction) + floatval($row['AdvanceDeduction'] ?? 0));
            $netSalaryVal = (isset($row['NetSalary']) && floatval($row['NetSalary']) > 0) ? floatval($row['NetSalary']) : max(0, $calcNet);
            $netSalaryFormatted = number_format($netSalaryVal, 2, '.', '');
            ?>
            <tr>
                <td><center><?php echo $i++; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $row['EmployeeID']; ?></center></td>
                <td style="white-space: nowrap;"><?php echo strtoupper($EmployeeName); ?></td>
                <td style="mso-number-format:'\@';"><center><?php echo $EmpBankName; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $EmpAccountNumber; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $EmpBankIFSCCode; ?></center></td>
                <td style="mso-number-format:'\@';"><center><?php echo $netSalaryFormatted; ?></center></td>
            </tr>
            <?php
            $ttl_ntpay += $netSalaryVal;
        }
        ?>
        </tbody>
        <tfoot>
            <tr style="font-weight:bold;">
                <td colspan="6">Total</td>
                <td><center><?php echo number_format($ttl_ntpay, 2, '.', ''); ?></center></td>
            </tr>
        </tfoot>
    </table>
    <?php
    return ob_get_clean();
}
?>