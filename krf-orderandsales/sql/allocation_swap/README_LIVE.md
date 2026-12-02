# Allocation swap (Deallocate & Swap) — run on live in this order

| # | File | DB | What |
|---|------|----|------|
| 01 | 01_create_krf_allocation_history.sql | karjeefarm | New table `krf_allocation_history` (history of each deallocate/swap). Safe to run twice. |
| 02 | 02_add_soi_id_to_consumed.sql | karjeefarm | Column `krf_productionorder_consumed.soi_id` (+ index) = the order line the allocation belongs to. Skips if it already exists. |
| 03 | 03_backfill_consumed_soi_id.sql | karjeefarm | Fills `soi_id` for open rows where the line is certain (one line of that product, or one line with that batch). Ends with a list of rows it could not decide. Safe to run again. |
| 04 | 04_fix_kfps01581_bed_dispatch.sql | karjeefarm | Data fix for KF-PS-01581: puts 23 wrongly dispatched trays of Bed-20 (RSO-20121-002) back to Readytosale and dispatches the 23 allocated trays of Bed-18 (RSO-20261122-002). Safe to run again (2nd run changes 0 rows). |
| 05 | 05_fix_autoload_wrong_bed_3_orders.sql | karjeefarm | Same data fix for KF-PS-01566 (12 trays RSO-34618 PH2 → RSO-090800 PH3 Bed-28), KF-PS-01655 (5 trays RSO-5216545 → RSO-PH3GRFB1 Bed-1), KF-PS-01199 (2 extra RSO-46616 + 2 RSO-KFP2535 trays put back). Check the "Preview" result tab. Safe to run again. |

### Invoice auto-load now takes trays bed by bed (added 2026-12-02)
When the final bill is made, RSO/SO trays are marked Loaded automatically. Before, it took trays from all the order's batches by lowest tray id, so a multi-batch / swapped order could take every tray from one bed (KF-PS-01581: all 32 from Bed-20 instead of 9 from Bed-20 + 23 from Bed-18).
- Now it reads the order's open `krf_readystock_allocation` rows (same product) and takes exactly `tray_count` trays from each allocated batch + polyhouse + bed (minus trays already loaded there for the order). Old batch-wide pick is used only when the order has no bed-wise allocation.
- File: `krf-orderandsales/modal/finaldispatch_modal.php` (`autoLoadPickTraysByAllocatedBeds`, `autoMarkRsoTraysAsLoaded`).
- Upload the file, then run **04** on live.

### Order line link on consumed rows (added 2026-12-02)
One order (psono) can have the same product on 2+ lines with different delivery dates. The consumed table could not tell which line a row belongs to, so Save Allocation of one line could close the other line's allocation.
- Run **02**, then **03**, before uploading the new files.
- Save Allocation (multi-batch, single, Order B), Deallocate swap and the reschedule split now fill `soi_id`. Save Allocation only closes or updates rows of **its own line** (an unlinked row counts only when the order has one line of that product).
- Rows 03 could not decide: open `krf-orderandsales/allocation_tray_fix.php`, section "Allocations not linked to an order line", pick the line, click Link.
- Files: `functions/allocation_swap_functions.php`, `modal/finaldispatch_modal.php`, `allocation_tray_fix.php`.

Run in MySQL Workbench with Ctrl+Shift+Enter and no text selected.
Run 01 **before** uploading the new `finaldispatch_modal.php` / `timetable_finaldispatch.php`.

## Files to upload with this change
- `krf-orderandsales/functions/allocation_swap_functions.php` (new)
- `krf-orderandsales/modal/finaldispatch_modal.php`
- `krf-orderandsales/timetable_finaldispatch.php`

## What it does
Allocate screen → "Allocated Orders (n)" on a batch → **Deallocate** (admin, role 0–2).
Order B gives N plants of that batch to the order being allocated (A) and gets the same N from other batch(es) at once.
Everything is saved together with **Save Allocation** (one transaction).

Rows written:
- `krf_productionorder_consumed`: B's old row closed (`tedit='1'`, `confirmstatus='deallocated'`); new rows for B's remainder on the batch and for each replacement batch (`allocated_stockorderno` / `allocated_psono` = replacement batch and its order); A's row with `allocated_psono` = B's order.
- `krf_readystock_allocation`: only if B already had bed rows for that batch (closed + re-added with fewer plants, plus replacement rows).
- `krf_allocation_history`: KEEP / REPLACE / DEALLOCATE rows with one swap number.

Also changed: on every Save Allocation, `allocated_psono` is now the order the batch was produced for (looked up from `krf_production_stockorder`), not the order being allocated.

## Remove extra allocation (added 2026-11-30)
In the same "Allocated Orders" popup, a row the order no longer needs shows **Extra: <why>** and a red **Remove** button (admin).
Extra = order cancelled, OR the product is cancelled / qty 0 in the order, OR the order's other rows for that product already cover its quantity.
Only open rows (pending/allocated, nothing dispatched). Saved at once (action `RemoveExtraAllocation`):
- `krf_productionorder_consumed`: row gets `tedit='1'`, `confirmstatus='cancelled'`, `status='Cancelled'`, reason in `teditremark`.
- `krf_readystock_allocation`: open bed rows of the same order + product + batch closed.
- `krf_allocation_history`: one REMOVE row.
No extra SQL file needed (uses the table from 01).
