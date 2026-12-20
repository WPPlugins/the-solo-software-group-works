// assets/js/admin/vendors.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The Vendors module's screens: the Vendors list, the vendor page and
 * the vendor picker with its quick-add modal.
 *
 * Handles:
 *   the Vendors list: the Live / Archived toggle, a GET form of radios
 *     submitted on change
 *   the vendor page: Archive through its modal, which shows a refusal
 *     in place, and Restore through the confirm modal; Send Email,
 *     which opens core's email modal to the address in the Email
 *     field as it stands; the Tax ID
 *     field's Save, Replace and Clear, which post the number on their
 *     own action and never through the autosave; the Also known as
 *     rows, added and removed in place; and a draft with details and
 *     no name, which shows its warning and holds Done until it is
 *     named or discarded (the account page's mould)
 *   the vendor picker (x-tssg.vendor-select) on any page: its New
 *     vendor row opens the quick-add modal with the typed term, and
 *     the vendor it creates is selected in place; its keep-as-typed
 *     row hands the typed name to the host as tssg:vendor-keep-as-typed
 *
 * Requires: jQuery; on the vendor page and the picker's hosts
 * TSSGAjax, TSSGDom, TSSGFormModal, TSSGToast, TSSGValidation,
 * TSSGSearchable; TSSGMail where the person may send
 */

(function ($, window) {
    'use strict';

    // -- Helpers

    function toast(message) {
        if (window.TSSGToast && message) window.TSSGToast.show({ message: message });
    }

    function failMessage(res, textStatus, fallback) {
        return textStatus === 'error' ? window.TSSGAjax.message(res, fallback) : 'Network error. Try again.';
    }

    // -- The Vendors list

    // The Live / Archived toggle is a GET form of two radios: a pick
    // reloads the list on the other view (the chart's toggle).
    $(document).on('change', '.tssg-vendors-view input[type="radio"]', function () {
        $(this).closest('form').trigger('submit');
    });

    // -- The vendor picker

    // The typed term, remembered per select as it is typed, since the
    // combobox restores the chosen label before it fires an event row.
    $(document).on('input', '.searchable-wrap .searchable-input', function () {
        var $wrap   = $(this).closest('.searchable-wrap');
        var $select = $wrap.find('select[data-vendor-select]').first();
        if (!$select.length) $select = $wrap.prev('select[data-vendor-select]');
        if ($select.length) $select.data('vendorTyped', $(this).val());
    });

    var vendorQuickAdd = null;

    // The quick-add modal, bound once: Name prefilled with the typed
    // term, Default category and Terms, Add vendor, and More options,
    // a link to the full page carrying the name.
    function vendorQuickAddModal() {
        if (vendorQuickAdd !== null) return vendorQuickAdd;

        var $modal = $('#tssg-vendor-quick-add');
        if (!$modal.length || !window.TSSGFormModal) return null;

        var $name     = $('#tssg-vendor-quick-add-name');
        var $category = $('#tssg-vendor-quick-add-category');
        var $terms    = $('#tssg-vendor-quick-add-terms');
        var $more     = $('#tssg-vendor-quick-add-more');
        var newUrl    = String($modal.data('new-url') || '');
        var context   = {};

        function refreshMore() {
            var name = String($name.val() || '').trim();
            $more.attr('href', newUrl + (name !== '' ? '&name=' + encodeURIComponent(name) : ''));
        }

        var modal = window.TSSGFormModal.bind({
            modal:       $modal,
            backdrop:    $('#tssg-vendor-quick-add-backdrop'),
            closeBtn:    $('#tssg-vendor-quick-add-close'),
            cancelBtn:   $('#tssg-vendor-quick-add-cancel'),
            submitBtn:   $('#tssg-vendor-quick-add-submit'),
            feedback:    $('#tssg-vendor-quick-add-feedback'),
            focusOnOpen: $name,
            resetForm:   function (extra) {
                context = $.extend({ name: '', onCreated: null }, extra || {});
                $name.val(context.name);
                $category.val('');
                $terms.val('30');
                refreshMore();
            },
            onSubmit:    function (api) {
                var name = String($name.val() || '').trim();
                if (!name) {
                    api.feedback("Enter the vendor's name.", 'error');
                    $name.trigger('focus');
                    return;
                }

                api.busy('Adding...');
                window.TSSGAjax.post('tssg_af_vendor_create', {
                    name:               name,
                    default_account_id: $category.val() || 0,
                    terms_days:         $terms.val(),
                }, { silentFail: true })
                    .done(function (d) {
                        var onCreated = context.onCreated;
                        modal.close();
                        if (onCreated) onCreated(d);
                        toast(d.message || 'Vendor added.');
                    })
                    .fail(function (res, textStatus) {
                        api.feedback(failMessage(res, textStatus, 'The vendor was not added.'), 'error');
                        api.busy(false);
                    });
            },
        });

        $modal.on('input change', '#tssg-vendor-quick-add-name', refreshMore);

        vendorQuickAdd = { open: function (extra) { modal.open(extra); } };
        return vendorQuickAdd;
    }

    // The picker's event rows. New vendor creates one in place and
    // selects it, which autosaves vendor_id as any pick would; the
    // keep-as-typed row is the host's to answer.
    $(document).on('tssg:searchable-add-new', 'select[data-vendor-select]', function (e, detail) {
        if (!detail) return;

        var $select = $(this);
        var typed   = String($select.data('vendorTyped') || '').trim();

        if (detail.key === 'vendor') {
            var modal = vendorQuickAddModal();
            if (!modal) return;
            modal.open({
                name:      typed,
                onCreated: function (d) {
                    window.TSSGSearchable.addOption($select, d.id, d.name);
                },
            });
            return;
        }

        if (detail.key === 'vendor-payee') {
            $select.trigger('tssg:vendor-keep-as-typed', [{ text: typed, select: $select[0] }]);
        }
    });

    // -- The vendor page: Send Email

    // The email modal is core's (TSSGMail.compose(), mail-compose.js),
    // drawn on every page for a person who may send. To starts with
    // the address in the Email field as it stands now, saved or a
    // moment from saving, under the vendor's name.
    $(document).on('click', '.tssg-vendor-email-btn', function () {
        if (!window.TSSGMail || typeof window.TSSGMail.compose !== 'function') return;

        var $btn    = $(this);
        var address = String($('#email').val() || $btn.attr('data-vendor-email') || '').trim();
        var name    = String($('#name').val() || $btn.attr('data-vendor-name') || '').trim();

        window.TSSGMail.compose({ to: address !== '' ? [{ address: address, name: name }] : [] });
    });

    // -- The vendor page: Archive and Restore

    $(function () {
        var $modal = $('#tssg-vendor-archive-modal');
        if (!$modal.length || !window.TSSGFormModal) return;

        var modal = window.TSSGFormModal.bind({
            modal:     $modal,
            backdrop:  $('#tssg-vendor-archive-backdrop'),
            closeBtn:  $('#tssg-vendor-archive-close'),
            cancelBtn: $('#tssg-vendor-archive-cancel'),
            submitBtn: $('#tssg-vendor-archive-submit'),
            feedback:  $('#tssg-vendor-archive-feedback'),
            onSubmit:  function (api) {
                api.busy('Archiving...');
                window.TSSGAjax.post('tssg_af_vendor_archive', { vendor_id: $modal.data('vendor-id') }, { silentFail: true })
                    .done(function () { window.location.reload(); })
                    .fail(function (res, textStatus) {
                        api.feedback(failMessage(res, textStatus, 'The vendor was not archived.'), 'error');
                        api.busy(false);
                    });
            },
        });

        $(document).on('click', '.tssg-vendor-archive-btn', function () {
            modal.open();
        });
    });

    $(document).on('click', '.tssg-vendor-restore-btn', function () {
        var $btn = $(this);

        window.TSSGAjax.confirmThen({
            title:        'Restore vendor',
            message:      'Put this vendor back on the live list and in the pickers?',
            confirmLabel: 'Restore',
            confirmClass: 'tssg-modal-btn-primary',
        }, function () {
            $btn.prop('disabled', true);
            window.TSSGAjax.post('tssg_af_vendor_restore', { vendor_id: $btn.data('vendor-id') }, { errorFallback: 'The vendor did not change.' })
                .done(function () { window.location.reload(); })
                .fail(function () { $btn.prop('disabled', false); });
        });
    });

    // -- The vendor page: the tax id

    // The number is posted on its own action, read once and never
    // echoed back; the field then reads the kind and the last four.
    $(function () {
        var $box = $('#tssg-vendor-tax-id');
        if (!$box.length) return;

        var $stored = $box.find('.tssg-vendor-tax-id-stored');
        var $form   = $box.find('.tssg-vendor-tax-id-form');
        var $label  = $('#tssg-vendor-tax-id-label');
        var $input  = $box.find('.tssg-vendor-tax-id-input');
        var $kind   = $box.find('.tssg-vendor-tax-id-kind');
        var $cancel = $box.find('.tssg-vendor-tax-id-cancel');

        function showForm() {
            $stored.prop('hidden', true);
            $form.prop('hidden', false);
            $cancel.prop('hidden', String($box.data('stored')) !== '1');
            $input.val('').trigger('focus');
        }

        function showStored(label) {
            $box.data('stored', '1');
            $label.text(label);
            $form.prop('hidden', true);
            $stored.prop('hidden', false);
            $input.val('');
        }

        $box.on('click', '.tssg-vendor-tax-id-replace', showForm);

        $box.on('click', '.tssg-vendor-tax-id-cancel', function () {
            $form.prop('hidden', true);
            $stored.prop('hidden', false);
            $input.val('');
        });

        $box.on('click', '.tssg-vendor-tax-id-save', function () {
            var $btn   = $(this);
            var digits = ($input.val() || '').replace(/\D+/g, '');

            if (digits.length !== 9) {
                if (window.TSSGValidation) window.TSSGValidation.showFieldWarning($input, 'Enter the nine digits of the EIN or SSN.');
                return;
            }

            // A number no agency ever issued, said before the request
            // (VendorService::taxIdRefusal(), which holds the rule).
            var never = $kind.val() === 'ssn'
                ? (/^(000|666)/.test(digits) || digits.substr(3, 2) === '00' || digits.substr(5) === '0000'
                    ? 'That is not an SSN: one never starts with 000 or 666, and neither its middle two digits nor its last four are all zeros.'
                    : '')
                : (/^00/.test(digits) ? 'That is not an EIN: one never starts with 00.' : '');
            if (never !== '') {
                if (window.TSSGValidation) window.TSSGValidation.showFieldWarning($input, never);
                return;
            }
            if (window.TSSGValidation) window.TSSGValidation.clearFieldError($input);

            $btn.prop('disabled', true);
            window.TSSGAjax.post('tssg_af_vendor_tax_id_save', {
                vendor_id: $box.data('vendor-id'),
                tax_id:    digits,
                kind:      $kind.val(),
            }, { errorFallback: 'The tax ID was not saved.' })
                .done(function (d) {
                    showStored(d.label || '');
                    toast(d.message || 'Tax ID saved.');
                })
                .always(function () { $btn.prop('disabled', false); });
        });

        $box.on('click', '.tssg-vendor-tax-id-clear', function () {
            var $btn = $(this);

            window.TSSGAjax.confirmThen({
                title:        'Clear tax ID',
                message:      'Remove the stored tax ID? You can enter a new one at any time.',
                confirmLabel: 'Clear',
                confirmClass: 'tssg-modal-btn-danger',
            }, function () {
                $btn.prop('disabled', true);
                window.TSSGAjax.post('tssg_af_vendor_tax_id_clear', { vendor_id: $box.data('vendor-id') }, { errorFallback: 'The tax ID was not cleared.' })
                    .done(function (d) {
                        $box.data('stored', '0');
                        $label.text('');
                        showForm();
                        toast(d.message || 'Tax ID cleared.');
                    })
                    .always(function () { $btn.prop('disabled', false); });
            });
        });
    });

    // -- The vendor page: Also known as

    $(function () {
        var $box = $('#tssg-vendor-aliases');
        if (!$box.length) return;

        var $rows     = $('#tssg-vendor-alias-rows');
        var $pattern  = $('#tssg-vendor-alias-pattern');
        var $kind     = $('#tssg-vendor-alias-kind');
        var $feedback = $('#tssg-vendor-alias-feedback');

        function feedback(message) {
            $feedback.text(message || '').prop('hidden', !message);
        }

        function cell(label, text, cls) {
            return $('<td>').attr('data-label', label).addClass(cls || '').text(text);
        }

        function appendRow(d) {
            $rows.find('.tssg-vendor-aliases-empty').remove();
            $('<tr>').attr('data-alias-id', d.id)
                .append(cell('Name', d.pattern, 'tssg-vendor-alias-pattern'))
                .append(cell('Matches', d.match_label))
                .append(cell('From', d.source_label))
                .append(cell('Hits', '0', 'text-right'))
                .append(cell('Last hit', ''))
                .append($('<td class="tssg-vendor-alias-remove-col">').append(
                    $('<button type="button" class="row-delete-btn tssg-vendor-alias-remove" title="Remove" aria-label="Remove">×</button>').attr('data-alias-id', d.id)
                ))
                .appendTo($rows);
        }

        function emptyIfNone() {
            if ($rows.find('tr[data-alias-id]').length) return;
            $rows.append('<tr class="tssg-vendor-aliases-empty"><td colspan="6">No other names yet.</td></tr>');
        }

        $('#tssg-vendor-alias-add').on('click', function () {
            var $btn    = $(this);
            var pattern = String($pattern.val() || '').trim();

            if (pattern === '') {
                feedback('Enter the name as the receipt, card or statement writes it.');
                $pattern.trigger('focus');
                return;
            }

            feedback('');
            $btn.prop('disabled', true);
            window.TSSGAjax.post('tssg_af_vendor_alias_add', {
                vendor_id:  $box.data('vendor-id'),
                pattern:    pattern,
                match_kind: $kind.val(),
            }, { silentFail: true })
                .done(function (d) {
                    appendRow(d);
                    $pattern.val('');
                    toast(d.message || 'Alias added.');
                })
                .fail(function (res, textStatus) {
                    feedback(failMessage(res, textStatus, 'The alias was not added.'));
                })
                .always(function () { $btn.prop('disabled', false); });
        });

        $pattern.on('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                $('#tssg-vendor-alias-add').trigger('click');
            }
        });

        $rows.on('click', '.tssg-vendor-alias-remove', function () {
            var $btn = $(this);
            var $row = $btn.closest('tr');

            window.TSSGAjax.confirmThen({
                title:        'Remove name',
                message:      'Stop matching "' + $row.find('.tssg-vendor-alias-pattern').text() + '" to this vendor?',
                confirmLabel: 'Remove',
                confirmClass: 'tssg-modal-btn-danger',
            }, function () {
                $btn.prop('disabled', true);
                window.TSSGAjax.post('tssg_af_vendor_alias_remove', { alias_id: $btn.data('alias-id') }, { errorFallback: 'The alias was not removed.' })
                    .done(function (d) {
                        $row.remove();
                        emptyIfNone();
                        toast(d.message || 'Alias removed.');
                    })
                    .fail(function () { $btn.prop('disabled', false); });
            });
        });
    });

    // -- The vendor page: a draft without a name

    // A new vendor is a draft until its name is saved (Vendor::
    // meetsMinimumCriteria). A detail saved while the name is empty
    // shows the banner and the field warning; the save that names it
    // clears both and retitles the page. Done on a draft with details
    // asks first, through header.js's tssg:before-leave.
    $(function () {
        var $banner = $('#tssg-vendor-unnamed');
        var $modal  = $('#tssg-unnamed-modal');
        if (!$banner.length) return;

        var $name   = $('[data-field="name"]');
        var isDraft = String($banner.data('draft')) === '1';

        // The page is registered as Edit vendor; a draft reads New
        // vendor until it is named, as the header already does.
        if (isDraft) document.title = document.title.replace('Edit vendor', 'New vendor');

        function nameEmpty() {
            return String($name.val() || '').trim() === '';
        }

        function warn() {
            $banner.prop('hidden', false);
            if (window.TSSGValidation) window.TSSGValidation.showFieldWarning($name, 'Add a name to keep this vendor.');
        }

        function settle() {
            isDraft = false;
            $banner.prop('hidden', true);
            if (window.TSSGValidation) window.TSSGValidation.clearFieldError($name);
            document.title = document.title.replace('New vendor', 'Edit vendor');
        }

        $(document).on('tssg:field-saved', function (e, data) {
            if (!isDraft || !data || !data.$field) return;

            if (data.responseData && data.responseData.is_draft === false) {
                settle();
                return;
            }

            if (data.$field.data('field') !== 'name' && nameEmpty()) warn();
        });

        if (!$modal.length || !window.TSSGFormModal) return;

        var modal = window.TSSGFormModal.bind({
            modal:     $modal,
            backdrop:  $('#tssg-unnamed-backdrop'),
            closeBtn:  $('#tssg-unnamed-close'),
            cancelBtn: $('#tssg-unnamed-name'),
            submitBtn: $('#tssg-unnamed-discard'),
            feedback:  $('#tssg-unnamed-feedback'),
            onSubmit:  function (api) {
                api.busy('Discarding...');
                window.TSSGAjax.post('tssg_af_vendor_discard', { vendor_id: $modal.data('vendor-id') }, { silentFail: true })
                    .done(function (d) {
                        if (d.url) window.location.href = d.url;
                    })
                    .fail(function (res, textStatus) {
                        api.feedback(failMessage(res, textStatus, 'The vendor was not discarded.'), 'error');
                        api.busy(false);
                    });
            },
        });

        // Add a name closes the prompt and puts the cursor in the field.
        $('#tssg-unnamed-name').on('click', function () {
            window.setTimeout(function () { $name.trigger('focus'); }, 50);
        });

        // Done, on a picker's round trip, and the header's back link
        // the rest of the time (header.js asks both before leaving).
        $(document).on('tssg:before-leave', '#tssg-header-done-btn, .tssg-context-back', function (e) {
            if (!isDraft || $banner.prop('hidden')) return;
            e.preventDefault();
            modal.open();
        });
    });
})(jQuery, window);
