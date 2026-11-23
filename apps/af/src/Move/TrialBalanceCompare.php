<?php
// src/Move/TrialBalanceCompare.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Move;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the day a file is as of and is thrown to code, caught
// by the dispatch envelope; none is written into HTML.

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\AccountMapping;
use TSSG\Works\Af\Reports\CashBasis;
use TSSG\Works\Af\Reports\Sums;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\ImportExport\Move\AbstractMoveCard;
use TSSG\Works\ImportExport\Move\Fold;
use TSSG\Works\ImportExport\Move\Move;
use TSSG\Works\ImportExport\Move\Question;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * The Compare a trial balance card of the move from QuickBooks
 * (modules/setup.md 5): a trial balance as of a later month end, read
 * whole through the chart's mappings and set beside what the ledger
 * holds on that day, account by account, on the basis the person
 * names. It is how a business that kept both books for a month sees
 * that Books says what QuickBooks said, before QuickBooks is left
 * behind.
 *
 * It is no list and brings nothing in. Check reads the file and says
 * what it is: the day, the basis it was run on, and the accounts that
 * nothing stands for. A file whose debits and credits do not agree is
 * refused there (TrialBalanceFile::fault()). Compare is the panel's
 * own action (MoveBooksHandler::compare()), which draws the table,
 * differences first, and keeps the day, the basis and the count of
 * its last run (af_move_compare). Nothing else is written. The
 * checklist's last row reads that count beside the lock date.
 *
 * QuickBooks keeps a customer's credit inside its receivable and
 * Books keeps it apart, so on an accrual basis the receivable is
 * compared less Customer Credits. An account of the file that nothing
 * stands for, or one the person skipped, has no Books account to sit
 * beside: each is a row of its own, since its balance is a difference
 * between the two books.
 */
final class TrialBalanceCompare extends AbstractMoveCard
{
    public const LIST = 'compare';

    public const PANEL = 'admin.modules.move.books-move-compare';
    public const TABLE = 'admin.modules.move.partials.move-compare-table';

    /** What QuickBooks calls, on a cash basis, the money customers paid that no invoice has taken. */
    private const UNAPPLIED_NAME = 'unapplied cash payment income';

    // -- The card

    public static function source(): string
    {
        return Move::QUICKBOOKS;
    }

    public static function listKey(): string
    {
        return self::LIST;
    }

    public static function label(): string
    {
        return 'Compare a trial balance';
    }

    public static function order(): int
    {
        return 80;
    }

    public static function walksRows(): bool
    {
        return false;
    }

    public static function whatToExport(): string
    {
        return 'After a month kept in both: in QuickBooks Online, Reports, Trial Balance, with the period ending on that month\'s last day, then Export to Excel. '
            . 'In QuickBooks Desktop: Reports, Accountant & Taxes, Trial Balance, as of that day, then Excel. Run it on the basis you want to compare.';
    }

    public static function guide(): string
    {
        return 'reads a trial balance as of a later month end, through what the Chart of accounts section kept, and sets it beside what Books holds on that day, account by account, on an accrual or a cash basis. '
            . 'It imports nothing: Check says what the file is, and Compare draws the table, the accounts that differ first with both figures and the difference, then how many agree. '
            . 'The receivable is compared less the credits customers hold, since QuickBooks keeps those inside it. An account nothing stands for, or one that was skipped, is a row of its own. '
            . 'Where the site\'s AI account can be asked directly, Explain the differences with AI under the table is one AI request: a note on each account that differs, saying what could explain it and what to open to check it. It changes nothing and keeps nothing, and the figures stay the table\'s. '
            . 'When nothing differs the result says so and leads to the Periods tab, where the lock date is moved to the day before the Books start date and QuickBooks is left behind; the checklist\'s last row ticks when both are true. '
            . 'A trial balance as of the day before the start date belongs in the Opening balances section. '
            . 'A file whose debits and credits do not come to the same figure is refused with both totals and the difference, and nothing is compared. '
            . 'The day a file is as of is read from its title line, or in a Desktop export from the date over its two columns.';
    }

    public static function blocked(): ?string
    {
        return BooksSetup::isLive() ? null : 'Set up Books first.';
    }

    public static function unblock(): array
    {
        return ['label' => 'Set up Books', 'url' => BooksSetup::wizardUrl()];
    }

    public static function panel(): string
    {
        return self::PANEL;
    }

    /** Where the card stands, from what its last comparison kept. */
    public static function standing(): string
    {
        $last = self::last();
        if ($last === []) {
            return '';
        }

        $count = (int) $last['differences'];

        return 'As of ' . FormatUtils::date((string) $last['as_of']) . ': '
            . ($count === 0 ? 'nothing differs' : $count . ($count === 1 ? ' account differs' : ' accounts differ'))
            . ', ' . FormatUtils::date(substr((string) $last['day'], 0, 10));
    }

    /**
     * The last row of the checklist: a comparison that found nothing,
     * and the lock date moved to the day before the Books start date
     * or later, which is QuickBooks left behind.
     */
    public static function checklist(): array
    {
        $last    = self::last();
        $periods = new PeriodService();
        $lock    = $periods->lockDate();
        $day     = $periods->dayBeforeStart();

        return [
            'compare' => [
                'label'    => 'A later trial balance compared with nothing differing, and the lock date moved to the day before your Books start date',
                'complete' => $last !== [] && (int) $last['differences'] === 0 && $lock !== null && $day !== null && $lock >= $day,
                'order'    => 80,
            ],
        ];
    }

    /** @return array{day?: string, as_of?: string, basis?: string, differences?: int} */
    public static function last(): array
    {
        $last = Settings::json(AfSettings::MOVE_COMPARE);

        return isset($last['day'], $last['as_of'], $last['differences']) ? $last : [];
    }

    // -- Columns

    protected static function columns(): array
    {
        return [
            'account' => 'Account',
            'debit'   => 'Debit',
            'credit'  => 'Credit',
        ];
    }

    protected static function expects(): array
    {
        return ['debit', 'credit'];
    }

    /** A trial balance as of a day after the books started is this card's; the one as of the day before is the opening balances'. */
    public static function evidence(array $headers, array $samples, array $above = []): int
    {
        $day  = (new PeriodService())->dayBeforeStart();
        $asOf = TrialBalanceFile::dayAmong($above, $headers);

        return $day !== null && $asOf !== null && $asOf > $day ? 10 : 0;
    }

    // -- The file, read whole

    /**
     * What Check found: what the file is, and why it cannot be
     * compared where it cannot.
     *
     * @return array<string, mixed>
     */
    public function readWhole(string $token, array $state): array
    {
        $file    = TrialBalanceFile::fromState($state);
        $refusal = self::refusal($file);
        $loose   = [];
        $held    = 0;

        if ($refusal === '') {
            $mappings = new AccountMappings();

            foreach ($file->rows() as $row) {
                if ($row['net']->isZero()) {
                    continue;
                }
                $held++;

                $mapping = $mappings->find(self::source(), $row['name']);
                if (!self::isUnapplied($row['name']) && (!$mapping instanceof AccountMapping || (!$mapping->isMapped() && !$mapping->isSkipped()))) {
                    $loose[] = $row['name'];
                }
            }
        }

        return [
            'token'    => $token,
            'refusal'  => $refusal,
            'asOf'     => $file->asOf() !== null ? FormatUtils::date((string) $file->asOf()) : '',
            'basis'    => $file->basis() !== '' ? $file->basis() : AfSettings::BASIS_ACCRUAL,
            'named'    => $file->basis() !== '',
            'accounts' => $held,
            'loose'    => $loose,
        ];
    }

    /** Why a trial balance cannot be compared, '' when it can. */
    private static function refusal(TrialBalanceFile $file): string
    {
        $day  = (string) ((new PeriodService())->dayBeforeStart() ?? '');
        $asOf = $file->asOf();

        if ($asOf === null) {
            return 'This file does not say what day it is as of. Export the trial balance with its title lines.';
        }

        if ($day !== '' && $asOf === $day) {
            return 'This trial balance is as of ' . FormatUtils::date($asOf) . ', the day before your Books start date. That one belongs in the Opening balances section. Compare a later month end.';
        }

        if ($day !== '' && $asOf < $day) {
            return 'This trial balance is as of ' . FormatUtils::date($asOf) . ', before your books started. Compare a month end after ' . FormatUtils::date($day) . '.';
        }

        // One whose two columns disagree would set a figure that is
        // the file's own error beside the books.
        return $file->fault();
    }

    // -- Compare

    /**
     * The comparison, run and kept: the table's rows, and the day,
     * the basis and the count written to af_move_compare, which is
     * all a comparison writes.
     *
     * @param  array<string, mixed> $state the run's state
     * @return array<string, mixed> what the table is drawn with
     * @throws LedgerException with the sentence the person reads
     */
    public static function run(array $state, string $basis): array
    {
        $found = self::compare($state, $basis);

        Settings::set(AfSettings::MOVE_COMPARE, (string) wp_json_encode([
            'day'         => current_time('mysql'),
            'as_of'       => $found['asOfDay'],
            'basis'       => $found['basis'],
            'differences' => count($found['differs']),
            'file'        => (string) ($state['name'] ?? ''),
        ]));

        return $found;
    }

    /**
     * A staged trial balance beside the ledger on its day: each
     * Books account with what the file says of it, what Books holds
     * and the difference, the accounts that differ first. A row also
     * says what kind of account it is and which of the two holds the
     * more, which the table does not draw and the assistant's notes
     * on the differences read (AI\Move\CompareNotes).
     *
     * @param  array<string, mixed> $state the run's state
     * @return array{asOfDay: string, asOf: string, basis: string, basisLabel: string, differs: list<array<string, mixed>>, agrees: list<array<string, mixed>>, periodsUrl: string, lockDay: string, locked: bool}
     * @throws LedgerException
     */
    public static function compare(array $state, string $basis): array
    {
        $file    = TrialBalanceFile::fromState($state);
        $refusal = self::refusal($file);
        if ($refusal !== '') {
            throw new LedgerException($refusal);
        }

        $basis    = $basis === AfSettings::BASIS_CASH ? AfSettings::BASIS_CASH : AfSettings::BASIS_ACCRUAL;
        $asOf     = (string) $file->asOf();
        $currency = AfSettings::currency();
        $zero     = Money::ofMinor(0, $currency);
        $accounts = new AccountRepository();
        $mappings = new AccountMappings();

        // On an accrual basis the credits customers hold sit with the
        // receivable, where the other product keeps them.
        $receivable = (int) ($accounts->findBySystemKey(SystemAccounts::AR)?->id ?? 0);
        $credits    = (int) ($accounts->findBySystemKey(SystemAccounts::CUSTOMER_CREDITS)?->id ?? 0);
        $folds      = $basis === AfSettings::BASIS_ACCRUAL && $receivable > 0 && $credits > 0;
        $place      = static fn(int $id): int => $folds && $id === $credits ? $receivable : $id;

        $ours   = [];
        $folded = false;
        foreach (($basis === AfSettings::BASIS_CASH ? new CashBasis() : new LedgerQuery())->balances($asOf) as $id => $net) {
            $folded          = $folded || ($folds && (int) $id === $credits);
            $ours[$place((int) $id)] = ($ours[$place((int) $id)] ?? $zero)->plus($net);
        }

        $theirs = [];
        $loose  = [];
        foreach ($file->rows() as $row) {
            $net = $row['net'];
            if ($net->isZero()) {
                continue;
            }

            if ($basis === AfSettings::BASIS_CASH && self::isUnapplied($row['name'])) {
                $theirs[Sums::UNAPPLIED] = ($theirs[Sums::UNAPPLIED] ?? $zero)->plus($net);
                continue;
            }

            $mapping = $mappings->find(self::source(), $row['name']);
            $account = $mapping instanceof AccountMapping ? $mapping->account() : null;

            if (!$account instanceof Account) {
                $loose[] = [
                    'name' => $row['name'],
                    'net'  => $net,
                    'why'  => $mapping instanceof AccountMapping && $mapping->isSkipped()
                        ? 'You skipped this account' . (($mapping->reason ?? '') !== '' ? ': ' . $mapping->reason : '') . '.'
                        : 'Not set against your chart. Set it in the Chart of accounts section.',
                ];
                continue;
            }

            $id          = $place((int) $account->id);
            $folded      = $folded || ($folds && (int) $account->id === $credits);
            $theirs[$id] = ($theirs[$id] ?? $zero)->plus($net);
        }

        $differs = [];
        $agrees  = [];

        foreach (array_keys($theirs + $ours) as $id) {
            $said    = $theirs[$id] ?? $zero;
            $held    = $ours[$id] ?? $zero;
            $apart   = $said->minus($held);
            $account = $id === Sums::UNAPPLIED ? null : $accounts->find((int) $id);

            if ($said->isZero() && $held->isZero()) {
                continue;
            }

            // Each figure on the side the account normally carries, a
            // contra account's turned over, as the opening grid has it.
            $credit = $id === Sums::UNAPPLIED
                || ($account instanceof Account && $account->hasDebitBalance() === $account->isContra());
            $side   = static fn(Money $net): Money => $credit ? $net->negate() : $net;
            $row    = [
                'account'    => match (true) {
                    $id === Sums::UNAPPLIED     => 'Deposits and credits not yet applied',
                    $account instanceof Account => $account->displayTitle(),
                    default                     => 'An account that is no longer on the chart',
                },
                'note'       => $folded && $id === $receivable ? 'Less the credits customers hold, which QuickBooks keeps inside it.' : '',
                'file'       => self::shown($side($said)),
                'books'      => self::shown($side($held)),
                'difference' => self::shown($side($apart)),
                'size'       => abs($apart->minor()),
                'kind'       => $account instanceof Account ? Account::typeNounFor((string) $account->type) . ', ' . $account->subtypeLabel() : '',
                'over'       => $side($apart)->isNegative() ? 'books' : 'quickbooks',
            ];

            if ($apart->isZero()) {
                $agrees[] = $row;
            } else {
                $differs[] = $row;
            }
        }

        // An account of the file that no Books account stands for.
        foreach ($loose as $row) {
            $differs[] = [
                'account'    => $row['name'],
                'note'       => $row['why'],
                'file'       => self::shown($row['net']->isNegative() ? $row['net']->negate() : $row['net']) . ($row['net']->isNegative() ? ' credit' : ' debit'),
                'books'      => '',
                'difference' => self::shown($row['net']->isNegative() ? $row['net']->negate() : $row['net']),
                'size'       => abs($row['net']->minor()),
                'kind'       => '',
                'over'       => 'quickbooks',
            ];
        }

        usort($differs, static fn(array $a, array $b): int => $b['size'] <=> $a['size']);
        usort($agrees, static fn(array $a, array $b): int => strcasecmp($a['account'], $b['account']));

        $periods = new PeriodService();
        $day     = (string) ($periods->dayBeforeStart() ?? '');
        $lock    = $periods->lockDate();

        return [
            'asOfDay'    => $asOf,
            'asOf'       => FormatUtils::date($asOf),
            'basis'      => $basis,
            'basisLabel' => $basis === AfSettings::BASIS_CASH ? 'a cash basis' : 'an accrual basis',
            'differs'    => $differs,
            'agrees'     => $agrees,
            'periodsUrl' => admin_url('admin.php?page=tssg-accounting&tab=periods'),
            'lockDay'    => $day !== '' ? FormatUtils::date($day) : '',
            'locked'     => $lock !== null && $day !== '' && $lock >= $day,
        ];
    }

    private static function isUnapplied(string $name): bool
    {
        return Fold::name($name) === self::UNAPPLIED_NAME;
    }

    private static function shown(Money $money): string
    {
        return FormatUtils::currency($money->toDecimal(), AfSettings::currency());
    }

    // -- A card that walks no rows asks none of the loop's questions

    protected function nameOf(array $fields): string
    {
        return '';
    }

    protected function existing(array $fields): AbstractModel|Question|null
    {
        return null;
    }

    protected function create(array $fields, array &$warnings): ?AbstractModel
    {
        return null;
    }

    protected function fill(AbstractModel $record, array $fields, array &$warnings): bool
    {
        return false;
    }
}
