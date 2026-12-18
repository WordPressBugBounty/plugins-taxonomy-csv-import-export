/**
 * Users side of the Data Manager: export preview, import steps and the inline editor.
 * Loaded after ajax.js, which shares its helpers as window.taxocsieManager.
 */
jQuery(function ($) {
    var ui = window.taxocsieManager;
    var text = window.taxocsieUsers;
    if (!ui || !text || !$('#taxocsie-users-panel').length) {
        return;
    }

    function request(action, data) {
        return $.post(taxocsieData.ajaxUrl, $.extend({ action: action, nonce: text.nonce }, data)).then(function (response) {
            // A refused request answers with HTTP 200 and success: false; treat both the same.
            return response && response.success ? response.data : $.Deferred().reject({ responseJSON: response });
        });
    }

    function showError(xhr) {
        ui.notify('error', ui.errorText(xhr, taxocsieData.error));
    }

    // Runs the callback when the tab opens, including when it is the first visible tab.
    function onPanelOpen(selector, callback) {
        var $panel = $(selector).on('taxocsie-panel-open', callback);
        if ($panel.is(':visible')) {
            callback();
        }
    }

    // ============================================================
    // EXPORT
    // ============================================================
    var $exportForm = $('#taxocsie-user-export-form');
    var previewLimit = 50;
    var previewRequest = 0;
    var previewTotal = null;

    function updateExportBar() {
        var format = ui.formatName($('#taxocsie_user_export_format').val());
        var parts = [$exportForm.find('input[name="roles[]"]:checked').map(function () { return $(this).data('label'); }).get().join(', ') || taxocsieData.exportAllUsers, format];
        if ($exportForm.find('input[name="include_meta"]').is(':checked')) {
            parts.push(taxocsieData.exportWithMeta);
        }
        if ($exportForm.find('input[name="include_passwords"]').is(':checked')) {
            parts.push(taxocsieData.exportWithHashes);
        }
        $('#taxocsie-user-export-summary').text(parts.join(' · '));
        $('#taxocsie-user-export-submit')
            .prop('disabled', previewTotal === 0)
            .text(previewTotal === null ? ui.fillText(taxocsieData.exportDownload, format) : ui.fillText(text.downloadCount, previewTotal, format));
    }

    function loadPreview() {
        var $rows = $('#taxocsie-user-preview-rows');
        if (!$rows.length) {
            return;
        }
        var current = ++previewRequest;
        previewTotal = null;
        updateExportBar();
        $('#taxocsie-user-preview-count').text(text.loading);

        request('taxocsie_users_list', {
            roles: $exportForm.find('input[name="roles[]"]:checked').map(function () { return this.value; }).get(),
            per_page: previewLimit
        }).done(function (data) {
            if (current !== previewRequest) {
                return;
            }
            previewTotal = data.total;
            $rows.empty();
            data.rows.forEach(function (user) {
                $('<tr>').append($('<td>').text(user.name), $('<td>').text(user.roles || '—'), $('<td>').text(user.posts)).appendTo($rows);
            });
            if (!data.rows.length) {
                $('<tr>').append($('<td colspan="3">').text(text.noUsers)).appendTo($rows);
            }
            $('#taxocsie-user-preview-count').text(ui.fillText(taxocsieData.exportShowing, data.rows.length, data.total));
            updateExportBar();
        }).fail(function (xhr) {
            if (current === previewRequest) {
                $rows.empty();
                $('#taxocsie-user-preview-count').text(ui.errorText(xhr, taxocsieData.error));
            }
        });
    }

    $exportForm.on('change', updateExportBar);
    $exportForm.on('change', 'input[name="roles[]"]', loadPreview);
    updateExportBar();
    onPanelOpen('#taxocsie-user-export-panel', function () {
        if (!previewRequest) {
            loadPreview();
        }
    });

    // ============================================================
    // IMPORT
    // ============================================================
    var $importPanel = $('#taxocsie-user-import-panel');
    var $importForm = $('#taxocsie-user-import-form');
    var $importFile = $('#taxocsie_import_file');
    var $importFormat = $('#taxocsie_user_import_format');
    var $mapping = $('#taxocsie-user-mapping-rows');
    var $mappingStatus = $('#taxocsie-user-mapper-status');
    var headerRequest = 0;
    var headerAliases = {
        username: 'username', user_login: 'username', login: 'username', user_name: 'username', user: 'username',
        email: 'email', user_email: 'email', email_address: 'email', e_mail: 'email',
        password_hash: 'password_hash', user_pass: 'password_hash', password: 'password_hash',
        roles: 'roles', role: 'roles', user_role: 'roles',
        first_name: 'first_name', firstname: 'first_name',
        last_name: 'last_name', lastname: 'last_name', surname: 'last_name',
        meta: 'meta', user_meta: 'meta'
    };

    function mappedFields() {
        return $mapping.find('select').map(function () { return this.value; }).get().filter(function (value) { return value !== 'ignore'; });
    }

    // Empty when the columns are ready to import.
    function mappingProblem() {
        var fields = mappedFields();
        if (fields.some(function (field, index) { return fields.indexOf(field) !== index; })) {
            return taxocsieData.mappingDuplicate;
        }
        return fields.indexOf('username') === -1 || fields.indexOf('email') === -1 ? text.mapRequired : '';
    }

    function updateMapping() {
        var problem = mappingProblem();
        $mappingStatus.toggleClass('is-ready', !problem).toggleClass('is-error', Boolean(problem)).text(problem || taxocsieData.mappingReady);
        $mapping.find('tr').each(function () {
            var $select = $(this).find('select');
            var matched = $select.val() !== 'ignore';
            var open = !matched && Boolean($select.data('unknown'));
            $(this).find('.taxocsie-mapping-state')
                .toggleClass('is-matched', matched)
                .toggleClass('is-open', open)
                .text(matched ? taxocsieData.mappingMatched : (open ? taxocsieData.mappingChoose : taxocsieData.mappingIgnored));
        });
    }

    function renderMapping(headers) {
        var used = {};
        $mapping.empty();
        headers.forEach(function (header, index) {
            var field = headerAliases[ui.normalizeHeader(header)] || 'ignore';
            if (used[field]) {
                field = 'ignore';
            }
            used[field] = field !== 'ignore';
            var label = header || '#' + (index + 1);
            var $select = $('<select>', { name: 'user_mapping[' + index + ']', 'aria-label': label }).data('unknown', field === 'ignore');
            Object.keys(text.fields).forEach(function (key) {
                $('<option>', { value: key }).text(text.fields[key]).prop('selected', key === field).appendTo($select);
            });
            $('<tr>').append(
                $('<th scope="row">').text(label),
                $('<td>').append($('<span aria-hidden="true">').text('→ '), $select),
                $('<td>').append($('<span>', { class: 'taxocsie-mapping-state' }))
            ).appendTo($mapping);
        });
        updateMapping();
    }

    function chosenFile() {
        return $importFile[0].files && $importFile[0].files[0];
    }

    function showStep(step) {
        $importPanel.find('.taxocsie-import-stage').each(function () {
            $(this).prop('hidden', Number($(this).data('import-stage')) !== step);
        });
        $importPanel.find('.taxocsie-import-step').each(function () {
            var own = Number($(this).data('import-step'));
            $(this).toggleClass('is-complete', own < step).toggleClass('is-active', own === step);
            if (own === step) {
                $(this).attr('aria-current', 'step');
            } else {
                $(this).removeAttr('aria-current');
            }
        });
    }

    function goToStep(step) {
        var isCsv = $importFormat.val() === 'csv';
        var current = Number($importPanel.find('.taxocsie-import-step.is-active').data('import-step'));
        // Excel and JSON files have fixed field names, so there is nothing to match.
        if (step === 2 && !isCsv) {
            step = current === 1 ? 3 : 1;
        }
        if (step > 1 && !chosenFile()) {
            ui.notify('error', taxocsieData.chooseImportFile);
            showStep(1);
            $importFile.trigger('focus');
            return;
        }
        if (step > 1 && isCsv && !$mapping.children().length) {
            ui.notify('error', taxocsieData.headerReadFailed);
            showStep(1);
            return;
        }
        if (step === 3 && isCsv && mappingProblem()) {
            ui.notify('warning', mappingProblem());
            step = 2;
        }

        showStep(step);
        $importPanel.find('[data-import-stage="' + step + '"] h2').first().attr('tabindex', '-1').trigger('focus');
        if (step !== 3) {
            return;
        }

        $('#taxocsie-user-review-file').text(chosenFile().name);
        $('#taxocsie-user-review-columns-row').prop('hidden', !isCsv);
        var ignored = $mapping.find('select').length - mappedFields().length;
        $('#taxocsie-user-review-columns').text(mappedFields().map(function (field) { return text.fields[field]; }).join(', ') +
            (ignored ? ' ' + ui.fillText(taxocsieData.importIgnored, ignored) : ''));

        var formData = new FormData($importForm[0]);
        // This field starts the real import on any admin request.
        formData.delete('taxocsie_import_users');
        formData.append('action', 'taxocsie_users_check_import');
        ui.runImportCheck($('#taxocsie-user-import-check'), formData);
    }

    function updateFormat() {
        $importPanel.find('.taxocsie-import-step[data-import-step="2"]').prop('disabled', $importFormat.val() !== 'csv');
    }

    function resetFile() {
        headerRequest++;
        $mapping.empty();
        ui.showFileName($('#taxocsie-user-file-status'), chosenFile());
        showStep(1);
    }

    $importFormat.on('change', function () {
        $importFile.val('');
        resetFile();
        updateFormat();
    });

    $importFile.on('change', function () {
        var file = chosenFile();
        var extension = file ? file.name.split('.').pop().toLowerCase() : '';
        if (file && ['csv', 'xlsx', 'json'].indexOf(extension) === -1) {
            $importFile.val('');
            file = null;
            ui.notify('error', text.wrongType);
        }
        resetFile();
        if (!file) {
            return;
        }
        $importFormat.val(extension);
        updateFormat();
        if (extension !== 'csv') {
            goToStep(3);
            return;
        }

        var current = headerRequest;
        var reader = new FileReader();
        reader.onload = function () {
            if (current !== headerRequest) {
                return;
            }
            var headers = ui.readHeaders(reader.result);
            if (headers.join('').trim() === '') {
                ui.notify('error', taxocsieData.headerReadFailed);
                return;
            }
            renderMapping(headers);
            goToStep(2);
        };
        reader.onerror = function () { ui.notify('error', taxocsieData.headerReadFailed); };
        reader.readAsArrayBuffer(file.slice(0, 131072));
    });

    $mapping.on('change', 'select', function () {
        $(this).data('unknown', false);
        updateMapping();
    });
    $importPanel.on('click', '.taxocsie-import-step', function () { goToStep(Number($(this).data('import-step'))); });
    $importPanel.on('click', '[data-go-step]', function () { goToStep(Number($(this).data('go-step'))); });
    $importForm.on('submit', function (event) {
        if ($importFormat.val() === 'csv' && mappingProblem()) {
            event.preventDefault();
            goToStep(3);
            return;
        }
        $importForm.addClass('is-submitting').find('button[type="submit"]').prop('disabled', true).text(taxocsieData.importing);
    });
    updateFormat();

    // ============================================================
    // EDIT
    // ============================================================
    var $rows = $('#taxocsie-users-rows');
    var $bulk = $('#taxocsie-users-bulk');
    var edit = { page: 1, perPage: 10, dirty: Object.create(null), selected: Object.create(null), request: 0, timer: null };

    function selectedIds() {
        return Object.keys(edit.selected);
    }

    function updateSaveBar() {
        var count = Object.keys(edit.dirty).length;
        $('#taxocsie-users-save, #taxocsie-users-discard').prop('disabled', count === 0);
        $('#taxocsie-users-save').text(count ? ui.fillText(taxocsieData.massSaveCount, count) : taxocsieData.massSave);
        $('#taxocsie-users-changes').text(count ? ui.fillText(taxocsieData.massChanged, count) : taxocsieData.massUnchanged);
    }

    function closeRoleForm() {
        $('#taxocsie-users-role-form').prop('hidden', true);
        $('#taxocsie-users-role').attr('aria-expanded', 'false');
    }

    function updateSelection() {
        var ids = selectedIds();
        var $boxes = $rows.find('.taxocsie-mass-select');
        var checked = $boxes.filter(':checked').length;
        var tooMany = ids.length > text.limit;
        $('#taxocsie-users-select-all')
            .prop('checked', $boxes.length > 0 && checked === $boxes.length)
            .prop('indeterminate', checked > 0 && checked < $boxes.length);
        $bulk.prop('hidden', !ids.length);
        closeRoleForm();
        $bulk.find('button').prop('disabled', tooMany);
        $('#taxocsie-users-bulk-hint').text(ui.fillText(taxocsieData.massSelected, ids.length) + (tooMany ? ' · ' + ui.fillText(text.limitHint, text.limit) : ''));

        // Core asks there what happens to the content of the deleted users.
        var $delete = $('#taxocsie-users-delete');
        if ($delete.length) {
            if (tooMany) {
                $delete.removeAttr('href').attr('aria-disabled', 'true');
            } else {
                var url = new URL($delete.data('url'), window.location.href);
                ids.forEach(function (id) { url.searchParams.append('users[]', id); });
                $delete.attr('href', url.href).removeAttr('aria-disabled');
            }
        }
    }

    function renderRows(users) {
        $rows.empty();
        users.forEach(function (user) {
            var change = edit.dirty[user.id];
            var field = function (type, label) {
                return $('<input>', { type: 'text', class: 'taxocsie-users-' + type, 'aria-label': ui.fillText(label, user.login) })
                    .val(change ? change[type] : user[type]).attr('data-original', user[type]).prop('disabled', !user.editable);
            };
            $('<tr>').attr('data-user-id', user.id).toggleClass('is-dirty', Boolean(change)).append(
                $('<td>').append($('<input>', { type: 'checkbox', class: 'taxocsie-mass-select', 'aria-label': ui.fillText(taxocsieData.massSelectTerm, user.login) })
                    .prop('checked', Boolean(edit.selected[user.id]))),
                $('<td>').append(field('name', text.nameOf), $('<small>', { class: 'taxocsie-mass-row-status', role: 'status' }).text(change ? text.changed : '')),
                $('<td>').append(field('email', text.emailOf)),
                $('<td>').text(user.roles || '—'),
                $('<td>').text(user.posts)
            ).appendTo($rows);
        });
        updateSelection();
    }

    function loadUsers(page) {
        var current = ++edit.request;
        var role = $('input[name="taxocsie_users_role"]:checked').val();
        $('#taxocsie-users-status').text(text.loading);
        request('taxocsie_users_list', {
            roles: role ? [role] : [],
            search: $('#taxocsie-users-search').val(),
            page_number: page,
            per_page: edit.perPage
        }).done(function (data) {
            if (current !== edit.request) {
                return;
            }
            edit.page = data.page;
            renderRows(data.rows);
            $('#taxocsie-users-table-wrap').prop('hidden', data.total === 0);
            $('#taxocsie-users-empty').prop('hidden', data.total !== 0);
            $('#taxocsie-users-prev').prop('disabled', data.page <= 1);
            $('#taxocsie-users-next').prop('disabled', data.page >= data.totalPages);
            $('#taxocsie-users-page-label').text(ui.fillText(taxocsieData.massPage, data.page, data.totalPages));
            $('#taxocsie-users-status').text(ui.fillText(text.found, data.total));
        }).fail(function (xhr) {
            if (current === edit.request) {
                $('#taxocsie-users-status').text('');
                showError(xhr);
            }
        });
    }

    onPanelOpen('#taxocsie-user-edit-panel', function () {
        if (!edit.request) {
            loadUsers(1);
        }
    });

    // Filters and paging keep unsaved edits queued. A new role filter drops the selection, so no hidden user is changed.
    $('input[name="taxocsie_users_role"]').on('change', function () {
        edit.selected = Object.create(null);
        loadUsers(1);
    });
    $('#taxocsie-users-search').on('input', function () {
        window.clearTimeout(edit.timer);
        edit.timer = window.setTimeout(function () { loadUsers(1); }, 350);
    });
    $('#taxocsie-users-prev').on('click', function () { loadUsers(edit.page - 1); });
    $('#taxocsie-users-next').on('click', function () { loadUsers(edit.page + 1); });
    $('#taxocsie-users-per-page').on('change', function () {
        edit.perPage = Number(this.value);
        loadUsers(1);
    });

    $rows.on('change', '.taxocsie-mass-select', function () {
        var id = $(this).closest('tr').data('user-id');
        if (this.checked) {
            edit.selected[id] = true;
        } else {
            delete edit.selected[id];
        }
        updateSelection();
    });
    $('#taxocsie-users-select-all').on('change', function () {
        $rows.find('.taxocsie-mass-select').prop('checked', this.checked).trigger('change');
    });

    $rows.on('input', 'input[type="text"]', function () {
        var $row = $(this).closest('tr');
        var id = $row.data('user-id');
        var $name = $row.find('.taxocsie-users-name');
        var $email = $row.find('.taxocsie-users-email');
        var name = $name.val().trim();
        var email = $email.val().trim();
        var emailChanged = email !== $email.attr('data-original');
        var changed = emailChanged || name !== $name.attr('data-original');

        if (changed && !edit.dirty[id] && Object.keys(edit.dirty).length >= text.limit) {
            ui.notify('warning', text.saveFirst);
            return;
        }
        if (changed) {
            edit.dirty[id] = { id: id, name: name, email: email, emailChanged: emailChanged };
        } else {
            delete edit.dirty[id];
        }
        $row.toggleClass('is-dirty', changed).removeClass('is-error').find('.taxocsie-mass-row-status').text(changed ? text.changed : '');
        updateSaveBar();
    });

    $('#taxocsie-users-discard').on('click', function () {
        if (!window.confirm(text.discard)) {
            return;
        }
        edit.dirty = Object.create(null);
        $rows.find('tr').removeClass('is-dirty is-error').find('.taxocsie-mass-row-status').empty();
        $rows.find('input[type="text"]').each(function () { $(this).val($(this).attr('data-original')); });
        updateSaveBar();
    });

    $('#taxocsie-users-save').on('click', function () {
        var changes = Object.keys(edit.dirty).map(function (id) { return edit.dirty[id]; });
        if (!changes.length || (changes.some(function (change) { return change.emailChanged; }) && !window.confirm(text.emailConfirm))) {
            return;
        }
        $(this).prop('disabled', true);
        $('#taxocsie-users-changes').text(text.saving);
        request('taxocsie_users_save', {
            users: JSON.stringify(changes.map(function (change) { return { id: change.id, name: change.name, email: change.email }; }))
        }).done(function (data) {
            var failed = Object.keys(data.errors);
            data.updated.forEach(function (id) { delete edit.dirty[id]; });
            ui.notify(failed.length ? 'warning' : 'success', data.message);
            if (!failed.length) {
                loadUsers(edit.page);
                return;
            }
            data.updated.forEach(function (id) {
                var $row = $rows.find('tr[data-user-id="' + id + '"]').removeClass('is-dirty is-error');
                $row.find('.taxocsie-mass-row-status').empty();
                $row.find('input[type="text"]').each(function () { $(this).attr('data-original', $(this).val().trim()); });
            });
            failed.forEach(function (id) {
                $rows.find('tr[data-user-id="' + id + '"]').addClass('is-error').find('.taxocsie-mass-row-status').text(data.errors[id]);
            });
        }).fail(showError).always(updateSaveBar);
    });

    function runBulk($button, action, data) {
        $button.prop('disabled', true);
        request(action, $.extend({ user_ids: selectedIds() }, data)).done(function (result) {
            ui.notify(result.skipped ? 'warning' : 'success', result.message);
            edit.selected = Object.create(null);
            loadUsers(edit.page);
        }).fail(showError).always(function () { $button.prop('disabled', false); });
    }

    $('#taxocsie-users-role').on('click', function () {
        var opening = $('#taxocsie-users-role-form').prop('hidden');
        $('#taxocsie-users-role-form').prop('hidden', !opening);
        $(this).attr('aria-expanded', opening ? 'true' : 'false');
        if (opening) {
            $('#taxocsie-users-new-role').val('').trigger('focus');
        }
    });
    $('#taxocsie-users-role-cancel').on('click', function () {
        closeRoleForm();
        $('#taxocsie-users-role').trigger('focus');
    });
    $('#taxocsie-users-role-apply').on('click', function () {
        var $role = $('#taxocsie-users-new-role');
        if (!$role.val()) {
            ui.notify('warning', text.chooseRole);
            return;
        }
        if (window.confirm(ui.fillText(text.roleConfirm, selectedIds().length, $role.find('option:selected').text()))) {
            runBulk($(this), 'taxocsie_users_set_role', { role: $role.val() });
        }
    });
    $('#taxocsie-users-reset').on('click', function () {
        if (window.confirm(ui.fillText(text.resetConfirm, selectedIds().length))) {
            runBulk($(this), 'taxocsie_users_reset_password', {});
        }
    });
    $('#taxocsie-users-delete').on('click', function (event) {
        if (!$(this).attr('href') || (Object.keys(edit.dirty).length && !window.confirm(text.discard))) {
            event.preventDefault();
        }
    });
});
