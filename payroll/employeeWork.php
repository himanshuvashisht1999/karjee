<?php
if(isset($_GET['vw'])==1){

}else{
  require('header.php');
}
$empid ="";
$employeename = "";
$DateOfJoining = "";
$EmploymentTypeid = "";
$DesignationID = "";
$DepartmentID = "";
$MarkInTime = "";
$MarkOutTime = "";
$FatherName = $MobileNo = $BankName = $AccountNumber = $IFSCCode = $EpfRegId = $EsicRegId = "";
$NetSalaryVal = ""; $SalaryBreakup = ""; $hasSalaryRow = false;
$pd = [];              // personal details (hrm_EmployeesMaster row)
$pdDocs = [];          // current document per type
$pdContacts = [[], []]; // emergency contact 1 / 2
if(isset($_GET['empid'])){
    $empid = $_GET['empid'];
    $empinfo=fetchEmployeeData($hrmconn, $companyid, $subcompanyid, $projectid, "EmployeeID", $empid);
    $employeename = str_replace("  ", " ", $empinfo[0]['FirstName'].' '.$empinfo[0]['MiddleName'].' '.$empinfo[0]['LastName']);
    $DateOfJoining = $empinfo[0]['DateOfJoining'];
    $EmploymentTypeid = $empinfo[0]['EmploymentTypeid'];
    $DesignationID = $empinfo[0]['DesignationID'];
    $DepartmentID = $empinfo[0]['DepartmentID'];
    $MarkInTime = $empinfo[0]['InTime'];
    $MarkOutTime = $empinfo[0]['OutTime'];
    $WorkHourseId = $empinfo[0]['WorkHourseId'];
    $attendanceType = $empinfo[0]['attendanceType'];
    $WorkLocation = $empinfo[0]['WorkLocation'];
    $FatherName = $empinfo[0]['FatherName'] ?? '';
    $MobileNo = $empinfo[0]['MobileNo'] ?? '';
    $pd = $empinfo[0];
    if (empty($pd['DateOfBirth']) || $pd['DateOfBirth'] === '0000-00-00') $pd['DateOfBirth'] = '';

    // Documents: latest active file of each type (same types the Add Employee page saves)
    $docStmt = $hrmconn->prepare("SELECT DocumentType, DocumentPath FROM hrm_EmployeeDocuments
        WHERE EmployeeID = ? AND projectid = ? AND (tedit IS NULL OR tedit = '') ORDER BY DocumentID DESC");
    if ($docStmt) {
        $docStmt->bind_param("is", $empid, $projectid);
        $docStmt->execute();
        $docRes = $docStmt->get_result();
        while ($doc = $docRes->fetch_assoc()) {
            $dPath = (string)($doc['DocumentPath'] ?? '');
            $dType = (string)($doc['DocumentType'] ?? '');
            if ($dType === '' || isset($pdDocs[$dType]) || strpos($dPath, 'attachementfile/') === false) continue;
            $pdDocs[$dType] = substr($dPath, strpos($dPath, 'attachementfile/'));
        }
        $docStmt->close();
    }
    if (!isset($pdDocs['ProfilePhoto']) && !empty($pd['empPhotopath']) && strpos($pd['empPhotopath'], 'attachementfile/') !== false) {
        $pdDocs['ProfilePhoto'] = substr($pd['empPhotopath'], strpos($pd['empPhotopath'], 'attachementfile/'));
    }

    // Emergency contacts: first two rows (oldest first)
    $cps = getEmployeeContactPersonDetails($hrmconn, $companyid, $subcompanyid, $projectid, $empid);
    usort($cps, function ($a, $b) { return (int)$a['ContactId'] - (int)$b['ContactId']; });
    $pdContacts = [$cps[0] ?? [], $cps[1] ?? []];

    // Bank details (latest row)
    $empBank = getEmployeeBankDetails($hrmconn, $companyid, $subcompanyid, $projectid, $empid);
    if (!empty($empBank) && !isset($empBank['error'])) {
        $lastBank = end($empBank);
        $BankName = $lastBank['BankName'] ?? '';
        $AccountNumber = $lastBank['AccountNumber'] ?? '';
        $IFSCCode = $lastBank['IFSCCode'] ?? '';
    }

    // EPF UAN (DeductionId 1) / ESIC IP (DeductionId 3)
    $EpfRegId = getEmployeeDeductionRegIdAny($hrmconn, $companyid, $projectid, $empid, 1);
    $EsicRegId = getEmployeeDeductionRegIdAny($hrmconn, $companyid, $projectid, $empid, 3);

    // Current monthly salary (same row/figure the Employee List shows as Net Salary)
    $salStmt = $hrmconn->prepare("SELECT BasicSalary, HRA, ConveyanceAllowance, SpecialAllowance, NetSalary, GrossSalary FROM hrm_EmployeeSalary
        WHERE EmployeeID = ? AND projectid = ?
        ORDER BY (validtilldate IS NULL OR validtilldate = '' OR validtilldate = '0000-00-00') DESC, SalaryID DESC LIMIT 1");
    if ($salStmt) {
        $salStmt->bind_param("is", $empid, $projectid);
        $salStmt->execute();
        $salRow = $salStmt->get_result()->fetch_assoc();
        $salStmt->close();
        if ($salRow) {
            $hasSalaryRow = true;
            $sumParts = (float)$salRow['BasicSalary'] + (float)$salRow['HRA'] + (float)$salRow['ConveyanceAllowance'] + (float)$salRow['SpecialAllowance'];
            $NetSalaryVal = (float)$salRow['NetSalary'] > 0 ? (float)$salRow['NetSalary'] : ((float)$salRow['GrossSalary'] > 0 ? (float)$salRow['GrossSalary'] : $sumParts);
            $SalaryBreakup = 'Basic ₹' . number_format((float)$salRow['BasicSalary'], 0)
                . ' · HRA ₹' . number_format((float)$salRow['HRA'], 0)
                . ' · Conveyance ₹' . number_format((float)$salRow['ConveyanceAllowance'], 0)
                . ' · Special ₹' . number_format((float)$salRow['SpecialAllowance'], 0);
        }
    }
}
$h = function ($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); };
$pv = function ($k) use ($pd, $h) { return $h($pd[$k] ?? ''); };

// one document row: current file link + file box to replace it
$docField = function ($inputId, $docType, $label, $accept) use ($pdDocs, $h) {
    $cur = $pdDocs[$docType] ?? '';
    $link = $cur !== ''
        ? '<a href="' . $h($cur) . '" target="_blank" class="small ms-2"><i class="ti ti-eye me-1"></i>View current</a>'
        : '<span class="small text-muted ms-2">Not uploaded</span>';
    return '<div class="col-md-6">
        <label for="' . $inputId . '" class="form-label fw-semibold">' . $label . $link . '</label>
        <input type="file" class="form-control pd-file" id="' . $inputId . '" accept="' . $accept . '">
        <small class="text-muted">' . ($cur !== '' ? 'Choose a file only to replace it.' : 'JPG, PNG or PDF, up to 5 MB.') . '</small>
    </div>';
};
$photoUrl = $pdDocs['ProfilePhoto'] ?? '';
$cpRow = function ($i) use ($pdContacts, $h) {
    $c = $pdContacts[$i - 1];
    $v = function ($k) use ($c, $h) { $x = $c[$k] ?? ''; return $h($x === 'null' ? '' : $x); };
    $primary = (($c['IsPrimaryContact'] ?? '') === 'yes') ? 'checked' : '';
    return '<div class="col-md-6"><div class="border rounded p-3 h-100">
        <input type="hidden" id="cp' . $i . 'Id" value="' . $v('ContactId') . '">
        <div class="fw-bold mb-2">Contact Person ' . $i . '</div>
        <div class="row g-2">
            <div class="col-md-6"><label class="form-label small fw-semibold" for="cp' . $i . 'Name">Name</label><input type="text" class="form-control" id="cp' . $i . 'Name" maxlength="100" value="' . $v('ContactName') . '"></div>
            <div class="col-md-6"><label class="form-label small fw-semibold" for="cp' . $i . 'Rel">Relationship</label><select class="form-select pd-rel" id="cp' . $i . 'Rel" data-current="' . $v('Relationship') . '"></select></div>
            <div class="col-md-6"><label class="form-label small fw-semibold" for="cp' . $i . 'Mobile">Mobile Number</label><input type="text" class="form-control" id="cp' . $i . 'Mobile" maxlength="15" inputmode="numeric" value="' . $v('PhoneNumber') . '"></div>
            <div class="col-md-6"><label class="form-label small fw-semibold" for="cp' . $i . 'Email">Email Address</label><input type="email" class="form-control" id="cp' . $i . 'Email" maxlength="200" value="' . $v('EmailAddress') . '"></div>
            <div class="col-md-8"><label class="form-label small fw-semibold" for="cp' . $i . 'Address">Address</label><input type="text" class="form-control" id="cp' . $i . 'Address" value="' . $v('Address') . '"></div>
            <div class="col-md-4"><label class="form-label small fw-semibold" for="cp' . $i . 'Postal">Postal Code</label><input type="text" class="form-control" id="cp' . $i . 'Postal" maxlength="10" value="' . $v('PostalCode') . '"></div>
            <div class="col-md-12"><label class="form-label small fw-semibold" for="cp' . $i . 'Note">Note</label><input type="text" class="form-control" id="cp' . $i . 'Note" value="' . $v('Note') . '"></div>
            <div class="col-md-12"><div class="form-check"><input type="radio" class="form-check-input" name="pdPrimaryContact" id="cp' . $i . 'Primary" value="' . $i . '" ' . $primary . '><label class="form-check-label small" for="cp' . $i . 'Primary">Primary contact</label></div></div>
        </div></div></div>';
};

?>
<style>
    .pd-photo-box { width: 120px; height: 120px; border-radius: 50%; overflow: hidden; border: 3px solid #e3e8ee; background: #f4f6f8; display: flex; align-items: center; justify-content: center; }
    .pd-photo-box img { width: 100%; height: 100%; object-fit: cover; }
    .pd-photo-box .ti { font-size: 56px; color: #adb5bd; }
    #employeeworkcontainer .card-header h5 { font-size: 16px !important; line-height: 1.5 !important; }
</style>
<div class="container mt-2 mb-4" id="employeeworkcontainer">
    <h4 class="text-center fw-bold" id="headingsalcal">
        <?php echo !empty($employeename) ? "Employee Details of " . $employeename : "Employee Work Details"; ?>
    </h4>

    <?php if (!empty($empid)) { ?>
    <!-- Personal Details (same details as the Add Employee page) -->
    <div class="card shadow-sm border-0 mt-3" id="pdCardPersonal">
        <div class="card-header bg-white py-3 border-bottom">
            <h5 class="fw-bold text-dark mb-0">Personal Details</h5>
        </div>
        <div class="card-body p-4">
            <div class="row g-3">
                <div class="col-md-3 text-center">
                    <div class="pd-photo-box mx-auto mb-2" id="pdPhotoBox">
                        <?php echo $photoUrl !== '' ? '<img src="' . $h($photoUrl) . '" alt="Photo" onerror="this.outerHTML=\'<i class=&quot;ti ti-user&quot;></i>\'">' : '<i class="ti ti-user"></i>'; ?>
                    </div>
                    <label for="pdProfilePhoto" class="btn btn-sm btn-outline-primary mb-1"><i class="ti ti-camera me-1"></i><?php echo $photoUrl !== '' ? 'Change Photo' : 'Upload Photo'; ?></label>
                    <input type="file" class="d-none pd-file" id="pdProfilePhoto" accept="image/*">
                    <div class="small text-muted" id="pdPhotoName">JPG or PNG, up to 5 MB</div>
                </div>
                <div class="col-md-9">
                    <div class="row g-3">
                        <div class="col-md-2">
                            <label for="pdTitleName" class="form-label fw-semibold">Title</label>
                            <select class="form-select" id="pdTitleName">
                                <?php
                                $titles = ['Mr.', 'Ms.', 'Mrs.', 'Miss'];
                                $curTitle = $pd['TitleName'] ?? '';
                                if ($curTitle !== '' && !in_array($curTitle, $titles)) $titles[] = $curTitle;
                                echo '<option value=""' . ($curTitle === '' ? ' selected' : '') . '>-</option>';
                                foreach ($titles as $t) echo '<option value="' . $h($t) . '"' . ($t === $curTitle ? ' selected' : '') . '>' . $h($t) . '</option>';
                                ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label for="pdFirstName" class="form-label fw-semibold">First Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="pdFirstName" maxlength="150" value="<?php echo $pv('FirstName'); ?>">
                        </div>
                        <div class="col-md-3">
                            <label for="pdMiddleName" class="form-label fw-semibold">Middle Name</label>
                            <input type="text" class="form-control" id="pdMiddleName" maxlength="150" value="<?php echo $pv('MiddleName'); ?>">
                        </div>
                        <div class="col-md-3">
                            <label for="pdLastName" class="form-label fw-semibold">Last Name</label>
                            <input type="text" class="form-control" id="pdLastName" maxlength="150" value="<?php echo $pv('LastName'); ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="pdDateOfBirth" class="form-label fw-semibold">Date Of Birth</label>
                            <input type="date" class="form-control" id="pdDateOfBirth" value="<?php echo $pv('DateOfBirth'); ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="pdGender" class="form-label fw-semibold">Gender</label>
                            <select class="form-select" id="pdGender" data-current="<?php echo $pv('Gender'); ?>"></select>
                        </div>
                        <div class="col-md-4">
                            <label for="wrkFatherName" class="form-label fw-semibold">Father's Name</label>
                            <input type="text" class="form-control" id="wrkFatherName" placeholder="Enter Father's Name" value="<?php echo $h($FatherName); ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="wrkMobileNo" class="form-label fw-semibold">Mobile Number</label>
                            <input type="text" class="form-control" id="wrkMobileNo" maxlength="15" inputmode="numeric" placeholder="Enter Mobile Number" value="<?php echo $h($MobileNo); ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="pdEmail" class="form-label fw-semibold">Email Address</label>
                            <input type="email" class="form-control" id="pdEmail" maxlength="100" value="<?php echo $pv('Email'); ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="pdNationality" class="form-label fw-semibold">Nationality</label>
                            <select class="form-select pd-country" id="pdNationality" data-current="<?php echo $pv('Nationality'); ?>"></select>
                        </div>
                    </div>
                </div>
            </div>
            <div class="row g-3 mt-1">
                <div class="col-md-4">
                    <label for="pdPanNumber" class="form-label fw-semibold">PAN Number</label>
                    <input type="text" class="form-control text-uppercase" id="pdPanNumber" maxlength="45" value="<?php echo $pv('PanNumber'); ?>">
                </div>
                <div class="col-md-4">
                    <label for="pdAadharNumber" class="form-label fw-semibold">Aadhar Number</label>
                    <input type="text" class="form-control" id="pdAadharNumber" maxlength="45" inputmode="numeric" value="<?php echo $pv('AadharNumber'); ?>">
                </div>
                <div class="col-md-4">
                    <label for="pdPassportNumber" class="form-label fw-semibold">Passport Number</label>
                    <input type="text" class="form-control text-uppercase" id="pdPassportNumber" maxlength="20" value="<?php echo $pv('PassportNumber'); ?>">
                </div>
            </div>
        </div>
    </div>

    <!-- Address -->
    <div class="card shadow-sm border-0 mt-3" id="pdCardAddress">
        <div class="card-header bg-white py-3 border-bottom">
            <h5 class="fw-bold text-dark mb-0">Address</h5>
        </div>
        <div class="card-body p-4">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="pdAddressLine1" class="form-label fw-semibold">Address Line 1</label>
                    <input type="text" class="form-control" id="pdAddressLine1" value="<?php echo $pv('AddressLine1'); ?>">
                </div>
                <div class="col-md-6">
                    <label for="pdAddressLine2" class="form-label fw-semibold">Address Line 2</label>
                    <input type="text" class="form-control" id="pdAddressLine2" value="<?php echo $pv('AddressLine2'); ?>">
                </div>
                <div class="col-md-6">
                    <label for="pdAddressLine3" class="form-label fw-semibold">Address Line 3</label>
                    <input type="text" class="form-control" id="pdAddressLine3" value="<?php echo $pv('AddressLine3'); ?>">
                </div>
                <div class="col-md-6">
                    <label for="pdAddressLine4" class="form-label fw-semibold">Address Line 4</label>
                    <input type="text" class="form-control" id="pdAddressLine4" value="<?php echo $pv('AddressLine4'); ?>">
                </div>
                <div class="col-md-6">
                    <label for="pdPostalCode" class="form-label fw-semibold">Postal Code</label>
                    <input type="text" class="form-control" id="pdPostalCode" maxlength="45" value="<?php echo $pv('PostalCode'); ?>">
                </div>
                <div class="col-md-6">
                    <label for="pdCountryName" class="form-label fw-semibold">Country</label>
                    <select class="form-select pd-country" id="pdCountryName" data-current="<?php echo $pv('CountryName'); ?>"></select>
                </div>
            </div>
        </div>
    </div>

    <!-- Documents -->
    <div class="card shadow-sm border-0 mt-3" id="pdCardDocs">
        <div class="card-header bg-white py-3 border-bottom">
            <h5 class="fw-bold text-dark mb-0">Documents</h5>
        </div>
        <div class="card-body p-4">
            <div class="row g-3">
                <?php
                echo $docField('pdPanDocument', 'PanDocument', 'PAN Document', 'image/*,.pdf');
                echo $docField('pdAadharDocument', 'AadharDocument', 'Aadhar Document', 'image/*,.pdf');
                echo $docField('pdCv', 'CVFile', 'CV', 'image/*,.pdf,.doc,.docx');
                echo $docField('pdCanceledCheque', 'CanceledCheque', 'Cancelled Cheque', 'image/*,.pdf');
                ?>
            </div>
        </div>
    </div>

    <!-- Emergency contacts -->
    <div class="card shadow-sm border-0 mt-3" id="pdCardContacts">
        <div class="card-header bg-white py-3 border-bottom">
            <h5 class="fw-bold text-dark mb-0">Emergency Contact Details</h5>
        </div>
        <div class="card-body p-4">
            <div class="row g-3">
                <?php echo $cpRow(1) . $cpRow(2); ?>
            </div>
        </div>
    </div>
    <?php } ?>

    <!-- Card 1: Employee Work Details -->
    <div class="card shadow-sm border-0 mt-3" id="card1">
        <div class="card-header bg-white py-3 border-bottom">
            <h5 class="fw-bold text-dark mb-0" style="font-size: 16px !important; line-height: 1.5 !important;">
                Employee Work Details
                <i class="fa fa-edit d-none ms-2" id="editempwork" style="cursor:pointer; color:blue; font-size: 18px;"></i>
            </h5>
        </div>

        <div class="card-body p-4" id="empworkdiv">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="StartDate" class="form-label fw-semibold">
                        Start Date (Joining Date)
                        <span class="text-danger">*</span>
                    </label>
                    <input type="date" class="form-control" id="StartDate" name="StartDate" value="<?php echo $DateOfJoining; ?>" />
                </div>
                <div class="col-md-6">
                    <label for="employmentType" class="form-label fw-semibold">
                        Employment Type
                        <span class="text-danger">*</span>
                    </label>
                    <select class="form-select" id="employmentType" name="employmentType"></select>
                </div>
            </div>

            <div class="row g-3 mt-1">
                <div class="col-md-6">
                    <label for="department" class="form-label fw-semibold d-flex justify-content-between align-items-center">
                        <span>Department <span class="text-danger">*</span></span>
                        <span>
                            <i class="fa fa-plus-circle text-primary me-2 cursor-pointer" onclick="opennewDepartment()" title="Add Department" style="cursor:pointer;"></i>
                            <i class="fa fa-sync text-secondary cursor-pointer" onclick="departmentlist_dropdown('','department');" title="Refresh Department" style="cursor:pointer;"></i>
                        </span>
                    </label>
                    <select class="form-select select2" id="department" name="department"></select>
                </div>
                <div class="col-md-6">
                    <label for="designation" class="form-label fw-semibold d-flex justify-content-between align-items-center">
                        <span>Designation <span class="text-danger">*</span></span>
                        <span>
                            <i class="fa fa-plus-circle text-primary me-2 cursor-pointer" onclick="opennewDesignation()" title="Add Designation" style="cursor:pointer;"></i>
                            <i class="fa fa-sync text-secondary cursor-pointer" onclick="designationlist_dropdwon('','designation');" title="Refresh Designation" style="cursor:pointer;"></i>
                        </span>
                    </label>
                    <select class="form-select select2" id="designation" name="designation"></select>
                </div>
            </div>

            <div class="row g-3 mt-1">
                <div class="col-md-6">
                    <label for="workinghourSelect" class="form-label fw-semibold">Employee Working Timing</label>
                    <select id="workinghourSelect" class="form-select"></select>
                </div>
                <div class="col-md-6">
                    <label for="WorkingLocation" class="form-label fw-semibold">Employee Working Location</label>
                    <select id="WorkingLocation" class="form-select"></select>
                </div>
            </div>

            <div class="row g-3 mt-1">
                <div class="col-md-6">
                    <label for="wrkEpfRegId" class="form-label fw-semibold"><i class="ti ti-building-bank text-success me-1"></i>EPF UAN / Registration No. (Deduction ID 1)</label>
                    <input type="text" class="form-control" id="wrkEpfRegId" maxlength="95" placeholder="Enter EPF UAN No." value="<?php echo $h($EpfRegId); ?>">
                    <small class="text-muted">Updates `regid` in `hrm_EmployeeDeductionsComponents` for DeductionID 1</small>
                </div>
                <div class="col-md-6">
                    <label for="wrkEsicRegId" class="form-label fw-semibold"><i class="ti ti-shield-heart text-info me-1"></i>ESIC IP / Registration No. (Deduction ID 3)</label>
                    <input type="text" class="form-control" id="wrkEsicRegId" maxlength="95" placeholder="Enter ESIC IP Registration No." value="<?php echo $h($EsicRegId); ?>">
                    <small class="text-muted">Updates `regid` in `hrm_EmployeeDeductionsComponents` for DeductionID 3</small>
                </div>
            </div>

            <div class="row g-3 mt-1">
                <div class="col-md-4">
                    <label for="wrkBankName" class="form-label fw-semibold"><i class="ti ti-building-bank text-primary me-1"></i>Bank Name</label>
                    <input type="text" class="form-control" id="wrkBankName" placeholder="Enter Bank Name" value="<?php echo $h($BankName); ?>">
                </div>
                <div class="col-md-4">
                    <label for="wrkAccountNumber" class="form-label fw-semibold"><i class="ti ti-credit-card text-primary me-1"></i>Account Number</label>
                    <input type="text" class="form-control" id="wrkAccountNumber" inputmode="numeric" placeholder="Enter Account Number" value="<?php echo $h($AccountNumber); ?>">
                </div>
                <div class="col-md-4">
                    <label for="wrkIFSCCode" class="form-label fw-semibold"><i class="ti ti-key text-primary me-1"></i>IFSC Code</label>
                    <input type="text" class="form-control text-uppercase" id="wrkIFSCCode" maxlength="11" placeholder="Enter IFSC Code" value="<?php echo $h($IFSCCode); ?>">
                </div>
            </div>

            <div class="row g-3 mt-1">
                <div class="col-md-6">
                    <label class="form-label fw-semibold"><i class="ti ti-currency-rupee text-success me-1"></i>Net Salary (Monthly)</label>
                    <?php if ($hasSalaryRow) { ?>
                        <input type="text" class="form-control bg-light" value="₹ <?php echo $h(number_format((float)$NetSalaryVal, 2)); ?>" readonly disabled>
                        <small class="text-muted d-block">Now: <?php echo $h($SalaryBreakup); ?>. To change the salary, press Update &amp; Next and use the Salary page.</small>
                    <?php } else { ?>
                        <input type="text" class="form-control" value="Not set up yet" disabled>
                        <small class="text-muted d-block">Set the salary on the next (Salary) step.</small>
                    <?php } ?>
                </div>
            </div>

            <div class="row g-3 mt-2">
                <div class="col-md-12">
                    <label class="form-label fw-semibold">Employee Week Off</label>
                    <div id="weekoffdays" class="d-flex flex-wrap gap-3 p-3 bg-light rounded border">
                        <?php 
                        $weekdays = [
                            ['dayno' => 1, 'dayname' => 'Monday'],
                            ['dayno' => 2, 'dayname' => 'Tuesday'],
                            ['dayno' => 3, 'dayname' => 'Wednesday'],
                            ['dayno' => 4, 'dayname' => 'Thursday'],
                            ['dayno' => 5, 'dayname' => 'Friday'],
                            ['dayno' => 6, 'dayname' => 'Saturday'],
                            ['dayno' => 7, 'dayname' => 'Sunday']
                        ];

                        foreach ($weekdays as $wkkey) {
                            echo "<div class='form-check form-check-inline me-0'>
                                    <input type='checkbox' value='{$wkkey['dayno']}' id='wk_{$wkkey['dayno']}' class='form-check-input weekoffday cursor-pointer'>
                                    <label for='wk_{$wkkey['dayno']}' class='form-check-label cursor-pointer fw-semibold text-secondary me-3'>{$wkkey['dayname']}</label>
                                  </div>";
                        }
                        ?>
                    </div>
                </div>
            </div>

            <!-- Navigation / Action Buttons -->
            <div class="row mt-4 pt-2">
                <div class="col-6">
                    <button type="button" class="btn btn-primary px-4 fw-bold" onclick="goToEmployeesList();">
                        <i class="fa fa-arrow-left me-1"></i> Back
                    </button>
                </div>
                <div class="col-6 text-end">
                    <button id="employeeworkdetailupdbtn"
                            data-wrkemployeeid="<?php echo htmlspecialchars($empid, ENT_QUOTES, 'UTF-8'); ?>"
                            class="btn btn-primary px-4 py-2 fw-bold shadow-sm <?php echo empty($empid) ? 'd-none' : ''; ?>">
                        UPDATE WORK DETAILS & NEXT <i class="fa fa-arrow-right ms-1"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
if(isset($_GET['vw'])==1){

}else{
  require('footer.php'); 
}
?>
<script type="text/javascript">
function goToEmployeesList() {
    var urlParams = new URLSearchParams(window.location.search);
    var k = urlParams.get('k') || '';
    var vw = urlParams.get('vw') || '';
    
    var targetUrl = 'employees.php';
    var params = [];
    if (k) params.push('k=' + encodeURIComponent(k));
    if (vw) params.push('vw=' + encodeURIComponent(vw));
    
    if (params.length > 0) {
        targetUrl += '?' + params.join('&');
    }
    
    window.location.href = targetUrl;
}

var alEmploymentTypesId = "<?php echo $EmploymentTypeid; ?>";
var alDesignationID = "<?php echo $DesignationID; ?>";
var alDepartmentID = "<?php echo $DepartmentID; ?>";
var WorkHourseId = "<?php echo $WorkHourseId; ?>";
let EmployeeID = "<?php echo $empid; ?>";
let WorkLocation = "<?php echo $WorkLocation; ?>";

employmenttypelist_callback("","",function(res){
    $("#employmentType").empty();
    if (res && res.length > 0) {
        var emptypelist = "";
        if (res.length > 1) {
            emptypelist += "<option value='' selected disabled>Choose Employee Type</option>";
        }
        for (var i = 0; i < res.length; i++) {
            emptypelist += "<option value='" + res[i].EmploymentTypesId + "'>" + res[i].EmploymentTypesName + "</option>";
        }
        if (emptypelist) {
            $("#employmentType").append(emptypelist);
        }
        if(alEmploymentTypesId){
            $("#employmentType").val(alEmploymentTypesId).trigger("change");
        }
    } else {
        $("#employmentType").append("No data found");
    }
});
departmentlist_dropdown(alDepartmentID,'department');
designationlist_dropdwon(alDesignationID,'designation');
WorkingHoursDataCallback(function(res){
    $("#workinghourSelect").empty();
    if(res.length>0){
        var whlist='';
        if (res.length > 1) {
            whlist += "<option value='' selected disabled>Select</option>";
        }
        for (var i = 0; i < res.length; i++) {
            whlist += "<option value='" + res[i].id + "'>" + res[i].working_hour_name +"("+res[i].start_time+" - "+res[i].end_time +")</option>";
        }
        if (whlist) {
            $("#workinghourSelect").append(whlist);
        }
        if(WorkHourseId){
            $("#workinghourSelect").val(WorkHourseId).trigger("change");
        }
    }
});

// WorkingLocation
AttendanceLocationMaster_callback("all", "all", function (res) {
    let lcoptionhtml = "";
    const $workingLocation = $("#WorkingLocation");
    // Clear dropdown
    $workingLocation.empty();
    if (Array.isArray(res) && res.length > 0) {
        // Default select option
        if (res.length > 1) {
            lcoptionhtml += `<option value="" disabled selected>Select</option>`;
        }
        res.forEach(row => {
            lcoptionhtml += `
                <option value="${row.LocationId}">
                    ${row.LocationName}
                </option>
            `;
        });
        lcoptionhtml += `
            <option value="outoffice">Outside Office</option>
        `;
    } else {
        lcoptionhtml = `
            <option value="" disabled>No locations found</option>
        `;
    }
    // Append options FIRST
    $workingLocation.append(lcoptionhtml);
    // ✅ Set selected value AFTER append
    if (typeof WorkLocation !== "undefined" && WorkLocation) {
        $workingLocation.val(WorkLocation).trigger("change");
    }
});

// ---- Personal details dropdowns (keep the saved value even if it is not in the master list) ----
function pdEsc(s) { return String(s ?? "").replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c])); }
function pdFillSelect($sel, items, blankLabel) {
    const cur = String($sel.data("current") ?? "").trim();
    let html = '<option value="">' + blankLabel + '</option>', found = false;
    items.forEach(function (it) {
        // match on value or on the name (old rows saved "India" instead of "IN")
        const hit = cur !== "" && (it.value.toLowerCase() === cur.toLowerCase() || it.label.toLowerCase() === cur.toLowerCase());
        if (hit) found = true;
        html += '<option value="' + pdEsc(it.value) + '"' + (hit ? " selected" : "") + '>' + pdEsc(it.label) + '</option>';
    });
    if (cur !== "" && cur !== "null" && !found) html += '<option value="' + pdEsc(cur) + '" selected>' + pdEsc(cur) + '</option>';
    $sel.html(html);
}
if ($("#pdGender").length) {
    genderlist_callback(function (res) {
        pdFillSelect($("#pdGender"), (res || []).map(r => ({ value: r.GenderName, label: r.GenderName })), "Select");
    });
    countrylist_callback("all", "all", function (res) {
        const items = (res || []).map(r => ({ value: r.countryid, label: r.countryname }));
        $(".pd-country").each(function () {
            if (!String($(this).data("current") || "").trim()) $(this).data("current", "IN");
            pdFillSelect($(this), items, "Select");
        });
    });
    relationshiplist_callback("all", "all", function (res) {
        const items = (res || []).map(r => ({ value: String(r.RelationshipId), label: r.RelationshipName }));
        $(".pd-rel").each(function () { pdFillSelect($(this), items, "Select"); });
    });
    // photo preview
    $("#pdProfilePhoto").on("change", function () {
        const f = this.files && this.files[0];
        if (!f) return;
        if (!/^image\//.test(f.type)) { alertmessage("error", "Please choose an image file for the photo"); this.value = ""; return; }
        $("#pdPhotoBox").html('<img alt="Photo">').find("img").attr("src", URL.createObjectURL(f));
        $("#pdPhotoName").text(f.name + " (saves when you press Update)");
    });
}

fetchEmployeeWeekOffData_callback(EmployeeID, function (res) {
    console.log(res);
    // 🔹 First uncheck all days
    $("#weekoffdays .weekoffday").prop("checked", false);
    if (res.status === "success" && Array.isArray(res.data)) {
        res.data.forEach(function (row) {
            let dayNo = row.WeekOffDayNo;
            // ✅ Check matching checkbox
            $("#weekoffdays .weekoffday[value='" + dayNo + "']")
                .prop("checked", true);

        });
    }
});

</script>