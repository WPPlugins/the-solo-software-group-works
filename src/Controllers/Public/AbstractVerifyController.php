<?php
// src/Controllers/Public/AbstractVerifyController.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Public;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Enqueue\PublicAssets;
use TSSG\Works\Service\SmsOptinService;

/**
 * Shared token verification flow for public pages.
 *
 * Concrete controllers define:
 *   - queryVar()       what URL param to listen for
 *   - verifyToken()    the service call to validate + stamp
 *   - successData()    view data on success
 *   - failureData()    view data on failure
 *   - viewPath()       Blade view to render
 *
 * Reusable for email verification, SMS opt-in confirmation,
 * and any future token-based public actions.
 */
abstract class AbstractVerifyController extends AbstractPublicController
{
    /**
     * Validate the token and return the verified record, or null.
     *
     * @return object|null The verified record on success
     */
    abstract protected static function verifyToken(string $token): ?object;

    /**
     * View data for successful verification.
     */
    abstract protected static function successData(object $record): array;

    /**
     * View data for failed verification.
     */
    abstract protected static function failureData(): array;

    /**
     * Blade view path for the result page.
     */
    protected static function viewPath(): string
    {
        return 'public.verify-result';
    }

    /**
     * Handle the verification request.
     */
    protected static function handle(string $value): void
    {
        PublicAssets::style('tssg-public-result', 'public/public-result.css');

        // The consent panel is a paid module: the free build strips
        // the class and its assets together, so the page only asks
        // for them where they exist.
        if (class_exists(SmsOptinService::class)) {
            PublicAssets::style('tssg-sms-consent-panel', 'public/sms-consent.css');
            PublicAssets::script('tssg-sms-consent-panel', 'public/sms-consent-panel.js');
            PublicAssets::config(['ajaxUrl' => admin_url('admin-ajax.php')]);
        }

        $record = static::verifyToken($value);

        if ($record) {
            // A verified address is the strongest moment to ask
            // for the next thing, so the result page carries the
            // consent panel. It renders nothing when the record
            // holds no number or already holds every tier, which
            // is why this passes the record unconditionally.
            static::renderPage(
                static::viewPath(),
                array_merge(
                    static::successData($record),
                    ['consentRecord' => static::consentSubject($record)]
                ),
                200
            );
        } else {
            static::renderPage(
                static::viewPath(),
                static::failureData(),
                400
            );
        }
    }

    /**
     * The record the consent panel should ask.
     *
     * Whichever row supplies the number a text would go to, which
     * for a commercial client is its primary contact when that
     * contact has a phone and the company row otherwise. Asking
     * the wrong one would record consent against a subject who
     * does not hold the handset.
     */
    protected static function consentSubject(object $record): ?object
    {
        return method_exists($record, 'smsRecipient')
            ? $record->smsRecipient()
            : $record;
    }
}
