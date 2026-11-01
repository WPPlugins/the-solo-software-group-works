<?php
// src/Controllers/Admin/Client/ClientListController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Client;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractListController;
use TSSG\Works\Crm\Model\Campaign;
use TSSG\Works\Crm\Model\ResidentialClient;
use TSSG\Works\Crm\Model\Survey;
use TSSG\Works\Crm\Model\ClientActivityLog;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Crm\Service\SurveyChannels;
use TSSG\Works\Crm\Service\TestimonialChannels;
use TSSG\Works\Utils\Pagination\PaginatedResult;

/**
 * Clients list controller.
 *
 * Shows all clients (residential and commercial) in a unified
 * list. The Add New dropdown gives the user a choice between
 * Individual (ResidentialClient) and Business (CommercialClient).
 *
 * Selection modes:
 *
 *   ?select_for=campaign&campaign_id=N[&scheduled_for=...]
 *     Pick clients to attach as a campaign's audience. Selection
 *     starts empty on every visit; whatever gets picked replaces
 *     the saved audience. The bar's Use button is "Send" by
 *     default and "Schedule" when scheduled_for is present on the
 *     URL (set by the schedule modal). Audience channel choice
 *     does not apply -- the campaign already owns its channel
 *     selection.
 *
 *   ?select_for=testimonial_request
 *     Pick clients to send a testimonial request to. Bar shows
 *     channel radios pre-set from TestimonialChannels::currentMode.
 *
 *   ?select_for=survey_request&survey_id=N
 *     Pick clients to send a survey request to. Bar shows channel
 *     radios pre-set from SurveyChannels::currentMode.
 *
 * afterDataLoaded() returns a single $selectionConfig array shaped
 * for the BulkSendBar component. The view passes it through as
 * <x-tssg.bulk-send-bar :config="$selectionConfig" />.
 */
class ClientListController extends AbstractListController
{
    protected function modelClass(): string
    {
        return ResidentialClient::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.client.client-list';
    }

    protected function pageTitle(): string
    {
        return 'Clients';
    }

    protected function menuTitle(): string
    {
        return 'All Clients';
    }

    protected function menuSlug(): string
    {
        return 'tssg-clients-list';
    }

    protected function getSupportedFilters(): array
    {
        return [
            'search'           => 'search',
            'status'           => 'status',
            'type'             => 'type',
            'currency'         => 'currency',
            'sms_consent_tier' => 'sms_consent_tier',
            'marketing_optin'  => 'marketing_optin',
            'has_email'        => 'has_email',
            'has_phone'        => 'has_phone',
            'created_at_range' => 'created_at_range',
        ];
    }

    protected function getListActions(): array
    {
        return [
            [
                'id'    => 'tssg-import-open',
                'label' => 'Import',
                'icon'  => 'dashicons-upload',
                'cap'   => Access::CAP_ADMIN,
            ],
            [
                'id'    => 'tssg-export-open',
                'label' => 'Export',
                'icon'  => 'dashicons-download',
                'cap'   => Access::CAP_ADMIN,
            ],
        ];
    }

    /**
     * Type and status print their labels as badges and the dates
     * format, as the other module lists do (LISTS.md); sorting stays
     * on the stored columns.
     */
    protected function getColumns(): array
    {
        return [
            ['key' => 'title',      'label' => 'Name'],
            ['key' => 'type',       'label' => 'Type',    'callback' => 'typeLabel',   'render' => 'badge'],
            ['key' => 'email',      'label' => 'Email'],
            ['key' => 'phone',      'label' => 'Phone',   'format'   => 'phone'],
            ['key' => 'status',     'label' => 'Status',  'callback' => 'statusLabel', 'render' => 'badge'],
            ['key' => 'created_at', 'label' => 'Created', 'format'   => 'date'],
            ['key' => 'updated_at', 'label' => 'Updated', 'format'   => 'date'],
        ];
    }

    protected function getEditSlugPrefix(): string
    {
        return 'tssg-client';
    }

    protected function getAddNewOptions(): array
    {
        return [
            [
                'label' => 'Individual',
                'slug'  => 'tssg-client-residential',
            ],
            [
                'label' => 'Business',
                'slug'  => 'tssg-client-commercial',
            ],
        ];
    }

    protected function activityPill(): ?array
    {
        return [
            'label' => 'Client Activity',
            'slug'  => 'tssg-client-activity',
        ];
    }

    /**
     * Selection mode extras. Builds the BulkSendBar config
     * for the active ?select_for= context, or returns no
     * extras for the default list view.
     */
    protected function afterDataLoaded(
        PaginatedResult $result,
        array $viewData
    ): array {
        $base = ['canImportExport' => Access::can(Access::CAP_ADMIN)];

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query parameter on a capability-gated admin page
        $selectFor = sanitize_key($_GET['select_for'] ?? '');

        // Selection modes serve campaign, testimonial, and
        // survey pickers; below the features role tier, or on a
        // build or license without bulk send, the list renders
        // as a plain client list, since the picker's entry point
        // is absent or locked upstream anyway.
        if ($selectFor !== ''
            && (!Access::can(Access::CAP_FEATURES)
                || !Access::available(Access::FEATURE_BULK_SEND))
        ) {
            return $base;
        }

        $config = match ($selectFor) {
            'campaign'             => $this->buildCampaignSelection(),
            'testimonial_request'  => $this->buildTestimonialRequestSelection(),
            'survey_request'       => $this->buildSurveyRequestSelection(),
            default                => null,
        };

        return $config !== null
            ? array_merge($base, ['selectionConfig' => $config])
            : $base;
    }

    /**
     * Campaign audience picker config.
     *
     * The bar owns the send time now, so there is no
     * scheduled_for on the URL and no separate schedule entry
     * point: one picker, with the date field inside it.
     */
    private function buildCampaignSelection(): ?array
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query parameter on a capability-gated admin page
        $campaignId = absint($_GET['campaign_id'] ?? 0);
        if ($campaignId <= 0) {
            return null;
        }

        $campaign = Campaign::find($campaignId);
        if (!$campaign) {
            return null;
        }

        return [
            'context'         => 'campaign',
            'subject'         => $campaign->displayTitle(),
            'cancelUrl'       => admin_url(
                'admin.php?page=tssg-campaign-edit'
                . '&id=' . (int) $campaign->id
            ),
            'useLabel'        => 'Send',
            'useAction'       => 'tssg_bulk_send',
            'allowedChannels' => self::campaignChannels($campaign),
            'defaultChannel'  => (string) ($campaign->channel ?? 'email'),
            'twilioEnabled'   => NotificationService::twilioEnabled(),
            'extraData'       => [
                'campaign_id' => (int) $campaign->id,
            ],
        ];
    }

    /**
     * What the picker may offer for a campaign.
     *
     * A campaign's own channel decides which bodies it had to be
     * written with, so it is the ceiling on what can be sent: an
     * email-only campaign has no text body, and offering SMS
     * would produce a batch with nothing in it. A both-channel
     * campaign has both bodies and can therefore be narrowed to
     * either one for a single send without editing the campaign.
     *
     * @return string[]
     */
    private static function campaignChannels(Campaign $campaign): array
    {
        return match ((string) ($campaign->channel ?? '')) {
            Campaign::CHANNEL_MMS  => ['mms'],
            Campaign::CHANNEL_BOTH => ['email', 'mms', 'both'],
            default                => ['email'],
        };
    }

    /**
     * Testimonial request picker config.
     */
    private function buildTestimonialRequestSelection(): array
    {
        // Unreachable without the module (the bulk-send gate above
        // returns first), kept explicit for the free-build gate.
        if (!class_exists(TestimonialChannels::class)) {
            return [];
        }

        $mode          = TestimonialChannels::currentMode();
        $twilioEnabled = NotificationService::twilioEnabled();

        $defaultChannel = $mode === TestimonialChannels::MODE_NONE
            ? 'email'
            : $mode;

        return [
            'context'        => 'testimonial_request',
            'subject'        => 'Testimonial Requests',
            'cancelUrl'      => admin_url('admin.php?page=tssg-testimonials-list'),
            'useLabel'        => 'Send Requests',
            'useAction'       => 'tssg_bulk_send',
            'allowedChannels' => ['email', 'mms', 'both'],
            'defaultChannel'  => $defaultChannel,
            'twilioEnabled'   => $twilioEnabled,
            'extraData'       => [],
        ];
    }

    /**
     * Survey request picker config. Per-record context:
     * the survey ID is carried as a query param so multiple
     * surveys can coexist (unlike testimonials, which use a
     * single implicit target).
     */
    private function buildSurveyRequestSelection(): ?array
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only query parameter on a capability-gated admin page
        $surveyId = absint($_GET['survey_id'] ?? 0);
        if ($surveyId <= 0) {
            return null;
        }

        $survey = Survey::find($surveyId);
        if (!$survey || !class_exists(SurveyChannels::class)) {
            return null;
        }

        $mode          = SurveyChannels::currentMode();
        $twilioEnabled = NotificationService::twilioEnabled();

        $defaultChannel = $mode === SurveyChannels::MODE_NONE
            ? 'email'
            : $mode;

        return [
            'context'        => 'survey_request',
            'subject'        => $survey->displayTitle(),
            'cancelUrl'      => $survey->adminEditUrl(),
            'useLabel'        => 'Send Requests',
            'useAction'       => 'tssg_bulk_send',
            'allowedChannels' => ['email', 'mms', 'both'],
            'defaultChannel'  => $defaultChannel,
            'twilioEnabled'   => $twilioEnabled,
            'extraData'       => [
                'survey_id' => (int) $survey->id,
            ],
        ];
    }

    protected function activityLogClass(): ?string
    {
        return ClientActivityLog::class;
    }
}
