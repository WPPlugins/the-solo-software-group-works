<?php
// src/Events/Billing/ItemSnapshot.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

/**
 * A thing the business sells, as another app may read it: what a
 * report needs to name an item and what a panel needs to say which
 * item it is, and nothing of the lines that used it (the CRM's
 * CRM_V2.md 12, the Books repo's modules/reports.md 5).
 * Contracts\Items hands these out. Books stores the id in item_ref
 * on a journal line and in its own table of the account an item
 * posts to, and reads the name back through the contract at render
 * time, never from a copy.
 *
 * The kind is the CRM's own word (service, product) and the default
 * rate a decimal string, or null where an item is priced on the day.
 * A trashed item is still handed out by find(), with trashed set,
 * because a posted line outlives the item it was picked from.
 */
final class ItemSnapshot extends AbstractSnapshot
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $kind,
        public readonly ?string $unit,
        public readonly ?string $defaultRate,
        public readonly bool $taxable,
        public readonly bool $active,
        public readonly bool $trashed,
    ) {
    }

    public function fingerprint(): array
    {
        return [
            'id'   => $this->id,
            'name' => $this->name,
            'kind' => $this->kind,
        ];
    }
}
