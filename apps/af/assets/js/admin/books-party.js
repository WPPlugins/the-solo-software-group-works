/**
 * assets/js/admin/books-party.js
 * Copyright (c) 2026 The Solo Software Group
 *
 * The Job select under a Client field, shared by the expense, bill
 * and trip editors and the journal editor's line cards
 * (modules/expenses.md 4 and 15, question 7): once a client is chosen
 * the select fills with that client's jobs from tssg_af_party_jobs,
 * "No job (optional)" first, and empties again with the client. The
 * options come through core's Party contract, so Books never reads a
 * CRM table here or anywhere.
 *
 * Exposes window.TSSGBooksParty.loadJobs(clientRef, $job).
 */
(function ($) {
    'use strict';

    function loadJobs(clientRef, $job) {
        if (!$job || !$job.length) return;

        function fill(options) {
            $job.empty().append($('<option>').attr('value', '').text('No job (optional)'));
            $.each(options || [], function (i, option) {
                $job.append($('<option>').attr('value', option.value).text(option.label));
            });
            $job.prop('disabled', false);
            if ($job.val() !== '') $job.val('');
            $job.trigger('change');
        }

        if (!clientRef) {
            fill([]);
            $job.prop('disabled', true);
            return;
        }

        window.TSSGAjax.post('tssg_af_party_jobs', { client_ref: clientRef }, { silentFail: true })
            .done(function (d) { fill(d.options || []); })
            .fail(function () { fill([]); });
    }

    window.TSSGBooksParty = { loadJobs: loadJobs };
})(jQuery);
