# Deleted product comes back on confirm: run on live

| # | File | DB | What |
|---|------|----|------|
| 01 | 01_fix_deleted_lines_and_totals.sql | karjeefarm | 1) Deleted provisional lines (`tedit` filled) that show `Confirmed` -> `cancelled` again. 2) Sales order totals that include cancelled lines -> sum of live lines (only not dispatch-invoiced, not Cancelled orders whose total is exactly the sum of all lines). 3) LISTS production orders of deleted lines that are `Confirmed` again (not changed: sowing has started on them; check them by hand). Ends with ROLLBACK (preview); change to COMMIT to save. Safe to run twice. Old values in `bk_dlfix_prov_items`, `bk_dlfix_so_totals` (undo query at the end of the file). **Run after the code is uploaded.** |

Run in MySQL Workbench with Ctrl+Shift+Enter and no text selected.

Local copy of 07-Dec-2026: 21 deleted lines shown Confirmed (16 orders), 19 sales order totals too high by Rs 95,009.45 in all, 6 production orders to check (all already sown). Orders made after 07-Dec (e.g. KF-PS-02536 / KF-CS-10268) will be in the live preview.

## Why it happened (fixed 2026-12-12)
A product deleted from a provisional order is kept in `krf_provisional_sales_order_items` with `tedit` filled and status `cancelled` (its amount is kept so Order Undo can restore it). When the order was confirmed, `createSalesOrderFromProvisional()`:
- copied every provisional line to `krf_sales_order_items`, the deleted one too;
- set `krf_sales_order.total_amount` / `grand_total` to the sum of all lines, so the Sales Order PDF showed 3 lines worth Rs 1,70,000 but Subtotal Rs 2,20,000;
- set every provisional line to `Confirmed`, so the deleted product showed Confirmed again;
- set every production order of the order to `Confirmed`, also one set to `remove` when its line was deleted.

## Code fix (upload first)
- `krf-orderandsales/functions/orders_functions.php`: `createSalesOrderFromProvisional()` uses only live lines (no `tedit`, not cancelled) for the check, the copy and the Confirmed status; the total sums only lines that are not cancelled; a production order is set Confirmed only if it is not removed / cancelled and not used only by deleted lines. An order whose lines are all deleted is refused with a clear message.
- `opensale_booking/ajax/opensale_api.php`: confirming an open sale booking sets only live lines to Confirmed.

No table changes.
