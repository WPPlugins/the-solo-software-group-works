<?php
// src/Service/ReleaseNotes.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Edition;

/**
 * The running version's changelog entry, read from the readme the
 * build shipped, so the dashboard's "What's new" card and the
 * release notes a person reads on the listing are one text. The
 * paid zip ships readme-paid.txt as readme.txt; the dev tree holds
 * both, and the paid edition reads the paid one there.
 *
 * A changelog entry is the block under "= X.Y.Z =" in the
 * "== Changelog ==" section: one "* " line per change, continued
 * on lines that start with whitespace, ending at the next heading.
 */
final class ReleaseNotes
{
    /** @return string[] the running version's changes, in user terms */
    public static function current(): array
    {
        return self::notesFor(TSSG_WORKS_VERSION);
    }

    /** @return string[] */
    public static function notesFor(string $version): array
    {
        $text  = self::readme();
        $start = strpos($text, "\n= " . $version . " =");

        if ($text === '' || $start === false) {
            return [];
        }

        $block = substr($text, $start + strlen("\n= " . $version . " ="));
        $end   = strpos($block, "\n= ");

        if ($end !== false) {
            $block = substr($block, 0, $end);
        }

        $notes = [];

        foreach (preg_split('/\R/', $block) ?: [] as $line) {
            if (str_starts_with($line, '* ')) {
                $notes[] = trim(substr($line, 2));
            } elseif ($notes !== [] && $line !== '' && ctype_space($line[0])) {
                $notes[count($notes) - 1] .= ' ' . trim($line);
            }
        }

        return array_values(array_filter(array_map(
            static fn (string $note): string => trim((string) preg_replace('/\s+/', ' ', $note)),
            $notes
        )));
    }

    private static function readme(): string
    {
        $dir  = TSSG_WORKS_PLUGIN_DIR;
        $paid = $dir . 'readme-paid.txt';
        $file = !Edition::isFree() && is_readable($paid) ? $paid : $dir . 'readme.txt';

        return is_readable($file) ? (string) file_get_contents($file) : '';
    }
}
