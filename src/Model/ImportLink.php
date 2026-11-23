<?php
// src/Model/ImportLink.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\ImportLinkRepository;

/**
 * One row of a move's record (MOVE.md, The record): what a file
 * called a thing, and the Works record it became. Written by
 * Move\ImportLinks alone, from a card's run; no draft and no trash,
 * and no screen edits one.
 *
 * The outcome says how the record came to be linked: created by the
 * move, linked to one Works already held, or left: a credit a person
 * chose not to bring in, one the site could not hold, or a row of a
 * kind its card does not read, whose target is the client or vendor
 * it belongs to where Works has one.
 */
class ImportLink extends AbstractModel
{
    public const OUTCOME_CREATED = 'created';
    public const OUTCOME_LINKED  = 'linked';
    public const OUTCOME_LEFT    = 'left';

    /**
     * Why a row was left: the person's choice, a record this site
     * has no place for, or a row of a kind the card does not read (a
     * journal entry on an aging report), which is written down with
     * its amount so a later card can say what it explains.
     */
    public const LEFT_CHOICE      = 'choice';
    public const LEFT_UNAVAILABLE = 'unavailable';
    public const LEFT_UNREAD      = 'unread';

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'target_id'  => 'positive_int',
            'created_by' => 'fk',
        ];
    }

    /** Nothing is written through the generic autosave. */
    /**
     * A link is never deleted (MOVE.md, The record): it is what stops
     * a row being imported twice, and a record deleted on purpose
     * keeps its key here so it does not come back with the next
     * export. The list handler takes its class from the request, so
     * the rule is said here, where that handler asks.
     */
    public function deleteRefusal(): ?string
    {
        return 'The record of a move is kept. It is what stops a row being imported twice.';
    }

    protected function editableFields(): array
    {
        return [];
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- What the row says

    public function isLeft(): bool
    {
        return (string) $this->outcome === self::OUTCOME_LEFT;
    }

    /** True once the record was deleted for good: the key stays, the name does not. */
    public function isForgotten(): bool
    {
        return (string) ($this->external_name ?? '') === '';
    }

    /**
     * What a later card wants from this row, as the card that wrote
     * it kept it.
     */
    public function carried(): array
    {
        $carried = json_decode((string) ($this->carried ?? ''), true);

        return is_array($carried) ? $carried : [];
    }

    /**
     * The record the row became, trashed or not, or null when its
     * class is not in this build or the record is gone.
     */
    public function target(): ?AbstractModel
    {
        $class = (string) ($this->target_type ?? '');

        if ($class === '' || !class_exists($class) || !is_subclass_of($class, AbstractModel::class)) {
            return null;
        }

        return $class::findAny((int) $this->target_id);
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return ImportLinkRepository::class;
    }
}
