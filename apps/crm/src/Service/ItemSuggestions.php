<?php
// src/Service/ItemSuggestions.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\Item;
use TSSG\Works\Crm\Repository\ItemRepository;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\ValidationError;

/**
 * Suggested from your invoices (CRM_V2.md, section 12): how the
 * Items tab starts on a site that has been billing for years. The
 * titles typed most often on invoice and proposal lines that no live
 * item is named for, each with how many lines carry it and the rate
 * and taxable switch those lines most often have, so one tap makes
 * the item the business has been typing all along.
 *
 * Everything here is counted in code from the lines as they stand.
 * A title needs two uses, since one line is not a habit. Adding a
 * suggestion makes the item whole, through the same door as every
 * item made in one step (Item::createFrom()), and the title then has
 * an item named for it and is no longer suggested. Hiding the panel
 * is one setting for the whole site, a Works Admin's to set.
 */
final class ItemSuggestions
{
    /** How many typed lines make a title worth suggesting. */
    private const MIN_USES = 2;

    /**
     * The titles typed most often on invoice and proposal lines that
     * no live item is named for.
     *
     * @return list<array{title: string, count: int, rate: ?string, taxable: bool}>
     */
    public static function top(int $limit = 20): array
    {
        $repo   = new ItemRepository();
        $titles = $repo->typedTitles(self::MIN_USES, $limit);
        if ($titles === []) {
            return [];
        }

        $read = self::read($repo->typedTitleFigures(array_column($titles, 'key')));
        $top  = [];

        foreach ($titles as $title) {
            $figures = $read[$title['key']] ?? null;
            if ($figures === null) {
                continue;
            }

            $top[] = ['title' => $figures['title'], 'count' => $title['uses']] + $figures;
        }

        return $top;
    }

    /**
     * Make the item a suggestion offers, by its title: named as the
     * title is most often spelled, at the rate and with the taxable
     * switch its lines most often have. The figures are read again
     * here, never taken from the page.
     */
    public static function add(string $title): Item|ValidationError
    {
        $key     = mb_strtolower(trim($title), 'UTF-8');
        $read    = $key === '' ? [] : self::read((new ItemRepository())->typedTitleFigures([$key]));
        $figures = $read[$key] ?? (reset($read) ?: null);

        if ($figures === null) {
            return ValidationError::validation('name', 'That suggestion is no longer here. Reload the page to see what waits.');
        }

        return Item::createFrom([
            'name'         => $figures['title'],
            'default_rate' => $figures['rate'],
            'taxable'      => $figures['taxable'] ? 1 : 0,
        ], Item::SOURCE_SUGGESTION);
    }

    /** Whether a Works Admin has hidden the panel. */
    public static function hidden(): bool
    {
        return Settings::bool(SettingKeys::ITEM_SUGGESTIONS_HIDDEN, false);
    }

    /** A Works Admin's dismissal: the panel is gone for everyone. */
    public static function hide(): void
    {
        Settings::set(SettingKeys::ITEM_SUGGESTIONS_HIDDEN, 1);
    }

    /** A Works Admin's way back: the panel shows again while a suggestion waits. */
    public static function show(): void
    {
        Settings::delete(SettingKeys::ITEM_SUGGESTIONS_HIDDEN);
    }

    /**
     * Each title's most common spelling, rate and taxable switch,
     * from the rows the repository counted. The three are settled
     * apart, so the usual rate is the usual rate whichever way the
     * switch stood on those lines. A line with no figure says nothing
     * about the rate; a title none of whose lines has one gets none.
     *
     * @param list<array{key: string, title: string, rate: ?string, taxable: bool, uses: int}> $rows
     * @return array<string, array{title: string, rate: ?string, taxable: bool}>
     */
    private static function read(array $rows): array
    {
        $tallies = [];

        foreach ($rows as $row) {
            $tally = &$tallies[$row['key']];
            $tally ??= ['title' => [], 'rate' => [], 'taxable' => []];

            $tally['title'][$row['title']] = ($tally['title'][$row['title']] ?? 0) + $row['uses'];
            $switch                        = $row['taxable'] ? 'yes' : 'no';
            $tally['taxable'][$switch]     = ($tally['taxable'][$switch] ?? 0) + $row['uses'];

            if ($row['rate'] !== null) {
                $rate                 = number_format((float) $row['rate'], 2, '.', '');
                $tally['rate'][$rate] = ($tally['rate'][$rate] ?? 0) + $row['uses'];
            }

            unset($tally);
        }

        $read = [];
        foreach ($tallies as $key => $tally) {
            $rate = self::mostCommon($tally['rate']);

            $read[(string) $key] = [
                'title'   => (string) self::mostCommon($tally['title']),
                'rate'    => $rate === null ? null : (string) $rate,
                'taxable' => self::mostCommon($tally['taxable']) !== 'no',
            ];
        }

        return $read;
    }

    /**
     * The value counted most; of two counted alike, the one met
     * first, which the repository's order makes the same every time.
     *
     * @param array<array-key, int> $counts
     */
    private static function mostCommon(array $counts): string|int|null
    {
        $most = null;
        $best = 0;

        foreach ($counts as $value => $count) {
            if ($count > $best) {
                $most = $value;
                $best = $count;
            }
        }

        return $most;
    }
}
