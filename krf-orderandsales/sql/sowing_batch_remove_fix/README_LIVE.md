# Remove batch from Sowing / empty germination boxes — run on live in this order

| # | File | DB | What |
|---|------|----|------|
| 01 | 01_remove_empty_boxes_kfp6508_batch100808.sql | karjeefarm | Marks the 96 empty germination boxes of KFP6508 (sowing batch 100808, lot 172Scion20261207) as Removed. Preview tab must show 96 boxes / 670 trays. Backup table `bak_germbox_kfp6508_b100808`. Safe to run twice (2nd run changes 0 rows). |

| 02 | 02_restore_96_boxes_kfp6508_remove_reentry.sql | karjeefarm | 11-Dec: the 96 boxes are physically in the polyhouse. Boxes back to Allocated, their 670 trays (batch 100808) back to Sowing, the 674 unboxed re-entry trays (100851 + 100853, lot 172Scion20261209) removed. Preview must show 96 / 670 / 670 / 674 OK. Ends with ROLLBACK. Backups `bak_fx2_kfp6508_boxes`, `bak_fx2_kfp6508_trays`. Tested on local 11-Dec (rolled back). |

Run in MySQL Workbench with Ctrl+Shift+Enter and no text selected.

### Why (2026-12-10)
On 07-Dec-2026 Chatur Singh (login 8923339447) removed sowing batch 100808 of KFP6508
(2064 trays, NonGrafted-WATERMELON SW2208) with "Remove whole batch from Sowing". The team confirmed
the batch should be deleted. 670 of those trays were already packed in 96 germination boxes, which stayed
"Allocated", so Box Receive showed "Box ... claimed 7 trays, but no matching available trays were found".

The "Remove whole batch from Sowing" check only looked at `germinationboxid`; packed trays are linked to
their box by `germination_qrcode` (`germinationboxid` is empty until the box is received), so it did not stop.
It now also blocks when any tray has a box QR code.

## Files to upload with this change
- `krf-orderandsales/modal/sowing_modal.php`
