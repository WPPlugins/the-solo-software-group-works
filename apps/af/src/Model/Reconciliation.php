<?php
// src/Model/Reconciliation.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Traits\ReadsMoney;
use TSSG\Works\Af\Repository\ReconciliationRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * A statement closed against its ending balance (modules/banking.md 3
 * and 5): the period end, the four figures (statement balance, Books
 * balance, uncleared and the difference), who closed it and when.
 * Written once by ReconciliationService::finish() and frozen; a Works
 * Manager's reopen writes reopened_at and reopened_by once, which is
 * the row's end. Never trashed, and deleteRefusal() says so; named by
 * its account and period end ("Operating Checking through Sep 30,
 * 2026").
 */
class Reconciliation extends AbstractModel
{
    use ReadsMoney;

    protected function fieldTypes(): array
    {
        return [
            'bank_account_id'   => 'fk',
            'statement_id'      => 'fk',
            'period_end'        => 'date',
            'statement_balance' => 'money',
            'ledger_balance'    => 'money',
            'difference'        => 'money',
            'uncleared_total'   => 'money',
            'closed_by'         => 'fk',
            'closed_at'         => 'text',
            'reopened_at'       => 'text',
            'reopened_by'       => 'fk',
        ];
    }

    /** The table has no updated_at; setAutoFields() stamps one that is not written. */
    public static function persistExclude(): array
    {
        return ['updated_at'];
    }

    protected function editableFields(): array
    {
        return [];
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    /** "A reconciliation is reopened, never trashed." (modules/banking.md 3); the repository refuses the same way. */
    public function deleteRefusal(): ?string
    {
        return 'A reconciliation is reopened, never trashed.';
    }

    // -- Reading

    public function account(): ?BankAccount
    {
        return $this->bank_account_id ? BankAccount::find((int) $this->bank_account_id) : null;
    }

    public function currency(): string
    {
        return $this->account()?->currency() ?? AfSettings::currency();
    }

    public function statementBalance(): Money
    {
        return self::moneyOf($this->statement_balance, $this->currency());
    }

    public function ledgerBalance(): Money
    {
        return self::moneyOf($this->ledger_balance, $this->currency());
    }

    public function difference(): Money
    {
        return self::moneyOf($this->difference, $this->currency());
    }

    public function unclearedTotal(): Money
    {
        return self::moneyOf($this->uncleared_total, $this->currency());
    }

    public function isReopened(): bool
    {
        return !empty($this->reopened_at);
    }

    /** "Operating Checking through Sep 30, 2026". */
    public function displayTitle(): string
    {
        $account = $this->account();

        return ($account instanceof BankAccount ? $account->displayTitle() : 'Reconciliation') . ' through ' . FormatUtils::date((string) $this->period_end);
    }

    public function adminUrl(): string
    {
        return $this->id ? admin_url('admin.php?page=tssg-reconcile&id=' . (int) $this->id) : '';
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return ReconciliationRepository::class;
    }
}
