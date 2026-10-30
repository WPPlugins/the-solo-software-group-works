<?php
// src/Service/ConsentEvidence.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Model\ConsentRecord;
use TSSG\Works\Utils\ClientIp;

/**
 * The circumstances of a consent event, captured where it happens.
 *
 * Each capture path has its own named constructor because each
 * knows something the others do not. A public form knows the
 * disclosure that was on screen; an inbound text knows the
 * MessageSid and that the address belongs to Twilio's edge rather
 * than a browser; a phone edit knows there was no subscriber
 * involved at all.
 *
 * Recording a disclosure where none was shown would be worse than
 * recording nothing, so only the form paths carry one.
 */
final class ConsentEvidence
{
    /** Longest user agent worth keeping; the column matches. */
    private const AGENT_MAX = 255;

    private function __construct(
        public readonly string $method,
        public readonly string $ip,
        public readonly string $userAgent,
        public readonly string $disclosure,
        public readonly string $reference
    ) {
    }

    /**
     * The token-bound opt-in form. The subscriber proved
     * possession of the address the link was sent to, and
     * $disclosure is the text they agreed to.
     */
    public static function publicForm(string $disclosure): self
    {
        return new self(
            ConsentRecord::METHOD_TOKEN_LINK,
            self::currentIp(),
            self::currentAgent(),
            trim($disclosure),
            ''
        );
    }

    /** The marketing subscription page. */
    public static function optinLink(): self
    {
        return new self(
            ConsentRecord::METHOD_OPTIN_LINK,
            self::currentIp(),
            self::currentAgent(),
            '',
            ''
        );
    }

    /** The unsubscribe page, either direction. */
    public static function unsubscribeLink(): self
    {
        return new self(
            ConsentRecord::METHOD_UNSUBSCRIBE_LINK,
            self::currentIp(),
            self::currentAgent(),
            '',
            ''
        );
    }

    /**
     * A CTIA keyword from the handset. The address is Twilio's
     * edge server and there is no browser, so neither is guessed
     * at; the MessageSid is what ties the row to the carrier's
     * own record.
     */
    public static function inboundSms(string $messageSid, string $ip): self
    {
        return new self(
            ConsentRecord::METHOD_INBOUND_SMS,
            $ip,
            '',
            '',
            $messageSid
        );
    }

    /**
     * A team member answering for themselves on My Profile.
     *
     * The strongest capture path here: the subscriber is signed
     * in, so possession of the number is not in question and no
     * round trip is needed to prove it.
     */
    public static function staffProfile(string $disclosure): self
    {
        return new self(
            ConsentRecord::METHOD_STAFF_PROFILE,
            self::currentIp(),
            self::currentAgent(),
            trim($disclosure),
            ''
        );
    }

    /**
     * Express granted because a number was saved on an install
     * whose owner has attested that customers are told, at
     * intake, that they will be texted.
     *
     * No address and no agent, and that is the point. No
     * subscriber acted; an admin saved a record. The only address
     * available is the admin's, and putting it in the ip column
     * would assert the subscriber was sitting at it, which is
     * worse evidence than none. numberChanged() is silent for the
     * same reason.
     *
     * The attestation text travels as the disclosure, because the
     * attestation is exactly what the grant rests on and its
     * wording can move. Who did it is already captured:
     * ConsentLedger::write() fills actor_user_id.
     */
    public static function adminAttested(string $attestationText): self
    {
        return new self(
            ConsentRecord::METHOD_ADMIN_ATTESTED,
            '',
            '',
            trim($attestationText),
            ''
        );
    }

    /**
     * The consent box on a client-facing page that is not the
     * dedicated consent page: a proposal, an invoice, the
     * verification result, the subscription page.
     *
     * Separate from publicForm() because the method is what a
     * reader uses to weigh the evidence. A token link arrived at
     * the recipient's own verified address; a proposal page is
     * reachable by anyone holding the URL. Recording both as the
     * same method would flatten a real difference.
     */
    public static function clientPage(string $disclosure): self
    {
        return new self(
            ConsentRecord::METHOD_CLIENT_PAGE,
            self::currentIp(),
            self::currentAgent(),
            trim($disclosure),
            ''
        );
    }

    /**
     * Consent cleared because the number it was given for
     * changed. No subscriber acted, so no address and no agent
     * are recorded, but the event is still evidence: it says why
     * we stopped texting.
     */
    public static function numberChanged(): self
    {
        return new self(
            ConsentRecord::METHOD_NUMBER_CHANGED,
            '',
            '',
            '',
            ''
        );
    }

    /**
     * One line for the activity log, so the ledger and the
     * timeline describe an event the same way.
     */
    public function describe(): string
    {
        $label = ConsentRecord::methodLabels()[$this->method] ?? $this->method;

        return $this->reference !== ''
            ? $label . ', ' . $this->reference
            : $label;
    }

    private static function currentIp(): string
    {
        return (string) (ClientIp::get() ?? '');
    }

    /**
     * The requesting browser's User-Agent, sanitized and cut to
     * the column width every UA field shares. The one accessor
     * for each site that records one, as ClientIp::get() is for
     * the address.
     */
    public static function currentAgent(): string
    {
        $agent = sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? ''));

        return mb_substr($agent, 0, self::AGENT_MAX);
    }
}
