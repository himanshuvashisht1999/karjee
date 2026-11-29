# Missing Sticker Reprint: database changes for the LIVE server

Page: `sticker_reprint/index.php` (menu: Sowing & Germination Modules > Missing Sticker Reprint).

This page reprints the sticker of a tray whose sticker got lost or was printed twice. You enter a
production order (or scan a tray code), and it lists the codes that were printed but never scanned:

* **Not sent from sowing**: sowing tray still in status `Sowing`
* **Bed not verified**: polyhouse tray in status `Polyhouse` whose bed verification is not done

Reprinted stickers look exactly like the first print (same TSPL as the sowing "Print QR").
Every reprint is saved in the new table `krf_qr_reprint_log`. The page changes **no** tray data.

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
