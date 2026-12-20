<?php
// src/Model/MailboxMember.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\MailboxMemberRepository;

/**
 * One person on a shared mailbox (MAIL.md, Part 4). Mail\Mailboxes
 * writes the rows, on a Works Admin's press, and Mail\TeamMail
 * takes a person off every mailbox once they hold no Works role.
 * No generic save or list action reaches a row.
 */
class MailboxMember extends AbstractModel
{
    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'mailbox_id' => 'fk',
            'user_id'    => 'fk',
            'added_by'   => 'fk',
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

    // -- Repo

    protected static function repositoryClass(): string
    {
        return MailboxMemberRepository::class;
    }
}
