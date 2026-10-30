<?php
// src/Data/StockMessages.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Data;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;

/**
 * Stock message templates.
 *
 * Metadata (slug, title, category, required tags, defaults, the
 * event line) lives in the registry: core's own entries, the
 * consent and staff opt-in requests, and each installed app's
 * stockNotifiers(), which name the app and the audience of each.
 * Body content is loaded from individual files, core's in
 * src/Data/StockNotifiers/ and an app's where its entry's file
 * base points.
 *
 * File naming: {slug}-{type}.php
 *   e.g. sms-service-optin-email.php
 *        welcome-client-mms.php (the CRM's)
 *
 * Each content file returns an array:
 *   Email: ['subject' => '...', 'body_html' => '...']
 *   MMS:   ['body_text' => '...']
 *
 * Responsibilities:
 *   1. Seed DB rows on install (MessageSeeder)
 *   2. "Reset to Default" on edit pages
 *   3. Fallback at send time if user version is
 *      missing required tags or inactive/draft
 */
final class StockMessages
{
    /**
     * Base path for content files.
     */
    private static function contentDir(): string
    {
        return __DIR__ . '/StockNotifiers/';
    }

    /**
     * Load a content file for a slug + type, from the owner's
     * directory.
     *
     * @return array|null Content array or null
     */
    private static function loadContent(
        array  $entry,
        string $slug,
        string $type
    ): ?array {
        $file = ($entry['file'] ?? self::contentDir() . $slug)
            . '-' . $type . '.php';

        if (!file_exists($file)) {
            return null;
        }

        return require $file;
    }

    /**
     * Find a stock template by slug and type.
     *
     * @param string $slug
     * @param string $type 'email' or 'mms'
     * @return array|null The stock definition
     */
    public static function find(
        string $slug,
        string $type
    ): ?array {
        $registry = self::registry();

        if (!isset($registry[$slug])) {
            return null;
        }

        $entry = $registry[$slug];
        $content = self::loadContent($entry, $slug, $type);

        if (!$content) {
            return null;
        }

        $result = [
            'slug'           => $slug,
            'title'          => $entry['title'],
            'category'       => $entry['category'],
            'recipient_type' =>
                $entry['recipient_type'],
            'required_tags'  =>
                $entry['required_tags'],
            'app'            => $entry['app'] ?? 'core',
            'audience'       => self::audience($entry),
            'type'           => $type,
            'trigger_active' =>
                $entry['defaults'][$type] ?? false,
        ];

        return array_merge($result, $content);
    }

    /**
     * Get all stock template definitions with
     * content loaded from files.
     *
     * @return array[] Full definitions with content
     */
    public static function all(): array
    {
        $registry = self::registry();
        $result = [];

        foreach ($registry as $slug => $entry) {
            $item = [
                'slug'           => $slug,
                'title'          => $entry['title'],
                'category'       =>
                    $entry['category'],
                'recipient_type' =>
                    $entry['recipient_type'],
                'required_tags'  =>
                    $entry['required_tags'],
                'app'            => $entry['app'] ?? 'core',
                'audience'       => self::audience($entry),
                'defaults'       =>
                    $entry['defaults'],
            ];

            // Load email content if file exists
            $email = self::loadContent(
                $entry, $slug, 'email'
            );
            if ($email) {
                $item['email'] = $email;
            }

            // Load mms content if file exists
            $mms = self::loadContent(
                $entry, $slug, 'mms'
            );
            if ($mms) {
                $item['mms'] = $mms;
            }

            $result[] = $item;
        }

        return $result;
    }

    /**
     * Human-readable event descriptions per slug, from each
     * entry's description.
     *
     * @return array slug => description
     */
    public static function slugDescriptions(): array
    {
        $descriptions = [];

        foreach (self::registry() as $slug => $entry) {
            if (($entry['description'] ?? '') !== '') {
                $descriptions[$slug] = $entry['description'];
            }
        }

        return $descriptions;
    }

    /**
     * Get the description for a single slug.
     */
    public static function slugDescription(
        string $slug
    ): string {
        return self::slugDescriptions()[$slug]
            ?? ucwords(
                str_replace('-', ' ', $slug)
            );
    }

    /**
     * Template metadata registry.
     *
     * Keyed by slug. Content is loaded separately
     * from StockNotifiers/ files.
     *
     * @return array slug => metadata
     */

    /**
     * Who a notifier reaches: 'internal', to staff, or 'external',
     * to a client; an app's entry says, else the recipient type
     * decides.
     */
    private static function audience(array $entry): string
    {
        return $entry['audience']
            ?? ($entry['recipient_type'] === 'admin' ? 'internal' : 'external');
    }

    /**
     * Core's own entries: the consent and staff opt-in requests,
     * which stay with the consent ledger.
     */
    private const CORE = [
        'sms-service-optin' => [
            'title'          =>
                'Service Text Opt-In Request',
            'category'       => 'system',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name',
                'company_name',
                'sms_optin_link',
            ],
            'defaults' => [
                'email' => true,
            ],
            'description'    =>
                'Service text opt-in request sent to recipient',
        ],
        'sms-marketing-optin' => [
            'title'          =>
                'Promotional Text Opt-In Request',
            'category'       => 'system',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name',
                'company_name',
                'sms_optin_link',
            ],
            'defaults' => [
                'email' => true,
            ],
            'description'    =>
                'Promotional text opt-in request sent to recipient',
        ],
        'staff-sms-optin' => [
            'title'          =>
                'Team SMS Opt-In Request',
            'category'       => 'system',
            'recipient_type' => 'admin',
            'required_tags'  => [
                'recipient_greeting_name',
                'company_name',
                'sms_optin_link',
            ],
            'defaults' => [
                'email' => true,
            ],
            'description'    =>
                'Team SMS opt-in request sent to a team member',
        ],
        'email-marketing-optin' => [
            'title'          =>
                'Marketing Email Opt-In Request',
            'category'       => 'system',
            'recipient_type' => 'client',
            'required_tags'  => [
                'recipient_greeting_name',
                'company_name',
                'marketing_optin_link',
            ],
            'defaults' => [
                'email' => true,
            ],
            'description'    =>
                'Marketing email opt-in request sent to recipient',
        ],
    ];

    /**
     * Template metadata registry, keyed by slug: core's own entries
     * and then each installed app's stockNotifiers(), each carrying
     * the app that owns it. Content is loaded separately, from the
     * owner's StockNotifiers/ directory. Built once per request.
     *
     * @return array slug => metadata
     */
    private static function registry(): array
    {
        static $registry = null;

        if ($registry !== null) {
            return $registry;
        }

        $registry = self::CORE;

        foreach (Apps::all() as $app => $class) {
            foreach ($class::stockNotifiers() as $slug => $entry) {
                if (!isset($registry[$slug])) {
                    $registry[$slug] = $entry + ['app' => $app];
                }
            }
        }

        return $registry;
    }
}
