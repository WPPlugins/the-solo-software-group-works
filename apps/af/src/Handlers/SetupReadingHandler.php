<?php
// src/Handlers/SetupReadingHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Setup\SetupService;
use TSSG\Works\Handlers\AbstractAjaxHandler;

/**
 * The first read's progress line for the Books dashboard's card
 * (modules/setup.md 4), which books-reading.js repaints while Books
 * reads the CRM's history after Finish. It is a handler of its own
 * because the card is read by everyone the books are open to, a
 * Works User among them, where SetupHandler is a Works Admin's. It
 * answers two counts in a sentence and nothing of the books.
 */
final class SetupReadingHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_af_setup_reading';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_setup_reading' => 'reading',
        ];
    }

    /** The line as it stands, '' once the read has finished. Asking keeps the read moving. */
    public static function reading(): array
    {
        return [
            'line' => SetupService::backfillLine((new SetupService())->watchBackfill()),
        ];
    }
}
