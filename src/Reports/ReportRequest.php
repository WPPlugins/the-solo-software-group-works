<?php
// src/Reports/ReportRequest.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports;

defined('ABSPATH') || exit;

use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;

/**
 * The parameters one dataset is built for. fromQuery() is the one
 * place a report's arguments are read, against the validated map
 * the report declares, the way FilterCollection::fromGlobals()
 * reads a list's: an argument not in the map is dropped before it
 * reaches a query. The controller hands it the query array; a
 * report never reads request input itself.
 */
final class ReportRequest
{
    private const DATE = 'Y-m-d';

    /** @param array<string, string> $filters name => value */
    public function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly ?string $compareFrom,
        public readonly ?string $compareTo,
        public readonly string $basis,
        public readonly array $filters,
        public readonly string $currency,
    ) {
    }

    /**
     * @param array<string, mixed> $query from, to ('Y-m-d'), compare ('previous' | 'last_year'), basis, and the report's filters by name
     */
    public static function fromQuery(AbstractReport $report, array $query): self
    {
        $to   = self::date($query['to'] ?? null) ?? gmdate(self::DATE);
        $from = self::date($query['from'] ?? null) ?? gmdate('Y-m-01', strtotime($to));
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        [$compareFrom, $compareTo] = $report::comparison()
            ? self::comparisonRange((string) ($query['compare'] ?? ''), $from, $to)
            : [null, null];

        $bases = $report::bases();
        $basis = (string) ($query['basis'] ?? '');
        if ($bases === []) {
            $basis = '';
        } elseif (!in_array($basis, $bases, true)) {
            $basis = $bases[0];
        }

        $filters = [];
        foreach ($report::filters() as $name => $filter) {
            if (!isset($query[$name]) || !is_scalar($query[$name])) {
                continue;
            }
            $value   = (string) $query[$name];
            $options = $filter['options'] ?? null;
            if (is_callable($options)) {
                $options = $options();
            }
            if (is_array($options) && $options !== [] && !array_key_exists($value, $options)) {
                continue;
            }
            $filters[$name] = $value;
        }

        return new self(
            $from,
            $to,
            $compareFrom,
            $compareTo,
            $basis,
            $filters,
            Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD')
        );
    }

    /** Stable for the same parameters; the cache key with the report's dataVersion() beside it. */
    public function cacheKey(): string
    {
        return md5(serialize(get_object_vars($this)));
    }

    private static function date(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        $parsed = \DateTimeImmutable::createFromFormat('!' . self::DATE, $value);

        return $parsed !== false && $parsed->format(self::DATE) === $value ? $value : null;
    }

    /** @return array{0: ?string, 1: ?string} */
    private static function comparisonRange(string $compare, string $from, string $to): array
    {
        $start = new \DateTimeImmutable($from);
        $end   = new \DateTimeImmutable($to);

        if ($compare === 'previous') {
            $days = $start->diff($end)->days + 1;

            return [
                $start->modify("-{$days} days")->format(self::DATE),
                $end->modify("-{$days} days")->format(self::DATE),
            ];
        }
        if ($compare === 'last_year') {
            return [
                $start->modify('-1 year')->format(self::DATE),
                $end->modify('-1 year')->format(self::DATE),
            ];
        }

        return [null, null];
    }
}
