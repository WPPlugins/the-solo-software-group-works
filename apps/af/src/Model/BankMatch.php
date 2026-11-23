<?php
// src/Model/BankMatch.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Traits\ReadsMoney;
use TSSG\Works\Af\Repository\BankMatchRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\Money;

/**
 * One leg of a split match (modules/banking.md 3): a statement line
 * explained by several journal legs, one deposit covering three
 * payments among them, each row the share one leg explains.
 * ReviewService writes a line's rows whole on confirm and drops them
 * on undo; a row is never edited and the table has no updated_at.
 */
class BankMatch extends AbstractModel
{
    use ReadsMoney;

    protected function fieldTypes(): array
    {
        return [
            'bank_line_id'    => 'fk',
            'entry_id'        => 'fk',
            'journal_line_id' => 'fk',
            'amount'          => 'money',
            'matched_by'      => 'fk',
        ];
    }

    /** The table has no updated_at; setAutoFields() stamps one that is not written. */
    public static function persistExclude(): array
    {
        return ['updated_at'];
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    public function amount(): Money
    {
        return self::moneyOf($this->amount, AfSettings::currency());
    }

    protected static function repositoryClass(): string
    {
        return BankMatchRepository::class;
    }

    /**
     * A match goes with its line's undo (ReviewService::undo()) and never by itself.
     * The list handler takes its class from the request, so the rule
     * is said here, where that handler asks before a trash or a
     * permanent delete.
     */
    public function deleteRefusal(): ?string
    {
        return "A match is dropped with its line's undo, never deleted by itself.";
    }
}
