<?php
// src/Controllers/Admin/Sidebar/ClientSidebarController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Sidebar;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Controllers\Admin\ProOverviewController;
use TSSG\Works\Data\Currencies;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Service\RelatedRecordsService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Crm\Controllers\Admin\Traits\ResolvesMeetingState;
use TSSG\Works\Crm\Model\CreditNote;
use TSSG\Works\Crm\Service\DocumentTax;
use TSSG\Works\Controllers\Admin\Sidebar\AbstractSidebarController;

/**
 * Sidebar data for client edit pages.
 *
 * The Send Notifier dropdown offers custom notifiers only.
 * System templates are trigger-driven (welcome, meetings) or
 * token flows (verification, opt-ins) that mint their links
 * through their own services -- the generic ad-hoc send cannot
 * mint tokens, so those live on the field pills instead.
 *
 * Custom notifiers are further filtered by a render check so
 * the dropdown only offers templates whose tags resolve for
 * this client.
 *
 * Also pre-resolves shared edit-page data (currency picker
 * options, Create Proposal links, billing panel visibility,
 * meeting action state, and the Related panel's first page of
 * proposals/jobs/invoices) so the section blades carry no use
 * blocks or fully-qualified references.
 *
 * Billing panel visibility is the union of the two billing
 * features plus the presence of credit notes: the panel shows
 * when multi-currency or tax is on, or the client has any credit
 * notes, and each sub-field is gated by its own flag. Tax is on
 * by default; multi-currency is off.
 */
class ClientSidebarController extends AbstractSidebarController
{
    use ResolvesMeetingState;

    public function getData(): array
    {
        $multiCurrencyEnabled = Settings::bool(SettingKeys::MULTI_CURRENCY_ENABLED, false);
        $taxEnabled           = DocumentTax::isEnabled();
        $creditNoteCount      = $this->model->id
            ? CreditNote::countForClient((int) $this->model->id)
            : 0;

        $notifiers = $this->loadNotifiers('system');

        return [
            'notifiers'              => $notifiers,
            'notifierTiers'          => $this->notifierTiers($notifiers),
            'activity'               => $this->loadActivity(),
            'multiCurrencyEnabled'   => $multiCurrencyEnabled,
            'taxEnabled'             => $taxEnabled,
            'taxRateOptions'         => array_column(DocumentTax::namedRates(), 'label', 'ref'),
            'billingPanelVisible'    => $multiCurrencyEnabled || $taxEnabled || $creditNoteCount > 0,
            'defaultCurrencyHeader'  => 'Use site default -- ('
                                        . Settings::defaultCurrency() . ') --',
            'currencyOptions'        => Currencies::all(),
            'creditNoteCount'        => $creditNoteCount,
            'creditNotesUrl'         => $this->model->id
                ? admin_url('admin.php?page=tssg-invoice-credit-notes&client_id=' . (int) $this->model->id)
                : '',
            'proposalTypeOptions'    => $this->buildProposalTypeOptions(),
            'meetingState'           => $this->buildMeetingState(),
            'relatedGroups'          => $this->model->id
                ? RelatedRecordsService::groupsForClient(
                    (int) $this->model->id,
                    (string) $this->model->title
                )
                : [],
        ];
    }

    /**
     * Keep only custom notifiers whose tags resolve for this
     * client. The resolve check mirrors the strict unresolved-tag
     * pre-check in NotificationService::sendAdHoc.
     */
    protected function applyNotifierFilters(array $notifiers): array
    {
        $custom = array_values(array_filter(
            $notifiers,
            fn(object $notifier) => !$notifier->isSystem()
        ));

        if (!$this->model->id) {
            return $custom;
        }

        return array_values(array_filter(
            $custom,
            fn(object $notifier) => NotificationService::resolvesForObjects(
                $notifier,
                ['client' => $this->model]
            )
        ));
    }

    /**
     * Links for the Create Proposal action dropdown. Each
     * proposal edit page applies the client_id prefill to
     * its fresh draft.
     *
     * @return array<int, array{label: string, url: string}>
     */
    private function buildProposalTypeOptions(): array
    {
        if (!$this->model->id) {
            return [];
        }

        // Slug => [label, license feature]. A type the license
        // does not cover stays listed, marked locked, the same way
        // the list page's Add New menu treats it: the link opens
        // the module's locked page and writes no draft. A type the
        // build does not carry is left out.
        $types = [
            'tssg-proposal-quote'        => ['Quote', ''],
            'tssg-proposal-estimate'     => ['Estimate', ''],
            'tssg-proposal-custom'       => ['Custom Proposal', Access::FEATURE_CUSTOM_PROPOSALS],
            'tssg-proposal-service-plan' => ['Service Plan', Access::FEATURE_SERVICE_PLANS],
        ];

        $options = [];

        foreach ($types as $slug => [$label, $feature]) {
            if (ProOverviewController::handles($slug)) {
                continue;
            }

            $options[] = [
                'label'  => $label,
                'url'    => AbstractEditController::newRecordUrl($slug, ['client_id' => (int) $this->model->id]),
                'locked' => $feature !== '' && Access::carries($feature) && !Access::allows($feature),
            ];
        }

        return $options;
    }
}
