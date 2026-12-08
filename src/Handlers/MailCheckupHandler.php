<?php
// src/Handlers/MailCheckupHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Mail\Checkup;

/**
 * The checkup's run (MAIL.md, Part 8), a Works Admin's: Check again,
 * and the first run of a list drawn with none to show. Every row is
 * read afresh and kept, so the status line where mail is written
 * counts from it.
 *
 * The answer is the rows as the list draws them, the summary a
 * folded list sits under (Settings > Mail), when the run was read,
 * and how many rows need fixing.
 */
final class MailCheckupHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_mail_checkup';
    }

    protected static function actions(): array
    {
        return [
            'tssg_mail_checkup_run' => 'run',
        ];
    }

    /** @return array{html: string, summary: string, checked: string, failing: int} */
    public static function run(): array
    {
        $run = Checkup::run();

        return [
            'html'    => tssg_works_render_view('admin.modules.mail.partials.mail-checkup-rows', ['run' => $run]),
            'summary' => tssg_works_render_view('admin.modules.mail.partials.mail-checkup-summary', Checkup::summary($run)),
            'checked' => $run['checked'],
            'failing' => Checkup::failing($run),
        ];
    }
}
