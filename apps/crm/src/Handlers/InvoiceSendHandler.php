<?php
// src/Handlers/InvoiceSendHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Handlers\AbstractDocumentSendHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Invoice send, resend, and preview.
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

    protected static function loadDocument(): Invoice
    {
        $id = self::requireInt('invoice_id');
        return Invoice::find($id)
            ?? throw new AjaxException('Invoice not found.', 404);
    }

    protected static function recomputeTotals(object $doc): void
    {
        InvoiceService::recomputeTotals($doc);
    }

    protected static function renderDocument(object $doc): string
    {
        return InvoiceService::renderDocument($doc);
    }

    protected static function sendDocument(object $doc): array
    {
        return InvoiceService::send($doc);
    }
}
