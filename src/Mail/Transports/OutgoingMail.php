<?php
// src/Mail/Transports/OutgoingMail.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail\Transports;

defined('ABSPATH') || exit;

/**
 * One finished email, as it is handed to a transport: the document
 * is wrapped and the sender is decided. It names no From address.
 * That is the transport's own: the mailbox's where one signs in, the
 * site's From setting where the site's mailer carries it, so the
 * same automatic email can leave by the second road when the first
 * cannot be reached.
 *
 * Automatic mail is one email a person, and EmailService fills the
 * first seven fields alone. An email a person wrote (Mail\Outbox)
 * names everyone on it, keeps the Message-ID it is known by before
 * it leaves, says what it answers and carries its files under their
 * own names. That one leaves by its mailbox and by no other road.
 */
final class OutgoingMail
{
    /**
     * @param string                                                 $to          one recipient's address, already checked: the first of $toList where that names more
     * @param string                                                 $html        the whole document, as it is sent
     * @param string                                                 $fromName    plain text, or '' to send no name
     * @param string                                                 $replyTo     an address, or '' to send none
     * @param array<string, string>                                  $headers     further headers, name => value
     * @param list<string>                                           $attachments absolute paths of files that exist, each sent under its name on disk
     * @param list<array{address: string, name?: string}>            $toList      everyone the email is to, by name, or [] for $to alone
     * @param list<array{address: string, name?: string}>            $cc          who is copied
     * @param list<array{address: string, name?: string}>            $bcc         who is copied unseen: the server is told, no header says
     * @param string                                                 $internetId  the Message-ID the caller already keeps, angle brackets included, or '' for the transport to name the email
     * @param string                                                 $inReplyTo   the Message-ID of the email this one answers, or ''
     * @param list<string>                                           $references  the Message-IDs of the conversation before it, oldest first
     * @param list<array{path: string, name: string, type?: string}> $files       files sent under a name that is not the one on disk
     * @param string                                                 $text        the same words as plain text, or '' to send the document alone
     * @param bool                                                   $keepCopy    whether the answer carries the email as it left, for the mailbox's Sent folder
     */
    public function __construct(
        public readonly string $to,
        public readonly string $subject,
        public readonly string $html,
        public readonly string $fromName = '',
        public readonly string $replyTo = '',
        public readonly array $headers = [],
        public readonly array $attachments = [],
        public readonly array $toList = [],
        public readonly array $cc = [],
        public readonly array $bcc = [],
        public readonly string $internetId = '',
        public readonly string $inReplyTo = '',
        public readonly array $references = [],
        public readonly array $files = [],
        public readonly string $text = '',
        public readonly bool $keepCopy = false,
    ) {
    }

    /** @return list<array{address: string, name?: string}> everyone on the To line */
    public function toPeople(): array
    {
        return $this->toList !== [] ? $this->toList : [['address' => $this->to]];
    }

    /**
     * Whether the email goes to more than the one person $to names.
     * Only a transport that signs in as a mailbox carries such an
     * email: everyone on it sees who else got it, and the site's own
     * mailer promises neither the From nor those lines.
     */
    public function namesMore(): bool
    {
        return count($this->toList) > 1 || $this->cc !== [] || $this->bcc !== [];
    }
}
