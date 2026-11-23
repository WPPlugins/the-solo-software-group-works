<?php
// src/Reports/Charts/AbstractChart.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Reports\Charts;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Reports\ReportFormat;

/**
 * What the four chart components share: reading a series map,
 * folding a fifth series into Other, a scale with clean ticks, the
 * colour class of a series, and the words a mark, a legend and a
 * tooltip carry (REPORTS.md, Charts).
 *
 * It lives here, not in src/Components/, because ComponentRegistrar
 * registers every class it finds there as a tag, and a base is not
 * one.
 *
 * A chart is inline SVG drawn on the server and nothing else. The
 * drawing is laid out so it never scales its text: every horizontal
 * position is a percentage of the chart's width and every vertical
 * one a pixel, so the same markup fits a phone and a desk and a
 * label stays the size its stylesheet gives it. Geometry is worked
 * in floats, which is drawing and not money; every figure a person
 * reads is formatted from the decimal string the report handed
 * over.
 *
 * Colour is the report's to ask for by job, never by hex:
 *
 *   sequential   one navy for every mark: magnitude across names
 *   ordinal      the navy ramp, light to dark, across ordered
 *                categories (aging buckets), five at most
 *   categorical  the four slots in their fixed order, then Other
 *   diverging    money above zero, error below, on one baseline
 *   emphasis     the first series in slot one, the rest faint
 *
 * A chart is never the only place a number lives: the table beside
 * it holds every value, each mark carries an aria-label, and the
 * tooltip report-chart.js adds reads the same data attributes.
 */
abstract class AbstractChart extends Component
{
    public const SIZE_FULL   = 'full';
    public const SIZE_WIDGET = 'widget';

    public const PALETTE_SEQUENTIAL  = 'sequential';
    public const PALETTE_ORDINAL     = 'ordinal';
    public const PALETTE_CATEGORICAL = 'categorical';
    public const PALETTE_DIVERGING   = 'diverging';
    public const PALETTE_EMPHASIS    = 'emphasis';

    /** The categorical slots; a fifth series folds into Other. */
    protected const SLOTS = 4;

    protected const OTHER = 'Other';

    /** The ordinal ramp's steps. */
    protected const ORDINAL_STEPS = 5;

    /** How many marks carry a label of their own; the rest live in the tooltip and the table. */
    protected const DIRECT_LABELS = 3;

    public string $title;
    public string $size;
    public string $id;

    /** @var list<array{label: string, class: string}> a key per series, drawn for two or more */
    public array $legend = [];

    protected string $type;
    protected string $currency;
    protected string $palette;

    /** @var array<string, array<string, string>> series => [label => decimal string], as the report built it */
    protected array $series;

    /** @var array<string, string> a category's label => what its mark opens */
    protected array $links = [];

    /**
     * @param array<string, array<string, string|int|float>> $series  ReportResult::$chart
     * @param array<string, mixed>                           $options ReportResult::$chartOptions
     */
    public function __construct(
        array $series = [],
        array $options = [],
        string $title = '',
        string $currency = '',
        string $size = self::SIZE_FULL
    ) {
        $this->title    = $title;
        $this->currency = $currency;
        $this->size     = $size === self::SIZE_WIDGET ? self::SIZE_WIDGET : self::SIZE_FULL;
        $this->type     = in_array($options['type'] ?? '', ['count', 'percent'], true) ? (string) $options['type'] : 'money';
        $this->palette  = (string) ($options['palette'] ?? '');
        $this->id       = 'tssg-chart-' . wp_unique_id();
        $this->series   = $this->clean($series);

        foreach (is_array($options['links'] ?? null) ? $options['links'] : [] as $label => $url) {
            if (is_string($url) && $url !== '') {
                $this->links[(string) $label] = $url;
            }
        }
    }

    public function isWidget(): bool
    {
        return $this->size === self::SIZE_WIDGET;
    }

    public function hasLegend(): bool
    {
        return count($this->legend) > 1;
    }

    /** What a category's mark opens, from the options' links; '' for nothing. */
    protected function linkFor(string $label): string
    {
        return $this->links[$label] ?? '';
    }

    // -- Reading the series

    /**
     * The series with every value a numeric string and every empty
     * series gone.
     *
     * @return array<string, array<string, string>>
     */
    private function clean(array $series): array
    {
        $clean = [];

        foreach ($series as $name => $points) {
            if (!is_array($points)) {
                continue;
            }

            $kept = [];
            foreach ($points as $label => $value) {
                if (is_numeric($value)) {
                    $kept[(string) $label] = (string) $value;
                }
            }

            if ($kept !== []) {
                $clean[(string) $name] = $kept;
            }
        }

        return $clean;
    }

    /**
     * At most four series and Other: a fifth and later are added up
     * into Other, with one the report already named so. The sums are
     * drawn, so they are taken in floats and written back to two
     * decimals.
     *
     * @return array<string, array<string, string>>
     */
    protected function folded(int $keep = self::SLOTS): array
    {
        if (count($this->series) <= $keep) {
            return $this->series;
        }

        $named = array_filter($this->series, static fn(string $name): bool => $name !== self::OTHER, ARRAY_FILTER_USE_KEY);
        $head  = array_slice($named, 0, $keep, true);
        $tail  = array_slice($named, $keep, null, true) + array_intersect_key($this->series, [self::OTHER => true]);

        $other = [];
        foreach ($tail as $points) {
            foreach ($points as $label => $value) {
                $other[$label] = ($other[$label] ?? 0.0) + (float) $value;
            }
        }

        return $head + [self::OTHER => array_map(static fn(float $sum): string => number_format($sum, 2, '.', ''), $other)];
    }

    /**
     * Every label any series names, in first-seen order: the chart's
     * positions along its category axis.
     *
     * @param array<string, array<string, string>> $series
     * @return list<string>
     */
    protected function labels(array $series): array
    {
        $labels = [];
        foreach ($series as $points) {
            foreach (array_keys($points) as $label) {
                $labels[(string) $label] = true;
            }
        }

        return array_map('strval', array_keys($labels));
    }

    // -- Scale

    /**
     * Clean tick values that cover a range and zero: steps of 1, 2,
     * 2.5 or 5 times a power of ten, about four of them.
     *
     * @return list<float> ascending; the first and last are the scale's ends
     */
    protected function ticks(float $min, float $max): array
    {
        $min = min(0.0, $min);
        $max = max(0.0, $max);
        if ($max - $min <= 0.0) {
            return [0.0, 1.0];
        }

        $rough = ($max - $min) / 4;
        $power = 10 ** floor(log10($rough));
        $step  = $power * 10;
        foreach ([1, 2, 2.5, 5, 10] as $nice) {
            if ($nice * $power >= $rough) {
                $step = $nice * $power;
                break;
            }
        }

        $ticks = [];
        for ($tick = floor($min / $step) * $step; $tick < $max + $step / 2; $tick += $step) {
            $ticks[] = round($tick, 6);
        }
        if (end($ticks) < $max) {
            $ticks[] = round(end($ticks) + $step, 6);
        }

        return $ticks;
    }

    /** A length as a percentage with two decimals, the unit every horizontal position is written in. */
    protected function pct(float $value): string
    {
        return number_format($value, 2, '.', '') . '%';
    }

    /** A pixel length, one decimal. */
    protected function px(float $value): string
    {
        return number_format($value, 1, '.', '');
    }

    // -- Colour

    /**
     * The class that colours one series or, for a single series, one
     * category: the palette's job, never a hex (report.css maps each
     * class to a token).
     */
    protected function colourClass(int $index, string $name, float $value = 0.0, int $count = 1): string
    {
        if ($name === self::OTHER && $this->palette !== self::PALETTE_ORDINAL) {
            return 'tssg-chart-other';
        }

        return match ($this->palette) {
            self::PALETTE_DIVERGING   => $value < 0 ? 'tssg-chart-neg' : 'tssg-chart-pos',
            self::PALETTE_EMPHASIS    => $index === 0 ? 'tssg-chart-c1' : 'tssg-chart-muted',
            self::PALETTE_CATEGORICAL => $index < self::SLOTS ? 'tssg-chart-c' . ($index + 1) : 'tssg-chart-other',
            self::PALETTE_ORDINAL     => $count <= self::ORDINAL_STEPS
                ? 'tssg-chart-o' . ($index + 1 + self::ORDINAL_STEPS - $count)
                : 'tssg-chart-s',
            default                   => 'tssg-chart-s',
        };
    }

    // -- Words

    /** A value in full, as the table shows it. */
    protected function full(string $value): string
    {
        return ReportFormat::value($this->type, $value, $this->currency);
    }

    /** A value short enough for a label on a mark: 640, 1,284, 12.9K, 4.2M. */
    protected function short(float $value): string
    {
        return ReportFormat::compact($this->type, $value, $this->currency);
    }

    /**
     * The value scale's ticks with their labels, in one style: in
     * full while the scale stays under ten thousand, short on every
     * tick once it reaches it. Each label is centred on its gridline,
     * in the gutter to the left of the plot.
     *
     * @param list<float>              $ticks
     * @param callable(float): float   $y     a value's pixel position
     * @return list<array{y: string, labelY: string, label: string}>
     */
    protected function scale(array $ticks, callable $y): array
    {
        $compact = max(abs($ticks[0]), abs((float) end($ticks))) >= 10000;
        $scale   = [];

        foreach ($ticks as $tick) {
            $scale[] = [
                'y'      => $this->px($y($tick)),
                'labelY' => $this->px($y($tick) + 4),
                'label'  => ReportFormat::compact($this->type, $tick, $this->currency, $compact),
            ];
        }

        return $scale;
    }

    /**
     * Which positions along the category axis keep their label, so
     * labels never run into one another: every one where they fit,
     * else every second, third and so on, by the longest label's
     * length. The first answer is for a desk and the second for a
     * phone, which hides more (report.css). The tooltip names every
     * position either way.
     *
     * @param list<string> $labels
     * @return array{0: int, 1: int} keep every Nth on a desk, every Nth on a phone
     */
    protected function labelSteps(array $labels): array
    {
        $longest = max(array_map('mb_strlen', $labels) ?: [1]);
        $width   = $longest * 6.2 + 12;
        $count   = count($labels);

        return [
            max(1, (int) ceil($count / max(1, floor(1000 / $width)))),
            max(1, (int) ceil($count / max(1, floor(290 / $width)))),
        ];
    }

    /** Whether the chart draws a value scale, and so keeps a gutter for its labels. */
    public function isScaled(): bool
    {
        return false;
    }

    /** A category's name cut to what a phone's label column holds; the whole name stays in the mark's own label. */
    protected function clip(string $label, int $length = 18): string
    {
        return mb_strlen($label) > $length ? rtrim(mb_substr($label, 0, $length - 1)) . '…' : $label;
    }

    /**
     * One tooltip's rows for report-chart.js, as JSON for a data
     * attribute: the value first, then the series it belongs to and
     * the class of its key.
     *
     * @param list<array{value: string, series: string, class: string}> $rows
     */
    protected function tip(array $rows): string
    {
        return (string) wp_json_encode($rows);
    }

    /**
     * The indexes of the largest few values, by size: the marks that
     * carry a label of their own.
     *
     * @param list<float> $values
     * @return array<int, true>
     */
    protected function labelled(array $values, int $always = 5): array
    {
        if (count($values) <= $always) {
            return array_fill_keys(array_keys($values), true);
        }

        $sizes = array_map('abs', $values);
        arsort($sizes);

        return array_fill_keys(array_slice(array_keys($sizes), 0, self::DIRECT_LABELS), true);
    }
}
