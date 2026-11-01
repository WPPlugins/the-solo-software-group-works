<?php
// src/Model/Receipt.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Model\Traits\HasReferenceNumber;
use TSSG\Works\Crm\Repository\ReceiptRepository;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Model\AbstractModel;

/**
 * Payment receipt. Generated automatically when a payment
 * is recorded. Carries its own public token and URL for
 * client-facing receipt viewing.
 *
 * Display formatters live here so the list row partial
 * stays self-sufficient through ListHandler AJAX renders,
 * which pass only items and columns.
 */
class Receipt extends AbstractModel
{
    use HasReferenceNumber;

    // -- HasReferenceNumber config

    protected function referencePrefix(): string
    {
        return 'REC';
    }

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'amount'            => 'money',
            'remaining_balance' => 'money',
            'method_detail'     => 'text',
        ];
    }

    // -- Plain getters

    public function methodLabel(): string
    {
        return match ($this->method) {
            'stripe' => $this->method_detail
                ? 'Stripe (' . $this->method_detail . ')'
                : 'Stripe',
            // A manual payment's reference note (Check #1234, Venmo)
            // is the method the receipt names, as the email does.
            default  => $this->method_detail ?: ucfirst($this->method ?? 'Other'),
        };
    }

    public function isStripe(): bool
    {
        return $this->method === 'stripe';
    }

    /**
     * Whether this receipt records a refund (money out) rather
     * than a payment. Resolved from the linked payment ledger row.
     */
    public function isRefund(): bool
    {
        if (!$this->payment_id) {
            return false;
        }

        $payment = Payment::find((int) $this->payment_id);

        return $payment ? $payment->isRefund() : false;
    }

    public function publicUrl(): string
    {
        if (!$this->public_token) {
            return '';
        }

        return home_url(user_trailingslashit('tssg/receipt/' . $this->public_token));
    }

    // -- Display formatters

    public function invoiceRef(): string
    {
        if (!$this->invoice_id) {
            return '--';
        }

        $invoice = Invoice::find((int) $this->invoice_id);

        return $invoice->reference_number
            ?? ('#' . $this->invoice_id);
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

    public function formattedCreatedAt(): string
    {
        return $this->created_at
            ? FormatUtils::date($this->created_at, 'M j, Y g:i A')
            : '--';
    }

    // -- Auto fields

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (!$this->id && empty($this->reference_number)) {
            $this->reference_number = $this->generateReferenceNumber();
        }

        if (!$this->id && empty($this->public_token)) {
            $this->public_token = $this->generatePublicToken();
        }
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    // -- Filters

    public static function getAvailableFilters(): array
    {
        return ['method'];
    }

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'method' => [
                'stripe' => 'Stripe',
                'other'  => 'Other',
            ],
            default => [],
        };
    }

    public static function countAll(): int
    {
        return static::repo()?->countAll() ?? 0;
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return ReceiptRepository::class;
    }
}
