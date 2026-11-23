<?php
// src/Model/BillLine.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Billing\BooksBillables;
use TSSG\Works\Af\Ledger\JournalService;
use TSSG\Works\Af\Model\Traits\ReadsMoney;
use TSSG\Works\Af\Repository\BillLineRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Contracts\LocksWithParent;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\Traits\IsOrderedChild;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;
use TSSG\Works\Utils\ValidationError;

/**
 * One expense or cost of sales account of a bill with its amount
 * (modules/expenses.md 3 and 4), a card in the editor driven by
 * core's AbstractLineItemHandler through BillLineHandler. The Qty x
 * rate toggle (use_quantity_rate) makes the amount the product of the
 * two, as the invoice line does; a billable line carries the client,
 * the job and the markup that cross to the CRM in round E. The
 * account is a plain id, 0 while none is chosen, and a line meets the
 * bill's promotion test only with one. Every save settles the parent
 * bill, so its totals, its updated_at and its posting follow.
 */
class BillLine extends AbstractModel implements LocksWithParent
{
    use IsOrderedChild;
    use ReadsMoney;

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'bill_id'           => 'fk',
            'description'       => 'plaintext',
            'use_quantity_rate' => 'bool',
            'quantity'          => 'money',
            'rate'              => 'money',
            'amount'            => 'money',
            'client_ref'        => 'fk',
            'job_ref'           => 'fk',
            'billable'          => 'bool',
            'markup_percent'    => 'money',
            'billed_line_ref'   => 'fk',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'description' => ['max_length' => 255],
        ];
    }

    /** The fields a billed line keeps as they were until the invoice line is removed (round E). */
    /**
     * What a billed line keeps: everything that makes the cost behind
     * the invoice line, its description aside. Until pass 5 of the
     * security review only the billing fields were held, and the amount
     * of a line already invoiced to the client still moved (R3 F8).
     */
    private const BILLED_FIELDS = ['account_id', 'use_quantity_rate', 'quantity', 'rate', 'amount', 'billable', 'markup_percent', 'client_ref', 'job_ref'];

    protected function editableFields(): array
    {
        return ['account_id', 'description', 'use_quantity_rate', 'quantity', 'rate', 'amount', 'client_ref', 'job_ref', 'billable', 'markup_percent'];
    }

    /** The account is a plain column, never null: 0 says none is chosen yet. */
    protected function sanitizeAccountId(mixed $value): int
    {
        return max(0, (int) ($value ?? 0));
    }

    // -- Validation

    /** The parent's lock, void and payments rules hold for every line field; a billed line keeps its billing fields (round E). */
    public function validateField(string $key, mixed $value): true|ValidationError
    {
        $refusal = $this->parentRefusal();
        if ($refusal !== null) {
            return ValidationError::validation($key, $refusal);
        }

        if (in_array($key, self::BILLED_FIELDS, true)) {
            $billed = $this->billedRefusal();
            if ($billed !== null) {
                return ValidationError::validation($key, $billed);
            }
        }

        return parent::validateField($key, $value);
    }

    // -- Billed (modules/expenses.md 5, Billables)

    public function isBilled(): bool
    {
        return (int) ($this->billed_line_ref ?? 0) > 0;
    }

    /** "The line Paint was billed on INV-000042. Remove the invoice line first." while the invoice line stands, null otherwise. */
    public function billedRefusal(): ?string
    {
        if (!$this->isBilled()) {
            return null;
        }

        return BooksBillables::refusal('The line ' . $this->displayLabel(), (int) $this->billed_line_ref);
    }

    /** The bill's own refusal first, then the billed sentence: a billed line stays until its invoice line is removed. */
    public function deleteRefusal(): ?string
    {
        return $this->parentRefusal() ?? $this->billedRefusal();
    }

    /** No line comes back to a closed bill. */
    public function restore(): bool
    {
        return $this->parentRefusal() === null && parent::restore();
    }

    // -- The parent's lock (core's Contracts\LocksWithParent)

    /**
     * Why the bill this line is on takes no change to it, null while
     * it does: the lock date, a void bill, a bill with payments. Read
     * from the line's own bill, trashed or not, never from an id a
     * request posted beside it; the generic autosave and the list
     * handler's trash reach a line with no handler in front of them,
     * and a void bill's line took both until pass 5 of the security
     * review.
     */
    private function parentRefusal(): ?string
    {
        $bill = $this->bill_id ? Bill::findAny((int) $this->bill_id) : null;
        if (!$bill instanceof Bill) {
            return null;
        }

        return $bill->lockRefusal()
            ?? ($bill->isVoid() ? $bill->referenceLabel() . ' is void.' : null)
            ?? $bill->paymentsRefusal(true);
    }

    public function parentIsLocked(): bool
    {
        return $this->parentRefusal() !== null;
    }

    public function parentLockReason(): string
    {
        return $this->parentRefusal() ?? 'This line cannot be changed.';
    }

    /** A live expense or cost of sales account, the ones the Category picker lists; an archived one is refused by name. */
    public function validateAccountId(mixed $value): true|ValidationError
    {
        return self::validateCategory((int) $value, 'account_id');
    }

    public function validateAmount(mixed $value): true|ValidationError
    {
        return self::validateNotNegative($value, 'amount', 'An amount is a positive figure.');
    }

    public function validateRate(mixed $value): true|ValidationError
    {
        return self::validateNotNegative($value, 'rate', 'A rate is a positive figure.');
    }

    public function validateQuantity(mixed $value): true|ValidationError
    {
        return self::validateNotNegative($value, 'quantity', 'A quantity is a positive figure.');
    }

    public function validateMarkupPercent(mixed $value): true|ValidationError
    {
        return self::validateMarkup($value, 'markup_percent');
    }

    public function validateJobRef(mixed $value): true|ValidationError
    {
        return Expense::validateJobOfClient((int) $value, (int) ($this->client_ref ?? 0));
    }

    /** Shared with ExpenseLine, Expense and the vendor's default category. */
    public static function validateCategory(int $accountId, string $field): true|ValidationError
    {
        if ($accountId <= 0) {
            return true;
        }

        $account = Account::find($accountId);
        if (!$account instanceof Account || $account->isDraft()) {
            return ValidationError::validation($field, 'Choose a category from the list.');
        }
        if ($account->isArchived()) {
            return ValidationError::validation($field, $account->name . ' is archived. Choose a live category.');
        }
        if (!in_array($account->type, [Account::TYPE_EXPENSE, Account::TYPE_COST_OF_SALES], true)) {
            return ValidationError::validation($field, 'Choose an expense or cost of sales account.');
        }

        return true;
    }

    /** Not below zero, and not above the most one amount may be (JournalService::LINE_CEILING), where a person types it. */
    public static function validateNotNegative(mixed $value, string $field, string $message): true|ValidationError
    {
        if ($value === null || $value === '') {
            return true;
        }

        $tooLarge = ValidationError::validation($field, 'An amount is at most ' . FormatUtils::currency(JournalService::LINE_CEILING, AfSettings::currency()) . '.');

        try {
            $money = self::moneyOf($value, 'USD');
        } catch (\OverflowException) {
            return $tooLarge;
        }

        if ($money->isNegative()) {
            return ValidationError::validation($field, $message);
        }

        return $money->compare(Money::fromDecimal(JournalService::LINE_CEILING, 'USD')) > 0 ? $tooLarge : true;
    }

    /** 0.00 to 100.00 with two decimals, blank for none (modules/expenses.md 13). */
    public static function validateMarkup(mixed $value, string $field): true|ValidationError
    {
        if ($value === null || $value === '') {
            return true;
        }

        $percent = self::moneyOf($value, 'USD');
        if ($percent->isNegative() || $percent->compare(Money::fromDecimal('100', 'USD')) > 0) {
            return ValidationError::validation($field, 'A markup runs from 0 to 100 percent.');
        }

        return true;
    }

    // -- Amounts

    /** The stored amount in the bill's currency. */
    public function amount(string $currency): Money
    {
        return self::moneyOf($this->amount, $currency);
    }

    /** Rate times quantity behind the toggle, else the amount as typed; half away from zero. */
    public function computeAmount(string $currency): Money
    {
        if (!empty($this->use_quantity_rate)) {
            $quantity = trim((string) ($this->quantity ?? ''));
            if ($quantity !== '' && !self::moneyOf($quantity, $currency)->isZero()) {
                return self::moneyOf($this->rate, $currency)->times(self::moneyOf($quantity, $currency)->toDecimal());
            }
        }

        return $this->amount($currency);
    }

    public function displayLabel(): string
    {
        $description = trim((string) ($this->description ?? ''));

        return $description !== '' ? $description : 'New line';
    }

    public function bill(): ?Bill
    {
        return $this->bill_id ? Bill::find((int) $this->bill_id) : null;
    }

    /** No category and nothing on it: the card Add line just added, which the next parent read prunes if it stays so. */
    public function isBlank(): bool
    {
        return (int) ($this->account_id ?? 0) <= 0 && self::moneyOf($this->amount, 'USD')->isZero();
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Auto fields

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        $bill = $this->bill();
        if ($bill instanceof Bill && !empty($this->use_quantity_rate)) {
            $this->amount = $this->computeAmount($bill->currency())->toDecimal();
        }
    }

    /**
     * A line with something on it settles its bill; a blank one changes
     * no total and no fingerprint, and settling the parent would read
     * the lines through core's pruning findByParent(), which drops a
     * blank row as an abandoned add before the editor has drawn it.
     */
    protected function afterSave(): void
    {
        if ($this->isBlank()) {
            return;
        }

        $this->bill()?->settle();
    }

    // -- Model wrappers (cached repo access)

    /**
     * @return BillLine[] in sort order
     */
    public static function findByBill(int $billId): array
    {
        return static::repo()?->findByParent($billId) ?? [];
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return BillLineRepository::class;
    }
}
