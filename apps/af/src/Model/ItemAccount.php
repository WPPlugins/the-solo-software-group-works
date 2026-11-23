<?php
// src/Model/ItemAccount.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Repository\ItemAccountRepository;
use TSSG\Works\Model\AbstractModel;

/**
 * The accounts one Library item posts to (modules/reports.md 3): the
 * income account an invoice line picked from the item credits, and an
 * expense account declared for later. The item is the CRM's and is
 * held as item_ref. Written by Items\ItemAccounts alone, from the
 * panel on the item's page; no draft and no trash, since the row is
 * there while an account is picked and gone when it is cleared.
 */
class ItemAccount extends AbstractModel
{
    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'item_ref'           => 'positive_int',
            'income_account_id'  => 'fk',
            'expense_account_id' => 'fk',
        ];
    }

    /** The panel writes through ItemAccountHandler::save(), never the generic autosave. */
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
        return ItemAccountRepository::class;
    }

    /**
     * An item's income account is changed on the item's page (Items\\ItemAccounts) and never deleted by hand.
     * The list handler takes its class from the request, so the rule
     * is said here, where that handler asks before a trash or a
     * permanent delete.
     */
    public function deleteRefusal(): ?string
    {
        return "An item's income account is changed on the item, never deleted here.";
    }
}
