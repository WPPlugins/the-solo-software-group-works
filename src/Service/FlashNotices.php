<?php
// src/Service/FlashNotices.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

/**
 * One-shot post-redirect notices.
 *
 * An action writes a notice, redirects, and the next admin page
 * render pulls it and clears it. Held in a per-user transient
 * rather than a query param so the payload can be structured,
 * cannot be truncated or mangled by URL handling, and does not
 * survive a refresh or a shared link.
 *
 * Payload:
 *   tone      success | warning | error. Drives the accent only.
 *   headline  one line, the result in plain terms.
 *   details   supporting lines. Skips, failures, breakdowns.
 *   link      optional ['url' => ..., 'label' => ...] pointing at
 *             wherever the full record lives, e.g. the send log.
 *
 * Short TTL on purpose: a notice that outlives the redirect it
 * belongs to is worse than no notice.
 */
final class FlashNotices
{
    private const TTL      = 60;
    private const PREFIX   = 'tssg_flash_';
    private const TONES    = ['success', 'warning', 'error'];

    public static function push(
        string $headline,
        array  $details = [],
        ?array $link    = null,
        string $tone    = 'success'
    ): void {
        $headline = trim($headline);
        if ($headline === '') {
            return;
        }

        set_transient(self::key(), [
            'tone'     => in_array($tone, self::TONES, true) ? $tone : 'success',
            'headline' => $headline,
            'details'  => array_values(array_filter(array_map(
                static fn ($line) => trim((string) $line),
                $details
            ))),
            'link'     => self::normalizeLink($link),
        ], self::TTL);
    }

    /**
     * Read and clear. Returns an empty array when there is
     * nothing pending, which is what the partial checks.
     */
    public static function pull(): array
    {
        $payload = get_transient(self::key());

        if (!is_array($payload) || empty($payload['headline'])) {
            return [];
        }

        delete_transient(self::key());

        return $payload;
    }

    private static function normalizeLink(?array $link): ?array
    {
        if (!$link || empty($link['url']) || empty($link['label'])) {
            return null;
        }

        return [
            'url'   => (string) $link['url'],
            'label' => (string) $link['label'],
        ];
    }

    private static function key(): string
    {
        return self::PREFIX . get_current_user_id();
    }
}
