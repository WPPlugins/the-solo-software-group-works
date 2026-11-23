<?php
// src/Model/BillPaymentAllocation.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Traits\ReadsMoney;
use TSSG\Works\Af\Repository\BillPaymentAllocationRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\Money;

/**
 * How much of one payment settles which bill, or which expense a team
 * member fronted (modules/expenses.md 3 and 5): exactly one of bill_id
 * and expense_id is set. BillService rewrites a payment's allocations
 * whole, so a row is never edited one by one, and an allocation posts
 * nothing: the payment's entry carries the money and the allocation
 * only says which bill it settled. The table carries no updated_at.
 */
class BillPaymentAllocation extends AbstractModel
{
    use ReadsMoney;

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'payment_id' => 'fk',
            'bill_id'    => 'fk',
            'expense_id' => 'fk',
            'amount'     => 'money',
        ];
    }

    public static function persistExclude(): array
    {
        return ['updated_at'];
    }

    public function amount(): Money
    {
        return self::moneyOf($this->amount, AfSettings::currency());
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Model wrappers (cached repo access)

    /**
     * @return BillPaymentAllocation[]
     */
    public static function findByPayment(int $paymentId): array
    {
        return static::repo()?->findByPayment($paymentId) ?? [];
    }

    /**
     * @return BillPaymentAllocation[]
     */
    public static function findByBill(int $billId): array
    {
        return static::repo()?->findByBill($billId) ?? [];
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return BillPaymentAllocationRepository::class;
    }

    /**
     * An allocation goes with its payment's void (BillService) and never by itself.
     * The list handler takes its class from the request, so the rule
     * is said here, where that handler asks before a trash or a
     * permanent delete.
     */
    public function deleteRefusal(): ?string
    {
        return "An allocation goes with its payment's void, never by itself.";
    }
}
