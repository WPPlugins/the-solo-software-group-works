<?php
// src/Model/Bill.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Billing\BooksBillables;
use TSSG\Works\Af\Expenses\BillService;
use TSSG\Works\Af\Expenses\RecurringSchedule;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Ledger\PostsToLedger;
use TSSG\Works\Traits\NotesChanges;
use TSSG\Works\Af\Model\Traits\PostableDocument;
use TSSG\Works\Af\Model\Traits\ReadsMoney;
use TSSG\Works\Af\Repository\BillLineRepository;
use TSSG\Works\Af\Repository\BillPaymentAllocationRepository;
use TSSG\Works\Af\Repository\BillPaymentRepository;
use TSSG\Works\Af\Repository\BillRepository;
use TSSG\Works\Af\Repository\VendorCreditRepository;
use TSSG\Works\Af\Repository\VendorRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\DescribesCalendarEntry;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Model\MessageQueue;
use TSSG\Works\Service\DeclaresCalendarEntries;
use TSSG\Works\Service\HasCalendarEntries;
use TSSG\Works\Service\HasScheduledMessages;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Service\SchedulesMessages;
use TSSG\Works\Service\TssgUserRecipient;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;
use TSSG\Works\Utils\ValidationError;

/**
 * A purchase owed and paid later (modules/expenses.md 3): a vendor's
 * invoice with its lines, due date, payments and credits. The row the
 * bill editor creates is a draft until it has a vendor and one line
 * with a category and an amount (meetsMinimumCriteria()), out of every
 * list, count, balance and report and never posted; the reference is
 * assigned at promotion. The arithmetic is Money: subtotal is the
 * lines, total adds tax_amount, balance_due takes the payments and
 * credits off, and status follows the amounts (open, partial, paid)
 * with void an action's; every save recomputes them from what stands
 * (setAutoFields()), and a line change calls settle() so the parent's
 * updated_at moves and the engine reposts through BillService, which
 * afterSave(), delete() and restore() hand the record to.
 *
 * A bill with payments is edited, voided or trashed only after its
 * payments are voided; validateField() refuses a fingerprint field
 * with the sentence, as BillService does. A posted bill dated on or
 * before the lock date is not edited, trashed or restored
 * (PostableDocument). The engine posts each line's account for its
 * amount plus its share of the tax against Accounts Payable under the
 * vendor's dimension (DocumentMapper).
 *
 * An open or partial bill with a due date declares two things more
 * (modules/expenses.md 8, round D): the af-bill-due reminder to
 * whoever entered it, queued af_bill_reminder_days before the due
 * date and gated on the balance still owed (HasScheduledMessages),
 * and one all-day row on the calendar's bill_due kind, labelled by
 * the bill itself (HasCalendarEntries, DescribesCalendarEntry); a
 * paid bill's row is marked done (CALENDAR_PAID), so the dashboard's
 * Next passes over it. Both are declarations the reconcilers converge
 * to on every save.
 */
class Bill extends AbstractModel implements PostsToLedger, HasScheduledMessages, HasCalendarEntries, DescribesCalendarEntry
{
    use NotesChanges;
    use HasDateFilter;
    use PostableDocument;
    use ReadsMoney;
    use SchedulesMessages;
    use DeclaresCalendarEntries;

    public const STATUS_OPEN    = 'open';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_PAID    = 'paid';
    public const STATUS_VOID    = 'void';

    /** The four states in the invoice's words (modules/expenses.md 4). */
    public const STATUS_LABELS = [
        self::STATUS_OPEN    => 'Open',
        self::STATUS_PARTIAL => 'Partial',
        self::STATUS_PAID    => 'Paid',
        self::STATUS_VOID    => 'Void',
    ];

    public const REFERENCE_PREFIX = 'BILL';

    /** The reminder's notifier and the calendar kind (modules/expenses.md 8). */
    public const REMINDER_SLUG = 'af-bill-due';
    public const CALENDAR_KIND = 'bill_due';

    /**
     * A paid bill's calendar row status: one of core's
     * CalendarEntry::INACTIVE_STATUSES, so the dashboard's Next passes
     * over a bill nothing is owed on and the calendar draws the row as
     * done under Skipped and completed.
     */
    public const CALENDAR_PAID = 'completed';

    /** The bill_due kind's status labels (AfApp::calendarKinds()): a paid bill's row reads Paid. */
    public const CALENDAR_STATUS_LABELS = [
        self::STATUS_OPEN    => 'Open',
        self::STATUS_PARTIAL => 'Partial',
        self::CALENDAR_PAID  => 'Paid',
    ];

    /** The row's part of the posting fingerprint; the lines join it in postingFingerprint() (modules/expenses.md 3). */
    public const FINGERPRINT_FIELDS = ['vendor_id', 'bill_date', 'currency', 'tax_amount', 'total'];

    /** The fingerprint fields as the bill editor names them (NAVIGATION.md 5). */
    public const CHANGE_LABELS = [
        'vendor_id'  => 'Vendor',
        'bill_date'  => 'Bill date',
        'currency'   => 'Currency',
        'tax_amount' => 'Tax',
        'total'      => 'Total',
    ];

    /** @var BillLine[]|null */
    private ?array $lines = null;

    protected static function documentDateField(): string
    {
        return 'bill_date';
    }

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'vendor_id'            => 'fk',
            'vendor_invoice_no'    => 'text',
            'bill_date'            => 'date',
            'due_date'             => 'date',
            'status'               => 'plaintext',
            'subtotal'             => 'money',
            'tax_amount'           => 'money',
            'total'                => 'money',
            'amount_paid'          => 'money',
            'credits_applied'      => 'money',
            'balance_due'          => 'money',
            'currency'             => 'currency_code',
            'memo'                 => 'plaintext',
            'is_recurring'         => 'bool',
            'recurring_frequency'  => 'plaintext',
            'custom_interval_days' => 'positive_int',
            'next_generation_date' => 'date',
            'recurring_source_id'  => 'fk',
            'recurring_review'     => 'bool',
            'created_by'           => 'fk',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'vendor_invoice_no' => ['max_length' => 100],
            'due_date'          => ['date' => true, 'date_message' => 'Enter the due date as a calendar date.'],
            'status'            => [
                'in'         => fn() => array_keys(self::STATUS_LABELS),
                'in_message' => 'A bill is open, partial, paid or void.',
            ],
            'recurring_frequency' => [
                'in'         => fn() => array_keys(RecurringSchedule::FREQUENCIES),
                'in_message' => 'A repeat is weekly, every two weeks, monthly, quarterly, yearly or every so many days.',
            ],
        ];
    }

    /** The bill editor's header fields (modules/expenses.md 4); the amounts are settle()'s and the lines ride BillLineHandler. */
    protected function editableFields(): array
    {
        return ['vendor_id', 'vendor_invoice_no', 'bill_date', 'due_date', 'tax_amount', 'memo'];
    }

    protected function displayTitleField(): string
    {
        return 'reference';
    }

    // -- Validation

    /**
     * The lock rule first, then the payments rule for a field of the
     * fingerprint, then the field's own rules.
     */
    public function validateField(string $key, mixed $value): true|ValidationError
    {
        $lock = $this->lockRefusal();
        if ($lock !== null) {
            return ValidationError::validation($key, $lock);
        }

        // A void bill is a record of what was undone: its page draws
        // every field closed, and this is the rule behind the page.
        if ($this->isVoid()) {
            return ValidationError::validation($key, $this->referenceLabel() . ' is void.');
        }

        if (in_array($key, self::FINGERPRINT_FIELDS, true)) {
            $payments = $this->paymentsRefusal(true);
            if ($payments !== null) {
                return ValidationError::validation($key, $payments);
            }
        }

        return parent::validateField($key, $value);
    }

    /** A bill may be dated before the Books start date: it is then an opening bill (isOpening()). */
    public function validateBillDate(mixed $value): true|ValidationError
    {
        return $this->validateDocumentDate('bill_date', $value, true);
    }

    /** A live vendor, never a team member: a bill is addressed to a vendor alone (modules/vendors.md 15, question 6). */
    public function validateVendorId(mixed $value): true|ValidationError
    {
        $vendorId = (int) $value;
        if ($vendorId <= 0) {
            return true;
        }

        $vendor = Vendor::find($vendorId);
        if (!$vendor instanceof Vendor || $vendor->isDraft() || $vendor->isDeleted()) {
            return ValidationError::validation('vendor_id', 'Choose a vendor from the list.');
        }
        if ($vendor->isArchived()) {
            return ValidationError::validation('vendor_id', $vendor->displayTitle() . ' is archived. Restore it, or choose another vendor.');
        }
        if ($vendor->isStaff()) {
            return ValidationError::validation('vendor_id', 'A bill is never addressed to a team member.');
        }

        return true;
    }

    /**
     * Not below zero and not above the most one amount may be, as an
     * expense's tax is held (BillLine::validateNotNegative()). A tax past
     * JournalService::LINE_CEILING overflowed the bill's total on the
     * save and answered a server error (security pass 5, ledger.md's
     * checklist, a second door to SEC-84).
     */
    public function validateTaxAmount(mixed $value): true|ValidationError
    {
        return BillLine::validateNotNegative($value, 'tax_amount', 'Tax is a positive figure, or none.');
    }

    // -- Lines and amounts

    /**
     * @return BillLine[] in sort order
     */
    public function lines(): array
    {
        if ($this->lines === null) {
            $this->lines = $this->id ? BillLine::findByBill((int) $this->id) : [];
        }

        return $this->lines;
    }

    public function currency(): string
    {
        $currency = trim((string) ($this->currency ?? ''));

        return $currency === '' ? AfSettings::currency() : strtoupper($currency);
    }

    public function subtotal(): Money
    {
        return self::moneyOf($this->subtotal, $this->currency());
    }

    public function taxAmount(): Money
    {
        return self::moneyOf($this->tax_amount, $this->currency());
    }

    public function total(): Money
    {
        return self::moneyOf($this->total, $this->currency());
    }

    public function amountPaid(): Money
    {
        return self::moneyOf($this->amount_paid, $this->currency());
    }

    public function creditsApplied(): Money
    {
        return self::moneyOf($this->credits_applied, $this->currency());
    }

    public function balanceDue(): Money
    {
        return self::moneyOf($this->balance_due, $this->currency());
    }

    /**
     * A save after a line, a payment or a credit changed: the amounts
     * follow what stands on every save (computeAmounts()), so this is
     * the save itself, made whether or not a figure moved so the row's
     * updated_at records the change beneath it and the engine sees the
     * fingerprint again.
     */
    public function settle(): void
    {
        if ($this->id) {
            $this->save();
        }
    }

    /**
     * The bill's arithmetic from what stands: the lines, the tax, the
     * allocations of payments not voided and the credits applied, in
     * Money, then the status.
     */
    private function computeAmounts(): void
    {
        $currency    = $this->currency();
        $this->lines = null;
        $subtotal    = self::moneyOf((new BillLineRepository())->sumAmounts((int) $this->id), $currency);
        $total       = $subtotal->plus($this->taxAmount());
        $paid        = self::moneyOf((new BillPaymentAllocationRepository())->sumForBill((int) $this->id), $currency);
        $credits     = self::moneyOf((new VendorCreditRepository())->sumAppliedForBill((int) $this->id), $currency);
        $balance     = $total->minus($paid)->minus($credits);

        $this->subtotal        = $subtotal->toDecimal();
        $this->total           = $total->toDecimal();
        $this->amount_paid     = $paid->toDecimal();
        $this->credits_applied = $credits->toDecimal();
        $this->balance_due     = $balance->toDecimal();
        $this->status          = $this->derivedStatus($total, $paid->plus($credits), $balance);
    }

    private function derivedStatus(Money $total, Money $settled, Money $balance): string
    {
        if (!empty($this->voided_at)) {
            return self::STATUS_VOID;
        }
        if (!$total->isZero() && ($balance->isZero() || $balance->isNegative())) {
            return self::STATUS_PAID;
        }

        return $settled->isZero() ? self::STATUS_OPEN : self::STATUS_PARTIAL;
    }

    // -- State

    public static function statuses(): array
    {
        return self::STATUS_LABELS;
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
     * repeat made for review, or a bill the assistant drafted, which
     * nobody has looked at yet (the owner's decision D2 of security
     * pass 5; Expense::isHeldForReview() has the whole of it).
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

    // -- HasScheduledMessages (modules/expenses.md 8)

    /**
     * One reminder, af_bill_reminder_days before the due date at nine,
     * while the bill is open or partial with a balance owed and the
     * reminder has not gone out; none for a draft, a trashed, paid or
     * void bill, a due date already passed when the bill is saved, or
     * a setting of 0. The worker's gate (BillService::stillOwed())
     * catches a payment that lands between the declaration and the
     * send.
     */
    public function desiredSchedules(): array
    {
        if (!$this->id || $this->isDraft() || $this->isDeleted() || empty($this->due_date)) {
            return [];
        }
        if (!$this->owes()) {
            return [];
        }

        $days = AfSettings::billReminderDays();
        if ($days <= 0 || (string) $this->due_date < current_time('Y-m-d')) {
            return [];
        }

        $repo = MessageQueue::repo();
        if ($repo && $repo->countSentBySubject(static::class, (int) $this->id, self::REMINDER_SLUG) > 0) {
            return [];
        }

        $recipient = $this->reminderRecipient();
        if ($recipient === null) {
            return [];
        }

        return [[
            'slug'          => self::REMINDER_SLUG,
            'scheduled_for' => gmdate('Y-m-d 09:00:00', strtotime('-' . $days . ' days', strtotime((string) $this->due_date))),
            'context'       => ['bill_id' => (int) $this->id],
            'recipient'     => $recipient,
            'gate'          => [BillService::class, 'stillOwed'],
        ]];
    }

    public function defaultRecipient(): ?object
    {
        return $this->reminderRecipient();
    }

    /** Open or partial with a balance above zero. */
    public function owes(): bool
    {
        return in_array((string) $this->status, [self::STATUS_OPEN, self::STATUS_PARTIAL], true)
            && !$this->balanceDue()->isZero()
            && !$this->balanceDue()->isNegative();
    }

    /** Whoever entered the bill, or the Works Admin when that account is gone. */
    private function reminderRecipient(): ?TssgUserRecipient
    {
        $creator = (int) ($this->created_by ?? 0);

        if ($creator > 0 && get_userdata($creator)) {
            return TssgUserRecipient::resolveById($creator);
        }

        return TssgUserRecipient::resolveById(NotificationService::adminRecipientId());
    }

    // -- HasCalendarEntries (modules/expenses.md 8)

    /**
     * One all-day row on the due date, shown to whoever entered the
     * bill and to anyone who sees every schedule; a paid bill keeps
     * its row, marked done (CALENDAR_PAID), and a void, trashed or
     * draft one has none.
     */
    public function calendarEntries(): array
    {
        if (!$this->id || $this->isDraft() || $this->isDeleted() || $this->isVoid() || empty($this->due_date)) {
            return [];
        }

        $window = $this->calendarWindow((string) $this->due_date, null, null);
        if ($window === null) {
            return [];
        }

        $person = (int) ($this->created_by ?? 0) ?: null;

        return [[
            'entry_key'    => CalendarEntry::entryKey(1),
            'kind'         => self::CALENDAR_KIND,
            'status'       => $this->isPaid() ? self::CALENDAR_PAID : (string) $this->status,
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
            'uid'          => CalendarEntry::uid(self::CALENDAR_KIND, (int) $this->id),
        ]];
    }

    /**
     * The row's words: the vendor and the balance owed as the title,
     * or the vendor and "paid" once nothing is owed, so a settled bill
     * never reads as a $0.00 obligation on the calendar or as the
     * dashboard's next item; the bill's page for a viewer at the core
     * tier; and the facts the detail sheet lists
     * (calendar.partials.detail-bill_due).
     */
    public function calendarDisplay(int $viewer, string $today): array
    {
        $vendor  = $this->vendorName();
        $balance = FormatUtils::currency($this->balanceDue()->toDecimal(), $this->currency());
        $canOpen = $viewer > 0 && user_can($viewer, Access::capabilityForModel(self::class));
        $record  = $this->vendor_id ? Vendor::find((int) $this->vendor_id) : null;

        return [
            'title'  => ($vendor !== '' ? $vendor : $this->displayTitle()) . ($this->isPaid() ? ', paid' : ', ' . $balance . ' due'),
            'url'    => $canOpen ? $this->adminEditUrl() : '',
            'detail' => [
                'reference'   => $this->displayTitle(),
                'vendor'      => $vendor,
                'vendorUrl'   => $canOpen && $record instanceof Vendor ? $record->adminEditUrl() : '',
                'total'       => FormatUtils::currency($this->total()->toDecimal(), $this->currency()),
                'balance'     => $balance,
                'statusLabel' => self::STATUS_LABELS[(string) $this->status] ?? '',
                'dueDate'     => FormatUtils::date((string) $this->due_date),
                'overdue'     => $this->owes() && (string) $this->due_date < $today,
                'memo'        => trim(wp_strip_all_tags((string) ($this->memo ?? ''))),
            ],
        ];
    }

    /** The bill editor, for the short record routes and the assistant's links. */
    public function adminEditUrl(): string
    {
        return $this->id ? admin_url('admin.php?page=tssg-bill-edit&id=' . (int) $this->id) : '';
    }

    public function isVoid(): bool
    {
        return !empty($this->voided_at) || $this->status === self::STATUS_VOID;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    /**
     * Whether the due date falls before the bill date. Nothing refuses
     * the pair, since a bill entered late can mean it; the editor says
     * so under the Due date, because a bill dated that way is overdue
     * from the day it is counted.
     */
    public function dueBeforeBillDate(): bool
    {
        return !empty($this->bill_date)
            && !empty($this->due_date)
            && strtotime((string) $this->due_date) < strtotime((string) $this->bill_date);
    }

    /** Open or partial: a bill a payment may settle. */
    public function isOutstanding(): bool
    {
        return !$this->isDraft() && !$this->isDeleted() && in_array($this->status, [self::STATUS_OPEN, self::STATUS_PARTIAL], true);
    }

    /** The payments not voided that settle this bill, by their allocations. */
    public function livePaymentCount(): int
    {
        return $this->id ? (new BillPaymentRepository())->countLiveForBill((int) $this->id) : 0;
    }

    /**
     * "BILL-000012 has payments. Void them to change it." for an edit,
     * "BILL-000012 has 2 payments. Void them first." for a void or a
     * trash; null while no payment stands (modules/expenses.md 4).
     */
    public function paymentsRefusal(bool $forChange = false): ?string
    {
        $count = $this->livePaymentCount();
        if ($count === 0) {
            return $this->creditsRefusal($forChange);
        }

        if ($forChange) {
            return $this->referenceLabel() . ' has payments. Void them to change it.';
        }

        return $this->referenceLabel() . ' has ' . $count . ($count === 1 ? ' payment. Void it first.' : ' payments. Void them first.');
    }

    /**
     * A bill a vendor credit is applied to is held as one a payment
     * reached is, so paymentsRefusal() asks this when no payment
     * stands. Until pass 5 of the security review such a bill could be
     * trashed or voided with the credit left applied to it, moved to
     * another vendor, or cut below what the credit took (R2 K3).
     */
    public function creditsRefusal(bool $forChange = false): ?string
    {
        $count = $this->id ? count((new VendorCreditRepository())->findAppliedToBill((int) $this->id)) : 0;
        if ($count === 0) {
            return null;
        }

        return $this->referenceLabel()
            . ($count === 1 ? ' has a credit applied. Void it ' : ' has ' . $count . ' credits applied. Void them ')
            . ($forChange ? 'to change it.' : 'first.');
    }

    /** A vendor and one line with a category and an amount promote the draft; a copy a repeat made for review waits until it is approved (round D). */
    protected function meetsMinimumCriteria(): bool
    {
        if ((int) ($this->vendor_id ?? 0) <= 0 || !$this->id || $this->isHeldForReview()) {
            return false;
        }

        $currency = $this->currency();
        foreach ($this->lines() as $line) {
            if ((int) $line->account_id > 0 && !$line->amount($currency)->isZero() && !$line->amount($currency)->isNegative()) {
                return true;
            }
        }

        return false;
    }

    // -- Labels

    /** The header's title: the reference, or New bill until the draft promotes. */
    public function displayTitle(): string
    {
        return $this->postingReference() ?? 'New bill';
    }

    public function vendorName(): string
    {
        $vendor = $this->vendor_id ? Vendor::find((int) $this->vendor_id) : null;

        return $vendor instanceof Vendor ? $vendor->displayTitle() : '';
    }

    // -- Trash

    /** The payments sentence, else the billed sentence, else the lock sentence, else null (modules/expenses.md 3). */
    public function deleteRefusal(): ?string
    {
        return $this->paymentsRefusal() ?? $this->billedRefusal() ?? $this->lockRefusal();
    }

    /** "BILL-000012 has a line billed on INV-000042. Remove the invoice line first." while one stands, null otherwise (round E). */
    public function billedRefusal(): ?string
    {
        foreach ($this->lines() as $line) {
            if ($line->isBilled()) {
                return BooksBillables::refusal($this->referenceLabel() . ' has a line that', (int) $line->billed_line_ref);
            }
        }

        return null;
    }

    /** A trash of an open bill is a void plus hide, every path included; one with payments is refused. */
    public function delete(): bool
    {
        if ($this->deleteRefusal() !== null) {
            return false;
        }

        if (!parent::delete()) {
            return false;
        }

        (new BillService())->afterTrash($this);
        ExpenseActivityLog::recordFor($this, ExpenseActivityLog::ACTION_TRASHED, 'Trashed ' . $this->displayTitle(), [], get_current_user_id());

        return true;
    }

    /** The lock rule, the restore, the posting of the state again, the log. */
    public function restore(): bool
    {
        if ($this->lockRefusal() !== null || !parent::restore()) {
            return false;
        }

        (new BillService())->afterRestore($this);
        ExpenseActivityLog::recordFor($this, ExpenseActivityLog::ACTION_RESTORED, 'Restored ' . $this->displayTitle(), [], get_current_user_id());

        return true;
    }

    // -- From before the Books start date

    /**
     * True for a bill dated before the Books start date
     * (modules/setup.md 5): what the business still owed a vendor
     * when the books began. It is entered at what was still owed and
     * posts one opening entry, Opening Balance Equity against
     * Accounts Payable, dated the day before the start date, as an
     * invoice from before the start posts its opening receivable;
     * its payments and credits post as any bill's. The start date
     * does not move once Books is live, so a bill never changes sides
     * but by its own date being edited.
     */
    public function isOpening(): bool
    {
        $start = (new PeriodService())->booksStartDate();
        $date  = $this->postingDate();

        return $start !== null && $date !== '' && $date < $start;
    }

    /** An opening bill's entry is dated the day before the start date, so the lock is asked about that day. */
    public function entryDate(): string
    {
        return $this->isOpening()
            ? (string) (new PeriodService())->dayBeforeStart()
            : $this->postingDate();
    }

    // -- PostsToLedger

    public function postingSourceType(): string
    {
        return Posting::SOURCE_BILL;
    }

    public function postingFingerprint(): array
    {
        $currency = $this->currency();
        $lines    = [];
        foreach ($this->lines() as $line) {
            $lines[] = [
                'account_id' => (int) $line->account_id,
                'amount'     => $line->amount($currency)->toDecimal(),
                'client_ref' => $line->client_ref ? (int) $line->client_ref : null,
                'job_ref'    => $line->job_ref ? (int) $line->job_ref : null,
            ];
        }

        return [
            'vendor_id'  => (int) $this->vendor_id,
            'bill_date'  => $this->postingDate(),
            'currency'   => $currency,
            'tax_amount' => $this->taxAmount()->toDecimal(),
            'total'      => $this->total()->toDecimal(),
            'lines'      => $lines,
        ];
    }

    /** 'BILL-000012, Home Depot, lumber for Johnson deck': the reference, the vendor, then the memo or the first line. */
    public function postingLabel(): string
    {
        $memo  = trim(strtok((string) ($this->memo ?? ''), "\n") ?: '');
        $first = $this->lines()[0] ?? null;
        $note  = $memo !== '' ? $memo : trim((string) ($first?->description ?? ''));

        return implode(', ', array_filter([$this->referenceLabel(), $this->vendorName(), $note], static fn(string $part): bool => $part !== ''));
    }

    // -- Auto fields and activity

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (trim((string) ($this->currency ?? '')) === '') {
            $this->currency = AfSettings::currency();
        }
        if (empty($this->bill_date)) {
            $this->bill_date = current_time('Y-m-d');
        }
        if (!empty($this->bill_date)
            && (int) ($this->vendor_id ?? 0) > 0
            && (empty($this->due_date) || $this->dueDateFollows())
        ) {
            $this->due_date = self::dueDateFor((string) $this->bill_date, (int) $this->vendor_id);
        }
        if ($this->id) {
            $this->computeAmounts();
        }
        if (!$this->isDraft()) {
            $this->assignReference(self::REFERENCE_PREFIX);
        }

        $this->noteChanges(self::FINGERPRINT_FIELDS);
    }

    /**
     * Whether the due date goes with a bill date or a vendor this save
     * moved (modules/expenses.md 4). It does while it still reads what
     * the stored bill date and the stored vendor's terms gave, which
     * is a date nobody set: a bill made today and then dated last
     * December is due thirty days after that, not thirty days from
     * today. A date a person typed reads otherwise and stays, as does
     * one this same save changes. Where the vendor's terms have
     * changed since, the date no longer reads what they give and
     * stays as well, since nothing tells it from one that was typed.
     */
    private function dueDateFollows(): bool
    {
        $billDate = (string) ($this->original['bill_date'] ?? '');
        $vendorId = (int) ($this->original['vendor_id'] ?? 0);

        if ($billDate === '' || $vendorId <= 0 || $this->isDirtyField('due_date')) {
            return false;
        }

        if ($billDate === (string) $this->bill_date && $vendorId === (int) $this->vendor_id) {
            return false;
        }

        return (string) $this->due_date === self::dueDateFor($billDate, $vendorId);
    }

    /** A bill date plus a vendor's terms, thirty days where the vendor is gone; the cash outlook dates a repeating bill by it. */
    public static function dueDateFor(string $billDate, int $vendorId): string
    {
        $vendor = Vendor::find($vendorId);
        $terms  = $vendor instanceof Vendor ? (int) ($vendor->terms_days ?? 30) : 30;

        return (new \DateTimeImmutable($billDate))->modify('+' . max(0, $terms) . ' days')->format('Y-m-d');
    }

    /**
     * Created on promotion, Edited when a fingerprint field moved; the
     * insert and a draft's edits log nothing. Then the service posts,
     * once, or again when the fingerprint moved.
     */
    protected function afterSave(): void
    {
        $notes = $this->takeNotes();
        if ($notes['insert'] || $this->isDraft()) {
            return;
        }

        if ($notes['promoted']) {
            ExpenseActivityLog::recordFor($this, ExpenseActivityLog::ACTION_CREATED, 'Created ' . $this->displayTitle(), ['source' => 'page'], get_current_user_id());
        } elseif ($notes['changes'] !== []) {
            ExpenseActivityLog::recordFor(
                $this,
                ExpenseActivityLog::ACTION_EDITED,
                'Edited ' . $this->displayTitle() . ': ' . $this->changedFieldLabels($notes['changes']),
                ['changes' => $notes['changes']],
                get_current_user_id()
            );
        }

        (new BillService())->afterSave($this);
    }

    // -- Model wrappers (cached repo access)

    /**
     * @return Bill[]
     */
    public static function findOpenByVendor(int $vendorId): array
    {
        return static::repo()?->findOpenByVendor($vendorId) ?? [];
    }

    // -- Filters

    /** The Bills tab's filters (modules/expenses.md 4): the status, the vendor and the due window. */
    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'status'       => self::STATUS_LABELS,
            'vendor_id'    => (new VendorRepository())->options(),
            'due'          => BillRepository::DUE_WINDOWS,
            'is_recurring' => RecurringSchedule::FILTER_OPTIONS,
            default        => [],
        };
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return BillRepository::class;
    }
}
