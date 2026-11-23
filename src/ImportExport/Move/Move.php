<?php
// src/ImportExport/Move/Move.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Move;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\ImportExport\ImportContext;

/**
 * The cards of a move, as the page and its handler ask for them
 * (MOVE.md). Core has no card of its own: each installed app hands
 * its cards over through moveCards(), and a class the build does not
 * carry is dropped, the way every other seam drops one.
 *
 * A source is the product a business is leaving. QuickBooks is the
 * one there is; a second is a row here and its cards, with nothing
 * else to change (MOVE.md, A second source).
 */
final class Move
{
    public const PAGE = 'tssg-move';

    public const QUICKBOOKS = 'quickbooks';

    /** How surely a file must be a card's before the page says so without asking. */
    public const SURE = 60;

    /** Source => the name a person reads and the prefix its cards' importer ids open with. */
    private const SOURCES = [
        self::QUICKBOOKS => ['label' => 'QuickBooks', 'prefix' => 'qb'],
    ];

    /** @var list<class-string<AbstractMoveCard>> */
    private static array $registered = [];

    /**
     * Lists a card no app does. The smoke fixtures under
     * bin/smoke/move/, which no zip carries, reach a development
     * site's page this way.
     *
     * @param class-string<AbstractMoveCard> $class
     */
    public static function register(string $class): void
    {
        if (!in_array($class, self::$registered, true)) {
            self::$registered[] = $class;
        }
    }

    public static function has(string $source): bool
    {
        return isset(self::SOURCES[$source]);
    }

    public static function label(string $source): string
    {
        return self::SOURCES[$source]['label'] ?? '';
    }

    public static function prefix(string $source): string
    {
        return self::SOURCES[$source]['prefix'] ?? '';
    }

    /**
     * A source's cards in the order the page draws them, a class the
     * build does not carry dropped.
     *
     * @return list<class-string<AbstractMoveCard>>
     */
    public static function cards(string $source): array
    {
        $cards = [];

        foreach (array_merge(Apps::merged('moveCards'), self::$registered) as $class) {
            if (is_string($class)
                && class_exists($class)
                && is_subclass_of($class, AbstractMoveCard::class)
                && $class::source() === $source
            ) {
                $cards[$class] = $class::order();
            }
        }

        asort($cards, SORT_NUMERIC);

        return array_keys($cards);
    }

    /** @return ?class-string<AbstractMoveCard> the card that reads a list, or null */
    public static function card(string $source, string $list): ?string
    {
        foreach (self::cards($source) as $class) {
            if ($class::listKey() === $list) {
                return $class;
            }
        }

        return null;
    }

    /**
     * What a card's Import button reads: "Import to CRM", "Import to
     * Books". The page belongs to no app, so the button says where
     * the rows are going, by the label of the app the card is of. A
     * card no app owns, a smoke fixture, reads Import alone.
     *
     * @param class-string<AbstractMoveCard> $card
     */
    public static function importLabel(string $card): string
    {
        $slug = Apps::ownerOfClass($card);
        $app  = $slug !== null ? Apps::get($slug) : null;

        return $app !== null ? 'Import to ' . $app::LABEL : 'Import';
    }

    /**
     * A card that is no list says its staged file has been used: its
     * own action has written what the file was for (Books' opening
     * balances, kept or posted). The page then stops putting the file
     * back on its card, as it does once an import has left no row
     * waiting (MoveHandler::run(), MoveHandler::staged()), and the
     * card's standing line says what came of it. A file that may be
     * used again as it stands, a trial balance compared on one basis
     * and then the other, is not marked.
     */
    public static function used(string $token): void
    {
        $state = ImportContext::readState($token);

        if ($state !== null) {
            ImportContext::writeState($token, ['used' => true] + $state);
        }
    }

    /**
     * The views other apps add under a card's result
     * (AbstractApp::moveResultPanels()): every installed app but the
     * card's own is asked, in app order, and an app the person may
     * not enter adds nothing.
     *
     * @param class-string<AbstractMoveCard> $card
     * @return list<string>
     */
    public static function resultPanels(string $source, string $card): array
    {
        $own    = Apps::ownerOfClass($card);
        $panels = [];

        foreach (Apps::all() as $slug => $app) {
            if ($slug === $own || !Access::hasApp($slug)) {
                continue;
            }

            foreach ($app::moveResultPanels($source, $card::listKey()) as $view) {
                $panels[] = (string) $view;
            }
        }

        return $panels;
    }

    /**
     * The cards a file could be for, most sure first, each with how
     * sure it is. Where two cards read the same headers, the file
     * breaks the tie: what each card finds in a few of its rows, or
     * in the title lines above its header, is added to its score.
     *
     * @param list<string>             $headers
     * @param list<array<int, string>> $samples the first rows under the header
     * @param list<array<int, string>> $above   the rows above it
     * @return array<class-string<AbstractMoveCard>, int>
     */
    public static function candidates(string $source, array $headers, string $ext, array $samples = [], array $above = []): array
    {
        $scores = [];

        foreach (self::cards($source) as $class) {
            $score = $class::recognises($headers, $ext);

            if ($score >= self::SURE) {
                $scores[$class] = min(100, $score) + $class::evidence($headers, $samples, $above);
            }
        }

        arsort($scores, SORT_NUMERIC);

        return $scores;
    }

    /**
     * The card a file is most surely for, or null when none reaches
     * SURE or two tie.
     *
     * @param list<string>             $headers
     * @param list<array<int, string>> $samples
     * @param list<array<int, string>> $above
     * @return ?class-string<AbstractMoveCard>
     */
    public static function recognise(string $source, array $headers, string $ext, array $samples = [], array $above = []): ?string
    {
        $scores = self::candidates($source, $headers, $ext, $samples, $above);
        $best   = array_key_first($scores);

        if ($best === null) {
            return null;
        }

        $runnerUp = array_values($scores)[1] ?? null;

        return $runnerUp !== null && $runnerUp === $scores[$best] ? null : $best;
    }

    /**
     * The cards a site has, a line each in the card's own words, for
     * the assistant's guide to the page: the guide is core's and the
     * cards are the apps', so what it says of them is asked of them.
     */
    public static function guide(string $source): string
    {
        $lines = [];

        foreach (self::cards($source) as $class) {
            $about   = trim($class::guide());
            $lines[] = $class::label() . ($about !== '' ? ': ' . $about : '.');
        }

        if ($lines === []) {
            return 'Nothing installed on this site reads a ' . self::label($source) . ' file.';
        }

        return "The sections on this site, in the page's order:\n" . implode("\n", $lines);
    }

    /**
     * The page's address, with the page a person came from where one
     * is named, so the way back leads there: to its tab, where the
     * page has tabs and the way in stood on one (Settings, System).
     */
    public static function url(string $from = '', string $tab = ''): string
    {
        $url = admin_url('admin.php?page=' . self::PAGE);

        if ($from === '') {
            return $url;
        }

        return add_query_arg(array_filter(['from' => $from, 'tab' => $tab]), $url);
    }
}
