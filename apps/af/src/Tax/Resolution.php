<?php
// src/Tax/Resolution.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Tax;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\TaxRate;
use TSSG\Works\Af\Model\TaxRateComponent;
use TSSG\Works\Utils\FormatUtils;

/**
 * What RateResolver found for one invoice line on its date: the rate
 * and its parts in force, or no rate and why. The three reasons are
 * the ones the Not assigned panel says in words (modules/taxes.md 4):
 * no rate is at the percentage, two rates are and neither is the
 * default, or the one that is has not started yet. key() groups a
 * document's lines: the lines of one rate, or of one percentage no
 * rate explains, are taxed and split together.
 */
final class Resolution
{
    public const NO_RATE      = 'no_rate';
    public const TWO_RATES    = 'two_rates';
    public const NOT_IN_FORCE = 'not_in_force';

    /**
     * @param list<TaxRateComponent> $parts      the rate's parts in force on the date
     * @param list<TaxRate>          $candidates the rates a reason names
     */
    public function __construct(
        public readonly ?TaxRate $rate,
        public readonly array $parts,
        public readonly string $percent,
        public readonly ?string $reason = null,
        public readonly array $candidates = [],
        public readonly ?string $startsOn = null,
    ) {
    }

    public function isResolved(): bool
    {
        return $this->rate !== null && $this->parts !== [];
    }

    public function key(): string
    {
        return $this->isResolved()
            ? 'rate:' . (int) $this->rate->id
            : 'none:' . Percent::twoDecimals($this->percent);
    }

    /** "No rate is 8%", "Two rates are 8%: Berkeley 8% and Dorchester 8%", "Berkeley 8% starts Jan 1, 2027"; '' once resolved. */
    public function sentence(): string
    {
        $percent = Percent::label(Percent::twoDecimals($this->percent));
        $names   = array_map(static fn(TaxRate $rate): string => $rate->displayTitle(), $this->candidates);

        return match ($this->reason) {
            self::NO_RATE      => 'No rate is ' . $percent,
            self::TWO_RATES    => 'Two rates are ' . $percent . ': ' . implode(' and ', $names),
            self::NOT_IN_FORCE => ($names[0] ?? 'The rate') . ' starts ' . FormatUtils::date((string) $this->startsOn),
            default            => '',
        };
    }
}
