<?php
// src/Controllers/Public/UnsubscribeController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Public;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Enqueue\PublicAssets;
use TSSG\Works\Data\SmsConsentCopy;
use TSSG\Works\Data\SmsConsentTier;
use TSSG\Works\Crm\Model\CommercialClient;
use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Crm\Model\ResidentialClient;
use TSSG\Works\Service\ConsentEvidence;
use TSSG\Works\Service\MarketingOptinService;
use TSSG\Works\Service\SmsOptinService;

/**
 * Public unsubscribe + resubscribe flow for marketing
 * campaigns (CAN-SPAM compliance).
 *
 * URL: /tssg/unsubscribe/{public_token}
 *
 * Consent is per recipient: the token belongs to a residential
 * client or to a contact under a commercial client, and the page
 * acts on that exact record. Token mints lazily on first send.
 *
 * Flow:
 *   GET                          -> confirm page
 *   POST unsub_action=confirm    -> mark unsubscribed
 *   POST unsub_action=resubscribe-> mark subscribed
 *   POST unsub_action=sms_stop   -> drop promotional texts
 *   POST List-Unsubscribe=One-Click -> mark unsubscribed (RFC 8058,
 *                                   sent by the mail client itself)
 *
 * The last one is the only place the two marketing channels
 * meet. They are independent in the data model, so an email
 * unsubscribe leaves promotional texts running; the success page
 * says so and offers the second opt-out as one extra deliberate
 * click. Two acts, two correctly scoped ledger rows, rather than
 * one act guessed to mean both.
 *
 * Same URL on every state. GET is side-effect free; a POST renders
 * the resulting state in place, and grant() / revoke() skip a record
 * already in the requested state, so a re-submitted form writes
 * nothing twice. The browser forms carry a nonce bound to the token;
 * the one-click POST cannot, which is why it is matched on its own
 * field before the nonce check.
 */
final class UnsubscribeController extends AbstractPublicController
{
    protected static function queryVar(): string
    {
        return 'tssg_unsubscribe';
    }

    protected static function rewriteSlug(): string
    {
        return 'unsubscribe';
    }

    /**
     * Build the unsubscribe URL for a recipient record
     * (residential client or contact). Lazy-generates the
     * public_token.
     */
    public static function urlForRecipient(object $record): string
    {
        $token = self::ensureToken($record);

        return $token ? static::publicUrl($token) : '';
    }

    private static function ensureToken(object $record): string
    {
        $existing = trim((string) ($record->public_token ?? ''));
        if ($existing !== '') {
            return $existing;
        }

        if (empty($record->id)) {
            return '';
        }

        $record->public_token = $record->generatePublicToken();
        $record->save();

        return (string) $record->public_token;
    }

    // -- Request dispatch

    protected static function handle(string $token): void
    {
        PublicAssets::style('tssg-unsubscribe', 'public/unsubscribe.css');

        $record = self::findByToken($token);

        if (self::isPost()) {
            self::handleSubmit($record, $token);
            return;
        }

        if (!$record) {
            self::renderInvalid();
            return;
        }

        self::renderConfirm($record, $token);
    }

    private static function handleSubmit(?object $record, string $token): void
    {
        if (!$record) {
            self::renderInvalid();
            return;
        }

        $action = self::submittedAction($token);

        if ($action === null) {
            self::renderConfirm($record, $token, expired: true);
            return;
        }

        if ($action === 'confirm') {
            MarketingOptinService::revoke($record, ConsentEvidence::unsubscribeLink());
            self::renderUnsubscribed($record, $token);
            return;
        }

        if ($action === 'resubscribe') {
            MarketingOptinService::grant($record, ConsentEvidence::unsubscribeLink());
            self::renderResubscribed($record, $token);
            return;
        }

        if ($action === 'sms_stop') {
            self::stopPromotionalTexts($record);
            self::renderConfirm($record, $token, smsStopped: true);
            return;
        }

        self::renderConfirm($record, $token);
    }

    /**
     * What this POST asks for. A mail client's RFC 8058 one-click
     * request posts List-Unsubscribe=One-Click from no page of ours,
     * so it carries no nonce; the recipient token in the URL is its
     * credential, and it can only ever mean unsubscribe. Every other
     * action comes from the confirm page's form and has to carry the
     * nonce that form printed. Null on a stale form.
     */
    private static function submittedAction(string $token): ?string
    {
        if (sanitize_text_field(wp_unslash($_POST['List-Unsubscribe'] ?? '')) === 'One-Click') {
            return 'confirm';
        }

        $nonce = sanitize_text_field(wp_unslash($_POST['_tssg_nonce'] ?? ''));

        if (!wp_verify_nonce($nonce, self::formNonceAction($token))) {
            return null;
        }

        return sanitize_key($_POST['unsub_action'] ?? '');
    }

    /**
     * Step the SMS tier down from written to express.
     *
     * A downgrade rather than a revocation: they asked for the
     * offers to stop, not for their appointment reminders to. The
     * service consent underneath is older than this event and
     * keeps its own date, which is why downgrade() leaves the
     * timestamps alone.
     *
     * Idempotent by rank, so a resubmitted POST from a record
     * already at express writes no second ledger row.
     */
    private static function stopPromotionalTexts(object $record): void
    {
        if (!class_exists(SmsOptinService::class)) {
            return;
        }

        SmsOptinService::downgrade(
            self::smsRecord($record),
            SmsConsentTier::EXPRESS,
            ConsentEvidence::unsubscribeLink()
        );
    }

    /**
     * Resolve a recipient by public_token: residential client,
     * commercial client, then contact.
     */
    private static function findByToken(string $token): ?object
    {
        if (trim($token) === '') {
            return null;
        }

        return ResidentialClient::repo()?->findByPublicToken($token)
            ?? CommercialClient::repo()?->findByPublicToken($token)
            ?? Contact::repo()?->findByPublicToken($token);
    }

    // -- Render states

    private static function renderConfirm(
        object $record,
        string $token,
        bool $smsStopped = false,
        bool $expired = false
    ): void {
        // Already unsubscribed -- show the resubscribe-capable page
        if ((int) ($record->marketing_optin ?? 1) === 0) {
            self::renderUnsubscribed($record, $token, $smsStopped, $expired);
            return;
        }

        self::renderPage('public.unsubscribe', [
            'title'        => 'Unsubscribe',
            'state'        => 'confirm',
            'clientLabel'  => self::recordLabel($record),
            'submitUrl'    => static::publicUrl($token),
            'nonceField'   => static::nonceField($token),
            'expired'      => $expired,
        ]);
    }

    /**
     * The success state, and the only one carrying the text
     * opt-out. It serves both the POST that just unsubscribed and
     * a GET from someone already unsubscribed, so the second ask
     * stays reachable after the fact rather than living for one
     * page view.
     */
    private static function renderUnsubscribed(
        object $record,
        string $token,
        bool $smsStopped = false,
        bool $expired = false
    ): void {
        self::renderPage('public.unsubscribe', [
            'title'        => 'Unsubscribed',
            'state'        => 'unsubscribed',
            'clientLabel'  => self::recordLabel($record),
            'submitUrl'    => static::publicUrl($token),
            'nonceField'   => static::nonceField($token),
            'expired'      => $expired,
            'smsPromo'     => self::smsPromoPanel($record, $smsStopped),
        ]);
    }

    private static function renderResubscribed(object $record, string $token): void
    {
        self::renderPage('public.unsubscribe', [
            'title'        => 'Resubscribed',
            'state'        => 'resubscribed',
            'clientLabel'  => self::recordLabel($record),
            'submitUrl'    => static::publicUrl($token),
            'nonceField'   => static::nonceField($token),
        ]);
    }

    private static function renderInvalid(): void
    {
        self::renderPage('public.unsubscribe', [
            'title'        => 'Link Invalid',
            'state'        => 'invalid',
            'clientLabel'  => '',
            'submitUrl'    => '',
        ], 404);
    }

    // -- Promotional texts

    /**
     * State for the promotional-text opt-out block.
     *
     * Offered on one condition only: the record holds the written
     * tier, which is to say it is actually receiving promotional
     * texts. Nothing else gates it. A control that stops something
     * must not vanish because the business toggled a notifier
     * setting, and the wording would be a lie against any lower
     * tier.
     *
     * @return array{visible: bool, stopped: bool, invite: string,
     *               button: string, confirmation: string}
     */
    private static function smsPromoPanel(object $record, bool $stopped): array
    {
        return [
            // Only where the stop can be recorded: the opt-in service
            // ships with the SMS module, which the free build omits.
            'visible'      => class_exists(SmsOptinService::class)
                && self::holdsPromotionalTexts($record),
            'stopped'      => $stopped,
            'invite'       => SmsConsentCopy::marketingStopInvite(),
            'button'       => SmsConsentCopy::marketingStopButton(),
            'confirmation' => SmsConsentCopy::marketingStopConfirmed(),
        ];
    }

    private static function holdsPromotionalTexts(object $record): bool
    {
        $target = self::smsRecord($record);

        $tier = method_exists($target, 'smsConsentTier')
            ? $target->smsConsentTier()
            : SmsConsentTier::normalize($target->sms_consent_tier ?? null);

        return $tier === SmsConsentTier::WRITTEN;
    }

    /**
     * The record the texts actually go to.
     *
     * A residential client and a contact are their own recipient;
     * a commercial client routes to its primary contact when that
     * is where the number lives. Same resolution the marketing
     * opt-in page uses for its consent panel, so the tier read
     * here and the tier written there describe one subject.
     */
    private static function smsRecord(object $record): object
    {
        return method_exists($record, 'smsRecipient')
            ? $record->smsRecipient()
            : $record;
    }

    /**
     * Display label for the confirmation copy. Works for a client
     * (title) or a contact (full name), with email as the floor.
     */
    private static function recordLabel(object $record): string
    {
        if (method_exists($record, 'fullName')) {
            $name = trim($record->fullName());
            if ($name !== '' && $name !== 'Unnamed Contact') {
                return $name;
            }
        }

        $title = trim((string) ($record->title ?? ''));
        if ($title !== '') {
            return $title;
        }

        $email = trim((string) ($record->email ?? ''));
        return $email !== '' ? $email : 'your account';
    }
}
