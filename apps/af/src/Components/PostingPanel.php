<?php
// src/Components/PostingPanel.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\Handlers\DocumentPostHandler;
use TSSG\Works\Af\Ledger\DocumentMapper;
use TSSG\Works\Af\Ledger\DocumentPoster;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\PostsToLedger;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\JournalEntry;
use TSSG\Works\Af\Model\MileageTrip;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\FormatUtils;

/**
 * The Posting panel on the expense, bill and trip editors
 * (modules/expenses.md 4 and 7): the entry's reference and date and
 * the state in NAVIGATION.md 5's four words, Posted, Pending, Not
 * posted and Voided, read the way the walk reads it (the Ledger
 * panel's mould): a claim the walk has not finished, then the latest
 * completed posting's revision against the document's current one.
 * The panel carries core's app panel refresh attributes, so it
 * redraws after a line or a field saves; DocumentPanelHandler renders
 * it again for that answer. What a person saves in an editor waits
 * until they leave the page (DocumentPoster), so a counted document
 * reads Pending meanwhile, with the sentence for a new one or for an
 * edit, and offers Post now (DocumentPostHandler); a document that
 * cannot post as it stands reads Not posted with the mapper's
 * sentence (no mileage account, a team member's expense naming
 * nobody) rather than a promise that will fail the same way. Its
 * post-action, post-on-leave and post-waiting attributes tell
 * expenses.js what to send as the page is left. It stands down for a
 * person without the Books grant.
 */
class PostingPanel extends Component
{
    public string $action;
    public int $modelId;
    public string $noun;
    public bool $ready = false;
    public bool $canOpen = false;
    public string $state = '';
    public string $note = '';
    public string $reference = '';
    public string $entryUrl = '';
    public string $entryDate = '';

    /** The Post now action for a person who may post this document, '' for one who may not. */
    public string $postAction = '';

    /** True while Post now has something to do: a change waits, or a posting failed. */
    public bool $showPostNow = false;

    /** True for a counted document a person may post: what changed posts as the page is left. */
    public bool $postOnLeave = false;

    /** True while a posting waits that leaving the page would send: the document is Pending. */
    public bool $postWaiting = false;

    /** True for a bill dated before the Books start date: what it posts is an opening balance (modules/setup.md 5). */
    public bool $opening = false;

    /**
     * What such a bill posts as, with the day its entry carries: the
     * day before the Books start date, whatever the bill's own date,
     * said before it posts so the entry's date is no surprise after.
     */
    public string $postsAs = '';

    /** True when the document cannot post as it stands; the note carries the mapper's sentence. */
    private bool $refused = false;

    public function __construct(AbstractModel&PostsToLedger $document, string $action)
    {
        $this->action  = $action;
        $this->modelId = (int) $document->id;
        $this->noun    = match (true) {
            $document instanceof Bill        => 'bill',
            $document instanceof MileageTrip => 'trip',
            default                          => 'expense',
        };

        if (!$this->shouldRender()) {
            return;
        }

        $this->ready = BooksSetup::isLive();
        if (!$this->ready) {
            return;
        }

        $this->canOpen = Access::can(Access::CAP_FEATURES);
        $this->opening = $document instanceof Bill && $document->isOpening();
        $this->postsAs = $this->opening
            ? 'Opening balance, dated ' . FormatUtils::date($document->entryDate()) . ', the day before the Books start date'
            : '';

        $this->postAction = $this->postActionFor($document);

        [$this->state, $this->note, $latest] = $this->postingState($document);

        $this->showPostNow = $this->postAction !== '' && ($this->state === 'Pending' || $this->refused);
        $this->postOnLeave = $this->postAction !== '' && !$document->isDraft();
        $this->postWaiting = $this->postOnLeave && $this->state === 'Pending';

        if ($latest instanceof Posting && !empty($latest->journal_id)) {
            $entry = JournalEntry::find((int) $latest->journal_id);
            if ($entry instanceof JournalEntry) {
                $this->reference = (string) $entry->reference;
                $this->entryDate = FormatUtils::date((string) $entry->entry_date);
                $this->entryUrl  = $this->canOpen ? admin_url('admin.php?page=tssg-journal-view&id=' . (int) $entry->id) : '';
            }
        }
    }

    public function shouldRender(): bool
    {
        return $this->modelId > 0 && Access::hasApp('af');
    }

    /** Core's badge for the state: teal for posted, the archived grey for a void, the resting grey for the rest. */
    public function badgeClass(): string
    {
        return match ($this->state) {
            'Posted' => 'tssg-badge-active',
            'Voided' => 'tssg-badge-archived',
            default  => 'tssg-badge-inactive',
        };
    }

    /** What the draft still needs before it posts (modules/expenses.md 3). */
    private function needs(): string
    {
        return match ($this->noun) {
            'bill'  => 'a vendor, a category and an amount',
            'trip'  => 'miles',
            default => 'an amount and a category',
        };
    }

    /**
     * @return array{0: string, 1: string, 2: ?Posting} state, note, the posting the entry comes from
     */
    private function postingState(AbstractModel&PostsToLedger $document): array
    {
        $postings = new PostingRepository();
        $type     = $document->postingSourceType();
        $id       = (int) $document->id;

        foreach ($postings->findUnposted() as $claimed) {
            if ((string) $claimed->source_type === $type && (int) $claimed->source_id === $id) {
                return ['Pending', "Started posting and didn't finish. Post now finishes it; otherwise Books' next hourly check does.", null];
            }
        }

        $latest = $postings->latestPosted($type, $id);
        $posted = $latest instanceof Posting ? FormatUtils::date($latest->postedAtLocal()) : '';

        if (!$document->isPostable()) {
            if ($document->isDraft()) {
                return ['Not posted', "A draft doesn't post. It needs " . $this->needs() . ' first.', null];
            }
            if ($latest instanceof Posting && $latest->isVoid()) {
                return ['Voided', 'Its entry was reversed ' . $posted . '.', $latest];
            }
            if ($latest instanceof Posting) {
                return ['Pending', "Voided after it posted. Post now reverses the entry; otherwise Books' next hourly check does.", $latest];
            }

            return ['Not posted', 'Nothing posted, so there is nothing to reverse.', null];
        }

        if ($latest instanceof Posting) {
            if ($latest->isVoid()) {
                return $this->unlessRefused($document, ['Pending', 'Its entry was reversed. ' . $this->whenItPosts('It posts again'), $latest]);
            }
            if ((new DocumentPoster())->standsAt($document, $latest)) {
                // Posts as, above the note, says which day an opening
                // entry carries and why; the note does not say it twice.
                return [
                    'Posted',
                    'Posted ' . $posted . ($latest->isOpening() ? ' as an opening balance.' : '.'),
                    $latest,
                ];
            }

            return $this->unlessRefused($document, ['Pending', 'Edited since it posted. ' . $this->whenItPosts('The change posts'), $latest]);
        }

        return $this->unlessRefused($document, ['Pending', 'Not posted yet. ' . $this->whenItPosts('It posts'), null]);
    }

    /**
     * When a waiting posting is made, for the person reading: as they
     * leave the page or on Post now for one who may post it, on the
     * hourly check for one who may not.
     */
    private function whenItPosts(string $subject): string
    {
        return $this->postAction !== ''
            ? $subject . ' when you leave this page, or at once with Post now.'
            : $subject . " on Books' next hourly check.";
    }

    /**
     * The pending state, or Not posted with the mapper's sentence when
     * the document cannot post as it stands, so the panel never
     * promises a check that will fail the same way. Mapping builds the
     * entry in memory and writes nothing to the ledger.
     *
     * @param array{0: string, 1: string, 2: ?Posting} $pending
     * @return array{0: string, 1: string, 2: ?Posting}
     */
    private function unlessRefused(AbstractModel&PostsToLedger $document, array $pending): array
    {
        try {
            (new DocumentMapper())->draftFor($document);
        } catch (LedgerException $e) {
            $this->refused = true;

            return ['Not posted', "Books can't post this " . $this->noun . ' yet. ' . $e->getMessage(), $pending[2]];
        }

        return $pending;
    }

    /** Post now's action for a person who may post the document: a Works User's expense or bill, the trip of a person who may act on it. */
    private function postActionFor(AbstractModel&PostsToLedger $document): string
    {
        return match ($this->noun) {
            'bill'  => Access::can(Access::CAP_CORE) ? DocumentPostHandler::BILL_POST : '',
            'trip'  => Access::canActOn($document, 'manage') ? DocumentPostHandler::TRIP_POST : '',
            default => Access::can(Access::CAP_CORE) ? DocumentPostHandler::EXPENSE_POST : '',
        };
    }

    public function render(): string
    {
        return 'admin.components.posting-panel';
    }
}
