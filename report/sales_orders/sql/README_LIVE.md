# Sales Orders report: database changes for the LIVE server

Report > **Sales Orders** (`report/sales_orders/`) lists every booked order with all statuses (Draft, Pending
approval, Emergency sowing, Confirmed, Allocated, Loading, Part dispatched, Dispatched, Cancelled), one line per
crop + variety: booking date, order no., farmer, phone, crop, variety, total order, expected delivery date,
amount and status. It opens on the last 1 month of bookings; filters: booking dates, farmer, status, crop,
variety, search. It uses `os_products()` and `os_live_row()` from `report/functions/stock_functions.php`, so
deploy that folder too.

The page only **reads** data. It adds no tables and changes no data in `karjeefarm`. Only the menu changes.
Files never use fixed row ids and are safe to run twice.

## How to run

* `USE dbauthorization;` (live auth database). On the local copy change it to `dbauthorization_karjee`.
* MySQL Workbench: "Execute all" (Ctrl+Shift+Enter) with no text selected.

## Run order on live

| # | File | Database | When | What it does |
|---|------|----------|------|--------------|
| 01 | `01_menu_sales_orders.sql` | dbauthorization | after `report/sales_orders/` and `report/functions/` are deployed | Adds "Sales Orders" to the Report menu |

Done on the local copy (dbauthorization_karjee) on 2026-12-07.
