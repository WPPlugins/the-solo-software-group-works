<?php
// src/Model/MileageTrip.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Billing\BooksBillables;
use TSSG\Works\Af\Expenses\MileageService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\PostsToLedger;
use TSSG\Works\Traits\NotesChanges;
use TSSG\Works\Af\Model\Traits\PostableDocument;
use TSSG\Works\Af\Model\Traits\ReadsMoney;
use TSSG\Works\Af\Repository\MileageTripRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Contracts\ScopesLists;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Money;
use TSSG\Works\Utils\ValidationError;

/**
 * One drive at the year's standard rate (modules/expenses.md 3 and 4),
 * a page with a hidden draft: the trip editor creates the row before
 * the miles are typed, and miles above zero promote it
 * (meetsMinimumCriteria()); a draft is hidden rather than listed and
 * core's daily cleanup purges one left for a day. miles is the total
 * driven, the Round trip switch having doubled the typed figure once
 * in the editor. rate_cents and amount are frozen by MileageService
 * at promotion and recomputed only when the date or the miles change
 * (setAutoFields()), so a later rate edit never moves a posted trip;
 * the engine posts the mileage account against Owner's Investment
 * (DocumentMapper) through the service, which afterSave(), delete()
 * and restore() hand the record to.
 *
 * A Servicer acts on the trips they drove and nobody else's
 * (RowScoped on driver_user_id) and reads only those in a list
 * (ScopesLists); everyone at the core tier acts on every row. A
 * posted trip dated on or before the lock date is not edited, trashed
 * or restored, and one billed to an invoice is not trashed.
 */
class MileageTrip extends AbstractModel implements PostsToLedger, RowScoped, ScopesLists
{
    use NotesChanges;
    use HasDateFilter;
    use PostableDocument;
    use ReadsMoney;

    public const REFERENCE_PREFIX = 'TRIP';

    /** The posting fingerprint (modules/expenses.md 3). */
    public const FINGERPRINT_FIELDS = ['trip_date', 'miles', 'rate_cents', 'amount', 'client_ref', 'job_ref', 'driver_user_id'];

    /** The fingerprint fields as the trip editor names them (NAVIGATION.md 5). */
    public const CHANGE_LABELS = [
        'trip_date'      => 'Date',
        'miles'          => 'Miles',
        'rate_cents'     => 'Rate',
        'amount'         => 'Amount',
        'client_ref'     => 'Client',
        'job_ref'        => 'Job',
        'driver_user_id' => 'Driver',
    ];

    /** The fields a billed trip keeps as they were until the invoice line is removed (round E). */
    /** What a billed trip keeps: its date, its miles and its way, as well as its billing (R3 F8). */
    private const BILLED_FIELDS = ['trip_date', 'miles', 'round_trip', 'billable', 'client_ref', 'job_ref'];

    protected static function documentDateField(): string
    {
        return 'trip_date';
    }

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'trip_date'       => 'date',
            'rate_cents'      => 'money',
            'amount'          => 'money',
            'purpose'         => 'text',
            'from_place'      => 'text',
            'to_place'        => 'text',
            'round_trip'      => 'bool',
            'vehicle'         => 'text',
            'client_ref'      => 'fk',
            'job_ref'         => 'fk',
            'billable'        => 'bool',
            'billed_line_ref' => 'fk',
            'driver_user_id'  => 'fk',
            'created_by'      => 'fk',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'purpose'    => ['max_length' => 255],
            'from_place' => ['max_length' => 255],
            'to_place'   => ['max_length' => 255],
            'vehicle'    => ['max_length' => 100],
        ];
    }

    /** The trip editor's fields (modules/expenses.md 4); the rate and the amount are the service's. */
    protected function editableFields(): array
    {
        return ['trip_date', 'miles', 'round_trip', 'purpose', 'from_place', 'to_place', 'vehicle', 'client_ref', 'job_ref', 'billable', 'driver_user_id'];
    }

    /** Miles to one decimal, as the column holds them; a blank is none. */
    protected function sanitizeMiles(mixed $value): ?string
    {
        $parsed = FormatUtils::parseAmount($value);
        if ($parsed === null) {
            return null;
        }

        return number_format($parsed, 1, '.', '');
    }

    protected function displayTitleField(): string
    {
        return 'reference';
    }

    // -- Validation

    /** The lock rule first, then the field tier's rule, then the billed lock on the fields the invoice line froze, then the field's own rules. */
    public function validateField(string $key, mixed $value): true|ValidationError
    {
        $lock = $this->lockRefusal();
        if ($lock !== null) {
            return ValidationError::validation($key, $lock);
        }

        $tier = $this->fieldTierRefusal($key, $value);
        if ($tier !== null) {
            return ValidationError::validation($key, $tier);
        }

        if (in_array($key, self::BILLED_FIELDS, true)) {
            $billed = $this->billedRefusal();
            if ($billed !== null) {
                return ValidationError::validation($key, $billed);
            }
        }

        return parent::validateField($key, $value);
    }

    /** The date rules, then a rate in force on the date, since the trip freezes it (modules/expenses.md 5). */
    public function validateTripDate(mixed $value): true|ValidationError
    {
        $date = $this->validateDocumentDate('trip_date', $value);
        if ($date !== true) {
            return $date;
        }

        return $this->validateRateOn(trim((string) $value), 'trip_date');
    }

    public function validateMiles(mixed $value): true|ValidationError
    {
        if ($value === null || $value === '') {
            return true;
        }

        $miles = self::moneyOf($value, 'USD');
        if ($miles->isNegative() || $miles->compare(Money::fromDecimal('9999999.9', 'USD')) > 0) {
            return ValidationError::validation('miles', 'Enter the miles as a number, up to one decimal.');
        }

        return $miles->isZero() ? true : $this->validateRateOn((string) ($this->trip_date ?? ''), 'miles');
    }

    public function validateJobRef(mixed $value): true|ValidationError
    {
        return Expense::validateJobOfClient((int) $value, (int) ($this->client_ref ?? 0));
    }

    /** A person who may be given field work, since a trip is reimbursed to its driver. */
    public function validateDriverUserId(mixed $value): true|ValidationError
    {
        $driver = (int) $value;
        if ($driver <= 0 || !Access::isFieldUser($driver)) {
            return ValidationError::validation('driver_user_id', 'Choose a team member as the driver.');
        }

        return true;
    }

    /**
     * A Servicer's trip is their own (modules/expenses.md 11): below
     * the core tier the driver is the person, and the client and the
     * job stay what the office set, since the Client field searches a
     * list only the core tier reads. Null for anyone at the core tier
     * or above. Until pass 5 of the security review the autosave took
     * all three as posted, so a Servicer read any client's name and
     * jobs on their trip's page and handed a trip to another driver.
     */
    private function fieldTierRefusal(string $key, mixed $value): ?string
    {
        $actor = get_current_user_id();
        if ($actor <= 0 || Access::isCrmUser($actor)) {
            return null;
        }

        if ($key === 'driver_user_id') {
            return (int) $value === $actor ? null : 'A trip is logged by the person who drove it.';
        }

        if (in_array($key, ['client_ref', 'job_ref'], true) && (int) $value !== (int) ($this->{$key} ?? 0)) {
            return 'The office sets the client and the job of a trip.';
        }

        return null;
    }

    /** "No mileage rate is set for 2024. Add one on the Accounting settings tab." as the field's error. */
    private function validateRateOn(string $date, string $field): true|ValidationError
    {
        try {
            (new MileageService())->rateFor($date);
        } catch (LedgerException $e) {
            return ValidationError::validation($field, $e->getMessage());
        }

        return true;
    }

    // -- Amounts

    public function currency(): string
    {
        return AfSettings::currency();
    }

    public function amount(): Money
    {
        return self::moneyOf($this->amount, $this->currency());
    }

    /**
     * '42.0', the miles to the one decimal the column holds, whether
     * they were just typed or read back from a row (a driver that
     * returns a DECIMAL as a number drops the trailing zero), so the
     * fingerprint and the label read the same both ways.
     */
    public function miles(): string
    {
        $miles = trim((string) ($this->miles ?? ''));

        return is_numeric($miles) ? number_format((float) $miles, 1, '.', '') : '0.0';
    }

    /** '76.00', the frozen rate in cents a mile. */
    public function rateCents(): string
    {
        $rate = trim((string) ($this->rate_cents ?? ''));

        return is_numeric($rate) ? self::moneyOf($rate, 'USD')->toDecimal() : '0.00';
    }

    /** True while the miles are above zero: the promotion test, and what the editor asks before it shows the amount. */
    public function hasMiles(): bool
    {
        $miles = self::moneyOf($this->miles(), 'USD');

        return !$miles->isZero() && !$miles->isNegative();
    }

    // -- State

    public function isBilled(): bool
    {
        return (int) ($this->billed_line_ref ?? 0) > 0;
    }

    /** Miles above zero promote the draft (modules/expenses.md 3). */
    protected function meetsMinimumCriteria(): bool
    {
        return $this->hasMiles();
    }

    /** The header's title: the reference, or New trip until the draft promotes. */
    public function displayTitle(): string
    {
        return $this->postingReference() ?? 'New trip';
    }

    // -- Row rules

    /** The core tier acts on every trip; the field tier on the trips it drove (modules/expenses.md 11). */
    public function canActOn(string $ability, int $userId): bool
    {
        if (Access::isCrmUser($userId)) {
            return true;
        }

        return (int) ($this->driver_user_id ?? 0) === $userId;
    }

    /** A list read narrowed to the trips a field-tier viewer drove; the core tier reads every row (modules/expenses.md 11). */
    public static function scopeListFor(FilterCollection $filters, int $userId): FilterCollection
    {
        return (new MileageTripRepository())->scopeToDriver($filters, $userId);
    }

    /** The trip editor, for the short record routes and the assistant's links. */
    public function adminEditUrl(): string
    {
        return $this->id ? admin_url('admin.php?page=tssg-trip-edit&id=' . (int) $this->id) : '';
    }

    // -- Trash

    public function billedRefusal(): ?string
    {
        if (!$this->isBilled()) {
            return null;
        }

        return BooksBillables::refusal($this->referenceLabel(), (int) $this->billed_line_ref);
    }

    /** The billed sentence, else the lock sentence, else null (modules/expenses.md 3). */
    public function deleteRefusal(): ?string
    {
        return $this->billedRefusal() ?? $this->lockRefusal();
    }

    /** The refusal, the soft delete, the void of the posting, the log: every trash path runs here. */
    public function delete(): bool
    {
        if ($this->deleteRefusal() !== null) {
            return false;
        }

        if (!parent::delete()) {
            return false;
        }

        (new MileageService())->afterTrash($this);
        ExpenseActivityLog::recordFor($this, ExpenseActivityLog::ACTION_TRASHED, 'Trashed ' . $this->displayTitle(), [], get_current_user_id());

        return true;
    }

    /** The lock rule, the restore, the posting of the state again, the log. */
    public function restore(): bool
    {
        if ($this->lockRefusal() !== null || !parent::restore()) {
            return false;
        }

        (new MileageService())->afterRestore($this);
        ExpenseActivityLog::recordFor($this, ExpenseActivityLog::ACTION_RESTORED, 'Restored ' . $this->displayTitle(), [], get_current_user_id());

        return true;
    }

    // -- PostsToLedger

    public function postingSourceType(): string
    {
        return Posting::SOURCE_MILEAGE_TRIP;
    }

    public function postingFingerprint(): array
    {
        return [
            'trip_date'      => $this->postingDate(),
            'miles'          => $this->miles(),
            'rate_cents'     => $this->rateCents(),
            'amount'         => $this->amount()->toDecimal(),
            'client_ref'     => $this->client_ref ? (int) $this->client_ref : null,
            'job_ref'        => $this->job_ref ? (int) $this->job_ref : null,
            'driver_user_id' => $this->driver_user_id ? (int) $this->driver_user_id : null,
        ];
    }

    /** 'TRIP-000007, 42.0 miles, Johnson site visit'. */
    public function postingLabel(): string
    {
        $purpose = trim((string) ($this->purpose ?? ''));

        return implode(', ', array_filter([$this->referenceLabel(), $this->miles() . ' miles', $purpose], static fn(string $part): bool => $part !== ''));
    }

    // -- Auto fields and activity

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (empty($this->trip_date)) {
            $this->trip_date = current_time('Y-m-d');
        }
        if (trim((string) ($this->miles ?? '')) === '') {
            $this->miles = '0.0';
        }
        if (trim((string) ($this->rate_cents ?? '')) === '') {
            $this->rate_cents = '0.00';
        }
        if (trim((string) ($this->amount ?? '')) === '') {
            $this->amount = '0.00';
        }
        if (!$this->isDraft()) {
            $this->freezeRate();
            $this->assignReference(self::REFERENCE_PREFIX);
        }

        $this->noteChanges(self::FINGERPRINT_FIELDS);
    }

    /**
     * The rate and the amount from the rate in force on the trip's
     * date, at promotion and whenever the date or the miles move; a
     * saved trip keeps its figures through any later rate edit. The
     * editor's validators refuse a date with no rate before this runs,
     * so a missing rate here is logged and the figures stand.
     */
    private function freezeRate(): void
    {
        $moved = $this->isDirtyField('draft') || $this->isDirtyField('trip_date') || $this->isDirtyField('miles') || $this->rateCents() === '0.00';
        if (!$moved || !$this->hasMiles()) {
            return;
        }

        try {
            (new MileageService())->freeze($this);
        } catch (LedgerException $e) {
            Log::debug('[af] ' . $this->referenceLabel() . ' keeps its rate: ' . $e->getMessage());
        }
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

        (new MileageService())->afterSave($this);
    }

    // -- Filters

    /** The Mileage tab's filters (modules/expenses.md 4): the year and the driver. */
    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'year'           => (new MileageTripRepository())->years(),
            'driver_user_id' => UserSettings::fieldUserOptions(),
            'billing'        => BooksBillables::FILTER_OPTIONS,
            default          => [],
        };
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return MileageTripRepository::class;
    }
}
