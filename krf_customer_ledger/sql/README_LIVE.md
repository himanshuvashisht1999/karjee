# Customer Ledger & customer advance: database changes for the LIVE server

Orders & Advance Payment > **Customer Ledger** (`krf_customer_ledger/`):

* **Ledger per customer**: opening balance + bills (Dr) - verified money received and discounts (Cr) = balance
  (Dr = customer owes us, Cr = we hold the customer's money). It is calculated from `sales_invoice` and
  `advance_payment_transactions` each time (nothing is copied into a ledger table). Open sale bills and payments are
  in the same tables, so they are included. Bills and payments belong to the **order's** customer, so old payments
  saved with customer id 0 still show under the right customer.
* **Customer advance**: money received once for the customer (not for one order). It is saved in
  `advance_payment_transactions` with `purposeofpayment = 'customeradvance'` and `invoiceno = ''`, is verified on
  Order Payment Verification as usual, and can then be used on any order of the customer (Customer Ledger page or
  the bill screen button "Use Customer Advance"). Unused verified advance on an order can be sent back to the
  customer advance. Each use / send-back is a pair of rows `purposeofpayment = 'advanceapply'` (APL-... / RET-...),
  cancelled together. This replaces "Move Advance from Other Order" on the bill screen (old moves stay as they are
  and can still be cancelled).
* **Payments with no customer**: list of payment rows saved with customer id 0, with a Fix button that copies the
  customer id from the order.

No existing table changes. Files never use fixed row ids and are safe to run twice.

## How to run

* MySQL Workbench: "Execute all" (Ctrl+Shift+Enter) with no text selected.
* 01 runs in the main data database (live: the one `$krfconn` uses; local: `karjeefarm`).
* 02 runs in the auth database: `USE dbauthorization;` on live. On the local copy change it to `dbauthorization_karjee`.

## Run order on live

| # | File | Database | When | What it does |
|---|------|----------|------|--------------|
| 01 | `01_create_customer_opening_balance.sql` | main data DB (karjeefarm) | before the code is deployed | Creates `krf_customer_opening_balance` (one opening balance per customer, Dr/Cr, as-on date) |
| 02 | `02_menu_customer_ledger.sql` | dbauthorization | after `krf_customer_ledger/` is deployed | Adds "Customer Ledger" to the "Orders & Advance Payment" menu |

## Files to deploy together

* `krf_customer_ledger/` (whole folder)
* `krf-orderandsales/timetable_finaldispatch.php` (button "Use Customer Advance" + popup, badges in payment history)
* `krf-orderandsales/modal/finaldispatch_modal.php` (cancelling a customer advance row cancels both rows)
* `krf-orderandsales/modal/paymentadvice_modal.php` (unallocated-payment allocate / remove allocation leave customer advance and move rows alone)
* `krf-orderandsales/modal/payment_verification_modal.php` (customer advance verifies without an order and sends no bill WhatsApp; it cannot be attached to an order by editing; move rows cannot be edited)
* `krf-orderandsales/functions/orders_functions.php` and `krf_provisional_sale_order_edit/functions/orders_functions.php` (unallocated payments list leaves out customer advance and move rows)
* `krf-orderandsales/paymenthistory_review.php` (no unlink / reallocate buttons on customer advance and move rows)
* `krf-orderandsales/paymentsummary.php` (collection summary does not count moves as money received)

Done on the local copy (karjeefarm + dbauthorization_karjee) on 2026-12-12.
