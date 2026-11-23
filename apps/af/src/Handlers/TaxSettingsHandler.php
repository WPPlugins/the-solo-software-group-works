<?php
// src/Handlers/TaxSettingsHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Handlers\Traits\ReadsAmounts;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Tax\Form1099;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;

/**
 * The Taxes settings tab's one table (modules/taxes.md 13), a Works
 * Admin's: a 1099 threshold of the business's own for a year, over
 * the shipped figure, and Clear, which goes back to it. The figures
 * are one JSON setting, a year to an amount (af_1099_threshold),
 * written here alone, so the generic settings save never carries it.
 */
final class TaxSettingsHandler extends AbstractAjaxHandler
{
    use ReadsAmounts;

    /** The first year a threshold may be set for, and how far ahead of this one. */
    private const FIRST_YEAR  = 2020;
    private const YEARS_AHEAD = 2;

    protected static function nonceAction(): string
    {
        return 'tssg_af_tax_settings';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_1099_threshold_save'  => 'saveThreshold',
            'tssg_af_1099_threshold_clear' => 'clearThreshold',
        ];
    }

    /** POST: year, amount. */
    public static function saveThreshold(): array
    {
        $year   = self::yearOrRefuse();
        $amount = self::requireAmount('amount', AfSettings::currency());

        if ($amount->isZero() || $amount->isNegative()) {
            throw new AjaxException('Enter the threshold as an amount above zero.', 400);
        }

        $own        = Form1099::overrides();
        $own[$year] = $amount->toDecimal();
        ksort($own);
        Settings::set(Form1099::THRESHOLD_SETTING, wp_json_encode($own));

        return [
            'message' => 'Your ' . $year . ' threshold is ' . FormatUtils::currency($amount->toDecimal(), $amount->currency()) . '.',
            'year'    => $year,
            'amount'  => $amount->toDecimal(),
        ];
    }

    /** POST: year. The year goes back to the shipped figure. */
    public static function clearThreshold(): array
    {
        $year = self::yearOrRefuse();
        $own  = Form1099::overrides();
        unset($own[$year]);

        if ($own === []) {
            Settings::delete(Form1099::THRESHOLD_SETTING);
        } else {
            Settings::set(Form1099::THRESHOLD_SETTING, wp_json_encode($own));
        }

        return ['message' => $year . ' is back to the shipped figure.', 'year' => $year, 'amount' => (new Form1099())->threshold($year)];
    }

    private static function yearOrRefuse(): int
    {
        $year = self::requireInt('year');
        if ($year < self::FIRST_YEAR || $year > (int) current_time('Y') + self::YEARS_AHEAD) {
            throw new AjaxException('Choose a tax year.', 400);
        }

        return $year;
    }
}
