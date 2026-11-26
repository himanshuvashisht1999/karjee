<?php
include('../header.php');
date_default_timezone_set("Asia/Calcutta");
?>
<style>
  #abrPage { color: #111; font-size: 13px; }
  #abrPage .abr-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;
      background: #fff; border: 1px solid #d9e8de; border-left: 4px solid #1b6e3c; border-radius: 8px; padding: 10px 14px; margin-bottom: 10px; }
  #abrPage .abr-head h4 { margin: 0; font-size: 17px; font-weight: 700; color: #111; }
  #abrPage .abr-head .sub { color: #333; font-size: 12px; }
  #abrPage .btn-krf { background: #1b6e3c; border-color: #1b6e3c; color: #fff; }
  #abrPage .btn-krf:hover { background: #15592f; color: #fff; }
  #abrPage .abr-tabs .btn { font-size: 12.5px; }
  #abrPage .abr-tabs .btn.active { background: #1b6e3c; color: #fff; border-color: #1b6e3c; }
  #abrPage table { background: #fff; }
  #abrPage th { background: #eef6f0; color: #111; font-size: 12px; white-space: nowrap; }
  #abrPage td { vertical-align: middle; white-space: nowrap; }
  #abrPage .kind { display: inline-block; font-size: 11px; font-weight: 600; padding: 2px 7px; border-radius: 10px; margin-right: 3px; }
  #abrPage .kind-split { background: #e3f2e7; color: #1b6e3c; border: 1px solid #b7dcc3; }
  #abrPage .kind-duplicate { background: #fff1e6; color: #9a3412; border: 1px solid #fdc9a1; }
  #abrPage .kind-no_trays { background: #fdecec; color: #991b1b; border: 1px solid #f5b5b5; }
  #abrPage .kind-check { background: #fef9c3; color: #713f12; border: 1px solid #f3e08a; }
  #abrPage .bad { color: #b91c1c; font-weight: 700; }
  #abrPage .good { color: #1b6e3c; font-weight: 700; }
  #abrPage .beds { font-size: 11.5px; color: #333; white-space: normal; min-width: 180px; }
  #abrPage .num-in { width: 95px; text-align: right; font-weight: 700; }
  #abrPage .note { background: #f6fbf7; border: 1px solid #d9e8de; border-radius: 6px; padding: 8px 10px; font-size: 12px; margin-bottom: 8px; }
  #abrPage .note.warn { background: #fffbeb; border-color: #f3e08a; }
</style>

<div class="container-fluid py-2" id="abrPage">
  <div class="abr-head">
    <div>
      <h4><i class="fa fa-wrench mr-1" style="color:#1b6e3c"></i> Allocation Bed Repair</h4>
      <div class="sub">Orders allocated from 2 or more batches where the saved quantity or beds are wrong. Open one, check the new values, and fix it. Every fix can be undone.</div>
    </div>
    <div class="d-flex align-items-center" style="gap:8px">
      <input type="text" class="form-control form-control-sm" id="abrSearch" placeholder="Search order, product or batch" style="width:240px">
      <button class="btn btn-sm btn-krf" id="abrReload"><i class="fa fa-sync-alt mr-1"></i> Refresh</button>
    </div>
  </div>

  <div class="abr-tabs btn-group mb-2">
    <button class="btn btn-sm btn-outline-secondary active" data-tab="list">To fix <span class="badge badge-light" id="abrCount">0</span></button>
    <button class="btn btn-sm btn-outline-secondary" data-tab="history">Fixed (history)</button>
  </div>

  <div id="abrListWrap">
    <div class="note">
      <span class="kind kind-split">Wrong split</span> plants were loaded from several batches but every row got the order total &nbsp;
      <span class="kind kind-duplicate">Duplicate row</span> same batch saved twice &nbsp;
      <span class="kind kind-no_trays">No trays</span> row for a batch nothing was loaded from &nbsp;
      <span class="kind kind-check">Check</span> nothing loaded yet, the new values are only a suggestion
    </div>
    <div class="table-responsive">
      <table class="table table-sm table-bordered table-hover mb-0">
        <thead><tr><th>Order</th><th>Client</th><th>Product</th><th class="text-right">Order qty</th><th class="text-right">Rows total now</th><th>Problem</th><th></th></tr></thead>
        <tbody id="abrList"><tr><td colspan="7" class="text-center text-muted py-3">Loading...</td></tr></tbody>
      </table>
    </div>
  </div>

  <div id="abrHistoryWrap" style="display:none">
    <div class="table-responsive">
      <table class="table table-sm table-bordered mb-0">
        <thead><tr><th>Fix no.</th><th>Order</th><th>Rows changed</th><th>Fixed by</th><th>When</th><th>Status</th><th></th></tr></thead>
        <tbody id="abrHistory"></tbody>
      </table>
    </div>
  </div>
</div>

<!-- Review one order line -->
<div class="modal fade" id="abrModal" tabindex="-1" role="dialog">
  <div class="modal-dialog modal-xl" role="document">
    <div class="modal-content" style="color:#111">
      <div class="modal-header py-2" style="background:#1b6e3c;color:#fff">
        <h5 class="modal-title" style="font-size:15px" id="abrModalTitle">Review</h5>
        <button type="button" class="close text-white" data-dismiss="modal">&times;</button>
      </div>
      <div class="modal-body" id="abrModalBody"></div>
      <div class="modal-footer py-2">
        <button class="btn btn-sm btn-secondary" data-dismiss="modal">Close</button>
        <button class="btn btn-sm btn-krf" id="abrFixBtn" style="background:#1b6e3c;color:#fff"><i class="fa fa-check mr-1"></i> Fix this order</button>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  const AJAX = 'modal/allocation_bed_repair_modal.php';
  const KIND_LABEL = { split: 'Wrong split', duplicate: 'Duplicate row', no_trays: 'No trays', check: 'Check' };
  let current = null;
  const fmt = n => Number(n || 0).toLocaleString('en-IN');
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function post(data) {
    return $.ajax({ url: AJAX, type: 'POST', data: data, dataType: 'json' });
  }

  function loadList() {
    $('#abrList').html('<tr><td colspan="7" class="text-center text-muted py-3"><i class="fa fa-spinner fa-spin mr-1"></i> Checking orders...</td></tr>');
    post({ action: 'list', search: $('#abrSearch').val() }).done(res => {
      if (res.status !== 'success') { $('#abrList').html(`<tr><td colspan="7" class="text-danger">${esc(res.message)}</td></tr>`); return; }
      $('#abrCount').text(res.lines.length);
      if (!res.lines.length) { $('#abrList').html('<tr><td colspan="7" class="text-center good py-3"><i class="fa fa-check-circle mr-1"></i> Nothing to fix.</td></tr>'); return; }
      $('#abrList').html(res.lines.map(l => `
        <tr>
          <td><b>${esc(l.psono)}</b></td>
          <td>${esc(l.clientname)}</td>
          <td>${esc(l.productname)}</td>
          <td class="text-right">${fmt(l.order_qty)}</td>
          <td class="text-right ${l.rows_sum > l.order_qty ? 'bad' : ''}">${fmt(l.rows_sum)} <small class="text-muted">(${l.rows} rows)</small></td>
          <td>${l.kind.split(',').filter(Boolean).map(k => `<span class="kind kind-${k}">${KIND_LABEL[k] || k}</span>`).join('')}</td>
          <td><button class="btn btn-sm btn-krf abr-open" data-psono="${esc(l.psono)}" data-pid="${esc(l.productid)}">Review</button></td>
        </tr>`).join(''));
    }).fail(() => $('#abrList').html('<tr><td colspan="7" class="text-danger">Could not load the list.</td></tr>'));
  }

  function openLine(psono, pid) {
    $('#abrModalBody').html('<div class="text-center py-4"><i class="fa fa-spinner fa-spin"></i></div>');
    $('#abrModal').modal('show');
    post({ action: 'preview', psono: psono, productid: pid }).done(res => {
      if (res.status !== 'success') { $('#abrModalBody').html(`<div class="text-danger">${esc(res.message)}</div>`); return; }
      current = res.line;
      renderLine(current);
    });
  }

  function renderLine(l) {
    $('#abrModalTitle').text(`${l.psono} - ${l.productname}`);
    const basisNote = {
      loaded_trays: `<div class="note"><b>Based on loaded trays (${l.trays_found} trays).</b> Each batch gets the plants of the trays really loaded from it, and the beds show those trays. Total = order qty ${fmt(l.order_qty)}.</div>`,
      planned_beds: `<div class="note warn"><b>Nothing loaded yet for this order, so these numbers are only a suggestion</b> (each batch back to its own planned beds, total not more than the order qty ${fmt(l.order_qty)}). Change them if you know the right numbers.</div>`,
      duplicates: `<div class="note">The same batch is saved twice. The newest row is kept; the older one is cancelled.</div>`
    };
    let note = '';
    l.basis.split('+').forEach(b => { if (basisNote[b]) note += basisNote[b]; });

    const rows = l.rows.map(r => {
      const isCancel = r.changes.includes('cancel_duplicate') || r.changes.includes('cancel_no_trays');
      const changed = r.changes.length > 0;
      const why = r.changes.includes('cancel_duplicate') ? `Duplicate of row #${r.duplicate_of}` : (r.changes.includes('cancel_no_trays') ? 'No trays were loaded from this batch' : '');
      const modeSel = `<select class="form-control form-control-sm abr-mode" data-id="${r.id}" style="width:120px">
          ${isCancel ? '<option value="cancel" selected>Cancel row</option>' : (changed ? '<option value="update" selected>Fix</option>' : '')}
          <option value="skip" ${!changed ? 'selected' : ''}>Leave as is</option>
          ${!isCancel ? '<option value="cancel">Cancel row</option>' : '<option value="update">Fix instead</option>'}
        </select>`;
      return `<tr>
        <td>#${r.id}<br><small class="text-muted">${esc(r.status)}</small></td>
        <td><b>${esc(r.stockorder_no)}</b>${why ? `<br><small class="bad">${why}</small>` : ''}</td>
        <td class="text-right ${r.current.allocate_ordqty !== r.proposed.allocate_ordqty ? 'bad' : ''}">${fmt(r.current.allocate_ordqty)}</td>
        <td class="text-right">${fmt(r.current.dispatchqty)}</td>
        <td class="beds">${esc(r.current.beds)}</td>
        <td class="text-right"><input type="number" min="0" class="form-control form-control-sm num-in abr-qty" data-id="${r.id}" value="${r.proposed.allocate_ordqty}" ${isCancel ? 'disabled' : ''}></td>
        <td class="text-right"><input type="number" min="0" class="form-control form-control-sm num-in abr-dqty" data-id="${r.id}" value="${r.proposed.dispatchqty}" ${isCancel ? 'disabled' : ''}></td>
        <td class="beds good">${isCancel ? '-' : esc(r.proposed.beds)}</td>
        <td>${modeSel}</td>
      </tr>`;
    }).join('');

    $('#abrModalBody').html(`
      <div class="mb-2"><b>Client:</b> ${esc(l.clientname)} &nbsp; | &nbsp; <b>Order qty:</b> ${fmt(l.order_qty)} &nbsp; | &nbsp; <b>Trays loaded for this order:</b> ${fmt(l.trays_found)}</div>
      ${note}
      <div class="table-responsive">
        <table class="table table-sm table-bordered mb-1">
          <thead>
            <tr><th rowspan="2">Row</th><th rowspan="2">Batch</th><th colspan="3" class="text-center">Saved now</th><th colspan="3" class="text-center" style="background:#d7ecdd">After fix</th><th rowspan="2">Action</th></tr>
            <tr><th class="text-right">Qty</th><th class="text-right">Dispatched</th><th>Beds</th><th class="text-right" style="background:#d7ecdd">Qty</th><th class="text-right" style="background:#d7ecdd">Dispatched</th><th style="background:#d7ecdd">Beds</th></tr>
          </thead>
          <tbody>${rows}</tbody>
          <tfoot><tr><th colspan="2" class="text-right">Total</th><th class="text-right">${fmt(l.rows.reduce((s, r) => s + r.current.allocate_ordqty, 0))}</th><th></th><th></th>
            <th class="text-right" id="abrNewTotal"></th><th></th><th></th><th></th></tr></tfoot>
        </table>
      </div>
      <small class="text-muted">If you change a quantity, the plants on that row's beds are spread again to match it.</small>
    `);
    updateTotal();
  }

  function updateTotal() {
    let t = 0;
    // Fix -> new qty, Leave as is -> current qty, Cancel row -> 0
    $('.abr-qty').each(function () {
      const id = $(this).data('id');
      const mode = $(`.abr-mode[data-id="${id}"]`).val();
      if (mode === 'update') t += parseInt($(this).val() || 0, 10);
      else if (mode === 'skip') { const r = current.rows.find(x => x.id === id); t += r ? r.current.allocate_ordqty : 0; }
    });
    const ok = t === current.order_qty;
    $('#abrNewTotal').html(`<span class="${ok ? 'good' : 'bad'}">${fmt(t)}</span>`);
  }

  $(document).on('input change', '.abr-qty, .abr-mode', function () {
    if ($(this).hasClass('abr-mode')) {
      const id = $(this).data('id');
      const off = $(this).val() !== 'update';
      $(`.abr-qty[data-id="${id}"], .abr-dqty[data-id="${id}"]`).prop('disabled', off);
    }
    updateTotal();
  });

  $('#abrFixBtn').on('click', function () {
    if (!current) return;
    const rows = current.rows.map(r => ({
      id: r.id,
      mode: $(`.abr-mode[data-id="${r.id}"]`).val(),
      allocate_ordqty: parseInt($(`.abr-qty[data-id="${r.id}"]`).val() || 0, 10),
      dispatchqty: parseInt($(`.abr-dqty[data-id="${r.id}"]`).val() || 0, 10)
    }));
    if (!rows.some(r => r.mode !== 'skip')) { Swal.fire('Nothing selected', 'Choose Fix or Cancel row for at least one row.', 'info'); return; }
    Swal.fire({
      title: 'Fix ' + current.psono + '?',
      text: 'The selected rows will be changed. You can undo this later from "Fixed (history)".',
      icon: 'question', showCancelButton: true, confirmButtonText: 'Yes, fix it', confirmButtonColor: '#1b6e3c'
    }).then(r => {
      if (!r.isConfirmed) return;
      post({ action: 'fix', psono: current.psono, productid: current.productid, rows: JSON.stringify(rows) }).done(res => {
        if (res.status === 'success') {
          $('#abrModal').modal('hide');
          Swal.fire({ title: 'Fixed', text: res.message + ' (Fix no. ' + res.repair_no + ')', icon: 'success', confirmButtonColor: '#1b6e3c' });
          loadList();
        } else {
          Swal.fire('Not saved', res.message, 'error');
        }
      }).fail(() => Swal.fire('Error', 'Could not save.', 'error'));
    });
  });

  function loadHistory() {
    $('#abrHistory').html('<tr><td colspan="7" class="text-center text-muted py-3"><i class="fa fa-spinner fa-spin"></i></td></tr>');
    post({ action: 'history' }).done(res => {
      if (res.status !== 'success') return;
      if (!res.history.length) { $('#abrHistory').html('<tr><td colspan="7" class="text-center text-muted py-3">No fixes yet.</td></tr>'); return; }
      $('#abrHistory').html(res.history.map(h => `
        <tr>
          <td>${esc(h.repair_no)}</td>
          <td><b>${esc(h.psono)}</b></td>
          <td style="white-space:normal">${esc(h.detail)}</td>
          <td>${esc(h.fixed_by)}</td>
          <td>${esc(h.fixed_at)}</td>
          <td>${h.undone_at ? `<span class="bad">Undone</span><br><small>${esc(h.undone_by)} ${esc(h.undone_at)}</small>` : '<span class="good">Applied</span>'}</td>
          <td>${h.undone_at ? '' : `<button class="btn btn-sm btn-outline-danger abr-undo" data-no="${esc(h.repair_no)}">Undo</button>`}</td>
        </tr>`).join(''));
    });
  }

  $(document).on('click', '.abr-undo', function () {
    const no = $(this).data('no');
    Swal.fire({ title: 'Undo ' + no + '?', text: 'The rows get back the values they had before this fix.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Yes, undo', confirmButtonColor: '#b91c1c' })
      .then(r => {
        if (!r.isConfirmed) return;
        post({ action: 'undo', repair_no: no }).done(res => {
          Swal.fire(res.status === 'success' ? 'Undone' : 'Not undone', res.message, res.status === 'success' ? 'success' : 'error');
          loadHistory(); loadList();
        });
      });
  });

  $(document).on('click', '.abr-open', function () { openLine($(this).data('psono'), String($(this).data('pid'))); });
  $('#abrReload').on('click', loadList);
  let t; $('#abrSearch').on('input', () => { clearTimeout(t); t = setTimeout(loadList, 400); });
  $('.abr-tabs .btn').on('click', function () {
    $('.abr-tabs .btn').removeClass('active'); $(this).addClass('active');
    const tab = $(this).data('tab');
    $('#abrListWrap').toggle(tab === 'list'); $('#abrHistoryWrap').toggle(tab === 'history');
    if (tab === 'history') loadHistory();
  });

  loadList();
})();
</script>

<?php include('../footer.php'); ?>
