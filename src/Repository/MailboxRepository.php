<?php
// src/Repository/MailboxRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\Mailbox;

/**
 * Repository for the business's mailboxes. A connected mailbox is a
 * row out of the trash; a disconnected one stays in it while the
 * Messages log names it, so every read here says which of the two it
 * wants. find() answers either, as it does for every model.
 */
final class MailboxRepository extends AbstractRepository
{
    protected string $table = 'tssg_works_mailboxes';
    protected ?string $modelClass = Mailbox::class;

    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        // Mailboxes are listed by Mail\Mailboxes, never by a list page.
    }

    /** @return Mailbox[] the connected mailboxes, oldest first */
    public function connected(): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->sortBy('id', 'ASC')
        );
    }

    /** The connected mailbox at an address, or null. */
    public function connectedAt(string $address): ?Mailbox
    {
        $rows = $this->execute(
            $this->query()
                ->filter('address', $address)
                ->excludeDeleted()
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * The newest disconnected row at an address, or null. Connecting
     * the address again takes that row back out of the trash, so the
     * sends the log holds for it and the ones to come name one
     * mailbox.
     */
    public function disconnectedAt(string $address): ?Mailbox
    {
        $rows = $this->execute(
            $this->query()
                ->filter('address', $address)
                ->where('deleted_at IS NOT NULL')
                ->sortBy('id', 'DESC')
                ->limit(1)
        );

        return $rows[0] ?? null;
    }
}
