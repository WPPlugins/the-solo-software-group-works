// assets/js/admin/record-export.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Export modals for the clients and invoices lists.
 *
 * Both share the same scope model: All, Current view (the live
 * search box, filter selects, and view mode, lifted exactly as
 * paginated-search posts them and rebuilt server side against the
 * list's own filter map), and Selected (the checked row ids).
 *
 * The invoice modal is dataset-driven: the selected option's data
 * attributes decide formats, the date-basis note, preset option
 * blocks, and whether the QBO/Xero preflight gates the download.
 * Preflight renders counts, cap warnings, and every excluded
 * reference with its reason, so nothing drops silently.
 *
 * Downloads are plain GET navigations against tssg_export_stream;
 * the browser handles the file.
 *
 * Requires: jQuery, TSSGAjax, TSSGFormModal
 */

(function (window, $) {
    'use strict';

    $(function () {
        bindClientExport();
        bindInvoiceExport();
    });

    // -- Shared list-state lifting ------------------------------------------

    function checkedIds() {
        return $('input[name$="_ids[]"]:checked')
            .map(function () { return $(this).val(); })
            .get();
    }

    function liftFilters() {
        var filters = { search: String($('.tssg-search-input').val() || '').trim() };

        $('.tssg-filter select, .tssg-filter input').each(function () {
            var name  = $(this).attr('name');
            var value = $(this).val();
            if (name && value !== '') filters[name] = value;
        });

        return filters;
    }

    function currentViewMode() {
        return $('#tssg-list-table').data('view-mode') || 'default';
    }

    function initSelectedRow($wrap, $count) {
        var ids = checkedIds();

        if (ids.length) {
            $count.text(ids.length);
            $wrap.show();
        } else {
            $wrap.hide().find('input').prop('checked', false);
        }

        return ids;
    }

    function scopeParams(scopeName) {
        var scope  = $('input[name="' + scopeName + '"]:checked').val() || 'all';
        var params = { scope: scope };

        if (scope === 'selected') {
            params.ids = checkedIds().join(',');
        }
        if (scope === 'filters') {
            params.filters   = JSON.stringify(liftFilters());
            params.view_mode = currentViewMode();
        }

        return params;
    }

    function streamUrl(params) {
        params.action = 'tssg_export_stream';
        params.nonce  = window.TSSGAjax.nonce('tssg_export_stream');

        return window.TSSGAjax.ajaxUrl() + '?' + $.param(params);
    }

    // -- Client export --------------------------------------------------------

    function bindClientExport() {
        var $modal = $('#tssg-client-export-modal');
        if (!$modal.length) return;

        var harness = window.TSSGFormModal.bind({
            modal:     $modal,
            backdrop:  $('#tssg-client-export-backdrop'),
            closeBtn:  $('#tssg-client-export-close'),
            cancelBtn: $('#tssg-client-export-cancel'),
            submitBtn: $('#tssg-client-export-download'),
            feedback:  $('#tssg-client-export-feedback'),
            resetForm: reset,
            onSubmit:  download
        });

        $('#tssg-export-open').on('click', function () { harness.open(); });

        function reset() {
            initSelectedRow(
                $('#tssg-client-export-selected-wrap'),
                $('#tssg-client-export-selected-count')
            );
            $('input[name="tssg_client_export_scope"][value="all"]').prop('checked', true);
        }

        function download(api) {
            var params = scopeParams('tssg_client_export_scope');

            params.dataset = 'clients';
            params.format  = $('input[name="tssg_client_export_format"]:checked').val();

            window.location.href = streamUrl(params);
            api.close();
        }
    }

    // -- Invoice export --------------------------------------------------------

    function bindInvoiceExport() {
        var $modal = $('#tssg-invoice-export-modal');
        if (!$modal.length) return;

        var $dataset   = $('#tssg-invoice-export-dataset');
        var $primary   = $('#tssg-invoice-export-primary');
        var $preflight = $('#tssg-export-preflight');

        // A passed preflight is only valid for the exact inputs
        // it checked; any change invalidates it.
        var preflightPassed = false;

        var harness = window.TSSGFormModal.bind({
            modal:     $modal,
            backdrop:  $('#tssg-invoice-export-backdrop'),
            closeBtn:  $('#tssg-invoice-export-close'),
            cancelBtn: $('#tssg-invoice-export-cancel'),
            submitBtn: $primary,
            feedback:  $('#tssg-invoice-export-feedback'),
            resetForm: reset,
            onSubmit:  onPrimary
        });

        $('#tssg-export-open').on('click', function () { harness.open(); });

        $dataset.on('change', applyDataset);
        $modal.on('change input',
            'input[type="radio"], input[type="date"], .tssg-export-option',
            invalidatePreflight);

        function reset() {
            initSelectedRow(
                $('#tssg-invoice-export-selected-wrap'),
                $('#tssg-invoice-export-selected-count')
            );
            $('input[name="tssg_invoice_export_scope"][value="all"]').prop('checked', true);
            $('#tssg-invoice-export-from, #tssg-invoice-export-to').val('');
            applyDataset();
        }

        function selectedOption() {
            return $dataset.find('option:selected');
        }

        function needsPreflight() {
            return selectedOption().data('preflight') === 1
                || selectedOption().data('preflight') === '1';
        }

        function applyDataset() {
            var $opt    = selectedOption();
            var formats = String($opt.data('formats') || 'csv').split(',');
            var helper  = String($opt.data('helper') || '');

            // Formats: fall back to CSV when xlsx leaves the menu.
            var $xlsxWrap = $('#tssg-invoice-export-xlsx-wrap');
            if (formats.indexOf('xlsx') === -1) {
                if ($xlsxWrap.find('input').prop('checked')) {
                    $('input[name="tssg_invoice_export_format"][value="csv"]').prop('checked', true);
                }
                $xlsxWrap.hide();
            } else {
                $xlsxWrap.show();
            }

            $('#tssg-invoice-export-basis').text(String($opt.data('basis') || 'issue date'));

            if (helper !== '') {
                $('#tssg-invoice-export-helper').text(helper).show();
            } else {
                $('#tssg-invoice-export-helper').hide();
            }

            $('.tssg-export-preset-options').hide();
            $('#tssg-export-options-' + $opt.val()).show();

            invalidatePreflight();
        }

        function invalidatePreflight() {
            preflightPassed = false;
            $preflight.hide();
            $primary.text(needsPreflight() ? 'Check File' : 'Download');
        }

        function buildParams() {
            var params = scopeParams('tssg_invoice_export_scope');

            params.dataset = $dataset.val();
            params.format  = $('input[name="tssg_invoice_export_format"]:checked').val();

            var from = $('#tssg-invoice-export-from').val();
            var to   = $('#tssg-invoice-export-to').val();
            if (from) params.date_from = from;
            if (to)   params.date_to = to;

            $('#tssg-export-options-' + params.dataset + ' .tssg-export-option').each(function () {
                params[$(this).data('option-key')] = $(this).val();
            });

            return params;
        }

        function onPrimary(api) {
            if (needsPreflight() && !preflightPassed) {
                runPreflight(api);
                return;
            }

            window.location.href = streamUrl(buildParams());
            api.close();
        }

        function runPreflight(api) {
            api.busy('Checking...');

            window.TSSGAjax.post('tssg_export_preflight', buildParams())
                .done(function (res) {
                    api.busy(false);

                    if (!res || !res.success) {
                        api.feedback(window.TSSGAjax.message(res, 'Preflight failed.'), 'error');
                        return;
                    }

                    paintPreflight(res.data);

                    if (res.data.invoices === 0) {
                        api.feedback('Nothing to export in this scope.', 'info');
                        return;
                    }

                    preflightPassed = true;
                    $primary.text('Download');
                })
                .fail(function () { api.busy(false); });
        }

        function paintPreflight(data) {
            $('#tssg-export-preflight-counts').text(
                data.invoices + ' invoice' + (data.invoices === 1 ? '' : 's') + ', '
                + data.rows + ' row' + (data.rows === 1 ? '' : 's') + ' will export.'
            );

            var $warnings = $('#tssg-export-preflight-warnings').empty();
            data.warnings.forEach(function (w) {
                $warnings.append($('<p class="tssg-export-preflight-warning"></p>').text(w));
            });

            var $excluded = $('#tssg-export-preflight-excluded').empty();
            if (data.excluded.length) {
                var lines = data.excluded.map(function (e) {
                    return e.reference + ' (' + e.reason + ')';
                });
                $excluded.append(
                    $('<p class="tssg-export-preflight-excluded-line"></p>')
                        .text('Excluded ' + data.excluded.length + ': ' + lines.join(', '))
                );
            }

            $('#tssg-export-preflight').show();
        }
    }

})(window, jQuery);
