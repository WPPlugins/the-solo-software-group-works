<?php
// src/Repository/InvoiceLineItemRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the exception
// is caught by the upgrade runner and recorded; it is never written into HTML.

use TSSG\Works\Crm\Model\InvoiceLineItem;
use TSSG\Works\Crm\Repository\Traits\WritesLineTax;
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
    use WritesLineTax;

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
            $clone->copyTaxFrom($item);

            if ($clone->save()) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * 3.0.0 (CrmUpgradeSteps::backfillLineKinds()): the late fee
     * task's lines take their kind. Until per-line tax the task knew
     * them by a title that starts with "Late Fee", so that is the
     * one time a title is matched; LIKE compares as the task's
     * stripos() did under the tables' collation. A line that already
     * has a kind is left alone, so a second run changes nothing.
     *
     * @return int rows changed
     */
    public function markLateFeeLines(): int
    {
        $result = $this->db->query($this->db->prepare(
            'UPDATE %i
                SET line_kind = %s,
                    updated_at = updated_at
              WHERE line_kind = %s
                AND title LIKE %s',
            $this->table,
            InvoiceLineItem::KIND_LATE_FEE,
            InvoiceLineItem::KIND_TEXT,
            $this->db->esc_like('Late Fee') . '%'
        ));

        if ($result === false) {
            throw new \RuntimeException('Late fee kind backfill failed: ' . $this->db->last_error);
        }

        return (int) $result;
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
     * The live Previous Balance lines that carry an invoice's balance,
     * the newest carrying invoice first (InvoiceCarryForward::settle()).
     *
     * @return InvoiceLineItem[]
     */
    public function findCarrying(int $earlierId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('line_kind', InvoiceLineItem::KIND_CARRY_FORWARD)
                ->filter('carried_from_id', $earlierId)
                ->sortBy('invoice_id', 'DESC')
        );
    }

    /**
     * The live Previous Balance lines an invoice holds that still name
     * the invoice they carry.
     *
     * @return InvoiceLineItem[]
     */
    public function findCarryLines(int $invoiceId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('line_kind', InvoiceLineItem::KIND_CARRY_FORWARD)
                ->filter('invoice_id', $invoiceId)
                ->where('carried_from_id IS NOT NULL')
                ->sortBy('sort_order', 'ASC')
        );
    }

    /**
     * The live Previous Balance lines a write to an invoice can move:
     * the ones it holds and the ones that carry its balance, in one
     * read, since the model asks after every save.
     *
     * @return InvoiceLineItem[]
     */
    public function findCarryLinesAround(int $invoiceId): array
    {
        return $this->execute(
            $this->query()
                ->excludeDeleted()
                ->filter('line_kind', InvoiceLineItem::KIND_CARRY_FORWARD)
                ->wherePrepared('(invoice_id = %d OR carried_from_id = %d)', $invoiceId, $invoiceId)
        );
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