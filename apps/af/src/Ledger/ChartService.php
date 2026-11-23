<?php
// src/Ledger/ChartService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the account, figure or code it is about and is thrown to
// code, caught by the dispatch envelope or logged; none is written into
// HTML.

use TSSG\Works\Af\Data\ChartPresets\GeneralSmallBusiness;
use TSSG\Works\Af\Data\ChartPresets\ScheduleC;
use TSSG\Works\Af\Data\ScheduleCLines;
use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Database\Transaction;
use TSSG\Works\Repository\ActivityLogRepository;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\ValidationError;

/**
 * The chart of accounts (modules/ledger.md 5). applyPreset() creates
 * the sixteen system accounts and the preset's named accounts, less
 * the named ones the wizard's Chart step left out and under the names
 * it gave them (modules/setup.md 5). Run with neither it is idempotent
 * by system_key and by name within type; with names changed it is not,
 * so Setup\SetupService::createChart() is its one caller and refuses
 * once a chart exists. systemAccount() is how every posting rule finds
 * an account, by key and never by name, and it throws while there is
 * no chart. isReady() says only that the chart exists; whether Books
 * posts is Setup\BooksSetup::isLive(). archive() refuses a system account and an
 * account the live chart still needs (refuseWhileInUse()); nothing
 * deletes one.
 */
final class ChartService
{
    public const PRESET_SCHEDULE_C = 'schedule_c';
    public const PRESET_GENERAL    = 'general';

    /** The starting charts as the screens and the activity log name them (NAVIGATION.md 5). */
    public const PRESET_LABELS = [
        self::PRESET_SCHEDULE_C => 'Schedule C',
        self::PRESET_GENERAL    => 'General small business',
    ];

    private AccountRepository $accounts;

    /** @var array<string, Account> */
    private array $byKey = [];

    public function __construct()
    {
        $this->accounts = new AccountRepository();
    }

    // -- Setup

    /** True once the chart exists: the receivable account is the first every posting needs. */
    public function isReady(): bool
    {
        return $this->accounts->findBySystemKey(SystemAccounts::AR) instanceof Account;
    }

    /**
     * The starting chart. $leaveOut names the preset's own accounts
     * not to make and $names gives a preset name the name to make it
     * under; neither reaches a system account, which is always made
     * as SystemAccounts names it. A parent is kept while one of its
     * sub-accounts is, whatever was left out. Two accounts of one
     * name among what would be made are refused before anything is
     * written, since the chart holds one live account to a name.
     *
     * @param list<string>          $leaveOut preset account names
     * @param array<string, string> $names    preset account name => the name to create it under
     */
    public function applyPreset(string $preset, ?int $actorId = null, array $leaveOut = [], array $names = []): void
    {
        $taxLines = match ($preset) {
            self::PRESET_SCHEDULE_C => ScheduleC::systemTaxLines(),
            self::PRESET_GENERAL    => GeneralSmallBusiness::systemTaxLines(),
            default                 => null,
        };
        if ($taxLines === null) {
            Log::debug('[af] unknown chart preset ' . $preset);
            throw new LedgerException("That starting chart isn't one Books offers.");
        }

        $named = $this->presetAccounts($preset, $leaveOut, $names);

        Transaction::run(function () use ($preset, $taxLines, $named, $actorId): void {
            $created = 0;

            foreach (SystemAccounts::all() as $key => $row) {
                if ($this->accounts->findBySystemKey($key) instanceof Account) {
                    continue;
                }
                $this->create($row['name'], $row['type'], $row['subtype'], $key, $row['contra'], $taxLines[$key] ?? null, null);
                $created++;
            }

            foreach ($named as $row) {
                if ($this->accounts->findByName($row['name'], $row['type']) instanceof Account) {
                    continue;
                }
                $parent = $row['parent'] === null ? null : $this->accounts->findByName($row['parent'], $row['type']);
                $this->create($row['name'], $row['type'], $row['subtype'], null, false, $row['tax_line'], $parent?->id ? (int) $parent->id : null);
                $created++;
            }

            // Vehicle Expenses is the mileage account under whatever
            // name the person gave it.
            $vehicle = 'Vehicle Expenses';
            foreach ($named as $row) {
                if ($row['preset'] === $vehicle) {
                    $vehicle = $row['name'];
                }
            }

            $this->byKey = [];
            $this->ensureMileageAccount($vehicle);

            // The basis the reports open on follows the chart, once:
            // Cash for Schedule C, Accrual for the general chart
            // (modules/reports.md 13). A choice already made stands.
            if (Settings::string(AfSettings::REPORT_BASIS, '') === '') {
                Settings::set(AfSettings::REPORT_BASIS, $preset === self::PRESET_SCHEDULE_C ? AfSettings::BASIS_CASH : AfSettings::BASIS_ACCRUAL);
            }

            LedgerActivityLog::recordFor(
                $this->systemAccount(SystemAccounts::AR),
                LedgerActivityLog::ACTION_PRESET_APPLIED,
                'Starting chart applied: ' . self::PRESET_LABELS[$preset] . ', ' . $created . ($created === 1 ? ' account' : ' accounts'),
                ['preset' => $preset, 'created' => $created],
                $actorId
            );
        });
    }

    /**
     * The preset's own accounts as the Chart step lists them, in the
     * order they are made, each under its preset name: what the step
     * ticks, renames and leaves out.
     *
     * @return list<array{name: string, type: string, subtype: string, tax_line: ?string, parent: ?string}>
     */
    public static function presetRows(string $preset): array
    {
        return match ($preset) {
            self::PRESET_SCHEDULE_C => ScheduleC::accounts(),
            self::PRESET_GENERAL    => GeneralSmallBusiness::accounts(),
            default                 => [],
        };
    }

    /**
     * The preset's accounts to make: the ones left out gone, but for
     * a parent a kept sub-account hangs under, and each under the
     * name given for it, a parent's new name carried to its
     * sub-accounts. Refuses a name that is blank or too long, and a
     * name two of the accounts to be made would share, the system
     * accounts among them.
     *
     * @param  list<string>          $leaveOut
     * @param  array<string, string> $names
     * @return list<array{name: string, preset: string, type: string, subtype: string, tax_line: ?string, parent: ?string}> preset is the name the starting chart gives the account
     */
    private function presetAccounts(string $preset, array $leaveOut, array $names): array
    {
        $rows = self::presetRows($preset);
        $out  = array_fill_keys(array_map('strval', $leaveOut), true);

        $parents = [];
        foreach ($rows as $row) {
            if ($row['parent'] !== null && !isset($out[$row['name']])) {
                $parents[$row['parent']] = true;
            }
        }

        $taken = [];
        foreach (SystemAccounts::all() as $row) {
            $taken[mb_strtolower($row['name'])] = $row['name'];
        }

        $rename = static function (string $name) use ($names): string {
            return trim((string) ($names[$name] ?? $name));
        };

        $made = [];
        foreach ($rows as $row) {
            if (isset($out[$row['name']]) && !isset($parents[$row['name']])) {
                continue;
            }

            $name = $rename($row['name']);
            if ($name === '') {
                throw new LedgerException('Give ' . $row['name'] . ' a name, or leave it out of the chart.');
            }
            if (mb_strlen($name) > 255) {
                throw new LedgerException('An account name runs to 255 characters.');
            }

            $key = mb_strtolower($name);
            if (isset($taken[$key])) {
                Log::debug('[af] refused: the starting chart would make two accounts named ' . $name);
                throw new LedgerException('Two accounts would be named ' . $taken[$key] . '. Give each its own name.');
            }
            $taken[$key] = $name;

            $row['preset'] = $row['name'];
            $row['parent'] = $row['parent'] === null ? null : $rename($row['parent']);
            $row['name']   = $name;
            $made[]        = $row;
        }

        return $made;
    }

    /**
     * The starting chart that was applied, read from the one place
     * it is kept, the meta of the preset_applied activity row on
     * Accounts Receivable; null before any was, and for a row that
     * names none of the presets. The newest row answers.
     */
    public function appliedPreset(): ?string
    {
        $receivable = $this->accounts->findBySystemKey(SystemAccounts::AR);
        if (!$receivable instanceof Account) {
            return null;
        }

        $preset = null;
        foreach ((new ActivityLogRepository([Account::class], LedgerActivityLog::class))->findForModel(Account::class, (int) $receivable->id) as $row) {
            if ((string) $row->action !== LedgerActivityLog::ACTION_PRESET_APPLIED) {
                continue;
            }
            $named = (string) ($row->meta()['preset'] ?? '');
            if (isset(self::PRESET_LABELS[$named])) {
                $preset ??= $named;
            }
        }

        return $preset;
    }

    /**
     * The chart's Vehicle Expenses account becomes the mileage account
     * while none is set (modules/expenses.md 13): when a preset is
     * applied, and the first time a trip maps on a chart applied before
     * this seeding existed (DocumentMapper::mileageAccount()); a chart
     * without one leaves the setting for the Accounting tab.
     */
    public function ensureMileageAccount(string $name = 'Vehicle Expenses'): void
    {
        if (Settings::string(AfSettings::MILEAGE_ACCOUNT_ID, '') !== '') {
            return;
        }

        $vehicle = $this->accounts->findByName($name, Account::TYPE_EXPENSE);
        if ($vehicle instanceof Account && !$vehicle->isArchived()) {
            Settings::set(AfSettings::MILEAGE_ACCOUNT_ID, (string) $vehicle->id);
        }
    }

    // -- Lookups

    /** A system account by its key (LEDGER.md 1.2); throws while setup has not run. */
    public function systemAccount(string $key): Account
    {
        if (!isset($this->byKey[$key])) {
            $account = $this->accounts->findBySystemKey($key);
            if (!$account instanceof Account) {
                Log::debug('[af] system account ' . $key . ' is missing; the chart has not been set up');
                throw new LedgerException('The chart of accounts has not been set up.');
            }
            $this->byKey[$key] = $account;
        }

        return $this->byKey[$key];
    }

    /** The account free-text and unmapped lines post to: the setting, else Sales. */
    public function defaultIncomeAccount(): Account
    {
        $id = Settings::int(SettingKeys::AF_DEFAULT_INCOME_ACCOUNT_ID, 0);
        if ($id > 0) {
            $account = $this->accounts->find($id);
            if ($account instanceof Account && !$account->isArchived() && $account->type === Account::TYPE_INCOME) {
                return $account;
            }
        }

        return $this->systemAccount(SystemAccounts::SALES);
    }

    /**
     * The tax_payable sub-account of an agency, created on first ask
     * under the parent with the agency's name; the Taxes module keeps
     * the link on its component rows.
     */
    public function agencyAccount(int $agencyId, string $name): Account
    {
        $parent = $this->systemAccount(SystemAccounts::TAX_PAYABLE);

        foreach ($this->accounts->findChildren((int) $parent->id) as $child) {
            if ((string) $child->name === $name) {
                return $child;
            }
        }

        Log::debug('[af] creating the tax payable sub-account for agency ' . $agencyId);

        return $this->create($name, Account::TYPE_LIABILITY, 'tax_payable', null, false, null, (int) $parent->id);
    }

    // -- Archiving

    public function archive(Account $account, int $actorId): void
    {
        if ($account->isSystem()) {
            Log::debug('[af] refused: archiving the system account ' . $account->system_key);
            throw new LedgerException('A system account cannot be archived.');
        }
        if ($account->isArchived()) {
            return;
        }

        $this->refuseWhileInUse($account);

        $account->archived_at = current_time('mysql');
        if (!$account->save()) {
            throw new LedgerException('The account could not be archived.');
        }

        LedgerActivityLog::recordFor($account, LedgerActivityLog::ACTION_ACCOUNT_ARCHIVED, 'Archived ' . $account->name, [], $actorId);
    }

    public function restore(Account $account, int $actorId): void
    {
        if (!$account->isArchived()) {
            return;
        }

        // An archived account keeps its name without holding it, so
        // another may have taken it since.
        if ($this->accounts->findLiveByName((string) $account->name, (int) $account->id) instanceof Account) {
            throw new LedgerException('Another account is now named ' . $account->name . '. Rename that one first, then restore this one.');
        }

        $account->archived_at = null;
        if (!$account->save()) {
            throw new LedgerException('The account could not be restored.');
        }

        LedgerActivityLog::recordFor($account, LedgerActivityLog::ACTION_ACCOUNT_RESTORED, 'Restored ' . $account->name, [], $actorId);
    }

    /**
     * An account archives only once the live chart no longer needs it:
     * the figure the chart shows is zero (the balance, or this fiscal
     * year for an income, cost or expense account, since a closed year
     * already sits in Retained Earnings), no live sub-account hangs
     * under it, and the Accounting settings do not name it the
     * default income account. An emptied account that had a real
     * opening balance archives: the opening entry carries its figure
     * forward (PeriodService::postOpeningBalances()).
     */
    private function refuseWhileInUse(Account $account): void
    {
        $query  = new LedgerQuery();
        $figure = $query->chartFigureOf($account);
        if (!$figure->isZero()) {
            Log::debug('[af] refused: archiving account ' . (int) $account->id . ', which carries a chart figure');
            throw new LedgerException($account->name . ' carries ' . $query->format($figure) . ($account->isProfitAndLoss() ? ' this year' : '') . '. Move it to another account with a journal entry, then archive it.');
        }

        foreach ($this->accounts->findChildren((int) $account->id) as $child) {
            if (!$child->isArchived()) {
                throw new LedgerException($account->name . ' has live sub-accounts. Archive them or move them under another account first.');
            }
        }

        if (Settings::int(SettingKeys::AF_DEFAULT_INCOME_ACCOUNT_ID, 0) === (int) $account->id) {
            throw new LedgerException($account->name . ' is the default income account in the Accounting settings. Choose another there first.');
        }
    }

    // -- Writing

    /**
     * The quick-add modal's account (modules/ledger.md 4): named, so
     * it joins the chart at once, and logged as the person's; the
     * account page's drafts log their creation on promotion instead.
     * A code another account holds is refused, and so is a name a
     * live account carries, as the page's autosave refuses them
     * (Account::validateCode(), validateName()).
     *
     * The move's Chart of accounts card passes two things more
     * (modules/setup.md 5): the account this one sits under, which
     * must pass the account page's own rule (a live account of the
     * same type with no parent of its own), and the Schedule C line
     * the person confirmed for it.
     */
    public function createAccount(string $name, string $type, string $subtype, ?string $code, int $actorId, ?int $parentId = null, ?string $taxLine = null): Account
    {
        $holder = $code === null ? null : $this->accounts->findByCode($code);
        if ($holder instanceof Account) {
            throw new LedgerException(Account::codeTakenMessage(trim($code), $holder));
        }

        $holder = $this->accounts->findLiveByName($name);
        if ($holder instanceof Account) {
            throw new LedgerException(Account::nameTakenMessage($holder));
        }

        if ($parentId !== null && $parentId > 0) {
            $probe       = new Account();
            $probe->type = $type;
            $fits        = $probe->validateParentId($parentId);
            if ($fits instanceof ValidationError) {
                throw new LedgerException($fits->message);
            }
        }

        $taxLine = $taxLine === null ? null : trim($taxLine);
        if ($taxLine !== null && $taxLine !== '' && !isset(ScheduleCLines::all()[$taxLine])) {
            throw new LedgerException('That is not a line of Schedule C.');
        }

        $account = $this->create($name, $type, $subtype, null, false, $taxLine !== '' ? $taxLine : null, $parentId !== null && $parentId > 0 ? $parentId : null, $code);

        LedgerActivityLog::recordFor(
            $account,
            LedgerActivityLog::ACTION_ACCOUNT_CREATED,
            'Created ' . $account->name . ' (' . Account::typeLabelFor($type) . ')',
            [],
            $actorId
        );

        return $account;
    }

    /**
     * A name no live account carries: the one asked for, else that
     * name with the first number that is free, "Checking 2". For an
     * account made where nobody is there to be told its name is
     * taken: the ledger account behind a bank row whose nickname the
     * chart already uses for something else.
     */
    public function freeName(string $name): string
    {
        $name = trim($name);
        $free = $name;

        for ($number = 2; $number < 100 && $this->accounts->findLiveByName($free) instanceof Account; $number++) {
            $free = $name . ' ' . $number;
        }

        return $free;
    }

    private function create(string $name, string $type, string $subtype, ?string $systemKey, bool $contra, ?string $taxLine, ?int $parentId, ?string $code = null): Account
    {
        $account             = new Account();
        $account->name       = $name;
        $account->code       = $code;
        $account->type       = $type;
        $account->subtype    = $subtype;
        $account->system_key = $systemKey;
        $account->is_contra  = $contra ? 1 : 0;
        $account->tax_line   = $taxLine;
        $account->parent_id  = $parentId;

        if (!$account->save()) {
            Log::debug('[af] the account ' . $name . ' could not be written');
            throw new LedgerException('An account could not be written.');
        }

        return $account;
    }
}
