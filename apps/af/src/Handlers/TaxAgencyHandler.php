<?php
// src/Handlers/TaxAgencyHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\TaxAgency;
use TSSG\Works\Af\Tax\TaxService;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * An agency's actions (modules/taxes.md 6), a Works Admin's: the
 * agency modal's Create, which makes the agency and its sub-account
 * of Sales Tax Payable, and Archive and Restore from the agency page.
 * Each is a TaxService call; its refusal is a sentence the person
 * reads (LedgerException), answered as it is. The agency's own fields
 * autosave through core's ModelSaveHandler.
 */
final class TaxAgencyHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_af_tax_agency';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_tax_agency_create'  => 'create',
            'tssg_af_tax_agency_archive' => 'archive',
            'tssg_af_tax_agency_restore' => 'restore',
        ];
    }

    /** POST: name, cadence, due_day. The answer carries what a picker needs to select the new agency. */
    public static function create(): array
    {
        $name    = trim(self::requireString('name'));
        $cadence = self::optionalKey('cadence', TaxAgency::CADENCE_QUARTERLY);
        $dueDay  = self::optionalInt('due_day', 20);

        try {
            $agency = (new TaxService())->createAgency($name, $cadence, $dueDay, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return [
            'message' => 'Agency added.',
            'id'      => (int) $agency->id,
            'name'    => $agency->displayTitle(),
            'url'     => $agency->adminEditUrl(),
        ];
    }

    public static function archive(): array
    {
        $agency = self::requireModel(TaxAgency::class, 'agency_id');

        try {
            (new TaxService())->archiveAgency($agency, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Agency archived.', 'archived' => true];
    }

    public static function restore(): array
    {
        $agency = self::requireModel(TaxAgency::class, 'agency_id');

        try {
            (new TaxService())->restoreAgency($agency, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Agency restored.', 'archived' => false];
    }
}
