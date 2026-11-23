<?php
// src/Reports/CashBasis.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Ledger\OpenItems;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Repository\ClientAliasRepository;
use TSSG\Works\Utils\Money;

/**
 * The same journal read as income counts when it is paid (LEDGER.md
 * 7; modules/reports.md 5, the nine rules). Nothing is stored and no
 * query lives here: the view is arithmetic over what LedgerQuery and
 * OpenItems answer, so one set of sums serves the profit and loss,
 * the balance sheet, the trial balance, the breakdowns and the tax
 * report on this basis.
 *
 * A line reads as it was posted unless a document stands between it
 * and the money (rule 1). A receivable or payable line that names a
 * document reads nothing itself (rule 2). The other lines of the
 * entry that stands for a document, what it earned or cost, read on
 * the day of each settlement instead, in the share settled so far of
 * what the entry booked, on each line's own account and dimensions
 * (rule 3). The shares are worked out on the total settled to date
 * and a day reads the difference from the day before, so a document
 * settled in full has counted every line to the cent in whatever
 * order it was paid. A balance one document carries of another
 * settles that other in the same share on the same day (rule 4). A
 * settlement made inside the document's own entry against Customer
 * Deposits or Customer Credits, which is a deposit applied to its
 * final invoice, counts on the entry's day (rule 5). A line that
 * names no document, a settlement beyond what was booked and a
 * settlement of a document nothing stands for read as posted on the
 * open account (rule 6). Customer Deposits and Customer Credits read
 * as income under Sums::UNAPPLIED, the line Deposits and credits not
 * yet applied (rule 7). An opening receivable's equity line reads on
 * the default income account, and an opening payable's on the cost
 * lines of its bill, which its entry does not hold: a bill from
 * before the Books start date counts each category in the share paid,
 * on the day it is paid (rule 8). The entries a document's
 * earlier revisions posted, and their reversals, read nothing (rule
 * 9).
 *
 * Every rule replaces lines with shares that sum to the same amount,
 * so the view balances as the journal does. Where an entry does not
 * fit a rule (what it booked for its document is nothing or less, or
 * its lines do not sum to what it booked) the whole entry reads as
 * posted, which balances too.
 *
 * A window asks only the documents it touches. A balance asks only
 * the documents a day leaves unfinished: every other document has
 * counted its lines in full by then, and OpenItems::ownTotals() sums
 * those in one query. An opening bill is never among the finished:
 * its entry's one line stands for several, so it is read through its
 * timeline whatever has settled it.
 */
final class CashBasis implements Sums
{
    /** How many links of a chain of carried balances are followed, as the CRM follows them. */
    private const CHAIN_LIMIT = 60;

    private LedgerQuery $ledger;
    private OpenItems $items;
    private string $currency;

    /** @var array<string, array<string, mixed>> the documents read so far, by side and key */
    private array $docs = [];

    /** @var array<string, array{lines: list<array<int, int|string>>, derived: array<string, list<array{0: string, 1: int, 2: int}>>, posted: bool}> */
    private array $timelines = [];

    /** @var ?list<array{account_id: int, opening: bool, net: int}> */
    private ?array $ownTotals = null;

    /** @var ?array<int, string> account id => type, the chart read once */
    private ?array $types = null;

    /** @var ?array<int, true> Customer Deposits and Customer Credits */
    private ?array $unapplied = null;

    /** @var ?array<int, int> merged client => the client that survives it */
    private ?array $survivors = null;

    private int $equityAccount = 0;
    private int $incomeAccount = 0;
    private int $retainedAccount = 0;

    public function __construct(?LedgerQuery $ledger = null, ?OpenItems $items = null)
    {
        $this->ledger   = $ledger ?? new LedgerQuery();
        $this->items    = $items ?? new OpenItems();
        $this->currency = $this->ledger->currency();
    }

    // -- Sums

    public function movement(string $from, string $to, array $by = [], array $where = []): array
    {
        $by = array_values(array_intersect(Sums::BY, $by));

        // The account and its type are read after Customer Deposits
        // and Customer Credits have become the one income line, so
        // neither narrows the query.
        $sqlWhere = array_diff_key($where, ['account' => true, 'types' => true]);
        $sums     = [];

        foreach ($this->ledger->movementOutsideDocuments($from, $to, $by, $sqlWhere) as $row) {
            $row['account_id'] = $this->viewAccount((int) $row['account_id'], false);
            if ($this->passesAccount((int) $row['account_id'], $where)) {
                $this->add($sums, $row, $by, $row['net']->minor());
            }
        }

        $keys = [];
        foreach (OpenItems::SIDES as $side) {
            foreach ($this->items->active($side, $from, $to) as $key) {
                $keys[$side][$key] = true;
            }
        }
        $keys = $this->withCarried($keys);

        $kind = (string) ($where['kind'] ?? '');
        if ($kind === '' || $kind === 'posting') {
            foreach ($keys as $side => $sideKeys) {
                foreach (array_keys($sideKeys) as $key) {
                    foreach ($this->timeline($side, $key)['lines'] as $line) {
                        if ($line[0] < $from || $line[0] > $to || !$this->passes($line, $where)) {
                            continue;
                        }
                        $this->add($sums, $this->lineRow($line), $by, (int) $line[7]);
                    }
                }
            }
        }

        $out = [];
        foreach ($sums as $entry) {
            if ($entry['minor'] !== 0) {
                $minor = $entry['minor'];
                unset($entry['minor']);
                $out[] = $entry + ['net' => Money::ofMinor($minor, $this->currency)];
            }
        }

        return $out;
    }

    public function balances(string $asOf): array
    {
        $periods     = new PeriodService();
        [$yearStart] = $periods->fiscalYearBounds($periods->fiscalYearOf($asOf));
        $before      = (new \DateTimeImmutable($yearStart))->modify('-1 day')->format('Y-m-d');

        $now   = $this->cumulative($asOf);
        $then  = $this->cumulative($before);
        $out   = [];
        $prior = 0;

        foreach (array_keys($now + $then) as $accountId) {
            $total = $now[$accountId] ?? 0;
            if ($this->isProfitAndLoss($accountId)) {
                $earlier = $then[$accountId] ?? 0;
                $prior  += $earlier;
                $total  -= $earlier;
            }
            if ($total !== 0) {
                $out[$accountId] = $total;
            }
        }

        // What every earlier year made goes to Retained Earnings, as
        // the accrual answer puts it there.
        $this->readChart();
        if ($prior !== 0 && $this->retainedAccount > 0) {
            $out[$this->retainedAccount] = ($out[$this->retainedAccount] ?? 0) + $prior;
            if ($out[$this->retainedAccount] === 0) {
                unset($out[$this->retainedAccount]);
            }
        }

        return array_map(fn(int $minor): Money => Money::ofMinor($minor, $this->currency), $out);
    }

    /**
     * What the view reads on Accounts Receivable and Accounts Payable
     * at the end of a day, which a statement on this basis names in a
     * note (rule 6): lines that name no document, and money paid
     * beyond what a document asked.
     *
     * @return array{receivable: Money, payable: Money} each on its own side
     */
    public function openBalances(string $asOf): array
    {
        $sums       = $this->cumulative($asOf);
        $receivable = $sums[$this->items->accountId(OpenItems::RECEIVABLE)] ?? 0;
        $payable    = $sums[$this->items->accountId(OpenItems::PAYABLE)] ?? 0;

        return [
            'receivable' => Money::ofMinor($receivable, $this->currency),
            'payable'    => Money::ofMinor(-$payable, $this->currency),
        ];
    }

    // -- Everything through a day

    /**
     * Debits less credits by account over everything the view reads
     * through a day, no fiscal year applied. Lines outside documents
     * as posted; every document's own lines in full; then, for the
     * documents the day leaves unfinished, those lines taken back out
     * and what the view reads of each through the day put in.
     *
     * @return array<int, int> account id => minor units
     */
    private function cumulative(string $through): array
    {
        $sums = [];

        foreach ($this->ledger->movementOutsideDocuments(null, $through) as $row) {
            $accountId        = $this->viewAccount((int) $row['account_id'], false);
            $sums[$accountId] = ($sums[$accountId] ?? 0) + $row['net']->minor();
        }

        $this->ownTotals ??= $this->items->ownTotals();
        foreach ($this->ownTotals as $row) {
            $accountId        = $this->viewAccount($row['account_id'], $row['opening']);
            $sums[$accountId] = ($sums[$accountId] ?? 0) + $row['net'];
        }

        foreach (OpenItems::SIDES as $side) {
            $positions = $this->items->unsettled($side, $through);
            $this->load($side, array_keys($positions), $positions);

            foreach (array_keys($positions) as $key) {
                $doc = $this->docs[$side . '|' . $key];

                // What ownTotals() counted in full comes back out; an
                // opening bill was never in it.
                foreach ($doc['counted'] ? $doc['lines'] : [] as $line) {
                    if ($line['target'] === null) {
                        $accountId        = $this->viewAccount($line['account_id'], $doc['income']);
                        $sums[$accountId] = ($sums[$accountId] ?? 0) - $line['net'];
                    }
                }
                foreach ($this->timeline($side, $key)['lines'] as $line) {
                    if ($line[0] <= $through) {
                        $sums[(int) $line[1]] = ($sums[(int) $line[1]] ?? 0) + (int) $line[7];
                    }
                }
            }
        }

        return array_filter($sums, static fn(int $minor): bool => $minor !== 0);
    }

    // -- Documents

    /**
     * The documents asked for with every document they carry a
     * balance of, link by link: when a carrying invoice is paid in a
     * window, the invoice it carries counts in that window too.
     *
     * @param  array<string, array<string, true>> $keys side => keys
     * @return array<string, array<string, true>>
     */
    private function withCarried(array $keys): array
    {
        foreach (OpenItems::SIDES as $side) {
            $wave = array_keys($keys[$side] ?? []);

            for ($hop = 0; $hop < self::CHAIN_LIMIT && $wave !== []; $hop++) {
                $this->load($side, $wave);

                $next = [];
                foreach ($wave as $key) {
                    foreach ($this->docs[$side . '|' . $key]['lines'] as $line) {
                        if ($line['target'] !== null && !isset($keys[$side][$line['target']])) {
                            $keys[$side][$line['target']] = true;
                            $next[$line['target']]         = true;
                        }
                    }
                }
                $wave = array_keys($next);
            }
        }

        return $keys;
    }

    /**
     * Read the documents given that have not been read yet: where
     * each stands, the other lines of its standing entry, what
     * settled it on every day there is, and the documents that carry
     * a balance of it, which are read too, link by link.
     *
     * @param list<string>                        $keys
     * @param array<string, array<string, mixed>> $positions the positions already in hand
     */
    private function load(string $side, array $keys, array $positions = []): void
    {
        $wave = array_values(array_filter(array_unique($keys), fn(string $key): bool => !isset($this->docs[$side . '|' . $key])));

        for ($hop = 0; $hop <= self::CHAIN_LIMIT && $wave !== []; $hop++) {
            $missing     = array_values(array_filter($wave, static fn(string $key): bool => !isset($positions[$key])));
            $positions  += $missing === [] ? [] : $this->items->positions($side, $missing);
            $settlements = $this->items->settlements($side, $wave);
            $carriers    = $this->items->carriers($side, $wave);

            $entryIds = [];
            foreach ($wave as $key) {
                if (($positions[$key]['entry_id'] ?? null) !== null) {
                    $entryIds[] = (int) $positions[$key]['entry_id'];
                }
            }
            $entryLines = $this->items->entryLines($entryIds);
            $open       = $this->items->accountId($side);
            $next       = [];

            // The bills from before the Books start date among them:
            // each reads on its own cost lines (rule 8).
            $bills = [];
            foreach ($wave as $key) {
                if ($side === OpenItems::PAYABLE && ($positions[$key]['opening'] ?? false)) {
                    $bills[$key] = (int) substr($key, strlen(Posting::SOURCE_BILL) + 1);
                }
            }
            $costs = $bills === [] ? [] : $this->items->openingBillLines(array_values($bills));

            foreach ($wave as $key) {
                $position = $positions[$key] ?? ['booked' => 0, 'in_entry' => 0, 'entry_id' => null, 'entry_date' => null, 'opening' => false, 'party' => 0, 'carried' => false];
                $lines    = [];

                foreach ($entryLines[(int) ($position['entry_id'] ?? 0)] ?? [] as $line) {
                    $named = $line['account_id'] === $open && $line['doc_id'] > 0 ? OpenItems::key($line['doc_type'], $line['doc_id']) : null;
                    if ($named === $key) {
                        continue;
                    }
                    $lines[] = $line + ['target' => $named];
                }

                // An opening bill's cost lines stand where its entry's
                // equity line does, while they sum to what the entry
                // booked. A bill edited since its entry posted keeps
                // the entry's own line until the change posts.
                $bill = $costs[$bills[$key] ?? 0] ?? [];
                if ($bill !== [] && array_sum(array_column($bill, 'net')) === $position['booked']) {
                    $lines = array_map(static fn(array $line): array => $line + ['target' => null], $bill);
                }

                $this->docs[$side . '|' . $key] = $position + [
                    'lines'    => $lines,
                    'events'   => $settlements[$key] ?? [],
                    'carriers' => $carriers[$key] ?? [],
                    // income: the opening's equity line reads as income, a receivable's alone.
                    'income'   => $position['opening'] && $side === OpenItems::RECEIVABLE,
                    // counted: ownTotals() holds the document's lines, which is every document but an opening bill.
                    'counted'  => !isset($bills[$key]),
                ];

                foreach ($carriers[$key] ?? [] as $carrier) {
                    if (!isset($this->docs[$side . '|' . $carrier[0]])) {
                        $next[$carrier[0]] = true;
                    }
                }
            }

            $wave = array_values(array_filter(array_keys($next), fn(string $key): bool => !isset($this->docs[$side . '|' . $key])));
        }
    }

    /**
     * What the view reads of one document, as dated lines, and what
     * it settles of the documents it carries. A line is [date,
     * account, client, job, item, vendor, tax part, minor units,
     * title];
     * the account is already the view's own. posted says the
     * document's entry reads as it was posted, no rule fitting it,
     * which is the one case where a balance it carries is settled on
     * its own day; a document that fits the rules settles what it
     * carries only as it is settled itself, and not at all while
     * nobody has paid it.
     *
     * @return array{lines: list<array<int, int|string>>, derived: array<string, list<array{0: string, 1: int, 2: int}>>, posted: bool}
     */
    private function timeline(string $side, string $key, int $depth = 0): array
    {
        $memo = $side . '|' . $key;
        if (isset($this->timelines[$memo])) {
            return $this->timelines[$memo];
        }
        if (!isset($this->docs[$memo])) {
            $this->load($side, [$key]);
        }

        // A carrier asks the document it carries only through its own
        // lines, never back, so a loop in the rows cannot recurse: a
        // document met again inside its own chain reads as posted.
        $this->timelines[$memo] = ['lines' => [], 'derived' => [], 'posted' => true];

        $doc    = $this->docs[$memo];
        $sigma  = $side === OpenItems::RECEIVABLE ? 1 : -1;
        $open   = $this->items->accountId($side);
        $out    = [];
        $events = $doc['events'];
        $base   = 0;
        $earned = [];
        $posted = $doc['entry_id'] === null;

        if ($doc['entry_id'] !== null) {
            $base   = $doc['booked'] - $doc['in_entry'];
            $earned = $doc['lines'];
            $date   = (string) $doc['entry_date'];

            // Rule 5: the document's own entry settled part of it
            // against Customer Deposits or Customer Credits.
            if ($doc['in_entry'] !== 0) {
                $aside = array_filter($earned, fn(array $line): bool => $line['target'] === null && $this->isUnapplied($line['account_id']));
                if ($aside !== [] && $sigma * array_sum(array_column($aside, 'net')) === $doc['in_entry']) {
                    foreach ($aside as $line) {
                        $out[] = $this->emit($date, $line, $line['net'], $doc['income']);
                    }
                    $earned   = array_values(array_diff_key($earned, $aside));
                    $base     = $doc['booked'];
                    $events[] = [$date, $doc['in_entry'], $doc['party']];
                }
            }

            // An entry no rule fits reads as it was posted: its other
            // lines on their day, and what it left on the open account.
            $worth = -$sigma * array_sum(array_column($earned, 'net'));
            if ($base <= 0 || $worth !== $base) {
                foreach ($earned as $line) {
                    if ($line['target'] === null) {
                        $out[] = $this->emit($date, $line, $line['net'], $doc['income']);
                    }
                }
                $left = $sigma * ($doc['booked'] - $doc['in_entry']);
                if ($left !== 0) {
                    $out[] = $this->openLine($side, $date, $open, $doc['party'], $left);
                }
                $base   = 0;
                $earned = [];
                $posted = true;
            }
        }

        // The balances other documents carry of this one settle it as
        // each of them is settled, and not before: a carrier nobody
        // has paid settles nothing, or the carried invoice would read
        // as income with no money behind it. A carrier that reads as
        // posted settles it on its own day.
        foreach ($doc['carriers'] as [$carrierKey, $carrierDate, $carrierAmount, $carrierParty]) {
            $carrier = $depth < self::CHAIN_LIMIT ? $this->timeline($side, $carrierKey, $depth + 1) : null;
            if ($carrier === null || $carrier['posted']) {
                $events[] = [$carrierDate, $carrierAmount, $carrierParty];
                continue;
            }
            foreach ($carrier['derived'][$key] ?? [] as $event) {
                $events[] = $event;
            }
        }

        $byDay = [];
        foreach ($events as [$date, $amount, $party]) {
            $byDay[$date] ??= [0, $party];
            $byDay[$date][0] += $amount;
            $byDay[$date][1]  = $party;
        }
        ksort($byDay);

        $weights = array_map(static fn(array $line): int => -$sigma * $line['net'], $earned);
        $counted = array_fill(0, count($earned), 0);
        $settled = 0;
        $reached = 0;
        $beyond  = 0;
        $derived = [];

        foreach ($byDay as $date => [$amount, $party]) {
            $date     = (string) $date;
            $settled += $amount;
            $reach    = max(0, min($settled, $base));
            $excess   = $settled - $reach;

            if ($reach !== $reached) {
                $shares = $this->shares($weights, $reach, $base);
                foreach ($earned as $index => $line) {
                    $delta = $shares[$index] - $counted[$index];
                    if ($delta === 0) {
                        continue;
                    }
                    if ($line['target'] !== null) {
                        $derived[$line['target']][] = [$date, $delta, $party];
                    } else {
                        $out[] = $this->emit($date, $line, -$sigma * $delta, $doc['income']);
                    }
                }
                $counted = $shares;
                $reached = $reach;
            }

            if ($excess !== $beyond) {
                $out[]  = $this->openLine($side, $date, $open, $party, -$sigma * ($excess - $beyond));
                $beyond = $excess;
            }
        }

        return $this->timelines[$memo] = ['lines' => $out, 'derived' => $derived, 'posted' => $posted];
    }

    /**
     * What each line has counted once $reach of $base is settled, the
     * shares summing to $reach exactly. Lines that run against the
     * rest (a discount among the sales) take their own share, so the
     * lines that run with the document count that much more.
     *
     * @param  list<int> $weights each line's amount on the side the document earns on; they sum to $base
     * @return list<int>
     */
    private function shares(array $weights, int $reach, int $base): array
    {
        if ($reach === 0 || $weights === []) {
            return array_fill(0, count($weights), 0);
        }
        if ($reach === $base) {
            return $weights;
        }

        $with    = array_filter($weights, static fn(int $weight): bool => $weight > 0);
        $against = array_map('abs', array_filter($weights, static fn(int $weight): bool => $weight < 0));
        $taken   = 0;
        $shares  = array_fill(0, count($weights), 0);

        if ($against !== []) {
            $taken = Money::ofMinor(array_sum($against), $this->currency)->allocate(['settled' => $reach, 'open' => $base - $reach])['settled']->minor();
            if ($taken > 0) {
                foreach (Money::ofMinor($taken, $this->currency)->allocate($against) as $index => $share) {
                    $shares[$index] = -$share->minor();
                }
            }
        }
        if ($with !== []) {
            foreach (Money::ofMinor($reach + $taken, $this->currency)->allocate($with) as $index => $share) {
                $shares[$index] = $share->minor();
            }
        }

        return $shares;
    }

    /** One of a document's own lines as the view reads it: its account as the view names it, its own dimensions. */
    private function emit(string $date, array $line, int $minor, bool $opening): array
    {
        return [$date, $this->viewAccount($line['account_id'], $opening), $line['client'], $line['job'], $line['item'], $line['vendor'], $line['tax_part'], $minor, (string) ($line['title'] ?? '')];
    }

    /** A line on the open account, under the client or vendor it concerns. */
    private function openLine(string $side, string $date, int $open, int $party, int $minor): array
    {
        return $side === OpenItems::RECEIVABLE
            ? [$date, $open, $party, 0, 0, 0, 0, $minor, '']
            : [$date, $open, 0, 0, 0, $party, 0, $minor, ''];
    }

    // -- The view's accounts

    /**
     * The account a line reads on: Customer Deposits and Customer
     * Credits as Sums::UNAPPLIED (rule 7), an opening receivable's
     * Opening Balance Equity as the default income account (rule 8),
     * every other account as itself.
     */
    private function viewAccount(int $accountId, bool $opening): int
    {
        $this->readChart();

        if (isset($this->unapplied[$accountId])) {
            return Sums::UNAPPLIED;
        }
        if ($opening && $accountId === $this->equityAccount && $this->incomeAccount > 0) {
            return $this->incomeAccount;
        }

        return $accountId;
    }

    private function isUnapplied(int $accountId): bool
    {
        $this->readChart();

        return isset($this->unapplied[$accountId]);
    }

    private function isProfitAndLoss(int $accountId): bool
    {
        $this->readChart();

        return $accountId === Sums::UNAPPLIED || in_array($this->types[$accountId] ?? '', Account::PROFIT_AND_LOSS_TYPES, true);
    }

    /** The chart, read once: each account's type and the four accounts the rules name. */
    private function readChart(): void
    {
        if ($this->types !== null) {
            return;
        }

        $this->types     = [];
        $this->unapplied = [];
        $accounts        = new AccountRepository();

        foreach ($accounts->findPromoted() as $account) {
            $this->types[(int) $account->id] = (string) $account->type;
            $key                             = (string) ($account->system_key ?? '');

            if ($key === SystemAccounts::CUSTOMER_DEPOSITS || $key === SystemAccounts::CUSTOMER_CREDITS) {
                $this->unapplied[(int) $account->id] = true;
            } elseif ($key === SystemAccounts::OPENING_EQUITY) {
                $this->equityAccount = (int) $account->id;
            } elseif ($key === SystemAccounts::RETAINED_EARNINGS) {
                $this->retainedAccount = (int) $account->id;
            }
        }

        $chart = new ChartService();
        if ($chart->isReady()) {
            $this->incomeAccount = (int) $chart->defaultIncomeAccount()->id;
        }
    }

    // -- Filters and grouping

    /** @param array<string, mixed> $where */
    private function passesAccount(int $accountId, array $where): bool
    {
        $accounts = array_map('intval', (array) ($where['account'] ?? []));
        if (array_key_exists('account', $where) && !in_array($accountId, $accounts, true)) {
            return false;
        }

        $types = array_map('strval', (array) ($where['types'] ?? []));
        if ($types !== []) {
            $this->readChart();
            $type = $accountId === Sums::UNAPPLIED ? Account::TYPE_INCOME : ($this->types[$accountId] ?? '');
            if (!in_array($type, $types, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, int|string> $line
     * @param array<string, mixed>   $where
     */
    private function passes(array $line, array $where): bool
    {
        if (!$this->passesAccount((int) $line[1], $where)) {
            return false;
        }

        $client = (int) ($where['client'] ?? 0);
        if ($client > 0 && $this->survivor((int) $line[2]) !== $this->survivor($client)) {
            return false;
        }

        foreach (['job' => 3, 'item' => 4, 'vendor' => 5] as $name => $index) {
            $id = (int) ($where[$name] ?? 0);
            if ($id > 0 && (int) $line[$index] !== $id) {
                return false;
            }
        }

        return true;
    }

    /** @param array<int, int|string> $line */
    private function lineRow(array $line): array
    {
        return [
            'account_id' => (int) $line[1],
            'client'     => (int) $line[2],
            'job'        => (int) $line[3],
            'item'       => (int) $line[4],
            'vendor'     => (int) $line[5],
            'tax_part'   => (int) $line[6],
            'month'      => substr((string) $line[0], 0, 7),
            'title'      => (string) ($line[8] ?? ''),
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $sums
     * @param array<string, mixed>                $row
     * @param list<string>                        $by
     */
    private function add(array &$sums, array $row, array $by, int $minor): void
    {
        $entry = ['account_id' => (int) $row['account_id']];
        foreach ($by as $dimension) {
            if (in_array($dimension, Sums::TEXT, true)) {
                $entry[$dimension] = (string) ($row[$dimension] ?? '');
                continue;
            }
            $value             = (int) ($row[$dimension] ?? 0);
            $entry[$dimension] = $dimension === 'client' ? $this->survivor($value) : $value;
        }

        $key = implode('|', $entry);
        if (isset($sums[$key])) {
            $sums[$key]['minor'] += $minor;
        } else {
            $sums[$key] = $entry + ['minor' => $minor];
        }
    }

    private function survivor(int $clientId): int
    {
        $this->survivors ??= (new ClientAliasRepository())->survivors();

        return $this->survivors[$clientId] ?? $clientId;
    }
}
