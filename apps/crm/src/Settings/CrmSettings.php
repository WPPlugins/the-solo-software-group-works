<?php
// src/Settings/CrmSettings.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Settings;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\TaxRates;
use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Crm\Components\DueDatePreset;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Service\SurveyChannels;
use TSSG\Works\Crm\Service\TestimonialChannels;
use TSSG\Works\Data\Currencies;
use TSSG\Works\Data\SmsConsentCopy;
use TSSG\Works\Service\ConsentRegion;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\ValidationError;

/**
 * The CRM's settings tabs: Billing, Documents and Communication,
 * the three that describe CRM behaviour (APPS.md, Settings). Each
 * tab's view, the data its panel renders with, the keys its
 * fields autosave through SettingsSaveHandler, and the validators
 * a few of those keys need beyond their shape. CrmApp reads this
 * through settingsTabs(), settingsTabData() and settingKeys().
 * The tab views live under templates/admin/modules/settings/.
 */
final class CrmSettings
{
    /** @return array<string, array{label: string, view: string, cap: string, feature: string}> */
    public static function tabs(): array
    {
        return [
            'billing' => [
                'label'   => 'Billing',
                'view'    => 'admin.modules.settings.tabs.settings-billing',
                'cap'     => Access::CAP_ADMIN,
                'feature' => '',
            ],
            'documents' => [
                'label'   => 'Documents',
                'view'    => 'admin.modules.settings.tabs.settings-documents',
                'cap'     => Access::CAP_ADMIN,
                'feature' => '',
            ],
            'communication' => [
                'label'   => 'Communication',
                'view'    => 'admin.modules.settings.tabs.settings-communication',
                'cap'     => Access::CAP_ADMIN,
                'feature' => '',
            ],
        ];
    }

    public static function tabData(string $key): array
    {
        return match ($key) {
            'billing'       => self::billing(),
            'documents'     => self::documents(),
            'communication' => self::communication(),
            default         => [],
        };
    }

    /**
     * The keys the three tabs autosave, key => validator, grouped
     * as SettingKeys groups them. The sanitizer is
     * SettingsSaveHandler's, by the key's shape.
     *
     * @return array<string, string>
     */
    public static function keys(): array
    {
        $deposit  = self::class . '::validateDepositAmount';
        $renewal  = self::class . '::validateRenewalTerm';
        $longText = self::class . '::validateLongText';

        return [
            // Client billing
            SettingKeys::MULTI_CURRENCY_ENABLED => '',
            SettingKeys::DEPOSIT_DEFAULT_TYPE   => '',
            SettingKeys::DEPOSIT_DEFAULT_AMOUNT => $deposit,
            SettingKeys::DEPOSIT_DEFAULT_DUE    => '',

            // Documents
            SettingKeys::THANK_YOU_NOTE       => $longText,
            SettingKeys::PAYMENT_INSTRUCTIONS => $longText,
            SettingKeys::TERMS_GENERAL        => $longText,
            SettingKeys::TERMS_ESTIMATE       => $longText,
            SettingKeys::TERMS_QUOTE          => $longText,
            SettingKeys::TERMS_CUSTOM         => '',
            SettingKeys::TERMS_SERVICE_PLAN   => '',
            SettingKeys::TERMS_INVOICE        => $longText,

            // Proposal and invoice defaults
            SettingKeys::DEFAULT_EXPIRY_DAYS          => '',
            SettingKeys::DEFAULT_FOLLOWUP_DAYS        => '',
            SettingKeys::DEFAULT_EXPIRY_REMINDER_DAYS => '',
            SettingKeys::DEFAULT_DUE_DATE_PRESET      => '',

            // Late fees
            SettingKeys::LATE_FEE_TYPE       => '',
            SettingKeys::LATE_FEE_AMOUNT     => '',
            SettingKeys::LATE_FEE_GRACE_DAYS => '',
            SettingKeys::LATE_FEE_RECURRING  => '',
            SettingKeys::LATE_FEE_CAP        => '',

            // Refunds, recurring, service contracts, overdue reminders
            SettingKeys::CLIENT_REFUND_ENABLED                 => '',
            SettingKeys::REFUND_WINDOW_DAYS                    => '',
            SettingKeys::ALLOW_PARTIAL_REFUNDS                 => '',
            SettingKeys::REFUND_AUTO_APPROVE                   => '',
            SettingKeys::CARRY_FORWARD_ENABLED                 => '',
            SettingKeys::RENEWAL_TERM                          => $renewal,
            SettingKeys::RENEWAL_MODE                          => '',
            SettingKeys::OVERDUE_REMINDER_ENABLED              => '',
            SettingKeys::OVERDUE_REMINDER_SCHEDULE             => '',
            SettingKeys::INCLUDE_LINE_DETAILS_IN_NOTIFICATIONS => '',

            // Text messages, on the Communication tab
            SettingKeys::MMS_COMPLIANCE_FOOTER_ENABLED => '',
            SettingKeys::MMS_COMPLIANCE_FOOTER_TEXT    => '',

            // Client engagement and SMS consent
            SettingKeys::EMAIL_FOOTER_TEMPLATE              => '',
            SettingKeys::EMAIL_SIGNOFF_DEFAULT              => '',
            SettingKeys::ENABLE_TESTIMONIALS                => '',
            SettingKeys::TESTIMONIAL_DELAY_DAYS             => '',
            SettingKeys::TESTIMONIAL_FOLLOWUP_DAYS          => '',
            SettingKeys::TESTIMONIAL_RECURRING_TRIGGER_MODE => '',
            SettingKeys::TESTIMONIAL_COOLDOWN_DAYS          => '',
            SettingKeys::TESTIMONIAL_PROMO_MODE             => '',
            SettingKeys::TESTIMONIAL_PROMO_TEMPLATE_ID      => '',
            SettingKeys::ENABLE_CUSTOMER_SURVEYS            => '',
            SettingKeys::SURVEY_DELAY_DAYS                  => '',
            SettingKeys::SURVEY_FOLLOWUP_DAYS               => '',
            SettingKeys::SURVEY_RECURRING_TRIGGER_MODE      => '',
            SettingKeys::ENABLE_AUTO_WELCOME                => '',
            SettingKeys::VERIFY_TOKEN_EXPIRY_HOURS          => '',
            SettingKeys::SMS_SERVICE_CONSENT_TEXT           => '',
            SettingKeys::SMS_MARKETING_CONSENT_TEXT         => '',
            SettingKeys::PRIVACY_POLICY_URL                 => '',
            SettingKeys::CONSENT_REGION_MODE                => '',
            SettingKeys::SMS_OPTIN_TOKEN_EXPIRY_HOURS       => '',
            SettingKeys::SMS_MARKETING_AUTO_REQUEST         => '',
        ];
    }

    // -- Validators

    public static function validateDepositAmount(string $key, mixed $value): ?ValidationError
    {
        if ($value === null || $value === '') {
            return null;
        }

        $float = floatval($value);
        $mode  = Settings::string(SettingKeys::DEPOSIT_DEFAULT_TYPE, 'none');

        if ($mode === 'percent' && ($float < 0 || $float > 100)) {
            return ValidationError::validation($key, 'Deposit percentage must be between 0 and 100.');
        }

        if ($float < 0) {
            return ValidationError::validation($key, 'Deposit amount cannot be negative.');
        }

        return null;
    }

    /**
     * A shorter default term has to outlast the renewal reminder of
     * every service that follows it.
     */
    public static function validateRenewalTerm(string $key, mixed $value): ?ValidationError
    {
        return Service::defaultTermError((string) $value);
    }

    public static function validateLongText(string $key, mixed $value): ?ValidationError
    {
        if (strlen((string) $value) > 10000) {
            return ValidationError::validation($key, 'This field may not exceed 10,000 characters.');
        }

        return null;
    }

    // -- Billing

    private static function billing(): array
    {
        return [
            'billingSettings'         => self::billingSettings(),
            // Where the tax rate is kept when an app keeps named
            // rates; null with core's one rate, the tab's own field.
            'taxManagedAt'            => Apps::provider(TaxRates::class)?->managedAt(),
            // Settings only a paid module reads are drawn where the
            // build carries that module.
            'recurringCarried'        => Access::carries(Access::FEATURE_RECURRING),
            'dueDatePresetOptions'    => self::dueDatePresetOptions(),
            'renewalTermOptions'      => Service::renewalTermOptions(),
            'renewalModeOptions'      => Service::renewalModes(),
            'currencies'              => Currencies::all(),
            'numberFormatOptions'     => FormatUtils::numberFormatOptions(),
            'currencyPositionOptions' => FormatUtils::currencyPositionOptions(),
        ];
    }

    private static function billingSettings(): array
    {
        return [
            // Client billing defaults
            SettingKeys::MULTI_CURRENCY_ENABLED   => Settings::get(SettingKeys::MULTI_CURRENCY_ENABLED, false),
            SettingKeys::TAX_ENABLED              => Settings::get(SettingKeys::TAX_ENABLED, true),
            SettingKeys::TAX_RATE                 => Settings::get(SettingKeys::TAX_RATE, 0.00),
            SettingKeys::DEFAULT_CURRENCY         => Settings::get(SettingKeys::DEFAULT_CURRENCY, 'USD'),
            SettingKeys::NUMBER_FORMAT            => Settings::string(SettingKeys::NUMBER_FORMAT, 'comma_dot'),
            SettingKeys::CURRENCY_POSITION        => Settings::string(SettingKeys::CURRENCY_POSITION, 'before'),
            SettingKeys::DEFAULT_DUE_DATE_PRESET  => Settings::string(SettingKeys::DEFAULT_DUE_DATE_PRESET, '30'),

            // Deposit defaults (seeded onto new quotes)
            SettingKeys::DEPOSIT_DEFAULT_TYPE   => Settings::string(SettingKeys::DEPOSIT_DEFAULT_TYPE, 'none'),
            SettingKeys::DEPOSIT_DEFAULT_AMOUNT => Settings::get(SettingKeys::DEPOSIT_DEFAULT_AMOUNT, ''),
            SettingKeys::DEPOSIT_DEFAULT_DUE    => Settings::string(SettingKeys::DEPOSIT_DEFAULT_DUE, 'immediately'),

            // Recurring invoices
            SettingKeys::CARRY_FORWARD_ENABLED       => Settings::get(SettingKeys::CARRY_FORWARD_ENABLED, true),

            // Late fees
            SettingKeys::LATE_FEE_TYPE      => Settings::string(SettingKeys::LATE_FEE_TYPE, 'none'),
            SettingKeys::LATE_FEE_AMOUNT    => Settings::get(SettingKeys::LATE_FEE_AMOUNT, 5),
            SettingKeys::LATE_FEE_GRACE_DAYS => Settings::get(SettingKeys::LATE_FEE_GRACE_DAYS, 7),
            SettingKeys::LATE_FEE_RECURRING => Settings::get(SettingKeys::LATE_FEE_RECURRING, false),
            SettingKeys::LATE_FEE_CAP       => Settings::get(SettingKeys::LATE_FEE_CAP, 0),

            // Refund policy
            SettingKeys::CLIENT_REFUND_ENABLED => Settings::get(SettingKeys::CLIENT_REFUND_ENABLED, false),
            SettingKeys::REFUND_WINDOW_DAYS    => Settings::get(SettingKeys::REFUND_WINDOW_DAYS, 30),
            SettingKeys::ALLOW_PARTIAL_REFUNDS => Settings::get(SettingKeys::ALLOW_PARTIAL_REFUNDS, true),
            SettingKeys::REFUND_AUTO_APPROVE   => Settings::get(SettingKeys::REFUND_AUTO_APPROVE, false),

            // Service contracts. The term seeds new services and
            // supplies the fallback for any service that names no
            // term of its own; the mode decides who drives a renewal.
            SettingKeys::RENEWAL_TERM => Settings::string(SettingKeys::RENEWAL_TERM, Service::RENEWAL_TERM_DEFAULT),
            SettingKeys::RENEWAL_MODE => Service::renewalMode(),

            // Overdue reminders. Display default matches the
            // runtime gate in Invoice::desiredSchedules.
            SettingKeys::OVERDUE_REMINDER_ENABLED  => Settings::get(SettingKeys::OVERDUE_REMINDER_ENABLED, false),
            SettingKeys::OVERDUE_REMINDER_SCHEDULE => Settings::get(SettingKeys::OVERDUE_REMINDER_SCHEDULE, '1,7,14'),
        ];
    }

    /**
     * Due date preset choices for the Billing tab: the shared
     * DueDatePreset list minus the placeholder and per-invoice
     * custom entries, so the editor dropdown and this default
     * never drift.
     */
    private static function dueDatePresetOptions(): array
    {
        return array_diff_key(DueDatePreset::PRESETS, ['' => '', 'custom' => '']);
    }

    // -- Documents

    private static function documents(): array
    {
        return [
            'documentSettings'    => self::documentSettings(),
            'servicePlansCarried' => Access::carries(Access::FEATURE_SERVICE_PLANS),
            'expiryDayOptions'    => ['' => 'No default'] + AbstractProposal::expiryPresetOptions(),
            'reminderDayOptions'  => ['' => 'No default'] + AbstractProposal::expiryReminderOptions(),
            'followupDayOptions'  => ['' => 'No default'] + AbstractProposal::followupOptions(),
        ];
    }

    private static function documentSettings(): array
    {
        return [
            SettingKeys::PAYMENT_INSTRUCTIONS  => Settings::get(SettingKeys::PAYMENT_INSTRUCTIONS, ''),
            SettingKeys::TERMS_GENERAL         => Settings::get(SettingKeys::TERMS_GENERAL, ''),
            SettingKeys::TERMS_ESTIMATE        => Settings::get(SettingKeys::TERMS_ESTIMATE, ''),
            SettingKeys::TERMS_QUOTE           => Settings::get(SettingKeys::TERMS_QUOTE, ''),
            SettingKeys::TERMS_CUSTOM          => Settings::get(SettingKeys::TERMS_CUSTOM, ''),
            SettingKeys::TERMS_SERVICE_PLAN    => Settings::get(SettingKeys::TERMS_SERVICE_PLAN, ''),
            SettingKeys::TERMS_INVOICE         => Settings::get(SettingKeys::TERMS_INVOICE, ''),
            SettingKeys::DEFAULT_EXPIRY_DAYS   => Settings::get(SettingKeys::DEFAULT_EXPIRY_DAYS, 30),
            SettingKeys::DEFAULT_FOLLOWUP_DAYS => Settings::get(SettingKeys::DEFAULT_FOLLOWUP_DAYS, 7),
            SettingKeys::DEFAULT_EXPIRY_REMINDER_DAYS => Settings::get(SettingKeys::DEFAULT_EXPIRY_REMINDER_DAYS, 2),
            SettingKeys::THANK_YOU_NOTE        => Settings::get(SettingKeys::THANK_YOU_NOTE, ''),
        ];
    }

    // -- Communication

    private static function communication(): array
    {
        // The feedback modules are paid; a build without them has no
        // channel modes to draw.
        $hasFeedback = class_exists(TestimonialChannels::class)
            && class_exists(SurveyChannels::class);

        return [
            'communicationSettings'    => self::communicationSettings(),
            'notifierListUrl'          => admin_url('admin.php?page=tssg-messaging-list'),
            'twilioSettingsUrl'        => Settings::sectionUrl('integrations', 'tssg-twilio-section'),
            'createPromoCodeUrl'       => AbstractEditController::newRecordUrl('tssg-promo-code-edit'),
            'testimonialsEnabled'      => !empty(Settings::get(SettingKeys::ENABLE_TESTIMONIALS, true)),
            'testimonialChannelModes'  => $hasFeedback ? TestimonialChannels::modes() : [],
            'currentChannelMode'       => $hasFeedback ? TestimonialChannels::currentMode() : '',
            'surveysEnabled'           => !empty(Settings::get(SettingKeys::ENABLE_CUSTOMER_SURVEYS, true)),
            'surveyChannelModes'       => $hasFeedback ? SurveyChannels::modes() : [],
            'currentSurveyChannelMode' => $hasFeedback ? SurveyChannels::currentMode() : '',
        ];
    }

    private static function communicationSettings(): array
    {
        return [
            SettingKeys::EMAIL_FROM_NAME                       => Settings::get(SettingKeys::EMAIL_FROM_NAME, ''),
            SettingKeys::EMAIL_FROM_ADDRESS                    => Settings::get(SettingKeys::EMAIL_FROM_ADDRESS, ''),
            SettingKeys::EMAIL_REPLY_TO                        => Settings::get(SettingKeys::EMAIL_REPLY_TO, ''),
            SettingKeys::ENABLE_AUTO_WELCOME                   => Settings::get(SettingKeys::ENABLE_AUTO_WELCOME, true),
            SettingKeys::ENABLE_TESTIMONIALS                   => Settings::get(SettingKeys::ENABLE_TESTIMONIALS, true),
            SettingKeys::TESTIMONIAL_DELAY_DAYS                => Settings::int(SettingKeys::TESTIMONIAL_DELAY_DAYS, 3),
            SettingKeys::TESTIMONIAL_FOLLOWUP_DAYS             => Settings::int(SettingKeys::TESTIMONIAL_FOLLOWUP_DAYS, 7),
            SettingKeys::TESTIMONIAL_RECURRING_TRIGGER_MODE    => Settings::string(SettingKeys::TESTIMONIAL_RECURRING_TRIGGER_MODE, 'first_paid'),
            SettingKeys::TESTIMONIAL_COOLDOWN_DAYS             => Settings::int(SettingKeys::TESTIMONIAL_COOLDOWN_DAYS, 30),
            SettingKeys::TESTIMONIAL_PROMO_MODE                => Settings::string(SettingKeys::TESTIMONIAL_PROMO_MODE, 'none'),
            SettingKeys::TESTIMONIAL_PROMO_TEMPLATE_ID         => (int) Settings::get(SettingKeys::TESTIMONIAL_PROMO_TEMPLATE_ID, 0),
            SettingKeys::ENABLE_CUSTOMER_SURVEYS               => Settings::get(SettingKeys::ENABLE_CUSTOMER_SURVEYS, true),
            SettingKeys::SURVEY_DELAY_DAYS                     => Settings::int(SettingKeys::SURVEY_DELAY_DAYS, 3),
            SettingKeys::SURVEY_FOLLOWUP_DAYS                  => Settings::int(SettingKeys::SURVEY_FOLLOWUP_DAYS, 7),
            SettingKeys::SURVEY_RECURRING_TRIGGER_MODE         => Settings::string(SettingKeys::SURVEY_RECURRING_TRIGGER_MODE, 'first_paid'),
            SettingKeys::VERIFY_TOKEN_EXPIRY_HOURS             => Settings::int(SettingKeys::VERIFY_TOKEN_EXPIRY_HOURS, 48),
            // Display prefill: edits start from the live wording while
            // an untouched setting stays empty at rest, so stock-text
            // updates still reach installs that never customized it.
            SettingKeys::SMS_SERVICE_CONSENT_TEXT              => trim(Settings::string(SettingKeys::SMS_SERVICE_CONSENT_TEXT, '')) !== ''
                ? Settings::string(SettingKeys::SMS_SERVICE_CONSENT_TEXT, '')
                : SmsConsentCopy::serviceDisclosure(),
            SettingKeys::SMS_MARKETING_CONSENT_TEXT            => trim(Settings::string(SettingKeys::SMS_MARKETING_CONSENT_TEXT, '')) !== ''
                ? Settings::string(SettingKeys::SMS_MARKETING_CONSENT_TEXT, '')
                : SmsConsentCopy::marketingDisclosure(),
            SettingKeys::PRIVACY_POLICY_URL                    => Settings::get(SettingKeys::PRIVACY_POLICY_URL, ''),
            SettingKeys::CONSENT_REGION_MODE                   => ConsentRegion::mode(),
            SettingKeys::SMS_MARKETING_AUTO_REQUEST            => Settings::bool(SettingKeys::SMS_MARKETING_AUTO_REQUEST, true),
            SettingKeys::SMS_OPTIN_TOKEN_EXPIRY_HOURS          => Settings::int(SettingKeys::SMS_OPTIN_TOKEN_EXPIRY_HOURS, 168),
            SettingKeys::INCLUDE_LINE_DETAILS_IN_NOTIFICATIONS => Settings::get(SettingKeys::INCLUDE_LINE_DETAILS_IN_NOTIFICATIONS, false),
            SettingKeys::EMAIL_FOOTER_TEMPLATE                 => Settings::string(SettingKeys::EMAIL_FOOTER_TEMPLATE, ''),
            SettingKeys::EMAIL_SIGNOFF_DEFAULT                 => Settings::string(SettingKeys::EMAIL_SIGNOFF_DEFAULT, "Best,\n{sender_name}"),
            SettingKeys::MMS_NOTIFIERS_ENABLED                 => Settings::bool(SettingKeys::MMS_NOTIFIERS_ENABLED, false),
            SettingKeys::MMS_COMPLIANCE_FOOTER_ENABLED         => Settings::bool(SettingKeys::MMS_COMPLIANCE_FOOTER_ENABLED, true),
            SettingKeys::MMS_COMPLIANCE_FOOTER_TEXT            => Settings::string(SettingKeys::MMS_COMPLIANCE_FOOTER_TEXT, 'Reply HELP for help, STOP to cancel. Msg&data rates may apply.'),
        ];
    }
}
