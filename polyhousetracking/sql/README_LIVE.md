# Polyhouse Tracking: SQL files for live

DB: **karjeefarm**. Run in MySQL Workbench with no text selected (Ctrl+Shift+Enter).

| File | What it does | Status |
|---|---|---|
| 01_fix_tray_location.sql | Fix tray location to match its polyhouse | (earlier) |
| 02_unverify_stockorder_trays.sql | Unverify trays of a stock order | (earlier) |
| 03_check_unverified_trays.sql | Check only, no changes | (earlier) |
| 04_fix_dispatched_trays_still_polyhouse.sql | RSO-8452104403154-P3-Bed-4: 20 trays in Bed-4 (PH 03) moved to Final Dispatch on 28-30 Oct 2026 but status stayed Polyhouse, so Bed-4 showed Occupied 20. Sets status/workingstatus to Final Dispatch, adds tray movement history, backup table `krf_polyhouse_plant_details_bak_04_dispfix`. Ends with ROLLBACK: check STEP 1 (20 rows) and STEP 5 (only Bed-21 = 8, still_wrong = 0), then change to COMMIT. | Tested on local 2026-12-11 (rolled back). **Run on live 2026-12-11 (COMMIT), verified.** |
