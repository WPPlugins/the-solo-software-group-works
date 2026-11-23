<?php
// src/Tax/RateResolver.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\TaxRate;
use TSSG\Works\Af\Model\TaxRateComponent;
use TSSG\Works\Af\Repository\TaxRateComponentRepository;
use TSSG\Works\Af\Repository\TaxRateRepository;

/**
 * Which rate an invoice line means on a date (modules/taxes.md 5).
 * A line that names a rate (tax_rate_ref, from per-line tax) is found
 * by the name, archived or not, since an issued invoice keeps what it
 * charged. Every other line is found by its percentage: the default
 * rate first, then the one live rate at it, compared at two decimals,
 * the precision every document stored before per-line tax. Tax no
 * rate explains gets a Resolution that says why, which the screens
 * read as Not assigned. The rates and their parts are a handful of
 * rows, read once per resolver.
 */
final class RateResolver
{
    /** @var ?array<int, TaxRate> every rate, archived ones included, by id */
    private ?array $rates = null;

    /** @var array<int, list<TaxRateComponent>> rate id => its parts */
    private array $parts = [];

    /** False while no rate was ever made: the split stands down and the engine posts as it did before the module. */
    public function hasRates(): bool
    {
        return $this->rates() !== [];
    }

    /**
     * @param array<string, mixed> $line a snapshot line: tax_rate, and tax_rate_ref when it names a rate
     */
    public function forLine(array $line, string $date): Resolution
    {
        $percent = Percent::normalise($line['tax_rate'] ?? '0') ?? '0.0000';
        $ref     = trim((string) ($line['tax_rate_ref'] ?? ''));

        if ($ref !== '') {
            foreach ($this->rates() as $rate) {
                if ((string) $rate->ref !== $ref) {
                    continue;
                }

                $parts = $this->partsOn($rate, $date);
                if ($parts !== []) {
                    return new Resolution($rate, $parts, $percent);
                }

                return new Resolution(null, [], $percent, Resolution::NOT_IN_FORCE, [$rate], $this->firstDayAfter($rate, $date));
            }
        }

        return $this->byPercent($percent, $date);
    }

    /** The parts of a rate in force on a date. @return list<TaxRateComponent> */
    public function partsOn(TaxRate $rate, string $date): array
    {
        return array_values(array_filter(
            $this->parts[(int) $rate->id] ?? [],
            static fn(TaxRateComponent $part): bool => $part->appliesOn($date)
        ));
    }

    private function byPercent(string $percent, string $date): Resolution
    {
        $matches = [];
        foreach ($this->rates() as $rate) {
            if ($rate->isArchived()) {
                continue;
            }

            $parts = $this->partsOn($rate, $date);
            if ($parts === [] || !Percent::sameAtTwoDecimals($this->sumOf($parts), $percent)) {
                continue;
            }
            if ($rate->isDefault()) {
                return new Resolution($rate, $parts, $percent);
            }

            $matches[] = [$rate, $parts];
        }

        if (count($matches) === 1) {
            return new Resolution($matches[0][0], $matches[0][1], $percent);
        }
        if (count($matches) > 1) {
            return new Resolution(null, [], $percent, Resolution::TWO_RATES, array_column($matches, 0));
        }

        // A rate that reaches the percentage on a later day explains
        // why nothing matched: its first day is after the document's.
        foreach ($this->rates() as $rate) {
            if ($rate->isArchived()) {
                continue;
            }
            foreach ($this->laterDays($rate, $date) as $day) {
                if (Percent::sameAtTwoDecimals($this->sumOf($this->partsOn($rate, $day)), $percent)) {
                    return new Resolution(null, [], $percent, Resolution::NOT_IN_FORCE, [$rate], $day);
                }
            }
        }

        return new Resolution(null, [], $percent, Resolution::NO_RATE);
    }

    /** The days after a date on which a part of the rate begins, the earliest first. @return list<string> */
    private function laterDays(TaxRate $rate, string $date): array
    {
        $days = [];
        foreach ($this->parts[(int) $rate->id] ?? [] as $part) {
            $from = (string) $part->effective_from;
            if ($from > $date) {
                $days[$from] = true;
            }
        }

        $days = array_keys($days);
        sort($days);

        return $days;
    }

    private function firstDayAfter(TaxRate $rate, string $date): ?string
    {
        return $this->laterDays($rate, $date)[0] ?? null;
    }

    /** @param list<TaxRateComponent> $parts */
    private function sumOf(array $parts): string
    {
        return Percent::sum(array_map(static fn(TaxRateComponent $part): string => $part->percent(), $parts));
    }

    /** @return array<int, TaxRate> */
    private function rates(): array
    {
        if ($this->rates !== null) {
            return $this->rates;
        }

        $this->rates = [];
        $repo        = new TaxRateRepository();
        foreach (array_merge($repo->findLive(), $repo->findArchived()) as $rate) {
            $this->rates[(int) $rate->id] = $rate;
        }

        foreach ((new TaxRateComponentRepository())->findAllParts() as $part) {
            $this->parts[(int) $part->rate_id][] = $part;
        }

        return $this->rates;
    }
}
