// assets/js/admin/client-import.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Client import surfaces.
 *
 * Wizard (clients list): upload -> map -> chunked run against
 * ImportHandler. The mapping rows clone the server-rendered
 * <template>; progress polls tssg_import_run until done, then the
 * summary offers the row report and the welcome queue. Closing
 * mid-run cancels: finalize deletes the staged file and state but
 * keeps created records.
 *
 * Phone contact picker: on browsers with the Contact Picker API,
 * picked contacts become a client-built vCard (property names come
 * from the vCard spec, so no CRM field list lives in JS). The
 * wizard multi-selects and stages the .vcf like any upload; the
 * client edit page single-selects and posts it to single_parse,
 * filling empty fields through the same path as Fill from File.
 *
 * TSSGAjax done callbacks receive res.data unwrapped; non-success
 * envelopes and transport failures both land in fail.
 *
 * Fill from File (client edit): posts one file to single_parse
 * and writes returned values into empty fields only. Selects
 * persist through their change handler; text fields persist via
 * tssg:force-save, since their normal save rides blur, which a
 * programmatic fill never fires. A returned identity match
 * shows a fixed dismissible banner, since the actions panel sits
 * below the fold on mobile. The header contact button shares the
 * sidebar binding.
 *
 * vCard (client view): builds the single-client export URL and
 * navigates, handing the file to the phone's contacts app.
 *
 * Requires: jQuery, TSSGAjax, TSSGFormModal, TSSGDom
 */

(function (window, $) {
    'use strict';

    $(function () {
        bindWizard();
        bindFillFromFile();
        bindVcard();
    });

    // -- Import wizard -----------------------------------------------------

    function bindWizard() {
        var $modal = $('#tssg-client-import-modal');
        if (!$modal.length) return;

        var state = freshState();

        var $primary  = $('#tssg-import-primary');
        var $cancel   = $('#tssg-import-cancel');
        var $feedback = $('#tssg-import-feedback');

        var harness = window.TSSGFormModal.bind({
            modal:     $modal,
            backdrop:  $('#tssg-import-backdrop'),
            closeBtn:  $('#tssg-import-close'),
            submitBtn: $primary,
            feedback:  $feedback,
            resetForm: reset,
            onSubmit:  onPrimary
        });

        $('#tssg-import-open').on('click', function () { harness.open(); });

        // Backdrop and X already close via the harness; a live run
        // or an unfinalized token also needs server cleanup.
        $('#tssg-import-close, #tssg-import-backdrop').on('click', abandon);

        // Reloads and closed tabs never click Close; without this
        // the one-import-per-site lock outlives the page.
        window.addEventListener('pagehide', function () {
            if (state.finalized || !state.token || !navigator.sendBeacon) return;

            var form = new FormData();
            form.append('action', 'tssg_import_finalize');
            form.append('nonce', window.TSSGAjax.nonce('tssg_import_finalize'));
            form.append('token', state.token);

            navigator.sendBeacon(window.TSSGAjax.ajaxUrl(), form);
            state.finalized = true;
        });

        $cancel.on('click', function () {
            if (state.running) {
                state.cancelled = true;
                window.TSSGAjax.busyLabel($cancel.prop('disabled', true), 'Cancelling...');
                return;
            }
            abandon();
            harness.close();
        });

        $('#tssg-import-welcome-btn').on('click', queueWelcomes);

        // Chromium Android only; the button stays hidden elsewhere.
        if (window.navigator.contacts && typeof navigator.contacts.select === 'function') {
            $('#tssg-import-picker-wrap').show();
        }

        $('#tssg-import-contacts-btn').on('click', pickContacts);

        function freshState() {
            return {
                token: '', total: 0, step: 'upload',
                running: false, cancelled: false, finalized: true
            };
        }

        function reset() {
            state = freshState();
            $('#tssg-import-file').val('');
            $('#tssg-import-map-rows').empty();
            $('#tssg-import-summary').hide();
            $('#tssg-import-errors-link').hide();
            $('#tssg-import-welcome-btn').hide().prop('disabled', false);
            $('#tssg-import-progress-fill').css('width', '0%');
            $('.tssg-import-progress, #tssg-import-progress-text').removeClass('is-complete');
            $('#tssg-import-welcome').prop('checked', false);
            $cancel.prop('disabled', false).text('Cancel');
            showStep('upload');
        }

        function showStep(step) {
            state.step = step;
            $('[data-import-step]').hide();
            $('[data-import-step="' + step + '"]').show();

            var labels = { upload: 'Upload', map: 'Start Import', run: 'Done' };
            $primary.text(labels[step]);
            $primary.prop('disabled', step === 'run' && state.running);
        }

        function onPrimary() {
            if (state.step === 'upload') return stage();
            if (state.step === 'map') return startRun();

            // Done on the summary panel.
            abandon();
            harness.close();
        }

        // -- Stage

        function stage() {
            var input = $('#tssg-import-file')[0];
            if (!input.files || !input.files.length) {
                harness.feedback('Choose a file first.', 'error');
                return;
            }

            var form = new FormData();
            form.append('action', 'tssg_import_stage');
            form.append('nonce', window.TSSGAjax.nonce('tssg_import_stage'));
            form.append('file', input.files[0]);

            harness.busy('Uploading...');

            $.ajax({
                url:         window.TSSGAjax.ajaxUrl(),
                method:      'POST',
                data:        form,
                processData: false,
                contentType: false
            }).done(function (res) {
                harness.busy(false);

                if (!res || !res.success) {
                    harness.feedback(window.TSSGAjax.message(res, 'Upload failed.'), 'error');
                    return;
                }

                state.token     = res.data.token;
                state.total     = res.data.row_count;
                state.finalized = false;

                buildMapping(res.data.columns);
                $('#tssg-import-count').text(
                    res.data.row_count + ' row' + (res.data.row_count === 1 ? '' : 's') + ' detected.'
                );
                showStep('map');
            }).fail(function () {
                harness.busy(false);
                harness.feedback('Upload failed. Check your connection and try again.', 'error');
            });
        }

        function buildMapping(columns) {
            var tpl   = document.getElementById('tssg-import-map-row-tpl');
            var $rows = $('#tssg-import-map-rows').empty();

            columns.forEach(function (col) {
                var $row = $(tpl.content.firstElementChild.cloneNode(true));

                $row.find('.tssg-import-map-header').text(col.header);
                $row.find('.tssg-import-map-sample').text(col.sample ? 'e.g. ' + col.sample : '');
                $row.find('.tssg-import-map-select').val(col.suggested || '');

                $rows.append($row);
            });
        }

        // -- Phone contact picker

        function pickContacts() {
            navigator.contacts.select(['name', 'tel', 'email', 'address'], { multiple: true })
                .then(function (contacts) {
                    if (!contacts || !contacts.length) return;

                    var file = new File(
                        [vcardFile(contacts)],
                        'phone-contacts.vcf',
                        { type: 'text/vcard' }
                    );

                    var transfer = new DataTransfer();
                    transfer.items.add(file);
                    $('#tssg-import-file')[0].files = transfer.files;

                    stage();
                })
                .catch(function () {
                    // Cancel rejects on some builds; treat it like one.
                });
        }

        // -- Run

        function startRun() {
            var mapping = $('#tssg-import-map-rows .tssg-import-map-select')
                .map(function () { return $(this).val(); })
                .get();

            if (!mapping.some(function (k) { return k !== ''; })) {
                harness.feedback('Map at least one column before running.', 'error');
                return;
            }

            state.runPayload = {
                token:          state.token,
                mapping:        JSON.stringify(mapping),
                type_strategy:  $('#tssg-import-type-strategy').val(),
                duplicates:     $('#tssg-import-duplicates').val(),
                default_status: $('#tssg-import-status').val(),
                welcome:        $('#tssg-import-welcome').is(':checked') ? '1' : '0'
            };

            state.running = true;
            showStep('run');
            harness.busy('Importing...');
            runChunk();
        }

        function runChunk() {
            window.TSSGAjax.post('tssg_import_run', state.runPayload, { silentFail: true })
                .done(function (data) {
                    paintProgress(data);

                    if (state.cancelled) {
                        finalize(function () {
                            harness.feedback('Import cancelled. Records already created were kept.', 'info');
                            state.running = false;
                            showSummary(data.counters, true);
                        });
                        return;
                    }

                    if (data.done) {
                        state.running = false;
                        harness.busy(false);
                        showSummary(data.counters, false);
                        return;
                    }

                    runChunk();
                })
                .fail(function (res) {
                    runFailed(window.TSSGAjax.message(
                        res,
                        'The import stopped. Reopen the import to retry; the run resumes where it stopped.'
                    ));
                });
        }

        function runFailed(msg) {
            state.running = false;
            harness.busy(false);
            $cancel.prop('disabled', false).text('Cancel');
            harness.feedback(msg, 'error');
        }

        function paintProgress(data) {
            var pct = data.total > 0 ? Math.round((data.offset / data.total) * 100) : 100;
            var c   = data.counters;

            $('#tssg-import-progress-fill').css('width', pct + '%');
            $('#tssg-import-progress-text').text(
                data.offset + ' of ' + data.total + ' rows - '
                + c.created + ' created, ' + c.updated + ' updated, '
                + c.skipped + ' skipped, ' + c.errors + ' errors'
            );
        }

        function showSummary(counters, wasCancelled) {
            state.step = 'run';
            $primary.text('Done').prop('disabled', false);
            $cancel.prop('disabled', false).text('Close');

            if (!wasCancelled) {
                $('#tssg-import-progress-fill').css('width', '100%');
                $('.tssg-import-progress, #tssg-import-progress-text').addClass('is-complete');
                $('#tssg-import-progress-text').text('Complete');
            }

            var parts = [counters.created + ' created'];
            if (counters.drafts)   parts.push(counters.drafts + ' saved as drafts (missing email or phone)');
            if (counters.updated)  parts.push(counters.updated + ' updated');
            if (counters.skipped)  parts.push(counters.skipped + ' skipped');
            if (counters.errors)   parts.push(counters.errors + ' errors');
            if (counters.warnings) parts.push(counters.warnings + ' warnings');

            $('#tssg-import-summary-line').text(
                (wasCancelled ? 'Stopped early: ' : 'Import complete: ') + parts.join(', ') + '.'
            );

            var hasReport = counters.errors + counters.warnings + counters.skipped > 0;
            if (hasReport && !state.finalized) {
                $('#tssg-import-errors-link')
                    .attr('data-nav-href',
                        window.TSSGAjax.ajaxUrl()
                        + '?action=tssg_import_errors'
                        + '&token=' + encodeURIComponent(state.token)
                        + '&nonce=' + encodeURIComponent(window.TSSGAjax.nonce('tssg_import_errors')))
                    .show();
            }

            var welcomeOff = state.runPayload && state.runPayload.welcome !== '1';
            if (!wasCancelled && welcomeOff && counters.created > 0) {
                $('#tssg-import-welcome-btn').show();
            }

            $('#tssg-import-summary').show();

            // The list underneath is stale the moment a row is written.
            // Refresh it now rather than on close, so the current view,
            // its counts, and the Drafts badge are already correct when
            // the modal goes away. Cancelled runs keep what they created,
            // so they refresh too.
            if (counters.created || counters.updated) {
                $(document).trigger('tssg:list-refresh');
            }
        }

        function queueWelcomes() {
            var $btn = $('#tssg-import-welcome-btn');

            window.TSSGAjax.withBusy($btn, 'Queueing...', function (release) {
                window.TSSGAjax.post('tssg_import_welcome', { token: state.token })
                    .done(function (data) {
                        release();
                        harness.feedback('Queued ' + data.queued + ' welcome message'
                            + (data.queued === 1 ? '' : 's') + '.', 'success');
                        $btn.hide();
                    })
                    .fail(release);
            });
        }

        // -- Cleanup

        function finalize(then) {
            if (state.finalized || !state.token) {
                if (then) then();
                return;
            }

            state.finalized = true;
            window.TSSGAjax.post('tssg_import_finalize', { token: state.token }, { silentFail: true })
                .always(function () { if (then) then(); });
        }

        function abandon() {
            if (state.running) state.cancelled = true;
            finalize();
        }
    }

    // -- Contact picker card builder -------------------------------------------

    /** Concatenate picked contacts into one multi-card vCard file. */
    function vcardFile(contacts) {
        return contacts.map(contactCard).join('');
    }

    /**
     * One vCard 3.0 card from a Contact Picker result. The name
     * splits like the reader's FN fallback: last token is the
     * last name, a single token is the first name. ADR components
     * follow the spec order the reader maps from: PO, extended
     * (street 2), street, city, state, zip, country.
     */
    function contactCard(contact) {
        var name   = String((contact.name || [])[0] || '').trim();
        var tokens = name ? name.split(/\s+/) : [];
        var first  = '';
        var last   = '';

        if (tokens.length > 1) {
            last  = tokens.pop();
            first = tokens.join(' ');
        } else if (tokens.length === 1) {
            first = tokens[0];
        }

        var phone = String((contact.tel || [])[0] || '').trim();
        var email = String((contact.email || [])[0] || '').trim();

        var lines = [
            'BEGIN:VCARD',
            'VERSION:3.0',
            'N:' + vEsc(last) + ';' + vEsc(first) + ';;;',
            'FN:' + vEsc(name)
        ];

        if (phone) lines.push('TEL;TYPE=CELL:' + vEsc(phone));
        if (email) lines.push('EMAIL:' + vEsc(email));

        var address = (contact.address || [])[0];
        if (address) {
            var line  = address.addressLine || [];
            var parts = [
                '',
                String(line[1] || '').trim(),
                String(line[0] || '').trim(),
                String(address.city || '').trim(),
                String(address.region || '').trim(),
                String(address.postalCode || '').trim(),
                String(address.country || '').trim()
            ];

            if (parts.join('') !== '') {
                lines.push('ADR;TYPE=HOME:' + parts.map(vEsc).join(';'));
            }
        }

        lines.push('END:VCARD');

        return lines.join('\r\n') + '\r\n';
    }

    /** Escape a vCard value per RFC 2426. */
    function vEsc(value) {
        return String(value)
            .replace(/\\/g, '\\\\')
            .replace(/\n/g, '\\n')
            .replace(/,/g, '\\,')
            .replace(/;/g, '\\;');
    }

    // -- Fill from File -----------------------------------------------------

    /**
     * Canonical keys that live in a block rather than on the
     * model form: address fields target the primary address
     * block; person fields target the primary contact block when
     * one exists (commercial edit) and the model form otherwise.
     */
    var ADDRESS_KEYS = ['street', 'street_2', 'city', 'state', 'zip', 'country'];
    var CONTACT_KEYS = { first_name: 'first_name', last_name: 'last_name', contact_title: 'title', email: 'email', phone: 'phone' };

    function bindFillFromFile() {
        var $fileBtn = $('#tssg-fill-from-file-btn');
        if (!$fileBtn.length) return;

        var $input = $('#tssg-fill-from-file-input');

        $fileBtn.on('click', function () { $input.trigger('click'); });

        $input.on('change', function () {
            if (!this.files || !this.files.length) return;

            parseAndFill(this.files[0]);
            $input.val('');
        });

        // Same fill path, sourced from the phone's contacts. The
        // picked contact becomes a client-built vCard posted to
        // single_parse; Chromium Android only, hidden elsewhere.
        var $contactBtns = $('#tssg-fill-contact-btn, #tssg-header-fill-contact-btn');

        if (window.navigator.contacts && typeof navigator.contacts.select === 'function') {
            $contactBtns.show();
        }

        $('#tssg-fill-dup-banner-close').on('click', function () {
            $('#tssg-fill-dup-banner').hide();
        });

        $contactBtns.on('click', function () {
            navigator.contacts.select(['name', 'tel', 'email', 'address'], { multiple: false })
                .then(function (contacts) {
                    if (!contacts || !contacts.length) return;

                    parseAndFill(new File(
                        [vcardFile(contacts)],
                        'phone-contact.vcf',
                        { type: 'text/vcard' }
                    ));
                })
                .catch(function () {
                    // Cancel rejects on some builds; treat it like one.
                });
        });
    }

    /** Post one contact file to single_parse and fill empty fields. */
    function parseAndFill(file) {
        $('#tssg-fill-dup-banner').hide();

        var form = new FormData();
        form.append('action', 'tssg_import_single_parse');
        form.append('nonce', window.TSSGAjax.nonce('tssg_import_single_parse'));
        form.append('file', file);
        form.append('exclude_id', $('#model-id').val() || '0');

        $.ajax({
            url:         window.TSSGAjax.ajaxUrl(),
            method:      'POST',
            data:        form,
            processData: false,
            contentType: false
        }).done(function (res) {
            if (!res || !res.success) {
                flashFill(window.TSSGAjax.message(res, 'The file could not be read.'), 'error');
                return;
            }
            applyParsed(res.data.fields, res.data.labels, res.data.duplicate || null);
        }).fail(function () {
            flashFill('The file could not be read. Check your connection and try again.', 'error');
        });
    }

    function applyParsed(fields, labels, duplicate) {
        var filled = [];

        var $contact = $('.contact-block[data-is-primary="1"]').first();
        var $address = primaryAddressBlock();

        $.each(fields, function (key, value) {
            var wrote = false;

            if (ADDRESS_KEYS.indexOf(key) !== -1) {
                wrote = fillField(findAddressField($address, key), value);
            } else if (CONTACT_KEYS[key] && $contact.length) {
                wrote = fillField(
                    $contact.find('[data-contact-field="' + CONTACT_KEYS[key] + '"]').filter(':visible').first(),
                    value
                );

                // Email and phone mirror onto the model when a
                // model-level field exists and is empty too.
                if (key === 'email' || key === 'phone') {
                    fillField($('.autosave-field[data-field="' + key + '"]').first(), value);
                }
            } else {
                wrote = fillField($('.autosave-field[data-field="' + key + '"]').first(), value);
            }

            if (wrote) filled.push(labels[key] || key);
        });

        flashFill(
            filled.length
                ? 'Filled: ' + filled.join(', ') + '.'
                : 'Nothing to fill: no empty matching fields on this page.',
            filled.length ? 'success' : 'info'
        );

        // The actions panel sits below the fold on mobile, so the
        // duplicate warning rides a fixed banner instead.
        if (duplicate) {
            $('#tssg-fill-dup-banner-msg').text(
                'Possible duplicate: "' + duplicate.title + '"'
            );
            $('#tssg-fill-dup-banner').show();
        }
    }

    function primaryAddressBlock() {
        var $blocks = $('.address-block');

        var $primary = $blocks.filter(function () {
            return String($(this).data('address-roles') || '').indexOf('primary') !== -1;
        }).first();

        return $primary.length ? $primary : $blocks.first();
    }

    /**
     * State and country render as a select plus a text fallback
     * sharing the data attribute; the visible one is live.
     */
    function findAddressField($block, key) {
        if (!$block || !$block.length) return $();

        var $candidates = $block.find('[data-address-field="' + key + '"]');

        return $candidates.length > 1
            ? $candidates.filter(':visible').first()
            : $candidates.first();
    }

    /**
     * Write into an empty field only; returns whether it wrote.
     * Selects persist through their change handler; text fields
     * save on blur, which never fires here, so they persist
     * through the autosave force-save hook instead.
     */
    function fillField($field, value) {
        if (!$field || !$field.length) return false;
        if (String($field.val() || '').trim() !== '') return false;

        if ($field.is('select')) {
            var match = matchOption($field, value);
            if (match === null) return false;
            $field.val(match).trigger('change');
            return true;
        }

        $field.val(value).trigger('input');
        $(document).trigger('tssg:force-save', [$field]);
        return true;
    }

    /** Match a select option by value, then by label, case-insensitively. */
    function matchOption($select, value) {
        var wanted = String(value).toLowerCase();
        var found  = null;

        $select.find('option').each(function () {
            if (found !== null) return;
            var v = String(this.value).toLowerCase();
            var t = String($(this).text()).trim().toLowerCase();
            if (v !== '' && (v === wanted || t === wanted)) found = this.value;
        });

        return found;
    }

    function flashFill(msg, type) {
        window.TSSGDom.flashFeedback($('#tssg-fill-feedback'), msg, type);
    }

    // -- vCard download -------------------------------------------------------

    function bindVcard() {
        $(document).on('click', '[data-vcard-client]', function () {
            var id = $(this).data('vcard-client');

            window.location.href = window.TSSGAjax.ajaxUrl()
                + '?action=tssg_export_stream'
                + '&nonce=' + encodeURIComponent(window.TSSGAjax.nonce('tssg_export_stream'))
                + '&dataset=clients&format=vcf&scope=selected'
                + '&ids=' + encodeURIComponent(id);
        });
    }

})(window, jQuery);
