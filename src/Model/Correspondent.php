<?php
// src/Model/Correspondent.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Repository\CorrespondentRepository;
use TSSG\Works\Utils\ValidationError;

/**
 * A person in the address book (MAIL.md, Parts 9 to 11): someone the
 * business writes to who is no client, a supplier, a partner, the
 * accountant. On screen a person; Correspondent in code, since
 * Contact is the CRM's.
 *
 * The row Add New makes is a draft that its address promotes
 * (meetsMinimumCriteria()); until then it is on no list and in no To
 * field, and the daily cleanup takes one left without an address. The
 * address is kept in lower case and one person holds it: the page
 * refuses an address another person has, a trashed one included, and
 * says who. A person is trashed, never archived, and one written to
 * again from the Trash is restored (Mail\Correspondents).
 *
 * The person page autosaves the fields editableFields() names through
 * core's ModelSaveHandler. source, last_written_at and created_by are
 * never among them: Works writes those.
 */
class Correspondent extends AbstractModel
{
    public const KIND_SUPPLIER = 'supplier';
    public const KIND_PARTNER  = 'partner';
    public const KIND_OTHER    = 'other';

    /** The kinds as the page and the list name them. */
    public const KINDS = [
        self::KIND_SUPPLIER => 'Supplier',
        self::KIND_PARTNER  => 'Partner',
        self::KIND_OTHER    => 'Other',
    ];

    /** A person added the row. */
    public const SOURCE_HAND = 'hand';

    /** Works added the row when an email went to an address nobody answered for. */
    public const SOURCE_AUTO = 'auto';

    public const SOURCES = [
        self::SOURCE_AUTO => 'Added automatically',
        self::SOURCE_HAND => 'Added by hand',
    ];

    /** The longest address the table holds. */
    public const ADDRESS_LENGTH = 191;

    /** The longest name the table holds. */
    public const NAME_LENGTH = 255;

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'name'    => 'text',
            'phone'   => 'text',
            'company' => 'text',
            'kind'    => 'text',
            'note'    => 'plaintext',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'name'    => ['max_length' => self::NAME_LENGTH],
            'phone'   => ['max_length' => 50],
            'company' => ['max_length' => 255],
            'note'    => ['max_length' => 5000],
            'kind'    => [
                'required'         => true,
                'required_message' => 'Choose a kind.',
                'in'               => fn() => array_keys(self::KINDS),
                'in_message'       => 'A person is a supplier, a partner or other.',
            ],
        ];
    }

    /** The person page's fields; never source, last_written_at, created_by or draft. */
    protected function editableFields(): array
    {
        return ['name', 'email', 'phone', 'company', 'kind', 'note'];
    }

    protected function displayTitleField(): string
    {
        return 'name';
    }

    public function modelLabel(): string
    {
        return 'Person';
    }

    /** An address is what a person is kept for; the name can follow. */
    protected function meetsMinimumCriteria(): bool
    {
        return trim((string) ($this->email ?? '')) !== '';
    }

    // -- The address

    /**
     * An address as the address book keeps and looks it up: trimmed
     * and in lower case, or '' for text that is no address or is
     * longer than the column.
     */
    public static function cleanAddress(string $address): string
    {
        $address = strtolower(trim($address));

        return is_email($address) && strlen($address) <= self::ADDRESS_LENGTH ? $address : '';
    }

    /**
     * Lower case, so one person holds an address however it was
     * typed. Nothing else is changed: an address is kept as written
     * or refused, and the cleaning a line of text gets would take a
     * percent sign and the two characters after it out of one.
     */
    protected function sanitizeEmail(mixed $value): ?string
    {
        $address = strtolower(trim(wp_strip_all_tags((string) ($value ?? ''))));

        return $address === '' ? null : $address;
    }

    /**
     * A kept person holds an address, a real one, and holds it alone.
     * A person in the Trash still holds theirs, since they come back
     * with it.
     */
    protected function validateEmail(mixed $value): true|ValidationError
    {
        $typed = trim((string) ($value ?? ''));

        if ($typed === '') {
            return $this->isDraft()
                ? true
                : ValidationError::validation('email', 'A person in the address book needs an email address.');
        }

        $address = self::cleanAddress($typed);
        if ($address === '') {
            return ValidationError::validation('email', 'Please enter a valid email address.');
        }

        $holder = (new CorrespondentRepository())->findByAddress($address, true);
        if ($holder === null || (int) $holder->id === (int) ($this->id ?? 0)) {
            return true;
        }

        return ValidationError::validation(
            'email',
            $holder->isDeleted()
                ? 'A person in the Trash has this address. Restore them from the address book.'
                : $holder->displayTitle() . ' already has this address.'
        );
    }

    // -- What the row says

    /** The header's title and the list's name: the name, the address until one is typed, or New person. */
    public function displayTitle(): string
    {
        $name = trim((string) ($this->name ?? ''));
        if ($name !== '') {
            return $name;
        }

        $address = trim((string) ($this->email ?? ''));

        return $address !== '' ? $address : 'New person';
    }

    public function kindLabel(): string
    {
        return self::KINDS[(string) ($this->kind ?? '')] ?? self::KINDS[self::KIND_OTHER];
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[(string) ($this->source ?? '')] ?? self::SOURCES[self::SOURCE_HAND];
    }

    public function isAutomatic(): bool
    {
        return (string) ($this->source ?? '') === self::SOURCE_AUTO;
    }

    /** The person page, for a link from an email or a To field. */
    public function adminEditUrl(): string
    {
        return $this->id ? admin_url('admin.php?page=tssg-person-edit&id=' . (int) $this->id) : '';
    }

    // -- Saving

    /** Who added the person, kept once: the account signed in, or nobody for a send a scheduled task made. */
    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if ($this->id || !empty($this->created_by)) {
            return;
        }

        $userId           = get_current_user_id();
        $this->created_by = $userId > 0 ? $userId : null;
    }

    // -- Filters

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'kind'   => self::KINDS,
            'source' => self::SOURCES,
            default  => [],
        };
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return CorrespondentRepository::class;
    }
}
