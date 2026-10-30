<?php
// src/Model/Invoice.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Events\CrmEvents;
use TSSG\Works\Data\Currencies;
use TSSG\Works\Model\Traits\HasCurrency;
use TSSG\Works\Model\Traits\HasReferenceNumber;
use TSSG\Works\Model\Traits\HasTitleOwnership;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Service\HasScheduledMessages;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Service\SchedulesMessages;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\MessageQueue;

/**
 * Invoice model.
 *
 * Single model, no type discriminator. Deposit behavior
 * controlled by is_deposit flag. Recurring config via
 * is_recurring and associated fields.
 *
 * Status lifecycle: UNSENT -> SENT -> VIEWED -> PARTIAL -> PAID
 * Terminal: CANCELLED, SUPERSEDED, REFUNDED
 * Overdue is computed, not a status.
 */
class Invoice extends AbstractModel implements HasScheduledMessages
{
    use HasDateFilter;
    use HasTitleOwnership;
    use HasReferenceNumber;
    use HasCurrency;
    use SchedulesMessages;

    // -- Status constants

    public const STATUS_UNSENT     = 'unsent';
    public const STATUS_SENT       = 'sent';
    public const STATUS_VIEWED     = 'viewed';
    public const STATUS_PARTIAL    = 'partial';
    public const STATUS_PAID       = 'paid';
    public const STATUS_CANCELLED  = 'cancelled';
    public const STATUS_SUPERSEDED = 'superseded';
    public const STATUS_REFUNDED   = 'refunded';

    /**
     * Display-only, never stored. Overdue is computed from due_date
     * against the live statuses, so it cannot be a column value, but
     * it is the state an operator most often wants to filter to.
     */
    public const DISPLAY_PAST_DUE = 'past_due';

    // -- Recurring frequency constants

    public const FREQ_WEEKLY    = 'weekly';
    public const FREQ_BIWEEKLY  = 'biweekly';
    public const FREQ_MONTHLY   = 'monthly';
    public const FREQ_QUARTERLY = 'quarterly';
    public const FREQ_ANNUALLY  = 'annually';
    public const FREQ_CUSTOM    = 'custom';

    // -- Field declarations

    protected function editableFields(): array
    {
        return [
            'title', 'client_id', 'contact_id', 'proposal_id',
            'personal_note', 'issue_date', 'due_date',
            'due_date_preset', 'terms_override', 'currency',
            'tax_rate', 'discount_amount', 'discount_is_percent',
            'is_recurring', 'recurring_frequency',
            'custom_interval_days', 'next_generation_date'
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'personal_note'      => 'plaintext',
            'terms_override'     => 'html',
            'stipulations'       => 'html',
            'currency'           => 'currency_code',
            'discount_is_percent' => 'bool',
            'is_deposit'         => 'bool',
            'is_recurring'       => 'bool',
            'discount_amount'    => 'money',
            'subtotal'           => 'money',
            'tax_amount'         => 'money',
            'total'              => 'money',
            'amount_paid'        => 'money',
            'balance_due'        => 'money',
            'credits_applied'    => 'money',
            'deposit_applied'    => 'money',
            'issue_date'         => 'date',
            'due_date'           => 'date',
            'next_generation_date' => 'date',
            'prepared_by'        => 'fk',
            'service_id'         => 'fk',
            'client_id'          => 'fk',
            'contact_id'         => 'fk',
            'proposal_id'        => 'fk',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'title'         => ['max_length' => 255],
            'personal_note' => ['max_length' => 5000],
            'status' => [
                'in' => fn() => array_keys(self::statuses()),
                'in_message' => 'Please select a valid status.',
            ],
            'tax_rate' => [
                'min_value' => 0,
                'max_value' => 100,
                'range_message' => 'Tax rate must be between 0 and 100 (e.g. 8.5 for 8.5%).',
            ],
            'recurring_frequency' => [
                'in' => fn() => array_keys(self::frequencies()),
                'in_message' => 'Please select a valid frequency.',
            ],
        ];
    }

    // -- HasReferenceNumber config

    protected function referencePrefix(): string
    {
        return 'INV';
    }

    // -- Model label (deposit-aware)

    public function modelLabel(): string
    {
        return $this->isDeposit() ? 'Deposit Invoice' : 'Invoice';
    }
    
    public function formattedIssueDate(): string
    {
        return $this->issue_date
            ? FormatUtils::date($this->issue_date)
            : '--';
    }

    // -- Status helpers

    public static function statuses(): array
    {
        return [
            self::STATUS_UNSENT     => 'Unsent',
            self::STATUS_SENT       => 'Sent',
            self::STATUS_VIEWED     => 'Viewed',
            self::STATUS_PARTIAL    => 'Partial',
            self::STATUS_PAID       => 'Paid',
            self::STATUS_CANCELLED  => 'Cancelled',
            self::STATUS_SUPERSEDED => 'Superseded',
            self::STATUS_REFUNDED   => 'Refunded',
        ];
    }

    /**
     * Stored statuses plus the synthetic 'past_due', for the list
     * filter dropdown. Never used to label a stored value.
     */
    public static function displayStatuses(): array
    {
        return self::statuses()
            + [self::DISPLAY_PAST_DUE => 'Past Due'];
    }

    /**
     * Statuses an unpaid invoice can be sitting in when its due date
     * passes. The single definition behind both isOverdue() and the
     * repository's past_due filter, so the badge and the filter can
     * never disagree.
     *
     * @return string[]
     */
    public static function overdueStatuses(): array
    {
        return [
            self::STATUS_SENT,
            self::STATUS_VIEWED,
            self::STATUS_PARTIAL,
        ];
    }

    public static function frequencies(): array
    {
        return [
            self::FREQ_WEEKLY    => 'Weekly',
            self::FREQ_BIWEEKLY  => 'Biweekly',
            self::FREQ_MONTHLY   => 'Monthly',
            self::FREQ_QUARTERLY => 'Quarterly',
            self::FREQ_ANNUALLY  => 'Annually',
            self::FREQ_CUSTOM    => 'Custom',
        ];
    }

    // -- State checks

    public function canSend(): bool
    {
        return $this->status === self::STATUS_UNSENT
            && !$this->isDraft();
    }

    /**
     * Settled statuses resend too. A paid or refunded invoice is still
     * the client's record of what happened, and a refund is exactly the
     * outcome someone asks to be sent again. Only the states with
     * nothing to show a client are excluded: never sent, cancelled, or
     * superseded by another document.
     */
    public function canResend(): bool
    {
        return in_array($this->status, [
            self::STATUS_SENT,
            self::STATUS_VIEWED,
            self::STATUS_PARTIAL,
            self::STATUS_PAID,
            self::STATUS_REFUNDED,
        ], true);
    }

    public function canRecordPayment(): bool
    {
        return in_array($this->status, [
            self::STATUS_UNSENT,
            self::STATUS_SENT,
            self::STATUS_VIEWED,
            self::STATUS_PARTIAL,
        ], true) && !$this->isDraft();
    }

    public function canRefund(): bool
    {
        return in_array($this->status, [
            self::STATUS_PAID,
            self::STATUS_PARTIAL,
        ], true) && (float) ($this->amount_paid ?? 0) > 0;
    }

    public function canAdjust(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function canCancel(): bool
    {
        return !in_array($this->status, [
            self::STATUS_PAID,
            self::STATUS_REFUNDED,
            self::STATUS_SUPERSEDED,
            self::STATUS_CANCELLED,
        ], true);
    }

    public function canConsolidate(): bool
    {
        return in_array($this->status, [
            self::STATUS_UNSENT,
            self::STATUS_SENT,
            self::STATUS_VIEWED,
            self::STATUS_PARTIAL,
        ], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [
            self::STATUS_PAID,
            self::STATUS_CANCELLED,
            self::STATUS_SUPERSEDED,
            self::STATUS_REFUNDED,
        ], true);
    }

    public function isOverdue(): bool
    {
        if (!$this->due_date) {
            return false;
        }

        return strtotime($this->due_date)
            < strtotime(current_time('Y-m-d'))
            && in_array($this->status, self::overdueStatuses(), true);
    }

    public function isDeposit(): bool
    {
        return (bool) ($this->is_deposit ?? false);
    }

    // -- Recurring

    public function isRecurring(): bool
    {
        return (bool) ($this->is_recurring ?? false);
    }

    public function isRecurringChild(): bool
    {
        return !empty($this->recurring_source_id);
    }

    public function canSkip(): bool
    {
        return $this->isRecurring()
            && !empty($this->next_generation_date)
            && !$this->isTerminal();
    }

    /**
     * A generated child can be skipped (cancelled without sending)
     * when it is standalone (no service billing tie), still unsent,
     * and untouched by money.
     */
    public function canSkipAsChild(): bool
    {
        return $this->isRecurringChild()
            && empty($this->service_id)
            && $this->status === self::STATUS_UNSENT
            && (float) ($this->amount_paid ?? 0) <= 0;
    }

    public function canDisableRecurring(): bool
    {
        return $this->isRecurring();
    }

    public function frequencyLabel(): string
    {
        return self::frequencies()[$this->recurring_frequency] ?? '';
    }

    /**
     * The next generation date one cycle forward from a given date.
     */
    public function computeNextGenerationDate(string $fromDate): ?string
    {
        return $this->shiftGenerationDate($fromDate, 1);
    }

    /**
     * One cycle back, for reversing a skip.
     */
    public function computePrevGenerationDate(string $fromDate): ?string
    {
        return $this->shiftGenerationDate($fromDate, -1);
    }

    /**
     * Shift a date by one cycle in either direction using the
     * recurring frequency. Day and week cadences shift by days;
     * month cadences shift whole months and clamp the day to the
     * target month so an end-of-month date never overflows. The
     * clamp reads the day from the date passed in, so a stream that
     * lands on the 28th in February continues on the 28th rather
     * than snapping back to the 31st.
     */
    private function shiftGenerationDate(string $fromDate, int $direction): ?string
    {
        $freq = $this->recurring_frequency;
        if (!$freq) {
            return null;
        }

        $from = new \DateTime($fromDate);

        switch ($freq) {
            case self::FREQ_WEEKLY:
                return (clone $from)->modify(($direction * 7) . ' days')->format('Y-m-d');
            case self::FREQ_BIWEEKLY:
                return (clone $from)->modify(($direction * 14) . ' days')->format('Y-m-d');
            case self::FREQ_CUSTOM:
                $days = (int) $this->custom_interval_days;
                return $days > 0
                    ? (clone $from)->modify(($direction * $days) . ' days')->format('Y-m-d')
                    : null;
            case self::FREQ_MONTHLY:
                return self::shiftMonths($from, $direction);
            case self::FREQ_QUARTERLY:
                return self::shiftMonths($from, $direction * 3);
            case self::FREQ_ANNUALLY:
                return self::shiftMonths($from, $direction * 12);
            default:
                return null;
        }
    }

    /**
     * Add whole months to a date, clamping the day to the target
     * month's length (Jan 31 + 1 month -> Feb 28).
     */
    private static function shiftMonths(\DateTime $from, int $months): string
    {
        $anchorDay = (int) $from->format('j');
        $total     = (int) $from->format('Y') * 12 + ((int) $from->format('n') - 1) + $months;
        $year      = intdiv($total, 12);
        $month     = ($total % 12) + 1;
        $lastDay   = (int) (new \DateTime(sprintf('%04d-%02d-01', $year, $month)))->format('t');

        return sprintf('%04d-%02d-%02d', $year, $month, min($anchorDay, $lastDay));
    }

    // -- Refund

    /**
     * Whether the client can request a refund on the public
     * page. Requires: client refunds enabled, invoice PAID,
     * and paid_at within the configured refund window.
     */
    public function canRequestRefund(): bool
    {
        if ($this->status !== self::STATUS_PAID) {
            return false;
        }

        if (!Settings::get(SettingKeys::CLIENT_REFUND_ENABLED, false)) {
            return false;
        }

        if (!$this->paid_at) {
            return false;
        }

        $windowDays = (int) Settings::get(
            SettingKeys::REFUND_WINDOW_DAYS, 30
        );
        $paidTime = strtotime($this->paid_at);
        $deadline = strtotime("+{$windowDays} days", $paidTime);

        return time() <= $deadline;
    }

    public function hasPendingRefund(): bool
    {
        if (!$this->id) {
            return false;
        }

        return !empty(Payment::findPendingRefunds($this->id));
    }

    public function refundableAmount(): float
    {
        if (!$this->id) {
            return 0.0;
        }

        return Payment::refundableAmount($this->id);
    }

    // -- Currency (supplements HasCurrency trait)

    public function formattedBalance(): string
    {
        return FormatUtils::currency(
            $this->balance_due,
            $this->effectiveCurrency()
        );
    }

    // -- Public URL

    public function adminEditUrl(): string
    {
        if (!$this->id) {
            return '';
        }

        return admin_url(
            'admin.php?page=tssg-invoice-edit&id=' . $this->id
        );
    }

    public function publicUrl(): string
    {
        if (!$this->public_token) {
            return '';
        }

        return home_url(user_trailingslashit('tssg/invoice/' . $this->public_token));
    }

    // -- Display helpers

    public function preparerName(): string
    {
        $id = (int) ($this->prepared_by ?? 0);
        return $id > 0 ? $this->resolveAdminName($id) : '';
    }

    // -- Terms resolution

    public function resolvedTerms(): string
    {
        if (!empty(trim($this->terms_override ?? ''))) {
            return $this->terms_override;
        }

        return Settings::string(SettingKeys::TERMS_INVOICE, '')
            ?: Settings::string(SettingKeys::TERMS_GENERAL, '');
    }

    // -- afterSave (title ownership flag reset)

    protected function afterSave(): void
    {
        $this->resetTitleOwnershipFlag();
    }

    // -- Domain events

    /**
     * The billing events ride the model's own writes, so every path
     * that issues, edits, voids or removes an invoice announces it
     * (CrmEvents, EVENTS.md). The row as loaded is what tells an
     * issue from an edit, and a void from a status the row already
     * had; a delete reads its revision while the lines still exist.
     */
    public function save(): bool
    {
        $before = $this->id ? $this->original : null;

        if (!parent::save()) {
            return false;
        }

        CrmEvents::invoiceSaved($this, $before);

        return true;
    }

    public function delete(): bool
    {
        $revision = CrmEvents::invoiceRevision($this);

        if (!parent::delete()) {
            return false;
        }

        CrmEvents::invoiceDeleted($this, $revision);

        return true;
    }

    public function forceDelete(): bool
    {
        $revision = CrmEvents::invoiceRevision($this);

        if (!parent::forceDelete()) {
            return false;
        }

        CrmEvents::invoiceDeleted($this, $revision);

        return true;
    }

    // -- Auto fields

    protected function setAutoFields(): void
    {
        parent::setAutoFields();
        
        if (!$this->id && !$this->prepared_by) {
            $this->prepared_by = get_current_user_id() ?: null;
        }

        if (!$this->id && empty($this->status)) {
            $this->status = self::STATUS_UNSENT;
        }

        if (!$this->id && empty($this->reference_number)) {
            $this->reference_number = $this->generateReferenceNumber();
        }

        if (!$this->id && empty($this->issue_date)) {
            $this->issue_date = current_time('Y-m-d');
        }

        $this->applyTitleOwnership();
    }

    // -- Draft promotion

    protected function meetsMinimumCriteria(): bool
    {
        return !empty($this->client_id) && $this->hasLineItems();
    }

    public function hasLineItems(): bool
    {
        return count($this->lineItems()) > 0;
    }

    /**
     * Invoices fill from line items, so the preset bar retires once any
     * line item exists.
     */
    public function hasPresetableContent(): bool
    {
        return $this->hasLineItems();
    }

    // -- Validators (complex, non-declarative)

    /**
     * Fields the system still writes on a settled invoice. Money
     * columns are computed rather than typed, lifecycle stamps and
     * status are how a refund or a consolidation records itself,
     * and the public token is reissued independently of any edit.
     */
    private const SYSTEM_WRITABLE = [
        'status',
        'sent_at', 'viewed_at', 'paid_at', 'cancelled_at', 'refunded_at',
        'subtotal', 'tax_amount', 'total',
        'amount_paid', 'balance_due', 'deposit_applied', 'credits_applied',
        'consolidated_into_id', 'public_token', 'last_late_fee_at',
    ];

    /**
     * Block edits once an invoice is settled.
     *
     * Paid, cancelled, superseded, and refunded invoices are
     * records of something that happened, not documents still
     * being written, and a paid invoice whose total moves
     * afterwards no longer matches the receipt the client holds.
     * The edit screen already dims a terminal invoice; this is the
     * guard behind it, so the same rule binds autosave and the
     * assistant rather than only the fields the page happens to
     * render.
     */
    public function validateField(string $key, mixed $value): true|ValidationError
    {
        if ($this->isTerminal() && !in_array($key, self::SYSTEM_WRITABLE, true)) {
            return ValidationError::validation(
                field:   $key,
                message: 'This invoice is ' . strtolower($this->statusLabel()) . ' and cannot be edited.',
            );
        }

        return parent::validateField($key, $value);
    }

    protected function validateCurrency(mixed $value): true|ValidationError
    {
        if ($value === null || trim((string) $value) === '') {
            return true;
        }

        $code = strtoupper(trim((string) $value));

        if (!array_key_exists($code, Currencies::all())) {
            return ValidationError::validation(
                field:   'currency',
                message: 'Please select a valid currency code.',
            );
        }

        return true;
    }

    // -- Sanitizers (specific overrides only)

    protected function sanitizeCustomIntervalDays(mixed $value): ?int
    {
        $v = (int) ($value ?? 0);
        return ($v >= 1 && $v <= 365) ? $v : null;
    }

    protected function sanitizeRecurringFrequency(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        return ($v === '' || !array_key_exists($v, self::frequencies()))
            ? null : $v;
    }

    protected function sanitizeDueDatePreset(mixed $value): ?string
    {
        $v = trim(sanitize_text_field((string) ($value ?? '')));
        $valid = ['', 'receipt', '7', '14', '30', '60', 'custom'];
        return in_array($v, $valid, true)
            ? ($v === '' ? null : $v)
            : null;
    }

    // -- Filter metadata

    public static function getAvailableFilters(): array
    {
        return [
            'status',
            'is_recurring',
            'created_at_range',
            'updated_at_range',
        ];
    }

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'status'           => static::displayStatuses(),
            'is_recurring'     => ['1' => 'Recurring', '0' => 'One-time'],
            'created_at_range' => static::getDateRangeOptions(),
            'updated_at_range' => static::getDateRangeOptions(),
            default            => [],
        };
    }

    // -- Model wrappers (cached repo access)

    /**
     * @return Invoice[]
     */
    public static function findByProposal(int $proposalId): array
    {
        return static::repo()?->findByProposal($proposalId) ?? [];
    }

    /**
     * @return Invoice[]
     */
    public static function findDepositsForParent(int $parentInvoiceId): array
    {
        return static::repo()?->findDepositsForParent($parentInvoiceId) ?? [];
    }

    public static function findByService(int $serviceId): ?Invoice
    {
        return static::repo()?->findByService($serviceId);
    }

    /**
     * Every invoice owned by a service, most recent first, capped at
     * $limit. For the service Related Invoices panel.
     *
     * @return Invoice[]
     */
    public static function findRecentByService(int $serviceId, int $limit): array
    {
        return static::repo()?->findRecentByService($serviceId, $limit) ?? [];
    }

    /**
     * Count of every invoice owned by a service.
     */
    public static function countByService(int $serviceId): int
    {
        return static::repo()?->countByService($serviceId) ?? 0;
    }

    /**
     * Standalone one-off invoices owned by a service (linked via
     * service_id, not recurring and not generated children).
     *
     * @return Invoice[]
     */
    public static function findOneOffsByService(int $serviceId): array
    {
        return static::repo()?->findOneOffsByService($serviceId) ?? [];
    }

    /**
     * The most recent non-terminal generated child of a source, the
     * append target for a one-off charge.
     */
    public static function findLatestNonTerminalChild(int $sourceId): ?Invoice
    {
        return static::repo()?->findLatestNonTerminalChild($sourceId);
    }

    public static function findLastGeneratedFromSource(int $sourceId): ?Invoice
    {
        return static::repo()?->findLastGeneratedFromSource($sourceId);
    }

    /**
     * @return Invoice[]
     */
    public static function findGeneratedFromSource(int $sourceId): array
    {
        return static::repo()?->findGeneratedFromSource($sourceId) ?? [];
    }

    /**
     * @return CreditNote[]
     */
    public static function findAvailableCredits(int $clientId): array
    {
        return CreditNote::repo()?->findAvailable($clientId) ?? [];
    }

    /**
     * @return CreditNote[]
     */
    public static function findAppliedCredits(int $invoiceId): array
    {
        return CreditNote::repo()?->findByAppliedInvoice($invoiceId) ?? [];
    }

    // -- HasScheduledMessages

    /**
     * Overdue reminders. Reads OVERDUE_REMINDER_SCHEDULE (days past
     * due, default '1,7,14'). The client gets the tiered escalation,
     * one tier per reconcile; the admin gets a single heads-up at the
     * first tier. Both gate on the invoice still being unpaid at send
     * time, so a payment before a tier fires cancels it.
     */
    public function desiredSchedules(): array
    {
        if ($this->draft) {
            return [];
        }

        if (!Settings::bool(SettingKeys::OVERDUE_REMINDER_ENABLED, false)) {
            return [];
        }

        if (!in_array($this->status, [
            self::STATUS_SENT,
            self::STATUS_VIEWED,
            self::STATUS_PARTIAL,
        ], true)) {
            return [];
        }

        if (empty($this->due_date)) {
            return [];
        }

        $tiers = array_values(array_filter(array_map(
            'intval',
            explode(',', (string) Settings::string(
                SettingKeys::OVERDUE_REMINDER_SCHEDULE, '1,7,14'
            ))
        ), static fn(int $n) => $n > 0));

        if (!$tiers) {
            return [];
        }

        $client = $this->client_id
            ? AbstractClient::resolveById((int) $this->client_id)
            : null;
        $recipient = InvoiceService::resolveRecipient($this, $client);
        if (!$recipient) {
            return [];
        }

        $repo        = MessageQueue::repo();
        $baseContext = [
            'invoice_id' => (int) $this->id,
            'client_id'  => (int) $this->client_id,
        ];
        $gate      = [InvoiceService::class, 'stillUnpaid'];
        $schedules = [];

        // Client escalation: schedule tier N+1 only.
        $pastdueSent = $repo
            ? $repo->countSentBySubject(static::class, (int) $this->id, 'invoice-pastdue')
            : 0;

        if ($pastdueSent < count($tiers)) {
            $schedules[] = [
                'slug'          => 'invoice-pastdue',
                'scheduled_for' => $this->overdueTierTime((int) $tiers[$pastdueSent]),
                'context'       => array_merge($baseContext, ['tier' => $pastdueSent + 1]),
                'recipient'     => $recipient,
                'gate'          => $gate,
            ];
        }

        // Admin heads-up: a single notice at the first tier, so the
        // owner learns an invoice went overdue without a copy of every
        // client reminder.
        $adminSent = $repo
            ? $repo->countSentBySubject(static::class, (int) $this->id, 'invoice-overdue')
            : 0;
        $admin = NotificationService::adminRecipient();

        if ($adminSent === 0 && $admin) {
            $schedules[] = [
                'slug'          => 'invoice-overdue',
                'scheduled_for' => $this->overdueTierTime((int) $tiers[0]),
                'context'       => $baseContext,
                'recipient'     => $admin,
                'gate'          => $gate,
            ];
        }

        return $schedules;
    }

    /**
     * Scheduled send time for an overdue tier: the invoice due date
     * plus the given number of days, at 9am.
     */
    private function overdueTierTime(int $daysPastDue): string
    {
        return gmdate(
            'Y-m-d 09:00:00',
            strtotime("+{$daysPastDue} days", strtotime((string) $this->due_date))
        );
    }
  
    public function defaultRecipient(): ?object
    {
        $client = $this->client_id
            ? AbstractClient::resolveById((int) $this->client_id)
            : null;
        return InvoiceService::resolveRecipient($this, $client);
    }
    
    /** @return \TSSG\Works\Crm\Model\InvoiceLineItem[] */
    public function lineItems(): array
    {
        return $this->id
            ? InvoiceLineItem::findByInvoice($this->id)
            : [];
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return InvoiceRepository::class;
    }
}
