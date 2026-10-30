<?php
// src/Controllers/Admin/Proposal/AbstractProposalEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Admin\Proposal;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Crm\Controllers\Admin\Sidebar\ProposalSidebarController;
use TSSG\Works\Crm\Traits\HasEditPickerData;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Service\ProposalService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;

/**
 * Shared base for the proposal type edit controllers.
 */
abstract class AbstractProposalEditController extends AbstractEditController
{
    use HasEditPickerData;

    protected function listMenuSlug(): ?string
    {
        return 'tssg-proposals-list';
    }

    protected function prefillParams(): array
    {
        return ['client_id'];
    }

    protected function linkableFields(): array
    {
        return ['client_id'];
    }

    protected function afterPrefill(AbstractModel $model): void
    {
        $this->applyPrimaryContactPrefill($model);

        // New proposals open with today's date in both range
        // fields so the work period is sensible out of the box.
        $today = current_time('Y-m-d');
        if (empty($model->start_date)) {
            $model->start_date = $today;
        }
        if (empty($model->end_date)) {
            $model->end_date = $today;
        }

        // Seed the terms box with the default once, at creation. From
        // here terms_override stands on its own: editing or clearing it
        // sticks, and a cleared box means no terms rather than the
        // default reappearing.
        if (empty(trim($model->terms_override ?? ''))) {
            $model->terms_override = $model->seededDefault('terms_override');
        }

        // Seed expiry, reminder, and follow-up from the Settings >
        // Documents defaults. Expiry days resolve to an actual date so
        // the expiry dropdown reflects it. The defaults here match the
        // ones surfaced in settings; an explicit "No default" stores 0
        // and skips seeding the expiry. The values come from
        // seededDefault(), which preset apply and undo read too, so
        // "still the default" means the same thing everywhere.
        $expiryDays = Settings::int(SettingKeys::DEFAULT_EXPIRY_DAYS, 30);
        if (empty($model->expiry_date) && $expiryDays > 0) {
            $model->expiry_date = gmdate(
                'Y-m-d',
                strtotime('+' . $expiryDays . ' days', strtotime($today))
            );
        }

        if (empty($model->expiry_reminder_days)) {
            $model->expiry_reminder_days = $model->seededDefault('expiry_reminder_days');
        }

        if (empty($model->followup_days)) {
            $model->followup_days = $model->seededDefault('followup_days');
        }

        // Tax rate default: the default rate when tax is on and one
        // is set, matching the invoice draft seeding.
        if ((float) ($model->tax_rate ?? 0) == 0.0) {
            $model->tax_rate = $model->seededDefault('tax_rate');
        }

        $this->seedDepositDefaults($model);
    }

    /**
     * Seed the Settings > Billing deposit defaults onto new
     * proposals of the types that carry a deposit section. The
     * model declares whether it takes a deposit at all, so a type
     * without one (estimate, service plan) is never seeded even
     * when it inherits from a type that has one. Preset apply can
     * overwrite the seeded trio (PresetService::applyDepositFields).
     */
    private function seedDepositDefaults(AbstractModel $model): void
    {
        if (!$model instanceof AbstractProposal || empty($model->depositModes())) {
            return;
        }

        $type = Settings::string(SettingKeys::DEPOSIT_DEFAULT_TYPE, 'none');
        if ($type === 'none' || !empty($model->deposit_amount)) {
            return;
        }

        $amount = Settings::float(SettingKeys::DEPOSIT_DEFAULT_AMOUNT);
        if ($amount <= 0) {
            return;
        }

        $model->deposit_amount     = $amount;
        $model->deposit_is_percent = $type === 'percent' ? 1 : 0;
        $model->deposit_due        = Settings::string(SettingKeys::DEPOSIT_DEFAULT_DUE, 'immediately');
    }

    protected function afterModelLoaded(AbstractModel $model): array
    {
        if ($model->id) {
            ProposalService::cleanEmptyLineItems($model->id);
        }

        $lineItems = $model->id ? $model->lineItems() : [];

        $clientOptions  = $this->buildClientOptions();
        $contactOptions = $this->buildContactOptions($model->client_id);
        $selfUrl        = $this->selfEditUrl($model);

        // Addendum chain
        $addendums = [];
        $parent    = null;
        if ($model->isAddendum()) {
            $parent    = $model->parent();
            $addendums = $parent ? $parent->addendums() : [];
        } elseif ($model->id) {
            $addendums = $model->addendums();
        }

        $convertedFrom = AbstractProposal::resolveById(
            $model->converted_from_id ? (int) $model->converted_from_id : null
        );

        $sidebar = new ProposalSidebarController($model);
        $regions = $this->regionData($model);

        $defaultTerms = $model->defaultTerms();

        $isCommercial = $this->isClientCommercial($model->client_id);
        $clientLocked = in_array(
            $model->status,
            ['sent', 'viewed', 'accepted', 'rejected'],
            true
        );

        // In-person signing prefill and gating for the preview modal.
        $client             = AbstractClient::resolveById($model->client_id);
        $signerIsCommercial = $client && ($client->type ?? '') === 'commercial';
        // Eligibility independent of the client, so the Get Signature
        // button can be toggled the moment a client is attached without
        // a reload.
        $signEligible = $model->requiresSignature()
            && !in_array($model->status, ['accepted', 'rejected'], true)
            && !$model->isExpired();

        return array_merge([
            'lineItems'      => $lineItems,
            // Sidebar actions that create a paid record type. When
            // the build carries the module but the license does not
            // cover it they lock rather than converting into a page
            // the reader cannot open; on a build without the module
            // they are not drawn at all.
            'servicePlansAvailable' => Access::available(Access::FEATURE_SERVICE_PLANS),
            'servicePlansLocked'    => Access::carries(Access::FEATURE_SERVICE_PLANS)
                && !Access::allows(Access::FEATURE_SERVICE_PLANS),
            'servicesAvailable'     => Access::available(Access::FEATURE_SERVICES),
            'servicesLocked'        => Access::carries(Access::FEATURE_SERVICES)
                && !Access::allows(Access::FEATURE_SERVICES),
            'clientOptions'  => $clientOptions,
            'clientAddNew'   => $this->clientAddNewOptions($selfUrl),
            'contactOptions' => $contactOptions,
            'addendums'      => $addendums,
            'parentProposal' => $parent,
            'convertedFrom'  => $convertedFrom,
            'convertedFromNoun' => $convertedFrom
                ? strtolower($convertedFrom->typeLabel())
                : '',
            'defaultTerms'   => $defaultTerms,
            'expiryPresetOptions' => AbstractProposal::expiryPresetOptions(),
            'reminderOptions'     => AbstractProposal::expiryReminderOptions(),
            'followupOptions'     => AbstractProposal::followupOptions(),
            'isCommercial'   => $isCommercial,
            'isLocked'       => $model->isLocked(),
            'clientLocked'   => $clientLocked,
            'dateRangeHint'  => $this->computeDateRange($model),
            'expiryPreset'        => $this->computeExpiryPreset($model),
            'expiryDateFormatted' => $model->expiry_date
                ? FormatUtils::date($model->expiry_date, 'F j, Y')
                : '',
            'depositInvoiceLabel' => $this->resolveDepositInvoiceLabel($model),
            'formattedVersion'    => FormatUtils::ordinal($model->version),
            'signerName'         => $signerIsCommercial ? '' : ProposalService::signerName($client),
            'signerPlaceholder'  => $signerIsCommercial ? 'Authorized Signatory' : 'Full name',
            'signerIsCommercial' => $signerIsCommercial,
            'typeLabelLower'  => strtolower($model->typeLabel()),
            'todayLong'       => current_time('F j, Y'),
            'signEligible'    => $signEligible,
            'acceptedInvoices' => $model->isLocked()
                ? $this->buildAcceptedInvoices($model, $regions['linkedInvoices'])
                : [],
        ], $sidebar->getData(), $regions);
    }

    /**
     * Linked invoices formatted for the accepted notice, so the
     * admin can reach the billing acceptance created without
     * hunting for it. Deposits are named as such because they sit
     * alongside the full invoice rather than replacing it. A
     * service plan's setup fee carries no proposal_id (it must
     * never be taken for the agreement invoice), so it is found
     * through the plan's setup_invoice_id instead.
     *
     * @param  object[] $linkedInvoices
     * @return array<int, array{label: string, kind: string, url: string}>
     */
    private function buildAcceptedInvoices(AbstractModel $model, array $linkedInvoices): array
    {
        $rows = [];

        foreach ($linkedInvoices as $invoice) {
            $rows[] = [
                'label' => (string) $invoice->reference_number,
                'kind'  => $invoice->isDeposit() ? 'Deposit' : 'Invoice',
                'url'   => admin_url(
                    'admin.php?page=tssg-invoice-edit&id=' . $invoice->id
                ),
            ];
        }

        $setup = !empty($model->setup_invoice_id)
            ? Invoice::find((int) $model->setup_invoice_id)
            : null;

        if ($setup && !$setup->isDeleted()) {
            $rows[] = [
                'label' => (string) $setup->reference_number,
                'kind'  => 'Setup fee',
                'url'   => admin_url(
                    'admin.php?page=tssg-invoice-edit&id=' . $setup->id
                ),
            ];
        }

        return $rows;
    }

    /**
     * Data for the regions the page refreshes in place. Side-effect
     * free, so ProposalViewRefreshHandler can call it on its own and
     * the full render and the refresh stay in step.
     *
     * @return array<string, mixed>
     */
    public function regionData(AbstractModel $model): array
    {
        return [
            'linkedInvoices' => $model->id
                ? Invoice::findByProposal($model->id)
                : [],
            'sendRecipient'  => (new ProposalSidebarController($model))
                ->resolveSendRecipient(),
        ];
    }

    /**
     * Reference number for the linked deposit invoice, or
     * empty when none is linked. Loads the invoice once.
     */
    private function resolveDepositInvoiceLabel(AbstractModel $model): string
    {
        if (empty($model->deposit_invoice_id)) {
            return '';
        }

        $invoice = Invoice::find((int) $model->deposit_invoice_id);
        return $invoice ? (string) $invoice->reference_number : '';
    }

    /**
     * Human-readable date range between start and end dates.
     */
    private function computeDateRange(AbstractModel $model): string
    {
        if (!$model->start_date || !$model->end_date) {
            return '';
        }

        $start = new \DateTime($model->start_date);
        $end   = new \DateTime($model->end_date);
        $diff  = $start->diff($end);

        $parts = [];
        if ($diff->y) $parts[] = $diff->y . ' year' . ($diff->y > 1 ? 's' : '');
        if ($diff->m) $parts[] = $diff->m . ' month' . ($diff->m > 1 ? 's' : '');
        if ($diff->d) $parts[] = $diff->d . ' day' . ($diff->d > 1 ? 's' : '');

        return !empty($parts) ? implode(', ', $parts) : 'Same day';
    }

    /**
     * Determine which expiry preset matches the current
     * expiry_date. Returns a preset key or 'custom'.
     */
    private function computeExpiryPreset(AbstractModel $model): string
    {
        if (!$model->expiry_date) {
            return '';
        }

        $now  = new \DateTime(current_time('Y-m-d'));
        $exp  = new \DateTime($model->expiry_date);
        $diff = (int) $now->diff($exp)->format('%r%a');

        if (in_array($diff, [7, 14, 30, 60, 90], true)) {
            return (string) $diff;
        }

        return 'custom';
    }
}
