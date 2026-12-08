# Excel Order Check: database changes for the LIVE server

Report > **Excel Order Check** (`report/excel_order_check/`) checks the client's own Excel order list
("Karjee Farm Total Order List") against the orders in the software. It opens on bookings from 17-08-2026
(the first order in the software) to today and lists the Excel order lines that are **not in the software**,
and the ones found with a **difference** (cancelled in the software, other plants, variety, grafted / normal,
phone number). Upload a new Excel with the "Upload new Excel" button: it replaces the last one.

It reads the software orders with `sor_load_orders()` from `report/sales_orders/functions/sales_orders_functions.php`
(Sales Orders report) and `os_products()` / `os_live_row()` from `report/functions/stock_functions.php`,
so deploy those folders too. It needs `SimpleXLSX.php` in the app root (already there).

Files never use fixed row ids and are safe to run twice.

## How to run

* MySQL Workbench: "Execute all" (Ctrl+Shift+Enter) with no text selected.
* `02_menu_...`: `USE dbauthorization;` (live auth database). On the local copy change it to `dbauthorization_karjee`.

## Run order on live

| # | File | Database | When | What it does |
|---|------|----------|------|--------------|
| 01 | `01_excel_order_tables.sql` | karjeefarm | before the page is used | Creates `krf_excel_order_import` and `krf_excel_order_rows` (empty) |
| 02 | `02_menu_excel_order_check.sql` | dbauthorization | after `report/excel_order_check/`, `report/sales_orders/` and `report/functions/` are deployed | Adds "Excel Order Check" to the Report menu |

After both: open the page and upload the client's Excel once ("Upload new Excel").

Done on the local copy (karjeefarm / dbauthorization_karjee) on 2026-12-07; the client file
"Karjee Farm Total Order List 08-25 (4).xlsx" was imported locally (9,277 lines).
