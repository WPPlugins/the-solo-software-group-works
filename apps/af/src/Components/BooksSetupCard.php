<?php
// src/Components/BooksSetupCard.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Af\AfApp;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Af\Setup\SetupService;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\AppSwitch;

/**
 * The Books dashboard's setup card (modules/setup.md 4), in three
 * states. Before Finish it is all the dashboard shows of Books
 * (AfApp::dashboardPanels()): a Works Admin reads what Books is and
 * Set up Books, or Continue setup once the wizard has been opened;
 * anyone else reads that Books isn't set up yet and who sets it up.
 * After Finish, while the first read of the CRM runs, it is one
 * line saying how far the read has come, which books-reading.js
 * repaints (SetupReadingHandler) and then swaps for the line that
 * the read has finished; from the next visit on it draws nothing.
 *
 * A Servicer reads the sentence before Finish, since the gate sends
 * them here from a trip or a receipt, and nothing after it: the
 * figures the read fills in are not theirs.
 */
class BooksSetupCard extends Component
{
    public const STATE_OFFER   = 'offer';
    public const STATE_WAITING = 'waiting';
    public const STATE_READING = 'reading';

    /** One of the three states, '' when the card is not drawn. */
    public string $state = '';

    public string $wizardUrl = '';
    public string $pitch = '';
    public string $readingLine = '';

    /** True once the wizard has been opened, so the button reads Continue setup. */
    public bool $started = false;

    /** The dashboard, drawn again for the figures once the read has finished. */
    public string $dashboardUrl = '';

    public function __construct()
    {
        if (!BooksSetup::isLive()) {
            $this->state     = Access::can(Access::CAP_ADMIN) ? self::STATE_OFFER : self::STATE_WAITING;
            $this->wizardUrl = BooksSetup::wizardUrl();
            $this->pitch     = AfApp::PITCH;
            $this->started   = BooksSetup::progress() !== [];

            return;
        }

        if (!Access::can(Access::CAP_CORE) || !BooksSetup::isReading()) {
            return;
        }

        $this->readingLine  = SetupService::backfillLine((new SetupService())->backfill());
        $this->state        = $this->readingLine === '' ? '' : self::STATE_READING;
        $this->dashboardUrl = AppSwitch::homeUrl();
    }

    public function shouldRender(): bool
    {
        return $this->state !== '';
    }

    public function render(): string
    {
        return 'admin.components.books-setup-card';
    }
}
