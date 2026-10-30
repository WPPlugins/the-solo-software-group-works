<?php
// src/Database/MessageSeeder.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Database;

defined('ABSPATH') || exit;

use TSSG\Works\Data\StockMessages;
use TSSG\Works\Model\AbstractMessage;
use TSSG\Works\Model\EmailMessage;
use TSSG\Works\Model\MmsMessage;
use TSSG\Works\Repository\EmailMessageRepository;
use TSSG\Works\Repository\MmsMessageRepository;
use TSSG\Works\Utils\Log;

/**
 * Seeds stock message templates on plugin activation.
 *
 * Reads from StockMessages::all() and creates DB rows for each
 * slug/type combination that doesn't exist. Idempotent -- safe to
 * run on every activation, and never touches a row an admin has
 * already edited.
 *
 * Each stock definition carries a defaults key with initial
 * trigger_active values per type. Both channels default active:
 * trigger_active records what the admin wants sent, while whether
 * text messaging is available at all is answered once by the
 * Settings > Communication MMS switch and the Twilio credentials.
 *
 * Called from DatabaseInstaller::run() after tables.
 */
final class MessageSeeder
{
    /**
     * Seed all stock templates.
     *
     * @return int Number of templates created
     */
    public static function seed(): int
    {
        $emailRepo = new EmailMessageRepository();
        $mmsRepo   = new MmsMessageRepository();
        $created   = 0;

        foreach (StockMessages::all() as $stock) {
            $slug = $stock['slug'];

            if (
                isset($stock['email'])
                && !$emailRepo->findBySlug($slug, 'email')
            ) {
                self::createEmail($stock);
                $created++;
            }

            if (
                isset($stock['mms'])
                && !$mmsRepo->findBySlug($slug, 'mms')
            ) {
                self::createMms($stock);
                $created++;
            }
        }

        if ($created > 0) {
            Log::debug(
                "[MessageSeeder] Created {$created} stock templates"
            );
        }

        return $created;
    }

    /**
     * Create an email system template.
     *
     * The footer is off for admin-bound notices. It exists to tell a
     * client who is writing to them and how to reach or leave the
     * list, none of which the owner needs mailed back to themselves
     * on every internal ping. Marketing sends override the flag at
     * send time regardless of what is stored here.
     */
    private static function createEmail(array $stock): void
    {
        $model = self::hydrate(new EmailMessage(), $stock, 'email');

        $model->subject        = $stock['email']['subject'];
        $model->body_html      = $stock['email']['body_html'];
        $model->include_footer = $stock['recipient_type'] === 'admin' ? 0 : 1;

        $model->save();
    }

    /**
     * Create an MMS system template.
     */
    private static function createMms(array $stock): void
    {
        $model = self::hydrate(new MmsMessage(), $stock, 'mms');

        $model->body_text = $stock['mms']['body_text'];

        $model->save();
    }

    /**
     * Apply the fields both channels share. Returns the model
     * unsaved so the caller can add its channel-specific content.
     *
     * @param string $type 'email' or 'mms'
     */
    private static function hydrate(
        AbstractMessage $model,
        array           $stock,
        string          $type
    ): AbstractMessage {
        $model->title          = $stock['title'];
        $model->slug           = $stock['slug'];
        $model->type           = $type;
        $model->is_system      = 1;
        $model->active         = 1;
        $model->draft          = 0;
        $model->recipient_type = $stock['recipient_type'];
        $model->category       = $stock['category'];
        $model->trigger_active = (int) ($stock['defaults'][$type] ?? false);

        return $model;
    }
}
