<?php
// src/Model/TaxPeriod.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\PostsToLedger;
use TSSG\Works\Af\Model\Traits\ReadsJson;
use TSSG\Works\Af\Model\Traits\ReadsMoney;
use TSSG\Works\Af\Repository\TaxAgencyRepository;
use TSSG\Works\Af\Repository\TaxPeriodRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Settings\TaxSettings;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Af\Tax\FilingService;
use TSSG\Works\Af\Tax\PeriodFigures;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\DescribesCalendarEntry;
use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Model\MessageQueue;
use TSSG\Works\Service\DeclaresCalendarEntries;
use TSSG\Works\Service\HasCalendarEntries;
use TSSG\Works\Service\HasScheduledMessages;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Service\SchedulesMessages;
use TSSG\Works\Service\TssgUserRecipient;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * A filing period for one agency (modules/taxes.md 3 and 5). Its
 * bounds follow the agency's cadence on the calendar and due_on its
 * due day in the month after. An open period's figures are read live
 * from the journal (PeriodFigures); at filing they freeze on the row
 * (collected, adjustments, carried and the breakdown), and the filing
 * and payment columns are FilingService's alone to write. One payment
 * per period, kept on the row and posted as a document: the period is
 * the tax_payment source, its fingerprint the payment's facts and the
 * agency's account, so Undo payment voids as a trashed expense does.
 * confirmation and notes stay open on a filed period, since neither
 * is a figure. Never a draft and never trashed.
 *
 * A period declares two things more (modules/taxes.md 8), the bill's
 * arrangement: one all-day row on the calendar's tax_due kind, on its
 * due date and labelled by the period itself (HasCalendarEntries,
 * DescribesCalendarEntry), Due until it is filed, Filed while its
 * payment waits, and marked done once paid (CALENDAR_PAID), so the
 * dashboard's Next passes over it; and, while it is not paid, the
 * af-tax-due reminder to the Works Admin, queued af_tax_reminder_days
 * before the due date (HasScheduledMessages). Both are declarations
 * the reconcilers converge to on every save, which is every move
 * FilingService makes, and Tasks\RefreshTaxes converges them daily.
 */
class TaxPeriod extends AbstractModel implements PostsToLedger, RowScoped, HasScheduledMessages, HasCalendarEntries, DescribesCalendarEntry
{
    use ReadsJson;
    use ReadsMoney;
    use SchedulesMessages;
    use DeclaresCalendarEntries;

    public const STATUS_OPEN  = 'open';
    public const STATUS_FILED = 'filed';
    public const STATUS_PAID  = 'paid';

    /** The five states a screen shows (NAVIGATION.md 5), from the status, the dates and what was due. */
    public const STATE_IN_PROGRESS = 'in_progress';
    public const STATE_TO_FILE     = 'to_file';
    public const STATE_FILED       = 'filed';
    public const STATE_PAID        = 'paid';
    public const STATE_NOTHING_DUE = 'nothing_due';

    public const STATE_LABELS = [
        self::STATE_IN_PROGRESS => 'In progress',
        self::STATE_TO_FILE     => 'To file',
        self::STATE_FILED       => 'Filed',
        self::STATE_PAID        => 'Paid',
        self::STATE_NOTHING_DUE => 'Nothing due',
    ];

    /** The frozen figures, written at filing and cleared by a reopen (TaxPeriodRepository::update()). */
    public const FIGURE_COLUMNS = ['collected', 'adjustments', 'carried', 'breakdown'];

    /** The payment's columns, cleared together by Undo payment. */
    public const PAYMENT_COLUMNS = [
        'paid', 'paid_on', 'paid_at', 'paid_from_account_id', 'method', 'reference',
        'difference', 'difference_account_id', 'payment_entry_id',
    ];

    /** The reminder's notifier and the calendar kind (modules/taxes.md 8). */
    public const REMINDER_SLUG = 'af-tax-due';
    public const CALENDAR_KIND = 'tax_due';

    /**
     * The calendar row's status: Due until the period is filed, Filed
     * while its payment waits, and once paid one of core's
     * CalendarEntry::INACTIVE_STATUSES, so the dashboard's Next passes
     * over a period nothing is owed on and the calendar draws the row
     * as done under Skipped and completed, as a paid bill's is.
     */
    public const CALENDAR_DUE   = 'due';
    public const CALENDAR_FILED = 'filed';
    public const CALENDAR_PAID  = 'completed';

    /** The tax_due kind's status labels (AfApp::calendarKinds()). */
    public const CALENDAR_STATUS_LABELS = [
        self::CALENDAR_DUE   => 'Due',
        self::CALENDAR_FILED => 'Filed',
        self::CALENDAR_PAID  => 'Paid',
    ];

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'agency_id'             => 'fk',
            'period_start'          => 'date',
            'period_end'            => 'date',
            'due_on'                => 'date',
            'breakdown'             => 'json',
            'difference_account_id' => 'fk',
            'status'                => 'plaintext',
            'filed_on'              => 'date',
            'filed_by'              => 'fk',
            'paid_on'               => 'date',
            'paid_from_account_id'  => 'fk',
            'method'                => 'plaintext',
            'reference'             => 'text',
            'payment_entry_id'      => 'fk',
            'confirmation'          => 'text',
            'notes'                 => 'plaintext',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'confirmation' => ['max_length' => 100],
        ];
    }

    protected function editableFields(): array
    {
        return ['confirmation', 'notes'];
    }

    // -- Reading

    public function agency(): ?TaxAgency
    {
        return $this->agency_id ? TaxAgency::find((int) $this->agency_id) : null;
    }

    public function agencyName(): string
    {
        return (string) ($this->agency()?->displayTitle() ?? '');
    }

    public function currency(): string
    {
        return AfSettings::currency();
    }

    public function isOpen(): bool
    {
        return (string) ($this->status ?? self::STATUS_OPEN) === self::STATUS_OPEN;
    }

    public function isFiled(): bool
    {
        return !$this->isOpen();
    }

    public function isPaid(): bool
    {
        return (string) ($this->status ?? '') === self::STATUS_PAID;
    }

    /** True once the period's last day is behind the given day, which is when it may be filed. */
    public function hasEnded(?string $today = null): bool
    {
        return (string) $this->period_end < ($today ?? current_time('Y-m-d'));
    }

    /** Past its due date and not paid: what the Due pill counts and the row reads as Overdue. */
    public function isOverdue(?string $today = null): bool
    {
        return !$this->isPaid() && (string) $this->due_on < ($today ?? current_time('Y-m-d'));
    }

    public function daysOverdue(?string $today = null): int
    {
        if (!$this->isOverdue($today)) {
            return 0;
        }

        $due = new \DateTimeImmutable((string) $this->due_on);
        $now = new \DateTimeImmutable($today ?? current_time('Y-m-d'));

        return (int) $due->diff($now)->days;
    }

    /**
     * In progress until the period ends, To file once it has, Filed
     * while its payment waits, and Paid, or Nothing due for a period
     * filed with nothing to pay.
     */
    public function state(?string $today = null): string
    {
        if ($this->isPaid()) {
            return $this->paid()->isZero() ? self::STATE_NOTHING_DUE : self::STATE_PAID;
        }
        if (!$this->isOpen()) {
            return self::STATE_FILED;
        }

        return $this->hasEnded($today) ? self::STATE_TO_FILE : self::STATE_IN_PROGRESS;
    }

    public function stateLabel(?string $today = null): string
    {
        return self::STATE_LABELS[$this->state($today)];
    }

    /**
     * The row's word on its due date: "Due Nov 20" while it waits,
     * "Overdue, 9 days" once the date has passed without a payment,
     * and the date alone for a period that is paid. The year joins a
     * date outside this year.
     */
    public function dueLabel(?string $today = null): string
    {
        $today = $today ?? current_time('Y-m-d');
        $due   = (string) $this->due_on;
        $date  = FormatUtils::date($due, substr($due, 0, 4) === substr($today, 0, 4) ? 'M j' : 'M j, Y');

        if ($this->isPaid()) {
            return $date;
        }
        if ($this->isOverdue($today)) {
            $days = $this->daysOverdue($today);

            return 'Overdue, ' . $days . ($days === 1 ? ' day' : ' days');
        }

        return 'Due ' . $date;
    }

    /**
     * "October 2026", "Q4 2026" or "2026" for a whole calendar month,
     * quarter or year, and its dates for anything else: the first
     * period after a cadence change may be shorter than its cadence.
     */
    public function label(): string
    {
        $start = (string) $this->period_start;
        $end   = (string) $this->period_end;
        if ($start === '' || $end === '') {
            return '';
        }

        $from = new \DateTimeImmutable($start);
        $to   = new \DateTimeImmutable($end);
        $year = $from->format('Y');

        if ($from->format('d') === '01' && $to->format('Y-m-d') === $to->format('Y-m-t')) {
            $months = ((int) $to->format('Y') - (int) $year) * 12 + (int) $to->format('n') - (int) $from->format('n') + 1;
            $first  = (int) $from->format('n');

            if ($months === 1) {
                return $from->format('F Y');
            }
            if ($months === 3 && $first % 3 === 1) {
                return 'Q' . intdiv($first + 2, 3) . ' ' . $year;
            }
            if ($months === 12 && $first === 1) {
                return $year;
            }
        }

        return FormatUtils::date($start, 'M j') . ' to ' . FormatUtils::date($end);
    }

    /** "South Carolina Department of Revenue, October 2026". */
    public function displayTitle(): string
    {
        return implode(', ', array_filter([$this->agencyName(), $this->label()], static fn(string $part): bool => $part !== ''));
    }

    public function adminEditUrl(): string
    {
        return $this->id ? admin_url('admin.php?page=tssg-tax-period-edit&id=' . (int) $this->id) : '';
    }

    // -- The frozen figures and the payment

    public function collected(): Money
    {
        return self::moneyOf($this->collected, $this->currency());
    }

    public function adjustments(): Money
    {
        return self::moneyOf($this->adjustments, $this->currency());
    }

    public function carried(): Money
    {
        return self::moneyOf($this->carried, $this->currency());
    }

    /** What the filing claimed: the frozen net due, or zero when it was negative (modules/taxes.md 5). */
    public function claimed(): Money
    {
        $net = $this->collected()->minus($this->adjustments())->plus($this->carried());

        return $net->isNegative() ? Money::ofMinor(0, $this->currency()) : $net;
    }

    /** @return array<string, mixed> total sales and each part's frozen figures, [] while open */
    public function breakdown(): array
    {
        return $this->jsonOf('breakdown');
    }

    public function paid(): Money
    {
        return self::moneyOf($this->paid, $this->currency());
    }

    /** Paid less the net due: positive for a penalty or interest, negative for a discount. */
    public function difference(): Money
    {
        return self::moneyOf($this->difference, $this->currency());
    }

    public function methodLabel(): string
    {
        return BillPayment::METHOD_LABELS[(string) ($this->method ?? '')] ?? '';
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    public function deleteRefusal(): ?string
    {
        return 'A filing period is reopened, never trashed.';
    }

    // -- PostsToLedger: the payment

    public function postingSourceType(): string
    {
        return Posting::SOURCE_TAX_PAYMENT;
    }

    public function postingFingerprint(): array
    {
        return [
            'paid'                  => $this->paid()->toDecimal(),
            'paid_on'               => $this->postingDate(),
            'paid_from_account_id'  => (int) ($this->paid_from_account_id ?? 0),
            'difference'            => $this->difference()->toDecimal(),
            'difference_account_id' => (int) ($this->difference_account_id ?? 0),
            'agency_account_id'     => (int) ($this->agency()?->liability_account_id ?? 0),
            'currency'              => $this->currency(),
        ];
    }

    /** "Sales tax, South Carolina Department of Revenue, October 2026": the entry's memo. */
    public function postingLabel(): string
    {
        return 'Sales tax, ' . $this->displayTitle();
    }

    public function postingDate(): string
    {
        return (string) ($this->paid_on ?? '');
    }

    /** A period has no number of its own, so the postings row names it by its agency and period. */
    public function postingReference(): ?string
    {
        $title = $this->displayTitle();

        return $title === '' ? null : mb_substr($title, 0, 64);
    }

    /** A paid period with an amount above zero; a period filed with nothing due posts nothing. */
    public function isPostable(): bool
    {
        return $this->isPaid() && !$this->paid()->isZero() && !$this->paid()->isNegative();
    }

    // -- HasScheduledMessages (modules/taxes.md 8)

    /**
     * One reminder to the Works Admin, af_tax_reminder_days before the
     * due date at nine, while the period is not paid and the reminder
     * has not gone out: an open period is a return still to file and
     * a filed one a payment still to make. None for a paid period, a
     * due date already passed when the period is saved, or a setting
     * of 0. The worker's gate (FilingService::stillUnpaid()) catches a
     * payment that lands between the declaration and the send.
     */
    public function desiredSchedules(): array
    {
        if (!$this->id || $this->isPaid() || empty($this->due_on)) {
            return [];
        }

        // Setup sends nothing: a period made at the wizard's Sales tax
        // step queues no reminder until Books is live, and the daily
        // refresh queues it then.
        if (!BooksSetup::isLive()) {
            return [];
        }

        $days = TaxSettings::reminderDays();
        if ($days <= 0 || (string) $this->due_on < current_time('Y-m-d')) {
            return [];
        }

        $repo = MessageQueue::repo();
        if ($repo && $repo->countSentBySubject(static::class, (int) $this->id, self::REMINDER_SLUG) > 0) {
            return [];
        }

        $recipient = $this->defaultRecipient();
        if ($recipient === null) {
            return [];
        }

        return [[
            'slug'          => self::REMINDER_SLUG,
            'scheduled_for' => gmdate('Y-m-d 09:00:00', strtotime('-' . $days . ' days', strtotime((string) $this->due_on))),
            'context'       => ['tax_period_id' => (int) $this->id],
            'recipient'     => $recipient,
            'gate'          => [FilingService::class, 'stillUnpaid'],
        ]];
    }

    /** The Works Admin: a period is nobody's entry, and the return is the business's to file. */
    public function defaultRecipient(): ?object
    {
        return TssgUserRecipient::resolveById(NotificationService::adminRecipientId());
    }

    // -- HasCalendarEntries (modules/taxes.md 8)

    /**
     * One all-day row on the due date, for every period: an open one
     * is a return still to file, a filed one a payment still to make,
     * and a paid one keeps its row, marked done. The row is nobody's
     * until the period is filed and then whoever filed it, so it
     * shows to everyone who sees every schedule, which is everyone
     * the kind's capability lets see it at all.
     */
    public function calendarEntries(): array
    {
        if (!$this->id || empty($this->due_on)) {
            return [];
        }

        $window = $this->calendarWindow((string) $this->due_on, null, null);
        if ($window === null) {
            return [];
        }

        $person = (int) ($this->filed_by ?? 0) ?: null;

        return [[
            'entry_key'    => CalendarEntry::entryKey(1),
            'kind'         => self::CALENDAR_KIND,
            'status'       => $this->calendarStatus(),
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

    private function calendarStatus(): string
    {
        if ($this->isPaid()) {
            return self::CALENDAR_PAID;
        }

        return $this->isOpen() ? self::CALENDAR_DUE : self::CALENDAR_FILED;
    }

    /**
     * The row's words: "Sales tax due: South Carolina Department of
     * Revenue, October 2026, $21.69" while anything waits, the net due
     * read from the journal for an open period and from the filing
     * for a filed one; "Sales tax paid: ..." once paid and "Sales tax
     * filed: ..., nothing due" for a period filed with nothing to pay,
     * so a settled period never reads as an obligation on the calendar
     * or as the dashboard's next item. The period's page for a viewer
     * at its tier, and the facts the detail sheet lists
     * (calendar.partials.detail-tax_due).
     */
    public function calendarDisplay(int $viewer, string $today): array
    {
        $agency  = $this->agency();
        $canOpen = $viewer > 0 && user_can($viewer, Access::capabilityForModel(self::class));
        $state   = $this->state($today);
        $due     = FormatUtils::currency(PeriodFigures::shown($this)->due()->toDecimal(), $this->currency());
        $title   = $this->displayTitle();

        return [
            'title'  => match ($state) {
                self::STATE_PAID        => 'Sales tax paid: ' . $title,
                self::STATE_NOTHING_DUE => 'Sales tax filed: ' . $title . ', nothing due',
                default                 => 'Sales tax due: ' . $title . ', ' . $due,
            },
            'url'    => $canOpen ? $this->adminEditUrl() : '',
            'detail' => [
                'agency'       => $this->agencyName(),
                'agencyUrl'    => $canOpen && $agency instanceof TaxAgency ? $agency->adminEditUrl() : '',
                'period'       => $this->label(),
                'netDue'       => $due,
                'stateLabel'   => $this->stateLabel($today),
                'dueDate'      => FormatUtils::date((string) $this->due_on),
                'overdue'      => $this->isOverdue($today),
                'settled'      => $this->isPaid(),
                'paid'         => $state === self::STATE_PAID ? FormatUtils::currency($this->paid()->toDecimal(), $this->currency()) : '',
                'paidOn'       => $state === self::STATE_PAID && !empty($this->paid_on) ? FormatUtils::date((string) $this->paid_on) : '',
                'filedOn'      => !empty($this->filed_on) ? FormatUtils::date((string) $this->filed_on) : '',
                'confirmation' => trim((string) ($this->confirmation ?? '')),
                'portalUrl'    => $canOpen && $agency instanceof TaxAgency ? trim((string) ($agency->portal_url ?? '')) : '',
            ],
        ];
    }

    // -- Row rules

    /**
     * No period is managed as a record is trashed and restored: it is
     * filed, paid and reopened through FilingService, so the header's
     * trash and the list's deletes answer false for everyone (the
     * chart account's rule). Viewing, editing and logging stay the
     * tier's.
     */
    public function canActOn(string $ability, int $userId): bool
    {
        return $ability !== 'manage';
    }

    // -- Filter metadata

    public static function getAvailableFilters(): array
    {
        return ['state', 'agency_id', 'year'];
    }

    /**
     * The Sales tax tab's filters (modules/taxes.md 4): the state,
     * whose unset choice is To do; the agencies with a period, live
     * ones first; and the years a period ends in.
     */
    public static function getFilterOptions(string $filterName): array
    {
        if ($filterName === 'state') {
            return [
                TaxPeriodRepository::STATE_DUE  => 'Due',
                TaxPeriodRepository::STATE_PAID => 'Paid',
                TaxPeriodRepository::STATE_ALL  => 'All',
            ];
        }

        if ($filterName === 'agency_id') {
            $agencies = new TaxAgencyRepository();
            $options  = [];
            foreach (array_merge($agencies->findLive(), $agencies->findArchived()) as $agency) {
                $options[(string) (int) $agency->id] = $agency->displayTitle();
            }

            return $options;
        }

        if ($filterName === 'year') {
            $years = (new TaxPeriodRepository())->years();

            return array_combine(array_map('strval', $years), array_map('strval', $years));
        }

        return [];
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return TaxPeriodRepository::class;
    }
}
