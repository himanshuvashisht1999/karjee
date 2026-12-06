# Polyhouse Data report: database changes for the LIVE server

Report > **Polyhouse Data** (`report/polyhouse_data/`) shows every tray of `krf_polyhouse_plant_details`, in any
status, by production order: trays, total plants, dispatched (status Final Dispatch) and pending (every other
ticked status). A Tray status filter has every status ticked at first. It uses `os_products()` from
`report/functions/stock_functions.php`, so deploy that folder too.

The page only **reads** data. It adds no tables and changes no data in `karjeefarm`. Only the menu changes.
Files never use fixed row ids and are safe to run twice.

## How to run

* `USE dbauthorization;` (live auth database). On the local copy change it to `dbauthorization_karjee`.
* MySQL Workbench: "Execute all" (Ctrl+Shift+Enter) with no text selected.

## Run order on live

| # | File | Database | When | What it does |
|---|------|----------|------|--------------|
| 01 | `01_menu_polyhouse_data.sql` | dbauthorization | after `report/polyhouse_data/` and `report/functions/` are deployed | Adds "Polyhouse Data" to the Report menu |

Done on the local copy (dbauthorization_karjee) on 2026-12-06.
