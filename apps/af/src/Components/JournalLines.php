<?php
// src/Components/JournalLines.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;

/**
 * The manual entry's lines (modules/ledger.md 7, question 6): the
 * invoice line item's card with a debit and a credit where that has a
 * quantity and a rate, drawn once as a template row that ledger.js
 * clones for the starting rows and every Add line, so the draft lives
 * in the browser until Post sends it whole (LEDGER.md 3.2). The
 * account select carries the live chart grouped by type; the client
 * select on every line asks Party::search() through
 * JournalEntryHandler as the person types (TSSGSearchable's remote
 * source); the job select under it fills with that client's jobs
 * (books-party.js), and the vendor select asks VendorHandler the same
 * way, with the New vendor row every tier that may post an entry gets
 * (modules/vendors.md 4). A Books component rather than the CRM's
 * LineItemSection, so neither app names the other's tags. For a Works
 * Admin the account select's first row creates an account in place
 * through the quick-add modal (TSSGSearchable's event rows, ledger.js).
 */
class JournalLines extends Component
{
    /** @var array<string, array<int, string>> type label => account id => name */
    public array $accountGroups;
    public string $currencySymbol;
    public int $startingRows;
    public bool $canAddAccount;

    public function __construct(array $accountGroups = [], string $currencySymbol = '$', int $startingRows = 2, bool $canAddAccount = false)
    {
        $this->accountGroups  = $accountGroups;
        $this->currencySymbol = $currencySymbol;
        $this->startingRows   = max(1, $startingRows);
        $this->canAddAccount  = $canAddAccount;
    }

    /** The account select's create row, or '' for a person who may not add to the chart. */
    public function addNewJson(): string
    {
        return $this->canAddAccount
            ? (string) wp_json_encode([['label' => 'New account', 'event' => 'account']])
            : '';
    }

    /** The vendor select's create row, which vendors.js answers with the quick-add modal. */
    public function vendorAddNewJson(): string
    {
        return (string) wp_json_encode([['label' => 'New vendor', 'event' => 'vendor']]);
    }

    public function render(): string
    {
        return 'admin.components.journal-lines';
    }
}
