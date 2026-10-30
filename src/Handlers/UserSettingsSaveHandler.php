<?php
// src/Handlers/UserSettingsSaveHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Settings\UserSettingKeys;
use TSSG\Works\Utils\UploadProtection;
use TSSG\Works\Utils\ValidationError;

/**
 * Autosaves per-user CRM settings. Always writes to the
 * current logged-in user; never trusts a POST user_id.
 */
final class UserSettingsSaveHandler extends AbstractAjaxHandler
{
    use HandlesSaveSequence;

    // Ceiling for the drawn signature data URI, the same figure as
    // ProposalService::MAX_SIGNATURE_BYTES (private there).
    private const MAX_SIGNATURE_BYTES = 2000000;

    /**
     * The six fields the My Profile tab autosaves. Everything else in
     * UserSettingKeys is written by code only: the legal
     * acknowledgement stamps by Acknowledgements, through LegalGate,
     * and the SMS opt-in stamps by StaffSmsConsent. A key added later
     * stays off this list unless the tab itself saves it.
     */
    private const EDITABLE_KEYS = [
        UserSettingKeys::USER_DISPLAY_NAME,
        UserSettingKeys::USER_EMAIL,
        UserSettingKeys::USER_PHONE,
        UserSettingKeys::USER_PHOTO_URL,
        UserSettingKeys::USER_EMAIL_SIGNOFF,
        UserSettingKeys::USER_SIGNATURE,
    ];

    protected static function nonceAction(): string
    {
        return 'tssg_user_settings_save';
    }

    protected static function actions(): array
    {
        return ['tssg_autosave_user_setting' => 'process'];
    }

    public static function process(): array
    {
        $key = self::optionalKey('key');
        if ($key === '') {
            self::throwGlobal('Missing setting key.');
        }

        if (!self::isValidUserSettingKey($key)) {
            self::throwFromValidationError(
                ValidationError::system($key, 'Invalid user setting key.')
            );
        }

        $value = self::hasPosted('value') ? self::optionalTextarea('value') : null;

        $result = self::validateValue($key, $value);

        if ($result instanceof ValidationError && $result->blocksSave()) {
            self::throwFromValidationError($result);
        }

        $sanitized = self::sanitizeValue($key, $value);

        if (!UserSettings::set($key, $sanitized)) {
            self::throwFromValidationError(
                ValidationError::system($key, 'Failed to save.'),
                500
            );
        }

        return self::mergeWarning(
            ['key' => $key, 'value' => $sanitized],
            $result
        );
    }

    /**
     * @return true|ValidationError
     */
    private static function validateValue(string $key, mixed $value): true|ValidationError
    {
        if ($key === UserSettingKeys::USER_EMAIL) {
            if (!empty($value) && filter_var(trim($value), FILTER_VALIDATE_EMAIL) === false) {
                return ValidationError::validation($key, 'Please enter a valid email address.');
            }
        }

        if ($key === UserSettingKeys::USER_PHONE) {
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

        if ($key === UserSettingKeys::USER_PHOTO_URL) {
            $url = trim((string) $value);

            if ($url !== '' && filter_var($url, FILTER_VALIDATE_URL) === false) {
                return ValidationError::validation($key, 'Please enter a valid URL.');
            }

            // Checked in the form sanitizeValue() stores; blank clears the photo.
            if ($url !== '' && !UploadProtection::isPublicUploadsUrl(esc_url_raw($url))) {
                return ValidationError::validation($key, 'Choose a photo uploaded to this site.');
            }
        }

        if ($key === UserSettingKeys::USER_DISPLAY_NAME) {
            if (mb_strlen((string) $value) > 100) {
                return ValidationError::validation($key, 'Display name may not exceed 100 characters.');
            }
        }

        return true;
    }

    private static function sanitizeValue(string $key, mixed $value): mixed
    {
        return match ($key) {
            UserSettingKeys::USER_EMAIL      => sanitize_email((string) $value),
            UserSettingKeys::USER_PHOTO_URL  => esc_url_raw((string) $value),
            UserSettingKeys::USER_SIGNATURE  => self::sanitizeSignature((string) $value),
            // A sign-off is lines ("Best regards,\n{sender_name}").
            UserSettingKeys::USER_EMAIL_SIGNOFF => sanitize_textarea_field((string) $value),
            default                          => sanitize_text_field((string) $value),
        };
    }

    /**
     * The My Profile pad only ever writes a drawn PNG data URI into
     * this setting ('' on Clear), and ProposalService renders any
     * stored value that starts with data: as an <img>. Anything that
     * is not a size-capped image data URI is dropped rather than
     * stored.
     */
    private static function sanitizeSignature(string $value): string
    {
        if ($value === '' || strlen($value) > self::MAX_SIGNATURE_BYTES) {
            return '';
        }

        if (!preg_match('#^data:image/(png|jpeg);base64,[A-Za-z0-9+/=]+$#', $value)) {
            return '';
        }

        return $value;
    }

    private static function isValidUserSettingKey(string $key): bool
    {
        return in_array($key, self::EDITABLE_KEYS, true);
    }
}
