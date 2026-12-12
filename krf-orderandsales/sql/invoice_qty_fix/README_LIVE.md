# Bill quantity fix — run on live

| # | File | DB | What |
|---|------|----|------|
| 01 | 01_fix_bill_kf2627_937_kfps02149.sql | karjeefarm | Corrects bill KF/26-27/937 (KF-PS-02149, OM RAJWADE, Cauliflower NS-95) from 20,375 to 13,000 plants (Rs 29,543.75 -> Rs 18,850.00). Line + bill header only, payments not touched. Preview must show 1 line and 1 bill. Backup tables `bak_sii_937_kfps02149`, `bak_si_937_kfps02149`. Safe to run twice. |

Run in MySQL Workbench with Ctrl+Shift+Enter and no text selected.

### Code files to upload with it
- `krf-orderandsales/modal/finaldispatch_modal.php` — `syncInvoiceItemsOnReallocation`: after a re-allocation, the open (not dispatched) bill line now takes the new allocated quantity, its amounts are recalculated (rate, discount %, GST %) and the bill header changes by the same difference. Only when exactly one open line matches.
- `readytoload/model/readytoload_model.php` — `confirm_final_dispatch`: stops with a message when the open bill quantity (in trays) does not match the scanned trays.

### Why (2026-12-12)
The bill was made at 13:38 for KFP2855 6,500 + KFP3011 6,500 + KFP9715 7,375 = 20,375. At 13:41 KFP9715 was
re-allocated away; the re-allocation changed only the batch names on the bill line. At 13:46 104 trays
(13,000 plants) were scanned and Final Dispatch went out with the bill at 20,375.

After the fix the order has Rs 40,100 received (Rs 5,000 advance + Rs 35,100 on 12-Dec) against an Rs 18,850 bill:
accounts must decide the refund / adjustment. Order line 4126 still says FullDispatch although 13,000 of 26,000 went.
