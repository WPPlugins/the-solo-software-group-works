<?php
// src/Controllers/Admin/Sidebar/ProposalSidebarController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Sidebar;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Controllers\Admin\Traits\ResolvesMeetingState;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Service\ProposalService;
use TSSG\Works\Controllers\Admin\Sidebar\AbstractSidebarController;

/**
 * Sidebar data for proposal edit pages (quote, estimate, custom).
 *
 * The send recipient is not part of getData(): it belongs to a
 * region the page refreshes in place, so
 * AbstractProposalEditController::regionData() owns it and calls
 * the builder below. Both paths then resolve it the same way.
 */
class ProposalSidebarController extends AbstractSidebarController
{
    use ResolvesMeetingState;

    public function getData(): array
    {
        return [
            'notifiers'    => $this->loadNotifiers('proposal'),
            'activity'     => $this->loadActivity(),
            'meetingState' => $this->buildMeetingState(),
        ];
    }

    /**
     * Name and email for the send confirm. Public on its own so the
     * region refresh can rebuild just this pair after a client
     * change, without reloading notifiers, activity, and meetings.
     *
     * @return array{name: string, email: string}
     */
    public function resolveSendRecipient(): array
    {
        $client = AbstractClient::resolveById($this->model->client_id);

        return $this->sendRecipient(
            ProposalService::resolveRecipient($this->model, $client)
        );
    }
}
