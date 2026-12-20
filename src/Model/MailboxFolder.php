<?php
// src/Model/MailboxFolder.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\MailboxFolderRepository;

/**
 * Where reading stands in one folder of a mailbox (MAIL.md, Part 7,
 * The sync). Mail\MailSync is its only writer: it makes the row the
 * first time it meets the folder and moves the row's numbers on at
 * the end of each visit. No screen edits one.
 */
class MailboxFolder extends AbstractModel
{
    public const ROLE_INBOX   = 'inbox';
    public const ROLE_SENT    = 'sent';
    public const ROLE_JUNK    = 'junk';
    public const ROLE_ARCHIVE = 'archive';
    public const ROLE_TRASH   = 'trash';

    /**
     * The roles Works follows, in the order a visit reads them: the
     * Inbox first, so what a person is waiting for is never behind
     * anything else.
     */
    public const ROLES = [
        self::ROLE_INBOX,
        self::ROLE_SENT,
        self::ROLE_JUNK,
        self::ROLE_ARCHIVE,
        self::ROLE_TRASH,
    ];

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'mailbox_id' => 'fk',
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
     * The row is the sync's own bookmark. Deleted, the next visit
     * would start the folder again from the day reading began.
     */
    public function deleteRefusal(): ?string
    {
        return 'Works keeps this to know where reading the mailbox stands.';
    }

    // -- What the row says

    /**
     * Whether the server has renumbered the folder, or keeps it
     * somewhere else, since the last visit: either way the numbers
     * Works holds for its emails mean nothing there any more.
     */
    public function movedTo(string $path, int $uidValidity): bool
    {
        return (string) $this->path !== $path || (int) $this->uid_validity !== $uidValidity;
    }

    /**
     * Whether the folder stands exactly where the last visit left it.
     *
     * @param array{messages: int, uid_next: int, uid_validity: int, unseen: int} $status
     */
    public function standsAt(array $status): bool
    {
        return (int) $this->uid_validity === $status['uid_validity']
            && (int) $this->uid_next === $status['uid_next']
            && (int) $this->messages === $status['messages']
            && (int) $this->unseen === $status['unseen'];
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return MailboxFolderRepository::class;
    }
}
