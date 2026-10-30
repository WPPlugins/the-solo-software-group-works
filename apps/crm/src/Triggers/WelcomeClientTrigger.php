<?php
// src/Triggers/WelcomeClientTrigger.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Triggers;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Public\MarketingOptinController;
use TSSG\Works\Data\SmsConsentCopy;
use TSSG\Works\Data\SmsConsentTier;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Model\MessageQueue;
use TSSG\Works\Notifications\SentNotifierLog;
use TSSG\Works\Service\ConsentRegion;
use TSSG\Works\Crm\Service\EmailVerificationService;
use TSSG\Works\Service\MmsService;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Service\SmsOptinService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\NotifierHtml;
use TSSG\Works\Utils\RawHtml;

/**
 * Sends the welcome-client notification when a new client's
 * draft promotes for the first time.
 *
 * Also re-used by ContactHandler to welcome a primary contact
 * added to an already-active client, which missed the
 * promotion-time send. The dispatch reaches the primary contact
 * either way, so the same blocks apply.
 *
 * Imports never call handle(): promotion-time automation is
 * suppressed for the whole run, and the explicit welcome choice
 * (the import checkbox or the post-import button) calls queue()
 * instead, which writes one MessageQueue row per client for the
 * standard queue worker to drain. queue() skips the
 * ENABLE_AUTO_WELCOME setting by construction: that setting
 * governs the automatic trigger, and a queued welcome is always
 * an explicit admin choice.
 *
 * The welcome email carries two self-omitting blocks:
 *
 *   {verify_block}    Email verification CTA, present only when
 *                     the inbox the welcome reaches has an
 *                     unverified address. The token is minted for
 *                     the primary contact when it supplies the
 *                     email, otherwise the client record.
 *
 *   {consent_block}   SMS consent CTA, present only when Twilio
 *                     is configured, there is a tier left to ask
 *                     for, and the record that holds the number
 *                     also holds the inbox this email lands in.
 *                     Carrying the ask here is what reaches the
 *                     paths that never fired it: an imported
 *                     batch, a client the assistant created, a
 *                     primary contact added to an active company.
 *                     It leads when present, because confirming
 *                     it verifies the address as well.
 *
 *   {subscribe_block} Email marketing opt-in CTA, present only in
 *                     GDPR Auto-Request mode: the marketing
 *                     recipient has an email and is currently
 *                     unsubscribed. Folds the old separate
 *                     email-marketing-optin send into the welcome
 *                     so a new client gets one email, not two.
 *                     Both this and the SMS block can render in
 *                     the same email: they ask for different
 *                     things on different channels and stacking
 *                     them is honest.
 *
 * Every token targets the record the welcome actually reaches:
 * the primary contact when it supplies the email, otherwise the
 * client itself. Consent is per recipient, so a link must carry
 * that record's own token, never the company's.
 *
 * The consent block goes further and refuses to render at all
 * when the number and the inbox sit on different records. Nobody
 * reading this email could consent for a handset they do not
 * hold, and a consent record asserting otherwise is worse than
 * none. Those clients fall through to RequestSmsOptinTrigger,
 * which delivers to the number holder's own address.
 *
 * The blocks are built here as HTML, the same way reject_reason is
 * built in MergeTags, because the notification pipeline resolves
 * {tags} by string replacement. An absent block collapses to
 * nothing instead of leaving a dead link. Queued rows carry the
 * blocks in context_json, computed at queue time; both
 * generateLink() calls reuse a pending token, so the minutes
 * between queueing and dispatch cannot invalidate a link.
 */
final class WelcomeClientTrigger
{
    /**
     * Whether this request's welcome carried the SMS consent ask.
     *
     * RequestSmsOptinTrigger reads it instead of working the
     * withholding rule out a second time. The two run back to
     * back on promotion, so a request-scoped flag is enough and
     * keeps one copy of the rule.
     */
    private static bool $consentAskCarried = false;

    /** Whether the welcome in this request carried the SMS ask. */
    public static function consentAskCarried(): bool
    {
        return self::$consentAskCarried;
    }

    /**
     * Automatic promotion-time welcome. Gated on the auto-welcome
     * setting, which governs this path only: an operator who turns
     * it off is switching off the automation, not the ability to
     * welcome someone deliberately.
     */
    public static function handle(AbstractClient $client): void
    {
        if (!Settings::get(SettingKeys::ENABLE_AUTO_WELCOME, true)) {
            return;
        }

        self::send($client);
    }

    /**
     * Welcome one client now, skipping the auto-welcome setting
     * because reaching here is already an explicit decision.
     * Returns whether anything was dispatched, so a caller can
     * report what happened instead of assuming.
     *
     * Dispatches inline rather than queueing. queue() exists for
     * imports, where deferring a whole run is the point; a single
     * confirmed welcome has nothing to defer, and its row would
     * wait for the queue worker's next tick, which on a channel
     * with no following page load can be a long time.
     */
    public static function send(AbstractClient $client): bool
    {
        if (!self::eligible($client)) {
            return false;
        }

        $results = NotificationService::dispatch(
            slug:      'welcome-client',
            recipient: $client,
            objects:   ['client' => $client],
            extraCtx:  self::blocks($client)
        );

        if (!array_filter($results)) {
            return false;
        }

        SentNotifierLog::record(SentNotifierLog::WELCOME);

        return true;
    }

    /**
     * Queue one welcome for later dispatch by the queue worker.
     * Returns whether a row was written; an ineligible client
     * (draft, archived, no reachable channel) writes nothing.
     */
    public static function queue(AbstractClient $client): bool
    {
        if ($client->isDraft() || !self::eligible($client)) {
            return false;
        }

        $row = MessageQueue::schedule(
            slug:         'welcome-client',
            subject:      $client,
            scheduledFor: current_time('mysql'),
            recipient:    $client,
            context:      self::blocks($client),
            gate:         [self::class, 'queueGate']
        );

        return $row !== null;
    }

    /**
     * Dispatch-time gate for queued welcomes. Record state can
     * change during the queue window, so eligibility is
     * re-checked against the resolved recipient.
     */
    public static function queueGate(object $recipient, array $context): bool
    {
        return $recipient instanceof AbstractClient
            && !$recipient->isDraft()
            && self::eligible($recipient);
    }

    /**
     * Shared eligibility: something to send to, and a new lead
     * or active client. Uses the same recipient resolution
     * NotificationService dispatches on, so a commercial client
     * whose only email/phone lives on the primary contact still
     * fires.
     */
    private static function eligible(AbstractClient $client): bool
    {
        if ($client->recipientEmail() === null
            && $client->recipientPhone() === null) {
            return false;
        }

        $status = $client->status ?? 'lead';

        return in_array($status, ['lead', 'active'], true);
    }

    /**
     * The three CTA blocks, resolved together because they compete
     * for the same click.
     *
     * Confirming SMS consent verifies the address on the way past:
     * SmsOptinService::confirm() stamps email_verified_at whenever
     * the token travelled by email, which is the only way this one
     * can travel. So when the consent ask is present it leads, and
     * verification steps down to a one-line fallback for a client
     * who does not want texts. Two primary buttons in one welcome
     * wins neither.
     *
     * @return array<string, RawHtml|string>
     */
    private static function blocks(AbstractClient $client): array
    {
        $consent = self::consentBlock($client);

        self::$consentAskCarried = $consent instanceof RawHtml;

        return [
            'consent_block'   => $consent,
            'verify_block'    => self::verifyBlock(
                $client,
                $consent instanceof RawHtml
            ),
            'subscribe_block' => self::subscribeBlock($client),
        ];
    }

    /**
     * Verification CTA for the record the welcome reaches, or an
     * empty string when there is no email or it is already
     * verified. generateLink() reuses a pending token, so a
     * verification already sent for the same record stays valid.
     *
     * Demoted to a muted fallback line when the consent ask leads,
     * since that link already carries the verification. The line
     * stays rather than disappearing: a client who declines texts
     * still needs a way to confirm the address.
     */
    private static function verifyBlock(
        AbstractClient $client,
        bool $consentLeads
    ): RawHtml|string {
        $target = $client->emailRecipientRecord();

        if (empty($target->email) || !empty($target->email_verified_at)) {
            return '';
        }

        $url = (string) EmailVerificationService::generateLink($target);
        if ($url === '') {
            return '';
        }

        if ($consentLeads) {
            return NotifierHtml::note(
                'Would rather not get texts? '
                . NotifierHtml::link($url, 'Confirm your email address')
                . ' instead.'
            );
        }

        return RawHtml::from(
            '<p>Please verify your email address to get started:</p>'
            . NotifierHtml::button($url, 'Verify email', 'primary')
        );
    }

    /**
     * SMS consent CTA for the record that holds the number, or an
     * empty string when the ask does not belong in this email.
     *
     * Withheld unless one record supplies both the number and the
     * inbox. When they differ, the reader cannot speak for that
     * handset, and a token minted here would also stamp their
     * address verified off a click that proves nothing about it.
     * Those clients fall through to RequestSmsOptinTrigger, which
     * delivers to the number holder's own address.
     *
     * Tier-aware, on the same one-step-up rule as the consent
     * panel. Under us with the attestation on, a new client is
     * already at express by the time this renders, so the block
     * carries the promotional ask; under either GDPR mode they
     * arrive at none and the same block carries the service ask.
     * One rule covers both regions with no branching.
     *
     * The wording comes from SmsConsentCopy rather than living
     * here, so the invitation and the disclosure stored against
     * the grant cannot describe different things. They already
     * did: this block promised that consent was not a condition
     * of purchase, which is written-tier language, and linked to
     * a page whose stored disclosure was service wording.
     *
     * Consent itself is not taken here. The link leads to the
     * unchecked box on the public consent page, which is where
     * the audit record is written.
     */
    private static function consentBlock(AbstractClient $client): RawHtml|string
    {
        // No transport shipped (the free build), or Twilio not set
        // up: nothing to invite the client to.
        if (!class_exists(MmsService::class)
            || !class_exists(SmsOptinService::class)
            || !MmsService::isConfigured()
        ) {
            return '';
        }

        $target = $client->smsRecipient();

        if (!self::sameRecord($target, $client->emailRecipientRecord())) {
            return '';
        }

        $tier = SmsOptinService::targetTier($target);

        if ($tier === null) {
            return '';
        }

        // The setting gates the promotional ask only. A record at
        // none cannot be texted at all, so suppressing its ask
        // would leave the client unreachable with no surface
        // saying why.
        if ($tier === SmsConsentTier::WRITTEN
            && !Settings::bool(SettingKeys::SMS_MARKETING_AUTO_REQUEST, true)
        ) {
            return '';
        }

        $url = (string) SmsOptinService::generateLink($target, $tier);

        if ($url === '') {
            return '';
        }

        return RawHtml::from(
            '<p>' . esc_html(SmsConsentCopy::inviteBody($tier)) . '</p>'
            . NotifierHtml::button(
                $url,
                SmsConsentCopy::inviteButton($tier),
                'secondary'
            )
        );
    }

    /**
     * Whether two resolved recipients are the same stored row.
     * primaryContact() can hand back a fresh instance, so identity
     * is compared by class and id rather than by reference.
     */
    private static function sameRecord(object $a, object $b): bool
    {
        return $a::class === $b::class
            && (int) ($a->id ?? 0) === (int) ($b->id ?? 0);
    }

    /**
     * Marketing opt-in CTA for the welcome recipient, present only
     * in GDPR Auto-Request mode when the recipient has an email
     * and is currently unsubscribed. Empty otherwise, so US mode
     * and GDPR Manual collapse it away. The link carries the
     * recipient's own
     * public_token (the primary contact for a commercial client,
     * the client itself for a residential one), matching the
     * record whose consent the campaign gate reads.
     */
    private static function subscribeBlock(AbstractClient $client): RawHtml|string
    {
        if (ConsentRegion::mode() !== ConsentRegion::GDPR_AUTO) {
            return '';
        }

        $recipient = $client->marketingRecipient();

        if (empty($recipient->email)) {
            return '';
        }

        if ((int) ($recipient->marketing_optin ?? 1) === 1) {
            return '';
        }

        $url = MarketingOptinController::urlForRecipient($recipient);
        if ($url === '') {
            return '';
        }

        return RawHtml::from(
            '<p>Stay in the loop with news and offers:</p>'
            . NotifierHtml::button($url, 'Subscribe to updates', 'secondary')
        );
    }
}
