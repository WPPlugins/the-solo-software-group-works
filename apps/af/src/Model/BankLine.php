<?php
// src/Model/BankLine.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\PostsToLedger;
use TSSG\Works\Af\Model\Traits\ReadsJson;
use TSSG\Works\Af\Model\Traits\ReadsMoney;
use TSSG\Works\Af\Repository\BankAccountRepository;
use TSSG\Works\Af\Repository\BankLineRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * A statement line (modules/banking.md 3 and 5): what the bank wrote,
 * frozen at import, and the decision a person took on it. A line is
 * not an entry: it enters the ledger only when confirmed, matched to
 * a leg Books already holds (no entry, or the deposit entry that moves
 * a payment out of Undeposited Funds), categorised (one entry, a split
 * one leg per row) or made the first side of a transfer; excluded, it
 * posts nothing; new, it counts nowhere. The proposal column holds
 * what a rule, the matcher, history, the model or the person proposed
 * and, once confirmed, the decision as taken, which is the posting
 * fingerprint: kind, the rows as (account, amount, vendor, client,
 * job), the transfer account, the date and the currency. BankLine
 * implements PostsToLedger so DocumentPoster posts a line that carries
 * an entry of its own under (bank_line, id, revision) and the document
 * walk converges it; a line matched to an existing leg has no draft,
 * and its truth is the match_source pair. The amount is signed, money
 * in positive, read once as Money; the review columns move until the
 * line is reconciled, then only through a reopen, which the repository
 * holds. Never trashed: excluded or reconciled is its end.
 */
class BankLine extends AbstractModel implements PostsToLedger
{
    use ReadsJson;
    use ReadsMoney;
    use HasDateFilter;

    public const STATE_NEW         = 'new';
    public const STATE_MATCHED     = 'matched';
    public const STATE_CATEGORISED = 'categorised';
    public const STATE_EXCLUDED    = 'excluded';
    public const STATE_RECONCILED  = 'reconciled';

    /** The states as the screens name them: US spelling on the label, ERD.md's key in the code (section 15, question 14). */
    public const STATE_LABELS = [
        self::STATE_NEW         => 'New',
        self::STATE_MATCHED     => 'Matched',
        self::STATE_CATEGORISED => 'Categorized',
        self::STATE_EXCLUDED    => 'Excluded',
        self::STATE_RECONCILED  => 'Reconciled',
    ];

    public const EXCLUDE_DUPLICATE    = 'duplicate';
    public const EXCLUDE_PERSONAL     = 'personal';
    public const EXCLUDE_NOT_OURS     = 'not_ours';
    public const EXCLUDE_BEFORE_START = 'before_start';
    public const EXCLUDE_LOCKED       = 'locked_period';

    public const EXCLUDE_LABELS = [
        self::EXCLUDE_DUPLICATE    => 'Duplicate',
        self::EXCLUDE_PERSONAL     => 'Personal',
        self::EXCLUDE_NOT_OURS     => 'Not ours',
        self::EXCLUDE_BEFORE_START => 'Before Books started',
        self::EXCLUDE_LOCKED       => 'Locked period',
    ];

    /** The six kinds of leg a line matches (BANKING.md 6), stored in match_kind. */
    public const MATCH_PAYMENT      = 'payment';
    public const MATCH_PAYOUT       = 'payout';
    public const MATCH_BILL_PAYMENT = 'bill_payment';
    public const MATCH_EXPENSE      = 'expense';
    public const MATCH_TRANSFER     = 'transfer';
    public const MATCH_JOURNAL      = 'journal';

    public const MATCH_LABELS = [
        self::MATCH_PAYMENT      => 'Payment',
        self::MATCH_PAYOUT       => 'Payout',
        self::MATCH_BILL_PAYMENT => 'Bill payment',
        self::MATCH_EXPENSE      => 'Expense',
        self::MATCH_TRANSFER     => 'Transfer',
        self::MATCH_JOURNAL      => 'Journal entry',
    ];

    /** The one match_source the matcher writes: a journal line and its id. */
    public const MATCH_SOURCE_JOURNAL_LINE = 'journal_line';

    /** What a proposal does (modules/banking.md 4 and 5). */
    public const PROPOSAL_CATEGORISE = 'categorise';
    public const PROPOSAL_SPLIT      = 'split';
    public const PROPOSAL_MATCH      = 'match';
    public const PROPOSAL_TRANSFER   = 'transfer';
    public const PROPOSAL_EXCLUDE    = 'exclude';

    /** Who or what proposed it, the confidence pill's title. */
    public const SOURCE_RULE    = 'rule';
    public const SOURCE_MATCH   = 'match';
    public const SOURCE_MODEL   = 'model';
    public const SOURCE_HISTORY = 'history';
    public const SOURCE_YOU     = 'you';

    public const SOURCE_LABELS = [
        self::SOURCE_RULE    => 'Rule',
        self::SOURCE_MATCH   => 'Match',
        self::SOURCE_MODEL   => 'Model',
        self::SOURCE_HISTORY => 'History',
        self::SOURCE_YOU     => 'You',
    ];

    /** The columns written at import and never changed (modules/banking.md 3); the repository's update() throws for them. */
    public const IMPORT_COLUMNS = ['bank_account_id', 'statement_id', 'posted_on', 'amount', 'description', 'payee', 'external_id', 'balance_after', 'raw', 'dedupe_key'];

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'bank_account_id'   => 'fk',
            'statement_id'      => 'fk',
            'posted_on'         => 'date',
            'amount'            => 'money',
            'description'       => 'text',
            'payee'             => 'text',
            'external_id'       => 'plaintext',
            'balance_after'     => 'money',
            'raw'               => 'json',
            'dedupe_key'        => 'plaintext',
            'state'             => 'plaintext',
            'exclude_reason'    => 'plaintext',
            'match_kind'        => 'plaintext',
            'match_source'      => 'plaintext',
            'match_id'          => 'fk',
            'journal_entry_id'  => 'fk',
            'rule_id'           => 'fk',
            'proposal'          => 'json',
            'reconciliation_id' => 'fk',
            'confirmed_by'      => 'fk',
            'confirmed_at'      => 'text',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'description' => ['max_length' => 500],
            'payee'       => ['max_length' => 255],
            'state'       => [
                'in'         => fn() => array_keys(self::STATE_LABELS),
                'in_message' => 'A line is new, matched, categorized, excluded or reconciled.',
            ],
        ];
    }

    /** Nothing autosaves on a line: the proposal and every decision go through BankReviewHandler. */
    protected function editableFields(): array
    {
        return [];
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    /** "A statement line is excluded, never trashed." (modules/banking.md 3); the repository refuses the same way. */
    public function deleteRefusal(): ?string
    {
        return 'A statement line is excluded, never trashed.';
    }

    // -- What the bank wrote

    public function account(): ?BankAccount
    {
        return $this->bank_account_id ? BankAccount::find((int) $this->bank_account_id) : null;
    }

    public function currency(): string
    {
        return $this->account()?->currency() ?? AfSettings::currency();
    }

    /** The signed amount, money in positive. */
    public function amount(): Money
    {
        return self::moneyOf($this->amount, $this->currency());
    }

    /** The amount without its sign, which the ledger posts and the screens show. */
    public function absoluteAmount(): Money
    {
        $amount = $this->amount();

        return $amount->isNegative() ? $amount->negate() : $amount;
    }

    public function isMoneyIn(): bool
    {
        $amount = $this->amount();

        return !$amount->isZero() && !$amount->isNegative();
    }

    public function balanceAfter(): ?Money
    {
        return $this->balance_after === null || $this->balance_after === '' ? null : self::moneyOf($this->balance_after, $this->currency());
    }

    /** The payee when the file carried one, else the bank's description. */
    public function payeeLabel(): string
    {
        $payee = trim((string) ($this->payee ?? ''));

        return $payee !== '' ? $payee : trim((string) ($this->description ?? ''));
    }

    /** @return array<string, mixed> the cells as the file gave them */
    public function raw(): array
    {
        return $this->jsonOf('raw');
    }

    /** "Line of Oct 3, HOME DEPOT #4411, 184.20": the line's name and the memo of the entry it posts. */
    public function displayTitle(): string
    {
        return 'Line of ' . FormatUtils::date((string) $this->posted_on, 'M j') . ', ' . $this->payeeLabel() . ', ' . $this->absoluteAmount()->toDecimal();
    }

    // -- State

    public function isNew(): bool
    {
        return (string) $this->state === self::STATE_NEW;
    }

    public function isMatched(): bool
    {
        return (string) $this->state === self::STATE_MATCHED;
    }

    public function isCategorised(): bool
    {
        return (string) $this->state === self::STATE_CATEGORISED;
    }

    public function isExcluded(): bool
    {
        return (string) $this->state === self::STATE_EXCLUDED;
    }

    public function isReconciled(): bool
    {
        return (string) $this->state === self::STATE_RECONCILED;
    }

    /** Matched or categorised: a line a person decided and may still undo. */
    public function isConfirmed(): bool
    {
        return $this->isMatched() || $this->isCategorised();
    }

    public function stateLabel(): string
    {
        return self::STATE_LABELS[(string) ($this->state ?? '')] ?? '';
    }

    public function excludeReasonLabel(): string
    {
        return self::EXCLUDE_LABELS[(string) ($this->exclude_reason ?? '')] ?? '';
    }

    public function matchKindLabel(): string
    {
        return self::MATCH_LABELS[(string) ($this->match_kind ?? '')] ?? '';
    }

    // -- The proposal

    /** @return array<string, mixed> the proposal, or the decision once confirmed; [] while the line has none */
    public function proposal(): array
    {
        return $this->jsonOf('proposal');
    }

    public function hasProposal(): bool
    {
        return trim((string) ($this->proposal()['kind'] ?? '')) !== '';
    }

    public function setProposal(?array $proposal): void
    {
        $this->proposal = $proposal === null || $proposal === [] ? null : wp_json_encode($proposal);
    }

    public function proposalKind(): string
    {
        return (string) ($this->proposal()['kind'] ?? '');
    }

    public function proposalSource(): string
    {
        return (string) ($this->proposal()['source'] ?? '');
    }

    public function proposalSourceLabel(): string
    {
        return self::SOURCE_LABELS[$this->proposalSource()] ?? '';
    }

    /** The proposal's confidence as a two-decimal string, '' for none. */
    public function confidence(): string
    {
        $value = trim((string) ($this->proposal()['confidence'] ?? ''));

        return preg_match('/^(0(\.\d{1,2})?|1(\.0{1,2})?)$/', $value) ? $value : '';
    }

    /** High at the confident floor and above, Medium from 0.60, Low below, '' for none (NAVIGATION.md 5). */
    public function confidenceBand(): string
    {
        $confidence = $this->confidence();
        if ($confidence === '') {
            return '';
        }

        return match (true) {
            $confidence >= '0.80' => 'High',
            $confidence >= '0.60' => 'Medium',
            default               => 'Low',
        };
    }

    /**
     * The candidates a proposal carries: the one chosen under
     * candidate, or the several under candidates.
     *
     * @return list<array<string, mixed>>
     */
    public function candidates(): array
    {
        $proposal = $this->proposal();
        if (isset($proposal['candidate']) && is_array($proposal['candidate'])) {
            return [$proposal['candidate']];
        }

        $candidates = $proposal['candidates'] ?? [];

        return is_array($candidates) ? array_values(array_filter($candidates, 'is_array')) : [];
    }

    /**
     * The decision's rows as (account_id, amount, vendor_id,
     * client_ref, job_ref) in order: one for a categorisation, several
     * for a split, none for a match, a transfer or an exclusion.
     *
     * @return list<array{account_id: int, amount: string, vendor_id: ?int, client_ref: ?int, job_ref: ?int, description: ?string}>
     */
    public function rows(): array
    {
        $proposal = $this->proposal();
        $kind     = (string) ($proposal['kind'] ?? '');
        $rows     = [];

        if ($kind === self::PROPOSAL_SPLIT) {
            foreach ((array) ($proposal['rows'] ?? []) as $row) {
                if (is_array($row)) {
                    $rows[] = self::row($row);
                }
            }

            return $rows;
        }

        if ($kind === self::PROPOSAL_CATEGORISE && (int) ($proposal['account_id'] ?? 0) > 0) {
            $rows[] = self::row([
                'account_id'  => $proposal['account_id'],
                'amount'      => $this->absoluteAmount()->toDecimal(),
                'vendor_id'   => $proposal['vendor_id'] ?? null,
                'client_ref'  => $proposal['client_ref'] ?? null,
                'job_ref'     => $proposal['job_ref'] ?? null,
                'description' => $proposal['description'] ?? null,
            ]);
        }

        return $rows;
    }

    /** @return array{account_id: int, amount: string, vendor_id: ?int, client_ref: ?int, job_ref: ?int, description: ?string} */
    private static function row(array $row): array
    {
        $amount = trim((string) ($row['amount'] ?? ''));

        return [
            'account_id'  => (int) ($row['account_id'] ?? 0),
            'amount'      => preg_match('/^-?\d+(\.\d+)?$/', $amount) ? Money::fromDecimal($amount, 'USD')->toDecimal() : '0.00',
            'vendor_id'   => (int) ($row['vendor_id'] ?? 0) > 0 ? (int) $row['vendor_id'] : null,
            'client_ref'  => (int) ($row['client_ref'] ?? 0) > 0 ? (int) $row['client_ref'] : null,
            'job_ref'     => (int) ($row['job_ref'] ?? 0) > 0 ? (int) $row['job_ref'] : null,
            'description' => isset($row['description']) && trim((string) $row['description']) !== '' ? trim((string) $row['description']) : null,
        ];
    }

    /** The other account of a transfer decision, a ledger account id; 0 for every other kind. */
    public function transferAccountId(): int
    {
        return $this->proposalKind() === self::PROPOSAL_TRANSFER ? (int) ($this->proposal()['transfer_account_id'] ?? 0) : 0;
    }

    /**
     * True for a match to an Undeposited Funds leg, which confirming
     * posts the deposit entry for (modules/banking.md 5); a match to a
     * leg on the bank account posts nothing.
     */
    public function isDepositMatch(): bool
    {
        if ($this->proposalKind() !== self::PROPOSAL_MATCH) {
            return false;
        }

        $proposal = $this->proposal();

        return !empty($proposal['deposit']) || !empty($proposal['candidate']['deposit']);
    }

    /**
     * The decision's posting kind: categorise, split, transfer or
     * deposit; '' for a decision that posts nothing (a plain match, an
     * exclusion) and for a line with none.
     */
    public function postingKind(): string
    {
        return match ($this->proposalKind()) {
            self::PROPOSAL_CATEGORISE,
            self::PROPOSAL_SPLIT,
            self::PROPOSAL_TRANSFER => $this->proposalKind(),
            self::PROPOSAL_MATCH    => $this->isDepositMatch() ? 'deposit' : '',
            default                 => '',
        };
    }

    // -- PostsToLedger

    public function postingSourceType(): string
    {
        return Posting::SOURCE_BANK_LINE;
    }

    /** The decision as written (modules/banking.md 5): kind, the rows in order, the transfer account, the date and the currency. */
    public function postingFingerprint(): array
    {
        $rows = [];
        foreach ($this->rows() as $row) {
            $rows[] = [
                'account_id' => $row['account_id'],
                'amount'     => $row['amount'],
                'vendor_id'  => $row['vendor_id'],
                'client_ref' => $row['client_ref'],
                'job_ref'    => $row['job_ref'],
            ];
        }

        return [
            'kind'                => $this->postingKind(),
            'rows'                => $rows,
            'transfer_account_id' => $this->transferAccountId() > 0 ? $this->transferAccountId() : null,
            'posted_on'           => $this->postingDate(),
            'currency'            => $this->currency(),
        ];
    }

    public function postingLabel(): string
    {
        return $this->displayTitle();
    }

    public function postingDate(): string
    {
        return (string) ($this->posted_on ?? '');
    }

    /** A line carries no reference number (modules/banking.md 3). */
    public function postingReference(): ?string
    {
        return null;
    }

    /**
     * True while the line carries an entry of its own: categorised, a
     * transfer's first side, a deposit match, each confirmed or since
     * reconciled. A plain match, an exclusion and a new line carry
     * none, so the poster voids whatever stood for them (Undo).
     */
    public function isPostable(): bool
    {
        if (!$this->isConfirmed() && !$this->isReconciled()) {
            return false;
        }

        return $this->postingKind() !== '';
    }

    /** The line's page for the activity view and the Logs hub: the worklist filtered to its account. */
    public function adminEditUrl(): string
    {
        return $this->id ? admin_url('admin.php?page=tssg-bank-review&account=' . (int) $this->bank_account_id . '&state=all&line=' . (int) $this->id) : '';
    }

    // -- Filters

    /**
     * The worklist's filters (modules/banking.md 4): the state reads New
     * until it is changed, so its options are the other states and
     * Every state; the account options are the live accounts.
     */
    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'state'           => ['all' => 'Every state'] + array_diff_key(self::STATE_LABELS, [self::STATE_NEW => true]),
            'bank_account_id' => self::accountOptions(),
            'posted_on_range' => self::getDateRangeOptions(),
            'direction'       => [BankRule::DIRECTION_IN => 'Money in', BankRule::DIRECTION_OUT => 'Money out'],
            'proposal'  => [
                'matched'   => 'Matched',
                'suggested' => 'Suggested',
                'needs'     => 'Needs a look',
                'rule'      => 'Rule',
                'model'     => 'Model',
            ],
            default     => [],
        };
    }

    /** @return array<int, string> the live accounts by nickname */
    private static function accountOptions(): array
    {
        $options = [];
        foreach ((new BankAccountRepository())->findLive() as $account) {
            $options[(int) $account->id] = $account->displayTitle();
        }

        return $options;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return BankLineRepository::class;
    }
}
