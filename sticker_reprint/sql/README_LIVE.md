# Missing Sticker Reprint: database changes for the LIVE server

Page: `sticker_reprint/index.php` (menu: Sowing & Germination Modules > Missing Sticker Reprint).

This page reprints the sticker of a tray whose sticker got lost or was printed twice. You enter a
production order (or scan a tray code), and it lists the sown trays that **never reached the polyhouse**:

* One sowing tray = one row in `krf_polyhouse_sowingplant_details` with a unique code
  (checked 2 Dec 2026: no duplicate codes).
* A tray is missing when the order already has rows in `krf_polyhouse_plant_details`, but this tray's
  code has no polyhouse row for the same order. The check is **code by code**, not by count.
* Sowing trays with status `UnConfirmSowing`, `Removed` or `Dead`, or with `tedit` filled, are not counted.
* Polyhouse codes that are not sown trays of the order are ignored (only sowing vs polyhouse is compared).
* The page opens with the list of orders (filter by order / seed and sowing date); click one to see its trays.
* The old "Bed not verified" option was removed on 2 Dec 2026.

Reprinted stickers look exactly like the first print (same TSPL as the sowing "Print QR").
Every reprint is saved in the new table `krf_qr_reprint_log` (`stage` = "Not in polyhouse: <sowing status>").
The page changes **no** tray data. The 2 Dec 2026 change needs **no** database change.

## Duplicate Tray QR page (2 Dec 2026)

`sticker_reprint/duplicate_qr.php` is **not in the menu** (open it by URL). It lists every
`krf_polyhouse_plant_details` row whose tray code (`barcode`) is saved more than once, grouped by code.
It is read only and needs **no** database change.

## How to run

* MySQL Workbench: run with "Execute all" (Ctrl+Shift+Enter) with no text selected.
* The menu file uses `USE dbauthorization;` (live auth database). On the local copy the auth
  database is `dbauthorization_karjee`.

## Run order on live

| # | File | Database | When | What it does |
|---|------|----------|------|--------------|
| 01 | `01_create_reprint_log.sql` | karjeefarm | before or with the code deploy | Creates the table `krf_qr_reprint_log` (new table only) |
| 02 | `02_menu_sticker_reprint.sql` | dbauthorization | after the `sticker_reprint/` folder is deployed | Adds "Missing Sticker Reprint" to the Sowing & Germination Modules menu |

Both files are safe to run twice and use no fixed row ids.

Done on the local copy on 27 Nov 2026 (01 in `karjeefarm`, 02 in `dbauthorization_karjee`).
