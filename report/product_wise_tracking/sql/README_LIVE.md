# Product Wise Tracking: database changes for the LIVE server

Report > **Product Wise Tracking** (`report/product_wise_tracking/`) shows plants available to sell
(not booked for any farmer), crop, variety, batch and bed wise, for grafted and non-grafted plants.
Its calculation lives in `report/functions/stock_functions.php` (shared with Report > Open Stock): deploy that folder too.

Every database change made on the local copy for this module is saved here as a numbered `.sql`
file, so the same change can be made on live. The files never use fixed row ids and are safe to run twice.

The page only **reads** data (production orders, sowing, germination, polyhouse trays, grafting,
allocations). It adds no tables and changes no data in `karjeefarm`. Only the menu changes.

## How to run

* Both files are menu files: `USE dbauthorization;` (live auth database). On the local copy the
  auth database is `dbauthorization_karjee`, so change the `USE` line before running it locally.
* MySQL Workbench: run with "Execute all" (Ctrl+Shift+Enter) with no text selected. Each file turns
  safe update mode off for itself and back on at the end.

## Run order on live

| # | File | Database | When | What it does |
|---|------|----------|------|--------------|
| 01 | `01_menu_product_wise_tracking.sql` | dbauthorization | after the `report/product_wise_tracking/` folder is deployed | Adds "Product Wise Tracking" to the Report menu |
| 02 | `02_menu_hide_user_tracking.sql` | dbauthorization | any time | Hides "Order User Tracking" and "Product User Tracking" from the Report menu (status deactive, can be undone) |
