<?php
// src/Model/VendorAlias.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Repository\VendorAliasRepository;
use TSSG\Works\Model\AbstractModel;

/**
 * An artifact (core GLOSSARY.md): a payee string as a receipt, a card
 * or a bank statement wrote it, pointed at the vendor it means
 * (modules/vendors.md 3). A row is added, removed or re-pointed whole;
 * hit_count and last_hit_at move as VendorResolver matches it. No
 * draft and no trash: a wrong alias is removed. Written by a person
 * on the vendor page, by the inbox reading once the person confirms
 * a name, and later by Banking.
 */
class VendorAlias extends AbstractModel
{
    public const MATCH_EXACT    = 'exact';
    public const MATCH_PREFIX   = 'prefix';
    public const MATCH_CONTAINS = 'contains';

    /** How an alias matches, as the Also known as section words it (modules/vendors.md 4). */
    public const MATCH_LABELS = [
        self::MATCH_EXACT    => 'Exactly',
        self::MATCH_PREFIX   => 'Starts with',
        self::MATCH_CONTAINS => 'Contains',
    ];

    public const SOURCE_USER      = 'user';
    public const SOURCE_ASSISTANT = 'assistant';
    public const SOURCE_IMPORT    = 'import';

    public const SOURCE_LABELS = [
        self::SOURCE_USER      => 'You',
        self::SOURCE_ASSISTANT => 'Assistant',
        self::SOURCE_IMPORT    => 'Import',
    ];

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'pattern'    => 'text',
            'match_kind' => 'plaintext',
            'vendor_id'  => 'fk',
            'source'     => 'plaintext',
            'hit_count'  => 'count',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'pattern'    => ['required' => true, 'max_length' => 255],
            'match_kind' => [
                'in'         => fn() => array_keys(self::MATCH_LABELS),
                'in_message' => 'An alias matches exactly, by its start or by what it contains.',
            ],
            'source'     => [
                'in' => fn() => array_keys(self::SOURCE_LABELS),
            ],
        ];
    }

    protected function displayTitleField(): string
    {
        return 'pattern';
    }

    // -- Labels

    public function matchKindLabel(): string
    {
        return self::MATCH_LABELS[(string) ($this->match_kind ?? '')] ?? '';
    }

    public function sourceLabel(): string
    {
        return self::SOURCE_LABELS[(string) ($this->source ?? '')] ?? '';
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Model wrappers (cached repo access)

    /**
     * @return VendorAlias[]
     */
    public static function findByVendor(int $vendorId): array
    {
        return static::repo()?->findByVendor($vendorId) ?? [];
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return VendorAliasRepository::class;
    }
}
