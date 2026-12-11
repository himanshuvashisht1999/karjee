# Payment client fix — run on live

| # | File | DB | What |
|---|------|----|------|
| 01 | 01_payment_client_same_as_order.sql | karjeefarm | Gives 234 payments the client of their order: 233 with client id `0` (Aug–Oct 2026) and 1 saved under a duplicate client (KF-PS-02478 THAKUR RAM NISHAD ₹10,000). Changes only `clientid` (and `clientname` for the 1). Preview must show A = 233, B = 1, total 234, otherwise nothing changes. Backup table `bak_advpay_clientfix_20261211`. Safe to run twice. |

Run in MySQL Workbench with Ctrl+Shift+Enter and no text selected. No code files to upload.

### Why (2026-12-11)
The Provisional Orders card adds a payment only when the order no **and** the client id both match the order.
KF-PS-02478: the ₹10,000 UPI (UTR 687542722250) was entered under client C03223 "THAKUR RAM NISAD"
(mobile typed 9691084550). The order was then moved to the correct client C03229 "THAKUR RAM NISHAD"
(9691684550) by Edit Order, which does not move the payments. So the card showed Received ₹0, while
the Sales Order PDF (order no only) showed ₹10,000.

Tested on a copy of the live tables (11-Dec-2026): 234 rows changed, no other column and no order changed,
KF-PS-02255 not touched, second run changes 0 rows, undo brings back the exact old values.

### Left out on purpose (decide by hand)
| Order | Payment | Payment client | Order client | Why not changed |
|---|---|---|---|---|
| KF-PS-00206 | ₹1 | C00528 KARJEE FARM OPEN STOCK | C00001 | internal Karjee Farm entry |
| KF-PS-00207, 00229, 00276 | ₹1 each | C00551 KARJEE FARM SARGAWAN | C00001 | internal Karjee Farm entry |
| KF-PS-01620 | ₹500 | C00906 (master: SAMEER TIRKEY, 9340677015) | C00904 RAIN FARM FARMER (9534139161) | different person in client master |
| KF-PS-02207 | ₹2,000 | C00995 MANOJ KUMAR SAHU (6267692270) | C03086 MANOJ KUMAR SAHU (6263930541) | same name, completely different mobile |
| KF-PS-02255 | ₹10,000 | C03090 MUKESH GUPTA (9753993008) | C00143 MUKESH KUMAR GUPTA (9153993008) | user (11-Dec-2026): name and mobile differ, may be different people |
