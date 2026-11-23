<?php
// src/Handlers/LedgerPanelHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Components\ClientBalancePanel;
use TSSG\Works\Af\Components\InvoiceLedgerPanel;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Repository\PostingRepository;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\BillingSource;
use TSSG\Works\Handlers\AbstractAjaxHandler;

/**
 * The Ledger panel on a CRM invoice and the Balance panel on a client,
 * drawn again for core's app panel refresh (core REFRESH.md, App panel
 * pattern; modules/ledger.md 6 and 7): activity-refresh.js posts the
 * panel's model_id after the page changes it and swaps the whole panel
 * for the answer. Each answers '' when the person may not see the panel
 * (no Books grant), which takes it away. Read-only, at the core tier: a
 * Works User reads both panels, and the grant is the gate. The invoice's
 * reference comes from the server, never the page: the CRM's snapshot,
 * or for a draft or a trashed invoice the reference Books last posted it
 * under.
 */
final class LedgerPanelHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_af_ledger_panel';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_invoice_ledger_panel' => 'invoicePanel',
            'tssg_af_client_balance_panel' => 'clientPanel',
        ];
    }

    /** POST: model_id, the invoice. */
    public static function invoicePanel(): array
    {
        $invoiceId = self::requireInt('model_id');
        $panel     = new InvoiceLedgerPanel($invoiceId, self::invoiceReference($invoiceId));

        return ['html' => $panel->shouldRender() ? tssg_works_render_view($panel->render(), $panel->data()) : ''];
    }

    /** POST: model_id, the client. */
    public static function clientPanel(): array
    {
        $panel = new ClientBalancePanel(self::requireInt('model_id'));

        return ['html' => $panel->shouldRender() ? tssg_works_render_view($panel->render(), $panel->data()) : ''];
    }

    private static function invoiceReference(int $invoiceId): string
    {
        $source   = Apps::provider(BillingSource::class);
        $snapshot = $source instanceof BillingSource ? $source->snapshot(Posting::SOURCE_INVOICE, $invoiceId) : null;

        if ($snapshot !== null) {
            return $snapshot->reference;
        }

        $posting = (new PostingRepository())->latestPosted(Posting::SOURCE_INVOICE, $invoiceId);

        return $posting instanceof Posting ? trim((string) ($posting->reference ?? '')) : '';
    }
}
