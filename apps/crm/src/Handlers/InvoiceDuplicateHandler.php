<?php
// src/Handlers/InvoiceDuplicateHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * Duplicate an invoice for re-billing. Thin wrapper around
 * InvoiceService::duplicate() -- the service handles line
 * item cloning (skipping carry-forward), totals recompute,
 * activity log entries on both source and clone.
 */
final class InvoiceDuplicateHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_invoice_duplicate';
    }

    protected static function actions(): array
    {
        return ['tssg_invoice_duplicate' => 'handle'];
    }

    public static function handle(): array
    {
        $source = self::requireModel(Invoice::class, 'invoice_id');

        try {
            $result = InvoiceService::duplicate($source);
        } catch (\RuntimeException $e) {
            throw new AjaxException($e->getMessage());
        }

        return [
            'edit_url' => $result['edit_url'],
            'message'  => $result['message'],
        ];
    }
}
