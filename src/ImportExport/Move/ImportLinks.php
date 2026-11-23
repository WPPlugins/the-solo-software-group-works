<?php
// src/ImportExport/Move/ImportLinks.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Move;

defined('ABSPATH') || exit;

use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\ImportLink;
use TSSG\Works\Repository\ImportLinkRepository;
use TSSG\Works\Utils\Log;

/**
 * The record of a move, as the cards and the pages around them ask
 * it (MOVE.md, The record). Every read and write of
 * tssg_works_import_links goes through here, so the rule that a row
 * is known by its folded name is applied in one place.
 *
 * A record names its target by class and id, which binds no app's
 * schema: a card of the CRM's and a card of Books' write to the one
 * table, and a card may read what an earlier one carried without
 * naming the app that wrote it (the items' account names, which
 * Books attaches once the chart arrives).
 */
final class ImportLinks
{
    public static function find(string $source, string $list, string $name): ?ImportLink
    {
        return self::repo()->findByKey($source, $list, Fold::key($name));
    }

    /**
     * Write the row for a name, or bring the one that stands up to
     * this read: its record, how it came to be linked, the row's
     * fingerprint, what it carries and the run that touched it. The
     * key is written once and never moves.
     */
    public static function record(
        string $source,
        string $list,
        string $name,
        AbstractModel $record,
        string $outcome,
        string $fingerprint,
        array $carried,
        string $runToken
    ): ImportLink {
        $link = self::find($source, $list, $name) ?? new ImportLink([
            'source'       => $source,
            'list'         => $list,
            'external_key' => Fold::key($name),
            'created_by'   => get_current_user_id() ?: null,
        ]);

        $link->external_name = mb_substr(trim($name), 0, 255);
        $link->target_type   = get_class($record);
        $link->target_id     = (int) $record->id;
        $link->outcome       = $outcome;
        $link->fingerprint   = $fingerprint;
        $link->carried       = $carried === [] ? null : wp_json_encode($carried);
        $link->run_token     = $runToken !== '' ? $runToken : null;

        // A record with no link is one the next pass would make again,
        // so a link that did not save is said where it can be found.
        if (!$link->save()) {
            Log::debug('[move] no link was written for a ' . $list . ' row of ' . $source . ', now ' . get_class($record) . ' ' . (int) $record->id);
        }

        return $link;
    }

    /**
     * Note that a run read a row and found it as it was: the run and
     * what the row carries move, nothing else does.
     */
    public static function touch(ImportLink $link, string $fingerprint, array $carried, string $runToken): void
    {
        $link->fingerprint = $fingerprint;
        $link->carried     = $carried === [] ? null : wp_json_encode($carried);
        $link->run_token   = $runToken !== '' ? $runToken : null;
        $link->save();
    }

    /** @return list<ImportLink> the rows a run last touched in a list */
    public static function ofRun(string $runToken, string $list): array
    {
        return self::repo()->findOfRun($runToken, $list);
    }

    /** The run that last touched a list, '' when the list was never brought in. */
    public static function latestRun(string $source, string $list): string
    {
        return self::repo()->latestRun($source, $list);
    }

    /**
     * Every row of a list with what it carries, for the card that
     * comes later.
     *
     * @return list<ImportLink>
     */
    public static function carrying(string $source, string $list): array
    {
        return self::repo()->findOfList($source, $list);
    }

    /** @return list<ImportLink> the rows that name one record */
    public static function forRecord(AbstractModel $record): array
    {
        return self::repo()->findForTarget(get_class($record), (int) $record->id);
    }

    /**
     * Per list: brought in, linked, left out, and the last run's day.
     *
     * @return array<string, array{created: int, linked: int, left: int, last: string}>
     */
    public static function counts(string $source): array
    {
        return self::repo()->countsBySource($source);
    }

    /** The record was deleted for good: keep the key, drop the name. */
    public static function forget(string $targetType, int $targetId): void
    {
        if ($targetType !== '' && $targetId > 0) {
            self::repo()->forgetTarget($targetType, $targetId);
        }
    }

    private static function repo(): ImportLinkRepository
    {
        static $repo = null;

        return $repo ??= new ImportLinkRepository();
    }
}
