<?php
// src/Model/Service.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\UpgradeRunner;
use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Crm\Repository\ServiceRepository;
use TSSG\Works\Service\RecipientResolver;
use TSSG\Works\Service\TssgUserRecipient;
use TSSG\Works\Service\HasScheduledMessages;
use TSSG\Works\Service\SchedulesMessages;
use TSSG\Works\Crm\Service\ServiceBillingService;
use TSSG\Works\Crm\Service\ServiceReminderGates;
use TSSG\Works\Crm\Service\ServiceVisitService;
use TSSG\Works\Crm\Upgrade\OwedServiceSchedules;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\ValidationError;

/**
 * Service -- a recurring engagement where each iteration repeats
 * roughly the same work on a frequency schedule.
 *
* Each future occurrence is a ServiceVisit row. Visits are
 * generated automatically: on save when the schedule changes,
 * and topped up by the daily cron. Per-visit reminders are driven
 * from the visit rows; the two reminders anchored to the contract
 * itself -- the client renewal notice and the owner end-of-term
 * heads-up -- are declared here.
 *
 * An "as needed" service has no recurring date. It still gives a
 * client, jobsite, contract, billing linkage, and manual visits
 * with logs and reminders; visits are added by hand rather than
 * generated.
 */
class Service extends AbstractJob implements HasScheduledMessages, RowScoped
{
    use SchedulesMessages;

    public const TYPE = 'service';

    /** Fields whose change triggers a schedule reconcile. */
    private const SCHEDULE_FIELDS = [
        'frequency',
        'custom_interval_days',
        'start_date',
        'contract_end',
    ];

    /** Fields the queued visit reminders read: recipients and timing. */
    private const REMINDER_FIELDS = [
        'assigned_to',
        'client_id',
        'contact_id',
        'remind_incomplete_log',
        'reminder_days_before',
    ];

    /**
     * Fields a visit's calendar rows inherit from the service: the
     * time, duration, lead and client. A change to any of them
     * re-declares the visits' rows.
     */
    private const CALENDAR_FIELDS = [
        'service_time',
        'duration_hours',
        'assigned_to',
        'client_id',
    ];

    /**
     * Fields only a manager or the service's lead may change
     * (Access::canActOn($service, 'manage')): the lead, time and
     * duration each move the upcoming visits, the plan link
     * decides which service a plan's acceptance reschedules, and
     * the client and contact are who every visit's reminders go
     * to, other servicers' visits included.
     * ModelSaveHandler, the assistant's update_record and its undo
     * (UpdateRecordTool, AIUndoHandler) and the Add New round trip
     * (ServiceEditController::acceptsInboundLink()) all read it.
     * The jobsite is an address, not a field here; the same check
     * guards it in Access::canActOnAddress().
     */
    public const MANAGE_FIELDS = [
        'assigned_to',
        'client_id',
        'contact_id',
        'service_time',
        'duration_hours',
        'proposal_id',
    ];

    /** Stored renewal term meaning the contract does not renew. */
    public const RENEWAL_TERM_NONE = 'none';

    /** Renewal term used when neither the service nor settings names one. */
    public const RENEWAL_TERM_DEFAULT = self::RENEWAL_TERM_NONE;

    /** Renewal is performed by the cron on the end date. */
    public const RENEWAL_MODE_AUTO = 'auto';

    /** The client renews themselves from the renewal notice. */
    public const RENEWAL_MODE_CLIENT = 'client';

    /** The client is asked to get in touch and the operator renews. */
    public const RENEWAL_MODE_CONTACT = 'contact';

    /** Days a renewal link stays usable past the contract end date. */
    private const RENEWAL_GRACE_DAYS = 30;

    /**
     * The fewest days each renewal term can run (three months from
     * Nov 30 is 89 days, a year from Mar 1 is 365). The renewal
     * reminder has to come sooner than this: a lead as long as the
     * term would send the next notice the moment the contract renews
     * and keep its renewal window open for good.
     */
    private const RENEWAL_TERM_MIN_DAYS = [
        '3_months' => 89,
        '6_months' => 181,
        '1_year'   => 365,
        '2_years'  => 730,
    ];

    /** Steps one grid walk may take, as ServiceVisitService's walks. */
    private const GRID_STEP_GUARD = 6000;

    // -- Field declarations

    protected function editableFields(): array
    {
        return array_merge(parent::editableFields(), [
            'renewal_term', 'contract_end_remind_days', 'service_time',
            'duration_hours', 'reminder_days_before',
            'remind_incomplete_log', 'include_visit_address',
            'include_servicer_photo', 'client_reminder_message'
        ]);
    }

    protected function fieldTypes(): array
    {
        return array_merge(parent::fieldTypes(), [
            'contract_end'             => 'date',
            'next_service_date'        => 'date',
            'custom_interval_days'     => 'positive_int',
            'reminder_days_before'     => 'positive_int',
            'remind_incomplete_log'    => 'bool',
            'include_servicer_photo'   => 'bool',
            'client_reminder_message'  => 'plaintext',
            'contract_end_remind_days' => 'positive_int',
            'include_visit_address'    => 'bool',
            'renewal_term'             => 'plaintext',
        ]);
    }

    protected function fieldConstraints(): array
    {
        return array_merge(parent::fieldConstraints(), [
            'frequency' => [
                'in' => fn() => array_keys(self::frequencies()),
                'in_message' => 'Please select a valid frequency.',
            ],
            'contract_end' => [
                'date' => true,
                'date_message' => 'Please enter a valid contract end date.',
            ],
            'custom_interval_days' => [
                'min_value' => 1,
                'max_value' => 365,
                'range_message' => 'Custom interval must be between 1 and 365 days.',
            ],
            // Every visit inherits this, so it holds the visit's range.
            'duration_hours' => [
                'min_value' => ServiceVisit::MIN_DURATION_HOURS,
                'max_value' => ServiceVisit::MAX_DURATION_HOURS,
                'range_message' => 'Duration must be between 15 minutes and 24 hours.',
            ],
            'client_reminder_message' => ['max_length' => 2000],
            'renewal_term' => [
                'in' => fn() => array_keys(self::renewalTermOptions()),
                'in_message' => 'Please select a valid renewal term.',
            ],
        ]);
    }

    // -- Status

    /**
     * Who may act on this service (Access::canActOn()): anyone past
     * its tier views and logs it; managers and its lead manage it.
     */
    public function canActOn(string $ability, int $userId): bool
    {
        return $ability !== 'manage'
            || Access::canViewAllSchedules($userId)
            || Access::leads($userId, (int) ($this->assigned_to ?? 0));
    }

    /**
     * A service's status is its billing (AbstractJob), so it says so:
     * "Not billing" rather than "Inactive" on a service whose visits
     * run but whose invoices are sent by hand, or not at all.
     */
    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE   => 'Billing',
            self::STATUS_INACTIVE => 'Not billing',
            default               => parent::statusLabel(),
        };
    }

    // -- Frequency helpers

    public static function frequencies(): array
    {
        return [
            'daily'     => 'Daily',
            'weekly'    => 'Weekly',
            'biweekly'  => 'Biweekly',
            'monthly'   => 'Monthly',
            'quarterly' => 'Quarterly',
            'annually'  => 'Annually',
            'custom'    => 'Custom',
            'as_needed' => 'As needed',
        ];
    }

    public function frequencyLabel(): string
    {
        if ($this->frequency === 'custom' && $this->custom_interval_days) {
            return 'Every ' . $this->custom_interval_days . ' days';
        }

        return self::frequencies()[$this->frequency] ?? '';
    }

    /** True when the service repeats on a fixed cadence. */
    public function isRecurring(): bool
    {
        return $this->intervalDays() !== null;
    }

    /**
     * Days between visits, or null when the frequency carries no
     * fixed cadence (as-needed, or custom with no interval set).
     */
    public function intervalDays(): ?int
    {
        return match ($this->frequency) {
            'daily'     => 1,
            'weekly'    => 7,
            'biweekly'  => 14,
            'monthly'   => 30,
            'quarterly' => 90,
            'annually'  => 365,
            'custom'    => $this->custom_interval_days
                ? (int) $this->custom_interval_days
                : null,
            default     => null,
        };
    }

    public function computeNextDate(string $fromDate): ?string
    {
        $interval = $this->intervalDays();
        if (!$interval) {
            return null;
        }

        $from = new \DateTime($fromDate);

        $next = match ($this->frequency) {
            'monthly'   => (clone $from)->modify('+1 month'),
            'quarterly' => (clone $from)->modify('+3 months'),
            'annually'  => (clone $from)->modify('+1 year'),
            default     => (clone $from)->modify("+{$interval} days"),
        };

        return $next->format('Y-m-d');
    }

    /**
     * The grid date one step before the given date. Mirrors
     * computeNextDate so reconcile can step the cadence backward
     * to back-fill dates when the start date moves earlier.
     */
    public function computePrevDate(string $fromDate): ?string
    {
        $interval = $this->intervalDays();
        if (!$interval) {
            return null;
        }

        $from = new \DateTime($fromDate);

        $prev = match ($this->frequency) {
            'monthly'   => (clone $from)->modify('-1 month'),
            'quarterly' => (clone $from)->modify('-3 months'),
            'annually'  => (clone $from)->modify('-1 year'),
            default     => (clone $from)->modify("-{$interval} days"),
        };

        return $prev->format('Y-m-d');
    }

    /**
     * The dates among $dates that sit on this service's grid when
     * it is phased at $anchor. A date on or after the anchor is on
     * it when the walk forward from the anchor lands on it; a date
     * before, when the walk forward from that date lands on the
     * anchor. The walk only ever goes forward, the way the
     * generator lays the grid: computePrevDate() is no inverse at a
     * month's end (March 31 less a month is March 3).
     *
     * @param string[] $dates Y-m-d, ascending
     * @return array<string, true>
     */
    public function gridDatesAmong(string $anchor, array $dates): array
    {
        if ($anchor === '' || empty($dates) || !$this->isRecurring()) {
            return [];
        }

        $last   = (string) end($dates);
        $grid   = [];
        $cursor = $anchor;

        for ($steps = 0; $cursor <= $last && $steps < self::GRID_STEP_GUARD; $steps++) {
            $grid[$cursor] = true;

            $next = $this->computeNextDate($cursor);
            if ($next === null || $next <= $cursor) {
                break;
            }
            $cursor = $next;
        }

        // The walks from the earlier dates share their steps, so a
        // daily service's year before the anchor costs a year of
        // steps, not a year per date.
        $reaches = [];

        foreach ($dates as $date) {
            if ($date >= $anchor) {
                break;
            }

            $path   = [];
            $hit    = false;
            $cursor = $date;

            for ($steps = 0; $steps < self::GRID_STEP_GUARD; $steps++) {
                if (isset($reaches[$cursor])) {
                    $hit = $reaches[$cursor];
                    break;
                }
                if ($cursor >= $anchor) {
                    $hit = $cursor === $anchor;
                    break;
                }

                $path[] = $cursor;
                $next   = $this->computeNextDate($cursor);
                if ($next === null || $next <= $cursor) {
                    break;
                }
                $cursor = $next;
            }

            foreach ($path as $step) {
                $reaches[$step] = $hit;
            }

            if ($hit) {
                $grid[$date] = true;
            }
        }

        return array_intersect_key($grid, array_flip($dates));
    }

    /**
     * Far edge of visit generation: the sooner of the contract
     * end or twelve months out. Null when the service does not
     * recur, has no start date, is a draft, is complete or is in
     * the trash, in which case nothing is generated. A completed
     * service generates nothing, so neither a schedule edit nor the
     * daily run can regenerate it; reopening it reconciles. A
     * trashed one keeps its schedule until a restore brings it back.
     *
     * A draft holds no visits either, so no reconcile or generate
     * pass creates one before the draft has a client. The daily run
     * already skips drafts (ServiceRepository::findGenerating(),
     * draft = 0); the save that takes the service out of draft
     * reconciles.
     */
    public function generationHorizon(): ?string
    {
        if ($this->intervalDays() === null || !$this->start_date) {
            return null;
        }

        if ($this->isDraft() || $this->isDeleted() || $this->status === self::STATUS_COMPLETE) {
            return null;
        }

        $rolling = gmdate('Y-m-d', strtotime('+12 months', strtotime(current_time('Y-m-d'))));

        if ($this->contract_end && $this->contract_end < $rolling) {
            return (string) $this->contract_end;
        }

        return $rolling;
    }

    // -- Renewal

    /**
     * Contract renewal terms, keyed by stored value. A fixed list
     * rather than a free number so the generated renewal copy
     * always reads as a term a client would recognise. This is the
     * durations only; renewalTermOptions() adds the no-renewal
     * choice for the pickers.
     */
    public static function renewalTerms(): array
    {
        return [
            '3_months' => '3 months',
            '6_months' => '6 months',
            '1_year'   => '1 year',
            '2_years'  => '2 years',
        ];
    }

    /**
     * Everything a renewal picker offers: the durations plus the
     * option that turns renewal off. One list feeds the service
     * dropdown and the account default, so the two can never drift
     * apart.
     */
    public static function renewalTermOptions(): array
    {
        return [self::RENEWAL_TERM_NONE => 'No renewals']
            + self::renewalTerms();
    }

    /**
     * Who drives a renewal, account-wide. A business picks one
     * posture rather than mixing them per client, so this is a
     * setting rather than a field on the service.
     */
    public static function renewalModes(): array
    {
        return [
            self::RENEWAL_MODE_AUTO    => 'Automatic',
            self::RENEWAL_MODE_CLIENT  => 'Client renews',
            self::RENEWAL_MODE_CONTACT => 'Contact us',
        ];
    }

    public static function renewalMode(): string
    {
        $mode = Settings::string(
            SettingKeys::RENEWAL_MODE,
            self::RENEWAL_MODE_AUTO
        );

        return isset(self::renewalModes()[$mode])
            ? $mode
            : self::RENEWAL_MODE_AUTO;
    }

    /**
     * This service's renewal term: its own value when it names a
     * recognised one, otherwise the account default.
     *
     * NULL means "follow the account default", the same way a blank
     * visit_time follows the service schedule. A stored 'none' is a
     * decision, not an absence: that contract does not renew even if
     * the account default later says otherwise.
     */
    public function renewalTerm(): string
    {
        $options = self::renewalTermOptions();

        $own = (string) ($this->renewal_term ?? '');
        if (isset($options[$own])) {
            return $own;
        }

        $global = Settings::string(
            SettingKeys::RENEWAL_TERM,
            self::RENEWAL_TERM_DEFAULT
        );

        return isset($options[$global]) ? $global : self::RENEWAL_TERM_DEFAULT;
    }

    public function renewalTermLabel(): string
    {
        return self::renewalTerms()[$this->renewalTerm()] ?? '';
    }

    /** Whether this contract renews at all. */
    public function renews(): bool
    {
        return $this->renewalTerm() !== self::RENEWAL_TERM_NONE;
    }

    /**
     * Whether this contract extends on its own when the term
     * arrives. The cron's test, and what decides between the
     * "nothing to do" renewal copy and a call to action.
     */
    public function autoRenews(): bool
    {
        return $this->renews()
            && self::renewalMode() === self::RENEWAL_MODE_AUTO;
    }

    /**
     * The contract end a renewal would produce: the current end
     * plus one term. Null when the contract has no end date or
     * does not renew, since there is then nothing to extend.
     */
    public function renewedEndDate(): ?string
    {
        if (empty($this->contract_end) || !$this->renews()) {
            return null;
        }

        $modifier = match ($this->renewalTerm()) {
            '3_months' => '+3 months',
            '6_months' => '+6 months',
            '2_years'  => '+2 years',
            default    => '+1 year',
        };

        $end = strtotime((string) $this->contract_end);
        if ($end === false) {
            return null;
        }

        return gmdate('Y-m-d', strtotime($modifier, $end));
    }

    /**
     * Lead time in days for the renewal notice. Zero means the
     * operator asked for no reminder, which also pins the renewal
     * window open to the end date onward.
     */
    public function renewalReminderLead(): int
    {
        return max(0, (int) ($this->contract_end_remind_days ?? 0));
    }

    /**
     * Whether the contract sits inside its renewal window: from
     * the renewal reminder lead time through RENEWAL_GRACE_DAYS
     * past the end date.
     *
     * A completed renewal pushes the end date a full term out,
     * which closes the window: the reminder lead has to be shorter
     * than the term (validateContractEndRemindDays(),
     * validateRenewalTerm()). A pair stored before that rule can
     * still keep it open, so the client's renewal form also carries
     * the end date it showed, and ServiceRenewController renews only
     * while that still matches. No renewal state is stored anywhere.
     */
    public function renewalWindowOpen(): bool
    {
        if (empty($this->contract_end) || !$this->renews() || $this->isDeleted()) {
            return false;
        }

        if ($this->status === self::STATUS_COMPLETE) {
            return false;
        }

        $end = strtotime((string) $this->contract_end);
        if ($end === false) {
            return false;
        }

        $lead  = $this->renewalReminderLead();
        $today = strtotime(current_time('Y-m-d'));

        $opens  = strtotime("-{$lead} days", $end);
        $closes = strtotime('+' . self::RENEWAL_GRACE_DAYS . ' days', $end);

        return $today >= $opens && $today <= $closes;
    }

    /**
     * Whether a client may renew this service themselves: the
     * account renews through the client, the contract is in its
     * window, and a token exists to authorise the link.
     */
    public function clientRenewalAvailable(): bool
    {
        return self::renewalMode() === self::RENEWAL_MODE_CLIENT
            && $this->renewalWindowOpen()
            && $this->public_token !== null
            && $this->public_token !== '';
    }

    /**
     * Client-facing renewal URL, or '' when no token exists yet.
     * Slashed as the permalinks settle on, as
     * AbstractPublicController::publicUrl() builds its links, so
     * the link answers without a canonical redirect.
     */
    public function publicRenewUrl(): string
    {
        if (empty($this->public_token)) {
            return '';
        }

        return home_url(user_trailingslashit('tssg/renew/' . $this->public_token));
    }

    public function contractActive(): bool
    {
        if (!$this->contract_end) {
            return true;
        }

        return strtotime($this->contract_end)
            >= strtotime(current_time('Y-m-d'));
    }

    // -- Sanitizers (service-specific, not covered by fieldTypes)

    protected function sanitizeServiceTime(mixed $value): ?string
    {
        $v = trim((string) ($value ?? ''));
        return $v === '' ? null : $v;
    }

    protected function sanitizeDurationHours(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $v = (float) $value;
        return $v > 0 ? round($v, 2) : null;
    }

    // -- Validators (the renewal reminder against its term)

    /**
     * The renewal reminder has to come before the term ends, against
     * this service's term as it stands (renewalTerm(), so a term
     * inherited from the account default counts). No reminder, or a
     * contract that does not renew, passes.
     */
    protected function validateContractEndRemindDays(mixed $value): true|ValidationError
    {
        $lead = (int) ($this->sanitizeField('contract_end_remind_days', $value) ?? 0);

        return $this->renewalLeadError($lead, $this->renewalTerm(), 'contract_end_remind_days') ?? true;
    }

    /**
     * A term from the list, which also has to outlast the renewal
     * reminder already stored: a shorter term would leave the reminder
     * at or past its start. A blank term follows the account default,
     * so that is the one checked.
     */
    protected function validateRenewalTerm(mixed $value): true|ValidationError
    {
        $value = $this->sanitizeField('renewal_term', $value);

        $listed = $this->validateByConstraints('renewal_term', $value, $this->fieldConstraints()['renewal_term']);
        if ($listed !== true) {
            return $listed;
        }

        $probe = clone $this;
        $probe->renewal_term = $value;

        return $this->renewalLeadError($this->renewalReminderLead(), $probe->renewalTerm(), 'renewal_term') ?? true;
    }

    /**
     * The error for making $term the account default, or null. Every
     * service that follows the default has to remind sooner than the
     * shortest that term can run, as validateRenewalTerm() asks of a
     * service's own term.
     */
    public static function defaultTermError(string $term): ?ValidationError
    {
        $limit = self::RENEWAL_TERM_MIN_DAYS[$term] ?? null;
        $repo  = static::repo();
        if ($limit === null || !$repo instanceof ServiceRepository) {
            return null;
        }

        $count = $repo->countFollowingDefaultTerm($limit, array_keys(self::renewalTermOptions()));
        if ($count === 0) {
            return null;
        }

        $who = $count === 1
            ? '1 service follows the default term'
            : $count . ' services follow the default term';

        return ValidationError::validation(
            field: SettingKeys::RENEWAL_TERM,
            message: $who . ' with a renewal reminder of ' . $limit . ' days or more, and '
                . self::termPhrase($term) . ' can be as short as ' . $limit . ' days. Set '
                . ($count === 1 ? 'its reminder' : 'their reminders') . ' to fewer than '
                . $limit . ' days first, or pick a longer term.'
        );
    }

    /**
     * The error for a renewal reminder of $lead days on $term, or null
     * when the reminder comes before the shortest the term can run.
     */
    private function renewalLeadError(int $lead, string $term, string $field): ?ValidationError
    {
        $limit = self::RENEWAL_TERM_MIN_DAYS[$term] ?? null;

        if ($lead <= 0 || $limit === null || $lead < $limit) {
            return null;
        }

        $length = self::termPhrase($term);

        $message = $field === 'renewal_term'
            ? 'The renewal reminder goes out ' . $lead . ' days before the end, and '
                . $length . ' can be as short as ' . $limit . ' days. Set the reminder to fewer than '
                . $limit . ' days first, or pick a longer term.'
            : 'The reminder has to come before the term ends: pick fewer than '
                . $limit . ' days for ' . $length . '.';

        return ValidationError::validation(field: $field, message: $message);
    }

    /** "3 months" reads "a 3-month term". */
    private static function termPhrase(string $term): string
    {
        $length = str_replace(['months', 'years'], ['month', 'year'], self::renewalTerms()[$term]);

        return 'a ' . str_replace(' ', '-', $length) . ' term';
    }

    // -- Save (recurring visit lifecycle)

    /**
     * Keep the visit schedule in step with the service. A new
     * service, or a change to any schedule field, reconciles the
     * upcoming visits against the current grid. Completing the
     * service stops the stream (logged visits stay), and reopening
     * it reconciles. A draft holds no visits (generationHorizon()),
     * so the save that takes the service out of draft reconciles
     * too. A change to any reminder input -- the lead, client,
     * contact, incomplete-log switch or reminder lead --
     * re-reconciles the queued reminders of the upcoming visits.
     * A change to the time, duration, lead or client re-declares
     * the visits' calendar rows, with no double-booking check: an
     * overlap it makes shows on the calendar instead.
     * Logged, skipped, and past visits are never removed. All
     * visit work is delegated to ServiceVisitService.
     *
     * A service in the trash does none of it: its visits wait there
     * as they are, and restore() brings them back.
     */
    public function save(): bool
    {
        $original = $this->original;

        $saved = parent::save();
        if (!$saved || (int) $this->id <= 0) {
            return $saved;
        }

        // The lifecycle services ship with the services module; a
        // build without it (the free build) can still load a row.
        if (!class_exists(ServiceVisitService::class) || !class_exists(ServiceBillingService::class)) {
            return $saved;
        }

        if ($this->isDeleted()) {
            $this->syncBillingClient($original);

            return $saved;
        }

        // Updated code before its catch-up (the first admin request
        // runs it): the visit engine would read a schema and data the
        // catch-up has not brought forward yet, and lay a second grid
        // beside the first. The visits are owed instead, and the
        // catch-up settles them before it stamps the version.
        //
        // The update's own request is the same gap one step further
        // in: the old release's runner is still in memory and lacks
        // isCurrent() (1.0.11 did), while this file was loaded after
        // the swap. The service is owed the same way, to the CRM's
        // own list, which the catch-up settles.
        if (!self::upgradeCurrent()) {
            OwedServiceSchedules::owe((int) $this->id);
            $this->syncBillingClient($original);

            return $saved;
        }

        $wasComplete = !empty($original) && ($original['status'] ?? '') === self::STATUS_COMPLETE;
        $isComplete  = $this->status === self::STATUS_COMPLETE;
        $wasDraft    = !empty($original) && !empty($original['draft']);
        $leftDraft   = $wasDraft && !$this->isDraft();

        // An insert as a draft still reconciles, but with no horizon
        // it creates nothing; the save that promotes it fills the grid.
        if (!empty($original) && !$wasComplete && $isComplete) {
            ServiceVisitService::stopFuture($this);
        } elseif (empty($original)
            || $this->scheduleChanged($original)
            || ($wasComplete && !$isComplete)
            || $leftDraft
        ) {
            ServiceVisitService::reconcile($this);
        }

        // The visits inherit these, so their calendar rows moved
        // although no visit row did.
        if (!empty($original) && $this->calendarInputsChanged($original)) {
            ServiceVisitService::reconcileVisitCalendar($this);
        }

        // Who the visit reminders go to, or when they fire, moved
        // with this save, so the queued ones are re-addressed.
        $reminderChanges = empty($original) ? [] : $this->changedFields($original, self::REMINDER_FIELDS);

        if ($reminderChanges !== []) {
            ServiceVisitService::reconcileVisitReminders($this, $reminderChanges === ['assigned_to']);
        }

        $this->syncBillingClient($original);

        return $saved;
    }

    /**
     * Whether the update's catch-up has run for this code. An older
     * runner still in memory (the update's own request, while this
     * file was loaded after the swap) has no isCurrent() and counts
     * as not caught up.
     */
    private static function upgradeCurrent(): bool
    {
        return method_exists(UpgradeRunner::class, 'isCurrent') && UpgradeRunner::isCurrent();
    }

    /**
     * A source set up before a client was assigned picks the client
     * up once it lands on the service.
     */
    private function syncBillingClient(array $original): void
    {
        if (!empty($original)
            && (string) ($original['client_id'] ?? '') !== (string) ($this->client_id ?? '')
        ) {
            ServiceBillingService::syncSourceClient($this);
        }
    }

    /**
     * Back-stop the renewal token. Generated whenever missing
     * rather than only on insert, so a service that somehow lacks
     * one picks it up on its next save instead of silently having
     * no renewal link.
     */
    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (empty($this->public_token)) {
            $this->public_token = $this->generatePublicToken();
        }
    }

    private function scheduleChanged(array $original): bool
    {
        foreach (self::SCHEDULE_FIELDS as $field) {
            if ((string) ($original[$field] ?? '') !== (string) ($this->$field ?? '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The fields of $fields this save changed.
     *
     * @param string[] $fields
     * @return string[]
     */
    private function changedFields(array $original, array $fields): array
    {
        $changed = [];

        foreach ($fields as $field) {
            if ((string) ($original[$field] ?? '') !== (string) ($this->$field ?? '')) {
                $changed[] = $field;
            }
        }

        return $changed;
    }

    private function calendarInputsChanged(array $original): bool
    {
        foreach (self::CALENDAR_FIELDS as $field) {
            if ((string) ($original[$field] ?? '') !== (string) ($this->$field ?? '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Move the service to the trash with its schedule. No visit is
     * deleted: the upcoming ones wait in the trash as they are,
     * adjusted ones included, and restore() brings them back. Their
     * queued reminders are retired (ServiceVisitService::
     * holdForTrash()), stamped so the restore revives those still
     * ahead, since find() still returns a trashed service and the
     * worker would otherwise send them. AbstractModel::delete()
     * cancels the service's own notices the same way. The calendar
     * hides the visits' rows while the service is in the trash (its
     * parent guard), so nothing there is forgotten.
     *
     * Billing stops here, as before (ServiceBillingService::
     * stopForService()), and stays stopped after a restore.
     */
    public function delete(): bool
    {
        $engine = class_exists(ServiceVisitService::class) && class_exists(ServiceBillingService::class);

        if ($engine) {
            ServiceBillingService::stopForService($this);
        }

        if (!parent::delete()) {
            return false;
        }

        if ($engine) {
            ServiceVisitService::holdForTrash($this);
        }

        return true;
    }

    /**
     * Bring a trashed service back with its schedule
     * (ServiceVisitService::restoreSchedule()). The visits the trash
     * kept come back as they were, adjustments included; one whose
     * day passed while the service sat in the trash, with no log and
     * no bill, is dropped instead. The reminders still ahead are
     * revived, and generateThrough() fills the horizon after the last
     * visit and recomputes next_service_date. A draft or complete
     * service generates nothing (generationHorizon()).
     *
     * Billing stays stopped. delete() ran stopForService(), which
     * also set a billed service inactive, and resuming it is the
     * operator's call. parent::restore() reconciles the service's
     * own renewal and end-of-term notices.
     */
    public function restore(): bool
    {
        return $this->restoreWithVisits(true);
    }

    /**
     * restore(), with the visit work owed to the next tick's drain
     * (OwedServiceSchedules::owe(), carrying the day the
     * service went into the trash) rather than done in this request:
     * for a bulk restore past its budget (ListHandler::handleRestore()),
     * where a year of visits for every service would not fit in one
     * request.
     */
    public function restoreOwingVisits(): bool
    {
        return $this->restoreWithVisits(false);
    }

    private function restoreWithVisits(bool $now): bool
    {
        // The day it went into the trash, read before the restore
        // clears it: a visit whose day passed since never happened.
        $trashedOn = substr((string) ($this->deleted_at ?? ''), 0, 10);

        if (!parent::restore()) {
            return false;
        }

        if (class_exists(ServiceVisitService::class) && class_exists(ServiceBillingService::class)) {
            // Before the catch-up, as in save(): owed, not done. The
            // owed settle drops the passed visits the same way first.
            if ($now && self::upgradeCurrent()) {
                ServiceVisitService::restoreSchedule($this, $trashedOn);
            } else {
                OwedServiceSchedules::owe((int) $this->id, $trashedOn);
            }
        }

        return true;
    }

    /** @return static[] */
    public static function findActiveByClient(int $clientId): array
    {
        return static::repo()?->findActiveByClient($clientId) ?? [];
    }

    // -- Scheduled reminders (contract-anchored)

    /**
     * The two reminders tied to the contract term rather than to a
     * visit: a renewal notice to the client a configurable lead
     * before the end date, and an end-of-term heads-up to the
     * service owner on the end date itself. Both require an active
     * service with an explicit contract end; an "as needed" service
     * or one without an end date declares neither. The owner notice
     * only exists when the manager is a CRM user.
     *
     * A contract that does not renew, or one whose reminder lead is
     * blank, sends the client nothing: the renewal notice has no
     * subject. Auto-renew suppresses the owner notice instead, since
     * the term is handled and there is no decision to prompt.
     * Changing either input changes what this returns, and the
     * reconciler adds or drops the queued row to match.
     */
    public function desiredSchedules(): array
    {
        if ($this->draft) {
            return [];
        }

        if (empty($this->contract_end)) {
            return [];
        }

        $client = $this->client_id
            ? AbstractClient::resolveById((int) $this->client_id)
            : null;

        $managerId = (int) ($this->assigned_to ?? 0);
        $owner     = ($managerId > 0 && Access::isCrmUser($managerId))
            ? TssgUserRecipient::resolveById($managerId)
            : null;

        $context = [
            'service_id' => (int) $this->id,
            'client_id'  => (int) ($this->client_id ?? 0),
        ];

        $endTs   = strtotime((string) $this->contract_end);
        $lead    = $this->renewalReminderLead();
        $entries = [];

        if ($client && $this->renews() && $lead > 0) {
            $entries[] = [
                'slug'          => 'service-renew',
                'scheduled_for' => gmdate('Y-m-d 09:00:00', strtotime("-{$lead} days", $endTs)),
                'context'       => $context,
                'recipient'     => RecipientResolver::forContact($client, $this->contact_id),
                'gate'          => [ServiceReminderGates::class, 'serviceLive'],
            ];
        }

        if ($owner && !$this->autoRenews()) {
            $entries[] = [
                'slug'          => 'service-end',
                'scheduled_for' => gmdate('Y-m-d 09:00:00', $endTs),
                'context'       => $context,
                'recipient'     => $owner,
                'gate'          => [ServiceReminderGates::class, 'serviceLive'],
            ];
        }

        $today   = current_time('Y-m-d');
        $entries = array_values(array_filter(
            $entries,
            static fn(array $e): bool => substr((string) $e['scheduled_for'], 0, 10) >= $today
        ));

        return $entries;
    }

    public function defaultRecipient(): ?object
    {
        if (!$this->client_id) {
            return null;
        }

        $client = AbstractClient::resolveById((int) $this->client_id);

        return $client
            ? RecipientResolver::forContact($client, $this->contact_id)
            : null;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return ServiceRepository::class;
    }
}
