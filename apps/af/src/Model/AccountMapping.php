<?php
// src/Model/AccountMapping.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Repository\AccountMappingRepository;
use TSSG\Works\Model\AbstractModel;

/**
 * One account of another product's chart and what a person decided
 * it is in Books (modules/setup.md 3): mapped to a Books account, or
 * skipped with a reason. Written by Move\AccountMappings alone, from
 * the Chart of accounts card's table; no draft and no trash, since a
 * mapping is changed in place and never thrown away.
 *
 * origin says who chose the account: a person, or the assistant's
 * suggestion a person then kept (AI_IN_BOOKS.md 3.11). A row whose
 * Books account was deleted keeps its name and reads as not mapped.
 */
class AccountMapping extends AbstractModel
{
    public const ACTION_MAP  = 'map';
    public const ACTION_SKIP = 'skip';

    public const ORIGIN_USER      = 'user';
    public const ORIGIN_ASSISTANT = 'assistant';

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'source'          => 'plaintext',
            'external_key'    => 'plaintext',
            'external_name'   => 'text',
            'external_code'   => 'plaintext',
            'external_type'   => 'plaintext',
            'external_detail' => 'plaintext',
            'action'          => 'plaintext',
            'account_id'      => 'fk',
            'reason'          => 'plaintext',
            'origin'          => 'plaintext',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'source'          => ['required' => true, 'max_length' => 40],
            'external_name'   => ['required' => true, 'max_length' => 255],
            'external_code'   => ['max_length' => 50],
            'external_type'   => ['max_length' => 60],
            'external_detail' => ['max_length' => 100],
            'reason'          => ['max_length' => 255],
        ];
    }

    /** The card's table writes through MoveBooksHandler, never the generic autosave. */
    protected function editableFields(): array
    {
        return [];
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- What the row says

    public function isSkipped(): bool
    {
        return (string) $this->action === self::ACTION_SKIP;
    }

    /** Mapped to an account that is still there. */
    public function isMapped(): bool
    {
        return !$this->isSkipped() && (int) ($this->account_id ?? 0) > 0;
    }

    /** The Books account the row stands for, or null where it is skipped or its account has gone. */
    public function account(): ?Account
    {
        if (!$this->isMapped()) {
            return null;
        }

        $account = Account::find((int) $this->account_id);

        return $account instanceof Account ? $account : null;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return AccountMappingRepository::class;
    }

    /**
     * A mapping is the record of where another product's account went (Move\\AccountMappings), changed on the move page and never deleted by hand.
     * The list handler takes its class from the request, so the rule
     * is said here, where that handler asks before a trash or a
     * permanent delete.
     */
    public function deleteRefusal(): ?string
    {
        return 'A mapping is kept with the move. Change it on the Move from QuickBooks page.';
    }
}
