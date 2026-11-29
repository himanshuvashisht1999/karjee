/* Procurement > Categories and sub-categories */
(function ($, P) {
    'use strict';

    var AJAX = 'ajax/category_ajax.php';
    var cats = [];
    var selected = null; // CategoryID

    function load() {
        return P.post(AJAX, { action: 'list' }).then(function (res) {
            cats = res.data || [];
            renderCats();
            renderSubs();
        }, function (msg) {
            $('#catBody').html('<tr><td colspan="6" class="proc-empty text-danger">' + P.esc(msg) + '</td></tr>');
        });
    }

    function find(id) {
        return cats.filter(function (c) { return c.id === id; })[0];
    }

    function badge(st) {
        return P.badge(st);
    }

    $('#btnExport').on('click', function () {
        var q = $('#fSearch').val().toLowerCase().trim(), s = $('#fStatus').val(), used = $('#fUsed').val() === 'used';
        var rows = [];
        cats.forEach(function (c) {
            if ((s && c.status !== s) || (used && !c.items) || (q && (c.id + ' ' + c.name).toLowerCase().indexOf(q) === -1)) { return; }
            if (!c.subcategories.length) { rows.push([c.id, c.name, '', c.items || 0, P.STATUS_TEXT[c.status] || c.status]); }
            c.subcategories.forEach(function (sc) {
                rows.push([c.id, c.name, sc.name, sc.items || 0, P.STATUS_TEXT[sc.status] || sc.status]);
            });
        });
        P.csv('Categories', [['Code', 'Category', 'Sub-category', 'Items', 'Status']].concat(rows));
    });

    function renderCats() {
        var q = $('#fSearch').val().toLowerCase().trim(), s = $('#fStatus').val(), used = $('#fUsed').val() === 'used';
        var list = cats.filter(function (c) {
            if (s && c.status !== s) { return false; }
            if (used && !c.items) { return false; }
            return !q || (c.id + ' ' + c.name).toLowerCase().indexOf(q) !== -1;
        });
        $('#fCount').html(P.showing(list.length, cats.length, 'categories'));
        if (!list.length) {
            $('#catBody').html('<tr><td colspan="6" class="proc-empty">No categories match your filters.</td></tr>');
            return;
        }
        $('#catBody').html(list.map(function (c) {
            var on = c.status === 'Active';
            return '<tr data-id="' + P.esc(c.id) + '" class="js-pick" style="cursor:pointer' + (c.id === selected ? ';box-shadow:inset 4px 0 0 #2e7d32;background:#e8f5e9' : '') + '">' +
                '<td class="font-monospace">' + P.esc(c.id) + '</td>' +
                '<td class="name">' + P.esc(c.name) + '</td>' +
                '<td class="num">' + c.subcategories.length + '</td>' +
                '<td class="num">' + (c.items || P.dash) + '</td>' +
                '<td>' + badge(c.status) + '</td>' +
                '<td class="row-actions">' +
                '<button type="button" class="btn btn-light btn-icon js-edit-cat">Edit</button> ' +
                '<button type="button" class="btn btn-light btn-icon js-toggle-cat">' + (on ? 'Stop using' : 'Use again') + '</button>' +
                '</td></tr>';
        }).join(''));
    }

    function renderSubs() {
        var c = selected ? find(selected) : null;
        $('#btnAddSub').prop('disabled', !c);
        if (!c) {
            $('#subTitle').text('Sub-categories');
            $('#subBody').html('<tr><td colspan="4" class="proc-empty">Click a category on the left to see its sub-categories.</td></tr>');
            return;
        }
        $('#subTitle').text('Sub-categories of ' + c.name);
        if (!c.subcategories.length) {
            $('#subBody').html('<tr><td colspan="4" class="proc-empty">No sub-categories yet. Click <b>Add sub-category</b>.</td></tr>');
            return;
        }
        $('#subBody').html(c.subcategories.map(function (s) {
            var on = s.status === 'Active';
            return '<tr data-id="' + s.id + '">' +
                '<td class="name">' + P.esc(s.name) + (s.description ? '<div class="muted">' + P.esc(s.description) + '</div>' : '') + '</td>' +
                '<td class="num">' + (s.items || P.dash) + '</td>' +
                '<td>' + badge(s.status) + '</td>' +
                '<td class="row-actions">' +
                '<button type="button" class="btn btn-light btn-icon js-edit-sub">Edit</button> ' +
                '<button type="button" class="btn btn-light btn-icon js-toggle-sub">' + (on ? 'Stop using' : 'Use again') + '</button>' +
                '</td></tr>';
        }).join(''));
    }

    $('#fSearch').on('input', renderCats);
    $('#fStatus, #fUsed').on('change', renderCats);

    $('#catBody').on('click', '.js-pick', function (e) {
        if ($(e.target).closest('button').length) { return; }
        selected = String($(this).data('id'));
        renderCats();
        renderSubs();
    });

    function openModal(kind, item) {
        var isCat = kind === 'category';
        $('#catForm')[0].reset();
        $('#cKind').val(kind);
        $('#cId').val(item ? item.id : '');
        $('#cParent').val(isCat ? '' : selected);
        $('#cParentGroup').toggle(!isCat);
        $('#cParentName').text(isCat ? '' : find(selected).name);
        $('#cHsnGroup').hide(); // HSN is not used in this module
        if (item) {
            $('#cName').val(item.name);
            $('#cHsn').val(item.hsn || '');
            $('#cDesc').val(item.description || '');
        }
        $('#catModalTitle').text((item ? 'Edit ' : 'Add ') + (isCat ? 'category' : 'sub-category'));
        $('#catModal').modal('show');
    }

    $('#btnAddCat').on('click', function () { openModal('category', null); });
    $('#btnAddSub').on('click', function () { openModal('subcategory', null); });
    $('#catBody').on('click', '.js-edit-cat', function () {
        openModal('category', find(String($(this).closest('tr').data('id'))));
    });
    $('#subBody').on('click', '.js-edit-sub', function () {
        var id = $(this).closest('tr').data('id');
        openModal('subcategory', find(selected).subcategories.filter(function (s) { return s.id === id; })[0]);
    });

    $('#cHsn').on('input', function () { this.value = this.value.replace(/\D/g, ''); });

    $('#catForm').on('submit', function (e) {
        e.preventDefault();
        var kind = $('#cKind').val();
        var data = $(this).serialize() + '&projectid=' + encodeURIComponent($('#catPage').data('projectid')) +
            '&action=' + (kind === 'category' ? 'save_category' : 'save_subcategory');
        var $b = $('#btnSave').prop('disabled', true);
        P.post(AJAX, data).then(function (res) {
            $('#catModal').modal('hide');
            P.toast('success', res.message);
            if (kind === 'category' && res.data && res.data.category_id) { selected = res.data.category_id; }
            load();
        }, function (msg) { P.error(msg); }).always(function () { $b.prop('disabled', false); });
    });

    function toggle(action, id, name, on, items) {
        var text = on ? (items ? items + ' item(s) are in it. They stay as they are, but you will not be able to pick it for new items.' : 'You will not be able to pick it for new items.') : '';
        P.confirm((on ? 'Stop using ' : 'Use again: ') + name + '?', text, on ? 'Stop using' : 'Use again').then(function () {
            P.post(AJAX, { action: action, id: id }).then(function (res) {
                P.toast('success', res.message);
                load();
            }, function (msg) { P.error(msg, 'Error'); });
        });
    }

    $('#catBody').on('click', '.js-toggle-cat', function () {
        var c = find(String($(this).closest('tr').data('id')));
        toggle('toggle_category', c.id, c.name, c.status === 'Active', c.items);
    });
    $('#subBody').on('click', '.js-toggle-sub', function () {
        var id = $(this).closest('tr').data('id');
        var s = find(selected).subcategories.filter(function (x) { return x.id === id; })[0];
        toggle('toggle_subcategory', s.id, s.name, s.status === 'Active', s.items);
    });

    load();
})(jQuery, window.Proc);
