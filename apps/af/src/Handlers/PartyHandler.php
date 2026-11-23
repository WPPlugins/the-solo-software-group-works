<?php
// src/Handlers/PartyHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Expenses\PartyJobs;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\Party;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * The CRM's clients and their jobs for a Books field, through the
 * Party contract and never a CRM class (modules/expenses.md 6, 15
 * question 14): the client search the journal editor's line and the
 * expense editor's Client field share, moved here from the journal
 * handler so a Works User's expense can name a client while the
 * action name stays, and the job select under a chosen client. Both
 * answer the shape the remote searchable select and a plain select
 * read.
 */
final class PartyHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_af_party';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_party_search' => 'search',
            'tssg_af_party_jobs'   => 'jobs',
        ];
    }

    /**
     * POST: term. The closest clients by name or email, at most twenty,
     * as options for the remote searchable select.
     *
     * @return array{options: list<array{value: int, label: string}>}
     */
    public static function search(): array
    {
        $term = trim(self::requireString('term'));

        if (mb_strlen($term) < 2) {
            throw new AjaxException('Type two or more letters.');
        }

        $party = Apps::provider(Party::class);
        if (!$party instanceof Party) {
            throw new AjaxException('No client source is installed.');
        }

        $options = [];
        foreach ($party->search($term, 20) as $snapshot) {
            $options[] = [
                'value' => (int) $snapshot->id,
                'label' => $snapshot->displayName . ($snapshot->isBusiness ? ' (Business)' : ''),
            ];
        }

        return ['options' => $options];
    }

    /**
     * POST: client_ref. The client's live jobs, newest first, as the
     * Job select's options; an empty list for a client with none.
     *
     * @return array{options: list<array{value: int, label: string}>}
     */
    public static function jobs(): array
    {
        $clientRef = self::requireInt('client_ref');

        return ['options' => (new PartyJobs())->optionsFor($clientRef)];
    }
}
