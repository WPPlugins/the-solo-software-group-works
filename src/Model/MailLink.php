<?php
// src/Model/MailLink.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\MailLinkRepository;

/**
 * One record a conversation is filed on (MAIL.md, Part 11, Filing):
 * its party, a client or a vendor, or what it is about, a proposal,
 * an invoice, a job. Mail\Filing is its only writer, and no generic
 * save or list action reaches a row.
 */
class MailLink extends AbstractModel
{
    /** Filed by Mail\Filing's order: the send an email answers, then a known address. */
    public const HOW_AUTO = 'auto';

    /** Linked by a person, with Link to... on the conversation. */
    public const HOW_HAND = 'hand';

    public const HOWS = [self::HOW_AUTO, self::HOW_HAND];

    /** The longest class name the model column holds. */
    public const MODEL_LENGTH = 120;

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'thread_id' => 'fk',
            'model'     => 'text',
            'model_id'  => 'fk',
        ];
    }

    /** Nothing is written through the generic autosave. */
    protected function editableFields(): array
    {
        return [];
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    /** A conversation is taken off a record where it was linked: Link to..., on the conversation. */
    public function deleteRefusal(): ?string
    {
        return 'A conversation is unlinked from a record with Link to… on the conversation.';
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return MailLinkRepository::class;
    }
}
