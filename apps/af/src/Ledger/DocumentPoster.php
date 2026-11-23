<?php
// src/Ledger/DocumentPoster.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Model\VendorCredit;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\Log;

/**
 * How a Books document reaches the ledger (modules/expenses.md 5): on
 * promotion, on a fingerprint change and on restore, post() hands
 * LedgerPoster::postUnit() a PostingUnit keyed by the document's type,
 * id and DocumentRevision, with DocumentMapper's draft; the engine's
 * keyed() rules then reverse the live entry and post the new one, post
 * nothing while the ledger already stands at the state, and post a
 * state again under a repeat key when the document comes back to it;
 * a document with nothing left to post (its lines all gone) reverses
 * what stood for it the same way a trash does. On trash and on void,
 * void() hands in a unit with no draft, keyed void: plus the live
 * revision, which reverses what stands. Nothing
 * posts twice, and nothing posts until Books setup is finished or
 * while the document is a draft; the hourly walk is the truth and the model
 * hooks are the fast path. The fast path posts at once whatever is
 * saved outside an editor: a trash, a void, a restore, a document the
 * assistant, a worklist or a repeat wrote whole. What a person saves
 * in an editor waits (EDITS_WAIT_FOR_WALK) until they leave the page,
 * press Post now on the Posting panel (DocumentPostHandler, through
 * immediate()), or the walk runs, so an expense composed over several
 * saves writes one entry, and a later sitting one correction, rather
 * than a reversal and a repost for every field.
 */
final class DocumentPoster
{
    /**
     * Whether what a person saves in an editor waits for them to
     * leave the page, for Post now or for the hourly walk rather than
     * posting on every save (modules/expenses.md 5): a new document's
     * first entry, since 11 November 2026, as well as a change to one
     * that has posted. Every other request posts at once: the walk,
     * the recurring tasks, a worklist's Confirm, the assistant's
     * tools, a payment that settles a bill. False restores the post
     * on every save.
     */
    public const EDITS_WAIT_FOR_WALK = true;

    /**
     * The requests an editor saves through: core's autosave
     * (ModelSaveHandler), the expense's and the bill's line handlers
     * (a trip has no lines), and the Repeat section's, which saves the
     * document whole. Approve is not among them: it releases a held
     * copy, which posts at once.
     */
    private const EDITOR_ACTIONS = [
        'tssg_autosave_field',
        'tssg_af_expense_line',
        'tssg_af_bill_line',
        'tssg_af_recurring_set_up',
        'tssg_af_recurring_skip',
        'tssg_af_recurring_stop',
    ];

    private LedgerPoster $poster;
    private DocumentMapper $mapper;
    private ChartService $chart;
    private PostingRepository $postings;

    /** True for a poster that posts every change at once whatever request it runs in (immediate()). */
    private bool $postsEdits;

    /** Why the last post() or void() failed, '' while nothing has. */
    private string $lastFailure = '';

    public function __construct(?LedgerPoster $poster = null, ?DocumentMapper $mapper = null, bool $postsEdits = false)
    {
        $this->chart      = new ChartService();
        $this->poster     = $poster ?? new LedgerPoster();
        $this->mapper     = $mapper ?? new DocumentMapper($this->chart);
        $this->postings   = new PostingRepository();
        $this->postsEdits = $postsEdits;
    }

    /** A poster that posts every change at once: the walk's, Post now's and the one an editor sends as its page is left. */
    public static function immediate(): self
    {
        return new self(null, null, true);
    }

    /** POSTED, SKIPPED or FAILED, as LedgerPoster answers. */
    public function post(AbstractModel&PostsToLedger $document): string
    {
        $this->lastFailure = '';

        if (!$document->isPostable()) {
            Log::debug('[af] ' . self::logName($document) . ' is a draft, trashed or voided; nothing posted');

            return LedgerPoster::SKIPPED;
        }

        if (!BooksSetup::isLive()) {
            Log::debug('[af] Books setup is not finished; ' . self::logName($document) . ' waits for the walk');

            return LedgerPoster::SKIPPED;
        }

        if (self::EDITS_WAIT_FOR_WALK && $this->editsWait()) {
            Log::debug('[af] ' . self::logName($document) . ' was saved in its editor; it posts when the page is left');

            return LedgerPoster::SKIPPED;
        }

        try {
            $draft = $this->mapper->draftFor($document);
        } catch (LedgerException $e) {
            Log::debug('[af] ' . self::logName($document) . ' did not map: ' . $e->getMessage());
            $this->lastFailure = $e->getMessage();

            return LedgerPoster::FAILED;
        }

        if ($draft === null) {
            return $this->void($document);
        }

        $unit = new PostingUnit(
            $document->postingSourceType(),
            (int) $document->id,
            $this->revisionFor($document),
            $draft,
            $document->postingLabel(),
            $document->postingDate(),
            $document instanceof Bill ? ($document->due_date ?: null) : null,
            $document->postingReference()
        );

        return $this->remember($this->poster->postUnit($unit));
    }

    /**
     * True while one of the editor's requests is being dispatched and
     * this poster is not immediate(). The document's state is not
     * asked: a save that leaves the ledger where it stands would post
     * nothing anyway. The scheduler's tick is not the editor: an
     * answer sent with wp_send_json() dies inside the request's
     * action, so that action still reads as running when the tick
     * runs on shutdown, and what a task saves there (a repeat's copy)
     * posts at once.
     */
    private function editsWait(): bool
    {
        if ($this->postsEdits || !function_exists('doing_action') || doing_action('shutdown')) {
            return false;
        }

        foreach (self::EDITOR_ACTIONS as $action) {
            if (doing_action('wp_ajax_' . $action)) {
                return true;
            }
        }

        return false;
    }

    // -- The key a state posts under

    /**
     * The key the document's state posts under: its DocumentRevision,
     * and for a bill or a vendor credit from before the Books start
     * date that revision under opening:, so Posting::isOpening()
     * answers for it as for an invoice's opening receivable
     * (modules/setup.md 3 and 5).
     *
     * The revision column has no room for a repeat mark after that
     * prefix, so an opening document cannot come back to a state as
     * revision~2 the way every other document does. A state that
     * posted once and was reversed since (a total corrected and
     * corrected back, a bill trashed and restored) posts again under
     * its fingerprint with the count of the times it has posted in
     * it. The state the ledger stands at answers its own key, which
     * the engine reads as a duplicate delivery.
     */
    public function revisionFor(AbstractModel&PostsToLedger $document): string
    {
        $fingerprint = $document->postingFingerprint();

        if (!($document instanceof Bill || $document instanceof VendorCredit) || !$document->isOpening()) {
            return DocumentRevision::of($fingerprint);
        }

        $type = $document->postingSourceType();
        $id   = (int) $document->id;
        $live = $this->poster->standingRevision($type, $id);
        $key  = '';

        for ($time = 1; $time < 100; $time++) {
            $key = Posting::OPENING_PREFIX . DocumentRevision::of($time === 1 ? $fingerprint : $fingerprint + ['again' => $time]);
            $row = $this->postings->findByKey($type, $id, $key);

            if ($row === null || !$row->isPosted() || $key === $live) {
                break;
            }
        }

        return $key;
    }

    /**
     * Whether a completed posting row is the document as it stands:
     * the row's revision is the one this state posts under, a repeat
     * mark aside. What the Posting panel reads as Posted.
     */
    public function standsAt(AbstractModel&PostsToLedger $document, Posting $row): bool
    {
        return Posting::baseRevision((string) $row->revision) === Posting::baseRevision($this->revisionFor($document));
    }

    /** Reverse what stands for the document under void: plus its live revision; SKIPPED when nothing stands. */
    public function void(AbstractModel&PostsToLedger $document): string
    {
        $this->lastFailure = '';

        return $this->remember($this->poster->postVoid($document->postingSourceType(), (int) $document->id, $document->postingLabel()));
    }

    /**
     * Why the last post() or void() failed, for the person who asked:
     * the mapper's sentence, or the engine's refusal, whose detail is
     * in the debug log.
     */
    public function lastFailure(): string
    {
        return $this->lastFailure;
    }

    /** The engine's answer, with the sentence a failure leaves for lastFailure(). */
    private function remember(string $result): string
    {
        if ($result === LedgerPoster::FAILED && $this->lastFailure === '') {
            $this->lastFailure = 'The ledger refused the entry. Books tries again on its next hourly check.';
        }

        return $result;
    }

    /** The last entry the engine wrote through this poster, for the walk's log line. */
    public function lastEntry(): ?JournalEntry
    {
        return $this->poster->lastEntry();
    }

    /**
     * A document as the debug log names it: its reference, or its type
     * and id, never the payee or the memo postingLabel() carries
     * (modules/ledger.md 8; security pass 5, R1 S8).
     */
    private static function logName(AbstractModel&PostsToLedger $document): string
    {
        $reference = $document->postingReference();

        return $reference !== null && $reference !== '' ? $reference : $document->postingSourceType() . ' ' . (int) $document->id;
    }
}
