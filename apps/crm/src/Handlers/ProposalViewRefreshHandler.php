<?php
// src/Handlers/ProposalViewRefreshHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Controllers\Admin\Proposal\QuoteEditController;
use TSSG\Works\Crm\Controllers\Admin\Proposal\ServicePlanEditController;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\ServicePlan;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Rebuilds the proposal edit page regions that change while the
 * admin stays on the page: attaching a client makes a draft
 * sendable, and sending moves the status, stamps the sent date,
 * and turns Send into Resend.
 *
 * Returns a { regions: { selector: html } } map consumed by
 * TSSGViewRefresh. Region data comes from
 * AbstractProposalEditController::regionData() so the in-place
 * refresh and the full-page render share one builder.
 *
 * Only the state-sensitive send buttons refresh, not the panels
 * around them, so Preview, Save as Preset, and Schedule Meeting
 * keep their bindings and their embedded modals. The activity
 * timeline has its own refresh through TSSGActivity.
 *
 * The controller is used only as a data builder, so any of the
 * three subclasses serves; the model itself carries the type.
 */
final class ProposalViewRefreshHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_proposal_view_refresh';
    }

    protected static function actions(): array
    {
        return ['tssg_proposal_view_refresh' => 'handle'];
    }

    public static function handle(): array
    {
        $proposal = AbstractProposal::resolveById(self::requireInt('proposal_id'));
        if (!$proposal) {
            throw new AjaxException('Proposal not found.', 404);
        }

        // Plans add the provisioning banner region, so their own
        // controller builds the data; any subclass serves the rest.
        $controller = $proposal instanceof ServicePlan && class_exists(ServicePlanEditController::class)
            ? new ServicePlanEditController()
            : new QuoteEditController();

        $data = $controller->regionData($proposal);

        return ['regions' => self::buildRegions($proposal, $data)];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    private static function buildRegions(
        AbstractProposal $proposal,
        array $data
    ): array {
        $regions = [];

        if ($proposal instanceof ServicePlan && isset($data['provisionState'])) {
            $regions['#tssg-region-provision'] = tssg_works_render_view(
                'admin.modules.proposal.sections.sidebar.proposal-provision-banner',
                [
                    'model'          => $proposal,
                    'provisionState' => $data['provisionState'],
                ]
            );
        }

        if ($proposal instanceof ServicePlan && isset($data['servicePanel'])) {
            $regions['#tssg-region-service'] = tssg_works_render_view(
                'admin.modules.proposal.sections.sidebar.proposal-service-panel',
                ['servicePanel' => $data['servicePanel']]
            );
        }

        return $regions + [
            '#tssg-region-info' => tssg_works_render_view(
                'admin.modules.proposal.sections.sidebar.proposal-info',
                ['model' => $proposal]
            ),

            '#tssg-region-send-action' => tssg_works_render_view(
                'admin.modules.proposal.sections.sidebar.proposal-send-action',
                [
                    'model'         => $proposal,
                    'sendRecipient' => $data['sendRecipient'],
                ]
            ),

            '#tssg-region-preview-send' => tssg_works_render_view(
                'admin.modules.proposal.sections.proposal-preview-send',
                ['model' => $proposal]
            ),

            '#tssg-region-invoices' => tssg_works_render_view(
                'admin.modules.proposal.sections.sidebar.proposal-invoices',
                ['linkedInvoices' => $data['linkedInvoices']]
            ),
        ];
    }
}
