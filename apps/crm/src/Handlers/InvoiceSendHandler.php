<?php
// src/Handlers/InvoiceSendHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Handlers\AbstractDocumentSendHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Invoice send, resend, and preview, and the two status actions
 * that stand with them on the invoice's page, on the same nonce:
 * Mark as Sent, the invoice issued as it is dated with no email
 * (InvoiceService::markSent()), and Cancel Invoice, a sent invoice
 * with nothing on it called off (InvoiceService::cancel()). Each
 * has the sentence its confirm asks (mark_sent_ask, cancel_ask),
 * read as the button is pressed.
 *
 * Cancel is final, so beyond the handler's tier it asks for the
 * tier that may delete an invoice (CrmApp::deleteCaps()).
 */
final class InvoiceSendHandler extends AbstractDocumentSendHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_invoice_send';
    }

    protected static function actions(): array
    {
        return ['tssg_invoice_send' => 'route'];
    }

    public static function route(): array
    {
        return match (self::optionalKey('action_type')) {
            'mark_sent'     => self::markSent(),
            'mark_sent_ask' => self::markSentAsk(),
            'cancel'        => self::cancel(),
            'cancel_ask'    => self::cancelAsk(),
            default         => parent::route(),
        };
    }

    /**
     * What Mark as Sent's confirm asks, read as the button is pressed:
     * the sentence names the issue date and whether a reminder
     * follows, and both may have been edited since the page loaded.
     */
    private static function markSentAsk(): array
    {
        $invoice = self::loadDocument();

        if (!$invoice->canSend()) {
            throw new AjaxException('Only an invoice that has not been sent can be marked as sent.');
        }

        return ['ask' => InvoiceService::markSentQuestion($invoice)];
    }

    private static function markSent(): array
    {
        $invoice = self::loadDocument();
        self::recomputeTotals($invoice);
        $invoice = self::loadDocument();

        $result = InvoiceService::markSent($invoice);
        if (!$result['success']) {
            throw new AjaxException($result['message']);
        }

        return [
            'message' => $result['message'],
            'url'     => $result['url'] ?? '',
            'status'  => $invoice->status,
            'sent_at' => $invoice->sent_at,
        ];
    }

    /**
     * What Cancel Invoice's confirm asks, or the sentence that says
     * why this invoice cannot be cancelled and what to do instead,
     * read as the button is pressed: a payment may have landed since
     * the page loaded.
     */
    private static function cancelAsk(): array
    {
        $invoice = self::cancellable();

        return ['ask' => InvoiceService::cancelQuestion($invoice)];
    }

    private static function cancel(): array
    {
        $invoice = self::cancellable();

        $result = InvoiceService::cancel($invoice);
        if (!$result['success']) {
            throw new AjaxException($result['message']);
        }

        return ['message' => $result['message'], 'status' => $invoice->status];
    }

    /** The invoice, for a person who may cancel one, once nothing refuses it. */
    private static function cancellable(): Invoice
    {
        if (!current_user_can(Access::deleteCapabilityForModel(Invoice::class))) {
            throw new AjaxException('Only a manager can cancel an invoice.', 403);
        }

        $invoice = self::loadDocument();

        $refusal = InvoiceService::cancelRefusal($invoice);
        if ($refusal !== null) {
            throw new AjaxException($refusal);
        }

        return $invoice;
    }

    protected static function loadDocument(): Invoice
    {
        $id = self::requireInt('invoice_id');
        return Invoice::find($id)
            ?? throw new AjaxException('Invoice not found.', 404);
    }

    /**
     * Only an invoice still open is recomputed before a preview or a
     * send: a look at a paid one was a write, at today's Charge tax
     * switch, which could strip the tax from what the client paid
     * (security pass 5, R7 C6).
     */
    protected static function recomputeTotals(object $doc): void
    {
        if ($doc instanceof Invoice && !$doc->isTerminal() && !$doc->isDeleted()) {
            InvoiceService::recomputeTotals($doc);
        }
    }

    protected static function renderDocument(object $doc): string
    {
        return InvoiceService::renderDocument($doc);
    }

    /**
     * A person's Send to an address marked bounced is refused with
     * the sentence that says how the mark is cleared, before the
     * invoice is stamped sent (InvoiceService::bounceRefusal()).
     */
    protected static function sendDocument(object $doc): array
    {
        $held = InvoiceService::bounceRefusal($doc);

        return $held !== null
            ? ['success' => false, 'message' => $held]
            : InvoiceService::send($doc);
    }
}
