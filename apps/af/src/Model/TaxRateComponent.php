<?php
// src/Model/TaxRateComponent.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Repository\JournalLineRepository;
use TSSG\Works\Af\Repository\TaxRateComponentRepository;
use TSSG\Works\Af\Tax\Percent;
use TSSG\Works\Model\AbstractModel;

/**
 * One agency's share of a rate, with the dates it applies
 * (modules/taxes.md 3): the screens call it a part. A change in a
 * percentage closes the part the day before and opens the next one,
 * never an edit, so an old invoice keeps its split; percent, agency,
 * the first day and the account freeze once a journal line names the
 * row, which the repository holds, while the name, the order and the
 * last day stay open. liability_account_id copies the agency's
 * sub-account, which is what the poster reads. Nothing here autosaves:
 * every change is a TaxService call, logged against the rate.
 */
class TaxRateComponent extends AbstractModel
{
    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'rate_id'              => 'fk',
            'agency_id'            => 'fk',
            'name'                 => 'text',
            'percent'              => 'plaintext',
            'effective_from'       => 'date',
            'effective_to'         => 'date',
            'liability_account_id' => 'fk',
            'sort_order'           => 'count',
        ];
    }

    protected function editableFields(): array
    {
        return [];
    }

    protected function displayTitleField(): string
    {
        return 'name';
    }

    // -- Reading

    public function percent(): string
    {
        return Percent::normalise($this->percent ?? '0') ?? '0.0000';
    }

    /** "SC State 6%". */
    public function label(): string
    {
        return trim((string) ($this->name ?? '')) . ' ' . Percent::label($this->percent());
    }

    /** In force on a date: begun on or before it, and not ended before it; effective_to is the last day, inclusive. */
    public function appliesOn(string $date): bool
    {
        $from = (string) ($this->effective_from ?? '');
        $to   = (string) ($this->effective_to ?? '');

        return $from !== '' && $from <= $date && ($to === '' || $to >= $date);
    }

    /** Ended before a date: what the rate page lists under Past percentages. */
    public function endedBefore(string $date): bool
    {
        $to = (string) ($this->effective_to ?? '');

        return $to !== '' && $to < $date;
    }

    /** True once a journal line names the part, which freezes its percent, agency, first day and account. */
    public function isUsed(): bool
    {
        return $this->id && (new JournalLineRepository())->countForComponent((int) $this->id) > 0;
    }

    public function rate(): ?TaxRate
    {
        return $this->rate_id ? TaxRate::find((int) $this->rate_id) : null;
    }

    public function agency(): ?TaxAgency
    {
        return $this->agency_id ? TaxAgency::find((int) $this->agency_id) : null;
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return TaxRateComponentRepository::class;
    }

    /**
     * A part of a rate is ended or removed on its rate's page (TaxService), which keeps a rate from being left with no part.
     * The list handler takes its class from the request, so the rule
     * is said here, where that handler asks before a trash or a
     * permanent delete.
     */
    public function deleteRefusal(): ?string
    {
        return "A part of a rate is ended or removed on the rate's page.";
    }
}
