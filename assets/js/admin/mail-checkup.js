// assets/js/admin/mail-checkup.js
// Copyright (c) 2026 The Solo Software Group

/**
 * The checkup (MAIL.md, Part 8), wherever x-tssg.mail-checkup draws
 * it whole: Mail setup's Checkup step and Settings > Mail, where the
 * list is folded under its summary in the Checkup section's header.
 *
 * Check again runs every row afresh (tssg_mail_checkup_run). A list
 * drawn with no last run to show carries data-mail-checkup-run and
 * runs once it is in view, or once its folded section is, so the
 * summary fills in: on ready where the page opens on it, when Mail
 * setup's Checkup step is opened (tssg:wizard-step, from wizard.js),
 * or when the settings tab that holds it is chosen (tabs.js shows
 * the panel before a click reaches the document). A run asks DNS a
 * good many questions, so a list runs by itself once a page and no
 * more.
 *
 * A change of mailbox sets every list's run aside: the page that made
 * it says so (tssg:mail-changed, from mailboxes.js on Settings > Mail
 * and mail-setup.js on a connect), and each list is marked to run
 * again and runs at once where it is in view (MAIL.md, decision 66).
 *
 * The answer is the rows, the summary and when the run was read, each
 * drawn by the server from the partial the page drew it with and put
 * back whole. What is this? under a row opens what the row checks,
 * and reads Hide while it is open. A page reached by the link where
 * mail is written (#tssg-mail-checkup) opens the folded section.
 *
 * The paid edition's presses under a row (mail-checkup-fixes.js)
 * answer in a run's shape and are drawn the same way, so the two
 * that do it are this script's API:
 *
 *   TSSGMailCheckup.run($root)         read every row of a list again
 *   TSSGMailCheckup.draw($root, data)  put a run's answer on the page
 *
 * Requires: jQuery, TSSGAjax.
 */

(function (window, $) {
    'use strict';

    var Ajax = window.TSSGAjax;

    /** The summary a list is folded under, empty where it stands alone. */
    function summaryOf($root) {
        return $root.closest('.section').find('[data-mail-checkup-summary]');
    }

    /** Put a run's answer on the page: the rows, when they were read, and the summary over a folded list. */
    function draw($root, data) {
        $root.find('[data-mail-checkup-body]').html(data.html);
        $root.find('[data-mail-checkup-at]').text(data.checked).prop('hidden', false);
        summaryOf($root).html(data.summary);
    }

    function run($root) {
        var $button  = $root.find('[data-mail-checkup-again]');
        var $error   = $root.find('[data-mail-checkup-error]');
        var $summary = summaryOf($root);
        var $passed  = $summary.find('[data-mail-checkup-passed]');
        var before   = $passed.text();

        $root.removeAttr('data-mail-checkup-run');
        $error.text('').prop('hidden', true);
        $passed.text('Checking...');

        return Ajax.withBusy($button, 'Checking...', function () {
            return Ajax.post('tssg_mail_checkup_run', {}, { silentFail: true })
                .done(function (data) { draw($root, data); })
                .fail(function (res) {
                    $passed.text(before);
                    $error.text(Ajax.message(res, 'Works could not run the checkup. Try again.')).prop('hidden', false);
                });
        });
    }

    /** Run each list that waits for its first run and is in view, folded or not. */
    function runWaiting() {
        $('[data-mail-checkup][data-mail-checkup-run]').each(function () {
            var $root   = $(this);
            var $folded = $root.closest('.section.is-collapsed');

            if (($folded.length ? $folded : $root).is(':visible')) run($root);
        });
    }

    /** The link where mail is written lands on the Checkup section: open it. */
    function openLinked() {
        var $section = $('#tssg-mail-checkup');

        if (window.location.hash === '#tssg-mail-checkup' && $section.hasClass('is-collapsed') && window.TSSGSection) {
            window.TSSGSection.open($section);
        }
    }

    $(document).on('click', '[data-mail-checkup-again]', function () {
        run($(this).closest('[data-mail-checkup]'));
    });

    $(document).on('click', '[data-mail-checkup-what]', function () {
        var $button = $(this);
        var open    = $button.attr('aria-expanded') !== 'true';

        $('#' + $button.attr('aria-controls')).prop('hidden', !open);
        $button.attr('aria-expanded', open ? 'true' : 'false').text(open ? 'Hide' : 'What is this?');
    });

    $(document).on('tssg:wizard-step', function (event, key) {
        if (key === 'checkup') runWaiting();
    });

    // The last run was read against the mailbox before this one.
    $(document).on('tssg:mail-changed', function () {
        $('[data-mail-checkup]').attr('data-mail-checkup-run', '');
        runWaiting();
    });

    $(document).on('click', '.tssg-tab-button', runWaiting);

    $(runWaiting);

    // After section-collapse.js has dressed the sections on ready.
    $(function () { window.setTimeout(openLinked, 0); });

    window.TSSGMailCheckup = { run: run, draw: draw };

}(window, jQuery));
