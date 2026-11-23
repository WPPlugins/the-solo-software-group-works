<?php
// src/Model/BankStatement.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Traits\ReadsMoney;
use TSSG\Works\Af\Repository\BankStatementRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * One import or one pull for an account (modules/banking.md 3): the
 * file's kind and name, the period and the balances the parse carried,
 * the line and duplicate counts and who imported it. Written once by
 * ImportService::run() or the nightly pull and never changed or
 * deleted; its lines are the record, and deleteRefusal() says so. It
 * is named by its account and period ("Operating Checking, Sep 1 to
 * Sep 30, 2026"), since no Banking record carries a reference number.
 */
class BankStatement extends AbstractModel
{
    use ReadsMoney;

    public const KIND_CSV  = 'csv';
    public const KIND_XLSX = 'xlsx';
    public const KIND_ODS  = 'ods';
    public const KIND_OFX  = 'ofx';
    public const KIND_QFX  = 'qfx';
    public const KIND_PDF  = 'pdf';
    public const KIND_API  = 'api';

    public const KIND_LABELS = [
        self::KIND_CSV  => 'CSV',
        self::KIND_XLSX => 'Excel',
        self::KIND_ODS  => 'Spreadsheet',
        self::KIND_OFX  => 'OFX',
        self::KIND_QFX  => 'QFX',
        self::KIND_PDF  => 'PDF',
        self::KIND_API  => 'Pulled',
    ];

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'bank_account_id'  => 'fk',
            'import_format_id' => 'fk',
            'file_kind'        => 'plaintext',
            'file_name'        => 'text',
            'period_start'     => 'date',
            'period_end'       => 'date',
            'opening_balance'  => 'money',
            'ending_balance'   => 'money',
            'line_count'       => 'count',
            'duplicate_count'  => 'count',
            'imported_by'      => 'fk',
        ];
    }

    protected function editableFields(): array
    {
        return [];
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    /** "A statement is kept with its lines." (modules/banking.md 3); the repository refuses the same way. */
    public function deleteRefusal(): ?string
    {
        return 'A statement is kept with its lines.';
    }

    // -- Reading

    public function currency(): string
    {
        return $this->account()?->currency() ?? AfSettings::currency();
    }

    public function account(): ?BankAccount
    {
        return $this->bank_account_id ? BankAccount::find((int) $this->bank_account_id) : null;
    }

    public function openingBalance(): ?Money
    {
        return $this->opening_balance === null || $this->opening_balance === '' ? null : self::moneyOf($this->opening_balance, $this->currency());
    }

    public function endingBalance(): ?Money
    {
        return $this->ending_balance === null || $this->ending_balance === '' ? null : self::moneyOf($this->ending_balance, $this->currency());
    }

    public function kindLabel(): string
    {
        return self::KIND_LABELS[(string) ($this->file_kind ?? '')] ?? '';
    }

    /** "Sep 1 to Sep 30, 2026", or the import date while the file carried no period. */
    public function periodLabel(): string
    {
        $start = (string) ($this->period_start ?? '');
        $end   = (string) ($this->period_end ?? '');

        if ($start !== '' && $end !== '') {
            return FormatUtils::date($start, 'M j') . ' to ' . FormatUtils::date($end);
        }
        if ($end !== '') {
            return 'through ' . FormatUtils::date($end);
        }

        return 'imported ' . FormatUtils::date((string) $this->created_at);
    }

    /** "Operating Checking, Sep 1 to Sep 30, 2026". */
    public function displayTitle(): string
    {
        $account = $this->account();

        return ($account instanceof BankAccount ? $account->displayTitle() : 'Statement') . ', ' . $this->periodLabel();
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return BankStatementRepository::class;
    }
}
