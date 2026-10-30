<?php
// src/Controllers/Public/MarketingOptinController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Public;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Enqueue\PublicAssets;
use TSSG\Works\Crm\Model\CommercialClient;
use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Crm\Model\ResidentialClient;
use TSSG\Works\Service\ConsentEvidence;
use TSSG\Works\Service\MarketingOptinService;
use TSSG\Works\Service\SmsOptinService;

/**
 * Public marketing opt-in confirmation page (GDPR mode).
 *
 * URL: /tssg/marketing-optin/{public_token}
 *
 * Companion to UnsubscribeController. Where unsubscribe goes
 * 1 -> 0, this page goes 0 -> 1, and it ALWAYS requires an
 * explicit click.
 *
 * Consent is per recipient: the token belongs to a residential
 * client or to a contact under a commercial client, and the page
 * subscribes that exact record. The link reuses the record's own
 * public_token (the same one unsubscribe uses), keeping the auth
 * surface narrow.
 *
 * Flow:
 *   GET                         -> consent page with checkbox
 *   POST optin_action=confirm   -> mark subscribed, success page
 *
 * Refresh-safe: each state renders idempotently. An already
 * subscribed record sees the success state on GET.
 */
final class MarketingOptinController extends AbstractPublicController
{
    protected static function queryVar(): string
    {
        return 'tssg_marketing_optin';
    }

    protected static function rewriteSlug(): string
    {
        return 'marketing-optin';
    }

    /**
     * Build the opt-in URL for a recipient record (residential
     * client or contact). Lazy-generates the public_token.
     */
    public static function urlForRecipient(object $record): string
    {
        $token = self::ensureToken($record);

        return $token ? static::publicUrl($token) : '';
    }

    private static function ensureToken(object $record): string
    {
        $existing = trim((string) ($record->public_token ?? ''));
        if ($existing !== '') {
            return $existing;
        }

        if (empty($record->id)) {
            return '';
        }

        $record->public_token = $record->generatePublicToken();
        $record->save();

        return (string) $record->public_token;
    }

    // -- Request dispatch

    protected static function handle(string $token): void
    {
        PublicAssets::style('tssg-unsubscribe', 'public/unsubscribe.css');

        // The consent panel is a paid module: the free build strips
        // the class and its assets together, so the page only asks
        // for them where they exist.
        if (class_exists(SmsOptinService::class)) {
            PublicAssets::style('tssg-sms-consent-panel', 'public/sms-consent.css');
            PublicAssets::script('tssg-sms-consent-panel', 'public/sms-consent-panel.js');
            PublicAssets::config(['ajaxUrl' => admin_url('admin-ajax.php')]);
        }

        $record = self::findByToken($token);

        if (self::isPost()) {
            self::handleSubmit($record, $token);
            return;
        }

        if (!$record) {
            self::renderInvalid();
            return;
        }

        self::renderConfirm($record, $token);
    }

    private static function handleSubmit(?object $record, string $token): void
    {
        if (!$record) {
            self::renderInvalid();
            return;
        }

        $input = self::verifiedInput($token, [
            'optin_action'      => 'key',
            'marketing_consent' => 'bool',
        ]);

        if ($input === null) {
            self::renderConfirm($record, $token, expired: true);
            return;
        }

        if ($input['optin_action'] === 'confirm' && $input['marketing_consent']) {
            MarketingOptinService::grant($record, ConsentEvidence::optinLink());
            self::renderConfirmed($record, $token);
            return;
        }

        // Missing checkbox -- re-render the confirm form
        self::renderConfirm($record, $token, missingConsent: true);
    }

    /**
     * Resolve a recipient by public_token: residential client,
     * commercial client, then contact. The welcome and campaign
     * emails ship links to all three.
     */
    private static function findByToken(string $token): ?object
    {
        if (trim($token) === '') {
            return null;
        }

        return ResidentialClient::repo()?->findByPublicToken($token)
            ?? CommercialClient::repo()?->findByPublicToken($token)
            ?? Contact::repo()?->findByPublicToken($token);
    }

    // -- Render states

    private static function renderConfirm(
        object $record,
        string $token,
        bool $missingConsent = false,
        bool $expired = false
    ): void {
        // Already opted in -- show the success state
        if ((int) ($record->marketing_optin ?? 0) === 1) {
            self::renderConfirmed($record, $token);
            return;
        }

        self::renderPage('public.marketing-optin', [
            'title'           => 'Confirm Subscription',
            'state'           => 'confirm',
            'clientLabel'     => self::recordLabel($record),
            'submitUrl'       => static::publicUrl($token),
            'nonceField'      => static::nonceField($token),
            'missingConsent'  => $missingConsent,
            'expired'         => $expired,
        ]);
    }

    private static function renderConfirmed(object $record, string $token): void
    {
        // The SMS panel rides on the confirmation state only.
        // Stacking a second ask beside the first, before either is
        // answered, turns the page into a funnel; after one is
        // answered it is a reasonable follow-on.
        self::renderPage('public.marketing-optin', [
            'title'         => 'Subscribed',
            'state'         => 'confirmed',
            'clientLabel'   => self::recordLabel($record),
            'consentRecord' => method_exists($record, 'smsRecipient')
                                ? $record->smsRecipient()
                                : $record,
            'submitUrl'     => static::publicUrl($token),
        ]);
    }

    private static function renderInvalid(): void
    {
        self::renderPage('public.marketing-optin', [
            'title'        => 'Link Invalid',
            'state'        => 'invalid',
            'clientLabel'  => '',
            'submitUrl'    => '',
        ], 404);
    }

    /**
     * Display label for the confirmation copy. Works for a client
     * (title) or a contact (full name), with email as the floor.
     */
    private static function recordLabel(object $record): string
    {
        if (method_exists($record, 'fullName')) {
            $name = trim($record->fullName());
            if ($name !== '' && $name !== 'Unnamed Contact') {
                return $name;
            }
        }

        $title = trim((string) ($record->title ?? ''));
        if ($title !== '') {
            return $title;
        }

        $email = trim((string) ($record->email ?? ''));
        return $email !== '' ? $email : 'your account';
    }
}
