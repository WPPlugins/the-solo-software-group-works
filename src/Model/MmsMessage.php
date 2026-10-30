<?php
// src/Model/MmsMessage.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\MmsMessageRepository;
use TSSG\Works\Utils\ValidationError;

/**
 * MMS/SMS message template. Uses body_text for the message
 * body (plain text only). SMS segments are 160 chars each.
 */
class MmsMessage extends AbstractMessage
{
    public const TYPE = 'mms';

    // -- Display

    public function bodyCharCount(): int
    {
        return strlen($this->body_text ?? '');
    }

    // -- Validators

    protected function validateBodyText(mixed $value): true|ValidationError
    {
        if ($value === null || trim($value) === '') {
            return true;
        }

        if (strlen(trim($value)) > 1600) {
            return ValidationError::validation(
                field: 'body_text',
                message: 'Message body may not exceed 1600 characters.',
            );
        }

        if (strlen(trim($value)) > 160) {
            return ValidationError::warning(
                field: 'body_text',
                message: 'Over 160 characters -- will send as multiple SMS segments.',
            );
        }

        return true;
    }

    /**
     * Subject is not used for MMS.
     */
    protected function validateSubject(mixed $value): true|ValidationError
    {
        return true;
    }

    // -- Repo

    protected function editableFields(): array
    {
        return array_merge(parent::editableFields(), [
            'body_text'
        ]);
    }

    protected static function repositoryClass(): string
    {
        return MmsMessageRepository::class;
    }
}
