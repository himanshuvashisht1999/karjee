<?php
/*
 * Shared "Add / Edit Item" form, laid out like a Tally stock item.
 * Used by inventory_itemmaster.php and index.php (one copy, so both pages save the same fields).
 * Needs connection.php + po_common.php (location list) and js/item_form.js on the page.
 *
 *   Units : base unit (stock is counted in it) + optional alternate unit "1 Box = 10 Nos".
 *   GST   : taxability + one rate; CGST/SGST (same state) or IGST (other state) is decided on the order.
 *   Pack  : one pack size = one item (e.g. "Tomato XYZ - 10g" and "Tomato XYZ - 50g" are two items).
 */
$itfLocations = function_exists('po_location_map') ? po_location_map() : [];
asort($itfLocations);
$itfLocOptions = '<option value="">Select location</option>';
foreach ($itfLocations as $locId => $locName) {
    $itfLocOptions .= '<option value="' . (int)$locId . '">' . htmlspecialchars((string)$locName) . '</option>';
}
?>
<style>
    #newItemModal .itf-header { background: #1f7a3d; }
    #newItemModal .itf-section { border: 1px solid #dfe6e2; border-radius: 10px; padding: 14px 16px; margin-bottom: 14px; background: #fff; }
    #newItemModal .itf-section-title { font-weight: 700; color: #111; font-size: 0.95rem; margin-bottom: 2px; }
    #newItemModal .itf-section-help { color: #555; font-size: 0.78rem; margin-bottom: 10px; }
    #newItemModal .form-label { font-weight: 600; color: #111; font-size: 0.82rem; margin-bottom: 3px; }
    #newItemModal .itf-conv { background: #f1f8f3; border: 1px dashed #1f7a3d; border-radius: 8px; padding: 8px 12px; }
    #newItemModal .itf-conv input { width: 130px; display: inline-block; }
    #newItemModal .itf-note { font-size: 0.76rem; color: #555; }
    #newItemModal .itf-warn { font-size: 0.78rem; color: #b42318; }
    #newItemModal .itf-split { font-size: 0.78rem; color: #1f5132; }
    #newItemModal table.itf-open th { font-size: 0.78rem; color: #111; background: #f4f6f5; }
    #newItemModal .itf-seed { background: #f1f8f3; border: 1px solid #cfe3d6; border-radius: 8px; padding: 10px 12px; }
    #newItemModal .itf-seed-card { background: #fff; border: 1px solid #dfe6e2; border-radius: 6px; padding: 8px 10px; font-size: 0.8rem; color: #111; }
    #newItemModal .itf-seed-card .lbl { color: #555; }
    .itf-type-badge { font-size: 0.68rem; font-weight: 600; vertical-align: middle; }
    .itf-type-badge.seed { background: #1f7a3d; color: #fff; }
    .itf-type-badge.item { background: #e9ecef; color: #111; border: 1px solid #ced4da; }
</style>

<div class="modal fade" id="newItemModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" style="max-width: 1100px;">
        <div class="modal-content">
            <div class="modal-header itf-header py-2">
                <h5 class="modal-title fw-bold text-white mb-0" id="modalTitle">Add Item</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3" style="background:#f7f9f8;">
                <form id="newItemForm" enctype="multipart/form-data" onsubmit="return false;">
                    <input type="hidden" name="action" value="save_item">
                    <input type="hidden" name="edit_item_id" id="edit_item_id">
                    <input type="hidden" name="opening_present" value="1">

                    <!-- 1. Item -->
                    <div class="itf-section">
                        <div class="itf-section-title">Item</div>
                        <div class="itf-section-help">One pack size = one item. Example: "Tomato Hybrid XYZ - 10g" and "Tomato Hybrid XYZ - 50g" are two items, each with its own stock. In a <b>Seed</b> category every item is a pack of one seed from Seed Master.</div>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <div class="d-flex justify-content-between align-items-center">
                                    <label class="form-label">Category (stock group) * <span id="itfCatType" class="badge itf-type-badge d-none"></span>
                                        <a href="javascript:void(0)" id="itfCatTypeChange" class="itf-note ms-1 d-none" onclick="itfChangeCatType()">change type</a></label>
                                    <span>
                                        <button class="btn btn-link btn-sm p-0 me-2 text-decoration-none" type="button" onclick="refreshCats()" title="Reload categories"><i class="fas fa-sync-alt"></i></button>
                                        <button class="btn btn-link btn-sm p-0 text-success fw-semibold text-decoration-none" type="button" onclick="openAddCatModal()"><i class="fas fa-plus-circle me-1"></i>Add new</button>
                                    </span>
                                </div>
                                <select class="form-select form-select-sm" name="category_id" id="newItemCat">
                                    <option value="">Select category</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <div class="d-flex justify-content-between align-items-center">
                                    <label class="form-label">Sub category <span id="itfSubStar" class="d-none">(crop) *</span></label>
                                    <span>
                                        <button class="btn btn-link btn-sm p-0 me-2 text-decoration-none" type="button" onclick="refreshSubCats()" title="Reload sub categories"><i class="fas fa-sync-alt"></i></button>
                                        <button class="btn btn-link btn-sm p-0 text-success fw-semibold text-decoration-none" type="button" onclick="openAddSubCatModal()"><i class="fas fa-plus-circle me-1"></i>Add new</button>
                                    </span>
                                </div>
                                <select class="form-select form-select-sm" name="subcategory_id" id="newItemSubCat">
                                    <option value="">Select category first</option>
                                </select>
                            </div>

                            <!-- seed of this pack (Seed categories only) -->
                            <div class="col-12 d-none" id="itfSeedBlock">
                                <div class="itf-seed">
                                    <input type="hidden" name="seed_mode" id="pSeedMode">
                                    <input type="hidden" name="seed_id" id="pSeedId">
                                    <div class="row g-2 align-items-end">
                                        <div class="col-md-7">
                                            <label class="form-label">Seed *</label>
                                            <select class="form-select form-select-sm" id="pSeedPick">
                                                <option value="">Choose the crop first</option>
                                            </select>
                                        </div>
                                        <div class="col-md-5 itf-note" id="itfSeedHint">Seed details (name, variety, brand, growing days) are edited in Seed Master. Pack details are edited here.</div>
                                    </div>
                                    <div id="itfSeedCard" class="itf-seed-card d-none mt-2"></div>
                                    <div id="itfNewSeed" class="d-none mt-2">
                                        <div class="itf-note mb-1"><b>New seed</b>: saved in Seed Master together with this pack. The photo below is used for the seed too.</div>
                                        <div class="row g-2">
                                            <div class="col-md-3">
                                                <label class="form-label">Variety *</label>
                                                <input type="text" class="form-control form-control-sm" name="ns_variety" id="nsVariety" maxlength="200" placeholder="e.g. Saaho 3251">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label">Seed type *</label>
                                                <select class="form-select form-select-sm" name="ns_type" id="nsType">
                                                    <option value="">Select</option>
                                                    <option value="Hybrid">Hybrid</option>
                                                    <option value="Open Pollinated">Open Pollinated</option>
                                                    <option value="Desi">Desi</option>
                                                </select>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label">Brand</label>
                                                <input type="text" class="form-control form-control-sm" name="ns_brand" id="nsBrand" maxlength="100" placeholder="e.g. Syngenta">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label">Company</label>
                                                <input type="text" class="form-control form-control-sm" name="ns_company" id="nsCompany" maxlength="100">
                                            </div>
                                            <div class="col-md-5">
                                                <label class="form-label">Seed name</label>
                                                <input type="text" class="form-control form-control-sm" name="ns_seed_name" id="nsSeedName" maxlength="200" placeholder="crop + variety if empty">
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label">Growing days</label>
                                                <input type="number" step="1" min="0" class="form-control form-control-sm" name="ns_growingdays" id="nsGrowingDays" placeholder="e.g. 30">
                                            </div>
                                            <div class="col-md-5">
                                                <label class="form-label">Seed vendor</label>
                                                <select class="form-select form-select-sm" name="ns_vendor_id" id="nsVendor">
                                                    <option value="">No vendor</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-8">
                                <label class="form-label">Item name <span id="itfNameStar">*</span></label>
                                <input type="text" class="form-control form-control-sm" name="item_name" id="pItemName" maxlength="250" placeholder="e.g. Tomato Hybrid XYZ - 10g">
                                <div id="itemNameCheckMsg" class="mt-1"></div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Item code (SKU)</label>
                                <input type="text" class="form-control form-control-sm" name="sku" id="pSku" maxlength="95" placeholder="Made automatically if empty">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">Pack size</label>
                                <input type="text" class="form-control form-control-sm" name="unit_size" id="pPackSize" maxlength="45" placeholder="e.g. 10g, 500 ml, 25 kg">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" id="itfPackQtyLabel">Contents per pack <span class="itf-note">(for information only)</span></label>
                                <input type="number" step="any" min="0" class="form-control form-control-sm" name="pack_qty" id="pPackQty" placeholder="e.g. 2000 (seeds per packet)">
                            </div>
                            <div class="col-md-3 itf-seed-only d-none">
                                <label class="form-label">Packet weight (grams)</label>
                                <input type="number" step="any" min="0" class="form-control form-control-sm" name="pack_weight_g" id="pPackWeight" placeholder="e.g. 10">
                            </div>
                            <div class="col-md-3 itf-seed-only d-none">
                                <div class="form-check form-switch mt-3">
                                    <input class="form-check-input" type="checkbox" role="switch" name="is_main_pack" value="1" id="pMainPack">
                                    <label class="form-check-label fw-semibold small" for="pMainPack">Main pack</label>
                                </div>
                                <div class="itf-note">demand orders buy this pack; its seeds per packet and weight go to Seed Master</div>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Units -->
                    <div class="itf-section">
                        <div class="itf-section-title">Units</div>
                        <div class="itf-section-help">Stock is always counted in the base unit. Add an alternate unit only if you also buy in another unit (e.g. buy in Box, count in Nos).</div>
                        <div class="row g-2 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label">Base unit *</label>
                                <select class="form-select form-select-sm" name="base_uom" id="pBaseUom">
                                    <option value="">Select unit</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Alternate unit</label>
                                <select class="form-select form-select-sm" name="purchase_uom" id="pAltUom">
                                    <option value="">None</option>
                                </select>
                            </div>
                            <div class="col-md-4 d-none" id="itfConvBox">
                                <div class="itf-conv">
                                    <span class="fw-bold">1 <span id="itfAltName">Box</span> =</span>
                                    <input type="number" step="any" min="0" class="form-control form-control-sm mx-1" name="conversion_factor" id="pConversionFactor" placeholder="how many">
                                    <span class="fw-bold" id="itfBaseName">Nos</span>
                                </div>
                            </div>
                            <div class="col-12">
                                <div id="itfUnitMsg" class="itf-note"></div>
                            </div>
                        </div>
                    </div>

                    <!-- 3. GST -->
                    <div class="itf-section">
                        <div class="itf-section-title">GST</div>
                        <div class="itf-section-help">One GST rate. On the order it is split by the vendor's state: same state = CGST + SGST (half each), other state = IGST.</div>
                        <div class="row g-2 align-items-end">
                            <div class="col-md-3">
                                <label class="form-label">Taxability *</label>
                                <select class="form-select form-select-sm" name="gst_taxability" id="pGstTaxability">
                                    <option value="">Select</option>
                                    <option value="Taxable">Taxable</option>
                                    <option value="Exempt">Exempt</option>
                                    <option value="Nil Rated">Nil Rated</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">HSN / SAC code <span id="itfHsnStar" class="d-none">*</span></label>
                                <input type="text" class="form-control form-control-sm" name="hsn_code" id="pHsn" maxlength="15" placeholder="e.g. 12099190">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">GST rate %</label>
                                <input type="number" step="any" min="0" max="100" class="form-control form-control-sm" name="tax_percent" id="pGstRate" list="itfGstRates" placeholder="e.g. 5">
                                <datalist id="itfGstRates">
                                    <option value="0.25"></option><option value="3"></option><option value="5"></option>
                                    <option value="12"></option><option value="18"></option><option value="28"></option><option value="40"></option>
                                </datalist>
                            </div>
                            <div class="col-md-4">
                                <div id="itfGstSplit" class="itf-split"></div>
                            </div>
                        </div>
                    </div>

                    <!-- 4. Rates and stock control -->
                    <div class="itf-section">
                        <div class="itf-section-title">Rates and stock control</div>
                        <div class="row g-2 align-items-end">
                            <div class="col-md-3">
                                <label class="form-label">Purchase rate (&#8377; per <span class="itf-base-label">base unit</span>)</label>
                                <input type="number" step="any" min="0" class="form-control form-control-sm" name="purchase_price" id="pPurchasePrice" placeholder="0.00">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">MRP (&#8377; per <span class="itf-base-label">base unit</span>)</label>
                                <input type="number" step="any" min="0" class="form-control form-control-sm" name="mrp" id="pMrp" placeholder="0.00">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Reorder level</label>
                                <input type="number" step="any" min="0" class="form-control form-control-sm" name="min_stock" id="pMinStock" placeholder="0">
                                <div class="itf-note">in <span class="itf-base-label">base unit</span>; stock below this shows as low</div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" name="batch_required" value="1" id="pBatchRequired">
                                    <label class="form-check-label fw-semibold small" for="pBatchRequired">Keep batch numbers</label>
                                </div>
                                <div class="itf-note">batch no. is asked when goods are received</div>
                            </div>
                            <div class="col-md-2">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" name="expiry_required" value="1" id="pExpiryRequired">
                                    <label class="form-check-label fw-semibold small" for="pExpiryRequired">Keep expiry dates</label>
                                </div>
                                <div class="itf-note">expiry date is asked when goods are received</div>
                            </div>
                        </div>
                    </div>

                    <!-- 5. Opening stock -->
                    <div class="itf-section">
                        <div class="d-flex justify-content-between align-items-center">
                            <div class="itf-section-title">Opening stock</div>
                            <button type="button" class="btn btn-outline-success btn-sm py-0" onclick="itfAddOpeningRow()"><i class="fas fa-plus me-1"></i>Add location</button>
                        </div>
                        <div class="itf-section-help">Stock that was already at a location before it was entered in this system. Changing it later adds or takes away only the difference.</div>
                        <table class="table table-sm table-bordered align-middle mb-0 itf-open">
                            <thead>
                                <tr>
                                    <th style="width:38%">Location</th>
                                    <th style="width:20%">Quantity (<span class="itf-base-label">base unit</span>)</th>
                                    <th style="width:18%">Rate (&#8377;)</th>
                                    <th style="width:18%" class="text-end">Value (&#8377;)</th>
                                    <th style="width:6%"></th>
                                </tr>
                            </thead>
                            <tbody id="itfOpeningRows"></tbody>
                        </table>
                        <template id="itfLocOptions"><?php echo $itfLocOptions; ?></template>
                    </div>

                    <!-- 6. Other -->
                    <div class="itf-section">
                        <div class="row g-2">
                            <div class="col-md-5">
                                <label class="form-label">Photo (optional)</label>
                                <input type="file" class="form-control form-control-sm" name="item_photo" id="pPhoto" accept="image/*">
                            </div>
                            <div class="col-md-7">
                                <label class="form-label">Description</label>
                                <textarea class="form-control form-control-sm" name="description" id="pDesc" rows="2" placeholder="Item details"></textarea>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success btn-sm px-4 fw-bold" id="itfSaveBtn" onclick="saveNewItem()">Save item</button>
            </div>
        </div>
    </div>
</div>

<!-- Quick add category -->
<div class="modal fade" id="addCatModal" tabindex="-1" style="z-index: 2000;">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header bg-secondary text-white py-2">
                <h6 class="modal-title fw-bold">Add category</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label small fw-bold">Category name</label>
                <input type="text" class="form-control form-control-sm mb-2" id="newCatName">
                <label class="form-label small fw-bold mb-1">Type *</label>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="newCatType" id="newCatTypeSeed" value="SEED">
                    <label class="form-check-label small" for="newCatTypeSeed"><b>Seed</b>: every item is a seed pack, linked to Seed Master</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="newCatType" id="newCatTypeItem" value="ITEM">
                    <label class="form-check-label small" for="newCatTypeItem"><b>Item</b>: fertilizer, material, equipment, etc. (no seed)</label>
                </div>
                <div class="itf-note small text-muted mt-1">Sub categories and items follow the category type.</div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-success btn-sm w-100" onclick="saveQuickCat()">Save category</button>
            </div>
        </div>
    </div>
</div>

<!-- Quick add sub category -->
<div class="modal fade" id="addSubCatModal" tabindex="-1" style="z-index: 2000;">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header bg-secondary text-white py-2">
                <h6 class="modal-title fw-bold">Add sub category</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label small fw-bold">Category</label>
                <input type="text" class="form-control form-control-sm mb-1" id="targetCatName" readonly disabled>
                <div class="small text-muted mb-2" id="targetCatType"></div>
                <input type="hidden" id="targetCatId">
                <label class="form-label small fw-bold">Sub category name</label>
                <input type="text" class="form-control form-control-sm" id="newSubCatName">
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-success btn-sm w-100" onclick="saveQuickSubCat()">Save sub category</button>
            </div>
        </div>
    </div>
</div>
