<?php
include('../header.php');
include_once('functions/proc_functions.php');

$vendorTypes = ['Seeds', 'Fertilizer', 'Pesticide', 'Packing Material', 'Nursery Supplies', 'Machinery & Tools', 'Transport', 'General'];
$states = ['Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chhattisgarh', 'Delhi', 'Goa', 'Gujarat', 'Haryana',
    'Himachal Pradesh', 'Jammu and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Madhya Pradesh', 'Maharashtra', 'Manipur',
    'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura',
    'Uttar Pradesh', 'Uttarakhand', 'West Bengal'];
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">

<div class="proc-page" id="vendorPage"
     data-companyid="<?php echo proc_h($companyid); ?>"
     data-subcompanyid="<?php echo proc_h($subcompanyid); ?>"
     data-projectid="<?php echo proc_h($projectid); ?>">

    <div class="proc-head">
        <div>
            <h4>Vendors</h4>
            <div class="sub">People and companies you buy from. The same list is used by Accounts for payments.</div>
        </div>
        <div class="head-actions">
            <button type="button" class="btn btn-proc btn-sm" id="btnAddVendor"><i class="fa fa-plus"></i> Add vendor</button>
        </div>
    </div>

    <div class="proc-tiles">
        <div class="proc-tile" data-set='{"fStatus":""}'><div class="lbl">All vendors</div><div class="val" id="tTotal">0</div></div>
        <div class="proc-tile green" data-set='{"fStatus":"Active"}'><div class="lbl">In use</div><div class="val" id="tActive">0</div></div>
        <div class="proc-tile red" data-set='{"fStatus":"Inactive"}'><div class="lbl">Not in use</div><div class="val" id="tInactive">0</div></div>
        <div class="proc-tile" data-set='{"fStatus":""}' data-quick="orders"><div class="lbl">Have orders</div><div class="val" id="tNoGst">0</div></div>
    </div>

    <div class="proc-card">
        <div class="pf-bar">
            <div class="pf-field pf-grow">
                <label for="fSearch">Search</label>
                <input type="search" class="form-control" id="fSearch" placeholder="Name, mobile or city">
            </div>
            <div class="pf-field">
                <label for="fType">Vendor type</label>
                <select class="form-control" id="fType">
                    <option value="">All types</option>
                    <?php foreach ($vendorTypes as $t): ?>
                        <option value="<?php echo proc_h($t); ?>"><?php echo proc_h($t); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="pf-field">
                <label for="fStatus">Status</label>
                <select class="form-control" id="fStatus" data-default="Active">
                    <option value="">All</option>
                    <option value="Active" selected>In use</option>
                    <option value="Inactive">Not in use</option>
                </select>
            </div>
            <div class="pf-actions">
                <button type="button" class="btn btn-light btn-sm" data-clear-filters>Clear filters</button>
                <button type="button" class="btn btn-light btn-sm" id="btnExport" title="Download this list as an Excel file"><i class="fa fa-file-excel-o"></i> Excel</button>
            </div>
        </div>
        <div class="pf-summary"><span id="fCount">Loading&hellip;</span></div>
        <div class="proc-table-wrap">
            <table class="table proc-table" id="vendorTable">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Vendor name</th>
                        <th>Type</th>
                        <th>Contact</th>
                        <th>City, State</th>
                        <th class="num">Orders</th>
                        <th class="num">Order value (&#8377;)</th>
                        <th>Status</th>
                        <th class="row-actions"></th>
                    </tr>
                </thead>
                <tbody id="vendorBody">
                    <tr><td colspan="9" class="proc-empty">Loading vendors&hellip;</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Add / edit vendor -->
<div class="modal fade proc-modal" id="vendorModal" tabindex="-1" role="dialog" aria-labelledby="vendorModalTitle">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <form id="vendorForm" autocomplete="off" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="vendorModalTitle">Add Vendor</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="paytoid" id="vPaytoid" value="0">

                    <div class="form-group" id="linkPayeeGroup">
                        <label for="vLinkPayee">Is this vendor already in Accounts? (optional)</label>
                        <select id="vLinkPayee" name="link_paytoid" class="form-control"></select>
                        <div class="hint">If Accounts already pays this vendor, pick the name here so it is not added twice. Otherwise leave it empty.</div>
                    </div>

                    <div class="section-title">Basic details</div>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="vName">Vendor name <span class="req">*</span></label>
                            <input type="text" class="form-control" id="vName" name="name" maxlength="200" required>
                        </div>
                        <div class="form-group col-md-3">
                            <label for="vType">Vendor type</label>
                            <select class="form-control" id="vType" name="vendor_type">
                                <option value="">Select</option>
                                <?php foreach ($vendorTypes as $t): ?>
                                    <option value="<?php echo proc_h($t); ?>"><?php echo proc_h($t); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group col-md-3">
                            <label for="vContact">Contact person</label>
                            <input type="text" class="form-control" id="vContact" name="contact_person" maxlength="150">
                        </div>
                        <div class="form-group col-md-3">
                            <label for="vMobile">Mobile</label>
                            <input type="tel" class="form-control" id="vMobile" name="mobile" maxlength="10" inputmode="numeric">
                        </div>
                        <div class="form-group col-md-3">
                            <label for="vAltMobile">Alternate number</label>
                            <input type="tel" class="form-control" id="vAltMobile" name="alt_mobile" maxlength="12" inputmode="numeric">
                        </div>
                        <div class="form-group col-md-6">
                            <label for="vEmail">Email</label>
                            <input type="email" class="form-control" id="vEmail" name="email" maxlength="200">
                        </div>
                    </div>

                    <div class="section-title">Address</div>
                    <div class="form-row">
                        <div class="form-group col-md-4" style="display:none">
                            <label for="vGst">GST no.</label>
                            <input type="text" class="form-control text-uppercase" id="vGst" name="gstno" maxlength="15">
                            <div class="hint" id="vGstHint"></div>
                        </div>
                        <div class="form-group col-md-4" style="display:none">
                            <label for="vPan">PAN</label>
                            <input type="text" class="form-control text-uppercase" id="vPan" name="panno" maxlength="10">
                        </div>
                        <div class="form-group col-md-4">
                            <label for="vPincode">Pincode</label>
                            <input type="text" class="form-control" id="vPincode" name="pincode" maxlength="6" inputmode="numeric">
                        </div>
                        <div class="form-group col-md-12">
                            <label for="vAddress">Address</label>
                            <textarea class="form-control" id="vAddress" name="address" rows="2"></textarea>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="vCity">City</label>
                            <input type="text" class="form-control" id="vCity" name="city" maxlength="100">
                        </div>
                        <div class="form-group col-md-6">
                            <label for="vState">State</label>
                            <select class="form-control" id="vState" name="state">
                                <option value="">Select</option>
                                <?php foreach ($states as $s): ?>
                                    <option value="<?php echo proc_h($s); ?>"><?php echo proc_h($s); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="section-title">Bank &amp; payment</div>
                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label for="vBank">Bank name</label>
                            <input type="text" class="form-control" id="vBank" name="bankname" maxlength="95">
                        </div>
                        <div class="form-group col-md-4">
                            <label for="vAccount">Account no.</label>
                            <input type="text" class="form-control" id="vAccount" name="accountno" maxlength="20" inputmode="numeric">
                        </div>
                        <div class="form-group col-md-4">
                            <label for="vIfsc">IFSC</label>
                            <input type="text" class="form-control text-uppercase" id="vIfsc" name="ifsccode" maxlength="11">
                        </div>
                        <div class="form-group col-md-8">
                            <label for="vTerms">Payment terms</label>
                            <input type="text" class="form-control" id="vTerms" name="payment_terms" maxlength="200" placeholder="e.g. 50% advance, balance on delivery">
                        </div>
                        <div class="form-group col-md-4">
                            <label for="vCredit">Credit days</label>
                            <input type="number" class="form-control" id="vCredit" name="credit_days" min="0" max="365" value="0">
                        </div>
                        <div class="form-group col-md-12">
                            <label for="vRemark">Remark</label>
                            <input type="text" class="form-control" id="vRemark" name="remark" maxlength="900">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light btn-sm" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-proc btn-sm" id="btnSaveVendor"><i class="fa fa-save"></i> Save vendor</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script src="<?php echo proc_asset('js/vendor_master.js'); ?>"></script>
