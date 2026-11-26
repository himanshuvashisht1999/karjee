# Allocation Bed Repair – steps for live

## What changed
- **Crop Loading → final dispatch** (`readytoload/model/readytoload_model.php`, `confirm_final_dispatch`):
  when an order line is allocated from 2+ batches, each `krf_readystock_allocation` row now gets only
  the plants loaded from **its own batch**, and `allocatedbed` is rewritten with the beds/trays that were
  really loaded. Before, every row got the order total.
- **Prepare Invoice step 1** (`krf-orderandsales/modal/finaldispatch_modal.php`, `UpdateDispatchInvoiceStep1Products`):
  the invoice quantity is split over the batch rows instead of being written into every row, and
  rows are matched only for **this order** (a shared pool batch no longer changes other orders' rows).
  Same order-only match for the invoice number update in the dispatch-invoice save.
- **New page**: Dispatch Management → **Allocation Bed Repair**
  (`krf-orderandsales/allocation_bed_repair.php`) lists old wrong rows; fix them one order at a time.
  Every fix is logged and can be undone.

Shared code: `krf-orderandsales/functions/rsa_batch_split_functions.php`.

## Run on live (in this order)
| # | File | Database | Done locally |
|---|------|----------|--------------|
| 1 | `01_create_repair_log.sql` | `karjeefarm` | 2026-11-23 |
| 2 | `02_menu_allocation_bed_repair.sql` | `dbauthorization` (auth DB) | 2026-11-23 (on `dbauthorization_karjee`) |

1. Deploy the code files listed above.
2. Run `01_create_repair_log.sql` on `karjeefarm`.
3. Run `02_menu_allocation_bed_repair.sql` on `dbauthorization`.
4. Give the page to the users who should use it (User Login Management). Admin sees it at once.
5. Open the page on live and fix the listed orders one by one. **Do not copy local fixes** – the
   row ids are different on live, and the page works out the right values from live data.

## Undo
- One fix: page → **Fixed (history)** → **Undo**.
- Page menu row: `DELETE FROM login_modules_master_client WHERE modulefoldername = 'krf-orderandsales/allocation_bed_repair.php';`
