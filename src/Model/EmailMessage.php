<?php
// src/Model/EmailMessage.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\EmailMessageRepository;
use TSSG\Works\Utils\ValidationError;

/**
 * Email message template. Uses body_html for the email
 * body (safe HTML preserved). Subject line supports merge
 * tags. include_footer toggles the shared footer.
 */
class EmailMessage extends AbstractMessage
{
    public const TYPE = 'email';

    // -- Validators

    /**
     * Email body allows empty while drafting; minimum
     * criteria checks it for promotion.
     */
    protected function validateBodyHtml(mixed $value): true|ValidationError
    {
        return true;
    }

    // -- Repo

    protected function editableFields(): array
    {
        return array_merge(parent::editableFields(), [
            'subject', 'body_html', 'include_footer'
        ]);
    }

    protected static function repositoryClass(): string
    {
        return EmailMessageRepository::class;
    }
}
