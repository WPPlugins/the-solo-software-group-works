<?php
// src/Mail/Transports/SendResult.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail\Transports;

defined('ABSPATH') || exit;

/**
 * What a transport answers for one email (MAIL.md, Part 8, What a
 * transport answers): one of four answers, the Message-ID the email
 * left under, and the server's own words. A transport only reports;
 * EmailService decides what an answer means for an automatic send,
 * and Mail\Outbox for an email a person wrote.
 *
 *   sent         the server took the email
 *   unreachable  the server could not be reached or signed in to,
 *                or refuses the sender for good
 *   retry        the server said not now
 *   refused      the server said no to the recipient or to the
 *                email itself, and trying again cannot help
 *
 * An email to several people is one email to the server, which
 * answers for each of them before it takes the email. Sent then
 * means it took the email for at least one, and $refusedRecipients
 * names each person it would not take it for, with its words for
 * that person. Refused means it took the email for nobody.
 */
final class SendResult
{
    public const SENT        = 'sent';
    public const UNREACHABLE = 'unreachable';
    public const RETRY       = 'retry';
    public const REFUSED     = 'refused';

    private function __construct(
        public readonly string $answer,
        public readonly string $words = '',
        public readonly string $internetId = '',
        public readonly bool $addressRefused = false,
        public readonly bool $signInRefused = false,
        public readonly bool $certificateFailed = false,
        /** @var list<string> */
        public readonly array $certificateNames = [],
        /** @var list<array{address: string, words: string, bounced: bool}> */
        public readonly array $refusedRecipients = [],
        public readonly string $message = '',
    ) {
    }

    /**
     * $internetId is the Message-ID header as sent, or '' where the
     * transport cannot know it. $refused names each recipient the
     * server would not take the email for, and $message is the email
     * as it left, where it asked for its copy
     * (OutgoingMail::$keepCopy).
     *
     * @param list<array{address: string, words: string, bounced: bool}> $refused
     */
    public static function sent(string $internetId = '', array $refused = [], string $message = ''): self
    {
        return new self(self::SENT, '', $internetId, false, false, false, [], $refused, $message);
    }

    /**
     * $signInRefused says the server was there and answered, and it
     * was the sign-in it refused: the password is wrong, so no other
     * server is worth trying and no second guess is spent on this one.
     */
    public static function unreachable(string $words, bool $signInRefused = false): self
    {
        return new self(self::UNREACHABLE, $words, '', false, $signInRefused);
    }

    /**
     * Unreachable for one reason: the server's certificate did not
     * pass, so nothing was said to it (MAIL.md, Part 17, The server's
     * name). $certificateNames are the names on the certificate, where
     * it is a valid one in another name than the mailbox holds the
     * server to and the caller asked for them.
     *
     * @param list<string> $certificateNames
     */
    public static function unverified(string $words, array $certificateNames = []): self
    {
        return new self(self::UNREACHABLE, $words, '', false, false, true, $certificateNames);
    }

    public static function retry(string $words): self
    {
        return new self(self::RETRY, $words);
    }

    /**
     * $addressRefused says which of the two the server refused: the
     * recipient's address, or the email itself. The Messages log
     * calls the first a bounce and the second a failure. $refused
     * names each recipient it refused, where the email named several
     * and the answer for one is not the answer for all.
     *
     * @param list<array{address: string, words: string, bounced: bool}> $refused
     */
    public static function refused(string $words, bool $addressRefused = false, array $refused = []): self
    {
        return new self(self::REFUSED, $words, '', $addressRefused, false, false, [], $refused);
    }

    public function isSent(): bool
    {
        return $this->answer === self::SENT;
    }

    public function isUnreachable(): bool
    {
        return $this->answer === self::UNREACHABLE;
    }

    public function isRefused(): bool
    {
        return $this->answer === self::REFUSED;
    }

    /**
     * What the server said of one recipient it refused, or null for
     * one it did not refuse by name.
     *
     * @return array{address: string, words: string, bounced: bool}|null
     */
    public function refusalOf(string $address): ?array
    {
        foreach ($this->refusedRecipients as $refusal) {
            if (strcasecmp($refusal['address'], $address) === 0) {
                return $refusal;
            }
        }

        return null;
    }
}
