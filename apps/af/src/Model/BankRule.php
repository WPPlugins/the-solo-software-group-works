<?php
// src/Model/BankRule.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Traits\NotesChanges;
use TSSG\Works\Af\Banking\Review\ReviewOptions;
use TSSG\Works\Af\Model\Traits\ReadsMoney;
use TSSG\Works\Af\Repository\BankAccountRepository;
use TSSG\Works\Af\Repository\BankRuleRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\Money;
use TSSG\Works\Utils\ValidationError;

/**
 * A rule the business taught Books (modules/banking.md 3 and 5): a
 * pattern matched exactly, by its start or by what it contains against
 * a line's payee and normalised description, a direction and optional
 * amount bounds, and what it does: a category with its vendor and job,
 * a transfer to another account, or an exclusion with a reason. The
 * rule editor creates the row before the pattern is typed, so a rule
 * is a draft until it has a pattern and an action with what the action
 * needs, applied to nothing meanwhile; the enum's regex is a row a
 * developer writes and the engine runs guarded (section 15, question
 * 6). A rule deactivates rather than trashes; Delete is a Works
 * Manager's hard delete, and the lines it applied to keep their
 * entries.
 */
class BankRule extends AbstractModel
{
    use NotesChanges;
    use ReadsMoney;

    public const MATCH_EXACT    = 'exact';
    public const MATCH_PREFIX   = 'prefix';
    public const MATCH_CONTAINS = 'contains';
    public const MATCH_REGEX    = 'regex';

    /** The kinds the editor offers (NAVIGATION.md 5); regex is not among them. */
    public const MATCH_LABELS = [
        self::MATCH_EXACT    => 'Exactly',
        self::MATCH_PREFIX   => 'Starts with',
        self::MATCH_CONTAINS => 'Contains',
    ];

    public const DIRECTION_ANY = 'any';
    public const DIRECTION_IN  = 'in';
    public const DIRECTION_OUT = 'out';

    public const DIRECTION_LABELS = [
        self::DIRECTION_ANY => 'Either',
        self::DIRECTION_IN  => 'Money in',
        self::DIRECTION_OUT => 'Money out',
    ];

    public const ACTION_CATEGORISE = 'categorise';
    public const ACTION_TRANSFER   = 'transfer';
    public const ACTION_EXCLUDE    = 'exclude';

    public const ACTION_LABELS = [
        self::ACTION_CATEGORISE => 'Category',
        self::ACTION_TRANSFER   => 'Transfer',
        self::ACTION_EXCLUDE    => 'Exclude',
    ];

    public const SOURCE_USER      = 'user';
    public const SOURCE_ASSISTANT = 'assistant';

    private const LOGGED_FIELDS = ['pattern', 'match_kind', 'direction', 'amount_min', 'amount_max', 'action', 'account_id', 'vendor_id', 'job_ref', 'transfer_account_id', 'bank_account_id', 'priority'];

    /** The logged fields as the rule editor names them (NAVIGATION.md 5). */
    public const CHANGE_LABELS = [
        'pattern'             => 'Pattern',
        'match_kind'          => 'Match',
        'direction'           => 'Applies to',
        'amount_min'          => 'Amount from',
        'amount_max'          => 'Amount to',
        'action'              => 'Action',
        'account_id'          => 'Category',
        'vendor_id'           => 'Vendor',
        'job_ref'             => 'Job',
        'transfer_account_id' => 'Transfer account',
        'bank_account_id'     => 'On account',
        'priority'            => 'Priority',
    ];

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'bank_account_id'     => 'fk',
            'pattern'             => 'text',
            'match_kind'          => 'plaintext',
            'direction'           => 'plaintext',
            'amount_min'          => 'money',
            'amount_max'          => 'money',
            'account_id'          => 'fk',
            'vendor_id'           => 'fk',
            'job_ref'             => 'fk',
            'action'              => 'plaintext',
            'transfer_account_id' => 'fk',
            'source'              => 'plaintext',
            'priority'            => 'count',
            'hit_count'           => 'count',
            'last_hit_at'         => 'text',
            'active'              => 'bool',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'pattern'    => ['max_length' => 255],
            'match_kind' => [
                'in'         => fn() => array_keys(self::MATCH_LABELS),
                'in_message' => 'A rule matches exactly, by its start or by what it contains.',
            ],
            'direction'  => [
                'in'         => fn() => array_keys(self::DIRECTION_LABELS),
                'in_message' => 'A rule applies to money in, money out or either.',
            ],
            'action'     => [
                'in'         => fn() => array_keys(self::ACTION_LABELS),
                'in_message' => 'A rule categorizes, transfers or excludes.',
            ],
        ];
    }

    /** The rule editor's fields (modules/banking.md 4). */
    protected function editableFields(): array
    {
        return [
            'pattern', 'match_kind', 'direction', 'amount_min', 'amount_max', 'action',
            'account_id', 'vendor_id', 'job_ref', 'transfer_account_id', 'bank_account_id', 'priority', 'active',
        ];
    }

    protected function displayTitleField(): string
    {
        return 'pattern';
    }

    // -- Validation

    /** A pattern is kept as typed; a blank one keeps the rule a draft. */
    public function validatePattern(mixed $value): true|ValidationError
    {
        return mb_strlen(trim((string) ($value ?? ''))) <= 255 ? true : ValidationError::validation('pattern', 'A pattern is at most 255 characters.');
    }

    /**
     * A category the worklist's own select offers on a line
     * (ReviewOptions::offersAny()): a live cost of sales, expense or
     * income account, the owner's draws or the owner's investment.
     * Blank keeps the rule a draft. It took any live account until
     * pass 5 of the security review, so a rule could file lines
     * under Accounts Receivable or Sales Tax Payable. The list is the
     * Banking module's, which the free build does not carry: there a
     * rule takes no category at all, since nothing would apply it.
     */
    public function validateAccountId(mixed $value): true|ValidationError
    {
        $accountId = (int) $value;
        if ($accountId <= 0) {
            return true;
        }

        $account = Account::find($accountId);
        $offered = class_exists(ReviewOptions::class) && ReviewOptions::offersAny($accountId);

        if (!$account instanceof Account || $account->isDraft() || $account->isArchived() || !$offered) {
            return ValidationError::validation('account_id', 'Choose a category from the list.');
        }

        return true;
    }

    /** Another live account with a bank row behind it. */
    public function validateTransferAccountId(mixed $value): true|ValidationError
    {
        $accountId = (int) $value;
        if ($accountId <= 0) {
            return true;
        }

        $account = Account::find($accountId);
        if (!$account instanceof Account || $account->isArchived() || !BankAccount::ledgerSubtypeFits($account)) {
            return ValidationError::validation('transfer_account_id', 'A transfer goes to another bank, card or cash account.');
        }

        return true;
    }

    public function validateAmountMin(mixed $value): true|ValidationError
    {
        return self::validateBound('amount_min', $value);
    }

    public function validateAmountMax(mixed $value): true|ValidationError
    {
        return self::validateBound('amount_max', $value);
    }

    private static function validateBound(string $field, mixed $value): true|ValidationError
    {
        $value = str_replace([',', ' ', '$'], '', trim((string) ($value ?? '')));
        if ($value === '' || preg_match('/^\d{1,12}(\.\d{1,2})?$/', $value)) {
            return true;
        }

        return ValidationError::validation($field, 'Enter the amount as a number with up to two decimals.');
    }

    // -- State

    /** A pattern and an action with what the action needs promote the draft (modules/banking.md 3). */
    protected function meetsMinimumCriteria(): bool
    {
        if (trim((string) ($this->pattern ?? '')) === '') {
            return false;
        }

        return match ((string) ($this->action ?? self::ACTION_CATEGORISE)) {
            self::ACTION_CATEGORISE => (int) ($this->account_id ?? 0) > 0,
            self::ACTION_TRANSFER   => (int) ($this->transfer_account_id ?? 0) > 0,
            default                 => true,
        };
    }

    public function isActive(): bool
    {
        return !$this->isDraft() && !empty($this->active);
    }

    public function matchKindLabel(): string
    {
        return self::MATCH_LABELS[(string) ($this->match_kind ?? '')] ?? 'Pattern';
    }

    public function directionLabel(): string
    {
        return self::DIRECTION_LABELS[(string) ($this->direction ?? self::DIRECTION_ANY)] ?? 'Either';
    }

    public function sourceLabel(): string
    {
        return (string) $this->source === self::SOURCE_ASSISTANT ? 'Assistant' : 'You';
    }

    public function amountMin(): ?Money
    {
        return $this->amount_min === null || $this->amount_min === '' ? null : self::moneyOf($this->amount_min, AfSettings::currency());
    }

    public function amountMax(): ?Money
    {
        return $this->amount_max === null || $this->amount_max === '' ? null : self::moneyOf($this->amount_max, AfSettings::currency());
    }

    /** "Contains HOME DEPOT": the list's first cell and the rule's name. */
    public function displayTitle(): string
    {
        $pattern = trim((string) ($this->pattern ?? ''));

        return $pattern === '' ? 'New rule' : $this->matchKindLabel() . ' ' . $pattern;
    }

    /** "Category: Materials, Home Depot", "Transfer: Business Savings" or "Exclude": what the rule does, for the list. */
    public function actionSentence(): string
    {
        switch ((string) ($this->action ?? self::ACTION_CATEGORISE)) {
            case self::ACTION_TRANSFER:
                $account = $this->transfer_account_id ? Account::find((int) $this->transfer_account_id) : null;

                return 'Transfer: ' . ($account instanceof Account ? $account->name : 'another account');

            case self::ACTION_EXCLUDE:
                return 'Exclude';

            default:
                $account = $this->account_id ? Account::find((int) $this->account_id) : null;
                $vendor  = $this->vendor_id ? Vendor::find((int) $this->vendor_id) : null;

                return 'Category: ' . ($account instanceof Account ? $account->name : 'a category')
                    . ($vendor instanceof Vendor ? ', ' . $vendor->displayTitle() : '');
        }
    }

    public function adminEditUrl(): string
    {
        return $this->id ? admin_url('admin.php?page=tssg-bank-rule-edit&id=' . (int) $this->id) : '';
    }

    /** A rule is deactivated, and Delete is a Works Manager's hard delete; the trash never holds one (modules/banking.md 3). */
    public function deleteRefusal(): ?string
    {
        return null;
    }

    // -- Auto fields and activity

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if ($this->match_kind === null || $this->match_kind === '') {
            $this->match_kind = self::MATCH_CONTAINS;
        }
        if ($this->direction === null || $this->direction === '') {
            $this->direction = self::DIRECTION_ANY;
        }
        if ($this->action === null || $this->action === '') {
            $this->action = self::ACTION_CATEGORISE;
        }
        if ($this->active === null || $this->active === '') {
            $this->active = 1;
        }

        $this->noteChanges(self::LOGGED_FIELDS);
    }

    /**
     * Created is logged when the pattern and action promote the draft
     * (Always do this and the assistant log their own with their
     * source); an edit of a logged field carries the old and new
     * values. A draft's edit logs nothing: a draft applies to nothing.
     */
    protected function afterSave(): void
    {
        $notes = $this->takeNotes();
        if ($notes['insert'] || $this->isDraft()) {
            return;
        }

        if ($notes['promoted']) {
            BankingActivityLog::recordFor(
                $this,
                BankingActivityLog::ACTION_RULE_CREATED,
                'Rule created: ' . $this->displayTitle() . ', ' . strtolower($this->actionSentence()),
                ['source' => 'editor'],
                get_current_user_id()
            );

            return;
        }

        if ($notes['changes'] === []) {
            return;
        }

        BankingActivityLog::recordFor(
            $this,
            BankingActivityLog::ACTION_RULE_EDITED,
            'Rule edited: ' . $this->displayTitle() . ': ' . $this->changedFieldLabels($notes['changes']),
            ['changes' => $notes['changes']],
            get_current_user_id()
        );
    }

    // -- Filters

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'action'          => self::ACTION_LABELS,
            'source'          => [self::SOURCE_USER => 'You', self::SOURCE_ASSISTANT => 'Assistant'],
            'active'          => ['1' => 'Active', '0' => 'Deactivated'],
            'bank_account_id' => self::accountOptions(),
            default           => [],
        };
    }

    /** @return array<int, string> the live accounts by nickname, for the list's account filter */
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
        return BankRuleRepository::class;
    }
}
