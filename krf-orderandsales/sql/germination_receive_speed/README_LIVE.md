# Germination Box Receive speed fix — run on live in this order

| # | File | DB | What |
|---|------|----|------|
| 01 | 01_add_box_receive_indexes.sql | karjeefarm | 3 indexes: `krf_polyhouse_plant_details.sowingplantid`, `krf_polyhouse_sowingplant_details.germinationboxid`, `krf_polyhouse_sowingplant_details.germination_qrcode(20)`. No data change. Safe to run twice. |

Run in MySQL Workbench with Ctrl+Shift+Enter and no text selected. Run 01 first, then upload the files.

### Why (2026-12-10)
"Ger. Box Receive" of a big batch (125 boxes, KFP3402 / 187Scion20261204) failed with
"Failed to communicate with server: Unexpected non-whitespace character after JSON at position 4".
The save (`UpdateTrayAllocationToPolyhouse`) ran ~5 queries per box with full table scans (~10 s per box),
so the server gave up and sent "504 Gateway Time-out" instead of the reply.
- Indexes (01) + the action now compares box id / tray id as text, so the new indexes are used.
- The receive screen now shows a clear message when the server times out or errors, instead of the JSON text.

## Files to upload with this change
- `krf-orderandsales/modal/polihouse_modal.php`
- `krf-orderandsales/germinationbox_receivedbyph.php`
