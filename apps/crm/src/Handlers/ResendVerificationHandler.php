<?php
// src/Handlers/ResendVerificationHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Data\SmsConsentTier;
use TSSG\Works\Crm\Components\ContactStatus;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\ClientActivityLog;
use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Mail\Bounces;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Notifications\SentNotifierLog;
use TSSG\Works\Crm\Service\EmailVerificationService;
use TSSG\Works\Service\SmsOptinService;
use TSSG\Works\Service\MarketingOptinService;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * The actions under a client's or a contact's email and phone
 * (Components\ContactStatus): resend email verification, the SMS
 * opt-in request or the marketing opt-in, and Try again beside an
 * address marked bounced. Works for both client-level and
 * contact-level requests.
 *
 * The services record what they sent, so sent_message comes from
 * the same collector an automatic send uses and the confirmation
 * reads identically either way.
 */
final class ResendVerificationHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_resend_verification';
    }

    protected static function actions(): array
    {
        return ['tssg_resend_verification' => 'handle'];
    }

    public static function handle(): array
    {
        $modelClass = self::requireModelClass();
        $modelId    = self::requireInt('model_id');
        $type       = self::optionalKey('type');
        $contactId  = self::optionalInt('contact_id');

        $allowed = [
            'email_verify',
            'sms_optin',
            'sms_marketing_optin',
            'marketing_optin',
            'bounce_clear',
        ];
        if (!in_array($type, $allowed, true)) {
            throw new AjaxException('Invalid action type.');
        }

        // A client of the CRM's and out of the trash: the class was any
        // model the request named, a Books vendor among them
        // (security pass 5, R8a by hand).
        if (!is_a($modelClass, AbstractClient::class, true)) {
            throw new AjaxException('Client not found.', 404);
        }

        $client = $modelClass::find($modelId);
        if (!$client || $client->isDeleted()) {
            throw new AjaxException('Client not found.', 404);
        }

        // Target: one of this client's own contacts, or the client. A
        // contact of another client was sent this client's request and
        // took a token from it (Contact::ofClient()).
        $target = $client;
        if ($contactId) {
            $contact = Contact::ofClient($contactId, $client->id);
            if (!$contact) {
                throw new AjaxException('Contact not found.', 404);
            }
            $target = $contact;
        }

        if ($type === 'bounce_clear') {
            return self::tryAgain($target, $client);
        }

        // Every other action here is an email to the address, and an
        // email to a bounced address is held back. Said here, the
        // refusal is the sentence that names the way out.
        $held = Bounces::holding((string) ($target->email ?? ''));
        if ($held !== null) {
            throw new AjaxException($held);
        }

        return match ($type) {
            'email_verify'        => self::emailVerify($target, $client),
            'sms_optin'           => self::smsOptinSend(
                $target,
                $client,
                SmsConsentTier::EXPRESS
            ),
            'sms_marketing_optin' => self::smsOptinSend(
                $target,
                $client,
                SmsConsentTier::WRITTEN
            ),
            'marketing_optin'     => self::marketingOptinSend($target, $client),
        };
    }

    /**
     * Try again, beside an address marked bounced (core's MAIL.md,
     * Part 8, Bounces). The mark is cleared, so the next email to
     * the address goes out. The press itself sends nothing. The rows
     * it answers say what the address is now: unverified, since the
     * bounce took its verified mark. The client's state rides with
     * them, so Send Email opens again without a reload.
     */
    private static function tryAgain(object $target, AbstractClient $client): array
    {
        $address = trim((string) ($target->email ?? ''));

        if (Bounces::clear($address)) {
            ActivityLog::recordAdmin(
                $client,
                ClientActivityLog::ACTION_EMAIL_TRIED_AGAIN,
                'Try again pressed for ' . $address . '. Email goes to the address again.',
                ['email' => $address]
            );
        }

        $isContact = $target instanceof Contact;

        return [
            'message'         => 'Email goes to this address again.',
            'status_html'     => ContactStatus::renderFor(
                $target,
                'email',
                !$isContact && $client->isDraft(),
                $isContact ? (int) $target->id : null
            ),
            'recipient_state' => $client->recipientState(),
        ];
    }

    /**
     * Send marketing opt-in request email (GDPR mode) to the
     * target -- the contact for a commercial client, the client
     * itself for a residential one. Email-only: consent must be
     * express, and can't be solicited via the channel it gates.
     */
    private static function marketingOptinSend(object $target, object $client): array
    {
        if (empty($target->email)) {
            throw new AjaxException('No email address on file to send the opt-in request.');
        }

        if (!MarketingOptinService::generateAndSend($target, $client)) {
            throw new AjaxException('Send failed. Check notifier settings.');
        }

        return [
            'message'      => 'Marketing opt-in request sent.',
            'sent_message' => SentNotifierLog::message(),
            'requested_at' => current_time('mysql'),
        ];
    }

    private static function emailVerify(object $target, object $client): array
    {
        if (empty($target->email)) {
            throw new AjaxException('No email address on file.');
        }

        if (!EmailVerificationService::generateAndSend($target, $client)) {
            throw new AjaxException('Send failed. Check notifier settings.');
        }

        return [
            'message'      => 'Verification email sent.',
            'sent_message' => SentNotifierLog::message(),
            'requested_at' => current_time('mysql'),
        ];
    }

    /**
     * Send an SMS consent request by email. Carriers prohibit
     * using SMS to solicit SMS consent, so both tiers travel the
     * same way.
     *
     * The tier is named by the caller rather than inferred,
     * because the pill offers a different action depending on
     * what the record already holds and the two asks describe
     * different programs. Asking for a tier the record already
     * satisfies is refused rather than sent, so a stale page
     * cannot re-ask a client who opted in a moment ago.
     */
    private static function smsOptinSend(
        object $target,
        object $client,
        string $tier
    ): array {
        if (!class_exists(SmsOptinService::class)) {
            throw new AjaxException('Text messaging is not available in this edition.', 403);
        }

        if (empty($target->email)) {
            throw new AjaxException('An email address is required to send the opt-in request.');
        }

        if (empty($target->phone)) {
            throw new AjaxException('No phone number on file to opt in.');
        }

        if (SmsConsentTier::satisfies($target->smsConsentTier(), $tier)) {
            throw new AjaxException('This recipient has already given that consent.');
        }

        if (!SmsOptinService::generateAndSend($target, $client, $tier)) {
            throw new AjaxException('Send failed. Check notifier settings.');
        }

        return [
            'message'      => $tier === SmsConsentTier::WRITTEN
                ? 'Promotional text opt-in request sent.'
                : 'Service text opt-in request sent.',
            'sent_message' => SentNotifierLog::message(),
            'requested_at' => current_time('mysql'),
        ];
    }
}
