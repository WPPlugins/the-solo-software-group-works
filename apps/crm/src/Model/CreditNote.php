<?php
// src/Model/CreditNote.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Model\Traits\HasReferenceNumber;
use TSSG\Works\Crm\Repository\CreditNoteRepository;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Traits\HasDateFilter;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Model\AbstractModel;

/**
 * Client-scoped credit note: what the business owes a client,
 * applicable to invoices. Cross-client application is blocked at
 * the repository level.
 *
 * A credit is one of two kinds (CREDIT_NOTES.md, Two kinds of
 * credit). Most are the client's money: an overpayment, a scope
 * reduction, a payment no invoice had used, or a credit issued by
 * hand as theirs. Each can be refunded. A goodwill credit is one
 * the business gave, a discount or a courtesy: it comes off an
 * invoice and is never paid out. isGoodwill() is the one question
 * and refundRefusal() the one sentence, asked by every path that
 * would pay a credit out.
 *
 * Display formatters live here so the list row partial and
 * the read-only detail view stay self-sufficient through
 * ListHandler AJAX renders, which pass only items and columns.
 */
class CreditNote extends AbstractModel
{
    use HasReferenceNumber;
    use HasDateFilter;

    public const STATUS_AVAILABLE = 'available';
    public const STATUS_APPLIED   = 'applied';
    public const STATUS_VOIDED    = 'voided';
    public const STATUS_REFUNDED  = 'refunded';

    // A reduction leaves its source invoice at the billed total, so the
    // credit is what revises it. An overpayment lands on an invoice that
    // was already rebuilt lower, so subtracting it again would double
    // count. Only a reduction ever adjusts a displayed total.
    public const SOURCE_REDUCTION   = 'reduction';
    public const SOURCE_OVERPAYMENT = 'overpayment';

    // Money a client paid before Works that no invoice had used; only
    // the move from another product makes one. Theirs, like a credit
    // issued by hand with no kind.
    public const SOURCE_PAYMENT = 'payment';

    // A credit the business gave. Never paid out.
    public const SOURCE_GOODWILL = 'goodwill';

    /** What a goodwill credit says wherever Refund would be. */
    public const GOODWILL_LINE = 'It comes off an invoice and is never paid out.';

    // -- HasReferenceNumber config

    protected function referencePrefix(): string
    {
        return 'CR';
    }

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'amount' => 'money',
            'reason' => 'plaintext',
            'created_by' => 'fk',
        ];
    }

    // -- Status helpers

    public function isAvailable(): bool
    {
        return $this->status === self::STATUS_AVAILABLE;
    }

    public function isApplied(): bool
    {
        return $this->status === self::STATUS_APPLIED;
    }

    public function isVoided(): bool
    {
        return $this->status === self::STATUS_VOIDED;
    }

    public function isRefunded(): bool
    {
        return $this->status === self::STATUS_REFUNDED;
    }

    /** A live scope reduction: the one kind that revises a billed total. */
    public function isLiveReduction(): bool
    {
        return $this->source_kind === self::SOURCE_REDUCTION && !$this->isVoided();
    }

    // -- The kind

    /** A credit the business gave: it ends on an invoice or voided, never as cash. */
    public function isGoodwill(): bool
    {
        return $this->source_kind === self::SOURCE_GOODWILL;
    }

    /**
     * Why this credit cannot be paid out, or null when it can: the
     * sentence every refund path answers for a goodwill credit.
     */
    public function refundRefusal(): ?string
    {
        if (!$this->isGoodwill()) {
            return null;
        }

        return $this->reference_number . ' is a goodwill credit. ' . self::GOODWILL_LINE
            . ' Void it if it no longer stands.';
    }

    /** The kinds a person tells apart, for the list's pill, the export and the assistant. */
    public static function kinds(): array
    {
        return [
            self::SOURCE_GOODWILL    => 'Goodwill',
            self::SOURCE_REDUCTION   => "Client's money: scope reduction",
            self::SOURCE_OVERPAYMENT => "Client's money: overpayment",
            self::SOURCE_PAYMENT     => "Client's money: payment",
            ''                       => "Client's money: issued by hand",
        ];
    }

    public function kindLabel(): string
    {
        return self::kinds()[(string) ($this->source_kind ?? '')] ?? self::kinds()[''];
    }

    /**
     * The day the credit arose, 'Y-m-d': the day written on a credit
     * brought in from another product or made by a split, else the
     * day its row was created.
     */
    public function issuedDay(): string
    {
        $day = (string) ($this->issued_on ?? '');

        return $day !== '' && $day !== '0000-00-00'
            ? substr($day, 0, 10)
            : substr((string) ($this->created_at ?? ''), 0, 10);
    }

    /** The credit a split took this one from, or null. */
    public function splitParent(): ?self
    {
        $id = (int) ($this->split_from_id ?? 0);

        return $id > 0 ? self::find($id) : null;
    }

    /** @return static[] the credits a split made from this one */
    public function splitChildren(): array
    {
        return $this->id ? (static::repo()?->findSplitFrom((int) $this->id) ?? []) : [];
    }

    /**
     * Where the credited money went, in the client's terms. Read on
     * the memo and on the invoice document's revised total line.
     */
    public function dispositionLine(): string
    {
        return match ($this->status) {
            self::STATUS_REFUNDED => 'Refunded to you on ' . $this->formattedRefundedAt() . '.',
            self::STATUS_APPLIED  => 'Applied to invoice ' . $this->appliedInvoiceRef() . '.',
            self::STATUS_VOIDED   => 'This credit was cancelled.',
            // A goodwill credit is promised toward work, never as cash.
            default               => $this->isGoodwill()
                ? 'Held on your account toward future work.'
                : 'Held on your account. We will refund it on request, '
                  . 'or keep it on file toward future work.',
        };
    }

    public static function statuses(): array
    {
        return [
            self::STATUS_AVAILABLE => 'Available',
            self::STATUS_APPLIED   => 'Applied',
            self::STATUS_VOIDED    => 'Voided',
            self::STATUS_REFUNDED  => 'Refunded',
        ];
    }

    public function statusLabel(): string
    {
        return self::statuses()[$this->status]
            ?? ucfirst((string) ($this->status ?? ''));
    }

    // -- Display formatters

    public function formattedAmount(): string
    {
        $currency = Settings::string(
            SettingKeys::DEFAULT_CURRENCY, 'USD'
        );
        return FormatUtils::currency($this->amount, $currency);
    }

    public function clientName(): string
    {
        $client = AbstractClient::resolveById((int) ($this->client_id ?? 0));
        return $client?->title ?? '--';
    }

    public function clientUrl(): string
    {
        $client = AbstractClient::resolveById((int) ($this->client_id ?? 0));
        return $client?->adminEditUrl() ?? '';
    }

    public function sourceInvoiceRef(): string
    {
        return $this->invoiceRef((int) ($this->source_invoice_id ?? 0));
    }

    public function sourceInvoiceUrl(): string
    {
        return $this->invoiceUrl((int) ($this->source_invoice_id ?? 0));
    }

    public function appliedInvoiceRef(): string
    {
        return $this->invoiceRef((int) ($this->applied_invoice_id ?? 0));
    }

    public function appliedInvoiceUrl(): string
    {
        return $this->invoiceUrl((int) ($this->applied_invoice_id ?? 0));
    }

    /** The day the credit arose, for the detail view of one that was brought in or split. */
    public function formattedIssuedOn(): string
    {
        return FormatUtils::date($this->issuedDay());
    }

    public function formattedCreatedAt(): string
    {
        return $this->created_at
            ? FormatUtils::date($this->created_at, 'M j, Y g:i A')
            : '--';
    }

    public function formattedAppliedAt(): string
    {
        return $this->applied_at
            ? FormatUtils::date($this->applied_at, 'M j, Y g:i A')
            : '--';
    }

    public function formattedRefundedAt(): string
    {
        return $this->refunded_at
            ? FormatUtils::date($this->refunded_at, 'M j, Y g:i A')
            : '--';
    }

    /**
     * Disposition of a cashed-out credit: returned to card
     * (Stripe) or recorded manually. Empty until refunded.
     */
    public function refundMethodLabel(): string
    {
        return match ($this->refund_method) {
            'stripe' => 'Card (Stripe)',
            'other'  => 'Manual',
            default  => '--',
        };
    }

    /**
     * Resolve an invoice reference for display, falling back
     * to the id when the invoice can't be loaded.
     */
    private function invoiceRef(int $invoiceId): string
    {
        if (!$invoiceId) {
            return '--';
        }

        $invoice = Invoice::find($invoiceId);

        return $invoice
            ? ($invoice->reference_number ?? ('#' . $invoiceId))
            : ('#' . $invoiceId);
    }

    private function invoiceUrl(int $invoiceId): string
    {
        return $invoiceId
            ? admin_url('admin.php?page=tssg-invoice-edit&id=' . $invoiceId)
            : '';
    }

    // -- Repo wrappers

    /** @return static[] */
    public static function findAvailable(int $clientId): array
    {
        return static::repo()?->findAvailable($clientId) ?? [];
    }

    /** @return static[] */
    public static function findByAppliedInvoice(int $invoiceId): array
    {
        return static::repo()?->findByAppliedInvoice($invoiceId) ?? [];
    }

    public static function sumAvailable(int $clientId): float
    {
        return static::repo()?->sumAvailable($clientId) ?? 0.0;
    }

    /** @return static[] */
    public static function findBySourceInvoice(int $invoiceId, ?string $status = null): array
    {
        return static::repo()?->findBySourceInvoice($invoiceId, $status) ?? [];
    }

    public static function sumSourcedFrom(int $invoiceId, string $status): float
    {
        return static::repo()?->sumSourcedFrom($invoiceId, $status) ?? 0.0;
    }

    public static function sumSourcedAppliedElsewhere(int $invoiceId): float
    {
        return static::repo()?->sumSourcedAppliedElsewhere($invoiceId) ?? 0.0;
    }

    /** @return static[] */
    public static function findReductions(int $invoiceId): array
    {
        return static::repo()?->findReductions($invoiceId) ?? [];
    }

    /** @return static[] the available credits an invoice raised that are the client's money */
    public static function findRefundableFrom(int $invoiceId): array
    {
        return static::repo()?->findRefundableFrom($invoiceId) ?? [];
    }

    /** What the goodwill credits applied to an invoice come to. */
    public static function sumGoodwillApplied(int $invoiceId): float
    {
        return static::repo()?->sumGoodwillApplied($invoiceId) ?? 0.0;
    }

    public static function countAll(): int
    {
        return static::repo()?->countAll() ?? 0;
    }

    public static function countForClient(int $clientId): int
    {
        return static::repo()?->countForClient($clientId) ?? 0;
    }

    // -- Filters

    public static function getAvailableFilters(): array
    {
        return ['status', 'created_at_range'];
    }

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'status'           => self::statuses(),
            'created_at_range' => self::getDateRangeOptions(),
            default            => [],
        };
    }

    // -- Auto fields

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (!$this->id && empty($this->reference_number)) {
            $this->reference_number = $this->generateReferenceNumber();
        }

        if (!$this->id && empty($this->status)) {
            $this->status = self::STATUS_AVAILABLE;
        }

        if (!$this->id && empty($this->created_by)) {
            $this->created_by = get_current_user_id() ?: null;
        }

        if (!$this->id && empty($this->public_token)) {
            $this->public_token = $this->generatePublicToken();
        }
    }

    protected function meetsMinimumCriteria(): bool
    {
        return true;
    }

    /** Admin view URL for this credit note. */
    public function adminViewUrl(): string
    {
        if (!$this->id) {
            return '';
        }

        return admin_url('admin.php?page=tssg-credit-note-view&id=' . $this->id);
    }

    /** Client-facing credit memo URL. */
    public function publicUrl(): string
    {
        if (!$this->public_token) {
            return '';
        }

        return home_url(user_trailingslashit('tssg/memo/' . $this->public_token));
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return CreditNoteRepository::class;
    }

    /**
     * A credit note is voided, never deleted: deleted, the credit it
     * applied would stay counted on its invoice with nothing behind it.
     * The list handler takes its class from the request, so the rule
     * is said here, where that handler asks before a trash or a
     * permanent delete.
     */
    public function deleteRefusal(): ?string
    {
        return 'A credit note is never deleted. Void it instead.';
    }
}
