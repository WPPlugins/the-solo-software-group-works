<?php
// src/Move/QuickBooksAccounts.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Move;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Data\ScheduleCLines;
use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Ledger\ChartService;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\AccountMapping;
use TSSG\Works\Af\Model\BankAccount;
use TSSG\Works\Af\Model\LedgerActivityLog;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Af\Setup\SetupService;
use TSSG\Works\ImportExport\Move\AbstractMoveCard;
use TSSG\Works\ImportExport\Move\Cells;
use TSSG\Works\ImportExport\Move\Fold;
use TSSG\Works\ImportExport\Move\Move;
use TSSG\Works\ImportExport\Move\Question;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\ImportLink;
use TSSG\Works\Repository\ActivityLogRepository;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Log;

/**
 * The Chart of accounts card of the move from QuickBooks
 * (modules/setup.md 5): the account list, or the ACCNT list of a
 * Desktop file, set against the Books chart a row an account.
 *
 * Each QuickBooks account is one of three things in Books: an
 * account Books has, a new account, or nothing, skipped. Code fills
 * what it can first, in this order: what a person decided before; an
 * account of Books' own by the row's type and detail type (Accounts
 * Receivable is never a second one); a live account of exactly the
 * same name; and for the rest a new account under the type and
 * subtype of QUICKBOOKS_MIGRATION.md 3.1's map. Check draws that as
 * a table the person changes, and Import makes the new accounts
 * and keeps every row. A row says who decided it: nothing where it
 * stands as code proposed it, Your choice where the person changed
 * it on the table, and the assistant where it suggested.
 *
 * Its record is tssg_af_account_mappings and not core's links, since
 * a mapping is also a decision a person edits: the four link methods
 * answer from Move\AccountMappings, and a row changed on the table
 * is saved as it is changed (MoveBooksHandler). A row saved that way
 * is a decision and no account brought in yet: it is the row's link
 * only once a run has kept it, so the run that keeps it counts the
 * row as matched, as the check before it did. Two QuickBooks
 * accounts may stand for one Books account, so no account is ever
 * taken by a row. An account with a balance is skipped only with a
 * reason typed. "Parent:Child" becomes a sub-account one level down,
 * and a deeper one hangs under the top parent with the names between
 * kept in its own. On the Schedule C chart a new account is offered
 * the line its kind usually reports on, for the person to confirm,
 * and where Books holds exactly one account of that kind on that
 * line the row says so and offers it: never chosen for the person,
 * since two accounts a business kept apart stay apart unless they
 * say otherwise.
 *
 * It needs the chart and nothing else, so the wizard opens it inside
 * its Chart step before Books is finished. Once a run has ended the
 * items brought in earlier take their income accounts through the
 * mappings (ItemAccountReplay).
 */
final class QuickBooksAccounts extends AbstractMoveCard
{
    public const LIST = 'accounts';

    /** What the In Books choice of a row may say beside an account's id. */
    public const CHOICE_NEW  = 'new';
    public const CHOICE_SKIP = 'skip';

    /**
     * What a row's origin reads on the screen while the row stands as
     * code proposed it. The row sends its proposal back as its answer,
     * so Import does what Check drew; the mark keeps that answer
     * from reading as a choice somebody made.
     */
    private const AS_PROPOSED = 'proposed';

    private const PANEL = 'admin.modules.move.books-move-mapping';

    /** Why a row reads as it does, for the line under its choice. */
    private const WHY = [
        'mapped' => 'As you decided before.',
        'chosen' => 'Your choice.',
        'said'   => 'Suggested by the assistant. Change it if it is wrong.',
        'system' => 'Books keeps one account for this, so it is never added twice.',
        'name'   => 'Books has an account of this name.',
        'type'   => '',
        'hidden' => 'Inactive in QuickBooks with nothing in it.',
    ];

    private ?AccountMappings $mappings = null;

    private ?AccountRepository $accounts = null;

    /** @var array<string, array<string, mixed>> row key => what the row was decided to be, worked out once */
    private array $decided = [];

    /** When the card last ran, '' for never; read once a chunk. */
    private ?string $ranAt = null;

    /** @var array<string, Account[]> type => its live accounts, read once a chunk for onSameLine() */
    private array $ofType = [];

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
        return 'Chart of accounts';
    }

    public static function order(): int
    {
        return 10;
    }

    public static function iifList(): string
    {
        return 'ACCNT';
    }

    public static function whatToExport(): string
    {
        return 'In QuickBooks Online: Settings, Export data, Lists, with Chart of Accounts ticked; or Transactions, Chart of accounts, Run report, then Export. '
            . 'In QuickBooks Desktop: File, Utilities, Export, Lists to IIF Files, with Chart of Accounts ticked.';
    }

    public static function guide(): string
    {
        return 'reads the account list, or the account list of a Desktop IIF file, and sets each QuickBooks account against the Books chart: an account Books has, a new account, or Skip. '
            . 'Code fills what it can first: Accounts Receivable, Accounts Payable and the other accounts Books keeps one of are matched by type and never added twice, an account of exactly the same name is matched, and the rest are offered as new accounts of the matching kind. '
            . 'Check draws the table and each row has Change; two QuickBooks accounts may share one Books account, an account with a balance is skipped only with a reason typed, and a sub-account ("Utilities:Gas") comes in one level under its parent. '
            . 'On the Schedule C chart a new account says so where Books already holds exactly one account of its kind on the same line ("Books has Vehicle Expenses on that line"), with Use to set the row against it; nothing is folded into another account unless the person presses Use or changes the row. '
            . 'Done on a changed row saves it and checks the file again, so the counts above the table are what Import will do; Import waits while a row holds a change Done has not kept. A row reads Your choice only where the person changed it, and a row they set against an account Books had counts as matched. '
            . 'The balances the table shows are QuickBooks\' own and nothing is posted from it: opening balances are posted from the Opening balances section. '
            . 'Where the site\'s AI account can be asked directly, the table also shows Suggest matches with AI: one AI request reads the rows still set to New account and suggests, for each it can place, an account Books has, another kind of new account, or Skip for a placeholder with no balance. Each row it changes says Suggested by the assistant, can still be changed, and is kept only by Import. '
            . 'Import makes the new accounts and keeps every row, so the Opening balances and Compare sections read a trial balance through it and an item imported earlier takes its income account from it. '
            . 'It needs only the chart, so it also opens inside the Books setup wizard, on the Chart step.';
    }

    /** The chart is all it needs: the wizard opens it before Books is finished. */
    public static function blocked(): ?string
    {
        return (new ChartService())->isReady() ? null : 'Create the chart of accounts first.';
    }

    public static function unblock(): array
    {
        return ['label' => 'Set up Books', 'url' => BooksSetup::wizardUrl('chart')];
    }

    public static function reminders(): array
    {
        return [
            'reconcile' => 'Reconcile every account in QuickBooks through the day before your Books start date.',
            'export'    => 'Export the lists, and the trial balance and both aging details as of that day.',
        ];
    }

    public static function panel(): string
    {
        return self::PANEL;
    }

    public static function resultView(): string
    {
        return self::PANEL;
    }

    /** The mapping table shows every match, with Change beside it: the page lists none of its own. */
    public static function listsMatches(): bool
    {
        return false;
    }

    /** A row that waits says what it waits for in the table, where its editor opens: the page lists none of its own. */
    public static function listsWaiting(): bool
    {
        return false;
    }

    /** Where the card stands, from the mappings: its record is no import link. */
    public static function standing(): string
    {
        $mapped  = 0;
        $skipped = 0;
        $last    = '';

        foreach ((new AccountMappings())->all(static::source()) as $row) {
            if ($row->isSkipped()) {
                $skipped++;
            } elseif ($row->isMapped()) {
                $mapped++;
            } else {
                continue;
            }
            $last = max($last, (string) ($row->updated_at ?? ''));
        }

        if ($mapped + $skipped === 0 || self::lastRun() === null) {
            return '';
        }

        return implode(', ', array_filter([
            $mapped . ($mapped === 1 ? ' account set' : ' accounts set'),
            $skipped > 0 ? $skipped . ' skipped' : '',
            $last !== '' ? FormatUtils::date(substr($last, 0, 10)) : '',
        ]));
    }

    public static function checklist(): array
    {
        return [
            'start'    => ['label' => 'A Books start date set', 'complete' => (new PeriodService())->booksStartDate() !== null, 'order' => 10],
            'accounts' => ['label' => 'Chart of accounts imported', 'complete' => self::standing() !== '', 'order' => 20],
        ];
    }

    /**
     * The day the card last ran, from the one place a run is kept:
     * the move_ran row it logs on Accounts Receivable. A row saved
     * from the table before any run is a decision on record, and no
     * chart brought in.
     */
    public static function lastRun(): ?string
    {
        $receivable = (new AccountRepository())->findBySystemKey(SystemAccounts::AR);
        if (!$receivable instanceof Account) {
            return null;
        }

        foreach ((new ActivityLogRepository([Account::class], LedgerActivityLog::class))->findForModel(Account::class, (int) $receivable->id) as $row) {
            if ((string) $row->action === LedgerActivityLog::ACTION_MOVE_RAN && (string) ($row->meta()['card'] ?? '') === self::LIST) {
                return (string) $row->created_at;
            }
        }

        return null;
    }

    // -- What the table is drawn with

    /**
     * The mapping table after a check and after a run: a row a
     * QuickBooks account with what it is in Books, the choices a
     * person may make in its place, how many rows still wait for an
     * answer, and how many code left as New account, which is what
     * the assistant may be asked about where the build carries it.
     */
    public static function panelData(array $run): array
    {
        $rows     = [];
        $waiting  = 0;
        $fresh    = 0;
        $balances = false;

        foreach ($run['notes'] as $note) {
            if (($note['kind'] ?? '') !== 'account') {
                continue;
            }
            $waiting += ($note['need'] ?? '') !== '' ? 1 : 0;
            $fresh   += ($note['books'] ?? '') === self::CHOICE_NEW && ($note['outcome'] ?? '') !== self::ALREADY ? 1 : 0;
            $balances = $balances || ($note['balance'] ?? '') !== '';
            $rows[]   = $note + ['summary' => self::summary($note)];
        }

        $scheduleC = (new ChartService())->appliedPreset() === ChartService::PRESET_SCHEDULE_C;
        $state     = (array) ($run['state'] ?? []);

        return [
            'pass'      => (string) ($state['pass'] ?? self::PASS_CHECK),
            'token'     => (string) ($run['token'] ?? ''),
            'rows'      => $rows,
            'waiting'   => $waiting,
            'fresh'     => $fresh,
            'balances'  => $balances,
            'scheduleC' => $scheduleC,
            'accounts'  => self::accountOptions(),
            'kinds'     => self::kindOptions(),
            'lines'     => $scheduleC ? self::lineOptions() : [],
        ];
    }

    public static function resultData(array $run): array
    {
        return self::panelData($run);
    }

    /**
     * What a row is in Books, in a line: the account it stands for,
     * the new account it becomes, or that it is skipped. books-move.js
     * writes the same line when a person changes a row.
     */
    private static function summary(array $row): string
    {
        $books = (string) ($row['books'] ?? '');

        if ($books === self::CHOICE_SKIP) {
            return ($row['reason'] ?? '') !== '' ? 'Skipped: ' . $row['reason'] : 'Skipped';
        }

        if ($books !== self::CHOICE_NEW) {
            return (string) ($row['account'] ?? '');
        }

        if (($row['outcome'] ?? '') === self::BROUGHT && ($row['account'] ?? '') !== '') {
            return 'Added as ' . $row['account'];
        }

        if (($row['kindLabel'] ?? '') === '') {
            return 'New account';
        }

        return 'New account: ' . $row['kindLabel']
            . (($row['under'] ?? '') !== '' ? ', under ' . $row['under'] : '')
            . (($row['line'] ?? '') !== '' ? ', Schedule C line ' . $row['line'] : '');
    }

    /**
     * The live chart, type by type, for the In Books choice. The
     * chart holds one live account to a name, but accounts made
     * before that rule may read alike: each of those is told apart by
     * its number, else its kind, else the order it was made in.
     *
     * @return list<array{label: string, accounts: list<array{id: int, name: string}>}>
     */
    public static function accountOptions(): array
    {
        $live = array_values(array_filter(
            (new AccountRepository())->chartOrder(),
            static fn(array $row): bool => !$row['account']->isArchived()
        ));
        $alike = array_count_values(array_map(
            static fn(array $row): string => mb_strtolower($row['account']->displayTitle()),
            $live
        ));

        $groups = [];
        $told   = [];

        foreach ($live as $row) {
            $account = $row['account'];
            $name    = $account->displayTitle();

            if ($alike[mb_strtolower($name)] > 1) {
                $code  = trim((string) ($account->code ?? ''));
                $name .= ' (' . ($code !== '' ? $code : Account::subtypeLabelFor((string) $account->subtype)) . ')';

                $told[$name] = ($told[$name] ?? 0) + 1;
                if ($told[$name] > 1) {
                    $name .= ' ' . $told[$name];
                }
            }

            $type                        = (string) $account->type;
            $groups[$type]['label']      = Account::TYPE_LABELS[$type] ?? $type;
            $groups[$type]['accounts'][] = [
                'id'   => (int) $account->id,
                'name' => ($row['depth'] > 0 ? '- ' : '') . $name,
            ];
        }

        return array_values($groups);
    }

    /**
     * The kinds a new account may be, "type:subtype" => label, type by
     * type. The subtypes that are one account each (Accounts
     * Receivable, Undeposited funds) are left out: a new account is
     * never one of Books' own.
     *
     * @return list<array{label: string, kinds: array<string, string>}>
     */
    public static function kindOptions(): array
    {
        $own = array_flip(array_column(SystemAccounts::all(), 'subtype'));
        unset($own['sales'], $own['other_income'], $own['equity'], $own['expense']);

        $groups = [];
        foreach (Account::SUBTYPES as $type => $subtypes) {
            $kinds = [];
            foreach ($subtypes as $subtype) {
                if (!isset($own[$subtype])) {
                    $kinds[$type . ':' . $subtype] = Account::subtypeLabelFor($subtype);
                }
            }
            if ($kinds !== []) {
                $groups[] = ['label' => Account::TYPE_LABELS[$type], 'kinds' => $kinds];
            }
        }

        return $groups;
    }

    /** @return array<string, string> Schedule C line => "Line 8, Advertising" */
    public static function lineOptions(): array
    {
        $out = [];
        foreach (ScheduleCLines::all() as $line => $row) {
            $out[(string) $line] = 'Line ' . $line . ', ' . $row['label'];
        }

        return $out;
    }

    // -- Columns

    protected static function columns(): array
    {
        return [
            'name'        => 'Account',
            'type'        => 'Type',
            'detail'      => 'Detail Type',
            'description' => 'Description',
            'balance'     => 'Balance',
            'code'        => 'Number',
            'hidden'      => 'Inactive',
        ];
    }

    /** QuickBooks Online's column names, then the Desktop list file's. */
    protected static function synonyms(): array
    {
        return [
            'name'               => 'name',
            'full name'          => 'name',
            'account name'       => 'name',
            'account type'       => 'type',
            'accnttype'          => 'type',
            'detail type'        => 'detail',
            'desc'               => 'description',
            'total balance'      => 'balance',
            'quickbooks balance' => 'balance',
            'balance total'      => 'balance',
            'obamount'           => 'balance',
            'accnum'             => 'code',
            'account number'     => 'code',
            'acct'               => 'code',
            'hidden'             => 'hidden',
        ];
    }

    protected static function expects(): array
    {
        return ['name', 'type'];
    }

    /**
     * QuickBooks titles an account's number "Account #", which folds
     * to the same word as the column that holds its name. The number's
     * header is told apart by its mark before the columns are read.
     */
    public static function mapHeaders(array $headers): array
    {
        return parent::mapHeaders(array_map(
            static fn($header): string => preg_match('/^\s*(account|acct)\.?\s*(#|no\.?|num\.?|number)\s*$/i', (string) $header) === 1
                ? 'Number'
                : (string) $header,
            $headers
        ));
    }

    public function normalize(string $key, string $raw): array
    {
        if ($key === 'balance') {
            return ['value' => trim($raw) === '' ? '' : (Cells::amount($raw) ?? ''), 'warning' => null];
        }

        if ($key === 'hidden') {
            return ['value' => Cells::yes($raw) === true ? '1' : '', 'warning' => null];
        }

        return parent::normalize($key, $raw);
    }

    // -- A row

    protected function nameOf(array $fields): string
    {
        return trim((string) ($fields['name'] ?? ''));
    }

    /** Two QuickBooks accounts may stand for one Books account. */
    protected function taken(AbstractModel $record): bool
    {
        return false;
    }

    /**
     * A row the person skips, or one skipped before and not chosen
     * otherwise. One with a balance waits for its reason in needs().
     */
    protected function leaves(array $fields, ?ImportLink $link): ?array
    {
        $decided = $this->decide($fields);

        if ($decided['choice'] !== self::CHOICE_SKIP || $this->skipWaits($fields, $decided)) {
            return null;
        }

        return [
            'record'  => new AccountMapping(),
            'reason'  => $decided['reason'] !== '' ? 'Skipped: ' . $decided['reason'] : 'Skipped',
            'carried' => $this->about($fields) + ['reason' => $decided['reason'], 'origin' => $decided['origin']],
        ];
    }

    protected function needs(array $fields): ?string
    {
        $decided = $this->decide($fields);

        if ($decided['choice'] === self::CHOICE_SKIP && $this->skipWaits($fields, $decided)) {
            return 'It has a balance of ' . $this->balanceLabel($fields) . ' in QuickBooks. Say why it is skipped, or set it against an account';
        }

        if ($decided['choice'] === self::CHOICE_NEW && $decided['type'] === '') {
            $type = trim((string) ($fields['type'] ?? ''));

            return ($type === '' ? 'The file gives this account no type' : 'Books has no kind of account for "' . $type . '"')
                . '. Choose what kind this one is, or skip it';
        }

        return null;
    }

    protected function existing(array $fields): AbstractModel|Question|null
    {
        $decided = $this->decide($fields);

        return $decided['choice'] === 'map' ? $decided['account'] : null;
    }

    /** The new account: a paying account for a bank or a card, a sub-account under its parent where the chart takes one. */
    protected function create(array $fields, array &$warnings): ?AbstractModel
    {
        $decided = $this->decide($fields);
        $actor   = (int) get_current_user_id();
        $name    = $this->nameOf($fields);
        $chart   = new ChartService();

        try {
            // A bank or a card is an account the business pays from: it
            // is made as the wizard's Accounts step makes one, with its
            // Banking row where the build carries Banking.
            if ($decided['subtype'] === 'credit_card' || $decided['subtype'] === 'bank') {
                $kind = $decided['subtype'] === 'credit_card' ? BankAccount::KIND_CARD : $this->bankKind($fields);

                return (new SetupService())->payingAccount(mb_substr(QuickBooksTypes::whole($name), 0, 100), $kind, $actor);
            }

            $parent = $this->parentFor($name, $decided['type']);
            $title  = $parent !== null ? QuickBooksTypes::nameUnder($name) : QuickBooksTypes::whole($name);

            if ($this->accounts()->findLiveByName($title) instanceof Account) {
                $title = $chart->freeName(QuickBooksTypes::whole($name));
            }

            $code = trim((string) ($fields['code'] ?? ''));
            if ($code !== '' && (mb_strlen($code) > 20 || $this->accounts()->findByCode($code) instanceof Account)) {
                $warnings[] = 'The number ' . $code . ' is not kept: ' . (mb_strlen($code) > 20 ? 'a number runs to 20 characters' : 'another account has it');
                $code       = '';
            }

            return $chart->createAccount(
                mb_substr($title, 0, 255),
                $decided['type'],
                $decided['subtype'],
                $code !== '' ? $code : null,
                $actor,
                $parent !== null ? (int) $parent->id : null,
                $decided['line'] !== '' ? $decided['line'] : null
            );
        } catch (LedgerException $e) {
            $warnings[] = $e->getMessage();
            Log::debug('[af] move: an account could not be made');

            return null;
        }
    }

    /** An account is not filled from a file: its name and kind are the chart's own. */
    protected function fill(AbstractModel $record, array $fields, array &$warnings): bool
    {
        return false;
    }

    /** What the mapping keeps of the row beside the account: what the file said it was, and who chose. */
    protected function carried(array $fields): array
    {
        return $this->about($fields) + ['origin' => $this->decide($fields)['origin']];
    }

    /** Every row is noted for the table, with what it was decided to be. */
    protected function observe(array $fields, string $outcome, ?AbstractModel $record): void
    {
        $decided = $this->decide($fields);
        $name    = $this->nameOf($fields);
        $account = $outcome === self::ALREADY || $outcome === self::MATCHED || $outcome === self::BROUGHT
            ? ($record instanceof Account ? $record : $decided['account'])
            : null;

        // A row brought in earlier reads as it was kept, whatever
        // code would propose for it today.
        if ($outcome === self::ALREADY && $record instanceof Account) {
            $decided = ['choice' => 'map', 'why' => 'mapped'] + $decided;
        }

        $choice  = $outcome === self::LEFT ? self::CHOICE_SKIP : $decided['choice'];
        $parent  = QuickBooksTypes::parentOf($name);
        $instead = $choice === self::CHOICE_NEW && $decided['why'] === 'type' ? $decided['instead'] : null;

        $this->note('account', [
            'name'      => $name,
            'type'      => trim((string) ($fields['type'] ?? '')),
            'detail'    => trim((string) ($fields['detail'] ?? '')),
            'balance'   => $this->hasBalance($fields) ? $this->balanceLabel($fields) : '',
            'outcome'   => $outcome,
            'books'     => $choice === 'map' ? (string) (int) ($account?->id ?? 0) : $choice,
            'account'   => $account instanceof Account ? $account->displayTitle() : '',
            'kindKey'   => $decided['type'] !== '' ? $decided['type'] . ':' . $decided['subtype'] : '',
            'kindLabel' => $decided['subtype'] !== '' ? Account::subtypeLabelFor($decided['subtype']) : '',
            'line'      => $decided['line'],
            'under'     => $this->sitsUnder($parent, $decided['type'], $decided['subtype']) ? QuickBooksTypes::leaf($parent) : '',
            'reason'    => $decided['reason'],
            'origin'    => $decided['origin'],
            'proposed'  => !in_array($decided['why'], ['chosen', 'said'], true),
            'why'       => self::WHY[$decided['why']] ?? '',
            'need'      => $outcome === self::HELD ? (string) $this->needs($fields) : '',
            'insteadId' => $instead instanceof Account ? (int) $instead->id : 0,
            'instead'   => $instead instanceof Account ? $instead->displayTitle() : '',
        ]);
    }

    /** One line in the ledger's log for the run, and the items' accounts through what it kept. */
    protected function ran(array $state, array $counters): void
    {
        $receivable = $this->accounts()->findBySystemKey(SystemAccounts::AR);

        if ($receivable instanceof Account) {
            $added   = (int) ($counters[self::BROUGHT] ?? 0);
            $matched = (int) ($counters[self::MATCHED] ?? 0) + (int) ($counters[self::ALREADY] ?? 0);
            $skipped = (int) ($counters[self::LEFT] ?? 0);

            LedgerActivityLog::recordFor(
                $receivable,
                LedgerActivityLog::ACTION_MOVE_RAN,
                'Chart of accounts imported from QuickBooks: ' . $added . ' added, ' . $matched . ' matched, ' . $skipped . ' skipped',
                ['card' => self::LIST, 'file' => (string) ($state['name'] ?? ''), 'counts' => $counters],
                (int) get_current_user_id()
            );
        }

        (new ItemAccountReplay())->run();
    }

    // -- The record of the move, kept as mappings

    /**
     * A mapping is the row's link once a run has kept it. One saved
     * from the table since the card last ran is a decision on record
     * and no account brought in: decide() reads it, and the run that
     * keeps it counts the row as matched or left out, as the check
     * before it did.
     */
    protected function linkOf(string $list, string $name): ?ImportLink
    {
        $row = $this->mappings()->find(static::source(), $name);

        if (!$row instanceof AccountMapping || (!$row->isSkipped() && !$row->isMapped()) || !$this->keptByARun($row)) {
            return null;
        }

        $link                = new ImportLink();
        $link->source        = static::source();
        $link->list          = $list;
        $link->external_key  = Fold::key($name);
        $link->external_name = $name;
        $link->target_type   = Account::class;
        $link->target_id     = (int) ($row->account_id ?? 0);
        $link->outcome       = $row->isSkipped() ? ImportLink::OUTCOME_LEFT : ImportLink::OUTCOME_LINKED;
        $link->fingerprint   = '';
        $link->carried       = (string) wp_json_encode(['reason' => (string) ($row->reason ?? ''), 'origin' => (string) $row->origin]);

        return $link;
    }

    protected function writeLink(string $list, string $name, AbstractModel $record, string $outcome, string $fingerprint, array $carried): void
    {
        $about  = array_intersect_key($carried, ['code' => true, 'type' => true, 'detail' => true]);
        $origin = (string) ($carried['origin'] ?? AccountMapping::ORIGIN_USER);

        if ($outcome === ImportLink::OUTCOME_LEFT) {
            $this->mappings()->skip(static::source(), $name, (string) ($carried['reason'] ?? ''), $about, $origin);

            return;
        }

        if ($record instanceof Account) {
            $this->mappings()->map(static::source(), $name, $record, $about, $origin);
        }
    }

    /** A row met again keeps the decision it has. */
    protected function touchLink(ImportLink $link, string $fingerprint, array $carried): void
    {
    }

    /** A deleted account clears its own column; the row then reads as not decided. */
    protected function forgetLink(ImportLink $link): void
    {
    }

    /**
     * Whether a mapping was last written by a run or before one: a
     * run logs itself once its last row is kept (ran()), on the
     * site's clock, as the row's own stamp is.
     */
    private function keptByARun(AccountMapping $row): bool
    {
        $this->ranAt ??= (string) (self::lastRun() ?? '');

        return $this->ranAt !== '' && (string) ($row->updated_at ?? '') <= $this->ranAt;
    }

    // -- Deciding a row

    /**
     * What a row is in Books: the answer on the screen where somebody
     * gave one, else what was decided for it before, else what code
     * proposes. Worked out once a row.
     *
     * @return array{choice: string, account: ?Account, why: string, type: string, subtype: string, line: string, reason: string, origin: string, instead: ?Account}
     */
    private function decide(array $fields): array
    {
        $key = $this->rowKey();

        if (isset($this->decided[$key])) {
            return $this->decided[$key];
        }

        $answer = $this->answer();

        // A row that stands as it was proposed sends the proposal
        // back, marked so. It is proposed again here, and claims
        // nobody's choice.
        if (($answer['origin'] ?? '') === self::AS_PROPOSED) {
            $answer = [];
        }

        $books   = (string) ($answer['books'] ?? '');
        $name    = $this->nameOf($fields);
        $type    = (string) ($fields['type'] ?? '');
        $detail  = (string) ($fields['detail'] ?? '');
        $kept    = $this->mappings()->find(static::source(), $name);
        $skipped = $kept instanceof AccountMapping && $kept->isSkipped();

        $decided = [
            'choice'  => self::CHOICE_NEW,
            'account' => null,
            'why'     => 'type',
            'type'    => '',
            'subtype' => '',
            'line'    => '',
            'reason'  => trim((string) ($answer['reason'] ?? '')),
            'origin'  => ($answer['origin'] ?? '') === AccountMapping::ORIGIN_ASSISTANT ? AccountMapping::ORIGIN_ASSISTANT : AccountMapping::ORIGIN_USER,
            'instead' => null,
        ];

        // An answer on the screen is the person's, or the assistant's
        // suggestion they have left standing; the row says which.
        $chosen = $decided['origin'] === AccountMapping::ORIGIN_ASSISTANT ? 'said' : 'chosen';

        if ($books === self::CHOICE_SKIP || ($books === '' && $skipped)) {
            $decided['choice'] = self::CHOICE_SKIP;
            $decided['why']    = $books === '' ? 'mapped' : $chosen;
            if ($books === '') {
                $decided['origin'] = (string) $kept->origin;
            }
            if ($decided['reason'] === '' && $skipped) {
                $decided['reason'] = (string) ($kept->reason ?? '');
            }

            return $this->decided[$key] = $decided;
        }

        if (ctype_digit($books)) {
            $account = Account::find((int) $books);
            if ($account instanceof Account && !$account->isArchived()) {
                return $this->decided[$key] = ['choice' => 'map', 'account' => $account, 'why' => $chosen] + $decided;
            }
        }

        if ($books === '') {
            // Set against an account on the table earlier, by a run
            // or since the last one.
            $before = $kept instanceof AccountMapping ? $kept->account() : null;
            if ($before instanceof Account && !$before->isArchived()) {
                return $this->decided[$key] = ['choice' => 'map', 'account' => $before, 'why' => 'mapped', 'origin' => (string) $kept->origin] + $decided;
            }

            $own = QuickBooksTypes::systemKey($type, $detail, $name);
            $own = $own !== null ? $this->accounts()->findBySystemKey($own) : null;
            if ($own instanceof Account && !$own->isArchived()) {
                return $this->decided[$key] = ['choice' => 'map', 'account' => $own, 'why' => 'system'] + $decided;
            }

            $same = $this->sameName($name, $type);
            if ($same instanceof Account) {
                return $this->decided[$key] = ['choice' => 'map', 'account' => $same, 'why' => 'name'] + $decided;
            }

            if (($fields['hidden'] ?? '') === '1' && !$this->hasBalance($fields)) {
                return $this->decided[$key] = ['choice' => self::CHOICE_SKIP, 'why' => 'hidden', 'reason' => 'Inactive in QuickBooks'] + $decided;
            }
        }

        // A new account: the kind the person chose, else the type map's.
        $kind = explode(':', (string) ($answer['kind'] ?? ''), 2);
        if (count($kind) === 2 && in_array($kind[1], Account::SUBTYPES[$kind[0]] ?? [], true)) {
            [$decided['type'], $decided['subtype']] = $kind;
        } else {
            [$decided['type'], $decided['subtype']] = QuickBooksTypes::booksType($type) ?? ['', ''];
        }

        if ($decided['type'] !== '' && (new ChartService())->appliedPreset() === ChartService::PRESET_SCHEDULE_C) {
            $line            = array_key_exists('line', $answer) ? trim((string) $answer['line']) : QuickBooksTypes::usualLine($decided['subtype'], $detail);
            $decided['line'] = $line === 'none' || !isset(ScheduleCLines::all()[$line]) ? '' : $line;
        }

        if ($books === self::CHOICE_NEW) {
            $decided['why'] = $chosen;
        } else {
            $decided['instead'] = $this->onSameLine($decided['type'], $decided['subtype'], $decided['line']);
        }

        return $this->decided[$key] = $decided;
    }

    /**
     * The account a proposed new one could be instead: the one live
     * account of the same kind that reports on the same Schedule C
     * line, where there is exactly one. Books' own accounts are not
     * offered, Sales aside, since each has one thing it is for
     * (Merchant Fees is the card processor's cut, not a business's
     * commissions), and a contra account is nobody's ordinary one.
     * Null on the other chart, which names no lines.
     */
    private function onSameLine(string $type, string $subtype, string $line): ?Account
    {
        if ($type === '' || $line === '') {
            return null;
        }

        $this->ofType[$type] ??= $this->accounts()->findByType($type);

        $found = array_values(array_filter(
            $this->ofType[$type],
            static fn(Account $account): bool => (string) $account->subtype === $subtype
                && (string) ($account->tax_line ?? '') === $line
                && empty($account->is_contra)
                && in_array((string) ($account->system_key ?? ''), ['', SystemAccounts::SALES], true)
        ));

        return count($found) === 1 ? $found[0] : null;
    }

    /**
     * A live account of exactly the row's name and of the type its
     * QuickBooks type maps to. A sub-account is matched by its whole
     * name as Books writes one, or by its own name where the account
     * of that name sits under the account its parent stands for.
     */
    private function sameName(string $name, string $type): ?Account
    {
        $books = QuickBooksTypes::booksType($type);
        $fits  = static fn(?Account $account): bool => $account instanceof Account
            && ($books === null || (string) $account->type === $books[0]);

        $whole = $this->accounts()->findLiveByName(QuickBooksTypes::whole($name));
        if ($fits($whole)) {
            return $whole;
        }

        $parent = QuickBooksTypes::parentOf($name);
        $leaf   = $this->accounts()->findLiveByName(QuickBooksTypes::nameUnder($name) !== '' ? QuickBooksTypes::nameUnder($name) : $name);

        if (!$fits($leaf) || $parent === '') {
            return null;
        }

        $over = $this->mappings()->accountFor(static::source(), $parent)
            ?? $this->accounts()->findLiveByName(QuickBooksTypes::leaf($parent));

        return $over instanceof Account && (int) ($leaf->parent_id ?? 0) === (int) $over->id ? $leaf : null;
    }

    /** The account a new sub-account sits under: what its top parent stands for, where the chart takes it there. */
    private function parentFor(string $name, string $type): ?Account
    {
        $parent = QuickBooksTypes::parentOf($name);
        if ($parent === '') {
            return null;
        }

        $over = $this->mappings()->accountFor(static::source(), $parent);

        return $over instanceof Account && (string) $over->type === $type && empty($over->parent_id) ? $over : null;
    }

    /**
     * Whether a new account of this type would sit under what its
     * parent row was decided to be, for the row's line on a check,
     * when nothing is written yet: a parent of the same type that is
     * no sub-account itself. A parent this pass has not decided is
     * taken to fit, and a bank or a card account sits under none.
     */
    private function sitsUnder(string $parent, string $type, string $subtype): bool
    {
        if ($parent === '' || $type === '' || in_array($subtype, ['bank', 'credit_card'], true)) {
            return false;
        }

        $over = $this->decided[Fold::key($parent)] ?? null;
        if ($over === null) {
            $kept = $this->mappings()->accountFor(static::source(), $parent);

            return !$kept instanceof Account || ((string) $kept->type === $type && empty($kept->parent_id));
        }

        if ($over['choice'] === self::CHOICE_SKIP) {
            return false;
        }
        if ($over['account'] instanceof Account) {
            return (string) $over['account']->type === $type && empty($over['account']->parent_id);
        }

        return $over['type'] === $type && !in_array($over['subtype'], ['bank', 'credit_card'], true);
    }

    /** Checking, savings or cash, by the row's detail type; checking where the person made a bank account of another kind of row. */
    private function bankKind(array $fields): string
    {
        $kind = QuickBooksTypes::payingKind((string) ($fields['type'] ?? ''), (string) ($fields['detail'] ?? ''));

        return $kind === null || $kind === BankAccount::KIND_CARD ? BankAccount::KIND_CHECKING : $kind;
    }

    /** A skipped row with a balance and no reason: it waits for one. */
    private function skipWaits(array $fields, array $decided): bool
    {
        return $this->hasBalance($fields) && $decided['reason'] === '';
    }

    private function hasBalance(array $fields): bool
    {
        $balance = (string) ($fields['balance'] ?? '');

        return $balance !== '' && abs((float) $balance) > 0.004;
    }

    private function balanceLabel(array $fields): string
    {
        return FormatUtils::currency((string) ($fields['balance'] ?? '0'), AfSettings::currency());
    }

    /** @return array{code?: string, type?: string, detail?: string} what the file said of the account */
    private function about(array $fields): array
    {
        return array_filter([
            'code'   => trim((string) ($fields['code'] ?? '')),
            'type'   => trim((string) ($fields['type'] ?? '')),
            'detail' => trim((string) ($fields['detail'] ?? '')),
        ], static fn(string $value): bool => $value !== '');
    }

    private function mappings(): AccountMappings
    {
        return $this->mappings ??= new AccountMappings();
    }

    private function accounts(): AccountRepository
    {
        return $this->accounts ??= new AccountRepository();
    }
}
