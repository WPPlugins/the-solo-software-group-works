<?php
// src/Controllers/Admin/Sidebar/ClientSidebarController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Sidebar;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Components\MailCompose;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Controllers\Admin\ProOverviewController;
use TSSG\Works\Data\Currencies;
use TSSG\Works\Handlers\SendHandler;
use TSSG\Works\Service\MmsService;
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
 * The Actions lead with Send Email and Send Text (core's MAIL.md,
 * decision 209): Send Email opens on Write a new email, for a person
 * who has a mailbox to send as, and lists the email notifiers; Send
 * Text lists the text notifiers, and stands only where the license
 * covers texting. Each offers custom notifiers only. System templates
 * are trigger-driven (welcome, meetings) or token flows
 * (verification, opt-ins) that mint their links through their own
 * services -- the generic ad-hoc send cannot mint tokens, so those
 * live on the field pills instead.
 *
 * Custom notifiers are further filtered by a render check so
 * each menu only offers templates whose tags resolve for this
 * client. What the client's address, phone and consent allow is
 * the page's to say (client.js), since a save on the page changes
 * it.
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

        $notifiers = $this->notifiersByChannel('system');

        return [
            'emailNotifiers'         => $notifiers['email'],
            'textNotifiers'          => $notifiers['text'],
            'notifierTiers'          => $this->notifierTiers($notifiers['text']),
            'sendMenus'              => $this->sendMenus(),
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
     * What the two send menus may hold for the person viewing.
     *
     * write    the record Write a new email names, where the person
     *          has a mailbox to send as and the client is kept
     * notifiers whether the person may send a notifier at all
     * texting  whether Send Text stands: the license covers texting
     * connected whether Twilio is connected, which a closed Send Text
     *          says where it is not (the free build carries no
     *          MmsService, and no Send Text)
     * twilio   the Settings section that connects Twilio, for a Works
     *          Admin; '' for anyone else, who is sent to one instead
     *
     * @return array{write: ?array{model: string, id: int}, notifiers: bool, texting: bool, connected: bool, twilio: string}
     */
    private function sendMenus(): array
    {
        $kept = (int) ($this->model->id ?? 0) > 0 && !$this->model->isDraft();

        return [
            'write'     => $kept && MailCompose::offered()
                ? ['model' => get_class($this->model), 'id' => (int) $this->model->id]
                : null,
            'notifiers' => current_user_can(Access::capabilityForHandler(SendHandler::class)),
            'texting'   => Access::available(Access::FEATURE_SMS),
            'connected' => class_exists(MmsService::class) && MmsService::isConfigured(),
            'twilio'    => current_user_can(Access::CAP_ADMIN) ? Settings::sectionUrl('integrations', 'tssg-twilio-section') : '',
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
