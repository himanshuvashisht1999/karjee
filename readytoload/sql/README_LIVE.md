# Ready to Load – SQL files for live

Database: **karjeefarm**. Run in MySQL Workbench with Ctrl+Shift+Enter (no text selected).
Each file ends with `ROLLBACK`: check the result grids, then change it to `COMMIT` and run again.

| File | What it does | Status |
|---|---|---|
| `01_fix_KF-PS-01454_extra_bed21_trays.sql` | Order KF-PS-01454: undo load of 5 extra Bed-21 trays (RSO-0848080480), close the stale Bed-21 allocation row, set the Bed-27 row (RSO-ph03-bed27) to 3,000 plants / 24 trays, shifting trays = 24. Fixes the "Tray Allocation Mismatch 24 vs 29" popup. | Tested on local (rolled back) 04-Dec-2026. **Not run on live yet.** |

## Why KF-PS-01454 broke (04-Dec-2026)

1. On 21-Nov the order was swapped fully to RSO-ph03-bed27, but the old Bed-21 allocation row stayed with `tedit` empty and status `dispatched`.
2. Invoice save (`krf-orderandsales/modal/finaldispatch_modal.php`, "Update krf_readystock_allocation to 'readytoload'") sets **every non-cancelled** row of the order to `readytoload`, so the old Bed-21 row came back.
3. Auto-load right after (`autoLoadPickTraysByAllocatedBeds`) reads every non-cancelled row, so it also loaded the 5 trays left on Bed-21 → 29 trays loaded for a 24-tray order.

Backup tables made by file 01: `zbk_kfps01454_alloc`, `_ppd`, `_rts`, `_soi`, `_poc` (drop after a few days).
