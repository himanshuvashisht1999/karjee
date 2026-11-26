# Germination Check: database changes for the LIVE server

Every database change made on the local copy for the Germination Check module
(`germination_check/`) is saved here as a numbered `.sql` file, so the same
change can be made on live. Files never use fixed row ids and are safe to run twice.

New change → new numbered file here **before** it is run on local, plus a line below.

Run with the mysql client **without `--force`**, so a file stops at the first error:

```bash
mysql -h <live-host> -u <user> -p karjeefarm < 01_create_germination_tables.sql
mysql -h <live-host> -u <user> -p dbauthorization < 02_menu_germination_check.sql
```

## Run order on live

| # | File | Database | When | What it does |
|---|------|----------|------|--------------|
| 1 | `01_create_germination_tables.sql` | karjeefarm | before the code is deployed | Creates `krf_germination_session` (one check of one order + part), `krf_germination_session_tray` (one checked tray: cavities, germinated, failed, how entered, photo) and `krf_germination_log` (who did what). No existing table is changed. Run on local 2026-11-23. |
| 2 | `02_menu_germination_check.sql` | **auth DB**: `dbauthorization` on live (`dbauthorization_karjee` locally) | after 1 and the code | Adds the page **Germination Check** (`germination_check/index.php`) to the **Polyhouse** sidebar group. New moduleid = highest on that server + 1. Admin (role 0) sees it at once; other users need it ticked in User Login Management. Run on local 2026-11-23. |

| 3 | `03_camera_count.sql` | karjeefarm | before the camera code | Camera counting: creates `krf_germination_tray_layout` (rows x columns per tray type, saved from the page) and adds `cell_rows`, `cell_cols`, `auto_cell_map`, `cell_map` to `krf_germination_session_tray` (cavity map of a camera count, 1 = germinated). Uses `ADD COLUMN IF NOT EXISTS` (MariaDB 10.0.2+). Run on local 2026-11-23. |
| 4 | `04_roboflow_count.sql` | karjeefarm | before the Roboflow code | Adds `warped_path` (straightened tray image = what the model sees, and training data), `count_method` (GREEN / MODEL / HAND), `model_ref` (Roboflow model/version) and `unsure_cells` to `krf_germination_session_tray`. Run on local 2026-11-25. |
| 5 | `05_tray_bed.sql` | karjeefarm | before the per-bed code | Adds `polyhouseid` and `bed_no` to `krf_germination_session_tray` (the bed the tray was in when scanned) and fills them for trays scanned earlier from the sowing record. Run on local 2026-11-25. |

## Camera counting

Runs fully in the browser (`js/gc_camera.js`): no outside service, no cost, works offline. Photo → admin drags the 4
tray corners → the tray is straightened and split into rows x columns → in the middle 70% of each cavity the share of
green pixels is measured; at or above the "green needed" slider (default 3%, remembered per phone) = germinated.
The admin can tap cavities to flip them before using the counts. Tray layouts start as a guess per cavity count
(`gc_tray_layouts()`), shown with "Please confirm" until someone saves the real layout.

## Roboflow (counting model)

**Settings:** copy `config/roboflow.example.php` to `config/roboflow.php` on each server. It is in .gitignore because it
holds the API key. Fill in `api_key`, `model` and `version`, then set `'enabled' => true`. Without the file the app uses the
green colour rule. The server needs PHP curl and zip, and outgoing https to the Roboflow API.

**Mode `seedling_workflow` (default, no training):** a Roboflow Workflow with a ready-made text-prompt model (e.g. SAM 3,
prompt "seedling") returns a box for every seedling in the straightened tray photo. A cavity with a seedling box centre in
it = germinated, none = failed. Settings: `workspace` and `workflow_id` (from the Workflow's Deploy screen,
`https://serverless.roboflow.com/<workspace>/workflows/<workflow_id>`), and `workflow_inputs` if the Workflow asks for more
than the image. With `require_check` false (default) the result is shown and saved directly; low-confidence seedlings are
only shown yellow. Mode `cavity_model` (below) is for a model trained on our own trays.

**How it counts:** the phone straightens the tray (64 px per cavity) and sends ONE image per tray to `ajax/gc_ajax.php`
(action `rf_count`), which calls Roboflow with the key (the key never goes to the phone). Each cavity takes the most
confident prediction whose centre falls in it. No prediction, or confidence below `unsure_below` (default 0.70), means
unsure: shown yellow with "?", and the tray cannot be saved until each one is tapped or confirmed ("The yellow ones are
right"). If Roboflow does not answer, that tray is counted with the colour rule and the page says so.

**Training data:** All checks > **Training data for Roboflow** (`export_training.php`, follows the check-date filters)
downloads a YOLO zip: the straightened image of every camera-counted tray plus one label per cavity (0 = empty,
1 = germinated), taken from the admin-checked result. Upload the zip to a Roboflow Object Detection project, generate a
version, train, then put the model id and version in `config/roboflow.php`. Classes must be named `empty` and
`germinated` (or change the class lists in the config).

## Pages

- `scan.php`: **Scan trays** (opened by "Scan tray" on the order list). Scan a tray QR (popup `includes/tray_popup.php`,
  `js/gc_traymodal.js`): the tray's order and open check are found (a new check starts when none is open), the tray is
  counted with the camera or by hand. The page shows that order: totals, every bed with its target, the trays scanned,
  and Finish check. **10% rule per bed:** every bed (polyhouse + bed) holding trays of the order needs CEIL(trays x 10%)
  scanned, minimum 1; trays not yet in a bed are one "No bed yet" group with the same rule. Finish is refused until
  every bed is done (`gc_session_beds()`); an open check's `min_trays` is kept = sum of the bed targets.
  **Bed physical verification:** a tray can be scanned / saved only when its newest `krf_polyhouse_plant_details` row
  (by `sowingplantid`) has `bed_verify` filled (`gc_tray_bed_verified()`); otherwise "Bed physical verification is
  pending". Bed targets are 10% of each bed's verified trays; beds with only unverified trays are shown as pending and
  do not block Finish. The two tables keep `sowingplantid` in different types/collations, so they are matched in PHP
  (`gc_verified_trays()`), not with an SQL join. New trays always need a tray QR.
- `index.php`: **Germination by Order** (sidebar page). Every order + part sown in the chosen dates (default last 60 days), its latest finished check (germination %, failure %, expected good plants = cavities sown x germination %), status Not checked / In progress / Checked, and Start check / Continue / View / Check again.
- `order.php?order=KFP..&part=Root|Scion`: one order with all its checks (newest first): trays checked against the 10% minimum, germination %, status. Start new check (only when no check is open), Add trays to the open check, or Add trays to a finished check (it is reopened; the report then shows the finished check before it until it is finished again). Opened by tapping an order on the report.
- `checks.php`: all checks, newest first.
- `session.php`: one check. Trays are counted with the camera (live camera with a tray-shaped frame, or an uploaded photo) or typed by hand. No tray QR is asked any more (`tray_qr` stays empty).

## Deploy notes

- The folder `germination_check/uploads/` must be writable by the web server (tray photos are saved in `uploads/YYYY/MM/`).
  Its `.htaccess` blocks running scripts there.
- `germination_check/sql/.htaccess` blocks web access to these files.

## What the module reads and writes outside its own tables

| Table | Database | Use |
|---|---|---|
| `krf_polyhouse_sowingplant_details` | karjeefarm | **Read only.** One row per sown tray. A production order = `stockorder_no`; a grafted order has `Root` and `Scion` trays, each checked on its own (`roottype`). Trays with status `Removed` are not counted. Tray QR = `barcode`, cavities = `traycavity`. |
| `krf_polyhouse_sowingplant_details` → `krf_production_stockorder.germinationfailureqty` | karjeefarm | **Not touched.** The check results are not yet written back to the order. |

## Rules in code (`functions/gc_functions.php`)

- `GC_MIN_PERCENT` = 10: a check can be finished only when at least CEIL(trays × 10%) trays are checked.
- `GC_LOW_PCT` = 80: germination below this is shown in red / counted as "low".
- Only one open check per order + part at a time; an order can have any number of finished checks.
