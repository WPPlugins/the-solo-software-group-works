<?php
// src/Handlers/DocumentPostHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Components\PostingPanel;
use TSSG\Works\Af\Ledger\DocumentPoster;
use TSSG\Works\Af\Ledger\DocumentRevision;
use TSSG\Works\Af\Ledger\LedgerPoster;
use TSSG\Works\Af\Ledger\PostsToLedger;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Af\Model\MileageTrip;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Model\AbstractModel;

/**
 * Post now on the expense, bill and trip editors, and the request
 * each sends as its page is left (modules/expenses.md 5 and 6). What
 * a person saves in an editor waits (DocumentPoster::EDITS_WAIT_FOR_WALK);
 * this posts it at once, the walk's step for one document through
 * DocumentPoster::immediate(): a live document posts its state, a
 * trashed or voided one reverses what stands, and a document already
 * at its state posts nothing. The answer is the Posting panel drawn
 * again, or the refusal with the ledger's sentence. The floor is the
 * field tier, since a Servicer posts their own trip; the expense's and
 * the bill's are raised to the core tier by the dispatched action, and
 * a trip's answers only for a person who may act on the row.
 */
final class DocumentPostHandler extends AbstractAjaxHandler
{
    public const EXPENSE_POST = 'tssg_af_expense_post';
    public const BILL_POST    = 'tssg_af_bill_post';
    public const TRIP_POST    = 'tssg_af_trip_post';

    private const CORE_ACTIONS = [self::EXPENSE_POST, self::BILL_POST];

    /**
     * How long a parting post waits for the saves sent beside it:
     * the whole wait in seconds, the pause between two looks in
     * microseconds, and the looks in a row that must read the same.
     * Beacons leave the page together and land within a moment of
     * each other, so a document that reads the same for a second has
     * its saves; the cap keeps a slow host's request short.
     */
    private const SETTLE_SECONDS     = 4.0;
    private const SETTLE_PAUSE       = 500000;
    private const SETTLE_QUIET_LOOKS = 2;

    protected static function nonceAction(): string
    {
        return 'tssg_af_document_post';
    }

    protected static function actions(): array
    {
        return [
            self::EXPENSE_POST => 'expense',
            self::BILL_POST    => 'bill',
            self::TRIP_POST    => 'trip',
        ];
    }

    protected static function capability(): string
    {
        return in_array(self::dispatchedAction(), self::CORE_ACTIONS, true)
            ? Access::CAP_CORE
            : Access::capabilityForHandler(static::class);
    }

    /** POST: model_id, the expense; settle, from a page that went mid-save. */
    public static function expense(): array
    {
        $expense = self::requireModel(Expense::class, 'model_id');

        return self::postNow($expense, DocumentPanelHandler::EXPENSE_POSTING);
    }

    /** POST: model_id, the bill. */
    public static function bill(): array
    {
        $bill = self::requireModel(Bill::class, 'model_id');

        return self::postNow($bill, DocumentPanelHandler::BILL_POSTING);
    }

    /** POST: model_id, the trip; refused for a person who may not act on the row. */
    public static function trip(): array
    {
        $trip = self::requireModel(MileageTrip::class, 'model_id');

        if (!Access::canActOn($trip, 'manage')) {
            throw new AjaxException('You do not have permission to do that.', 403);
        }

        return self::postNow($trip, DocumentPanelHandler::TRIP_POSTING);
    }

    /**
     * The document once the saves a leaving page sent beside this
     * request are in: read again every SETTLE_PAUSE until it has read
     * the same SETTLE_QUIET_LOOKS times running, or SETTLE_SECONDS
     * are spent. Nobody waits on the answer, which went out as a
     * beacon. A save that lands later still leaves the document
     * Pending for the hourly walk, as any missed post does.
     */
    private static function settled(AbstractModel&PostsToLedger $document): AbstractModel&PostsToLedger
    {
        $deadline = microtime(true) + self::SETTLE_SECONDS;
        $seen     = null;
        $quiet    = 0;

        do {
            usleep(self::SETTLE_PAUSE);

            $fresh = $document::find((int) $document->id);
            if (!$fresh instanceof AbstractModel || !$fresh instanceof PostsToLedger) {
                break;
            }

            $document = $fresh;
            $state    = self::stateOf($document);
            $quiet    = $state === $seen ? $quiet + 1 : 0;
            $seen     = $state;
        } while ($quiet < self::SETTLE_QUIET_LOOKS && microtime(true) < $deadline);

        return $document;
    }

    /** What decides a document's posting, as one value: its revision, and whether it counts and stands. */
    private static function stateOf(AbstractModel&PostsToLedger $document): string
    {
        return DocumentRevision::of($document->postingFingerprint())
            . ($document->isDraft() ? ':draft' : '')
            . ($document->isPostable() ? '' : ':out');
    }

    /**
     * The walk's step for one document, then the Posting panel drawn
     * again; a failure answers the ledger's sentence. A page that went
     * while its saves were still on their way sends settle: this
     * request may be read ahead of them, so it waits for the document
     * to stop changing before it posts (settled()).
     */
    private static function postNow(AbstractModel&PostsToLedger $document, string $panelAction): array
    {
        if (self::optionalBool('settle')) {
            $document = self::settled($document);
        }

        $poster = DocumentPoster::immediate();
        $result = $document->isPostable() ? $poster->post($document) : $poster->void($document);

        if ($result === LedgerPoster::FAILED) {
            throw new AjaxException($document->referenceLabel() . ' did not post. ' . $poster->lastFailure(), 400);
        }

        $panel = new PostingPanel($document, $panelAction);

        return [
            'message' => $result === LedgerPoster::POSTED ? 'Posted to the books.' : 'Nothing new to post.',
            'posted'  => $result === LedgerPoster::POSTED,
            'html'    => $panel->shouldRender() ? tssg_works_render_view($panel->render(), $panel->data()) : '',
        ];
    }
}
