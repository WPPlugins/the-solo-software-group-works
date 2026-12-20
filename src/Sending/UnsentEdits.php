<?php
// src/Sending/UnsentEdits.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Sending;

defined('ABSPATH') || exit;

/**
 * Unsent edits, kept where they were started (decision 110): a send
 * changed and closed is saved as typed, and the same Send opens it
 * again as it was left. They live in the person's own user meta, one
 * entry per kind, subject and notifier, so two people never see each
 * other's half-written words and nothing new is stored on the record.
 *
 * The list stays small: at most MAX entries, the oldest dropped as a
 * new one comes, and none kept past MAX_AGE, so an edit abandoned for
 * a month does not come back.
 */
final class UnsentEdits
{
    public const META    = 'tssg_works_unsent';
    public const MAX     = 20;
    public const MAX_AGE = 2592000; // 30 days

    /**
     * The entry's key: the kind, the subject's model and id, and the
     * notifier where the send names one.
     */
    public static function key(string $kind, ?object $subject, array $options): string
    {
        $about = $subject === null ? '' : get_class($subject) . '#' . (int) ($subject->id ?? 0);
        $slug  = is_scalar($options['slug'] ?? null) ? (string) $options['slug'] : '';

        // A notifier with no slug is named by its row.
        if ($slug === '' && (int) ($options['notifier'] ?? 0) > 0) {
            $slug = '#' . (int) $options['notifier'];
        }

        return $kind . '|' . $about . '|' . $slug;
    }

    /** Keeps the content under the key, newest last, the list held to MAX. */
    public static function put(int $userId, string $key, array $content): void
    {
        if ($userId <= 0 || $key === '') {
            return;
        }

        $entries       = self::load($userId);
        unset($entries[$key]);
        $entries[$key] = ['at' => time(), 'content' => $content];

        uasort($entries, static fn(array $a, array $b): int => $a['at'] <=> $b['at']);

        while (count($entries) > self::MAX) {
            array_shift($entries);
        }

        self::save($userId, $entries);
    }

    /** What was kept under the key, or null. */
    public static function get(int $userId, string $key): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $entries = self::load($userId);

        return isset($entries[$key]) ? (array) $entries[$key]['content'] : null;
    }

    /** Drops the entry under the key. */
    public static function drop(int $userId, string $key): void
    {
        if ($userId <= 0) {
            return;
        }

        $entries = self::load($userId);

        if (!isset($entries[$key])) {
            return;
        }

        unset($entries[$key]);
        self::save($userId, $entries);
    }

    /**
     * The person's entries, those past MAX_AGE left out.
     *
     * @return array<string, array{at: int, content: array}>
     */
    public static function load(int $userId): array
    {
        $stored  = get_user_meta($userId, self::META, true);
        $oldest  = time() - self::MAX_AGE;
        $entries = [];

        foreach (is_array($stored) ? $stored : [] as $key => $entry) {
            if (!is_array($entry) || !is_array($entry['content'] ?? null) || (int) ($entry['at'] ?? 0) < $oldest) {
                continue;
            }

            $entries[(string) $key] = ['at' => (int) $entry['at'], 'content' => $entry['content']];
        }

        return $entries;
    }

    private static function save(int $userId, array $entries): void
    {
        if ($entries === []) {
            delete_user_meta($userId, self::META);
            return;
        }

        update_user_meta($userId, self::META, $entries);
    }
}
