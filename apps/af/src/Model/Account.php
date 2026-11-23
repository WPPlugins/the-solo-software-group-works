<?php
// src/Model/Account.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\ValidationError;

/**
 * An account of the chart (LEDGER.md 1). The sixteen system accounts
 * carry a system_key the posting rules address, so a rename never
 * moves a posting and the chart service refuses to archive them. The
 * row the account page creates is a draft that its name promotes
 * (meetsMinimumCriteria()); until then it is on no chart and in no
 * picker, and core's daily cleanup purges one left unnamed. A named
 * account is never deleted: one with lines is archived and keeps
 * reporting its history (ERD.md 4).
 *
 * The account page autosaves the fields editableFields() names
 * through core's ModelSaveHandler (modules/ledger.md 6); the type is
 * one of them only while no line has posted to the account, and a
 * parent is an account of the same type one level up. Every edit a
 * person makes is recorded against the account, with the fields that
 * changed, since the chart is the one Books record the autosave path
 * writes with no service in front of it.
 */
class Account extends AbstractModel implements RowScoped
{
    public const TYPE_ASSET         = 'asset';
    public const TYPE_LIABILITY     = 'liability';
    public const TYPE_EQUITY        = 'equity';
    public const TYPE_INCOME        = 'income';
    public const TYPE_COST_OF_SALES = 'cost_of_sales';
    public const TYPE_EXPENSE       = 'expense';

    /** The subtypes of each type, in the chart's display order (LEDGER.md 1.1). */
    public const SUBTYPES = [
        self::TYPE_ASSET         => ['bank', 'undeposited', 'clearing', 'receivable', 'current_asset', 'fixed_asset', 'other_asset'],
        self::TYPE_LIABILITY     => ['payable', 'credit_card', 'tax_payable', 'deposits', 'credits', 'current_liability', 'long_term_liability'],
        self::TYPE_EQUITY        => ['equity', 'retained_earnings', 'opening_balance', 'draws'],
        self::TYPE_INCOME        => ['sales', 'other_income'],
        self::TYPE_COST_OF_SALES => ['cost_of_sales'],
        self::TYPE_EXPENSE       => ['expense', 'other_expense'],
    ];

    /** The types as the chart labels its groups, in LEDGER.md 1.1 order. */
    public const TYPE_LABELS = [
        self::TYPE_ASSET         => 'Assets',
        self::TYPE_LIABILITY     => 'Liabilities',
        self::TYPE_EQUITY        => 'Equity',
        self::TYPE_INCOME        => 'Income',
        self::TYPE_COST_OF_SALES => 'Cost of sales',
        self::TYPE_EXPENSE       => 'Expenses',
    ];

    /** The subtypes as the screens name them (NAVIGATION.md 5), beside TYPE_LABELS. */
    public const SUBTYPE_LABELS = [
        'bank'                => 'Bank account',
        'undeposited'         => 'Undeposited funds',
        'clearing'            => 'Clearing account',
        'receivable'          => 'Accounts receivable',
        'current_asset'       => 'Other current asset',
        'fixed_asset'         => 'Fixed asset',
        'other_asset'         => 'Other asset',
        'payable'             => 'Accounts payable',
        'credit_card'         => 'Credit card',
        'tax_payable'         => 'Sales tax payable',
        'deposits'            => 'Customer deposits',
        'credits'             => 'Customer credits',
        'current_liability'   => 'Other current liability',
        'long_term_liability' => 'Long-term liability',
        'equity'              => "Owner's equity",
        'retained_earnings'   => 'Retained earnings',
        'opening_balance'     => 'Opening balance equity',
        'draws'               => "Owner's draws",
        'sales'               => 'Sales',
        'other_income'        => 'Other income',
        'cost_of_sales'       => 'Direct cost',
        'expense'             => 'Operating expense',
        'other_expense'       => 'Other expense',
    ];

    /** The noun of each type, for the Add account button and the View all link (NAVIGATION.md 5). */
    public const TYPE_NOUNS = [
        self::TYPE_ASSET         => 'asset',
        self::TYPE_LIABILITY     => 'liability',
        self::TYPE_EQUITY        => 'equity',
        self::TYPE_INCOME        => 'income',
        self::TYPE_COST_OF_SALES => 'cost of sales',
        self::TYPE_EXPENSE       => 'expense',
    ];

    /** One plain line under each group's heading on the chart (NAVIGATION.md 5). */
    public const TYPE_HINTS = [
        self::TYPE_ASSET         => 'What the business owns and is owed: bank balances, money due from clients, equipment.',
        self::TYPE_LIABILITY     => 'What the business owes: sales tax collected, customer deposits and credits, bills to pay.',
        self::TYPE_EQUITY        => "The owner's stake: what was put in, taken out, and kept as profit over the years.",
        self::TYPE_INCOME        => "What the business earns. Your Invoices page records the sales; these are the categories they're counted in.",
        self::TYPE_COST_OF_SALES => 'What it costs to deliver the work: materials and subcontractors (COGS, cost of goods sold).',
        self::TYPE_EXPENSE       => 'What it costs to run the business: rent, fuel, insurance, software. These are the categories spending is counted in.',
    ];

    /** The types a year-end close empties into Retained Earnings. */
    public const PROFIT_AND_LOSS_TYPES = [self::TYPE_INCOME, self::TYPE_COST_OF_SALES, self::TYPE_EXPENSE];

    /** The types whose normal balance is a debit. */
    public const DEBIT_TYPES = [self::TYPE_ASSET, self::TYPE_COST_OF_SALES, self::TYPE_EXPENSE];

    /** @var list<string> the editable fields this save changes, noted before the write and logged after it */
    private array $changedFields = [];

    private bool $createdNow = false;

    private bool $promotedNow = false;

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'name'        => 'text',
            'code'        => 'plaintext',
            'type'        => 'plaintext',
            'subtype'     => 'plaintext',
            'system_key'  => 'plaintext',
            'tax_line'    => 'plaintext',
            'description' => 'plaintext',
            'is_contra'   => 'bool',
            'parent_id'   => 'fk',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'name'     => ['required' => true, 'max_length' => 255],
            'code'     => ['max_length' => 20],
            'subtype'  => ['max_length' => 30],
            'tax_line' => ['max_length' => 10],
            'type'     => [
                'in'         => fn() => array_keys(self::SUBTYPES),
                'in_message' => 'Please select a valid account type.',
            ],
        ];
    }

    /** The account page's fields (modules/ledger.md 4); system_key and archived_at belong to the services. */
    protected function editableFields(): array
    {
        return ['name', 'code', 'type', 'subtype', 'parent_id', 'is_contra', 'tax_line', 'description'];
    }

    protected function displayTitleField(): string
    {
        return 'name';
    }

    // -- Validation

    /** The type moves only while nothing has posted to the account and no sub-account hangs under it. */
    public function validateType(mixed $value): true|ValidationError
    {
        if (!in_array((string) $value, array_keys(self::SUBTYPES), true)) {
            return ValidationError::validation('type', 'Please select a valid account type.');
        }

        $changing = $this->id && (string) $value !== (string) ($this->original['type'] ?? $this->type);

        // A system account is where the engine posts by name (Accounts
        // Receivable, Retained Earnings, Customer Deposits), so its type,
        // subtype and side are the seed's. Until pass 5 of the security
        // review one with no line yet could be re-typed, and Accounts
        // Receivable made a bank account offered as Paid from (R1 S6).
        if ($changing && $this->isSystem()) {
            return ValidationError::validation('type', 'A system account keeps its type.');
        }

        if ($changing && $this->hasLines()) {
            return ValidationError::validation('type', 'The type is fixed once lines have posted to this account.');
        }

        // A sub-account shares its parent's type, so a family keeps one
        // and the chart's roll-up reads one normal side.
        if ($changing && static::repo()?->findChildren((int) $this->id) !== []) {
            return ValidationError::validation('type', 'The type stays while this account has sub-accounts, which share it.');
        }

        return true;
    }

    /**
     * A name is one live account's, as an item's is one live item's:
     * two accounts called the same read as one line printed twice on
     * every report that lists accounts. An archived account keeps its
     * name without holding it. The declared rules run first, since a
     * validator of its own replaces fieldConstraints() for the field.
     */
    public function validateName(mixed $value): true|ValidationError
    {
        $declared = $this->validateByConstraints('name', $value, $this->fieldConstraints()['name']);
        if ($declared !== true) {
            return $declared;
        }

        $holder = static::repo()?->findLiveByName((string) ($value ?? ''), $this->id ? (int) $this->id : null);

        return $holder instanceof Account
            ? ValidationError::validation('name', self::nameTakenMessage($holder))
            : true;
    }

    /** The one sentence every path that refuses a taken name answers with. */
    public static function nameTakenMessage(Account $holder): string
    {
        $code = trim((string) ($holder->code ?? ''));

        return 'The chart already has an account named ' . $holder->name . ($code === '' ? '' : ' (' . $code . ')') . '. Choose another name.';
    }

    /**
     * A code names one account, archived ones included, so a report
     * sorted by code never meets two. The declared length runs first,
     * since a validator of its own replaces fieldConstraints() for the
     * field (the Service renewal_term precedent).
     */
    public function validateCode(mixed $value): true|ValidationError
    {
        $declared = $this->validateByConstraints('code', $value, $this->fieldConstraints()['code']);
        if ($declared !== true) {
            return $declared;
        }

        $code   = trim((string) ($value ?? ''));
        $holder = $code === '' ? null : static::repo()?->findByCode($code, $this->id ? (int) $this->id : null);

        return $holder instanceof Account
            ? ValidationError::validation('code', self::codeTakenMessage($code, $holder))
            : true;
    }

    /** The one sentence every path that refuses a taken code answers with. */
    public static function codeTakenMessage(string $code, Account $holder): string
    {
        return 'Code ' . $code . ' is already used by ' . $holder->name . ($holder->isArchived() ? ' (archived)' : '') . '.';
    }

    public function validateSubtype(mixed $value): true|ValidationError
    {
        if (!in_array((string) $value, self::SUBTYPES[(string) $this->type] ?? [], true)) {
            return ValidationError::validation('subtype', 'Choose a subtype of the account\'s type.');
        }

        $changing = $this->id && (string) $value !== (string) ($this->original['subtype'] ?? $this->subtype);
        if ($changing && $this->isSystem()) {
            return ValidationError::validation('subtype', 'A system account keeps its subtype.');
        }

        return true;
    }

    /** A system account's side is the seed's, as its type is (validateType()). */
    public function validateIsContra(mixed $value): true|ValidationError
    {
        $changing = $this->id && (bool) $value !== (bool) ($this->original['is_contra'] ?? $this->is_contra);

        return $changing && $this->isSystem()
            ? ValidationError::validation('is_contra', 'A system account keeps its side.')
            : true;
    }

    /** One level: a live account of the same type that has no parent of its own, never the account itself. */
    public function validateParentId(mixed $value): true|ValidationError
    {
        $parentId = (int) $value;
        if ($parentId <= 0) {
            return true;
        }

        if ($parentId === (int) $this->id) {
            return ValidationError::validation('parent_id', 'An account cannot be its own parent.');
        }

        $parent = self::find($parentId);
        if (!$parent instanceof Account || $parent->isArchived()) {
            return ValidationError::validation('parent_id', 'Choose a live account as the parent.');
        }

        if ((string) $parent->type !== (string) $this->type) {
            return ValidationError::validation('parent_id', 'A parent account has the same type as its sub-account.');
        }

        if (!empty($parent->parent_id)) {
            return ValidationError::validation('parent_id', 'Sub-accounts nest one level: that account is a sub-account itself.');
        }

        if ($this->id && static::repo()?->findChildren((int) $this->id) !== []) {
            return ValidationError::validation('parent_id', 'This account has sub-accounts of its own, so it cannot become one.');
        }

        return true;
    }

    // -- Labels

    public function typeLabel(): string
    {
        return self::typeLabelFor((string) $this->type);
    }

    public static function typeLabelFor(string $type): string
    {
        return self::TYPE_LABELS[$type] ?? ucfirst(str_replace('_', ' ', $type));
    }

    public function subtypeLabel(): string
    {
        return self::subtypeLabelFor((string) $this->subtype);
    }

    public static function subtypeLabelFor(string $subtype): string
    {
        return self::SUBTYPE_LABELS[$subtype] ?? ucfirst(str_replace('_', ' ', $subtype));
    }

    public static function typeNounFor(string $type): string
    {
        return self::TYPE_NOUNS[$type] ?? str_replace('_', ' ', $type);
    }

    public static function typeHintFor(string $type): string
    {
        return self::TYPE_HINTS[$type] ?? '';
    }

    /**
     * The subtype keys whose label contains the term, so the chart's
     * search finds "Other income" and "Bank account" by the words on
     * the screen rather than the keys in the row.
     *
     * @return list<string>
     */
    public static function subtypeKeysMatching(string $term): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }

        $keys = [];
        foreach (self::SUBTYPE_LABELS as $key => $label) {
            if (mb_stripos($label, $term) !== false) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /** The header's title: the name, or New account until one is typed. */
    public function displayTitle(): string
    {
        $name = trim((string) ($this->name ?? ''));

        return $name !== '' ? $name : 'New account';
    }

    /** @return array<string, array<string, string>> type => subtype => label, for the page's selects */
    public static function subtypeLabels(): array
    {
        $out = [];
        foreach (self::SUBTYPES as $type => $subtypes) {
            foreach ($subtypes as $subtype) {
                $out[$type][$subtype] = self::subtypeLabelFor($subtype);
            }
        }

        return $out;
    }

    // -- State

    public function isSystem(): bool
    {
        return (string) ($this->system_key ?? '') !== '';
    }

    /** An archived account is read-only until it is restored, as its page draws it. */
    public function fieldSaveRefusal(): ?string
    {
        return $this->isArchived() ? 'This account is archived. Restore it to change it.' : null;
    }

    public function isArchived(): bool
    {
        return !empty($this->archived_at);
    }

    public function isContra(): bool
    {
        return !empty($this->is_contra);
    }

    public function isProfitAndLoss(): bool
    {
        return in_array($this->type, self::PROFIT_AND_LOSS_TYPES, true);
    }

    public function hasDebitBalance(): bool
    {
        return in_array($this->type, self::DEBIT_TYPES, true);
    }

    public function hasLines(): bool
    {
        return $this->id ? (bool) static::repo()?->hasLines((int) $this->id) : false;
    }

    // -- Row rules

    /**
     * No row of the chart is managed as a record is trashed and
     * restored: an account archives through the chart service, so the
     * header's trash and the list's deletes answer false for everyone.
     * Viewing and logging stay the tier's.
     */
    public function canActOn(string $ability, int $userId): bool
    {
        return $ability !== 'manage';
    }

    // -- Activity

    /**
     * Keep the row whole across a type change, then note the editable
     * fields this write changes while the original is still the row
     * as loaded. A new type takes its first subtype when the current
     * one is not among its own, and drops a parent of the old type, so
     * the page's follow-up saves confirm a consistent row rather than
     * repair an inconsistent one.
     */
    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        $this->changedFields = [];
        $this->promotedNow   = false;
        if (!$this->id) {
            return;
        }

        // save() has already cleared the flag when the name promotes
        // the row, and original still holds the row as loaded.
        $this->promotedNow = $this->isDirtyField('draft') && !$this->isDraft();

        if ($this->isDirtyField('type') && isset(self::SUBTYPES[(string) $this->type])) {
            if (!in_array((string) $this->subtype, self::SUBTYPES[(string) $this->type], true)) {
                $this->subtype = self::SUBTYPES[(string) $this->type][0];
            }
            if (!empty($this->parent_id)) {
                $this->parent_id = null;
            }
        }

        foreach ($this->editableFields() as $field) {
            if ($this->isDirtyField($field)) {
                $this->changedFields[] = $field;
            }
        }
    }

    protected function afterCreate(): void
    {
        $this->createdNow = true;
    }

    /**
     * Record a creation when the name promotes the draft, else an edit
     * with the fields it changed. The insert itself logs nothing: the
     * chart service logs a preset's accounts as one line and a quick
     * add logs its own, and the archive and restore actions log
     * themselves.
     */
    protected function afterSave(): void
    {
        if ($this->createdNow) {
            $this->createdNow    = false;
            $this->changedFields = [];

            return;
        }

        if ($this->promotedNow) {
            $this->promotedNow   = false;
            $this->changedFields = [];

            LedgerActivityLog::recordFor(
                $this,
                LedgerActivityLog::ACTION_ACCOUNT_CREATED,
                'Created ' . $this->name . ' (' . $this->typeLabel() . ')',
                [],
                get_current_user_id()
            );

            return;
        }

        if ($this->changedFields === []) {
            return;
        }

        LedgerActivityLog::recordFor(
            $this,
            LedgerActivityLog::ACTION_ACCOUNT_EDITED,
            'Edited ' . $this->name . ': ' . implode(', ', $this->changedFields),
            ['fields' => $this->changedFields],
            get_current_user_id()
        );

        $this->changedFields = [];
    }

    // -- Model wrappers (cached repo access)

    public static function findBySystemKey(string $key): ?Account
    {
        return static::repo()?->findBySystemKey($key);
    }

    /**
     * @return Account[]
     */
    public static function findLive(): array
    {
        return static::repo()?->findLive() ?? [];
    }

    /** A name promotes the draft; until then the row is the account page's alone. */
    protected function meetsMinimumCriteria(): bool
    {
        return trim((string) ($this->name ?? '')) !== '';
    }

    // -- Filters

    /** The Chart tab's filters: the archived view (live is the default) and the type a per-type page shows. */
    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'has_archived_at' => ['1' => 'Archived accounts'],
            'type'            => self::TYPE_LABELS,
            default           => [],
        };
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return AccountRepository::class;
    }
}
