<?php
// src/Model/ImportFormat.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Traits\ReadsJson;
use TSSG\Works\Af\Repository\ImportFormatRepository;
use TSSG\Works\Model\AbstractModel;

/**
 * The column mapping for one file shape (modules/banking.md 3 and 5):
 * the artifact the column form or Looks right writes once per account
 * and header signature, which every later file with the signature
 * parses through with no question asked. mapping holds the column
 * roles by index: date, description, payee, amount or debit and
 * credit, balance and reference; sign_rule says how a line's sign is
 * read; date_format the bank's date shape. Written whole, counted on
 * every use, deleted from the Banking tab, never trashed.
 */
class ImportFormat extends AbstractModel
{
    use ReadsJson;

    public const SIGN_IN_POSITIVE  = 'in_positive';
    public const SIGN_DEBITS_MINUS = 'debits_minus';
    public const SIGN_DEBIT_CREDIT = 'debit_credit';

    /** The sign rules as the column form names them. */
    public const SIGN_LABELS = [
        self::SIGN_IN_POSITIVE  => 'Money in is positive, money out negative',
        self::SIGN_DEBITS_MINUS => 'Money out is positive, money in negative',
        self::SIGN_DEBIT_CREDIT => 'Money in and money out are two columns',
    ];

    public const SOURCE_USER      = 'user';
    public const SOURCE_ASSISTANT = 'assistant';

    /** The roles a column may hold, as the mapping keys them. */
    public const ROLES = ['date', 'description', 'payee', 'amount', 'debit', 'credit', 'balance', 'reference'];

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'bank_account_id' => 'fk',
            'signature'       => 'plaintext',
            'label'           => 'text',
            'mapping'         => 'json',
            'date_format'     => 'plaintext',
            'sign_rule'       => 'plaintext',
            'header_rows'     => 'count',
            'delimiter'       => 'plaintext',
            'source'          => 'plaintext',
            'use_count'       => 'count',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'label'     => ['max_length' => 150],
            'sign_rule' => [
                'in'         => fn() => array_keys(self::SIGN_LABELS),
                'in_message' => 'The sign rule is one of the three the column form offers.',
            ],
        ];
    }

    /** Nothing autosaves on a format: the column form and the Banking tab write it whole. */
    protected function editableFields(): array
    {
        return [];
    }

    protected function displayTitleField(): string
    {
        return 'label';
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- The mapping

    /** @return array<string, int> role => column index */
    public function mapping(): array
    {
        $mapping = [];
        foreach ($this->jsonOf('mapping') as $role => $index) {
            if (in_array((string) $role, self::ROLES, true) && $index !== null && $index !== '') {
                $mapping[(string) $role] = (int) $index;
            }
        }

        return $mapping;
    }

    public function sourceLabel(): string
    {
        return (string) $this->source === self::SOURCE_ASSISTANT ? 'Assistant' : 'You';
    }

    /** "Date from Posting Date, description from Description, amount from Amount": the Banking tab's sentence, from the headers the artifact kept. */
    public function columnsSentence(array $headers): string
    {
        $parts = [];
        foreach ($this->mapping() as $role => $index) {
            $header  = trim((string) ($headers[$index] ?? ''));
            $parts[] = ucfirst(str_replace('_', ' ', $role)) . ' from ' . ($header === '' ? 'column ' . ($index + 1) : $header);
        }

        return implode(', ', $parts);
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return ImportFormatRepository::class;
    }
}
