<?php
// src/Model/Expense.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Billing\BooksBillables;
use TSSG\Works\Af\Expenses\AccountOptions;
use TSSG\Works\Af\Expenses\RecurringSchedule;
use TSSG\Works\Af\Expenses\ExpenseService;
use TSSG\Works\Af\Expenses\PartyJobs;
use TSSG\Works\Af\Ledger\PostsToLedger;
use TSSG\Works\Traits\NotesChanges;
use TSSG\Works\Af\Model\Traits\PostableDocument;
use TSSG\Works\Af\Model\Traits\ReadsMoney;
use TSSG\Works\Af\Repository\BillPaymentAllocationRepository;
use TSSG\Works\Af\Repository\ExpenseLineRepository;
use TSSG\Works\Af\Repository\ExpenseRepository;
use TSSG\Works\Af\Repository\VendorRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Utils\Money;
use TSSG\Works\Utils\ValidationError;

/**
 * A purchase paid at the time (modules/expenses.md 3 and 4): the
 * lumber on the card, the fuel, the subscription, with its lines by
 * category, its receipt and whose money paid it. The row the expense
 * editor creates is a draft until it has a total above zero with
 * every line on an account (meetsMinimumCriteria()), out of every
 * list, count and report and never posted; the reference is assigned
 * at promotion and the date defaults to today. total is the sum of
 * the lines, recomputed on every save, and a line change calls
 * settle() so the parent's updated_at moves and the engine reposts
 * through ExpenseService, which afterSave(), delete() and restore()
 * hand the record to.
 *
 * Paid by says whose money: a business account (paid_from_account_id,
 * Undeposited Funds while unset), the owner's own, or a team member's,
 * whose reimbursement is a payment to the staff vendor (round C). A
 * posted expense dated on or before the lock date is not edited,
 * trashed or restored, and one billed to an invoice is not trashed
 * (deleteRefusal()). The engine posts each line's account against the
 * paying side (DocumentMapper).
 */
class Expense extends AbstractModel implements PostsToLedger
{
    use NotesChanges;
    use HasDateFilter;
    use PostableDocument;
    use ReadsMoney;

    public const REFERENCE_PREFIX = 'EXP';

    public const PAID_BY_ACCOUNT = 'account';
    public const PAID_BY_OWNER   = 'owner';
    public const PAID_BY_STAFF   = 'staff';

    /** The three Paid by choices in the owner's words (modules/expenses.md 4). */
    public const PAID_BY_LABELS = [
        self::PAID_BY_ACCOUNT => 'Business account',
        self::PAID_BY_OWNER   => 'My own money',
        self::PAID_BY_STAFF   => 'A team member',
    ];

    public const METHOD_LABELS = [
        'card'  => 'Card',
        'cash'  => 'Cash',
        'check' => 'Check',
        'ach'   => 'ACH',
        'other' => 'Other',
    ];

    public const SOURCE_MANUAL    = 'manual';
    public const SOURCE_INBOX     = 'inbox';
    public const SOURCE_FIELD     = 'field';
    public const SOURCE_RECURRING = 'recurring';
    public const SOURCE_BANK_LINE = 'bank_line';

    public const SOURCE_LABELS = [
        self::SOURCE_MANUAL    => 'Entered by hand',
        self::SOURCE_INBOX     => 'Receipt inbox',
        self::SOURCE_FIELD     => 'Field capture',
        self::SOURCE_RECURRING => 'Repeat',
        self::SOURCE_BANK_LINE => 'Bank statement',
    ];

    /** The row's part of the posting fingerprint; the lines join it in postingFingerprint() (modules/expenses.md 3). */
    public const FINGERPRINT_FIELDS = ['expense_date', 'paid_by', 'paid_from_account_id', 'paid_by_user_id', 'vendor_id', 'currency', 'total', 'client_ref', 'job_ref'];

    /** The fingerprint fields as the expense editor names them (NAVIGATION.md 5). */
    public const CHANGE_LABELS = [
        'expense_date'         => 'Date',
        'paid_by'              => 'Paid by',
        'paid_from_account_id' => 'Paid from',
        'paid_by_user_id'      => 'Paid by',
        'vendor_id'            => 'Paid to',
        'currency'             => 'Currency',
        'total'                => 'Total',
        'client_ref'           => 'Client',
        'job_ref'              => 'Job',
    ];

    /** The fields a billed expense keeps as they were until the invoice line is removed (round E). */
    private const BILLED_FIELDS = ['billable', 'markup_percent', 'client_ref', 'job_ref'];

    /** @var ExpenseLine[]|null */
    private ?array $lines = null;

    protected static function documentDateField(): string
    {
        return 'expense_date';
    }

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'expense_date'         => 'date',
            'vendor_id'            => 'fk',
            'payee'                => 'text',
            'paid_by'              => 'plaintext',
            'paid_from_account_id' => 'fk',
            'paid_by_user_id'      => 'fk',
            'method'               => 'plaintext',
            'total'                => 'money',
            'tax_amount'           => 'money',
            'currency'             => 'currency_code',
            'client_ref'           => 'fk',
            'job_ref'              => 'fk',
            'billable'             => 'bool',
            'markup_percent'       => 'money',
            'billed_line_ref'      => 'fk',
            'memo'                 => 'plaintext',
            'is_recurring'         => 'bool',
            'recurring_frequency'  => 'plaintext',
            'custom_interval_days' => 'positive_int',
            'next_generation_date' => 'date',
            'recurring_source_id'  => 'fk',
            'recurring_review'     => 'bool',
            'source'               => 'plaintext',
            'created_by'           => 'fk',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'payee'   => ['max_length' => 255],
            'paid_by' => [
                'in'         => fn() => array_keys(self::PAID_BY_LABELS),
                'in_message' => 'Paid by is a business account, your own money or a team member.',
            ],
            'method'  => [
                'in'         => fn() => array_keys(self::METHOD_LABELS),
                'in_message' => 'The method is card, cash, check, ACH or other.',
            ],
            'source'  => [
                'in' => fn() => array_keys(self::SOURCE_LABELS),
            ],
            'recurring_frequency' => [
                'in'         => fn() => array_keys(RecurringSchedule::FREQUENCIES),
                'in_message' => 'A repeat is weekly, every two weeks, monthly, quarterly, yearly or every so many days.',
            ],
        ];
    }

    /** The expense editor's fields (modules/expenses.md 4); the total is settle()'s and the lines ride ExpenseLineHandler. */
    protected function editableFields(): array
    {
        return [
            'expense_date', 'vendor_id', 'payee', 'paid_by', 'paid_from_account_id', 'paid_by_user_id',
            'method', 'tax_amount', 'client_ref', 'job_ref', 'billable', 'markup_percent', 'memo',
        ];
    }

    protected function displayTitleField(): string
    {
        return 'reference';
    }

    // -- Validation

    /**
     * The lock rule first, then the reconciled rule on the fields the
     * entry reads, then the billed lock on the fields the invoice line
     * froze, then the field's own rules.
     */
    public function validateField(string $key, mixed $value): true|ValidationError
    {
        $lock = $this->lockRefusal();
        if ($lock !== null) {
            return ValidationError::validation($key, $lock);
        }

        if (in_array($key, self::FINGERPRINT_FIELDS, true)) {
            $reconciled = $this->reconciledRefusal() ?? $this->reimbursedRefusal(true);
            if ($reconciled !== null) {
                return ValidationError::validation($key, $reconciled);
            }
        }

        if (in_array($key, self::BILLED_FIELDS, true)) {
            $billed = $this->billedRefusal();
            if ($billed !== null) {
                return ValidationError::validation($key, $billed);
            }
        }

        return parent::validateField($key, $value);
    }

    public function validateExpenseDate(mixed $value): true|ValidationError
    {
        return $this->validateDocumentDate('expense_date', $value);
    }

    /** A live vendor, never a team member: the staff vendor is the reimbursement's, not the purchase's. */
    public function validateVendorId(mixed $value): true|ValidationError
    {
        $vendorId = (int) $value;
        if ($vendorId <= 0) {
            return true;
        }

        $vendor = Vendor::find($vendorId);
        if (!$vendor instanceof Vendor || $vendor->isDraft() || $vendor->isDeleted()) {
            return ValidationError::validation('vendor_id', 'Choose a vendor from the list, or keep the name as typed.');
        }
        if ($vendor->isArchived()) {
            return ValidationError::validation('vendor_id', $vendor->displayTitle() . ' is archived. Restore it, or choose another vendor.');
        }
        if ($vendor->isStaff()) {
            return ValidationError::validation('vendor_id', 'An expense is paid to a vendor, not to a team member; Paid by says whose money it was.');
        }

        return true;
    }

    /** A team member of the business, paid back through their staff vendor (round C). */
    public function validatePaidByUserId(mixed $value): true|ValidationError
    {
        $userId = (int) $value;
        if ($userId <= 0) {
            return true;
        }

        if (!Access::isFieldUser($userId)) {
            return ValidationError::validation('paid_by_user_id', 'Choose a team member from the list.');
        }

        return true;
    }

    /**
     * A live bank, card or cash account, which is to say one the Paid
     * from picker lists (AccountOptions::payingAccounts()), checked on
     * the way back (core's SECURITY.md, rule 14). Any asset or
     * liability used to pass, so a posted id made an expense paid from
     * Accounts Receivable or Sales Tax Payable, and its entry credited
     * that account.
     */
    public function validatePaidFromAccountId(mixed $value): true|ValidationError
    {
        $accountId = (int) $value;
        if ($accountId <= 0) {
            return true;
        }

        $account = Account::find($accountId);
        if (!$account instanceof Account || $account->isDraft()) {
            return ValidationError::validation('paid_from_account_id', 'Choose an account from the list, or leave it for later.');
        }
        if ($account->isArchived()) {
            return ValidationError::validation('paid_from_account_id', $account->name . ' is archived. Choose a live account.');
        }
        if (!isset(AccountOptions::payingAccounts()[$accountId])) {
            return ValidationError::validation('paid_from_account_id', 'Choose a live bank, card or cash account.');
        }

        return true;
    }

    public function validateTaxAmount(mixed $value): true|ValidationError
    {
        return BillLine::validateNotNegative($value, 'tax_amount', 'Tax paid is a positive figure, or none.');
    }

    public function validateMarkupPercent(mixed $value): true|ValidationError
    {
        return BillLine::validateMarkup($value, 'markup_percent');
    }

    /** A job of the client named above, through Party::jobsFor(). */
    public function validateJobRef(mixed $value): true|ValidationError
    {
        return self::validateJobOfClient((int) $value, (int) ($this->client_ref ?? 0));
    }

    /** Shared with BillLine and MileageTrip: a job belongs to the client the record names. */
    public static function validateJobOfClient(int $jobRef, int $clientRef): true|ValidationError
    {
        if ($jobRef <= 0) {
            return true;
        }
        if ($clientRef <= 0) {
            return ValidationError::validation('job_ref', 'Choose the client first.');
        }
        if (!(new PartyJobs())->belongsTo($clientRef, $jobRef)) {
            return ValidationError::validation('job_ref', 'Choose a job of the client named above.');
        }

        return true;
    }

    // -- Lines and amounts

    /**
     * @return ExpenseLine[] in sort order
     */
    public function lines(): array
    {
        if ($this->lines === null) {
            $this->lines = $this->id ? ExpenseLine::findByExpense((int) $this->id) : [];
        }

        return $this->lines;
    }

    public function currency(): string
    {
        $currency = trim((string) ($this->currency ?? ''));

        return $currency === '' ? AfSettings::currency() : strtoupper($currency);
    }

    public function total(): Money
    {
        return self::moneyOf($this->total, $this->currency());
    }

    public function taxAmount(): Money
    {
        return self::moneyOf($this->tax_amount, $this->currency());
    }

    /** The sum of the lines, read fresh from the table. */
    public function linesTotal(): Money
    {
        $this->lines = null;
        $sum         = $this->id ? (new ExpenseLineRepository())->sumAmounts((int) $this->id) : '0';

        return self::moneyOf($sum, $this->currency());
    }

    /**
     * A save after a line changed: the total follows the lines on
     * every save (setAutoFields()), so this is the save itself, made
     * whether or not a figure moved so the row's updated_at records the
     * change beneath it, the draft promotes once the lines meet the
     * test, and the engine sees the fingerprint again.
     */
    public function settle(): void
    {
        if ($this->id) {
            $this->save();
        }
    }

    // -- State

    public function paidByLabel(): string
    {
        return self::PAID_BY_LABELS[(string) ($this->paid_by ?? '')] ?? '';
    }

    public function methodLabel(): string
    {
        return self::METHOD_LABELS[(string) ($this->method ?? '')] ?? '';
    }

    public function isBilled(): bool
    {
        return (int) ($this->billed_line_ref ?? 0) > 0;
    }

    /** The vendor's name, else the payee as typed. */
    public function paidTo(): string
    {
        $vendor = $this->vendor_id ? Vendor::find((int) $this->vendor_id) : null;
        if ($vendor instanceof Vendor) {
            return $vendor->displayTitle();
        }

        return trim((string) ($this->payee ?? ''));
    }

    /**
     * A total above zero with every line on an account promotes the
     * draft (modules/expenses.md 3); a team member's expense also names
     * who paid, and a copy a repeat made for review waits until it is
     * approved (round D).
     */
    protected function meetsMinimumCriteria(): bool
    {
        if (!$this->id || $this->isHeldForReview()) {
            return false;
        }

        if ((string) ($this->paid_by ?? '') === self::PAID_BY_STAFF && (int) ($this->paid_by_user_id ?? 0) <= 0) {
            return false;
        }

        $lines = $this->lines();
        if ($lines === []) {
            return false;
        }

        $currency = $this->currency();
        $total    = Money::ofMinor(0, $currency);
        foreach ($lines as $line) {
            if ((int) $line->account_id <= 0 || $line->amount($currency)->isNegative()) {
                return false;
            }
            $total = $total->plus($line->amount($currency));
        }

        return !$total->isZero();
    }


    // -- The repeat (round D)

    public function isRecurring(): bool
    {
        return !empty($this->is_recurring);
    }

    /** A copy the repeat made that waits for a person's approval before it counts. */
    public function isReviewCopy(): bool
    {
        return (int) ($this->recurring_source_id ?? 0) > 0 && !empty($this->recurring_review);
    }

    /**
     * A draft that waits for a person before it counts: a copy a
     * repeat made for review, or an expense the assistant drafted or
     * a receipt's reading filled in, which nobody has looked at yet
     * (the owner's decision D2 of security pass 5). The mark is the
     * review column, which on a document that is no repeat's source
     * means exactly this; Approve in the editor clears it
     * (RecurringDocuments::approve()), and the expense then counts
     * the moment it is complete, as any does.
     */
    public function isHeldForReview(): bool
    {
        return $this->isDraft() && !empty($this->recurring_review) && !$this->isRecurring();
    }

    /** A draft held for a person is kept: core's daily cleanup of abandoned drafts passes it over. */
    public function isKeptDraft(): bool
    {
        return $this->isHeldForReview() && !$this->isDeleted();
    }

    /** The document this copy was made from, while it stands. */
    public function recurringSource(): ?self
    {
        $id = (int) ($this->recurring_source_id ?? 0);

        return $id > 0 ? static::find($id) : null;
    }

    // -- Labels

    /** The header's title: the reference, or New expense until the draft promotes. */
    public function displayTitle(): string
    {
        return $this->postingReference() ?? 'New expense';
    }

    /** The expense editor, for the short record routes and the assistant's links. */
    public function adminEditUrl(): string
    {
        return $this->id ? admin_url('admin.php?page=tssg-expense-edit&id=' . (int) $this->id) : '';
    }

    // -- Trash

    /**
     * "EXP-000031 was billed on INV-000042. Remove the invoice line
     * first." while the invoice line stands, null otherwise.
     */
    public function billedRefusal(): ?string
    {
        if (!$this->isBilled()) {
            return null;
        }

        return BooksBillables::refusal($this->referenceLabel(), (int) $this->billed_line_ref);
    }

    /** The billed sentence, else the lock sentence, else the reconciled one, else null (modules/expenses.md 3). */
    public function deleteRefusal(): ?string
    {
        return $this->billedRefusal() ?? $this->lockRefusal() ?? $this->reconciledRefusal() ?? $this->reimbursedRefusal();
    }

    /**
     * An expense a team member has been paid back for is held as a paid
     * bill is: a payment not voided names it, so a change to what it
     * owes, or the trash, would leave that payment settling a payable
     * that no longer stands (security pass 5, R3 F6).
     */
    public function reimbursedRefusal(bool $forChange = false): ?string
    {
        if (!$this->id || $this->isDraft()) {
            return null;
        }

        $paid = Money::fromDecimal((new BillPaymentAllocationRepository())->sumForExpense((int) $this->id), $this->currency());
        if ($paid->isZero()) {
            return null;
        }

        return $this->referenceLabel() . ' has been paid back. Void the payment ' . ($forChange ? 'to change it.' : 'first.');
    }

    /** The refusal, the soft delete, the void of the posting, the log: every trash path, the bulk bar's included, runs here. */
    public function delete(): bool
    {
        if ($this->deleteRefusal() !== null) {
            return false;
        }

        if (!parent::delete()) {
            return false;
        }

        (new ExpenseService())->afterTrash($this);
        ExpenseActivityLog::recordFor($this, ExpenseActivityLog::ACTION_TRASHED, 'Trashed ' . $this->displayTitle(), [], get_current_user_id());

        return true;
    }

    /** The lock rule, the restore, the posting of the state again, the log. */
    public function restore(): bool
    {
        if ($this->lockRefusal() !== null || !parent::restore()) {
            return false;
        }

        (new ExpenseService())->afterRestore($this);
        ExpenseActivityLog::recordFor($this, ExpenseActivityLog::ACTION_RESTORED, 'Restored ' . $this->displayTitle(), [], get_current_user_id());

        return true;
    }

    // -- PostsToLedger

    public function postingSourceType(): string
    {
        return Posting::SOURCE_EXPENSE;
    }

    public function postingFingerprint(): array
    {
        $currency = $this->currency();
        $lines    = [];
        foreach ($this->lines() as $line) {
            $lines[] = [
                'account_id' => (int) $line->account_id,
                'amount'     => $line->amount($currency)->toDecimal(),
            ];
        }

        return [
            'expense_date'         => $this->postingDate(),
            'paid_by'              => (string) $this->paid_by,
            'paid_from_account_id' => $this->paid_from_account_id ? (int) $this->paid_from_account_id : null,
            'paid_by_user_id'      => $this->paid_by_user_id ? (int) $this->paid_by_user_id : null,
            'vendor_id'            => $this->vendor_id ? (int) $this->vendor_id : null,
            'currency'             => $currency,
            'total'                => $this->total()->toDecimal(),
            'client_ref'           => $this->client_ref ? (int) $this->client_ref : null,
            'job_ref'              => $this->job_ref ? (int) $this->job_ref : null,
            'lines'                => $lines,
        ];
    }

    /** 'EXP-000031, Home Depot, lumber for Johnson deck': the reference, who was paid, then the memo or the first line. */
    public function postingLabel(): string
    {
        $memo  = trim(strtok((string) ($this->memo ?? ''), "\n") ?: '');
        $first = $this->lines()[0] ?? null;
        $note  = $memo !== '' ? $memo : trim((string) ($first?->description ?? ''));

        return implode(', ', array_filter([$this->referenceLabel(), $this->paidTo(), $note], static fn(string $part): bool => $part !== ''));
    }

    // -- Auto fields and activity

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (trim((string) ($this->currency ?? '')) === '') {
            $this->currency = AfSettings::currency();
        }
        if (empty($this->expense_date)) {
            $this->expense_date = current_time('Y-m-d');
        }
        if ($this->id) {
            $this->total = $this->linesTotal()->toDecimal();
        }
        if (!$this->isDraft()) {
            $this->assignReference(self::REFERENCE_PREFIX);
        }

        $this->noteChanges(self::FINGERPRINT_FIELDS);
    }

    /**
     * Created on promotion, with the source; Edited when a fingerprint
     * field moved; the insert and a draft's edits log nothing. Then the
     * service posts, once, or again when the fingerprint moved.
     */
    protected function afterSave(): void
    {
        $notes = $this->takeNotes();
        if ($notes['insert'] || $this->isDraft()) {
            return;
        }

        if ($notes['promoted']) {
            ExpenseActivityLog::recordFor(
                $this,
                ExpenseActivityLog::ACTION_CREATED,
                'Created ' . $this->displayTitle(),
                ['source' => (string) ($this->source ?? self::SOURCE_MANUAL)],
                get_current_user_id()
            );
        } elseif ($notes['changes'] !== []) {
            ExpenseActivityLog::recordFor(
                $this,
                ExpenseActivityLog::ACTION_EDITED,
                'Edited ' . $this->displayTitle() . ': ' . $this->changedFieldLabels($notes['changes']),
                ['changes' => $notes['changes']],
                get_current_user_id()
            );
        }

        (new ExpenseService())->afterSave($this);
    }

    // -- Filters

    /** The Expenses tab's filters (modules/expenses.md 4): the date range, the vendor, the category, what it was paid from (Not sure yet first, for the expenses still unset), and where it came from. */
    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'expense_date_range'   => self::getDateRangeOptions(),
            'vendor_id'            => (new VendorRepository())->options(),
            'category'             => AccountOptions::categories(),
            'paid_from_account_id' => [ExpenseRepository::PAID_FROM_NONE => 'Not sure yet'] + AccountOptions::payingAccounts(),
            'paid_by'              => self::PAID_BY_LABELS,
            'source'               => self::SOURCE_LABELS,
            'is_recurring'         => RecurringSchedule::FILTER_OPTIONS,
            'billing'              => BooksBillables::FILTER_OPTIONS,
            default                => [],
        };
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return ExpenseRepository::class;
    }
}
