<?php
// src/Repository/InvoiceLineItemRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\InvoiceLineItem;
use TSSG\Works\Repository\Traits\HasOrderedChildren;
use TSSG\Works\Repository\AbstractRepository;

/**
 * Repository for invoice line items.
 *
 * Ordered-child CRUD via HasOrderedChildren trait.
 * Custom methods: clone, sum, and positive-check.
 */
final class InvoiceLineItemRepository extends AbstractRepository
{
    use HasOrderedChildren;

    protected string $table = 'tssg_crm_invoice_line_items';
    protected ?string $modelClass = InvoiceLineItem::class;

    protected function parentForeignKey(): string
    {
        return 'invoice_id';
    }

    /** Domain alias for findByParent. */
    public function findByInvoice(int $invoiceId): array
    {
        return $this->findByParent($invoiceId);
    }

    /** Domain alias for deleteByParent. */
    public function deleteByInvoice(int $invoiceId): int
    {
        return $this->deleteByParent($invoiceId);
    }

    /**
     * Clone all line items from one invoice to another.
     * Used for duplicate and consolidation.
     *
     * @return int Number of items cloned
     */
    public function cloneForInvoice(int $sourceInvoiceId, int $targetInvoiceId): int
    {
        $items = $this->findByParent($sourceInvoiceId);
        $count = 0;

        foreach ($items as $item) {
            $clone = new InvoiceLineItem($item->toArray());
            $clone->id         = null;
            $clone->invoice_id = $targetInvoiceId;
            $clone->created_at = null;
            $clone->updated_at = null;
            $clone->deleted_at = null;

            if ($clone->save()) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Sum of amounts for non-deleted items.
     */
    public function sumForInvoice(int $invoiceId): float
    {
        $total = $this->aggregate(
            $this->query()
                ->excludeDeleted()
                ->filter('invoice_id', $invoiceId),
            'SUM',
            'amount'
        );

        return round((float) $total, 2);
    }

    /**
     * Whether an invoice has at least one line item with
     * amount > 0. Used by meetsMinimumCriteria checks.
     */
    public function hasPositiveLineItem(int $invoiceId): bool
    {
        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->filter('invoice_id', $invoiceId)
                ->filter('amount', 0, '>')
        ) > 0;
    }

    /**
     * Line items for a batch of invoices in one query, grouped
     * by invoice id in sort_order, for the export presets.
     *
     * @param int[] $invoiceIds
     * @return array<int, InvoiceLineItem[]> keyed by invoice_id
     */
    public function findByInvoiceIds(array $invoiceIds): array
    {
        $invoiceIds = array_values(array_filter(array_map('intval', $invoiceIds)));
        if (empty($invoiceIds)) {
            return [];
        }

        $items = $this->execute(
            $this->query()
                ->excludeDeleted()
                ->wherePrepared(
                    'invoice_id IN (' . implode(',', array_fill(0, count($invoiceIds), '%d')) . ')',
                    ...$invoiceIds
                )
                ->sortBy('sort_order', 'ASC')
        );

        $map = [];
        foreach ($items as $item) {
            $map[(int) $item->invoice_id][] = $item;
        }

        return $map;
    }
}