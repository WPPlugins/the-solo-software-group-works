<?php
// src/Components/MoveCard.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Handlers\MoveHandler;
use TSSG\Works\ImportExport\Move\AbstractMoveCard;
use TSSG\Works\ImportExport\Move\Move;

/**
 * One card of a move, drawn by its list (MOVE.md, Cards): its name
 * and where it stands, what to export, a place for its file, Check
 * and Import, and the regions move.js fills with what a check
 * found and what a run did. Where an earlier run left something that
 * still waits for the person, the card's own view of it is drawn
 * under the standing line (AbstractMoveCard::standingView()).
 *
 * The move page draws one for each card of the source, folded to
 * its name and where it stands until it has something on it. A page
 * that wants a single card inside its own flow (the Books wizard's Chart
 * and Balances steps) draws it with standalone, which wraps the card
 * in the container move.js binds to; that page enqueues the move's
 * stylesheet and script itself. A list no card of this build reads
 * draws nothing.
 *
 * Usage:
 *   <x-tssg.move-card list="customers" />
 *   <x-tssg.move-card list="accounts" :standalone="true" />
 */
class MoveCard extends Component
{
    public bool $present = false;
    public string $source;
    public string $list;
    public string $label = '';
    public string $standing = '';
    public string $export = '';
    public ?string $blocked = null;
    /** @var array{label?: string, url?: string} */
    public array $unblock = [];
    public bool $walks = true;
    /** What the Import button reads, by the app the card is of: Import to CRM. */
    public string $importLabel = 'Import';
    public string $standingView = '';
    /** @var array<string, mixed> */
    public array $standingData = [];
    public bool $standalone;
    public string $accept = '.csv,.xlsx,.ods,.iif';

    /**
     * Whether the card opens folded to its name and where it stands:
     * on the move page, where eight cards open at once made a long
     * page of nothing to do, a card with nothing waiting on it. One
     * that an earlier run left something on is drawn open; a blocked
     * one is folded like the rest, since five cards each saying Set
     * up Books first is the same long page, and says why when it is
     * opened or a file lands on it. move.js opens a card when a file
     * lands on it. A card drawn alone is the step it stands in, and
     * never folds.
     */
    public bool $folded = false;

    /**
     * For a card drawn alone: the file the person staged on it
     * earlier and has not used, which move.js puts back, as the move
     * page's controller hands that page all of them. '[]' elsewhere.
     */
    public string $stagedJson = '[]';

    public function __construct(string $list, string $source = Move::QUICKBOOKS, bool $standalone = false)
    {
        $this->source     = $source;
        $this->list       = $list;
        $this->standalone = $standalone;

        $card = Move::card($source, $list);
        if ($card === null) {
            return;
        }

        $this->present  = true;
        $this->label    = $card::label();
        $this->standing = $card::standing();
        $this->export   = $card::whatToExport();
        $this->blocked  = $card::blocked();
        $this->unblock  = $this->blocked !== null ? $card::unblock() : [];
        $this->walks    = $card::walksRows();
        $this->importLabel = Move::importLabel($card);

        if ($this->blocked === null) {
            $this->standingView = $card::standingView();
            $this->standingData = $this->standingView !== '' ? $card::standingData() : [];
        }

        $this->folded = !$standalone && $this->standingView === '';

        if ($standalone) {
            $this->stagedJson = (string) wp_json_encode(MoveHandler::staged($source, $list));
        }
    }

    public function render(): string
    {
        return 'admin.modules.move.partials.move-card';
    }
}
