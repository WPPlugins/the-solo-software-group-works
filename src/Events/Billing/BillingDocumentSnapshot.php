<?php
// src/Events/Billing/BillingDocumentSnapshot.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Billing;

defined('ABSPATH') || exit;

/**
 * An invoice as the ledger sees it: who owes it, when, in which
 * currency, the lines and the totals. Dates are 'Y-m-d', money is
 * a decimal string. Each line is an array with kind, description,
 * quantity, rate, amount, taxable, tax_rate, tax_amount and
 * item_id. updatedAt is the walk's cursor and is not part of the
 * fingerprint.
 */
final class BillingDocumentSnapshot extends AbstractSnapshot
{
    /**
     * @param list<array{kind: string, description: string, quantity: string, rate: string, amount: string, taxable: bool, tax_rate: string, tax_amount: string, item_id: ?int}> $lines
     */
    public function __construct(
        public readonly string $sourceType,
        public readonly int $id,
        public readonly string $reference,
        public readonly int $clientId,
        public readonly ?int $contactId,
        public readonly string $status,
        public readonly ?string $issueDate,
        public readonly ?string $dueDate,
        public readonly string $currency,
        public readonly array $lines,
        public readonly string $subtotal,
        public readonly string $discount,
        public readonly string $tax,
        public readonly string $total,
        public readonly string $depositApplied,
        public readonly string $creditsApplied,
        public readonly string $balanceDue,
        public readonly bool $isRecurring,
        public readonly bool $isDeposit,
        public readonly ?string $consolidatedInto,
        public readonly string $updatedAt,
    ) {
    }

    public function fingerprint(): array
    {
        return [
            'client_id'    => $this->clientId,
            'issue_date'   => $this->issueDate,
            'due_date'     => $this->dueDate,
            'currency'     => $this->currency,
            'lines'        => $this->lines,
            'subtotal'     => $this->subtotal,
            'discount'     => $this->discount,
            'tax'          => $this->tax,
            'total'        => $this->total,
            'is_recurring' => $this->isRecurring,
            'is_deposit'   => $this->isDeposit,
        ];
    }
}
