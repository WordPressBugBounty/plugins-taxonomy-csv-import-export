jQuery(function ($) {

    $('#taxocsie_import_file').on('change', function () {
        var name = this.files && this.files[0] ? this.files[0].name : '';
        var extension = name.split('.').pop().toLowerCase();
        if (['csv', 'xlsx', 'json'].indexOf(extension) !== -1) {
            $('#taxocsie_user_import_format').val(extension);
        }
    });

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
            url.searchParams.set('manager_action', panelId === 'taxocsie-user-import-panel' ? 'import' : 'export');
        } else {
            var managerView = panelId === 'taxocsie-import-panel' ? 'import' :
                (panelId === 'taxocsie-mass-edit-panel' ? 'edit' :
                (panelId === 'taxocsie-order-panel' ? 'order' : 'export'));
            url.searchParams.set('manager_view', managerView);
            url.searchParams.delete('manager_action');
        }

        window.history.replaceState({}, '', url.toString());
    }

    function clearManagerActionUrl() {
        if (!window.history || !window.history.replaceState) {
            return;
        }

        var url = new URL(window.location.href);
        ['manager_view', 'manager_action', 'preview', 'imported', 'user-imported'].forEach(function (key) {
            url.searchParams.delete(key);
        });
        window.history.replaceState({}, '', url.toString());
    }

    var $managerHint = $('.taxocsie-manager-wrap').length
        ? $('<div class="taxocsie-manager-locked-hint" role="tooltip" aria-hidden="true"></div>').appendTo('body')
        : $();

    function hideManagerHint() {
        $managerHint.hide().attr('aria-hidden', 'true');
    }

    function showManagerHint($source, x, y) {
        if (!$managerHint.length) {
            return;
        }

        $managerHint.text($source.attr('data-locked-message') || '').show().attr('aria-hidden', 'false');
        var width = $managerHint.outerWidth();
        var height = $managerHint.outerHeight();
        $managerHint.css({
            left: Math.max(12, Math.min(x + 14, window.innerWidth - width - 12)) + 'px',
            top: Math.max(12, Math.min(y + 16, window.innerHeight - height - 12)) + 'px'
        });
    }

    function pointInside($element, x, y) {
        if (!$element.length || !$element.is(':visible')) {
            return false;
        }
        var rect = $element[0].getBoundingClientRect();
        return x >= rect.left && x <= rect.right && y >= rect.top && y <= rect.bottom;
    }

    $(document).on('pointermove.taxocsieManagerHint', function (event) {
        var x = event.clientX;
        var y = event.clientY;
        var $actions = $('.taxocsie-manager-nav__actions.is-locked');
        var $step = $('.taxocsie-manager-current-step.is-locked');
        var $panel = $('.taxocsie-manager-panel.is-locked:visible').first();

        if (pointInside($actions, x, y)) {
            showManagerHint($actions, x, y);
        } else if (pointInside($step, x, y) || pointInside($panel, x, y)) {
            showManagerHint($step, x, y);
        } else {
            hideManagerHint();
        }
    }).on('scroll.taxocsieManagerHint pointerleave.taxocsieManagerHint', hideManagerHint);

    $('.taxocsie-manager-nav__actions, .taxocsie-manager-current-step').on('focusin', function () {
        var $step = $(this);
        if ($step.hasClass('is-locked')) {
            var rect = this.getBoundingClientRect();
            showManagerHint($step, rect.left, rect.bottom);
        }
    }).on('focusout', hideManagerHint);

    function chooseManagerSection(section) {
        $('.taxocsie-manager-section').removeClass('is-active').attr('aria-pressed', 'false');
        $('.taxocsie-manager-section[data-manager-section="' + section + '"]')
            .addClass('is-active').attr('aria-pressed', 'true');

        $('.taxocsie-manager-nav__actions').removeClass('is-locked').removeAttr('tabindex');
        $('.taxocsie-manager-current-step').addClass('is-locked').attr('tabindex', '0');
        hideManagerHint();
        $('.taxocsie-manager-actions').prop('hidden', true);
        $('.taxocsie-manager-action').removeClass('is-active').attr({ 'aria-selected': 'false', 'tabindex': '-1' });

        var $actions = $('.taxocsie-manager-actions[data-manager-actions="' + section + '"]');
        $actions.prop('hidden', false);
        $actions.find('.taxocsie-manager-action').prop('disabled', false).first().attr('tabindex', '0');
        $('.taxocsie-manager-panel, .taxocsie-user-action-panel').hide().attr('hidden', true);
        $('.taxocsie-manager-panel').addClass('is-locked').attr('inert', '');
        if (section === 'users') {
            $('#taxocsie-users-panel').removeAttr('hidden').show();
            $('#taxocsie-user-export-panel').removeAttr('hidden').show();
        } else {
            $('#taxocsie-export-panel').removeAttr('hidden').show();
        }
        $('#export-preview-container').hide().empty();
        clearManagerActionUrl();
        return $actions;
    }

    function activateManagerPanel($action, updateUrl) {
        var section = String($action.data('manager-section') || 'terms');
        var panelId = String($action.data('panel') || '');

        if (!panelId) {
            return;
        }

        $('.taxocsie-manager-section')
            .removeClass('is-active')
            .attr('aria-pressed', 'false');
        $('.taxocsie-manager-section[data-manager-section="' + section + '"]')
            .addClass('is-active')
            .attr('aria-pressed', 'true');

        var $activeActionGroup = $('.taxocsie-manager-actions[data-manager-actions="' + section + '"]');
        $('.taxocsie-manager-nav__actions, .taxocsie-manager-current-step').removeClass('is-locked').removeAttr('tabindex');
        hideManagerHint();
        $('.taxocsie-manager-actions').prop('hidden', true);
        $activeActionGroup.prop('hidden', false);
        $activeActionGroup.find('.taxocsie-manager-action').prop('disabled', false)
            .removeClass('is-active')
            .attr({ 'aria-selected': 'false', 'tabindex': '-1' });
        $action.addClass('is-active').attr({ 'aria-selected': 'true', 'tabindex': '0' });

		$('.taxocsie-manager-panel').hide().attr('hidden', true);
        $('#' + (section === 'users' ? 'taxocsie-users-panel' : panelId))
            .removeClass('is-locked').removeAttr('inert');
        if (section === 'users') {
            $('#taxocsie-users-panel').removeAttr('hidden').show();
            $('.taxocsie-user-action-panel').hide().attr('hidden', true);
            $('#' + panelId).removeAttr('hidden').show();
        } else {
            $('#' + panelId).removeAttr('hidden').show();
        }

        $('#export-preview-container').hide().empty();

        if (updateUrl) {
            updateManagerUrl(section, panelId);
        }
    }

    $('.taxocsie-manager-section').on('click', function (event) {
        var section = String($(this).data('manager-section') || 'terms');
        var $actions = chooseManagerSection(section);
        if (event.detail === 0) {
            $actions.find('.taxocsie-manager-action').first().trigger('focus');
        }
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
        taxonomy: ''
    };

    function massEditorMessage(key, fallback) {
        return window.taxocsieData && taxocsieData[key] ? taxocsieData[key] : fallback;
    }

    function updateMassSaveState() {
        var changedCount = Object.keys(massEditorState.dirty).length;
        $('#taxocsie-mass-save').prop('disabled', changedCount === 0);
    }

    function renderMassEditorRows(rows) {
        var $body = $('#taxocsie-mass-rows').empty();

        rows.forEach(function (row) {
            var id = String(row.id);
            var savedChange = massEditorState.dirty[id] || null;
            var $name = $('<input>', {
                type: 'text',
                class: 'taxocsie-mass-name',
                'aria-label': 'Term name'
            }).val(savedChange ? savedChange.name : row.name).attr('data-original', row.name);
            var $slug = $('<input>', {
                type: 'text',
                class: 'taxocsie-mass-slug',
                'aria-label': 'Term slug'
            }).val(savedChange ? savedChange.slug : row.slug).attr('data-original', row.slug);
            var $row = $('<tr>').attr('data-term-id', id);

            if (savedChange) {
                $row.addClass('is-dirty');
            }

            $('<td>').append($name).appendTo($row);
            $('<td>').append($slug).appendTo($row);
            $('<td>', { class: 'taxocsie-mass-parent' }).text(row.parent || '—').appendTo($row);
            $('<td>', { class: 'taxocsie-mass-count' }).text(row.count).appendTo($row);
            $('<td>', { class: 'taxocsie-mass-row-status' }).appendTo($row);
            $body.append($row);
        });
    }

    function loadMassEditorTerms(page, resetChanges) {
        var taxonomy = String($('#taxocsie-mass-taxonomy').val() || '');
        if (!taxonomy) {
            showTaxocsieNotification('warning', massEditorMessage('massChooseTaxonomy', 'Choose a taxonomy first.'));
            return;
        }

        if (resetChanges && Object.keys(massEditorState.dirty).length &&
            !window.confirm(massEditorMessage('massUnsavedConfirm', 'Discard the unsaved term changes?'))) {
            return;
        }

        if (resetChanges) {
            massEditorState.dirty = Object.create(null);
        }

        massEditorState.taxonomy = taxonomy;
        $('#taxocsie-mass-status').text(massEditorMessage('massLoading', 'Loading terms...'));
        $('#taxocsie-mass-load').prop('disabled', true);

        $.post(taxocsieData.ajaxUrl, {
            action: 'taxocsie_mass_get_terms',
            nonce: taxocsieData.massTermEditorNonce,
            taxonomy: taxonomy,
            search: $('#taxocsie-mass-search').val(),
            page_number: page,
            per_page: massEditorState.perPage
        }).done(function (response) {
            if (!response || !response.success) {
                showTaxocsieNotification('error', response && response.data && response.data.message ? response.data.message : taxocsieData.error);
                return;
            }

            var data = response.data;
            massEditorState.page = Number(data.page) || 1;
            massEditorState.totalPages = Number(data.totalPages) || 1;
            renderMassEditorRows(data.rows || []);
            $('#taxocsie-mass-table-controls, #taxocsie-mass-table-wrap, #taxocsie-mass-footer').prop('hidden', false);
            $('#taxocsie-mass-prev').prop('disabled', massEditorState.page <= 1);
            $('#taxocsie-mass-next').prop('disabled', massEditorState.page >= massEditorState.totalPages);
            $('#taxocsie-mass-total').text(data.total || 0);
            $('#taxocsie-mass-current-page').text(massEditorState.page);
            $('#taxocsie-mass-total-pages').text(massEditorState.totalPages);
            $('#taxocsie-mass-status').text(data.total ? String(data.total) + ' terms found.' : massEditorMessage('massNoTerms', 'No matching terms were found.'));
            updateMassSaveState();
        }).fail(function (xhr) {
            var message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : taxocsieData.error;
            showTaxocsieNotification('error', message);
        }).always(function () {
            $('#taxocsie-mass-load').prop('disabled', false);
        });
    }

    $('#taxocsie-mass-load').on('click', function () {
        loadMassEditorTerms(1, true);
    });

    $('#taxocsie-mass-search').on('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            loadMassEditorTerms(1, true);
        }
    });

    $('#taxocsie-mass-prev, #taxocsie-mass-next').on('click', function () {
        var direction = this.id === 'taxocsie-mass-next' ? 1 : -1;
        loadMassEditorTerms(massEditorState.page + direction, false);
    });

    $('#taxocsie-mass-per-page').on('change', function () {
        massEditorState.perPage = parseInt(this.value, 10) || 10;
        loadMassEditorTerms(1, false);
    });

    $('#taxocsie-mass-rows').on('input', 'input', function () {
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

        var $button = $(this).prop('disabled', true);
        var releaseButton = function () {
            $('#taxocsie-mass-status').text('');
            $button.prop('disabled', Object.keys(massEditorState.dirty).length === 0);
        };

        // Ask the server what the slug changes do to archive URLs before anything is saved.
        $('#taxocsie-mass-status').text(massEditorMessage('massChecking', 'Checking URL changes...'));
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
            saveMassChanges(changes, $button);
        }).fail(function (xhr) {
            showTaxocsieNotification('error', xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : taxocsieData.error);
            releaseButton();
        });
    });

    function saveMassChanges(changes, $button) {
        $('#taxocsie-mass-status').text(massEditorMessage('massSaving', 'Saving term changes...'));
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
                loadMassEditorTerms(massEditorState.page, false);
            } else {
                $('#taxocsie-mass-status').text(response.data.message);
                updateMassSaveState();
            }
        }).fail(function (xhr) {
            var message = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ? xhr.responseJSON.data.message : taxocsieData.error;
            showTaxocsieNotification('error', message);
        }).always(function () {
            $button.prop('disabled', Object.keys(massEditorState.dirty).length === 0);
        });
    }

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
            $row.append($('<span>', { class: 'dashicons dashicons-move taxocsie-order-handle', 'aria-hidden': 'true' }));
            var $details = $('<span>', { class: 'taxocsie-order-details' });
            $details.append($('<strong>').text(term.name));
            $details.append($('<small>').text('ID ' + term.id + ' · ' + term.count + ' ' + taxocsieData.orderItems));
            $row.append($details);
            if (state.hierarchical) {
                // Visible only while a row is being dragged: dropping on it makes the dragged term a child of this one.
                $row.append($('<span>', { class: 'taxocsie-order-into', 'data-into-id': term.id }).text(taxocsieData.orderMoveInto));
            }
            if (state.hierarchical && term.has_children) {
                $row.append($('<button>', { type: 'button', class: 'button button-secondary taxocsie-order-children', 'data-parent-id': term.id, disabled: state.saving }).text(taxocsieData.orderOpenChildren));
            }
            var $moves = $('<span>', { class: 'taxocsie-order-moves' });
            $moves.append($('<input>', { type: 'number', class: 'taxocsie-order-position', min: 1, max: state.terms.length, value: absoluteIndex + 1, 'aria-label': taxocsieData.orderPosition + ': ' + term.name, disabled: state.saving }));
            $moves.append($('<button>', { type: 'button', class: 'button', 'data-move': '-1', 'aria-label': taxocsieData.orderMoveUp + ': ' + term.name, disabled: state.saving || absoluteIndex === 0 }).text('↑'));
            $moves.append($('<button>', { type: 'button', class: 'button', 'data-move': '1', 'aria-label': taxocsieData.orderMoveDown + ': ' + term.name, disabled: state.saving || absoluteIndex === state.terms.length - 1 }).text('↓'));
            $row.append($moves).appendTo($list);
        });
        $('#taxocsie-order-empty').prop('hidden', visible.length !== 0);
        $('#taxocsie-order-page-label').text(taxocsieData.orderPage + ' ' + state.page + ' / ' + pages);
        $('#taxocsie-order-prev').prop('disabled', state.saving || state.page === 1);
        $('#taxocsie-order-next').prop('disabled', state.saving || state.page === pages);
        $('#taxocsie-order-pagination').prop('hidden', pages === 1);
        $('#taxocsie-order-list, #taxocsie-order-footer, #taxocsie-order-navigation').prop('hidden', false);
        $('#taxocsie-order-save, #taxocsie-order-frontend, #taxocsie-order-taxonomy, #taxocsie-order-load, #taxocsie-order-breadcrumbs button').prop('disabled', state.saving);
        $('#taxocsie-order-status').text(state.terms.length + ' ' + taxocsieData.orderTerms + ' · ' + (state.dirty ? taxocsieData.orderUnsaved : taxocsieData.orderSaved));
    }

    function loadOrder(parent) {
        var taxonomy = String($('#taxocsie-order-taxonomy').val() || '');
        if (!taxonomy) {
            showTaxocsieNotification('warning', taxocsieData.massChooseTaxonomy);
            return;
        }
        $('#taxocsie-order-status').text(taxocsieData.massLoading);
        $('#taxocsie-order-load').prop('disabled', true);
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
            }).fail(function () { showTaxocsieNotification('error', taxocsieData.error); })
            .always(function () { $('#taxocsie-order-load').prop('disabled', false); });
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

    $('#taxocsie-order-load').on('click', function () { openOrderParent(0); });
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
    // EXISTING EXPORT PREVIEW
    // ============================================================

    function premiumFormatError(response, fallback) {
        if (response && response.responseJSON && response.responseJSON.data) {
            return getNotificationText(response.responseJSON.data);
        }
        return fallback;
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

    $('#export-taxonomy').on('change', function () {
        var taxonomy = String($(this).val() || '');
        var $parent = $('#taxocsie-filter-parent');
        $parent.find('option').not('[value="any"], [value="root"]').remove();
        if (!taxonomy) {
            return;
        }

        $.post(taxocsieData.ajaxUrl, {
            action: 'taxocsie_get_parent_terms',
            nonce: taxocsieData.getTermsNonce,
            taxonomy: taxonomy
        }).done(function (response) {
            if (!response || !response.success) {
                return;
            }
            $parent.find('option[value="root"]').prop('disabled', !response.data.hierarchical);
            (response.data.terms || []).forEach(function (term) {
                $('<option>', { value: term.id }).text(term.name).appendTo($parent);
            });
        });
    });

    $('#taxocsie-export-format').on('change', function () {
        var format = $(this).val() || 'csv';
        var labels = { csv: 'Download CSV', xlsx: 'Download Excel', json: 'Download JSON' };
        $('#taxocsie-export-form .taxocsie-panel__btn-submit').text(labels[format] || labels.csv);
        var $imageOption = $('#taxocsie-include-images');
        $imageOption.prop('disabled', format !== 'csv' || Number($imageOption.data('available')) !== 1);
        $('#taxocsie-export-images-option').toggle(format === 'csv');
        $('#export-preview-container').hide().empty();
    });

    $('#taxocsie-export-form').on('submit', function (event) {
        var format = $('#taxocsie-export-format').val() || 'csv';
        if (format === 'csv') {
            return;
        }

        event.preventDefault();
        var taxonomy = $('#export-taxonomy').val();
        var $button = $(this).find('.taxocsie-panel__btn-submit');
        if (!taxonomy) {
            showTaxocsieNotification('error', 'Please select a taxonomy first.');
            return;
        }

        $button.prop('disabled', true).text('Preparing…');
        $.ajax({
            url: taxocsieData.ajaxUrl,
            type: 'POST',
            data: $.extend({
                action: taxocsieData.premiumExportAction,
                nonce: taxocsieData.premiumFormatsNonce,
                taxonomy: taxonomy,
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
        }).always(function () {
            var labels = { xlsx: 'Download Excel', json: 'Download JSON' };
            $button.prop('disabled', false).text(labels[format] || 'Download CSV');
        });
    });
    $('#export-preview-btn').on('click', function () {
        var taxonomy = $('#export-taxonomy').val();
        var includeImages = $('#taxocsie-include-images').is(':checked');

        if (!taxonomy) {
            showTaxocsieNotification('error', 'Please select a taxonomy first.');
            return;
        }

        var $btn = $(this);
        var $container = $('#export-preview-container');

        $btn.prop('disabled', true).text('Loading...');
        $container.hide().empty();

        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: $.extend({
                action: 'taxocsie_preview_export',
                taxonomy: taxonomy,
                include_images: includeImages ? '1' : '0',
                nonce: taxocsieData.previewExportNonce,
            }, getExportFilterData()),
            success: function (res) {
                if (!res.success) {
                    showTaxocsieNotification('error', res.data);
                    return;
                }

                var rows = res.data;

                if (rows.length === 0) {
                    showTaxocsieNotification('info', 'No terms found for this taxonomy.', 'Nothing to export');
                    return;
                }

                var html = '<p class="taxocsie-export__preview-count">Preview — <strong>' + rows.length + '</strong> term(s) will be exported.</p>';
                html += '<div class="taxocsie-export__preview-tablewrap">';
                html += '<table class="widefat striped taxocsie-export__preview-table taxocsie-enhanced-table">';
                html += '<thead><tr><th>#</th><th>Name</th><th>Slug</th><th>Description</th><th>Parent Slug</th><th>Custom Link</th>';
                var hasIcon = 'icon' in rows[0];
                var hasKeywords = 'auto_link_keywords' in rows[0];
                var metaKeys = Object.keys(rows[0].meta || {});
                if (hasIcon) {
                    html += '<th>Icon</th>';
                }
                if (includeImages) {
                    html += '<th>Image Source</th>';
                }
                if (hasKeywords) {
                    html += '<th>Auto Link Keywords</th>';
                }
                html += '<th>Term ID</th><th>Count</th>';
                $.each(metaKeys, function (k, key) {
                    html += '<th>' + escHtml(key) + '</th>';
                });
                html += '</tr></thead>';
                html += '<tbody>';

                $.each(rows, function (i, row) {
                    html += '<tr>';
                    html += '<td>' + (i + 1) + '</td>';
                    html += '<td>' + escHtml(row.name) + '</td>';
                    html += '<td>' + escHtml(row.slug) + '</td>';
                    html += '<td>' + (row.description ? escHtml(row.description) : '<span class="taxocsie-muted">—</span>') + '</td>';
                    html += '<td>' + (row.parent_slug ? escHtml(row.parent_slug) : '<span class="taxocsie-muted">—</span>') + '</td>';
                    html += '<td>' + (row.custom_link ? escHtml(row.custom_link) : '<span class="taxocsie-muted">&mdash;</span>') + '</td>';
                    if (hasIcon) {
                        html += '<td>' + (row.icon ? escHtml(row.icon) : '<span class="taxocsie-muted">&mdash;</span>') + '</td>';
                    }
                    if (includeImages) {
                        html += '<td>' + (row.image_source ? escHtml(row.image_source) : '<span class="taxocsie-muted">&mdash;</span>') + '</td>';
                    }
                    if (hasKeywords) {
                        html += '<td>' + (row.auto_link_keywords ? escHtml(row.auto_link_keywords) : '<span class="taxocsie-muted">&mdash;</span>') + '</td>';
                    }
                    html += '<td>' + escHtml(String(row.term_id)) + '</td>';
                    html += '<td>' + escHtml(String(row.count)) + '</td>';
                    $.each(metaKeys, function (k, key) {
                        html += '<td>' + (row.meta[key] ? escHtml(row.meta[key]) : '<span class="taxocsie-muted">&mdash;</span>') + '</td>';
                    });
                    html += '</tr>';
                });

                html += '</tbody></table></div>';

                $container.html(html).show();
            },
            error: function () {
                showTaxocsieNotification('error', 'Request failed. Please try again.');
            },
            complete: function () {
                $btn.prop('disabled', false).text('Preview');
            }
        });
    });

    $('#export-taxonomy').on('change', function () {
        $('#export-preview-container').hide().empty();
    });

    $('#taxocsie-include-images').on('change', function () {
        $('#export-preview-container').hide().empty();
    });

    // ============================================================
    // FILE UPLOAD HANDLING
    // ============================================================
    
    var $uploadSection = $('#taxocsie-upload-section');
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
			var $select = $('<select>')
				.attr('name', 'column_mapping[' + index + ']')
				.attr('aria-label', sourceLabel);

			mappingFields.forEach(function(field) {
				var locked = isLockedField(field[0]);
				var label = locked ? String(taxocsieData.proOnly || '%s (Pro)').replace('%s', field[1]) : field[1];
				$('<option>').val(field[0]).text(label).prop('disabled', locked).prop('selected', field[0] === suggested).appendTo($select);
			});

			$row.append($('<th scope="row">').text(sourceLabel));
			$row.append($('<td>').append($select));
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

	function readColumnMapper(file) {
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
		};
		reader.onerror = function() {
			if (request !== columnMappingRequest) return;
			columnMappingPending = false;
			$columnMappingStatus.addClass('is-error').text(taxocsieData.headerReadFailed);
			showTaxocsieNotification('error', taxocsieData.headerReadFailed);
		};
		reader.readAsArrayBuffer(file.slice(0, 131072));
	}

    function updatePremiumImportFormat() {
        var format = $('#taxocsie-import-format').val() || 'csv';
        var details = {
            csv:  { name: 'CSV', accept: '.csv,.txt,text/csv,text/plain', formats: 'Supported formats: .csv and .txt' },
            xlsx: { name: 'Excel', accept: '.xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', formats: 'Supported format: .xlsx' },
            json: { name: 'JSON', accept: '.json,application/json', formats: 'Supported format: .json' }
        };
        var selected = details[format] || details.csv;

        $fileInput.attr('accept', selected.accept).val('');
		resetColumnMapper();
        $('#taxocsie-import-upload-title').text('Upload your ' + selected.name + ' file');
        $('#taxocsie-upload-heading').text('Drag and drop your ' + selected.name + ' file here');
        $('#taxocsie-upload-formats').text(selected.formats);
        $('#taxocsie-file-button-label').text('Choose a ' + selected.name + ' file');
        $('#taxocsie-review-file-label').text(selected.name + ' file');
		$('.taxocsie-csv-only-note').toggle(format === 'csv');
        $('.taxocsie-import-wizard__submit').html(
            '<span class="dashicons dashicons-upload" aria-hidden="true"></span> Import ' + escHtml(selected.name)
        );
        resetFileStatus();
    }

    $('#taxocsie-import-format').on('change', updatePremiumImportFormat);

    function updateFileStatus(file) {
        var fileName = file.name;
        var fileSize = (file.size / 1024 / 1024).toFixed(2);
        var icon = fileSize > 5 ? 'dashicons-warning' : 'dashicons-yes-alt';
        var color = fileSize > 5 ? '#f56e28' : '#46b450';
        
        $fileStatus.html(
            '<span class="dashicons ' + icon + '" style="color: ' + color + ';"></span>' +
            '<span class="taxocsie-file-name">' + escHtml(fileName) + '</span>' +
            '<span class="taxocsie-file-size">(' + fileSize + ' MB)</span>'
        );

        updateImportWizard();
		readColumnMapper(file);
        
        if (fileSize > 5) {
            showTaxocsieNotification('info', taxocsieData.largeFileWarning);
        }
    }

    function resetFileStatus() {
        $fileStatus.html(
            '<span class="dashicons dashicons-media-spreadsheet"></span>' +
            '<span class="taxocsie-file-empty">No file selected</span>'
        );
		resetColumnMapper();

        updateImportWizard();
    }

    function updateImportWizard() {
        var $wizard = $('#taxocsie-import-wizard-form');
        if (!$wizard.length) return;

        var hasTaxonomy = Boolean($('#taxonomy').val());
        var input = $fileInput[0];
        var hasFile = Boolean(input && input.files && input.files.length);

        if (!hasTaxonomy && currentImportStep > 1) currentImportStep = 1;
        if (!hasFile && currentImportStep > 2) currentImportStep = 2;

        renderImportStep();
        updateImportReview();
    }

    function renderImportStep() {
        var $steps = $('.taxocsie-import-step');

        $('.taxocsie-import-stage').attr('hidden', true).removeClass('is-active');
        $('[data-import-stage="' + currentImportStep + '"]').removeAttr('hidden').addClass('is-active');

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
    }

    function goToImportStep(targetStep) {
        var hasTaxonomy = Boolean($('#taxonomy').val());
        var input = $fileInput[0];
        var file = input && input.files ? input.files[0] : null;

        if (targetStep > 1 && !hasTaxonomy) {
            showTaxocsieNotification('error', taxocsieData.chooseDestination);
            currentImportStep = 1;
            renderImportStep();
            $('#taxonomy').trigger('focus');
            return;
        }

        if (targetStep > 2 && !file) {
            showTaxocsieNotification('error', taxocsieData.chooseImportFile);
            currentImportStep = 2;
            renderImportStep();
			$fileInput.trigger('focus');
            return;
        }

		if (targetStep > 2 && ($('#taxocsie-import-format').val() || 'csv') === 'csv' && (columnMappingPending || !columnMappingValid)) {
			showTaxocsieNotification('warning', columnMappingPending ? taxocsieData.mappingReading : ($columnMappingStatus.text() || taxocsieData.mappingNameRequired));
			currentImportStep = 2;
			renderImportStep();
			$columnMappingStatus.attr('tabindex', '-1').trigger('focus');
			return;
		}

        currentImportStep = Math.max(1, Math.min(3, targetStep));
        renderImportStep();
        updateImportReview();
		$('[data-import-stage="' + currentImportStep + '"] h2').first().attr('tabindex', '-1').trigger('focus');
    }

    // Drag and drop events
    $uploadSection.on('dragover', function(e) {
        e.preventDefault();
        $(this).addClass('dragover');
    });

    $uploadSection.on('dragleave', function(e) {
        e.preventDefault();
        $(this).removeClass('dragover');
    });

    $uploadSection.on('drop', function(e) {
        e.preventDefault();
        $(this).removeClass('dragover');
        var files = e.originalEvent.dataTransfer.files;
        if (files.length > 0) {
            $fileInput[0].files = files;
            updateFileStatus(files[0]);
        }
    });

    $fileInput.on('change', function() {
        if (this.files && this.files[0]) {
            updateFileStatus(this.files[0]);
        } else {
            resetFileStatus();
        }
    });

	$columnMappingRows.on('change', 'select', updateColumnMappingState);

    $('#taxonomy').on('change', updateImportWizard);
    // The mapper lists the chosen taxonomy's custom fields, so rebuild it when the destination changes.
    $('#taxonomy').on('change', function() {
        var chosen = $fileInput.get(0) && $fileInput.get(0).files ? $fileInput.get(0).files[0] : null;
        if (chosen) readColumnMapper(chosen);
    });

    $(document).on('click', '.taxocsie-import-step', function() {
        goToImportStep(Number($(this).data('import-step')));
    });

    $(document).on('click', '.taxocsie-wizard-next', function() {
        goToImportStep(Number($(this).data('next-step')));
    });

    $(document).on('click', '.taxocsie-wizard-back', function() {
        goToImportStep(Number($(this).data('previous-step')));
    });

    $uploadSection.on('keydown', function(e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            $fileInput.trigger('click');
        }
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
        $('[data-import-step="3"]').addClass('is-active');
        $button.prop('disabled', true).html(
            '<span class="dashicons dashicons-update taxocsie-spin" aria-hidden="true"></span> ' +
            escHtml(taxocsieData.importing || 'Importing...')
        );

        if (format === 'csv') {
            return;
        }

        event.preventDefault();
        var input = $fileInput[0];
        if (!input || !input.files || !input.files[0]) {
            $form.removeClass('is-submitting');
            $button.prop('disabled', false).text('Import');
            showTaxocsieNotification('error', taxocsieData.chooseImportFile);
            return;
        }

        var formData = new FormData();
        formData.append('action', taxocsieData.premiumImportAction);
        formData.append('nonce', taxocsieData.premiumFormatsNonce);
        formData.append('taxonomy', $('#taxonomy').val());
        formData.append('format', format);
        formData.append('csv_file', input.files[0]);

        $.ajax({
            url: taxocsieData.ajaxUrl,
            type: 'POST',
            data: formData,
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
            var names = { xlsx: 'Excel', json: 'JSON' };
            $form.removeClass('is-submitting');
            $button.prop('disabled', false).html(
                '<span class="dashicons dashicons-upload" aria-hidden="true"></span> Import ' + escHtml(names[format] || 'file')
            );
        });
    });

    updatePremiumImportFormat();
    updateImportWizard();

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
