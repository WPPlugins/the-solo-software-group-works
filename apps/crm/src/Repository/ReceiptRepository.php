<?php
// src/Repository/ReceiptRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Receipt;
use TSSG\Works\Crm\Database\Tables\InvoiceTable;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Repository\SearchJoin;

/**
 * Repository for receipt records.
 *
 * Lookup by payment, invoice, and public token.
 * Search for the admin receipt list page.
 *
 * No draft column. Soft-deletable for admin correction.
 */
final class ReceiptRepository extends AbstractRepository
{
    protected string $table = 'tssg_crm_receipts';
    protected ?string $modelClass = Receipt::class;

    /**
     * No draft column -- skip draft modes entirely.
     */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
        match ($viewMode) {
            'trash' => $query->where('deleted_at IS NOT NULL'),
            default => $query->excludeDeleted(),
        };
    }

    /**
     * All receipts for an invoice.
     *
     * @return Receipt[]
     */
    public function findByInvoice(int $invoiceId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('invoice_id', $invoiceId)
                ->sortBy('created_at', 'ASC')
        );
    }

    /**
     * Find a receipt by its public token.
     */
    public function findByToken(string $token): ?Receipt
    {
        return $this->findOneBy('public_token', $token, true);
    }

    /**
     * Count all non-deleted receipts (for list page pill badge).
     */
    public function countAll(): int
    {
        return $this->executeCount(
            $this->query()->excludeDeleted()
        );
    }

    // -- Search

    protected function searchConfig(): SearchConfig
    {
        $invoices = InvoiceTable::tableName();

        return new SearchConfig(
            columns: ['reference_number', 'method_detail'],
            joins: [
                new SearchJoin('LEFT JOIN %i i ON i.id = t.invoice_id', $invoices, ['i.reference_number']),
            ],
            dateFields: ['created_at', 'updated_at', 'sent_at', 'viewed_at'],
        );
    }
}
