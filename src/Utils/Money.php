<?php
// src/Utils/Money.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the
// messages name the number or currency code a caller handed in and are
// thrown to code, caught by the dispatch envelope or logged; none is
// written into HTML.

use InvalidArgumentException;
use OverflowException;

/**
 * An amount of money: a currency and an integer count of hundredths.
 *
 * A ledger has to balance to the cent by construction, not by
 * rounding floats at the right moments, so no float ever carries a
 * ledger amount (ARCHITECTURE.md, Money; the Books repo's
 * LEDGER.md, section 4). Every amount lives here as an integer of
 * minor units, built from the decimal string a DECIMAL(14,2)
 * column or a billing snapshot holds and written back as one.
 * Minor units are hundredths for every currency, because every
 * money column stores two decimals whatever the currency; a
 * zero-decimal currency is a display matter for FormatUtils.
 *
 * Rounding is half away from zero, the mode PHP's round() applies
 * to every total in CalculationUtils, so a figure Books derives
 * from the CRM's lines equals the figure the CRM stored;
 * bin/smoke/money.php proves that on the same inputs. A product
 * is taken in scaled integers (a factor carries up to four
 * decimals) and divided exactly, with a wide multiply for the few
 * products that leave int64, so nothing is converted to a float on
 * the way; a result wider than DECIMAL(14,2) throws. allocate() is
 * the one split: largest remainder, so the parts sum to the whole.
 * Mixed currencies throw.
 *
 * No bcmath, which a shared host may not load, and no vendored
 * decimal library, which Strauss would have to prefix and the
 * gates police (ARCHITECTURE.md, Alternatives considered). Typed
 * input is FormatUtils::parseAmount()'s to read; fromDecimal()
 * takes the storage form only.
 */
final class Money
{
    /** Minor units in one unit of any currency: every money column is DECIMAL(n,2). */
    private const SCALE = 100;

    /** The widest amount DECIMAL(14,2) holds, in minor units. */
    private const MAX_MINOR = 99_999_999_999_999;

    /** A factor, a percent or a weight carries up to four decimals: quantities, rates, DECIMAL(7,4) percents. */
    private const FACTOR_SCALE = 10_000;

    /** The wide division doubles its remainder each step, so the divisor stays below 2^62. */
    private const MAX_DIVISOR = 4_611_686_018_427_387_903;

    private function __construct(
        private readonly int $minor,
        private readonly string $currency
    ) {
    }

    // -- Construction

    public static function ofMinor(int $minor, string $currency): self
    {
        if ($minor > self::MAX_MINOR || $minor < -self::MAX_MINOR) {
            throw new OverflowException("Money: $minor minor units is wider than DECIMAL(14,2)");
        }

        return new self($minor, self::currencyCode($currency));
    }

    /**
     * The storage form: an optional minus sign, digits, an optional
     * fraction. A fraction beyond two decimals rounds half away from
     * zero, so the string form of a float lands where round($x, 2)
     * puts it. Grouping characters, symbols and blanks are refused;
     * they belong to FormatUtils::parseAmount().
     */
    public static function fromDecimal(string $decimal, string $currency): self
    {
        if (!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $decimal, $m)) {
            throw new InvalidArgumentException("Money: '$decimal' is not a decimal amount");
        }

        $whole = ltrim($m[2], '0');
        if (strlen($whole) > 12) {
            throw new OverflowException("Money: '$decimal' is wider than DECIMAL(14,2)");
        }

        $fraction = $m[3] ?? '';
        $cents    = (int) substr(str_pad($fraction, 2, '0'), 0, 2);
        if (strlen($fraction) > 2 && $fraction[2] >= '5') {
            $cents++;
        }

        $minor = ($whole === '' ? 0 : (int) $whole) * self::SCALE + $cents;

        return self::ofMinor($m[1] === '-' ? -$minor : $minor, $currency);
    }

    // -- Reading

    public function minor(): int
    {
        return $this->minor;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    /** The storage form: '1036.00', '-3.40', for DECIMAL(14,2) columns and snapshots. */
    public function toDecimal(): string
    {
        $abs = abs($this->minor);

        return ($this->minor < 0 ? '-' : '')
            . intdiv($abs, self::SCALE)
            . '.'
            . str_pad((string) ($abs % self::SCALE), 2, '0', STR_PAD_LEFT);
    }

    public function isZero(): bool
    {
        return $this->minor === 0;
    }

    public function isNegative(): bool
    {
        return $this->minor < 0;
    }

    public function compare(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->minor <=> $other->minor;
    }

    // -- Arithmetic

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return self::ofMinor($this->minor + $other->minor, $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return self::ofMinor($this->minor - $other->minor, $this->currency);
    }

    public function negate(): self
    {
        return new self(-$this->minor, $this->currency);
    }

    /**
     * The amount times a quantity or a rate given as a decimal
     * string of up to four decimals ('2.5000', '0.0825'), rounded
     * half away from zero.
     */
    public function times(string $factor): self
    {
        [$scaled, $negative] = self::scaledFactor($factor, 'factor');

        return $this->scaledTimes($scaled, $negative, self::FACTOR_SCALE);
    }

    /** A percent of the amount: '8.25' is 8.25 percent, up to four decimals. */
    public function percent(string $percent): self
    {
        [$scaled, $negative] = self::scaledFactor($percent, 'percent');

        return $this->scaledTimes($scaled, $negative, self::FACTOR_SCALE * 100);
    }

    /**
     * The amount split across weights by largest remainder, so the
     * parts sum to the whole exactly: each part is the floor of its
     * exact share, and the leftover cents go one at a time to the
     * parts with the largest remainders, the earlier key first on
     * a tie. A weight is a non-negative integer or a decimal string
     * of up to four decimals, under any key; the result keeps the
     * keys. A negative amount splits as its absolute value, negated.
     *
     * @param  array<int|string, int|string> $weights
     * @return array<int|string, self>
     */
    public function allocate(array $weights): array
    {
        if ($weights === []) {
            throw new InvalidArgumentException('Money: allocate() needs at least one weight');
        }

        $scaled = [];
        $total  = 0;
        foreach ($weights as $key => $weight) {
            $scaled[$key] = self::scaledWeight($weight);
            if ($scaled[$key] > self::MAX_DIVISOR - $total) {
                throw new OverflowException('Money: allocate() weights are too wide to sum');
            }
            $total += $scaled[$key];
        }
        if ($total === 0) {
            throw new InvalidArgumentException('Money: allocate() weights sum to zero');
        }

        $abs        = abs($this->minor);
        $parts      = [];
        $remainders = [];
        $handed     = 0;
        foreach ($scaled as $key => $weight) {
            [$parts[$key], $remainders[$key]] = self::mulDiv($abs, $weight, $total);
            $handed += $parts[$key];
        }

        // The floors fall short of the whole by exactly the cents the
        // remainders add up to; uasort() is stable, so equal
        // remainders keep the caller's order.
        $leftover = $abs - $handed;
        uasort($remainders, static fn (int $a, int $b): int => $b <=> $a);
        foreach ($remainders as $key => $remainder) {
            if ($leftover === 0) {
                break;
            }
            $parts[$key]++;
            $leftover--;
        }

        $result = [];
        foreach ($parts as $key => $part) {
            $result[$key] = new self($this->minor < 0 ? -$part : $part, $this->currency);
        }

        return $result;
    }

    // -- Integer arithmetic

    private function scaledTimes(int $scaled, bool $factorNegative, int $scale): self
    {
        [$quotient, $remainder] = self::mulDiv(abs($this->minor), $scaled, $scale);
        if ($remainder * 2 >= $scale) {
            $quotient++;
        }

        $negative = $quotient !== 0 && (($this->minor < 0) !== $factorNegative);

        return self::ofMinor($negative ? -$quotient : $quotient, $this->currency);
    }

    /**
     * floor(a * b / c) and a * b mod c for non-negative a and b and
     * a positive c, exact whether or not the product fits int64.
     *
     * @return array{0: int, 1: int}
     */
    private static function mulDiv(int $a, int $b, int $c): array
    {
        if ($a === 0 || $b === 0) {
            return [0, 0];
        }
        if ($b <= intdiv(PHP_INT_MAX, $a)) {
            $product = $a * $b;

            return [intdiv($product, $c), $product % $c];
        }

        return self::wideMulDiv($a, $b, $c);
    }

    /**
     * The same when a * b leaves int64: the product is built from
     * 30-bit limbs, whose partial products and column sums stay
     * inside int64, and divided bit by bit, which needs the divisor
     * below 2^62 so the running remainder can double. A quotient
     * that would not fit int64 throws before it wraps.
     *
     * @return array{0: int, 1: int}
     */
    private static function wideMulDiv(int $a, int $b, int $c): array
    {
        if ($c > self::MAX_DIVISOR) {
            throw new OverflowException('Money: a divisor this wide is not supported');
        }

        $mask = (1 << 30) - 1;
        $x    = [$a & $mask, ($a >> 30) & $mask, $a >> 60];
        $y    = [$b & $mask, ($b >> 30) & $mask, $b >> 60];

        $columns = array_fill(0, 5, 0);
        foreach ($x as $i => $xi) {
            foreach ($y as $j => $yj) {
                $columns[$i + $j] += $xi * $yj;
            }
        }

        $limbs = [];
        $carry = 0;
        foreach ($columns as $column) {
            $column += $carry;
            $limbs[] = $column & $mask;
            $carry   = $column >> 30;
        }
        $limbs[] = $carry;

        $quotient  = 0;
        $remainder = 0;
        for ($i = count($limbs) - 1; $i >= 0; $i--) {
            for ($bit = 29; $bit >= 0; $bit--) {
                if ($quotient >= 1 << 62) {
                    throw new OverflowException('Money: the product is wider than DECIMAL(14,2)');
                }
                $remainder = ($remainder << 1) | (($limbs[$i] >> $bit) & 1);
                $quotient <<= 1;
                if ($remainder >= $c) {
                    $remainder -= $c;
                    $quotient  |= 1;
                }
            }
        }

        return [$quotient, $remainder];
    }

    // -- Input

    /**
     * A factor or percent as a non-negative integer scaled by
     * FACTOR_SCALE, with its sign.
     *
     * @return array{0: int, 1: bool}
     */
    private static function scaledFactor(string $value, string $what): array
    {
        if (!preg_match('/^(-?)(\d+)(?:\.(\d{1,4}))?$/', $value, $m)) {
            throw new InvalidArgumentException("Money: '$value' is not a $what of up to four decimals");
        }

        $whole = ltrim($m[2], '0');
        if (strlen($whole) > 14) {
            throw new OverflowException("Money: '$value' is too wide for a $what");
        }

        $scaled = ($whole === '' ? 0 : (int) $whole) * self::FACTOR_SCALE
            + (int) str_pad($m[3] ?? '', 4, '0');

        return [$scaled, $m[1] === '-' && $scaled !== 0];
    }

    private static function scaledWeight(int|string $weight): int
    {
        if (is_int($weight)) {
            if ($weight < 0) {
                throw new InvalidArgumentException("Money: a weight is never negative, $weight given");
            }
            if ($weight > intdiv(self::MAX_DIVISOR, self::FACTOR_SCALE)) {
                throw new OverflowException("Money: the weight $weight is too wide");
            }

            return $weight * self::FACTOR_SCALE;
        }

        [$scaled, $negative] = self::scaledFactor($weight, 'weight');
        if ($negative) {
            throw new InvalidArgumentException("Money: a weight is never negative, '$weight' given");
        }

        return $scaled;
    }

    private static function currencyCode(string $currency): string
    {
        $code = strtoupper($currency);
        if (!preg_match('/^[A-Z]{3}$/', $code)) {
            throw new InvalidArgumentException("Money: '$currency' is not a three-letter currency code");
        }

        return $code;
    }

    private function assertSameCurrency(self $other): void
    {
        if ($other->currency !== $this->currency) {
            throw new InvalidArgumentException(
                "Money: {$this->currency} and {$other->currency} do not mix"
            );
        }
    }
}
