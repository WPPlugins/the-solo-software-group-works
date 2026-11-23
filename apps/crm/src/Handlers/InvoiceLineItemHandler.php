<?php
// src/Handlers/InvoiceLineItemHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Components\LineItemRow;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\InvoiceLineItem;
use TSSG\Works\Crm\Repository\ProposalLineItemRepository;
use TSSG\Works\Crm\Service\CreditNoteService;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Crm\Traits\AppliesLibraryItems;
use TSSG\Works\Handlers\AbstractLineItemHandler;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\ValidationError;

/**
 * Invoice line item operations. Delegates totals
 * recomputation to InvoiceService. Adds import-from-
 * proposal as a custom route, and warns when a line goes
 * negative while the client holds a deposit no invoice uses.
 * The Item field's two routes are AppliesLibraryItems'.
 */
final class InvoiceLineItemHandler extends AbstractLineItemHandler
{
    use AppliesLibraryItems;

    /** The fields whose save can turn a line's amount negative. */
    private const AMOUNT_FIELDS = ['amount', 'rate', 'quantity', 'use_quantity_rate'];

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

    /** A new row carries the taxable switch, disabled for a tax-exempt client, and the Item field. */
    protected static function rowViewData(object $child): array
    {
        return LineItemRow::taxViewData($child) + LineItemRow::itemViewData($child);
    }

    // -- Custom routes

    protected static function customRoutes(string $actionType): ?array
    {
        return match ($actionType) {
            'import' => self::importFromProposal(),
            default  => self::itemRoute($actionType),
        };
    }

    // -- Hooks

    protected static function afterSave(object $child, string $field, array $payload): array
    {
        $payload['amount'] = $child->computeAmount();
        $payload['totals'] = self::refreshTotals((int) $child->invoice_id);

        return self::mergeWarning($payload, self::depositWarning($child, $field, $payload));
    }

    protected static function afterDelete(object $child, array $payload): array
    {
        $payload['totals'] = self::refreshTotals((int) $child->invoice_id);

        return $payload;
    }

    // -- Deposit warning

    /**
     * A negative line on an invoice whose client holds a deposit no
     * invoice uses is most often that deposit typed as a line, which
     * leaves the deposit unapplied and the sale short. The save stands;
     * the warning, under the field, points at Apply Deposit (INVOICES.md,
     * Deposit Chain). Only deposits in the invoice's currency count.
     */
    private static function depositWarning(object $child, string $field, array $payload): true|ValidationError
    {
        if (empty($payload['changed']) || !in_array($field, self::AMOUNT_FIELDS, true) || $child->computeAmount() >= 0) {
            return true;
        }

        $invoice = Invoice::find((int) $child->invoice_id);
        if (!$invoice instanceof Invoice || !$invoice->client_id || (int) $invoice->is_deposit === 1) {
            return true;
        }

        $currency = $invoice->effectiveCurrency();
        $deposits = [];
        foreach (Invoice::findUnappliedDeposits((int) $invoice->client_id) as $row) {
            if ($row['invoice']->effectiveCurrency() === $currency) {
                $deposits[] = $row['invoice'];
            }
        }

        if ($deposits === []) {
            return true;
        }

        $first = $deposits[0];
        $more  = count($deposits) - 1;
        $named = 'deposit ' . $first->reference_number
            . ' (' . FormatUtils::currency((float) $first->total, $currency) . ')'
            . ($more > 0 ? ' and ' . $more . ' more' : '');

        return ValidationError::warning(
            $field,
            'This client has ' . $named . ' not applied to an invoice. Use Apply Deposit instead of a negative line.'
        );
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

        // An import replaces every line the invoice has, so it asks
        // what a single delete asks: a settled invoice keeps its
        // lines. And the lines come from a proposal of the invoice's
        // own client, the only ones the page offers (core's
        // SECURITY.md, rule 14). Until pass 5 of the security review
        // the request named any invoice and any proposal, and a paid
        // invoice's lines were deleted for good and written over.
        self::assertParentOpen($invoiceId);

        $proposal = AbstractProposal::resolveById($proposalId);
        if (!$proposal || (int) $proposal->client_id !== (int) $invoice->client_id) {
            throw new AjaxException('Choose a proposal of this invoice\'s client.');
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
            $item->copyTaxFrom($pItem);

            if ($item->save()) {
                $imported[] = [
                    'id'                 => $item->id,
                    'title'              => $item->title,
                    'description'        => $item->description,
                    'quantity'           => $item->quantity,
                    'rate'               => $item->rate,
                    'use_quantity_rate'  => (bool) $item->use_quantity_rate,
                    'amount'             => $item->computeAmount(),
                    'taxable'            => $item->isTaxable(),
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

        // A total that fell below the goodwill credit on the invoice
        // gives the surplus back to the account, as goodwill
        // (CREDIT_NOTES.md, Two kinds of credit).
        if (class_exists(CreditNoteService::class)) {
            $invoice = CreditNoteService::releaseGoodwill($invoice);
        }

        return [
            'subtotal'    => (float) ($invoice->subtotal ?? 0),
            'tax_amount'  => (float) ($invoice->tax_amount ?? 0),
            'total'       => (float) ($invoice->total ?? 0),
            'balance_due' => (float) ($invoice->balance_due ?? 0),
        ];
    }
}
