# Farmer Orders & Dispatch report: database changes for the LIVE server

Report > **Farmer Orders & Dispatch** (`report/farmer_orders/`) shows, per farmer and per order: plants ordered
(sales orders), plants dispatched (dispatched sales invoices) and plants pending (ordered − dispatched).
It uses `os_products()` from `report/functions/stock_functions.php`, so deploy that folder too.

The page only **reads** data. It adds no tables and changes no data in `karjeefarm`. Only the menu changes.
Files never use fixed row ids and are safe to run twice.

## How to run

* `USE dbauthorization;` (live auth database). On the local copy change it to `dbauthorization_karjee`.
* MySQL Workbench: "Execute all" (Ctrl+Shift+Enter) with no text selected.

## Run order on live

| # | File | Database | When | What it does |
|---|------|----------|------|--------------|
| 01 | `01_menu_farmer_orders.sql` | dbauthorization | after `report/farmer_orders/` and `report/functions/` are deployed | Adds "Farmer Orders & Dispatch" to the Report menu |

Done on the local copy (dbauthorization_karjee) on 2026-12-06.
