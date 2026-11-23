<?php
// src/Handlers/TaxRateHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\TaxAgency;
use TSSG\Works\Af\Model\TaxRate;
use TSSG\Works\Af\Model\TaxRateComponent;
use TSSG\Works\Af\Tax\TaxService;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Utils\FormatUtils;

/**
 * A rate's actions (modules/taxes.md 6), a Works Admin's, since a
 * rate decides what every new invoice charges: Set up sales tax, the
 * rate modal's Create, Make default, Archive and Restore, and the
 * five moves on a rate's parts. A percentage and a date arrive as the
 * strings a person typed and TaxService holds them to its rules, so
 * no float is made on the way; each refusal is a sentence the person
 * reads (LedgerException), answered as it is. The rate's name
 * autosaves through core's ModelSaveHandler.
 */
final class TaxRateHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_af_tax_rate';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_tax_setup'        => 'setUp',
            'tssg_af_tax_rate_create'  => 'create',
            'tssg_af_tax_rate_default' => 'makeDefault',
            'tssg_af_tax_rate_archive' => 'archive',
            'tssg_af_tax_rate_restore' => 'restore',
            'tssg_af_tax_part_add'     => 'addPart',
            'tssg_af_tax_part_save'    => 'savePart',
            'tssg_af_tax_part_change'  => 'changePercentage',
            'tssg_af_tax_part_end'     => 'endPart',
            'tssg_af_tax_part_remove'  => 'removePart',
        ];
    }

    // -- Rates

    /** POST: agency_name, cadence, due_day, rate_name, percent. The first agency and rate, then Assign over what already posted. */
    public static function setUp(): array
    {
        $agencyName = trim(self::requireString('agency_name'));
        $cadence    = self::optionalKey('cadence', TaxAgency::CADENCE_QUARTERLY);
        $dueDay     = self::optionalInt('due_day', 20);
        $rateName   = trim(self::requireString('rate_name'));
        $percent    = trim(self::requireString('percent'));

        try {
            $rate = (new TaxService())->setUp($agencyName, $cadence, $dueDay, $rateName, $percent, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Sales tax is set up.', 'id' => (int) $rate->id, 'url' => admin_url('admin.php?page=tssg-taxes&tab=rates')];
    }

    /** POST: name, percent, agency_id, from. */
    public static function create(): array
    {
        $name     = trim(self::requireString('name'));
        $percent  = trim(self::requireString('percent'));
        $agencyId = self::requireInt('agency_id');
        $from     = trim(self::requireString('from'));

        try {
            $rate = (new TaxService())->createRate($name, $percent, $agencyId, $from, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return [
            'message' => 'Rate added.',
            'id'      => (int) $rate->id,
            'name'    => $rate->displayTitle(),
            'default' => $rate->isDefault(),
            'url'     => $rate->adminEditUrl(),
        ];
    }

    public static function makeDefault(): array
    {
        $rate = self::requireModel(TaxRate::class, 'rate_id');

        try {
            (new TaxService())->makeDefault($rate, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => $rate->displayTitle() . ' is the default. New invoices start at ' . $rate->percentLabel() . '.'];
    }

    public static function archive(): array
    {
        $rate = self::requireModel(TaxRate::class, 'rate_id');

        try {
            (new TaxService())->archiveRate($rate, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Rate archived.', 'archived' => true];
    }

    public static function restore(): array
    {
        $rate = self::requireModel(TaxRate::class, 'rate_id');

        try {
            (new TaxService())->restoreRate($rate, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Rate restored.', 'archived' => false];
    }

    // -- Parts

    /** POST: rate_id, agency_id, name, percent, from. */
    public static function addPart(): array
    {
        $rate     = self::requireModel(TaxRate::class, 'rate_id');
        $agencyId = self::requireInt('agency_id');
        $name     = trim(self::requireString('name'));
        $percent  = trim(self::requireString('percent'));
        $from     = trim(self::requireString('from'));

        try {
            $part = (new TaxService())->addPart($rate, $agencyId, $name, $percent, $from, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Added ' . $part->label() . '.', 'id' => (int) $part->id];
    }

    /** POST: part_id, and any of name, percent, agency_id, from. A part posted invoices use keeps all but its name. */
    public static function savePart(): array
    {
        $part   = self::requireModel(TaxRateComponent::class, 'part_id');
        $fields = [];

        if (self::hasPosted('name')) {
            $fields['name'] = trim(self::optionalString('name'));
        }
        if (self::hasPosted('percent')) {
            $fields['percent'] = trim(self::optionalString('percent'));
        }
        if (self::hasPosted('agency_id')) {
            $fields['agency_id'] = self::optionalInt('agency_id');
        }
        if (self::hasPosted('from')) {
            $fields['effective_from'] = trim(self::optionalString('from'));
        }

        try {
            (new TaxService())->savePart($part, $fields, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Saved ' . $part->label() . '.'];
    }

    /** POST: part_id, percent, from. Ends the current percentage the day before and starts the new one. */
    public static function changePercentage(): array
    {
        $part    = self::requireModel(TaxRateComponent::class, 'part_id');
        $percent = trim(self::requireString('percent'));
        $from    = trim(self::requireString('from'));

        try {
            $next = (new TaxService())->changePercentage($part, $percent, $from, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => $next->label() . ' starts on ' . self::day($from) . '.', 'id' => (int) $next->id];
    }

    /** POST: part_id, last_day. */
    public static function endPart(): array
    {
        $part    = self::requireModel(TaxRateComponent::class, 'part_id');
        $lastDay = trim(self::requireString('last_day'));

        try {
            (new TaxService())->endPart($part, $lastDay, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => $part->label() . ' ends on ' . self::day($lastDay) . '.'];
    }

    public static function removePart(): array
    {
        $part  = self::requireModel(TaxRateComponent::class, 'part_id');
        $label = $part->label();

        try {
            (new TaxService())->removePart($part, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Removed ' . $label . '.'];
    }

    private static function day(string $date): string
    {
        return FormatUtils::date($date);
    }
}
