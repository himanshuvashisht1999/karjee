# Open Stock report: database changes for the LIVE server

Report > **Open Stock** (`report/open_stock/`) shows, per crop and variety: total plants, farmer
orders (booked, not yet dispatched) and open stock (total − orders). It uses the shared calculation in
`report/functions/stock_functions.php` (also used by Product Wise Tracking), so deploy that folder too.

The page only **reads** data. It adds no tables and changes no data in `karjeefarm`. Only the menu changes.
Files never use fixed row ids and are safe to run twice.

## How to run

* `USE dbauthorization;` (live auth database). On the local copy change it to `dbauthorization_karjee`.
* MySQL Workbench: "Execute all" (Ctrl+Shift+Enter) with no text selected.

## Run order on live

| # | File | Database | When | What it does |
|---|------|----------|------|--------------|
| 01 | `01_menu_open_stock.sql` | dbauthorization | after `report/open_stock/` and `report/functions/` are deployed | Adds "Open Stock" to the Report menu |
