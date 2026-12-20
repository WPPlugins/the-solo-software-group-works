<?php
// src/Handlers/EmailEditorHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Crm\Model\Campaign;
use TSSG\Works\Crm\Service\CampaignSendService;
use TSSG\Works\Model\AbstractMessage;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Utils\EmailBody;

/**
 * What the email editor (x-tssg.email-editor) asks the server for
 * (MAIL.md, Part 27, conversation 3).
 *
 * blocks: a record's stored body as the editor's blocks. The page
 * prints them when it opens; this is the same reading again, after
 * the body was changed as markup or put back to its stock text. No
 * markup is posted: the editor saves through the autosave first and
 * reads what the record then holds, so what it draws is what is
 * stored.
 *
 * preview: the email as it will arrive, with sample values in its
 * merge tags, its footer and its wrapper. A notifier and a campaign
 * each render through their own service, as their tests do
 * (TestSendHandler).
 *
 * The tier is the record's own, read from the posted class as
 * TestSendHandler reads it, and the record must be one the person
 * may edit: the editor is only ever on its edit page.
 */
final class EmailEditorHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_email_editor';
    }

    protected static function actions(): array
    {
        return [
            'tssg_email_editor_blocks'  => 'blocks',
            'tssg_email_editor_preview' => 'preview',
        ];
    }

    protected static function capability(): string
    {
        return self::capabilityFromPostedModel();
    }

    /** @return array{html: string, blocks: list<array<string, mixed>>} */
    public static function blocks(): array
    {
        $model = self::record();
        $field = self::optionalKey('field', 'body_html');

        if (!$model instanceof AbstractModel || !$model->isEmailBodyField($field)) {
            throw new AjaxException('That field is not an email body.');
        }

        $html = (string) ($model->$field ?? '');

        return ['html' => $html, 'blocks' => EmailBody::blocks($html)];
    }

    /** @return array{subject: string, html: string} */
    public static function preview(): array
    {
        $model = self::record();

        if ($model instanceof Campaign && class_exists(CampaignSendService::class)) {
            $preview = CampaignSendService::preview((int) $model->id);
        } elseif ($model instanceof AbstractMessage) {
            $preview = NotificationService::preview((int) $model->id);
        } else {
            throw new AjaxException('Only a notifier or a campaign has a preview.');
        }

        if ($preview === null) {
            throw new AjaxException('There is no email to preview.', 404);
        }

        return $preview;
    }

    private static function record(): object
    {
        return self::requireEditable(self::requireModelClass(), self::requireInt('model_id'));
    }
}
