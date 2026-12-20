// assets/js/admin/paginated-search.js
// Copyright (c) 2026 The Solo Software Group

/**
 * List page controller.
 *
 * Manages all interactions for paginated list pages: infinite scroll,
 * live search with debounce, dynamic filters, sortable columns, bulk
 * selection + delete + restore, row-level delete with view-mode-aware
 * soft/hard semantics, and view-mode tab switching.
 *
 * DOM contract:
 *   list-rows.blade.php and every row component: the row's selection
 *                               box in .check-column; a checkbox anywhere
 *                               else in a row (a rule's Active switch, a
 *                               notifier's switch, a worklist's tick) is
 *                               the row's own and never a selection
 *   bulk-actions-bar.blade.php  #bulk-actions-bar, .bulk-btn-{delete,restore,danger}
 *   filter-toggle.blade.php     .tssg-filter-toggle-container wrapping
 *                               #tssg-filter-toggle + #tssg-filter-clear
 *   filter-panel.blade.php      .tssg-filter-panel, .tssg-filter-close-btn,
 *                               .tssg-filter-header-clear
 *   view-tabs + list-nav        .tssg-scroll-strip (mobile scroll strips)
 *   paginated-search.blade.php  #paginated-search-input + .search-clear-icon (built/removed by JS based on input value)
 *
 * All AJAX routes through TSSGListOps (which uses TSSGAjax for nonce
 * resolution + error display). This file does not call $.post directly.
 *
 * Requires: jQuery, TSSGAjax, TSSGListOps, TSSGUndo, TSSGToast, TSSGDom
 */

jQuery(document).ready(function ($) {
    'use strict';

    // -- DOM refs

    const $table             = $('#tssg-list-table');
    const $tbody             = $table.find('#the-list');
    const $searchInput       = $('#paginated-search-input');
    const $sentinel          = $('#infinite-scroll-sentinel');
    const $selectAll         = $('#select-all');
    const $bulkBar           = $('#bulk-actions-bar');
    const $countNumber       = $('#selected-count .count-number');
    const $filterToggle      = $('#tssg-filter-toggle');
    const $filterPanel       = $('.tssg-filter-panel');
    const $filterClear       = $('#tssg-filter-clear');
    const $filterCount       = $('.filter-count');
    const $filterClose       = $('.tssg-filter-close-btn');
    const $filterHeaderClear = $('.tssg-filter-header-clear');

    // The one checkbox that selects a row. A row may carry a switch or
    // a tick of its own, which counts for nothing here and must not be
    // flipped by select all or a cleared selection.
    const SELECT_BOX = '.check-column input[type="checkbox"]';

    // A page's own choice of what it shows (x-tssg.show-select, a tax
    // or fiscal year) is a GET form: a pick reloads the page on it.
    // The field drawn alone inside a toolbar's form (the report
    // toolbar's period) is that toolbar's to submit.
    $(document).on('change', 'form.tssg-show-select select', function () {
        $(this).closest('form').trigger('submit');
    });

    // A list-type page whose active tab draws no table (the Accounting
    // page's chart and periods tabs, three of the Taxes page's, the
    // Reports page) has no list here to drive. Its nav row is a strip
    // all the same: the active tab is brought into view and the fade
    // kept true first. A filter panel on such a page still opens, on a
    // phone as its sheet; what a filter's change does is the page's
    // own, so Clear empties the selects and fires one change for it.
    if (!$table.length) {
        bindStripFades();
        if ($filterPanel.length) {
            bindFilterPanel(function () {
                $('.tssg-filter select').val('');
                updateFilterCount();
                $('.tssg-filter select').first().trigger('change');
            });
        }
        return;
    }

    // -- State

    let isSearching   = false;
    let isLoadingMore = false;
    let searchTimeout = null;

    let currentViewMode = $table.data('view-mode') || 'default';

    /**
     * Server-authoritative total count for the active view/search/filters.
     * Kept in sync by updateSentinel(). removeRow() decrements this rather
     * than the sentinel attribute to avoid a double-decrement race when
     * IntersectionObserver fires a refresh during a fadeOut.
     */
    let currentTotal = parseInt($sentinel.attr('data-total-items'), 10) || 0;

    /**
     * Guards IntersectionObserver from firing a refresh mid-mutation,
     * which would race with removeRow's fadeOut callback.
     */
    let mutationInProgress = false;

    const modelClass = $table.data('model-class');

    // Module label for unfiltered counts, supplied by the blade.
    const itemsLabel = $('#results-count').data('items-label') || 'items';

    // -- View counts

    /**
     * Fetch fresh tab counts and update badges. Drafts/Trash tabs hide
     * when count = 0 unless the user is actively viewing that tab so the
     * tab itself doesn't disappear under them.
     */
    function fetchViewCounts() {
        TSSGListOps.viewCounts(modelClass).done(function (counts) {
            $.each(counts, function (mode, count) {
                $('.tab-count[data-mode="' + mode + '"]').text('(' + count + ')');
            });

            toggleViewTab('drafts', counts.drafts);
            toggleViewTab('trash',  counts.trash);

            // Tabbed list pages refresh their top tab badges on the same cycle.
            $(document).trigger('tssg:view-counts-updated');
        });
    }

    /**
     * Show or hide a view-mode tab based on its count, but always keep
     * it visible while the user is sitting on it.
     */
    function toggleViewTab(mode, count) {
        const visible = count > 0 || currentViewMode === mode;
        const $tab    = $('.tssg-view-tab[data-view-mode="' + mode + '"]');
        $tab.toggle(visible);
        $tab.prev('.tab-sep').toggle(visible);
    }

    // -- Bulk bar

    /**
     * Show/hide bulk buttons by data-modes attribute. Page blades
     * control which buttons exist and which view modes they appear in.
     */
    function updateBulkBarButtons(mode) {
        $bulkBar.find('.bulk-btn').each(function () {
            const modes = ($(this).data('modes') || '').split(',');
            $(this).toggle(modes.indexOf(mode) !== -1);
        });
        $bulkBar.attr('data-view-mode', mode);
    }

    // -- Table refresh

    /**
     * Refresh the table via AJAX. Replace mode for search/filter,
     * append mode for infinite scroll.
     *
     * The tssg_list_partial handler echoes raw JSON (not wp_send_json),
     * so we use $.post directly here -- TSSGAjax only resolves the URL
     * and nonce. Every other call site in this file goes through TSSGListOps.
     */
    function refreshTable(search, page, append, callback) {
        const postData = $.extend(
            {
                action: 'tssg_list_partial',
                nonce:  TSSGAjax.nonce('tssg_list_partial'),
            },
            buildPostData(search || '', page || 1)
        );

        $.post(TSSGAjax.ajaxUrl(), postData)
            .done(function (response) {
                let data;
                try { data = JSON.parse(response); } catch (e) { return; }

                if (append) {
                    appendRows(data);
                } else {
                    replaceRows(data);
                }
                updateSentinel(data);

                if (typeof callback === 'function') callback();
                if (data.hasMore) checkSentinelVisibility();
            })
            .fail(function () {
                if (typeof callback === 'function') callback();
            });
    }

    /**
     * Build the AJAX payload from current state.
     */
    function buildPostData(search, page) {
        const data = $.extend({
            model_class:      modelClass,
            filters:          $table.data('filters'),
            filters_sig:      $table.attr('data-filters-sig'),
            edit_slug_prefix: $table.data('edit-slug-prefix'),
            columns:          $table.data('columns'),
            columns_sig:      $table.attr('data-columns-sig'),
            search:           search,
            page:             page,
            per_page:         $sentinel.attr('data-per-page') || 25,
            sort_by:          $table.data('sort-by')  || 'created_at',
            sort_dir:         $table.data('sort-dir') || 'DESC',
            view_mode:        currentViewMode,
        }, collectFilterValues());

        const rowTemplate = $table.data('row-template');
        if (rowTemplate) data.row_template = rowTemplate;

        const backSlug = $table.data('back-slug');
        if (backSlug) data.back_slug = backSlug;

        return data;
    }

    function collectFilterValues() {
        const filters = {};
        $('.tssg-filter select, .tssg-filter input').each(function () {
            const name  = $(this).attr('name');
            const value = $(this).val();
            if (name && value !== '') filters[name] = value;
        });
        return filters;
    }

    /**
     * A row fades in with no display of its own. The stylesheet says
     * what a row is, a table row on a desktop and a card's grid on a
     * phone (list.css, Cards on a phone), and an inline value would
     * outrank it and take the card's padding and layout with it.
     */
    function appendRows(data) {
        const $newContent = $(data.html);
        const $newRows    = $newContent.children('tr');

        $tbody.append($newRows);
        $newRows.hide().fadeIn(600);
        markRows();
        updateResultsCount($tbody.find('tr[data-id]').length, data.totalItems);
    }

    function replaceRows(data) {
        const $newContent = $(data.html);
        $tbody.html($newContent.html());
        markRows();
        const displayCount = Math.min(data.perPage, data.totalItems);
        updateResultsCount(displayCount, data.totalItems);
        revealEmptyAdd();
    }

    /**
     * Plain-text context suffix for the results count: the active
     * search term plus any active filters as "Label: Value" pairs.
     * Returns '' when neither is active.
     */
    function countSuffix() {
        const parts = [];
        const term  = ($searchInput.val() || '').trim();

        if (term !== '') {
            parts.push(' for "' + term + '"');
        }

        const active = [];
        $('.tssg-filter select').each(function () {
            if ($(this).val() === '') return;

            const label = $(this).closest('.tssg-filter')
                .find('.filter-label').text().trim();
            const value = $(this).find('option:selected').text().trim();

            active.push(label ? label + ': ' + value : value);
        });

        if (active.length) {
            parts.push(' filtered by ' + active.join(', '));
        }

        return parts.join('');
    }

    /**
     * Rebuild the results count line. With a search term or active
     * filters the label switches to "results" and the context
     * suffix is appended. Built with text nodes so the typed term
     * cannot inject markup.
     */
    function updateResultsCount(shown, total) {
        const suffix = countSuffix();
        const label  = suffix !== '' ? 'results' : itemsLabel;

        $('#results-count').empty()
            .append(document.createTextNode('Showing '))
            .append($('<strong>').text(shown))
            .append(document.createTextNode(' of '))
            .append($('<strong>').text(total))
            .append(document.createTextNode(' ' + label + suffix));
    }

    function updateSentinel(data) {
        currentTotal = data.totalItems;
        $sentinel.attr({
            'data-has-more':    data.hasMore ? 'true' : 'false',
            'data-next-page':   data.currentPage + 1,
            'data-total-pages': data.totalPages,
            'data-total-items': data.totalItems,
            'data-per-page':    data.perPage,
        });
    }

    // -- Infinite scroll

    const infiniteScrollObserver = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) loadMoreIfNeeded();
        });
    }, { root: null, rootMargin: '400px', threshold: 0 });

    function loadMoreIfNeeded() {
        const hasMore  = $sentinel.attr('data-has-more') === 'true';
        const nextPage = parseInt($sentinel.attr('data-next-page'), 10);

        if (hasMore && !isLoadingMore && !mutationInProgress && !isNaN(nextPage)) {
            isLoadingMore = true;
            refreshTable($searchInput.val().trim(), nextPage, true, function () {
                isLoadingMore = false;
            });
        }
    }

    /**
     * Manual visibility check after a table replace -- on tall viewports
     * the sentinel can remain visible after the new content loads.
     */
    function checkSentinelVisibility() {
        if (!$sentinel.length || isLoadingMore || mutationInProgress) return;

        const rect         = $sentinel[0].getBoundingClientRect();
        const windowHeight = window.innerHeight || document.documentElement.clientHeight;

        if (rect.top <= (windowHeight + 400)) loadMoreIfNeeded();
    }

    if ($sentinel.length) {
        infiniteScrollObserver.observe($sentinel[0]);
    }

    // -- View mode tabs

    /**
     * True when the URL carries params that narrow the list beyond the
     * view mode itself, which is how log pills link in (?status=pending).
     * Pagination, sort and page size are not narrowing params. Mirrors
     * ViewTabs::isNarrowed() so server and client agree.
     */
    function hasNarrowingParams() {
        // tab names which list a tabbed page shows; it narrows none.
        const ignored = [
            'page', 'tab', 'view_mode', 'paged',
            'per_page', 'sort_by', 'sort_dir',
        ];
        const params = new URLSearchParams(window.location.search);

        for (const key of params.keys()) {
            if (ignored.indexOf(key) === -1) return true;
        }

        return false;
    }

    /**
     * Only the current view mode's tab is active, and only while
     * nothing has narrowed the list. Filters sync to the URL without
     * a reload, so this reapplies what the server rendered.
     */
    function syncActiveTabState() {
        const narrowed = hasNarrowingParams();

        $('.tssg-view-tab').removeClass('is-active');

        if (!narrowed) {
            $('.tssg-view-tab[data-view-mode="' + currentViewMode + '"]')
                .addClass('is-active');
        }
    }

    $(document).on('click', '.tssg-view-tab', function (e) {
        const $tab    = $(this);
        const newMode = $tab.data('view-mode');

        if (newMode === currentViewMode) {
            // Same mode. When a pill narrowed the list, the tab's href is
            // already the clean list URL, so let the browser follow it.
            // Otherwise the tab is a no-op and the click is swallowed.
            if (!hasNarrowingParams()) e.preventDefault();
            return;
        }

        e.preventDefault();

        currentViewMode = newMode;
        $table.data('view-mode', newMode);

        updateBulkBarButtons(newMode);

        // Sync URL without reload
        const params = new URLSearchParams(window.location.search);
        if (newMode === 'default') {
            params.delete('view_mode');
        } else {
            params.set('view_mode', newMode);
        }
        params.delete('paged');
        history.pushState({}, '', '?' + params.toString());

        syncActiveTabState();
        clearSelection();
        refreshTable($searchInput.val().trim(), 1, false);
    });

    // -- Search

    function performSearch() {
        if (isSearching) return;

        isSearching = true;
        refreshTable($searchInput.val().trim(), 1, false, function () {
            isSearching = false;
            updateClearIcon();
        });
    }

    // The clear button beside this script's own box: a page's own
    // search (PaginatedSearch's inputId) keeps its button to itself.
    function updateClearIcon() {
        const hasValue   = ($searchInput.val() || '').trim() !== '';
        const $clearBtn  = $searchInput.siblings('.search-clear-icon');

        if (hasValue && $clearBtn.length === 0) {
            $searchInput.after(
                '<button type="button" class="search-clear-icon" title="Clear search (ESC)">&times;</button>'
            );
        } else if (!hasValue && $clearBtn.length > 0) {
            $clearBtn.remove();
        }
    }

    $searchInput.on('input', function () {
        clearTimeout(searchTimeout);
        const value = $(this).val().trim();
        updateClearIcon();

        if (value === '') {
            performSearch();
            return;
        }
        searchTimeout = setTimeout(performSearch, 250);
    });

    $searchInput.on('keydown', function (e) {
        if (e.which === 13) {
            e.preventDefault();
            clearTimeout(searchTimeout);
            performSearch();
        }
        if (e.which === 27) {
            e.preventDefault();
            $(this).val('').trigger('input');
        }
    });

    $(document).on('click', '.search-clear-icon', function (e) {
        if (!$(this).siblings('#paginated-search-input').length) return;
        e.preventDefault();
        $searchInput.val('').focus();
        clearTimeout(searchTimeout);
        performSearch();
    });

    // Initial clear-icon state matches input contents
    updateClearIcon();

    // -- Filters

    $(document).on('change', '.tssg-filter select, .tssg-filter input', function () {
        syncFiltersToUrl();
        refreshTable($searchInput.val().trim(), 1, false);
    });

    function updateFilterCount() {
        let count = 0;
        $('.tssg-filter select').each(function () {
            if ($(this).val() !== '') count++;
        });

        if (count > 0) {
            $filterCount.text('(' + count + ')');
            $filterClear.show();
            $filterHeaderClear.css('visibility', 'visible');
        } else {
            $filterCount.text('');
            $filterClear.hide();
            $filterHeaderClear.css('visibility', 'hidden');
        }
    }

    // Mirror active filters into the URL so the filtered view survives
    // a record click and browser Back. Without this the controls keep
    // their values on Back (browser form restoration) while the server
    // renders unfiltered, leaving a selected filter that does nothing.
    function syncFiltersToUrl() {
        const params = new URLSearchParams(window.location.search);
    
        $('.tssg-filter select').each(function () {
            const name = $(this).attr('name');
            if (!name) return;
    
            const val = $(this).val();
            if (val !== '') {
                params.set(name, val);
            } else {
                params.delete(name);
            }
        });
    
        params.delete('paged');
        history.replaceState({}, '', '?' + params.toString());

        syncActiveTabState();
    }
    
    function clearAllFilters() {
        $('.tssg-filter select').val('');
        updateFilterCount();
        syncFiltersToUrl();
        refreshTable($searchInput.val().trim(), 1, false);
    }

    // Below 782px the panel is a bottom sheet with a backdrop, above
    // it a section that slides open in place. Everything else pinned
    // to the bottom edge yields to the sheet on the body class; each
    // of those elements owns how it gets out of the way.
    function openFilterPanel() {
        if (window.innerWidth <= 782) {
            $('<div class="tssg-filter-backdrop"></div>').appendTo('body').fadeIn(300);
            document.body.classList.add('tssg-filter-sheet-open');
            TSSGDom.lockBodyScroll(true);
            $filterPanel.show();
        } else {
            $filterPanel.slideDown(300);
        }

        $filterToggle.addClass('active').attr('aria-expanded', 'true');
    }

    // Teardown follows how the panel was opened rather than the width
    // now, so a rotation mid-open cannot strand the backdrop or the
    // scroll lock.
    function closeFilterPanel() {
        if (document.body.classList.contains('tssg-filter-sheet-open')) {
            $('.tssg-filter-backdrop').fadeOut(300, function () { $(this).remove(); });
            document.body.classList.remove('tssg-filter-sheet-open');
            TSSGDom.lockBodyScroll(false);
            $filterPanel.hide();
        } else {
            $filterPanel.slideUp(200);
        }

        $filterToggle.removeClass('active').attr('aria-expanded', 'false');
    }

    // The panel's own controls: the toggle, the phone sheet, the
    // close button, the two Clear buttons and the active count. Bound
    // once, with what Clear does: a list refreshes its table, a page
    // with no list hands the change to its own script.
    function bindFilterPanel(onClear) {
        $filterToggle.on('click', function () {
            if ($filterPanel.is(':visible')) {
                closeFilterPanel();
            } else {
                openFilterPanel();
            }
        });

        // The toggle container counts as inside, or its own click would
        // close what it just opened. On mobile this covers the backdrop
        // too, which sits outside the panel.
        // [data-filter-toggle-proxy] is any control elsewhere on the page
        // that opens this panel by proxy. Without it the proxy's own click
        // reaches this handler as an outside click and closes the panel it
        // just opened, which reads as the backdrop flashing and vanishing.
        // Both handlers sit on document, so stopPropagation at the proxy
        // cannot solve it.
        TSSGDom.dismissOnOutside({
            within: [
                '.tssg-filter-panel',
                '.tssg-filter-toggle-container',
                '[data-filter-toggle-proxy]',
            ],
            isOpen: function () { return $filterPanel.is(':visible'); },
            close:  closeFilterPanel,
        });

        $filterClose.on('click', closeFilterPanel);
        $filterClear.on('click', onClear);
        $filterHeaderClear.on('click', onClear);
        $(document).on('change', '.tssg-filter select', updateFilterCount);

        updateFilterCount();
    }

    bindFilterPanel(clearAllFilters);

    // -- Sorting

    /**
     * A heading that sorts is a stop for Tab and sorts on Enter or
     * Space as a click does, and the sorted one says which way
     * (aria-sort) to a reader who does not see its arrow.
     */
    function markSort() {
        const by  = String($table.data('sort-by') || '');
        const dir = $table.data('sort-dir') === 'ASC' ? 'ascending' : 'descending';

        $table.find('th.sortable').each(function () {
            const $th = $(this).attr('tabindex', '0');

            if (String($th.data('sort-key')) === by) {
                $th.attr('aria-sort', dir);
            } else {
                $th.removeAttr('aria-sort');
            }
        });
    }

    markSort();

    $table.on('keydown', 'th.sortable', function (e) {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        e.preventDefault();
        $(this).trigger('click');
    });

    $table.on('click', 'th.sortable', function () {
        const key = $(this).data('sort-key');
        if (!key) return;

        let dir = 'ASC';
        if ($table.data('sort-by') === key && $table.data('sort-dir') === 'ASC') {
            dir = 'DESC';
        }

        $table.data('sort-by', key);
        $table.data('sort-dir', dir);
        markSort();

        $table.find('.sort-arrow').remove();
        const arrow = dir === 'ASC' ? '↑' : '↓';
        $(this).append('<span class="sort-arrow" aria-hidden="true">' + arrow + '</span>');

        const params = new URLSearchParams(window.location.search);
        params.set('sort_by',  key);
        params.set('sort_dir', dir);
        params.delete('paged');
        history.pushState({}, '', '?' + params.toString());

        refreshTable($searchInput.val().trim(), 1, false);
    });

    // -- Bulk actions

    function clearSelection() {
        $tbody.find(SELECT_BOX).prop('checked', false);
        $selectAll.prop('checked', false);
        $bulkBar.hide();
    }

    function updateBulkBar() {
        const selected = $tbody.find(SELECT_BOX + ':checked').length;
        $countNumber.text(selected);

        if (selected > 0) {
            $bulkBar.css('display', 'flex');
        } else {
            $bulkBar.hide();
        }

        $bulkBar.trigger('tssg:selection-changed');
    }

    function getSelectedIds() {
        return $tbody.find(SELECT_BOX + ':checked')
            .map(function () { return $(this).val(); })
            .get();
    }

    $selectAll.on('change', function () {
        $tbody.find(SELECT_BOX).prop('checked', this.checked);
        updateBulkBar();
    });

    $(document).on('click', '.bulk-deselect', function () {
        clearSelection();
    });

    $tbody.on('change', SELECT_BOX, updateBulkBar);

    // -- In-place refresh hook
    //
    // Page-specific bulk actions (consolidate, approve, reject, resend,
    // cancel) fire this after they succeed instead of reloading. Clears the
    // selection, then re-fetches the current view (page 1, replace) and the
    // view/tab counts so changed rows drop out or update in place.
    $(document).on('tssg:list-refresh', function () {
        clearSelection();
        refreshTable($searchInput.val().trim(), 1, false, fetchViewCounts);
    });

    // -- Bulk delete (mode-aware: default -> soft, drafts/trash -> hard)

    $(document).on('click', '.bulk-btn-delete', function () {
        const ids = getSelectedIds();
        if (!ids.length) return;

        if (currentViewMode === 'default') {
            softDeleteWithUndo(ids);
            return;
        }

        TSSGListOps.confirmAndDelete(modelClass, ids, currentViewMode).done(function (data) {
            applyMutationResult(ids, data, 'deleted');
            clearSelection();
            fetchViewCounts();
        });
    });

    // -- Bulk restore (trash view only)
    //
    // No confirm: restore is reversible and the row leaving the trash
    // view is itself the feedback. The toast names the count so the
    // result is never ambiguous.

    $(document).on('click', '.bulk-btn-restore', function () {
        const ids = getSelectedIds();
        if (!ids.length) return;

        TSSGListOps.restore(modelClass, ids).done(function (data) {
            applyMutationResult(ids, data, 'restored');
            clearSelection();
            fetchViewCounts();
            reportRestored(data, ids.length);
        });
    });

    // -- Bulk hard delete (drafts/trash views)

    $(document).on('click', '.bulk-btn-danger', function () {
        const ids = getSelectedIds();
        if (!ids.length) return;

        TSSGListOps.confirmAndHardDelete(modelClass, ids).done(function (data) {
            applyMutationResult(ids, data, 'deleted');
            clearSelection();
            fetchViewCounts();
        });
    });

    // -- Row actions

    /**
     * A row that opens a record is a stop for Tab, and Enter or Space
     * on the row itself does what a click does. Rows arrive with each
     * page and each search, so every batch is marked as it lands; a
     * row with no edit URL (a receipt, whose number is its link) is
     * left out.
     */
    function markRows() {
        $tbody.find('tr.clickable-row[data-edit-url]').attr('tabindex', '0');
    }

    markRows();

    $tbody.on('keydown', 'tr.clickable-row', function (e) {
        if (e.target !== this || (e.key !== 'Enter' && e.key !== ' ')) return;
        e.preventDefault();
        $(this).trigger('click');
    });

    /**
     * Click a row to edit. While the bulk bar is visible (selection mode),
     * clicking a row toggles its checkbox instead, matching the Android
     * multi-select pattern.
     */
    $tbody.on('click', 'tr.clickable-row', function (e) {
        if ($(e.target).is('input[type="checkbox"]') ||
            $(e.target).closest('.row-delete-btn').length) {
            return;
        }

        if ($bulkBar.is(':visible')) {
            const $checkbox = $(this).find(SELECT_BOX);
            $checkbox.prop('checked', !$checkbox.prop('checked'));
            updateBulkBar();
            return;
        }

        const editUrl = $(this).data('edit-url');
        if (editUrl) window.location.href = editUrl;
    });

    /**
     * Row-level delete: mode-aware soft vs hard, same semantics as bulk.
     */
    $tbody.on('click', '.row-delete-btn', function (e) {
        e.preventDefault();
        e.stopPropagation();

        const id = $(this).data('id');

        if (currentViewMode === 'default') {
            softDeleteWithUndo([id]);
            return;
        }

        TSSGListOps.confirmAndDelete(modelClass, [id], currentViewMode).done(function (data) {
            applyMutationResult([id], data, 'deleted');
            fetchViewCounts();
        });
    });

    // -- Row removal

    /**
     * Fade out and remove a row, then update the count. Uses module-level
     * currentTotal (not the sentinel attribute) to avoid a double-decrement
     * when IntersectionObserver races the fadeOut callback.
     *
     * The tr[data-id] selector is intentionally scoped to <tr> -- both
     * the row and its .row-delete-btn carry data-id.
     */
    function removeRow(id) {
        mutationInProgress = true;

        $('tr[data-id="' + id + '"]').fadeOut(300, function () {
            $(this).remove();
            updateBulkBar();

            currentTotal = Math.max(0, currentTotal - 1);

            const shown = $tbody.find('tr[data-id]').length;
            updateResultsCount(shown, currentTotal);

            mutationInProgress = false;
        });
    }

    /**
     * Apply a server mutation result. Removes only the rows the
     * server confirmed (okIds), leaves failures in place, and
     * raises one alert summarizing anything that failed or was
     * skipped. Falls back to removing all requested ids when the
     * response carries no okIds (single-record / legacy shape).
     */
    function applyMutationResult(requestedIds, data, verb) {
        data = data || {};

        const okIds = Array.isArray(data.okIds)
            ? data.okIds.map(String)
            : requestedIds.map(String);

        okIds.forEach(removeRow);
        reportSkips(data, requestedIds.length, verb);
    }

    /**
     * Raise one alert summarizing rows the server failed or
     * protected. Shared by applyMutationResult and the undo path. A
     * record that refused to go comes back with its sentence under
     * refusals (ListHandler::runMutation(), id to sentence), so the
     * alert counts those apart ("2 couldn't be trashed") and quotes
     * the first sentence, which says what to settle first; the rest
     * of the failures keep the plain count. One record asked for and
     * refused is its sentence alone, under a title that says what did
     * not happen.
     */
    function reportSkips(data, requestedCount, verb) {
        const refusals = data.refusals && typeof data.refusals === 'object'
            ? Object.keys(data.refusals).map(id => String(data.refusals[id] || '')).filter(Boolean)
            : [];
        const failed  = Math.max(0, (Array.isArray(data.failedIds) ? data.failedIds.length : 0) - refusals.length);
        const skipped = parseInt(data.skipped, 10) || 0;

        if (!failed && !skipped && !refusals.length) return;

        if (requestedCount === 1 && refusals.length === 1 && !failed && !skipped) {
            TSSGModal.alert({
                title:   'Not ' + (verb || 'updated'),
                message: refusals[0],
            });
            return;
        }

        const parts = [];
        if (refusals.length) {
            parts.push(refusals.length + " couldn't be " + (verb || 'updated'));
        }
        if (failed) {
            parts.push(failed + ' of ' + requestedCount
                + ' could not be ' + (verb || 'updated'));
        }
        if (skipped) {
            parts.push(skipped + (skipped === 1
                ? ' item was protected and skipped'
                : ' items were protected and skipped'));
        }

        let message = parts.join('. ') + '.';
        if (refusals.length) {
            message += ' ' + refusals[0];
        }

        TSSGModal.alert({
            title:   'Some items were skipped',
            message: message,
        });
    }

    /**
     * Announce a completed restore. Counts the rows the server
     * confirmed rather than the rows requested, so a partial
     * result reads honestly.
     */
    function reportRestored(data, requestedCount) {
        const okCount = Array.isArray(data && data.okIds)
            ? data.okIds.length
            : requestedCount;

        if (!okCount) return;

        TSSGToast.show({
            message: okCount === 1
                ? '1 item restored'
                : okCount + ' items restored',
        });
    }

    // -- Soft delete with undo (default view: row + bulk)
    //
    // Soft-deletes immediately, removes only the server-confirmed rows,
    // and offers a 5s undo that restores them to their original spots.
    // currentTotal and the view tabs adjust both ways; the mutation
    // guard keeps the infinite-scroll observer from racing the removal.

    function rowsForIds(idArr) {
        return $tbody.find('tr[data-id]').filter(function () {
            return idArr.indexOf(String($(this).data('id'))) !== -1;
        });
    }

    function adjustTotal(delta) {
        currentTotal = Math.max(0, currentTotal + delta);
        const shown = $tbody.find('tr[data-id]').length;
        updateResultsCount(shown, currentTotal);
    }

    function trashMessage(count) {
        return count === 1 ? 'Moved to Trash' : count + ' moved to Trash';
    }

    function softDeleteWithUndo(ids) {
        const requested = ids.map(String);
        if (!rowsForIds(requested).length) return;

        let okIds = [];
        mutationInProgress = true;

        TSSGUndo.run({
            $nodes:  rowsForIds(requested),
            message: function (data) {
                const n = Array.isArray(data.okIds) ? data.okIds.length : requested.length;
                return trashMessage(n);
            },
            remove: function () {
                return TSSGListOps.softDelete(modelClass, requested);
            },
            resolveNodes: function (data) {
                okIds = Array.isArray(data.okIds)
                    ? data.okIds.map(String)
                    : requested.slice();
                reportSkips(data, requested.length, 'deleted');

                const $ok = rowsForIds(okIds);
                if (!$ok.length) {
                    clearSelection();
                    mutationInProgress = false;
                }
                return $ok;
            },
            restore: function () {
                return TSSGListOps.restore(modelClass, okIds);
            },
            onRemoved: function ($set) {
                adjustTotal(-$set.length);
                clearSelection();
                fetchViewCounts();
                mutationInProgress = false;
            },
            onRestored: function ($set) {
                adjustTotal($set.length);
                fetchViewCounts();
            },
            onRemoveFail: function () {
                mutationInProgress = false;
            },
        });
    }

    // -- View tab scroll strips
    //
    // Each tier of the view tabs is a horizontal strip on mobile. The
    // right-edge mask hints at pills off screen, so it clears once the
    // strip is scrolled to the end. Desktop never overflows, which
    // reports as already at the end and leaves the mask off.

    function updateStripFade($strip) {
        var el = $strip.get(0);
        if (!el) return;

        var atEnd = el.scrollLeft + el.clientWidth >= el.scrollWidth - 1;
        $strip.toggleClass('is-scroll-end', atEnd);
        $strip.toggleClass('is-scroll-more', !atEnd);
    }

    // Tab switching is a page reload, so a strip comes back at
    // scrollLeft 0 and the tab just chosen can sit off screen to the
    // right. Bring it back into view before the fade is measured, so
    // the mask reflects where the strip actually ends up.
    //
    // Offsets come from getBoundingClientRect rather than offsetLeft:
    // tabs sit inside a group wrapper, so offsetLeft would be measured
    // against the wrong ancestor. scrollIntoView is avoided because it
    // also scrolls the page vertically.
    function centerStripActive($strip) {
        var el = $strip.get(0);
        if (!el || el.scrollWidth <= el.clientWidth) return;

        var active = el.querySelector('.is-active');
        if (!active) return;

        var stripBox  = el.getBoundingClientRect();
        var activeBox = active.getBoundingClientRect();

        el.scrollLeft += (activeBox.left - stripBox.left)
            - (el.clientWidth - activeBox.width) / 2;
    }

    // Every entry in the list nav loads another page, so the tap has
    // no answer until that page paints. Mark what was tapped straight
    // away. The class dies with the page; on a back-navigation the
    // bfcache restores the old DOM, so pageshow clears it too.
    function bindNavPending() {
        $(document).on('click', '.tssg-list-nav a', function () {
            var $item = $(this);
            if ($item.hasClass('is-active')) return;

            $('.tssg-list-nav .is-pending').removeClass('is-pending');
            $item.addClass('is-pending');
        });

        $(window).on('pageshow', function () {
            $('.tssg-list-nav .is-pending').removeClass('is-pending');
        });
    }

    // A card list's head is a strip of the same kind on a phone
    // (Select all and the sort chips), so it takes the same hint.
    // So does the wrapper of a table that holds its first column and
    // scrolls the rest (a report): a heading cut in half was the only
    // sign that more columns wait to the right.
    var STRIPS = '.tssg-scroll-strip, .tssg-list-table--cards thead tr';

    function strips() {
        return $(STRIPS).add($('.tssg-list-table--held').parent('.tssg-list-table-wrapper'));
    }

    function bindStripFades() {
        strips().each(function () {
            var $strip = $(this);
            $strip.on('scroll', function () { updateStripFade($strip); });
            centerStripActive($strip);
            updateStripFade($strip);
        });

        bindNavPending();

        var resizeTimer = null;
        $(window).on('resize', function () {
            window.clearTimeout(resizeTimer);
            resizeTimer = window.setTimeout(function () {
                strips().each(function () {
                    updateStripFade($(this));
                });
            }, 150);
        });
    }

    // -- Empty list

    // The empty row's Add New shows only when the list itself is
    // empty: the All view (mode default), nothing searched or filtered, and a header
    // with an Add New to open. A list narrowed to nothing keeps the
    // plain "No results found."
    function revealEmptyAdd() {
        const $button = $tbody.find('.tssg-empty-add');
        if (!$button.length) return;

        const $direct = $('.tssg-add-new-btn--direct');
        const $menu   = $('#tssg-add-new-btn');
        const term    = String($searchInput.val() || '').trim();

        if (currentViewMode !== 'default' || hasNarrowingParams() || term !== ''
            || (!$direct.length && !$menu.length)) {
            return;
        }

        $tbody.find('.tssg-no-results-text').text('Nothing here yet.');
        $button.prop('hidden', false);
    }

    // A direct Add New is followed; a picker is opened and focused.
    // The click stops here so the header's outside-click dismissal
    // does not close the picker on the same event.
    $tbody.on('click', '.tssg-empty-add', function (e) {
        e.stopPropagation();

        const $direct = $('.tssg-add-new-btn--direct');
        if ($direct.length) {
            window.location.href = $direct.attr('href');
            return;
        }

        const $menu = $('#tssg-add-new-btn');
        $menu[0].scrollIntoView({ block: 'center' });
        $menu.trigger('click').trigger('focus');
    });

    // -- Init

    bindStripFades();
    updateBulkBarButtons(currentViewMode);
    revealEmptyAdd();

    // Deep links can land with ?s= or filters already applied. The
    // server renders the plain count, so re-render once with context.
    if (countSuffix() !== '') {
        updateResultsCount($tbody.find('tr[data-id]').length, currentTotal);
    }
});
