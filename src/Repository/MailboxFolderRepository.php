<?php
// src/Repository/MailboxFolderRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\MailboxFolder;

/**
 * Where reading stands in each folder of a mailbox, one row to a
 * mailbox and a role, which the table's unique index also guarantees.
 * No draft and no trash: a row goes when its mailbox does.
 */
final class MailboxFolderRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_mailbox_folders';
    protected ?string $modelClass = MailboxFolder::class;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    /** @return array<string, MailboxFolder> the mailbox's folders, each by its role */
    public function ofMailbox(int $mailboxId): array
    {
        $rows = $this->execute(
            $this->query()
                ->filter('mailbox_id', $mailboxId)
                ->sortBy('id', 'ASC')
        );

        $folders = [];
        foreach ($rows as $row) {
            $folders[(string) $row->role] = $row;
        }

        return $folders;
    }
}
