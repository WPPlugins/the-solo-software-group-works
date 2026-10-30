<?php
// src/Utils/NameMatch.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

/**
 * Loose name matching for the places an exact match is the wrong
 * answer.
 *
 * The list pages want strict search: an operator scanning results
 * is better served by an empty table than by a page of near
 * misses. The assistant wants the opposite. A user who types
 * "Sylvia Dickins" when the record reads "Sylvia Dickson" has not
 * asked whether that exact string exists, they have asked for a
 * person, and "no such client" is a wrong answer dressed as a
 * correct one.
 *
 * Two independent jobs, deliberately in one class because they
 * share the same notion of a word root:
 *
 *   roots()  strips inflection so "cleaning" reaches "clean".
 *            Feeds the SQL LIKE terms in PresetRepository and the
 *            label scoring in the find tools.
 *   score()  ranks a candidate label against a search phrase,
 *            tolerating a typo or two per word.
 *
 * Nothing here touches the database. Callers hold a bounded
 * candidate set already (a client's services, a search result
 * page) and rank it in PHP, which keeps the fuzziness out of the
 * query layer where it would leak into every list.
 */
final class NameMatch
{
    /** Words that carry no signal in a record name. */
    private const STOPWORDS = [
        'the', 'and', 'for', 'with', 'our', 'your', 'from',
        'a', 'an', 'of', 'to', 'my', 'his', 'her', 'their',
        'regular', 'usual', 'normal', 'standard', 'monthly',
        'weekly', 'yearly', 'annual', 'recurring',
    ];

    /** Shortest root worth matching on. */
    private const MIN_ROOT = 3;

    /** Most roots any one phrase contributes. */
    private const MAX_ROOTS = 6;

    /**
     * Edit distance a word of this length may carry and still
     * count as the same word. Two typos in a seven-letter surname
     * is generous; three would start matching unrelated names.
     */
    private const TYPO_BUDGET = [
        4  => 1,
        7  => 2,
        99 => 3,
    ];

    /** Score weights, exact first so a true match always wins. */
    private const W_EXACT  = 6;
    private const W_PREFIX = 4;
    private const W_SUBSTR = 3;
    private const W_TYPO   = 2;

    /**
     * Word roots worth matching: lowercased, stopwords and short
     * fragments dropped, common suffixes stripped so a root like
     * "clean" reaches "cleaning" and "cleans" via substring LIKE.
     *
     * A word that shrinks below the minimum keeps its original
     * form rather than being dropped, so a short name still
     * contributes something.
     *
     * @return string[] at most six unique roots
     */
    public static function roots(string $phrase): array
    {
        $words = preg_split('/[^a-z0-9]+/', strtolower($phrase)) ?: [];
        $roots = [];

        foreach ($words as $word) {
            if (strlen($word) < self::MIN_ROOT
                || in_array($word, self::STOPWORDS, true)
            ) {
                continue;
            }

            $root = self::stem($word);

            $roots[strlen($root) >= self::MIN_ROOT ? $root : $word] = true;
        }

        return array_slice(array_keys($roots), 0, self::MAX_ROOTS);
    }

    /**
     * How well a candidate label answers a search phrase. Zero
     * means no word in the phrase reached the label at all.
     *
     * Each root scores once, against its best hit anywhere in the
     * label, so a two-word phrase cannot be outranked by a label
     * that repeats one of those words four times.
     */
    public static function score(string $label, string $phrase): int
    {
        $roots = self::roots($phrase);

        if ($roots === []) {
            return 0;
        }

        $words = preg_split('/[^a-z0-9]+/', strtolower($label)) ?: [];
        $words = array_values(array_filter($words, static fn ($w) => $w !== ''));

        if ($words === []) {
            return 0;
        }

        $total = 0;

        foreach ($roots as $root) {
            $best = 0;

            foreach ($words as $word) {
                $best = max($best, self::compare($root, $word));
            }

            $total += $best;
        }

        return $total;
    }

    /**
     * Rank a set of candidates against a phrase, dropping anything
     * that scored nothing.
     *
     * $label is how a candidate turns into the text to match, so a
     * caller can join a reference and a title, or read a column,
     * without this class knowing what it holds. Ties keep the
     * order the caller supplied, which is already the module's own
     * sort.
     *
     * @param  iterable<int, mixed>    $candidates
     * @param  callable(mixed): string $label
     * @return array<int, mixed> highest scoring first
     */
    public static function rank(iterable $candidates, string $phrase, callable $label): array
    {
        $scored = [];
        $order  = 0;

        foreach ($candidates as $candidate) {
            $score = self::score($label($candidate), $phrase);

            if ($score > 0) {
                $scored[] = ['score' => $score, 'order' => $order, 'item' => $candidate];
            }

            $order++;
        }

        usort(
            $scored,
            static fn (array $a, array $b) => $b['score'] <=> $a['score']
                ?: $a['order'] <=> $b['order']
        );

        return array_column($scored, 'item');
    }

    /**
     * Whether a phrase names a candidate clearly enough to act on
     * without asking. True only when the leader scores well and
     * the runner-up does not come close, so "lawn" picks Lawn Care
     * over House Cleaning while "service" picks neither.
     *
     * @param int[] $scores every candidate's score, any order
     */
    public static function isDecisive(array $scores): bool
    {
        if ($scores === []) {
            return false;
        }

        rsort($scores);

        $leader = $scores[0];
        $runner = $scores[1] ?? 0;

        return $leader >= self::W_SUBSTR && $runner * 2 <= $leader;
    }

    /**
     * One root against one word of a label.
     *
     * Exact beats prefix beats substring beats typo, and the gap
     * between them is wide enough that a genuine match can never
     * be displaced by a near miss elsewhere in the same label.
     */
    private static function compare(string $root, string $word): int
    {
        if ($word === $root) {
            return self::W_EXACT;
        }

        $stem = self::stem($word);

        if ($stem === $root) {
            return self::W_EXACT;
        }

        if (str_starts_with($word, $root) || str_starts_with($root, $word)) {
            return self::W_PREFIX;
        }

        if (str_contains($word, $root)) {
            return self::W_SUBSTR;
        }

        return self::withinTypoBudget($root, $word) ? self::W_TYPO : 0;
    }

    /**
     * Whether two words differ only by the odd typo.
     *
     * Length is checked first because levenshtein() on wildly
     * different words is wasted work, and a budget alone would let
     * a three-letter word reach a six-letter one.
     */
    private static function withinTypoBudget(string $a, string $b): bool
    {
        $shortest = min(strlen($a), strlen($b));

        if ($shortest < self::MIN_ROOT || abs(strlen($a) - strlen($b)) > 2) {
            return false;
        }

        $budget = self::TYPO_BUDGET[99];

        foreach (self::TYPO_BUDGET as $length => $allowed) {
            if ($shortest <= $length) {
                $budget = $allowed;
                break;
            }
        }

        return levenshtein($a, $b) <= $budget;
    }

    /**
     * Strip the inflection English adds to a noun or verb. Crude
     * by design: the result is a LIKE term and a comparison key,
     * never anything a person reads.
     */
    private static function stem(string $word): string
    {
        if (strlen($word) >= 6 && str_ends_with($word, 'ing')) {
            return substr($word, 0, -3);
        }

        if (strlen($word) >= 5 && (str_ends_with($word, 'es') || str_ends_with($word, 'ed'))) {
            return substr($word, 0, -2);
        }

        if (strlen($word) >= 4 && str_ends_with($word, 's')) {
            return substr($word, 0, -1);
        }

        return $word;
    }
}
