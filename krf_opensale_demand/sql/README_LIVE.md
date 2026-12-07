# Open Sale Demand (module `krf_opensale_demand/`): database changes for the LIVE server

Every database change made on the local copy for Open Sale Demand is saved here as a numbered `.sql` file,
so the same change can be made on live. The files never use fixed row ids and are safe to run twice.

* data files: `USE karjeefarm;` (connection.php `db_krf`)
* menu files: `USE dbauthorization;` (connection.php `db_auth`). On the local copy the auth DB is `dbauthorization_karjee`: change the `USE` line before running it locally.

MySQL Workbench: run each file with "Execute all" (Ctrl+Shift+Enter, no text selected).

## Needs the Grafting module code

The pages reuse code of `krf_grafting/` (helpers, vehicle + freight, vehicle trip, styles). Deploy `krf_grafting/` too.

## Location names (2026-12-07, no SQL needed)

Live showed location ids (LOC…) instead of names. The location master is read with the HRM connection (`$hrmconn`,
database `hrmplus`) in `krf_grafting/functions/graft_functions.php` and `graft_poly.php`: upload both, plus
`krf_opensale_demand/ajax/osd_ajax.php`, `js/osd_demands.js` and `demand_list.php`. If names still cannot be read, the
Add demand popup now shows the reason under Location. Demands saved with the id as the location name are corrected
automatically the next time the Open Sale Demand list is opened (no SQL to run).

## Other pages changed for status `OpenSale` (deploy with file 04)

Received trays now have plant status `OpenSale`. These pages count it like `Move for Opensale`, so the plants do not drop out:

* `report/functions/stock_functions.php`: open stock reports (live stock when not sold, dispatched when sold)
* `krf-orderandsales/openstockproduct.php`, `krf-orderandsales/modal/stockverification.php`: moved out of the polyhouse
* `krf_grafting/functions/graft_reports.php`: tray has gone on from the polyhouse
* `polyhousetracking/modal/view.php`, `polyhousetracking/index.php`: new **Open Sale** count next to Move for Opensale

## Run order on live

| # | File | Database | When | What it does |
|---|------|----------|------|--------------|
| 1 | `01_create_opensale_demand.sql` | karjeefarm | before the code | Creates `krf_opensale_demand` (demand: location, polyhouse, product, variety, open sale centre, plants, trays, vehicle trip, Open / Closed / Cancelled), `krf_opensale_demand_bed` (plants and trays taken from each bed, when loaded) and `krf_opensale_demand_loading` (one row per tray moved). No existing table is changed. The status `Move for Opensale` already exists in `krf_polyhouse_plant_details` (the check must show 1). Run on local 2026-12-07. |
| 3 | `03_demand_receiving.sql` | karjeefarm | after 1, **before** the new code | Receiving at the open sale centre. Loading now only **sends** trays (status `Move for Opensale`, not sellable). On **Open Sale Demand** the centre confirms the trays received per bed: received trays go into `krf_opensale_stocks` (status OpenSale, sellable) and their `krf_readytosale_stocks` rows get the centre's location; trays not received are marked lost (`Tray Dead`, reason needed). Adds `state` (Sent / Received / Lost), `receipt_id`, `received_by`, `received_at` to `krf_opensale_demand_loading` and creates `krf_opensale_demand_receipt`. Trays loaded before this file (already in open sale stock) are marked Received. Vehicle trip becomes Delivered when every bed is loaded and received. Run on local 2026-12-07. |
| 4 | `04_received_status_opensale.sql` | karjeefarm | after 3, **before** the new code | Received trays get status `OpenSale` in `krf_polyhouse_plant_details` (`status`, `workingstatus`, `growth_stage`) instead of keeping `Move for Opensale`. Adds `OpenSale` at the end of those columns' value lists where the column is an ENUM and the value is missing (nothing else in the list changes). Trays already received that are still in open sale stock get `OpenSale` too. The last check must show `has_opensale` = 1 for each ENUM column. The code also needs the report changes shipped with it (see below). |
| 5 | `02_menu_opensale_demand.sql` | **auth DB** | after 1 and the code | Adds **Open Sale Demand** (`krf_opensale_demand/demand_list.php`) to the **Dispatch Management** group and **Open Sale Demand Loading** (`krf_opensale_demand/demand_loading.php`) to the **Polyhouse** group. Admin sees them at once; other users need them ticked in User Login Management. Run on local 2026-12-07. |
