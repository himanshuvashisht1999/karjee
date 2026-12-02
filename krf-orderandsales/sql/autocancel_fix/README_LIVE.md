# Wrong auto-cancel of confirmed orders: run on live

| # | File | DB | What |
|---|------|----|------|
| 01 | 01_restore_auto_cancelled_order.sql | karjeefarm | Restores ONE order that "System Auto Cancel" cancelled although it had a sales order or advance payment. Set `@psono` at the top. Ends with ROLLBACK (preview); change to COMMIT to save. Backs up changed rows to `bk_autocancel_*`. Safe to run twice (2nd run changes 0 rows). |

| 02 | 02_restore_all_wrongly_auto_cancelled.sql | karjeefarm | Same restore as 01 for **all** wrongly auto-cancelled orders at once: cancelled by System Auto Cancel AND (advance paid OR sales order made before the cancel + Emergency Sowing approved). The order list is saved in `bk_autocancel_targets`. Ends with ROLLBACK; change to COMMIT to save. Safe to run twice. |

Run in MySQL Workbench with Ctrl+Shift+Enter and no text selected.
Use **02** to fix all orders at once, or **01** for a single order.

## Why orders were cancelled (fixed 2026-12-02)
1. Editing a confirmed order and adding a product with a near sowing date asks for **Emergency Sowing**. Saving sets the status to `Emergency Sowing`.
2. Approving the emergency set the status to **`Draft`**, even for a paid / confirmed order.
3. `autoCancelExpiredDraftOrders` cancels every `Draft` order whose **created_at** is older than 48 hours. It runs on every open of the Provisional Orders page (and by cron). So the order was cancelled the next time anyone opened that page: order, sales order, items, consumed rows, stock orders and sowing schedule.

## Code fix (upload these files first)
- `krf-orderandsales/functions/orders_functions.php`: auto-cancel skips orders with an active sales order or advance payment; the 48h clock starts at the later of creation and emergency approval. New helper `getProvisionalOrderBaseStatus()`.
- `krf-orderandsales/modal/emergencysowing_modal.php`: approval sets `Confirmed` when the order has a sales order or payment, otherwise `Draft`. The WhatsApp message and popup show the real status.
- `krf_provisional_sale_order_edit/module_order/update_edit_order.php`: saving an Emergency Sowing order with the box unticked uses the same rule.

No table changes. Upload the 3 files, then run **02** (or **01** per order).

## How 01 rebuilds values that the auto-cancel overwrote
The auto-cancel did not keep the old values of some columns, so 01 rebuilds them from the order's data:
- consumed `status`: `dispatched` if dispatchedqty > 0, `allocated` if allocatedat is set, else `pending`.
- stock order `workingstatus`: `Final Dispatch` if any plants were dispatched, else NULL.
- sowing schedule `status`: from the stock order's `sowingstatus` (done → done, start → inprogress, else pending).
- sales order items: `Dispatched` / `Allocated` / `Confirmed`. Sales order: `FullDispatch` / `PartialDispatch` / `allocated` / `Pending`.
- Items removed earlier by Edit (and their stock orders) stay removed.

If you have a live backup from before the cancel, compare the "After" result tabs with it. If the "Warning" tab shows a row, the sales order was cancelled by something else and is left as it is.
