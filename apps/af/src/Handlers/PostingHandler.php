<?php
// src/Handlers/PostingHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Af\Tasks\ReconcileBillingPostings;
use TSSG\Works\Af\Tasks\ReconcileDocumentPostings;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Tasks\SchedulerRunner;

/**
 * Post now (modules/ledger.md 6): the Posting issues panel's button
 * asks the scheduler for an immediate tick with both reconciliation
 * walks forced, the CRM's and Books' own documents', the way a
 * send-now drains the queue; the documents' walk is what posts what
 * a person saved in an expense's, a bill's or a trip's editor ahead
 * of the hour (DocumentPoster, an editor's saves wait). The tick runs
 * as this request finishes, after the answer has gone out, so the
 * answer reports what waits now and the page reads the result on its
 * reload.
 */
final class PostingHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_af_posting';
    }

    protected static function actions(): array
    {
        return ['tssg_af_posting_run' => 'run'];
    }

    public static function run(): array
    {
        SchedulerRunner::requestImmediateTick(ReconcileBillingPostings::class);
        SchedulerRunner::requestImmediateTick(ReconcileDocumentPostings::class);

        return [
            'message'  => 'Posting started. The page reloads in a moment.',
            'unposted' => (new PostingRepository())->countUnposted(ReconcileBillingPostings::INTERVAL_SECONDS),
        ];
    }
}
