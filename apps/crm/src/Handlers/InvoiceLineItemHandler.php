<?php
// src/Handlers/InvoiceLineItemHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\InvoiceLineItem;
use TSSG\Works\Crm\Repository\ProposalLineItemRepository;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Handlers\AbstractLineItemHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Invoice line item operations. Delegates totals
 * recomputation to InvoiceService. Adds import-from-
 * proposal as a custom route.
 */
final class InvoiceLineItemHandler extends AbstractLineItemHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_invoice_line_item';
    }

    protected static function actions(): array
    {
        return ['tssg_invoice_line_item' => 'route'];
    }

    protected static function childModelClass(): string
    {
        return InvoiceLineItem::class;
    }

    protected static function parentIdName(): string
    {
        return 'invoice_id';
    }

    protected static function childIdName(): string
    {
        return 'item_id';
    }

    protected static function maxChildren(): int
    {
        return 100;
    }

    protected static function childLabel(): string
    {
        return 'line item';
    }

    protected static function rowPlaceholder(): string
    {
        return 'e.g. Web Development';
    }

    // -- Custom routes

    protected static function customRoutes(string $actionType): ?array
    {
        return match ($actionType) {
            'import' => self::importFromProposal(),
            default  => null,
        };
    }

    // -- Hooks

    protected static function afterSave(object $child, string $field, array $payload): array
    {
        $payload['amount'] = $child->computeAmount();
        $payload['totals'] = self::refreshTotals((int) $child->invoice_id);

        return $payload;
    }

    protected static function afterDelete(object $child, array $payload): array
    {
        $payload['totals'] = self::refreshTotals((int) $child->invoice_id);

        return $payload;
    }

    // -- Import from proposal

    private static function importFromProposal(): array
    {
        $invoiceId  = self::requireInt('invoice_id');
        $proposalId = self::requireInt('proposal_id');

        $invoice = Invoice::find($invoiceId);
        if (!$invoice) {
            throw new AjaxException('Invoice not found.', 404);
        }

        $proposalRepo  = new ProposalLineItemRepository();
        $proposalItems = $proposalRepo->findByProposal($proposalId);

        if (empty($proposalItems)) {
            throw new AjaxException('No line items found on that proposal.');
        }

        $invoiceRepo = InvoiceLineItem::repo();
        $invoiceRepo->deleteByInvoice($invoiceId);

        $imported = [];
        $sort     = 0;

        foreach ($proposalItems as $pItem) {
            if (
                empty(trim($pItem->title ?? ''))
                && empty(trim($pItem->description ?? ''))
                && (float) ($pItem->amount ?? 0) == 0
            ) {
                continue;
            }

            $item = new InvoiceLineItem();
            $item->invoice_id         = $invoiceId;
            $item->title              = $pItem->title;
            $item->description        = $pItem->description;
            $item->quantity           = $pItem->quantity;
            $item->rate               = $pItem->rate;
            $item->use_quantity_rate  = $pItem->use_quantity_rate ? 1 : 0;
            $item->amount             = $pItem->computeAmount();
            $item->sort_order         = $sort++;
            $item->source_proposal_id = $proposalId;

            if ($item->save()) {
                $imported[] = [
                    'id'                 => $item->id,
                    'title'              => $item->title,
                    'description'        => $item->description,
                    'quantity'           => $item->quantity,
                    'rate'               => $item->rate,
                    'use_quantity_rate'  => (bool) $item->use_quantity_rate,
                    'amount'             => $item->computeAmount(),
                    'sort_order'         => $item->sort_order,
                    'source_proposal_id' => $proposalId,
                ];
            }
        }

        $totals = self::refreshTotals($invoiceId);

        return [
            'message' => count($imported) . ' line items imported.',
            'items'   => $imported,
            'totals'  => $totals,
            'count'   => count($imported),
        ];
    }

    /**
     * Recompute totals via InvoiceService and return a
     * snapshot for the JS to consume.
     */
    private static function refreshTotals(int $invoiceId): array
    {
        $invoice = Invoice::find($invoiceId);
        if (!$invoice) {
            return [];
        }

        InvoiceService::recomputeTotals($invoice);
        $invoice = Invoice::find($invoiceId);

        return [
            'subtotal'    => (float) ($invoice->subtotal ?? 0),
            'tax_amount'  => (float) ($invoice->tax_amount ?? 0),
            'total'       => (float) ($invoice->total ?? 0),
            'balance_due' => (float) ($invoice->balance_due ?? 0),
        ];
    }
}
