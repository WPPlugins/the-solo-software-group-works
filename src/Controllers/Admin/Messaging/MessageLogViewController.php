<?php
// src/Controllers/Admin/Messaging/MessageLogViewController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin\Messaging;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Controllers\Admin\Abstract\AbstractViewController;
use TSSG\Works\Mail\Outbox;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\MailItem;
use TSSG\Works\Model\MessageLog;
use TSSG\Works\Utils\FormatUtils;

/**
 * Read-only view for a single sent message log entry.
 *
 * Pre-resolves sent_at and created_at into formatted strings
 * so the log-view blade carries no date/strtotime calls, and the
 * body the send carried (bodyOf()).
 */
class MessageLogViewController extends AbstractViewController
{
    protected function modelClass(): string
    {
        return MessageLog::class;
    }

    protected function viewPath(): string
    {
        return 'admin.modules.messaging.log-view';
    }

    protected function pageTitle(): string
    {
        return 'Sent Details';
    }

    protected function menuTitle(): string
    {
        return '';
    }

    protected function menuSlug(): string
    {
        return 'tssg-sent-log-view';
    }

    protected function backSlug(): string
    {
        return 'tssg-sent-log';
    }

    protected function modelLabel(): string
    {
        return 'Log entry';
    }

    /**
     * An email a person wrote opens here only for whoever may open the
     * mailbox it left through (MessageLog::canActOn(), decision 211),
     * and a row the viewer may not read is answered as one that is not
     * there, so no id can be probed.
     */
    protected function gatesRecordAccess(): bool
    {
        return true;
    }

    protected function afterModelLoaded(AbstractModel $model): array
    {
        /** @var MessageLog $model */
        [$body, $bodyLine] = self::bodyOf($model);

        return [
            'sentAtFormatted'   => $model->sent_at
                ? FormatUtils::date($model->sent_at, 'M j, Y g:i A')
                : '',
            'loggedAtFormatted' => $model->created_at
                ? FormatUtils::date($model->created_at, 'M j, Y g:i A')
                : '',
            'body'              => $body,
            'bodyLine'          => $bodyLine,
            // An email written in Mail is sent again from Mail, not here
            'headerActions'     => (string) $model->source_type === MessageLog::SOURCE_MAIL ? [] : [['type' => 'resend']],
        ];
    }

    /**
     * What the send carried, and the line drawn in its place where it
     * cannot be shown. A notifier's and a campaign's row keeps it. An
     * email a person wrote keeps its words once, on its own row
     * (MAIL.md, Part 16), and is drawn from there as it left, footer
     * and all, for whoever opens its mailbox: a personal mailbox's
     * email is its holder's, and the log is no way around a take over
     * (Part 4). What rode under it is drawn as far as the viewer may
     * read it, so an earlier email from a mailbox they do not open is
     * not (SECURITY.md, SEC-154). Its view was empty until 3.1.1
     * (Grok's receipt of 3.1.1-rc.1).
     *
     * @return array{0: string, 1: string}
     */
    private static function bodyOf(MessageLog $log): array
    {
        if ((string) $log->source_type !== MessageLog::SOURCE_MAIL) {
            return [(string) ($log->body_rendered ?? ''), ''];
        }

        $item = MailItem::find((int) $log->source_id);

        if (!$item instanceof MailItem) {
            return ['', 'The words of this email are no longer kept in Works.'];
        }

        if (!Access::canActOn($item, 'view')) {
            return ['', 'This email was written in a mailbox you do not open, so its words are not shown here.'];
        }

        return [Outbox::asSent($item, get_current_user_id()), ''];
    }
}
