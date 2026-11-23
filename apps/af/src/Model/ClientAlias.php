<?php
// src/Model/ClientAlias.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Repository\ClientAliasRepository;
use TSSG\Works\Model\AbstractModel;

/**
 * A merged CRM client and the one that survived it (LEDGER.md 3.2).
 * Lines keep the client_ref they were posted with; reports fold a
 * merged client's lines under the survivor through this map.
 * Append-only: the repository refuses update() and the deletes.
 */
class ClientAlias extends AbstractModel
{
    /** The table has no updated_at; setAutoFields() stamps one that is not written. */
    public static function persistExclude(): array
    {
        return ['updated_at'];
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return ClientAliasRepository::class;
    }

    /**
     * An alias is the record of a merge and is never deleted by hand.
     * The list handler takes its class from the request, so the rule
     * is said here, where that handler asks before a trash or a
     * permanent delete.
     */
    public function deleteRefusal(): ?string
    {
        return 'A client alias is the record of a merge and is kept.';
    }
}
