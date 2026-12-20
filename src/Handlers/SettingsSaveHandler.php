<?php
// src/Handlers/SettingsSaveHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\TaxRates;
use TSSG\Works\Mail\AfterHours;
use TSSG\Works\Mail\Mailboxes;
use TSSG\Works\Mail\ServerPresets;
use TSSG\Works\Repository\SettingsRepository;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\ValidationError;

/**
 * Autosaves an individual plugin setting. Settings have
 * key-shape based validate/sanitize defined here (no
 * model attribute path).
 */
final class SettingsSaveHandler extends AbstractAjaxHandler
{
    use HandlesSaveSequence;

    /**
     * Suffixes that always identify a credential / opaque
     * token. Sanitized as plain text; never cast to int /
     * float / bool.
     */
    private const CREDENTIAL_SUFFIXES = [
        '_sid', '_token', '_key', '_secret',
    ];

    /**
     * The keys core's settings tabs, the install wizard and
     * team-roles.js autosave, grouped as SettingKeys groups them;
     * each installed app's settingKeys() adds the keys its own
     * tabs write, with a validator where a key needs one beyond
     * its shape. Everything else in SettingKeys is written by code
     * only, and each has one writer:
     *
     * - INSTALLED_VERSION, INSTALLED_EDITION: UpgradeRunner.
     * - The LICENSE_* keys: LicenseService.
     * - AI_MANAGED_ACK_AT / _BY / _VERSION / _ACCEPTED:
     *   ManagedAiConsentHandler.
     * - AI_MANAGED_ROUTING: ManagedRouting.
     * - SMS_ATTESTATION_ACCEPTED / _AT / _BY / _VERSION:
     *   SmsAttestation::record().
     * - PROXY_DETECTED: ClientIp (cleared below when PROXY_MODE is
     *   saved).
     * - TWILIO_TFV_STATUS: TwilioVerifyHandler.
     * - SETUP_COMPLETED, WIZARD_PROGRESS: InstallWizardHandler.
     * - The APP_SETUP_DECLINED_PREFIX keys: AppSetupHandler.
     * - ITEM_SUGGESTIONS_HIDDEN: the CRM's ItemSuggestions::hide().
     * - MAIL_AUTOMATIC_MAILBOX: Mail\Mailboxes.
     * - MAIL_SETUP_COMPLETED, MAIL_SETUP_PROGRESS: Mail\MailSetup.
     *
     * The CATEGORY_* constants are tab names and SECRET_MASK_PREFIX
     * is the leader of the mask pages drew until 3.0.0; neither is a
     * key.
     */
    private const EDITABLE_KEYS = [
        // Company details
        SettingKeys::COMPANY_NAME,
        SettingKeys::COMPANY_LEGAL_NAME,
        SettingKeys::COMPANY_LOGO_URL,
        SettingKeys::COMPANY_STREET,
        SettingKeys::COMPANY_STREET_2,
        SettingKeys::COMPANY_CITY,
        SettingKeys::COMPANY_STATE,
        SettingKeys::COMPANY_ZIP,
        SettingKeys::COMPANY_COUNTRY,
        SettingKeys::COMPANY_PHONE,
        SettingKeys::COMPANY_EIN_TIN,
        SettingKeys::DEFAULT_COUNTRY,
        SettingKeys::OWNER_USER_ID,

        // Billing identity, set by the wizard's business step
        SettingKeys::DEFAULT_CURRENCY,
        SettingKeys::NUMBER_FORMAT,
        SettingKeys::CURRENCY_POSITION,
        SettingKeys::TAX_ENABLED,
        SettingKeys::TAX_RATE,

        // Integrations
        SettingKeys::STRIPE_PUBLISHABLE_KEY,
        SettingKeys::STRIPE_SECRET_KEY,
        SettingKeys::STRIPE_WEBHOOK_SECRET,
        SettingKeys::TWILIO_ACCOUNT_SID,
        SettingKeys::TWILIO_AUTH_TOKEN,
        SettingKeys::TWILIO_FROM_PHONE,
        SettingKeys::MMS_NOTIFIERS_ENABLED,

        // Mail: the sender, and what a mailbox sends in an hour
        SettingKeys::EMAIL_FROM_NAME,
        SettingKeys::EMAIL_FROM_ADDRESS,
        SettingKeys::EMAIL_REPLY_TO,
        SettingKeys::MAIL_HOURLY_LIMIT,
        SettingKeys::MAIL_BACKUP_SCHEDULE,
        SettingKeys::MAIL_BACKUP_KEEP,
        SettingKeys::MAIL_CACHE_DAYS,
        SettingKeys::MAIL_AFTER_HOURS_ENABLED,
        SettingKeys::MAIL_HOURS,
        SettingKeys::MAIL_DIGEST_ENABLED,

        // System
        SettingKeys::LOG_RETENTION_DAYS,
        SettingKeys::SOFT_DELETE_RETENTION_DAYS,
        SettingKeys::DRAFT_RETENTION_HOURS,
        SettingKeys::PROXY_MODE,
        SettingKeys::PROXY_TRUSTED,
        SettingKeys::DELETE_DATA_ON_UNINSTALL,

        // AI assistant, provider mode and keys
        SettingKeys::AI_ENABLED,
        SettingKeys::AI_PREFERRED_MODEL,
        SettingKeys::AI_BUSINESS_TYPE,
        SettingKeys::AI_BUSINESS_SERVICES,
        SettingKeys::AI_SERVICE_AREA,
        SettingKeys::AI_TONE,
        SettingKeys::AI_EXTRA_CONTEXT,
        SettingKeys::AI_SMS_INBOUND_ENABLED,
        SettingKeys::AI_DAILY_PROMPT_LIMIT_ADMIN,
        SettingKeys::AI_DAILY_PROMPT_LIMIT_USER,
        SettingKeys::AI_RATE_LIMIT_PER_MINUTE,
        SettingKeys::AI_SMS_COMMITTED_ENABLED,
        SettingKeys::AI_CONNECTOR_COMMITTED_ENABLED,
        SettingKeys::AI_CONNECTOR_OTHER_CLIENTS_ENABLED,
        SettingKeys::AI_CONNECTOR_KEYS_ENABLED,
        SettingKeys::AI_CONNECTOR_MINUTE_LIMIT,
        SettingKeys::AI_CONNECTOR_DAILY_LIMIT,
        SettingKeys::AI_PROVIDER_MODE,
        SettingKeys::AI_KEYS_PROVIDER,
        SettingKeys::AI_KEY_ANTHROPIC,
        SettingKeys::AI_KEY_OPENAI,
        SettingKeys::AI_KEY_GEMINI,
        SettingKeys::AI_KEY_GROQ,
        SettingKeys::AI_KEY_XAI,
    ];

    protected static function nonceAction(): string
    {
        return 'tssg_settings_save';
    }

    protected static function actions(): array
    {
        return ['tssg_autosave_setting' => 'process'];
    }

    public static function process(): array
    {
        $key = self::optionalKey('key');
        if ($key === '') {
            self::throwGlobal('Missing setting key.');
        }

        if (!self::isValidSettingKey($key)) {
            self::throwFromValidationError(
                ValidationError::system($key, 'Invalid setting key.')
            );
        }

        // Removing a saved secret is asked for in so many words, never
        // read from an empty value (x-tssg.secret-input's Remove).
        if (self::optionalBool('remove')) {
            return self::removeSecret($key);
        }

        $value = !self::hasPosted('value') ? null : match (true) {
            self::isUrlKey($key)      => self::optionalUrl('value'),
            self::isRichTextKey($key) => self::optionalHtml('value'),
            default                   => self::optionalTextarea('value'),
        };

        $result = self::validateValue($key, $value);

        if ($result instanceof ValidationError && $result->blocksSave()) {
            self::throwFromValidationError($result);
        }

        $sanitized = self::sanitizeValue($key, $value);
        $secret    = in_array($key, SettingKeys::SECRET_KEYS, true);

        // A secret's field is empty until a new key is typed into it
        // (x-tssg.secret-input), and an empty one never clears the key
        // saved behind it (security pass 5, D7): each integration has
        // its own way off.
        if (!($secret && $sanitized === '') && !Settings::set($key, $sanitized)) {
            self::throwFromValidationError(
                ValidationError::system($key, 'Failed to save setting.'),
                500
            );
        }

        self::maybeAutoEnableMms($key);
        self::maybeClearProxyDetected($key);

        // A secret is answered with what the page may show of it, its
        // last four, and never the value. The after-hours reply's hours
        // are said back as the tab's Now line says them, so the line
        // follows what was kept (MAIL.md, decision 196).
        $said = $key === SettingKeys::MAIL_HOURS && class_exists(AfterHours::class)
            ? ['said' => AfterHours::describe(AfterHours::normalize($sanitized))]
            : [];

        return self::mergeWarning(
            $secret
                ? ['key' => $key, 'ends' => SettingsRepository::lastFour(Settings::string($key, ''))]
                : ['key' => $key, 'value' => $sanitized] + $said,
            $result
        );
    }

    /**
     * Clear a saved secret on its field's Remove, after the question
     * the field asks first. Only a key SettingKeys::REMOVABLE_SECRETS
     * names: a key whose page has its own way off (Twilio's Detach,
     * the license's Deactivate) is refused here. An empty value never
     * clears a key (process()), so this is the one way a saved secret
     * leaves its field (security pass 5, D7). Key changes are logged
     * where the receipt inbox token's rotation is, the debug log, by
     * the key's name and never its value.
     *
     * @return array{key: string, ends: string, removed: bool}
     */
    private static function removeSecret(string $key): array
    {
        if (!array_key_exists($key, SettingKeys::REMOVABLE_SECRETS)) {
            self::throwFromValidationError(
                ValidationError::validation($key, 'This key is not removed here.')
            );
        }

        if (!Settings::delete($key)) {
            self::throwFromValidationError(
                ValidationError::system($key, 'The key could not be removed.'),
                500
            );
        }

        Log::debug('[settings] ' . $key . ' removed by user ' . get_current_user_id());

        return ['key' => $key, 'ends' => '', 'removed' => true];
    }

    /**
     * First-time auto-enable of MMS_NOTIFIERS_ENABLED when
     * all three Twilio creds are present and the option has
     * never been set. An explicit OFF persists; only the
     * unset case is flipped.
     */
    private static function maybeAutoEnableMms(string $savedKey): void
    {
        $twilioKeys = [
            SettingKeys::TWILIO_ACCOUNT_SID,
            SettingKeys::TWILIO_AUTH_TOKEN,
            SettingKeys::TWILIO_FROM_PHONE,
        ];

        if (!in_array($savedKey, $twilioKeys, true)) {
            return;
        }

        if (Settings::exists(SettingKeys::MMS_NOTIFIERS_ENABLED)) {
            return;
        }

        foreach ($twilioKeys as $k) {
            if (Settings::string($k, '') === '') {
                return;
            }
        }

        Settings::set(SettingKeys::MMS_NOTIFIERS_ENABLED, 1);
    }

    /**
     * @return true|ValidationError
     */
    private static function validateValue(string $key, mixed $value): true|ValidationError
    {
        // A setting an app holds fixed is refused with the holder's
        // sentence, whatever was posted: the field is drawn read-only,
        // so a value arriving here did not come from it.
        $held = Settings::heldBy($key);
        if ($held !== null) {
            return ValidationError::validation($key, $held);
        }

        if (self::isEmailKey($key)) {
            if (!empty($value) && filter_var(trim($value), FILTER_VALIDATE_EMAIL) === false) {
                return ValidationError::validation($key, 'Please enter a valid email address.');
            }
        }

        if ($key === SettingKeys::EMAIL_FROM_ADDRESS) {
            $refusal = self::fromAddressRefusal(trim((string) $value));
            if ($refusal !== null) {
                return ValidationError::validation($key, $refusal);
            }
        }

        // Empty is automatic: Works keeps under the host's own limit
        // (MAIL.md, Pacing), and is kept as 0
        if ($key === SettingKeys::MAIL_HOURLY_LIMIT && trim((string) $value) !== '' && (int) $value < 1) {
            return ValidationError::validation($key, 'Leave it empty for Works to keep under your host\'s limit, or type a whole number, 1 or more.');
        }

        if ($key === SettingKeys::MAIL_BACKUP_SCHEDULE && !in_array((string) $value, ['never', 'monthly', 'weekly'], true)) {
            return ValidationError::validation($key, 'Choose Never, Monthly or Weekly.');
        }

        if ($key === SettingKeys::MAIL_BACKUP_KEEP && ((int) $value < 1 || (int) $value > 12)) {
            return ValidationError::validation($key, 'Keep from 1 to 12 backups of each mailbox.');
        }

        if ($key === SettingKeys::MAIL_CACHE_DAYS && (int) $value < 7) {
            return ValidationError::validation($key, 'Keep the words for 7 days or more.');
        }

        // The after-hours reply's hours are the paid edition's (Mail\AfterHours)
        if ($key === SettingKeys::MAIL_HOURS && (!class_exists(AfterHours::class) || AfterHours::normalize($value) === null)) {
            return ValidationError::validation($key, 'Choose the days, and a start before the end.');
        }

        if (self::isUrlKey($key)) {
            if (!empty($value) && filter_var(trim($value), FILTER_VALIDATE_URL) === false) {
                return ValidationError::validation($key, 'Please enter a valid URL.');
            }
        }

        if (str_ends_with($key, '_phone')) {
            if (!empty($value)) {
                $digits = preg_replace('/\D+/', '', $value);
                if (strlen($digits) < 10) {
                    return ValidationError::validation($key, 'Phone number must contain at least 10 digits.');
                }
                if (strlen($digits) > 15) {
                    return ValidationError::validation($key, 'Phone number is too long.');
                }
            }
        }

        if ($key === SettingKeys::TAX_RATE) {
            // While an app keeps named rates its default rate writes
            // this setting, so the tab's own save is refused with the
            // keeper's sentence (TaxRates::managedAt()).
            $managedAt = Apps::provider(TaxRates::class)?->managedAt();
            if ($managedAt !== null) {
                return ValidationError::validation($key, $managedAt['label']);
            }

            $float = floatval($value);
            if ($float < 0 || $float > 100) {
                return ValidationError::validation($key, 'Tax rate must be between 0 and 100.');
            }
        }

        if ($key === SettingKeys::OWNER_USER_ID && $value !== null && $value !== '') {
            if (!is_numeric($value) || !get_userdata((int) $value)) {
                return ValidationError::validation($key, 'Owner must be an existing WordPress user.');
            }

            // Only an admin is the owner, who receives every notice
            // meant for the business (SECURITY.md, SEC-144).
            if (!Access::mayOwn((int) $value)) {
                return ValidationError::validation($key, 'The owner must be a Works Admin or a WordPress administrator.');
            }
        }

        // An app's key may name a validator for a rule beyond the
        // key's shape (the CRM's deposit default, renewal term and
        // document texts).
        $validator = self::appKeys()[$key] ?? '';

        if ($validator !== '') {
            $error = $validator($key, $value);

            if ($error instanceof ValidationError) {
                return $error;
            }
        }

        return true;
    }

    /**
     * Why a new From address is refused, or null where it is taken
     * (MAIL.md, Part 8): an address at a mailbox provider's own
     * domain, gmail.com and its kin. Mail that claims one and leaves
     * this website's server fails that domain's own check. The
     * address already saved is let alone, since this save changes
     * nothing about it, and so is the address of the mailbox
     * automatic mail leaves through, which does send through its
     * provider.
     */
    private static function fromAddressRefusal(string $address): ?string
    {
        $address   = strtolower($address);
        $automatic = Mailboxes::automatic();
        $claimed   = ServerPresets::claimed($address, $automatic !== null);

        if ($claimed === null) {
            return null;
        }

        if ($address === strtolower(Settings::string(SettingKeys::EMAIL_FROM_ADDRESS, ''))) {
            return null;
        }

        if ($address === strtolower((string) $automatic?->address)) {
            return null;
        }

        return $claimed['why'] . ' ' . $claimed['way'];
    }

    /**
     * Credential check runs first so opaque tokens like
     * twilio_account_sid (containing "count") never fall
     * through to the integer caster.
     */
    private static function sanitizeValue(string $key, mixed $value): mixed
    {
        foreach (self::CREDENTIAL_SUFFIXES as $suffix) {
            if (str_ends_with($key, $suffix)) {
                return sanitize_text_field((string) $value);
            }
        }

        return match(true) {
            $key === SettingKeys::OWNER_USER_ID => intval($value),
            // A rate keeps four decimals, the precision a document stores.
            $key === SettingKeys::TAX_RATE      => round(floatval($value), 4),
            $key === SettingKeys::MAIL_HOURS    => (string) wp_json_encode(AfterHours::normalize($value)),
            self::isEmailKey($key)     => sanitize_email((string) $value),
            self::isUrlKey($key)       => esc_url_raw((string) $value),
            self::isIntegerKey($key)   => intval($value),
            self::isFloatKey($key)     => floatval($value),
            self::isBooleanKey($key)   => $value ? 1 : 0,
            self::isRichTextKey($key)  => wp_kses_post((string) $value),
            self::isLinesKey($key)     => sanitize_textarea_field((string) $value),
            default                    => sanitize_text_field((string) $value),
        };
    }

    private static function isEmailKey(string $key): bool
    {
        return str_ends_with($key, '_email')
            || str_ends_with($key, '_email_address')
            || str_ends_with($key, '_reply_to')
            || str_ends_with($key, '_from_address');
    }

    private static function isUrlKey(string $key): bool
    {
        return str_ends_with($key, '_url')
            || str_ends_with($key, '_logo_url');
    }

    private static function isIntegerKey(string $key): bool
    {
        return str_ends_with($key, '_days')
            || str_ends_with($key, '_hours')
            || str_ends_with($key, '_count')
            || str_ends_with($key, '_limit')
            || str_ends_with($key, '_minutes');
    }

    private static function isFloatKey(string $key): bool
    {
        return str_ends_with($key, '_rate')
            || str_ends_with($key, '_percentage');
    }

    private static function isBooleanKey(string $key): bool
    {
        return str_starts_with($key, 'enable_')
            || str_starts_with($key, 'allow_')
            || str_starts_with($key, 'auto_')
            || str_ends_with($key, '_enabled')
            || str_ends_with($key, '_notifications')
            || str_ends_with($key, '_optin_auto_request')
            || str_ends_with($key, '_auto_send_default')
            || str_ends_with($key, '_carry_forward_enabled');
    }

    /**
     * A setting that is lines of plain text, whose line breaks are
     * its own. The business's sign-off is one ("Thanks,\nJordan"):
     * every email signed with it, a person's in Mail and a notifier's
     * {signoff} alike, draws a line for each of its lines, so a save
     * that ran them together put the whole sign-off on one line
     * (Grok's receipt of 3.1.1-rc.1).
     */
    private static function isLinesKey(string $key): bool
    {
        return $key === SettingKeys::EMAIL_SIGNOFF_DEFAULT;
    }

    private static function isRichTextKey(string $key): bool
    {
        return str_starts_with($key, 'terms_')
            || str_ends_with($key, '_instructions')
            || str_ends_with($key, '_note');
    }

    /**
     * A detected proxy answer stops being described as detected
     * the moment somebody sets it themselves.
     */
    private static function maybeClearProxyDetected(string $key): void
    {
        if ($key !== SettingKeys::PROXY_MODE) {
            return;
        }

        Settings::set(SettingKeys::PROXY_DETECTED, 0);
    }

    private static function isValidSettingKey(string $key): bool
    {
        return in_array($key, self::EDITABLE_KEYS, true)
            || array_key_exists($key, self::appKeys());
    }

    /**
     * Each installed app's keys, key => validator ('' for none),
     * built once.
     *
     * @return array<string, string>
     */
    private static function appKeys(): array
    {
        static $keys = null;

        return $keys ??= Apps::merged('settingKeys');
    }
}
