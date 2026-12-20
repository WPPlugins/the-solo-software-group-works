<?php
// src/Model/MailThread.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Mail\Mailboxes;
use TSSG\Works\Repository\MailThreadRepository;

/**
 * A conversation in one mailbox (MAIL.md, Part 7, Threading). The
 * sync makes one, through Mail\Threader, for an email that answers
 * nothing Works holds, and Mail\Conversations changes where it
 * stands when a person presses Done, Spam or Assign. No generic save
 * or list action reaches a row.
 *
 * Whoever may open its mailbox may open it (canActOn()).
 *
 * filed says it is filed on at least one record (MAIL.md, Part 11,
 * Filing). Mail\Filing keeps it with the links: set by the first,
 * cleared with the last.
 */
class MailThread extends AbstractModel implements RowScoped
{
    public const STATE_OPEN  = 'open';
    public const STATE_DONE  = 'done';
    public const STATE_SPAM  = 'spam';
    public const STATE_TRASH = 'trash';

    public const STATES = [self::STATE_OPEN, self::STATE_DONE, self::STATE_SPAM, self::STATE_TRASH];

    /** The Inbox tab a conversation is listed under, by who it is with. */
    public const KIND_CLIENT = 'client';
    public const KIND_NEW    = 'new';
    public const KIND_OTHER  = 'other';

    public const KINDS = [self::KIND_CLIENT, self::KIND_NEW, self::KIND_OTHER];

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'mailbox_id'  => 'fk',
            'assigned_to' => 'fk',
            'filed'       => 'bool',
        ];
    }

    /** Nothing is written through the generic autosave. */
    protected function editableFields(): array
    {
        return [];
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    /**
     * A conversation is what a mailbox holds, read from its server.
     * No delete here removes one, since the next visit would only
     * read it again. It leaves Works with its mailbox, or, filed on
     * no record, by auto-clean or an erasure, through
     * MailItemRepository::forgetUnfiled().
     */
    public function deleteRefusal(): ?string
    {
        return 'A conversation is kept while its mailbox is.';
    }

    public function displayTitle(): string
    {
        return (string) $this->subject !== '' ? (string) $this->subject : '(no subject)';
    }

    // -- What the row says

    /** The tab it is listed under: other until the judge has looked at it. */
    public function kind(): string
    {
        $kind = (string) ($this->sender_kind ?? '');

        return in_array($kind, self::KINDS, true) ? $kind : self::KIND_OTHER;
    }

    public function isOpen(): bool
    {
        return (string) $this->state === self::STATE_OPEN;
    }

    public function isFiled(): bool
    {
        return (int) ($this->filed ?? 0) === 1;
    }

    // -- Who may open it

    public function mailbox(): ?Mailbox
    {
        return Mailboxes::find((int) $this->mailbox_id);
    }

    /**
     * A conversation is its mailbox's (decision 211, which replaced
     * decision 10): whoever may open the mailbox reads and answers it,
     * a shared mailbox's members and the Works Admins, a work email's
     * own holder and an admin only while they have taken it over, and
     * nobody else, whatever record it is filed on. A record's
     * Conversation panel and the Mail page narrowed to a record list
     * only what this answers yes to.
     */
    public function canActOn(string $ability, int $userId): bool
    {
        $mailbox = $this->mailbox();

        // Manage is the mailbox's own word for a Works Admin's
        // presses. On a conversation every ability is reading and
        // answering its mail.
        return $mailbox !== null && $mailbox->canActOn($ability === 'manage' ? 'edit' : $ability, $userId);
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return MailThreadRepository::class;
    }
}
