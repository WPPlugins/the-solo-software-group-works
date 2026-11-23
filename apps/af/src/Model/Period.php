<?php
// src/Model/Period.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Repository\PeriodRepository;
use TSSG\Works\Model\AbstractModel;

/**
 * A calendar month of the ledger (LEDGER.md 5.1), materialised the
 * first time an entry is posted into it. locked_at and locked_by
 * follow the one lock date the period service moves; closing_entry_id
 * is set by the year-end close and cleared by a reopen. Updated only
 * by PeriodService, never deleted.
 */
class Period extends AbstractModel
{
    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'starts_on'        => 'date',
            'ends_on'          => 'date',
            'locked_by'        => 'fk',
            'closing_entry_id' => 'fk',
        ];
    }

    // -- State

    public function isLocked(): bool
    {
        return !empty($this->locked_at);
    }

    public function isClosed(): bool
    {
        return (int) ($this->closing_entry_id ?? 0) > 0;
    }

    public function contains(string $date): bool
    {
        return $date >= (string) $this->starts_on && $date <= (string) $this->ends_on;
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return PeriodRepository::class;
    }

    /**
     * A period is closed and reopened, never deleted.
     * The list handler takes its class from the request, so the rule
     * is said here, where that handler asks before a trash or a
     * permanent delete.
     */
    public function deleteRefusal(): ?string
    {
        return 'A period is never deleted. Close or reopen it on the Periods tab.';
    }
}
