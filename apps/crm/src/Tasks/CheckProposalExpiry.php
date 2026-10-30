<?php
// src/Tasks/CheckProposalExpiry.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Crm\Model\ProposalActivityLog;
use TSSG\Works\Crm\Repository\CustomProposalRepository;
use TSSG\Works\Crm\Repository\EstimateRepository;
use TSSG\Works\Crm\Repository\QuoteRepository;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Crm\Service\PromoCodeService;
use TSSG\Works\Crm\Service\ProposalService;
use TSSG\Works\Tasks\AbstractTask;

/**
 * Daily expiry of proposals past their expiry_date.
 */
class CheckProposalExpiry extends AbstractTask
{
    protected static function hook(): string
    {
        return 'tssg_check_proposal_expiry';
    }

    protected static function handle(): void
    {
        $repos = [
            new QuoteRepository(),
            new EstimateRepository(),
            new CustomProposalRepository(),
        ];

        $total = 0;

        foreach ($repos as $repo) {
            foreach ($repo->findExpired() as $proposal) {
                $proposal->status = AbstractProposal::STATUS_EXPIRED;
                $proposal->expired_at = current_time('mysql');

                if (!$proposal->save()) {
                    continue;
                }

                // Promo codes are a paid module; the free build ships
                // this task without PromoCodeService.
                if (class_exists(PromoCodeService::class)) {
                    PromoCodeService::returnUsage($proposal);
                }
                ActivityLog::record($proposal, ProposalActivityLog::ACTION_EXPIRED, $proposal->reference_number . ' expired');

                $client = AbstractClient::resolveById((int) ($proposal->client_id ?? 0));

                // proposal-expired is an admin notification. The
                // preparer owns the proposal and the site owner is the
                // fallback, resolved the same way as every other
                // proposal notice.
                $admin = ProposalService::resolveAdminRecipient($proposal);
                if ($admin) {
                    NotificationService::dispatch(
                        slug: 'proposal-expired',
                        recipient: $admin,
                        objects: ['proposal' => $proposal, 'client' => $client]
                    );
                }

                $total++;
            }
        }

        if ($total > 0) {
            static::log("Expired {$total} proposals");
        }
    }
}
