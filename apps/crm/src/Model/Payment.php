<?php
// src/Model/Payment.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Model\AbstractModel;

/**
 * Payment record.
 *
 * Tracks money in (type=payment) and out (type=refund).
 * Supports Stripe and manual methods. Payments are
 * permanent ledger entries with no draft/deleted_at.
 */
class Payment extends AbstractModel
{
    public const TYPE_PAYMENT = 'payment';
    public const TYPE_REFUND  = 'refund';

    public const METHOD_STRIPE = 'stripe';
    public const METHOD_OTHER  = 'other';

    public const STATUS_COMPLETED = 'completed';
    public const STATUS_PENDING   = 'pending';
    public const STATUS_FAILED    = 'failed';

    // Whether a refund restored what the client owes (reversal)
    // or settled it (writeoff). Only reversals reopen a balance.
    public const REFUND_KIND_REVERSAL = 'reversal';
    public const REFUND_KIND_WRITEOFF = 'writeoff';

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'amount'         => 'money',
            'reference_note' => 'text',
            'refund_reason'  => 'plaintext',
        ];
    }

    // -- Display helpers

    public function isRefund(): bool
    {
        return $this->type === self::TYPE_REFUND;
    }

    public function isStripe(): bool
    {
        return $this->method === self::METHOD_STRIPE;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isDenied(): bool
    {
        return $this->isRefund()
            && $this->status === self::STATUS_FAILED
            && $this->refund_requested_by !== null;
    }

    public function isClientRequested(): bool
    {
        return $this->refund_requested_by === 'client';
    }

    public function methodLabel(): string
    {
        return match ($this->method) {
            self::METHOD_STRIPE => 'Stripe',
            self::METHOD_OTHER  => $this->reference_note ?: 'Other',
            default             => ucfirst($this->method ?? ''),
        };
    }

    public function methodDetailLabel(): string
    {
        if ($this->isStripe() && $this->method_detail) {
            return 'Stripe (' . $this->method_detail . ')';
        }

        return $this->methodLabel();
    }

    public function formattedAmount(): string
    {
        $currency = Settings::string(
            SettingKeys::DEFAULT_CURRENCY, 'USD'
        );
        return FormatUtils::currency(
            abs((float) $this->amount), $currency
        );
    }

    public function shortReason(int $length = 80): string
    {
        return $this->truncateText(
            (string) ($this->refund_reason ?? ''),
            $length
        );
    }

    public function approverName(): string
    {
        $id = (int) ($this->refund_approved_by ?? 0);
        return $id > 0 ? $this->resolveAdminName($id) : '';
    }

    // -- Model wrappers (cached repo access)

    /**
     * @return Payment[]
     */
    public static function findPendingRefunds(int $invoiceId): array
    {
        return static::repo()?->findPendingRefunds($invoiceId) ?? [];
    }

    public static function refundableAmount(int $invoiceId): float
    {
        return static::repo()?->refundableAmount($invoiceId) ?? 0.0;
    }

    public static function findStripePayments(int $invoiceId): array
    {
        return static::repo()?->findStripePayments($invoiceId) ?? [];
    }

    public static function sumRefunds(int $invoiceId): float
    {
        return static::repo()?->sumRefunds($invoiceId) ?? 0.0;
    }

    public static function sumReopeningRefunds(int $invoiceId): float
    {
        return static::repo()?->sumReopeningRefunds($invoiceId) ?? 0.0;
    }

    // -- Auto fields

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (!$this->id && !$this->paid_at
            && $this->status === self::STATUS_COMPLETED
        ) {
            $this->paid_at = current_time('mysql');
        }
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return PaymentRepository::class;
    }

    /**
     * A payment or a refund is money that moved, so its row is never
     * deleted: a payment is undone by a refund, a refund by nothing.
     * The invoice's sums read the row whether or not it is in the trash,
     * while the reports and Books' reader leave a trashed row out, so a
     * row trashed by request left the invoice paid by money the books no
     * longer showed, and the daily cleanup then deleted it for good.
     * The list handler takes its class from the request, so the rule
     * is said here, where that handler asks before a trash or a
     * permanent delete.
     */
    public function deleteRefusal(): ?string
    {
        return 'A payment is never deleted. Refund it instead.';
    }
}
