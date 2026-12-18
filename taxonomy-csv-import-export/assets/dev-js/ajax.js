jQuery(function ($) {

    // ============================================================
    // GLOBAL PLUGIN NOTIFICATIONS
    // ============================================================
    var taxocsieToastId = 0;

    function getNotificationText(message) {
        if (message && typeof message === 'object') {
            message = message.message || message.error || 'An unexpected error occurred.';
        }
        return $('<div>').html(String(message || '')).text().replace(/\s+/g, ' ').trim();
    }

    function dismissTaxocsieNotification($toast) {
        window.clearTimeout($toast.data('dismiss-timer'));
        $toast.removeClass('is-visible');
        window.setTimeout(function () { $toast.remove(); }, 220);
    }

    function showTaxocsieNotification(type, message, title) {
        var normalizedType = ['success', 'error', 'warning', 'info'].indexOf(type) !== -1 ? type : 'info';
        var titles = { success: 'Success', error: 'Something went wrong', warning: 'Please check', info: 'Notice' };
        var icons = { success: 'yes-alt', error: 'dismiss', warning: 'warning', info: 'info-outline' };
        var text = getNotificationText(message);
        var duration = 1500;
        var $region = $('#taxocsie-toast-region');

        if (!$region.length) {
            $region = $('<div id="taxocsie-toast-region" class="taxocsie-toast-region" aria-live="polite" aria-atomic="false"></div>');
            $('body').append($region);
        }

        var toastId = 'taxocsie-toast-' + (++taxocsieToastId);
        var $toast = $('<div class="taxocsie-toast taxocsie-toast--' + normalizedType + '" id="' + toastId + '" role="' + (normalizedType === 'error' ? 'alert' : 'status') + '">' +
            '<span class="taxocsie-toast__icon dashicons dashicons-' + icons[normalizedType] + '" aria-hidden="true"></span>' +
            '<span class="taxocsie-toast__content"><strong></strong><small></small></span>' +
            '<button type="button" class="taxocsie-toast__close" aria-label="Dismiss notification"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>' +
            '<span class="taxocsie-toast__progress" aria-hidden="true"></span>' +
        '</div>');

        $toast.find('strong').text(title || titles[normalizedType]);
        $toast.find('small').text(text);
        $toast.find('.taxocsie-toast__progress').css('animation-duration', duration + 'ms');
        $region.append($toast);

        while ($region.children('.taxocsie-toast').length > 4) {
            $region.children('.taxocsie-toast').first().remove();
        }

        window.requestAnimationFrame(function () { $toast.addClass('is-visible'); });
        $toast.data('dismiss-timer', window.setTimeout(function () {
            dismissTaxocsieNotification($toast);
        }, duration));
    }

    $(document).on('click', '.taxocsie-toast__close', function () {
        dismissTaxocsieNotification($(this).closest('.taxocsie-toast'));
    });

    $('.taxocsie-panel__notice').each(function () {
        var $notice = $(this);
        var type = $notice.hasClass('notice-error') ? 'error' :
            ($notice.hasClass('notice-warning') ? 'warning' :
            ($notice.hasClass('notice-success') ? 'success' : 'info'));
        var title = getNotificationText($notice.find('strong').first().text());
        var message = getNotificationText($notice.find('p').first().text() || $notice.text());
        if (message.length > 280) {
            message = message.substring(0, 277) + '...';
        }
        showTaxocsieNotification(type, message, title || undefined);
        $notice.remove();
    });

    // ============================================================
    // MANAGER WORKSPACE NAVIGATION
    // ============================================================

    // Fills %d / %s / %1$d style placeholders of a translated string.
    function fillText(template) {
        var values = Array.prototype.slice.call(arguments, 1);
        var next = 0;
        return String(template || '').replace(/%(?:(\d+)\$)?[ds]/g, function (match, position) {
            var value = values[position ? Number(position) - 1 : next++];
            return value === undefined ? '' : String(value);
        });
    }

    function updateManagerUrl(section, panelId) {
        if (!window.history || !window.history.replaceState) {
            return;
        }

        var url = new URL(window.location.href);
        url.searchParams.delete('preview');
        url.searchParams.delete('imported');
        url.searchParams.delete('user-imported');

        if (section === 'users') {
            url.searchParams.set('manager_view', 'users');
            url.searchParams.set('manager_action', { 'taxocsie-user-import-panel': 'import', 'taxocsie-user-edit-panel': 'edit' }[panelId] || 'export');
        } else {
            var managerView = panelId === 'taxocsie-import-panel' ? 'import' :
                (panelId === 'taxocsie-mass-edit-panel' ? 'edit' :
                (panelId === 'taxocsie-order-panel' ? 'order' : 'export'));
            url.searchParams.set('manager_view', managerView);
            url.searchParams.delete('manager_action');
        }

        window.history.replaceState({}, '', url.toString());
    }

    // Each panel loads its own data the first time it receives "taxocsie-panel-open".
    function activateManagerPanel($action, updateUrl) {
        var section = String($action.data('manager-section') || 'terms');
        var panelId = String($action.data('panel') || '');

        if (!panelId) {
            return;
        }

        $('.taxocsie-manager-section').each(function () {
            var active = $(this).data('manager-section') === section;
            $(this).toggleClass('is-active', active).attr('aria-pressed', active ? 'true' : 'false');
        });
        $('.taxocsie-manager-actions').each(function () {
            $(this).prop('hidden', $(this).data('manager-actions') !== section);
        });
        $action.siblings('.taxocsie-manager-action').removeClass('is-active').attr({ 'aria-selected': 'false', 'tabindex': '-1' });
        $action.addClass('is-active').attr({ 'aria-selected': 'true', 'tabindex': '0' });

        $('.taxocsie-manager-panel, .taxocsie-user-action-panel').prop('hidden', true);
        $('#taxocsie-users-panel').prop('hidden', section !== 'users');
        $('#' + panelId).prop('hidden', false).trigger('taxocsie-panel-open');

        if (updateUrl) {
            updateManagerUrl(section, panelId);
        }
    }

    $('.taxocsie-manager-section').on('click', function () {
        if ($(this).hasClass('is-active')) {
            return;
        }
        // Stay on the same task (export or import) when the other data type has it.
        var current = $('.taxocsie-manager-actions:not([hidden]) .taxocsie-manager-action.is-active').data('action');
        var $actions = $('.taxocsie-manager-actions[data-manager-actions="' + $(this).data('manager-section') + '"] .taxocsie-manager-action');
        var $same = $actions.filter('[data-action="' + current + '"]');
        activateManagerPanel($same.length ? $same : $actions.first(), true);
    });

    $('.taxocsie-manager-action').on('click', function () {
        activateManagerPanel($(this), true);
    });

    $('.taxocsie-manager-actions').on('keydown', '.taxocsie-manager-action', function (event) {
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
            return;
        }

        event.preventDefault();
        var $actions = $(this).closest('.taxocsie-manager-actions').find('.taxocsie-manager-action');
        var currentIndex = $actions.index(this);
        var direction = event.key === 'ArrowRight' ? 1 : -1;
        var nextIndex = (currentIndex + direction + $actions.length) % $actions.length;
        var $next = $actions.eq(nextIndex);
        activateManagerPanel($next, true);
        $next.trigger('focus');
    });

    // ============================================================
    // INLINE MASS TERM EDITOR
    // ============================================================
    var massEditorState = {
        page: 1,
        totalPages: 1,
        perPage: 10,
        dirty: Object.create(null),
        selected: Object.create(null),
        taxonomy: '',
        request: 0
    };
    var $massBulk = $('#taxocsie-mass-bulk');
    var massSearchTimer = null;
    var massParentLimit = 100;

    function massEditorMessage(key, fallback) {
        return window.taxocsieData && taxocsieData[key] ? taxocsieData[key] : fallback;
    }

    function confirmDiscardMassChanges() {
        return !Object.keys(massEditorState.dirty).length ||
            window.confirm(massEditorMessage('massUnsavedConfirm', 'Discard the unsaved term changes?'));
    }

    function updateMassSaveState() {
        var changedCount = Object.keys(massEditorState.dirty).length;
        $('#taxocsie-mass-save').prop('disabled', changedCount === 0)
            .text(changedCount ? fillText(taxocsieData.massSaveCount, changedCount) : taxocsieData.massSave);
        $('#taxocsie-mass-discard').prop('disabled', changedCount === 0);
        $('#taxocsie-mass-changes').text(changedCount ? fillText(taxocsieData.massChanged, changedCount) : taxocsieData.massUnchanged);
    }

    function updateMassSelection() {
        var ids = Object.keys(massEditorState.selected);
        var $boxes = $('#taxocsie-mass-rows .taxocsie-mass-select');
        var checked = $boxes.filter(':checked').length;
        var limit = Number($massBulk.data('delete-limit')) || 50;
        var mergeUrl = $massBulk.data('merge-url');

        $('#taxocsie-mass-select-all')
            .prop('checked', $boxes.length > 0 && checked === $boxes.length)
            .prop('indeterminate', checked > 0 && checked < $boxes.length);
        $massBulk.prop('hidden', ids.length === 0);
        closeMassParentForm();
        if (!ids.length) {
            return;
        }

        var hints = [fillText(taxocsieData.massSelected, ids.length)];
        var canDelete = ids.length <= limit;
        var deleteUrl = new URL($massBulk.data('delete-url'), window.location.href);
        deleteUrl.searchParams.set('term_ids', ids.join(','));
        deleteUrl.searchParams.set('list_taxonomy', massEditorState.taxonomy);
        setMassLink($('#taxocsie-mass-delete'), canDelete ? deleteUrl.href : '');
        if (!canDelete) {
            hints.push(fillText(taxocsieData.massDeleteLimit, limit));
        }
        var hierarchical = $('input[name="taxocsie_mass_taxonomy"]:checked').data('hierarchical') === 1;
        $('#taxocsie-mass-parent').prop({ hidden: !hierarchical, disabled: ids.length > massParentLimit });
        if (hierarchical && ids.length > massParentLimit) {
            hints.push(fillText(taxocsieData.parentLimit, massParentLimit));
        }

        if (mergeUrl) {
            var target = '';
            if (ids.length === 2) {
                // Same rule as the Duplicate Terms screen: the less used term is merged into the other.
                var first = massEditorState.selected[ids[0]];
                var second = massEditorState.selected[ids[1]];
                var source = first.count <= second.count ? first : second;
                var url = new URL(mergeUrl, window.location.href);
                url.searchParams.set('taxonomy', massEditorState.taxonomy);
                url.searchParams.set('source', source.id);
                url.searchParams.set('target', source === first ? second.id : first.id);
                url.hash = 'taxocsie-merge-impact';
                target = url.href;
            } else {
                hints.push(taxocsieData.massMergeHint);
            }
            setMassLink($('#taxocsie-mass-merge'), target);
        }
        $('#taxocsie-mass-bulk-hint').text(hints.join(' · '));
    }

    // A link without href is not focusable or clickable, so it works as a disabled state.
    function setMassLink($link, url) {
        if (url) {
            $link.attr('href', url).removeAttr('aria-disabled');
        } else {
            $link.removeAttr('href').attr('aria-disabled', 'true');
        }
    }

    function renderMassEditorRows(rows) {
        var $body = $('#taxocsie-mass-rows').empty();

        rows.forEach(function (row) {
            var id = String(row.id);
            var savedChange = massEditorState.dirty[id] || null;
            var $select = $('<input>', {
                type: 'checkbox',
                class: 'taxocsie-mass-select',
                'aria-label': fillText(taxocsieData.massSelectTerm, row.name)
            }).prop('checked', Boolean(massEditorState.selected[id])).data('term', { id: Number(row.id), count: Number(row.count) || 0 });
            var $name = $('<input>', {
                type: 'text',
                class: 'taxocsie-mass-name',
                'aria-label': fillText(taxocsieData.massNameOf, row.name)
            }).val(savedChange ? savedChange.name : row.name).attr('data-original', row.name);
            var $slug = $('<input>', {
                type: 'text',
                class: 'taxocsie-mass-slug',
                'aria-label': fillText(taxocsieData.massSlugOf, row.name)
            }).val(savedChange ? savedChange.slug : row.slug).attr('data-original', row.slug);
            var $row = $('<tr>').attr('data-term-id', id).toggleClass('is-dirty', Boolean(savedChange));

            $('<td>').append($select).appendTo($row);
            $('<td>').append($name, $('<small>', { class: 'taxocsie-mass-row-status', role: 'status' })).appendTo($row);
            $('<td>').append($slug).appendTo($row);
            $('<td>').text(row.parent || '—').appendTo($row);
            $('<td>').text(row.count).appendTo($row);
            $body.append($row);
        });
        updateMassSelection();
    }

    function loadMassEditorTerms(page) {
        var taxonomy = String($('input[name="taxocsie_mass_taxonomy"]:checked').val() || '');
        if (!taxonomy) {
            return;
        }

        if (taxonomy !== massEditorState.taxonomy) {
            massEditorState.dirty = Object.create(null);
            massEditorState.selected = Object.create(null);
            updateMassSaveState();
        }
        massEditorState.taxonomy = taxonomy;
        var request = ++massEditorState.request;
        $('#taxocsie-mass-status').text(massEditorMessage('massLoading', 'Loading terms...'));
        $('#taxocsie-mass-table-controls').prop('hidden', false);

        $.post(taxocsieData.ajaxUrl, {
            action: 'taxocsie_mass_get_terms',
            nonce: taxocsieData.massTermEditorNonce,
            taxonomy: taxonomy,
            search: $('#taxocsie-mass-search').val(),
            page_number: page,
            per_page: massEditorState.perPage
        }).done(function (response) {
            if (request !== massEditorState.request) {
                return;
            }
            if (!response || !response.success) {
                $('#taxocsie-mass-status').text('');
                showTaxocsieNotification('error', response && response.data && response.data.message ? response.data.message : taxocsieData.error);
                return;
            }

            var data = response.data;
            var total = Number(data.total) || 0;
            massEditorState.page = Number(data.page) || 1;
            massEditorState.totalPages = Number(data.totalPages) || 1;
            renderMassEditorRows(data.rows || []);
            $('#taxocsie-mass-table-wrap').prop('hidden', total === 0);
            $('#taxocsie-mass-empty').prop('hidden', total !== 0).text(massEditorMessage('massNoTerms', 'No matching terms were found.'));
            $('#taxocsie-mass-prev').prop('disabled', massEditorState.page <= 1);
            $('#taxocsie-mass-next').prop('disabled', massEditorState.page >= massEditorState.totalPages);
            $('#taxocsie-mass-page-label').text(fillText(taxocsieData.massPage, massEditorState.page, massEditorState.totalPages));
            $('#taxocsie-mass-status').text(fillText(taxocsieData.massFound, total));
            updateMassSaveState();
        }).fail(function (xhr) {
            if (request !== massEditorState.request) {
                return;
            }
            $('#taxocsie-mass-status').text('');
            var message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : taxocsieData.error;
            showTaxocsieNotification('error', message);
        });
    }

    $('#taxocsie-mass-edit-panel').on('taxocsie-panel-open', function () {
        if (!massEditorState.taxonomy) {
            loadMassEditorTerms(1);
        }
    });

    $('input[name="taxocsie_mass_taxonomy"]').on('change', function () {
        if (!confirmDiscardMassChanges()) {
            $('input[name="taxocsie_mass_taxonomy"][value="' + massEditorState.taxonomy + '"]').prop('checked', true);
            return;
        }
        window.clearTimeout(massSearchTimer);
        $('#taxocsie-mass-search').val('');
        loadMassEditorTerms(1);
    });

    // Searching and paging keep unsaved edits queued; only the taxonomy switch drops them.
    $('#taxocsie-mass-search').on('input', function () {
        window.clearTimeout(massSearchTimer);
        massSearchTimer = window.setTimeout(function () { loadMassEditorTerms(1); }, 350);
    });

    $('#taxocsie-mass-prev, #taxocsie-mass-next').on('click', function () {
        loadMassEditorTerms(massEditorState.page + (this.id === 'taxocsie-mass-next' ? 1 : -1));
    });

    $('#taxocsie-mass-per-page').on('change', function () {
        massEditorState.perPage = parseInt(this.value, 10) || 10;
        loadMassEditorTerms(1);
    });

    $('#taxocsie-mass-rows').on('change', '.taxocsie-mass-select', function () {
        var term = $(this).data('term');
        if (this.checked) {
            massEditorState.selected[term.id] = term;
        } else {
            delete massEditorState.selected[term.id];
        }
        updateMassSelection();
    });

    $('#taxocsie-mass-select-all').on('change', function () {
        $('#taxocsie-mass-rows .taxocsie-mass-select').prop('checked', this.checked).trigger('change');
    });

    // Both links open an existing review screen; nothing is deleted or merged from here.
    $massBulk.on('click', 'a', function (event) {
        if (!$(this).attr('href') || !confirmDiscardMassChanges()) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    });

    $('#taxocsie-mass-discard').on('click', function () {
        if (!confirmDiscardMassChanges()) {
            return;
        }
        massEditorState.dirty = Object.create(null);
        $('#taxocsie-mass-rows tr').each(function () {
            $(this).removeClass('is-dirty is-error').find('.taxocsie-mass-row-status').empty();
            $(this).find('.taxocsie-mass-name, .taxocsie-mass-slug').each(function () {
                $(this).val($(this).attr('data-original'));
            });
        });
        updateMassSaveState();
    });

    $('#taxocsie-mass-rows').on('input', '.taxocsie-mass-name, .taxocsie-mass-slug', function () {
        var $row = $(this).closest('tr');
        var id = String($row.data('term-id'));
        var $name = $row.find('.taxocsie-mass-name');
        var $slug = $row.find('.taxocsie-mass-slug');
        var name = String($name.val() || '').trim();
        var slug = String($slug.val() || '').trim();
        var changed = name !== String($name.attr('data-original')) || slug !== String($slug.attr('data-original'));

        if (changed) {
            if (!massEditorState.dirty[id] && Object.keys(massEditorState.dirty).length >= 100) {
                showTaxocsieNotification('warning', 'Save the current 100 changes before editing more terms.');
                return;
            }
            massEditorState.dirty[id] = { id: Number(id), name: name, slug: slug };
            $row.addClass('is-dirty').removeClass('is-error');
            $row.find('.taxocsie-mass-row-status').text('Changed');
        } else {
            delete massEditorState.dirty[id];
            $row.removeClass('is-dirty is-error');
            $row.find('.taxocsie-mass-row-status').empty();
        }
        updateMassSaveState();
    });

    $('#taxocsie-mass-save').on('click', function () {
        var changes = Object.keys(massEditorState.dirty).map(function (id) {
            return massEditorState.dirty[id];
        });
        if (!changes.length) {
            showTaxocsieNotification('info', massEditorMessage('massNoChanges', 'No term changes to save.'));
            return;
        }
        if (changes.some(function (row) { return !row.name; })) {
            showTaxocsieNotification('warning', 'Every changed term needs a name.');
            return;
        }

        $(this).prop('disabled', true);
        var releaseButton = function () {
            updateMassSaveState();
        };

        // Ask the server what the slug changes do to archive URLs before anything is saved.
        $('#taxocsie-mass-changes').text(massEditorMessage('massChecking', 'Checking URL changes...'));
        $.post(taxocsieData.ajaxUrl, {
            action: 'taxocsie_mass_preview_terms',
            nonce: taxocsieData.massTermEditorNonce,
            taxonomy: massEditorState.taxonomy,
            terms: JSON.stringify(changes)
        }).done(function (preview) {
            if (!preview || !preview.success) {
                showTaxocsieNotification('error', preview && preview.data && preview.data.message ? preview.data.message : taxocsieData.error);
                releaseButton();
                return;
            }
            var conflicts = preview.data.conflicts || {};
            var conflictIds = Object.keys(conflicts);
            if (conflictIds.length) {
                conflictIds.forEach(function (termId) {
                    var $row = $('#taxocsie-mass-rows tr[data-term-id="' + termId + '"]');
                    $row.addClass('is-error');
                    $row.find('.taxocsie-mass-row-status').text(conflicts[termId]);
                });
                showTaxocsieNotification('warning', conflicts[conflictIds[0]]);
                releaseButton();
                return;
            }
            if (preview.data.needs_confirm && !window.confirm(preview.data.message)) {
                releaseButton();
                return;
            }
            saveMassChanges(changes);
        }).fail(function (xhr) {
            showTaxocsieNotification('error', xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : taxocsieData.error);
            releaseButton();
        });
    });

    function saveMassChanges(changes) {
        $('#taxocsie-mass-changes').text(massEditorMessage('massSaving', 'Saving term changes...'));
        $.post(taxocsieData.ajaxUrl, {
            action: 'taxocsie_mass_update_terms',
            nonce: taxocsieData.massTermEditorNonce,
            taxonomy: massEditorState.taxonomy,
            terms: JSON.stringify(changes)
        }).done(function (response) {
            if (!response || !response.success) {
                showTaxocsieNotification('error', response && response.data && response.data.message ? response.data.message : taxocsieData.error);
                return;
            }

            (response.data.updated || []).forEach(function (termId) {
                delete massEditorState.dirty[String(termId)];
            });
            var errors = response.data.errors || {};
            Object.keys(errors).forEach(function (termId) {
                var $row = $('#taxocsie-mass-rows tr[data-term-id="' + termId + '"]');
                $row.addClass('is-error');
                $row.find('.taxocsie-mass-row-status').text(errors[termId]);
            });

            showTaxocsieNotification(Object.keys(errors).length ? 'warning' : 'success', response.data.message);
            if (!Object.keys(errors).length) {
                loadMassEditorTerms(massEditorState.page);
            }
        }).fail(function (xhr) {
            var message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : taxocsieData.error;
            showTaxocsieNotification('error', message);
        }).always(updateMassSaveState);
    }

    function closeMassParentForm() {
        $('#taxocsie-mass-parent-form').prop('hidden', true);
        $('#taxocsie-mass-parent').attr('aria-expanded', 'false');
    }

    $('#taxocsie-mass-parent').on('click', function () {
        if (!$('#taxocsie-mass-parent-form').prop('hidden')) {
            closeMassParentForm();
            return;
        }
        var taxonomy = massEditorState.taxonomy;
        var $select = $('#taxocsie-mass-new-parent').empty().append($('<option>', { value: '0' }).text(taxocsieData.parentTop));
        $('#taxocsie-mass-parent-form').prop('hidden', false);
        $(this).attr('aria-expanded', 'true');
        $select.trigger('focus');
        $.post(taxocsieData.ajaxUrl, {
            action: 'taxocsie_get_parent_terms',
            nonce: taxocsieData.getTermsNonce,
            taxonomy: taxonomy
        }).done(function (response) {
            if (!response || !response.success || taxonomy !== massEditorState.taxonomy) {
                return;
            }
            $select.find('option').slice(1).remove();
            (response.data.terms || []).forEach(function (term) {
                // A selected term cannot become its own parent.
                if (!massEditorState.selected[term.id]) {
                    $('<option>', { value: term.id }).text(term.name).appendTo($select);
                }
            });
        });
    });

    $('#taxocsie-mass-parent-cancel').on('click', function () {
        closeMassParentForm();
        $('#taxocsie-mass-parent').trigger('focus');
    });

    $('#taxocsie-mass-parent-apply').on('click', function () {
        var $button = $(this).prop('disabled', true);
        var request = {
            action: 'taxocsie_mass_set_parent',
            nonce: taxocsieData.massTermEditorNonce,
            taxonomy: massEditorState.taxonomy,
            term_ids: Object.keys(massEditorState.selected),
            parent: $('#taxocsie-mass-new-parent').val()
        };
        var parentName = $('#taxocsie-mass-new-parent option:selected').text();
        var release = function () { $button.prop('disabled', false); };
        var fail = function (xhr) {
            showTaxocsieNotification('error', premiumFormatError(xhr, taxocsieData.error));
            release();
        };

        // The first request only reports how many terms move and which archive URLs change.
        $.post(taxocsieData.ajaxUrl, request).done(function (preview) {
            if (!preview || !preview.success) {
                fail({ responseJSON: preview });
                return;
            }
            if (!preview.data.moves) {
                showTaxocsieNotification('info', preview.data.message);
                release();
                return;
            }
            var question = fillText(taxocsieData.parentConfirm, preview.data.moves, parentName);
            if (!window.confirm(preview.data.needs_confirm ? question + '\n\n' + preview.data.message : question)) {
                release();
                return;
            }
            $.post(taxocsieData.ajaxUrl, $.extend({ confirmed: '1' }, request)).done(function (response) {
                if (!response || !response.success) {
                    fail({ responseJSON: response });
                    return;
                }
                release();
                showTaxocsieNotification(response.data.failed ? 'warning' : 'success', response.data.message);
                massEditorState.selected = Object.create(null);
                loadMassEditorTerms(massEditorState.page);
            }).fail(fail);
        }).fail(fail);
    });

    var orderState = null;
    var draggedOrderItem = null;

    function renderOrder() {
        if (!orderState) { return; }
        var state = orderState;
        var pages = Math.max(1, Math.ceil(state.terms.length / state.pageSize));
        state.page = Math.max(1, Math.min(state.page, pages));
        var start = (state.page - 1) * state.pageSize;
        var visible = state.terms.slice(start, start + state.pageSize);
        var $trail = $('#taxocsie-order-breadcrumbs').empty();
        state.breadcrumbs.forEach(function (crumb, index) {
            if (index) { $trail.append($('<span>', { class: 'taxocsie-order-separator', 'aria-hidden': 'true' }).text('›')); }
            if (index === state.breadcrumbs.length - 1) {
                $trail.append($('<strong>').text(crumb.name));
            } else {
                $trail.append($('<button>', { type: 'button', class: 'button-link', 'data-parent-id': crumb.id }).text(crumb.name));
            }
        });
        var $list = $('#taxocsie-order-list').empty();
        visible.forEach(function (term, index) {
            var absoluteIndex = start + index;
            var $row = $('<li>', { draggable: state.saving ? 'false' : 'true', 'data-term-id': term.id });
            $row.append($('<span>', { class: 'taxocsie-order-handle', 'aria-hidden': 'true' }).text('⋮⋮'));
            $row.append($('<input>', { type: 'number', class: 'taxocsie-order-position', min: 1, max: state.terms.length, value: absoluteIndex + 1, 'aria-label': taxocsieData.orderPosition + ': ' + term.name, disabled: state.saving }));
            var $details = $('<span>', { class: 'taxocsie-order-details' });
            $details.append($('<strong>').text(term.name));
            $details.append($('<small>').text(term.count + ' ' + taxocsieData.orderItems));
            $row.append($details);
            if (state.hierarchical) {
                // Visible only while a row is being dragged: dropping on it makes the dragged term a child of this one.
                $row.append($('<span>', { class: 'taxocsie-order-into', 'data-into-id': term.id }).text(taxocsieData.orderMoveInto));
            }
            if (state.hierarchical && term.has_children) {
                $row.append($('<button>', { type: 'button', class: 'dm-button taxocsie-order-children', 'data-parent-id': term.id, disabled: state.saving }).text(taxocsieData.orderOpenChildren));
            }
            var $moves = $('<span>', { class: 'taxocsie-order-moves' });
            $moves.append($('<button>', { type: 'button', class: 'dm-button dm-button--icon', 'data-move': '-1', 'aria-label': taxocsieData.orderMoveUp + ': ' + term.name, disabled: state.saving || absoluteIndex === 0 }).text('↑'));
            $moves.append($('<button>', { type: 'button', class: 'dm-button dm-button--icon', 'data-move': '1', 'aria-label': taxocsieData.orderMoveDown + ': ' + term.name, disabled: state.saving || absoluteIndex === state.terms.length - 1 }).text('↓'));
            $row.append($moves).appendTo($list);
        });
        $('#taxocsie-order-empty').prop('hidden', visible.length !== 0);
        $('#taxocsie-order-page-label').text(taxocsieData.orderPage + ' ' + state.page + ' / ' + pages);
        $('#taxocsie-order-prev').prop('disabled', state.saving || state.page === 1);
        $('#taxocsie-order-next').prop('disabled', state.saving || state.page === pages);
        $('#taxocsie-order-pagination').prop('hidden', pages === 1);
        $('#taxocsie-order-list, #taxocsie-order-navigation').prop('hidden', false);
        $('#taxocsie-order-save, #taxocsie-order-frontend, #taxocsie-order-taxonomy, #taxocsie-order-breadcrumbs button').prop('disabled', state.saving);
        if (!state.terms.length) { $('#taxocsie-order-save').prop('disabled', true); }
        $('#taxocsie-order-sort').prop('disabled', state.saving || state.terms.length < 2);
        $('#taxocsie-order-status').text(state.terms.length + ' ' + taxocsieData.orderTerms + ' · ' + (state.dirty ? taxocsieData.orderUnsaved : taxocsieData.orderSaved));
    }

    function loadOrder(parent) {
        var taxonomy = String($('#taxocsie-order-taxonomy').val() || '');
        if (!taxonomy) {
            showTaxocsieNotification('warning', taxocsieData.massChooseTaxonomy);
            return;
        }
        $('#taxocsie-order-status').text(taxocsieData.massLoading);
        $.post(taxocsieData.ajaxUrl, { action: 'taxocsie_get_term_order', nonce: taxocsieData.termOrderingNonce, taxonomy: taxonomy, parent: parent })
            .done(function (response) {
                if (!response || !response.success) {
                    showTaxocsieNotification('error', getNotificationText(response && response.data));
                    return;
                }
                orderState = {
                    taxonomy: taxonomy, parent: response.data.parent,
                    terms: response.data.terms || [], breadcrumbs: response.data.breadcrumbs || [],
                    hierarchical: !!response.data.hierarchical, pageSize: response.data.page_size || 100,
                    page: 1, dirty: false, saving: false
                };
                $('#taxocsie-order-frontend').prop('checked', !!response.data.frontend);
                renderOrder();
            }).fail(function () { showTaxocsieNotification('error', taxocsieData.error); });
    }

    function saveOrder() {
        var deferred = $.Deferred();
        if (!orderState || orderState.saving) { return deferred.reject().promise(); }
        var state = orderState;
        var ids = state.terms.map(function (term) { return term.id; });
        var chunks = Math.max(1, Math.ceil(ids.length / state.pageSize));
        var index = 0;
        state.saving = true;
        renderOrder();
        function sendNext() {
            var offset = index * state.pageSize;
            $('#taxocsie-order-status').text(taxocsieData.orderSaving + ' ' + (index + 1) + ' / ' + chunks);
            $.post(taxocsieData.ajaxUrl, {
                action: 'taxocsie_save_term_order', nonce: taxocsieData.termOrderingNonce,
                taxonomy: state.taxonomy, parent: state.parent, offset: offset, total: ids.length,
                term_ids: ids.slice(offset, offset + state.pageSize),
                frontend: $('#taxocsie-order-frontend').is(':checked') ? '1' : '0'
            }).done(function (response) {
                if (!response || !response.success) {
                    showTaxocsieNotification('error', getNotificationText(response && response.data));
                    state.saving = false;
                    renderOrder();
                    deferred.reject();
                    return;
                }
                index++;
                if (index < chunks) { sendNext(); return; }
                state.dirty = false;
                state.saving = false;
                renderOrder();
                showTaxocsieNotification('success', taxocsieData.orderSaveComplete);
                deferred.resolve();
            }).fail(function () {
                showTaxocsieNotification('error', taxocsieData.orderSaveFailed);
                state.saving = false;
                renderOrder();
                deferred.reject();
            });
        }
        sendNext();
        return deferred.promise();
    }

    function openOrderParent(parent) {
        if (orderState && orderState.saving) { return; }
        if (orderState && orderState.dirty) {
            saveOrder().done(function () { loadOrder(parent); });
        } else { loadOrder(parent); }
    }

    $('#taxocsie-order-panel').on('taxocsie-panel-open', function () {
        if (!orderState && $('#taxocsie-order-taxonomy').val()) { loadOrder(0); }
    });
    $('#taxocsie-order-taxonomy').on('change', function () { openOrderParent(0); });
    $('#taxocsie-order-breadcrumbs').on('click', 'button[data-parent-id]', function () { openOrderParent(Number($(this).data('parent-id'))); });
    $('#taxocsie-order-list').on('click', '.taxocsie-order-children', function () { openOrderParent(Number($(this).data('parent-id'))); });
    $('#taxocsie-order-prev, #taxocsie-order-next').on('click', function () {
        if (!orderState || orderState.saving) { return; }
        orderState.page += this.id === 'taxocsie-order-prev' ? -1 : 1;
        renderOrder();
    });
    $('#taxocsie-order-list').on('click', 'button[data-move]', function () {
        if (!orderState || orderState.saving) { return; }
        var termId = Number($(this).closest('li').data('term-id'));
        var direction = Number($(this).data('move'));
        var index = orderState.terms.findIndex(function (term) { return term.id === termId; });
        var target = index + direction;
        if (index < 0 || target < 0 || target >= orderState.terms.length) { return; }
        var moved = orderState.terms[index];
        orderState.terms[index] = orderState.terms[target];
        orderState.terms[target] = moved;
        orderState.page = Math.floor(target / orderState.pageSize) + 1;
        orderState.dirty = true;
        renderOrder();
        $('#taxocsie-order-list li[data-term-id="' + moved.id + '"] button[data-move="' + direction + '"]').trigger('focus');
    });
    $('#taxocsie-order-list').on('change', '.taxocsie-order-position', function () {
        if (!orderState || orderState.saving) { return; }
        var termId = Number($(this).closest('li').data('term-id'));
        var index = orderState.terms.findIndex(function (term) { return term.id === termId; });
        var position = Number($(this).val());
        if (index < 0 || !Number.isInteger(position) || position < 1 || position > orderState.terms.length) {
            renderOrder();
            return;
        }
        var moved = orderState.terms.splice(index, 1)[0];
        orderState.terms.splice(position - 1, 0, moved);
        orderState.page = Math.floor((position - 1) / orderState.pageSize) + 1;
        orderState.dirty = true;
        renderOrder();
        $('#taxocsie-order-list li[data-term-id="' + moved.id + '"] .taxocsie-order-position').trigger('focus');
    });
    $('#taxocsie-order-list').on('dragstart', 'li', function (event) {
        if (!orderState || orderState.saving) { event.preventDefault(); return; }
        draggedOrderItem = this;
        $(this).addClass('is-dragging');
        $('#taxocsie-order-list, #taxocsie-order-breadcrumbs').addClass('is-reparenting');
        event.originalEvent.dataTransfer.effectAllowed = 'move';
        event.originalEvent.dataTransfer.setData('text/plain', String($(this).data('term-id')));
    }).on('dragover', 'li', function (event) {
        event.preventDefault();
        if (!draggedOrderItem || draggedOrderItem === this) { return; }
        var box = this.getBoundingClientRect();
        this.parentNode.insertBefore(draggedOrderItem, event.originalEvent.clientY < box.top + box.height / 2 ? this : this.nextSibling);
    }).on('drop', 'li', function (event) { event.preventDefault(); })
      .on('dragend', 'li', function () {
        $(this).removeClass('is-dragging');
        $('#taxocsie-order-list, #taxocsie-order-breadcrumbs').removeClass('is-reparenting');
        $('.is-drop-target').removeClass('is-drop-target');
        if (orderState && draggedOrderItem) {
            var start = (orderState.page - 1) * orderState.pageSize;
            var byId = {};
            orderState.terms.slice(start, start + orderState.pageSize).forEach(function (term) { byId[term.id] = term; });
            var reordered = $('#taxocsie-order-list li').map(function () { return byId[$(this).data('term-id')]; }).get();
            reordered.forEach(function (term, index) { orderState.terms[start + index] = term; });
            orderState.dirty = true;
            renderOrder();
        }
        draggedOrderItem = null;
    });
    // Re-parent by dragging a row onto "Drop to make child" (a sibling) or onto a breadcrumb (an ancestor / top level).
    function moveTermToParent(newParent) {
        if (!orderState || orderState.saving || !draggedOrderItem) { return; }
        var state = orderState;
        var termId = Number($(draggedOrderItem).data('term-id'));
        // Clear the drag state first so the list's dragend handler does not rebuild the order from the DOM.
        draggedOrderItem = null;
        $('#taxocsie-order-list, #taxocsie-order-breadcrumbs').removeClass('is-reparenting');
        $('.is-drop-target').removeClass('is-drop-target');
        state.saving = true;
        renderOrder();
        var request = { nonce: taxocsieData.termOrderingNonce, taxonomy: state.taxonomy, term_id: termId, new_parent: newParent };
        var finish = function () {
            state.saving = false;
            renderOrder();
        };
        // The server first says whether the move changes archive URLs; if so the user confirms before it happens.
        $.post(taxocsieData.ajaxUrl, $.extend({ action: 'taxocsie_preview_term_move' }, request)).done(function (preview) {
            if (!preview || !preview.success) {
                showTaxocsieNotification('error', getNotificationText(preview && preview.data));
                finish();
                return;
            }
            if (preview.data.needs_confirm && !window.confirm(preview.data.message)) {
                finish();
                return;
            }
            $.post(taxocsieData.ajaxUrl, $.extend({ action: 'taxocsie_move_term_parent' }, request)).done(function (response) {
                if (!response || !response.success) {
                    showTaxocsieNotification('error', getNotificationText(response && response.data));
                    return;
                }
                state.terms = state.terms.filter(function (term) { return term.id !== termId; });
                state.terms.forEach(function (term) { if (term.id === newParent) { term.has_children = true; } });
                showTaxocsieNotification('success', taxocsieData.orderMoved);
            }).fail(function () {
                showTaxocsieNotification('error', taxocsieData.error);
            }).always(finish);
        }).fail(function (xhr) {
            showTaxocsieNotification('error', xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : taxocsieData.error);
            finish();
        });
    }
    $('#taxocsie-order-list').on('dragover', '.taxocsie-order-into', function (event) {
        event.preventDefault();
        event.stopPropagation();
        $(this).addClass('is-drop-target');
    }).on('dragleave', '.taxocsie-order-into', function () {
        $(this).removeClass('is-drop-target');
    }).on('drop', '.taxocsie-order-into', function (event) {
        event.preventDefault();
        event.stopPropagation();
        moveTermToParent(Number($(this).data('into-id')));
    });
    $('#taxocsie-order-breadcrumbs').on('dragover', 'button[data-parent-id]', function (event) {
        if (!draggedOrderItem) { return; }
        event.preventDefault();
        $(this).addClass('is-drop-target');
    }).on('dragleave', 'button[data-parent-id]', function () {
        $(this).removeClass('is-drop-target');
    }).on('drop', 'button[data-parent-id]', function (event) {
        event.preventDefault();
        moveTermToParent(Number($(this).data('parent-id')));
    });
    $('#taxocsie-order-frontend').on('change', function () {
        if (orderState && !orderState.saving) { orderState.dirty = true; renderOrder(); }
    });
    $('#taxocsie-order-save').on('click', saveOrder);
    // Sorts the terms of the open level only; nothing is stored before "Save order".
    $('#taxocsie-order-sort').on('click', function () {
        if (!orderState || orderState.saving) { return; }
        orderState.terms.sort(function (a, b) {
            return a.name.localeCompare(b.name, undefined, { numeric: true, sensitivity: 'base' });
        });
        orderState.page = 1;
        orderState.dirty = true;
        renderOrder();
    });
    window.addEventListener('beforeunload', function (event) {
        if (orderState && (orderState.dirty || orderState.saving)) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    // ============================================================
    // CREATE TERM WORKSPACE
    // ============================================================
    $(document).on('click', '.taxocsie-taxonomy-choice', function () {
        var $choice   = $(this);
        var $workspace = $choice.closest('.taxocsie-create-workspace');

        $workspace.find('.taxocsie-taxonomy-choice')
            .removeClass('is-selected')
            .attr('aria-selected', 'false');
        $choice.addClass('is-selected').attr('aria-selected', 'true');
        $workspace.data('taxonomy', $choice.data('taxonomy'));
        $workspace.find('.taxocsie-selected-taxonomy').text($choice.data('label'));
        $workspace.find('.taxocsie-row-feedback').hide().empty();
        $workspace.find('.taxocsie-row-title').trigger('focus');
    });

    $(document).on('click', '.taxocsie-row-create-btn', function () {
        doCreateTerm($(this).closest('.taxocsie-create-workspace'));
    });

    $(document).on('keydown', '.taxocsie-row-title', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            doCreateTerm($(this).closest('.taxocsie-create-workspace'));
        }
    });

    function doCreateTerm($workspace) {
        var taxonomy    = $workspace.data('taxonomy');
        var $title      = $workspace.find('.taxocsie-row-title');
        var $desc       = $workspace.find('.taxocsie-row-desc');
        var $customLink = $workspace.find('.taxocsie-row-custom-link');
        var $btn        = $workspace.find('.taxocsie-row-create-btn');
        var $feedback   = $workspace.find('.taxocsie-row-feedback');
        var name        = $.trim($title.val());
        var description = $.trim($desc.val());
        var customLink  = $.trim($customLink.val());
        var imageId     = String($workspace.find('.taxocsie-create-image-id').val() || '');

        if (!taxonomy) {
            showRowFeedback($feedback, 'Choose a taxonomy before creating a term.', 'error');
            return;
        }

        if (!name) {
            showRowFeedback($feedback, 'Term title is required.', 'error');
            $title.focus();
            return;
        }

        $btn.prop('disabled', true).addClass('is-loading');
        $feedback.hide().empty();

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action:      'taxocsie_ajax_create_term',
                taxonomy:    taxonomy,
                name:        name,
                description: description,
                custom_link: customLink,
                image_id:   imageId,
                nonce:       taxocsieData.ajaxCreateTermNonce,
            },
            success: function (res) {
                if (!res.success) {
                    showRowFeedback($feedback, res.data, 'error');
                    return;
                }
                $title.val('');
                $desc.val('');
                $customLink.val('');
                var $imageField = $workspace.find('.taxocsie-term-image-field');
                $imageField.find('.taxocsie-create-image-id').val('');
                $imageField.find('.taxocsie-term-image-preview').empty().prop('hidden', true);
                $imageField.find('.taxocsie-remove-term-image').prop('hidden', true);
                var message = '&#10003; <strong>' + escHtml(res.data.name) + '</strong> created (slug: <code>' + escHtml(res.data.slug) + '</code>).';
                if (res.data.image_warning) {
                    message += ' Image was not saved: ' + escHtml(res.data.image_warning);
                }
                showRowFeedback($feedback, message, res.data.image_warning ? 'warning' : 'success');
            },
            error: function () {
                showRowFeedback($feedback, 'Request failed. Please try again.', 'error');
            },
            complete: function () {
                $btn.prop('disabled', false).removeClass('is-loading');
            }
        });
    }

    function showRowFeedback($el, message, type) {
        $el.hide().empty();
        showTaxocsieNotification(type, message, type === 'success' ? 'Term created' : undefined);
    }

    // ============================================================
    // EXPORT: LIVE PREVIEW AND DOWNLOAD
    // ============================================================
    var exportPreview = { request: 0, timer: null, total: null, loaded: false };
    var exportPreviewLimit = 50;

    function premiumFormatError(response, fallback) {
        if (response && response.responseJSON && response.responseJSON.data) {
            return getNotificationText(response.responseJSON.data);
        }
        return fallback;
    }

    function exportSource() {
        return $('#taxocsie-export-form input[name="taxocsie_type"]:checked');
    }

    function getExportFilterData() {
        var filters = {};
        $('#taxocsie-export-form').serializeArray().forEach(function (field) {
            if (field.name.indexOf('taxocsie_filter_') === 0) {
                filters[field.name] = field.value;
            }
        });
        return filters;
    }

    function formatName(format) {
        return { csv: 'CSV', xlsx: 'Excel', json: 'JSON' }[format] || 'CSV';
    }

    function updateExportBar() {
        var format = $('#taxocsie-export-format').val() || 'csv';
        var parts = [exportSource().data('label'), formatName(format)];
        if (format === 'csv' && $('#taxocsie-include-images').is(':checked')) {
            parts.push(taxocsieData.exportWithImages);
        }
        $('#taxocsie-export-summary').text(parts.join(' · '));
        $('#taxocsie-export-form .taxocsie-panel__btn-submit')
            .prop('disabled', exportPreview.total === 0)
            .text(exportPreview.total === null ?
                fillText(taxocsieData.exportDownload, formatName(format)) :
                fillText(taxocsieData.exportDownloadCount, exportPreview.total, formatName(format)));
    }

    function showExportPreviewMessage(note, message) {
        $('#taxocsie-export-preview-note').text(note);
        $('#taxocsie-export-preview-empty').prop('hidden', !message).text(message);
        $('#export-preview-container').prop('hidden', Boolean(message));
    }

    function renderExportPreview(rows) {
        var names = {};
        rows.forEach(function (row) { names[row.slug] = row.name; });
        var $body = $('#taxocsie-export-preview-rows').empty();
        rows.slice(0, exportPreviewLimit).forEach(function (row) {
            $('<tr>').append(
                $('<th>', { scope: 'row' }).text(row.name),
                $('<td>').text(row.parent_slug ? names[row.parent_slug] || row.parent_slug : '—'),
                $('<td>').text(row.count)
            ).appendTo($body);
        });
        exportPreview.total = rows.length;
        showExportPreviewMessage(
            fillText(taxocsieData.exportShowing, Math.min(rows.length, exportPreviewLimit), rows.length),
            rows.length ? '' : taxocsieData.massNoTerms
        );
        updateExportBar();
    }

    function loadExportPreview() {
        var taxonomy = exportSource().val();
        if (!taxonomy) {
            return;
        }
        var request = ++exportPreview.request;
        exportPreview.loaded = true;
        exportPreview.total = null;
        $('#taxocsie-export-preview-note').text(taxocsieData.massLoading);
        updateExportBar();

        $.post(taxocsieData.ajaxUrl, $.extend({
            action: 'taxocsie_preview_export',
            taxonomy: taxonomy,
            include_images: '0',
            nonce: taxocsieData.previewExportNonce
        }, getExportFilterData())).done(function (response) {
            if (request !== exportPreview.request) {
                return;
            }
            if (!response || !response.success) {
                showExportPreviewMessage('', getNotificationText(response && response.data) || taxocsieData.error);
                return;
            }
            renderExportPreview(response.data || []);
        }).fail(function () {
            if (request === exportPreview.request) {
                showExportPreviewMessage('', taxocsieData.error);
            }
        });
    }

    function loadExportParents() {
        var taxonomy = exportSource().val();
        var $parent = $('#taxocsie-filter-parent').val('any');
        $parent.find('option').not('[value="any"], [value="root"]').remove();
        if (!taxonomy) {
            return;
        }

        $.post(taxocsieData.ajaxUrl, {
            action: 'taxocsie_get_parent_terms',
            nonce: taxocsieData.getTermsNonce,
            taxonomy: taxonomy
        }).done(function (response) {
            if (!response || !response.success || taxonomy !== exportSource().val()) {
                return;
            }
            $parent.find('option[value="root"]').prop('disabled', !response.data.hierarchical);
            (response.data.terms || []).forEach(function (term) {
                $('<option>', { value: term.id }).text(term.name).appendTo($parent);
            });
        });
    }

    $('#taxocsie-export-panel').on('taxocsie-panel-open', function () {
        if (!exportPreview.loaded) {
            loadExportParents();
            loadExportPreview();
        }
    });

    $('#taxocsie-export-form input[name="taxocsie_type"]').on('change', function () {
        $('#taxocsie-filter-name').val('');
        loadExportParents();
        loadExportPreview();
    });

    $('#taxocsie-export-form').on('input change', '[name^="taxocsie_filter_"]', function () {
        window.clearTimeout(exportPreview.timer);
        exportPreview.timer = window.setTimeout(loadExportPreview, 300);
    });

    $('#taxocsie-include-images').on('change', updateExportBar);

    $('#taxocsie-export-format').on('change', function () {
        var format = $(this).val() || 'csv';
        var $imageOption = $('#taxocsie-include-images');
        $imageOption.prop('disabled', format !== 'csv' || Number($imageOption.data('available')) !== 1);
        $('#taxocsie-export-images-option').toggle(format === 'csv');
        updateExportBar();
    });

    $('#taxocsie-export-form').on('submit', function (event) {
        var format = $('#taxocsie-export-format').val() || 'csv';
        if (format === 'csv') {
            return;
        }

        event.preventDefault();
        var $button = $(this).find('.taxocsie-panel__btn-submit');
        $button.prop('disabled', true).text(taxocsieData.exportPreparing);
        $.ajax({
            url: taxocsieData.ajaxUrl,
            type: 'POST',
            data: $.extend({
                action: taxocsieData.premiumExportAction,
                nonce: taxocsieData.premiumFormatsNonce,
                taxonomy: exportSource().val(),
                format: format
            }, getExportFilterData())
        }).done(function (response) {
            if (!response.success || !response.data.download_url) {
                showTaxocsieNotification('error', getNotificationText(response.data) || 'The export could not be prepared.');
                return;
            }
            window.top.location.assign(response.data.download_url);
            showTaxocsieNotification('success', 'Your download is starting.');
        }).fail(function (response) {
            showTaxocsieNotification('error', premiumFormatError(response, 'The export request failed.'));
        }).always(updateExportBar);
    });

    // ============================================================
    // FILE UPLOAD HANDLING
    // ============================================================
    
    var $termImport = $('#taxocsie-import-panel');
    var $fileInput = $('#csv_file');
    var $fileStatus = $('#file-status');
	var $columnMapper = $('#taxocsie-column-mapper');
	var $columnMappingRows = $('#taxocsie-column-mapping-rows');
	var $columnMappingStatus = $('#taxocsie-column-mapper-status');
	var columnMappingValid = false;
	var columnMappingPending = false;
	var columnMappingRequest = 0;
    var currentImportStep = 1;
	var columnMappingFields = [
		[ 'ignore', taxocsieData.ignoreColumn ],
		[ 'name', taxocsieData.fieldName ],
		[ 'slug', taxocsieData.fieldSlug ],
		[ 'description', taxocsieData.fieldDescription ],
		[ 'parent_slug', taxocsieData.fieldParent ],
		[ 'custom_link', taxocsieData.fieldLink ],
		[ 'icon', taxocsieData.fieldIcon ],
		[ 'image_source', taxocsieData.fieldImage ],
		[ 'auto_link_keywords', taxocsieData.fieldKeywords ],
		[ 'path', taxocsieData.fieldPath ]
	];
	var columnHeaderAliases = {
		name: 'name', term_name: 'name', title: 'name',
		slug: 'slug', term_slug: 'slug',
		description: 'description', desc: 'description',
		parent: 'parent_slug', parent_slug: 'parent_slug',
		custom_link: 'custom_link', custom_url: 'custom_link', term_link: 'custom_link',
		icon: 'icon', term_icon: 'icon', dashicon: 'icon',
		image: 'image_source', image_url: 'image_source', image_source: 'image_source',
		auto_link_keywords: 'auto_link_keywords', keywords: 'auto_link_keywords', synonyms: 'auto_link_keywords',
		term_path: 'path', category_path: 'path'
	};

	// Pro Field Builder fields of the chosen taxonomy, offered as extra destinations.
	function builderFieldsForTaxonomy() {
		var all = taxocsieData.builderFields || {};
		var list = all[$('#taxonomy').val()];
		return Array.isArray(list) ? list : [];
	}

	function normalizeImportHeader(header) {
		return String(header).replace(/^\uFEFF/, '').trim().toLowerCase().replace(/[ -]/g, '_');
	}

	// Same rules as TaxoCSIE\CsvReader so column indexes match the server.
	function decodeImportBytes(buffer) {
		var bytes = new Uint8Array(buffer);
		if (0xFF === bytes[0] && 0xFE === bytes[1]) return new TextDecoder('utf-16le').decode(bytes.subarray(2));
		if (0xFE === bytes[0] && 0xFF === bytes[1]) return new TextDecoder('utf-16be').decode(bytes.subarray(2));
		try {
			return new TextDecoder('utf-8', { fatal: true }).decode(bytes, { stream: true });
		} catch (error) {
			return new TextDecoder('windows-1252').decode(bytes);
		}
	}

	function detectImportDelimiter(text) {
		var counts = { ',': 0, ';': 0, '\t': 0 };
		var quoted = false;

		for (var index = 0; index < text.length; index++) {
			var character = text.charAt(index);
			if ('"' === character) {
				quoted = !quoted;
				continue;
			}
			if (quoted) continue;
			if ('\n' === character || '\r' === character) break;
			if (Object.prototype.hasOwnProperty.call(counts, character)) counts[character]++;
		}

		var best = ',';
		[';', '\t'].forEach(function(delimiter) {
			if (counts[delimiter] > counts[best]) best = delimiter;
		});
		return best;
	}

	function parseImportCsvHeader(text) {
		var columns = [];
		var value = '';
		var quoted = false;
		var delimiter = detectImportDelimiter(text);

		for (var index = 0; index < text.length; index++) {
			var character = text.charAt(index);
			if ('"' === character) {
				if (quoted && '"' === text.charAt(index + 1)) {
					value += '"';
					index++;
				} else {
					quoted = !quoted;
				}
			} else if (delimiter === character && !quoted) {
				columns.push(value);
				value = '';
			} else if (('\n' === character || '\r' === character) && !quoted) {
				break;
			} else {
				value += character;
			}
		}

		columns.push(value);
		return columns;
	}

	function updateColumnMappingState() {
		var selected = {};
		var duplicate = false;
		var hasName = false;
		var hasPath = false;

		$columnMappingRows.find('select').each(function() {
			if ('ignore' === this.value) return;
			if (selected[this.value]) duplicate = true;
			selected[this.value] = true;
			hasName = hasName || 'name' === this.value;
			hasPath = hasPath || 'path' === this.value;
		});

		columnMappingValid = (hasName || hasPath) && !duplicate;
		$columnMappingStatus
			.toggleClass('is-ready', columnMappingValid)
			.toggleClass('is-error', !columnMappingValid)
			.text(duplicate ? taxocsieData.mappingDuplicate : ((hasName || hasPath) ? taxocsieData.mappingReady : taxocsieData.mappingNameOrPath));

		$columnMappingRows.find('tr').each(function() {
			var $select = $(this).find('select');
			var matched = 'ignore' !== $select.val();
			// Only an unknown column the user has not looked at yet asks for attention.
			var open = !matched && $select.data('unknown');
			$(this).find('.taxocsie-mapping-state')
				.toggleClass('is-matched', matched)
				.toggleClass('is-open', Boolean(open))
				.text(matched ? taxocsieData.mappingMatched : (open ? taxocsieData.mappingChoose : taxocsieData.mappingIgnored));
		});
		updateImportReview();
	}

	function renderColumnMapper(headers) {
		var used = {};
		var builderFields = builderFieldsForTaxonomy();
		var isLockedField = function(key) {
			return ( 'icon' === key && !taxocsieData.iconTransfer ) || ( 'image_source' === key && !taxocsieData.imageTransfer );
		};
		var mappingFields = columnMappingFields.concat(builderFields.map(function(field) {
			return [ field.value, field.display || String(taxocsieData.fieldCustom || '%s').replace('%s', field.label) ];
		}));
		var builderAliases = {};
		builderFields.forEach(function(field) {
			(field.aliases || []).forEach(function(alias) {
				var key = normalizeImportHeader(alias);
				if (key && !columnHeaderAliases[key] && !builderAliases[key]) builderAliases[key] = field.value;
			});
		});
		$columnMappingRows.empty();

		headers.forEach(function(header, index) {
			var normalized = normalizeImportHeader(header);
			var suggested = columnHeaderAliases[normalized] || builderAliases[normalized] || 'ignore';
			if (isLockedField(suggested)) suggested = 'ignore';
			if ('ignore' !== suggested && used[suggested]) suggested = 'ignore';
			if ('ignore' !== suggested) used[suggested] = true;

			var $row = $('<tr>');
			var sourceLabel = header || ('#' + (index + 1));
			// term_id and count are reference columns of our own export; imports always ignore them.
			var $select = $('<select>')
				.attr('name', 'column_mapping[' + index + ']')
				.attr('aria-label', sourceLabel)
				.data('unknown', 'ignore' === suggested && ['term_id', 'count'].indexOf(normalized) === -1);

			mappingFields.forEach(function(field) {
				var locked = isLockedField(field[0]);
				var label = locked ? String(taxocsieData.proOnly || '%s (Pro)').replace('%s', field[1]) : field[1];
				$('<option>').val(field[0]).text(label).prop('disabled', locked).prop('selected', field[0] === suggested).appendTo($select);
			});

			$row.append($('<th scope="row">').text(sourceLabel));
			$row.append($('<td>').append($('<span aria-hidden="true">').text('→ '), $select));
			$row.append($('<td>').append($('<span>', { class: 'taxocsie-mapping-state' })));
			$columnMappingRows.append($row);
		});

		$columnMapper.removeAttr('hidden');
		updateColumnMappingState();
	}

	function resetColumnMapper() {
		columnMappingRequest++;
		columnMappingValid = false;
		columnMappingPending = false;
		$columnMapper.attr('hidden', true);
		$columnMappingRows.empty();
		$columnMappingStatus.removeClass('is-ready is-error').empty();
	}

	function readColumnMapper(file, advance) {
		resetColumnMapper();
		if (!file || ($('#taxocsie-import-format').val() || 'csv') !== 'csv') return;
		columnMappingPending = true;
		$columnMapper.removeAttr('hidden');
		$columnMappingStatus.text(taxocsieData.mappingReading);
		var request = columnMappingRequest;

		var reader = new FileReader();
		reader.onload = function() {
			if (request !== columnMappingRequest) return;
			columnMappingPending = false;
			var headers = parseImportCsvHeader(decodeImportBytes(reader.result));
			if (!headers.length || (headers.length === 1 && !headers[0].trim())) {
				$columnMappingStatus.addClass('is-error').text(taxocsieData.headerReadFailed);
				showTaxocsieNotification('error', taxocsieData.headerReadFailed);
				return;
			}
			renderColumnMapper(headers);
			if (advance && $('#taxonomy').val()) goToImportStep(2);
		};
		reader.onerror = function() {
			if (request !== columnMappingRequest) return;
			columnMappingPending = false;
			$columnMappingStatus.addClass('is-error').text(taxocsieData.headerReadFailed);
			showTaxocsieNotification('error', taxocsieData.headerReadFailed);
		};
		reader.readAsArrayBuffer(file.slice(0, 131072));
	}

    // The format follows the chosen file, so the picker accepts every available type.
    function updatePremiumImportFormat() {
        var format = $('#taxocsie-import-format').val() || 'csv';
        var types = { csv: '.csv,.txt,text/csv,text/plain', xlsx: '.xlsx', json: '.json,application/json' };
        var accept = $('#taxocsie-import-format option:not(:disabled)').map(function () { return types[this.value]; }).get();

        $fileInput.attr('accept', accept.join(','));
        $('#taxocsie-upload-heading').text(fillText(taxocsieData.importDrop, formatName(format)));
        $('.taxocsie-csv-only-note').prop('hidden', format !== 'csv');
        $('.taxocsie-pro-format-note').prop('hidden', format === 'csv');
        $termImport.find('.taxocsie-import-step[data-import-step="2"]').prop('disabled', format !== 'csv');
    }

    $('#taxocsie-import-format').on('change', function () {
        $fileInput.val('');
        updatePremiumImportFormat();
        resetFileStatus();
    });

    function showFileName($status, file) {
        $status.empty();
        if (file) {
            $status.append(
                $('<strong>').text(file.name),
                $('<span>').text(' (' + (file.size / 1024 / 1024).toFixed(2) + ' MB)')
            );
        }
    }

    function updateFileStatus(file) {
        var extension = String(file.name).split('.').pop().toLowerCase();
        var format = 'txt' === extension ? 'csv' : extension;
        var $option = $('#taxocsie-import-format option').filter(function () { return this.value === format; });
        if (!$option.length || $option.prop('disabled')) {
            $fileInput.val('');
            resetFileStatus();
            showTaxocsieNotification('error', $option.length ? taxocsieData.importProFormat : taxocsieData.importWrongType);
            return;
        }
        $('#taxocsie-import-format').val(format);
        updatePremiumImportFormat();

        showFileName($fileStatus, file);
        updateImportWizard();
		readColumnMapper(file, true);
        if ('csv' !== format && $('#taxonomy').val()) {
            goToImportStep(3);
        }

        if (file.size > 5 * 1024 * 1024) {
            showTaxocsieNotification('info', taxocsieData.largeFileWarning);
        }
    }

    function resetFileStatus() {
        showFileName($fileStatus, null);
		resetColumnMapper();
        updateImportWizard();
    }

    function updateImportWizard() {
        var $wizard = $('#taxocsie-import-wizard-form');
        if (!$wizard.length) return;

        var hasTaxonomy = Boolean($('#taxonomy').val());
        var input = $fileInput[0];
        var hasFile = Boolean(input && input.files && input.files.length);

        if (!hasTaxonomy || !hasFile) currentImportStep = 1;

        renderImportStep();
        updateImportReview();
    }

    function renderImportStep() {
        var $steps = $termImport.find('.taxocsie-import-step');

        $termImport.find('.taxocsie-import-stage').attr('hidden', true).removeClass('is-active');
        $termImport.find('[data-import-stage="' + currentImportStep + '"]').removeAttr('hidden').addClass('is-active');

        $steps.removeClass('is-active is-complete').removeAttr('aria-current');
        $steps.each(function() {
            var step = Number($(this).data('import-step'));
            if (step < currentImportStep) $(this).addClass('is-complete');
            if (step === currentImportStep) $(this).addClass('is-active').attr('aria-current', 'step');
        });
    }

    function updateImportReview() {
        var $selected = $('#taxonomy option:selected');
        var input = $fileInput[0];
        var file = input && input.files ? input.files[0] : null;

        $('#taxocsie-review-taxonomy').text($('#taxonomy').val() ? $selected.text() : '—');
        $('#taxocsie-review-file').text(file ? file.name : '—');

        var used = $columnMappingRows.find('select').filter(function () { return this.value !== 'ignore'; });
        var labels = used.map(function () { return $(this).find('option:selected').text(); }).get();
        var ignored = $columnMappingRows.find('select').length - labels.length;
        $('#taxocsie-review-columns').text((labels.join(', ') || '—') + (ignored ? ' ' + fillText(taxocsieData.importIgnored, ignored) : ''));
    }

    function premiumImportData(action) {
        var formData = new FormData();
        formData.append('action', action);
        formData.append('nonce', taxocsieData.premiumFormatsNonce);
        formData.append('taxonomy', $('#taxonomy').val());
        formData.append('format', $('#taxocsie-import-format').val());
        formData.append('csv_file', $fileInput[0].files[0]);
        return formData;
    }

    function importCheckData() {
        if (($('#taxocsie-import-format').val() || 'csv') !== 'csv') {
            return premiumImportData(taxocsieData.premiumCheckAction);
        }
        var formData = new FormData($('#taxocsie-import-wizard-form')[0]);
        // This field starts the real import on any admin request.
        formData.delete('taxonomy_import_csv');
        formData.append('action', 'taxocsie_check_import');
        return formData;
    }

    // Fills the counts of a Check step. A failed check never blocks the import itself.
    function runImportCheck($box, formData) {
        var request = (Number($box.data('request')) || 0) + 1;
        var $tiles = $box.find('.taxocsie-import-tiles').prop('hidden', true);
        var $note = $box.find('.taxocsie-import-check__note').prop('hidden', false).removeClass('is-error').text(taxocsieData.checkRunning);

        $box.data('request', request);
        $.ajax({
            url: taxocsieData.ajaxUrl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            timeout: 300000
        }).done(function (response) {
            if (request !== $box.data('request')) {
                return;
            }
            if (!response || !response.success) {
                $note.addClass('is-error').text(premiumFormatError({ responseJSON: response }, taxocsieData.error));
                return;
            }
            $box.find('[data-check]').each(function () {
                $(this).text((Number(response.data[$(this).data('check')]) || 0).toLocaleString());
            });
            $tiles.prop('hidden', false);
            var reasons = response.data.reasons || [];
            $note.prop('hidden', !reasons.length).text(reasons.length ? fillText(taxocsieData.checkSkipped, reasons.join(' · ')) : '');
        }).fail(function (xhr) {
            if (request === $box.data('request')) {
                $note.addClass('is-error').text(premiumFormatError(xhr, taxocsieData.error));
            }
        });
    }

    function goToImportStep(targetStep) {
        var hasTaxonomy = Boolean($('#taxonomy').val());
        var input = $fileInput[0];
        var file = input && input.files ? input.files[0] : null;
        var isCsv = ($('#taxocsie-import-format').val() || 'csv') === 'csv';

        // Excel and JSON files have fixed field names, so there is nothing to match.
        if (targetStep === 2 && !isCsv) {
            targetStep = currentImportStep === 1 ? 3 : 1;
        }

        if (targetStep > 1 && !hasTaxonomy) {
            showTaxocsieNotification('error', taxocsieData.chooseDestination);
            currentImportStep = 1;
            renderImportStep();
            $('#taxonomy').trigger('focus');
            return;
        }

        if (targetStep > 1 && !file) {
            showTaxocsieNotification('error', taxocsieData.chooseImportFile);
            currentImportStep = 1;
            renderImportStep();
			$fileInput.trigger('focus');
            return;
        }

		// The header could not be read: there are no columns to show, only another file helps.
		if (targetStep > 1 && isCsv && !columnMappingPending && !$columnMappingRows.children().length) {
			showTaxocsieNotification('error', taxocsieData.headerReadFailed);
			currentImportStep = 1;
			renderImportStep();
			return;
		}

		if (targetStep > 2 && isCsv && (columnMappingPending || !columnMappingValid)) {
			showTaxocsieNotification('warning', columnMappingPending ? taxocsieData.mappingReading : ($columnMappingStatus.text() || taxocsieData.mappingNameRequired));
			currentImportStep = 2;
			renderImportStep();
			$columnMappingStatus.attr('tabindex', '-1').trigger('focus');
			return;
		}

        currentImportStep = Math.max(1, Math.min(3, targetStep));
        renderImportStep();
        updateImportReview();
        if (currentImportStep === 3) {
            runImportCheck($('#taxocsie-import-check'), importCheckData());
        }
		$termImport.find('[data-import-stage="' + currentImportStep + '"] h2').first().attr('tabindex', '-1').trigger('focus');
    }

    // Drag and drop, shared by the term and user upload areas
    $('.taxocsie-upload-section').on('dragover', function(e) {
        e.preventDefault();
        $(this).addClass('dragover');
    }).on('dragleave', function(e) {
        e.preventDefault();
        $(this).removeClass('dragover');
    }).on('drop', function(e) {
        e.preventDefault();
        $(this).removeClass('dragover');
        var files = e.originalEvent.dataTransfer.files;
        if (files.length > 0) {
            var input = $(this).find('input[type="file"]')[0];
            input.files = files;
            $(input).trigger('change');
        }
    });

    $fileInput.on('change', function() {
        if (this.files && this.files[0]) {
            updateFileStatus(this.files[0]);
        } else {
            resetFileStatus();
        }
    });

	$columnMappingRows.on('change', 'select', function() {
		$(this).data('unknown', false);
		updateColumnMappingState();
	});

    $('#taxonomy').on('change', updateImportWizard);
    // The mapper lists the chosen taxonomy's custom fields, so rebuild it when the destination changes.
    $('#taxonomy').on('change', function() {
        var chosen = $fileInput.get(0) && $fileInput.get(0).files ? $fileInput.get(0).files[0] : null;
        if (chosen) readColumnMapper(chosen);
    });

    $termImport.on('click', '.taxocsie-import-step', function() {
        goToImportStep(Number($(this).data('import-step')));
    });

    $(document).on('click', '.taxocsie-wizard-next', function() {
        goToImportStep(Number($(this).data('next-step')));
    });

    $(document).on('click', '.taxocsie-wizard-back', function() {
        goToImportStep(Number($(this).data('previous-step')));
    });

    $('#taxocsie-import-wizard-form').on('submit', function(event) {
        var $form = $(this);
        var $button = $form.find('.taxocsie-import-wizard__submit');
        var format = $('#taxocsie-import-format').val() || 'csv';

		if (format === 'csv' && (columnMappingPending || !columnMappingValid)) {
			event.preventDefault();
			showTaxocsieNotification('warning', columnMappingPending ? taxocsieData.mappingReading : ($columnMappingStatus.text() || taxocsieData.mappingNameRequired));
			goToImportStep(2);
			return;
		}

        $form.addClass('is-submitting');
        $button.prop('disabled', true).text(taxocsieData.importing);

        if (format === 'csv') {
            return;
        }

        event.preventDefault();
        var input = $fileInput[0];
        if (!input || !input.files || !input.files[0]) {
            $form.removeClass('is-submitting');
            $button.prop('disabled', false).text(taxocsieData.importStart);
            showTaxocsieNotification('error', taxocsieData.chooseImportFile);
            return;
        }

        $.ajax({
            url: taxocsieData.ajaxUrl,
            type: 'POST',
            data: premiumImportData(taxocsieData.premiumImportAction),
            processData: false,
            contentType: false,
            timeout: 300000
        }).done(function (response) {
            if (!response.success) {
                showTaxocsieNotification('error', getNotificationText(response.data) || 'The import failed.');
                return;
            }
            showTaxocsieNotification('success', response.data.message || 'Import completed.');
            $fileInput.val('');
            resetFileStatus();
        }).fail(function (response) {
            showTaxocsieNotification('error', premiumFormatError(response, 'The import request failed.'));
        }).always(function () {
            $form.removeClass('is-submitting');
            $button.prop('disabled', false).text(taxocsieData.importStart);
        });
    });

    updatePremiumImportFormat();
    updateImportWizard();

    // Shared with manager-users.js.
    window.taxocsieManager = {
        notify: showTaxocsieNotification,
        fillText: fillText,
        formatName: formatName,
        showFileName: showFileName,
        errorText: premiumFormatError,
        readHeaders: function (buffer) { return parseImportCsvHeader(decodeImportBytes(buffer)); },
        normalizeHeader: normalizeImportHeader,
        runImportCheck: runImportCheck
    };

    // ============================================================
    // DEMO GENERATOR FUNCTIONALITY
    // ============================================================

	function updateDemoStructureAvailability() {
		var $selected = $('#demo_taxonomy option:selected');
		var supportsHierarchy = $selected.data('hierarchical') === 1 || $selected.data('hierarchical') === '1';
		var $hierarchical = $('#taxocsie-demo-hierarchical, input[name="demo_structure"][value="hierarchical"]');

		$hierarchical.prop('disabled', !supportsHierarchy);
		if (!supportsHierarchy && $hierarchical.is(':checked')) {
			$('input[name="demo_structure"][value="flat"]').prop('checked', true).trigger('change');
		}
	}

	$('#demo_taxonomy').on('change', updateDemoStructureAvailability);
	updateDemoStructureAvailability();

    $(document).on('click', '.taxocsie-quick-btn', function() {
        var $btn = $(this);
        var taxonomy = $btn.data('taxonomy');
        var count = $btn.data('count');
        
        if (!taxonomy || !count) return;

        if (!confirm('Generate ' + count + ' terms in "' + taxonomy + '"? This will add new terms.')) return;

        $btn.prop('disabled', true);
        $btn.text('Generating...');

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'taxocsie_ajax_demo_generate',
                nonce: taxocsieData.demoAjaxNonce,
                taxonomy: taxonomy,
                count: count,
                structure: 'flat',
                name_format: 'prefix',
                add_description: 'true',
                skip_existing: 'false'
            },
            success: function(response) {
                $btn.prop('disabled', false);
                $btn.text('+' + count);
                if (response.success) {
                    showTaxocsieNotification('success', response.data.message);
                    setTimeout(function() { location.reload(); }, 2000);
                } else {
                    showTaxocsieNotification('error', response.data.message || 'Generation failed.');
                }
            },
            error: function() {
                $btn.prop('disabled', false);
                $btn.text('+' + count);
                showTaxocsieNotification('error', 'An error occurred. Please try again.');
            }
        });
    });

	var demoBulkBusy = false;
	var demoBulkMaxTaxonomies = 10;

	function updateDemoSelection() {
		var $boxes = $('.taxocsie-panel--demo-stats .taxocsie-demo-select-taxonomy');
		var $visible = $boxes.filter(function () { return $(this).closest('tr').is(':visible'); });
		var selected = $boxes.filter(':checked').length;
		var selectedOnPage = $visible.filter(':checked').length;
		$('.taxocsie-panel--demo-stats .taxocsie-demo-select-page')
			.prop('checked', $visible.length > 0 && selectedOnPage === $visible.length)
			.prop('indeterminate', selectedOnPage > 0 && selectedOnPage < $visible.length)
			.prop('disabled', demoBulkBusy || $visible.length === 0);
		$('.taxocsie-panel--demo-stats .taxocsie-demo-bulk-generate')
			.prop('disabled', demoBulkBusy || selected === 0)
			.find('.taxocsie-demo-bulk-generate__count').text(selected);
	}

	$(document).on('taxocsie-demo-page-changed', '.taxocsie-panel--demo-stats .taxocsie-panel__table', updateDemoSelection);
	$(document).on('change', '.taxocsie-panel--demo-stats .taxocsie-demo-select-taxonomy', function () {
		if ($('.taxocsie-panel--demo-stats .taxocsie-demo-select-taxonomy:checked').length > demoBulkMaxTaxonomies) {
			this.checked = false;
			showTaxocsieNotification('warning', taxocsieData.demoBulkLimit);
		}
		updateDemoSelection();
	});
	$(document).on('change', '.taxocsie-panel--demo-stats .taxocsie-demo-select-page', function () {
		var $visible = $('.taxocsie-panel--demo-stats .taxocsie-demo-select-taxonomy').filter(function () { return $(this).closest('tr').is(':visible'); });
		if (this.checked) {
			var selectedElsewhere = $('.taxocsie-panel--demo-stats .taxocsie-demo-select-taxonomy:checked').not($visible).length;
			var available = Math.max(0, demoBulkMaxTaxonomies - selectedElsewhere);
			$visible.prop('checked', false).slice(0, available).prop('checked', true);
			if ($visible.length > available) {
				showTaxocsieNotification('warning', taxocsieData.demoBulkLimit);
			}
		} else {
			$visible.prop('checked', false);
		}
		updateDemoSelection();
	});
	$(document).on('click', '.taxocsie-demo-bulk-generate', function () {
		if (demoBulkBusy) return;
		var taxonomies = $('.taxocsie-panel--demo-stats .taxocsie-demo-select-taxonomy:checked').map(function () { return this.value; }).get();
		if (!taxonomies.length || !window.confirm(taxocsieData.demoBulkConfirm.replace('%d', taxonomies.length))) return;
		demoBulkBusy = true;
		updateDemoSelection();
		var completed = 0;
		var failed = 0;
		var created = 0;
		function generateNext(index) {
			if (index >= taxonomies.length) {
				demoBulkBusy = false;
				updateDemoSelection();
				var message = failed
					? taxocsieData.demoBulkPartial.replace('%1$d', completed).replace('%2$d', failed)
					: taxocsieData.demoBulkSuccess.replace('%1$d', created).replace('%2$d', completed);
				showTaxocsieNotification(failed ? 'warning' : 'success', message);
				if (created) window.setTimeout(function () { location.reload(); }, 2500);
				return;
			}
			$.ajax({
				url: ajaxurl,
				type: 'POST',
				data: {
					action: 'taxocsie_ajax_demo_generate',
					nonce: taxocsieData.demoAjaxNonce,
					taxonomy: taxonomies[index],
					count: 10,
					structure: 'flat',
					name_format: 'prefix',
					add_description: 'true',
					skip_existing: 'false'
				}
			}).done(function (response) {
				if (response && response.success) {
					var results = response.data && response.data.results;
					created += parseInt(results && results.created, 10) || 0;
					if ((parseInt(results && results.errors, 10) || 0) > 0) {
						failed++;
					} else {
						completed++;
					}
				} else {
					failed++;
				}
			}).fail(function () {
				failed++;
			}).always(function () {
				generateNext(index + 1);
			});
		}
		generateNext(0);
	});

    $('#taxocsie-demo-form').on('submit', function(e) {
        e.preventDefault();

        var $btn = $('#taxocsie-demo-btn');
        var taxonomy = $('#demo_taxonomy').val();
        var count = $('#demo_count').val();

        if (!taxonomy) {
            showTaxocsieNotification('error', 'Please select a taxonomy.');
            return;
        }
        if (count < 1 || count > 500) {
            showTaxocsieNotification('error', 'Please enter a number between 1 and 500.');
            return;
        }

        $btn.prop('disabled', true);
        $btn.html('<span class="spinner is-active taxocsie-demo-generate-spinner"></span><span>Generating...</span>');

        var formData = new FormData(this);
        formData.append('action', 'taxocsie_ajax_demo_generate');
        formData.append('nonce', taxocsieData.demoAjaxNonce);

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                $btn.prop('disabled', false);
				$btn.html('<span class="dashicons dashicons-controls-play taxocsie-demo-generate-icon" aria-hidden="true"></span> Generate Demo Terms');
                if (response.success) {
                    showTaxocsieNotification('success', response.data.message);
                    setTimeout(function() { location.reload(); }, 2000);
                } else {
                    showTaxocsieNotification('error', response.data.message || 'Generation failed.');
                }
            },
            error: function() {
                $btn.prop('disabled', false);
				$btn.html('<span class="dashicons dashicons-controls-play taxocsie-demo-generate-icon" aria-hidden="true"></span> Generate Demo Terms');
                showTaxocsieNotification('error', 'An error occurred. Please try again.');
            }
        });
    });

    // ============================================================
    // EXISTING REGISTER TAXONOMY FUNCTIONALITY
    // ============================================================

    var editingTaxonomySlug = '';

    function resetRegisterTaxonomyForm() {
        editingTaxonomySlug = '';
        $('#reg-label, #reg-singular, #reg-slug, #reg-description').val('');
        $('.reg-post-type').prop('checked', false);
        $('input[name="reg-type"][value="0"]').prop('checked', true).trigger('change');
        $('#taxocsie-reg-feedback').hide().empty();
        $('#taxocsie-register-form-title').text('New taxonomy');
        $('#taxocsie-register-form-description').text('Define its labels, structure, and where it should appear.');
        $('#taxocsie-reg-submit-label').text('Register Taxonomy');
        $('#taxocsie-register-card .taxocsie-register-card__icon')
            .removeClass('dashicons-edit')
            .addClass('dashicons-plus-alt2');
    }

    function getEmptyTaxonomiesRow() {
        return '<tr class="taxocsie-empty-taxonomies"><td colspan="6">' +
            '<div class="taxocsie-empty-taxonomies__content">' +
                '<span class="taxocsie-empty-taxonomies__icon dashicons dashicons-category" aria-hidden="true"></span>' +
                '<div><strong>No custom taxonomies yet</strong>' +
                '<span>Create your first taxonomy to organize content with custom tags or categories.</span></div>' +
            '</div>' +
        '</td></tr>';
    }

    function getTaxonomyActions(data) {
        return '<div class="taxocsie-row-actions">' +
            '<button type="button" class="taxocsie-row-actions__toggle" aria-haspopup="menu" aria-expanded="false">' +
                '<span class="taxocsie-row-actions__dots" aria-hidden="true"></span>' +
                '<span class="screen-reader-text">Open actions for ' + escHtml(data.label) + '</span>' +
            '</button>' +
            '<div class="taxocsie-row-actions__menu" role="menu" hidden>' +
                '<button type="button" class="taxocsie-edit-taxonomy" role="menuitem"' +
                    ' data-slug="' + escAttr(data.slug) + '"' +
                    ' data-label="' + escAttr(data.label) + '"' +
                    ' data-singular="' + escAttr(data.singular_label || data.label) + '"' +
                    ' data-description="' + escAttr(data.description || '') + '"' +
                    ' data-hierarchical="' + (data.hierarchical ? '1' : '0') + '"' +
                    ' data-post-types="' + escAttr(JSON.stringify(data.post_types)) + '">' +
                    '<span class="dashicons dashicons-edit" aria-hidden="true"></span>Edit' +
                '</button>' +
                '<button type="button" class="taxocsie-delete-taxonomy" role="menuitem" data-slug="' + escAttr(data.slug) + '">' +
                    '<span class="dashicons dashicons-trash" aria-hidden="true"></span>Delete' +
                '</button>' +
            '</div>' +
        '</div>';
    }

    function getTaxonomyRow(data) {
        var typeLabel = data.hierarchical ? 'Categories' : 'Tags';
        return '<tr data-slug="' + escAttr(data.slug) + '">' +
            '<td class="taxocsie-select-column"><input type="checkbox" class="taxocsie-select-taxonomy" value="' + escAttr(data.slug) + '" aria-label="Select ' + escAttr(data.label) + '"></td>' +
            '<td><strong class="taxocsie-taxonomy-label">' + escHtml(data.label) + '</strong></td>' +
            '<td><code>' + escHtml(data.slug) + '</code></td>' +
            '<td><span class="taxocsie-taxonomy-type-badge">' + escHtml(typeLabel) + '</span></td>' +
            '<td><span class="taxocsie-post-types-value">' + escHtml(data.post_types.join(', ')) + '</span></td>' +
            '<td>' + getTaxonomyActions(data) + '</td>' +
        '</tr>';
    }

    var taxonomyCurrentPage = 1;
    var taxonomySortColumn = null;
    var taxonomySortDirection = 'asc';
    var bulkDeleteInProgress = false;

    function updateTaxonomySelection() {
        var $checkboxes = $('#taxocsie-reg-table .taxocsie-select-taxonomy');
        var total = $checkboxes.length;
        var selected = $checkboxes.filter(':checked').length;
        $('#taxocsie-select-all')
            .prop('checked', total > 0 && selected === total)
            .prop('indeterminate', selected > 0 && selected < total)
            .prop('disabled', bulkDeleteInProgress || total === 0);
        $checkboxes.prop('disabled', bulkDeleteInProgress);
        $('#taxocsie-selected-count').text(selected);
        $('#taxocsie-delete-selected').prop('disabled', bulkDeleteInProgress || selected === 0);
    }

    function renderTaxonomyTable() {
        var $tbody = $('#taxocsie-reg-table tbody');
        var $rows = $tbody.find('tr[data-slug]');
        var total = $rows.length;
        var perPage = parseInt($('#taxocsie-per-page').val(), 10) || 10;

        if (taxonomySortColumn !== null && total > 1) {
            var sortedRows = $rows.get().sort(function (rowA, rowB) {
                var valueA = $.trim($(rowA).children('td').eq(taxonomySortColumn + 1).text()).toLowerCase();
                var valueB = $.trim($(rowB).children('td').eq(taxonomySortColumn + 1).text()).toLowerCase();
                var comparison = valueA.localeCompare(valueB, undefined, { numeric: true, sensitivity: 'base' });
                return taxonomySortDirection === 'asc' ? comparison : -comparison;
            });
            $tbody.append(sortedRows);
            $rows = $tbody.find('tr[data-slug]');
        }

        var totalPages = Math.max(1, Math.ceil(total / perPage));
        taxonomyCurrentPage = Math.min(Math.max(1, taxonomyCurrentPage), totalPages);
        var start = (taxonomyCurrentPage - 1) * perPage;
        var end = start + perPage;

        $rows.hide().slice(start, end).show();
        $('#taxocsie-table-total').text(total);
        $('#taxocsie-current-page').text(taxonomyCurrentPage);
        $('#taxocsie-total-pages').text(totalPages);
        $('#taxocsie-page-prev').prop('disabled', taxonomyCurrentPage <= 1);
        $('#taxocsie-page-next').prop('disabled', taxonomyCurrentPage >= totalPages);
        updateTaxonomySelection();
    }

    $('#taxocsie-select-all').on('change', function () {
        $('#taxocsie-reg-table .taxocsie-select-taxonomy').prop('checked', this.checked);
        updateTaxonomySelection();
    });

    $(document).on('change', '#taxocsie-reg-table .taxocsie-select-taxonomy', updateTaxonomySelection);

    $('#taxocsie-delete-selected').on('click', function () {
        var slugs = $('#taxocsie-reg-table .taxocsie-select-taxonomy:checked').map(function () {
            return this.value;
        }).get();
        if (!slugs.length || bulkDeleteInProgress) {
            return;
        }
        if (!window.confirm(taxocsieData.bulkDeleteConfirm.replace('%d', slugs.length))) {
            return;
        }

        closeTaxonomyActionsMenu(false);
        bulkDeleteInProgress = true;
        updateTaxonomySelection();
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'taxocsie_delete_taxonomies',
                slugs: slugs,
                nonce: taxocsieData.deleteTaxonomiesNonce
            },
            success: function (res) {
                if (!res.success) {
                    showTaxocsieNotification('error', res.data || 'Could not delete the selected taxonomies.');
                    return;
                }
                var deletedSlugs = res.data.slugs || [];
                $('#taxocsie-reg-table tbody tr[data-slug]').filter(function () {
                    return deletedSlugs.indexOf($(this).attr('data-slug')) !== -1;
                }).remove();
                if (!$('#taxocsie-reg-table tbody tr[data-slug]').length) {
                    $('#taxocsie-reg-table tbody').html(getEmptyTaxonomiesRow());
                }
                renderTaxonomyTable();
                showTaxocsieNotification('success', taxocsieData.bulkDeleted.replace('%d', deletedSlugs.length), 'Taxonomies deleted');
            },
            error: function () {
                showTaxocsieNotification('error', 'Request failed. Please try again.');
            },
            complete: function () {
                bulkDeleteInProgress = false;
                updateTaxonomySelection();
            }
        });
    });

    $(document).on('click', '.taxocsie-sortable-column button', function () {
        var $heading = $(this).closest('th');
        var column = parseInt($heading.attr('data-sort-column'), 10);

        if (taxonomySortColumn === column) {
            taxonomySortDirection = taxonomySortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            taxonomySortColumn = column;
            taxonomySortDirection = 'asc';
        }

        taxonomyCurrentPage = 1;
        $('.taxocsie-sortable-column').attr('aria-sort', 'none')
            .find('.dashicons').removeClass('dashicons-arrow-up-alt2 dashicons-arrow-down-alt2').addClass('dashicons-sort');
        $heading.attr('aria-sort', taxonomySortDirection === 'asc' ? 'ascending' : 'descending');
        $heading.find('.dashicons')
            .removeClass('dashicons-sort')
            .addClass(taxonomySortDirection === 'asc' ? 'dashicons-arrow-up-alt2' : 'dashicons-arrow-down-alt2');
        closeTaxonomyActionsMenu(false);
        renderTaxonomyTable();
    });

    $('#taxocsie-per-page').on('change', function () {
        taxonomyCurrentPage = 1;
        closeTaxonomyActionsMenu(false);
        renderTaxonomyTable();
    });

    $('#taxocsie-page-prev').on('click', function () {
        if (taxonomyCurrentPage > 1) {
            taxonomyCurrentPage--;
            closeTaxonomyActionsMenu(false);
            renderTaxonomyTable();
        }
    });

    $('#taxocsie-page-next').on('click', function () {
        var total = $('#taxocsie-reg-table tbody tr[data-slug]').length;
        var perPage = parseInt($('#taxocsie-per-page').val(), 10) || 10;
        if (taxonomyCurrentPage < Math.max(1, Math.ceil(total / perPage))) {
            taxonomyCurrentPage++;
            closeTaxonomyActionsMenu(false);
            renderTaxonomyTable();
        }
    });

    function showRegisterSuccessNotification(isUpdate) {
        showTaxocsieNotification(
            'success',
            'Refresh the page to start using it.',
            isUpdate ? 'Taxonomy updated' : 'Taxonomy registered'
        );
    }

    function showRegisterTaxonomyView() {
        $('#taxocsie-reg-panel').prop('hidden', true);
        $('#taxocsie-register-card').prop('hidden', false);
        $('#taxocsie-new-taxonomy').attr('aria-expanded', 'true');
        window.requestAnimationFrame(function () {
            $('#reg-label').trigger('focus');
        });
    }

    function showRegisteredTaxonomiesView(restoreFocus) {
        $('#taxocsie-register-card').prop('hidden', true);
        $('#taxocsie-reg-panel').prop('hidden', false);
        $('#taxocsie-new-taxonomy').attr('aria-expanded', 'false');
        if (restoreFocus) {
            window.requestAnimationFrame(function () {
                $('#taxocsie-new-taxonomy').trigger('focus');
            });
        }
    }

    $('#taxocsie-new-taxonomy').on('click', function () {
        resetRegisterTaxonomyForm();
        showRegisterTaxonomyView();
    });

    function closeTaxonomyActionsMenu(restoreFocus) {
        var $menu = $('.taxocsie-row-actions__menu:not([hidden])');
        var $toggle = $menu.siblings('.taxocsie-row-actions__toggle');
        $menu.prop('hidden', true).removeAttr('style');
        $toggle.attr('aria-expanded', 'false');
        if (restoreFocus && $toggle.length) {
            $toggle.trigger('focus');
        }
    }

    $(document).on('click', '.taxocsie-row-actions__toggle', function (event) {
        event.stopPropagation();
        var $toggle = $(this);
        var $menu = $toggle.siblings('.taxocsie-row-actions__menu');
        var wasOpen = !$menu.prop('hidden');

        closeTaxonomyActionsMenu(false);
        if (wasOpen) {
            return;
        }

        var rect = this.getBoundingClientRect();
        $menu.prop('hidden', false).css({ top: 0, left: 0, visibility: 'hidden' });
        var menuWidth = $menu.outerWidth();
        var menuHeight = $menu.outerHeight();
        var top = rect.bottom + 6;
        var left = Math.max(12, rect.right - menuWidth);

        if (top + menuHeight > window.innerHeight - 12) {
            top = rect.top - menuHeight - 6;
        }

        $menu.css({ top: top, left: left, visibility: 'visible' });
        $toggle.attr('aria-expanded', 'true');
        if (event.originalEvent && event.originalEvent.detail === 0) {
            $menu.find('[role="menuitem"]').first().trigger('focus');
        }
    });

    $(document).on('click', function (event) {
        if (!$(event.target).closest('.taxocsie-row-actions').length) {
            closeTaxonomyActionsMenu(false);
        }
    });

    $(window).on('resize scroll', function () {
        closeTaxonomyActionsMenu(false);
    });

    $(document).on('click', '.taxocsie-edit-taxonomy', function () {
        var $button = $(this);
        var postTypes = [];
        try {
            postTypes = JSON.parse($button.attr('data-post-types') || '[]');
        } catch (error) {
            postTypes = [];
        }

        editingTaxonomySlug = $button.attr('data-slug') || '';
        $('#reg-label').val($button.attr('data-label') || '');
        $('#reg-singular').val($button.attr('data-singular') || '');
        $('#reg-slug').val(editingTaxonomySlug);
        $('#reg-description').val($button.attr('data-description') || '');
        $('input[name="reg-type"][value="' + ($button.attr('data-hierarchical') === '1' ? '1' : '0') + '"]')
            .prop('checked', true)
            .trigger('change');
        $('.reg-post-type').prop('checked', false).each(function () {
            $(this).prop('checked', postTypes.indexOf($(this).val()) !== -1);
        });
        $('#taxocsie-register-form-title').text('Edit taxonomy');
        $('#taxocsie-register-form-description').text('Update its labels, structure, and post type connections.');
        $('#taxocsie-reg-submit-label').text('Save Changes');
        $('#taxocsie-register-card .taxocsie-register-card__icon')
            .removeClass('dashicons-plus-alt2')
            .addClass('dashicons-edit');
        closeTaxonomyActionsMenu(false);
        showRegisterTaxonomyView();
    });

    $('#taxocsie-reg-cancel').on('click', function () {
        resetRegisterTaxonomyForm();
        showRegisteredTaxonomiesView(true);
    });

    $(document).on('keydown', function (event) {
        if (event.key !== 'Escape') {
            return;
        }
        if ($('.taxocsie-row-actions__menu:not([hidden])').length) {
            event.preventDefault();
            closeTaxonomyActionsMenu(true);
        } else if (!$('#taxocsie-register-card').prop('hidden')) {
            $('#taxocsie-reg-cancel').trigger('click');
        }
    });

    $('#reg-label').on('input', function () {
        if (editingTaxonomySlug) {
            return;
        }
        var slug = $(this).val()
            .toLowerCase()
            .replace(/[^a-z0-9\s_-]/g, '')
            .trim()
            .replace(/[\s-]+/g, '_')
            .substring(0, 32);
        $('#reg-slug').val(slug);
    });

    $(document).on('change', 'input[name="reg-type"]', function () {
        $('.taxocsie-type-option').removeClass('taxocsie-type-option--active');
        $(this).closest('.taxocsie-type-option').addClass('taxocsie-type-option--active');
    });

    $('#taxocsie-reg-submit').on('click', function () {
        var label       = $.trim($('#reg-label').val());
        var singular    = $.trim($('#reg-singular').val());
        var slug        = $.trim($('#reg-slug').val());
        var description = $.trim($('#reg-description').val());
        var hierarchical = $('input[name="reg-type"]:checked').val();
        var postTypes   = [];
        var originalSlug = editingTaxonomySlug;
        $('.reg-post-type:checked').each(function () { postTypes.push($(this).val()); });

        var $btn      = $(this);
        var $feedback = $('#taxocsie-reg-feedback');

        if (!label) { showRegFeedback($feedback, 'Label is required.', 'error'); return; }
        if (!slug)  { showRegFeedback($feedback, 'Slug is required.', 'error'); return; }
        if (!postTypes.length) { showRegFeedback($feedback, 'Please select at least one post type.', 'error'); return; }

        $btn.prop('disabled', true);
        $feedback.hide().empty();

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action:         'taxocsie_save_taxonomy',
                label:          label,
                singular_label: singular,
                slug:           slug,
                description:    description,
                hierarchical:   hierarchical,
                post_types:     postTypes,
                original_slug:  originalSlug,
                nonce:          taxocsieData.saveTaxonomyNonce,
            },
            success: function (res) {
                if (!res.success) {
                    showRegFeedback($feedback, res.data, 'error');
                    return;
                }
                var d = res.data;
                var row = getTaxonomyRow(d);
                $('#taxocsie-reg-table .taxocsie-empty-taxonomies').remove();
                if (d.updated) {
                    var wasSelected = $('#taxocsie-reg-table tbody tr[data-slug="' + d.original_slug + '"] .taxocsie-select-taxonomy').prop('checked');
                    $('#taxocsie-reg-table tbody tr[data-slug="' + d.original_slug + '"]').replaceWith(row);
                    $('#taxocsie-reg-table tbody tr[data-slug="' + d.slug + '"] .taxocsie-select-taxonomy').prop('checked', wasSelected);
                } else {
                    $('#taxocsie-reg-table tbody').append(row);
                    taxonomyCurrentPage = Math.ceil(
                        $('#taxocsie-reg-table tbody tr[data-slug]').length /
                        (parseInt($('#taxocsie-per-page').val(), 10) || 10)
                    );
                }
                renderTaxonomyTable();
                resetRegisterTaxonomyForm();
                showRegisteredTaxonomiesView(true);
                showRegisterSuccessNotification(d.updated);
            },
            error: function () {
                showRegFeedback($feedback, 'Request failed. Please try again.', 'error');
            },
            complete: function () {
                $btn.prop('disabled', false);
            }
        });
    });

    $(document).on('click', '.taxocsie-delete-taxonomy', function () {
        var slug = $(this).data('slug');
        closeTaxonomyActionsMenu(false);
        if (!window.confirm('Delete taxonomy "' + slug + '"? This cannot be undone.')) {
            return;
        }
        var $btn = $(this);
        $btn.prop('disabled', true);
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'taxocsie_delete_taxonomy',
                slug:   slug,
                nonce:  taxocsieData.deleteTaxonomyNonce,
            },
            success: function (res) {
                if (!res.success) {
                    showTaxocsieNotification('error', res.data);
                    $btn.prop('disabled', false);
                    return;
                }
                var $row = $('#taxocsie-reg-table tbody tr[data-slug="' + slug + '"]');
                $row.fadeOut(250, function () {
                    $row.remove();
                    var remaining = $('#taxocsie-reg-table tbody tr[data-slug]').length;
                    if (!remaining) {
                        $('#taxocsie-reg-table tbody').html(getEmptyTaxonomiesRow());
                    }
                    renderTaxonomyTable();
                    showTaxocsieNotification('success', 'The taxonomy was removed.', 'Taxonomy deleted');
                });
            },
            error: function () {
                showTaxocsieNotification('error', 'Request failed. Please try again.');
                $btn.prop('disabled', false);
            }
        });
    });

    function showRegFeedback($el, message, type) {
        $el.hide().empty();
        showTaxocsieNotification(type, message);
    }

    // ============================================================
    // HELPERS
    // ============================================================

    function escHtml(str) {
        return $('<div>').text(String(str)).html();
    }

    function escAttr(str) {
        return escHtml(str).replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    function enhanceTaxocsieTables(context) {
        var $context = $(context);
        var $tables = $context.filter('table.taxocsie-enhanced-table')
            .add($context.find('table.taxocsie-enhanced-table'));

        $tables.each(function () {
            var $table = $(this);
            if ($table.attr('data-taxocsie-enhanced') === 'true') {
                return;
            }
            $table.attr('data-taxocsie-enhanced', 'true');

            var $toolbar = $(
                '<div class="taxocsie-table-controls taxocsie-auto-table-controls">' +
                    '<div class="taxocsie-table-total-wrap">' +
                        '<span class="dashicons dashicons-list-view" aria-hidden="true"></span>' +
                        '<strong class="taxocsie-auto-table-total">0</strong><span>total</span>' +
                    '</div>' +
                    '<div class="taxocsie-table-pagination">' +
                        '<label>Rows per page</label>' +
                        '<select class="taxocsie-table-per-page" aria-label="Rows per page">' +
                            '<option value="5">5</option><option value="10" selected>10</option>' +
                            '<option value="20">20</option><option value="50">50</option>' +
                        '</select>' +
                        '<span class="taxocsie-page-status"><span class="taxocsie-auto-current-page">1</span> of <span class="taxocsie-auto-total-pages">1</span></span>' +
                        '<div class="taxocsie-pagination-buttons">' +
                            '<button type="button" class="taxocsie-auto-page-prev" aria-label="Previous page" disabled><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span></button>' +
                            '<button type="button" class="taxocsie-auto-page-next" aria-label="Next page" disabled><span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></button>' +
                        '</div>' +
                    '</div>' +
                '</div>'
            );
            $table.before($toolbar);
			if ($table.closest('.taxocsie-panel--demo-stats').length) {
				var $bulkButton = $('<button type="button" class="button taxocsie-demo-bulk-generate" disabled></button>');
				$bulkButton.text(taxocsieData.demoBulkGenerate + ' ')
					.append($('<span class="taxocsie-demo-bulk-generate__count"></span>').text('0'));
				$toolbar.find('.taxocsie-table-total-wrap').after($bulkButton);
			}

            var state = { page: 1, sortColumn: null, sortDirection: 'asc' };

            $table.find('thead th').each(function (columnIndex) {
                var $heading = $(this);
                if ($heading.attr('data-no-sort') === 'true') {
                    return;
                }
                var $contents = $heading.contents().detach();
                var $button = $('<button type="button"></button>');
                $button.append($contents).append('<span class="dashicons dashicons-sort" aria-hidden="true"></span>');
                $heading.addClass('taxocsie-sortable-column')
                    .attr({ 'data-sort-column': columnIndex, 'aria-sort': 'none' })
                    .append($button);
            });

            // Optional: data-page-sizes="25,50,100" and data-page-size="25" choose the rows-per-page list.
            var pageSizes = $.map(String($table.attr('data-page-sizes') || '').split(','), function (size) {
                size = parseInt(size, 10);
                return size > 0 ? size : null;
            });
            if (pageSizes.length) {
                var defaultSize = parseInt($table.attr('data-page-size'), 10) || pageSizes[0];
                var $sizeSelect = $toolbar.find('.taxocsie-table-per-page').empty();
                $.each(pageSizes, function (_, size) {
                    $sizeSelect.append($('<option></option>').val(size).text(size).prop('selected', size === defaultSize));
                });
            }

            // Optional filter: a row with data-taxocsie-filtered="1" is left out of the total and the pages.
            // Whoever sets the attribute triggers "taxocsie-table-refresh" on the table afterwards.
            function renderEnhancedTable() {
                var $allRows = $table.children('tbody').children('tr');
                var perPage = parseInt($toolbar.find('.taxocsie-table-per-page').val(), 10) || 10;

                if (state.sortColumn !== null && $allRows.length > 1) {
                    // data-sort on a cell overrides its text, so "High" can sort before "Low".
                    var sortValue = function (row) {
                        var $cell = $(row).children('td').eq(state.sortColumn);
                        var explicit = $cell.attr('data-sort');
                        return $.trim(explicit !== undefined ? explicit : $cell.text()).toLowerCase();
                    };
                    var sortedRows = $allRows.get().sort(function (rowA, rowB) {
                        var comparison = sortValue(rowA).localeCompare(sortValue(rowB), undefined, { numeric: true, sensitivity: 'base' });
                        return state.sortDirection === 'asc' ? comparison : -comparison;
                    });
                    $table.children('tbody').append(sortedRows);
                    $allRows = $table.children('tbody').children('tr');
                }

                var $rows = $allRows.not('[data-taxocsie-filtered="1"]');
                var total = $rows.length;
                var totalPages = Math.max(1, Math.ceil(total / perPage));
                state.page = Math.min(Math.max(1, state.page), totalPages);
                var start = (state.page - 1) * perPage;

                $allRows.hide();
                $rows.slice(start, start + perPage).show();
				if ($table.closest('.taxocsie-panel--demo-stats').length) {
					$table.trigger('taxocsie-demo-page-changed');
				}
                $toolbar.find('.taxocsie-auto-table-total').text(total);
                $toolbar.find('.taxocsie-auto-current-page').text(state.page);
                $toolbar.find('.taxocsie-auto-total-pages').text(totalPages);
                $toolbar.find('.taxocsie-auto-page-prev').prop('disabled', state.page <= 1);
                $toolbar.find('.taxocsie-auto-page-next').prop('disabled', state.page >= totalPages);
            }

            $table.on('click', '.taxocsie-sortable-column button', function () {
                var $heading = $(this).closest('th');
                var column = parseInt($heading.attr('data-sort-column'), 10);
                if (state.sortColumn === column) {
                    state.sortDirection = state.sortDirection === 'asc' ? 'desc' : 'asc';
                } else {
                    state.sortColumn = column;
                    state.sortDirection = 'asc';
                }
                state.page = 1;
                $table.find('.taxocsie-sortable-column').attr('aria-sort', 'none')
                    .find('.dashicons').removeClass('dashicons-arrow-up-alt2 dashicons-arrow-down-alt2').addClass('dashicons-sort');
                $heading.attr('aria-sort', state.sortDirection === 'asc' ? 'ascending' : 'descending');
                $heading.find('.dashicons').removeClass('dashicons-sort')
                    .addClass(state.sortDirection === 'asc' ? 'dashicons-arrow-up-alt2' : 'dashicons-arrow-down-alt2');
                renderEnhancedTable();
            });

            $table.on('taxocsie-table-refresh', function () {
                state.page = 1;
                renderEnhancedTable();
            });
            $toolbar.on('change', '.taxocsie-table-per-page', function () {
                state.page = 1;
                renderEnhancedTable();
            });
            $toolbar.on('click', '.taxocsie-auto-page-prev', function () {
                if (state.page > 1) {
                    state.page--;
                    renderEnhancedTable();
                }
            });
            $toolbar.on('click', '.taxocsie-auto-page-next', function () {
                state.page++;
                renderEnhancedTable();
            });

            renderEnhancedTable();
        });
    }

    function updateTermSelection() {
        var $boxes = $('.taxocsie-all-terms .taxocsie-term-select:not(:disabled)');
        var selected = $boxes.filter(':checked').length;
        $('.taxocsie-terms-select-all')
            .prop('checked', $boxes.length > 0 && selected === $boxes.length)
            .prop('indeterminate', selected > 0 && selected < $boxes.length)
            .prop('disabled', $boxes.length === 0);
        $('#taxocsie-terms-bulk-form button[type="submit"]')
            .prop('disabled', selected === 0)
            .find('.taxocsie-delete-selected__count').text(selected);
    }

    $('.taxocsie-all-terms').on('change', '.taxocsie-terms-select-all', function () {
        $('.taxocsie-all-terms .taxocsie-term-select:not(:disabled)').prop('checked', this.checked);
        updateTermSelection();
    }).on('change', '.taxocsie-term-select', updateTermSelection)
    .on('change', '#taxocsie-terms-per-page', function () {
        var url = new URL(window.location.href);
        url.searchParams.set('per_page', this.value);
        url.searchParams.delete('paged');
        url.searchParams.delete('taxocsie_embed');
        window.top.location.assign(url.toString());
    }).on('click', '.taxocsie-terms-page-prev, .taxocsie-terms-page-next', function () {
        if (!this.disabled) {
            var url = new URL($(this).attr('data-url'), window.location.href);
            url.searchParams.delete('taxocsie_embed');
            window.top.location.assign(url.toString());
        }
    }).on('submit', '#taxocsie-terms-bulk-form', function (event) {
        // Submitting opens the impact review page; the server asks for confirmation there.
        if (!$('.taxocsie-all-terms .taxocsie-term-select:checked').length) {
            event.preventDefault();
        }
    }).on('click', '.taxocsie-term-edit-toggle', function () {
        var $button = $(this);
        var $row = $('#' + $button.attr('data-target'));
        var opening = $row.prop('hidden');
        $('.taxocsie-term-edit-row').prop('hidden', true);
        $('.taxocsie-term-edit-toggle').attr('aria-expanded', 'false');
        $row.prop('hidden', !opening);
        $button.attr('aria-expanded', opening ? 'true' : 'false');
        if (opening) {
            $row.find('input[name="term_name"]').trigger('focus');
        }
    }).on('click', '.taxocsie-term-edit-cancel', function () {
        var $row = $(this).closest('.taxocsie-term-edit-row');
        $row.prop('hidden', true);
        $('.taxocsie-term-edit-toggle[data-target="' + $row.attr('id') + '"]').attr('aria-expanded', 'false').trigger('focus');
    });

    renderTaxonomyTable();
    enhanceTaxocsieTables(document);
    activateManagerPanel($('.taxocsie-manager-actions:not([hidden]) .taxocsie-manager-action.is-active'), false);

    if (window.MutationObserver) {
        var taxocsieTableObserver = new MutationObserver(function (mutations) {
            mutations.forEach(function (mutation) {
                $(mutation.addedNodes).each(function () {
                    if (this.nodeType === 1) {
                        enhanceTaxocsieTables(this);
                    }
                });
            });
        });
        var taxocsieTableRoot = document.getElementById('wpbody-content');
        if (taxocsieTableRoot) {
            taxocsieTableObserver.observe(taxocsieTableRoot, { childList: true, subtree: true });
        }
    }

    // ============================================================
    // INITIALIZATION
    // ============================================================

});
