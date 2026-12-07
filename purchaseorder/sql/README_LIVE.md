# Inventory / Purchase Orders – SQL to run on live

Database changes made on local for the **Inventory Management System** (`purchaseorder/`, database `karjeefarm`).
Run them on live in number order. Every file picks rows by condition (no fixed ids) and is safe to run twice.

| # | File | What it does | Run on live |
|---|------|--------------|-------------|
| 01 | `01_schema_item_seed_split.sql` | Structure only. Order lines get their own `item_id` (item master) next to `seed_id` (seed master); receipt lines get `po_item_id`; orders get `completed_by` / `completed_at` (the "order complete" tick); stock table key becomes (item_id, location); transfer lines get `master_item_id`; demand rows get `need_packets`, `stock_qty`, `on_order_qty`. Shows a CLASH check first (must be empty) and a DONE check at the end. | ☐ live · local 2026-12-06 |
| 02 | `02_fix_item_seed_data.sql` | Data fix. Fills the new columns, moves demand-order receipts that were booked on the wrong item to the right item (local: 4 items, 5 receipts), repairs 2 transfers that took stock of the wrong item, links transfer log rows to their transfer, sets the real seed id everywhere, fills rate/total of orders that showed ₹0, puts demand rows that are on an order back to "Ordered". Backup tables `*_bak_02`. Previews and rolls back first. | ☐ live · local 2026-12-06 |
| 03 | `03_schema_tally_units.sql` | Structure only (Tally-style items). Units get `uqc` (GST unit code) and `for_items` (hours, days, acres, trips switched off); items get `gst_taxability`; receipt lines get `uom_mode`, `conversion_factor`, `base_quantity`, `batch_no`, `expiry_date`; order and receipt quantities go from 2 to 3 decimals (MT, CBM); new table `inventory_opening_stock`. Fills the GST unit code of the existing units. | ☐ live · local 2026-12-07 |
| 04 | `04_fix_items_packs_gst.sql` | Data fix. One pack size = one item: items with more than one size get a new item per extra size ("<name> - <size>", local: 12 new items); single pack rows copy size, contents, rate and MRP onto the item; old CGST / SGST / IGST become one GST rate (`tax_percent`, Taxable when above 0); sale unit = base unit. Backup tables `*_bak_04`. Previews and rolls back first. | ☐ live · local 2026-12-07 |
| 05 | `05_schema_category_type_seed_pack.sql` | Structure only. Categories get `category_type` (SEED / ITEM). The first time: SEED when the category has seeds, plant products or seed-linked items, is a plant group, or has "seed" in its name; "other" and everything else ITEM. Items get `is_main_pack` (the pack demand orders buy) and `pack_weight_g`. | ☐ live · local 2026-12-07 |
| 06 | `06_fix_seed_items.sql` | Data fix. Items in an Item category lose their seed link (local: item "Other"); packs of an Inactive seed become Inactive; every seed in a Seed category without an item gets one ("<seed name>", SKU SEED-<id>, PKT, GST Exempt, HSN 1209, local: 8); each seed gets one main pack (pack whose size matches the seed weight, else the oldest Active pack); main pack gets seeds per packet + weight from the seed where empty. Lists items still to link and main packs that differ from the seed. Backup `inventory_purchase_item_master_bak_06`. Previews and rolls back first. | ☐ live · local 2026-12-07 |

## Order on live

Do it at a quiet time (nobody receiving goods or making transfers):

1. Run `01_schema_item_seed_split.sql` (Execute all). The CLASH result must be empty.
2. Run `02_fix_item_seed_data.sql` as it is: check the BEFORE / AFTER output (it rolls back).
   Then change the last `ROLLBACK;` to `COMMIT;` and run again.
3. Run `03_schema_tally_units.sql` (Execute all; structure only, no rollback step).
4. Run `04_fix_items_packs_gst.sql` as it is (it rolls back), check the output, then change the last
   `ROLLBACK;` to `COMMIT;` and run again.
5. Run `05_schema_category_type_seed_pack.sql` (Execute all; structure only). Check the category list it shows:
   Seed / Item for every category.
6. Run `06_fix_seed_items.sql` as it is (it rolls back), check the output, then change the last
   `ROLLBACK;` to `COMMIT;` and run again.
7. Upload the code below (all three lists: "01 + 02", "03 + 04" and "05 + 06").
8. Run `02` once more with `COMMIT;` – it only touches rows that are still wrong, so it picks up
   anything the old code saved between step 2 and step 5 (normally it changes nothing).

**How to run:** the file selects `karjeefarm` itself. In MySQL Workbench click in the editor without
selecting any text and press **Ctrl+Shift+Enter** (Execute all).
**Undo of 02:** the old rows are in `inventory_purchase_order_items_bak_02`, `inventory_purchase_receipt_items_bak_02`,
`inventory_stock_location_bak_02`, `inventory_transactions_log_bak_02`, `inventory_transfer_items_bak_02`,
`inventory_purchase_orders_bak_02`, `inventory_purchase_demand_alerts_bak_02`.
**Undo of 04:** the old rows are in `inventory_purchase_item_master_bak_04` and `inventory_purchase_item_units_bak_04`
(the new pack-size items made by 04 have no orders or stock, so they can simply be deleted).
**Undo of 06:** restore `seed_id`, `is_main_pack`, `status`, `pack_qty`, `pack_weight_g`, `unit_size` from
`inventory_purchase_item_master_bak_06` (by `item_id`), and delete the items with description
"Made from the seed master by sql/06 (seed pack)." that have no orders or stock.
**Undo of 05:** drop the columns `plant_category_master.category_type`, `inventory_purchase_item_master.is_main_pack`
and `pack_weight_g` (only together with the old code).

## Code that goes with 01 + 02

New:
- `purchaseorder/po_common.php` – login check, transaction with real rollback, stock move + log, item for a seed, next PO number
- `purchaseorder/sql/` (this folder)

Changed:
- `purchaseorder/po_functions.php` – save order with `item_id` + `seed_id`, PO number retry
- `purchaseorder/po_functions_v2.php` – receive (over-receipt allowed, "order complete" tick, duplicate bill check, `received_by`), complete order, record stock use, stock on the way
- `purchaseorder/transfer_functions.php` – exact item on dispatch / receive, log linked to the transfer
- `purchaseorder/ajax_po.php` – login check, new actions `complete_po`, `record_stock_use`, Part received in the list, item units kept on edit
- `purchaseorder/index.php` – receive screen (Ordered / Received before / Receiving now, complete tick), Part received tile and filter, Mark complete button
- `purchaseorder/indexforlocation.php`, `purchaseorder/js/location_transfer.js` – Record Stock Use, quantity on the way
- `purchaseorder/modal/purchase_modal.php` – System Generated PO Demand: order from demand rows with item + seed id
- `purchaseorder/view_system_demand.php` – shows need / stock / on order
- `purchaseorder/inventory_itemmaster.php`, `purchaseorder/uom_master.php`, `purchaseorder/view_realtime_stock.php`, `purchaseorder/generate_po_pdf.php` – login check (item master also keeps unit ids)
- `krf-orderandsales/functions/orders_functions.php` – only `processInventoryAlertsAndPO` (demand = need − stock − already on order; "Ordered" rows are never reset)
- `krf-orderandsales/modal/purchase_modal.php` – now only loads `purchaseorder/modal/purchase_modal.php`

Deleted (old one-time setup / debug scripts, opened without login):
- `purchaseorder/`: `view_system_demand - Copy.php`, `setup_schema.php`, `setup_schema_v2.php`, `setup_schema_locations.php`,
  `setup_schema_transfer.php`, `check_cats.php`, `error_log`, `add_seed_id_to_item_master.sql`, `create_item_units_table.sql`,
  `create_receipt_tables.sql`, `create_transfer_tables.sql`, `fix_category_id_type.sql`, `purchase_item_master.sql`,
  `update_item_master.sql`, `update_item_master_v3.sql`, `update_po_items_table.sql`
- root: `describe_log.php`, `describe_po_items.php`, `setup_po_v4.php`, `create_item_units.php`, `create_po_item_table.php`,
  `fix_cat_type.php`, `setup_receipts.php`, `update_po_items.php`, `update_po_item_table.php`

## After upload

Transfers that were dispatched but never received stay "On the way" until someone opens the transfer at the
receiving location and clicks Receive (local: 6 such transfers).

## Code that goes with 03 + 04 (Tally-style item, units, GST, receiving)

New:
- `purchaseorder/item_functions.php` – save item (one rule set for both pages), units / decimals helpers, opening stock per location
- `purchaseorder/partials/item_form_modal.php` – the one item form (used by the order page and the Item Master page)
- `purchaseorder/js/item_form.js` – item form logic (base + alternate unit "1 BOX = 10 NOS", GST taxability + one rate, opening stock rows)

Changed:
- `purchaseorder/po_common.php` – GST split by state (company GSTIN 22… → vendor in another state = IGST, else CGST + SGST), `po_fmt_qty`
- `purchaseorder/po_functions.php` – order line: unit and conversion taken from the item master, base quantity, decimals check, GST split from the vendor; order view shows the line unit
- `purchaseorder/po_functions_v2.php` – receive: stock gets qty × the line's conversion (base unit), batch / expiry required when the item keeps them, GST split from the vendor; stock list returns reorder level
- `purchaseorder/ajax_po.php` – item list (conversion / GST checks), item save, vendor list with GST state, order and bill views with units / batch / expiry, opening stock shown as OPENING in history, "Below reorder level" in the stock list
- `purchaseorder/index.php` – new order line (Item | Unit | Quantity | Rate per unit | GST %), receive screen (unit, "= N added to stock", batch / expiry), shared item form
- `purchaseorder/inventory_itemmaster.php` – shared item form, filters "Conversion missing" / "GST not set"
- `purchaseorder/uom_master.php` – **now edits the karjeefarm unit table** (it used krf_accounting's copy, which items never read); GST unit code, "Use for stock items"; a unit used by items cannot be renamed, switched off or deleted
- `purchaseorder/view_realtime_stock.php` – switch "Only items below reorder level"
- `purchaseorder/generate_po_pdf.php` – shows the line unit and "1 BOX = 10 NOS"

## After upload (03 + 04)

- Items whose alternate unit has no conversion yet ("1 BOX = ? NOS"): use the Item Master filter **Conversion missing**
  (local: 177). Until it is filled these items can be ordered in the base unit only.
- Items with GST not set: filter **GST not set** (local: 506, mostly seeds). Choose Taxable / Exempt / Nil Rated.
- Check by hand: SAMARTH and Nunhems Tomato Power Up had two pack rows without a size (not split);
  "Self adhesive tape 48mm…" and "Silicon grafting clips…" have a purchase rate that looks like a per-box rate
  (the rate is now per base unit).
- `krf_accounting.inventory_uom_master` is no longer used by any page (it was an untouched auto-made copy).

## Code that goes with 05 + 06 (Seed / Item category, seed packs)

Rules: in a **Seed** category every item is a pack of one seed (seed_master); in an **Item** category no item
has a seed. One seed = one Seed Master row, each pack size = one item. In Inventory -> Item Master a new seed is
made with "+ New seed" (Seed category, crop), saved together with its first pack (main pack). The **main pack** of a
seed gives seed_master its seeds per packet / weight (what the demand calculation uses) when the pack is saved.

The Orders module Seed Master is **not changed** (user's choice for now, 2026-12-07): seedmaster_review.php,
addNewSeed.php, seed_modal.php, seed_functions.php and import_seed_excel.php stay as they are on live. A seed added
there gets its pack when a demand order needs it (Seed categories only). Seed Master still shows every category,
writes weight / count only to the seed, does not rename / move / deactivate packs, and its delete does not check
for packs.

New:
- `purchaseorder/seed_link.php` – category type, make a seed, make its main pack, copy main pack values to the seed
  (also holds helpers for linking Seed Master later; not used for now)

Changed:
- `purchaseorder/item_functions.php` – item save: Seed category needs a seed (existing or new, made in the same save),
  Item category never has one, a seed pack cannot move to an Item category, empty name = "<seed> - <pack size>",
  packet weight, main pack
- `purchaseorder/po_common.php` – loads seed_link.php; `po_item_for_seed`: main pack first; makes a pack (same as Seed
  Master, name "<seed> - <weight> g") only for a seed in a Seed category
- `purchaseorder/ajax_po.php` – categories with type, new category needs a type (and gets a free code), `set_cat_type`
  (only when everything fits), `list_seeds`, `get_seed`, `list_seed_vendors`, item details with seed + packs,
  item list with seed / main pack badge and filter "Seed not linked", delete / activate rules for seed packs
- `purchaseorder/partials/item_form_modal.php`, `purchaseorder/js/item_form.js` – type badge + "change type",
  seed picker / new seed fields, seeds per packet, packet weight, main pack; new seed packs start as PKT, GST Exempt,
  HSN 1209, batch + expiry kept; category quick-add asks Seed or Item
- `purchaseorder/inventory_itemmaster.php` – filter "Seed not linked (Seed category)"
- `purchaseorder/modal/purchase_modal.php` – clearer message when a demand seed cannot get a pack
- No file in `krf-orderandsales/` is part of this change.

## After upload (05 + 06)

- Items in a Seed category that have no seed (local: 33): Item Master filter **Seed not linked**. Edit each one and
  choose its seed, or "+ New seed" to make one from it.
- Main packs whose seeds per packet / weight differ from the seed (06 lists them; local: 16): check in Item Master.
  Saving the main pack copies its values to the seed (blank values leave the seed as it is). A weight / count
  changed in Seed Master stays on the seed only, until the main pack is saved again in Item Master.
- Seed "Other" (#284, category "other" = Item category) has no pack any more; the product "Box Packing" uses it.
  A demand order for it now stops with a clear message instead of making a pack.

