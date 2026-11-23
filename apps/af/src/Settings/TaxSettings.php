<?php
// src/Settings/TaxSettings.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Settings;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Controllers\Admin\Taxes\TaxesController;
use TSSG\Works\Af\Data\Form1099Thresholds;
use TSSG\Works\Af\Model\TaxRate;
use TSSG\Works\Af\Repository\TaxRateRepository;
use TSSG\Works\Af\Tax\Form1099;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\AppSwitch;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\ValidationError;

/**
 * The Taxes settings tab (modules/taxes.md 13), a Works Admin's,
 * beside the Accounting tab. Sales tax: whether tax is on, which is
 * core's switch on the CRM's Billing tab and is only read here, with
 * a link to that tab that switches to the CRM on the way
 * (billingTabUrl(); the Settings page draws the active app's tabs
 * alone, so a plain link would not reach it); the default
 * rate by name, which is changed on the Rates tab; and Reminder, the
 * days before a period's due date its reminder is sent, the tab's one
 * autosaved key, 7 until someone saves another and 0 for none. 1099s: the threshold by the year the payments were
 * made, the shipped figure beside the business's own, which
 * TaxSettingsHandler alone writes (af_1099_threshold is one JSON
 * value and never a key the generic settings save may write), with
 * what the law said so the figure is checked and not trusted.
 */
final class TaxSettings
{
    public const TAB = 'af_taxes';

    /** The settings tab that holds the sales tax switch: the CRM's. */
    public const BILLING_TAB = 'billing';

    /**
     * Days before a period's due date its reminder queues; 7 when
     * unset, 0 queues none. TaxPeriod::desiredSchedules() reads it,
     * and Tasks\RefreshTaxes converges the queued reminders daily, so
     * a change reaches them within a day.
     */
    public const REMINDER_DAYS = 'af_tax_reminder_days';

    private const REMINDER_DEFAULT = 7;
    private const REMINDER_MAX     = 30;

    /** @return array{label: string, view: string, cap: string, feature: string} */
    public static function tab(): array
    {
        return [
            'label'   => 'Taxes',
            'view'    => 'admin.modules.taxes.settings-taxes',
            'cap'     => Access::CAP_ADMIN,
            'feature' => '',
        ];
    }

    /** @return array<string, mixed> */
    public static function tabData(): array
    {
        $default = (new TaxRateRepository())->findDefault();

        return [
            'taxEnabled'      => Settings::bool(SettingKeys::TAX_ENABLED, true),
            'billingUrl'      => self::billingTabUrl(),
            'defaultRate'     => $default instanceof TaxRate ? $default->labelWithPercent() : '',
            'ratesUrl'        => TaxesController::tabUrl(TaxesController::TAB_RATES),
            // The field shows the days in force, 7 until someone saves
            // another: core's settings save keeps a key ending in _days as
            // an integer, so a field left blank is saved as 0, which sends
            // no reminder, and the page never promises otherwise.
            'taxSettings'     => [self::REMINDER_DAYS => (string) self::reminderDays()],
            'reminderMax'     => self::REMINDER_MAX,
            'thresholds'      => self::thresholds(),
            'currencySymbol'  => FormatUtils::currencySymbol(AfSettings::currency()),
        ];
    }

    /**
     * The thresholds table: every year the shipped data holds, every
     * year the business set its own figure for, this year and the
     * year the 1099s tab opens on, the newest first. A year the data
     * does not hold shows the latest figure and says it is not that
     * year's.
     *
     * @return list<array{year: int, shipped: string, isShipped: bool, own: string, ownDecimal: string, inForce: string}>
     */
    private static function thresholds(): array
    {
        $currency = AfSettings::currency();
        $own      = Form1099::overrides();
        $years    = array_keys(Form1099Thresholds::all() + $own);
        $years[]  = (int) current_time('Y');
        $years[]  = Form1099::defaultYear();
        $years    = array_values(array_unique(array_map('intval', $years)));
        rsort($years);

        $rows = [];
        foreach ($years as $year) {
            $shipped = Form1099Thresholds::forYear($year);
            $mine    = $own[$year] ?? '';

            $rows[] = [
                'year'       => $year,
                'shipped'    => FormatUtils::currency($shipped['amount'], $currency),
                'isShipped'  => $shipped['shipped'],
                'own'        => $mine === '' ? '' : FormatUtils::currency($mine, $currency),
                'ownDecimal' => $mine,
                'inForce'    => FormatUtils::currency($mine !== '' ? $mine : $shipped['amount'], $currency),
            ];
        }

        return $rows;
    }

    // -- The Billing tab, from Books

    /**
     * Settings > Billing as a link a Books screen may draw: core's
     * switch to the app that owns the tab, landing on it
     * (AppSwitch::settingsTabUrl(), the owner's decision of 10
     * November 2026). For a Works Admin who may enter that app, since
     * the tab is an admin's; '' for anyone else, and the screen names
     * the tab in words as it did.
     */
    public static function billingTabUrl(): string
    {
        $owner = Apps::ownerOfSettingsTab(self::BILLING_TAB);

        if ($owner === null || !Access::can(Access::CAP_ADMIN) || !Access::hasApp($owner)) {
            return '';
        }

        return AppSwitch::settingsTabUrl(self::BILLING_TAB);
    }

    // -- Readers

    /** Days before the due date a period's reminder queues; 7 when unset, 0 off. */
    public static function reminderDays(): int
    {
        $raw = Settings::get(self::REMINDER_DAYS);

        return $raw === null || $raw === '' ? self::REMINDER_DEFAULT : max(0, min(self::REMINDER_MAX, (int) $raw));
    }

    // -- The keys the settings save may write

    /** @return array<string, string> key => validator callable string */
    public static function keys(): array
    {
        return [self::REMINDER_DAYS => self::class . '::validateReminderDays'];
    }

    public static function validateReminderDays(string $key, mixed $value): ?ValidationError
    {
        if ($value === null || $value === '') {
            return null;
        }

        $days = (int) $value;
        if ((string) $days !== trim((string) $value) || $days < 0 || $days > self::REMINDER_MAX) {
            return ValidationError::validation($key, 'Enter the reminder as a number of days from 0 to ' . self::REMINDER_MAX . ', 0 for none.');
        }

        return null;
    }
}
