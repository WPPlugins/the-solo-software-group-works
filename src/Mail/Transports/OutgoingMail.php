<?php
// src/Mail/Transports/OutgoingMail.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail\Transports;

defined('ABSPATH') || exit;

/**
 * One finished email, as EmailService hands it to a transport: the
 * footer is on, the document is wrapped and the sender is decided.
 * It names no From address. That is the transport's own: the
 * mailbox's where one signs in, the site's From setting where the
 * site's mailer carries it, so the same email can leave by the
 * second road when the first cannot be reached.
 */
final class OutgoingMail
{
    /**
     * @param string                $to          one recipient's address, already checked
     * @param string                $html        the whole document, as it is sent
     * @param string                $fromName    plain text, or '' to send no name
     * @param string                $replyTo     an address, or '' to send none
     * @param array<string, string> $headers     further headers, name => value
     * @param list<string>          $attachments absolute paths of files that exist
     */
    public function __construct(
        public readonly string $to,
        public readonly string $subject,
        public readonly string $html,
        public readonly string $fromName = '',
        public readonly string $replyTo = '',
        public readonly array $headers = [],
        public readonly array $attachments = [],
    ) {
    }
}
