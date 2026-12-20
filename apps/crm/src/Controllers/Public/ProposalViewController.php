<?php
// src/Controllers/Public/ProposalViewController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Public;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\Enqueue\AssetConfig;
use TSSG\Works\Bootstrap\Enqueue\PublicAssets;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Crm\Model\ProposalActivityLog;
use TSSG\Works\Crm\Model\ServicePlan;
use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Model\File;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Repository\ProposalLineItemRepository;
use TSSG\Works\Crm\Service\DocumentTax;
use TSSG\Works\Crm\Service\PromoCodeService;
use TSSG\Works\Crm\Service\ProposalService;
use TSSG\Works\Crm\Service\StripeService;
use TSSG\Works\Service\EmailService;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\ClientIp;
use TSSG\Works\Data\SmsConsentCopy;
use TSSG\Works\Service\ConsentEvidence;
use TSSG\Works\Service\SmsOptinService;
use TSSG\Works\Controllers\Public\AbstractPublicController;

/**
 * Public proposal view page.
 *
 * URL: https://site.com/tssg/proposal/TOKEN
 *
 * Renders the proposal for the client. Behavior varies by type:
 *   - Estimate: read-only view with "Request a Quote" CTA
 *   - Quote: view + signature pad + accept/reject buttons
 *   - Custom: view uploaded docs + signature pad + accept/reject
 *
 * Sets VIEWED status on first visit. Handles accept/reject
 * POST submissions and post-accept invoice creation.
 *
 * Every one of those records something on the client's behalf, so
 * each is gated on the visitor not being staff. The operator
 * checking their own share link sees the page exactly as the
 * client will, and nothing is written.
 */
final class ProposalViewController extends AbstractPublicController
{
    protected static function queryVar(): string
    {
        return 'tssg_proposal';
    }

    protected static function rewriteSlug(): string
    {
        return 'proposal';
    }

    protected static function handle(string $token): void
    {
        $proposal = self::findByToken($token);

        if (!$proposal) {
            self::enqueueResultAssets();
            self::renderPage('public.proposal.proposal-error', [
                'title'   => 'Proposal Not Found',
                'heading' => 'Proposal Not Found',
                'message' => 'This link is invalid or the proposal has been revised. '
                           . 'Please contact us for an updated link.',
            ], 404);
            return;
        }

        if (self::isPost()) {
            self::handlePost($proposal);
            return;
        }

        if ($proposal->status === AbstractProposal::STATUS_SENT
            && !Access::isStaff()) {
            $proposal->status    = AbstractProposal::STATUS_VIEWED;
            $proposal->viewed_at = current_time('mysql');
            $proposal->save();

            $client = self::resolveClient($proposal->client_id);

            $ref        = $proposal->reference_number ?? $proposal->id;
            $clientName = $client->title ?? 'unknown client';

            ActivityLog::recordClient(
                $proposal,
                ProposalActivityLog::ACTION_VIEWED,
                'Client viewed ' . $ref . ' for ' . $clientName,
                $client->id ?? null,
                ['links' => ProposalService::proposalAndClientLinks($proposal, $client)]
            );

            $admin = ProposalService::resolveAdminRecipient($proposal);
            if ($admin) {
                NotificationService::dispatch(
                    slug:      'proposal-viewed',
                    recipient: $admin,
                    objects:   [
                        'proposal' => $proposal,
                        'client'   => $client,
                    ]
                );
            }
        }

        self::renderProposalPage($proposal);
    }

    private static function handlePost(AbstractProposal $proposal): void
    {
        $input = self::verifiedInput((string) $proposal->public_token, [
            'proposal_action'  => 'key',
            'client_signature' => 'text',
            'selected_items'   => 'ids',
            'has_optionals'    => 'bool',
            'sms_consent'      => 'bool',
            'reject_reason'    => 'textarea',
        ]);

        if ($input === null) {
            self::renderProposalPage($proposal, self::EXPIRED_MESSAGE);
            return;
        }

        match ($input['proposal_action']) {
            'accept' => self::handleAccept($proposal, $input),
            'reject' => self::handleReject($proposal, $input['reject_reason']),
            default  => self::renderProposalPage($proposal),
        };
    }

    /**
     * @param array<string, mixed> $input The verified form fields
     */
    private static function handleAccept(AbstractProposal $proposal, array $input): void
    {
        if (Access::isStaff()) {
            self::renderProposalPage(
                $proposal,
                'Proposals must be accepted by the client. '
                . 'Share the public link with your client to collect their signature.'
            );
            return;
        }

        if (!$proposal->canAccept()) {
            self::renderProposalPage(
                $proposal,
                $proposal->isOvertaken()
                    ? 'This change order was written before another one was accepted. Ask for a new one.'
                    : 'This proposal can no longer be accepted.'
            );
            return;
        }

        $signatureData = [];
        if ($proposal->requiresSignature()) {
            $signature = (string) $input['client_signature'];

            // A typed name never carries a scheme. The document
            // renders a stored value that starts with data: as an
            // <img>, so a scheme prefix here is a smuggled URI and
            // is treated as no signature at all.
            if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $signature)) {
                $signature = '';
            }

            if (empty($signature)) {
                self::renderProposalPage($proposal, 'Please provide your signature.');
                return;
            }

            $signatureData = [
                'client_signature' => $signature,
                'client_signed_at' => current_time('mysql'),
                'client_signed_ip' => ClientIp::get() ?? '',
                'client_signed_ua' => ConsentEvidence::currentAgent(),
            ];
        }

        // A page that offered optional items and posted none ticked is
        // a choice of none: the absent list read as "the form had no
        // options", and the client who unticked every one was accepted
        // with all of them (security pass 5, R7 C3).
        self::updateOptionalSelections(
            $proposal,
            $input['selected_items'] ?? ($input['has_optionals'] ? [] : null)
        );

        // The consent box rides in this POST rather than its own
        // request, so one deliberate act produces one evidence
        // trail beside the signature, the address, and the
        // timestamp. It is recorded before acceptance is
        // finalized because finalize can redirect to Stripe.
        self::recordBundledSmsConsent($proposal, (bool) $input['sms_consent']);

        try {
            $result = ProposalService::finalizeAcceptance($proposal, $signatureData);
        } catch (\RuntimeException $e) {
            self::renderProposalPage($proposal, $e->getMessage());
            return;
        }
        $proposal = $result['proposal'];

        // A second press that found the proposal accepted raised
        // nothing and logs nothing; it shows the accepted page.
        if (!empty($result['already'])) {
            self::renderAcceptanceResponse($result);
            return;
        }

        $client     = self::resolveClient($proposal->client_id);
        $ref        = $proposal->reference_number ?? $proposal->id;
        $clientName = $client->title ?? 'unknown client';

        ActivityLog::recordClient(
            $proposal,
            ProposalActivityLog::ACTION_ACCEPTED,
            'Client accepted ' . $ref . ' for ' . $clientName,
            $client->id ?? null,
            ['links' => ProposalService::proposalAndClientLinks($proposal, $client)]
        );

        self::renderAcceptanceResponse($result);
    }

    /**
     * Render the client-facing response after acceptance. The invoice,
     * deposit, setup fee, and confirmation email are already handled
     * by ProposalService::finalizeAcceptance; this only chooses the
     * page (or the Stripe redirect for money due at signing).
     *
     * @param array{depositInvoice: object|null, setupInvoice?: object|null, immediate: bool} $result
     */
    private static function renderAcceptanceResponse(array $result): void
    {
        $depositInvoice = $result['depositInvoice'];
        $setupInvoice   = $result['setupInvoice'] ?? null;
        $immediate      = $result['immediate'];

        if ($depositInvoice && $immediate) {
            self::renderDueAtSigning(
                $depositInvoice,
                'A deposit invoice has been created. '
                . 'Please complete payment to begin work.',
                'Pay deposit'
            );
            return;
        }

        // A service plan's setup fee is due at signing, the same way.
        if ($setupInvoice) {
            self::renderDueAtSigning(
                $setupInvoice,
                'Your acceptance has been recorded. Your setup fee invoice is '
                . 'ready and due now; the link to pay it is also in your '
                . 'confirmation email.',
                'Pay setup fee'
            );
            return;
        }

        if ($depositInvoice) {
            // Net terms: the confirmation email carries the pay link and
            // due date, so no separate invoice email goes out.
            self::enqueueResultAssets();
            self::renderPage('public.proposal.proposal-accepted', [
                'title'   => 'Proposal Accepted',
                'heading' => 'Thank you!',
                'message' => 'Your acceptance has been recorded. We have emailed your '
                           . 'deposit details with a link to pay it.',
            ]);
            return;
        }

        self::enqueueResultAssets();
        self::renderPage('public.proposal.proposal-accepted', [
            'title'   => 'Proposal Accepted',
            'heading' => 'Thank you!',
            'message' => 'Your acceptance has been recorded. We will be in touch shortly.',
        ]);
    }

    /**
     * Money due at signing. With Stripe the client goes straight to
     * the invoice's payment page; without it the thank-you card
     * links there, where the payment instructions are.
     */
    private static function renderDueAtSigning(object $invoice, string $message, string $payLabel): void
    {
        if (StripeService::isConfigured()) {
            wp_safe_redirect($invoice->publicUrl());
            exit;
        }

        self::enqueueResultAssets();
        self::renderPage('public.proposal.proposal-accepted', [
            'title'    => 'Proposal Accepted',
            'heading'  => 'Thank you for accepting',
            'message'  => $message,
            'payUrl'   => $invoice->publicUrl(),
            'payLabel' => $payLabel,
        ]);
    }

    private static function handleReject(AbstractProposal $proposal, string $reason): void
    {
        if (Access::isStaff()) {
            self::renderProposalPage(
                $proposal,
                'This page takes the client\'s own answer. To record one the client gave you, '
                . 'use Mark as Declined on the proposal\'s page in the admin.'
            );
            return;
        }

        // The record of the answer is ProposalService::decline(), the
        // one path staff's Mark as Declined takes too.
        $declined = ProposalService::decline($proposal, $reason, true);
        if (!$declined['success']) {
            self::renderProposalPage($proposal, $declined['message']);
            return;
        }

        $client = self::resolveClient($proposal->client_id);

        $admin = ProposalService::resolveAdminRecipient($proposal);
        if ($admin) {
            NotificationService::dispatch(
                slug:      'proposal-rejected',
                recipient: $admin,
                objects:   [
                    'proposal' => $proposal,
                    'client'   => $client,
                ]
            );
        }

        self::enqueueResultAssets();
        self::renderPage('public.proposal.proposal-rejected', [
            'title'   => 'Proposal Declined',
            'heading' => 'Response Received',
            'message' => 'Thank you for your response. We appreciate your time.',
        ]);
    }

    /**
     * @param int[]|null $selected The posted optional-item ids; null when the form posted none
     */
    private static function updateOptionalSelections(AbstractProposal $proposal, ?array $selected): void
    {
        if ($selected === null) {
            return;
        }

        $repo  = new ProposalLineItemRepository();
        $items = $repo->findByProposal($proposal->id);

        foreach ($items as $item) {
            if (!$item->is_optional) {
                continue;
            }

            $wasSelected = (bool) $item->client_selected;
            $nowSelected = in_array((int) $item->id, $selected, true);

            if ($wasSelected !== $nowSelected) {
                $item->client_selected = $nowSelected ? 1 : 0;
                $item->save();
            }
        }
    }

    /**
     * Render the main proposal view page. All formatted
     * strings and computed flags are resolved here so the
     * blade carries no inline PHP or FQN references.
     */
    private static function renderProposalPage(
        AbstractProposal $proposal,
        ?string $error = null
    ): void {
        $client  = self::resolveClient($proposal->client_id);
        $contact = Contact::ofClient($proposal->contact_id, $proposal->client_id);

        $lineItemRepo = new ProposalLineItemRepository();
        $lineItems    = $lineItemRepo->findByProposal($proposal->id);

        $fileDisplays = self::buildFileDisplays(get_class($proposal), $proposal->id);

        $currency = $proposal->effectiveCurrency();

        // Optional line items (Quote/Custom only, when actionable).
        // Pre-compute each row's formatted amount so the blade
        // does not call FormatUtils.
        $optionalRows = [];
        foreach ($lineItems as $li) {
            if ($li->is_optional && $li->visible) {
                $optionalRows[] = [
                    'id'              => (int) $li->id,
                    'title'           => (string) ($li->title ?? ''),
                    'description'     => (string) ($li->description ?? ''),
                    'amount'          => (float) ($li->amount ?? 0),
                    'taxable'         => $li->isTaxable(),
                    'amountFormatted' => FormatUtils::currency(
                        (float) ($li->amount ?? 0),
                        $currency
                    ),
                    'clientSelected'  => (bool) $li->client_selected,
                ];
            }
        }

        // The lines every total counts, each with its taxable
        // switch, so the live total taxes what the server will.
        $requiredTotal = 0.0;
        $requiredLines = [];
        foreach ($lineItems as $li) {
            if (!$li->is_optional && $li->visible) {
                $requiredTotal  += (float) $li->amount;
                $requiredLines[] = ['amount' => (float) $li->amount, 'taxable' => $li->isTaxable()];
            }
        }

        // A change order is take-it-or-leave-it as a whole: no optional
        // overlay, and the payable figure is its new agreement subtotal
        // (the document carries the tax-honest redline totals).
        $isAddendum = $proposal->isAddendum();
        if ($isAddendum) {
            $optionalRows  = [];
            $requiredTotal = (float) ($proposal->subtotal ?? 0);
        }

        // Signature hint and match name
        $sigHint  = '';
        $sigMatch = '';
        if ($client) {
            if (($client->type ?? '') === 'residential') {
                $first    = trim($client->first_name ?? '');
                $last     = trim($client->last_name ?? '');
                $sigHint  = trim("$first $last") ?: ($client->title ?? '');
                $sigMatch = ($first || $last) ? trim("$first $last") : '';
            } else {
                $sigHint = 'Authorized Signatory';
            }
        }

        // Pre-formatted dates and labels (eliminates inline PHP
        // and FQN refs in the blade).
        $typeLabel       = $proposal->typeLabel();
        $typeLabelLower  = strtolower($typeLabel);

        $expiryShort     = $proposal->expiry_date
            ? gmdate('M j, Y', strtotime((string) $proposal->expiry_date))
            : '';
        $expiryLong      = $proposal->expiry_date
            ? gmdate('F j, Y', strtotime((string) $proposal->expiry_date))
            : '';
        $acceptedAtLong  = $proposal->accepted_at
            ? gmdate('F j, Y', strtotime((string) $proposal->accepted_at))
            : '';

        $isAcceptedOrRejected = in_array(
            $proposal->status,
            [AbstractProposal::STATUS_ACCEPTED, AbstractProposal::STATUS_REJECTED],
            true
        );

        // A proposal edited after it was sent keeps its link but
        // takes no signature until it goes out again, so the page
        // says why instead of showing the document with no form.
        $isBeingUpdated = $proposal->status === AbstractProposal::STATUS_REVISED;
        $companyName    = Settings::companyName();
        $updatingNotice = $isBeingUpdated
            ? ($companyName !== '' ? $companyName . ' is' : 'We are')
                . ' updating this ' . $typeLabelLower
                . '. You will receive the updated version shortly.'
            : '';

        // Money due at signing (a deposit, or a plan's setup fee)
        // sets the hint above the form and the accept button's
        // label. Once a plan is accepted, a setup fee still owing
        // keeps a pay link on the page.
        [$acceptHint, $acceptLabel] = self::acceptCopy(
            $typeLabel,
            $companyName,
            self::depositDisplay($proposal, $currency),
            self::setupFeeDisplay($proposal, $currency),
            StripeService::isConfigured()
        );
        $setupPayUrl = self::setupPayUrl($proposal);

        // "Request a Quote" mailto for estimate CTA, to the address a
        // client writes to (the main mailbox where one is named)
        $quoteRequestRef     = $proposal->reference_number ?? $proposal->title;
        $quoteRequestMailto  = 'mailto:'
            . EmailService::businessAddress()
            . '?subject=Quote%20Request%20-%20'
            . rawurlencode((string) $quoteRequestRef);

        // Document HTML and currency symbol for the JS config
        $documentHtml   = ProposalService::renderDocument($proposal, signMode: 'public', hideTerms: true);
        $currencySymbol = FormatUtils::currencySymbol($currency);

        PublicAssets::style('tssg-proposal-view', 'public/proposal-view.css', root: 'crm');
        // The live total taxes line by line with the editor's own
        // arithmetic (core's shared/line-tax.js).
        PublicAssets::script('tssg-line-tax', 'shared/line-tax.js', []);
        PublicAssets::script('tssg-proposal-view', 'public/proposal-view.js', ['tssg-public-core', 'tssg-line-tax'], root: 'crm');

        // proposal-view.js writes the document fragment into an
        // iframe of its own, so the config also carries the two
        // stylesheets that frame links: the fonts and the document.
        PublicAssets::config([
            'documentHtml'      => $documentHtml,
            'currencySymbol'    => $currencySymbol,
            // The site's money format, so the live total reads as the
            // figures the server prints around it (FormatUtils::currency).
            'numberSeparators'  => FormatUtils::separators(),
            'currencyPosition'  => FormatUtils::currencyPosition(),
            'currencyDecimals'  => in_array(strtoupper((string) $currency), FormatUtils::zeroDecimalCurrencies(), true) ? 0 : 2,
            'requiredLines'     => $requiredLines,
            'discountAmount'    => (float) ($proposal->discount_amount ?? 0),
            'discountIsPercent' => (bool) ($proposal->discount_is_percent ?? false),
            // A percentage and nothing else: no rate's name reaches a
            // public page (the public boundary).
            'taxRate'           => DocumentTax::rateOf($proposal),
            'ajaxUrl'           => admin_url('admin-ajax.php'),
            'documentCssUrl'    => AssetConfig::URL . 'assets/css/public/document.css?ver='
                                   . AssetConfig::version('assets/css/public/document.css'),
            'fontsCssUrl'       => AssetConfig::URL . 'assets/css/shared/fonts.css?ver='
                                   . AssetConfig::version('assets/css/shared/fonts.css'),
        ]);

        // The paid assets ride behind class presence: the free build
        // strips the class and the file together, so a page never
        // asks for a script it does not carry.
        if ($proposal->canAccept() && class_exists(PromoCodeService::class)) {
            PublicAssets::style('tssg-promo-code-apply', 'shared/promo-code-apply.css', root: 'crm');
            PublicAssets::script('tssg-promo-code-apply', 'shared/promo-code-apply.js', root: 'crm');
        }

        if (class_exists(SmsOptinService::class)) {
            PublicAssets::style('tssg-sms-consent-panel', 'public/sms-consent.css');
            PublicAssets::script('tssg-sms-consent-panel', 'public/sms-consent-panel.js');
        }

        self::renderPage('public.proposal.proposal-view', [
            'title'                => $proposal->displayTitle(),
            'proposal'             => $proposal,
            'client'               => $client,
            'consentRecord'        => self::consentSubject($client),
            'contact'              => $contact,
            'lineItems'            => $lineItems,
            'optionalRows'         => $optionalRows,
            'requiredTotal'        => $requiredTotal,
            'totalFormatted'       => $proposal->formattedTotal(),
            'sigHint'              => $sigHint,
            'sigMatch'             => $sigMatch,
            'companyPhone'         => Settings::string(SettingKeys::COMPANY_PHONE),
            'companyAddress'       => Settings::companyAddress(),
            'companyLogo'          => Settings::string(SettingKeys::COMPANY_LOGO_URL),
            'terms'                => (string) ($proposal->terms_override ?? ''),
            'thankYou'             => Settings::string(SettingKeys::THANK_YOU_NOTE, ''),
            'nonceField'           => static::nonceField((string) $proposal->public_token),
            'fileDisplays'         => $fileDisplays,
            'error'                => $error,
            'acceptHint'           => $acceptHint,
            'acceptLabel'          => $acceptLabel,
            'setupPayUrl'          => $setupPayUrl,
            'typeLabel'            => $typeLabel,
            'typeLabelLower'       => $typeLabelLower,
            'expiryShort'          => $expiryShort,
            'expiryLong'           => $expiryLong,
            'acceptedAtLong'       => $acceptedAtLong,
            'isAcceptedOrRejected' => $isAcceptedOrRejected,
            'isBeingUpdated'       => $isBeingUpdated,
            'updatingNotice'       => $updatingNotice,
            'quoteRequestMailto'   => $quoteRequestMailto,
            'isAddendum'           => $isAddendum,
            'isServicePlan'        => $proposal instanceof ServicePlan,
            'documentHtml'         => $documentHtml,
            'currencySymbol'       => $currencySymbol,
        ]);
    }

    // -- Helpers

    /**
     * The deposit owed at acceptance, formatted, or '' when none.
     * A type with no deposit modes raises none whatever a stray
     * column holds, so it shows none either.
     */
    private static function depositDisplay(AbstractProposal $proposal, string $currency): string
    {
        if (
            !$proposal->canAccept()
            || empty($proposal->depositModes())
            || (float) ($proposal->deposit_amount ?? 0) <= 0
        ) {
            return '';
        }

        $amount = (float) $proposal->deposit_amount;
        if ($proposal->deposit_is_percent) {
            $amount = round((float) ($proposal->total ?? 0) * ($amount / 100), 2);
        }

        return FormatUtils::currency($amount, $currency);
    }

    /**
     * A service plan's setup fee, formatted, or '' when none. Only
     * a build that carries service plans can raise the invoice, so
     * only that build promises it.
     */
    private static function setupFeeDisplay(AbstractProposal $proposal, string $currency): string
    {
        if (
            !$proposal instanceof ServicePlan
            || $proposal->isAddendum()
            || !$proposal->canAccept()
            || (float) ($proposal->setup_fee ?? 0) <= 0
            || !Access::carries(Access::FEATURE_SERVICE_PLANS)
        ) {
            return '';
        }

        return FormatUtils::currency((float) $proposal->setup_fee, $currency)
            . ($proposal->chargesTax() ? ' plus tax' : '');
    }

    /**
     * The hint above the accept form and the accept button's label.
     *
     * @return array{0: string, 1: string} [hint, label]
     */
    private static function acceptCopy(
        string $typeLabel,
        string $companyName,
        string $deposit,
        string $setupFee,
        bool $stripeConfigured
    ): array {
        if ($deposit !== '') {
            return $stripeConfigured
                ? [
                    'A deposit of ' . $deposit . ' is required before work begins. '
                    . 'You will be redirected to a secure payment page after accepting.',
                    'Accept and Pay Deposit',
                ]
                : [
                    'A deposit of ' . $deposit . ' will be collected by ' . $companyName . '.',
                    'Accept ' . $typeLabel,
                ];
        }

        if ($setupFee !== '') {
            return [
                'A one-time setup fee of ' . $setupFee . ' is due on acceptance. '
                . ($stripeConfigured
                    ? 'You will be redirected to a secure payment page after accepting.'
                    : 'After accepting you will get a link to the invoice and how to pay it.'),
                'Accept and Pay Setup Fee',
            ];
        }

        return ['', 'Accept ' . $typeLabel];
    }

    /**
     * Pay link for an accepted plan's setup fee while it is still
     * owing, so a client who comes back through the original link
     * finds where to pay. '' otherwise.
     */
    private static function setupPayUrl(AbstractProposal $proposal): string
    {
        if (
            !$proposal instanceof ServicePlan
            || $proposal->status !== AbstractProposal::STATUS_ACCEPTED
            || empty($proposal->setup_invoice_id)
        ) {
            return '';
        }

        $invoice = ProposalService::payableSetupInvoice(
            Invoice::find((int) $proposal->setup_invoice_id)
        );

        return $invoice ? $invoice->publicUrl() : '';
    }

    private static function findByToken(string $token): ?AbstractProposal
    {
        // One unscoped lookup; the row's own type picks the
        // concrete class, so every proposal subtype resolves.
        return (new \TSSG\Works\Crm\Repository\QuoteRepository())
            ->findAnyByToken($token);
    }

    private static function resolveClient(?int $id)
    {
        return AbstractClient::resolveById($id);
    }

    /**
     * The result pages (accepted, declined, not found, deposit) share
     * one stylesheet on top of the base set.
     */
    private static function enqueueResultAssets(): void
    {
        PublicAssets::style('tssg-public-result', 'public/public-result.css');
    }

    /**
     * Build display-ready file data for the public view.
     * Classifies each file as pdf, image, or download and
     * precomputes labels so the blade stays logic-free.
     *
     * @return array[] Each: url, name, displayType, ext, sizeLabel
     */
    private static function buildFileDisplays(string $modelClass, int $modelId): array
    {
        $files = File::forModel($modelClass, $modelId);

        if (empty($files)) {
            return [];
        }

        $displays = [];

        foreach ($files as $file) {
            $type = $file->file_type ?? '';
            $size = (int) ($file->file_size ?? 0);

            if (str_contains($type, 'pdf')) {
                $displayType = 'pdf';
            } elseif (str_starts_with($type, 'image/')) {
                $displayType = 'image';
            } else {
                $displayType = 'download';
            }

            if ($size >= 1048576) {
                $sizeLabel = round($size / 1048576, 1) . ' MB';
            } elseif ($size >= 1024) {
                $sizeLabel = round($size / 1024, 1) . ' KB';
            } elseif ($size > 0) {
                $sizeLabel = $size . ' B';
            } else {
                $sizeLabel = '';
            }

            $displays[] = [
                'url'         => $file->url(),
                'name'        => $file->title ?: $file->file_name,
                'displayType' => $displayType,
                'ext'         => strtoupper(pathinfo($file->file_name ?? '', PATHINFO_EXTENSION)) ?: 'FILE',
                'sizeLabel'   => $sizeLabel,
            ];
        }

        return $displays;
    }
    /**
     * The record the consent panel asks, which is whichever one
     * supplies the number a text would go to.
     *
     * A commercial client hands off to its primary contact when
     * that contact has a phone and answers for itself otherwise,
     * so this is the same cascade the send gate reads. Asking the
     * company row about a number held by a contact would record
     * consent against the wrong subject.
     */
    private static function consentSubject(?object $client): ?object
    {
        if (!$client || !method_exists($client, 'smsRecipient')) {
            return null;
        }

        return $client->smsRecipient();
    }

    /**
     * Record the consent box that travelled with an acceptance.
     *
     * Untouched, nothing happens and the proposal is accepted
     * exactly as before, which is what makes the box legal to
     * show here at all: consent cannot be a condition of
     * purchase.
     *
     * The tier is resolved server-side from the record. A posted
     * tier would let anyone holding the proposal URL claim a
     * written grant against a record that was only ever shown the
     * service wording.
     */
    private static function recordBundledSmsConsent(AbstractProposal $proposal, bool $consented): void
    {
        if (!$consented || !class_exists(SmsOptinService::class)) {
            return;
        }

        $record = self::consentSubject(self::resolveClient($proposal->client_id));

        if (!$record) {
            return;
        }

        $tier = SmsOptinService::targetTier($record);

        if ($tier === null) {
            return;
        }

        SmsOptinService::grant(
            $record,
            $tier,
            ConsentEvidence::clientPage(SmsConsentCopy::disclosure($tier))
        );
    }

}
