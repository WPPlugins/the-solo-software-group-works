<?php
// src/Vendors/VendorResolver.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Vendors;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Model\VendorAlias;
use TSSG\Works\Af\Repository\VendorAliasRepository;
use TSSG\Works\Af\Repository\VendorRepository;
use TSSG\Works\Utils\Log;

/**
 * Which vendor a payee string means (modules/vendors.md 5, AI_IN_BOOKS.md
 * 3.5), in code and before any model is asked: an alias that matches
 * exactly, then one whose pattern starts the string, then one the
 * string contains, each on the normalised forms, then a live vendor
 * whose normalised name equals the normalised payee. A hit on an
 * alias moves its hit_count and last_hit_at. The expense editor asks
 * when a payee is typed, the receipt reading asks for the sender, and
 * Banking's rules pass asks later; search() is the picker's list,
 * names and aliases alike.
 */
final class VendorResolver
{
    private VendorRepository $vendors;
    private VendorAliasRepository $aliases;

    public function __construct()
    {
        $this->vendors = new VendorRepository();
        $this->aliases = new VendorAliasRepository();
    }

    // -- Resolving

    public function resolve(string $payee): ?Vendor
    {
        $wanted = self::normalise($payee);
        if ($wanted === '') {
            return null;
        }

        $aliases = $this->aliases->findAllAliases();

        foreach ([VendorAlias::MATCH_EXACT, VendorAlias::MATCH_PREFIX, VendorAlias::MATCH_CONTAINS] as $kind) {
            foreach ($aliases as $alias) {
                if ((string) $alias->match_kind !== $kind || !self::matches($kind, self::normalise((string) $alias->pattern), $wanted)) {
                    continue;
                }

                $vendor = Vendor::find((int) $alias->vendor_id);
                if (!$this->isLive($vendor)) {
                    continue;
                }

                $this->aliases->recordHit((int) $alias->id);
                Log::debug('[af] payee resolved to vendor ' . $vendor->id . ' by alias ' . $alias->id);

                return $vendor;
            }
        }

        foreach ($this->vendors->findLive() as $vendor) {
            if (self::normalise((string) $vendor->name) === $wanted) {
                return $vendor;
            }
        }

        return null;
    }

    /**
     * Lowercase, one space, store numbers (#4411) and trailing
     * references stripped: the string aliases are compared on.
     */
    public static function normalise(string $payee): string
    {
        $text = mb_strtolower(trim($payee));
        $text = preg_replace('/#\s*\d+/u', ' ', $text) ?? $text;
        $text = preg_replace('/(?:\s+[\d*\-\/]+)+$/u', '', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text, " \t\n\r\0\x0B.,;:-*");
    }

    private static function matches(string $kind, string $pattern, string $payee): bool
    {
        if ($pattern === '') {
            return false;
        }

        return match ($kind) {
            VendorAlias::MATCH_EXACT    => $pattern === $payee,
            VendorAlias::MATCH_PREFIX   => str_starts_with($payee, $pattern),
            VendorAlias::MATCH_CONTAINS => str_contains($payee, $pattern),
            default                     => false,
        };
    }

    // -- The picker's list

    /**
     * Live vendors whose name or alias contains the term, the name
     * hits first, each with the alias that matched when the name did
     * not ("Home Depot (also HOME DEPOT #4411)"); staff vendors only
     * when asked.
     *
     * @return list<array{vendor: Vendor, alias: ?string}>
     */
    public function search(string $term, int $limit, bool $includeStaff = false): array
    {
        $term = trim($term);
        if ($term === '' || $limit <= 0) {
            return [];
        }

        $out  = [];
        $seen = [];
        foreach ($this->vendors->searchLive($term, $limit, $includeStaff) as $vendor) {
            $out[]                    = ['vendor' => $vendor, 'alias' => null];
            $seen[(int) $vendor->id] = true;
        }

        if (count($out) >= $limit) {
            return array_slice($out, 0, $limit);
        }

        $needle = mb_strtolower($term);
        foreach ($this->aliases->findAllAliases() as $alias) {
            if (!str_contains(mb_strtolower((string) $alias->pattern), $needle) || isset($seen[(int) $alias->vendor_id])) {
                continue;
            }

            $vendor = Vendor::find((int) $alias->vendor_id);
            if (!$this->isLive($vendor) || ($vendor->isStaff() && !$includeStaff)) {
                continue;
            }

            $out[]                    = ['vendor' => $vendor, 'alias' => (string) $alias->pattern];
            $seen[(int) $vendor->id] = true;

            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    private function isLive(?Vendor $vendor): bool
    {
        return $vendor instanceof Vendor && !$vendor->isDraft() && !$vendor->isDeleted() && !$vendor->isArchived();
    }
}
