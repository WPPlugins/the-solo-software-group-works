// assets/js/admin/proposal-refresh.js
// Copyright (c) 2026 The Solo Software Group

/**
 * Keeps the proposal edit page's state-sensitive regions current
 * without a reload.
 *
 * A draft cannot be sent until a client is attached, so the Send
 * button and the preview modal's send button are gated server
 * side and would otherwise stay missing until the page reloaded.
 * Attaching a client autosaves client_id, and this refreshes the
 * regions that gating feeds: the send buttons, the info panel,
 * and the linked invoices.
 *
 * doc-send.js runs the same refresh after a send, so the status
 * badge, sent date, and Send-to-Resend swap all come back from
 * the server rather than being patched by hand.
 *
 * An edit that moves a sent proposal to revised refreshes the
 * same regions: the client's link stops accepting until the
 * proposal is sent again, so the badge and the Send button have
 * to say so straight away. A field save reports it as
 * status_changed; a line item save, delete, reorder, or role
 * change reports it as parent_revised.
 *
 * Requires: jQuery, TSSGViewRefresh
 */

jQuery(function ($) {
    'use strict';

    var $panel = $('#tssg-proposal-actions-panel');
    if (!$panel.length) return;

    var proposalId = $panel.data('proposal-id');
    if (!proposalId) return;

    function refresh() {
        TSSGViewRefresh.refresh(
            'tssg_proposal_view_refresh',
            { proposal_id: proposalId },
            { silentFail: true }
        );
    }

    // Field and line item saves both arrive here.
    $(document).on('tssg:field-saved', function (e, data) {
        if (!data) return;

        var res = data.responseData || {};

        if (data.field === 'client_id' || res.status_changed || res.parent_revised) {
            refresh();
        }
    });

    $('#tssg-line-items-section').on(
        'tssg:li-deleted tssg:li-reordered tssg:li-role-changed',
        function (e, data) {
            if (data && data.parent_revised) refresh();
        }
    );
});
