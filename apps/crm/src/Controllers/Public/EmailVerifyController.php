<?php
// src/Controllers/Public/EmailVerifyController.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Crm\Controllers\Public;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Service\EmailVerificationService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Controllers\Public\AbstractVerifyController;

/**
 * Public email verification page.
 *
 * URL: https://site.com/tssg/verify/TOKEN
 *
 * Searches both the clients and contacts tables for the token.
 * On success, stamps email_verified_at and clears the token.
 * Renders a simple branded success/failure page.
 */
final class EmailVerifyController extends AbstractVerifyController
{
    protected static function queryVar(): string
    {
        return 'tssg_verify';
    }

    protected static function rewriteSlug(): string
    {
        return 'verify';
    }

    protected static function verifyToken(string $token): ?object
    {
        return EmailVerificationService::verify($token);
    }

    protected static function successData(object $record): array
    {
        $companyName = Settings::string(SettingKeys::COMPANY_NAME, 'our team');

        if (EmailVerificationService::wasAlreadyVerified()) {
            return [
                'success' => true,
                'title'   => 'Email Confirmed',
                'heading' => 'You\'re All Set',
                'message' => 'Your email address is already confirmed -- '
                           . 'no further action needed. ' . $companyName
                           . ' can reach you with important updates.',
            ];
        }

        return [
            'success' => true,
            'title'   => 'Email Verified',
            'heading' => 'Email Verified!',
            'message' => 'Your email address has been verified. '
                       . 'Thank you for confirming! ' . $companyName
                       . ' can now reach you with important updates.',
        ];
    }

    protected static function failureData(): array
    {
        $companyName = Settings::string(SettingKeys::COMPANY_NAME, 'us');

        return [
            'success' => false,
            'title'   => 'Verification Failed',
            'heading' => 'Link Expired or Invalid',
            'message' => 'This verification link has expired or is no longer valid. '
                       . 'Please contact ' . $companyName
                       . ' to request a new verification email.',
        ];
    }
}
