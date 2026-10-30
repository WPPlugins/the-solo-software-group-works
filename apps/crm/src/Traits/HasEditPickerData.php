<?php
// src/Traits/HasEditPickerData.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Traits;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Controllers\Admin\ProOverviewController;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\Quote;
use TSSG\Works\Crm\Model\Estimate;
use TSSG\Works\Crm\Model\CustomProposal;
use TSSG\Works\Crm\Repository\QuoteRepository;
use TSSG\Works\Crm\Repository\EstimateRepository;
use TSSG\Works\Crm\Repository\CustomProposalRepository;
use TSSG\Works\Crm\Repository\ServicePlanRepository;
use TSSG\Works\Settings\UserSettings;

/**
 * Shared picker data builders for edit controllers.
 *
 * Provides client options, contact options, CRM user options,
 * and proposal options used identically by proposals, jobs,
 * and invoices. Controllers call these methods inside
 * afterModelLoaded() and pass results to their blades.
 *
 * The addNew builders pair with x-tssg.select's addNewOptions: they
 * return create links for the picker's head, each carrying the
 * return trip that brings the operator back here with the new record
 * linked. Clients and proposals both split into concrete types with
 * their own edit pages, so each type gets its own row rather than
 * the picker guessing one.
 */
trait HasEditPickerData
{
    /**
     * Build client picker options (residential + commercial).
     *
     * @return array<int, string> id => "Label (Type)"
     */
    protected function buildClientOptions(): array
    {
        return AbstractClient::pickerOptions();
    }

    /**
     * Create links for the client picker: one per client type, each
     * returning here with client_id set on this record.
     *
     * @param  string $returnUrl This page's own edit URL
     * @return array<int, array{label: string, url: string}>
     */
    protected function clientAddNewOptions(string $returnUrl): array
    {
        return $this->addNewLinks($returnUrl, 'client_id', [
            'New Individual' => 'tssg-client-residential',
            'New Business'   => 'tssg-client-commercial',
        ]);
    }

    /**
     * Create links for the proposal picker. The client carries over
     * when one is already chosen, so the new proposal opens attached
     * rather than asking again.
     *
     * @return array<int, array{label: string, url: string}>
     */
    protected function proposalAddNewOptions(
        string $returnUrl,
        ?int   $clientId = null
    ): array {
        $extra = $clientId ? ['client_id' => (int) $clientId] : [];

        return $this->addNewLinks($returnUrl, 'proposal_id', [
            'New Quote'            => 'tssg-proposal-quote',
            'New Estimate'         => 'tssg-proposal-estimate',
            'New Custom Proposal'  => 'tssg-proposal-custom',
            'New Service Plan'     => 'tssg-proposal-service-plan',
        ], $extra);
    }

    /**
     * Assemble create links from a label => page-slug map.
     *
     * Each url opens the target module with no id, so its own
     * controller creates the draft (the signed new-record URL, since
     * that click writes), plus the return trip LinksNewRecord reads
     * on the way back.
     *
     * return_to is encoded here rather than left to add_query_arg,
     * which does not encode the values passed to it. Raw, the return
     * URL's own &id= would land as a top-level param and the target
     * page would load someone else's record instead of creating one.
     *
     * @param  array<string, string>    $slugs Label => admin page slug
     * @param  array<string, int|string> $extra Params prefilled on the new record
     * @return array<int, array{label: string, url: string}>
     */
    private function addNewLinks(
        string $returnUrl,
        string $linkField,
        array  $slugs,
        array  $extra = []
    ): array {
        if ($returnUrl === '') {
            return [];
        }

        $links = [];

        foreach ($slugs as $label => $slug) {
            // A record type this build does not carry has no page
            // to open; the wordpress.org build drops it here.
            if (ProOverviewController::handles($slug)) {
                continue;
            }

            $links[] = [
                'label' => $label,
                'url'   => AbstractEditController::newRecordUrl(
                    $slug,
                    array_merge([
                        'return_to'  => rawurlencode($returnUrl),
                        'link_field' => $linkField,
                    ], $extra)
                ),
            ];
        }

        return $links;
    }

    /**
     * Build contact picker options for a commercial client.
     *
     * @return array<int, string> id => name
     */
    protected function buildContactOptions(?int $clientId): array
    {
        if (!$clientId) {
            return [];
        }

        $client = AbstractClient::resolveById($clientId);

        if (!$client || $client->type !== 'commercial' || !method_exists($client, 'contacts')) {
            return [];
        }

        $options = [];
        foreach ($client->contacts() as $contact) {
            $options[$contact->id] = trim(
                ($contact->first_name ?? '') . ' ' . ($contact->last_name ?? '')
            ) ?: 'Unnamed Contact';
        }

        return $options;
    }

    /**
     * Seed contact_id with the client's primary contact when a
     * commercial client was prefilled and no contact is set yet.
     * Mirrors the contact-picker JS behavior on client change so
     * fresh drafts deep-linked from a client land pre-addressed.
     */
    protected function applyPrimaryContactPrefill(AbstractModel $model): void
    {
        if (!empty($model->contact_id) || empty($model->client_id)) {
            return;
        }

        $client = AbstractClient::resolveById((int) $model->client_id);

        if (!$client
            || $client->type !== 'commercial'
            || !method_exists($client, 'primaryContact')
        ) {
            return;
        }

        $primary = $client->primaryContact();

        if ($primary) {
            $model->contact_id = $primary->id;
        }
    }

    /**
     * Build user options for "prepared by" / "assigned to" pickers.
     *
     * CRM staff only: a WordPress account that holds no CRM access
     * cannot be assigned work and must not appear as a choice. Names
     * come from the CRM profile so a picker, a notification, and an
     * activity entry all call the same person the same thing.
     *
     * @param int $alwaysInclude User id kept regardless of access,
     *                           so a record's existing assignee stays
     *                           selectable while their access is set up
     * @return array<int, string> user ID => display name
     */
    protected function buildUserOptions(int $alwaysInclude = 0): array
    {
        return UserSettings::crmUserOptions($alwaysInclude);
    }

    /**
     * Build proposal picker options filtered by client.
     *
     * When a client is selected, returns only that client's
     * proposals. Otherwise returns all non-deleted proposals.
     *
     * @return array<int, string> id => label
     */
    protected function buildProposalOptions(?int $clientId): array
    {
        $repos = [
            new QuoteRepository(),
            new EstimateRepository(),
            new CustomProposalRepository(),
            new ServicePlanRepository(),
        ];

        $options = [];

        foreach ($repos as $repo) {
            $proposals = $clientId
                ? $repo->findByClient($clientId)
                : $repo->all();

            foreach ($proposals as $p) {
                $label = $p->reference_number ?: ($p->typeLabel() . ' #' . $p->id);
                if ($p->title) {
                    $label .= ' - ' . $p->title;
                }
                $options[$p->id] = $label;
            }
        }

        asort($options);

        return $options;
    }

    /**
     * Message for a proposal picker with nothing to offer.
     *
     * An empty dropdown has two very different causes and the fix
     * differs for each, so the picker says which one it is rather
     * than opening blank. Returns null when there are options, so
     * the generic no-match line still covers a failed search.
     *
     * @param array<int, string> $options Result of buildProposalOptions()
     */
    protected function proposalPickerEmptyText(
        ?int  $clientId,
        array $options
    ): ?string {
        if (!empty($options)) {
            return null;
        }

        return $clientId
            ? 'This client has no proposals to link'
            : 'Select a client first to see their proposals';
    }

    /**
     * Resolve a proposal by ID across all concrete types.
     */
    protected function resolveProposal(?int $proposalId): ?AbstractProposal
    {
        return AbstractProposal::resolveById($proposalId);
    }

    /**
     * Check if a client is commercial.
     */
    protected function isClientCommercial(?int $clientId): bool
    {
        if (!$clientId) {
            return false;
        }

        $client = AbstractClient::resolveById($clientId);
        return $client && $client->type === 'commercial';
    }
}
