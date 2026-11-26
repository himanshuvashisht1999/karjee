<?php
include('../header.php');
include_once('functions/proc_functions.php');
$focusSeed = (int) ($_GET['seed'] ?? 0);
?>
<link rel="stylesheet" href="<?php echo proc_asset('css/procurement.css'); ?>">
<style>
    .sk-box { max-height: 430px; overflow: auto; }
    .sk-box .proc-table thead th { position: sticky; top: 0; }
    .sk-status { border-radius: 10px; padding: 9px 14px; margin-bottom: 10px; font-size: 13.5px; border: 1px solid; }
    .sk-status.on { background: #ecfdf5; border-color: #a7f3d0; color: #065f46; }
    .sk-status.off { background: #fffbeb; border-color: #fde68a; color: #92400e; }
    .sk-sure { color: #047857; font-weight: 600; }
    .sk-maybe { color: #b45309; font-weight: 600; }
    tr.sk-focus td { background: #eff6ff !important; }
    .sk-arrow { color: #6b7280; padding: 0 6px; }
    .sk-toggle { cursor: pointer; user-select: none; }
</style>

<div class="proc-page" id="skPage" data-focus="<?php echo $focusSeed; ?>">

    <div class="proc-head">
        <div>
            <a class="proc-back" href="item_master.php?k=<?php echo urlencode($key); ?>" title="Back to Items"><i class="fa fa-arrow-left"></i> Back</a>
            <h4>Match seeds to items</h4>
            <div class="sub">Seed Master is the one place for seeds. Tell us which old items are the same seed; every other seed gets its own item.</div>
        </div>
    </div>

    <div class="sk-status off" id="skStatus">Loading&hellip;</div>

    <div class="proc-tiles">
        <div class="proc-tile"><div class="lbl">Matches to check</div><div class="val" id="tCheck">0</div></div>
        <div class="proc-tile"><div class="lbl">Seeds that get a new item</div><div class="val" id="tCreate">0</div></div>
        <div class="proc-tile"><div class="lbl">Item names that follow Seed Master</div><div class="val" id="tRename">0</div></div>
        <div class="proc-tile"><div class="lbl">Seeds already linked</div><div class="val" id="tLinked">0</div></div>
    </div>

    <form id="skForm" autocomplete="off">
        <div class="proc-card mb-3">
            <div class="proc-card-title">
                <span>1. Is this seed the same as this item?</span>
                <span class="muted">"Very likely" is chosen for you. Check each one and change it if it is wrong.</span>
            </div>
            <div class="sk-box">
                <table class="table proc-table">
                    <thead><tr><th>Seed (in Seed Master)</th><th>Category</th><th style="width:48%">Same as item</th><th>How sure</th></tr></thead>
                    <tbody id="checkBody"><tr><td colspan="4" class="proc-empty">Loading&hellip;</td></tr></tbody>
                </table>
            </div>
        </div>

        <div class="proc-card mb-3">
            <div class="proc-card-title sk-toggle" data-target="#createBox">
                <span>2. Seeds with no matching item: each gets a new item (unit PKT)</span>
                <span class="muted"><span id="createCount">0</span> seeds &middot; click to show</span>
            </div>
            <div class="sk-box" id="createBox" style="display:none">
                <table class="table proc-table">
                    <thead><tr><th>Seed</th><th>Category</th><th>Brand</th></tr></thead>
                    <tbody id="createBody"></tbody>
                </table>
            </div>
        </div>

        <div class="proc-card mb-3">
            <div class="proc-card-title sk-toggle" data-target="#renameBox">
                <span>3. Item names that will change to the Seed Master name</span>
                <span class="muted"><span id="renameCount">0</span> items &middot; click to show</span>
            </div>
            <div class="sk-box" id="renameBox" style="display:none">
                <table class="table proc-table">
                    <thead><tr><th>Name now (in Items)</th><th></th><th>New name (from Seed Master)</th></tr></thead>
                    <tbody id="renameBody"></tbody>
                </table>
            </div>
        </div>

        <div class="proc-savebar">
            <span class="savebar-info" id="saveInfo"></span>
            <a class="btn btn-light btn-sm" href="item_master.php?k=<?php echo urlencode($key); ?>">Cancel</a>
            <button type="submit" class="btn btn-proc btn-sm" id="btnSave"><i class="fa fa-check"></i> Save</button>
        </div>
    </form>
</div>

<?php include('../footer.php'); ?>
<script src="<?php echo proc_asset('js/proc_common.js'); ?>"></script>
<script>
(function ($, P) {
    'use strict';
    var AJAX = 'ajax/seedlink_ajax.php';
    var st = null;
    var focus = Number($('#skPage').data('focus')) || 0;

    function sure(score) {
        return score >= 1 ? '<span class="sk-sure">Very likely</span>' : '<span class="sk-maybe">Maybe</span>';
    }

    function render() {
        $('#tCheck').text(st.to_check.length);
        $('#tCreate').text(st.to_create.length);
        $('#tRename').text(st.renames.length);
        $('#tLinked').text(st.linked);
        $('#createCount').text(st.to_create.length);
        $('#renameCount').text(st.renames.length);

        if (st.on) {
            $('#skStatus').attr('class', 'sk-status on').html('<b>Seed Master sync is on.</b> New seeds get their item automatically, and seed item names follow Seed Master. ' +
                (st.to_check.length ? 'The seeds below look like an existing item, so they wait for you.' : 'Nothing is waiting.'));
            $('#btnSave').html('<i class="fa fa-check"></i> Save');
            $('#saveInfo').text('Saving links your choices. Seeds set to "Decide later" stay on this list.');
        } else {
            $('#skStatus').attr('class', 'sk-status off').html('<b>Not turned on yet.</b> Check the matches in step 1, then press <b>Save and turn on</b>. ' +
                'Seeds in step 2 then get their item, and names in step 3 change.');
            $('#btnSave').html('<i class="fa fa-check"></i> Save and turn on');
            $('#saveInfo').text('');
        }

        // 1. matches to check; an item can be the default for one seed only
        var usedDefault = {};
        if (!st.to_check.length) {
            $('#checkBody').html('<tr><td colspan="4" class="proc-empty">Nothing to check. Every seed either has an item or gets a new one.</td></tr>');
        } else {
            $('#checkBody').html(st.to_check.map(function (s) {
                var best = s.suggest[0];
                var def = 'later';
                if (best && best.score >= 1 && !usedDefault[best.item_id]) { def = String(best.item_id); usedDefault[best.item_id] = true; }
                var sugIds = {};
                var opts = '<optgroup label="Probably the same">' + s.suggest.map(function (g) {
                    sugIds[g.item_id] = true;
                    return '<option value="' + g.item_id + '">' + P.esc(g.name) + (g.score >= 1 ? '  (very likely)' : '  (maybe)') + '</option>';
                }).join('') + '</optgroup>';
                opts += '<optgroup label="Other items without a seed">' + st.items.filter(function (i) { return !sugIds[i.item_id]; }).map(function (i) {
                    return '<option value="' + i.item_id + '">' + P.esc(i.name) + '</option>';
                }).join('') + '</optgroup>';
                opts = '<option value="later">Decide later</option><option value="new">No, make a new item</option>' + opts;
                return '<tr data-seed="' + s.seed_id + '"' + (s.seed_id === focus ? ' class="sk-focus"' : '') + '>' +
                    '<td class="name">' + P.esc(s.name) + (s.brand ? '<span class="inline-note">' + P.esc(s.brand) + '</span>' : '') + '</td>' +
                    '<td>' + P.esc(s.category) + '</td>' +
                    '<td><select class="form-control form-control-sm sk-choice" name="choice[' + s.seed_id + ']" data-default="' + def + '">' + opts + '</select></td>' +
                    '<td>' + (best ? sure(best.score) : '') + '</td></tr>';
            }).join(''));
            $('#checkBody .sk-choice').each(function () { $(this).val($(this).data('default')); });
            checkDuplicates();
            var $f = $('#checkBody tr.sk-focus');
            if ($f.length) { $f[0].scrollIntoView({ block: 'center' }); }
        }

        // 2. seeds that get a new item
        $('#createBody').html(st.to_create.length ? st.to_create.map(function (s) {
            return '<tr><td class="name">' + P.esc(s.name) + '</td><td>' + P.esc(s.category) + '</td><td>' + (P.esc(s.brand) || P.dash) + '</td></tr>';
        }).join('') : '<tr><td colspan="3" class="proc-empty">None.</td></tr>');
        if (focus && st.to_create.some(function (s) { return s.seed_id === focus; })) { $('#createBox').show(); }

        // 3. renames
        $('#renameBody').html(st.renames.length ? st.renames.map(function (r) {
            return '<tr><td>' + P.esc(r.old_name) + '</td><td class="sk-arrow">&rarr;</td><td class="name">' + P.esc(r.new_name) + '</td></tr>';
        }).join('') : '<tr><td colspan="3" class="proc-empty">None.</td></tr>');
    }

    /** Mark choices that use the same item twice. */
    function checkDuplicates() {
        var count = {};
        $('#checkBody .sk-choice').each(function () { var v = this.value; if (/^\d+$/.test(v)) { count[v] = (count[v] || 0) + 1; } });
        var bad = 0;
        $('#checkBody .sk-choice').each(function () {
            var dup = /^\d+$/.test(this.value) && count[this.value] > 1;
            $(this).toggleClass('is-invalid', dup).attr('title', dup ? 'This item is chosen for another seed too' : '');
            if (dup) { bad++; }
        });
        return bad;
    }

    function load() {
        P.post(AJAX, { action: 'state' }).then(function (res) { st = res.data; render(); },
            function (msg) { $('#checkBody').html('<tr><td colspan="4" class="proc-empty text-danger">' + P.esc(msg) + '</td></tr>'); });
    }

    $('#checkBody').on('change', '.sk-choice', checkDuplicates);
    $('.sk-toggle').on('click', function () { $($(this).data('target')).toggle(); });

    $('#skForm').on('submit', function (e) {
        e.preventDefault();
        if (checkDuplicates()) { P.error('The same item is chosen for two seeds (marked in red). Each item can match only one seed.'); return; }
        var linked = $('#checkBody .sk-choice').filter(function () { return /^\d+$/.test(this.value); }).length;
        var made = $('#checkBody .sk-choice').filter(function () { return this.value === 'new'; }).length;
        var text = linked + ' seed(s) will be matched to an existing item, ' + made + ' will get a new item.';
        if (!st.on) {
            text += ' Then automatic sync is turned on: ' + st.to_create.length + ' seed(s) get a new item and ' + st.renames.length + ' item name(s) change to the Seed Master name.';
        }
        P.confirm(st.on ? 'Save these matches?' : 'Save and turn on?', text, st.on ? 'Save' : 'Save and turn on').then(function () {
            var $b = $('#btnSave').prop('disabled', true);
            P.post(AJAX, $('#skForm').serialize() + '&action=save&turn_on=1').then(function (res) {
                Swal.fire({ icon: 'success', title: 'Saved', text: res.message });
                load();
            }, function (msg) { P.error(msg); }).always(function () { $b.prop('disabled', false); });
        });
    });

    load();
})(jQuery, window.Proc);
</script>
