# Payment discount fix — run on live

| # | File | DB | What |
|---|------|----|------|
| 01 | 01_remove_discount_kfps01090.sql | karjeefarm | Sets the ₹16,000 Special Discount on the ₹2,000 advance of KF-PS-01090 (UTR 407892391981) to 0. Preview must show 1 row. Backup table `bak_advpay_kfps01090_disc`. Safe to run twice. |

Run in MySQL Workbench with Ctrl+Shift+Enter and no text selected. No code files to upload.

### Why (2026-12-10)
The discount was entered by mistake by Bharti Pradhan (login `bharti`) on 18-Oct-2026 and verified by
SANJANA DEWANGAN. The dispatch invoice screen showed "Total Received 18,000" (2,000 paid + 16,000 discount)
and balance 0. After the fix, the invoice for 8,000 plants (₹14,400) shows ₹2,000 received and ₹12,400 due.
