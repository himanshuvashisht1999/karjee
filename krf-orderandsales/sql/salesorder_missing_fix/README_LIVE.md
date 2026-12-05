# Paid orders without a Sales Order: run on live

| # | File | DB | What |
|---|------|----|------|
| 01 | 01_create_missing_sales_orders.sql | karjeefarm | Creates the missing Sales Order (header + items + totals) for every provisional order that is `Confirmed`, has a **verified** payment and has no `krf_sales_order` row. Links freight and consumed rows to the new number. New numbers: KF-CS-10001, 10002, ... Ends with ROLLBACK (preview); change to COMMIT to save. Safe to run twice (2nd run finds 0 orders). Undo info in `bk_somissing_targets`, `bk_somissing_freight`, `bk_somissing_consumed`. |

| 02 | 02_backfill_consumed_sono.sql | karjeefarm | Fills the blank `sono` on `krf_productionorder_consumed` rows whose order has a Sales Order (about 2,086 rows on 04-Dec-2026, all statuses incl. cancelled). Only blank values are changed. Ends with ROLLBACK (preview); change to COMMIT to save. Safe to run twice. Old values kept in `bk_consumed_sono_backfill` (undo query in the file header). **Run after 01.** |

Run in MySQL Workbench with Ctrl+Shift+Enter and no text selected.

## Why consumed rows had a blank sono (fixed 2026-12-04)
The consumed row is inserted when the provisional order is saved, before any Sales Order exists, so `sono` starts blank. Creating the Sales Order never wrote it back, and most allocation / loading / dispatch steps update the row without writing `sono` (only three allocation paths in finaldispatch_modal.php do). Screens still worked because they also match consumed rows by `psono`.
Code fix: `createSalesOrderFromProvisional()` writes `sono` on the order's consumed rows, and `krf_provisional_sale_order_edit/module_order/edit_order_update_helpers.php` (order edit) writes it on new and kept rows. File 02 fills the old rows.

On 04-Dec-2026 it finds 7 orders: KF-PS-02219, 02227, 02228, 02234, 02253, 02255, 02273.

## Why it happened (fixed 2026-12-04)
- The Sales Order number was `'KF-CS-' . rand(0, 9999)` with no check. `krf_sales_order.sono` is UNIQUE and 2,261 of the 10,000 numbers were used, so about 1 in 4-5 conversions picked a used number and the INSERT failed.
- The error was ignored: the code checked `affected_rows == 0`, but a failed INSERT gives -1. The conversion ran only inside the WhatsApp function, whose result was not checked, so the screen still said "Payment verified successfully" and the client got the Provisional PDF instead of the Invoice.
- It happened all through November too, rising with the number of used numbers (about 9% in early Nov, 21% late Nov). Those orders were repaired in bulk (04-Nov, 18-Nov, 26-Nov, 01-Dec), which is why only 3 and 4 Dec were still visible.

## Code fix (upload these files first, then run 01)
- `krf-orderandsales/functions/sono_generator.php` (NEW): `generateUniqueSalesOrderNo()` gives sequential 5+ digit numbers (KF-CS-10001 ...); `soStmtExecute()` reports errors the same way whether mysqli throws or not.
- `krf-orderandsales/functions/orders_functions.php`: `createSalesOrderFromProvisional()` uses the new number, retries on a duplicate number, checks every statement, rolls back on any error and returns the real reason. It no longer sets cancelled consumed rows to Confirmed, and fills `sono` on the consumed rows.
- `krf-orderandsales/modal/payment_verification_modal.php`: Verify (single), Batch Verify and Re-verify create the Sales Order directly, before WhatsApp. If it fails, the screen shows a warning with the order number and reason. Re-verify now also creates a missing Sales Order, so staff can repair one order themselves.
- `opensale_booking/ajax/opensale_api.php`: uses the same generator (the old random loop would run forever once all 4-digit numbers were used).
- `krf-orderandsales/modal/finaldispatch_modal.php`: the cleanup on dispatch-invoice edit matched `sono LIKE 'KF-CS-1234%'`, which would also match KF-CS-12345. Now it matches the exact number or `KF-CS-1234-...`.

No table changes.

## Note
`krf_sales_order.status` is an ENUM without `'Confirmed'`, so new Sales Orders get status `''` (blank). That is how the app has always behaved (59 such orders since 03-Dec), so the script keeps it. The script switches its own session to the app's SQL mode, because in Workbench's strict mode that INSERT would fail.
