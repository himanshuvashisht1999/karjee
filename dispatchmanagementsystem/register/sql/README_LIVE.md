# Dispatch Register: database changes for the LIVE server

Dispatch Management > **Dispatch Register** (`dispatchmanagementsystem/register/`) shows every order on one page with
how far it has gone (confirmed orders only, provisional left out): To allocate → Allocated, not loaded → In crop loading → Loaded, not gone →
Dispatched. Pick a period (Late, Today, This week, Next week, This month, Next month, All, own dates) and click a step.
One line per crop of an order: delivery date, order, farmer, crop / variety, ordered, allocated, in loading, loaded,
dispatched, pending, step. Grouped by date. Excel and Print.

The page only **reads** data (krf_provisional_sales_order, krf_sales_order(_items), krf_provisional_sales_order_items,
sales_invoice(_items), krf_readystock_allocation, krf_polyhouse_plant_details). It uses `os_products()` from
`report/functions/stock_functions.php`, so deploy that folder too. No table or data change in `karjeefarm`. Only the
menu changes. Safe to run twice.

## How to run

* `USE dbauthorization;` (live auth database). On the local copy change it to `dbauthorization_karjee`.
* MySQL Workbench: "Execute all" (Ctrl+Shift+Enter) with no text selected.

## Run order on live

| # | File | Database | When | What it does |
|---|------|----------|------|--------------|
| 01 | `01_menu_dispatch_register.sql` | dbauthorization | after `dispatchmanagementsystem/register/` is deployed | Adds "Dispatch Register" to the Dispatch Management menu |

Done on the local copy (dbauthorization_karjee) on 2026-12-14.
