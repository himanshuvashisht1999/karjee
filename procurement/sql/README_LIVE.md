# Procurement: database changes for the LIVE server

Every database change made on the local copy for the Procurement module is saved
here as a numbered `.sql` file, so the same change can be made on live.

The files never use fixed row ids, and are safe to run twice
(`CREATE TABLE IF NOT EXISTS`, `INSERT IGNORE`, rows found by conditions).

## Rule for new changes

Any new database change (a table, a column, a data fix, a menu row) gets a new
numbered file in this folder **before** it is run on local, and a line in the
table below.

## How to run a file

Every file starts with a `USE` line that picks the right **live** database, so no
database name is needed on the command line:

* data files (01, 04, 07, 09, 10, 11, 13, 15, 17, 18, 20): `USE karjeefarm;`  (connection.php `db_krf`)
* menu files (02, 03, 05, 06, 08, 12, 14, 16, 19): `USE dbauthorization;`  (connection.php `db_auth`)

Use the mysql client **without `--force`**, so a file stops at the first error.

```bash
mysql -h <live-host> -u <user> -p < 01_create_procurement_tables.sql
```

In phpMyAdmin, open the SQL tab and paste the whole file; the `USE` line switches to the right database.

MySQL Workbench: every file turns **safe update mode** off for itself (`SET SQL_SAFE_UPDATES = 0`)
and back to what it was at the end, because rows are found by conditions, not fixed ids
(otherwise Workbench stops with Error 1175). Run each file with "Execute all" (the plain lightning button).

On the **local** copy the auth database is `dbauthorization_karjee`, so change the `USE` line
in a menu file before running it locally.

## Run order on live

| # | File | Database | When | What it does |
|---|------|----------|------|--------------|
| 1 | `01_create_procurement_tables.sql` | karjeefarm | before the code is deployed | Creates the 9 `proc_*` tables: vendor profile, document number series, PO, PO items, GRN, GRN items, return, return items, history. No existing table is changed. |
| 2 | `02_menu_procurement.sql` | **auth DB**: `dbauthorization` on live (`dbauthorization_karjee` locally; see `connection.php`, `db_auth`) | after the code | Adds the sidebar group **Procurement** (placed with Inventory Management System, copied from that group) and its 7 pages: Purchase Orders, Goods Receipt (GRN), Purchase Returns, Vendor Master, Item Master, Categories, Units (UOM). New groupid / moduleids = highest on that server + 1. Admin (role 0) sees them at once; other users need them ticked in User Login Management. Run on local 2026-11-21. |
| 3 | `03_menu_seed_requirement.sql` | **auth DB** (as 2) | after 2 | Adds "Seed Requirement" as the first page of the Procurement group. Run on local 2026-11-21. |
| 4 | `04_create_issue_tables.sql` | karjeefarm | before the code | Creates `proc_issue` and `proc_issue_items` (Stock Issue). No existing table is changed. Run on local 2026-11-21. |
| 5 | `05_menu_stock_issue.sql` | **auth DB** (as 2) | after 2 and the code | Adds "Stock Issue" to the Procurement group. Run on local 2026-11-21. |
| 7 | `07_create_settings.sql` | karjeefarm | before the code | Creates `proc_settings` (key/value). Only row used: `seed_sync_on`. The `seed_sync_on` row is **no longer used** (since 2026-11-21 the seed records are always kept in step). On the first page load after deploy, every active seed in Seed Master gets its hidden stock record (unit PKT); an old seed item that still holds stock is taken over when its name clearly matches the seed; Seed Master names/categories are copied onto seed items. Take a backup of `inventory_purchase_item_master` first. Run on local 2026-11-21. |
| 6 | `06_rename_menu.sql` | **auth DB** (as 2) | after 2, 3 and 5 | Renames the sidebar pages to plain names (Goods Received, Returns to Vendor, Stock Given to Staff, Vendors, Items, Units) and sets their order. Found by page path. Run on local 2026-11-21. |
| 8 | `08_menu_stock.sql` | **auth DB** (as 2) | after 6 and the code | Adds the **Stock** page as the first page of the Procurement group and sets the order of all its pages. Run on local 2026-11-21. |
| 9 | `09_po_order_type.sql` | karjeefarm | **before** the new code | Adds `proc_po.order_type` (`SEED` / `ITEM`): every purchase order is a seed order or an item order, and its lines must match. Existing orders whose lines are all seeds become `SEED`. Run on local 2026-11-21. |
| 10 | `10_stock_three_decimals.sql` | karjeefarm | before the new code | Widens `inventory_stock_location.quantity` and `inventory_transactions_log.qty_change` from 2 to 3 decimals, so 0.333 KG is not rounded to 0.33 (which made giving out or cancelling it fail). Existing values unchanged. Run on local 2026-11-21. |
| 11 | `11_issue_line_sowing.sql` | karjeefarm | before the new code | Adds `proc_issue_items.stockorder_no` and `sowingschedulid`: one slip can give seeds for several sowings, each line keeps its batch and sowing line. Old slip lines are filled from their slip. Run on local 2026-11-22. |
| 12 | `12_menu_sowing_give.sql` | **auth DB** (as 2) | after 11 and the code | Adds the **Give Seeds for Sowing** page after Seed Requirement and sets the order of all Procurement pages. Run on local 2026-11-22. |
| 13 | `13_issue_line_store.sql` | karjeefarm | before the new code | Adds `proc_issue_items.location_id`: one give makes ONE slip even when items come from several stores; each line keeps its store (giving back and cancelling use it). Old slip lines get their slip`s store. Run on local 2026-11-22. |
| 14 | `14_menu_order.sql` | **auth DB** (as 2) | after 12 | Sidebar order: Stock Given to Staff right after Give Seeds for Sowing. Run on local 2026-11-22. |
| 15 | `15_issue_give_at.sql` | karjeefarm | before the new code | Adds `to_location_id` ("Give at": where given seeds / items are used) to `proc_issue` and `proc_issue_items`. Old slips stay empty. Run on local 2026-11-23. |
| 16 | `16_menu_issue_names.sql` | **auth DB** (as 2) | with the new code | Renames two sidebar pages to clearer names: **Issue Seeds for Sowing** (was Give Seeds for Sowing) and **Stock Issued to Staff** (was Stock Given to Staff). Found by page path. Run on local 2026-11-26. |
| 17 | `17_grn_remark_discount.sql` | karjeefarm | **before** the new code | Goods Received: adds `proc_grn_items.remark` (note per item) and `proc_grn_items.discount_amount` (the line's share of the receipt discount), and on `proc_grn` adds `subtotal`, `discount_type` (PCT / AMT), `discount_value`, `discount_amount`. Receipt value = subtotal - discount. Old receipts get subtotal = their value, no discount. Run on local 2026-12-02. |
| 18 | `18_hsn_master.sql` | karjeefarm | **before** the new code | Creates `proc_hsn` (HSN code, description, GST rate, status) and adds `inventory_purchase_item_master.hsn_id`. Copies in every valid HSN code already on items / categories (GST rate 0 unless the items had one) and links items to it. The old item columns `hsn_code`, `tax_percent`, `cgst`, `sgst`, `igst` are kept filled from the HSN. Run on local 2026-12-02. |
| 19 | `19_menu_hsn_master.sql` | **auth DB** (as 2) | after 18 and the code | Adds the **HSN Master** page after Items and sets the order of Items, HSN Master, Categories, Units. Run on local 2026-12-02. |
| 20 | `20_grn_return_tax.sql` | karjeefarm | **before** the new code | GST on Goods Received and Returns: adds `tax_type`, `cgst_amount`, `sgst_amount`, `igst_amount`, `round_off` to `proc_grn`; `hsn_code` + CGST/SGST/IGST amounts to `proc_grn_items` and `proc_return_items`; CGST/SGST/IGST amounts to `proc_return`. Old receipts get their order's tax type. Run on local 2026-12-02. |

## What the module reads and writes outside its own tables

| Table | Database | Use |
|---|---|---|
| `supplier_authorizedperson` | krf_accounting | Vendor list. Vendor master **inserts and updates** rows here (same as the old purchaseorder module). |
| `tbl_payto_master` | krf_accounting | Accounts payee. A new vendor gets a payee row (`paytoid = sno`) unless one with the same name exists or an existing payee is picked. Edit updates name, bank and contact fields. |
| `inventory_purchase_item_master` | karjeefarm | Item master page **inserts and updates** items (never deletes; Inactive instead). GST is saved as `tax_percent` = `igst` = rate, `cgst` = `sgst` = half. |
| `inventory_purchase_item_units` | karjeefarm | Pack sizes. Updated **in place**; a removed pack becomes `Inactive` (the old module deletes and re-inserts them). |
| `inventory_uom_master` | karjeefarm | Units page inserts and updates. The code of a unit that items use cannot be changed. |
| `plant_category_master`, `plant_subcategory_master` | karjeefarm | Categories page inserts and updates. Also used by the plant/seed masters, so nothing is deleted. |
| `seed_master` | karjeefarm | Links a Seed / Rootstock item to its seed. The Seed Requirement page **updates `CountPerPackate`** (seeds per packet) when the user sets it, and its "Create item" button inserts an item (PKT, GST 0) linked by `seed_id`. |
| `krf_polyhouse_sowingschedule`, `krf_polyhouse_sowingplant_details`, `krf_production_stockorder`, `krf_client_master` | karjeefarm | Read only: the Seed Requirement register (seeds still to sow = sowing qty − tray cavities already sown; client C00001 = open stock). |
| `hrm_AttendanceLocationMaster` | hrmplus | Locations (read only). |
| `tbl_project_master` | krf_accounting | Read only: company name and address printed on the PO. |
| `inventory_stock_location`, `inventory_transactions_log` | karjeefarm | Stock, shared with the old module. Key: `seed_id` column = item_id (same as the old receive). GRN adds the accepted qty in the item's stock unit (`reference_type` `PROC_GRN`, `reference_id` = grn_id); cancelling a GRN takes it out (`PROC_GRN_CANCEL`) and is refused if the stock is no longer there or goods were returned. A purchase return takes stock out of the GRN's location (`PROC_RETURN`, `reference_id` = return_id); cancelling it puts it back (`PROC_RETURN_CANCEL`). Stock Issue and Give Seeds for Sowing take stock out (`PROC_ISSUE`, `reference_id` = issue_id), unused stock given back adds it (`PROC_ISSUE_RETURN`), cancelling puts back what is still with the person (`PROC_ISSUE_CANCEL`). The Stock page only reads these two tables. A GRN may accept more than ordered (the PO line's `received_qty` can go above `qty`); a GRN with "mark completed" sets the PO to `Closed` (shown as Completed). |
| `hrm_employeesmaster` | hrmplus | Read only: the person stock is issued to (Active employees, key `EmployeeID`). |

## Settings in code

`procurement/functions/proc_functions.php`: `PROC_COMPANY_STATE_CODE = '22'` (Chhattisgarh). The database
has no company GST number or state, so this decides CGST+SGST (vendor in the same state) or IGST.

## Known data issue (not changed by this module)

`supplier_authorizedperson.mobileno` is `INT(11)`, so a 10 digit mobile number is
cut to `2147483647` or saved as `0`. The Procurement module does not write that
column; it keeps the mobile in `tbl_payto_master.mobileno` (VARCHAR) and
`proc_vendor_profile.mobile`.
