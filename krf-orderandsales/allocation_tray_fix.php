<?php
// Wrong tray counts in krf_readystock_allocation.allocatedbed — list + fix.
// Open directly: krf-orderandsales/allocation_tray_fix.php (no sidebar menu, no new table).
//
// Rule for each bed in the JSON:
//   needed  = CEIL(plants ÷ 125) when shifted (1 free plant per tray), CEIL((plants + extra) ÷ 126) when not shifted
//             (125 / 126 = tray size − 1 / tray size, from cavity_count in the JSON)
//   correct = trays that batch has on that bed, when fewer than needed AND those trays can hold the plants (trays × 126 ≥ plants);
//             otherwise needed. Rows without an order no (psono) are not shown.
//   WRONG   = saved tray_count is MORE than correct
// Fix: old row closed (tedit='1' + remark), corrected copy saved. Plants are not changed.
if (session_status() === PHP_SESSION_NONE) session_start();
date_default_timezone_set("Asia/Calcutta");
require_once(__DIR__ . '/../connection.php');

$isAjax = isset($_REQUEST['action']);
if (!isset($_SESSION['sessionid']) || $_SESSION['sessionid'] !== session_id()) {
    if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['status' => 'error', 'message' => 'Please log in again.']); exit; }
    echo "<div style='font-family:sans-serif;padding:30px'>Please log in first, then open this page again.</div>"; exit;
}
$loginid = $_SESSION['loginid'] ?? $_SESSION['userid'] ?? 'admin';

function atf_is_shifted($v) { $v = strtolower(trim((string)$v)); return $v === '1' || $v === 'yes'; }

// Trays a batch really has on each polyhouse + bed (trays with plants, any status except empty / cancelled)
function atf_bed_trays($krfconn, array $batches) {
    $out = [];
    $batches = array_values(array_unique(array_filter($batches)));
    if (empty($batches)) return $out;
    foreach (array_chunk($batches, 300) as $chunk) {
        $in = implode(',', array_map(function ($b) use ($krfconn) { return "'" . $krfconn->real_escape_string($b) . "'"; }, $chunk));
        $res = $krfconn->query("
            SELECT stockorder_no, polyhouseid, LOWER(TRIM(COALESCE(NULLIF(TRIM(bedrackname), ''), bed_no))) AS bed,
                   COUNT(DISTINCT COALESCE(NULLIF(barcode, ''), NULLIF(tray_code, ''), polyhouseplantid)) AS trays
            FROM krf_polyhouse_plant_details
            WHERE stockorder_no IN ($in)
              AND (tedit IS NULL OR tedit = '')
              AND LOWER(IFNULL(status, '')) NOT LIKE 'empty%'
              AND LOWER(IFNULL(status, '')) NOT IN ('cancel', 'cancelled')
              AND (CAST(IFNULL(qtypertray, 0) AS SIGNED) - CAST(IFNULL(failurecount, 0) AS SIGNED)) > 0
            GROUP BY stockorder_no, polyhouseid, bed");
        if ($res) while ($r = $res->fetch_assoc()) $out[$r['stockorder_no'] . '|' . $r['polyhouseid'] . '|' . $r['bed']] = (int)$r['trays'];
    }
    return $out;
}

// Check one allocation row. Returns null if fine, else details with the corrected JSON.
function atf_check_row(array $row, array $bedTrays) {
    $beds = json_decode((string)$row['allocatedbed'], true);
    if (!is_array($beds) || empty($beds)) return null;
    $shifted = atf_is_shifted($row['isshifted']);
    $batch = trim($row['allocate_stockorder_no'] ?: $row['stockorder_no']);
    $wrong = false; $oldT = 0; $newT = 0; $lines = [];
    foreach ($beds as $i => $b) {
        $saved = (int)($b['tray_count'] ?? 0);
        $plants = (int)($b['plants'] ?? 0);
        $total = (int)($b['total_plants'] ?? 0);
        $use = $shifted ? $plants : max($plants, $total);
        $cav = (int)($b['cavity_count'] ?? 126); if ($cav <= 0) $cav = 126;
        $per = $shifted ? max(1, $cav - 1) : $cav;
        $needed = $use > 0 ? (int)ceil($use / $per) : $saved;
        $key = $batch . '|' . ($b['polyhouse_id'] ?? '') . '|' . strtolower(trim((string)($b['bed_name'] ?? ($b['bed_no'] ?? ''))));
        $real = $bedTrays[$key] ?? 0;
        // Bed's tray count is used only when those trays can really hold these plants (full trays, e.g. 166 × 126 = 20,916).
        // Older rows whose bed has since been shifted / merged into fewer trays fall back to the formula.
        $correct = ($real > 0 && $real < $needed && $real * $cav >= $use) ? $real : $needed;
        if ($correct <= 0) $correct = $saved;
        $oldT += $saved;
        if ($saved > $correct) { $wrong = true; $beds[$i]['tray_count'] = $correct; $newT += $correct; }
        else $newT += $saved;
        $lines[] = [
            'bed' => trim(($b['polyhouse_name'] ?? '') . ' ' . ($b['bed_name'] ?? ($b['bed_no'] ?? ''))),
            'plants' => $use, 'saved' => $saved, 'needed' => $needed, 'real' => $real,
            'correct' => ($saved > $correct) ? $correct : $saved, 'wrong' => $saved > $correct
        ];
    }
    if (!$wrong) return null;
    return ['old_trays' => $oldT, 'new_trays' => $newT, 'shifted' => $shifted, 'beds' => $lines, 'new_json' => json_encode(array_values($beds))];
}

function atf_load_rows($krfconn, $ids = null) {
    $where = "(tedit IS NULL OR tedit = '') AND NULLIF(TRIM(IFNULL(psono, '')), '') IS NOT NULL
              AND LOWER(IFNULL(status, '')) NOT IN ('cancel', 'cancelled', 'dispatched')
              AND allocatedbed IS NOT NULL AND allocatedbed LIKE '[%'";
    if (is_array($ids)) {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (empty($ids)) return [];
        $where .= " AND id IN (" . implode(',', $ids) . ")";
    }
    $rows = [];
    $res = $krfconn->query("SELECT * FROM krf_readystock_allocation WHERE $where ORDER BY id DESC");
    if ($res) while ($r = $res->fetch_assoc()) $rows[] = $r;
    return $rows;
}

function atf_loaded_trays($krfconn, $psono, $productid) {
    if ($psono === '') return 0;
    $p = $krfconn->real_escape_string($psono); $pid = $krfconn->real_escape_string((string)$productid);
    $r = $krfconn->query("SELECT COUNT(DISTINCT COALESCE(NULLIF(barcode, ''), CONCAT('ID_', polyhouseplantid))) n
        FROM krf_polyhouse_plant_details WHERE dispd_agst_psono = '$p' AND productid = '$pid'
          AND LOWER(TRIM(status)) IN ('loaded', 'readytodispatch', 'ready to dispatch')");
    return $r ? (int)($r->fetch_assoc()['n'] ?? 0) : 0;
}

if ($isAjax) {
    header('Content-Type: application/json');
    $action = $_REQUEST['action'];

    if ($action === 'list') {
        $rows = atf_load_rows($krfconn);
        $bedTrays = atf_bed_trays($krfconn, array_map(function ($r) { return trim($r['allocate_stockorder_no'] ?: $r['stockorder_no']); }, $rows));
        $list = [];
        foreach ($rows as $r) {
            $chk = atf_check_row($r, $bedTrays);
            if (!$chk) continue;
            $loaded = atf_loaded_trays($krfconn, (string)$r['psono'], $r['productid']);
            unset($chk['new_json']);
            $list[] = array_merge($chk, [
                'id' => (int)$r['id'], 'psono' => $r['psono'], 'batch' => trim($r['allocate_stockorder_no'] ?: $r['stockorder_no']),
                'product' => $r['productname'], 'qty' => (int)$r['allocate_ordqty'], 'status' => $r['status'],
                'loaded' => $loaded, 'created_at' => $r['created_at'],
                // more trays loaded than the corrected count: fixing would block dispatch, so leave it for a person to check
                'can_fix' => !($loaded > $chk['new_trays'])
            ]);
        }
        echo json_encode(['status' => 'success', 'rows' => $list]); exit;
    }

    if ($action === 'fix') {
        $ids = json_decode($_POST['ids'] ?? '[]', true);
        if (!is_array($ids) || empty($ids)) { echo json_encode(['status' => 'error', 'message' => 'Nothing selected.']); exit; }
        $rows = atf_load_rows($krfconn, $ids);
        $bedTrays = atf_bed_trays($krfconn, array_map(function ($r) { return trim($r['allocate_stockorder_no'] ?: $r['stockorder_no']); }, $rows));
        $fixed = 0; $skipped = []; $now = date('d-M-Y H:i');
        foreach ($rows as $r) {
            $chk = atf_check_row($r, $bedTrays);   // checked again on the server, never trusted from the screen
            if (!$chk) { $skipped[] = "#{$r['id']} already correct"; continue; }
            if (atf_loaded_trays($krfconn, (string)$r['psono'], $r['productid']) > $chk['new_trays']) { $skipped[] = "#{$r['id']} more trays loaded than correct count"; continue; }
            $oldId = (int)$r['id'];
            $krfconn->begin_transaction();
            try {
                $ins = $krfconn->prepare("INSERT INTO krf_readystock_allocation
                    (projectid, polyhouse, psono, stockorder_no, allocate_stockorder_no, clientid, productid, productname, allocatedbed,
                     allocate_ordqty, healthyplant, dispatchqty, invoice_number, invoice_date, unhealthyplant, isshifted, percentextrashifting, shiftingqty,
                     created_at, created_by, updated_at, updated_by, status, tedit, teditremark)
                    SELECT projectid, polyhouse, psono, stockorder_no, allocate_stockorder_no, clientid, productid, productname, ?,
                     allocate_ordqty, healthyplant, dispatchqty, invoice_number, invoice_date, unhealthyplant, isshifted, percentextrashifting, shiftingqty,
                     created_at, created_by, NOW(), ?, status, NULL, NULL
                    FROM krf_readystock_allocation WHERE id = ?");
                if (!$ins) throw new Exception($krfconn->error);
                $ins->bind_param("ssi", $chk['new_json'], $loginid, $oldId);
                if (!$ins->execute()) throw new Exception($ins->error);
                $ins->close();
                $remark = "Tray count corrected {$chk['old_trays']} -> {$chk['new_trays']} (tray fix page) on {$now} by {$loginid}";
                $upd = $krfconn->prepare("UPDATE krf_readystock_allocation SET tedit = '1', teditremark = ?, updated_at = NOW(), updated_by = ? WHERE id = ? AND (tedit IS NULL OR tedit = '')");
                if (!$upd) throw new Exception($krfconn->error);
                $upd->bind_param("ssi", $remark, $loginid, $oldId);
                $upd->execute();
                if ($upd->affected_rows !== 1) throw new Exception("changed by someone else");
                $upd->close();
                $krfconn->commit();
                $fixed++;
            } catch (Throwable $e) {
                $krfconn->rollback();
                $skipped[] = "#{$oldId} " . $e->getMessage();
            }
        }
        echo json_encode(['status' => 'success', 'fixed' => $fixed, 'skipped' => $skipped,
            'message' => "Fixed {$fixed} row(s)." . (count($skipped) ? " Skipped " . count($skipped) . "." : "")]);
        exit;
    }
    echo json_encode(['status' => 'error', 'message' => 'Unknown action.']); exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Allocation Tray Fix</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.12.4/dist/sweetalert2.all.min.js"></script>
<style>
  body { background:#f4f7f5; color:#111; font-size:13px; }
  .hdr { background:#1f6f43; color:#fff; padding:8px 14px; display:flex; align-items:center; gap:12px; flex-wrap:wrap; }
  .hdr h1 { font-size:16px; margin:0; font-weight:700; }
  table td, table th { white-space:nowrap; vertical-align:middle; }
  .bedline { font-size:12px; }
  .bad { color:#b91c1c; font-weight:700; }
  .good { color:#15803d; font-weight:700; }
</style>
</head>
<body>
<div class="hdr">
  <h1><i class="fa fa-screwdriver-wrench me-1"></i> Allocation Tray Fix</h1>
  <span class="small">Allocations where more trays are saved than needed. Plants are not changed.</span>
  <span class="ms-auto d-flex gap-2 align-items-center">
    <input id="q" class="form-control form-control-sm" style="width:220px" placeholder="Search order / batch / product">
    <button class="btn btn-sm btn-light" id="btnReload"><i class="fa fa-rotate"></i> Reload</button>
    <button class="btn btn-sm btn-warning fw-bold" id="btnFixAll"><i class="fa fa-check-double"></i> Fix All Shown</button>
  </span>
</div>
<div class="p-2">
  <div class="small text-muted mb-2">
    Correct trays per bed = plants ÷ 125 when shifted (1 free plant per tray), ÷ 126 when not shifted, rounded up —
    or the trays that batch really has on that bed when those full trays hold all the plants. Dispatched, cancelled and rows without an order no are not shown.
  </div>
  <div id="summary" class="mb-2 fw-bold"></div>
  <div class="table-responsive bg-white border rounded">
    <table class="table table-sm table-hover mb-0">
      <thead class="table-light"><tr>
        <th>ID</th><th>Order</th><th>Batch</th><th>Product</th><th class="text-end">Plants</th><th>Shifted</th>
        <th>Beds: saved → correct</th><th class="text-end">Saved</th><th class="text-end">Correct</th><th class="text-end">Loaded</th><th>Status</th><th></th>
      </tr></thead>
      <tbody id="tb"><tr><td colspan="12" class="text-center py-4 text-muted">Loading…</td></tr></tbody>
    </table>
  </div>
</div>
<script>
let rows = [];
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));

function load() {
  $("#tb").html('<tr><td colspan="12" class="text-center py-4 text-muted">Loading…</td></tr>');
  $.getJSON("allocation_tray_fix.php", { action: "list" }, res => {
    if (!res || res.status !== "success") { $("#tb").html(`<tr><td colspan="12" class="text-danger p-3">${esc(res && res.message || 'Could not load')}</td></tr>`); return; }
    rows = res.rows || [];
    render();
  }).fail(() => $("#tb").html('<tr><td colspan="12" class="text-danger p-3">Server error.</td></tr>'));
}

function shown() {
  let q = ($("#q").val() || "").toLowerCase().trim();
  return rows.filter(r => !q || [r.psono, r.batch, r.product, String(r.id)].join(" ").toLowerCase().includes(q));
}

function render() {
  let list = shown();
  let fixable = list.filter(r => r.can_fix);
  $("#summary").html(list.length
    ? `${list.length} wrong row(s) · extra trays saved: <span class="bad">${list.reduce((s, r) => s + (r.old_trays - r.new_trays), 0).toLocaleString()}</span>`
    : '<span class="good"><i class="fa fa-circle-check"></i> No wrong tray counts.</span>');
  $("#btnFixAll").prop("disabled", fixable.length === 0).html(`<i class="fa fa-check-double"></i> Fix All Shown (${fixable.length})`);
  if (!list.length) { $("#tb").html('<tr><td colspan="12" class="text-center py-4 text-muted">Nothing to fix.</td></tr>'); return; }
  $("#tb").html(list.map(r => `
    <tr>
      <td class="text-muted">${r.id}</td>
      <td class="fw-bold">${esc(r.psono)}</td>
      <td class="font-monospace">${esc(r.batch)}</td>
      <td>${esc(r.product)}</td>
      <td class="text-end">${Number(r.qty).toLocaleString()}</td>
      <td>${r.shifted ? 'Yes' : 'No'}</td>
      <td class="bedline">${r.beds.map(b => `${esc(b.bed)}: ${b.wrong ? `<span class="bad">${b.saved}</span> → <span class="good">${b.correct}</span>` : b.saved}<span class="text-muted"> (${Number(b.plants).toLocaleString()}P${b.real ? ', bed has ' + b.real + 'T' : ''})</span>`).join('<br>')}</td>
      <td class="text-end bad">${r.old_trays}</td>
      <td class="text-end good">${r.new_trays}</td>
      <td class="text-end">${r.loaded || '-'}</td>
      <td>${esc(r.status)}</td>
      <td>${r.can_fix
        ? `<button class="btn btn-sm btn-success py-0 btn-fix" data-id="${r.id}"><i class="fa fa-check"></i> Fix</button>`
        : `<span class="text-danger small" title="More trays are already loaded than the correct count. Check loading first.">Loaded ${r.loaded} &gt; ${r.new_trays}, check</span>`}</td>
    </tr>`).join(''));
}

function fix(ids, label) {
  Swal.fire({
    title: label, html: 'Tray counts will be corrected. Plants are not changed.<br>Old rows are kept (closed) for history.',
    icon: 'question', showCancelButton: true, confirmButtonText: 'Yes, fix', confirmButtonColor: '#15803d',
    showLoaderOnConfirm: true, allowOutsideClick: () => !Swal.isLoading(),
    preConfirm: () => $.post("allocation_tray_fix.php", { action: "fix", ids: JSON.stringify(ids) }, null, "json")
      .then(res => { if (!res || res.status !== "success") { Swal.showValidationMessage(res && res.message || 'Could not fix'); return false; } return res; })
      .catch(() => { Swal.showValidationMessage('Server error'); return false; })
  }).then(r => {
    if (!r.isConfirmed || !r.value) return;
    let sk = (r.value.skipped || []);
    Swal.fire({ icon: 'success', title: r.value.message, html: sk.length ? '<div class="small text-start">' + sk.map(esc).join('<br>') + '</div>' : '' });
    load();
  });
}

$(document).on("click", ".btn-fix", function () { let id = parseInt($(this).data("id")); fix([id], `Fix row #${id}?`); });
$("#btnFixAll").on("click", () => { let ids = shown().filter(r => r.can_fix).map(r => r.id); if (ids.length) fix(ids, `Fix ${ids.length} row(s)?`); });
$("#btnReload").on("click", load);
$("#q").on("input", render);
load();
</script>
</body>
</html>
