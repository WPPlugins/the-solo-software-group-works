<?php
// src/Service/ProposalService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Crm\Model\ProposalActivityLog;
use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\Quote;
use TSSG\Works\Crm\Model\ServicePlan;
use TSSG\Works\Crm\Model\ServiceVisit;
use TSSG\Works\Crm\Repository\ProposalLineItemRepository;
use TSSG\Works\Utils\CalculationUtils;
use TSSG\Works\Utils\ClientIp;
use TSSG\Works\Utils\DiscountUtils;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\NotifierHtml;
use TSSG\Works\Utils\RawHtml;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Service\ConsentEvidence;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Service\RecipientResolver;
use TSSG\Works\Service\WpUserRecipient;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Utils\Log;
use TSSG\Works\Database\Transaction;

/**
 * Proposal business logic.
 *
 * Handles preview rendering, send flow, totals
 * recomputation, and addendum (change order) creation.
 * Keeps controllers thin.
 */
class ProposalService
{
    // Generous ceiling for a downscaled PNG data URI.
    private const MAX_SIGNATURE_BYTES = 2000000;

    // The only image format the in-person signature pad produces.
    private const PNG_PREFIX = 'data:image/png;base64,';

    // The longest name a typed in-person signature takes.
    private const TYPED_SIGNATURE_MAX = 100;

    // What the signer reads when an acceptance is rolled back.
    private const ACCEPT_FAILED = 'This proposal could not be accepted, and nothing was changed. Try again in a moment.';

    // -- Document Rendering

    /**
     * Render the proposal document as HTML for preview or send.
     *
     * Returns the document fragment, the .proposal-doc block, with
     * no document shell and no styles of its own. Its stylesheet is
     * assets/css/public/document.css: proposal-view.js on the public
     * page and doc-preview.js in the admin each write the fragment
     * into an iframe document that links it.
     *
     * @param string $signMode 'preview' (admin preview, in-person
     *     backdrop, Print) or 'public' (client page iframe). Controls
     *     the client-acceptance block's unsigned rendering.
     * @param bool $hideTerms Suppress terms section (used on
     *     the public interactive page where terms are shown
     *     separately in the scrollable accept box).
     */
    public static function renderDocument(
        AbstractProposal $proposal,
        string $signMode = 'preview',
        bool $hideTerms = false
    ): string {
        $client   = self::resolveClient($proposal->client_id);
        $contact  = Contact::ofClient($proposal->contact_id, $proposal->client_id);
        $currency = $proposal->effectiveCurrency();
        $items    = $proposal->id ? $proposal->lineItems() : [];
        // Each line's word on tax, where the lines differ: a
        // percentage, never a rate's name (DocumentTax::lineNotes()).
        $taxNotes = DocumentTax::lineNotes($proposal, $items);

        $typeLabel = $proposal->typeLabel();
        $total     = (float) ($proposal->total ?? 0);

        // Show the Qty/Rate columns only when at least one line item
        // uses quantity x rate; flat-amount-only documents omit them.
        $showQtyRate = false;
        foreach ($items as $lineItem) {
            if ($lineItem->use_quantity_rate) {
                $showQtyRate = true;
                break;
            }
        }

        // A change order renders as a redline: a restatement of the
        // current agreement with this order's changes marked inline.
        $isRedline                 = $proposal->isAddendum();
        $redlineRows               = [];
        $previouslyAgreedFormatted = '';
        $netChangeFormatted        = '';
        if ($isRedline) {
            $redlineRows = self::buildRedlineRows($items, $currency, $taxNotes);
            [$before, $net] = self::changeOrderBeforeNet($proposal, $items);
            $previouslyAgreedFormatted = FormatUtils::currency($before, $currency);
            $netChangeFormatted = ($net >= 0 ? '+' : '-')
                . FormatUtils::currency(abs($net), $currency);
        }

        $viewData = array_merge(
            self::companyViewData(),
            self::authorizedByViewData($proposal),
            self::clientAcceptanceViewData($proposal, $client),
            [
                'proposal'                => $proposal,
                'signMode'                => $signMode,
                'client'                  => $client,
                'contact'                 => $contact,
                'lineItemRows'            => self::buildLineItemRows($items, $currency, $taxNotes),
                'showQtyRate'             => $showQtyRate,
                'isRedline'                  => $isRedline,
                'redlineRows'                => $redlineRows,
                'previouslyAgreedFormatted'  => $previouslyAgreedFormatted,
                'netChangeFormatted'         => $netChangeFormatted,
                'terms'                   => $hideTerms ? '' : (string) ($proposal->terms_override ?? ''),
                'preparedByName'          => self::preparedByName($proposal->prepared_by),
                'printFooterLine'         => self::printFooterLine($proposal, $client),
                'typeLabel'               => $typeLabel,
                'typeLabelLower'          => strtolower($typeLabel),
                'createdLong'             => self::formatDate($proposal->created_at, 'F j, Y'),
                'expiryLong'              => self::formatDate($proposal->expiry_date, 'F j, Y'),
                'startShort'              => self::formatDate($proposal->start_date, 'M j, Y'),
                'endShort'                => self::formatDate($proposal->end_date, 'M j, Y'),
                'subtotalFormatted'       => FormatUtils::currency((float) ($proposal->subtotal ?? 0), $currency),
                'discountAmountFormatted' => FormatUtils::currency(DiscountUtils::effective((float) ($proposal->subtotal ?? 0), (float) ($proposal->discount_amount ?? 0), (bool) ($proposal->discount_is_percent ?? false)), $currency),
                'discountPercentDisplay'  => self::discountPercentDisplay($proposal),
                'taxRatePercent'          => DocumentTax::plain($proposal->tax_rate ?? 0),
                'taxAmountFormatted'      => FormatUtils::currency((float) ($proposal->tax_amount ?? 0), $currency),
                'totalFormatted'          => FormatUtils::currency($total, $currency),
            ],
            self::depositViewData($proposal, $total, $currency),
            self::servicePlanViewData($proposal, $items, $currency)
        );

        return tssg_works_render_view('public.proposal.proposal-document', $viewData);
    }

    /**
     * Document data for a service plan: the rate table replacing
     * the terminal Total (a mixed-basis plan has no single headline
     * figure), the computed agreement sentence, and the setup fee
     * line. All strings are precomputed here so the document stays
     * logic free; empty values for every other type leave the
     * document unchanged.
     *
     * @param \TSSG\Works\Crm\Model\ProposalLineItem[] $items
     * @return array<string,mixed>
     */
    private static function servicePlanViewData(
        AbstractProposal $proposal,
        array $items,
        string $currency
    ): array {
        $none = [
            'isServicePlan'            => false,
            'agreementSentence'        => '',
            'planRateRows'             => [],
            'planPeriodTotalFormatted' => '',
            'planTermTotalFormatted'   => '',
            'planTermLabel'            => '',
            'planPeriodShort'          => '',
            'setupFeeFormatted'        => '',
        ];

        if (!$proposal instanceof ServicePlan) {
            return $none;
        }

        $periodShort  = self::planPeriodShort($proposal);
        $workDays     = $proposal->workIntervalDays();
        $billingDays  = $proposal->billingIntervalDays();
        $perPeriodEst = ($workDays && $billingDays)
            ? max(1, (int) round($billingDays / $workDays))
            : 0;
        $visitCount   = $proposal->effectiveVisitCount();
        $periodCount  = self::planPeriodCount($proposal, $billingDays);

        $rows        = [];
        $periodTotal = 0.0;
        $termTotal   = 0.0;
        $termKnown   = true;

        foreach ($items as $item) {
            if (!$item->isSelected() || $item->isRemoved() || $item->isBlank()) {
                continue;
            }

            // Plans have no flat basis: every plan line bills each
            // cycle, so a stored flat (the table default, or a legacy
            // row) is estimated as the per-period charge it is.
            // Counting it once would understate the term.
            $basis = (string) ($item->rate_basis ?: 'flat');
            if ($basis === 'flat') {
                $basis = 'per_period';
            }

            $rate  = $item->use_quantity_rate
                ? (float) ($item->rate ?? 0)
                : (float) ($item->amount ?? 0);

            $row = [
                'title'         => (string) ($item->title ?? ''),
                'description'   => (string) ($item->description ?? ''),
                'rateDisplay'   => FormatUtils::currency($rate, $currency),
                'estDisplay'    => '',
                'periodDisplay' => '',
            ];

            if ($basis === 'per_visit') {
                $row['rateDisplay'] .= ' per visit';

                if ($perPeriodEst > 0 && $periodShort !== '') {
                    $row['estDisplay']    = 'est. ' . $perPeriodEst . '/' . $periodShort;
                    $row['periodDisplay'] = FormatUtils::currency($rate * $perPeriodEst, $currency)
                        . '/' . $periodShort;
                    $periodTotal += $rate * $perPeriodEst;
                } elseif ($visitCount !== null) {
                    $row['estDisplay'] = 'est. ' . $visitCount . ' visits';
                }

                if ($visitCount !== null) {
                    $termTotal += $rate * $visitCount;
                } else {
                    $termKnown = false;
                }
            } elseif ($basis === 'per_period') {
                if ($periodShort !== '') {
                    $row['rateDisplay']  .= ' per ' . self::planPeriodNoun($proposal);
                    $row['periodDisplay'] = FormatUtils::currency($rate, $currency)
                        . '/' . $periodShort;
                    $periodTotal += $rate;
                }

                if ($periodCount > 0) {
                    $termTotal += $rate * $periodCount;
                } else {
                    $termKnown = false;
                }
            } else {
                $termTotal += (float) ($item->amount ?? 0);
            }

            $rows[] = $row;
        }

        // Estimates stay pre-tax; the invoices apply the rate at
        // billing time, so the document says so rather than
        // computing tax into a figure that is already an estimate.
        $taxSuffix = $proposal->chargesTax() ? ' plus tax' : '';

        return [
            'isServicePlan'            => true,
            'agreementSentence'        => self::planAgreementSentence(
                $proposal, $termKnown ? $termTotal : null, $periodTotal, $currency, $taxSuffix
            ),
            'planRateRows'             => $rows,
            'planPeriodTotalFormatted' => ($periodTotal > 0 && $periodShort !== '')
                ? FormatUtils::currency($periodTotal, $currency) . '/' . $periodShort . $taxSuffix
                : '',
            'planTermTotalFormatted'   => ($termKnown && $termTotal > 0)
                ? FormatUtils::currency($termTotal, $currency) . $taxSuffix
                : '',
            'planTermLabel'            => self::planTermLabel($proposal),
            'planPeriodShort'          => $periodShort,
            'setupFeeFormatted'        => (float) ($proposal->setup_fee ?? 0) > 0
                ? FormatUtils::currency((float) $proposal->setup_fee, $currency) . $taxSuffix
                : '',
        ];
    }

    /**
     * The one computed sentence above the rate table. A metered
     * plan closes on the honest disclaimer; a level plan states
     * the flat periodic amount instead.
     */
    private static function planAgreementSentence(
        ServicePlan $plan,
        ?float $termTotal,
        float $periodTotal,
        string $currency,
        string $taxSuffix = ''
    ): string {
        $parts = [];

        $freqLabel = ServicePlan::serviceFrequencies()[$plan->service_frequency] ?? '';
        $lead      = $freqLabel !== '' ? $freqLabel . ' service' : 'Service';

        if ($plan->start_date) {
            $lead .= ' from ' . self::formatDate($plan->start_date, 'F j, Y');
            if ($plan->end_date) {
                $lead .= ' through ' . self::formatDate($plan->end_date, 'F j, Y');
            }
        }

        if ($plan->billing_frequency === ServicePlan::BILLING_ONE_TIME) {
            $lead .= ', billed once for the full term';
        } elseif ($plan->billing_frequency) {
            $billLabel = ServicePlan::billingFrequencies()[$plan->billing_frequency] ?? '';
            $lead .= ', billed ' . strtolower($billLabel)
                . ' in ' . ($plan->effectiveBillingTiming() === ServicePlan::TIMING_ARREARS
                    ? 'arrears'
                    : 'advance');
        }

        $parts[] = $lead . '.';

        $visits = $plan->effectiveVisitCount();
        if ($visits !== null && $termTotal !== null && $termTotal > 0) {
            $parts[] = 'Estimated ' . $visits . ' visits, '
                . FormatUtils::currency($termTotal, $currency) . $taxSuffix . '.';
        } elseif ($visits !== null) {
            $parts[] = 'Estimated ' . $visits . ' visits.';
        }

        if ($plan->isMetered()) {
            $parts[] = 'Actual billing reflects visits performed.';
        } elseif ($periodTotal > 0 && self::planPeriodNoun($plan) !== '') {
            $parts[] = 'Billed at a flat '
                . FormatUtils::currency($periodTotal, $currency)
                . ' per ' . self::planPeriodNoun($plan) . $taxSuffix . '.';
        }

        return implode(' ', $parts);
    }

    private static function planPeriodShort(ServicePlan $plan): string
    {
        return match ($plan->billing_frequency) {
            'weekly'    => 'wk',
            'biweekly'  => '2wk',
            'monthly'   => 'mo',
            'quarterly' => 'qtr',
            'annually'  => 'yr',
            'custom'    => $plan->billing_interval_days
                ? $plan->billing_interval_days . 'd'
                : '',
            default     => '',
        };
    }

    private static function planPeriodNoun(ServicePlan $plan): string
    {
        return match ($plan->billing_frequency) {
            'weekly'    => 'week',
            'biweekly'  => 'two weeks',
            'monthly'   => 'month',
            'quarterly' => 'quarter',
            'annually'  => 'year',
            'custom'    => $plan->billing_interval_days
                ? $plan->billing_interval_days . ' days'
                : '',
            default     => '',
        };
    }

    /**
     * Billing periods across the term, for the term estimate.
     */
    private static function planPeriodCount(ServicePlan $plan, ?int $billingDays): int
    {
        if (!$billingDays || !$plan->start_date || !$plan->end_date) {
            return 0;
        }

        $days = (strtotime((string) $plan->end_date) - strtotime((string) $plan->start_date))
            / DAY_IN_SECONDS;

        return $days > 0 ? max(1, (int) round($days / $billingDays)) : 0;
    }

    /**
     * The term as the client reads it. The end date is the last
     * day of service, so it counts in full: Apr 1 to Oct 31 is
     * 7 mo, not the 6 a plain date diff gives.
     */
    private static function planTermLabel(ServicePlan $plan): string
    {
        if (!$plan->start_date || !$plan->end_date) {
            return '';
        }

        $diff = (new \DateTime((string) $plan->start_date))
            ->diff((new \DateTime((string) $plan->end_date))->modify('+1 day'));

        $months = $diff->y * 12 + $diff->m;
        if ($months >= 1) {
            return $months . ' mo';
        }

        return $diff->days . ' days';
    }

    // -- Send

    /**
     * Send the proposal to the client.
     *
     * Validates readiness, mints a public token if missing,
     * applies the admin signature when auto-sign is enabled,
     * advances status, logs activity, and dispatches the
     * proposal-sent notification.
     *
     * @return array{success: bool, message: string, url?: string}
     */
    public static function send(AbstractProposal $proposal): array
    {
        if (!$proposal->canSend() && !$proposal->canResend()) {
            return ['success' => false, 'message' => 'This proposal cannot be sent in its current status.'];
        }

        $refusal = self::sendRefusal(
            $proposal,
            'Cannot send: your Company Name is empty. Set it in Settings > Company; it appears on this document and its notifications.'
        );
        if ($refusal !== null) {
            return ['success' => false, 'message' => $refusal];
        }

        $client    = self::resolveClient($proposal->client_id);
        $recipient = self::resolveRecipient($proposal, $client);

        if (!$recipient || empty($recipient->email)) {
            return ['success' => false, 'message' => 'No email address found. Add an email to the contact or client.'];
        }

        $held = NotificationService::bounceRefusal($recipient);
        if ($held !== null) {
            return ['success' => false, 'message' => $held];
        }

        $isResend = $proposal->canResend();

        $promoRefusal = self::retakeReturnedPromo($proposal);
        if ($promoRefusal !== null) {
            return ['success' => false, 'message' => $promoRefusal];
        }

        if (!self::stampSent($proposal, $isResend)) {
            return ['success' => false, 'message' => 'Failed to update proposal.'];
        }

        $action = $isResend
            ? ProposalActivityLog::ACTION_RESENT
            : ProposalActivityLog::ACTION_SENT;

        ActivityLog::recordAdmin(
            $proposal,
            $action,
            self::sendDescription($action, $proposal, $recipient, $client),
            ['links' => self::proposalAndClientLinks($proposal, $client)]
        );

        $results = NotificationService::dispatch(
            slug:      'proposal-sent',
            recipient: $recipient,
            objects:   ['proposal' => $proposal, 'client' => $client],
            extraCtx:  ['proposal_link' => $proposal->publicUrl()]
        );

        return [
            'success' => true,
            'message' => self::sendMessage($isResend, $results),
            'url'     => $proposal->publicUrl(),
        ];
    }

    /**
     * Put a proposal before the client as sent with no email: for one
     * the client already has (handed over, posted, read out on site).
     * The invoice's Mark as Sent (InvoiceService::markSent()), for a
     * proposal. Everything a first send does to the record is done:
     * the same refusals, empty lines cleared, the link minted, the
     * preparer's signature frozen onto it, the status and the sent
     * date. Nothing goes out, so it asks for no email address, and
     * the link works for a business that shares it itself.
     *
     * A sent proposal has its own reminders (desiredSchedules()): the
     * follow-up and the expiry reminder are the client's, and they
     * start from here as they would from a send. markSentQuestion()
     * says so before the button is confirmed.
     *
     * @return array{success: bool, message: string, url?: string}
     */
    public static function markSent(AbstractProposal $proposal): array
    {
        if (!$proposal->canSend()) {
            return ['success' => false, 'message' => 'Only a proposal that has not been sent can be marked as sent.'];
        }

        $refusal = self::sendRefusal(
            $proposal,
            'Your Company Name is empty. Set it in Settings > Company; it appears on this document.'
        );
        if ($refusal !== null) {
            return ['success' => false, 'message' => $refusal];
        }

        if (!self::stampSent($proposal, false)) {
            return ['success' => false, 'message' => 'Failed to update proposal.'];
        }

        $client = self::resolveClient($proposal->client_id);

        ActivityLog::recordAdmin(
            $proposal,
            ProposalActivityLog::ACTION_MARKED_SENT,
            'Marked ' . ($proposal->reference_number ?? $proposal->id) . ' as sent for '
                . ($client->title ?? 'unknown client') . '; no email went out',
            ['links' => self::proposalAndClientLinks($proposal, $client)]
        );

        return [
            'success' => true,
            'message' => 'Marked as sent. No email went out.',
            'url'     => $proposal->publicUrl(),
        ];
    }

    /**
     * What the Mark as Sent confirm asks, and the consequence that
     * does reach the client: the follow-up and the expiry reminder a
     * sent proposal schedules, each named with its day where its
     * notifier has a channel to go out on. They are read off the
     * proposal as it would stand once marked, so the sentence and the
     * schedule cannot disagree.
     */
    public static function markSentQuestion(AbstractProposal $proposal): string
    {
        $ask = 'Mark ' . ($proposal->reference_number ?: 'this proposal') . ' as sent without emailing it? '
            . 'The client gets no message now; the link still works if you share it yourself.';

        $marked          = clone $proposal;
        $marked->status  = AbstractProposal::STATUS_SENT;
        $marked->sent_at = current_time('mysql');

        $names = ['proposal-followup' => 'a follow-up', 'proposal-expiring' => 'an expiry reminder'];
        $later = [];

        foreach ($marked->desiredSchedules() as $entry) {
            $slug = (string) ($entry['slug'] ?? '');

            if (isset($names[$slug]) && NotificationService::channelsForSlug($slug) !== []) {
                $later[] = $names[$slug] . ' on ' . FormatUtils::date(substr((string) $entry['scheduled_for'], 0, 10));
            }
        }

        return $later === []
            ? $ask
            : $ask . ' Its reminders still run: the client is sent ' . implode(' and ', $later) . ', unless the proposal is answered first.';
    }

    /**
     * Why a proposal cannot go before the client yet, for a send and
     * for Mark as Sent alike; null when it can. $noCompany is the
     * caller's sentence for a company with no name, since only a
     * send has notifications to speak of.
     */
    private static function sendRefusal(AbstractProposal $proposal, string $noCompany): ?string
    {
        // An expired proposal reaches the client with no way to
        // accept it, so it does not go out until the date moves.
        if ($proposal->isExpired()) {
            return 'This ' . strtolower($proposal->typeLabel()) . ' expired on '
                . FormatUtils::date((string) $proposal->expiry_date, 'F j, Y')
                . '. Choose a new expiry under Terms & Expiry, then send it.';
        }

        if ($proposal->isDraft()) {
            return 'Please link a client and preparer before sending.';
        }

        if (Settings::companyName() === '') {
            return $noCompany;
        }

        // A first send, or a send after revision, commits the plan's
        // terms; acceptance then applies them to the service the plan
        // is bound to, so the sender must be able to manage it. A
        // resend carries terms already committed.
        if ($proposal instanceof ServicePlan && $proposal->canSend() && class_exists(ServicePlanService::class)) {
            try {
                ServicePlanService::assertMayCommit($proposal);
            } catch (\InvalidArgumentException $e) {
                return $e->getMessage();
            }
        }

        return null;
    }

    /**
     * What sending writes on the proposal itself, whether or not a
     * message goes with it: empty lines cleared, the link minted, the
     * preparer's signature frozen on, the status and the sent date. A
     * resend clears the viewed date so the client's next visit is
     * tracked again. False when the save fails.
     */
    /**
     * A proposal declined or expired since it was last sent gave its
     * promo code's use back; going out again with the discount still on
     * it, it takes the use again, or the send says the code is used up
     * (PromoCodeService::retakeUsage()).
     */
    private static function retakeReturnedPromo(AbstractProposal $proposal): ?string
    {
        if (!class_exists(PromoCodeService::class)) {
            return null;
        }

        $left = max((string) ($proposal->rejected_at ?? ''), (string) ($proposal->expired_at ?? ''));
        if ($left === '' || $left <= (string) ($proposal->sent_at ?? '')) {
            return null;
        }

        return PromoCodeService::retakeUsage($proposal);
    }

    private static function stampSent(AbstractProposal $proposal, bool $isResend): bool
    {
        self::cleanEmptyLineItems($proposal->id);

        if (empty($proposal->public_token)) {
            $proposal->public_token = $proposal->generatePublicToken();
        }

        self::applyAutoSignature($proposal);

        $proposal->status = AbstractProposal::STATUS_SENT;
        if ($isResend) {
            // Reset so the next client view re-triggers tracking.
            $proposal->viewed_at = null;
        }
        $proposal->sent_at = current_time('mysql');

        return (bool) $proposal->save();
    }

    // -- Decline

    /**
     * Record a proposal as declined: the client's own answer on the
     * public page, or staff recording an answer that came some other
     * way (Mark as Declined). One path for both, so a proposal
     * declined either way is in the same state: the status, the day,
     * the reason where one was given, the promo code's use returned,
     * and a line in the log that says who declined it.
     *
     * The promo code's use was returned on expiry and never here, so
     * a code with a limit stayed spent on a proposal the client had
     * turned down (PromoCodeService::returnUsage() names rejection as
     * one of its callers). Telling the preparer is the public page's
     * own step: staff who record the answer already know it.
     *
     * @return array{success: bool, message: string}
     */
    public static function decline(AbstractProposal $proposal, string $reason, bool $byClient): array
    {
        if (!$proposal->canReject()) {
            return ['success' => false, 'message' => 'This proposal can no longer be declined.'];
        }

        $reason = trim($reason);

        $proposal->status        = AbstractProposal::STATUS_REJECTED;
        $proposal->rejected_at   = current_time('mysql');
        $proposal->reject_reason = $reason !== '' ? $reason : null;

        if (!$proposal->save()) {
            return ['success' => false, 'message' => 'Failed to update proposal.'];
        }

        // Promo codes are a paid module; the free build ships this
        // service without PromoCodeService.
        if (class_exists(PromoCodeService::class)) {
            PromoCodeService::returnUsage($proposal);
        }

        $client = self::resolveClient($proposal->client_id);
        $ref    = $proposal->reference_number ?? $proposal->id;
        $name   = $client->title ?? 'unknown client';
        $tail   = $reason !== '' ? ': ' . $reason : '';
        $links  = ['links' => self::proposalAndClientLinks($proposal, $client)];

        if ($byClient) {
            ActivityLog::recordClient(
                $proposal,
                ProposalActivityLog::ACTION_REJECTED,
                'Client declined ' . $ref . ' for ' . $name . $tail,
                $client->id ?? null,
                $links
            );
        } else {
            ActivityLog::recordAdmin(
                $proposal,
                ProposalActivityLog::ACTION_REJECTED,
                'Marked ' . $ref . ' as declined for ' . $name . $tail,
                $links
            );
        }

        return ['success' => true, 'message' => 'Marked as declined.'];
    }

    /**
     * Outcome sentence for the send panel. Naming the channels
     * turns a channel that was skipped for eligibility, or a
     * notifier switched off entirely, into something the admin can
     * see instead of a silent success.
     *
     * @param array{email?: bool, mms?: bool} $results
     */
    private static function sendMessage(bool $isResend, array $results): string
    {
        $verb     = $isResend ? 'resent' : 'sent';
        $channels = NotificationService::describeChannels($results);

        return $channels === ''
            ? 'Proposal marked as ' . $verb . ', but no message went out.'
            : 'Proposal ' . $verb . ' by ' . $channels . '.';
    }

    /**
     * Freeze the preparer's drawn signature onto an unsigned proposal at
     * send time when one exists. The snapshot is what the document shows
     * from then on, so later profile edits do not change an already-sent
     * proposal. The presence of a signature is the only condition.
     */
    private static function applyAutoSignature(AbstractProposal $proposal): void
    {
        if (!empty($proposal->admin_signature)) {
            return;
        }

        $preparedBy = $proposal->prepared_by ? (int) $proposal->prepared_by : null;
        $sig = UserSettings::signature($preparedBy);
        if ($sig !== '') {
            $proposal->admin_signature = $sig;
        }
    }

    private static function sendDescription(
        string $action,
        AbstractProposal $proposal,
        object $recipient,
        ?object $client
    ): string {
        $ref        = $proposal->reference_number ?? $proposal->id;
        $email      = $recipient->email ?? 'client';
        $clientName = $client->title ?? 'unknown client';
        return ucfirst($action) . ' ' . $ref . ' to ' . $email . ' for ' . $clientName;
    }

    // -- Totals

    /**
     * Recompute proposal totals from selected line items.
     * Uses CalculationUtils for math shared with invoices.
     */
    public static function recomputeTotals(AbstractProposal $proposal): void
    {
        $repo     = new ProposalLineItemRepository();
        $allItems = $proposal->id ? $repo->findByProposal($proposal->id) : [];
        // A removed change-order line is struck and excluded, so an
        // addendum's stored total is its new agreement total.
        $items    = array_filter($allItems, fn($i) => $i->isSelected() && !$i->isRemoved());

        // A draft takes up its named rate's percentage of today
        // before the totals are computed at it.
        DocumentTax::follow($proposal);

        $totals = CalculationUtils::computeDocumentTotals(
            lineItems:         DocumentTax::lines($items),
            discountAmount:    (float) ($proposal->discount_amount ?? 0),
            discountIsPercent: (bool) ($proposal->discount_is_percent ?? false),
            taxRate:           DocumentTax::rateOf($proposal)
        );

        // Each counted line takes its rate, the amount it was taxed
        // on and its share of the tax; an unselected option or a
        // struck line is charged nothing.
        DocumentTax::settle($proposal, $allItems, $totals['lines']);

        $proposal->subtotal   = $totals['subtotal'];
        $proposal->tax_amount = $totals['tax_amount'];
        $proposal->total      = $totals['total'];

        $proposal->save();
    }

    // -- Acceptance

    /**
     * Finalize an accepted proposal: stamp the signature, recompute
     * and lock totals, advance to accepted, notify the admin and
     * client, and create the invoice(s) and any deposit. Page
     * rendering and the acceptance activity-log entry stay with the
     * caller, since the public typed path and the in-person drawn path
     * differ there.
     *
     * $signatureData carries any of these keys; absent keys are left
     * untouched: client_signature, client_signed_at, client_signed_ip,
     * client_signed_ua, client_printed_name.
     *
     * setupInvoice is a service plan's setup fee, already marked
     * sent and due now; null for every other type and for a plan
     * with no fee.
     *
     * @param array<string, mixed> $signatureData
     * @return array{
     *     proposal: AbstractProposal,
     *     fullInvoice: object|null,
     *     depositInvoice: object|null,
     *     setupInvoice: object|null,
     *     immediate: bool,
     *     depositStatusLine: string
     * }
     */
    public static function finalizeAcceptance(
        AbstractProposal $proposal,
        array $signatureData = []
    ): array {
        // One acceptance of a proposal. Two at once, a double press of
        // Accept on the client's link or a second sign-in, each read the
        // proposal open and each raised the invoices, so the client was
        // billed twice (pass 5 of the security review). The second now
        // waits, finds the proposal accepted and raises nothing.
        $lock = 'proposal_accept_' . (int) $proposal->id;
        if (!Lock::acquire($lock, 60, 15)) {
            throw new \RuntimeException('This proposal is being accepted somewhere else. Try again in a moment.');
        }

        try {
            $fresh = AbstractProposal::resolveById((int) $proposal->id) ?? $proposal;
            if ($fresh->status === AbstractProposal::STATUS_ACCEPTED) {
                return self::acceptedAlready($fresh);
            }

            return self::acceptHeld($fresh, $signatureData);
        } finally {
            Lock::release($lock);
        }
    }

    /**
     * What a second acceptance answers: nothing raised, and the money
     * the first made due at signing while it is still owing, so the
     * page sends the client to it as the first press would have.
     */
    private static function acceptedAlready(AbstractProposal $proposal): array
    {
        $deposit = self::payableSetupInvoice(Invoice::find((int) ($proposal->deposit_invoice_id ?? 0)));
        $setup   = self::payableSetupInvoice(Invoice::find((int) ($proposal->setup_invoice_id ?? 0)));

        return [
            'proposal'          => $proposal,
            'fullInvoice'       => null,
            'depositInvoice'    => $deposit,
            'setupInvoice'      => $setup,
            'immediate'         => $deposit !== null && in_array((string) ($proposal->deposit_due ?? ''), ['', 'immediately'], true),
            'depositStatusLine' => '',
            'already'           => true,
        ];
    }

    /**
     * finalizeAcceptance(), under its lock. The signature, the accepted
     * status and the invoices the proposal raises land together or not
     * at all, and the client and the owner are told once they have:
     * an email cannot be taken back. Until the review of 20 November
     * 2026 the proposal was saved as accepted before its invoices were
     * made, so a failure there left an accepted proposal with nothing
     * to bill. Both callers show a RuntimeException's message, so every
     * failure arrives as one.
     */
    private static function acceptHeld(AbstractProposal $proposal, array $signatureData): array
    {
        try {
            $raised = Transaction::run(static fn (): array => self::raiseAcceptance($proposal, $signatureData));
        } catch (\RuntimeException | \InvalidArgumentException $e) {
            Log::debug('[ProposalService] Acceptance of proposal ' . (int) $proposal->id . ' was rolled back: ' . $e->getMessage());
            throw new \RuntimeException($e->getMessage(), 0, $e);
        } catch (\Throwable $e) {
            Log::debug('[ProposalService] Acceptance of proposal ' . (int) $proposal->id . ' was rolled back: ' . $e->getMessage());
            throw new \RuntimeException(self::ACCEPT_FAILED, 0, $e);
        }

        self::announceAcceptance($raised);

        return array_diff_key($raised, array_flip(['client', 'paymentCta', 'creditStatusLine', 'outcome']));
    }

    /**
     * The writes of an acceptance, inside acceptHeld()'s transaction:
     * the signature with the totals, the accepted status, and the
     * invoices the proposal raises.
     *
     * @return array<string, mixed>
     */
    private static function raiseAcceptance(AbstractProposal $proposal, array $signatureData): array
    {
        foreach ([
            'client_signature',
            'client_signed_at',
            'client_signed_ip',
            'client_signed_ua',
            'client_printed_name',
        ] as $field) {
            if (array_key_exists($field, $signatureData)) {
                $proposal->$field = $signatureData[$field];
            }
        }

        self::recomputeTotals($proposal);

        $proposal = AbstractProposal::resolveById($proposal->id) ?? $proposal;

        // The admin preview signs drafts the send never reached. The
        // confirmation's signed copy is the public page, so the token
        // the send would have minted is minted here instead.
        if (empty($proposal->public_token)) {
            $proposal->public_token = $proposal->generatePublicToken();
        }

        $proposal->status      = AbstractProposal::STATUS_ACCEPTED;
        $proposal->accepted_at = current_time('mysql');
        if (!$proposal->save()) {
            throw new \RuntimeException(self::ACCEPT_FAILED);
        }

        $client = self::resolveClient($proposal->client_id);

        return ['proposal' => $proposal, 'client' => $client] + self::createAcceptanceInvoices($proposal, $client);
    }

    /**
     * Record a signature captured in person and accept the proposal.
     *
     * The one in-person acceptance path. With an anchor visit (the
     * field path), the proposal must belong to the client of that
     * visit's service, so a visit someone holds cannot be used to sign
     * another client's proposal, and it must be one the client's own
     * page would take (canAccept(): sent or viewed, not expired), so a
     * revised proposal, edited since it went out, is never signed in
     * the field. The admin preview passes none, since a core user
     * already opens every proposal and decides for themselves.
     *
     * $mode 'type' takes the typed name as the signature itself, with
     * no printed name; anything else is the drawn pad, a PNG data URI
     * with the printed name beside it.
     *
     * Returns finalizeAcceptance()'s result unchanged, so the caller
     * can offer payment on whatever falls due at signing.
     *
     * @throws \InvalidArgumentException With a message fit for the user.
     * @return array{
     *     proposal: AbstractProposal,
     *     fullInvoice: object|null,
     *     depositInvoice: object|null,
     *     setupInvoice: object|null,
     *     immediate: bool,
     *     depositStatusLine: string
     * }
     */
    public static function signInPerson(
        AbstractProposal $proposal,
        ?ServiceVisit $anchor,
        string $mode,
        string $signature,
        string $printedName = ''
    ): array {
        if (!$proposal->client_id) {
            throw new \InvalidArgumentException('Link a client before recording a signature.');
        }

        // A type that takes no signature takes none here either: the
        // edit page offers no signature on an estimate and the field path
        // refuses one, while this path stamped an estimate accepted,
        // invoiced it and mailed the client a signed copy (security pass
        // 5, R11 G1-3).
        if (!$proposal->requiresSignature()) {
            throw new \InvalidArgumentException('This proposal does not take a signature.');
        }

        if ($anchor !== null) {
            $service = $anchor->service();
            if (!$service || (int) $service->client_id !== (int) $proposal->client_id) {
                throw new \InvalidArgumentException('This proposal is not for the client on this visit.');
            }
        }

        if (
            in_array($proposal->status, [
                AbstractProposal::STATUS_ACCEPTED,
                AbstractProposal::STATUS_REJECTED,
            ], true)
            || $proposal->isExpired()
        ) {
            throw new \InvalidArgumentException('This proposal can no longer be signed.');
        }

        if ($anchor !== null && !$proposal->canAccept()) {
            throw new \InvalidArgumentException(
                'This proposal is being updated and must be sent again before it can be signed.'
            );
        }

        // The admin path signs drafts and revisions too, which commits
        // terms no send has checked: the signer must be able to
        // manage the service the plan is bound to. A plan the client
        // could accept online carries terms its sender committed.
        if (
            $anchor === null
            && $proposal instanceof ServicePlan
            && !$proposal->canAccept()
            && class_exists(ServicePlanService::class)
        ) {
            ServicePlanService::assertMayCommit($proposal);
        }

        if ($mode === 'type') {
            if ($signature === '') {
                throw new \InvalidArgumentException('Enter a name to sign.');
            }

            // A typed name is a name, as on the client's own page: the
            // document draws a stored value that starts with data: as the
            // signature image, so a scheme here put a picture the client
            // never drew on the signed copy, with none of the draw mode's
            // checks (security pass 5, R12 3).
            if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $signature) || mb_strlen($signature) > self::TYPED_SIGNATURE_MAX) {
                throw new \InvalidArgumentException('Enter the signer\'s name as the signature, up to ' . self::TYPED_SIGNATURE_MAX . ' characters.');
            }
            $printedName = '';
        } else {
            // Residential signers print their own name; commercial signers
            // accept as the company's authorized signatory, so the printed
            // name is optional in that case.
            $client       = self::resolveClient($proposal->client_id);
            $isCommercial = $client && ($client->type ?? '') === 'commercial';
            if (!$isCommercial && $printedName === '') {
                throw new \InvalidArgumentException('Enter the signer name.');
            }

            self::validateInPersonSignature($signature);
        }

        try {
            $result = self::finalizeAcceptance($proposal, [
                'client_signature'    => $signature,
                'client_printed_name' => $printedName,
                'client_signed_at'    => current_time('mysql'),
                'client_signed_ip'    => ClientIp::get() ?? '',
                'client_signed_ua'    => ConsentEvidence::currentAgent(),
            ]);
        } catch (\RuntimeException $e) {
            throw new \InvalidArgumentException($e->getMessage());
        }
        $proposal = $result['proposal'];

        if (!empty($result['already'])) {
            throw new \InvalidArgumentException('This proposal is accepted already.');
        }

        $client     = self::resolveClient($proposal->client_id);
        $ref        = $proposal->reference_number ?? $proposal->id;
        $clientName = $client->title ?? 'unknown client';

        // recordAdmin stamps the current user, so the facilitating
        // user is captured for audit.
        ActivityLog::recordAdmin(
            $proposal,
            ProposalActivityLog::ACTION_ACCEPTED,
            'Recorded in-person signature on ' . $ref . ' for ' . $clientName,
            ['links' => self::proposalAndClientLinks($proposal, $client)]
        );

        return $result;
    }

    /**
     * Require a well-formed, size-capped PNG data URI.
     */
    private static function validateInPersonSignature(string $signature): void
    {
        if ($signature === '') {
            throw new \InvalidArgumentException('Please capture a signature before recording it.');
        }

        if (strncmp($signature, self::PNG_PREFIX, strlen(self::PNG_PREFIX)) !== 0) {
            throw new \InvalidArgumentException('The signature image is not in a supported format.');
        }

        if (strlen($signature) > self::MAX_SIGNATURE_BYTES) {
            throw new \InvalidArgumentException('The signature image is too large.');
        }

        $base64 = substr($signature, strlen(self::PNG_PREFIX));
        if ($base64 === '' || base64_decode($base64, true) === false) {
            throw new \InvalidArgumentException('The signature image could not be read.');
        }
    }

    /**
     * Fire the single admin notice for an acceptance, driven by the
     * billing outcome so originals and addendums share one mapping:
     *   - 'review': a one-time invoice was created and held -> the
     *     review notifier, with a link to send it and a job CTA.
     *   - 'credit': a credit was issued -> silent here, because the
     *     credit sends its own owner notice.
     *   - 'plan':   a service plan provisioned -> the activated
     *     notifier naming the service, source, first bill, and
     *     visits. Neither review (the source is a live template)
     *     nor fyi.
     *   - 'fyi':    recurring template or record-only -> the generic
     *     accept notice.
     *
     * @param array{invoice: object, admin_notice?: string, review_invoice?: object, credit_amount?: float, plan_result?: array} $outcome
     */
    private static function dispatchAcceptanceAdminNotice(
        AbstractProposal $proposal,
        ?object $client,
        array $outcome
    ): void {
        $notice = $outcome['admin_notice'] ?? 'fyi';

        $admin = self::resolveAdminRecipient($proposal);
        if (!$admin) {
            return;
        }

        if ($notice === 'plan') {
            $result  = $outcome['plan_result'] ?? [];
            $service = $result['service'] ?? null;
            $source  = $result['source'] ?? null;

            NotificationService::dispatch(
                slug:      'service-plan-activated',
                recipient: $admin,
                objects:   array_filter([
                    'proposal' => $proposal,
                    'client'   => $client,
                    'invoice'  => $source ?: ($outcome['invoice'] ?? null),
                    'service'  => $service,
                ]),
                extraCtx:  self::planActivatedContext($result, $source)
            );
            return;
        }

        if ($notice === 'review') {
            $invoice              = $outcome['review_invoice'] ?? $outcome['invoice'];
            [$jobLink, $jobLabel] = self::acceptanceJobCta($proposal);

            NotificationService::dispatch(
                slug:      'invoice-ready-review',
                recipient: $admin,
                objects:   [
                    'proposal' => $proposal,
                    'client'   => $client,
                    'invoice'  => $invoice,
                ],
                extraCtx:  [
                    'job_cta_link'  => $jobLink,
                    'job_cta_label' => $jobLabel,
                ]
            );
            return;
        }

        if ($notice === 'credit') {
            return;
        }

        // The fyi outcomes amend an existing invoice rather than
        // raising one, so the notice names that invoice instead of
        // asking for a review it does not need.
        NotificationService::dispatch(
            slug:      'proposal-accepted',
            recipient: $admin,
            objects:   [
                'proposal' => $proposal,
                'client'   => $client,
                'invoice'  => $outcome['invoice'],
            ]
        );
    }

    /**
     * Precomputed lines for the service-plan-activated notifier,
     * following the deposit_cta convention: each renders empty when
     * it does not apply, so one template covers every shape.
     *
     * @return array<string,string>
     */
    private static function planActivatedContext(array $result, ?object $source): array
    {
        $visits = (int) ($result['visits'] ?? 0);
        $setup  = $result['setup_invoice'] ?? null;

        $firstBillLine = '';
        if ($source && !empty($source->next_generation_date)) {
            $firstBillLine = 'First recurring invoice on '
                . FormatUtils::date((string) $source->next_generation_date, 'F j, Y') . '.';
        }

        return [
            'plan_first_bill_line' => $firstBillLine,
            'plan_visits_line'     => $visits > 0
                ? $visits . ' visits are on the schedule.'
                : '',
            'plan_setup_fee_line'  => $setup
                ? self::planSetupFeeLine($setup)
                : '',
        ];
    }

    /**
     * The activated notice's setup fee line. A fee raised at
     * acceptance went to the client with the signed copy; one
     * raised later, at a held plan's resolve, waits for review.
     */
    private static function planSetupFeeLine(object $setup): string
    {
        $ref = $setup->reference_number ?: ('#' . $setup->id);

        return ($setup->status ?? '') === Invoice::STATUS_UNSENT
            ? 'A setup fee invoice (' . $ref . ') is held for review.'
            : 'The setup fee invoice (' . $ref . ') went to the client with the signed copy.';
    }

    /**
     * Adaptive job call-to-action for the review notifier. Links the
     * chain's existing job when there is one, otherwise points at the
     * original proposal where a job can be created.
     *
     * @return array{0: string, 1: string} [url, label]
     */
    private static function acceptanceJobCta(AbstractProposal $proposal): array
    {
        $original = $proposal->isAddendum()
            ? (AbstractProposal::resolveById((int) $proposal->parent_id) ?? $proposal)
            : $proposal;

        // A plan has no Create Job button; its next step is the
        // provisioning banner on the plan itself.
        if ($original instanceof ServicePlan) {
            return [$original->adminEditUrl(), 'Resolve provisioning on the plan'];
        }

        $jobUrl = self::chainJobUrl($original);
        if ($jobUrl !== null) {
            return [$jobUrl, 'View the job'];
        }

        return [$original->adminEditUrl() . '#tssg-create-job-btn', 'Create a job from the proposal'];
    }

    /**
     * Admin URL of the first job created from any proposal in the
     * chain, or null when none exists yet. The jobs table is shared
     * across project and service types; the row is re-resolved to its
     * concrete type to build the right page link.
     */
    private static function chainJobUrl(AbstractProposal $original): ?string
    {
        $ids = [(int) $original->id];
        foreach ($original->addendums() as $addendum) {
            $ids[] = (int) $addendum->id;
        }

        $repo = new \TSSG\Works\Crm\Repository\ProjectRepository();
        foreach (array_unique($ids) as $proposalId) {
            foreach ($repo->findByProposal($proposalId) as $row) {
                $job = \TSSG\Works\Crm\Model\AbstractJob::resolveById((int) $row->id);
                if ($job) {
                    return admin_url(
                        'admin.php?page=tssg-job-' . $job->type . '&id=' . $job->id
                    );
                }
            }
        }

        return null;
    }

    /**
     * Create the invoice(s) for an accepted proposal plus any deposit
     * invoice, and work out the one confirmation the client is sent,
     * which folds in the deposit's pay link and due note;
     * announceAcceptance() sends it once these writes have committed.
     * The deposit invoice is created without its own email. A service
     * plan's setup fee rides the same confirmation slots: plans carry
     * no deposit, so the two never compete. An invoice that did not
     * save throws, so the acceptance around it is rolled back rather
     * than announced. Rendering is left to the caller.
     *
     * @return array{
     *     fullInvoice: object|null,
     *     depositInvoice: object|null,
     *     setupInvoice: object|null,
     *     immediate: bool,
     *     depositStatusLine: string,
     *     paymentCta: RawHtml|string,
     *     creditStatusLine: string,
     *     outcome: array
     * }
     */
    private static function createAcceptanceInvoices(
        AbstractProposal $proposal,
        ?object $client
    ): array {
        if ($proposal->isAddendum()) {
            $outcome = InvoiceCreationService::handleChangeOrder($proposal);
        } elseif ($proposal instanceof ServicePlan) {
            // A plan provisions the service, the visit grid, and the
            // recurring stream in the same step, with the collision
            // re-check running before any invoice is raised so an
            // attach never leaves a redundant orphan. A build without
            // the module (the free build) cannot accept one at all.
            if (!class_exists(ServicePlanService::class)) {
                throw new \RuntimeException('Service plans are not available in this edition.');
            }

            $outcome = ServicePlanService::acceptancePipeline($proposal, $client);
        } else {
            $invoice = InvoiceCreationService::createFromProposal($proposal);
            if (empty($invoice->id)) {
                throw new \RuntimeException(self::ACCEPT_FAILED);
            }

            $outcome = [
                'invoice'        => $invoice,
                'admin_notice'   => 'review',
                'review_invoice' => $invoice,
            ];
        }

        $fullInvoice = $outcome['invoice'];

        // A type declaring no deposit modes never raises a deposit
        // invoice, whatever a stray column value says.
        $depositAmount  = !empty($proposal->depositModes())
            ? (float) ($proposal->deposit_amount ?? 0)
            : 0.0;
        $depositInvoice = null;
        $immediate      = false;

        if ($depositAmount > 0) {
            $actualDeposit = $proposal->deposit_is_percent
                ? round((float) ($fullInvoice->total ?? 0) * ($depositAmount / 100), 2)
                : $depositAmount;

            if ($actualDeposit > 0) {
                // No separate invoice email -- the confirmation below
                // carries the deposit details and pay link.
                $depositInvoice = InvoiceCreationService::createDepositInvoice(
                    $fullInvoice,
                    $proposal,
                    notify: false
                );

                $proposal->deposit_invoice_id = $depositInvoice->id;
                if (empty($depositInvoice->id) || !$proposal->save()) {
                    throw new \RuntimeException(self::ACCEPT_FAILED);
                }

                $immediate = in_array(
                    (string) ($proposal->deposit_due ?? ''),
                    ['', 'immediately'],
                    true
                );
            }
        }

        // A plan's setup fee is due at signing. Its pay link takes the
        // deposit's place in the confirmation, through the same tags,
        // so installed message bodies carry it unchanged.
        $setupInvoice = self::payableSetupInvoice($outcome['setup_invoice'] ?? null);

        $depositStatusLine = $setupInvoice
            ? self::setupFeeStatusLine($setupInvoice)
            : self::depositStatusLine($proposal, $depositInvoice);
        $paymentCta = $setupInvoice
            ? self::setupFeeCta($setupInvoice)
            : self::depositCta($proposal, $depositInvoice);

        return [
            'fullInvoice'       => $fullInvoice,
            'depositInvoice'    => $depositInvoice,
            'setupInvoice'      => $setupInvoice,
            'immediate'         => $immediate,
            'depositStatusLine' => $depositStatusLine,
            'paymentCta'        => $paymentCta,
            'creditStatusLine'  => self::clientCreditStatusLine($outcome),
            'outcome'           => $outcome,
        ];
    }

    /**
     * The client's confirmation and the owner's notice of an
     * acceptance whose writes have committed (acceptHeld()).
     *
     * @param array{proposal: AbstractProposal, client: ?object, depositStatusLine: string, paymentCta: RawHtml|string, creditStatusLine: string, outcome: array} $raised
     */
    private static function announceAcceptance(array $raised): void
    {
        $proposal = $raised['proposal'];
        $client   = $raised['client'];

        if ($client) {
            // The public link renders the accepted document with both
            // signatures, so it is the signed copy. It goes out on
            // every acceptance, deposit or not, public or in person.
            NotificationService::dispatch(
                slug:      'proposal-confirmation',
                recipient: $client,
                objects:   [
                    'proposal' => $proposal,
                    'client'   => $client,
                ],
                extraCtx:  [
                    'proposal_link'       => $proposal->publicUrl(),
                    'deposit_status_line' => $raised['depositStatusLine'],
                    'deposit_cta'         => $raised['paymentCta'],
                    'credit_status_line'  => $raised['creditStatusLine'],
                ]
            );
        }

        self::dispatchAcceptanceAdminNotice($proposal, $client, $raised['outcome']);
    }

    /**
     * The setup fee invoice, or a deposit, when the client can pay
     * it now: sent and still owing. An unsent one is held for the
     * operator's review (a legacy held plan raises it that way at
     * resolve), so it is not advertised. Null otherwise, which leaves
     * the confirmation and the page exactly as they were.
     */
    public static function payableSetupInvoice(?object $invoice): ?Invoice
    {
        if (
            !$invoice instanceof Invoice
            || $invoice->isDeleted()
            || $invoice->status === Invoice::STATUS_UNSENT
            || !$invoice->canRecordPayment()
            || (float) ($invoice->balance_due ?? 0) <= 0
        ) {
            return null;
        }

        return $invoice;
    }

    /**
     * Recipient for the internal admin notifications fired from the
     * public page and the in-person path. The preparing user owns
     * the proposal, so they hear about it first; the site owner is
     * the fallback when no preparer is recorded.
     *
     * WpUserRecipient rather than the WP_User itself: it runs the
     * CRM profile override before the WordPress account for name and
     * email, and it is the only shape that resolves a phone at all,
     * so these notices can go by text like any other.
     */
    public static function resolveAdminRecipient(
        AbstractProposal $proposal
    ): ?WpUserRecipient {
        $preparer = (int) ($proposal->prepared_by ?? 0);

        if ($preparer > 0 && get_userdata($preparer)) {
            return WpUserRecipient::resolveById($preparer);
        }

        return NotificationService::adminRecipient();
    }

    /**
     * One-sentence deposit status for the acceptance confirmation.
     * Empty when there is no deposit so the notifier drops it cleanly.
     * Plain text with the raw URL; the MMS body carries it as is.
     */
    private static function depositStatusLine(
        AbstractProposal $proposal,
        ?object $depositInvoice = null
    ): string {
        if ((float) ($proposal->deposit_amount ?? 0) <= 0 || !$depositInvoice) {
            return '';
        }

        return self::depositDueSentence($proposal)
            . ' You can review and pay it here: '
            . $depositInvoice->publicUrl();
    }

    /**
     * Email block for the deposit call to action: the due sentence
     * plus a Pay Deposit button. Empty when there is no deposit.
     */
    private static function depositCta(
        AbstractProposal $proposal,
        ?object $depositInvoice = null
    ): RawHtml|string {
        if ((float) ($proposal->deposit_amount ?? 0) <= 0 || !$depositInvoice) {
            return '';
        }

        return RawHtml::from(
            '<p>' . self::depositDueSentence($proposal) . '</p>'
            . NotifierHtml::button(
                $depositInvoice->publicUrl(),
                'Pay deposit',
                'money'
            )
        );
    }

    private static function depositDueSentence(AbstractProposal $proposal): string
    {
        $days = self::depositDueDays($proposal);

        $when = $days !== null
            ? 'is due within ' . $days . ' days'
            : 'is due upon receipt';

        return 'Your deposit invoice is ready and ' . $when . '.';
    }

    /**
     * Net-term days for the deposit, or null when it falls due on
     * acceptance. Each caller phrases it for its own context: the
     * document is read before acceptance, the confirmation after.
     */
    private static function depositDueDays(AbstractProposal $proposal): ?int
    {
        return match ((string) ($proposal->deposit_due ?? '')) {
            'net3'  => 3,
            'net7'  => 7,
            'net14' => 14,
            default => null,
        };
    }

    /**
     * The setup fee sentence for the acceptance confirmation. The
     * amount is the invoice's own balance, so tax is in it.
     */
    private static function setupFeeDueSentence(Invoice $invoice): string
    {
        return 'Your setup fee invoice ('
            . FormatUtils::currency((float) $invoice->balance_due, $invoice->effectiveCurrency())
            . ') is ready and is due upon receipt.';
    }

    /** Plain text with the raw URL; the MMS body carries it as is. */
    private static function setupFeeStatusLine(Invoice $invoice): string
    {
        return self::setupFeeDueSentence($invoice)
            . ' You can review and pay it here: '
            . $invoice->publicUrl();
    }

    /** Email block: the due sentence plus a Pay setup fee button. */
    private static function setupFeeCta(Invoice $invoice): RawHtml
    {
        return RawHtml::from(
            '<p>' . esc_html(self::setupFeeDueSentence($invoice)) . '</p>'
            . NotifierHtml::button(
                $invoice->publicUrl(),
                'Pay setup fee',
                'money'
            )
        );
    }

    /**
     * Client-facing credit sentence for the acceptance confirmation.
     * Empty unless a scope reduction left an overpayment. Refund is
     * offered first; keeping the credit on file is the alternative.
     * The self-service path is named only when client refunds are
     * enabled, otherwise the client is asked to reply.
     *
     * @param array{invoice?: object, credit_amount?: float} $outcome
     */
    private static function clientCreditStatusLine(array $outcome): string
    {
        $amount = (float) ($outcome['credit_amount'] ?? 0);
        if ($amount <= 0) {
            return '';
        }

        $invoice   = $outcome['invoice'] ?? null;
        $currency  = $invoice ? $invoice->effectiveCurrency() : null;
        $formatted = FormatUtils::currency($amount, $currency);

        if ($invoice && Settings::bool(SettingKeys::CLIENT_REFUND_ENABLED, false)) {
            return 'Because the agreed scope went down, you have overpaid by '
                . $formatted . '. We will gladly refund it, or keep it on file '
                . 'as a credit toward future work -- let us know here: '
                . $invoice->publicUrl();
        }

        return 'Because the agreed scope went down, you have overpaid by '
            . $formatted . '. We will gladly refund it, or keep it on file as a '
            . 'credit toward future work -- just reply to let us know.';
    }

    /**
     * Display name to prefill the signer field with. Residential
     * clients sign under their own name; commercial clients sign as an
     * authorized signatory. Empty when no client is linked.
     */
    public static function signerName(?object $client): string
    {
        if (!$client) {
            return '';
        }

        if (($client->type ?? '') === 'residential') {
            $name = trim(($client->first_name ?? '') . ' ' . ($client->last_name ?? ''));
            return $name !== '' ? $name : (string) ($client->title ?? '');
        }

        return 'Authorized Signatory';
    }

    // -- Addendum

    /**
     * Create a change order (addendum) for a proposal.
     *
     * Walks up to the root if $parent is already an
     * addendum, validates the parent is accepted or
     * rejected, optionally returns a pending-confirm shape
     * when an in-progress addendum already exists,
     * increments the version, copies non-line-item fields,
     * and writes activity log entries on both records.
     *
     * Returns one of two shapes:
     *
     *   When $force = false and a pending addendum exists:
     *   {
     *       needs_confirm:  true,
     *       draft_ref:      string,
     *       draft_status:   string,
     *       draft_edit_url: string,
     *       message:        string,
     *   }
     *
     *   When a new addendum is created:
     *   {
     *       needs_confirm: false,
     *       addendum:      AbstractProposal,
     *       id:            int,
     *       version:       int,
     *       edit_url:      string,
     *       message:       string,
     *   }
     *
     * @throws \RuntimeException when the parent is in a state
     *     that cannot accept an addendum, or persistence
     *     fails.
     */
    public static function createAddendum(
        AbstractProposal $parent,
        bool $force = false,
        bool $recurringConfirmed = false,
        ?bool $carryFlatDiscount = null
    ): array {
        if ($parent->isAddendum()) {
            $root = AbstractProposal::resolveById($parent->parent_id);
            if (!$root) {
                throw new \RuntimeException('Original proposal not found.');
            }
            $parent = $root;
        }

        if (!in_array($parent->status, [
            AbstractProposal::STATUS_ACCEPTED,
            AbstractProposal::STATUS_REJECTED,
        ], true)) {
            throw new \RuntimeException(
                'Addendums can only be created for accepted or rejected proposals.'
            );
        }

        if (!$force) {
            $pending = self::findPendingAddendum($parent);
            if ($pending) {
                return self::pendingConfirmShape($pending);
            }
        }

        // A change order against an agreement whose main invoice is a
        // recurring source becomes part of that recurring bill. Ask
        // permanent-vs-one-time before writing any draft. Resuming an
        // existing draft (handled above) bypasses this; it only gates
        // fresh creation, independent of force.
        if (!$recurringConfirmed) {
            $main = InvoiceCreationService::findMainInvoice($parent);
            if ($main && $main->isRecurring()) {
                return self::recurringDecisionShape();
            }
        }

        // A percentage discount is a rate: it rescales with whatever the
        // agreement becomes, so it carries without asking. A flat
        // discount is a fixed sum negotiated against the original bill,
        // and nothing about a resized agreement says it still applies,
        // so the owner decides before any draft is written.
        if (self::hasFlatDiscount($parent) && $carryFlatDiscount === null) {
            return self::flatDiscountDecisionShape($parent);
        }

        $addendum = self::createAddendumRecord($parent, (bool) $carryFlatDiscount);

        if (!$addendum->save()) {
            throw new \RuntimeException('Failed to create addendum.');
        }

        self::seedCarriedItems($parent, $addendum);
        self::logAddendumCreation($parent, $addendum);

        return [
            'needs_confirm' => false,
            'addendum'      => $addendum,
            'id'            => $addendum->id,
            'version'       => $addendum->version,
            'edit_url'      => self::addendumEditUrl($addendum),
            'message'       => 'Change order created.',
        ];
    }

    /**
     * First draft / revised addendum below $parent, or null.
     */
    private static function findPendingAddendum(AbstractProposal $parent): ?AbstractProposal
    {
        $repo = $parent::repo();
        if (!$repo) {
            return null;
        }

        foreach ($repo->findByParent($parent->id) as $addendum) {
            if (in_array($addendum->status, [
                AbstractProposal::STATUS_DRAFT,
                AbstractProposal::STATUS_REVISED,
            ], true)) {
                return $addendum;
            }
        }
        return null;
    }

    /**
     * Shape returned when force=false and an in-progress
     * addendum already exists.
     */
    private static function pendingConfirmShape(AbstractProposal $pending): array
    {
        $ref   = $pending->reference_number ?? ('v' . $pending->version);
        $state = $pending->status === AbstractProposal::STATUS_REVISED ? 'revised' : 'draft';

        return [
            'needs_confirm'  => true,
            'draft_ref'      => $ref,
            'draft_status'   => $state,
            'draft_edit_url' => self::addendumEditUrl($pending),
            'message'        => 'A ' . $state . ' change order (' . $ref . ') already exists.',
        ];
    }

    /**
     * Shape returned when a change order is being created against an
     * agreement whose main invoice is a recurring source. The caller
     * asks the admin permanent-vs-one-time before any draft exists;
     * "permanent" re-calls createAddendum with the decision confirmed,
     * "one-time" diverts to createStandaloneFrom.
     */
    private static function recurringDecisionShape(): array
    {
        return [
            'needs_recurring_decision' => true,
            'message'                  => 'This agreement bills on a recurring schedule.',
        ];
    }

    /** A fixed-sum discount, as opposed to a rate that rescales itself. */
    private static function hasFlatDiscount(AbstractProposal $proposal): bool
    {
        return !((bool) ($proposal->discount_is_percent ?? false))
            && (float) ($proposal->discount_amount ?? 0) > 0;
    }

    /**
     * Shape returned when the agreement carries a flat discount. The
     * caller asks whether it survives onto the new agreement before any
     * draft exists; either answer re-calls createAddendum with the
     * decision made.
     */
    private static function flatDiscountDecisionShape(AbstractProposal $parent): array
    {
        return [
            'needs_discount_decision' => true,
            'discount_formatted'      => FormatUtils::currency(
                (float) ($parent->discount_amount ?? 0),
                $parent->effectiveCurrency()
            ),
            'message' => 'This agreement carries a flat discount.',
        ];
    }

    /**
     * Create a fresh standalone proposal from an original, used when
     * a change order against a recurring agreement is declared a
     * one-time charge instead. Same type and client as the original,
     * with currency / tax / terms carried over; no line items, no
     * deposit, and no parent link -- it is a new original, not an
     * addendum, so it generates its own one-time invoice on
     * acceptance and never touches the recurring agreement.
     *
     * @return array{id:int, edit_url:string, message:string}
     * @throws \RuntimeException when persistence fails.
     */
    public static function createStandaloneFrom(AbstractProposal $original): array
    {
        if ($original->isAddendum()) {
            $root = AbstractProposal::resolveById($original->parent_id);
            if ($root) {
                $original = $root;
            }
        }

        $class    = get_class($original);
        $proposal = new $class();

        $proposal->title          = ($original->title ?? 'Untitled') . ' - Additional Work';
        $proposal->client_id      = $original->client_id;
        $proposal->contact_id     = $original->contact_id;
        $proposal->prepared_by    = get_current_user_id();
        $proposal->description    = $original->description;
        $proposal->tax_rate       = $original->tax_rate;
        $proposal->tax_rate_ref   = $original->tax_rate_ref;
        $proposal->currency       = $original->currency;
        $proposal->terms_override = $original->terms_override;
        $proposal->status         = AbstractProposal::STATUS_DRAFT;
        $proposal->draft          = 1;

        if (!$proposal->save()) {
            throw new \RuntimeException('Failed to create standalone proposal.');
        }

        return [
            'id'       => $proposal->id,
            'edit_url' => $proposal->adminEditUrl(),
            'message'  => 'Standalone proposal created.',
        ];
    }

    /**
     * Convert a proposal into another type: a new draft of the
     * target type with the header fields and line items copied and
     * converted_from_id pointing back. The source stays unchanged.
     *
     * Allowed pairs: estimate to quote or service plan, quote to
     * service plan. A plan converts to nothing: it is the terminal
     * agreement form, and unwinding one back to a quote reads as a
     * mistake, not a workflow. Custom proposals are priced in their
     * uploaded documents, so there is nothing to carry either way.
     * An accepted source is locked EXCEPT toward a service plan,
     * where conversion behaves like Duplicate: a fresh draft with
     * cloned lines and zero billing linkage.
     *
     * Writes converted_from_id only, never parent_id: parent_id is
     * the addendum chain, and touching it would route the new
     * record into change order billing reconciliation.
     *
     * @return array{proposal: AbstractProposal, edit_url: string, items_cloned: int, message: string}
     * @throws \InvalidArgumentException on a disallowed pair.
     * @throws \RuntimeException when persistence fails.
     */
    public static function convertTo(AbstractProposal $source, string $to): array
    {
        $allowed = [
            'estimate' => ['quote', 'service_plan'],
            'quote'    => ['service_plan'],
        ];

        $from = (string) $source->type;

        if (!in_array($to, $allowed[$from] ?? [], true)) {
            throw new \InvalidArgumentException(
                'A ' . strtolower($source->typeLabel()) . ' cannot be converted to that type.'
            );
        }

        if ($source->isAddendum()) {
            throw new \InvalidArgumentException(
                'Change orders cannot be converted; convert the original.'
            );
        }

        if ($source->isLocked() && $to !== ServicePlan::TYPE) {
            throw new \InvalidArgumentException(
                'An accepted ' . strtolower($source->typeLabel()) . ' is locked and cannot be converted.'
            );
        }

        $target = $to === ServicePlan::TYPE ? new ServicePlan() : new Quote();

        $target->title               = $source->title;
        $target->client_id           = $source->client_id;
        $target->contact_id          = $source->contact_id;
        $target->prepared_by         = get_current_user_id();
        $target->description         = $source->description;
        $target->personal_note       = $source->personal_note;
        $target->start_date          = $source->start_date;
        $target->end_date            = $source->end_date;
        $target->tax_rate            = $source->tax_rate;
        $target->tax_rate_ref        = $source->tax_rate_ref;
        $target->discount_amount     = $source->discount_amount;
        $target->discount_is_percent = $source->discount_is_percent;
        $target->terms_override      = $source->terms_override;
        $target->currency            = $source->currency;
        $target->followup_days       = $source->followup_days;
        $target->expiry_reminder_days = $source->expiry_reminder_days;
        $target->converted_from_id   = $source->id;
        $target->status              = AbstractProposal::STATUS_DRAFT;
        $target->draft               = 1;

        if (!$target->save()) {
            throw new \RuntimeException('Failed to create the converted proposal.');
        }

        $cloned = (new ProposalLineItemRepository())
            ->cloneForProposal((int) $source->id, (int) $target->id);

        $client     = self::resolveClient($source->client_id);
        $sourceRef  = $source->reference_number ?? $source->id;
        $targetRef  = $target->reference_number ?? $target->id;
        $clientName = $client->title ?? 'unknown client';

        $sourceLinks = [
            ActivityLog::link('proposal', (int) $source->id, (string) $sourceRef, ['proposal_type' => $source->type]),
            ActivityLog::link('proposal', (int) $target->id, (string) $targetRef, ['proposal_type' => $target->type]),
        ];
        $targetLinks = [
            ActivityLog::link('proposal', (int) $source->id, (string) $sourceRef, ['proposal_type' => $source->type]),
        ];

        if ($client && $client->id) {
            $clientLink    = ActivityLog::link('client', (int) $client->id, $clientName, ['client_type' => $client->type ?? 'residential']);
            $sourceLinks[] = $clientLink;
            $targetLinks[] = $clientLink;
        }

        ActivityLog::recordAdmin(
            $source,
            ProposalActivityLog::ACTION_CONVERTED,
            'Converted ' . $sourceRef . ' to ' . $targetRef . ' for ' . $clientName,
            ['links' => $sourceLinks]
        );

        ActivityLog::recordAdmin(
            $target,
            ProposalActivityLog::ACTION_CREATED,
            'Converted from ' . $sourceRef . ' for ' . $clientName,
            ['links' => $targetLinks]
        );

        return [
            'proposal'     => $target,
            'edit_url'     => $target->adminEditUrl(),
            'items_cloned' => $cloned,
            'message'      => $source->typeLabel() . ' converted to '
                . strtolower($target->typeLabel()) . '.',
        ];
    }

    /**
     * Instantiate the new addendum record with copied fields
     * from the parent. Caller is responsible for save().
     */
    private static function createAddendumRecord(
        AbstractProposal $parent,
        bool $carryFlatDiscount
    ): AbstractProposal {
        $nextVersion = $parent->latestVersion() + 1;
        $class       = get_class($parent);
        $addendum    = new $class();

        $addendum->title                = ($parent->title ?? 'Untitled') . ' - Addendum ' . $nextVersion;
        $addendum->client_id            = $parent->client_id;
        $addendum->contact_id           = $parent->contact_id;
        $addendum->prepared_by          = get_current_user_id();
        $addendum->description          = $parent->description;
        $addendum->personal_note        = null;
        $addendum->start_date           = $parent->start_date;
        $addendum->end_date             = $parent->end_date;
        $addendum->tax_rate             = $parent->tax_rate;
        $addendum->tax_rate_ref         = $parent->tax_rate_ref;
        $addendum->currency             = $parent->currency;

        // A rate always carries; a fixed sum only on the owner's say-so.
        if (!self::hasFlatDiscount($parent) || $carryFlatDiscount) {
            $addendum->discount_amount     = $parent->discount_amount ?? 0;
            $addendum->discount_is_percent = $parent->discount_is_percent ?? 0;
        }

        $addendum->terms_override       = $parent->terms_override;
        $addendum->followup_days        = $parent->followup_days;
        $addendum->expiry_reminder_days = $parent->expiry_reminder_days;

        // A plan's rhythm is part of the agreement being amended, so
        // the change order opens with it rather than an empty grid.
        if ($parent instanceof ServicePlan) {
            $addendum->job_type              = $parent->job_type;
            $addendum->service_frequency     = $parent->service_frequency;
            $addendum->service_interval_days = $parent->service_interval_days;
            $addendum->billing_frequency     = $parent->billing_frequency;
            $addendum->billing_interval_days = $parent->billing_interval_days;
            $addendum->billing_timing        = $parent->billing_timing;
            $addendum->billing_method        = $parent->billing_method;
            $addendum->visit_count_estimate  = $parent->visit_count_estimate;
            $addendum->visit_count_user_set  = $parent->visit_count_user_set;
            $addendum->setup_fee             = 0;
        }

        $addendum->parent_id = $parent->id;
        $addendum->version   = $nextVersion;
        $addendum->status    = AbstractProposal::STATUS_DRAFT;
        $addendum->draft     = 1;

        return $addendum;
    }

    /**
     * Line items of the current agreement: the survivors of the most
     * recent accepted addendum (carried-not-removed + added), or the
     * original's own selected items when no addendum has been accepted.
     * Used to seed a new addendum's carried lines and to rebuild an
     * invoice from the agreement.
     *
     * @return \TSSG\Works\Crm\Model\ProposalLineItem[]
     */
    public static function currentAgreementSource(AbstractProposal $original): AbstractProposal
    {
        $latestAccepted = null;
        foreach ($original->addendums() as $addendum) {
            if (
                $addendum->status === AbstractProposal::STATUS_ACCEPTED
                && ($latestAccepted === null
                    || (int) $addendum->version > (int) $latestAccepted->version)
            ) {
                $latestAccepted = $addendum;
            }
        }

        return $latestAccepted ?: $original;
    }

    /**
     * The agreement a change order amends: the current agreement under
     * its root. Falls back to the order itself when the root cannot be
     * resolved, so a reference figure is always produced.
     */
    private static function amendedAgreement(AbstractProposal $addendum): AbstractProposal
    {
        $root = $addendum->parent_id
            ? AbstractProposal::resolveById((int) $addendum->parent_id)
            : null;

        return $root ? self::currentAgreementSource($root) : $addendum;
    }

    /**
     * Line items of the current agreement: the survivors of the most
     * recent accepted addendum (carried-not-removed + added), or the
     * original's own selected items when no addendum has been accepted.
     *
     * @return \TSSG\Works\Crm\Model\ProposalLineItem[]
     */
    public static function currentAgreementItems(AbstractProposal $original): array
    {
        $source = self::currentAgreementSource($original);
        $items  = (new ProposalLineItemRepository())->findByProposal((int) $source->id);

        $agreement = [];
        foreach ($items as $item) {
            if ($item->isSelected() && !$item->isRemoved()) {
                $agreement[] = $item;
            }
        }

        return $agreement;
    }

    /**
     * Seed a freshly created addendum with the current agreement
     * cloned as carried lines, then recompute its total so it opens
     * showing the existing agreement before any edits.
     */
    private static function seedCarriedItems(
        AbstractProposal $original,
        AbstractProposal $addendum
    ): void {
        $items = self::currentAgreementItems($original);
        if (empty($items)) {
            return;
        }

        (new ProposalLineItemRepository())->cloneItemsAsCarried($items, (int) $addendum->id);
        self::recomputeTotals($addendum);
    }

    /**
     * Write the 'addendum_created' entry on the parent and
     * the 'created' entry on the new addendum, linking each
     * direction.
     */
    private static function logAddendumCreation(
        AbstractProposal $parent,
        AbstractProposal $addendum
    ): void {
        $client     = $parent->client_id ? AbstractClient::resolveById($parent->client_id) : null;
        $parentRef  = $parent->reference_number ?? $parent->id;
        $childRef   = $addendum->reference_number ?? $addendum->id;
        $clientName = $client->title ?? 'unknown client';

        $childLinkOnParent = ActivityLog::link(
            'proposal', $addendum->id, (string) $childRef, ['proposal_type' => $addendum->type]
        );
        $parentLinkOnChild = ActivityLog::link(
            'proposal', $parent->id, (string) $parentRef, ['proposal_type' => $parent->type]
        );

        $parentLinks = [$childLinkOnParent, $parentLinkOnChild];
        $childLinks  = [$parentLinkOnChild];

        if ($client && $client->id) {
            $clientLink = ActivityLog::link(
                'client',
                $client->id,
                $clientName,
                ['client_type' => $client->type ?? 'residential']
            );
            $parentLinks[] = $clientLink;
            $childLinks[]  = $clientLink;
        }

        ActivityLog::recordAdmin(
            $parent,
            ProposalActivityLog::ACTION_ADDENDUM_CREATED,
            'Change order ' . $childRef . ' created from ' . $parentRef . ' for ' . $clientName,
            ['links' => $parentLinks]
        );

        ActivityLog::recordAdmin(
            $addendum,
            ProposalActivityLog::ACTION_CREATED,
            'Change order for ' . $parentRef . ' for ' . $clientName,
            ['links' => $childLinks]
        );
    }

    private static function addendumEditUrl(AbstractProposal $proposal): string
    {
        return $proposal->adminEditUrl();
    }

    // -- Link helpers

    /**
     * Duplicate a proposal into a new draft. Clones type, line
     * items, description, terms, and deposit config; never copies
     * the client-facing state (status, dates, token, signatures).
     * Logs on both records. Shared by the duplicate handler and
     * the AI duplicate tool.
     *
     * @return array{proposal: AbstractProposal, edit_url: string, items_cloned: int, message: string}
     */
    public static function duplicate(AbstractProposal $source): array
    {
        $class = get_class($source);
        $clone = new $class();

        $clone->type                = $source->type;
        $clone->description         = $source->description;
        $clone->personal_note       = $source->personal_note;
        $clone->tax_rate            = $source->tax_rate;
        $clone->tax_rate_ref        = $source->tax_rate_ref;
        $clone->discount_amount     = $source->discount_amount;
        $clone->discount_is_percent = $source->discount_is_percent;
        $clone->deposit_amount      = $source->deposit_amount;
        $clone->deposit_is_percent  = $source->deposit_is_percent;
        $clone->deposit_due         = $source->deposit_due;
        $clone->terms_override      = $source->terms_override;
        $clone->currency            = $source->currency;
        $clone->followup_days       = $source->followup_days;
        $clone->expiry_reminder_days = $source->expiry_reminder_days;

        $clone->title       = ($source->title ?? 'Untitled') . ' (Copy)';
        $clone->status      = AbstractProposal::STATUS_DRAFT;
        $clone->draft       = 1;
        $clone->prepared_by = get_current_user_id();

        if (!$clone->save()) {
            throw new \RuntimeException('Failed to create duplicate.');
        }

        $cloned    = (new ProposalLineItemRepository())->cloneForProposal((int) $source->id, (int) $clone->id);
        $client    = AbstractClient::resolveById((int) $source->client_id);
        $sourceRef = $source->reference_number ?? (string) $source->id;
        $cloneRef  = $clone->reference_number ?? (string) $clone->id;

        $sourceLinks   = self::proposalAndClientLinks($source, $client);
        $sourceLinks[] = ActivityLog::link('proposal', (int) $clone->id, (string) $cloneRef, ['proposal_type' => $clone->type]);

        ActivityLog::recordAdmin(
            $source,
            ProposalActivityLog::ACTION_DUPLICATED,
            'Duplicated ' . $sourceRef . ' to ' . $cloneRef,
            ['links' => $sourceLinks]
        );

        ActivityLog::recordAdmin(
            $clone,
            ProposalActivityLog::ACTION_CREATED,
            'Duplicated from ' . $sourceRef,
            ['links' => [ActivityLog::link('proposal', (int) $source->id, (string) $sourceRef, ['proposal_type' => $source->type])]]
        );

        return [
            'proposal'     => $clone,
            'edit_url'     => $clone->adminEditUrl(),
            'items_cloned' => $cloned,
            'message'      => 'Proposal duplicated.',
        ];
    }

   /**
    * Build proposal + client link pair for activity log meta.
    */
    public static function proposalAndClientLinks(
        AbstractProposal $proposal,
        ?object $client
    ): array {
        $links = [
            ActivityLog::link(
                'proposal',
                $proposal->id,
                $proposal->reference_number ?? (string) $proposal->id,
                ['proposal_type' => $proposal->type]
            ),
        ];

        if ($client && $client->id) {
            $links[] = ActivityLog::link(
                'client',
                $client->id,
                $client->title ?? 'Unknown',
                ['client_type' => $client->type ?? 'residential']
            );
        }

        return $links;
    }

    // -- Notification gates

    /**
     * Gate for proposal-followup + proposal-expiring. True
     * when the proposal hasn't transitioned out of pending.
     */
    public static function stillPending(object $recipient, array $context): bool
    {
        $id = (int) ($context['proposal_id'] ?? 0);
        if ($id === 0) {
            return false;
        }

        $proposal = AbstractProposal::resolveById($id);
        if (!$proposal) {
            return false;
        }

        return in_array((string) $proposal->status, [
            AbstractProposal::STATUS_SENT,
            AbstractProposal::STATUS_VIEWED,
        ], true);
    }

    // -- Resolution helpers

    /**
     * Resolve the notification recipient for a proposal.
     * Cascade: selected contact > primary contact > client.
     * Each level requires a valid email to be used.
     */
    public static function resolveRecipient(
        AbstractProposal $proposal,
        ?object $client
    ): ?object {
        return RecipientResolver::forContact($client, $proposal->contact_id);
    }

    /**
     * The sentence that refuses Send while the address this proposal
     * goes to is marked bounced, or null where it may go (core's
     * MAIL.md, Part 8, Bounces). send() asks before it changes
     * anything, and the assistant asks before it puts the send to
     * the person.
     */
    public static function bounceRefusal(AbstractProposal $proposal): ?string
    {
        return NotificationService::bounceRefusal(
            self::resolveRecipient($proposal, self::resolveClient($proposal->client_id))
        );
    }

    private static function resolveClient(?int $clientId)
    {
        return AbstractClient::resolveById($clientId);
    }

    // -- Helpers

    /**
     * Remove blank rows from the add button so empty rows
     * don't appear on the sent document.
     */
    public static function cleanEmptyLineItems(int $proposalId): int
    {
        $repo    = new ProposalLineItemRepository();
        $cleaned = 0;

        foreach ($repo->findByProposal($proposalId) as $item) {
            if ($item->isBlank()) {
                $repo->hardDelete($item->id);
                $cleaned++;
            }
        }

        return $cleaned;
    }

    // -- View helpers

    /**
     * Company branding block consumed by render methods.
     */
    private static function companyViewData(): array
    {
        return [
            'companyName'    => Settings::companyName(),
            'companyLogo'    => Settings::string(SettingKeys::COMPANY_LOGO_URL),
            'companyPhone'   => Settings::string(SettingKeys::COMPANY_PHONE),
            'companyAddress' => Settings::companyAddress(),
            'thankYou'       => Settings::string(SettingKeys::THANK_YOU_NOTE, ''),
        ];
    }

    /**
     * Authorized By block data. The signature image is the snapshot
     * frozen at send when present, else the preparer's live profile
     * drawing (so previews before send still show it); failing both,
     * the preparer name renders italic instead.
     */
    private static function authorizedByViewData(AbstractProposal $proposal): array
    {
        $preparedBy = $proposal->prepared_by ? (int) $proposal->prepared_by : null;

        $img      = '';
        $snapshot = (string) ($proposal->admin_signature ?? '');
        if (str_starts_with($snapshot, 'data:')) {
            $img = $snapshot;
        } else {
            $live = UserSettings::signature($preparedBy);
            if (str_starts_with($live, 'data:')) {
                $img = $live;
            }
        }

        $name    = self::preparedByName($preparedBy);
        $company = Settings::companyLegalName();

        $dateSource = $proposal->sent_at
            ?: ($proposal->created_at ?: current_time('mysql'));

        return [
            'authorizedSignatureImg'  => $img,
            'authorizedSignatureName' => $name,
            'authorizedIdentityLine'  => $name !== '' ? $name . ' - ' . $company : $company,
            'authorizedHasMark'       => $img !== '' || $name !== '',
            'authorizedDateLong'      => self::formatDate($dateSource, 'F j, Y'),
        ];
    }

    /**
     * Client acceptance block data. client_signature holds a typed name
     * or a drawn data URI; client_printed_name is set only on the drawn
     * path. Residential clients read under the captured name (or their
     * own name before signing); commercial clients always read as the
     * company acting through an authorized signatory.
     */
    private static function clientAcceptanceViewData(AbstractProposal $proposal, ?object $client): array
    {
        $sig     = (string) ($proposal->client_signature ?? '');
        $isImage = str_starts_with($sig, 'data:');
        $printed = (string) ($proposal->client_printed_name ?? '');

        $isCommercial = $client && ($client->type ?? '') === 'commercial';

        // The human captured at signing: the typed printed name on the
        // drawn path, the signature text itself on the typed path. Empty
        // before signing.
        $captured = $isImage ? $printed : ($sig !== '' ? $sig : '');

        if ($isCommercial) {
            $company  = trim((string) ($client->title ?? ''));
            $identity = $company !== ''
                ? $company . ', Authorized Signatory'
                : 'Authorized Signatory';

            // Append the signatory's name once captured at signing.
            if ($captured !== '') {
                $identity .= ' - ' . $captured;
            }
        } else {
            // Fall back to the client's own name before signing.
            $name = '';
            if ($client) {
                $name = trim(($client->first_name ?? '') . ' ' . ($client->last_name ?? ''));
                if ($name === '') {
                    $name = trim((string) ($client->title ?? ''));
                }
            }

            $identity = $captured !== '' ? $captured : $name;
        }

        return [
            'clientSignatureImg'  => $isImage ? $sig : '',
            'clientSignatureText' => $isImage ? '' : $sig,
            'clientIdentityLine'  => $identity,
            'clientSignedLong'    => self::formatDate($proposal->client_signed_at, 'F j, Y'),
        ];
    }

    /**
     * Identifying stamp repeated on every printed page so the pages of a
     * multi-page document read as one instrument. Company name,
     * reference number, and client, skipping any that are absent.
     */
    private static function printFooterLine(AbstractProposal $proposal, ?object $client): string
    {
        $parts = array_filter([
            Settings::companyName(),
            (string) ($proposal->reference_number ?? ''),
            $client ? (string) ($client->title ?? '') : '',
        ], static fn ($part) => trim((string) $part) !== '');

        return implode('  |  ', $parts);
    }

    /**
     * Pre-format line item rows so the blade can iterate
     * without invoking format helpers.
     *
     * @param array<int|string, string> $taxNotes keyed as $items
     */
    private static function buildLineItemRows(array $items, string $currency, array $taxNotes): array
    {
        $rows = [];
        foreach ($items as $key => $item) {
            $useQtyRate = (bool) $item->use_quantity_rate;
            $rows[] = [
                'title'           => (string) ($item->title ?? ''),
                'description'     => (string) ($item->description ?? ''),
                'taxNote'         => $taxNotes[$key] ?? '',
                'isOptional'      => (bool) ($item->is_optional ?? false),
                'qtyDisplay'      => $useQtyRate
                    ? number_format((float) $item->quantity, 2)
                    : '',
                'rateFormatted'   => $useQtyRate
                    ? FormatUtils::currency((float) ($item->rate ?? 0), $currency)
                    : '',
                'amountFormatted' => FormatUtils::currency((float) ($item->amount ?? 0), $currency),
            ];
        }
        return $rows;
    }

    /**
     * Pre-format redline rows for a change order, grouped carried
     * then added then removed. A removed row carries a credit
     * annotation (the negative of its amount).
     *
     * @param array<int|string, string> $taxNotes keyed as $items
     */
    private static function buildRedlineRows(array $items, string $currency, array $taxNotes): array
    {
        $carried = [];
        $added   = [];
        $removed = [];

        foreach ($items as $key => $item) {
            $role       = $item->changeRole();
            $useQtyRate = (bool) $item->use_quantity_rate;

            $row = [
                'title'           => (string) ($item->title ?? ''),
                'description'     => (string) ($item->description ?? ''),
                'taxNote'         => $taxNotes[$key] ?? '',
                'role'            => $role ?? 'carried',
                'roleLabel'       => $role === 'added'
                    ? 'Added'
                    : ($role === 'removed' ? 'Removed' : ''),
                'qtyDisplay'      => $useQtyRate
                    ? number_format((float) $item->quantity, 2)
                    : '',
                'rateFormatted'   => $useQtyRate
                    ? FormatUtils::currency((float) ($item->rate ?? 0), $currency)
                    : '',
                'amountFormatted' => FormatUtils::currency((float) ($item->amount ?? 0), $currency),
                'creditFormatted' => $role === 'removed'
                    ? '-' . FormatUtils::currency((float) ($item->amount ?? 0), $currency)
                    : '',
            ];

            if ($role === 'added') {
                $added[] = $row;
            } elseif ($role === 'removed') {
                $removed[] = $row;
            } else {
                $carried[] = $row;
            }
        }

        return array_merge($carried, $added, $removed);
    }

    /**
     * The change order's tax-honest before and net figures. Before is
     * the prior agreement (carried + removed) taxed; the new agreement
     * total (carried-not-removed + added, taxed) is the proposal's own
     * total; net is their difference.
     *
     * @return array{0: float, 1: float} [before, net]
     */
    private static function changeOrderBeforeNet(AbstractProposal $proposal, array $items): array
    {
        $prior = array_values(array_filter(
            $items,
            fn($i) => $i->changeRole() !== 'added'
        ));

        // The prior agreement was billed under its own discount, which
        // is not always what this order carries: a flat discount only
        // carries when the owner said so. Reading it off the agreement
        // this order amends keeps the reference equal to what the client
        // actually agreed to.
        $source = self::amendedAgreement($proposal);

        $beforeTotals = CalculationUtils::computeDocumentTotals(
            lineItems:         DocumentTax::lines($prior),
            discountAmount:    (float) ($source->discount_amount ?? 0),
            discountIsPercent: (bool) ($source->discount_is_percent ?? false),
            taxRate:           DocumentTax::rateOf($proposal)
        );

        $before = (float) $beforeTotals['total'];
        $after  = (float) ($proposal->total ?? 0);

        return [$before, round($after - $before, 2)];
    }

    /**
     * Deposit fields rendered in the proposal totals box.
     * Only quotes carry a deposit; other types render zero.
     */
    private static function depositViewData(
        AbstractProposal $proposal,
        float $total,
        string $currency
    ): array {
        // A type that takes no deposit shows none, whatever a stray
        // column holds, as acceptance raises none (security pass 5,
        // R8c E8: a service plan's document read "Deposit Required").
        $depositAmount    = !empty($proposal->depositModes()) ? (float) ($proposal->deposit_amount ?? 0) : 0.0;
        $depositIsPercent = (bool) ($proposal->deposit_is_percent ?? false);
        $depositComputed  = $depositIsPercent ? $total * $depositAmount / 100 : 0;
        $dueDays          = self::depositDueDays($proposal);

        return [
            'hasDeposit'               => $depositAmount > 0,
            'depositIsPercent'         => $depositIsPercent,
            'depositPercentDisplay'    => $depositIsPercent ? number_format($depositAmount, 0) . '%' : '',
            'depositComputedFormatted' => FormatUtils::currency($depositComputed, $currency),
            'depositAmountFormatted'   => FormatUtils::currency($depositAmount, $currency),
            'depositDue'               => $dueDays !== null
                ? 'due within ' . $dueDays . ' days'
                : 'due on acceptance',
        ];
    }

    /**
     * Name on the authorization line of a client-facing document.
     *
     * Override only. An account that never filled in My Profile has
     * no name a client was ever shown, and the caller already falls
     * back to the company legal name on an empty string.
     */
    private static function preparedByName(?int $userId): string
    {
        return $userId ? UserSettings::displayNameOverride((int) $userId) : '';
    }

    private static function formatDate(?string $value, string $format): string
    {
        return $value ? FormatUtils::date($value, $format) : '';
    }

    private static function discountPercentDisplay(AbstractProposal $proposal): string
    {
        if (!(bool) ($proposal->discount_is_percent ?? false)) {
            return '';
        }
        return ' (' . number_format((float) ($proposal->discount_amount ?? 0), 0) . '%)';
    }
}
