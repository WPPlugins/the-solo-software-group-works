<?php
// src/Sending/SendContent.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Sending;

defined('ABSPATH') || exit;

/**
 * What a send says: the email's subject and body and the text's words,
 * the pictures a text carries, and who it is sent as. A kind fills it
 * from its subject (a campaign's own fields, a notifier's template),
 * the person changes it in the email and text steps, and unsent edits
 * are kept in this shape until the send goes or Start over clears them.
 *
 * Merge tags stay tags here: each person's copy is rendered as it goes,
 * so the same content serves every person on the list. A null mailbox
 * is the business, which is how a picked list always goes.
 */
final class SendContent
{
    public function __construct(
        public readonly string $subject,
        public readonly string $bodyHtml,
        public readonly string $bodyText,
        public readonly array  $mediaFileIds = [],
        public readonly ?int   $mailboxId = null
    ) {
    }

    /**
     * Read back from a posted form or a kept entry. Picture ids are
     * whole numbers above zero, each once; a mailbox of 0 is the
     * business.
     */
    public static function fromArray(array $a): self
    {
        $media   = array_map('intval', is_array($a['media_file_ids'] ?? null) ? $a['media_file_ids'] : []);
        $media   = array_values(array_unique(array_filter($media, static fn(int $id): bool => $id > 0)));
        $mailbox = (int) ($a['mailbox_id'] ?? 0);

        return new self(
            is_scalar($a['subject'] ?? null) ? (string) $a['subject'] : '',
            is_scalar($a['body_html'] ?? null) ? (string) $a['body_html'] : '',
            is_scalar($a['body_text'] ?? null) ? (string) $a['body_text'] : '',
            $media,
            $mailbox > 0 ? $mailbox : null
        );
    }

    /** @return array{subject: string, body_html: string, body_text: string, media_file_ids: list<int>, mailbox_id: ?int} */
    public function toArray(): array
    {
        return [
            'subject'        => $this->subject,
            'body_html'      => $this->bodyHtml,
            'body_text'      => $this->bodyText,
            'media_file_ids' => array_values($this->mediaFileIds),
            'mailbox_id'     => $this->mailboxId,
        ];
    }

    /** A copy sent as another mailbox, or as the business with null. */
    public function withMailbox(?int $mailboxId): self
    {
        return new self($this->subject, $this->bodyHtml, $this->bodyText, $this->mediaFileIds, $mailboxId);
    }
}
