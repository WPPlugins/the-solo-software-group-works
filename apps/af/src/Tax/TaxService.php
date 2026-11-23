<?php
// src/Tax/TaxService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the rate, agency, invoice or date it is about and is
// thrown to code, caught by the dispatch envelope or logged; none is
// written into HTML.

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\JournalService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\LedgerPoster;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Model\TaxActivityLog;
use TSSG\Works\Af\Model\TaxAgency;
use TSSG\Works\Af\Model\TaxRate;
use TSSG\Works\Af\Model\TaxRateComponent;
use TSSG\Works\Af\Repository\JournalLineRepository;
use TSSG\Works\Af\Repository\TaxAgencyRepository;
use TSSG\Works\Af\Repository\TaxPeriodRepository;
use TSSG\Works\Af\Repository\TaxRateComponentRepository;
use TSSG\Works\Af\Repository\TaxRateRepository;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\BillingSource;
use TSSG\Works\Database\Transaction;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Money;
use TSSG\Works\Utils\ValidationError;

/**
 * Rates, their parts and the agencies they are paid to
 * (modules/taxes.md 5), a Works Admin's to change. An agency is
 * created with its sub-account of Sales Tax Payable; a rate with its
 * reference and one part; a percentage changes by closing a part and
 * opening its successor, never by an edit, so an issued invoice keeps
 * its split. Books' default rate is in charge of the percentage a new
 * invoice starts at: syncBillingRate() writes core's tax_rate setting
 * whenever the default's percentage of today moves. assign() puts
 * right the tax that posted before a rate explained it, by asking the
 * engine to post each such invoice again. Every refusal is a sentence
 * the person reads (LedgerException), and every change is logged
 * against the agency or the rate, a part against its rate.
 */
final class TaxService
{
    /** Assign's wall-clock budget, the scheduler's tick. */
    private const BUDGET_SECONDS = 20.0;

    /** Where the count of invoices holding tax with no agency stops; the amount (looseTax()) is whole whatever the count. */
    public const LOOSE_COUNT_LIMIT = 500;

    private TaxAgencyRepository $agencies;
    private TaxRateRepository $rates;
    private TaxRateComponentRepository $parts;
    private ChartService $chart;

    /** @var array<int, string> part id => its agency's name, read once a request */
    private array $agencyOfPart = [];

    public function __construct()
    {
        $this->agencies = new TaxAgencyRepository();
        $this->rates    = new TaxRateRepository();
        $this->parts    = new TaxRateComponentRepository();
        $this->chart    = new ChartService();
    }

    // -- Agencies

    /** A named agency with its sub-account of tax_payable (ChartService::agencyAccount()), the id kept on the row; Agency created logged. */
    public function createAgency(string $name, string $cadence, int $dueDay, int $actorId): TaxAgency
    {
        $name   = trim($name);
        $agency = new TaxAgency();

        self::hold($agency->validateName($name));
        self::hold($agency->validateField('cadence', $cadence));
        self::hold($agency->validateField('due_day', $dueDay));

        return Transaction::run(function () use ($agency, $name, $cadence, $dueDay, $actorId): TaxAgency {
            $agency->name    = $name;
            $agency->cadence = $cadence;
            $agency->due_day = $dueDay;

            if (!$agency->save()) {
                throw new LedgerException('The agency could not be written.');
            }

            // A sub-account of that name a person made by hand, or one
            // a migration brought with an opening balance, becomes the
            // agency's: its balance is the first period's carried forward.
            $account = $this->chart->agencyAccount((int) $agency->id, $name);
            if ($account->isArchived()) {
                $this->chart->restore($account, $actorId);
            }
            $this->agencies->setLiabilityAccount((int) $agency->id, (int) $account->id);

            $created = TaxAgency::find((int) $agency->id);
            if (!$created instanceof TaxAgency) {
                throw new LedgerException('The agency could not be read back.');
            }

            TaxActivityLog::recordFor(
                $created,
                TaxActivityLog::ACTION_AGENCY_CREATED,
                'Created ' . $name . ', filing ' . strtolower($created->cadenceLabel()),
                ['account_id' => (int) $account->id],
                $actorId
            );

            return $created;
        });
    }

    /** The sub-account takes the agency's new name while it still carries the old one. */
    public function renameAgencyAccount(TaxAgency $agency, string $oldName): void
    {
        $account = $agency->liabilityAccount();
        $newName = trim((string) $agency->name);

        if (!$account instanceof Account || (string) $account->name !== $oldName || $newName === '' || $newName === $oldName) {
            return;
        }

        $account->name = $newName;
        if (!$account->save()) {
            Log::debug('[af] the account of tax agency ' . (int) $agency->id . ' kept its old name');
        }
    }

    /** Refused while a part in force names it, a period is filed and unpaid, or its account holds a balance; archives the account with it. */
    public function archiveAgency(TaxAgency $agency, int $actorId): void
    {
        if ($agency->isArchived()) {
            return;
        }

        $name  = $agency->displayTitle();
        $today = current_time('Y-m-d');

        foreach ($this->parts->findByAgency((int) $agency->id) as $part) {
            $rate = $part->rate();
            if ($rate instanceof TaxRate && !$rate->isArchived() && !$part->endedBefore($today)) {
                throw new LedgerException($name . ' is part of ' . $rate->displayTitle() . '. End that part or archive the rate first.');
            }
        }

        $waiting = (new TaxPeriodRepository())->findFiledUnpaid((int) $agency->id);
        if ($waiting !== []) {
            throw new LedgerException($name . ' has a filed period that is not paid, ' . $waiting[0]->label() . '. Record its payment first.');
        }

        $account = $agency->liabilityAccount();
        if ($account instanceof Account) {
            $ledger  = new LedgerQuery();
            $balance = $ledger->balanceOf($account);
            if (!$balance->isZero()) {
                throw new LedgerException($name . "'s account holds " . $ledger->format($balance) . '. File and pay what is due, or move it with a journal entry, then archive it.');
            }
        }

        Transaction::run(function () use ($agency, $account, $name, $actorId): void {
            $agency->archived_at = current_time('mysql');
            if (!$agency->save()) {
                throw new LedgerException('The agency could not be archived.');
            }

            if ($account instanceof Account && !$account->isArchived()) {
                $this->chart->archive($account, $actorId);
            }

            TaxActivityLog::recordFor($agency, TaxActivityLog::ACTION_AGENCY_ARCHIVED, 'Archived ' . $name, [], $actorId);
        });
    }

    public function restoreAgency(TaxAgency $agency, int $actorId): void
    {
        if (!$agency->isArchived()) {
            return;
        }

        Transaction::run(function () use ($agency, $actorId): void {
            $agency->archived_at = null;
            if (!$agency->save()) {
                throw new LedgerException('The agency could not be restored.');
            }

            $account = $agency->liabilityAccount();
            if ($account instanceof Account && $account->isArchived()) {
                $this->chart->restore($account, $actorId);
            }

            TaxActivityLog::recordFor($agency, TaxActivityLog::ACTION_AGENCY_RESTORED, 'Restored ' . $agency->displayTitle(), [], $actorId);
        });
    }

    // -- Rates

    /** The rate with its ref and one part, the percent cached; the first live rate becomes the default. */
    public function createRate(string $name, string $percent, int $agencyId, string $from, int $actorId): TaxRate
    {
        $name = trim($name);
        $rate = new TaxRate();

        self::hold($rate->validateName($name));
        $percent = self::percentOrRefuse($percent);
        $agency  = $this->liveAgency($agencyId);
        self::dateOrRefuse($from, 'From');

        $first = $this->rates->countLive() === 0;

        $created = Transaction::run(function () use ($rate, $name, $percent, $agency, $from, $actorId): TaxRate {
            $rate->ref        = $this->refFor($name);
            $rate->name       = $name;
            $rate->percent    = '0.0000';
            $rate->is_default = 0;

            if (!$rate->save()) {
                throw new LedgerException('The rate could not be written.');
            }

            $this->writePart($rate, $agency, (string) $agency->name, $percent, $from, null, 0);
            $this->refreshPercent($rate);

            TaxActivityLog::recordFor(
                $rate,
                TaxActivityLog::ACTION_RATE_CREATED,
                'Created ' . $name . ' at ' . Percent::label($percent) . ' from ' . FormatUtils::date($from),
                ['percent' => $percent, 'agency_id' => (int) $agency->id, 'from' => $from],
                $actorId
            );

            return $rate;
        });

        (new PeriodBuilder())->ensure($agency, current_time('Y-m-d'));

        if ($first) {
            $this->rates->setDefault((int) $created->id);
            TaxActivityLog::recordFor($created, TaxActivityLog::ACTION_RATE_DEFAULT, $name . ' is the default rate', [], $actorId);
            $this->syncBillingRate();
        }

        return TaxRate::find((int) $created->id) ?? $created;
    }

    /** One default; then syncBillingRate(). */
    public function makeDefault(TaxRate $rate, int $actorId): void
    {
        if ($rate->isArchived()) {
            throw new LedgerException($rate->displayTitle() . ' is archived. Restore it first.');
        }
        if ($rate->partsOn(current_time('Y-m-d')) === []) {
            throw new LedgerException($rate->displayTitle() . " has no percentage in force today, so it can't be the default.");
        }
        if ($rate->isDefault()) {
            return;
        }

        if (!$this->rates->setDefault((int) $rate->id)) {
            throw new LedgerException('The default rate could not be changed.');
        }

        TaxActivityLog::recordFor($rate, TaxActivityLog::ACTION_RATE_DEFAULT, $rate->displayTitle() . ' is the default rate', [], $actorId);
        $this->syncBillingRate();
    }

    /** Refused for the default: a new invoice always starts at one. */
    public function archiveRate(TaxRate $rate, int $actorId): void
    {
        if ($rate->isArchived()) {
            return;
        }
        if ($rate->isDefault()) {
            throw new LedgerException($rate->displayTitle() . ' is the default rate. Make another rate the default first.');
        }

        $rate->archived_at = current_time('mysql');
        if (!$rate->save()) {
            throw new LedgerException('The rate could not be archived.');
        }

        TaxActivityLog::recordFor($rate, TaxActivityLog::ACTION_RATE_ARCHIVED, 'Archived ' . $rate->displayTitle(), [], $actorId);
    }

    public function restoreRate(TaxRate $rate, int $actorId): void
    {
        if (!$rate->isArchived()) {
            return;
        }

        $holder = $this->rates->findLiveByName((string) $rate->name);
        if ($holder instanceof TaxRate) {
            throw new LedgerException('Another rate is now named ' . $rate->displayTitle() . '. Rename it first.');
        }

        $rate->archived_at = null;
        if (!$rate->save()) {
            throw new LedgerException('The rate could not be restored.');
        }

        TaxActivityLog::recordFor($rate, TaxActivityLog::ACTION_RATE_RESTORED, 'Restored ' . $rate->displayTitle(), [], $actorId);
        $this->refreshPercent($rate);
    }

    /** The first agency and rate from core's tax_rate setting (TAX.md 2): one part from the Books start date, default; then assign(). */
    public function setUp(string $agencyName, string $cadence, int $dueDay, string $rateName, string $percent, int $actorId): TaxRate
    {
        if ($this->rates->countEver() > 0 || $this->agencies->countLive() + $this->agencies->countArchived() > 0) {
            throw new LedgerException('Sales tax is already set up. Add rates and agencies on the Rates tab.');
        }

        $from = (new PeriodService())->booksStartDate() ?? current_time('Y-m-d');

        $rate = Transaction::run(function () use ($agencyName, $cadence, $dueDay, $rateName, $percent, $from, $actorId): TaxRate {
            $agency = $this->createAgency($agencyName, $cadence, $dueDay, $actorId);

            return $this->createRate($rateName, $percent, (int) $agency->id, $from, $actorId);
        });

        $this->assign($actorId);

        return $rate;
    }

    /**
     * A rate's stable key, made once from its name: lower case, every
     * run of other characters one hyphen, at most 64 characters, -2
     * and so on when taken. A rename never changes it, since the CRM
     * stores it on lines and clients.
     */
    public function refFor(string $name): string
    {
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
        $base = $base === '' ? 'rate' : substr($base, 0, 64);
        $ref  = $base;
        $n    = 2;

        while ($this->rates->findByRef($ref) instanceof TaxRate) {
            $suffix = '-' . $n++;
            $ref    = rtrim(substr($base, 0, 64 - strlen($suffix)), '-') . $suffix;
        }

        return $ref;
    }

    // -- Parts

    public function addPart(TaxRate $rate, int $agencyId, string $name, string $percent, string $from, int $actorId): TaxRateComponent
    {
        $name    = self::partNameOrRefuse($name);
        $percent = self::percentOrRefuse($percent);
        $agency  = $this->liveAgency($agencyId);
        self::dateOrRefuse($from, 'From');

        $this->refuseBehindUse($rate, $from);
        $this->refuseOverlap($rate, (int) $agency->id, $name, $from, null, 0);
        $this->refuseOverHundred($rate, $percent, $from, 0);

        $part = Transaction::run(function () use ($rate, $agency, $name, $percent, $from, $actorId): TaxRateComponent {
            $part = $this->writePart($rate, $agency, $name, $percent, $from, null, $this->parts->nextSortOrder((int) $rate->id));

            TaxActivityLog::recordFor(
                $rate,
                TaxActivityLog::ACTION_PART_ADDED,
                'Added ' . $part->label() . ' to ' . $rate->displayTitle() . ' from ' . FormatUtils::date($from),
                ['part_id' => (int) $part->id, 'percent' => $percent, 'agency_id' => (int) $agency->id, 'from' => $from],
                $actorId
            );

            return $part;
        });

        $this->afterPartsChanged($rate, $agency);

        return $part;
    }

    /**
     * A part no journal line names: its percent, agency, name or From
     * corrected in place. A part posted invoices use keeps all but its
     * name.
     *
     * @param array{name?: string, percent?: string, agency_id?: int, effective_from?: string} $fields
     */
    public function savePart(TaxRateComponent $part, array $fields, int $actorId): void
    {
        $rate = $this->rateOf($part);
        $used = $part->isUsed();
        $old  = $part->label();

        $name    = array_key_exists('name', $fields) ? self::partNameOrRefuse((string) $fields['name']) : (string) $part->name;
        $percent = array_key_exists('percent', $fields) ? self::percentOrRefuse((string) $fields['percent']) : $part->percent();
        $from    = array_key_exists('effective_from', $fields) ? (string) $fields['effective_from'] : (string) $part->effective_from;
        $agency  = array_key_exists('agency_id', $fields) && (int) $fields['agency_id'] !== (int) $part->agency_id
            ? $this->liveAgency((int) $fields['agency_id'])
            : $part->agency();

        self::dateOrRefuse($from, 'From');
        if (!$agency instanceof TaxAgency) {
            throw new LedgerException('Choose the agency this part is paid to.');
        }

        $moves = Percent::compare($percent, $part->percent()) !== 0
            || (int) $agency->id !== (int) $part->agency_id
            || $from !== (string) $part->effective_from;

        if ($used && $moves) {
            throw new LedgerException('Posted invoices use ' . $old . ', so its percentage, agency and first day stay. Use Change percentage to start a new one.');
        }
        if ($moves) {
            $this->refuseBehindUse($rate, $from);
        }

        $to = (string) ($part->effective_to ?? '');
        if ($to !== '' && $from > $to) {
            throw new LedgerException('From is after the day this percentage ends, ' . FormatUtils::date($to) . '.');
        }

        $this->refuseOverlap($rate, (int) $agency->id, $name, $from, $to === '' ? null : $to, (int) $part->id);
        $this->refuseOverHundred($rate, $percent, $from, (int) $part->id);

        $part->name = $name;
        if (!$used) {
            $part->percent              = $percent;
            $part->agency_id            = (int) $agency->id;
            $part->effective_from       = $from;
            $part->liability_account_id = $agency->liability_account_id === null ? null : (int) $agency->liability_account_id;
        }

        if (!$part->save()) {
            throw new LedgerException('The part could not be saved.');
        }

        TaxActivityLog::recordFor(
            $rate,
            TaxActivityLog::ACTION_PART_CHANGED,
            'Corrected ' . $old . ' to ' . $part->label() . ' on ' . $rate->displayTitle(),
            ['part_id' => (int) $part->id, 'percent' => $percent, 'agency_id' => (int) $agency->id, 'from' => $from],
            $actorId
        );

        $this->afterPartsChanged($rate, $agency);
    }

    /** Closes the part the day before $from and opens its successor, same rate, agency and name (TAX.md 7); refused for a $from on or before the last entry that names the part. */
    public function changePercentage(TaxRateComponent $part, string $percent, string $from, int $actorId): TaxRateComponent
    {
        $rate    = $this->rateOf($part);
        $percent = self::percentOrRefuse($percent);
        $old     = $part->label();
        self::dateOrRefuse($from, 'From');

        if (Percent::compare($percent, $part->percent()) === 0) {
            throw new LedgerException($old . ' is already at that percentage.');
        }
        if ($from <= (string) $part->effective_from) {
            throw new LedgerException('Start the new percentage after ' . FormatUtils::date((string) $part->effective_from) . ', the day ' . $old . ' began.');
        }

        $ends = (string) ($part->effective_to ?? '');
        if ($ends !== '' && $ends < self::dayBefore($from)) {
            throw new LedgerException($old . ' already ended on ' . FormatUtils::date($ends) . '. Add a part instead.');
        }

        $last = (new JournalLineRepository())->lastUseOfComponent((int) $part->id);
        if ($last !== null && $from <= $last['date']) {
            throw new LedgerException(
                $last['reference'] . ' of ' . FormatUtils::date($last['date'], 'M j') . ' already uses ' . $old
                . '. Start the new percentage on ' . FormatUtils::date(self::dayAfter($last['date']), 'M j') . ' or later.'
            );
        }

        $agency = $part->agency();
        if (!$agency instanceof TaxAgency) {
            throw new LedgerException('The agency this part is paid to is missing.');
        }

        $this->refuseOverHundred($rate, $percent, $from, (int) $part->id);

        $next = Transaction::run(function () use ($part, $rate, $agency, $percent, $from, $ends, $old, $actorId): TaxRateComponent {
            $part->effective_to = self::dayBefore($from);
            if (!$part->save()) {
                throw new LedgerException('The old percentage could not be ended.');
            }

            $next = $this->writePart($rate, $agency, (string) $part->name, $percent, $from, $ends === '' ? null : $ends, (int) $part->sort_order);

            TaxActivityLog::recordFor(
                $rate,
                TaxActivityLog::ACTION_PART_CHANGED,
                $old . ' becomes ' . $next->label() . ' on ' . FormatUtils::date($from),
                ['old_percent' => $part->percent(), 'new_percent' => $percent, 'from' => $from, 'part_id' => (int) $next->id],
                $actorId
            );

            return $next;
        });

        $this->afterPartsChanged($rate, $agency);

        return $next;
    }

    public function endPart(TaxRateComponent $part, string $lastDay, int $actorId): void
    {
        $rate = $this->rateOf($part);
        self::dateOrRefuse($lastDay, 'The last day');

        if ($lastDay < (string) $part->effective_from) {
            throw new LedgerException('The last day is before ' . FormatUtils::date((string) $part->effective_from) . ', the day ' . $part->label() . ' began. Remove it instead.');
        }

        // A part that has ended stays ended: given a later last day it
        // stood again beside its successor, and the rate's percentage of
        // today became the two summed (security pass 5, R2 K7). A part
        // still in force ends no later than its own successor allows.
        $ends = (string) ($part->effective_to ?? '');
        if ($ends !== '' && $ends < current_time('Y-m-d')) {
            throw new LedgerException($part->label() . ' already ended on ' . FormatUtils::date($ends) . '. Add a part instead.');
        }
        $this->refuseOverlap($rate, (int) $part->agency_id, trim((string) $part->name), (string) $part->effective_from, $lastDay, (int) $part->id);

        $last = (new JournalLineRepository())->lastUseOfComponent((int) $part->id);
        if ($last !== null && $lastDay < $last['date']) {
            throw new LedgerException(
                $last['reference'] . ' of ' . FormatUtils::date($last['date'], 'M j') . ' already uses ' . $part->label()
                . '. End it on ' . FormatUtils::date($last['date'], 'M j') . ' or later.'
            );
        }

        $this->refuseEmptyDefault($rate, $part, self::dayAfter($lastDay));

        $part->effective_to = $lastDay;
        if (!$part->save()) {
            throw new LedgerException('The part could not be ended.');
        }

        TaxActivityLog::recordFor(
            $rate,
            TaxActivityLog::ACTION_PART_ENDED,
            $part->label() . ' ends on ' . FormatUtils::date($lastDay),
            ['part_id' => (int) $part->id, 'last_day' => $lastDay],
            $actorId
        );

        $this->afterPartsChanged($rate, $part->agency());
    }

    /** An unused part only: one a journal line names is history. */
    public function removePart(TaxRateComponent $part, int $actorId): void
    {
        $rate  = $this->rateOf($part);
        $label = $part->label();

        if ($part->isUsed()) {
            throw new LedgerException('Posted invoices use ' . $label . ', so it stays. End it instead.');
        }

        $this->refuseEmptyDefault($rate, $part, current_time('Y-m-d'));

        $agency = $part->agency();
        if (!$this->parts->hardDelete((int) $part->id)) {
            throw new LedgerException('The part could not be removed.');
        }

        TaxActivityLog::recordFor($rate, TaxActivityLog::ACTION_PART_REMOVED, 'Removed ' . $label . ' from ' . $rate->displayTitle(), [], $actorId);

        $this->afterPartsChanged($rate, $agency);
    }

    // -- The percentage

    /** Each live rate's cached percent as of today; syncBillingRate() when the default's moved. */
    public function refreshPercents(): void
    {
        foreach ($this->rates->findLive() as $rate) {
            $this->refreshPercent($rate, false);
        }

        $this->syncBillingRate();
    }

    /** Core's tax_rate setting takes the default rate's percent of today. */
    public function syncBillingRate(): void
    {
        $default = $this->rates->findDefault();
        if (!$default instanceof TaxRate) {
            return;
        }

        $percent = $default->percentOn(current_time('Y-m-d'));
        $stored  = Percent::normalise(Settings::string(SettingKeys::TAX_RATE, '0')) ?? '';

        if ($stored === $percent) {
            return;
        }

        Settings::set(SettingKeys::TAX_RATE, Percent::plain($percent));
        Log::debug('[af] the Billing percentage follows ' . $default->ref . ' at ' . Percent::label($percent));
    }

    // -- Not assigned

    /**
     * Reposts each invoice whose live entry holds tax on the parent
     * account, inside the wall-clock budget; counts assigned, left
     * and why. An invoice whose rate still does not resolve is left
     * as it is.
     */
    public function assign(int $actorId, ?float $deadline = null): AssignResult
    {
        $result = new AssignResult();
        $source = Apps::provider(BillingSource::class);

        // Nothing has posted before Books is live, so nothing waits
        // to be assigned (modules/setup.md 5, The hold).
        if (!BooksSetup::isLive() || !$source instanceof BillingSource) {
            return $result;
        }

        $deadline ??= microtime(true) + self::BUDGET_SECONDS;
        $parent     = (int) $this->chart->systemAccount(SystemAccounts::TAX_PAYABLE)->id;
        $splitter   = new TaxSplitter();
        $poster     = new LedgerPoster();
        $took       = [];

        foreach ((new LedgerQuery())->unassignedTax($parent) as $row) {
            if ($row['source_type'] !== Posting::SOURCE_INVOICE) {
                continue;
            }
            if (microtime(true) >= $deadline) {
                $result->more = true;
                break;
            }

            $reference = $row['reference'] !== '' ? $row['reference'] : $row['entry_reference'];
            $snapshot  = $source->snapshot(Posting::SOURCE_INVOICE, $row['source_id']);
            if ($snapshot === null) {
                $result->left[] = ['reference' => $reference, 'reason' => 'The invoice is no longer in the CRM'];
                continue;
            }

            $split = $splitter->forInvoice($snapshot);
            if ($split->shares() === []) {
                $result->left[] = ['reference' => $reference, 'reason' => self::firstReason($split)];
                continue;
            }

            if ($poster->repost(Posting::SOURCE_INVOICE, $row['source_id']) !== LedgerPoster::POSTED) {
                $result->left[] = ['reference' => $reference, 'reason' => 'The ledger did not post it again. Check Posting issues on the Accounting page'];
                continue;
            }

            $result->assigned++;
            foreach ($split->groups as $group) {
                if ($group->isAssigned() && $group->rateId !== null) {
                    $took[$group->rateId] ??= ['references' => [], 'tax' => Money::ofMinor(0, $group->tax->currency()), 'agencies' => []];
                    $took[$group->rateId]['references'][] = $reference;
                    $took[$group->rateId]['tax']          = $took[$group->rateId]['tax']->plus($group->tax);
                    $took[$group->rateId]['agencies']     = array_values(array_unique(array_merge($took[$group->rateId]['agencies'], $this->agenciesOf($group))));
                }
            }
            if (!$split->isFullyAssigned()) {
                $result->left[] = ['reference' => $reference, 'reason' => self::firstReason($split)];
            }
        }

        // One row a rate: how many invoices it took, which, how much
        // tax moved and to which agencies, so the trail answers what
        // an Assign did without the journal open beside it.
        $ledger = new LedgerQuery();
        foreach ($took as $rateId => $moved) {
            $rate = TaxRate::find((int) $rateId);
            if (!$rate instanceof TaxRate) {
                continue;
            }

            $count = count($moved['references']);
            $named = array_slice($moved['references'], 0, 5);
            $rest  = $count - count($named);

            TaxActivityLog::recordFor(
                $rate,
                TaxActivityLog::ACTION_ASSIGNED,
                $count . ($count === 1 ? ' invoice' : ' invoices') . ' assigned to ' . $rate->displayTitle()
                    . ': ' . $ledger->format($moved['tax']) . ' of tax moved to ' . self::sentenceList($moved['agencies'])
                    . ' (' . implode(', ', $named) . ($rest > 0 ? ' and ' . $rest . ' more' : '') . ')',
                [
                    'count'      => $count,
                    'references' => $moved['references'],
                    'tax'        => $moved['tax']->toDecimal(),
                    'agencies'   => $moved['agencies'],
                ],
                $actorId
            );
        }

        return $result;
    }

    /** The amount on the parent account with no part, the invoices behind it with their percent and reason, the shares Assign leaves. */
    public function unassigned(): Unassigned
    {
        $currency = (new LedgerQuery())->currency();
        $zero     = Money::ofMinor(0, $currency);

        if (!$this->chart->isReady()) {
            return new Unassigned($zero, [], [], $zero, 0);
        }

        $parent   = (int) $this->chart->systemAccount(SystemAccounts::TAX_PAYABLE)->id;
        $source   = Apps::provider(BillingSource::class);
        $splitter = new TaxSplitter();
        $amount   = $zero;
        $other    = $zero;
        $invoices = [];
        $shares   = [];

        foreach ((new LedgerQuery())->unassignedTax($parent) as $row) {
            $net       = $row['credit']->minus($row['debit']);
            $amount    = $amount->plus($net);
            $reference = $row['reference'] !== '' ? $row['reference'] : $row['entry_reference'];

            if ($row['source_type'] === Posting::SOURCE_INVOICE) {
                $snapshot = $source instanceof BillingSource ? $source->snapshot(Posting::SOURCE_INVOICE, $row['source_id']) : null;
                $split    = $snapshot === null ? null : $splitter->forInvoice($snapshot);
                // The percentage is the one no rate explains, or, once a
                // rate does, the one the invoice charged.
                $group    = $split === null ? null : ($split->unassigned()[0] ?? $split->groups[0] ?? null);

                $to = [];
                foreach ($split === null ? [] : $split->groups as $taxed) {
                    $to = array_values(array_unique(array_merge($to, $this->agenciesOf($taxed))));
                }

                $invoices[] = [
                    'id'        => $row['source_id'],
                    'reference' => $reference,
                    'date'      => (string) ($snapshot?->issueDate ?? $row['entry_date']),
                    'percent'   => $group === null ? '' : Percent::label(Percent::twoDecimals($group->percent)),
                    'tax'       => $net,
                    'reason'    => $split === null ? 'The invoice is no longer in the CRM' : self::firstReason($split),
                    'ready'     => $split !== null && $split->shares() !== [],
                    'to'        => $to,
                ];
                continue;
            }

            if (in_array($row['source_type'], [Posting::SOURCE_PAYMENT, Posting::SOURCE_CREDIT_NOTE], true)) {
                $shares[] = [
                    'label'    => ($row['source_type'] === Posting::SOURCE_PAYMENT ? 'Refund on ' : 'Credit ') . $reference,
                    'amount'   => $net->negate(),
                    'entry_id' => $row['entry_id'],
                ];
                continue;
            }

            $other = $other->plus($net);
        }

        return new Unassigned($amount, $invoices, $shares, $other, $parent);
    }

    /**
     * The Not assigned pill's count: the invoices whose live entry
     * holds tax with no part. Zero while no rate was ever made, since
     * nothing can be assigned before sales tax is set up.
     */
    public function unassignedCount(): int
    {
        return $this->rates->countEver() === 0 ? 0 : $this->looseInvoiceCount();
    }

    /**
     * What stands on Sales Tax Payable itself, with no agency: the
     * account's own balance, one sum over the ledger. unassigned()
     * says what is behind it document by document, at a snapshot
     * each and five hundred at most, so a screen that needs the
     * figure alone, before sales tax is set up or on the year-end
     * checklist, reads this.
     */
    public function looseTax(): Money
    {
        $ledger = new LedgerQuery();

        return $this->chart->isReady()
            ? $ledger->balanceOf($this->chart->systemAccount(SystemAccounts::TAX_PAYABLE))
            : Money::ofMinor(0, $ledger->currency());
    }

    /**
     * The invoices whose live entry holds tax with no part, counted
     * from the ledger alone, whether or not a rate exists yet.
     */
    public function looseInvoiceCount(): int
    {
        if (!$this->chart->isReady()) {
            return 0;
        }

        $parent = (int) $this->chart->systemAccount(SystemAccounts::TAX_PAYABLE)->id;
        $count  = 0;
        foreach ((new LedgerQuery())->unassignedTax($parent, self::LOOSE_COUNT_LIMIT) as $row) {
            if ($row['source_type'] === Posting::SOURCE_INVOICE) {
                $count++;
            }
        }

        return $count;
    }

    private static function firstReason(TaxSplit $split): string
    {
        foreach ($split->unassigned() as $group) {
            if ($group->reason !== '') {
                return $group->reason;
            }
        }

        return '';
    }

    /**
     * The agencies a group's tax is paid to, by name, in its parts'
     * order: where Assign will put it, or did.
     *
     * @return list<string>
     */
    private function agenciesOf(TaxGroup $group): array
    {
        $names = [];
        foreach ($group->shares as $share) {
            $partId = (int) $share->componentId;
            if (!isset($this->agencyOfPart[$partId])) {
                $agency = TaxRateComponent::find($partId)?->agency();
                $this->agencyOfPart[$partId] = $agency instanceof TaxAgency ? $agency->displayTitle() : '';
            }
            if ($this->agencyOfPart[$partId] !== '' && !in_array($this->agencyOfPart[$partId], $names, true)) {
                $names[] = $this->agencyOfPart[$partId];
            }
        }

        return $names;
    }

    /** "A", "A and B", "A, B and C". @param list<string> $names */
    public static function sentenceList(array $names): string
    {
        $names = array_values(array_filter($names, static fn(string $name): bool => $name !== ''));
        if (count($names) <= 1) {
            return $names[0] ?? 'its agency';
        }

        $last = array_pop($names);

        return implode(', ', $names) . ' and ' . $last;
    }

    // -- Helpers

    /** The part row, its account copied from the agency: what the poster reads. */
    private function writePart(TaxRate $rate, TaxAgency $agency, string $name, string $percent, string $from, ?string $to, int $sortOrder): TaxRateComponent
    {
        $part                       = new TaxRateComponent();
        $part->rate_id              = (int) $rate->id;
        $part->agency_id            = (int) $agency->id;
        $part->name                 = mb_substr(trim($name), 0, 100);
        $part->percent              = $percent;
        $part->effective_from       = $from;
        $part->effective_to         = $to;
        $part->liability_account_id = $agency->liability_account_id === null ? null : (int) $agency->liability_account_id;
        $part->sort_order           = $sortOrder;

        if (!$part->save()) {
            throw new LedgerException('The part could not be written.');
        }

        return $part;
    }

    /** After any change to a rate's parts: today's sum cached, the agency's periods present, the Billing percentage following the default. */
    private function afterPartsChanged(TaxRate $rate, ?TaxAgency $agency): void
    {
        $this->refreshPercent($rate);

        if ($agency instanceof TaxAgency && !$agency->isArchived()) {
            (new PeriodBuilder())->ensure($agency, current_time('Y-m-d'));
        }
    }

    private function refreshPercent(TaxRate $rate, bool $sync = true): void
    {
        $fresh = TaxRate::find((int) $rate->id);
        if (!$fresh instanceof TaxRate) {
            return;
        }

        $now = $fresh->percentOn(current_time('Y-m-d'));
        if (Percent::compare($now, $fresh->percent()) !== 0) {
            $this->rates->setPercent((int) $fresh->id, $now);
        }

        if ($sync && $fresh->isDefault()) {
            $this->syncBillingRate();
        }
    }

    /**
     * A part, or a correction of one, that would start on or before the
     * latest entry any part of the rate posted is refused, in the
     * sentence changePercentage() uses: the resolver answers the parts
     * in force on an invoice's date, so such a part changed how an
     * invoice already posted split the next time it was mapped, its
     * refunds and credits taken from an agency never credited for it
     * (security pass 5, R2 K6).
     */
    private function refuseBehindUse(TaxRate $rate, string $from): void
    {
        $lines = new JournalLineRepository();
        $last  = null;
        foreach ($rate->parts() as $part) {
            $use = $lines->lastUseOfComponent((int) $part->id);
            if ($use !== null && ($last === null || $use['date'] > $last['date'])) {
                $last = $use;
            }
        }

        if ($last !== null && $from <= $last['date']) {
            throw new LedgerException(
                $last['reference'] . ' of ' . FormatUtils::date($last['date'], 'M j') . ' already uses ' . $rate->displayTitle()
                . '. Start the new part on ' . FormatUtils::date(self::dayAfter($last['date']), 'M j') . ' or later.'
            );
        }
    }

    /** Within one rate, two parts of the same agency and name never overlap. */
    private function refuseOverlap(TaxRate $rate, int $agencyId, string $name, string $from, ?string $to, int $exceptId): void
    {
        foreach ($rate->parts() as $other) {
            if ((int) $other->id === $exceptId || (int) $other->agency_id !== $agencyId || strcasecmp(trim((string) $other->name), $name) !== 0) {
                continue;
            }

            $otherFrom = (string) $other->effective_from;
            $otherTo   = (string) ($other->effective_to ?? '');
            $overlaps  = ($to === null || $otherFrom <= $to) && ($otherTo === '' || $otherTo >= $from);

            if ($overlaps) {
                throw new LedgerException(
                    $rate->displayTitle() . ' already has ' . $other->label() . ' from ' . FormatUtils::date($otherFrom)
                    . '. Use Change percentage on it, or end it first.'
                );
            }
        }
    }

    /** A rate's parts sum to at most 100 on the day a part begins. */
    private function refuseOverHundred(TaxRate $rate, string $percent, string $from, int $exceptId): void
    {
        $others = [];
        foreach ($rate->partsOn($from) as $other) {
            if ((int) $other->id !== $exceptId) {
                $others[] = $other->percent();
            }
        }

        if (Percent::compare(Percent::sum(array_merge($others, [$percent])), '100.0000') > 0) {
            throw new LedgerException("A rate's parts add up to at most 100%.");
        }
    }

    /** The default rate keeps a percentage: its last part in force is not ended or removed while it is the default. */
    private function refuseEmptyDefault(TaxRate $rate, TaxRateComponent $leaving, string $onDay): void
    {
        if (!$rate->isDefault()) {
            return;
        }

        foreach ($rate->partsOn($onDay) as $part) {
            if ((int) $part->id !== (int) $leaving->id) {
                return;
            }
        }

        throw new LedgerException($rate->displayTitle() . ' is the default rate and this is its only percentage. Make another rate the default first.');
    }

    private function rateOf(TaxRateComponent $part): TaxRate
    {
        $rate = $part->rate();
        if (!$rate instanceof TaxRate) {
            throw new LedgerException('The rate this part belongs to is missing.');
        }

        return $rate;
    }

    private function liveAgency(int $agencyId): TaxAgency
    {
        $agency = $agencyId > 0 ? TaxAgency::find($agencyId) : null;
        if (!$agency instanceof TaxAgency || $agency->isArchived()) {
            throw new LedgerException('Choose the agency this tax is paid to.');
        }

        return $agency;
    }

    /** A percentage above 0 and at most 100, as a four-decimal string. */
    private static function percentOrRefuse(string $percent): string
    {
        $normal = Percent::normalise($percent);
        if ($normal === null || Percent::isZero($normal) || Percent::compare($normal, '100.0000') > 0) {
            throw new LedgerException('Enter the percentage as a number above 0, with up to four decimals, like 6 or 8.375.');
        }

        return $normal;
    }

    private static function partNameOrRefuse(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new LedgerException('Give the part a name, like the county or the state.');
        }
        if (mb_strlen($name) > 100) {
            throw new LedgerException('A name is at most 100 characters.');
        }

        return $name;
    }

    private static function dateOrRefuse(string $date, string $what): void
    {
        if (!JournalService::isDate($date)) {
            throw new LedgerException($what . ' is not a calendar date.');
        }
    }

    private static function hold(true|ValidationError $result): void
    {
        if ($result instanceof ValidationError) {
            throw new LedgerException($result->message);
        }
    }

    private static function dayBefore(string $date): string
    {
        return (new \DateTimeImmutable($date))->modify('-1 day')->format('Y-m-d');
    }

    private static function dayAfter(string $date): string
    {
        return (new \DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
    }
}
