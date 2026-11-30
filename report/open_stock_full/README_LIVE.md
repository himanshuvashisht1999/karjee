# Report > Open Stock (Full): going live

All plants from production order to polyhouse: Not sown, Sowing, Germination, Polyhouse, then
Total plants, Farmer orders (not yet dispatched) and Open for sale (Total - Farmer orders),
per crop + variety, with location rows and the Open-for-sale-by-period popup.

## Deploy these folders
- `report/open_stock_full/` (this module)
- `report/open_stock/css/open_stock.css` (shared styles)
- `report/functions/stock_functions.php` (shared helpers)

## Run once on live
1. `sql/01_menu_open_stock_full.sql`: adds the "Open Stock (Full)" menu item to the Report group.
   It starts with `USE dbauthorization;` (live auth DB). Safe to run more than once, no fixed ids.

No table or data changes in karjeefarm: the page only reads.
