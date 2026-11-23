<?php
// src/Model/BankAccount.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Banking\BankingService;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Traits\NotesChanges;
use TSSG\Works\Af\Model\Traits\ReadsJson;
use TSSG\Works\Af\Repository\BankAccountRepository;
use TSSG\Works\Af\Repository\BankLineRepository;
use TSSG\Works\Af\Repository\BankStatementRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\DescribesCalendarEntry;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Service\DeclaresCalendarEntries;
use TSSG\Works\Service\HasCalendarEntries;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;
use TSSG\Works\Utils\ValidationError;

/**
 * An account on the Banking page (modules/banking.md 3 and 4): a
 * bank, card or cash account, or the processor row Stripe Clearing
 * stands behind, one row behind one ledger account. The account page
 * creates the row before the nickname is typed, so it is a draft
 * until it has one, hidden from every list and purged after a day
 * as the chart's and the vendor's drafts are; promotion creates the
 * ledger account through BankingService::ensureLedgerAccount() when
 * none was chosen. The ledger account locks once a line stands on
 * it, the kind decides the ledger account's type, whenever it is
 * chosen (BankingService::fitLedgerAccount(): the nickname comes
 * first on the page, so the row is promoted as a bank account before
 * Card can be picked), and Archive is the
 * end: an account is never trashed, and deleteRefusal() says so. The
 * nickname, institution, kind, last four, ledger account, cadence
 * and sign-in page autosave; the source and its settings are
 * BankAccountHandler's alone, since a secret never rides autosave.
 * last4 is display only and nothing here holds a bank login.
 */
class BankAccount extends AbstractModel implements HasCalendarEntries, DescribesCalendarEntry
{
    use DeclaresCalendarEntries;
    use NotesChanges;
    use ReadsJson;

    public const KIND_CHECKING  = 'checking';
    public const KIND_SAVINGS   = 'savings';
    public const KIND_CARD      = 'card';
    public const KIND_CASH      = 'cash';
    public const KIND_PROCESSOR = 'processor';
    public const KIND_OTHER     = 'other';

    /** The kinds the editor offers; processor is the Stripe row's alone (modules/banking.md 4). */
    public const KIND_LABELS = [
        self::KIND_CHECKING  => 'Checking',
        self::KIND_SAVINGS   => 'Savings',
        self::KIND_CARD      => 'Card',
        self::KIND_CASH      => 'Cash',
        self::KIND_OTHER     => 'Other',
    ];

    public const SOURCE_FILE   = 'file';
    public const SOURCE_STRIPE = 'stripe';
    public const SOURCE_DIRECT = 'direct';

    public const CADENCE_WEEKLY  = 'weekly';
    public const CADENCE_MONTHLY = 'monthly';
    public const CADENCE_NONE    = 'none';

    public const CADENCE_LABELS = [
        self::CADENCE_MONTHLY => 'Monthly',
        self::CADENCE_WEEKLY  => 'Weekly',
        self::CADENCE_NONE    => 'None',
    ];

    /** The statement_due calendar kind and its statuses (modules/banking.md 8, round C). */
    public const CALENDAR_KIND      = 'statement_due';
    public const CALENDAR_DUE       = 'due';
    public const CALENDAR_COMPLETED = 'completed';

    public const CALENDAR_STATUS_LABELS = [
        self::CALENDAR_DUE       => 'Due',
        self::CALENDAR_COMPLETED => 'Imported',
    ];

    private const LOGGED_FIELDS = ['nickname', 'institution', 'kind', 'last4', 'account_id', 'import_cadence', 'sign_in_url', 'source'];

    /** The logged fields as the account page names them (NAVIGATION.md 5). */
    public const CHANGE_LABELS = [
        'nickname'       => 'Nickname',
        'institution'    => 'Institution',
        'kind'           => 'Kind',
        'last4'          => 'Last four',
        'account_id'     => 'Ledger account',
        'import_cadence' => 'Statement cadence',
        'sign_in_url'    => 'Bank sign-in page',
        'source'         => 'Source',
    ];

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'account_id'       => 'fk',
            'nickname'         => 'text',
            'institution'      => 'text',
            'kind'             => 'plaintext',
            'last4'            => 'plaintext',
            'currency'         => 'currency_code',
            'sign_in_url'      => 'url',
            'source'           => 'plaintext',
            'source_config'    => 'json',
            'source_cursor'    => 'plaintext',
            'import_cadence'   => 'plaintext',
            'imported_through' => 'date',
            'statement_due_on' => 'date',
            'last_import_at'   => 'text',
            'last_pull_at'     => 'text',
            'last_pull_error'  => 'text',
            'archived_at'      => 'text',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'nickname'       => ['max_length' => 100],
            'institution'    => ['max_length' => 150],
            'import_cadence' => [
                'in'         => fn() => array_keys(self::CADENCE_LABELS),
                'in_message' => 'A statement comes monthly, weekly or on no schedule.',
            ],
        ];
    }

    /**
     * The account page's fields (modules/banking.md 4). The source and
     * its configuration are not among them: where an account's lines
     * come from is a Works Admin's to change, through
     * BankingService::saveSource(), which refuses the Stripe row and
     * a direct source with no key. While source rode autosave a Works
     * Manager could set the Stripe row to a file import by request,
     * which drops it from the nightly pull.
     */
    protected function editableFields(): array
    {
        return ['nickname', 'institution', 'kind', 'last4', 'account_id', 'import_cadence', 'sign_in_url'];
    }

    protected function displayTitleField(): string
    {
        return 'nickname';
    }

    // -- Validation

    /**
     * Processor is the Stripe row's and not offered; a row that is one
     * stays one. A move between a card and everything else moves the
     * ledger account between a credit card liability and a bank asset
     * with it, which is refused for an account in a family, above
     * sub-accounts or under a parent, since a family shares one type:
     * the move would take the account out from under its parent, and
     * a Kind chosen by mistake and put back would not return it.
     */
    public function validateKind(mixed $value): true|ValidationError
    {
        $kind = (string) $value;
        if ($kind === self::KIND_PROCESSOR) {
            return $this->isProcessor() ? true : ValidationError::validation('kind', 'Processor is the Stripe row\'s kind alone.');
        }
        if (!isset(self::KIND_LABELS[$kind])) {
            return ValidationError::validation('kind', 'An account is checking, savings, a card, cash or other.');
        }
        if ($this->isProcessor()) {
            return ValidationError::validation('kind', 'The Stripe row stays a processor.');
        }

        $ledger = $this->ledgerAccount();
        if (!$ledger instanceof Account || (string) $ledger->type === self::ledgerTypeFor($kind)) {
            return true;
        }

        if (Account::repo()?->findChildren((int) $ledger->id) !== []) {
            return ValidationError::validation('kind', $ledger->name . ' has sub-accounts on the chart, which share its type. Move them out from under it first.');
        }

        $parent = empty($ledger->parent_id) ? null : Account::find((int) $ledger->parent_id);
        if ($parent instanceof Account) {
            return ValidationError::validation('kind', $ledger->name . ' sits under ' . $parent->name . ' on the chart, which shares its type. Move it out from under it first.');
        }

        return true;
    }

    /** Four digits, display only; blank clears it. */
    public function validateLast4(mixed $value): true|ValidationError
    {
        $digits = trim((string) ($value ?? ''));
        if ($digits === '' || preg_match('/^\d{4}$/', $digits)) {
            return true;
        }

        return ValidationError::validation('last4', 'Enter the last four digits of the account, or leave it blank.');
    }

    /** A sign-in page is reached over https, or left blank. */
    public function validateSignInUrl(mixed $value): true|ValidationError
    {
        $url = trim((string) ($value ?? ''));
        if ($url === '') {
            return true;
        }
        if (!preg_match('#^https://[^\s/$.?\#].[^\s]*$#i', $url)) {
            return ValidationError::validation('sign_in_url', 'Enter the bank\'s sign-in page as an https address.');
        }

        return true;
    }

    /**
     * A live asset, bank or liability, credit_card account no other
     * bank row holds, locked once a line stands on this account
     * ("Lines are on this account"); blank means Books creates one at
     * promotion (modules/banking.md 4).
     */
    public function validateAccountId(mixed $value): true|ValidationError
    {
        $accountId = (int) $value;
        $current   = (int) ($this->original['account_id'] ?? 0);

        if ($accountId === $current) {
            return true;
        }
        if ($this->id && $this->lineCount() > 0) {
            return ValidationError::validation('account_id', 'Lines are on this account');
        }
        if ($accountId <= 0) {
            return true;
        }

        $account = Account::find($accountId);
        if (!$account instanceof Account || $account->isDraft() || $account->isArchived()) {
            return ValidationError::validation('account_id', 'Choose a live account from the chart.');
        }
        if (!self::ledgerSubtypeFits($account)) {
            return ValidationError::validation('account_id', 'A bank row stands behind a bank account or a credit card.');
        }
        // The kind and the account behind it agree: a chosen account
        // is never moved across the balance sheet to fit a row.
        if (!$this->isProcessor() && (string) $account->type !== self::ledgerTypeFor((string) ($this->kind ?? ''))) {
            return (string) $account->type === Account::TYPE_LIABILITY
                ? ValidationError::validation('account_id', $account->name . ' is a credit card account. Set Kind to Card first.')
                : ValidationError::validation('account_id', $account->name . ' is a bank account. Set Kind to what it is, not Card, first.');
        }

        $holder = static::repo()?->findByLedgerAccount($accountId);
        if ($holder instanceof self && (int) $holder->id !== (int) $this->id) {
            return ValidationError::validation('account_id', $account->name . ' already has ' . $holder->displayTitle() . ' behind it.');
        }

        return true;
    }

    /** True for the ledger subtypes a bank row may stand behind. */
    public static function ledgerSubtypeFits(Account $account): bool
    {
        return ((string) $account->type === Account::TYPE_ASSET && (string) $account->subtype === 'bank')
            || ((string) $account->type === Account::TYPE_LIABILITY && (string) $account->subtype === 'credit_card');
    }

    // -- State

    /** A nickname promotes the draft; until then the row is the account page's alone. */
    protected function meetsMinimumCriteria(): bool
    {
        return trim((string) ($this->nickname ?? '')) !== '';
    }

    /** An archived bank account is read-only until it is restored, as its page draws it. */
    public function fieldSaveRefusal(): ?string
    {
        return $this->isArchived() ? 'This bank account is archived. Restore it to change it.' : null;
    }

    public function isArchived(): bool
    {
        return !empty($this->archived_at);
    }

    /** Named, untrashed and not archived: the account the lists, the pickers and the Cash panel show. */
    public function isLive(): bool
    {
        return !$this->isDraft() && !$this->isArchived();
    }

    public function isProcessor(): bool
    {
        return (string) $this->kind === self::KIND_PROCESSOR;
    }

    public function isCard(): bool
    {
        return (string) $this->kind === self::KIND_CARD;
    }

    /** True for a source a task pulls (Stripe, a direct adapter); a file account is fed by Import statement. */
    public function hasScheduledSource(): bool
    {
        return (string) ($this->source ?? self::SOURCE_FILE) !== self::SOURCE_FILE;
    }

    /** True for a bring-your-own-key connection (modules/banking.md 5). */
    public function isDirect(): bool
    {
        return (string) ($this->source ?? self::SOURCE_FILE) === self::SOURCE_DIRECT;
    }

    public function kindLabel(): string
    {
        return $this->isProcessor() ? 'Processor' : (self::KIND_LABELS[(string) ($this->kind ?? '')] ?? '');
    }

    public function cadenceLabel(): string
    {
        return self::CADENCE_LABELS[(string) ($this->import_cadence ?? '')] ?? '';
    }

    /** "Operating Checking is archived, never trashed." (modules/banking.md 3); the repository refuses the same way. */
    public function deleteRefusal(): ?string
    {
        return $this->displayTitle() . ' is archived, never trashed.';
    }

    public function displayTitle(): string
    {
        $nickname = trim((string) ($this->nickname ?? ''));

        return $nickname === '' ? 'New account' : $nickname;
    }

    public function adminEditUrl(): string
    {
        return $this->id ? admin_url('admin.php?page=tssg-bank-account-edit&id=' . (int) $this->id) : '';
    }

    // -- The ledger side

    public function currency(): string
    {
        $currency = trim((string) ($this->currency ?? ''));

        return $currency === '' ? AfSettings::currency() : strtoupper($currency);
    }

    public function ledgerAccount(): ?Account
    {
        $id = (int) ($this->account_id ?? 0);

        return $id > 0 ? Account::find($id) : null;
    }

    /** The balance per Books on the account's normal side: what the account holds, or what the card owes. */
    public function ledgerBalance(?LedgerQuery $query = null): Money
    {
        $account = $this->ledgerAccount();
        if (!$account instanceof Account) {
            return Money::ofMinor(0, $this->currency());
        }

        return ($query ?? new LedgerQuery())->balanceOf($account);
    }

    /** The ledger type and subtype the kind decides: a card is a liability, credit_card; everything else an asset, bank. */
    public function ledgerTypeAndSubtype(): array
    {
        return $this->isCard()
            ? [Account::TYPE_LIABILITY, 'credit_card']
            : [Account::TYPE_ASSET, 'bank'];
    }

    /** The ledger type a kind decides, for a kind not yet on the row. */
    public static function ledgerTypeFor(string $kind): string
    {
        return $kind === self::KIND_CARD ? Account::TYPE_LIABILITY : Account::TYPE_ASSET;
    }

    public function lineCount(): int
    {
        return $this->id ? (new BankLineRepository())->countForAccount((int) $this->id) : 0;
    }

    /** The settings a direct source keeps, the key encrypted inside them; never shown whole. */
    public function sourceConfig(): array
    {
        return $this->jsonOf('source_config');
    }

    /** "Statement due, 9 days" while the due date has passed, else '' (modules/banking.md 4). */
    public function dueLabel(string $today): string
    {
        $due = (string) ($this->statement_due_on ?? '');
        if ($due === '' || $due > $today) {
            return '';
        }

        $days = (int) ((new \DateTimeImmutable($today))->diff(new \DateTimeImmutable($due))->format('%a'));

        return 'Statement due' . ($days > 0 ? ', ' . $days . ($days === 1 ? ' day' : ' days') : '');
    }

    public function importedThroughLabel(): string
    {
        $date = (string) ($this->imported_through ?? '');

        return $date === '' ? '' : FormatUtils::date($date);
    }

    // -- Auto fields and activity

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (trim((string) ($this->currency ?? '')) === '') {
            $this->currency = AfSettings::currency();
        }
        if (trim((string) ($this->source ?? '')) === '') {
            $this->source = self::SOURCE_FILE;
        }

        $this->noteChanges(self::LOGGED_FIELDS);
    }

    /**
     * Promotion creates the ledger account when none was chosen and
     * logs the account, whether the nickname arrived on a later save
     * (the account page) or on the insert itself (a script, the
     * assistant); an edit of a logged field carries the old and new
     * values; a cadence change moves the due date. The service is paid
     * and may be absent from the build, which carries no Banking screen
     * to create an account from.
     */
    protected function afterSave(): void
    {
        $notes = $this->takeNotes();
        if ($this->isDraft() || !class_exists(BankingService::class)) {
            return;
        }

        $service = new BankingService();

        if ($notes['insert'] || $notes['promoted']) {
            $service->promoted($this, get_current_user_id());

            return;
        }

        if ($notes['changes'] === []) {
            return;
        }

        $service->edited($this, $notes['changes'], get_current_user_id());
    }

    // -- HasCalendarEntries (modules/banking.md 8)

    /**
     * The nudge on the calendar: one all-day row on statement_due_on
     * while the account is live, fed by files and on a cadence, shown
     * to the last importer and to anyone who sees every schedule, and
     * one on the day the latest statement landed, marked Imported
     * (CALENDAR_COMPLETED, one of core's inactive statuses) so the month
     * shows when it was last done. An import moves the first and writes
     * the second; an archive, a scheduled source or a cadence of None
     * removes both. The bill's rows are the mould (Bill::calendarEntries()).
     */
    public function calendarEntries(): array
    {
        if (!$this->id || !$this->isLive() || $this->isProcessor() || $this->hasScheduledSource()
            || (string) ($this->import_cadence ?? '') === self::CADENCE_NONE) {
            return [];
        }

        $latest   = (new BankStatementRepository())->findByAccount((int) $this->id, 1)[0] ?? null;
        $importer = $latest instanceof BankStatement ? ((int) ($latest->imported_by ?? 0) ?: null) : null;
        $entries  = [];

        $due    = (string) ($this->statement_due_on ?? '');
        $window = $due !== '' ? $this->calendarWindow($due, null, null) : null;
        if ($window !== null) {
            $entries[] = $this->calendarRow(1, self::CALENDAR_DUE, $importer, $window);
        }

        $landed = $latest instanceof BankStatement ? substr((string) ($latest->created_at ?? ''), 0, 10) : '';
        $window = $landed !== '' ? $this->calendarWindow($landed, null, null) : null;
        if ($window !== null) {
            $entries[] = $this->calendarRow(2, self::CALENDAR_COMPLETED, $importer, $window);
        }

        return $entries;
    }

    /**
     * One all-day row, as HasCalendarEntries lists its keys.
     *
     * @param array{starts_at: string, ends_at: string, all_day: int} $window
     * @return array<string, mixed>
     */
    private function calendarRow(int $day, string $status, ?int $person, array $window): array
    {
        return [
            'entry_key'    => CalendarEntry::entryKey($day),
            'kind'         => self::CALENDAR_KIND,
            'status'       => $status,
            'user_id'      => $person,
            'lead_user_id' => $person,
            'client_id'    => null,
            'job_id'       => null,
            'starts_at'    => $window['starts_at'],
            'ends_at'      => $window['ends_at'],
            'all_day'      => $window['all_day'],
            'blocks_time'  => 0,
            'span_day'     => 1,
            'span_days'    => 1,
            'uid'          => CalendarEntry::uid(self::CALENDAR_KIND, (int) $this->id, $day),
        ];
    }

    /**
     * The row's words: "Statement due: Operating Checking", the import
     * page with the account chosen for a viewer who may open it, and
     * the facts the detail sheet lists with the sign-in page its Open
     * bank sign-in button opens (calendar.partials.detail-statement_due).
     */
    public function calendarDisplay(int $viewer, string $today): array
    {
        $canOpen = $viewer > 0 && user_can($viewer, Access::readCapabilityForModel(self::class));
        $due     = (string) ($this->statement_due_on ?? '');

        return [
            'title'  => 'Statement due: ' . $this->displayTitle(),
            'url'    => $canOpen ? admin_url('admin.php?page=tssg-bank-import&account=' . (int) $this->id) : '',
            'detail' => [
                'nickname'    => $this->displayTitle(),
                'accountUrl'  => $canOpen ? $this->adminEditUrl() : '',
                'institution' => trim((string) ($this->institution ?? '')),
                'last4'       => trim((string) ($this->last4 ?? '')),
                'through'     => $this->importedThroughLabel(),
                'cadence'     => $this->cadenceLabel(),
                'dueDate'     => $due !== '' ? FormatUtils::date($due) : '',
                'overdue'     => $due !== '' && $due <= $today,
                'signInUrl'   => trim((string) ($this->sign_in_url ?? '')),
            ],
        ];
    }

    // -- Model wrappers (cached repo access)

    /**
     * @return BankAccount[]
     */
    public static function findLive(): array
    {
        return static::repo()?->findLive() ?? [];
    }

    public static function findStripeRow(): ?BankAccount
    {
        return static::repo()?->findProcessorRow();
    }

    public static function findByLedgerAccount(int $accountId): ?BankAccount
    {
        return static::repo()?->findByLedgerAccount($accountId);
    }

    // -- Filters

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'kind'            => self::KIND_LABELS + [self::KIND_PROCESSOR => 'Processor'],
            'source'          => [self::SOURCE_FILE => 'File import', self::SOURCE_STRIPE => 'Stripe payouts'],
            'due'             => ['now' => 'Due now', 'week' => 'Due this week', 'none' => 'Not due'],
            'has_archived_at' => ['1' => 'Archived accounts'],
            default           => [],
        };
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return BankAccountRepository::class;
    }
}
