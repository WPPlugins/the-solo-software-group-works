<?php
// src/Privacy/PrivacyTools.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Privacy;

defined('ABSPATH') || exit;

use TSSG\Works\AI\AIService;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Edition;
use TSSG\Works\Privacy\Sources\ConsentRecords;
use TSSG\Works\Privacy\Sources\MailRecords;
use TSSG\Works\Privacy\Sources\MessageRecords;

/**
 * WordPress's privacy tools for what Works holds about a person
 * (COMPLIANCE.md, Data subject rights): an exporter and an eraser for
 * each source under Tools > Export Personal Data and Erase Personal
 * Data, and the plugin's paragraphs in Settings > Privacy > Policy
 * Guide. Until the review of 20 November 2026 there were none, so
 * both tools found nothing in Works for a client.
 *
 * Core's sources come first and the apps' after them
 * (AbstractApp::privacySources()): the logs core keeps against a
 * client's records are erased while those records still stand. Each
 * source answers in one page.
 */
final class PrivacyTools
{
    /** Core's own sources, ahead of the apps'. */
    private const SOURCES = [
        ConsentRecords::class,
        MessageRecords::class,
        MailRecords::class,
    ];

    public static function register(): void
    {
        add_filter('wp_privacy_personal_data_exporters', [self::class, 'exporters']);
        add_filter('wp_privacy_personal_data_erasers', [self::class, 'erasers']);
        add_action('admin_init', [self::class, 'policy']);
    }

    /** @return list<class-string<PersonalData>> */
    public static function sources(): array
    {
        return array_values(array_filter(
            Apps::merged('privacySources', self::SOURCES),
            static fn ($class): bool => is_string($class) && class_exists($class) && is_a($class, PersonalData::class, true)
        ));
    }

    public static function exporters(array $exporters): array
    {
        foreach (self::sources() as $class) {
            $exporters['tssg-works-' . $class::key()] = [
                'exporter_friendly_name' => $class::label(),
                'callback'               => static fn (string $email, int $page = 1): array => [
                    'data' => $page === 1 ? $class::export(self::subject($email)) : [],
                    'done' => true,
                ],
            ];
        }

        return $exporters;
    }

    public static function erasers(array $erasers): array
    {
        foreach (self::sources() as $class) {
            $erasers['tssg-works-' . $class::key()] = [
                'eraser_friendly_name' => $class::label(),
                'callback'             => static function (string $email, int $page = 1) use ($class): array {
                    $result = $page === 1
                        ? $class::erase(self::subject($email))
                        : ['removed' => 0, 'retained' => 0, 'messages' => []];

                    return [
                        'items_removed'  => $result['removed'] > 0,
                        'items_retained' => $result['retained'] > 0,
                        'messages'       => $result['messages'],
                        'done'           => true,
                    ];
                },
            ];
        }

        return $erasers;
    }

    /** The plugin's paragraphs in Settings > Privacy > Policy Guide. */
    public static function policy(): void
    {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }

        $html = '<p>' . esc_html(sprintf(
            /* translators: %s: product name */
            __('This site uses %s to run its business. What it keeps about you depends on how you deal with the business, as below. You can ask for a copy of it, or for it to be erased, through the contact details on this site.', 'the-solo-software-group-works'),
            Edition::name()
        )) . '</p>';

        foreach (self::sources() as $class) {
            $html .= $class::policy();
        }

        // The assistant is a paid module; the free build has no AI to
        // describe. The three routes are the sub-processors page's.
        if (class_exists(AIService::class)) {
            $html .= '<h3>' . esc_html__('AI features', 'the-solo-software-group-works') . '</h3><p>'
                . esc_html__('If the business uses the AI features of Works, the parts of its records a task needs, which can include your name, contact details, address and amounts, are sent to the AI service it has chosen: a provider whose key it holds, an AI app a member of its staff has connected, or, with Managed AI, Google\'s Gemini through The Solo Software Group\'s service.', 'the-solo-software-group-works')
                . '</p>';
        }

        wp_add_privacy_policy_content(Edition::name(), wp_kses_post($html));
    }

    /** The person a request is about, as every source finds them. */
    public static function subject(string $email): Subject
    {
        $email     = sanitize_email($email);
        $phones    = [];
        $records   = [];
        $clientIds = [];

        if ($email !== '') {
            foreach (self::sources() as $class) {
                $found = $class::identify($email);

                foreach ($found['phones'] ?? [] as $phone) {
                    $digits = (string) preg_replace('/\D+/', '', (string) $phone);
                    if ($digits !== '') {
                        $phones[$digits] = $digits;
                    }
                }
                foreach ($found['records'] ?? [] as [$recordClass, $id]) {
                    $records[$recordClass . '#' . (int) $id] = [(string) $recordClass, (int) $id];
                }
                foreach ($found['clients'] ?? [] as $id) {
                    $clientIds[(int) $id] = (int) $id;
                }
            }
        }

        return new Subject($email, array_values($phones), array_values($records), array_values($clientIds));
    }

    /**
     * One item of an export: its fields in the order given, as plain
     * text, and any with no value left out.
     *
     * @param array<string, mixed> $fields label => value
     * @return array{group_id: string, group_label: string, item_id: string, data: list<array{name: string, value: string}>}
     */
    public static function item(string $groupId, string $groupLabel, string $itemId, array $fields): array
    {
        $data = [];
        foreach ($fields as $name => $value) {
            $text = is_scalar($value) ? trim(wp_strip_all_tags((string) $value)) : '';
            if ($text !== '') {
                $data[] = ['name' => (string) $name, 'value' => $text];
            }
        }

        return [
            'group_id'    => $groupId,
            'group_label' => $groupLabel,
            'item_id'     => $itemId,
            'data'        => $data,
        ];
    }
}
