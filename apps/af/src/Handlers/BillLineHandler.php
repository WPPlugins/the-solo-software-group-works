<?php
// src/Handlers/BillLineHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Components\DocumentLines;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\BillLine;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Handlers\AbstractLineItemHandler;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Utils\FormatUtils;

/**
 * The bill editor's line cards (modules/expenses.md 6), core's
 * AbstractLineItemHandler over BillLine: save, add, delete, undo
 * delete and reorder, each settling the bill so its totals, its draft
 * state and its posting follow. A bill with payments, a voided bill
 * and one behind the lock date refuse every line action with their
 * sentences before anything moves. A new card renders through
 * x-tssg.document-lines' card, so the handler and the editor draw the
 * same markup.
 */
final class BillLineHandler extends AbstractLineItemHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_af_bill_line';
    }

    protected static function actions(): array
    {
        return ['tssg_af_bill_line' => 'route'];
    }

    protected static function childModelClass(): string
    {
        return BillLine::class;
    }

    protected static function parentIdName(): string
    {
        return 'bill_id';
    }

    protected static function childIdName(): string
    {
        return 'line_id';
    }

    protected static function maxChildren(): int
    {
        return 100;
    }

    protected static function childLabel(): string
    {
        return 'line';
    }

    protected static function rowPlaceholder(): string
    {
        return 'e.g. Framing lumber';
    }

    // -- Routing

    /**
     * The bill's lock, void and payments rules hold for every line
     * action, and a line an invoice took stays as it is until the
     * invoice line is removed (round E), before the base routes it.
     */
    public static function route(): array
    {
        $bill = self::parentOfRequest();
        if ($bill instanceof Bill) {
            $refusal = $bill->lockRefusal() ?? ($bill->isVoid() ? $bill->referenceLabel() . ' is void.' : null) ?? $bill->paymentsRefusal(true);
            if ($refusal !== null) {
                throw new AjaxException($refusal, 400);
            }
        }

        $billed = self::lineOfRequest()?->billedRefusal();
        if ($billed !== null) {
            throw new AjaxException($billed, 400);
        }

        return parent::route();
    }

    /** The line a save or a delete names, null for an add or a reorder. */
    private static function lineOfRequest(): ?BillLine
    {
        $lineId = self::optionalInt(self::childIdName());
        $line   = $lineId > 0 ? BillLine::find($lineId) : null;

        return $line instanceof BillLine ? $line : null;
    }

    /**
     * The bill the posted line belongs to, trashed line or not; for
     * an add or a reorder, which name no line, the bill the request
     * names. The line's own bill comes first: a bill id posted beside
     * a line id is not what is about to change.
     */
    private static function parentOfRequest(): ?Bill
    {
        $lineId = self::optionalInt(self::childIdName());
        $line   = $lineId > 0 ? BillLine::findAny($lineId) : null;

        if ($line instanceof BillLine) {
            return $line->bill_id ? Bill::findAny((int) $line->bill_id) : null;
        }

        $billId = self::optionalInt(self::parentIdName());

        return $billId > 0 ? Bill::find($billId) : null;
    }

    // -- Hooks

    /**
     * A new card starts with nothing on it; the account is a plain
     * column, 0 while unset. The first card of a bill that already
     * names a vendor (one opened from the vendor's page) starts on the
     * vendor's default category (modules/vendors.md 4), as the editor
     * fills a card the moment a vendor is picked; a card Add line adds
     * is the person's to categorise.
     */
    protected static function initChild(object $child, int $parentId, int $sortOrder): void
    {
        parent::initChild($child, $parentId, $sortOrder);

        $child->account_id = self::firstCardCategory($parentId);
        $child->amount     = '0.00';
    }

    /** The vendor's default category for the first card of a bill with a vendor, else 0. */
    private static function firstCardCategory(int $billId): int
    {
        $bill = Bill::find($billId);
        if (!$bill instanceof Bill || (int) ($bill->vendor_id ?? 0) <= 0 || BillLine::findByBill($billId) !== []) {
            return 0;
        }

        return Vendor::find((int) $bill->vendor_id)?->defaultCategoryId() ?? 0;
    }

    /** The new card as the editor draws every card. */
    protected static function renderNewRow(object $child): string
    {
        return tssg_works_render_view('admin.modules.expenses.partials.document-line', DocumentLines::rowData($child, DocumentLines::KIND_BILL));
    }

    protected static function afterSave(object $child, string $field, array $payload): array
    {
        return self::withTotals($child, $payload);
    }

    protected static function afterAdd(object $child, int $existingCount, array $payload): array
    {
        return self::withTotals($child, $payload);
    }

    /** The model's save hook settled the parent on a save; a delete or an undo is a repository write, so the parent is settled here. */
    protected static function afterDelete(object $child, array $payload): array
    {
        $bill = $child instanceof BillLine ? $child->bill() : null;
        $bill?->settle();

        return self::withTotals($child, $payload);
    }

    protected static function afterReorder(int $parentId, array $payload): array
    {
        $bill = Bill::find($parentId);
        if ($bill instanceof Bill) {
            $payload += self::totals($bill);
        }

        return $payload;
    }

    private static function withTotals(object $child, array $payload): array
    {
        $bill = $child instanceof BillLine ? $child->bill() : null;
        $payload += ['amount' => (string) ($child->amount ?? '0')];

        return $bill instanceof Bill ? $payload + self::totals($bill) : $payload;
    }

    /** The figures the editor's totals region paints after a line changed, in Books' arithmetic. */
    private static function totals(Bill $bill): array
    {
        $bill = Bill::find((int) $bill->id) ?? $bill;
        $code = $bill->currency();

        return [
            'totals'       => [
                'subtotal_label' => FormatUtils::currency($bill->subtotal()->toDecimal(), $code),
                'tax_label'      => FormatUtils::currency($bill->taxAmount()->toDecimal(), $code),
                'total_label'    => FormatUtils::currency($bill->total()->toDecimal(), $code),
                'paid_label'     => FormatUtils::currency($bill->amountPaid()->toDecimal(), $code),
                'credits_label'  => FormatUtils::currency($bill->creditsApplied()->toDecimal(), $code),
                'balance_label'  => FormatUtils::currency($bill->balanceDue()->toDecimal(), $code),
            ],
            'status'       => (string) $bill->status,
            'status_label' => $bill->statusLabel(),
            'is_draft'     => $bill->isDraft(),
            'reference'    => (string) ($bill->reference ?? ''),
            'title'        => $bill->displayTitle(),
        ];
    }
}
