<?php
// src/Model/MailAddress.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\MailAddressRepository;

/**
 * What Works knows of one email address (MAIL.md, Part 8, Bounces):
 * that email to it bounced, when, and in the far server's words.
 * Mail\Bounces is the mark's only writer. The mark is cleared there,
 * by Try again on a record or by mail arriving from the address, and
 * no screen edits a row.
 *
 * verdict is what a person said of the address (Part 12, The
 * judgment): not a customer, whose mail goes to Other, or blocked,
 * whose mail goes to Spam. set_by is who said it.
 */
class MailAddress extends AbstractModel
{
    /** The longest address the table holds. A longer one is never marked. */
    public const ADDRESS_LENGTH = 191;

    public const VERDICT_NOT_CUSTOMER = 'not_customer';
    public const VERDICT_BLOCKED      = 'blocked';

    public const VERDICTS = [self::VERDICT_NOT_CUSTOMER, self::VERDICT_BLOCKED];

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'set_by' => 'fk',
        ];
    }

    /** One of the verdicts, or null for none. */
    protected function sanitizeVerdict(mixed $value): ?string
    {
        return in_array($value, self::VERDICTS, true) ? $value : null;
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

    /**
     * A mark is cleared where the person sees its warning, with Try
     * again on the record, and the row stays for the next thing
     * Works learns of the address.
     */
    public function deleteRefusal(): ?string
    {
        return 'A bounced address is cleared with Try again on its record.';
    }

    // -- What the row says

    public function isBounced(): bool
    {
        return (string) ($this->bounced_at ?? '') !== '';
    }

    /** What a person said of the address, '' where nobody has. */
    public function verdict(): string
    {
        $verdict = (string) ($this->verdict ?? '');

        return in_array($verdict, self::VERDICTS, true) ? $verdict : '';
    }

    public function displayTitle(): string
    {
        return (string) $this->address;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return MailAddressRepository::class;
    }
}
