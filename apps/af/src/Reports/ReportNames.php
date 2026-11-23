<?php
// src/Reports/ReportNames.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Expenses\PartyJobs;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Repository\VendorRepository;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\Items;
use TSSG\Works\Contracts\Party;
use TSSG\Works\Controllers\Public\GoController;

/**
 * The names a report puts beside the ids the journal keeps
 * (modules/reports.md 5): a client and a job through core's Party
 * contract and an item through its Items contract, since Books reads
 * no CRM table, and a vendor from Books' own. Each is read once per
 * request, the clients, the jobs and the vendors in one ask for the
 * ids that are new. A record that is gone, or a site with no
 * provider, still gets a label, so a row is never blank: the report
 * says "Client 12" and its figure stands.
 */
final class ReportNames
{
    /** @var array<int, string> */
    private static array $clients = [];

    /** @var array<int, string> */
    private static array $vendors = [];

    /** @var array<int, string> */
    private static array $jobs = [];

    /** @var array<int, string> job id => the short link to its page */
    private static array $jobUrls = [];

    /** @var array<int, string> */
    private static array $items = [];

    /**
     * @param  list<int> $ids
     * @return array<int, string> client id => display name
     */
    public static function clients(array $ids): array
    {
        $ids     = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        $missing = array_values(array_filter($ids, static fn(int $id): bool => !isset(self::$clients[$id])));

        if ($missing !== []) {
            $party = Apps::provider(Party::class);
            $names = $party instanceof Party ? $party->names($missing) : [];

            foreach ($missing as $id) {
                $name               = trim((string) ($names[$id] ?? ''));
                self::$clients[$id] = $name !== '' ? $name : 'Client ' . $id;
            }
        }

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = self::$clients[$id];
        }

        return $out;
    }

    public static function client(int $id): string
    {
        return $id > 0 ? self::clients([$id])[$id] : '';
    }

    /**
     * @param  list<int> $ids
     * @return array<int, string> vendor id => name
     */
    public static function vendors(array $ids): array
    {
        $ids     = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        $missing = array_values(array_filter($ids, static fn(int $id): bool => !isset(self::$vendors[$id])));

        if ($missing !== []) {
            foreach ((new VendorRepository())->findByIds($missing) as $vendor) {
                if ($vendor instanceof Vendor) {
                    self::$vendors[(int) $vendor->id] = $vendor->displayTitle();
                }
            }
            foreach ($missing as $id) {
                self::$vendors[$id] ??= 'Vendor ' . $id;
            }
        }

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = self::$vendors[$id];
        }

        return $out;
    }

    public static function vendor(int $id): string
    {
        return $id > 0 ? self::vendors([$id])[$id] : '';
    }

    /**
     * The jobs given, as the pickers label them: 'PROJ-000012
     * Johnson deck (Active)'. Read in one ask through Party::jobs(),
     * which also answers a trashed job, since a line posted for it
     * outlives it; the client a job was posted with is how the
     * journal keeps the ids, and is not needed to name one.
     *
     * @param  array<int, list<int>> $byClient client id => job ids; 0 for a job posted with no client
     * @return array<int, string> job id => label
     */
    public static function jobs(array $byClient): array
    {
        $ids = [];
        foreach ($byClient as $jobIds) {
            foreach ($jobIds as $id) {
                if ((int) $id > 0) {
                    $ids[(int) $id] = true;
                }
            }
        }
        $ids = array_keys($ids);

        $missing = array_values(array_filter($ids, static fn(int $id): bool => !isset(self::$jobs[$id])));
        if ($missing !== []) {
            $party = Apps::provider(Party::class);
            foreach ($party instanceof Party ? $party->jobs($missing) : [] as $job) {
                self::$jobs[$job->id]    = PartyJobs::label($job);
                self::$jobUrls[$job->id] = GoController::recordUrl($job->type === 'service' ? 'service' : 'project', $job->id);
            }
            foreach ($missing as $id) {
                self::$jobs[$id] ??= 'Job ' . $id;
            }
        }

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = self::$jobs[$id];
        }

        return $out;
    }

    /** The short link to a job jobs() has named; '' for a job that is gone. */
    public static function jobUrl(int $id): string
    {
        return self::$jobUrls[$id] ?? '';
    }

    /**
     * The Library's items by id, through core's Items contract: the
     * live catalog in one ask, then each id it does not hold, which
     * is a trashed item a posted line still names.
     *
     * @param  list<int> $ids
     * @return array<int, string> item id => name
     */
    public static function items(array $ids): array
    {
        $ids     = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        $missing = array_values(array_filter($ids, static fn(int $id): bool => !isset(self::$items[$id])));

        if ($missing !== []) {
            $catalog = Apps::provider(Items::class);
            if ($catalog instanceof Items) {
                foreach ($catalog->all() as $item) {
                    self::$items[$item->id] = $item->name;
                }
                foreach ($missing as $id) {
                    if (!isset(self::$items[$id])) {
                        $name = trim((string) ($catalog->find($id)?->name ?? ''));
                        if ($name !== '') {
                            self::$items[$id] = $name;
                        }
                    }
                }
            }
            foreach ($missing as $id) {
                self::$items[$id] ??= 'Item ' . $id;
            }
        }

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = self::$items[$id];
        }

        return $out;
    }

    /**
     * Every live item's id by its name as a line's title is compared
     * with one, trimmed and lowercased: what Sales by Item counts an
     * untagged line under.
     *
     * @return array<string, int>
     */
    public static function itemsByName(): array
    {
        $catalog = Apps::provider(Items::class);
        $byName  = [];

        foreach ($catalog instanceof Items ? $catalog->all() : [] as $item) {
            $byName[mb_strtolower(trim($item->name), 'UTF-8')] ??= $item->id;
        }

        return $byName;
    }
}
