# Allocation swap (Deallocate & Swap) — run on live in this order

| # | File | DB | What |
|---|------|----|------|
| 01 | 01_create_krf_allocation_history.sql | karjeefarm | New table `krf_allocation_history` (history of each deallocate/swap). Safe to run twice. |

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
