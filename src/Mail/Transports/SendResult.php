<?php
// src/Mail/Transports/SendResult.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail\Transports;

defined('ABSPATH') || exit;

/**
 * What a transport answers for one email (MAIL.md, Part 8, What a
 * transport answers): one of four answers, the Message-ID the email
 * left under, and the server's own words. A transport only reports;
 * EmailService decides what an answer means for the send.
 *
 *   sent         the server took the email
 *   unreachable  the server could not be reached or signed in to,
 *                or refuses the sender for good
 *   retry        the server said not now
 *   refused      the server said no to the recipient or to the
 *                email itself, and trying again cannot help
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
    ) {
    }

    /** $internetId is the Message-ID header as sent, or '' where the transport cannot know it. */
    public static function sent(string $internetId = ''): self
    {
        return new self(self::SENT, '', $internetId);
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
     * calls the first a bounce and the second a failure.
     */
    public static function refused(string $words, bool $addressRefused = false): self
    {
        return new self(self::REFUSED, $words, '', $addressRefused);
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
}
